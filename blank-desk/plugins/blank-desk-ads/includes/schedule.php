<?php
/**
 * Blank Desk Ads: calendar occupancy, on/off schedule log and order billing.
 * Ads switch on only inside their booked window. A human approver approves
 * the creative. The hourly cron and the Hermes command log every on/off move.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/**
 * Occupied placements for one month, grouped by day.
 * $month is YYYY-MM. Empty edition/language means all desks/languages.
 */
function bd_ad_calendar(string $month='',string $edition='',string $language=''): array {
    global $wpdb;
    $month=trim($month);
    if(!preg_match('/^\d{4}-\d{2}$/',$month)) $month=current_time('Y-m');
    $first=$month.'-01 00:00:00';
    $last=gmdate('Y-m-t 23:59:59',strtotime($first));
    $where=["approval IN ('approved','pending')","(start_at IS NULL OR start_at<=%s)","(end_at IS NULL OR end_at>=%s)"];
    $params=[$last,$first];
    if($edition!==''){ $where[]='edition=%s'; $params[]=$edition; }
    if($language!==''){ $where[]='language=%s'; $params[]=$language; }
    $sql="SELECT id,slot,size,campaign,edition,language,approval,active,start_at,end_at,order_id,float_enabled,float_seconds
          FROM {$wpdb->prefix}bd_ad_placements WHERE ".implode(' AND ',$where)." ORDER BY COALESCE(start_at,'1970-01-01') ASC, id ASC";
    $rows=$wpdb->get_results($wpdb->prepare($sql,...$params),ARRAY_A)?:[];
    $days=[];
    $daysInMonth=(int)gmdate('t',strtotime($first));
    for($d=1;$d<=$daysInMonth;$d++) $days[sprintf('%s-%02d',$month,$d)]=[];
    foreach($rows as $r){
        $s=(string)($r['start_at']??''); $e=(string)($r['end_at']??'');
        $from=$s!==''?substr($s,0,10):sprintf('%s-01',$month);
        $to=$e!==''?substr($e,0,10):sprintf('%s-%02d',$month,$daysInMonth);
        if($from<sprintf('%s-01',$month)) $from=sprintf('%s-01',$month);
        if($to>sprintf('%s-%02d',$month,$daysInMonth)) $to=sprintf('%s-%02d',$month,$daysInMonth);
        $cur=$from; $guard=0;
        while($cur<=$to&&$guard<40){
            if(isset($days[$cur])){
                $days[$cur][]=[
                    'id'=>(int)$r['id'],'slot'=>(string)$r['slot'],'size'=>(string)$r['size'],
                    'campaign'=>(string)$r['campaign'],'approval'=>(string)$r['approval'],
                    'edition'=>(string)$r['edition'],'language'=>(string)$r['language'],
                    'start_at'=>$s,'end_at'=>$e,'order_id'=>(int)$r['order_id'],
                    'float_enabled'=>(int)$r['float_enabled'],'float_seconds'=>(int)$r['float_seconds'],
                ];
            }
            $cur=gmdate('Y-m-d',strtotime($cur.' +1 day'));
            $guard++;
        }
    }
    return [
        'month'=>$month,'from'=>$first,'to'=>$last,
        'edition'=>$edition,'language'=>$language,'days'=>$days,'count'=>count($rows),
        'prev'=>gmdate('Y-m',strtotime($first.' -1 month')),
        'next'=>gmdate('Y-m',strtotime($first.' +1 month')),
    ];
}

/**
 * Check the schedule: which ads are live, end soon, ended or wait to start.
 * With $apply true, turn on approved order placements in their window and
 * turn off ended ones. Every move is written to the approval log and audit log.
 */
function bd_ad_schedule_check(bool $apply=false,int $uid=0): array {
    global $wpdb;
    $now=current_time('mysql');
    $rows=$wpdb->get_results("SELECT id,slot,size,campaign,edition,language,approval,active,start_at,end_at,schedule_state,order_id FROM {$wpdb->prefix}bd_ad_placements WHERE approval='approved' AND (start_at IS NOT NULL OR end_at IS NOT NULL) ORDER BY id ASC LIMIT 1000",ARRAY_A)?:[];
    $live=[]; $upcoming=[]; $ended=[]; $switchedOn=[]; $switchedOff=[];
    foreach($rows as $r){
        $id=(int)$r['id']; $s=(string)($r['start_at']??''); $e=(string)($r['end_at']??''); $active=(int)$r['active']===1;
        $item=['id'=>$id,'slot'=>(string)$r['slot'],'campaign'=>(string)$r['campaign'],'edition'=>(string)$r['edition'],
            'language'=>(string)$r['language'],'start_at'=>$s,'end_at'=>$e,'active'=>$active,'order_id'=>(int)$r['order_id']];
        $isEnded=$e!==''&&$e<$now;
        $isFuture=$s!==''&&$s>$now;
        if($isEnded){
            $ended[]=$item;
            if($apply&&$active){
                $wpdb->update("{$wpdb->prefix}bd_ad_placements",['active'=>0,'schedule_state'=>'ended'],['id'=>$id]);
                bd_ad_approval_log_add($id,$uid,'auto_off','Booked window ended',(string)$r['schedule_state']);
                if(function_exists('bd_audit')) bd_audit($uid,'adplacement:'.$id,'auto_off','ok');
                $switchedOff[]=$id;
            }
            continue;
        }
        if($isFuture){
            $upcoming[]=$item;
            continue;
        }
        $live[]=$item;
        $isOrder=(int)$r['order_id']>0;
        $state=(string)($r['schedule_state']??'');
        if($apply&&!$active&&$isOrder&&in_array($state,['scheduled','ended',''],true)){
            $wpdb->update("{$wpdb->prefix}bd_ad_placements",['active'=>1,'schedule_state'=>'live'],['id'=>$id]);
            bd_ad_approval_log_add($id,$uid,'auto_on','Booked window started',(string)$r['schedule_state']);
            if(function_exists('bd_audit')) bd_audit($uid,'adplacement:'.$id,'auto_on','ok');
            $switchedOn[]=$id;
        }
    }
    return ['ok'=>true,'applied'=>$apply,'now'=>$now,'live'=>$live,'upcoming'=>$upcoming,'ended'=>$ended,
        'switched_on'=>$switchedOn,'switched_off'=>$switchedOff];
}

/**
 * Build and store the billing and tax record for one paid order.
 * Net is the order amount; tax is added at the site tax_rate percent.
 * Idempotent: an order with the same tax rate and amount keeps its invoice.
 */
function bd_ad_order_billing(int $id,int $uid=0): array {
    global $wpdb;
    $o=bd_ad_order_get($id); if(!$o) return ['error'=>'not_found'];
    if(($o['payment_state']??'unpaid')!=='paid') return ['error'=>'not_paid'];
    $s=bd_ad_settings();
    $rate=round(max(0,min(100,(float)($s['tax_rate']??0))),2);
    $net=(int)($o['amount']??0);
    $tax=(int)round($net*$rate/100);
    $gross=$net+$tax;
    $prefix=(string)($s['invoice_prefix']??'EE'); if($prefix==='') $prefix='EE';
    $no=(string)($o['invoice_no']??'');
    if($no===''||(float)($o['tax_rate']??0)!==$rate||(int)($o['tax_amount']??0)!==$tax){
        $no=$prefix.'-'.current_time('Ymd').'-'.str_pad((string)$id,4,'0',STR_PAD_LEFT);
    }
    $lines=[];
    $lines[]=['description'=>'Ad booking: '.bd_ad_slot_label((string)$o['slot']).' ('.(string)$o['slot'].' '.(string)$o['size'].')',
        'desk'=>(string)$o['edition'],'language'=>(string)$o['language'],
        'from'=>(string)($o['start_at']??''),'to'=>(string)($o['end_at']??''),
        'quantity'=>1,'net_cents'=>$net];
    $invoice=[
        'invoice_no'=>$no,'issued_at'=>current_time('mysql'),'currency'=>(string)$o['currency'],
        'seller'=>['name'=>(string)($s['legal_company_name']??get_bloginfo('name')),'address'=>(string)($s['legal_address']??''),'contact'=>(string)($s['contact_email']??'')],
        'buyer'=>['name'=>(string)($o['legal_name']??'')!==''?(string)$o['legal_name']:(string)$o['company'],'advertiser'=>(string)$o['advertiser'],'company'=>(string)$o['company'],'country'=>(string)($o['country']??''),'tax_id'=>(string)($o['tax_id']??''),'email'=>(string)$o['email']],
        'order_id'=>$id,'order_token'=>(string)$o['token'],'payment_method'=>(string)($o['payment_method']??''),'payment_reference'=>(string)($o['payment_reference']??''),
        'paid_at'=>(string)($o['paid_at']??''),'lines'=>$lines,
        'net_cents'=>$net,'tax_rate'=>$rate,'tax_cents'=>$tax,'gross_cents'=>$gross,
        'tax_note'=>(string)($s['tax_note']??''),
    ];
    $json=wp_json_encode($invoice);
    $wpdb->update("{$wpdb->prefix}bd_ad_orders",[
        'invoice_no'=>$no,'tax_rate'=>$rate,'tax_amount'=>$tax,'invoice_json'=>$json,
        'billed_at'=>current_time('mysql'),'updated_at'=>current_time('mysql'),
    ],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($uid>0?$uid:0,'adorder:'.$id,'billing:'.$no,'ok');
    return ['ok'=>true,'id'=>$id,'invoice'=>$invoice];
}

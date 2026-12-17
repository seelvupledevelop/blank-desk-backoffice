<?php
/**
 * Blank Desk Ads: ad orders, billing and payment checks.
 * An order is unpaid until Stripe says it is paid or a site administrator
 * records a manual payment. Nothing goes live from an order: a paid and checked
 * order becomes a pending placement for a human approver.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Stripe secret key and mode: reuse the readers billing config when present. */
function bd_ad_stripe_config(): array {
    if(function_exists('bd_stripe_config')){ $c=bd_stripe_config(); return ['secret_key'=>(string)$c['secret_key'],'mode'=>(string)$c['mode']]; }
    $key=defined('BD_STRIPE_SECRET_KEY')?(string)constant('BD_STRIPE_SECRET_KEY'):(string)getenv('BD_STRIPE_SECRET_KEY');
    if($key==='') $key=(string)get_option('bd_stripe_secret_key','');
    $mode=defined('BD_STRIPE_MODE')?(string)constant('BD_STRIPE_MODE'):(string)getenv('BD_STRIPE_MODE');
    if($mode==='') $mode=(string)get_option('bd_stripe_mode','test');
    $mode=strtolower($mode); if(!in_array($mode,['test','live'],true)) $mode='test';
    return ['secret_key'=>$key,'mode'=>$mode];
}

/** True when a Stripe key is set and its mode matches the key prefix. */
function bd_ad_stripe_ready(): bool {
    $c=bd_ad_stripe_config(); $k=$c['secret_key'];
    if($k==='') return false;
    if($c['mode']==='test'&&(str_starts_with($k,'sk_live_')||str_starts_with($k,'rk_live_'))) return false;
    if($c['mode']==='live'&&(str_starts_with($k,'sk_test_')||str_starts_with($k,'rk_test_'))) return false;
    return true;
}

/** One Stripe API call. Returns decoded array or null. */
function bd_ad_stripe_api(string $method,string $path,array $params=[]): ?array {
    if(!bd_ad_stripe_ready()) return null;
    $key=bd_ad_stripe_config()['secret_key'];
    $headers=['Authorization'=>'Basic '.base64_encode($key.':')];
    if(strtoupper($method)==='GET'){
        $url='https://api.stripe.com/v1/'.ltrim($path,'/');
        if($params!==[]) $url.='?'.http_build_query($params);
        $res=wp_remote_get($url,['timeout'=>20,'headers'=>$headers]);
    } else {
        $res=wp_remote_post('https://api.stripe.com/v1/'.ltrim($path,'/'),['timeout'=>20,'headers'=>$headers,'body'=>$params]);
    }
    if(is_wp_error($res)) return null;
    $code=(int)wp_remote_retrieve_response_code($res);
    $body=json_decode((string)wp_remote_retrieve_body($res),true);
    if(!is_array($body)) return null;
    if($code<200||$code>=300) return ['error'=>true,'code'=>$code,'body'=>$body];
    return $body;
}

/** All orders, newest first. Optional status filter. */
function bd_ad_orders_all(int $limit=100,string $status=''): array {
    global $wpdb; $limit=max(1,min(500,$limit));
    if($status!=='') return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_orders WHERE status=%s ORDER BY id DESC LIMIT %d",$status,$limit),ARRAY_A)?:[];
    return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_orders ORDER BY id DESC LIMIT %d",$limit),ARRAY_A)?:[];
}

/** One order by id or token. */
function bd_ad_order_get(int $id=0,string $token=''): ?array {
    global $wpdb;
    $row=null;
    if($id>0) $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_orders WHERE id=%d",$id),ARRAY_A);
    elseif($token!=='') $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}bd_ad_orders WHERE token=%s",$token),ARRAY_A);
    return is_array($row)?$row:null;
}

/** What is still missing from one order. Empty list means complete. */
function bd_ad_order_missing(array $o): array {
    $missing=[];
    if(trim((string)($o['advertiser']??''))==='') $missing[]='advertiser name';
    if(!is_email((string)($o['email']??''))) $missing[]='contact email';
    $slot=(string)($o['slot']??'');
    if($slot===''||!isset(bd_ad_slot_registry()[$slot])) $missing[]='slot';
    $size=(string)($o['size']??'');
    if($slot!==''&&isset(bd_ad_slot_registry()[$slot])&&!in_array($size,bd_ad_slot_registry()[$slot]['sizes'],true)) $missing[]='size that fits the slot';
    if((string)($o['start_at']??'')===''||(string)($o['end_at']??'')==='') $missing[]='start and end date';
    if(trim((string)($o['link']??''))==='') $missing[]='destination link';
    if(trim((string)($o['country']??''))==='') $missing[]='country';
    if(($o['payment_state']??'unpaid')!=='paid') $missing[]='payment';
    elseif((string)($o['payment_method']??'')==='bank'&&trim((string)($o['payment_reference']??''))==='') $missing[]='bank transfer reference';
    if(trim((string)($o['creative_url']??''))===''&&($o['creative_kind']??'')!=='webgl') $missing[]='creative file in the slot size';
    return $missing;
}

/** Create one order. Amount is read from settings when it is not given. */
function bd_ad_order_create(array $in,int $uid=0): array {
    global $wpdb;
    $name=mb_substr(trim((string)($in['advertiser']??'')),0,128);
    $email=trim((string)($in['email']??''));
    if(!is_email($email)) return ['error'=>'bad_email'];
    if($name==='') return ['error'=>'no_advertiser'];
    $slot=(string)($in['slot']??''); $reg=bd_ad_slot_registry();
    if(!isset($reg[$slot])) return ['error'=>'bad_slot'];
    $size=trim((string)($in['size']??'')); if($size==='') $size=(string)($reg[$slot]['sizes'][0]??'');
    if(!in_array($size,$reg[$slot]['sizes'],true)) return ['error'=>'bad_size'];
    $edition=trim((string)($in['edition']??'')); if(!bd_ad_desk_ok($edition)) return ['error'=>'no_desk'];
    $language=trim((string)($in['language']??'')); if(!bd_ad_language_ok($language)) return ['error'=>'bad_language'];
    $parse=function($v): ?string { $v=trim((string)$v); if($v==='') return null; $t=strtotime($v); return $t===false?null:gmdate('Y-m-d H:i:s',$t); };
    $start=$parse($in['start_at']??''); $end=$parse($in['end_at']??'');
    if($start!==null&&$end!==null&&$end<$start) return ['error'=>'bad_window'];
    $link='';
    if(trim((string)($in['link']??''))!==''){ $l=esc_url_raw(trim((string)$in['link'])); if(!preg_match('#^https?://#i',$l)) return ['error'=>'bad_link']; $link=mb_substr($l,0,255); }
    $amount=isset($in['amount'])?max(0,(int)$in['amount']):bd_ad_price_cents($slot);
    $settings=bd_ad_settings();
    $currency=strtolower((string)($in['currency']??$settings['currency']??'eur')); $currency=substr(preg_replace('/[^a-z]/','',$currency)??'eur',0,3) ?: 'eur';
    $token=wp_generate_password(24,false,false);
    $now=current_time('mysql');
    $row=[
        'token'=>$token,'advertiser'=>$name,'email'=>$email,'company'=>mb_substr(trim((string)($in['company']??'')),0,128),
        'legal_name'=>mb_substr(trim((string)($in['legal_name']??'')),0,128),
        'country'=>mb_substr(trim((string)($in['country']??'')),0,64),
        'tax_id'=>mb_substr(trim((string)($in['tax_id']??'')),0,64),
        'edition'=>$edition,'language'=>$language,'slot'=>$slot,'size'=>$size,'start_at'=>$start,'end_at'=>$end,
        'amount'=>$amount,'currency'=>$currency,'payment_state'=>'unpaid','stripe_session_id'=>'','checkout_url'=>'',
        'placement_id'=>0,'creative_kind'=>'','creative_url'=>'','creative_mime'=>'','creative_width'=>0,'creative_height'=>0,'creative_bytes'=>0,
        'link'=>$link,'message'=>mb_substr(trim((string)($in['message']??'')),0,4000),
        'status'=>$amount>0?'awaiting_payment':'new','reply_note'=>'','created_at'=>$now,'updated_at'=>$now,'paid_at'=>null,
    ];
    if($wpdb->insert("{$wpdb->prefix}bd_ad_orders",$row)===false) return ['error'=>'insert_failed'];
    $id=(int)$wpdb->insert_id;
    if(function_exists('bd_audit')) bd_audit($uid>0?$uid:0,'adorder:'.$id,'create','ok');
    return ['ok'=>true,'id'=>$id,'token'=>$token,'status'=>$row['status'],'amount'=>$amount,'currency'=>$currency];
}

/** Create a Stripe Checkout link for one order (mode=payment). */
function bd_ad_order_create_checkout(int $id,int $uid=0): array {
    global $wpdb;
    $o=bd_ad_order_get($id); if(!$o) return ['error'=>'not_found'];
    if(!user_can($uid,'manage_options')&&function_exists('current_user_can')&&current_user_can('manage_options')) $uid=get_current_user_id();
    if(($o['payment_state']??'')==='paid') return ['error'=>'already_paid'];
    if((int)$o['amount']<1) return ['error'=>'no_amount'];
    if(!bd_ad_stripe_ready()) return ['error'=>'stripe_not_configured'];
    $okUrl=add_query_arg(['bd_order'=>$o['token'],'bd_paid'=>'1'],bd_ad_business_url());
    $cancelUrl=add_query_arg(['bd_order'=>$o['token']],bd_ad_business_url());
    $params=[
        'mode'=>'payment','customer_email'=>(string)$o['email'],'client_reference_id'=>(string)$o['token'],
        'success_url'=>$okUrl,'cancel_url'=>$cancelUrl,
        'line_items[0][quantity]'=>1,
        'line_items[0][price_data][currency]'=>(string)$o['currency'],
        'line_items[0][price_data][unit_amount]'=>(int)$o['amount'],
        'line_items[0][price_data][product_data][name]'=>'Ad booking: '.$o['slot'].' '.$o['size'].' '.(string)$o['edition'],
        'metadata[bd_type]'=>'ad_order','metadata[order_id]'=>(string)$id,'metadata[token]'=>(string)$o['token'],
    ];
    $res=bd_ad_stripe_api('POST','checkout/sessions',$params);
    if(!is_array($res)||!empty($res['error'])||empty($res['id'])||empty($res['url'])) return ['error'=>'stripe_failed'];
    $wpdb->update("{$wpdb->prefix}bd_ad_orders",[
        'stripe_session_id'=>(string)$res['id'],'checkout_url'=>(string)$res['url'],'status'=>'awaiting_payment','updated_at'=>current_time('mysql'),
    ],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($uid,'adorder:'.$id,'checkout','ok');
    return ['ok'=>true,'id'=>$id,'session_id'=>(string)$res['id'],'url'=>(string)$res['url']];
}

/** Record a confirmed payment on an order. Does not approve or publish any ad. */
function bd_ad_order_mark_paid(int $id,int $uid,string $note='',string $source='manual',string $ref=''): array {
    global $wpdb;
    $o=bd_ad_order_get($id); if(!$o) return ['error'=>'not_found'];
    if(($o['payment_state']??'')==='paid') return ['ok'=>true,'id'=>$id,'payment_state'=>'paid','already_paid'=>true];
    $status=in_array((string)$o['status'],['new','awaiting_payment','needs_info'],true)?'paid':(string)$o['status'];
    if(($o['creative_url']??'')!==''||($o['creative_kind']??'')==='webgl') $status=$status==='paid'?'ready':$status;
    $now=current_time('mysql');
    $method=(string)($o['payment_method']??'');
    if($method==='') $method=$source==='stripe'?'stripe':'manual';
    $wpdb->update("{$wpdb->prefix}bd_ad_orders",[
        'payment_state'=>'paid','paid_at'=>$now,'status'=>$status,'updated_at'=>$now,'payment_method'=>$method,
    ],['id'=>$id]);
    if($source==='stripe'&&$ref!=='') $wpdb->update("{$wpdb->prefix}bd_ad_orders",['stripe_session_id'=>$ref],['id'=>$id]);
    if($note!==''||$ref!=='') $wpdb->update("{$wpdb->prefix}bd_ad_orders",['reply_note'=>mb_substr(trim(($note!==''?$note:('Payment ref: '.$ref))),0,4000)],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($uid>0?$uid:0,'adorder:'.$id,'mark_paid:'.$source,'ok');
    return ['ok'=>true,'id'=>$id,'payment_state'=>'paid','status'=>$status,'source'=>$source];
}

/** Ask Stripe about the order's Checkout session and mark paid when Stripe says paid. */
function bd_ad_order_verify_payment(int $id,int $uid=0): array {
    global $wpdb;
    $o=bd_ad_order_get($id); if(!$o) return ['error'=>'not_found'];
    if(($o['payment_state']??'')==='paid') return ['ok'=>true,'id'=>$id,'payment_state'=>'paid','already_paid'=>true];
    $sid=trim((string)($o['stripe_session_id']??''));
    if($sid==='') return ['error'=>'no_session','detail'=>'No Stripe checkout session exists for this order. Create a payment link first.'];
    if(!bd_ad_stripe_ready()) return ['error'=>'stripe_not_configured'];
    $res=bd_ad_stripe_api('GET','checkout/sessions/'.rawurlencode($sid),[]);
    if(!is_array($res)||!empty($res['error'])) return ['error'=>'stripe_unreachable'];
    $state=(string)($res['payment_status']??'unpaid');
    if($state!=='paid'){
        $wpdb->update("{$wpdb->prefix}bd_ad_orders",['status'=>'awaiting_payment','updated_at'=>current_time('mysql')],['id'=>$id]);
        if(function_exists('bd_audit')) bd_audit($uid>0?$uid:0,'adorder:'.$id,'verify_payment:'.$state,'ok');
        return ['ok'=>false,'error'=>'not_paid','id'=>$id,'stripe_payment_status'=>$state];
    }
    $paid=(int)($res['amount_total']??0);
    if($paid<(int)$o['amount']) return ['ok'=>false,'error'=>'amount_mismatch','id'=>$id,'expected'=>(int)$o['amount'],'paid'=>$paid];
    $m=bd_ad_order_mark_paid($id,$uid,'Stripe confirmed payment '.$sid,'stripe',$sid);
    if(isset($m['error'])) return $m;
    return array_merge($m,['verified'=>true,'stripe_payment_status'=>'paid','paid_amount'=>$paid]);
}

/** Create a pending placement from a paid order with a checked creative. */
function bd_ad_order_place(int $id,int $uid=0): array {
    global $wpdb;
    $o=bd_ad_order_get($id); if(!$o) return ['error'=>'not_found'];
    if((int)($o['placement_id']??0)>0) return ['ok'=>true,'id'=>$id,'placement_id'=>(int)$o['placement_id'],'already_placed'=>true];
    if(($o['payment_state']??'')!=='paid') return ['error'=>'not_paid'];
    $kind=(string)($o['creative_kind']??''); $curl=(string)($o['creative_url']??'');
    if($curl===''&&$kind!=='webgl') return ['error'=>'no_creative'];
    $link=trim((string)($o['link']??'')); if(!preg_match('#^https?://#i',$link)) return ['error'=>'no_link'];
    $res=bd_ad_placement_propose($uid,[
        'slot'=>(string)$o['slot'],'size'=>(string)$o['size'],'edition'=>(string)$o['edition'],'language'=>(string)$o['language'],
        'campaign'=>(string)$o['advertiser'],'network'=>'creative','house'=>0,'active'=>1,'weight'=>0,
        'start_at'=>(string)($o['start_at']??''),'end_at'=>(string)($o['end_at']??''),
        'click_url'=>$link,'creative_kind'=>$kind,'creative_url'=>$curl,
        'creative_mime'=>(string)($o['creative_mime']??''),'creative_width'=>(int)($o['creative_width']??0),
        'creative_height'=>(int)($o['creative_height']??0),'creative_bytes'=>(int)($o['creative_bytes']??0),
        'order_id'=>$id,
    ]);
    if(isset($res['error'])) return $res;
    $pid=(int)$res['id'];
    // Proposal rows force house=0 and network=adsense; set the creative type explicitly.
    $wpdb->update("{$wpdb->prefix}bd_ad_placements",[
        'network'=>'creative','order_id'=>$id,'click_url'=>$link,'creative_kind'=>$kind,'creative_url'=>$curl,
        'creative_mime'=>(string)($o['creative_mime']??''),'creative_width'=>(int)($o['creative_width']??0),
        'creative_height'=>(int)($o['creative_height']??0),'creative_bytes'=>(int)($o['creative_bytes']??0),
        'schedule_state'=>'scheduled',
    ],['id'=>$pid]);
    $chk=bd_ad_verify_placement($pid,$uid);
    if(($chk['status']??'fail')==='fail'){
        $wpdb->delete("{$wpdb->prefix}bd_ad_placements",['id'=>$pid]);
        return ['error'=>'check_failed','check'=>$chk];
    }
    $wpdb->update("{$wpdb->prefix}bd_ad_orders",[
        'placement_id'=>$pid,'status'=>'placed','updated_at'=>current_time('mysql'),
    ],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($uid>0?$uid:0,'adorder:'.$id,'place:'.$pid,'ok');
    return ['ok'=>true,'id'=>$id,'placement_id'=>$pid,'approval'=>'pending','check_status'=>(string)($chk['status']??'')];
}

/** Send one reply to the advertiser and store it on the order. */
function bd_ad_order_reply(int $id,int $uid,string $subject,string $message): array {
    global $wpdb;
    $o=bd_ad_order_get($id); if(!$o) return ['error'=>'not_found'];
    $to=(string)$o['email']; if(!is_email($to)) return ['error'=>'bad_email'];
    $message=trim($message); if($message==='') return ['error'=>'empty_message'];
    $subject=trim($subject)!==''?mb_substr(trim($subject),0,190):'Your ad order '.$o['token'];
    $missing=bd_ad_order_missing($o);
    $text=$message."\n\nOrder: ".$o['token']."\nStatus: ".$o['status']."\nPayment: ".$o['payment_state'];
    if($missing!==[]) $text.="\nStill needed: ".implode(', ',$missing).".";
    $text.="\n\n".bd_ad_business_url();
    $mail=bd_ad_send_mail($to,$subject,$text);
    $wpdb->update("{$wpdb->prefix}bd_ad_orders",['reply_note'=>mb_substr($message,0,4000),'updated_at'=>current_time('mysql')],['id'=>$id]);
    if(function_exists('bd_audit')) bd_audit($uid>0?$uid:0,'adorder:'.$id,'reply',!empty($mail['ok'])?'ok':'error');
    if(empty($mail['ok'])) return ['error'=>'mail_failed','detail'=>(string)($mail['error']??'')];
    return ['ok'=>true,'id'=>$id,'sent_to'=>$to,'subject'=>$subject];
}


/** Store one optional payment proof file (PDF or image, max 5 MB). */
function bd_ad_store_payment_proof(array $file,int $orderId): array {
    $tmp=(string)($file['tmp_name']??''); $err=(int)($file['error']??UPLOAD_ERR_NO_FILE);
    if($err===UPLOAD_ERR_NO_FILE) return ['ok'=>true,'url'=>''];
    if($err!==UPLOAD_ERR_OK||$tmp==='') return ['error'=>'bad_file'];
    if(!is_uploaded_file($tmp)&&!defined('WP_CLI')) return ['error'=>'bad_file'];
    $bytes=(int)@filesize($tmp);
    if($bytes<1||$bytes>5*1024*1024) return ['error'=>'proof_too_big'];
    $mime='';
    if(class_exists('finfo')){ $f=new finfo(FILEINFO_MIME_TYPE); $mime=(string)$f->file($tmp); }
    $types=['application/pdf'=>'pdf','image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
    if(!isset($types[$mime])) return ['error'=>'proof_bad_type'];
    $u=bd_ad_upload_dir(); $dir=trailingslashit($u['dir']).'proofs';
    if(!is_dir($dir)) @wp_mkdir_p($dir);
    $name='proof-'.$orderId.'-'.substr(hash_file('sha256',$tmp)?:'',0,20).'.'.$types[$mime];
    $dest=trailingslashit($dir).$name;
    if(!@copy($tmp,$dest)) return ['error'=>'proof_save_failed'];
    @chmod($dest,0644);
    return ['ok'=>true,'url'=>trailingslashit($u['url']).'proofs/'.$name];
}

/**
 * Advertiser sends a payment note: method, bank/Stripe reference and optional
 * proof. This does not mark the order paid. Hermes or an administrator checks
 * the money first, then marks paid and builds the invoice.
 */
function bd_ad_order_payment_notice(string $token,string $method,string $reference,?array $file=null): array {
    global $wpdb;
    $o=bd_ad_order_get(0,$token); if(!$o) return ['error'=>'not_found'];
    $method=in_array($method,['bank','stripe','manual'],true)?$method:'bank';
    $reference=mb_substr(trim($reference),0,190);
    if($method==='bank'&&$reference==='') return ['error'=>'no_reference'];
    $proof='';
    if(is_array($file)&&(int)($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
        $up=bd_ad_store_payment_proof($file,(int)$o['id']);
        if(isset($up['error'])) return $up;
        $proof=(string)($up['url']??'');
    }
    $now=current_time('mysql');
    $update=['payment_method'=>$method,'payment_reference'=>$reference,'updated_at'=>$now];
    if($proof!=='') $update['payment_proof_url']=$proof;
    if(($o['payment_state']??'unpaid')!=='paid'&&in_array((string)$o['status'],['new','awaiting_payment','needs_info'],true)) $update['status']='payment_check';
    $wpdb->update("{$wpdb->prefix}bd_ad_orders",$update,['id'=>(int)$o['id']]);
    $s=bd_ad_settings(); $to=(string)($s['contact_email']??get_option('admin_email'));
    if(is_email($to)){
        bd_ad_send_mail($to,'Ad payment notice: order '.$o['token'],
            "Order: ".$o['token']." (#".(int)$o['id'].")\nAdvertiser: ".$o['advertiser']."\nCompany: ".$o['company']."\nCountry: ".($o['country']??'')."\nTax ID: ".($o['tax_id']??'')."\nMethod: ".$method."\nReference: ".$reference."\nProof: ".($proof!==''?$proof:'none')."\nAmount: ".number_format_i18n(((int)$o['amount'])/100,2).' '.strtoupper((string)$o['currency'])."\n\nCheck the money, run ad-order-billing, then ad-order-place.");
    }
    if(function_exists('bd_audit')) bd_audit(0,'adorder:'.(int)$o['id'],'payment_notice:'.$method,'ok');
    return ['ok'=>true,'id'=>(int)$o['id'],'token'=>$o['token'],'method'=>$method,'payment_state'=>(string)$o['payment_state'],'status'=>($update['status']??(string)$o['status'])];
}

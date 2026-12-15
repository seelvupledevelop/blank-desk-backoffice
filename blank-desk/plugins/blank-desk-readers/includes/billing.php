<?php
/**
 * Stripe test-mode adapter for reader entitlements.
 *
 * Same contract as BillingFake: apply an event, then read access from the state.
 * In WordPress the state is user meta, written only by bd_apply_entitlement().
 *
 * Configuration, highest first:
 *   define('BD_STRIPE_SECRET_KEY','sk_test_...');   // sk_ or rk_ (restricted) key
 *   define('BD_STRIPE_WEBHOOK_SECRET','whsec_...');
 *   define('BD_STRIPE_MODE','test');          // test | live
 *   define('BD_STRIPE_PRICES','{"digital":600}');   // plan => cents
 *   define('BD_STRIPE_PERIODS','{"digital":"month"}'); // plan => month | year
 *   define('BD_STRIPE_CURRENCY','eur');
 *   env BD_STRIPE_SECRET_KEY / BD_STRIPE_WEBHOOK_SECRET / BD_STRIPE_MODE /
 *       BD_STRIPE_PRICES / BD_STRIPE_PERIODS / BD_STRIPE_CURRENCY
 *   options bd_stripe_secret_key / bd_stripe_webhook_secret / bd_stripe_mode /
 *       bd_stripe_prices / bd_stripe_periods / bd_stripe_currency
 *       (Readers admin Stripe settings screen; wp-config/env wins)
 *
 * A test-mode config refuses a live secret key. The webhook needs the raw body and a valid
 * Stripe-Signature; nothing is trusted from the JSON alone.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\{StripeEvent,StripeSignature};

function bd_stripe_config(): array {
    $pick=function(string $constant,string $env,string $option=''): string {
        if(defined($constant)) return (string)constant($constant);
        $v=getenv($env); if($v!==false&&$v!=='') return (string)$v;
        if($option!==''){ $o=(string)get_option($option,''); if($o!=='') return $o; }
        return '';
    };
    $mode=strtolower($pick('BD_STRIPE_MODE','BD_STRIPE_MODE','bd_stripe_mode') ?: 'test');
    if(!in_array($mode,['test','live'],true)) $mode='test';
    $rawPrices=defined('BD_STRIPE_PRICES')?constant('BD_STRIPE_PRICES'):'';
    if($rawPrices===''||$rawPrices===null){ $v=getenv('BD_STRIPE_PRICES'); if($v!==false&&$v!=='') $rawPrices=$v; }
    if($rawPrices===''||$rawPrices===null){ $o=get_option('bd_stripe_prices',''); if($o!==''&&$o!==null) $rawPrices=$o; }
    $prices=is_array($rawPrices)?$rawPrices:(is_string($rawPrices)?(json_decode($rawPrices,true)?:[]):[]);
    $clean=[];
    foreach((array)$prices as $plan=>$cents){ $plan=sanitize_key((string)$plan); $cents=(int)$cents; if($plan!==''&&$cents>0) $clean[$plan]=$cents; }
    $rawPeriods=defined('BD_STRIPE_PERIODS')?constant('BD_STRIPE_PERIODS'):'';
    if($rawPeriods===''||$rawPeriods===null){ $v=getenv('BD_STRIPE_PERIODS'); if($v!==false&&$v!=='') $rawPeriods=$v; }
    if($rawPeriods===''||$rawPeriods===null){ $o=get_option('bd_stripe_periods',''); if($o!==''&&$o!==null) $rawPeriods=$o; }
    $rawPeriods=is_array($rawPeriods)?$rawPeriods:(is_string($rawPeriods)?(json_decode($rawPeriods,true)?:[]):[]);
    $periods=[];
    foreach(array_keys($clean) as $plan){ $p=strtolower((string)($rawPeriods[$plan]??'')); $periods[$plan]=$p==='year'?'year':($p==='month'?'month':($plan==='annual'?'year':'month')); }
    foreach((array)$rawPeriods as $plan=>$p){ $plan=sanitize_key((string)$plan); $p=strtolower((string)$p); if($plan!==''&&in_array($p,['month','year'],true)) $periods[$plan]=$p; }
    return [
        'mode'=>$mode,
        'secret_key'=>$pick('BD_STRIPE_SECRET_KEY','BD_STRIPE_SECRET_KEY','bd_stripe_secret_key'),
        'webhook_secret'=>$pick('BD_STRIPE_WEBHOOK_SECRET','BD_STRIPE_WEBHOOK_SECRET','bd_stripe_webhook_secret'),
        'prices'=>$clean,
        'periods'=>$periods,
        'currency'=>strtolower($pick('BD_STRIPE_CURRENCY','BD_STRIPE_CURRENCY','bd_stripe_currency') ?: 'usd'),
    ];
}
function bd_stripe_configured(): bool { $c=bd_stripe_config(); return $c['webhook_secret']!==''; }
function bd_stripe_misconfigured(): string {
    $c=bd_stripe_config();
    if($c['mode']==='test'&&str_starts_with($c['secret_key'],'sk_live_')) return 'live_key_in_test_mode';
    if($c['mode']==='test'&&str_starts_with($c['secret_key'],'rk_live_')) return 'live_key_in_test_mode';
    if($c['mode']==='live'&&(str_starts_with($c['secret_key'],'sk_test_')||str_starts_with($c['secret_key'],'rk_test_'))) return 'test_key_in_live_mode';
    if($c['webhook_secret']!==''&&!str_starts_with($c['webhook_secret'],'whsec_')) return 'bad_webhook_secret_shape';
    return '';
}
function bd_stripe_client(): string { $c=bd_stripe_config(); return $c['secret_key']; }

/** Event ids already handled. Keeps a bounded list, newest last. */
function bd_stripe_seen(string $id): bool { return in_array($id,(array)get_option('bd_stripe_event_ids',[]),true); }
function bd_stripe_mark_seen(string $id): void {
    $ids=(array)get_option('bd_stripe_event_ids',[]); $ids[]=$id;
    update_option('bd_stripe_event_ids',array_slice($ids,-300),false);
}
/** Customer id => user id from bd_customer user meta, plus the legacy option as a read-only fallback. */
function bd_stripe_customers(): array {
    global $wpdb;
    $m=[];
    $rows=$wpdb->get_results($wpdb->prepare("SELECT user_id,meta_value FROM {$wpdb->usermeta} WHERE meta_key=%s AND meta_value<>''",'bd_customer'),ARRAY_A)?:[];
    foreach($rows as $r){ $c=trim((string)$r['meta_value']); $u=(int)$r['user_id']; if($c!==''&&$u>0&&!isset($m[$c])) $m[$c]=$u; }
    $legacy=get_option('bd_stripe_customers',[]);
    if(is_array($legacy)) foreach($legacy as $c=>$u){ $c=trim((string)$c); $u=(int)$u; if($c!==''&&$u>0&&!isset($m[$c])) $m[$c]=$u; }
    return $m;
}
function bd_stripe_customer_linked(int $uid): bool {
    if($uid<1) return false;
    if(trim((string)get_user_meta($uid,'bd_customer',true))!=='') return true;
    $legacy=get_option('bd_stripe_customers',[]);
    return is_array($legacy)&&in_array($uid,array_map('intval',$legacy),true);
}

/** Bounded outcome log for the Readers admin screen. Newest last. */
function bd_stripe_log_outcome(array $row): void {
    if(empty($row['outcome'])) return;
    $row += ['at'=>time()];
    $log=(array)get_option('bd_stripe_outcomes',[]);
    $log[]=$row;
    update_option('bd_stripe_outcomes',array_slice($log,-200),false);
}
/** Newest first. */
function bd_stripe_outcomes(int $limit=50): array {
    $log=array_reverse((array)get_option('bd_stripe_outcomes',[]));
    return array_slice($log,0,max(1,$limit));
}
function bd_stripe_link_customer(string $customer,int $uid): void {
    if($customer===''||$uid<1) return;
    $customer=trim($customer);
    if($customer===''||!get_userdata($uid)) return;
    update_user_meta($uid,'bd_customer',$customer);
}
function bd_stripe_user_for(string $customer,int $userId=0): int {
    $customer=trim($customer);
    if($userId>0&&get_userdata($userId)){ if($customer!=='') bd_stripe_link_customer($customer,$userId); return $userId; }
    if($customer==='') return 0;
    // bd_customer user meta is the source of truth; accept it only when exactly one user owns this customer id.
    $users=get_users(['meta_key'=>'bd_customer','meta_value'=>$customer,'number'=>2,'fields'=>'ID']);
    if(count($users)===1){ bd_stripe_link_customer($customer,(int)$users[0]); return (int)$users[0]; }
    if(count($users)>1){ bd_audit(0,'stripe:'.$customer,'ambiguous_customer','denied'); return 0; }
    // Read-only legacy fallback for links not yet migrated to user meta.
    $legacy=get_option('bd_stripe_customers',[]);
    if(is_array($legacy)&&isset($legacy[$customer])){
        $uid=(int)$legacy[$customer];
        if($uid>0&&get_userdata($uid)){
            if(trim((string)get_user_meta($uid,'bd_customer',true))==='') update_user_meta($uid,'bd_customer',$customer);
            return $uid;
        }
    }
    return 0;
}

/**
 * Handle one Stripe webhook. Returns an array or WP_Error, like the REST routes.
 */
function bd_stripe_handle(WP_REST_Request $r): array|WP_Error {
    if(!bd_stripe_configured()) return new WP_Error('bd_stripe_not_configured','Stripe webhook secret is not set',['status'=>503]);
    $bad=bd_stripe_misconfigured();
    if($bad!=='') return new WP_Error('bd_stripe_'.$bad,$bad,['status'=>503]);

    $body=$r->get_body(); $header=(string)$r->get_header('stripe-signature');
    $c=bd_stripe_config();
    if(!StripeSignature::verify($body,$header,$c['webhook_secret'],time())){
        bd_audit(0,'stripe:webhook','signature','denied');
        bd_stripe_log_outcome(['id'=>'','outcome'=>'bad_signature']);
        return new WP_Error('bd_stripe_bad_signature','Bad Stripe signature',['status'=>400]);
    }
    $event=json_decode($body,true);
    if(!is_array($event)) return new WP_Error('bd_stripe_bad_json','Bad JSON',['status'=>400]);
    return bd_stripe_apply_event($event,'webhook');
}

/**
 * Apply one Stripe event: dedupe, normalize, link the customer, apply order,
 * write the entitlement. Shared by the webhook, daily reconciliation and backfill.
 */
function bd_stripe_apply_event(array $event,string $source='webhook'): array {
    $id=(string)($event['id']??'');
    $type=(string)($event['type']??'');
    // Guest support (coffee) payments do not need a reader account.
    if($type==='checkout.session.completed' && function_exists('bd_support_mark_paid_from_event')){
        $obj=(array)($event['data']['object']??[]);
        $meta=(array)($obj['metadata']??[]);
        if(($meta['bd_type']??'')==='support'){
            if($id!==''){ if(bd_stripe_seen($id)){ bd_stripe_log_outcome(['id'=>$id,'outcome'=>'replay','type'=>$type]); return ['ok'=>true,'replay'=>true,'id'=>$id,'type'=>$type]; } }
            $out=bd_support_mark_paid_from_event($event);
            if($id!=='') bd_stripe_mark_seen($id);
            bd_stripe_log_outcome(['id'=>$id,'outcome'=>'support_paid','type'=>$type]);
            if(function_exists('bd_audit')) bd_audit(0,'stripe:'.$id,'support_paid','ok');
            return array_merge(['ok'=>true,'type'=>$type],$out);
        }
    }
    if($id!==''){ if(bd_stripe_seen($id)){ bd_stripe_log_outcome(['id'=>$id,'outcome'=>'replay','type'=>$type]); return ['ok'=>true,'replay'=>true,'id'=>$id,'type'=>$type]; } }
    $norm=StripeEvent::normalize($event);
    if($norm===null){ if($id!=='') bd_stripe_mark_seen($id); bd_stripe_log_outcome(['id'=>$id,'outcome'=>'ignored','type'=>$type]); return ['ok'=>true,'ignored'=>true,'id'=>$id,'type'=>$type]; }

    $uid=bd_stripe_user_for((string)$norm['customer'],(int)($norm['user_id']??0));
    if($uid===0){
        if($id!=='') bd_stripe_mark_seen($id);
        if(function_exists('bd_queue_job')) bd_queue_job('stripe_event',(string)$norm['customer'],['event'=>$norm,'type'=>$type]);
        bd_audit(0,'stripe:'.$id,'unlinked','ok');
        bd_stripe_log_outcome(['id'=>$id,'outcome'=>'unlinked','customer'=>(string)$norm['customer'],'type'=>$type]);
        return ['ok'=>true,'unlinked'=>true,'id'=>$id];
    }

    $last=get_user_meta($uid,'bd_stripe_last_event',true); $last=is_array($last)?$last:[];
    if(($last['occurred_at']??0)>(int)$norm['occurred_at']){
        if($id!=='') bd_stripe_mark_seen($id);
        bd_audit($uid,'stripe:'.$id,'stale','ok');
        bd_stripe_log_outcome(['id'=>$id,'outcome'=>'stale','user_id'=>$uid,'type'=>$type]);
        return ['ok'=>true,'stale'=>true,'id'=>$id,'state'=>[ 'plan'=>(string)get_user_meta($uid,'bd_plan',true),'status'=>(string)get_user_meta($uid,'bd_subscription_status',true) ]];
    }

    $plan=(string)($norm['plan']??''); if($plan==='') $plan=(string)get_user_meta($uid,'bd_plan',true) ?: 'free';
    $status=(string)$norm['status'];
    bd_apply_entitlement($uid,$plan,$status,(string)$norm['customer']);
    $until=(int)($norm['until']??0);
    if($until>0&&$status==='active') update_user_meta($uid,'bd_access_until',gmdate('Y-m-d H:i:s',$until));
    update_user_meta($uid,'bd_stripe_last_event',['id'=>$id,'type'=>$type,'kind'=>$norm['kind'],'occurred_at'=>(int)$norm['occurred_at']]);
    if($id!=='') bd_stripe_mark_seen($id);
    bd_audit($uid,'stripe:'.$id,(string)$norm['kind'].':'.$status,'ok');
    bd_stripe_log_outcome(['id'=>$id,'outcome'=>'applied','user_id'=>$uid,'plan'=>$plan,'status'=>$status,'type'=>$type]);
    return ['ok'=>true,'applied'=>true,'id'=>$id,'user_id'=>$uid,'plan'=>$plan,'status'=>$status];
}

/* --- Stripe API transport, reconciliation and backfill --- */

/**
 * One GET request to the Stripe API. Returns the decoded body, null on error.
 * A test filter `bd_stripe_api_get` may return the same shape for fixtures.
 */
function bd_stripe_api_get(string $path,array $params): ?array {
    $via=apply_filters('bd_stripe_api_get',null,$path,$params);
    if(is_array($via)) return $via;
    $c=bd_stripe_config();
    if($c['mode']==='test'&&str_starts_with($c['secret_key'],'sk_live_')) return null;
    if($c['secret_key']===''||bd_stripe_misconfigured()!=='') return null;
    $url='https://api.stripe.com/v1/'.$path.'?'.http_build_query($params);
    $res=wp_remote_get($url,['timeout'=>20,'headers'=>['Authorization'=>'Basic '.base64_encode($c['secret_key'].':')]]);
    if(is_wp_error($res)) return null;
    $body=json_decode(wp_remote_retrieve_body($res),true);
    return is_array($body)?$body:null;
}

/** Apply a list of Stripe events oldest-first. Returns counts. */
function bd_stripe_apply_list(array $events,string $source): array {
    $events=array_values(array_filter($events,'is_array'));
    usort($events,fn($a,$b)=>(int)($a['created']??0) <=> (int)($b['created']??0));
    $out=['checked'=>0,'applied'=>0,'ignored'=>0,'unlinked'=>0,'stale'=>0,'replay'=>0];
    foreach($events as $event){
        $r=bd_stripe_apply_event($event,$source);
        $out['checked']++;
        foreach(['applied','ignored','unlinked','stale','replay'] as $k) if(!empty($r[$k])) $out[$k]++;
    }
    return $out;
}

function bd_stripe_reconcile_last(): array { $v=get_option('bd_stripe_last_reconcile',null); return is_array($v)?$v:[]; }
function bd_stripe_reconcile_due(): bool {
    $last=bd_stripe_reconcile_last();
    if(empty($last['at'])) return true;
    $t=strtotime((string)$last['at']);
    return $t===false||$t<current_time('timestamp')-86400;
}
function bd_stripe_reconcile_write(array $out): array {
    $out['at']=current_time('mysql');
    update_option('bd_stripe_last_reconcile',$out,false);
    bd_audit(0,'stripe:reconcile','run',(string)($out['status']??'ok'));
    return $out;
}

/**
 * Daily job: list Stripe events newer than the cursor and apply them.
 * A paying reader cannot stay locked out because the site was down.
 */
function bd_stripe_reconcile(): array {
    $c=bd_stripe_config();
    if($c['secret_key']==='') return bd_stripe_reconcile_write(['status'=>'not_configured','applied'=>0,'checked'=>0]);
    $bad=bd_stripe_misconfigured(); if($bad!=='') return bd_stripe_reconcile_write(['status'=>'misconfigured','error'=>$bad,'applied'=>0,'checked'=>0]);
    $cursor=(int)get_option('bd_stripe_reconcile_cursor',0);
    $applied=0; $checked=0; $max=$cursor; $pages=0; $after=null;
    while($pages<10){
        $params=['limit'=>100];
        if($cursor>0) $params['created[gt]']=$cursor;
        if($after!==null) $params['starting_after']=$after;
        $page=bd_stripe_api_get('events',$params);
        if($page===null) return bd_stripe_reconcile_write(['status'=>'error','error'=>'api_unreachable','applied'=>$applied,'checked'=>$checked,'cursor'=>$max]);
        $data=is_array($page['data']??null)?$page['data']:[];
        if($data===[]) break;
        $list=bd_stripe_apply_list($data,'api');
        $applied+=$list['applied']; $checked+=$list['checked'];
        foreach($data as $event){ $t=(int)($event['created']??0); if($t>$max) $max=$t; }
        $pages++;
        if(empty($page['has_more'])) break;
        $last=$data[count($data)-1];
        $after=(string)($last['id']??'');
        if($after==='') break;
    }
    if($max>$cursor) update_option('bd_stripe_reconcile_cursor',$max,false);
    return bd_stripe_reconcile_write(['status'=>'ok','applied'=>$applied,'checked'=>$checked,'cursor'=>$max]);
}

/** Manual backfill: fetch every event for one customer (newest 100) and apply. */
function bd_stripe_backfill(string $customer): array {
    $customer=trim($customer);
    $out=['customer'=>$customer,'checked'=>0,'applied'=>0,'ignored'=>0,'unlinked'=>0,'stale'=>0,'replay'=>0];
    $page=bd_stripe_api_get('events',['customer'=>$customer,'limit'=>100]);
    if($page===null) return array_merge(['status'=>'error','error'=>'api_unreachable'],$out);
    $data=is_array($page['data']??null)?$page['data']:[];
    $list=bd_stripe_apply_list($data,'api');
    $out=array_merge($out,['status'=>'ok'],$list);
    $all=get_option('bd_stripe_last_backfill',[]); $all=is_array($all)?$all:[];
    $all[$customer]=['at'=>current_time('mysql'),'applied'=>$list['applied'],'checked'=>$list['checked']];
    update_option('bd_stripe_last_backfill',$all,false);
    bd_audit(0,'stripe:backfill:'.$customer,'run',$list['applied'].' applied of '.$list['checked']);
    return $out;
}

function bd_stripe_can_backfill(): bool {
    return function_exists('bd_rest_can_admin')?bd_rest_can_admin():current_user_can('manage_options');
}
add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','billing/backfill',[
        ['methods'=>'POST','callback'=>'bd_rest_stripe_backfill','permission_callback'=>'bd_stripe_can_backfill'],
    ]);
});
function bd_rest_stripe_backfill(WP_REST_Request $r): array|WP_Error {
    $customer=trim((string)($r->get_param('customer')??''));
    if(!str_starts_with($customer,'cus_')) return new WP_Error('bd_bad_request','customer must start with cus_',['status'=>400]);
    return bd_stripe_backfill($customer);
}

/* --- Checkout and Portal sessions --- */

/** One POST request to the Stripe API. Same filter override as the GET transport. */
function bd_stripe_api_post(string $path,array $params): ?array {
    $via=apply_filters('bd_stripe_api_post',null,$path,$params);
    if(is_array($via)) return $via;
    $c=bd_stripe_config();
    if($c['mode']==='test'&&str_starts_with($c['secret_key'],'sk_live_')) return null;
    if($c['secret_key']===''||bd_stripe_misconfigured()!=='') return null;
    $res=wp_remote_post('https://api.stripe.com/v1/'.$path,[
        'timeout'=>20,
        'headers'=>['Authorization'=>'Basic '.base64_encode($c['secret_key'].':')],
        'body'=>http_build_query($params,'','&'),
    ]);
    if(is_wp_error($res)) return null;
    $body=json_decode(wp_remote_retrieve_body($res),true);
    return is_array($body)?$body:null;
}

use EclecticEdition\BlankDesk\StripeBilling;

function bd_billing_adapter(): StripeBilling {
    return new StripeBilling(bd_stripe_client(),function(string $method,string $path,array $params){
        return bd_stripe_api_post($path,$params);
    });
}

/** The reader's Stripe customer id, created on first use. Existing meta wins. */
function bd_billing_ensure_customer(int $uid): string {
    $customer=(string)get_user_meta($uid,'bd_customer',true);
    if(str_starts_with($customer,'cus_')) return $customer;
    $u=get_userdata($uid); if(!$u) return '';
    $res=bd_stripe_api_post('customers',['email'=>$u->user_email,'name'=>$u->display_name]);
    $id=(string)($res['id']??'');
    if(!str_starts_with($id,'cus_')) return '';
    update_user_meta($uid,'bd_customer',$id);
    bd_stripe_link_customer($id,$uid);
    return $id;
}

function bd_billing_checkout(int $uid,string $plan): array {
    $c=bd_stripe_config(); $plan=sanitize_key($plan);
    if($c['secret_key']==='') return ['error'=>'not_configured'];
    $bad=bd_stripe_misconfigured(); if($bad!=='') return ['error'=>$bad];
    $amount=(int)($c['prices'][$plan]??0);
    if($amount<=0) return ['error'=>'no_price'];
    $customer=bd_billing_ensure_customer($uid);
    if($customer==='') return ['error'=>'no_customer'];
    $urls=[
        'success'=>bd_account_url('dashboard').'?bd_checkout=paid&session_id={CHECKOUT_SESSION_ID}',
        'cancel'=>bd_account_url('dashboard').'?bd_checkout=cancelled',
    ];
    $period=(string)($c['periods'][$plan]??($plan==='annual'?'year':'month'));
    return bd_billing_adapter()->checkout($customer,$plan,['amount'=>$amount,'currency'=>$c['currency'],'urls'=>$urls,'metadata'=>['bd_user_id'=>strval($uid)],'period'=>$period]);
}

function bd_billing_portal(int $uid): array {
    $c=bd_stripe_config();
    if($c['secret_key']==='') return ['error'=>'not_configured'];
    $bad=bd_stripe_misconfigured(); if($bad!=='') return ['error'=>$bad];
    $customer=bd_billing_ensure_customer($uid);
    if($customer==='') return ['error'=>'no_customer'];
    return bd_billing_adapter()->portal($customer);
}

function bd_billing_can_pay(): bool { return is_user_logged_in(); }

add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','billing/checkout',[
        ['methods'=>'POST','callback'=>'bd_rest_billing_checkout','permission_callback'=>'bd_billing_can_pay'],
    ]);
    register_rest_route('blank-desk/v1','billing/portal',[
        ['methods'=>'POST','callback'=>'bd_rest_billing_portal','permission_callback'=>'bd_billing_can_pay'],
    ]);
});

function bd_rest_billing_checkout(WP_REST_Request $r): array|WP_Error {
    $plan=sanitize_key((string)($r->get_param('plan')??''));
    $out=bd_billing_checkout(get_current_user_id(),$plan);
    if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],$out['error'],['status'=>in_array($out['error'],['not_configured','live_key_in_test_mode'],true)?503:($out['error']==='no_price'?400:502)]);
    return $out;
}
function bd_rest_billing_portal(WP_REST_Request $r): array|WP_Error {
    $out=bd_billing_portal(get_current_user_id());
    if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],$out['error'],['status'=>in_array($out['error'],['not_configured','live_key_in_test_mode'],true)?503:502]);
    return $out;
}

/* --- Refunds and prices (FU-002) --- */

/** Price in cents for one plan from config. 0 means unknown. */
function bd_stripe_price_for(string $plan): int {
    $c=bd_stripe_config();
    $plan=sanitize_key($plan);
    return (int)($c['prices'][$plan]??0);
}

/** Configured prices as plan=>cents. */
function bd_billing_prices(): array {
    $c=bd_stripe_config();
    return (array)($c['prices']??[]);
}

/** Create a refund for a payment intent or charge. Amount 0 means full refund. */
function bd_stripe_refund(string $paymentIntent,string $charge='',int $amount=0,string $reason=''): array {
    $c=bd_stripe_config();
    if($c['secret_key']==='') return ['error'=>'not_configured'];
    $bad=bd_stripe_misconfigured(); if($bad!=='') return ['error'=>$bad];
    $paymentIntent=trim($paymentIntent); $charge=trim($charge);
    if($paymentIntent===''&&$charge==='') return ['error'=>'no_payment'];
    $params=[];
    if($paymentIntent!=='') $params['payment_intent']=$paymentIntent;
    elseif($charge!=='') $params['charge']=$charge;
    if($amount>0) $params['amount']=$amount;
    if($reason!=='') $params['reason']=sanitize_key($reason);
    $res=bd_stripe_api_post('refunds',$params);
    if(!is_array($res)||empty($res['id'])) return ['error'=>'api_failed'];
    $uid=0;
    if($paymentIntent!==''){
        // best-effort link via payment intent metadata not available here; audit as system
    }
    bd_audit(0,'stripe:refund:'.(string)$res['id'],'created','ok');
    bd_stripe_log_outcome(['id'=>(string)$res['id'],'outcome'=>'refund','amount'=>(int)($res['amount']??$amount)]);
    return ['id'=>(string)$res['id'],'status'=>(string)($res['status']??''),'amount'=>(int)($res['amount']??$amount),'currency'=>(string)($res['currency']??$c['currency'])];
}

function bd_billing_refund(string $paymentIntent,string $charge='',int $amount=0,string $reason=''): array {
    return bd_stripe_refund($paymentIntent,$charge,$amount,$reason);
}

function bd_billing_can_refund(): bool { return current_user_can('manage_options'); }

add_action('rest_api_init',function(){
    register_rest_route('blank-desk/v1','billing/refund',[
        ['methods'=>'POST','callback'=>'bd_rest_billing_refund','permission_callback'=>'bd_billing_can_refund'],
    ]);
    register_rest_route('blank-desk/v1','billing/prices',[
        ['methods'=>'GET','callback'=>'bd_rest_billing_prices','permission_callback'=>function(){ return is_user_logged_in(); }],
    ]);
});

function bd_rest_billing_refund(WP_REST_Request $r): array|WP_Error {
    $out=bd_billing_refund(
        trim((string)($r->get_param('payment_intent')??'')),
        trim((string)($r->get_param('charge')??'')),
        (int)($r->get_param('amount')??0),
        (string)($r->get_param('reason')??'')
    );
    if(isset($out['error'])) return new WP_Error('bd_'.$out['error'],$out['error'],['status'=>in_array($out['error'],['not_configured','live_key_in_test_mode'],true)?503:400]);
    return $out;
}
function bd_rest_billing_prices(WP_REST_Request $r): array {
    return ['prices'=>bd_billing_prices(),'currency'=>bd_stripe_config()['currency']];
}

/** Save Stripe settings from the Readers admin screen. Empty key fields keep the stored value. */
function bd_stripe_settings_save(array $in): array {
    $mode=(string)($in['mode']??'')==='live'?'live':'test';
    $secret=trim(sanitize_text_field((string)($in['secret_key']??'')));
    $webhook=trim(sanitize_text_field((string)($in['webhook_secret']??'')));
    if($secret!==''&&!preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9_]+$/',$secret)) return ['error'=>'bad_secret_key'];
    if($secret!==''){
        $keyMode=str_contains($secret,'_live_')?'live':'test';
        if($keyMode!==$mode) return ['error'=>'key_mode_mismatch'];
    }
    if($webhook!==''&&!str_starts_with($webhook,'whsec_')) return ['error'=>'bad_webhook_secret'];
    update_option('bd_stripe_mode',$mode,false);
    if($secret!=='') update_option('bd_stripe_secret_key',$secret,false);
    if($webhook!=='') update_option('bd_stripe_webhook_secret',$webhook,false);
    $currency=strtolower(preg_replace('/[^A-Za-z]/','',(string)($in['currency']??'')));
    if(strlen($currency)!==3) $currency='usd';
    update_option('bd_stripe_currency',$currency,false);
    $prices=[]; $periods=[];
    foreach(['digital','premium','annual'] as $plan){
        $cents=max(0,(int)($in['price'][$plan]??0));
        if($cents>0) $prices[$plan]=$cents;
        $period=((string)($in['period'][$plan]??''))==='year'?'year':'month';
        $periods[$plan]=$period;
    }
    update_option('bd_stripe_prices',$prices,false);
    update_option('bd_stripe_periods',$periods,false);
    if(function_exists('bd_audit')) bd_audit(0,'stripe:settings','save','ok');
    return ['ok'=>true];
}

/* Dashboard forms. POST to admin-post and redirect to the provider page. */
add_action('admin_post_bd_buy',function(){
    check_admin_referer('bd_buy');
    if(!is_user_logged_in()) wp_die('Not logged in',403);
    $out=bd_billing_checkout(get_current_user_id(),sanitize_key((string)($_POST['plan']??'')));
    if(isset($out['error'])||empty($out['url'])) wp_safe_redirect(add_query_arg('bd_checkout','error',bd_account_url('dashboard')));
    else wp_safe_redirect((string)$out['url']);
    exit;
});
add_action('admin_post_bd_manage',function(){
    check_admin_referer('bd_manage');
    if(!is_user_logged_in()) wp_die('Not logged in',403);
    $out=bd_billing_portal(get_current_user_id());
    if(isset($out['error'])||empty($out['url'])) wp_safe_redirect(add_query_arg('bd_checkout','error',bd_account_url('dashboard')));
    else wp_safe_redirect((string)$out['url']);
    exit;
});

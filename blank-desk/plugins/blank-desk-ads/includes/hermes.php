<?php
/**
 * Blank Desk Ads: Hermes / MCP command registration. The theme never holds ad
 * data; every read and write below is served by this global plugin.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

add_action('plugins_loaded',function(): void {
    if(!function_exists('bd_hermes_register_command')) return;
    $errToWp=function(array $out): WP_Error {
        $code=(string)($out['error']??'error');
        $status=match($code){'not_found'=>404,'denied','not_approver','own_placement'=>403,'check_failed','already_approved','already_rejected','not_paid','already_paid','stripe_failed','stripe_unreachable'=>409,default=>400};
        return new WP_Error('bd_'.$code,$code,['status'=>$status,'detail'=>$out['detail']??null,'check'=>$out['check']??null]);
    };

    // --- Placement checks and human approval ---
    bd_hermes_register_command('check-placement',[
        'description'=>'Run the automated ad checks on one placement and store the checklist result.',
        'ability'=>'ads:read','kind'=>'read','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['id'],'properties'=>['id'=>['type'=>'integer','minimum'=>1]]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            $out=bd_ad_verify_placement((int)($args['id']??0),$uid);
            return isset($out['error'])?$errToWp($out):$out;
        },
    ]);
    bd_hermes_register_command('approve-placement',[
        'description'=>'Approve one pending ad placement creative. Human approver action; checks must pass.',
        'ability'=>'ads:approve','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['id'],'properties'=>['id'=>['type'=>'integer','minimum'=>1],'note'=>['type'=>'string'],'dry_run'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            $out=bd_ad_placement_approve((int)($args['id']??0),$uid,(string)($args['note']??''));
            return isset($out['error'])?$errToWp($out):$out;
        },
    ]);
    bd_hermes_register_command('reject-placement',[
        'description'=>'Reject one ad placement creative. Human approver action.',
        'ability'=>'ads:reject','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['id'],'properties'=>['id'=>['type'=>'integer','minimum'=>1],'note'=>['type'=>'string'],'dry_run'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            $out=bd_ad_placement_reject((int)($args['id']??0),$uid,(string)($args['note']??''));
            return isset($out['error'])?$errToWp($out):$out;
        },
    ]);

    // --- Orders, billing and payment ---
    bd_hermes_register_command('ad-order-list',[
        'description'=>'List ad orders with payment and status fields. Read only.',
        'ability'=>'ads:read','kind'=>'read','maps_to'=>'ads',
        'schema'=>['type'=>'object','properties'=>['status'=>['type'=>'string'],'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>200]]],
        'handler'=>function(array $args,int $uid): array {
            $rows=bd_ad_orders_all((int)($args['limit']??50),(string)($args['status']??''));
            $out=[];
            foreach($rows as $o){ $out[]=[
                'id'=>(int)$o['id'],'token'=>(string)$o['token'],'advertiser'=>(string)$o['advertiser'],'email'=>(string)$o['email'],
                'edition'=>(string)$o['edition'],'language'=>(string)$o['language'],'slot'=>(string)$o['slot'],'size'=>(string)$o['size'],
                'amount'=>(int)$o['amount'],'currency'=>(string)$o['currency'],'payment_state'=>(string)$o['payment_state'],
                'status'=>(string)$o['status'],'placement_id'=>(int)$o['placement_id'],'missing'=>bd_ad_order_missing($o),'created_at'=>(string)$o['created_at'],
            ]; }
            return ['ok'=>true,'orders'=>$out];
        },
    ]);
    bd_hermes_register_command('ad-order-get',[
        'description'=>'Read one ad order by id, with missing fields and payment state.',
        'ability'=>'ads:read','kind'=>'read','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['id'],'properties'=>['id'=>['type'=>'integer','minimum'=>1]]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            $o=bd_ad_order_get((int)($args['id']??0)); if(!$o) return $errToWp(['error'=>'not_found']);
            $invoice=(string)($o['invoice_json']??'')!==''?json_decode((string)$o['invoice_json'],true):null;
            return ['ok'=>true,'order'=>$o,'missing'=>bd_ad_order_missing($o),'stripe_ready'=>bd_ad_stripe_ready(),'invoice'=>is_array($invoice)?$invoice:null];
        },
    ]);
    bd_hermes_register_command('ad-order-create',[
        'description'=>'Create one ad order for an advertiser. It starts unpaid and never goes live.',
        'ability'=>'ads:propose','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['advertiser','email','slot'],'properties'=>[
            'advertiser'=>['type'=>'string'],'email'=>['type'=>'string'],'company'=>['type'=>'string'],
            'legal_name'=>['type'=>'string'],'country'=>['type'=>'string'],'tax_id'=>['type'=>'string'],
            'edition'=>['type'=>'string'],'language'=>['type'=>'string'],'slot'=>['type'=>'string'],'size'=>['type'=>'string'],
            'start_at'=>['type'=>'string'],'end_at'=>['type'=>'string'],'link'=>['type'=>'string'],'message'=>['type'=>'string'],
            'amount'=>['type'=>'integer','minimum'=>0],'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            $out=bd_ad_order_create($args,$uid); return isset($out['error'])?$errToWp($out):$out;
        },
    ]);
    bd_hermes_register_command('ad-order-checkout',[
        'description'=>'Create a Stripe Checkout payment link for one order.',
        'ability'=>'ads:propose','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['id'],'properties'=>['id'=>['type'=>'integer','minimum'=>1],'dry_run'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            $out=bd_ad_order_create_checkout((int)($args['id']??0),$uid); return isset($out['error'])?$errToWp($out):$out;
        },
    ]);
    bd_hermes_register_command('ad-order-verify-payment',[
        'description'=>'Ask Stripe if the order Checkout session is paid and mark the order paid when it is.',
        'ability'=>'ads:propose','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['id'],'properties'=>['id'=>['type'=>'integer','minimum'=>1]]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            $out=bd_ad_order_verify_payment((int)($args['id']??0),$uid); return isset($out['error'])?$errToWp($out):$out;
        },
    ]);
    bd_hermes_register_command('ad-order-mark-paid',[
        'description'=>'Record a confirmed manual or bank payment on one order. Operator only.',
        'ability'=>'ads:propose','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['id'],'properties'=>['id'=>['type'=>'integer','minimum'=>1],'note'=>['type'=>'string'],'reference'=>['type'=>'string'],'dry_run'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            if(!function_exists('bd_automation_authorize')&&!user_can($uid,'manage_options')) return $errToWp(['error'=>'denied']);
            if(function_exists('bd_automation_authorize')&&function_exists('bd_has_service')&&bd_has_service($uid)) return $errToWp(['error'=>'denied']);
            $out=bd_ad_order_mark_paid((int)($args['id']??0),$uid,(string)($args['note']??''),'manual',(string)($args['reference']??''));
            return isset($out['error'])?$errToWp($out):$out;
        },
    ]);
    bd_hermes_register_command('ad-creative-upload',[
        'description'=>'Download and check one creative file for an order, or set a WebGL gradient creative. Checks MIME, pixel size and bytes.',
        'ability'=>'ads:propose','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['id'],'properties'=>[
            'id'=>['type'=>'integer','minimum'=>1],'creative_url'=>['type'=>'string'],
            'gradient'=>['type'=>'boolean'],'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            global $wpdb;
            $o=bd_ad_order_get((int)($args['id']??0)); if(!$o) return $errToWp(['error'=>'not_found']);
            if(!empty($args['gradient'])){
                $wpdb->update("{$wpdb->prefix}bd_ad_orders",[
                    'creative_kind'=>'webgl','creative_url'=>'','creative_mime'=>'','creative_width'=>0,'creative_height'=>0,'creative_bytes'=>0,
                    'status'=>($o['payment_state']==='paid'&&in_array((string)$o['status'],['paid','needs_info'],true))?'ready':(string)$o['status'],
                    'updated_at'=>current_time('mysql'),
                ],['id'=>(int)$o['id']]);
                if(function_exists('bd_audit')) bd_audit($uid,'adorder:'.(int)$o['id'],'creative_upload:webgl','ok');
                return ['ok'=>true,'id'=>(int)$o['id'],'kind'=>'webgl'];
            }
            $url=(string)($args['creative_url']??'');
            $fetch=bd_ad_fetch_remote_creative($url);
            if(isset($fetch['error'])) return $errToWp($fetch);
            try {
                $check=bd_ad_validate_creative_file($fetch['tmp'],(string)$o['slot'],(string)$o['size']);
                if(empty($check['ok'])) return $errToWp(['error'=>(string)$check['error'],'detail'=>(string)$check['detail']]);
                $stored=bd_ad_store_creative_file($fetch['tmp'],$check,(string)$o['slot']);
                if(isset($stored['error'])) return $errToWp($stored);
                $update=[
                    'creative_url'=>(string)$stored['file_url'],'creative_kind'=>(string)$check['kind'],'creative_mime'=>(string)$check['mime'],
                    'creative_width'=>(int)$check['width'],'creative_height'=>(int)$check['height'],'creative_bytes'=>(int)$check['bytes'],
                    'updated_at'=>current_time('mysql'),
                ];
                if(($o['payment_state']??'')==='paid'&&in_array((string)$o['status'],['paid','needs_info'],true)) $update['status']='ready';
                $wpdb->update("{$wpdb->prefix}bd_ad_orders",$update,['id'=>(int)$o['id']]);
                bd_ad_creative_log((int)$o['id'],0,$check,(string)$stored['file_url'],$uid);
                if(function_exists('bd_audit')) bd_audit($uid,'adorder:'.(int)$o['id'],'creative_upload','ok');
                return ['ok'=>true,'id'=>(int)$o['id'],'file_url'=>(string)$stored['file_url'],'kind'=>(string)$check['kind'],'mime'=>(string)$check['mime'],'width'=>(int)$check['width'],'height'=>(int)$check['height'],'bytes'=>(int)$check['bytes']];
            } finally { @unlink((string)$fetch['tmp']); }
        },
    ]);
    bd_hermes_register_command('ad-order-place',[
        'description'=>'Create a pending placement from a paid order with a checked creative. A human approver must still approve it.',
        'ability'=>'ads:propose','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['id'],'properties'=>['id'=>['type'=>'integer','minimum'=>1],'dry_run'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            $out=bd_ad_order_place((int)($args['id']??0),$uid); return isset($out['error'])?$errToWp($out):$out;
        },
    ]);
    bd_hermes_register_command('ad-order-reply',[
        'description'=>'Send one reply email to the advertiser and store it on the order.',
        'ability'=>'ads:propose','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['id','message'],'properties'=>['id'=>['type'=>'integer','minimum'=>1],'subject'=>['type'=>'string'],'message'=>['type'=>'string'],'dry_run'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            $out=bd_ad_order_reply((int)($args['id']??0),$uid,(string)($args['subject']??''),(string)($args['message']??''));
            return isset($out['error'])?$errToWp($out):$out;
        },
    ]);

    bd_hermes_register_command('ad-order-billing',[
        'description'=>'Build and store the billing and tax record (invoice number, net, tax, gross, legal fields) for one paid ad order.',
        'ability'=>'ads:propose','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','required'=>['id'],'properties'=>['id'=>['type'=>'integer','minimum'=>1],'dry_run'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            $out=bd_ad_order_billing((int)($args['id']??0),$uid); return isset($out['error'])?$errToWp($out):$out;
        },
    ]);
    bd_hermes_register_command('ad-calendar',[
        'description'=>'Read the ad calendar: which slots are occupied on each day of a month, with optional desk and language filter.',
        'ability'=>'ads:read','kind'=>'read','maps_to'=>'ads',
        'schema'=>['type'=>'object','properties'=>[
            'month'=>['type'=>'string'],'edition'=>['type'=>'string'],'language'=>['type'=>'string'],
        ]],
        'handler'=>function(array $args,int $uid): array {
            return ['ok'=>true,'calendar'=>bd_ad_calendar((string)($args['month']??''),(string)($args['edition']??''),(string)($args['language']??''))];
        },
    ]);
    bd_hermes_register_command('ad-schedule-check',[
        'description'=>'Check which approved ads are live, upcoming or ended. With apply=true turn booked ads on and ended ads off, and write the log.',
        'ability'=>'ads:propose','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','properties'=>['apply'=>['type'=>'boolean']]],
        'handler'=>function(array $args,int $uid): array {
            return bd_ad_schedule_check(!empty($args['apply']),$uid);
        },
    ]);

    // --- Statistics and settings ---
    bd_hermes_register_command('ad-stats',[
        'description'=>'Read ad statistics and CTR by day, desk, language, slot and campaign. No IP or user agent data.',
        'ability'=>'ads:read','kind'=>'read','maps_to'=>'ads',
        'schema'=>['type'=>'object','properties'=>[
            'days'=>['type'=>'integer','minimum'=>1,'maximum'=>365],'from'=>['type'=>'string'],'to'=>['type'=>'string'],
            'edition'=>['type'=>'string'],'language'=>['type'=>'string'],'slot'=>['type'=>'string'],'campaign'=>['type'=>'string'],
        ]],
        'handler'=>function(array $args,int $uid): array {
            $r=bd_ad_stats_query($args);
            return ['ok'=>true,'from'=>$r['from'],'to'=>$r['to'],'totals'=>$r['totals'],'rows'=>$r['rows']];
        },
    ]);
    bd_hermes_register_command('ad-settings-save',[
        'description'=>'Save ad desk settings: contact email, prices, billing and tax text, policy text, page text and default watch time.',
        'ability'=>'ads:propose','kind'=>'write','maps_to'=>'ads',
        'schema'=>['type'=>'object','properties'=>[
            'contact_email'=>['type'=>'string'],'investor_email'=>['type'=>'string'],'currency'=>['type'=>'string'],
            'tax_rate'=>['type'=>'number','minimum'=>0,'maximum'=>100],'invoice_prefix'=>['type'=>'string'],
            'legal_company_name'=>['type'=>'string'],'legal_address'=>['type'=>'string'],'bank_details'=>['type'=>'string'],
            'investor_letter'=>['type'=>'string'],
            'billing_note'=>['type'=>'string'],'tax_note'=>['type'=>'string'],'payment_instructions'=>['type'=>'string'],
            'payment_link'=>['type'=>'string'],'policy_text'=>['type'=>'string'],'advertise_intro'=>['type'=>'string'],
            'advertise_steps'=>['type'=>'string'],'investors_intro'=>['type'=>'string'],'investors_steps'=>['type'=>'string'],
            'float_seconds'=>['type'=>'integer','minimum'=>3,'maximum'=>60],'prices'=>['type'=>'array'],'dry_run'=>['type'=>'boolean'],
        ]],
        'handler'=>function(array $args,int $uid) use($errToWp): array|WP_Error {
            $out=bd_ad_settings_save($uid,$args); return isset($out['error'])?$errToWp($out):$out;
        },
    ]);
},20);

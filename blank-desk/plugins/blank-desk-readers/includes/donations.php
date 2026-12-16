<?php
/** Donations and guest support payments. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_donation_tiers(): array {
    return get_option('bd_donation_tiers',['supporter'=>500,'patron'=>2000,'benefactor'=>10000]) ?: ['supporter'=>500,'patron'=>2000,'benefactor'=>10000];
}
function bd_donation_create(int $uid,int $amountCents,string $tier=''): array {
    if($amountCents<100) return ['error'=>'min_amount'];
    $all=get_option('bd_donations',[])?:[];
    $id=count($all)+1;
    $all[]=['id'=>$id,'user_id'=>$uid,'amount_cents'=>$amountCents,'tier'=>sanitize_key($tier),'at'=>time()];
    update_option('bd_donations',$all,false);
    bd_audit($uid,'donation:'.$id,'created','ok');
    return ['ok'=>true,'id'=>$id];
}
function bd_donations_for_user(int $uid): array {
    $out=[];
    foreach((get_option('bd_donations',[])?:[]) as $d){ if(is_array($d) && (int)($d['user_id']??0)===$uid) $out[]=$d; }
    return $out;
}
function bd_donations_total(): int {
    $t=0;
    foreach((get_option('bd_donations',[])?:[]) as $d){ if(is_array($d)) $t+=(int)($d['amount_cents']??0); }
    return $t;
}

/* --- Guest support (coffee) payments --- */

function bd_support_payments(): array {
    $v=get_option('bd_support_payments',[]);
    return is_array($v)?$v:[];
}
function bd_support_save_payments(array $rows): void {
    update_option('bd_support_payments',array_values($rows),false);
}
function bd_support_get(int $id=0,string $sessionId=''): ?array {
    foreach(bd_support_payments() as $r){
        if($id>0 && (int)($r['id']??0)===$id) return $r;
        if($sessionId!=='' && (string)($r['stripe_session_id']??'')===$sessionId) return $r;
    }
    return null;
}
function bd_support_update(int $id,string $sessionId,array $patch): bool {
    $rows=bd_support_payments();
    foreach($rows as $i=>$r){
        $match=($id>0 && (int)($r['id']??0)===$id) || ($sessionId!=='' && (string)($r['stripe_session_id']??'')===$sessionId);
        if($match){
            foreach($patch as $k=>$v) $rows[$i][$k]=$v;
            bd_support_save_payments($rows);
            return true;
        }
    }
    return false;
}

function bd_support_create_pending(array $in): array {
    $email=sanitize_email((string)($in['email']??''));
    if(!is_email($email)) return ['error'=>'bad_email'];
    $name=sanitize_text_field((string)($in['name']??''));
    if($name==='') return ['error'=>'name_required'];
    $amount=(int)($in['amount_cents']??0);
    if($amount<100 || $amount>1000000) return ['error'=>'bad_amount'];
    $currency=strtolower((string)($in['currency']??''));
    if($currency==='') $currency=strtolower((string)(bd_stripe_config()['currency']??'usd'));
    if($currency==='') $currency='usd';
    $public=!empty($in['public']);
    $message=sanitize_textarea_field((string)($in['message']??''));
    $message=substr($message,0,200);
    $rows=bd_support_payments();
    $id=count($rows)+1;
    $ids=array_column($rows,'id');
    while(in_array($id,$ids,true)) $id++;
    $record=[
        'id'=>$id,
        'email'=>$email,
        'name'=>$name,
        'display_name'=>$public?$name:'',
        'amount_cents'=>$amount,
        'currency'=>$currency,
        'type'=>'one_time',
        'tier'=>'coffee',
        'status'=>'pending',
        'public'=>$public,
        'message'=>$message,
        'stripe_session_id'=>'',
        'stripe_payment_intent'=>'',
        'receipt_sent'=>false,
        'created_at'=>time(),
        'paid_at'=>0,
    ];
    $rows[]=$record;
    bd_support_save_payments($rows);
    return ['ok'=>true,'id'=>$id];
}

function bd_support_checkout(int $id): array {
    $rows=bd_support_payments();
    $idx=null;
    foreach($rows as $i=>$r){ if((int)($r['id']??0)===$id){ $idx=$i; break; } }
    if($idx===null) return ['error'=>'not_found'];
    $r=$rows[$idx];
    if(($r['status']??'')!=='pending') return ['error'=>'not_pending'];
    $c=bd_stripe_config();
    if(($c['secret_key']??'')==='') return ['error'=>'not_configured'];
    $bad=bd_stripe_misconfigured(); if($bad!=='') return ['error'=>$bad];
    $currency=(string)($r['currency']??'');
    if($currency==='') $currency=(string)($c['currency']??'usd');
    if($currency==='') $currency='usd';
    $amount=(int)($r['amount_cents']??0);
    if($amount<100) return ['error'=>'bad_amount'];
    $success=bd_support_thanks_url().'?bd_support=paid&session_id={CHECKOUT_SESSION_ID}';
    $cancel=home_url('/?bd_support=cancelled');
    $params=[
        'mode'=>'payment',
        'line_items'=>[['price_data'=>['currency'=>strtolower($currency),'unit_amount'=>$amount,'product_data'=>['name'=>'Support / coffee']],'quantity'=>1]],
        'success_url'=>$success,
        'cancel_url'=>$cancel,
        'customer_email'=>(string)($r['email']??''),
        'metadata'=>['bd_type'=>'support','bd_support_id'=>(string)$id,'bd_tier'=>'coffee'],
        'payment_intent_data'=>['metadata'=>['bd_type'=>'support','bd_support_id'=>(string)$id]],
    ];
    $res=bd_stripe_api_post('checkout/sessions',$params);
    if(!is_array($res) || empty($res['url'])) return ['error'=>'api_failed'];
    $rows[$idx]['stripe_session_id']=(string)($res['id']??'');
    bd_support_save_payments($rows);
    return ['url'=>(string)$res['url'],'id'=>(string)($res['id']??'')];
}

function bd_support_mark_paid_from_event(array $event): array {
    $obj=(array)($event['data']['object']??[]);
    $meta=(array)($obj['metadata']??[]);
    $supportId=(int)($meta['bd_support_id']??0);
    $sessionId=(string)($obj['id']??'');
    $record=$supportId>0?bd_support_get($supportId):null;
    if($record===null && $sessionId!=='') $record=bd_support_get(0,$sessionId);
    $email=sanitize_email((string)($obj['customer_details']['email']??($obj['customer_email']??'')));
    $amount=(int)($obj['amount_total']??0);
    $currency=strtolower((string)($obj['currency']??''));
    if($currency==='') $currency=strtolower((string)(bd_stripe_config()['currency']??'usd'));
    if($currency==='') $currency='usd';
    $paymentIntent=(string)($obj['payment_intent']??'');
    $now=time();
    if($record!==null){
        if(($record['status']??'')==='paid'){
            return ['ok'=>true,'support_id'=>(int)$record['id'],'replay'=>true];
        }
        bd_support_update((int)$record['id'],$sessionId,[
            'status'=>'paid',
            'email'=>$email!==''?$email:(string)($record['email']??''),
            'amount_cents'=>$amount>0?$amount:(int)($record['amount_cents']??0),
            'currency'=>$currency,
            'stripe_session_id'=>$sessionId!==''?$sessionId:(string)($record['stripe_session_id']??''),
            'stripe_payment_intent'=>$paymentIntent,
            'paid_at'=>$now,
        ]);
        $id=(int)$record['id'];
    } else {
        $rows=bd_support_payments();
        $id=count($rows)+1;
        $ids=array_column($rows,'id');
        while(in_array($id,$ids,true)) $id++;
        $rows[]=[
            'id'=>$id,
            'email'=>$email,
            'name'=>'',
            'display_name'=>'',
            'amount_cents'=>$amount,
            'currency'=>$currency,
            'type'=>'one_time',
            'tier'=>'coffee',
            'status'=>'paid',
            'public'=>false,
            'message'=>'',
            'stripe_session_id'=>$sessionId,
            'stripe_payment_intent'=>$paymentIntent,
            'receipt_sent'=>false,
            'created_at'=>isset($obj['created'])?(int)$obj['created']:$now,
            'paid_at'=>$now,
        ];
        bd_support_save_payments($rows);
    }
    $rec=bd_support_get($id,$sessionId);
    if(is_array($rec) && empty($rec['receipt_sent']) && is_email((string)($rec['email']??''))){
        $amt=(int)($rec['amount_cents']??0);
        $cur=strtoupper((string)($rec['currency']??'usd'));
        $pid=$paymentIntent!==''?$paymentIntent:$sessionId;
        $html=bd_mail_wrap('Thank you for your support',
            '<p>Thank you for your support.</p>'
            .'<p>Amount: '.esc_html(number_format($amt/100,2)).' '.esc_html($cur).'</p>'
            .'<p>Payment reference: '.esc_html($pid).'</p>'
            .'<p>This is a voluntary support payment.</p>'
        );
        $text="Thank you for your support.\nAmount: ".number_format($amt/100,2)." ".$cur."\nPayment reference: ".$pid."\n";
        bd_mail_outbox('support_receipt',(string)$rec['email'],'Thank you for your support',$text,$html,['support_id'=>$id,'payment_intent'=>$pid]);
        bd_support_update($id,$sessionId,['receipt_sent'=>true]);
    }
    if(function_exists('bd_audit')) bd_audit(0,'support:'.$id,'paid','ok');
    return ['ok'=>true,'support_id'=>$id];
}

function bd_support_total_paid(): int {
    $t=0;
    foreach(bd_support_payments() as $r){
        if(($r['status']??'')==='paid') $t+=(int)($r['amount_cents']??0);
    }
    return $t;
}

function bd_support_thanks_url(): string {
    return home_url('/support/thanks/');
}

/* --- Front end --- */

function bd_support_shortcode(): string {
    $msg='';
    if(isset($_GET['bd_support'])){
        $s=sanitize_key((string)$_GET['bd_support']);
        if($s==='paid') $msg='<p>Thank you. Your support is being processed and a receipt will be sent by email.</p>';
        elseif($s==='cancelled') $msg='<p>Support cancelled.</p>';
        elseif($s==='invalid' || $s==='error') $msg='<p>Could not start support. Please try again.</p>';
    }
    $amount=(int)get_option('bd_coffee_amount_cents',500);
    if($amount<100) $amount=500;
    $privacy=get_privacy_policy_url();
    $terms=home_url('/terms-of-support/');
    $h=$msg;
    $h.='<form class="bd-support-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
    $h.='<input type="hidden" name="action" value="bd_coffee_checkout">';
    $h.=wp_nonce_field('bd_coffee_checkout','_wpnonce',true,false);
    $h.='<p><label>Email for receipt<br><input type="email" name="email" required></label></p>';
    $h.='<p><label>Name for receipt<br><input type="text" name="name" required></label></p>';
    $h.='<p><label>Amount (cents)<br><input type="number" name="amount_cents" min="100" max="100000" value="'.esc_attr((string)$amount).'"></label></p>';
    $h.='<p><label><input type="checkbox" name="public" value="1"> Show my name on the supporter wall</label></p>';
    $h.='<p><label>Message (optional)<br><textarea name="message" maxlength="200"></textarea></label></p>';
    $h.='<p><label><input type="checkbox" name="age" value="1" required> I am 18 or older.</label></p>';
    $h.='<p><label><input type="checkbox" name="consent" value="1" required> I accept the <a href="'.esc_url($terms).'">Terms of Support</a> and <a href="'.esc_url($privacy).'">Privacy Policy</a>.</label></p>';
    $h.='<p><button type="submit">Buy a coffee</button></p>';
    $h.='</form>';
    return $h;
}
add_shortcode('bd_coffee', 'bd_support_shortcode');
add_shortcode('bd_support', 'bd_support_shortcode');

function bd_handle_coffee_checkout(): void {
    check_admin_referer('bd_coffee_checkout');
    if(function_exists('bd_rate_limited') && bd_rate_limited('coffee_checkout',20,60,sanitize_email((string)($_POST['email']??'')))){
        wp_safe_redirect(home_url('/?bd_support=error')); exit;
    }
    $email=sanitize_email((string)($_POST['email']??''));
    $name=sanitize_text_field((string)($_POST['name']??''));
    $amount=(int)($_POST['amount_cents']??0);
    $public=!empty($_POST['public']);
    $message=sanitize_textarea_field((string)($_POST['message']??''));
    $consent=!empty($_POST['consent']);
    $age=!empty($_POST['age']);
    if(!is_email($email) || $name==='' || $amount<100 || $amount>100000 || !$consent || !$age){
        wp_safe_redirect(home_url('/?bd_support=invalid')); exit;
    }
    $r=bd_support_create_pending(['email'=>$email,'name'=>$name,'amount_cents'=>$amount,'public'=>$public,'message'=>$message]);
    if(isset($r['error'])){ wp_safe_redirect(home_url('/?bd_support=error')); exit; }
    $out=bd_support_checkout((int)$r['id']);
    if(isset($out['error'])){ wp_safe_redirect(home_url('/?bd_support=error')); exit; }
    wp_safe_redirect((string)$out['url']); exit;
}
add_action('admin_post_bd_coffee_checkout','bd_handle_coffee_checkout');
add_action('admin_post_nopriv_bd_coffee_checkout','bd_handle_coffee_checkout');

/* --- Thank-you page --- */

add_action('init',function(){
    add_rewrite_rule('^support/thanks/?$','index.php?bd_support_page=thanks','top');
});
add_filter('query_vars',function(array $v): array {
    $v[]='bd_support_page';
    $v[]='bd_legal_page';
    $v[]='session_id';
    return $v;
});
add_action('template_redirect',function(){
    if((string)get_query_var('bd_support_page')!=='thanks') return;
    status_header(200);
    nocache_headers();
    get_header();
    echo '<main class="bd-support-thanks"><h1>Thank you for your support</h1><p>Your payment is being processed. A receipt will be sent by email.</p></main>';
    get_footer();
    exit;
},5);

/* --- Legal docs --- */

function bd_legal_doc_path(string $slug): string {
    $candidates = [
        '/bd-docs/' . $slug . '.md',
        dirname(__DIR__, 3) . '/docs/' . $slug . '.md',
    ];
    foreach ($candidates as $c) {
        if (is_string($c) && $c !== '' && is_readable($c)) return $c;
    }
    return '';
}

function bd_legal_markdown_inline(string $s): string {
    $s = esc_html($s);
    $s = preg_replace('/`([^`]+)`/', '<code>$1</code>', $s);
    $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
    $s = preg_replace('/\[(.+?)\]\((.+?)\)/', '<a href="$2">$1</a>', $s);
    return $s;
}

function bd_legal_markdown_to_html(string $md): string {
    $lines = preg_split('/\r\n|\r|\n/', $md);
    $html = '';
    $inList = false;
    $para = '';
    $flushPara = function () use (&$html, &$para): void {
        if (trim($para) !== '') {
            $html .= '<p>' . bd_legal_markdown_inline(trim($para)) . '</p>' . "\n";
            $para = '';
        }
    };
    foreach ($lines as $line) {
        $t = rtrim((string) $line);
        if (trim($t) === '') {
            $flushPara();
            if ($inList) { $html .= "</ul>\n"; $inList = false; }
            continue;
        }
        if (preg_match('/^# (.+)$/', $t, $m)) {
            $flushPara();
            if ($inList) { $html .= "</ul>\n"; $inList = false; }
            $html .= '<h1>' . bd_legal_markdown_inline(trim($m[1])) . '</h1>' . "\n";
            continue;
        }
        if (preg_match('/^## (.+)$/', $t, $m)) {
            $flushPara();
            if ($inList) { $html .= "</ul>\n"; $inList = false; }
            $html .= '<h2>' . bd_legal_markdown_inline(trim($m[1])) . '</h2>' . "\n";
            continue;
        }
        if (preg_match('/^### (.+)$/', $t, $m)) {
            $flushPara();
            if ($inList) { $html .= "</ul>\n"; $inList = false; }
            $html .= '<h3>' . bd_legal_markdown_inline(trim($m[1])) . '</h3>' . "\n";
            continue;
        }
        if (preg_match('/^---+$/', trim($t))) {
            $flushPara();
            if ($inList) { $html .= "</ul>\n"; $inList = false; }
            $html .= "<hr>\n";
            continue;
        }
        if (preg_match('/^> (.+)$/', $t, $m)) {
            $flushPara();
            if ($inList) { $html .= "</ul>\n"; $inList = false; }
            $html .= '<blockquote>' . bd_legal_markdown_inline(trim($m[1])) . '</blockquote>' . "\n";
            continue;
        }
        if (preg_match('/^- (.+)$/', $t, $m)) {
            $flushPara();
            if (!$inList) { $html .= "<ul>\n"; $inList = true; }
            $html .= '<li>' . bd_legal_markdown_inline(trim($m[1])) . '</li>' . "\n";
            continue;
        }
        if ($inList) { $html .= "</ul>\n"; $inList = false; }
        $para .= ($para === '' ? '' : ' ') . $t;
    }
    $flushPara();
    if ($inList) { $html .= "</ul>\n"; }
    return $html;
}

add_action('init', function (): void {
    foreach (['terms-of-support', 'refund-policy', 'privacy-policy-support'] as $slug) {
        add_rewrite_rule('^' . $slug . '/?$', 'index.php?bd_legal_page=' . $slug, 'top');
    }
});

add_action('template_redirect', function (): void {
    $page = (string) get_query_var('bd_legal_page');
    if ($page === '') return;
    $allowed = ['terms-of-support', 'refund-policy', 'privacy-policy-support'];
    if (!in_array($page, $allowed, true)) return;
    status_header(200);
    nocache_headers();
    get_header();
    echo '<main class="bd-legal-doc">';
    $path = bd_legal_doc_path($page);
    if ($path !== '' && is_readable($path)) {
        echo bd_legal_markdown_to_html((string) file_get_contents($path));
    } else {
        echo '<p>Document not available.</p>';
    }
    echo '</main>';
    get_footer();
    exit;
}, 5);

/* --- Rewrite flush on activation and upgrade --- */

$bd_readers_main_plugin = dirname(__DIR__) . '/blank-desk-readers.php';
register_activation_hook(plugin_basename($bd_readers_main_plugin), function (): void {
    flush_rewrite_rules(false);
});

add_action('init', function (): void {
    if (get_option('bd_legal_routes_version') !== '1') {
        flush_rewrite_rules(false);
        update_option('bd_legal_routes_version', '1', false);
    }
}, 20);

/* --- Admin --- */

add_action('admin_menu',function(){
    add_submenu_page('bd','Support','Support','manage_options','bd-support','bd_admin_support');
});
function bd_admin_support(): void {
    if(!current_user_can('manage_options')) return;
    $rows=bd_support_payments();
    $total=bd_support_total_paid();
    $currency=strtoupper((string)(bd_stripe_config()['currency']??'usd'));
    if($currency==='') $currency='USD';
    echo '<div class="wrap"><h1>Support</h1>';
    echo '<p><strong>Total paid:</strong> '.esc_html(number_format($total/100,2)).' '.esc_html($currency).'</p>';
    echo '<p><strong>Paid supporters:</strong> '.esc_html((string)count(array_filter($rows,fn($r)=>($r['status']??'')==='paid'))).'</p>';
    echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Email</th><th>Amount</th><th>Status</th><th>Session</th><th>Paid at</th></tr></thead><tbody>';
    foreach(array_reverse($rows) as $r){
        echo '<tr>';
        echo '<td>'.esc_html((string)($r['id']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['email']??'')).'</td>';
        echo '<td>'.esc_html(number_format(((int)($r['amount_cents']??0))/100,2)).' '.esc_html(strtoupper((string)($r['currency']??'usd'))).'</td>';
        echo '<td>'.esc_html((string)($r['status']??'')).'</td>';
        echo '<td>'.esc_html((string)($r['stripe_session_id']??'')).'</td>';
        echo '<td>'.esc_html(($r['paid_at']??0)>0?gmdate('Y-m-d H:i:s',(int)$r['paid_at']):'').'</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

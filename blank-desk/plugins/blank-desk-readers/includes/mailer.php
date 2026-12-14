<?php
/**
 * Mail transport for the reader module.
 *
 * Dev default: SMTP to the local mail catcher (Mailpit) that the compose stack starts.
 * Production: define the same values in wp-config.php or the environment. No code change.
 *
 *   define('BD_SMTP_HOST','smtp.example.com');
 *   define('BD_SMTP_PORT',587);
 *   define('BD_SMTP_ENCRYPTION','tls');   // tls | ssl | none
 *   define('BD_SMTP_USER','...');
 *   define('BD_SMTP_PASS','...');
 *   define('BD_MAIL_FROM','news@example.org');
 *   define('BD_MAIL_FROM_NAME','Example News');
 *
 * Constants win. Then BD_MAIL_* environment variables (the compose stack sets these).
 * With no host set, WordPress falls back to the PHP mail() default.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_mail_config(): array {
    $pick=function(string $constant,string $env,string $fallback=''){
        if(defined($constant)){ $v=constant($constant); return $v===''||$v===null?$fallback:(string)$v; }
        $v=getenv($env); return $v===false||$v===''?$fallback:(string)$v;
    };
    $enc=strtolower($pick('BD_SMTP_ENCRYPTION','BD_MAIL_ENCRYPTION','none'));
    if(!in_array($enc,['none','tls','ssl'],true)) $enc='none';
    return [
        'host'=>$pick('BD_SMTP_HOST','BD_MAIL_HOST',''),
        'port'=>(int)$pick('BD_SMTP_PORT','BD_MAIL_PORT','25'),
        'encryption'=>$enc,
        'user'=>$pick('BD_SMTP_USER','BD_MAIL_USER',''),
        'pass'=>$pick('BD_SMTP_PASS','BD_MAIL_PASS',''),
        'from'=>$pick('BD_MAIL_FROM','BD_MAIL_FROM',(string)get_option('admin_email')),
        'from_name'=>$pick('BD_MAIL_FROM_NAME','BD_MAIL_FROM_NAME',(string)get_bloginfo('name')),
    ];
}
function bd_mail_configured(): bool { $c=bd_mail_config(); return $c['host']!==''; }

/** A test send is allowed only to the local catcher, never to the real internet. */
function bd_mail_test_allowed(): bool { $c=bd_mail_config(); return in_array(strtolower($c['host']),['mail','localhost','127.0.0.1','mailpit'],true)||(defined('BD_MAIL_TEST')&&constant('BD_MAIL_TEST')); }
/** Send one test message to the catcher-fallback address. Returns the send result. */
function bd_mail_test_send(): array {
    if(!bd_mail_test_allowed()) return ['ok'=>false,'error'=>'not_allowed'];
    $to='reader-'.time().'@example.invalid';
    return bd_mail_send($to,'Blank Desk mail test','SMTP test from the Readers screen.','');
}

add_action('phpmailer_init',function($phpmailer){
    $c=bd_mail_config(); if($c['host']==='') return;
    $phpmailer->isSMTP();
    $phpmailer->Host=$c['host'];
    $phpmailer->Port=$c['port'];
    $phpmailer->SMTPAuth=$c['user']!=='';
    if($c['user']!==''){ $phpmailer->Username=$c['user']; $phpmailer->Password=$c['pass']; }
    $phpmailer->SMTPSecure=$c['encryption']==='none'?'':$c['encryption'];
    $phpmailer->SMTPAutoTLS=$c['encryption']!=='none';
    $phpmailer->Timeout=15;
});
add_filter('wp_mail_from',function($from){ $c=bd_mail_config(); return $c['from']!==''?$c['from']:$from; });
add_filter('wp_mail_from_name',function($name){ $c=bd_mail_config(); return $c['from_name']!==''?$c['from_name']:$name; });

/**
 * Send one mail. Returns ['ok'=>bool,'error'=>string].
 */
function bd_mail_send(string $to,string $subject,string $text,string $html='',array $extraHeaders=[]): array {
    $headers=array_merge(['Content-Type: text/html; charset=UTF-8'],$extraHeaders);
    $body=$html!==''?$html:'<p>'.nl2br(esc_html($text)).'</p>';
    $ok=wp_mail($to,$subject,$body,$headers);
    $err='';
    if(is_wp_error($ok)){ $err=$ok->get_error_message(); $ok=false; }
    if(!$ok){
        global $phpmailer;
        if($err==='') $err=($phpmailer instanceof PHPMailer\PHPMailer\PHPMailer)?$phpmailer->ErrorInfo:'';
        bd_audit(0,'mail:'.$to,'send_failed',substr($err!==''?$err:'unknown',0,200));
        return ['ok'=>false,'error'=>$err];
    }
    update_option('bd_last_mail_at',current_time('mysql'),false);
    return ['ok'=>true,'error'=>''];
}

/**
 * Queue the mail in bd_jobs. The cron runner drains the queue through the
 * transport adapter, so mail is delivered outside the request, retried on
 * failure, and visible in the health and Failed mail views.
 * Returns ok=true when the row joined the queue.
 */
function bd_mail_outbox(string $kind,string $to,string $subject,string $text,string $html,array $meta=[]): array {
    global $wpdb;
    $payload=array_merge($meta,['to'=>$to,'subject'=>$subject,'text'=>$text,'html'=>$html]);
    $wpdb->insert("{$wpdb->prefix}bd_jobs",[
        'kind'=>$kind,'target'=>$to,'payload'=>wp_json_encode($payload),
        'status'=>'queued','external_id'=>'','created_at'=>current_time('mysql'),
    ]);
    $id=(int)$wpdb->insert_id;
    bd_audit(0,'mail:'.$to,'queued',$kind);
    return ['ok'=>true,'queued'=>true,'error'=>'','job_id'=>$id];
}

// --- Transport adapter: the queue asks a transport to send; the outbox queues. ---
function bd_mail_transport_mode(): string {
    $v=defined('BD_MAIL_TRANSPORT')&&constant('BD_MAIL_TRANSPORT')!==''?constant('BD_MAIL_TRANSPORT'):getenv('BD_MAIL_TRANSPORT');
    return (is_string($v)&&strtolower($v)==='fake')?'fake':'wp';
}
/** The fake transport: record the mail locally, never touch the network. */
function bd_mail_fake_send(array $mail): array {
    $box=get_option('bd_mail_fake_outbox',[]);
    if(!is_array($box)) $box=[];
    $box[]=$mail;
    update_option('bd_mail_fake_outbox',array_slice($box,-200),false);
    return ['ok'=>true,'error'=>''];
}
function bd_mail_fake_outbox(): array { $b=get_option('bd_mail_fake_outbox',[]); return is_array($b)?$b:[]; }
/** Send one queued mail through the chosen transport. */
function bd_mail_transport_send(array $mail): array {
    if(bd_mail_transport_mode()==='fake') return bd_mail_fake_send($mail);
    return bd_mail_send((string)$mail['to'],(string)$mail['subject'],(string)$mail['text'],(string)$mail['html'],(array)($mail['headers']??[]));
}

function bd_mail_wrap(string $title,string $body): string {
    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;line-height:1.5;color:#1d1d1b">'
        .'<h2 style="margin:0 0 12px">'.esc_html($title).'</h2>'.$body
        .'<hr style="border:none;border-top:1px solid #ddd;margin:20px 0">'
        .'<p style="font-size:12px;color:#666">'.esc_html((string)get_bloginfo('name')).'</p></body></html>';
}

<?php
/**
 * Send functions. Two streams, kept apart:
 *   transactional = verification, password reset, account, receipt, admin
 *   newsletter    = campaign, morning mail (owned by the newsletter plugin)
 * Newsletter mail is never sent through the transactional From address.
 *
 * Delivery route: wp_mail. When FluentSMTP is active it picks the mail up,
 * with its free logs and failover. When it is not active, PHPMailer SMTP
 * settings below pick it up. The fake transport writes to a local box only
 * and never touches the network. Every attempt is logged.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

// PHPMailer SMTP only when the readers mailer is absent: one SMTP home.
if(!function_exists('bd_mail_config')){
    add_action('phpmailer_init',function($phpmailer){
        $c=bd_mail_settings(); if($c['host']==='') return;
        $phpmailer->isSMTP();
        $phpmailer->Host=$c['host'];
        $phpmailer->Port=(int)$c['port'];
        $phpmailer->SMTPAuth=$c['user']!=='';
        if($c['user']!==''){ $phpmailer->Username=$c['user']; $phpmailer->Password=$c['pass']; }
        $phpmailer->SMTPSecure=$c['encryption']==='none'?'':$c['encryption'];
        $phpmailer->SMTPAutoTLS=$c['encryption']!=='none';
        $phpmailer->Timeout=15;
    });
}

// From addresses follow the stream, not the site default.
add_filter('wp_mail_from',function($from){
    $s=$GLOBALS['bd_mail_stream_ctx']??'';
    if($s==='newsletter') return bd_mail_stream_from('newsletter')['from']?:$from;
    if($s==='transactional') return bd_mail_stream_from('transactional')['from']?:$from;
    return bd_mail_settings()['from_transactional']?:$from;
});
add_filter('wp_mail_from_name',function($name){
    $s=$GLOBALS['bd_mail_stream_ctx']??'';
    if($s==='newsletter') return bd_mail_stream_from('newsletter')['name']?:$name;
    if($s==='transactional') return bd_mail_stream_from('transactional')['name']?:$name;
    return bd_mail_settings()['from_name_transactional']?:$name;
});

/** Local fake transport: record the mail locally, never touch the network. */
function bd_mail_local_fake_send(array $mail): array {
    $box=get_option('bd_mail_fake_outbox',[]);
    if(!is_array($box)) $box=[];
    $box[]=$mail;
    update_option('bd_mail_fake_outbox',array_slice($box,-200),false);
    return ['ok'=>true,'error'=>''];
}
function bd_mail_local_fake_outbox(): array { $b=get_option('bd_mail_fake_outbox',[]); return is_array($b)?$b:[]; }

/**
     * Send one mail in one stream. Validates first. Logs every attempt.
     * Returns ['ok'=>bool,'error'=>string,'log_id'=>int].
     */
function bd_mail_send_stream(string $stream,string $kind,string $to,string $subject,string $text,string $html=''): array {
    if(!bd_mail_stream_valid($stream)) return ['ok'=>false,'error'=>'bad_stream','log_id'=>0];
    if(!is_email($to)) return ['ok'=>false,'error'=>'bad_address','log_id'=>0];
    if($subject==='') return ['ok'=>false,'error'=>'bad_subject','log_id'=>0];
    $c=bd_mail_settings();
    if($kind==='transactional'||in_array($kind,['verification','password_reset','account','receipt','admin'],true)) $stream='transactional';
    if(in_array($kind,['campaign','morning'],true)) $stream='newsletter';
    $from=bd_mail_stream_from($stream);
    if($c['transport']==='fake'){
        $r=bd_mail_local_fake_send(['stream'=>$stream,'kind'=>$kind,'to'=>$to,'subject'=>$subject,'text'=>$text,'html'=>$html,'from'=>$from['from']]);
        $id=bd_mail_log($stream,$kind,$to,$subject,'sent');
        return ['ok'=>$r['ok'],'error'=>$r['error'],'log_id'=>$id];
    }
    $headers=['Content-Type: text/html; charset=UTF-8','From: '.$from['name'].' <'.$from['from'].'>'];
    $body=$html!==''?$html:'<p>'.nl2br(esc_html($text)).'</p>';
    $GLOBALS['bd_mail_stream_ctx']=$stream;
    $ok=wp_mail($to,$subject,$body,$headers);
    $err='';
    if(is_wp_error($ok)){ $err=$ok->get_error_message(); $ok=false; }
    if(!$ok&&$err===''){
        global $phpmailer;
        $err=($phpmailer instanceof PHPMailer\PHPMailer\PHPMailer)?$phpmailer->ErrorInfo:'';
    }
    $id=bd_mail_log($stream,$kind,$to,$subject,$ok?'sent':'failed',$err);
    if(function_exists('bd_audit')) bd_audit(0,'mail:'.$to,$ok?'sent':'send_failed',$stream.':'.$kind);
    $ret=['ok'=>(bool)$ok,'error'=>$err,'log_id'=>$id];
    return $ret;
}

/** Transactional mail: verification, password reset, account, receipt, admin. */
function bd_mail_send_transactional(string $kind,string $to,string $subject,string $text,string $html=''): array {
    return bd_mail_send_stream('transactional',$kind,$to,$subject,$text,$html);
}

/** Newsletter mail: campaign, morning. Sends from the newsletter address only. */
function bd_mail_send_newsletter(string $kind,string $to,string $subject,string $text,string $html=''): array {
    return bd_mail_send_stream('newsletter',$kind,$to,$subject,$text,$html);
}

/** One test message to the catcher. Refused when the configured host is a real one. */
function bd_mail_local_test_send(): array {
    $c=bd_mail_settings();
    if(!in_array(strtolower($c['host']),['mail','localhost','127.0.0.1','mailpit'],true)&&!(defined('BD_MAIL_TEST')&&constant('BD_MAIL_TEST'))) return ['ok'=>false,'error'=>'not_allowed','log_id'=>0];
    return bd_mail_send_transactional('admin','reader-'.time().'@example.invalid','Blank Desk mail test','SMTP test from the Mail screen.');
}

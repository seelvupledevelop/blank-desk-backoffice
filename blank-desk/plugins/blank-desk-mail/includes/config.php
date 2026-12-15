<?php
/**
 * Mail settings. One home for SMTP. Constants win, then environment, then the
 * saved settings screen, then WordPress defaults. The newsletter plugin never
 * reads this file: newsletter mail uses the newsletter stream settings only.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_MAIL_STREAMS=['transactional','newsletter'];
const BD_MAIL_LOG_RETENTION_DAYS=90;

function bd_mail_defaults(): array {
    return [
        'host'=>'','port'=>25,'encryption'=>'none','user'=>'','pass'=>'',
        'from_transactional'=>'','from_name_transactional'=>'',
        'from_newsletter'=>'','from_name_newsletter'=>'',
        'transport'=>'wp', // wp = real delivery route, fake = local box only
    ];
}

/** Saved settings from the screen. Empty array when nothing is saved. */
function bd_mail_saved(): array {
    $s=get_option('bd_mail_settings',[]);
    return is_array($s)?$s:[];
}

function bd_mail_pick(string $constant,string $env,string $fallback=''): string {
    if(defined($constant)){ $v=constant($constant); return $v===''||$v===null?$fallback:(string)$v; }
    $v=getenv($env); return $v===false||$v===''?$fallback:(string)$v;
}

/**
 * Full settings array. A saved password is used only when no constant or env
 * password exists, so production can keep the password in wp-config.php.
 */
function bd_mail_settings(): array {
    $c=bd_mail_defaults();
    $s=bd_mail_saved();
    foreach(['host','encryption','user','from_transactional','from_name_transactional','from_newsletter','from_name_newsletter','transport'] as $k){
        if(isset($s[$k])&&is_string($s[$k])&&$s[$k]!=='') $c[$k]=$s[$k];
    }
    if(isset($s['port'])&&is_numeric($s['port'])) $c['port']=(int)$s['port'];
    if(isset($s['pass'])&&is_string($s['pass'])&&$s['pass']!=='') $c['pass']=$s['pass'];
    $c['host']=bd_mail_pick('BD_SMTP_HOST','BD_MAIL_HOST',$c['host']);
    $c['port']=(int)bd_mail_pick('BD_SMTP_PORT','BD_MAIL_PORT',(string)$c['port']);
    $c['encryption']=strtolower(bd_mail_pick('BD_SMTP_ENCRYPTION','BD_MAIL_ENCRYPTION',$c['encryption']));
    if(!in_array($c['encryption'],['none','tls','ssl'],true)) $c['encryption']='none';
    $c['user']=bd_mail_pick('BD_SMTP_USER','BD_MAIL_USER',$c['user']);
    $c['pass']=bd_mail_pick('BD_SMTP_PASS','BD_MAIL_PASS',$c['pass']);
    $c['from_transactional']=bd_mail_pick('BD_MAIL_FROM','BD_MAIL_FROM',$c['from_transactional']?:(string)get_option('admin_email'));
    $c['from_name_transactional']=bd_mail_pick('BD_MAIL_FROM_NAME','BD_MAIL_FROM_NAME',$c['from_name_transactional']?:(string)get_bloginfo('name'));
    $c['from_newsletter']=bd_mail_pick('BD_MAIL_NEWSLETTER_FROM','BD_MAIL_NEWSLETTER_FROM',$c['from_newsletter']?:(string)get_option('admin_email'));
    $c['from_name_newsletter']=bd_mail_pick('BD_MAIL_NEWSLETTER_FROM_NAME','BD_MAIL_NEWSLETTER_FROM_NAME',$c['from_name_newsletter']?:(string)get_bloginfo('name'));
    $t=defined('BD_MAIL_TRANSPORT')&&constant('BD_MAIL_TRANSPORT')!==''?constant('BD_MAIL_TRANSPORT'):getenv('BD_MAIL_TRANSPORT');
    if(is_string($t)&&strtolower($t)==='fake') $c['transport']='fake';
    elseif($c['transport']!=='fake'&&$c['transport']!=='wp') $c['transport']='wp';
    return $c;
}

function bd_mail_stream_valid(string $stream): bool { return in_array($stream,BD_MAIL_STREAMS,true); }

/** From address for one stream. Always a valid address, never empty. */
function bd_mail_stream_from(string $stream): array {
    $c=bd_mail_settings();
    if($stream==='newsletter') return ['from'=>$c['from_newsletter'],'name'=>$c['from_name_newsletter']];
    return ['from'=>$c['from_transactional'],'name'=>$c['from_name_transactional']];
}

/** FluentSMTP: the recommended engine. When it is active, delivery goes through it. */
function bd_mail_fluent_active(): bool {
    return function_exists('fluentMail')||class_exists('FluentMailer\\Mailer',false)||in_array('fluent-smtp/fluent-smtp.php',(array)get_option('active_plugins',[]),true);
}

/** Save settings from the admin screen. Returns true when saved. */
function bd_mail_save_settings(array $in): bool {
    $s=bd_mail_saved();
    foreach(['host','encryption','user','from_transactional','from_name_transactional','from_newsletter','from_name_newsletter','transport'] as $k){
        if(isset($in[$k])&&is_string($in[$k])) $s[$k]=sanitize_text_field($in[$k]);
    }
    if(isset($in['port'])&&is_numeric($in['port'])) $s['port']=(int)$in['port'];
    if(isset($in['pass'])&&is_string($in['pass'])&&$in['pass']!=='') $s['pass']=$in['pass'];
    if(isset($in['clear_pass'])&&$in['clear_pass']==='1') $s['pass']='';
    return update_option('bd_mail_settings',$s,false);
}

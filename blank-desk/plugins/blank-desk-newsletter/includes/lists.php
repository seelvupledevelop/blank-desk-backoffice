<?php
/**
 * The three lists and consent (BD-707).
 *
 * One system of record: the subscriber row and its consent live in the readers plugin (table bd_newsletter,
 * written by bd_newsletter_subscribe()). This plugin owns the list definitions and maps a list to an edition and
 * a language. It never keeps a second subscriber row, so a reader cannot be subscribed twice or counted twice.
 *
 * Consent is separate from paid membership: no list function reads or writes a plan or a subscription status.
 */
defined('ABSPATH')||exit;

/** The lists of Plain Global. One place, one name each. */
function bd_nl_list_defs(): array {
    return [
        'rome-it'=>['label'=>'Rome, Italian','edition'=>'rome','language'=>'it'],
        'rome-en'=>['label'=>'Rome, English','edition'=>'rome','language'=>'en'],
        'global' =>['label'=>'Global','edition'=>'','language'=>''],
    ];
}

function bd_nl_list_keys(): array { return array_keys(bd_nl_list_defs()); }

function bd_nl_list_exists(string $key): bool { return isset(bd_nl_list_defs()[sanitize_key($key)]); }

/** List keys as choices for a form. */
function bd_nl_list_choices(): array {
    $out=[]; foreach(bd_nl_list_defs() as $k=>$d) $out[$k]=(string)$d['label'];
    return $out;
}

/**
 * Subscribe one address to one list.
 *
 * The write goes to the readers plugin through bd_newsletter_subscribe(), which owns the row, the token and the
 * consent version. When the readers plugin is not active this returns an error instead of making a second store.
 *
 * @return array{ok:bool,status:string,list:string,error?:string}
 */
function bd_nl_subscribe(string $email,string $list,string $source='web'): array {
    $list=sanitize_key($list);
    $email=sanitize_email(trim($email));
    if(!bd_nl_list_exists($list)) return ['ok'=>false,'status'=>'bad_list','list'=>$list,'error'=>'unknown list'];
    if($email===''||!is_email($email)) return ['ok'=>false,'status'=>'bad_email','list'=>$list,'error'=>'not an email address'];
    if(!function_exists('bd_newsletter_subscribe')) return ['ok'=>false,'status'=>'no_store','list'=>$list,'error'=>'readers plugin is not active'];
    $def=bd_nl_list_defs()[$list];
    $r=bd_newsletter_subscribe($email,(string)$def['edition'],(string)$def['language'],(int)get_current_user_id());
    $status=(string)($r['status']??'unknown');
    return ['ok'=>in_array($status,['new','already','confirmed','pending'],true),'status'=>$status,'list'=>$list,'source'=>sanitize_key($source)];
}

/** How many subscribers a list has, read from the readers table. Never counted twice. */
function bd_nl_list_count(string $list): int {
    global $wpdb;
    if(!bd_nl_list_exists($list)||!function_exists('bd_newsletter_table_exists')) {
        $def=bd_nl_list_defs()[sanitize_key($list)]??null;
        if(!$def) return 0;
        if(($def['edition']==='')&&($def['language']==='')) return (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_newsletter WHERE status='confirmed'");
        return (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_newsletter WHERE status='confirmed' AND edition=%s AND language=%s",(string)$def['edition'],(string)$def['language']));
    }
    return 0;
}

/** Counts for every list, for the screen and the tests. */
function bd_nl_counts(): array {
    $out=[]; foreach(bd_nl_list_keys() as $k) $out[$k]=bd_nl_list_count($k);
    return $out;
}

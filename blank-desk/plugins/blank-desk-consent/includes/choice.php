<?php
/**
 * Choice storage. One cookie holds the choice. One table logs the choice.
 * No IP, no user agent, no fingerprint. Consent is versioned, so a policy
 * change asks again. Functional is always on: login, security and the
 * choice itself need no consent.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_CONSENT_COOKIE='bd_consent';
const BD_CONSENT_POLICY_VERSION=1;
const BD_CONSENT_CATEGORIES=['functional','statistics','ads','media'];
const BD_CONSENT_RETENTION_DAYS=365;

function bd_consent_table(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_cookie_consent';
}

/** Create the choice log. Safe on every load: dbDelta only adds what is missing. */
function bd_consent_install(): void {
    global $wpdb;
    if((string)get_option('bd_consent_schema','')==='1') return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    $table=bd_consent_table();
    dbDelta("CREATE TABLE {$table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        version INT NOT NULL DEFAULT 1,
        categories VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY day_end (created_at)
    ) {$charset};");
    update_option('bd_consent_schema','1',false);
}

/** Current settings: banner text, policy version, texts per category. */
function bd_consent_settings(): array {
    $d=[
        'banner_title'=>'Your privacy matters',
        'banner_text'=>'We use functional cookies to run the site. Statistics, ads and third-party media only run if you allow them.',
        'accept_all'=>'Accept all','reject_all'=>'Reject all','customize'=>'Customize','save'=>'Save choice',
        'text_statistics'=>'Anonymous statistics. No cookie id is stored.',
        'text_ads'=>'Ad networks and ad cookies.',
        'text_media'=>'Third-party media, for example YouTube videos.',
    ];
    $s=get_option('bd_consent_settings',[]);
    if(is_array($s)) foreach($d as $k=>$v) if(isset($s[$k])&&is_string($s[$k])&&$s[$k]!=='') $d[$k]=$s[$k];
    return $d;
}

function bd_consent_save_settings(array $in): bool {
    $s=[];
    foreach(array_keys(bd_consent_settings()) as $k) if(isset($in[$k])&&is_string($in[$k])) $s[$k]=sanitize_text_field($in[$k]);
    return update_option('bd_consent_settings',$s,false);
}

/** Read the visitor choice from the cookie. Empty array when no choice. */
function bd_consent_read(): array {
    $raw=$_COOKIE[BD_CONSENT_COOKIE]??'';
    if(!is_string($raw)||$raw==='') return [];
    // WordPress adds slashes to every request value (wp_magic_quotes), so the
    // cookie JSON arrives escaped. Strip slashes before decode.
    if(function_exists('wp_unslash')) $raw=wp_unslash($raw);
    $data=json_decode($raw,true);
    if(!is_array($data)||(int)($data['version']??0)!==BD_CONSENT_POLICY_VERSION) return [];
    $cats=[];
    foreach(BD_CONSENT_CATEGORIES as $cat) $cats[$cat]=!empty($data['categories'][$cat]);
    $cats['functional']=true;
    return ['version'=>BD_CONSENT_POLICY_VERSION,'categories'=>$cats,'at'=>(string)($data['at']??'')];
}

/** Save the visitor choice: cookie plus one log row. */
function bd_consent_save(array $categories): array {
    global $wpdb;
    $cats=[];
    foreach(BD_CONSENT_CATEGORIES as $cat) $cats[$cat]=!empty($categories[$cat]);
    $cats['functional']=true;
    $data=['version'=>BD_CONSENT_POLICY_VERSION,'categories'=>$cats,'at'=>gmdate('c')];
    $value=wp_json_encode($data);
    if(!is_string($value)||$value==='') return ['ok'=>false];
    if(!headers_sent()) setcookie(BD_CONSENT_COOKIE,$value,[
        'expires'=>time()+365*DAY_IN_SECONDS,'path'=>'/','secure'=>is_ssl(),'httponly'=>false,'samesite'=>'Lax',
    ]);
    $wpdb->insert(bd_consent_table(),[
        'version'=>BD_CONSENT_POLICY_VERSION,
        'categories'=>wp_json_encode($cats),
        'created_at'=>current_time('mysql'),
    ]);
    do_action('bd_consent_changed',$cats);
    return ['ok'=>true,'categories'=>$cats];
}

/** Does the visitor allow one category? Functional is always allowed. */
function bd_consent_allows(string $category): bool {
    if($category==='functional') return true;
    if(!in_array($category,BD_CONSENT_CATEGORIES,true)) return false;
    $choice=bd_consent_read();
    return !empty($choice['categories'][$category]);
}

/** Remove log rows older than the retention window. Returns the count. */
function bd_consent_purge_old(?string $today=null): int {
    global $wpdb;
    $today=$today??current_time('Y-m-d');
    $cut=gmdate('Y-m-d H:i:s',strtotime($today.' 00:00:00 UTC')-BD_CONSENT_RETENTION_DAYS*86400);
    return (int)$wpdb->query($wpdb->prepare('DELETE FROM '.bd_consent_table().' WHERE created_at < %s',$cut));
}

/** Recent choices, newest first. Counts only, no personal data. */
function bd_consent_log_recent(int $limit=20): array {
    global $wpdb;
    $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.bd_consent_table().' ORDER BY id DESC LIMIT %d',$limit),ARRAY_A);
    return is_array($rows)?$rows:[];
}

<?php
/**
 * Country and heatmap counters (BD-609). Owned by the StatDesk plugin.
 *
 * Valid statistics, by this file's rules:
 *   - counted only when the visitor allowed the statistics category
 *     (blank-desk-consent gate; fail closed when the consent plugin is absent)
 *   - country is a two-letter code from a server-side lookup at view time;
 *     the IP address is read only in memory and never stored, logged or echoed
 *   - one row per country, desk, language and day in bd_geo_stats
 *   - one row per day and hour in bd_heat_stats
 *   - no cookie id, no user agent, no user id, no session id, no page URL
 *   - 90-day retention: a row older than 90 days is removed
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_STATDESK_RETENTION_DAYS=90;
const BD_STATDESK_UNKNOWN_COUNTRY='ZZ';

function bd_statdesk_geo_table(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_geo_stats';
}
function bd_statdesk_heat_table(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_heat_stats';
}

/** Create the tables. Safe on every load: dbDelta only adds what is missing. */
function bd_statdesk_install(): void {
    global $wpdb;
    if((string)get_option('bd_statdesk_schema','')==='1') return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    $geo=bd_statdesk_geo_table();
    $heat=bd_statdesk_heat_table();
    dbDelta("CREATE TABLE {$geo} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        country CHAR(2) NOT NULL DEFAULT 'ZZ',
        desk VARCHAR(64) NOT NULL DEFAULT '',
        language VARCHAR(16) NOT NULL DEFAULT '',
        day DATE NOT NULL,
        views BIGINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        UNIQUE KEY geo_day (country,desk,language,day),
        KEY day_end (day),
        KEY desk_day (desk,day)
    ) {$charset};");
    dbDelta("CREATE TABLE {$heat} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        day DATE NOT NULL,
        hour TINYINT UNSIGNED NOT NULL DEFAULT 0,
        views BIGINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        UNIQUE KEY heat_day_hour (day,hour),
        KEY day_end (day)
    ) {$charset};");
    update_option('bd_statdesk_schema','1',false);
}

/** Normalise a country code: two letters, upper case, else unknown ('ZZ'). */
function bd_statdesk_country_code(string $code): string {
    $code=strtoupper(trim($code));
    if(preg_match('/^[A-Z]{2}$/',$code)) return $code;
    return BD_STATDESK_UNKNOWN_COUNTRY;
}

/**
 * Country for this view, server-side. The IP address is read in memory only
 * and is never stored. Order: filter bd_statdesk_country, Cloudflare country
 * header, then unknown.
 */
function bd_statdesk_country_from_request(): string {
    $ip=isset($_SERVER['REMOTE_ADDR'])?(string)$_SERVER['REMOTE_ADDR']:'';
    $code=(string)apply_filters('bd_statdesk_country','',$ip);
    if($code===''&&isset($_SERVER['HTTP_CF_IPCOUNTRY'])) $code=(string)$_SERVER['HTTP_CF_IPCOUNTRY'];
    return bd_statdesk_country_code($code);
}

/** Does the visitor allow the statistics category? Missing consent plugin means no. */
function bd_statdesk_consent_ok(): bool {
    if(!function_exists('bd_consent_allows')) return false;
    return bd_consent_allows('statistics');
}

/**
 * Add one hit: one geo row and one heat row. Returns false when statistics
 * consent is absent, so nothing is written without the choice.
 */
function bd_statdesk_record(string $country,string $desk,string $language,?string $day=null,?int $hour=null): bool {
    global $wpdb;
    if(!bd_statdesk_consent_ok()) return false;
    $country=bd_statdesk_country_code($country);
    // Data collection level gates how much we store. Without the consent plugin,
    // keep the previous full behaviour so installs without consent still work.
    if(function_exists('bd_data_level_includes')){
        $deskLevel=bd_data_level_includes('desk');
        $langLevel=bd_data_level_includes('language');
        $hourLevel=bd_data_level_includes('hour');
    } else {
        $deskLevel=true; $langLevel=true; $hourLevel=true;
    }
    $desk=$deskLevel?sanitize_key($desk):'';
    if($deskLevel&&strlen($desk)>64) $desk=substr($desk,0,64);
    $language=$langLevel?(preg_replace('/[^a-z]/','',strtolower($language))??''):'';
    if($langLevel&&strlen($language)>16) $language=substr($language,0,16);
    $day=$day??current_time('Y-m-d');
    $hour=$hour===null? (int)current_time('G') : max(0,min(23,$hour));
    $geo=bd_statdesk_geo_table();
    $heat=bd_statdesk_heat_table();
    $ok=$wpdb->query($wpdb->prepare(
        "INSERT INTO {$geo} (country,desk,language,day,views) VALUES (%s,%s,%s,%s,1)
         ON DUPLICATE KEY UPDATE views=views+1",
        $country,$desk,$language,$day
    ));
    if($ok===false) return false;
    if($hourLevel){
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$heat} (day,hour,views) VALUES (%s,%d,1)
             ON DUPLICATE KEY UPDATE views=views+1",
            $day,$hour
        ));
    }
    $last=(string)get_option('bd_statdesk_last_purge','');
    if($last!==current_time('Y-m-d')){ bd_statdesk_purge_old(); update_option('bd_statdesk_last_purge',current_time('Y-m-d'),false); }
    return true;
}

/** Totals for a window, filtered by desk when given. */
function bd_statdesk_totals(string $from,string $to,string $desk=''): array {
    global $wpdb;
    $geo=bd_statdesk_geo_table();
    $heat=bd_statdesk_heat_table();
    if($desk!==''){
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT country,desk,language,SUM(views) AS views FROM {$geo}
             WHERE day >= %s AND day <= %s AND desk=%s GROUP BY country,desk,language ORDER BY views DESC",
            $from,$to,$desk
        ),ARRAY_A)?:[];
    } else {
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT country,desk,language,SUM(views) AS views FROM {$geo}
             WHERE day >= %s AND day <= %s GROUP BY country,desk,language ORDER BY views DESC",
            $from,$to
        ),ARRAY_A)?:[];
    }
    $countries=[];$desks=[];$languages=[];$total=0;
    foreach($rows as $r){
        $v=(int)$r['views']; $total+=$v;
        $countries[(string)$r['country']]=($countries[(string)$r['country']]??0)+$v;
        $desks[(string)$r['desk']]=($desks[(string)$r['desk']]??0)+$v;
        $languages[(string)$r['language']]=($languages[(string)$r['language']]??0)+$v;
    }
    arsort($countries); arsort($desks); arsort($languages);
    $days=$wpdb->get_results($wpdb->prepare(
        "SELECT day,SUM(views) AS views FROM {$geo} WHERE day >= %s AND day <= %s".($desk!==''?' AND desk=%s':'')." GROUP BY day ORDER BY day",
        ...($desk!==''?[$from,$to,$desk]:[$from,$to])
    ),ARRAY_A)?:[];
    $heatRows=$wpdb->get_results($wpdb->prepare(
        "SELECT day,hour,SUM(views) AS views FROM {$heat} WHERE day >= %s AND day <= %s GROUP BY day,hour ORDER BY day,hour",
        $from,$to
    ),ARRAY_A)?:[];
    return ['from'=>$from,'to'=>$to,'desk'=>$desk,'total'=>$total,'countries'=>$countries,'desks'=>$desks,'languages'=>$languages,'days'=>$days,'heat'=>$heatRows];
}

/** Most read articles from the core stats table when it exists. */
function bd_statdesk_top_stories(string $from,string $to,int $limit=10): array {
    global $wpdb;
    if(!function_exists('bd_stats_table')) return [];
    $table=bd_stats_table();
    if((string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))!==$table) return [];
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT story_id,SUM(views) AS views FROM {$table} WHERE day >= %s AND day <= %s GROUP BY story_id ORDER BY views DESC LIMIT %d",
        $from,$to,$limit
    ),ARRAY_A)?:[];
    $out=[];
    foreach($rows as $r){
        $id=(int)$r['story_id'];
        $out[]=['story_id'=>$id,'title'=>get_the_title($id),'views'=>(int)$r['views']];
    }
    return $out;
}

/** Delete all collected geo and heat rows (used on policy change). */
function bd_statdesk_purge_all(): void {
    global $wpdb;
    $wpdb->query('TRUNCATE TABLE '.bd_statdesk_geo_table());
    $wpdb->query('TRUNCATE TABLE '.bd_statdesk_heat_table());
}

/** Trim stored geo/heat data to the given data level. */
function bd_statdesk_trim_to_level(string $level): void {
    global $wpdb;
    $geo=bd_statdesk_geo_table();
    $heat=bd_statdesk_heat_table();
    if($level==='minimal'||$level==='standard') {
        $wpdb->query("TRUNCATE TABLE {$heat}");
    }
    if($level==='minimal') {
        $wpdb->query("UPDATE {$geo} SET desk='', language=''");
    }
}

/** Remove rows older than the retention window from both tables. Returns the deleted count. */
function bd_statdesk_purge_old(?string $today=null): int {
    global $wpdb;
    $today=$today??current_time('Y-m-d');
    $days=function_exists('bd_retention_days')?bd_retention_days():BD_STATDESK_RETENTION_DAYS;
    $cut=gmdate('Y-m-d',strtotime($today.' 00:00:00 UTC')-$days*86400);
    $n=(int)$wpdb->query($wpdb->prepare('DELETE FROM '.bd_statdesk_geo_table().' WHERE day < %s',$cut));
    $n+=(int)$wpdb->query($wpdb->prepare('DELETE FROM '.bd_statdesk_heat_table().' WHERE day < %s',$cut));
    return $n;
}

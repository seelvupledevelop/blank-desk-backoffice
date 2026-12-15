<?php
/**
 * Blank Desk admin shell (UI phase 1).
 *
 * One shared stylesheet and one small script, loaded only on Blank Desk
 * screens. The menu keeps every existing slug and capability; this file only
 * changes the order and adds visual group headings. The home page is a real
 * dashboard built from the functions the screens already use.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** The menu order and the visual group of each Blank Desk screen. */
function bd_ui_nav_map(): array {
    return [
        ['slug'=>'bd','group'=>'Home'],
        ['slug'=>'bd-queue','group'=>'Content'],
        ['slug'=>'bd-issues','group'=>'Content'],
        ['slug'=>'bd-bulk','group'=>'Content'],
        ['slug'=>'bd-front','group'=>'Content'],
        ['slug'=>'bd-front-page','group'=>'Content'],
        ['slug'=>'change-blocks','group'=>'Content'],
        ['slug'=>'change-series','group'=>'Content'],
        ['slug'=>'bd-presentations','group'=>'Content'],
        ['slug'=>'bd-migrate','group'=>'Content'],
        ['slug'=>'bd-editions','group'=>'Desk'],
        ['slug'=>'bd-directory','group'=>'Desk'],
        ['slug'=>'bd-ads','group'=>'Desk'],
        ['slug'=>'bd-podcast','group'=>'Desk'],
        ['slug'=>'bd-youtube','group'=>'Desk'],
        ['slug'=>'change-market','group'=>'Desk'],
        ['slug'=>'bd-readers','group'=>'Audience'],
        ['slug'=>'bd-readers-newsletter','group'=>'Audience'],
        ['slug'=>'bd-newsletter','group'=>'Audience'],
        ['slug'=>'bd-retention','group'=>'Audience'],
        ['slug'=>'bd-consent','group'=>'Audience'],
        ['slug'=>'bd-statdesk','group'=>'Audience'],
        ['slug'=>'bd-sessions','group'=>'Audience'],
        ['slug'=>'bd-health','group'=>'Operations'],
        ['slug'=>'bd-jobdesk','group'=>'Operations'],
        ['slug'=>'bd-distribution','group'=>'Operations'],
        ['slug'=>'bd-backup','group'=>'Operations'],
        ['slug'=>'bd-mail','group'=>'Operations'],
        ['slug'=>'bd-mail-log','group'=>'Operations'],
        ['slug'=>'bd-activity','group'=>'Operations'],
        ['slug'=>'bd-logins','group'=>'Operations'],
        ['slug'=>'bd-mfa','group'=>'Operations'],
        ['slug'=>'bd-perf','group'=>'Operations'],
        ['slug'=>'bd-automation','group'=>'Automation'],
    ];
}

/** True on a Blank Desk screen, including the moved Change screens. */
function bd_ui_is_desk_screen(string $hook=''): bool {
    if($hook===''){
        $screen=function_exists('get_current_screen')?get_current_screen():null;
        $hook=is_object($screen)?(string)($screen->id??''):'';
    }
    if($hook==='') return false;
    if($hook==='toplevel_page_bd') return true;
    if(str_starts_with($hook,'blank-desk_page_')) return true;
    foreach(['change-blocks','change-series','change-market'] as $slug){
        if(str_contains($hook,$slug)) return true;
    }
    return false;
}

/** Shared CSS and JS, only on Blank Desk screens. */
function bd_ui_enqueue_assets(string $hook): void {
    if(!bd_ui_is_desk_screen($hook)) return;
    $base=plugin_dir_url(dirname(__DIR__).'/blank-desk-core.php');
    $ver=defined('BD_SUITE_VERSION')?BD_SUITE_VERSION:'0.1.0';
    wp_enqueue_style('bd-ui-admin',$base.'assets/admin.css',[],$ver);
    wp_enqueue_script('bd-ui-admin',$base.'assets/admin.js',[],$ver,true);
    wp_localize_script('bd-ui-admin','bdUi',[
        'nav'=>array_values(bd_ui_nav_map()),
        'home'=>admin_url('admin.php?page=bd'),
    ]);
}
add_action('admin_enqueue_scripts','bd_ui_enqueue_assets');

/** Order the Blank Desk submenu by group. Slugs, callbacks and capabilities do not change. */
function bd_ui_order_menu(): void {
    global $submenu;
    if(empty($submenu['bd'])||!is_array($submenu['bd'])) return;
    $by=[];
    foreach($submenu['bd'] as $item){
        $slug=(string)($item[2]??'');
        if($slug!=='') $by[$slug]=$item;
    }
    if(isset($by['bd'])){
        if(current_user_can('manage_options')) $by['bd'][0]='Home';
        else unset($by['bd']);
    }
    $out=[];
    foreach(bd_ui_nav_map() as $row){
        $slug=(string)$row['slug'];
        if(isset($by[$slug])){ $out[]=$by[$slug]; unset($by[$slug]); }
    }
    foreach($by as $item) $out[]=$item;
    $submenu['bd']=$out;
}
add_action('admin_menu','bd_ui_order_menu',999);

/** The stack label: PLAIN on 8199, STAGING on 8181, else the environment type. */
function bd_ui_stack_label(): string {
    $port=(int)(wp_parse_url(home_url('/'),PHP_URL_PORT)??0);
    if($port===8199) return 'PLAIN';
    if($port===8181) return 'STAGING';
    $env=function_exists('wp_get_environment_type')?wp_get_environment_type():'production';
    return strtoupper($env==='production'?'LIVE':$env);
}

/** Cached failed job count for the health chip and dashboard (60 seconds). */
function bd_ui_failed_jobs_count(): int {
    $key='bd_ui_count_failed_jobs';
    $cached=get_transient($key);
    if($cached!==false && is_numeric($cached)) return max(0,(int)$cached);
    $failed=0;
    if(function_exists('bd_job_health')) foreach(bd_job_health() as $row) $failed+=(int)($row['failed']??0);
    set_transient($key,$failed,defined('MINUTE_IN_SECONDS')?MINUTE_IN_SECONDS:60);
    return $failed;
}

/**
 * Is a table installed? Trust the owning schema option when it is current, so a
 * normal request skips SHOW TABLES LIKE. Otherwise ask the database once per request;
 * the true or false answer is memoized in $GLOBALS['bd_ui_table_exists'] for this request.
 */
function bd_ui_table_exists(string $table,string $schema_option='',string $schema_value=''): bool {
    if(!isset($GLOBALS['bd_ui_table_exists'])||!is_array($GLOBALS['bd_ui_table_exists'])) $GLOBALS['bd_ui_table_exists']=[];
    if(array_key_exists($table,$GLOBALS['bd_ui_table_exists'])) return (bool)$GLOBALS['bd_ui_table_exists'][$table];
    $known=false;
    if($schema_option==='bd_schema_version'){
        $known=(int)get_option('bd_schema_version',0)>=6;
    } elseif($schema_option!=='' ){
        $value=(string)get_option($schema_option,'');
        $known=$value!==''&&($schema_value===''||$value===$schema_value);
    }
    if($known){ $GLOBALS['bd_ui_table_exists'][$table]=true; return true; }
    global $wpdb;
    $exists=((string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table);
    $GLOBALS['bd_ui_table_exists'][$table]=$exists;
    return $exists;
}

/** Cached failed webhook delivery count (60 seconds). */
function bd_ui_failed_deliveries_count(): int {
    global $wpdb;
    $key='bd_ui_count_failed_deliveries';
    $cached=get_transient($key);
    if($cached!==false && is_numeric($cached)) return max(0,(int)$cached);
    $failed=0;
    $outbox=$wpdb->prefix.'bd_webhook_outbox';
    if(bd_ui_table_exists($outbox,'bd_schema_version')){
        $suppress=$wpdb->suppress_errors(true);
        $failed=(int)$wpdb->get_var("SELECT COUNT(*) FROM $outbox WHERE status='failed'");
        $wpdb->suppress_errors($suppress);
    }
    set_transient($key,$failed,defined('MINUTE_IN_SECONDS')?MINUTE_IN_SECONDS:60);
    return $failed;
}

/** Cached reader, paid reader and confirmed newsletter counts (60 seconds). Subscribers use one SQL count. */
function bd_ui_user_counts(): array {
    global $wpdb;
    $key='bd_ui_count_users';
    $cached=get_transient($key);
    if(is_array($cached) && array_key_exists('readers',$cached) && array_key_exists('paid',$cached) && array_key_exists('newsletter',$cached)) return $cached;
    $readers=(int)$wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->usermeta} m INNER JOIN {$wpdb->users} u ON u.ID=m.user_id WHERE m.meta_key=%s AND m.meta_value LIKE %s",
        $wpdb->get_blog_prefix().'capabilities','%"subscriber";b:1%'
    ));
    $paid=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key=%s AND meta_value=%s",'bd_subscription_status','active'));
    $newsletter=0;
    $nl=$wpdb->prefix.'bd_newsletter';
    $nlSchema=defined('BD_NEWSLETTER_SCHEMA')?BD_NEWSLETTER_SCHEMA:'';
    if(bd_ui_table_exists($nl,'bd_newsletter_schema',$nlSchema)){
        $suppress=$wpdb->suppress_errors(true);
        $newsletter=(int)$wpdb->get_var("SELECT COUNT(*) FROM $nl WHERE status='confirmed'");
        $wpdb->suppress_errors($suppress);
    }
    $out=['readers'=>$readers,'paid'=>$paid,'newsletter'=>$newsletter];
    set_transient($key,$out,defined('MINUTE_IN_SECONDS')?MINUTE_IN_SECONDS:60);
    return $out;
}

/** Cached global Paid, Free and Expired reader counts (60 seconds). */
function bd_ui_reader_role_counts(): array {
    global $wpdb;
    $key='bd_ui_count_reader_roles';
    $cached=get_transient($key);
    if(is_array($cached)&&array_key_exists('paid',$cached)&&array_key_exists('free',$cached)&&array_key_exists('expired',$cached)) return ['paid'=>(int)$cached['paid'],'free'=>(int)$cached['free'],'expired'=>(int)$cached['expired']];
    $totals=bd_ui_user_counts();
    $readers=(int)($totals['readers']??0); $paid=(int)($totals['paid']??0);
    $expired=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key=%s AND meta_value=%s",'bd_subscription_status','expired'));
    $out=['paid'=>$paid,'free'=>max(0,$readers-$paid-$expired),'expired'=>$expired];
    set_transient($key,$out,defined('MINUTE_IN_SECONDS')?MINUTE_IN_SECONDS:60);
    return $out;
}

/** Cached queue counts for the dashboard, per user (60 seconds). */
function bd_ui_queue_counts(int $uid): array {
    $key='bd_ui_count_queue_'.absint($uid);
    $cached=get_transient($key);
    if(is_array($cached)&&array_key_exists('pending',$cached)&&array_key_exists('changes',$cached)) return ['pending'=>(int)$cached['pending'],'changes'=>(int)$cached['changes']];
    $out=[
        'pending'=>function_exists('bd_queue_count')?bd_queue_count($uid,'pending_review',200):0,
        'changes'=>function_exists('bd_queue_count')?bd_queue_count($uid,'changes_requested',200):0,
    ];
    set_transient($key,$out,defined('MINUTE_IN_SECONDS')?MINUTE_IN_SECONDS:60);
    return $out;
}

/** Green, amber or red health chip from the checks the desk already has. */
function bd_ui_health(): array {
    $bad=[]; $warn=[];
    if(function_exists('bd_migrate_status')){
        $ms=bd_migrate_status();
        if((int)($ms['pending_count']??0)>0) $warn[]='schema migration pending';
    }
    if(get_option('bd_audit_last_error',null)!==null) $bad[]='audit write failed';
    $failed=bd_ui_failed_jobs_count();
    if($failed>0) $bad[]=$failed.' failed jobs';
    $failed=bd_ui_failed_deliveries_count();
    if($failed>0) $warn[]=$failed.' failed deliveries';
    if($bad!==[]) return ['state'=>'bad','label'=>'Attention','detail'=>implode('; ',$bad)];
    if($warn!==[]) return ['state'=>'warn','label'=>'Warning','detail'=>implode('; ',$warn)];
    return ['state'=>'ok','label'=>'Healthy','detail'=>'No failed jobs or deliveries'];
}

function bd_ui_ago(string $mysql): string {
    if($mysql==='') return 'never';
    $t=strtotime($mysql);
    if($t===false) return $mysql;
    return human_time_diff($t,current_time('timestamp')).' ago';
}

/** The current edition and language choice, remembered in user meta. */
function bd_ui_prefs(): array {
    $uid=get_current_user_id();
    $edition=(string)get_user_meta($uid,'bd_ui_edition',true);
    $language=(string)get_user_meta($uid,'bd_ui_language',true);
    return ['edition'=>$edition!==''?$edition:'global','language'=>$language!==''?$language:'en'];
}

function bd_ui_pref_edition(): string { return (string)bd_ui_prefs()['edition']; }
function bd_ui_pref_language(): string { return (string)bd_ui_prefs()['language']; }

/** Shared page wrapper, header, notice, table, badge and empty-state helpers (UI phase 2). */
function bd_ui_page_open(string $extra=''): void {
    echo '<div class="wrap bd-ui-page'.($extra!==''?' '.esc_attr($extra):'').'">';
}
function bd_ui_page_close(): void { echo '</div>'; }
function bd_ui_header(string $title,string $lede=''): void {
    echo '<div class="bd-ui-page-header"><h1>'.esc_html($title).'</h1>';
    if($lede!=='') echo '<p class="bd-ui-lede">'.esc_html($lede).'</p>';
    echo '</div>';
}
function bd_ui_notice(string $text,string $state='info'): void {
    $state=in_array($state,['ok','warn','bad','info'],true)?$state:'info';
    echo '<div class="bd-ui-notice bd-ui-notice-'.$state.'" role="status"><p>'.esc_html($text).'</p></div>';
}
function bd_ui_table_open(string $extra=''): void {
    echo '<div class="bd-ui-table-scroll"><table class="widefat striped bd-ui-table'.($extra!==''?' '.esc_attr($extra):'').'">';
}
function bd_ui_table_close(): void { echo '</table></div>'; }
function bd_ui_empty(string $text,string $url='',string $action=''): string {
    $out='<div class="bd-ui-empty"><p>'.esc_html($text).'</p>';
    if($url!==''&&$action!=='') $out.='<a class="button" href="'.esc_url($url).'">'.esc_html($action).'</a>';
    return $out.'</div>';
}
function bd_ui_badge(string $label,string $state=''): string {
    if(!in_array($state,['ok','warn','bad'],true)){
        $state=''; $l=strtolower(trim($label));
        $map=['ok'=>['active','publish','published','queued','sent','ok','done','approved','confirmed','on','saved'],'warn'=>['pending','draft','scheduled','planned','pending_review','changes_requested','off','warning'],'bad'=>['failed','error','rejected','refused','expired','denied','disabled','missing']];
        foreach($map as $cls=>$vals){ if(in_array($l,$vals,true)){ $state=$cls; break; } }
    }
    return '<span class="bd-ui-badge'.($state!==''?' bd-ui-badge-'.$state:'').'">'.esc_html($label).'</span>';
}

/** Save the top-bar edition and language choice. */
function bd_ui_save_prefs(): void {
    if(!is_user_logged_in()) wp_die(esc_html('Not allowed.'),403);
    check_admin_referer('bd_ui_prefs');
    $uid=get_current_user_id();
    $edition=sanitize_key(wp_unslash((string)($_POST['edition']??'')));
    $language=sanitize_key(wp_unslash((string)($_POST['language']??'')));
    if($edition!=='') update_user_meta($uid,'bd_ui_edition',$edition);
    if($language!=='') update_user_meta($uid,'bd_ui_language',$language);
    $back=wp_validate_redirect(wp_unslash((string)($_POST['_bd_return']??'')),admin_url('admin.php?page=bd'));
    wp_safe_redirect($back);
    exit;
}
add_action('admin_post_bd_ui_save_prefs','bd_ui_save_prefs');

/** The top bar on every Blank Desk screen. */
function bd_ui_top_bar(): void {
    if(!bd_ui_is_desk_screen()) return;
    $prefs=bd_ui_prefs();
    $editions=(array)get_option('bd_editions',[]);
    $languages=function_exists('bd_allowed_languages')?bd_allowed_languages():[];
    $health=bd_ui_health();
    $stack=bd_ui_stack_label();
    $title=function_exists('get_admin_page_title')?trim((string)get_admin_page_title()):'';
    if($title==='') $title='Blank Desk';
    $page=isset($_GET['page'])?sanitize_key(wp_unslash((string)$_GET['page'])):'';
    $return=$page!==''?admin_url('admin.php?page='.$page):admin_url('admin.php?page=bd');
    echo '<div class="bd-ui-topbar"><div class="bd-ui-topbar-main">';
    echo '<a class="bd-ui-brand" href="'.esc_url(admin_url('admin.php?page=bd')).'">Blank Desk</a>';
    echo '<span class="bd-ui-page-title">'.esc_html($title).'</span>';
    echo '</div><div class="bd-ui-topbar-tools">';
    if($editions!==[]){
        echo '<form class="bd-ui-prefs bd-ui-global-selector" data-bd-ui-global-selector="1" aria-label="Global edition and language" method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        echo '<span class="bd-ui-prefs-label">View</span>';
        echo '<input type="hidden" name="action" value="bd_ui_save_prefs"><input type="hidden" name="_bd_return" value="'.esc_attr($return).'">';
        wp_nonce_field('bd_ui_prefs');
        echo '<label class="screen-reader-text" for="bd-ui-edition">Edition</label><select id="bd-ui-edition" name="edition">';
        $seen=false;
        foreach($editions as $e){
            $code=(string)($e['code']??''); if($code==='') continue;
            if($code===$prefs['edition']) $seen=true;
            echo '<option value="'.esc_attr($code).'"'.selected($prefs['edition'],$code,false).'>'.esc_html((string)($e['segment']??$code)).'</option>';
        }
        if(!$seen) echo '<option value="'.esc_attr($prefs['edition']).'" selected>'.esc_html($prefs['edition']).'</option>';
        echo '</select><label class="screen-reader-text" for="bd-ui-language">Language</label><select id="bd-ui-language" name="language">';
        $seen=false;
        foreach($languages as $code=>$label){
            $code=(string)$code; if($code==='') continue;
            if($code===$prefs['language']) $seen=true;
            echo '<option value="'.esc_attr($code).'"'.selected($prefs['language'],$code,false).'>'.esc_html((string)$label).'</option>';
        }
        if(!$seen) echo '<option value="'.esc_attr($prefs['language']).'" selected>'.esc_html($prefs['language']).'</option>';
        echo '</select><button class="button button-small">Apply</button></form>';
    }
    echo '<span class="bd-ui-badge bd-ui-badge-'.esc_attr(strtolower($stack)).'">'.esc_html($stack).'</span>';
    echo '<span class="bd-ui-chip bd-ui-chip-'.esc_attr($health['state']).'" title="'.esc_attr($health['detail']).'">'.esc_html($health['label']).'</span>';
    echo '</div></div>';
}
add_action('in_admin_header','bd_ui_top_bar');

/** Dashboard numbers from the functions the screens already use. */
function bd_ui_dashboard_data(): array {
    global $wpdb;
    $uid=get_current_user_id();
    $queue=bd_ui_queue_counts($uid);
    $pending=(int)($queue['pending']??0);
    $changes=(int)($queue['changes']??0);
    $failedJobs=bd_ui_failed_jobs_count();
    $backup=function_exists('bd_backup_list')?(bd_backup_list(1)[0]??[]):[];
    $counts=bd_ui_user_counts();
    $readers=(int)($counts['readers']??0);
    $paid=(int)($counts['paid']??0);
    $newsletter=(int)($counts['newsletter']??0);
    $views=function_exists('bd_stats_totals')?(int)(bd_stats_totals(current_time('Y-m-d'),current_time('Y-m-d'))['total']??0):0;
    $cron=get_option('bd_cron_last_run',[]);
    $cronAt=is_array($cron)?(string)($cron['at']??''):'';
    $hermes=get_user_by('login','hermes.service');
    $scopes=($hermes&&function_exists('bd_guard_service_scopes'))?bd_guard_service_scopes((int)$hermes->ID):[];
    $lastAi=$wpdb->get_row("SELECT target,created_at FROM {$wpdb->prefix}bd_audit WHERE target LIKE 'ai:%' ORDER BY id DESC LIMIT 1",ARRAY_A);
    $failedDeliveries=bd_ui_failed_deliveries_count();
    $attention=[];
    if($changes>0) $attention[]=['text'=>$changes.' stories sent back for changes','url'=>admin_url('admin.php?page=bd-queue')];
    if($failedJobs>0) $attention[]=['text'=>$failedJobs.' failed background jobs','url'=>admin_url('admin.php?page=bd-health')];
    if($failedDeliveries>0) $attention[]=['text'=>$failedDeliveries.' failed webhook deliveries','url'=>admin_url('admin.php?page=bd-automation').'#bd-events'];
    if($backup===[]||strtotime((string)($backup['created_at']??''))<current_time('timestamp')-7*86400) $attention[]=['text'=>'No backup in the last 7 days','url'=>admin_url('admin.php?page=bd-backup')];
    if($cronAt===''||strtotime($cronAt)<current_time('timestamp')-86400) $attention[]=['text'=>'Cron has not run in the last day','url'=>admin_url('admin.php?page=bd-health')];
    return [
        'pending'=>$pending,'changes'=>$changes,'failed_jobs'=>$failedJobs,
        'backup'=>$backup,'readers'=>$readers,'paid'=>$paid,'newsletter'=>$newsletter,'views'=>$views,
        'cron_at'=>$cronAt,'hermes'=>$hermes,'scopes'=>$scopes,'last_ai'=>$lastAi,
        'failed_deliveries'=>$failedDeliveries,'attention'=>$attention,
    ];
}

/** The home dashboard. Cards are links to the screens that own the number. */
function bd_ui_dashboard(): void {
    $d=bd_ui_dashboard_data();
    $backupAt=(string)($d['backup']['created_at']??'');
    $backupText=$backupAt!==''?bd_ui_ago($backupAt):'never';
    $cronText=$d['cron_at']!==''?bd_ui_ago($d['cron_at']):'never';
    $hermesText=$d['hermes'] instanceof WP_User?('user '.(int)$d['hermes']->ID):'not seeded';
    $scopes=$d['scopes']!==[]?implode(', ',$d['scopes']):'none';
    $lastAi=$d['last_ai']?((string)$d['last_ai']['target'].' · '.bd_ui_ago((string)$d['last_ai']['created_at'])):'no call yet';
    $cards=[
        ['label'=>'Queue','value'=>(string)$d['pending'],'hint'=>'Waiting for review','url'=>admin_url('admin.php?page=bd-queue')],
        ['label'=>'Changes','value'=>(string)$d['changes'],'hint'=>'Sent back to writers','url'=>admin_url('admin.php?page=bd-queue')],
        ['label'=>'Failed jobs','value'=>(string)$d['failed_jobs'],'hint'=>'Review on Health','url'=>admin_url('admin.php?page=bd-health')],
        ['label'=>'Last backup','value'=>$backupText,'hint'=>'Backup and Restore','url'=>admin_url('admin.php?page=bd-backup')],
        ['label'=>'Readers','value'=>(string)$d['readers'],'hint'=>'All reader accounts','url'=>admin_url('admin.php?page=bd-readers')],
        ['label'=>'Paid readers','value'=>(string)$d['paid'],'hint'=>'Active subscriptions','url'=>admin_url('admin.php?page=bd-readers')],
        ['label'=>'Newsletter','value'=>(string)$d['newsletter'],'hint'=>'Confirmed subscribers','url'=>admin_url('admin.php?page=bd-newsletter')],
        ['label'=>'Views today','value'=>(string)$d['views'],'hint'=>'Statistics','url'=>admin_url('admin.php?page=bd-statdesk')],
    ];
    echo '<div class="wrap bd-ui-dashboard">';
    echo '<h1>Blank Desk</h1><p class="bd-ui-lede">One desk for content, audience and operations. Every card opens the screen that owns the number.</p>';
    echo '<div class="bd-ui-card-grid">';
    foreach($cards as $c){
        echo '<a class="bd-ui-card" href="'.esc_url($c['url']).'"><span class="bd-ui-card-label">'.esc_html($c['label']).'</span><span class="bd-ui-card-value">'.esc_html($c['value']).'</span><span class="bd-ui-card-hint">'.esc_html($c['hint']).'</span></a>';
    }
    echo '</div>';
    echo '<div class="bd-ui-card-grid bd-ui-card-grid-small">';
    $small=[
        ['label'=>'Cron last run','value'=>$cronText,'hint'=>'Health','url'=>admin_url('admin.php?page=bd-health')],
        ['label'=>'Hermes identity','value'=>$hermesText,'hint'=>$scopes,'url'=>admin_url('admin.php?page=bd-automation')],
        ['label'=>'Last AI call','value'=>$lastAi,'hint'=>'Automation','url'=>admin_url('admin.php?page=bd-automation')],
        ['label'=>'Failed deliveries','value'=>(string)$d['failed_deliveries'],'hint'=>'Webhook delivery log','url'=>admin_url('admin.php?page=bd-automation').'#bd-events'],
    ];
    foreach($small as $c){
        echo '<a class="bd-ui-card bd-ui-card-small" href="'.esc_url($c['url']).'"><span class="bd-ui-card-label">'.esc_html($c['label']).'</span><span class="bd-ui-card-value">'.esc_html($c['value']).'</span><span class="bd-ui-card-hint">'.esc_html($c['hint']).'</span></a>';
    }
    echo '</div>';
    echo '<section class="bd-ui-section"><h2>What needs attention</h2>';
    if($d['attention']===[]){
        echo '<p class="bd-ui-empty">Nothing needs attention. The queue, jobs, deliveries, backup and cron are clear.</p>';
    } else {
        echo '<ul class="bd-ui-attention">';
        foreach($d['attention'] as $a) echo '<li><a href="'.esc_url($a['url']).'">'.esc_html($a['text']).'</a></li>';
        echo '</ul>';
    }
    echo '</section></div>';
}

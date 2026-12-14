<?php
/**
 * Clean the test rows a test sweep leaves behind.
 *
 * Run inside a stack:
 *   wp eval-file wp-content/plugins/blank-desk-core/install/clean-test-data.php --allow-root
 *
 * It removes only rows a test made:
 *   - users with a test email domain (@example.invalid), never user ID 1
 *   - bd_jobs rows with a test target (example.invalid, cron-*, cron-test:*, cron_test_provider,
 *     cus_no_user_*, bd602* youtube test jobs, the acceptance youtube payload) or a cron_unknown_* kind,
 *     plus bulk plan jobs whose stories are gone
 *   - bd_story posts a test made (queue-story-*, Queue Story *, Autosave proof/draft *, mig-story-*,
 *     Screen *, Ads block test *, auto probe draft *), with their revisions and meta
 *   - bd_newsletter rows with a test email domain
 *   - options with the bd_test_ prefix
 *
 * It refuses to run when the site is not local or development, and when the home host is not a loopback
 * address. It prints one line per table: what it deleted.
 *
 * The doctor loads this file with BD_TEST_DATA_LIB defined, so it defines the functions and does not run.
 */
defined('ABSPATH')||exit; // no strict_types here: wp eval-file evaluates this file as a string.

if(!function_exists('bd_test_data_local')){
    function bd_test_data_local(): bool {
        $env=function_exists('wp_get_environment_type')?wp_get_environment_type():'production';
        $host=(string)parse_url((string)home_url(),PHP_URL_HOST);
        return in_array($env,['local','development'],true)||in_array($host,['127.0.0.1','localhost','::1'],true);
    }
}

if(!function_exists('bd_test_data_sql')){
    /** One WHERE clause per table. Keep this the only place that decides what a test row is. */
    function bd_test_data_sql(): array {
        $like='%'.$GLOBALS['wpdb']->esc_like('@example.invalid');
        // Seeded staff are not test rows, even though the seed gives them an @example.invalid address. Guard tests
        // use a different domain (example.org) and the prefix gadminguard., so match the prefix as well, or those
        // users pile up run after run.
        $keep="user_login NOT LIKE '%.chief' AND user_login NOT LIKE '%.writer' AND user_login <> 'hermes.service'";
        // Prefix patterns: the name starts with the prefix, so the '%' goes at the end.
        $guard=$GLOBALS['wpdb']->esc_like('gadminguard.').'%';
        $gadmin=$GLOBALS['wpdb']->esc_like('gadmin.').'%';
        return [
            'users'      => "(user_email LIKE '{$like}' OR user_login LIKE '{$guard}' OR user_login LIKE '{$gadmin}') AND ID <> 1 AND {$keep}",
            'jobs'       => "(target LIKE '{$like}' OR target LIKE 'cron-%' OR target LIKE 'cron-test:%' OR target='cron_test_provider' OR target LIKE 'cus\\_no\\_user\\_%' OR target LIKE 'bd602%' OR payload='{\"media_id\":99,\"language\":\"it\",\"privacy\":\"private\",\"approval\":null}' OR target LIKE 'cron.%' OR target='doctor_probe' OR kind LIKE 'cron\\_unknown\\_%')",
            'stories'    => "(post_name LIKE 'queue-story-%' OR post_title LIKE 'Queue Story %' OR post_title LIKE 'Autosave proof %' OR post_title LIKE 'Autosave draft %' OR post_name LIKE 'mig-story-%' OR post_title LIKE 'Screen %' OR post_title LIKE 'Ads block test %' OR post_title LIKE 'auto probe draft %')",
            'newsletter' => "email LIKE '{$like}'",
            'options'    => "option_name LIKE 'bd\\_test\\_%'",
        ];
    }
}

if(!function_exists('bd_test_data_counts')){
    /** Count the test rows that are there now. No writes. */
    function bd_test_data_counts(): array {
        global $wpdb;
        $sql=bd_test_data_sql();
        return [
            'users'      => (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users} WHERE {$sql['users']}"),
            'jobs'       => (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs WHERE {$sql['jobs']}"),
            'stories'    => (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='bd_story' AND {$sql['stories']}"),
            'newsletter' => (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_newsletter WHERE {$sql['newsletter']}"),
            'options'    => (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE {$sql['options']}"),
        ];
    }
}

if(!function_exists('bd_test_data_purge')){
    /** Delete the test rows. Returns the deleted count per table. */
    function bd_test_data_purge(): array {
        global $wpdb;
        $sql=bd_test_data_sql();
        $out=['users'=>0,'jobs'=>0,'stories'=>0,'newsletter'=>0,'options'=>0];
        if(!function_exists('wp_delete_user')) require_once ABSPATH.'wp-admin/includes/user.php';
        foreach((array)$wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE {$sql['users']}") as $id){
            if(wp_delete_user((int)$id)) $out['users']++;
        }
        $out['jobs']=(int)$wpdb->query("DELETE FROM {$wpdb->prefix}bd_jobs WHERE {$sql['jobs']}");
        // Test stories go through wp_delete_post so revisions and meta go with them.
        if(!function_exists('wp_delete_post')) require_once ABSPATH.'wp-admin/includes/post.php';
        foreach((array)$wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='bd_story' AND {$sql['stories']}") as $sid){
            if(wp_delete_post((int)$sid,true)) $out['stories']++;
        }
        // Bulk plan jobs whose stories are gone are test garbage: a real plan always points at live stories.
        foreach((array)$wpdb->get_results("SELECT id,payload FROM {$wpdb->prefix}bd_jobs WHERE kind IN ('bulk_approve','bulk_publish')",ARRAY_A) as $bj){
            $plan=json_decode((string)($bj['payload']??''),true);
            $ids=[]; foreach((array)($plan['items']??[]) as $it) if(!empty($it['id'])) $ids[]=(int)$it['id'];
            if($ids===[]) continue;
            $alive=0; foreach($ids as $sid) if(get_post($sid)) $alive++;
            if($alive===0){ $wpdb->delete("{$wpdb->prefix}bd_jobs",['id'=>(int)$bj['id']]); $out['jobs']++; }
        }
        $out['newsletter']=(int)$wpdb->query("DELETE FROM {$wpdb->prefix}bd_newsletter WHERE {$sql['newsletter']}");
        $out['options']=(int)$wpdb->query("DELETE FROM {$wpdb->options} WHERE {$sql['options']}");
        return $out;
    }
}

if(!defined('BD_TEST_DATA_LIB')){
    if(!bd_test_data_local()){
        echo "REFUSED not a local site (environment ".wp_get_environment_type().', home '.home_url('/').")\n";
        echo "The cleaner deletes rows. Run it on a local or development desk only.\n";
        exit(1);
    }
    $before=bd_test_data_counts();
    echo 'before: '.implode(', ',array_map(fn($k,$v)=>$k.' '.$v,array_keys($before),$before))."\n";
    $done=bd_test_data_purge();
    foreach($done as $table=>$n) echo 'deleted '.$table.' '.$n."\n";
    $after=bd_test_data_counts();
    echo 'after: '.implode(', ',array_map(fn($k,$v)=>$k.' '.$v,array_keys($after),$after))."\n";
    echo 'cleaner '.($after===['users'=>0,'jobs'=>0,'stories'=>0,'newsletter'=>0,'options'=>0]?'CLEAN':'LEFT ROWS')."\n";
}

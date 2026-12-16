<?php
/**
 * Seed a fresh desk from the shipped plugins only: editions, sections,
 * home URL, schema version, memberships and the sample stories.
 * Idempotent. Run: wp eval-file wp-content/plugins/blank-desk-core/install/seed.php --allow-root
 */
global $wpdb;
if(!function_exists('bd_seed')){ fwrite(STDERR,"SEED_FAILED (blank-desk-core not active)\n"); exit(1); }
update_option('bd_home_url',home_url());
if(!get_option('bd_schema_version')) update_option('bd_schema_version',1);
// Take a fresh desk to the schema this release expects, and stamp versions.
$mig=function_exists('bd_migrate_run')?bd_migrate_run():['ran'=>[],'to'=>(int)get_option('bd_schema_version',0)];
$ver=function_exists('bd_versions_current')?bd_versions_current():[];
$s=bd_seed();
// The site administrator is a network admin on every desk. Seed it here, so a fresh desk works on
// its first load instead of waiting for the plugins_loaded guard to see the editions.
$adm=function_exists('bd_desk_seed_admin_memberships')?bd_desk_seed_admin_memberships():0;
$m=function_exists('bd_seed_memberships')?bd_seed_memberships():['made'=>[]];
$ed=(array)get_option('bd_editions',[]);
$sec=(array)get_option('bd_sections',[]);
$stories=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='bd_story' AND post_status<>'trash'");
$users=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_memberships");
if(function_exists('\\BlankDesk\\Grid\\bdg_seed_front')){ $g=\BlankDesk\Grid\bdg_seed_front(); echo "grid_front=".(!empty($g['ok'])?'ok':'error')." created=".(!empty($g['created'])?'yes':'no')." version=".(int)($g['version']??0)." posts=".(int)($g['posts']??0)." page=".(int)($g['page']??0).(empty($g['ok'])?' error_text='.(string)($g['error']??''):'')."\n"; }
echo "SEED_OK\n";
echo "schema=".$mig['to']." migrations_run=".count((array)$mig['ran'])." plugins_stamped=".count($ver)."\n";
echo "editions=".count($ed)." sections=".count($sec)." stories=$stories memberships=$users admin_members=$adm new_members=".count((array)($m['made']??[]))." new_stories=".count((array)($s['made']??[]))."\n";
exit(0);

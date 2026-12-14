<?php
/**
 * Restore verification. Reads only. Run against a restored database:
 *   wp eval-file wp-content/plugins/blank-desk-core/tests/verify.php
 */
global $wpdb;
$stories=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='bd_story' AND post_status<>'trash'");
$published=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='bd_story' AND post_status='publish'");
$members=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_memberships");
$jobs=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_jobs");
$audit=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit");
$redirects=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}bd_redirects");
$routesOk=bd_routes()->resolve('/Rome/Italian/Economy/')['type']==='section' && bd_routes()->resolve('/Brussels/German/')['type']==='edition-language';
$romeChief=get_user_by('login','rome.chief');
$aclOk=$romeChief && bd_can((int)$romeChief->ID,'rome','publish','it','economy');
$episodes=count(get_option('bd_podcast_episodes',[])?:[]);
$billing=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key='bd_plan'");
$assets=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment'");
echo "stories=$stories published=$published memberships=$members jobs=$jobs audit=$audit redirects=$redirects episodes=$episodes billing_rows=$billing assets=$assets\n";
echo "routes_ok=".($routesOk?1:0)." acl_ok=".($aclOk?1:0)." siteurl=".get_option('siteurl')."\n";
echo ($stories>0 && $members>0 && $routesOk && $aclOk && $billing>0)?"VERIFY_OK\n":"VERIFY_FAILED\n";

<?php
/**
 * Standalone core compatibility for this plugin.
 * It loads a bundled copy of the shared Blank Desk classes only when the core
 * plugin is not active, and defines the small set of core helpers this plugin
 * calls. When blank-desk-core is active, every class and function below is
 * already defined and this file does nothing.
 */
defined('ABSPATH')||exit;
// The bundled copy is for a site without the core plugin. It must not load while core is only *not yet*
// active, as during a fresh activation: that is how the same class or function gets declared twice.
$GLOBALS['bd_active_plugins']=(array)get_option('active_plugins',[]);
$GLOBALS['bd_active_paths']=strtolower(implode("\n",$GLOBALS['bd_active_plugins']));
$GLOBALS['bd_core_active']=str_contains($GLOBALS['bd_active_paths'],'blank-desk-core/')||str_contains($GLOBALS['bd_active_paths'],'atlasdesk')||str_contains($GLOBALS['bd_active_paths'],'multi-desk-newsroom');
$GLOBALS['bd_guard_active']=str_contains($GLOBALS['bd_active_paths'],'blank-desk-guard/')||str_contains($GLOBALS['bd_active_paths'],'aegisdesk')||str_contains($GLOBALS['bd_active_paths'],'security-guard');
$GLOBALS['bd_distribution_active']=str_contains($GLOBALS['bd_active_paths'],'blank-desk-distribution/')||str_contains($GLOBALS['bd_active_paths'],'relaydesk')||str_contains($GLOBALS['bd_active_paths'],'distribution-queue');
$GLOBALS['bd_editorial_active']=str_contains($GLOBALS['bd_active_paths'],'blank-desk-editorial/')||str_contains($GLOBALS['bd_active_paths'],'quilldesk')||str_contains($GLOBALS['bd_active_paths'],'editorial-workflow');
if(!$GLOBALS['bd_core_active'] && !class_exists('EclecticEdition\\BlankDesk\\Access')){
    require_once __DIR__.'/blankdesk-classes.php';
}
use EclecticEdition\BlankDesk\{Access,Editions,Routes,Sections};

if(!function_exists('bd_editions_opt') && !$GLOBALS['bd_core_active']){ function bd_editions_opt(): array { return get_option('bd_editions',Editions::seed()); } }
if(!function_exists('bd_sections_opt') && !$GLOBALS['bd_core_active']){ function bd_sections_opt(): array { return get_option('bd_sections',Sections::seed()); } }
if(!function_exists('bd_story_url') && !$GLOBALS['bd_core_active']){ function bd_story_url(int $id): string {
    $edition=(string)get_post_meta($id,'bd_edition',true); $lang=(string)get_post_meta($id,'bd_language',true); $section=(string)get_post_meta($id,'bd_primary_section',true);
    $slug=(string)get_post_field('post_name',$id); if($edition==='') return get_permalink($id)?:'';
    try{ return (new Routes(bd_editions_opt(),bd_sections_opt()))->url($edition,$lang!==''?$lang:null,$section!==''?$section:null,$slug!==''?$slug:null); }catch(\Throwable $e){ return get_permalink($id)?:''; }
} }
if(!function_exists('bd_memberships_invalidate')){ function bd_memberships_invalidate(?int $uid=null): void { if($uid===null) unset($GLOBALS['bd_memberships_memo']); else unset($GLOBALS['bd_memberships_memo'][$uid]); } }
if(!function_exists('bd_memberships_for') && !$GLOBALS['bd_editorial_active']){ function bd_memberships_for(int $uid): array { if(isset($GLOBALS['bd_memberships_memo'][$uid])) return $GLOBALS['bd_memberships_memo'][$uid]; global $wpdb; $t=$wpdb->prefix.'bd_memberships'; $tableOk=$GLOBALS['bd_memberships_table_ok']??null; if($tableOk===null){ $tableOk=((string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$t))===$t); $GLOBALS['bd_memberships_table_ok']=$tableOk; } if(!$tableOk){ $GLOBALS['bd_memberships_memo'][$uid]=[]; return []; } $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE user_id=%d",$uid),ARRAY_A)?:[]; $out=[]; foreach($rows as $r) $out[(string)$r['edition']]=['role'=>(string)$r['role'],'languages'=>json_decode((string)($r['languages']??'[]'),true)?:[],'sections'=>json_decode((string)($r['sections']??'[]'),true)?:[]]; $GLOBALS['bd_memberships_memo'][$uid]=$out; return $out; } }
if(!function_exists('bd_can') && !$GLOBALS['bd_editorial_active']){ function bd_can(int $uid,string $edition,string $action,string $lang='',string $section=''): bool { if(user_can($uid,'manage_options')) return true; $m=bd_memberships_for($uid); if(!isset($m[$edition])) return false; $row=$m[$edition]; if(($row['role']??'')==='network_admin') return true; if($lang!==''&&!empty($row['languages'])&&!in_array($lang,$row['languages'],true)) return false; if($section!==''&&!empty($row['sections'])&&!in_array($section,$row['sections'],true)) return false; if($action==='read') return true; if($action==='edit_own') return in_array($row['role']??'',['writer','section_editor','chief_editor'],true); if(in_array($action,['review','approve','publish','manage_front','manage_any'],true)) return in_array($row['role']??'',['section_editor','chief_editor','network_admin'],true); return false; } }
if(!function_exists('bd_audit') && !$GLOBALS['bd_core_active'] && !$GLOBALS['bd_guard_active']){ function bd_audit(int $actor,string $target,string $action,string $outcome): bool { global $wpdb; static $ready=false; if(!$ready){ require_once ABSPATH.'wp-admin/includes/upgrade.php'; $c=$wpdb->get_charset_collate(); dbDelta("CREATE TABLE {$wpdb->prefix}bd_audit (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, actor BIGINT NOT NULL DEFAULT 0, target VARCHAR(128) NOT NULL, action VARCHAR(64) NOT NULL, outcome VARCHAR(32) NOT NULL, request_id VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (id), KEY actor_time (actor,created_at)) $c;"); $ready=true; } return $wpdb->insert("{$wpdb->prefix}bd_audit",['actor'=>$actor,'target'=>substr($target,0,128),'action'=>substr($action,0,64),'outcome'=>substr($outcome,0,32),'request_id'=>wp_generate_password(12,false),'created_at'=>current_time('mysql')])!==false; } }
if(!function_exists('bd_queue_job') && !$GLOBALS['bd_distribution_active']){ function bd_queue_job(string $kind,string $target,array $payload): int { global $wpdb; static $ready=false; if(!$ready){ require_once ABSPATH.'wp-admin/includes/upgrade.php'; $c=$wpdb->get_charset_collate(); dbDelta("CREATE TABLE {$wpdb->prefix}bd_jobs (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, kind VARCHAR(32) NOT NULL, target VARCHAR(255) NOT NULL, payload LONGTEXT, status VARCHAR(16) NOT NULL DEFAULT 'queued', external_id VARCHAR(255) NOT NULL DEFAULT '', attempts INT NOT NULL DEFAULT 0, started_at DATETIME NULL, finished_at DATETIME NULL, last_error TEXT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (id), KEY kind_status (kind,status), KEY status_created (status,created_at)) $c;"); $ready=true; } $wpdb->insert("{$wpdb->prefix}bd_jobs",['kind'=>$kind,'target'=>$target,'payload'=>wp_json_encode($payload),'status'=>'queued','external_id'=>'','created_at'=>current_time('mysql',true)]); return (int)$wpdb->insert_id; } }

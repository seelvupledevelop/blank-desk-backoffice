<?php
/**
 * Plugin Name: Blank Desk Readers
 * Description: Reader accounts, login, dashboard, cookie preferences, newsletter, paid/free status, paywall, privacy and automatic retention.
 * Version: 0.14.3
 * Requires at least: 6.5
 * Requires PHP: 8.2
 * Author: Eclectic Edition
 * Text Domain: blank-desk-readers
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

require_once __DIR__.'/includes/core-fallback.php';
use EclecticEdition\BlankDesk\{Paywall,Plans,StripeSignature,StripeEvent};

require_once __DIR__.'/includes/mailer.php';
require_once __DIR__.'/includes/billing.php';
require_once __DIR__.'/includes/prefs.php';
require_once __DIR__.'/includes/saved.php';
require_once __DIR__.'/includes/votes.php';
require_once __DIR__.'/includes/wp-ulike.php';
require_once __DIR__.'/includes/newsletter.php';
require_once __DIR__.'/includes/campaign.php';
require_once __DIR__.'/includes/retention.php';
require_once __DIR__.'/includes/account.php';
require_once __DIR__.'/includes/reader-rest.php';
require_once __DIR__.'/includes/admin.php';
// Activity and login logs moved to blank-desk-activity and blank-desk-users (BD-701, BD-702):
// one table, one owner. Login hooks and bd_activity_log() now live there.
require_once __DIR__.'/includes/wall.php';
require_once __DIR__.'/includes/metered.php';
require_once __DIR__.'/includes/dunning.php';
require_once __DIR__.'/includes/micropay.php';
require_once __DIR__.'/includes/social-login.php';
require_once __DIR__.'/includes/magic-link.php';
require_once __DIR__.'/includes/onboarding.php';
require_once __DIR__.'/includes/paywall-ab.php';
require_once __DIR__.'/includes/gdpr-portability.php';
require_once __DIR__.'/includes/notes.php';
require_once __DIR__.'/includes/bookmarks.php';
require_once __DIR__.'/includes/reading-history.php';
require_once __DIR__.'/includes/referral.php';
require_once __DIR__.'/includes/first-click-free.php';

require_once __DIR__.'/includes/coupons.php';
require_once __DIR__.'/includes/engagement.php';
require_once __DIR__.'/includes/donations.php';

// Dark-launch defaults for new features. Only missing keys are set; user edits are preserved.
add_action('init',function(){
    $flags=get_option('bd_feature_flags',[]);
    if(!is_array($flags)) $flags=[];
    $defaults=['referral'=>['percent'=>100,'enabled'=>true],'first-click-free'=>['percent'=>100,'enabled'=>true],
        'engagement'=>['percent'=>0,'enabled'=>false],'coupons'=>['percent'=>0,'enabled'=>false],
        'votes'=>['percent'=>100,'enabled'=>false]];
    $changed=false;
    foreach($defaults as $k=>$v){ if(!isset($flags[$k])){ $flags[$k]=$v; $changed=true; } }
    if($changed) update_option('bd_feature_flags',$flags);
});

// --- Access level: staff | paid | free | expired | anonymous ---
function bd_reader_access(int $uid=0): array {
    if($uid && current_user_can('edit_posts')) return ['access'=>'staff','plan'=>'staff'];
    if(!$uid) return ['access'=>'anonymous','plan'=>'free'];
    $plan=(string)get_user_meta($uid,'bd_plan',true) ?: 'free';
    $status=(string)get_user_meta($uid,'bd_subscription_status',true) ?: 'none';
    return ['access'=>Plans::label($plan,$status),'plan'=>$plan];
}
function bd_is_paid(int $uid=0): bool { return bd_reader_access($uid)['access']==='paid'; }
function bd_plan_label(int $uid=0): string { $a=bd_reader_access($uid); return $a['access']==='paid'?ucfirst((string)$a['plan']).' member':ucfirst($a['access']).' reader'; }

// Single render path: article body, excerpt, feed and REST all come through here.
function bd_story_body(int $id,array $access): string {
    // An unverified new reader cannot use paid access yet. This is a render gate;
    // bd_reader_access() remains the single read function.
    $reader=(int)get_current_user_id();
    if($reader>0 && ($access['access']??'')==='paid' && function_exists('bd_email_verified') && !bd_email_verified($reader)){
        $access=['access'=>'free','plan'=>(string)($access['plan']??'free')];
    }
    $blocks=get_post_meta($id,'bd_blocks',true); if(!is_array($blocks)||!$blocks) $blocks=[['type'=>'paragraph','text'=>wp_strip_all_tags((string)get_post_field('post_content',$id))]];
    // Metered paywall: a non-paid reader may read N free stories per month.
    $metered = function_exists('bd_metered_status') && bd_metered_status($id);
    $full = false;
    if ($metered) {
        if ($reader <= 0) {
            $full = true; // anonymous and crawlers get the free reads
        } elseif (bd_is_paid($reader) || ($access['access'] ?? '') === 'staff') {
            $full = true;
        } elseif (function_exists('bd_metered_can_read') && bd_metered_can_read($reader, $id)) {
            $full = true;
            if (function_exists('bd_metered_record')) bd_metered_record($reader, $id);
        }
    }
    // First-click-free: crawlers and first N reads see the full story.
    if (!$full && function_exists('bd_fcf_can_read') && bd_fcf_can_read($reader, $id)) {
        $full = true;
        if (function_exists('bd_fcf_record')) bd_fcf_record($reader, $id);
    }
    if ($full) {
        $kept = $blocks;
    } else {
        $kept = Paywall::stripFor($blocks, (string)$access['access'], (string)$access['plan']);
    }
    $html = '<div class="bd-story">'.bd_render_blocks($kept).'</div>';
    // Public correction / retraction notes.
    $corr = get_post_meta($id,'bd_correction',true);
    if (is_array($corr) && !empty($corr['note'])) $html .= '<p class="bd-correction" data-bd-correction="1">Correction: '.esc_html((string)$corr['note']).'</p>';
    $retr = get_post_meta($id,'bd_retraction',true);
    if (is_array($retr) && !empty($retr['reason'])) $html .= '<p class="bd-retraction" data-bd-retraction="1">Retracted: '.esc_html((string)$retr['reason']).'</p>';
    if (count($kept) < count($blocks)) {
        $wall = $metered ? (string) get_option('bd_wall_copy_metered', 'You have used your free reads this month. Subscribe to keep reading.') : ($access['access']==='anonymous' ? get_option('bd_wall_copy','Subscribe to read the full story.') : get_option('bd_wall_copy_free','Subscribe to read the full story.'));
        $html .= '<p class="bd-wall" data-bd-wall="1">'.esc_html($wall).'</p>';
    }
    return $html;
}
add_filter('the_content',function($c){ if(!is_singular('bd_story')) return $c; return bd_story_body(get_queried_object_id(),bd_reader_access(get_current_user_id())); },20);
add_filter('get_the_excerpt',function($e){ if(get_post_type()!=='bd_story') return $e; $blocks=get_post_meta(get_queried_object_id(),'bd_blocks',true)?:[]; $t=Paywall::teaser(is_array($blocks)?$blocks:[]); $lead=(string)get_post_meta(get_queried_object_id(),'bd_lead',true); return $lead!==''?$lead:wp_trim_words(wp_strip_all_tags(implode(' ',array_column($t,'text'))),30); },20);
add_filter('the_content_feed',function($c){ if(get_post_type()!=='bd_story') return $c; $blocks=get_post_meta(get_queried_object_id(),'bd_blocks',true)?:[]; return '<div class="bd-story">'.bd_render_blocks(Paywall::teaser(is_array($blocks)?$blocks:[])).'</div>'; });
add_filter('the_excerpt_rss',function($e){ if(get_post_type()!=='bd_story') return $e; return (string)get_post_meta(get_queried_object_id(),'bd_lead',true); });

// --- Entitlement write path (used by tests, CLI and the future Stripe adapter) ---
function bd_apply_entitlement(int $uid,string $plan,string $status,string $customer='',string $reason=''): void {
    update_user_meta($uid,'bd_plan',$plan); update_user_meta($uid,'bd_subscription_status',$status); if($customer!=='') update_user_meta($uid,'bd_customer',$customer);
    $action='entitlement:'.$status;
    if($reason!==''){ $action.=':'.substr(sanitize_key($reason),0,40); update_user_meta($uid,'bd_manual_access',1); }
    else delete_user_meta($uid,'bd_manual_access');
    bd_audit($uid,"reader:$uid",$action,'ok');
}

// --- Privacy: verified deletion only. Email alone is not enough. ---
add_filter('wp_privacy_personal_data_exporters',function($e){ $e['bd-readers']=['exporter_friendly_name'=>'Blank Desk Reader','callback'=>'bd_export_reader']; return $e; });
function bd_export_reader($email,$page=1){
    $u=get_user_by('email',$email); $rows=[];
    if($u){
        $rows=[
            ['name'=>'Plan','value'=>(string)get_user_meta($u->ID,'bd_plan',true)],
            ['name'=>'Subscription','value'=>(string)get_user_meta($u->ID,'bd_subscription_status',true)],
            ['name'=>'Preferences','value'=>wp_json_encode(bd_prefs_for_user($u->ID))],
            ['name'=>'Sign-in providers','value'=>wp_json_encode((array)get_user_meta($u->ID,'bd_social_providers',true))],
        ];
        if(function_exists('bd_vote_export_for_user')) $rows[]=['name'=>'Votes','value'=>wp_json_encode(bd_vote_export_for_user($u->ID))];
    }
    $prefs=bd_prefs_get();
    return ['data'=>[['group_id'=>'bd-readers','group_label'=>'Reader','item_id'=>1,'data'=>$rows?:[['name'=>'Preferences','value'=>wp_json_encode($prefs)]]]],'done'=>true];
}
add_filter('wp_privacy_personal_data_erasers',function($e){ $e['bd-readers']=['eraser_friendly_name'=>'Blank Desk Reader','callback'=>'bd_erase_reader']; return $e; });
function bd_erase_reader($email,$page=1){
    global $wpdb;
    $u=get_user_by('email',$email);
    // Email alone is never authorization: a verified privacy request must exist.
    if(!$u || !bd_privacy_request_verified($email)) return ['items_removed'=>false,'items_retained'=>true,'messages'=>['Deletion requires a verified request.'],'done'=>true];
    foreach(['bd_plan','bd_subscription_status','bd_customer','bd_saved','bd_prefs','bd_last_login','bd_access_until','bd_email_verified','bd_email_verify_hash','bd_email_verify_expires','bd_metered_reads','bd_metered_month','bd_social_provider','bd_social_providers','bd_social_google_id','bd_social_vk_id'] as $k) delete_user_meta($u->ID,$k);
    if(function_exists('bd_vote_forget_user')) bd_vote_forget_user($u->ID);
    $anon='deleted+'.$u->ID.'@example.invalid'; $plain=strtolower($u->user_email);
    $wpdb->update("{$wpdb->prefix}bd_newsletter",['email'=>$anon,'status'=>'unsubscribed','unsubscribed_at'=>current_time('mysql')],['email'=>$plain]);
    $wpdb->update("{$wpdb->prefix}bd_consent",['email'=>$anon],['email'=>$plain]);
    if($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}bd_activity'")==="{$wpdb->prefix}bd_activity") $wpdb->update("{$wpdb->prefix}bd_activity",['user_id'=>0],['user_id'=>$u->ID]);
    if($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}bd_mail_log'")==="{$wpdb->prefix}bd_mail_log") $wpdb->update("{$wpdb->prefix}bd_mail_log",['to_address'=>$anon],['to_address'=>$plain]);
    if($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}bd_memberships'")==="{$wpdb->prefix}bd_memberships") $wpdb->delete("{$wpdb->prefix}bd_memberships",['user_id'=>$u->ID]);
    wp_update_user(['ID'=>$u->ID,'user_email'=>$anon,'display_name'=>'Deleted reader']);
    bd_audit(0,"reader:$u->ID",'erase','ok');
    return ['items_removed'=>true,'items_retained'=>false,'messages'=>[],'done'=>true];
}
function bd_privacy_request_verified(string $email): bool { $r=get_option('bd_privacy_requests',[]); return is_array($r)&&!empty($r[strtolower($email)]['verified']); }
/** Issue a one-time, one-hour token for an operator-assisted privacy request. The raw token is returned once and never stored. */
function bd_privacy_request_issue(string $email,string $purpose='export'): array {
    $email=strtolower(sanitize_email($email));
    if(!is_email($email)) return ['ok'=>false,'error'=>'bad_email'];
    if(!in_array($purpose,['export','erase'],true)) return ['ok'=>false,'error'=>'bad_purpose'];
    $token=bin2hex(random_bytes(32));
    $r=get_option('bd_privacy_requests',[])?:[];
    $r[$email]=['verified'=>false,'purpose'=>$purpose,'at'=>time(),'expires'=>time()+3600,'token_hash'=>hash('sha256',$token)];
    update_option('bd_privacy_requests',$r,false);
    return ['ok'=>true,'token'=>$token,'expires'=>$r[$email]['expires']];
}
function bd_privacy_request_purpose(string $email): string {
    $row=(get_option('bd_privacy_requests',[])?:[])[strtolower(sanitize_email($email))]??[];
    return in_array(($row['purpose']??''),['export','erase'],true)?(string)$row['purpose']:'export';
}
/** Send a self-service privacy link through the transactional stream. The raw token is never in the option. */
function bd_privacy_request_mail(int $uid,string $purpose): array {
    $u=get_userdata($uid); if(!$u) return ['ok'=>false,'error'=>'no_user'];
    $issued=bd_privacy_request_issue($u->user_email,$purpose);
    if(empty($issued['ok'])) return $issued;
    $link=add_query_arg(['bd_email'=>rawurlencode($u->user_email),'bd_token'=>(string)$issued['token']],bd_account_url('privacy'));
    $html=bd_mail_wrap('Your privacy request link',
        '<p>Hello '.esc_html($u->display_name).',</p><p>Use this one-time link to continue your privacy request. It expires in one hour.</p>'
        .'<p><a href="'.esc_url($link).'" style="display:inline-block;padding:10px 16px;background:#0b5cad;color:#fff;text-decoration:none">Open the privacy page</a></p>'
        .'<p>If the button does not work, open this link:<br>'.esc_html($link).'</p>'
        .'<p>If you did not ask for this, ignore this email.</p>');
    $text="Your privacy request link (one hour): $link\n";
    $mail=bd_mail_outbox('privacy_request',$u->user_email,'Your privacy request link',$text,$html,['email'=>$u->user_email,'link'=>$link,'purpose'=>$purpose]);
    return ['ok'=>($mail['ok']??false)===true,'job_id'=>(int)($mail['job_id']??0),'link'=>$link,'error'=>(string)($mail['error']??'')];
}

/** Verify the one-time token. A wrong, missing, used or expired token changes nothing. */
function bd_privacy_request_verify(string $email,string $token): bool {
    $email=strtolower(sanitize_email($email)); if(!is_email($email)||$token==='') return false;
    $r=get_option('bd_privacy_requests',[])?:[]; $row=$r[$email]??null;
    if(!is_array($row)||empty($row['token_hash'])||empty($row['expires'])||(int)$row['expires']<time()) return false;
    if(!hash_equals((string)$row['token_hash'],hash('sha256',$token))) return false;
    $r[$email]['verified']=true; $r[$email]['verified_at']=time(); $r[$email]['expires']=0; unset($r[$email]['token_hash']);
    update_option('bd_privacy_requests',$r,false);
    return true;
}
/** A story body depends on reader access, so no shared page cache may store it. */
function bd_story_cache_policy(): array { return ['cacheable'=>false,'vary'=>'reader_access','reason'=>'Story HTML depends on the signed-in reader level.']; }
add_action('template_redirect',function(){ if(!is_singular('bd_story')) return; if(!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true); nocache_headers(); },1);
/** A reader may be shown in public author/profile surfaces only after verification. Existing readers have no flag and stay visible. */
function bd_reader_public(int $uid): bool { return $uid>0 && bd_email_verified($uid); }
add_action('template_redirect',function(){
    if(!is_author()) return;
    $uid=(int)get_queried_object_id();
    if($uid>0 && !bd_reader_public($uid)){
        global $wp_query; $wp_query->set_404(); status_header(404); nocache_headers(); include get_query_template('404'); exit;
    }
},2);
add_filter('rest_user_query',function(array $args,$request): array {
    if(is_user_logged_in()&&current_user_can('list_users')) return $args;
    $mq=(array)($args['meta_query']??[]);
    $mq[]=['relation'=>'OR',['key'=>'bd_email_verified','value'=>'0','compare'=>'!='],['key'=>'bd_email_verified','compare'=>'NOT EXISTS']];
    $args['meta_query']=$mq;
    return $args;
},10,2);

// Hermes / MCP command for reader paid status changes.
add_action('plugins_loaded', function (): void {
    if (!function_exists('bd_hermes_register_command')) return;
    bd_hermes_register_command('reader-set-status', [
        'description' => 'Set one reader subscription status (paid, free or expired) through the entitlement path.',
        'ability' => 'readers:write', 'kind' => 'write', 'maps_to' => 'readers',
        'schema' => ['type' => 'object', 'required' => ['user_id', 'status'], 'properties' => [
            'user_id' => ['type' => 'integer', 'minimum' => 1],
            'status' => ['type' => 'string', 'enum' => ['paid', 'free', 'expired']],
            'plan' => ['type' => 'string'],
            'days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 3650],
            'reason' => ['type' => 'string'],
            'dry_run' => ['type' => 'boolean'],
        ]],
        'handler' => function (array $args, int $uid): array|WP_Error {
            $target = (int)($args['user_id'] ?? 0);
            if ($target < 1 || !get_userdata($target)) return new WP_Error('bd_reader_not_found', 'Reader not found', ['status' => 404]);
            $status = (string)($args['status'] ?? '');
            $reason = sanitize_key((string)($args['reason'] ?? 'hermes_status'));
            if ($reason === '') $reason = 'hermes_status';
            if ($status === 'paid') {
                $plan = sanitize_key((string)($args['plan'] ?? 'digital')) ?: 'digital';
                $days = max(1, min(3650, (int)($args['days'] ?? 30)));
                bd_apply_entitlement($target, $plan, 'active', '', $reason);
                update_user_meta($target, 'bd_access_until', gmdate('Y-m-d H:i:s', time() + $days * 86400));
            } elseif ($status === 'expired') {
                $plan = sanitize_key((string)($args['plan'] ?? '')) ?: ((string)get_user_meta($target, 'bd_plan', true) ?: 'digital');
                bd_apply_entitlement($target, $plan, 'expired', '', $reason);
                delete_user_meta($target, 'bd_access_until');
            } else {
                bd_apply_entitlement($target, 'free', 'none', '', '');
                delete_user_meta($target, 'bd_access_until');
            }
            return [
                'ok' => true, 'user_id' => $target, 'status' => $status,
                'plan' => (string)get_user_meta($target, 'bd_plan', true),
                'subscription_status' => (string)get_user_meta($target, 'bd_subscription_status', true),
                'access_until' => (string)get_user_meta($target, 'bd_access_until', true),
            ];
        },
    ]);
}, 20);

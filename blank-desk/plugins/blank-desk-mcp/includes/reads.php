<?php
/**
 * Read tools for every Blank Desk plugin.
 *
 * The registry commands act. These tools only look: site stats, job queues,
 * backups, ad placements, newsletter status, the audit tail, webhooks and one
 * read surface for each plugin's main data. Every tool is read scope except
 * replay-delivery, which puts one failed webhook row back in the queue.
 *
 * No secrets, API keys, passwords or full e-mail addresses are returned.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Tool definitions added by this file. */
function bd_mcp_ext_defs(): array {
    static $cache=null;
    if($cache!==null) return $cache;
    $empty=['type'=>'object','properties'=>(object)[]];
    $limit=['type'=>'integer','minimum'=>1,'maximum'=>200,'description'=>'Rows to return. Default 20.'];
    $defs=[
        'site-stats'=>[
            'description'=>'Read site statistics: views per story, desk and language, StatDesk geo and heat totals, most read stories and conversion counts. No personal data.',
            'ability'=>'stats:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'from'=>['type'=>'string','description'=>'Start day YYYY-MM-DD. Default: 7 days back.'],
                'to'=>['type'=>'string','description'=>'End day YYYY-MM-DD. Default: today.'],
                'desk'=>['type'=>'string','description'=>'Desk code, for example global or rome.'],
                'language'=>['type'=>'string','description'=>'Language code, for example en.'],
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>50,'description'=>'Top stories to return. Default 10.'],
            ]],
        ],
        'list-jobs'=>[
            'description'=>'Read the automation job queue: recent jobs, one kind or one status, plus queued, failed and refused counts per kind. No job payloads, targets or message data.',
            'ability'=>'jobs:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'kind'=>['type'=>'string','description'=>'Job kind, for example newsletter or youtube_upload.'],
                'status'=>['type'=>'string','description'=>'Job status, for example queued, planned, done or failed.'],
                'limit'=>$limit,
            ]],
        ],
        'list-job-queue'=>[
            'description'=>'Read the JobDesk background queue: counts by status and kind, the runner in use, and recent queue items. No job payloads, targets or message data.',
            'ability'=>'jobs:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'status'=>['type'=>'string','description'=>'Queue status, for example queued, running, done or failed.'],
                'limit'=>$limit,
            ]],
        ],
        'list-backups'=>[
            'description'=>'List SafeDesk backups with kind, status, size, checksum and time, plus the backup settings. No file paths.',
            'ability'=>'backups:read',
            'inputSchema'=>['type'=>'object','properties'=>['limit'=>$limit]],
        ],
        'list-ad-placements'=>[
            'description'=>'List EmberDesk ad placements, the slot registry and the ads.txt body.',
            'ability'=>'ads:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>500,'description'=>'Placements to return. Default 100.'],
            ]],
        ],
        'newsletter-status'=>[
            'description'=>'Read newsletter status: lists, subscriber counts, campaigns, Morning mail lists and recent campaign failures. One campaign by id when asked.',
            'ability'=>'newsletter:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'id'=>['type'=>'integer','description'=>'Read one campaign by id.'],
                'list_key'=>['type'=>'string','description'=>'List key, for example rome-it, rome-en or global.'],
                'limit'=>$limit,
            ]],
        ],
        'audit-tail'=>[
            'description'=>'Read the newest audit rows. Filter by target, action or outcome. No arguments are stored in the audit table.',
            'ability'=>'audit:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'limit'=>$limit,
                'target'=>['type'=>'string','description'=>'Exact target, for example mcp:site-status.'],
                'action'=>['type'=>'string','description'=>'Exact action, for example call.'],
                'outcome'=>['type'=>'string','description'=>'Exact outcome, for example ok, denied or failed.'],
            ]],
        ],
        'list-webhooks'=>[
            'description'=>'List outbound webhook endpoints: name, URL, events, active state and last delivery. Secrets are never returned.',
            'ability'=>'webhooks:read',
            'inputSchema'=>$empty,
        ],
        'list-failed-deliveries'=>[
            'description'=>'List webhook delivery rows by status (failed by default) with endpoint, attempts and last error. Payloads are not returned.',
            'ability'=>'webhooks:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'status'=>['type'=>'string','description'=>'failed (default), queued, delivered or all.'],
                'endpoint_id'=>['type'=>'integer','description'=>'Only rows for one endpoint.'],
                'limit'=>$limit,
            ]],
        ],
        'replay-delivery'=>[
            'description'=>'Put one failed webhook delivery back in the queue with a fresh attempt count. Safe mode: pass confirm=true. Supports dry_run=true.',
            'kind'=>'write','required_scope'=>'write','ability'=>'webhooks:manage','confirm'=>true,
            'inputSchema'=>['type'=>'object','required'=>['id'],'properties'=>[
                'id'=>['type'=>'integer','description'=>'Outbox row id from list-failed-deliveries.'],
                'confirm'=>['type'=>'boolean','description'=>'Must be true to replay.'],
                'dry_run'=>['type'=>'boolean'],
            ]],
        ],
        'editorial-queue'=>[
            'description'=>'Read the QuillDesk newsroom queue for one post status, with the count the caller may review.',
            'ability'=>'stories:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'status'=>['type'=>'string','description'=>'Post status. Default pending_review.'],
                'limit'=>$limit,
            ]],
        ],
        'list-issues'=>[
            'description'=>'List QuillDesk issues for one desk, or the published issue archive.',
            'ability'=>'stories:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'edition'=>['type'=>'string','description'=>'Desk code. Empty means every desk.'],
                'archive'=>['type'=>'boolean','description'=>'Only published issues.'],
            ]],
        ],
        'list-corrections'=>[
            'description'=>'Read the public corrections log, newest first.',
            'ability'=>'stories:read',
            'inputSchema'=>['type'=>'object','properties'=>['limit'=>$limit]],
        ],
        'list-editorial-templates'=>[
            'description'=>'List story templates with their block counts. Pass a name to read one template.',
            'ability'=>'stories:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'name'=>['type'=>'string','description'=>'Template name. Empty lists every template.'],
            ]],
        ],
        'editorial-calendar'=>[
            'description'=>'Read editorial deadlines in a date window.',
            'ability'=>'stories:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'from'=>['type'=>'string','description'=>'Start day YYYY-MM-DD.'],
                'to'=>['type'=>'string','description'=>'End day YYYY-MM-DD.'],
            ]],
        ],
        'list-revisions'=>[
            'description'=>'List the saved revisions of one story.',
            'ability'=>'stories:read',
            'inputSchema'=>['type'=>'object','required'=>['id'],'properties'=>[
                'id'=>['type'=>'integer','description'=>'Story id.'],
            ]],
        ],
        'find-duplicate-stories'=>[
            'description'=>'Find stories in history that look like a duplicate of a title. create-draft blocks similar stories.',
            'ability'=>'stories:read',
            'inputSchema'=>['type'=>'object','required'=>['title'],'properties'=>[
                'title'=>['type'=>'string','description'=>'Title to check.'],
                'exclude_id'=>['type'=>'integer','description'=>'Story id to leave out.'],
                'language'=>['type'=>'string','description'=>'Language of the new title. Same-group translations are not reported.'],
                'story_group'=>['type'=>'string','description'=>'Story group of the new title.'],
            ]],
        ],
        'list-flags'=>[
            'description'=>'Read the feature flags of the suite (referral, first-click-free, engagement, coupons and any other flag).',
            'ability'=>'site:read',
            'inputSchema'=>$empty,
        ],
        'list-crowdfund'=>[
            'description'=>'List QuillDesk crowdfunding campaigns.',
            'ability'=>'stories:read',
            'inputSchema'=>$empty,
        ],
        'seo-status'=>[
            'description'=>'Read LumenDesk search status: full-text search, sitemap URLs and published story count.',
            'ability'=>'site:read',
            'inputSchema'=>$empty,
        ],
        'readers-summary'=>[
            'description'=>'Read HarborDesk reader status: newsletter totals, Stripe mode and health, support and donation totals, coupons, micropay and paywall settings. No reader addresses or keys.',
            'ability'=>'readers:read',
            'inputSchema'=>$empty,
        ],
        'list-social-jobs'=>[
            'description'=>'List RelayDesk social post jobs by status, newest first. No job payloads, targets or message data.',
            'ability'=>'distribution:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'status'=>['type'=>'string','description'=>'pending_approval (default), queued, done, failed or all.'],
                'limit'=>$limit,
            ]],
        ],
        'media-status'=>[
            'description'=>'Read EchoDesk media status: podcast shows, recent episodes, YouTube configuration and the upload queue.',
            'ability'=>'media:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'show'=>['type'=>'string','description'=>'Podcast show slug. Empty means every show.'],
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>50,'description'=>'Episodes to return. Default 20.'],
            ]],
        ],
        'security-status'=>[
            'description'=>'Read AegisDesk security status: configuration checks, MFA provider, Core Web Vitals, security headers, cron, audit errors and service scopes.',
            'ability'=>'site:read',
            'inputSchema'=>$empty,
        ],
        'list-compat-runs'=>[
            'description'=>'Read BridgeDesk migration runs and the legacy compatibility map.',
            'ability'=>'compat:read',
            'inputSchema'=>$empty,
        ],
        'activity-tail'=>[
            'description'=>'Read the newest activity rows and the per-event totals for a day window.',
            'ability'=>'activity:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'limit'=>$limit,
                'days'=>['type'=>'integer','minimum'=>1,'maximum'=>365,'description'=>'Totals window in days. Default 7.'],
            ]],
        ],
        'login-log'=>[
            'description'=>'Read the newest login and auth rows with counts per result. No plain login names or passwords.',
            'ability'=>'users:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'limit'=>$limit,
                'days'=>['type'=>'integer','minimum'=>1,'maximum'=>365,'description'=>'Counts window in days. Default 7.'],
            ]],
        ],
        'mail-status'=>[
            'description'=>'Read MailDesk delivery status: counts per stream, recent rows with masked addresses, and safe settings (no password).',
            'ability'=>'mail:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'stream'=>['type'=>'string','description'=>'transactional (default) or newsletter.'],
                'limit'=>$limit,
            ]],
        ],
        'consent-status'=>[
            'description'=>'Read ConsentDesk settings, the data level, statistics consent and recent consent rows.',
            'ability'=>'consent:read',
            'inputSchema'=>['type'=>'object','properties'=>['limit'=>$limit]],
        ],
        'get-presentations'=>[
            'description'=>'Read PageDesk front-page presentation settings for one desk and language.',
            'ability'=>'presentations:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'edition'=>['type'=>'string','description'=>'Desk code. Default global.'],
                'language'=>['type'=>'string','description'=>'Language code. Empty means the desk default.'],
            ]],
        ],
        'newsdesk-status'=>[
            'description'=>'Read Newsdesk status: job counts, drafts, reviews, locks, breaking banner and pinned story for one desk and day.',
            'ability'=>'newsdesk:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'desk'=>['type'=>'string','description'=>'Desk code. Empty means every desk.'],
                'day'=>['type'=>'string','description'=>'Day YYYY-MM-DD. Empty means every day.'],
            ]],
        ],
        'market-status'=>[
            'description'=>'Read Market settings (API key redacted), the parts and the designs.',
            'ability'=>'market:read',
            'inputSchema'=>$empty,
        ],
        'wire-status'=>[
            'description'=>'Read Wire editions and the local strip parts (date, name day, issue). No remote weather or rate call.',
            'ability'=>'wire:read',
            'inputSchema'=>$empty,
        ],
        'list-series'=>[
            'description'=>'List Series terms with part counts and the box settings.',
            'ability'=>'series:read',
            'inputSchema'=>$empty,
        ],
        'blocks-status'=>[
            'description'=>'Read Blocks status: block names, look, tape places, disabled blocks and the recent command log.',
            'ability'=>'blocks:read',
            'inputSchema'=>$empty,
        ],
        'migration-status'=>[
            'description'=>'Read the schema version and the pending migration steps.',
            'ability'=>'site:read',
            'inputSchema'=>$empty,
        ],
        'list-redirects'=>[
            'description'=>'List stored redirects (old path to canonical path).',
            'ability'=>'site:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>500,'description'=>'Redirects to return. Default 100.'],
            ]],
        ],
        'list-memberships'=>[
            'description'=>'List newsroom desk memberships: user, desk, role, languages and sections. Filter by desk, role or user. No e-mail addresses.',
            'ability'=>'desks:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'edition'=>['type'=>'string','description'=>'Desk code. Empty means every desk.'],
                'role'=>['type'=>'string','description'=>'Role, for example writer, section_editor, chief_editor or network_admin.'],
                'user_id'=>['type'=>'integer','description'=>'Only memberships for this user id.'],
                'limit'=>$limit,
            ]],
        ],
        'headline-ab'=>[
            'description'=>'Read QuillDesk headline A/B tests: variants, clicks and winner for one story, or recent stories with variants.',
            'ability'=>'stories:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'id'=>['type'=>'integer','description'=>'Story id. Empty lists recent stories with A/B variants.'],
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>50,'description'=>'Stories to return. Default 20.'],
            ]],
        ],
        'comment-queue'=>[
            'description'=>'Read the QuillDesk comment moderation queue: author name, text, status and counts. No e-mail addresses or IP addresses.',
            'ability'=>'stories:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'status'=>['type'=>'string','description'=>'hold (default), approve, spam or all.'],
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>50,'description'=>'Comments to return. Default 20.'],
            ]],
        ],
        'front-page-placements'=>[
            'description'=>'List QuillDesk front-page placement slots: desk, language, slot, story IDs, layout and schedule. Filter by desk or language.',
            'ability'=>'front:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'edition'=>['type'=>'string','description'=>'Desk code. Empty means every desk.'],
                'language'=>['type'=>'string','description'=>'Language code. Empty means every language.'],
                'limit'=>['type'=>'integer','minimum'=>1,'maximum'=>500,'description'=>'Placements to return. Default 100.'],
            ]],
        ],
        'list-referrals'=>[
            'description'=>'Read reader referral totals and top referrers: user ids, referral counts, credit days and access dates. No e-mail addresses, codes or links.',
            'ability'=>'readers:read',
            'inputSchema'=>['type'=>'object','properties'=>['limit'=>$limit]],
        ],
        'dunning-status'=>[
            'description'=>'Read failed-renewal dunning states: schedule, counts, due retries and recent rows. No e-mail addresses.',
            'ability'=>'readers:read',
            'inputSchema'=>['type'=>'object','properties'=>[
                'status'=>['type'=>'string','description'=>'retrying, cancelled or all (default).'],
                'limit'=>$limit,
            ]],
        ],
        'list-privacy-requests'=>[
            'description'=>'Read reader privacy request records: masked e-mail, purpose, verified state and expiry. No tokens or token hashes.',
            'ability'=>'readers:read',
            'inputSchema'=>['type'=>'object','properties'=>['limit'=>$limit]],
        ],
    ];
    foreach($defs as $name=>$def) $defs[$name]=$def+['kind'=>'read','required_scope'=>'read'];
    return $cache=$defs;
}

function bd_mcp_ext_limit(array $args,int $default=20,int $max=200): int {
    return max(1,min($max,(int)($args['limit']??$default)));
}

function bd_mcp_ext_day(string $day): bool {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/',$day)===1&&strtotime($day.' 00:00:00 UTC')!==false;
}

/** Does this table exist? Escapes the LIKE wildcard in the table name. */
function bd_mcp_ext_table_exists(string $table): bool {
    global $wpdb;
    return (string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table;
}

/** Mask one e-mail address: first letter, then the domain. */
function bd_mcp_ext_mask_email(string $email): string {
    $email=trim($email);
    if($email===''||!str_contains($email,'@')) return '';
    [$local,$domain]=explode('@',$email,2);
    return ($local!==''?substr($local,0,1):'').'***@'.$domain;
}

/** Mask one IP address: keep the network part only. */
function bd_mcp_ext_mask_ip(string $ip): string {
    $ip=trim($ip);
    if($ip==='') return '';
    if(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)!==false){
        $p=explode('.',$ip);
        return ($p[0]??'').'.'.($p[1]??'').'.*.*';
    }
    if(str_contains($ip,':')){
        $p=explode(':',$ip);
        return implode(':',array_slice($p,0,4)).':*';
    }
    return '';
}

/** Safe job row: metadata, status and error only. Never payload, target or external id. */
function bd_mcp_ext_job_row(array $row): array {
    return [
        'id'=>(int)($row['id']??0),'kind'=>(string)($row['kind']??''),'status'=>(string)($row['status']??''),
        'attempts'=>(int)($row['attempts']??0),'created_at'=>(string)($row['created_at']??''),
        'started_at'=>(string)($row['started_at']??''),'finished_at'=>(string)($row['finished_at']??''),
        'last_error'=>(string)($row['last_error']??''),
    ];
}

/** Decode one JSON list or object column. */
function bd_mcp_ext_json_list($raw): array {
    if(is_array($raw)) return $raw;
    $out=is_string($raw)?json_decode($raw,true):null;
    return is_array($out)?$out:[];
}

/** Run one extended tool. Handler names follow the tool name: bd_mcp_ext_<name>. */
function bd_mcp_run_extended_tool(string $name,array $args,int $uid): array|WP_Error {
    $defs=bd_mcp_ext_defs();
    if(!isset($defs[$name])) return new WP_Error('bd_mcp_unknown_tool','Unknown tool: '.$name,['status'=>404]);
    $ability=(string)($defs[$name]['ability']??'');
    if($ability!==''&&!bd_mcp_admin_or_service($uid,$ability)) return new WP_Error('bd_mcp_denied','Denied',['status'=>403]);
    $handler='bd_mcp_ext_'.str_replace('-','_',$name);
    if(!is_callable($handler)) return new WP_Error('bd_mcp_unknown_tool','Unknown tool: '.$name,['status'=>404]);
    return $handler($args,$uid);
}

function bd_mcp_ext_site_stats(array $args): array|WP_Error {
    $to=trim((string)($args['to']??'')); $to=$to!==''?$to:current_time('Y-m-d');
    $from=trim((string)($args['from']??'')); $from=$from!==''?$from:gmdate('Y-m-d',strtotime($to.' 00:00:00 UTC')-6*86400);
    if(!bd_mcp_ext_day($from)||!bd_mcp_ext_day($to)) return new WP_Error('bd_mcp_bad_request','Use YYYY-MM-DD for from and to',['status'=>400]);
    $desk=sanitize_key((string)($args['desk']??''));
    $lang=sanitize_key((string)($args['language']??''));
    $limit=bd_mcp_ext_limit($args,10,50);
    $out=['from'=>$from,'to'=>$to,'desk'=>$desk,'language'=>$lang,'core'=>null,'statdesk'=>null,'top_stories'=>[],'conversions'=>null];
    if(function_exists('bd_stats_totals')){
        $core=bd_stats_totals($from,$to);
        if($desk!==''||$lang!==''){
            $stories=array_values(array_filter((array)($core['stories']??[]),function($s) use ($desk,$lang){
                if($desk!==''&&(string)($s['desk']??'')!==$desk) return false;
                if($lang!==''&&(string)($s['language']??'')!==$lang) return false;
                return true;
            }));
            $total=0; $desks=[]; $langs=[];
            foreach($stories as $s){
                $v=(int)($s['views']??0); $total+=$v;
                $desks[(string)($s['desk']??'')]=($desks[(string)($s['desk']??'')]??0)+$v;
                $langs[(string)($s['language']??'')]=($langs[(string)($s['language']??'')]??0)+$v;
            }
            arsort($desks); arsort($langs);
            $core=['from'=>$from,'to'=>$to,'total'=>$total,'stories'=>$stories,'desks'=>$desks,'languages'=>$langs];
        }
        $out['core']=$core;
    }
    if(function_exists('bd_statdesk_totals')) $out['statdesk']=bd_statdesk_totals($from,$to,$desk);
    if(function_exists('bd_statdesk_top_stories')) $out['top_stories']=bd_statdesk_top_stories($from,$to,$limit);
    if(function_exists('bd_conversion_report')) $out['conversions']=bd_conversion_report(30);
    if($out['core']===null&&$out['statdesk']===null&&$out['top_stories']===[]&&$out['conversions']===null) return new WP_Error('bd_mcp_unavailable','Statistics plugins are not active',['status'=>501]);
    return $out;
}

function bd_mcp_ext_list_jobs(array $args): array|WP_Error {
    global $wpdb;
    $table=$wpdb->prefix.'bd_jobs';
    if(!bd_mcp_ext_table_exists($table)) return new WP_Error('bd_mcp_unavailable','Job table is not present',['status'=>501]);
    $kind=sanitize_key((string)($args['kind']??''));
    $status=sanitize_key((string)($args['status']??''));
    $limit=bd_mcp_ext_limit($args,20,100);
    $where='1=1'; $params=[];
    if($kind!==''){ $where.=' AND kind=%s'; $params[]=$kind; }
    if($status!==''){ $where.=' AND status=%s'; $params[]=$status; }
    $sql="SELECT id,kind,status,attempts,created_at,started_at,finished_at,last_error FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d";
    $params[]=$limit;
    $rows=$wpdb->get_results($wpdb->prepare($sql,...$params),ARRAY_A)?:[];
    $jobs=[];
    foreach($rows as $row) $jobs[]=bd_mcp_ext_job_row($row);
    $out=['kind'=>$kind,'status'=>$status,'count'=>count($jobs),'jobs'=>$jobs,'by_kind'=>[]];
    if(function_exists('bd_job_health')) $out['by_kind']=bd_job_health();
    if(function_exists('bd_cron_mode')) $out['cron']=bd_cron_mode();
    $out['last_cron_run']=get_option('bd_cron_last_run',null);
    return $out;
}

function bd_mcp_ext_list_job_queue(array $args): array|WP_Error {
    if(!function_exists('bd_sched_items')||!function_exists('bd_sched_health')) return new WP_Error('bd_mcp_unavailable','JobDesk is not active',['status'=>501]);
    $status=sanitize_key((string)($args['status']??''));
    $limit=bd_mcp_ext_limit($args,20,100);
    $raw=bd_sched_items($limit,$status);
    $items=[];
    foreach($raw as $row){
        $items[]=[
            'id'=>(int)($row['id']??0),'kind'=>(string)($row['kind']??''),'status'=>(string)($row['status']??''),
            'attempts'=>(int)($row['attempts']??0),'max_attempts'=>(int)($row['max_attempts']??0),
            'last_error'=>(string)($row['last_error']??''),'next_run_at'=>(string)($row['next_run_at']??''),
            'created_at'=>(string)($row['created_at']??''),'updated_at'=>(string)($row['updated_at']??''),
        ];
    }
    return ['status'=>$status,'count'=>count($items),'health'=>bd_sched_health(),'items'=>$items];
}

function bd_mcp_ext_list_backups(array $args): array|WP_Error {
    if(!function_exists('bd_backup_list')) return new WP_Error('bd_mcp_unavailable','SafeDesk is not active',['status'=>501]);
    $limit=bd_mcp_ext_limit($args,20,100);
    $rows=bd_backup_list($limit);
    $out=[];
    foreach($rows as $row){
        $out[]=[
            'id'=>(int)($row['id']??0),'name'=>(string)($row['name']??''),'kind'=>(string)($row['kind']??''),
            'status'=>(string)($row['status']??''),'size'=>(int)($row['size']??0),'sha256'=>(string)($row['sha256']??''),
            'error'=>(string)($row['error']??''),'created_at'=>(string)($row['created_at']??''),
            'has_manifest'=>(string)($row['manifest']??'')!=='',
        ];
    }
    return ['count'=>count($out),'backups'=>$out,'settings'=>function_exists('bd_backup_settings')?bd_backup_settings():null];
}

function bd_mcp_ext_list_ad_placements(array $args): array|WP_Error {
    if(!function_exists('bd_ad_placements_all')) return new WP_Error('bd_mcp_unavailable','EmberDesk is not active',['status'=>501]);
    $limit=bd_mcp_ext_limit($args,100,500);
    $placements=bd_ad_placements_all($limit);
    return [
        'count'=>count($placements),'placements'=>$placements,
        'slots'=>function_exists('bd_ad_slots')?bd_ad_slots():[],
        'slot_registry'=>function_exists('bd_ad_slot_registry')?bd_ad_slot_registry():[],
        'ads_txt'=>function_exists('bd_ads_txt_body')?bd_ads_txt_body():null,
    ];
}

function bd_mcp_ext_newsletter_status(array $args): array|WP_Error {
    $limit=bd_mcp_ext_limit($args,20,100);
    $id=(int)($args['id']??0);
    $listKey=sanitize_key((string)($args['list_key']??''));
    $out=['plugin'=>'blank-desk-newsletter','active'=>function_exists('bd_nl_counts')];
    if(function_exists('bd_nl_list_defs')) $out['lists']=bd_nl_list_defs();
    if(function_exists('bd_nl_counts')) $out['counts']=bd_nl_counts();
    if(function_exists('bd_nl_campaigns')) $out['campaigns']=bd_nl_campaigns($limit);
    if(function_exists('bd_nl_morning_lists')) $out['morning_lists']=bd_nl_morning_lists();
    if(function_exists('bd_nl_auto_post_enabled')) $out['auto_post_to_email']=bd_nl_auto_post_enabled();
    if($id>0){
        if(!function_exists('bd_nl_campaign')) return new WP_Error('bd_mcp_unavailable','Newsletter plugin is not active',['status'=>501]);
        $row=bd_nl_campaign($id);
        if($row===null) return new WP_Error('bd_mcp_not_found','Campaign not found: '.$id,['status'=>404]);
        $out['campaign']=$row;
    }
    if($listKey!==''&&function_exists('bd_nl_morning_plan')) $out['morning_plan']=bd_nl_morning_plan($listKey,5);
    if(function_exists('bd_newsletter_totals')) $out['subscribers']=bd_newsletter_totals();
    if(function_exists('bd_campaign_failures')){
        $f=bd_campaign_failures($limit);
        $out['campaign_failures_count']=count($f);
        $out['campaign_failures']=array_map(fn($r)=>[
            'reason'=>(string)($r['reason']??''),'campaign'=>(string)($r['campaign']??''),'at'=>(int)($r['at']??0),
        ],$f);
    }
    if(!$out['active']&&!function_exists('bd_newsletter_totals')) return new WP_Error('bd_mcp_unavailable','Newsletter plugins are not active',['status'=>501]);
    return $out;
}

function bd_mcp_ext_audit_tail(array $args): array|WP_Error {
    global $wpdb;
    $table=$wpdb->prefix.'bd_audit';
    if(!bd_mcp_ext_table_exists($table)) return new WP_Error('bd_mcp_unavailable','Audit table is not present',['status'=>501]);
    $limit=bd_mcp_ext_limit($args,20,100);
    $where='1=1'; $params=[];
    $target=trim((string)($args['target']??''));
    $action=trim((string)($args['action']??''));
    $outcome=trim((string)($args['outcome']??''));
    if($target!==''){ $where.=' AND target=%s'; $params[]=$target; }
    if($action!==''){ $where.=' AND action=%s'; $params[]=$action; }
    if($outcome!==''){ $where.=' AND outcome=%s'; $params[]=$outcome; }
    $params[]=$limit;
    $rows=$wpdb->get_results($wpdb->prepare("SELECT id,actor,target,action,outcome,request_id,created_at FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d",...$params),ARRAY_A)?:[];
    foreach($rows as $i=>$row){
        $rows[$i]['id']=(int)($row['id']??0);
        $rows[$i]['actor']=(int)($row['actor']??0);
    }
    return ['count'=>count($rows),'filters'=>['target'=>$target,'action'=>$action,'outcome'=>$outcome],'rows'=>$rows];
}

function bd_mcp_ext_list_webhooks(): array|WP_Error {
    if(!function_exists('bd_events_endpoint_list')) return new WP_Error('bd_mcp_unavailable','Automation webhooks are not active',['status'=>501]);
    $rows=bd_events_endpoint_list();
    $out=[];
    foreach($rows as $row){
        $out[]=[
            'id'=>(int)($row['id']??0),'name'=>(string)($row['name']??''),'url'=>(string)($row['url']??''),
            'events'=>bd_mcp_ext_json_list($row['events']??''),'active'=>(int)($row['active']??0)===1,
            'last_delivery_at'=>(string)($row['last_delivery_at']??''),'last_status'=>(string)($row['last_status']??''),
            'created_at'=>(string)($row['created_at']??''),'updated_at'=>(string)($row['updated_at']??''),
        ];
    }
    return ['count'=>count($out),'endpoints'=>$out,'events'=>function_exists('bd_events_catalog')?bd_events_catalog():[]];
}

function bd_mcp_ext_list_failed_deliveries(array $args): array|WP_Error {
    if(!function_exists('bd_events_ensure_tables')) return new WP_Error('bd_mcp_unavailable','Automation webhooks are not active',['status'=>501]);
    $status=array_key_exists('status',$args)?sanitize_key((string)$args['status']):'failed';
    if($status==='') $status='failed';
    if(!in_array($status,['failed','queued','delivered','all'],true)) return new WP_Error('bd_mcp_bad_request','status must be failed, queued, delivered or all',['status'=>400]);
    $limit=bd_mcp_ext_limit($args,20,100);
    $endpointId=(int)($args['endpoint_id']??0);
    global $wpdb;
    $o=$wpdb->prefix.'bd_webhook_outbox'; $e=$wpdb->prefix.'bd_webhook_endpoints';
    $where='1=1'; $params=[];
    if($status!=='all'){ $where.=' AND o.status=%s'; $params[]=$status; }
    if($endpointId>0){ $where.=' AND o.endpoint_id=%d'; $params[]=$endpointId; }
    $params[]=$limit;
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT o.id,o.endpoint_id,o.event,o.status,o.attempts,o.max_attempts,o.next_attempt_at,o.last_error,o.delivered_at,o.created_at,o.updated_at,e.name AS endpoint_name,e.url AS endpoint_url
         FROM {$o} o LEFT JOIN {$e} e ON e.id=o.endpoint_id WHERE {$where} ORDER BY o.id DESC LIMIT %d",
        ...$params
    ),ARRAY_A)?:[];
    foreach($rows as $i=>$row){
        $rows[$i]['id']=(int)($row['id']??0);
        $rows[$i]['endpoint_id']=(int)($row['endpoint_id']??0);
        $rows[$i]['attempts']=(int)($row['attempts']??0);
        $rows[$i]['max_attempts']=(int)($row['max_attempts']??0);
    }
    return ['status'=>$status,'count'=>count($rows),'deliveries'=>$rows];
}

function bd_mcp_ext_replay_delivery(array $args,int $uid): array|WP_Error {
    if(!function_exists('bd_events_replay')) return new WP_Error('bd_mcp_unavailable','Automation webhooks are not active',['status'=>501]);
    $id=(int)($args['id']??0);
    if($id<1) return new WP_Error('bd_mcp_bad_request','id is required',['status'=>400]);
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare("SELECT id,status FROM {$wpdb->prefix}bd_webhook_outbox WHERE id=%d",$id),ARRAY_A);
    if(!is_array($row)) return new WP_Error('bd_mcp_not_found','Delivery not found: '.$id,['status'=>404]);
    if((string)($row['status']??'')!=='failed') return new WP_Error('bd_mcp_bad_request','Only failed deliveries can be replayed',['status'=>400]);
    $out=bd_events_replay($id,$uid);
    if(is_wp_error($out)) return $out;
    return is_array($out)?$out:['ok'=>true,'id'=>$id,'status'=>'queued'];
}

function bd_mcp_ext_editorial_queue(array $args,int $uid): array|WP_Error {
    if(!function_exists('bd_queue_rows')||!function_exists('bd_queue_count')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
    $status=sanitize_key((string)($args['status']??'pending_review'));
    if($status==='') $status='pending_review';
    $limit=bd_mcp_ext_limit($args,50,100);
    $rows=bd_queue_rows($uid,$status,$limit);
    return ['status'=>$status,'count'=>bd_queue_count($uid,$status,200),'returned'=>count($rows),'items'=>$rows];
}

function bd_mcp_ext_list_issues(array $args): array|WP_Error {
    if(!function_exists('bd_issue_rows')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
    $edition=sanitize_key((string)($args['edition']??''));
    $archive=!empty($args['archive']);
    $rows=($archive&&function_exists('bd_issue_archive_rows'))?bd_issue_archive_rows($edition):bd_issue_rows($edition);
    return ['edition'=>$edition,'archive'=>$archive,'count'=>count($rows),'issues'=>$rows];
}

function bd_mcp_ext_list_corrections(array $args): array|WP_Error {
    if(!function_exists('bd_corrections_log')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
    $limit=bd_mcp_ext_limit($args,50,200);
    $rows=bd_corrections_log($limit);
    return ['count'=>count($rows),'corrections'=>$rows];
}

function bd_mcp_ext_list_editorial_templates(array $args): array|WP_Error {
    if(!function_exists('bd_templates_list')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
    $name=trim((string)($args['name']??''));
    if($name!==''){
        if(!function_exists('bd_template_get')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
        $blocks=bd_template_get($name);
        if($blocks===[]) return new WP_Error('bd_mcp_not_found','Template not found: '.$name,['status'=>404]);
        return ['name'=>$name,'blocks'=>$blocks];
    }
    $list=bd_templates_list();
    $out=[];
    foreach($list as $key=>$blocks) $out[]=['name'=>(string)$key,'blocks'=>is_array($blocks)?count($blocks):0];
    return ['count'=>count($out),'templates'=>$out];
}

function bd_mcp_ext_editorial_calendar(array $args): array|WP_Error {
    if(!function_exists('bd_editorial_calendar')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
    $from=trim((string)($args['from']??''));
    $to=trim((string)($args['to']??''));
    if($from!==''&&!bd_mcp_ext_day($from)) return new WP_Error('bd_mcp_bad_request','from must be YYYY-MM-DD',['status'=>400]);
    if($to!==''&&!bd_mcp_ext_day($to)) return new WP_Error('bd_mcp_bad_request','to must be YYYY-MM-DD',['status'=>400]);
    $rows=bd_editorial_calendar($from,$to);
    return ['from'=>$from,'to'=>$to,'count'=>count($rows),'deadlines'=>$rows];
}

function bd_mcp_ext_list_revisions(array $args): array|WP_Error {
    $id=(int)($args['id']??0);
    if($id<1) return new WP_Error('bd_mcp_bad_request','id is required',['status'=>400]);
    if(get_post_type($id)!=='bd_story') return new WP_Error('bd_mcp_not_found','Story not found: '.$id,['status'=>404]);
    if(!function_exists('bd_story_revisions')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
    $rows=bd_story_revisions($id);
    return ['story_id'=>$id,'count'=>count($rows),'revisions'=>$rows];
}

function bd_mcp_ext_find_duplicate_stories(array $args): array|WP_Error {
    if(!function_exists('bd_duplicate_candidates')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
    $title=trim((string)($args['title']??''));
    if($title==='') return new WP_Error('bd_mcp_bad_request','title is required',['status'=>400]);
    $exclude=(int)($args['exclude_id']??0);
    $language=trim((string)($args['language']??''));
    $storyGroup=trim((string)($args['story_group']??''));
    $rows=bd_duplicate_candidates($title,$exclude,$language,$storyGroup);
    return ['title'=>$title,'count'=>count($rows),'candidates'=>$rows];
}

function bd_mcp_ext_list_flags(): array|WP_Error {
    if(!function_exists('bd_flags')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
    return ['flags'=>bd_flags()];
}

function bd_mcp_ext_list_crowdfund(): array|WP_Error {
    if(!function_exists('bd_crowdfund_campaigns')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
    $rows=bd_crowdfund_campaigns();
    return ['count'=>count($rows),'campaigns'=>$rows];
}

function bd_mcp_ext_seo_status(): array|WP_Error {
    if(!function_exists('bd_search_fulltext_enabled')&&!function_exists('bd_public_search')) return new WP_Error('bd_mcp_unavailable','LumenDesk is not active',['status'=>501]);
    $out=['fulltext_search'=>function_exists('bd_search_fulltext_enabled')?bd_search_fulltext_enabled():null,'news_sitemap'=>home_url('/bd-news-sitemap.xml')];
    if(function_exists('get_sitemap_url')) $out['sitemap']=get_sitemap_url('index');
    if(function_exists('wp_sitemaps_enabled')) $out['sitemaps_enabled']=wp_sitemaps_enabled();
    $counts=wp_count_posts('bd_story');
    $out['published_stories']=is_object($counts)?(int)($counts->publish??0):0;
    return $out;
}

function bd_mcp_ext_readers_summary(): array|WP_Error {
    if(!function_exists('bd_newsletter_totals')&&!function_exists('bd_stripe_config')) return new WP_Error('bd_mcp_unavailable','HarborDesk is not active',['status'=>501]);
    $out=[];
    if(function_exists('bd_newsletter_totals')) $out['newsletter_subscribers']=bd_newsletter_totals();
    if(function_exists('bd_stripe_config')){
        $c=bd_stripe_config();
        $out['stripe']=[
            'configured'=>function_exists('bd_stripe_configured')?bd_stripe_configured():false,
            'mode'=>(string)($c['mode']??'test'),
            'misconfigured'=>function_exists('bd_stripe_misconfigured')?bd_stripe_misconfigured():'',
            'currency'=>(string)($c['currency']??''),
            'prices'=>(array)($c['prices']??[]),
            'periods'=>(array)($c['periods']??[]),
            'has_secret_key'=>(string)($c['secret_key']??'')!=='',
            'reconcile_last'=>function_exists('bd_stripe_reconcile_last')?bd_stripe_reconcile_last():[],
        ];
        if(function_exists('bd_stripe_outcomes')){
            $out['stripe']['outcomes']=array_map(fn($r)=>[
                'outcome'=>(string)($r['outcome']??''),'type'=>(string)($r['type']??''),'at'=>(int)($r['at']??0),
            ],bd_stripe_outcomes(10));
        }
    }
    $payments=function_exists('bd_support_payments')?bd_support_payments():[];
    $paid=array_values(array_filter($payments,fn($p)=>strtolower((string)($p['status']??''))==='paid'));
    $out['support']=[
        'count'=>count($payments),'paid'=>count($paid),
        'paid_total_cents'=>array_sum(array_map(fn($p)=>(int)($p['amount_cents']??0),$paid)),
        'pending'=>count($payments)-count($paid),
    ];
    $donations=get_option('bd_donations',[]);
    $out['donations']=['count'=>is_array($donations)?count($donations):0,'total_cents'=>function_exists('bd_donations_total')?bd_donations_total():0];
    $coupons=get_option('bd_coupons',[]);
    $couponRows=[];
    if(is_array($coupons)){
        foreach($coupons as $code=>$c){
            if(!is_array($c)) continue;
            $couponRows[]=[
                'code'=>(string)$code,'percent'=>(float)($c['percent']??0),'amount'=>(float)($c['amount']??0),
                'uses'=>(int)($c['uses']??0),'max_uses'=>(int)($c['max_uses']??0),'expires'=>(int)($c['expires']??0),
                'active'=>function_exists('bd_coupon_valid')?bd_coupon_valid((string)$code):null,
            ];
        }
    }
    $out['coupons']=$couponRows;
    $out['micropay']=[
        'links'=>function_exists('bd_micropay_links')?count(bd_micropay_links()):0,
        'price_cents'=>(int)get_option('bd_micropay_price_cents',0),
    ];
    $out['paywall']=[
        'metered_allowance'=>(int)get_option('bd_metered_allowance',8),
        'first_click_free'=>['enabled'=>(bool)get_option('bd_fcf_enabled',1),'count'=>(int)get_option('bd_fcf_count',0)],
        'wall_copy'=>(string)get_option('bd_wall_copy',''),
        'ab_variants'=>function_exists('bd_paywall_ab_variants')?bd_paywall_ab_variants():[],
    ];
    if(function_exists('bd_campaign_failures')) $out['newsletter_campaign_failures_count']=count(bd_campaign_failures(50));
    $out['note']='No secrets or reader addresses are returned.';
    return $out;
}

function bd_mcp_ext_list_social_jobs(array $args): array|WP_Error {
    if(!function_exists('bd_social_jobs')) return new WP_Error('bd_mcp_unavailable','RelayDesk is not active',['status'=>501]);
    $status=sanitize_key((string)($args['status']??'pending_approval'));
    if($status==='') $status='pending_approval';
    $limit=bd_mcp_ext_limit($args,20,100);
    global $wpdb;
    $cols='id,kind,status,attempts,created_at,started_at,finished_at,last_error';
    if($status==='all'){
        $rows=$wpdb->get_results($wpdb->prepare("SELECT {$cols} FROM {$wpdb->prefix}bd_jobs WHERE kind='social_post' ORDER BY id DESC LIMIT %d",$limit),ARRAY_A)?:[];
    } else {
        if(!in_array($status,['pending_approval','queued','done','failed','refused','planned'],true)) return new WP_Error('bd_mcp_bad_request','Unknown social job status',['status'=>400]);
        $rows=$wpdb->get_results($wpdb->prepare("SELECT {$cols} FROM {$wpdb->prefix}bd_jobs WHERE kind='social_post' AND status=%s ORDER BY id DESC LIMIT %d",$status,$limit),ARRAY_A)?:[];
    }
    $jobs=[];
    foreach($rows as $row) $jobs[]=bd_mcp_ext_job_row($row);
    return ['status'=>$status,'count'=>count($jobs),'jobs'=>$jobs];
}

function bd_mcp_ext_media_status(array $args): array|WP_Error {
    if(!function_exists('bd_podcast_shows')&&!function_exists('bd_episodes')) return new WP_Error('bd_mcp_unavailable','EchoDesk is not active',['status'=>501]);
    $show=sanitize_key((string)($args['show']??''));
    $limit=bd_mcp_ext_limit($args,20,50);
    $shows=function_exists('bd_podcast_shows')?bd_podcast_shows():[];
    $all=function_exists('bd_episodes')?bd_episodes():[];
    if($show!=='') $all=array_values(array_filter($all,fn($e)=>(string)($e['show']??'main')===$show));
    $episodes=[];
    foreach(array_slice(array_reverse($all),0,$limit) as $e){
        $episodes[]=[
            'show'=>(string)($e['show']??'main'),'title'=>(string)($e['title']??''),'guid'=>(string)($e['guid']??''),
            'audio_url'=>(string)($e['audio_url']??''),'duration'=>(int)($e['duration']??0),'bytes'=>(int)($e['bytes']??0),
            'mime'=>(string)($e['mime']??''),'published_at'=>(string)($e['published_at']??''),
        ];
    }
    $yt=['configured'=>function_exists('bd_youtube_configured')?bd_youtube_configured():null,'mock'=>function_exists('bd_youtube_mock')?bd_youtube_mock():null,'queue'=>[]];
    global $wpdb;
    $table=$wpdb->prefix.'bd_jobs';
    if(bd_mcp_ext_table_exists($table)){
        $rows=$wpdb->get_results("SELECT status,COUNT(*) AS n FROM {$table} WHERE kind='youtube_upload' GROUP BY status",ARRAY_A)?:[];
        foreach($rows as $r) $yt['queue'][(string)($r['status']??'')]=(int)($r['n']??0);
    }
    $out=['shows'=>$shows,'episode_count'=>count($all),'episodes'=>$episodes,'youtube'=>$yt];
    if($show!==''&&function_exists('bd_podcast_show_settings')) $out['show_settings']=bd_podcast_show_settings($show);
    return $out;
}

function bd_mcp_ext_security_status(): array|WP_Error {
    if(!function_exists('bd_guard_config_checks')&&!function_exists('bd_cwv_status')) return new WP_Error('bd_mcp_unavailable','AegisDesk is not active',['status'=>501]);
    $out=[];
    if(function_exists('bd_guard_config_checks')) $out['config']=bd_guard_config_checks();
    if(function_exists('bd_guard_mfa_provider')) $out['mfa']=bd_guard_mfa_provider();
    if(function_exists('bd_cwv_status')) $out['cwv']=bd_cwv_status();
    if(function_exists('bd_security_headers_list')) $out['headers']=bd_security_headers_list();
    if(function_exists('bd_health_totals')) $out['totals']=bd_health_totals();
    $out['cron']=function_exists('bd_cron_mode')?bd_cron_mode():null;
    $out['last_cron_run']=get_option('bd_cron_last_run',null);
    $out['schema_version']=get_option('bd_schema_version');
    $auditError=get_option('bd_audit_last_error',[]);
    $out['audit_last_error']=is_array($auditError)&&!empty($auditError)?$auditError:null;
    $services=[];
    global $wpdb;
    $ids=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key=%s AND meta_value=%s",'bd_service_account','1'))?:[];
    $mt=$wpdb->prefix.'bd_memberships';
    if(bd_mcp_ext_table_exists($mt)){
        foreach((array)$wpdb->get_col("SELECT DISTINCT user_id FROM {$mt} WHERE role IN ('hermes','cowboy')") as $id) $ids[]=(int)$id;
    }
    foreach(array_values(array_unique(array_map('intval',$ids))) as $id){
        if($id<1) continue;
        $u=get_userdata($id);
        $services[]=['user_id'=>$id,'login'=>$u?(string)$u->user_login:'','scopes'=>function_exists('bd_guard_service_scopes')?bd_guard_service_scopes($id):[]];
    }
    $out['services']=$services;
    return $out;
}

function bd_mcp_ext_list_compat_runs(): array|WP_Error {
    if(!function_exists('bd_compat_runs')) return new WP_Error('bd_mcp_unavailable','BridgeDesk is not active',['status'=>501]);
    return ['runs'=>bd_compat_runs(),'map'=>function_exists('bd_compat_map')?bd_compat_map():[]];
}

function bd_mcp_ext_activity_tail(array $args): array|WP_Error {
    if(!function_exists('bd_activity_recent')) return new WP_Error('bd_mcp_unavailable','Activity log is not active',['status'=>501]);
    $limit=bd_mcp_ext_limit($args,20,100);
    $days=max(1,min(365,(int)($args['days']??7)));
    $rows=bd_activity_recent($limit);
    foreach($rows as $i=>$row) $rows[$i]['ip']=bd_mcp_ext_mask_ip((string)($row['ip']??''));
    return ['days'=>$days,'totals'=>function_exists('bd_activity_totals')?bd_activity_totals($days):[],'count'=>count($rows),'rows'=>$rows];
}

function bd_mcp_ext_login_log(array $args): array|WP_Error {
    if(!function_exists('bd_users_recent')) return new WP_Error('bd_mcp_unavailable','User log is not active',['status'=>501]);
    $limit=bd_mcp_ext_limit($args,20,100);
    $days=max(1,min(365,(int)($args['days']??7)));
    $rows=bd_users_recent($limit);
    $out=[];
    foreach($rows as $row){
        $out[]=[
            'id'=>(int)($row['id']??0),'user_id'=>(int)($row['user_id']??0),'result'=>(string)($row['result']??''),
            'reason'=>(string)($row['reason']??''),'ip'=>bd_mcp_ext_mask_ip((string)($row['ip']??'')),'created_at'=>(string)($row['created_at']??''),
        ];
    }
    return ['days'=>$days,'counts'=>function_exists('bd_users_counts')?bd_users_counts($days):[],'count'=>count($out),'rows'=>$out];
}

function bd_mcp_ext_mail_status(array $args): array|WP_Error {
    if(!function_exists('bd_mail_log_recent')) return new WP_Error('bd_mcp_unavailable','MailDesk is not active',['status'=>501]);
    $stream=sanitize_key((string)($args['stream']??'transactional'));
    if($stream==='') $stream='transactional';
    if(function_exists('bd_mail_stream_valid')&&!bd_mail_stream_valid($stream)) return new WP_Error('bd_mcp_bad_request','Unknown mail stream',['status'=>400]);
    $limit=bd_mcp_ext_limit($args,20,100);
    $rows=bd_mail_log_recent($stream,$limit);
    $logs=[];
    foreach($rows as $row){
        $logs[]=[
            'id'=>(int)($row['id']??0),'stream'=>(string)($row['stream']??''),'kind'=>(string)($row['kind']??''),
            'to_masked'=>bd_mcp_ext_mask_email((string)($row['to_address']??'')),'subject'=>(string)($row['subject']??''),
            'status'=>(string)($row['status']??''),'error'=>(string)($row['error']??''),'created_at'=>(string)($row['created_at']??''),
        ];
    }
    $safe=null;
    if(function_exists('bd_mail_settings')){
        $s=bd_mail_settings();
        $safe=[
            'transport'=>(string)($s['transport']??''),'host'=>(string)($s['host']??''),'port'=>(int)($s['port']??0),
            'encryption'=>(string)($s['encryption']??''),'has_user'=>(string)($s['user']??'')!=='',
            'has_password'=>(string)($s['pass']??'')!=='',
            'from_transactional'=>(string)($s['from_transactional']??''),'from_name_transactional'=>(string)($s['from_name_transactional']??''),
            'from_newsletter'=>(string)($s['from_newsletter']??''),'from_name_newsletter'=>(string)($s['from_name_newsletter']??''),
            'fluent_active'=>function_exists('bd_mail_fluent_active')?bd_mail_fluent_active():null,
        ];
    }
    return ['stream'=>$stream,'counts'=>function_exists('bd_mail_log_counts')?bd_mail_log_counts():[],'count'=>count($logs),'logs'=>$logs,'settings'=>$safe];
}

function bd_mcp_ext_consent_status(array $args): array|WP_Error {
    if(!function_exists('bd_consent_settings')) return new WP_Error('bd_mcp_unavailable','ConsentDesk is not active',['status'=>501]);
    $limit=bd_mcp_ext_limit($args,20,100);
    $out=['settings'=>bd_consent_settings()];
    if(function_exists('bd_data_level')) $out['data_level']=bd_data_level();
    if(function_exists('bd_consent_statistics_on')) $out['statistics_on']=bd_consent_statistics_on();
    if(function_exists('bd_consent_log_recent')) $out['recent']=bd_consent_log_recent($limit);
    return $out;
}

function bd_mcp_ext_get_presentations(array $args): array|WP_Error {
    if(!function_exists('bd_pres_get_full')) return new WP_Error('bd_mcp_unavailable','PageDesk is not active',['status'=>501]);
    $edition=sanitize_key((string)($args['edition']??'global'));
    if($edition==='') $edition='global';
    $language=sanitize_key((string)($args['language']??''));
    if(function_exists('bd_pres_target_error')){
        $err=bd_pres_target_error($edition,$language);
        if($err!==null) return new WP_Error('bd_mcp_bad_request',(string)$err,['status'=>400]);
    }
    return bd_pres_get_full($edition,$language);
}

function bd_mcp_ext_newsdesk_status(array $args): array|WP_Error {
    if(!function_exists('bd_news_run_summary')) return new WP_Error('bd_mcp_unavailable','Newsdesk is not active',['status'=>501]);
    $desk=sanitize_key((string)($args['desk']??''));
    $day=trim((string)($args['day']??''));
    if($day!==''&&!bd_mcp_ext_day($day)) return new WP_Error('bd_mcp_bad_request','day must be YYYY-MM-DD',['status'=>400]);
    $out=['desk'=>$desk,'day'=>$day,'summary'=>bd_news_run_summary($desk,$day)];
    if(function_exists('bd_breaking_banner')) $out['breaking']=bd_breaking_banner();
    if(function_exists('bd_pinned_story')) $out['pinned_story']=bd_pinned_story();
    if(function_exists('bd_news_pending_count')) $out['pending']=bd_news_pending_count('any',$desk,$day);
    return $out;
}

function bd_mcp_ext_market_status(): array|WP_Error {
    if(!function_exists('ChangeMarket\\settings')) return new WP_Error('bd_mcp_unavailable','Market is not active',['status'=>501]);
    $settings=\ChangeMarket\settings();
    foreach($settings as $key=>$value){
        $lower=strtolower((string)$key);
        if(str_contains($lower,'key')||str_contains($lower,'secret')||str_contains($lower,'token')||str_contains($lower,'pass')){
            $settings[$key]=$value===''?'':'[redacted]';
        }
    }
    $out=['settings'=>$settings];
    if(function_exists('ChangeMarket\\parts')) $out['parts']=\ChangeMarket\parts();
    if(function_exists('ChangeMarket\\designs')) $out['designs']=\ChangeMarket\designs();
    return $out;
}

function bd_mcp_ext_wire_status(): array|WP_Error {
    if(!function_exists('ChangeWire\\edition_list')) return new WP_Error('bd_mcp_unavailable','Wire is not active',['status'=>501]);
    $editions=\ChangeWire\edition_list();
    $default=defined('ChangeWire\\EDITION_DEFAULT')?constant('ChangeWire\\EDITION_DEFAULT'):'';
    $strip=[];
    foreach(['date','name_day','issue'] as $part){
        if(!function_exists('ChangeWire\\part')) break;
        $strip[$part]=trim(wp_strip_all_tags((string)\ChangeWire\part($part)));
    }
    return ['editions'=>$editions,'default'=>$default,'strip'=>$strip,'note'=>'Weather and rates call remote services, so this read tool leaves them out.'];
}

function bd_mcp_ext_list_series(): array|WP_Error {
    if(!function_exists('ChangeSeries\\series_list')) return new WP_Error('bd_mcp_unavailable','Series is not active',['status'=>501]);
    $rows=\ChangeSeries\series_list(0,true);
    return ['count'=>count($rows),'series'=>$rows,'settings'=>function_exists('ChangeSeries\\settings')?\ChangeSeries\settings():null];
}

function bd_mcp_ext_blocks_status(): array|WP_Error {
    if(!function_exists('ChangeBlocks\\block_specs')) return new WP_Error('bd_mcp_unavailable','Blocks is not active',['status'=>501]);
    $out=['blocks'=>array_keys(\ChangeBlocks\block_specs())];
    if(function_exists('ChangeBlocks\\default_look')) $out['look']=\ChangeBlocks\default_look();
    if(function_exists('ChangeBlocks\\looks')) $out['looks']=\ChangeBlocks\looks();
    if(function_exists('ChangeBlocks\\place_state')) $out['places']=\ChangeBlocks\place_state();
    $out['off']=get_option('change_blocks_off',[]);
    if(function_exists('ChangeBlocks\\command_log')) $out['recent_commands']=array_slice(\ChangeBlocks\command_log(),0,10);
    return $out;
}

function bd_mcp_ext_migration_status(): array|WP_Error {
    if(!function_exists('bd_migrate_status')) return new WP_Error('bd_mcp_unavailable','Blank Desk Core is not active',['status'=>501]);
    return bd_migrate_status();
}

function bd_mcp_ext_list_redirects(array $args): array|WP_Error {
    if(!function_exists('bd_redirect_map')) return new WP_Error('bd_mcp_unavailable','Blank Desk Core is not active',['status'=>501]);
    $limit=bd_mcp_ext_limit($args,100,500);
    $map=bd_redirect_map();
    $rows=array_slice($map,0,$limit,true);
    return ['count'=>count($map),'returned'=>count($rows),'redirects'=>$rows];
}

function bd_mcp_ext_list_memberships(array $args): array|WP_Error {
    global $wpdb;
    $table=$wpdb->prefix.'bd_memberships';
    if(!bd_mcp_ext_table_exists($table)) return new WP_Error('bd_mcp_unavailable','Memberships table is not present',['status'=>501]);
    $edition=sanitize_key((string)($args['edition']??''));
    $role=sanitize_key((string)($args['role']??''));
    $uid=(int)($args['user_id']??0);
    $limit=bd_mcp_ext_limit($args,50,250);
    $where='1=1'; $params=[];
    if($edition!==''){ $where.=' AND edition=%s'; $params[]=$edition; }
    if($role!==''){ $where.=' AND role=%s'; $params[]=$role; }
    if($uid>0){ $where.=' AND user_id=%d'; $params[]=$uid; }
    $sql="SELECT id,user_id,edition,role,languages,sections FROM {$table} WHERE {$where} ORDER BY edition ASC,user_id ASC,id ASC LIMIT %d";
    $params[]=$limit;
    $raw=$wpdb->get_results($wpdb->prepare($sql,...$params),ARRAY_A)?:[];
    $rows=[];
    foreach($raw as $r){
        $u=get_userdata((int)($r['user_id']??0));
        $langs=bd_mcp_ext_json_list($r['languages']??'');
        $secs=bd_mcp_ext_json_list($r['sections']??'');
        $rows[]=[
            'id'=>(int)($r['id']??0),'user_id'=>(int)($r['user_id']??0),
            'login'=>$u?(string)$u->user_login:'',
            'edition'=>(string)($r['edition']??''),'role'=>(string)($r['role']??''),
            'languages'=>array_values(array_map('strval',$langs)),
            'sections'=>array_values(array_map('strval',$secs)),
        ];
    }
    return ['count'=>count($rows),'memberships'=>$rows,'filters'=>['edition'=>$edition,'role'=>$role,'user_id'=>$uid]];
}

function bd_mcp_ext_headline_ab(array $args): array|WP_Error {
    if(!function_exists('bd_headline_ab_variants')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
    $limit=bd_mcp_ext_limit($args,20,50);
    $id=(int)($args['id']??0);
    if($id>0){
        if(get_post_type($id)!=='bd_story') return new WP_Error('bd_mcp_not_found','Story not found: '.$id,['status'=>404]);
        $ids=[$id];
    } else {
        global $wpdb;
        $ids=$wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID=pm.post_id WHERE pm.meta_key='bd_headline_variants' AND pm.meta_value NOT IN ('','a:0:{}') AND p.post_type='bd_story' ORDER BY pm.post_id DESC LIMIT %d",
            $limit
        ))?:[];
    }
    $stories=[];
    foreach($ids as $sid){
        $sid=(int)$sid;
        $variants=array_values(array_map('strval',bd_headline_ab_variants($sid)));
        $clicks=get_option('bd_headline_clicks_'.$sid,[]);
        if(!is_array($clicks)) $clicks=[];
        $rows=[]; $total=0;
        foreach($variants as $i=>$text){
            $idx=$i+1;
            $n=(int)($clicks[(string)$idx]??($clicks[$idx]??0));
            $total+=$n;
            $rows[]=['index'=>$idx,'headline'=>$text,'clicks'=>$n];
        }
        $winner=(int)get_post_meta($sid,'bd_headline_winner',true);
        $stories[]=[
            'story_id'=>$sid,'title'=>get_the_title($sid),'status'=>(string)get_post_status($sid),
            'variants'=>$rows,'winner'=>$winner,
            'winner_headline'=>($winner>0&&isset($rows[$winner-1]))?$rows[$winner-1]['headline']:'',
            'clicks_total'=>$total,
        ];
    }
    return ['count'=>count($stories),'stories'=>$stories];
}

function bd_mcp_ext_comment_queue(array $args): array|WP_Error {
    if(!function_exists('bd_comment_queue')) return new WP_Error('bd_mcp_unavailable','QuillDesk is not active',['status'=>501]);
    $status=sanitize_key((string)($args['status']??'hold'));
    if($status==='') $status='hold';
    if(!in_array($status,['hold','approve','spam','all'],true)) return new WP_Error('bd_mcp_bad_request','Unknown comment status',['status'=>400]);
    $limit=bd_mcp_ext_limit($args,20,50);
    if($status==='all'){
        $raw=get_comments(['status'=>'all','number'=>$limit,'orderby'=>'comment_date_gmt','order'=>'DESC'])?:[];
    } else {
        $map=['hold'=>0,'approve'=>1,'spam'=>2];
        $raw=array_slice(bd_comment_queue($map[$status]),0,$limit);
    }
    $rows=[];
    foreach($raw as $c){
        if(!is_object($c)) continue;
        $cid=(int)($c->comment_ID??0);
        $approved=(string)($c->comment_approved??'0');
        $label=$approved==='1'?'approved':($approved==='0'||$approved===''?'hold':$approved);
        $rows[]=[
            'id'=>$cid,'post_id'=>(int)($c->comment_post_ID??0),
            'story_title'=>get_the_title((int)($c->comment_post_ID??0)),
            'author_name'=>(string)($c->comment_author??''),'content'=>(string)($c->comment_content??''),
            'status'=>$label,'date_gmt'=>(string)($c->comment_date_gmt??''),
            'reader_uid'=>(int)get_comment_meta($cid,'bd_reader_uid',true),
        ];
    }
    $counts=wp_count_comments();
    return ['status'=>$status,'count'=>count($rows),'counts'=>[
        'pending'=>(int)($counts->moderated??0),'approved'=>(int)($counts->approved??0),
        'spam'=>(int)($counts->spam??0),'trash'=>(int)($counts->trash??0),
        'total'=>(int)($counts->total_comments??0),
    ],'comments'=>$rows];
}

function bd_mcp_ext_front_page_placements(array $args): array|WP_Error {
    global $wpdb;
    $table=$wpdb->prefix.'bd_placements';
    if(!bd_mcp_ext_table_exists($table)) return new WP_Error('bd_mcp_unavailable','Placements table is not present',['status'=>501]);
    $edition=sanitize_key((string)($args['edition']??''));
    $language=sanitize_key((string)($args['language']??''));
    $limit=bd_mcp_ext_limit($args,100,500);
    $where='1=1'; $params=[];
    if($edition!==''){ $where.=' AND edition=%s'; $params[]=$edition; }
    if($language!==''){ $where.=' AND language=%s'; $params[]=$language; }
    $sql="SELECT id,edition,language,slot,story_ids,layout_token,scheduled_at FROM {$table} WHERE {$where} ORDER BY edition ASC,language ASC,slot ASC,id ASC LIMIT %d";
    $params[]=$limit;
    $raw=$wpdb->get_results($wpdb->prepare($sql,...$params),ARRAY_A)?:[];
    $rows=[];
    foreach($raw as $r){
        $ids=array_values(array_map('intval',bd_mcp_ext_json_list($r['story_ids']??'')));
        $rows[]=[
            'id'=>(int)($r['id']??0),'edition'=>(string)($r['edition']??''),
            'language'=>(string)($r['language']??''),'slot'=>(string)($r['slot']??''),
            'story_ids'=>$ids,'story_count'=>count($ids),'layout'=>(string)($r['layout_token']??'grid'),
            'scheduled_at'=>(string)($r['scheduled_at']??''),
        ];
    }
    $slots=defined('BD_FRONT_SLOTS')?array_values((array)constant('BD_FRONT_SLOTS')):['top','grid','rail','bottom'];
    return ['count'=>count($rows),'placements'=>$rows,'slots'=>$slots,'filters'=>['edition'=>$edition,'language'=>$language]];
}

function bd_mcp_ext_list_referrals(array $args): array|WP_Error {
    if(!function_exists('bd_referral_redeem')&&!function_exists('bd_referral_stats')) return new WP_Error('bd_mcp_unavailable','HarborDesk is not active',['status'=>501]);
    global $wpdb;
    $limit=bd_mcp_ext_limit($args,50,200);
    $reward=(int)get_option('bd_referral_reward_days',30); if($reward<1) $reward=30;
    $referred=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key=%s AND meta_value<>%s AND meta_value<>%s",'bd_referred_by','','0'));
    $credit=(int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(CAST(meta_value AS UNSIGNED)),0) FROM {$wpdb->usermeta} WHERE meta_key=%s",'bd_referral_credit_days'));
    $total=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key=%s AND CAST(meta_value AS UNSIGNED)>0",'bd_referral_count'));
    $raw=$wpdb->get_results($wpdb->prepare(
        "SELECT user_id,
            MAX(CASE WHEN meta_key=%s THEN CAST(meta_value AS UNSIGNED) ELSE 0 END) AS ref_count,
            MAX(CASE WHEN meta_key=%s THEN CAST(meta_value AS UNSIGNED) ELSE 0 END) AS credit_days
         FROM {$wpdb->usermeta}
         WHERE meta_key IN (%s,%s)
         GROUP BY user_id
         HAVING ref_count>0
         ORDER BY ref_count DESC,user_id ASC
         LIMIT %d",
        'bd_referral_count','bd_referral_credit_days','bd_referral_count','bd_referral_credit_days',$limit
    ),ARRAY_A)?:[];
    $referrers=[];
    foreach($raw as $r){
        $uid=(int)($r['user_id']??0); if($uid<1) continue;
        $referrers[]=[
            'user_id'=>$uid,'count'=>(int)($r['ref_count']??0),'credit_days'=>(int)($r['credit_days']??0),
            'access_until'=>(string)get_user_meta($uid,'bd_access_until',true),
        ];
    }
    return ['reward_days'=>$reward,'referred_total'=>$referred,'referrers_total'=>$total,'credit_total_days'=>$credit,'referrers'=>$referrers,'note'=>'No e-mail addresses, codes or links are returned.'];
}

function bd_mcp_ext_dunning_status(array $args): array|WP_Error {
    if(!function_exists('bd_dunning_state')||!function_exists('bd_dunning_schedule')) return new WP_Error('bd_mcp_unavailable','HarborDesk is not active',['status'=>501]);
    global $wpdb;
    $status=sanitize_key((string)($args['status']??''));
    if($status==='') $status='all';
    if(!in_array($status,['all','retrying','cancelled'],true)) return new WP_Error('bd_mcp_bad_request','Unknown dunning status',['status'=>400]);
    $limit=bd_mcp_ext_limit($args,50,200);
    $raw=$wpdb->get_results($wpdb->prepare("SELECT user_id,meta_value FROM {$wpdb->usermeta} WHERE meta_key=%s ORDER BY umeta_id DESC",'bd_dunning'),ARRAY_A)?:[];
    $counts=['retrying'=>0,'cancelled'=>0,'due_now'=>0];
    $rows=[]; $now=time(); $schedule=bd_dunning_schedule();
    foreach($raw as $r){
        $uid=(int)($r['user_id']??0); if($uid<1) continue;
        $state=maybe_unserialize($r['meta_value']);
        if(!is_array($state)) continue;
        $st=(string)($state['status']??'');
        if($st==='retrying'||$st==='cancelled') $counts[$st]++;
        $next=(int)($state['next_retry']??0);
        $due=$st==='retrying'&&$next>0&&$next<=$now;
        if($due) $counts['due_now']++;
        $rows[]=[
            'user_id'=>$uid,'status'=>$st,'attempts'=>(int)($state['attempts']??0),
            'max'=>(int)($state['max']??count($schedule)),'reason'=>(string)($state['reason']??''),
            'next_retry'=>$next>0?$next:null,'due'=>$due,
            'first_failed_at'=>(int)($state['first_failed_at']??0),'last_failed_at'=>(int)($state['last_failed_at']??0),
        ];
    }
    usort($rows,fn($a,$b)=>$b['last_failed_at']<=>$a['last_failed_at']);
    if($status!=='all') $rows=array_values(array_filter($rows,fn($r)=>$r['status']===$status));
    $total=count($rows);
    return ['status'=>$status,'count'=>min($total,$limit),'total'=>$total,'counts'=>$counts,'schedule'=>$schedule,'rows'=>array_slice($rows,0,$limit)];
}

function bd_mcp_ext_list_privacy_requests(array $args): array|WP_Error {
    if(!function_exists('bd_privacy_request_issue')) return new WP_Error('bd_mcp_unavailable','HarborDesk is not active',['status'=>501]);
    $limit=bd_mcp_ext_limit($args,50,200);
    $raw=get_option('bd_privacy_requests',[]);
    $raw=is_array($raw)?$raw:[];
    $now=time();
    $byPurpose=['export'=>0,'erase'=>0]; $verified=0; $pending=0; $expired=0; $rows=[];
    foreach($raw as $email=>$r){
        if(!is_array($r)) continue;
        $purpose=(string)($r['purpose']??'export');
        if(!isset($byPurpose[$purpose])) $byPurpose[$purpose]=0;
        $byPurpose[$purpose]++;
        $isVerified=!empty($r['verified']);
        if($isVerified) $verified++; else $pending++;
        $expires=(int)($r['expires']??0);
        $isExpired=!$isVerified&&$expires>0&&$expires<$now;
        if($isExpired) $expired++;
        $rows[]=[
            'email_masked'=>bd_mcp_ext_mask_email((string)$email),'purpose'=>$purpose,
            'verified'=>$isVerified,'at'=>(int)($r['at']??0),'expires'=>$expires,
            'verified_at'=>(int)($r['verified_at']??0),'expired'=>$isExpired,
        ];
    }
    usort($rows,fn($a,$b)=>$b['at']<=>$a['at']);
    $policy=get_option('bd_retention',[]);
    $policyDays=is_array($policy)?(int)($policy['privacy_requests_days']??0):0;
    return ['count'=>count($rows),'returned'=>min(count($rows),$limit),'by_purpose'=>$byPurpose,'verified'=>$verified,'pending'=>$pending,'expired'=>$expired,'retention_days'=>$policyDays,'rows'=>array_slice($rows,0,$limit),'note'=>'E-mail addresses are masked; tokens and token hashes are never returned.'];
}

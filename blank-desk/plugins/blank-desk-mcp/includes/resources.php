<?php
/**
 * MCP resources and prompts.
 *
 * Resources: the Global desk front page, the latest or one edition layout, and
 * the text of one story. Prompts: ready newsroom jobs that tell an AI client
 * which read tools to call first and where a write needs operator approval.
 *
 * No secrets and no personal data are returned.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Can this user read one story resource? */
function bd_mcp_resource_story_allowed(int $uid,int $id): bool {
    if(function_exists('bd_mcp_admin_or_service')&&bd_mcp_admin_or_service($uid,'stories:read')) return true;
    if(!user_can($uid,'edit_posts')) return false;
    if(get_post_status($id)==='publish') return true;
    if(!function_exists('bd_can')) return false;
    return bd_can($uid,(string)get_post_meta($id,'bd_edition',true),'read_private',(string)get_post_meta($id,'bd_language',true),(string)get_post_meta($id,'bd_primary_section',true));
}

/** Static resources plus the newest stories the caller may read. */
function bd_mcp_resources_list(int $uid): array {
    $out=[];
    if(function_exists('bd_mcp_admin_or_service')&&bd_mcp_admin_or_service($uid,'front:read')){
        $out[]=[
            'uri'=>'blankdesk://front-page/global',
            'name'=>'Global desk front page',
            'description'=>'Global desk front-page list: story IDs and rows in display order.',
            'mimeType'=>'application/json',
        ];
    }
    if(function_exists('bd_mcp_admin_or_service')&&bd_mcp_admin_or_service($uid,'newspaper:read')){
        $out[]=[
            'uri'=>'blankdesk://newspaper/latest',
            'name'=>'Latest newspaper layout',
            'description'=>'The newest saved edition layout: pages, articles and ads.',
            'mimeType'=>'application/json',
        ];
    }
    if(function_exists('bd_mcp_resource_story_allowed')){
        $ids=get_posts([
            'post_type'=>'bd_story','post_status'=>['publish','draft','pending_review','changes_requested','pending'],
            'posts_per_page'=>20,'orderby'=>'modified','order'=>'DESC','no_found_rows'=>true,'fields'=>'ids',
        ]);
        foreach((array)$ids as $id){
            $id=(int)$id;
            if($id<1||!bd_mcp_resource_story_allowed($uid,$id)) continue;
            $title=(string)get_the_title($id);
            $out[]=[
                'uri'=>'blankdesk://story/'.$id,
                'name'=>$title!==''?$title:('Story '.$id),
                'description'=>'Story '.$id.' · '.get_post_status($id).' · '.get_post_meta($id,'bd_edition',true).'/'.get_post_meta($id,'bd_language',true),
                'mimeType'=>'text/plain',
            ];
        }
    }
    return $out;
}

/** URI templates for a story and one edition layout. */
function bd_mcp_resource_templates(): array {
    return [
        [
            'uriTemplate'=>'blankdesk://story/{id}',
            'name'=>'Story text',
            'description'=>'Title, lead, body text and desk facts of one story.',
            'mimeType'=>'text/plain',
        ],
        [
            'uriTemplate'=>'blankdesk://newspaper/{edition}',
            'name'=>'Newspaper layout for one edition',
            'description'=>'Layout JSON for one edition date YYYY-MM-DD.',
            'mimeType'=>'application/json',
        ],
    ];
}

/** Turn stored story blocks into plain text. */
function bd_mcp_story_blocks_text(array $blocks): string {
    $lines=[];
    foreach($blocks as $block){
        if(!is_array($block)) continue;
        $type=(string)($block['type']??'');
        if(isset($block['text'])&&is_string($block['text'])&&trim($block['text'])!==''){
            $lines[]=trim($block['text']);
            continue;
        }
        if(isset($block['items'])&&is_array($block['items'])){
            foreach($block['items'] as $item){
                if(is_string($item)&&trim($item)!=='') $lines[]='- '.trim($item);
                elseif(is_array($item)&&isset($item['text'])&&is_string($item['text'])) $lines[]='- '.trim($item['text']);
            }
            continue;
        }
        if($type==='image'&&isset($block['url'])) $lines[]='[image] '.(string)$block['url'];
    }
    return implode("\n\n",$lines);
}

/** One story as plain text. */
function bd_mcp_story_resource(int $id,int $uid): array|WP_Error {
    if(get_post_type($id)!=='bd_story') return new WP_Error('bd_mcp_not_found','Story not found: '.$id,['status'=>404]);
    if(!bd_mcp_resource_story_allowed($uid,$id)) return new WP_Error('bd_mcp_denied','Denied',['status'=>403]);
    $title=(string)get_the_title($id);
    $lead=(string)get_post_meta($id,'bd_lead',true);
    $blocks=get_post_meta($id,'bd_blocks',true);
    $body=is_array($blocks)?bd_mcp_story_blocks_text($blocks):'';
    if($body==='') $body=trim(wp_strip_all_tags((string)get_post_field('post_content',$id)));
    $approval=get_post_meta($id,'bd_approval',true);
    $approved=is_array($approval)&&function_exists('bd_approval_valid')?bd_approval_valid($id):is_array($approval);
    $lines=[
        '# '.($title!==''?$title:'Story '.$id),
        '',
        'Story ID: '.$id,
        'Status: '.(string)get_post_status($id),
        'Approved: '.($approved?'yes':'no'),
        'Desk: '.(string)get_post_meta($id,'bd_edition',true),
        'Language: '.(string)get_post_meta($id,'bd_language',true),
        'Section: '.(string)get_post_meta($id,'bd_primary_section',true),
        'Revision: '.(int)get_post_meta($id,'bd_revision',true),
        'URL: '.(function_exists('bd_story_url')?bd_story_url($id):(string)get_permalink($id)),
        '',
        'Lead:',
        $lead!==''?$lead:'(none)',
        '',
        'Body:',
        $body!==''?$body:'(none)',
    ];
    return ['contents'=>[['uri'=>'blankdesk://story/'.$id,'mimeType'=>'text/plain','text'=>implode("\n",$lines)]]];
}

/** Read one resource URI. */
function bd_mcp_resource_read(string $uri,int $uid): array|WP_Error {
    $uri=trim($uri);
    if($uri==='blankdesk://front-page/global'){
        if(!function_exists('bd_mcp_admin_or_service')||!bd_mcp_admin_or_service($uid,'front:read')) return new WP_Error('bd_mcp_denied','Denied',['status'=>403]);
        if(!function_exists('bd_mcp_global_front_page')) return new WP_Error('bd_mcp_unavailable','Front page service is not active',['status'=>501]);
        $data=bd_mcp_global_front_page([],$uid,'get');
        if(is_wp_error($data)) return $data;
        return ['contents'=>[['uri'=>$uri,'mimeType'=>'application/json','text'=>(string)wp_json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)]]];
    }
    if($uri==='blankdesk://newspaper/latest'||preg_match('#^blankdesk://newspaper/(\d{4}-\d{2}-\d{2})$#',$uri,$m)===1){
        if(!function_exists('bd_mcp_admin_or_service')||!bd_mcp_admin_or_service($uid,'newspaper:read')) return new WP_Error('bd_mcp_denied','Denied',['status'=>403]);
        if(!function_exists('bd_mcp_newspaper_layout')) return new WP_Error('bd_mcp_unavailable','Newspaper layout service is not active',['status'=>501]);
        $edition=isset($m[1])?(string)$m[1]:'';
        $data=bd_mcp_newspaper_layout($edition!==''?['edition'=>$edition]:[],$uid,'get');
        if(is_wp_error($data)) return $data;
        return ['contents'=>[['uri'=>$uri,'mimeType'=>'application/json','text'=>(string)wp_json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)]]];
    }
    if(preg_match('#^blankdesk://story/(\d+)$#',$uri,$m)===1){
        return bd_mcp_story_resource((int)$m[1],$uid);
    }
    return new WP_Error('bd_mcp_not_found','Resource not found: '.$uri,['status'=>404]);
}

/** Prompt definitions: name, description and arguments. */
function bd_mcp_prompts(): array {
    $edition=['name'=>'edition','description'=>'Desk code, for example global or rome.','required'=>false];
    $language=['name'=>'language','description'=>'Language code, for example en.','required'=>false];
    return [
        'morning-edition-review'=>[
            'description'=>'Review the morning edition: front page, queue, layout, newsletter and open jobs. Read only.',
            'arguments'=>[$edition,$language],
        ],
        'publish-approved-economy-stories'=>[
            'description'=>'Find approved economy stories and plan a publish. The operator must confirm the plan.',
            'arguments'=>[$edition,$language,['name'=>'limit','description'=>'Most stories to plan. Default 10.','required'=>false]],
        ],
        'site-health-check'=>[
            'description'=>'Check site health, schema, jobs, backups, security and statistics. Read only.',
            'arguments'=>[],
        ],
        'editorial-queue-review'=>[
            'description'=>'Review the editorial queue, issues, corrections, deadlines, templates and duplicates. Read only.',
            'arguments'=>[$edition],
        ],
        'newsletter-campaign-review'=>[
            'description'=>'Review newsletter lists, campaigns, Morning mail, subscriber totals and mail delivery. Read only.',
            'arguments'=>[['name'=>'list_key','description'=>'List key: rome-it, rome-en or global.','required'=>false]],
        ],
        'webhook-triage'=>[
            'description'=>'Find failed webhook deliveries and prepare a replay. Ask the operator before replay.',
            'arguments'=>[],
        ],
        'backup-review'=>[
            'description'=>'Review backup history and settings. Read only.',
            'arguments'=>[],
        ],
        'ads-placement-review'=>[
            'description'=>'Review ad placements, slots and ads.txt. Read only.',
            'arguments'=>[],
        ],
        'reader-billing-review'=>[
            'description'=>'Review reader billing, subscriptions, support payments, coupons and paywall settings. Read only.',
            'arguments'=>[],
        ],
        'media-podcast-review'=>[
            'description'=>'Review podcast shows, episodes, YouTube setup and the upload queue. Read only.',
            'arguments'=>[['name'=>'show','description'=>'Podcast show slug.','required'=>false]],
        ],
        'social-queue-review'=>[
            'description'=>'Review social post jobs that wait for approval or delivery. Read only.',
            'arguments'=>[],
        ],
        'security-audit-review'=>[
            'description'=>'Review security checks, the audit tail, activity log and login log. Read only.',
            'arguments'=>[],
        ],
        'newspaper-layout-review'=>[
            'description'=>'Review editions, the newspaper layout and the Global front page. Read only.',
            'arguments'=>[$edition],
        ],
        'suite-feature-review'=>[
            'description'=>'Review the remaining plugin features: SEO, presentations, newsdesk, market, wire, series, blocks, consent and compat. Read only.',
            'arguments'=>[],
        ],
    ];
}

/** Prompt list rows. */
function bd_mcp_prompts_list(): array {
    $out=[];
    foreach(bd_mcp_prompts() as $name=>$p){
        $out[]=['name'=>(string)$name,'description'=>(string)$p['description'],'arguments'=>(array)$p['arguments']];
    }
    return $out;
}

/** Build one prompt message. */
function bd_mcp_prompt_get(string $name,array $args): array|WP_Error {
    $prompts=bd_mcp_prompts();
    if(!isset($prompts[$name])) return new WP_Error('bd_mcp_not_found','Prompt not found: '.$name,['status'=>404]);
    $edition=sanitize_text_field((string)($args['edition']??'global'));
    if($edition==='') $edition='global';
    $language=sanitize_text_field((string)($args['language']??'en'));
    if($language==='') $language='en';
    $limit=max(1,min(50,(int)($args['limit']??10)));
    $listKey=sanitize_key((string)($args['list_key']??'global'));
    if($listKey==='') $listKey='global';
    $show=sanitize_key((string)($args['show']??''));
    $common='Read first. Do not write, publish, send mail, replay a webhook or change a setting unless the operator asks in this conversation. If a write is needed, show the plan and wait for a clear yes.';
    $text=match($name){
        'morning-edition-review'=>
            "Review the morning edition for desk {$edition} and language {$language}.\n"
            ."1. Call site-status and get-global-front-page.\n"
            ."2. Call editorial-queue with status pending_review, then list-issues and editorial-calendar.\n"
            ."3. Call get-newspaper-layout for the latest edition and newsletter-status.\n"
            ."4. Call list-jobs and list-job-queue to see open work.\n"
            ."5. Give a short brief: what is ready, what waits, what is missing, and the top three actions.\n".$common,
        'publish-approved-economy-stories'=>
            "Plan a publish of approved economy stories for desk {$edition} and language {$language}, at most {$limit} stories.\n"
            ."1. Call search-stories with edition {$edition}, language {$language}, primary_section economy and status pending_review.\n"
            ."2. For each story, read the story resource blankdesk://story/{id} and keep only stories with a valid approval.\n"
            ."3. Call bulk-publish with the kept ids. This writes a plan only.\n"
            ."4. Show the job_id, digest and story list. Ask the operator for a clear yes.\n"
            ."5. Only after the yes, call execute-plan with confirm=true.\n".$common,
        'site-health-check'=>
            "Check the site health.\n"
            ."1. Call site-status, migration-status and security-status.\n"
            ."2. Call list-jobs, list-job-queue and list-backups.\n"
            ."3. Call site-stats for the last 7 days.\n"
            ."4. Report every failed or refused job, every failed config check and every missing backup. Do not change anything.\n".$common,
        'editorial-queue-review'=>
            "Review the editorial desk {$edition}.\n"
            ."1. Call editorial-queue for pending_review and changes_requested.\n"
            ."2. Call list-issues, list-corrections, editorial-calendar and list-editorial-templates.\n"
            ."3. Call list-flags and list-crowdfund.\n"
            ."4. For a title the operator names, call find-duplicate-stories.\n"
            ."5. Summarize the queue, the deadlines and the risks. Do not approve or publish.\n".$common,
        'newsletter-campaign-review'=>
            "Review the newsletter for list {$listKey}.\n"
            ."1. Call newsletter-status with list_key {$listKey}.\n"
            ."2. Call readers-summary and mail-status.\n"
            ."3. Report subscriber counts, draft and queued campaigns, Morning mail lists and any campaign failures.\n"
            ."4. Do not queue or send a campaign.\n".$common,
        'webhook-triage'=>
            "Triage the outbound webhooks.\n"
            ."1. Call list-webhooks and list-failed-deliveries.\n"
            ."2. Group failures by endpoint and last error.\n"
            ."3. Explain the likely receiver fault and the exact row ids.\n"
            ."4. Ask the operator before any replay. After a clear yes, call replay-delivery with confirm=true for one id at a time.\n".$common,
        'backup-review'=>
            "Review the backups.\n"
            ."1. Call list-backups.\n"
            ."2. Report the newest backup, its status, size and checksum, the schedule and the retention settings.\n"
            ."3. Flag a missing backup, a failed backup or a backup older than the schedule allows. Do not restore or delete.\n".$common,
        'ads-placement-review'=>
            "Review the ad placements.\n"
            ."1. Call list-ad-placements.\n"
            ."2. Report pending placements, expired windows, inactive rows and the slots with no active placement.\n"
            ."3. Do not approve, reject or delete a placement.\n".$common,
        'reader-billing-review'=>
            "Review reader billing.\n"
            ."1. Call readers-summary and site-stats.\n"
            ."2. Report Stripe mode, configuration health, the last reconciliation, support and donation totals, coupons and paywall settings.\n"
            ."3. Do not refund, charge, change a plan or change a price.\n".$common,
        'media-podcast-review'=>
            "Review the podcast and video media".($show!==''?" for show {$show}":'').".\n"
            ."1. Call media-status".($show!==''?" with show {$show}":'').".\n"
            ."2. Call list-jobs with kind youtube_upload.\n"
            ."3. Report shows, episode counts, YouTube setup and any queued or failed upload.\n"
            ."4. Do not upload, publish or change media rights.\n".$common,
        'social-queue-review'=>
            "Review the social queue.\n"
            ."1. Call list-social-jobs with status pending_approval, then with status queued and failed.\n"
            ."2. Report each post, its target URL and its state.\n"
            ."3. Do not approve or send a post.\n".$common,
        'security-audit-review'=>
            "Review security and the audit trail.\n"
            ."1. Call security-status.\n"
            ."2. Call audit-tail, activity-tail and login-log.\n"
            ."3. Report failed checks, audit write errors, denied calls, failed logins and service scopes.\n"
            ."4. Do not change a scope, a password or a security setting.\n".$common,
        'newspaper-layout-review'=>
            "Review the newspaper for desk {$edition}.\n"
            ."1. Call get-editions and get-newspaper-layout for the latest edition.\n"
            ."2. Call get-global-front-page.\n"
            ."3. Call editorial-queue and list-issues.\n"
            ."4. Report the lead story, empty slots, unpublished stories on the page and the next deadline.\n"
            ."5. Do not save a layout or a front page.\n".$common,
        'suite-feature-review'=>
            "Review the remaining suite features.\n"
            ."1. Call seo-status, get-presentations, newsdesk-status and consent-status.\n"
            ."2. Call market-status, wire-status, list-series and blocks-status.\n"
            ."3. Call list-compat-runs and list-flags.\n"
            ."4. Report one short line per feature: active, configured, and any warning. Do not change a setting.\n".$common,
        default=>'',
    };
    if($text==='') return new WP_Error('bd_mcp_not_found','Prompt not found: '.$name,['status'=>404]);
    return [
        'description'=>(string)$prompts[$name]['description'],
        'messages'=>[['role'=>'user','content'=>['type'=>'text','text'=>$text]]],
    ];
}

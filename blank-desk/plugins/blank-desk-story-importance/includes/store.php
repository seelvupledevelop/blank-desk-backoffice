<?php
/**
 * Story importance storage.
 * Table wp_bd_story_importance is the source of truth. Post meta holds a fast
 * cache for theme reads. One row per story, keyed by story_id.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\StoryImportance\Model;

function bd_importance_table(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_story_importance';
}

/** Post meta keys kept in sync with the table row. */
function bd_importance_meta_keys(): array {
    return [
        'bd_importance_score','bd_importance_tier','bd_importance_reasons',
        'bd_importance_evidence','bd_popup_allowed','bd_popup_priority',
        'bd_popup_expires_at','bd_homepage_weight','bd_importance_version',
        'bd_importance_updated_at','bd_importance_revision',
        'bd_importance_scope','bd_importance_category','bd_importance_category_score',
        'bd_importance_overall_score','bd_importance_probability_weight',
        'bd_importance_scored_revision','bd_importance_source','bd_importance_manual',
    ];
}

/** Create or update the table. Safe to call more than once. */
function bd_importance_install(): void {
    static $done=false;
    if($done) return;
    $schema=(string)Model::VERSION;
    if((string)get_option('bd_importance_schema','')===$schema){
        global $wpdb;
        if((string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',bd_importance_table()))===bd_importance_table()){
            $done=true;
            return;
        }
    }
    global $wpdb;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $table=bd_importance_table();
    $charset=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 story_id BIGINT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 0,
 desk VARCHAR(64) NOT NULL DEFAULT '',
 language VARCHAR(16) NOT NULL DEFAULT '',
 tier VARCHAR(20) NOT NULL DEFAULT 'routine',
 score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 reasons TEXT NULL,
 evidence TEXT NULL,
 popup_allowed TINYINT(1) NOT NULL DEFAULT 0,
 popup_priority SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 popup_expires_at DATETIME NULL,
 homepage_weight SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 scope VARCHAR(12) NOT NULL DEFAULT '',
 category VARCHAR(32) NOT NULL DEFAULT '',
 category_score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 overall_score SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 probability_weight DECIMAL(7,2) NOT NULL DEFAULT 0.00,
 scored_revision INT UNSIGNED NOT NULL DEFAULT 0,
 source VARCHAR(12) NOT NULL DEFAULT 'automatic',
 manual TINYINT(1) NOT NULL DEFAULT 0,
 importance_version VARCHAR(20) NOT NULL DEFAULT '0',
 updated_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY story_id (story_id),
 KEY desk_tier (desk,tier),
 KEY score_updated (score,updated_at)
) $charset;");
    // Guarantee columns exist when upgrading an older table.
    $add = [
        'scope' => "VARCHAR(12) NOT NULL DEFAULT '' AFTER homepage_weight",
        'category' => "VARCHAR(32) NOT NULL DEFAULT '' AFTER scope",
        'category_score' => "SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER category",
        'overall_score' => "SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER category_score",
        'probability_weight' => "DECIMAL(7,2) NOT NULL DEFAULT 0.00 AFTER overall_score",
        'scored_revision' => "INT UNSIGNED NOT NULL DEFAULT 0 AFTER probability_weight",
        'source' => "VARCHAR(12) NOT NULL DEFAULT 'automatic' AFTER scored_revision",
    ];
    foreach($add as $col=>$definition){
        $has = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $table LIKE %s",$col));
        if(!$has) $wpdb->query("ALTER TABLE $table ADD COLUMN $col $definition");
    }
    update_option('bd_importance_schema',$schema,false);
    $done=true;
    if(function_exists('bd_importance_backfill')) bd_importance_backfill();
}

/** Local UTC stamp used in the table and the meta cache. */
function bd_importance_now(): string {
    return gmdate('Y-m-d H:i:s');
}

/**
 * Convert a datetime-local or ISO value to the table format (UTC, Y-m-d H:i:s).
 * Returns '' when the value is empty and false when it cannot be parsed.
 */
function bd_importance_parse_datetime($raw): string|false {
    $raw=trim((string)$raw);
    if($raw==='') return '';
    if(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',$raw)===1) return $raw;
    $raw=str_replace('T',' ',$raw);
    if(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/',$raw)===1){
        if(strlen($raw)===16) $raw.=':00';
        return $raw;
    }
    $ts=strtotime($raw);
    if($ts===false) return false;
    return gmdate('Y-m-d H:i:s',$ts);
}

/** Clean the desk or language tag read from the story meta. */
function bd_importance_tag($raw): string {
    $raw=strtolower(trim((string)$raw));
    $raw=preg_replace('/[^a-z0-9_-]/','',$raw) ?? '';
    return substr($raw,0,64);
}

/** @return array<string,mixed> */
function bd_importance_row_to_record(array $row): array {
    $out=Model::defaultRecord((int)($row['story_id']??0));
    $out['exists']=true;
    $out['revision']=(int)($row['revision']??0);
    $out['desk']=(string)($row['desk']??'');
    $out['language']=(string)($row['language']??'');
    $tier=(string)($row['tier']??'routine');
    $out['tier']=Model::validTier($tier)?$tier:'routine';
    $out['score']=(int)($row['score']??0);
    $reasons=json_decode((string)($row['reasons']??'[]'),true);
    $out['reasons']=is_array($reasons)?array_values(array_map('strval',$reasons)):[];
    $evidence=json_decode((string)($row['evidence']??'[]'),true);
    $out['evidence']=is_array($evidence)?array_values(array_map('strval',$evidence)):[];
    $out['popup_allowed']=(int)($row['popup_allowed']??0)===1;
    $out['popup_priority']=(int)($row['popup_priority']??0);
    $out['popup_expires_at']=(string)($row['popup_expires_at']??'');
    $out['homepage_weight']=(int)($row['homepage_weight']??0);
    $scope=strtolower(trim((string)($row['scope']??'')));
    $out['scope']=Model::validScope($scope)?$scope:'';
    $category=(string)($row['category']??'');
    $out['category']=Model::validCategory($category)?$category:'';
    $out['category_score']=max(0,min(100,(int)($row['category_score']??0)));
    $overall=array_key_exists('overall_score',$row)?(int)$row['overall_score']:0;
    if($overall<=0 && (int)($row['score']??0)>0) $overall=(int)$row['score'];
    $overall=max(0,min(100,$overall));
    $out['overall_score']=$overall;
    $out['score']=$overall;
    $out['probability_weight']=max(0.0,min(1000.0,(float)($row['probability_weight']??0)));
    $out['scored_revision']=max(0,(int)($row['scored_revision']??0));
    $source=strtolower(trim((string)($row['source']??'')));
    if(!Model::validSource($source)) $source=((int)($row['manual']??0)===1)?'editor':'automatic';
    $out['source']=$source;
    $out['manual']=((int)($row['manual']??0)===1)||$source==='editor';
    $out['importance_version']=(string)($row['importance_version']??'0');
    $out['updated_by']=(int)($row['updated_by']??0);
    $out['updated_at']=(string)($row['updated_at']??'');
    return $out;
}

/**
 * Read the importance record for one story.
 * Falls back to the meta cache when a story has meta but no table row.
 *
 * @return array<string,mixed>
 */
function bd_importance_get(int $story_id): array {
    if($story_id<1) return Model::defaultRecord(0);
    bd_importance_install();
    global $wpdb;
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.bd_importance_table().' WHERE story_id=%d',$story_id),ARRAY_A);
    if(is_array($row)) return bd_importance_row_to_record($row);
    $rec=Model::defaultRecord($story_id);
    $tier=(string)get_post_meta($story_id,'bd_importance_tier',true);
    $stamp=(string)get_post_meta($story_id,'bd_importance_updated_at',true);
    if($tier!==''||$stamp!==''){
        $rec['exists']=true;
        $rec['tier']=Model::validTier($tier)?$tier:'routine';
        $rec['score']=max(0,min(100,(int)get_post_meta($story_id,'bd_importance_score',true)));
        $reasons=json_decode((string)get_post_meta($story_id,'bd_importance_reasons',true),true);
        $rec['reasons']=is_array($reasons)?array_values(array_map('strval',$reasons)):[];
        $evidence=json_decode((string)get_post_meta($story_id,'bd_importance_evidence',true),true);
        $rec['evidence']=is_array($evidence)?array_values(array_map('strval',$evidence)):[];
        $rec['popup_allowed']=(string)get_post_meta($story_id,'bd_popup_allowed',true)==='1';
        $rec['popup_priority']=max(0,min(100,(int)get_post_meta($story_id,'bd_popup_priority',true)));
        $rec['popup_expires_at']=(string)get_post_meta($story_id,'bd_popup_expires_at',true);
        $rec['homepage_weight']=max(0,min(100,(int)get_post_meta($story_id,'bd_homepage_weight',true)));
        $scope=strtolower(trim((string)get_post_meta($story_id,'bd_importance_scope',true)));
        $rec['scope']=Model::validScope($scope)?$scope:'';
        $category=(string)get_post_meta($story_id,'bd_importance_category',true);
        $rec['category']=Model::validCategory($category)?$category:'';
        $rec['category_score']=max(0,min(100,(int)get_post_meta($story_id,'bd_importance_category_score',true)));
        $overall=(int)get_post_meta($story_id,'bd_importance_overall_score',true);
        if($overall<=0 && (int)$rec['score']>0) $overall=(int)$rec['score'];
        $rec['overall_score']=max(0,min(100,$overall));
        $rec['score']=$rec['overall_score'];
        $rec['probability_weight']=max(0.0,min(1000.0,(float)get_post_meta($story_id,'bd_importance_probability_weight',true)));
        $rec['scored_revision']=max(0,(int)get_post_meta($story_id,'bd_importance_scored_revision',true));
        $source=strtolower(trim((string)get_post_meta($story_id,'bd_importance_source',true)));
        $rec['source']=Model::validSource($source)?$source:'automatic';
        $rec['manual']=(string)get_post_meta($story_id,'bd_importance_manual',true)==='1'||$rec['source']==='editor';
        $rec['importance_version']=(string)get_post_meta($story_id,'bd_importance_version',true);
        $rec['revision']=(int)get_post_meta($story_id,'bd_importance_revision',true);
        $rec['updated_at']=$stamp;
    }
    return $rec;
}

/** Write the meta cache from a record. */
function bd_importance_write_meta(array $rec): void {
    $id=(int)$rec['story_id'];
    if($id<1) return;
    update_post_meta($id,'bd_importance_score',(int)$rec['score']);
    update_post_meta($id,'bd_importance_tier',(string)$rec['tier']);
    update_post_meta($id,'bd_importance_reasons',wp_json_encode(array_values($rec['reasons'])));
    update_post_meta($id,'bd_importance_evidence',wp_json_encode(array_values($rec['evidence'])));
    update_post_meta($id,'bd_popup_allowed',!empty($rec['popup_allowed'])?'1':'0');
    update_post_meta($id,'bd_popup_priority',(int)$rec['popup_priority']);
    update_post_meta($id,'bd_popup_expires_at',(string)$rec['popup_expires_at']);
    update_post_meta($id,'bd_homepage_weight',(int)$rec['homepage_weight']);
    update_post_meta($id,'bd_importance_scope',(string)$rec['scope']);
    update_post_meta($id,'bd_importance_category',(string)$rec['category']);
    update_post_meta($id,'bd_importance_category_score',(int)$rec['category_score']);
    update_post_meta($id,'bd_importance_overall_score',(int)$rec['overall_score']);
    update_post_meta($id,'bd_importance_probability_weight',(float)$rec['probability_weight']);
    update_post_meta($id,'bd_importance_scored_revision',(int)$rec['scored_revision']);
    update_post_meta($id,'bd_importance_source',(string)$rec['source']);
    update_post_meta($id,'bd_importance_manual',!empty($rec['manual'])?'1':'0');
    update_post_meta($id,'bd_importance_version',(string)$rec['importance_version']);
    update_post_meta($id,'bd_importance_updated_at',(string)$rec['updated_at']);
    update_post_meta($id,'bd_importance_revision',(int)$rec['revision']);
}

/** Remove the meta cache for one story. */
function bd_importance_delete_meta(int $story_id): void {
    foreach(bd_importance_meta_keys() as $key) delete_post_meta($story_id,$key);
}

/**
 * Save one importance record. Partial input is merged over the current record.
 * Returns the saved record or WP_Error on bad input.
 *
 * @param array<string,mixed> $input
 * @return array<string,mixed>|WP_Error
 */
function bd_importance_set(int $story_id, array $input, int $actor=0, string $source='manual') {
    if($story_id<1||!get_post($story_id)){
        return new WP_Error('bd_importance_no_story','Story not found',['status'=>404]);
    }
    $normalizedSource=Model::normalizeSource($source,$actor);
    if($normalizedSource===null){
        return new WP_Error('bd_importance_invalid_source','source must be automatic, ai or editor',['status'=>400]);
    }
    if(array_key_exists('source',$input)){
        $inputSource=Model::normalizeSource($input['source'],$actor);
        if($inputSource===null){
            return new WP_Error('bd_importance_invalid_source','source must be automatic, ai or editor',['status'=>400]);
        }
        $normalizedSource=$inputSource;
    }
    if(array_key_exists('popup_expires_at',$input)){
        $parsed=bd_importance_parse_datetime($input['popup_expires_at']);
        if($parsed===false) return new WP_Error('bd_importance_invalid_expires_at','popup_expires_at must be a date and time',['status'=>400]);
        $input['popup_expires_at']=$parsed;
    }
    $previous=bd_importance_get($story_id);
    if(!Model::allowsSource($previous,$normalizedSource)){
        return new WP_Error('bd_importance_locked','Story importance is locked by an editor',['status'=>409]);
    }
    $input['source']=$normalizedSource;
    if($normalizedSource==='editor') $input['manual']=true;
    $base=$previous;
    $base['desk']=bd_importance_tag(get_post_meta($story_id,'bd_edition',true));
    $base['language']=bd_importance_tag(get_post_meta($story_id,'bd_language',true));
    $next=Model::apply($base,$input);
    if(isset($next['_error'])){
        return new WP_Error('bd_importance_'.(string)$next['_error'],'Invalid importance value: '.(string)$next['_error'],['status'=>400]);
    }
    $now=bd_importance_now();
    $next['story_id']=$story_id;
    $next['exists']=true;
    $next['desk']=$base['desk'];
    $next['language']=$base['language'];
    $next['importance_version']=Model::nextVersion((string)$previous['importance_version']);
    $next['revision']=(int)$next['importance_version'];
    $next['updated_by']=$actor>0?$actor:get_current_user_id();
    $next['updated_at']=$now;
    $next['source']=$normalizedSource;
    $next['manual']=($normalizedSource==='editor')||!empty($next['manual']);
    if($next['source']==='editor') $next['manual']=true;

    global $wpdb;
    $table=bd_importance_table();
    $row=[
        'story_id'=>$story_id,
        'revision'=>(int)$next['revision'],
        'desk'=>(string)$next['desk'],
        'language'=>(string)$next['language'],
        'tier'=>(string)$next['tier'],
        'score'=>(int)$next['score'],
        'reasons'=>wp_json_encode(array_values($next['reasons'])),
        'evidence'=>wp_json_encode(array_values($next['evidence'])),
        'popup_allowed'=>!empty($next['popup_allowed'])?1:0,
        'popup_priority'=>(int)$next['popup_priority'],
        'popup_expires_at'=>$next['popup_expires_at']!==''?$next['popup_expires_at']:null,
        'homepage_weight'=>(int)$next['homepage_weight'],
        'scope'=>(string)$next['scope'],
        'category'=>(string)$next['category'],
        'category_score'=>(int)$next['category_score'],
        'overall_score'=>(int)$next['overall_score'],
        'probability_weight'=>(float)$next['probability_weight'],
        'scored_revision'=>(int)$next['scored_revision'],
        'source'=>(string)$next['source'],
        'manual'=>!empty($next['manual'])?1:0,
        'importance_version'=>(string)$next['importance_version'],
        'updated_by'=>(int)$next['updated_by'],
        'updated_at'=>$now,
    ];
    if(!empty($previous['exists'])){
        $wpdb->update($table,$row,['story_id'=>$story_id]);
    } else {
        $row['created_at']=$now;
        $wpdb->insert($table,$row);
    }
    bd_importance_write_meta($next);

    do_action('bd_importance_changed',$story_id,$next,$previous,$normalizedSource);
    if(function_exists('bd_event_emit')){
        bd_event_emit('story.importance_changed',[
            'story_id'=>$story_id,
            'tier'=>(string)$next['tier'],
            'score'=>(int)$next['score'],
            'overall_score'=>(int)$next['overall_score'],
            'category_score'=>(int)$next['category_score'],
            'scope'=>(string)$next['scope'],
            'category'=>(string)$next['category'],
            'reasons'=>array_values($next['reasons']),
            'popup_allowed'=>!empty($next['popup_allowed']),
            'homepage_weight'=>(int)$next['homepage_weight'],
            'desk'=>(string)$next['desk'],
            'language'=>(string)$next['language'],
            'source'=>$normalizedSource,
            'revision'=>(int)$next['revision'],
        ]);
    }
    return $next;
}

/**
 * Remove the record and the cache for one story. Returns the cleared record.
 *
 * @return array<string,mixed>|WP_Error
 */
function bd_importance_clear(int $story_id, int $actor=0, string $source='clear') {
    if($story_id<1||!get_post($story_id)){
        return new WP_Error('bd_importance_no_story','Story not found',['status'=>404]);
    }
    bd_importance_install();
    $previous=bd_importance_get($story_id);
    global $wpdb;
    $wpdb->delete(bd_importance_table(),['story_id'=>$story_id]);
    bd_importance_delete_meta($story_id);
    $record=Model::defaultRecord($story_id);
    do_action('bd_importance_changed',$story_id,$record,$previous,$source);
    if(function_exists('bd_event_emit')){
        bd_event_emit('story.importance_changed',[
            'story_id'=>$story_id,
            'tier'=>'routine',
            'score'=>0,
            'reasons'=>[],
            'popup_allowed'=>false,
            'homepage_weight'=>0,
            'desk'=>bd_importance_tag(get_post_meta($story_id,'bd_edition',true)),
            'language'=>bd_importance_tag(get_post_meta($story_id,'bd_language',true)),
            'source'=>$source,
            'cleared'=>true,
        ]);
    }
    return ['story_id'=>$story_id,'cleared'=>true,'previous'=>['tier'=>(string)$previous['tier'],'score'=>(int)$previous['score']]];
}

/** Forget one story for good when the post itself is deleted. No event. */
function bd_importance_forget(int $story_id): void {
    if($story_id<1) return;
    bd_importance_install();
    global $wpdb;
    $wpdb->delete(bd_importance_table(),['story_id'=>$story_id]);
    bd_importance_delete_meta($story_id);
}
add_action('delete_post',function(int $post_id): void { bd_importance_forget($post_id); });

/**
 * List importance records with story title, status and slug.
 *
 * @param array<string,mixed> $args desk, language, tier, min_score, popup_allowed, status, days, limit
 * @return list<array<string,mixed>>
 */
function bd_importance_list(array $args=[]): array {
    bd_importance_install();
    global $wpdb;
    $table=bd_importance_table();
    $where=['p.ID IS NOT NULL'];
    $params=[];
    $desk=bd_importance_tag($args['desk']??'');
    if($desk!==''){ $where[]='i.desk=%s'; $params[]=$desk; }
    $language=bd_importance_tag($args['language']??'');
    if($language!==''){ $where[]='i.language=%s'; $params[]=$language; }
    $tier=strtolower(trim((string)($args['tier']??'')));
    if($tier!==''&&Model::validTier($tier)){ $where[]='i.tier=%s'; $params[]=$tier; }
    $minScore=Model::clampInt($args['min_score']??0,0,100,0);
    if($minScore>0){ $where[]='i.score>=%d'; $params[]=$minScore; }
    if(array_key_exists('popup_allowed',$args)){
        $where[]='i.popup_allowed=%d';
        $params[]=!empty($args['popup_allowed'])&&!in_array($args['popup_allowed'],['0','false',0,false],true)?1:0;
    }
    $status=trim((string)($args['status']??''));
    if($status!==''){ $where[]='p.post_status=%s'; $params[]=$status; }
    else { $where[]="p.post_status NOT IN ('trash','auto-draft','inherit')"; }
    $days=Model::clampInt($args['days']??0,0,365,0);
    if($days>0){
        $where[]='i.updated_at>=%s';
        $params[]=gmdate('Y-m-d H:i:s',time()-$days*86400);
    }
    $limit=Model::clampInt($args['limit']??20,1,100,20);
    $sql="SELECT i.*, p.post_title, p.post_status, p.post_name
          FROM $table i
          INNER JOIN {$wpdb->posts} p ON p.ID=i.story_id
          WHERE ".implode(' AND ',$where)."
          ORDER BY i.score DESC, i.homepage_weight DESC, i.updated_at DESC
          LIMIT %d";
    $params[]=$limit;
    $rows=$wpdb->get_results($wpdb->prepare($sql,...$params),ARRAY_A);
    $out=[];
    foreach((array)$rows as $row){
        $rec=bd_importance_row_to_record($row);
        $rec['title']=(string)($row['post_title']??'');
        $rec['status']=(string)($row['post_status']??'');
        $rec['slug']=(string)($row['post_name']??'');
        $rec['url']=function_exists('bd_story_url')?bd_story_url($rec['story_id']):(string)get_permalink($rec['story_id']);
        $out[]=$rec;
    }
    return $out;
}

/**
 * Should this story be allowed to show a news popup now?
 * Reads the record and applies the bd_importance_should_popup filter.
 */
function bd_importance_should_popup(int $story_id): bool {
    $rec=bd_importance_get($story_id);
    $status=(string)(get_post_status($story_id)?:'');
    $allowed=Model::shouldPopup($rec,$status,bd_importance_now());
    return (bool)apply_filters('bd_importance_should_popup',$allowed,$story_id,$rec);
}

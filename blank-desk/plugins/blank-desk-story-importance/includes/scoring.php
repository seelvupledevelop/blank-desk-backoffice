<?php
/**
 * Automatic rewrite and rule-based scoring for Story Importance.
 *
 * Scoring runs after a desk/language variant is rewritten (create-draft) or
 * rephrased into a new revision (propose-revision). The rule engine always
 * gives a complete score, so scoring works with the external model key down.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

use EclecticEdition\BlankDesk\StoryImportance\Model;
use EclecticEdition\BlankDesk\StoryImportance\ScoreEngine;

/** Allowed category for a story from its section metadata, with a safe fallback. */
function bd_importance_category_for_story(int $story_id, array $record=[]): string {
    $raw = (string)get_post_meta($story_id,'bd_primary_section',true);
    if($raw==='') $raw = (string)get_post_meta($story_id,'bd_section',true);
    $category = Model::normalizeCategory($raw);
    if($category===null && !empty($record['category'])){
        $category = Model::normalizeCategory((string)$record['category']);
    }
    if($category!==null) return $category;
    $edition = strtolower((string)get_post_meta($story_id,'bd_edition',true));
    return $edition==='global' ? 'world' : 'publicLife';
}

/** Number of independent sources recorded for a story. */
function bd_importance_independent_sources(int $story_id): int {
    $explicit = get_post_meta($story_id,'bd_independent_sources',true);
    if(is_numeric($explicit)) return max(0,(int)$explicit);
    $sources = get_post_meta($story_id,'bd_sources',true);
    if(!is_array($sources)) return 0;
    $seen = [];
    foreach($sources as $src){
        if(is_array($src)){
            $key = trim((string)($src['url'] ?? $src['name'] ?? $src['publisher'] ?? ''));
        } else {
            $key = trim((string)$src);
        }
        if($key!=='') $seen[$key] = true;
    }
    return count($seen);
}

/** Reasons from active pins and the current importance record. */
function bd_importance_reasons_for_story(int $story_id, array $record=[]): array {
    $reasons = array_values(array_map('strval',(array)($record['reasons'] ?? [])));
    if(function_exists('bd_pin_table')){
        global $wpdb;
        $table = bd_pin_table();
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT reason FROM {$table} WHERE story_id=%d AND active=1 AND expires_at>%s",
            $story_id, bd_importance_now()
        ));
        if(is_array($rows)){
            foreach($rows as $reason) $reasons[] = (string)$reason;
        }
    }
    return array_values(array_unique($reasons));
}

/** Build the pure score input for one story. */
function bd_importance_rule_input_for_story(int $story_id, array $opts=[]): array {
    if($story_id<1 || !get_post($story_id)) return [];
    $existing = bd_importance_get($story_id);
    $edition = strtolower((string)get_post_meta($story_id,'bd_edition',true));
    $desk = strtolower(trim((string)($opts['desk'] ?? '')));
    $scope = array_key_exists('scope',$opts) ? (string)$opts['scope'] : ScoreEngine::scopeFor($edition,$desk);
    if(!Model::validScope($scope)){
        $scope = ScoreEngine::scopeFor($edition,$desk);
    }
    $category = array_key_exists('category',$opts)
        ? Model::normalizeCategory($opts['category'])
        : null;
    if($category===null) $category = bd_importance_category_for_story($story_id,$existing);
    $now = isset($opts['now']) && is_numeric($opts['now']) ? (int)$opts['now'] : time();
    $stamp = (int)get_post_time('U',true,$story_id);
    if($stamp<=0) $stamp = (int)get_post_modified_time('U',true,$story_id);
    $age = $stamp>0 ? max(0.0,($now-$stamp)/3600) : null;
    $sources = array_key_exists('independent_sources',$opts)
        ? max(0,(int)$opts['independent_sources'])
        : bd_importance_independent_sources($story_id);
    $reasons = array_key_exists('reasons',$opts) && is_array($opts['reasons'])
        ? $opts['reasons']
        : bd_importance_reasons_for_story($story_id,$existing);
    $editorBoost = array_key_exists('editor_boost',$opts)
        ? max(0,min(20,(int)$opts['editor_boost']))
        : 0;
    return [
        'scope' => $scope,
        'category' => $category,
        'section' => (string)get_post_meta($story_id,'bd_primary_section',true),
        'age_hours' => $age,
        'independent_sources' => $sources,
        'reasons' => $reasons,
        'editor_boost' => $editorBoost,
    ];
}

/**
 * Score one rewritten/republished story with deterministic rules and save it.
 * Automatic and AI writes skip an editor-locked record.
 *
 * @return array<string,mixed>|WP_Error
 */
function bd_importance_auto_score_story(int $story_id, array $opts=[]): array|WP_Error {
    if($story_id<1 || !get_post($story_id)){
        return new WP_Error('bd_importance_no_story','Story not found',['status'=>404]);
    }
    $source = Model::normalizeSource((string)($opts['source'] ?? 'automatic'), 0);
    if($source===null){
        return new WP_Error('bd_importance_invalid_source','source must be automatic, ai or editor',['status'=>400]);
    }
    $existing = bd_importance_get($story_id);
    if(!Model::allowsSource($existing,$source)){
        return new WP_Error('bd_importance_locked','Story importance is locked by an editor',['status'=>409]);
    }
    $input = bd_importance_rule_input_for_story($story_id,$opts);
    if($input===[]){
        return new WP_Error('bd_importance_no_story','Story not found',['status'=>404]);
    }
    try {
        $scored = ScoreEngine::score($input, isset($opts['now']) && is_numeric($opts['now']) ? (int)$opts['now'] : time());
    } catch(\InvalidArgumentException $e){
        return new WP_Error('bd_importance_'.$e->getMessage(),'Invalid story metadata: '.$e->getMessage(),['status'=>400]);
    }
    $revision = array_key_exists('scored_revision',$opts) && is_numeric($opts['scored_revision'])
        ? (int)$opts['scored_revision']
        : (int)get_post_meta($story_id,'bd_revision',true);
    if($revision<0) $revision = 0;
    $payload = [
        'scope' => $scored['scope'],
        'category' => $scored['category'],
        'category_score' => $scored['category_score'],
        'overall_score' => $scored['overall_score'],
        'score' => $scored['overall_score'],
        'probability_weight' => $scored['probability_weight'],
        'scored_revision' => $revision,
        'source' => $source,
        'tier' => $scored['tier'],
    ];
    return bd_importance_set($story_id,$payload,0,$source);
}

/**
 * Save an AI suggestion with source=ai. Missing score fields fall back to the
 * deterministic rule engine, so this also works with the model key down.
 *
 * @param array<string,mixed> $suggestion
 * @return array<string,mixed>|WP_Error
 */
function bd_importance_apply_ai_suggestion(int $story_id, array $suggestion, array $opts=[]): array|WP_Error {
    if($story_id<1 || !get_post($story_id)){
        return new WP_Error('bd_importance_no_story','Story not found',['status'=>404]);
    }
    $existing = bd_importance_get($story_id);
    if(Model::isEditorLocked($existing)){
        return new WP_Error('bd_importance_locked','Story importance is locked by an editor',['status'=>409]);
    }
    $ruleOpts = $opts;
    foreach(['scope','category'] as $field){
        if(array_key_exists($field,$suggestion) && $suggestion[$field]!==''){
            $ruleOpts[$field] = $suggestion[$field];
        }
    }
    $input = bd_importance_rule_input_for_story($story_id,$ruleOpts);
    if($input===[]){
        return new WP_Error('bd_importance_no_story','Story not found',['status'=>404]);
    }
    try {
        $rule = ScoreEngine::score($input, isset($opts['now']) && is_numeric($opts['now']) ? (int)$opts['now'] : time());
    } catch(\InvalidArgumentException $e){
        return new WP_Error('bd_importance_'.$e->getMessage(),'Invalid story metadata: '.$e->getMessage(),['status'=>400]);
    }
    $payload = [
        'source' => 'ai',
        'scope' => $suggestion['scope'] ?? $rule['scope'],
        'category' => $suggestion['category'] ?? $rule['category'],
        'category_score' => $suggestion['category_score'] ?? $rule['category_score'],
        'overall_score' => $suggestion['overall_score'] ?? $suggestion['score'] ?? $rule['overall_score'],
        'probability_weight' => $suggestion['probability_weight'] ?? round(20 + (float)($suggestion['overall_score'] ?? $suggestion['score'] ?? $rule['overall_score']),2),
        'scored_revision' => $suggestion['scored_revision'] ?? (array_key_exists('scored_revision',$opts) ? $opts['scored_revision'] : (int)get_post_meta($story_id,'bd_revision',true)),
        'tier' => $suggestion['tier'] ?? $rule['tier'],
    ];
    $payload['score'] = $payload['overall_score'];
    return bd_importance_set($story_id,$payload,0,'ai');
}

/** Hook called after a rewrite creates or revises a desk/language variant. */
function bd_importance_after_rewrite(int $story_id, array $context=[]): array|WP_Error {
    return bd_importance_auto_score_story($story_id, array_merge(['source'=>'automatic','trigger'=>'rewrite'],$context));
}

/** Backfill old rows once after the schema adds the new importance fields. */
function bd_importance_backfill(bool $force=false): int {
    if(!$force && (string)get_option('bd_importance_backfill_version','')===Model::VERSION) return 0;
    global $wpdb;
    $table = bd_importance_table();
    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table));
    if($exists!==$table) return 0;
    $rows = $wpdb->get_results("SELECT * FROM {$table}", ARRAY_A) ?: [];
    $done = 0;
    foreach($rows as $row){
        $story_id = (int)($row['story_id'] ?? 0);
        if($story_id<1 || !get_post($story_id)) continue;
        $old = bd_importance_row_to_record($row);
        if(Model::isEditorLocked($old)){
            // Keep the editor's score, and fill only missing derived fields.
            $scope = Model::validScope((string)$old['scope'])
                ? strtolower((string)$old['scope'])
                : ScoreEngine::scopeFor((string)get_post_meta($story_id,'bd_edition',true));
            $category = Model::validCategory((string)$old['category'])
                ? (string)$old['category']
                : bd_importance_category_for_story($story_id,$old);
            $overall = (int)$old['overall_score'];
            if($overall<=0 && (int)$old['score']>0) $overall = (int)$old['score'];
            $input = [
                'scope'=>$scope,'category'=>$category,'overall_score'=>$overall,'score'=>$overall,
                'category_score'=>$old['category_score'],'probability_weight'=>$old['probability_weight'],
                'scored_revision'=>$old['scored_revision'],'source'=>'editor',
            ];
            $res = bd_importance_set($story_id,$input,0,'editor');
            if(!is_wp_error($res)) $done++;
            continue;
        }
        $res = bd_importance_auto_score_story($story_id,['source'=>'automatic','trigger'=>'backfill']);
        if(!is_wp_error($res)) $done++;
    }
    update_option('bd_importance_backfill_version',Model::VERSION,false);
    return $done;
}

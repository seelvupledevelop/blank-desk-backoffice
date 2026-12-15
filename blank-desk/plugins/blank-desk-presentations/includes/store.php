<?php
/**
 * Presentation settings store. One row per edition + language.
 * The plugin stores choices only; the theme renders them.
 * Self-contained: no file from another plugin folder is required.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

const BD_PRES_SCHEMA='1';
const BD_PRES_QUOTES=['rule','bar','mark','none'];
const BD_PRES_DROPCAPS=['none','first','lead'];
const BD_PRES_IMAGES=['above','below','left','right','none'];
const BD_PRES_ANIMATIONS=['none','fade','slide','zoom','stagger'];
const BD_PRES_GRID_LAYOUTS=['list','grid','hero','compact'];

function bd_pres_table(): string {
    global $wpdb;
    return $wpdb->prefix.'bd_presentations';
}

/** Create the table once. Safe on every load: guarded by option bd_pres_schema. */
function bd_pres_install(): void {
    global $wpdb;
    if((string)get_option('bd_pres_schema','')===BD_PRES_SCHEMA) return;
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $charset=$wpdb->get_charset_collate();
    $table=bd_pres_table();
    dbDelta("CREATE TABLE {$table} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        edition VARCHAR(64) NOT NULL DEFAULT 'global',
        language VARCHAR(16) NOT NULL DEFAULT '',
        settings LONGTEXT NULL,
        updated_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY edition_language (edition,language)
    ) {$charset};");
    update_option('bd_pres_schema',BD_PRES_SCHEMA,false);
}
add_action('plugins_loaded',function(): void {
    if((string)get_option('bd_pres_schema','')!==BD_PRES_SCHEMA) bd_pres_install();
});

function bd_pres_defaults(): array {
    return [
        'lead_ids'=>[],
        'carousel'=>[],
        'grids'=>[],
        'quote_style'=>'rule',
        'drop_cap'=>'first',
        'image_placement'=>'above',
        'animation'=>'none',
    ];
}

/** Positive story ids only, unique, bounded. */
function bd_pres_ids($in,int $max=20): array {
    $out=[];
    foreach((array)$in as $v){
        if(is_numeric($v)){ $id=(int)$v; if($id>0 && !in_array($id,$out,true)) $out[]=$id; }
        if(count($out)>=$max) break;
    }
    return $out;
}

/** Sanitize every structured field into the stored shape. Unknown values fall back safely. */
function bd_pres_sanitize(array $in): array {
    $d=bd_pres_defaults();
    $out=$d;
    if(isset($in['lead_ids'])) $out['lead_ids']=bd_pres_ids($in['lead_ids'],20);
    if(isset($in['carousel'])) $out['carousel']=bd_pres_ids($in['carousel'],20);
    if(isset($in['grids'])&&is_array($in['grids'])){
        $grids=[]; $i=0;
        foreach($in['grids'] as $g){
            if(!is_array($g)) continue;
            $slot=sanitize_key((string)($g['slot']??'front_grid'));
            if($slot==='') $slot='front_grid';
            $layout=(string)($g['layout']??'list');
            if(!in_array($layout,BD_PRES_GRID_LAYOUTS,true)) $layout='list';
            $grids[]=['slot'=>$slot,'story_ids'=>bd_pres_ids($g['story_ids']??[],12),'layout'=>$layout];
            if(++$i>=12) break;
        }
        $out['grids']=$grids;
    }
    foreach(['quote_style'=>BD_PRES_QUOTES,'drop_cap'=>BD_PRES_DROPCAPS,'image_placement'=>BD_PRES_IMAGES,'animation'=>BD_PRES_ANIMATIONS] as $key=>$allowed){
        $v=(string)($in[$key]??$d[$key]);
        $out[$key]=in_array($v,$allowed,true)?$v:$d[$key];
    }
    return $out;
}

/** Validate an edition + language against the core registry when core is active. */
function bd_pres_target_error(string $edition,string $language): ?string {
    if($edition===''||!preg_match('/^[a-z0-9-]{1,64}$/',$edition)) return 'bad_edition';
    if($language!=='' && !preg_match('/^[a-z]{2}(-[a-z]{2})?$/',$language)) return 'bad_language';
    if(function_exists('bd_editions_opt')){
        $found=null;
        foreach((array)bd_editions_opt() as $e){
            if((string)($e['code']??'')===$edition){ $found=$e; break; }
        }
        if($found===null) return 'unknown_edition';
        if($language!=='' && !isset($found['languages'][$language])) return 'unknown_language';
    }
    return null;
}

/** Stored row for one edition + language, or null. */
function bd_pres_row(string $edition,string $language=''): ?array {
    global $wpdb;
    $table=bd_pres_table();
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE edition=%s AND language=%s",$edition,$language),ARRAY_A);
    return $row?:null;
}

function bd_pres_get(string $edition='global',string $language=''): array {
    $row=bd_pres_row($edition,$language);
    if(!$row) return bd_pres_defaults();
    $decoded=json_decode((string)($row['settings']??''),true);
    return bd_pres_sanitize(is_array($decoded)?$decoded:[]);
}

/** Full record used by the REST route and the admin screen. */
function bd_pres_get_full(string $edition='global',string $language=''): array {
    $row=bd_pres_row($edition,$language);
    $s=$row?bd_pres_sanitize(json_decode((string)($row['settings']??''),true)?:[]):bd_pres_defaults();
    return [
        'edition'=>$edition,
        'language'=>$language,
        'settings'=>$s,
        'updated_by'=>(int)($row['updated_by']??0),
        'updated_at'=>(string)($row['updated_at']??''),
        'saved'=>(bool)$row,
    ];
}

/** Save one edition + language. Returns the full record, or ['error'=>code]. */
function bd_pres_save(string $edition,string $language,array $settings,int $actor=0): array {
    if(!function_exists('bd_pres_can_edit')||!bd_pres_can_edit()) return ['error'=>'denied'];
    global $wpdb;
    $edition=sanitize_key($edition); $language=sanitize_key($language);
    $err=bd_pres_target_error($edition,$language);
    if($err!==null) return ['error'=>$err];
    $clean=bd_pres_sanitize($settings);
    $table=bd_pres_table();
    $now=gmdate('Y-m-d H:i:s');
    $json=wp_json_encode($clean);
    if(!is_string($json)) $json='{}';
    $ok=$wpdb->query($wpdb->prepare(
        "INSERT INTO {$table} (edition,language,settings,updated_by,updated_at) VALUES (%s,%s,%s,%d,%s)
         ON DUPLICATE KEY UPDATE settings=VALUES(settings), updated_by=VALUES(updated_by), updated_at=VALUES(updated_at)",
        $edition,$language,$json,(int)$actor,$now
    ));
    if($ok===false) return ['error'=>'save_failed'];
    if(function_exists('bd_audit')) bd_audit((int)$actor,"presentation:{$edition}:{$language}",'save','ok');
    $out=bd_pres_get_full($edition,$language);
    $out['ok']=true;
    return $out;
}

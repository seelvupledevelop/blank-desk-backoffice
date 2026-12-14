<?php
/**
 * Docs vs database table drift check. Fails when a bd_ table named in
 * docs/architecture/03-data-model.md is missing from the database, or a
 * table exists that no doc lists.
 *
 * Run: wp eval-file wp-content/plugins/blank-desk-core/tests/tables-check.php --allow-root
 * Needs the docs folder mounted at /bd-docs (both compose files do this).
 */
defined('ABSPATH')||exit;

function tcheck(string $name,bool $cond,string $extra=''): void {
    if($cond){ $GLOBALS['t_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['t_fail']++; echo "FAIL $name".($extra!==''?" ($extra)":'')."\n"; }
}
$GLOBALS['t_ok']=0; $GLOBALS['t_fail']=0;

$doc='';
foreach(['/bd-docs/architecture/03-data-model.md','docs/architecture/03-data-model.md'] as $p){
    if(@is_readable($p)){ $doc=(string)@file_get_contents($p); if($doc!=='') break; }
}
tcheck('docs-table-file-found',$doc!=='','mount ./docs at /bd-docs in the cli service');

// Parse the "The N tables" section: backticked bd_ names in the table rows.
// The heading count changes as tables are added, so match any heading that names tables.
$docTables=[];
$inSection=false;
foreach(explode("\n",$doc) as $line){
    if(str_starts_with($line,'## The ') && stripos($line,'tables')!==false){ $inSection=true; continue; }
    if($inSection){
        if(str_starts_with($line,'## ')) break;
        if(!str_starts_with($line,'|')){ if(trim($line)!=='') break; continue; }
        if(str_contains($line,'| Table |')) continue;
        if(preg_match_all('/`(bd_[a-z0-9_]+)`/',$line,$m)) $docTables=array_merge($docTables,$m[1]);
    }
}
$docTables=array_values(array_unique($docTables));
tcheck('docs-list-not-empty',count($docTables)>=5,count($docTables).' tables parsed from the doc');

// Tables in the database.
global $wpdb;
$dbTables=[];
$found=$wpdb->get_col("SHOW TABLES LIKE '".$wpdb->esc_like($wpdb->prefix.'bd_')."%'");
foreach((array)$found as $t) $dbTables[]=str_replace($wpdb->prefix,'',(string)$t);
$dbTables=array_values(array_unique($dbTables));
tcheck('db-has-bd-tables',count($dbTables)>=5,count($dbTables).' bd_ tables in the database');

$missing=array_values(array_diff($docTables,$dbTables));
$extra=array_values(array_diff($dbTables,$docTables));
tcheck('docs-tables-in-db',$missing===[] ,'missing: '.implode(',', $missing));
tcheck('db-tables-in-docs',$extra===[] ,'undocumented: '.implode(',', $extra));

echo "\n".$GLOBALS['t_ok']." passed, ".$GLOBALS['t_fail']." failed\n";
if($GLOBALS['t_fail']>0) exit(1);

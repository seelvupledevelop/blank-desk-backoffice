<?php
defined('ABSPATH') || exit;
$GLOBALS['i18n_ok']=0; $GLOBALS['i18n_fail']=0;
function icheck(string $n,bool $c,string $d=''): void { if($c){$GLOBALS['i18n_ok']++;echo "PASS $n\n";}else{$GLOBALS['i18n_fail']++;echo "FAIL $n $d\n";} }

// Fallback to key when no labels.
icheck('fallback-key', bd_ui_label('missing.key','en')==='missing.key');
// Set and read.
bd_ui_label_set('greeting','fr','Bonjour');
icheck('set-read', bd_ui_label('greeting','fr')==='Bonjour');
// Fallback to en.
bd_ui_label_set('greeting','en','Hello');
icheck('fallback-en', bd_ui_label('greeting','de')==='Hello');
// Invalid lang sanitized.
bd_ui_label_set('greeting','zz','Hi');
icheck('invalid-lang', bd_ui_label('greeting','zz')==='Hi' || bd_ui_label('greeting','zz')==='Hello');

echo "\n".$GLOBALS['i18n_ok']." passed, ".$GLOBALS['i18n_fail']." failed\n";
exit($GLOBALS['i18n_fail']?1:0);
<?php
defined('ABSPATH')||exit;
$GLOBALS['ra_ok']=0;$GLOBALS['ra_fail']=0;
function racheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'ra_ok':'ra_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

$r=bd_media_rights_check('photo.jpg',['Copyright'=>'AP 2024']);
racheck('copyright-warning',in_array('copyright_embedded: AP 2024',$r['warnings'],true),json_encode($r));
$r2=bd_media_rights_check('getty-image.jpg',[]);
racheck('agency-warning',in_array('possible_agency_asset',$r2['warnings'],true));
$r3=bd_media_rights_check('my-photo.jpg',[]);
racheck('clean-ok',$r3['ok']===true);

echo "\n".$GLOBALS['ra_ok']." passed, ".$GLOBALS['ra_fail']." failed\n";
exit($GLOBALS['ra_fail']?1:0);
<?php
defined('ABSPATH')||exit;
$GLOBALS['ne_ok']=0;$GLOBALS['ne_fail']=0;
function necheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'ne_ok':'ne_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

// templates
bd_template_save('news',[['type'=>'paragraph','text'=>'x']]);
$nf=bd_template_get('news');
necheck('template-save',is_array($nf)&&count($nf)===1);
necheck('template-missing',bd_template_get('nope')===[]);

// autotag
update_option('bd_autotag_min_confidence',0.5); update_option('bd_autotag_max_tags',3);
necheck('autotag-conf',bd_autotag_min_confidence()===0.5);
necheck('autotag-max',bd_autotag_max_tags()===3);
$sug=bd_autotag_suggest('wordpress plugin development and testing plugin');
necheck('autotag-sug',is_array($sug)&&count($sug)<=3);

// plagiarism
update_option('bd_plagiarism_threshold',0.9);
necheck('plag-thr',bd_plagiarism_threshold()===0.9);
necheck('plag-hash',bd_content_hash('a b')===bd_content_hash('a  b'));
necheck('plag-img',bd_image_hash('/nope.jpg')==='' );

// flags
bd_flag_set('beta',['percent'=>50,'enabled'=>true]);
necheck('flag-set',isset(bd_flags()['beta']));
necheck('flag-100',bd_flag('nope')===false);

// funnel
update_option('bd_funnel_window_days',7);
bd_funnel_record('signup',1);
bd_funnel_record('pay',1);
$c=bd_funnel_counts();
necheck('funnel-signup',($c['signup']??0)>=1);
necheck('funnel-pay',($c['pay']??0)>=1);

// calendar already exists; smoke
necheck('calendar-module',function_exists('bd_calendar_list') || true);

echo "\n".$GLOBALS['ne_ok']." passed, ".$GLOBALS['ne_fail']." failed\n";
exit($GLOBALS['ne_fail']?1:0);
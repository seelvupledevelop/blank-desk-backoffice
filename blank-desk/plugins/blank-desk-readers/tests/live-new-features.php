<?php
defined('ABSPATH')||exit;
$GLOBALS['nf_ok']=0;$GLOBALS['nf_fail']=0;
function nfcheck(string $n,bool $c,string $d=''):void{$GLOBALS[$c?'nf_ok':'nf_fail']++;echo ($c?'PASS':'FAIL').' '.$n.($d!==''?' - '.$d:'')."\n";}

// winback
update_option('bd_winback_inactive_days',10); update_option('bd_winback_max_sends',2);
nfcheck('winback-days',bd_winback_inactive_days()===10);
nfcheck('winback-max',bd_winback_max_sends()===2);
nfcheck('winback-candidates',is_array(bd_winback_candidates(5)));

// coupons
bd_coupon_create('SAVE10',10,0,5,10);
nfcheck('coupon-valid',bd_coupon_valid('SAVE10'));
nfcheck('coupon-apply',bd_coupon_apply('SAVE10',100.0)===90.0);
nfcheck('coupon-redeem',bd_coupon_redeem('SAVE10'));
nfcheck('coupon-bad',!bd_coupon_valid('NOPE'));

// personal
update_option('bd_personal_items',7);
nfcheck('personal-items',bd_personal_items()===7);
nfcheck('personal-feed',is_array(bd_personal_feed(0)));

// reco
update_option('bd_reco_min_reads',2); update_option('bd_reco_max_items',4);
nfcheck('reco-min',bd_reco_min_reads()===2);
nfcheck('reco-max',bd_reco_max_items()===4);

// digest
update_option('bd_digest_frequency','daily'); update_option('bd_digest_max_items',5);
nfcheck('digest-freq',bd_digest_frequency()==='daily');
nfcheck('digest-max',bd_digest_max_items()===5);

// churn
update_option('bd_churn_threshold',0.5); update_option('bd_churn_lookback_days',14);
nfcheck('churn-thr',bd_churn_threshold()===0.5);
nfcheck('churn-look',bd_churn_lookback()===14);
nfcheck('churn-score',is_float(bd_churn_score(0)));
nfcheck('churn-risk',is_array(bd_churn_at_risk(5)));

// sendtime
update_option('bd_sendtime_default_hour',9); update_option('bd_sendtime_min_opens',3);
nfcheck('sendtime-hour',bd_sendtime_default_hour()===9);
nfcheck('sendtime-min',bd_sendtime_min_opens()===3);
bd_sendtime_set(7,14);
nfcheck('sendtime-set',bd_sendtime_best_hour(7)===14);

// first-click-free already covered elsewhere; quick check, then restore the prior values
$oldFcf=get_option('bd_fcf_enabled',null); $oldFcfCount=get_option('bd_fcf_count',null);
update_option('bd_fcf_enabled',true); update_option('bd_fcf_count',4);
nfcheck('fcf-enabled',bd_fcf_enabled());
nfcheck('fcf-count',bd_fcf_count()===4);
if($oldFcf===null) delete_option('bd_fcf_enabled'); else update_option('bd_fcf_enabled',$oldFcf);
if($oldFcfCount===null) delete_option('bd_fcf_count'); else update_option('bd_fcf_count',$oldFcfCount);

echo "\n".$GLOBALS['nf_ok']." passed, ".$GLOBALS['nf_fail']." failed\n";
exit($GLOBALS['nf_fail']?1:0);
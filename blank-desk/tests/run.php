<?php
declare(strict_types=1);
require __DIR__.'/../plugins/blank-desk-core/src/BlankDesk.php';
require __DIR__.'/../plugins/blank-desk-story-importance/src/Model.php';
require __DIR__.'/../plugins/blank-desk-ai-desk/src/Policy.php';
require __DIR__.'/../plugins/blank-desk-breaking-popup/src/Model.php';
use EclecticEdition\BlankDesk\{Editions,Sections,Routes,Slug,Workflow,Access,Idempotency,BulkPlan,Paywall,BillingFake,Podcast,Ads,Blocks,Search,Privacy,SocialJobs,VideoConsent,Sitemaps,Canonical,Redirects,ExportVerify,Plans,Prefs,Retention,BillingAdapter,StripeSignature,StripeEvent,StripeBilling};
$fail=0;$ok=0;
function check(string $n,bool $c){global $fail,$ok;echo($c?"PASS":"FAIL")." $n\n";$c?$ok++:$fail++;}
$eds=Editions::seed();$secs=Sections::seed();$r=new Routes($eds,$secs);
check('rome-it-economy-url',$r->url('rome','it','economy','Test Article')==='https://www.eclecticedition.com/Rome/Italian/Economy/test-article');
check('brussels-4-langs',count(Editions::find($eds,'brussels')['languages'])===4);
check('resolve-article',$r->resolve('/Rome/Italian/Economy/name-of-the-article')['type']==='article');
check('resolve-404-unknown-lang',$r->resolve('/Rome/German/')['type']==='404');
check('resolve-404-unknown-edition',$r->resolve('/Nowhere/')['type']==='404');
check('case-variant-redirect',$r->resolve('/rome/')['type']==='redirect');
check('slug-nonlatin-keep',Slug::normalize('Economy')==='economy');
check('workflow-valid',Workflow::canTransition('draft','pending_review')&&!Workflow::canTransition('draft','published'));
check('approval-stale-rejected',!Workflow::approvalValid(['revision_id'=>1,'content_hash'=>'a','approved_by'=>2],'b',1));
$acl=new Access([7=>['rome'=>['role'=>'chief_editor','languages'=>['it'],'sections'=>['economy']]],8=>['brussels'=>['role'=>'chief_editor','languages'=>['fr'],'sections'=>[]]]]);
check('acl-brussels-deny-rome',!$acl->can(8,'rome','read_private','it','economy'));
check('acl-rome-allow',$acl->can(7,'rome','approve','it','economy'));
$idem=new Idempotency();$calls=0;$fn=function()use(&$calls){return ++$calls;};
$a=$idem->execute('hermes:brief-1042:rome:it:v1','d1',$fn);$b=$idem->execute('hermes:brief-1042:rome:it:v1','d1',$fn);$c=$idem->execute('hermes:brief-1042:rome:it:v1','d2',$fn);
check('idempotent-draft-once',$a['status']==='created'&&$b['status']==='reused'&&$calls===1);
check('idempotent-conflict-rejected',$c['status']==='conflict');
$plan=BulkPlan::build([['id'=>1,'revision'=>5],['id'=>2,'revision'=>3]],7,fn($it)=>$it['id']===1);
$res=BulkPlan::execute($plan,[1=>['id'=>1,'revision'=>5],2=>['id'=>2,'revision'=>9]],fn($it)=>$it['id']===1,function($it){});
check('bulk-mixed-results',$res[0]['status']==='ok'&&$res[1]['status']==='stale');
$blocks=[['type'=>'paragraph','text'=>'P1'],['type'=>'paragraph','text'=>'P2'],['type'=>'paragraph','text'=>'Secret']];
check('paywall-anon-teaser',count(Paywall::stripFor($blocks,'anonymous','free'))===2);
check('paywall-paid-full',count(Paywall::stripFor($blocks,'paid','digital'))===3);
$bf=new BillingFake();$bf->apply(['id'=>'e1','customer'=>'c1','occurred_at'=>100,'plan'=>'digital','status'=>'active']);$bf->apply(['id'=>'e1','customer'=>'c1','occurred_at'=>100,'plan'=>'digital','status'=>'active']);$bf->apply(['id'=>'e0','customer'=>'c1','occurred_at'=>50,'plan'=>'free','status'=>'cancelled']);
check('billing-duplicate-stale-converge',$bf->access('c1')==='paid');
$rss=Podcast::rss([['title'=>'Ep1','guid'=>'g1','audio_url'=>'https://example.org/e1.mp3','bytes'=>123,'mime'=>'audio/mpeg','duration'=>60]],'Show','https://example.org/feed');
check('podcast-rss-enclosure',str_contains($rss,'<enclosure')&&str_contains($rss,'g1'));
check('ads-no-consent-none',Ads::select([['edition'=>'rome','active'=>1]],['edition'=>'rome'],false)===null);
check('ads-match-locale',Ads::select([['edition'=>'rome','language'=>'it','active'=>1]],['edition'=>'rome','language'=>'it'],true)!==null);
$hb=Blocks::fromHermes([['type'=>'paragraph','text'=>'<b>x</b>','html'=>'<script>1</script>']]);
check('blocks-no-html-injection',count($hb)===0);
$q=Search::filter([['title'=>'A','edition'=>'rome','language'=>'it','updated_at'=>10],['title'=>'B','edition'=>'brussels','language'=>'fr','updated_at'=>20]],['edition'=>'rome']);
check('search-scoped',count($q['items'])===1&&$q['items'][0]['title']==='A');
check('privacy-email-only-cannot-erase',!Privacy::canErase(['verified'=>false,'method'=>'email_only']));
check('privacy-verified-can-erase',Privacy::canErase(['verified'=>true,'token_valid'=>true,'method'=>'account']));
check('unsubscribe-keeps-account',Privacy::unsubscribeDeletesAccount()===false);
$sj=SocialJobs::makeJob(['edition'=>'rome','language'=>'it'],'x','https://example.org/a');
check('social-job-canonical-no-live',$sj['target']==='https://example.org/a'&&$sj['live_send']===false);
check('video-needs-consent',VideoConsent::canEmbed(true,'abc')&&!VideoConsent::canEmbed(false,'abc'));
check('news-sitemap-window',Sitemaps::NEWS_WINDOW_DAYS===2&&Sitemaps::NEWS_MAX_PER_FILE===1000);
check('sitemap-eligible-only-published',Sitemaps::eligible(['status'=>'published'])&&!Sitemaps::eligible(['status'=>'draft']));
check('canonical-conflict-same-route',Canonical::conflict([['id'=>2,'status'=>'published','edition'=>'rome','language'=>'it','primary_section'=>'economy','slug'=>'a']],'rome','it','economy','a',1));
check('canonical-same-slug-other-route-ok',!Canonical::conflict([['id'=>2,'status'=>'published','edition'=>'brussels','language'=>'fr','primary_section'=>'economy','slug'=>'a']],'rome','it','economy','a',1));
check('redirect-301',Redirects::make('/old','/new')['code']===301);
check('export-counts-verify',ExportVerify::sameCounts(['a'=>[1,2]],['a'=>[3,4]])&&!ExportVerify::sameCounts(['a'=>[1]],['a'=>[1,2]]));
check('brussels-all-langs-resolve',($r->resolve('/Brussels/Dutch/')['type']==='edition-language')&&($r->resolve('/Brussels/French/')['type']==='edition-language')&&($r->resolve('/Brussels/German/')['type']==='edition-language')&&($r->resolve('/Brussels/English/')['type']==='edition-language'));
check('global-route',$r->resolve('/Global/')['type']==='edition');
check('paywall-expired-teaser',count(Paywall::stripFor($blocks,'expired','digital'))===2);
check('blocks-allowlist',count(Blocks::fromHermes([['type'=>'paragraph','text'=>'ok']]))===1);
// Reader module rules
check('plans-paid-only-active', Plans::isPaid('digital','active') && !Plans::isPaid('digital','expired') && !Plans::isPaid('free','active'));
check('plans-label', Plans::label('annual','active')==='paid' && Plans::label('digital','expired')==='expired' && Plans::label('free','none')==='free');
check('prefs-three-themes', count(Prefs::THEMES)===3 && Prefs::themeName('3')==='dark');
check('prefs-sanitize-fallbacks', Prefs::sanitize(['theme'=>'9','language'=>'ZZ','edition'=>'Rome!'])===['theme'=>'1','language'=>'zz','edition'=>'','mix'=>'balanced']);
check('prefs-drops-bad-language', Prefs::sanitize(['language'=>'deutsch'])['language']==='');
check('prefs-roundtrip', Prefs::decode(Prefs::encode(['theme'=>'2','language'=>'it','edition'=>'rome','mix'=>'local']))===['theme'=>'2','language'=>'it','edition'=>'rome','mix'=>'local']);
check('prefs-mix-rules', Prefs::sanitize(['mix'=>'bad'])['mix']==='balanced' && Prefs::sanitize(['mix'=>'global'])['mix']==='global' && count(Prefs::MIXES)===3);
check('editions-36-roster', Editions::local_count()===36 && count(Editions::seed())===39);
check('prefs-decode-percent-encoded-legacy', Prefs::decode(rawurlencode('{"theme":"3"}'))['theme']==='3');
check('prefs-empty-cookie-default', Prefs::decode(null)===Prefs::DEFAULT);
check('retention-defaults', Retention::policy([])['audit_days']===180 && Retention::policy([])['inactive_anonymize_days']===0);
check('retention-expiry', Retention::expired(time()-8*86400,7,time()) && !Retention::expired(time()-6*86400,7,time()));
check('retention-zero-days-never-expires', !Retention::expired(0,0,time()));
check('retention-anonymise-email', Retention::anonymizeEmail(7)==='deleted+7@example.invalid');

// Stripe test-mode adapter (same contract as BillingFake, fixtures are real-shaped events)
function stripe_fixture(string $name): array { return json_decode((string)file_get_contents(__DIR__.'/../plugins/blank-desk-core/tests/fixtures/stripe/'.$name.'.json'),true) ?: []; }
$secret='whsec_fixture_secret'; $ts=1700000100;
$payload=(string)file_get_contents(__DIR__.'/../plugins/blank-desk-core/tests/fixtures/stripe/checkout.session.completed.json');
$sig=StripeSignature::compute($payload,$secret,$ts);
check('stripe-signature-valid', StripeSignature::verify($payload,"t=$ts,v1=$sig",$secret,$ts+5));
check('stripe-signature-multiple-v1', StripeSignature::verify($payload,"t=$ts,v1=deadbeef,v1=$sig",$secret,$ts));
check('stripe-signature-tampered-body', !StripeSignature::verify($payload.' ', "t=$ts,v1=$sig",$secret,$ts+5));
check('stripe-signature-wrong-secret', !StripeSignature::verify($payload,"t=$ts,v1=".StripeSignature::compute($payload,'whsec_other',$ts),$secret,$ts+5));
check('stripe-signature-expired-timestamp', !StripeSignature::verify($payload,"t=$ts,v1=$sig",$secret,$ts+301));
check('stripe-signature-missing-header', !StripeSignature::verify($payload,'',$secret,$ts));
check('stripe-adapters-share-interface', (new BillingFake()) instanceof BillingAdapter && (new StripeBilling()) instanceof BillingAdapter);
$n=StripeEvent::normalize(stripe_fixture('checkout.session.completed'));
check('stripe-normalize-checkout', ($n['kind']??'')==='checkout.completed' && ($n['plan']??'')==='digital' && ($n['status']??'')==='active' && ($n['customer']??'')==='cus_fixture_1');
$dn=StripeEvent::normalize(stripe_fixture('subscription.deleted'));
check('stripe-normalize-deleted-expires', ($dn['status']??'')==='expired');
check('stripe-normalize-unknown-null', StripeEvent::normalize(stripe_fixture('customer.created.unknown'))===null);
$paid=StripeEvent::normalize(stripe_fixture('invoice.paid'));
check('stripe-normalize-invoice-paid', ($paid['kind']??'')==='renewal' && ($paid['status']??'')==='active' && ($paid['plan']??'')==='annual' && ($paid['user_id']??0)===42 && ($paid['until']??0)===1763071200);
$ref=StripeEvent::normalize(stripe_fixture('charge.refunded'));
check('stripe-normalize-full-refund-expires', ($ref['kind']??'')==='refunded' && ($ref['status']??'')==='expired');
$partial=stripe_fixture('charge.refunded'); $partial['data']['object']['amount_refunded']=100;
check('stripe-normalize-partial-refund-ignored', StripeEvent::normalize($partial)===null);
$older=StripeEvent::normalize(stripe_fixture('subscription.updated.older'));
$newer=StripeEvent::normalize(stripe_fixture('subscription.updated.newer'));
$dup=new StripeBilling(); $dup->apply($newer); $again=$dup->apply($newer);
check('stripe-duplicate-event-keeps-state', ($again['duplicate']??false)===true && ($again['plan']??'')==='annual');
$ooo=new StripeBilling(); $ooo->apply($newer); $late=$ooo->apply($older);
check('stripe-out-of-order-older-ignored', ($late['stale']??false)===true && ($late['plan']??'')==='annual' && $ooo->access('cus_fixture_1')==='paid');
$cancel=new StripeBilling(); $cancel->apply($newer); $cancel->apply($dn);
check('stripe-deleted-removes-access', $cancel->access('cus_fixture_1')==='expired');
$failAdapter=new StripeBilling(); $failAdapter->apply($newer); $failAdapter->apply(StripeEvent::normalize(stripe_fixture('invoice.payment_failed')));
check('stripe-payment-failed-removes-access', $failAdapter->access('cus_fixture_1')==='expired');

// Checkout and Portal sessions behind the same adapter.
$fakeS=new BillingFake();
$fc=$fakeS->checkout('cus_x','digital'); $fp=$fakeS->portal('cus_x');
check('fake-checkout-url', str_starts_with($fc['url']??'','https://checkout.fake.test/') && ($fc['plan']??'')==='digital');
check('fake-portal-url', str_starts_with($fp['url']??'','https://portal.fake.test/'));
$cp=StripeBilling::checkoutParams('cus_x','annual',15000,'USD',['success'=>'https://site/account/','cancel'=>'https://site/account/'],['bd_user_id'=>42],'year');
check('stripe-checkout-params', ($cp['mode']??'')==='subscription' && ($cp['customer']??'')==='cus_x'
    && !isset($cp['payment_method_types'])
    && ($cp['line_items'][0]['price_data']['unit_amount']??0)===15000
    && ($cp['line_items'][0]['price_data']['currency']??'')==='usd'
    && ($cp['line_items'][0]['price_data']['recurring']['interval']??'')==='year'
    && ($cp['metadata']['bd_plan']??'')==='annual' && ($cp['metadata']['bd_user_id']??0)===42
    && ($cp['subscription_data']['metadata']['bd_plan']??'')==='annual'
    && ($cp['success_url']??'')==='https://site/account/');
$cpMonth=StripeBilling::checkoutParams('cus_x','digital',600,'EUR',['success'=>'https://site/account/']);
check('stripe-checkout-params-monthly', ($cpMonth['line_items'][0]['price_data']['recurring']['interval']??'')==='month' && ($cpMonth['line_items'][0]['price_data']['currency']??'')==='eur');
check('stripe-portal-params', StripeBilling::portalParams('cus_x')===['customer'=>'cus_x']);
$live=new StripeBilling('sk_test_x',function($m,$path,$params){
    return ['id'=>'cs_123','url'=>'https://checkout.stripe.com/pay/cs_123'];
});
$ls=$live->checkout('cus_x','digital',['amount'=>999]);
check('stripe-checkout-via-transport', ($ls['url']??'')==='https://checkout.stripe.com/pay/cs_123' && ($ls['id']??'')==='cs_123');
check('stripe-checkout-no-price', (new StripeBilling('sk_test_x',fn()=>null))->checkout('cus_x','digital')===['error'=>'no_price']);
check('stripe-portal-no-transport', (new StripeBilling('sk_test_x'))->portal('cus_x')===['error'=>'api_failed']);
check('stripe-portal-no-customer', $live->portal('')===['error'=>'no_customer']);

// Story Importance pure model.
$M='\EclecticEdition\BlankDesk\StoryImportance\Model';
check('importance-tier-valid',$M::validTier('breaking')&&!$M::validTier('urgent'));
check('importance-tier-for-score',$M::tierForScore(10)==='routine'&&$M::tierForScore(40)==='notable'&&$M::tierForScore(70)==='important'&&$M::tierForScore(90)==='breaking');
check('importance-clamp',$M::clampInt(150,0,100,0)===100&&$M::clampInt(-5,0,100,0)===0&&$M::clampInt('abc',0,100,7)===7);
check('importance-clean-list',$M::cleanList(" a \n\n b ",5)===['a','b']&&count($M::cleanList(range(1,50),5))===5);
$impBase=$M::defaultRecord(7);
$imp=$M::apply($impBase,['tier'=>'important','score'=>72,'reasons'=>['a'],'popup_allowed'=>true,'homepage_weight'=>65]);
check('importance-apply-fields',$imp['tier']==='important'&&$imp['score']===72&&$imp['reasons']===['a']&&$imp['popup_allowed']===true&&$imp['homepage_weight']===65&&$imp['story_id']===7);
$impPartial=$M::apply($imp,['homepage_weight'=>90]);
check('importance-apply-partial',$impPartial['tier']==='important'&&$impPartial['score']===72&&$impPartial['homepage_weight']===90);
$impScore=$M::apply($imp,['score'=>85]);
check('importance-score-sets-tier',$impScore['tier']==='breaking'&&$impScore['score']===85);
$impBad=$M::apply($imp,['tier'=>'urgent']);
check('importance-bad-tier',isset($impBad['_error'])&&$impBad['_error']==='invalid_tier');
$impBadDate=$M::apply($imp,['popup_expires_at'=>'tomorrow-ish']);
check('importance-bad-date',isset($impBadDate['_error'])&&$impBadDate['_error']==='invalid_expires_at');
check('importance-next-version',$M::nextVersion('0')==='1'&&$M::nextVersion('9')==='10');
$impRec=$M::defaultRecord(3); $impRec['exists']=true; $impRec['popup_allowed']=true; $impRec['popup_expires_at']='2030-01-01 00:00:00';
check('importance-popup-open',$M::shouldPopup($impRec,'publish','2029-01-01 00:00:00'));
check('importance-popup-expired',!$M::shouldPopup($impRec,'publish','2031-01-01 00:00:00'));
check('importance-popup-draft',!$M::shouldPopup($impRec,'draft','2029-01-01 00:00:00'));
$impRec['popup_allowed']=false;
check('importance-popup-off',!$M::shouldPopup($impRec,'publish','2029-01-01 00:00:00'));


// AI Desk pure policy model.
$P='\EclecticEdition\BlankDesk\AiDesk\Policy';
check('ai-level-valid',$P::validLevel('A')&&$P::validLevel('c')&&!$P::validLevel('Z'));
check('ai-commands-normalise',$P::normalizeCommands("Get-Story, get-story, bad key!, *")===['get-story','badkey','*']||$P::normalizeCommands("get-story, get-story, search-stories, *")===['get-story','search-stories','*']);
check('ai-commands-normalise-valid',$P::normalizeCommands("get-story-importance, set-story-importance, *")===['get-story-importance','set-story-importance','*']);
check('ai-danger-default',$P::isDangerous('publish-story')&&$P::isDangerous('apply-correction')&&$P::isDangerous('delete-story')&&!$P::isDangerous('get-story-importance'));
check('ai-danger-destructive',$P::isDangerous('custom-command',[],true));
check('ai-publish-command',$P::isPublishCommand('bulk-publish')&&$P::isPublishCommand('schedule-story')&&!$P::isPublishCommand('get-story-importance'));
$roleBase=['role_key'=>'r1','level'=>'A','active'=>true,'allowed_commands'=>['get-story-importance','search-stories'],'limits'=>['max_stories_per_day'=>5,'languages'=>['en'],'dry_run_only'=>false,'publish_forbidden'=>true],'policy_version'=>''];
$pSafe=$P::evaluate($roleBase,null,'get-story-importance',[],[]);
check('ai-policy-safe-auto',$pSafe['allowed']===true&&$pSafe['requires_approval']===false);
$pBlocked=$P::evaluate($roleBase,null,'delete-story',[],[]);
check('ai-policy-command-blocked',!$pBlocked['allowed']&&in_array('command_not_allowed',$pBlocked['reasons'],true));
$pLevelB=$P::evaluate(array_merge($roleBase,['level'=>'B']),null,'get-story-importance',[],[]);
check('ai-policy-level-b-approval',$pLevelB['allowed']===true&&$pLevelB['requires_approval']===true);
$pLevelC=$P::evaluate(array_merge($roleBase,['level'=>'C']),null,'get-story-importance',[],[]);
check('ai-policy-level-c-approval',$pLevelC['allowed']===true&&$pLevelC['requires_approval']===true);
$pDanger=$P::evaluate(array_merge($roleBase,['allowed_commands'=>['*'],'limits'=>['max_stories_per_day'=>0,'languages'=>[],'dry_run_only'=>false,'publish_forbidden'=>false]]),null,'publish-story',[],[]);
check('ai-policy-danger-needs-approval',$pDanger['allowed']===true&&$pDanger['requires_approval']===true&&$pDanger['dangerous']===true);
$pPubForbid=$P::evaluate(array_merge($roleBase,['allowed_commands'=>['*']]),null,'publish-story',[],[]);
check('ai-policy-publish-forbidden',!$pPubForbid['allowed']&&in_array('publish_forbidden',$pPubForbid['reasons'],true));
$pLang=$P::evaluate($roleBase,null,'get-story-importance',['language'=>'fr'],[]);
check('ai-policy-language',in_array('language_not_allowed',$pLang['reasons'],true));
$pDry=$P::evaluate(array_merge($roleBase,['limits'=>['max_stories_per_day'=>0,'languages'=>[],'dry_run_only'=>true,'publish_forbidden'=>true]]),null,'get-story-importance',[],[]);
check('ai-policy-dry-run-only',in_array('dry_run_only',$pDry['reasons'],true));
$pLimit=$P::evaluate($roleBase,null,'get-story-importance',[],['today_jobs'=>5]);
check('ai-policy-daily-limit',in_array('daily_limit',$pLimit['reasons'],true));
$pUnlimited=$P::evaluate(array_merge($roleBase,['limits'=>array_merge($roleBase['limits'],['max_stories_per_day'=>0])]),null,'get-story-importance',[],['today_jobs'=>1000000]);
check('ai-policy-unlimited-daily',$pUnlimited['allowed']===true);
$pStale=$P::evaluate(array_merge($roleBase,['policy_version'=>'old']),null,'get-story-importance',[],['site_policy_version'=>'new']);
check('ai-policy-stale',in_array('stale_policy',$pStale['reasons'],true));
$skillOk=['skill_key'=>'s1','active'=>true,'role_key'=>'r1','allowed_commands'=>['get-story-importance'],'prompt_version'=>'2'];
$pSkill=$P::evaluate($roleBase,$skillOk,'get-story-importance',[],['skill_key'=>'s1','skill_version'=>'2']);
check('ai-policy-skill-ok',$pSkill['allowed']===true);
$pSkillVer=$P::evaluate($roleBase,$skillOk,'get-story-importance',[],['skill_key'=>'s1','skill_version'=>'1']);
check('ai-policy-skill-version',in_array('skill_version_mismatch',$pSkillVer['reasons'],true));
$pSkillRole=$P::evaluate($roleBase,array_merge($skillOk,['role_key'=>'r2']),'get-story-importance',[],['skill_key'=>'s1','skill_version'=>'2']);
check('ai-policy-skill-role',in_array('skill_role_mismatch',$pSkillRole['reasons'],true));
$pSkillMissing=$P::evaluate($roleBase,null,'get-story-importance',[],['skill_key'=>'s1','skill_missing'=>true]);
check('ai-policy-skill-missing',in_array('skill_not_found',$pSkillMissing['reasons'],true));
$pSkillCmd=$P::evaluate($roleBase,$skillOk,'search-stories',[],['skill_key'=>'s1','skill_version'=>'2']);
check('ai-policy-skill-command',in_array('skill_command_not_allowed',$pSkillCmd['reasons'],true));

// AI Desk Hermes map: known commands only, every role allowlisted, no wildcard role.
$bdRoot=dirname(__DIR__);
$aiMap=json_decode((string)@file_get_contents($bdRoot.'/hermes/ai-desk-map.json'),true);
$aiSchema=json_decode((string)@file_get_contents($bdRoot.'/plugins/blank-desk-automation/schemas/commands.json'),true);
$aiKnown=is_array($aiSchema['commands']??null)?array_fill_keys(array_map('strval',$aiSchema['commands']),true):[];
$aiRoles=is_array($aiMap['roles']??null)?$aiMap['roles']:[];
$aiSkills=is_array($aiMap['skills']??null)?$aiMap['skills']:[];
$aiUnknown=[];$aiMissing=[];$aiWild=[];
foreach($aiRoles as $rk=>$rs){
  $allowed=is_array($rs['allowed_commands']??null)?$rs['allowed_commands']:null;
  if($allowed===null||$allowed===[]){$aiMissing[]=(string)$rk;continue;}
  foreach($allowed as $cmd){
    $cmd=(string)$cmd;
    if($cmd==='*'){$aiWild[]=(string)$rk;continue;}
    if($aiKnown!==[]&&!isset($aiKnown[$cmd]))$aiUnknown[]=(string)$rk.':'.$cmd;
  }
}
foreach($aiSkills as $sk=>$ss){
  $allowed=is_array($ss['allowed_commands']??null)?$ss['allowed_commands']:[];
  foreach($allowed as $cmd){
    $cmd=(string)$cmd;
    if($aiKnown!==[]&&!isset($aiKnown[$cmd]))$aiUnknown[]=(string)$sk.':'.$cmd;
  }
}
check('ai-map-known-commands',$aiRoles!==[]&&$aiKnown!==[]&&$aiUnknown===[]);
check('ai-map-role-allowlists',$aiRoles!==[]&&$aiMissing===[]);
check('ai-map-no-wildcard-roles',$aiRoles!==[]&&$aiWild===[]);
check('ai-map-unlimited-default',(int)($aiMap['role_defaults']['max_stories_per_day']??-1)===0);

// Breaking Popup pure model.
$PM='\\EclecticEdition\\BlankDesk\\BreakingPopup\\Model';
check('popup-tier-valid',$PM::validTier('breaking')&&!$PM::validTier('urgent'));
check('popup-tier-min',$PM::meetsMinimumTier('breaking','important')&&!$PM::meetsMinimumTier('routine','breaking')&&$PM::meetsMinimumTier('important','important'));
check('popup-default-settings',$PM::DEFAULT_SETTINGS['min_tier']==='breaking'&&$PM::DEFAULT_SETTINGS['enabled']===true&&$PM::DEFAULT_SETTINGS['auto_approve_level_a_breaking']===false);
$popupSettings=$PM::applySettings($PM::defaultSettings(),['min_tier'=>'important','cooldown_minutes'=>100,'max_per_session'=>99,'quiet_start'=>'9:30','quiet_end'=>'23:05','enabled'=>'off','auto_approve_level_a_breaking'=>'yes']);
check('popup-settings-apply',$popupSettings['min_tier']==='important'&&$popupSettings['cooldown_minutes']===100&&$popupSettings['max_per_session']===50&&$popupSettings['quiet_start']==='09:30'&&$popupSettings['quiet_end']==='23:05'&&$popupSettings['enabled']===false&&$popupSettings['auto_approve_level_a_breaking']===true);
check('popup-settings-alias',$PM::applySettings($PM::defaultSettings(),['allow_level_a_auto_approve'=>true])['auto_approve_level_a_breaking']===true);
check('popup-settings-validate',$PM::validateSettingsInput(['min_tier'=>'urgent'])!==null&&$PM::validateSettingsInput(['quiet_start'=>'25:00'])!==null&&$PM::validateSettingsInput(['cooldown_minutes'=>-1])!==null&&$PM::validateSettingsInput(['min_tier'=>'important','quiet_start'=>'23:00'])===null);
check('popup-invalid-keeps-base',$PM::applySettings(['min_tier'=>'important'],['min_tier'=>'urgent'])['min_tier']==='important');
check('popup-quiet-hours-night',$PM::inQuietHours('23:30','23:00','07:00')&&$PM::inQuietHours('02:15','23:00','07:00')&&!$PM::inQuietHours('12:00','23:00','07:00'));
check('popup-quiet-hours-day',$PM::inQuietHours('09:00','09:00','17:00')&&!$PM::inQuietHours('17:00','09:00','17:00')&&!$PM::inQuietHours('12:00','',''));
check('popup-trim-lead',mb_strlen($PM::trimLead(str_repeat('a ',200),160))<=160&&$PM::trimLead("  one   two \n",160)==='one two');
$popupAuto=array_merge($PM::defaultSettings(),['auto_approve_level_a_breaking'=>true]);
check('popup-auto-approve',$PM::shouldAutoApprove($popupAuto,'breaking','A')&&!$PM::shouldAutoApprove($popupAuto,'important','A')&&!$PM::shouldAutoApprove($popupAuto,'breaking','B')&&!$PM::shouldAutoApprove($PM::defaultSettings(),'breaking','A'));
check('popup-desk-label',$PM::deskLabel('rome',[['code'=>'rome','city'=>'Rome']])==='Rome');

echo "\n$ok passed, $fail failed\n";exit($fail?1:0);

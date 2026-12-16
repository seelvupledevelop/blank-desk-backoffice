<?php
/**
 * Live checks for blank-desk-seo (TST-103).
 * One producer only: one canonical, one hreflang set, one NewsArticle block.
 * Drafts stay out of the index. The sitemap filters keep the story rules.
 *
 * Run inside the stack:
 *   wp eval-file wp-content/plugins/blank-desk-seo/tests/live-seo.php
 */
use EclecticEdition\BlankDesk\Sitemaps;

global $wpdb;
$GLOBALS['s_ok']=0; $GLOBALS['s_fail']=0;
function scheck(string $name,bool $pass,string $detail=''): void {
    if($pass){ $GLOBALS['s_ok']++; echo "PASS $name\n"; }
    else { $GLOBALS['s_fail']++; echo "FAIL $name $detail\n"; }
}
/** Point the main query at one story, so is_singular('bd_story') is true. */
function seo_query(int $id,string $status='any'): void {
    $GLOBALS['seo_old_query']=$GLOBALS['wp_query']??null;
    $GLOBALS['wp_query']=new WP_Query(['p'=>$id,'post_type'=>'bd_story','post_status'=>$status]);
    $GLOBALS['wp_query']->the_post();
}
function seo_restore(): void {
    wp_reset_postdata();
    if(isset($GLOBALS['seo_old_query']) && $GLOBALS['seo_old_query'] instanceof WP_Query) $GLOBALS['wp_query']=$GLOBALS['seo_old_query'];
}
/** Run wp_head for the current query and return its HTML. */
function seo_head(): string { ob_start(); do_action('wp_head'); return (string)ob_get_clean(); }

bd_seed();
update_option('bd_home_url',home_url());
$story=bd_find_story('test-article');
$draft=bd_find_story('rome-private-draft');
$storyUrl=bd_story_url($story);
$made=[];

// 1. Core canonical is removed, so only this plugin prints one.
scheck('core-canonical-removed', has_action('wp_head','rel_canonical')===false);

// 2. The sitemap filters drop post and page and keep the story rules.
$types=apply_filters('wp_sitemaps_post_types',['post'=>new stdClass(),'page'=>new stdClass(),'bd_story'=>new stdClass()]);
scheck('sitemap-post-types', !isset($types['post'],$types['page']) && isset($types['bd_story']), implode(',',array_keys($types)));
$args=apply_filters('wp_sitemaps_posts_query_args',[],'bd_story');
scheck('sitemap-story-rules', ($args['post_status']??'')==='publish'
    && ($args['meta_query']??[])===[['key'=>'bd_noindex','compare'=>'NOT EXISTS']], json_encode($args));
scheck('sitemap-other-type-untouched', apply_filters('wp_sitemaps_posts_query_args',['post_status'=>'publish'],'page')===['post_status'=>'publish']);
scheck('sitemap-taxonomies-off', apply_filters('wp_sitemaps_taxonomies',['category'=>1])===[]);

// 3. The news sitemap route is registered, with its own query var.
$rules=$GLOBALS['wp_rewrite']->extra_rules_top ?? [];
scheck('news-sitemap-rewrite', ($rules['^bd-news-sitemap\.xml$']??'')==='index.php?bd_news_sitemap=1', json_encode(array_keys($rules)));
scheck('news-sitemap-query-var', in_array('bd_news_sitemap',apply_filters('query_vars',[]),true));

// 4. The eligibility rule the sitemap uses: publish, no noindex, no redirect.
scheck('eligible-published', Sitemaps::eligible(['status'=>'published'])===true);
scheck('eligible-refuses', Sitemaps::eligible(['status'=>'draft'])===false
    && Sitemaps::eligible(['status'=>'published','noindex'=>1])===false
    && Sitemaps::eligible(['status'=>'published','redirect'=>'/x/'])===false);
scheck('news-window', Sitemaps::NEWS_WINDOW_DAYS===2 && Sitemaps::NEWS_MAX_PER_FILE===1000
    && Sitemaps::REGULAR_MAX_PER_FILE===5000);

// 5. Head of a published story: one canonical, og tags, lead, schema.
$alt=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Seo Variant','post_name'=>'seo-variant-en','post_status'=>'publish','post_content'=>'']);
$made[]=$alt;
update_post_meta($alt,'bd_edition','rome'); update_post_meta($alt,'bd_language','en');
update_post_meta($alt,'bd_primary_section','economy'); update_post_meta($alt,'bd_story_group',get_post_meta($story,'bd_story_group',true)?:'test-article');
seo_query($story);
$html=seo_head();
seo_restore();
scheck('head-canonical-once', substr_count($html,'rel="canonical"')===1 && str_contains($html,'href="'.esc_url($storyUrl).'"'), $html);
scheck('head-og-tags', str_contains($html,'property="og:url" content="'.esc_url($storyUrl).'"')
    && str_contains($html,'property="og:title" content="'.esc_attr(get_the_title($story)).'"'));
scheck('head-description', str_contains($html,'name="description" content="'.esc_attr((string)get_post_meta($story,'bd_lead',true)).'"'));
preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s',$html,$m);
$schema=isset($m[1][0])?json_decode($m[1][0],true):null;
scheck('head-schema-news-article', count($m[1])===1 && ($schema['@type']??'')==='NewsArticle'
    && ($schema['url']??'')===$storyUrl && ($schema['headline']??'')===get_the_title($story)
    && ($schema['inLanguage']??'')===get_post_meta($story,'bd_language',true)
    && ($schema['articleSection']??'')===get_post_meta($story,'bd_primary_section',true), json_encode($schema));

// 6. Hreflang: one line per published variant, plus x-default.
scheck('head-hreflang-reciprocal', str_contains($html,'hreflang="'.esc_attr((string)get_post_meta($story,'bd_language',true)).'"')
    && str_contains($html,'hreflang="en" href="'.esc_url(bd_story_url($alt)).'"')
    && str_contains($html,'hreflang="x-default" href="'.esc_url($storyUrl).'"'), $html);

// 7. No canonical and no schema on a page, so every type has one owner.
$page=(int)wp_insert_post(['post_type'=>'page','post_title'=>'Seo Page','post_name'=>'seo-page','post_status'=>'publish','post_content'=>'']);
$made[]=$page;
$GLOBALS['seo_old_query']=$GLOBALS['wp_query']??null;
$GLOBALS['wp_query']=new WP_Query(['page_id'=>$page]); $GLOBALS['wp_query']->the_post();
$html=seo_head();
seo_restore();
scheck('head-page-clean', !str_contains($html,'rel="canonical"') && !str_contains($html,'application/ld+json'), $html);

// 8. A story without a lead gets no empty description.
$noLead=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Seo No Lead','post_name'=>'seo-no-lead','post_status'=>'publish','post_content'=>'']);
$made[]=$noLead;
update_post_meta($noLead,'bd_edition','rome'); update_post_meta($noLead,'bd_language','it'); update_post_meta($noLead,'bd_primary_section','economy');
seo_query($noLead);
$html=seo_head();
seo_restore();
scheck('head-no-empty-description', str_contains($html,'rel="canonical"') && !str_contains($html,'name="description"'));

// 9. A draft is noindex and nofollow.
wp_set_current_user((int)get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]);
seo_query($draft);
$robots=apply_filters('wp_robots',[]);
seo_restore();
scheck('robots-draft-noindex', ($robots['noindex']??false)===true && ($robots['nofollow']??false)===true, json_encode($robots));
seo_query($story);
$robots=apply_filters('wp_robots',[]);
seo_restore();
scheck('robots-published-indexable', !isset($robots['noindex']), json_encode($robots));

// 10. Social preview metadata and paywall markup follow bd_paywall_status.
$seoMeta=(int)wp_insert_post(['post_type'=>'bd_story','post_title'=>'Seo Social Paid','post_name'=>'seo-social-paid','post_status'=>'publish','post_content'=>'']);
$made[]=$seoMeta;
update_post_meta($seoMeta,'bd_edition','global'); update_post_meta($seoMeta,'bd_language','en');
update_post_meta($seoMeta,'bd_primary_section','economy'); update_post_meta($seoMeta,'bd_lead','Social lead text');
update_post_meta($seoMeta,'bd_paywall_status','paid'); update_post_meta($seoMeta,'bd_social_image','https://example.invalid/social.jpg');
seo_query($seoMeta); $html=seo_head(); seo_restore();
preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s',$html,$m2);
$sch2=isset($m2[1][0])?json_decode($m2[1][0],true):null;
scheck('head-social-preview', str_contains($html,'property="og:description" content="Social lead text"')
    && str_contains($html,'property="og:site_name"')
    && str_contains($html,'property="og:image" content="https://example.invalid/social.jpg"')
    && str_contains($html,'name="twitter:card" content="summary_large_image"')
    && str_contains($html,'name="twitter:description" content="Social lead text"'), $html);
scheck('head-paywall-restricted', str_contains($html,'name="bd-paywall" content="restricted"')
    && ($sch2['isAccessibleForFree']??null)===false
    && ($sch2['hasPart'][0]['cssSelector']??'')==='.bd-paywall'
    && ($sch2['hasPart'][0]['isAccessibleForFree']??null)===false, json_encode($sch2));
update_post_meta($seoMeta,'bd_paywall_status','open');
seo_query($seoMeta); $html=seo_head(); seo_restore();
preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s',$html,$m3);
$sch3=isset($m3[1][0])?json_decode($m3[1][0],true):null;
scheck('head-paywall-open', str_contains($html,'name="bd-paywall" content="open"')
    && ($sch3['isAccessibleForFree']??null)===true && !isset($sch3['hasPart']), json_encode($sch3));


// HG-200/211: SEO settings and redirect commands.
$seoAdmin=(int)(get_users(['role'=>'administrator','number'=>1,'fields'=>'ID'])[0]??0);
wp_set_current_user($seoAdmin);
$oldSeoSettings=get_option('bd_seo_settings',null);
$seoSave=bd_automation_run_ai_command('seo-settings-save',$seoAdmin,['canonical_base'=>'https://example.invalid','hreflang_enabled'=>false,'sitemap_enabled'=>true,'noindex_drafts'=>false]);
scheck('seo-settings-command-save', !is_wp_error($seoSave) && ($seoSave['settings']['canonical_base']??'')==='https://example.invalid' && ($seoSave['settings']['hreflang_enabled']??true)===false, is_wp_error($seoSave)?$seoSave->get_error_code():json_encode($seoSave));
$seoDry=bd_automation_run_ai_command('seo-settings-save',$seoAdmin,['canonical_base'=>'https://dry.invalid','dry_run'=>true]);
scheck('seo-settings-command-dry-run', !is_wp_error($seoDry) && ($seoDry['dry_run']??false)===true && (bd_seo_settings()['canonical_base']??'')==='https://example.invalid', is_wp_error($seoDry)?$seoDry->get_error_code():json_encode(bd_seo_settings()));
$seoAudit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:seo-settings-save'));
scheck('seo-settings-command-audited', $seoAudit>0, 'rows='.$seoAudit);
$seoStamp=(string)time();
$seoFrom='old/seo-cmd-'.$seoStamp; $seoTo='stories/seo-target-'.$seoStamp;
$redDry=bd_automation_run_ai_command('create-redirect',$seoAdmin,['from_path'=>$seoFrom,'to_path'=>$seoTo,'dry_run'=>true]);
$redBefore=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_redirects WHERE from_path=%s",$seoFrom));
scheck('redirect-command-dry-run', !is_wp_error($redDry) && ($redDry['dry_run']??false)===true && $redBefore===0, is_wp_error($redDry)?$redDry->get_error_code():'rows '.$redBefore);
$red=bd_automation_run_ai_command('create-redirect',$seoAdmin,['from_path'=>$seoFrom,'to_path'=>$seoTo]);
$redRow=(string)$wpdb->get_var($wpdb->prepare("SELECT to_path FROM {$wpdb->prefix}bd_redirects WHERE from_path=%s",$seoFrom));
scheck('redirect-command-created', !is_wp_error($red) && $redRow===$seoTo, is_wp_error($red)?$red->get_error_code():$redRow);
$redAudit=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}bd_audit WHERE target=%s AND outcome='ok'",'command:create-redirect'));
scheck('redirect-command-audited', $redAudit>0, 'rows='.$redAudit);
$wpdb->delete($wpdb->prefix.'bd_redirects',['from_path'=>$seoFrom]);
if(function_exists('bd_redirect_invalidate')) bd_redirect_invalidate();
if($oldSeoSettings===null) delete_option('bd_seo_settings'); else update_option('bd_seo_settings',$oldSeoSettings,false);

// Clean up what this test made.
foreach($made as $id) if($id>0) wp_delete_post($id,true);

echo "\n".$GLOBALS['s_ok'].' passed, '.$GLOBALS['s_fail']." failed\n";

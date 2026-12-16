<?php
/**
 * Classifier: local Naive Bayes plus transparent spam heuristics.
 * Every point and reason is recorded so an admin can see why a message was caught.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Case-insensitive whole-phrase match that also works for non-Latin keywords. */
function bd_spam_contains_phrase(string $haystackLower,string $phraseLower): bool {
    if($phraseLower==='') return false;
    $pattern='~(?<![\p{L}\p{N}])'.preg_quote($phraseLower,'~').'(?![\p{L}\p{N}])~iu';
    return preg_match($pattern,$haystackLower)===1;
}

/** Built-in phrase sets. High phrases are strong spam wording; medium are supporting clues. */
function bd_spam_keyword_sets(): array {
    $high=[
        'viagra','cialis','levitra','xanax','valium','tramadol','buy viagra','cheap viagra','viagra online','no prescription','without prescription',
        'casino','online casino','gambling','betting site','lottery','jackpot','free spins','sports betting',
        'porn','porno','nude','nudes','xxx','sex videos','sex cam','adult content','adult cam','hot singles','local singles','meet singles','sexy girls','escort',
        'payday loan','payday loans','instant loan','loan approval','cheap loan','cheap loans','bad credit','no credit check','debt relief','debt consolidation','credit repair','refinance','car insurance quotes','insurance quote',
        'work from home','make money fast','make money online','get rich quick','passive income','guaranteed profit','guaranteed returns','double your investment','earn money online','earn money','money online','copy paste job','no experience needed','weekly payments',
        'bitcoin','crypto investment','forex trading','trading signals','binary options','vip group','investment plan',
        'counterfeit','fake passport','fake degree','fake diploma','fake certificates','keygen','crack software','serial keys','serial key','warez',
        'male enhancement','weight loss pills','cbd gummies','replica watches','replica handbags',
        'essay writing service','write my essay','cheap essays','research papers',
        'buy backlinks','cheap backlinks','high quality backlinks','seo backlinks','backlink service','buy followers','instagram followers','youtube subscribers','buy traffic','targeted traffic','web traffic','real human visitors',
        'guest post','guest posts','guest posting','sponsored posts','sponsored post','seo services','seo service','seo expert','content writer','rank your website','first page of google','link building','quick loan','extra cash','affiliate program','overnight delivery','no paperwork','cheap packages',
        'webcam girls','live sex','replica shoes','replica bags','cbd oil','keto gummies','diet pills','assignment help','do my assignment','send bitcoin','double your bitcoin',
        'computer is infected','call this number','microsoft support','windows support','virus detected','your account will be closed','urgent action required','you have been selected',
        'free gift cards','free gift card','gift card','gift cards','free coupons','free coupon','claim your prize','claim your reward','claim now','lucky winner','you have won','you are our lucky winner','congratulations you',
        'urgent assistance','bank details','bank account details','western union','wire transfer','money transfer','business proposal','inheritance','beneficiary',
        'account suspended','verify your password','verify your account','parcel could not be delivered','package could not be delivered',
        'free movies','watch free movies','free download','full crack','cracked version','adult videos',
        'acheter des backlinks','backlinks pas chers','referencement','sans ordonnance','prestamos rapidos','sin papeleos','gane dinero','dinero desde casa','visite mi sitio','sin receta','ohne rezept','schnelle lieferung','geld verdienen','besuchen sie meine','acquista follower','visita il mio sito','guadagna online',
    ];
    $medium=[
        'click here','click the link','click this link','click on this link','visit my website','visit my site','visit my blog','visit my profile','visit my page','check my website','check my page','check my profile','check out my','please visit','for more information visit',
        'buy now','order now','apply now','apply online','sign up now','join now','limited time','limited offer','limited slots','special offer','special promotion','discount','cheap price','cheap rates','lowest price','best price','wholesale prices','free shipping','worldwide shipping','fast delivery','fast shipping','instant delivery','guaranteed','100 percent free','risk free',
        'make money','earn cash','earn dollars','cash reward','free money','daily payments','paypal','whatsapp','telegram',
        'dear webmaster','dear admin','dear friend','dear sir','i noticed your site','i noticed your website','nice post','great post','great article','useful information','informative article','thanks for sharing','keep sharing','keep up the good work','i bookmarked','i will share','bookmark your website',
        'seo','backlinks','backlink','dofollow','domain authority','search engine ranking','first page ranking','website ranking','more traffic','website traffic','digital marketing','social media marketing','guest posting','advertise here','advertising','banner ads','promote your',
        'business proposal','confidential','urgent','account has been suspended','personal information','credit card details','payment details',
        'free trial','free offer','win big','big wins','cash prize','prize money','selected for','limited positions','positions available',
        'message me','inbox me','dm me','contact me on','cheap prices','fast approval','from home','i make','i earn','you can too',
    ];
    return ['high'=>$high,'medium'=>$medium];
}

function bd_spam_disposable_domains(): array {
    $list=['mailinator.com','guerrillamail.com','guerrillamail.info','sharklasers.com','10minutemail.com','tempmail.com','temp-mail.org','throwawaymail.com','getnada.com','dispostable.com','trashmail.com','yopmail.com','maildrop.cc','fakeinbox.com','mintemail.com','mailnesia.com','spam4.me','grr.la','mailcatch.com'];
    $list=apply_filters('bd_spam_disposable_domains',$list);
    return array_values(array_unique(array_map('strval',(array)$list)));
}

/** Domains and hosts in text, with email addresses removed first. */
function bd_spam_link_domains(string $content): array {
    $clean=preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',' ',$content)?:'';
    $hosts=[];
    if(preg_match_all('~(?:https?://|www\.)[^\s<>"\']+~iu',$clean,$m)!==false){
        foreach($m[0] as $u){
            $url=str_starts_with(strtolower((string)$u),'www.')?'http://'.(string)$u:(string)$u;
            $host=strtolower((string)parse_url($url,PHP_URL_HOST));
            $host=preg_replace('/^www\./','',$host)?:'';
            if($host!=='') $hosts[$host]=true;
        }
    }
    if(preg_match_all('~\b(?:[a-z0-9-]+\.)+(?:com|net|org|info|biz|xyz|top|click|loan|work|gq|tk|ml|cf|ga|buzz|icu|site|online|shop|store|app|link|club|live|pro|ru|cn|me|io|co)\b~iu',$clean,$bare)!==false){
        foreach($bare[0] as $d){
            $host=strtolower((string)$d);
            if($host!=='') $hosts[$host]=true;
        }
    }
    return array_keys($hosts);
}

function bd_spam_is_shortener(string $host): bool {
    $short=['bit.ly','tinyurl.com','t.co','goo.gl','ow.ly','is.gd','cutt.ly','rebrand.ly','shorturl.at','rb.gy','t.ly','v.gd','s.id','clck.ru'];
    $short=(array)apply_filters('bd_spam_shortener_domains',$short);
    foreach($short as $s){
        $s=strtolower((string)$s);
        if($host===$s||str_ends_with($host,'.'.$s)) return true;
    }
    return false;
}

function bd_spam_domain_has_spam_tld(string $host): bool {
    return preg_match('~\.(xyz|top|click|loan|work|gq|tk|ml|cf|ga|buzz|icu|rest|monster|quest|cyou|sbs|cfd|pw|biz|info)$~i',$host)===1;
}

/** Weighted heuristic clues. Returns points, reasons and a boolean that is true for a hard clue. */
function bd_spam_heuristics(array $data): array {
    $content=trim((string)($data['content']??''));
    $author=trim((string)($data['author']??''));
    $email=trim((string)($data['email']??''));
    $authorUrl=trim((string)($data['url']??''));
    $subject=trim((string)($data['subject']??''));
    $userAgent=(string)($data['user_agent']??'');
    $points=0.0; $reasons=[];
    $add=static function(float $weight,string $code,string $text) use (&$points,&$reasons): void {
        if($weight<=0.0) return;
        $points+=$weight;
        $reasons[]=['code'=>$code,'text'=>$text,'weight'=>round($weight,2)];
    };
    $emailDomain=bd_spam_email_domain($email);
    $emailLocal=$emailDomain!==''?substr(bd_spam_lower($email),0,strpos(bd_spam_lower($email),'@')?:0):'';
    $hay=bd_spam_lower($content."\n".$author."\n".$subject."\n".$emailLocal);

    // Links in the message.
    $domains=bd_spam_link_domains($content);
    $linkCount=count($domains);
    if($linkCount===1) $add(0.4,'links','Contains one link');
    elseif($linkCount===2) $add(1.2,'links','Contains two links');
    elseif($linkCount>=3) $add(2.4,'links','Contains '.$linkCount.' links');
    if($linkCount>=1&&function_exists('mb_strlen')&&mb_strlen($content,'UTF-8')<100) $add(0.6,'short_link','Short message with a link');
    foreach($domains as $host){
        if(bd_spam_is_shortener($host)){ $add(1.8,'shortener','Uses a link shortener'); break; }
    }
    $spamTlds=0;
    foreach($domains as $host){ if(bd_spam_domain_has_spam_tld($host)) $spamTlds++; }
    if($spamTlds>0) $add(min(1.8,$spamTlds*0.9),'spam_tld','Link uses a domain with a high-spam ending');
    if(preg_match('~<a\s|\[url=~i',$content)===1) $add(1.0,'markup_link','Contains HTML or BBCode link markup');

    // Author and author website.
    if($authorUrl!==''){
        $add(0.5,'author_url','Author supplied a website');
        $host=strtolower((string)parse_url(str_starts_with(strtolower($authorUrl),'http')?$authorUrl:'http://'.$authorUrl,PHP_URL_HOST));
        $host=preg_replace('/^www\./','',$host)?:'';
        if($host!==''&&(bd_spam_is_shortener($host)||bd_spam_domain_has_spam_tld($host))) $add(1.0,'author_url_bad','Author website uses a suspicious domain');
    }
    if($author!==''&&preg_match('~(?:https?://|www\.|\.(?:com|net|org|xyz|top|click|loan)\b)~i',$author)===1) $add(1.0,'author_link','Author name contains a link');

    // Spam phrases.
    $sets=bd_spam_keyword_sets();
    $foundHigh=[]; $foundMedium=[]; $seen=[];
    foreach($sets['high'] as $kw){
        if(bd_spam_contains_phrase($hay,(string)$kw)){ $foundHigh[]=(string)$kw; $seen[$kw]=true; }
    }
    foreach($sets['medium'] as $kw){
        if(isset($seen[$kw])) continue;
        if(bd_spam_contains_phrase($hay,(string)$kw)) $foundMedium[]=(string)$kw;
    }
    if($foundHigh!==[]){
        $w=min(4.2,count($foundHigh)*1.0);
        $add($w,'phrases','High-risk phrases: '.implode(', ',array_slice($foundHigh,0,4)));
    }
    if($foundMedium!==[]){
        $w=min(2.6,count($foundMedium)*0.4);
        $add($w,'clues','Promotional wording: '.implode(', ',array_slice($foundMedium,0,4)));
    }

    // Whole-message patterns that simple phrase lists can miss.
    $patterns=[
        ['code'=>'income_promise','text'=>'Promises fast or large income','weight'=>2.0,'regex'=>'~(?:make|earn|making|earning|income|profit)\s+(?:of\s+)?(?:[$€£]\s*)?\d[\d,.]*\s*(?:k|dollars?|euros?|pounds?)?\s*(?:a|an|per|every|each)?\s*(?:day|week|month|hour|daily|weekly|monthly)\b|(?:make|earn)\s+(?:money|cash|[$€])\s+(?:fast|online|daily|weekly|from home)|(?:work|working)\s+from\s+home~iu'],
        ['code'=>'ranking_promo','text'=>'Offers search-ranking or link-building services','weight'=>2.5,'regex'=>'~(?:rank|ranking|boost)\s+(?:your|a|the)\s+(?:website|site|blog|page)\b.{0,60}(?:google|search|#1|first\s+page)|(?:first\s+page|page\s+1|#1)\s+(?:of\s+|on\s+)?google|link\s+building|buy\s+backlinks|seo\s+services?~iu'],
        ['code'=>'followers_promo','text'=>'Offers cheap social media followers or engagement','weight'=>1.8,'regex'=>'~buy\s+(?:real\s+|cheap\s+)?(?:instagram\s+)?(?:followers|likes|views|subscribers)|(?:followers|subscribers)\s+(?:cheap|fast|instantly)|(?:instagram|youtube|tiktok)\s+(?:followers|likes|views|subscribers)~iu'],
        ['code'=>'tech_support_scam','text'=>'Looks like a tech-support or account-warning scam','weight'=>3.2,'regex'=>'~(?:your\s+)?(?:computer|device|phone|windows|microsoft|apple)\b.{0,40}(?:infected|virus|hacked|locked|suspended)|call\s+(?:this|our)\s+number\s+immediately|(?:microsoft|windows|apple)\s+support~iu'],
    ];
    foreach($patterns as $p){
        if(preg_match($p['regex'],$content)===1) $add((float)$p['weight'],(string)$p['code'],(string)$p['text']);
    }

    // Message shape.
    $letters=preg_match_all('/\p{L}/u',$content);
    $upper=preg_match_all('/\p{Lu}/u',$content);
    if(is_int($letters)&&is_int($upper)&&$letters>=20&&($upper/$letters)>0.6) $add(0.7,'caps','Mostly capital letters');
    if(substr_count($content,'!')>=4) $add(0.4,'exclaim','Many exclamation marks');
    if(preg_match('~([^\s])\1{4,}~u',$content)===1) $add(0.4,'repeat','Long run of repeated characters');
    if(preg_match('~(?:\+?\d[\s().-]?){9,}~',$content)===1) $add(0.3,'phone','Contains a phone-number-like sequence');

    // Random-looking words.
    $words=preg_split('/[^\p{L}]+/u',bd_spam_lower(preg_replace('~(?:https?://|www\.)\S+~i',' ',$content)?:''),-1,PREG_SPLIT_NO_EMPTY)?:[];
    $long=0; $noVowel=0;
    foreach($words as $word){
        $len=function_exists('mb_strlen')?mb_strlen((string)$word,'UTF-8'):strlen((string)$word);
        if($len<5) continue;
        $long++;
        if(!preg_match('/[aeiouyàáâäãåéèêëíìîïóòôöõúùûü]/u',(string)$word)) $noVowel++;
    }
    if($long>=3&&($noVowel/$long)>0.45) $add(0.7,'gibberish','Looks like random or gibberish text');

    // Email checks.
    if($email!==''&&!is_email($email)) $add(0.8,'bad_email','Email address looks invalid');
    if($emailDomain!==''&&in_array($emailDomain,bd_spam_disposable_domains(),true)) $add(1.5,'disposable_email','Uses a disposable email service');

    // Browser signature.
    if(empty($data['skip_ua'])&&array_key_exists('user_agent',$data)){
        if(trim($userAgent)==='') $add(0.8,'no_agent','Empty browser signature');
        elseif(preg_match('/curl|python-requests|wget|scrapy|libwww|httpclient|okhttp|go-http-client|postmanruntime|insomnia|java\//i',$userAgent)===1) $add(1.0,'script_agent','Browser signature looks like a script');
    }

    return ['points'=>round($points,4),'reasons'=>$reasons];
}

/** Full classification: token model plus heuristic clues. */
function bd_spam_analyse(array $data): array {
    $content=(string)($data['content']??'');
    $author=(string)($data['author']??'');
    $subject=(string)($data['subject']??'');
    $url=(string)($data['url']??'');
    $mlText=trim(implode("\n",array_filter([$subject,$author,$content,$url],static fn($v)=>trim((string)$v)!=='')));
    $nb=bd_spam_nb_score($mlText);
    $h=bd_spam_heuristics($data);
    $nbLog=(float)$nb['log_odds'];
    // A safe-looking model score must not cancel explicit spam clues, so negative token evidence counts less.
    $nbFactor=$nbLog>=0?0.8:0.45;
    $z=$nbFactor*$nbLog+(float)$h['points'];
    $z=max(-9.0,min(9.0,$z));
    $score=1/(1+exp(-$z));
    $reasons=$h['reasons'];
    if($nbLog>=0.5){
        $mlWeight=round($nbFactor*$nbLog,2);
        $text='Machine learning: suspicious wording';
        if(!empty($nb['top'])) $text.=' ('.implode(', ',array_slice((array)$nb['top'],0,4)).')';
        $reasons[]=['code'=>'ml','text'=>$text,'weight'=>$mlWeight];
    }
    return [
        'score'=>round($score,4),
        'log_odds'=>round($z,4),
        'nb_log_odds'=>(float)$nb['log_odds'],
        'heuristic_points'=>(float)$h['points'],
        'ml_tokens'=>(array)$nb['top'],
        'reasons'=>$reasons,
    ];
}

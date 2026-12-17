<?php
// Blank Desk pure core library. No WordPress dependency. Tested by tests/run.php.
declare(strict_types=1);
namespace EclecticEdition\BlankDesk;

final class Slug {
    public static function normalize(string $title): string {
        $t = trim($title);
        // Keep non-Latin scripts (CJK/Cyrillic/Arabic/Hebrew/Persian) intact, strip markup.
        $t = strip_tags($t);
        // Remove punctuation except hyphen/underscore/space; collapse spaces.
        $t = preg_replace('/[^\p{L}\p{N}\s\-_]/u', '', $t) ?? '';
        $t = preg_replace('/\s+/u', '-', $t) ?? '';
        $t = strtolower($t);
        return trim($t, '-_') ?: 'story';
    }
    public static function isReserved(string $seg): bool {
        static $r = ['wp-admin','wp-login.php','wp-json','wp-sitemap.xml','feed','sitemap.xml','bd-news-sitemap.xml','ai','account','checkout','webhooks','podcast','search','author','page','post','category','tag','editions','2024','2025','2026'];
        return in_array(strtolower($seg), $r, true);
    }
}

final class Editions {
    // The official Eclectic Edition roster from languages.md: one Global desk and 38 local desks.
    // Each local desk carries its country, city and primary language.
    public static function local_cities(): array {
        return [
            ['moscow','Moscow','Russia','ru'],
            ['monaco','Monaco','Monaco','fr'],
            ['nice','Nice','France','fr'],
            ['kyiv','Kyiv','Ukraine','uk'],
            ['jerusalem','Jerusalem','Israel · Palestine','he'],
            ['tel-aviv','Tel Aviv','Israel','he'],
            ['dubai','Dubai','United Arab Emirates','ar'],
            ['canada','Canada','Canada','en'],
            ['paris','Paris','France','fr'],
            ['london','London','United Kingdom','en'],
            ['brussels','Brussels','Belgium','fr'],
            ['amsterdam','Amsterdam','Netherlands','nl'],
            ['tehran','Tehran','Iran','fa'],
            ['beijing','Beijing','China','zh-Hans'],
            ['tokyo','Tokyo','Japan','ja'],
            ['budapest','Budapest','Hungary','hu'],
            ['berlin','Berlin','Germany','de'],
            ['geneva','Geneva','Switzerland','fr'],
            ['rome','Rome','Italy','it'],
            ['milan','Milan','Italy','it'],
            ['newyork','New York','United States','en'],
            ['rio','Rio','Brazil','pt'],
            ['spain','Spain','Spain','es'],
            ['ankara','Ankara','Türkiye','tr'],
            ['athens','Athens','Greece','el'],
            ['copenhagen','Copenhagen','Denmark','da'],
            ['stockholm','Stockholm','Sweden','sv'],
            ['oslo','Oslo','Norway','no'],
            ['prague','Prague','Czechia','cs'],
            ['bucharest','Bucharest','Romania','ro'],
            ['sydney','Sydney','Australia','en'],
            ['argentina','Buenos Aires','Argentina','es'],
            ['lisbon','Lisbon','Portugal','pt'],
            ['seoul','Seoul','South Korea','ko'],
            ['cairo','Cairo','Egypt','ar'],
            ['libya','Libya','Libya','ar'],
            ['riyadh','Riyadh','Saudi Arabia','ar'],
            ['liechtenstein','Lichtenstein','Liechtenstein','de'],
        ];
    }
    public static function local_count(): int { return count(self::local_cities()); }
    /** Official language codes per desk, in languages.md order. */
    public static function language_codes(string $code): array {
        $map = [
            'moscow'=>['en','ru'], 'monaco'=>['en','fr'], 'nice'=>['en','fr'],
            'kyiv'=>['en','uk'], 'jerusalem'=>['en','he','ar'], 'tel-aviv'=>['en','he'],
            'dubai'=>['en','ar'], 'canada'=>['en','fr'], 'paris'=>['en','fr'],
            'london'=>['en'], 'brussels'=>['en','nl','fr'], 'amsterdam'=>['en','nl'],
            'tehran'=>['en','fa'], 'beijing'=>['en','zh-Hans','zh-Hant'], 'tokyo'=>['en','ja'],
            'budapest'=>['en','hu'], 'berlin'=>['en','de'],
            'geneva'=>['en','fr','de','it'], 'rome'=>['en','it'], 'milan'=>['en','it'],
            'newyork'=>['en'], 'rio'=>['en','pt'], 'spain'=>['en','es'],
            'ankara'=>['en','tr'], 'athens'=>['en','el'], 'copenhagen'=>['en','da'],
            'stockholm'=>['en','sv'], 'oslo'=>['en','no'], 'prague'=>['en','cs'],
            'bucharest'=>['en','ro','hu'], 'sydney'=>['en'], 'argentina'=>['en','es'],
            'lisbon'=>['en','pt'], 'seoul'=>['en','ko'], 'cairo'=>['en','ar'],
            'libya'=>['en','ar'], 'riyadh'=>['en','ar'], 'liechtenstein'=>['en','de'],
        ];
        return $map[$code] ?? ['en'];
    }
    private static function lang(string $code): array {
        static $names=['en'=>'English','fr'=>'French','de'=>'German','es'=>'Spanish','it'=>'Italian','pt'=>'Portuguese','nl'=>'Dutch','ru'=>'Russian','uk'=>'Ukrainian','he'=>'Hebrew','ar'=>'Arabic','fa'=>'Persian','ja'=>'Japanese','zh-Hans'=>'Chinese (Simplified)','zh-Hant'=>'Chinese (Traditional)','ko'=>'Korean','el'=>'Greek','tr'=>'Turkish','da'=>'Danish','sv'=>'Swedish','no'=>'Norwegian','cs'=>'Czech','hu'=>'Hungarian','ro'=>'Romanian'];
        return ['code'=>$code,'segment'=>$names[$code]??strtoupper($code),'dir'=>in_array($code,['ar','he','fa','ur'],true)?'rtl':'ltr'];
    }
    public static function seed(): array {
        $out=[];
        $out[]=['code'=>'global','segment'=>'Global','labels'=>['en'=>'Global'],'languages'=>['en'=>self::lang('en')],'country'=>'','city'=>'','roster'=>'global'];
        foreach(self::local_cities() as [$code,$city,$country,$primary]){
            $languages=[]; $labels=[];
            foreach(self::language_codes($code) as $lc){
                $languages[$lc]=self::lang($lc);
                $labels[$lc]=$city;
            }
            if($code==='rome'){ $labels['it']='Roma'; $labels['en']='Rome'; }
            if($code==='brussels'){ $labels['nl']='Brussel'; $labels['fr']='Bruxelles'; $labels['de']='Brüssel'; $labels['en']='Brussels'; }
            $out[]=['code'=>$code,'segment'=>$city,'labels'=>$labels,'languages'=>$languages,'country'=>$country,'city'=>$city,'roster'=>'local'];
        }
        return $out;
    }
    public static function find(array $eds, string $code): ?array {
        foreach ($eds as $e) if ($e['code']===$code) return $e;
        return null;
    }
    public static function findBySegment(array $eds, string $seg): ?array {
        foreach ($eds as $e) if (strcasecmp($e['segment'],$seg)===0) return $e;
        return null;
    }
    public static function language(array $edition, string $code): ?array { return $edition['languages'][$code] ?? null; }
    public static function languageBySegment(array $edition, string $seg): ?array {
        foreach ($edition['languages'] as $l) if (strcasecmp($l['segment'],$seg)===0) return $l;
        return null;
    }
}

final class Sections {
    public static function seed(): array { // stable IDs, brief §1
        $names = ['global-politics'=>'Global Politics','foreign-policy'=>'Foreign Policy','business'=>'Business','crypto'=>'Crypto','stocks'=>'Stocks','economy'=>'Economy','science'=>'Science','culture'=>'Culture','interviews'=>'Interviews'];
        $out=[]; foreach($names as $id=>$label) $out[$id]=['code'=>$id,'segment'=>ucwords(str_replace('-',' ',$id)),'labels'=>['en'=>$label]];
        return $out;
    }
}

final class Routes {
    public function __construct(private array $editions, private array $sections, private string $home='https://www.eclecticedition.com') {}
    public function url(string $editionCode, ?string $langCode=null, ?string $sectionCode=null, ?string $slug=null): string {
        $e = Editions::find($this->editions,$editionCode); if(!$e) throw new \InvalidArgumentException("unknown edition $editionCode");
        $path = '/'.$e['segment'].'/';
        if($langCode){ $l=Editions::language($e,$langCode); if(!$l) throw new \InvalidArgumentException("unknown language $langCode for $editionCode"); $path.=$l['segment'].'/'; }
        if($sectionCode){ $s=$this->sections[$sectionCode]??null; if(!$s) throw new \InvalidArgumentException("unknown section $sectionCode"); $path.=$s['segment'].'/'; }
        if($slug) $path.=Slug::normalize($slug); // article: no trailing slash
        return $this->home.$path;
    }
    /** Resolve inbound path. Returns ['type'=>..., ...] or ['type'=>'404']. No info leak for drafts: caller checks status. */
    public function resolve(string $path): array {
        $path = trim(rawurldecode($path), '/');
        if($path==='') return ['type'=>'home','edition'=>'global'];
        if(strcasecmp($path,'Editions')===0) return $path==='Editions'?['type'=>'directory']:['type'=>'redirect','to'=>$this->home.'/Editions/'];
        $parts = explode('/', $path);
        if(Slug::isReserved($parts[0])) return ['type'=>'system','segment'=>$parts[0]];
        $e = Editions::findBySegment($this->editions,$parts[0]); if(!$e) return ['type'=>'404'];
        if(count($parts)===1) $res=['type'=>'edition','edition'=>$e['code'],'language'=>$e['primary_language']??null]; // BD-606: a desk page answers in its own language
        else {
            $l = Editions::languageBySegment($e,$parts[1]); if(!$l) return ['type'=>'404'];
            if(count($parts)===2) $res=['type'=>'edition-language','edition'=>$e['code'],'language'=>$l['code']];
            else {
                $sec=null; foreach($this->sections as $code=>$s) if(strcasecmp($s['segment'],$parts[2])===0){$sec=$code;break;}
                if(!$sec) return ['type'=>'404'];
                if(count($parts)===3) $res=['type'=>'section','edition'=>$e['code'],'language'=>$l['code'],'section'=>$sec];
                elseif(count($parts)===4) $res=['type'=>'article','edition'=>$e['code'],'language'=>$l['code'],'section'=>$sec,'slug'=>$parts[3]];
                else return ['type'=>'404'];
            }
        }
        // One canonical spelling per route: any case variant 301s to the canonical path.
        // A desk or list page keeps its trailing slash; an article has none.
        $canon=$this->canonicalPath($res);
        if($canon!==$path) return ['type'=>'redirect','to'=>$this->home.'/'.$canon.(empty($res['slug'])?'/':'')];
        return $res;
    }
    /** hreflang pairs for a desk page: language code => absolute URL. Built from the same registry (BD-606). */
    public function alternates(array $res): array {
        $e=Editions::find($this->editions,(string)($res['edition']??'')); if(!$e) return [];
        $out=[];
        foreach($e['languages'] as $code=>$l) $out[$code]=$this->url($e['code'],(string)$code);
        return $out;
    }
    /** Display label for a desk, in the reader's language. Falls back to the public segment. */
    public function label(string $editionCode, string $lang=''): string {
        $e=Editions::find($this->editions,$editionCode); if(!$e) return $editionCode;
        return (string)($e['labels'][$lang]??$e['labels']['en']??$e['segment']);
    }
    /** Public segment of one language of a desk, for titles. */
    public function languageLabel(string $editionCode, string $lang): string {
        $e=Editions::find($this->editions,$editionCode); if(!$e) return $lang;
        $l=Editions::language($e,$lang); return $l?(string)$l['segment']:$lang;
    }
    /** Canonical path for a resolved result, built from the same registry. */
    public function canonicalPath(array $res): string {
        $e=Editions::find($this->editions,$res['edition']); if(!$e) return '';
        $seg=[$e['segment']];
        if(!empty($res['language'])){ $l=Editions::language($e,$res['language']); if(!$l) return ''; $seg[]=$l['segment']; }
        if(!empty($res['section'])){ $s=$this->sections[$res['section']]??null; if(!$s) return ''; $seg[]=$s['segment']; }
        if(!empty($res['slug'])) $seg[]=$res['slug'];
        return implode('/',$seg);
    }
}

final class Workflow {
    public const STATES=['draft','pending_review','changes_requested','approved','scheduled','published','corrected','archived','retracted'];
    public static function canTransition(string $from,string $to): bool {
        $map=['draft'=>['pending_review'],'pending_review'=>['changes_requested','approved'],'changes_requested'=>['pending_review','draft'],'approved'=>['scheduled','published'],'scheduled'=>['published'],'published'=>['corrected','archived','retracted'],'corrected'=>['published','archived'],'archived'=>[],'retracted'=>[]];
        return in_array($to,$map[$from]??[],true);
    }
    public static function approvalValid(array $approval, string $currentHash, int $currentRev): bool {
        return ($approval['revision_id']??null)===$currentRev && ($approval['content_hash']??null)===$currentHash && !empty($approval['approved_by']);
    }
    public static function hash(array $story): string { return hash('sha256', json_encode([$story['title']??'', $story['blocks']??[], $story['lead']??''])); }
}

final class Access {
    // Desk ACL: membership user_id => [edition=>['role'=>..., 'languages'=>[], 'sections'=>[]]]
    public function __construct(private array $memberships) {}
    public function can(int $uid,string $edition,string $action,string $lang='',string $section=''): bool {
        $m=$this->memberships[$uid][$edition]??null; if(!$m) return false;
        if(!empty($m['languages']) && $lang && !in_array($lang,$m['languages'],true)) return false;
        if(!empty($m['sections']) && $section && !in_array($section,$m['sections'],true)) return false;
        $role=$m['role']??'';
        return match($action){
            'read_private','edit_own'=>in_array($role,['writer','section_editor','chief_editor','network_admin'],true),
            'review','approve'=>in_array($role,['section_editor','chief_editor','network_admin'],true),
            'publish','manage_issue','manage_front'=>in_array($role,['chief_editor','network_admin'],true),
            'manage_any'=> $role==='network_admin',
            'service'=>in_array($role,['hermes','cowboy'],true),
            default=>false,
        };
    }
    public function canReadStory(int $uid,array $story): bool {
        if(($story['status']??'')==='published') return true;
        return $this->can($uid,$story['edition'],'read_private',$story['language']??'',$story['primary_section']??'');
    }
}

final class Idempotency {
    private array $store=[];
    /** @return array{status:string,id?:int} */
    public function execute(string $key,string $digest,callable $fn): array {
        if(isset($this->store[$key])){
            if($this->store[$key]['digest']!==$digest) return ['status'=>'conflict'];
            return ['status'=>'reused','id'=>$this->store[$key]['id']];
        }
        $id=$fn(); $this->store[$key]=['digest'=>$digest,'id'=>$id]; return ['status'=>'created','id'=>$id];
    }
}

final class BulkPlan {
    public static function build(array $items,int $actor,callable $perm): array {
        $out=['actor'=>$actor,'items'=>[],'expires'=>time()+900];
        foreach($items as $it){ $out['items'][]=['id'=>$it['id'],'revision'=>$it['revision'],'allowed'=>$perm($it),'block'=>$perm($it)?null:'denied']; }
        $out['digest']=hash('sha256',json_encode([$actor,$out['items']]));
        return $out;
    }
    public static function execute(array $plan,array $current,callable $perm,callable $apply): array {
        $results=[];
        foreach($plan['items'] as $it){
            $cur=$current[$it['id']]??null;
            if(!$cur||$cur['revision']!==$it['revision']) {$results[]=['id'=>$it['id'],'status'=>'stale'];continue;}
            if(!$perm($cur)) {$results[]=['id'=>$it['id'],'status'=>'denied'];continue;}
            try{$apply($cur);$results[]=['id'=>$it['id'],'status'=>'ok'];}catch(\Throwable $e){$results[]=['id'=>$it['id'],'status'=>'failed','error'=>$e->getMessage()];}
        }
        return $results; // retry-safe: caller re-runs plan, successes already applied are revision-checked
    }
}

final class Paywall {
    public static function teaser(array $blocks,int $paragraphs=2): array {
        $out=[];$n=0; foreach($blocks as $b){ if(($b['type']??'')==='paragraph'&&$n<$paragraphs){$out[]=$b;$n++;} elseif($n>= $paragraphs) break; } return $out;
    }
    public static function canReadFull(string $access,string $plan): bool { // access: anonymous|free|paid|expired|staff
        return in_array($access,['staff'],true) || ($access==='paid' && in_array($plan,['digital','premium','annual'],true));
    }
    public static function stripFor(array $blocks,string $access,string $plan): array {
        return self::canReadFull($access,$plan)?$blocks:self::teaser($blocks);
    }
}

interface BillingAdapter {
    /** Apply one provider event. Returns the state for that customer. */
    public function apply(array $event): array;
    /** Access level for a customer: paid or expired. */
    public function access(string $customer): string;
    /** Create a payment page for one customer and plan. Never grants access by itself. */
    public function checkout(string $customer,string $plan,array $options=[]): array;
    /** Create a self-service management page for one customer. */
    public function portal(string $customer): array;
}

final class BillingFake implements BillingAdapter {
    // Independently named fake adapter for CI. Converges duplicate/out-of-order events by last-event-wins per type timestamp.
    private array $state=[];
    public function apply(array $event): array { // event: id,type,occurred_at,plan,status
        $k=$event['customer']??'';
        $prev=$this->state[$k]??null;
        if($prev && ($prev['occurred_at']??0) > ($event['occurred_at']??0)) return $this->state[$k]; // stale ignored
        $this->state[$k]=['plan'=>$event['plan']??($prev['plan']??null),'status'=>$event['status']??'active','occurred_at'=>$event['occurred_at']??0,'event_id'=>$event['id']??null];
        return $this->state[$k];
    }
    public function access(string $customer): string { $s=$this->state[$customer]??null; return ($s&&($s['status']??'')==='active')?'paid':'expired'; }
    public function checkout(string $customer,string $plan,array $options=[]): array {
        return ['url'=>'https://checkout.fake.test/'.hash('sha256',$customer.$plan),'id'=>'cs_fake_'.hash('sha256',$customer),'plan'=>$plan];
    }
    public function portal(string $customer): array {
        return ['url'=>'https://portal.fake.test/'.hash('sha256',$customer),'id'=>'bps_fake_'.hash('sha256',$customer)];
    }
}

final class StripeSignature {
    // Stripe sends: t=<unix>,v1=<hex>[,v1=<hex>]. The signed payload is "<t>.<raw body>".
    public static function compute(string $payload,string $secret,int $timestamp): string {
        return hash_hmac('sha256',$timestamp.'.'.$payload,$secret);
    }
    public static function parse(string $header): array {
        $t=null; $v1=[];
        foreach(explode(',',$header) as $part){
            $kv=explode('=',$part,2); if(count($kv)!==2) continue;
            $k=trim($kv[0]); $v=trim($kv[1]);
            if($k==='t'&&ctype_digit($v)) $t=(int)$v;
            elseif($k==='v1'&&$v!=='') $v1[]=$v;
        }
        return ['t'=>$t,'v1'=>$v1];
    }
    public static function verify(string $payload,string $header,string $secret,int $now,int $tolerance=300): bool {
        if($secret===''||$header==='') return false;
        $p=self::parse($header); if($p['t']===null||!$p['v1']) return false;
        if(abs($now-$p['t'])>$tolerance) return false;
        $expected=self::compute($payload,$secret,$p['t']);
        foreach($p['v1'] as $sig) if(hash_equals($expected,$sig)) return true;
        return false;
    }
}

final class StripeEvent {
    /** Map a Stripe event to the one shape both adapters apply. Null means "not handled". */
    public static function normalize(array $event): ?array {
        $type=(string)($event['type']??''); $obj=(array)($event['data']['object']??[]);
        $customer=(string)($obj['customer']??'');
        if($customer===''&&!empty($obj['id'])&&str_starts_with((string)$obj['id'],'cus_')) $customer=(string)$obj['id'];
        $meta=(array)($obj['metadata']??[]);
        // Subscription invoices carry metadata on the subscription/parent or the price line.
        foreach([$obj['subscription_details']['metadata']??null,$obj['parent']['subscription_details']['metadata']??null,$obj['lines']['data'][0]['price']['metadata']??null] as $m){
            if(is_array($m)) $meta+=$m;
        }
        $plan=$meta['bd_plan']??($meta['plan']??null); $plan=($plan!==null&&$plan!=='')?(string)$plan:null;
        $userId=isset($meta['bd_user_id'])?(int)$meta['bd_user_id']:(isset($obj['client_reference_id'])?(int)$obj['client_reference_id']:null);
        $at=(int)($event['created']??0);
        $id=(string)($event['id']??'');
        if($id===''||$at===0) return null;
        $kind=null; $status='active'; $until=0;
        switch($type){
            case 'checkout.session.completed':
            case 'checkout.session.async_payment_succeeded':
                if(isset($obj['payment_status'])&&!in_array((string)$obj['payment_status'],['paid','no_payment_required'],true)) return null;
                $kind='checkout.completed'; $status='active'; if($plan===null) $plan='digital';
                break;
            case 'customer.subscription.created':
            case 'customer.subscription.updated':
                $kind='subscription.updated';
                $sub=strtolower((string)($obj['status']??''));
                $status=in_array($sub,['active','trialing'],true)?'active':'expired';
                if(!empty($obj['cancel_at_period_end'])) $status='active'; // still paid until the period ends
                if(!empty($obj['canceled_at'])) $status='expired';
                $until=(int)($obj['current_period_end']??($obj['items']['data'][0]['current_period_end']??0));
                break;
            case 'customer.subscription.deleted':
                $kind='subscription.deleted'; $status='expired';
                break;
            case 'invoice.paid':
            case 'invoice.payment_succeeded':
                $kind='renewal'; $status='active';
                $until=(int)($obj['lines']['data'][0]['period']['end']??($obj['period_end']??($obj['current_period_end']??0)));
                break;
            case 'invoice.payment_failed':
                $kind='payment_failed'; $status='expired';
                break;
            case 'charge.refunded':
                $amt=(int)($obj['amount']??0); $back=(int)($obj['amount_refunded']??0);
                if($amt<=0||$back<$amt) return null;
                $kind='refunded'; $status='expired';
                break;
            default:
                return null;
        }
        $out=['id'=>$id,'kind'=>$kind,'customer'=>$customer,'plan'=>$plan,'status'=>$status,'occurred_at'=>$at,'user_id'=>$userId];
        if($until>0) $out['until']=$until;
        return array_filter($out,fn($v)=>$v!==null);
    }
}

final class StripeBilling implements BillingAdapter {
    // Same contract and convergence rule as BillingFake: last-event-wins per customer by created time.
    // The constructor takes the secret key and an optional transport callable
    //   callable(string $method, string $path, array $params): ?array
    // Null transport means no API call is made; sessions come back as errors.
    private array $state=[]; private array $seen=[];
    public function __construct(private string $secretKey='', private mixed $transport=null) {}
    public function apply(array $event): array {
        $k=(string)($event['customer']??'');
        if($k==='') return ['error'=>'no_customer'];
        $id=(string)($event['id']??'');
        if($id!==''&&isset($this->seen[$id])) return ($this->state[$k]??[])+['duplicate'=>true];
        $prev=$this->state[$k]??null;
        if($prev&&($prev['occurred_at']??0)>($event['occurred_at']??0)) return $prev+['stale'=>true];
        $plan=$event['plan']??null; if($plan===null||$plan==='') $plan=$prev['plan']??'free';
        $this->state[$k]=['plan'=>$plan,'status'=>$event['status']??'active','occurred_at'=>$event['occurred_at']??0,'event_id'=>$id];
        if($id!=='') $this->seen[$id]=true;
        return $this->state[$k];
    }
    public function access(string $customer): string { $s=$this->state[$customer]??null; return ($s&&($s['status']??'')==='active')?'paid':'expired'; }

    /** Params for POST /v1/checkout/sessions with an inline recurring price. Pure and testable. */
    public static function checkoutParams(string $customer,string $plan,int $amount,string $currency,array $urls,array $meta=[],string $period='month'): array {
        $interval=$period==='year'?'year':'month';
        $meta=array_merge(['bd_plan'=>$plan],$meta);
        return [
            'mode'=>'subscription',
            'customer'=>$customer,
            'line_items'=>[ ['price_data'=>['currency'=>strtolower($currency),'unit_amount'=>$amount,'recurring'=>['interval'=>$interval],'product_data'=>['name'=>'Blank Desk '.$plan]], 'quantity'=>1 ] ],
            'success_url'=>(string)($urls['success']??''),
            'cancel_url'=>(string)($urls['cancel']??''),
            'metadata'=>$meta,
            'subscription_data'=>['metadata'=>$meta],
        ];
    }
    /** Params for POST /v1/billing_portal/sessions. Pure and testable. */
    public static function portalParams(string $customer): array { return ['customer'=>$customer]; }

    public function checkout(string $customer,string $plan,array $options=[]): array {
        $amount=(int)($options['amount']??0);
        if($customer===''||$amount<=0) return ['error'=>'no_price'];
        $res=$this->call('checkout/sessions',self::checkoutParams($customer,$plan,$amount,(string)($options['currency']??'usd'),(array)($options['urls']??[]),(array)($options['metadata']??[]),(string)($options['period']??'month')));
        if($res===null||empty($res['url'])) return ['error'=>'api_failed'];
        return ['url'=>(string)$res['url'],'id'=>(string)($res['id']??''),'plan'=>$plan];
    }
    public function portal(string $customer): array {
        if($customer==='') return ['error'=>'no_customer'];
        $res=$this->call('billing_portal/sessions',self::portalParams($customer));
        if($res===null||empty($res['url'])) return ['error'=>'api_failed'];
        return ['url'=>(string)$res['url'],'id'=>(string)($res['id']??'')];
    }
    private function call(string $path,array $params): ?array {
        if($this->transport===null) return null;
        $fn=$this->transport;
        $r=$fn('POST',$path,$params);
        return is_array($r)?$r:null;
    }
}

final class Podcast {
    public static function rss(array $episodes,string $title,string $feedUrl,array $show=[]): string {
        $x='<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:podcast="https://podcastindex.org/namespace/1.0"><channel><title>'.htmlspecialchars($title,ENT_XML1).'</title><link>'.htmlspecialchars($feedUrl,ENT_XML1).'</link>';
        // Spotify and other podcast apps read these channel tags. They are optional for older callers.
        $desc=(string)($show['description']??''); $author=(string)($show['author']??''); if($author==='') $author=$title;
        $cover=(string)($show['cover']??''); $lang=(string)($show['language']??'en'); $cat=(string)($show['category']??'');
        $explicit=!empty($show['explicit'])&&($show['explicit']!=='false')?'true':'false';
        if($desc!=='') $x.='<description>'.htmlspecialchars($desc,ENT_XML1).'</description>';
        $x.='<language>'.htmlspecialchars($lang,ENT_XML1).'</language><itunes:author>'.htmlspecialchars($author,ENT_XML1).'</itunes:author><itunes:explicit>'.$explicit.'</itunes:explicit><itunes:type>episodic</itunes:type>';
        if($cover!=='') $x.='<itunes:image href="'.htmlspecialchars($cover,ENT_XML1).'"/>';
        if($cat!=='') $x.='<itunes:category text="'.htmlspecialchars($cat,ENT_XML1).'"/>';
        foreach($episodes as $e){
            $x.='<item><title>'.htmlspecialchars((string)$e['title'],ENT_XML1).'</title><guid isPermaLink="false">'.htmlspecialchars((string)$e['guid'],ENT_XML1).'</guid><enclosure url="'.htmlspecialchars((string)$e['audio_url'],ENT_XML1).'" length="'.(int)($e['bytes']??0).'" type="'.htmlspecialchars((string)($e['mime']??'audio/mpeg'),ENT_XML1).'"/><itunes:duration>'.(int)($e['duration']??0).'</itunes:duration><itunes:explicit>'.$explicit.'</itunes:explicit>';
            $epCover=(string)($e['cover']??''); if($epCover==='') $epCover=$cover; if($epCover!=='') $x.='<itunes:image href="'.htmlspecialchars($epCover,ENT_XML1).'"/>';
            if(($e['published_at']??'')!==''){ $ts=strtotime((string)$e['published_at'].' UTC'); if($ts) $x.='<pubDate>'.gmdate('D, d M Y H:i:s',$ts).' GMT</pubDate>'; }
            if(($e['description']??'')!=='') $x.='<description>'.htmlspecialchars((string)$e['description'],ENT_XML1).'</description><itunes:summary>'.htmlspecialchars((string)$e['description'],ENT_XML1).'</itunes:summary>';
            if(($e['transcript_url']??'')!=='') $x.='<podcast:transcript url="'.htmlspecialchars((string)$e['transcript_url'],ENT_XML1).'" type="'.htmlspecialchars((string)($e['transcript_type']??'text/plain'),ENT_XML1).'"/>';
            $x.='</item>';
        }
        return $x.'</channel></rss>';
    }
}

final class Ads {
    public static function select(array $campaigns,array $ctx,bool $consent): ?array {
        if(!$consent) return null;
        foreach($campaigns as $c){ if(($c['edition']??'')&&$c['edition']!==($ctx['edition']??''))continue; if(($c['language']??'')&&$c['language']!==($ctx['language']??''))continue; if(($c['section']??'')&&$c['section']!==($ctx['section']??''))continue; if(!empty($c['active'])) return $c; }
        return null;
    }
}

final class Blocks {
    public static function fromHermes(array $blocks): array { // safe conversion, typography via allowlist tokens only
        $allowed=['paragraph','heading','quote','pullquote','image','gallery','caption','table','timeline','correction','related','interview','embed'];
        $out=[];
        foreach($blocks as $b){ $t=$b['type']??''; if(!in_array($t,$allowed,true)) continue; if(isset($b['html'])) continue; // never inject HTML
            $out[]=['type'=>$t,'text'=>isset($b['text'])?strip_tags((string)$b['text']):'','media_id'=>isset($b['media_id'])?(int)$b['media_id']:0,'placement'=>in_array($b['placement']??'', ['after_lead','inline','after_article'],true)?$b['placement']:'inline','style'=>in_array($b['presentation']??'', ['standard','drop_cap'],true)?$b['presentation']:'standard'];
        }
        return $out;
    }
}

final class Issues {
    public static function display(int $volume,int $number,string $locale): string {
        return match($locale){ 'hu'=>"I. évfolyam · {$number}. lapszám", default=>"Volume {$volume} · No. {$number}" };
    }
}

final class Privacy {
    public static function canErase(array $req): bool { return !empty($req['verified']) && !empty($req['token_valid']) && ($req['method']??'')!=='email_only'; }
    public static function unsubscribeDeletesAccount(): bool { return false; }
}
final class SocialJobs {
    public static function makeJob(array $story,string $provider,string $canonicalUrl): array { return ['kind'=>'social_post','provider'=>$provider,'target'=>$canonicalUrl,'status'=>'queued','live_send'=>false,'edition'=>$story['edition']??'','language'=>$story['language']??'']; }
}
final class VideoConsent {
    public static function canEmbed(bool $consent,string $providerId): bool { return $consent && trim($providerId)!==''; }
}
final class Sitemaps {
    public const NEWS_WINDOW_DAYS=2; public const NEWS_MAX_PER_FILE=1000; public const REGULAR_MAX_PER_FILE=5000;
    public static function eligible(array $story): bool { return ($story['status']??'')==='published' && empty($story['noindex']) && empty($story['redirect']); }
}
final class Canonical {
    public static function conflict(array $stories,string $edition,string $language,string $section,string $slug,int $selfId): bool {
        foreach($stories as $s){ if(($s['id']??0)===$selfId) continue; if(($s['status']??'')!=='published') continue; if(($s['edition']??'')===$edition&&($s['language']??'')===$language&&($s['primary_section']??'')===$section&&($s['slug']??'')===$slug) return true; } return false;
    }
}
final class Redirects {
    public static function make(string $from,string $to): array { return ['from'=>$from,'to'=>$to,'code'=>301]; }
}
final class Plans {
    public const PAID=['digital','premium','annual'];
    public static function isPaid(?string $plan,string $status): bool { return $status==='active' && in_array((string)$plan,self::PAID,true); }
    public static function label(?string $plan,string $status): string { return self::isPaid($plan,$status)?'paid':($status==='expired'?'expired':'free'); }
}

final class Prefs {
    // Three reader themes, kept as simple values 1, 2, 3 (traditional, light, dark).
    public const THEMES=['1'=>'traditional','2'=>'light','3'=>'dark'];
    // Local-to-Global news mix: balanced, local first, or global first.
    public const MIXES=['balanced'=>'balanced','local'=>'local','global'=>'global'];
    public const DEFAULT=['theme'=>'1','language'=>'','edition'=>'','mix'=>'balanced'];
    public const COOKIE='bd_prefs';
    public static function sanitize(array $in): array {
        $theme=(string)($in['theme']??'1'); if(!isset(self::THEMES[$theme])) $theme='1';
        $lang=strtolower((string)($in['language']??'')); if(!preg_match('/^[a-z]{2}(-[a-z]{2})?$/',$lang)) $lang='';
        $edition=strtolower((string)($in['edition']??'')); if(!preg_match('/^[a-z0-9-]{0,32}$/',$edition)) $edition='';
        $mix=(string)($in['mix']??'balanced'); if(!isset(self::MIXES[$mix])) $mix='balanced';
        return ['theme'=>$theme,'language'=>$lang,'edition'=>$edition,'mix'=>$mix];
    }
    public static function encode(array $prefs): string { return json_encode(self::sanitize($prefs),JSON_UNESCAPED_UNICODE) ?: '{}'; }
    public static function decode(?string $raw): array {
        if($raw===null||$raw==='') return self::DEFAULT;
        $json=json_decode(rawurldecode($raw),true);
        return is_array($json)?self::sanitize($json):self::DEFAULT;
    }
    public static function themeName(string $theme): string { return self::THEMES[$theme]??self::THEMES['1']; }
    public static function mixName(string $mix): string { return self::MIXES[$mix]??self::MIXES['balanced']; }
}

final class Retention {
    // Policy in days. 0 means "keep for ever" for that data class.
    public const DEFAULTS=['audit_days'=>180,'jobs_days'=>30,'newsletter_unconfirmed_days'=>7,'privacy_requests_days'=>30,'inactive_anonymize_days'=>0];
    public static function policy(array $saved): array { $out=self::DEFAULTS; foreach(self::DEFAULTS as $k=>$v){ if(isset($saved[$k]) && is_numeric($saved[$k])) $out[$k]=max(0,(int)$saved[$k]); } return $out; }
    public static function expired(int $createdTs,int $days,int $now): bool { return $days>0 && $createdTs < ($now - $days*86400); }
    public static function anonymizeEmail(int $id): string { return 'deleted+'.$id.'@example.invalid'; }
    public static function anonymizedName(int $id): string { return 'Reader '.$id; }
}

final class ExportVerify {
    public static function counts(array $data): array { $o=[]; foreach($data as $k=>$v) $o[$k]=is_array($v)?count($v):$v; return $o; }
    public static function sameCounts(array $a,array $b): bool { return self::counts($a)===self::counts($b); }
}

final class Search {
    public const FIELDS=['edition','language','primary_section','status','story_group','paywall_status','issue','author','noindex'];
    /** Cursor-based, field-allowlisted search. Callers must pre-filter by read permission. */
    public static function filter(array $stories,array $q): array {
        $out=[];
        foreach($stories as $s){ $ok=true;
            foreach(self::FIELDS as $f) if(isset($q[$f])&&$q[$f]!==''&&($s[$f]??null)!==$q[$f]){$ok=false;break;}
            if($ok&&!empty($q['keywords'])){ $hay=mb_strtolower(($s['title']??'').' '.($s['lead']??''),'UTF-8'); if(!str_contains($hay,mb_strtolower((string)$q['keywords'],'UTF-8'))) $ok=false; }
            if($ok) $out[]=$s; }
        usort($out,fn($a,$b)=>($b['updated_at']??0)<=>($a['updated_at']??0));
        $cursor=$q['cursor']??null; $limit=(int)($q['limit']??20); if($limit<1||$limit>100) $limit=20;
        if($cursor) $out=array_values(array_filter($out,fn($s)=>($s['updated_at']??0)<(int)$cursor));
        $page=array_slice($out,0,$limit);
        return ['items'=>$page,'next_cursor'=>$page?($page[count($page)-1]['updated_at']??null):null];
    }
}


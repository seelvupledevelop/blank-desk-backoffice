<?php
/** AI provider layer: configurable HTTP provider (OpenAI-compatible) plus a deterministic local stub. */
declare(strict_types=1);
defined('ABSPATH')||exit;

interface BdNewsAiProvider {
    public function id(): string;
    /**
     * Rewrite one source item for one desk language.
     * Returns ['title'=>string,'lead'=>string,'body'=>string].
     */
    public function rewrite(array $item, string $language, array $desk): array;
}

/** Read provider settings from env first, then option, then filter. */
function bd_news_ai_config(): array {
    $env=fn(string $k,string $d='')=>((string)getenv($k)!==''?(string)getenv($k):$d);
    $opt=function(string $k,string $d=''): string {
        $v=get_option($k,null);
        return (is_scalar($v) && (string)$v!=='')?(string)$v:$d;
    };
    $cfg=[
        'provider'=>strtolower(trim($env('BD_AI_PROVIDER',$opt('bd_ai_provider','auto')))),
        'base_url'=>trim($env('BD_AI_BASE_URL',$opt('bd_ai_base_url',''))),
        'model'=>trim($env('BD_AI_MODEL',$opt('bd_ai_model',''))),
        'api_key'=>trim($env('BD_AI_API_KEY',$opt('bd_ai_api_key',''))),
        'timeout'=>(int)($env('BD_AI_TIMEOUT',$opt('bd_ai_timeout','45'))),
    ];
    if ($cfg['provider']==='' || $cfg['provider']==='auto') $cfg['provider']='auto';
    if ($cfg['timeout']<5) $cfg['timeout']=45;
    $filtered=apply_filters('bd_ai_config',$cfg);
    return is_array($filtered)?$filtered:$cfg;
}

/** Deterministic local stub. No network, no key. The output is clearly marked with the stub language. */
final class BdNewsStubAiProvider implements BdNewsAiProvider {
    private const LABELS=[
        'en'=>'Local report','it'=>'Cronaca locale','fr'=>'Reportage local','de'=>'Lokalbericht','es'=>'Crónica local',
        'pt'=>'Reportagem local','nl'=>'Lokaal verslag','sv'=>'Lokal rapport','no'=>'Lokal rapport','da'=>'Lokal rapport',
        'fi'=>'Paikallinen raportti','pl'=>'Raport lokalny','cs'=>'Místní zpráva','hu'=>'Helyi riport','el'=>'Τοπικό ρεπορτάζ',
        'tr'=>'Yerel haber','ru'=>'Местный репортаж','ja'=>'ローカルレポート','ko'=>'지역 보도','zh'=>'本地报道','ar'=>'تقرير محلي',
    ];

    public function id(): string { return 'stub'; }

    public function rewrite(array $item, string $language, array $desk): array {
        $url=(string)($item['url']??'');
        if (str_contains($url,'/_fail/')) throw new RuntimeException('forced failure (stub provider): '.$url);
        $lang=strtolower(trim($language));
        if ($lang==='') $lang='en';
        $label=self::LABELS[$lang]??('Local report ['.$lang.']');
        $city=(string)($desk['city']??'');
        if ($city==='') $city=(string)($desk['segment']??($desk['code']??''));
        $title=trim((string)($item['title']??''));
        $rest=$title;
        $pos=strpos($title,': ');
        if ($pos!==false) $rest=substr($title,$pos+2);
        $summary=trim((string)($item['summary']??''));
        $source=trim((string)($item['source_name']??''));
        if ($source==='') $source='local source';
        $outTitle=mb_substr($label.' — '.$rest,0,480);
        $lead=mb_substr($label.' ('.$lang.'), '.$city.': '.$rest,0,600);
        $body=$lead."\n\n".($summary!==''?$summary:($label.' ('.$lang.').'))
            ."\n\n".'Source: '.$source.' — '.$url;
        return ['title'=>$outTitle,'lead'=>$lead,'body'=>$body];
    }
}

/** OpenAI-compatible HTTP provider: POST {base_url}/chat/completions with the key from env. */
final class BdNewsHttpAiProvider implements BdNewsAiProvider {
    public function __construct(private array $cfg) {}

    public function id(): string { return 'http:'.((string)($this->cfg['model']??'')?:'default'); }

    public function rewrite(array $item, string $language, array $desk): array {
        $url=(string)($item['url']??'');
        if (str_contains($url,'/_fail/')) throw new RuntimeException('forced failure (http provider): '.$url);
        $base=rtrim((string)($this->cfg['base_url']??''),'/');
        $key=(string)($this->cfg['api_key']??'');
        $model=(string)($this->cfg['model']??'');
        if ($base==='' || $key==='' || $model==='') throw new RuntimeException('AI provider is not configured (BD_AI_BASE_URL, BD_AI_MODEL, BD_AI_API_KEY)');
        $endpoint=str_ends_with($base,'/chat/completions')?$base:$base.'/chat/completions';
        $system='You are a local news editor for a city desk. Rewrite the source item as a short original news report. '
            .'Do not copy sentences. Keep facts from the source. Return ONLY JSON with keys title, lead, body (body paragraphs separated by a blank line).';
        $payload=[
            'model'=>$model,
            'temperature'=>0.3,
            'messages'=>[
                ['role'=>'system','content'=>$system],
                ['role'=>'user','content'=>wp_json_encode([
                    'desk'=>(string)($desk['code']??''),
                    'city'=>(string)($desk['city']??''),
                    'language'=>$language,
                    'title'=>(string)($item['title']??''),
                    'summary'=>(string)($item['summary']??''),
                    'source_name'=>(string)($item['source_name']??''),
                    'source_url'=>$url,
                ])],
            ],
        ];
        $resp=wp_remote_post($endpoint,[
            'timeout'=>(int)($this->cfg['timeout']??45),
            'headers'=>['Authorization'=>'Bearer '.$key,'Content-Type'=>'application/json'],
            'body'=>wp_json_encode($payload),
        ]);
        if (is_wp_error($resp)) throw new RuntimeException('AI request failed: '.$resp->get_error_message());
        $code=(int)wp_remote_retrieve_response_code($resp);
        if ($code<200 || $code>=300) throw new RuntimeException('AI HTTP '.$code.': '.substr((string)wp_remote_retrieve_body($resp),0,400));
        $data=json_decode((string)wp_remote_retrieve_body($resp),true);
        $content=(string)($data['choices'][0]['message']['content']??'');
        $content=trim(preg_replace('/^```(?:json)?\s*|\s*```$/i','',trim($content))??'');
        $out=json_decode($content,true);
        if (!is_array($out) && preg_match('/\{.*\}/s',$content,$m)) $out=json_decode($m[0],true);
        if (!is_array($out)) throw new RuntimeException('AI response is not JSON: '.substr($content,0,200));
        $title=trim((string)($out['title']??''));
        $lead=trim((string)($out['lead']??''));
        $body=trim((string)($out['body']??''));
        if ($title==='' || $lead==='' || $body==='') throw new RuntimeException('AI JSON is missing title, lead or body');
        return ['title'=>mb_substr($title,0,480),'lead'=>$lead,'body'=>$body];
    }
}

/** Resolve the active provider. With no key or no base URL the deterministic stub runs. */
function bd_news_ai_provider(): BdNewsAiProvider {
    $cfg=bd_news_ai_config();
    $mode=(string)($cfg['provider']??'auto');
    $hasKey=(string)($cfg['api_key']??'')!=='' && (string)($cfg['base_url']??'')!=='' && (string)($cfg['model']??'')!=='';
    if ($mode==='stub') $p=new BdNewsStubAiProvider();
    elseif ($mode==='http') $p=new BdNewsHttpAiProvider($cfg);
    else $p=$hasKey?new BdNewsHttpAiProvider($cfg):new BdNewsStubAiProvider();
    $filtered=apply_filters('bd_news_ai_provider',$p,$cfg);
    return $filtered instanceof BdNewsAiProvider?$filtered:$p;
}

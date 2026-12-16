<?php
/**
 * Local Naive Bayes model: tokenizer, seed corpus loader, training and scoring.
 * Token counts live in bd_spam_tokens. No data leaves this site.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/**
 * Turn text into lower-case word tokens and word-pair tokens.
 * The first 250 words are used so one very long message cannot dominate a score.
 */
function bd_spam_tokenize(string $text): array {
    $text=html_entity_decode(wp_strip_all_tags($text),ENT_QUOTES|ENT_HTML5,'UTF-8');
    $text=bd_spam_lower($text);
    $words=[];
    if(preg_match_all('/[\p{L}\p{N}]+/u',$text,$m)!==false) $words=$m[0];
    if(count($words)>250) $words=array_slice($words,0,250);
    $tokens=[];
    $prev='';
    foreach($words as $word){
        $word=(string)$word;
        $len=function_exists('mb_strlen')?mb_strlen($word,'UTF-8'):strlen($word);
        if($len<2||$len>40){ $prev=''; continue; }
        $tokens[]=$word;
        if($prev!==''){
            $bigram='b:'.$prev.'_'.$word;
            $bigram=bd_spam_truncate($bigram,64);
            $tokens[]=$bigram;
        }
        $prev=$word;
    }
    return $tokens;
}

/** Token => occurrence count for one document. Each token is capped at 4. */
function bd_spam_token_counts(array $tokens): array {
    $counts=array_count_values($tokens);
    foreach($counts as $token=>$count) $counts[$token]=min(4,(int)$count);
    return $counts;
}

function bd_spam_model(): array {
    $defaults=['doc_spam'=>0,'doc_ham'=>0,'total_spam'=>0,'total_ham'=>0,'seed_version'=>0,'updated_at'=>''];
    $m=get_option('bd_spam_model',[]);
    if(!is_array($m)) $m=[];
    $m=array_merge($defaults,$m);
    foreach(['doc_spam','doc_ham','total_spam','total_ham','seed_version'] as $k) $m[$k]=(int)$m[$k];
    $m['updated_at']=(string)$m['updated_at'];
    return $m;
}

function bd_spam_table_exists(string $table): bool {
    global $wpdb;
    return (string)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$table))===$table;
}

/**
 * Add token counts and document counts to the model in batches.
 * One INSERT ... ON DUPLICATE KEY UPDATE per 150 tokens keeps training cheap.
 */
function bd_spam_apply_counts(array $spamCounts,array $hamCounts,int $docSpam,int $docHam,int $totalSpam,int $totalHam,bool $seeded=false): bool {
    global $wpdb;
    $table=bd_spam_table_tokens();
    $all=array_values(array_unique(array_merge(array_keys($spamCounts),array_keys($hamCounts))));
    if($all===[]) return false;
    $now=bd_spam_utc_now();
    foreach(array_chunk($all,150) as $chunk){
        $place=[]; $vals=[];
        foreach($chunk as $token){
            $place[]='(%s,%d,%d,%s)';
            $vals[]=(string)$token;
            $vals[]=(int)($spamCounts[$token]??0);
            $vals[]=(int)($hamCounts[$token]??0);
            $vals[]=$now;
        }
        $sql="INSERT INTO $table (token,spam,ham,updated_at) VALUES ".implode(',',$place)
            ." ON DUPLICATE KEY UPDATE spam=spam+VALUES(spam),ham=ham+VALUES(ham),updated_at=VALUES(updated_at)";
        $ok=$wpdb->query($wpdb->prepare($sql,$vals));
        if($ok===false){
            error_log('Blank Desk Anti-Spam: model write failed: '.substr((string)$wpdb->last_error,0,200));
            return false;
        }
    }
    $meta=bd_spam_model();
    $meta['doc_spam']+=$docSpam;
    $meta['doc_ham']+=$docHam;
    $meta['total_spam']+=$totalSpam;
    $meta['total_ham']+=$totalHam;
    if($seeded) $meta['seed_version']=BD_SPAM_SEED_VERSION;
    $meta['updated_at']=$now;
    update_option('bd_spam_model',$meta,false);
    return true;
}

/** Load the built-in corpus into an empty model. */
function bd_spam_seed_model(): bool {
    global $wpdb;
    $table=bd_spam_table_tokens();
    if(!bd_spam_table_exists($table)) return false;
    $corpus=require __DIR__.'/seed.php';
    if(!is_array($corpus)) return false;
    $spamCounts=[]; $hamCounts=[]; $totalSpam=0; $totalHam=0;
    $spamDocs=(array)($corpus['spam']??[]); $hamDocs=(array)($corpus['ham']??[]);
    foreach($spamDocs as $text){
        $counts=bd_spam_token_counts(bd_spam_tokenize((string)$text));
        foreach($counts as $token=>$count){ $spamCounts[$token]=($spamCounts[$token]??0)+$count; $totalSpam+=$count; }
    }
    foreach($hamDocs as $text){
        $counts=bd_spam_token_counts(bd_spam_tokenize((string)$text));
        foreach($counts as $token=>$count){ $hamCounts[$token]=($hamCounts[$token]??0)+$count; $totalHam+=$count; }
    }
    $wpdb->query("TRUNCATE TABLE $table");
    delete_option('bd_spam_model');
    return bd_spam_apply_counts($spamCounts,$hamCounts,count($spamDocs),count($hamDocs),$totalSpam,$totalHam,true);
}

/** Seed only when there is nothing to train on yet. */
function bd_spam_seed_if_empty(): bool {
    global $wpdb;
    $table=bd_spam_table_tokens();
    if(!bd_spam_table_exists($table)) return false;
    $tokens=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table");
    $meta=bd_spam_model();
    if($tokens>0||$meta['doc_spam']>0||$meta['doc_ham']>0) return false;
    return bd_spam_seed_model();
}

/** Throw away all learned data and reload the built-in corpus. */
function bd_spam_model_reset(): bool {
    $ok=bd_spam_seed_model();
    if($ok) bd_spam_audit('spam:model','reset','ok');
    return $ok;
}

/** Learn one labelled document. Returns true when the model changed. */
function bd_spam_train(string $text,string $label): bool {
    $label=$label==='spam'?'spam':'ham';
    $counts=bd_spam_token_counts(bd_spam_tokenize($text));
    if($counts===[]) return false;
    $total=array_sum($counts);
    if($total<1) return false;
    if($label==='spam') return bd_spam_apply_counts($counts,[],1,0,(int)$total,0);
    return bd_spam_apply_counts([],$counts,0,1,0,(int)$total);
}

/**
 * Score text with the token model. Returns log odds and the strongest spam words.
 * Unseen tokens contribute no evidence; seen tokens use Laplace smoothing.
 */
function bd_spam_nb_score(string $text): array {
    global $wpdb;
    $tokens=bd_spam_tokenize($text);
    if($tokens===[]) return ['log_odds'=>0.0,'top'=>[],'known'=>0,'prior'=>0.0];
    $counts=bd_spam_token_counts($tokens);
    $meta=bd_spam_model();
    $V=(int)$wpdb->get_var('SELECT COUNT(*) FROM '.bd_spam_table_tokens());
    if($V<1||($meta['doc_spam']+$meta['doc_ham'])<1) return ['log_odds'=>0.0,'top'=>[],'known'=>0,'prior'=>0.0];
    $totS=max(1,$meta['total_spam']); $totH=max(1,$meta['total_ham']);
    $prior=log(($meta['doc_spam']+1)/($meta['doc_ham']+1));
    $prior=max(-1.5,min(1.5,$prior));
    $table=bd_spam_table_tokens();
    $rows=[];
    foreach(array_chunk(array_keys($counts),200) as $chunk){
        $place=implode(',',array_fill(0,count($chunk),'%s'));
        $sql="SELECT token,spam,ham FROM $table WHERE token IN ($place)";
        $got=$wpdb->get_results($wpdb->prepare($sql,$chunk),OBJECT_K);
        if(is_array($got)) $rows+=$got;
    }
    $log=$prior;
    $scores=[];
    foreach($counts as $token=>$n){
        $row=$rows[$token]??null;
        if(!$row) continue;
        $sc=(int)$row->spam; $hc=(int)$row->ham;
        if(($sc+$hc)===0) continue;
        $ps=($sc+1)/($totS+$V);
        $ph=($hc+1)/($totH+$V);
        $llr=log($ps/$ph);
        $llr=max(-2.5,min(2.5,$llr));
        $weight=$llr*min(3,(int)$n);
        $log+=$weight;
        $scores[$token]=['llr'=>$llr,'weight'=>$weight];
    }
    $log=max(-6.0,min(6.0,$log));
    uasort($scores,static fn(array $a,array $b): int=>$b['weight']<=>$a['weight']);
    $top=[];
    foreach($scores as $token=>$s){
        if(count($top)>=6) break;
        if($s['weight']<0.6) break;
        if(str_starts_with((string)$token,'b:')) continue;
        $top[]=(string)$token;
    }
    return ['log_odds'=>round($log,4),'top'=>$top,'known'=>count($rows),'prior'=>round($prior,3)];
}

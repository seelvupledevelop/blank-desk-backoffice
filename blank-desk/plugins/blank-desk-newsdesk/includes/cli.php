<?php
/** WP-CLI entry point: wp bd-news intake|run-desk|run-all|worker|status|reviews|roster|purge|install */
declare(strict_types=1);
defined('ABSPATH')||exit;

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('bd-news', function(array $args, array $assoc): void {
        $cmd=(string)($args[0] ?? 'status');
        $flag=fn(string $k,bool $d=false): bool=>array_key_exists($k,$assoc) && $assoc[$k]!==false && $assoc[$k]!=='0';
        try {
            if ($cmd==='intake') {
                $file=(string)($assoc['file'] ?? '');
                if ($file==='') WP_CLI::error('usage: wp bd-news intake --file=<story.json> [--job-key=<key>] [--no-run]');
                if (!is_file($file) || !is_readable($file)) WP_CLI::error('story JSON file not found or not readable: '.$file);
                $raw=(string)file_get_contents($file);
                $r=bd_news_intake_import($raw,[
                    'source'=>'cli',
                    'job_key'=>(string)($assoc['job-key'] ?? ''),
                    'process'=>!$flag('no-run'),
                ]);
                if (empty($r['ok'])) {
                    WP_CLI::line(sprintf('intake status=%s error=%s',(string)($r['status']??'error'),str_replace("\n",' ',(string)($r['error']??'unknown'))));
                    WP_CLI::halt(1);
                }
                WP_CLI::line(sprintf('intake status=%s id=%d hash=%s job_id=%d draft_id=%d post_id=%d message=%s',
                    (string)$r['status'],(int)$r['id'],(string)$r['hash'],(int)$r['job_id'],(int)$r['draft_id'],(int)$r['post_id'],(string)($r['message']??'')));
                return;
            }
            if ($cmd==='run-desk') {
                $desk=(string)($assoc['desk'] ?? '');
                if ($desk==='') WP_CLI::error('usage: wp bd-news run-desk --desk=<code> [--day=YYYY-MM-DD] [--limit=20] [--concurrency=6]');
                $r=bd_news_run_desk([
                    'desk'=>$desk,
                    'day'=>(string)($assoc['day'] ?? gmdate('Y-m-d')),
                    'limit'=>(int)($assoc['limit'] ?? BD_NEWS_QUOTA),
                    'concurrency'=>(int)($assoc['concurrency'] ?? 6),
                    'lease'=>(int)($assoc['lease'] ?? 120),
                    'backoff'=>(int)($assoc['backoff'] ?? 2),
                    'latency-ms'=>(int)($assoc['latency-ms'] ?? 0),
                    'timeout'=>(int)($assoc['timeout'] ?? 300),
                ]);
                bd_news_cli_print_run($r);
                if ($r['exit_code']!==0) WP_CLI::halt($r['exit_code']);
                return;
            }
            if ($cmd==='run-all') {
                $r=bd_news_run_all([
                    'desks'=>(string)($assoc['desks'] ?? 'roster'),
                    'day'=>(string)($assoc['day'] ?? gmdate('Y-m-d')),
                    'limit'=>(int)($assoc['limit'] ?? BD_NEWS_QUOTA),
                    'concurrency'=>(int)($assoc['concurrency'] ?? 12),
                    'stagger-ms'=>(int)($assoc['stagger-ms'] ?? 30000),
                    'lease'=>(int)($assoc['lease'] ?? 120),
                    'backoff'=>(int)($assoc['backoff'] ?? 2),
                    'latency-ms'=>(int)($assoc['latency-ms'] ?? 0),
                    'timeout'=>(int)($assoc['timeout'] ?? 600),
                ]);
                $s=$r['summary'];
                WP_CLI::line(sprintf('run-all day=%s desks=%d limit=%d stagger_ms=%d concurrency=%d', $r['day'], count($r['desks']), $r['limit'], $r['stagger_ms'], count($r['workers'])));
                foreach ($r['per_desk'] as $desk=>$row) {
                    WP_CLI::line(sprintf('desk=%s status=%s languages=%s kept_local=%d nearby=%d global=%d shortfall=%d stories=%d versions=%d',
                        $desk,$row['status'],$row['languages'],$row['kept_local'],$row['from_nearby'],$row['from_global'],
                        $row['shortfall'],$row['published_stories'],$row['published_versions']));
                }
                WP_CLI::line(sprintf('TOTAL jobs total=%d done=%d failed=%d pending=%d stale_leases=%d workers_seen=%d reviews_open=%d stories_published=%d versions_published=%d',
                    $s['jobs_total'],$s['jobs_done'],$s['jobs_failed'],$s['jobs_pending'],$s['stale_leases'],$s['workers'],
                    $s['reviews_open'],$s['stories_published'],$s['versions_published']));
                foreach ($r['workers'] as $w) if ($w['code']!==0 || trim($w['output'])!=='') WP_CLI::line('worker exit='.$w['code'].' '.$w['output']);
                if ($r['exit_code']!==0) WP_CLI::halt($r['exit_code']);
                return;
            }
            if ($cmd==='worker') {
                $res=bd_news_worker_loop([
                    'stage'=>(string)($assoc['stage'] ?? 'any'),
                    'desk'=>(string)($assoc['desk'] ?? ''),
                    'day'=>(string)($assoc['day'] ?? ''),
                    'lease'=>(int)($assoc['lease'] ?? 120),
                    'backoff'=>(int)($assoc['backoff'] ?? 2),
                    'latency-ms'=>(int)($assoc['latency-ms'] ?? 0),
                    'idle-timeout'=>(int)($assoc['idle-timeout'] ?? 120),
                    'idle-ms'=>(int)($assoc['idle-ms'] ?? 100),
                    'max-jobs'=>(int)($assoc['max-jobs'] ?? 0),
                    'lock-retry-ms'=>(int)($assoc['lock-retry-ms'] ?? 250),
                ]);
                WP_CLI::line(wp_json_encode($res));
                return;
            }
            if ($cmd==='status') {
                $desk=(string)($assoc['desk'] ?? '');
                $day=(string)($assoc['day'] ?? '');
                $s=bd_news_run_summary($desk,$day);
                WP_CLI::line(sprintf('status desk=%s day=%s items=%d drafts=%d stories_published=%d versions_published=%d',
                    $desk!==''?$desk:'*',$day!==''?$day:'*',$s['items'],$s['drafts'],$s['stories_published'],$s['versions_published']));
                foreach ($s['job_counts'] as $k=>$n) WP_CLI::line('job '.$k.'='.$n);
                WP_CLI::line(sprintf('jobs total=%d done=%d failed=%d pending=%d stale_leases=%d workers_seen=%d reviews_open=%d locks_held=%d',
                    $s['jobs_total'],$s['jobs_done'],$s['jobs_failed'],$s['jobs_pending'],$s['stale_leases'],$s['workers'],
                    $s['reviews_open'],$s['locks_held']));
                if ($s['day_log']) {
                    $d=$s['day_log'];
                    WP_CLI::line(sprintf('day desk=%s day=%s quota=%d status=%s fetched=%d dup_url=%d dup_text=%d unique=%d kept_local=%d nearby=%d global=%d over_quota=%d shortfall=%d published_stories=%d published_versions=%d',
                        $d['desk'],$d['day'],$d['quota'],$d['status'],$d['fetched'],$d['dup_url'],$d['dup_text'],$d['unique_items'],
                        $d['kept_local'],$d['from_nearby'],$d['from_global'],$d['over_quota'],$d['shortfall'],$d['published_stories'],$d['published_versions']));
                }
                return;
            }
            if ($cmd==='reviews') {
                global $wpdb;
                $t=bd_news_table('reviews');
                if (isset($assoc['resolve']) && (int)$assoc['resolve']>0) {
                    $id=(int)$assoc['resolve'];
                    $wpdb->query($wpdb->prepare("UPDATE $t SET status='resolved', resolved_at=NOW(), resolved_by=%s WHERE id=%d",'cli',$id));
                    WP_CLI::line('resolved review '.$id.', rows='.(int)$wpdb->rows_affected);
                    return;
                }
                $desk=(string)($assoc['desk'] ?? '');
                $day=(string)($assoc['day'] ?? '');
                $sql="SELECT * FROM $t WHERE status='open'"; $p=[];
                if ($desk!==''){ $sql.=' AND desk=%s'; $p[]=$desk; }
                if ($day!=='' ){ $sql.=' AND day=%s'; $p[]=$day; }
                $sql.=' ORDER BY id ASC';
                $rows=$wpdb->get_results($p?$wpdb->prepare($sql,...$p):$sql,ARRAY_A);
                WP_CLI::line('open reviews='.count((array)$rows));
                foreach ((array)$rows as $row) {
                    WP_CLI::line(sprintf('review id=%d job=%d desk=%s day=%s stage=%s attempts=%d error=%s url=%s',
                        $row['id'],$row['job_id'],$row['desk'],$row['day'],$row['stage'],$row['attempts'],
                        str_replace("\n",' ',mb_substr((string)$row['error'],0,200)),$row['source_url']));
                }
                return;
            }
            if ($cmd==='roster') {
                $v=bd_news_validate_roster();
                foreach ($v['desks'] as $row) {
                    WP_CLI::line(sprintf('desk=%s country=%s city=%s languages=%s urls=%s',
                        $row['code'],$row['country'],$row['city'],implode(',',$row['languages']),implode(' ',array_values($row['urls']))));
                }
                WP_CLI::line('roster count='.count($v['desks']).' ok='.($v['ok']?'yes':'no'));
                if (!$v['ok']) {
                    foreach ($v['errors'] as $e) WP_CLI::line('ERROR '.$e);
                    WP_CLI::halt(1);
                }
                return;
            }
            if ($cmd==='purge') {
                $desk=(string)($assoc['desk'] ?? '');
                $day=(string)($assoc['day'] ?? '');
                if ($desk==='' || $day==='') WP_CLI::error('usage: wp bd-news purge --desk=<code> --day=YYYY-MM-DD');
                $r=bd_news_purge($desk,$day);
                WP_CLI::line(sprintf('purged desk=%s day=%s posts_deleted=%d drafts=%d items=%d jobs=%d reviews=%d days=%d',
                    $r['desk'],$r['day'],$r['posts_deleted'],$r['drafts'],$r['items'],$r['jobs'],$r['reviews'],$r['days']));
                return;
            }
            if ($cmd==='install') {
                bd_news_install($flag('force'));
                WP_CLI::line('newsdesk tables installed, db version '.get_option('bd_news_db_version','?'));
                return;
            }
            WP_CLI::error('unknown command: '.$cmd.' (use intake, run-desk, run-all, worker, status, reviews, roster, purge, install)');
        } catch (Throwable $e) {
            WP_CLI::error($e->getMessage());
        }
    });
}

/** Print the run-desk report lines. */
function bd_news_cli_print_run(array $r): void {
    $s=$r['summary'];
    $d=$s['day_log'] ?: [];
    WP_CLI::line(sprintf('run-desk desk=%s day=%s languages=%s exit=%d enqueued_collect=%s',
        $r['desk'],$r['day'],implode(',',$r['languages']),$r['exit_code'],!empty($r['enqueued']['inserted'])?'new':'existing'));
    WP_CLI::line(sprintf('quota=%d status=%s fetched=%d dup_url=%d dup_text=%d unique=%d kept_local=%d from_nearby=%d from_global=%d over_quota=%d shortfall=%d',
        (int)($d['quota']??0),(string)($d['status']??'missing'),(int)($d['fetched']??0),(int)($d['dup_url']??0),(int)($d['dup_text']??0),
        (int)($d['unique_items']??0),(int)($d['kept_local']??0),(int)($d['from_nearby']??0),(int)($d['from_global']??0),
        (int)($d['over_quota']??0),(int)($d['shortfall']??0)));
    WP_CLI::line(sprintf('items=%d drafts=%d stories_published=%d versions_published=%d',
        $s['items'],$s['drafts'],$s['stories_published'],$s['versions_published']));
    WP_CLI::line(sprintf('jobs total=%d done=%d failed=%d pending=%d stale_leases=%d workers_seen=%d reviews_open=%d locks_held=%d',
        $s['jobs_total'],$s['jobs_done'],$s['jobs_failed'],$s['jobs_pending'],$s['stale_leases'],$s['workers'],$s['reviews_open'],$s['locks_held']));
    foreach ($r['workers'] as $w) {
        if ($w['code']!==0 || trim($w['output'])!=='') WP_CLI::line('worker exit='.$w['code'].' '.trim($w['output']));
    }
}

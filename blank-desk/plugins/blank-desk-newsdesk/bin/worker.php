<?php
/**
 * Standalone newsdesk worker process. Boots WordPress from BD_WP_ROOT (default /var/www/html)
 * and runs bd_news_worker_loop() against the shared MariaDB queue.
 *
 * Example: php wp-content/plugins/blank-desk-newsdesk/bin/worker.php --stage=rewrite --desk=rome --day=2026-12-15
 */
declare(strict_types=1);

$root=rtrim((string)(getenv('BD_WP_ROOT') ?: '/var/www/html'),'/');
if (!is_file($root.'/wp-load.php')) {
    fwrite(STDERR,"wp-load.php not found under ".$root."\n");
    exit(3);
}
if (!isset($_SERVER['HTTP_HOST'])) $_SERVER['HTTP_HOST']='localhost';
if (!isset($_SERVER['REQUEST_URI'])) $_SERVER['REQUEST_URI']='/';
if (!isset($_SERVER['REMOTE_ADDR'])) $_SERVER['REMOTE_ADDR']='127.0.0.1';
if (!defined('WP_USE_THEMES')) define('WP_USE_THEMES',false);
require $root.'/wp-load.php';

$opts=[];
foreach (array_slice($argv,1) as $arg) {
    if (!str_starts_with((string)$arg,'--')) continue;
    $arg=substr((string)$arg,2);
    if (str_contains($arg,'=')) {
        [$k,$v]=explode('=',$arg,2);
        $opts[$k]=$v;
    } else {
        $opts[$arg]=true;
    }
}
if (!function_exists('bd_news_worker_loop')) {
    fwrite(STDERR,"blank-desk-newsdesk plugin is not active\n");
    exit(4);
}
try {
    $res=bd_news_worker_loop($opts);
    echo wp_json_encode($res)."\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR,'worker error: '.$e->getMessage()."\n");
    exit(5);
}

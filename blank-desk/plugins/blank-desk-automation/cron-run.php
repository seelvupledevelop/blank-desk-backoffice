<?php
/**
 * Real cron entry. Run every minute from system cron or the compose cron service:
 *   wp eval-file wp-content/plugins/blank-desk-automation/cron-run.php --allow-root
 */
if(!defined('ABSPATH')) exit("WordPress is not loaded.\n");
$out=function_exists('bd_cron_run')?bd_cron_run():['error'=>'cron code not loaded'];
if(function_exists('bd_sched_run_due')) bd_sched_run_due();
echo wp_json_encode($out)."\n";

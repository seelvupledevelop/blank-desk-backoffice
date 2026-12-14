<?php
/**
 * Manual Stripe backfill for one customer. Reads the customer from the
 * environment, so no new command line surface is needed:
 *   BD_STRIPE_CUSTOMER=cus_... wp eval-file wp-content/plugins/blank-desk-readers/stripe-backfill.php --allow-root
 * Needs a secret key (BD_STRIPE_SECRET_KEY, never live in test mode).
 */
if(!defined('ABSPATH')) exit("WordPress is not loaded.\n");
$customer=trim((string)(getenv('BD_STRIPE_CUSTOMER') ?: ''));
if(!str_starts_with($customer,'cus_')) exit("Set BD_STRIPE_CUSTOMER=cus_... first.\n");
if(!function_exists('bd_stripe_backfill')) exit("Billing code is not loaded.\n");
echo wp_json_encode(bd_stripe_backfill($customer))."\n";

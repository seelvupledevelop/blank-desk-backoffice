<?php
/**
 * Dev wrapper. The desk doctor ships in the core plugin, so the install path
 * never reads a repo-only file:
 *   wp eval-file wp-content/plugins/blank-desk-core/install/doctor.php --allow-root
 * Kept so `wp eval-file scripts/doctor.php` keeps working in a repo checkout.
 */
require_once ABSPATH.'wp-content/plugins/blank-desk-core/install/doctor.php';

<?php
/**
 * The tables of the shield.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/upgrade.php';

/**
 * Make the tables on activation and on a new version.
 */
function tables_install(): void {
	global $wpdb;

	$collate = $wpdb->get_charset_collate();

	$blocks = $wpdb->prefix . TABLE_BLOCKS;
	$logins = $wpdb->prefix . TABLE_LOGINS;
	$traffic = $wpdb->prefix . TABLE_TRAFFIC;
	$audit = $wpdb->prefix . TABLE_AUDIT;
	$scans = $wpdb->prefix . TABLE_SCANS;
	$ratelimit = $wpdb->prefix . TABLE_RATELIMIT;

	dbDelta( "CREATE TABLE {$blocks} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		ip varchar(64) NOT NULL DEFAULT '',
		reason varchar(190) NOT NULL DEFAULT '',
		permanent tinyint(1) NOT NULL DEFAULT 0,
		created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		expires datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY (id),
		KEY ip (ip),
		KEY expires (expires)
	) {$collate};" );

	dbDelta( "CREATE TABLE {$logins} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		ip varchar(64) NOT NULL DEFAULT '',
		username varchar(190) NOT NULL DEFAULT '',
		status varchar(20) NOT NULL DEFAULT '',
		created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY (id),
		KEY ip (ip),
		KEY created (created)
	) {$collate};" );

	dbDelta( "CREATE TABLE {$traffic} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		ip varchar(64) NOT NULL DEFAULT '',
		method varchar(10) NOT NULL DEFAULT '',
		uri varchar(500) NOT NULL DEFAULT '',
		status int(11) NOT NULL DEFAULT 0,
		user_agent varchar(255) NOT NULL DEFAULT '',
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		is_bot tinyint(1) NOT NULL DEFAULT 0,
		created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY (id),
		KEY created (created),
		KEY ip (ip)
	) {$collate};" );

	dbDelta( "CREATE TABLE {$audit} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		event varchar(64) NOT NULL DEFAULT '',
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		ip varchar(64) NOT NULL DEFAULT '',
		detail text NOT NULL,
		created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY (id),
		KEY event (event),
		KEY created (created)
	) {$collate};" );

	dbDelta( "CREATE TABLE {$scans} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		type varchar(32) NOT NULL DEFAULT '',
		path varchar(500) NOT NULL DEFAULT '',
		issue varchar(190) NOT NULL DEFAULT '',
		severity varchar(20) NOT NULL DEFAULT '',
		status varchar(20) NOT NULL DEFAULT 'open',
		created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY (id),
		KEY status (status)
	) {$collate};" );

	dbDelta( "CREATE TABLE {$ratelimit} (
		ip varchar(64) NOT NULL DEFAULT '',
		window_start int(11) unsigned NOT NULL DEFAULT 0,
		count int(11) unsigned NOT NULL DEFAULT 0,
		count_404 int(11) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY (ip)
	) {$collate};" );
}
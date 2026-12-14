<?php
/**
 * The admin screens of the shield.
 *
 * @package ChangeShield
 */

declare( strict_types = 1 );

namespace ChangeShield;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard screen.
 */
function screen_dashboard(): void {
	$set = shield_option();
	$issues = 0;

	global $wpdb;
	$table = $wpdb->prefix . TABLE_SCANS;
	$issues = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'open'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	$blocks = count( list_blocks() );
	$traffic = count( traffic_recent( 10 ) );

	echo '<div class="wrap"><h1>' . esc_html( desk_t( 'Pajzs', 'Shield' ) ) . '</h1>';
	echo '<p>' . esc_html( desk_t( 'Tűzfal, bejelentkezés, blokkolás, vizsgálat, forgalom, napló.', 'Firewall, login, blocking, scanner, traffic, audit.' ) ) . '</p>';
	echo '<table class="widefat striped"><tbody>';
	echo '<tr><th>' . esc_html( desk_t( 'Tűzfal mód', 'Firewall mode' ) ) . '</th><td>' . esc_html( (string) $set['firewall_mode'] ) . '</td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Nyitott problémák', 'Open issues' ) ) . '</th><td>' . esc_html( (string) $issues ) . '</td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Blokkolt címek', 'Blocked addresses' ) ) . '</th><td>' . esc_html( (string) $blocks ) . '</td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Forgalom (utolsó 10)', 'Traffic (last 10)' ) ) . '</th><td>' . esc_html( (string) $traffic ) . '</td></tr>';
	echo '</tbody></table>';

	// Quick actions.
	echo '<p style="margin-top:12px">';
	echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=change-shield-scanner' ) ) . '">' . esc_html( desk_t( 'Vizsgálat futtatása', 'Run scan' ) ) . '</a> ';
	echo '</p></div>';
}

/**
 * Firewall screen.
 */
function screen_firewall(): void {
	$set = shield_option();

	if ( isset( $_POST['shield_firewall_save'] ) && check_admin_referer( 'shield_firewall_save' ) ) {
		shield_save( $_POST );
		$set = shield_option();
		echo '<div class="notice notice-success"><p>' . esc_html( desk_t( 'Mentve.', 'Saved.' ) ) . '</p></div>';
	}

	echo '<div class="wrap"><h1>' . esc_html( desk_t( 'Tűzfal', 'Firewall' ) ) . '</h1>';
	echo '<form method="post">';
	wp_nonce_field( 'shield_firewall_save' );

	echo '<table class="form-table" role="presentation">';
	echo '<tr><th>' . esc_html( desk_t( 'Mód', 'Mode' ) ) . '</th><td>';
	echo '<select name="firewall_mode">';
	foreach ( array( 'learning', 'enabled', 'disabled' ) as $m ) {
		echo '<option value="' . esc_attr( $m ) . '"' . selected( $set['firewall_mode'], $m, false ) . '>' . esc_html( $m ) . '</option>';
	}
	echo '</select></td></tr>';

	echo '<tr><th>' . esc_html( desk_t( 'Tárolás', 'Storage' ) ) . '</th><td>';
	echo '<select name="firewall_storage">';
	foreach ( array( 'file', 'mysqli' ) as $m ) {
		echo '<option value="' . esc_attr( $m ) . '"' . selected( $set['firewall_storage'], $m, false ) . '>' . esc_html( $m ) . '</option>';
	}
	echo '</select></td></tr>';

	echo '<tr><th>' . esc_html( desk_t( 'Ország blokkolás', 'Country blocking' ) ) . '</th><td>';
	echo '<label><input type="checkbox" name="country_block" value="1"' . checked( $set['country_block'], '1', false ) . '> ' . esc_html( desk_t( 'Be', 'On' ) ) . '</label><br>';
	echo '<label>' . esc_html( desk_t( 'Országok (ISO kód, vesszővel)', 'Countries (ISO codes, comma)' ) ) . ' <input class="regular-text" name="country_list" value="' . esc_attr( implode( ',', $set['country_list'] ) ) . '"></label><br>';
	echo '<label>' . esc_html( desk_t( 'Mód', 'Mode' ) ) . ' <select name="country_mode">';
	foreach ( array( 'block', 'login' ) as $m ) {
		echo '<option value="' . esc_attr( $m ) . '"' . selected( $set['country_mode'], $m, false ) . '>' . esc_html( $m ) . '</option>';
	}
	echo '</select></label></td></tr>';

	echo '<tr><th>' . esc_html( desk_t( 'XML-RPC', 'XML-RPC' ) ) . '</th><td>';
	echo '<select name="xmlrpc">';
	foreach ( array( 'allow', 'block' ) as $m ) {
		echo '<option value="' . esc_attr( $m ) . '"' . selected( $set['xmlrpc'], $m, false ) . '>' . esc_html( $m ) . '</option>';
	}
	echo '</select></td></tr>';

	echo '</table>';

	echo '<p><button type="submit" name="shield_firewall_save" value="1" class="button button-primary">' . esc_html( desk_t( 'Mentés', 'Save' ) ) . '</button></p>';
	echo '</form>';

	// Early (auto-prepend) firewall.
	if ( isset( $_POST['shield_waf_install'] ) && check_admin_referer( 'shield_waf_install' ) ) {
		$res = waf_install();
		echo '<div class="notice ' . ( $res['ok'] ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( $res['message'] ) . '</p></div>';
	}

	if ( isset( $_POST['shield_waf_uninstall'] ) && check_admin_referer( 'shield_waf_uninstall' ) ) {
		$res = waf_uninstall();
		echo '<div class="notice ' . ( $res['ok'] ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( $res['message'] ) . '</p></div>';
	}

	echo '<h2>' . esc_html( desk_t( 'Korai tűzfal (auto-prepend)', 'Early firewall (auto-prepend)' ) ) . '</h2>';
	echo '<p>' . esc_html( desk_t( 'A kérést a WordPress betöltése előtt vizsgálja. Opcionális.', 'Inspects the request before WordPress loads. Optional.' ) ) . '</p>';
	echo '<p>' . esc_html( desk_t( 'Állapot:', 'Status:' ) ) . ' ' . ( waf_installed() ? esc_html( desk_t( 'be', 'on' ) ) : esc_html( desk_t( 'ki', 'off' ) ) ) . '</p>';

	if ( waf_installed() ) {
		echo '<form method="post">';
		wp_nonce_field( 'shield_waf_uninstall' );
		echo '<button type="submit" name="shield_waf_uninstall" value="1" class="button">' . esc_html( desk_t( 'Kikapcsolás', 'Turn off' ) ) . '</button>';
		echo '</form>';
	} else {
		echo '<form method="post">';
		wp_nonce_field( 'shield_waf_install' );
		echo '<button type="submit" name="shield_waf_install" value="1" class="button button-primary">' . esc_html( desk_t( 'Bekapcsolás', 'Turn on' ) ) . '</button>';
		echo '</form>';
	}
	echo '</div>';
}

/**
 * Login security screen.
 */
function screen_login(): void {
	$set = shield_option();

	if ( isset( $_POST['shield_login_save'] ) && check_admin_referer( 'shield_login_save' ) ) {
		// Map country_list from comma string back.
		if ( isset( $_POST['country_list'] ) && is_string( $_POST['country_list'] ) ) {
			$_POST['country_list'] = array_filter( array_map( 'trim', explode( ',', (string) $_POST['country_list'] ) ) );
		}
		shield_save( $_POST );
		$set = shield_option();
		echo '<div class="notice notice-success"><p>' . esc_html( desk_t( 'Mentve.', 'Saved.' ) ) . '</p></div>';
	}

	// 2FA setup for current user.
	if ( isset( $_POST['shield_2fa_enable'] ) && check_admin_referer( 'shield_2fa_enable' ) ) {
		$secret = totp_secret();
		totp_store( get_current_user_id(), $secret );
		echo '<div class="notice notice-success"><p>' . esc_html( desk_t( '2FA bekapcsolva. Titok:', '2FA enabled. Secret:' ) ) . ' <code>' . esc_html( $secret ) . '</code></p></div>';
	}

	if ( isset( $_POST['shield_2fa_disable'] ) && check_admin_referer( 'shield_2fa_disable' ) ) {
		totp_remove( get_current_user_id() );
		echo '<div class="notice notice-success"><p>' . esc_html( desk_t( '2FA kikapcsolva.', '2FA disabled.' ) ) . '</p></div>';
	}

	echo '<div class="wrap"><h1>' . esc_html( desk_t( 'Bejelentkezés', 'Login security' ) ) . '</h1>';

	// Brute force settings.
	echo '<form method="post">';
	wp_nonce_field( 'shield_login_save' );
	echo '<h2>' . esc_html( desk_t( 'Brute force', 'Brute force' ) ) . '</h2>';
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th>' . esc_html( desk_t( 'Be', 'On' ) ) . '</th><td><label><input type="checkbox" name="brute_enabled" value="1"' . checked( $set['brute_enabled'], '1', false ) . '></label></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Próbák', 'Attempts' ) ) . '</th><td><input type="number" name="brute_attempts" value="' . esc_attr( (string) $set['brute_attempts'] ) . '" class="small-text"></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Időablak (mp)', 'Window (s)' ) ) . '</th><td><input type="number" name="brute_window" value="' . esc_attr( (string) $set['brute_window'] ) . '" class="small-text"></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Zárolás (mp)', 'Lockout (s)' ) ) . '</th><td><input type="number" name="brute_lockout" value="' . esc_attr( (string) $set['brute_lockout'] ) . '" class="small-text"></td></tr>';
	echo '</table>';

	echo '<h2>' . esc_html( desk_t( '2FA', 'Two-factor' ) ) . '</h2>';
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th>' . esc_html( desk_t( 'Be', 'On' ) ) . '</th><td><label><input type="checkbox" name="login_2fa" value="1"' . checked( $set['login_2fa'], '1', false ) . '></label></td></tr>';
	echo '</table>';

	echo '<h2>' . esc_html( desk_t( 'CAPTCHA', 'CAPTCHA' ) ) . '</h2>';
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th>' . esc_html( desk_t( 'Be', 'On' ) ) . '</th><td><label><input type="checkbox" name="login_captcha" value="1"' . checked( $set['login_captcha'], '1', false ) . '></label></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Site key', 'Site key' ) ) . '</th><td><input class="regular-text" name="captcha_site" value="' . esc_attr( (string) $set['captcha_site'] ) . '"></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Secret key', 'Secret key' ) ) . '</th><td><input class="regular-text" name="captcha_secret" value="' . esc_attr( (string) $set['captcha_secret'] ) . '"></td></tr>';
	echo '</table>';

	echo '<h2>' . esc_html( desk_t( 'Jelszó', 'Password' ) ) . '</h2>';
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th>' . esc_html( desk_t( 'Erős jelszó', 'Strong password' ) ) . '</th><td><label><input type="checkbox" name="login_strong" value="1"' . checked( $set['login_strong'], '1', false ) . '></label></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Szivárgás ellenőrzés', 'Breach check' ) ) . '</th><td><label><input type="checkbox" name="login_breach" value="1"' . checked( $set['login_breach'], '1', false ) . '></label></td></tr>';
	echo '</table>';

	// rate limit
	echo '<h2>' . esc_html( desk_t( 'Sebességkorlát', 'Rate limiting' ) ) . '</h2>';
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th>' . esc_html( desk_t( 'Be', 'On' ) ) . '</th><td><label><input type="checkbox" name="ratelimit_enabled" value="1"' . checked( $set['ratelimit_enabled'], '1', false ) . '></label></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Ember / perc', 'Human / min' ) ) . '</th><td><input type="number" name="ratelimit_human" value="' . esc_attr( (string) $set['ratelimit_human'] ) . '" class="small-text"></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Robot / perc', 'Crawler / min' ) ) . '</th><td><input type="number" name="ratelimit_crawler" value="' . esc_attr( (string) $set['ratelimit_crawler'] ) . '" class="small-text"></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( '404 / perc', '404 / min' ) ) . '</th><td><input type="number" name="ratelimit_404" value="' . esc_attr( (string) $set['ratelimit_404'] ) . '" class="small-text"></td></tr>';
	echo '</table>';

	echo '<p><button type="submit" name="shield_login_save" value="1" class="button button-primary">' . esc_html( desk_t( 'Mentés', 'Save' ) ) . '</button></p>';
	echo '</form>';

	// 2FA self-service.
	echo '<h2>' . esc_html( desk_t( 'A saját 2FA', 'My 2FA' ) ) . '</h2>';
	echo '<form method="post">';
	if ( totp_enabled( get_current_user_id() ) ) {
		wp_nonce_field( 'shield_2fa_disable' );
		echo '<p>' . esc_html( desk_t( 'A 2FA be van kapcsolva.', '2FA is on.' ) ) . '</p>';
		echo '<button type="submit" name="shield_2fa_disable" value="1" class="button">' . esc_html( desk_t( 'Kikapcsolás', 'Disable' ) ) . '</button>';
	} else {
		wp_nonce_field( 'shield_2fa_enable' );
		echo '<button type="submit" name="shield_2fa_enable" value="1" class="button">' . esc_html( desk_t( 'Bekapcsolás', 'Enable' ) ) . '</button>';
	}
	echo '</form></div>';
}

/**
 * Blocking screen.
 */
function screen_blocking(): void {
	$set = shield_option();

	if ( isset( $_POST['shield_block_add'] ) && check_admin_referer( 'shield_block_add' ) ) {
		$ip = sanitize_text_field( (string) wp_unslash( $_POST['block_ip'] ?? '' ) );
		$reason = sanitize_text_field( (string) wp_unslash( $_POST['block_reason'] ?? '' ) );
		$perm = ! empty( $_POST['block_perm'] );

		if ( '' !== $ip ) {
			block_ip( $ip, $reason, $perm, $perm ? 0 : (int) ( $_POST['block_seconds'] ?? 3600 ) );
			echo '<div class="notice notice-success"><p>' . esc_html( desk_t( 'Blokkolva.', 'Blocked.' ) ) . '</p></div>';
		}
	}

	if ( isset( $_GET['unblock'] ) ) {
		unblock_ip( (int) $_GET['unblock'] );
		echo '<div class="notice notice-success"><p>' . esc_html( desk_t( 'Feloldva.', 'Unblocked.' ) ) . '</p></div>';
	}

	echo '<div class="wrap"><h1>' . esc_html( desk_t( 'Blokkolás', 'Blocking' ) ) . '</h1>';

	echo '<form method="post">';
	wp_nonce_field( 'shield_block_add' );
	echo '<table class="form-table" role="presentation">';
	echo '<tr><th>' . esc_html( desk_t( 'Cím vagy tartomány', 'IP or range' ) ) . '</th><td><input class="regular-text" name="block_ip" placeholder="1.2.3.4 or 1.2.3.0/24"></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Ok', 'Reason' ) ) . '</th><td><input class="regular-text" name="block_reason"></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Végleges', 'Permanent' ) ) . '</th><td><label><input type="checkbox" name="block_perm" value="1"></label></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Idő (mp)', 'Seconds' ) ) . '</th><td><input type="number" name="block_seconds" value="3600" class="small-text"></td></tr>';
	echo '</table>';
	echo '<p><button type="submit" name="shield_block_add" value="1" class="button button-primary">' . esc_html( desk_t( 'Blokkolás', 'Block' ) ) . '</button></p>';
	echo '</form>';

	echo '<h2>' . esc_html( desk_t( 'Blokkolt címek', 'Blocked addresses' ) ) . '</h2>';
	echo '<table class="widefat striped"><thead><tr>';
	echo '<th>ID</th><th>IP</th><th>' . esc_html( desk_t( 'Ok', 'Reason' ) ) . '</th><th>' . esc_html( desk_t( 'Mikor', 'When' ) ) . '</th><th>' . esc_html( desk_t( 'Lejárat', 'Expires' ) ) . '</th><th></th>';
	echo '</tr></thead><tbody>';

	foreach ( list_blocks() as $row ) {
		echo '<tr>';
		echo '<td>' . esc_html( (string) $row->id ) . '</td>';
		echo '<td>' . esc_html( (string) $row->ip ) . '</td>';
		echo '<td>' . esc_html( (string) $row->reason ) . '</td>';
		echo '<td>' . esc_html( (string) $row->created ) . '</td>';
		echo '<td>' . esc_html( (string) $row->expires ) . '</td>';
		echo '<td><a href="' . esc_url( admin_url( 'admin.php?page=change-shield-blocking&unblock=' . (int) $row->id ) ) . '">' . esc_html( desk_t( 'Feloldás', 'Unblock' ) ) . '</a></td>';
		echo '</tr>';
	}

	echo '</tbody></table></div>';
}

/**
 * Scanner screen.
 */
function screen_scanner(): void {
	if ( isset( $_POST['shield_scan_run'] ) && check_admin_referer( 'shield_scan_run' ) ) {
		scan_run();
		echo '<div class="notice notice-success"><p>' . esc_html( desk_t( 'Vizsgálat kész.', 'Scan done.' ) ) . '</p></div>';
	}

	global $wpdb;
	$table = $wpdb->prefix . TABLE_SCANS;
	$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 200" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	$vulns = vuln_plugins();

	echo '<div class="wrap"><h1>' . esc_html( desk_t( 'Vizsgálat', 'Scanner' ) ) . '</h1>';
	echo '<form method="post">';
	wp_nonce_field( 'shield_scan_run' );
	echo '<p><button type="submit" name="shield_scan_run" value="1" class="button button-primary">' . esc_html( desk_t( 'Futtatás most', 'Run now' ) ) . '</button></p>';
	echo '</form>';

	echo '<h2>' . esc_html( desk_t( 'Problémák', 'Issues' ) ) . '</h2>';
	echo '<table class="widefat striped"><thead><tr><th>ID</th><th>' . esc_html( desk_t( 'Típus', 'Type' ) ) . '</th><th>' . esc_html( desk_t( 'Útvonal', 'Path' ) ) . '</th><th>' . esc_html( desk_t( 'Probléma', 'Issue' ) ) . '</th><th>' . esc_html( desk_t( 'Súlyosság', 'Severity' ) ) . '</th></tr></thead><tbody>';

	if ( empty( $rows ) ) {
		echo '<tr><td colspan="5">' . esc_html( desk_t( 'Nincs probléma.', 'No issue.' ) ) . '</td></tr>';
	} else {
		foreach ( $rows as $row ) {
			echo '<tr>';
			echo '<td>' . esc_html( (string) $row->id ) . '</td>';
			echo '<td>' . esc_html( (string) $row->type ) . '</td>';
			echo '<td>' . esc_html( (string) $row->path ) . '</td>';
			echo '<td>' . esc_html( (string) $row->issue ) . '</td>';
			echo '<td>' . esc_html( (string) $row->severity ) . '</td>';
			echo '</tr>';
		}
	}

	echo '</tbody></table>';

	echo '<h2>' . esc_html( desk_t( 'Sebezhetőségek és elavult bővítmények', 'Vulnerabilities and outdated plugins' ) ) . '</h2>';
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html( desk_t( 'Bővítmény', 'Plugin' ) ) . '</th><th>' . esc_html( desk_t( 'Probléma', 'Issue' ) ) . '</th></tr></thead><tbody>';

	if ( empty( $vulns ) ) {
		echo '<tr><td colspan="2">' . esc_html( desk_t( 'Nincs.', 'None.' ) ) . '</td></tr>';
	} else {
		foreach ( $vulns as $v ) {
			echo '<tr><td>' . esc_html( $v['name'] ) . '</td><td>' . esc_html( $v['issue'] ) . '</td></tr>';
		}
	}

	echo '</tbody></table></div>';
}

/**
 * Live traffic screen.
 */
function screen_traffic(): void {
	$rows = traffic_recent( 100 );

	echo '<div class="wrap"><h1>' . esc_html( desk_t( 'Forgalom', 'Live traffic' ) ) . '</h1>';
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html( desk_t( 'Mikor', 'When' ) ) . '</th><th>IP</th><th>' . esc_html( desk_t( 'Módszer', 'Method' ) ) . '</th><th>URI</th><th>' . esc_html( desk_t( 'Robot', 'Bot' ) ) . '</th></tr></thead><tbody>';

	if ( empty( $rows ) ) {
		echo '<tr><td colspan="5">' . esc_html( desk_t( 'Még nincs sor.', 'No line yet.' ) ) . '</td></tr>';
	} else {
		foreach ( $rows as $row ) {
			echo '<tr>';
			echo '<td>' . esc_html( (string) $row->created ) . '</td>';
			echo '<td>' . esc_html( (string) $row->ip ) . '</td>';
			echo '<td>' . esc_html( (string) $row->method ) . '</td>';
			echo '<td>' . esc_html( (string) $row->uri ) . '</td>';
			echo '<td>' . esc_html( (string) $row->is_bot ) . '</td>';
			echo '</tr>';
		}
	}

	echo '</tbody></table></div>';
}

/**
 * Audit log screen.
 */
function screen_audit(): void {
	$rows = audit_recent( 200 );

	echo '<div class="wrap"><h1>' . esc_html( desk_t( 'Napló', 'Audit log' ) ) . '</h1>';
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html( desk_t( 'Mikor', 'When' ) ) . '</th><th>' . esc_html( desk_t( 'Esemény', 'Event' ) ) . '</th><th>' . esc_html( desk_t( 'Felhasználó', 'User' ) ) . '</th><th>IP</th><th>' . esc_html( desk_t( 'Részlet', 'Detail' ) ) . '</th></tr></thead><tbody>';

	if ( empty( $rows ) ) {
		echo '<tr><td colspan="5">' . esc_html( desk_t( 'Még nincs sor.', 'No line yet.' ) ) . '</td></tr>';
	} else {
		foreach ( $rows as $row ) {
			echo '<tr>';
			echo '<td>' . esc_html( (string) $row->created ) . '</td>';
			echo '<td>' . esc_html( (string) $row->event ) . '</td>';
			echo '<td>' . esc_html( (string) $row->user_id ) . '</td>';
			echo '<td>' . esc_html( (string) $row->ip ) . '</td>';
			echo '<td>' . esc_html( (string) $row->detail ) . '</td>';
			echo '</tr>';
		}
	}

	echo '</tbody></table></div>';
}

/**
 * Settings screen.
 */
function screen_settings(): void {
	$set = shield_option();

	if ( isset( $_POST['shield_settings_save'] ) && check_admin_referer( 'shield_settings_save' ) ) {
		// country_list as comma string -> array.
		if ( isset( $_POST['country_list'] ) && is_string( $_POST['country_list'] ) ) {
			$_POST['country_list'] = array_filter( array_map( 'trim', explode( ',', (string) $_POST['country_list'] ) ) );
		}
		shield_save( $_POST );
		$set = shield_option();
		echo '<div class="notice notice-success"><p>' . esc_html( desk_t( 'Mentve.', 'Saved.' ) ) . '</p></div>';
	}

	echo '<div class="wrap"><h1>' . esc_html( desk_t( 'Beállítások', 'Settings' ) ) . '</h1>';
	echo '<form method="post">';
	wp_nonce_field( 'shield_settings_save' );

	echo '<table class="form-table" role="presentation">';
	echo '<tr><th>' . esc_html( desk_t( 'Riasztás e-mail', 'Alert e-mail' ) ) . '</th><td><input class="regular-text" name="alerts_email" value="' . esc_attr( (string) $set['alerts_email'] ) . '"></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Riasztás kritikus eseményre', 'Alert on critical' ) ) . '</th><td><label><input type="checkbox" name="alerts_critical" value="1"' . checked( $set['alerts_critical'], '1', false ) . '></label></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Riasztás bejelentkezésre', 'Alert on admin login' ) ) . '</th><td><label><input type="checkbox" name="alert_on_login" value="1"' . checked( $set['alert_on_login'], '1', false ) . '></label></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Riasztás blokkolásra', 'Alert on block' ) ) . '</th><td><label><input type="checkbox" name="alert_on_block" value="1"' . checked( $set['alert_on_block'], '1', false ) . '></label></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Napló megőrzés (nap)', 'Audit retention (days)' ) ) . '</th><td><input type="number" name="audit_retention" value="' . esc_attr( (string) $set['audit_retention'] ) . '" class="small-text"></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Forgalom megőrzés (nap)', 'Traffic retention (days)' ) ) . '</th><td><input type="number" name="traffic_retention" value="' . esc_attr( (string) $set['traffic_retention'] ) . '" class="small-text"></td></tr>';
	echo '<tr><th>' . esc_html( desk_t( 'Vizsgálat ütemezés', 'Scan schedule' ) ) . '</th><td><select name="scan_schedule">';
	foreach ( array( 'daily', 'weekly', 'manual' ) as $m ) {
		echo '<option value="' . esc_attr( $m ) . '"' . selected( $set['scan_schedule'], $m, false ) . '>' . esc_html( $m ) . '</option>';
	}
	echo '</select></td></tr>';
	echo '</table>';

	echo '<p><button type="submit" name="shield_settings_save" value="1" class="button button-primary">' . esc_html( desk_t( 'Mentés', 'Save' ) ) . '</button></p>';
	echo '</form></div>';
}
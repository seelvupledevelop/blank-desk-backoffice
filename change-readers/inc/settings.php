<?php
/**
 * The settings screen of the readers plugin: the language, the pages and the
 * catalogue of the plans.
 *
 * @package ChangeReaders
 */

declare( strict_types = 1 );

namespace ChangeReaders;

defined( 'ABSPATH' ) || exit;

/**
 * The settings screen.
 */
function settings_screen(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$notice = isset( $_GET['change_notice_saved'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['change_notice_saved'] ) ) : '';
	$plans  = get_option( 'change_plan_catalogue', array() );
	$plans  = is_array( $plans ) && array() !== $plans ? $plans : array();
	$live   = plans( paper() );

	if ( array() === $plans ) {
		foreach ( $live as $one ) {
			$plans[] = array(
				'key'     => (string) $one['key'],
				'name'    => (string) $one['name'],
				'lines'   => (array) $one['lines'],
				'archive' => (bool) $one['archive'],
			);
		}
	}

	$pages = get_pages();

	$options = array(
		'change_readers_subscribe_page' => (int) get_option( 'change_readers_subscribe_page', 0 ),
		'change_readers_account_page'   => (int) get_option( 'change_readers_account_page', 0 ),
	);
	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Olvasói beállítások', 'Reader settings' ) ); ?></h1>

		<?php if ( '' !== $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_readers_desk">
			<?php wp_nonce_field( 'change_readers_desk' ); ?>

			<h2><?php echo esc_html( desk_t( 'A lap', 'The paper' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="readers-language"><?php echo esc_html( desk_t( 'A szavak nyelve', 'The language of the words' ) ); ?></label></th>
					<td>
						<select id="readers-language" name="language">
							<option value="en" <?php selected( 'en', (string) get_option( 'change_readers_language', '' ) ); ?>>English</option>
							<option value="hu" <?php selected( 'hu', (string) get_option( 'change_readers_language', '' ) ); ?>>Magyar</option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="readers-paper-name"><?php echo esc_html( desk_t( 'A lap neve', 'The name of the paper' ) ); ?></label></th>
					<td><input type="text" id="readers-paper-name" name="paper_name" class="regular-text" value="<?php echo esc_attr( (string) get_option( 'change_readers_paper_name', '' ) ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="readers-subscribe-page"><?php echo esc_html( desk_t( 'Az előfizetés oldala', 'The subscription page' ) ); ?></label></th>
					<td>
						<select id="readers-subscribe-page" name="subscribe_page">
							<option value="0"><?php echo esc_html( desk_t( 'A téma saját oldala', 'The theme page' ) ); ?></option>
							<?php foreach ( $pages as $page ) : ?>
								<option value="<?php echo esc_attr( (string) $page->ID ); ?>" <?php selected( (int) $options['change_readers_subscribe_page'], (int) $page->ID ); ?>><?php echo esc_html( $page->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php echo esc_html( desk_t( 'A „change_subscribe” rövidkódot tartalmazó oldal.', 'The page that carries the change_subscribe shortcode.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="readers-account-page"><?php echo esc_html( desk_t( 'A fiók oldala', 'The account page' ) ); ?></label></th>
					<td>
						<select id="readers-account-page" name="account_page">
							<?php foreach ( $pages as $page ) : ?>
								<option value="<?php echo esc_attr( (string) $page->ID ); ?>" <?php selected( (int) $options['change_readers_account_page'], (int) $page->ID ); ?>><?php echo esc_html( $page->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php echo esc_html( desk_t( 'A „change_readers_account” rövidkódot tartalmazó oldal.', 'The page that carries the change_readers_account shortcode.' ) ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'A csomagok', 'The plans' ) ); ?></h2>
			<p class="description"><?php echo esc_html( desk_t( 'Ez a lista építi az előfizetés oldal kártyáit. Az árat az Árak és fizetés oldalon állítod.', 'This list builds the cards of the subscription page. The prices are set on the Prices and payment screen.' ) ); ?></p>

			<?php foreach ( $plans as $index => $one ) : ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="plan-name-<?php echo esc_attr( (string) $index ); ?>"><?php echo esc_html( desk_t( 'Csomag', 'Plan' ) ); ?></label></th>
						<td>
							<input type="hidden" name="plan[<?php echo esc_attr( (string) $index ); ?>][key]" value="<?php echo esc_attr( (string) ( $one['key'] ?? '' ) ); ?>">
							<input type="text" id="plan-name-<?php echo esc_attr( (string) $index ); ?>" name="plan[<?php echo esc_attr( (string) $index ); ?>][name]" class="regular-text" value="<?php echo esc_attr( (string) ( $one['name'] ?? '' ) ); ?>">
							<label><input type="checkbox" name="plan[<?php echo esc_attr( (string) $index ); ?>][archive]" value="1" <?php checked( ! empty( $one['archive'] ) ); ?>> <?php echo esc_html( desk_t( 'A teljes archívum', 'The whole archive' ) ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="plan-lines-<?php echo esc_attr( (string) $index ); ?>"><?php echo esc_html( desk_t( 'A sorok', 'The lines' ) ); ?></label></th>
						<td>
							<textarea id="plan-lines-<?php echo esc_attr( (string) $index ); ?>" name="plan[<?php echo esc_attr( (string) $index ); ?>][lines]" class="large-text" rows="3"><?php echo esc_textarea( implode( "\n", array_map( 'strval', (array) ( $one['lines'] ?? array() ) ) ) ); ?></textarea>
							<p class="description"><?php echo esc_html( desk_t( 'Soronként egy sor.', 'One line per row.' ) ); ?></p>
						</td>
					</tr>
				</table>
			<?php endforeach; ?>

			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/**
 * The menu line of the settings.
 */
function settings_menu(): void {
	add_submenu_page(
		'edit.php',
		desk_t( 'Olvasói beállítások', 'Reader settings' ),
		desk_t( 'Olvasói beállítások', 'Reader settings' ),
		'manage_options',
		'paper-readers',
		__NAMESPACE__ . '\\settings_screen'
	);
}
add_action( 'admin_menu', __NAMESPACE__ . '\\settings_menu', 12 );

/**
 * Keep the settings.
 */
function settings_save(): void {
	check_admin_referer( 'change_readers_desk' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You are not allowed to do this.' ) ) );
	}

	$language = 'hu' === sanitize_key( (string) ( $_POST['language'] ?? '' ) ) ? 'hu' : 'en';

	update_option( 'change_readers_language', $language, false );
	update_option( 'change_readers_paper_name', sanitize_text_field( (string) wp_unslash( $_POST['paper_name'] ?? '' ) ), false );
	update_option( 'change_readers_subscribe_page', max( 0, (int) ( $_POST['subscribe_page'] ?? 0 ) ), false );
	update_option( 'change_readers_account_page', max( 0, (int) ( $_POST['account_page'] ?? 0 ) ), false );

	$in    = isset( $_POST['plan'] ) && is_array( $_POST['plan'] ) ? (array) wp_unslash( $_POST['plan'] ) : array();
	$plans = array();

	foreach ( $in as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$key = sanitize_key( (string) ( $row['key'] ?? '' ) );

		if ( '' === $key ) {
			continue;
		}

		$lines = array();

		foreach ( preg_split( '/\R/', (string) ( $row['lines'] ?? '' ) ) ?: array() as $line ) {
			$line = trim( sanitize_text_field( $line ) );

			if ( '' !== $line ) {
				$lines[] = $line;
			}
		}

		$plans[] = array(
			'key'     => $key,
			'name'    => sanitize_text_field( (string) ( $row['name'] ?? '' ) ),
			'lines'   => $lines,
			'archive' => ! empty( $row['archive'] ),
		);
	}

	if ( array() !== $plans ) {
		update_option( 'change_plan_catalogue', $plans, false );
	}

	log_add( 'readers', 0, desk_t( 'Olvasói beállítások mentve', 'Reader settings saved' ) );

	wp_safe_redirect(
		add_query_arg(
			'change_notice_saved',
			rawurlencode( desk_t( 'Mentve.', 'Saved.' ) ),
			admin_url( 'edit.php?page=paper-readers' )
		)
	);
	exit;
}
add_action( 'admin_post_change_readers_desk', __NAMESPACE__ . '\\settings_save' );

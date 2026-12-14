<?php
/**
 * The settings of the desk: the paper, its name and the language of the words.
 *
 * @package ChangeEditorial
 */

declare( strict_types = 1 );

namespace ChangeEditorial;

defined( 'ABSPATH' ) || exit;

/**
 * The settings of the plugin.
 */
function register_settings(): void {
	register_setting(
		'change_editorial',
		'change_editorial_language',
		array(
			'type'              => 'string',
			'sanitize_callback' => static function ( $value ): string {
				/* Any language of the desk table, or empty for the site. */
				$code = sanitize_key( (string) $value );

				return isset( paper_languages()[ $code ] ) ? $code : '';
			},
			'default'           => '',
		)
	);
	register_setting(
		'change_editorial',
		'change_editorial_paper',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_key',
			'default'           => '',
		)
	);
	register_setting(
		'change_editorial',
		'change_editorial_paper_name',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '',
		)
	);
	register_setting(
		'change_editorial',
		'change_paper_volume',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '',
		)
	);
	register_setting(
		'change_editorial',
		'change_paper_issue',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '',
		)
	);
}
add_action( 'admin_init', __NAMESPACE__ . '\\register_settings' );

/**
 * The menu line of the settings.
 */
function settings_menu(): void {
	add_submenu_page(
		'edit.php',
		desk_t( 'A szerkesztőség beállításai', 'Desk settings' ),
		desk_t( 'Beállítások', 'Desk settings' ),
		'manage_options',
		'paper-desk',
		__NAMESPACE__ . '\\screen_settings'
	);
}
add_action( 'admin_menu', __NAMESPACE__ . '\\settings_menu', 12 );

/**
 * The settings screen.
 */
function screen_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}
	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'A szerkesztőség beállításai', 'Desk settings' ) ); ?></h1>

		<?php if ( isset( $_GET['change_desk_saved'] ) && 'starter' === sanitize_key( (string) $_GET['change_desk_saved'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php echo esc_html( desk_t( 'A hiányzó rovatok és oldalak elkészültek.', 'The missing sections and pages are made.' ) ); ?>
			</p></div>
		<?php endif; ?>

		<?php if ( isset( $_GET['change_desk_saved'] ) && 'words' === sanitize_key( (string) $_GET['change_desk_saved'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php echo esc_html( desk_t( 'A szavak elmentve.', 'The words are saved.' ) ); ?>
			</p></div>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'change_editorial' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="change-editorial-language"><?php echo esc_html( desk_t( 'A szavak nyelve', 'The language of the words' ) ); ?></label></th>
					<td>
						<select id="change-editorial-language" name="change_editorial_language">
							<option value="" <?php selected( '', (string) get_option( 'change_editorial_language', '' ) ); ?>><?php echo esc_html( desk_t( 'A honlap nyelvén', 'The language of the site' ) ); ?></option>
							<?php foreach ( paper_languages() as $code => $one ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $code, (string) get_option( 'change_editorial_language', '' ) ); ?>><?php echo esc_html( $code . ' — ' . $one['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php echo esc_html( desk_t( 'Az évfolyam és a szám szavai ezen a nyelven jelennek meg. Üresen a honlap nyelvét követi.', 'The words of the volume and the number follow this language. Empty, they follow the language of the site.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change-editorial-paper"><?php echo esc_html( desk_t( 'A lap azonosítója', 'The paper slug' ) ); ?></label></th>
					<td><input type="text" id="change-editorial-paper" name="change_editorial_paper" class="regular-text" value="<?php echo esc_attr( (string) get_option( 'change_editorial_paper', '' ) ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="change-editorial-paper-name"><?php echo esc_html( desk_t( 'A lap neve', 'The name of the paper' ) ); ?></label></th>
					<td><input type="text" id="change-editorial-paper-name" name="change_editorial_paper_name" class="regular-text" value="<?php echo esc_attr( (string) get_option( 'change_editorial_paper_name', '' ) ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="change-paper-volume"><?php echo esc_html( desk_t( 'A lap évfolyama', 'Volume of the paper' ) ); ?></label></th>
					<td>
						<input type="text" id="change-paper-volume" name="change_paper_volume" class="small-text" value="<?php echo esc_attr( (string) get_option( 'change_paper_volume', '' ) ); ?>" placeholder="<?php echo esc_attr( desk_volume() ); ?>">
						<p class="description"><?php echo esc_html( desk_t( 'Római szám. Üresen a lap 1998-tól számol.', 'A Roman number. Empty, the paper counts from 1998.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change-paper-issue"><?php echo esc_html( desk_t( 'A szám', 'Number of the issue' ) ); ?></label></th>
					<td>
						<input type="text" id="change-paper-issue" name="change_paper_issue" class="small-text" value="<?php echo esc_attr( (string) get_option( 'change_paper_issue', '' ) ); ?>" placeholder="<?php echo esc_attr( (string) desk_issue() ); ?>">
						<p class="description"><?php echo esc_html( desk_t( 'Üresen a nap sorszáma lesz a szám.', 'Empty, the day of the year becomes the number.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'A címszalag', 'The strip line' ) ); ?></th>
					<td>
						<p><code><?php echo esc_html( issue_line_text() ); ?></code> <span class="description"><?php echo esc_html( '— ' . paper_language_name() ); ?></span></p>
						<?php
						$show = array( 'en', 'hu', 'de', 'ru', 'ar', 'he', 'zh', 'ja' );
						$said = array();

						foreach ( $show as $code ) {
							$said[] = '<code>' . esc_html( paper_issue_line( $code ) ) . '</code> <span class="description">' . esc_html( paper_language_name( $code ) ) . '</span>';
						}

						echo '<p class="description">' . esc_html( desk_t( 'Ugyanaz a sor más nyelveken:', 'The same line in other languages:' ) ) . '</p><p>' . implode( '<br>', $said ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
						?>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2><?php echo esc_html( desk_t( 'Az induló tartalom', 'The starter content' ) ); ?></h2>
		<p class="description">
			<?php echo esc_html( desk_t( 'A rovatok, a lap oldalai, a cikk-címek és az évfolyam. Csak a hiányzót teszi hozzá, meglévő tartalmat nem ír felül.', 'The sections, the pages of the paper, the story addresses and the issue line. It adds only what is missing and never overwrites existing content.' ) ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_starter">
			<?php wp_nonce_field( 'change_starter' ); ?>
			<?php submit_button( desk_t( 'A hiányzó részek elkészítése', 'Make the missing parts' ), 'secondary', 'submit', false ); ?>
		</form>

		<h2><?php echo esc_html( desk_t( 'A rovatok és az oldalak szavai', 'The words of the sections and the pages' ) ); ?></h2>
		<p class="description">
			<?php echo esc_html( desk_t( 'Az új rovatok és oldalak a lap nyelvén készülnek. Itt egy nyelven írhatod át a szavakat. Üresen a táblázat szava látszik.', 'A new desk makes its sections and its pages in the language of the desk. Here you change a word for one language. Empty, the word of the table shows.' ) ); ?>
		</p>
		<?php
		$words_code = isset( $_GET['change_words_lang'] ) ? sanitize_key( (string) wp_unslash( $_GET['change_words_lang'] ) ) : paper_language(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$languages  = paper_languages();

		if ( ! isset( $languages[ $words_code ] ) ) {
			$words_code = paper_language();
		}

		$keys   = starter_keys();
		$custom = starter_custom_words();
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
			<input type="hidden" name="page" value="paper-desk">
			<label for="change-words-language"><?php echo esc_html( desk_t( 'A szavak nyelve', 'The language of the words' ) ); ?></label>
			<select id="change-words-language" name="change_words_lang">
				<?php foreach ( $languages as $code => $one ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $code, $words_code ); ?>><?php echo esc_html( $code . ' — ' . $one['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( desk_t( 'Mutat', 'Show' ), 'secondary', 'submit', false ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_starter_words">
			<input type="hidden" name="change_words_language" value="<?php echo esc_attr( $words_code ); ?>">
			<?php wp_nonce_field( 'change_starter_words' ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( array( 'section', 'page' ) as $kind ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( 'section' === $kind ? desk_t( 'Rovatok', 'Sections' ) : desk_t( 'Oldalak', 'Pages' ) ); ?></th>
						<td>
							<?php foreach ( $keys[ $kind ] as $key => $english ) : ?>
								<p>
									<label for="change-word-<?php echo esc_attr( $kind . '-' . $key ); ?>" style="display:inline-block;min-width:11em"><?php echo esc_html( $english ); ?></label>
									<input type="text" id="change-word-<?php echo esc_attr( $kind . '-' . $key ); ?>" name="change_starter_words[<?php echo esc_attr( $kind ); ?>][<?php echo esc_attr( $key ); ?>]" class="regular-text" value="<?php echo esc_attr( (string) ( $custom[ $kind ][ $key ][ $words_code ] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( starter_word( $kind, $key, $words_code ) ); ?>" dir="auto">
								</p>
							<?php endforeach; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php submit_button( desk_t( 'A szavak mentése', 'Save the words' ), 'secondary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}

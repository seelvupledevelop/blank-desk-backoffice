<?php
/**
 * The advertising screen of the desk and the save step.
 *
 * @package ChangeAds
 */

declare( strict_types = 1 );

namespace ChangeAds;

defined( 'ABSPATH' ) || exit;

/**
 * The settings screen: the network, the publisher id, the slot of every place,
 * the ads.txt file and two switches.
 */
function screen_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You may not open this page.' ) ) );
	}

	$setting = ads_option();
	$notice  = isset( $_GET['change_ads_saved'] ) ? sanitize_key( (string) $_GET['change_ads_saved'] ) : '';
	?>
	<div class="wrap">
		<h1><?php echo esc_html( desk_t( 'Hirdetés', 'Advertising' ) ); ?></h1>

		<?php if ( '1' === $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( desk_t( 'A beállítás elmentve.', 'The settings are saved.' ) ); ?></p></div>
		<?php endif; ?>

		<?php if ( '1' === $setting['test'] ) : ?>
			<div class="notice notice-warning"><p>
				<?php echo esc_html( desk_t( 'Próba üzem: a hirdetés helyén egy látható keret jelenik meg, a hálózat kódja nem töltődik be.', 'Test mode: a visible box takes the place of the advert and no network code loads.' ) ); ?>
			</p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_ads_save">
			<?php wp_nonce_field( 'change_ads_save' ); ?>

			<h2><?php echo esc_html( desk_t( 'Hálózat', 'Network' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="change_ads_network"><?php echo esc_html( desk_t( 'Honnan jön a hirdetés', 'Where the advert comes from' ) ); ?></label></th>
					<td>
						<select name="network" id="change_ads_network">
							<option value="none" <?php selected( $setting['network'], 'none' ); ?>><?php echo esc_html( desk_t( 'Nincs hirdetés', 'No advertising' ) ); ?></option>
							<option value="adsense" <?php selected( $setting['network'], 'adsense' ); ?>>Google AdSense</option>
							<option value="admanager" <?php selected( $setting['network'], 'admanager' ); ?>>Google Ad Manager</option>
						</select>
						<p class="description"><?php echo esc_html( desk_t( 'Az AdSense a legegyszerűbb: a fiók jóváhagyása után a kód magától kitölti a helyeket.', 'AdSense is the simplest: after the account is approved, the code fills the places by itself.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change_ads_client"><?php echo esc_html( desk_t( 'AdSense publisher azonosító', 'AdSense publisher id' ) ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="change_ads_client" name="adsense_client" value="<?php echo esc_attr( $setting['adsense_client'] ); ?>" placeholder="ca-pub-0000000000000000">
						<p class="description"><?php echo esc_html( desk_t( 'Az AdSense fiókban: Fiók -> Fiók adatai.', 'In the AdSense account: Account -> Account information.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change_ads_gpt"><?php echo esc_html( desk_t( 'Ad Manager hálózati kód', 'Ad Manager network code' ) ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="change_ads_gpt" name="gpt_network" value="<?php echo esc_attr( $setting['gpt_network'] ); ?>" placeholder="12345678">
						<p class="description"><?php echo esc_html( desk_t( 'Csak az Ad Managerhez kell.', 'Only needed for Ad Manager.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'Kapcsolók', 'Switches' ) ); ?></th>
					<td>
						<label><input type="checkbox" name="test" value="1" <?php checked( $setting['test'], '1' ); ?>>
							<?php echo esc_html( desk_t( 'Próba üzem, fiók nélkül', 'Test mode, without an account' ) ); ?></label><br>
						<label><input type="checkbox" name="hide_readers" value="1" <?php checked( $setting['hide_readers'], '1' ); ?>>
							<?php echo esc_html( desk_t( 'Az előfizetők nem látnak hirdetést', 'Subscribers see no advertising' ) ); ?></label>
					</td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'Helyek', 'Places' ) ); ?></h2>
			<p class="description">
				<?php echo esc_html( desk_t( 'Minden helyre a hirdetési egység azonosítója kerül. Üres hely nem jelenik meg.', 'Each place takes the id of an ad unit. An empty place shows nothing.' ) ); ?>
			</p>
			<table class="widefat striped" style="max-width:820px">
				<thead><tr>
					<th><?php echo esc_html( desk_t( 'Hely', 'Place' ) ); ?></th>
					<th><?php echo esc_html( desk_t( 'Egység azonosító', 'Unit id' ) ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( places() as $key => $label ) : ?>
					<tr>
						<td><label for="change_ads_slot_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></td>
						<td><input type="text" class="regular-text" id="change_ads_slot_<?php echo esc_attr( $key ); ?>" name="slots[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $setting['slots'][ $key ] ); ?>"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php echo esc_html( desk_t( 'Hirdetési szigetek', 'Advertising islands' ) ); ?></h2>
			<p class="description">
				<?php echo esc_html( desk_t( 'A sziget egy névvel jelölt hely az oldalon: videó, mozgó háttér, kép, szöveg vagy hálózati egység. A lap dönt, a téma csak a hely nevét mondja.', 'An island is a named place of the page: a video, a moving background, a picture, a text or a network unit. The desk decides, the theme only names the place.' ) ); ?>
			</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'Kapcsolók', 'Switches' ) ); ?></th>
					<td>
						<label><input type="checkbox" name="islands" value="1" <?php checked( $setting['islands'], '1' ); ?>>
							<?php echo esc_html( desk_t( 'A szigetek bekapcsolva', 'The islands are on' ) ); ?></label><br>
						<label><input type="checkbox" name="island_auto" value="1" <?php checked( $setting['island_auto'], '1' ); ?>>
							<?php echo esc_html( desk_t( 'A lap magától beteszi a szigetet, ha a téma nem jelöl helyet', 'The plugin puts the island in the page when the theme names no place' ) ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change_ads_exclude"><?php echo esc_html( desk_t( 'Hirdetés nélküli címek', 'Addresses without an island' ) ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="change_ads_exclude" name="island_exclude" value="<?php echo esc_attr( $setting['island_exclude'] ); ?>" placeholder="/account,/subscribe">
						<p class="description"><?php echo esc_html( desk_t( 'Vesszővel elválasztva. A fiók és az előfizetés oldala alapból tiszta.', 'Separated by commas. The account and the subscribe page are clear by default.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change_ads_speed"><?php echo esc_html( desk_t( 'Mozgó háttér sebessége', 'Speed of the moving background' ) ); ?></label></th>
					<td>
						<input type="number" min="4" max="60" step="1" id="change_ads_speed" name="motion_speed" value="<?php echo esc_attr( $setting['motion_speed'] ); ?>">
						<?php echo esc_html( desk_t( 'másodperc egy körre', 'seconds for one round' ) ); ?>
					</td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'Nyelvek és kiadások', 'Languages and editions' ) ); ?></h2>
			<p class="description">
				<?php echo esc_html( desk_t( 'Egy sor egy nyelv vagy kiadás: kód | név. A hirdetésnél ebből választ a lap. Üresen a change-wire kiadásai és a lap nyelve.', 'One line for one language or edition: code | name. The advert picks from this list. Empty, the editions of change-wire and the language of the paper.' ) ); ?>
			</p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="change_ads_languages"><?php echo esc_html( desk_t( 'Nyelvek', 'Languages' ) ); ?></label></th>
					<td>
						<textarea id="change_ads_languages" name="languages_text" rows="6" class="large-text code" placeholder="hu | Magyar&#10;en | English&#10;de | Deutschland"><?php echo esc_textarea( pairs_text( language_list() ) ); ?></textarea>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change_ads_editions"><?php echo esc_html( desk_t( 'Kiadások', 'Editions' ) ); ?></label></th>
					<td>
						<textarea id="change_ads_editions" name="editions_text" rows="6" class="large-text code" placeholder="dubai | Dubai&#10;paris | Paris"><?php echo esc_textarea( pairs_text( edition_list_desk() ) ); ?></textarea>
						<p class="description"><?php echo esc_html( desk_t( 'A jelenlegi kiadás a change-wire cookie-ból jön, ha az a lapon van.', 'The current edition comes from the change-wire cookie when that plugin is on.' ) ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'Saját hirdetések', 'Own adverts' ) ); ?></h2>
			<?php if ( ! owns_adverts() ) : ?>
				<p class="description"><?php echo esc_html( desk_t( 'A saját hirdetések típusát a téma adja. Ez a lap a hálózat helyeit állítja.', 'The theme carries the own-advert type. This screen sets the network places.' ) ); ?></p>
			<?php else : ?>
				<p class="description"><?php echo esc_html( desk_t( 'Egy hirdetés a Hirdetések menüben készül: hely, kép vagy szöveg, hivatkozás és a napok. A hely csak akkor jelenik meg, ha abban a helyben ma fut hirdetés.', 'An advert lives in the Adverts menu: a place, a picture or a text, a link and the days. A place prints only when an advert runs there today.' ) ); ?></p>
				<p>
					<a class="button" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . AD_TYPE ) ); ?>"><?php echo esc_html( desk_t( 'Új hirdetés', 'New advert' ) ); ?></a>
					<a class="button-link" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . AD_TYPE ) ); ?>"><?php echo esc_html( desk_t( 'A hirdetések listája', 'The list of the adverts' ) ); ?></a>
				</p>
				<p class="description">
					<?php echo esc_html( desk_t( 'Bármely témában egy sorral beilleszthető:', 'Any theme prints a place with one call:' ) ); ?>
					<code>&lt;?php change_ad_place( 'front' ); ?&gt;</code>
				</p>
			<?php endif; ?>

			<h2>ads.txt</h2>
			<p class="description">
				<?php
				echo esc_html(
					desk_t(
						'A fájl a lap gyökerén jelenik meg: ',
						'The file is served from the root of the paper: '
					)
				);
				?>
				<code><?php echo esc_html( home_url( '/ads.txt' ) ); ?></code>
			</p>
			<textarea name="ads_txt" rows="6" class="large-text code" placeholder="google.com, pub-0000000000000000, DIRECT, f08c47fec0942fa0"><?php echo esc_textarea( $setting['ads_txt'] ); ?></textarea>

			<p class="description" style="margin-top:1em">
				<?php echo esc_html( desk_t( 'Bármely témában bárhova beilleszthető:', 'It fits any theme, anywhere:' ) ); ?>
				<code>[change_ad place="article_middle"]</code>
			</p>

			<?php submit_button( desk_t( 'Mentés', 'Save' ) ); ?>
		</form>
	</div>
	<?php
}

/**
 * Save the screen.
 */
function save_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You may not do this.' ) ) );
	}

	check_admin_referer( 'change_ads_save' );

	$slots = array();

	foreach ( array_keys( places() ) as $place ) {
		$slots[ $place ] = isset( $_POST['slots'][ $place ] ) ? sanitize_text_field( wp_unslash( (string) $_POST['slots'][ $place ] ) ) : '';
	}

	$network = isset( $_POST['network'] ) ? sanitize_key( wp_unslash( (string) $_POST['network'] ) ) : 'none';

	if ( ! in_array( $network, array( 'none', 'adsense', 'admanager' ), true ) ) {
		$network = 'none';
	}

	$client = isset( $_POST['adsense_client'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['adsense_client'] ) ) : '';

	update_option(
		OPTION,
		array(
			'network'        => $network,
			'adsense_client' => $client,
			'gpt_network'    => isset( $_POST['gpt_network'] ) ? preg_replace( '/[^0-9]/', '', wp_unslash( (string) $_POST['gpt_network'] ) ) : '',
			'test'           => isset( $_POST['test'] ) ? '1' : '0',
			'hide_readers'   => isset( $_POST['hide_readers'] ) ? '1' : '0',
			'ads_txt'        => isset( $_POST['ads_txt'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['ads_txt'] ) ) : '',
			'slots'          => $slots,
			'islands'        => isset( $_POST['islands'] ) ? '1' : '0',
			'island_auto'    => isset( $_POST['island_auto'] ) ? '1' : '0',
			'island_exclude' => isset( $_POST['island_exclude'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['island_exclude'] ) ) : '',
			'motion_speed'   => isset( $_POST['motion_speed'] ) ? (string) max( 4, min( 60, (int) $_POST['motion_speed'] ) ) : '18',
			'languages'      => parse_pairs( isset( $_POST['languages_text'] ) ? (string) wp_unslash( $_POST['languages_text'] ) : '' ),
			'editions'       => parse_pairs( isset( $_POST['editions_text'] ) ? (string) wp_unslash( $_POST['editions_text'] ) : '' ),
		),
		false
	);

	if ( function_exists( 'ChangeEditorial\\log_add' ) ) {
		\ChangeEditorial\log_add( 'ads', 0, $network );
	}

	wp_safe_redirect( add_query_arg( 'change_ads_saved', '1', admin_url( 'edit.php?page=change-ads' ) ) );
	exit;
}
add_action( 'admin_post_change_ads_save', __NAMESPACE__ . '\\save_settings' );

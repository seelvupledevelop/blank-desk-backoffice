<?php
/**
 * The market screen of the desk and the save step.
 *
 * @package ChangeMarket
 */

declare( strict_types = 1 );

namespace ChangeMarket;

defined( 'ABSPATH' ) || exit;

/**
 * The menu line of the market settings, under the stories.
 */
function market_menu(): void {
	// UI phase 1: the screen is a submenu of Blank Desk. The slug and capability do not change.
	add_submenu_page(
		'bd',
		desk_t( 'Piac', 'Markets' ),
		desk_t( 'Piac', 'Markets' ),
		'manage_options',
		'change-market',
		__NAMESPACE__ . '\\screen'
	);
}
add_action( 'admin_menu', __NAMESPACE__ . '\\market_menu', 13 );

/**
 * The style of the ticker on the screen of this plugin only.
 *
 * @param string $hook The screen.
 */
function admin_assets( string $hook ): void {
	if ( ! in_array( $hook, array( 'posts_page_change-market', 'blank-desk_page_change-market' ), true ) ) {
		return;
	}

	wp_enqueue_style( 'change-market-admin', CHANGE_MARKET_URL . 'assets/market.css', array(), CHANGE_MARKET_VERSION );
	wp_enqueue_script( 'change-market-admin', CHANGE_MARKET_URL . 'assets/market.js', array(), CHANGE_MARKET_VERSION, true );
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\admin_assets' );

/**
 * The parts a writer may copy, part => name.
 *
 * @return array<string, string>
 */
function parts(): array {
	return array(
		'ticker'  => desk_t( 'Futó sor', 'Ticker' ),
		'quotes'  => desk_t( 'Ár-kártyák', 'Quote cards' ),
		'coins'   => desk_t( 'Érmék', 'Coins' ),
		'convert' => desk_t( 'Átszámító', 'Converter' ),
		'news'    => desk_t( 'Hírfutó', 'News ticker' ),
	);
}

/**
 * The designs, key => name.
 *
 * @return array<string, string>
 */
function designs(): array {
	return array(
		'plain' => desk_t( 'Egyszerű', 'Plain' ),
		'panel' => desk_t( 'Doboz', 'Panel' ),
		'paper' => desk_t( 'Papír', 'Paper' ),
		'dark'  => desk_t( 'Sötét', 'Dark' ),
	);
}

/**
 * The shortcode of one part, ready to copy.
 */
function part_code( string $part, string $design, string $symbols = '', int $count = 10 ): string {
	$part   = array_key_exists( $part, parts() ) ? $part : 'ticker';
	$design = design_of( $design );
	$list   = (string) preg_replace( '/[^A-Za-z0-9.,\-\^]/', '', $symbols );
	$list   = '' !== $list ? $list : 'AAPL,MSFT,NVDA';
	$count  = max( 1, min( 50, $count ) );

	switch ( $part ) {
		case 'quotes':
			return sprintf( '[change_quotes symbols="%s" layout="cards" design="%s"]', $list, $design );

		case 'coins':
			return sprintf( '[change_coins limit="%d" design="%s"]', $count, $design );

		case 'convert':
			return sprintf( '[change_convert amount="100" from="EUR" to="USD" design="%s"]', $design );

		case 'news':
			return sprintf( '[change_news_ticker limit="%d" design="%s"]', min( 20, $count ), $design );
	}

	return sprintf( '[change_ticker design="%s"]', $design );
}

/**
 * The part of the builder, as HTML.
 */
function part_preview( string $part, string $design, string $symbols, int $count ): string {
	return (string) do_shortcode( part_code( $part, $design, $symbols, $count ) );
}

/**
 * The screen: the symbols, the currency, the speed and the theme, with a live
 * ticker above them and the codes to copy.
 */
function screen(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You may not open this page.' ) ) );
	}

	$saved  = settings();
	$from   = key_source();
	$notice = isset( $_GET['change_market_saved'] ) ? sanitize_key( (string) $_GET['change_market_saved'] ) : '';
	$test   = isset( $_GET['change_market_test'] ) ? sanitize_key( (string) $_GET['change_market_test'] ) : '';
	$text   = isset( $_GET['change_market_text'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['change_market_text'] ) ) : '';
	?>
	<div class="wrap bd-ui-page">
		<div class="bd-ui-page-header"><h1><?php echo esc_html( desk_t( 'Piac', 'Markets' ) ); ?></h1></div>

		<?php if ( '1' === $notice ) : ?>
			<div class="bd-ui-notice bd-ui-notice-ok is-dismissible"><p><?php echo esc_html( desk_t( 'A beállítás elmentve.', 'The settings are saved.' ) ); ?></p></div>
		<?php endif; ?>

		<?php if ( '1' === $test ) : ?>
			<div class="bd-ui-notice bd-ui-notice-ok is-dismissible"><p><?php echo esc_html( $text ); ?></p></div>
		<?php endif; ?>

		<?php if ( '0' === $test ) : ?>
			<div class="bd-ui-notice bd-ui-notice-bad is-dismissible"><p><?php echo esc_html( $text ); ?></p></div>
		<?php endif; ?>

		<?php if ( 'removed' === $notice ) : ?>
			<div class="bd-ui-notice bd-ui-notice-ok is-dismissible"><p><?php echo esc_html( desk_t( 'A mentett kulcs kikerült az adatbázisból.', 'The saved key is removed from the database.' ) ); ?></p></div>
		<?php endif; ?>

		<?php
		$part     = isset( $_GET['part'] ) ? sanitize_key( (string) $_GET['part'] ) : 'ticker';
		$design   = isset( $_GET['design'] ) ? sanitize_key( (string) $_GET['design'] ) : 'plain';
		$symbols  = isset( $_GET['symbols'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['symbols'] ) ) : '';
		$count    = isset( $_GET['count'] ) ? (int) $_GET['count'] : 10;
		$part     = array_key_exists( $part, parts() ) ? $part : 'ticker';
		$design   = design_of( $design );
		$code     = part_code( $part, $design, $symbols, $count );
		$preview  = part_preview( $part, $design, $symbols, $count );
		?>

		<h2><?php echo esc_html( desk_t( 'Másolás bármely oldalra', 'Copy to any page' ) ); ?></h2>
		<p class="description">
			<?php echo esc_html( desk_t( 'Válassz egy részt és egy külsőt, majd másold a kódot a Shortcode blokkba, bármely oldalra vagy bejegyzésbe. Bármely téma mutatja.', 'Choose a part and a look, then copy the code into the Shortcode block of any page or story. Any theme shows it.' ) ); ?>
		</p>

		<form class="bd-ui-toolbar" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="change-market">
			<p>
				<label for="change_market_part"><?php echo esc_html( desk_t( 'Rész', 'Part' ) ); ?></label>
				<select id="change_market_part" name="part">
					<?php foreach ( parts() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $part, $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="change_market_design"><?php echo esc_html( desk_t( 'Külső', 'Look' ) ); ?></label>
				<select id="change_market_design" name="design">
					<?php foreach ( designs() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $design, $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="change_market_builder_symbols"><?php echo esc_html( desk_t( 'Jelzések', 'Symbols' ) ); ?></label>
				<input type="text" id="change_market_builder_symbols" name="symbols" value="<?php echo esc_attr( $symbols ); ?>" class="regular-text code" placeholder="AAPL,MSFT,NVDA">
				<label for="change_market_builder_count"><?php echo esc_html( desk_t( 'Darab', 'Count' ) ); ?></label>
				<input type="number" min="1" max="50" id="change_market_builder_count" name="count" value="<?php echo esc_attr( (string) max( 1, min( 50, $count ) ) ); ?>" class="small-text">
				<button type="submit" class="button"><?php echo esc_html( desk_t( 'Kód mutatása', 'Show the code' ) ); ?></button>
			</p>
		</form>

		<p>
			<label for="change-market-code" class="screen-reader-text"><?php echo esc_html( desk_t( 'A kód', 'The code' ) ); ?></label>
			<textarea id="change-market-code" class="large-text code" rows="2" readonly onclick="this.select();"><?php echo esc_textarea( $code ); ?></textarea>
		</p>
		<p>
			<button type="button" class="button button-primary" data-change-market-copy="change-market-code" data-copied="<?php echo esc_attr( desk_t( 'Kimásolva', 'Copied' ) ); ?>"><?php echo esc_html( desk_t( 'Kód másolása', 'Copy the code' ) ); ?></button>
		</p>

		<h2><?php echo esc_html( desk_t( 'Előnézet', 'Preview' ) ); ?></h2>
		<div class="change-market-builder-preview">
			<?php echo $preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer. ?>
		</div>

		<h2><?php echo esc_html( desk_t( 'Így néz ki most', 'How it looks now' ) ); ?></h2>
		<div class="change-market-admin-preview">
			<?php
			echo ticker_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
				array(
					'label' => desk_t( 'Piac', 'Markets' ),
					'move'  => false,
					'speed' => (int) $saved['speed'],
				)
			);
			?>
		</div>

		<form class="bd-ui-form-section" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_market_save">
			<?php wp_nonce_field( 'change_market_save' ); ?>

			<h2><?php echo esc_html( desk_t( 'Jelzések', 'Symbols' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="change_market_stocks"><?php echo esc_html( desk_t( 'Részvények', 'Shares' ) ); ?></label></th>
					<td>
						<input type="text" class="large-text code" id="change_market_stocks" name="stocks" value="<?php echo esc_attr( (string) $saved['stocks'] ); ?>" placeholder="AAPL,MSFT,SPY">
						<p class="description"><?php echo esc_html( desk_t( 'Vesszővel elválasztva. A Nasdaq adatai, késleltetve. Legfeljebb nyolc.', 'Separated by commas. Nasdaq data, delayed. Eight at most.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change_market_coins"><?php echo esc_html( desk_t( 'Kripto', 'Coins' ) ); ?></label></th>
					<td>
						<input type="text" class="large-text code" id="change_market_coins" name="coins" value="<?php echo esc_attr( (string) $saved['coins'] ); ?>" placeholder="BTC,ETH,SOL">
						<p class="description"><?php echo esc_html( desk_t( 'Rövid jelzés vagy CoinGecko azonosító, vesszővel elválasztva.', 'A short symbol or a CoinGecko id, separated by commas.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change_market_currency"><?php echo esc_html( desk_t( 'A paper pénzneme', 'The currency of the paper' ) ); ?></label></th>
					<td>
						<input type="text" class="regular-text code" id="change_market_currency" name="currency" value="<?php echo esc_attr( (string) $saved['currency'] ); ?>" maxlength="3" placeholder="EUR">
						<p class="description"><?php echo esc_html( desk_t( 'Három betű, például HUF. Ez lesz az átszámító első pénzneme.', 'Three letters, for example HUF. It is the first currency of the converter.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="change_market_source"><?php echo esc_html( desk_t( 'Kulcsos forrás', 'Keyed source' ) ); ?></label></th>
					<td>
						<select id="change_market_source" name="source">
							<option value="none" <?php selected( (string) $saved['source'], 'none' ); ?>><?php echo esc_html( desk_t( 'Nincs kulcs: Nasdaq, amerikai részvények', 'No key: Nasdaq, American shares' ) ); ?></option>
							<option value="twelvedata" <?php selected( (string) $saved['source'], 'twelvedata' ); ?>>Twelve Data</option>
							<option value="alphavantage" <?php selected( (string) $saved['source'], 'alphavantage' ); ?>>Alpha Vantage</option>
							<option value="eodhd" <?php selected( (string) $saved['source'], 'eodhd' ); ?>>EODHD</option>
						</select>
						<p class="description">
							<?php echo esc_html( desk_t( 'A kulcs nélküli Nasdaq csak az amerikai részvényeket ismeri. Egy ingyenes kulcs indexet, árut és más tőzsde részvényét is adja.', 'The keyless Nasdaq knows the American shares only. A free key adds an index, a commodity and a share of another exchange.' ) ); ?>
						</p>
						<p class="description">
							<?php echo esc_html( desk_t( 'Twelve Data: SPX, DJI, IXIC, EUR/USD, XAU/USD. EODHD: AAPL.US, GSPC.INDX, XAUUSD.FOREX. Alpha Vantage: részvény csak.', 'Twelve Data: SPX, DJI, IXIC, EUR/USD, XAU/USD. EODHD: AAPL.US, GSPC.INDX, XAUUSD.FOREX. Alpha Vantage: a share only.' ) ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'A kulcs', 'The key' ) ); ?></th>
					<td>
						<?php if ( 'config' === $from ) : ?>
							<p><strong>wp-config.php</strong>: <code>CHANGE_MARKET_KEY</code></p>
							<p class="description"><?php echo esc_html( desk_t( 'A kulcs a wp-config.php fájlból jön. Nem kerül az adatbázisba, így nem kerülhet a mentett SQL-be vagy a mentett fájlokba. A cseréhez írd át azt az egy sort.', 'The key comes from wp-config.php. It does not enter the database, so it cannot enter the saved SQL or the saved files. To change it, edit that one line.' ) ); ?></p>
						<?php elseif ( 'env' === $from ) : ?>
							<p><strong><?php echo esc_html( desk_t( 'Környezeti változó', 'Environment variable' ) ); ?></strong>: <code>CHANGE_MARKET_KEY</code></p>
							<p class="description"><?php echo esc_html( desk_t( 'A kulcs a futtató környezetből jön. Nem kerül az adatbázisba, így nem kerülhet a mentett SQL-be vagy a mentett fájlokba.', 'The key comes from the running environment. It does not enter the database, so it cannot enter the saved SQL or the saved files.' ) ); ?></p>
						<?php elseif ( 'database' === $from ) : ?>
							<div class="bd-ui-notice bd-ui-notice-warn inline"><p>
								<?php echo esc_html( desk_t( 'A 0.2.0 verzió kulcsa az adatbázisban ül, és egy adatbázis-mentéssel elutazna. Tedd a kulcsot a wp-config.php fájlba, és töröld innen.', 'A key of version 0.2.0 sits in the database, and a database dump would carry it. Put the key in wp-config.php, and remove it here.' ) ); ?>
							</p></div>
							<p>
								<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=change_market_remove_key' ), 'change_market_remove_key' ) ); ?>"><?php echo esc_html( desk_t( 'A mentett kulcs törlése', 'Remove the saved key' ) ); ?></a>
							</p>
							<p class="description"><?php echo esc_html( desk_t( 'A törlés után a kulcs csak a wp-config.php fájlból vagy a környezetből jön.', 'After the removal the key comes from wp-config.php or the environment only.' ) ); ?></p>
						<?php else : ?>
							<p><?php echo esc_html( desk_t( 'A kulcs a wp-config.php fájlba kerül:', 'The key goes into wp-config.php:' ) ); ?></p>
							<pre><code>define( 'CHANGE_MARKET_KEY', 'your-key' );</code></pre>
							<p><?php echo esc_html( desk_t( 'vagy a futtató környezetbe, ezen a néven:', 'or into the running environment, with this name:' ) ); ?> <code>CHANGE_MARKET_KEY</code></p>
							<p class="description"><?php echo esc_html( desk_t( 'A kulcs nem kerül az adatbázisba, így nem kerülhet a blank.sql.gz fájlba vagy a mentett fájlokba. Ingyenes keret: Twelve Data 800 hívás naponta, Alpha Vantage 25, EODHD 20.', 'The key does not enter the database, so it cannot enter blank.sql.gz or the saved files. Free limit: Twelve Data 800 calls a day, Alpha Vantage 25, EODHD 20.' ) ); ?></p>
						<?php endif; ?>
						<p>
							<button type="submit" class="button" name="check" value="1"><?php echo esc_html( desk_t( 'Mentés és ellenőrzés', 'Save and check' ) ); ?></button>
							<span class="description"><?php echo esc_html( desk_t( 'Egy jelzést kérdez meg, és megmutatja az árát vagy a hiba szövegét.', 'It asks for one symbol, and shows its price or the text of the error.' ) ); ?></span>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'Megjelenés', 'Look' ) ); ?></th>
					<td>
						<label for="change_market_speed"><?php echo esc_html( desk_t( 'A futás ideje, másodperc', 'One run, seconds' ) ); ?></label>
						<input type="number" min="15" max="120" step="1" id="change_market_speed" name="speed" value="<?php echo esc_attr( (string) $saved['speed'] ); ?>" class="small-text">
						<p class="description"><?php echo esc_html( desk_t( 'Mennyi idő alatt fut végig a sor. A nagyobb szám lassabb.', 'How long one run of the line takes. A bigger number is slower.' ) ); ?></p>
						<p>
							<label for="change_market_theme"><?php echo esc_html( desk_t( 'A beágyazások témája', 'The theme of the embeds' ) ); ?></label>
							<select id="change_market_theme" name="theme">
								<option value="light" <?php selected( (string) $saved['theme'], 'light' ); ?>><?php echo esc_html( desk_t( 'Világos', 'Light' ) ); ?></option>
								<option value="dark" <?php selected( (string) $saved['theme'], 'dark' ); ?>><?php echo esc_html( desk_t( 'Sötét', 'Dark' ) ); ?></option>
							</select>
						</p>
					</td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'A shortcode-ok', 'The shortcodes' ) ); ?></h2>
			<p class="description">
				<?php echo esc_html( desk_t( 'Bármely témában, bármely oldalon vagy bejegyzésben.', 'In any theme, on any page or story.' ) ); ?>
			</p>
			<p>
				<code>[change_ticker]</code>
				<code>[change_quotes symbols="AAPL,MSFT"]</code>
				<code>[change_coins limit="10"]</code>
				<code>[change_convert amount="100" from="EUR" to="USD"]</code>
				<code>[change_chart symbol="NASDAQ:AAPL"]</code>
				<code>[change_screener market="stocks"]</code>
				<code>[change_heatmap market="crypto"]</code>
				<code>[change_calendar]</code>
				<code>[change_market_news]</code>
				<code>[change_news_ticker limit="6"]</code>
			</p>

			<h2><?php echo esc_html( desk_t( 'Honnan jön az adat', 'Where the data comes from' ) ); ?></h2>
			<p class="description">
				<?php echo esc_html( desk_t( 'Részvény: Nasdaq, késleltetve, kulcs nélkül; kulccsal a választott forrás. Kripto: CoinGecko, kulcs nélkül. Árfolyam: Európai Központi Bank a frankfurter.dev oldalon, kulcs nélkül. Grafikon, szűrő, hőtérkép, naptár és piaci hír: TradingView beágyazás, kulcs nélkül. Az árak tájékoztatók, nem kereskedési árak.', 'Shares: Nasdaq, delayed, no key; with a key, the chosen source. Coins: CoinGecko, no key. Rates: the European Central Bank through frankfurter.dev, no key. Chart, screener, heatmap, calendar and market news: a TradingView embed, no key. The prices are for information, not for trading.' ) ); ?>
			</p>

			<?php submit_button( desk_t( 'Mentés', 'Save' ) ); ?>
		</form>
	</div>
	<?php
}

/**
 * Save the screen.
 */
function save(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You may not do this.' ) ) );
	}

	check_admin_referer( 'change_market_save' );

	$stocks   = isset( $_POST['stocks'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['stocks'] ) ) : '';
	$coins    = isset( $_POST['coins'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['coins'] ) ) : '';
	$currency = isset( $_POST['currency'] ) ? strtoupper( sanitize_key( wp_unslash( (string) $_POST['currency'] ) ) ) : 'EUR';
	$speed    = isset( $_POST['speed'] ) ? max( 15, min( 120, (int) $_POST['speed'] ) ) : 45;
	$theme    = isset( $_POST['theme'] ) ? sanitize_key( wp_unslash( (string) $_POST['theme'] ) ) : 'light';
	$source   = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( (string) $_POST['source'] ) ) : 'none';
	$old      = settings();

	/* A key in the database would travel in a dump. A key of an older version
	 * is kept until the desk removes it, but a key of wp-config or of the
	 * environment clears it at the next save. */
	$key = ( 'database' === key_source() && 'none' !== $source ) ? (string) $old['key'] : '';

	if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
		$currency = 'EUR';
	}

	if ( ! in_array( $source, array( 'none', 'twelvedata', 'alphavantage', 'eodhd' ), true ) ) {
		$source = 'none';
	}

	$clean = array(
		'stocks'   => implode( ',', array_slice( stock_symbols( $stocks ), 0, 20 ) ),
		'coins'    => implode( ',', array_slice( coin_list( $coins ), 0, 20 ) ),
		'currency' => $currency,
		'speed'    => (string) $speed,
		'theme'    => in_array( $theme, array( 'light', 'dark' ), true ) ? $theme : 'light',
		'source'   => $source,
		'key'      => $key,
	);

	update_option( OPTION, $clean, false );

	if ( function_exists( 'ChangeEditorial\\log_add' ) ) {
		\ChangeEditorial\log_add( 'market', 0, $clean['stocks'] );
	}

	if ( isset( $_POST['check'] ) ) {
		$result = source_test();

		wp_safe_redirect(
			add_query_arg(
				array(
					'change_market_test' => $result['ok'] ? '1' : '0',
					'change_market_text' => (string) $result['text'],
				),
				admin_url( 'admin.php?page=change-market' )
			)
		);
		exit;
	}

	wp_safe_redirect( add_query_arg( 'change_market_saved', '1', admin_url( 'admin.php?page=change-market' ) ) );
	exit;
}
add_action( 'admin_post_change_market_save', __NAMESPACE__ . '\\save' );

/**
 * Remove a key left in the database.
 */
function remove_key(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You may not do this.' ) ) );
	}

	check_admin_referer( 'change_market_remove_key' );

	$clean         = settings();
	$clean['key']  = '';
	update_option( OPTION, $clean, false );

	wp_safe_redirect( add_query_arg( 'change_market_saved', 'removed', admin_url( 'admin.php?page=change-market' ) ) );
	exit;
}
add_action( 'admin_post_change_market_remove_key', __NAMESPACE__ . '\\remove_key' );

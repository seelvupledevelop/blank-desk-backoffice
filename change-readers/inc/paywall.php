<?php
/**
 * The paywall of the paper: the part of a story that only subscribers read.
 *
 * The desk sets it on the Paywall screen under Articles. A story follows the
 * paper, or the desk opens it or closes it on its own. A reader counts as a
 * subscriber when the desk marks the account. The people of the desk read
 * everything, signed in or not.
 *
 * @package ChangePaper
 */

declare( strict_types = 1 );

namespace ChangeReaders;

defined( 'ABSPATH' ) || exit;

/** Where the paywall settings live. */
const PAYWALL_OPTION = 'change_paywall';

/** A story's own word on the wall: '', 'open' or 'locked'. */
const META_PAYWALL = '_change_paywall';

/** How many paragraphs a reader gets before the wall. */
const PAYWALL_FREE = 3;

/**
 * How many days a story stays open to every plan. The plans with the archive
 * read the older stories too.
 */
const PAYWALL_ARCHIVE_DAYS = 30;

/** The cookie that holds the pass of a reader. */
const PASS_COOKIE = 'change_pass';

/**
 * The pass of one address: a secret mark of the site over the address, so the
 * cookie holds no address.
 *
 * @param string $email The address.
 */
function paywall_pass( string $email ): string {
	return hash_hmac( 'sha256', strtolower( trim( $email ) ), wp_salt( 'auth' ) );
}

/**
 * The link that opens the paper for one address on another device.
 *
 * @param string $email The address.
 */
function paywall_access_url( string $email ): string {
	return add_query_arg( 'change_access', paywall_pass( $email ), home_url( '/' ) );
}

/**
 * The address behind the pass of this browser, when its subscription runs.
 */
function paywall_pass_email(): string {
	$pass = isset( $_COOKIE[ PASS_COOKIE ] ) ? sanitize_text_field( wp_unslash( (string) $_COOKIE[ PASS_COOKIE ] ) ) : '';

	if ( '' === $pass ) {
		return '';
	}

	foreach ( subscriptions_all() as $email => $one ) {
		if ( ! subscription_live( $one ) ) {
			continue;
		}

		if ( hash_equals( paywall_pass( (string) $email ), $pass ) ) {
			return (string) $email;
		}
	}

	return '';
}

/**
 * Does this browser hold the pass of an address with a running subscription?
 */
function paywall_pass_holder(): bool {
	return '' !== paywall_pass_email();
}

/**
 * Give the browser of a reader the pass of its address. It reads behind the
 * wall only when the desk lets the address through.
 *
 * @param string $email The address.
 */
function paywall_give_pass( string $email ): void {
	$pass = paywall_pass( $email );

	setcookie(
		PASS_COOKIE,
		$pass,
		array(
			'expires'  => time() + YEAR_IN_SECONDS,
			'path'     => '/',
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);

	$_COOKIE[ PASS_COOKIE ] = $pass;
}

/**
 * The access link: the browser takes the pass of the address and goes on to the
 * front page without the link in the address. A link that is not good, or not
 * let through, changes nothing.
 */
function paywall_open_link(): void {
	if ( ! isset( $_GET['change_access'] ) ) {
		return;
	}

	$pass = sanitize_text_field( wp_unslash( (string) $_GET['change_access'] ) );

	foreach ( subscriptions_all() as $email => $one ) {
		if ( ! subscription_live( $one ) ) {
			continue;
		}

		if ( ! hash_equals( paywall_pass( (string) $email ), $pass ) ) {
			continue;
		}

		paywall_give_pass( (string) $email );
		wp_safe_redirect( remove_query_arg( 'change_access' ) );
		exit;
	}
}
add_action( 'init', __NAMESPACE__ . '\paywall_open_link', 1 );

/**
 * The words of the paywall, in the language of the paper.
 *
 * @return array<string, string>
 */
function paywall_words(): array {
	if ( is_english( paper() ) ) {
		return array(
			'on'     => 'The paywall is on',
			'off'    => 'The paywall is off',
			'tag'    => 'Subscribers only',
			'title'  => 'This story is for subscribers',
			'lead'   => 'The paper lives on its readers, not on advertising. Subscribe to read every story in full. Cancel at any time.',
			'button' => 'Subscribe',
			'signin' => 'Already a subscriber? Sign in',
			'atag'   => 'Archive',
			'atitle' => 'This story is in the archive',
			'alead'  => 'Your plan reads the last %d days of the paper. Premium opens the whole archive.',
			'abutton' => 'See the plans',
		);
	}

	return array(
		'on'     => 'A fizetőfal áll',
		'off'    => 'A fizetőfal ki van kapcsolva',
		'tag'    => 'Csak előfizetőknek',
		'title'  => 'Ez a cikk előfizetőknek szól',
		'lead'   => 'A lapot az olvasók tartják fenn, nem a hirdetők. Fizess elő, és minden cikket végig olvashatsz. Bármikor lemondható.',
		'button' => 'Előfizetek',
		'signin' => 'Már előfizető vagy? Jelentkezz be',
		'atag'   => 'Archívum',
		'atitle' => 'Ez a cikk az archívumban van',
		'alead'  => 'A csomagod az utolsó %d nap cikkeit olvassa. A teljes archívumot a Prémium nyitja.',
		'abutton' => 'A csomagok',
	);
}

/**
 * The settings of the paywall, with the words of the paper when a field is
 * empty.
 *
 * @return array{on: bool, free: int, title: string, lead: string, button: string, url: string, signin: string}
 */
function paywall_settings(): array {
	$saved = get_option( PAYWALL_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();
	$words = paywall_words();

	return array(
		'on'     => (bool) ( $saved['on'] ?? true ),
		'free'   => max( 0, (int) ( $saved['free'] ?? PAYWALL_FREE ) ),
		'title'  => '' !== trim( (string) ( $saved['title'] ?? '' ) ) ? (string) $saved['title'] : $words['title'],
		'lead'   => '' !== trim( (string) ( $saved['lead'] ?? '' ) ) ? (string) $saved['lead'] : $words['lead'],
		'button' => '' !== trim( (string) ( $saved['button'] ?? '' ) ) ? (string) $saved['button'] : $words['button'],
		'url'    => '' !== trim( (string) ( $saved['url'] ?? '' ) ) ? (string) $saved['url'] : subscribe_url(),
		'signin' => '' !== trim( (string) ( $saved['signin'] ?? '' ) ) ? (string) $saved['signin'] : $words['signin'],
	);
}

/**
 * May this reader read behind the wall?
 */
function paywall_is_subscriber(): bool {
	if ( ! is_user_logged_in() ) {
		return paywall_pass_holder();
	}

	$user = wp_get_current_user();

	/* The desk reads its own paper. */
	if ( user_can( $user, 'edit_posts' ) ) {
		return true;
	}

	/* A reader with an account reads with it too, when its address subscribed. */
	$inside = paywall_pass_holder()
		|| subscription_active( (string) $user->user_email );

	return (bool) apply_filters( 'change_paper_paywall_subscriber', $inside, $user );
}

/**
 * The plan of this reader, when its subscription runs. The desk has no plan.
 */
function paywall_plan(): string {
	$email = paywall_pass_email();

	if ( '' === $email && is_user_logged_in() ) {
		$email = (string) wp_get_current_user()->user_email;
	}

	if ( '' === $email ) {
		return '';
	}

	$one = subscription_get( $email );

	return subscription_live( $one ) ? $one['plan'] : '';
}

/**
 * Does this reader open the archive of the paper?
 */
function paywall_archive_open(): bool {
	/* The desk reads its own paper, archive and all. */
	if ( is_user_logged_in() && user_can( wp_get_current_user(), 'edit_posts' ) ) {
		return true;
	}

	return plan_opens_archive( paywall_plan() );
}

/**
 * How many days a story stays open to every plan. The desk sets it on the
 * Prices and payment screen; zero keeps the number of the theme.
 */
function paywall_archive_days(): int {
	$set = function_exists( __NAMESPACE__ . '\\payment_settings' ) ? (int) payment_settings()['days'] : 0;

	if ( $set > 0 ) {
		return (int) apply_filters( 'change_paper_paywall_archive_days', $set );
	}

	return (int) apply_filters( 'change_paper_paywall_archive_days', PAYWALL_ARCHIVE_DAYS );
}

/**
 * Is this story older than the open window of the paper?
 *
 * @param \WP_Post $post The story.
 */
function paywall_is_archived( \WP_Post $post ): bool {
	$days = paywall_archive_days();

	if ( $days < 1 ) {
		return false;
	}

	$then = (int) get_post_time( 'U', true, $post, true );

	return $then > 0 && $then < time() - $days * DAY_IN_SECONDS;
}

/**
 * Does the wall stand in front of this story for the reader on the site?
 *
 * @param \WP_Post $post The story.
 */
function paywall_locked( \WP_Post $post ): bool {
	if ( 'post' !== $post->post_type ) {
		return false;
	}

	/* A writer looks at a draft before it goes on the page. */
	if ( is_preview() ) {
		return false;
	}

	$mode = (string) get_post_meta( (int) $post->ID, META_PAYWALL, true );

	if ( 'open' === $mode ) {
		return false;
	}

	if ( 'locked' !== $mode && ! paywall_settings()['on'] ) {
		return false;
	}

	/* A plan without the archive meets the wall at a story older than the window. */
	if ( ! paywall_archive_open() && paywall_is_archived( $post ) ) {
		return true;
	}

	return ! paywall_is_subscriber();
}

/**
 * The part of a story that a reader gets before the wall.
 *
 * The cut falls on the end of a paragraph, so no tag is left open. A story
 * written without paragraphs gives nothing before the wall.
 *
 * @param string $html The whole text of the story.
 * @param int    $free How many paragraphs to keep.
 */
function paywall_cut( string $html, int $free ): string {
	$free = max( 0, $free );

	if ( $free < 1 ) {
		return '';
	}

	$chunks = preg_split( '/(<\/p>)/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE );

	if ( ! is_array( $chunks ) || count( $chunks ) < 2 ) {
		return '';
	}

	$out   = '';
	$count = 0;

	foreach ( $chunks as $index => $chunk ) {
		$out .= $chunk;

		/* The odd chunks are the closing tags of the paragraphs. */
		if ( 1 !== $index % 2 ) {
			continue;
		}

		$count++;

		if ( $count >= $free ) {
			break;
		}
	}

	return $out;
}

/**
 * The box that stands where the story stops.
 *
 * @param \WP_Post $post The story.
 */
function paywall_box( \WP_Post $post ): string {
	$settings = paywall_settings();
	$words    = paywall_words();

	/* A subscriber whose plan stops at the open window gets the words of the archive. */
	$archive = paywall_is_subscriber() && ! paywall_archive_open() && paywall_is_archived( $post );

	$tag    = $archive ? $words['atag'] : $words['tag'];
	$title  = $archive ? $words['atitle'] : $settings['title'];
	$lead   = $archive ? sprintf( $words['alead'], paywall_archive_days() ) : $settings['lead'];
	$button = $archive ? $words['abutton'] : $settings['button'];

	return '<aside class="paywall" data-paywall="1" aria-label="' . esc_attr( $title ) . '">'
		. '<p class="paywall__tag">' . esc_html( $tag ) . '</p>'
		. '<p class="paywall__title">' . esc_html( $title ) . '</p>'
		. '<p class="paywall__lead">' . esc_html( $lead ) . '</p>'
		. '<p class="paywall__go">'
		. '<a class="paywall__button" href="' . esc_url( $settings['url'] ) . '">' . esc_html( $button ) . '</a>'
		. '</p>'
		. '<p class="paywall__signin"><a href="' . esc_url( wp_login_url( (string) get_permalink( $post ) ) ) . '">'
		. esc_html( $settings['signin'] ) . '</a></p>'
		. '</aside>';
}

/**
 * The wall in the feed: a reader who follows the paper on the site reads the
 * opening there too, not the whole text.
 *
 * @param string $content The text of the story.
 */
function paywall_feed( string $content ): string {
	if ( ! is_feed() ) {
		return $content;
	}

	$post = get_post();

	if ( ! $post instanceof \WP_Post || ! paywall_locked( $post ) ) {
		return $content;
	}

	$settings = paywall_settings();

	return paywall_cut( $content, $settings['free'] )
		. '<p><b>' . esc_html( $settings['title'] ) . '</b><br>'
		. '<a href="' . esc_url( $settings['url'] ) . '">' . esc_html( $settings['button'] ) . '</a></p>';
}
add_filter( 'the_content', __NAMESPACE__ . '\paywall_feed', 99 );

/**
 * The wall in the answer of the REST address: a reader without a subscription
 * gets the opening there too.
 *
 * @param \WP_REST_Response $response The answer.
 * @param \WP_Post          $post     The story.
 */
function paywall_rest( \WP_REST_Response $response, \WP_Post $post ): \WP_REST_Response {
	if ( 'post' !== $post->post_type || ! isset( $response->data['content']['rendered'] ) ) {
		return $response;
	}

	if ( ! paywall_locked( $post ) ) {
		return $response;
	}

	$settings = paywall_settings();

	$response->data['content']['rendered'] = paywall_cut( (string) $response->data['content']['rendered'], $settings['free'] )
		. '<p><b>' . esc_html( $settings['title'] ) . '</b></p>';

	return $response;
}
add_filter( 'rest_prepare_post', __NAMESPACE__ . '\paywall_rest', 20, 2 );

/**
 * The menu line of the paywall, under Articles.
 */
function paywall_menu(): void {
	add_submenu_page(
		'edit.php',
		desk_t( 'Fizetőfal', 'Paywall' ),
		desk_t( 'Fizetőfal', 'Paywall' ),
		'manage_options',
		'paper-paywall',
		__NAMESPACE__ . '\screen_paywall'
	);
}
add_action( 'admin_menu', __NAMESPACE__ . '\paywall_menu', 12 );

/**
 * The sheet of the desk on the paywall screen, the same as on the other
 * screens of the desk.
 *
 * @param string $hook The screen.
 */
function paywall_assets( string $hook ): void {
	$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';

	if ( 'paper-paywall' !== $page ) {
		return;
	}

	wp_enqueue_style(
		'change-desk',
		asset( 'css/backoffice.css' ),
		array(),
		(string) wp_get_theme()->get( 'Version' )
	);
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\paywall_assets' );

/**
 * The stories of the desk screen: the last forty that are on the page.
 *
 * @return array<int, \WP_Post>
 */
function paywall_stories(): array {
	return get_posts(
		array(
			'post_type'      => 'post',
			'post_status'    => array( 'publish', 'future' ),
			'posts_per_page' => 40,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
}

/**
 * How the wall stands in front of one story, in a word.
 *
 * @param \WP_Post $post The story.
 */
function paywall_state( \WP_Post $post ): string {
	$mode = (string) get_post_meta( (int) $post->ID, META_PAYWALL, true );

	if ( 'open' === $mode ) {
		return 'open';
	}

	if ( 'locked' === $mode ) {
		return 'locked';
	}

	return paywall_settings()['on'] ? 'locked' : 'open';
}

/**
 * The paywall screen of the desk.
 */
function screen_paywall(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$settings = paywall_settings();
	$stories  = paywall_stories();
	$behind   = 0;

	foreach ( $stories as $story ) {
		if ( 'locked' === paywall_state( $story ) ) {
			$behind++;
		}
	}
	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Fizetőfal', 'Paywall' ) ); ?></h1>
		<p class="description">
			<?php
			echo esc_html(
				desk_t(
					'A cikk első bekezdései mindenkinek látszanak, a többi az előfizetőknek. A lap beállítása alatt minden cikk a fal mögé kerül, kivéve amelyiket itt kinyitsz. Az újságírók mindent látnak.',
					'The first paragraphs of a story are open to everyone, the rest is for subscribers. Under the paper setting every story sits behind the wall, except the ones you open here. The people of the desk see everything.'
				)
			);
			?>
		</p>
		<p>
			<b><?php echo esc_html( $settings['on'] ? desk_t( 'A fizetőfal áll.', 'The paywall is on.' ) : desk_t( 'A fizetőfal ki van kapcsolva.', 'The paywall is off.' ) ); ?></b>
			<span class="change-muted">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: stories behind the wall, 2: running subscriptions. */
						desk_t( '%1$d cikk a fal mögött · %2$d aktív előfizetés', '%1$d stories behind the wall · %2$d running subscriptions' ),
						$behind,
						subscriptions_running()
					)
				);
				?>
				· <a href="<?php echo esc_url( admin_url( 'edit.php?page=paper-subs' ) ); ?>">
					<?php echo esc_html( desk_t( 'Az előfizetők és a csomagok', 'The readers and their plans' ) ); ?>
				</a>
			</span>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_paywall">
			<?php wp_nonce_field( 'change_paywall' ); ?>

			<h2><?php echo esc_html( desk_t( 'A fal', 'The wall' ) ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html( desk_t( 'Állapot', 'State' ) ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="on" value="1" <?php checked( $settings['on'] ); ?>>
							<?php echo esc_html( desk_t( 'A fizetőfal áll', 'The paywall is on' ) ); ?>
						</label>
						<p class="description"><?php echo esc_html( desk_t( 'Kikapcsolva minden cikk nyitva van, kivéve amelyiket itt bezársz.', 'Switched off, every story is open, except the ones you close here.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="paywall-free"><?php echo esc_html( desk_t( 'Ingyenes bekezdések', 'Free paragraphs' ) ); ?></label></th>
					<td>
						<input type="number" id="paywall-free" name="free" min="0" max="30" step="1" value="<?php echo esc_attr( (string) $settings['free'] ); ?>" class="small-text">
						<p class="description"><?php echo esc_html( desk_t( 'Ennyi bekezdést olvas a nem előfizető, azután jön a fal. A nulla bekezdés azt jelenti, hogy rögtön a fal jön.', 'The reader without a subscription gets this many paragraphs, then the wall. Zero means the wall comes at once.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="paywall-title"><?php echo esc_html( desk_t( 'A fal címe', 'The heading' ) ); ?></label></th>
					<td><input type="text" id="paywall-title" name="title" class="large-text" value="<?php echo esc_attr( $settings['title'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="paywall-lead"><?php echo esc_html( desk_t( 'A fal szövege', 'The text' ) ); ?></label></th>
					<td>
						<textarea id="paywall-lead" name="lead" rows="3" class="large-text"><?php echo esc_textarea( $settings['lead'] ); ?></textarea>
						<p class="description"><?php echo esc_html( desk_t( 'Egy üres mező a lap saját szavait használja.', 'An empty field uses the words of the paper.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="paywall-button"><?php echo esc_html( desk_t( 'A gomb felirata', 'The button' ) ); ?></label></th>
					<td><input type="text" id="paywall-button" name="button" class="regular-text" value="<?php echo esc_attr( $settings['button'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="paywall-url"><?php echo esc_html( desk_t( 'A gomb címe', 'The button address' ) ); ?></label></th>
					<td>
						<input type="url" id="paywall-url" name="url" class="large-text" value="<?php echo esc_attr( $settings['url'] ); ?>">
						<p class="description"><?php echo esc_html( desk_t( 'Az előfizetés oldala vagy a fizetés oldala.', 'The subscription page or the page of the payment.' ) ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="paywall-signin"><?php echo esc_html( desk_t( 'A belépés sora', 'The sign-in line' ) ); ?></label></th>
					<td><input type="text" id="paywall-signin" name="signin" class="large-text" value="<?php echo esc_attr( $settings['signin'] ); ?>"></td>
				</tr>
			</table>

			<h2><?php echo esc_html( desk_t( 'Cikkenként', 'Story by story' ) ); ?></h2>
			<p class="description"><?php echo esc_html( desk_t( 'A lap beállítása minden cikkre érvényes. Egy cikket itt nyithatsz ki vagy zárhatsz be külön.', 'The paper setting holds for every story. Here you can open or close one story on its own.' ) ); ?></p>
			<?php if ( array() === $stories ) : ?>
				<p><?php echo esc_html( desk_t( 'Még nincs megjelent cikk.', 'No story is on the page yet.' ) ); ?></p>
			<?php else : ?>
				<table class="widefat striped change-table">
					<thead>
						<tr>
							<th><?php echo esc_html( desk_t( 'Cikk', 'Story' ) ); ?></th>
							<th><?php echo esc_html( desk_t( 'Nap', 'Date' ) ); ?></th>
							<th><?php echo esc_html( desk_t( 'Most', 'Now' ) ); ?></th>
							<th><?php echo esc_html( desk_t( 'Beállítás', 'Setting' ) ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $stories as $story ) : ?>
							<?php $mode = (string) get_post_meta( (int) $story->ID, META_PAYWALL, true ); ?>
							<tr>
								<td data-label="<?php echo esc_attr( desk_t( 'Cikk', 'Story' ) ); ?>">
									<a href="<?php echo esc_url( (string) get_edit_post_link( $story->ID ) ); ?>"><b><?php echo esc_html( get_the_title( $story ) ); ?></b></a>
								</td>
								<td data-label="<?php echo esc_attr( desk_t( 'Nap', 'Date' ) ); ?>"><?php echo esc_html( get_the_date( 'Y-m-d', $story ) ); ?></td>
								<td data-label="<?php echo esc_attr( desk_t( 'Most', 'Now' ) ); ?>">
									<?php if ( 'locked' === paywall_state( $story ) ) : ?>
										<span class="change-warn"><?php echo esc_html( desk_t( 'fizetőfal', 'paywall' ) ); ?></span>
									<?php else : ?>
										<span class="change-ok"><?php echo esc_html( desk_t( 'nyitva', 'open' ) ); ?></span>
									<?php endif; ?>
								</td>
								<td data-label="<?php echo esc_attr( desk_t( 'Beállítás', 'Setting' ) ); ?>">
									<select name="story[<?php echo esc_attr( (string) $story->ID ); ?>]">
										<option value="" <?php selected( '', $mode ); ?>><?php echo esc_html( desk_t( 'A lap szerint', 'As the paper' ) ); ?></option>
										<option value="open" <?php selected( 'open', $mode ); ?>><?php echo esc_html( desk_t( 'Nyitva mindenkinek', 'Open to everyone' ) ); ?></option>
										<option value="locked" <?php selected( 'locked', $mode ); ?>><?php echo esc_html( desk_t( 'Előfizetőknek', 'Subscribers only' ) ); ?></option>
									</select>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<p>
				<?php
				echo esc_html(
					desk_t(
						'Az olvasók, a csomagok és a jóváhagyás az Előfizetések oldalon vannak.',
						'The readers, their plans and the approval are on the Subscriptions screen.'
					)
				);
				?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?page=paper-subs' ) ); ?>"><?php echo esc_html( desk_t( 'Előfizetések', 'Subscriptions' ) ); ?></a>
			</p>

			<p>
				<button class="button button-primary" type="submit"><?php echo esc_html( desk_t( 'Mentés', 'Save' ) ); ?></button>
				<a class="button" href="<?php echo esc_url( $settings['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( desk_t( 'Az előfizetés oldala', 'The subscription page' ) ); ?></a>
			</p>
		</form>
	</div>
	<?php
}

/**
 * Keep the paywall settings and the word of the stories.
 */
function save_paywall(): void {
	check_admin_referer( 'change_paywall' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You are not allowed to do this.' ) ) );
	}

	$on = isset( $_POST['on'] ) && '1' === sanitize_key( (string) wp_unslash( $_POST['on'] ) );

	update_option(
		PAYWALL_OPTION,
		array(
			'on'     => $on,
			'free'   => min( 30, max( 0, isset( $_POST['free'] ) ? (int) $_POST['free'] : PAYWALL_FREE ) ),
			'title'  => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['title'] ) ) : '',
			'lead'   => isset( $_POST['lead'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['lead'] ) ) : '',
			'button' => isset( $_POST['button'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['button'] ) ) : '',
			'url'    => isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['url'] ) ) : '',
			'signin' => isset( $_POST['signin'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['signin'] ) ) : '',
		),
		false
	);

	if ( isset( $_POST['story'] ) && is_array( $_POST['story'] ) ) {
		foreach ( (array) wp_unslash( $_POST['story'] ) as $id => $mode ) {
			$id   = (int) $id;
			$mode = sanitize_key( (string) $mode );

			if ( $id < 1 || ! in_array( $mode, array( '', 'open', 'locked' ), true ) ) {
				continue;
			}

			if ( '' === $mode ) {
				delete_post_meta( $id, META_PAYWALL );

				continue;
			}

			update_post_meta( $id, META_PAYWALL, $mode );
		}
	}

	log_add( 'paywall', 0, desk_t( 'Fizetőfal beállítás', 'Paywall setting' ) );

	wp_safe_redirect(
		add_query_arg(
			'change_notice_saved',
			rawurlencode( desk_t( 'Mentve.', 'Saved.' ) ),
			admin_url( 'edit.php?page=paper-paywall' )
		)
	);
	exit;
}
add_action( 'admin_post_change_paywall', __NAMESPACE__ . '\save_paywall' );

/**
 * The wall on a story, for a theme that does not print it. A theme that keeps
 * its own designed story view says add_theme_support( 'change_readers_paywall' )
 * and prints the wall itself.
 *
 * @param string $content The text of the story.
 */
function web_wall( string $content ): string {
	if ( current_theme_supports( 'change_readers_paywall' ) || ! is_singular( 'post' ) || is_admin() || is_feed() ) {
		return $content;
	}

	$post = get_post();

	if ( ! $post instanceof \WP_Post || ! paywall_locked( $post ) ) {
		return $content;
	}

	$settings = paywall_settings();

	return '<div class="post__body post__body--wall">' . paywall_cut( $content, (int) $settings['free'] ) . '</div>' . paywall_box( $post );
}
add_filter( 'the_content', __NAMESPACE__ . '\\web_wall', 15 );

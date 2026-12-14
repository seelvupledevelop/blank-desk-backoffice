<?php
/**
 * The subscriptions of the paper: the addresses that asked on the subscription
 * page, and the addresses the desk lets through the paywall.
 *
 * The paper keeps its own list. No member plugin and no reader account are
 * needed. An address with an active subscription reads behind the wall in the
 * browser it asked from, and the access link of the row opens the paper on
 * another device.
 *
 * The desk approves one address or many at once, and says which plan each one
 * has.
 *
 * @package ChangePaper
 */

declare( strict_types = 1 );

namespace ChangeReaders;

defined( 'ABSPATH' ) || exit;

/** Where the list lives. The subscription form writes into it too. */
const SUBSCRIPTIONS_OPTION = 'change_subscribers';

/** The address asked and waits for the desk. */
const SUB_ASKED = 'asked';

/** The address may read behind the wall. */
const SUB_ACTIVE = 'active';

/** The subscription came to its end. */
const SUB_ENDED = 'ended';

/**
 * One record of the list, in the same shape for every record, old or new.
 *
 * The last cells hold what the payment provider said: its own name, the mark of
 * the payment, the day of the next charge and the sum that arrived. A record
 * that came from the desk carries zeros and empty words here.
 *
 * @param array<string, mixed> $one The stored record.
 * @return array{plan: string, at: int, state: string, since: int, ended: int, ended_why: string, gateway: string, gateway_id: string, gateway_event: string, gateway_events: array<int, string>, paid_until: int, paid_at: int, last_renewal: int, last_invoice: string, renewals: int, amount: int, currency: string, last_failed: int}
 */
function subscription_shape( array $one ): array {
	$state = sanitize_key( (string) ( $one['state'] ?? '' ) );

	if ( '' === $state ) {
		/* A record from before the states: the old tick meant active. */
		$state = ! empty( $one['on'] ) ? SUB_ACTIVE : SUB_ASKED;
	}

	if ( ! in_array( $state, array( SUB_ASKED, SUB_ACTIVE, SUB_ENDED ), true ) ) {
		$state = SUB_ASKED;
	}

	return array(
		'plan'          => sanitize_key( (string) ( $one['plan'] ?? '' ) ),
		'at'            => (int) ( $one['at'] ?? 0 ),
		'state'         => $state,
		'since'         => (int) ( $one['since'] ?? 0 ),
		'ended'         => (int) ( $one['ended'] ?? 0 ),
		'ended_why'     => subscription_why_known( (string) ( $one['ended_why'] ?? '' ) ),
		'gateway'        => sanitize_key( (string) ( $one['gateway'] ?? '' ) ),
		'gateway_id'     => sanitize_text_field( (string) ( $one['gateway_id'] ?? '' ) ),
		'gateway_event'  => sanitize_text_field( (string) ( $one['gateway_event'] ?? '' ) ),
		'gateway_events' => array_values( array_filter( array_map( 'strval', (array) ( $one['gateway_events'] ?? array() ) ) ) ),
		'paid_until'     => (int) ( $one['paid_until'] ?? 0 ),
		'paid_at'        => (int) ( $one['paid_at'] ?? 0 ),
		'last_renewal'   => (int) ( $one['last_renewal'] ?? 0 ),
		'last_invoice'   => sanitize_text_field( (string) ( $one['last_invoice'] ?? '' ) ),
		'renewals'       => max( 0, (int) ( $one['renewals'] ?? 0 ) ),
		'amount'         => (int) ( $one['amount'] ?? 0 ),
		'currency'       => strtoupper( sanitize_text_field( (string) ( $one['currency'] ?? '' ) ) ),
		'last_failed'    => (int) ( $one['last_failed'] ?? 0 ),
	);
}

/**
 * The words of the reasons a plan can stop, and the one key that fits each.
 *
 * @return array<int, string>
 */
function subscription_whys(): array {
	return array( 'cancel', 'fail', 'refund' );
}

/**
 * One reason of the list, or an empty word when the record has none.
 *
 * @param string $why The stored reason.
 */
function subscription_why_known( string $why ): string {
	$why = sanitize_key( $why );

	return in_array( $why, subscription_whys(), true ) ? $why : '';
}

/**
 * The reason in the language of the desk.
 *
 * @param string $why The stored reason.
 */
function subscription_why_label( string $why ): string {
	if ( 'cancel' === $why ) {
		return desk_t( 'lemondták', 'cancelled' );
	}

	if ( 'fail' === $why ) {
		return desk_t( 'sikertelen fizetés', 'payment failed' );
	}

	if ( 'refund' === $why ) {
		return desk_t( 'visszatérítés', 'refund' );
	}

	return '';
}

/**
 * The whole list: address => record. The addresses that wait for a word come
 * first, the newest of each group on top.
 *
 * @return array<string, array{plan: string, at: int, state: string, since: int, ended: int, ended_why: string, gateway: string, gateway_id: string, gateway_event: string, gateway_events: array<int, string>, paid_until: int, paid_at: int, last_renewal: int, last_invoice: string, renewals: int, amount: int, currency: string, last_failed: int}>
 */
function subscriptions_all(): array {
	$stored = get_option( SUBSCRIPTIONS_OPTION, array() );
	$stored = is_array( $stored ) ? $stored : array();
	$list   = array();

	foreach ( $stored as $email => $one ) {
		$email = strtolower( trim( (string) $email ) );

		if ( '' === $email || ! is_array( $one ) ) {
			continue;
		}

		$list[ $email ] = subscription_shape( $one );
	}

	$rank = array(
		SUB_ASKED  => 0,
		SUB_ACTIVE => 1,
		SUB_ENDED  => 2,
	);

	uasort(
		$list,
		static function ( array $a, array $b ) use ( $rank ): int {
			$order = ( $rank[ $a['state'] ] ?? 9 ) <=> ( $rank[ $b['state'] ] ?? 9 );

			return 0 !== $order ? $order : $b['at'] <=> $a['at'];
		}
	);

	return $list;
}

/**
 * Write the whole list back. Only a change made with subscriptions_change()
 * calls this: the list must be the one read under the lock, or a row of
 * another writer is lost without a word.
 *
 * @param array<string, array<string, mixed>> $list The list.
 * @return bool Did the write go through?
 */
function subscriptions_keep( array $list ): bool {
	return (bool) update_option( SUBSCRIPTIONS_OPTION, $list, false );
}

/**
 * The name of the lock of the list. The lock lives in the database of the
 * paper, so every request of the site sees the same one.
 */
function subscriptions_lock_name(): string {
	global $wpdb;

	return 'change_subs_' . substr( md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . $wpdb->prefix ), 0, 24 );
}

/**
 * Take the lock of the list. A busy lock is waited for a few seconds, because
 * the other writer holds it only for a moment. The database drops the lock by
 * itself when its connection closes, so a request that dies leaves no lock
 * behind.
 *
 * @param int $wait How many seconds to wait.
 */
function subscriptions_lock( int $wait = 5 ): bool {
	global $wpdb;

	$got = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a named lock has no cache.
		$wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', subscriptions_lock_name(), $wait )
	);

	return '1' === (string) $got;
}

/**
 * Let the lock of the list go.
 */
function subscriptions_unlock(): void {
	global $wpdb;

	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a named lock has no cache.
		$wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', subscriptions_lock_name() )
	);
}

/**
 * Change the list without losing a row that another visitor or the desk writes
 * at the same moment.
 *
 * The step gets the list as it stands in the database now, not the copy this
 * request read earlier, and gives back the list to write. One writer runs at a
 * time, so the read and the write cannot fall between the two halves of the
 * other one.
 *
 * @param callable(array<string, array<string, mixed>>): array<string, array<string, mixed>> $step The change.
 * @return array<string, array<string, mixed>> The list as it stands after the change.
 */
function subscriptions_change( callable $step ): array {
	$held = subscriptions_lock();

	/* Drop the copy of this request: another writer may have changed it. */
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	wp_cache_delete( SUBSCRIPTIONS_OPTION, 'options' );

	$list = subscriptions_all();

	try {
		$fresh = $step( $list );

		if ( is_array( $fresh ) ) {
			$list = $fresh;
		}

		subscriptions_keep( $list );
	} finally {
		if ( $held ) {
			subscriptions_unlock();
		}
	}

	return $list;
}

/**
 * One address.
 *
 * @param string $email The address.
 * @return array{plan: string, at: int, state: string, since: int, ended: int, ended_why: string, gateway: string, gateway_id: string, gateway_event: string, gateway_events: array<int, string>, paid_until: int, paid_at: int, last_renewal: int, last_invoice: string, renewals: int, amount: int, currency: string, last_failed: int}
 */
function subscription_get( string $email ): array {
	$list = subscriptions_all();
	$key  = strtolower( trim( $email ) );

	return $list[ $key ] ?? array(
		'plan'           => '',
		'at'             => 0,
		'state'          => '',
		'since'          => 0,
		'ended'          => 0,
		'ended_why'     => '',
		'gateway'        => '',
		'gateway_id'     => '',
		'gateway_event'  => '',
		'gateway_events' => array(),
		'paid_until'     => 0,
		'paid_at'        => 0,
		'last_renewal'   => 0,
		'last_invoice'   => '',
		'renewals'       => 0,
		'amount'         => 0,
		'currency'       => '',
	);
}

/**
 * Does this record let its reader in now?
 *
 * A record the desk made by hand has no paid day and runs until the desk ends
 * it. A record of the provider runs while it is active and its last paid day
 * has not gone by, so a plan that stopped paying stops at the end of the days
 * the money covered, even when no message of the provider arrives.
 *
 * @param array<string, mixed> $one The record.
 */
function subscription_live( array $one ): bool {
	if ( SUB_ACTIVE !== (string) ( $one['state'] ?? '' ) ) {
		return false;
	}

	$until = (int) ( $one['paid_until'] ?? 0 );

	return $until < 1 || $until >= time();
}

/**
 * Does this address read behind the wall now?
 *
 * @param string $email The address.
 */
function subscription_active( string $email ): bool {
	return subscription_live( subscription_get( $email ) );
}

/**
 * How many addresses wait for a word of the desk?
 */
function subscriptions_pending(): int {
	$waiting = 0;

	foreach ( subscriptions_all() as $one ) {
		if ( SUB_ASKED === $one['state'] ) {
			$waiting++;
		}
	}

	return $waiting;
}

/**
 * How many addresses read behind the wall now?
 */
function subscriptions_running(): int {
	$running = 0;

	foreach ( subscriptions_all() as $one ) {
		if ( SUB_ACTIVE === $one['state'] ) {
			$running++;
		}
	}

	return $running;
}

/**
 * The plans of the paper: key => name.
 *
 * @return array<string, string>
 */
function subscription_plans(): array {
	$plans = array();

	foreach ( plans( paper() ) as $one ) {
		$plans[ (string) $one['key'] ] = (string) $one['name'];
	}

	return $plans;
}

/**
 * The name of a plan by its key.
 *
 * @param string $key The key of the plan.
 */
function subscription_plan_label( string $key ): string {
	$plans = subscription_plans();

	if ( '' === $key ) {
		return desk_t( 'Nincs csomag', 'No plan' );
	}

	return $plans[ $key ] ?? $key;
}

/**
 * The state of one record, in a word.
 *
 * @param string $state The state.
 */
function subscription_state_label( string $state ): string {
	if ( SUB_ACTIVE === $state ) {
		return desk_t( 'Aktív', 'Active' );
	}

	if ( SUB_ENDED === $state ) {
		return desk_t( 'Lejárt', 'Ended' );
	}

	return desk_t( 'Jelentkezett', 'Asked' );
}

/**
 * A day and time of a record.
 *
 * @param int $stamp The time.
 */
function subscription_day( int $stamp ): string {
	return $stamp > 0 ? (string) date_i18n( 'Y-m-d', $stamp ) : '—';
}

/**
 * The subscriptions screen of the desk.
 */
function screen_subscriptions(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez az oldalhoz.', 'You are not allowed to see this page.' ) ) );
	}

	$list    = subscriptions_all();
	$plans   = subscription_plans();
	$running = 0;
	$waiting = 0;
	$ended   = 0;

	foreach ( $list as $one ) {
		if ( SUB_ACTIVE === $one['state'] ) {
			$running++;
		} elseif ( SUB_ENDED === $one['state'] ) {
			$ended++;
		} else {
			$waiting++;
		}
	}

			$opens  = array();
	$window = array();

	foreach ( $plans as $key => $name ) {
		if ( plan_opens_archive( (string) $key ) ) {
			$opens[] = $name;
		} else {
			$window[] = $name;
		}
	}

	$notice = isset( $_GET['change_notice_saved'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['change_notice_saved'] ) ) : '';
	?>
	<div class="wrap change-desk">
		<h1><?php echo esc_html( desk_t( 'Előfizetések', 'Subscriptions' ) ); ?></h1>

		<?php if ( '' !== $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<p class="description">
			<?php
			echo esc_html(
				desk_t(
					'A lap saját előfizetői listája. Az előfizetés oldalon jelentkező címek ide kerülnek. Jelölj ki több címet, és egy csoportos művelettel jóváhagyod vagy lejáratod őket; a csomagot soronként vagy csoportosan állítod be. Az aktív cím olvas a fal mögött abban a böngészőben, amiben jelentkezett, a linkkel pedig másik készüléken is belép.',
					'The paper keeps its own list of subscribers. Addresses that ask on the subscription page arrive here. Tick several addresses and approve or end them with one bulk action; set the plan row by row or in bulk. An active address reads behind the wall in the browser it asked from, and its link opens the paper on another device.'
				)
			);
			?>
		</p>

		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: the plans with the archive, 2: the plans without it, 3: the days of the open window. */
					desk_t( '%1$s: a teljes archívum. %2$s: az utolsó %3$d nap cikkei, a régebbieknél fal áll.', '%1$s: the whole archive. %2$s: the last %3$d days, older stories show the wall.' ),
					implode( ', ', $opens ),
					implode( ', ', $window ),
					paywall_archive_days()
				)
			);
			?>
		</p>

		<p class="description">
			<?php
			echo esc_html(
				desk_t(
					'A „Fizetve eddig” oszlop a következő terhelés napja. Ha a bank megújította az előfizetést, a nap előrébb lép, és alatta a megújítás napja is látszik.',
					'The Paid until column is the day of the next charge. When the provider renews the plan, the day moves forward, and the day of the renewal shows under it.'
				)
			);
			?>
		</p>

		<p>
			<b>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: waiting, 2: active, 3: ended. */
						desk_t( '%1$d jelentkező · %2$d aktív · %3$d lejárt', '%1$d waiting · %2$d active · %3$d ended' ),
						$waiting,
						$running,
						$ended
					)
				);
				?>
			</b>
			<span class="change-muted">·</span>
			<a href="<?php echo esc_url( admin_url( 'edit.php?page=paper-paywall' ) ); ?>"><?php echo esc_html( desk_t( 'A fizetőfal beállításai', 'The paywall settings' ) ); ?></a>
			<span class="change-muted">·</span>
			<a href="<?php echo esc_url( admin_url( 'edit.php?page=paper-payment' ) ); ?>"><?php echo esc_html( desk_t( 'Árak és fizetés', 'Prices and payment' ) ); ?></a>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_subscriptions">
			<?php wp_nonce_field( 'change_subscriptions' ); ?>

			<div class="change-bulk">
				<label class="screen-reader-text" for="change-subs-bulk"><?php echo esc_html( desk_t( 'Csoportos művelet', 'Bulk action' ) ); ?></label>
				<select id="change-subs-bulk" name="bulk">
					<option value=""><?php echo esc_html( desk_t( 'Csoportos művelet', 'Bulk action' ) ); ?></option>
					<option value="approve"><?php echo esc_html( desk_t( 'Jóváhagyás', 'Approve' ) ); ?></option>
					<option value="end"><?php echo esc_html( desk_t( 'Lejáratás', 'End' ) ); ?></option>
					<option value="delete"><?php echo esc_html( desk_t( 'Törlés', 'Delete' ) ); ?></option>
					<?php foreach ( $plans as $key => $name ) : ?>
						<option value="plan_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( desk_t( 'Csomag: ', 'Plan: ' ) . $name ); ?></option>
					<?php endforeach; ?>
				</select>
				<button class="button" type="submit" name="apply" value="1"><?php echo esc_html( desk_t( 'Alkalmazás', 'Apply' ) ); ?></button>
				<span class="change-muted"><?php echo esc_html( desk_t( 'A bejelölt címekre.', 'On the ticked addresses.' ) ); ?></span>
			</div>

			<?php if ( array() === $list ) : ?>
				<p><?php echo esc_html( desk_t( 'Még nincs egyetlen cím sem a listán.', 'No address on the list yet.' ) ); ?></p>
			<?php else : ?>
				<table class="widefat striped change-table" id="change-subs-table">
					<thead>
						<tr>
							<td class="check-column"><input type="checkbox" id="change-subs-all"></td>
							<th><?php echo esc_html( desk_t( 'E-mail', 'E-mail' ) ); ?></th>
							<th><?php echo esc_html( desk_t( 'Csomag', 'Plan' ) ); ?></th>
							<th><?php echo esc_html( desk_t( 'Állapot', 'State' ) ); ?></th>
							<th><?php echo esc_html( desk_t( 'Jelentkezett', 'Asked' ) ); ?></th>
							<th><?php echo esc_html( desk_t( 'Aktív ettől', 'Active since' ) ); ?></th>
							<th><?php echo esc_html( desk_t( 'Fizetve eddig', 'Paid until' ) ); ?></th>
							<th><?php echo esc_html( desk_t( 'Belépő link', 'Access link' ) ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $list as $email => $one ) : ?>
							<tr>
								<th scope="row" class="check-column">
									<input type="checkbox" name="pick[]" value="<?php echo esc_attr( (string) $email ); ?>" aria-label="<?php echo esc_attr( (string) $email ); ?>">
								</th>
								<td data-label="<?php echo esc_attr( desk_t( 'E-mail', 'E-mail' ) ); ?>"><b><?php echo esc_html( (string) $email ); ?></b></td>
								<td data-label="<?php echo esc_attr( desk_t( 'Csomag', 'Plan' ) ); ?>">
									<select name="plan[<?php echo esc_attr( (string) $email ); ?>]">
										<option value="" <?php selected( '', $one['plan'] ); ?>><?php echo esc_html( desk_t( 'Nincs csomag', 'No plan' ) ); ?></option>
										<?php foreach ( $plans as $key => $name ) : ?>
											<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $one['plan'] ); ?>><?php echo esc_html( $name ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
								<td data-label="<?php echo esc_attr( desk_t( 'Állapot', 'State' ) ); ?>">
									<?php if ( SUB_ACTIVE === $one['state'] ) : ?>
										<span class="change-ok"><?php echo esc_html( subscription_state_label( $one['state'] ) ); ?></span>
									<?php elseif ( SUB_ASKED === $one['state'] ) : ?>
										<span class="change-warn"><?php echo esc_html( subscription_state_label( $one['state'] ) ); ?></span>
									<?php else : ?>
										<span class="change-muted"><?php echo esc_html( subscription_state_label( $one['state'] ) ); ?></span>
										<?php if ( '' !== $one['ended_why'] ) : ?>
											<br><span class="change-muted"><?php echo esc_html( subscription_why_label( $one['ended_why'] ) ); ?></span>
										<?php endif; ?>
									<?php endif; ?>
								</td>
								<td data-label="<?php echo esc_attr( desk_t( 'Jelentkezett', 'Asked' ) ); ?>"><?php echo esc_html( subscription_day( $one['at'] ) ); ?></td>
								<td data-label="<?php echo esc_attr( desk_t( 'Aktív ettől', 'Active since' ) ); ?>"><?php echo esc_html( subscription_day( $one['since'] ) ); ?></td>
								<td data-label="<?php echo esc_attr( desk_t( 'Fizetve eddig', 'Paid until' ) ); ?>">
									<?php if ( $one['paid_until'] > 0 ) : ?>
										<?php echo esc_html( subscription_day( $one['paid_until'] ) ); ?>
										<?php if ( $one['amount'] > 0 && '' !== $one['currency'] ) : ?>
											<span class="change-muted">· <?php echo esc_html( payment_money( $one['amount'], $one['currency'] ) ); ?></span>
										<?php endif; ?>
										<?php if ( $one['last_renewal'] > 0 ) : ?>
											<br><span class="change-muted">
												<?php
												echo esc_html(
													sprintf(
														/* translators: 1: the day of the last renewal payment, 2: how many renewals came. */
														desk_t( 'megújult: %1$s · %2$d alkalom', 'renewed: %1$s (%2$d times)' ),
														subscription_day( $one['last_renewal'] ),
														$one['renewals']
													)
												);
												?>
											</span>
										<?php endif; ?>
									<?php else : ?>
										<span class="change-muted"><?php echo esc_html( desk_t( 'Kézzel, nincs fizetés', 'By hand, no payment' ) ); ?></span>
									<?php endif; ?>
								</td>
								<td data-label="<?php echo esc_attr( desk_t( 'Belépő link', 'Access link' ) ); ?>">
									<?php if ( SUB_ACTIVE === $one['state'] ) : ?>
										<input type="text" readonly class="regular-text" value="<?php echo esc_attr( paywall_access_url( (string) $email ) ); ?>" onclick="this.select()">
									<?php else : ?>
										<span class="change-muted"><?php echo esc_html( desk_t( 'A jóváhagyás után', 'After approval' ) ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<p>
				<button class="button button-primary" type="submit" name="save" value="1"><?php echo esc_html( desk_t( 'Mentés', 'Save' ) ); ?></button>
			</p>
		</form>

		<h2><?php echo esc_html( desk_t( 'Cím felvétele kézzel', 'Add an address by hand' ) ); ?></h2>
		<p class="description"><?php echo esc_html( desk_t( 'A szerkesztőségben fizető olvasónak, vagy akinél a fizetés a lap bankszámlájára érkezik.', 'For a reader who pays at the desk, or one whose payment arrives on the bank account of the paper.' ) ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="change_subscriptions">
			<input type="hidden" name="do" value="add">
			<?php wp_nonce_field( 'change_subscriptions' ); ?>
			<label class="screen-reader-text" for="change-subs-email"><?php echo esc_html( desk_t( 'E-mail', 'E-mail' ) ); ?></label>
			<input type="email" id="change-subs-email" name="email" class="regular-text" placeholder="<?php echo esc_attr( desk_t( 'olvaso@pelda.hu', 'reader@example.com' ) ); ?>" required>
			<label class="screen-reader-text" for="change-subs-plan"><?php echo esc_html( desk_t( 'Csomag', 'Plan' ) ); ?></label>
			<select id="change-subs-plan" name="new_plan">
				<?php foreach ( $plans as $key => $name ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
			<button class="button" type="submit"><?php echo esc_html( desk_t( 'Felvétel és jóváhagyás', 'Add and approve' ) ); ?></button>
		</form>

		<script>
			(function () {
				var all = document.getElementById('change-subs-all');
				if (!all) { return; }
				all.addEventListener('change', function () {
					document.querySelectorAll('#change-subs-table input[name="pick[]"]').forEach(function (box) {
						box.checked = all.checked;
					});
				});
			})();
		</script>
	</div>
	<?php
}

/**
 * Keep the plans, the new addresses and the bulk action of the screen.
 */
function subscriptions_save(): void {
	check_admin_referer( 'change_subscriptions' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( desk_t( 'Nincs jogod ehhez.', 'You are not allowed to do this.' ) ) );
	}

	$plans  = subscription_plans();
	$moved  = 0;
	$now    = time();
	$bulk   = sanitize_key( (string) ( $_POST['bulk'] ?? '' ) );
	$action = sanitize_key( (string) ( $_POST['do'] ?? '' ) );

	/* The ticked addresses, the plans of the rows and a new address, as they came. */
	$picks = array();

	if ( isset( $_POST['pick'] ) && is_array( $_POST['pick'] ) ) {
		foreach ( (array) wp_unslash( $_POST['pick'] ) as $one ) {
			$picks[] = strtolower( sanitize_email( (string) $one ) );
		}
	}

	$rows = array();

	if ( isset( $_POST['plan'] ) && is_array( $_POST['plan'] ) ) {
		foreach ( (array) wp_unslash( $_POST['plan'] ) as $email => $plan ) {
			$email = strtolower( sanitize_email( (string) $email ) );

			if ( '' !== $email ) {
				$rows[ $email ] = sanitize_key( (string) $plan );
			}
		}
	}

	$new_email = 'add' === $action ? strtolower( sanitize_email( (string) ( $_POST['email'] ?? '' ) ) ) : '';
	$new_plan  = sanitize_key( (string) ( $_POST['new_plan'] ?? '' ) );

	/*
	 * The whole change runs on the list as it stands now, with the lock of the
	 * store: a reader who asks on the subscription page at the same moment keeps
	 * the place of the row.
	 */
	subscriptions_change(
		static function ( array $list ) use ( &$moved, $now, $plans, $bulk, $action, $picks, $rows, $new_email, $new_plan ): array {
			/* The plan of a row. */
			foreach ( $rows as $email => $plan ) {
				if ( ! isset( $list[ $email ] ) ) {
					continue;
				}

				$next = isset( $plans[ $plan ] ) ? $plan : '';

				if ( (string) ( $list[ $email ]['plan'] ?? '' ) !== $next ) {
					$list[ $email ]['plan'] = $next;
					$moved++;
				}
			}

			/* A new address from the desk. */
			if ( '' !== $new_email && is_email( $new_email ) ) {
				$list[ $new_email ] = array(
					'plan'  => isset( $plans[ $new_plan ] ) ? $new_plan : '',
					'at'    => $now,
					'state' => SUB_ACTIVE,
					'since' => $now,
					'ended' => 0,
				);

				$moved++;
			}

			/* A bulk action on the ticked addresses. */
			if ( '' !== $bulk && array() !== $picks ) {
				foreach ( $picks as $email ) {
					if ( ! isset( $list[ $email ] ) ) {
						continue;
					}

					if ( 'approve' === $bulk ) {
						$list[ $email ]['state']     = SUB_ACTIVE;
						$list[ $email ]['since']     = (int) $list[ $email ]['since'] > 0 ? (int) $list[ $email ]['since'] : $now;
						$list[ $email ]['ended']     = 0;
						$list[ $email ]['ended_why'] = '';

						/* A paid day that went by does not hold the door shut after the desk opens it. */
						if ( (int) ( $list[ $email ]['paid_until'] ?? 0 ) < $now ) {
							$list[ $email ]['paid_until'] = 0;
						}

						$moved++;

						continue;
					}

					if ( 'end' === $bulk ) {
						$list[ $email ]['state'] = SUB_ENDED;
						$list[ $email ]['ended'] = $now;
						$moved++;

						continue;
					}

					if ( 'delete' === $bulk ) {
						unset( $list[ $email ] );
						$moved++;

						continue;
					}

					if ( 0 === strpos( $bulk, 'plan_' ) ) {
						$plan = substr( $bulk, 5 );

						if ( isset( $plans[ $plan ] ) ) {
							$list[ $email ]['plan'] = $plan;
							$moved++;
						}
					}
				}
			}

			return $list;
		}
	);

	log_add( 'subscriptions', 0, desk_t( 'Előfizetések kezelése', 'Subscriptions managed' ) );

	$notice = $moved > 0
		? sprintf(
			/* translators: %d: the number of subscriptions that changed. */
			desk_t( '%d előfizetés frissítve.', '%d subscriptions updated.' ),
			$moved
		)
		: desk_t( 'Mentve.', 'Saved.' );

	wp_safe_redirect(
		add_query_arg(
			'change_notice_saved',
			rawurlencode( $notice ),
			admin_url( 'edit.php?page=paper-subs' )
		)
	);
	exit;
}
add_action( 'admin_post_change_subscriptions', __NAMESPACE__ . '\\subscriptions_save' );

/**
 * A record written before the start day was kept gets one: the day it asked,
 * else the day of its last payment. It runs once.
 */
function repair_since(): void {
	if ( '1' === (string) get_option( 'change_subscribers_since_fix', '' ) ) {
		return;
	}

	$list = subscriptions_change(
		static function ( array $list ): array {
			foreach ( $list as $key => $one ) {
				$state = (string) ( $one['state'] ?? '' );

				if ( SUB_ACTIVE !== $state || (int) ( $one['paid_until'] ?? 0 ) < 1 || (int) ( $one['since'] ?? 0 ) > 0 ) {
					continue;
				}

				$day = (int) ( $one['at'] ?? 0 ) > 0 ? (int) $one['at'] : (int) ( $one['paid_at'] ?? 0 );

				if ( $day > 0 ) {
					$list[ $key ]['since'] = $day;
				}
			}

			return $list;
		}
	);

	/* The mark goes down only when every record that can take a day has one.
	 * A lost lock or a failed write must not close the repair for good. */
	foreach ( $list as $one ) {
		if ( SUB_ACTIVE !== (string) ( $one['state'] ?? '' ) || (int) ( $one['paid_until'] ?? 0 ) < 1 || (int) ( $one['since'] ?? 0 ) > 0 ) {
			continue;
		}

		$day = (int) ( $one['at'] ?? 0 ) > 0 ? (int) $one['at'] : (int) ( $one['paid_at'] ?? 0 );

		if ( $day > 0 ) {
			return;
		}
	}

	update_option( 'change_subscribers_since_fix', '1', false );
}
add_action( 'admin_init', __NAMESPACE__ . '\\repair_since' );

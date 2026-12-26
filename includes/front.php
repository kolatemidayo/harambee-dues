<?php
/**
 * The members' page: [harambee_dues]. Members sign in with a link sent to their email,
 * see what they owe and have paid, and pay online or by bank transfer.
 *
 * @package HarambeeDues
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * Sign-in (signed cookie holding the member id, 30 days)
 * ---------------------------------------------------------------------- */

/**
 * Signed-in member id (0 if none).
 *
 * @return int
 */
function hmbd_current_member() {
	static $id = null;
	if ( null !== $id ) {
		return $id;
	}
	$id    = 0;
	$raw   = isset( $_COOKIE[ HMBD_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ HMBD_COOKIE ] ) ) : '';
	$parts = explode( '|', $raw );
	if ( 3 === count( $parts ) && (int) $parts[1] > time() && hash_equals( hmbd_sign( $parts[0] . '|' . $parts[1] ), $parts[2] ) && hmbd_member( (int) $parts[0] ) && 'private' === get_post_status( (int) $parts[0] ) ) {
		$id = (int) $parts[0];
	}
	return $id;
}

/**
 * Set or clear the sign-in cookie.
 *
 * @param int $member Member id (0 = sign out).
 */
function hmbd_set_cookie( $member ) {
	$exp = $member ? time() + 30 * DAY_IN_SECONDS : time() - DAY_IN_SECONDS;
	$val = $member ? $member . '|' . $exp . '|' . hmbd_sign( $member . '|' . $exp ) : '';
	setcookie(
		HMBD_COOKIE,
		$val,
		array(
			'expires'  => $exp,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
}

/**
 * Form token for a signed-in member.
 *
 * @param int $member Member id.
 * @return string
 */
function hmbd_csrf( $member ) {
	return substr( hmbd_sign( 'csrf|' . $member ), 0, 24 );
}

/**
 * Is this request for the dues page?
 *
 * @return bool
 */
function hmbd_is_page() {
	if ( ! is_singular() ) {
		return false;
	}
	$id = (int) get_queried_object_id();
	return (int) get_option( 'hmbd_page' ) === $id || has_shortcode( (string) get_post_field( 'post_content', $id ), 'harambee_dues' );
}

add_action(
	'template_redirect',
	function () {
		if ( ! hmbd_is_page() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard cache-plugin flag.
		}
		nocache_headers();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the credential.
		$tok = isset( $_GET['hmbd_login'] ) ? sanitize_text_field( wp_unslash( $_GET['hmbd_login'] ) ) : '';
		if ( ! $tok ) {
			return;
		}
		$key    = 'hmbd_ml_' . hash( 'sha256', $tok );
		$member = (int) get_transient( $key );
		$back   = remove_query_arg( 'hmbd_login' );
		if ( $member && hmbd_member( $member ) && 'private' === get_post_status( $member ) ) {
			delete_transient( $key );
			hmbd_set_cookie( $member );
			wp_safe_redirect( add_query_arg( 'hmbd_m', 'in', $back ) );
		} else {
			wp_safe_redirect( add_query_arg( 'hmbd_m', 'expired', $back ) );
		}
		exit;
	}
);

/* -------------------------------------------------------------------------
 * Actions: send link, sign out, pay
 * ---------------------------------------------------------------------- */

add_action( 'admin_post_nopriv_hmbd_link', 'hmbd_handle_link' );
add_action( 'admin_post_hmbd_link', 'hmbd_handle_link' );

/**
 * Email a sign-in link. Always gives the same answer, so the page never reveals who is a member.
 */
function hmbd_handle_link() {
	if ( ! isset( $_POST['_hmbd_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_hmbd_nonce'] ), 'hmbd_link' ) ) {
		wp_safe_redirect( add_query_arg( 'hmbd_m', 'stale', hmbd_page_url() ) );
		exit;
	}
	$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	$hp    = ! empty( $_POST['hmbd_website'] );
	$back = hmbd_page_url();
	if ( ! is_email( $email ) ) {
		wp_safe_redirect( add_query_arg( 'hmbd_m', 'bademail', $back ) );
		exit;
	}
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$rk = 'hmbd_rl_' . md5( $ip );
	$ek = 'hmbd_re_' . md5( strtolower( $email ) );
	$n  = (int) get_transient( $rk );
	$en = (int) get_transient( $ek );
	if ( $n >= 8 || $en >= 3 ) {
		wp_safe_redirect( add_query_arg( 'hmbd_m', 'wait', $back ) );
		exit;
	}
	set_transient( $rk, $n + 1, 15 * MINUTE_IN_SECONDS );
	if ( ! $hp ) {
		$member = hmbd_member_by_email( $email );
		if ( $member ) {
			set_transient( $ek, $en + 1, HOUR_IN_SECONDS );
			hmbd_email( $member, 'link' );
		}
	}
	wp_safe_redirect( add_query_arg( 'hmbd_m', 'sent', $back ) );
	exit;
}

add_action( 'admin_post_nopriv_hmbd_out', 'hmbd_handle_out' );
add_action( 'admin_post_hmbd_out', 'hmbd_handle_out' );

/**
 * Sign out.
 */
function hmbd_handle_out() {
	$m = hmbd_current_member();
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked with the member token.
	$t = isset( $_POST['t'] ) ? sanitize_text_field( wp_unslash( $_POST['t'] ) ) : '';
	if ( $m && hash_equals( hmbd_csrf( $m ), $t ) ) {
		hmbd_set_cookie( 0 );
	}
	wp_safe_redirect( add_query_arg( 'hmbd_m', 'out', hmbd_page_url() ) );
	exit;
}

add_action( 'admin_post_nopriv_hmbd_pay', 'hmbd_handle_pay' );
add_action( 'admin_post_hmbd_pay', 'hmbd_handle_pay' );

/**
 * Start paying a due.
 */
function hmbd_handle_pay() {
	$member = hmbd_current_member();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked with the member token below.
	$t      = isset( $_POST['t'] ) ? sanitize_text_field( wp_unslash( $_POST['t'] ) ) : '';
	$due_id = isset( $_POST['due'] ) ? sanitize_key( $_POST['due'] ) : '';
	$method = isset( $_POST['method'] ) ? sanitize_key( $_POST['method'] ) : '';
	// phpcs:enable
	$back = hmbd_page_url();
	if ( ! $member || ! hash_equals( hmbd_csrf( $member ), $t ) ) {
		wp_safe_redirect( add_query_arg( 'hmbd_m', 'session', $back ) );
		exit;
	}
	$m   = hmbd_member( $member );
	$due = hmbd_due( $due_id );
	if ( ! $due || ! hmbd_applies( $due, $m ) ) {
		wp_safe_redirect( add_query_arg( 'hmbd_m', 'nodue', $back ) );
		exit;
	}
	if ( hmbd_paid( $member, $due['id'] ) ) {
		wp_safe_redirect( add_query_arg( 'hmbd_m', 'already', $back ) );
		exit;
	}
	$online = hmbd_gateways();
	$ok     = in_array( $method, $online, true ) || ( 'bank' === $method && harambee_bank_on() );
	if ( ! $ok ) {
		wp_safe_redirect( add_query_arg( 'hmbd_m', 'nomethod', $back ) . '#hmbd-' . $due['id'] );
		exit;
	}
	$sum = hmbd_status( $member, $due['id'] );
	/**
	 * Amount the member is about to pay: everything they still owe, unless changed.
	 *
	 * @param float|WP_Error $amount Amount.
	 * @param array          $due    Due.
	 * @param int            $member Member id.
	 */
	$amount = apply_filters( 'hmbd_pay_amount', $sum['balance'], $due, $member );
	$amount = is_wp_error( $amount ) ? 0 : round( (float) $amount, 2 );
	if ( $amount <= 0 || $amount > $sum['balance'] ) {
		wp_safe_redirect( add_query_arg( 'hmbd_m', 'amount', $back ) . '#hmbd-' . $due['id'] );
		exit;
	}
	// Choosing bank transfer again reuses the same reference, so the treasurer sees one entry.
	if ( 'bank' === $method ) {
		$ledger = hmbd_ledger();
		if ( isset( $ledger['pending'][ $member ][ $due['id'] ] ) ) {
			wp_safe_redirect( hmbd_result_url( $ledger['pending'][ $member ][ $due['id'] ] ) );
			exit;
		}
	}
	$id = hmbd_create_payment( $member, $due, $method, $amount );
	if ( is_wp_error( $id ) ) {
		wp_safe_redirect( add_query_arg( 'hmbd_m', 'error', $back ) );
		exit;
	}
	$p = hmbd_payment( $id );
	if ( 'bank' === $method ) {
		hmbd_email( $id, 'bank' );
		wp_safe_redirect( hmbd_result_url( $p ) );
		exit;
	}
	$url = hmbd_gateway_start( $method, $id );
	if ( is_wp_error( $url ) ) {
		update_post_meta( $id, '_hmbd_status', 'failed' );
		wp_safe_redirect( add_query_arg( 'hmbd_m', 'gateway', $back ) . '#hmbd-' . $due['id'] );
		exit;
	}
	wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- payment provider checkout.
	exit;
}

add_action( 'admin_post_nopriv_hmbd_change', 'hmbd_handle_change' );
add_action( 'admin_post_hmbd_change', 'hmbd_handle_change' );

/**
 * The member hasn't sent their bank transfer and wants to pay another way: drop it.
 */
function hmbd_handle_change() {
	$member = hmbd_current_member();
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked with the member token below.
	$t  = isset( $_POST['t'] ) ? sanitize_text_field( wp_unslash( $_POST['t'] ) ) : '';
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	// phpcs:enable
	$back = hmbd_page_url();
	if ( ! $member || ! hash_equals( hmbd_csrf( $member ), $t ) ) {
		wp_safe_redirect( add_query_arg( 'hmbd_m', 'session', $back ) );
		exit;
	}
	$p = hmbd_payment( $id );
	if ( $p && $p['member'] === $member && 'pending' === $p['status'] && 'bank' === $p['method'] ) {
		update_post_meta( $id, '_hmbd_status', 'cancelled' );
		update_post_meta( $id, '_hmbd_note', __( 'The member chose to pay another way.', 'harambee-dues' ) );
		$back = $back . '#hmbd-' . $p['due'];
	}
	wp_safe_redirect( $back );
	exit;
}

/* -------------------------------------------------------------------------
 * The page
 * ---------------------------------------------------------------------- */

add_shortcode( 'harambee_dues', 'hmbd_shortcode' );
add_action(
	'wp_enqueue_scripts',
	function () {
		wp_register_style( 'hmbd', HMBD_URL . 'assets/dues.css', array( 'harambee' ), HMBD_VERSION );
	}
);

/**
 * Notice for ?hmbd_m=.
 *
 * @return string
 */
function hmbd_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$k    = isset( $_GET['hmbd_m'] ) ? sanitize_key( $_GET['hmbd_m'] ) : '';
	$msgs = array(
		'sent'     => array( 'ok', __( 'Check your email. If that address is on our members list, we’ve sent you a link to see and pay your dues. It works for 30 minutes.', 'harambee-dues' ) ),
		'in'       => array( 'ok', __( 'You’re signed in.', 'harambee-dues' ) ),
		'out'      => array( 'ok', __( 'You’ve signed out.', 'harambee-dues' ) ),
		'bademail' => array( 'bad', __( 'Please enter a valid email address, like name@example.com.', 'harambee-dues' ) ),
		'wait'     => array( 'bad', __( 'We’ve already sent a few links. Please check your inbox and spam folder, or try again in an hour.', 'harambee-dues' ) ),
		'expired'  => array( 'bad', __( 'That link has expired or was already used. Enter your email below and we’ll send a new one.', 'harambee-dues' ) ),
		'stale'    => array( 'bad', __( 'This page was open for a while, so we refreshed it to keep you safe. Please enter your email again.', 'harambee-dues' ) ),
		'session'  => array( 'bad', __( 'Please sign in again to pay.', 'harambee-dues' ) ),
		'nodue'    => array( 'bad', __( 'That due isn’t on your list. Please choose from the dues shown below.', 'harambee-dues' ) ),
		'already'  => array( 'ok', __( 'Good news: that due is already paid.', 'harambee-dues' ) ),
		'amount'   => array( 'bad', __( 'That amount doesn’t match what you owe. Please check it and try again.', 'harambee-dues' ) ),
		'nomethod' => array( 'bad', __( 'Please choose how you’d like to pay.', 'harambee-dues' ) ),
		'gateway'  => array( 'bad', __( 'We couldn’t reach the payment provider. No money was taken. Please try again, or pay by bank transfer.', 'harambee-dues' ) ),
		'error'    => array( 'bad', __( 'Something went wrong on our side. Please try again.', 'harambee-dues' ) ),
	);
	if ( ! isset( $msgs[ $k ] ) ) {
		return '';
	}
	return '<p class="hmb-alert hmbd-alert is-' . esc_attr( $msgs[ $k ][0] ) . '" role="status">' . esc_html( $msgs[ $k ][1] ) . '</p>';
}

/**
 * [harambee_dues]
 *
 * @return string
 */
function hmbd_shortcode() {
	harambee_enqueue();
	wp_enqueue_style( 'hmbd' );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- signed link checked below.
	$ref = isset( $_GET['hmbd_ref'] ) ? sanitize_text_field( wp_unslash( $_GET['hmbd_ref'] ) ) : '';
	$sig = isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : '';
	// phpcs:enable
	if ( $ref && hash_equals( substr( hmbd_sign( 'pay|' . $ref ), 0, 16 ), $sig ) ) {
		$id = hmbd_payment_by_ref( $ref );
		if ( $id ) {
			hmbd_gateway_verify( $id );
			return hmbd_result_html( hmbd_payment( $id ) );
		}
	}
	$member = hmbd_current_member();
	return $member ? hmbd_account_html( $member ) : hmbd_signin_html();
}

/**
 * Sign-in box.
 *
 * @return string
 */
function hmbd_signin_html() {
	ob_start();
	?>
	<div class="hmb hmbd">
		<?php echo wp_kses_post( hmbd_notice() ); ?>
		<form class="hmb-card hmbd-signin" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="hmbd_link">
			<?php wp_nonce_field( 'hmbd_link', '_hmbd_nonce', false ); // This page is never page-cached, so the nonce is always fresh. ?>
			<h2><?php esc_html_e( 'See and pay your dues', 'harambee-dues' ); ?></h2>
			<p><?php esc_html_e( 'Enter the email address you gave us. We’ll email you a link to sign in. No password needed.', 'harambee-dues' ); ?></p>
			<div class="hmb-field">
				<label for="hmbd-email"><?php esc_html_e( 'Your email address', 'harambee-dues' ); ?></label>
				<input id="hmbd-email" type="email" name="email" required autocomplete="email" inputmode="email" placeholder="name@example.com">
			</div>
			<p class="hmb-hp" aria-hidden="true"><input type="text" name="hmbd_website" tabindex="-1" autocomplete="off"></p>
			<button type="submit" class="hmb-btn hmb-btn--lg"><?php esc_html_e( 'Email me a sign-in link', 'harambee-dues' ); ?></button>
			<p class="hmb-fine"><?php esc_html_e( 'Not getting the email? Check your spam folder, or ask the treasurer to confirm the email address they have for you.', 'harambee-dues' ); ?></p>
		</form>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * The member's dues.
 *
 * @param int $member Member id.
 * @return string
 */
function hmbd_account_html( $member ) {
	$m      = hmbd_member( $member );
	$ledger = hmbd_ledger();
	$dues   = array_values(
		array_filter(
			hmbd_dues(),
			function ( $d ) use ( $m ) {
				return hmbd_applies( $d, $m );
			}
		)
	);
	$owed   = 0;
	$open   = array();
	$done   = array();
	foreach ( $dues as $d ) {
		if ( isset( $ledger['paid'][ $member ][ $d['id'] ] ) ) {
			$done[] = $d;
		} else {
			$open[] = $d;
			$owed  += isset( $ledger['sum'][ $member ][ $d['id'] ] ) ? $ledger['sum'][ $member ][ $d['id'] ]['balance'] : (float) $d['amount'];
		}
	}
	// Oldest unpaid first: that's what a member should clear first.
	usort(
		$open,
		function ( $a, $b ) {
			return (int) $a['due'] - (int) $b['due'];
		}
	);
	$online  = hmbd_gateways();
	$bank_on = harambee_bank_on();
	$s       = harambee_settings();
	$blurbs  = array(
		'paystack'    => __( 'Card, bank transfer or USSD', 'harambee-dues' ),
		'flutterwave' => __( 'Card, bank transfer or mobile money', 'harambee-dues' ),
	);
	ob_start();
	?>
	<div class="hmb hmbd">
		<?php echo wp_kses_post( hmbd_notice() ); ?>
		<div class="hmbd-head">
			<div>
				<h2>
					<?php
					/* translators: %s: first name. */
					echo esc_html( sprintf( __( 'Hello, %s', 'harambee-dues' ), strtok( $m['name'], ' ' ) ) );
					?>
				</h2>
				<p class="hmbd-sub"><?php echo esc_html( trim( $m['name'] . ( $m['no'] ? ' · ' . $m['no'] : '' ) . ( $m['cat'] ? ' · ' . $m['cat'] : '' ) ) ); ?></p>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="hmbd_out">
				<input type="hidden" name="t" value="<?php echo esc_attr( hmbd_csrf( $member ) ); ?>">
				<button type="submit" class="hmbd-link"><?php esc_html_e( 'Sign out', 'harambee-dues' ); ?></button>
			</form>
		</div>

		<div class="hmbd-summary <?php echo $owed > 0 ? 'is-owing' : 'is-clear'; ?>">
			<?php if ( $owed > 0 ) : ?>
				<span><?php esc_html_e( 'Outstanding', 'harambee-dues' ); ?></span>
				<strong><?php echo esc_html( harambee_money( $owed ) ); ?></strong>
			<?php else : ?>
				<span class="hmb-result__ico is-ok"><?php harambee_the_icon( 'check' ); ?></span>
				<strong><?php esc_html_e( 'You’re all paid up. Thank you!', 'harambee-dues' ); ?></strong>
			<?php endif; ?>
		</div>

		<?php if ( ! $dues ) : ?>
			<p class="hmb-empty"><?php esc_html_e( 'There are no dues for you yet. We’ll email you when there are.', 'harambee-dues' ); ?></p>
		<?php endif; ?>

		<?php foreach ( $open as $i => $d ) : ?>
			<?php
			$pending = isset( $ledger['pending'][ $member ][ $d['id'] ] ) ? $ledger['pending'][ $member ][ $d['id'] ] : null;
			$late    = (int) $d['due'] < time();
			$sum     = isset( $ledger['sum'][ $member ][ $d['id'] ] ) ? $ledger['sum'][ $member ][ $d['id'] ] : null;
			$balance = $sum ? $sum['balance'] : (float) $d['amount'];
			?>
			<section class="hmb-card hmbd-due" id="hmbd-<?php echo esc_attr( $d['id'] ); ?>">
				<div class="hmbd-due__top">
					<div>
						<h3><?php echo esc_html( $d['title'] ); ?></h3>
						<p class="hmbd-sub">
							<?php
							/* translators: %s: date. */
							echo esc_html( sprintf( $late ? __( 'Was due %s', 'harambee-dues' ) : __( 'Due by %s', 'harambee-dues' ), wp_date( 'j M Y', $d['due'] ) ) );
							?>
						</p>
					</div>
					<strong class="hmbd-amt"><?php echo esc_html( harambee_money( $d['amount'] ) ); ?></strong>
				</div>
				<?php if ( $sum ) : ?>
					<div class="hmbd-part">
						<span class="hmbd-part__bar" aria-hidden="true"><i style="width:<?php echo (int) min( 100, round( $sum['paid'] / max( 1, (float) $d['amount'] ) * 100 ) ); ?>%"></i></span>
						<p>
							<?php
							/* translators: %s: amount. */
							echo esc_html( sprintf( __( '%s paid', 'harambee-dues' ), harambee_money( $sum['paid'] ) ) );
							?>
							<strong>
								<?php
								/* translators: %s: amount. */
								echo esc_html( sprintf( __( '%s left', 'harambee-dues' ), harambee_money( $balance ) ) );
								?>
							</strong>
						</p>
						<ul>
							<?php foreach ( $sum['payments'] as $p ) : ?>
								<li><?php echo esc_html( harambee_money( $p['amount'], $p['currency'] ) . ' · ' . wp_date( 'j M Y', (int) $p['paid_at'] ) . ' · ' . harambee_method_label( $p['method'] ) ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
				<?php if ( $pending ) : ?>
					<p class="hmbd-status is-wait"><?php harambee_the_icon( 'clock' ); ?>
						<span>
						<?php
						/* translators: 1: amount, 2: reference. */
						echo esc_html( sprintf( __( 'Waiting for the treasurer to confirm your bank transfer of %1$s (ref %2$s).', 'harambee-dues' ), harambee_money( $pending['amount'], $pending['currency'] ), $pending['ref'] ) );
						?>
						<a href="<?php echo esc_url( hmbd_result_url( $pending ) ); ?>"><?php esc_html_e( 'See bank details', 'harambee-dues' ); ?></a>
						</span>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hmbd-change">
						<input type="hidden" name="action" value="hmbd_change">
						<input type="hidden" name="id" value="<?php echo (int) $pending['id']; ?>">
						<input type="hidden" name="t" value="<?php echo esc_attr( hmbd_csrf( $member ) ); ?>">
						<?php esc_html_e( 'Haven’t sent the money yet?', 'harambee-dues' ); ?>
						<button type="submit" class="hmbd-link"><?php esc_html_e( 'Pay another way', 'harambee-dues' ); ?></button>
					</form>
				<?php elseif ( $late ) : ?>
					<p class="hmbd-status is-late"><?php harambee_the_icon( 'alert' ); ?> <?php esc_html_e( 'Overdue', 'harambee-dues' ); ?></p>
				<?php endif; ?>

				<?php if ( ! $online && ! $bank_on ) : ?>
					<p class="hmb-hint"><?php esc_html_e( 'Online payment isn’t set up yet. Please pay the treasurer directly.', 'harambee-dues' ); ?></p>
				<?php elseif ( ! $pending ) : ?>
					<details class="hmbd-pay" <?php echo 0 === $i ? 'open' : ''; ?>>
						<summary class="hmb-btn">
							<?php
							/* translators: %s: amount. */
							$label = sprintf( __( 'Pay %s', 'harambee-dues' ), harambee_money( $balance ) );
							/**
							 * Text of the button that opens the payment form.
							 *
							 * @param string $label   Label.
							 * @param array  $d       Due.
							 * @param float  $balance Amount still owed.
							 */
							echo esc_html( apply_filters( 'hmbd_pay_label', $label, $d, $balance ) );
							?>
						</summary>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="hmbd-pay__form">
							<input type="hidden" name="action" value="hmbd_pay">
							<input type="hidden" name="due" value="<?php echo esc_attr( $d['id'] ); ?>">
							<input type="hidden" name="t" value="<?php echo esc_attr( hmbd_csrf( $member ) ); ?>">
							<?php
							/**
							 * Before the payment methods. Use it to let the member choose an amount.
							 *
							 * @param array $d       Due.
							 * @param float $balance Amount still owed.
							 */
							do_action( 'hmbd_pay_form_amount', $d, $balance );
							?>
							<p class="hmbd-q"><?php esc_html_e( 'How would you like to pay?', 'harambee-dues' ); ?></p>
							<div class="hmb-methods">
								<?php foreach ( $online as $j => $g ) : ?>
									<label class="hmb-method">
										<input type="radio" name="method" value="<?php echo esc_attr( $g ); ?>" <?php checked( 0, $j ); ?>>
										<span><?php harambee_the_icon( 'card' ); ?>
											<strong><?php echo esc_html( harambee_gateways()[ $g ]['label'] ); ?>
												<?php if ( harambee_gateway_test( $g ) ) : ?>
													<em class="hmb-tag"><?php esc_html_e( 'Test', 'harambee-dues' ); ?></em>
												<?php endif; ?>
											</strong>
											<small><?php echo esc_html( isset( $blurbs[ $g ] ) ? $blurbs[ $g ] : '' ); ?></small>
										</span>
									</label>
								<?php endforeach; ?>
								<?php if ( $bank_on ) : ?>
									<label class="hmb-method">
										<input type="radio" name="method" value="bank" <?php checked( ! $online ); ?>>
										<span><?php harambee_the_icon( 'bank' ); ?>
											<strong><?php esc_html_e( 'Bank transfer', 'harambee-dues' ); ?></strong>
											<small><?php echo esc_html( $s['bank_name'] ); ?> · <?php esc_html_e( 'we’ll show the account details', 'harambee-dues' ); ?></small>
										</span>
									</label>
								<?php endif; ?>
							</div>
							<button type="submit" class="hmb-btn hmb-btn--lg hmbd-go" data-hmbd-busy="<?php esc_attr_e( 'Please wait…', 'harambee-dues' ); ?>">
								<?php esc_html_e( 'Continue', 'harambee-dues' ); ?>
							</button>
							<?php if ( $online ) : ?>
								<p class="hmb-fine"><?php harambee_the_icon( 'lock' ); ?> <?php esc_html_e( 'Card payments are handled securely by the payment provider. We never see your card details.', 'harambee-dues' ); ?></p>
							<?php endif; ?>
						</form>
					</details>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>

		<?php if ( $done ) : ?>
			<h3 class="hmbd-h"><?php esc_html_e( 'Paid', 'harambee-dues' ); ?></h3>
			<ul class="hmb-card hmbd-paid">
				<?php foreach ( $done as $d ) : ?>
					<?php
					$p   = $ledger['paid'][ $member ][ $d['id'] ];
					$sum = $ledger['sum'][ $member ][ $d['id'] ];
					$n   = count( $sum['payments'] );
					?>
					<li>
						<span class="hmbd-tick"><?php harambee_the_icon( 'check' ); ?></span>
						<span class="hmbd-paid__what"><strong><?php echo esc_html( $d['title'] ); ?></strong>
							<small>
								<?php
								if ( $n > 1 ) {
									/* translators: 1: number of payments, 2: date. */
									echo esc_html( sprintf( _n( '%1$d payment · last on %2$s', '%1$d payments · last on %2$s', $n, 'harambee-dues' ), $n, wp_date( 'j M Y', (int) $p['paid_at'] ) ) );
								} else {
									/* translators: 1: date, 2: method, 3: reference. */
									echo esc_html( sprintf( __( 'Paid %1$s · %2$s · %3$s', 'harambee-dues' ), wp_date( 'j M Y', (int) $p['paid_at'] ), harambee_method_label( $p['method'] ), $p['ref'] ) );
								}
								?>
							</small>
						</span>
						<span class="hmbd-amt"><?php echo esc_html( harambee_money( $sum['paid'], $p['currency'] ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<p class="hmb-fine hmbd-help"><?php esc_html_e( 'Something not right? Paid in cash or another way? Reply to any of our emails and the treasurer will update your record.', 'harambee-dues' ); ?></p>
	</div>
	<script>
	document.querySelectorAll( '.hmbd-pay__form' ).forEach( function ( f ) {
		f.addEventListener( 'submit', function () {
			var b = f.querySelector( '.hmbd-go' );
			if ( b.disabled ) { return; }
			setTimeout( function () { b.disabled = true; b.textContent = b.getAttribute( 'data-hmbd-busy' ); }, 0 );
		} );
	} );
	</script>
	<?php
	return ob_get_clean();
}

/**
 * After paying.
 *
 * @param array $p Payment.
 * @return string
 */
function hmbd_result_html( $p ) {
	$s   = harambee_settings();
	$m   = hmbd_member( $p['member'] );
	$due = hmbd_due( $p['due'] );
	$amt = harambee_money( $p['amount'], $p['currency'] );
	$for = $due ? $due['title'] : $p['due'];
	$cp  = function ( $v ) {
		return '<span data-hmb-copy>' . esc_html( $v ) . '</span><button type="button" class="hmb-copy" data-hmb-copy-btn>' . wp_kses( harambee_icon( 'copy' ), harambee_kses_svg() ) . '<span>' . esc_html__( 'Copy', 'harambee-dues' ) . '</span></button>';
	};
	ob_start();
	?>
	<div class="hmb hmbd">
		<div class="hmb-card hmb-result" role="status">
			<?php if ( 'paid' === $p['status'] ) : ?>
				<span class="hmb-result__ico is-ok"><?php harambee_the_icon( 'check' ); ?></span>
				<h2>
					<?php
					/* translators: %s: first name. */
					echo esc_html( sprintf( __( 'Thank you, %s!', 'harambee-dues' ), $m ? strtok( $m['name'], ' ' ) : '' ) );
					?>
				</h2>
				<p>
					<?php
					/* translators: 1: amount, 2: due. */
					echo esc_html( sprintf( __( 'We’ve received %1$s for %2$s. Your receipt is on its way by email.', 'harambee-dues' ), $amt, $for ) );
					?>
				</p>
				<?php $sum = $p['part'] ? hmbd_status( $p['member'], $p['due'] ) : null; ?>
				<?php if ( $sum && ! $sum['settled'] ) : ?>
					<p><strong>
						<?php
						/* translators: %s: amount. */
						echo esc_html( sprintf( __( '%s left to pay.', 'harambee-dues' ), harambee_money( $sum['balance'], $p['currency'] ) ) );
						?>
					</strong></p>
				<?php elseif ( $sum ) : ?>
					<p><strong><?php esc_html_e( 'This is now fully paid.', 'harambee-dues' ); ?></strong></p>
				<?php endif; ?>
				<p class="hmb-ref"><?php esc_html_e( 'Reference', 'harambee-dues' ); ?>: <strong><?php echo esc_html( $p['ref'] ); ?></strong></p>
			<?php elseif ( 'pending' === $p['status'] && 'bank' === $p['method'] ) : ?>
				<span class="hmb-result__ico"><?php harambee_the_icon( 'bank' ); ?></span>
				<h2><?php esc_html_e( 'Make your transfer', 'harambee-dues' ); ?></h2>
				<p>
					<?php
					/* translators: 1: amount, 2: due. */
					echo esc_html( sprintf( __( 'Please transfer %1$s for %2$s to the account below and use your reference as the narration. We’ve emailed these details to you too.', 'harambee-dues' ), $amt, $for ) );
					?>
				</p>
				<dl class="hmb-bank">
					<div><dt><?php esc_html_e( 'Amount', 'harambee-dues' ); ?></dt><dd><?php echo esc_html( $amt ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Bank', 'harambee-dues' ); ?></dt><dd><?php echo esc_html( $s['bank_name'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Account name', 'harambee-dues' ); ?></dt><dd><?php echo esc_html( $s['account_name'] ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Account number', 'harambee-dues' ); ?></dt><dd><?php echo wp_kses( $cp( $s['account_number'] ), hmbd_kses_copy() ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Narration / reference', 'harambee-dues' ); ?></dt><dd><?php echo wp_kses( $cp( $p['ref'] ), hmbd_kses_copy() ); ?></dd></div>
				</dl>
				<p class="hmb-hint"><?php esc_html_e( 'We’ll email your receipt once the treasurer confirms the money has arrived.', 'harambee-dues' ); ?></p>
			<?php elseif ( 'pending' === $p['status'] ) : ?>
				<span class="hmb-result__ico"><?php harambee_the_icon( 'clock' ); ?></span>
				<h2><?php esc_html_e( 'Your payment is being confirmed', 'harambee-dues' ); ?></h2>
				<p><?php esc_html_e( 'This can take a few minutes for bank transfers and USSD. We’ll email your receipt as soon as it arrives, so please don’t pay twice.', 'harambee-dues' ); ?></p>
				<p><a class="hmb-btn hmb-btn--ghost" href="<?php echo esc_url( add_query_arg( array() ) ); ?>"><?php esc_html_e( 'Check again', 'harambee-dues' ); ?></a></p>
			<?php else : ?>
				<span class="hmb-result__ico is-warn"><?php harambee_the_icon( 'alert' ); ?></span>
				<h2><?php esc_html_e( 'Your payment wasn’t completed', 'harambee-dues' ); ?></h2>
				<p><?php esc_html_e( 'No money was taken. You can try again or choose another way to pay.', 'harambee-dues' ); ?></p>
			<?php endif; ?>
			<p><a class="hmb-btn<?php echo 'paid' === $p['status'] ? ' hmb-btn--ghost' : ''; ?>" href="<?php echo esc_url( hmbd_page_url() ); ?>"><?php echo 'failed' === $p['status'] ? esc_html__( 'Try again', 'harambee-dues' ) : esc_html__( 'Back to my dues', 'harambee-dues' ); ?></a></p>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Allowed HTML for copy buttons.
 *
 * @return array
 */
function hmbd_kses_copy() {
	return array_merge(
		harambee_kses_svg(),
		array(
			'span'   => array( 'data-hmb-copy' => true ),
			'button' => array(
				'type'               => true,
				'class'              => true,
				'data-hmb-copy-btn'  => true,
			),
		)
	);
}

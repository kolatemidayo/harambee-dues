<?php
/**
 * Treasurer screens: Who has paid, Members, Dues & levies.
 *
 * @package HarambeeDues
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who may manage dues.
 *
 * @return string
 */
function hmbd_cap() {
	return apply_filters( 'hmbd_capability', 'edit_others_posts' );
}

add_action(
	'admin_menu',
	function () {
		$cap = hmbd_cap();
		add_menu_page( __( 'Dues', 'harambee-dues' ), __( 'Dues', 'harambee-dues' ), $cap, 'hmbd', 'hmbd_screen_status', 'dashicons-groups', 27 );
		add_submenu_page( 'hmbd', __( 'Who has paid', 'harambee-dues' ), __( 'Who has paid', 'harambee-dues' ), $cap, 'hmbd', 'hmbd_screen_status' );
		add_submenu_page( 'hmbd', __( 'Members', 'harambee-dues' ), __( 'Members', 'harambee-dues' ), $cap, 'hmbd-members', 'hmbd_screen_members' );
		add_submenu_page( 'hmbd', __( 'Dues & levies', 'harambee-dues' ), __( 'Dues & levies', 'harambee-dues' ), $cap, 'hmbd-dues', 'hmbd_screen_dues' );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( false !== strpos( $hook, 'hmbd' ) ) {
			wp_enqueue_style( 'hmbd-admin', HMBD_URL . 'assets/admin.css', array(), HMBD_VERSION );
		}
	}
);

/**
 * Admin URL for a screen.
 *
 * @param string $page Page slug.
 * @param array  $args Args.
 * @return string
 */
function hmbd_admin_url( $page = 'hmbd', $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
}

/**
 * Show a notice from ?hmbd_n=.
 */
function hmbd_admin_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$k = isset( $_GET['hmbd_n'] ) ? sanitize_key( $_GET['hmbd_n'] ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$n    = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0;
	$msgs = array(
		/* translators: %d: count. */
		'reminded'  => array( 'success', sprintf( _n( 'Reminder sent to %d member.', 'Reminders sent to %d members.', $n, 'harambee-dues' ), $n ) ),
		'noremind'  => array( 'warning', __( 'No reminders sent: every unpaid member is missing an email address.', 'harambee-dues' ) ),
		'recorded'  => array( 'success', __( 'Payment recorded and receipt emailed.', 'harambee-dues' ) ),
		'recorded0' => array( 'success', __( 'Payment recorded. (No email address, so no receipt was sent.)', 'harambee-dues' ) ),
		'confirmed' => array( 'success', __( 'Transfer confirmed and receipt emailed.', 'harambee-dues' ) ),
		'undone'    => array( 'success', __( 'Payment removed. The member’s balance has been updated.', 'harambee-dues' ) ),
		'saved'     => array( 'success', __( 'Saved.', 'harambee-dues' ) ),
		'deleted'   => array( 'success', __( 'Deleted.', 'harambee-dues' ) ),
		'haspay'    => array( 'error', __( 'This due has payments, so it can’t be deleted. You can rename it or change the amount for members who haven’t paid.', 'harambee-dues' ) ),
		/* translators: %d: count. */
		'imported'  => array( 'success', sprintf( _n( '%d member imported or updated.', '%d members imported or updated.', $n, 'harambee-dues' ), $n ) ),
		'badcsv'    => array( 'error', __( 'We couldn’t read that file. Save it from Excel or Google Sheets as “CSV”, with the name in the first column.', 'harambee-dues' ) ),
		'name'      => array( 'error', __( 'Please enter the member’s name.', 'harambee-dues' ) ),
		'email'     => array( 'error', __( 'That email address doesn’t look right.', 'harambee-dues' ) ),
		'dup'       => array( 'error', __( 'Another member already uses that email address.', 'harambee-dues' ) ),
		'duefields' => array( 'error', __( 'Please give the due a name, an amount above zero and a due date.', 'harambee-dues' ) ),
		'badamount' => array( 'error', __( 'Please enter the amount you received, above zero.', 'harambee-dues' ) ),
		'paid'      => array( 'warning', __( 'That member had already paid this due.', 'harambee-dues' ) ),
		'linksent'  => array( 'success', __( 'Sign-in link emailed to the member.', 'harambee-dues' ) ),
	);
	if ( isset( $msgs[ $k ] ) ) {
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $msgs[ $k ][0] ), esc_html( $msgs[ $k ][1] ) );
	}
}

/**
 * Note when payments aren't set up.
 */
function hmbd_setup_hint() {
	if ( hmbd_gateways() || harambee_bank_on() ) {
		return;
	}
	echo '<div class="notice notice-info"><p>' . esc_html__( 'Members can’t pay online yet. Add your Paystack or Flutterwave keys, or your bank details, in Harambee Donations’ payment settings. You can still record cash and transfers here.', 'harambee-dues' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=harambee-settings&tab=payments' ) ) . '">' . esc_html__( 'Open payment settings', 'harambee-dues' ) . '</a></p></div>';
}

/* -------------------------------------------------------------------------
 * Who has paid
 * ---------------------------------------------------------------------- */

/**
 * Main screen.
 */
function hmbd_screen_status() {
	$dues    = hmbd_dues();
	$members = hmbd_members();
	echo '<div class="wrap hmbd-wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Who has paid', 'harambee-dues' ) . '</h1>';
	hmbd_admin_notice();
	hmbd_setup_hint();
	if ( ! $dues || ! $members ) {
		echo '<div class="hmbd-empty-state"><h2>' . esc_html__( 'Get started in two steps', 'harambee-dues' ) . '</h2><ol>';
		echo '<li class="' . ( $members ? 'is-done' : '' ) . '"><strong>' . esc_html__( 'Add your members', 'harambee-dues' ) . '</strong> ' . esc_html__( 'one by one, or import a list from Excel or Google Sheets.', 'harambee-dues' ) . ( $members ? '' : ' <a class="button button-primary" href="' . esc_url( hmbd_admin_url( 'hmbd-members' ) ) . '">' . esc_html__( 'Add members', 'harambee-dues' ) . '</a>' ) . '</li>';
		echo '<li class="' . ( $dues ? 'is-done' : '' ) . '"><strong>' . esc_html__( 'Create a due', 'harambee-dues' ) . '</strong> ' . esc_html__( 'such as “2027 annual dues” or “Building levy”, with an amount and a due date.', 'harambee-dues' ) . ( $dues ? '' : ' <a class="button' . ( $members ? ' button-primary' : '' ) . '" href="' . esc_url( hmbd_admin_url( 'hmbd-dues' ) ) . '">' . esc_html__( 'Create a due', 'harambee-dues' ) . '</a>' ) . '</li>';
		echo '</ol><p>' . esc_html__( 'Then members can pay on your', 'harambee-dues' ) . ' <a href="' . esc_url( hmbd_page_url() ) . '" target="_blank">' . esc_html__( '“Pay your dues” page', 'harambee-dues' ) . '</a>, ' . esc_html__( 'and this screen shows who has paid.', 'harambee-dues' ) . '</p></div></div>';
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters only.
	$due_id = isset( $_GET['due'] ) ? sanitize_key( $_GET['due'] ) : '';
	$show   = isset( $_GET['show'] ) ? sanitize_key( $_GET['show'] ) : 'all';
	$q      = isset( $_GET['q'] ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : '';
	// phpcs:enable
	$due = hmbd_due( $due_id );
	if ( ! $due ) {
		// Default: the most recent due that's already due, else the next one.
		$due = $dues[0];
		foreach ( $dues as $d ) {
			if ( (int) $d['due'] <= time() + 31 * DAY_IN_SECONDS ) {
				$due = $d;
				break;
			}
		}
	}
	$ledger = hmbd_ledger();
	$rows   = array();
	$c      = array(
		'all'     => 0,
		'paid'    => 0,
		'unpaid'  => 0,
		'part'    => 0,
		'waiting' => 0,
	);
	$in     = 0;
	$left   = 0;
	foreach ( $members as $m ) {
		if ( ! hmbd_applies( $due, $m ) ) {
			continue;
		}
		$paid = isset( $ledger['paid'][ $m['id'] ][ $due['id'] ] ) ? $ledger['paid'][ $m['id'] ][ $due['id'] ] : null;
		$wait = ! $paid && isset( $ledger['pending'][ $m['id'] ][ $due['id'] ] ) ? $ledger['pending'][ $m['id'] ][ $due['id'] ] : null;
		$sum  = isset( $ledger['sum'][ $m['id'] ][ $due['id'] ] ) ? $ledger['sum'][ $m['id'] ][ $due['id'] ] : null;
		$bal  = $sum ? $sum['balance'] : (float) $due['amount'];
		$st   = $paid ? 'paid' : ( $wait ? 'waiting' : 'unpaid' );
		++$c['all'];
		++$c[ $st ];
		if ( $sum && ! $paid ) {
			++$c['part'];
		}
		if ( 'waiting' === $st ) {
			++$c['unpaid']; // Waiting still counts as unpaid until confirmed.
		}
		$in   += $sum ? $sum['paid'] : 0;
		$left += $bal;
		if ( 'all' !== $show && $st !== $show && ! ( 'unpaid' === $show && 'waiting' === $st ) && ! ( 'part' === $show && $sum && ! $paid ) ) {
			continue;
		}
		if ( $q && false === strpos( strtolower( $m['name'] . ' ' . $m['email'] . ' ' . $m['no'] . ' ' . $m['phone'] ), $q ) ) {
			continue;
		}
		$rows[] = array( $m, $st, $paid ? $paid : $wait, $sum, $bal );
	}
	$expected = $c['all'] * (float) $due['amount'];
	$pct      = $expected > 0 ? min( 100, round( $in / $expected * 100 ) ) : 0;
	$base     = array( 'due' => $due['id'] );
	?>
	<form method="get" class="hmbd-pick">
		<input type="hidden" name="page" value="hmbd">
		<label for="hmbd-due-pick"><?php esc_html_e( 'Due', 'harambee-dues' ); ?></label>
		<select id="hmbd-due-pick" name="due" onchange="this.form.submit()">
			<?php foreach ( $dues as $d ) : ?>
				<option value="<?php echo esc_attr( $d['id'] ); ?>" <?php selected( $d['id'], $due['id'] ); ?>><?php echo esc_html( $d['title'] . ' – ' . harambee_money( $d['amount'] ) . ' – ' . wp_date( 'j M Y', $d['due'] ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<noscript><button class="button"><?php esc_html_e( 'Show', 'harambee-dues' ); ?></button></noscript>
	</form>

	<div class="hmbd-tiles">
		<div><span><?php esc_html_e( 'Collected', 'harambee-dues' ); ?></span><strong><?php echo esc_html( harambee_money( $in ) ); ?></strong><small>
			<?php
			/* translators: 1: percent, 2: expected total. */
			echo esc_html( sprintf( __( '%1$d%% of %2$s', 'harambee-dues' ), $pct, harambee_money( $expected ) ) );
			?>
		</small><i class="hmbd-bar"><b style="width:<?php echo (int) $pct; ?>%"></b></i></div>
		<div><span><?php esc_html_e( 'Paid', 'harambee-dues' ); ?></span><strong><?php echo (int) $c['paid']; ?> / <?php echo (int) $c['all']; ?></strong><small><?php esc_html_e( 'members', 'harambee-dues' ); ?></small></div>
		<div><span><?php esc_html_e( 'Still to pay', 'harambee-dues' ); ?></span><strong><?php echo esc_html( harambee_money( $left ) ); ?></strong><small>
			<?php
			/* translators: %d: count. */
			echo esc_html( sprintf( _n( '%d member', '%d members', $c['unpaid'], 'harambee-dues' ), $c['unpaid'] ) );
			?>
		</small></div>
		<?php if ( $c['waiting'] ) : ?>
			<div class="is-attn"><span><?php esc_html_e( 'Transfers to confirm', 'harambee-dues' ); ?></span><strong><?php echo (int) $c['waiting']; ?></strong><small><a href="<?php echo esc_url( hmbd_admin_url( 'hmbd', $base + array( 'show' => 'waiting' ) ) ); ?>"><?php esc_html_e( 'Check your bank, then confirm', 'harambee-dues' ); ?></a></small></div>
		<?php endif; ?>
	</div>

	<div class="hmbd-bar-actions">
		<?php if ( $c['unpaid'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-hmbd-confirm="<?php echo esc_attr( sprintf( /* translators: %d: count. */ _n( 'Email a reminder to %d unpaid member?', 'Email a reminder to all %d unpaid members?', $c['unpaid'], 'harambee-dues' ), $c['unpaid'] ) ); ?>">
				<?php wp_nonce_field( 'hmbd_remind' ); ?>
				<input type="hidden" name="action" value="hmbd_remind">
				<input type="hidden" name="due" value="<?php echo esc_attr( $due['id'] ); ?>">
				<button class="button button-primary"><?php esc_html_e( 'Remind everyone who hasn’t paid', 'harambee-dues' ); ?></button>
			</form>
		<?php endif; ?>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=hmbd_csv&due=' . $due['id'] ), 'hmbd_csv' ) ); ?>"><?php esc_html_e( 'Download list (CSV)', 'harambee-dues' ); ?></a>
		<a class="button" href="<?php echo esc_url( hmbd_page_url() ); ?>" target="_blank"><?php esc_html_e( 'View members’ page', 'harambee-dues' ); ?></a>
	</div>

	<ul class="subsubsub">
		<?php
		$tabs = array(
			'all'     => __( 'All', 'harambee-dues' ),
			'unpaid'  => __( 'Not paid', 'harambee-dues' ),
			'part'    => __( 'Part paid', 'harambee-dues' ),
			'waiting' => __( 'Transfer to confirm', 'harambee-dues' ),
			'paid'    => __( 'Paid', 'harambee-dues' ),
		);
		$links = array();
		if ( ! $c['part'] ) {
			unset( $tabs['part'] );
		}
		foreach ( $tabs as $k => $label ) {
			$links[] = '<li><a href="' . esc_url( hmbd_admin_url( 'hmbd', $base + array( 'show' => $k ) ) ) . '"' . ( $show === $k ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . (int) $c[ $k ] . ')</span></a>';
		}
		echo wp_kses_post( implode( ' |</li>', $links ) . '</li>' );
		?>
	</ul>
	<form method="get" class="search-box">
		<input type="hidden" name="page" value="hmbd"><input type="hidden" name="due" value="<?php echo esc_attr( $due['id'] ); ?>"><input type="hidden" name="show" value="<?php echo esc_attr( $show ); ?>">
		<label class="screen-reader-text" for="hmbd-q"><?php esc_html_e( 'Search members', 'harambee-dues' ); ?></label>
		<input type="search" id="hmbd-q" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Name, email, phone or no.', 'harambee-dues' ); ?>">
		<button class="button"><?php esc_html_e( 'Search', 'harambee-dues' ); ?></button>
	</form>

	<table class="widefat striped hmbd-table">
		<thead><tr><th><?php esc_html_e( 'Member', 'harambee-dues' ); ?></th><th><?php esc_html_e( 'Status', 'harambee-dues' ); ?></th><th><?php esc_html_e( 'Action', 'harambee-dues' ); ?></th></tr></thead>
		<tbody>
		<?php if ( ! $rows ) : ?>
			<tr><td colspan="3"><?php echo 'paid' === $show ? esc_html__( 'Nobody has paid this due yet.', 'harambee-dues' ) : ( 'all' === $show && ! $q ? esc_html__( 'This due doesn’t apply to any member. Check its member groups under Dues & levies.', 'harambee-dues' ) : esc_html__( 'No members match.', 'harambee-dues' ) ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $rows as $r ) : ?>
			<?php
			list( $m, $st, $p, $sum, $balance ) = $r;
			?>
			<tr>
				<td data-label="<?php esc_attr_e( 'Member', 'harambee-dues' ); ?>">
					<strong><a href="<?php echo esc_url( hmbd_admin_url( 'hmbd-members', array( 'edit' => $m['id'] ) ) ); ?>"><?php echo esc_html( $m['name'] ); ?></a></strong>
					<br><small><?php echo esc_html( implode( ' · ', array_filter( array( $m['no'], $m['cat'], $m['email'] ? $m['email'] : __( 'no email', 'harambee-dues' ), $m['phone'] ) ) ) ); ?></small>
				</td>
				<td data-label="<?php esc_attr_e( 'Status', 'harambee-dues' ); ?>">
					<?php if ( 'paid' === $st ) : ?>
						<span class="hmbd-pill is-paid"><?php esc_html_e( 'Paid', 'harambee-dues' ); ?></span>
						<?php if ( 1 === count( $sum['payments'] ) ) : ?>
							<br><small><?php echo esc_html( hmbd_payment_line( $p ) ); ?></small>
							<?php if ( $p['note'] ) : ?>
								<br><small class="hmbd-warn"><?php echo esc_html( $p['note'] ); ?></small>
							<?php endif; ?>
						<?php else : ?>
							<?php hmbd_payments_list( $sum['payments'] ); ?>
						<?php endif; ?>
					<?php else : ?>
						<?php if ( 'waiting' === $st ) : ?>
							<span class="hmbd-pill is-wait"><?php esc_html_e( 'Transfer to confirm', 'harambee-dues' ); ?></span>
							<br><small>
								<?php
								/* translators: 1: amount, 2: reference, 3: date. */
								echo esc_html( sprintf( __( '%1$s · narration %2$s · chose transfer %3$s', 'harambee-dues' ), harambee_money( $p['amount'], $p['currency'] ), $p['ref'], wp_date( 'j M', get_post_time( 'U', true, $p['id'] ) ) ) );
								?>
							</small>
						<?php elseif ( $sum ) : ?>
							<span class="hmbd-pill is-wait"><?php echo (int) $due['due'] < time() ? esc_html__( 'Part paid, overdue', 'harambee-dues' ) : esc_html__( 'Part paid', 'harambee-dues' ); ?></span>
						<?php else : ?>
							<span class="hmbd-pill is-unpaid"><?php echo (int) $due['due'] < time() ? esc_html__( 'Overdue', 'harambee-dues' ) : esc_html__( 'Not paid', 'harambee-dues' ); ?></span>
						<?php endif; ?>
						<?php if ( $sum ) : ?>
							<br><small><strong>
								<?php
								/* translators: 1: amount paid, 2: amount left. */
								echo esc_html( sprintf( __( '%1$s paid, %2$s left', 'harambee-dues' ), harambee_money( $sum['paid'] ), harambee_money( $balance ) ) );
								?>
							</strong></small>
							<?php hmbd_payments_list( $sum['payments'] ); ?>
						<?php endif; ?>
						<?php $last = 'waiting' === $st ? 0 : (int) get_post_meta( $m['id'], '_hmbd_reminded_' . $due['id'], true ); ?>
						<?php if ( $last ) : ?>
							<br><small>
								<?php
								/* translators: %s: date. */
								echo esc_html( sprintf( __( 'Reminded %s', 'harambee-dues' ), wp_date( 'j M', $last ) ) );
								?>
							</small>
						<?php endif; ?>
					<?php endif; ?>
				</td>
				<td data-label="<?php esc_attr_e( 'Action', 'harambee-dues' ); ?>" class="hmbd-actions">
					<?php if ( 'waiting' === $st ) : ?>
						<?php hmbd_action_button( 'confirm', $p['id'], __( 'Money arrived – confirm', 'harambee-dues' ), true ); ?>
						<?php
						if ( has_action( 'hmbd_record_fields' ) ) {
							hmbd_record_form( $m, $due, $p['amount'], __( 'A different amount arrived', 'harambee-dues' ), 'bank' );
						}
						?>
					<?php elseif ( 'paid' !== $st ) : ?>
						<?php hmbd_record_form( $m, $due, $balance, __( 'Record payment', 'harambee-dues' ) ); ?>
						<?php if ( $m['email'] ) : ?>
							<?php hmbd_action_button( 'remind1', $m['id'], __( 'Remind', 'harambee-dues' ), false, $due['id'] ); ?>
						<?php endif; ?>
					<?php elseif ( 1 === count( $sum['payments'] ) ) : ?>
						<?php hmbd_payment_buttons( $p ); ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>
	<?php
	hmbd_confirm_script();
}

/**
 * One payment in a line: date, method, reference.
 *
 * @param array $p Payment.
 * @return string
 */
function hmbd_payment_line( $p ) {
	return wp_date( 'j M Y', (int) $p['paid_at'] ) . ' · ' . harambee_method_label( $p['method'] ) . ' · ' . $p['ref'] . ( $p['test'] ? ' · TEST' : '' );
}

/**
 * Resend and undo buttons for a payment.
 *
 * @param array $p Payment.
 */
function hmbd_payment_buttons( $p ) {
	hmbd_action_button( 'resend', $p['id'], __( 'Resend receipt', 'harambee-dues' ) );
	hmbd_action_button( 'undo', $p['id'], __( 'Undo', 'harambee-dues' ), false, '', __( 'Remove this payment? The member’s balance will go back up. (Use this only for mistakes, not refunds made through Paystack or Flutterwave.)', 'harambee-dues' ) );
}

/**
 * Every payment towards a due, folded away.
 *
 * @param array[] $payments Payments.
 */
function hmbd_payments_list( $payments ) {
	?>
	<details class="hmbd-pays">
		<summary>
			<?php
			/* translators: %d: count. */
			echo esc_html( sprintf( _n( 'See %d payment', 'See %d payments', count( $payments ), 'harambee-dues' ), count( $payments ) ) );
			?>
		</summary>
		<ul>
			<?php foreach ( $payments as $p ) : ?>
				<li>
					<strong><?php echo esc_html( harambee_money( $p['amount'], $p['currency'] ) ); ?></strong> <small><?php echo esc_html( hmbd_payment_line( $p ) ); ?></small>
					<?php if ( $p['note'] ) : ?>
						<br><small class="hmbd-warn"><?php echo esc_html( $p['note'] ); ?></small>
					<?php endif; ?>
					<div class="hmbd-actions"><?php hmbd_payment_buttons( $p ); ?></div>
				</li>
			<?php endforeach; ?>
		</ul>
	</details>
	<?php
}

/**
 * Form to record a payment the treasurer received.
 *
 * @param array  $m      Member.
 * @param array  $due    Due.
 * @param float  $amount Amount.
 * @param string $label  Button that opens the form.
 * @param string $method Method chosen at first.
 */
function hmbd_record_form( $m, $due, $amount, $label, $method = 'cash' ) {
	$methods = array(
		'cash'   => __( 'Cash', 'harambee-dues' ),
		'bank'   => __( 'Bank transfer', 'harambee-dues' ),
		'pos'    => __( 'POS / card (in person)', 'harambee-dues' ),
		'cheque' => __( 'Cheque', 'harambee-dues' ),
		'other'  => __( 'Other', 'harambee-dues' ),
	);
	?>
	<details class="hmbd-record">
		<summary class="button"><?php echo esc_html( $label ); ?></summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'hmbd_record' ); ?>
			<input type="hidden" name="action" value="hmbd_record">
			<input type="hidden" name="member" value="<?php echo (int) $m['id']; ?>">
			<input type="hidden" name="due" value="<?php echo esc_attr( $due['id'] ); ?>">
			<?php
			/**
			 * Extra fields when recording a payment, e.g. the amount.
			 *
			 * @param float $amount Amount expected.
			 * @param array $due    Due.
			 * @param array $m      Member.
			 */
			do_action( 'hmbd_record_fields', $amount, $due, $m );
			?>
			<label><?php esc_html_e( 'Paid by', 'harambee-dues' ); ?>
				<select name="method">
					<?php foreach ( $methods as $k => $v ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $method, $k ); ?>><?php echo esc_html( $v ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><?php esc_html_e( 'Date paid', 'harambee-dues' ); ?> <input type="date" name="date" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>"></label>
			<button class="button button-primary">
				<?php
				if ( has_action( 'hmbd_record_fields' ) ) {
					esc_html_e( 'Save payment', 'harambee-dues' );
				} else {
					/* translators: %s: amount. */
					echo esc_html( sprintf( __( 'Save %s paid', 'harambee-dues' ), harambee_money( $amount ) ) );
				}
				?>
			</button>
		</form>
	</details>
	<?php
}

/**
 * A small one-click action form.
 *
 * @param string $do      Action.
 * @param int    $id      Payment or member id.
 * @param string $label   Button text.
 * @param bool   $primary Primary style.
 * @param string $due     Due id.
 * @param string $confirm Confirm question.
 */
function hmbd_action_button( $do, $id, $label, $primary = false, $due = '', $confirm = '' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $confirm ? ' data-hmbd-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
	wp_nonce_field( 'hmbd_act' );
	echo '<input type="hidden" name="action" value="hmbd_act"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="due" value="' . esc_attr( $due ) . '">';
	echo '<button class="button' . ( $primary ? ' button-primary' : '' ) . '">' . esc_html( $label ) . '</button></form>';
}

/**
 * Confirm dialogs for forms with data-hmbd-confirm.
 */
function hmbd_confirm_script() {
	?>
	<script>
	document.querySelectorAll( 'form[data-hmbd-confirm]' ).forEach( function ( f ) {
		f.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( f.getAttribute( 'data-hmbd-confirm' ) ) ) { e.preventDefault(); }
		} );
	} );
	document.querySelectorAll( '.hmbd-wrap form[method="post"]' ).forEach( function ( f ) {
		f.addEventListener( 'submit', function ( e ) {
			if ( e.defaultPrevented ) { return; }
			var b = f.querySelector( 'button' );
			if ( b ) { setTimeout( function () { b.disabled = true; }, 0 ); }
		} );
	} );
	</script>
	<?php
}

/**
 * Back to where the treasurer was.
 *
 * @param string $notice Notice key.
 * @param array  $extra  Args.
 */
function hmbd_back( $notice, $extra = array() ) {
	$ref = wp_get_referer();
	$url = $ref ? remove_query_arg( array( 'hmbd_n', 'n', 'edit' ), $ref ) : hmbd_admin_url();
	wp_safe_redirect( add_query_arg( array_merge( array( 'hmbd_n' => $notice ), $extra ), $url ) );
	exit;
}

add_action(
	'admin_post_hmbd_act',
	function () {
		check_admin_referer( 'hmbd_act' );
		if ( ! current_user_can( hmbd_cap() ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'harambee-dues' ) );
		}
		$do  = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$due = isset( $_POST['due'] ) ? sanitize_key( $_POST['due'] ) : '';
		if ( 'remind1' === $do ) {
			$d = hmbd_due( $due );
			if ( $d && hmbd_member( $id ) && ! hmbd_paid( $id, $d['id'] ) && hmbd_email( $id, 'reminder', $d ) ) {
				update_post_meta( $id, '_hmbd_reminded_' . $d['id'], time() );
				hmbd_back( 'reminded', array( 'n' => 1 ) );
			}
			hmbd_back( 'noremind' );
		}
		$p = hmbd_payment( $id );
		if ( ! $p ) {
			hmbd_back( '' );
		}
		if ( 'confirm' === $do && 'pending' === $p['status'] ) {
			if ( hmbd_paid( $p['member'], $p['due'] ) ) {
				update_post_meta( $id, '_hmbd_status', 'cancelled' );
				hmbd_back( 'paid' );
			}
			hmbd_mark_paid( $id, 'bank' );
			hmbd_back( 'confirmed' );
		}
		if ( 'resend' === $do && 'paid' === $p['status'] ) {
			hmbd_email( $id, 'receipt' );
			hmbd_back( 'saved' );
		}
		if ( 'undo' === $do && 'paid' === $p['status'] ) {
			update_post_meta( $id, '_hmbd_status', 'cancelled' );
			/* translators: 1: user, 2: date. */
			update_post_meta( $id, '_hmbd_note', sprintf( __( 'Removed by %1$s on %2$s', 'harambee-dues' ), wp_get_current_user()->display_name, wp_date( 'j M Y' ) ) );
			hmbd_back( 'undone' );
		}
		hmbd_back( '' );
	}
);

add_action(
	'admin_post_hmbd_record',
	function () {
		check_admin_referer( 'hmbd_record' );
		if ( ! current_user_can( hmbd_cap() ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'harambee-dues' ) );
		}
		$member = isset( $_POST['member'] ) ? absint( $_POST['member'] ) : 0;
		$due    = hmbd_due( isset( $_POST['due'] ) ? sanitize_key( $_POST['due'] ) : '' );
		$method = isset( $_POST['method'] ) ? sanitize_key( $_POST['method'] ) : 'cash';
		$date   = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$m      = hmbd_member( $member );
		if ( ! $m || ! $due ) {
			hmbd_back( '' );
		}
		if ( hmbd_paid( $member, $due['id'] ) ) {
			hmbd_back( 'paid' );
		}
		$method = in_array( $method, array( 'cash', 'bank', 'pos', 'cheque', 'other' ), true ) ? $method : 'other';
		$sum     = hmbd_status( $member, $due['id'] );
		$balance = $sum['balance'];
		/**
		 * Amount the treasurer received: everything still owed, unless changed.
		 *
		 * @param float|WP_Error $amount Amount.
		 * @param array          $due    Due.
		 * @param int            $member Member id.
		 */
		$amount = apply_filters( 'hmbd_record_amount', $balance, $due, $member );
		$amount = is_wp_error( $amount ) ? 0 : round( (float) $amount, 2 );
		if ( $amount <= 0 ) {
			hmbd_back( 'badamount' );
		}
		// A waiting transfer for this due becomes the recorded payment, so there's one entry. It's left
		// alone when a smaller sum came in another way, because the transfer may still arrive.
		$ledger = hmbd_ledger();
		$wait   = isset( $ledger['pending'][ $member ][ $due['id'] ] ) ? $ledger['pending'][ $member ][ $due['id'] ] : null;
		if ( $wait && ( 'bank' === $method || $amount >= $balance ) ) {
			$id = (int) $wait['id'];
			hmbd_set_amount( $id, $amount, $due );
		} else {
			$id = hmbd_create_payment( $member, $due, $method, $amount );
		}
		if ( is_wp_error( $id ) ) {
			hmbd_back( '' );
		}
		hmbd_mark_paid( $id, $method, false );
		$ts = strtotime( $date . ' 12:00:00 ' . wp_timezone_string() );
		if ( $ts && $ts <= time() ) {
			update_post_meta( $id, '_hmbd_paid_at', $ts );
		}
		/* translators: %s: user. */
		$by = sprintf( __( 'Recorded by %s', 'harambee-dues' ), wp_get_current_user()->display_name );
		$was = (string) get_post_meta( $id, '_hmbd_note', true );
		update_post_meta( $id, '_hmbd_note', $was ? $was . ' ' . $by : $by );
		if ( $m['email'] ) {
			hmbd_email( $id, 'receipt' );
			hmbd_back( 'recorded' );
		}
		hmbd_back( 'recorded0' );
	}
);

add_action(
	'admin_post_hmbd_remind',
	function () {
		check_admin_referer( 'hmbd_remind' );
		if ( ! current_user_can( hmbd_cap() ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'harambee-dues' ) );
		}
		$due = hmbd_due( isset( $_POST['due'] ) ? sanitize_key( $_POST['due'] ) : '' );
		if ( ! $due ) {
			hmbd_back( '' );
		}
		$ledger = hmbd_ledger();
		$n      = 0;
		foreach ( hmbd_members() as $m ) {
			if ( ! $m['email'] || ! hmbd_applies( $due, $m ) || isset( $ledger['paid'][ $m['id'] ][ $due['id'] ] ) ) {
				continue;
			}
			// Don't remind the same member twice in 3 days.
			$last = (int) get_post_meta( $m['id'], '_hmbd_reminded_' . $due['id'], true );
			if ( $last > time() - 3 * DAY_IN_SECONDS ) {
				continue;
			}
			if ( hmbd_email( $m['id'], 'reminder', $due ) ) {
				update_post_meta( $m['id'], '_hmbd_reminded_' . $due['id'], time() );
				++$n;
			}
		}
		hmbd_back( $n ? 'reminded' : 'noremind', array( 'n' => $n ) );
	}
);

add_action(
	'admin_post_hmbd_csv',
	function () {
		check_admin_referer( 'hmbd_csv' );
		if ( ! current_user_can( hmbd_cap() ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'harambee-dues' ) );
		}
		$due = hmbd_due( isset( $_GET['due'] ) ? sanitize_key( $_GET['due'] ) : '' );
		if ( ! $due ) {
			wp_die( esc_html__( 'That due no longer exists.', 'harambee-dues' ) );
		}
		$ledger = hmbd_ledger();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $due['title'] ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$cell = function ( $v ) {
			$v = (string) $v;
			return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
		};
		fputcsv( $out, array( 'Name', 'Member no.', 'Group', 'Email', 'Phone', 'Status', 'Amount', 'Paid on', 'Paid by', 'Reference', 'Paid so far', 'Still to pay' ) );
		foreach ( hmbd_members() as $m ) {
			if ( ! hmbd_applies( $due, $m ) ) {
				continue;
			}
			$sum  = isset( $ledger['sum'][ $m['id'] ][ $due['id'] ] ) ? $ledger['sum'][ $m['id'] ][ $due['id'] ] : null;
			$p    = $sum ? $sum['last'] : null;
			$done = $sum && $sum['settled'];
			$wait = ! $done && isset( $ledger['pending'][ $m['id'] ][ $due['id'] ] );
			fputcsv(
				$out,
				array_map(
					$cell,
					array(
						$m['name'],
						$m['no'],
						$m['cat'],
						$m['email'],
						$m['phone'],
						$done ? 'Paid' : ( $wait ? 'Transfer to confirm' : ( $sum ? 'Part paid' : 'Not paid' ) ),
						$done ? $sum['paid'] : $due['amount'],
						$p ? wp_date( 'Y-m-d', (int) $p['paid_at'] ) : '',
						$p ? harambee_method_label( $p['method'] ) : '',
						$p ? implode( ' ', wp_list_pluck( $sum['payments'], 'ref' ) ) : '',
						$sum ? $sum['paid'] : 0,
						$sum ? $sum['balance'] : $due['amount'],
					)
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
);

/* -------------------------------------------------------------------------
 * Members
 * ---------------------------------------------------------------------- */

/**
 * Members screen.
 */
function hmbd_screen_members() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$edit    = isset( $_GET['edit'] ) ? hmbd_member( absint( $_GET['edit'] ) ) : null;
	$members = hmbd_members();
	$cats    = hmbd_categories();
	$f       = $edit ? $edit : array(
		'id'    => 0,
		'name'  => '',
		'email' => '',
		'phone' => '',
		'no'    => '',
		'cat'   => '',
	);
	echo '<div class="wrap hmbd-wrap"><h1>' . esc_html__( 'Members', 'harambee-dues' ) . '</h1>';
	hmbd_admin_notice();
	?>
	<div class="hmbd-cols">
		<div class="hmbd-box" id="hmbd-add">
			<h2><?php echo $edit ? esc_html__( 'Edit member', 'harambee-dues' ) : esc_html__( 'Add a member', 'harambee-dues' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'hmbd_member' ); ?>
				<input type="hidden" name="action" value="hmbd_member">
				<input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
				<p><label for="hmbd-n"><?php esc_html_e( 'Full name', 'harambee-dues' ); ?></label><input id="hmbd-n" name="name" required value="<?php echo esc_attr( $f['name'] ); ?>" class="widefat"></p>
				<p><label for="hmbd-e"><?php esc_html_e( 'Email', 'harambee-dues' ); ?> <span class="description"><?php esc_html_e( '(needed to pay online and get reminders)', 'harambee-dues' ); ?></span></label><input id="hmbd-e" type="email" name="email" value="<?php echo esc_attr( $f['email'] ); ?>" class="widefat"></p>
				<p><label for="hmbd-p"><?php esc_html_e( 'Phone', 'harambee-dues' ); ?></label><input id="hmbd-p" type="tel" name="phone" value="<?php echo esc_attr( $f['phone'] ); ?>" class="widefat"></p>
				<div class="hmbd-two">
					<p><label for="hmbd-no"><?php esc_html_e( 'Member no.', 'harambee-dues' ); ?> <span class="description"><?php esc_html_e( '(optional)', 'harambee-dues' ); ?></span></label><input id="hmbd-no" name="no" value="<?php echo esc_attr( $f['no'] ); ?>" class="widefat"></p>
					<p><label for="hmbd-c"><?php esc_html_e( 'Group', 'harambee-dues' ); ?> <span class="description"><?php esc_html_e( '(optional)', 'harambee-dues' ); ?></span></label><input id="hmbd-c" name="cat" list="hmbd-cats" value="<?php echo esc_attr( $f['cat'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'e.g. Full member', 'harambee-dues' ); ?>"></p>
				</div>
				<datalist id="hmbd-cats"><?php foreach ( $cats as $c ) : ?><option value="<?php echo esc_attr( $c ); ?>"><?php endforeach; ?></datalist>
				<p class="description"><?php esc_html_e( 'Groups let a due apply to only some members, e.g. “Full member” ₦20,000 and “Student” ₦5,000.', 'harambee-dues' ); ?></p>
				<p>
					<button class="button button-primary"><?php echo $edit ? esc_html__( 'Save changes', 'harambee-dues' ) : esc_html__( 'Add member', 'harambee-dues' ); ?></button>
					<?php if ( $edit ) : ?>
						<a class="button" href="<?php echo esc_url( hmbd_admin_url( 'hmbd-members' ) ); ?>"><?php esc_html_e( 'Cancel', 'harambee-dues' ); ?></a>
					<?php endif; ?>
				</p>
			</form>
			<?php if ( $edit ) : ?>
				<div class="hmbd-edit-more">
					<?php if ( $edit['email'] ) : ?>
						<?php hmbd_action_member( 'link', $edit['id'], __( 'Email them a sign-in link', 'harambee-dues' ) ); ?>
					<?php endif; ?>
					<?php hmbd_action_member( 'delete', $edit['id'], __( 'Delete member', 'harambee-dues' ), __( 'Delete this member? Their payment history is kept in your reports, but they will no longer appear in lists.', 'harambee-dues' ) ); ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="hmbd-box">
			<h2><?php esc_html_e( 'Import from Excel or Google Sheets', 'harambee-dues' ); ?></h2>
			<p><?php esc_html_e( 'Save your list as a CSV file with these columns, in this order. Only the name is required. A header row is fine.', 'harambee-dues' ); ?></p>
			<p><code><?php esc_html_e( 'Name, Email, Phone, Member no., Group', 'harambee-dues' ); ?></code></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'hmbd_import' ); ?>
				<input type="hidden" name="action" value="hmbd_import">
				<p><input type="file" name="csv" accept=".csv,text/csv" required></p>
				<p><button class="button"><?php esc_html_e( 'Import members', 'harambee-dues' ); ?></button></p>
				<p class="description"><?php esc_html_e( 'Members already on the list (same email) are updated, not added twice.', 'harambee-dues' ); ?></p>
			</form>
		</div>
	</div>

	<h2>
		<?php
		/* translators: %d: count. */
		echo esc_html( sprintf( _n( '%d member', '%d members', count( $members ), 'harambee-dues' ), count( $members ) ) );
		?>
	</h2>
	<?php if ( ! $members ) : ?>
		<p><?php esc_html_e( 'No members yet. Add one above or import your list.', 'harambee-dues' ); ?></p>
	<?php else : ?>
		<table class="widefat striped hmbd-table">
			<thead><tr><th><?php esc_html_e( 'Name', 'harambee-dues' ); ?></th><th><?php esc_html_e( 'Contact', 'harambee-dues' ); ?></th><th><?php esc_html_e( 'Member no. / group', 'harambee-dues' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $members as $m ) : ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Name', 'harambee-dues' ); ?>"><strong><a href="<?php echo esc_url( hmbd_admin_url( 'hmbd-members', array( 'edit' => $m['id'] ) ) ); ?>#hmbd-add"><?php echo esc_html( $m['name'] ); ?></a></strong></td>
					<td data-label="<?php esc_attr_e( 'Contact', 'harambee-dues' ); ?>"><?php echo $m['email'] ? esc_html( $m['email'] ) : '<span class="hmbd-warn">' . esc_html__( 'No email', 'harambee-dues' ) . '</span>'; ?><?php echo $m['phone'] ? '<br>' . esc_html( $m['phone'] ) : ''; ?></td>
					<td data-label="<?php esc_attr_e( 'Member no. / group', 'harambee-dues' ); ?>"><?php echo esc_html( implode( ' · ', array_filter( array( $m['no'], $m['cat'] ) ) ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
	</div>
	<?php
	hmbd_confirm_script();
}

/**
 * Member action button.
 *
 * @param string $do      link|delete.
 * @param int    $id      Member id.
 * @param string $label   Label.
 * @param string $confirm Confirm.
 */
function hmbd_action_member( $do, $id, $label, $confirm = '' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $confirm ? ' data-hmbd-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
	wp_nonce_field( 'hmbd_member_act' );
	echo '<input type="hidden" name="action" value="hmbd_member_act"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="id" value="' . (int) $id . '">';
	echo '<button class="button' . ( 'delete' === $do ? ' button-link-delete' : '' ) . '">' . esc_html( $label ) . '</button></form>';
}

add_action(
	'admin_post_hmbd_member',
	function () {
		check_admin_referer( 'hmbd_member' );
		if ( ! current_user_can( hmbd_cap() ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'harambee-dues' ) );
		}
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$in  = array();
		$all = array( 'name', 'email', 'phone', 'no', 'cat' );
		foreach ( $all as $k ) {
			$in[ $k ] = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
		}
		if ( $id && ! hmbd_member( $id ) ) {
			$id = 0;
		}
		if ( ! $id && $in['email'] && hmbd_member_by_email( $in['email'] ) ) {
			wp_safe_redirect( hmbd_admin_url( 'hmbd-members', array( 'hmbd_n' => 'dup' ) ) );
			exit;
		}
		$r = hmbd_save_member( $in, $id );
		if ( is_wp_error( $r ) ) {
			$code = str_replace( 'hmbd_', '', $r->get_error_code() );
			wp_safe_redirect( hmbd_admin_url( 'hmbd-members', array_filter( array( 'hmbd_n' => $code, 'edit' => $id ) ) ) );
			exit;
		}
		wp_safe_redirect( hmbd_admin_url( 'hmbd-members', array( 'hmbd_n' => 'saved' ) ) );
		exit;
	}
);

add_action(
	'admin_post_hmbd_member_act',
	function () {
		check_admin_referer( 'hmbd_member_act' );
		if ( ! current_user_can( hmbd_cap() ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'harambee-dues' ) );
		}
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$do = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		if ( ! hmbd_member( $id ) ) {
			wp_safe_redirect( hmbd_admin_url( 'hmbd-members' ) );
			exit;
		}
		if ( 'link' === $do ) {
			hmbd_email( $id, 'link' );
			wp_safe_redirect( hmbd_admin_url( 'hmbd-members', array( 'hmbd_n' => 'linksent', 'edit' => $id ) ) );
			exit;
		}
		if ( 'delete' === $do ) {
			wp_trash_post( $id );
			wp_safe_redirect( hmbd_admin_url( 'hmbd-members', array( 'hmbd_n' => 'deleted' ) ) );
			exit;
		}
		wp_safe_redirect( hmbd_admin_url( 'hmbd-members' ) );
		exit;
	}
);

add_action(
	'admin_post_hmbd_import',
	function () {
		check_admin_referer( 'hmbd_import' );
		if ( ! current_user_can( hmbd_cap() ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'harambee-dues' ) );
		}
		$file = isset( $_FILES['csv']['tmp_name'] ) ? sanitize_text_field( $_FILES['csv']['tmp_name'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		if ( ! $file || ! is_uploaded_file( $file ) || filesize( $file ) > 2 * MB_IN_BYTES ) {
			wp_safe_redirect( hmbd_admin_url( 'hmbd-members', array( 'hmbd_n' => 'badcsv' ) ) );
			exit;
		}
		$fh = fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$n  = 0;
		$i  = 0;
		while ( $fh && ( $row = fgetcsv( $fh, 0, ',' ) ) !== false && $i < 5000 ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$i;
			if ( 1 === count( $row ) && false !== strpos( (string) $row[0], ';' ) ) {
				$row = str_getcsv( $row[0], ';' ); // Excel in some regions saves with semicolons.
			}
			$row  = array_map(
				function ( $v ) {
					return trim( sanitize_text_field( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $v ) ) );
				},
				array_pad( $row, 5, '' )
			);
			$name = $row[0];
			if ( 1 === $i && preg_match( '/^(full\s*)?name$/i', $name ) ) {
				continue; // Header row.
			}
			if ( mb_strlen( $name ) < 2 ) {
				continue;
			}
			$email = is_email( $row[1] ) ? $row[1] : '';
			$r     = hmbd_save_member(
				array(
					'name'  => $name,
					'email' => $email,
					'phone' => $row[2],
					'no'    => $row[3],
					'cat'   => $row[4],
				)
			);
			if ( ! is_wp_error( $r ) ) {
				++$n;
			}
		}
		if ( $fh ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		wp_safe_redirect( hmbd_admin_url( 'hmbd-members', array( 'hmbd_n' => $n ? 'imported' : 'badcsv', 'n' => $n ) ) );
		exit;
	}
);

/* -------------------------------------------------------------------------
 * Dues & levies
 * ---------------------------------------------------------------------- */

/**
 * Dues screen.
 */
function hmbd_screen_dues() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$edit = isset( $_GET['edit'] ) ? hmbd_due( sanitize_key( $_GET['edit'] ) ) : null;
	$dues = hmbd_dues();
	$cats = hmbd_categories();
	$f    = $edit ? $edit : array(
		'id'       => '',
		'title'    => '',
		'amount'   => '',
		'due'      => 0,
		'cats'     => array(),
	);
	echo '<div class="wrap hmbd-wrap"><h1>' . esc_html__( 'Dues & levies', 'harambee-dues' ) . '</h1>';
	hmbd_admin_notice();
	hmbd_setup_hint();
	?>
	<div class="hmbd-box hmbd-narrow" id="hmbd-add">
		<h2><?php echo $edit ? esc_html__( 'Edit due', 'harambee-dues' ) : esc_html__( 'Create a due', 'harambee-dues' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'hmbd_due' ); ?>
			<input type="hidden" name="action" value="hmbd_due">
			<input type="hidden" name="id" value="<?php echo esc_attr( $f['id'] ); ?>">
			<p><label for="hmbd-t"><?php esc_html_e( 'Name', 'harambee-dues' ); ?></label><input id="hmbd-t" name="title" required class="widefat" value="<?php echo esc_attr( $f['title'] ); ?>" placeholder="<?php echo esc_attr( sprintf( /* translators: %s: year. */ __( 'e.g. %s annual dues', 'harambee-dues' ), wp_date( 'Y' ) ) ); ?>"></p>
			<div class="hmbd-two">
				<p><label for="hmbd-a">
					<?php
					/* translators: %s: currency symbol. */
					echo esc_html( sprintf( __( 'Amount (%s)', 'harambee-dues' ), harambee_symbol() ) );
					?>
				</label><input id="hmbd-a" name="amount" required inputmode="decimal" class="widefat" value="<?php echo esc_attr( '' === $f['amount'] ? '' : (string) ( 0 + $f['amount'] ) ); ?>" placeholder="20,000"></p>
				<p><label for="hmbd-d"><?php esc_html_e( 'Due by', 'harambee-dues' ); ?></label><input id="hmbd-d" type="date" name="due" required class="widefat" value="<?php echo esc_attr( $f['due'] ? wp_date( 'Y-m-d', $f['due'] ) : wp_date( 'Y-m-d', strtotime( '+30 days' ) ) ); ?>"></p>
			</div>
			<?php if ( $cats ) : ?>
				<fieldset><legend><?php esc_html_e( 'Who pays this?', 'harambee-dues' ); ?></legend>
					<label class="hmbd-chk"><input type="checkbox" data-hmbd-all <?php checked( ! $f['cats'] ); ?>> <?php esc_html_e( 'All members', 'harambee-dues' ); ?></label>
					<?php foreach ( $cats as $c ) : ?>
						<label class="hmbd-chk"><input type="checkbox" name="cats[]" value="<?php echo esc_attr( $c ); ?>" <?php checked( in_array( $c, $f['cats'], true ) ); ?>> <?php echo esc_html( $c ); ?></label>
					<?php endforeach; ?>
				</fieldset>
			<?php endif; ?>
			<?php
			/**
			 * Extra settings for a due. Save them with the hmbd_due_data filter.
			 *
			 * @param array $f Due being added or edited.
			 */
			do_action( 'hmbd_due_form_fields', $f );
			?>
			<p>
				<button class="button button-primary"><?php echo $edit ? esc_html__( 'Save changes', 'harambee-dues' ) : esc_html__( 'Create due', 'harambee-dues' ); ?></button>
				<?php if ( $edit ) : ?>
					<a class="button" href="<?php echo esc_url( hmbd_admin_url( 'hmbd-dues' ) ); ?>"><?php esc_html_e( 'Cancel', 'harambee-dues' ); ?></a>
				<?php endif; ?>
			</p>
			<?php if ( $edit ) : ?>
				<p class="description"><?php esc_html_e( 'Changing the amount affects only members who haven’t paid yet. Payments already made keep their amount.', 'harambee-dues' ); ?></p>
			<?php endif; ?>
		</form>
	</div>
	<?php if ( $dues ) : ?>
		<table class="widefat striped hmbd-table">
			<thead><tr><th><?php esc_html_e( 'Due', 'harambee-dues' ); ?></th><th><?php esc_html_e( 'Amount', 'harambee-dues' ); ?></th><th><?php esc_html_e( 'Due by', 'harambee-dues' ); ?></th><th><?php esc_html_e( 'Who pays', 'harambee-dues' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $dues as $d ) : ?>
				<tr>
					<td data-label="<?php esc_attr_e( 'Due', 'harambee-dues' ); ?>"><strong><a href="<?php echo esc_url( hmbd_admin_url( 'hmbd', array( 'due' => $d['id'] ) ) ); ?>"><?php echo esc_html( $d['title'] ); ?></a></strong></td>
					<td data-label="<?php esc_attr_e( 'Amount', 'harambee-dues' ); ?>"><?php echo esc_html( harambee_money( $d['amount'] ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Due by', 'harambee-dues' ); ?>"><?php echo esc_html( wp_date( 'j M Y', $d['due'] ) ); ?></td>
					<td data-label="<?php esc_attr_e( 'Who pays', 'harambee-dues' ); ?>"><?php echo $d['cats'] ? esc_html( implode( ', ', $d['cats'] ) ) : esc_html__( 'All members', 'harambee-dues' ); ?></td>
					<td class="hmbd-actions">
						<a class="button" href="<?php echo esc_url( hmbd_admin_url( 'hmbd-dues', array( 'edit' => $d['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'harambee-dues' ); ?></a>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-hmbd-confirm="<?php esc_attr_e( 'Delete this due?', 'harambee-dues' ); ?>">
							<?php wp_nonce_field( 'hmbd_due_del' ); ?>
							<input type="hidden" name="action" value="hmbd_due_del"><input type="hidden" name="id" value="<?php echo esc_attr( $d['id'] ); ?>">
							<button class="button button-link-delete"><?php esc_html_e( 'Delete', 'harambee-dues' ); ?></button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
	</div>
	<script>
	( function () {
		var all = document.querySelector( '[data-hmbd-all]' );
		if ( ! all ) { return; }
		var boxes = document.querySelectorAll( 'input[name="cats[]"]' );
		all.addEventListener( 'change', function () { if ( all.checked ) { boxes.forEach( function ( b ) { b.checked = false; } ); } } );
		boxes.forEach( function ( b ) { b.addEventListener( 'change', function () { all.checked = ! Array.prototype.some.call( boxes, function ( x ) { return x.checked; } ); } ); } );
	}() );
	</script>
	<?php
	hmbd_confirm_script();
}

add_action(
	'admin_post_hmbd_due',
	function () {
		check_admin_referer( 'hmbd_due' );
		if ( ! current_user_can( hmbd_cap() ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'harambee-dues' ) );
		}
		$id     = isset( $_POST['id'] ) ? sanitize_key( $_POST['id'] ) : '';
		$title  = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$amount = isset( $_POST['amount'] ) ? (float) str_replace( array( ',', ' ' ), '', sanitize_text_field( wp_unslash( $_POST['amount'] ) ) ) : 0;
		$date   = isset( $_POST['due'] ) ? sanitize_text_field( wp_unslash( $_POST['due'] ) ) : '';
		$cats   = isset( $_POST['cats'] ) && is_array( $_POST['cats'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', wp_unslash( $_POST['cats'] ) ) ) ) : array();
		$ts     = 0;
		try {
			$ts = $date ? ( new DateTimeImmutable( $date . ' 23:59:59', wp_timezone() ) )->getTimestamp() : 0;
		} catch ( Exception $e ) {
			$ts = 0;
		}
		if ( '' === $title || $amount <= 0 || ! $ts ) {
			wp_safe_redirect( hmbd_admin_url( 'hmbd-dues', array_filter( array( 'hmbd_n' => 'duefields', 'edit' => $id ) ) ) );
			exit;
		}
		/**
		 * A due's settings before saving. The request is already checked.
		 *
		 * @param array  $data Settings.
		 * @param string $id   Due id, empty when new.
		 */
		$data  = apply_filters(
			'hmbd_due_data',
			array(
				'title'  => mb_substr( $title, 0, 100 ),
				'amount' => round( $amount, 2 ),
				'due'    => $ts,
				'cats'   => $cats,
			),
			$id
		);
		$dues  = hmbd_dues();
		$found = false;
		foreach ( $dues as &$d ) {
			if ( $id && $d['id'] === $id ) {
				$d     = array_merge( $d, $data );
				$found = true;
			}
		}
		unset( $d );
		if ( ! $found ) {
			$dues[] = array_merge( array( 'id' => strtolower( wp_generate_password( 8, false, false ) ) ), $data );
		}
		update_option( 'hmbd_dues', $dues, false );
		// After creating, go straight to who has paid it.
		$new = end( $dues );
		wp_safe_redirect( $found ? hmbd_admin_url( 'hmbd-dues', array( 'hmbd_n' => 'saved' ) ) : hmbd_admin_url( 'hmbd', array( 'due' => $new['id'], 'hmbd_n' => 'saved' ) ) );
		exit;
	}
);

add_action(
	'admin_post_hmbd_due_del',
	function () {
		check_admin_referer( 'hmbd_due_del' );
		if ( ! current_user_can( hmbd_cap() ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'harambee-dues' ) );
		}
		$id  = isset( $_POST['id'] ) ? sanitize_key( $_POST['id'] ) : '';
		$has = get_posts(
			array(
				'post_type'   => 'hmbd_payment',
				'post_status' => 'private',
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => '_hmbd_due', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		if ( $has ) {
			wp_safe_redirect( hmbd_admin_url( 'hmbd-dues', array( 'hmbd_n' => 'haspay' ) ) );
			exit;
		}
		$dues = array_values(
			array_filter(
				hmbd_dues(),
				function ( $d ) use ( $id ) {
					return $d['id'] !== $id;
				}
			)
		);
		update_option( 'hmbd_dues', $dues, false );
		wp_safe_redirect( hmbd_admin_url( 'hmbd-dues', array( 'hmbd_n' => 'deleted' ) ) );
		exit;
	}
);

<?php
/**
 * Members, dues, payments, gateways and emails.
 *
 * Members are private posts (hmbd_member). Dues are a short list in an option.
 * Each payment is a private post (hmbd_payment) linking one member to one due.
 *
 * @package HarambeeDues
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'hmbd_register' );

/**
 * Register post types; first run creates the "Pay your dues" page.
 */
function hmbd_register() {
	foreach ( array(
		'hmbd_member'  => __( 'Members', 'harambee-dues' ),
		'hmbd_payment' => __( 'Dues payments', 'harambee-dues' ),
	) as $type => $label ) {
		register_post_type(
			$type,
			array(
				'labels'       => array( 'name' => $label ),
				'public'       => false,
				'show_ui'      => false,
				'show_in_rest' => false,
				'rewrite'      => false,
				'supports'     => array( 'title' ),
			)
		);
	}
	if ( get_option( 'hmbd_needs_setup' ) ) {
		delete_option( 'hmbd_needs_setup' );
		$id = (int) get_option( 'hmbd_page' );
		if ( ! $id || ! get_post( $id ) || 'trash' === get_post_status( $id ) ) {
			$id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => __( 'Pay your dues', 'harambee-dues' ),
					'post_content' => '<!-- wp:shortcode -->[harambee_dues]<!-- /wp:shortcode -->',
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				update_option( 'hmbd_page', (int) $id, false );
			}
		}
	}
}

/**
 * Link to the members' dues page.
 *
 * @param array $args Query args.
 * @return string
 */
function hmbd_page_url( $args = array() ) {
	$id  = (int) get_option( 'hmbd_page' );
	$url = $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : home_url( '/' );
	return $args ? add_query_arg( $args, $url ) : $url;
}

/**
 * This plugin's own random secret, made once per site. Used only to sign sign-in and payment links.
 *
 * @return string
 */
function hmbd_secret() {
	$secret = get_option( 'hmbd_secret' );
	if ( ! is_string( $secret ) || strlen( $secret ) < 32 ) {
		if ( false !== $secret ) {
			delete_option( 'hmbd_secret' );
		}
		// add_option() does nothing if another request saved one first, so read it back.
		add_option( 'hmbd_secret', wp_generate_password( 64, false, false ) );
		$secret = (string) get_option( 'hmbd_secret' );
	}
	return $secret;
}

/**
 * Sign a value.
 *
 * @param string $v Value.
 * @return string
 */
function hmbd_sign( $v ) {
	return hash_hmac( 'sha256', 'hmbd|' . $v, hmbd_secret() );
}

/* -------------------------------------------------------------------------
 * Dues
 * ---------------------------------------------------------------------- */

/**
 * All dues, newest due date first.
 *
 * @return array[] id, title, amount, due (timestamp), cats (string[], empty = everyone)
 */
function hmbd_dues() {
	$d = get_option( 'hmbd_dues', array() );
	$d = is_array( $d ) ? $d : array();
	usort(
		$d,
		function ( $a, $b ) {
			return (int) $b['due'] - (int) $a['due'];
		}
	);
	return $d;
}

/**
 * One due.
 *
 * @param string $id Due id.
 * @return array|null
 */
function hmbd_due( $id ) {
	foreach ( hmbd_dues() as $d ) {
		if ( $d['id'] === $id ) {
			return $d;
		}
	}
	return null;
}

/**
 * Does a due apply to a member?
 *
 * @param array $due    Due.
 * @param array $member Member.
 * @return bool
 */
function hmbd_applies( $due, $member ) {
	return empty( $due['cats'] ) || in_array( $member['cat'], $due['cats'], true );
}

/* -------------------------------------------------------------------------
 * Members
 * ---------------------------------------------------------------------- */

/**
 * A member as an array.
 *
 * @param int|WP_Post $post Member.
 * @return array|null
 */
function hmbd_member( $post ) {
	$post = get_post( $post );
	if ( ! $post || 'hmbd_member' !== $post->post_type ) {
		return null;
	}
	return array(
		'id'     => $post->ID,
		'name'   => $post->post_title,
		'email'  => (string) get_post_meta( $post->ID, '_hmbd_email', true ),
		'phone'  => (string) get_post_meta( $post->ID, '_hmbd_phone', true ),
		'no'     => (string) get_post_meta( $post->ID, '_hmbd_no', true ),
		'cat'    => (string) get_post_meta( $post->ID, '_hmbd_cat', true ),
		'joined' => strtotime( $post->post_date_gmt . ' UTC' ),
	);
}

/**
 * All members, A–Z.
 *
 * @return array[]
 */
function hmbd_members() {
	$posts = get_posts(
		array(
			'post_type'   => 'hmbd_member',
			'post_status' => 'private',
			'numberposts' => -1,
			'orderby'     => 'title',
			'order'       => 'ASC',
		)
	);
	return array_map( 'hmbd_member', $posts );
}

/**
 * Member id by email (case-insensitive).
 *
 * @param string $email Email.
 * @return int
 */
function hmbd_member_by_email( $email ) {
	$email = strtolower( trim( (string) $email ) );
	if ( ! is_email( $email ) ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'   => 'hmbd_member',
			'post_status' => 'private',
			'numberposts' => 1,
			'fields'      => 'ids',
			'meta_key'    => '_hmbd_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'  => $email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Add or update a member. Matches an existing member by email.
 *
 * @param array $m   name, email, phone, no, cat.
 * @param int   $id  Member id to update (0 = add, or match by email).
 * @return int|WP_Error Member id.
 */
function hmbd_save_member( $m, $id = 0 ) {
	$name  = trim( (string) ( isset( $m['name'] ) ? $m['name'] : '' ) );
	$email = strtolower( trim( (string) ( isset( $m['email'] ) ? $m['email'] : '' ) ) );
	if ( mb_strlen( $name ) < 2 ) {
		return new WP_Error( 'hmbd_name', __( 'Please enter the member’s name.', 'harambee-dues' ) );
	}
	if ( '' !== $email && ! is_email( $email ) ) {
		return new WP_Error( 'hmbd_email', __( 'That email address doesn’t look right.', 'harambee-dues' ) );
	}
	if ( ! $id && $email ) {
		$id = hmbd_member_by_email( $email );
	} elseif ( $id && $email ) {
		$other = hmbd_member_by_email( $email );
		if ( $other && $other !== (int) $id ) {
			return new WP_Error( 'hmbd_dup', __( 'Another member already uses that email address.', 'harambee-dues' ) );
		}
	}
	$post = array(
		'post_type'   => 'hmbd_member',
		'post_status' => 'private',
		'post_title'  => mb_substr( $name, 0, 120 ),
	);
	if ( $id ) {
		$post['ID'] = (int) $id;
		$id         = wp_update_post( $post, true );
	} else {
		$id = wp_insert_post( $post, true );
	}
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	update_post_meta( $id, '_hmbd_email', $email );
	foreach ( array( 'phone', 'no', 'cat' ) as $f ) {
		if ( isset( $m[ $f ] ) ) {
			update_post_meta( $id, '_hmbd_' . $f, mb_substr( trim( (string) $m[ $f ] ), 0, 80 ) );
		}
	}
	return (int) $id;
}

/**
 * Member categories in use, A–Z.
 *
 * @return string[]
 */
function hmbd_categories() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- small list for a filter.
	$cats = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' ORDER BY meta_value", '_hmbd_cat' ) );
	return array_values( array_filter( array_map( 'strval', (array) $cats ) ) );
}

/* -------------------------------------------------------------------------
 * Payments
 * ---------------------------------------------------------------------- */

/**
 * A payment as an array.
 *
 * @param int $id Payment id.
 * @return array|null
 */
function hmbd_payment( $id ) {
	$post = get_post( $id );
	if ( ! $post || 'hmbd_payment' !== $post->post_type ) {
		return null;
	}
	$p = array( 'id' => $post->ID );
	foreach ( array( 'ref', 'member', 'due', 'amount', 'currency', 'method', 'status', 'paid_at', 'test', 'note', 'part', 'due_amount' ) as $f ) {
		$p[ $f ] = get_post_meta( $post->ID, '_hmbd_' . $f, true );
	}
	$p['member'] = (int) $p['member'];
	$p['amount'] = (float) $p['amount'];
	return $p;
}

/**
 * Payment id by reference.
 *
 * @param string $ref Reference.
 * @return int
 */
function hmbd_payment_by_ref( $ref ) {
	if ( '' === (string) $ref ) {
		return 0;
	}
	$ids = get_posts(
		array(
			'post_type'   => 'hmbd_payment',
			'post_status' => 'private',
			'numberposts' => 1,
			'fields'      => 'ids',
			'meta_key'    => '_hmbd_ref', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'  => (string) $ref, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Add up what a member has paid towards one due.
 *
 * A due is settled when it was paid in one go, or when the part payments reach its amount. Raising
 * the amount later doesn't reopen a due that was already settled.
 *
 * @param array[]    $payments Paid payments for one member and one due.
 * @param array|null $due      Due.
 * @return array{paid: float, balance: float, settled: bool, last: array|null, payments: array[]}
 */
function hmbd_sum( $payments, $due ) {
	usort(
		$payments,
		function ( $a, $b ) {
			return array( (int) $a['paid_at'], $a['id'] ) <=> array( (int) $b['paid_at'], $b['id'] );
		}
	);
	$paid   = 0.0;
	$full   = false;
	$newest = null;
	foreach ( $payments as $p ) {
		$paid += $p['amount'];
		$full  = $full || ! $p['part'];
		if ( ! $newest || $p['id'] > $newest['id'] ) {
			$newest = $p;
		}
	}
	$paid    = round( $paid, 2 );
	$price   = $due ? round( (float) $due['amount'], 2 ) : 0.0;
	$agreed  = $newest ? (float) $newest['due_amount'] : 0.0;
	$settled = $payments && ( ! $due || $full || $paid >= $price || ( $agreed > 0 && $paid >= $agreed ) );
	return array(
		'paid'     => $paid,
		'balance'  => $settled ? 0.0 : round( max( 0, $price - $paid ), 2 ),
		'settled'  => (bool) $settled,
		'last'     => $payments ? end( $payments ) : null,
		'payments' => $payments,
	);
}

/**
 * Who has paid what, as [member id][due id] => ...
 *
 * paid: the last payment of a settled due. sum: totals for every due with any payment.
 * pending: bank transfers waiting to be confirmed.
 *
 * @return array{paid: array, sum: array, pending: array}
 */
function hmbd_ledger() {
	$ids = get_posts(
		array(
			'post_type'   => 'hmbd_payment',
			'post_status' => 'private',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	);
	update_meta_cache( 'post', $ids );
	$out = array(
		'paid'    => array(),
		'sum'     => array(),
		'pending' => array(),
	);
	$got = array();
	foreach ( $ids as $id ) {
		$p = hmbd_payment( $id );
		if ( 'paid' === $p['status'] ) {
			$got[ $p['member'] ][ $p['due'] ][] = $p;
		} elseif ( 'pending' === $p['status'] && 'bank' === $p['method'] ) {
			$out['pending'][ $p['member'] ][ $p['due'] ] = $p;
		}
	}
	$dues = array();
	foreach ( hmbd_dues() as $d ) {
		$dues[ $d['id'] ] = $d;
	}
	foreach ( $got as $member => $by_due ) {
		foreach ( $by_due as $due => $payments ) {
			$sum = hmbd_sum( $payments, isset( $dues[ $due ] ) ? $dues[ $due ] : null );
			$out['sum'][ $member ][ $due ] = $sum;
			if ( $sum['settled'] ) {
				$out['paid'][ $member ][ $due ] = $sum['last'];
			}
		}
	}
	return $out;
}

/**
 * What one member has paid towards one due. See hmbd_sum().
 *
 * @param int    $member Member id.
 * @param string $due    Due id.
 * @return array
 */
function hmbd_status( $member, $due ) {
	$ids = get_posts(
		array(
			'post_type'   => 'hmbd_payment',
			'post_status' => 'private',
			'numberposts' => -1,
			'fields'      => 'ids',
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => '_hmbd_member',
					'value' => (int) $member,
				),
				array(
					'key'   => '_hmbd_due',
					'value' => $due,
				),
				array(
					'key'   => '_hmbd_status',
					'value' => 'paid',
				),
			),
		)
	);
	return hmbd_sum( array_map( 'hmbd_payment', $ids ), hmbd_due( $due ) );
}

/**
 * Has a member paid a due in full?
 *
 * @param int    $member Member id.
 * @param string $due    Due id.
 * @return array|null The last payment.
 */
function hmbd_paid( $member, $due ) {
	$sum = hmbd_status( $member, $due );
	return $sum['settled'] ? $sum['last'] : null;
}

/**
 * Set a payment's amount, and note whether it covers the whole due or part of it.
 *
 * @param int   $id     Payment id.
 * @param float $amount Amount.
 * @param array $due    Due.
 */
function hmbd_set_amount( $id, $amount, $due ) {
	update_post_meta( $id, '_hmbd_amount', round( (float) $amount, 2 ) );
	update_post_meta( $id, '_hmbd_due_amount', round( (float) $due['amount'], 2 ) );
	update_post_meta( $id, '_hmbd_part', round( (float) $amount, 2 ) < round( (float) $due['amount'], 2 ) ? 1 : 0 );
}

/**
 * Create a payment record.
 *
 * @param int    $member Member id.
 * @param array  $due    Due.
 * @param string $method paystack|flutterwave|bank|cash|transfer.
 * @param float  $amount Amount (0 = everything still owed).
 * @return int|WP_Error
 */
function hmbd_create_payment( $member, $due, $method, $amount = 0 ) {
	if ( $amount <= 0 ) {
		$sum    = hmbd_status( $member, $due['id'] );
		$amount = $sum['settled'] ? (float) $due['amount'] : $sum['balance'];
	}
	$prefix = preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) harambee_get( 'ref_prefix' ) ) );
	$prefix = $prefix ? substr( $prefix, 0, 6 ) : 'DUE';
	do {
		$ref = $prefix . '-D' . gmdate( 'ymd' ) . '-' . strtoupper( wp_generate_password( 5, false, false ) );
	} while ( hmbd_payment_by_ref( $ref ) );
	$m  = hmbd_member( $member );
	$id = wp_insert_post(
		array(
			'post_type'   => 'hmbd_payment',
			'post_status' => 'private',
			'post_title'  => $ref . ' – ' . ( $m ? $m['name'] : '' ),
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	$meta = array(
		'ref'      => $ref,
		'member'   => (int) $member,
		'due'      => $due['id'],
		'currency' => harambee_currency(),
		'method'   => $method,
		'status'   => 'pending',
		'test'     => in_array( $method, array( 'paystack', 'flutterwave' ), true ) && harambee_gateway_test( $method ) ? 1 : 0,
	);
	foreach ( $meta as $k => $v ) {
		update_post_meta( $id, '_hmbd_' . $k, $v );
	}
	hmbd_set_amount( $id, $amount, $due );
	return (int) $id;
}

/**
 * Mark a payment received and send a receipt. Safe to call twice.
 *
 * @param int    $id  Payment id.
 * @param string $via Method.
 * @param bool   $notify Email a receipt.
 * @return bool
 */
function hmbd_mark_paid( $id, $via = '', $notify = true ) {
	$p = hmbd_payment( $id );
	if ( ! $p || 'paid' === $p['status'] ) {
		return false;
	}
	// The webhook and the member's return can arrive together: only one may mark it paid.
	// add_option() fails if the row exists, so this lock holds across requests.
	$lock = 'hmbd_lock_' . (int) $id;
	if ( ! add_option( $lock, time(), '', false ) ) {
		if ( (int) get_option( $lock ) > time() - 60 ) {
			return false;
		}
		update_option( $lock, time(), false ); // Stale lock from a crashed request.
	}
	if ( 'paid' === get_post_meta( $id, '_hmbd_status', true ) ) {
		delete_option( $lock );
		return false;
	}
	$before = hmbd_status( $p['member'], $p['due'] );
	if ( $before['settled'] ) {
		// Paid twice (e.g. online and by transfer): keep it, flag it for a refund decision.
		update_post_meta( $id, '_hmbd_note', __( 'Duplicate payment: this due was already paid.', 'harambee-dues' ) );
	} elseif ( hmbd_due( $p['due'] ) && $p['amount'] > $before['balance'] ) {
		/* translators: %s: amount. */
		update_post_meta( $id, '_hmbd_note', sprintf( __( '%s more than was owed.', 'harambee-dues' ), harambee_money( $p['amount'] - $before['balance'], $p['currency'] ) ) );
	}
	update_post_meta( $id, '_hmbd_status', 'paid' );
	update_post_meta( $id, '_hmbd_paid_at', time() );
	if ( $via ) {
		update_post_meta( $id, '_hmbd_method', $via );
	}
	delete_option( $lock );
	do_action( 'hmbd_paid', $id );
	if ( $notify ) {
		hmbd_email( $id, 'receipt' );
		hmbd_email( $id, 'admin' );
	}
	return true;
}

/* -------------------------------------------------------------------------
 * Gateways (keys from Harambee Donations)
 * ---------------------------------------------------------------------- */

/**
 * Online gateways available now.
 *
 * @return string[]
 */
function hmbd_gateways() {
	$out = array();
	foreach ( array_keys( harambee_gateways() ) as $g ) {
		if ( harambee_gateway_on( $g, harambee_currency() ) ) {
			$out[] = $g;
		}
	}
	return $out;
}

/**
 * Link back to a payment's result.
 *
 * @param array $p Payment.
 * @return string
 */
function hmbd_result_url( $p ) {
	return hmbd_page_url(
		array(
			'hmbd_ref' => $p['ref'],
			't'        => substr( hmbd_sign( 'pay|' . $p['ref'] ), 0, 16 ),
		)
	);
}

/**
 * Start an online payment.
 *
 * @param string $g  Gateway.
 * @param int    $id Payment id.
 * @return string|WP_Error Checkout URL.
 */
function hmbd_gateway_start( $g, $id ) {
	$p    = hmbd_payment( $id );
	$m    = hmbd_member( $p['member'] );
	$due  = hmbd_due( $p['due'] );
	$s    = harambee_settings();
	$back = hmbd_result_url( $p );
	$what = $due ? $due['title'] : __( 'Dues', 'harambee-dues' );
	if ( 'paystack' === $g ) {
		$res  = wp_remote_post(
			'https://api.paystack.co/transaction/initialize',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $s['paystack_secret'],
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'email'        => $m['email'],
						'amount'       => (int) round( $p['amount'] * 100 ),
						'currency'     => $p['currency'],
						'reference'    => $p['ref'],
						'callback_url' => $back,
						'metadata'     => array(
							'dues'      => $what,
							'member'    => $m['name'],
							'member_no' => $m['no'],
						),
					)
				),
			)
		);
		$body = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['status'] ) || empty( $body['data']['authorization_url'] ) ) {
			return new WP_Error( 'hmbd_gateway', 'Paystack initialize failed' );
		}
		return $body['data']['authorization_url'];
	}
	if ( 'flutterwave' === $g ) {
		$res  = wp_remote_post(
			'https://api.flutterwave.com/v3/payments',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $s['flw_secret'],
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'tx_ref'         => $p['ref'],
						'amount'         => $p['amount'],
						'currency'       => $p['currency'],
						'redirect_url'   => $back,
						'customer'       => array(
							'email'       => $m['email'],
							'name'        => $m['name'],
							'phonenumber' => $m['phone'],
						),
						'customizations' => array_filter(
							array(
								'title'       => $s['org_name'],
								'description' => $what,
								'logo'        => get_site_icon_url( 256 ),
							)
						),
					)
				),
			)
		);
		$body = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ( isset( $body['status'] ) ? $body['status'] : '' ) !== 'success' || empty( $body['data']['link'] ) ) {
			return new WP_Error( 'hmbd_gateway', 'Flutterwave payment init failed' );
		}
		return $body['data']['link'];
	}
	return new WP_Error( 'hmbd_gateway', 'Unknown gateway' );
}

/**
 * Confirm an online payment with the gateway. Safe to call many times.
 *
 * @param int $id Payment id.
 * @return string Status.
 */
function hmbd_gateway_verify( $id ) {
	$p = hmbd_payment( $id );
	if ( ! $p || 'pending' !== $p['status'] || ! in_array( $p['method'], array( 'paystack', 'flutterwave' ), true ) ) {
		return $p ? $p['status'] : 'failed';
	}
	$s = harambee_settings();
	if ( 'paystack' === $p['method'] && $s['paystack_secret'] ) {
		$res  = wp_remote_get(
			'https://api.paystack.co/transaction/verify/' . rawurlencode( $p['ref'] ),
			array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Bearer ' . $s['paystack_secret'] ),
			)
		);
		$body = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		$data = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
		$st   = isset( $data['status'] ) ? $data['status'] : '';
		if ( ! empty( $body['status'] ) && 'success' === $st
			&& (int) ( isset( $data['amount'] ) ? $data['amount'] : 0 ) === (int) round( $p['amount'] * 100 )
			&& ( isset( $data['currency'] ) ? $data['currency'] : '' ) === $p['currency'] ) {
			hmbd_mark_paid( $id, 'paystack' );
			return 'paid';
		}
		if ( in_array( $st, array( 'failed', 'abandoned', 'reversed' ), true ) ) {
			update_post_meta( $id, '_hmbd_status', 'failed' );
			return 'failed';
		}
		return 'pending';
	}
	if ( 'flutterwave' === $p['method'] && $s['flw_secret'] ) {
		$res  = wp_remote_get(
			'https://api.flutterwave.com/v3/transactions/verify_by_reference?tx_ref=' . rawurlencode( $p['ref'] ),
			array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Bearer ' . $s['flw_secret'] ),
			)
		);
		$body = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		$data = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
		$st   = isset( $data['status'] ) ? $data['status'] : '';
		if ( isset( $body['status'] ) && 'success' === $body['status'] && 'successful' === $st
			&& ( isset( $data['tx_ref'] ) ? $data['tx_ref'] : '' ) === $p['ref']
			&& round( (float) ( isset( $data['amount'] ) ? $data['amount'] : 0 ), 2 ) >= round( $p['amount'], 2 )
			&& ( isset( $data['currency'] ) ? $data['currency'] : '' ) === $p['currency'] ) {
			hmbd_mark_paid( $id, 'flutterwave' );
			return 'paid';
		}
		if ( in_array( $st, array( 'failed', 'cancelled' ), true ) ) {
			update_post_meta( $id, '_hmbd_status', 'failed' );
			return 'failed';
		}
		return 'pending';
	}
	return $p['status'];
}

// Webhooks arrive at Harambee Donations (1.2.0+), which passes on references it doesn't know.
add_action(
	'harambee_webhook_unmatched',
	function ( $gateway, $ref ) {
		$id = hmbd_payment_by_ref( $ref );
		if ( $id ) {
			hmbd_gateway_verify( $id );
		}
	},
	10,
	2
);

// Hourly: confirm online payments whose member closed the page before returning.
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'hmbd_tick' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'hmbd_tick' );
		}
	}
);
add_action(
	'hmbd_tick',
	function () {
		$ids = get_posts(
			array(
				'post_type'   => 'hmbd_payment',
				'post_status' => 'private',
				'numberposts' => 50,
				'fields'      => 'ids',
				'date_query'  => array( array( 'after' => '2 days ago' ) ),
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_hmbd_status',
						'value' => 'pending',
					),
					array(
						'key'     => '_hmbd_method',
						'value'   => array( 'paystack', 'flutterwave' ),
						'compare' => 'IN',
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			hmbd_gateway_verify( $id );
		}
	}
);

/* -------------------------------------------------------------------------
 * Emails
 * ---------------------------------------------------------------------- */

/**
 * A single-use sign-in link for a member.
 *
 * @param int $member Member id.
 * @param int $ttl    Seconds the link works.
 * @return string
 */
function hmbd_login_link( $member, $ttl = 1800 ) {
	$tok = wp_generate_password( 32, false, false );
	set_transient( 'hmbd_ml_' . hash( 'sha256', $tok ), (int) $member, $ttl );
	return hmbd_page_url( array( 'hmbd_login' => $tok ) );
}

/**
 * Send a dues email.
 *
 * @param int    $id   Payment id (receipt, bank, admin) or member id (link, reminder).
 * @param string $type receipt|bank|admin|link|reminder.
 * @param array  $due  Due (reminder only).
 * @return bool
 */
function hmbd_email( $id, $type, $due = array() ) {
	$s       = harambee_settings();
	$org     = $s['org_name'] ? $s['org_name'] : get_bloginfo( 'name' );
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	if ( is_email( $s['notify_email'] ) ) {
		$headers[] = 'Reply-To: ' . $org . ' <' . $s['notify_email'] . '>';
	}
	$btn = function ( $url, $label ) {
		$accent = sanitize_hex_color( harambee_get( 'accent' ) );
		$accent = $accent ? $accent : '#0f7b5f';
		return '<p style="margin:22px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:' . esc_attr( $accent ) . ';color:#fff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:999px">' . esc_html( $label ) . '</a></p>';
	};

	if ( 'link' === $type || 'reminder' === $type ) {
		$m = hmbd_member( $id );
		if ( ! $m || ! is_email( $m['email'] ) ) {
			return false;
		}
		/* translators: %s: first name. */
		$body = '<p>' . esc_html( sprintf( __( 'Dear %s,', 'harambee-dues' ), strtok( $m['name'], ' ' ) ) ) . '</p>';
		if ( 'link' === $type ) {
			/* translators: %s: organisation. */
			$subject = sprintf( __( 'Your link to pay %s dues', 'harambee-dues' ), $org );
			$body   .= '<p>' . esc_html__( 'Tap the button to see your dues and pay. The link works once, for 30 minutes.', 'harambee-dues' ) . '</p>';
			$body   .= $btn( hmbd_login_link( $m['id'] ), __( 'See my dues', 'harambee-dues' ) );
			$body   .= '<p style="color:#667085;font-size:13px">' . esc_html__( 'If you didn’t ask for this, you can ignore this email.', 'harambee-dues' ) . '</p>';
		} else {
			$sum = hmbd_status( $m['id'], $due['id'] );
			/* translators: 1: due title, 2: amount. */
			$subject = sprintf( __( 'Reminder: %1$s (%2$s)', 'harambee-dues' ), $due['title'], harambee_money( $sum['balance'] ) );
			if ( $sum['paid'] > 0 ) {
				/* translators: 1: amount paid, 2: due title, 3: amount left, 4: date. */
				$body .= '<p>' . esc_html( sprintf( __( 'Thank you for the %1$s you have paid towards %2$s. This is a friendly reminder that the remaining %3$s is due by %4$s.', 'harambee-dues' ), harambee_money( $sum['paid'] ), $due['title'], harambee_money( $sum['balance'] ), wp_date( 'j F Y', $due['due'] ) ) ) . '</p>';
			} else {
				/* translators: 1: due title, 2: amount, 3: date. */
				$body .= '<p>' . esc_html( sprintf( __( 'This is a friendly reminder that %1$s of %2$s is due by %3$s. Our records show it hasn’t been paid yet.', 'harambee-dues' ), $due['title'], harambee_money( $due['amount'] ), wp_date( 'j F Y', $due['due'] ) ) ) . '</p>';
			}
			$body .= $btn( hmbd_login_link( $m['id'], 7 * DAY_IN_SECONDS ), __( 'Pay now', 'harambee-dues' ) );
			$body .= '<p style="color:#667085;font-size:13px">' . esc_html__( 'Already paid by transfer or cash? Just reply to this email and we’ll update our records.', 'harambee-dues' ) . '</p>';
		}
		$body .= '<p>' . esc_html( $org ) . '</p>';
		return wp_mail( $m['email'], $subject, harambee_email_wrap( $body, $org ), $headers );
	}

	$p   = hmbd_payment( $id );
	$m   = $p ? hmbd_member( $p['member'] ) : null;
	$due = $p ? hmbd_due( $p['due'] ) : null;
	if ( ! $p || ! $m ) {
		return false;
	}
	$what = $due ? $due['title'] : $p['due'];
	$rows = array(
		__( 'Member', 'harambee-dues' )    => $m['name'] . ( $m['no'] ? ' (' . $m['no'] . ')' : '' ),
		__( 'For', 'harambee-dues' )       => $what,
		__( 'Amount', 'harambee-dues' )    => harambee_money( $p['amount'], $p['currency'] ),
		__( 'Paid by', 'harambee-dues' )   => harambee_method_label( $p['method'] ),
		__( 'Reference', 'harambee-dues' ) => $p['ref'],
		__( 'Date', 'harambee-dues' )      => wp_date( get_option( 'date_format' ), $p['paid_at'] ? (int) $p['paid_at'] : null ),
	);
	$sum  = hmbd_status( $p['member'], $p['due'] );
	if ( 'paid' === $p['status'] && $p['part'] ) {
		$rows[ __( 'Paid so far', 'harambee-dues' ) ]  = harambee_money( $sum['paid'], $p['currency'] );
		$rows[ __( 'Still to pay', 'harambee-dues' ) ] = $sum['settled'] ? __( 'Nothing. Fully paid.', 'harambee-dues' ) : harambee_money( $sum['balance'], $p['currency'] );
	}
	if ( 'admin' === $type ) {
		if ( ! is_email( $s['notify_email'] ) ) {
			return false;
		}
		/* translators: 1: member, 2: due. */
		$subject = sprintf( __( 'Dues paid: %1$s — %2$s', 'harambee-dues' ), $m['name'], $what );
		$body    = '<p>' . esc_html__( 'A member has paid. A receipt has been sent to them.', 'harambee-dues' ) . '</p>' . harambee_email_table( $rows );
		$body   .= $btn( admin_url( 'admin.php?page=hmbd' ), __( 'See who has paid', 'harambee-dues' ) );
		return wp_mail( $s['notify_email'], ( $p['test'] ? '[TEST] ' : '' ) . $subject, harambee_email_wrap( $body, $org ), $headers );
	}
	if ( ! is_email( $m['email'] ) ) {
		return false;
	}
	/* translators: %s: first name. */
	$body = '<p>' . esc_html( sprintf( __( 'Dear %s,', 'harambee-dues' ), strtok( $m['name'], ' ' ) ) ) . '</p>';
	if ( 'bank' === $type ) {
		/* translators: %s: due. */
		$subject = sprintf( __( 'Bank details to pay %s', 'harambee-dues' ), $what );
		$body   .= '<p>' . esc_html__( 'Please transfer the amount below and put your reference in the narration, so we can match your payment.', 'harambee-dues' ) . '</p>';
		$body   .= harambee_email_table(
			array(
				__( 'Bank', 'harambee-dues' )           => $s['bank_name'],
				__( 'Account name', 'harambee-dues' )   => $s['account_name'],
				__( 'Account number', 'harambee-dues' ) => $s['account_number'],
				__( 'Amount', 'harambee-dues' )         => harambee_money( $p['amount'], $p['currency'] ),
				__( 'Narration', 'harambee-dues' )      => $p['ref'],
			)
		);
		$body .= '<p>' . esc_html__( 'We’ll email your receipt once the treasurer confirms the transfer.', 'harambee-dues' ) . '</p>';
	} else {
		/* translators: %s: due. */
		$subject = sprintf( __( 'Receipt: %s', 'harambee-dues' ), $what );
		$body   .= '<p>' . esc_html__( 'Thank you. We have received your payment.', 'harambee-dues' ) . '</p>' . harambee_email_table( $rows );
		$body   .= '<p style="color:#667085;font-size:13px">' . esc_html__( 'Please keep this email as your receipt.', 'harambee-dues' ) . '</p>';
	}
	$body .= '<p>' . esc_html( $org ) . '</p>';
	return wp_mail( $m['email'], ( $p['test'] ? '[TEST] ' : '' ) . $subject, harambee_email_wrap( $body, $org ), $headers );
}

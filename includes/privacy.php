<?php
/**
 * Privacy: policy text, and WordPress "Export / Erase Personal Data" support for members.
 *
 * @package HarambeeDues
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_init',
	function () {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'If you are a member, we keep your name, email address, phone number, member number and group so we can track your dues, send you receipts and reminders, and email you a link to pay online.', 'harambee-dues' ) . '</p>';
		$text .= '<p>' . esc_html__( 'For each payment we keep the amount, date, method and reference. Online payments are handled by Paystack or Flutterwave; we never see your card details.', 'harambee-dues' ) . '</p>';
		$text .= '<p>' . esc_html__( 'When you sign in with an emailed link, we set a cookie for 30 days so you stay signed in on that device. It holds only your member number in a signed form.', 'harambee-dues' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Harambee Dues', 'harambee-dues' ), wp_kses_post( $text ) );
	}
);

add_filter(
	'wp_privacy_personal_data_exporters',
	function ( $exporters ) {
		$exporters['harambee-dues'] = array(
			'exporter_friendly_name' => __( 'Membership dues', 'harambee-dues' ),
			'callback'               => function ( $email ) {
				$items = array();
				$id    = hmbd_member_by_email( $email );
				$m     = $id ? hmbd_member( $id ) : null;
				if ( $m ) {
					$items[] = array(
						'group_id'    => 'harambee-dues-member',
						'group_label' => __( 'Membership', 'harambee-dues' ),
						'item_id'     => 'hmbd-member-' . $id,
						'data'        => array(
							array(
								'name'  => __( 'Name', 'harambee-dues' ),
								'value' => $m['name'],
							),
							array(
								'name'  => __( 'Email', 'harambee-dues' ),
								'value' => $m['email'],
							),
							array(
								'name'  => __( 'Phone', 'harambee-dues' ),
								'value' => $m['phone'],
							),
							array(
								'name'  => __( 'Member no.', 'harambee-dues' ),
								'value' => $m['no'],
							),
							array(
								'name'  => __( 'Group', 'harambee-dues' ),
								'value' => $m['cat'],
							),
						),
					);
					$pids = get_posts(
						array(
							'post_type'   => 'hmbd_payment',
							'post_status' => 'private',
							'numberposts' => -1,
							'fields'      => 'ids',
							'meta_key'    => '_hmbd_member', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
							'meta_value'  => $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
						)
					);
					foreach ( $pids as $pid ) {
						$p   = hmbd_payment( $pid );
						$due = hmbd_due( $p['due'] );
						if ( 'paid' !== $p['status'] ) {
							continue;
						}
						$items[] = array(
							'group_id'    => 'harambee-dues-payments',
							'group_label' => __( 'Dues payments', 'harambee-dues' ),
							'item_id'     => 'hmbd-payment-' . $pid,
							'data'        => array(
								array(
									'name'  => __( 'For', 'harambee-dues' ),
									'value' => $due ? $due['title'] : $p['due'],
								),
								array(
									'name'  => __( 'Amount', 'harambee-dues' ),
									'value' => harambee_money( $p['amount'], $p['currency'] ),
								),
								array(
									'name'  => __( 'Paid on', 'harambee-dues' ),
									'value' => $p['paid_at'] ? wp_date( 'Y-m-d', (int) $p['paid_at'] ) : '',
								),
								array(
									'name'  => __( 'Reference', 'harambee-dues' ),
									'value' => $p['ref'],
								),
							),
						);
					}
				}
				return array(
					'data' => $items,
					'done' => true,
				);
			},
		);
		return $exporters;
	}
);

add_filter(
	'wp_privacy_personal_data_erasers',
	function ( $erasers ) {
		$erasers['harambee-dues'] = array(
			'eraser_friendly_name' => __( 'Membership dues', 'harambee-dues' ),
			'callback'             => function ( $email ) {
				$id = hmbd_member_by_email( $email );
				if ( ! $id ) {
					return array(
						'items_removed'  => false,
						'items_retained' => false,
						'messages'       => array(),
						'done'           => true,
					);
				}
				// Payment amounts and references stay as financial records, but no longer name the person.
				wp_update_post(
					array(
						'ID'         => $id,
						'post_title' => __( 'Former member', 'harambee-dues' ),
					)
				);
				foreach ( array( '_hmbd_email', '_hmbd_phone', '_hmbd_no' ) as $k ) {
					update_post_meta( $id, $k, '' );
				}
				$pids = get_posts(
					array(
						'post_type'   => 'hmbd_payment',
						'post_status' => 'any',
						'numberposts' => -1,
						'fields'      => 'ids',
						'meta_key'    => '_hmbd_member', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
						'meta_value'  => $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					)
				);
				foreach ( $pids as $pid ) {
					wp_update_post(
						array(
							'ID'         => $pid,
							'post_title' => (string) get_post_meta( $pid, '_hmbd_ref', true ),
						)
					);
				}
				return array(
					'items_removed'  => true,
					'items_retained' => true,
					'messages'       => array( __( 'Dues payment amounts and references were kept as financial records, without the member’s name or contact details.', 'harambee-dues' ) ),
					'done'           => true,
				);
			},
		);
		return $erasers;
	}
);

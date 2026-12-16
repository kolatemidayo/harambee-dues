<?php
/**
 * Plugin Name:       Harambee Dues – Membership Dues & Levies with Paystack, Flutterwave and Bank Transfer
 * Plugin URI:        https://witiworld.ng/harambee-dues/
 * Description:       Collect membership dues and levies for associations, alumni groups, cooperatives, estates and church groups. See who has paid at a glance, let members pay online with a sign-in link, and send reminders in one click.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  harambee-donations
 * Author:            WITIWORLD Solutions
 * Author URI:        https://witiworld.ng/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       harambee-dues
 *
 * @package HarambeeDues
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HMBD_VERSION', '1.0.0' );
define( 'HMBD_FILE', __FILE__ );
define( 'HMBD_DIR', plugin_dir_path( __FILE__ ) );
define( 'HMBD_URL', plugin_dir_url( __FILE__ ) );
define( 'HMBD_COOKIE', 'hmbd_member' );

add_action(
	'plugins_loaded',
	function () {
		if ( ! function_exists( 'harambee_settings' ) || ! function_exists( 'harambee_gateway_on' ) ) {
			add_action(
				'admin_notices',
				function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'Harambee Dues needs the free Harambee Donations plugin, which holds your Paystack, Flutterwave and bank details. Please install and activate it.', 'harambee-dues' ) . '</p></div>';
					}
				}
			);
			return;
		}
		require_once HMBD_DIR . 'includes/core.php';
		require_once HMBD_DIR . 'includes/front.php';
		require_once HMBD_DIR . 'includes/privacy.php';
		if ( is_admin() ) {
			require_once HMBD_DIR . 'includes/admin.php';
		}
	},
	20
);

register_activation_hook(
	__FILE__,
	function () {
		update_option( 'hmbd_needs_setup', 1, false );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'hmbd_tick' );
	}
);

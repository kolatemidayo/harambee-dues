<?php
/**
 * Runs when the plugin is deleted. Members and payments are financial records,
 * so they are kept; only the scheduled check and temporary data are removed.
 *
 * @package HarambeeDues
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'hmbd_tick' );
delete_option( 'hmbd_needs_setup' );

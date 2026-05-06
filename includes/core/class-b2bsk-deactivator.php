<?php
/**
 * Plugin deactivation functionality.
 *
 * Handles tasks that should run when the plugin is deactivated.
 *
 * @package B2B Sales Kit
 * @subpackage B2B Sales Kit/Core
 */

namespace B2BSalesKit\Core;

/**
 * Plugin deactivator class.
 */
class B2BSK_Deactivator {

	/**
	 * Deactivate the plugin.
	 *
	 * This method is called when the plugin is deactivated.
	 */
	public static function deactivate() {
		// Clear scheduled cron jobs.
		self::clear_scheduled_events();

		// Clear plugin transients.
		B2BSK_Helper::clear_plugin_transients();

		// Reset endpoint flush flag so they'll be re-registered on reactivation.
		delete_option( 'b2b_sales_kit_endpoints_flushed' );

		// Flush rewrite rules.
		flush_rewrite_rules();

		// Set deactivation flag for admin notice.
		set_transient( 'b2b_sales_kit_deactivated', true, 60 );

		/**
		 * Action fired after plugin deactivation.
		 */
		do_action( 'b2bsk_deactivated' );
	}

	/**
	 * Clear all scheduled events for the plugin.
	 */
	private static function clear_scheduled_events() {
		// Get all cron jobs.
		$cron_jobs = _get_cron_array();

		if ( ! is_array( $cron_jobs ) ) {
			return;
		}

		// Look for our plugin's scheduled events.
		$plugin_hooks = array(
			'b2bsk_daily_cleanup',
			'b2bsk_weekly_reports',
			'b2bsk_license_check',
		);

		foreach ( $cron_jobs as $timestamp => $hooks ) {
			foreach ( $hooks as $hook => $events ) {
				if ( in_array( $hook, $plugin_hooks, true ) ) {
					foreach ( $events as $key => $event ) {
						wp_unschedule_event( $timestamp, $hook, $event['args'] );
					}
				}
			}
		}
	}
}
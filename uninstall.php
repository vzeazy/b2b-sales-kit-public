<?php
/**
 * Uninstall B2B Sales Kit
 *
 * Handles complete removal of plugin data when uninstalled.
 *
 * @package B2BSalesKit
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Uninstall B2B Sales Kit plugin.
 */
function b2bsk_uninstall() {
	// Check if data should be kept on uninstall.
	$plugin_settings = get_option( 'b2b_sales_kit_plugin_settings', array() );
	$keep_data = $plugin_settings['keep_data_on_uninstall'] ?? true;
	
	// If keeping data, just return.
	if ( $keep_data ) {
		return;
	}

	// Remove all plugin data.
	b2bsk_remove_all_data();
}

/**
 * Remove all plugin data.
 */
function b2bsk_remove_all_data() {
	global $wpdb;

	wp_clear_scheduled_hook( 'b2bsk_enrollment_cleanup' );

	// Remove the page created automatically for child enrollment, but only
	// when it is explicitly tracked and still contains the plugin shortcode.
	b2bsk_remove_default_enrollment_page();

	// Remove all plugin options.
	b2bsk_remove_options();

	// Remove all custom post types and their data.
	b2bsk_remove_post_types();

	// Remove all user meta.
	b2bsk_remove_user_meta();

	// Remove all post meta.
	b2bsk_remove_post_meta();

	// Remove all term meta.
	b2bsk_remove_term_meta();

	// Remove custom user roles.
	b2bsk_remove_user_roles();

	// Remove transients.
	b2bsk_remove_transients();

	// Remove custom tables (if any added by modules).
	b2bsk_remove_custom_tables();

	// Clear any cached data.
	wp_cache_flush();
}

/**
 * Remove the automatically-created enrollment page when safe.
 *
 * @return void
 */
function b2bsk_remove_default_enrollment_page() {
	$page_id = absint( get_option( 'b2bsk_enrollment_default_page_id', 0 ) );
	$page    = $page_id ? get_post( $page_id ) : false;
	if ( $page && 'page' === $page->post_type && false !== strpos( (string) $page->post_content, '[b2bsk_child_registration]' ) ) {
		wp_delete_post( $page_id, true );
	}
}

/**
 * Remove all plugin options.
 */
function b2bsk_remove_options() {
	global $wpdb;

	// Get all options that start with new or old prefixes
	$new_options = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( 'b2b_sales_kit_' ) . '%'
		)
	);
	$old_options_1 = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( 'b2bsk_' ) . '%'
		)
	);
	$old_options_2 = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( 'b2bamigo_' ) . '%'
		)
	);
	$options = array_merge( $new_options, $old_options_1, $old_options_2 );

	// Delete each option.
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Also remove specific options that might not have the prefix.
	$additional_options = array(
		// New options
		'b2b_sales_kit_version_installed',
		'b2b_sales_kit_offer_product_id',
		'b2b_sales_kit_credit_product_id',
		'b2b_sales_kit_migration_completed',
		// Old options for cleanup  
		'b2bsk_version_installed',
		'b2bsk_offer_product_id',
		'b2bsk_credit_product_id',
		'b2bamigo_version_installed',
		'b2bamigo_offer_product_id',
		'b2bamigo_credit_product_id',
		// Legacy field module options
		'b2b_sales_kit_checkout_fields_enabled',
		'b2b_sales_kit_checkout_fields_version',
		'b2b_sales_kit_registration_fields_enabled',
		'b2b_sales_kit_registration_fields_version',
	);

	foreach ( $additional_options as $option ) {
		delete_option( $option );
	}
}

/**
 * Remove all custom post types and their data.
 */
function b2bsk_remove_post_types() {
	// List of custom post types created by the plugin (both new and old).
	$post_types = array(
		// Current post types
		'b2bsk_group',
		'b2bsk_reg_role',
		'b2bsk_reg_field',
		'b2bsk_price_rule',
		'b2bsk_offer',
		'b2bsk_quote_field',
		'b2bsk_convo',
		'b2bsk_quote_req',
		'b2bsk_qfield',
		'b2bsk_plist',
		'b2bsk_custom_field',    // Current unified CPT
		// Legacy post types for cleanup
		'b2bsk_checkout_field',  // Legacy - keep for cleanup
		'b2bsk_quote_field',     // Legacy - keep for cleanup
	);

	foreach ( $post_types as $post_type ) {
		// Get all posts of this type.
		$posts = get_posts( array(
			'post_type'      => $post_type,
			'posts_per_page' => -1,
			'post_status'    => 'any',
			'fields'         => 'ids',
		) );

		// Delete each post and its meta.
		foreach ( $posts as $post_id ) {
			wp_delete_post( $post_id, true );
		}
	}

	// Remove special products created by the plugin.
	$offer_product_id = get_option( 'b2b_sales_kit_offer_product_id' );
	if ( $offer_product_id ) {
		wp_delete_post( $offer_product_id, true );
	}

	$credit_product_id = get_option( 'b2b_sales_kit_credit_product_id' );
	if ( $credit_product_id ) {
		wp_delete_post( $credit_product_id, true );
	}
}

/**
 * Remove all user meta created by the plugin.
 */
function b2bsk_remove_user_meta() {
	global $wpdb;

	// Remove user meta with new prefix '_b2bsk_'.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( '_b2bsk_' ) . '%'
		)
	);

	// Remove user meta with old prefix '_b2bamigo_'.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( '_b2bamigo_' ) . '%'
		)
	);

	// Remove user meta that starts with 'b2bsk_'.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( 'b2bsk_' ) . '%'
		)
	);
}

/**
 * Remove all post meta created by the plugin.
 */
function b2bsk_remove_post_meta() {
	global $wpdb;

	// Remove post meta with new prefix '_b2bsk_'.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( '_b2bsk_' ) . '%'
		)
	);

	// Remove post meta with old prefix '_b2bamigo_'.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( '_b2bamigo_' ) . '%'
		)
	);

	// Remove post meta that starts with 'b2bsk_'.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( 'b2bsk_' ) . '%'
		)
	);
}

/**
 * Remove all term meta created by the plugin.
 */
function b2bsk_remove_term_meta() {
	global $wpdb;

	// Check if term meta table exists (WordPress 4.4+).
	if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $wpdb->esc_like( $wpdb->termmeta ) ) ) === $wpdb->termmeta ) {
		// Remove term meta with new prefix '_b2bsk_'.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like( '_b2bsk_' ) . '%'
			)
		);

		// Remove term meta with old prefix '_b2bamigo_'.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like( '_b2bamigo_' ) . '%'
			)
		);

		// Remove term meta that starts with 'b2bsk_'.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like( 'b2bsk_' ) . '%'
			)
		);
	}
}

/**
 * Remove custom user roles created by the plugin.
 */
function b2bsk_remove_user_roles() {
	// List of custom roles that might be created by the plugin.
	$custom_roles = array(
		'b2b_customer',
		'b2b_subaccount',
		'b2b_admin',
	);

	foreach ( $custom_roles as $role ) {
		remove_role( $role );
	}
}

/**
 * Remove all transients created by the plugin.
 */
function b2bsk_remove_transients() {
	global $wpdb;

	// Remove new transients that start with 'b2b_sales_kit_'.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} 
			WHERE option_name LIKE %s 
			OR option_name LIKE %s",
			'_transient_b2b_sales_kit_%',
			'_transient_timeout_b2b_sales_kit_%'
		)
	);

	// Remove old transients that start with 'b2bamigo_'.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} 
			WHERE option_name LIKE %s 
			OR option_name LIKE %s",
			'_transient_b2bamigo_%',
			'_transient_timeout_b2bamigo_%'
		)
	);

	// Remove old transients that start with 'b2bsk_'.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} 
			WHERE option_name LIKE %s 
			OR option_name LIKE %s",
			'_transient_b2bsk_%',
			'_transient_timeout_b2bsk_%'
		)
	);

	// Remove new site transients.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} 
			WHERE option_name LIKE %s 
			OR option_name LIKE %s",
			'_site_transient_b2b_sales_kit_%',
			'_site_transient_timeout_b2b_sales_kit_%'
		)
	);

	// Remove old site transients.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} 
			WHERE option_name LIKE %s 
			OR option_name LIKE %s",
			'_site_transient_b2bamigo_%',
			'_site_transient_timeout_b2bamigo_%'
		)
	);
}

/**
 * Remove custom database tables (if any).
 */
function b2bsk_remove_custom_tables() {
	global $wpdb;

	// List of custom tables that might be created by modules (both new and old).
	$custom_tables = array(
		// New table names
		$wpdb->prefix . 'b2bsk_quote_fields',
		$wpdb->prefix . 'b2bsk_user_groups',
		$wpdb->prefix . 'b2bsk_pricing_tiers',
		$wpdb->prefix . 'b2bsk_enrollment_redemptions',
		$wpdb->prefix . 'b2bsk_enrollments',
		// Old table names for cleanup
		$wpdb->prefix . 'b2bsk_quote_fields',
		$wpdb->prefix . 'b2bsk_user_groups',
		$wpdb->prefix . 'b2bsk_pricing_tiers',
	);

	foreach ( array_unique( $custom_tables ) as $table ) {
		// These names are assembled from the trusted WordPress table prefix and fixed suffixes.
		// Keep the explicit allowlist for WordPress 6.0/6.1, before %i was introduced.
		if ( ! preg_match( '/\\A[A-Za-z0-9_]+\\z/', $table ) ) {
			continue;
		}
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- allowlisted identifier.
	}
}

/**
 * Log uninstall action.
 */
function b2bsk_log_uninstall() {
	// Log the uninstall action if WP_DEBUG is enabled.
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
		error_log( 'B2B Sales Kit plugin uninstalled and data removed at ' . current_time( 'mysql' ) );
	}
}

// Execute uninstall.
b2bsk_uninstall();
b2bsk_log_uninstall();

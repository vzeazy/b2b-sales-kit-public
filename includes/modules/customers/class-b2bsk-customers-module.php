<?php
/**
 * Customers Module
 *
 * Centralized customer management functionality including command center interface,
 * customer search, order management, and integration with other B2B modules.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Customers
 */

namespace B2BSalesKit\Modules\Customers;

use B2BSalesKit\Core\B2BSK_Module_Interface;

// Load required classes
require_once __DIR__ . '/admin/class-b2bsk-customers-admin.php';
require_once __DIR__ . '/admin/class-b2bsk-customer-command-center.php';
require_once __DIR__ . '/admin/class-b2bsk-customer-search.php';

/**
 * Customers module class.
 */
class B2BSK_Customers_Module implements B2BSK_Module_Interface {

	/**
	 * Admin interface instance.
	 *
	 * @var Admin\B2BSK_Customers_Admin
	 */
	private $admin;

	/**
	 * Command center instance.
	 *
	 * @var Admin\B2BSK_Customer_Command_Center
	 */
	private $command_center;

	/**
	 * Customer search instance.
	 *
	 * @var Admin\B2BSK_Customer_Search
	 */
	private $customer_search;

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Account Manager', 'b2b-sales-kit' );
	}

	/**
	 * Get the version of the module.
	 *
	 * @return string The version number.
	 */
	public function get_version() {
		return '1.0.0';
	}

	/**
	 * Get the dependencies of this module.
	 *
	 * @return array Array of module IDs that this module depends on.
	 */
	public function get_dependencies() {
		return array( 'groups' ); // Needs groups for customer context
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		// Set up default settings
		$this->setup_default_settings();
		
		// Flush rewrite rules
		flush_rewrite_rules();
	}

	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		// Clean up customer-related transients
		$this->cleanup_customer_caches();
	}

	/**
	 * Initialize the customers module.
	 */
	public function init() {
		$this->init_hooks();
		
		// Initialize admin interface
		if ( is_admin() ) {
			$this->admin = new Admin\B2BSK_Customers_Admin();
			$this->command_center = new Admin\B2BSK_Customer_Command_Center();
			$this->customer_search = new Admin\B2BSK_Customer_Search();
			
			$this->admin->init();
			$this->command_center->init();
			$this->customer_search->init();
		}
	}

	/**
	 * Initialize hooks and actions.
	 */
	private function init_hooks() {
		// Add hooks for customer context management
		add_action( 'b2bsk_customer_context_changed', array( $this, 'handle_customer_context_change' ), 10, 2 );
		
		// Asset enqueuing
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Handle customer context changes.
	 *
	 * @param int $customer_id New customer ID.
	 * @param int $old_customer_id Previous customer ID.
	 */
	public function handle_customer_context_change( $customer_id, $old_customer_id ) {
		// Clear user-specific caches when context changes
		$this->clear_customer_cache( $old_customer_id );
		$this->clear_customer_cache( $customer_id );
		
		// Trigger action for other modules to respond
		do_action( 'b2bsk_customers_context_updated', $customer_id, $old_customer_id );
	}

	/**
	 * Enqueue admin assets for customers module.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		// Only load on customer management pages
		if ( strpos( $hook_suffix, 'b2bsk-customers' ) === false && 
			 strpos( $hook_suffix, 'b2bsk-customer-management' ) === false ) {
			return;
		}

		// Enqueue customer management styles
		wp_enqueue_style(
			'b2bsk-customers-admin',
			B2B_SALES_KIT_URL . 'includes/modules/customers/assets/css/customers-admin.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		// Enqueue customer management scripts
		wp_enqueue_script(
			'b2bsk-customers-admin',
			B2B_SALES_KIT_URL . 'includes/modules/customers/assets/js/customers-admin.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		// Localize script data
		wp_localize_script(
			'b2bsk-customers-admin',
			'b2bsk_customers',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_customers' ),
				'currency_format' => array(
					'symbol' => get_woocommerce_currency_symbol(),
					'decimal_sep' => wc_get_price_decimal_separator(),
					'thousand_sep' => wc_get_price_thousand_separator(),
					'decimals' => wc_get_price_decimals(),
					'format' => get_woocommerce_price_format(),
				),
				'strings' => array(
					'loading' => __( 'Loading...', 'b2b-sales-kit' ),
					'error' => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
					'confirm_action' => __( 'Are you sure?', 'b2b-sales-kit' ),
				),
			)
		);
	}

	/**
	 * Get customer command center instance.
	 *
	 * @return Admin\B2BSK_Customer_Command_Center|null
	 */
	public function get_command_center() {
		return $this->command_center;
	}

	/**
	 * Get customer search instance.
	 *
	 * @return Admin\B2BSK_Customer_Search|null
	 */
	public function get_customer_search() {
		return $this->customer_search;
	}

	/**
	 * Clear customer-specific caches.
	 *
	 * @param int $customer_id Customer ID.
	 */
	public function clear_customer_cache( $customer_id ) {
		if ( ! $customer_id ) {
			return;
		}

		// Clear customer-specific transients
		delete_transient( 'b2bsk_customer_orders_' . $customer_id );
		delete_transient( 'b2bsk_customer_lists_' . $customer_id );
		delete_transient( 'b2bsk_customer_pricing_' . $customer_id );
		
		// Clear any B2B Sales Kit user caches
		if ( function_exists( 'b2bsk' ) && method_exists( b2bsk()->get_core(), 'get_helper' ) ) {
			// Use existing helper cache clearing if available
			$helper = b2bsk()->get_core()->get_helper();
			if ( method_exists( $helper, 'clear_user_cache' ) ) {
				$helper->clear_user_cache( $customer_id );
			}
		}
	}

	/**
	 * Setup default settings.
	 */
	private function setup_default_settings() {
		$default_settings = array(
			'enable_command_center' => 'yes',
			'search_min_chars' => 2,
			'search_results_limit' => 20,
			'cache_duration_minutes' => 5,
		);

		$existing_settings = get_option( 'b2b_sales_kit_customers_settings', array() );
		$settings = wp_parse_args( $existing_settings, $default_settings );
		update_option( 'b2b_sales_kit_customers_settings', $settings );
	}

	/**
	 * Clean up customer-related caches.
	 */
	private function cleanup_customer_caches() {
		global $wpdb;
		$pattern = 'b2bsk_customer_%';
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			"_transient_$pattern"
		) );
		
		// Clear site transients as well
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			"_site_transient_$pattern"
		) );
	}

	/**
	 * Get module settings.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed Setting value.
	 */
	public function get_setting( $key, $default = false ) {
		$settings = get_option( 'b2b_sales_kit_customers_settings', array() );
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
	}

	/**
	 * Update module setting.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Setting value.
	 * @return bool Whether the setting was updated.
	 */
	public function update_setting( $key, $value ) {
		$settings = get_option( 'b2b_sales_kit_customers_settings', array() );
		$settings[ $key ] = $value;
		return update_option( 'b2b_sales_kit_customers_settings', $settings );
	}
}
<?php
/**
 * B2B Sales Kit Table Rate Shipping Bridge
 *
 * Integration bridge for Table Rate Shipping plugins.
 * This bridge enables B2B-specific shipping rates based on customer groups,
 * allowing businesses to offer specialized shipping rates, free shipping 
 * thresholds, and custom shipping rules for their B2B customers.
 *
 * @package B2BSalesKit
 * @subpackage Integrations
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Integrations\Bridges\TableRateShipping;

use B2BSalesKit\Modules\Integrations\B2BSK_Bridge_Interface;
use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * B2B Sales Kit Table Rate Bridge Class
 *
 * Connects B2B Sales Kit's B2B group system with Table Rate Shipping functionality.
 * Supports both WooCommerce Table Rate Shipping and Flexible Shipping plugins.
 */
class B2BSK_Bridge_Table_Rate implements B2BSK_Bridge_Interface {

	/**
	 * Admin handler instance
	 *
	 * @var B2BSK_Table_Rate_Admin
	 */
	private $admin;

	/**
	 * Calculator instance
	 *
	 * @var B2BSK_Table_Rate_Calculator
	 */
	private $calculator;

	/**
	 * Target plugin type detected
	 *
	 * @var string 'woocommerce-table-rate'|'flexible-shipping'|null
	 */
	private $plugin_type = null;

	/**
	 * Get the bridge identifier
	 *
	 * @return string
	 */
	public function get_id() {
		return 'table_rate_shipping';
	}

	/**
	 * Get the bridge name
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Table Rate Shipping', 'b2b-sales-kit' );
	}

	/**
	 * Get the target plugin name
	 *
	 * @return string
	 */
	public function get_target_plugin_name() {
		if ( $this->is_woocommerce_table_rate_active() ) {
			return 'Table Rate Shipping for WooCommerce';
		} elseif ( $this->is_flexible_shipping_active() ) {
			return 'Flexible Shipping';
		}
		return 'Table Rate Shipping Plugin';
	}

	/**
	 * Check if any supported table rate plugin is active
	 *
	 * @return bool
	 */
	public function is_target_plugin_active() {
		return $this->is_woocommerce_table_rate_active() || $this->is_flexible_shipping_active();
	}

	/**
	 * Check if WooCommerce Table Rate Shipping is active
	 *
	 * @return bool
	 */
	private function is_woocommerce_table_rate_active() {
		return class_exists( 'WC_Shipping_Table_Rate' );
	}

	/**
	 * Check if Flexible Shipping is active
	 *
	 * @return bool
	 */
	private function is_flexible_shipping_active() {
		return class_exists( '\WPDesk\FS\TableRate\ShippingMethod\SingleShippingMethod' ) ||
		       class_exists( 'Flexible_Shipping_Plugin' );
	}

	/**
	 * Initialize the bridge
	 */
	public function init() {
		// Determine which plugin is active
		if ( $this->is_woocommerce_table_rate_active() ) {
			$this->plugin_type = 'woocommerce-table-rate';
		} elseif ( $this->is_flexible_shipping_active() ) {
			$this->plugin_type = 'flexible-shipping';
		}

		// Load dependencies
		$this->load_dependencies();

		// Initialize components
		$this->admin = new B2BSK_Table_Rate_Admin( $this->plugin_type );
		$this->calculator = new B2BSK_Table_Rate_Calculator( $this->plugin_type );

		// Hook into WordPress
		$this->init_hooks();
	}

	/**
	 * Load required dependencies
	 */
	private function load_dependencies() {
		$base_path = plugin_dir_path( __FILE__ );
		
		require_once $base_path . 'class-b2bsk-table-rate-admin.php';
		require_once $base_path . 'class-b2bsk-table-rate-calculator.php';
	}

	/**
	 * Initialize hooks
	 */
	private function init_hooks() {
		// Rate calculation filters
		add_filter( 'woocommerce_package_rates', array( $this, 'modify_shipping_rates' ), 20, 2 );
		
		// Add B2B context to shipping packages
		add_filter( 'woocommerce_cart_shipping_packages', array( $this, 'add_b2b_context_to_packages' ), 10 );

		// Plugin-specific hooks
		if ( 'woocommerce-table-rate' === $this->plugin_type ) {
			add_filter( 'woocommerce_table_rate_query_rates', array( $this, 'modify_table_rate_query' ), 10, 2 );
		} elseif ( 'flexible-shipping' === $this->plugin_type ) {
			add_filter( 'flexible_shipping_shipping_method_calculate_shipping', array( $this, 'modify_flexible_shipping_rates' ), 10, 3 );
		}

		// Admin hooks
		if ( is_admin() ) {
			$this->admin->init();
		}

		// Clear cache when needed
		add_action( 'b2bsk_user_assigned_to_group', array( $this, 'clear_shipping_cache' ), 10, 2 );
		add_action( 'b2bsk_group_updated', array( $this, 'clear_shipping_cache_for_group' ), 10, 1 );
		add_action( 'woocommerce_shipping_zone_method_added', array( $this, 'clear_all_shipping_cache' ) );
		add_action( 'woocommerce_shipping_zone_method_deleted', array( $this, 'clear_all_shipping_cache' ) );
	}

	/**
	 * Modify shipping rates based on B2B group
	 *
	 * @param array $rates Available shipping rates
	 * @param array $package Shipping package
	 * @return array Modified rates
	 */
	public function modify_shipping_rates( $rates, $package ) {
		// Skip in admin unless doing AJAX
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $rates;
		}

		// Get B2B context from package or current user
		$b2b_context = isset( $package['b2b_context'] ) ? $package['b2b_context'] : $this->get_current_b2b_context();
		
		if ( ! $b2b_context['is_b2b'] || ! $b2b_context['group_id'] ) {
			return $rates;
		}

		// Let calculator modify the rates
		$modified_rates = $this->calculator->modify_rates_for_group( $rates, $b2b_context['group_id'], $package );

		return apply_filters( 'b2bsk_table_rate_modified_rates', $modified_rates, $rates, $b2b_context, $package );
	}

	/**
	 * Add B2B context to shipping packages
	 *
	 * @param array $packages Shipping packages
	 * @return array Modified packages
	 */
	public function add_b2b_context_to_packages( $packages ) {
		$b2b_context = $this->get_current_b2b_context();

		foreach ( $packages as &$package ) {
			$package['b2b_context'] = $b2b_context;
		}

		return $packages;
	}

	/**
	 * Modify WooCommerce Table Rate query
	 *
	 * @param array $query_args Query arguments
	 * @param object $method Shipping method instance
	 * @return array Modified query arguments
	 */
	public function modify_table_rate_query( $query_args, $method ) {
		$b2b_context = $this->get_current_b2b_context();
		
		if ( ! $b2b_context['is_b2b'] || ! $b2b_context['group_id'] ) {
			return $query_args;
		}

		// Allow filtering of query args based on B2B group
		return apply_filters( 'b2bsk_table_rate_query_args', $query_args, $b2b_context, $method );
	}

	/**
	 * Modify Flexible Shipping rates
	 *
	 * @param array $rates Calculated rates
	 * @param object $method Shipping method instance
	 * @param array $package Shipping package
	 * @return array Modified rates
	 */
	public function modify_flexible_shipping_rates( $rates, $method, $package ) {
		$b2b_context = isset( $package['b2b_context'] ) ? $package['b2b_context'] : $this->get_current_b2b_context();
		
		if ( ! $b2b_context['is_b2b'] || ! $b2b_context['group_id'] ) {
			return $rates;
		}

		// Let calculator handle the modification
		return $this->calculator->modify_flexible_shipping_rates( $rates, $b2b_context['group_id'], $method, $package );
	}

	/**
	 * Get current B2B context
	 *
	 * @return array B2B context data
	 */
	private function get_current_b2b_context() {
		$user_id = get_current_user_id();
		
		// Check if modules are available
		$is_b2b = B2BSK_Helper::is_module_active( 'groups' ) ? B2BSK_Helper::is_b2b_user( $user_id ) : false;
		$group_id = $is_b2b ? B2BSK_Helper::get_user_group( $user_id ) : 0;
		$is_approved = $is_b2b ? B2BSK_Helper::is_user_approved( $user_id ) : true;

		return array(
			'user_id'     => $user_id,
			'is_b2b'      => $is_b2b,
			'group_id'    => $group_id,
			'is_approved' => $is_approved,
		);
	}

	/**
	 * Clear shipping cache for a user
	 *
	 * @param int $user_id User ID
	 * @param int $group_id Group ID
	 */
	public function clear_shipping_cache( $user_id, $group_id ) {
		// Clear WooCommerce shipping transients
		$packages = WC()->cart ? WC()->cart->get_shipping_packages() : array();
		foreach ( $packages as $package_key => $package ) {
			$transient_key = 'wc_ship_' . md5( json_encode( $package ) );
			delete_transient( $transient_key );
		}

		// Clear our custom cache
		delete_transient( 'b2b_sales_kit_shipping_rates_user_' . $user_id );
		delete_transient( 'b2b_sales_kit_shipping_rates_group_' . $group_id );
	}

	/**
	 * Clear shipping cache for a group
	 *
	 * @param int $group_id Group ID
	 */
	public function clear_shipping_cache_for_group( $group_id ) {
		// Clear group-specific cache
		delete_transient( 'b2b_sales_kit_shipping_rates_group_' . $group_id );
		
		// Clear cache for all users in this group
		$users = B2BSK_Helper::get_users_in_group( $group_id );
		foreach ( $users as $user_id ) {
			delete_transient( 'b2b_sales_kit_shipping_rates_user_' . $user_id );
		}
	}

	/**
	 * Clear all shipping cache
	 */
	public function clear_all_shipping_cache() {
		global $wpdb;
		
		// Clear all our shipping transients
		$wpdb->query( 
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} 
				WHERE option_name LIKE %s 
				OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_shipping_rates_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_shipping_rates_' ) . '%'
			)
		);
		
		// Clear WooCommerce shipping cache
		WC_Cache_Helper::get_transient_version( 'shipping', true );
	}

	/**
	 * Get admin handler
	 *
	 * @return B2BSK_Table_Rate_Admin
	 */
	public function get_admin() {
		return $this->admin;
	}

	/**
	 * Get calculator
	 *
	 * @return B2BSK_Table_Rate_Calculator
	 */
	public function get_calculator() {
		return $this->calculator;
	}
}

// Self-registration with the integrations hub
add_action( 'b2bsk_register_bridges', function( $integrations_hub ) {
	$integrations_hub->register_bridge( 'table_rate_shipping', 'B2BSalesKit\Modules\Integrations\Bridges\TableRateShipping\B2BSK_Bridge_Table_Rate' );
} );
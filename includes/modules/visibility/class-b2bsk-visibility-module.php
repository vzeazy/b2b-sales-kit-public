<?php
/**
 * Visibility Module
 *
 * Handles product/category visibility, payment/shipping method access control,
 * and guest access restrictions.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Visibility
 */

namespace B2BSalesKit\Modules\Visibility;

use B2BSalesKit\Core\B2BSK_Helper;
use B2BSalesKit\Core\B2BSK_Module_Interface;
use B2BSalesKit\Modules\Visibility\API\Visibility_Policy;

/**
 * Visibility module class.
 */
class B2BSK_Visibility_Module implements B2BSK_Module_Interface {

	/**
	 * Canonical visibility policy service.
	 *
	 * @var Visibility_Policy
	 */
	private $policy;

	/**
	 * Product visibility handler.
	 *
	 * @var B2BSK_Product_Visibility
	 */
	private $product_visibility;

	/**
	 * Payment visibility handler.
	 *
	 * @var B2BSK_Payment_Visibility
	 */
	private $payment_visibility;

	/**
	 * Shipping visibility handler.
	 *
	 * @var B2BSK_Shipping_Visibility
	 */
	private $shipping_visibility;

	/**
	 * Public visibility handler.
	 *
	 * @var B2BSK_Visibility_Public
	 */
	private $public_visibility;

	/**
	 * Admin visibility handler.
	 *
	 * @var B2BSK_Visibility_Admin
	 */
	private $admin_visibility;

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Visibility & Access Control', 'b2b-sales-kit' );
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
		return array( 'groups' ); // Depends on groups for group-based visibility
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		// Set default visibility rules
		$this->set_default_visibility_rules();
		
		// Clear all caches
		$this->clear_all_visibility_cache();
		
		// Log activation
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit Visibility module activated' );
		}
	}

	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		// Clear all visibility caches
		$this->clear_all_visibility_cache();
		
		// Log deactivation
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit Visibility module deactivated' );
		}
	}

	/**
	 * Initialize the visibility module.
	 */
	public function init() {
		// Load core components (always available)
		$this->load_dependencies();
		$this->init_hooks();
		$this->init_components();
		
		// Only load group-dependent features if groups module is active
		if ( $this->is_groups_module_active() ) {
			$this->load_group_dependent_features();
		}
	}

	/**
	 * Load required dependencies.
	 */
	private function load_dependencies() {
		require_once plugin_dir_path( __FILE__ ) . 'api/class-b2bsk-visibility-policy.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-b2bsk-product-visibility.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-b2bsk-payment-visibility.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-b2bsk-shipping-visibility.php';
		require_once plugin_dir_path( __FILE__ ) . 'public/class-b2bsk-visibility-public.php';
		
		if ( is_admin() ) {
			require_once plugin_dir_path( __FILE__ ) . 'admin/class-b2bsk-visibility-admin.php';
		}
	}

	/**
	 * Initialize WordPress hooks.
	 */
	private function init_hooks() {
		// Hook into the helper functions
		add_filter( 'b2bsk_is_product_visible', array( $this, 'filter_is_product_visible' ), 10, 3 );
		add_filter( 'b2bsk_user_visible_products', array( $this, 'filter_user_visible_products' ), 10, 2 );

		// Core cache invalidation hooks (non-group-dependent)
		add_action( 'b2bsk_user_approved', array( $this, 'clear_user_visibility_cache' ) );
		add_action( 'save_post_product', array( $this, 'clear_product_visibility_cache' ) );
		
		// Module registration hook
		add_action( 'b2bsk_register_modules', array( $this, 'register_with_manager' ) );

		// Settings sync (Settings API option -> canonical visibility options).
		add_action( 'update_option_b2bsk_visibility_settings', array( $this, 'sync_visibility_settings_from_settings_api' ), 10, 2 );

		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'maybe_migrate_visibility_settings_to_settings_api' ) );
		}
	}

	/**
	 * Sync values from Settings API option (`b2bsk_visibility_settings`) into canonical visibility options.
	 *
	 * @param array $old_value Old option value.
	 * @param array $new_value New option value.
	 * @return void
	 */
	public function sync_visibility_settings_from_settings_api( $old_value, $new_value ) {
		if ( ! is_array( $new_value ) ) {
			return;
		}

		// 1) Canonical guest restrictions flag.
		$canonical = get_option( 'b2b_sales_kit_visibility_settings', array() );
		if ( ! is_array( $canonical ) ) {
			$canonical = array();
		}

		$canonical['enable_guest_restrictions'] = ( isset( $new_value['enable_guest_restrictions'] ) && 'yes' === $new_value['enable_guest_restrictions'] );
		update_option( 'b2b_sales_kit_visibility_settings', $canonical );

		// 2) Canonical guest restricted categories list.
		if ( isset( $new_value['guest_restricted_categories'] ) && is_array( $new_value['guest_restricted_categories'] ) ) {
			update_option( 'b2b_sales_kit_guest_restricted_categories', array_filter( array_map( 'absint', $new_value['guest_restricted_categories'] ) ) );
		}
	}

	/**
	 * One-time migration to expose canonical visibility settings on the Settings API page.
	 *
	 * @return void
	 */
	public function maybe_migrate_visibility_settings_to_settings_api() {
		$settings_api = get_option( 'b2bsk_visibility_settings', array() );
		if ( ! is_array( $settings_api ) ) {
			$settings_api = array();
		}

		$canonical = get_option( 'b2b_sales_kit_visibility_settings', array() );
		if ( ! is_array( $canonical ) ) {
			$canonical = array();
		}

		// Legacy fallback: old option used by the unused legacy Visibility settings renderer.
		if ( ! isset( $canonical['enable_guest_restrictions'] ) ) {
			$legacy_guest = get_option( 'b2b_sales_kit_guest_restrictions', array() );
			if ( is_array( $legacy_guest ) && ! empty( $legacy_guest['enable'] ) ) {
				$canonical['enable_guest_restrictions'] = true;
				update_option( 'b2b_sales_kit_visibility_settings', $canonical );
			}
		}

		$needs_update = false;

		if ( ! isset( $settings_api['enable_guest_restrictions'] ) && isset( $canonical['enable_guest_restrictions'] ) ) {
			$settings_api['enable_guest_restrictions'] = ! empty( $canonical['enable_guest_restrictions'] ) ? 'yes' : 'no';
			$needs_update = true;
		}

		if ( ! isset( $settings_api['guest_restricted_categories'] ) ) {
			$restricted = get_option( 'b2b_sales_kit_guest_restricted_categories', array() );
			if ( is_array( $restricted ) && ! empty( $restricted ) ) {
				$settings_api['guest_restricted_categories'] = array_filter( array_map( 'absint', $restricted ) );
				$needs_update = true;
			}
		}

		if ( $needs_update ) {
			update_option( 'b2bsk_visibility_settings', $settings_api );
		}
	}

	/**
	 * Initialize module components.
	 */
	private function init_components() {
		$this->policy            = new Visibility_Policy();
		$this->product_visibility = new B2BSK_Product_Visibility();
		$this->payment_visibility = new B2BSK_Payment_Visibility();
		$this->shipping_visibility = new B2BSK_Shipping_Visibility();
		$this->public_visibility = new B2BSK_Visibility_Public();

		$this->product_visibility->init();
		$this->payment_visibility->init();
		$this->shipping_visibility->init();
		$this->public_visibility->init();

		if ( is_admin() ) {
			$this->admin_visibility = new B2BSK_Visibility_Admin();
			$this->admin_visibility->init();
		}
	}

	/**
	 * Get canonical visibility policy service.
	 *
	 * @return Visibility_Policy
	 */
	public function get_policy() {
		return $this->policy;
	}

	/**
	 * Filter product visibility for a user.
	 *
	 * @param bool $visible Current visibility status.
	 * @param int  $product_id Product ID.
	 * @param int  $user_id User ID.
	 * @return bool True if product is visible to user, false otherwise.
	 */
	public function filter_is_product_visible( $visible, $product_id, $user_id ) {
		return $this->product_visibility->is_product_visible_to_user( $product_id, $user_id );
	}

	/**
	 * Filter visible product IDs for a user.
	 *
	 * @param array $product_ids Current visible product IDs.
	 * @param int   $user_id User ID.
	 * @return array Filtered visible product IDs.
	 */
	public function filter_user_visible_products( $product_ids, $user_id ) {
		return $this->product_visibility->get_visible_product_ids_for_user( $user_id );
	}

	/**
	 * Clear user visibility cache.
	 *
	 * @param int $user_id User ID.
	 * @param int $group_id Optional. Group ID for targeted clearing.
	 */
	public function clear_user_visibility_cache( $user_id, $group_id = null ) {
		delete_transient( 'b2b_sales_kit_user_visibility_' . $user_id );
		delete_transient( 'b2b_sales_kit_user_visible_products_' . $user_id );
		delete_transient( 'b2bsk_user_visible_products_' . $user_id );

		// Clear payment and shipping method caches
		if ( $this->payment_visibility ) {
			$this->payment_visibility->clear_user_payment_cache( $user_id );
		}
		if ( $this->shipping_visibility ) {
			$this->shipping_visibility->clear_user_shipping_cache( $user_id );
		}

		// Trigger cache cleared action
		do_action( 'b2bsk_visibility_cache_cleared', $user_id, $group_id );
	}

	/**
	 * Clear group visibility cache.
	 *
	 * @param int $group_id Group ID.
	 */
	public function clear_group_visibility_cache( $group_id ) {
		// Clear cache for all users in this group
		$users = get_users( array(
			'meta_key'   => '_b2bsk_group_id',
			'meta_value' => $group_id,
			'fields'     => 'ID',
		) );

		foreach ( $users as $user_id ) {
			$this->clear_user_visibility_cache( $user_id, $group_id );
		}

		// Clear group-level payment and shipping caches
		if ( $this->payment_visibility ) {
			$this->payment_visibility->clear_group_payment_cache( $group_id );
		}
		if ( $this->shipping_visibility ) {
			$this->shipping_visibility->clear_group_shipping_cache( $group_id );
		}

		delete_transient( 'b2b_sales_kit_group_visibility_' . $group_id );
	}

	/**
	 * Clear product visibility cache.
	 *
	 * @param int $product_id Product ID.
	 */
	public function clear_product_visibility_cache( $product_id ) {
		// Clear all user visibility caches since product visibility settings changed
		$this->clear_all_visibility_cache();
	}

	/**
	 * Clear all visibility caches.
	 */
	public function clear_all_visibility_cache() {
		global $wpdb;

		// Delete all visibility-related transients efficiently
		$patterns = array(
			'_transient_b2b_sales_kit_user_visibility_%',
			'_transient_b2b_sales_kit_user_visible_products_%',
			'_transient_b2b_sales_kit_visible_products_%',
			'_transient_b2b_sales_kit_product_visible_%',
			'_transient_b2bsk_user_visible_products_%',
			'_transient_b2bsk_product_visible_%',
			'_transient_b2b_sales_kit_group_visibility_%',
			'_transient_b2b_sales_kit_payment_available_%',
			'_transient_b2b_sales_kit_shipping_available_%',
			'_transient_b2b_sales_kit_user_payment_methods_%',
			'_transient_b2b_sales_kit_user_shipping_methods_%',
		);

		$where_clauses = array();
		$values = array();
		
		foreach ( $patterns as $pattern ) {
			$where_clauses[] = 'option_name LIKE %s';
			$values[] = $pattern;
		}

		$where_clause = implode( ' OR ', $where_clauses );
		
		$query = $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE {$where_clause}",
			$values
		);
		
		$deleted = $wpdb->query( $query );

		// Log cache clearing for debugging
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( "B2B Sales Kit Visibility: Cleared {$deleted} cache entries" );
		}

		do_action( 'b2bsk_all_visibility_cache_cleared', $deleted );
	}

	/**
	 * Clear visibility cache by pattern.
	 *
	 * @param string $pattern Cache key pattern.
	 */
	public function clear_cache_by_pattern( $pattern ) {
		global $wpdb;

		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				'_transient_' . $pattern
			)
		);

		// Log pattern-specific cache clearing
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( "B2B Sales Kit Visibility: Cleared {$deleted} cache entries for pattern: {$pattern}" );
		}

		do_action( 'b2bsk_visibility_cache_pattern_cleared', $pattern, $deleted );
	}

	/**
	 * Get cache statistics for admin display.
	 *
	 * @return array Cache statistics.
	 */
	public function get_cache_statistics() {
		global $wpdb;

		$patterns = array(
			'user_visibility' => 'b2bsk_user_visibility_%',
			'product_visibility' => 'b2bsk_product_visible_%',
			'visible_products' => 'b2bsk_visible_products_%',
			'payment_methods' => 'b2bsk_payment_%',
			'shipping_methods' => 'b2bsk_shipping_%',
		);

		$stats = array();

		foreach ( $patterns as $type => $pattern ) {
			$count = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
					'_transient_' . $pattern
				)
			);
			$stats[ $type ] = intval( $count );
		}

		$stats['total'] = array_sum( $stats );
		$stats['last_cleared'] = get_option( 'b2b_sales_kit_visibility_cache_last_cleared', 0 );

		return $stats;
	}

	/**
	 * Get product visibility component.
	 *
	 * @return B2BSK_Product_Visibility
	 */
	public function get_product_visibility() {
		return $this->product_visibility;
	}

	/**
	 * Get payment visibility component.
	 *
	 * @return B2BSK_Payment_Visibility
	 */
	public function get_payment_visibility() {
		return $this->payment_visibility;
	}

	/**
	 * Get shipping visibility component.
	 *
	 * @return B2BSK_Shipping_Visibility
	 */
	public function get_shipping_visibility() {
		return $this->shipping_visibility;
	}

	/**
	 * Get public visibility component.
	 *
	 * @return B2BSK_Visibility_Public
	 */
	public function get_public_visibility() {
		return $this->public_visibility;
	}

	/**
	 * Get admin visibility component.
	 *
	 * @return B2BSK_Visibility_Admin
	 */
	public function get_admin_visibility() {
		return $this->admin_visibility;
	}

	/**
	 * Check if groups module is active.
	 *
	 * @return bool True if groups module is active.
	 */
	private function is_groups_module_active() {
		return function_exists('b2bsk') && 
			   b2bsk()->get_core() && 
			   b2bsk()->get_core()->get_module_manager() && 
			   b2bsk()->get_core()->get_module_manager()->is_module_active( 'groups' );
	}

	/**
	 * Load group-dependent features.
	 */
	private function load_group_dependent_features() {
		// Add hooks specific to group functionality
		add_action( 'b2bsk_user_assigned_to_group', array( $this, 'clear_user_visibility_cache' ), 10, 2 );
		add_action( 'b2bsk_group_updated', array( $this, 'clear_group_visibility_cache' ) );
		add_action( 'save_post_b2bsk_group', array( $this, 'clear_all_visibility_cache' ) );
		
		// Log group features loaded
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit Visibility: Group-dependent features loaded' );
		}
	}

	/**
	 * Set default visibility rules.
	 */
	private function set_default_visibility_rules() {
		// Set default guest restrictions (allow all by default)
		$default_guest_settings = array(
			'enable_guest_restrictions' => false,
		);
		
		if ( ! get_option( 'b2b_sales_kit_visibility_settings' ) ) {
			update_option( 'b2b_sales_kit_visibility_settings', $default_guest_settings );
		}

		// Ensure Settings API option has a compatible default (used by the Settings UI).
		$settings_api = get_option( 'b2bsk_visibility_settings', array() );
		if ( ! is_array( $settings_api ) ) {
			$settings_api = array();
		}
		if ( ! isset( $settings_api['enable_guest_restrictions'] ) ) {
			$settings_api['enable_guest_restrictions'] = 'no';
		}
		if ( ! isset( $settings_api['guest_restricted_categories'] ) ) {
			$settings_api['guest_restricted_categories'] = array();
		}
		update_option( 'b2bsk_visibility_settings', $settings_api );
		
		// Set default payment/shipping methods (allow all by default)
		$default_methods = array();
		
		if ( ! get_option( 'b2b_sales_kit_guest_payment_methods' ) ) {
			update_option( 'b2b_sales_kit_guest_payment_methods', $default_methods );
		}
		
		if ( ! get_option( 'b2b_sales_kit_guest_shipping_methods' ) ) {
			update_option( 'b2b_sales_kit_guest_shipping_methods', $default_methods );
		}
		
		if ( ! get_option( 'b2bsk_b2c_payment_methods' ) ) {
			update_option( 'b2bsk_b2c_payment_methods', $default_methods );
		}
		
		if ( ! get_option( 'b2bsk_b2c_shipping_methods' ) ) {
			update_option( 'b2bsk_b2c_shipping_methods', $default_methods );
		}
	}

	/**
	 * Register module with module manager.
	 *
	 * @param object $module_manager Module manager instance.
	 */
	public function register_with_manager( $module_manager ) {
		$module_manager->register_module( 'visibility', array(
			'name'         => 'Visibility & Access Control',
			'description'  => 'Control product visibility, payment methods, and access controls for different user types.',
			'class'        => get_class( $this ),
			'file'         => __FILE__,
			'version'      => $this->get_version(),
			'core'         => true,
			'dependencies' => $this->get_dependencies(),
		) );
	}
}

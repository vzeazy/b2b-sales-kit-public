<?php
/**
 * Dynamic Rules Module
 *
 * Handles dynamic pricing rules, discounts, and cart-level rules.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/DynamicRules
 */

namespace B2BSalesKit\Modules\DynamicRules;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Dynamic Rules Module Class
 */
class B2BSK_Dynamic_Rules_Module implements B2BSK_Module_Interface {

	/**
	 * The single instance of the class.
	 *
	 * @var B2BSK_Dynamic_Rules_Module
	 */
	private static $instance = null;

	/**
	 * Dynamic pricing engine instance.
	 *
	 * @var B2BSK_Dynamic_Pricing
	 */
	private $dynamic_pricing;

	/**
	 * Cart rules engine instance.
	 *
	 * @var B2BSK_Cart_Rules
	 */
	private $cart_rules;

	/**
	 * Tiered pricing engine instance.
	 *
	 * @var B2BSK_Tiered_Pricing
	 */
	private $tiered_pricing;

	/**
	 * Admin handler instance.
	 *
	 * @var B2BSK_Dynamic_Rules_Admin
	 */
	private $admin;

	/**
	 * Public handler instance.
	 *
	 * @var B2BSK_Dynamic_Rules_Public
	 */
	private $public;

	/**
	 * Get singleton instance.
	 *
	 * @return B2BSK_Dynamic_Rules_Module
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->load_dependencies();
		
		// Register custom post type - hook registered early so it fires during init
		add_action( 'init', array( $this, 'register_post_type' ) );
		
		// Register with module manager
		add_action( 'b2bsk_register_modules', array( $this, 'register_with_manager' ) );
	}

	/**
	 * Initialize the module.
	 */
	public function init() {
		// Check dependencies and determine available features
		$this->check_dependencies();
		
		// CPT registration hook is already registered in constructor

		// Initialize pricing engines first.
		$this->dynamic_pricing = new B2BSK_Dynamic_Pricing();
		$this->cart_rules = new B2BSK_Cart_Rules();
		$this->tiered_pricing = new B2BSK_Tiered_Pricing();

		// Initialize admin functionality - also during AJAX for admin handlers.
		if ( is_admin() || wp_doing_ajax() ) {
			if ( WP_DEBUG && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Dynamic Rules Module - Loading admin class. is_admin: ' . (is_admin() ? 'yes' : 'no') . ', wp_doing_ajax: ' . (wp_doing_ajax() ? 'yes' : 'no') );
			}
			$this->admin = new B2BSK_Dynamic_Rules_Admin();
			$this->admin->init();
			if ( WP_DEBUG && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Dynamic Rules Module - Admin class loaded and initialized' );
			}
		}

		// Initialize public functionality.
		if ( ! is_admin() || wp_doing_ajax() ) {
			$this->public = new B2BSK_Dynamic_Rules_Public( $this->dynamic_pricing, $this->cart_rules, $this->tiered_pricing );
			$this->public->init();
		}

		// Hook into helper functions.
		add_filter( 'b2bsk_applicable_rules', array( $this, 'get_applicable_rules' ), 10, 3 );
		add_filter( 'b2bsk_product_group_price', array( $this, 'get_product_group_price' ), 10, 3 );

		/**
		 * Action fired after dynamic rules module is initialized.
		 */
		do_action( 'b2bsk_dynamic_rules_init', $this );
	}

	/**
	 * Load dependencies.
	 */
	private function load_dependencies() {
		$module_path = plugin_dir_path( __FILE__ );

		// Core pricing classes.
		require_once $module_path . 'class-b2bsk-meta-price-resolver.php';
		require_once $module_path . 'class-b2bsk-dynamic-pricing.php';
		require_once $module_path . 'class-b2bsk-cart-rules.php';
		require_once $module_path . 'class-b2bsk-tiered-pricing.php';
		require_once $module_path . 'class-b2bsk-pricing-auditor.php';

		// Admin classes - also load during AJAX requests for admin handlers.
		if ( is_admin() || wp_doing_ajax() ) {
			require_once $module_path . 'admin/class-b2bsk-dynamic-rules-admin.php';
		}

		// Public classes.
		if ( ! is_admin() || wp_doing_ajax() ) {
			require_once $module_path . 'public/class-b2bsk-dynamic-rules-public.php';
		}
	}

	/**
	 * Register the custom post type for pricing rules.
	 */
	public function register_post_type() {
		$labels = array(
			'name'                  => _x( 'Pricing Rules', 'Post Type General Name', 'b2b-sales-kit' ),
			'singular_name'         => _x( 'Pricing Rule', 'Post Type Singular Name', 'b2b-sales-kit' ),
			'menu_name'             => __( 'Pricing Rules', 'b2b-sales-kit' ),
			'name_admin_bar'        => __( 'Pricing Rule', 'b2b-sales-kit' ),
			'archives'              => __( 'Rule Archives', 'b2b-sales-kit' ),
			'attributes'            => __( 'Rule Attributes', 'b2b-sales-kit' ),
			'parent_item_colon'     => __( 'Parent Rule:', 'b2b-sales-kit' ),
			'all_items'             => __( 'Dynamic Pricing', 'b2b-sales-kit' ),
			'add_new_item'          => __( 'Add New Rule', 'b2b-sales-kit' ),
			'add_new'               => __( 'Add New', 'b2b-sales-kit' ),
			'new_item'              => __( 'New Rule', 'b2b-sales-kit' ),
			'edit_item'             => __( 'Edit Rule', 'b2b-sales-kit' ),
			'update_item'           => __( 'Update Rule', 'b2b-sales-kit' ),
			'view_item'             => __( 'View Rule', 'b2b-sales-kit' ),
			'view_items'            => __( 'View Rules', 'b2b-sales-kit' ),
			'search_items'          => __( 'Search Rules', 'b2b-sales-kit' ),
			'not_found'             => __( 'Not found', 'b2b-sales-kit' ),
			'not_found_in_trash'    => __( 'Not found in Trash', 'b2b-sales-kit' ),
			'featured_image'        => __( 'Featured Image', 'b2b-sales-kit' ),
			'set_featured_image'    => __( 'Set featured image', 'b2b-sales-kit' ),
			'remove_featured_image' => __( 'Remove featured image', 'b2b-sales-kit' ),
			'use_featured_image'    => __( 'Use as featured image', 'b2b-sales-kit' ),
			'insert_into_item'      => __( 'Insert into rule', 'b2b-sales-kit' ),
			'uploaded_to_this_item' => __( 'Uploaded to this rule', 'b2b-sales-kit' ),
			'items_list'            => __( 'Rules list', 'b2b-sales-kit' ),
			'items_list_navigation' => __( 'Rules list navigation', 'b2b-sales-kit' ),
			'filter_items_list'     => __( 'Filter rules list', 'b2b-sales-kit' ),
		);

		$args = array(
			'label'                 => __( 'Pricing Rule', 'b2b-sales-kit' ),
			'description'           => __( 'Dynamic pricing and discount rules', 'b2b-sales-kit' ),
			'labels'                => $labels,
			'supports'              => array( 'title', 'menu_order' ),
			'hierarchical'          => false,
			'public'                => false,
			'show_ui'               => true,
			'show_in_menu'          => 'b2b-sales-kit',
			'show_in_admin_bar'     => false,
			'show_in_nav_menus'     => false,
			'can_export'            => true,
			'has_archive'           => false,
			'exclude_from_search'   => true,
			'publicly_queryable'    => false,
			'capability_type'       => 'post',
			'capabilities'          => array(
				'create_posts' => 'manage_woocommerce',
			),
			'map_meta_cap'          => true,
			'menu_position'         => 4,
		);

		$result = register_post_type( 'b2bsk_price_rule', $args );
		
		if ( is_wp_error( $result ) ) {
			error_log( 'B2B Sales Kit: Failed to register pricing rule CPT - ' . $result->get_error_message() );
		}
	}

	/**
	 * Get applicable rules for a context.
	 *
	 * @param array  $rules     Current rules array.
	 * @param string $rule_type Rule type.
	 * @param array  $context   Context data.
	 * @return array Array of applicable rules.
	 */
	public function get_applicable_rules( $rules, $rule_type, $context = array() ) {
		return $this->dynamic_pricing->get_applicable_rules_for_context( $rule_type, $context );
	}

	/**
	 * Get product price for a specific group.
	 *
	 * @param float|false $current_price Current price.
	 * @param int         $product_id    Product ID.
	 * @param int         $group_id      Group ID.
	 * @return float|false Price or false if not set.
	 */
	public function get_product_group_price( $current_price, $product_id, $group_id ) {
		return $this->dynamic_pricing->get_product_price( $product_id, 0, 1, $group_id );
	}

	/**
	 * Get the dynamic pricing engine.
	 *
	 * @return B2BSK_Dynamic_Pricing
	 */
	public function get_dynamic_pricing() {
		return $this->dynamic_pricing;
	}

	/**
	 * Get the cart rules engine.
	 *
	 * @return B2BSK_Cart_Rules
	 */
	public function get_cart_rules() {
		return $this->cart_rules;
	}

	/**
	 * Get the tiered pricing engine.
	 *
	 * @return B2BSK_Tiered_Pricing
	 */
	public function get_tiered_pricing() {
		return $this->tiered_pricing;
	}

	/**
	 * Get the admin handler.
	 *
	 * @return B2BSK_Dynamic_Rules_Admin|null
	 */
	public function get_admin() {
		return $this->admin;
	}

	/**
	 * Get the public handler.
	 *
	 * @return B2BSK_Dynamic_Rules_Public|null
	 */
	public function get_public() {
		return $this->public;
	}

	/**
	 * Clear all pricing-related caches.
	 *
	 * @param int $product_id Optional. Product ID to clear cache for.
	 * @param int $group_id   Optional. Group ID to clear cache for.
	 */
	public function clear_pricing_cache( $product_id = 0, $group_id = 0 ) {
		$this->dynamic_pricing->clear_pricing_cache( $product_id, $group_id );
	}

	/**
	 * Register this module with the module manager.
	 *
	 * @param B2BSK_Module_Manager $module_manager Module manager instance.
	 */
	public function register_with_manager( $module_manager ) {
		$module_manager->register_module( 'dynamic_rules', array(
			'name'         => 'Dynamic Pricing & Rules',
			'description'  => 'Advanced pricing rules, discounts, and cart conditions for B2B customers.',
			'class'        => get_class( $this ),
			'file'         => __FILE__,
			'version'      => $this->get_version(),
			'core'         => true,
			'dependencies' => $this->get_dependencies(),
		) );
	}

	/**
	 * Check dependencies and log any issues.
	 */
	private function check_dependencies() {
		$missing_dependencies = array();
		
		foreach ( $this->get_dependencies() as $dependency ) {
			if ( ! b2bsk()->get_core()->get_module_manager()->is_module_active( $dependency ) ) {
				$missing_dependencies[] = $dependency;
			}
		}
		
		if ( ! empty( $missing_dependencies ) ) {
			error_log( 'B2B Sales Kit Dynamic Rules: Missing dependencies: ' . implode( ', ', $missing_dependencies ) );
		}
	}

	// ==========================================
	// B2BSK_Module_Interface Implementation
	// ==========================================

	/**
	 * Get the module name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Dynamic Pricing & Rules', 'b2b-sales-kit' );
	}

	/**
	 * Get the module version.
	 *
	 * @return string
	 */
	public function get_version() {
		return '1.0.0';
	}

	/**
	 * Get module dependencies.
	 *
	 * @return array
	 */
	public function get_dependencies() {
		return array( 'groups' ); // Critical dependency on groups for targeting
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		// Create default rule types if needed
		$this->create_default_rule_types();
		
		// Flush rewrite rules for custom post type
		flush_rewrite_rules();
		
		error_log( 'B2B Sales Kit Dynamic Rules module activated' );
	}

	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		// Clear all pricing-related caches
		$this->clear_all_pricing_caches();
		
		// Flush rewrite rules
		flush_rewrite_rules();
		
		error_log( 'B2B Sales Kit Dynamic Rules module deactivated' );
	}

	/**
	 * Create default rule types.
	 */
	private function create_default_rule_types() {
		// This could create default rule configurations if needed
		// Register post type (idempotent operation, safe to call multiple times)
		$this->register_post_type();
	}

	/**
	 * Clear all pricing-related caches.
	 */
	private function clear_all_pricing_caches() {
		global $wpdb;
		
		// Clear all pricing-related transients
		$wpdb->query(
			"DELETE FROM {$wpdb->options} 
			 WHERE option_name LIKE '_transient_b2b_sales_kit_price_cache_%'
			 OR option_name LIKE '_transient_timeout_b2b_sales_kit_price_cache_%'
			 OR option_name LIKE '_transient_b2b_sales_kit_applicable_rules_%'
			 OR option_name LIKE '_transient_timeout_b2b_sales_kit_applicable_rules_%'
			 OR option_name LIKE '_transient_b2b_sales_kit_cart_rules_cache_%'
			 OR option_name LIKE '_transient_timeout_b2b_sales_kit_cart_rules_cache_%'"
		);
		
		error_log( 'B2B Sales Kit: Cleared all dynamic rules pricing caches' );
	}
}

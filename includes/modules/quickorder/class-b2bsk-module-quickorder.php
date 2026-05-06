<?php
/**
 * Quick Order Pad Module
 *
 * Handles high-performance bulk ordering functionality with a modern React interface.
 * Replaces legacy bulk order forms with virtualized product grids and secure REST API.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/QuickOrder
 */

namespace B2BSalesKit\Modules\QuickOrder;

use B2BSalesKit\Core\B2BSK_Module_Interface;

// Load settings and admin classes
require_once __DIR__ . '/class-b2bsk-quickorder-settings.php';
require_once __DIR__ . '/class-b2bsk-quickorder-admin.php';

/**
 * Quick Order Pad module class.
 */
class B2BSK_Module_QuickOrder implements B2BSK_Module_Interface {

	/**
	 * Admin interface instance.
	 *
	 * @var B2BSK_QuickOrder_Admin
	 */
	private $admin;

	/**
	 * Current admin mode status.
	 *
	 * @var bool
	 */
	private $current_admin_mode = false;

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Quick Order Pad', 'b2b-sales-kit' );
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
		return array( 'customers', 'dynamic_rules' ); // Needs customers module and dynamic rules for functionality
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		// Auto-create Quick Order Pad page for excellent out-of-the-box experience
		$this->create_quick_order_page();
		
		// Set up default settings
		$this->setup_default_settings();
		
		// Flush rewrite rules for REST API endpoints
		flush_rewrite_rules();
	}

	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		// Clean up quick order related transients
		$this->cleanup_quickorder_caches();
	}

	/**
	 * Initialize the quick order module.
	 */
	public function init() {
		// Check dependencies before full initialization
		if ( ! $this->check_dependencies() ) {
			$this->init_limited_mode();
			return;
		}
		
		$this->init_full_mode();
	}

	/**
	 * Check if dependencies are met.
	 *
	 * @return bool Whether dependencies are active.
	 */
	private function check_dependencies() {
		// For admin Create Order functionality, bypass dependency check
		if ( is_admin() && current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		
		return $this->is_module_active( 'customers' ) && $this->is_module_active( 'dynamic_rules' );
	}

	/**
	 * Initialize limited mode (without full functionality).
	 */
	private function init_limited_mode() {
		// Add admin notice about limitations
		add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
		
		// Setup basic functionality
		$this->setup_basic_functionality();
	}

	/**
	 * Initialize full mode (with all features).
	 */
	private function init_full_mode() {
		$this->setup_basic_functionality();
		$this->setup_advanced_features();
	}

	/**
	 * Display dependency notice.
	 */
	public function dependency_notice() {
		$screen = get_current_screen();
		if ( $screen && strpos( $screen->id, 'b2b-sales-kit' ) !== false ) {
			echo '<div class="notice notice-warning"><p>' . 
				 esc_html__( 'Quick Order Pad requires Customers and Dynamic Rules modules to be active for full functionality.', 'b2b-sales-kit' ) . 
				 '</p></div>';
		}
	}

	/**
	 * Setup basic functionality that works without dependencies.
	 */
	private function setup_basic_functionality() {
		$this->init_hooks();
	}

	/**
	 * Setup advanced features when dependencies are met.
	 */
	private function setup_advanced_features() {
		// Advanced features requiring groups and dynamic rules
		add_filter( 'b2bsk_quickorder_product_visibility', array( $this, 'apply_advanced_visibility' ), 10, 2 );
		add_filter( 'b2bsk_quickorder_product_pricing', array( $this, 'apply_dynamic_pricing' ), 10, 3 );
	}

	/**
	 * Check if a module is active.
	 *
	 * @param string $module_id Module ID to check.
	 * @return bool Whether the module is active.
	 */
	private function is_module_active( $module_id ) {
		if ( function_exists('b2bsk') && 
			 method_exists( b2bsk(), 'get_core' ) && 
			 method_exists( b2bsk()->get_core(), 'get_module_manager' ) ) {
			return b2bsk()->get_core()->get_module_manager()->is_module_active( $module_id );
		}
		
		// Fallback: check if specific classes exist
		$class_map = array(
			'customers' => 'B2BSK_Customers_Module',
			'dynamic_rules' => 'B2BSK_Dynamic_Rules_Module',
		);
		
		return isset( $class_map[ $module_id ] ) && class_exists( $class_map[ $module_id ] );
	}

	/**
	 * Initialize hooks and actions.
	 */
	private function init_hooks() {
		// Initialize admin interface
		if ( is_admin() ) {
			$this->admin = new B2BSK_QuickOrder_Admin();
			$this->admin->init();
		}
		
		// Register AJAX handlers as fallback for REST API
		add_action( 'wp_ajax_b2bsk_quickorder_get_products', array( $this, 'ajax_get_products' ) );
		add_action( 'wp_ajax_b2bsk_quickorder_add_to_cart', array( $this, 'ajax_add_to_cart' ) );
		
		// Shortcode registration
		add_shortcode( 'b2bsk_quick_order_pad', array( $this, 'render_shortcode' ) );
		
		// Asset enqueuing
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
		
		// REST API endpoints - Use priority 10 to ensure proper initialization
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ), 10 );
		
		// Dashboard integration
		add_action( 'b2bsk_dashboard_sidebar_actions', array( $this, 'render_bulk_order_button' ), 10 );
		
		// B2B Portal integration
		add_action( 'b2bsk_portal_quickorder_content', array( $this, 'render_quickorder_portal_content' ) );
		add_action( 'b2bsk_dashboard_widgets_sidebar', array( $this, 'render_quick_actions_widget' ), 10 );
	}

	/**
	 * Render the quick order pad shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Shortcode output.
	 */
	public function render_shortcode( $atts ) {
		// Parse shortcode attributes
		$atts = shortcode_atts( array(
			'category' => '', // Optional category slug filter
			'admin_mode' => 'false', // Admin context mode
			'group_context' => '', // Group context for admin mode
			
			// Flexible grouping configuration
			'enable_hierarchical' => 'auto', // 'yes', 'no', 'auto' (use settings)
			'available_groupings' => 'auto', // Comma-separated list or 'auto'
			'default_view_mode' => 'auto', // 'flat', 'hierarchical', 'auto' (use user preference)
			'default_grouping' => 'auto', // 'category', 'recent_orders', etc., or 'auto'
			'context' => 'frontend', // 'frontend', 'admin', 'shortcode', 'portal'
		), $atts, 'b2bsk_quick_order_pad' );

		$user_id = get_current_user_id();

		// In admin mode, skip access control for admins
		$is_admin_mode = $atts['admin_mode'] === 'true';
		$this->current_admin_mode = $is_admin_mode;
		if ( ! $is_admin_mode ) {
			// Use settings-based access control for frontend
			if ( ! B2BSK_QuickOrder_Settings::user_has_access( $user_id ) ) {
				$message = B2BSK_QuickOrder_Settings::get_setting( 'access_denied_message', 
					__( 'Quick Order Pad is available for B2B customers only.', 'b2b-sales-kit' ) );
				return '<div class="b2bsk-notice">' . esc_html( $message ) . '</div>';
			}
		} else {
			// In admin mode, check if user can manage WooCommerce
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return '<div class="b2bsk-notice">' . esc_html__( 'Access denied.', 'b2b-sales-kit' ) . '</div>';
			}
		}

		// Resolve grouping configuration based on context
		$grouping_config = $this->resolve_grouping_configuration( $atts, $user_id, $is_admin_mode );

		// Build data attributes for React app
		$data_attrs = array(
			'data-category="' . esc_attr( $atts['category'] ) . '"',
			'data-context="' . esc_attr( $atts['context'] ) . '"',
			'data-grouping-config="' . esc_attr( json_encode( $grouping_config ) ) . '"',
		);
		
		if ( $is_admin_mode ) {
			$data_attrs[] = 'data-admin-mode="true"';
			if ( ! empty( $atts['group_context'] ) ) {
				$data_attrs[] = 'data-group-context="' . esc_attr( $atts['group_context'] ) . '"';
			}
		}

		// Ensure assets are loaded when shortcode is rendered
		$this->enqueue_frontend_assets();
		
		// This is the mounting point for our React app
		return '<div id="b2bsk-quick-order-root" ' . implode( ' ', $data_attrs ) . '></div>';
	}

	/**
	 * Resolve grouping configuration based on context and attributes.
	 *
	 * @param array $atts Shortcode attributes.
	 * @param int $user_id Current user ID.
	 * @param bool $is_admin_mode Whether in admin mode.
	 * @return array Resolved grouping configuration.
	 */
	private function resolve_grouping_configuration( $atts, $user_id, $is_admin_mode ) {
		$context = $atts['context'];
		
		// Define available grouping options by context
		$context_groupings = array(
			'frontend' => array( 'category', 'popular_products' ),
			'admin' => array( 'category', 'recent_orders', 'purchase_lists', 'popular_products' ),
			'shortcode' => array( 'category', 'popular_products' ),
			'portal' => array( 'category', 'recent_orders', 'popular_products' ),
		);
		
		// Resolve hierarchical view enabled
		$hierarchical_enabled = $this->resolve_boolean_setting( 
			$atts['enable_hierarchical'], 
			'enable_hierarchical_view' 
		);
		
		// Resolve available groupings
		$available_groupings = $this->resolve_available_groupings( 
			$atts['available_groupings'], 
			$context, 
			$context_groupings, 
			$user_id, 
			$is_admin_mode 
		);
		
		// Resolve default view mode
		$default_view_mode = $this->resolve_default_view_mode( 
			$atts['default_view_mode'], 
			$user_id, 
			$hierarchical_enabled 
		);
		
		// Resolve default grouping
		$default_grouping = $this->resolve_default_grouping( 
			$atts['default_grouping'], 
			$available_groupings, 
			$user_id 
		);
		
		return array(
			'hierarchical_enabled' => $hierarchical_enabled,
			'available_groupings' => $available_groupings,
			'default_view_mode' => $default_view_mode,
			'default_grouping' => $default_grouping,
			'context' => $context,
			'can_save_preferences' => B2BSK_QuickOrder_Settings::get_setting( 'allow_user_view_preferences' ) === 'yes',
		);
	}

	/**
	 * Resolve boolean setting from attribute or settings.
	 *
	 * @param string $attribute_value Attribute value.
	 * @param string $setting_key Setting key.
	 * @return bool Resolved boolean value.
	 */
	private function resolve_boolean_setting( $attribute_value, $setting_key ) {
		if ( $attribute_value === 'yes' ) {
			return true;
		} elseif ( $attribute_value === 'no' ) {
			return false;
		} else {
			// 'auto' - use settings
			return B2BSK_QuickOrder_Settings::get_setting( $setting_key ) === 'yes';
		}
	}

	/**
	 * Resolve available groupings for the current context.
	 *
	 * @param string $attribute_value Attribute value.
	 * @param string $context Context.
	 * @param array $context_groupings Default groupings by context.
	 * @param int $user_id User ID.
	 * @param bool $is_admin_mode Whether in admin mode.
	 * @return array Available groupings.
	 */
	private function resolve_available_groupings( $attribute_value, $context, $context_groupings, $user_id, $is_admin_mode ) {
		if ( $attribute_value !== 'auto' ) {
			// Parse comma-separated list
			$groupings = array_map( 'trim', explode( ',', $attribute_value ) );
			return array_filter( $groupings );
		}
		
		// Auto-resolve based on context and user capabilities
		$base_groupings = isset( $context_groupings[ $context ] ) ? $context_groupings[ $context ] : array( 'category' );
		
		// Add user-specific groupings based on capabilities and data availability
		$available = array();
		
		foreach ( $base_groupings as $grouping ) {
			switch ( $grouping ) {
				case 'category':
					$available[] = $grouping;
					break;
					
				case 'recent_orders':
					// Only show if user has orders
					if ( $this->user_has_orders( $user_id ) ) {
						$available[] = $grouping;
					}
					break;
					
				case 'purchase_lists':
					// Only show in admin mode or if user has purchase lists
					if ( $is_admin_mode || $this->user_has_purchase_lists( $user_id ) ) {
						$available[] = $grouping;
					}
					break;
					
				case 'popular_products':
					// Only show if user has purchase history for popularity analysis
					if ( $this->user_has_popular_products_data( $user_id ) ) {
						$available[] = $grouping;
					}
					break;
					
				default:
					// Allow custom groupings via filter
					if ( apply_filters( 'b2bsk_quickorder_grouping_available', false, $grouping, $user_id, $context ) ) {
						$available[] = $grouping;
					}
					break;
			}
		}
		
		return $available;
	}

	/**
	 * Resolve default view mode.
	 *
	 * @param string $attribute_value Attribute value.
	 * @param int $user_id User ID.
	 * @param bool $hierarchical_enabled Whether hierarchical view is enabled.
	 * @return string Default view mode.
	 */
	private function resolve_default_view_mode( $attribute_value, $user_id, $hierarchical_enabled ) {
		if ( ! $hierarchical_enabled ) {
			return 'flat';
		}
		
		if ( in_array( $attribute_value, array( 'flat', 'hierarchical' ) ) ) {
			return $attribute_value;
		}
		
		// 'auto' - use user preference or settings
		return B2BSK_QuickOrder_Settings::get_user_view_mode( $user_id );
	}

	/**
	 * Resolve default grouping method.
	 *
	 * @param string $attribute_value Attribute value.
	 * @param array $available_groupings Available groupings.
	 * @param int $user_id User ID.
	 * @return string Default grouping method.
	 */
	private function resolve_default_grouping( $attribute_value, $available_groupings, $user_id ) {
		if ( in_array( $attribute_value, $available_groupings ) ) {
			return $attribute_value;
		}
		
		// 'auto' - use user preference or first available
		$user_preference = B2BSK_QuickOrder_Settings::get_user_hierarchy_type( $user_id );
		if ( in_array( $user_preference, $available_groupings ) ) {
			return $user_preference;
		}
		
		return ! empty( $available_groupings ) ? $available_groupings[0] : 'category';
	}

	/**
	 * Check if user has orders.
	 *
	 * @param int $user_id User ID.
	 * @return bool Whether user has orders.
	 */
	private function user_has_orders( $user_id ) {
		$orders = wc_get_orders( array(
			'customer_id' => $user_id,
			'limit' => 1,
			'status' => array( 'completed', 'processing' ),
		) );
		
		return ! empty( $orders );
	}

	/**
	 * Check if user has purchase lists.
	 *
	 * @param int $user_id User ID.
	 * @return bool Whether user has purchase lists.
	 */
	private function user_has_purchase_lists( $user_id ) {
		// This will depend on your purchase lists implementation
		// For now, assume it exists and return true
		// TODO: Implement actual check based on purchase lists module
		return apply_filters( 'b2bsk_quickorder_user_has_purchase_lists', true, $user_id );
	}

	/**
	 * Check if user has popular products data.
	 *
	 * @param int $user_id User ID.
	 * @return bool Whether popular products data is available for this user.
	 */
	private function user_has_popular_products_data( $user_id ) {
		$popular_type = B2BSK_QuickOrder_Settings::get_setting( 'popular_products_type', 'store_wide' );
		
		// Store-wide popular products are always available if there are any completed orders in the system
		if ( $popular_type === 'store_wide' ) {
			$transient_key = 'b2b_sales_kit_store_popular_check';
			$has_data = get_transient( $transient_key );
			
			if ( false === $has_data ) {
				$orders = wc_get_orders( array(
					'limit' => 1,
					'status' => array( 'completed' ),
				) );
				
				$has_data = ! empty( $orders ) ? 'yes' : 'no';
				set_transient( $transient_key, $has_data, DAY_IN_SECONDS );
			}
			
			return $has_data === 'yes';
		}
		
		// For user-specific or hybrid, check user's order history
		$min_orders = B2BSK_QuickOrder_Settings::get_setting( 'popular_products_min_orders', 3 );
		$transient_key = 'b2b_sales_kit_user_popular_check_' . $user_id;
		$has_data = get_transient( $transient_key );
		
		if ( false === $has_data ) {
			$orders = wc_get_orders( array(
				'customer_id' => $user_id,
				'limit' => $min_orders,
				'status' => array( 'completed' ),
			) );
			
			$user_has_data = count( $orders ) >= $min_orders;
			
			// For hybrid mode, fallback to store-wide if user doesn't have enough data
			if ( ! $user_has_data && $popular_type === 'hybrid' ) {
				$user_has_data = $this->store_has_popular_products_data();
			}
			
			$has_data = $user_has_data ? 'yes' : 'no';
			set_transient( $transient_key, $has_data, 4 * HOUR_IN_SECONDS );
		}
		
		return $has_data === 'yes';
	}
	
	/**
	 * Check if store has popular products data.
	 *
	 * @return bool Whether store has completed orders for popular products analysis.
	 */
	private function store_has_popular_products_data() {
		$transient_key = 'b2b_sales_kit_store_popular_check';
		$has_data = get_transient( $transient_key );
		
		if ( false === $has_data ) {
			$orders = wc_get_orders( array(
				'limit' => 1,
				'status' => array( 'completed' ),
			) );
			
			$has_data = ! empty( $orders ) ? 'yes' : 'no';
			set_transient( $transient_key, $has_data, DAY_IN_SECONDS );
		}
		
		return $has_data === 'yes';
	}

	/**
	 * Maybe enqueue frontend assets based on shortcode detection.
	 */
	public function maybe_enqueue_assets() {
		// Only load assets on pages that have our shortcode
		if ( ! $this->page_has_shortcode() ) {
			return;
		}

		// Avoid exposing Quick Order runtime data/nonces to users who cannot use the feature.
		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) && ! B2BSK_QuickOrder_Settings::user_has_access( get_current_user_id() ) ) {
			return;
		}
		
		$this->enqueue_frontend_assets();
	}

	/**
	 * Enqueue frontend assets for the React app.
	 */
	public function enqueue_frontend_assets() {
		// Prevent double-loading
		static $assets_loaded = false;
		if ( $assets_loaded ) {
			return;
		}
		$assets_loaded = true;

		// Build asset paths
		$asset_path = 'includes/modules/quickorder/assets/dist/';
		$asset_php_file = B2B_SALES_KIT_DIR . $asset_path . 'index.asset.php';

		// Use WordPress scripts asset system (index.asset.php)
		$asset_data = array(
			'dependencies' => array( 'wp-element', 'wp-i18n' ),
			'version' => B2B_SALES_KIT_VERSION,
		);

		if ( file_exists( $asset_php_file ) ) {
			$asset_data = require $asset_php_file;
		}

		// Enqueue the compiled CSS (try main.css first, fallback to index.css)
		$css_file = B2B_SALES_KIT_DIR . $asset_path . 'main.css';
		$css_url = B2B_SALES_KIT_URL . $asset_path . 'main.css';
		
		if ( ! file_exists( $css_file ) ) {
			$css_file = B2B_SALES_KIT_DIR . $asset_path . 'index.css';
			$css_url = B2B_SALES_KIT_URL . $asset_path . 'index.css';
		}
		
		if ( file_exists( $css_file ) ) {
			wp_enqueue_style(
				'b2bsk-quickorder-style',
				$css_url,
				array(),
				$asset_data['version']
			);
		}
		
		// Enqueue the compiled JS (index.js from new build system)
		$js_file = B2B_SALES_KIT_DIR . $asset_path . 'index.js';
		if ( file_exists( $js_file ) ) {
			// Add LiveOrder.js as dependency if on B2B Portal
			$deps = $asset_data['dependencies'];
			if ( is_account_page() && is_wc_endpoint_url( 'b2b-dashboard' ) ) {
				// Ensure LiveOrder.js is loaded for portal integration
				wp_enqueue_script(
					'b2bsk-liveorder',
					B2B_SALES_KIT_URL . 'assets/js/modules/LiveOrder.js',
					array(),
					'1.0.0',
					true
				);
				$deps[] = 'b2bsk-liveorder';
			}
			
			wp_enqueue_script(
				'b2bsk-quickorder-script',
				B2B_SALES_KIT_URL . $asset_path . 'index.js',
				$deps, // Use modified dependencies
				$asset_data['version'],
				true // Load in footer
			);

			// Securely pass data from PHP to our React app
			wp_localize_script(
				'b2bsk-quickorder-script',
				'b2bsk_quick_order_data',
				array(
					'api_url' => rest_url( 'b2b-sales-kit/v1/quick-order/' ),
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'wp_rest' ), // Critical for security
					'unified_nonce' => wp_create_nonce( 'b2bsk_ordering_suite_nonce' ), // For unified AJAX endpoint
					'currency_symbol' => get_woocommerce_currency_symbol(),
					'currency_format' => array(
						'symbol' => get_woocommerce_currency_symbol(),
						'decimal_sep' => wc_get_price_decimal_separator(),
						'thousand_sep' => wc_get_price_thousand_separator(),
						'decimals' => wc_get_price_decimals(),
						'format' => get_woocommerce_price_format(),
					),
					'settings' => array(
						'products_per_page' => B2BSK_QuickOrder_Settings::get_setting( 'products_per_page', 20 ),
						'show_sku_column' => B2BSK_QuickOrder_Settings::get_setting( 'show_sku_column' ) === 'yes',
						'show_stock_status' => B2BSK_QuickOrder_Settings::get_setting( 'show_stock_status' ) === 'yes',
						'show_product_images' => B2BSK_QuickOrder_Settings::get_setting( 'show_product_images' ) === 'yes',
						'enable_search' => B2BSK_QuickOrder_Settings::get_setting( 'enable_search' ) === 'yes',
						'enable_category_filter' => B2BSK_QuickOrder_Settings::get_setting( 'enable_category_filter' ) === 'yes',
						'auto_redirect_to_cart' => B2BSK_QuickOrder_Settings::get_setting( 'auto_redirect_to_cart' ) === 'yes',
						'redirect_delay_seconds' => B2BSK_QuickOrder_Settings::get_setting( 'redirect_delay_seconds', 2 ),
						'show_success_message' => B2BSK_QuickOrder_Settings::get_setting( 'show_success_message' ) === 'yes',
						'enable_quick_action_buttons' => B2BSK_QuickOrder_Settings::get_setting( 'enable_quick_action_buttons' ) === 'yes',
						'quick_action_buttons' => B2BSK_QuickOrder_Settings::get_quick_action_buttons(),
						'max_quantity_per_item' => B2BSK_QuickOrder_Settings::get_setting( 'max_quantity_per_item', 999 ),
						'enable_order_persistence' => B2BSK_QuickOrder_Settings::get_setting( 'enable_order_persistence' ) === 'yes',
						'admin_mode' => $this->get_admin_mode_from_context(),
					),
					'user_preferences' => array(
						'view_mode' => B2BSK_QuickOrder_Settings::get_user_view_mode(),
						'hierarchy_type' => B2BSK_QuickOrder_Settings::get_user_hierarchy_type(),
					),
					'strings' => array(
						'search_placeholder' => __( 'Search products...', 'b2b-sales-kit' ),
						'add_to_cart' => __( 'Add to Cart', 'b2b-sales-kit' ),
						'quantity' => __( 'Quantity', 'b2b-sales-kit' ),
						'price' => __( 'Price', 'b2b-sales-kit' ),
						'total' => __( 'Total', 'b2b-sales-kit' ),
						'loading' => __( 'Loading...', 'b2b-sales-kit' ),
						'error' => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
						'no_products' => __( 'No products found.', 'b2b-sales-kit' ),
						'cart_updated' => __( 'Cart updated successfully!', 'b2b-sales-kit' ),
					),
				)
			);
		}
	}


	/**
	 * Check if current page has our shortcode.
	 *
	 * @return bool Whether page has shortcode.
	 */
	private function page_has_shortcode() {
		global $post;
		
		// Check main post content
		if ( is_a( $post, 'WP_Post' ) ) {
			if ( has_shortcode( $post->post_content, 'b2bsk_quick_order_pad' ) ) {
				return true;
			}
		}
		
		// Check for Quick Order page ID from settings
		$quickorder_page_id = get_option( 'b2b_sales_kit_quickorder_page_id' );
		if ( $quickorder_page_id && is_page( $quickorder_page_id ) ) {
			return true;
		}
		
		// Check URL parameters that might indicate shortcode usage
		if ( isset( $_GET['quick-order'] ) ) {
			return true;
		}
		
		// For early hook timing issues, be more permissive on specific pages
		if ( is_page() || is_singular() ) {
			// Check if this might be a B2B related page
			$post_id = get_queried_object_id();
			if ( $post_id ) {
				$content = get_post_field( 'post_content', $post_id );
				if ( $content && has_shortcode( $content, 'b2bsk_quick_order_pad' ) ) {
					return true;
				}
			}
		}
		
		return false;
	}

	/**
	 * Register REST API routes.
	 */
	public function register_rest_routes() {
		// Product query endpoint - Support both POST and GET
		register_rest_route( 'b2b-sales-kit/v1', '/quick-order/products', array(
			array(
				'methods' => 'POST',
				'callback' => array( $this, 'handle_products_query' ),
				'permission_callback' => array( $this, 'check_api_permission' ),
			),
			array(
				'methods' => 'GET',
				'callback' => array( $this, 'handle_products_query' ),
				'permission_callback' => array( $this, 'check_api_permission' ),
			),
		) );

		// Cart handoff endpoint
		register_rest_route( 'b2b-sales-kit/v1', '/quick-order/add-to-cart', array(
			'methods' => 'POST',
			'callback' => array( $this, 'handle_add_to_cart' ),
			'permission_callback' => array( $this, 'check_api_permission' ),
		) );
		
		// Test endpoint for hierarchical functionality
		register_rest_route( 'b2b-sales-kit/v1', '/quick-order/test-hierarchy', array(
			'methods' => 'GET',
			'callback' => array( $this, 'test_hierarchical_functionality' ),
			'permission_callback' => array( $this, 'check_api_permission' ),
		) );
		
	}

	/**
	 * Test hierarchical functionality with current user context.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response Response object.
	 */
	public function test_hierarchical_functionality( \WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$user = wp_get_current_user();
		
		// Test user preferences
		$view_mode = B2BSK_QuickOrder_Settings::get_user_view_mode( $user_id );
		$hierarchy_type = B2BSK_QuickOrder_Settings::get_user_hierarchy_type( $user_id );
		
		// Test role-based access
		$has_access = B2BSK_QuickOrder_Settings::user_has_access( $user_id );
		
		// Test settings
		$hierarchical_enabled = B2BSK_QuickOrder_Settings::get_setting( 'enable_hierarchical_view' ) === 'yes';
		$user_prefs_enabled = B2BSK_QuickOrder_Settings::get_setting( 'allow_user_view_preferences' ) === 'yes';
		
		return new \WP_REST_Response( array(
			'status' => 'success',
			'user_context' => array(
				'user_id' => $user_id,
				'username' => $user->user_login,
				'roles' => $user->roles,
				'has_quickorder_access' => $has_access,
			),
			'preferences' => array(
				'view_mode' => $view_mode,
				'hierarchy_type' => $hierarchy_type,
			),
			'settings' => array(
				'hierarchical_view_enabled' => $hierarchical_enabled,
				'user_preferences_enabled' => $user_prefs_enabled,
				'default_view_mode' => B2BSK_QuickOrder_Settings::get_setting( 'default_view_mode' ),
				'default_hierarchy_type' => B2BSK_QuickOrder_Settings::get_setting( 'default_hierarchy_type' ),
			),
			'hierarchy_test' => array(
				'category_grouping' => 'Available',
				'recent_orders_grouping' => 'Available',
				'custom_grouping_filter' => 'Available via b2bsk_quickorder_custom_hierarchy filter',
			),
		), 200 );
	}

	/**
	 * Check API permissions.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return bool|\WP_Error Whether user has permission or error.
	 */
	public function check_api_permission( $request ) {
		// Debug logging
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		}
		
		// If user is not logged in at all, return descriptive error
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 
				'rest_forbidden', 
				__( 'You must be logged in to access the Quick Order Pad.', 'b2b-sales-kit' ), 
				array( 'status' => 403 ) 
			);
		}
		
		// For admin users with manage_woocommerce capability, always allow access
		// This enables the admin Create Order interface to work
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		
		// For other users, use settings-based access control
		$has_access = B2BSK_QuickOrder_Settings::user_has_access();
		
		if ( ! $has_access ) {
			return new \WP_Error( 
				'rest_forbidden', 
				__( 'You do not have permission to access the Quick Order Pad.', 'b2b-sales-kit' ), 
				array( 'status' => 403 ) 
			);
		}
		
		return true;
	}
	

	/**
	 * Handle product query API request.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response Response object.
	 */
	public function handle_products_query( \WP_REST_Request $request ) {
		// Security & User Context
		$user_id = get_current_user_id();

		// Get parameters from either JSON body (POST) or query params (GET)
		if ( $request->get_method() === 'POST' ) {
			$params = $request->get_json_params();
			// Fallback to regular params if JSON is empty
			if ( empty( $params ) ) {
				$params = $request->get_params();
			}
			// Additional fallback: try to parse raw body if still empty
			if ( empty( $params ) || ! isset( $params['view_mode'] ) ) {
				$raw_body = $request->get_body();
				if ( ! empty( $raw_body ) ) {
					$decoded = json_decode( $raw_body, true );
					if ( is_array( $decoded ) && ! empty( $decoded ) ) {
						$params = $decoded;
					}
				}
			}
		} else {
			$params = $request->get_query_params();
		}
		
		// Sanitize incoming parameters
		$search_term = isset( $params['search'] ) ? sanitize_text_field( $params['search'] ) : '';
		$category = isset( $params['category'] ) ? sanitize_text_field( $params['category'] ) : '';
		$page = isset( $params['page'] ) ? absint( $params['page'] ) : 1;
		$per_page = isset( $params['per_page'] ) ? absint( $params['per_page'] ) : 
					B2BSK_QuickOrder_Settings::get_setting( 'products_per_page', 20 );
		
		// Handle customer_id for admin context
		$customer_id = isset( $params['customer_id'] ) ? absint( $params['customer_id'] ) : 0;
		
		// Hierarchical view parameters
		$view_mode = isset( $params['view_mode'] ) ? sanitize_text_field( $params['view_mode'] ) : 'flat';
		$hierarchy_type = isset( $params['hierarchy_type'] ) ? sanitize_text_field( $params['hierarchy_type'] ) : 'category';
		
		
		// Multi-layered security check for admin acting on behalf of customer
		if ( $customer_id > 0 ) {
			// 1. Capability check - allow manage_woocommerce users (admins/shop managers) or specific capability
			if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'b2bsk_create_orders_for_customers' ) ) {
				return new \WP_REST_Response( array(
					'error' => __( 'You do not have permission to create orders for customers.', 'b2b-sales-kit' )
				), 403 );
			}
			
			// 2. Authorization check - can this admin edit this specific user?
			if ( ! current_user_can( 'edit_user', $customer_id ) ) {
				return new \WP_REST_Response( array(
					'error' => __( 'You do not have permission to create orders for this customer.', 'b2b-sales-kit' )
				), 403 );
			}
			
			// 3. Safeguard - prevent actions on high-privilege users (unless current user has manage_woocommerce)
			$customer = get_userdata( $customer_id );
			if ( $customer && ( user_can( $customer, 'administrator' ) || user_can( $customer, 'shop_manager' ) ) ) {
				// Only block if current user doesn't have manage_woocommerce capability
				if ( ! current_user_can( 'manage_woocommerce' ) ) {
					return new \WP_REST_Response( array(
						'error' => __( 'Cannot create orders for administrators or shop managers.', 'b2b-sales-kit' )
					), 403 );
				}
			}
			
			// Use customer_id for pricing and visibility checks
			$user_id = $customer_id;
		}
		
		// Limit per_page to prevent abuse (use max from settings)
		$max_per_page = B2BSK_QuickOrder_Settings::get_setting( 'products_per_page', 20 );
		$per_page = min( $per_page, max( $max_per_page, 50 ) );

		// Build the product query based on hierarchy type
		$query_args = array(
			'post_type' => 'product',
			'post_status' => 'publish',
			'posts_per_page' => $per_page,
			'paged' => $page,
		);

		// For non-category hierarchy types, we need to get specific product IDs first
		$specific_product_ids = array();
		
		if ( $hierarchy_type === 'recent_orders' ) {
			// Get product IDs from user's recent orders
			$recent_orders = wc_get_orders( array(
				'customer_id' => $user_id,
				'limit' => 50, // Get more orders to have enough products
				'status' => array( 'completed', 'processing' ),
				'orderby' => 'date',
				'order' => 'DESC',
			) );
			
			if ( ! empty( $recent_orders ) ) {
				$ordered_product_ids = array();
				foreach ( $recent_orders as $order ) {
					foreach ( $order->get_items() as $item ) {
						$ordered_product_ids[] = $item->get_product_id();
					}
				}
				$specific_product_ids = array_unique( $ordered_product_ids );
			}
		} elseif ( $hierarchy_type === 'purchase_lists' ) {
			// Get product IDs from user's purchase lists
			$purchase_lists = get_posts( array(
				'post_type' => 'b2bsk_plist',
				'post_status' => 'publish',
				'author' => $user_id,
				'posts_per_page' => -1,
			) );
			
			if ( ! empty( $purchase_lists ) ) {
				$list_product_ids = array();
				foreach ( $purchase_lists as $list ) {
					$items = get_post_meta( $list->ID, '_b2bsk_list_items', true );
					if ( is_array( $items ) ) {
						foreach ( $items as $item ) {
							if ( isset( $item['product_id'] ) ) {
								$list_product_ids[] = $item['product_id'];
							}
						}
					}
				}
				$specific_product_ids = array_unique( $list_product_ids );
			}
		}

		// Handle empty states for hierarchy types that require specific data
		if ( in_array( $hierarchy_type, array( 'recent_orders', 'purchase_lists' ) ) && empty( $specific_product_ids ) ) {
			// Return empty state response immediately instead of showing full catalog
			$empty_response = $this->create_empty_state_response( $hierarchy_type, $view_mode );
			
			// Cache the empty response briefly to avoid repeated queries
			$cache_duration = B2BSK_QuickOrder_Settings::get_setting( 'cache_duration_minutes', 5 ) * MINUTE_IN_SECONDS;
			$empty_cache_key = 'b2bsk_quickorder_empty_' . $hierarchy_type . '_' . md5( $user_id . $customer_id );
			set_transient( $empty_cache_key, $empty_response, $cache_duration );
			
			return new \WP_REST_Response( $empty_response, 200 );
		}

		// If we have specific product IDs, restrict query to those
		if ( ! empty( $specific_product_ids ) ) {
			$query_args['post__in'] = $specific_product_ids;
			$query_args['orderby'] = 'post__in'; // Maintain order from recent orders
		}

		// Don't restrict by product type - handle all WooCommerce product types
		// This allows simple, variable, grouped, and other product types
		// Individual product filtering will happen when we create WC_Product objects

		// Add search term if enabled
		if ( ! empty( $search_term ) && B2BSK_QuickOrder_Settings::get_setting( 'enable_search' ) === 'yes' ) {
			$query_args['s'] = $search_term;
		}

		// Add category filter if enabled and specified
		if ( ! empty( $category ) && B2BSK_QuickOrder_Settings::get_setting( 'enable_category_filter' ) === 'yes' ) {
			$query_args['tax_query'] = array(
				array(
					'taxonomy' => 'product_cat',
					'field' => 'slug',
					'terms' => $category,
				),
			);
		}

		// Check cache first for performance
		$cache_duration = B2BSK_QuickOrder_Settings::get_setting( 'cache_duration_minutes', 5 ) * MINUTE_IN_SECONDS;
		$cache_key = 'b2bsk_quickorder_products_' . md5( serialize( $query_args ) . $user_id . $customer_id . $view_mode . $hierarchy_type );
		$cached_data = get_transient( $cache_key );
		
		if ( false !== $cached_data ) {
			return new \WP_REST_Response( $cached_data, 200 );
		}

		// Execute the query first, then filter by visibility
		$product_query = new \WP_Query( $query_args );
		
		// Filter products by visibility if B2B Sales Kit helper is available
		$filtered_posts = array();
		if ( function_exists('b2bsk') && method_exists( b2bsk()->get_core(), 'get_helper' ) ) {
			// Admin mode with enhanced visibility - more permissive than normal B2B rules but still secure
			if ( $customer_id > 0 && current_user_can( 'manage_woocommerce' ) ) {
				foreach ( $product_query->posts as $post ) {
					$product = wc_get_product( $post->ID );
					
					// Basic security checks - admin can order most products except:
					// 1. Products that are not published
					// 2. Products that are not purchasable
					// 3. Products with specific admin restrictions (if any exist)
					if ( $product && 
						 $product->get_status() === 'publish' && 
						 $product->is_purchasable() ) {
						
						// Allow filtering by other plugins/custom rules if needed
						$admin_can_order = apply_filters( 'b2bsk_admin_can_order_product_for_customer', true, $post->ID, $customer_id );
						
						if ( $admin_can_order ) {
							$filtered_posts[] = $post;
						}
					}
				}
			} else {
				// Normal B2B visibility filtering for regular users
				foreach ( $product_query->posts as $post ) {
					$is_visible = b2bsk()->get_core()->get_helper()->is_product_visible_to_user( $post->ID, $user_id );
					if ( $is_visible ) {
						$filtered_posts[] = $post;
					}
				}
			}
		} else {
			// No B2B Sales Kit helper available, use all products
			$filtered_posts = $product_query->posts;
		}
		
		
		// Update the query with filtered posts
		$product_query->posts = $filtered_posts;
		$product_query->post_count = count( $filtered_posts );

		// Format the response with correct pricing
		$products_data = array();
		$found_posts = $product_query->found_posts;


		foreach ( $product_query->posts as $post ) {
			$product = wc_get_product( $post->ID );
			if ( ! $product ) {
				continue;
			}
			
			// Filter by allowed product types from settings
			$allowed_types = B2BSK_QuickOrder_Settings::get_setting( 'allowed_product_types', array( 'simple' ) );
			if ( ! in_array( $product->get_type(), $allowed_types ) ) {
				continue;
			}
			
			// Skip variable products until proper variation selection is implemented
			if ( $product->get_type() === 'variable' ) {
				continue;
			}
			
			// Skip products that aren't purchasable
			if ( ! $product->is_purchasable() ) {
				continue;
			}

			// CRITICAL: Get the user-specific price using B2B Sales Kit's pricing engine.
			// We achieve this by switching the user context and letting WooCommerce's
			// pricing hooks (which B2B Sales Kit uses) apply the correct price.
			$original_user_id = get_current_user_id();
			$price = 0; // Initialize price
			$target_user_id = ( $customer_id > 0 ) ? $customer_id : $original_user_id;

			// Temporarily switch user context if needed
			if ( $target_user_id !== $original_user_id ) {
				wp_set_current_user( $target_user_id );
			}

			// Get a fresh product instance to ensure we don't use a cached price.
			// This will trigger the 'woocommerce_product_get_price' filter under the correct user context.
			$contextual_product = wc_get_product( $product->get_id() );
			if ( $contextual_product ) {
				$price = $contextual_product->get_price();
			}

			// Restore original user context if we switched it
			if ( $target_user_id !== $original_user_id ) {
				wp_set_current_user( $original_user_id );
			}

			// Fallback to the original product's price if something went wrong
			if ( ! $price || $price <= 0 ) {
				$price = $product->get_price();
			}

			// Apply filters for extensibility
			$price = apply_filters( 'b2bsk_quickorder_product_pricing', $price, $product->get_id(), $user_id );

			// Get proper price HTML display with customer context
			if ( $customer_id > 0 && $customer_id !== $original_user_id ) {
				// Temporarily switch user context for price HTML generation
				wp_set_current_user( $customer_id );
				$price_html = $product->get_price_html();
				wp_set_current_user( $original_user_id );
			} else {
				$price_html = $product->get_price_html();
			}
			
			if ( empty( $price_html ) && $price > 0 ) {
				$price_html = wc_price( $price );
			}

			$product_data = array(
				'id' => $product->get_id(),
				'name' => $product->get_name(),
				'sku' => $product->get_sku(),
				'price' => floatval( $price ),
				'price_html' => $price_html,
				'stock_status' => $product->get_stock_status(),
				'stock_quantity' => $product->get_stock_quantity(),
				'image_url' => wp_get_attachment_image_url( get_post_thumbnail_id( $product->get_id() ), 'woocommerce_thumbnail' ),
				'type' => $product->get_type(),
			);
			
			// Add pricing metadata for admin context only with enhanced security checks
			if ( $this->is_authorized_for_customer_pricing( $customer_id ) ) {
				$product_data['pricing_info'] = $this->get_product_pricing_metadata( $product, $customer_id, $price );
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( 'B2B Sales Kit: Adding pricing_info for product ' . $product->get_id() . ': ' . print_r( $product_data['pricing_info'], true ) );
				}
			} else {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( 'B2B Sales Kit: Not authorized for customer pricing. Customer ID: ' . $customer_id . ', User ID: ' . get_current_user_id() );
				}
			}
			
			$products_data[] = $product_data;
		}

		

		// Format response based on view mode - this is the key decision point
		if ( $view_mode === 'hierarchical' ) {
			// Use hierarchical response when hierarchical view is requested
			$response_data = $this->format_hierarchical_response( $products_data, $hierarchy_type, $user_id, $page, $product_query );
		} else {
			// Default flat response for flat view
			$response_data = array(
				'view_mode' => 'flat',
				'products' => $products_data,
				'total_products' => intval( $product_query->found_posts ),
				'current_page' => $page,
				'total_pages' => $product_query->max_num_pages,
			);
		}

		// Cache for configured duration
		set_transient( $cache_key, $response_data, $cache_duration );

		return new \WP_REST_Response( $response_data, 200 );
	}

	/**
	 * Format products into hierarchical response structure.
	 *
	 * @param array $products_data Array of product data.
	 * @param string $hierarchy_type Type of hierarchy (category, recent_orders, custom).
	 * @param int $user_id User ID for context.
	 * @param int $page Current page.
	 * @param \WP_Query $product_query Original query object.
	 * @return array Hierarchical response data.
	 */
	private function format_hierarchical_response( $products_data, $hierarchy_type, $user_id, $page, $product_query ) {
		
		$groups = array();
		
		switch ( $hierarchy_type ) {
			case 'category':
				$groups = $this->group_products_by_category( $products_data );
				break;
				
			case 'recent_orders':
				$groups = $this->group_products_by_recent_orders( $products_data, $user_id );
				break;
				
			case 'purchase_lists':
				$groups = $this->group_products_by_purchase_lists( $products_data, $user_id );
				break;
				
			case 'popular_products':
				$groups = $this->group_products_by_popular_products( $products_data, $user_id );
				break;
				
			case 'custom':
				$groups = apply_filters( 'b2bsk_quickorder_custom_hierarchy', array(), $products_data, $user_id );
				break;
				
			default:
				// Fallback to category grouping
				$groups = $this->group_products_by_category( $products_data );
				break;
		}
		
		// Get available groupings for this user
		$available_groupings = $this->get_available_groupings( $user_id, 'admin' );

		return array(
			'view_mode' => 'hierarchical',
			'hierarchy_type' => $hierarchy_type,
			'groups' => $groups,
			'total_groups' => count( $groups ),
			'total_products' => intval( $product_query->found_posts ),
			'current_page' => $page,
			'total_pages' => $product_query->max_num_pages,
			'available_groupings' => $available_groupings,
		);
	}

	/**
	 * Get available groupings for a user based on context.
	 *
	 * @param int $user_id User ID.
	 * @param string $context Context (admin, frontend, etc.).
	 * @return array Array of available grouping types.
	 */
	private function get_available_groupings( $user_id, $context = 'frontend' ) {
		// Default groupings that are always available
		$available_groupings = array( 'category' );
		
		// Check for recent orders
		$recent_orders = wc_get_orders( array(
			'customer_id' => $user_id,
			'limit' => 1,
			'status' => array( 'completed', 'processing' ),
		) );
		
		if ( ! empty( $recent_orders ) ) {
			$available_groupings[] = 'recent_orders';
		}
		
		// Check for purchase lists
		$purchase_lists = get_posts( array(
			'post_type' => 'b2bsk_plist',
			'post_status' => 'publish',
			'author' => $user_id,
			'posts_per_page' => 1,
		) );
		
		if ( ! empty( $purchase_lists ) ) {
			$available_groupings[] = 'purchase_lists';
		}
		
		// Allow filtering based on context and user
		$available_groupings = apply_filters( 'b2bsk_quickorder_available_groupings', $available_groupings, $user_id, $context );
		
		return $available_groupings;
	}

	/**
	 * Group products by their categories.
	 *
	 * @param array $products_data Array of product data.
	 * @return array Grouped products by category.
	 */
	private function group_products_by_category( $products_data ) {
		
		$groups = array();
		$uncategorized_products = array();
		
		foreach ( $products_data as $product_data ) {
			$product_id = $product_data['id'];
			$categories = wp_get_post_terms( $product_id, 'product_cat' );
			
			if ( ! empty( $categories ) && ! is_wp_error( $categories ) ) {
				// Use the first category for grouping
				$category = $categories[0];
				$category_id = 'category_' . $category->term_id;
				
				if ( ! isset( $groups[ $category_id ] ) ) {
					$groups[ $category_id ] = array(
						'id' => $category_id,
						'name' => $category->name,
						'type' => 'category',
						'meta' => array(
							'category_id' => $category->term_id,
							'category_slug' => $category->slug,
						),
						'products' => array(),
						'total_items' => 0,
						'collapsed' => false,
					);
				}
				
				$groups[ $category_id ]['products'][] = $product_data;
				$groups[ $category_id ]['total_items']++;
			} else {
				// Products without categories
				$uncategorized_products[] = $product_data;
			}
		}
		
		// Add uncategorized products if any
		if ( ! empty( $uncategorized_products ) ) {
			$groups['uncategorized'] = array(
				'id' => 'uncategorized',
				'name' => __( 'Uncategorized', 'b2b-sales-kit' ),
				'type' => 'category',
				'meta' => array(
					'category_id' => 0,
				),
				'products' => $uncategorized_products,
				'total_items' => count( $uncategorized_products ),
				'collapsed' => false,
			);
		}
		
		// Sort groups by WordPress category menu order (term_order, then by name)
		if ( ! empty( $groups ) ) {
			// Get all category terms for sorting
			$category_ids = array();
			foreach ( $groups as $group ) {
				if ( isset( $group['meta']['category_id'] ) && $group['meta']['category_id'] > 0 ) {
					$category_ids[] = $group['meta']['category_id'];
				}
			}
			
			// Get category terms with menu order
			if ( ! empty( $category_ids ) ) {
				$categories = get_terms( array(
					'taxonomy' => 'product_cat',
					'include' => $category_ids,
					'orderby' => 'menu_order',
					'order' => 'ASC',
					'hide_empty' => false,
				) );
				
				// Create a map of category_id => sort_order
				$sort_order_map = array();
				$order_index = 0;
				foreach ( $categories as $category ) {
					$sort_order_map[ $category->term_id ] = $order_index++;
				}
				
				// Sort the groups array based on category menu order
				uasort( $groups, function( $a, $b ) use ( $sort_order_map ) {
					$a_category_id = isset( $a['meta']['category_id'] ) ? $a['meta']['category_id'] : 0;
					$b_category_id = isset( $b['meta']['category_id'] ) ? $b['meta']['category_id'] : 0;
					
					// Uncategorized always goes last
					if ( $a_category_id === 0 ) return 1;
					if ( $b_category_id === 0 ) return -1;
					
					// Compare by menu order, fallback to alphabetical
					$a_order = isset( $sort_order_map[ $a_category_id ] ) ? $sort_order_map[ $a_category_id ] : 999;
					$b_order = isset( $sort_order_map[ $b_category_id ] ) ? $sort_order_map[ $b_category_id ] : 999;
					
					if ( $a_order === $b_order ) {
						// Fallback to alphabetical by name
						return strcmp( $a['name'], $b['name'] );
					}
					
					return $a_order <=> $b_order;
				} );
			}
		}
		
		return array_values( $groups );
	}

	/**
	 * Group products by user's recent orders.
	 *
	 * @param array $products_data Array of product data.
	 * @param int $user_id User ID.
	 * @return array Grouped products by recent orders.
	 */
	private function group_products_by_recent_orders( $products_data, $user_id ) {
		$groups = array();
		
		// Get user's recent orders (last 10)
		$recent_orders = wc_get_orders( array(
			'customer_id' => $user_id,
			'limit' => 10,
			'status' => array( 'completed', 'processing' ),
			'orderby' => 'date',
			'order' => 'DESC',
		) );
		
		if ( empty( $recent_orders ) ) {
			// No recent orders, show empty state
			$groups['no_recent_orders'] = array(
				'id' => 'no_recent_orders',
				'name' => __( 'No Recent Orders', 'b2b-sales-kit' ),
				'type' => 'empty',
				'meta' => array(),
				'products' => array(),
				'total_items' => 0,
				'collapsed' => false,
				'empty_message' => __( 'This customer has no recent orders. Try switching to "Category" view to browse all products.', 'b2b-sales-kit' ),
			);
			return array_values( $groups );
		}
		
		// Get all product IDs from recent orders
		$ordered_product_ids = array();
		$order_product_map = array(); // Maps product ID to most recent order info
		
		foreach ( $recent_orders as $order ) {
			$order_date = $order->get_date_created();
			$order_id = $order->get_id();
			
			foreach ( $order->get_items() as $item ) {
				$product_id = $item->get_product_id();
				$ordered_product_ids[] = $product_id;
				
				// Store the most recent order for each product (orders are already sorted by date DESC)
				if ( ! isset( $order_product_map[ $product_id ] ) ) {
					$order_product_map[ $product_id ] = array(
						'order_id' => $order_id,
						'order_date' => $order_date,
						'order_number' => $order->get_order_number(),
					);
				}
			}
		}
		
		$ordered_product_ids = array_unique( $ordered_product_ids );
		
		// Query for the ordered products that exist and are published
		$ordered_products_query = get_posts( array(
			'post_type' => 'product',
			'post_status' => 'publish',
			'post__in' => $ordered_product_ids,
			'posts_per_page' => -1,
			'fields' => 'ids',
		) );
		
		// Build full product data for ordered products
		$ordered_products_data = array();
		foreach ( $ordered_products_query as $product_id ) {
			$wc_product = wc_get_product( $product_id );
			if ( $wc_product ) {
				$ordered_products_data[ $product_id ] = $this->format_product_data( $wc_product, $user_id );
			}
		}
		
		// Create groups by order
		$order_groups = array();
		foreach ( $recent_orders as $order ) {
			$order_id = $order->get_id();
			$group_id = 'order_' . $order_id;
			
			$order_groups[ $group_id ] = array(
				'id' => $group_id,
				'name' => sprintf( __( 'Order #%s (%s)', 'b2b-sales-kit' ), $order->get_order_number(), $order->get_date_created()->format( 'M j, Y' ) ),
				'type' => 'order',
				'meta' => array(
					'order_id' => $order_id,
					'order_date' => $order->get_date_created()->format( 'Y-m-d' ),
					'order_number' => $order->get_order_number(),
				),
				'products' => array(),
				'total_items' => 0,
				'collapsed' => false,
			);
			
			// Add products from this order to the group
			foreach ( $order->get_items() as $item ) {
				$product_id = $item->get_product_id();
				if ( isset( $ordered_products_data[ $product_id ] ) ) {
					// Check if this product is already in another group (avoid duplicates)
					$already_added = false;
					foreach ( $order_groups as $existing_group_id => $existing_group ) {
						if ( $existing_group_id !== $group_id ) {
							foreach ( $existing_group['products'] as $existing_product ) {
								if ( $existing_product['id'] == $product_id ) {
									$already_added = true;
									break 2;
								}
							}
						}
					}
					
					if ( ! $already_added ) {
						$order_groups[ $group_id ]['products'][] = $ordered_products_data[ $product_id ];
						$order_groups[ $group_id ]['total_items']++;
					}
				}
			}
		}
		
		// Remove empty groups
		$order_groups = array_filter( $order_groups, function( $group ) {
			return $group['total_items'] > 0;
		} );
		
		// Add any remaining products from the original query that aren't in recent orders
		$unordered_products = array();
		foreach ( $products_data as $product_data ) {
			if ( ! in_array( $product_data['id'], $ordered_product_ids ) ) {
				$unordered_products[] = $product_data;
			}
		}
		
		if ( ! empty( $unordered_products ) ) {
			$order_groups['other_products'] = array(
				'id' => 'other_products',
				'name' => __( 'Other Products', 'b2b-sales-kit' ),
				'type' => 'other',
				'meta' => array(),
				'products' => $unordered_products,
				'total_items' => count( $unordered_products ),
				'collapsed' => true, // Collapse this by default since recent orders are more important
			);
		}
		
		return array_values( $order_groups );
	}

	/**
	 * Get popular products based on settings configuration.
	 *
	 * @param int $user_id User ID.
	 * @return array Array of popular product data.
	 */
	private function get_popular_products_for_user( $user_id ) {
		$popular_type = B2BSK_QuickOrder_Settings::get_setting( 'popular_products_type', 'store_wide' );
		$limit = B2BSK_QuickOrder_Settings::get_setting( 'popular_products_limit', 50 );
		$days = B2BSK_QuickOrder_Settings::get_setting( 'popular_products_period', 90 );
		
		switch ( $popular_type ) {
			case 'store_wide':
				return $this->get_store_wide_popular_products( $limit, $days );
				
			case 'user_specific':
				return $this->get_user_specific_popular_products( $user_id, $limit, $days );
				
			case 'hybrid':
			default:
				// Try user-specific first, fallback to store-wide
				$user_products = $this->get_user_specific_popular_products( $user_id, $limit, $days );
				if ( ! empty( $user_products ) ) {
					return $user_products;
				}
				return $this->get_store_wide_popular_products( $limit, $days );
		}
	}
	
	/**
	 * Get user-specific popular products based on their purchase history.
	 *
	 * @param int $user_id User ID.
	 * @param int $limit Maximum number of popular products to return.
	 * @param int $days Look back period in days.
	 * @return array Array of popular product data.
	 */
	private function get_user_specific_popular_products( $user_id, $limit = 50, $days = 90 ) {
		$transient_key = 'b2b_sales_kit_user_popular_products_' . $user_id . '_' . $limit . '_' . $days;
		$popular_products = get_transient( $transient_key );
		
		if ( false === $popular_products ) {
			$date_from = date( 'Y-m-d', strtotime( "-{$days} days" ) );
			
			// Get user's orders from the specified period
			$orders = wc_get_orders( array(
				'customer_id' => $user_id,
				'limit' => -1,
				'status' => array( 'completed' ),
				'date_created' => '>=' . $date_from,
			) );
			
			$popular_products = $this->analyze_product_popularity( $orders, $limit, $user_id );
			
			// Cache for 6 hours - user behavior changes gradually
			set_transient( $transient_key, $popular_products, 6 * HOUR_IN_SECONDS );
		}
		
		return $popular_products;
	}
	
	/**
	 * Get store-wide popular products across all customers.
	 *
	 * @param int $limit Maximum number of popular products to return.
	 * @param int $days Look back period in days.
	 * @return array Array of popular product data.
	 */
	private function get_store_wide_popular_products( $limit = 50, $days = 90 ) {
		$transient_key = 'b2b_sales_kit_store_popular_products_' . $limit . '_' . $days;
		$popular_products = get_transient( $transient_key );
		
		if ( false === $popular_products ) {
			$date_from = date( 'Y-m-d', strtotime( "-{$days} days" ) );
			
			// Get all completed orders from the specified period
			$orders = wc_get_orders( array(
				'limit' => -1,
				'status' => array( 'completed' ),
				'date_created' => '>=' . $date_from,
			) );
			
			$popular_products = $this->analyze_product_popularity( $orders, $limit );
			
			// Cache for 12 hours - store-wide trends change slowly but calculation is expensive
			set_transient( $transient_key, $popular_products, 12 * HOUR_IN_SECONDS );
		}
		
		return $popular_products;
	}
	
	/**
	 * Analyze product popularity from a set of orders.
	 *
	 * @param array $orders Array of WC_Order objects.
	 * @param int $limit Maximum number of products to return.
	 * @param int|null $user_id User ID for product data formatting (optional).
	 * @return array Array of popular product data.
	 */
	private function analyze_product_popularity( $orders, $limit = 50, $user_id = null ) {
		$product_frequency = array();
		$product_total_qty = array();
		
		// Analyze purchase frequency and quantity
		foreach ( $orders as $order ) {
			foreach ( $order->get_items() as $item ) {
				$product_id = $item->get_product_id();
				$quantity = $item->get_quantity();
				
				// Count frequency (number of times ordered)
				if ( ! isset( $product_frequency[ $product_id ] ) ) {
					$product_frequency[ $product_id ] = 0;
					$product_total_qty[ $product_id ] = 0;
				}
				
				$product_frequency[ $product_id ]++;
				$product_total_qty[ $product_id ] += $quantity;
			}
		}
		
		// Calculate popularity score: frequency * 2 + total_quantity
		$popularity_scores = array();
		foreach ( $product_frequency as $product_id => $frequency ) {
			$total_qty = $product_total_qty[ $product_id ];
			$popularity_scores[ $product_id ] = ( $frequency * 2 ) + $total_qty;
		}
		
		// Sort by popularity score, descending
		arsort( $popularity_scores );
		
		// Get top products and build product data
		$popular_products = array();
		$count = 0;
		
		foreach ( array_keys( $popularity_scores ) as $product_id ) {
			if ( $count >= $limit ) {
				break;
			}
			
			$product = wc_get_product( $product_id );
			if ( $product && $product->is_purchasable() && $product->get_status() === 'publish' ) {
				$popular_products[] = array(
					'product_id' => $product_id,
					'frequency' => $product_frequency[ $product_id ],
					'total_quantity' => $product_total_qty[ $product_id ],
					'popularity_score' => $popularity_scores[ $product_id ],
					'product_data' => $this->format_product_data( $product, $user_id ?: get_current_user_id() ),
				);
				$count++;
			}
		}
		
		return $popular_products;
	}

	/**
	 * Group products by user's popular products.
	 *
	 * @param array $products_data Array of product data.
	 * @param int $user_id User ID.
	 * @return array Grouped products by popularity.
	 */
	private function group_products_by_popular_products( $products_data, $user_id ) {
		$groups = array();
		
		// Get user's popular products
		$popular_products_data = $this->get_popular_products_for_user( $user_id );
		
		if ( empty( $popular_products_data ) ) {
			// No popular products, show empty state
			$popular_type = B2BSK_QuickOrder_Settings::get_setting( 'popular_products_type', 'store_wide' );
			$empty_message = '';
			
			switch ( $popular_type ) {
				case 'store_wide':
					$empty_message = __( 'No popular products found for the current time period. Try switching to "Category" view to browse all products.', 'b2b-sales-kit' );
					break;
				case 'user_specific':
					$empty_message = __( 'Popular products will appear here after you have made several orders. Try switching to "Category" view to browse all products.', 'b2b-sales-kit' );
					break;
				case 'hybrid':
				default:
					$empty_message = __( 'Popular products will appear here based on your purchase history or store-wide trends. Try switching to "Category" view to browse all products.', 'b2b-sales-kit' );
					break;
			}
			
			$groups['no_popular_products'] = array(
				'id' => 'no_popular_products',
				'name' => __( 'No Popular Products', 'b2b-sales-kit' ),
				'type' => 'empty',
				'meta' => array(),
				'products' => array(),
				'total_items' => 0,
				'collapsed' => false,
				'empty_message' => $empty_message,
			);
			return array_values( $groups );
		}
		
		// Create groups by popularity tiers
		$tier_1_products = array(); // Top 10 most popular
		$tier_2_products = array(); // Next 15 popular
		$tier_3_products = array(); // Remaining popular products
		
		$count = 0;
		foreach ( $popular_products_data as $item ) {
			$product_data = $item['product_data'];
			$product_data['popularity_meta'] = array(
				'frequency' => $item['frequency'],
				'total_quantity' => $item['total_quantity'],
				'popularity_score' => $item['popularity_score'],
			);
			
			if ( $count < 10 ) {
				$tier_1_products[] = $product_data;
			} elseif ( $count < 25 ) {
				$tier_2_products[] = $product_data;
			} else {
				$tier_3_products[] = $product_data;
			}
			$count++;
		}
		
		// Add tier 1 group (most popular)
		if ( ! empty( $tier_1_products ) ) {
			$groups['tier_1_popular'] = array(
				'id' => 'tier_1_popular',
				'name' => __( 'Most Popular', 'b2b-sales-kit' ),
				'type' => 'popular_tier',
				'meta' => array(
					'tier' => 1,
					'description' => __( 'Your most frequently ordered products', 'b2b-sales-kit' ),
				),
				'products' => $tier_1_products,
				'total_items' => count( $tier_1_products ),
				'collapsed' => false,
			);
		}
		
		// Add tier 2 group (frequently ordered)
		if ( ! empty( $tier_2_products ) ) {
			$groups['tier_2_popular'] = array(
				'id' => 'tier_2_popular',
				'name' => __( 'Frequently Ordered', 'b2b-sales-kit' ),
				'type' => 'popular_tier',
				'meta' => array(
					'tier' => 2,
					'description' => __( 'Products you order regularly', 'b2b-sales-kit' ),
				),
				'products' => $tier_2_products,
				'total_items' => count( $tier_2_products ),
				'collapsed' => true, // Collapsed by default
			);
		}
		
		// Add tier 3 group (occasionally ordered) 
		if ( ! empty( $tier_3_products ) ) {
			$groups['tier_3_popular'] = array(
				'id' => 'tier_3_popular',
				'name' => __( 'Occasionally Ordered', 'b2b-sales-kit' ),
				'type' => 'popular_tier',
				'meta' => array(
					'tier' => 3,
					'description' => __( 'Products you have ordered before', 'b2b-sales-kit' ),
				),
				'products' => $tier_3_products,
				'total_items' => count( $tier_3_products ),
				'collapsed' => true, // Collapsed by default
			);
		}
		
		// Add any remaining products from the original query that aren't popular
		$popular_product_ids = array_column( $popular_products_data, 'product_id' );
		$other_products = array();
		
		foreach ( $products_data as $product_data ) {
			if ( ! in_array( $product_data['id'], $popular_product_ids ) ) {
				$other_products[] = $product_data;
			}
		}
		
		if ( ! empty( $other_products ) ) {
			$groups['other_products'] = array(
				'id' => 'other_products',
				'name' => __( 'Other Products', 'b2b-sales-kit' ),
				'type' => 'other',
				'meta' => array(),
				'products' => $other_products,
				'total_items' => count( $other_products ),
				'collapsed' => true, // Collapsed by default since popular products are more important
			);
		}
		
		return array_values( $groups );
	}

	/**
	 * Format product data for API response.
	 *
	 * @param WC_Product $product WooCommerce product.
	 * @param int $user_id User ID.
	 * @return array Formatted product data.
	 */
	private function format_product_data( $product, $user_id ) {
		$original_user_id = get_current_user_id();
		$price = 0;
		
		// Temporarily switch user context if needed
		if ( $user_id !== $original_user_id ) {
			wp_set_current_user( $user_id );
		}

		// Get a fresh product instance to ensure we don't use a cached price
		$contextual_product = wc_get_product( $product->get_id() );
		if ( $contextual_product ) {
			$price = $contextual_product->get_price();
		}

		// Restore original user context if we switched it
		if ( $user_id !== $original_user_id ) {
			wp_set_current_user( $original_user_id );
		}

		// Fallback to the original product's price if something went wrong
		if ( ! $price || $price <= 0 ) {
			$price = $product->get_price();
		}

		// Apply filters for extensibility
		$price = apply_filters( 'b2bsk_quickorder_product_pricing', $price, $product->get_id(), $user_id );

		// Get proper price HTML display with customer context
		if ( $user_id > 0 && $user_id !== $original_user_id ) {
			// Temporarily switch user context for price HTML generation
			wp_set_current_user( $user_id );
			$price_html = $product->get_price_html();
			wp_set_current_user( $original_user_id );
		} else {
			$price_html = $product->get_price_html();
		}
		
		if ( empty( $price_html ) && $price > 0 ) {
			$price_html = wc_price( $price );
		}

		return array(
			'id' => $product->get_id(),
			'name' => $product->get_name(),
			'sku' => $product->get_sku(),
			'price' => floatval( $price ),
			'price_html' => $price_html,
			'stock_status' => $product->get_stock_status(),
			'stock_quantity' => $product->get_stock_quantity(),
			'image_url' => wp_get_attachment_image_url( get_post_thumbnail_id( $product->get_id() ), 'woocommerce_thumbnail' ),
			'type' => $product->get_type(),
		);
	}

	/**
	 * Group products by user's purchase lists.
	 *
	 * @param array $products_data Array of product data.
	 * @param int $user_id User ID.
	 * @return array Grouped products by purchase lists.
	 */
	private function group_products_by_purchase_lists( $products_data, $user_id ) {
		$groups = array();
		$ungrouped_products = array();
		
		// Get user's purchase lists
		$purchase_lists = get_posts( array(
			'post_type' => 'b2bsk_plist',
			'post_status' => 'publish',
			'author' => $user_id,
			'orderby' => 'date',
			'order' => 'DESC',
			'posts_per_page' => -1,
		) );
		
		// If no purchase lists found, show empty state  
		if ( empty( $purchase_lists ) ) {
			return array(
				array(
					'id' => 'no_lists',
					'name' => __( 'No Purchase Lists', 'b2b-sales-kit' ),
					'type' => 'empty',
					'meta' => array(),
					'products' => array(),
					'total_items' => 0,
					'collapsed' => false,
					'empty_message' => __( 'This customer has no purchase lists. Try switching to "Category" view to browse all products.', 'b2b-sales-kit' ),
				)
			);
		}
		
		// Create a map of product IDs to lists (product can be in multiple lists)
		$product_list_map = array();
		foreach ( $purchase_lists as $list ) {
			$list_items = get_post_meta( $list->ID, '_b2bsk_list_items', true );
			if ( is_array( $list_items ) ) {
				foreach ( $list_items as $item ) {
					$product_id = $item['product_id'];
					if ( ! isset( $product_list_map[ $product_id ] ) ) {
						$product_list_map[ $product_id ] = array();
					}
					$product_list_map[ $product_id ][] = $list;
				}
			}
		}
		
		// Build groups by iterating through purchase lists and finding their products
		foreach ( $purchase_lists as $list ) {
			$group_id = 'purchase_list_' . $list->ID;
			$group_products = array();
			
			// Find products from this list that are in our current product data
			$list_items = get_post_meta( $list->ID, '_b2bsk_list_items', true );
			if ( is_array( $list_items ) ) {
				foreach ( $list_items as $item ) {
					$product_id = $item['product_id'];
					// Find this product in our products_data array
					foreach ( $products_data as $product_data ) {
						if ( $product_data['id'] == $product_id ) {
							$group_products[] = $product_data;
							break;
						}
					}
				}
			}
			
			// Only create group if it has products
			if ( ! empty( $group_products ) ) {
				$groups[ $group_id ] = array(
					'id' => $group_id,
					'name' => $list->post_title,
					'type' => 'purchase_list',
					'meta' => array(
						'list_id' => $list->ID,
						'list_date' => $list->post_date,
						'list_title' => $list->post_title,
						'item_count' => is_array( $list_items ) ? count( $list_items ) : 0,
					),
					'products' => $group_products,
					'total_items' => count( $group_products ),
					'collapsed' => false,
				);
			}
		}
		
		// Find products not in any purchase list
		$grouped_product_ids = array();
		foreach ( $groups as $group ) {
			foreach ( $group['products'] as $product ) {
				$grouped_product_ids[] = $product['id'];
			}
		}
		
		foreach ( $products_data as $product_data ) {
			if ( ! in_array( $product_data['id'], $grouped_product_ids ) ) {
				$ungrouped_products[] = $product_data;
			}
		}
		
		// Add ungrouped products if any exist
		if ( ! empty( $ungrouped_products ) ) {
			$groups['not_in_lists'] = array(
				'id' => 'not_in_lists',
				'name' => __( 'Other Products', 'b2b-sales-kit' ),
				'type' => 'other',
				'meta' => array(),
				'products' => $ungrouped_products,
				'total_items' => count( $ungrouped_products ),
				'collapsed' => true, // Collapse this by default since purchase lists are more relevant
			);
		}
		
		return array_values( $groups );
	}

	/**
	 * Get products in a purchase list.
	 *
	 * @param string|int $list_id List ID.
	 * @return array Array of product IDs.
	 */
	private function get_purchase_list_products( $list_id ) {
		$list_items = get_post_meta( $list_id, '_b2bsk_list_items', true );
		$product_ids = array();
		
		if ( is_array( $list_items ) ) {
			foreach ( $list_items as $item ) {
				if ( isset( $item['product_id'] ) ) {
					$product_ids[] = $item['product_id'];
				}
			}
		}
		
		return $product_ids;
	}

	/**
	 * Handle add to cart API request.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response Response object.
	 */
	public function handle_add_to_cart( \WP_REST_Request $request ) {
		// Ensure WooCommerce is available
		if ( ! function_exists( 'WC' ) ) {
			return new \WP_REST_Response( array(
				'success' => false,
				'message' => __( 'WooCommerce not available.', 'b2b-sales-kit' ),
			), 500 );
		}

		$params = $request->get_json_params();
		$items = isset( $params['items'] ) ? $params['items'] : array();
		$customer_id = isset( $params['customer_id'] ) ? absint( $params['customer_id'] ) : 0;
		
		if ( empty( $items ) || ! is_array( $items ) ) {
			return new \WP_REST_Response( array(
				'success' => false,
				'message' => __( 'No items provided.', 'b2b-sales-kit' ),
			), 400 );
		}

		$user_id = get_current_user_id();
		
		// Check if we're in admin context (creating order for customer)
		if ( $customer_id > 0 ) {
			// Multi-layered security check for admin acting on behalf of customer
			// 1. Capability check
			if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'b2bsk_create_orders_for_customers' ) ) {
				return new \WP_REST_Response( array(
					'success' => false,
					'message' => __( 'You do not have permission to create orders for customers.', 'b2b-sales-kit' )
				), 403 );
			}
			
			// 2. Authorization check - can this admin edit this specific user?
			if ( ! current_user_can( 'edit_user', $customer_id ) ) {
				return new \WP_REST_Response( array(
					'success' => false,
					'message' => __( 'You do not have permission to create orders for this customer.', 'b2b-sales-kit' )
				), 403 );
			}
			
			// 3. Safeguard - prevent actions on high-privilege users
			$customer = get_userdata( $customer_id );
			if ( $customer && ( user_can( $customer, 'administrator' ) || user_can( $customer, 'shop_manager' ) ) ) {
				return new \WP_REST_Response( array(
					'success' => false,
					'message' => __( 'Cannot create orders for administrators or shop managers.', 'b2b-sales-kit' )
				), 403 );
			}
			
			// Create draft order instead of adding to cart
			return $this->create_draft_order_for_customer( $customer_id, $items );
		}
		
		// Regular frontend usage - add to cart as normal
		// Initialize WooCommerce for REST API context
		if ( ! did_action( 'woocommerce_init' ) ) {
			WC()->init();
		}

		// Initialize WooCommerce session and cart
		if ( ! WC()->session ) {
			WC()->initialize_session();
		}

		if ( ! WC()->cart ) {
			wc_load_cart();
		}

		// Set customer session for REST API
		if ( WC()->session && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}

		// Optional: Clear the cart first for a clean slate
		$clear_cart = isset( $params['clear_cart'] ) ? (bool) $params['clear_cart'] : false;
		if ( $clear_cart ) {
			WC()->cart->empty_cart();
		}

		$added_items = 0;
		$failed_items = array();

		foreach ( $items as $item ) {
			$product_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			$quantity = isset( $item['quantity'] ) ? absint( $item['quantity'] ) : 0;

			if ( $product_id <= 0 || $quantity <= 0 ) {
				continue;
			}

			// FINAL SECURITY CHECK: Re-verify price and visibility before adding to cart
			$can_access = true;
			if ( function_exists('b2bsk') && method_exists( b2bsk()->get_core(), 'get_helper' ) ) {
				$can_access = b2bsk()->get_core()->get_helper()->is_product_visible_to_user( $product_id, $user_id );
			}

			if ( ! $can_access ) {
				$failed_items[] = array(
					'product_id' => $product_id,
					'reason' => __( 'Product not accessible', 'b2b-sales-kit' ),
				);
				continue; // Skip items the user can no longer see
			}

			try {
				$cart_item_key = WC()->cart->add_to_cart( $product_id, $quantity );
				
				if ( $cart_item_key ) {
					$added_items++;
				} else {
					// Check WooCommerce notices for specific error
					$wc_notices = wc_get_notices( 'error' );
					$error_message = ! empty( $wc_notices ) ? $wc_notices[0]['notice'] : __( 'Failed to add to cart', 'b2b-sales-kit' );
					wc_clear_notices(); // Clear notices after reading
					
					$failed_items[] = array(
						'product_id' => $product_id,
						'reason' => $error_message,
					);
				}
			} catch ( \Exception $e ) {
				$failed_items[] = array(
					'product_id' => $product_id,
					'reason' => $e->getMessage(),
				);
			}
		}

		$response_data = array(
			'success' => $added_items > 0,
			'added_items' => $added_items,
			'failed_items' => $failed_items,
			'cart_url' => wc_get_cart_url(),
			'message' => sprintf( 
				_n( 
					'%d item added to cart.', 
					'%d items added to cart.', 
					$added_items, 
					'b2b-sales-kit' 
				), 
				$added_items 
			),
		);

		if ( $added_items > 0 ) {
			return new \WP_REST_Response( $response_data, 200 );
		} else {
			return new \WP_REST_Response( array(
				'success' => false,
				'message' => __( 'Failed to add items to cart.', 'b2b-sales-kit' ),
				'failed_items' => $failed_items,
			), 400 );
		}
	}

	/**
	 * Apply advanced visibility filters.
	 *
	 * @param array $product_ids Product IDs.
	 * @param int   $user_id User ID.
	 * @return array Filtered product IDs.
	 */
	public function apply_advanced_visibility( $product_ids, $user_id ) {
		// This is called when advanced modules are available
		// Additional visibility logic can be added here
		return $product_ids;
	}

	/**
	 * Apply dynamic pricing.
	 *
	 * @param float $price Price.
	 * @param int   $product_id Product ID.
	 * @param int   $user_id User ID.
	 * @return float Modified price.
	 */
	public function apply_dynamic_pricing( $price, $product_id, $user_id ) {
		// This is called when dynamic rules module is available
		// Additional pricing logic can be added here
		return $price;
	}

	/**
	 * Create Quick Order Pad page automatically.
	 */
	private function create_quick_order_page() {
		// Check if page already exists
		$existing_page = get_page_by_title( 'Quick Order Pad' );
		if ( $existing_page ) {
			return;
		}

		// Create the page
		$page_id = wp_insert_post( array(
			'post_title' => __( 'Quick Order Pad', 'b2b-sales-kit' ),
			'post_content' => '[b2bsk_quick_order_pad]',
			'post_status' => 'publish',
			'post_author' => 1,
			'post_type' => 'page',
		) );

		if ( $page_id && ! is_wp_error( $page_id ) ) {
			// Store the page ID for reference
			update_option( 'b2b_sales_kit_quickorder_page_id', $page_id );
		}
	}

	/**
	 * Setup default settings.
	 */
	private function setup_default_settings() {
		// Use the settings class to initialize defaults
		$existing_settings = get_option( B2BSK_QuickOrder_Settings::OPTION_NAME, array() );
		$default_settings = B2BSK_QuickOrder_Settings::get_default_settings();
		$settings = wp_parse_args( $existing_settings, $default_settings );
		update_option( B2BSK_QuickOrder_Settings::OPTION_NAME, $settings );
	}

	/**
	 * Clean up quick order related caches.
	 */
	private function cleanup_quickorder_caches() {
		// Clear any quick order related transients
		global $wpdb;
		$pattern = 'b2bsk_quickorder_%';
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
	 * Render bulk order form button for dashboard sidebar.
	 * 
	 * Only displays if we are on the b2b-dashboard endpoint.
	 */
	public function render_bulk_order_button() {
		// Only show on B2B dashboard endpoint
		if ( ! \is_wc_endpoint_url( 'b2b-dashboard' ) ) {
			return;
		}

		// Get quick order page URL - could be a dedicated page or shortcode page
		$quick_order_url = $this->get_quick_order_url();

		\B2BSalesKit\Core\B2BSK_Template_Helpers::render_button( array(
			'text'    => __( 'Bulk Order Form', 'b2b-sales-kit' ),
			'url'     => $quick_order_url,
			'type'    => 'link',
			'variant' => 'primary',
			'icon'    => 'grid-view',
		) );
	}

	/**
	 * Get the quick order page URL.
	 * 
	 * @return string The URL to the quick order page.
	 */
	private function get_quick_order_url() {
		// Check if there's a dedicated quick order page
		$settings = get_option( 'b2b_sales_kit_quickorder_settings', array() );
		$page_id = $settings['quick_order_page'] ?? null;

		if ( $page_id && get_post_status( $page_id ) === 'publish' ) {
			return get_permalink( $page_id );
		}

		// Fallback to my account page with a URL parameter that could trigger shortcode display
		return add_query_arg( 'quick-order', '1', wc_get_page_permalink( 'myaccount' ) );
	}

	/**
	 * Create a draft order for a customer (admin context).
	 *
	 * @param int   $customer_id Customer ID.
	 * @param array $items       Array of items to add to order.
	 * @return \WP_REST_Response Response object.
	 */
	private function create_draft_order_for_customer( $customer_id, $items ) {
		try {
			// Create new order
			$order = wc_create_order( array(
				'status'      => 'draft',
				'customer_id' => $customer_id,
			) );
			
			if ( is_wp_error( $order ) ) {
				return new \WP_REST_Response( array(
					'success' => false,
					'message' => $order->get_error_message(),
				), 400 );
			}
			
			// Get customer's group for pricing
			$group_id = null;
			if ( function_exists('b2bsk') && method_exists( b2bsk()->get_core(), 'get_helper' ) ) {
				$group_id = b2bsk()->get_core()->get_helper()->get_user_group( $customer_id );
			}
			
			$added_items = 0;
			$failed_items = array();
			
			foreach ( $items as $item ) {
				$product_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
				$quantity = isset( $item['quantity'] ) ? absint( $item['quantity'] ) : 1;
				
				if ( ! $product_id || $quantity < 1 ) {
					$failed_items[] = array(
						'id' => $product_id,
						'reason' => __( 'Invalid product ID or quantity.', 'b2b-sales-kit' ),
					);
					continue;
				}
				
				$product = wc_get_product( $product_id );
				if ( ! $product ) {
					$failed_items[] = array(
						'id' => $product_id,
						'reason' => __( 'Product not found.', 'b2b-sales-kit' ),
					);
					continue;
				}
				
				// Check visibility
				if ( function_exists('b2bsk') && method_exists( b2bsk()->get_core(), 'get_helper' ) ) {
					if ( ! b2bsk()->get_core()->get_helper()->is_product_visible_to_user( $product_id, $customer_id ) ) {
						$failed_items[] = array(
							'id' => $product_id,
							'reason' => __( 'Product not visible to this customer.', 'b2b-sales-kit' ),
						);
						continue;
					}
				}
				
				// Get B2B price for this customer
				$price = $product->get_price();
				if ( $group_id && function_exists('b2bsk') && method_exists( b2bsk()->get_core(), 'get_helper' ) ) {
					$group_price = b2bsk()->get_core()->get_helper()->get_product_group_price( $product_id, $group_id );
					if ( $group_price !== false && $group_price > 0 ) {
						$price = $group_price;
					}
				}
				
				// Apply filters for extensibility
				$price = apply_filters( 'b2bsk_quickorder_product_pricing', $price, $product_id, $customer_id );
				
				// Add product to order with correct price
				$order_item_id = $order->add_product( $product, $quantity, array(
					'subtotal' => $price * $quantity,
					'total'    => $price * $quantity,
				) );
				
				if ( $order_item_id ) {
					$added_items++;
				} else {
					$failed_items[] = array(
						'id' => $product_id,
						'reason' => __( 'Failed to add product to order.', 'b2b-sales-kit' ),
					);
				}
			}
			
			if ( $added_items === 0 ) {
				// No items added, delete the order
				$order->delete( true );
				return new \WP_REST_Response( array(
					'success' => false,
					'message' => __( 'No items could be added to the order.', 'b2b-sales-kit' ),
					'failed_items' => $failed_items,
				), 400 );
			}
			
			// Calculate totals
			$order->calculate_totals();
			
			// Save order
			$order->save();
			
			// Add order note
			$order->add_order_note( sprintf(
				__( 'Draft order created by %s via Quick Order Pad.', 'b2b-sales-kit' ),
				wp_get_current_user()->display_name
			) );
			
			// Prepare response
			$response_data = array(
				'success' => true,
				'message' => sprintf(
					__( 'Draft order created successfully with %d items.', 'b2b-sales-kit' ),
					$added_items
				),
				'order_id' => $order->get_id(),
				'edit_order_url' => admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' ),
				'added_items' => $added_items,
			);
			
			if ( ! empty( $failed_items ) ) {
				$response_data['failed_items'] = $failed_items;
			}
			
			return new \WP_REST_Response( $response_data, 200 );
			
		} catch ( \Exception $e ) {
			return new \WP_REST_Response( array(
				'success' => false,
				'message' => $e->getMessage(),
			), 500 );
		}
	}

	/**
	 * Render Quick Order Pad content for the B2B Portal tab.
	 * 
	 * @since 1.0.0
	 */
	public function render_quickorder_portal_content() {
		// Check user access
		if ( ! B2BSK_QuickOrder_Settings::user_has_access() ) {
			echo '<div class="woocommerce-info">';
			echo esc_html__( 'You do not have access to the Quick Order Pad.', 'b2b-sales-kit' );
			echo '</div>';
			return;
		}

		// Render the shortcode content
		echo $this->render_shortcode( array() );
	}

	/**
	 * Render Quick Actions widget for dashboard sidebar.
	 * 
	 * @since 1.0.0
	 */
	public function render_quick_actions_widget() {
		// Check if we're on the main dashboard tab
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
		if ( $active_tab !== 'dashboard' ) {
			return;
		}

		\B2BSalesKit\Core\B2BSK_Template_Helpers::render_card( array(
			'title'   => __( 'Quick Actions', 'b2b-sales-kit' ),
			'content' => $this->get_quick_actions_content(),
			'class'   => 'b2bsk-dashboard-widget',
		) );
	}

	/**
	 * Get the content for quick actions widget.
	 *
	 * @return string Widget content HTML.
	 */
	private function get_quick_actions_content() {
		ob_start();
		echo '<div class="b2bsk-quick-actions">';
		
		// Quick Order button
		if ( B2BSK_QuickOrder_Settings::user_has_access() ) {
			\B2BSalesKit\Core\B2BSK_Template_Helpers::render_button( array(
				'text'       => __( 'Start a New Quick Order', 'b2b-sales-kit' ),
				'url'        => '?tab=quickorder',
				'type'       => 'link',
				'variant'    => 'primary',
				'icon'       => 'cart',
				'full'       => true,
				'class'      => 'b2bsk-mb-1',
			) );
		}
		
		// Purchase Lists button (if module exists)
		if ( b2bsk()->get_core()->get_module( 'purchaselists' ) ) {
			$lists_url = wc_get_endpoint_url( 'purchase-lists' );
			\B2BSalesKit\Core\B2BSK_Template_Helpers::render_button( array(
				'text'    => __( 'View My Purchase Lists', 'b2b-sales-kit' ),
				'url'     => $lists_url,
				'type'    => 'link',
				'variant' => 'secondary',
				'icon'    => 'list-view',
				'full'    => true,
				'class'   => 'b2bsk-mb-1',
			) );
		}
		
		// Request Quote button (if module exists)
		if ( b2bsk()->get_core()->get_module( 'quotes' ) ) {
			$quote_url = wc_get_endpoint_url( 'request-quote' );
			\B2BSalesKit\Core\B2BSK_Template_Helpers::render_button( array(
				'text'    => __( 'Request a New Quote', 'b2b-sales-kit' ),
				'url'     => $quote_url,
				'type'    => 'link',
				'variant' => 'secondary',
				'icon'    => 'format-quote',
				'full'    => true,
			) );
		}
		
		echo '</div>'; // .b2bsk-quick-actions
		return ob_get_clean();
	}
	
	/**
	 * AJAX handler for getting products.
	 * Fallback for when REST API fails.
	 */
	public function ajax_get_products() {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit Debug: ajax_get_products called.' );
		}
		try {
			// Check nonce
			if ( ! check_ajax_referer( 'wp_rest', 'nonce', false ) ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
			}
			
			// Enforce the same permission model as REST routes.
			$permission = $this->check_api_permission( new \WP_REST_Request( 'POST', '/b2b-sales-kit/v1/quick-order/products' ) );
			if ( is_wp_error( $permission ) ) {
				wp_send_json_error( array( 'message' => $permission->get_error_message() ), 403 );
			}
			
			// Parse JSON input if provided
			$input = json_decode( wp_unslash( $_POST['data'] ?? '{}' ), true );
			if ( ! is_array( $input ) ) {
				$input = $_POST;
			}
			
			// Create a mock REST request object
			$request = new \WP_REST_Request( 'POST', '/b2b-sales-kit/v1/quick-order/products' );
			$request->set_body_params( $input );
			
			// Use the existing handler
			$response = $this->handle_products_query( $request );
			
			if ( is_wp_error( $response ) ) {
				wp_send_json_error( array( 'message' => $response->get_error_message() ) );
			} else {
				wp_send_json_success( $response->get_data() );
			}
		} catch ( \Exception $e ) {
			error_log( 'B2B Sales Kit: Exception in ajax_get_products: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
			wp_send_json_error( array( 'message' => __( 'Internal server error.', 'b2b-sales-kit' ) ) );
		} catch ( \Error $e ) {
			error_log( 'B2B Sales Kit: Fatal error in ajax_get_products: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
			wp_send_json_error( array( 'message' => __( 'Internal server error.', 'b2b-sales-kit' ) ) );
		}
	}
	
	/**
	 * AJAX handler for adding to cart.
	 * Fallback for when REST API fails.
	 */
	public function ajax_add_to_cart() {
		// Check nonce
		if ( ! check_ajax_referer( 'wp_rest', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}
		
		// Enforce the same permission model as REST routes.
		$permission = $this->check_api_permission( new \WP_REST_Request( 'POST', '/b2b-sales-kit/v1/quick-order/add-to-cart' ) );
		if ( is_wp_error( $permission ) ) {
			wp_send_json_error( array( 'message' => $permission->get_error_message() ), 403 );
		}
		
		// Parse JSON input if provided
		$input = json_decode( wp_unslash( $_POST['data'] ?? '{}' ), true );
		if ( ! is_array( $input ) ) {
			$input = $_POST;
		}
		
		// Create a mock REST request object
		$request = new \WP_REST_Request( 'POST', '/b2b-sales-kit/v1/quick-order/add-to-cart' );
		$request->set_body_params( $input );
		
		// Use the existing handler
		$response = $this->handle_add_to_cart( $request );
		
		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ) );
		} else {
			wp_send_json_success( $response->get_data() );
		}
	}

	/**
	 * Check if current user is authorized to view pricing for a specific customer.
	 *
	 * @param int $customer_id The customer ID to check authorization for.
	 * @return bool True if authorized, false otherwise.
	 */
	private function is_authorized_for_customer_pricing( $customer_id ) {
		// Must have customer ID
		if ( $customer_id <= 0 ) {
			return false;
		}

		// Must have appropriate admin/customer-order capability.
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'b2bsk_create_orders_for_customers' ) ) {
			return false;
		}

		// Must have permission to edit this specific user
		if ( ! current_user_can( 'edit_user', $customer_id ) ) {
			return false;
		}

		// Verify customer exists and is active
		$customer = get_userdata( $customer_id );
		if ( ! $customer || ! $customer->exists() ) {
			return false;
		}

		// Prevent actions on high-privilege users (additional safeguard)
		if ( user_can( $customer, 'administrator' ) || user_can( $customer, 'shop_manager' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Get minimal pricing metadata for a product in admin context.
	 * 
	 * This method provides only essential UI flags without exposing
	 * sensitive business rule details to the frontend.
	 * 
	 * @param \WC_Product $product The product object.
	 * @param int $customer_id The customer ID.
	 * @param float $current_price The current calculated price.
	 * @return array Minimal pricing metadata array.
	 */
	private function get_product_pricing_metadata( $product, $customer_id, $current_price ) {
		// Double-check permissions within the method as an additional safeguard
		if ( ! $this->is_authorized_for_customer_pricing( $customer_id ) ) {
			return array( 'has_rule' => false );
		}

		// Minimal, secure metadata - only UI flags, no business logic exposure
		$base_price = floatval( $product->get_regular_price() );
		$current_price = floatval( $current_price );
		
		// Simple price comparison to determine if a rule is active
		$has_rule = ( $current_price !== $base_price && $current_price > 0 && $base_price > 0 );
		
		return array(
			'has_rule' => $has_rule,
			'base_price' => $base_price // Only needed for frontend price comparison
			// Removed: rule_type, rule_source, detailed metadata
		);
	}

	/**
	 * Get admin mode status from current context.
	 *
	 * @return bool Whether the quick order pad is in admin mode.
	 */
	private function get_admin_mode_from_context() {
		// Check if we're in admin area and user can manage woocommerce
		if ( is_admin() && current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}

		// Check if admin_mode was set via shortcode (stored in instance property)
		if ( ! empty( $this->current_admin_mode ) ) {
			return $this->current_admin_mode;
		}

		return false;
	}

	/**
	 * Create empty state response for hierarchy types with no data.
	 *
	 * @param string $hierarchy_type The hierarchy type (recent_orders, purchase_lists).
	 * @param string $view_mode The view mode (flat, hierarchical).
	 * @return array Empty state response data.
	 */
	private function create_empty_state_response( $hierarchy_type, $view_mode ) {
		$messages = array(
			'recent_orders' => __( 'This customer has no recent orders. Try switching to "Category" view to browse all products.', 'b2b-sales-kit' ),
			'purchase_lists' => __( 'This customer has no purchase lists. Try switching to "Category" view to browse all products.', 'b2b-sales-kit' ),
		);

		$empty_message = isset( $messages[ $hierarchy_type ] ) ? $messages[ $hierarchy_type ] : __( 'No data available for this view.', 'b2b-sales-kit' );

		if ( $view_mode === 'hierarchical' ) {
			// Hierarchical view expects groups array
			$empty_group_names = array(
				'recent_orders' => __( 'No Recent Orders', 'b2b-sales-kit' ),
				'purchase_lists' => __( 'No Purchase Lists', 'b2b-sales-kit' ),
			);

			$group_name = isset( $empty_group_names[ $hierarchy_type ] ) ? $empty_group_names[ $hierarchy_type ] : __( 'No Data', 'b2b-sales-kit' );

			return array(
				'view_mode' => 'hierarchical',
				'groups' => array(
					array(
						'id' => 'empty_' . $hierarchy_type,
						'name' => $group_name,
						'type' => 'empty',
						'meta' => array(),
						'products' => array(),
						'total_items' => 0,
						'collapsed' => false,
						'empty_message' => $empty_message,
					)
				),
				'total_products' => 0,
				'total_groups' => 1,
				'current_page' => 1,
				'total_pages' => 1,
			);
		} else {
			// Flat view expects products array
			return array(
				'view_mode' => 'flat',
				'products' => array(),
				'total_products' => 0,
				'current_page' => 1,
				'total_pages' => 1,
				'empty_message' => $empty_message,
			);
		}
	}
}

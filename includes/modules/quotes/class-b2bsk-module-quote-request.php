<?php
/**
 * Quote Request System Module
 *
 * Handles quote request functionality including cart-to-quote conversion,
 * AJAX handlers, and integration with Dynamic Rules.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Quotes
 */

namespace B2BSalesKit\Modules\Quotes;

use B2BSalesKit\Core\B2BSK_Module_Interface;

// Include cart analysis methods
require_once __DIR__ . '/class-b2bsk-module-quote-request-methods.php';

/**
 * Quote Request module class.
 */
class B2BSK_Module_Quote_Request implements B2BSK_Module_Interface {
	use B2BSK_Quote_Cart_Analysis;

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Quote Request System', 'b2b-sales-kit' );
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
		return array(); // Quote system can work independently
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		// Set up default quote settings
		$this->setup_default_quote_settings();
	}

	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		// Clean up quote-related transients
		$this->cleanup_quote_caches();
	}

	/**
	 * Quote Request CPT instance.
	 *
	 * @var B2BSK_Quote_Request_CPT
	 */
	private $quote_cpt;

	/**
	 * Smart quote page instance.
	 *
	 * @var B2BSK_Smart_Quote_Page
	 */
	private $smart_quote_page;

	/**
	 * Initialize the quote request module.
	 */
	public function init() {
		// Initialize the CPT first
		$this->init_cpt();
		
		// Initialize smart quote page
		$this->init_smart_quote_page();
		
		$this->setup_quote_forms();
		$this->setup_conditional_integrations();
	}

	/**
	 * Initialize the Smart Quote Page.
	 */
	private function init_smart_quote_page() {
		require_once __DIR__ . '/class-b2bsk-smart-quote-page.php';
		$this->smart_quote_page = new B2BSK_Smart_Quote_Page();
		$this->smart_quote_page->init();
	}

	/**
	 * Initialize the Quote Request CPT.
	 */
	private function init_cpt() {
		require_once __DIR__ . '/class-b2bsk-quote-request-cpt.php';
		$this->quote_cpt = new B2BSK_Quote_Request_CPT();
		$this->quote_cpt->init();
		
		// Initialize admin interface if in admin
		if ( is_admin() ) {
			require_once __DIR__ . '/admin/class-b2bsk-quotes-admin.php';
			$quotes_admin = new \B2BSalesKit\Modules\Quotes\Admin\B2BSK_Quotes_Admin();
			$quotes_admin->init();
		} else {
			// Initialize frontend interface
			require_once __DIR__ . '/frontend/class-b2bsk-quotes-frontend.php';
			$quotes_frontend = new \B2BSalesKit\Modules\Quotes\Frontend\B2BSK_Quotes_Frontend();
			$quotes_frontend->init();
		}
	}

	/**
	 * Setup quote forms and basic functionality.
	 */
	private function setup_quote_forms() {
		$this->init_hooks();
		$this->register_shortcode();
		$this->setup_cart_analysis();
	}

	/**
	 * Setup intelligent cart analysis for quote strategies.
	 */
	private function setup_cart_analysis() {
		// Hook into cart to analyze quote requirements
		add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'analyze_cart_for_quotes' ) );
		
		// Cart button modifications
		add_filter( 'woocommerce_proceed_to_checkout_button_text', array( $this, 'modify_checkout_button_text' ) );
		add_action( 'woocommerce_proceed_to_checkout', array( $this, 'handle_quote_only_checkout' ), 5 );
		
		// Handle cart modifications based on quote requirements (early)
		add_action( 'template_redirect', array( $this, 'setup_cart_display_mode' ), 5 );
		
		// Add quote button for mixed carts (after cart totals section)
		add_action( 'woocommerce_after_cart_totals', array( $this, 'add_cart_quote_button' ), 10 );
		
		// Filter to hide checkout button for quote-only carts
		add_filter( 'woocommerce_cart_needs_payment', array( $this, 'modify_cart_needs_payment_for_quotes' ), 10, 2 );
	}

	/**
	 * Setup conditional integrations with other modules.
	 */
	private function setup_conditional_integrations() {
		// Enhanced functionality with groups
		if ( $this->is_module_active( 'groups' ) ) {
			add_action( 'b2bsk_quote_request_created', array( $this, 'add_group_context' ) );
			add_filter( 'b2bsk_quote_notification_recipients', array( $this, 'add_group_admins' ) );
		}
		
		// Integration with pricing module
		if ( $this->is_module_active( 'dynamic_rules' ) ) {
			add_filter( 'b2bsk_quote_pricing', array( $this, 'apply_group_pricing' ) );
		}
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
			'groups' => 'B2BSK_Groups_Module',
			'dynamic_rules' => 'B2BSK_Dynamic_Rules_Module',
		);
		
		return isset( $class_map[ $module_id ] ) && class_exists( $class_map[ $module_id ] );
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Frontend filters for quote functionality
		add_filter( 'woocommerce_product_single_add_to_cart_text', array( $this, 'modify_add_to_cart_text' ), 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'modify_add_to_cart_text' ), 10, 2 );
		
		// Product page quote button injection (after add to cart button at priority 30)
		add_action( 'woocommerce_single_product_summary', array( $this, 'add_product_quote_button' ), 31 );
		
		// Cart page modifications - handled by smart cart analysis trait
		add_filter( 'woocommerce_cart_item_price', array( $this, 'modify_cart_item_price_for_quotes' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'modify_cart_item_subtotal_for_quotes' ), 10, 3 );
		add_filter( 'woocommerce_cart_subtotal', array( $this, 'modify_cart_subtotal_for_quotes' ), 10, 3 );
		add_filter( 'woocommerce_cart_total', array( $this, 'modify_cart_total_for_quotes' ) );
		
		// AJAX handlers
		add_action( 'wp_ajax_b2b_sales_kit_submit_quote_request', array( $this, 'handle_quote_submission' ) );
		add_action( 'wp_ajax_nopriv_b2b_sales_kit_submit_quote_request', array( $this, 'handle_quote_submission' ) );
		add_action( 'wp_ajax_b2b_sales_kit_submit_product_quote', array( $this, 'handle_product_quote_submission' ) );
		add_action( 'wp_ajax_nopriv_b2b_sales_kit_submit_product_quote', array( $this, 'handle_product_quote_submission' ) );
		add_action( 'wp_ajax_b2b_sales_kit_smart_quote_submission', array( $this, 'handle_smart_quote_submission' ) );
		add_action( 'wp_ajax_nopriv_b2b_sales_kit_smart_quote_submission', array( $this, 'handle_smart_quote_submission' ) );
		add_action( 'wp_ajax_b2b_sales_kit_create_order_from_quote', array( $this, 'handle_create_order_from_quote' ) );
		
		// Enqueue scripts
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Register shortcode for standalone quote form.
	 */
	private function register_shortcode() {
		add_shortcode( 'b2bsk_quote_request_form', array( $this, 'render_quote_form_shortcode' ) );
	}

	/**
	 * Modify add to cart button text based on quote rules.
	 *
	 * @param string     $text    Button text.
	 * @param WC_Product $product Product object.
	 * @return string Modified button text.
	 */
	public function modify_add_to_cart_text( $text, $product ) {
		if ( ! $product ) {
			return $text;
		}

		$user_id = get_current_user_id();
		$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array() );
		
		$has_quote_only_mode = in_array( 'quote_only_checkout', $integration_modes, true );
		$has_product_buttons = in_array( 'product_buttons', $integration_modes, true );
		
		// Only modify add to cart text if Quote-Only Checkout Mode is enabled
		if ( ! $has_quote_only_mode ) {
			return $text; // Normal "Add to Cart" behavior
		}
		
		// Check if quotes apply to this product/user
		if ( $this->should_show_quote_button( $product->get_id(), $user_id ) ) {
			// Use setting for cart-building button text
			return $this->get_quote_setting( 'quote_cart_button_text', __( 'Add to Quote', 'b2b-sales-kit' ) );
		}

		return $text;
	}

	/**
	 * Add quote button to product page.
	 */
	public function add_product_quote_button() {
		global $product;
		
		if ( ! $product ) {
			return;
		}
		
		$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array() );
		$has_product_buttons = in_array( 'product_buttons', $integration_modes, true );
		$has_quote_only_mode = in_array( 'quote_only_checkout', $integration_modes, true );
		
		// Only show quote button if Product Page Quote Buttons mode is enabled
		if ( ! $has_product_buttons ) {
			return;
		}
		
		$user_id = get_current_user_id();
		$should_show = $this->should_show_quote_button( $product->get_id(), $user_id );
		
		if ( ! $should_show ) {
			return;
		}
		
		// Use setting for single product quote button text
		$quote_button_text = $this->get_quote_setting( 'quote_button_text', __( 'Request Quote', 'b2b-sales-kit' ) );
		
		// Always redirect to smart quote page (no modal fallback)
		$quote_url = add_query_arg( array(
			'product' => $product->get_id(),
			'qty' => 1
		), home_url( '/request-quote/' ) );
		
		?>
		<div class="b2bsk-product-quote-buttons">
			<a href="<?php echo esc_url( $quote_url ); ?>" 
			   class="b2bsk-quote-button button" 
			   style="background: #666; border-color: #666; color: white; margin-top: 10px; display: inline-block;">
				<?php echo esc_html( $quote_button_text ); ?>
			</a>
		</div>
		
		<style>
		.b2bsk-product-quote-buttons {
			margin-top: 10px;
		}
		
		.b2bsk-quote-button:hover {
			background: #555 !important;
			border-color: #555 !important;
			color: white !important;
		}
		
		/* Try to display alongside cart button when possible */
		.single-product .summary .cart {
			display: flex;
			flex-wrap: wrap;
			gap: 10px;
			align-items: flex-start;
		}
		
		.single-product .summary .cart .b2bsk-product-quote-buttons {
			margin-top: 0;
		}
		</style>
		<?php
	}

	/**
	 * Check if quote button should be shown for product/user.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id    User ID.
	 * @return bool Whether to show quote button.
	 */
	private function should_show_quote_button( $product_id, $user_id ) {
		// First check for applicable dynamic rules - these override all other settings
		$has_dynamic_rules = false;
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$helper = b2bsk()->get_core()->get_helper();
			if ( $helper && method_exists( $helper, 'get_applicable_rules' ) ) {
				try {
					$rules = $helper->get_applicable_rules( 'quotes_on_specific_products', array(
						'product_id' => $product_id,
						'user_id'    => $user_id,
					) );
					if ( ! empty( $rules ) ) {
						$has_dynamic_rules = true;
					}
				} catch ( Exception $e ) {
					// Log error but continue with fallback logic
					error_log( 'B2B Sales Kit Quote System Error in should_show_quote_button: ' . $e->getMessage() );
				}
			}
		}
		
		// If dynamic rules force quotes on this product, always show quote button
		if ( $has_dynamic_rules ) {
			return true;
		}
		
		// Check product-specific meta for quote requirement
		$product_requires_quote = get_post_meta( $product_id, '_b2bsk_requires_quote', true );
		if ( $product_requires_quote === 'yes' ) {
			return true;
		}
		
		// Debug logging
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit should_show_quote_button Debug: ' . print_r( array(
				'product_id' => $product_id,
				'user_id' => $user_id,
				'has_dynamic_rules' => $has_dynamic_rules,
				'product_requires_quote' => $product_requires_quote,
				'final_result' => false
			), true ) );
		}
		
		// No quote required for this specific product
		return false;
	}

	/**
	 * Check if prices should be hidden for product/user.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id    User ID.
	 * @return bool Whether to hide prices.
	 */
	private function should_hide_prices_for_product( $product_id, $user_id ) {
		// Check global setting first
		$hide_prices_setting = $this->get_quote_setting( 'hide_prices_for_quote_products', 'no' );
		if ( $hide_prices_setting === 'yes' ) {
			return true;
		}
		
		// Check for applicable hide price rules
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			return false;
		}

		$helper = b2bsk()->get_core()->get_helper();
		if ( ! $helper || ! method_exists( $helper, 'get_applicable_rules' ) ) {
			return false;
		}

		try {
			$rules = $helper->get_applicable_rules( 'hide_prices', array(
				'product_id' => $product_id,
				'user_id'    => $user_id,
			) );
			return ! empty( $rules );
		} catch ( Exception $e ) {
			// Log error and default to false
			error_log( 'B2B Sales Kit Quote System Error in should_hide_prices_for_product: ' . $e->getMessage() );
			return false;
		}
	}

	/**
	 * Analyze cart quote status and determine strategy.
	 *
	 * @return array Cart analysis with strategy.
	 */
	private function analyze_cart_quote_status() {
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			return array(
				'total_items' => 0,
				'quote_items' => 0,
				'regular_items' => 0,
				'is_mixed' => false,
				'is_quote_only' => false,
				'is_regular_only' => true,
				'strategy' => 'normal_checkout'
			);
		}

		$cart_contents = WC()->cart->get_cart();
		$user_id = get_current_user_id();
		$total_items = 0;
		$quote_items = 0;
		$regular_items = 0;

		foreach ( $cart_contents as $cart_item ) {
			$total_items++;
			$product_id = $cart_item['product_id'];
			
			// Check if this product requires quotes AND has prices hidden
			$requires_quote = $this->should_show_quote_button( $product_id, $user_id );
			$prices_hidden = $this->should_hide_prices_for_product( $product_id, $user_id );
			
			if ( $requires_quote && $prices_hidden ) {
				$quote_items++;
			} else {
				$regular_items++;
			}
		}

		$is_quote_only = $quote_items > 0 && $regular_items === 0;
		$is_mixed = $quote_items > 0 && $regular_items > 0;
		$is_regular_only = $quote_items === 0 && $regular_items > 0;

		// Determine strategy based on analysis and settings
		$strategy = $this->get_cart_quote_strategy( $is_quote_only, $is_mixed, $is_regular_only );

		return array(
			'total_items' => $total_items,
			'quote_items' => $quote_items,
			'regular_items' => $regular_items,
			'is_mixed' => $is_mixed,
			'is_quote_only' => $is_quote_only,
			'is_regular_only' => $is_regular_only,
			'strategy' => $strategy
		);
	}

	/**
	 * Get cart quote strategy based on analysis and settings.
	 *
	 * @param bool $is_quote_only Whether cart contains only quote items.
	 * @param bool $is_mixed      Whether cart contains mixed items.
	 * @param bool $is_regular_only Whether cart contains only regular items.
	 * @return string Strategy to use.
	 */
	private function get_cart_quote_strategy( $is_quote_only, $is_mixed, $is_regular_only ) {
		$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array( 'product_buttons' ) );
		
		// Only Quote-Only Checkout Mode should force the quote flow
		if ( $is_quote_only && in_array( 'quote_only_checkout', $integration_modes, true ) ) {
			$redirect_enabled = $this->get_quote_setting( 'redirect_quote_only_carts', 'yes' );
			if ( $redirect_enabled === 'yes' ) {
				return 'redirect_to_smart_page';
			} else {
				return 'show_inline_quote_form';
			}
		} else {
			// Cart Quote Option mode only shows secondary button, doesn't force quote flow
			return 'normal_checkout';
		}
	}

	/**
	 * Check if cart should be replaced with quote system (legacy method).
	 *
	 * @return bool Whether to replace cart with quote.
	 */
	private function should_replace_cart_with_quote() {
		$analysis = $this->analyze_cart_quote_status();
		return $analysis['strategy'] === 'redirect_to_smart_page' || $analysis['strategy'] === 'show_inline_quote_form';
	}

	/**
	 * Check if cart contains quote-only products.
	 *
	 * @return bool Whether cart contains quote-only products.
	 */
	private function cart_contains_quote_only_products() {
		if ( ! WC()->cart ) {
			return false;
		}

		$cart_contents = WC()->cart->get_cart();
		if ( empty( $cart_contents ) ) {
			return false;
		}

		$user_id = get_current_user_id();
		$quote_only_count = 0;
		$total_items = 0;

		foreach ( $cart_contents as $cart_item ) {
			$total_items++;
			$product_id = $cart_item['product_id'];
			
			// Check if this specific product requires quotes AND has prices hidden
			$requires_quote = $this->should_show_quote_button( $product_id, $user_id );
			$prices_hidden = $this->should_hide_prices_for_product( $product_id, $user_id );
			
			// Only count as quote-only if both conditions are met
			if ( $requires_quote && $prices_hidden ) {
				$quote_only_count++;
			}
		}

		// Only return true if ALL items in cart are quote-only
		return $quote_only_count > 0 && $quote_only_count === $total_items;
	}

	/**
	 * Legacy method removed - cart modifications now handled by smart cart analysis trait.
	 */

	// Legacy cart title modification removed

	// Legacy checkout button removal method removed

	// Legacy add_quote_form_to_cart method removed - now handled by smart quote page

	/**
	 * Render custom quote fields in form.
	 */
	private function render_custom_quote_fields() {
		// Get custom quote fields - will be implemented when custom fields module is created
		$fields = $this->get_custom_quote_fields();
		
		if ( empty( $fields ) ) {
			return;
		}
		
		foreach ( $fields as $field ) {
			if ( ! $this->is_field_visible_to_user( $field ) ) {
				continue;
			}
			
			echo '<div class="form-row">';
			$this->render_quote_field( $field );
			echo '</div>';
		}
	}

	/**
	 * Get custom quote fields.
	 *
	 * @return array Custom quote fields.
	 */
	private function get_custom_quote_fields() {
		// Placeholder - will be implemented when custom fields module is created
		return array();
	}

	/**
	 * Check if field is visible to current user.
	 *
	 * @param array $field Field data.
	 * @return bool Whether field is visible.
	 */
	private function is_field_visible_to_user( $field ) {
		// Placeholder - will be implemented when custom fields module is created
		return true;
	}

	/**
	 * Render individual quote field.
	 *
	 * @param array $field Field data.
	 */
	private function render_quote_field( $field ) {
		// Placeholder - will be implemented when custom fields module is created
	}

	/**
	 * Modify cart item price display for quotes.
	 *
	 * @param string $price      Price HTML.
	 * @param array  $cart_item  Cart item data.
	 * @param string $cart_item_key Cart item key.
	 * @return string Modified price HTML.
	 */
	public function modify_cart_item_price_for_quotes( $price, $cart_item, $cart_item_key ) {
		// Don't modify prices on checkout page
		if ( is_checkout() ) {
			return $price;
		}
		
		// Only modify prices if Quote-Only Checkout Mode is enabled
		$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array() );
		if ( ! in_array( 'quote_only_checkout', $integration_modes, true ) ) {
			return $price;
		}
		
		if ( $this->should_replace_cart_with_quote() || $this->cart_contains_quote_only_products() ) {
			return '<span class="quote-price">' . esc_html__( 'To be quoted', 'b2b-sales-kit' ) . '</span>';
		}
		
		return $price;
	}

	/**
	 * Modify cart item subtotal display for quotes.
	 *
	 * @param string $subtotal   Subtotal HTML.
	 * @param array  $cart_item  Cart item data.
	 * @param string $cart_item_key Cart item key.
	 * @return string Modified subtotal HTML.
	 */
	public function modify_cart_item_subtotal_for_quotes( $subtotal, $cart_item, $cart_item_key ) {
		// Don't modify prices on checkout page
		if ( is_checkout() ) {
			return $subtotal;
		}
		
		// Only modify prices if Quote-Only Checkout Mode is enabled
		$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array() );
		if ( ! in_array( 'quote_only_checkout', $integration_modes, true ) ) {
			return $subtotal;
		}
		
		if ( $this->should_replace_cart_with_quote() || $this->cart_contains_quote_only_products() ) {
			return '<span class="quote-price">' . esc_html__( 'To be quoted', 'b2b-sales-kit' ) . '</span>';
		}
		
		return $subtotal;
	}

	/**
	 * Modify cart subtotal display for quotes.
	 *
	 * @param string $subtotal Subtotal HTML.
	 * @param float  $compound_tax_amounts Compound tax amounts.
	 * @param object $cart     Cart object.
	 * @return string Modified subtotal HTML.
	 */
	public function modify_cart_subtotal_for_quotes( $subtotal, $compound_tax_amounts, $cart ) {
		// Don't modify prices on checkout page
		if ( is_checkout() ) {
			return $subtotal;
		}
		
		// Only modify prices if Quote-Only Checkout Mode is enabled
		$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array() );
		if ( ! in_array( 'quote_only_checkout', $integration_modes, true ) ) {
			return $subtotal;
		}
		
		if ( $this->should_replace_cart_with_quote() || $this->cart_contains_quote_only_products() ) {
			return '<span class="quote-price">' . esc_html__( 'To be quoted', 'b2b-sales-kit' ) . '</span>';
		}
		
		return $subtotal;
	}

	/**
	 * Modify cart total display for quotes.
	 *
	 * @param string $total Total HTML.
	 * @return string Modified total HTML.
	 */
	public function modify_cart_total_for_quotes( $total ) {
		// Don't modify prices on checkout page
		if ( is_checkout() ) {
			return $total;
		}
		
		// Only modify prices if Quote-Only Checkout Mode is enabled
		$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array() );
		if ( ! in_array( 'quote_only_checkout', $integration_modes, true ) ) {
			return $total;
		}
		
		if ( $this->should_replace_cart_with_quote() || $this->cart_contains_quote_only_products() ) {
			return '<span class="quote-price">' . esc_html__( 'To be quoted', 'b2b-sales-kit' ) . '</span>';
		}
		
		return $total;
	}

	/**
	 * Enforce AJAX quote submission rate limiting.
	 *
	 * @param string $context Rate limit context key.
	 * @return true|WP_Error
	 */
	private function enforce_quote_rate_limit( $context = 'default' ) {
		$is_guest = ! is_user_logged_in();
		$max_requests = (int) apply_filters( 'b2bsk_quote_ajax_rate_limit_max_requests', 8, $context, $is_guest );
		$window_seconds = (int) apply_filters( 'b2bsk_quote_ajax_rate_limit_window_seconds', 5 * MINUTE_IN_SECONDS, $context, $is_guest );

		if ( $max_requests <= 0 || $window_seconds <= 0 ) {
			return true;
		}

		$identity = $this->get_quote_rate_limit_identity();
		$transient_key = 'b2b_sales_kit_quote_rl_' . md5( $context . '|' . $identity );
		$request_count = (int) get_transient( $transient_key );

		if ( $request_count >= $max_requests ) {
			return new \WP_Error(
				'b2bsk_quote_rate_limited',
				__( 'Too many quote requests. Please wait a few minutes and try again.', 'b2b-sales-kit' )
			);
		}

		set_transient( $transient_key, $request_count + 1, $window_seconds );

		return true;
	}

	/**
	 * Build a stable rate-limit identity for quote AJAX requests.
	 *
	 * @return string
	 */
	private function get_quote_rate_limit_identity() {
		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			return 'user:' . (string) $user_id;
		}

		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$user_agent = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );

		if ( empty( $ip ) && empty( $user_agent ) ) {
			$guest_cookie = sanitize_text_field( wp_unslash( $_COOKIE['woocommerce_cart_hash'] ?? '' ) );
			return 'guest:' . md5( $guest_cookie );
		}

		return 'guest:' . md5( $ip . '|' . $user_agent );
	}

	/**
	 * Handle quote request submission.
	 */
	public function handle_quote_submission() {
		// Verify nonce
		if ( ! isset( $_POST['b2bsk_quote_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_quote_nonce'], 'b2bsk_quote_req' ) ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check if guest quotes are allowed
		$current_user_id = get_current_user_id();
		$guest_quotes_enabled = $this->get_quote_setting( 'enable_guest_quotes', 'no' );
		
		if ( ! $current_user_id && $guest_quotes_enabled !== 'yes' ) {
			wp_send_json_error( __( 'You must be logged in to request quotes.', 'b2b-sales-kit' ) );
		}

		$rate_limit_result = $this->enforce_quote_rate_limit( 'cart_quote_submission' );
		if ( is_wp_error( $rate_limit_result ) ) {
			wp_send_json_error( $rate_limit_result->get_error_message() );
		}

		// Sanitize and validate inputs
		$name = sanitize_text_field( $_POST['quote_name'] ?? '' );
		$email = sanitize_email( $_POST['quote_email'] ?? '' );
		$message = sanitize_textarea_field( $_POST['quote_message'] ?? '' );

		if ( empty( $name ) || empty( $email ) ) {
			wp_send_json_error( __( 'Name and email are required.', 'b2b-sales-kit' ) );
		}

		if ( ! is_email( $email ) ) {
			wp_send_json_error( __( 'Please provide a valid email address.', 'b2b-sales-kit' ) );
		}

		// Check if message is required
		$message_required = $this->get_quote_setting( 'require_message_field', 'yes' );
		if ( $message_required === 'yes' && empty( $message ) ) {
			wp_send_json_error( __( 'Please provide a message describing your quote request.', 'b2b-sales-kit' ) );
		}

		// Get cart contents
		$cart_items = array();
		if ( WC()->cart && ! WC()->cart->is_empty() ) {
			foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
				$product = $cart_item['data'];
				$cart_items[] = array(
					'product_id'   => $cart_item['product_id'],
					'variation_id' => $cart_item['variation_id'] ?? 0,
					'quantity'     => $cart_item['quantity'],
					'product_name' => $product->get_name(),
					'price'        => $product->get_price(),
					'total'        => $cart_item['line_total'],
					'data'         => $cart_item,
				);
			}
		}

		// Prepare quote data for new CPT
		$quote_data = array(
			'user_id'         => get_current_user_id(),
			'user_name'       => $name,
			'user_email'      => $email,
			'initial_message' => $message,
			'items'           => $cart_items,
		);

		// Add group context if groups module is active
		if ( $this->is_module_active( 'groups' ) ) {
			$user_id = get_current_user_id();
			if ( $user_id && function_exists('b2bsk') && method_exists( b2bsk(), 'helper' ) ) {
				$user_group = b2bsk()->get_core()->get_helper()->get_user_group( $user_id );
				if ( $user_group ) {
					$quote_data['group_id'] = $user_group;
				}
			}
		}

		// Process custom fields
		$quote_data['custom_fields'] = $this->get_custom_quote_fields_data();

		// Create quote request using new CPT
		$quote_id = B2BSK_Quote_Request_CPT::create_quote_request( $quote_data );

		if ( is_wp_error( $quote_id ) ) {
			wp_send_json_error( __( 'Failed to create quote request. Please try again.', 'b2b-sales-kit' ) );
		}

		// Send email notifications
		$this->send_quote_request_emails( $quote_id, $name, $email, $message, $cart_items );

		// Clear cart based on settings
		$clear_cart = $this->get_quote_setting( 'clear_cart_after_quote', 'yes' );
		if ( $clear_cart === 'yes' || $this->should_replace_cart_with_quote() ) {
			WC()->cart->empty_cart();
		}

		$success_message = $this->get_quote_setting( 'quote_success_message', __( 'Your quote request has been submitted successfully. We will get back to you soon!', 'b2b-sales-kit' ) );
		
		wp_send_json_success( array(
			'message'  => $success_message,
			'quote_id' => $quote_id,
		) );
	}

	/**
	 * Handle product-specific quote submission.
	 */
	public function handle_product_quote_submission() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_quote_req' ) ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check if guest quotes are allowed
		$current_user_id = get_current_user_id();
		$guest_quotes_enabled = $this->get_quote_setting( 'enable_guest_quotes', 'no' );
		
		if ( ! $current_user_id && $guest_quotes_enabled !== 'yes' ) {
			wp_send_json_error( __( 'You must be logged in to request quotes.', 'b2b-sales-kit' ) );
		}

		$rate_limit_result = $this->enforce_quote_rate_limit( 'product_quote_submission' );
		if ( is_wp_error( $rate_limit_result ) ) {
			wp_send_json_error( $rate_limit_result->get_error_message() );
		}

		// Sanitize and validate inputs
		$product_id = absint( $_POST['product_id'] ?? 0 );
		$product_name = sanitize_text_field( $_POST['product_name'] ?? '' );
		$quantity = absint( $_POST['quantity'] ?? 1 );
		$name = sanitize_text_field( $_POST['name'] ?? '' );
		$email = sanitize_email( $_POST['email'] ?? '' );
		$message = sanitize_textarea_field( $_POST['message'] ?? '' );

		if ( ! $product_id ) {
			wp_send_json_error( __( 'Invalid product selected.', 'b2b-sales-kit' ) );
		}

		if ( empty( $name ) || empty( $email ) ) {
			wp_send_json_error( __( 'Name and email are required.', 'b2b-sales-kit' ) );
		}

		if ( ! is_email( $email ) ) {
			wp_send_json_error( __( 'Please provide a valid email address.', 'b2b-sales-kit' ) );
		}

		// Check if message is required
		$message_required = $this->get_quote_setting( 'require_message_field', 'yes' );
		if ( $message_required === 'yes' && empty( $message ) ) {
			wp_send_json_error( __( 'Please provide a message describing your quote request.', 'b2b-sales-kit' ) );
		}

		// Create quote items array for the product
		$cart_items = array();
		$product = wc_get_product( $product_id );
		if ( $product ) {
			$cart_items[] = array(
				'product_id'   => $product_id,
				'variation_id' => 0,
				'quantity'     => $quantity,
				'product_name' => $product->get_name(),
				'price'        => $product->get_price(),
				'total'        => $product->get_price() * $quantity,
				'data'         => array(),
			);
		}

		// Prepare quote data
		$quote_data = array(
			'user_id'         => $current_user_id,
			'user_name'       => $name,
			'user_email'      => $email,
			'initial_message' => $message,
			'items'           => $cart_items,
		);

		// Add group context if groups module is active
		if ( $this->is_module_active( 'groups' ) && $current_user_id ) {
			if ( function_exists('b2bsk') && method_exists( b2bsk(), 'helper' ) ) {
				$user_group = b2bsk()->get_core()->get_helper()->get_user_group( $current_user_id );
				if ( $user_group ) {
					$quote_data['group_id'] = $user_group;
				}
			}
		}

		// Create quote request using CPT
		$quote_id = B2BSK_Quote_Request_CPT::create_quote_request( $quote_data );

		if ( is_wp_error( $quote_id ) ) {
			wp_send_json_error( __( 'Failed to create quote request. Please try again.', 'b2b-sales-kit' ) );
		}

		// Send email notifications
		$this->send_quote_request_emails( $quote_id, $name, $email, $message, $cart_items );

		$success_message = $this->get_quote_setting( 'quote_success_message', __( 'Your quote request has been submitted successfully. We will get back to you soon!', 'b2b-sales-kit' ) );
		
		wp_send_json_success( array(
			'message'  => $success_message,
			'quote_id' => $quote_id,
		) );
	}

	/**
	 * Handle smart quote page form submission.
	 */
	public function handle_smart_quote_submission() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_smart_quote' ) ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check if guest quotes are allowed
		$current_user_id = get_current_user_id();
		$guest_quotes_enabled = $this->get_quote_setting( 'enable_guest_quotes', 'no' );
		
		if ( ! $current_user_id && $guest_quotes_enabled !== 'yes' ) {
			wp_send_json_error( __( 'You must be logged in to request quotes.', 'b2b-sales-kit' ) );
		}

		$rate_limit_result = $this->enforce_quote_rate_limit( 'smart_quote_submission' );
		if ( is_wp_error( $rate_limit_result ) ) {
			wp_send_json_error( $rate_limit_result->get_error_message() );
		}

		// Sanitize and validate inputs
		$name = sanitize_text_field( $_POST['name'] ?? '' );
		$email = sanitize_email( $_POST['email'] ?? '' );
		$company = sanitize_text_field( $_POST['company'] ?? '' );
		$message = sanitize_textarea_field( $_POST['message'] ?? '' );
		$context = sanitize_text_field( $_POST['quote_context'] ?? 'general' );
		$items_json = wp_unslash( $_POST['quote_items'] ?? '' ); // Don't sanitize JSON data

		if ( empty( $name ) || empty( $email ) ) {
			wp_send_json_error( __( 'Name and email are required.', 'b2b-sales-kit' ) );
		}

		if ( ! is_email( $email ) ) {
			wp_send_json_error( __( 'Please provide a valid email address.', 'b2b-sales-kit' ) );
		}

		// Check if message is required
		$message_required = $this->get_quote_setting( 'require_message_field', 'yes' );
		if ( $message_required === 'yes' && empty( $message ) ) {
			wp_send_json_error( __( 'Please provide a message describing your quote request.', 'b2b-sales-kit' ) );
		}

		// Parse items from JSON
		$items = array();
		if ( ! empty( $items_json ) ) {
			$decoded_items = json_decode( $items_json, true );
			if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded_items ) ) {
				$items = $decoded_items;
			} else {
				// Log JSON parsing error for debugging
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'B2B Sales Kit JSON Decode Error: ' . json_last_error_msg() );
					error_log( 'JSON string length: ' . strlen( $items_json ) );
					error_log( 'JSON string sample: ' . substr( $items_json, 0, 200 ) );
				}
			}
		}

		// Enhance items data if needed
		$enhanced_items = array();
		foreach ( $items as $item ) {
			if ( isset( $item['product_id'] ) ) {
				$product = wc_get_product( $item['product_id'] );
				
				// Build quote item data - prefer submitted cart data over current product data
				$quote_item = array(
					'product_id'   => $item['product_id'],
					'variation_id' => $item['variation_id'] ?? 0,
					'quantity'     => $item['quantity'] ?? 1,
					'product_name' => $item['product_name'] ?? ($product ? $product->get_name() : __('Unknown Product', 'b2b-sales-kit')),
					'price'        => $item['price'] ?? ($product ? $product->get_price() : 0),
					'total'        => $item['total'] ?? (($item['price'] ?? 0) * ($item['quantity'] ?? 1)),
					'data'         => $item,
				);
				
				// Add current product data for reference if product still exists
				if ( $product ) {
					$quote_item['current_price'] = $product->get_price();
					$quote_item['product_status'] = $product->get_status();
				} else {
					$quote_item['current_price'] = 0;
					$quote_item['product_status'] = 'not_found';
				}
				
				$enhanced_items[] = $quote_item;
			}
		}

		// Prepare quote data
		$quote_data = array(
			'user_id'         => $current_user_id,
			'user_name'       => $name,
			'user_email'      => $email,
			'user_company'    => $company,
			'initial_message' => $message,
			'items'           => $enhanced_items,
			'context'         => $context,
		);
		

		// Add group context if groups module is active
		if ( $this->is_module_active( 'groups' ) && $current_user_id ) {
			if ( function_exists('b2bsk') && method_exists( b2bsk(), 'helper' ) ) {
				$user_group = b2bsk()->get_core()->get_helper()->get_user_group( $current_user_id );
				if ( $user_group ) {
					$quote_data['group_id'] = $user_group;
				}
			}
		}

		// Create quote request using CPT
		require_once __DIR__ . '/class-b2bsk-quote-request-cpt.php';
		$quote_id = B2BSK_Quote_Request_CPT::create_quote_request( $quote_data );

		if ( is_wp_error( $quote_id ) ) {
			wp_send_json_error( __( 'Failed to create quote request. Please try again.', 'b2b-sales-kit' ) );
		}

		// Process address fields
		$address_data = $this->process_address_fields( $quote_id, $_POST );
		
		// Validate addresses
		foreach ( $address_data as $type => $address ) {
			$validation_result = $this->validate_address_data( $address, $type );
			if ( is_wp_error( $validation_result ) ) {
				wp_send_json_error( $validation_result->get_error_message() );
			}
		}

		// Process custom fields (existing functionality)
		$custom_fields_data = $this->get_custom_quote_fields_data();
		if ( ! empty( $custom_fields_data ) ) {
			update_post_meta( $quote_id, '_b2bsk_quote_custom_fields', $custom_fields_data );
		}

		// Send email notifications
		$this->send_quote_request_emails( $quote_id, $name, $email, $message, $enhanced_items );

		$success_message = $this->get_quote_setting( 'quote_success_message', __( 'Your quote request has been submitted successfully. We will get back to you soon!', 'b2b-sales-kit' ) );
		
		wp_send_json_success( array(
			'message'  => $success_message,
			'quote_id' => $quote_id,
			'context'  => $context,
		) );
	}

	/**
	 * Handle AJAX request to create order from quote.
	 */
	public function handle_create_order_from_quote() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_create_order_from_quote' ) ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check permissions
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'You do not have permission to create orders.', 'b2b-sales-kit' ) );
		}

		// Validate quote ID
		$quote_id = absint( $_POST['quote_id'] ?? 0 );
		if ( ! $quote_id ) {
			wp_send_json_error( __( 'Invalid quote ID.', 'b2b-sales-kit' ) );
		}

		// Check if quote exists
		$quote = get_post( $quote_id );
		if ( ! $quote || 'b2bsk_quote_req' !== $quote->post_type ) {
			wp_send_json_error( __( 'Quote not found.', 'b2b-sales-kit' ) );
		}

		// Check if order already exists
		$existing_order_id = get_post_meta( $quote_id, '_b2bsk_quote_order_id', true );
		if ( $existing_order_id ) {
			$order = wc_get_order( $existing_order_id );
			if ( $order ) {
				wp_send_json_error( sprintf( 
					__( 'Order already exists: %s', 'b2b-sales-kit' ), 
					'<a href="' . admin_url( 'post.php?post=' . $existing_order_id . '&action=edit' ) . '">#' . $order->get_order_number() . '</a>'
				) );
			}
		}

		// Create order from quote
		$order = $this->create_order_from_quote( $quote_id, true );

		if ( is_wp_error( $order ) ) {
			wp_send_json_error( $order->get_error_message() );
		}

		// Success response
		wp_send_json_success( array(
			'message' => __( 'Order created successfully!', 'b2b-sales-kit' ),
			'order_id' => $order->get_id(),
			'order_number' => $order->get_order_number(),
			'edit_url' => admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' ),
		) );
	}

	/**
	 * Process address fields from quote submission.
	 *
	 * @param int $quote_id Quote ID.
	 * @param array $post_data Form submission data.
	 * @return array Processed address data.
	 */
	private function process_address_fields( $quote_id, $post_data ) {
		$address_data = array();
		
		// Get quote fields module
		$quote_fields_module = $this->get_quote_fields_module();
		if ( ! $quote_fields_module ) {
			return $address_data;
		}
		
		// Process each address type
		foreach ( array( 'billing', 'shipping', 'company' ) as $type ) {
			$address_fields = $quote_fields_module->get_wc_address_fields( $type );
			$address_data[ $type ] = array();
			
			foreach ( $address_fields as $field_key => $field_config ) {
				$post_key = 'address_' . $type . '_' . str_replace( $type . '_', '', $field_key );
				
				if ( isset( $post_data[ $post_key ] ) ) {
					$clean_key = str_replace( $type . '_', '', $field_key );
					$address_data[ $type ][ $clean_key ] = sanitize_text_field( $post_data[ $post_key ] );
				}
			}
			
			// Only store if we have meaningful data
			if ( ! empty( array_filter( $address_data[ $type ] ) ) ) {
				update_post_meta( $quote_id, '_b2bsk_quote_address_' . $type, $address_data[ $type ] );
			}
		}
		
		return $address_data;
	}

	/**
	 * Validate address data using WooCommerce validation.
	 *
	 * @param array $address_data Address data to validate.
	 * @param string $type Address type.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function validate_address_data( $address_data, $type ) {
		if ( ! function_exists( 'WC' ) ) {
			return true;
		}
		
		$errors = array();
		
		// Use WooCommerce validation
		if ( isset( $address_data['postcode'] ) && isset( $address_data['country'] ) ) {
			if ( ! WC_Validation::is_postcode( $address_data['postcode'], $address_data['country'] ) ) {
				$errors[] = __( 'Invalid postcode format', 'b2b-sales-kit' );
			}
		}
		
		if ( isset( $address_data['email'] ) && ! is_email( $address_data['email'] ) ) {
			$errors[] = __( 'Invalid email address', 'b2b-sales-kit' );
		}
		
		if ( isset( $address_data['phone'] ) && ! WC_Validation::is_phone( $address_data['phone'] ) ) {
			$errors[] = __( 'Invalid phone number', 'b2b-sales-kit' );
		}
		
		if ( ! empty( $errors ) ) {
			return new WP_Error( 'address_validation_failed', implode( ', ', $errors ) );
		}
		
		return true;
	}

	/**
	 * Create WooCommerce order directly from quote.
	 *
	 * @param int $quote_id Quote ID.
	 * @param bool $create_as_draft Create as draft order.
	 * @return WC_Order|WP_Error Order object or error.
	 */
	public function create_order_from_quote( $quote_id, $create_as_draft = true ) {
		require_once __DIR__ . '/class-b2bsk-quote-request-cpt.php';
		$quote_data = B2BSK_Quote_Request_CPT::get_quote_request( $quote_id );
		
		if ( ! $quote_data ) {
			return new WP_Error( 'invalid_quote', __( 'Quote not found', 'b2b-sales-kit' ) );
		}
		
		// Create new WooCommerce order
		$order = wc_create_order( array(
			'customer_id' => $quote_data['user_id'],
			'status' => $create_as_draft ? 'draft' : 'pending'
		) );
		
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		
		// Set address data from quote
		$this->set_order_addresses_from_quote( $order, $quote_id );
		
		// Add products from quote
		foreach ( $quote_data['items'] as $item ) {
			$product = wc_get_product( $item['product_id'] );
			if ( $product ) {
				$order->add_product( $product, $item['quantity'], array(
					'subtotal' => $item['total'],
					'total' => $item['total']
				) );
			}
		}
		
		// Calculate totals and save
		$order->calculate_totals();
		$order->save();
		
		// Link quote to order
		update_post_meta( $quote_id, '_b2bsk_quote_order_id', $order->get_id() );
		update_post_meta( $order->get_id(), '_b2bsk_created_from_quote', $quote_id );
		
		// Update quote status
		B2BSK_Quote_Request_CPT::update_quote_request( $quote_id, array(
			'status' => 'converted_to_order'
		) );
		
		return $order;
	}

	/**
	 * Set order addresses from quote data.
	 *
	 * @param WC_Order $order Order object.
	 * @param int $quote_id Quote ID.
	 */
	private function set_order_addresses_from_quote( $order, $quote_id ) {
		$address_types = array( 'billing', 'shipping', 'company' );
		
		foreach ( $address_types as $type ) {
			$address_data = get_post_meta( $quote_id, '_b2bsk_quote_address_' . $type, true );
			
			if ( ! empty( $address_data ) ) {
				if ( $type === 'billing' ) {
					$order->set_billing_address( $address_data );
				} elseif ( $type === 'shipping' ) {
					$order->set_shipping_address( $address_data );
				} elseif ( $type === 'company' && empty( get_post_meta( $quote_id, '_b2bsk_quote_address_billing', true ) ) ) {
					// Use company address as billing if no billing address provided
					$order->set_billing_address( $address_data );
				}
			}
		}
	}

	/**
	 * Enhanced offer-to-cart conversion with address context.
	 *
	 * @param int $offer_id Offer ID.
	 * @return bool Success status.
	 */
	public function add_offer_to_cart_with_address( $offer_id ) {
		// Get linked quote data
		$quote_id = get_post_meta( $offer_id, '_b2bsk_offer_quote_id', true );
		
		if ( $quote_id ) {
			// Pre-populate cart with address data for faster checkout
			$this->prefill_cart_addresses_from_quote( $quote_id );
		}
		
		// Continue with existing offer-to-cart logic
		return $this->handle_add_offer_to_cart( $offer_id );
	}

	/**
	 * Prefill cart/session with address data from quote.
	 *
	 * @param int $quote_id Quote ID.
	 */
	private function prefill_cart_addresses_from_quote( $quote_id ) {
		if ( ! WC()->session ) {
			return;
		}
		
		$address_types = array( 'billing', 'shipping' );
		
		foreach ( $address_types as $type ) {
			$address_data = get_post_meta( $quote_id, '_b2bsk_quote_address_' . $type, true );
			
			if ( ! empty( $address_data ) ) {
				// Store in session for checkout prefill
				WC()->session->set( 'b2bsk_quote_' . $type . '_address', $address_data );
			}
		}
	}

	/**
	 * Get quote fields module instance.
	 *
	 * @return B2BSK_Module_Quote_Fields|null Quote fields module or null.
	 */
	private function get_quote_fields_module() {
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$quotes_module = b2bsk()->get_core()->get_module( 'quotes' );
			if ( $quotes_module && method_exists( $quotes_module, 'get_module' ) ) {
				return $quotes_module->get_module( 'quote_fields' );
			}
		}
		return null;
	}

	/**
	 * Get custom quote fields data from POST.
	 *
	 * @return array Custom fields data.
	 */
	private function get_custom_quote_fields_data() {
		// Placeholder - will be implemented when custom fields module is created
		$custom_fields_data = array();
		
		// Process any custom fields from $_POST
		$custom_fields = $this->get_custom_quote_fields();
		foreach ( $custom_fields as $field ) {
			$field_name = 'quote_field_' . $field['id'];
			if ( isset( $_POST[ $field_name ] ) ) {
				$custom_fields_data[ $field['id'] ] = sanitize_text_field( $_POST[ $field_name ] );
			}
		}
		
		return $custom_fields_data;
	}

	/**
	 * Send quote request email notifications.
	 *
	 * @param int    $quote_id   Quote request ID.
	 * @param string $name       Customer name.
	 * @param string $email      Customer email.
	 * @param string $message    Quote message.
	 * @param array  $cart_items Cart items.
	 */
	private function send_quote_request_emails( $quote_id, $name, $email, $message, $cart_items ) {
		// Fire action for email system to handle
		do_action( 'b2bsk_new_quote_request_admin', $quote_id );
		do_action( 'b2bsk_quote_request_received_customer', $quote_id );

		// Fallback to basic email if email system is not active
		if ( ! has_action( 'b2bsk_new_quote_request_admin' ) ) {
			// Send admin notification
			$admin_email = $this->get_quote_setting( 'quotes_admin_notification_email', get_option( 'admin_email' ) );
			$admin_subject = sprintf( __( 'New Quote Request from %s', 'b2b-sales-kit' ), $name );
			
			$admin_message = sprintf(
				__( "A new quote request has been submitted:\n\nName: %s\nEmail: %s\nMessage: %s\n\nProducts requested:\n%s\n\nView quote: %s", 'b2b-sales-kit' ),
				$name,
				$email,
				$message,
				$this->format_cart_items_for_email( $cart_items ),
				admin_url( 'post.php?post=' . $quote_id . '&action=edit' )
			);
			
			wp_mail( $admin_email, $admin_subject, $admin_message );

			// Send customer confirmation
			$customer_subject = __( 'Quote Request Received', 'b2b-sales-kit' );
			$customer_message = sprintf(
				__( "Dear %s,\n\nThank you for your quote request. We have received your inquiry and will get back to you soon.\n\nYour request details:\n%s\n\nProducts requested:\n%s\n\nBest regards,\n%s", 'b2b-sales-kit' ),
				$name,
				$message,
				$this->format_cart_items_for_email( $cart_items ),
				get_bloginfo( 'name' )
			);
			
			wp_mail( $email, $customer_subject, $customer_message );
		}
	}

	/**
	 * Format cart items for email display.
	 *
	 * @param array $cart_items Cart items.
	 * @return string Formatted items list.
	 */
	private function format_cart_items_for_email( $cart_items ) {
		if ( empty( $cart_items ) ) {
			return __( 'No specific products (general inquiry)', 'b2b-sales-kit' );
		}
		
		$formatted = '';
		foreach ( $cart_items as $item ) {
			$formatted .= sprintf(
				"- %s (Qty: %d)\n",
				$item['product_name'],
				$item['quantity']
			);
		}
		
		return $formatted;
	}

	/**
	 * Render quote form shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Shortcode output.
	 */
	public function render_quote_form_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'title' => __( 'Request a Quote', 'b2b-sales-kit' ),
		), $atts );
		
		$groups_active = $this->is_module_active( 'groups' );
		
		ob_start();
		?>
		<div class="b2bsk-standalone-quote-form">
			<h3><?php echo esc_html( $atts['title'] ); ?></h3>
			<form id="b2bsk-standalone-quote-form" class="b2bsk-quote-form">
				<?php wp_nonce_field( 'b2bsk_quote_req', 'b2bsk_quote_nonce' ); ?>
				
				<div class="form-row">
					<label for="quote_name"><?php esc_html_e( 'Name', 'b2b-sales-kit' ); ?> <span class="required">*</span></label>
					<input type="text" name="quote_name" id="quote_name" value="<?php echo esc_attr( $this->get_user_display_name() ); ?>" required />
				</div>
				
				<div class="form-row">
					<label for="quote_email"><?php esc_html_e( 'Email', 'b2b-sales-kit' ); ?> <span class="required">*</span></label>
					<input type="email" name="quote_email" id="quote_email" value="<?php echo esc_attr( $this->get_user_email() ); ?>" required />
				</div>
				
				<?php if ( $groups_active ): ?>
					<div class="form-row group-context">
						<?php
						$user_group = '';
						$user_id = get_current_user_id();
						if ( $user_id && function_exists('b2bsk') && method_exists( b2bsk(), 'helper' ) ) {
							$user_group = b2bsk()->get_core()->get_helper()->get_user_group_name( $user_id );
						}
						if ( $user_group ) {
							echo '<p class="group-info">' . 
								 sprintf( esc_html__( 'Requesting as member of: %s', 'b2b-sales-kit' ), esc_html( $user_group ) ) . 
								 '</p>';
						}
						?>
					</div>
				<?php endif; ?>
				
				<div class="form-row">
					<?php 
					$message_required = $this->get_quote_setting( 'require_message_field', 'yes' );
					$required_attr = $message_required === 'yes' ? 'required' : '';
					$required_label = $message_required === 'yes' ? ' <span class="required">*</span>' : '';
					?>
					<label for="quote_message"><?php esc_html_e( 'Describe your needs', 'b2b-sales-kit' ); ?><?php echo $required_label; ?></label>
					<textarea name="quote_message" id="quote_message" rows="6" placeholder="<?php esc_attr_e( 'Please describe what you are looking for...', 'b2b-sales-kit' ); ?>" <?php echo $required_attr; ?>></textarea>
				</div>
				
				<?php
				// Add custom quote fields
				$this->render_custom_quote_fields();
				?>
				
				<div class="form-row">
					<button type="submit" class="button alt"><?php esc_html_e( 'Submit Quote Request', 'b2b-sales-kit' ); ?></button>
				</div>
				
				<div class="b2bsk-quote-response" style="display: none;"></div>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get current user display name.
	 *
	 * @return string User display name.
	 */
	private function get_user_display_name() {
		$user = wp_get_current_user();
		return $user->exists() ? $user->display_name : '';
	}

	/**
	 * Get current user email.
	 *
	 * @return string User email.
	 */
	private function get_user_email() {
		$user = wp_get_current_user();
		return $user->exists() ? $user->user_email : '';
	}

	/**
	 * Enqueue scripts for quote functionality.
	 */
	public function enqueue_scripts() {
		if ( is_cart() || is_product() ) {
			// Enqueue CSS
			wp_enqueue_style(
				'b2bsk-quotes-frontend',
				plugin_dir_url( __FILE__ ) . '/assets/quotes-frontend.css',
				array(),
				'1.0.0'
			);
			
			// Enqueue JavaScript
			wp_enqueue_script(
				'b2bsk-quotes',
				plugin_dir_url( __FILE__ ) . '/assets/quotes.js',
				array( 'jquery' ),
				'1.0.0',
				true
			);
			
			wp_localize_script( 'b2bsk-quotes', 'b2bsk_quotes_ajax', array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_quote_req' ),
				'actions' => array(
					'cart_quote' => 'b2bsk_submit_quote_request',
					'product_quote' => 'b2bsk_submit_product_quote',
				),
				'settings' => array(
					'quote_form_mode' => $this->get_quote_setting( 'quote_form_mode', 'show_option' ),
					'quote_button_text' => $this->get_quote_setting( 'quote_button_text', __( 'Request Quote', 'b2b-sales-kit' ) ),
					'require_message' => $this->get_quote_setting( 'require_message_field', 'yes' ),
				),
				'strings' => array(
					'modal_title' => __( 'Request Quote', 'b2b-sales-kit' ),
					'close' => __( 'Close', 'b2b-sales-kit' ),
					'submit' => __( 'Submit Quote Request', 'b2b-sales-kit' ),
					'name_label' => __( 'Name', 'b2b-sales-kit' ),
					'email_label' => __( 'Email', 'b2b-sales-kit' ),
					'quantity_label' => __( 'Quantity', 'b2b-sales-kit' ),
					'message_label' => __( 'Message', 'b2b-sales-kit' ),
					'loading' => __( 'Submitting...', 'b2b-sales-kit' ),
					'required' => __( 'Required', 'b2b-sales-kit' ),
				),
			) );
		}
	}

	/**
	 * Setup default quote settings.
	 */
	private function setup_default_quote_settings() {
		// Legacy settings - now handled by main settings system
		// Keep for backward compatibility but migrate to new system
		$legacy_settings = get_option( 'b2b_sales_kit_quote_settings', array() );
		
		if ( ! empty( $legacy_settings ) ) {
			// Migrate legacy settings to new system if they exist
			$new_settings = get_option( 'b2b_sales_kit_quotes_settings', array() );
			
			// Only migrate if new settings are empty
			if ( empty( $new_settings ) ) {
				$migrated_settings = array(
					'quote_button_text' => __( 'Request Quote', 'b2b-sales-kit' ),
					'quotes_admin_notification_email' => '',
					'enable_guest_quotes' => 'no',
					'clear_cart_after_quote' => isset( $legacy_settings['quote_cart_integration'] ) ? $legacy_settings['quote_cart_integration'] : 'yes',
					'quote_success_message' => __( 'Your quote request has been submitted successfully. We will get back to you soon!', 'b2b-sales-kit' ),
					'hide_prices_for_quote_products' => 'no',
					'require_message_field' => 'yes',
					'quote_form_mode' => 'show_option',
				);
				
				update_option( 'b2b_sales_kit_quotes_settings', $migrated_settings );
			}
		}
	}

	/**
	 * Get quote settings.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed Setting value.
	 */
	private function get_quote_setting( $key, $default = '' ) {
		$settings = get_option( 'b2b_sales_kit_quotes_settings', array() );
		
		// Debug logging to see what settings we're actually getting
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && $key === 'quote_integration_modes' ) {
			error_log( 'B2B Sales Kit Quote Settings Debug: ' . print_r( array(
				'requested_key' => $key,
				'all_settings' => $settings,
				'key_value' => isset( $settings[ $key ] ) ? $settings[ $key ] : 'NOT_SET',
				'default_used' => isset( $settings[ $key ] ) ? 'no' : 'yes'
			), true ) );
		}
		
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
	}

	/**
	 * Clean up quote-related caches.
	 */
	private function cleanup_quote_caches() {
		// Clear any quote-related transients
		global $wpdb;
		$pattern = 'b2bsk_quote_%';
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
	 * Add group context to quote.
	 *
	 * @param int $quote_id Quote ID.
	 */
	public function add_group_context( $quote_id ) {
		$user_id = get_post_meta( $quote_id, '_b2bsk_quote_user_id', true );
		if ( ! $user_id ) {
			return;
		}

		if ( function_exists('b2bsk') && method_exists( b2bsk(), 'helper' ) ) {
			$user_group = b2bsk()->get_core()->get_helper()->get_user_group( $user_id );
			if ( $user_group ) {
				update_post_meta( $quote_id, '_b2bsk_quote_group_id', $user_group );
			}
		}
	}

	/**
	 * Add group administrators to quote notification recipients.
	 *
	 * @param array $recipients Current recipients.
	 * @param int   $quote_id Quote ID.
	 * @return array Modified recipients.
	 */
	public function add_group_admins( $recipients, $quote_id ) {
		$user_group = get_post_meta( $quote_id, '_b2bsk_quote_group_id', true );
		if ( ! $user_group ) {
			return $recipients;
		}

		// Add logic to get group administrators
		// This would depend on how group administrators are implemented
		return $recipients;
	}

	/**
	 * Apply group pricing to quote.
	 *
	 * @param array $pricing Current pricing.
	 * @param int   $quote_id Quote ID.
	 * @return array Modified pricing.
	 */
	public function apply_group_pricing( $pricing, $quote_id ) {
		$user_group = get_post_meta( $quote_id, '_b2bsk_quote_group_id', true );
		if ( ! $user_group ) {
			return $pricing;
		}

		// Apply group-specific pricing logic
		// This would integrate with the dynamic pricing module
		return $pricing;
	}

	/**
	 * Get the Smart Quote Page instance.
	 *
	 * @return B2BSK_Smart_Quote_Page|null Smart Quote Page instance.
	 */
	public function get_smart_quote_page() {
		return $this->smart_quote_page;
	}
}

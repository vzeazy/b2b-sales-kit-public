<?php
/**
 * Quote Request Module - Cart Analysis Methods
 *
 * Contains the intelligent cart analysis logic for quote strategies.
 * This file extends the main quote module with cart-specific functionality.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Quotes
 */

namespace B2BSalesKit\Modules\Quotes;

/**
 * Trait for quote request cart analysis methods.
 * This should be included in the main B2BSK_Module_Quote_Request class.
 */
trait B2BSK_Quote_Cart_Analysis {

	/**
	 * Analyze cart for quote requirements when cart is loaded.
	 */
	public function analyze_cart_for_quotes() {
		// Ensure WooCommerce is loaded and cart is available
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart || ! WC()->session ) {
			return;
		}

		if ( WC()->cart->is_empty() ) {
			return;
		}

		$analysis = $this->analyze_cart_quote_status();
		$strategy = $this->get_smart_cart_quote_strategy( $analysis );

		// Store analysis results for later use
		WC()->session->set( 'b2bsk_cart_analysis', $analysis );
		WC()->session->set( 'b2bsk_cart_strategy', $strategy );

		// Debug logging
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit Cart Analysis Debug: ' . print_r( array(
				'analysis' => $analysis,
				'strategy' => $strategy,
				'integration_modes' => $this->get_quote_setting( 'quote_integration_modes', array() ),
				'smart_page_enabled' => $this->get_quote_setting( 'enable_smart_page', 'no' )
			), true ) );
		}
	}

	/**
	 * Analyze cart items to determine quote requirements.
	 *
	 * @return array Detailed analysis of cart quote status.
	 */
	private function analyze_cart_quote_status() {
		// Ensure WooCommerce is loaded and cart is available
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return array(
				'total_items'     => 0,
				'quote_items'     => 0,
				'regular_items'   => 0,
				'is_mixed'        => false,
				'is_quote_only'   => false,
				'is_regular_only' => true,
				'quote_products'  => array(),
				'regular_products' => array(),
			);
		}

		$cart = WC()->cart;
		if ( $cart->is_empty() ) {
			return array(
				'total_items'     => 0,
				'quote_items'     => 0,
				'regular_items'   => 0,
				'is_mixed'        => false,
				'is_quote_only'   => false,
				'is_regular_only' => true,
				'quote_products'  => array(),
				'regular_products' => array(),
			);
		}

		$cart_items = $cart->get_cart();
		$total_items = count( $cart_items );
		$quote_items = 0;
		$regular_items = 0;
		$quote_products = array();
		$regular_products = array();
		$user_id = get_current_user_id();

		foreach ( $cart_items as $cart_item_key => $cart_item ) {
			$product_id = $cart_item['product_id'];
			$requires_quote = $this->product_requires_quote( $product_id, $user_id );

			if ( $requires_quote ) {
				$quote_items++;
				$quote_products[] = array(
					'cart_key'    => $cart_item_key,
					'product_id'  => $product_id,
					'product_name' => $cart_item['data']->get_name(),
					'quantity'    => $cart_item['quantity'],
					'price'       => $cart_item['data']->get_price(),
					'total'       => $cart_item['line_total'],
				);
			} else {
				$regular_items++;
				$regular_products[] = array(
					'cart_key'    => $cart_item_key,
					'product_id'  => $product_id,
					'product_name' => $cart_item['data']->get_name(),
					'quantity'    => $cart_item['quantity'],
					'price'       => $cart_item['data']->get_price(),
					'total'       => $cart_item['line_total'],
				);
			}
		}

		$is_quote_only = $quote_items > 0 && $regular_items === 0;
		$is_regular_only = $regular_items > 0 && $quote_items === 0;
		$is_mixed = $quote_items > 0 && $regular_items > 0;

		return array(
			'total_items'      => $total_items,
			'quote_items'      => $quote_items,
			'regular_items'    => $regular_items,
			'is_mixed'         => $is_mixed,
			'is_quote_only'    => $is_quote_only,
			'is_regular_only'  => $is_regular_only,
			'quote_products'   => $quote_products,
			'regular_products' => $regular_products,
		);
	}

	/**
	 * Determine cart quote strategy based on analysis and settings.
	 *
	 * @param array $analysis Cart analysis results.
	 * @return string Strategy to use ('redirect_to_smart_page', 'show_cart_quote_option', 'normal_checkout').
	 */
	private function get_smart_cart_quote_strategy( $analysis = null ) {
		if ( ! $analysis ) {
			$analysis = $this->analyze_cart_quote_status();
		}

		$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array() );
		$smart_page_enabled = $this->get_quote_setting( 'enable_smart_page', 'no' );

		// If no quote items, proceed with normal checkout
		if ( $analysis['is_regular_only'] ) {
			return 'normal_checkout';
		}

		// Only Quote-Only Checkout Mode should force cart modifications
		// Quote-only cart behavior
		if ( $analysis['is_quote_only'] ) {
			if ( in_array( 'quote_only_checkout', $integration_modes, true ) && $smart_page_enabled === 'yes' ) {
				return 'redirect_to_smart_page';
			}
		}

		// Cart Quote Option mode only shows secondary button, doesn't change cart strategy
		// Default to normal checkout - let Cart Quote Option add its secondary button via hook
		return 'normal_checkout';
	}

	/**
	 * Check if a product requires a quote for the current user.
	 * Uses same logic as should_show_quote_button() method.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id    User ID.
	 * @return bool True if product requires quote.
	 */
	private function product_requires_quote( $product_id, $user_id ) {
		// Check if there are applicable rules for quotes on this product
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$helper = b2bsk()->get_core()->get_helper();
			if ( $helper && method_exists( $helper, 'get_applicable_rules' ) ) {
				try {
					$rules = $helper->get_applicable_rules( 'quotes_on_specific_products', array(
						'product_id' => $product_id,
						'user_id'    => $user_id,
					) );
					if ( ! empty( $rules ) ) {
						return true;
					}
				} catch ( Exception $e ) {
					error_log( 'B2B Sales Kit Quote System Error in product_requires_quote: ' . $e->getMessage() );
				}
			}
		}

		// Check product meta for quote requirement
		$requires_quote = get_post_meta( $product_id, '_b2bsk_requires_quote', true );
		return $requires_quote === 'yes';
	}

	/**
	 * Check if product should show quote using same logic as legacy system.
	 * This checks if quote button should show AND prices should be hidden.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id    User ID.
	 * @return bool True if product should show quote.
	 */
	private function should_show_quote_for_product( $product_id, $user_id ) {
		// First check if quote button should show (same as legacy should_show_quote_button)
		$should_show_button = false;
		
		// Check for applicable quote rules first
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$helper = b2bsk()->get_core()->get_helper();
			if ( $helper && method_exists( $helper, 'get_applicable_rules' ) ) {
				try {
					$rules = $helper->get_applicable_rules( 'quotes_on_specific_products', array(
						'product_id' => $product_id,
						'user_id'    => $user_id,
					) );
					if ( ! empty( $rules ) ) {
						$should_show_button = true;
					}
				} catch ( Exception $e ) {
					error_log( 'B2B Sales Kit Quote System Error in should_show_quote_for_product: ' . $e->getMessage() );
				}
			}
		}

		// Check if product page quote buttons are enabled
		if ( ! $should_show_button ) {
			$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array() );
			if ( in_array( 'product_buttons', $integration_modes, true ) ) {
				$should_show_button = true;
			}
		}

		// If button shouldn't show, no quote needed
		if ( ! $should_show_button ) {
			return false;
		}

		// Now check if prices should be hidden (same as legacy should_hide_prices_for_product)
		$hide_prices_setting = $this->get_quote_setting( 'hide_prices_for_quote_products', 'no' );
		if ( $hide_prices_setting === 'yes' ) {
			return true;
		}

		// Check for dynamic pricing rules
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$helper = b2bsk()->get_core()->get_helper();
			if ( $helper && method_exists( $helper, 'get_applicable_rules' ) ) {
				try {
					$rules = $helper->get_applicable_rules( 'hide_prices', array(
						'product_id' => $product_id,
						'user_id'    => $user_id,
					) );
					return ! empty( $rules );
				} catch ( Exception $e ) {
					error_log( 'B2B Sales Kit Quote System Error in should_show_quote_for_product (prices): ' . $e->getMessage() );
				}
			}
		}

		return false;
	}

	/**
	 * Modify checkout button text based on cart strategy.
	 *
	 * @param string $text Current button text.
	 * @return string Modified button text.
	 */
	public function modify_checkout_button_text( $text ) {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return $text;
		}

		$strategy = WC()->session->get( 'b2bsk_cart_strategy', 'normal_checkout' );
		
		if ( $strategy === 'redirect_to_smart_page' ) {
			return __( 'Request Quote', 'b2b-sales-kit' );
		}

		return $text;
	}

	/**
	 * Handle quote-only checkout redirects.
	 */
	public function handle_quote_only_checkout() {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return;
		}

		$strategy = WC()->session->get( 'b2bsk_cart_strategy', 'normal_checkout' );
		
		if ( $strategy !== 'redirect_to_smart_page' ) {
			return;
		}

		// Get cart analysis for encoding
		$analysis = WC()->session->get( 'b2bsk_cart_analysis', array() );
		
		if ( empty( $analysis['quote_products'] ) ) {
			return;
		}

		// Encode cart items for URL
		$encoded_items = base64_encode( wp_json_encode( $analysis['quote_products'] ) );
		
		// Build redirect URL
		$redirect_url = add_query_arg( array(
			'from' => 'cart',
			'items' => $encoded_items
		), home_url( '/request-quote/' ) );

		// Redirect to smart quote page
		wp_redirect( $redirect_url );
		exit;
	}

	/**
	 * Setup cart display mode - replace cart totals for quote-only carts.
	 */
	public function setup_cart_display_mode() {
		// Only run on cart page
		if ( ! is_cart() ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return;
		}

		// Only modify cart display if Quote-Only Checkout Mode is enabled
		$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array() );
		if ( ! in_array( 'quote_only_checkout', $integration_modes, true ) ) {
			return;
		}

		// Check if all items in cart need quotes
		$cart_contents = WC()->cart->get_cart();
		$total_items = count( $cart_contents );
		$quote_items = 0;
		
		foreach ( $cart_contents as $cart_item ) {
			$product_id = $cart_item['product_id'];
			$user_id = get_current_user_id();
			
			if ( $this->should_show_quote_for_product( $product_id, $user_id ) ) {
				$quote_items++;
			}
		}
		
		$all_items_need_quotes = $quote_items > 0 && $quote_items === $total_items;
		
		if ( $all_items_need_quotes ) {
			// Remove default cart totals and add quote replacement
			$removed1 = remove_action( 'woocommerce_cart_collaterals', 'woocommerce_cart_totals', 10 );
			$removed2 = remove_action( 'woocommerce_cart_collaterals', 'woocommerce_cross_sell_display', 10 );
			add_action( 'woocommerce_cart_collaterals', array( $this, 'render_quote_only_cart_totals' ), 10 );
			
			// Debug logging
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'B2B Sales Kit Debug: Quote items=' . $quote_items . ', Total items=' . $total_items );
				error_log( 'B2B Sales Kit Debug: Removed cart_totals=' . ( $removed1 ? 'yes' : 'no' ) . ', cross_sell=' . ( $removed2 ? 'yes' : 'no' ) );
				
				// Check what actions are registered
				global $wp_filter;
				if ( isset( $wp_filter['woocommerce_cart_collaterals'] ) ) {
					error_log( 'B2B Sales Kit Debug: Current cart_collaterals actions: ' . print_r( $wp_filter['woocommerce_cart_collaterals']->callbacks, true ) );
				}
			}
		}
	}

	/**
	 * Add secondary quote button for carts (after cart totals).
	 * This is for Cart Quote Option mode - shows a secondary button without forcing quote flow.
	 */
	public function add_cart_quote_button() {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return;
		}

		// Check if Cart Quote Option mode is enabled
		$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array() );
		if ( ! in_array( 'cart_option', $integration_modes, true ) ) {
			return;
		}

		// Show for any cart with items (secondary option)
		$cart_contents = WC()->cart->get_cart();
		if ( empty( $cart_contents ) ) {
			return;
		}

		// Prepare all cart items for quote (not just special ones)
		$cart_products = array();
		foreach ( $cart_contents as $cart_item_key => $cart_item ) {
			$cart_products[] = array(
				'cart_key'     => $cart_item_key,
				'product_id'   => $cart_item['product_id'],
				'product_name' => $cart_item['data']->get_name(),
				'quantity'     => $cart_item['quantity'],
				'price'        => $cart_item['data']->get_price(),
				'total'        => $cart_item['line_total'],
			);
		}

		// Encode all cart items for URL
		$encoded_items = base64_encode( wp_json_encode( $cart_products ) );
		$quote_url = add_query_arg( array(
			'from' => 'cart',
			'items' => $encoded_items
		), home_url( '/request-quote/' ) );

		// Get customizable text settings
		$quote_title = $this->get_quote_setting( 'cart_quote_title', __( 'Need a Custom Quote?', 'b2b-sales-kit' ) );
		$quote_description = $this->get_quote_setting( 'cart_quote_description', __( 'Get a personalized quote for your cart items instead of purchasing directly.', 'b2b-sales-kit' ) );
		$quote_button_text = $this->get_quote_setting( 'cart_quote_button_text', __( 'Request Quote for Cart', 'b2b-sales-kit' ) );
		
		?>
		<div class="b2bsk-cart-quote-section">
			<div class="b2bsk-cart-quote-option">
				<h3><?php echo esc_html( $quote_title ); ?></h3>
				<p><?php echo esc_html( $quote_description ); ?></p>
				<a href="<?php echo esc_url( $quote_url ); ?>" class="button alt b2bsk-cart-quote-button">
					<?php echo esc_html( $quote_button_text ); ?>
				</a>
			</div>
		</div>
		
		<style>
		.b2bsk-cart-quote-section {
			margin-top: 30px;
			margin-bottom: 20px;
			clear: both;
		}
		
		.b2bsk-cart-quote-option {
			padding: 20px;
			background: #f8f9fa;
			border: 1px solid #ddd;
			border-radius: 6px;
			text-align: center;
		}
		
		.b2bsk-cart-quote-option h3 {
			margin-top: 0;
			margin-bottom: 10px;
			color: #2c3e50;
			font-size: 1.2em;
		}
		
		.b2bsk-cart-quote-option p {
			margin-bottom: 15px;
			color: #666;
			font-size: 0.95em;
		}
		
		.b2bsk-cart-quote-button {
			background-color: #f7f7f7 !important;
			color: #555 !important;
			border: 1px solid #ddd !important;
			padding: 10px 20px !important;
			font-size: 0.9em !important;
		}
		
		.b2bsk-cart-quote-button:hover {
			background-color: #e8e8e8 !important;
			color: #333 !important;
			border-color: #ccc !important;
		}
		</style>
		<?php
	}

	/**
	 * Modify cart needs payment for quote-only carts.
	 *
	 * @param bool    $needs_payment Whether cart needs payment.
	 * @param WC_Cart $cart          Cart object.
	 * @return bool Modified needs payment status.
	 */
	public function modify_cart_needs_payment_for_quotes( $needs_payment, $cart ) {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return $needs_payment;
		}

		// Only modify if Quote-Only Checkout Mode is enabled
		$integration_modes = $this->get_quote_setting( 'quote_integration_modes', array() );
		if ( ! in_array( 'quote_only_checkout', $integration_modes, true ) ) {
			return $needs_payment;
		}

		// Check if all items in cart need quotes
		$cart_contents = WC()->cart->get_cart();
		$total_items = count( $cart_contents );
		$quote_items = 0;
		
		foreach ( $cart_contents as $cart_item ) {
			$product_id = $cart_item['product_id'];
			$user_id = get_current_user_id();
			
			if ( $this->should_show_quote_for_product( $product_id, $user_id ) ) {
				$quote_items++;
			}
		}
		
		// If all items need quotes, hide checkout button
		$all_items_need_quotes = $quote_items > 0 && $quote_items === $total_items;
		
		if ( $all_items_need_quotes ) {
			return false; // This hides the checkout button
		}

		return $needs_payment;
	}

	/**
	 * Render quote-only cart totals (replaces WooCommerce cart totals).
	 */
	public function render_quote_only_cart_totals() {
		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return;
		}

		// Build quote products array from cart
		$cart_contents = WC()->cart->get_cart();
		$quote_products = array();
		
		foreach ( $cart_contents as $cart_item_key => $cart_item ) {
			$product_id = $cart_item['product_id'];
			$user_id = get_current_user_id();
			
			if ( $this->should_show_quote_for_product( $product_id, $user_id ) ) {
				$quote_products[] = array(
					'cart_key'     => $cart_item_key,
					'product_id'   => $product_id,
					'product_name' => $cart_item['data']->get_name(),
					'quantity'     => $cart_item['quantity'],
					'price'        => $cart_item['data']->get_price(),
					'total'        => $cart_item['line_total'],
				);
			}
		}

		if ( empty( $quote_products ) ) {
			return;
		}

		$encoded_items = base64_encode( wp_json_encode( $quote_products ) );
		$quote_url = add_query_arg( array(
			'from' => 'cart',
			'items' => $encoded_items
		), home_url( '/request-quote/' ) );

		?>
		<div class="cart-totals">
			<h2><?php esc_html_e( 'Quote Required', 'b2b-sales-kit' ); ?></h2>
			
			<table cellspacing="0" class="shop_table shop_table_responsive">
				<tr class="cart-subtotal">
					<th><?php esc_html_e( 'Subtotal', 'b2b-sales-kit' ); ?></th>
					<td><span class="woocommerce-Price-amount"><?php esc_html_e( 'To be quoted', 'b2b-sales-kit' ); ?></span></td>
				</tr>
				
				<tr class="order-total">
					<th><?php esc_html_e( 'Total', 'b2b-sales-kit' ); ?></th>
					<td><strong><span class="woocommerce-Price-amount"><?php esc_html_e( 'Custom Quote Required', 'b2b-sales-kit' ); ?></span></strong></td>
				</tr>
			</table>

			<div class="wc-proceed-to-checkout">
				<p class="quote-notice">
					<?php esc_html_e( 'All items in your cart require a custom quote. Click below to request pricing.', 'b2b-sales-kit' ); ?>
				</p>
				<a href="<?php echo esc_url( $quote_url ); ?>" class="checkout-button button alt wc-forward">
					<?php esc_html_e( 'Get a Quote', 'b2b-sales-kit' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Render cart quote section for mixed carts.
	 *
	 * @param array $analysis Cart analysis data.
	 * @return string HTML for quote section.
	 */
	private function render_cart_quote_section( $analysis ) {
		$quote_products = $analysis['quote_products'] ?? array();
		$smart_page_enabled = $this->get_quote_setting( 'enable_smart_page', 'no' );
		
		if ( empty( $quote_products ) ) {
			return '';
		}

		ob_start();
		?>
		<div class="b2bsk-cart-quote-section">
			<h3><?php esc_html_e( 'Quote Required Items', 'b2b-sales-kit' ); ?></h3>
			<p class="description">
				<?php esc_html_e( 'The following items in your cart require a custom quote. You can request a quote for these items separately.', 'b2b-sales-kit' ); ?>
			</p>
			
			<div class="quote-items-list">
				<?php foreach ( $quote_products as $item ) : ?>
					<div class="quote-item">
						<span class="item-name"><?php echo esc_html( $item['product_name'] ); ?></span>
						<span class="item-quantity"><?php esc_html_e( 'Qty:', 'b2b-sales-kit' ); ?> <?php echo esc_html( $item['quantity'] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
			
			<?php if ( $smart_page_enabled === 'yes' ) : ?>
				<?php
				$encoded_items = base64_encode( wp_json_encode( $quote_products ) );
				$quote_url = add_query_arg( array(
					'from' => 'cart',
					'items' => $encoded_items
				), home_url( '/request-quote/' ) );
				?>
				<div class="quote-actions">
					<a href="<?php echo esc_url( $quote_url ); ?>" class="button alt">
						<?php esc_html_e( 'Request Quote for These Items', 'b2b-sales-kit' ); ?>
					</a>
				</div>
			<?php else : ?>
				<div class="quote-actions">
					<button type="button" class="button alt b2bsk-cart-quote-button" data-items="<?php echo esc_attr( wp_json_encode( $quote_products ) ); ?>">
						<?php esc_html_e( 'Request Quote for These Items', 'b2b-sales-kit' ); ?>
					</button>
				</div>
			<?php endif; ?>
		</div>
		
		<style>
		.b2bsk-cart-quote-section {
			background: #f7f7f7;
			border: 1px solid #ddd;
			border-radius: 5px;
			padding: 20px;
			margin-bottom: 20px;
		}
		
		.b2bsk-cart-quote-section h3 {
			margin-top: 0;
			color: #0073aa;
		}
		
		.quote-items-list {
			margin: 15px 0;
		}
		
		.quote-item {
			display: flex;
			justify-content: space-between;
			align-items: center;
			padding: 8px 0;
			border-bottom: 1px solid #eee;
		}
		
		.quote-item:last-child {
			border-bottom: none;
		}
		
		.quote-actions {
			margin-top: 15px;
		}
		</style>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get quote setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed Setting value.
	 */
	private function get_quote_setting( $key, $default = '' ) {
		$settings = get_option( 'b2b_sales_kit_quotes_settings', array() );
		return $settings[ $key ] ?? $default;
	}
}
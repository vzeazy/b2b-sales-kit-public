<?php
/**
 * Dynamic Rules Public
 *
 * Handles frontend functionality for dynamic pricing rules.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/DynamicRules/Public
 */

namespace B2BSalesKit\Modules\DynamicRules;

/**
 * Dynamic Rules Public Class
 */
class B2BSK_Dynamic_Rules_Public {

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
	 * Unified price resolver (request-cached).
	 *
	 * @var B2BSK_Price_Resolver|null
	 */
	private $price_resolver;

	/**
	 * Recursion guard to prevent infinite loops.
	 *
	 * @var bool
	 */
	private static $in_price_calculation = false;

	/**
	 * Cart pricing guard to prevent infinite loops.
	 *
	 * @var bool
	 */
	private static $in_cart_pricing = false;

	/**
	 * Constructor.
	 *
	 * @param B2BSK_Dynamic_Pricing $dynamic_pricing Dynamic pricing engine.
	 * @param B2BSK_Cart_Rules      $cart_rules      Cart rules engine.
	 * @param B2BSK_Tiered_Pricing  $tiered_pricing  Tiered pricing engine.
	 */
	public function __construct( $dynamic_pricing, $cart_rules, $tiered_pricing ) {
		$this->dynamic_pricing = $dynamic_pricing;
		$this->cart_rules      = $cart_rules;
		$this->tiered_pricing  = $tiered_pricing;

		if ( ! class_exists( __NAMESPACE__ . '\B2BSK_Price_Resolver' ) ) {
			require_once dirname( __DIR__ ) . '/class-b2bsk-price-resolver.php';
		}
		$this->price_resolver = new B2BSK_Price_Resolver( $dynamic_pricing );
	}

	/**
	 * Initialize public hooks.
	 */
	public function init() {
		// Dependencies are now injected via the constructor.

		// If we still don't have the required instances, log and return early
		if ( ! $this->dynamic_pricing ) {
			// Don't register hooks if we don't have the required dependencies
			return;
		}

		// Product price modifications.
		add_filter( 'woocommerce_product_get_price', array( $this, 'modify_product_price' ), 10, 2 );
		add_filter( 'woocommerce_product_get_regular_price', array( $this, 'modify_regular_price' ), 10, 2 );
		add_filter( 'woocommerce_product_get_sale_price', array( $this, 'modify_sale_price' ), 10, 2 );

		// Variation pricing.
		add_filter( 'woocommerce_product_variation_get_price', array( $this, 'modify_product_price' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_regular_price', array( $this, 'modify_regular_price' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_sale_price', array( $this, 'modify_sale_price' ), 10, 2 );

		// Cart and checkout integration.
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'remove_price_hooks' ), 9 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_cart_pricing' ), 10, 1 );
		add_action( 'woocommerce_after_calculate_totals', array( $this, 'add_price_hooks' ), 9999 );
		add_filter( 'woocommerce_cart_item_price', array( $this, 'display_cart_item_price' ), 10, 3 );

		// Display hooks.
		add_filter( 'woocommerce_get_price_html', array( $this, 'modify_price_html' ), 10, 2 );
		add_action( 'woocommerce_single_product_summary', array( $this, 'display_tiered_pricing_table' ), 25 );

		// Quantity validation hooks moved to Product Quantity Rules module

		// Cart-level order limits (min/max order quantity and value).
		if ( $this->cart_rules ) {
			add_action( 'woocommerce_check_cart_items', array( $this->cart_rules, 'check_cart_items' ) );
		}

		// Enqueue public scripts.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_public_scripts' ) );
	}

	/**
	 * Modify product price.
	 *
	 * @param float       $price   Current price.
	 * @param \WC_Product $product Product object.
	 * @return float Modified price.
	 */
	public function modify_product_price( $price, $product ) {
		// Prevent infinite recursion
		if ( self::$in_price_calculation ) {
			return $price;
		}

		// Don't modify individual product prices if we're in cart pricing mode
		// and we're actually in cart/checkout context
		if ( self::$in_cart_pricing && ( is_cart() || is_checkout() || wp_doing_ajax() ) ) {
			return $price;
		}

		if ( ! $this->should_modify_price() || ! $price || ! $this->dynamic_pricing ) {
			return $price;
		}

		// Set recursion guard
		self::$in_price_calculation = true;

		try {
			$user_id    = get_current_user_id();
			$product_id = $product->get_id();

			// Unified resolver: group meta + dynamic rules (request-cached).
			if ( $this->price_resolver ) {
				$resolved = $this->price_resolver->resolve( $product, $price, $user_id, 1 );
				if ( false !== $resolved ) {
					self::$in_price_calculation = false;
					return $resolved;
				}
			} else {
				$group_price = $this->dynamic_pricing->get_product_price( $product_id, $user_id, 1 );
				if ( false !== $group_price ) {
					self::$in_price_calculation = false;
					return $group_price;
				}
			}

			// Apply dynamic tiered pricing based on cart quantity.
			if ( $this->tiered_pricing ) {
				$tiered_price = $this->tiered_pricing->apply_dynamic_tiered_pricing( $price, $product_id, $user_id );
				if ( $tiered_price !== $price ) {
					self::$in_price_calculation = false;
					return $tiered_price;
				}
			}

			self::$in_price_calculation = false;
			return $price;
		} catch ( \Exception $e ) {
			// Reset guard on exception
			self::$in_price_calculation = false;
			return $price;
		}
	}

	/**
	 * Modify regular price.
	 *
	 * @param float       $price   Current price.
	 * @param \WC_Product $product Product object.
	 * @return float Modified price.
	 */
	public function modify_regular_price( $price, $product ) {
		// Prevent infinite recursion
		if ( self::$in_price_calculation ) {
			return $price;
		}

		// For now, return the regular price unchanged.
		// This could be modified based on specific business rules.
		return $price;
	}

	/**
	 * Modify sale price.
	 *
	 * @param float       $price   Current price.
	 * @param \WC_Product $product Product object.
	 * @return float Modified price.
	 */
	public function modify_sale_price( $price, $product ) {
		// Prevent infinite recursion
		if ( self::$in_price_calculation ) {
			return $price;
		}

		if ( ! $this->should_modify_price() ) {
			return $price;
		}

		// Check if dynamic pricing engine is available
		if ( ! $this->dynamic_pricing ) {
			return $price;
		}

		// Set recursion guard
		self::$in_price_calculation = true;

		try {
			// Check if any discount rules should be applied as sale price.
			$user_id = get_current_user_id();
			$product_id = $product->get_id();

			$context = array(
				'product_id' => $product_id,
				'user_id'    => $user_id,
				'group_id'   => \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user_id ),
				'quantity'   => 1,
				'cart'       => WC()->cart,
			);

			$applicable_rules = $this->dynamic_pricing->get_applicable_rules_for_context( 'discount', $context );

			foreach ( $applicable_rules as $rule ) {
				$apply_as_sale = get_post_meta( $rule['id'], '_b2bsk_discount_as_sale_price', true );
				if ( 'yes' === $apply_as_sale ) {
					// Temporarily remove hooks to prevent recursion when getting regular price
					$this->remove_price_hooks();
					$regular_price = $product->get_regular_price();
					$this->add_price_hooks();

					if ( $regular_price ) {
						$discounted_price = $this->apply_discount_to_price( $regular_price, $rule );
						self::$in_price_calculation = false;
						return $discounted_price;
					}
				}
			}

			self::$in_price_calculation = false;
			return $price;
		} catch ( \Exception $e ) {
			// Reset guard and re-add hooks on exception
			self::$in_price_calculation = false;
			$this->add_price_hooks();
			return $price;
		}
	}

	/**
	 * Apply cart pricing.
	 *
	 * @param \WC_Cart $cart Cart object.
	 */
	public function apply_cart_pricing( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		if ( ! $this->should_modify_price() || self::$in_cart_pricing ) {
			return;
		}

		// Set cart pricing guard
		self::$in_cart_pricing = true;

		try {
			$user_id = get_current_user_id();

			// Apply dynamic pricing rules (including group % discounts) to cart items first
			if ( $this->dynamic_pricing ) {
				foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
					$product_id   = $cart_item['product_id'];
					$variation_id = $cart_item['variation_id'];
					$product_data = $cart_item['data'];
					$quantity     = $cart_item['quantity'];

					if ( ! $product_data instanceof \WC_Product ) {
						continue;
					}

					$pricing_product_id = $variation_id ? $variation_id : $product_id;

					// Get the dynamic price for this product (includes group % discounts)
					$dynamic_price = $this->dynamic_pricing->get_product_price( $pricing_product_id, $user_id, $quantity );

					if ( false !== $dynamic_price ) {
						$product_data->set_price( $dynamic_price );
						// Store the final price in the cart item data to ensure it's displayed correctly.
						$cart->cart_contents[ $cart_item_key ]['b2bsk_final_price'] = $dynamic_price;
					}
				}
			}

			// Apply tiered pricing to cart items (may override dynamic pricing if applicable)
			if ( $this->tiered_pricing ) {
				$product_quantities = array();

				// First, calculate total quantities for all products in the cart.
				// This is necessary to correctly handle the "sum variations" feature.
				foreach ( $cart->get_cart() as $cart_item_for_qty ) {
					$product_id_for_qty   = $cart_item_for_qty['product_id'];
					$variation_id_for_qty = $cart_item_for_qty['variation_id'];
					$quantity_for_qty     = $cart_item_for_qty['quantity'];

					// Check if variations of this product should be summed up.
					$sum_variations = get_post_meta( $product_id_for_qty, '_b2bsk_tiered_sum_up_variations', true ) === 'yes';
					
					// The key for our quantity map depends on the "sum variations" setting.
					$quantity_key = $sum_variations ? $product_id_for_qty : ( $variation_id_for_qty ? $variation_id_for_qty : $product_id_for_qty );

					if ( ! isset( $product_quantities[ $quantity_key ] ) ) {
						$product_quantities[ $quantity_key ] = 0;
					}
					$product_quantities[ $quantity_key ] += $quantity_for_qty;
				}

				// Now, iterate through the cart again and apply the tiered prices.
				foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
					$product_id   = $cart_item['product_id'];
					$variation_id = $cart_item['variation_id'];
					$product_data = $cart_item['data'];

					if ( ! $product_data instanceof \WC_Product ) {
						continue;
					}

					$pricing_product_id = $variation_id ? $variation_id : $product_id;
					$sum_variations     = get_post_meta( $product_id, '_b2bsk_tiered_sum_up_variations', true ) === 'yes';
					$quantity_key       = $sum_variations ? $product_id : $pricing_product_id;

					if ( isset( $product_quantities[ $quantity_key ] ) ) {
						$total_quantity = $product_quantities[ $quantity_key ];
						$tiered_price   = $this->tiered_pricing->get_tiered_price( $pricing_product_id, $total_quantity, $user_id );

						if ( false !== $tiered_price ) {
							$product_data->set_price( $tiered_price );
							// Store the final price in the cart item data to ensure it's displayed correctly.
							$cart->cart_contents[ $cart_item_key ]['b2bsk_final_price'] = $tiered_price;
						}
					}
				}
			}

			// Apply cart rules.
			if ( $this->cart_rules ) {
				$this->cart_rules->apply_cart_rules( $cart );
			}

		} catch ( \Exception $e ) {
			// Log error and continue without breaking checkout
		} finally {
			// Always reset cart pricing guard
			self::$in_cart_pricing = false;
		}
	}

	/**
	 * Display cart item price.
	 *
	 * @param string $price_html Price HTML.
	 * @param array  $cart_item  Cart item data.
	 * @param string $cart_item_key Cart item key.
	 * @return string Modified price HTML.
	 */
	public function display_cart_item_price( $price_html, $cart_item, $cart_item_key ) {
		// Check if our custom final price is set in the cart item data.
		if ( isset( $cart_item['b2bsk_final_price'] ) ) {
			$final_price = $cart_item['b2bsk_final_price'];
			$product = $cart_item['data'];

			// Ensure we have a product object before proceeding.
			if ( ! $product ) {
				return wc_price( $final_price );
			}

			// Get the original price for comparison, to show a strikethrough.
			$original_price = $product->get_regular_price('edit');
			$sale_price = $product->get_sale_price('edit');
			$comparison_price = ( '' !== $sale_price && $sale_price < $original_price ) ? $sale_price : $original_price;

			// If our final price is less than the price that would have been shown, display the discount.
			if ( $final_price < $comparison_price ) {
				return sprintf( '<del>%s</del> <ins>%s</ins>', wc_price( $comparison_price ), wc_price( $final_price ) );
			}

			// Otherwise, just show the final price.
			return wc_price( $final_price );
		}

		// If our custom price isn't set for some reason, fall back to the default display.
		return $price_html;
	}

	/**
	 * Modify price HTML.
	 *
	 * @param string      $price_html Price HTML.
	 * @param \WC_Product $product    Product object.
	 * @return string Modified price HTML.
	 */
	public function modify_price_html( $price_html, $product ) {
		if ( ! $this->should_modify_price() || ! $this->dynamic_pricing ) {
			return $price_html;
		}

		$user_id = get_current_user_id();
		$product_id = $product->get_id();

		// Check if there are any applicable discount rules.
		$context = array(
			'product_id' => $product_id,
			'user_id'    => $user_id,
			'group_id'   => \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user_id ),
			'quantity'   => 1,
		);

		$applicable_rules = $this->dynamic_pricing->get_applicable_rules_for_context( 'discount', $context );

		if ( ! empty( $applicable_rules ) ) {
			$original_price = $product->get_regular_price();
			$discounted_price = $product->get_price();

			if ( $original_price && $discounted_price && $original_price != $discounted_price ) {
				$savings = $original_price - $discounted_price;
				$savings_percentage = round( ( $savings / $original_price ) * 100 );

				$price_html .= sprintf(
					' <span class="b2bsk-savings">(%s %s%%)</span>',
					__( 'Save', 'b2b-sales-kit' ),
					$savings_percentage
				);
			}
		}

		return $price_html;
	}

	/**
	 * Display tiered pricing table.
	 */
	public function display_tiered_pricing_table() {
		// Skip only if we're in admin (not frontend)
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		if ( ! $this->tiered_pricing ) {
			return;
		}

		global $product;

		if ( ! $product || ! $product instanceof \WC_Product ) {
			return;
		}

		$product_id = $product->get_id();
		$show_table = get_post_meta( $product_id, '_b2bsk_show_pricing_table', true );
		
		
		// Check if table should be shown - if not explicitly set, check if B2C tiers exist
		$should_show_table = ( 'yes' === $show_table );
		
		if ( ! $should_show_table ) {
			// Auto-show table if B2C tiered pricing exists and no explicit setting
			$b2c_tiers = $this->tiered_pricing->get_product_tiers( $product_id, 0 );
			$should_show_table = ! empty( $b2c_tiers ) && ( '' === $show_table || ! $show_table );
		}
		
		if ( ! $should_show_table ) {
			return;
		}

		$user_id = get_current_user_id();
		$table_data = $this->tiered_pricing->get_tiered_pricing_table_data( $product_id, $user_id );


		if ( empty( $table_data ) ) {
			return;
		}

		echo '<div class="b2bsk-tiered-pricing-table">';
		echo '<h3>' . esc_html__( 'Quantity Discounts', 'b2b-sales-kit' ) . '</h3>';
		echo '<table class="shop_table">';
		echo '<thead>';
		echo '<tr>';
		echo '<th>' . esc_html__( 'Quantity', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Price per item', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Savings', 'b2b-sales-kit' ) . '</th>';
		echo '</tr>';
		echo '</thead>';
		echo '<tbody>';

		foreach ( $table_data as $tier ) {
			echo '<tr>';
			echo '<td>' . esc_html( $tier['quantity'] ) . '+</td>';
			echo '<td>' . wp_kses_post( $tier['price_html'] ) . '</td>';
			echo '<td>' . esc_html( $tier['savings']['percentage'] ) . '%</td>';
			echo '</tr>';
		}

		echo '</tbody>';
		echo '</table>';
		echo '</div>';
	}

	// Quantity validation methods moved to Product Quantity Rules module

	/**
	 * Enqueue public scripts.
	 */
	public function enqueue_public_scripts() {
		if ( ! is_woocommerce() && ! is_cart() && ! is_checkout() ) {
			return;
		}

		wp_enqueue_script(
			'b2bsk-dynamic-rules-public',
			plugin_dir_url( __FILE__ ) . '../assets/public-rules.js',
			array( 'jquery' ),
			'1.0.0',
			true
		);

		wp_enqueue_style(
			'b2bsk-dynamic-rules-public',
			plugin_dir_url( __FILE__ ) . '../assets/public-rules.css',
			array(),
			'1.0.0'
		);
	}

	/**
	 * Check if we should modify prices.
	 *
	 * @return bool True if prices should be modified.
	 */
	private function should_modify_price() {
		// Don't modify prices in admin.
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}

		// Don't modify prices during REST API requests, except for our own endpoints.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			// Allow for our specific quick-order endpoint to get customer pricing
			if ( isset( $_SERVER['REQUEST_URI'] ) && 
				 ( strpos( $_SERVER['REQUEST_URI'], 'b2b-sales-kit/v1/quick-order' ) !== false )
			) {
				return true;
			}
			return false;
		}

		// Don't modify prices when doing cron.
		if ( wp_doing_cron() ) {
			return false;
		}

		return true;
	}

	/**
	 * Apply discount to price based on rule.
	 *
	 * @param float $price Current price.
	 * @param array $rule  Rule data.
	 * @return float Discounted price.
	 */
	private function apply_discount_to_price( $price, $rule ) {
		$rule_type = $rule['type'];
		$rule_value = (float) $rule['value'];

		switch ( $rule_type ) {
			case 'discount_percentage':
				return $price * ( 1 - ( $rule_value / 100 ) );

			case 'discount_amount':
				return max( 0, $price - $rule_value );

			default:
				return $price;
		}
	}

	/**
	 * Temporarily remove price hooks to prevent recursion.
	 */
	public function remove_price_hooks() {
		remove_filter( 'woocommerce_product_get_price', array( $this, 'modify_product_price' ), 10 );
		remove_filter( 'woocommerce_product_get_regular_price', array( $this, 'modify_regular_price' ), 10 );
		remove_filter( 'woocommerce_product_get_sale_price', array( $this, 'modify_sale_price' ), 10 );

		// Remove variation pricing hooks too
		remove_filter( 'woocommerce_product_variation_get_price', array( $this, 'modify_product_price' ), 10 );
		remove_filter( 'woocommerce_product_variation_get_regular_price', array( $this, 'modify_regular_price' ), 10 );
		remove_filter( 'woocommerce_product_variation_get_sale_price', array( $this, 'modify_sale_price' ), 10 );
	}

	/**
	 * Re-add price hooks after temporary removal.
	 */
	public function add_price_hooks() {
		add_filter( 'woocommerce_product_get_price', array( $this, 'modify_product_price' ), 10, 2 );
		add_filter( 'woocommerce_product_get_regular_price', array( $this, 'modify_regular_price' ), 10, 2 );
		add_filter( 'woocommerce_product_get_sale_price', array( $this, 'modify_sale_price' ), 10, 2 );

		// Re-add variation pricing hooks
		add_filter( 'woocommerce_product_variation_get_price', array( $this, 'modify_product_price' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_regular_price', array( $this, 'modify_regular_price' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_sale_price', array( $this, 'modify_sale_price' ), 10, 2 );
	}
}
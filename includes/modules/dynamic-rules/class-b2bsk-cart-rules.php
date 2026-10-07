<?php
/**
 * Cart Rules Engine
 *
 * Handles cart-level rules, quantity validation, and order constraints.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/DynamicRules
 */

namespace B2BSalesKit\Modules\DynamicRules;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Cart Rules Engine Class
 */
class B2BSK_Cart_Rules {

	/**
	 * Calculate cart discount based on applicable rules.
	 *
	 * @param \WC_Cart $cart Cart object.
	 * @return float Total discount amount.
	 */
	public function calculate_cart_discount( $cart ) {
		if ( ! $cart ) {
			return 0;
		}

		$user_id = get_current_user_id();
		$group_id = 0;
		
		// Only get group if groups module is active
		if ( $this->is_groups_module_active() ) {
			$group_id = B2BSK_Helper::get_user_group( $user_id );
		}

		$applicable_rules = $this->get_cart_applicable_rules( $cart, $user_id );
		$total_discount = 0;

		foreach ( $applicable_rules as $rule ) {
			$discount = $this->calculate_rule_discount( $rule, $cart );
			$total_discount += $discount;
		}

		return $total_discount;
	}

	/**
	 * Apply cart rules to cart.
	 *
	 * @param \WC_Cart $cart Cart object.
	 */
	public function apply_cart_rules( $cart ) {
		if ( ! $cart ) {
			return;
		}

		$user_id = get_current_user_id();
		$group_id = 0;
		
		// Only get group if groups module is active
		if ( $this->is_groups_module_active() ) {
			$group_id = B2BSK_Helper::get_user_group( $user_id );
		}

		$applicable_rules = $this->get_cart_applicable_rules( $cart, $user_id );

		foreach ( $applicable_rules as $rule ) {
			$this->apply_single_cart_rule( $rule, $cart );
		}
	}

	/**
	 * Get applicable cart rules.
	 *
	 * @param \WC_Cart $cart    Cart object.
	 * @param int      $user_id User ID.
	 * @return array Array of applicable rules.
	 */
	public function get_cart_applicable_rules( $cart, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		$group_id = 0;
		
		// Only get group if groups module is active
		if ( $this->is_groups_module_active() ) {
			$group_id = B2BSK_Helper::get_user_group( $user_id );
		}

		// Query for cart-level rules.
		$args = array(
			'post_type'      => 'b2bsk_price_rule',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'     => '_b2bsk_rule_type',
					'value'   => array( 'free_shipping', 'cart_discount_percentage', 'cart_discount_amount', 'bogo', 'min_order_qty', 'min_order_value', 'max_order_qty', 'max_order_value', 'required_multiple' ),
					'compare' => 'IN',
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => '_b2bsk_rule_enabled',
						'value'   => 'yes',
						'compare' => '=',
					),
					array(
						'key'     => '_b2bsk_rule_enabled',
						'compare' => 'NOT EXISTS',
					),
				),
			),
		);

		// Only rules that have a "for whom" target; who matches is evaluated
		// in PHP below (see rule_applies_to_user()).
		$args['meta_query'][] = array(
			'key'     => '_b2bsk_applies_to_who_type',
			'compare' => 'EXISTS',
		);

		$rules = get_posts( $args );
		$applicable_rules = array();

		foreach ( $rules as $rule ) {
			if ( ! $this->rule_applies_to_user( $rule->ID, $user_id, $group_id ) ) {
				continue;
			}

			$context = array(
				'cart'     => $cart,
				'user_id'  => $user_id,
				'group_id' => $group_id,
			);

			// Evaluate rule conditions.
			if ( $this->evaluate_rule_conditions( $rule, $context ) ) {
				$applicable_rules[] = $this->prepare_rule_data( $rule );
			}
		}

		return $applicable_rules;
	}

	// Quantity validation methods moved to Product Quantity Rules module

	/**
	 * Check whether a cart rule targets the given user.
	 *
	 * Mirrors the "For Whom" options of the rule editor. Evaluated in PHP
	 * because the admin stores `_b2bsk_applies_to_who_ids` as an array of
	 * integers, which a serialized `LIKE '"<id>"'` query never matches.
	 *
	 * @param int $rule_id  Rule post ID.
	 * @param int $user_id  User ID (0 for guests).
	 * @param int $group_id User's group ID (0 if none or groups module inactive).
	 * @return bool True if the rule applies to the user.
	 */
	private function rule_applies_to_user( $rule_id, $user_id, $group_id ) {
		$user_id  = absint( $user_id );
		$group_id = absint( $group_id );
		$who_type = get_post_meta( $rule_id, '_b2bsk_applies_to_who_type', true );
		$who_ids  = get_post_meta( $rule_id, '_b2bsk_applies_to_who_ids', true );
		$who_ids  = is_array( $who_ids ) ? array_map( 'absint', $who_ids ) : array();

		switch ( $who_type ) {
			case 'all_registered':
				return $user_id > 0;

			case 'b2b_users':
				return $user_id > 0 && B2BSK_Helper::is_b2b_user( $user_id );

			case 'b2c_users':
				return $user_id > 0 && ! B2BSK_Helper::is_b2b_user( $user_id );

			case 'guest_users':
				return 0 === $user_id;

			case 'groups':
				if ( ! $group_id || ! $this->is_groups_module_active() ) {
					return false;
				}
				if ( absint( get_post_meta( $rule_id, '_b2bsk_applies_to_group_id', true ) ) === $group_id ) {
					return true;
				}
				return in_array( $group_id, $who_ids, true );

			case 'users':
				if ( ! $user_id ) {
					return false;
				}
				if ( absint( get_post_meta( $rule_id, '_b2bsk_applies_to_user_id', true ) ) === $user_id ) {
					return true;
				}
				return in_array( $user_id, $who_ids, true );
		}

		return false;
	}

	/**
	 * Evaluate rule conditions.
	 *
	 * @param \WP_Post $rule    Rule post object.
	 * @param array    $context Context data.
	 * @return bool True if all conditions pass.
	 */
	private function evaluate_rule_conditions( $rule, $context ) {
		$conditions = get_post_meta( $rule->ID, '_b2bsk_rule_conditions', true );

		if ( ! $conditions || ! is_array( $conditions ) ) {
			return true;
		}

		foreach ( $conditions as $condition ) {
			if ( ! $this->evaluate_single_condition( $condition, $context ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Evaluate a single condition.
	 *
	 * @param array $condition Condition data.
	 * @param array $context   Context data.
	 * @return bool True if condition passes.
	 */
	private function evaluate_single_condition( $condition, $context ) {
		if ( ! isset( $condition['type'], $condition['operator'], $condition['value'] ) ) {
			return true;
		}

		$cart = $context['cart'];
		$actual_value = 0;

		switch ( $condition['type'] ) {
			case 'cart_total_qty':
				$actual_value = $cart->get_cart_contents_count();
				break;
			case 'cart_total_value':
				$actual_value = $cart->get_subtotal();
				break;
		}

		$expected_value = $condition['value'];
		$operator = $condition['operator'];

		return $this->compare_values( $actual_value, $operator, $expected_value );
	}

	/**
	 * Compare values using operator.
	 *
	 * @param mixed  $actual   Actual value.
	 * @param string $operator Comparison operator.
	 * @param mixed  $expected Expected value.
	 * @return bool Comparison result.
	 */
	private function compare_values( $actual, $operator, $expected ) {
		switch ( $operator ) {
			case '>':
				return $actual > $expected;
			case '<':
				return $actual < $expected;
			case '>=':
				return $actual >= $expected;
			case '<=':
				return $actual <= $expected;
			case '==':
				return $actual == $expected;
			default:
				return false;
		}
	}

	/**
	 * Calculate discount for a specific rule.
	 *
	 * @param array    $rule Rule data.
	 * @param \WC_Cart $cart Cart object.
	 * @return float Discount amount.
	 */
	private function calculate_rule_discount( $rule, $cart ) {
		$rule_type = $rule['type'];
		$rule_value = (float) $rule['value'];
		$cart_subtotal = $cart->get_subtotal();

		switch ( $rule_type ) {
			case 'cart_discount_percentage':
				return $cart_subtotal * ( $rule_value / 100 );

			case 'cart_discount_amount':
				return min( $rule_value, $cart_subtotal );

			case 'free_shipping':
				// This would be handled by shipping methods.
				return 0;

			default:
				return 0;
		}
	}

	/**
	 * Apply a single cart rule.
	 *
	 * @param array    $rule Rule data.
	 * @param \WC_Cart $cart Cart object.
	 */
	private function apply_single_cart_rule( $rule, $cart ) {
		$rule_type = $rule['type'];
		$rule_value = (float) $rule['value'];

		switch ( $rule_type ) {
			case 'cart_discount_percentage':
				$discount_amount = $this->calculate_rule_discount( $rule, $cart );
				if ( $discount_amount > 0 ) {
					$fee_name = sprintf( __( 'B2B Discount (%s%%)', 'b2b-sales-kit' ), $rule_value );
					$cart->add_fee( $fee_name, -$discount_amount );
				}
				break;

			case 'cart_discount_amount':
				$discount_amount = $this->calculate_rule_discount( $rule, $cart );
				if ( $discount_amount > 0 ) {
					$fee_name = sprintf( __( 'B2B Discount (%s)', 'b2b-sales-kit' ), wc_price( $rule_value ) );
					$cart->add_fee( $fee_name, -$discount_amount );
				}
				break;

			case 'bogo':
				// Handle Buy One Get One rules.
				$this->apply_bogo_rule( $rule, $cart );
				break;

			case 'free_shipping':
				// Set free shipping flag.
				WC()->session->set( 'b2bsk_free_shipping', true );
				break;
		}
	}

	/**
	 * Validate the cart against applicable order-limit rules.
	 *
	 * Covers the min/max order quantity and value rule types.
	 *
	 * @param \WC_Cart $cart    Cart object.
	 * @param int      $user_id User ID (defaults to current user).
	 * @return string[] Error messages; empty when the cart is valid.
	 */
	public function get_cart_validation_errors( $cart, $user_id = 0 ) {
		if ( ! $cart || $cart->is_empty() ) {
			return array();
		}

		$errors = array();
		foreach ( $this->get_cart_applicable_rules( $cart, $user_id ) as $rule ) {
			$error = $this->validate_single_rule( $rule, $cart );
			if ( $error ) {
				$errors[] = $error;
			}
		}

		return array_values( array_unique( $errors ) );
	}

	/**
	 * Add cart notices for violated order-limit rules.
	 *
	 * Hooked to `woocommerce_check_cart_items`, which runs on the cart and
	 * checkout pages and during checkout/Store API validation, so an error
	 * notice here blocks the order from being placed.
	 */
	public function check_cart_items() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		foreach ( $this->get_cart_validation_errors( WC()->cart ) as $error ) {
			if ( ! wc_has_notice( $error, 'error' ) ) {
				wc_add_notice( $error, 'error' );
			}
		}
	}

	/**
	 * Validate a single rule against cart.
	 *
	 * @param array    $rule Rule data.
	 * @param \WC_Cart $cart Cart object.
	 * @return string|false Error message or false if valid.
	 */
	private function validate_single_rule( $rule, $cart ) {
		$rule_type = $rule['type'];
		$rule_value = (float) $rule['value'];

		switch ( $rule_type ) {
			case 'min_order_qty':
				$total_qty = $cart->get_cart_contents_count();
				if ( $total_qty < $rule_value ) {
					return sprintf( __( 'Minimum order quantity is %d items.', 'b2b-sales-kit' ), $rule_value );
				}
				break;

			case 'min_order_value':
				$total_value = $cart->get_subtotal();
				if ( $total_value < $rule_value ) {
					return sprintf( __( 'Minimum order value is %s.', 'b2b-sales-kit' ), wc_price( $rule_value ) );
				}
				break;

			case 'max_order_qty':
				$total_qty = $cart->get_cart_contents_count();
				if ( $total_qty > $rule_value ) {
					return sprintf( __( 'Maximum order quantity is %d items.', 'b2b-sales-kit' ), $rule_value );
				}
				break;

			case 'max_order_value':
				$total_value = $cart->get_subtotal();
				if ( $total_value > $rule_value ) {
					return sprintf( __( 'Maximum order value is %s.', 'b2b-sales-kit' ), wc_price( $rule_value ) );
				}
				break;
		}

		return false;
	}

	/**
	 * Apply BOGO (Buy One Get One) rule.
	 *
	 * @param array    $rule Rule data.
	 * @param \WC_Cart $cart Cart object.
	 */
	private function apply_bogo_rule( $rule, $cart ) {
		$rule_meta = get_post_meta( $rule['id'] );
		$buy_qty = absint( get_post_meta( $rule['id'], '_b2bsk_bogo_buy_qty', true ) );
		$get_qty = absint( get_post_meta( $rule['id'], '_b2bsk_bogo_get_qty', true ) );
		$applies_to_type = get_post_meta( $rule['id'], '_b2bsk_applies_to_type', true );
		$applies_to_ids = get_post_meta( $rule['id'], '_b2bsk_applies_to_ids', true );
		
		if ( ! $buy_qty || ! $get_qty ) {
			return; // Invalid BOGO configuration.
		}

		// Default to buy 1 get 1 if not specified.
		if ( ! $buy_qty ) {
			$buy_qty = 1;
		}
		if ( ! $get_qty ) {
			$get_qty = 1;
		}

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			$product_id = $cart_item['variation_id'] ? $cart_item['variation_id'] : $cart_item['product_id'];
			$quantity = $cart_item['quantity'];

			// Check if this product qualifies for BOGO.
			if ( ! $this->product_qualifies_for_rule( $product_id, $applies_to_type, $applies_to_ids ) ) {
				continue;
			}

			// Calculate how many free items this qualifies for.
			$eligible_sets = floor( $quantity / $buy_qty );
			$free_items = $eligible_sets * $get_qty;

			if ( $free_items > 0 ) {
				// Apply discount equal to the price of free items.
				$item_price = $cart_item['data']->get_price();
				$discount_amount = $free_items * $item_price;
				
				if ( $discount_amount > 0 ) {
					$fee_name = sprintf( __( 'BOGO Discount (Buy %d Get %d)', 'b2b-sales-kit' ), $buy_qty, $get_qty );
					$cart->add_fee( $fee_name, -$discount_amount );
				}
			}
		}
	}

	/**
	 * Check if a product qualifies for a rule based on targeting.
	 *
	 * @param int    $product_id      Product ID.
	 * @param string $applies_to_type Rule targeting type.
	 * @param array  $applies_to_ids  Rule targeting IDs.
	 * @return bool True if product qualifies.
	 */
	private function product_qualifies_for_rule( $product_id, $applies_to_type, $applies_to_ids ) {
		if ( $applies_to_type === 'all_products' ) {
			return true;
		}

		if ( ! is_array( $applies_to_ids ) || empty( $applies_to_ids ) ) {
			return false;
		}

		switch ( $applies_to_type ) {
			case 'products':
				return in_array( $product_id, $applies_to_ids );

			case 'categories':
				$product_categories = wc_get_product_cat_ids( $product_id );
				return array_intersect( $product_categories, $applies_to_ids );

			case 'tags':
				$product_tags = wp_get_post_terms( $product_id, 'product_tag', array( 'fields' => 'ids' ) );
				return array_intersect( $product_tags, $applies_to_ids );
		}

		return false;
	}

	/**
	 * Prepare rule data from post object.
	 *
	 * @param \WP_Post $rule Rule post object.
	 * @return array Rule data array.
	 */
	private function prepare_rule_data( $rule ) {
		return array(
			'id'       => $rule->ID,
			'type'     => get_post_meta( $rule->ID, '_b2bsk_rule_type', true ),
			'value'    => get_post_meta( $rule->ID, '_b2bsk_rule_value', true ),
			'priority' => $rule->menu_order,
		);
	}

	/**
	 * Check if the groups module is active.
	 *
	 * @return bool True if groups module is active, false otherwise.
	 */
	private function is_groups_module_active() {
		static $groups_active = null;
		
		if ( $groups_active === null ) {
			// Cache the result for performance
			$groups_active = false;
			
			if ( function_exists('b2bsk') && 
				 b2bsk()->get_core() && 
				 b2bsk()->get_core()->get_module_manager() ) {
				$groups_active = b2bsk()->get_core()->get_module_manager()->is_module_active( 'groups' );
			}
		}
		
		return $groups_active;
	}
}
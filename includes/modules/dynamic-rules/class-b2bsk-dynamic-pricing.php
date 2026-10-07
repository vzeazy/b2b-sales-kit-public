<?php
/**
 * Dynamic Pricing Engine
 *
 * Core pricing calculation and rule application logic.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/DynamicRules
 */

namespace B2BSalesKit\Modules\DynamicRules;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Dynamic Pricing Engine Class
 */
class B2BSK_Dynamic_Pricing {

	/**
	 * Cache for applicable rules.
	 *
	 * @var array
	 */
	private $rules_cache = array();

	/**
	 * Cache for calculated prices.
	 *
	 * @var array
	 */
	private $price_cache = array();

	/**
	 * Cache for resolved meta prices.
	 *
	 * @var array
	 */
	private $meta_price_cache = array();

	/**
	 * Meta price resolver instance.
	 *
	 * @var B2BSK_Meta_Price_Resolver
	 */
	private $meta_price_resolver;

	/**
	 * Optional raw native-meta accelerator provider.
	 *
	 * @var object|null
	 */
	private $native_meta_provider = null;

	/**
	 * Inject the optional raw native-meta provider.
	 *
	 * @param object|null $provider Provider implementing resolve_native_meta().
	 * @return void
	 */
	public function set_native_meta_provider( $provider ) {
		$this->native_meta_provider = ( is_object( $provider ) && method_exists( $provider, 'resolve_native_meta' ) ) ? $provider : null;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->meta_price_resolver = new B2BSK_Meta_Price_Resolver();
	}

	/**
	 * Get product price with all rules applied.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id    User ID. Default 0 for current user.
	 * @param int $quantity   Quantity. Default 1.
	 * @param int $group_id   Optional group ID override.
	 * @return float|false Final price or false if no rules apply.
	 */
	public function get_product_price( $product_id, $user_id = 0, $quantity = 1, $group_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		$requested_user_id = $user_id;

		// Pending/rejected accounts must not receive parent pricing before
		// approval. Return false so callers retain the normal product price.
		if ( $requested_user_id && ! B2BSK_Helper::is_approved( $requested_user_id ) ) {
			return false;
		}

		// Resolve user to top parent account for commercial context.
		$user_id = B2BSK_Helper::get_effective_pricing_user_id( $user_id );

		// Get the effective group if not provided (only if groups module is active).
		if ( ! $group_id && $this->is_groups_module_active() ) {
			$group_id = B2BSK_Helper::get_effective_group_id( $user_id );
		}

		// Check cache first.
		$cache_key = sprintf( '%d_%d_%d_%d', $product_id, $user_id, $quantity, $group_id );
		if ( isset( $this->price_cache[ $cache_key ] ) ) {
			return $this->price_cache[ $cache_key ];
		}

		// Get original product price.
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}

		// Use 'edit' context to get raw price without triggering filters
		$original_price = $product->get_price( 'edit' );
		if ( ! $original_price ) {
			return false;
		}

		// Calculate final price.
		$final_price = $this->calculate_dynamic_price( $original_price, $product_id, $user_id, $quantity, $group_id );

		// Cache the result.
		$this->price_cache[ $cache_key ] = $final_price;

		return $final_price;
	}

	/**
	 * Calculate dynamic price for a product.
	 *
	 * @param float $original_price Original product price.
	 * @param int   $product_id     Product ID.
	 * @param int   $user_id        User ID.
	 * @param int   $quantity       Quantity.
	 * @param int   $group_id       Group ID.
	 * @return float Final calculated price.
	 */
	public function calculate_dynamic_price( $original_price, $product_id, $user_id = 0, $quantity = 1, $group_id = 0 ) {
		// 1. Start with original price.
		$base_price = (float) $original_price;

		// 2. Check for product/group meta pricing override (only if groups module is active).
		// Supports native keys (_b2bsk_group_price_regular_*, _b2bsk_group_price_sale_*),
		// variation keys, parent fallbacks, and legacy custom_pricing keys.
		if ( $group_id && $this->is_groups_module_active() ) {
			$meta_context = array(
				'product_id' => absint( $product_id ),
				'user_id'    => absint( $user_id ),
				'group_id'   => absint( $group_id ),
			);
			$meta_config = array(
				'type'         => 'native',
				'source_key'   => '',
				'path_lines'   => array(),
				'allow_parent' => true,
			);

			$meta_result = $this->get_cached_meta_resolver_result( $meta_context, $meta_config, 0 );
			if ( ! empty( $meta_result['found'] ) && isset( $meta_result['price'] ) && is_numeric( $meta_result['price'] ) ) {
				$base_price = (float) $meta_result['price'];
			}
		}

		// 3. Tiered pricing has been moved to individual products in a separate module

		// 4. Apply dynamic rules in priority order.
		$context = array(
			'product_id' => $product_id,
			'user_id'    => $user_id,
			'group_id'   => $group_id,
			'quantity'   => $quantity,
			'cart'       => WC()->cart,
		);

		$final_price = $this->apply_dynamic_rules( $base_price, $context );

		// 5. Ensure minimum price constraints.
		$final_price = max( $final_price, 0 );

		/**
		 * Filter the final calculated price.
		 *
		 * @param float $final_price   Calculated price.
		 * @param float $original_price Original price.
		 * @param int   $product_id    Product ID.
		 * @param int   $user_id       User ID.
		 * @param int   $quantity      Quantity.
		 * @param int   $group_id      Group ID.
		 */
		return apply_filters( 'b2bsk_calculated_price', $final_price, $original_price, $product_id, $user_id, $quantity, $group_id );
	}


	/**
	 * Apply dynamic rules to a price.
	 *
	 * @param float $price   Base price.
	 * @param array $context Context data.
	 * @return float Final price after rules.
	 */
	private function apply_dynamic_rules( $price, $context ) {
		$applicable_rules = $this->get_applicable_pricing_rules( $context );

		if ( empty( $applicable_rules ) ) {
			return $price;
		}

		// Apply highest priority rules first.
		$applicable_rules = $this->apply_rule_priority( $applicable_rules );

		foreach ( $applicable_rules as $rule ) {
			$price = $this->apply_single_rule( $rule, $price, $context );
		}

		return $price;
	}

	/**
	 * Get applicable pricing rules for a context.
	 *
	 * @param array $context Context data.
	 * @return array Array of applicable rules.
	 */
	private function get_applicable_pricing_rules( $context ) {
		$user_id = $context['user_id'];
		$product_id = $context['product_id'];
		$group_id = $context['group_id'];

		// IMPROVED CACHE STRATEGY (Database Bloat Fix)
		// Cache rules at User/Group level, not per Product.
		
		// 1. Get all rules potentially applicable to this user/group (Cached)
		$user_rules = $this->get_cached_user_group_rules( $user_id, $group_id );
		
		// 2. Filter for specific product in Memory (Fast, no DB writes per product)
		$applicable_rules = array();
		
		foreach ( $user_rules as $rule_data ) {
			// We need the rule post object or data for checking product applicability
			// $rule_data contains prepared rule data. We might need raw rule for detailed checks?
			// The get_cached_user_group_rules should return objects or comprehensive arrays.
			// Let's assume it returns WP_Post objects or similar structure so we can reuse check methods.
			
			// Actually, to save memory, we should stash the necessary meta in the cached array.
			// But reusing existing methods `is_rule_applicable_to_product` requires a rule object/ID.
			// Let's reconstruct a minimal object or change the checker.
			
			$rule_id = $rule_data['id'];
			// Construct a minimal object for the checker if needed, or pass ID.
			$rule_post = get_post( $rule_id ); // Start with get_post (cached by WP)
			
			if ( $rule_post && $this->is_rule_applicable_to_product( $rule_post, $product_id ) ) {
				// Build context for rule evaluation
				$eval_context = array(
					'user_id'    => $user_id,
					'product_id' => $product_id,
					'group_id'   => $group_id,
					'quantity'   => isset( $context['quantity'] ) ? (int) $context['quantity'] : 1,
					'cart'       => isset( $context['cart'] ) ? $context['cart'] : WC()->cart,
				);

				// Evaluate detailed conditions (e.g. quantity in cart)
				if ( $this->evaluate_rule_conditions( $rule_post, $eval_context ) ) {
					$applicable_rules[] = $this->prepare_rule_data( $rule_post );
				}
			}
		}

		return $applicable_rules;
	}

	/**
	 * Get and cache rules for a user/group context.
	 *
	 * @param int $user_id  User ID.
	 * @param int $group_id Group ID.
	 * @return array Array of rule data.
	 */
	private function get_cached_user_group_rules( $user_id, $group_id ) {
		$cache_key = sprintf( 'b2bsk_rules_ug_%d_%d', $user_id, $group_id );
		
		// Check instance cache
		if ( isset( $this->rules_cache[ $cache_key ] ) ) {
			return $this->rules_cache[ $cache_key ];
		}
		
		// Check transient cache
		$cached_rules = get_transient( $cache_key );
		if ( false !== $cached_rules ) {
			$this->rules_cache[ $cache_key ] = $cached_rules;
			return $cached_rules;
		}
		
		// Fetch ALL active pricing rules
		// We fetch all because we want to filter by USER in this step
		$all_rules = get_posts( array(
			'post_type'      => 'b2bsk_price_rule',
			'post_status'    => 'publish',
			'posts_per_page' => -1, // We need all rules to filter correctly
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'     => '_b2bsk_rule_type',
					'value'   => array( 'discount_percentage', 'discount_amount', 'fixed_price', 'raise_price', 'meta_or_discount' ),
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
		) );
		
		$user_rules = array();
		
		foreach ( $all_rules as $rule ) {
			if ( $this->is_rule_applicable_to_user( $rule, $user_id, $group_id ) ) {
				// Store minimal data if possible, but for compatibility we need IDs mostly
				$user_rules[] = array( 'id' => $rule->ID );
			}
		}
		
		// Cache for 1 hour
		set_transient( $cache_key, $user_rules, HOUR_IN_SECONDS );
		$this->rules_cache[ $cache_key ] = $user_rules;
		
		return $user_rules;
	}

	/**
	 * Deprecated / Unused legacy optimization method.
	 * Kept as empty wrapper if called elsewhere, effectively replaced by get_cached_user_group_rules logic.
	 */
	private function get_applicable_rules_optimized( $user_id, $product_id, $group_id ) {
		return array();
	}

	/**
	 * Check if rule applies to user/group (simplified version).
	 *
	 * @param \WP_Post $rule     Rule post.
	 * @param int      $user_id  User ID.
	 * @param int      $group_id Group ID.
	 * @return bool True if rule applies to user.
	 */
	private function is_rule_applicable_to_user( $rule, $user_id, $group_id ) {
		$who_type = get_post_meta( $rule->ID, '_b2bsk_applies_to_who_type', true );

		switch ( $who_type ) {
			case 'all_registered':
				return $user_id > 0; // Any logged-in user

			case 'b2b_users':
				return $user_id > 0; // Simplified - any logged-in user for now

			case 'groups':
				if ( ! $group_id ) {
					return false;
				}
				// Check optimized format first
				$target_group = get_post_meta( $rule->ID, '_b2bsk_applies_to_group_id', true );
				if ( $target_group == $group_id ) {
					return true;
				}
				// Fallback to serialized format
				$who_ids = get_post_meta( $rule->ID, '_b2bsk_applies_to_who_ids', true );
				if ( $who_ids && is_array( $who_ids ) ) {
					return in_array( $group_id, $who_ids );
				}
				return false;

			case 'users':
				// Check optimized format first
				$target_user = get_post_meta( $rule->ID, '_b2bsk_applies_to_user_id', true );
				if ( $target_user == $user_id ) {
					return true;
				}
				// Fallback to serialized format
				$who_ids = get_post_meta( $rule->ID, '_b2bsk_applies_to_who_ids', true );
				if ( $who_ids && is_array( $who_ids ) ) {
					return in_array( $user_id, $who_ids );
				}
				return false;

			default:
				return false;
		}
	}

	/**
	 * Check if rule applies to product (simplified version).
	 *
	 * @param \WP_Post $rule       Rule post.
	 * @param int      $product_id Product ID.
	 * @return bool True if rule applies to product.
	 */
	private function is_rule_applicable_to_product( $rule, $product_id ) {
		$applies_to_type = get_post_meta( $rule->ID, '_b2bsk_applies_to_type', true );

		switch ( $applies_to_type ) {
			case 'all_products':
				return true;

			case 'products':
				// Check optimized format first
				$target_product = get_post_meta( $rule->ID, '_b2bsk_applies_to_product_id', true );
				if ( $target_product == $product_id ) {
					return true;
				}
				// Fallback to serialized format
				$applies_to_ids = get_post_meta( $rule->ID, '_b2bsk_applies_to_ids', true );
				if ( $applies_to_ids && is_array( $applies_to_ids ) ) {
					return in_array( $product_id, $applies_to_ids );
				}
				return false;

			case 'categories':
				$categories = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
				if ( empty( $categories ) ) {
					return false;
				}

				// Check optimized format first
				$target_category = get_post_meta( $rule->ID, '_b2bsk_applies_to_category_id', true );
				if ( $target_category && in_array( $target_category, $categories ) ) {
					return true;
				}
				// Fallback to serialized format
				$applies_to_ids = get_post_meta( $rule->ID, '_b2bsk_applies_to_ids', true );
				if ( $applies_to_ids && is_array( $applies_to_ids ) ) {
					return array_intersect( $categories, $applies_to_ids );
				}
				return false;

			default:
				return false;
		}
	}

	/**
	 * Build user targeting meta query.
	 *
	 * @param int $user_id  User ID.
	 * @param int $group_id Group ID.
	 * @return array|null Meta query array or null.
	 */
	private function build_user_targeting_query( $user_id, $group_id ) {
		$meta_query = array(
			'relation' => 'OR',
			// All registered users.
			array(
				'key'     => '_b2bsk_applies_to_who_type',
				'value'   => 'all_registered',
				'compare' => '=',
			),
			// All B2B users.
			array(
				'key'     => '_b2bsk_applies_to_who_type',
				'value'   => 'b2b_users',
				'compare' => '=',
			),
		);

		// Specific groups (only if groups module is active).
		if ( $group_id && $this->is_groups_module_active() ) {
			$meta_query[] = array(
				'relation' => 'AND',
				array(
					'key'     => '_b2bsk_applies_to_who_type',
					'value'   => 'groups',
					'compare' => '=',
				),
				array(
					'relation' => 'OR',
					// New optimized format
					array(
						'key'     => '_b2bsk_applies_to_group_id',
						'value'   => $group_id,
						'compare' => '=',
					),
					// Backward compatibility with old serialized format
					array(
						'key'     => '_b2bsk_applies_to_who_ids',
						'value'   => sprintf( '"%d"', $group_id ),
						'compare' => 'LIKE',
					),
				),
			);
		}

		// Specific users.
		$meta_query[] = array(
			'relation' => 'AND',
			array(
				'key'     => '_b2bsk_applies_to_who_type',
				'value'   => 'users',
				'compare' => '=',
			),
			array(
				'relation' => 'OR',
				// New optimized format
				array(
					'key'     => '_b2bsk_applies_to_user_id',
					'value'   => $user_id,
					'compare' => '=',
				),
				// Backward compatibility with old serialized format
				array(
					'key'     => '_b2bsk_applies_to_who_ids',
					'value'   => sprintf( '"%d"', $user_id ),
					'compare' => 'LIKE',
				),
			),
		);

		return $meta_query;
	}

	/**
	 * Build product targeting meta query.
	 *
	 * @param int $product_id Product ID.
	 * @return array|null Meta query array or null.
	 */
	private function build_product_targeting_query( $product_id ) {
		// Check if product exists without instantiating WC_Product object
		$product_post = get_post( $product_id );
		if ( ! $product_post || 'product' !== $product_post->post_type ) {
			return null;
		}

		$meta_query = array(
			'relation' => 'OR',
			// All products.
			array(
				'key'     => '_b2bsk_applies_to_type',
				'value'   => 'all_products',
				'compare' => '=',
			),
		);

		// Specific products.
		$meta_query[] = array(
			'relation' => 'AND',
			array(
				'key'     => '_b2bsk_applies_to_type',
				'value'   => 'products',
				'compare' => '=',
			),
			array(
				'relation' => 'OR',
				// New optimized format
				array(
					'key'     => '_b2bsk_applies_to_product_id',
					'value'   => $product_id,
					'compare' => '=',
				),
				// Backward compatibility with old serialized format
				array(
					'key'     => '_b2bsk_applies_to_ids',
					'value'   => sprintf( '"%d"', $product_id ),
					'compare' => 'LIKE',
				),
			),
		);

		// Product categories.
		$categories = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
		if ( ! empty( $categories ) ) {
			$category_conditions = array( 'relation' => 'OR' );
			
			foreach ( $categories as $category_id ) {
				$category_conditions[] = array(
					'relation' => 'AND',
					array(
						'key'     => '_b2bsk_applies_to_type',
						'value'   => 'categories',
						'compare' => '=',
					),
					array(
						'relation' => 'OR',
						// New optimized format
						array(
							'key'     => '_b2bsk_applies_to_category_id',
							'value'   => $category_id,
							'compare' => '=',
						),
						// Backward compatibility with old serialized format
						array(
							'key'     => '_b2bsk_applies_to_ids',
							'value'   => sprintf( '"%d"', $category_id ),
							'compare' => 'LIKE',
						),
					),
				);
			}
			
			// Add category conditions as a single OR group
			if ( count( $category_conditions ) > 1 ) {
				$meta_query[] = $category_conditions;
			}
		}

		return $meta_query;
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
			return true; // No conditions means rule applies.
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

		$actual_value = $this->get_condition_actual_value( $condition['type'], $context );
		$expected_value = $condition['value'];
		$operator = $condition['operator'];

		return $this->compare_values( $actual_value, $operator, $expected_value );
	}

	/**
	 * Get actual value for a condition type.
	 *
	 * @param string $condition_type Condition type.
	 * @param array  $context        Context data.
	 * @return mixed Actual value.
	 */
	private function get_condition_actual_value( $condition_type, $context ) {
		$cart = isset( $context['cart'] ) ? $context['cart'] : WC()->cart;

		switch ( $condition_type ) {
			case 'cart_total_qty':
				return $cart ? $cart->get_cart_contents_count() : 0;

			case 'cart_total_value':
				return $cart ? $cart->get_subtotal() : 0;

			case 'product_qty_in_cart':
				return $cart ? $this->get_product_quantity_in_cart( $context['product_id'], $cart ) : 0;

			case 'product_value_in_cart':
				return $cart ? $this->get_product_value_in_cart( $context['product_id'], $cart ) : 0;

			default:
				return 0;
		}
	}

	/**
	 * Get product quantity in cart.
	 *
	 * @param int      $product_id Product ID.
	 * @param \WC_Cart $cart       Cart object.
	 * @return int Product quantity.
	 */
	private function get_product_quantity_in_cart( $product_id, $cart ) {
		$quantity = 0;

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( $cart_item['product_id'] == $product_id || $cart_item['variation_id'] == $product_id ) {
				$quantity += $cart_item['quantity'];
			}
		}

		return $quantity;
	}

	/**
	 * Get product value in cart.
	 *
	 * @param int      $product_id Product ID.
	 * @param \WC_Cart $cart       Cart object.
	 * @return float Product value.
	 */
	private function get_product_value_in_cart( $product_id, $cart ) {
		$value = 0;

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( $cart_item['product_id'] == $product_id || $cart_item['variation_id'] == $product_id ) {
				$value += $cart_item['line_subtotal'];
			}
		}

		return $value;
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
	 * Apply rule priority sorting with stacking support.
	 *
	 * @param array $rules Array of rules.
	 * @return array Filtered and sorted rules.
	 */
	private function apply_rule_priority( $rules ) {
		if ( empty( $rules ) ) {
			return array();
		}

		// Sort by priority (higher first).
		usort( $rules, function( $a, $b ) {
			$priority_a = isset( $a['priority'] ) ? (int) $a['priority'] : 0;
			$priority_b = isset( $b['priority'] ) ? (int) $b['priority'] : 0;
			return $priority_b - $priority_a;
		});

		$highest_priority = isset( $rules[0]['priority'] ) ? (int) $rules[0]['priority'] : 0;
		$applicable_rules = array();

		// First, add the highest priority non-stackable rule.
		foreach ( $rules as $rule ) {
			$rule_priority = isset( $rule['priority'] ) ? (int) $rule['priority'] : 0;
			$is_stackable = isset( $rule['stackable'] ) ? $rule['stackable'] : false;
			
			if ( $rule_priority === $highest_priority && ! $is_stackable ) {
				$applicable_rules[] = $rule;
				break; // Only one non-stackable rule at the highest priority.
			}
		}

		// Then, add all stackable rules sorted by priority.
		foreach ( $rules as $rule ) {
			$is_stackable = isset( $rule['stackable'] ) ? $rule['stackable'] : false;
			
			if ( $is_stackable ) {
				$applicable_rules[] = $rule;
			}
		}

		return $applicable_rules;
	}

	/**
	 * Apply a single rule to a price.
	 *
	 * @param array $rule    Rule data.
	 * @param float $price   Current price.
	 * @param array $context Context data.
	 * @return float Modified price.
	 */
	private function apply_single_rule( $rule, $price, $context ) {
		$rule_type = $rule['type'];
		$rule_value = (float) $rule['value'];

		switch ( $rule_type ) {
			case 'discount_percentage':
				$calculated_price = $price * ( 1 - ( $rule_value / 100 ) );
				return round( $calculated_price, wc_get_price_decimals() );

			case 'discount_amount':
				$calculated_price = max( 0, $price - $rule_value );
				return round( $calculated_price, wc_get_price_decimals() );

			case 'fixed_price':
				return round( $rule_value, wc_get_price_decimals() );

			case 'raise_price':
				$calculated_price = $price * ( 1 + ( $rule_value / 100 ) );
				return round( $calculated_price, wc_get_price_decimals() );

			case 'meta_or_discount':
				$resolved_meta_price = $this->resolve_meta_or_discount_price( $rule, $price, $context );
				return round( $resolved_meta_price, wc_get_price_decimals() );

			case 'bogo':
				// BOGO is handled in cart context, not individual pricing.
				// This rule affects quantity, not individual item price.
				return $price;


			default:
				return $price;
		}
	}

	/**
	 * Resolve meta price with fallback to discount percentage.
	 *
	 * @param array $rule    Rule data.
	 * @param float $price   Current price.
	 * @param array $context Pricing context.
	 * @return float
	 */
	private function resolve_meta_or_discount_price( $rule, $price, $context ) {
		$rule_id = isset( $rule['id'] ) ? absint( $rule['id'] ) : 0;
		$fallback_percentage = isset( $rule['value'] ) ? (float) $rule['value'] : 0;

		$config = array(
			'type'         => 'native',
			'source_key'   => '',
			'path_lines'   => array(),
			'allow_parent' => true,
		);

		if ( $rule_id ) {
			$config['type'] = sanitize_key( get_post_meta( $rule_id, '_b2bsk_meta_source_type', true ) );
			if ( '' === $config['type'] ) {
				$config['type'] = 'native';
			}

			$config['source_key'] = sanitize_text_field( get_post_meta( $rule_id, '_b2bsk_meta_source_key', true ) );
			$config['allow_parent'] = 'no' !== get_post_meta( $rule_id, '_b2bsk_meta_source_allow_parent', true );

			$raw_paths = get_post_meta( $rule_id, '_b2bsk_meta_source_paths', true );
			if ( is_string( $raw_paths ) && '' !== trim( $raw_paths ) ) {
				$config['path_lines'] = preg_split( '/\r\n|\r|\n/', $raw_paths );
			}

			$profile_key = sanitize_text_field( get_post_meta( $rule_id, '_b2bsk_meta_source_profile', true ) );
			if ( '' !== $profile_key ) {
				$profiles = apply_filters( 'b2bsk_meta_price_profiles', array(), $context, $rule_id );
				if ( isset( $profiles[ $profile_key ] ) && is_array( $profiles[ $profile_key ] ) ) {
					$config = wp_parse_args( $config, $profiles[ $profile_key ] );
				}
			}

		}

		/**
		 * Filter resolved meta pricing config before lookup.
		 *
		 * @param array $config  Config.
		 * @param int   $rule_id Rule ID.
		 * @param array $context Context.
		 */
		$config = apply_filters( 'b2bsk_meta_price_rule_config', $config, $rule_id, $context );
		$context = apply_filters( 'b2bsk_meta_price_debug_context', $context, $rule_id, $config );

		$meta_result = $this->get_cached_meta_resolver_result( $context, $config, $rule_id );
		if ( ! empty( $meta_result['found'] ) && isset( $meta_result['price'] ) ) {
			return (float) $meta_result['price'];
		}

		/**
		 * Filter fallback discount value for meta-or-discount rule.
		 *
		 * @param float $fallback_percentage Fallback percentage.
		 * @param int   $rule_id             Rule ID.
		 * @param array $context             Context.
		 */
		$fallback_percentage = (float) apply_filters( 'b2bsk_meta_price_fallback_discount', $fallback_percentage, $rule_id, $context );
		if ( $fallback_percentage <= 0 ) {
			return $price;
		}

		$discounted_price = $price * ( 1 - ( $fallback_percentage / 100 ) );
		return max( 0, $discounted_price );
	}

	/**
	 * Get cached meta resolver result.
	 *
	 * @param array $context Context.
	 * @param array $config  Config.
	 * @param int   $rule_id Rule ID.
	 * @return array
	 */
	private function get_cached_meta_resolver_result( $context, $config, $rule_id ) {
		$cache_key = implode(
			':',
			array(
				'meta_price',
				absint( $context['product_id'] ),
				absint( $context['user_id'] ),
				absint( $context['group_id'] ),
				absint( $rule_id ),
				md5( wp_json_encode( $config ) ),
			)
		);

		if ( isset( $this->meta_price_cache[ $cache_key ] ) ) {
			return $this->meta_price_cache[ $cache_key ];
		}

		$raw_result = null;
		$is_native = 0 === absint( $rule_id ) && 'native' === ( isset( $config['type'] ) ? $config['type'] : '' );
		if ( $is_native && $this->native_meta_provider ) {
			$raw_result = $this->native_meta_provider->resolve_native_meta( $context, $config );
		}
		if ( null === $raw_result ) {
			$raw_result = $is_native ? $this->meta_price_resolver->resolve_raw_price( $context, $config ) : $this->meta_price_resolver->resolve_price( $context, $config );
			if ( $is_native && $this->native_meta_provider && method_exists( $this->native_meta_provider, 'remember_native_meta' ) ) {
				$this->native_meta_provider->remember_native_meta( $context, $config, $raw_result );
			}
		}
		// This filter must run on every request, including raw-artifact cache hits.
		$result = $is_native ? apply_filters( 'b2bsk_meta_price_resolver_result', $raw_result, $context, $config ) : $raw_result;
		$this->meta_price_cache[ $cache_key ] = $result;

		return $result;
	}

	/**
	 * Prepare rule data from post object.
	 *
	 * @param \WP_Post $rule Rule post object.
	 * @return array Rule data array.
	 */
	private function prepare_rule_data( $rule ) {
		return array(
			'id'        => $rule->ID,
			'type'      => get_post_meta( $rule->ID, '_b2bsk_rule_type', true ),
			'value'     => get_post_meta( $rule->ID, '_b2bsk_rule_value', true ),
			'priority'  => $rule->menu_order,
			'stackable' => get_post_meta( $rule->ID, '_b2bsk_rule_stackable', true ) === 'yes',
		);
	}

	/**
	 * Get applicable rules for a context (public API).
	 *
	 * @param string $rule_type Rule type.
	 * @param array  $context   Context data.
	 * @return array Array of applicable rules.
	 */
	public function get_applicable_rules_for_context( $rule_type, $context = array() ) {
		// Set default context values.
		$context = wp_parse_args( $context, array(
			'user_id'    => get_current_user_id(),
			'product_id' => 0,
			'group_id'   => 0,
			'quantity'   => 1,
			'cart'       => WC()->cart,
		));

		// Get user's group if not provided (only if groups module is active).
		if ( ! $context['group_id'] && $this->is_groups_module_active() ) {
			$context['group_id'] = B2BSK_Helper::get_user_group( $context['user_id'] );
		}

		return $this->get_applicable_pricing_rules( $context );
	}

	/**
	 * Clear pricing cache.
	 *
	 * @param int $product_id Optional. Product ID to clear cache for.
	 * @param int $group_id   Optional. Group ID to clear cache for.
	 */
	/** Clear only request-local pricing artifacts; safe during mutation hooks. */
	public function clear_request_caches() {
		$this->rules_cache = array();
		$this->price_cache = array();
		$this->meta_price_cache = array();
	}

	public function clear_pricing_cache( $product_id = 0, $group_id = 0 ) {
		if ( $product_id && $group_id ) {
			// Clear specific caches.
			$patterns = array(
				sprintf( 'pricing_%d_%d_%d', '*', $product_id, $group_id ),
				sprintf( '%d_%d_*_%d', $product_id, '*', $group_id ),
			);

			foreach ( $patterns as $pattern ) {
				$keys_to_remove = array();
				foreach ( $this->rules_cache as $key => $value ) {
					if ( fnmatch( $pattern, $key ) ) {
						$keys_to_remove[] = $key;
					}
				}
				foreach ( $this->price_cache as $key => $value ) {
					if ( fnmatch( $pattern, $key ) ) {
						$keys_to_remove[] = $key;
					}
				}

				foreach ( $keys_to_remove as $key ) {
					unset( $this->rules_cache[ $key ], $this->price_cache[ $key ] );
				}
				}
			} else {
				// Clear all caches.
				$this->rules_cache = array();
				$this->price_cache = array();
			}

			// Meta resolver cache keys are multi-dimensional; clear wholesale for safety.
			$this->meta_price_cache = array();

		// Clear WordPress transients efficiently.
		$this->clear_pricing_transients( $product_id, $group_id );
	}

	/**
	 * Clear pricing transients efficiently.
	 *
	 * @param int $product_id Optional. Product ID to clear cache for.
	 * @param int $group_id   Optional. Group ID to clear cache for.
	 */
	private function clear_pricing_transients( $product_id = 0, $group_id = 0 ) {
		global $wpdb;

		if ( $product_id && $group_id ) {
			// Clear specific transients with pattern matching.
			$pattern = "_transient_b2b_sales_kit_price_{$product_id}_{$group_id}_%";
			$wpdb->query( $wpdb->prepare( 
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$pattern
			) );
			
			// Also clear timeout transients.
			$timeout_pattern = "_transient_timeout_b2b_sales_kit_price_{$product_id}_{$group_id}_%";
			$wpdb->query( $wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$timeout_pattern
			) );
		} elseif ( $product_id ) {
			// Clear all transients for a specific product.
			$pattern = "_transient_b2b_sales_kit_price_{$product_id}_%";
			$wpdb->query( $wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$pattern
			) );
			
			$timeout_pattern = "_transient_timeout_b2b_sales_kit_price_{$product_id}_%";
			$wpdb->query( $wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$timeout_pattern
			) );
			} else {
				// Clear all B2B Sales Kit pricing transients.
				$wpdb->query( $wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( '_transient_b2b_sales_kit_price_' ) . '%'
				) );
				$wpdb->query( $wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_price_' ) . '%'
				) );
			}

		/**
		 * Clear related caches that might be affected.
		 */
		wp_cache_flush_group( 'b2bsk_pricing' );
		wp_cache_flush_group( 'b2bsk_rules' );
		
		/**
		 * Action hook for clearing additional caches.
		 *
		 * @param int $product_id Product ID.
		 * @param int $group_id   Group ID.
		 */
		do_action( 'b2bsk_pricing_cache_cleared', $product_id, $group_id );
	}

	/**
	 * Clear all rule transients from the database.
	 */
	private function clear_all_rule_transients() {
		global $wpdb;
		
		// Clear all B2B Sales Kit rule transients
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2bsk_rules_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2bsk_rules_' ) . '%'
			)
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

	/**
	 * Migrate rule data from old serialized format to new optimized format.
	 *
	 * @param int $rule_id Rule post ID.
	 */
	public static function migrate_rule_data( $rule_id ) {
		// Migrate 'applies to who' IDs
		$who_ids = get_post_meta( $rule_id, '_b2bsk_applies_to_who_ids', true );
		$who_type = get_post_meta( $rule_id, '_b2bsk_applies_to_who_type', true );
		
		if ( is_array( $who_ids ) && ! empty( $who_ids ) ) {
			// Delete old individual entries first
			delete_post_meta( $rule_id, '_b2bsk_applies_to_group_id' );
			delete_post_meta( $rule_id, '_b2bsk_applies_to_user_id' );
			
			foreach ( $who_ids as $id ) {
				if ( 'groups' === $who_type ) {
					add_post_meta( $rule_id, '_b2bsk_applies_to_group_id', absint( $id ) );
				} elseif ( 'users' === $who_type ) {
					add_post_meta( $rule_id, '_b2bsk_applies_to_user_id', absint( $id ) );
				}
			}
		}

		// Migrate 'applies to' IDs
		$applies_ids = get_post_meta( $rule_id, '_b2bsk_applies_to_ids', true );
		$applies_type = get_post_meta( $rule_id, '_b2bsk_applies_to_type', true );
		
		if ( is_array( $applies_ids ) && ! empty( $applies_ids ) ) {
			// Delete old individual entries first
			delete_post_meta( $rule_id, '_b2bsk_applies_to_product_id' );
			delete_post_meta( $rule_id, '_b2bsk_applies_to_category_id' );
			delete_post_meta( $rule_id, '_b2bsk_applies_to_tag_id' );
			
			foreach ( $applies_ids as $id ) {
				if ( 'products' === $applies_type ) {
					add_post_meta( $rule_id, '_b2bsk_applies_to_product_id', absint( $id ) );
				} elseif ( 'categories' === $applies_type ) {
					add_post_meta( $rule_id, '_b2bsk_applies_to_category_id', absint( $id ) );
				} elseif ( 'tags' === $applies_type ) {
					add_post_meta( $rule_id, '_b2bsk_applies_to_tag_id', absint( $id ) );
				}
			}
		}
	}

	/**
	 * Save rule targeting data in optimized format.
	 *
	 * @param int   $rule_id Rule post ID.
	 * @param array $who_ids Array of user/group IDs.
	 * @param string $who_type Type: 'users', 'groups'.
	 * @param array $applies_ids Array of product/category IDs.
	 * @param string $applies_type Type: 'products', 'categories', 'tags'.
	 */
	public static function save_optimized_rule_data( $rule_id, $who_ids = array(), $who_type = '', $applies_ids = array(), $applies_type = '' ) {
		// Save targeting data in optimized format
		if ( ! empty( $who_ids ) && is_array( $who_ids ) ) {
			// Keep old format for backward compatibility
			update_post_meta( $rule_id, '_b2bsk_applies_to_who_ids', $who_ids );
			
			// Delete existing optimized entries
			delete_post_meta( $rule_id, '_b2bsk_applies_to_group_id' );
			delete_post_meta( $rule_id, '_b2bsk_applies_to_user_id' );
			
			// Add new optimized entries
			foreach ( $who_ids as $id ) {
				if ( 'groups' === $who_type ) {
					add_post_meta( $rule_id, '_b2bsk_applies_to_group_id', absint( $id ) );
				} elseif ( 'users' === $who_type ) {
					add_post_meta( $rule_id, '_b2bsk_applies_to_user_id', absint( $id ) );
				}
			}
		}

		if ( ! empty( $applies_ids ) && is_array( $applies_ids ) ) {
			// Keep old format for backward compatibility  
			update_post_meta( $rule_id, '_b2bsk_applies_to_ids', $applies_ids );
			
			// Delete existing optimized entries
			delete_post_meta( $rule_id, '_b2bsk_applies_to_product_id' );
			delete_post_meta( $rule_id, '_b2bsk_applies_to_category_id' );
			delete_post_meta( $rule_id, '_b2bsk_applies_to_tag_id' );
			
			// Add new optimized entries
			foreach ( $applies_ids as $id ) {
				if ( 'products' === $applies_type ) {
					add_post_meta( $rule_id, '_b2bsk_applies_to_product_id', absint( $id ) );
				} elseif ( 'categories' === $applies_type ) {
					add_post_meta( $rule_id, '_b2bsk_applies_to_category_id', absint( $id ) );
				} elseif ( 'tags' === $applies_type ) {
					add_post_meta( $rule_id, '_b2bsk_applies_to_tag_id', absint( $id ) );
				}
			}
		}
		
		// Clear related caches
		self::clear_rules_cache_for_rule( $rule_id );
	}

	/**
	 * Clear cache for a specific rule.
	 *
	 * @param int $rule_id Rule post ID.
	 */
	private static function clear_rules_cache_for_rule( $rule_id ) {
		global $wpdb;
		
		// Clear all rules transients - simpler and safer than trying to match specific patterns
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_rules_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_rules_' ) . '%'
			)
		);
	}
}

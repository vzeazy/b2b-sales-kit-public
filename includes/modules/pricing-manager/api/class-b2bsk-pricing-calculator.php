<?php
/**
 * B2B Sales Kit Pricing Calculator
 *
 * @package B2BSalesKit
 * @subpackage PricingManager
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\PricingManager\API;

use B2BSalesKit\Modules\DynamicRules\B2BSK_Pricing_Auditor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pricing Calculator class.
 *
 * Handles price calculations and auditing for different contexts.
 *
 * @since 1.0.0
 */
class B2BSK_Pricing_Calculator {

	/**
	 * Calculate pricing for a product in a given context.
	 *
	 * @param int                    $product_id Product ID.
	 * @param B2BSK_Pricing_Context $context    Pricing context.
	 * @param int                    $quantity   Quantity (optional).
	 * @return array Pricing data.
	 */
	public static function calculate_pricing( $product_id, $context, $quantity = 1 ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array(
				'error' => __( 'Invalid product', 'b2b-sales-kit' ),
			);
		}

		$group_id = $context->get_group_id();
		$context_type = $context->get_type();

		// Get base pricing data
		$standard_price = (float) $product->get_regular_price();
		$sale_price = (float) $product->get_sale_price();
		$display_price = $product->get_price();

		$result = array(
			'product_id' => $product_id,
			'context_type' => $context_type,
			'context_id' => $context->get_id(),
			'standard_price' => $standard_price,
			'sale_price' => $sale_price,
			'display_price' => (float) $display_price,
			'quantity' => $quantity,
		);

		// Context-specific pricing calculation
		switch ( $context_type ) {
			case 'customer':
				$result = array_merge( $result, self::calculate_customer_pricing( $product, $context, $quantity ) );
				break;

			case 'group':
				$result = array_merge( $result, self::calculate_group_pricing( $product, $context, $quantity ) );
				break;

			case 'b2c':
				$result = array_merge( $result, self::calculate_b2c_pricing( $product, $context, $quantity ) );
				break;

			default:
				$result['final_price'] = $display_price;
				$result['final_price_formatted'] = wc_price( $display_price );
				break;
		}

		// Calculate savings
		$final_price = $result['final_price'] ?? $display_price;
		$savings = $standard_price - $final_price;
		$savings_percentage = $standard_price > 0 ? ( $savings / $standard_price ) * 100 : 0;

		$result['savings'] = $savings;
		$result['savings_percentage'] = $savings_percentage;
		$result['savings_formatted'] = wc_price( abs( $savings ) );
		$result['has_savings'] = $savings > 0.01;
		$result['has_increase'] = $savings < -0.01;

		return $result;
	}

	/**
	 * Calculate customer-specific pricing.
	 *
	 * @param WC_Product             $product  Product object.
	 * @param B2BSK_Pricing_Context $context  Pricing context.
	 * @param int                    $quantity Quantity.
	 * @return array Pricing data.
	 */
	private static function calculate_customer_pricing( $product, $context, $quantity ) {
		$customer_id = $context->get_id();
		$group_id = $context->get_group_id();
		$product_id = $product->get_id();

		// Use existing pricing auditor for detailed breakdown
		$auditor = new B2BSK_Pricing_Auditor();
		$audit_data = $auditor->audit_price( $product_id, $group_id, $quantity );

		$result = array(
			'final_price' => $audit_data['final_price_raw'] ?? $product->get_price(),
			'final_price_formatted' => $audit_data['final_price'] ?? wc_price( $product->get_price() ),
			'pricing_steps' => $audit_data['steps'] ?? array(),
			'has_audit_data' => ! empty( $audit_data['steps'] ),
		);

		// Check for custom individual customer pricing
		$custom_price = get_user_meta( $customer_id, '_b2bsk_custom_price_' . $product_id, true );
		if ( ! empty( $custom_price ) && is_numeric( $custom_price ) ) {
			$result['custom_price'] = (float) $custom_price;
			$result['final_price'] = (float) $custom_price;
			$result['final_price_formatted'] = wc_price( $custom_price );
			$result['from_custom'] = true;
		}

		// Check for individual customer rules
		$customer_rules = self::get_customer_specific_rules( $customer_id, $product_id );
		$result['customer_rules'] = $customer_rules;
		$result['has_customer_rules'] = ! empty( $customer_rules );
		
		if ( ! empty( $customer_rules ) && empty( $result['from_custom'] ) ) {
			$result['from_rule'] = true;
		}

		// Check if price comes from group pricing
		if ( empty( $result['from_custom'] ) && empty( $result['from_rule'] ) ) {
			if ( self::has_group_base_pricing( $product_id, $group_id ) ) {
				$result['from_group'] = true;
			}
		}
		$result['has_group_base_pricing'] = self::has_group_base_pricing( $product_id, $group_id );

		// Add group context
		$result['group_id'] = $group_id;
		$result['group_name'] = \B2BSalesKit\Core\B2BSK_Helper::get_user_group_name( $customer_id );

		return $result;
	}

	/**
	 * Determine whether a group has explicit base pricing configured for a product.
	 *
	 * @param int          $product_id Product ID.
	 * @param string|int   $group_id Group ID.
	 * @return bool
	 */
	private static function has_group_base_pricing( $product_id, $group_id ) {
		if ( empty( $group_id ) || 'b2c' === $group_id ) {
			return false;
		}

		$group_regular_price = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
		$group_sale_price = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );
		$group_tiered_price = get_post_meta( $product_id, '_b2bsk_group_tiered_' . $group_id, true );

		return ! empty( $group_regular_price ) || ! empty( $group_sale_price ) || ( is_array( $group_tiered_price ) && ! empty( $group_tiered_price ) );
	}

	/**
	 * Calculate group-specific pricing.
	 *
	 * @param WC_Product             $product  Product object.
	 * @param B2BSK_Pricing_Context $context  Pricing context.
	 * @param int                    $quantity Quantity.
	 * @return array Pricing data.
	 */
	private static function calculate_group_pricing( $product, $context, $quantity ) {
		$group_id = $context->get_id();
		$product_id = $product->get_id();

		// Get group-specific pricing
		$group_regular_price = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
		$group_sale_price = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );

		$result = array(
			'group_regular_price' => $group_regular_price ? (float) $group_regular_price : null,
			'group_sale_price' => $group_sale_price ? (float) $group_sale_price : null,
			'has_group_pricing' => ! empty( $group_regular_price ) || ! empty( $group_sale_price ),
		);

		// Determine final price
		$final_price = $product->get_price();
		if ( ! empty( $group_sale_price ) ) {
			$final_price = (float) $group_sale_price;
		} elseif ( ! empty( $group_regular_price ) ) {
			$final_price = (float) $group_regular_price;
		}

		$result['final_price'] = $final_price;
		$result['final_price_formatted'] = wc_price( $final_price );

		// Check for tiered pricing
		$tiered_data = get_post_meta( $product_id, '_b2bsk_group_tiered_' . $group_id, true );
		if ( is_array( $tiered_data ) && ! empty( $tiered_data ) ) {
			$applicable_tier = self::get_applicable_tier( $tiered_data, $quantity );
			if ( $applicable_tier ) {
				$result['tiered_price'] = (float) $applicable_tier['price'];
				$result['tiered_quantity'] = (int) $applicable_tier['qty'];
				$result['final_price'] = (float) $applicable_tier['price'];
				$result['final_price_formatted'] = wc_price( $applicable_tier['price'] );
				$result['has_tiered_pricing'] = true;
			}
		}

		return $result;
	}

	/**
	 * Calculate B2C pricing.
	 *
	 * @param WC_Product             $product  Product object.
	 * @param B2BSK_Pricing_Context $context  Pricing context.
	 * @param int                    $quantity Quantity.
	 * @return array Pricing data.
	 */
	private static function calculate_b2c_pricing( $product, $context, $quantity ) {
		$final_price = $product->get_price();

		return array(
			'final_price' => (float) $final_price,
			'final_price_formatted' => wc_price( $final_price ),
			'is_on_sale' => $product->is_on_sale(),
			'sale_price_dates' => array(
				'from' => $product->get_date_on_sale_from(),
				'to' => $product->get_date_on_sale_to(),
			),
		);
	}

	/**
	 * Get customer-specific pricing rules for a product.
	 *
	 * @param int $customer_id Customer ID.
	 * @param int $product_id  Product ID.
	 * @return array Customer rules.
	 */
	private static function get_customer_specific_rules( $customer_id, $product_id ) {
		$rules = get_posts( array(
			'post_type' => 'b2bsk_price_rule',
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'meta_query' => array(
				'relation' => 'AND',
				array(
					'key' => '_b2bsk_applies_to_user_id',
					'value' => $customer_id,
					'compare' => '=',
				),
				array(
					'key' => '_b2bsk_applies_to_product_id',
					'value' => $product_id,
					'compare' => '=',
				),
			),
		) );

		$customer_rules = array();
		foreach ( $rules as $rule ) {
			$rule_type = get_post_meta( $rule->ID, '_b2bsk_rule_type', true );
			$rule_value = get_post_meta( $rule->ID, '_b2bsk_rule_value', true );
			$created_via = get_post_meta( $rule->ID, '_b2bsk_rule_created_via', true );

			$customer_rules[] = array(
				'id' => $rule->ID,
				'name' => $rule->post_title,
				'type' => $rule_type,
				'value' => (float) $rule_value,
				'value_formatted' => wc_price( $rule_value ),
				'created_via' => $created_via,
				'created_date' => $rule->post_date,
				'edit_url' => admin_url( 'post.php?post=' . $rule->ID . '&action=edit' ),
			);
		}

		return $customer_rules;
	}

	/**
	 * Get applicable tier for quantity.
	 *
	 * @param array $tiered_data Tiered pricing data.
	 * @param int   $quantity    Quantity.
	 * @return array|null Applicable tier or null.
	 */
	private static function get_applicable_tier( $tiered_data, $quantity ) {
		$applicable_tier = null;

		foreach ( $tiered_data as $tier ) {
			if ( $quantity >= $tier['qty'] ) {
				$applicable_tier = $tier;
			}
		}

		return $applicable_tier;
	}

	/**
	 * Get pricing source description.
	 *
	 * @param array $pricing_data Pricing data from calculate_pricing().
	 * @return string Source description.
	 */
	public static function get_pricing_source( $pricing_data ) {
		$context_type = $pricing_data['context_type'] ?? 'unknown';

		switch ( $context_type ) {
			case 'customer':
				if ( ! empty( $pricing_data['customer_rules'] ) ) {
					$rule_count = count( $pricing_data['customer_rules'] );
					return sprintf(
						/* translators: %d: number of rules */
						_n( 'Individual Rule', '%d Individual Rules', $rule_count, 'b2b-sales-kit' ),
						$rule_count
					);
				} elseif ( ! empty( $pricing_data['group_name'] ) ) {
					return sprintf(
						/* translators: %s: group name */
						__( 'Group: %s', 'b2b-sales-kit' ),
						$pricing_data['group_name']
					);
				}
				return __( 'Standard Price', 'b2b-sales-kit' );

			case 'group':
				if ( ! empty( $pricing_data['has_tiered_pricing'] ) ) {
					return sprintf(
						/* translators: %d: quantity threshold */
						__( 'Tiered (Qty %d+)', 'b2b-sales-kit' ),
						$pricing_data['tiered_quantity']
					);
				} elseif ( ! empty( $pricing_data['has_group_pricing'] ) ) {
					return __( 'Group Price', 'b2b-sales-kit' );
				}
				return __( 'Standard Price', 'b2b-sales-kit' );

			case 'b2c':
				if ( ! empty( $pricing_data['is_on_sale'] ) ) {
					return __( 'Sale Price', 'b2b-sales-kit' );
				}
				return __( 'Regular Price', 'b2b-sales-kit' );

			default:
				return __( 'Unknown', 'b2b-sales-kit' );
		}
	}
}

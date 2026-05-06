<?php
/**
 * B2B Sales Kit Pricing Auditor
 *
 * @package B2BSalesKit
 * @subpackage DynamicRules
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\DynamicRules;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pricing Auditor class.
 *
 * Provides detailed step-by-step price calculation breakdown for debugging and transparency.
 *
 * @since 1.0.0
 */
class B2BSK_Pricing_Auditor {

	/**
	 * Audit the price calculation for a product and group.
	 *
	 * @param int $product_id Product ID.
	 * @param int $group_id   Group ID.
	 * @param int $quantity   Quantity (optional).
	 * @return array Audit data with steps and final price.
	 */
	public function audit_price( $product_id, $group_id, $quantity = 1 ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array(
				'error' => __( 'Invalid product', 'b2b-sales-kit' ),
			);
		}

		$steps = array();
		
		// Step 1: Base price (get original price directly from meta to avoid filters)
		// Use a new product object to ensure we get the unfiltered price, as the original $product may be filtered.
		$unfiltered_product = wc_get_product( $product_id );
		$base_price = $unfiltered_product->get_regular_price( 'edit' );

		$steps[] = array(
			'name' => __( 'Standard Price', 'b2b-sales-kit' ),
			'value' => wc_price( $base_price ),
			'source' => __( 'WooCommerce Product', 'b2b-sales-kit' ),
			'status' => 'base',
			'raw_value' => $base_price,
		);

		// Step 2: Check for sale price (get original sale price directly from meta)
		$sale_price = get_post_meta( $product_id, '_sale_price', true );
		if ( empty( $sale_price ) ) {
			$sale_price = $product->get_sale_price(); // Fallback
		}
		if ( $sale_price && $sale_price < $base_price ) {
			$steps[] = array(
				'name' => __( 'Product Sale Price', 'b2b-sales-kit' ),
				'value' => wc_price( $sale_price ),
				'source' => __( 'WooCommerce Sale Price', 'b2b-sales-kit' ),
				'status' => 'applied',
				'note' => __( 'Sale price replaces regular price.', 'b2b-sales-kit' ),
				'raw_value' => $sale_price,
			);
			$current_price = $sale_price;
		} else {
			$current_price = $base_price;
		}

		// Step 3: Group-specific pricing
		$group_regular_price = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
		$group_sale_price = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );
		
		if ( $group_regular_price !== '' ) {
			$steps[] = array(
				'name' => __( 'Manual Group Price (Override)', 'b2b-sales-kit' ),
				'value' => wc_price( $group_regular_price ),
				'source' => __( 'B2B Sales Kit - Manual Pricing', 'b2b-sales-kit' ),
				'status' => 'applied',
				'note' => __( 'Manual group price is FINAL and overrides all dynamic pricing rules.', 'b2b-sales-kit' ),
				'raw_value' => $group_regular_price,
				'rule_type' => 'manual_group_price',
			);
			$current_price = $group_regular_price;

			// If group price is set, skip all remaining steps (no dynamic rules applied)
			$steps = apply_filters( 'b2bsk_pricing_auditor_steps', $steps, $product_id, $group_id, $quantity, $current_price );
			$final_price_rounded = round( $current_price, wc_get_price_decimals() );

			return array(
				'steps' => $steps,
				'final_price' => wc_price( $final_price_rounded ),
				'final_price_raw' => $final_price_rounded,
				'current_price' => $current_price,
			);
		}

		if ( $group_sale_price !== '' && ( ! $group_regular_price || $group_sale_price < $group_regular_price ) ) {
			$steps[] = array(
				'name' => __( 'Manual Group Sale Price (Override)', 'b2b-sales-kit' ),
				'value' => wc_price( $group_sale_price ),
				'source' => __( 'B2B Sales Kit - Manual Pricing', 'b2b-sales-kit' ),
				'status' => 'applied',
				'note' => __( 'Manual group sale price is FINAL and overrides all dynamic pricing rules.', 'b2b-sales-kit' ),
				'raw_value' => $group_sale_price,
				'rule_type' => 'manual_group_price',
			);
			$current_price = $group_sale_price;

			// If group price is set, skip all remaining steps (no dynamic rules applied)
			$steps = apply_filters( 'b2bsk_pricing_auditor_steps', $steps, $product_id, $group_id, $quantity, $current_price );
			$final_price_rounded = round( $current_price, wc_get_price_decimals() );

			return array(
				'steps' => $steps,
				'final_price' => wc_price( $final_price_rounded ),
				'final_price_raw' => $final_price_rounded,
				'current_price' => $current_price,
			);
		}

		// Step 4: Check tiered pricing
		$tiered_data = get_post_meta( $product_id, '_b2bsk_group_tiered_' . $group_id, true );
		if ( is_array( $tiered_data ) && ! empty( $tiered_data ) && $quantity > 1 ) {
			$applicable_tier = null;
			foreach ( $tiered_data as $tier ) {
				if ( $quantity >= $tier['qty'] ) {
					$applicable_tier = $tier;
				}
			}
			
			if ( $applicable_tier ) {
				$steps[] = array(
					'name' => sprintf(
						/* translators: %d: quantity threshold */
						__( 'Tiered Pricing (Qty %d+)', 'b2b-sales-kit' ),
						$applicable_tier['qty']
					),
					'value' => wc_price( $applicable_tier['price'] ),
					'source' => __( 'Group Tiered Pricing', 'b2b-sales-kit' ),
					'status' => 'applied',
					'note' => sprintf(
						/* translators: %d: quantity */
						__( 'Applied for quantity of %d', 'b2b-sales-kit' ),
						$quantity
					),
					'raw_value' => $applicable_tier['price'],
				);
				$current_price = $applicable_tier['price'];
			}
		}

		// Step 5: Dynamic rules (only applied if no group pricing is set)
		$dynamic_rules_module = b2bsk()->get_core()->get_module( 'dynamic_rules' );
		if ( $dynamic_rules_module ) {
			// Get applicable rules
			$context = array(
				'user_id' => get_current_user_id(),
				'product_id' => $product_id,
				'group_id' => $group_id,
				'quantity' => $quantity,
			);
			
			$applicable_rules = B2BSK_Helper::get_applicable_rules( 'discount', $context );
			
			if ( ! empty( $applicable_rules ) ) {
				foreach ( $applicable_rules as $rule ) {
					$rule_id = isset( $rule['id'] ) ? $rule['id'] : 0;
					$rule_type = isset( $rule['type'] ) ? $rule['type'] : '';
					$rule_value = isset( $rule['value'] ) ? floatval( $rule['value'] ) : 0;
					$rule_priority = isset( $rule['priority'] ) ? $rule['priority'] : 10;
					
					$old_price = $current_price;
					$new_price = $current_price;
					$note = '';
					
					if ( 'discount_percentage' === $rule_type && $rule_value > 0 ) {
						$discount_amount = $current_price * ( $rule_value / 100 );
						$new_price = round( $current_price - $discount_amount, wc_get_price_decimals() );
						$note = sprintf(
							/* translators: %s: discount percentage */
							__( '-%s%% applied.', 'b2b-sales-kit' ),
							$rule_value
						);
					} elseif ( 'discount_amount' === $rule_type && $rule_value > 0 ) {
						$new_price = round( max( 0, $current_price - $rule_value ), wc_get_price_decimals() );
						$note = sprintf(
							/* translators: %s: discount amount */
							__( '-%s discount applied.', 'b2b-sales-kit' ),
							wc_price( $rule_value )
						);
						} elseif ( 'fixed_price' === $rule_type && $rule_value > 0 ) {
							$new_price = round( $rule_value, wc_get_price_decimals() );
							$note = __( 'Fixed price set.', 'b2b-sales-kit' );
						} elseif ( 'meta_or_discount' === $rule_type ) {
							$resolver = new B2BSK_Meta_Price_Resolver();
							$meta_config = array(
								'type'         => sanitize_key( get_post_meta( $rule_id, '_b2bsk_meta_source_type', true ) ),
								'source_key'   => sanitize_text_field( get_post_meta( $rule_id, '_b2bsk_meta_source_key', true ) ),
								'path_lines'   => array(),
								'allow_parent' => 'no' !== get_post_meta( $rule_id, '_b2bsk_meta_source_allow_parent', true ),
							);

							if ( '' === $meta_config['type'] ) {
								$meta_config['type'] = 'native';
							}

							$raw_paths = get_post_meta( $rule_id, '_b2bsk_meta_source_paths', true );
							if ( is_string( $raw_paths ) && '' !== trim( $raw_paths ) ) {
								$meta_config['path_lines'] = preg_split( '/\r\n|\r|\n/', $raw_paths );
							}

							$profile_key = sanitize_text_field( get_post_meta( $rule_id, '_b2bsk_meta_source_profile', true ) );
							if ( '' !== $profile_key ) {
								$profiles = apply_filters( 'b2bsk_meta_price_profiles', array(), $context, $rule_id );
								if ( isset( $profiles[ $profile_key ] ) && is_array( $profiles[ $profile_key ] ) ) {
									$meta_config = wp_parse_args( $meta_config, $profiles[ $profile_key ] );
								}
							}

							$meta_result = $resolver->resolve_price( $context, $meta_config );
							if ( ! empty( $meta_result['found'] ) && isset( $meta_result['price'] ) ) {
								$new_price = round( (float) $meta_result['price'], wc_get_price_decimals() );
								$note = sprintf(
									/* translators: 1: source code, 2: source detail */
									__( 'Meta price applied (%1$s: %2$s).', 'b2b-sales-kit' ),
									$meta_result['source_code'],
									$meta_result['source_detail']
								);
							} else {
								$fallback_percentage = (float) $rule_value;
								$new_price = round( max( 0, $current_price * ( 1 - ( $fallback_percentage / 100 ) ) ), wc_get_price_decimals() );
								$note = sprintf(
									/* translators: %s: discount percentage */
									__( 'No meta price found, fallback discount applied (-%s%%).', 'b2b-sales-kit' ),
									$fallback_percentage
								);
							}
						}
					
					// Only add step if price changed
					if ( abs( $new_price - $old_price ) > 0.01 ) {
						$steps[] = array(
							'name' => sprintf(
								/* translators: %s: rule title */
								__( 'Dynamic Rule: %s', 'b2b-sales-kit' ),
								get_the_title( $rule_id )
							),
							'value' => wc_price( $new_price ),
							'source' => sprintf(
								/* translators: 1: rule ID, 2: priority */
								__( 'Rule #%1$d (Priority %2$d)', 'b2b-sales-kit' ),
								$rule_id,
								$rule_priority
							),
							'status' => 'applied',
							'note' => $note,
							'raw_value' => $new_price,
							'rule_type' => $rule_type,
						);
						$current_price = $new_price;
					}
				}
			}
		}

		// Allow other modules to add steps
		$steps = apply_filters( 'b2bsk_pricing_auditor_steps', $steps, $product_id, $group_id, $quantity, $current_price );

		// Ensure final price is properly rounded
		$final_price_rounded = round( $current_price, wc_get_price_decimals() );
		
		return array(
			'title' => sprintf(
				/* translators: %s: product name */
				__( 'Price Calculation for %s', 'b2b-sales-kit' ),
				$product->get_name()
			),
			'steps' => $steps,
			'final_price' => wc_price( $final_price_rounded ),
			'final_price_raw' => $final_price_rounded,
		);
	}
}

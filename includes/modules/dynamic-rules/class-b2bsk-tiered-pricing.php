<?php
/**
 * Tiered Pricing Engine
 *
 * Handles quantity-based tiered pricing and tier management.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/DynamicRules
 */

namespace B2BSalesKit\Modules\DynamicRules;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Tiered Pricing Engine Class
 */
class B2BSK_Tiered_Pricing {

	/**
	 * Get tiered price for a product based on quantity.
	 *
	 * @param int $product_id Product ID.
	 * @param int $quantity   Quantity.
	 * @param int $user_id    User ID. Default 0 for current user.
	 * @return float|false Tiered price or false if no tiers apply.
	 */
	public function get_tiered_price( $product_id, $quantity, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Always try to get group ID, regardless of module status
		// If groups module is inactive, get_user_group will return false anyway
		$group_id = B2BSK_Helper::get_user_group( $user_id );

		// Try group-specific tiers first if user has a group
		if ( $group_id ) {
			$tier_data = $this->get_product_tiers( $product_id, $group_id );
			if ( ! empty( $tier_data ) ) {
				return $this->calculate_tier_discount( $tier_data, $quantity );
			}
		}

		// Fallback to B2C tiered pricing
		return $this->get_b2c_tiered_price( $product_id, $quantity );
	}

	/**
	 * Get product tiers for a group.
	 *
	 * @param int $product_id Product ID.
	 * @param int $group_id   Group ID. 0 for B2C tiers.
	 * @return array Array of tier data.
	 */
	public function get_product_tiers( $product_id, $group_id = 0 ) {
		if ( $group_id ) {
			$tier_data = get_post_meta( $product_id, '_b2bsk_group_tiered_' . $group_id, true );
		} else {
			$tier_data = get_post_meta( $product_id, '_b2bsk_b2c_tiered', true );
		}

		if ( ! $tier_data || ! is_array( $tier_data ) ) {
			return array();
		}

		// Sort tiers by quantity (ascending).
		usort( $tier_data, function( $a, $b ) {
			return $a['qty'] - $b['qty'];
		});

		return $tier_data;
	}

	/**
	 * Calculate tier price based on quantity.
	 *
	 * @param array $tier_data Array of tier data.
	 * @param int   $quantity  Quantity.
	 * @return float|false Tier price or false if no tier applies.
	 */
	public function calculate_tier_discount( $tier_data, $quantity ) {
		if ( empty( $tier_data ) ) {
			return false;
		}

		$applicable_tier = null;

		// Find the highest quantity tier that applies.
		foreach ( $tier_data as $tier ) {
			if ( isset( $tier['qty'], $tier['price'] ) && $quantity >= $tier['qty'] ) {
				$applicable_tier = $tier;
			}
		}

		if ( $applicable_tier ) {
			return (float) $applicable_tier['price'];
		}

		return false;
	}

	/**
	 * Set product tiers for a group.
	 *
	 * @param int   $product_id Product ID.
	 * @param int   $group_id   Group ID. 0 for B2C tiers.
	 * @param array $tier_data  Array of tier data.
	 * @return bool True on success, false on failure.
	 */
	public function set_product_tiers( $product_id, $group_id, $tier_data ) {
		if ( ! $product_id || ! is_array( $tier_data ) ) {
			return false;
		}

		// Validate tier data.
		$validated_tiers = array();
		foreach ( $tier_data as $tier ) {
			if ( isset( $tier['qty'], $tier['price'] ) && $tier['qty'] > 0 && $tier['price'] >= 0 ) {
				$validated_tiers[] = array(
					'qty'   => absint( $tier['qty'] ),
					'price' => B2BSK_Helper::tofloat( $tier['price'] ),
				);
			}
		}

		// Sort by quantity.
		usort( $validated_tiers, function( $a, $b ) {
			return $a['qty'] - $b['qty'];
		});

		if ( $group_id ) {
			$meta_key = '_b2bsk_group_tiered_' . $group_id;
		} else {
			$meta_key = '_b2bsk_b2c_tiered';
		}

		if ( empty( $validated_tiers ) ) {
			return delete_post_meta( $product_id, $meta_key );
		} else {
			return update_post_meta( $product_id, $meta_key, $validated_tiers );
		}
	}

	/**
	 * Get next tier information for a product.
	 *
	 * @param int $product_id      Product ID.
	 * @param int $current_quantity Current quantity.
	 * @param int $user_id         User ID. Default 0 for current user.
	 * @return array|false Next tier info or false if no next tier.
	 */
	public function get_next_tier_info( $product_id, $current_quantity, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Always try to get group ID, regardless of module status
		$group_id = B2BSK_Helper::get_user_group( $user_id );

		// Try group-specific tiers first if user has a group
		if ( $group_id ) {
			$tier_data = $this->get_product_tiers( $product_id, $group_id );
			if ( ! empty( $tier_data ) ) {
				// Process group tiers
				foreach ( $tier_data as $tier ) {
					if ( $tier['qty'] > $current_quantity ) {
						return array(
							'quantity'       => $tier['qty'],
							'price'          => $tier['price'],
							'quantity_needed' => $tier['qty'] - $current_quantity,
						);
					}
				}
				return false;
			}
		}

		// Fallback to B2C tiers
		$tier_data = $this->get_product_tiers( $product_id, 0 );

		if ( empty( $tier_data ) ) {
			return false;
		}

		// Find the next tier.
		foreach ( $tier_data as $tier ) {
			if ( $tier['qty'] > $current_quantity ) {
				return array(
					'quantity'       => $tier['qty'],
					'price'          => $tier['price'],
					'quantity_needed' => $tier['qty'] - $current_quantity,
				);
			}
		}

		return false;
	}

	/**
	 * Get B2C tiered price.
	 *
	 * @param int $product_id Product ID.
	 * @param int $quantity   Quantity.
	 * @return float|false Tiered price or false if no tiers apply.
	 */
	private function get_b2c_tiered_price( $product_id, $quantity ) {
		$tier_data = $this->get_product_tiers( $product_id, 0 );

		if ( empty( $tier_data ) ) {
			return false;
		}

		return $this->calculate_tier_discount( $tier_data, $quantity );
	}

	/**
	 * Get total quantity of a product in cart (including variations).
	 *
	 * @param int      $product_id Product ID.
	 * @param \WC_Cart $cart       Cart object.
	 * @param bool     $sum_variations Whether to sum variations of a variable product.
	 * @return int Total quantity.
	 */
	public function get_product_quantity_in_cart( $product_id, $cart, $sum_variations = false ) {
		if ( ! $cart ) {
			return 0;
		}

		$quantity = 0;

		foreach ( $cart->get_cart() as $cart_item ) {
			$item_product_id = $cart_item['product_id'];
			$item_variation_id = $cart_item['variation_id'];

			if ( $sum_variations ) {
				// For variable products, sum all variations.
				if ( $item_product_id == $product_id ) {
					$quantity += $cart_item['quantity'];
				}
			} else {
				// Exact match (including variations).
				if ( $item_product_id == $product_id || $item_variation_id == $product_id ) {
					$quantity += $cart_item['quantity'];
				}
			}
		}

		return $quantity;
	}

	/**
	 * Check if product has tiered pricing.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id    User ID. Default 0 for current user.
	 * @return bool True if product has tiered pricing.
	 */
	public function has_tiered_pricing( $product_id, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Always try to get group ID, regardless of module status
		$group_id = B2BSK_Helper::get_user_group( $user_id );

		// Try group-specific tiers first if user has a group
		if ( $group_id ) {
			$tier_data = $this->get_product_tiers( $product_id, $group_id );
			if ( ! empty( $tier_data ) ) {
				return true;
			}
		}

		// Check B2C tiers
		$tier_data = $this->get_product_tiers( $product_id, 0 );
		return ! empty( $tier_data );
	}

	/**
	 * Get tiered pricing table data for display.
	 *
	 * @param int $product_id Product ID. Default 0 for current user.
	 * @param int $user_id    User ID. Default 0 for current user.
	 * @return array Array of tier display data.
	 */
	public function get_tiered_pricing_table_data( $product_id, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Always try to get group ID if user is logged in, regardless of module status
		$group_id = 0;
		if ( $user_id ) {
			$group_id = B2BSK_Helper::get_user_group( $user_id );
		}

		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit: get_tiered_pricing_table_data - user_id: ' . $user_id . ', group_id: ' . var_export( $group_id, true ) );
		}

		$tier_data = array();

		// Try group-specific tiers first if user has a group
		if ( $group_id ) {
			$tier_data = $this->get_product_tiers( $product_id, $group_id );
			if ( WP_DEBUG && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: get_tiered_pricing_table_data - group tier_data: ' . print_r( $tier_data, true ) );
			}
		}

		// Always check B2C tiers if no group tiers or user has no group
		if ( empty( $tier_data ) ) {
			$tier_data = $this->get_product_tiers( $product_id, 0 );
			if ( WP_DEBUG && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: get_tiered_pricing_table_data - B2C tier_data: ' . print_r( $tier_data, true ) );
			}
		}

		if ( empty( $tier_data ) ) {
			if ( WP_DEBUG && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: get_tiered_pricing_table_data - no tier data found for product ' . $product_id );
			}
			return array();
		}

		$table_data = array();

		foreach ( $tier_data as $tier ) {
			$table_data[] = array(
				'quantity'    => $tier['qty'],
				'price'       => $tier['price'],
				'price_html'  => wc_price( $tier['price'] ),
				'savings'     => $this->calculate_tier_savings( $product_id, $tier['qty'], $tier['price'] ),
			);
		}

		return $table_data;
	}

	/**
	 * Calculate savings for a tier.
	 *
	 * @param int   $product_id Product ID.
	 * @param int   $quantity   Tier quantity.
	 * @param float $tier_price Tier price.
	 * @return array Savings data.
	 */
	private function calculate_tier_savings( $product_id, $quantity, $tier_price ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array( 'amount' => 0, 'percentage' => 0 );
		}

		$regular_price = $product->get_regular_price();
		if ( ! $regular_price ) {
			return array( 'amount' => 0, 'percentage' => 0 );
		}

		$regular_total = $regular_price * $quantity;
		$tier_total = $tier_price * $quantity;
		$savings_amount = $regular_total - $tier_total;
		$savings_percentage = ( $savings_amount / $regular_total ) * 100;

		return array(
			'amount'     => $savings_amount,
			'percentage' => round( $savings_percentage, 2 ),
		);
	}

	/**
	 * Apply dynamic tiered pricing based on cart quantity.
	 *
	 * @param float $price      Current price.
	 * @param int   $product_id Product ID.
	 * @param int   $user_id    User ID.
	 * @return float Modified price.
	 */
	public function apply_dynamic_tiered_pricing( $price, $product_id, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Get current quantity in cart.
		$cart = WC()->cart;
		if ( ! $cart ) {
			return $price;
		}

		// Check if we should sum variations.
		$sum_variations = get_post_meta( $product_id, '_b2bsk_tiered_sum_up_variations', true );
		$quantity = $this->get_product_quantity_in_cart( $product_id, $cart, $sum_variations );

		if ( $quantity <= 0 ) {
			return $price;
		}

		$tiered_price = $this->get_tiered_price( $product_id, $quantity, $user_id );

		return $tiered_price !== false ? $tiered_price : $price;
	}

}
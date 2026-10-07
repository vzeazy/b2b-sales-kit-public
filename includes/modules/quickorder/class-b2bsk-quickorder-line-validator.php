<?php
/**
 * Canonical Quick Order line validation.
 *
 * This service is shared by the REST endpoint, the Quick Order AJAX fallback,
 * the ordering-suite AJAX endpoint, and administrator draft-order creation.
 * It is intentionally independent of the React store: the browser never
 * becomes authoritative for product identity, visibility, price, or quantity.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/QuickOrder
 */

namespace B2BSalesKit\Modules\QuickOrder;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates and normalizes Quick Order lines.
 */
class B2BSK_QuickOrder_Line_Validator {

	/** Maximum number of lines accepted by one request. */
	const MAX_ITEMS = 100;

	/** Maximum JSON/request payload accepted by one request. */
	const MAX_BODY_BYTES = 262144;

	/**
	 * Validate a collection of order lines.
	 *
	 * @param array $items      Raw request lines.
	 * @param int   $user_id    Effective customer/user context.
	 * @param int   $customer_id Acting customer ID, when an administrator is impersonating.
	 * @param array $options    Validation options.
	 * @return array Normalized valid lines and safe failures.
	 */
	public function validate_items( $items, $user_id = 0, $customer_id = 0, $options = array() ) {
		$user_id = absint( $user_id );
		if ( ! $user_id && function_exists( 'get_current_user_id' ) ) {
			$user_id = get_current_user_id();
		}

		$options = wp_parse_args(
			$options,
			array(
				'require_attributes'     => false,
				'allow_legacy_variation' => false,
				'allow_price_override'   => false,
				'check_visibility'       => true,
				'check_existing_cart'    => false,
			)
		);

		if ( ! is_array( $items ) || empty( $items ) ) {
			return array(
				'valid'    => false,
				'items'    => array(),
				'failures' => array(
					$this->failure( array(), 0, 'empty_request' ),
				),
			);
		}

		if ( count( $items ) > self::MAX_ITEMS ) {
			return array(
				'valid'    => false,
				'items'    => array(),
				'failures' => array(
					$this->failure( array(), 0, 'request_too_large' ),
				),
			);
		}

		$valid_items = array();
		$failures    = array();
		$cumulative  = array();

		foreach ( $items as $index => $item ) {
			$result = $this->validate_line( $item, $index, $user_id, $customer_id, $options );
			if ( ! empty( $result['valid'] ) ) {
				$line = $result['line'];
				$identity = $line['variation_id'] ? 'variation:' . $line['variation_id'] : 'product:' . $line['product_id'];
				$existing_quantity = 0;
				if ( ! empty( $options['check_existing_cart'] ) && function_exists( 'WC' ) && WC() && WC()->cart ) {
					$existing_quantity = $this->get_existing_cart_quantity( $line['product_id'], $line['variation_id'] );
				}
				$requested_total = $existing_quantity + ( $cumulative[ $identity ] ?? 0 ) + (int) $line['quantity'];
				if ( ! empty( $line['quantity_rules']['max'] ) && $requested_total > (int) $line['quantity_rules']['max'] ) {
					$failures[] = $this->failure( $item, $index, 'quantity_above_maximum' );
					continue;
				}
				$cumulative[ $identity ] = ( $cumulative[ $identity ] ?? 0 ) + (int) $line['quantity'];
				$valid_items[] = $line;
			} else {
				$failures[] = $result['failure'];
			}
		}

		return array(
			'valid'    => ! empty( $valid_items ),
			'items'    => $valid_items,
			'failures' => $failures,
		);
	}

	/**
	 * Validate and normalize one line.
	 *
	 * @param mixed $item         Raw line.
	 * @param int   $index        Zero-based line index.
	 * @param int   $user_id      Effective customer/user context.
	 * @param int   $customer_id  Acting customer ID.
	 * @param array $options      Validation options.
	 * @return array Result containing either line or failure.
	 */
	public function validate_line( $item, $index, $user_id = 0, $customer_id = 0, $options = array() ) {
		if ( ! is_array( $item ) ) {
			return array(
				'valid'   => false,
				'failure' => $this->failure( array(), $index, 'invalid_line' ),
			);
		}

		$client_key = $this->get_client_key( $item, $index );
		$product_raw = isset( $item['product_id'] ) ? $item['product_id'] : ( isset( $item['id'] ) ? $item['id'] : 0 );
		$variation_raw = isset( $item['variation_id'] ) ? $item['variation_id'] : 0;
		$product_id = $this->safe_absint( $product_raw );
		$variation_id = $this->safe_absint( $variation_raw );

		if ( $product_id <= 0 ) {
			return array(
				'valid'   => false,
				'failure' => $this->failure( $item, $index, 'invalid_product' ),
			);
		}

		$quantity = $this->parse_positive_integer( isset( $item['quantity'] ) ? $item['quantity'] : null );
		if ( false === $quantity ) {
			return array(
				'valid'   => false,
				'failure' => $this->failure( $item, $index, 'invalid_quantity' ),
			);
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array(
				'valid'   => false,
				'failure' => $this->failure( $item, $index, 'product_not_found' ),
			);
		}

		$parent_product = $product;
		$variation      = null;
		$parent_id      = $product_id;

		// Accept an old line containing the variation ID in product_id only when
		// an explicitly legacy caller opts in. The canonical Quick Order route
		// always sends parent product_id + variation_id.
		if ( $variation_id > 0 || 'variation' === $product->get_type() || 'product_variation' === get_post_type( $product_id ) ) {
			if ( $variation_id <= 0 ) {
				if ( empty( $options['allow_legacy_variation'] ) ) {
					return array(
						'valid'   => false,
						'failure' => $this->failure( $item, $index, 'variation_identity_required' ),
					);
				}
				$variation_id = $product_id;
			}
			$variation = wc_get_product( $variation_id );
			if ( ! $variation || 'variation' !== $variation->get_type() ) {
				return array(
					'valid'   => false,
					'failure' => $this->failure( $item, $index, 'invalid_variation' ),
				);
			}
			$parent_id = absint( $variation->get_parent_id() );
			if ( ! $parent_id ) {
				return array(
					'valid'   => false,
					'failure' => $this->failure( $item, $index, 'invalid_variation' ),
				);
			}
			$parent_product = wc_get_product( $parent_id );
			if ( ! $parent_product || 'variable' !== $parent_product->get_type() ) {
				return array(
					'valid'   => false,
					'failure' => $this->failure( $item, $index, 'invalid_variation' ),
				);
			}

			// A canonical request must identify the parent. The legacy branch is
			// the only exception, and it is limited to old shared-manager callers.
			if ( $product_id !== $parent_id && $product_id !== $variation_id ) {
				return array(
					'valid'   => false,
					'failure' => $this->failure( $item, $index, 'variation_parent_mismatch' ),
				);
			}
			if ( $product_id === $variation_id && empty( $options['allow_legacy_variation'] ) ) {
				return array(
					'valid'   => false,
					'failure' => $this->failure( $item, $index, 'variation_parent_mismatch' ),
				);
			}
			if ( ! empty( $options['require_attributes'] ) && $product_id !== $parent_id ) {
				return array(
					'valid'   => false,
					'failure' => $this->failure( $item, $index, 'variation_parent_mismatch' ),
				);
			}

			$canonical_attributes = $this->normalize_attributes( $variation->get_variation_attributes() );
			$has_attributes      = array_key_exists( 'variation', $item ) || array_key_exists( 'variation_attributes', $item );
			$submitted_attributes = array_key_exists( 'variation', $item ) ? $item['variation'] : ( isset( $item['variation_attributes'] ) ? $item['variation_attributes'] : array() );

			if ( ! empty( $options['require_attributes'] ) && ! $has_attributes ) {
				return array(
					'valid'   => false,
					'failure' => $this->failure( $item, $index, 'variation_attributes_required' ),
				);
			}

			if ( $has_attributes && ! is_array( $submitted_attributes ) ) {
				return array(
					'valid'   => false,
					'failure' => $this->failure( $item, $index, 'invalid_variation_attributes' ),
				);
			}

			if ( $has_attributes && $this->normalize_attributes( $submitted_attributes ) !== $canonical_attributes ) {
				return array(
					'valid'   => false,
					'failure' => $this->failure( $item, $index, 'invalid_variation_attributes' ),
				);
			}

			$product = $variation;
		} elseif ( 'variable' === $product->get_type() ) {
			// Variable parents are display-only in both presentation modes.
			return array(
				'valid'   => false,
				'failure' => $this->failure( $item, $index, 'variation_required' ),
			);
		}

		$allowed_types = B2BSK_QuickOrder_Settings::get_setting( 'allowed_product_types', array( 'simple', 'variable' ) );
		$allowed_types = is_array( $allowed_types ) ? array_map( 'sanitize_key', $allowed_types ) : array( 'simple', 'variable' );
		if ( ! in_array( $parent_product->get_type(), $allowed_types, true ) ) {
			return array(
				'valid'   => false,
				'failure' => $this->failure( $item, $index, 'product_type_not_allowed' ),
			);
		}

		$context = $this->with_user_context(
			$user_id,
			function() use ( $product, $parent_product ) {
				$context_product = wc_get_product( $product->get_id() );
				$context_parent  = wc_get_product( $parent_product->get_id() );
				return array(
					'product' => $context_product ? $context_product : $product,
					'parent'  => $context_parent ? $context_parent : $parent_product,
				);
			}
		);
		$product        = $context['product'];
		$parent_product = $context['parent'];

		if ( 'publish' !== $parent_product->get_status() || 'publish' !== $product->get_status() ) {
			return array(
				'valid'   => false,
				'failure' => $this->failure( $item, $index, 'not_published' ),
			);
		}

		if ( ! empty( $options['check_visibility'] ) && ! $this->is_visible_to_user( $parent_id, $user_id ) ) {
			return array(
				'valid'   => false,
				'failure' => $this->failure( $item, $index, 'not_visible' ),
			);
		}

		if ( $variation && ! empty( $options['check_visibility'] ) && ! $this->is_visible_to_user( $variation_id, $user_id ) ) {
			return array(
				'valid'   => false,
				'failure' => $this->failure( $item, $index, 'not_visible' ),
			);
		}

		if ( $customer_id > 0 && current_user_can( 'manage_woocommerce' ) ) {
			if ( ! apply_filters( 'b2bsk_admin_can_order_product_for_customer', true, $parent_id, $customer_id ) || ( $variation && ! apply_filters( 'b2bsk_admin_can_order_product_for_customer', true, $variation_id, $customer_id ) ) ) {
				return array(
					'valid'   => false,
					'failure' => $this->failure( $item, $index, 'not_authorized_for_customer' ),
				);
			}
		}

		if ( ! $product->is_purchasable() ) {
			return array(
				'valid'   => false,
				'failure' => $this->failure( $item, $index, 'not_purchasable' ),
			);
		}

		$backorders_allowed = method_exists( $product, 'backorders_allowed' ) && $product->backorders_allowed();
		if ( ! $product->is_in_stock() && ! $backorders_allowed ) {
			return array(
				'valid'   => false,
				'failure' => $this->failure( $item, $index, 'out_of_stock' ),
			);
		}

		$rules      = $this->get_quantity_rules( $product, $user_id, $parent_id );
		$quantity_error = $this->validate_quantity( $quantity, $rules );
		if ( $quantity_error ) {
			return array(
				'valid'   => false,
				'failure' => $this->failure( $item, $index, $quantity_error ),
			);
		}
		if ( ! empty( $options['check_existing_cart'] ) && function_exists( 'WC' ) && WC() && WC()->cart ) {
			$existing_quantity = $this->get_existing_cart_quantity( $parent_id, $variation_id );
			if ( ! empty( $rules['max'] ) && $existing_quantity + $quantity > (int) $rules['max'] ) {
				return array(
					'valid'   => false,
					'failure' => $this->failure( $item, $index, 'quantity_above_maximum' ),
				);
			}
		}

		$line = array(
			'client_key'          => $client_key,
			'product_id'          => $parent_id,
			'variation_id'        => $variation ? $variation_id : 0,
			'variation'           => $variation ? $this->normalize_attributes( $variation->get_variation_attributes() ) : array(),
			'quantity'            => $quantity,
			'product'             => $product,
			'parent_product'      => $parent_product,
			'quantity_rules'      => $rules,
			'backorders_allowed'  => (bool) $backorders_allowed,
		);

		// Price overrides are deliberately dropped for normal frontend requests.
		// Only the authorized administrator draft-order caller opts in.
		if ( ! empty( $options['allow_price_override'] ) && array_key_exists( 'custom_price', $item ) && is_numeric( $item['custom_price'] ) && (float) $item['custom_price'] >= 0 ) {
			$line['custom_price'] = (float) $item['custom_price'];
		}

		return array(
			'valid' => true,
			'line'  => $line,
		);
	}

	/**
	 * Return effective min/max/step rules for a product and customer.
	 *
	 * @param \WC_Product $product   Product/variation.
	 * @param int          $user_id  Customer context.
	 * @param int          $parent_id Parent product ID.
	 * @return array Quantity rules.
	 */
	public function get_quantity_rules( $product, $user_id = 0, $parent_id = 0 ) {
		$minimum = method_exists( $product, 'get_min_purchase_quantity' ) ? (int) $product->get_min_purchase_quantity() : 1;
		$maximum = method_exists( $product, 'get_max_purchase_quantity' ) ? (int) $product->get_max_purchase_quantity() : -1;
		$minimum = max( 1, $minimum );
		$maximum = $maximum > 0 ? $maximum : PHP_INT_MAX;
		$parent_id = $parent_id ? absint( $parent_id ) : ( method_exists( $product, 'get_parent_id' ) ? absint( $product->get_parent_id() ) : 0 );

		$group_id = 0;
		if ( $user_id ) {
			$group_id = B2BSK_Helper::get_user_group( $user_id );
		}

		if ( $group_id ) {
			$min_rule = $this->get_quantity_meta( $product->get_id(), $parent_id, array( '_b2bsk_min_quantity_' . absint( $group_id ), '_b2bsk_min_qty_' . absint( $group_id ) ) );
			$max_rule = $this->get_quantity_meta( $product->get_id(), $parent_id, array( '_b2bsk_max_quantity_' . absint( $group_id ), '_b2bsk_max_qty_' . absint( $group_id ) ) );
			$step_rule = $this->get_quantity_meta( $product->get_id(), $parent_id, array( '_b2bsk_required_multiple_' . absint( $group_id ), '_b2bsk_step_qty_' . absint( $group_id ) ) );

			if ( '' !== $min_rule && is_numeric( $min_rule ) && (int) $min_rule > 0 ) {
				$minimum = max( $minimum, (int) $min_rule );
			}
			if ( '' !== $max_rule && is_numeric( $max_rule ) && (int) $max_rule > 0 ) {
				$maximum = min( $maximum, (int) $max_rule );
			}
			$step = ( '' !== $step_rule && is_numeric( $step_rule ) && (int) $step_rule > 0 ) ? (int) $step_rule : 1;
		} else {
			$step = 1;
		}

		$global_max = absint( B2BSK_QuickOrder_Settings::get_setting( 'max_quantity_per_item', 999 ) );
		if ( $global_max > 0 ) {
			$maximum = min( $maximum, $global_max );
		}

		$backorders_allowed = method_exists( $product, 'backorders_allowed' ) && $product->backorders_allowed();
		if ( method_exists( $product, 'managing_stock' ) && $product->managing_stock() && ! $backorders_allowed ) {
			$stock_quantity = $product->get_stock_quantity();
			if ( null !== $stock_quantity && '' !== $stock_quantity ) {
				$maximum = min( $maximum, max( 0, (int) $stock_quantity ) );
			}
		}

		return array(
			'min'  => $minimum,
			'max'  => $maximum === PHP_INT_MAX ? 0 : max( 0, $maximum ),
			'step' => max( 1, $step ),
		);
	}

	/**
	 * Validate a positive integer against quantity rules.
	 *
	 * @param int   $quantity Requested quantity.
	 * @param array $rules    Quantity rules.
	 * @return string Empty string when valid, otherwise a stable reason code.
	 */
	public function validate_quantity( $quantity, $rules ) {
		if ( $quantity < (int) $rules['min'] ) {
			return 'quantity_below_minimum';
		}
		if ( ! empty( $rules['max'] ) && $quantity > (int) $rules['max'] ) {
			return 'quantity_above_maximum';
		}
		if ( ! empty( $rules['step'] ) && 0 !== ( $quantity % (int) $rules['step'] ) ) {
			return 'quantity_step_invalid';
		}
		return '';
	}

	/**
	 * Convert a failure into the public, non-sensitive result shape.
	 *
	 * @param array $item  Raw item.
	 * @param int   $index Item index.
	 * @param string $code Stable reason code.
	 * @return array Safe failure.
	 */
	public function failure( $item, $index, $code ) {
		return array(
			'client_key'   => is_array( $item ) && isset( $item['client_key'] ) ? sanitize_text_field( $item['client_key'] ) : 'line-' . ( (int) $index + 1 ),
			'product_id'   => is_array( $item ) ? $this->safe_absint( isset( $item['product_id'] ) ? $item['product_id'] : ( isset( $item['id'] ) ? $item['id'] : 0 ) ) : 0,
			'variation_id' => is_array( $item ) ? $this->safe_absint( isset( $item['variation_id'] ) ? $item['variation_id'] : 0 ) : 0,
			'status'       => 'failed',
			'reason_code'  => sanitize_key( $code ),
		);
	}

	/**
	 * Get a bounded, stable client key.
	 *
	 * @param array $item  Raw item.
	 * @param int   $index Item index.
	 * @return string Client key.
	 */
	private function get_client_key( $item, $index ) {
		$key = isset( $item['client_key'] ) && is_scalar( $item['client_key'] ) ? sanitize_text_field( (string) $item['client_key'] ) : '';
		$key = substr( $key, 0, 80 );
		return '' !== $key ? $key : 'line-' . ( (int) $index + 1 );
	}

	/**
	 * Get the quantity already present for a canonical cart line.
	 *
	 * @param int $product_id Parent/simple product ID.
	 * @param int $variation_id Variation ID.
	 * @return int Existing quantity.
	 */
	private function get_existing_cart_quantity( $product_id, $variation_id ) {
		$total = 0;
		foreach ( (array) WC()->cart->get_cart() as $cart_item ) {
			if ( absint( $cart_item['product_id'] ?? 0 ) === absint( $product_id ) && absint( $cart_item['variation_id'] ?? 0 ) === absint( $variation_id ) ) {
				$total += absint( $cart_item['quantity'] ?? 0 );
			}
		}
		return $total;
	}

	/**
	 * Convert a scalar into a non-negative integer.
	 *
	 * @param mixed $value Raw value.
	 * @return int Parsed value.
	 */
	private function safe_absint( $value ) {
		return is_scalar( $value ) ? absint( $value ) : 0;
	}

	/**
	 * Parse an integer without accepting fractional or malformed values.
	 *
	 * @param mixed $value Raw value.
	 * @return int|false Parsed value.
	 */
	private function parse_positive_integer( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : false;
		}
		if ( is_float( $value ) ) {
			return $value > 0 && floor( $value ) === $value ? (int) $value : false;
		}
		if ( is_string( $value ) && preg_match( '/^[0-9]+$/', $value ) ) {
			$parsed = (int) $value;
			return $parsed > 0 ? $parsed : false;
		}
		return false;
	}

	/**
	 * Normalize a canonical WooCommerce variation attribute map.
	 *
	 * @param mixed $attributes Attribute map.
	 * @return array Normalized map.
	 */
	private function normalize_attributes( $attributes ) {
		if ( ! is_array( $attributes ) ) {
			return array();
		}
		$normalized = array();
		foreach ( $attributes as $key => $value ) {
			if ( ! is_scalar( $key ) || ! is_scalar( $value ) ) {
				continue;
			}
			$normalized[ sanitize_key( $key ) ] = sanitize_title( (string) $value );
		}
		ksort( $normalized );
		return $normalized;
	}

	/**
	 * Read quantity metadata from a variation first, then its parent.
	 *
	 * @param int   $product_id Product/variation ID.
	 * @param int   $parent_id  Parent ID.
	 * @param array $keys       Candidate meta keys.
	 * @return mixed Meta value or empty string.
	 */
	private function get_quantity_meta( $product_id, $parent_id, $keys ) {
		foreach ( $keys as $key ) {
			$value = get_post_meta( $product_id, $key, true );
			if ( '' !== $value && false !== $value && null !== $value ) {
				return $value;
			}
		}
		if ( $parent_id && $parent_id !== $product_id ) {
			foreach ( $keys as $key ) {
				$value = get_post_meta( $parent_id, $key, true );
				if ( '' !== $value && false !== $value && null !== $value ) {
					return $value;
				}
			}
		}
		return '';
	}

	/**
	 * Apply visibility through the canonical helper.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id    User ID.
	 * @return bool Visibility result.
	 */
	private function is_visible_to_user( $product_id, $user_id ) {
		return B2BSK_Helper::is_product_visible_to_user( $product_id, $user_id );
	}

	/**
	 * Execute a callback with a temporary WordPress user context.
	 *
	 * @param int      $user_id  Target user.
	 * @param callable $callback Callback.
	 * @return mixed Callback result.
	 */
	private function with_user_context( $user_id, $callback ) {
		$original_user_id = get_current_user_id();
		$switched        = $user_id && $user_id !== $original_user_id;
		if ( $switched ) {
			wp_set_current_user( $user_id );
		}
		try {
			return call_user_func( $callback );
		} finally {
			if ( $switched ) {
				wp_set_current_user( $original_user_id );
			}
		}
	}
}

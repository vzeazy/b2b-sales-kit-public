<?php
/**
 * Quick Order order/draft service.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/QuickOrder
 */

namespace B2BSalesKit\Modules\QuickOrder;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-b2bsk-quickorder-line-validator.php';

/**
 * Creates customer draft orders using the canonical Quick Order line model.
 */
class B2BSK_QuickOrder_Order_Service {

	/**
	 * Line validator.
	 *
	 * @var B2BSK_QuickOrder_Line_Validator
	 */
	private $validator;

	/**
	 * Constructor.
	 *
	 * @param B2BSK_QuickOrder_Line_Validator|null $validator Validator instance.
	 */
	public function __construct( $validator = null ) {
		$this->validator = $validator ? $validator : new B2BSK_QuickOrder_Line_Validator();
	}

	/**
	 * Create a draft/pending order for a customer.
	 *
	 * Validation is completed before wc_create_order() so invalid requests do
	 * not leave empty orders behind. The returned structure is safe to pass
	 * through either REST or wp_send_json_success().
	 *
	 * @param int   $customer_id Customer ID.
	 * @param array $items       Raw order lines.
	 * @param array $options     Service options.
	 * @return array Result with an HTTP-compatible status value.
	 */
	public function create_draft_order( $customer_id, $items, $options = array() ) {
		$customer_id = absint( $customer_id );
		$options     = wp_parse_args(
			$options,
			array(
				'status'                => 'draft',
				'created_via'           => 'b2b_quick_order',
				'require_attributes'    => true,
				'allow_legacy_variation' => false,
				'allow_price_override'   => false,
				'note'                  => __( 'Draft order created via Quick Order Pad.', 'b2b-sales-kit' ),
			)
		);

		if ( ! $customer_id ) {
			return $this->result( false, 400, __( 'Invalid customer.', 'b2b-sales-kit' ), array(), array() );
		}
		if ( ! function_exists( 'wc_create_order' ) ) {
			return $this->result( false, 500, __( 'WooCommerce is not available.', 'b2b-sales-kit' ), array(), array() );
		}

		$allow_override = ! empty( $options['allow_price_override'] ) && current_user_can( 'manage_woocommerce' );
		$validation     = $this->validator->validate_items(
			$items,
			$customer_id,
			$customer_id,
			array(
				'require_attributes'     => ! empty( $options['require_attributes'] ),
				'allow_legacy_variation' => ! empty( $options['allow_legacy_variation'] ),
				'allow_price_override'   => $allow_override,
				'check_visibility'       => true,
			)
		);

		$valid_lines = $validation['items'];
		$failures    = $validation['failures'];
		if ( empty( $valid_lines ) ) {
			return $this->result( false, 400, __( 'No valid items could be added to the order.', 'b2b-sales-kit' ), array(), $failures );
		}

		$order = wc_create_order(
			array(
				'customer_id' => $customer_id,
				'status'      => sanitize_key( $options['status'] ),
				'created_via' => sanitize_key( $options['created_via'] ),
			)
		);
		if ( is_wp_error( $order ) || ! $order ) {
			return $this->result( false, 500, __( 'Failed to create the customer order.', 'b2b-sales-kit' ), array(), $failures );
		}

		$results       = array();
		$added_lines   = 0;
		$added_quantity = 0;

		try {
			foreach ( $valid_lines as $line ) {
				$product = $line['product'];
				$price   = $this->get_effective_price( $line, $customer_id );
				if ( $allow_override && isset( $line['custom_price'] ) ) {
					$price = (float) $line['custom_price'];
				}

				$item_id = $order->add_product(
					$product,
					$line['quantity'],
					array(
						'subtotal' => $price * $line['quantity'],
						'total'    => $price * $line['quantity'],
					)
				);

				if ( $item_id ) {
					$added_lines++;
					$added_quantity += (int) $line['quantity'];
					$results[] = array(
						'client_key'   => $line['client_key'],
						'status'       => 'added',
						'product_id'   => $line['product_id'],
						'variation_id' => $line['variation_id'],
						'quantity'     => (int) $line['quantity'],
					);
				} else {
					$failure   = $this->validator->failure( $line, 0, 'order_item_failed' );
					$failures[] = $failure;
					$results[] = $failure;
				}
			}

			if ( ! $added_lines ) {
				$order->delete( true );
				return $this->result( false, 400, __( 'No items could be added to the order.', 'b2b-sales-kit' ), $results, $failures );
			}

			$order->calculate_totals();
			$order->save();
			$order->add_order_note( $this->get_order_note( $options ) );
		} catch ( \Throwable $error ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Quick Order draft creation failed: ' . $error->getMessage() );
			}
			$order->delete( true );
			return $this->result( false, 500, __( 'The customer order could not be completed.', 'b2b-sales-kit' ), $results, $failures );
		}

		$message = sprintf(
			/* translators: 1: line count, 2: quantity count */
			_n( 'Order created with %1$d line and %2$d item.', 'Order created with %1$d lines and %2$d items.', $added_lines, 'b2b-sales-kit' ),
			$added_lines,
			$added_quantity
		);
		$response = array(
			'success'        => true,
			'message'        => $message,
			'order_id'       => $order->get_id(),
			'order_url'      => $order->get_edit_order_url(),
			'edit_order_url' => $order->get_edit_order_url(),
			'added_items'    => $added_lines,
			'added_quantity' => $added_quantity,
			'results'        => $results,
		);
		if ( ! empty( $failures ) ) {
			$response['failed_items'] = $failures;
			$response['partial']      = true;
		}

		return array(
			'success'  => true,
			'status'   => 200,
			'response' => $response,
		);
	}

	/**
	 * Resolve a quantity-aware, customer-context price.
	 *
	 * @param array $line        Validated line.
	 * @param int   $customer_id Customer ID.
	 * @return float Effective unit price.
	 */
	public function get_effective_price( $line, $customer_id ) {
		$product = isset( $line['product'] ) ? $line['product'] : null;
		if ( ! $product instanceof \WC_Product ) {
			return 0.0;
		}

		$quantity   = max( 1, (int) $line['quantity'] );
		$pricing_id = ! empty( $line['variation_id'] ) ? (int) $line['variation_id'] : (int) $line['product_id'];
		$parent_id  = ! empty( $line['product_id'] ) ? (int) $line['product_id'] : $pricing_id;
		$price      = $this->with_user_context(
			$customer_id,
			function() use ( $product ) {
				$context_product = wc_get_product( $product->get_id() );
				$context_product = $context_product ? $context_product : $product;
				$value = $context_product->get_price();
				return ( '' !== $value && null !== $value && is_numeric( $value ) ) ? (float) $value : 0.0;
			}
		);

		$group_id = B2BSK_Helper::get_user_group( $customer_id );
		$dynamic  = $this->get_dynamic_pricing_engine();
		if ( $dynamic && method_exists( $dynamic, 'get_product_price' ) ) {
			$dynamic_price = $dynamic->get_product_price( $pricing_id, $customer_id, $quantity, $group_id ? (int) $group_id : 0 );
			if ( false !== $dynamic_price && is_numeric( $dynamic_price ) ) {
				$price = (float) $dynamic_price;
			}
		}

		$tiered = $this->get_tiered_pricing_engine();
		if ( $tiered && method_exists( $tiered, 'get_tiered_price' ) ) {
			$sum_variations = get_post_meta( $parent_id, '_b2bsk_tiered_sum_up_variations', true ) === 'yes';
			$tier_product_id = $sum_variations ? $parent_id : $pricing_id;
			$tier_price      = $tiered->get_tiered_price( $tier_product_id, $quantity, $customer_id );
			if ( false === $tier_price && ! $sum_variations && $pricing_id !== $parent_id ) {
				$tier_price = $tiered->get_tiered_price( $parent_id, $quantity, $customer_id );
			}
			if ( false !== $tier_price && is_numeric( $tier_price ) ) {
				$price = (float) $tier_price;
			}
		}

		$price = apply_filters( 'b2bsk_quickorder_product_pricing', $price, $pricing_id, $customer_id );
		return is_numeric( $price ) ? max( 0.0, (float) $price ) : 0.0;
	}

	/**
	 * Return the dynamic pricing engine when the module is active.
	 *
	 * @return object|null Pricing engine.
	 */
	private function get_dynamic_pricing_engine() {
		if ( ! function_exists( 'b2bsk' ) || ! method_exists( b2bsk(), 'get_core' ) ) {
			return null;
		}
		$module = b2bsk()->get_core()->get_module( 'dynamic_rules' );
		return $module && method_exists( $module, 'get_dynamic_pricing' ) ? $module->get_dynamic_pricing() : null;
	}

	/**
	 * Return the tiered pricing engine when the module is active.
	 *
	 * @return object|null Tiered pricing engine.
	 */
	private function get_tiered_pricing_engine() {
		if ( ! function_exists( 'b2bsk' ) || ! method_exists( b2bsk(), 'get_core' ) ) {
			return null;
		}
		$module = b2bsk()->get_core()->get_module( 'dynamic_rules' );
		return $module && method_exists( $module, 'get_tiered_pricing' ) ? $module->get_tiered_pricing() : null;
	}

	/**
	 * Run a callback under a temporary user context.
	 *
	 * @param int      $user_id  User ID.
	 * @param callable $callback Callback.
	 * @return mixed Callback result.
	 */
	private function with_user_context( $user_id, $callback ) {
		$original_user_id = get_current_user_id();
		$switched         = $user_id && $user_id !== $original_user_id;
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

	/**
	 * Build an API result wrapper.
	 *
	 * @param bool  $success Success flag.
	 * @param int   $status HTTP status.
	 * @param string $message Safe message.
	 * @param array $results Per-line results.
	 * @param array $failures Per-line failures.
	 * @return array Result wrapper.
	 */
	private function result( $success, $status, $message, $results, $failures ) {
		$response = array(
			'success' => (bool) $success,
			'message' => $message,
			'results' => $results,
		);
		if ( ! empty( $failures ) ) {
			$response['failed_items'] = $failures;
		}
		return array(
			'success'  => (bool) $success,
			'status'   => (int) $status,
			'response' => $response,
		);
	}

	/**
	 * Get a safe order note.
	 *
	 * @param array $options Service options.
	 * @return string Note text.
	 */
	private function get_order_note( $options ) {
		$note = isset( $options['note'] ) ? wp_strip_all_tags( (string) $options['note'] ) : '';
		return $note ? $note : __( 'Order created via Quick Order Pad.', 'b2b-sales-kit' );
	}
}

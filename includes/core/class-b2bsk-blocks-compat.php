<?php
/**
 * WooCommerce Blocks / Store API compatibility.
 *
 * Registers Store API cart item extensions so Block cart/checkout can surface
 * B2B-resolved prices. Product getters already run through Dynamic Rules /
 * Price Resolver; this layer exposes explicit extension data and documents
 * support level.
 *
 * @package B2BSalesKit
 * @subpackage Core
 * @since 1.16.0
 */

namespace B2BSalesKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Blocks compatibility bootstrap.
 */
class B2BSK_Blocks_Compat {

	/**
	 * Boot.
	 */
	public static function init() {
		/*
		 * cart_checkout_blocks is declared only when Store API extension
		 * registration is available. Product prices still rely on
		 * woocommerce_product_get_price (owned by Dynamic Rules).
		 */
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_feature_compat' ) );
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'on_blocks_loaded' ) );
		add_filter( 'woocommerce_rest_product_object_query', array( __CLASS__, 'filter_rest_product_query' ), 10, 2 );

		// Ensure cart recalculation uses B2B prices for Store API requests.
		add_action( 'woocommerce_store_api_cart_update_order_from_request', array( __CLASS__, 'recalculate_cart' ), 5, 2 );
		add_action( 'woocommerce_store_api_cart_select_shipping_rate', array( __CLASS__, 'recalculate_cart_simple' ), 5 );
	}

	/**
	 * Declare Blocks compatibility when extension API is present.
	 */
	public static function declare_feature_compat() {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}

		// Partial but intentional: prices flow via product getters + cart calculate_totals.
		// Full custom field / quote-mode parity remains module-specific.
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'cart_checkout_blocks',
				B2B_SALES_KIT_PLUGIN_FILE,
				true
			);
		}
	}

	/**
	 * When WC Blocks loads, register Store API endpoint data.
	 */
	public static function on_blocks_loaded() {
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			self::register_cart_item_extensions();
		}

		/**
		 * Fires when B2B Sales Kit has acknowledged Blocks load.
		 */
		do_action( 'b2bsk_woocommerce_blocks_loaded' );
	}

	/**
	 * Register b2bsk namespace data on cart items.
	 */
	private static function register_cart_item_extensions() {
		$cart_item_schema = 'cart-item';
		if ( class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema' ) ) {
			$cart_item_schema = \Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema::IDENTIFIER;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => $cart_item_schema,
				'namespace'       => 'b2bsk',
				'data_callback'   => array( __CLASS__, 'cart_item_data' ),
				'schema_callback' => array( __CLASS__, 'cart_item_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Cart item extension payload.
	 *
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public static function cart_item_data( $cart_item ) {
		$product = isset( $cart_item['data'] ) && is_object( $cart_item['data'] ) ? $cart_item['data'] : null;
		$user_id = get_current_user_id();
		$group   = $user_id ? B2BSK_Helper::get_user_group( $user_id ) : false;

		$price = null;
		if ( $product && is_callable( array( $product, 'get_price' ) ) ) {
			$price = (float) $product->get_price();
		}

		return array(
			'group_id'       => $group ? (string) $group : '',
			'is_b2b'         => $user_id ? (bool) B2BSK_Helper::is_b2b_user( $user_id ) : false,
			'resolved_price' => $price,
			'product_id'     => $product && is_callable( array( $product, 'get_id' ) ) ? (int) $product->get_id() : 0,
		);
	}

	/**
	 * Schema for cart item extension.
	 *
	 * @return array
	 */
	public static function cart_item_schema() {
		return array(
			'group_id'       => array(
				'description' => __( 'Active B2B group context for the cart item price.', 'b2b-sales-kit' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'is_b2b'         => array(
				'description' => __( 'Whether the current user is treated as B2B.', 'b2b-sales-kit' ),
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'resolved_price' => array(
				'description' => __( 'B2B-resolved unit price after group/rules filters.', 'b2b-sales-kit' ),
				'type'        => array( 'number', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'product_id'     => array(
				'description' => __( 'Product ID for the cart line.', 'b2b-sales-kit' ),
				'type'        => 'integer',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}

	/**
	 * Recalculate cart after Store API updates.
	 *
	 * @param \WC_Order|\WC_Cart $cart_or_order Cart or order.
	 * @param mixed              $request      Request.
	 */
	public static function recalculate_cart( $cart_or_order, $request = null ) {
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->calculate_totals();
		}
	}

	/**
	 * Simple recalculate hook.
	 */
	public static function recalculate_cart_simple() {
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->calculate_totals();
		}
	}

	/**
	 * Ensure REST/product-block product queries can be filtered by visibility.
	 *
	 * @param array            $args    Query args.
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public static function filter_rest_product_query( $args, $request ) {
		return apply_filters( 'b2bsk_blocks_product_query_args', $args, $request );
	}

	/**
	 * Feature support matrix (for admin notices / docs).
	 *
	 * @return array
	 */
	public static function support_matrix() {
		return array(
			'classic_cart_checkout'     => 'full',
			'block_cart_product_prices' => 'partial', // product getters + extension data
			'block_checkout_fields'     => 'partial',
			'block_cart_extend_schema'  => function_exists( 'woocommerce_store_api_register_endpoint_data' ) ? 'partial' : 'none',
			'store_api_visibility'      => 'partial',
			'hpos'                      => 'declared',
			'cart_checkout_blocks'      => function_exists( 'woocommerce_store_api_register_endpoint_data' ) ? 'declared' : 'undeclared',
		);
	}
}

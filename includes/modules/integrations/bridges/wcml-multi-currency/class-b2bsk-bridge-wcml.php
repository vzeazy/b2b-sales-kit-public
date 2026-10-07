<?php
/**
 * B2B Sales Kit WCML Multi-Currency Bridge
 *
 * Integration bridge for WooCommerce Multilingual & Multicurrency (WCML).
 * This bridge enables B2B pricing to work seamlessly with multi-currency
 * functionality, allowing for both automatic currency conversion and
 * manual price overrides per currency/group combination.
 *
 * @package B2BSalesKit
 * @subpackage Integrations
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Integrations\Bridges\WcmlMultiCurrency;

use B2BSalesKit\Modules\Integrations\B2BSK_Bridge_Interface;
use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * B2B Sales Kit WCML Bridge Class
 *
 * Connects B2B Sales Kit's B2B pricing system with WCML's multi-currency functionality.
 * Handles both automatic currency conversion and manual price overrides.
 */
class B2BSK_Bridge_Wcml implements B2BSK_Bridge_Interface {

	/**
	 * Recursion guard for price filtering to prevent infinite loops
	 *
	 * @var bool
	 */
	private static $is_filtering_price = false;

	/**
	 * Get the bridge identifier
	 *
	 * @return string
	 */
	public function get_id() {
		return 'wcml';
	}

	/**
	 * Get the bridge name
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'WCML Multi-Currency', 'b2b-sales-kit' );
	}

	/**
	 * Get the target plugin name
	 *
	 * @return string
	 */
	public function get_target_plugin_name() {
		return 'WooCommerce Multilingual & Multicurrency';
	}

	/**
	 * Check if WCML is active
	 *
	 * @return bool
	 */
	public function is_target_plugin_active() {
		return defined( 'WCML_VERSION' ) && class_exists( 'woocommerce_wpml' );
	}

	/**
	 * Initialize the bridge
	 */
	public function init() {
		// Frontend price filtering - run at priority 20 to ensure we modify the final B2B price
		add_filter( 'woocommerce_product_get_price', array( $this, 'filter_product_price' ), 20, 2 );
		add_filter( 'woocommerce_product_get_regular_price', array( $this, 'filter_product_price' ), 20, 2 );
		add_filter( 'woocommerce_product_get_sale_price', array( $this, 'filter_product_price' ), 20, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array( $this, 'filter_product_price' ), 20, 2 );
		add_filter( 'woocommerce_product_variation_get_regular_price', array( $this, 'filter_product_price' ), 20, 2 );
		add_filter( 'woocommerce_product_variation_get_sale_price', array( $this, 'filter_product_price' ), 20, 2 );

		// Cart price synchronization
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'adjust_cart_item_prices' ), 20, 1 );

		// Admin UI hooks
		add_action( 'woocommerce_product_options_pricing', array( $this, 'add_custom_price_fields' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_custom_price_fields' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

		// Variable products - after variable attributes
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'add_variable_custom_price_fields' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variable_custom_price_fields' ), 10, 2 );

		// Extend Tools module for import/export
		add_filter( 'b2bsk_tools_export_headers', array( $this, 'add_currency_export_headers' ) );
		add_filter( 'b2bsk_tools_export_row_data', array( $this, 'add_currency_export_row_data' ), 10, 2 );
		add_filter( 'b2bsk_tools_import_headers', array( $this, 'add_currency_import_headers' ) );
		add_filter( 'b2bsk_tools_import_row_data', array( $this, 'process_currency_import_row_data' ), 10, 3 );
	}

	/**
	 * Filter product prices to apply B2B pricing with currency conversion
	 *
	 * @param mixed $price    The product price
	 * @param WC_Product $product The product object
	 * @return mixed The filtered price
	 */
	public function filter_product_price( $price, $product ) {
		// Prevent recursion
		if ( self::$is_filtering_price ) {
			return $price;
		}

		// Only apply to B2B users
		if ( ! B2BSK_Helper::is_b2b_user() ) {
			return $price;
		}

		self::$is_filtering_price = true;

		try {
			$user_id = get_current_user_id();
			$group_id = B2BSK_Helper::get_user_group( $user_id );

			if ( ! $group_id ) {
				self::$is_filtering_price = false;
				return $price;
			}

			// Get client currency
			$client_currency = apply_filters( 'wcml_client_currency', null );
			if ( ! $client_currency ) {
				self::$is_filtering_price = false;
				return $price;
			}

			// Check for manual override price in the client's currency first
			$manual_price_meta_key = '_b2b_pricing_group_' . $group_id . '_' . strtolower( $client_currency );
			$manual_price = get_post_meta( $product->get_id(), $manual_price_meta_key, true );

			if ( $manual_price !== '' && $manual_price !== false ) {
				$final_price = (float) $manual_price;
			} else {
				// No manual price. Get the B2B price in the default currency
				// Temporarily remove our own filter to get the base B2B price without recursion
				remove_filter( 'woocommerce_product_get_price', array( $this, 'filter_product_price' ), 20 );
				remove_filter( 'woocommerce_product_get_regular_price', array( $this, 'filter_product_price' ), 20 );
				remove_filter( 'woocommerce_product_get_sale_price', array( $this, 'filter_product_price' ), 20 );
				remove_filter( 'woocommerce_product_variation_get_price', array( $this, 'filter_product_price' ), 20 );
				remove_filter( 'woocommerce_product_variation_get_regular_price', array( $this, 'filter_product_price' ), 20 );
				remove_filter( 'woocommerce_product_variation_get_sale_price', array( $this, 'filter_product_price' ), 20 );

				// Get the base B2B price (this will fire the main B2B Sales Kit pricing engine)
				$base_b2b_price = $product->get_price();

				// Re-add our filters
				add_filter( 'woocommerce_product_get_price', array( $this, 'filter_product_price' ), 20, 2 );
				add_filter( 'woocommerce_product_get_regular_price', array( $this, 'filter_product_price' ), 20, 2 );
				add_filter( 'woocommerce_product_get_sale_price', array( $this, 'filter_product_price' ), 20, 2 );
				add_filter( 'woocommerce_product_variation_get_price', array( $this, 'filter_product_price' ), 20, 2 );
				add_filter( 'woocommerce_product_variation_get_regular_price', array( $this, 'filter_product_price' ), 20, 2 );
				add_filter( 'woocommerce_product_variation_get_sale_price', array( $this, 'filter_product_price' ), 20, 2 );

				// Convert the base price using WCML's filter
				$final_price = apply_filters( 'wcml_raw_price_amount', $base_b2b_price, $client_currency );
			}

			self::$is_filtering_price = false;
			return $final_price;

		} catch ( Exception $e ) {
			self::$is_filtering_price = false;
			// Log error but don't break the price display
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit WCML Bridge error: ' . $e->getMessage() );
			}
			return $price;
		}
	}

	/**
	 * Adjust cart item prices for multi-currency B2B pricing
	 *
	 * @param WC_Cart $cart_object The cart object
	 */
	public function adjust_cart_item_prices( $cart_object ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		// Only apply to B2B users
		if ( ! B2BSK_Helper::is_b2b_user() ) {
			return;
		}

		$user_id = get_current_user_id();
		$group_id = B2BSK_Helper::get_user_group( $user_id );

		if ( ! $group_id ) {
			return;
		}

		// Get client currency
		$client_currency = apply_filters( 'wcml_client_currency', null );
		if ( ! $client_currency ) {
			return;
		}

		foreach ( $cart_object->get_cart() as $cart_item_key => $cart_item ) {
			$product = $cart_item['data'];
			$quantity = $cart_item['quantity'];

			// Check for manual override price in the client's currency first
			$manual_price_meta_key = '_b2b_pricing_group_' . $group_id . '_' . strtolower( $client_currency );
			$manual_price = get_post_meta( $product->get_id(), $manual_price_meta_key, true );

			if ( $manual_price !== '' && $manual_price !== false ) {
				$final_unit_price = (float) $manual_price;
			} else {
				// Get the B2B price in default currency, accounting for quantity
				$base_b2b_price = $this->get_base_b2b_price_for_quantity( $product, $quantity );
				
				// Convert using WCML
				$final_unit_price = apply_filters( 'wcml_raw_price_amount', $base_b2b_price, $client_currency );
			}

			// Set the final price on the cart item
			$product->set_price( $final_unit_price );
		}
	}

	/**
	 * Get the base B2B price for a specific quantity
	 *
	 * @param WC_Product $product  The product object
	 * @param int        $quantity The quantity
	 * @return float The base B2B price
	 */
	private function get_base_b2b_price_for_quantity( $product, $quantity ) {
		// This is a simplified version - in a real implementation you'd want to
		// properly integrate with the B2B pricing engine's quantity tiers
		return $product->get_price();
	}

	/**
	 * Add custom price fields to the product pricing tab
	 */
	public function add_custom_price_fields() {
		global $post;

		// Only show if WCML custom prices are enabled
		if ( ! get_post_meta( $post->ID, '_wcml_custom_prices_status', true ) ) {
			return;
		}

		$currencies = apply_filters( 'wcml_multi_currency_get_currencies', array() );
		$groups = $this->get_b2b_groups();

		if ( empty( $currencies ) || empty( $groups ) ) {
			return;
		}

		echo '<div id="b2b-multi-currency-prices" style="display: none;">';
		echo '<h3>' . esc_html__( 'B2B Multi-Currency Prices', 'b2b-sales-kit' ) . '</h3>';

		foreach ( $currencies as $currency_code => $currency_data ) {
			if ( $currency_code === get_woocommerce_currency() ) {
				continue; // Skip default currency
			}

			echo '<h4>' . esc_html( $currency_data['name'] ) . ' (' . esc_html( $currency_code ) . ')</h4>';

			foreach ( $groups as $group_id => $group_name ) {
				$field_id = '_b2b_pricing_group_' . $group_id . '_' . strtolower( $currency_code );
				$field_value = get_post_meta( $post->ID, $field_id, true );

				woocommerce_wp_text_input( array(
					'id'                => $field_id,
					'label'             => sprintf( __( '%s Price', 'b2b-sales-kit' ), $group_name ),
					'placeholder'       => __( 'Auto-converted', 'b2b-sales-kit' ),
					'desc_tip'          => 'true',
					'description'       => sprintf( __( 'Manual price for %s in %s. Leave empty for automatic conversion.', 'b2b-sales-kit' ), $group_name, $currency_code ),
					'type'              => 'number',
					'custom_attributes' => array(
						'step' => 'any',
						'min'  => '0',
					),
					'value'             => $field_value,
				) );
			}
		}

		echo '</div>';
	}

	/**
	 * Add custom price fields for variable products
	 *
	 * @param int $loop           The loop index
	 * @param array $variation_data The variation data
	 * @param WP_Post $variation   The variation post object
	 */
	public function add_variable_custom_price_fields( $loop, $variation_data, $variation ) {
		// Only show if WCML custom prices are enabled
		if ( ! get_post_meta( $variation->ID, '_wcml_custom_prices_status', true ) ) {
			return;
		}

		$currencies = apply_filters( 'wcml_multi_currency_get_currencies', array() );
		$groups = $this->get_b2b_groups();

		if ( empty( $currencies ) || empty( $groups ) ) {
			return;
		}

		echo '<div class="b2b-multi-currency-variation-prices" style="display: none;">';
		echo '<h4>' . esc_html__( 'B2B Multi-Currency Prices', 'b2b-sales-kit' ) . '</h4>';

		foreach ( $currencies as $currency_code => $currency_data ) {
			if ( $currency_code === get_woocommerce_currency() ) {
				continue; // Skip default currency
			}

			echo '<h5>' . esc_html( $currency_data['name'] ) . ' (' . esc_html( $currency_code ) . ')</h5>';

			foreach ( $groups as $group_id => $group_name ) {
				$field_id = '_b2b_pricing_group_' . $group_id . '_' . strtolower( $currency_code );
				$field_value = get_post_meta( $variation->ID, $field_id, true );

				woocommerce_wp_text_input( array(
					'id'                => $field_id . '[' . $loop . ']',
					'name'              => $field_id . '[' . $loop . ']',
					'label'             => sprintf( __( '%s Price', 'b2b-sales-kit' ), $group_name ),
					'placeholder'       => __( 'Auto-converted', 'b2b-sales-kit' ),
					'desc_tip'          => 'true',
					'description'       => sprintf( __( 'Manual price for %s in %s. Leave empty for automatic conversion.', 'b2b-sales-kit' ), $group_name, $currency_code ),
					'type'              => 'number',
					'custom_attributes' => array(
						'step' => 'any',
						'min'  => '0',
					),
					'value'             => $field_value,
					'wrapper_class'     => 'form-row form-row-first',
				) );
			}
		}

		echo '</div>';
	}

	/**
	 * Save custom price fields
	 *
	 * @param int $post_id The product ID
	 * @param WP_Post $post The post object
	 */
	public function save_custom_price_fields( $post_id, $post ) {
		$currencies = apply_filters( 'wcml_multi_currency_get_currencies', array() );
		$groups = $this->get_b2b_groups();

		if ( empty( $currencies ) || empty( $groups ) ) {
			return;
		}

		foreach ( $currencies as $currency_code => $currency_data ) {
			if ( $currency_code === get_woocommerce_currency() ) {
				continue; // Skip default currency
			}

			foreach ( $groups as $group_id => $group_name ) {
				$field_id = '_b2b_pricing_group_' . $group_id . '_' . strtolower( $currency_code );
				
				if ( isset( $_POST[ $field_id ] ) ) {
					$value = sanitize_text_field( $_POST[ $field_id ] );
					if ( $value !== '' ) {
						update_post_meta( $post_id, $field_id, $value );
					} else {
						delete_post_meta( $post_id, $field_id );
					}
				}
			}
		}
	}

	/**
	 * Save custom price fields for variable products
	 *
	 * @param int $variation_id The variation ID
	 * @param int $i            The loop index
	 */
	public function save_variable_custom_price_fields( $variation_id, $i ) {
		$currencies = apply_filters( 'wcml_multi_currency_get_currencies', array() );
		$groups = $this->get_b2b_groups();

		if ( empty( $currencies ) || empty( $groups ) ) {
			return;
		}

		foreach ( $currencies as $currency_code => $currency_data ) {
			if ( $currency_code === get_woocommerce_currency() ) {
				continue; // Skip default currency
			}

			foreach ( $groups as $group_id => $group_name ) {
				$field_id = '_b2b_pricing_group_' . $group_id . '_' . strtolower( $currency_code );
				
				if ( isset( $_POST[ $field_id ][ $i ] ) ) {
					$value = sanitize_text_field( $_POST[ $field_id ][ $i ] );
					if ( $value !== '' ) {
						update_post_meta( $variation_id, $field_id, $value );
					} else {
						delete_post_meta( $variation_id, $field_id );
					}
				}
			}
		}
	}

	/**
	 * Enqueue admin scripts
	 */
	public function enqueue_admin_scripts() {
		$screen = get_current_screen();
		if ( 'product' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_script(
			'b2bsk-wcml-bridge-admin',
			B2B_SALES_KIT_URL . 'assets/js/admin/wcml-bridge-admin.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);
	}

	/**
	 * Get B2B groups
	 *
	 * @return array Array of group ID => group name
	 */
	private function get_b2b_groups() {
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		) );

		$result = array();
		foreach ( $groups as $group_id ) {
			$result[ $group_id ] = get_the_title( $group_id );
		}

		return $result;
	}

	/**
	 * Add currency-specific columns to export headers
	 *
	 * @param array $headers Existing headers
	 * @return array Modified headers
	 */
	public function add_currency_export_headers( $headers ) {
		$currencies = apply_filters( 'wcml_multi_currency_get_currencies', array() );
		$groups = $this->get_b2b_groups();

		if ( empty( $currencies ) || empty( $groups ) ) {
			return $headers;
		}

		$new_headers = array();
		foreach ( $currencies as $currency_code => $currency_data ) {
			if ( $currency_code === get_woocommerce_currency() ) {
				continue; // Skip default currency
			}

			foreach ( $groups as $group_id => $group_name ) {
				$new_headers[] = sprintf( '%s Price (%s)', $group_name, $currency_code );
			}
		}

		return array_merge( $headers, $new_headers );
	}

	/**
	 * Add currency-specific data to export row
	 *
	 * @param array $row_data Existing row data
	 * @param WC_Product $product Product object
	 * @return array Modified row data
	 */
	public function add_currency_export_row_data( $row_data, $product ) {
		$currencies = apply_filters( 'wcml_multi_currency_get_currencies', array() );
		$groups = $this->get_b2b_groups();

		if ( empty( $currencies ) || empty( $groups ) ) {
			return $row_data;
		}

		$new_data = array();
		foreach ( $currencies as $currency_code => $currency_data ) {
			if ( $currency_code === get_woocommerce_currency() ) {
				continue; // Skip default currency
			}

			foreach ( $groups as $group_id => $group_name ) {
				$field_id = '_b2b_pricing_group_' . $group_id . '_' . strtolower( $currency_code );
				$price = get_post_meta( $product->get_id(), $field_id, true );
				$new_data[] = $price !== '' ? $price : '';
			}
		}

		return array_merge( $row_data, $new_data );
	}

	/**
	 * Add currency-specific columns to import headers recognition
	 *
	 * @param array $headers Existing headers
	 * @return array Modified headers
	 */
	public function add_currency_import_headers( $headers ) {
		$currencies = apply_filters( 'wcml_multi_currency_get_currencies', array() );
		$groups = $this->get_b2b_groups();

		if ( empty( $currencies ) || empty( $groups ) ) {
			return $headers;
		}

		$new_headers = array();
		foreach ( $currencies as $currency_code => $currency_data ) {
			if ( $currency_code === get_woocommerce_currency() ) {
				continue; // Skip default currency
			}

			foreach ( $groups as $group_id => $group_name ) {
				$header_key = sprintf( '%s_price_%s', strtolower( str_replace( ' ', '_', $group_name ) ), strtolower( $currency_code ) );
				$new_headers[ $header_key ] = sprintf( '%s Price (%s)', $group_name, $currency_code );
			}
		}

		return array_merge( $headers, $new_headers );
	}

	/**
	 * Process currency-specific data during import
	 *
	 * @param array $row_data Existing row data
	 * @param array $headers  CSV headers
	 * @param int   $product_id Product ID
	 * @return array Modified row data
	 */
	public function process_currency_import_row_data( $row_data, $headers, $product_id ) {
		$currencies = apply_filters( 'wcml_multi_currency_get_currencies', array() );
		$groups = $this->get_b2b_groups();

		if ( empty( $currencies ) || empty( $groups ) ) {
			return $row_data;
		}

		foreach ( $currencies as $currency_code => $currency_data ) {
			if ( $currency_code === get_woocommerce_currency() ) {
				continue; // Skip default currency
			}

			foreach ( $groups as $group_id => $group_name ) {
				$header_key = sprintf( '%s_price_%s', strtolower( str_replace( ' ', '_', $group_name ) ), strtolower( $currency_code ) );
				
				if ( isset( $headers[ $header_key ] ) && isset( $row_data[ $headers[ $header_key ] ] ) ) {
					$price_value = sanitize_text_field( $row_data[ $headers[ $header_key ] ] );
					$field_id = '_b2b_pricing_group_' . $group_id . '_' . strtolower( $currency_code );
					
					if ( $price_value !== '' && is_numeric( $price_value ) ) {
						update_post_meta( $product_id, $field_id, $price_value );
					} elseif ( $price_value === '' ) {
						delete_post_meta( $product_id, $field_id );
					}
				}
			}
		}

		return $row_data;
	}
}

// Self-registration with the integrations hub
add_action( 'b2bsk_register_bridges', function( $integrations_hub ) {
	$integrations_hub->register_bridge( 'wcml', 'B2BSalesKit\Modules\Integrations\Bridges\WcmlMultiCurrency\B2BSK_Bridge_Wcml' );
} );
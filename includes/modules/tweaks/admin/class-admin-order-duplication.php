<?php
/**
 * Admin Order Duplication Tweak
 *
 * Provides one-click order duplication functionality for B2B scenarios.
 * Includes HPOS-compatible duplication, admin UI integration, and configurable settings.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks/Admin
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Admin;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Order Duplication Class
 *
 * Implements HPOS-compatible order duplication functionality with comprehensive
 * admin integration and configurable behavior settings.
 *
 * @since 1.0.0
 */
class Admin_Order_Duplication extends B2BSK_Tweak_Abstract {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();
		
		$this->id          = 'admin_order_duplication';
		$this->name        = __( 'Admin Order Duplication', 'b2b-sales-kit' );
		$this->description = __( 'Enable one-click order duplication from admin for faster B2B re-ordering and order management.', 'b2b-sales-kit' );
		$this->category    = 'admin';
	}

	/**
	 * Check if this tweak is available.
	 *
	 * @since 1.0.0
	 * @return bool Whether the tweak is available.
	 */
	public function is_available() {
		// Requires WooCommerce and admin access
		return $this->is_woocommerce_available( '3.0.0' ) && is_admin();
	}

	/**
	 * Initialize the tweak functionality.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// Admin order list actions
		add_filter( 'woocommerce_admin_order_actions', array( $this, 'add_order_list_duplicate_action' ), 10, 2 );
		add_action( 'admin_head', array( $this, 'add_order_list_duplicate_styles' ) );
		
		// Admin order edit page actions
		add_action( 'woocommerce_order_actions', array( $this, 'add_order_edit_duplicate_action' ) );
		add_action( 'woocommerce_order_action_b2bsk_duplicate_order', array( $this, 'process_order_duplication_from_edit' ) );
		
		// AJAX handlers
		add_action( 'wp_ajax_b2bsk_duplicate_order', array( $this, 'handle_ajax_duplicate_order' ) );
		
		// Admin scripts and styles
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		
		// Admin notices
		add_action( 'admin_notices', array( $this, 'show_admin_notices' ) );
		
		// Bulk actions (if enabled)
		if ( $this->get_setting( 'enable_bulk_duplication', 'no' ) === 'yes' ) {
			add_filter( 'bulk_actions-edit-shop_order', array( $this, 'add_bulk_duplicate_action' ) );
			add_filter( 'handle_bulk_actions-edit-shop_order', array( $this, 'handle_bulk_duplicate_action' ), 10, 3 );
		}
		
		// Order preview modal integration
		add_action( 'wp_ajax_b2bsk_preview_duplicate_order', array( $this, 'handle_preview_duplicate_order' ) );
	}

	/**
	 * Get settings for this tweak.
	 *
	 * @since 1.0.0
	 * @return array Settings configuration.
	 */
	public function get_settings() {
		return array(
			'new_order_status' => array(
				'type'        => 'select',
				'label'       => __( 'New Order Status', 'b2b-sales-kit' ),
				'description' => __( 'The status to assign to duplicated orders.', 'b2b-sales-kit' ),
				'default'     => 'pending',
				'options'     => $this->get_order_statuses(),
			),
			'copy_order_notes' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Copy Order Notes', 'b2b-sales-kit' ),
				'description' => __( 'Include existing order notes in the duplicated order.', 'b2b-sales-kit' ),
				'default'     => 'no',
			),
			'reduce_stock' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Reduce Stock on Duplication', 'b2b-sales-kit' ),
				'description' => __( 'Automatically reduce stock levels when duplicating orders.', 'b2b-sales-kit' ),
				'default'     => 'no',
			),
			'copy_custom_meta' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Copy Custom Meta Data', 'b2b-sales-kit' ),
				'description' => __( 'Include custom meta data from the original order (excludes payment and system meta).', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'add_duplication_note' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Add Duplication Note', 'b2b-sales-kit' ),
				'description' => __( 'Add an order note indicating the order was duplicated and the source order.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'enable_bulk_duplication' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable Bulk Duplication', 'b2b-sales-kit' ),
				'description' => __( 'Add bulk duplication action to the orders list page.', 'b2b-sales-kit' ),
				'default'     => 'no',
			),
			'duplicate_coupons' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Duplicate Applied Coupons', 'b2b-sales-kit' ),
				'description' => __( 'Include coupons from the original order in the duplicated order.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'copy_shipping_items' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Copy Shipping Items', 'b2b-sales-kit' ),
				'description' => __( 'Include shipping items and methods from the original order.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'copy_fee_items' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Copy Fee Items', 'b2b-sales-kit' ),
				'description' => __( 'Include fee items from the original order.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'excluded_meta_keys' => array(
				'type'        => 'textarea',
				'label'       => __( 'Excluded Meta Keys', 'b2b-sales-kit' ),
				'description' => __( 'Meta keys to exclude from duplication (one per line). Payment and system meta are automatically excluded.', 'b2b-sales-kit' ),
				'default'     => '_transaction_id' . PHP_EOL . '_payment_method_title' . PHP_EOL . '_paid_date',
			),
		);
	}

	/**
	 * Add duplicate action to order list table.
	 *
	 * @since 1.0.0
	 * @param array    $actions The existing actions.
	 * @param WC_Order $order   The order object.
	 * @return array Modified actions array.
	 */
	public function add_order_list_duplicate_action( $actions, $order ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return $actions;
		}

		$duplicate_url = wp_nonce_url(
			admin_url( 'admin-ajax.php?action=b2bsk_duplicate_order&order_id=' . $order->get_id() ),
			'b2bsk_duplicate_order_' . $order->get_id(),
			'nonce'
		);

		$actions['b2bsk_duplicate'] = array(
			'url'    => $duplicate_url,
			'name'   => __( 'Duplicate', 'b2b-sales-kit' ),
			'action' => 'b2bsk_duplicate',
		);

		return $actions;
	}

	/**
	 * Add styles for order list duplicate action.
	 *
	 * @since 1.0.0
	 */
	public function add_order_list_duplicate_styles() {
		$screen = get_current_screen();
		if ( ! $screen || $screen->id !== 'edit-shop_order' ) {
			return;
		}
		?>
		<style type="text/css">
			.b2bsk_duplicate::after {
				font-family: 'Dashicons';
				content: '\f105';
				color: #666;
			}
			.b2bsk_duplicate:hover::after {
				color: #0073aa;
			}
		</style>
		<?php
	}

	/**
	 * Add duplicate action to order edit page.
	 *
	 * @since 1.0.0
	 * @param array $actions The existing actions.
	 * @return array Modified actions array.
	 */
	public function add_order_edit_duplicate_action( $actions ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return $actions;
		}

		$actions['b2bsk_duplicate_order'] = __( 'Duplicate Order', 'b2b-sales-kit' );
		return $actions;
	}

	/**
	 * Process order duplication from edit page.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order to duplicate.
	 */
	public function process_order_duplication_from_edit( $order ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		$new_order_id = $this->duplicate_order( $order );

		if ( $new_order_id ) {
			$message = sprintf(
				/* translators: %1$s: new order number, %2$s: edit order URL */
				__( 'Order duplicated successfully. New order #%1$s created. <a href="%2$s">Edit new order</a>', 'b2b-sales-kit' ),
				$new_order_id,
				admin_url( 'post.php?post=' . $new_order_id . '&action=edit' )
			);
			
			$order->add_order_note( sprintf(
				/* translators: %s: duplicated order ID */
				__( 'Order duplicated to new order #%s', 'b2b-sales-kit' ),
				$new_order_id
			) );
		} else {
			$message = __( 'Failed to duplicate order. Please try again.', 'b2b-sales-kit' );
		}

		// Store admin notice
		set_transient( 'b2bsk_order_duplication_notice_' . get_current_user_id(), $message, 30 );
	}

	/**
	 * Handle AJAX order duplication.
	 *
	 * @since 1.0.0
	 */
	public function handle_ajax_duplicate_order() {
		$order_id = absint( $_REQUEST['order_id'] ?? 0 );
		$nonce = sanitize_text_field( $_REQUEST['nonce'] ?? '' );

		// Verify nonce
		if ( ! wp_verify_nonce( $nonce, 'b2bsk_duplicate_order_' . $order_id ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ), __( 'Error', 'b2b-sales-kit' ), array( 'response' => 403 ) );
		}

		// Verify capabilities
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( __( 'You do not have permission to duplicate orders.', 'b2b-sales-kit' ), __( 'Error', 'b2b-sales-kit' ), array( 'response' => 403 ) );
		}

		// Get original order
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_die( __( 'Invalid order ID.', 'b2b-sales-kit' ), __( 'Error', 'b2b-sales-kit' ), array( 'response' => 404 ) );
		}

		// Duplicate the order
		$new_order_id = $this->duplicate_order( $order );

		if ( $new_order_id ) {
			// Redirect to the new order edit page
			wp_redirect( admin_url( 'post.php?post=' . $new_order_id . '&action=edit&duplicated=1' ) );
			exit;
		} else {
			wp_die( __( 'Failed to duplicate order. Please try again.', 'b2b-sales-kit' ), __( 'Error', 'b2b-sales-kit' ), array( 'response' => 500 ) );
		}
	}

	/**
	 * Core order duplication logic.
	 *
	 * @since 1.0.0
	 * @param WC_Order $original_order The order to duplicate.
	 * @return int|false New order ID on success, false on failure.
	 */
	private function duplicate_order( $original_order ) {
		try {
			// Create new order using WooCommerce CRUD API
			$new_order = wc_create_order();
			
			if ( is_wp_error( $new_order ) ) {
				$this->log( 'Failed to create new order: ' . $new_order->get_error_message(), 'error' );
				return false;
			}

			// Copy customer information
			$this->copy_customer_data( $original_order, $new_order );

			// Copy order items (products, fees, shipping, coupons)
			$this->copy_order_items( $original_order, $new_order );

			// Copy order meta data
			if ( $this->get_setting( 'copy_custom_meta', 'yes' ) === 'yes' ) {
				$this->copy_order_meta( $original_order, $new_order );
			}

			// Copy order notes
			if ( $this->get_setting( 'copy_order_notes', 'no' ) === 'yes' ) {
				$this->copy_order_notes( $original_order, $new_order );
			}

			// Set order status
			$new_status = $this->get_setting( 'new_order_status', 'pending' );
			$new_order->set_status( $new_status );

			// Set order dates
			$new_order->set_date_created( current_time( 'timestamp', true ) );

			// Calculate totals
			$new_order->calculate_totals();

			// Save the order
			$new_order->save();

			// Handle stock reduction
			if ( $this->get_setting( 'reduce_stock', 'no' ) === 'yes' ) {
				wc_reduce_stock_levels( $new_order->get_id() );
			}

			// Add duplication note
			if ( $this->get_setting( 'add_duplication_note', 'yes' ) === 'yes' ) {
				$new_order->add_order_note( sprintf(
					/* translators: %s: original order ID */
					__( 'Order duplicated from original order #%s via B2B Sales Kit Admin Order Duplication.', 'b2b-sales-kit' ),
					$original_order->get_id()
				) );
			}

			// Add tracking meta
			$new_order->update_meta_data( '_b2bsk_duplicated_from', $original_order->get_id() );
			$new_order->update_meta_data( '_b2bsk_duplication_date', current_time( 'mysql' ) );
			$new_order->update_meta_data( '_b2bsk_duplicated_by', get_current_user_id() );
			$new_order->save_meta_data();

			// Trigger action for other plugins
			do_action( 'b2bsk_order_duplicated', $new_order, $original_order );

			$this->log( sprintf( 'Successfully duplicated order #%d to new order #%d', $original_order->get_id(), $new_order->get_id() ) );

			return $new_order->get_id();

		} catch ( Exception $e ) {
			$this->log( 'Order duplication failed: ' . $e->getMessage(), 'error' );
			return false;
		}
	}

	/**
	 * Copy customer data between orders.
	 *
	 * @since 1.0.0
	 * @param WC_Order $original_order The source order.
	 * @param WC_Order $new_order      The destination order.
	 */
	private function copy_customer_data( $original_order, $new_order ) {
		// Set customer ID
		$new_order->set_customer_id( $original_order->get_customer_id() );

		// Copy billing address
		$new_order->set_billing_first_name( $original_order->get_billing_first_name() );
		$new_order->set_billing_last_name( $original_order->get_billing_last_name() );
		$new_order->set_billing_company( $original_order->get_billing_company() );
		$new_order->set_billing_address_1( $original_order->get_billing_address_1() );
		$new_order->set_billing_address_2( $original_order->get_billing_address_2() );
		$new_order->set_billing_city( $original_order->get_billing_city() );
		$new_order->set_billing_state( $original_order->get_billing_state() );
		$new_order->set_billing_postcode( $original_order->get_billing_postcode() );
		$new_order->set_billing_country( $original_order->get_billing_country() );
		$new_order->set_billing_email( $original_order->get_billing_email() );
		$new_order->set_billing_phone( $original_order->get_billing_phone() );

		// Copy shipping address
		$new_order->set_shipping_first_name( $original_order->get_shipping_first_name() );
		$new_order->set_shipping_last_name( $original_order->get_shipping_last_name() );
		$new_order->set_shipping_company( $original_order->get_shipping_company() );
		$new_order->set_shipping_address_1( $original_order->get_shipping_address_1() );
		$new_order->set_shipping_address_2( $original_order->get_shipping_address_2() );
		$new_order->set_shipping_city( $original_order->get_shipping_city() );
		$new_order->set_shipping_state( $original_order->get_shipping_state() );
		$new_order->set_shipping_postcode( $original_order->get_shipping_postcode() );
		$new_order->set_shipping_country( $original_order->get_shipping_country() );

		// Copy currency
		$new_order->set_currency( $original_order->get_currency() );
	}

	/**
	 * Copy order items between orders.
	 *
	 * @since 1.0.0
	 * @param WC_Order $original_order The source order.
	 * @param WC_Order $new_order      The destination order.
	 */
	private function copy_order_items( $original_order, $new_order ) {
		foreach ( $original_order->get_items() as $item_id => $item ) {
			$this->copy_product_item( $item, $new_order );
		}

		// Copy shipping items
		if ( $this->get_setting( 'copy_shipping_items', 'yes' ) === 'yes' ) {
			foreach ( $original_order->get_items( 'shipping' ) as $item_id => $item ) {
				$this->copy_shipping_item( $item, $new_order );
			}
		}

		// Copy fee items
		if ( $this->get_setting( 'copy_fee_items', 'yes' ) === 'yes' ) {
			foreach ( $original_order->get_items( 'fee' ) as $item_id => $item ) {
				$this->copy_fee_item( $item, $new_order );
			}
		}

		// Copy coupons
		if ( $this->get_setting( 'duplicate_coupons', 'yes' ) === 'yes' ) {
			foreach ( $original_order->get_items( 'coupon' ) as $item_id => $item ) {
				$this->copy_coupon_item( $item, $new_order );
			}
		}
	}

	/**
	 * Copy a product item to the new order.
	 *
	 * @since 1.0.0
	 * @param WC_Order_Item_Product $item      The original item.
	 * @param WC_Order              $new_order The destination order.
	 */
	private function copy_product_item( $item, $new_order ) {
		$new_item = new WC_Order_Item_Product();
		
		$new_item->set_product_id( $item->get_product_id() );
		$new_item->set_variation_id( $item->get_variation_id() );
		$new_item->set_quantity( $item->get_quantity() );
		$new_item->set_name( $item->get_name() );
		$new_item->set_subtotal( $item->get_subtotal() );
		$new_item->set_subtotal_tax( $item->get_subtotal_tax() );
		$new_item->set_total( $item->get_total() );
		$new_item->set_total_tax( $item->get_total_tax() );

		// Copy item meta data
		foreach ( $item->get_meta_data() as $meta ) {
			$new_item->add_meta_data( $meta->key, $meta->value, true );
		}

		$new_order->add_item( $new_item );
	}

	/**
	 * Copy a shipping item to the new order.
	 *
	 * @since 1.0.0
	 * @param WC_Order_Item_Shipping $item      The original item.
	 * @param WC_Order               $new_order The destination order.
	 */
	private function copy_shipping_item( $item, $new_order ) {
		$new_item = new WC_Order_Item_Shipping();
		
		$new_item->set_method_title( $item->get_method_title() );
		$new_item->set_method_id( $item->get_method_id() );
		$new_item->set_instance_id( $item->get_instance_id() );
		$new_item->set_total( $item->get_total() );

		// Copy item meta data
		foreach ( $item->get_meta_data() as $meta ) {
			$new_item->add_meta_data( $meta->key, $meta->value, true );
		}

		$new_order->add_item( $new_item );
	}

	/**
	 * Copy a fee item to the new order.
	 *
	 * @since 1.0.0
	 * @param WC_Order_Item_Fee $item      The original item.
	 * @param WC_Order          $new_order The destination order.
	 */
	private function copy_fee_item( $item, $new_order ) {
		$new_item = new WC_Order_Item_Fee();
		
		$new_item->set_name( $item->get_name() );
		$new_item->set_total( $item->get_total() );
		$new_item->set_total_tax( $item->get_total_tax() );

		// Copy item meta data
		foreach ( $item->get_meta_data() as $meta ) {
			$new_item->add_meta_data( $meta->key, $meta->value, true );
		}

		$new_order->add_item( $new_item );
	}

	/**
	 * Copy a coupon item to the new order.
	 *
	 * @since 1.0.0
	 * @param WC_Order_Item_Coupon $item      The original item.
	 * @param WC_Order             $new_order The destination order.
	 */
	private function copy_coupon_item( $item, $new_order ) {
		$new_item = new WC_Order_Item_Coupon();
		
		$new_item->set_name( $item->get_name() );
		$new_item->set_code( $item->get_code() );
		$new_item->set_discount( $item->get_discount() );
		$new_item->set_discount_tax( $item->get_discount_tax() );

		// Copy item meta data
		foreach ( $item->get_meta_data() as $meta ) {
			$new_item->add_meta_data( $meta->key, $meta->value, true );
		}

		$new_order->add_item( $new_item );
	}

	/**
	 * Copy order meta data between orders.
	 *
	 * @since 1.0.0
	 * @param WC_Order $original_order The source order.
	 * @param WC_Order $new_order      The destination order.
	 */
	private function copy_order_meta( $original_order, $new_order ) {
		$excluded_meta_keys = $this->get_excluded_meta_keys();

		foreach ( $original_order->get_meta_data() as $meta ) {
			if ( ! in_array( $meta->key, $excluded_meta_keys, true ) ) {
				$new_order->update_meta_data( $meta->key, $meta->value );
			}
		}
	}

	/**
	 * Copy order notes between orders.
	 *
	 * @since 1.0.0
	 * @param WC_Order $original_order The source order.
	 * @param WC_Order $new_order      The destination order.
	 */
	private function copy_order_notes( $original_order, $new_order ) {
		$notes = wc_get_order_notes( array(
			'order_id' => $original_order->get_id(),
			'orderby'  => 'date_created',
			'order'    => 'ASC',
		) );

		foreach ( $notes as $note ) {
			if ( $note->customer_note ) {
				$new_order->add_order_note( 
					sprintf(
						/* translators: %s: original note content */
						__( '[Copied from original order] %s', 'b2b-sales-kit' ),
						$note->content
					),
					true
				);
			}
		}
	}

	/**
	 * Get excluded meta keys for duplication.
	 *
	 * @since 1.0.0
	 * @return array Array of meta keys to exclude.
	 */
	private function get_excluded_meta_keys() {
		$default_excluded = array(
			'_order_key',
			'_order_number',
			'_paid_date',
			'_completed_date',
			'_transaction_id',
			'_payment_method',
			'_payment_method_title',
			'_stripe_charge_id',
			'_stripe_payment_intent_id',
			'_paypal_transaction_id',
			'_wc_order_attribution_source_type',
			'_wc_order_attribution_referrer',
			'_wc_order_attribution_utm_campaign',
			'_wc_order_attribution_utm_source',
			'_wc_order_attribution_utm_medium',
			'_wc_order_attribution_utm_content',
			'_wc_order_attribution_utm_id',
			'_wc_order_attribution_utm_term',
			'_wc_order_attribution_utm_source_platform',
			'_wc_order_attribution_utm_creative_format',
			'_wc_order_attribution_utm_marketing_tactic',
			'_recorded_sales',
			'_recorded_coupon_usage_counts',
		);

		// Add user-defined excluded keys
		$user_excluded = array_filter( array_map( 'trim', explode( PHP_EOL, $this->get_setting( 'excluded_meta_keys', '' ) ) ) );
		
		$excluded = array_merge( $default_excluded, $user_excluded );

		return apply_filters( 'b2bsk_order_duplication_excluded_meta_keys', $excluded );
	}

	/**
	 * Add bulk duplicate action.
	 *
	 * @since 1.0.0
	 * @param array $actions The existing bulk actions.
	 * @return array Modified actions array.
	 */
	public function add_bulk_duplicate_action( $actions ) {
		if ( current_user_can( 'edit_shop_orders' ) ) {
			$actions['b2bsk_bulk_duplicate'] = __( 'Duplicate Orders', 'b2b-sales-kit' );
		}
		return $actions;
	}

	/**
	 * Handle bulk duplicate action.
	 *
	 * @since 1.0.0
	 * @param string $redirect_url The redirect URL.
	 * @param string $action       The action name.
	 * @param array  $order_ids    The order IDs.
	 * @return string Modified redirect URL.
	 */
	public function handle_bulk_duplicate_action( $redirect_url, $action, $order_ids ) {
		if ( $action !== 'b2bsk_bulk_duplicate' || ! current_user_can( 'edit_shop_orders' ) ) {
			return $redirect_url;
		}

		$duplicated_count = 0;
		$failed_count = 0;

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order && $this->duplicate_order( $order ) ) {
				$duplicated_count++;
			} else {
				$failed_count++;
			}
		}

		$redirect_url = add_query_arg( array(
			'bulk_duplicated' => $duplicated_count,
			'bulk_failed'     => $failed_count,
		), $redirect_url );

		return $redirect_url;
	}

	/**
	 * Handle preview duplicate order AJAX.
	 *
	 * @since 1.0.0
	 */
	public function handle_preview_duplicate_order() {
		check_ajax_referer( 'b2bsk_duplicate_order', 'nonce' );

		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized access.', 'b2b-sales-kit' ) ), 403 );
		}

		$order_id = absint( $_POST['order_id'] ?? 0 );
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Invalid order.', 'b2b-sales-kit' ) ) );
		}

		// Generate preview data
		$preview_data = array(
			'customer'         => $order->get_formatted_billing_address(),
			'items_count'      => count( $order->get_items() ),
			'total'           => wc_price( $order->get_total() ),
			'status'          => $this->get_setting( 'new_order_status', 'pending' ),
			'will_copy_notes' => $this->get_setting( 'copy_order_notes', 'no' ) === 'yes',
			'will_reduce_stock' => $this->get_setting( 'reduce_stock', 'no' ) === 'yes',
		);

		wp_send_json_success( $preview_data );
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page.
	 */
	public function enqueue_admin_scripts( $hook_suffix ) {
		$order_pages = array( 'edit.php', 'post.php', 'post-new.php' );
		
		if ( ! in_array( $hook_suffix, $order_pages, true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'edit-shop_order', 'shop_order' ), true ) ) {
			return;
		}

		wp_enqueue_script(
			'b2bsk-admin-order-duplication',
			B2B_SALES_KIT_URL . 'includes/modules/tweaks/assets/js/admin-order-duplication.js',
			array( 'jquery', 'wp-util' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_localize_script(
			'b2bsk-admin-order-duplication',
			'b2bsk_order_duplication',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_order_duplication' ),
				'strings'  => array(
					'confirm_duplicate' => __( 'Are you sure you want to duplicate this order?', 'b2b-sales-kit' ),
					'duplicating'       => __( 'Duplicating order...', 'b2b-sales-kit' ),
					'error'            => __( 'An error occurred during duplication.', 'b2b-sales-kit' ),
					'success'          => __( 'Order duplicated successfully!', 'b2b-sales-kit' ),
				),
			)
		);

		// Add inline styles
		wp_add_inline_style( 'wp-admin', '
			.b2bsk-order-duplication-notice {
				margin: 15px 0;
				padding: 12px;
				background: #fff;
				border-left: 4px solid #00a0d2;
				box-shadow: 0 1px 1px rgba(0,0,0,.04);
			}
			.b2bsk-order-duplication-notice.success {
				border-left-color: #46b450;
			}
			.b2bsk-order-duplication-notice.error {
				border-left-color: #dc3232;
			}
		' );
	}

	/**
	 * Get available order statuses for settings.
	 *
	 * @since 1.0.0
	 * @return array Array of order statuses.
	 */
	private function get_order_statuses() {
		$statuses = wc_get_order_statuses();
		$clean_statuses = array();

		foreach ( $statuses as $status => $label ) {
			$clean_statuses[ str_replace( 'wc-', '', $status ) ] = $label;
		}

		return $clean_statuses;
	}

	/**
	 * Validate setting value.
	 *
	 * @since 1.0.0
	 * @param string $setting_key The setting key being validated.
	 * @param mixed  $value       The value to validate.
	 * @return mixed|WP_Error Sanitized value or WP_Error on failure.
	 */
	public function validate_setting( $setting_key, $value ) {
		// Custom validation for order status
		if ( $setting_key === 'new_order_status' ) {
			$valid_statuses = array_keys( $this->get_order_statuses() );
			if ( ! in_array( $value, $valid_statuses, true ) ) {
				return new \WP_Error( 'invalid_status', __( 'Invalid order status selected.', 'b2b-sales-kit' ) );
			}
		}

		// Custom validation for excluded meta keys
		if ( $setting_key === 'excluded_meta_keys' ) {
			return sanitize_textarea_field( $value );
		}

		// Use parent validation for other settings
		return parent::validate_setting( $setting_key, $value );
	}

	/**
	 * Show admin notices for duplication results.
	 *
	 * @since 1.0.0
	 */
	public function show_admin_notices() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'edit-shop_order', 'shop_order' ), true ) ) {
			return;
		}

		// Check for duplication success notice
		$notice_key = 'b2bsk_order_duplication_notice_' . get_current_user_id();
		$notice = get_transient( $notice_key );
		
		if ( $notice ) {
			delete_transient( $notice_key );
			
			echo '<div class="notice notice-success is-dismissible b2bsk-order-duplication-notice success">';
			echo '<p>' . wp_kses_post( $notice ) . '</p>';
			echo '</div>';
		}

		// Check for bulk duplication results
		if ( isset( $_GET['bulk_duplicated'] ) || isset( $_GET['bulk_failed'] ) ) {
			$duplicated_count = absint( $_GET['bulk_duplicated'] ?? 0 );
			$failed_count = absint( $_GET['bulk_failed'] ?? 0 );
			
			$message = '';
			$notice_type = 'success';
			
			if ( $duplicated_count > 0 ) {
				$message .= sprintf(
					/* translators: %d: number of orders */
					_n(
						'%d order duplicated successfully.',
						'%d orders duplicated successfully.',
						$duplicated_count,
						'b2b-sales-kit'
					),
					$duplicated_count
				);
			}
			
			if ( $failed_count > 0 ) {
				if ( $message ) {
					$message .= ' ';
				}
				$message .= sprintf(
					/* translators: %d: number of orders */
					_n(
						'%d order failed to duplicate.',
						'%d orders failed to duplicate.',
						$failed_count,
						'b2b-sales-kit'
					),
					$failed_count
				);
				
				if ( $duplicated_count === 0 ) {
					$notice_type = 'error';
				}
			}
			
			if ( $message ) {
				echo '<div class="notice notice-' . esc_attr( $notice_type ) . ' is-dismissible b2bsk-order-duplication-notice ' . esc_attr( $notice_type ) . '">';
				echo '<p>' . esc_html( $message ) . '</p>';
				echo '</div>';
			}
		}

		// Show notice if redirected from successful duplication
		if ( isset( $_GET['duplicated'] ) && $_GET['duplicated'] === '1' ) {
			echo '<div class="notice notice-success is-dismissible b2bsk-order-duplication-notice success">';
			echo '<p>' . esc_html__( 'Order duplicated successfully!', 'b2b-sales-kit' ) . '</p>';
			echo '</div>';
		}
	}
}
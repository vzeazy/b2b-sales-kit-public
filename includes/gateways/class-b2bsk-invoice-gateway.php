<?php
/**
 * Invoice Payment Gateway
 *
 * Allows B2B customers to pay via invoice.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Gateways
 */

/**
 * Invoice Gateway class.
 */
class B2BSK_Invoice_Gateway extends WC_Payment_Gateway {

	/**
	 * Instructions shown on the thank-you page and in emails.
	 *
	 * @var string
	 */
	public $instructions;

	/**
	 * Order status applied after checkout.
	 *
	 * @var string
	 */
	public $order_status;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'b2bsk_invoice_gateway';
		$this->icon               = '';
		$this->has_fields         = false;
		$this->method_title       = __( 'B2B Sales Kit Invoice Payment', 'b2b-sales-kit' );
		$this->method_description = __( 'Allow B2B customers to pay via invoice.', 'b2b-sales-kit' );

		// Load the settings.
		$this->init_form_fields();
		$this->init_settings();

		// Define user set variables.
		$this->title        = $this->get_option( 'title' );
		$this->description  = $this->get_option( 'description' );
		$this->instructions = $this->get_option( 'instructions' );
		$this->order_status = $this->get_option( 'order_status', 'on-hold' );

		// Actions.
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		add_filter( 'woocommerce_payment_complete_order_status', array( $this, 'change_payment_complete_order_status' ), 10, 3 );

		// Customer emails.
		add_action( 'woocommerce_email_before_order_table', array( $this, 'email_instructions' ), 10, 3 );
	}

	/**
	 * Initialize gateway settings form fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'      => array(
				'title'   => __( 'Enable/Disable', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Invoice Payment', 'b2b-sales-kit' ),
				'default' => 'no',
			),
			'title'        => array(
				'title'       => __( 'Title', 'b2b-sales-kit' ),
				'type'        => 'text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'b2b-sales-kit' ),
				'default'     => __( 'Invoice Payment', 'b2b-sales-kit' ),
				'desc_tip'    => true,
			),
			'description'  => array(
				'title'       => __( 'Description', 'b2b-sales-kit' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description that the customer will see on your checkout.', 'b2b-sales-kit' ),
				'default'     => __( 'Pay via invoice. You will receive an invoice with payment instructions.', 'b2b-sales-kit' ),
				'desc_tip'    => true,
			),
			'instructions' => array(
				'title'       => __( 'Instructions', 'b2b-sales-kit' ),
				'type'        => 'textarea',
				'description' => __( 'Instructions that will be added to the thank you page and emails.', 'b2b-sales-kit' ),
				'default'     => __( 'You will receive an invoice via email with payment instructions.', 'b2b-sales-kit' ),
				'desc_tip'    => true,
			),
			'order_status' => array(
				'title'       => __( 'Order Status', 'b2b-sales-kit' ),
				'type'        => 'select',
				'description' => __( 'Choose the order status after checkout.', 'b2b-sales-kit' ),
				'default'     => 'on-hold',
				'desc_tip'    => true,
				'options'     => array(
					'on-hold'    => __( 'On Hold', 'b2b-sales-kit' ),
					'processing' => __( 'Processing', 'b2b-sales-kit' ),
					'pending'    => __( 'Pending Payment', 'b2b-sales-kit' ),
				),
			),
			'b2b_only'     => array(
				'title'   => __( 'B2B Only', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'label'   => __( 'Only available to B2B customers', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			'shipping_methods' => array(
				'title'       => __( 'Enable for shipping methods', 'b2b-sales-kit' ),
				'type'        => 'multiselect',
				'description' => __( 'If invoice payment is only available for certain shipping methods, set them up here. Leave blank to enable for all methods.', 'b2b-sales-kit' ),
				'default'     => '',
				'desc_tip'    => true,
				'options'     => $this->get_shipping_methods(),
				'class'       => 'wc-enhanced-select',
			),
		);
	}

	/**
	 * Get shipping methods for settings.
	 *
	 * @return array Shipping methods.
	 */
	private function get_shipping_methods() {
		$shipping_methods = array();
		
		if ( class_exists( 'WC_Shipping' ) ) {
			$shipping = WC_Shipping::instance();
			foreach ( $shipping->get_shipping_methods() as $method ) {
				$shipping_methods[ $method->id ] = $method->get_method_title();
			}
		}
		
		return $shipping_methods;
	}

	/**
	 * Check if this gateway is available.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! parent::is_available() ) {
			return false;
		}

		// Check if B2B only and user is not B2B.
		if ( 'yes' === $this->get_option( 'b2b_only' ) ) {
			if ( ! is_user_logged_in() ) {
				return false;
			}
			
			if ( ! b2bsk()->get_core()->get_helper()->is_b2b_user() ) {
				return false;
			}
		}

		// Check shipping methods.
		$shipping_methods = $this->get_option( 'shipping_methods' );
		if ( ! empty( $shipping_methods ) && ! $this->is_shipping_method_allowed() ) {
			return false;
		}

		return true;
	}

	/**
	 * Check if current shipping method is allowed.
	 *
	 * @return bool
	 */
	private function is_shipping_method_allowed() {
		$allowed_methods = $this->get_option( 'shipping_methods' );
		if ( empty( $allowed_methods ) ) {
			return true;
		}

		$chosen_methods = WC()->session->get( 'chosen_shipping_methods' );
		if ( empty( $chosen_methods ) ) {
			return true;
		}

		foreach ( $chosen_methods as $method ) {
			$method_id = explode( ':', $method )[0];
			if ( in_array( $method_id, $allowed_methods, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Process the payment and return the result.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return array(
				'result'   => 'fail',
				'redirect' => '',
			);
		}

		// Mark order with invoice payment method.
		$order->add_order_note( __( 'Invoice payment selected. Awaiting invoice processing.', 'b2b-sales-kit' ) );
		
		// Set order status.
		$order_status = $this->get_option( 'order_status', 'on-hold' );
		$order->update_status( $order_status, __( 'Invoice payment pending.', 'b2b-sales-kit' ) );

		// Mark as B2B order if user is B2B.
		if ( b2bsk()->get_core()->get_helper()->is_b2b_user() ) {
			$order->update_meta_data( '_b2bsk_is_b2b_order', 'yes' );
			$order->update_meta_data( '_b2bsk_payment_method', 'invoice' );
		}

		$order->save();

		// Reduce stock.
		wc_reduce_stock_levels( $order_id );

		// Remove cart.
		WC()->cart->empty_cart();

		// Fire action for other plugins.
		do_action( 'b2bsk_invoice_payment_processed', $order_id, $order );

		// Return thankyou redirect.
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	/**
	 * Output for the order received page.
	 *
	 * @param int $order_id Order ID.
	 */
	public function thankyou_page( $order_id ) {
		if ( $this->instructions ) {
			echo wp_kses_post( wpautop( wptexturize( $this->instructions ) ) );
		}
	}

	/**
	 * Add content to the WC emails.
	 *
	 * @param WC_Order $order         Order object.
	 * @param bool     $sent_to_admin Whether sent to admin.
	 * @param bool     $plain_text    Whether plain text email.
	 */
	public function email_instructions( $order, $sent_to_admin, $plain_text = false ) {
		if ( $this->instructions && ! $sent_to_admin && $this->id === $order->get_payment_method() ) {
			echo wp_kses_post( wpautop( wptexturize( $this->instructions ) ) . PHP_EOL );
		}
	}

	/**
	 * Change payment complete order status to completed for invoice orders.
	 *
	 * @param string   $status  Current order status.
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order   Order object.
	 * @return string
	 */
	public function change_payment_complete_order_status( $status, $order_id, $order ) {
		if ( $order && $this->id === $order->get_payment_method() ) {
			$status = 'completed';
		}
		return $status;
	}

	/**
	 * Custom order received text.
	 *
	 * @param string   $text  Default text.
	 * @param WC_Order $order Order object.
	 * @return string
	 */
	public function order_received_text( $text, $order ) {
		if ( $order && $this->id === $order->get_payment_method() ) {
			return __( 'Thank you. Your order has been received and an invoice will be sent to you shortly.', 'b2b-sales-kit' );
		}
		return $text;
	}
}
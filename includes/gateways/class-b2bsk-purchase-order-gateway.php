<?php
/**
 * Purchase Order Payment Gateway
 *
 * Allows B2B customers to pay via purchase order.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Gateways
 */

/**
 * Purchase Order Gateway class.
 */
class B2BSK_Purchase_Order_Gateway extends WC_Payment_Gateway {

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
	 * Whether a P.O. number is required ('yes'/'no').
	 *
	 * @var string
	 */
	public $po_required;

	/**
	 * Whether P.O. file upload is enabled ('yes'/'no').
	 *
	 * @var string
	 */
	public $file_upload;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'b2bsk_po_gateway';
		$this->icon               = '';
		$this->has_fields         = true;
		$this->method_title       = __( 'B2B Sales Kit Purchase Order Payment', 'b2b-sales-kit' );
		$this->method_description = __( 'Allow B2B customers to pay via purchase order.', 'b2b-sales-kit' );

		// Load the settings.
		$this->init_form_fields();
		$this->init_settings();

		// Define user set variables.
		$this->title           = $this->get_option( 'title' );
		$this->description     = $this->get_option( 'description' );
		$this->instructions    = $this->get_option( 'instructions' );
		$this->order_status    = $this->get_option( 'order_status', 'on-hold' );
		$this->po_required     = $this->get_option( 'po_required', 'yes' );
		$this->file_upload     = $this->get_option( 'file_upload', 'no' );

		// Actions.
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		add_filter( 'woocommerce_payment_complete_order_status', array( $this, 'change_payment_complete_order_status' ), 10, 3 );

		// Customer emails.
		add_action( 'woocommerce_email_before_order_table', array( $this, 'email_instructions' ), 10, 3 );
		
		// Order details.
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'display_po_details' ) );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'display_po_details_admin' ) );
		
		// Enqueue scripts.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Initialize gateway settings form fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'      => array(
				'title'   => __( 'Enable/Disable', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Purchase Order Payment', 'b2b-sales-kit' ),
				'default' => 'no',
			),
			'title'        => array(
				'title'       => __( 'Title', 'b2b-sales-kit' ),
				'type'        => 'text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'b2b-sales-kit' ),
				'default'     => __( 'Purchase Order', 'b2b-sales-kit' ),
				'desc_tip'    => true,
			),
			'description'  => array(
				'title'       => __( 'Description', 'b2b-sales-kit' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description that the customer will see on your checkout.', 'b2b-sales-kit' ),
				'default'     => __( 'Pay via purchase order. Please provide your P.O. number.', 'b2b-sales-kit' ),
				'desc_tip'    => true,
			),
			'instructions' => array(
				'title'       => __( 'Instructions', 'b2b-sales-kit' ),
				'type'        => 'textarea',
				'description' => __( 'Instructions that will be added to the thank you page and emails.', 'b2b-sales-kit' ),
				'default'     => __( 'Your purchase order has been received and will be processed.', 'b2b-sales-kit' ),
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
			'po_required'  => array(
				'title'   => __( 'P.O. Number Required', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'label'   => __( 'Make P.O. number field required', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			'file_upload'  => array(
				'title'   => __( 'File Upload', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'label'   => __( 'Allow customers to upload P.O. document', 'b2b-sales-kit' ),
				'default' => 'no',
			),
			'b2b_only'     => array(
				'title'   => __( 'B2B Only', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'label'   => __( 'Only available to B2B customers', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
		);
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

		return true;
	}

	/**
	 * Enqueue scripts.
	 */
	public function enqueue_scripts() {
		if ( is_checkout() && ! is_order_received_page() ) {
			wp_enqueue_script(
				'b2bsk-po-gateway',
				B2B_SALES_KIT_URL . 'assets/js/purchase-order-gateway.js',
				array( 'jquery' ),
				B2B_SALES_KIT_VERSION,
				true
			);
		}
	}

	/**
	 * Output payment fields.
	 */
	public function payment_fields() {
		// Description.
		if ( $this->description ) {
			echo wpautop( wptexturize( $this->description ) );
		}

		?>
		<fieldset id="wc-<?php echo esc_attr( $this->id ); ?>-po-form" class="wc-payment-form" style="background:transparent;">
			<div class="form-row form-row-wide">
				<label for="<?php echo esc_attr( $this->id ); ?>_po_number">
					<?php esc_html_e( 'Purchase Order Number', 'b2b-sales-kit' ); ?>
					<?php if ( 'yes' === $this->po_required ) : ?>
						<span class="required">*</span>
					<?php endif; ?>
				</label>
				<input 
					id="<?php echo esc_attr( $this->id ); ?>_po_number" 
					name="<?php echo esc_attr( $this->id ); ?>_po_number" 
					type="text" 
					autocomplete="off" 
					placeholder="<?php esc_attr_e( 'Enter your P.O. number', 'b2b-sales-kit' ); ?>"
					<?php echo 'yes' === $this->po_required ? 'required' : ''; ?>
				/>
			</div>

			<?php if ( 'yes' === $this->file_upload ) : ?>
			<div class="form-row form-row-wide">
				<label for="<?php echo esc_attr( $this->id ); ?>_po_file">
					<?php esc_html_e( 'Upload P.O. Document (Optional)', 'b2b-sales-kit' ); ?>
				</label>
				<input 
					id="<?php echo esc_attr( $this->id ); ?>_po_file" 
					name="<?php echo esc_attr( $this->id ); ?>_po_file" 
					type="file" 
					accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
				/>
				<small class="description">
					<?php esc_html_e( 'Accepted formats: PDF, DOC, DOCX, JPG, PNG (Max 5MB)', 'b2b-sales-kit' ); ?>
				</small>
			</div>
			<?php endif; ?>

			<div class="clear"></div>
		</fieldset>
		<?php
	}

	/**
	 * Validate payment fields.
	 *
	 * @return bool
	 */
	public function validate_fields() {
		$po_number = sanitize_text_field( $_POST[ $this->id . '_po_number' ] ?? '' );

		// Check if P.O. number is required and provided.
		if ( 'yes' === $this->po_required && empty( $po_number ) ) {
			wc_add_notice( __( 'Purchase Order Number is required.', 'b2b-sales-kit' ), 'error' );
			return false;
		}

		// Validate file upload if provided.
		if ( 'yes' === $this->file_upload && ! empty( $_FILES[ $this->id . '_po_file' ]['name'] ) ) {
			if ( ! $this->validate_file_upload() ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Validate file upload.
	 *
	 * @return bool
	 */
	private function validate_file_upload() {
		$file = $_FILES[ $this->id . '_po_file' ];

		// Check for upload errors.
		if ( $file['error'] !== UPLOAD_ERR_OK ) {
			wc_add_notice( __( 'File upload failed. Please try again.', 'b2b-sales-kit' ), 'error' );
			return false;
		}

		// Check file size (5MB max).
		if ( $file['size'] > 5 * 1024 * 1024 ) {
			wc_add_notice( __( 'File size must be less than 5MB.', 'b2b-sales-kit' ), 'error' );
			return false;
		}

		// Check file type.
		$allowed_types = array( 'pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png' );
		$file_extension = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		
		if ( ! in_array( $file_extension, $allowed_types, true ) ) {
			wc_add_notice( __( 'Invalid file type. Allowed: PDF, DOC, DOCX, JPG, PNG.', 'b2b-sales-kit' ), 'error' );
			return false;
		}

		return true;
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

		// Get P.O. number.
		$po_number = sanitize_text_field( $_POST[ $this->id . '_po_number' ] ?? '' );

		// Save P.O. number to order.
		if ( ! empty( $po_number ) ) {
			$order->update_meta_data( '_b2bsk_po_number', $po_number );
		}

		// Handle file upload.
		if ( 'yes' === $this->file_upload && ! empty( $_FILES[ $this->id . '_po_file' ]['name'] ) ) {
			$file_id = $this->handle_file_upload( $order_id );
			if ( $file_id ) {
				$order->update_meta_data( '_b2bsk_po_file_id', $file_id );
			}
		}

		// Add order note.
		$note = __( 'Purchase Order payment selected.', 'b2b-sales-kit' );
		if ( ! empty( $po_number ) ) {
			$note .= ' ' . sprintf( __( 'P.O. Number: %s', 'b2b-sales-kit' ), $po_number );
		}
		$order->add_order_note( $note );
		
		// Set order status.
		$order_status = $this->get_option( 'order_status', 'on-hold' );
		$order->update_status( $order_status, __( 'Purchase Order payment pending.', 'b2b-sales-kit' ) );

		// Mark as B2B order if user is B2B.
		if ( b2bsk()->get_core()->get_helper()->is_b2b_user() ) {
			$order->update_meta_data( '_b2bsk_is_b2b_order', 'yes' );
			$order->update_meta_data( '_b2bsk_payment_method', 'purchase_order' );
		}

		$order->save();

		// Reduce stock.
		wc_reduce_stock_levels( $order_id );

		// Remove cart.
		WC()->cart->empty_cart();

		// Fire action for other plugins.
		do_action( 'b2bsk_purchase_order_payment_processed', $order_id, $order, $po_number );

		// Return thankyou redirect.
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	/**
	 * Handle file upload.
	 *
	 * @param int $order_id Order ID.
	 * @return int|false Attachment ID or false on failure.
	 */
	private function handle_file_upload( $order_id ) {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$file = $_FILES[ $this->id . '_po_file' ];
		
		// Set upload overrides.
		$upload_overrides = array(
			'test_form' => false,
			'mimes'     => array(
				'pdf'  => 'application/pdf',
				'doc'  => 'application/msword',
				'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'jpg'  => 'image/jpeg',
				'jpeg' => 'image/jpeg',
				'png'  => 'image/png',
			),
		);

		// Handle the upload.
		$movefile = wp_handle_upload( $file, $upload_overrides );

		if ( $movefile && ! isset( $movefile['error'] ) ) {
			// Create attachment.
			$attachment = array(
				'post_mime_type' => $movefile['type'],
				'post_title'     => 'PO Document for Order #' . $order_id,
				'post_content'   => '',
				'post_status'    => 'inherit',
				'post_parent'    => $order_id,
			);

			$attach_id = wp_insert_attachment( $attachment, $movefile['file'] );

			if ( ! is_wp_error( $attach_id ) ) {
				// Generate attachment metadata.
				if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
					require_once ABSPATH . 'wp-admin/includes/image.php';
				}
				$attach_data = wp_generate_attachment_metadata( $attach_id, $movefile['file'] );
				wp_update_attachment_metadata( $attach_id, $attach_data );

				return $attach_id;
			}
		}

		return false;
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
		
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$po_number = $order->get_meta( '_b2bsk_po_number' );
			if ( $po_number ) {
				echo '<p><strong>' . esc_html__( 'Purchase Order Number:', 'b2b-sales-kit' ) . '</strong> ' . esc_html( $po_number ) . '</p>';
			}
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
			
			$po_number = $order->get_meta( '_b2bsk_po_number' );
			if ( $po_number ) {
				echo wp_kses_post( wpautop( __( 'Purchase Order Number: ', 'b2b-sales-kit' ) . $po_number ) . PHP_EOL );
			}
		}
	}

	/**
	 * Display P.O. details on order details page.
	 *
	 * @param WC_Order $order Order object.
	 */
	public function display_po_details( $order ) {
		if ( $this->id === $order->get_payment_method() ) {
			$po_number = $order->get_meta( '_b2bsk_po_number' );
			$po_file_id = $order->get_meta( '_b2bsk_po_file_id' );
			
			if ( $po_number || $po_file_id ) {
				echo '<h2>' . esc_html__( 'Purchase Order Details', 'b2b-sales-kit' ) . '</h2>';
				echo '<table class="woocommerce-table">';
				
				if ( $po_number ) {
					echo '<tr><th>' . esc_html__( 'P.O. Number:', 'b2b-sales-kit' ) . '</th><td>' . esc_html( $po_number ) . '</td></tr>';
				}
				
				if ( $po_file_id ) {
					$file_url = wp_get_attachment_url( $po_file_id );
					$file_name = basename( get_attached_file( $po_file_id ) );
					if ( $file_url ) {
						echo '<tr><th>' . esc_html__( 'P.O. Document:', 'b2b-sales-kit' ) . '</th><td><a href="' . esc_url( $file_url ) . '" target="_blank">' . esc_html( $file_name ) . '</a></td></tr>';
					}
				}
				
				echo '</table>';
			}
		}
	}

	/**
	 * Display P.O. details in admin order page.
	 *
	 * @param WC_Order $order Order object.
	 */
	public function display_po_details_admin( $order ) {
		if ( $this->id === $order->get_payment_method() ) {
			$po_number = $order->get_meta( '_b2bsk_po_number' );
			$po_file_id = $order->get_meta( '_b2bsk_po_file_id' );
			
			if ( $po_number || $po_file_id ) {
				echo '<div class="order_data_column">';
				echo '<h3>' . esc_html__( 'Purchase Order Details', 'b2b-sales-kit' ) . '</h3>';
				
				if ( $po_number ) {
					echo '<p><strong>' . esc_html__( 'P.O. Number:', 'b2b-sales-kit' ) . '</strong><br>' . esc_html( $po_number ) . '</p>';
				}
				
				if ( $po_file_id ) {
					$file_url = wp_get_attachment_url( $po_file_id );
					$file_name = basename( get_attached_file( $po_file_id ) );
					if ( $file_url ) {
						echo '<p><strong>' . esc_html__( 'P.O. Document:', 'b2b-sales-kit' ) . '</strong><br><a href="' . esc_url( $file_url ) . '" target="_blank">' . esc_html( $file_name ) . '</a></p>';
					}
				}
				
				echo '</div>';
			}
		}
	}

	/**
	 * Change payment complete order status to completed for P.O. orders.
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
}
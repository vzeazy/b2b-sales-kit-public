<?php
/**
 * Enhanced Payment Page Tweak
 *
 * Enhances WooCommerce payment pages with advanced features including
 * payment notes, reference numbers, and payment link management for all customer types.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks/Ordering
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Ordering;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;
use B2BSalesKit\Core\B2BSK_Helper;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enhanced Payment Page Class
 *
 * Provides configurable enhancements to WooCommerce payment pages:
 * - Payment notes and reference number fields (configurable per customer type)
 * - Save payment link for later functionality
 * - Download order summary capability
 * - Enhanced payment completion actions
 * - Integration with B2B payment gateways when applicable
 * - Flexible customer type targeting (B2C, B2B, Guests)
 *
 * @since 1.0.0
 */
class Enhanced_B2B_Payment_Page extends B2BSK_Tweak_Abstract {

	/**
	 * Constructor.
	 *
	 * Sets up the tweak properties.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();

		$this->id          = 'enhanced_b2b_payment_page';
		$this->name        = __( 'Enhanced Payment Page', 'b2b-sales-kit' );
		$this->description = __( 'Enhances payment pages with additional features including notes, reference numbers, and payment link management for all customers.', 'b2b-sales-kit' );
		$this->category    = 'ordering';
	}

	/**
	 * Check if this tweak is available.
	 *
	 * Requires WooCommerce and B2B Sales Kit helper functions.
	 *
	 * @since 1.0.0
	 * @return bool Whether this tweak is available.
	 */
	public function is_available() {
		return $this->is_woocommerce_available( '3.0.0' ) && class_exists( 'B2BSalesKit\Core\B2BSK_Helper' );
	}

	/**
	 * Initialize the tweak functionality.
	 *
	 * Sets up hooks for payment page enhancement and order processing.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// Enhance payment page for all eligible customers - render on page
		add_action( 'woocommerce_pay_order_before_payment', array( $this, 'add_b2b_payment_enhancements' ) );
		
		// Also hook for form processing validation  
		add_action( 'woocommerce_before_pay_action', array( $this, 'process_order_pay_fields' ) );

		// Process payment form data during order processing
		add_action( 'woocommerce_checkout_process', array( $this, 'process_b2b_payment_fields' ) );
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_b2b_payment_data' ) );
		
		// Save data for order-pay forms (after validation)
		add_action( 'woocommerce_before_pay_action', array( $this, 'save_order_pay_data' ), 20 );

		// Add payment completion actions
		add_action( 'woocommerce_thankyou', array( $this, 'add_b2b_payment_actions' ), 15 );

		// AJAX handlers
		add_action( 'wp_ajax_b2bsk_download_payment_summary', array( $this, 'download_payment_summary' ) );
		add_action( 'wp_ajax_nopriv_b2bsk_download_payment_summary', array( $this, 'download_payment_summary' ) );

		// Enqueue scripts on payment pages
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_payment_scripts' ) );


		$this->log( 'Enhanced Payment Page tweak initialized' );
	}

	/**
	 * Check if enhancements should be shown for an order.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 * @return bool Whether to show enhancements.
	 */
	protected function should_show_enhancements( $order ) {
		$user_id = $order->get_user_id();
		
		// Guest checkout
		if ( ! $user_id ) {
			return $this->get_setting( 'enable_for_guests', 'no' ) === 'yes';
		}
		
		// Logged-in users
		$is_b2b = B2BSK_Helper::is_b2b_user( $user_id );
		
		if ( $is_b2b ) {
			return $this->get_setting( 'enable_for_b2b', 'yes' ) === 'yes';
		} else {
			return $this->get_setting( 'enable_for_b2c', 'yes' ) === 'yes';
		}
	}

	/**
	 * Check if user is B2B for conditional features.
	 *
	 * @since 1.0.0
	 * @param int|null $user_id The user ID (null for guests).
	 * @return bool Whether the user is B2B.
	 */
	protected function is_b2b_customer( $user_id = null ) {
		if ( ! $user_id ) {
			return false;
		}
		return B2BSK_Helper::is_b2b_user( $user_id );
	}

	/**
	 * Enqueue payment page scripts and styles.
	 *
	 * Loads JavaScript and CSS for enhanced payment functionality.
	 *
	 * @since 1.0.0
	 */
	public function enqueue_payment_scripts() {
		// Only load on checkout, order pay, and account pages
		if ( ! is_checkout() && ! is_wc_endpoint_url( 'order-pay' ) && ! is_account_page() ) {
			return;
		}

		$script_dependencies = array( 'jquery' );
		
		// Enqueue QR code library if QR feature is enabled
		if ( $this->get_setting( 'enable_qr_code', 'yes' ) === 'yes' ) {
			wp_enqueue_script(
				'qrcode-js',
				'https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js',
				array(),
				'1.0.0',
				true
			);
			$script_dependencies[] = 'qrcode-js';
		}

		wp_enqueue_script(
			'b2bsk-enhanced-payment',
			B2B_SALES_KIT_URL . 'assets/js/enhanced-payment.js',
			$script_dependencies,
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_enqueue_style(
			'b2bsk-enhanced-payment',
			B2B_SALES_KIT_URL . 'assets/css/enhanced-payment.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		// Get order data for guest access validation and QR code
		global $wp;
		$order_key = '';
		$payment_url = '';
		if ( isset( $wp->query_vars['order-pay'] ) ) {
			$order_id = absint( $wp->query_vars['order-pay'] );
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$order_key = $order->get_order_key();
				$payment_url = $order->get_checkout_payment_url();
			}
		}

		wp_localize_script( 'b2bsk-enhanced-payment', 'b2bsk_enhanced_payment', array(
			'ajax_url'    => admin_url( 'admin-ajax.php' ),
			'nonce'       => $this->create_nonce( 'b2bsk_payment_actions' ),
			'order_key'   => $order_key,
			'payment_url' => $payment_url,
			'qr_enabled'  => $this->get_setting( 'enable_qr_code', 'yes' ) === 'yes',
			'i18n'        => array(
				'downloading'           => __( 'Preparing download...', 'b2b-sales-kit' ),
				'download_error'        => __( 'Failed to generate order summary.', 'b2b-sales-kit' ),
				'reference_required'    => __( 'Please enter a reference number.', 'b2b-sales-kit' ),
				'qr_error'              => __( 'Failed to generate QR code.', 'b2b-sales-kit' ),
			),
		) );
	}

	/**
	 * Add payment enhancements to the payment page.
	 *
	 * Displays additional fields and options based on customer type.
	 *
	 * @since 1.0.0
	 */
	public function add_b2b_payment_enhancements() {
		// Get order from URL parameters (for order-pay page)
		global $wp;
		$order_id = 0;
		
		// Check if we're on order-pay page
		if ( isset( $wp->query_vars['order-pay'] ) ) {
			$order_id = absint( $wp->query_vars['order-pay'] );
		}
		
		// Fallback: get from POST data if processing form
		if ( ! $order_id && isset( $_POST['order_id'] ) ) {
			$order_id = absint( $_POST['order_id'] );
		}
		
		if ( ! $order_id ) {
			return;
		}
		
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Check if enhancements should be shown
		if ( ! $this->should_show_enhancements( $order ) ) {
			return;
		}

		$user_id = $order->get_user_id();
		$is_b2b = $this->is_b2b_customer( $user_id );
		
		// Get existing payment data
		$payment_notes = $order->get_meta( '_b2bsk_payment_notes', true );
		$reference_number = $order->get_meta( '_b2bsk_reference_number', true );
		
		// Determine which fields to show
		$show_payment_notes = $this->should_show_payment_notes( $is_b2b );
		$show_reference = $this->should_show_reference_field( $is_b2b );
		$require_reference = $this->is_reference_required( $is_b2b );
		
		// Get custom labels
		$payment_notes_label = $this->get_setting( 'payment_notes_label', __( 'Order Notes', 'b2b-sales-kit' ) );
		$heading = $is_b2b ? __( 'Business Payment Details', 'b2b-sales-kit' ) : __( 'Payment Information', 'b2b-sales-kit' );

		?>
		<div class="b2bsk-b2b-payment-enhancements">
			<h3><?php echo esc_html( $heading ); ?></h3>
			
			<div class="b2bsk-payment-fields">
				<?php if ( $show_payment_notes ) : ?>
				<div class="b2bsk-field-group">
					<label for="b2bsk-payment-notes"><?php echo esc_html( $payment_notes_label ); ?></label>
					<textarea 
						id="b2bsk-payment-notes" 
						name="b2bsk_payment_notes" 
						rows="3" 
						placeholder="<?php esc_attr_e( 'Add any special instructions or notes...', 'b2b-sales-kit' ); ?>"
					><?php echo esc_textarea( $payment_notes ); ?></textarea>
					<small class="description">
						<?php 
						echo $is_b2b 
							? __( 'These notes will be included with your order for internal reference.', 'b2b-sales-kit' )
							: __( 'Add any special delivery instructions or gift messages here.', 'b2b-sales-kit' );
						?>
					</small>
				</div>
				<?php endif; ?>

				<?php if ( $show_reference ) : ?>
				<div class="b2bsk-field-group">
					<label for="b2bsk-reference-number">
						<?php _e( 'Reference Number', 'b2b-sales-kit' ); ?>
						<?php if ( $require_reference ) : ?>
						<span class="required" style="color: #d63638;">*</span>
						<?php endif; ?>
					</label>
					<input 
						type="text" 
						id="b2bsk-reference-number" 
						name="b2bsk_reference_number" 
						value="<?php echo esc_attr( $reference_number ); ?>"
						placeholder="<?php esc_attr_e( 'PO Number, Invoice Reference, etc.', 'b2b-sales-kit' ); ?>"
						<?php if ( $require_reference ) echo 'required'; ?>
					/>
					<small class="description"><?php _e( 'Your purchase order number or internal reference for this payment.', 'b2b-sales-kit' ); ?></small>
				</div>
				
				<?php if ( $require_reference ) : ?>
				<input type="hidden" name="b2bsk_reference_required" value="1" />
				<?php endif; ?>
				<?php endif; ?>
			</div>

			<?php if ( $this->get_setting( 'enable_order_summary_download', 'yes' ) === 'yes' || 
			          $this->get_setting( 'enable_qr_code', 'yes' ) === 'yes' ) : ?>
			<div class="b2bsk-payment-actions">
				
				<?php if ( $this->get_setting( 'enable_order_summary_download', 'yes' ) === 'yes' ) : ?>
				<div class="b2bsk-quick-actions">
					<button type="button" id="b2bsk-download-summary" class="button" data-order-id="<?php echo esc_attr( $order_id ); ?>">
						<?php _e( 'Download Order Summary', 'b2b-sales-kit' ); ?>
					</button>
				</div>
				<?php endif; ?>
				
				<?php if ( $this->get_setting( 'enable_qr_code', 'yes' ) === 'yes' ) : ?>
				<!-- QR Code Smart Conditional Section -->
				<div class="b2bsk-qr-smart" data-payment-url="<?php echo esc_attr( $order->get_checkout_payment_url() ); ?>">
					<!-- Desktop: Floating Right -->
					<div class="b2bsk-qr-desktop">
						<div class="b2bsk-qr-float">
							<div class="b2bsk-qr-info">
								<h4><?php _e( 'Mobile Access', 'b2b-sales-kit' ); ?></h4>
								<p><?php _e( 'Scan to pay on mobile', 'b2b-sales-kit' ); ?></p>
							</div>
							<div id="b2bsk-qr-code-desktop" class="b2bsk-qr-code-container">
								<div class="b2bsk-qr-loading"><?php _e( 'Loading...', 'b2b-sales-kit' ); ?></div>
							</div>
						</div>
					</div>
					
					<!-- Mobile: Collapsible Accordion -->
					<div class="b2bsk-qr-mobile">
						<button type="button" class="b2bsk-qr-toggle" id="b2bsk-qr-toggle-mobile">
							<span class="b2bsk-qr-toggle-text"><?php _e( 'Pay with QR Code', 'b2b-sales-kit' ); ?></span>
							<span class="b2bsk-qr-toggle-icon">▼</span>
						</button>
						<div class="b2bsk-qr-content" id="b2bsk-qr-content-mobile" style="display: none;">
							<div class="b2bsk-qr-section">
								<div class="b2bsk-qr-info">
									<p><?php _e( 'Scan this QR code with another device to access the payment page.', 'b2b-sales-kit' ); ?></p>
								</div>
								<div id="b2bsk-qr-code-mobile" class="b2bsk-qr-code-container">
									<div class="b2bsk-qr-loading"><?php _e( 'Loading...', 'b2b-sales-kit' ); ?></div>
								</div>
							</div>
						</div>
					</div>
				</div>
				<?php endif; ?>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Check if payment notes should be shown.
	 *
	 * @since 1.0.0
	 * @param bool $is_b2b Whether the user is B2B.
	 * @return bool
	 */
	protected function should_show_payment_notes( $is_b2b ) {
		$setting = $this->get_setting( 'enable_payment_notes', 'optional' );
		
		switch ( $setting ) {
			case 'disabled':
				return false;
			case 'b2b_only':
			case 'b2b_required':
				return $is_b2b;
			case 'optional':
			default:
				return true;
		}
	}

	/**
	 * Check if reference field should be shown.
	 *
	 * @since 1.0.0
	 * @param bool $is_b2b Whether the user is B2B.
	 * @return bool
	 */
	protected function should_show_reference_field( $is_b2b ) {
		$setting = $this->get_setting( 'enable_reference_number', 'b2b_only' );
		
		switch ( $setting ) {
			case 'disabled':
				return false;
			case 'b2b_only':
			case 'b2b_required':
				return $is_b2b;
			case 'optional':
			default:
				return true;
		}
	}

	/**
	 * Check if reference is required.
	 *
	 * @since 1.0.0
	 * @param bool $is_b2b Whether the user is B2B.
	 * @return bool
	 */
	protected function is_reference_required( $is_b2b ) {
		$setting = $this->get_setting( 'enable_reference_number', 'b2b_only' );
		return $setting === 'b2b_required' && $is_b2b;
	}

	/**
	 * Process payment fields during checkout.
	 *
	 * Validates the payment fields before processing.
	 *
	 * @since 1.0.0
	 */
	public function process_b2b_payment_fields() {
		// Check if reference number is required
		if ( isset( $_POST['b2bsk_reference_required'] ) && $_POST['b2bsk_reference_required'] === '1' ) {
			$reference_number = sanitize_text_field( $_POST['b2bsk_reference_number'] ?? '' );
			if ( empty( $reference_number ) ) {
				wc_add_notice( __( 'Reference number is required for business orders.', 'b2b-sales-kit' ), 'error' );
			}
		}
	}

	/**
	 * Process payment fields during order-pay form submission.
	 *
	 * Validates the payment fields before processing order-pay forms.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order being paid for.
	 */
	public function process_order_pay_fields( $order ) {
		// Check if reference number is required
		if ( isset( $_POST['b2bsk_reference_required'] ) && $_POST['b2bsk_reference_required'] === '1' ) {
			$reference_number = sanitize_text_field( $_POST['b2bsk_reference_number'] ?? '' );
			if ( empty( $reference_number ) ) {
				wc_add_notice( __( 'Reference number is required for business orders.', 'b2b-sales-kit' ), 'error' );
			}
		}
	}

	/**
	 * Save payment data to order.
	 *
	 * Stores the payment notes and reference number in order meta.
	 *
	 * @since 1.0.0
	 * @param int $order_id The order ID.
	 */
	public function save_b2b_payment_data( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Save payment notes
		if ( isset( $_POST['b2bsk_payment_notes'] ) ) {
			$payment_notes = sanitize_textarea_field( $_POST['b2bsk_payment_notes'] );
			if ( ! empty( $payment_notes ) ) {
				$order->update_meta_data( '_b2bsk_payment_notes', $payment_notes );
				$notes_label = $this->get_setting( 'payment_notes_label', __( 'Order Notes', 'b2b-sales-kit' ) );
				$order->add_order_note( 
					sprintf( __( '%s: %s', 'b2b-sales-kit' ), $notes_label, $payment_notes ), 
					false 
				);
			}
		}

		// Save reference number
		if ( isset( $_POST['b2bsk_reference_number'] ) ) {
			$reference_number = sanitize_text_field( $_POST['b2bsk_reference_number'] );
			if ( ! empty( $reference_number ) ) {
				$order->update_meta_data( '_b2bsk_reference_number', $reference_number );
				$order->add_order_note( 
					sprintf( __( 'Customer Reference: %s', 'b2b-sales-kit' ), $reference_number ), 
					false 
				);
			}
		}

		$order->save();
	}

	/**
	 * Save payment data for order-pay forms.
	 *
	 * Stores the payment notes and reference number from order-pay forms.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 */
	public function save_order_pay_data( $order ) {
		// Save payment notes
		if ( isset( $_POST['b2bsk_payment_notes'] ) ) {
			$payment_notes = sanitize_textarea_field( $_POST['b2bsk_payment_notes'] );
			if ( ! empty( $payment_notes ) ) {
				$order->update_meta_data( '_b2bsk_payment_notes', $payment_notes );
				$notes_label = $this->get_setting( 'payment_notes_label', __( 'Order Notes', 'b2b-sales-kit' ) );
				$order->add_order_note( 
					sprintf( __( '%s: %s', 'b2b-sales-kit' ), $notes_label, $payment_notes ), 
					false 
				);
			}
		}

		// Save reference number
		if ( isset( $_POST['b2bsk_reference_number'] ) ) {
			$reference_number = sanitize_text_field( $_POST['b2bsk_reference_number'] );
			if ( ! empty( $reference_number ) ) {
				$order->update_meta_data( '_b2bsk_reference_number', $reference_number );
				$order->add_order_note( 
					sprintf( __( 'Customer Reference: %s', 'b2b-sales-kit' ), $reference_number ), 
					false 
				);
			}
		}

		$order->save();
	}

	/**
	 * Add payment actions to thank you page.
	 *
	 * Displays additional actions and information after payment completion.
	 *
	 * @since 1.0.0
	 * @param int $order_id The completed order ID.
	 */
	public function add_b2b_payment_actions( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Check if enhancements should be shown
		if ( ! $this->should_show_enhancements( $order ) ) {
			return;
		}

		$user_id = $order->get_user_id();
		$is_b2b = $this->is_b2b_customer( $user_id );
		$reference_number = $order->get_meta( '_b2bsk_reference_number', true );
		$payment_notes = $order->get_meta( '_b2bsk_payment_notes', true );
		$payment_method_title = $order->get_payment_method_title();
		
		$heading = $is_b2b ? __( 'Business Payment Information', 'b2b-sales-kit' ) : __( 'Payment Confirmation', 'b2b-sales-kit' );

		?>
		<div class="b2bsk-b2b-payment-completion">
			<h3><?php echo esc_html( $heading ); ?></h3>
			
			<?php if ( $reference_number ) : ?>
			<p><strong><?php _e( 'Your Reference Number:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $reference_number ); ?></p>
			<?php endif; ?>
			
			<?php if ( $payment_notes && ! $is_b2b ) : ?>
			<p><strong><?php _e( 'Order Notes:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $payment_notes ); ?></p>
			<?php endif; ?>

			<div class="b2bsk-completion-actions">
				<a href="<?php echo esc_url( $order->get_view_order_url() ); ?>" class="button">
					<?php _e( 'View Order Details', 'b2b-sales-kit' ); ?>
				</a>
				
				<?php if ( $this->get_setting( 'enable_invoice_download', 'yes' ) === 'yes' ) : ?>
				<button type="button" class="button b2bsk-download-invoice" data-order-id="<?php echo esc_attr( $order_id ); ?>">
					<?php _e( 'Download Invoice', 'b2b-sales-kit' ); ?>
				</button>
				<?php endif; ?>
			</div>

			<?php
			// Show integration with B2B payment gateways
			if ( $is_b2b ) {
				$this->display_gateway_specific_info( $order );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Display gateway-specific information.
	 *
	 * Shows additional information based on the B2B payment method used.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 */
	private function display_gateway_specific_info( $order ) {
		$payment_method = $order->get_payment_method();

		switch ( $payment_method ) {
			case 'b2bsk_invoice':
				?>
				<div class="b2bsk-gateway-info b2bsk-invoice-info">
					<h4><?php _e( 'Invoice Payment', 'b2b-sales-kit' ); ?></h4>
					<p><?php _e( 'An invoice has been generated for this order. You will receive payment terms and instructions via email.', 'b2b-sales-kit' ); ?></p>
				</div>
				<?php
				break;

			case 'b2bsk_purchase_order':
				?>
				<div class="b2bsk-gateway-info b2bsk-po-info">
					<h4><?php _e( 'Purchase Order Payment', 'b2b-sales-kit' ); ?></h4>
					<p><?php _e( 'Your purchase order has been received and is being processed. You will be contacted for any additional requirements.', 'b2b-sales-kit' ); ?></p>
				</div>
				<?php
				break;

			case 'b2bsk_company_approval':
				?>
				<div class="b2bsk-gateway-info b2bsk-approval-info">
					<h4><?php _e( 'Company Approval Required', 'b2b-sales-kit' ); ?></h4>
					<p><?php _e( 'This order requires company approval before processing. Your designated approver will be notified.', 'b2b-sales-kit' ); ?></p>
				</div>
				<?php
				break;
		}
	}

	/**
	 * Download payment summary via AJAX.
	 *
	 * Generates and downloads a PDF summary of the order.
	 *
	 * @since 1.0.0
	 */
	public function download_payment_summary() {
		// Verify nonce
		if ( ! $this->verify_nonce( $_GET['security'] ?? '', 'b2bsk_payment_actions' ) ) {
			wp_die( __( 'Invalid security token.', 'b2b-sales-kit' ) );
		}
		
		$order_id = absint( $_GET['order_id'] ?? 0 );
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			wp_die( __( 'Invalid order.', 'b2b-sales-kit' ) );
		}
		
		// Check if user can access this order (similar logic to save_payment_for_later)
		$user_id = get_current_user_id();
		$order_user_id = $order->get_user_id();
		
		$can_access = false;
		
		if ( $user_id > 0 && $user_id === $order_user_id ) {
			$can_access = true;
		} elseif ( current_user_can( 'manage_woocommerce' ) ) {
			$can_access = true;
		} elseif ( $user_id === 0 ) {
			// For guests, validate order key if provided
			$order_key = $_GET['order_key'] ?? '';
			if ( $order_key && hash_equals( $order->get_order_key(), $order_key ) ) {
				$can_access = true;
			}
		}
		
		if ( ! $can_access ) {
			wp_die( __( 'Insufficient permissions to access this order.', 'b2b-sales-kit' ) );
		}
		
		// Generate CSV format (more useful than plain text)
		$csv_data = $this->generate_order_csv( $order );
		
		// Clear any existing output buffers to prevent interference
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		
		// Set headers for CSV download
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="order-summary-' . $order->get_order_number() . '.csv"' );
		header( 'Content-Length: ' . strlen( $csv_data ) );
		header( 'Pragma: no-cache' );
		header( 'Cache-Control: no-cache, must-revalidate' );
		header( 'Expires: 0' );
		
		// Output CSV with BOM for Excel compatibility
		echo "\xEF\xBB\xBF" . $csv_data;
		
		// Ensure no additional output
		wp_die();
	}

	/**
	 * Generate order summary text.
	 *
	 * Creates a formatted text summary of the order details.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 * @return string Formatted order summary.
	 */
	private function generate_order_csv( $order ) {
		$csv_data = array();
		
		// Order Information Section
		$csv_data[] = array( 'Section', 'Field', 'Value' );
		$csv_data[] = array( 'Order Info', 'Order Number', $order->get_order_number() );
		$csv_data[] = array( 'Order Info', 'Order Date', $order->get_date_created()->format( 'Y-m-d H:i:s' ) );
		$csv_data[] = array( 'Order Info', 'Order Status', wc_get_order_status_name( $order->get_status() ) );
		$csv_data[] = array( 'Order Info', 'Order Total', html_entity_decode( strip_tags( $order->get_formatted_order_total() ) ) );
		
		// Customer Information
		$csv_data[] = array( 'Customer', 'Full Name', $order->get_formatted_billing_full_name() );
		$csv_data[] = array( 'Customer', 'Email', $order->get_billing_email() );
		$csv_data[] = array( 'Customer', 'Phone', $order->get_billing_phone() );
		$csv_data[] = array( 'Customer', 'Company', $order->get_billing_company() );
		
		// Billing Address
		$csv_data[] = array( 'Billing', 'Address Line 1', $order->get_billing_address_1() );
		$csv_data[] = array( 'Billing', 'Address Line 2', $order->get_billing_address_2() );
		$csv_data[] = array( 'Billing', 'City', $order->get_billing_city() );
		$csv_data[] = array( 'Billing', 'State/Province', $order->get_billing_state() );
		$csv_data[] = array( 'Billing', 'Postal Code', $order->get_billing_postcode() );
		$csv_data[] = array( 'Billing', 'Country', $order->get_billing_country() );
		
		// Shipping Address (if different)
		if ( $order->needs_shipping_address() ) {
			$csv_data[] = array( 'Shipping', 'Address Line 1', $order->get_shipping_address_1() );
			$csv_data[] = array( 'Shipping', 'Address Line 2', $order->get_shipping_address_2() );
			$csv_data[] = array( 'Shipping', 'City', $order->get_shipping_city() );
			$csv_data[] = array( 'Shipping', 'State/Province', $order->get_shipping_state() );
			$csv_data[] = array( 'Shipping', 'Postal Code', $order->get_shipping_postcode() );
			$csv_data[] = array( 'Shipping', 'Country', $order->get_shipping_country() );
		}
		
		// B2B specific information
		$reference_number = $order->get_meta( '_b2bsk_reference_number', true );
		if ( $reference_number ) {
			$csv_data[] = array( 'B2B Info', 'Reference Number', $reference_number );
		}
		$payment_notes = $order->get_meta( '_b2bsk_payment_notes', true );
		if ( $payment_notes ) {
			$csv_data[] = array( 'B2B Info', 'Payment Notes', $payment_notes );
		}
		
		// Add empty row before items
		$csv_data[] = array( '', '', '' );
		$csv_data[] = array( 'ITEMS', '', '' );
		$csv_data[] = array( 'Product Name', 'SKU', 'Quantity', 'Unit Price', 'Line Total' );
		
		// Order items
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			$sku = $product ? $product->get_sku() : '';
			$unit_price = $order->get_item_subtotal( $item, false );
			$line_total = $order->get_line_subtotal( $item, false );
			
			$csv_data[] = array(
				$item->get_name(),
				$sku,
				$item->get_quantity(),
				wc_format_decimal( $unit_price, 2 ),
				wc_format_decimal( $line_total, 2 )
			);
		}
		
		// Add empty row before totals
		$csv_data[] = array( '', '', '', '', '' );
		$csv_data[] = array( 'TOTALS', '', '', '', '' );
		
		// Order totals
		$csv_data[] = array( 'Subtotal', '', '', '', wc_format_decimal( $order->get_subtotal(), 2 ) );
		
		if ( $order->get_total_tax() > 0 ) {
			$csv_data[] = array( 'Tax Total', '', '', '', wc_format_decimal( $order->get_total_tax(), 2 ) );
		}
		
		if ( $order->get_shipping_total() > 0 ) {
			$csv_data[] = array( 'Shipping', '', '', '', wc_format_decimal( $order->get_shipping_total(), 2 ) );
		}
		
		$csv_data[] = array( 'Order Total', '', '', '', wc_format_decimal( $order->get_total(), 2 ) );
		
		// Payment information
		$csv_data[] = array( '', '', '', '', '' );
		$csv_data[] = array( 'PAYMENT', '', '', '', '' );
		$csv_data[] = array( 'Payment Method', $order->get_payment_method_title(), '', '', '' );
		$csv_data[] = array( 'Payment Status', $order->is_paid() ? 'Paid' : 'Pending', '', '', '' );
		
		if ( $order->is_paid() && $order->get_date_paid() ) {
			$csv_data[] = array( 'Payment Date', $order->get_date_paid()->format( 'Y-m-d H:i:s' ), '', '', '' );
		}
		
		// Convert array to CSV string
		$output = '';
		foreach ( $csv_data as $row ) {
			// Escape quotes in CSV data
			$escaped_row = array_map( function( $field ) {
				return str_replace( '"', '""', $field );
			}, $row );
			
			$output .= '"' . implode( '","', $escaped_row ) . '"' . "\n";
		}
		
		return $output;
	}

	/**
	 * Get tweak settings.
	 *
	 * @since 1.0.0
	 * @return array Array of settings field definitions.
	 */
	public function get_settings() {
		return array(
			'enable_for_b2c' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable for B2C Customers', 'b2b-sales-kit' ),
				'description' => __( 'Show enhanced payment features for regular (B2C) customers.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'enable_for_b2b' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable for B2B Customers', 'b2b-sales-kit' ),
				'description' => __( 'Show enhanced payment features for business (B2B) customers.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'enable_for_guests' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable for Guest Checkouts', 'b2b-sales-kit' ),
				'description' => __( 'Show enhanced payment features for guest (non-registered) customers.', 'b2b-sales-kit' ),
				'default'     => 'no',
			),
			'enable_payment_notes' => array(
				'type'        => 'select',
				'label'       => __( 'Payment Notes Field', 'b2b-sales-kit' ),
				'description' => __( 'Configure the payment notes field availability.', 'b2b-sales-kit' ),
				'options'     => array(
					'disabled'     => __( 'Disabled', 'b2b-sales-kit' ),
					'optional'     => __( 'Optional for all customers', 'b2b-sales-kit' ),
					'b2b_only'     => __( 'B2B customers only', 'b2b-sales-kit' ),
					'b2b_required' => __( 'Required for B2B, optional for others', 'b2b-sales-kit' ),
				),
				'default'     => 'optional',
			),
			'payment_notes_label' => array(
				'type'        => 'text',
				'label'       => __( 'Payment Notes Label', 'b2b-sales-kit' ),
				'description' => __( 'Customize the label for payment notes field.', 'b2b-sales-kit' ),
				'default'     => __( 'Order Notes', 'b2b-sales-kit' ),
				'placeholder' => __( 'e.g., Special Instructions, Gift Message', 'b2b-sales-kit' ),
			),
			'enable_reference_number' => array(
				'type'        => 'select',
				'label'       => __( 'Reference Number Field', 'b2b-sales-kit' ),
				'description' => __( 'Configure the reference number field availability.', 'b2b-sales-kit' ),
				'options'     => array(
					'disabled'     => __( 'Disabled', 'b2b-sales-kit' ),
					'optional'     => __( 'Optional for all', 'b2b-sales-kit' ),
					'b2b_only'     => __( 'B2B customers only (optional)', 'b2b-sales-kit' ),
					'b2b_required' => __( 'Required for B2B only', 'b2b-sales-kit' ),
				),
				'default'     => 'b2b_only',
			),
			'enable_order_summary_download' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable Order Summary Downloads', 'b2b-sales-kit' ),
				'description' => __( 'Allow customers to download order summaries.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'enable_qr_code' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable QR Code Payment Links', 'b2b-sales-kit' ),
				'description' => __( 'Show QR codes that customers can scan to access payment links on mobile devices.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'enable_invoice_download' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable Invoice Downloads', 'b2b-sales-kit' ),
				'description' => __( 'Allow customers to download invoices from the thank you page.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'hide_completed_payments' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Hide Completed Payments', 'b2b-sales-kit' ),
				'description' => __( 'Hide completed payments from the saved payment links list.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
		);
	}
}
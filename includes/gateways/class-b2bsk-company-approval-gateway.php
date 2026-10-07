<?php
/**
 * Company Approval Payment Gateway
 *
 * Allows subaccounts to request approval from parent account for orders.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Gateways
 */

/**
 * Company Approval Gateway class.
 */
class B2BSK_Company_Approval_Gateway extends WC_Payment_Gateway {

	/**
	 * Instructions shown on the thank-you page and in emails.
	 *
	 * @var string
	 */
	public $instructions;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'b2bsk_company_approval_gateway';
		$this->icon               = '';
		$this->has_fields         = true;
		$this->method_title       = __( 'B2B Sales Kit Company Approval Payment', 'b2b-sales-kit' );
		$this->method_description = __( 'Allows subaccounts to request approval from parent account for orders.', 'b2b-sales-kit' );

		// Load the settings.
		$this->init_form_fields();
		$this->init_settings();

		// Define user set variables.
		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );
		$this->instructions = $this->get_option( 'instructions' );

		// Actions.
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );

		// Customer emails.
		add_action( 'woocommerce_email_before_order_table', array( $this, 'email_instructions' ), 10, 3 );
		
		// Order management actions.
		add_action( 'woocommerce_order_status_pending-company-approval', array( $this, 'send_approval_notification' ) );
		add_action( 'wp_ajax_b2b_sales_kit_approve_order', array( $this, 'handle_order_approval' ) );
		add_action( 'wp_ajax_b2b_sales_kit_reject_order', array( $this, 'handle_order_rejection' ) );
		
		// Order details.
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'display_approval_status' ) );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'display_approval_details_admin' ) );
		
		// My Account integration.
		add_action( 'init', array( $this, 'add_approval_endpoint' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_approval_menu_item' ) );
		add_action( 'woocommerce_account_pending-approvals_endpoint', array( $this, 'pending_approvals_content' ) );
	}

	/**
	 * Initialize gateway settings form fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'      => array(
				'title'   => __( 'Enable/Disable', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Company Approval Payment', 'b2b-sales-kit' ),
				'default' => 'no',
			),
			'title'        => array(
				'title'       => __( 'Title', 'b2b-sales-kit' ),
				'type'        => 'text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'b2b-sales-kit' ),
				'default'     => __( 'Company Approval Required', 'b2b-sales-kit' ),
				'desc_tip'    => true,
			),
			'description'  => array(
				'title'       => __( 'Description', 'b2b-sales-kit' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description that the customer will see on your checkout.', 'b2b-sales-kit' ),
				'default'     => __( 'This order requires approval from your parent account before processing.', 'b2b-sales-kit' ),
				'desc_tip'    => true,
			),
			'instructions' => array(
				'title'       => __( 'Instructions', 'b2b-sales-kit' ),
				'type'        => 'textarea',
				'description' => __( 'Instructions that will be added to the thank you page and emails.', 'b2b-sales-kit' ),
				'default'     => __( 'Your order has been submitted and is awaiting approval from your parent account.', 'b2b-sales-kit' ),
				'desc_tip'    => true,
			),
			'auto_notify'  => array(
				'title'   => __( 'Auto Notification', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'label'   => __( 'Automatically send email notification to parent account', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			'approval_threshold' => array(
				'title'       => __( 'Approval Threshold', 'b2b-sales-kit' ),
				'type'        => 'number',
				'description' => __( 'Orders above this amount require approval. Leave empty to require approval for all orders.', 'b2b-sales-kit' ),
				'default'     => '',
				'desc_tip'    => true,
				'custom_attributes' => array(
					'min'  => '0',
					'step' => '0.01',
				),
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

		// Only available to logged-in subaccounts.
		if ( ! is_user_logged_in() ) {
			return false;
		}

		// Check if user is a subaccount.
		if ( ! b2bsk()->get_core()->get_helper()->is_subaccount() ) {
			return false;
		}

		// Check if subaccount requires approval for orders.
		if ( ! $this->subaccount_requires_approval() ) {
			return false;
		}

		// Check approval threshold if set.
		$threshold = $this->get_option( 'approval_threshold' );
		if ( ! empty( $threshold ) && is_numeric( $threshold ) ) {
			$cart_total = WC()->cart ? WC()->cart->get_total( 'edit' ) : 0;
			if ( $cart_total < (float) $threshold ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check if subaccount requires approval for orders.
	 *
	 * @return bool
	 */
	private function subaccount_requires_approval() {
		$user_id = get_current_user_id();
		$requires_approval = get_user_meta( $user_id, '_b2bsk_requires_order_approval', true );
		
		// Default to requiring approval if not set.
		return 'no' !== $requires_approval;
	}

	/**
	 * Output payment fields.
	 */
	public function payment_fields() {
		// Description.
		if ( $this->description ) {
			echo wpautop( wptexturize( $this->description ) );
		}

		// Get parent account details.
		$parent_id = b2bsk()->get_core()->get_helper()->get_top_parent_account();
		$parent_user = get_user_by( 'id', $parent_id );

		if ( $parent_user ) {
			?>
			<fieldset id="wc-<?php echo esc_attr( $this->id ); ?>-approval-form" class="wc-payment-form" style="background:transparent;">
				<div class="form-row form-row-wide">
					<p><strong><?php esc_html_e( 'Approval will be requested from:', 'b2b-sales-kit' ); ?></strong></p>
					<p><?php echo esc_html( $parent_user->display_name . ' (' . $parent_user->user_email . ')' ); ?></p>
				</div>

				<div class="form-row form-row-wide">
					<label for="<?php echo esc_attr( $this->id ); ?>_approval_notes">
						<?php esc_html_e( 'Notes for Approver (Optional)', 'b2b-sales-kit' ); ?>
					</label>
					<textarea 
						id="<?php echo esc_attr( $this->id ); ?>_approval_notes" 
						name="<?php echo esc_attr( $this->id ); ?>_approval_notes" 
						rows="3"
						placeholder="<?php esc_attr_e( 'Add any notes or justification for this order...', 'b2b-sales-kit' ); ?>"
					></textarea>
				</div>

				<div class="clear"></div>
			</fieldset>
			<?php
		}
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

		// Get approval notes.
		$approval_notes = sanitize_textarea_field( $_POST[ $this->id . '_approval_notes' ] ?? '' );

		// Get parent account ID.
		$parent_id = b2bsk()->get_core()->get_helper()->get_top_parent_account();
		
		// Save approval data to order.
		$order->update_meta_data( '_b2bsk_requires_approval', 'yes' );
		$order->update_meta_data( '_b2bsk_approval_parent_id', $parent_id );
		$order->update_meta_data( '_b2bsk_approval_notes', $approval_notes );
		$order->update_meta_data( '_b2bsk_approval_requested_date', current_time( 'mysql' ) );

		// Add order note.
		$note = __( 'Order submitted for company approval.', 'b2b-sales-kit' );
		if ( ! empty( $approval_notes ) ) {
			$note .= ' ' . sprintf( __( 'Notes: %s', 'b2b-sales-kit' ), $approval_notes );
		}
		$order->add_order_note( $note );
		
		// Set order status to pending company approval.
		$order->update_status( 'pending-company-approval', __( 'Order pending company approval.', 'b2b-sales-kit' ) );

		// Mark as B2B order.
		$order->update_meta_data( '_b2bsk_is_b2b_order', 'yes' );
		$order->update_meta_data( '_b2bsk_payment_method', 'company_approval' );

		$order->save();

		// Don't reduce stock yet - wait for approval.
		// wc_reduce_stock_levels( $order_id );

		// Remove cart.
		WC()->cart->empty_cart();

		// Note: Email notifications are now handled by the B2B Sales Kit Email Module
		// The hook below will trigger the email system automatically
		// Legacy notification disabled in favor of new system:
		// if ( 'yes' === $this->get_option( 'auto_notify' ) ) {
		// 	$this->send_approval_notification( $order_id );
		// }

		// Fire action for other plugins.
		do_action( 'b2bsk_company_approval_requested', $order_id, $order, $parent_id );

		// Return thankyou redirect.
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	/**
	 * Send approval notification to parent account.
	 *
	 * @param int $order_id Order ID.
	 */
	public function send_approval_notification( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$parent_id = $order->get_meta( '_b2bsk_approval_parent_id' );
		$parent_user = get_user_by( 'id', $parent_id );
		
		if ( ! $parent_user ) {
			return;
		}

		// Send email notification.
		$subject = sprintf( __( 'Order Approval Required - Order #%s', 'b2b-sales-kit' ), $order->get_order_number() );
		$message = $this->get_approval_email_content( $order, $parent_user );
		
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		
		wp_mail( $parent_user->user_email, $subject, $message, $headers );
		
		// Log the notification.
		$order->add_order_note( sprintf( __( 'Approval notification sent to %s (%s)', 'b2b-sales-kit' ), $parent_user->display_name, $parent_user->user_email ) );
	}

	/**
	 * Get approval email content.
	 *
	 * @param WC_Order $order       Order object.
	 * @param WP_User  $parent_user Parent user object.
	 * @return string Email content.
	 */
	private function get_approval_email_content( $order, $parent_user ) {
		$subaccount_user = get_user_by( 'id', $order->get_customer_id() );
		$approval_url = $this->get_approval_url( $order->get_id() );
		$notes = $order->get_meta( '_b2bsk_approval_notes' );

		ob_start();
		?>
		<h2><?php printf( esc_html__( 'Order Approval Required - Order #%s', 'b2b-sales-kit' ), $order->get_order_number() ); ?></h2>
		
		<p><?php printf( esc_html__( 'Hello %s,', 'b2b-sales-kit' ), esc_html( $parent_user->display_name ) ); ?></p>
		
		<p><?php esc_html_e( 'A subaccount has submitted an order that requires your approval:', 'b2b-sales-kit' ); ?></p>
		
		<table style="border-collapse: collapse; width: 100%; margin: 20px 0;">
			<tr>
				<td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;"><?php esc_html_e( 'Order Number:', 'b2b-sales-kit' ); ?></td>
				<td style="padding: 10px; border: 1px solid #ddd;">#<?php echo esc_html( $order->get_order_number() ); ?></td>
			</tr>
			<tr>
				<td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;"><?php esc_html_e( 'Subaccount:', 'b2b-sales-kit' ); ?></td>
				<td style="padding: 10px; border: 1px solid #ddd;"><?php echo esc_html( $subaccount_user ? $subaccount_user->display_name : __( 'Unknown', 'b2b-sales-kit' ) ); ?></td>
			</tr>
			<tr>
				<td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;"><?php esc_html_e( 'Order Total:', 'b2b-sales-kit' ); ?></td>
				<td style="padding: 10px; border: 1px solid #ddd;"><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></td>
			</tr>
			<tr>
				<td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;"><?php esc_html_e( 'Order Date:', 'b2b-sales-kit' ); ?></td>
				<td style="padding: 10px; border: 1px solid #ddd;"><?php echo esc_html( $order->get_date_created()->date_i18n( wc_date_format() ) ); ?></td>
			</tr>
			<?php if ( $notes ) : ?>
			<tr>
				<td style="padding: 10px; border: 1px solid #ddd; font-weight: bold;"><?php esc_html_e( 'Notes:', 'b2b-sales-kit' ); ?></td>
				<td style="padding: 10px; border: 1px solid #ddd;"><?php echo esc_html( $notes ); ?></td>
			</tr>
			<?php endif; ?>
		</table>
		
		<p><strong><?php esc_html_e( 'Order Items:', 'b2b-sales-kit' ); ?></strong></p>
		<table style="border-collapse: collapse; width: 100%; margin: 20px 0;">
			<thead>
				<tr style="background-color: #f8f8f8;">
					<th style="padding: 10px; border: 1px solid #ddd; text-align: left;"><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
					<th style="padding: 10px; border: 1px solid #ddd; text-align: center;"><?php esc_html_e( 'Quantity', 'b2b-sales-kit' ); ?></th>
					<th style="padding: 10px; border: 1px solid #ddd; text-align: right;"><?php esc_html_e( 'Total', 'b2b-sales-kit' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $order->get_items() as $item ) : ?>
				<tr>
					<td style="padding: 10px; border: 1px solid #ddd;"><?php echo esc_html( $item->get_name() ); ?></td>
					<td style="padding: 10px; border: 1px solid #ddd; text-align: center;"><?php echo esc_html( $item->get_quantity() ); ?></td>
					<td style="padding: 10px; border: 1px solid #ddd; text-align: right;"><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		
		<p><?php esc_html_e( 'To approve or reject this order, please visit:', 'b2b-sales-kit' ); ?></p>
		<p><a href="<?php echo esc_url( $approval_url ); ?>" style="background-color: #0073aa; color: white; padding: 12px 24px; text-decoration: none; border-radius: 4px; display: inline-block;"><?php esc_html_e( 'Review Order', 'b2b-sales-kit' ); ?></a></p>
		
		<p><?php esc_html_e( 'Thank you,', 'b2b-sales-kit' ); ?><br><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get approval URL.
	 *
	 * @param int $order_id Order ID.
	 * @return string Approval URL.
	 */
	private function get_approval_url( $order_id ) {
		return add_query_arg( array(
			'order_id' => $order_id,
			'action'   => 'approve',
		), wc_get_account_endpoint_url( 'pending-approvals' ) );
	}

	/**
	 * Add approval endpoint to My Account.
	 */
	public function add_approval_endpoint() {
		add_rewrite_endpoint( 'pending-approvals', EP_ROOT | EP_PAGES );
	}

	/**
	 * Add approval menu item to My Account.
	 *
	 * @param array $items Menu items.
	 * @return array Modified menu items.
	 */
	public function add_approval_menu_item( $items ) {
		// Only show to parent accounts with pending approvals.
		if ( ! b2bsk()->get_core()->get_helper()->is_subaccount() && $this->has_pending_approvals() ) {
			$items['pending-approvals'] = __( 'Pending Approvals', 'b2b-sales-kit' );
		}
		return $items;
	}

	/**
	 * Check if user has pending approvals.
	 *
	 * @return bool
	 */
	private function has_pending_approvals() {
		$args = array(
			'status'      => 'pending-company-approval',
			'meta_query'  => array(
				array(
					'key'     => '_b2bsk_approval_parent_id',
					'value'   => get_current_user_id(),
					'compare' => '=',
				),
			),
			'limit'       => 1,
			'return'      => 'ids',
		);

		$orders = wc_get_orders( $args );
		return ! empty( $orders );
	}

	/**
	 * Pending approvals content for My Account.
	 */
	public function pending_approvals_content() {
		$user_id = get_current_user_id();
		
		// Handle approval/rejection actions.
		if ( isset( $_GET['action'], $_GET['order_id'] ) && wp_verify_nonce( $_GET['nonce'] ?? '', 'b2bsk_approval' ) ) {
			$action = sanitize_text_field( $_GET['action'] );
			$order_id = absint( $_GET['order_id'] );
			
			if ( 'approve' === $action ) {
				$this->approve_order( $order_id );
			} elseif ( 'reject' === $action ) {
				$this->reject_order( $order_id );
			}
		}

		// Get pending approvals.
		$args = array(
			'status'      => 'pending-company-approval',
			'meta_query'  => array(
				array(
					'key'     => '_b2bsk_approval_parent_id',
					'value'   => $user_id,
					'compare' => '=',
				),
			),
			'limit'       => -1,
		);

		$orders = wc_get_orders( $args );

		if ( empty( $orders ) ) {
			echo '<p>' . esc_html__( 'No pending approvals.', 'b2b-sales-kit' ) . '</p>';
			return;
		}

		?>
		<h3><?php esc_html_e( 'Orders Pending Your Approval', 'b2b-sales-kit' ); ?></h3>
		
		<?php foreach ( $orders as $order ) : ?>
			<?php $this->render_approval_item( $order ); ?>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * Render approval item.
	 *
	 * @param WC_Order $order Order object.
	 */
	private function render_approval_item( $order ) {
		$subaccount_user = get_user_by( 'id', $order->get_customer_id() );
		$notes = $order->get_meta( '_b2bsk_approval_notes' );
		$approve_url = wp_nonce_url( add_query_arg( array(
			'action'   => 'approve',
			'order_id' => $order->get_id(),
		), wc_get_account_endpoint_url( 'pending-approvals' ) ), 'b2bsk_approval', 'nonce' );
		
		$reject_url = wp_nonce_url( add_query_arg( array(
			'action'   => 'reject',
			'order_id' => $order->get_id(),
		), wc_get_account_endpoint_url( 'pending-approvals' ) ), 'b2bsk_approval', 'nonce' );

		?>
		<div class="b2bsk-approval-item" style="border: 1px solid #ddd; padding: 20px; margin: 20px 0; border-radius: 4px;">
			<h4><?php printf( esc_html__( 'Order #%s', 'b2b-sales-kit' ), $order->get_order_number() ); ?></h4>
			
			<div class="order-details" style="margin: 15px 0;">
				<p><strong><?php esc_html_e( 'Subaccount:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $subaccount_user ? $subaccount_user->display_name : __( 'Unknown', 'b2b-sales-kit' ) ); ?></p>
				<p><strong><?php esc_html_e( 'Order Total:', 'b2b-sales-kit' ); ?></strong> <?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></p>
				<p><strong><?php esc_html_e( 'Order Date:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $order->get_date_created()->date_i18n( wc_date_format() ) ); ?></p>
				
				<?php if ( $notes ) : ?>
				<p><strong><?php esc_html_e( 'Notes:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $notes ); ?></p>
				<?php endif; ?>
			</div>
			
			<div class="order-items" style="margin: 15px 0;">
				<h5><?php esc_html_e( 'Order Items:', 'b2b-sales-kit' ); ?></h5>
				<ul>
					<?php foreach ( $order->get_items() as $item ) : ?>
					<li><?php echo esc_html( $item->get_name() ) . ' × ' . esc_html( $item->get_quantity() ) . ' = ' . wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
			
			<div class="approval-actions" style="margin-top: 20px;">
				<a href="<?php echo esc_url( $approve_url ); ?>" class="button" style="background-color: #46b450; color: white; margin-right: 10px;" onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to approve this order?', 'b2b-sales-kit' ); ?>');"><?php esc_html_e( 'Approve Order', 'b2b-sales-kit' ); ?></a>
				<a href="<?php echo esc_url( $reject_url ); ?>" class="button" style="background-color: #dc3232; color: white;" onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to reject this order?', 'b2b-sales-kit' ); ?>');"><?php esc_html_e( 'Reject Order', 'b2b-sales-kit' ); ?></a>
				<a href="<?php echo esc_url( $order->get_view_order_url() ); ?>" class="button" style="margin-left: 10px;"><?php esc_html_e( 'View Details', 'b2b-sales-kit' ); ?></a>
			</div>
		</div>
		<?php
	}

	/**
	 * Approve an order.
	 *
	 * @param int $order_id Order ID.
	 */
	private function approve_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Verify user can approve this order.
		$parent_id = $order->get_meta( '_b2bsk_approval_parent_id' );
		if ( (int) $parent_id !== get_current_user_id() ) {
			return;
		}

		// Update order status.
		$order->update_status( 'processing', __( 'Order approved by parent account.', 'b2b-sales-kit' ) );
		$order->update_meta_data( '_b2bsk_approval_status', 'approved' );
		$order->update_meta_data( '_b2bsk_approval_date', current_time( 'mysql' ) );
		$order->save();

		// Reduce stock levels.
		wc_reduce_stock_levels( $order_id );

		// Send approval notification.
		do_action( 'b2bsk_order_approved', $order_id, $order );

		wc_add_notice( __( 'Order approved successfully.', 'b2b-sales-kit' ), 'success' );
	}

	/**
	 * Reject an order.
	 *
	 * @param int $order_id Order ID.
	 */
	private function reject_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Verify user can reject this order.
		$parent_id = $order->get_meta( '_b2bsk_approval_parent_id' );
		if ( (int) $parent_id !== get_current_user_id() ) {
			return;
		}

		// Update order status.
		$order->update_status( 'cancelled', __( 'Order rejected by parent account.', 'b2b-sales-kit' ) );
		$order->update_meta_data( '_b2bsk_approval_status', 'rejected' );
		$order->update_meta_data( '_b2bsk_approval_date', current_time( 'mysql' ) );
		$order->save();

		// Send rejection notification.
		do_action( 'b2bsk_order_rejected', $order_id, $order );

		wc_add_notice( __( 'Order rejected successfully.', 'b2b-sales-kit' ), 'success' );
	}

	/**
	 * Handle AJAX order approval.
	 */
	public function handle_order_approval() {
		// Verify nonce and capabilities.
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_approval' ) || ! is_user_logged_in() ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		$order_id = absint( $_POST['order_id'] ?? 0 );
		$this->approve_order( $order_id );

		wp_send_json_success( array(
			'message' => __( 'Order approved successfully.', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * Handle AJAX order rejection.
	 */
	public function handle_order_rejection() {
		// Verify nonce and capabilities.
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_approval' ) || ! is_user_logged_in() ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		$order_id = absint( $_POST['order_id'] ?? 0 );
		$this->reject_order( $order_id );

		wp_send_json_success( array(
			'message' => __( 'Order rejected successfully.', 'b2b-sales-kit' ),
		) );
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
			$parent_id = $order->get_meta( '_b2bsk_approval_parent_id' );
			$parent_user = get_user_by( 'id', $parent_id );
			
			if ( $parent_user ) {
				echo '<p><strong>' . esc_html__( 'Approval requested from:', 'b2b-sales-kit' ) . '</strong> ' . esc_html( $parent_user->display_name ) . '</p>';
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
		}
	}

	/**
	 * Display approval status on order details page.
	 *
	 * @param WC_Order $order Order object.
	 */
	public function display_approval_status( $order ) {
		if ( $this->id === $order->get_payment_method() ) {
			$status = $order->get_meta( '_b2bsk_approval_status' );
			$parent_id = $order->get_meta( '_b2bsk_approval_parent_id' );
			$parent_user = get_user_by( 'id', $parent_id );
			
			echo '<h2>' . esc_html__( 'Approval Status', 'b2b-sales-kit' ) . '</h2>';
			echo '<table class="woocommerce-table">';
			
			if ( $parent_user ) {
				echo '<tr><th>' . esc_html__( 'Approver:', 'b2b-sales-kit' ) . '</th><td>' . esc_html( $parent_user->display_name ) . '</td></tr>';
			}
			
			echo '<tr><th>' . esc_html__( 'Status:', 'b2b-sales-kit' ) . '</th><td>';
			switch ( $status ) {
				case 'approved':
					echo '<span style="color: #46b450;">' . esc_html__( 'Approved', 'b2b-sales-kit' ) . '</span>';
					break;
				case 'rejected':
					echo '<span style="color: #dc3232;">' . esc_html__( 'Rejected', 'b2b-sales-kit' ) . '</span>';
					break;
				default:
					echo '<span style="color: #ffb900;">' . esc_html__( 'Pending Approval', 'b2b-sales-kit' ) . '</span>';
					break;
			}
			echo '</td></tr>';
			
			echo '</table>';
		}
	}

	/**
	 * Display approval details in admin order page.
	 *
	 * @param WC_Order $order Order object.
	 */
	public function display_approval_details_admin( $order ) {
		if ( $this->id === $order->get_payment_method() ) {
			$status = $order->get_meta( '_b2bsk_approval_status' );
			$parent_id = $order->get_meta( '_b2bsk_approval_parent_id' );
			$parent_user = get_user_by( 'id', $parent_id );
			$notes = $order->get_meta( '_b2bsk_approval_notes' );
			
			echo '<div class="order_data_column">';
			echo '<h3>' . esc_html__( 'Company Approval Details', 'b2b-sales-kit' ) . '</h3>';
			
			if ( $parent_user ) {
				echo '<p><strong>' . esc_html__( 'Approver:', 'b2b-sales-kit' ) . '</strong><br>' . esc_html( $parent_user->display_name ) . '</p>';
			}
			
			echo '<p><strong>' . esc_html__( 'Status:', 'b2b-sales-kit' ) . '</strong><br>';
			switch ( $status ) {
				case 'approved':
					echo '<span style="color: #46b450;">' . esc_html__( 'Approved', 'b2b-sales-kit' ) . '</span>';
					break;
				case 'rejected':
					echo '<span style="color: #dc3232;">' . esc_html__( 'Rejected', 'b2b-sales-kit' ) . '</span>';
					break;
				default:
					echo '<span style="color: #ffb900;">' . esc_html__( 'Pending Approval', 'b2b-sales-kit' ) . '</span>';
					break;
			}
			echo '</p>';
			
			if ( $notes ) {
				echo '<p><strong>' . esc_html__( 'Notes:', 'b2b-sales-kit' ) . '</strong><br>' . esc_html( $notes ) . '</p>';
			}
			
			echo '</div>';
		}
	}
}
<?php
/**
 * Email Admin Interface
 *
 * Handles admin interface for email settings and management.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Emails/Admin
 */

namespace B2BSalesKit\Modules\Emails\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email Admin class.
 */
class Email_Admin {

	/**
	 * Initialize the admin interface.
	 */
	public function init() {
		$this->init_hooks();
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Note: Menu registration removed - email settings now integrated into main settings page
		
		// Enqueue admin styles and scripts.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		
		// Add admin notices for email settings.
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		
		// Handle email test functionality.
		add_action( 'wp_ajax_b2b_sales_kit_test_email', array( $this, 'handle_test_email' ) );
	}

	/**
	 * Add admin menu for email settings.
	 * Note: Deprecated - email settings now integrated into main settings page.
	 */
	public function add_admin_menu() {
		// This method is no longer used as email settings are integrated into the main settings page
	}

	/**
	 * Render the email settings page.
	 */
	public function render_settings_page() {
		?>
		<div class="wrap b2bsk-email-settings">
			<h1><?php esc_html_e( 'B2B Sales Kit Email Settings', 'b2b-sales-kit' ); ?></h1>
			
			<div class="b2bsk-email-info">
				<p><?php esc_html_e( 'B2B Sales Kit email notifications are integrated with WooCommerce. You can manage individual email settings in:', 'b2b-sales-kit' ); ?></p>
				<p>
					<strong>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=email' ) ); ?>">
							<?php esc_html_e( 'WooCommerce > Settings > Emails', 'b2b-sales-kit' ); ?>
						</a>
					</strong>
				</p>
			</div>

			<div class="b2bsk-email-list">
				<h2><?php esc_html_e( 'Available B2B Email Types', 'b2b-sales-kit' ); ?></h2>
				
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Email Type', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Description', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php $this->render_email_rows(); ?>
					</tbody>
				</table>
			</div>

			<div class="b2bsk-email-test">
				<h2><?php esc_html_e( 'Test Email Functionality', 'b2b-sales-kit' ); ?></h2>
				<p><?php esc_html_e( 'Send a test email to verify your email configuration is working properly.', 'b2b-sales-kit' ); ?></p>
				
				<form id="b2bsk-test-email-form">
					<table class="form-table">
						<tr>
							<th scope="row">
								<label for="test_email_address"><?php esc_html_e( 'Test Email Address', 'b2b-sales-kit' ); ?></label>
							</th>
							<td>
								<input type="email" id="test_email_address" name="test_email_address" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" class="regular-text" required />
								<p class="description"><?php esc_html_e( 'Enter the email address to send the test email to.', 'b2b-sales-kit' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="test_email_type"><?php esc_html_e( 'Email Type to Test', 'b2b-sales-kit' ); ?></label>
							</th>
							<td>
								<select id="test_email_type" name="test_email_type">
									<option value="account_approved"><?php esc_html_e( 'Account Approved (Customer)', 'b2b-sales-kit' ); ?></option>
									<option value="new_customer_approval"><?php esc_html_e( 'New Customer Requires Approval (Admin)', 'b2b-sales-kit' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Choose which email type to test.', 'b2b-sales-kit' ); ?></p>
							</td>
						</tr>
					</table>
					
					<?php wp_nonce_field( 'b2bsk_test_email', 'test_email_nonce' ); ?>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Send Test Email', 'b2b-sales-kit' ); ?></button>
					<span class="spinner" id="test-email-spinner"></span>
				</form>
				
				<div id="test-email-result" style="margin-top: 15px;"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render email rows in the settings table.
	 */
	private function render_email_rows() {
		$emails = array(
			'b2bsk_new_customer_requires_approval_admin' => array(
				'title' => __( 'New Customer Requires Approval (Admin)', 'b2b-sales-kit' ),
				'description' => __( 'Sent to admin when a B2B customer registers and requires approval.', 'b2b-sales-kit' ),
			),
			'b2bsk_account_approved_customer' => array(
				'title' => __( 'Account Approved (Customer)', 'b2b-sales-kit' ),
				'description' => __( 'Sent to customer when their B2B account is approved.', 'b2b-sales-kit' ),
			),
			'b2bsk_account_rejected_customer' => array(
				'title' => __( 'Account Rejected (Customer)', 'b2b-sales-kit' ),
				'description' => __( 'Sent to customer when their B2B account is rejected.', 'b2b-sales-kit' ),
			),
			'b2bsk_new_quote_request_admin' => array(
				'title' => __( 'New Quote Request (Admin)', 'b2b-sales-kit' ),
				'description' => __( 'Sent to admin when a customer submits a quote request.', 'b2b-sales-kit' ),
			),
			'b2bsk_quote_request_received_customer' => array(
				'title' => __( 'Quote Request Received (Customer)', 'b2b-sales-kit' ),
				'description' => __( 'Sent to customer when quote request is received.', 'b2b-sales-kit' ),
			),
			'b2bsk_new_offer_customer' => array(
				'title' => __( 'New Special Offer (Customer)', 'b2b-sales-kit' ),
				'description' => __( 'Sent to customer when a new special offer is available.', 'b2b-sales-kit' ),
			),
			'b2bsk_subaccount_order_pending_approval_parent' => array(
				'title' => __( 'Subaccount Order Pending (Parent)', 'b2b-sales-kit' ),
				'description' => __( 'Sent to parent account when subaccount places order requiring approval.', 'b2b-sales-kit' ),
			),
			'b2bsk_subaccount_order_approved_subaccount' => array(
				'title' => __( 'Subaccount Order Approved (Subaccount)', 'b2b-sales-kit' ),
				'description' => __( 'Sent to subaccount when their order is approved.', 'b2b-sales-kit' ),
			),
			'b2bsk_subaccount_order_rejected_subaccount' => array(
				'title' => __( 'Subaccount Order Rejected (Subaccount)', 'b2b-sales-kit' ),
				'description' => __( 'Sent to subaccount when their order is rejected.', 'b2b-sales-kit' ),
			),
		);

		$wc_emails = WC()->mailer()->get_emails();

		foreach ( $emails as $email_id => $email_data ) {
			$email_enabled = isset( $wc_emails[ $email_id ] ) && $wc_emails[ $email_id ]->is_enabled();
			$status_class = $email_enabled ? 'enabled' : 'disabled';
			$status_text = $email_enabled ? __( 'Enabled', 'b2b-sales-kit' ) : __( 'Disabled', 'b2b-sales-kit' );
			
			echo '<tr>';
			echo '<td><strong>' . esc_html( $email_data['title'] ) . '</strong></td>';
			echo '<td>' . esc_html( $email_data['description'] ) . '</td>';
			echo '<td><span class="status-' . esc_attr( $status_class ) . '">' . esc_html( $status_text ) . '</span></td>';
			echo '<td>';
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=email&section=' . esc_attr( strtolower( str_replace( 'B2BSK_Email_', '', $email_id ) ) ) ) ) . '" class="button button-small">' . esc_html__( 'Configure', 'b2b-sales-kit' ) . '</a>';
			echo '</td>';
			echo '</tr>';
		}
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		// Check if we're on the B2B Sales Kit settings page with emails tab
		if ( 'b2b-sales-kit_page_b2b-sales-kit-settings' !== $hook || ( $_GET['tab'] ?? '' ) !== 'emails' ) {
			return;
		}

		wp_enqueue_style(
			'b2bsk-email-admin',
			plugin_dir_url( __FILE__ ) . 'assets/email-admin.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		wp_enqueue_script(
			'b2bsk-email-admin',
			plugin_dir_url( __FILE__ ) . 'assets/email-admin.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_localize_script(
			'b2bsk-email-admin',
			'b2bskEmailAdmin',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'b2bsk_email_admin' ),
				'strings' => array(
					'sending' => __( 'Sending test email...', 'b2b-sales-kit' ),
					'success' => __( 'Test email sent successfully!', 'b2b-sales-kit' ),
					'error' => __( 'Failed to send test email. Please check your email settings.', 'b2b-sales-kit' ),
				),
			)
		);
	}

	/**
	 * Handle test email AJAX request.
	 */
	public function handle_test_email() {
		// Verify nonce.
		if ( ! wp_verify_nonce( $_POST['test_email_nonce'] ?? '', 'b2bsk_test_email' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check user capabilities.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'You do not have permission to perform this action.', 'b2b-sales-kit' ) );
		}

		$email_address = sanitize_email( $_POST['test_email_address'] ?? '' );
		$email_type = sanitize_text_field( $_POST['test_email_type'] ?? '' );

		if ( empty( $email_address ) || ! is_email( $email_address ) ) {
			wp_send_json_error( __( 'Invalid email address.', 'b2b-sales-kit' ) );
		}

		// Send test email based on type.
		$result = $this->send_test_email( $email_address, $email_type );

		if ( $result ) {
			wp_send_json_success( __( 'Test email sent successfully!', 'b2b-sales-kit' ) );
		} else {
			wp_send_json_error( __( 'Failed to send test email.', 'b2b-sales-kit' ) );
		}
	}

	/**
	 * Send a test email.
	 *
	 * @param string $email_address Email address to send to.
	 * @param string $email_type Type of email to send.
	 * @return bool Whether the email was sent successfully.
	 */
	private function send_test_email( $email_address, $email_type ) {
		$subject = '[B2B Sales Kit Test] ';
		$message = __( 'This is a test email from B2B Sales Kit email system.', 'b2b-sales-kit' ) . "\n\n";
		
		switch ( $email_type ) {
			case 'account_approved':
				$subject .= __( 'Account Approved Test', 'b2b-sales-kit' );
				$message .= __( 'This test simulates the "Account Approved" email that customers receive when their B2B account is approved.', 'b2b-sales-kit' );
				break;
				
			case 'new_customer_approval':
				$subject .= __( 'New Customer Approval Test', 'b2b-sales-kit' );
				$message .= __( 'This test simulates the "New Customer Requires Approval" email that admins receive when a new B2B customer registers.', 'b2b-sales-kit' );
				break;
				
			default:
				$subject .= __( 'Email System Test', 'b2b-sales-kit' );
				$message .= __( 'This is a general test of the B2B Sales Kit email system.', 'b2b-sales-kit' );
				break;
		}
		
		$message .= "\n\n" . sprintf( __( 'Sent from: %s', 'b2b-sales-kit' ), get_bloginfo( 'name' ) );
		$message .= "\n" . sprintf( __( 'Date: %s', 'b2b-sales-kit' ), date_i18n( wc_date_format() . ' ' . wc_time_format() ) );

		return wp_mail( $email_address, $subject, $message );
	}

	/**
	 * Display admin notices.
	 */
	public function admin_notices() {
		$screen = get_current_screen();
		
		// Show notices on B2B Sales Kit settings page with emails tab
		if ( 'b2b-sales-kit_page_b2b-sales-kit-settings' !== $screen->id || ( $_GET['tab'] ?? '' ) !== 'emails' ) {
			return;
		}

		// Check if WooCommerce emails are properly configured.
		if ( ! get_option( 'woocommerce_email_from_address' ) ) {
			?>
			<div class="notice notice-warning">
				<p>
					<?php esc_html_e( 'WooCommerce email "From" address is not configured. B2B emails may not work properly.', 'b2b-sales-kit' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=email' ) ); ?>">
						<?php esc_html_e( 'Configure WooCommerce email settings', 'b2b-sales-kit' ); ?>
					</a>
				</p>
			</div>
			<?php
		}
	}
}
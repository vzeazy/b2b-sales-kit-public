<?php
/**
 * Guest to Account Conversion Tweak
 *
 * Provides tools to convert guest checkout users into registered B2B accounts.
 * Adds an easy conversion option during and after guest checkout.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks/Conversion
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Conversion;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guest to Account Conversion Class
 *
 * Implements functionality to convert guest users to registered B2B accounts.
 * This tweak adds conversion opportunities throughout the checkout process.
 *
 * @since 1.0.0
 */
class Guest_To_Account extends B2BSK_Tweak_Abstract {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();
		
		$this->id          = 'guest_to_account';
		$this->name        = __( 'Guest to Account Conversion', 'b2b-sales-kit' );
		$this->description = __( 'Provide tools to convert guest checkout users into registered B2B accounts with an easy conversion process.', 'b2b-sales-kit' );
		$this->category    = 'conversion';
	}

	/**
	 * Check if this tweak is available.
	 *
	 * @since 1.0.0
	 * @return bool Whether the tweak is available.
	 */
	public function is_available() {
		// Requires WooCommerce to be active
		return $this->is_woocommerce_available( '3.0.0' );
	}

	/**
	 * Initialize the tweak functionality.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// Add conversion notice on order confirmation
		add_action( 'woocommerce_thankyou', array( $this, 'add_conversion_notice' ), 5 );
		
		// Add conversion option in checkout
		add_action( 'woocommerce_after_checkout_billing_form', array( $this, 'add_checkout_conversion_option' ) );
		
		// Process checkout conversion option
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'process_checkout_conversion' ) );
		
		// Handle conversion AJAX request
		add_action( 'wp_ajax_b2bsk_convert_guest_to_account', array( $this, 'handle_guest_conversion' ) );
		add_action( 'wp_ajax_nopriv_b2bsk_convert_guest_to_account', array( $this, 'handle_guest_conversion' ) );
		
		// Add conversion scripts
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
		
		// Add email notification option
		if ( $this->get_setting( 'send_welcome_email', 'yes' ) === 'yes' ) {
			add_action( 'b2bsk_guest_converted_to_account', array( $this, 'send_welcome_email' ), 10, 2 );
		}
	}

	/**
	 * Get available B2B groups for dropdown selection.
	 *
	 * @since 1.0.0
	 * @return array Group options for select field.
	 */
	private function get_b2b_group_options() {
		$groups = get_posts( array(
			'post_type'   => 'b2bsk_group',
			'post_status' => 'publish',
			'numberposts' => -1,
			'orderby'     => 'post_title',
			'order'       => 'ASC',
		) );
		
		$options = array( '' => __( 'Select a group...', 'b2b-sales-kit' ) );
		
		foreach ( $groups as $group ) {
			$options[ $group->ID ] = $group->post_title;
		}
		
		return $options;
	}

	/**
	 * Validate if a group ID corresponds to a valid B2B group.
	 *
	 * @since 1.0.0
	 * @param int $group_id The group ID to validate.
	 * @return bool Whether the group ID is valid.
	 */
	private function is_valid_b2b_group( $group_id ) {
		$group = get_post( $group_id );
		return $group && $group->post_type === 'b2bsk_group' && $group->post_status === 'publish';
	}

	/**
	 * Get settings for this tweak.
	 *
	 * @since 1.0.0
	 * @return array Settings configuration.
	 */
	public function get_settings() {
		return array(
			'conversion_prompt' => array(
				'type'        => 'select',
				'label'       => __( 'When to Show Conversion Prompt', 'b2b-sales-kit' ),
				'description' => __( 'Choose when to display the guest-to-account conversion prompt.', 'b2b-sales-kit' ),
				'default'     => 'thankyou',
				'options'     => array(
					'checkout'     => __( 'During Checkout Only', 'b2b-sales-kit' ),
					'thankyou'     => __( 'After Order Only', 'b2b-sales-kit' ),
					'both'         => __( 'Both Checkout and After Order', 'b2b-sales-kit' ),
				),
			),
			'auto_login_after_conversion' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Auto-login After Conversion', 'b2b-sales-kit' ),
				'description' => __( 'Automatically log in users after successful account conversion.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'conversion_prompt_text' => array(
				'type'        => 'textarea',
				'label'       => __( 'Conversion Prompt Text', 'b2b-sales-kit' ),
				'description' => __( 'Customize the text displayed in the conversion prompt.', 'b2b-sales-kit' ),
				'default'     => __( 'Would you like to create an account for faster future orders and exclusive B2B benefits?', 'b2b-sales-kit' ),
			),
			'auto_assign_group' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Auto-assign to B2B Group', 'b2b-sales-kit' ),
				'description' => __( 'Automatically assign converted users to a default B2B group.', 'b2b-sales-kit' ),
				'default'     => 'no',
			),
			'default_group_id' => array(
				'type'        => 'select',
				'label'       => __( 'Default B2B Group', 'b2b-sales-kit' ),
				'description' => __( 'The B2B group to assign converted users to (requires auto-assign to be enabled).', 'b2b-sales-kit' ),
				'default'     => '',
				'options'     => $this->get_b2b_group_options(),
			),
			'send_welcome_email' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Send Welcome Email', 'b2b-sales-kit' ),
				'description' => __( 'Send a welcome email to users who convert from guest to registered account.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'conversion_incentive' => array(
				'type'        => 'textarea',
				'label'       => __( 'Conversion Incentive Text', 'b2b-sales-kit' ),
				'description' => __( 'Optional text to display as an incentive for creating an account (e.g., "Get 10% off your next order").', 'b2b-sales-kit' ),
				'default'     => '',
			),
		);
	}

	/**
	 * Add conversion notice on order confirmation page.
	 *
	 * @since 1.0.0
	 * @param int $order_id The order ID.
	 */
	public function add_conversion_notice( $order_id ) {
		$prompt_setting = $this->get_setting( 'conversion_prompt', 'thankyou' );
		
		if ( ! in_array( $prompt_setting, array( 'thankyou', 'both' ), true ) ) {
			return;
		}

		// Only show to guests
		if ( is_user_logged_in() ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Check if order is from guest user (no user ID)
		if ( $order->get_user_id() > 0 ) {
			return;
		}

		$email = $order->get_billing_email();
		if ( empty( $email ) || email_exists( $email ) ) {
			return;
		}

		// Check if already converted
		if ( get_post_meta( $order_id, '_b2bsk_converted_to_account', true ) ) {
			return;
		}

		$this->render_conversion_notice( $email, $order_id, $order->get_order_key() );
	}

	/**
	 * Add conversion option during checkout.
	 *
	 * @since 1.0.0
	 * @param object $checkout The checkout object.
	 */
	public function add_checkout_conversion_option( $checkout ) {
		$prompt_setting = $this->get_setting( 'conversion_prompt', 'both' );
		
		if ( ! in_array( $prompt_setting, array( 'checkout', 'both' ), true ) ) {
			return;
		}

		// Only show to guests
		if ( is_user_logged_in() ) {
			return;
		}

		?>
		<div class="b2bsk-checkout-conversion">
			<label class="b2bsk-conversion-checkbox">
				<input type="checkbox" name="b2bsk_create_account" value="yes" />
				<?php esc_html_e( 'Create an account for faster future checkouts and exclusive B2B benefits', 'b2b-sales-kit' ); ?>
			</label>
			
			<?php $incentive = $this->get_setting( 'conversion_incentive', '' ); ?>
			<?php if ( ! empty( $incentive ) ) : ?>
				<p class="b2bsk-conversion-incentive">
					<?php echo esc_html( $incentive ); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render conversion notice.
	 *
	 * @since 1.0.0
	 * @param string $email The email address.
	 * @param int    $order_id The order ID.
	 * @param string $order_key The order key.
	 */
	private function render_conversion_notice( $email, $order_id, $order_key ) {
		$incentive = $this->get_setting( 'conversion_incentive', '' );
		$prompt_text = $this->get_setting( 'conversion_prompt_text', 
			__( 'Would you like to create an account for faster future orders and exclusive B2B benefits?', 'b2b-sales-kit' )
		);
		?>
		<div class="b2bsk-conversion-notice">
			<h3>
				<?php esc_html_e( 'Want to track this order and save time on future purchases?', 'b2b-sales-kit' ); ?>
			</h3>
			<p>
				<?php echo esc_html( $prompt_text ); ?>
			</p>
			
			<?php if ( ! empty( $incentive ) ) : ?>
				<p class="b2bsk-conversion-incentive">
					<?php echo esc_html( $incentive ); ?>
				</p>
			<?php endif; ?>
			
			<button type="button" class="button" id="b2bsk-convert-account" data-email="<?php echo esc_attr( $email ); ?>" data-order="<?php echo esc_attr( $order_id ); ?>" data-order-key="<?php echo esc_attr( $order_key ); ?>">
				<?php esc_html_e( 'Create Account & Link This Order', 'b2b-sales-kit' ); ?>
			</button>
			<button type="button" class="button" id="b2bsk-dismiss-conversion">
				<?php esc_html_e( 'No Thanks', 'b2b-sales-kit' ); ?>
			</button>
			
			<div id="b2bsk-conversion-status" style="display: none;"></div>
		</div>
		<?php
	}

	/**
	 * Process checkout conversion option.
	 *
	 * @since 1.0.0
	 * @param int $order_id The order ID.
	 */
	public function process_checkout_conversion( $order_id ) {
		// Only process if guest wants to convert and is not logged in
		if ( is_user_logged_in() || empty( $_POST['b2bsk_convert_after_checkout'] ) ) {
			return;
		}
		
		// Additional nonce verification for checkout conversion
		if ( ! wp_verify_nonce( $_POST['woocommerce-process-checkout-nonce'] ?? '', 'woocommerce-process_checkout' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$email = $order->get_billing_email();
		if ( empty( $email ) || email_exists( $email ) ) {
			return;
		}

		// Auto-convert the account
		$this->create_account_from_order( $order );
	}

	/**
	 * Create account from order data.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 * @return int|false User ID on success, false on failure.
	 */
	private function create_account_from_order( $order ) {
		$email = $order->get_billing_email();
		$password = wp_generate_password( 12, false );

		// Create user account using WooCommerce's function
		$user_id = wc_create_new_customer( $email, '', $password );

		if ( is_wp_error( $user_id ) ) {
			$this->log( 'Failed to create user account during checkout: ' . $user_id->get_error_message(), 'error' );
			return false;
		}

		// Update user profile with order data
		$this->copy_order_data_to_user( $order, $user_id );

		// Mark as B2B user
		update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );
		update_user_meta( $user_id, '_b2bsk_account_approved', 'yes' );

		// Auto-assign to group if enabled
		if ( $this->get_setting( 'auto_assign_group', 'no' ) === 'yes' ) {
			$group_id = absint( $this->get_setting( 'default_group_id', '' ) );
			if ( $group_id > 0 && $this->is_valid_b2b_group( $group_id ) ) {
				update_user_meta( $user_id, '_b2bsk_group_id', $group_id );
				$this->log( 'Assigned user ' . $user_id . ' to group ' . $group_id );
			}
		}

		// Link order to the new account
		$order->set_customer_id( $user_id );
		$order->save();

		// Mark order as converted
		update_post_meta( $order->get_id(), '_b2bsk_converted_to_account', 'yes' );
		update_post_meta( $order->get_id(), '_b2bsk_conversion_date', current_time( 'mysql' ) );

		// Auto-login if enabled
		if ( $this->get_setting( 'auto_login_after_conversion', 'yes' ) === 'yes' ) {
			wc_set_customer_auth_cookie( $user_id );
		}

		// Trigger action for other plugins/tweaks
		do_action( 'b2bsk_guest_converted_to_account', $user_id, $order );

		$this->log( 'Successfully auto-converted guest order #' . $order->get_order_number() . ' to account for user ' . $user_id );

		return $user_id;
	}

	/**
	 * Handle guest to account conversion via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function handle_guest_conversion() {
		// Verify nonce
		if ( ! $this->verify_nonce( $_POST['nonce'] ?? '', 'b2bsk_guest_conversion' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		$email = sanitize_email( $_POST['email'] ?? '' );
		$order_id = absint( $_POST['order_id'] ?? 0 );
		$order_key = sanitize_text_field( $_POST['order_key'] ?? '' );

		if ( empty( $email ) || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email address.', 'b2b-sales-kit' ) ) );
		}

		// Validate order
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Invalid order.', 'b2b-sales-kit' ) ) );
		}

		// Ensure requester can prove possession of the order key.
		if ( empty( $order_key ) || ! hash_equals( (string) $order->get_order_key(), (string) $order_key ) ) {
			wp_send_json_error( array( 'message' => __( 'Order verification failed.', 'b2b-sales-kit' ) ) );
		}

		// Check if user already exists
		if ( email_exists( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'An account with this email already exists.', 'b2b-sales-kit' ) ) );
		}

		// Check if order is from guest (no user ID)
		if ( $order->get_user_id() > 0 ) {
			wp_send_json_error( array( 'message' => __( 'Order is already linked to an account.', 'b2b-sales-kit' ) ) );
		}

		// Verify email matches order
		if ( $order->get_billing_email() !== $email ) {
			wp_send_json_error( array( 'message' => __( 'Email does not match the order.', 'b2b-sales-kit' ) ) );
		}

		// Prevent duplicate conversions
		if ( get_post_meta( $order_id, '_b2bsk_converted_to_account', true ) ) {
			wp_send_json_error( array( 'message' => __( 'This order has already been converted.', 'b2b-sales-kit' ) ) );
		}

		// Generate password
		$password = wp_generate_password( 12, false );

		// Create user account using WooCommerce's function
		$user_id = wc_create_new_customer( $email, '', $password );

		if ( is_wp_error( $user_id ) ) {
			$this->log( 'Failed to create user account: ' . $user_id->get_error_message(), 'error' );
			wp_send_json_error( array( 'message' => __( 'Failed to create account. Please try again.', 'b2b-sales-kit' ) ) );
		}

		// Update user profile with order data
		$this->copy_order_data_to_user( $order, $user_id );

		// Mark as B2B user
		update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );
		update_user_meta( $user_id, '_b2bsk_account_approved', 'yes' );

		// Auto-assign to group if enabled
		if ( $this->get_setting( 'auto_assign_group', 'no' ) === 'yes' ) {
			$group_id = absint( $this->get_setting( 'default_group_id', '' ) );
			if ( $group_id > 0 && $this->is_valid_b2b_group( $group_id ) ) {
				update_user_meta( $user_id, '_b2bsk_group_id', $group_id );
				$this->log( 'Assigned user ' . $user_id . ' to group ' . $group_id );
			}
		}

		// Link order to the new account using HPOS-compatible method
		$order->set_customer_id( $user_id );
		$order->save();

		// Mark order as converted
		update_post_meta( $order_id, '_b2bsk_converted_to_account', 'yes' );
		update_post_meta( $order_id, '_b2bsk_conversion_date', current_time( 'mysql' ) );

		// Auto-login if enabled
		if ( $this->get_setting( 'auto_login_after_conversion', 'yes' ) === 'yes' ) {
			wc_set_customer_auth_cookie( $user_id );
			$message = __( 'Account created successfully! You are now logged in.', 'b2b-sales-kit' );
			$redirect_url = wc_get_account_endpoint_url( 'orders' );
		} else {
			$message = sprintf(
				/* translators: %s: email address */
				__( 'Account created successfully! Login details have been sent to %s.', 'b2b-sales-kit' ),
				$email
			);
			$redirect_url = '';
		}

		// Trigger action for other plugins/tweaks
		do_action( 'b2bsk_guest_converted_to_account', $user_id, $order );

		$this->log( 'Successfully converted guest order #' . $order->get_order_number() . ' to account for user ' . $user_id );

		wp_send_json_success( array(
			'message'      => $message,
			'user_id'      => $user_id,
			'redirect_url' => $redirect_url,
		) );
	}

	/**
	 * Enqueue frontend scripts for conversion functionality.
	 *
	 * @since 1.0.0
	 */
	public function enqueue_frontend_scripts() {
		if ( ! is_wc_endpoint_url( 'order-received' ) && ! is_checkout() ) {
			return;
		}

		// Enqueue CSS for conversion styling
		wp_enqueue_style(
			'b2bsk-public',
			B2B_SALES_KIT_URL . 'assets/css/public.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		wp_enqueue_script(
			'b2bsk-guest-conversion',
			B2B_SALES_KIT_URL . 'includes/modules/tweaks/assets/js/guest-conversion.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_localize_script(
			'b2bsk-guest-conversion',
			'b2bsk_guest_conversion',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_guest_conversion' ),
				'strings'  => array(
					'creating'        => __( 'Creating account...', 'b2b-sales-kit' ),
					'create_account'  => __( 'Create Account & Link This Order', 'b2b-sales-kit' ),
					'success'         => __( 'Account created successfully!', 'b2b-sales-kit' ),
					'error'           => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
				),
			)
		);
	}

	/**
	 * Copy order data to user meta for future orders.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 * @param int      $user_id The user ID.
	 */
	private function copy_order_data_to_user( $order, $user_id ) {
		// Update user profile with billing information
		wp_update_user( array(
			'ID'         => $user_id,
			'first_name' => $order->get_billing_first_name(),
			'last_name'  => $order->get_billing_last_name(),
		) );

		// Copy billing address to user meta
		update_user_meta( $user_id, 'billing_first_name', $order->get_billing_first_name() );
		update_user_meta( $user_id, 'billing_last_name', $order->get_billing_last_name() );
		update_user_meta( $user_id, 'billing_company', $order->get_billing_company() );
		update_user_meta( $user_id, 'billing_address_1', $order->get_billing_address_1() );
		update_user_meta( $user_id, 'billing_address_2', $order->get_billing_address_2() );
		update_user_meta( $user_id, 'billing_city', $order->get_billing_city() );
		update_user_meta( $user_id, 'billing_postcode', $order->get_billing_postcode() );
		update_user_meta( $user_id, 'billing_country', $order->get_billing_country() );
		update_user_meta( $user_id, 'billing_state', $order->get_billing_state() );
		update_user_meta( $user_id, 'billing_phone', $order->get_billing_phone() );
		update_user_meta( $user_id, 'billing_email', $order->get_billing_email() );

		// Copy shipping address to user meta if available
		if ( $order->get_shipping_first_name() ) {
			update_user_meta( $user_id, 'shipping_first_name', $order->get_shipping_first_name() );
			update_user_meta( $user_id, 'shipping_last_name', $order->get_shipping_last_name() );
			update_user_meta( $user_id, 'shipping_company', $order->get_shipping_company() );
			update_user_meta( $user_id, 'shipping_address_1', $order->get_shipping_address_1() );
			update_user_meta( $user_id, 'shipping_address_2', $order->get_shipping_address_2() );
			update_user_meta( $user_id, 'shipping_city', $order->get_shipping_city() );
			update_user_meta( $user_id, 'shipping_postcode', $order->get_shipping_postcode() );
			update_user_meta( $user_id, 'shipping_country', $order->get_shipping_country() );
			update_user_meta( $user_id, 'shipping_state', $order->get_shipping_state() );
		}

		$this->log( 'Copied order data to user meta for user ' . $user_id );
	}

	/**
	 * Send welcome email to converted user.
	 *
	 * @since 1.0.0
	 * @param int    $user_id The user ID.
	 * @param object $order The order object.
	 */
	public function send_welcome_email( $user_id, $order ) {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user ) {
			return;
		}

		// Use WooCommerce's customer new account email
		WC()->mailer()->customer_new_account( $user_id, '', true );
		
		$this->log( sprintf( 'Welcome email sent to converted user: %s (ID: %d)', $user->user_email, $user_id ) );
	}
}

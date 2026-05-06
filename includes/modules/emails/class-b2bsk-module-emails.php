<?php
/**
 * Email Notifications Module
 *
 * Handles B2B-specific email notifications by integrating with WooCommerce
 * email system and providing custom email templates.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Emails
 */

namespace B2BSalesKit\Modules\Emails;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Email Notifications module class.
 */
class B2BSK_Module_Emails implements B2BSK_Module_Interface {

	/**
	 * Whether WooCommerce integration has been initialized.
	 *
	 * @var bool
	 */
	private $woocommerce_integrated = false;

	/**
	 * Whether email classes have been loaded.
	 *
	 * @var bool
	 */
	private $email_classes_loaded = false;

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Email Communications', 'b2b-sales-kit' );
	}

	/**
	 * Get the version of the module.
	 *
	 * @return string The version number.
	 */
	public function get_version() {
		return '1.0.0';
	}

	/**
	 * Get the dependencies of this module.
	 *
	 * @return array Array of module IDs that this module depends on.
	 */
	public function get_dependencies() {
		return array(); // Email system can work independently
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		// Set up default email settings
		$this->setup_default_email_settings();
		
		// Register email templates
		$this->register_email_templates();
	}

	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		// Clean up email-related transients
		$this->cleanup_email_caches();
	}

	/**
	 * Initialize the emails module.
	 */
	public function init() {
		// Load core email features
		$this->load_core_email_features();
		
		// Setup conditional integrations
		$this->setup_conditional_integrations();
	}

	/**
	 * Load core email features (works independently).
	 */
	private function load_core_email_features() {
		// The standard WooCommerce way - hook into woocommerce_email_classes immediately
		add_filter( 'woocommerce_email_classes', array( $this, 'add_email_classes' ) );
		
		// Load email classes as soon as possible
		add_action( 'init', array( $this, 'load_email_classes' ), 5 );
		
		// Settings integration
		add_action( 'init', array( $this, 'register_email_settings' ) );
		
		// Initialize admin and email triggers when WooCommerce is ready
		add_action( 'woocommerce_loaded', array( $this, 'init_woocommerce_features' ) );
		
		// Debug: Log when our module initializes
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit: Email module hooks initialized. WooCommerce exists: ' . ( class_exists( 'WooCommerce' ) ? 'yes' : 'no' ) );
		}
	}
	
	/**
	 * Initialize WooCommerce-specific features after WooCommerce is loaded.
	 */
	public function init_woocommerce_features() {
		// Prevent duplicate initialization
		if ( $this->woocommerce_integrated ) {
			return;
		}
		
		// Debug: Log that this method is called
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit: init_woocommerce_features() called' );
		}
		
		// Initialize admin interface
		$this->init_admin();
		
		// Mark as integrated
		$this->woocommerce_integrated = true;
		
		// Email triggers - connect to existing user approval system hooks
		add_action( 'b2bsk_user_needs_approval', array( $this, 'trigger_user_requires_approval' ), 10, 2 );
		add_action( 'b2bsk_user_approved', array( $this, 'trigger_user_approved' ), 10, 1 );
		add_action( 'b2bsk_user_rejected', array( $this, 'trigger_user_rejected' ), 10, 1 );
		add_action( 'b2bsk_new_quote_request_admin', array( $this, 'trigger_new_quote_request' ), 10, 1 );
		add_action( 'b2bsk_quote_request_received_customer', array( $this, 'trigger_quote_request_received' ), 10, 1 );
		add_action( 'b2bsk_quote_admin_responded', array( $this, 'trigger_quote_admin_responded' ), 10, 2 );
		add_action( 'b2bsk_new_offer', array( $this, 'trigger_new_offer' ), 10, 2 );
		// Subaccount order hooks - connect to company approval gateway
		add_action( 'b2bsk_company_approval_requested', array( $this, 'trigger_subaccount_order_pending' ), 10, 3 );
		add_action( 'b2bsk_order_approved', array( $this, 'trigger_subaccount_order_approved' ), 10, 2 );
		add_action( 'b2bsk_order_rejected', array( $this, 'trigger_subaccount_order_rejected' ), 10, 2 );
	}

	/**
	 * Setup conditional integrations with other modules.
	 */
	private function setup_conditional_integrations() {
		// Integrate with groups if available
		if ( $this->is_module_active( 'groups' ) ) {
			$this->setup_group_email_integration();
		}
		
		// Integrate with offers if available
		if ( $this->is_module_active( 'offers' ) ) {
			$this->setup_offer_email_integration();
		}
		
		
		// Integrate with quotes if available
		if ( $this->is_module_active( 'quotes' ) ) {
			$this->setup_quote_email_integration();
		}
	}

	/**
	 * Check if a module is active.
	 *
	 * @param string $module_id Module ID to check.
	 * @return bool Whether the module is active.
	 */
	private function is_module_active( $module_id ) {
		if ( function_exists('b2bsk') && 
			 method_exists( b2bsk(), 'get_core' ) && 
			 method_exists( b2bsk()->get_core(), 'get_module_manager' ) ) {
			return b2bsk()->get_core()->get_module_manager()->is_module_active( $module_id );
		}
		
		// Fallback: check if specific classes exist
		$class_map = array(
			'groups' => 'B2BSK_Groups_Module',
			'offers' => 'B2BSK_Module_Offers',
			'quotes' => 'B2BSK_Module_Quote_Request',
		);
		
		return isset( $class_map[ $module_id ] ) && class_exists( $class_map[ $module_id ] );
	}

	/**
	 * Setup group-specific email integration.
	 */
	private function setup_group_email_integration() {
		// Add group context to email templates
		add_filter( 'b2bsk_email_template_content', array( $this, 'add_group_context_to_email' ), 10, 3 );
		
		// Add group information to email data
		add_filter( 'b2bsk_email_data', array( $this, 'add_group_data_to_email' ), 10, 2 );
	}

	/**
	 * Setup offer-specific email integration.
	 */
	private function setup_offer_email_integration() {
		// Enhanced offer notifications with targeting context
		add_filter( 'b2bsk_offer_email_recipients', array( $this, 'filter_offer_recipients_by_group' ), 10, 2 );
	}


	/**
	 * Setup quote-specific email integration.
	 */
	private function setup_quote_email_integration() {
		// Add quote context with group information
		add_filter( 'b2bsk_quote_email_content', array( $this, 'add_quote_context' ), 10, 2 );
	}

	/**
	 * Initialize admin interface.
	 */
	private function init_admin() {
		if ( is_admin() ) {
			require_once plugin_dir_path( __FILE__ ) . 'admin/class-email-admin.php';
			$email_admin = new \B2BSalesKit\Modules\Emails\Admin\Email_Admin();
			$email_admin->init();
		}
	}

	/**
	 * Load email classes.
	 */
	public function load_email_classes() {
		// Only load if WooCommerce is available and classes haven't been loaded yet
		if ( ! class_exists( 'WC_Email' ) || $this->email_classes_loaded ) {
			return;
		}
		
		// Debug: Log email class loading
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit: Loading email classes' );
		}
		
		require_once plugin_dir_path( __FILE__ ) . 'emails/class-b2bsk-email-new-customer-requires-approval-admin.php';
		require_once plugin_dir_path( __FILE__ ) . 'emails/class-b2bsk-email-account-approved-customer.php';
		require_once plugin_dir_path( __FILE__ ) . 'emails/class-b2bsk-email-account-rejected-customer.php';
		require_once plugin_dir_path( __FILE__ ) . 'emails/class-b2bsk-email-new-quote-request-admin.php';
		require_once plugin_dir_path( __FILE__ ) . 'emails/class-b2bsk-email-quote-request-received-customer.php';
		require_once plugin_dir_path( __FILE__ ) . 'emails/class-b2bsk-email-new-offer-customer.php';
		require_once plugin_dir_path( __FILE__ ) . 'emails/class-b2bsk-email-subaccount-order-pending-approval-parent.php';
		require_once plugin_dir_path( __FILE__ ) . 'emails/class-b2bsk-email-subaccount-order-approved-subaccount.php';
		require_once plugin_dir_path( __FILE__ ) . 'emails/class-b2bsk-email-subaccount-order-rejected-subaccount.php';
		
		// Mark as loaded
		$this->email_classes_loaded = true;
		
		// Debug: Log completion
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit: Email classes loaded successfully' );
		}
	}

	/**
	 * Add B2B Sales Kit email classes to WooCommerce.
	 *
	 * @param array $email_classes Existing email classes.
	 * @return array Modified email classes.
	 */
	public function add_email_classes( $email_classes ) {
		// Ensure email classes are loaded
		$this->load_email_classes();
		
		// Debug: Log what we're adding
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit: Adding email classes to WooCommerce. Existing classes: ' . count( $email_classes ) );
		}
		
		// Only add classes if they exist - use email ID as key, not class name
		if ( class_exists( 'B2BSK_Email_New_Customer_Requires_Approval_Admin' ) ) {
			try {
				$email_classes['b2bsk_new_customer_requires_approval_admin'] = new \B2BSK_Email_New_Customer_Requires_Approval_Admin();
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'B2B Sales Kit: Successfully added new_customer_requires_approval_admin email' );
				}
			} catch ( Exception $e ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					error_log( 'B2B Sales Kit: Error creating new_customer_requires_approval_admin email: ' . $e->getMessage() );
				}
			}
		}
		if ( class_exists( 'B2BSK_Email_Account_Approved_Customer' ) ) {
			$email_classes['b2bsk_account_approved_customer'] = new \B2BSK_Email_Account_Approved_Customer();
		}
		if ( class_exists( 'B2BSK_Email_Registration_Welcome_Customer' ) ) {
			$email_classes['b2bsk_registration_welcome_customer'] = new \B2BSK_Email_Registration_Welcome_Customer();
		}
		if ( class_exists( 'B2BSK_Email_Account_Rejected_Customer' ) ) {
			$email_classes['b2bsk_account_rejected_customer'] = new \B2BSK_Email_Account_Rejected_Customer();
		}
		if ( class_exists( 'B2BSK_Email_New_Quote_Request_Admin' ) ) {
			$email_classes['b2bsk_new_quote_request_admin'] = new \B2BSK_Email_New_Quote_Request_Admin();
		}
		if ( class_exists( 'B2BSK_Email_Quote_Request_Received_Customer' ) ) {
			$email_classes['b2bsk_quote_request_received_customer'] = new \B2BSK_Email_Quote_Request_Received_Customer();
		}
		if ( class_exists( 'B2BSK_Email_New_Offer_Customer' ) ) {
			$email_classes['b2bsk_new_offer_customer'] = new \B2BSK_Email_New_Offer_Customer();
		}
		if ( class_exists( 'B2BSK_Email_Subaccount_Order_Pending_Approval_Parent' ) ) {
			$email_classes['b2bsk_subaccount_order_pending_approval_parent'] = new \B2BSK_Email_Subaccount_Order_Pending_Approval_Parent();
		}
		if ( class_exists( 'B2BSK_Email_Subaccount_Order_Approved_Subaccount' ) ) {
			$email_classes['b2bsk_subaccount_order_approved_subaccount'] = new \B2BSK_Email_Subaccount_Order_Approved_Subaccount();
		}
		if ( class_exists( 'B2BSK_Email_Subaccount_Order_Rejected_Subaccount' ) ) {
			$email_classes['b2bsk_subaccount_order_rejected_subaccount'] = new \B2BSK_Email_Subaccount_Order_Rejected_Subaccount();
		}
		
		// Debug: Log final count
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit: Returning email classes. Total count: ' . count( $email_classes ) );
		}
		
		return $email_classes;
	}

	/**
	 * Trigger new customer requires approval email.
	 *
	 * @param int $user_id User ID.
	 * @param int $registration_role_id Registration role ID.
	 */
	public function trigger_user_requires_approval( $user_id, $registration_role_id ) {
		if ( ! $this->is_email_enabled( 'new_customer_requires_approval_admin' ) ) {
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		if ( isset( $emails['b2bsk_new_customer_requires_approval_admin'] ) ) {
			// Get user data for the email
			$user = get_user_by( 'ID', $user_id );
			if ( $user ) {
				$user_data = array(
					'user_id' => $user_id,
					'display_name' => $user->display_name,
					'user_email' => $user->user_email,
					'user_login' => $user->user_login,
					'user_registered' => $user->user_registered,
					'registration_role_id' => $registration_role_id,
				);
				$emails['b2bsk_new_customer_requires_approval_admin']->trigger( $user_id, $user_data );
			}
		}
	}

	/**
	 * Trigger registration welcome email.
	 *
	 * @param int $user_id User ID.
	 * @param int $role_id Registration role ID.
	 */
	public function trigger_registration_welcome( $user_id, $role_id ) {
		// Check if welcome email is enabled for this role
		$email_settings = get_post_meta( $role_id, '_b2bsk_reg_role_email_settings', true );
		$email_settings = $email_settings ? maybe_unserialize( $email_settings ) : array();
		$welcome_enabled = isset( $email_settings['welcome_enabled'] ) ? $email_settings['welcome_enabled'] : 'yes';
		
		if ( $welcome_enabled !== 'yes' ) {
			return;
		}

		if ( ! $this->is_email_enabled( 'registration_welcome_customer' ) ) {
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		if ( isset( $emails['b2bsk_registration_welcome_customer'] ) ) {
			// Get user data for the email
			$user = get_user_by( 'ID', $user_id );
			if ( $user ) {
				$role_data = array(
					'role_id' => $role_id,
					'role_name' => get_the_title( $role_id ),
					'role_description' => get_post_meta( $role_id, '_b2bsk_reg_role_description', true ),
				);
				$emails['b2bsk_registration_welcome_customer']->trigger( $user_id, $role_id, $role_data );
			}
		}
	}

	/**
	 * Trigger user approved email.
	 *
	 * @param int $user_id User ID.
	 */
	public function trigger_user_approved( $user_id ) {
		if ( ! $this->is_email_enabled( 'account_approved_customer' ) ) {
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		if ( isset( $emails['b2bsk_account_approved_customer'] ) ) {
			// Get user data for the email
			$user = get_user_by( 'ID', $user_id );
			if ( $user ) {
				$user_data = array(
					'user_id' => $user_id,
					'display_name' => $user->display_name,
					'user_email' => $user->user_email,
					'user_login' => $user->user_login,
				);
				$emails['b2bsk_account_approved_customer']->trigger( $user_id, $user_data );
			}
		}

		// Also send registration welcome email if user has a registration role
		$this->trigger_welcome_on_approval( $user_id );
	}

	/**
	 * Trigger welcome email when user is approved (for manual approval roles)
	 *
	 * @param int $user_id User ID.
	 */
	private function trigger_welcome_on_approval( $user_id ) {
		// Get the user's original registration role
		$registration_role_id = get_user_meta( $user_id, '_b2bsk_registration_role_id', true );
		
		if ( $registration_role_id ) {
			// Send the registration welcome email
			$this->trigger_registration_welcome( $user_id, $registration_role_id );
		}
	}

	/**
	 * Trigger user rejected email.
	 *
	 * @param int $user_id User ID.
	 */
	public function trigger_user_rejected( $user_id ) {
		if ( ! $this->is_email_enabled( 'account_rejected_customer' ) ) {
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		if ( isset( $emails['b2bsk_account_rejected_customer'] ) ) {
			// Get user data for the email
			$user = get_user_by( 'ID', $user_id );
			if ( $user ) {
				$user_data = array(
					'user_id' => $user_id,
					'display_name' => $user->display_name,
					'user_email' => $user->user_email,
					'user_login' => $user->user_login,
				);
				$emails['b2bsk_account_rejected_customer']->trigger( $user_id, $user_data );
			}
		}
	}


	/**
	 * Trigger new quote request email.
	 *
	 * @param int $quote_id Quote ID.
	 */
	public function trigger_new_quote_request( $quote_id ) {
		if ( ! $this->is_email_enabled( 'new_quote_request_admin' ) ) {
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		if ( isset( $emails['b2bsk_new_quote_request_admin'] ) ) {
			$emails['b2bsk_new_quote_request_admin']->trigger( $quote_id );
		}
	}

	/**
	 * Trigger quote request received email.
	 *
	 * @param int $quote_id Quote ID.
	 */
	public function trigger_quote_request_received( $quote_id ) {
		if ( ! $this->is_email_enabled( 'quote_request_received_customer' ) ) {
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		if ( isset( $emails['b2bsk_quote_request_received_customer'] ) ) {
			$emails['b2bsk_quote_request_received_customer']->trigger( $quote_id );
		}
	}

	/**
	 * Trigger quote admin responded email.
	 *
	 * @param int    $quote_id Quote ID.
	 * @param string $response Admin response.
	 */
	public function trigger_quote_admin_responded( $quote_id, $response ) {
		if ( ! $this->is_email_enabled( 'quote_request_received_customer' ) ) {
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		// Use the customer quote email for admin responses
		if ( isset( $emails['b2bsk_quote_request_received_customer'] ) ) {
			$emails['b2bsk_quote_request_received_customer']->trigger( $quote_id );
		}
	}

	/**
	 * Trigger new offer email.
	 *
	 * @param int   $offer_id Offer ID.
	 * @param array $user_ids User IDs to notify.
	 */
	public function trigger_new_offer( $offer_id, $user_ids ) {
		if ( ! $this->is_email_enabled( 'new_offer_customer' ) ) {
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		if ( isset( $emails['b2bsk_new_offer_customer'] ) ) {
			foreach ( $user_ids as $user_id ) {
				$emails['b2bsk_new_offer_customer']->trigger( $offer_id, $user_id );
			}
		}
	}

	/**
	 * Trigger subaccount order pending approval email.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order Order object.
	 * @param int      $parent_user_id Parent user ID.
	 */
	public function trigger_subaccount_order_pending( $order_id, $order, $parent_user_id ) {
		if ( ! $this->is_email_enabled( 'subaccount_order_pending_approval_parent' ) ) {
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		if ( isset( $emails['b2bsk_subaccount_order_pending_approval_parent'] ) ) {
			$subaccount_user_id = $order->get_customer_id();
			$emails['b2bsk_subaccount_order_pending_approval_parent']->trigger( $order_id, $parent_user_id, $subaccount_user_id );
		}
	}

	/**
	 * Trigger subaccount order approved email.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order Order object.
	 */
	public function trigger_subaccount_order_approved( $order_id, $order ) {
		if ( ! $this->is_email_enabled( 'subaccount_order_approved_subaccount' ) ) {
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		if ( isset( $emails['b2bsk_subaccount_order_approved_subaccount'] ) ) {
			$subaccount_user_id = $order->get_customer_id();
			$emails['b2bsk_subaccount_order_approved_subaccount']->trigger( $order_id, $subaccount_user_id );
		}
	}

	/**
	 * Trigger subaccount order rejected email.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order Order object.
	 */
	public function trigger_subaccount_order_rejected( $order_id, $order ) {
		if ( ! $this->is_email_enabled( 'subaccount_order_rejected_subaccount' ) ) {
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		if ( isset( $emails['b2bsk_subaccount_order_rejected_subaccount'] ) ) {
			$subaccount_user_id = $order->get_customer_id();
			$emails['b2bsk_subaccount_order_rejected_subaccount']->trigger( $order_id, $subaccount_user_id );
		}
	}

	/**
	 * Check if email is enabled.
	 *
	 * @param string $email_key Email key.
	 * @return bool Whether email is enabled.
	 */
	private function is_email_enabled( $email_key ) {
		$settings = get_option( 'b2b_sales_kit_email_settings', array() );
		return ! empty( $settings[ $email_key . '_enabled' ] );
	}

	/**
	 * Render emails page.
	 */
	public function render_emails_page() {
		// Use the email admin class if available
		if ( class_exists( '\B2BSalesKit\Modules\Emails\Admin\Email_Admin' ) ) {
			$email_admin = new \B2BSalesKit\Modules\Emails\Admin\Email_Admin();
			if ( method_exists( $email_admin, 'render_settings_page' ) ) {
				$email_admin->render_settings_page();
				return;
			}
		}
		
		// Fallback rendering
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'B2B Sales Kit Email Settings', 'b2b-sales-kit' ); ?></h1>
			<p><?php esc_html_e( 'B2B email notifications are integrated with WooCommerce. You can manage individual email settings in WooCommerce > Settings > Emails.', 'b2b-sales-kit' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Register email settings.
	 */
	public function register_email_settings() {
		// Email settings will be added to B2B Sales Kit settings
		add_filter( 'b2bsk_settings_tabs', array( $this, 'add_email_settings_tab' ) );
		add_filter( 'b2bsk_settings_fields', array( $this, 'add_email_settings_fields' ) );
	}

	/**
	 * Add email settings tab.
	 *
	 * @param array $tabs Settings tabs.
	 * @return array Modified tabs.
	 */
	public function add_email_settings_tab( $tabs ) {
		$tabs['emails'] = __( 'Email Notifications', 'b2b-sales-kit' );
		return $tabs;
	}

	/**
	 * Add email settings fields.
	 *
	 * @param array $fields Settings fields.
	 * @return array Modified fields.
	 */
	public function add_email_settings_fields( $fields ) {
		$fields['emails'] = array(
			'section_title' => array(
				'name' => __( 'Email Notification Settings', 'b2b-sales-kit' ),
				'type' => 'title',
				'desc' => __( 'Configure which B2B email notifications should be sent.', 'b2b-sales-kit' ),
			),
			
			'new_customer_requires_approval_admin_enabled' => array(
				'name'    => __( 'Admin: New Customer Requires Approval', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Send email to admin when a new B2B customer registers and requires approval.', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			
			'account_approved_customer_enabled' => array(
				'name'    => __( 'Customer: Account Approved', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Send email to customer when their B2B account is approved.', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			
			'account_rejected_customer_enabled' => array(
				'name'    => __( 'Customer: Account Rejected', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Send email to customer when their B2B account is rejected.', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			
			
			
			'new_quote_request_admin_enabled' => array(
				'name'    => __( 'Admin: New Quote Request', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Send email to admin when a customer submits a quote request.', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			
			'quote_request_received_customer_enabled' => array(
				'name'    => __( 'Customer: Quote Request Received', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Send confirmation email to customer when quote request is received.', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			
			'new_offer_customer_enabled' => array(
				'name'    => __( 'Customer: New Special Offer', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Send email to customer when a new special offer is available.', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			
			'subaccount_order_pending_approval_parent_enabled' => array(
				'name'    => __( 'Parent Account: Subaccount Order Pending', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Send email to parent account when subaccount places order requiring approval.', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			
			'subaccount_order_approved_subaccount_enabled' => array(
				'name'    => __( 'Subaccount: Order Approved', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Send email to subaccount when their order is approved.', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			
			'subaccount_order_rejected_subaccount_enabled' => array(
				'name'    => __( 'Subaccount: Order Rejected', 'b2b-sales-kit' ),
				'type'    => 'checkbox',
				'desc'    => __( 'Send email to subaccount when their order is rejected.', 'b2b-sales-kit' ),
				'default' => 'yes',
			),
			
			'section_end' => array(
				'type' => 'sectionend',
			),
		);
		
		return $fields;
	}

	/**
	 * Setup default email settings.
	 */
	private function setup_default_email_settings() {
		$default_settings = array(
			'new_customer_requires_approval_admin_enabled' => 'yes',
			'account_approved_customer_enabled' => 'yes',
			'account_rejected_customer_enabled' => 'yes',
			'new_quote_request_admin_enabled' => 'yes',
			'quote_request_received_customer_enabled' => 'yes',
			'new_offer_customer_enabled' => 'yes',
			'subaccount_order_pending_approval_parent_enabled' => 'yes',
			'subaccount_order_approved_subaccount_enabled' => 'yes',
			'subaccount_order_rejected_subaccount_enabled' => 'yes',
		);

		$existing_settings = get_option( 'b2b_sales_kit_email_settings', array() );
		$settings = wp_parse_args( $existing_settings, $default_settings );
		update_option( 'b2b_sales_kit_email_settings', $settings );
	}

	/**
	 * Register email templates.
	 */
	private function register_email_templates() {
		// Templates are automatically registered through WooCommerce integration
		// This method can be extended for custom template registration if needed
		do_action( 'b2bsk_email_templates_registered' );
	}

	/**
	 * Clean up email-related caches.
	 */
	private function cleanup_email_caches() {
		// Clear any email-related transients
		global $wpdb;
		$pattern = 'b2bsk_email_%';
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			"_transient_$pattern"
		) );
		
		// Clear site transients as well
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			"_site_transient_$pattern"
		) );
	}

	/**
	 * Add group context to email content.
	 *
	 * @param string $content Email content.
	 * @param string $template Template name.
	 * @param array  $context Email context.
	 * @return string Modified content.
	 */
	public function add_group_context_to_email( $content, $template, $context ) {
		if ( ! isset( $context['user_id'] ) ) {
			return $content;
		}

		$user_group_name = '';
		if ( function_exists('b2bsk') && 
			 method_exists( b2bsk(), 'helper' ) &&
			 method_exists( b2bsk()->get_core()->get_helper(), 'get_user_group_name' ) ) {
			$user_group_name = b2bsk()->get_core()->get_helper()->get_user_group_name( $context['user_id'] );
		}

		if ( $user_group_name ) {
			$group_context = sprintf(
				__( 'Group: %s', 'b2b-sales-kit' ),
				$user_group_name
			);
			$content .= "\n\n" . $group_context;
		}

		return $content;
	}

	/**
	 * Add group data to email variables.
	 *
	 * @param array $data Email data.
	 * @param int   $user_id User ID.
	 * @return array Modified data.
	 */
	public function add_group_data_to_email( $data, $user_id ) {
		if ( function_exists('b2bsk') && method_exists( b2bsk(), 'helper' ) ) {
			$data['user_group_id'] = b2bsk()->get_core()->get_helper()->get_user_group( $user_id );
			$data['user_group_name'] = b2bsk()->get_core()->get_helper()->get_user_group_name( $user_id );
		}

		return $data;
	}

	/**
	 * Filter offer email recipients by group.
	 *
	 * @param array $recipients Email recipients.
	 * @param int   $offer_id Offer ID.
	 * @return array Filtered recipients.
	 */
	public function filter_offer_recipients_by_group( $recipients, $offer_id ) {
		// This method can be enhanced with group-specific filtering logic
		// For now, it passes through the recipients unchanged
		return $recipients;
	}


	/**
	 * Add quote context to email content.
	 *
	 * @param string $content Email content.
	 * @param int    $quote_id Quote ID.
	 * @return string Modified content.
	 */
	public function add_quote_context( $content, $quote_id ) {
		// Add quote-specific context
		$quote = get_post( $quote_id );
		if ( $quote ) {
			$context = sprintf(
				__( 'Quote Request: %s', 'b2b-sales-kit' ),
				$quote->post_title
			);
			$content .= "\n\n" . $context;
		}

		return $content;
	}
}
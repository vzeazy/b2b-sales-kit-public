<?php
/**
 * Email System Manager
 *
 * Centralized email system management for B2B Sales Kit plugin.
 * Handles conditional registration of email notifications based on active modules.
 *
 * @package B2B Sales Kit
 * @subpackage B2B Sales Kit/Core
 */

namespace B2BSalesKit\Core;

/**
 * Email System Manager class.
 * 
 * This class manages the registration and triggering of B2B Sales Kit email notifications
 * in a modular way, only registering emails whose responsible modules are active.
 */
class B2BSK_Email_System_Manager {

	/**
	 * B2BSK-defined email notifications.
	 *
	 * @var array
	 */
	private $b2bsk_defined_emails = array();

	/**
	 * All potential emails (including those from filters).
	 *
	 * @var array
	 */
	private $all_potential_emails = array();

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
	 * Constructor.
	 */
	public function __construct() {
		$this->populate_b2bsk_defined_emails();
	}

	/**
	 * Initialize the email system.
	 */
	public function init() {
		// Apply filter to allow drop-in modules to register emails
		$this->all_potential_emails = apply_filters( 'b2bsk_register_email_notifications', $this->b2bsk_defined_emails );

		// Hook into WooCommerce email system
		add_filter( 'woocommerce_email_classes', array( $this, 'add_email_classes' ) );
		
		// Load email classes early
		add_action( 'init', array( $this, 'load_email_classes' ), 5 );
		
		// Initialize WooCommerce features when ready
		add_action( 'woocommerce_loaded', array( $this, 'init_woocommerce_features' ) );
		
		// Debug logging
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2BSK: Email System Manager initialized.' );
		}
	}

	/**
	 * Populate the array of B2BSK-defined emails.
	 */
	private function populate_b2bsk_defined_emails() {
		$this->b2bsk_defined_emails = array(
			// User Management & Registration Emails (Team Bravo - Groups)
			'b2bsk_new_customer_requires_approval_admin' => array(
				'class'                 => '\B2BSK_Email_New_Customer_Requires_Approval_Admin',
				'responsible_module_id' => 'groups',
			),
			'b2bsk_account_approved_customer' => array(
				'class'                 => '\B2BSK_Email_Account_Approved_Customer',
				'responsible_module_id' => 'groups',
			),
			'b2bsk_account_rejected_customer' => array(
				'class'                 => '\B2BSK_Email_Account_Rejected_Customer',
				'responsible_module_id' => 'groups',
			),
			'b2bsk_registration_welcome_customer' => array(
				'class'                 => '\B2BSK_Email_Registration_Welcome_Customer',
				'responsible_module_id' => 'registration',
			),
			
			// Quote System Emails (Team Echo - Communications)
			'b2bsk_new_quote_request_admin' => array(
				'class'                 => '\B2BSK_Email_New_Quote_Request_Admin',
				'responsible_module_id' => 'quotes',
			),
			'b2bsk_quote_request_received_customer' => array(
				'class'                 => '\B2BSK_Email_Quote_Request_Received_Customer',
				'responsible_module_id' => 'quotes',
			),
			
			// Offers & Communications (Team Echo)
			'b2bsk_new_offer_customer' => array(
				'class'                 => '\B2BSK_Email_New_Offer_Customer',
				'responsible_module_id' => 'offers',
			),
			
			// Subaccount Order Management (Team Bravo - Groups)
			'b2bsk_subaccount_order_pending_approval_parent' => array(
				'class'                 => '\B2BSK_Email_Subaccount_Order_Pending_Approval_Parent',
				'responsible_module_id' => 'subaccounts',
			),
			'b2bsk_subaccount_order_approved_subaccount' => array(
				'class'                 => '\B2BSK_Email_Subaccount_Order_Approved_Subaccount',
				'responsible_module_id' => 'subaccounts',
			),
			'b2bsk_subaccount_order_rejected_subaccount' => array(
				'class'                 => '\B2BSK_Email_Subaccount_Order_Rejected_Subaccount',
				'responsible_module_id' => 'subaccounts',
			),
		);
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
			error_log( 'B2BSK Email System: Loading email classes' );
		}
		
		// Load all email class files
		$email_files = array(
			'class-b2bsk-email-new-customer-requires-approval-admin.php',
			'class-b2bsk-email-account-approved-customer.php',
			'class-b2bsk-email-account-rejected-customer.php',
			'class-b2bsk-email-registration-welcome-customer.php',
			'class-b2bsk-email-new-quote-request-admin.php',
			'class-b2bsk-email-quote-request-received-customer.php',
			'class-b2bsk-email-new-offer-customer.php',
			'class-b2bsk-email-subaccount-order-pending-approval-parent.php',
			'class-b2bsk-email-subaccount-order-approved-subaccount.php',
			'class-b2bsk-email-subaccount-order-rejected-subaccount.php',
		);

		foreach ( $email_files as $file ) {
			$file_path = B2B_SALES_KIT_DIR . 'includes/modules/emails/emails/' . $file;
			if ( file_exists( $file_path ) ) {
				require_once $file_path;
			} else {
				$this->log( 'warning', "Email class file not found: {$file_path}" );
			}
		}
		
		// Mark as loaded
		$this->email_classes_loaded = true;
		
		// Debug: Log completion
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2BSK Email System: Email classes loaded successfully' );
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
			error_log( 'B2BSK Email System: Adding email classes to WooCommerce. Existing classes: ' . count( $email_classes ) );
		}
		
		// Iterate through all potential emails
		foreach ( $this->all_potential_emails as $email_id => $email_details ) {
			$class_name = $email_details['class'];
			$responsible_module_id = $email_details['responsible_module_id'] ?? null;
			
			// Check if the responsible module is active (or if it's a core email)
			if ( $responsible_module_id === null || $this->is_module_active( $responsible_module_id ) ) {
				// Check if class exists
				if ( class_exists( $class_name ) ) {
					try {
						$email_classes[ $email_id ] = new $class_name();
						$this->log( 'debug', "Successfully registered email: {$email_id}" );
					} catch ( Exception $e ) {
						$this->log( 'error', "Error creating email class {$class_name}: " . $e->getMessage() );
					}
				} else {
					$this->log( 'warning', "Email class {$class_name} does not exist" );
				}
			} else {
				$this->log( 'debug', "Email {$email_id} not registered: responsible module '{$responsible_module_id}' is inactive" );
			}
		}
		
		// Debug: Log final count
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2BSK Email System: Returning email classes. Total count: ' . count( $email_classes ) );
		}
		
		return $email_classes;
	}

	/**
	 * Initialize WooCommerce-specific features.
	 */
	public function init_woocommerce_features() {
		// Prevent duplicate initialization
		if ( $this->woocommerce_integrated ) {
			return;
		}
		
		// Debug: Log that this method is called
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2BSK Email System: init_woocommerce_features() called' );
		}
		
		// Set up email trigger handlers
		$this->setup_email_triggers();
		
		// Mark as integrated
		$this->woocommerce_integrated = true;
	}

	/**
	 * Set up email trigger handlers.
	 */
	private function setup_email_triggers() {
		// User approval emails
		add_action( 'b2bsk_user_needs_approval', array( $this, 'handle_user_requires_approval_notification' ), 10, 2 );
		add_action( 'b2bsk_user_approved', array( $this, 'handle_user_approved_notification' ), 10, 1 );
		add_action( 'b2bsk_user_rejected', array( $this, 'handle_user_rejected_notification' ), 10, 1 );
		
		// Registration welcome email
		add_action( 'b2bsk_user_registration_complete', array( $this, 'handle_registration_welcome_notification' ), 10, 2 );
		
		// Quote emails
		add_action( 'b2bsk_new_quote_request', array( $this, 'handle_new_quote_request_notification' ), 10, 2 );
		add_action( 'b2bsk_quote_request_received', array( $this, 'handle_quote_request_received_notification' ), 10, 2 );
		
		// Offer emails
		add_action( 'b2bsk_new_offer', array( $this, 'handle_new_offer_notification' ), 10, 2 );
		
		
		// Subaccount order emails
		add_action( 'b2bsk_company_approval_requested', array( $this, 'handle_subaccount_order_pending_notification' ), 10, 3 );
		add_action( 'b2bsk_order_approved', array( $this, 'handle_subaccount_order_approved_notification' ), 10, 2 );
		add_action( 'b2bsk_order_rejected', array( $this, 'handle_subaccount_order_rejected_notification' ), 10, 2 );
	}

	/**
	 * Handle user requires approval notification.
	 *
	 * @param int $user_id User ID.
	 * @param int $registration_role_id Registration role ID.
	 */
	public function handle_user_requires_approval_notification( $user_id, $registration_role_id ) {
		$this->trigger_email( 'b2bsk_new_customer_requires_approval_admin', array( $user_id, $registration_role_id ) );
	}

	/**
	 * Handle user approved notification.
	 *
	 * @param int $user_id User ID.
	 */
	public function handle_user_approved_notification( $user_id ) {
		$this->trigger_email( 'b2bsk_account_approved_customer', array( $user_id ) );
	}

	/**
	 * Handle user rejected notification.
	 *
	 * @param int $user_id User ID.
	 */
	public function handle_user_rejected_notification( $user_id ) {
		$this->trigger_email( 'b2bsk_account_rejected_customer', array( $user_id ) );
	}

	/**
	 * Handle new quote request notification.
	 *
	 * @param int   $conversation_id Conversation ID.
	 * @param array $quote_data Quote data.
	 */
	public function handle_new_quote_request_notification( $conversation_id, $quote_data ) {
		$this->trigger_email( 'b2bsk_new_quote_request_admin', array( $conversation_id, $quote_data ) );
	}

	/**
	 * Handle quote request received notification.
	 *
	 * @param int   $conversation_id Conversation ID.
	 * @param array $quote_data Quote data.
	 */
	public function handle_quote_request_received_notification( $conversation_id, $quote_data ) {
		$this->trigger_email( 'b2bsk_quote_request_received_customer', array( $conversation_id, $quote_data ) );
	}

	/**
	 * Handle new offer notification.
	 *
	 * @param int   $offer_id Offer ID.
	 * @param array $user_ids User IDs to notify.
	 */
	public function handle_new_offer_notification( $offer_id, $user_ids ) {
		$this->trigger_email( 'b2bsk_new_offer_customer', array( $offer_id, $user_ids ) );
	}

	/**
	 * Handle subaccount order pending notification.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order Order object.
	 * @param int      $parent_user_id Parent user ID.
	 */
	public function handle_subaccount_order_pending_notification( $order_id, $order, $parent_user_id ) {
		$this->trigger_email( 'b2bsk_subaccount_order_pending_approval_parent', array( $order_id, $order, $parent_user_id ) );
	}

	/**
	 * Handle subaccount order approved notification.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order Order object.
	 */
	public function handle_subaccount_order_approved_notification( $order_id, $order ) {
		$this->trigger_email( 'b2bsk_subaccount_order_approved_subaccount', array( $order_id, $order ) );
	}

	/**
	 * Handle subaccount order rejected notification.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order Order object.
	 */
	public function handle_subaccount_order_rejected_notification( $order_id, $order ) {
		$this->trigger_email( 'b2bsk_subaccount_order_rejected_subaccount', array( $order_id, $order ) );
	}

	/**
	 * Handle registration welcome notification.
	 *
	 * @param int $user_id User ID.
	 * @param int $role_id Registration role ID.
	 */
	public function handle_registration_welcome_notification( $user_id, $role_id ) {
		$this->trigger_email( 'b2bsk_registration_welcome_customer', array( $user_id, $role_id ) );
	}


	/**
	 * Trigger an email if its responsible module is active.
	 *
	 * @param string $email_id Email ID.
	 * @param array  $args Arguments to pass to trigger method.
	 */
	private function trigger_email( $email_id, $args = array() ) {
		// Check if this email type should be active
		$email_details = $this->all_potential_emails[ $email_id ] ?? null;
		if ( ! $email_details ) {
			$this->log( 'warning', "Email {$email_id} not found in potential emails list" );
			return;
		}

		$responsible_module_id = $email_details['responsible_module_id'] ?? null;
		if ( $responsible_module_id && ! $this->is_module_active( $responsible_module_id ) ) {
			$this->log( 'debug', "Email {$email_id} not triggered: responsible module '{$responsible_module_id}' is inactive" );
			return;
		}

		// Get WooCommerce mailer
		if ( ! function_exists( 'WC' ) || ! WC()->mailer() ) {
			$this->log( 'error', 'WooCommerce mailer not available' );
			return;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		
		if ( isset( $emails[ $email_id ] ) ) {
			call_user_func_array( array( $emails[ $email_id ], 'trigger' ), $args );
			$this->log( 'info', "Triggered email {$email_id}" );
		} else {
			$this->log( 'warning', "Email class for {$email_id} not found in WC_Mailer, though it should have been registered" );
		}
	}

	/**
	 * Check if a module is active.
	 *
	 * @param string $module_id Module ID to check.
	 * @return bool Whether the module is active.
	 */
	private function is_module_active( $module_id ) {
		if ( function_exists( 'b2bsk' ) && 
			 method_exists( b2bsk(), 'get_core' ) && 
			 method_exists( b2bsk()->get_core(), 'get_module_manager' ) ) {
			return b2bsk()->get_core()->get_module_manager()->is_module_active( $module_id );
		}
		
		// Fallback: check if specific classes exist
		$class_map = array(
			'groups' => 'B2BSK_Groups_Module',
			'registration' => 'B2BSK_Registration_Roles_Module',
			'offers' => 'B2BSK_Module_Offers',
			'quotes' => 'B2BSK_Module_Quote_Request',
			'subaccounts' => 'B2BSK_Subaccounts_Module',
		);
		
		return isset( $class_map[ $module_id ] ) && class_exists( $class_map[ $module_id ] );
	}

	/**
	 * Log a message.
	 *
	 * @param string $level Log level (debug, info, warning, error).
	 * @param string $message Message to log.
	 */
	private function log( $level, $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( "B2BSK Email System [{$level}]: {$message}" );
		}

		// Also log to WooCommerce logger if available
		if ( function_exists( 'wc_get_logger' ) ) {
			$logger = wc_get_logger();
			$context = array( 'source' => 'b2bsk-email-system' );
			
			switch ( $level ) {
				case 'debug':
					$logger->debug( $message, $context );
					break;
				case 'info':
					$logger->info( $message, $context );
					break;
				case 'warning':
					$logger->warning( $message, $context );
					break;
				case 'error':
					$logger->error( $message, $context );
					break;
			}
		}
	}
}
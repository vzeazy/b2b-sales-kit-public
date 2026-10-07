<?php
/**
 * The core plugin class.
 *
 * This is the main class that coordinates all plugin functionality.
 *
 * @package B2B Sales Kit
 * @subpackage B2B Sales Kit/Core
 */

namespace B2BSalesKit\Core;

/**
 * The core plugin class.
 */
class B2BSK_Core {

	/**
	 * The single instance of the class.
	 *
	 * @var B2BSK_Core
	 */
	private static $instance = null;

	/**
	 * The plugin modules.
	 *
	 * @var array
	 */
	private $modules = array();

	/**
	 * The helper instance.
	 *
	 * @var B2BSK_Helper
	 */
	private $helper;

	/**
	 * The admin instance.
	 *
	 * @var \B2BSalesKit\Admin\B2BSK_Admin
	 */
	private $admin;

	/**
	 * The public instance.
	 *
	 * @var \B2BSalesKit\Frontend\B2BSK_Public
	 */
	private $public;


	/**
	 * The gateway manager instance.
	 *
	 * @var B2BSK_Gateway_Manager
	 */
	private $gateway_manager;

	/**
	 * The module manager instance.
	 *
	 * @var B2BSK_Module_Manager
	 */
	private $module_manager;

	/**
	 * The email system manager instance.
	 *
	 * @var B2BSK_Email_System_Manager
	 */
	private $email_system_manager;

	/**
	 * The impersonation manager instance.
	 *
	 * @var B2BSK_Impersonation_Manager
	 */
	private $impersonation_manager;

	/**
	 * The order data handler instance.
	 *
	 * @var B2BSK_Order_Data_Handler
	 */
	private $order_data_handler;

	/**
	 * Get the singleton instance.
	 *
	 * @return B2BSK_Core
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->load_core_components();
		$this->init_module_manager();
		$this->init_email_system_manager();
		$this->init_impersonation_manager();
		$this->init_order_data_handler();
		$this->init_hooks();
		$this->init_gateway_manager();
	}

	/**
	 * Load core components.
	 */
	private function load_core_components() {
		// Initialize helper class.
		$this->helper = new B2BSK_Helper();

		// Ensure template helpers are available
		if ( ! class_exists( '\B2BSalesKit\Core\B2BSK_Template_Helpers' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/core/class-b2bsk-template-helpers.php';
		}

		// HPOS-safe order query helper (autoload may not resolve on all hosts).
		if ( ! class_exists( __NAMESPACE__ . '\B2BSK_Order_Query' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/core/class-b2bsk-order-query.php';
		}

		// Page-cache guards for user-specific B2B HTML.
		if ( ! class_exists( __NAMESPACE__ . '\B2BSK_Page_Cache' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/core/class-b2bsk-page-cache.php';
		}
		B2BSK_Page_Cache::init();

		// GDPR exporters/erasers.
		if ( ! class_exists( __NAMESPACE__ . '\B2BSK_Privacy' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/core/class-b2bsk-privacy.php';
		}
		B2BSK_Privacy::init();

		// Blocks / Store API MVP compatibility.
		if ( ! class_exists( __NAMESPACE__ . '\B2BSK_Blocks_Compat' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/core/class-b2bsk-blocks-compat.php';
		}
		B2BSK_Blocks_Compat::init();

		// Initialize admin class if in admin area.
		// Note: Admin class handles its own settings instantiation to prevent duplicates
		if ( is_admin() ) {
			$this->admin = new \B2BSalesKit\Admin\B2BSK_Admin();
		}

		// Initialize public class.
		if ( ! is_admin() || wp_doing_ajax() ) {
			$this->public = new \B2BSalesKit\Frontend\B2BSK_Public();
		}
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Use module manager system exclusively
		add_action( 'init', array( $this, 'initialize_active_modules' ), 5 );
		
		// Performance optimization hooks
		add_action( 'woocommerce_order_status_changed', array( 'B2BSalesKit\Core\B2BSK_Helper', 'update_user_spent_on_order_status_change' ), 10, 4 );
		
		// Add body classes.
		add_filter( 'body_class', array( $this, 'add_body_classes' ) );
		
		// Clear caches on specific actions.
		add_action( 'b2bsk_clear_caches', array( $this->helper, 'clear_plugin_transients' ) );
	}

	/**
	 * Initialize module manager.
	 */
	private function init_module_manager() {
		// Include the module manager and interface only if not already loaded
		if ( ! interface_exists( 'B2BSalesKit\Core\B2BSK_Module_Interface' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/core/interface-b2bsk-module.php';
		}
		
		if ( ! class_exists( 'B2BSK_Module_Manager' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/core/class-b2bsk-module-manager.php';
		}
		
		// Initialize the module manager
		$this->module_manager = B2BSK_Module_Manager::get_instance();
	}

	/**
	 * Initialize active modules via the module manager.
	 */
	public function initialize_active_modules() {
		
		if ( $this->module_manager ) {
			$this->module_manager->initialize_active_modules();
			
			// Store loaded modules for backward compatibility
			$this->modules = $this->module_manager->get_loaded_modules();
			
			
			/**
			 * Action fired after all modules are initialized via Module Manager.
			 * 
			 * This replaces the legacy b2bsk_modules_initialized action.
			 * 
			 * @param array $modules Loaded module instances.
			 */
			do_action( 'b2bsk_modules_initialized', $this->modules );
		} else {
		}
	}

	/**
	 * Run the plugin.
	 */
	public function run() {
		// Initialize migrations.
		$this->init_migrations();
		
		// Ensure modules are initialized immediately if we're past the init hook
		if ( did_action( 'init' ) ) {
			$this->initialize_active_modules();
		}
		
		// Hook for other components to initialize.
		do_action( 'b2bsk_core_loaded', $this );
	}

	/**
	 * Initialize migrations.
	 */
	private function init_migrations() {
		// Initialize quote migration system
		require_once B2B_SALES_KIT_DIR . 'includes/migrations/class-b2bsk-quote-migration.php';
		\B2BSalesKit\Migrations\B2BSK_Quote_Migration::init();
	}

	/**
	 * Add body classes for B2B context.
	 *
	 * @param array $classes Existing body classes.
	 * @return array Modified body classes.
	 */
	public function add_body_classes( $classes ) {
		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			
			// Add B2B user class.
			if ( $this->helper->is_b2b_user( $user_id ) ) {
				$classes[] = 'b2bsk-b2b-user';
				
				// Add group class.
				$group_id = $this->helper->get_user_group( $user_id );
				if ( $group_id ) {
					$classes[] = 'b2bsk-group-' . $group_id;
					
					// Add group slug class.
					$group = get_post( $group_id );
					if ( $group ) {
						$classes[] = 'b2bsk-group-' . $group->post_name;
					}
				}
				
				// Add account type class.
				if ( $this->helper->is_subaccount( $user_id ) ) {
					$classes[] = 'b2bsk-subaccount';
				} else {
					$classes[] = 'b2bsk-main-account';
				}
				
				// Add approval status class.
				if ( ! $this->helper->is_approved( $user_id ) ) {
					$classes[] = 'b2bsk-pending-approval';
				}
			} else {
				$classes[] = 'b2bsk-b2c-user';
			}
		} else {
			$classes[] = 'b2bsk-guest';
		}

		return $classes;
	}

	/**
	 * Get the helper instance.
	 *
	 * @return B2BSK_Helper
	 */
	public function get_helper() {
		return $this->helper;
	}

	/**
	 * Get the settings API instance.
	 *
	 * @return \B2BSalesKit\Admin\B2BSK_Settings|null
	 */
	public function get_settings_api() {
		// Get settings API from admin instance if available
		if ( $this->admin && method_exists( $this->admin, 'get_settings_api' ) ) {
			return $this->admin->get_settings_api();
		}
		
		return null;
	}


	/**
	 * Get a specific module instance.
	 *
	 * @param string $module_name The module name.
	 * @return object|null The module instance or null if not found.
	 */
	public function get_module( $module_name ) {
		// Use module manager first, then fall back to legacy array for compatibility
		if ( $this->module_manager ) {
			$module = $this->module_manager->get_module( $module_name );
			if ( $module ) {
				return $module;
			}
		}
		
		// Fallback to legacy modules array
		return isset( $this->modules[ $module_name ] ) ? $this->modules[ $module_name ] : null;
	}

	/**
	 * Get all loaded modules.
	 *
	 * @return array
	 */
	public function get_modules() {
		return $this->modules;
	}

	/**
	 * Get the admin instance.
	 *
	 * @return \B2BSalesKit\Admin\B2BSK_Admin|null
	 */
	public function get_admin() {
		return $this->admin;
	}

	/**
	 * Get the public instance.
	 *
	 * @return \B2BSalesKit\Frontend\B2BSK_Public|null
	 */
	public function get_public() {
		return $this->public;
	}

	/**
	 * Get the module manager instance.
	 *
	 * @return B2BSK_Module_Manager|null
	 */
	public function get_module_manager() {
		return $this->module_manager;
	}

	/**
	 * Get the email system manager instance.
	 *
	 * @return B2BSK_Email_System_Manager|null
	 */
	public function get_email_system_manager() {
		return $this->email_system_manager;
	}

	/**
	 * Magic getter for backwards compatibility.
	 *
	 * @param string $key Property name.
	 * @return mixed
	 */
	public function __get( $key ) {
		switch ( $key ) {
			case 'helper':
				return $this->get_helper();
			case 'modules':
				return (object) $this->modules;
			case 'admin':
				return $this->get_admin();
			case 'settings':
				return $this->get_settings_api();
			case 'module_manager':
				return $this->get_module_manager();
			default:
				return null;
		}
	}

	/**
	 * Initialize email system manager.
	 */
	private function init_email_system_manager() {
		require_once B2B_SALES_KIT_DIR . 'includes/core/class-b2bsk-email-system-manager.php';
		$this->email_system_manager = new B2BSK_Email_System_Manager();
		$this->email_system_manager->init();
	}

	/**
	 * Initialize gateway manager.
	 */
	private function init_gateway_manager() {
		require_once B2B_SALES_KIT_DIR . 'includes/gateways/class-b2bsk-gateway-manager.php';
		$this->gateway_manager = new B2BSK_Gateway_Manager();
	}

	/**
	 * Initialize the impersonation manager.
	 */
	private function init_impersonation_manager() {
		$this->impersonation_manager = new B2BSK_Impersonation_Manager();
	}

	/**
	 * Initialize the order data handler.
	 */
	private function init_order_data_handler() {
		require_once B2B_SALES_KIT_DIR . 'includes/core/class-b2bsk-order-data-handler.php';
		$this->order_data_handler = new B2BSK_Order_Data_Handler();
		$this->order_data_handler->init();
	}

	/**
	 * Get the impersonation manager.
	 *
	 * @return B2BSK_Impersonation_Manager
	 */
	public function get_impersonation_manager() {
		return $this->impersonation_manager;
	}

	/**
	 * Get the order data handler.
	 *
	 * @return B2BSK_Order_Data_Handler
	 */
	public function get_order_data_handler() {
		return $this->order_data_handler;
	}
}
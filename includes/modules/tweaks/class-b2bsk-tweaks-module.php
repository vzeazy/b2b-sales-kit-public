<?php
/**
 * Tweaks Module
 *
 * Provides small workflow enhancements and productivity features for B2B operations.
 * Implements a registry-based system for managing optional tweaks that can be enabled/disabled.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks;

use B2BSalesKit\Core\B2BSK_Module_Interface;
use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweaks_Registry;
use B2BSalesKit\Modules\Tweaks\Admin\B2BSK_Tweaks_Admin;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * B2BSK Tweaks Module Class
 *
 * Coordinates the Tweaks Module functionality including registration of core tweaks,
 * initialization of enabled tweaks, and integration with the admin interface.
 *
 * @since 1.0.0
 */
class B2BSK_Tweaks_Module implements B2BSK_Module_Interface {

	/**
	 * The tweaks registry instance.
	 *
	 * @var B2BSK_Tweaks_Registry
	 */
	private $registry;

	/**
	 * Constructor.
	 *
	 * Sets up the tweaks module registration.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		// Register with module manager
		add_action( 'b2bsk_register_modules', array( $this, 'register_with_manager' ) );
	}

	/**
	 * Initialize the tweaks module.
	 *
	 * Sets up the registry, registers core tweaks, allows third-party registration,
	 * initializes enabled tweaks, and sets up admin interface.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// Initialize the registry
		$this->registry = B2BSK_Tweaks_Registry::get_instance();

		// Register core tweaks
		$this->register_core_tweaks();

		// Allow third-party tweaks to register
		do_action( 'b2bsk_register_tweaks', $this->registry );

		// Initialize enabled tweaks
		$this->initialize_enabled_tweaks();

		// Set up admin interface
		if ( is_admin() ) {
			$admin = new B2BSK_Tweaks_Admin();
		}

		// Register module activation/deactivation hooks
		add_action( 'b2bsk_module_activated_tweaks', array( $this, 'on_module_activated' ) );
		add_action( 'b2bsk_module_deactivated_tweaks', array( $this, 'on_module_deactivated' ) );
	}

	/**
	 * Register core tweaks with the registry.
	 *
	 * Registers all core tweaks including Phase 1 and Phase 2 implementations:
	 * Phase 1: Guest-to-Account conversion, Random Order Salt, Admin Order Duplication, Admin Guest Conversion, Copy/Paste Address utility
	 * Phase 2: SKU to Draft Order, Enhanced B2B Payment Page, Admin Quick Switch, Order Tagging Automation
	 *
	 * @since 1.0.0
	 */
	private function register_core_tweaks() {
		$core_tweaks = array(
			// Phase 1 Tweaks
			'guest_to_account'        => 'B2BSalesKit\\Modules\\Tweaks\\Conversion\\Guest_To_Account',
			'random_order_salt'       => 'B2BSalesKit\\Modules\\Tweaks\\Ordering\\Random_Order_Salt',
			'admin_order_duplication' => 'B2BSalesKit\\Modules\\Tweaks\\Admin\\Admin_Order_Duplication',
			'admin_guest_conversion'  => 'B2BSalesKit\\Modules\\Tweaks\\Admin\\Admin_Guest_Conversion',
			'copy_paste_address'      => 'B2BSalesKit\\Modules\\Tweaks\\Utility\\Copy_Paste_Address',
			
			// Phase 2 Tweaks - Advanced B2B Workflow Enhancements
			'sku_to_draft_order'      => 'B2BSalesKit\\Modules\\Tweaks\\Admin\\SKU_To_Draft_Order',
			'enhanced_b2b_payment_page' => 'B2BSalesKit\\Modules\\Tweaks\\Ordering\\Enhanced_B2B_Payment_Page',
			'admin_quick_switch'      => 'B2BSalesKit\\Modules\\Tweaks\\Admin\\Admin_Quick_Switch',
			'order_tagging_automation' => 'B2BSalesKit\\Modules\\Tweaks\\Admin\\Order_Tagging_Automation',
			
			// Phase 3 Tweaks - Performance & UX Enhancements
			'order_search_autocomplete' => 'B2BSalesKit\\Modules\\Tweaks\\Admin\\Order_Search_Autocomplete',
			'product_list_admin_autocomplete' => 'B2BSalesKit\\Modules\\Tweaks\\Admin\\Product_List_Admin_Autocomplete',
			'admin_command_palette' => 'B2BSalesKit\\Modules\\Tweaks\\Admin\\Admin_Command_Palette',
		);

		foreach ( $core_tweaks as $id => $class ) {
			if ( class_exists( $class ) ) {
				$tweak_instance = new $class();
				if ( $tweak_instance->is_available() ) {
					$this->registry->register( $id, $tweak_instance );
				}
			} else {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( sprintf( 'B2B Sales Kit Tweak class "%s" not found for tweak "%s"', $class, $id ) );
				}
			}
		}
	}

	/**
	 * Initialize all enabled tweaks.
	 *
	 * Loops through all registered tweaks and initializes those that are enabled
	 * and have their dependencies met.
	 *
	 * @since 1.0.0
	 */
	private function initialize_enabled_tweaks() {
		$enabled_tweaks = get_option( 'b2b_sales_kit_tweaks_enabled', array() );
		$registered_tweaks = $this->registry->get_all_tweaks();

		foreach ( $registered_tweaks as $tweak_id => $tweak ) {
			$is_enabled = isset( $enabled_tweaks[ $tweak_id ] ) && $enabled_tweaks[ $tweak_id ] === 'yes';
			
			if ( $is_enabled && $tweak->is_available() ) {
				$tweak->init();
				
				// Allow filtering of tweak initialization
				do_action( 'b2bsk_tweak_initialized', $tweak_id, $tweak );
			}
		}
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @since 1.0.0
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'B2B Tweaks', 'b2b-sales-kit' );
	}

	/**
	 * Get the version of the module.
	 *
	 * @since 1.0.0
	 * @return string The version number.
	 */
	public function get_version() {
		return '1.0.0';
	}

	/**
	 * Get the dependencies of this module.
	 *
	 * The Tweaks Module has no hard dependencies on other modules,
	 * though individual tweaks may have their own requirements.
	 *
	 * @since 1.0.0
	 * @return array Array of module IDs that this module depends on.
	 */
	public function get_dependencies() {
		return array(); // No hard dependencies
	}

	/**
	 * Module activation hook.
	 *
	 * Called when the module is activated. Sets up default settings
	 * and ensures proper initialization.
	 *
	 * @since 1.0.0
	 */
	public function activate() {
		// Set default enabled tweaks (none enabled by default for safety)
		if ( false === get_option( 'b2b_sales_kit_tweaks_enabled' ) ) {
			update_option( 'b2b_sales_kit_tweaks_enabled', array() );
		}

		// Set default tweak settings
		if ( false === get_option( 'b2b_sales_kit_tweaks_settings' ) ) {
			update_option( 'b2b_sales_kit_tweaks_settings', array() );
		}

		// Clear any relevant caches
		$this->clear_tweaks_cache();
	}

	/**
	 * Module deactivation hook.
	 *
	 * Called when the module is deactivated. Performs cleanup tasks
	 * but preserves user settings for potential reactivation.
	 *
	 * @since 1.0.0
	 */
	public function deactivate() {
		// Clear caches
		$this->clear_tweaks_cache();

		// Note: We don't delete settings here in case user reactivates
		// Settings cleanup should be handled by uninstall routine
	}

	/**
	 * Handle module activation.
	 *
	 * Public method for handling module activation events.
	 *
	 * @since 1.0.0
	 */
	public function on_module_activated() {
		$this->activate();
	}

	/**
	 * Handle module deactivation.
	 *
	 * Public method for handling module deactivation events.
	 *
	 * @since 1.0.0
	 */
	public function on_module_deactivated() {
		$this->deactivate();
	}

	/**
	 * Clear tweaks-related caches.
	 *
	 * Clears any transients or object cache entries related to the tweaks system.
	 *
	 * @since 1.0.0
	 */
	private function clear_tweaks_cache() {
		// Clear any tweaks-related transients
		delete_transient( 'b2b_sales_kit_tweaks_registry' );
		delete_transient( 'b2b_sales_kit_enabled_tweaks' );

		// Clear object cache if available
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'tweaks_enabled', 'b2b_sales_kit' );
			wp_cache_delete( 'tweaks_settings', 'b2b_sales_kit' );
		}
	}

	/**
	 * Get the tweaks registry instance.
	 *
	 * Provides access to the registry for other parts of the system.
	 *
	 * @since 1.0.0
	 * @return B2BSK_Tweaks_Registry The registry instance.
	 */
	public function get_registry() {
		return $this->registry;
	}

	/**
	 * Check if a specific tweak is enabled.
	 *
	 * Utility method to check if a specific tweak is currently enabled.
	 *
	 * @since 1.0.0
	 * @param string $tweak_id The ID of the tweak to check.
	 * @return bool Whether the tweak is enabled.
	 */
	public function is_tweak_enabled( $tweak_id ) {
		$enabled_tweaks = get_option( 'b2b_sales_kit_tweaks_enabled', array() );
		return isset( $enabled_tweaks[ $tweak_id ] ) && $enabled_tweaks[ $tweak_id ] === 'yes';
	}

	/**
	 * Get settings for a specific tweak.
	 *
	 * Retrieves the settings array for a specific tweak.
	 *
	 * @since 1.0.0
	 * @param string $tweak_id The ID of the tweak.
	 * @return array The tweak's settings array.
	 */
	public function get_tweak_settings( $tweak_id ) {
		$all_settings = get_option( 'b2b_sales_kit_tweaks_settings', array() );
		return isset( $all_settings[ $tweak_id ] ) ? $all_settings[ $tweak_id ] : array();
	}

	/**
	 * Register with module manager.
	 *
	 * Registers this module with the B2B Sales Kit module manager.
	 *
	 * @since 1.0.0
	 * @param B2BSK_Module_Manager $module_manager The module manager instance.
	 */
	public function register_with_manager( $module_manager ) {
		$module_manager->register_module( 'tweaks', array(
			'name'         => 'B2B Tweaks',
			'description'  => 'Small workflow enhancements and productivity features for B2B operations.',
			'class'        => get_class( $this ),
			'file'         => __FILE__,
			'version'      => $this->get_version(),
			'core'         => false,
			'dependencies' => $this->get_dependencies(),
		) );
	}
}

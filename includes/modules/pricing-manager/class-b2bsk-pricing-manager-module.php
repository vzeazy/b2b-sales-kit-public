<?php
/**
 * B2B Sales Kit Pricing Manager Module
 *
 * @package B2BSalesKit
 * @subpackage PricingManager
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\PricingManager;

use B2BSalesKit\Core\B2BSK_Module_Interface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pricing Manager Module class.
 *
 * Provides unified pricing management interface for groups, customers, and B2C contexts.
 *
 * @since 1.0.0
 */
class B2BSK_Pricing_Manager_Module implements B2BSK_Module_Interface {

	/**
	 * Module ID.
	 *
	 * @var string
	 */
	protected $module_id = 'pricing_manager';

	/**
	 * Module name.
	 *
	 * @var string
	 */
	protected $module_name = 'Pricing Manager';

	/**
	 * Module version.
	 *
	 * @var string
	 */
	protected $module_version = '1.0.0';

	/**
	 * Admin instance.
	 *
	 * @var Admin\B2BSK_Pricing_Manager_Admin
	 */
	private $admin;

	/**
	 * Public instance.
	 *
	 * @var PricingManagerPublic\B2BSK_Pricing_Manager_Public
	 */
	private $public;

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Register this module with the module manager
		add_action( 'b2bsk_register_modules', array( $this, 'register_with_manager' ) );
	}

	/**
	 * Register module with the module manager.
	 *
	 * @param \B2BSalesKit\Core\B2BSK_Module_Manager $manager Module manager instance.
	 */
	public function register_with_manager( $manager ) {
		$manager->register_module( $this->module_id, array(
			'name'        => $this->module_name,
			'description' => 'Unified pricing management interface for groups, customers, and B2C contexts.',
			'class'       => get_class( $this ),
			'file'        => __FILE__,
			'version'     => $this->module_version,
			'core'        => true, // Make it a core module so it auto-activates
			'dependencies' => array(), // No dependencies
		) );
	}

	/**
	 * Initialize the module.
	 */
	public function init() {
		// Load dependencies
		$this->load_dependencies();

		// Always initialize admin for this module (it handles AJAX requests)
		$this->admin = new Admin\B2BSK_Pricing_Manager_Admin();

		// Initialize public
		$this->public = new PricingManagerPublic\B2BSK_Pricing_Manager_Public();
	}

	/**
	 * Load module dependencies.
	 */
	private function load_dependencies() {
		// API classes
		require_once $this->get_module_path() . 'api/class-b2bsk-pricing-context.php';
		require_once $this->get_module_path() . 'api/class-b2bsk-pricing-calculator.php';

		// Always load admin classes (needed for AJAX requests)
		require_once $this->get_module_path() . 'admin/class-b2bsk-pricing-manager-admin.php';
		require_once $this->get_module_path() . 'admin/class-b2bsk-pricing-interface-renderer.php';

		// Public classes  
		require_once $this->get_module_path() . 'public/class-b2bsk-pricing-manager-public.php';
	}

	/**
	 * Get module path.
	 *
	 * @return string Module path.
	 */
	private function get_module_path() {
		return plugin_dir_path( __FILE__ );
	}

	/**
	 * Get admin instance.
	 *
	 * @return Admin\B2BSK_Pricing_Manager_Admin|null
	 */
	public function get_admin() {
		return $this->admin;
	}

	/**
	 * Get public instance.
	 *
	 * @return PricingManagerPublic\B2BSK_Pricing_Manager_Public
	 */
	public function get_public() {
		return $this->public;
	}

	/**
	 * Render pricing interface for a given context.
	 *
	 * @param string $context_type Context type (group, customer, b2c).
	 * @param mixed  $context_id   Context ID.
	 * @param array  $options      Additional options.
	 */
	public function render_interface( $context_type, $context_id, $options = array() ) {
		if ( ! is_admin() || ! $this->admin ) {
			return;
		}

		$this->admin->render_pricing_interface( $context_type, $context_id, $options );
	}

	/**
	 * Get pricing data for a context.
	 *
	 * @param string $context_type Context type.
	 * @param mixed  $context_id   Context ID.
	 * @param array  $filters      Filters to apply.
	 * @return array Pricing data.
	 */
	public function get_pricing_data( $context_type, $context_id, $filters = array() ) {
		if ( ! is_admin() || ! $this->admin ) {
			return array();
		}

		return $this->admin->get_pricing_data( $context_type, $context_id, $filters );
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return $this->module_name;
	}

	/**
	 * Get the version of the module.
	 *
	 * @return string The version number.
	 */
	public function get_version() {
		return $this->module_version;
	}

	/**
	 * Get the dependencies of this module.
	 *
	 * @return array Array of module IDs that this module depends on.
	 */
	public function get_dependencies() {
		return array(); // No dependencies for now
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		// No specific activation tasks needed
	}

	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		// Clear any caches
		if ( function_exists( 'B2BSalesKit\Core\B2BSK_Helper::clear_plugin_transients' ) ) {
			\B2BSalesKit\Core\B2BSK_Helper::clear_plugin_transients();
		}
	}
}

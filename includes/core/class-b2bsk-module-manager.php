<?php
namespace B2BSalesKit\Core;

/**
 * B2BSK Module Manager
 *
 * Central registry and controller for all modules in the B2BSK system.
 * Handles module registration, activation/deactivation, dependency resolution,
 * and conditional loading.
 *
 * @package    B2BSalesKit
 * @subpackage Core
 * @since      1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class B2BSK_Module_Manager
 *
 * Manages the modular architecture system for B2BSK
 *
 * @since 1.0.0
 */
class B2BSK_Module_Manager {

    /**
     * Singleton instance
     *
     * @since 1.0.0
     * @var B2BSK_Module_Manager
     */
    private static $instance;

    /**
     * Registered modules registry
     *
     * @since 1.0.0
     * @var array
     */
    private $registered_modules = array();

    /**
     * Active modules status
     *
     * @since 1.0.0
     * @var array
     */
    private $active_modules = array();

    /**
     * Loaded module instances
     *
     * @since 1.0.0
     * @var array
     */
    private $loaded_modules = array();

    /**
     * Module load order based on dependencies
     *
     * @since 1.0.0
     * @var array
     */
    private $load_order = array();

    /**
     * Module status tracking
     *
     * @since 1.0.0
     * @var array
     */
    private $module_status = array();

    /**
     * Debug logging enabled flag
     *
     * @since 1.0.0
     * @var bool
     */
    private $debug_enabled = false;

    /**
     * Get singleton instance
     *
     * @since 1.0.0
     * @return B2BSK_Module_Manager
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     *
     * @since 1.0.0
     */
    private function __construct() {
        // Enable debug logging if WP_DEBUG is on
        $this->debug_enabled = defined( 'WP_DEBUG' ) && WP_DEBUG;
        
        $this->register_core_modules();
        $this->load_active_modules_setting();
        $this->ensure_core_modules_activated();
        $this->setup_hooks();
    }

    /**
     * Setup WordPress hooks
     *
     * @since 1.0.0
     */
    private function setup_hooks() {
        // Allow external modules to register themselves
        do_action( 'b2bsk_register_modules', $this );
        
        // The optional Cache Accelerator owns safe defaults even while inactive;
        // its runtime hooks are still installed only by its active module init.
        $accelerator_file = B2B_SALES_KIT_DIR . 'includes/modules/cache-accelerator/class-b2bsk-cache-accelerator-module.php';
        if ( isset( $this->registered_modules['cache_accelerator'] ) && file_exists( $accelerator_file ) ) {
            require_once $accelerator_file;
            if ( class_exists( '\\B2BSalesKit\\Modules\\CacheAccelerator\\B2BSK_Cache_Accelerator_Module' ) ) {
                \B2BSalesKit\Modules\CacheAccelerator\B2BSK_Cache_Accelerator_Module::bootstrap_defaults();
            }
        }

        // Calculate load order after all modules are registered
        add_action( 'init', array( $this, 'calculate_load_order' ), 1 );
    }

    /**
     * Register core modules
     *
     * @since 1.0.0
     */
    private function register_core_modules() {
        $core_modules = array(
            'groups' => array(
                'name'         => 'Customer Groups',
                'description'  => 'Create and manage B2B customer groups with pricing controls.',
                'class'        => '\B2BSalesKit\Modules\Groups\B2BSK_Groups_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/groups/class-b2bsk-groups-module.php',
                'version'      => '1.0.0',
                'core'         => true,
                'dependencies' => array(),
            ),
            'registration_roles' => array(
                'name'         => 'Registration Roles',
                'description'  => 'Create and manage custom registration roles and workflows.',
                'class'        => '\B2BSalesKit\Modules\Registration\B2BSK_Registration_Roles_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/registration/class-b2bsk-registration-roles-module.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array( 'groups' ),
            ),
            'dynamic_rules' => array(
                'name'         => 'Dynamic Pricing & Rules',
                'description'  => 'Advanced pricing rules, discounts, and cart conditions for B2B customers.',
                'class'        => '\B2BSalesKit\Modules\DynamicRules\B2BSK_Dynamic_Rules_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/dynamic-rules/class-b2bsk-dynamic-rules-module.php',
                'version'      => '1.0.0',
                'core'         => true,
                'dependencies' => array( 'groups' ),
            ),
            'cache_accelerator' => array(
                'name'         => 'Cache Accelerator',
                'description'  => 'Safe, optional object-cache acceleration for reusable B2B pricing and visibility inputs.',
                'class'        => '\\B2BSalesKit\\Modules\\CacheAccelerator\\B2BSK_Cache_Accelerator_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/cache-accelerator/class-b2bsk-cache-accelerator-module.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array( 'groups', 'dynamic_rules' ),
            ),
            'visibility' => array(
                'name'         => 'Visibility & Access Control',
                'description'  => 'Control product visibility, payment methods, and access controls for different user types.',
                'class'        => '\B2BSalesKit\Modules\Visibility\B2BSK_Visibility_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/visibility/class-b2bsk-visibility-module.php',
                'version'      => '1.0.0',
                'core'         => true,
                'dependencies' => array( 'groups' ),
            ),
            'offers' => array(
                'name'         => 'Special Offers & Promotions',
                'description'  => 'Create and manage targeted offers and promotions for B2B customers.',
                'class'        => '\B2BSalesKit\Modules\Offers\B2BSK_Module_Offers',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/offers/class-b2bsk-module-offers.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array( 'groups' ),
            ),
            'tools' => array(
                'name'         => 'Import/Export Tools',
                'description'  => 'Data import/export tools and system diagnostics for B2B management.',
                'class'        => '\B2BSalesKit\Modules\Tools\B2BSK_Tools_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/tools/class-b2bsk-tools-module.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array(),
            ),
            'shortcodes' => array(
                'name'         => 'Shortcodes',
                'description'  => 'B2B shortcodes for content visibility and functionality.',
                'class'        => '\B2BSalesKit\Shortcodes\B2BSK_Shortcodes_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/shortcodes/class-b2bsk-module-shortcodes.php',
                'version'      => '1.0.0',
                'core'         => true,
                'dependencies' => array(),
            ),
            'quotes' => array(
                'name'         => 'Quote System',
                'description'  => 'Quote request system with quote templates and cart integration.',
                'class'        => '\B2BSalesKit\Modules\Quotes\B2BSK_Quotes_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/quotes/class-b2bsk-quotes-module.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array( 'groups' ),
            ),
            'subaccounts' => array(
                'name'         => 'Subaccounts',
                'description'  => 'Create and manage subaccounts for B2B customers.',
                'class'        => '\B2BSalesKit\Modules\Subaccounts\B2BSK_Subaccounts_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/subaccounts/class-b2bsk-subaccounts-module.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array( 'groups' ),
            ),
            'bulkorder' => array(
                'name'         => 'Bulk Order Form',
                'description'  => 'Bulk ordering functionality with multiple themes and product search.',
                'class'        => '\B2BSalesKit\Modules\BulkOrder\B2BSK_BulkOrder_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/bulkorder/class-b2bsk-module-bulkorder.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array(),
            ),
            'purchaselists' => array(
                'name'         => 'Purchase Lists',
                'description'  => 'Save and manage purchase lists for repeat orders and easy reordering.',
                'class'        => '\B2BSalesKit\Modules\PurchaseLists\B2BSK_PurchaseLists_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/purchaselists/class-b2bsk-module-purchaselists.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array(),
            ),
            'dashboard' => array(
                'name'         => 'Dashboard',
                'description'  => 'B2B-specific dashboard with analytics, charts, and module management interface.',
                'class'        => '\B2BSalesKit\Modules\Dashboard\B2BSK_Dashboard_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/dashboard/class-b2bsk-dashboard-module.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array(),
            ),
            'product_quantity_rules' => array(
                'name'         => 'Product Quantity Rules',
                'description'  => 'Set minimum, maximum, and step quantity rules for products per user group.',
                'class'        => '\B2BSalesKit\Modules\ProductQuantityRules\B2BSK_Module_Product_Quantity_Rules',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/product-quantity-rules/class-b2bsk-module-product-quantity-rules.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array( 'groups' ),
            ),
            'reorder' => array(
                'name'         => 'Quick Re-order Pad',
                'description'  => 'Live Order Pad for rapid B2B re-ordering from purchase history.',
                'class'        => '\B2BSalesKit\Modules\Reorder\B2BSK_Module_Reorder',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/reorder/class-b2bsk-module-reorder.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array( 'groups' ),
            ),
            'customers' => array(
                'name'         => 'Customer Management',
                'description'  => 'Centralized customer management with command center interface for admin order creation and customer oversight.',
                'class'        => '\B2BSalesKit\Modules\Customers\B2BSK_Customers_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/customers/class-b2bsk-customers-module.php',
                'version'      => '1.0.0',
                'core'         => true, // Core module for customer management
                'dependencies' => array( 'groups' ),
            ),
            'quickorder' => array(
                'name'         => 'Quick Order Pad',
                'description'  => 'A high-speed, modern interface for bulk ordering with React-powered virtualized product grids.',
                'class'        => '\B2BSalesKit\Modules\QuickOrder\B2BSK_Module_QuickOrder',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/quickorder/class-b2bsk-module-quickorder.php',
                'version'      => '1.0.0',
                'core'         => true, // Make it a core module so settings always work
                'dependencies' => array( 'customers', 'dynamic_rules' ), // Now depends on customers instead of groups
            ),
            'integrations' => array(
                'name'         => 'Third-Party Integrations',
                'description'  => 'Connects B2B Sales Kit with other plugins like multi-currency and PDF invoices.',
                'class'        => '\B2BSalesKit\Modules\Integrations\B2BSK_Integrations_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/integrations/class-b2bsk-integrations-module.php',
                'version'      => '1.0.0',
                'core'         => false,
                'dependencies' => array(),
            ),
            'custom_fields' => array(
                'name'         => 'Custom Fields',
                'description'  => 'Unified custom fields system for registration, checkout, and quote forms.',
                'class'        => 'B2BSalesKit\\Modules\\CustomFields\\B2BSK_Custom_Fields_Module',
                'file'         => B2B_SALES_KIT_DIR . 'includes/modules/custom-fields/class-b2bsk-custom-fields-module.php',
                'version'      => '1.0.0',
                'core'         => true, // Make it core so it's always available
                'dependencies' => array(),
            ),
        );

        foreach ( $core_modules as $id => $properties ) {
            $this->register_module( $id, $properties );
        }
    }

    /**
     * Load active modules setting from database
     *
     * @since 1.0.0
     */
    private function load_active_modules_setting() {
        $this->active_modules = get_option( 'b2b_sales_kit_active_modules', array() );

        // On first install, enable all core modules by default
        if ( false === get_option( 'b2b_sales_kit_active_modules' ) ) {
            $this->active_modules = array();
            foreach ( $this->registered_modules as $id => $properties ) {
                if ( ! empty( $properties['core'] ) ) {
                    $this->active_modules[ $id ] = 'yes';
                }
            }
            update_option( 'b2b_sales_kit_active_modules', $this->active_modules );
        }
    }

    /**
     * Ensure all core modules are activated
     *
     * This method runs on every load to ensure that core modules
     * are activated even on existing installations.
     *
     * @since 1.0.0
     */
    private function ensure_core_modules_activated() {
        $updated = false;
        
        foreach ( $this->registered_modules as $id => $properties ) {
            if ( ! empty( $properties['core'] ) && ! $this->is_module_active( $id ) ) {
                $this->active_modules[ $id ] = 'yes';
                $updated = true;
                
                $this->log( 'info', sprintf( 'Auto-activated core module: %s', $id ) );
            }
        }
        
        if ( $updated ) {
            update_option( 'b2b_sales_kit_active_modules', $this->active_modules );
        }
    }

    /**
     * Register a module
     *
     * @since 1.0.0
     * @param string $id         Module ID
     * @param array  $properties Module properties
     * @return bool True on success, false on failure
     */
    public function register_module( $id, $properties ) {
        // Validate required properties
        $required = array( 'name', 'description', 'class', 'file', 'version' );
        foreach ( $required as $prop ) {
            if ( empty( $properties[ $prop ] ) ) {
                $this->log( 'error', sprintf( 'Module registration failed: missing required property "%s"', $prop ), array( 'module_id' => $id ) );
                return false;
            }
        }

        // Set defaults
        $properties = wp_parse_args( $properties, array(
            'core'         => false,
            'premium'      => false,
            'dependencies' => array(),
        ) );

        $this->registered_modules[ $id ] = $properties;
        
        $this->log( 'debug', sprintf( 'Module registered: %s', $id ), array(
            'name' => $properties['name'],
            'core' => $properties['core'],
            'dependencies' => $properties['dependencies'],
        ) );
        
        return true;
    }

    /**
     * Reconcile module states through the lifecycle API.
     *
     * @param array $desired_states Module IDs mapped to yes/no.
     * @return true|WP_Error True or the first lifecycle error.
     */
    public function reconcile_active_modules( $desired_states ) {
        if ( ! is_array( $desired_states ) ) {
            return new WP_Error( 'invalid_module_states', __( 'Invalid module state payload.', 'b2b-sales-kit' ) );
        }
        foreach ( $this->registered_modules as $id => $data ) {
            if ( ! empty( $data['core'] ) ) { $desired_states[ $id ] = 'yes'; }
        }
        foreach ( $desired_states as $id => $state ) {
            if ( ! isset( $this->registered_modules[ $id ] ) || ! in_array( $state, array( 'yes', 'no' ), true ) ) {
                return new WP_Error( 'invalid_module_state', __( 'Invalid module state.', 'b2b-sales-kit' ) );
            }
            if ( 'yes' === $state ) {
                foreach ( (array) $this->registered_modules[ $id ]['dependencies'] as $dependency ) {
                    if ( 'yes' !== ( isset( $desired_states[ $dependency ] ) ? $desired_states[ $dependency ] : 'no' ) ) {
                        return new WP_Error( 'missing_dependency', sprintf( __( 'Cannot activate module. Dependency "%s" is not active.', 'b2b-sales-kit' ), $dependency ) );
                    }
                }
            }
        }
        foreach ( array_reverse( $this->load_order ) as $id ) {
            if ( isset( $this->registered_modules[ $id ] ) && $this->is_module_active( $id ) && 'yes' !== ( isset( $desired_states[ $id ] ) ? $desired_states[ $id] : 'no' ) ) {
                $result = $this->deactivate_module( $id );
                if ( is_wp_error( $result ) ) { return $result; }
            }
        }
        foreach ( $this->load_order as $id ) {
            if ( isset( $this->registered_modules[ $id ] ) && ! $this->is_module_active( $id ) && 'yes' === ( isset( $desired_states[ $id ] ) ? $desired_states[ $id] : 'no' ) ) {
                $result = $this->activate_module( $id );
                if ( is_wp_error( $result ) ) { return $result; }
            }
        }
        return true;
    }

    /**
     * Get all registered modules
     *
     * @since 1.0.0
     * @return array Registered modules
     */
    public function get_registered_modules() {
        return $this->registered_modules;
    }

    /**
     * Check if a module is active
     *
     * @since 1.0.0
     * @param string $id Module ID
     * @return bool True if active, false otherwise
     */
    public function is_module_active( $id ) {
        return isset( $this->active_modules[ $id ] ) && $this->active_modules[ $id ] === 'yes';
    }

    /**
     * Activate a module
     *
     * @since 1.0.0
     * @param string $id Module ID
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public function activate_module( $id ) {
        $this->log( 'info', sprintf( 'Attempting to activate module: %s', $id ) );
        
        if ( ! isset( $this->registered_modules[ $id ] ) ) {
            $error = new WP_Error( 'module_not_found', __( 'Module not found.', 'b2b-sales-kit' ) );
            $this->log( 'error', sprintf( 'Module activation failed: %s', $error->get_error_message() ), array( 'module_id' => $id ) );
            return $error;
        }

        // Check dependencies
        $dependencies = $this->registered_modules[ $id ]['dependencies'];
        foreach ( $dependencies as $dependency ) {
            if ( ! $this->is_module_active( $dependency ) ) {
                $error = new WP_Error( 'missing_dependency', 
                    sprintf( __( 'Cannot activate module. Dependency "%s" is not active.', 'b2b-sales-kit' ), $dependency ) 
                );
                $this->log( 'error', sprintf( 'Module activation failed: %s', $error->get_error_message() ), array( 
                    'module_id' => $id,
                    'missing_dependency' => $dependency,
                ) );
                return $error;
            }
        }

        $this->active_modules[ $id ] = 'yes';
        update_option( 'b2b_sales_kit_active_modules', $this->active_modules );

        // Run activation hook if module is loaded
        if ( isset( $this->loaded_modules[ $id ] ) ) {
            $module = $this->loaded_modules[ $id ];
            if ( method_exists( $module, 'activate' ) ) {
                $this->log( 'debug', sprintf( 'Running activation hook for module: %s', $id ) );
                $module->activate();
            }
        }

        // Flush rewrite rules to ensure custom endpoints are registered
        flush_rewrite_rules();
        $this->log( 'debug', 'Rewrite rules flushed after module activation' );

        $this->log( 'info', sprintf( 'Module activated successfully: %s', $id ) );
        do_action( 'b2bsk_module_activated', $id );
        return true;
    }

    /**
     * Deactivate a module
     *
     * @since 1.0.0
     * @param string $id Module ID
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public function deactivate_module( $id ) {
        $this->log( 'info', sprintf( 'Attempting to deactivate module: %s', $id ) );
        
        if ( ! isset( $this->registered_modules[ $id ] ) ) {
            $error = new WP_Error( 'module_not_found', __( 'Module not found.', 'b2b-sales-kit' ) );
            $this->log( 'error', sprintf( 'Module deactivation failed: %s', $error->get_error_message() ), array( 'module_id' => $id ) );
            return $error;
        }

        // Don't allow deactivating core modules
        if ( ! empty( $this->registered_modules[ $id ]['core'] ) ) {
            $error = new WP_Error( 'core_module', __( 'Core modules cannot be deactivated.', 'b2b-sales-kit' ) );
            $this->log( 'warning', sprintf( 'Attempted to deactivate core module: %s', $id ) );
            return $error;
        }

        // Check if other active modules depend on this one
        $dependents = $this->get_dependents( $id );
        if ( ! empty( $dependents ) ) {
            $error = new WP_Error( 'has_dependents', 
                sprintf( __( 'Cannot deactivate module. Other modules depend on it: %s', 'b2b-sales-kit' ), 
                    implode( ', ', $dependents ) ) 
            );
            $this->log( 'error', sprintf( 'Module deactivation failed: %s', $error->get_error_message() ), array(
                'module_id' => $id,
                'dependents' => $dependents,
            ) );
            return $error;
        }

        // Run deactivation hook if module is loaded
        if ( isset( $this->loaded_modules[ $id ] ) ) {
            $module = $this->loaded_modules[ $id ];
            if ( method_exists( $module, 'deactivate' ) ) {
                $this->log( 'debug', sprintf( 'Running deactivation hook for module: %s', $id ) );
                $module->deactivate();
            }
        }

        $this->active_modules[ $id ] = 'no';
        update_option( 'b2b_sales_kit_active_modules', $this->active_modules );

        // Flush rewrite rules to remove custom endpoints
        flush_rewrite_rules();
        $this->log( 'debug', 'Rewrite rules flushed after module deactivation' );

        $this->log( 'info', sprintf( 'Module deactivated successfully: %s', $id ) );
        do_action( 'b2bsk_module_deactivated', $id );
        return true;
    }

    /**
     * Get modules that depend on the specified module
     *
     * @since 1.0.0
     * @param string $id Module ID
     * @return array Array of dependent module IDs
     */
    private function get_dependents( $id ) {
        $dependents = array();
        foreach ( $this->registered_modules as $module_id => $properties ) {
            if ( $this->is_module_active( $module_id ) && in_array( $id, $properties['dependencies'] ) ) {
                $dependents[] = $module_id;
            }
        }
        return $dependents;
    }

    /**
     * Calculate module load order based on dependencies
     *
     * @since 1.0.0
     */
    public function calculate_load_order() {
        $this->load_order = $this->topological_sort( $this->registered_modules );
    }

    /**
     * Topological sort for dependency resolution
     *
     * @since 1.0.0
     * @param array $modules Modules to sort
     * @return array Sorted module IDs
     */
    private function topological_sort( $modules ) {
        $sorted = array();
        $visited = array();
        $visiting = array();

        foreach ( array_keys( $modules ) as $module_id ) {
            if ( ! isset( $visited[ $module_id ] ) ) {
                $this->visit_module( $module_id, $modules, $visited, $visiting, $sorted );
            }
        }

        return $sorted;
    }

    /**
     * Visit module for topological sort
     *
     * @since 1.0.0
     * @param string $module_id Module ID
     * @param array  $modules   All modules
     * @param array  $visited   Visited modules
     * @param array  $visiting  Currently visiting modules
     * @param array  $sorted    Sorted result
     */
    private function visit_module( $module_id, $modules, &$visited, &$visiting, &$sorted ) {
        if ( isset( $visiting[ $module_id ] ) ) {
            // Circular dependency detected
            $this->log( 'error', sprintf( 'Circular dependency detected involving module: %s', $module_id ), array(
                'visiting' => array_keys( $visiting ),
            ) );
            return;
        }

        if ( isset( $visited[ $module_id ] ) ) {
            return;
        }

        $visiting[ $module_id ] = true;

        if ( isset( $modules[ $module_id ]['dependencies'] ) ) {
            foreach ( $modules[ $module_id ]['dependencies'] as $dependency ) {
                if ( isset( $modules[ $dependency ] ) ) {
                    $this->visit_module( $dependency, $modules, $visited, $visiting, $sorted );
                }
            }
        }

        unset( $visiting[ $module_id ] );
        $visited[ $module_id ] = true;
        $sorted[] = $module_id;
    }

    /**
     * Initialize active modules
     *
     * @since 1.0.0
     */
    public function initialize_active_modules() {
        $this->log( 'info', sprintf( 'Initializing active modules. Load order: %s', implode( ', ', $this->load_order ) ) );
        
        foreach ( $this->load_order as $module_id ) {
            if ( $this->is_module_active( $module_id ) ) {
                $this->log( 'info', sprintf( 'Loading active module: %s', $module_id ) );
                $this->load_module( $module_id );
            } else {
                $this->log( 'debug', sprintf( 'Skipping inactive module: %s', $module_id ) );
            }
        }

        $this->log( 'info', sprintf( 'Completed module initialization. Loaded modules: %s', implode( ', ', array_keys( $this->loaded_modules ) ) ) );
        do_action( 'b2bsk_modules_initialized', $this->loaded_modules );
    }

    /**
     * Load a specific module
     *
     * @since 1.0.0
     * @param string $module_id Module ID
     * @return bool True on success, false on failure
     */
    private function load_module( $module_id ) {
        $this->log( 'debug', sprintf( 'Loading module: %s', $module_id ) );
        
        if ( ! isset( $this->registered_modules[ $module_id ] ) ) {
            $this->log( 'error', sprintf( 'Cannot load module: not registered - %s', $module_id ) );
            $this->module_status[ $module_id ] = array(
                'code'    => 'not_registered',
                'message' => __( 'Module not registered', 'b2b-sales-kit' ),
                'errors'  => array( 'Module ID not found in registry' ),
            );
            return false;
        }

        $module_data = $this->registered_modules[ $module_id ];

        // Check if file exists
        if ( ! file_exists( $module_data['file'] ) ) {
            $this->log( 'error', sprintf( 'Module file not found: %s', $module_data['file'] ), array( 'module_id' => $module_id ) );
            $this->module_status[ $module_id ] = array(
                'code'    => 'file_not_found',
                'message' => __( 'Module file not found', 'b2b-sales-kit' ),
                'errors'  => array( sprintf( 'File not found: %s', $module_data['file'] ) ),
            );
            return false;
        }

        // Include the module file
        require_once $module_data['file'];

        // Check if class exists
        if ( ! class_exists( $module_data['class'] ) ) {
            $this->log( 'error', sprintf( 'Module class not found: %s', $module_data['class'] ), array( 'module_id' => $module_id ) );
            $this->module_status[ $module_id ] = array(
                'code'    => 'class_not_found',
                'message' => __( 'Module class not found', 'b2b-sales-kit' ),
                'errors'  => array( sprintf( 'Class not found: %s', $module_data['class'] ) ),
            );
            return false;
        }

        // Instantiate the module
        try {
            $module_instance = new $module_data['class']();
            
            // Initialize the module
            if ( method_exists( $module_instance, 'init' ) ) {
                $this->log( 'debug', sprintf( 'Initializing module: %s', $module_id ) );
                $module_instance->init();
            }

            $this->loaded_modules[ $module_id ] = $module_instance;
            $this->module_status[ $module_id ] = array(
                'code'    => 'active',
                'message' => __( 'Module is active and loaded', 'b2b-sales-kit' ),
                'errors'  => array(),
            );
            
            $this->log( 'info', sprintf( 'Module loaded successfully: %s', $module_id ) );
            return true;

        } catch ( Exception $e ) {
            $this->log( 'error', sprintf( 'Error loading module %s: %s', $module_id, $e->getMessage() ) );
            $this->module_status[ $module_id ] = array(
                'code'    => 'load_error',
                'message' => __( 'Error loading module', 'b2b-sales-kit' ),
                'errors'  => array( $e->getMessage() ),
            );
            return false;
        }
    }

    /**
     * Get a loaded module instance
     *
     * @since 1.0.0
     * @param string $module_id Module ID
     * @return object|null Module instance or null if not loaded
     */
    public function get_module( $module_id ) {
        return isset( $this->loaded_modules[ $module_id ] ) ? $this->loaded_modules[ $module_id ] : null;
    }

    /**
     * Get all loaded modules
     *
     * @since 1.0.0
     * @return array Loaded module instances
     */
    public function get_loaded_modules() {
        return $this->loaded_modules;
    }

    /**
     * Check if dependencies are satisfied for a module
     *
     * @since 1.0.0
     * @param string $module_id Module ID
     * @return bool True if dependencies satisfied, false otherwise
     */
    public function are_dependencies_satisfied( $module_id ) {
        if ( ! isset( $this->registered_modules[ $module_id ] ) ) {
            return false;
        }

        $dependencies = $this->registered_modules[ $module_id ]['dependencies'];
        foreach ( $dependencies as $dependency ) {
            if ( ! $this->is_module_active( $dependency ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Log a module manager event
     *
     * @since 1.0.0
     * @param string $level   Log level (debug, info, warning, error)
     * @param string $message Log message
     * @param array  $context Additional context data
     */
    private function log( $level, $message, $context = array() ) {
        $level = strtolower( (string) $level );

        // Keep WP-CLI output clean: suppress noisy runtime lifecycle logs.
        if ( defined( 'WP_CLI' ) && WP_CLI && in_array( $level, array( 'debug', 'info' ), true ) ) {
            return;
        }

        // Outside WP-CLI, only emit verbose logs when debug is enabled.
        if ( ! $this->debug_enabled && in_array( $level, array( 'debug', 'info' ), true ) ) {
            return;
        }

        $log_entry = sprintf(
            '[B2B Sales Kit Module Manager] [%s] %s',
            strtoupper( $level ),
            $message
        );

        if ( ! empty( $context ) ) {
            $log_entry .= ' | Context: ' . wp_json_encode( $context );
        }

        error_log( $log_entry );

        // Also log to WooCommerce logger if available
        if ( class_exists( 'WC_Logger' ) ) {
            $logger = wc_get_logger();
            $logger->log( $level, $message, array( 'source' => 'b2bsk-modules' ) );
        }
    }

    /**
     * Get module information
     *
     * @since 1.0.0
     * @param string $module_id Module ID
     * @return array|null Module information or null if not found
     */
    public function get_module_info( $module_id ) {
        if ( ! isset( $this->registered_modules[ $module_id ] ) ) {
            return null;
        }

        $info = $this->registered_modules[ $module_id ];
        $info['id'] = $module_id;
        $info['active'] = $this->is_module_active( $module_id );
        $info['loaded'] = isset( $this->loaded_modules[ $module_id ] );
        $info['dependencies_satisfied'] = $this->are_dependencies_satisfied( $module_id );
        $info['status'] = $this->get_module_status( $module_id );

        return $info;
    }

    /**
     * Get module status details
     *
     * @since 1.0.0
     * @param string $module_id Module ID
     * @return array Status information
     */
    public function get_module_status( $module_id ) {
        if ( isset( $this->module_status[ $module_id ] ) ) {
            return $this->module_status[ $module_id ];
        }

        // Default status
        $status = array(
            'code'    => 'unknown',
            'message' => __( 'Module status unknown', 'b2b-sales-kit' ),
            'errors'  => array(),
        );

        if ( ! isset( $this->registered_modules[ $module_id ] ) ) {
            $status['code'] = 'not_registered';
            $status['message'] = __( 'Module not registered', 'b2b-sales-kit' );
        } elseif ( isset( $this->loaded_modules[ $module_id ] ) ) {
            $status['code'] = 'active';
            $status['message'] = __( 'Module is active and loaded', 'b2b-sales-kit' );
        } elseif ( $this->is_module_active( $module_id ) ) {
            $status['code'] = 'active_not_loaded';
            $status['message'] = __( 'Module is active but not loaded', 'b2b-sales-kit' );
        } else {
            $status['code'] = 'inactive';
            $status['message'] = __( 'Module is inactive', 'b2b-sales-kit' );
        }

        return $status;
    }

    /**
     * Get missing dependencies for a module
     *
     * @since 1.0.0
     * @param string $module_id Module ID
     * @return array Array of missing dependency IDs
     */
    public function get_missing_dependencies( $module_id ) {
        if ( ! isset( $this->registered_modules[ $module_id ] ) ) {
            return array();
        }

        $missing = array();
        $dependencies = $this->registered_modules[ $module_id ]['dependencies'];
        
        foreach ( $dependencies as $dependency ) {
            if ( ! $this->is_module_active( $dependency ) ) {
                $missing[] = $dependency;
            }
        }

        return $missing;
    }

    /**
     * Batch activate modules
     *
     * @since 1.0.0
     * @param array $module_ids Array of module IDs to activate
     * @return array Results array with success/error for each module
     */
    public function batch_activate_modules( $module_ids ) {
        $results = array();

        foreach ( $module_ids as $module_id ) {
            $result = $this->activate_module( $module_id );
            $results[ $module_id ] = array(
                'success' => ! is_wp_error( $result ),
                'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'Module activated successfully', 'b2b-sales-kit' ),
            );
        }

        return $results;
    }

    /**
     * Batch deactivate modules
     *
     * @since 1.0.0
     * @param array $module_ids Array of module IDs to deactivate
     * @return array Results array with success/error for each module
     */
    public function batch_deactivate_modules( $module_ids ) {
        $results = array();

        foreach ( $module_ids as $module_id ) {
            $result = $this->deactivate_module( $module_id );
            $results[ $module_id ] = array(
                'success' => ! is_wp_error( $result ),
                'message' => is_wp_error( $result ) ? $result->get_error_message() : __( 'Module deactivated successfully', 'b2b-sales-kit' ),
            );
        }

        return $results;
    }
}

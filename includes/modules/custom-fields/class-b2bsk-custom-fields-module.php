<?php
/**
 * Unified Custom Fields Module
 * 
 * Consolidates checkout fields, registration fields, and quote fields
 * into a single, context-aware field management system.
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields
 */

namespace B2BSalesKit\Modules\CustomFields;

use B2BSalesKit\Core\B2BSK_Module_Interface;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Main Custom Fields Module Class
 */
class B2BSK_Custom_Fields_Module implements B2BSK_Module_Interface {

    /**
     * Registered field contexts
     * @var array
     */
    private $contexts = [];

    /**
     * Field manager instance
     * @var B2BSK_Field_Manager
     */
    private $field_manager;

    /**
     * Group manager instance
     * @var B2BSK_Field_Group_Manager
     */
    private $group_manager;

    /**
     * Admin handler instance
     * @var B2BSK_Custom_Fields_Admin
     */
    private $admin;
    
    /**
     * Unified admin interface instance
     * @var B2BSK_Custom_Fields_Unified_Admin
     */
    private $unified_admin;

    /**
     * Frontend handler instance
     * @var B2BSK_Custom_Fields_Frontend
     */
    private $frontend;

    /**
     * Constructor
     */
    public function __construct() {
        // Module will be initialized via the init() method called by module manager
    }

    /**
     * Get the human-readable name of the module
     * 
     * @return string
     */
    public function get_name() {
        return __( 'Custom Fields', 'b2b-sales-kit' );
    }

    /**
     * Get the version of the module
     * 
     * @return string
     */
    public function get_version() {
        return '1.0.0';
    }

    /**
     * Module identifier
     * @return string
     */
    public function get_module_name() {
        return 'custom_fields';
    }

    /**
     * Initialize the module
     */
    public function init() {
        // Load core classes
        $this->load_core_classes();
        
        // Register contexts
        $this->register_contexts();
        
        // Initialize core components
        $this->field_manager = new \B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Manager();
        $this->group_manager = new \B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Group_Manager();
        
        // Initialize admin or frontend
        if (is_admin()) {
            // Initialize unified admin interface - use admin_menu hook to ensure parent menu exists
            add_action('admin_menu', [$this, 'init_unified_admin'], 99);
            
            // Also initialize on init for AJAX requests (admin_menu doesn't run for AJAX)
            add_action('init', [$this, 'init_unified_admin_for_ajax']);
            // Keep legacy admin for backward compatibility during transition
            add_action('admin_init', [$this, 'init_admin_components'], 10);
        } else {
            $this->frontend = new \B2BSalesKit\Modules\CustomFields\Frontend\B2BSK_Custom_Fields_Frontend($this->contexts);
            $this->frontend->init();
        }
        
        // Register hooks
        add_action('init', [$this, 'register_post_type']);
        add_action('init', [$this, 'integrate_contexts'], 20);
        
        
        // Register essential AJAX handlers directly to ensure they're always available
        // Register during admin initialization to ensure AJAX handlers are always available
        add_action('admin_init', [$this, 'register_ajax_handlers'], 5);
        
        // Initialize field manager and group manager
        $this->field_manager->init();
        $this->group_manager->init();
    }

    /**
     * Load core classes
     */
    private function load_core_classes() {
        $core_files = [
            'core/class-field-manager.php',
            'core/class-field-group-manager.php',
            'core/class-field-grouping-migration.php',
            'core/class-field-renderer.php', 
            'core/class-field-validator.php',
            'core/class-field-cache.php',
            'core/class-field-context.php',
            'core/class-custom-field.php',
        ];

        foreach ($core_files as $file) {
            $file_path = __DIR__ . '/' . $file;
            if (file_exists($file_path)) {
                require_once $file_path;
            }
        }

        // Load context classes
        $context_files = [
            'contexts/abstract-class-context-base.php',
            'contexts/class-registration-context.php',
            'contexts/class-checkout-context.php', 
            'contexts/class-quote-context.php',
        ];

        foreach ($context_files as $file) {
            $file_path = __DIR__ . '/' . $file;
            if (file_exists($file_path)) {
                require_once $file_path;
            }
        }

        // Load admin classes if in admin
        if (is_admin()) {
            $admin_files = [
                'admin/class-custom-fields-admin.php',
                'admin/class-field-list-table.php',
                'admin/class-field-metaboxes.php',
                'admin/class-field-bulk-actions.php',
                'admin/class-field-templates.php',
                'admin/class-group-management-admin.php',
                'admin/class-migration-admin.php',
                'admin/class-unified-admin.php',
                'admin/class-tab-url-manager.php',
                'admin/class-unified-list-table.php',
            ];

            foreach ($admin_files as $file) {
                $file_path = __DIR__ . '/' . $file;
                if (file_exists($file_path)) {
                    require_once $file_path;
                }
            }
        } else {
            // Load frontend classes
            $frontend_files = [
                'frontend/class-field-frontend.php',
                'frontend/class-field-ajax.php',
            ];

            foreach ($frontend_files as $file) {
                $file_path = __DIR__ . '/' . $file;
                if (file_exists($file_path)) {
                    require_once $file_path;
                }
            }
        }
    }

    /**
     * Check if quotes module is active
     * 
     * @return bool
     */
    private function is_quotes_module_active() {
        // Get the module manager instance to check if quotes module is active
        $core = b2bsk()->get_core();
        if ($core && method_exists($core, 'get_module_manager')) {
            $module_manager = $core->get_module_manager();
            if ($module_manager && method_exists($module_manager, 'is_module_active')) {
                return $module_manager->is_module_active('quotes');
            }
        }
        
        // Fallback: Check if the quotes module class exists and is loaded
        return class_exists('B2BSalesKit\\Modules\\Quotes\\B2BSK_Quotes_Module');
    }

    /**
     * Get available context names based on active modules
     * 
     * @return array Array of context names
     */
    public function get_available_contexts() {
        $contexts = ['registration', 'checkout'];
        
        // Only include quote context if quotes module is active
        if ($this->is_quotes_module_active()) {
            $contexts[] = 'quote';
        }
        
        return apply_filters('b2bsk_custom_field_available_contexts', $contexts);
    }

    /**
     * Register field contexts
     */
    private function register_contexts() {
        // Only initialize contexts if the context classes are properly loaded
        $this->contexts = [];
        
        $context_classes = [
            'registration' => 'B2BSalesKit\\Modules\\CustomFields\\Contexts\\B2BSK_Registration_Context',
            'checkout' => 'B2BSalesKit\\Modules\\CustomFields\\Contexts\\B2BSK_Checkout_Context',
        ];
        
        // Only register quote context if quotes module is active
        if ($this->is_quotes_module_active()) {
            $context_classes['quote'] = 'B2BSalesKit\\Modules\\CustomFields\\Contexts\\B2BSK_Quote_Context';
        }
        
        foreach ($context_classes as $key => $class) {
            if (class_exists($class)) {
                $this->contexts[$key] = new $class();
            }
        }

        // Allow extensions to add custom contexts
        $this->contexts = apply_filters('b2bsk_custom_field_contexts', $this->contexts);
    }

    /**
     * Integrate context hooks
     */
    public function integrate_contexts() {
        foreach ($this->contexts as $context) {
            foreach ($context->get_integration_hooks() as $hook => $method) {
                if (method_exists($context, $method)) {
                    add_action($hook, [$context, $method], 10, 3);
                }
            }
        }
    }

    /**
     * Register the unified custom post type
     */
    public function register_post_type() {
        $labels = [
            'name' => __('Custom Fields', 'b2b-sales-kit'),
            'singular_name' => __('Custom Field', 'b2b-sales-kit'),
            'menu_name' => __('Custom Fields', 'b2b-sales-kit'),
            'add_new' => __('Add New Field', 'b2b-sales-kit'),
            'add_new_item' => __('Add New Custom Field', 'b2b-sales-kit'),
            'edit_item' => __('Edit Custom Field', 'b2b-sales-kit'),
            'new_item' => __('New Custom Field', 'b2b-sales-kit'),
            'view_item' => __('View Custom Field', 'b2b-sales-kit'),
            'search_items' => __('Search Custom Fields', 'b2b-sales-kit'),
            'not_found' => __('No custom fields found', 'b2b-sales-kit'),
            'not_found_in_trash' => __('No custom fields found in Trash', 'b2b-sales-kit'),
        ];

        $args = [
            'labels' => $labels,
            'public' => false,
            'publicly_queryable' => false,
            'show_ui' => true,
            'show_in_menu' => false, // Will be added to B2B menu
            'show_in_admin_bar' => false,
            'query_var' => false,
            'rewrite' => false,
            'capability_type' => 'post',
            'capabilities' => [
                'create_posts' => 'manage_woocommerce',
                'edit_post' => 'manage_woocommerce',
                'read_post' => 'manage_woocommerce',
                'delete_post' => 'manage_woocommerce',
                'edit_posts' => 'manage_woocommerce',
                'edit_others_posts' => 'manage_woocommerce',
                'delete_posts' => 'manage_woocommerce',
                'publish_posts' => 'manage_woocommerce',
                'read_private_posts' => 'manage_woocommerce',
            ],
            'has_archive' => false,
            'hierarchical' => false,
            'supports' => ['title'],
            'show_in_rest' => false,
        ];

        register_post_type('b2bsk_custom_field', $args);
    }

    /**
     * Get a specific context
     * 
     * @param string $context_name Context identifier
     * @return B2BSK_Field_Context_Base|null
     */
    public function get_context($context_name) {
        return $this->contexts[$context_name] ?? null;
    }

    /**
     * Get all registered contexts
     * 
     * @return array
     */
    public function get_all_contexts() {
        return $this->contexts;
    }

    /**
     * Get the field manager instance
     * 
     * @return B2BSK_Field_Manager
     */
    public function get_field_manager() {
        return $this->field_manager;
    }

    /**
     * Get the group manager instance
     * 
     * @return B2BSK_Field_Group_Manager
     */
    public function get_group_manager() {
        return $this->group_manager;
    }

    /**
     * Get admin handler (admin only)
     * 
     * @return B2BSK_Custom_Fields_Admin|null
     */
    public function get_admin() {
        return $this->admin;
    }
    
    /**
     * Get unified admin handler (admin only)
     * 
     * @return B2BSK_Custom_Fields_Unified_Admin|null
     */
    public function get_unified_admin() {
        return $this->unified_admin;
    }
    
    /**
     * Get contexts for admin interfaces
     * 
     * @return array
     */
    public function get_contexts() {
        $context_labels = [];
        foreach ($this->contexts as $key => $context) {
            if (method_exists($context, 'get_label')) {
                $context_labels[$key] = $context->get_label();
            } else {
                $context_labels[$key] = ucfirst($key);
            }
        }
        return $context_labels;
    }

    /**
     * Get frontend handler (frontend only)
     * 
     * @return B2BSK_Custom_Fields_Frontend|null
     */
    public function get_frontend() {
        return $this->frontend;
    }

    /**
     * Module activation
     */
    public function activate() {
        // Register post type for activation
        $this->register_post_type();
        
        // Flush rewrite rules
        flush_rewrite_rules();
        
        // Create default options
        $default_options = [
            'b2bsk_custom_fields_version' => '1.0.0',
            'b2bsk_custom_fields_migration_status' => 'pending',
        ];
        
        foreach ($default_options as $option => $value) {
            if (!get_option($option)) {
                add_option($option, $value);
            }
        }
    }

    /**
     * Module deactivation
     */
    public function deactivate() {
        // Clear related transients
        delete_transient('b2bsk_active_checkout_fields');
        delete_transient('b2bsk_active_registration_fields');
        delete_transient('b2bsk_active_quote_fields');
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * Check if migration is needed
     * 
     * @return bool
     */
    public function needs_migration() {
        // Migration system disabled for new installations
        return false;
    }

    /**
     * Get module dependencies
     * 
     * @return array
     */
    public function get_dependencies() {
        return ['core']; // Depends on core module
    }

    /**
     * Fallback AJAX handler for get templates
     */
    public function handle_get_templates_fallback() {
        error_log('B2BSK: Fallback template handler called');
        
        // Basic nonce check
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_custom_fields_admin')) {
            wp_send_json_error(['message' => 'Security check failed']);
        }
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => 'Insufficient permissions']);
        }
        
        $context = sanitize_text_field($_POST['context'] ?? '');
        
        if (empty($context)) {
            wp_send_json_error(['message' => 'Context is required']);
        }
        
        // Basic hard-coded templates for now
        $all_templates = [
            'registration' => [
                'b2b_basic' => [
                    'name' => 'Basic B2B Registration',
                    'description' => 'Essential B2B customer information',
                    'fields' => [
                        [
                            'title' => 'Company Name',
                            'type' => 'text',
                            'required' => true
                        ],
                        [
                            'title' => 'Tax ID/VAT Number',
                            'type' => 'text',
                            'required' => false
                        ],
                        [
                            'title' => 'Company Address',
                            'type' => 'address_company',
                            'required' => false
                        ]
                    ]
                ]
            ],
            'checkout' => [
                'purchase_info' => [
                    'name' => 'Purchase Order Info',
                    'description' => 'Purchase order and billing information',
                    'fields' => [
                        [
                            'title' => 'Purchase Order Number',
                            'type' => 'text',
                            'required' => false
                        ],
                        [
                            'title' => 'Billing Contact',
                            'type' => 'text',
                            'required' => false
                        ]
                    ]
                ]
            ],
            'quote' => [
                'quote_basic' => [
                    'name' => 'Quote Request Essentials',
                    'description' => 'Basic quote request information',
                    'fields' => [
                        [
                            'title' => 'Project Description',
                            'type' => 'textarea',
                            'required' => true
                        ],
                        [
                            'title' => 'Estimated Budget',
                            'type' => 'select',
                            'required' => false,
                            'choices' => ['under-1000', '1000-5000', '5000-10000', 'over-10000']
                        ]
                    ]
                ]
            ]
        ];
        
        $templates = $all_templates[$context] ?? [];
        wp_send_json_success(['templates' => $templates]);
    }

    /**
     * Fallback AJAX handler for create from template
     */
    public function handle_create_from_template_fallback() {
        error_log('B2BSK: Fallback create template handler called');
        
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_custom_fields_admin')) {
            wp_send_json_error(['message' => 'Security check failed']);
        }
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => 'Insufficient permissions']);
        }
        
        wp_send_json_success([
            'message' => 'Template creation would happen here (fallback mode)',
            'created_count' => 1
        ]);
    }

    /**
     * Initialize unified admin interface
     */
    public function init_unified_admin() {
        if (!$this->unified_admin && (is_admin() || wp_doing_ajax())) {
            // Load unified admin classes
            $unified_files = [
                'admin/class-unified-admin.php',
                'admin/class-tab-url-manager.php',
                'admin/class-unified-list-table.php',
            ];

            foreach ($unified_files as $file) {
                $file_path = __DIR__ . '/' . $file;
                if (file_exists($file_path)) {
                    require_once $file_path;
                }
            }
            
            // Initialize unified admin
            if (class_exists('\\B2BSalesKit\\Modules\\CustomFields\\Admin\\B2BSK_Custom_Fields_Unified_Admin')) {
                $this->unified_admin = new \B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Custom_Fields_Unified_Admin($this);
            }
        }
    }

    /**
     * Initialize unified admin for AJAX requests
     */
    public function init_unified_admin_for_ajax() {
        // Only run this for AJAX requests to avoid conflicts
        if (wp_doing_ajax()) {
            $this->init_unified_admin();
        }
    }
    
    /**
     * Initialize admin components
     * Called during admin_init to ensure all admin functions are available
     */
    public function init_admin_components() {
        if (!$this->admin && is_admin()) {
            // Ensure basic admin functions are available
            if (!function_exists('get_current_screen')) {
                require_once ABSPATH . 'wp-admin/includes/screen.php';
            }
            // Load admin classes if they weren't loaded yet
            $admin_files = [
                'admin/class-custom-fields-admin.php',
                'admin/class-field-list-table.php',
                'admin/class-field-metaboxes.php',
                'admin/class-field-bulk-actions.php',
                'admin/class-field-templates.php',
                'admin/class-group-management-admin.php',
                'admin/class-migration-admin.php',
            ];

            foreach ($admin_files as $file) {
                $file_path = __DIR__ . '/' . $file;
                if (file_exists($file_path)) {
                    require_once $file_path;
                }
            }

            // Initialize legacy admin for backward compatibility
            if (class_exists('\B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Custom_Fields_Admin')) {
                $this->admin = new \B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Custom_Fields_Admin($this->contexts);
                $this->admin->init();
            }
        }
    }
    
    /**
     * Register essential AJAX handlers
     * 
     * This ensures group management AJAX handlers are always available
     * regardless of admin interface initialization timing.
     */
    public function register_ajax_handlers() {
        // Prevent double registration
        static $registered = false;
        if ($registered) {
            return;
        }
        
        // Load group management admin if not already loaded
        if (!class_exists('B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Group_Management_Admin')) {
            $file_path = __DIR__ . '/admin/class-group-management-admin.php';
            if (file_exists($file_path)) {
                require_once $file_path;
            }
        }
        
        // Create and initialize group management admin for AJAX handlers only
        if (class_exists('B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Group_Management_Admin')) {
            $group_admin = new \B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Group_Management_Admin();
            $group_admin->init(); // This registers the AJAX handlers
            $registered = true;
        }
    }

}
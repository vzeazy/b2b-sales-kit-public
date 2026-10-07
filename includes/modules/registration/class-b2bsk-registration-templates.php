<?php
/**
 * Registration Role Templates System
 * 
 * Predefined templates for common B2B registration scenarios
 *
 * @package B2BSalesKit
 * @subpackage Modules\Registration
 */

namespace B2BSalesKit\Modules\Registration;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Registration Templates Class
 * 
 * Manages predefined and custom registration role templates
 */
class B2BSK_Registration_Templates {

    /**
     * Available templates
     * @var array
     */
    private $templates = [];

    /**
     * Constructor
     */
    public function __construct() {
        $this->load_predefined_templates();
    }

    /**
     * Initialize the templates system
     */
    public function init() {
        // Admin hooks
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_menu', [$this, 'add_admin_pages']);
        
        // AJAX handlers
        add_action('wp_ajax_b2bsk_apply_template', [$this, 'ajax_apply_template']);
        add_action('wp_ajax_b2bsk_save_custom_template', [$this, 'ajax_save_custom_template']);
        add_action('wp_ajax_b2bsk_delete_custom_template', [$this, 'ajax_delete_custom_template']);
        add_action('wp_ajax_b2bsk_export_template', [$this, 'ajax_export_template']);
        add_action('wp_ajax_b2bsk_import_template', [$this, 'ajax_import_template']);
        
        // Load custom templates from database
        add_action('init', [$this, 'load_custom_templates']);
    }

    /**
     * Load predefined templates
     */
    private function load_predefined_templates() {
        $this->templates = [
            'basic_b2b' => [
                'id' => 'basic_b2b',
                'title' => __('Basic B2B Customer', 'b2b-sales-kit'),
                'description' => __('Standard business customers with wholesale access and basic company information requirements.', 'b2b-sales-kit'),
                'icon' => 'dashicons-building',
                'color' => '#2271b1',
                'category' => 'predefined',
                'fields' => [
                    [
                        'name' => 'company_name',
                        'label' => __('Company Name', 'b2b-sales-kit'),
                        'type' => 'text',
                        'required' => true,
                        'description' => __('Legal business name', 'b2b-sales-kit'),
                        'validation' => ['min_length' => 2, 'max_length' => 100]
                    ],
                    [
                        'name' => 'business_phone',
                        'label' => __('Business Phone', 'b2b-sales-kit'),
                        'type' => 'tel',
                        'required' => true,
                        'description' => __('Primary business contact number', 'b2b-sales-kit'),
                        'validation' => ['format' => 'phone']
                    ],
                    [
                        'name' => 'tax_id',
                        'label' => __('Tax ID / VAT Number', 'b2b-sales-kit'),
                        'type' => 'text',
                        'required' => false,
                        'description' => __('Business tax identification number', 'b2b-sales-kit'),
                        'validation' => ['min_length' => 5, 'max_length' => 20]
                    ],
                    [
                        'name' => 'business_address',
                        'label' => __('Business Address', 'b2b-sales-kit'),
                        'type' => 'textarea',
                        'required' => true,
                        'description' => __('Complete business address', 'b2b-sales-kit'),
                        'validation' => ['min_length' => 10]
                    ]
                ],
                'features' => [
                    __('Wholesale pricing access', 'b2b-sales-kit'),
                    __('Bulk order capabilities', 'b2b-sales-kit'),
                    __('Dedicated account manager', 'b2b-sales-kit'),
                    __('Net payment terms available', 'b2b-sales-kit')
                ],
                'approval' => 'manual',
                'auto_group' => null,
                'email_template' => 'b2b_welcome',
                'settings' => [
                    'min_order_amount' => 100,
                    'payment_terms' => 'net_30',
                    'credit_check_required' => true
                ]
            ],
            
            'premium_b2b' => [
                'id' => 'premium_b2b',
                'title' => __('Premium B2B Partner', 'b2b-sales-kit'),
                'description' => __('High-volume business partners with enhanced pricing and exclusive access to premium products.', 'b2b-sales-kit'),
                'icon' => 'dashicons-star-filled',
                'color' => '#d63638',
                'category' => 'predefined',
                'fields' => [
                    [
                        'name' => 'company_name',
                        'label' => __('Company Name', 'b2b-sales-kit'),
                        'type' => 'text',
                        'required' => true,
                        'description' => __('Legal business name', 'b2b-sales-kit'),
                        'validation' => ['min_length' => 2, 'max_length' => 100]
                    ],
                    [
                        'name' => 'business_license',
                        'label' => __('Business License Number', 'b2b-sales-kit'),
                        'type' => 'text',
                        'required' => true,
                        'description' => __('Professional business license', 'b2b-sales-kit'),
                        'validation' => ['min_length' => 5]
                    ],
                    [
                        'name' => 'annual_revenue',
                        'label' => __('Annual Revenue Range', 'b2b-sales-kit'),
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            '100k-500k' => __('$100K - $500K', 'b2b-sales-kit'),
                            '500k-1m' => __('$500K - $1M', 'b2b-sales-kit'),
                            '1m-5m' => __('$1M - $5M', 'b2b-sales-kit'),
                            '5m+' => __('$5M+', 'b2b-sales-kit')
                        ],
                        'description' => __('Annual business revenue', 'b2b-sales-kit')
                    ],
                    [
                        'name' => 'years_in_business',
                        'label' => __('Years in Business', 'b2b-sales-kit'),
                        'type' => 'number',
                        'required' => true,
                        'description' => __('Number of years operating', 'b2b-sales-kit'),
                        'validation' => ['min' => 1, 'max' => 100]
                    ],
                    [
                        'name' => 'primary_contact_title',
                        'label' => __('Primary Contact Title', 'b2b-sales-kit'),
                        'type' => 'text',
                        'required' => true,
                        'description' => __('Job title of primary contact', 'b2b-sales-kit')
                    ],
                    [
                        'name' => 'expected_monthly_volume',
                        'label' => __('Expected Monthly Volume', 'b2b-sales-kit'),
                        'type' => 'number',
                        'required' => true,
                        'description' => __('Expected monthly order volume in USD', 'b2b-sales-kit'),
                        'validation' => ['min' => 1000]
                    ]
                ],
                'features' => [
                    __('Premium tier pricing', 'b2b-sales-kit'),
                    __('Exclusive product access', 'b2b-sales-kit'),
                    __('Priority support', 'b2b-sales-kit'),
                    __('Custom payment terms', 'b2b-sales-kit'),
                    __('Dedicated sales representative', 'b2b-sales-kit'),
                    __('Volume discounts', 'b2b-sales-kit')
                ],
                'approval' => 'manual',
                'auto_group' => 'premium_partners',
                'email_template' => 'premium_welcome',
                'settings' => [
                    'min_order_amount' => 1000,
                    'payment_terms' => 'net_60',
                    'credit_limit' => 50000,
                    'volume_discount_tier' => 'premium'
                ]
            ],
            
            'distributor' => [
                'id' => 'distributor',
                'title' => __('Authorized Distributor', 'b2b-sales-kit'),
                'description' => __('Authorized distributors and resellers with territorial rights and distributor pricing.', 'b2b-sales-kit'),
                'icon' => 'dashicons-networking',
                'color' => '#00a32a',
                'category' => 'predefined',
                'fields' => [
                    [
                        'name' => 'company_name',
                        'label' => __('Company Name', 'b2b-sales-kit'),
                        'type' => 'text',
                        'required' => true,
                        'description' => __('Legal business name', 'b2b-sales-kit'),
                        'validation' => ['min_length' => 2, 'max_length' => 100]
                    ],
                    [
                        'name' => 'distribution_territory',
                        'label' => __('Distribution Territory', 'b2b-sales-kit'),
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            'local' => __('Local/City', 'b2b-sales-kit'),
                            'regional' => __('Regional/State', 'b2b-sales-kit'),
                            'national' => __('National', 'b2b-sales-kit'),
                            'international' => __('International', 'b2b-sales-kit')
                        ],
                        'description' => __('Intended distribution coverage', 'b2b-sales-kit')
                    ],
                    [
                        'name' => 'existing_brands',
                        'label' => __('Existing Brand Partnerships', 'b2b-sales-kit'),
                        'type' => 'textarea',
                        'required' => true,
                        'description' => __('List of current brand partnerships', 'b2b-sales-kit'),
                        'validation' => ['min_length' => 20]
                    ],
                    [
                        'name' => 'warehouse_capacity',
                        'label' => __('Warehouse Capacity (sq ft)', 'b2b-sales-kit'),
                        'type' => 'number',
                        'required' => true,
                        'description' => __('Available warehouse space', 'b2b-sales-kit'),
                        'validation' => ['min' => 1000]
                    ],
                    [
                        'name' => 'sales_team_size',
                        'label' => __('Sales Team Size', 'b2b-sales-kit'),
                        'type' => 'number',
                        'required' => true,
                        'description' => __('Number of sales representatives', 'b2b-sales-kit'),
                        'validation' => ['min' => 1]
                    ],
                    [
                        'name' => 'distribution_channels',
                        'label' => __('Distribution Channels', 'b2b-sales-kit'),
                        'type' => 'checkbox',
                        'required' => true,
                        'options' => [
                            'retail' => __('Retail Stores', 'b2b-sales-kit'),
                            'online' => __('Online/E-commerce', 'b2b-sales-kit'),
                            'wholesale' => __('Wholesale', 'b2b-sales-kit'),
                            'trade_shows' => __('Trade Shows', 'b2b-sales-kit')
                        ],
                        'description' => __('Available distribution channels', 'b2b-sales-kit')
                    ]
                ],
                'features' => [
                    __('Distributor pricing tiers', 'b2b-sales-kit'),
                    __('Territorial protection', 'b2b-sales-kit'),
                    __('Marketing support', 'b2b-sales-kit'),
                    __('Training programs', 'b2b-sales-kit'),
                    __('Co-op advertising', 'b2b-sales-kit'),
                    __('Exclusive product lines', 'b2b-sales-kit')
                ],
                'approval' => 'manual',
                'auto_group' => 'distributors',
                'email_template' => 'distributor_welcome',
                'settings' => [
                    'min_order_amount' => 5000,
                    'payment_terms' => 'net_45',
                    'territory_exclusive' => true,
                    'marketing_support' => true
                ]
            ],
            
            'wholesale_buyer' => [
                'id' => 'wholesale_buyer',
                'title' => __('Wholesale Buyer', 'b2b-sales-kit'),
                'description' => __('Volume buyers purchasing for retail or internal use with standard wholesale pricing.', 'b2b-sales-kit'),
                'icon' => 'dashicons-cart',
                'color' => '#f56e28',
                'category' => 'predefined',
                'fields' => [
                    [
                        'name' => 'business_name',
                        'label' => __('Business Name', 'b2b-sales-kit'),
                        'type' => 'text',
                        'required' => true,
                        'description' => __('Business or organization name', 'b2b-sales-kit'),
                        'validation' => ['min_length' => 2, 'max_length' => 100]
                    ],
                    [
                        'name' => 'business_type',
                        'label' => __('Business Type', 'b2b-sales-kit'),
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            'retail' => __('Retail Store', 'b2b-sales-kit'),
                            'restaurant' => __('Restaurant/Food Service', 'b2b-sales-kit'),
                            'office' => __('Office/Corporate', 'b2b-sales-kit'),
                            'nonprofit' => __('Non-Profit Organization', 'b2b-sales-kit'),
                            'government' => __('Government Agency', 'b2b-sales-kit'),
                            'education' => __('Educational Institution', 'b2b-sales-kit'),
                            'other' => __('Other', 'b2b-sales-kit')
                        ],
                        'description' => __('Type of business or organization', 'b2b-sales-kit')
                    ],
                    [
                        'name' => 'purchasing_frequency',
                        'label' => __('Expected Purchase Frequency', 'b2b-sales-kit'),
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            'weekly' => __('Weekly', 'b2b-sales-kit'),
                            'monthly' => __('Monthly', 'b2b-sales-kit'),
                            'quarterly' => __('Quarterly', 'b2b-sales-kit'),
                            'annually' => __('Annually', 'b2b-sales-kit'),
                            'as_needed' => __('As Needed', 'b2b-sales-kit')
                        ],
                        'description' => __('How often you plan to purchase', 'b2b-sales-kit')
                    ],
                    [
                        'name' => 'average_order_size',
                        'label' => __('Average Order Size', 'b2b-sales-kit'),
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            '100-500' => __('$100 - $500', 'b2b-sales-kit'),
                            '500-1000' => __('$500 - $1,000', 'b2b-sales-kit'),
                            '1000-5000' => __('$1,000 - $5,000', 'b2b-sales-kit'),
                            '5000+' => __('$5,000+', 'b2b-sales-kit')
                        ],
                        'description' => __('Typical order value', 'b2b-sales-kit')
                    ]
                ],
                'features' => [
                    __('Wholesale pricing', 'b2b-sales-kit'),
                    __('Volume discounts', 'b2b-sales-kit'),
                    __('Flexible payment terms', 'b2b-sales-kit'),
                    __('Bulk ordering tools', 'b2b-sales-kit')
                ],
                'approval' => 'automatic',
                'auto_group' => 'wholesale_customers',
                'email_template' => 'wholesale_welcome',
                'settings' => [
                    'min_order_amount' => 100,
                    'payment_terms' => 'net_30',
                    'auto_approve' => true
                ]
            ]
        ];
    }

    /**
     * Load custom templates from database
     */
    public function load_custom_templates() {
        $custom_templates = get_option('b2bsk_custom_registration_templates', []);
        
        foreach ($custom_templates as $template_id => $template_data) {
            $template_data['category'] = 'custom';
            $this->templates[$template_id] = $template_data;
        }
    }

    /**
     * Get all available templates
     * 
     * @param string $category Filter by category ('predefined', 'custom', 'all')
     * @return array Templates array
     */
    public function get_templates($category = 'all') {
        if ($category === 'all') {
            return $this->templates;
        }
        
        return array_filter($this->templates, function($template) use ($category) {
            return isset($template['category']) && $template['category'] === $category;
        });
    }

    /**
     * Get a specific template
     * 
     * @param string $template_id Template ID
     * @return array|null Template data or null if not found
     */
    public function get_template($template_id) {
        return isset($this->templates[$template_id]) ? $this->templates[$template_id] : null;
    }

    /**
     * Apply template to a registration role
     * 
     * @param int $role_id Registration role post ID
     * @param string $template_id Template ID
     * @param array $overrides Optional field overrides
     * @return bool|WP_Error Success status
     */
    public function apply_template($role_id, $template_id, $overrides = []) {
        $template = $this->get_template($template_id);
        if (!$template) {
            return new \WP_Error('template_not_found', __('Template not found', 'b2b-sales-kit'));
        }

        // Verify role exists
        $role_post = get_post($role_id);
        if (!$role_post || $role_post->post_type !== 'b2bsk_reg_role') {
            return new \WP_Error('invalid_role', __('Invalid registration role', 'b2b-sales-kit'));
        }

        // Apply template metadata
        $this->apply_template_metadata($role_id, $template, $overrides);
        
        // Create template fields if they don't exist
        $this->create_template_fields($role_id, $template, $overrides);
        
        // Update role-field relationships
        $this->update_role_field_relationships($role_id, $template);
        
        // Clear caches
        $this->clear_template_caches($role_id);
        
        // Fire action hook
        do_action('b2bsk_template_applied', $role_id, $template_id, $template);
        
        return true;
    }

    /**
     * Apply template metadata to role
     */
    private function apply_template_metadata($role_id, $template, $overrides) {
        // Basic role metadata
        if (isset($template['icon'])) {
            update_post_meta($role_id, '_b2bsk_reg_role_icon', $template['icon']);
        }
        
        if (isset($template['description'])) {
            $description = $overrides['description'] ?? $template['description'];
            update_post_meta($role_id, '_b2bsk_reg_role_description', $description);
        }
        
        if (isset($template['color'])) {
            update_post_meta($role_id, '_b2bsk_reg_role_color', $template['color']);
        }
        
        if (isset($template['features'])) {
            update_post_meta($role_id, '_b2bsk_reg_role_features', maybe_serialize($template['features']));
        }
        
        // Template settings
        if (isset($template['settings'])) {
            foreach ($template['settings'] as $setting_key => $setting_value) {
                $final_value = $overrides['settings'][$setting_key] ?? $setting_value;
                update_post_meta($role_id, '_b2bsk_reg_role_' . $setting_key, $final_value);
            }
        }
        
        // Email template settings
        if (isset($template['email_template'])) {
            update_post_meta($role_id, '_b2bsk_reg_role_email_template', $template['email_template']);
        }
        
        // Approval settings
        if (isset($template['approval'])) {
            update_post_meta($role_id, '_b2bsk_reg_role_approval', $template['approval']);
        }
        
        // Auto group assignment
        if (isset($template['auto_group'])) {
            update_post_meta($role_id, '_b2bsk_reg_role_auto_group', $template['auto_group']);
        }
        
        // Mark as template-based
        update_post_meta($role_id, '_b2bsk_reg_role_template_id', $template['id']);
        update_post_meta($role_id, '_b2bsk_reg_role_template_applied', current_time('mysql'));
    }

    /**
     * Create template fields if they don't exist
     */
    private function create_template_fields($role_id, $template, $overrides) {
        if (!isset($template['fields']) || empty($template['fields'])) {
            return;
        }

        $created_field_ids = [];
        
        foreach ($template['fields'] as $field_config) {
            // Check if field with this name already exists in registration context
            $existing_field = $this->find_existing_field($field_config['name'], 'registration');
            
            if ($existing_field) {
                // Update existing field with template config if needed
                $this->update_existing_field($existing_field->ID, $field_config, $overrides);
                $created_field_ids[] = $existing_field->ID;
            } else {
                // Create new field
                $field_id = $this->create_new_field($field_config, $overrides);
                if ($field_id && !is_wp_error($field_id)) {
                    $created_field_ids[] = $field_id;
                }
            }
        }
        
        // Store created field IDs for this template application
        update_post_meta($role_id, '_b2bsk_reg_role_template_fields', maybe_serialize($created_field_ids));
        
        return $created_field_ids;
    }

    /**
     * Find existing field by name and context
     */
    private function find_existing_field($field_name, $context) {
        $existing_fields = get_posts([
            'post_type' => 'b2bsk_custom_field',
            'post_status' => 'publish',
            'meta_query' => [
                'relation' => 'AND',
                [
                    'key' => '_b2bsk_field_name',
                    'value' => $field_name,
                    'compare' => '='
                ],
                [
                    'key' => '_b2bsk_field_context',
                    'value' => $context,
                    'compare' => '='
                ]
            ],
            'posts_per_page' => 1
        ]);
        
        return !empty($existing_fields) ? $existing_fields[0] : null;
    }

    /**
     * Update existing field with template configuration
     */
    private function update_existing_field($field_id, $field_config, $overrides) {
        // Update field metadata if not overridden
        foreach ($field_config as $key => $value) {
            if ($key === 'name') continue; // Don't change field name
            
            $meta_key = '_b2bsk_field_' . $key;
            $final_value = $overrides['fields'][$field_config['name']][$key] ?? $value;
            
            if (is_array($final_value)) {
                $final_value = maybe_serialize($final_value);
            }
            
            update_post_meta($field_id, $meta_key, $final_value);
        }
    }

    /**
     * Create new field from template configuration
     */
    private function create_new_field($field_config, $overrides) {
        $field_title = $field_config['label'] ?? $field_config['name'];
        
        // Create the field post
        $field_id = wp_insert_post([
            'post_title' => $field_title,
            'post_type' => 'b2bsk_custom_field',
            'post_status' => 'publish',
            'post_content' => $field_config['description'] ?? ''
        ]);
        
        if (is_wp_error($field_id)) {
            return $field_id;
        }
        
        // Set field metadata
        foreach ($field_config as $key => $value) {
            $meta_key = '_b2bsk_field_' . $key;
            $final_value = $overrides['fields'][$field_config['name']][$key] ?? $value;
            
            if (is_array($final_value)) {
                $final_value = maybe_serialize($final_value);
            }
            
            update_post_meta($field_id, $meta_key, $final_value);
        }
        
        // Set default context and enabled status
        update_post_meta($field_id, '_b2bsk_field_context', 'registration');
        update_post_meta($field_id, '_b2bsk_field_enabled', 'yes');
        
        // Set visibility to specific (empty) by default - will be mapped by role relationships
        update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', 'specific');
        update_post_meta($field_id, '_b2bsk_field_allowed_roles', maybe_serialize([]));
        
        // Mark as template-created
        update_post_meta($field_id, '_b2bsk_field_template_created', true);
        
        return $field_id;
    }

    /**
     * Update role-field relationships based on template
     */
    private function update_role_field_relationships($role_id, $template) {
        if (!isset($template['fields']) || empty($template['fields'])) {
            return;
        }

        // Get template field IDs
        $template_field_ids = get_post_meta($role_id, '_b2bsk_reg_role_template_fields', true);
        $template_field_ids = $template_field_ids ? maybe_unserialize($template_field_ids) : [];
        
        if (empty($template_field_ids)) {
            return;
        }

        // Map each field to this role using the proper visibility system
        foreach ($template_field_ids as $field_id) {
            // Get existing allowed roles for this field
            $allowed_roles = get_post_meta($field_id, '_b2bsk_field_allowed_roles', true);
            $allowed_roles = $allowed_roles ? maybe_unserialize($allowed_roles) : [];
            
            // Add this role to the field's allowed roles if not already present
            if (!in_array($role_id, $allowed_roles)) {
                $allowed_roles[] = $role_id;
                
                // Update the proper visibility system
                update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', 'specific');
                update_post_meta($field_id, '_b2bsk_field_allowed_roles', maybe_serialize($allowed_roles));
                
                // Also update legacy for compatibility
                update_post_meta($field_id, '_b2bsk_field_roles', maybe_serialize($allowed_roles));
            }
        }
        
        // Update field count for the role
        update_post_meta($role_id, '_b2bsk_role_field_count', count($template_field_ids));
    }

    /**
     * Clear template-related caches
     */
    private function clear_template_caches($role_id) {
        // Clear role-specific caches
        delete_transient('b2bsk_role_fields_registration_' . $role_id);
        delete_transient('b2bsk_role_config_' . $role_id);
        
        // Clear general caches
        delete_transient('b2bsk_registration_roles');
        delete_transient('b2bsk_field_list_registration');
        
        // Clear user-specific caches if any users are assigned to this role
        global $wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like( '_transient_b2bsk_user_fields_' ) . '%'
            )
        );
    }

    /**
     * Save custom template
     * 
     * @param array $template_data Template configuration
     * @return string|WP_Error Template ID or error
     */
    public function save_custom_template($template_data) {
        // Validate template data
        $validation = $this->validate_template_data($template_data);
        if (is_wp_error($validation)) {
            return $validation;
        }

        // Generate unique template ID
        $template_id = sanitize_title($template_data['title']);
        $original_id = $template_id;
        $counter = 1;
        
        while (isset($this->templates[$template_id])) {
            $template_id = $original_id . '_' . $counter;
            $counter++;
        }

        // Prepare template data
        $template_data['id'] = $template_id;
        $template_data['category'] = 'custom';
        $template_data['created'] = current_time('mysql');
        
        // Save to database
        $custom_templates = get_option('b2bsk_custom_registration_templates', []);
        $custom_templates[$template_id] = $template_data;
        update_option('b2bsk_custom_registration_templates', $custom_templates);
        
        // Add to memory
        $this->templates[$template_id] = $template_data;
        
        // Fire action hook
        do_action('b2bsk_custom_template_saved', $template_id, $template_data);
        
        return $template_id;
    }

    /**
     * Validate template data
     */
    private function validate_template_data($template_data) {
        // Required fields
        $required_fields = ['title', 'description'];
        foreach ($required_fields as $field) {
            if (empty($template_data[$field])) {
                return new \WP_Error('missing_field', sprintf(__('Missing required field: %s', 'b2b-sales-kit'), $field));
            }
        }
        
        // Validate fields array if present
        if (isset($template_data['fields']) && !empty($template_data['fields'])) {
            foreach ($template_data['fields'] as $index => $field) {
                if (empty($field['name']) || empty($field['label'])) {
                    return new \WP_Error('invalid_field', sprintf(__('Field %d is missing name or label', 'b2b-sales-kit'), $index + 1));
                }
            }
        }
        
        return true;
    }

    /**
     * Delete custom template
     * 
     * @param string $template_id Template ID
     * @return bool|WP_Error Success status
     */
    public function delete_custom_template($template_id) {
        $template = $this->get_template($template_id);
        
        if (!$template) {
            return new \WP_Error('template_not_found', __('Template not found', 'b2b-sales-kit'));
        }
        
        if ($template['category'] !== 'custom') {
            return new \WP_Error('cannot_delete', __('Cannot delete predefined templates', 'b2b-sales-kit'));
        }
        
        // Remove from database
        $custom_templates = get_option('b2bsk_custom_registration_templates', []);
        unset($custom_templates[$template_id]);
        update_option('b2bsk_custom_registration_templates', $custom_templates);
        
        // Remove from memory
        unset($this->templates[$template_id]);
        
        // Fire action hook
        do_action('b2bsk_custom_template_deleted', $template_id);
        
        return true;
    }

    /**
     * Export template as JSON
     * 
     * @param string $template_id Template ID
     * @return string|WP_Error JSON data or error
     */
    public function export_template($template_id) {
        $template = $this->get_template($template_id);
        
        if (!$template) {
            return new \WP_Error('template_not_found', __('Template not found', 'b2b-sales-kit'));
        }
        
        // Remove internal metadata for export
        $export_data = $template;
        unset($export_data['category']);
        
        // Add export metadata
        $export_data['export_version'] = '1.0';
        $export_data['exported_on'] = current_time('mysql');
        $export_data['exported_by'] = get_current_user_id();
        
        return wp_json_encode($export_data, JSON_PRETTY_PRINT);
    }

    /**
     * Import template from JSON
     * 
     * @param string $json_data JSON template data
     * @return string|WP_Error Template ID or error
     */
    public function import_template($json_data) {
        $template_data = json_decode($json_data, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new \WP_Error('invalid_json', __('Invalid JSON data', 'b2b-sales-kit'));
        }
        
        // Remove export metadata
        unset($template_data['export_version'], $template_data['exported_on'], $template_data['exported_by']);
        
        // Save as custom template
        return $this->save_custom_template($template_data);
    }

    /**
     * Register admin settings
     */
    public function register_settings() {
        register_setting('b2bsk_templates', 'b2bsk_custom_registration_templates');
    }

    /**
     * Add admin pages
     */
    public function add_admin_pages() {
        add_submenu_page(
            'edit.php?post_type=b2bsk_reg_role',
            __('Registration Templates', 'b2b-sales-kit'),
            __('Templates', 'b2b-sales-kit'),
            'manage_options',
            'b2bsk-registration-templates',
            [$this, 'render_templates_page']
        );
    }

    /**
     * Render templates management page
     */
    public function render_templates_page() {
        $predefined_templates = $this->get_templates('predefined');
        $custom_templates = $this->get_templates('custom');
        
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php _e('Registration Role Templates', 'b2b-sales-kit'); ?></h1>
            <a href="#" class="page-title-action" id="b2bsk-create-template"><?php _e('Create Template', 'b2b-sales-kit'); ?></a>
            
            <div class="b2bsk-templates-header">
                <p class="description">
                    <?php _e('Templates provide pre-configured setups for common B2B registration scenarios. Apply templates to registration roles to automatically create fields and configure relationships.', 'b2b-sales-kit'); ?>
                </p>
            </div>

            <div class="b2bsk-templates-container">
                <!-- Predefined Templates -->
                <div class="b2bsk-template-section">
                    <h2><?php _e('Predefined Templates', 'b2b-sales-kit'); ?></h2>
                    <div class="b2bsk-templates-grid">
                        <?php foreach ($predefined_templates as $template): ?>
                            <?php $this->render_template_card($template); ?>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php if (!empty($custom_templates)): ?>
                <!-- Custom Templates -->
                <div class="b2bsk-template-section">
                    <h2><?php _e('Custom Templates', 'b2b-sales-kit'); ?></h2>
                    <div class="b2bsk-templates-grid">
                        <?php foreach ($custom_templates as $template): ?>
                            <?php $this->render_template_card($template); ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <style>
        .b2bsk-templates-header {
            background: #f6f7f7;
            padding: 15px;
            margin: 20px 0;
            border: 1px solid #c3c4c7;
            border-radius: 4px;
        }
        .b2bsk-template-section {
            margin: 30px 0;
        }
        .b2bsk-templates-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 15px;
        }
        .b2bsk-template-card {
            background: #fff;
            border: 1px solid #c3c4c7;
            border-radius: 4px;
            padding: 20px;
            position: relative;
        }
        .b2bsk-template-card.predefined {
            border-left: 4px solid #2271b1;
        }
        .b2bsk-template-card.custom {
            border-left: 4px solid #00a32a;
        }
        .template-header {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        .template-icon {
            font-size: 24px;
            margin-right: 10px;
            color: #2271b1;
        }
        .template-title {
            margin: 0;
            font-size: 16px;
            font-weight: 600;
        }
        .template-category {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #f0f0f1;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 11px;
            text-transform: uppercase;
            color: #646970;
        }
        .template-description {
            color: #646970;
            margin-bottom: 15px;
            line-height: 1.4;
        }
        .template-features {
            margin-bottom: 20px;
        }
        .template-features ul {
            margin: 5px 0;
            padding-left: 20px;
        }
        .template-features li {
            color: #646970;
            font-size: 13px;
            margin: 2px 0;
        }
        .template-actions {
            border-top: 1px solid #f0f0f1;
            padding-top: 15px;
            display: flex;
            gap: 10px;
        }
        .template-meta {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid #f0f0f1;
            font-size: 12px;
            color: #646970;
        }
        </style>
        <?php
    }

    /**
     * Render individual template card
     */
    private function render_template_card($template) {
        $category_class = $template['category'] ?? 'predefined';
        ?>
        <div class="b2bsk-template-card <?php echo esc_attr($category_class); ?>" data-template-id="<?php echo esc_attr($template['id']); ?>">
            <div class="template-category"><?php echo esc_html(ucfirst($category_class)); ?></div>
            
            <div class="template-header">
                <?php if (isset($template['icon'])): ?>
                    <span class="template-icon dashicons <?php echo esc_attr($template['icon']); ?>"></span>
                <?php endif; ?>
                <h3 class="template-title"><?php echo esc_html($template['title']); ?></h3>
            </div>
            
            <div class="template-description">
                <?php echo esc_html($template['description']); ?>
            </div>
            
            <?php if (isset($template['features']) && !empty($template['features'])): ?>
            <div class="template-features">
                <strong><?php _e('Features:', 'b2b-sales-kit'); ?></strong>
                <ul>
                    <?php foreach (array_slice($template['features'], 0, 4) as $feature): ?>
                        <li><?php echo esc_html($feature); ?></li>
                    <?php endforeach; ?>
                    <?php if (count($template['features']) > 4): ?>
                        <li><em><?php printf(__('+ %d more features', 'b2b-sales-kit'), count($template['features']) - 4); ?></em></li>
                    <?php endif; ?>
                </ul>
            </div>
            <?php endif; ?>
            
            <div class="template-actions">
                <button type="button" class="button button-primary b2bsk-apply-template" data-template-id="<?php echo esc_attr($template['id']); ?>">
                    <?php _e('Apply Template', 'b2b-sales-kit'); ?>
                </button>
                <button type="button" class="button b2bsk-preview-template" data-template-id="<?php echo esc_attr($template['id']); ?>">
                    <?php _e('Preview', 'b2b-sales-kit'); ?>
                </button>
                <?php if ($category_class === 'custom'): ?>
                    <button type="button" class="button b2bsk-edit-template" data-template-id="<?php echo esc_attr($template['id']); ?>">
                        <?php _e('Edit', 'b2b-sales-kit'); ?>
                    </button>
                <?php endif; ?>
            </div>
            
            <?php if (isset($template['created'])): ?>
            <div class="template-meta">
                <?php printf(__('Created: %s', 'b2b-sales-kit'), date_i18n(get_option('date_format'), strtotime($template['created']))); ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * AJAX handler for applying template
     */
    public function ajax_apply_template() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'b2bsk_template_actions')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')]);
        }

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'b2b-sales-kit')]);
        }

        $role_id = intval($_POST['role_id'] ?? 0);
        $template_id = sanitize_text_field($_POST['template_id'] ?? '');
        $overrides = $_POST['overrides'] ?? [];

        if (!$role_id || !$template_id) {
            wp_send_json_error(['message' => __('Missing role ID or template ID', 'b2b-sales-kit')]);
        }

        $result = $this->apply_template($role_id, $template_id, $overrides);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success([
            'message' => __('Template applied successfully', 'b2b-sales-kit'),
            'redirect' => admin_url('post.php?post=' . $role_id . '&action=edit')
        ]);
    }

    /**
     * AJAX handler for saving custom template
     */
    public function ajax_save_custom_template() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'b2bsk_template_actions')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')]);
        }

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'b2b-sales-kit')]);
        }

        $template_data = $_POST['template_data'] ?? [];

        if (empty($template_data)) {
            wp_send_json_error(['message' => __('No template data provided', 'b2b-sales-kit')]);
        }

        $result = $this->save_custom_template($template_data);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success([
            'message' => __('Template saved successfully', 'b2b-sales-kit'),
            'template_id' => $result
        ]);
    }

    /**
     * AJAX handler for deleting custom template
     */
    public function ajax_delete_custom_template() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'b2bsk_template_actions')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')]);
        }

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'b2b-sales-kit')]);
        }

        $template_id = sanitize_text_field($_POST['template_id'] ?? '');

        if (!$template_id) {
            wp_send_json_error(['message' => __('No template ID provided', 'b2b-sales-kit')]);
        }

        $result = $this->delete_custom_template($template_id);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success(['message' => __('Template deleted successfully', 'b2b-sales-kit')]);
    }

    /**
     * AJAX handler for exporting template
     */
    public function ajax_export_template() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'b2bsk_template_actions')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')]);
        }

        $template_id = sanitize_text_field($_POST['template_id'] ?? '');

        if (!$template_id) {
            wp_send_json_error(['message' => __('No template ID provided', 'b2b-sales-kit')]);
        }

        $result = $this->export_template($template_id);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success([
            'json_data' => $result,
            'filename' => 'b2bsk-template-' . $template_id . '-' . date('Y-m-d') . '.json'
        ]);
    }

    /**
     * AJAX handler for importing template
     */
    public function ajax_import_template() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'b2bsk_template_actions')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')]);
        }

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'b2b-sales-kit')]);
        }

        $json_data = wp_unslash($_POST['json_data'] ?? '');

        if (empty($json_data)) {
            wp_send_json_error(['message' => __('No JSON data provided', 'b2b-sales-kit')]);
        }

        $result = $this->import_template($json_data);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success([
            'message' => __('Template imported successfully', 'b2b-sales-kit'),
            'template_id' => $result
        ]);
    }
}
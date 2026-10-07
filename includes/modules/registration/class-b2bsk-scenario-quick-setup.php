<?php
/**
 * B2B Scenario Quick Setup Class
 * 
 * Comprehensive wizard for setting up complete B2B customer scenarios
 * including registration roles, custom fields, customer groups, and pricing rules
 *
 * @package B2BSalesKit
 * @subpackage Modules\Registration
 */

namespace B2BSalesKit\Modules\Registration;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * B2B Scenario Quick Setup Class
 * 
 * Orchestrates the creation of complete B2B scenarios with integrated:
 * - Registration roles with custom fields
 * - Customer groups with auto-assignment
 * - Dynamic pricing rules with configurable discounts
 * - Approval workflows and notifications
 */
class B2BSK_Scenario_Quick_Setup {

    /**
     * Enhanced template definitions with full B2B scenario configuration
     * @var array
     */
    private $scenario_templates = [];

    /**
     * Constructor
     */
    public function __construct() {
        $this->init_scenario_templates();
    }

    /**
     * Initialize enhanced scenario templates
     */
    private function init_scenario_templates() {
        $this->scenario_templates = [
            'wholesale_customer' => [
                'title' => __('Wholesale Customer', 'b2b-sales-kit'),
                'description' => __('Standard wholesale buyers with bulk purchasing access', 'b2b-sales-kit'),
                'icon' => 'dashicons-store',
                'category' => 'standard',
                'setup_time' => '2 minutes',
                
                // Registration Role Configuration
                'role' => [
                    'title' => __('Wholesale Customer', 'b2b-sales-kit'),
                    'description' => __('Standard wholesale buyers requiring business verification', 'b2b-sales-kit'),
                    'approval_type' => 'manual',
                    'icon' => 'dashicons-store',
                    'features' => [
                        __('Wholesale pricing access', 'b2b-sales-kit'),
                        __('Volume tier discounts', 'b2b-sales-kit'),
                        __('Business verification required', 'b2b-sales-kit'),
                        __('Manual approval process', 'b2b-sales-kit')
                    ]
                ],
                
                // Custom Fields Configuration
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
                        'description' => __('Primary business contact number', 'b2b-sales-kit')
                    ],
                    [
                        'name' => 'tax_id',
                        'label' => __('Tax ID / EIN', 'b2b-sales-kit'),
                        'type' => 'text',
                        'required' => true,
                        'description' => __('Business tax identification number', 'b2b-sales-kit'),
                        'configurable' => true
                    ]
                ],
                
                // Customer Group Integration
                'customer_group' => [
                    'create_group' => true,
                    'group_name' => __('Wholesale Customers', 'b2b-sales-kit'),
                    'auto_assign' => true,
                    'group_settings' => [
                        'hide_prices' => false,
                        'enable_quotes' => true,
                        'show_categories' => 'all'
                    ]
                ],
                
                // Dynamic Pricing Rules
                'pricing_rules' => [
                    [
                        'name' => 'wholesale_base_discount',
                        'type' => 'percentage_discount',
                        'value' => 10,
                        'applies_to' => 'group',
                        'configurable' => true,
                        'config_options' => [
                            'min_value' => 5,
                            'max_value' => 25,
                            'label' => __('Base Wholesale Discount (%)', 'b2b-sales-kit')
                        ]
                    ],
                    [
                        'name' => 'volume_tier_pricing',
                        'type' => 'tiered_discount',
                        'configurable' => true,
                        'tiers' => [
                            ['min_qty' => 50, 'discount' => 2],
                            ['min_qty' => 100, 'discount' => 5]
                        ]
                    ]
                ],
                
                // Configuration Options for Admin
                'config_options' => [
                    'discount_percentage' => [
                        'type' => 'number',
                        'label' => __('Base Discount Percentage', 'b2b-sales-kit'),
                        'default' => 10,
                        'min' => 5,
                        'max' => 25,
                        'step' => 1,
                        'description' => __('Percentage discount for wholesale customers', 'b2b-sales-kit')
                    ],
                    'enable_volume_tiers' => [
                        'type' => 'checkbox',
                        'label' => __('Enable Volume Tier Pricing', 'b2b-sales-kit'),
                        'default' => true,
                        'description' => __('Additional discounts for bulk orders (50+ and 100+ items)', 'b2b-sales-kit')
                    ],
                    'approval_type' => [
                        'type' => 'select',
                        'label' => __('Approval Workflow', 'b2b-sales-kit'),
                        'options' => [
                            'auto' => __('Auto-approve registrations', 'b2b-sales-kit'),
                            'manual' => __('Manual approval required', 'b2b-sales-kit'),
                            'credit_check' => __('Auto-approve with credit verification', 'b2b-sales-kit')
                        ],
                        'default' => 'manual',
                        'description' => __('How new registrations should be handled', 'b2b-sales-kit')
                    ],
                    'require_tax_id' => [
                        'type' => 'checkbox',
                        'label' => __('Require Tax ID/EIN', 'b2b-sales-kit'),
                        'default' => true,
                        'description' => __('Require business tax identification for verification', 'b2b-sales-kit')
                    ]
                ]
            ],
            
            'premium_partner' => [
                'title' => __('Premium B2B Partner', 'b2b-sales-kit'),
                'description' => __('High-volume business partners with enhanced pricing and features', 'b2b-sales-kit'),
                'icon' => 'dashicons-star-filled',
                'category' => 'premium',
                'setup_time' => '3 minutes',
                
                'role' => [
                    'title' => __('Premium B2B Partner', 'b2b-sales-kit'),
                    'description' => __('Established business partners with proven track record', 'b2b-sales-kit'),
                    'approval_type' => 'credit_check',
                    'icon' => 'dashicons-star-filled',
                    'features' => [
                        __('Premium pricing access', 'b2b-sales-kit'),
                        __('Advanced volume discounts', 'b2b-sales-kit'),
                        __('Credit-based auto-approval', 'b2b-sales-kit'),
                        __('Priority customer support', 'b2b-sales-kit'),
                        __('Extended payment terms', 'b2b-sales-kit')
                    ]
                ],
                
                'fields' => [
                    [
                        'name' => 'company_name',
                        'label' => __('Company Name', 'b2b-sales-kit'),
                        'type' => 'text',
                        'required' => true,
                        'description' => __('Legal business name', 'b2b-sales-kit')
                    ],
                    [
                        'name' => 'business_license',
                        'label' => __('Business License Number', 'b2b-sales-kit'),
                        'type' => 'text',
                        'required' => true,
                        'description' => __('State/local business license number', 'b2b-sales-kit')
                    ],
                    [
                        'name' => 'annual_revenue',
                        'label' => __('Annual Revenue Range', 'b2b-sales-kit'),
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            'under_1m' => __('Under $1M', 'b2b-sales-kit'),
                            '1m_5m' => __('$1M - $5M', 'b2b-sales-kit'),
                            '5m_25m' => __('$5M - $25M', 'b2b-sales-kit'),
                            'over_25m' => __('Over $25M', 'b2b-sales-kit')
                        ]
                    ],
                    [
                        'name' => 'years_in_business',
                        'label' => __('Years in Business', 'b2b-sales-kit'),
                        'type' => 'number',
                        'required' => true,
                        'validation' => ['min' => 0, 'max' => 200]
                    ]
                ],
                
                'customer_group' => [
                    'create_group' => true,
                    'group_name' => __('Premium B2B Partners', 'b2b-sales-kit'),
                    'auto_assign' => true,
                    'group_settings' => [
                        'hide_prices' => false,
                        'enable_quotes' => true,
                        'show_categories' => 'all',
                        'priority_support' => true
                    ]
                ],
                
                'pricing_rules' => [
                    [
                        'name' => 'premium_base_discount',
                        'type' => 'percentage_discount',
                        'value' => 20,
                        'configurable' => true,
                        'config_options' => [
                            'min_value' => 15,
                            'max_value' => 35,
                            'label' => __('Premium Partner Discount (%)', 'b2b-sales-kit')
                        ]
                    ],
                    [
                        'name' => 'premium_volume_tiers',
                        'type' => 'tiered_discount',
                        'configurable' => true,
                        'tiers' => [
                            ['min_qty' => 25, 'discount' => 3],
                            ['min_qty' => 100, 'discount' => 7],
                            ['min_qty' => 500, 'discount' => 12]
                        ]
                    ]
                ],
                
                'config_options' => [
                    'discount_percentage' => [
                        'type' => 'number',
                        'label' => __('Premium Discount Percentage', 'b2b-sales-kit'),
                        'default' => 20,
                        'min' => 15,
                        'max' => 35,
                        'step' => 1
                    ],
                    'enable_volume_tiers' => [
                        'type' => 'checkbox',
                        'label' => __('Enable Advanced Volume Tiers', 'b2b-sales-kit'),
                        'default' => true
                    ],
                    'approval_type' => [
                        'type' => 'select',
                        'label' => __('Approval Workflow', 'b2b-sales-kit'),
                        'options' => [
                            'auto' => __('Auto-approve registrations', 'b2b-sales-kit'),
                            'credit_check' => __('Auto-approve with credit verification', 'b2b-sales-kit'),
                            'manual' => __('Manual approval required', 'b2b-sales-kit')
                        ],
                        'default' => 'credit_check'
                    ]
                ]
            ],
            
            'distributor' => [
                'title' => __('Authorized Distributor', 'b2b-sales-kit'),
                'description' => __('Regional distributors with territorial rights and special pricing', 'b2b-sales-kit'),
                'icon' => 'dashicons-networking',
                'category' => 'distributor',
                'setup_time' => '4 minutes',
                
                'role' => [
                    'title' => __('Authorized Distributor', 'b2b-sales-kit'),
                    'description' => __('Regional distributors with territorial distribution rights', 'b2b-sales-kit'),
                    'approval_type' => 'manual',
                    'icon' => 'dashicons-networking',
                    'features' => [
                        __('Distributor pricing access', 'b2b-sales-kit'),
                        __('Territorial protection', 'b2b-sales-kit'),
                        __('Volume-based tier pricing', 'b2b-sales-kit'),
                        __('Contract-based approval', 'b2b-sales-kit'),
                        __('Marketing support materials', 'b2b-sales-kit')
                    ]
                ],
                
                'fields' => [
                    [
                        'name' => 'company_name',
                        'label' => __('Company Name', 'b2b-sales-kit'),
                        'type' => 'text',
                        'required' => true
                    ],
                    [
                        'name' => 'territory_region',
                        'label' => __('Requested Territory/Region', 'b2b-sales-kit'),
                        'type' => 'textarea',
                        'required' => true,
                        'description' => __('Describe the geographic area you wish to serve', 'b2b-sales-kit')
                    ],
                    [
                        'name' => 'distribution_experience',
                        'label' => __('Distribution Experience', 'b2b-sales-kit'),
                        'type' => 'textarea',
                        'required' => true,
                        'description' => __('Describe your experience in product distribution', 'b2b-sales-kit')
                    ],
                    [
                        'name' => 'warehouse_capacity',
                        'label' => __('Warehouse/Storage Capacity', 'b2b-sales-kit'),
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            'small' => __('Small (< 5,000 sq ft)', 'b2b-sales-kit'),
                            'medium' => __('Medium (5,000 - 25,000 sq ft)', 'b2b-sales-kit'),
                            'large' => __('Large (25,000 - 100,000 sq ft)', 'b2b-sales-kit'),
                            'enterprise' => __('Enterprise (> 100,000 sq ft)', 'b2b-sales-kit')
                        ]
                    ]
                ],
                
                'customer_group' => [
                    'create_group' => true,
                    'group_name' => __('Authorized Distributors', 'b2b-sales-kit'),
                    'auto_assign' => true,
                    'group_settings' => [
                        'hide_prices' => false,
                        'enable_quotes' => true,
                        'show_categories' => 'all',
                        'territorial_protection' => true
                    ]
                ],
                
                'pricing_rules' => [
                    [
                        'name' => 'distributor_base_discount',
                        'type' => 'percentage_discount',
                        'value' => 25,
                        'configurable' => true,
                        'config_options' => [
                            'min_value' => 20,
                            'max_value' => 40,
                            'label' => __('Distributor Discount (%)', 'b2b-sales-kit')
                        ]
                    ],
                    [
                        'name' => 'distributor_volume_tiers',
                        'type' => 'tiered_discount',
                        'configurable' => true,
                        'tiers' => [
                            ['min_qty' => 100, 'discount' => 5],
                            ['min_qty' => 500, 'discount' => 10],
                            ['min_qty' => 1000, 'discount' => 15]
                        ]
                    ]
                ],
                
                'config_options' => [
                    'discount_percentage' => [
                        'type' => 'number',
                        'label' => __('Distributor Discount Percentage', 'b2b-sales-kit'),
                        'default' => 25,
                        'min' => 20,
                        'max' => 40,
                        'step' => 1
                    ],
                    'enable_volume_tiers' => [
                        'type' => 'checkbox',
                        'label' => __('Enable Distributor Volume Tiers', 'b2b-sales-kit'),
                        'default' => true
                    ],
                    'approval_type' => [
                        'type' => 'select',
                        'label' => __('Approval Workflow', 'b2b-sales-kit'),
                        'options' => [
                            'manual' => __('Manual approval with contract review', 'b2b-sales-kit'),
                            'credit_check' => __('Credit check + manual review', 'b2b-sales-kit')
                        ],
                        'default' => 'manual'
                    ]
                ]
            ]
        ];
    }

    /**
     * Get all available scenario templates
     */
    public function get_scenario_templates() {
        return apply_filters('b2bsk_scenario_templates', $this->scenario_templates);
    }

    /**
     * Get specific scenario template
     */
    public function get_scenario_template($template_id) {
        $templates = $this->get_scenario_templates();
        return $templates[$template_id] ?? null;
    }

    /**
     * Apply complete B2B scenario setup
     */
    public function apply_scenario($template_id, $configuration = []) {
        $template = $this->get_scenario_template($template_id);
        
        if (!$template) {
            return new \WP_Error('invalid_template', __('Invalid scenario template', 'b2b-sales-kit'));
        }

        try {
            // Start transaction-like behavior
            $created_items = [];
            
            // 1. Create registration role
            $role_id = $this->create_registration_role($template, $configuration);
            if (is_wp_error($role_id)) {
                return $role_id;
            }
            $created_items['role_id'] = $role_id;
            
            // 2. Create custom fields and map to role
            $field_ids = $this->create_custom_fields($template, $role_id, $configuration);
            if (is_wp_error($field_ids)) {
                $this->cleanup_created_items($created_items);
                return $field_ids;
            }
            $created_items['field_ids'] = $field_ids;
            
            // 3. Create customer group (if groups module available)
            $group_id = $this->create_customer_group($template, $configuration);
            if (is_wp_error($group_id)) {
                $this->cleanup_created_items($created_items);
                return $group_id;
            }
            $created_items['group_id'] = $group_id;
            
            // 4. Create pricing rules (if dynamic rules module available)
            $rule_ids = $this->create_pricing_rules($template, $group_id, $configuration);
            if (is_wp_error($rule_ids)) {
                $this->cleanup_created_items($created_items);
                return $rule_ids;
            }
            $created_items['rule_ids'] = $rule_ids;
            
            // 5. Link everything together
            $this->link_role_to_group($role_id, $group_id);
            $this->configure_approval_workflow($role_id, $configuration);
            
            // 6. Cache clearance and notifications
            $this->clear_related_caches();
            
            return $created_items;
            
        } catch (\Exception $e) {
            // Cleanup any created items if something fails
            if (isset($created_items)) {
                $this->cleanup_created_items($created_items);
            }
            
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
                error_log( 'B2B Sales Kit: Scenario creation failed: ' . $e->getMessage() );
            }
            
            return new \WP_Error('scenario_creation_failed', __('Failed to set up registration scenario. Please try again.', 'b2b-sales-kit'));
        }
    }

    /**
     * Create registration role with enhanced configuration
     */
    private function create_registration_role($template, $configuration) {
        $role_config = $template['role'];
        
        // Apply user configuration overrides
        $approval_type = $configuration['approval_type'] ?? $role_config['approval_type'];
        
        $post_data = [
            'post_type' => 'b2bsk_reg_role',
            'post_title' => $role_config['title'],
            'post_content' => $role_config['description'],
            'post_status' => 'publish',
            'meta_input' => [
                '_b2bsk_reg_role_description' => $role_config['description'],
                '_b2bsk_approval_type' => $approval_type,
                '_b2bsk_reg_role_icon' => $role_config['icon'],
                '_b2bsk_scenario_template_id' => $template_id ?? '',
                '_b2bsk_scenario_created_date' => current_time('mysql'),
                '_b2bsk_role_features' => maybe_serialize($role_config['features'])
            ]
        ];
        
        $role_id = wp_insert_post($post_data);
        
        if (is_wp_error($role_id)) {
            return $role_id;
        }
        
        return $role_id;
    }

    /**
     * Create custom fields and map to registration role
     */
    private function create_custom_fields($template, $role_id, $configuration) {
        if (!isset($template['fields']) || empty($template['fields'])) {
            return [];
        }

        $field_ids = [];
        $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
        
        if (!$custom_fields_module) {
            return new \WP_Error('module_not_found', __('Custom Fields module not available', 'b2b-sales-kit'));
        }

        foreach ($template['fields'] as $field_config) {
            // Skip configurable fields that user chose not to include
            if (isset($field_config['configurable']) && $field_config['configurable']) {
                $config_key = 'require_' . $field_config['name'];
                if (isset($configuration[$config_key]) && !$configuration[$config_key]) {
                    continue; // Skip this field
                }
            }
            
            // Check if field already exists
            $existing_field = $this->find_existing_field($field_config['name'], 'registration');
            
            if ($existing_field) {
                // Use existing field and add role mapping
                $field_ids[] = $existing_field->ID;
                $this->add_field_to_role_mapping($existing_field->ID, $role_id);
            } else {
                // Create new field
                $field_id = $this->create_new_field($field_config, $role_id);
                if ($field_id && !is_wp_error($field_id)) {
                    $field_ids[] = $field_id;
                }
            }
        }
        
        // Update role's field count
        update_post_meta($role_id, '_b2bsk_role_field_count', count($field_ids));
        
        return $field_ids;
    }

    /**
     * Find existing field by name and context
     */
    private function find_existing_field($field_name, $context) {
        $existing_fields = get_posts([
            'post_type' => 'b2bsk_custom_field',
            'post_status' => ['publish'],
            'posts_per_page' => 1,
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
            ]
        ]);
        
        return !empty($existing_fields) ? $existing_fields[0] : null;
    }

    /**
     * Create new custom field
     */
    private function create_new_field($field_config, $role_id) {
        $post_data = [
            'post_type' => 'b2bsk_custom_field',
            'post_title' => $field_config['label'],
            'post_status' => 'publish',
            'meta_input' => [
                '_b2bsk_field_name' => $field_config['name'],
                '_b2bsk_field_label' => $field_config['label'],
                '_b2bsk_field_type' => $field_config['type'],
                '_b2bsk_field_required' => $field_config['required'] ? 'yes' : 'no',
                '_b2bsk_field_context' => 'registration',
                '_b2bsk_field_description' => $field_config['description'] ?? '',
                '_b2bsk_field_validation' => isset($field_config['validation']) ? maybe_serialize($field_config['validation']) : '',
                '_b2bsk_field_options' => isset($field_config['options']) ? maybe_serialize($field_config['options']) : '',
                '_b2bsk_field_roles' => maybe_serialize([$role_id]), // Map to role immediately (legacy)
                '_b2bsk_field_role_visibility_mode' => 'specific', // Use proper visibility system
                '_b2bsk_field_allowed_roles' => maybe_serialize([$role_id]), // Map to specific role only
                '_b2bsk_scenario_created' => 'yes'
            ]
        ];
        
        return wp_insert_post($post_data);
    }

    /**
     * Add existing field to role mapping
     */
    private function add_field_to_role_mapping($field_id, $role_id) {
        // Get existing allowed roles from the proper visibility system
        $allowed_roles = get_post_meta($field_id, '_b2bsk_field_allowed_roles', true);
        $allowed_roles = $allowed_roles ? maybe_unserialize($allowed_roles) : [];
        
        if (!in_array($role_id, $allowed_roles)) {
            $allowed_roles[] = $role_id;
            
            // Update the proper visibility system
            update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', 'specific');
            update_post_meta($field_id, '_b2bsk_field_allowed_roles', maybe_serialize($allowed_roles));
            
            // Also update legacy for compatibility
            update_post_meta($field_id, '_b2bsk_field_roles', maybe_serialize($allowed_roles));
        }
    }

    /**
     * Create customer group with auto-assignment
     */
    private function create_customer_group($template, $configuration) {
        if (!isset($template['customer_group']) || !$template['customer_group']['create_group']) {
            return null; // No group creation needed
        }
        
        $groups_module = b2bsk()->get_core()->get_module('groups');
        if (!$groups_module) {
            // Groups module not available, continue without group creation
            return null;
        }

        $group_config = $template['customer_group'];
        
        $group_data = [
            'post_type' => 'b2bsk_group',
            'post_title' => $group_config['group_name'],
            'post_content' => sprintf(
                __('Auto-created customer group for %s registrations', 'b2b-sales-kit'),
                $template['role']['title']
            ),
            'post_status' => 'publish',
            'meta_input' => [
                '_b2bsk_group_settings' => maybe_serialize($group_config['group_settings']),
                '_b2bsk_scenario_created' => 'yes',
                '_b2bsk_group_type' => 'b2b_scenario'
            ]
        ];
        
        $group_id = wp_insert_post($group_data);
        
        if (is_wp_error($group_id)) {
            return $group_id;
        }
        
        return $group_id;
    }

    /**
     * Create pricing rules for customer group
     */
    private function create_pricing_rules($template, $group_id, $configuration) {
        if (!isset($template['pricing_rules']) || empty($template['pricing_rules']) || !$group_id) {
            return []; // No pricing rules or group to apply to
        }
        
        $pricing_module = b2bsk()->get_core()->get_module('dynamic_rules');
        if (!$pricing_module) {
            // Dynamic rules module not available, continue without pricing rules
            return [];
        }

        $rule_ids = [];
        
        foreach ($template['pricing_rules'] as $rule_template) {
            // Skip rules that are configurable and disabled by user
            if (isset($rule_template['configurable']) && $rule_template['configurable']) {
                if ($rule_template['name'] === 'volume_tier_pricing' && 
                    isset($configuration['enable_volume_tiers']) && 
                    !$configuration['enable_volume_tiers']) {
                    continue; // Skip volume tiers if disabled
                }
            }
            
            // Apply user configuration to rule values
            $rule_value = $rule_template['value'] ?? 0;
            if ($rule_template['name'] === 'wholesale_base_discount' || 
                $rule_template['name'] === 'premium_base_discount' ||
                $rule_template['name'] === 'distributor_base_discount') {
                $rule_value = $configuration['discount_percentage'] ?? $rule_value;
            }
            
            $rule_data = [
                'post_type' => 'b2bsk_price_rule',
                'post_title' => sprintf(
                    __('Auto: %s - %s', 'b2b-sales-kit'),
                    $template['role']['title'],
                    $rule_template['name']
                ),
                'post_status' => 'publish',
                'meta_input' => [
                    '_b2bsk_rule_type' => $rule_template['type'],
                    '_b2bsk_rule_value' => $rule_value,
                    '_b2bsk_applies_to_who_type' => 'groups',
                    '_b2bsk_applies_to_who_ids' => maybe_serialize([$group_id]),
                    '_b2bsk_rule_status' => 'active',
                    '_b2bsk_scenario_created' => 'yes',
                    '_b2bsk_rule_tiers' => isset($rule_template['tiers']) ? maybe_serialize($rule_template['tiers']) : ''
                ]
            ];
            
            $rule_id = wp_insert_post($rule_data);
            
            if (!is_wp_error($rule_id)) {
                $rule_ids[] = $rule_id;
            }
        }
        
        return $rule_ids;
    }

    /**
     * Link registration role to customer group
     */
    private function link_role_to_group($role_id, $group_id) {
        if ($group_id) {
            update_post_meta($role_id, '_b2bsk_auto_assign_group', $group_id);
        }
    }

    /**
     * Configure approval workflow
     */
    private function configure_approval_workflow($role_id, $configuration) {
        $approval_type = $configuration['approval_type'] ?? 'manual';
        update_post_meta($role_id, '_b2bsk_approval_type', $approval_type);
        
        // Set additional workflow configuration
        if ($approval_type === 'credit_check') {
            update_post_meta($role_id, '_b2bsk_enable_credit_check', 'yes');
        }
    }

    /**
     * Clear related caches
     */
    private function clear_related_caches() {
        // Clear any plugin-related transients
        delete_transient('b2b_sales_kit_registration_roles');
        delete_transient('b2b_sales_kit_customer_groups');
        delete_transient('b2b_sales_kit_pricing_rules');
        
        // Clear WooCommerce cache if needed
        if (function_exists('wc_delete_product_transients')) {
            wc_delete_product_transients();
        }
    }

    /**
     * Cleanup created items if scenario creation fails
     */
    private function cleanup_created_items($created_items) {
        // Remove created role
        if (isset($created_items['role_id'])) {
            wp_delete_post($created_items['role_id'], true);
        }
        
        // Remove created fields (only if they were created by scenario)
        if (isset($created_items['field_ids'])) {
            foreach ($created_items['field_ids'] as $field_id) {
                $scenario_created = get_post_meta($field_id, '_b2bsk_scenario_created', true);
                if ($scenario_created === 'yes') {
                    wp_delete_post($field_id, true);
                }
            }
        }
        
        // Remove created group
        if (isset($created_items['group_id'])) {
            wp_delete_post($created_items['group_id'], true);
        }
        
        // Remove created pricing rules
        if (isset($created_items['rule_ids'])) {
            foreach ($created_items['rule_ids'] as $rule_id) {
                wp_delete_post($rule_id, true);
            }
        }
    }

    /**
     * Get scenario creation summary for display
     */
    public function get_scenario_summary($created_items, $template_id) {
        $template = $this->get_scenario_template($template_id);
        
        return [
            'template_title' => $template['title'],
            'role_id' => $created_items['role_id'],
            'field_count' => count($created_items['field_ids']),
            'group_created' => !empty($created_items['group_id']),
            'pricing_rules_count' => count($created_items['rule_ids']),
            'success_message' => sprintf(
                __('Your "%s" B2B scenario has been successfully created!', 'b2b-sales-kit'),
                $template['title']
            )
        ];
    }
}
<?php
/**
 * Field Templates Manager
 * 
 * Pre-built field templates for rapid deployment
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Admin
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

use B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Cache;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Field Templates Class
 */
class B2BSK_Field_Templates {

    /**
     * Registered contexts
     * @var array
     */
    private $contexts;

    /**
     * Template directory path within plugin
     */
    const TEMPLATE_DIR = 'templates/fields/';

    /**
     * Theme override directory
     */
    const THEME_OVERRIDE_DIR = 'b2b-sales-kit/fields/';

    /**
     * Constructor
     * 
     * @param array $contexts Registered contexts
     */
    public function __construct($contexts) {
        $this->contexts = $contexts;
    }

    /**
     * Initialize templates
     */
    public function init() {
        add_action('wp_ajax_b2bsk_get_field_templates', [$this, 'get_templates_ajax']);
        add_action('wp_ajax_b2bsk_create_from_template', [$this, 'handle_create_from_template']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_template_scripts']);
    }

    /**
     * Get field templates via AJAX
     */
    public function get_templates_ajax() {
        check_ajax_referer('b2bsk_field_templates', 'nonce');

        $context = sanitize_text_field($_POST['context'] ?? 'registration');
        $templates = $this->get_context_templates($context);

        wp_send_json_success(['templates' => $templates]);
    }

    /**
     * Create fields from template via AJAX
     */
    public function create_from_template_ajax() {
        check_ajax_referer('b2bsk_field_templates', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'b2b-sales-kit')]);
        }

        $template_id = sanitize_text_field($_POST['template_id'] ?? '');
        $context = sanitize_text_field($_POST['context'] ?? '');

        if (empty($template_id) || empty($context)) {
            wp_send_json_error(['message' => __('Template ID and context are required.', 'b2b-sales-kit')]);
        }

        $result = $this->create_from_template($template_id, $context);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }

        wp_send_json_success($result);
    }

    /**
     * Get templates for a specific context
     * 
     * @param string $context Context name
     * @return array Templates array
     */
    public function get_context_templates($context) {
        $templates = [];

        switch ($context) {
            case 'registration':
                $templates = [
                    'b2b_basic' => [
                        'name' => __('B2B Basic Information', 'b2b-sales-kit'),
                        'description' => __('Essential fields for B2B registration', 'b2b-sales-kit'),
                        'fields' => [
                            [
                                'title' => 'Company Name',
                                'label' => __('Company Name', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'yes',
                                'sort_order' => 10,
                                'placeholder' => __('Enter your company name', 'b2b-sales-kit'),
                                'settings' => [
                                    'billing_connection' => 'billing_company',
                                    'add_to_billing' => 'yes',
                                ],
                            ],
                            [
                                'title' => 'Business Type',
                                'label' => __('Type of Business', 'b2b-sales-kit'),
                                'type' => 'select',
                                'required' => 'yes',
                                'sort_order' => 20,
                                'options' => "wholesaler|Wholesaler\nretailer|Retailer\ndistributor|Distributor\nmanufacturer|Manufacturer\nservice|Service Provider",
                            ],
                            [
                                'title' => 'Tax ID',
                                'label' => __('Tax ID / VAT Number', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'no',
                                'sort_order' => 30,
                                'placeholder' => __('Enter your tax ID', 'b2b-sales-kit'),
                            ],
                            [
                                'title' => 'Business Phone',
                                'label' => __('Business Phone', 'b2b-sales-kit'),
                                'type' => 'tel',
                                'required' => 'yes',
                                'sort_order' => 40,
                                'placeholder' => __('Enter business phone number', 'b2b-sales-kit'),
                                'settings' => [
                                    'billing_connection' => 'billing_phone',
                                    'add_to_billing' => 'yes',
                                ],
                            ],
                        ],
                    ],
                    'wholesale_application' => [
                        'name' => __('Wholesale Application', 'b2b-sales-kit'),
                        'description' => __('Complete wholesale registration form', 'b2b-sales-kit'),
                        'fields' => [
                            [
                                'title' => 'Company Information',
                                'label' => __('Company Legal Name', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'yes',
                                'sort_order' => 10,
                                'settings' => [
                                    'billing_connection' => 'billing_company',
                                    'add_to_billing' => 'yes',
                                ],
                            ],
                            [
                                'title' => 'Years in Business',
                                'label' => __('Years in Business', 'b2b-sales-kit'),
                                'type' => 'number',
                                'required' => 'yes',
                                'sort_order' => 20,
                                'placeholder' => __('Enter number of years', 'b2b-sales-kit'),
                            ],
                            [
                                'title' => 'Annual Revenue',
                                'label' => __('Annual Revenue', 'b2b-sales-kit'),
                                'type' => 'select',
                                'required' => 'yes',
                                'sort_order' => 30,
                                'options' => "under_100k|Under $100K\n100k_500k|$100K - $500K\n500k_1m|$500K - $1M\n1m_5m|$1M - $5M\nover_5m|Over $5M",
                            ],
                            [
                                'title' => 'Business License',
                                'label' => __('Business License Number', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'yes',
                                'sort_order' => 40,
                                'placeholder' => __('Enter license number', 'b2b-sales-kit'),
                            ],
                            [
                                'title' => 'Business Address',
                                'label' => __('Business Address', 'b2b-sales-kit'),
                                'type' => 'address_company',
                                'required' => 'yes',
                                'sort_order' => 45,
                            ],
                            [
                                'title' => 'Website',
                                'label' => __('Company Website', 'b2b-sales-kit'),
                                'type' => 'url',
                                'required' => 'no',
                                'sort_order' => 50,
                                'placeholder' => 'https://www.example.com',
                            ],
                            [
                                'title' => 'Trade References',
                                'label' => __('Trade References', 'b2b-sales-kit'),
                                'type' => 'textarea',
                                'required' => 'no',
                                'sort_order' => 60,
                                'placeholder' => __('Please provide 2-3 trade references with contact information', 'b2b-sales-kit'),
                            ],
                            [
                                'title' => 'Resale Certificate',
                                'label' => __('Resale Certificate', 'b2b-sales-kit'),
                                'type' => 'file',
                                'required' => 'no',
                                'sort_order' => 70,
                            ],
                        ],
                    ],
                    'standard_b2b' => [
                        'name' => __('Standard B2B Registration', 'b2b-sales-kit'),
                        'description' => __('Standard fields for B2B customer registration', 'b2b-sales-kit'),
                        'fields' => [
                            [
                                'title' => 'Company Name',
                                'label' => __('Company Name', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'yes',
                                'sort_order' => 10,
                                'settings' => [
                                    'billing_connection' => 'billing_company',
                                    'add_to_billing' => 'yes',
                                ],
                            ],
                            [
                                'title' => 'VAT ID',
                                'label' => __('VAT ID', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'no',
                                'sort_order' => 20,
                                'placeholder' => __('Enter VAT identification number', 'b2b-sales-kit'),
                            ],
                            [
                                'title' => 'Business Phone',
                                'label' => __('Business Phone Number', 'b2b-sales-kit'),
                                'type' => 'tel',
                                'required' => 'yes',
                                'sort_order' => 30,
                                'settings' => [
                                    'billing_connection' => 'billing_phone',
                                    'add_to_billing' => 'yes',
                                ],
                            ],
                        ],
                    ],
                ];
                break;

            case 'checkout':
                $templates = [
                    'purchase_order' => [
                        'name' => __('Purchase Order Information', 'b2b-sales-kit'),
                        'description' => __('Fields for purchase order processing', 'b2b-sales-kit'),
                        'fields' => [
                            [
                                'title' => 'Purchase Order Number',
                                'label' => __('PO Number', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'yes',
                                'sort_order' => 10,
                                'placeholder' => __('Enter PO number', 'b2b-sales-kit'),
                                'settings' => [
                                    'section' => 'billing',
                                ],
                            ],
                            [
                                'title' => 'Department',
                                'label' => __('Department/Cost Center', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'no',
                                'sort_order' => 20,
                                'settings' => [
                                    'section' => 'billing',
                                ],
                            ],
                            [
                                'title' => 'Project Code',
                                'label' => __('Project Code', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'no',
                                'sort_order' => 30,
                                'settings' => [
                                    'section' => 'billing',
                                ],
                            ],
                        ],
                    ],
                    'delivery_instructions' => [
                        'name' => __('Delivery Instructions', 'b2b-sales-kit'),
                        'description' => __('Special delivery requirements', 'b2b-sales-kit'),
                        'fields' => [
                            [
                                'title' => 'Delivery Instructions',
                                'label' => __('Special Delivery Instructions', 'b2b-sales-kit'),
                                'type' => 'textarea',
                                'required' => 'no',
                                'sort_order' => 10,
                                'placeholder' => __('Enter any special delivery instructions', 'b2b-sales-kit'),
                                'settings' => [
                                    'section' => 'shipping',
                                ],
                            ],
                            [
                                'title' => 'Delivery Contact',
                                'label' => __('Delivery Contact Person', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'no',
                                'sort_order' => 20,
                                'settings' => [
                                    'section' => 'shipping',
                                ],
                            ],
                            [
                                'title' => 'Preferred Delivery Time',
                                'label' => __('Preferred Delivery Time', 'b2b-sales-kit'),
                                'type' => 'select',
                                'required' => 'no',
                                'sort_order' => 30,
                                'options' => "morning|Morning (8AM-12PM)\nafternoon|Afternoon (12PM-5PM)\nevening|Evening (5PM-8PM)\nanytime|Any Time",
                                'settings' => [
                                    'section' => 'shipping',
                                ],
                            ],
                        ],
                    ],
                ];
                break;

            case 'quote':
                $templates = [
                    'quote_essentials' => [
                        'name' => __('Quote Request Essentials', 'b2b-sales-kit'),
                        'description' => __('Essential fields for quote requests', 'b2b-sales-kit'),
                        'fields' => [
                            [
                                'title' => 'Project Name',
                                'label' => __('Project Name', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'yes',
                                'sort_order' => 10,
                            ],
                            [
                                'title' => 'Estimated Quantity',
                                'label' => __('Estimated Quantity', 'b2b-sales-kit'),
                                'type' => 'number',
                                'required' => 'yes',
                                'sort_order' => 20,
                            ],
                            [
                                'title' => 'Budget Range',
                                'label' => __('Budget Range', 'b2b-sales-kit'),
                                'type' => 'select',
                                'required' => 'no',
                                'sort_order' => 30,
                                'options' => "under_1k|Under $1,000\n1k_5k|$1,000 - $5,000\n5k_10k|$5,000 - $10,000\n10k_25k|$10,000 - $25,000\nover_25k|Over $25,000",
                            ],
                            [
                                'title' => 'Timeline',
                                'label' => __('Project Timeline', 'b2b-sales-kit'),
                                'type' => 'select',
                                'required' => 'yes',
                                'sort_order' => 40,
                                'options' => "asap|ASAP\nweek|Within 1 Week\nmonth|Within 1 Month\nquarter|Within 3 Months\nflexible|Flexible",
                            ],
                            [
                                'title' => 'Additional Requirements',
                                'label' => __('Additional Requirements', 'b2b-sales-kit'),
                                'type' => 'textarea',
                                'required' => 'no',
                                'sort_order' => 50,
                                'placeholder' => __('Please describe any specific requirements or customizations', 'b2b-sales-kit'),
                            ],
                        ],
                    ],
                    'contact_info' => [
                        'name' => __('Contact Information', 'b2b-sales-kit'),
                        'description' => __('Basic contact fields for quotes', 'b2b-sales-kit'),
                        'fields' => [
                            [
                                'title' => 'Full Name',
                                'label' => __('Full Name', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'yes',
                                'sort_order' => 10,
                                'placeholder' => __('Enter your full name', 'b2b-sales-kit'),
                            ],
                            [
                                'title' => 'Email Address',
                                'label' => __('Email Address', 'b2b-sales-kit'),
                                'type' => 'email',
                                'required' => 'yes',
                                'sort_order' => 20,
                                'placeholder' => __('Enter your email address', 'b2b-sales-kit'),
                            ],
                            [
                                'title' => 'Phone Number',
                                'label' => __('Phone Number', 'b2b-sales-kit'),
                                'type' => 'tel',
                                'required' => 'yes',
                                'sort_order' => 30,
                                'placeholder' => __('Enter your phone number', 'b2b-sales-kit'),
                            ],
                            [
                                'title' => 'Company Name',
                                'label' => __('Company Name', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'yes',
                                'sort_order' => 40,
                                'placeholder' => __('Enter your company name', 'b2b-sales-kit'),
                            ],
                        ],
                    ],
                    'project_details' => [
                        'name' => __('Project Details', 'b2b-sales-kit'),
                        'description' => __('Detailed project information for quotes', 'b2b-sales-kit'),
                        'fields' => [
                            [
                                'title' => 'Project Title',
                                'label' => __('Project Title', 'b2b-sales-kit'),
                                'type' => 'text',
                                'required' => 'yes',
                                'sort_order' => 10,
                            ],
                            [
                                'title' => 'Project Description',
                                'label' => __('Project Description', 'b2b-sales-kit'),
                                'type' => 'textarea',
                                'required' => 'yes',
                                'sort_order' => 20,
                                'placeholder' => __('Provide a detailed description of your project', 'b2b-sales-kit'),
                            ],
                            [
                                'title' => 'Project Timeline',
                                'label' => __('Project Timeline', 'b2b-sales-kit'),
                                'type' => 'select',
                                'required' => 'yes',
                                'sort_order' => 30,
                                'options' => "urgent|Urgent (Within 1 week)\nstandard|Standard (2-4 weeks)\nflexible|Flexible (1-3 months)\nplanning|Planning Stage",
                            ],
                            [
                                'title' => 'Budget Range',
                                'label' => __('Budget Range', 'b2b-sales-kit'),
                                'type' => 'select',
                                'required' => 'no',
                                'sort_order' => 40,
                                'options' => "under_5k|Under $5,000\n5k_15k|$5,000 - $15,000\n15k_50k|$15,000 - $50,000\n50k_100k|$50,000 - $100,000\nover_100k|Over $100,000",
                            ],
                        ],
                    ],
                    'shipping_address' => [
                        'name' => __('Shipping Information', 'b2b-sales-kit'),
                        'description' => __('Shipping address and delivery instructions', 'b2b-sales-kit'),
                        'fields' => [
                            [
                                'title' => 'Shipping Address',
                                'label' => __('Shipping Address', 'b2b-sales-kit'),
                                'type' => 'address_shipping',
                                'required' => 'yes',
                                'sort_order' => 10,
                            ],
                            [
                                'title' => 'Delivery Instructions',
                                'label' => __('Special Delivery Instructions', 'b2b-sales-kit'),
                                'type' => 'textarea',
                                'required' => 'no',
                                'sort_order' => 20,
                                'placeholder' => __('Any special delivery requirements or instructions', 'b2b-sales-kit'),
                            ],
                            [
                                'title' => 'Preferred Delivery Date',
                                'label' => __('Preferred Delivery Date', 'b2b-sales-kit'),
                                'type' => 'date',
                                'required' => 'no',
                                'sort_order' => 30,
                            ],
                        ],
                    ],
                    'service_request' => [
                        'name' => __('Service Request', 'b2b-sales-kit'),
                        'description' => __('Service-based quote request fields', 'b2b-sales-kit'),
                        'fields' => [
                            [
                                'title' => 'Service Type',
                                'label' => __('Type of Service Needed', 'b2b-sales-kit'),
                                'type' => 'select',
                                'required' => 'yes',
                                'sort_order' => 10,
                                'options' => "consulting|Consulting\ninstallation|Installation\nmaintenance|Maintenance\ntraining|Training\nsupport|Support\ncustom|Custom Service",
                            ],
                            [
                                'title' => 'Service Description',
                                'label' => __('Service Description', 'b2b-sales-kit'),
                                'type' => 'textarea',
                                'required' => 'yes',
                                'sort_order' => 20,
                                'placeholder' => __('Describe the service you need in detail', 'b2b-sales-kit'),
                            ],
                            [
                                'title' => 'Service Location',
                                'label' => __('Service Location', 'b2b-sales-kit'),
                                'type' => 'address_company',
                                'required' => 'yes',
                                'sort_order' => 30,
                            ],
                            [
                                'title' => 'Additional Requirements',
                                'label' => __('Additional Requirements', 'b2b-sales-kit'),
                                'type' => 'textarea',
                                'required' => 'no',
                                'sort_order' => 40,
                                'placeholder' => __('Any specific requirements, certifications, or constraints', 'b2b-sales-kit'),
                            ],
                        ],
                    ],
                ];
                break;
        }

        return apply_filters("b2bsk_field_templates_{$context}", $templates);
    }

    /**
     * Create fields from template
     * 
     * @param string $template_id Template identifier
     * @param string $context Target context
     * @return array|WP_Error Success data or error
     */
    public function create_from_template($template_id, $context) {
        $templates = $this->get_context_templates($context);

        if (!isset($templates[$template_id])) {
            return new \WP_Error('template_not_found', __('Template not found.', 'b2b-sales-kit'));
        }

        $template = $templates[$template_id];
        $created_fields = [];

        foreach ($template['fields'] as $field_data) {
            $field_id = $this->create_field_from_template($field_data, $context);

            if (is_wp_error($field_id)) {
                // Log error but continue
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
                	error_log('B2B Sales Kit: Failed to create field: ' . $field_id->get_error_message());
                }
                continue;
            }

            $created_fields[] = [
                'id' => $field_id,
                'title' => $field_data['title'],
                'type' => $field_data['type'],
            ];
        }

        // Clear caches
        $this->clear_template_caches($context);

        return [
            'message' => sprintf(
                __('%d fields created from template "%s".', 'b2b-sales-kit'),
                count($created_fields),
                $template['name']
            ),
            'created_fields' => $created_fields,
            'template_name' => $template['name'],
        ];
    }

    /**
     * Create a single field from template data
     * 
     * @param array $field_data Field template data
     * @param string $context Target context
     * @return int|WP_Error Field ID or error
     */
    private function create_field_from_template($field_data, $context) {
        // Create new field post
        $post_data = [
            'post_title' => $field_data['title'],
            'post_type' => 'b2bsk_custom_field',
            'post_status' => 'publish',
            'menu_order' => $field_data['sort_order'] ?? 0,
        ];

        $field_id = wp_insert_post($post_data);

        if (is_wp_error($field_id)) {
            return $field_id;
        }

        // Set field meta
        update_post_meta($field_id, '_b2bsk_field_context', $context);
        update_post_meta($field_id, '_b2bsk_field_type', $field_data['type']);
        update_post_meta($field_id, '_b2bsk_field_label', $field_data['label']);
        update_post_meta($field_id, '_b2bsk_field_required', $field_data['required'] ?? 'no');
        update_post_meta($field_id, '_b2bsk_field_enabled', 'yes');

        if (!empty($field_data['placeholder'])) {
            update_post_meta($field_id, '_b2bsk_field_placeholder', $field_data['placeholder']);
        }

        if (!empty($field_data['options'])) {
            update_post_meta($field_id, '_b2bsk_field_options', $field_data['options']);
        }

        if (!empty($field_data['default_value'])) {
            update_post_meta($field_id, '_b2bsk_field_default', $field_data['default_value']);
        }

        // Context-specific settings
        if (!empty($field_data['settings'])) {
            foreach ($field_data['settings'] as $key => $value) {
                update_post_meta($field_id, '_b2bsk_field_' . $key, $value);
            }
        }

        // Add template source for tracking
        update_post_meta($field_id, '_b2bsk_field_template_source', $field_data['template_id'] ?? 'manual');

        return $field_id;
    }

    /**
     * Get template path for a field type
     * 
     * @param string $field_type Field type
     * @param string $context Optional context for context-specific templates
     * @return string|false Template path or false if not found
     */
    public function get_template_path($field_type, $context = '') {
        $template_files = [];

        // Context-specific template first
        if ($context) {
            $template_files[] = "{$context}-{$field_type}.php";
        }

        // Generic field type template
        $template_files[] = "{$field_type}.php";

        // Fallback to default template
        $template_files[] = 'default.php';

        foreach ($template_files as $template_file) {
            // Check theme override first
            $theme_path = get_template_directory() . '/' . self::THEME_OVERRIDE_DIR . $template_file;
            if (file_exists($theme_path)) {
                return $theme_path;
            }

            // Check child theme override
            if (is_child_theme()) {
                $child_theme_path = get_stylesheet_directory() . '/' . self::THEME_OVERRIDE_DIR . $template_file;
                if (file_exists($child_theme_path)) {
                    return $child_theme_path;
                }
            }

            // Check plugin template
            $plugin_path = $this->get_plugin_template_dir() . $template_file;
            if (file_exists($plugin_path)) {
                return $plugin_path;
            }
        }

        return false;
    }

    /**
     * Render a field template
     * 
     * @param string $field_type Field type
     * @param array $args Template arguments
     * @param string $context Optional context
     * @return string Rendered HTML
     */
    public function render_template($field_type, $args = [], $context = '') {
        $template_path = $this->get_template_path($field_type, $context);

        if (!$template_path) {
            return $this->render_fallback_template($args);
        }

        // Set default args
        $default_args = [
            'field_id'      => '',
            'field_name'    => '',
            'field_value'   => '',
            'field_label'   => '',
            'field_type'    => $field_type,
            'placeholder'   => '',
            'required'      => false,
            'css_class'     => '',
            'options'       => [],
            'attributes'    => [],
            'context'       => $context,
        ];

        $args = wp_parse_args($args, $default_args);

        // Extract variables for template
        extract($args);

        ob_start();
        include $template_path;
        return ob_get_clean();
    }

    /**
     * Render fallback template when specific template not found
     * 
     * @param array $args Template arguments
     * @return string Rendered HTML
     */
    private function render_fallback_template($args) {
        $field_type = $args['field_type'] ?? 'text';
        $field_id = $args['field_id'] ?? '';
        $field_name = $args['field_name'] ?? '';
        $field_value = $args['field_value'] ?? '';
        $placeholder = $args['placeholder'] ?? '';
        $required = $args['required'] ?? false;
        $css_class = $args['css_class'] ?? '';

        $input_type = in_array($field_type, ['text', 'email', 'tel', 'url', 'password', 'number', 'date', 'time']) 
                     ? $field_type : 'text';

        $attributes = [
            'type' => $input_type,
            'id' => $field_id,
            'name' => $field_name,
            'value' => esc_attr($field_value),
            'class' => 'b2bsk-field b2bsk-field-' . $field_type . ' ' . $css_class,
        ];

        if ($placeholder) {
            $attributes['placeholder'] = esc_attr($placeholder);
        }

        if ($required) {
            $attributes['required'] = 'required';
        }

        $attr_string = '';
        foreach ($attributes as $attr => $value) {
            $attr_string .= sprintf(' %s="%s"', $attr, $value);
        }

        return sprintf('<input%s />', $attr_string);
    }

    /**
     * Get plugin template directory path
     * 
     * @return string
     */
    private function get_plugin_template_dir() {
        return dirname(__FILE__) . '/../' . self::TEMPLATE_DIR;
    }

    /**
     * Enqueue template scripts
     * 
     * @param string $hook Current admin page hook
     */
    public function enqueue_template_scripts($hook) {
        if ($hook !== 'edit.php' || $_GET['post_type'] !== 'b2bsk_custom_field') {
            return;
        }

        wp_localize_script('b2bsk-custom-fields-admin', 'b2bskFieldTemplates', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2bsk_field_templates'),
            'strings' => [
                'creatingFields' => __('Creating fields...', 'b2b-sales-kit'),
                'fieldsCreated' => __('Fields created successfully!', 'b2b-sales-kit'),
                'templateError' => __('Failed to create fields from template.', 'b2b-sales-kit'),
            ],
        ]);
    }

    /**
     * Clear template-related caches
     * 
     * @param string $context Context to clear
     */
    private function clear_template_caches($context) {
        switch ($context) {
            case 'checkout':
                delete_transient('b2bsk_active_checkout_fields');
                break;
            case 'registration':
                delete_transient('b2bsk_active_registration_fields');
                break;
            case 'quote':
                delete_transient('b2bsk_active_quote_fields');
                global $wpdb;
                $wpdb->query(
                    $wpdb->prepare(
                        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                        $wpdb->esc_like( 'b2b_sales_kit_quote_fields_' ) . '%'
                    )
                );
                break;
        }

        // Clear general plugin transients
        if (class_exists('B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Cache')) {
            B2BSK_Field_Cache::clear_context_cache($context);
        }
    }

    /**
     * Build HTML attributes string from array
     * 
     * @param array $attributes Attributes array
     * @return string Attributes string
     */
    public function build_attributes_string($attributes) {
        $attr_parts = [];
        foreach ($attributes as $attr => $value) {
            if (is_bool($value)) {
                if ($value) {
                    $attr_parts[] = esc_attr($attr);
                }
            } else {
                $attr_parts[] = sprintf('%s="%s"', esc_attr($attr), esc_attr($value));
            }
        }
        return implode(' ', $attr_parts);
    }

    /**
     * Handle AJAX request to get templates
     */
    public function handle_get_templates() {
        check_ajax_referer('b2bsk_field_templates', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'b2b-sales-kit')]);
        }
        
        $context = sanitize_text_field($_POST['context'] ?? '');
        
        if (empty($context)) {
            wp_send_json_error(['message' => __('Context is required.', 'b2b-sales-kit')]);
        }
        
        $context_templates = $this->get_templates_for_context($context);
        
        wp_send_json_success([
            'templates' => $context_templates,
            'context' => $context,
        ]);
    }

    /**
     * Handle AJAX request to create from template
     */
    public function handle_create_from_template() {
        check_ajax_referer('b2bsk_field_templates', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'b2b-sales-kit')]);
        }
        
        $template_id = sanitize_text_field($_POST['template_id'] ?? '');
        $context = sanitize_text_field($_POST['context'] ?? '');
        
        if (empty($template_id) || empty($context)) {
            wp_send_json_error(['message' => __('Template ID and context are required.', 'b2b-sales-kit')]);
        }
        
        $result = $this->create_from_template($template_id, $context);
        
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }
        
        // Result is an array with message, created_fields, etc.
        wp_send_json_success([
            'message' => $result['message'],
            'created_count' => count($result['created_fields'] ?? []),
            'created_fields' => $result['created_fields'] ?? [],
            'template_name' => $result['template_name'] ?? '',
        ]);
    }
}
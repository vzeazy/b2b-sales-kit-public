<?php
/**
 * Registration AJAX Handler
 * 
 * Handles AJAX requests for dynamic field loading and role-specific functionality
 *
 * @package B2BSalesKit
 * @subpackage Modules\Registration
 */

namespace B2BSalesKit\Modules\Registration;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Registration AJAX Handler Class
 * 
 * Processes AJAX requests for registration role functionality
 */
class B2BSK_Registration_Ajax {

    /**
     * Initialize the AJAX handler
     */
    public function init() {
        // Public AJAX endpoints (for logged-in and non-logged-in users)
        add_action('wp_ajax_b2bsk_load_role_fields', array($this, 'load_role_fields'));
        add_action('wp_ajax_nopriv_b2bsk_load_role_fields', array($this, 'load_role_fields'));
        
        add_action('wp_ajax_b2bsk_validate_role_data', array($this, 'validate_role_data'));
        add_action('wp_ajax_nopriv_b2bsk_validate_role_data', array($this, 'validate_role_data'));
        
        // Admin-only AJAX endpoints
        add_action('wp_ajax_b2bsk_get_role_config', array($this, 'get_role_config'));
        add_action('wp_ajax_b2bsk_update_role_config', array($this, 'update_role_config'));
    }

    /**
     * Load role-specific fields via AJAX
     */
    public function load_role_fields() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_registration_ajax')) {
            wp_send_json_error(array(
                'message' => esc_html__('Security verification failed.', 'b2b-sales-kit')
            ));
        }

        $role_id = intval($_POST['role_id'] ?? 0);
        if (!$role_id) {
            wp_send_json_error(array(
                'message' => esc_html__('Invalid role ID provided.', 'b2b-sales-kit')
            ));
        }

        // Verify role exists and is enabled
        $role = get_post($role_id);
        if (!$role || $role->post_type !== 'b2bsk_reg_role') {
            wp_send_json_error(array(
                'message' => esc_html__('Registration role not found.', 'b2b-sales-kit')
            ));
        }

        $role_status = get_post_meta($role_id, '_b2bsk_reg_role_status', true);
        if ($role_status !== 'yes') {
            wp_send_json_error(array(
                'message' => esc_html__('Registration role is not available.', 'b2b-sales-kit')
            ));
        }

        try {
            // Get role-specific field configuration
            $fields_config = $this->get_role_fields_config($role_id);
            
            // Get field validation rules
            $validation_config = $this->get_role_validation_config($role_id);
            
            // Get field groups for role
            $field_groups = $this->get_role_field_groups($role_id);
            
            // Build response data
            $response_data = array(
                'role_id' => $role_id,
                'role_name' => $role->post_title,
                'fields' => $fields_config,
                'validation' => $validation_config,
                'field_groups' => $field_groups,
                'timestamp' => time()
            );

            // Apply filters for extensibility
            $response_data = apply_filters('b2bsk_role_fields_response', $response_data, $role_id);

            wp_send_json_success($response_data);

        } catch (Exception $e) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            	error_log('B2BSK Registration Ajax Error: ' . $e->getMessage());
            }
            wp_send_json_error(array(
                'message' => __('Failed to load role fields. Please try again.', 'b2b-sales-kit')
            ));
        }
    }

    /**
     * Get role-specific fields configuration
     * 
     * @param int $role_id Registration role ID
     * @return array Fields configuration
     */
    private function get_role_fields_config($role_id) {
        $fields_config = array();

        // Check if Custom Fields module is available
        if (!function_exists('b2bsk') || !b2bsk()->get_core()) {
            return $fields_config;
        }

        $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
        if (!$custom_fields_module) {
            return $fields_config;
        }

        // Get field manager
        $field_manager = $custom_fields_module->get_field_manager();
        if (!$field_manager || !method_exists($field_manager, 'get_fields_for_role')) {
            // Fallback to basic field loading if role-aware methods not yet implemented
            return $this->get_basic_fields_config();
        }

        // Get role-specific fields
        $role_fields = $field_manager->get_fields_for_role('registration', $role_id);
        
        foreach ($role_fields as $field) {
            $field_id = $field->get_id();
            $fields_config[$field_id] = array(
                'visible' => true,
                'required' => $field->is_required_for_role($role_id),
                'field_type' => $field->get_type(),
                'label' => $field->get_label(),
                'placeholder' => $field->get_placeholder(),
                'validation' => $field->get_validation_rules()
            );
        }

        return $fields_config;
    }

    /**
     * Get basic fields configuration (fallback)
     * 
     * @return array Basic fields configuration
     */
    private function get_basic_fields_config() {
        // Return basic registration fields visibility
        return array(
            'billing_company' => array(
                'visible' => true,
                'required' => true,
                'field_type' => 'text'
            ),
            'billing_phone' => array(
                'visible' => true,
                'required' => true,
                'field_type' => 'tel'
            )
        );
    }

    /**
     * Get role validation configuration
     * 
     * @param int $role_id Registration role ID
     * @return array Validation configuration
     */
    private function get_role_validation_config($role_id) {
        $validation_config = array(
            'rules' => array(),
            'messages' => array()
        );

        // Get role-specific validation requirements
        $required_fields = get_post_meta($role_id, '_b2bsk_reg_role_required_fields', true);
        if ($required_fields) {
            $required_fields = maybe_unserialize($required_fields);
            foreach ($required_fields as $field_id) {
                $validation_config['rules'][$field_id] = array(
                    'required' => true
                );
            }
        }

        return apply_filters('b2bsk_role_validation_config', $validation_config, $role_id);
    }

    /**
     * Get role-specific field groups
     * 
     * @param int $role_id Registration role ID
     * @return array Field groups configuration
     */
    private function get_role_field_groups($role_id) {
        $field_groups = array();

        // Check if Custom Fields module with groups is available
        if (!function_exists('b2bsk') || !b2bsk()->get_core()) {
            return $field_groups;
        }

        $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
        if (!$custom_fields_module) {
            return $field_groups;
        }

        // Get group manager
        if (method_exists($custom_fields_module, 'get_group_manager')) {
            $group_manager = $custom_fields_module->get_group_manager();
            if ($group_manager && method_exists($group_manager, 'get_groups_for_role')) {
                $role_groups = $group_manager->get_groups_for_role('registration', $role_id);
                
                foreach ($role_groups as $group) {
                    $field_groups[] = array(
                        'id' => $group->term_id,
                        'name' => $group->name,
                        'description' => $group->description,
                        'visible' => true
                    );
                }
            }
        }

        return $field_groups;
    }

    /**
     * Validate role-specific data via AJAX
     */
    public function validate_role_data() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_registration_ajax')) {
            wp_send_json_error(array(
                'message' => __('Security verification failed.', 'b2b-sales-kit')
            ));
        }

        $role_id = intval($_POST['role_id'] ?? 0);
        $form_data = $_POST['form_data'] ?? array();

        if (!$role_id) {
            wp_send_json_error(array(
                'message' => __('Invalid role ID provided.', 'b2b-sales-kit')
            ));
        }

        try {
            $validation_result = $this->validate_form_data($role_id, $form_data);
            
            if ($validation_result['valid']) {
                wp_send_json_success(array(
                    'message' => __('Validation passed.', 'b2b-sales-kit'),
                    'validated_data' => $validation_result['data']
                ));
            } else {
                wp_send_json_error(array(
                    'message' => __('Validation failed.', 'b2b-sales-kit'),
                    'errors' => $validation_result['errors']
                ));
            }

        } catch (Exception $e) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            	error_log('B2BSK Registration Validation Error: ' . $e->getMessage());
            }
            wp_send_json_error(array(
                'message' => __('Validation failed. Please try again.', 'b2b-sales-kit')
            ));
        }
    }

    /**
     * Validate form data against role requirements
     * 
     * @param int $role_id Registration role ID
     * @param array $form_data Form data to validate
     * @return array Validation result
     */
    private function validate_form_data($role_id, $form_data) {
        $result = array(
            'valid' => true,
            'errors' => array(),
            'data' => array()
        );

        // Get role requirements
        $required_fields = get_post_meta($role_id, '_b2bsk_reg_role_required_fields', true);
        if ($required_fields) {
            $required_fields = maybe_unserialize($required_fields);
            
            foreach ($required_fields as $field_id) {
                if (empty($form_data[$field_id])) {
                    $result['valid'] = false;
                    $result['errors'][$field_id] = __('This field is required.', 'b2b-sales-kit');
                } else {
                    $result['data'][$field_id] = sanitize_text_field($form_data[$field_id]);
                }
            }
        }

        return apply_filters('b2bsk_role_form_validation', $result, $role_id, $form_data);
    }

    /**
     * Get role configuration (admin only)
     */
    public function get_role_config() {
        // Check admin permissions
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions.', 'b2b-sales-kit')
            ));
        }

        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_registration_admin')) {
            wp_send_json_error(array(
                'message' => __('Security verification failed.', 'b2b-sales-kit')
            ));
        }

        $role_id = intval($_POST['role_id'] ?? 0);
        if (!$role_id) {
            wp_send_json_error(array(
                'message' => __('Invalid role ID provided.', 'b2b-sales-kit')
            ));
        }

        $role = get_post($role_id);
        if (!$role || $role->post_type !== 'b2bsk_reg_role') {
            wp_send_json_error(array(
                'message' => __('Registration role not found.', 'b2b-sales-kit')
            ));
        }

        // Get role configuration
        $config = array(
            'id' => $role_id,
            'title' => $role->post_title,
            'status' => get_post_meta($role_id, '_b2bsk_reg_role_status', true),
            'approval' => get_post_meta($role_id, '_b2bsk_reg_role_approval', true),
            'auto_group' => get_post_meta($role_id, '_b2bsk_reg_role_auto_group', true),
            'icon' => get_post_meta($role_id, '_b2bsk_reg_role_icon', true),
            'description' => get_post_meta($role_id, '_b2bsk_reg_role_description', true),
            'features' => get_post_meta($role_id, '_b2bsk_reg_role_features', true),
            'color' => get_post_meta($role_id, '_b2bsk_reg_role_color', true),
            'required_fields' => get_post_meta($role_id, '_b2bsk_reg_role_required_fields', true),
            'optional_fields' => get_post_meta($role_id, '_b2bsk_reg_role_optional_fields', true),
            'hidden_fields' => get_post_meta($role_id, '_b2bsk_reg_role_hidden_fields', true)
        );

        wp_send_json_success($config);
    }

    /**
     * Update role configuration (admin only)
     */
    public function update_role_config() {
        // Check admin permissions
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions.', 'b2b-sales-kit')
            ));
        }

        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_registration_admin')) {
            wp_send_json_error(array(
                'message' => __('Security verification failed.', 'b2b-sales-kit')
            ));
        }

        $role_id = intval($_POST['role_id'] ?? 0);
        $config_data = $_POST['config'] ?? array();

        if (!$role_id) {
            wp_send_json_error(array(
                'message' => __('Invalid role ID provided.', 'b2b-sales-kit')
            ));
        }

        try {
            // Update role meta data
            $meta_fields = array(
                '_b2bsk_reg_role_icon',
                '_b2bsk_reg_role_description', 
                '_b2bsk_reg_role_features',
                '_b2bsk_reg_role_color',
                '_b2bsk_reg_role_required_fields',
                '_b2bsk_reg_role_optional_fields',
                '_b2bsk_reg_role_hidden_fields'
            );

            foreach ($meta_fields as $meta_key) {
                $config_key = str_replace('_b2bsk_reg_role_', '', $meta_key);
                if (isset($config_data[$config_key])) {
                    $value = $config_data[$config_key];
                    
                    // Serialize arrays
                    if (in_array($config_key, array('features', 'required_fields', 'optional_fields', 'hidden_fields'))) {
                        $value = maybe_serialize($value);
                    } else {
                        $value = sanitize_text_field($value);
                    }
                    
                    update_post_meta($role_id, $meta_key, $value);
                }
            }

            // Clear related caches
            if (function_exists('b2bsk') && b2bsk()->get_core()) {
                $helper = b2bsk()->get_core()->get_helper();
                if ($helper && method_exists($helper, 'clear_plugin_transients')) {
                    $helper->clear_plugin_transients();
                }
            }

            wp_send_json_success(array(
                'message' => __('Role configuration updated successfully.', 'b2b-sales-kit')
            ));

        } catch (Exception $e) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            	error_log('B2BSK Role Config Update Error: ' . $e->getMessage());
            }
            wp_send_json_error(array(
                'message' => __('Failed to update role configuration.', 'b2b-sales-kit')
            ));
        }
    }
}
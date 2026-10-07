<?php
/**
 * Role-Aware Registration Context
 * 
 * Extends registration context to provide role-specific field visibility and validation
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Contexts
 */

namespace B2BSalesKit\Modules\CustomFields\Contexts;

use B2BSalesKit\Modules\CustomFields\Core\B2BSK_Custom_Field;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Role-Aware Registration Context Class
 * 
 * Handles role-specific field visibility and requirements for registration
 */
class B2BSK_Role_Aware_Registration_Context extends B2BSK_Registration_Context {

    /**
     * Current registration role ID
     * @var int|null
     */
    private $current_role_id = null;

    /**
     * Role fields cache
     * @var array
     */
    private $role_fields_cache = array();

    /**
     * Initialize role-aware context
     */
    public function init() {
        parent::init();
        
        // Add role-specific hooks
        add_action('init', array($this, 'detect_current_role'), 20);
        add_filter('b2bsk_field_visible', array($this, 'filter_field_visibility_by_role'), 10, 3);
        add_filter('b2bsk_field_required', array($this, 'filter_field_requirement_by_role'), 10, 3);
        
        // Keep role-field loading centralized in Registration_Ajax to avoid
        // duplicate handlers on the same action name.
    }

    /**
     * Detect current registration role
     */
    public function detect_current_role() {
        // Check POST data for role selection
        if (isset($_POST['b2bsk_user_type']) && !empty($_POST['b2bsk_user_type'])) {
            $this->current_role_id = intval($_POST['b2bsk_user_type']);
            return;
        }

        // Check AJAX request for role ID
        if (defined('DOING_AJAX') && DOING_AJAX && isset($_POST['role_id'])) {
            $this->current_role_id = intval($_POST['role_id']);
            return;
        }

        // Check session/cookies for persistent role selection
        if (isset($_SESSION['b2bsk_selected_role'])) {
            $this->current_role_id = intval($_SESSION['b2bsk_selected_role']);
            return;
        }

        // No role selected
        $this->current_role_id = null;
    }

    /**
     * Set current role ID
     * 
     * @param int $role_id Role ID
     */
    public function set_current_role($role_id) {
        $this->current_role_id = intval($role_id);
    }

    /**
     * Get current role ID
     * 
     * @return int|null
     */
    public function get_current_role() {
        return $this->current_role_id;
    }

    /**
     * Check if field is visible for current role
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @return bool
     */
    public function is_field_visible_for_role(B2BSK_Custom_Field $field) {
        // If no role selected, show all fields (fallback to parent behavior)
        if (!$this->current_role_id) {
            return parent::is_field_visible($field);
        }

        return $this->is_field_visible_for_specific_role($field, $this->current_role_id);
    }

    /**
     * Check if field is visible for specific role
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param int $role_id Role ID
     * @return bool
     */
    public function is_field_visible_for_specific_role(B2BSK_Custom_Field $field, $role_id) {
        // First check if field is visible via group assignment
        if ($this->is_field_visible_via_group_assignment($field, $role_id)) {
            return true;
        }

        // Check if field has role visibility settings
        if (method_exists($field, 'is_visible_for_role')) {
            return $field->is_visible_for_role($role_id);
        }

        // Fallback: check role visibility via meta
        $visibility_mode = get_post_meta($field->get_id(), '_b2bsk_field_role_visibility_mode', true);
        
        if ($visibility_mode === 'specific') {
            $allowed_roles = get_post_meta($field->get_id(), '_b2bsk_field_allowed_roles', true);
            $allowed_roles = $allowed_roles ? maybe_unserialize($allowed_roles) : array();
            return in_array($role_id, $allowed_roles);
        }

        // Default to visible (mode 'all' or not set)
        return true;
    }

    /**
     * Check if field is required for current role
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @return bool
     */
    public function is_field_required_for_role(B2BSK_Custom_Field $field) {
        // If no role selected, use default requirement
        if (!$this->current_role_id) {
            return $field->is_required();
        }

        return $this->is_field_required_for_specific_role($field, $this->current_role_id);
    }

    /**
     * Check if field is required for specific role
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param int $role_id Role ID
     * @return bool
     */
    public function is_field_required_for_specific_role(B2BSK_Custom_Field $field, $role_id) {
        // Check if field has role requirement methods
        if (method_exists($field, 'is_required_for_role')) {
            return $field->is_required_for_role($role_id);
        }

        // Fallback: check role requirements via meta
        $required_for_roles = get_post_meta($field->get_id(), '_b2bsk_field_required_for_roles', true);
        if ($required_for_roles) {
            $required_for_roles = maybe_unserialize($required_for_roles);
            return in_array($role_id, $required_for_roles);
        }

        // Default to field's base requirement
        return $field->is_required();
    }

    /**
     * Get fields for specific role
     * 
     * @param int $role_id Role ID
     * @return array Array of B2BSK_Custom_Field objects
     */
    public function get_fields_for_role($role_id) {
        // Check cache first
        if (isset($this->role_fields_cache[$role_id])) {
            return $this->role_fields_cache[$role_id];
        }

        // Get field manager
        if (!function_exists('b2bsk') || !b2bsk()->get_core()) {
            return array();
        }

        $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
        if (!$custom_fields_module) {
            return array();
        }

        $field_manager = $custom_fields_module->get_field_manager();
        
        // Try role-aware method first
        if ($field_manager && method_exists($field_manager, 'get_fields_for_role')) {
            $fields = $field_manager->get_fields_for_role('registration', $role_id);
        } else {
            // Fallback: filter all registration fields
            $all_fields = $field_manager->get_active_fields('registration');
            $fields = array_filter($all_fields, function($field) use ($role_id) {
                return $this->is_field_visible_for_specific_role($field, $role_id);
            });
        }

        // Cache the result
        $this->role_fields_cache[$role_id] = $fields;

        return $fields;
    }

    /**
     * Override parent render registration fields to be role-aware
     */
    public function render_registration_fields() {
        // If no role selected yet, don't render any fields (they'll be loaded dynamically)
        if (!$this->current_role_id) {
            // Render role selection placeholder
            echo '<div id="b2bsk-dynamic-fields-container">';
            echo '<p class="b2bsk-fields-placeholder">' . 
                 esc_html__('Additional fields will appear after selecting your account type.', 'b2b-sales-kit') . 
                 '</p>';
            echo '</div>';
            return;
        }

        // Render role-specific fields
        $fields = $this->get_fields_for_role($this->current_role_id);
        
        echo '<div id="b2bsk-dynamic-fields-container" data-role-id="' . esc_attr($this->current_role_id) . '">';
        
        foreach ($fields as $field) {
            if ($this->is_field_visible_for_specific_role($field, $this->current_role_id)) {
                // Override field requirement based on role
                $original_required = $field->is_required();
                $role_required = $this->is_field_required_for_specific_role($field, $this->current_role_id);
                
                // Temporarily set role-specific requirement
                if ($role_required !== $original_required) {
                    add_filter('b2bsk_field_required_' . $field->get_id(), function() use ($role_required) {
                        return $role_required;
                    });
                }
                
                echo $this->render_field($field);
            }
        }
        
        echo '</div>';
    }

    /**
     * Override parent validate registration fields to be role-aware
     */
    public function validate_registration_fields($errors, $username, $email) {
        if (!$this->current_role_id) {
            return $errors;
        }

        $fields = $this->get_fields_for_role($this->current_role_id);
        
        foreach ($fields as $field) {
            if ($this->is_field_visible_for_specific_role($field, $this->current_role_id)) {
                $field_name = $field->get_html_name();
                $value = $_POST[$field_name] ?? '';
                
                // Use role-specific validation
                $validation_result = $this->validate_field_for_role($field, $value, $this->current_role_id);
                if (is_wp_error($validation_result)) {
                    $errors->add($validation_result->get_error_code(), $validation_result->get_error_message());
                }
            }
        }
        
        return $errors;
    }

    /**
     * Validate field for specific role
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Field value
     * @param int $role_id Role ID
     * @return true|WP_Error
     */
    public function validate_field_for_role(B2BSK_Custom_Field $field, $value, $role_id) {
        // Check if field is required for this role
        $is_required = $this->is_field_required_for_specific_role($field, $role_id);
        
        if ($is_required && empty($value)) {
            return new \WP_Error(
                'field_required',
                sprintf(__('%s is required.', 'b2b-sales-kit'), $field->get_label())
            );
        }

        // Use parent validation for other checks
        return parent::validate_field($field, $value);
    }

    /**
     * Override parent save registration data to be role-aware
     */
    public function save_registration_data($customer_id) {
        if (!$this->current_role_id) {
            // Fallback to parent behavior
            parent::save_registration_data($customer_id);
            return;
        }

        $fields = $this->get_fields_for_role($this->current_role_id);
        
        foreach ($fields as $field) {
            if ($this->is_field_visible_for_specific_role($field, $this->current_role_id)) {
                $field_name = $field->get_html_name();
                $value = $_POST[$field_name] ?? '';
                
                $this->save_field_data($field, $value, $customer_id);
            }
        }

        // Save the registration role used
        update_user_meta($customer_id, '_b2bsk_registration_role_id', $this->current_role_id);
    }

    /**
     * AJAX handler for loading role fields
     */
    public function ajax_load_role_fields() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_registration_ajax')) {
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

        // Set current role for this request
        $this->set_current_role($role_id);

        try {
            // Get fields for role
            $fields = $this->get_fields_for_role($role_id);
            
            // Build fields configuration
            $fields_config = array();
            $field_groups = array();
            
            foreach ($fields as $field) {
                $field_id = $field->get_html_id();
                $fields_config[$field_id] = array(
                    'visible' => true,
                    'required' => $this->is_field_required_for_specific_role($field, $role_id),
                    'field_type' => $field->get_type(),
                    'label' => $field->get_label(),
                    'html' => $this->render_field($field)
                );
            }

            // Get role-specific field groups if available
            if (function_exists('b2bsk') && b2bsk()->get_core()) {
                $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
                if ($custom_fields_module && method_exists($custom_fields_module, 'get_group_manager')) {
                    $group_manager = $custom_fields_module->get_group_manager();
                    if ($group_manager && method_exists($group_manager, 'get_groups_for_role')) {
                        $role_groups = $group_manager->get_groups_for_role('registration', $role_id);
                        foreach ($role_groups as $group) {
                            $field_groups[] = array(
                                'id' => $group->term_id,
                                'name' => $group->name,
                                'visible' => true
                            );
                        }
                    }
                }
            }

            wp_send_json_success(array(
                'fields' => $fields_config,
                'field_groups' => $field_groups,
                'role_id' => $role_id,
                'html_container' => $this->render_role_fields_container($fields)
            ));

        } catch (Exception $e) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            	error_log('B2BSK Role-Aware Context Error: ' . $e->getMessage());
            }
            wp_send_json_error(array(
                'message' => __('Failed to load role fields.', 'b2b-sales-kit')
            ));
        }
    }

    /**
     * Render role fields container HTML
     * 
     * @param array $fields Array of B2BSK_Custom_Field objects
     * @return string HTML content
     */
    private function render_role_fields_container($fields) {
        if (empty($fields)) {
            return '<p class="b2bsk-no-fields">' . 
                   esc_html__('No additional fields required for this account type.', 'b2b-sales-kit') . 
                   '</p>';
        }

        $html = '<div class="b2bsk-role-fields-wrapper">';
        
        foreach ($fields as $field) {
            if ($this->is_field_visible_for_specific_role($field, $this->current_role_id)) {
                $html .= $this->render_field($field);
            }
        }
        
        $html .= '</div>';
        
        return $html;
    }

    /**
     * Filter field visibility by role
     * 
     * @param bool $visible Current visibility
     * @param B2BSK_Custom_Field $field Field object
     * @param array $context Context data
     * @return bool
     */
    public function filter_field_visibility_by_role($visible, $field, $context) {
        if (!$visible || $context['context'] !== 'registration') {
            return $visible;
        }

        return $this->is_field_visible_for_role($field);
    }

    /**
     * Filter field requirement by role
     * 
     * @param bool $required Current requirement
     * @param B2BSK_Custom_Field $field Field object
     * @param array $context Context data
     * @return bool
     */
    public function filter_field_requirement_by_role($required, $field, $context) {
        if ($context['context'] !== 'registration') {
            return $required;
        }

        return $this->is_field_required_for_role($field);
    }

    /**
     * Clear role fields cache
     */
    public function clear_role_fields_cache() {
        $this->role_fields_cache = array();
    }

    /**
     * Get context name (override to maintain compatibility)
     * 
     * @return string
     */
    public function get_context_name(): string {
        return 'registration'; // Keep same context name for compatibility
    }

    /**
     * Get context label
     * 
     * @return string
     */
    public function get_context_label(): string {
        return __('Role-Aware Registration Forms', 'b2b-sales-kit');
    }

    /**
     * Check if field is visible via group assignment
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param int $role_id Role ID
     * @return bool
     */
    private function is_field_visible_via_group_assignment(B2BSK_Custom_Field $field, $role_id) {
        // Get role's assigned field groups
        $assigned_groups = get_post_meta($role_id, '_b2bsk_role_assigned_field_groups', true);
        $assigned_groups = $assigned_groups ? maybe_unserialize($assigned_groups) : array();

        if (empty($assigned_groups)) {
            return false; // No groups assigned to this role
        }

        // Check if field belongs to any of the assigned groups
        $field_groups = wp_get_post_terms($field->get_id(), 'b2bsk_field_group', array('fields' => 'ids'));
        
        if (is_wp_error($field_groups) || empty($field_groups)) {
            return false; // Field is not assigned to any group
        }

        // Check if any of the field's groups are assigned to this role
        $intersection = array_intersect($field_groups, $assigned_groups);
        return !empty($intersection);
    }
}

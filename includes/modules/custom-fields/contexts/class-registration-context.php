<?php
/**
 * Registration Context
 * 
 * Handles custom fields for user registration forms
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
 * Registration Context Class
 * 
 * Manages fields that appear in registration forms
 */
class B2BSK_Registration_Context extends B2BSK_Field_Context_Base {

    /**
     * Get context identifier
     * 
     * @return string
     */
    public function get_context_name(): string {
        return 'registration';
    }

    /**
     * Get context display label
     * 
     * @return string
     */
    public function get_context_label(): string {
        return __('Registration Forms', 'b2b-sales-kit');
    }

    /**
     * Get supported field types
     * 
     * @return array
     */
    public function get_supported_field_types(): array {
        return [
            'text',
            'textarea', 
            'number',
            'tel',
            'email',
            'url',
            'select',
            'radio',
            'checkboxes',
            'file',
            'date',
            'time',
            'address_company',
            'address_billing',
        ];
    }

    /**
     * Get integration hooks
     * 
     * @return array
     */
    public function get_integration_hooks(): array {
        return [
            'woocommerce_register_form' => 'render_registration_fields',
            'woocommerce_created_customer' => 'save_registration_data', 
            'woocommerce_process_registration_errors' => 'validate_registration_fields',
            'show_user_profile' => 'render_profile_fields',
            'edit_user_profile' => 'render_profile_fields',
            'personal_options_update' => 'save_profile_data',
            'edit_user_profile_update' => 'save_profile_data',
        ];
    }

    /**
     * Render field HTML
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Current field value
     * @param array $args Additional rendering arguments
     * @return string Field HTML
     */
    public function render_field(B2BSK_Custom_Field $field, $value = '', $args = []): string {
        $wrapper_classes = $this->get_wrapper_classes($field);
        $field_attrs = $this->get_field_attributes($field);
        
        $html = '<div class="' . esc_attr(implode(' ', $wrapper_classes)) . '">';
        $html .= $this->render_field_label($field, $args);
        
        switch ($field->get_type()) {
            case 'text':
            case 'number':
            case 'tel':
            case 'email':
            case 'url':
                $html .= $this->render_input_field($field, $value, $field_attrs);
                break;
                
            case 'textarea':
                $html .= $this->render_textarea_field($field, $value, $field_attrs);
                break;
                
            case 'select':
                $html .= $this->render_select_field($field, $value, $field_attrs);
                break;
                
            case 'radio':
                $html .= $this->render_radio_field($field, $value, $field_attrs);
                break;
                
            case 'checkboxes':
                $html .= $this->render_checkboxes_field($field, $value, $field_attrs);
                break;
                
            case 'file':
                $html .= $this->render_file_field($field, $value, $field_attrs);
                break;
                
            case 'date':
            case 'time':
                $html .= $this->render_datetime_field($field, $value, $field_attrs);
                break;
                
            case 'address_company':
            case 'address_billing':
                $html .= $this->render_address_field($field, $value, $field_attrs);
                break;
        }
        
        $html .= $this->render_field_description($field);
        $html .= '</div>';
        
        return $html;
    }

    /**
     * Render input field
     */
    private function render_input_field(B2BSK_Custom_Field $field, $value, $attrs): string {
        $attrs['type'] = $field->get_type();
        $attrs['value'] = esc_attr($value);
        
        return sprintf('<input %s />', $this->build_attributes($attrs));
    }

    /**
     * Render textarea field
     */
    private function render_textarea_field(B2BSK_Custom_Field $field, $value, $attrs): string {
        unset($attrs['type']);
        $settings = $field->get_settings();
        
        if (isset($settings['rows'])) {
            $attrs['rows'] = intval($settings['rows']);
        }
        
        return sprintf('<textarea %s>%s</textarea>', $this->build_attributes($attrs), esc_textarea($value));
    }

    /**
     * Render select field
     */
    private function render_select_field(B2BSK_Custom_Field $field, $value, $attrs): string {
        unset($attrs['type']);
        $choices = $field->get_choices();
        
        $html = sprintf('<select %s>', $this->build_attributes($attrs));
        
        if (!$field->is_required()) {
            $html .= '<option value="">' . esc_html__('Select an option...', 'b2b-sales-kit') . '</option>';
        }
        
        foreach ($choices as $choice_value => $choice) {
            // Choices may be a list of values or a value => label map.
            $choice_value = is_int($choice_value) ? $choice : $choice_value;
            $html .= sprintf(
                '<option value="%s"%s>%s</option>',
                esc_attr($choice_value),
                selected($value, $choice_value, false),
                esc_html($choice)
            );
        }
        
        $html .= '</select>';
        return $html;
    }

    /**
     * Render radio field
     */
    private function render_radio_field(B2BSK_Custom_Field $field, $value, $attrs): string {
        $choices = $field->get_choices();
        $base_name = $attrs['name'];
        $base_id = $attrs['id'];
        
        $html = '<div class="b2bsk-radio-group">';
        
        $index = 0;
        foreach ($choices as $choice_value => $choice) {
            $choice_value = is_int($choice_value) ? $choice : $choice_value;
            $radio_id = $base_id . '_' . $index++;
            $html .= sprintf(
                '<label for="%s"><input type="radio" id="%s" name="%s" value="%s"%s /> %s</label>',
                esc_attr($radio_id),
                esc_attr($radio_id),
                esc_attr($base_name),
                esc_attr($choice_value),
                checked($value, $choice_value, false),
                esc_html($choice)
            );
        }
        
        $html .= '</div>';
        return $html;
    }

    /**
     * Render checkboxes field
     */
    private function render_checkboxes_field(B2BSK_Custom_Field $field, $value, $attrs): string {
        $choices = $field->get_choices();
        $base_name = $attrs['name'] . '[]';
        $base_id = $attrs['id'];
        $selected_values = is_array($value) ? $value : [];
        
        $html = '<div class="b2bsk-checkbox-group">';
        
        $index = 0;
        foreach ($choices as $choice_value => $choice) {
            $choice_value = is_int($choice_value) ? $choice : $choice_value;
            $checkbox_id = $base_id . '_' . $index++;
            $html .= sprintf(
                '<label for="%s"><input type="checkbox" id="%s" name="%s" value="%s"%s /> %s</label>',
                esc_attr($checkbox_id),
                esc_attr($checkbox_id),
                esc_attr($base_name),
                esc_attr($choice_value),
                checked(in_array($choice_value, $selected_values), true, false),
                esc_html($choice)
            );
        }
        
        $html .= '</div>';
        return $html;
    }

    /**
     * Render file field
     */
    private function render_file_field(B2BSK_Custom_Field $field, $value, $attrs): string {
        $attrs['type'] = 'file';
        $settings = $field->get_settings();
        
        if (isset($settings['accepted_files'])) {
            $attrs['accept'] = $settings['accepted_files'];
        }
        
        $html = sprintf('<input %s />', $this->build_attributes($attrs));
        
        // Show current file if exists
        if (!empty($value) && is_array($value) && isset($value['url'])) {
            $html .= sprintf(
                '<div class="current-file"><a href="%s" target="_blank">%s</a></div>',
                esc_url($value['url']),
                esc_html($value['filename'] ?? __('View File', 'b2b-sales-kit'))
            );
        }
        
        return $html;
    }

    /**
     * Render datetime field
     */
    private function render_datetime_field(B2BSK_Custom_Field $field, $value, $attrs): string {
        $attrs['type'] = $field->get_type();
        $attrs['value'] = esc_attr($value);
        
        return sprintf('<input %s />', $this->build_attributes($attrs));
    }

    /**
     * Render address field
     */
    private function render_address_field(B2BSK_Custom_Field $field, $value, $attrs): string {
        // Use the unified field renderer for address fields
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module && method_exists($custom_fields_module, 'get_field_renderer')) {
                $renderer = $custom_fields_module->get_field_renderer();
                return $renderer->render($field, $value, ['context' => 'registration']);
            }
        }
        
        // Fallback rendering
        return '<div class="b2bsk-address-placeholder">' . 
               sprintf(__('Address field (%s) - Full integration pending', 'b2b-sales-kit'), $field->get_type()) . 
               '</div>';
    }

    /**
     * Build HTML attributes string
     */
    private function build_attributes($attrs): string {
        $attr_strings = [];
        
        foreach ($attrs as $key => $value) {
            if ($value === null || $value === false) {
                continue;
            }
            
            if ($value === true) {
                $attr_strings[] = esc_html($key);
            } else {
                $attr_strings[] = sprintf('%s="%s"', esc_html($key), esc_attr($value));
            }
        }
        
        return implode(' ', $attr_strings);
    }

    /**
     * Validate field value
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Field value
     * @param array $context_data Additional context data
     * @return true|WP_Error
     */
    public function validate_field(B2BSK_Custom_Field $field, $value, $context_data = []) {
        // Required field check
        if ($field->is_required() && empty($value)) {
            return new \WP_Error(
                'field_required',
                sprintf(__('%s is required.', 'b2b-sales-kit'), $field->get_label())
            );
        }
        
        // Type-specific validation
        switch ($field->get_type()) {
            case 'email':
                if (!empty($value) && !is_email($value)) {
                    return new \WP_Error(
                        'invalid_email',
                        sprintf(__('%s must be a valid email address.', 'b2b-sales-kit'), $field->get_label())
                    );
                }
                break;
                
            case 'url':
                if (!empty($value) && !filter_var($value, FILTER_VALIDATE_URL)) {
                    return new \WP_Error(
                        'invalid_url',
                        sprintf(__('%s must be a valid URL.', 'b2b-sales-kit'), $field->get_label())
                    );
                }
                break;
                
            case 'number':
                if (!empty($value) && !is_numeric($value)) {
                    return new \WP_Error(
                        'invalid_number',
                        sprintf(__('%s must be a number.', 'b2b-sales-kit'), $field->get_label())
                    );
                }
                break;
        }
        
        // Validation rules
        $validation = $field->get_validation_rules();
        if (!empty($validation) && !empty($value)) {
            if (isset($validation['min_length']) && strlen($value) < $validation['min_length']) {
                return new \WP_Error(
                    'min_length',
                    sprintf(__('%s must be at least %d characters.', 'b2b-sales-kit'), $field->get_label(), $validation['min_length'])
                );
            }
            
            if (isset($validation['max_length']) && strlen($value) > $validation['max_length']) {
                return new \WP_Error(
                    'max_length',
                    sprintf(__('%s must be no more than %d characters.', 'b2b-sales-kit'), $field->get_label(), $validation['max_length'])
                );
            }
            
            if (isset($validation['pattern']) && !preg_match('/' . $validation['pattern'] . '/', $value)) {
                return new \WP_Error(
                    'pattern_mismatch',
                    sprintf(__('%s format is invalid.', 'b2b-sales-kit'), $field->get_label())
                );
            }
        }
        
        return true;
    }

    /**
     * Save field data
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Field value
     * @param int $object_id User ID
     * @param array $context_data Additional context data
     * @return bool Success status
     */
    public function save_field_data(B2BSK_Custom_Field $field, $value, $object_id, $context_data = []): bool {
        $sanitized_value = $this->sanitize_field_value($field, $value);
        $storage_key = $this->get_storage_key($field);
        
        $result = update_user_meta($object_id, $storage_key, $sanitized_value);
        
        // Also save to billing fields if configured
        $settings = $field->get_settings();
        if (!empty($settings['billing_connection'])) {
            $billing_key = $settings['billing_connection'];
            update_user_meta($object_id, $billing_key, $sanitized_value);
        }
        
        return (bool) $result;
    }

    /**
     * Get field value
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param int $object_id User ID
     * @param array $context_data Additional context data
     * @return mixed Field value
     */
    public function get_field_value(B2BSK_Custom_Field $field, $object_id, $context_data = []) {
        $storage_key = $this->get_storage_key($field);
        return get_user_meta($object_id, $storage_key, true);
    }

    /**
     * Render registration fields hook handler
     */
    public function render_registration_fields() {
        // Check if role-aware context is available and should handle rendering
        if ($this->should_use_role_aware_rendering()) {
            $this->delegate_to_role_aware_context();
            return;
        }

        // Fallback to standard rendering
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $field_manager = $custom_fields_module->get_field_manager();
                
                // Apply role filtering if role ID is available
                $role_id = $this->get_current_registration_role();
                if ($role_id) {
                    $fields = $field_manager->get_active_fields('registration', null, $role_id);
                } else {
                    $fields = $field_manager->get_active_fields('registration');
                }
                
                foreach ($fields as $field) {
                    if ($this->is_field_visible($field, null, $role_id)) {
                        echo $this->render_field($field);
                    }
                }
            }
        }
    }

    /**
     * Validate registration fields hook handler
     * 
     * @param WP_Error $errors Existing errors
     * @param string $username Username
     * @param string $email Email
     */
    public function validate_registration_fields($errors, $username, $email) {
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $field_manager = $custom_fields_module->get_field_manager();
                $fields = $field_manager->get_active_fields('registration');
                
                foreach ($fields as $field) {
                    if ($this->is_field_visible($field)) {
                        $field_name = $field->get_html_name();
                        $value = $_POST[$field_name] ?? '';
                        
                        $validation_result = $this->validate_field($field, $value);
                        if (is_wp_error($validation_result)) {
                            $errors->add($validation_result->get_error_code(), $validation_result->get_error_message());
                        }
                    }
                }
            }
        }
        
        return $errors;
    }

    /**
     * Save registration data hook handler
     * 
     * @param int $customer_id Created customer ID
     */
    public function save_registration_data($customer_id) {
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $field_manager = $custom_fields_module->get_field_manager();
                $fields = $field_manager->get_active_fields('registration');
                
                foreach ($fields as $field) {
                    if ($this->is_field_visible($field)) {
                        $field_name = $field->get_html_name();
                        $value = $_POST[$field_name] ?? '';
                        
                        $this->save_field_data($field, $value, $customer_id);
                    }
                }
            }
        }
    }

    /**
     * Render profile fields hook handler
     * 
     * @param WP_User $user User object
     */
    public function render_profile_fields($user) {
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $field_manager = $custom_fields_module->get_field_manager();
                $fields = $field_manager->get_active_fields('registration');
                
                if (!empty($fields)) {
                    echo '<h3>' . esc_html__('B2B Registration Fields', 'b2b-sales-kit') . '</h3>';
                    echo '<table class="form-table">';
                    
                    foreach ($fields as $field) {
                        $value = $this->get_field_value($field, $user->ID);
                        echo '<tr>';
                        echo '<th><label for="' . esc_attr($field->get_html_id()) . '">' . esc_html($field->get_label()) . '</label></th>';
                        echo '<td>' . $this->render_field($field, $value) . '</td>';
                        echo '</tr>';
                    }
                    
                    echo '</table>';
                }
            }
        }
    }

    /**
     * Save profile data hook handler
     * 
     * @param int $user_id User ID
     */
    public function save_profile_data($user_id) {
        if (!current_user_can('edit_user', $user_id)) {
            return;
        }
        
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $field_manager = $custom_fields_module->get_field_manager();
                $fields = $field_manager->get_active_fields('registration');
                
                foreach ($fields as $field) {
                    $field_name = $field->get_html_name();
                    $value = $_POST[$field_name] ?? '';
                    
                    $this->save_field_data($field, $value, $user_id);
                }
            }
        }
    }

    /**
     * Check if role-aware rendering should be used
     * 
     * @return bool
     */
    private function should_use_role_aware_rendering(): bool {
        // Check if role-aware context class exists and is enabled
        if (!class_exists('B2BSalesKit\Modules\CustomFields\Contexts\B2BSK_Role_Aware_Registration_Context')) {
            return false;
        }

        // Check if we're in a context where role-aware rendering makes sense
        $role_id = $this->get_current_registration_role();
        if ($role_id) {
            return true;
        }

        // Check if role cards are enabled in registration settings
        $registration_module = $this->get_registration_module();
        if ($registration_module && method_exists($registration_module, 'is_role_cards_enabled')) {
            return $registration_module->is_role_cards_enabled();
        }

        return false;
    }

    /**
     * Delegate rendering to role-aware context
     */
    private function delegate_to_role_aware_context() {
        static $role_aware_context = null;
        
        if ($role_aware_context === null) {
            $role_aware_context = new \B2BSalesKit\Modules\CustomFields\Contexts\B2BSK_Role_Aware_Registration_Context();
        }

        // Set current role if detected
        $role_id = $this->get_current_registration_role();
        if ($role_id) {
            $role_aware_context->set_current_role($role_id);
        }

        $role_aware_context->render_registration_fields();
    }

    /**
     * Get current registration role ID
     * 
     * @return int|null
     */
    private function get_current_registration_role() {
        // Check POST data for role selection
        if (isset($_POST['b2bsk_user_type']) && !empty($_POST['b2bsk_user_type'])) {
            return intval($_POST['b2bsk_user_type']);
        }

        // Check AJAX request
        if (defined('DOING_AJAX') && DOING_AJAX && isset($_POST['role_id'])) {
            return intval($_POST['role_id']);
        }

        // Check session for persistent role selection
        if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['b2bsk_selected_role'])) {
            return intval($_SESSION['b2bsk_selected_role']);
        }

        return null;
    }

    /**
     * Get registration module instance
     * 
     * @return object|null
     */
    private function get_registration_module() {
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            return b2bsk()->get_core()->get_module('registration');
        }
        return null;
    }

    /**
     * Enhanced field visibility check with role support
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param int|null $user_id User ID
     * @param int|null $role_id Registration role ID
     * @return bool
     */
    public function is_field_visible(B2BSK_Custom_Field $field, $user_id = null, $role_id = null): bool {
        // Apply role-specific visibility if role provided
        if ($role_id && method_exists($field, 'is_visible_for_role')) {
            if (!$field->is_visible_for_role($role_id)) {
                return false;
            }
        }

        // Apply standard visibility rules from parent
        return parent::is_field_visible($field, $user_id);
    }

    /**
     * Get default field settings for registration context
     * 
     * @return array
     */
    public function get_default_field_settings(): array {
        return array_merge(parent::get_default_field_settings(), [
            'billing_connection' => '',
            'add_to_billing' => 'no',
            'show_in_profile' => 'yes',
            'role_visibility_mode' => 'all',
            'allowed_roles' => [],
            'required_for_roles' => [],
        ]);
    }

    /**
     * Get metabox settings for registration context
     * 
     * @return array
     */
    public function get_metabox_settings(): array {
        return [
            'billing_integration' => [
                'title' => __('Billing Integration', 'b2b-sales-kit'),
                'callback' => 'render_billing_integration_metabox',
                'screen' => 'b2bsk_custom_field',
                'context' => 'normal',
                'priority' => 'default',
            ],
        ];
    }
}
<?php
/**
 * B2C Registration Handler
 * 
 * Handles B2C (default WooCommerce) registration process with custom field integration
 *
 * @package B2BSalesKit
 * @subpackage Modules\Registration
 */

namespace B2BSalesKit\Modules\Registration;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * B2C Registration Handler Class
 * 
 * Manages the integration between the B2C virtual role field mappings
 * and the default WooCommerce registration process
 */
class B2BSK_B2C_Registration_Handler {

    /**
     * The B2C virtual role ID
     */
    const B2C_VIRTUAL_ROLE_ID = 'b2c';

    /**
     * Initialize the B2C registration handler
     */
    public function init() {
        // Only initialize if WooCommerce integration is enabled for B2C
        $settings = \B2BSalesKit\Core\B2BSK_Helper::get_settings_tab('registration');
        $enable_b2c_integration = $settings['enable_b2c_default_integration'] ?? 'yes';
        
        if ('yes' !== $enable_b2c_integration) {
            return;
        }

        // Hook into WooCommerce registration process
        add_action('woocommerce_register_form', array($this, 'render_b2c_custom_fields'), 20);
        add_action('woocommerce_process_registration_errors', array($this, 'validate_b2c_fields'), 10, 4);
        add_action('woocommerce_created_customer', array($this, 'save_b2c_customer_data'), 10, 3);
        
        // Hook into WordPress registration (for my-account page)
        add_action('register_form', array($this, 'render_b2c_custom_fields_wp'), 20);
        add_action('registration_errors', array($this, 'validate_b2c_fields_wp'), 10, 3);
        add_action('user_register', array($this, 'save_b2c_user_data'), 10);

        // Enqueue scripts for B2C registration
        add_action('wp_enqueue_scripts', array($this, 'enqueue_b2c_scripts'));

        // AJAX handlers for B2C field loading
        add_action('wp_ajax_b2bsk_load_b2c_fields', array($this, 'ajax_load_b2c_fields'));
        add_action('wp_ajax_nopriv_b2bsk_load_b2c_fields', array($this, 'ajax_load_b2c_fields'));
    }

    /**
     * Get B2C-mapped custom fields
     * 
     * @return array Array of field objects mapped to B2C virtual role
     */
    private function get_b2c_mapped_fields() {
        $b2c_fields = array();

        // Check if Custom Fields module is available
        if (!function_exists('b2bsk') || !b2bsk()->get_core()) {
            return $b2c_fields;
        }

        $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
        if (!$custom_fields_module) {
            return $b2c_fields;
        }

        // Get field manager
        $field_manager = $custom_fields_module->get_field_manager();
        if (!$field_manager) {
            return $b2c_fields;
        }

        // Get all registration custom fields
        $all_registration_fields = $field_manager->get_fields_by_context('registration');

        // Check which fields are mapped to B2C virtual role
        foreach ($all_registration_fields as $field) {
            if ($this->is_field_visible_for_b2c($field->get_id())) {
                $b2c_fields[] = $field;
            }
        }

        return $b2c_fields;
    }

    /**
     * Check if a field is visible for the B2C virtual role
     * 
     * @param int $field_id Field ID
     * @return bool True if field is visible for B2C
     */
    private function is_field_visible_for_b2c($field_id) {
        // Get field visibility mode
        $visibility_mode = get_post_meta($field_id, '_b2bsk_field_role_visibility_mode', true) ?: 'all';
        
        if ($visibility_mode === 'all') {
            return true;
        }

        if ($visibility_mode === 'specific') {
            $allowed_roles = get_post_meta($field_id, '_b2bsk_field_allowed_roles', true);
            $allowed_roles = $allowed_roles ? maybe_unserialize($allowed_roles) : array();
            
            // Check if B2C virtual role is in allowed roles
            return in_array(self::B2C_VIRTUAL_ROLE_ID, $allowed_roles);
        }

        return false;
    }

    /**
     * Check if a field is required for the B2C virtual role
     * 
     * @param int $field_id Field ID
     * @return bool True if field is required for B2C
     */
    private function is_field_required_for_b2c($field_id) {
        // Check if field is globally required
        $global_required = get_post_meta($field_id, '_b2bsk_field_required', true);
        if ($global_required === 'yes') {
            return true;
        }

        // Check role-specific required settings
        $required_for_roles = get_post_meta($field_id, '_b2bsk_field_required_for_roles', true);
        $required_for_roles = $required_for_roles ? maybe_unserialize($required_for_roles) : array();
        
        return in_array(self::B2C_VIRTUAL_ROLE_ID, $required_for_roles);
    }

    /**
     * Render B2C custom fields in WooCommerce registration form
     */
    public function render_b2c_custom_fields() {
        $b2c_fields = $this->get_b2c_mapped_fields();
        
        if (empty($b2c_fields)) {
            return;
        }

        echo '<div class="b2bsk-b2c-custom-fields">';
        echo '<h3>' . esc_html__('Additional Information', 'b2b-sales-kit') . '</h3>';
        
        foreach ($b2c_fields as $field) {
            $this->render_custom_field($field);
        }
        
        echo '</div>';
    }

    /**
     * Render B2C custom fields in WordPress registration form
     */
    public function render_b2c_custom_fields_wp() {
        $b2c_fields = $this->get_b2c_mapped_fields();
        
        if (empty($b2c_fields)) {
            return;
        }

        echo '<div class="b2bsk-b2c-custom-fields-wp">';
        
        foreach ($b2c_fields as $field) {
            $this->render_custom_field_wp($field);
        }
        
        echo '</div>';
    }

    /**
     * Render a custom field for WooCommerce context
     * 
     * @param object $field Field object
     */
    private function render_custom_field($field) {
        $field_id = $field->get_id();
        $field_name = 'b2bsk_field_' . $field_id;
        $field_value = isset($_POST[$field_name]) ? sanitize_text_field($_POST[$field_name]) : '';
        $is_required = $this->is_field_required_for_b2c($field_id);
        $field_type = $field->get_type();
        
        echo '<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">';
        echo '<label for="' . esc_attr($field_name) . '">';
        echo esc_html($field->get_label());
        if ($is_required) {
            echo ' <span class="required">*</span>';
        }
        echo '</label>';
        
        $this->render_field_input($field, $field_name, $field_value, $is_required);
        
        echo '</p>';
    }

    /**
     * Render a custom field for WordPress context
     * 
     * @param object $field Field object
     */
    private function render_custom_field_wp($field) {
        $field_id = $field->get_id();
        $field_name = 'b2bsk_field_' . $field_id;
        $field_value = isset($_POST[$field_name]) ? sanitize_text_field($_POST[$field_name]) : '';
        $is_required = $this->is_field_required_for_b2c($field_id);
        
        echo '<p>';
        echo '<label for="' . esc_attr($field_name) . '">';
        echo esc_html($field->get_label());
        if ($is_required) {
            echo ' <span class="required">*</span>';
        }
        echo '</label>';
        
        $this->render_field_input($field, $field_name, $field_value, $is_required);
        
        echo '</p>';
    }

    /**
     * Get a field's options as value => label pairs.
     *
     * Custom fields expose their choices through get_choices() as a list of
     * values; older field objects provided get_options() as a map.
     *
     * @param object $field Field object
     * @return array
     */
    private function get_field_options($field) {
        if (method_exists($field, 'get_options')) {
            return (array) $field->get_options();
        }
        $choices = method_exists($field, 'get_choices') ? (array) $field->get_choices() : array();
        if (empty($choices) || array_keys($choices) !== range(0, count($choices) - 1)) {
            return $choices;
        }
        $options = array();
        foreach ($choices as $choice) {
            $options[(string) $choice] = $choice;
        }
        return $options;
    }

    /**
     * Render field input based on field type
     * 
     * @param object $field Field object
     * @param string $field_name Field name attribute
     * @param string $field_value Field value
     * @param bool $is_required Whether field is required
     */
    private function render_field_input($field, $field_name, $field_value, $is_required) {
        $field_type = $field->get_type();
        $placeholder = $field->get_placeholder();
        $options = $this->get_field_options($field);
        
        $common_attributes = array(
            'name' => $field_name,
            'id' => $field_name,
            'class' => 'woocommerce-Input woocommerce-Input--text input-text',
            'placeholder' => $placeholder
        );
        
        if ($is_required) {
            $common_attributes['required'] = 'required';
        }
        
        switch ($field_type) {
            case 'textarea':
                echo '<textarea';
                foreach ($common_attributes as $attr => $value) {
                    if ($attr !== 'class') {
                        echo ' ' . esc_attr($attr) . '="' . esc_attr($value) . '"';
                    }
                }
                echo ' class="woocommerce-Input woocommerce-Input--textarea input-textarea"';
                echo ' rows="4">';
                echo esc_textarea($field_value);
                echo '</textarea>';
                break;
                
            case 'select':
                echo '<select';
                foreach ($common_attributes as $attr => $value) {
                    if ($attr !== 'placeholder') {
                        echo ' ' . esc_attr($attr) . '="' . esc_attr($value) . '"';
                    }
                }
                echo '>';
                echo '<option value="">' . esc_html($placeholder ?: __('Please select...', 'b2b-sales-kit')) . '</option>';
                if ($options) {
                    foreach ($options as $option_value => $option_label) {
                        echo '<option value="' . esc_attr($option_value) . '"' . selected($field_value, $option_value, false) . '>';
                        echo esc_html($option_label);
                        echo '</option>';
                    }
                }
                echo '</select>';
                break;
                
            case 'radio':
                if ($options) {
                    echo '<div class="b2bsk-radio-group">';
                    foreach ($options as $option_value => $option_label) {
                        echo '<label class="b2bsk-radio-option">';
                        echo '<input type="radio" name="' . esc_attr($field_name) . '" value="' . esc_attr($option_value) . '"';
                        echo checked($field_value, $option_value, false);
                        if ($is_required) {
                            echo ' required="required"';
                        }
                        echo '> ';
                        echo esc_html($option_label);
                        echo '</label>';
                    }
                    echo '</div>';
                }
                break;
                
            case 'checkbox':
                echo '<label class="b2bsk-checkbox-label">';
                echo '<input type="checkbox" name="' . esc_attr($field_name) . '" value="1"';
                echo checked($field_value, '1', false);
                if ($is_required) {
                    echo ' required="required"';
                }
                echo '> ';
                echo esc_html($field->get_label());
                echo '</label>';
                break;
                
            default:
                // Handle text, email, tel, url, number, date types
                $input_type = in_array($field_type, array('email', 'tel', 'url', 'number', 'date')) ? $field_type : 'text';
                echo '<input type="' . esc_attr($input_type) . '"';
                foreach ($common_attributes as $attr => $value) {
                    echo ' ' . esc_attr($attr) . '="' . esc_attr($value) . '"';
                }
                echo ' value="' . esc_attr($field_value) . '"';
                
                // Add step attribute for number fields
                if ($field_type === 'number') {
                    echo ' step="any"';
                }
                
                echo '>';
                break;
        }
    }

    /**
     * Validate B2C fields during WooCommerce registration
     * 
     * @param WP_Error $errors Validation errors
     * @param string $username Username
     * @param string $email Email
     * @param array $validation_errors Additional validation errors
     * @return WP_Error
     */
    public function validate_b2c_fields($errors, $username = '', $email = '', $validation_errors = array()) {
        $b2c_fields = $this->get_b2c_mapped_fields();
        
        foreach ($b2c_fields as $field) {
            $field_id = $field->get_id();
            $field_name = 'b2bsk_field_' . $field_id;
            $field_value = isset($_POST[$field_name]) ? sanitize_text_field($_POST[$field_name]) : '';
            $is_required = $this->is_field_required_for_b2c($field_id);
            
            // Check required fields
            if ($is_required && empty($field_value)) {
                $errors->add(
                    $field_name . '_error',
                    sprintf(__('%s is required.', 'b2b-sales-kit'), $field->get_label())
                );
            }
            
            // Validate field type-specific rules
            if (!empty($field_value)) {
                $validation_result = $this->validate_field_value($field, $field_value);
                if (is_wp_error($validation_result)) {
                    $errors->add(
                        $field_name . '_validation',
                        sprintf(__('%s: %s', 'b2b-sales-kit'), $field->get_label(), $validation_result->get_error_message())
                    );
                }
            }
        }
        
        return $errors;
    }

    /**
     * Validate B2C fields during WordPress registration
     * 
     * @param WP_Error $errors Validation errors
     * @param string $sanitized_user_login Sanitized username
     * @param string $user_email User email
     * @return WP_Error
     */
    public function validate_b2c_fields_wp($errors, $sanitized_user_login, $user_email) {
        return $this->validate_b2c_fields($errors, $sanitized_user_login, $user_email);
    }

    /**
     * Validate individual field value
     * 
     * @param object $field Field object
     * @param string $value Field value
     * @return bool|WP_Error True if valid, WP_Error if invalid
     */
    private function validate_field_value($field, $value) {
        $field_type = $field->get_type();
        
        switch ($field_type) {
            case 'email':
                if (!is_email($value)) {
                    return new \WP_Error('invalid_email', __('Please enter a valid email address.', 'b2b-sales-kit'));
                }
                break;
                
            case 'url':
                if (!filter_var($value, FILTER_VALIDATE_URL)) {
                    return new \WP_Error('invalid_url', __('Please enter a valid URL.', 'b2b-sales-kit'));
                }
                break;
                
            case 'number':
                if (!is_numeric($value)) {
                    return new \WP_Error('invalid_number', __('Please enter a valid number.', 'b2b-sales-kit'));
                }
                break;
                
            case 'tel':
                // Basic phone validation - allow numbers, spaces, dashes, parentheses, plus
                if (!preg_match('/^[\d\s\-\(\)\+]+$/', $value)) {
                    return new \WP_Error('invalid_phone', __('Please enter a valid phone number.', 'b2b-sales-kit'));
                }
                break;
        }
        
        return true;
    }

    /**
     * Save B2C customer data after WooCommerce registration
     * 
     * @param int $customer_id Customer ID
     * @param array $new_customer_data Customer data
     * @param string $password_generated Whether password was generated
     */
    public function save_b2c_customer_data($customer_id, $new_customer_data, $password_generated) {
        if ($this->is_b2b_role_registration()) {
            return; // The B2B registration flow sets this user's B2B data.
        }

        $this->save_b2c_field_data($customer_id);
        
        // Mark user as B2C customer
        update_user_meta($customer_id, '_b2bsk_is_b2b', 'no');
        update_user_meta($customer_id, '_b2bsk_group_id', 'b2c');
        update_user_meta($customer_id, '_b2bsk_account_type', 'b2c');
        update_user_meta($customer_id, '_b2bsk_account_approved', 'yes'); // B2C users are auto-approved
        
        // Log registration for analytics
        do_action('b2bsk_b2c_customer_registered', $customer_id, $new_customer_data);
    }

    /**
     * Save B2C user data after WordPress registration
     * 
     * @param int $user_id User ID
     */
    public function save_b2c_user_data($user_id) {
        if ($this->is_b2b_role_registration()) {
            return; // The B2B registration flow sets this user's B2B data.
        }

        $this->save_b2c_field_data($user_id);
        
        // Mark user as B2C customer
        update_user_meta($user_id, '_b2bsk_is_b2b', 'no');
        update_user_meta($user_id, '_b2bsk_group_id', 'b2c');
        update_user_meta($user_id, '_b2bsk_account_type', 'b2c');
        update_user_meta($user_id, '_b2bsk_account_approved', 'yes');
        
        // Log registration for analytics
        do_action('b2bsk_b2c_user_registered', $user_id);
    }

    /**
     * Whether the current request registers a user through a B2B registration role.
     *
     * Covers the dedicated registration pages (b2bsk_selected_role) and the
     * WooCommerce form's role selector (b2bsk_user_type). Roles whose auto group
     * is "b2c" are retail signups and still get the B2C defaults.
     *
     * @return bool
     */
    private function is_b2b_role_registration() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only routing; the registration handlers verify their own nonces.
        // The registration pages' submit button has no value, so test isset().
        if (isset($_POST['b2bsk_register']) && !empty($_POST['b2bsk_selected_role'])) {
            $role_id = absint($_POST['b2bsk_selected_role']);
        } elseif (!empty($_POST['b2bsk_user_type'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $role_id = absint($_POST['b2bsk_user_type']);
        } else {
            return false;
        }

        if (!$role_id || 'b2bsk_reg_role' !== get_post_type($role_id)) {
            return false;
        }

        return 'b2c' !== get_post_meta($role_id, '_b2bsk_reg_role_auto_group', true);
    }

    /**
     * Save B2C custom field data
     * 
     * @param int $user_id User ID
     */
    private function save_b2c_field_data($user_id) {
        $b2c_fields = $this->get_b2c_mapped_fields();
        
        foreach ($b2c_fields as $field) {
            $field_id = $field->get_id();
            $field_name = 'b2bsk_field_' . $field_id;
            
            if (isset($_POST[$field_name])) {
                $field_value = $this->sanitize_field_value($field, $_POST[$field_name]);
                $meta_key = '_b2bsk_field_' . $field_id;
                update_user_meta($user_id, $meta_key, $field_value);
                
                // Also save with the field's configured meta key if it has one
                $custom_meta_key = method_exists($field, 'get_meta_key') ? $field->get_meta_key() : '';
                if (!empty($custom_meta_key) && $custom_meta_key !== $meta_key) {
                    update_user_meta($user_id, $custom_meta_key, $field_value);
                }
            }
        }
    }

    /**
     * Sanitize field value based on field type
     * 
     * @param object $field Field object
     * @param mixed $value Raw field value
     * @return mixed Sanitized field value
     */
    private function sanitize_field_value($field, $value) {
        $field_type = $field->get_type();
        
        switch ($field_type) {
            case 'email':
                return sanitize_email($value);
                
            case 'url':
                return esc_url_raw($value);
                
            case 'textarea':
                return sanitize_textarea_field($value);
                
            case 'number':
                return is_numeric($value) ? floatval($value) : 0;
                
            case 'checkbox':
                return $value ? '1' : '0';
                
            default:
                return sanitize_text_field($value);
        }
    }

    /**
     * Enqueue scripts for B2C registration
     */
    public function enqueue_b2c_scripts() {
        // Only enqueue on registration pages
        if (!is_account_page() && !is_checkout()) {
            return;
        }

        wp_enqueue_style(
            'b2bsk-b2c-registration',
            plugin_dir_url(__FILE__) . 'assets/b2c-registration.css',
            array(),
            '1.0.0'
        );

        wp_enqueue_script(
            'b2bsk-b2c-registration',
            plugin_dir_url(__FILE__) . 'assets/b2c-registration.js',
            array('jquery'),
            '1.0.0',
            true
        );

        wp_localize_script('b2bsk-b2c-registration', 'b2bsk_b2c_vars', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2bsk_b2c_registration'),
            'strings' => array(
                'loading' => __('Loading...', 'b2b-sales-kit'),
                'error' => __('An error occurred. Please try again.', 'b2b-sales-kit'),
            )
        ));
    }

    /**
     * AJAX handler for loading B2C fields
     */
    public function ajax_load_b2c_fields() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_b2c_registration')) {
            wp_send_json_error(array(
                'message' => __('Security verification failed.', 'b2b-sales-kit')
            ));
        }

        try {
            $b2c_fields = $this->get_b2c_mapped_fields();
            $fields_config = array();

            foreach ($b2c_fields as $field) {
                $field_id = $field->get_id();
                $fields_config[$field_id] = array(
                    'id' => $field_id,
                    'label' => $field->get_label(),
                    'type' => $field->get_type(),
                    'placeholder' => $field->get_placeholder(),
                    'required' => $this->is_field_required_for_b2c($field_id),
                    'options' => $this->get_field_options($field),
                    'meta_key' => method_exists($field, 'get_meta_key') ? $field->get_meta_key() : ''
                );
            }

            wp_send_json_success(array(
                'fields' => $fields_config,
                'role_id' => self::B2C_VIRTUAL_ROLE_ID,
                'role_name' => __('B2C Customer', 'b2b-sales-kit')
            ));

        } catch (Exception $e) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            	error_log('B2BSK B2C Registration Error: ' . $e->getMessage());
            }
            wp_send_json_error(array(
                'message' => __('Failed to load B2C fields. Please try again.', 'b2b-sales-kit')
            ));
        }
    }
}
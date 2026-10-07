<?php
/**
 * Field Renderer
 * 
 * Unified field rendering engine for all contexts
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Core
 */

namespace B2BSalesKit\Modules\CustomFields\Core;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Field Renderer Class
 * 
 * Provides consistent field rendering across all contexts
 */
class B2BSK_Field_Renderer {

    /**
     * Render field based on type and context
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Current value
     * @param array $args Additional arguments
     * @return string Rendered field HTML
     */
    public function render(B2BSK_Custom_Field $field, $value = '', $args = []): string {
        $context = $field->get_context();
        $type = $field->get_type();
        
        // Apply context-specific rendering filters
        $html = apply_filters("b2bsk_render_field_{$context}_{$type}", '', $field, $value, $args);
        
        if (!empty($html)) {
            return $html;
        }
        
        // Default rendering based on field type
        return $this->render_by_type($field, $value, $args);
    }

    /**
     * Render field by type
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Current value
     * @param array $args Additional arguments
     * @return string Rendered field HTML
     */
    private function render_by_type(B2BSK_Custom_Field $field, $value = '', $args = []): string {
        switch ($field->get_type()) {
            case 'text':
            case 'number':
            case 'tel':
            case 'email':
            case 'url':
            case 'password':
                return $this->render_input($field, $value, $args);
                
            case 'textarea':
                return $this->render_textarea($field, $value, $args);
                
            case 'select':
                return $this->render_select($field, $value, $args);
                
            case 'multiselect':
                return $this->render_multiselect($field, $value, $args);
                
            case 'radio':
                return $this->render_radio($field, $value, $args);
                
            case 'checkboxes':
                return $this->render_checkboxes($field, $value, $args);
                
            case 'file':
                return $this->render_file($field, $value, $args);
                
            case 'date':
            case 'time':
            case 'datetime':
                return $this->render_datetime($field, $value, $args);
                
            case 'address_company':
                return $this->render_address_company($field, $value, $args);
                
            case 'address_billing':
                return $this->render_address_billing($field, $value, $args);
                
            case 'address_shipping':
                return $this->render_address_shipping($field, $value, $args);
                
            default:
                return $this->render_input($field, $value, $args);
        }
    }

    /**
     * Render input field
     */
    private function render_input(B2BSK_Custom_Field $field, $value, $args): string {
        $attrs = $this->get_base_attributes($field, $args);
        $attrs['type'] = $field->get_type();
        $attrs['value'] = esc_attr($value);
        
        // Add validation attributes
        $this->add_validation_attributes($field, $attrs);
        
        return sprintf('<input %s />', $this->build_attributes($attrs));
    }

    /**
     * Render textarea field
     */
    private function render_textarea(B2BSK_Custom_Field $field, $value, $args): string {
        $attrs = $this->get_base_attributes($field, $args);
        $settings = $field->get_settings();
        
        if (isset($settings['rows'])) {
            $attrs['rows'] = intval($settings['rows']);
        }
        
        if (isset($settings['cols'])) {
            $attrs['cols'] = intval($settings['cols']);
        }
        
        return sprintf('<textarea %s>%s</textarea>', $this->build_attributes($attrs), esc_textarea($value));
    }

    /**
     * Render select field
     */
    private function render_select(B2BSK_Custom_Field $field, $value, $args): string {
        $attrs = $this->get_base_attributes($field, $args);
        $choices = $field->get_choices();
        
        $html = sprintf('<select %s>', $this->build_attributes($attrs));
        
        // Add empty option for non-required fields
        if (!$field->is_required()) {
            $placeholder = $field->get_placeholder() ?: __('Select an option...', 'b2b-sales-kit');
            $html .= sprintf('<option value="">%s</option>', esc_html($placeholder));
        }
        
        foreach ($choices as $choice_value => $choice_label) {
            // Handle both indexed and associative arrays
            if (is_numeric($choice_value)) {
                $choice_value = $choice_label;
            }
            
            $html .= sprintf(
                '<option value="%s"%s>%s</option>',
                esc_attr($choice_value),
                selected($value, $choice_value, false),
                esc_html($choice_label)
            );
        }
        
        $html .= '</select>';
        return $html;
    }

    /**
     * Render multiselect field
     */
    private function render_multiselect(B2BSK_Custom_Field $field, $value, $args): string {
        $attrs = $this->get_base_attributes($field, $args);
        $attrs['multiple'] = 'multiple';
        $attrs['name'] .= '[]';
        
        $choices = $field->get_choices();
        $selected_values = is_array($value) ? $value : [$value];
        
        $html = sprintf('<select %s>', $this->build_attributes($attrs));
        
        foreach ($choices as $choice_value => $choice_label) {
            if (is_numeric($choice_value)) {
                $choice_value = $choice_label;
            }
            
            $html .= sprintf(
                '<option value="%s"%s>%s</option>',
                esc_attr($choice_value),
                selected(in_array($choice_value, $selected_values), true, false),
                esc_html($choice_label)
            );
        }
        
        $html .= '</select>';
        return $html;
    }

    /**
     * Render radio field
     */
    private function render_radio(B2BSK_Custom_Field $field, $value, $args): string {
        $choices = $field->get_choices();
        $base_attrs = $this->get_base_attributes($field, $args);
        $base_name = $base_attrs['name'];
        $base_id = $base_attrs['id'];
        $base_class = $base_attrs['class'];
        
        $html = '<div class="b2bsk-radio-group">';
        
        foreach ($choices as $choice_value => $choice_label) {
            if (is_numeric($choice_value)) {
                $choice_value = $choice_label;
            }
            
            $radio_id = $base_id . '_' . sanitize_title($choice_value);
            $radio_attrs = [
                'type' => 'radio',
                'id' => $radio_id,
                'name' => $base_name,
                'value' => $choice_value,
                'class' => $base_class,
            ];
            
            if ($field->is_required()) {
                $radio_attrs['required'] = 'required';
            }
            
            $html .= sprintf(
                '<label for="%s" class="b2bsk-radio-label"><input %s%s /> <span class="b2bsk-radio-text">%s</span></label>',
                esc_attr($radio_id),
                $this->build_attributes($radio_attrs),
                checked($value, $choice_value, false),
                esc_html($choice_label)
            );
        }
        
        $html .= '</div>';
        return $html;
    }

    /**
     * Render checkboxes field
     */
    private function render_checkboxes(B2BSK_Custom_Field $field, $value, $args): string {
        $choices = $field->get_choices();
        $base_attrs = $this->get_base_attributes($field, $args);
        $base_name = $base_attrs['name'] . '[]';
        $base_id = $base_attrs['id'];
        $base_class = $base_attrs['class'];
        $selected_values = is_array($value) ? $value : [];
        
        $html = '<div class="b2bsk-checkbox-group">';
        
        foreach ($choices as $choice_value => $choice_label) {
            if (is_numeric($choice_value)) {
                $choice_value = $choice_label;
            }
            
            $checkbox_id = $base_id . '_' . sanitize_title($choice_value);
            $checkbox_attrs = [
                'type' => 'checkbox',
                'id' => $checkbox_id,
                'name' => $base_name,
                'value' => $choice_value,
                'class' => $base_class,
            ];
            
            $html .= sprintf(
                '<label for="%s" class="b2bsk-checkbox-label"><input %s%s /> <span class="b2bsk-checkbox-text">%s</span></label>',
                esc_attr($checkbox_id),
                $this->build_attributes($checkbox_attrs),
                checked(in_array($choice_value, $selected_values), true, false),
                esc_html($choice_label)
            );
        }
        
        $html .= '</div>';
        return $html;
    }

    /**
     * Render file field
     */
    private function render_file(B2BSK_Custom_Field $field, $value, $args): string {
        $attrs = $this->get_base_attributes($field, $args);
        $attrs['type'] = 'file';
        
        $settings = $field->get_settings();
        
        // Add file restrictions
        if (!empty($settings['accepted_files'])) {
            $attrs['accept'] = $settings['accepted_files'];
        }
        
        if (!empty($settings['multiple_files']) && $settings['multiple_files'] === 'yes') {
            $attrs['multiple'] = 'multiple';
            $attrs['name'] .= '[]';
        }
        
        $html = sprintf('<input %s />', $this->build_attributes($attrs));
        
        // Show current file(s) if exists
        if (!empty($value)) {
            $html .= '<div class="b2bsk-current-files">';
            
            if (is_array($value) && isset($value[0])) {
                // Multiple files
                foreach ($value as $file) {
                    if (isset($file['url'])) {
                        $html .= $this->render_file_preview($file);
                    }
                }
            } elseif (is_array($value) && isset($value['url'])) {
                // Single file
                $html .= $this->render_file_preview($value);
            }
            
            $html .= '</div>';
        }
        
        return $html;
    }

    /**
     * Render file preview
     */
    private function render_file_preview($file): string {
        $filename = $file['filename'] ?? __('View File', 'b2b-sales-kit');
        $filesize = isset($file['filesize']) ? size_format($file['filesize']) : '';
        
        $html = '<div class="b2bsk-file-preview">';
        $html .= sprintf('<a href="%s" target="_blank" class="b2bsk-file-link">%s</a>', esc_url($file['url']), esc_html($filename));
        
        if ($filesize) {
            $html .= sprintf(' <span class="b2bsk-file-size">(%s)</span>', esc_html($filesize));
        }
        
        $html .= '</div>';
        return $html;
    }

    /**
     * Render datetime field
     */
    private function render_datetime(B2BSK_Custom_Field $field, $value, $args): string {
        $attrs = $this->get_base_attributes($field, $args);
        $attrs['type'] = $field->get_type();
        $attrs['value'] = esc_attr($value);
        
        $settings = $field->get_settings();
        
        // Add date/time restrictions
        if (!empty($settings['min_date'])) {
            $attrs['min'] = $settings['min_date'];
        }
        
        if (!empty($settings['max_date'])) {
            $attrs['max'] = $settings['max_date'];
        }
        
        return sprintf('<input %s />', $this->build_attributes($attrs));
    }

    /**
     * Render company address field
     */
    private function render_address_company(B2BSK_Custom_Field $field, $value, $args): string {
        $base_attrs = $this->get_base_attributes($field, $args);
        $base_name = $base_attrs['name'];
        $base_id = $base_attrs['id'];
        
        $address_data = is_array($value) ? $value : [];
        
        $html = '<div class="b2bsk-address-company-group">';
        
        // Company name
        $html .= $this->render_address_field([
            'name' => $base_name . '[company_name]',
            'id' => $base_id . '_company_name',
            'label' => __('Company Name', 'b2b-sales-kit'),
            'value' => $address_data['company_name'] ?? '',
            'required' => $field->is_required(),
        ]);
        
        // Address line 1
        $html .= $this->render_address_field([
            'name' => $base_name . '[address_1]',
            'id' => $base_id . '_address_1',
            'label' => __('Address Line 1', 'b2b-sales-kit'),
            'value' => $address_data['address_1'] ?? '',
            'required' => false,
        ]);
        
        // Address line 2
        $html .= $this->render_address_field([
            'name' => $base_name . '[address_2]',
            'id' => $base_id . '_address_2',
            'label' => __('Address Line 2', 'b2b-sales-kit'),
            'value' => $address_data['address_2'] ?? '',
            'required' => false,
        ]);
        
        // City, State, Postal Code row
        $html .= '<div class="b2bsk-address-row">';
        
        $html .= $this->render_address_field([
            'name' => $base_name . '[city]',
            'id' => $base_id . '_city',
            'label' => __('City', 'b2b-sales-kit'),
            'value' => $address_data['city'] ?? '',
            'required' => false,
            'class' => 'b2bsk-address-city',
        ]);
        
        $html .= $this->render_address_field([
            'name' => $base_name . '[state]',
            'id' => $base_id . '_state',
            'label' => __('State/Province', 'b2b-sales-kit'),
            'value' => $address_data['state'] ?? '',
            'required' => false,
            'class' => 'b2bsk-address-state',
        ]);
        
        $html .= $this->render_address_field([
            'name' => $base_name . '[postcode]',
            'id' => $base_id . '_postcode',
            'label' => __('Postal Code', 'b2b-sales-kit'),
            'value' => $address_data['postcode'] ?? '',
            'required' => false,
            'class' => 'b2bsk-address-postcode',
        ]);
        
        $html .= '</div>'; // Close address row
        
        // Country
        $html .= $this->render_address_country_field($base_name, $base_id, $address_data['country'] ?? '');
        
        $html .= '</div>';
        return $html;
    }

    /**
     * Render individual address field
     */
    private function render_address_field($field_args): string {
        $default_class = 'b2bsk-address-field';
        $class = isset($field_args['class']) ? $default_class . ' ' . $field_args['class'] : $default_class;
        
        $html = '<div class="b2bsk-address-field-wrapper">';
        $html .= sprintf('<label for="%s">%s%s</label>',
            esc_attr($field_args['id']),
            esc_html($field_args['label']),
            !empty($field_args['required']) ? ' <span class="required">*</span>' : ''
        );
        
        $html .= sprintf('<input type="text" name="%s" id="%s" value="%s" class="%s"%s />',
            esc_attr($field_args['name']),
            esc_attr($field_args['id']),
            esc_attr($field_args['value']),
            esc_attr($class),
            !empty($field_args['required']) ? ' required="required"' : ''
        );
        
        $html .= '</div>';
        return $html;
    }

    /**
     * Render country field for address
     */
    private function render_address_country_field($base_name, $base_id, $selected_country): string {
        $countries = WC()->countries->get_countries();
        
        $html = '<div class="b2bsk-address-field-wrapper">';
        $html .= sprintf('<label for="%s_country">%s</label>',
            esc_attr($base_id),
            esc_html__('Country', 'b2b-sales-kit')
        );
        
        $html .= sprintf('<select name="%s[country]" id="%s_country" class="b2bsk-address-field b2bsk-address-country">',
            esc_attr($base_name),
            esc_attr($base_id)
        );
        
        $html .= '<option value="">' . esc_html__('Select Country', 'b2b-sales-kit') . '</option>';
        
        foreach ($countries as $code => $name) {
            $html .= sprintf('<option value="%s"%s>%s</option>',
                esc_attr($code),
                selected($selected_country, $code, false),
                esc_html($name)
            );
        }
        
        $html .= '</select>';
        $html .= '</div>';
        
        return $html;
    }

    /**
     * Render billing address field (integrates with WooCommerce)
     */
    private function render_address_billing(B2BSK_Custom_Field $field, $value, $args): string {
        return $this->render_wc_address_field($field, $value, $args, 'billing');
    }

    /**
     * Render shipping address field (integrates with WooCommerce)
     */
    private function render_address_shipping(B2BSK_Custom_Field $field, $value, $args): string {
        return $this->render_wc_address_field($field, $value, $args, 'shipping');
    }

    /**
     * Render WooCommerce integrated address field
     */
    private function render_wc_address_field(B2BSK_Custom_Field $field, $value, $args, $address_type): string {
        if (!function_exists('WC')) {
            return '<div class="b2bsk-error">' . esc_html__('WooCommerce is required for address fields.', 'b2b-sales-kit') . '</div>';
        }

        $base_attrs = $this->get_base_attributes($field, $args);
        $base_name = $base_attrs['name'];
        $base_id = $base_attrs['id'];
        
        $address_data = is_array($value) ? $value : [];
        
        // Get WooCommerce address fields
        $wc_fields = $this->get_wc_address_fields($address_type);
        
        // Pre-fill with user data if available
        $user_address = $this->get_user_address_prefill($address_type, $args);
        if (!empty($user_address)) {
            $address_data = array_merge($user_address, $address_data);
        }

        $html = '<div class="b2bsk-address-section b2bsk-address-' . esc_attr($address_type) . '" data-address-type="' . esc_attr($address_type) . '">';
        $html .= '<h4 class="b2bsk-address-title">' . sprintf(__('%s Address', 'b2b-sales-kit'), ucfirst($address_type)) . '</h4>';

        foreach ($wc_fields as $field_key => $field_config) {
            $component_key = str_replace($address_type . '_', '', $field_key);
            $field_name = $base_name . '[' . $component_key . ']';
            $field_id = $base_id . '_' . $component_key;
            $field_value = $address_data[$component_key] ?? '';

            // Customize field config for unified fields context
            $field_config['custom_attributes'] = array_merge(
                $field_config['custom_attributes'] ?? [],
                [
                    'data-address-type' => $address_type,
                    'data-field-component' => $component_key,
                ]
            );

            // Make fields optional for unified fields (they can be required at field level)
            if (!$field->is_required()) {
                $field_config['required'] = false;
            }

            // Add unified fields CSS classes
            $field_config['class'] = array_merge(
                $field_config['class'] ?? [],
                ['b2bsk-address-field', 'b2bsk-address-' . $address_type]
            );

            if (function_exists('woocommerce_form_field')) {
                $html .= woocommerce_form_field($field_name, $field_config, $field_value);
            }
        }

        $html .= '</div>';

        return $html;
    }

    /**
     * Get WooCommerce address fields for a specific type
     */
    private function get_wc_address_fields($type = 'billing', $country = ''): array {
        if (!function_exists('WC')) {
            return [];
        }

        $countries = WC()->countries;
        $base_fields = $countries->get_address_fields($country, $type . '_');

        // Customize for custom fields context
        foreach ($base_fields as $key => &$field) {
            $field['required'] = false; // Handle required at custom field level
            $field['class'] = array_merge($field['class'] ?? [], ['b2bsk-address-field']);
            $field['priority'] = $field['priority'] ?? 50;
        }

        return $base_fields;
    }

    /**
     * Get user address data for pre-filling
     */
    private function get_user_address_prefill($address_type = 'billing', $args = []): array {
        if (!class_exists('\WC_Customer')) {
            return [];
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            return [];
        }

        $customer = new \WC_Customer($user_id);

        switch ($address_type) {
            case 'billing':
                return $customer->get_billing();
            case 'shipping':
                return $customer->get_shipping();
            case 'company':
                // Use billing address with company emphasis
                $billing = $customer->get_billing();
                return array_merge($billing, [
                    'company' => $billing['company'] ?: get_user_meta($user_id, 'billing_company', true)
                ]);
        }

        return [];
    }

    /**
     * Get base HTML attributes for field
     */
    private function get_base_attributes(B2BSK_Custom_Field $field, $args): array {
        $attrs = [
            'id' => $field->get_html_id(),
            'name' => $field->get_html_name(),
            'class' => 'b2bsk-field b2bsk-field-' . $field->get_type() . ' b2bsk-field-context-' . $field->get_context(),
        ];
        
        if ($field->is_required()) {
            $attrs['required'] = 'required';
            $attrs['class'] .= ' required';
        }
        
        if (!empty($field->get_placeholder())) {
            $attrs['placeholder'] = $field->get_placeholder();
        }
        
        // Merge custom attributes from args
        if (isset($args['attributes']) && is_array($args['attributes'])) {
            $attrs = array_merge($attrs, $args['attributes']);
        }
        
        return $attrs;
    }

    /**
     * Add validation attributes to field
     */
    private function add_validation_attributes(B2BSK_Custom_Field $field, &$attrs): void {
        $validation = $field->get_validation_rules();
        
        if (!empty($validation)) {
            if (isset($validation['min_length'])) {
                $attrs['minlength'] = intval($validation['min_length']);
            }
            
            if (isset($validation['max_length'])) {
                $attrs['maxlength'] = intval($validation['max_length']);
            }
            
            if (isset($validation['pattern'])) {
                $attrs['pattern'] = $validation['pattern'];
            }
        }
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
            
            if ($value === true || $key === $value) {
                $attr_strings[] = esc_html($key);
            } else {
                $attr_strings[] = sprintf('%s="%s"', esc_html($key), esc_attr($value));
            }
        }
        
        return implode(' ', $attr_strings);
    }

    /**
     * Render WooCommerce compatible field
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Current value
     * @param array $args WooCommerce field args
     * @return string
     */
    public function render_woocommerce_field(B2BSK_Custom_Field $field, $value = '', $args = []): string {
        // Convert to WooCommerce field format
        $wc_field = [
            'type' => $this->get_wc_field_type($field->get_type()),
            'label' => $field->get_label(),
            'placeholder' => $field->get_placeholder(),
            'required' => $field->is_required(),
            'class' => ['b2bsk-field', 'b2bsk-field-' . $field->get_type()],
            'validate' => $this->get_wc_validation_rules($field),
            'custom_attributes' => $this->get_wc_custom_attributes($field),
        ];
        
        // Add choices for select/radio fields
        if ($field->supports_choices()) {
            $wc_field['options'] = [];
            foreach ($field->get_choices() as $choice_value => $choice_label) {
                $wc_field['options'][is_int($choice_value) ? $choice_label : $choice_value] = $choice_label;
            }
        }
        
        // Merge with provided args
        $wc_field = array_merge($wc_field, $args);
        
        // Use WooCommerce field rendering
        $field_key = $field->get_html_name();
        
        ob_start();
        woocommerce_form_field($field_key, $wc_field, $value);
        return ob_get_clean();
    }

    /**
     * Convert field type to WooCommerce compatible type
     */
    private function get_wc_field_type($type): string {
        $mapping = [
            'text' => 'text',
            'textarea' => 'textarea',
            'select' => 'select',
            'radio' => 'radio',
            'checkboxes' => 'checkbox',
            'email' => 'email',
            'tel' => 'tel',
            'number' => 'number',
            'password' => 'password',
            'date' => 'date',
        ];
        
        return $mapping[$type] ?? 'text';
    }

    /**
     * Get WooCommerce validation rules
     */
    private function get_wc_validation_rules(B2BSK_Custom_Field $field): array {
        $validation = $field->get_validation_rules();
        $wc_validation = [];
        
        if (!empty($validation['pattern'])) {
            $wc_validation[] = 'regex';
        }
        
        return $wc_validation;
    }

    /**
     * Get WooCommerce custom attributes
     */
    private function get_wc_custom_attributes(B2BSK_Custom_Field $field): array {
        $validation = $field->get_validation_rules();
        $attributes = [];
        
        if (!empty($validation['min_length'])) {
            $attributes['minlength'] = $validation['min_length'];
        }
        
        if (!empty($validation['max_length'])) {
            $attributes['maxlength'] = $validation['max_length'];
        }
        
        if (!empty($validation['pattern'])) {
            $attributes['pattern'] = $validation['pattern'];
        }
        
        return $attributes;
    }
}
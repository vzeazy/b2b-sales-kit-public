<?php
/**
 * Abstract Context Base Class
 * 
 * Base class for all field contexts (registration, checkout, quote)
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
 * Abstract Context Base Class
 * 
 * Defines the interface and common functionality for field contexts
 */
abstract class B2BSK_Field_Context_Base {

    /**
     * Field renderer instance
     * @var B2BSK_Field_Renderer
     */
    protected $renderer;

    /**
     * Field validator instance
     * @var B2BSK_Field_Validator
     */
    protected $validator;

    /**
     * Constructor
     */
    public function __construct() {
        // Load core dependencies
        if (class_exists('B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Renderer')) {
            $this->renderer = new \B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Renderer();
        }
        
        if (class_exists('B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Validator')) {
            $this->validator = new \B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Validator();
        }
    }

    /**
     * Get context identifier
     * 
     * @return string
     */
    abstract public function get_context_name(): string;

    /**
     * Get context display label
     * 
     * @return string
     */
    abstract public function get_context_label(): string;

    /**
     * Get supported field types for this context
     * 
     * @return array
     */
    abstract public function get_supported_field_types(): array;

    /**
     * Render field HTML
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Current field value
     * @param array $args Additional rendering arguments
     * @return string Field HTML
     */
    abstract public function render_field(B2BSK_Custom_Field $field, $value = '', $args = []): string;

    /**
     * Validate field value
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Field value to validate
     * @param array $context_data Additional context data
     * @return true|WP_Error True if valid, WP_Error if invalid
     */
    abstract public function validate_field(B2BSK_Custom_Field $field, $value, $context_data = []);

    /**
     * Save field data
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Field value
     * @param int $object_id Target object ID (user, order, post, etc.)
     * @param array $context_data Additional context data
     * @return bool Success status
     */
    abstract public function save_field_data(B2BSK_Custom_Field $field, $value, $object_id, $context_data = []): bool;

    /**
     * Get field value
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param int $object_id Source object ID
     * @param array $context_data Additional context data
     * @return mixed Field value
     */
    abstract public function get_field_value(B2BSK_Custom_Field $field, $object_id, $context_data = []);

    /**
     * Check if field is visible to user
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param int|null $user_id User ID (null for current user)
     * @param array $context_data Additional context data
     * @return bool
     */
    public function is_field_visible(B2BSK_Custom_Field $field, $user_id = null, $context_data = []): bool {
        if ($user_id === null) {
            $user_id = get_current_user_id();
        }
        
        // Use field manager's visibility check
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $field_manager = $custom_fields_module->get_field_manager();
                return $field_manager->is_field_visible($field, $user_id);
            }
        }
        
        return true; // Default to visible
    }

    /**
     * Get default field settings for this context
     * 
     * @return array
     */
    public function get_default_field_settings(): array {
        return [
            'placeholder' => '',
            'choices' => [],
            'validation' => [],
            'visibility' => ['user_types' => ['all']],
            'styling' => [],
        ];
    }

    /**
     * Get context-specific integration hooks
     * 
     * @return array Hook name => method name pairs
     */
    public function get_integration_hooks(): array {
        return []; // Override in subclasses
    }

    /**
     * Get context-specific metabox settings
     * 
     * @return array Metabox configuration
     */
    public function get_metabox_settings(): array {
        return []; // Override in subclasses
    }

    /**
     * Process context-specific field settings
     * 
     * @param array $settings Raw settings from form
     * @return array Processed settings
     */
    public function process_field_settings($settings): array {
        // Default processing - override in subclasses for context-specific logic
        return array_merge($this->get_default_field_settings(), $settings);
    }

    /**
     * Get field data storage key
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @return string Storage key
     */
    protected function get_storage_key(B2BSK_Custom_Field $field): string {
        return '_b2bsk_field_' . $field->get_id();
    }

    /**
     * Get field HTML attributes
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param array $extra_attrs Extra attributes to add
     * @return array HTML attributes
     */
    protected function get_field_attributes(B2BSK_Custom_Field $field, $extra_attrs = []): array {
        $attrs = [
            'id' => $field->get_html_id(),
            'name' => $field->get_html_name(),
            'class' => 'b2bsk-field b2bsk-field-' . $field->get_type(),
        ];
        
        if ($field->is_required()) {
            $attrs['required'] = 'required';
            $attrs['class'] .= ' required';
        }
        
        if (!empty($field->get_placeholder())) {
            $attrs['placeholder'] = $field->get_placeholder();
        }
        
        // Merge validation rules
        $validation = $field->get_validation_rules();
        if (!empty($validation)) {
            if (isset($validation['min_length'])) {
                $attrs['minlength'] = $validation['min_length'];
            }
            if (isset($validation['max_length'])) {
                $attrs['maxlength'] = $validation['max_length'];
            }
            if (isset($validation['pattern'])) {
                $attrs['pattern'] = $validation['pattern'];
            }
        }
        
        return array_merge($attrs, $extra_attrs);
    }

    /**
     * Get field wrapper classes
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @return array CSS classes for field wrapper
     */
    protected function get_wrapper_classes(B2BSK_Custom_Field $field): array {
        $classes = [
            'b2bsk-field-wrapper',
            'b2bsk-field-type-' . $field->get_type(),
            'b2bsk-field-context-' . $field->get_context(),
        ];
        
        if ($field->is_required()) {
            $classes[] = 'b2bsk-field-required';
        }
        
        // Add custom styling classes
        $styling = $field->get_styling();
        if (!empty($styling['css_class'])) {
            $classes[] = sanitize_html_class($styling['css_class']);
        }
        
        return $classes;
    }

    /**
     * Render field label
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param array $args Rendering arguments
     * @return string Label HTML
     */
    protected function render_field_label(B2BSK_Custom_Field $field, $args = []): string {
        $label = $field->get_label();
        $for = $field->get_html_id();
        $required = $field->is_required() ? ' <span class="required">*</span>' : '';
        
        $classes = ['b2bsk-field-label'];
        if ($field->is_required()) {
            $classes[] = 'required';
        }
        
        return sprintf(
            '<label for="%s" class="%s">%s%s</label>',
            esc_attr($for),
            esc_attr(implode(' ', $classes)),
            esc_html($label),
            $required
        );
    }

    /**
     * Render field description
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @return string Description HTML
     */
    protected function render_field_description(B2BSK_Custom_Field $field): string {
        $settings = $field->get_settings();
        $description = $settings['description'] ?? '';
        
        if (empty($description)) {
            return '';
        }
        
        return sprintf(
            '<p class="b2bsk-field-description">%s</p>',
            esc_html($description)
        );
    }

    /**
     * Sanitize field value based on type
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Raw value
     * @return mixed Sanitized value
     */
    protected function sanitize_field_value(B2BSK_Custom_Field $field, $value) {
        switch ($field->get_type()) {
            case 'text':
            case 'select':
            case 'radio':
                return sanitize_text_field($value);
                
            case 'textarea':
                return sanitize_textarea_field($value);
                
            case 'email':
                return sanitize_email($value);
                
            case 'url':
                return esc_url_raw($value);
                
            case 'number':
                return is_numeric($value) ? floatval($value) : 0;
                
            case 'tel':
                return preg_replace('/[^0-9+\-\(\)\s]/', '', $value);
                
            case 'checkboxes':
            case 'multiselect':
                if (is_array($value)) {
                    return array_map('sanitize_text_field', $value);
                }
                return [];
                
            case 'file':
                // File handling is context-specific
                return $this->sanitize_file_value($field, $value);
                
            default:
                return sanitize_text_field($value);
        }
    }

    /**
     * Sanitize file field value
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value File data
     * @return mixed Sanitized file data
     */
    protected function sanitize_file_value(B2BSK_Custom_Field $field, $value) {
        // Default file sanitization - override in subclasses for specific needs
        if (is_array($value) && isset($value['url'])) {
            return [
                'url' => esc_url_raw($value['url']),
                'filename' => sanitize_file_name($value['filename'] ?? ''),
                'filesize' => intval($value['filesize'] ?? 0),
            ];
        }
        
        return [];
    }

    /**
     * Get renderer instance
     * 
     * @return B2BSK_Field_Renderer|null
     */
    protected function get_renderer() {
        return $this->renderer;
    }

    /**
     * Get validator instance
     * 
     * @return B2BSK_Field_Validator|null
     */
    protected function get_validator() {
        return $this->validator;
    }

    /**
     * Log context-specific errors
     * 
     * @param string $message Error message
     * @param array $data Additional error data
     */
    protected function log_error($message, $data = []) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            $context = $this->get_context_name();
            $log_message = "B2B Sales Kit - {$context} Context Error: {$message}";

            if ( ! empty( $data ) ) {
                // Avoid dumping full request payloads; only scalar context.
                $safe = array();
                foreach ( (array) $data as $key => $value ) {
                    if ( is_scalar( $value ) || null === $value ) {
                        $safe[ $key ] = $value;
                    } else {
                        $safe[ $key ] = gettype( $value );
                    }
                }
                $log_message .= ' Data: ' . wp_json_encode( $safe );
            }

            error_log( $log_message );
        }
    }
}
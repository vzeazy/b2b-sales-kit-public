<?php
/**
 * Quote Context
 * 
 * Handles custom fields for quote request forms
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
 * Quote Context Class
 */
class B2BSK_Quote_Context extends B2BSK_Field_Context_Base {

    /**
     * Get context identifier
     * 
     * @return string
     */
    public function get_context_name(): string {
        return 'quote';
    }

    /**
     * Get context display label
     * 
     * @return string
     */
    public function get_context_label(): string {
        return __('Quote Forms', 'b2b-sales-kit');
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
            'address_company',
            'address_billing',
            'address_shipping',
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
        // Quote-specific rendering will be implemented here
        return '';
    }

    /**
     * Validate field value
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Field value
     * @param array $context_data Additional context data
     * @return true|\WP_Error
     */
    public function validate_field(B2BSK_Custom_Field $field, $value, $context_data = []) {
        // Quote-specific validation will be implemented here
        return true;
    }

    /**
     * Save field data
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Field value
     * @param int $object_id Quote post ID
     * @param array $context_data Additional context data
     * @return bool Success status
     */
    public function save_field_data(B2BSK_Custom_Field $field, $value, $object_id, $context_data = []): bool {
        // Save to quote post meta
        $storage_key = $this->get_storage_key($field);
        return update_post_meta($object_id, $storage_key, $value);
    }

    /**
     * Get field value
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param int $object_id Quote post ID
     * @param array $context_data Additional context data
     * @return mixed Field value
     */
    public function get_field_value(B2BSK_Custom_Field $field, $object_id, $context_data = []) {
        $storage_key = $this->get_storage_key($field);
        return get_post_meta($object_id, $storage_key, true);
    }
}
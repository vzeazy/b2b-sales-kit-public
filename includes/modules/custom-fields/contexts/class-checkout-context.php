<?php
/**
 * Checkout Context
 * 
 * Handles custom fields for checkout forms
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
 * Checkout Context Class
 */
class B2BSK_Checkout_Context extends B2BSK_Field_Context_Base {

    /**
     * Get context identifier
     * 
     * @return string
     */
    public function get_context_name(): string {
        return 'checkout';
    }

    /**
     * Get context display label
     * 
     * @return string
     */
    public function get_context_label(): string {
        return __('Checkout Forms', 'b2b-sales-kit');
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
            'date',
            'time',
            'address_billing',
            'address_shipping',
            'address_company',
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
        // Checkout-specific rendering will be implemented here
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
        // Checkout-specific validation will be implemented here
        return true;
    }

    /**
     * Save field data
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Field value
     * @param int $object_id Order ID
     * @param array $context_data Additional context data
     * @return bool Success status
     */
    public function save_field_data(B2BSK_Custom_Field $field, $value, $object_id, $context_data = []): bool {
        // Save to order meta
        $storage_key = $this->get_storage_key($field);
        return update_post_meta($object_id, $storage_key, $value);
    }

    /**
     * Get field value
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param int $object_id Order ID
     * @param array $context_data Additional context data
     * @return mixed Field value
     */
    public function get_field_value(B2BSK_Custom_Field $field, $object_id, $context_data = []) {
        $storage_key = $this->get_storage_key($field);
        return get_post_meta($object_id, $storage_key, true);
    }
}
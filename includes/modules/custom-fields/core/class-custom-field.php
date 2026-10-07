<?php
/**
 * Custom Field Model
 * 
 * Represents a single custom field with unified schema
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Core
 */

namespace B2BSalesKit\Modules\CustomFields\Core;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Custom Field Class
 * 
 * Object-oriented representation of a unified custom field
 */
class B2BSK_Custom_Field {

    /**
     * Field ID (post ID)
     * @var int
     */
    private $id;

    /**
     * Field post object
     * @var WP_Post
     */
    private $post;

    /**
     * Field meta data (cached)
     * @var array
     */
    private $meta;

    /**
     * Field settings (parsed from JSON)
     * @var array
     */
    private $settings;

    /**
     * Constructor
     * 
     * @param int|WP_Post $field Field ID or post object
     */
    public function __construct($field) {
        if (is_numeric($field)) {
            $this->id = intval($field);
            $this->post = get_post($this->id);
        } elseif ($field instanceof \WP_Post) {
            $this->post = $field;
            $this->id = $this->post->ID;
        } else {
            throw new \InvalidArgumentException('Field must be a post ID or WP_Post object');
        }

        if (!$this->post || $this->post->post_type !== 'b2bsk_custom_field') {
            throw new \InvalidArgumentException('Invalid custom field');
        }

        $this->load_meta();
    }

    /**
     * Load field meta data
     */
    private function load_meta() {
        $this->meta = get_post_meta($this->id);
        
        // Parse settings JSON
        $settings_json = $this->meta['_b2bsk_field_settings'][0] ?? '{}';
        $this->settings = json_decode($settings_json, true) ?: [];
    }

    /**
     * Get field ID
     * 
     * @return int
     */
    public function get_id() {
        return $this->id;
    }

    /**
     * Get field title (internal name)
     * 
     * @return string
     */
    public function get_title() {
        return $this->post->post_title;
    }

    /**
     * Get field label (display name)
     * 
     * @return string
     */
    public function get_label() {
        return $this->meta['_b2bsk_field_label'][0] ?? $this->get_title();
    }

    /**
     * Get field context
     * 
     * @return string
     */
    public function get_context() {
        return $this->meta['_b2bsk_field_context'][0] ?? 'registration';
    }

    /**
     * Get field type
     * 
     * @return string
     */
    public function get_type() {
        return $this->meta['_b2bsk_field_type'][0] ?? 'text';
    }

    /**
     * Check if field is required
     * 
     * @return bool
     */
    public function is_required() {
        return ($this->meta['_b2bsk_field_required'][0] ?? 'no') === 'yes';
    }

    /**
     * Check if field is enabled
     * 
     * @return bool
     */
    public function is_enabled() {
        return ($this->meta['_b2bsk_field_enabled'][0] ?? 'yes') === 'yes';
    }

    /**
     * Get field sort order
     * 
     * @return int
     */
    public function get_sort_order() {
        return intval($this->post->menu_order);
    }

    /**
     * Get field settings
     * 
     * @param string|null $key Specific setting key
     * @return mixed All settings or specific setting value
     */
    public function get_settings($key = null) {
        if ($key !== null) {
            return $this->settings[$key] ?? null;
        }
        
        return $this->settings;
    }

    /**
     * Get field placeholder text
     * 
     * @return string
     */
    public function get_placeholder() {
        return $this->settings['placeholder'] ?? '';
    }

    /**
     * Get field choices (for select/radio/checkbox fields)
     * 
     * @return array
     */
    public function get_choices() {
        if (!empty($this->settings['choices'])) {
            return $this->settings['choices'];
        }

        // The field editor, templates, activator and scenario setup store
        // choices in _b2bsk_field_options rather than in the settings JSON.
        return self::parse_options($this->meta['_b2bsk_field_options'][0] ?? '');
    }

    /**
     * Parse stored field options into a value => label map.
     *
     * Accepts an array, a (possibly double-) serialized array, a JSON array
     * or object, or a newline-separated string where each line is either
     * "value|Label" or a plain value used as both value and label.
     *
     * @param mixed $raw Stored options
     * @return array
     */
    public static function parse_options($raw) {
        for ($i = 0; $i < 2 && is_string($raw) && is_serialized($raw); $i++) {
            $raw = maybe_unserialize($raw);
        }

        if (is_string($raw)) {
            $raw = trim($raw);
            if ($raw === '') {
                return [];
            }
            $decoded = in_array($raw[0], ['[', '{'], true) ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $raw = $decoded;
            } else {
                $options = [];
                foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    if (strpos($line, '|') !== false) {
                        list($value, $label) = array_map('trim', explode('|', $line, 2));
                        $options[$value] = $label;
                    } else {
                        $options[$line] = $line;
                    }
                }
                return $options;
            }
        }

        if (!is_array($raw)) {
            return [];
        }

        $options = [];
        foreach ($raw as $value => $label) {
            if (is_array($label)) {
                continue;
            }
            $options[is_int($value) ? (string) $label : (string) $value] = (string) $label;
        }
        return $options;
    }

    /**
     * Get validation rules
     * 
     * @return array
     */
    public function get_validation_rules() {
        return $this->settings['validation'] ?? [];
    }

    /**
     * Get visibility settings
     * 
     * @return array
     */
    public function get_visibility() {
        return $this->settings['visibility'] ?? ['user_types' => ['all']];
    }

    /**
     * Get styling settings
     * 
     * @return array
     */
    public function get_styling() {
        return $this->settings['styling'] ?? [];
    }

    /**
     * Get placement settings (context-specific)
     * 
     * @return array
     */
    public function get_placement() {
        return $this->settings['placement'] ?? [];
    }

    /**
     * Get data storage configuration
     * 
     * @return array
     */
    public function get_data_storage() {
        return $this->settings['data_storage'] ?? [];
    }

    /**
     * Update field settings
     * 
     * @param array $new_settings New settings to merge
     * @return bool Success status
     */
    public function update_settings($new_settings) {
        $this->settings = array_merge($this->settings, $new_settings);
        
        $result = update_post_meta($this->id, '_b2bsk_field_settings', json_encode($this->settings));
        
        if ($result) {
            // Clear caches
            $this->clear_field_caches();
        }
        
        return (bool) $result;
    }

    /**
     * Update a single setting
     * 
     * @param string $key Setting key
     * @param mixed $value Setting value
     * @return bool Success status
     */
    public function update_setting($key, $value) {
        return $this->update_settings([$key => $value]);
    }

    /**
     * Update field meta
     * 
     * @param string $key Meta key (without prefix)
     * @param mixed $value Meta value
     * @return bool Success status
     */
    public function update_meta($key, $value) {
        $meta_key = '_b2bsk_field_' . $key;
        $result = update_post_meta($this->id, $meta_key, $value);
        
        if ($result) {
            // Update cached meta
            $this->meta[$meta_key] = [$value];
            $this->clear_field_caches();
        }
        
        return (bool) $result;
    }

    /**
     * Get field data key for storage
     * 
     * @return string
     */
    public function get_data_key() {
        return '_b2bsk_field_' . $this->id;
    }

    /**
     * Get field HTML name attribute
     * 
     * @return string
     */
    public function get_html_name() {
        return 'b2bsk_field_' . $this->id;
    }

    /**
     * Get field HTML ID attribute
     * 
     * @return string
     */
    public function get_html_id() {
        return 'b2bsk_field_' . $this->id;
    }

    /**
     * Check if field type supports choices
     * 
     * @return bool
     */
    public function supports_choices() {
        $choice_types = ['select', 'radio', 'checkboxes', 'multiselect'];
        return in_array($this->get_type(), $choice_types);
    }

    /**
     * Check if field type supports validation
     * 
     * @return bool
     */
    public function supports_validation() {
        $validation_types = ['text', 'textarea', 'number', 'tel', 'email', 'url'];
        return in_array($this->get_type(), $validation_types);
    }

    /**
     * Check if field type supports file uploads
     * 
     * @return bool
     */
    public function supports_files() {
        return $this->get_type() === 'file';
    }

    /**
     * Get field for specific context compatibility
     * 
     * @return array Field data in legacy format for backwards compatibility
     */
    public function to_legacy_format() {
        $context = $this->get_context();
        
        switch ($context) {
            case 'registration':
                return [
                    'ID' => $this->id,
                    'post_title' => $this->get_title(),
                    'field_type' => $this->get_type(),
                    'field_label' => $this->get_label(),
                    'field_required' => $this->is_required() ? 'yes' : 'no',
                    'field_enabled' => $this->is_enabled() ? 'yes' : 'no',
                    'field_placeholder' => $this->get_placeholder(),
                    'field_choices' => implode("\n", $this->get_choices()),
                    'sort_order' => $this->get_sort_order(),
                    'visibility' => $this->get_visibility(),
                ];
                
            case 'checkout':
                $placement = $this->get_placement();
                return [
                    'ID' => $this->id,
                    'post_title' => $this->get_title(),
                    'field_type' => $this->get_type(),
                    'field_label' => $this->get_label(),
                    'field_required' => $this->is_required() ? 'yes' : 'no',
                    'field_enabled' => $this->is_enabled() ? 'yes' : 'no',
                    'field_placeholder' => $this->get_placeholder(),
                    'field_choices' => implode("\n", $this->get_choices()),
                    'field_section' => $placement['section'] ?? 'billing',
                    'field_priority' => $placement['priority'] ?? 10,
                    'field_width' => $placement['width'] ?? 'full',
                    'sort_order' => $this->get_sort_order(),
                ];
                
            case 'quote':
                return [
                    'ID' => $this->id,
                    'post_title' => $this->get_title(),
                    'field_type' => $this->get_type(),
                    'field_label' => $this->get_label(),
                    'field_required' => $this->is_required() ? 'yes' : 'no',
                    'field_enabled' => $this->is_enabled() ? 'yes' : 'no',
                    'field_placeholder' => $this->get_placeholder(),
                    'field_choices' => implode("\n", $this->get_choices()),
                    'sort_order' => $this->get_sort_order(),
                ];
        }
        
        return [];
    }

    /**
     * Export field configuration
     * 
     * @return array Complete field configuration
     */
    public function export() {
        return [
            'id' => $this->id,
            'title' => $this->get_title(),
            'label' => $this->get_label(),
            'context' => $this->get_context(),
            'type' => $this->get_type(),
            'required' => $this->is_required(),
            'enabled' => $this->is_enabled(),
            'sort_order' => $this->get_sort_order(),
            'settings' => $this->get_settings(),
            'created' => $this->post->post_date,
            'modified' => $this->post->post_modified,
        ];
    }

    /**
     * Clear field-related caches
     */
    private function clear_field_caches() {
        $context = $this->get_context();
        
        // Clear transients
        delete_transient("b2bsk_active_{$context}_fields");
        
        // Clear cache keys that include this field
        global $wpdb;
        $pattern = "b2bsk_fields_{$context}_";
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            "_transient_{$pattern}%",
            "_transient_timeout_{$pattern}%"
        ));
    }

    /**
     * Validate field configuration
     * 
     * @return true|WP_Error True if valid, WP_Error if invalid
     */
    public function validate() {
        // Check required fields
        if (empty($this->get_title())) {
            return new \WP_Error('invalid_field', __('Field title is required', 'b2b-sales-kit'));
        }
        
        if (empty($this->get_label())) {
            return new \WP_Error('invalid_field', __('Field label is required', 'b2b-sales-kit'));
        }
        
        // Validate context
        $valid_contexts = ['registration', 'checkout', 'quote'];
        if (!in_array($this->get_context(), $valid_contexts)) {
            return new \WP_Error('invalid_field', __('Invalid field context', 'b2b-sales-kit'));
        }
        
        // Validate type
        $valid_types = [
            'text', 'textarea', 'number', 'tel', 'email', 'url', 'password',
            'select', 'radio', 'checkboxes', 'multiselect',
            'file', 'date', 'time', 'datetime',
            'address_company', 'address_billing', 'address_shipping'
        ];
        
        if (!in_array($this->get_type(), $valid_types)) {
            return new \WP_Error('invalid_field', __('Invalid field type', 'b2b-sales-kit'));
        }
        
        // Validate choices for choice-based fields
        if ($this->supports_choices() && empty($this->get_choices())) {
            return new \WP_Error('invalid_field', __('Choice fields must have at least one option', 'b2b-sales-kit'));
        }
        
        return true;
    }

    /**
     * Check if field is visible for specific registration role
     * 
     * @param int $role_id Registration role ID
     * @return bool
     */
    public function is_visible_for_role($role_id) {
        // Get role visibility settings
        $visibility_mode = get_post_meta($this->id, '_b2bsk_field_role_visibility_mode', true);
        
        // Default to visible if no mode set
        if (empty($visibility_mode) || $visibility_mode === 'all') {
            return true;
        }
        
        // Check specific mode
        if ($visibility_mode === 'specific') {
            $allowed_roles = get_post_meta($this->id, '_b2bsk_field_allowed_roles', true);
            $allowed_roles = $allowed_roles ? maybe_unserialize($allowed_roles) : [];
            return in_array($role_id, $allowed_roles);
        }
        
        // Default to visible
        return true;
    }

    /**
     * Check if field is required for specific registration role
     * 
     * @param int $role_id Registration role ID
     * @return bool
     */
    public function is_required_for_role($role_id) {
        // Check role-specific requirements
        $required_for_roles = get_post_meta($this->id, '_b2bsk_field_required_for_roles', true);
        if ($required_for_roles) {
            $required_for_roles = maybe_unserialize($required_for_roles);
            if (in_array($role_id, $required_for_roles)) {
                return true;
            }
        }
        
        // If field is visible for role, use base requirement
        if ($this->is_visible_for_role($role_id)) {
            return $this->is_required();
        }
        
        // Field not visible, so not required
        return false;
    }

    /**
     * Get role visibility settings
     * 
     * @return array
     */
    public function get_role_visibility_settings() {
        return [
            'mode' => get_post_meta($this->id, '_b2bsk_field_role_visibility_mode', true) ?: 'all',
            'allowed_roles' => maybe_unserialize(get_post_meta($this->id, '_b2bsk_field_allowed_roles', true)) ?: [],
            'required_for_roles' => maybe_unserialize(get_post_meta($this->id, '_b2bsk_field_required_for_roles', true)) ?: []
        ];
    }

    /**
     * Update role visibility settings
     * 
     * @param array $settings Role visibility settings
     * @return bool Success status
     */
    public function update_role_visibility($settings) {
        $success = true;
        
        // Update visibility mode
        if (isset($settings['mode'])) {
            $mode = in_array($settings['mode'], ['all', 'specific']) ? $settings['mode'] : 'all';
            $result = update_post_meta($this->id, '_b2bsk_field_role_visibility_mode', $mode);
            $success = $success && (bool) $result;
        }
        
        // Update allowed roles
        if (isset($settings['allowed_roles'])) {
            $allowed_roles = is_array($settings['allowed_roles']) ? $settings['allowed_roles'] : [];
            $result = update_post_meta($this->id, '_b2bsk_field_allowed_roles', maybe_serialize($allowed_roles));
            $success = $success && (bool) $result;
        }
        
        // Update required for roles
        if (isset($settings['required_for_roles'])) {
            $required_for_roles = is_array($settings['required_for_roles']) ? $settings['required_for_roles'] : [];
            $result = update_post_meta($this->id, '_b2bsk_field_required_for_roles', maybe_serialize($required_for_roles));
            $success = $success && (bool) $result;
        }
        
        // Clear caches
        if ($success) {
            $this->clear_field_caches();
        }
        
        return $success;
    }

    /**
     * Get roles that can see this field
     * 
     * @return array Array of role IDs
     */
    public function get_visible_roles() {
        $visibility_mode = get_post_meta($this->id, '_b2bsk_field_role_visibility_mode', true);
        
        if ($visibility_mode === 'specific') {
            $allowed_roles = get_post_meta($this->id, '_b2bsk_field_allowed_roles', true);
            return $allowed_roles ? maybe_unserialize($allowed_roles) : [];
        }
        
        // For 'all' mode, return all available registration roles
        $roles = get_posts([
            'post_type' => 'b2bsk_reg_role',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids'
        ]);
        
        return $roles;
    }

    /**
     * Get roles that require this field
     * 
     * @return array Array of role IDs
     */
    public function get_required_roles() {
        $required_for_roles = get_post_meta($this->id, '_b2bsk_field_required_for_roles', true);
        return $required_for_roles ? maybe_unserialize($required_for_roles) : [];
    }

    /**
     * Clone field to different context
     * 
     * @param string $new_context Target context
     * @param array $overrides Field data to override
     * @return int|WP_Error New field ID or error
     */
    public function clone_to_context($new_context, $overrides = []) {
        // Validate new context
        $valid_contexts = ['registration', 'checkout', 'quote'];
        if (!in_array($new_context, $valid_contexts)) {
            return new \WP_Error('invalid_context', __('Invalid target context', 'b2b-sales-kit'));
        }
        
        // Export current field
        $field_data = $this->export();
        
        // Apply overrides
        $field_data = array_merge($field_data, $overrides);
        $field_data['context'] = $new_context;
        $field_data['title'] = $field_data['title'] . ' (Copy)';
        
        // Remove ID so new field is created
        unset($field_data['id'], $field_data['created'], $field_data['modified']);
        
        // Create new field
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $field_manager = $custom_fields_module->get_field_manager();
                return $field_manager->create_field($field_data);
            }
        }
        
        return new \WP_Error('module_not_found', __('Custom fields module not available', 'b2b-sales-kit'));
    }
}
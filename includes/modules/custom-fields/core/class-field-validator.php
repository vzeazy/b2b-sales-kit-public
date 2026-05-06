<?php
/**
 * Field Validator
 * 
 * Unified field validation engine for all contexts
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Core
 */

namespace B2BSalesKit\Modules\CustomFields\Core;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Field Validator Class
 * 
 * Provides consistent field validation across all contexts
 */
class B2BSK_Field_Validator {

    /**
     * Validate field value
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Value to validate
     * @param array $context Additional context data
     * @return true|WP_Error True if valid, WP_Error if invalid
     */
    public function validate(B2BSK_Custom_Field $field, $value, $context = []) {
        // Apply context-specific validation filters
        $field_context = $field->get_context();
        $field_type = $field->get_type();
        
        $result = apply_filters("b2bsk_validate_field_{$field_context}_{$field_type}", null, $field, $value, $context);
        
        if ($result !== null) {
            return $result;
        }
        
        // Standard validation chain
        $validation_steps = [
            'validate_required',
            'validate_type',
            'validate_length',
            'validate_pattern',
            'validate_choices',
            'validate_file_upload',
            'validate_custom_rules',
        ];
        
        foreach ($validation_steps as $step) {
            $result = $this->$step($field, $value, $context);
            
            if (is_wp_error($result)) {
                return $result;
            }
        }
        
        return true;
    }

    /**
     * Validate required field
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Value to validate
     * @param array $context Context data
     * @return true|WP_Error
     */
    private function validate_required(B2BSK_Custom_Field $field, $value, $context) {
        if (!$field->is_required()) {
            return true;
        }
        
        // Check if value is considered empty
        $is_empty = $this->is_empty_value($value, $field->get_type());
        
        if ($is_empty) {
            return new \WP_Error(
                'field_required',
                sprintf(__('%s is required.', 'b2b-sales-kit'), $field->get_label()),
                ['field_id' => $field->get_id(), 'field_name' => $field->get_html_name()]
            );
        }
        
        return true;
    }

    /**
     * Validate field type
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Value to validate
     * @param array $context Context data
     * @return true|WP_Error
     */
    private function validate_type(B2BSK_Custom_Field $field, $value, $context) {
        // Skip validation if value is empty (handled by required validation)
        if ($this->is_empty_value($value, $field->get_type())) {
            return true;
        }
        
        $type = $field->get_type();
        $label = $field->get_label();
        
        switch ($type) {
            case 'email':
                if (!is_email($value)) {
                    return new \WP_Error(
                        'invalid_email',
                        sprintf(__('%s must be a valid email address.', 'b2b-sales-kit'), $label)
                    );
                }
                break;
                
            case 'url':
                if (!filter_var($value, FILTER_VALIDATE_URL)) {
                    return new \WP_Error(
                        'invalid_url',
                        sprintf(__('%s must be a valid URL.', 'b2b-sales-kit'), $label)
                    );
                }
                break;
                
            case 'number':
                if (!is_numeric($value)) {
                    return new \WP_Error(
                        'invalid_number',
                        sprintf(__('%s must be a valid number.', 'b2b-sales-kit'), $label)
                    );
                }
                break;
                
            case 'tel':
                // Basic phone number validation
                $cleaned = preg_replace('/[^0-9+\-\(\)\s]/', '', $value);
                if (strlen($cleaned) < 7) {
                    return new \WP_Error(
                        'invalid_phone',
                        sprintf(__('%s must be a valid phone number.', 'b2b-sales-kit'), $label)
                    );
                }
                break;
                
            case 'date':
                if (!$this->is_valid_date($value)) {
                    return new \WP_Error(
                        'invalid_date',
                        sprintf(__('%s must be a valid date.', 'b2b-sales-kit'), $label)
                    );
                }
                break;
                
            case 'time':
                if (!$this->is_valid_time($value)) {
                    return new \WP_Error(
                        'invalid_time',
                        sprintf(__('%s must be a valid time.', 'b2b-sales-kit'), $label)
                    );
                }
                break;
                
            case 'datetime':
                if (!$this->is_valid_datetime($value)) {
                    return new \WP_Error(
                        'invalid_datetime',
                        sprintf(__('%s must be a valid date and time.', 'b2b-sales-kit'), $label)
                    );
                }
                break;
        }
        
        return true;
    }

    /**
     * Validate field length constraints
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Value to validate
     * @param array $context Context data
     * @return true|WP_Error
     */
    private function validate_length(B2BSK_Custom_Field $field, $value, $context) {
        if ($this->is_empty_value($value, $field->get_type())) {
            return true;
        }
        
        $validation = $field->get_validation_rules();
        $label = $field->get_label();
        $length = is_array($value) ? count($value) : strlen($value);
        
        // Minimum length
        if (isset($validation['min_length']) && $length < $validation['min_length']) {
            return new \WP_Error(
                'min_length_error',
                sprintf(
                    __('%s must be at least %d characters long.', 'b2b-sales-kit'),
                    $label,
                    $validation['min_length']
                )
            );
        }
        
        // Maximum length
        if (isset($validation['max_length']) && $length > $validation['max_length']) {
            return new \WP_Error(
                'max_length_error',
                sprintf(
                    __('%s must be no more than %d characters long.', 'b2b-sales-kit'),
                    $label,
                    $validation['max_length']
                )
            );
        }
        
        return true;
    }

    /**
     * Validate pattern matching
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Value to validate
     * @param array $context Context data
     * @return true|WP_Error
     */
    private function validate_pattern(B2BSK_Custom_Field $field, $value, $context) {
        if ($this->is_empty_value($value, $field->get_type())) {
            return true;
        }
        
        $validation = $field->get_validation_rules();
        
        if (empty($validation['pattern'])) {
            return true;
        }
        
        $pattern = $validation['pattern'];
        $label = $field->get_label();
        
        // Add delimiters if not present
        if (strpos($pattern, '/') !== 0) {
            $pattern = '/' . $pattern . '/';
        }
        
        if (!preg_match($pattern, $value)) {
            $error_message = !empty($validation['pattern_error']) 
                ? $validation['pattern_error'] 
                : sprintf(__('%s format is invalid.', 'b2b-sales-kit'), $label);
                
            return new \WP_Error(
                'pattern_mismatch',
                $error_message
            );
        }
        
        return true;
    }

    /**
     * Validate choice-based fields
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Value to validate
     * @param array $context Context data
     * @return true|WP_Error
     */
    private function validate_choices(B2BSK_Custom_Field $field, $value, $context) {
        if (!$field->supports_choices() || $this->is_empty_value($value, $field->get_type())) {
            return true;
        }
        
        $choices = $field->get_choices();
        $label = $field->get_label();
        $type = $field->get_type();
        
        if (empty($choices)) {
            return true; // No choices to validate against
        }
        
        // Get valid choice values (handle both indexed and associative arrays)
        $valid_values = [];
        foreach ($choices as $choice_value => $choice_label) {
            $valid_values[] = is_numeric($choice_value) ? $choice_label : $choice_value;
        }
        
        // Validate based on field type
        switch ($type) {
            case 'select':
            case 'radio':
                if (!in_array($value, $valid_values, true)) {
                    return new \WP_Error(
                        'invalid_choice',
                        sprintf(__('Please select a valid option for %s.', 'b2b-sales-kit'), $label)
                    );
                }
                break;
                
            case 'checkboxes':
            case 'multiselect':
                $selected_values = is_array($value) ? $value : [$value];
                $invalid_values = array_diff($selected_values, $valid_values);
                
                if (!empty($invalid_values)) {
                    return new \WP_Error(
                        'invalid_choices',
                        sprintf(__('Some selected options for %s are not valid.', 'b2b-sales-kit'), $label)
                    );
                }
                break;
        }
        
        return true;
    }

    /**
     * Validate file uploads
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Value to validate
     * @param array $context Context data
     * @return true|WP_Error
     */
    private function validate_file_upload(B2BSK_Custom_Field $field, $value, $context) {
        if ($field->get_type() !== 'file' || $this->is_empty_value($value, 'file')) {
            return true;
        }
        
        $settings = $field->get_settings();
        $label = $field->get_label();
        
        // Handle both $_FILES format and processed file data
        $files = $this->normalize_file_data($value);
        
        foreach ($files as $file) {
            // Check for upload errors
            if (isset($file['error']) && $file['error'] !== UPLOAD_ERR_OK) {
                return new \WP_Error(
                    'file_upload_error',
                    sprintf(__('File upload failed for %s: %s', 'b2b-sales-kit'), $label, $this->get_upload_error_message($file['error']))
                );
            }
            
            // Validate file size
            if (!empty($settings['max_file_size'])) {
                $max_size = $this->parse_file_size($settings['max_file_size']);
                $file_size = $file['size'] ?? 0;
                
                if ($file_size > $max_size) {
                    return new \WP_Error(
                        'file_too_large',
                        sprintf(
                            __('File for %s is too large. Maximum size: %s', 'b2b-sales-kit'),
                            $label,
                            size_format($max_size)
                        )
                    );
                }
            }
            
            // Validate file type
            if (!empty($settings['accepted_files'])) {
                $allowed_types = explode(',', $settings['accepted_files']);
                $allowed_types = array_map('trim', $allowed_types);
                
                $file_type = $file['type'] ?? '';
                $file_name = $file['name'] ?? '';
                $file_ext = pathinfo($file_name, PATHINFO_EXTENSION);
                
                $is_allowed = false;
                foreach ($allowed_types as $allowed) {
                    $allowed = trim($allowed);
                    
                    // Check MIME type
                    if (strpos($allowed, '/') !== false && $file_type === $allowed) {
                        $is_allowed = true;
                        break;
                    }
                    
                    // Check file extension
                    if (strpos($allowed, '.') === 0 && '.' . $file_ext === $allowed) {
                        $is_allowed = true;
                        break;
                    }
                }
                
                if (!$is_allowed) {
                    return new \WP_Error(
                        'file_type_not_allowed',
                        sprintf(
                            __('File type not allowed for %s. Allowed types: %s', 'b2b-sales-kit'),
                            $label,
                            $settings['accepted_files']
                        )
                    );
                }
            }
        }
        
        return true;
    }

    /**
     * Validate custom rules
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Value to validate
     * @param array $context Context data
     * @return true|WP_Error
     */
    private function validate_custom_rules(B2BSK_Custom_Field $field, $value, $context) {
        $validation = $field->get_validation_rules();
        
        if (empty($validation['custom_rules'])) {
            return true;
        }
        
        $custom_rules = $validation['custom_rules'];
        $label = $field->get_label();
        
        // Process each custom rule
        foreach ($custom_rules as $rule) {
            if (!isset($rule['type'])) {
                continue;
            }
            
            $result = $this->validate_custom_rule($rule, $value, $field, $context);
            
            if (is_wp_error($result)) {
                return $result;
            }
        }
        
        return true;
    }

    /**
     * Validate individual custom rule
     * 
     * @param array $rule Rule configuration
     * @param mixed $value Value to validate
     * @param B2BSK_Custom_Field $field Field object
     * @param array $context Context data
     * @return true|WP_Error
     */
    private function validate_custom_rule($rule, $value, $field, $context) {
        $rule_type = $rule['type'];
        $label = $field->get_label();
        
        switch ($rule_type) {
            case 'unique_per_context':
                return $this->validate_unique_value($field, $value, $context);
                
            case 'depends_on_field':
                return $this->validate_field_dependency($rule, $value, $field, $context);
                
            case 'conditional_required':
                return $this->validate_conditional_required($rule, $value, $field, $context);
                
            case 'numeric_range':
                return $this->validate_numeric_range($rule, $value, $field);
                
            case 'date_range':
                return $this->validate_date_range($rule, $value, $field);
                
            default:
                // Allow custom rule types via filter
                return apply_filters("b2bsk_validate_custom_rule_{$rule_type}", true, $rule, $value, $field, $context);
        }
    }

    /**
     * Check if value is empty for given field type
     * 
     * @param mixed $value Value to check
     * @param string $type Field type
     * @return bool
     */
    private function is_empty_value($value, $type) {
        switch ($type) {
            case 'checkboxes':
            case 'multiselect':
                return empty($value) || (is_array($value) && count($value) === 0);
                
            case 'file':
                return empty($value) || 
                       (is_array($value) && empty($value['name'])) ||
                       (is_array($value) && isset($value[0]) && empty($value[0]['name']));
                       
            default:
                return empty($value) && $value !== '0' && $value !== 0;
        }
    }

    /**
     * Validate date format
     * 
     * @param string $date Date string
     * @param string $format Expected format
     * @return bool
     */
    private function is_valid_date($date, $format = 'Y-m-d') {
        $d = \DateTime::createFromFormat($format, $date);
        return $d && $d->format($format) === $date;
    }

    /**
     * Validate time format
     * 
     * @param string $time Time string
     * @param string $format Expected format
     * @return bool
     */
    private function is_valid_time($time, $format = 'H:i') {
        $t = \DateTime::createFromFormat($format, $time);
        return $t && $t->format($format) === $time;
    }

    /**
     * Validate datetime format
     * 
     * @param string $datetime Datetime string
     * @param string $format Expected format
     * @return bool
     */
    private function is_valid_datetime($datetime, $format = 'Y-m-d H:i') {
        $dt = \DateTime::createFromFormat($format, $datetime);
        return $dt && $dt->format($format) === $datetime;
    }

    /**
     * Normalize file data for validation
     * 
     * @param mixed $value File data
     * @return array Normalized file array
     */
    private function normalize_file_data($value) {
        if (!is_array($value)) {
            return [];
        }
        
        // Handle multiple file format
        if (isset($value['name']) && is_array($value['name'])) {
            $files = [];
            $file_count = count($value['name']);
            
            for ($i = 0; $i < $file_count; $i++) {
                $files[] = [
                    'name' => $value['name'][$i] ?? '',
                    'type' => $value['type'][$i] ?? '',
                    'size' => $value['size'][$i] ?? 0,
                    'error' => $value['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                ];
            }
            
            return $files;
        }
        
        // Handle single file format
        if (isset($value['name'])) {
            return [$value];
        }
        
        return [];
    }

    /**
     * Get upload error message
     * 
     * @param int $error_code PHP upload error code
     * @return string Error message
     */
    private function get_upload_error_message($error_code) {
        switch ($error_code) {
            case UPLOAD_ERR_INI_SIZE:
                return __('File is larger than the maximum allowed size.', 'b2b-sales-kit');
            case UPLOAD_ERR_FORM_SIZE:
                return __('File is larger than the form maximum size.', 'b2b-sales-kit');
            case UPLOAD_ERR_PARTIAL:
                return __('File was only partially uploaded.', 'b2b-sales-kit');
            case UPLOAD_ERR_NO_FILE:
                return __('No file was uploaded.', 'b2b-sales-kit');
            case UPLOAD_ERR_NO_TMP_DIR:
                return __('Missing temporary upload directory.', 'b2b-sales-kit');
            case UPLOAD_ERR_CANT_WRITE:
                return __('Failed to write file to disk.', 'b2b-sales-kit');
            case UPLOAD_ERR_EXTENSION:
                return __('File upload stopped by PHP extension.', 'b2b-sales-kit');
            default:
                return __('Unknown upload error.', 'b2b-sales-kit');
        }
    }

    /**
     * Parse file size string to bytes
     * 
     * @param string $size Size string (e.g., "2MB", "1024KB")
     * @return int Size in bytes
     */
    private function parse_file_size($size) {
        $size = trim($size);
        $unit = strtolower(substr($size, -2));
        $value = intval(substr($size, 0, -2));
        
        switch ($unit) {
            case 'gb':
                return $value * 1024 * 1024 * 1024;
            case 'mb':
                return $value * 1024 * 1024;
            case 'kb':
                return $value * 1024;
            default:
                return intval($size); // Assume bytes
        }
    }

    /**
     * Validate unique value within context
     * 
     * @param B2BSK_Custom_Field $field Field object
     * @param mixed $value Value to check
     * @param array $context Context data
     * @return true|WP_Error
     */
    private function validate_unique_value(B2BSK_Custom_Field $field, $value, $context) {
        if (empty($value)) {
            return true;
        }
        
        // This would check against existing values in the database
        // Implementation depends on context (user meta, order meta, etc.)
        $storage_key = '_b2bsk_field_' . $field->get_id();
        $field_context = $field->get_context();
        
        // Check uniqueness based on context
        switch ($field_context) {
            case 'registration':
                $existing = get_users([
                    'meta_key' => $storage_key,
                    'meta_value' => $value,
                    'fields' => 'ID',
                    'number' => 1,
                ]);
                
                if (!empty($existing)) {
                    return new \WP_Error(
                        'duplicate_value',
                        sprintf(__('%s must be unique. This value is already in use.', 'b2b-sales-kit'), $field->get_label())
                    );
                }
                break;
                
            // Add other contexts as needed
        }
        
        return true;
    }

    /**
     * Validate field dependency
     * 
     * @param array $rule Rule configuration
     * @param mixed $value Current field value
     * @param B2BSK_Custom_Field $field Field object
     * @param array $context Context data
     * @return true|WP_Error
     */
    private function validate_field_dependency($rule, $value, $field, $context) {
        // Implementation for field dependencies
        // e.g., "State" field depends on "Country" field having a value
        
        if (!isset($rule['depends_on'], $rule['depends_value'])) {
            return true;
        }
        
        $depends_on = $rule['depends_on'];
        $depends_value = $rule['depends_value'];
        $parent_value = $context['field_values'][$depends_on] ?? '';
        
        if ($parent_value === $depends_value && empty($value)) {
            return new \WP_Error(
                'field_dependency',
                sprintf(__('%s is required when %s is set.', 'b2b-sales-kit'), $field->get_label(), $depends_on)
            );
        }
        
        return true;
    }

    /**
     * Validate conditional required
     * 
     * @param array $rule Rule configuration
     * @param mixed $value Current field value
     * @param B2BSK_Custom_Field $field Field object
     * @param array $context Context data
     * @return true|WP_Error
     */
    private function validate_conditional_required($rule, $value, $field, $context) {
        // Implementation for conditional required fields
        // e.g., "Company" field is required only for B2B users
        
        if (!isset($rule['condition'])) {
            return true;
        }
        
        $condition = $rule['condition'];
        $condition_met = false;
        
        // Evaluate condition
        switch ($condition['type']) {
            case 'user_role':
                $user_id = $context['user_id'] ?? get_current_user_id();
                if ($user_id) {
                    $user = get_userdata($user_id);
                    $condition_met = in_array($condition['value'], $user->roles);
                }
                break;
                
            case 'user_meta':
                $user_id = $context['user_id'] ?? get_current_user_id();
                if ($user_id) {
                    $meta_value = get_user_meta($user_id, $condition['meta_key'], true);
                    $condition_met = $meta_value === $condition['value'];
                }
                break;
        }
        
        if ($condition_met && empty($value)) {
            return new \WP_Error(
                'conditional_required',
                sprintf(__('%s is required based on your selection.', 'b2b-sales-kit'), $field->get_label())
            );
        }
        
        return true;
    }

    /**
     * Validate numeric range
     * 
     * @param array $rule Rule configuration
     * @param mixed $value Current field value
     * @param B2BSK_Custom_Field $field Field object
     * @return true|WP_Error
     */
    private function validate_numeric_range($rule, $value, $field) {
        if (empty($value) || !is_numeric($value)) {
            return true; // Let type validation handle non-numeric values
        }
        
        $number = floatval($value);
        $label = $field->get_label();
        
        if (isset($rule['min']) && $number < $rule['min']) {
            return new \WP_Error(
                'number_too_small',
                sprintf(__('%s must be at least %s.', 'b2b-sales-kit'), $label, $rule['min'])
            );
        }
        
        if (isset($rule['max']) && $number > $rule['max']) {
            return new \WP_Error(
                'number_too_large',
                sprintf(__('%s must be no more than %s.', 'b2b-sales-kit'), $label, $rule['max'])
            );
        }
        
        return true;
    }

    /**
     * Validate date range
     * 
     * @param array $rule Rule configuration
     * @param mixed $value Current field value
     * @param B2BSK_Custom_Field $field Field object
     * @return true|WP_Error
     */
    private function validate_date_range($rule, $value, $field) {
        if (empty($value)) {
            return true;
        }
        
        $date = strtotime($value);
        if ($date === false) {
            return true; // Let date validation handle invalid dates
        }
        
        $label = $field->get_label();
        
        if (isset($rule['min_date'])) {
            $min_date = strtotime($rule['min_date']);
            if ($date < $min_date) {
                return new \WP_Error(
                    'date_too_early',
                    sprintf(__('%s must be on or after %s.', 'b2b-sales-kit'), $label, date('Y-m-d', $min_date))
                );
            }
        }
        
        if (isset($rule['max_date'])) {
            $max_date = strtotime($rule['max_date']);
            if ($date > $max_date) {
                return new \WP_Error(
                    'date_too_late',
                    sprintf(__('%s must be on or before %s.', 'b2b-sales-kit'), $label, date('Y-m-d', $max_date))
                );
            }
        }
        
        return true;
    }
}
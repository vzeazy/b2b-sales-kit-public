<?php
/**
 * Checkout Fields Validation System
 *
 * Comprehensive validation framework for checkout fields with support
 * for built-in validation rules, custom patterns, and extensible validation.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/CheckoutFields/Frontend
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\CheckoutFields\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Checkout fields validator class.
 */
class B2BSK_Checkout_Fields_Validator {

    /**
     * Built-in validation patterns.
     *
     * @var array
     */
    private $validation_patterns = array(
        'email'       => '/^[^\s@]+@[^\s@]+\.[^\s@]+$/',
        'phone'       => '/^[\+]?[1-9][\d]{0,15}$/',
        'url'         => '/^https?:\/\/(?:[-\w.])+(?:[:\d]+)?(?:\/(?:[\w\/_.])*(?:\?(?:[\w&=%.])*)?(?:\#(?:[\w.])*)?)?$/',
        'postal_code' => '/^[A-Z0-9\s\-]{3,10}$/i',
        'credit_card' => '/^(?:4[0-9]{12}(?:[0-9]{3})?|5[1-5][0-9]{14}|3[47][0-9]{13}|3[0-9]{13}|6(?:011|5[0-9]{2})[0-9]{12})$/',
        'ip_address'  => '/^(?:(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.){3}(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)$/',
        'alphanumeric' => '/^[a-zA-Z0-9]+$/',
        'alpha_only'  => '/^[a-zA-Z\s]+$/',
        'numeric_only' => '/^[0-9]+$/',
    );

    /**
     * Field type specific validators.
     *
     * @var array
     */
    private $field_validators = array();

    /**
     * Constructor.
     */
    public function __construct() {
        $this->init_field_validators();
        $this->register_hooks();
    }

    /**
     * Initialize field-specific validators.
     */
    private function init_field_validators() {
        $this->field_validators = array(
            'text'           => array( $this, 'validate_text_field' ),
            'textarea'       => array( $this, 'validate_textarea_field' ),
            'number'         => array( $this, 'validate_number_field' ),
            'email'          => array( $this, 'validate_email_field' ),
            'tel'            => array( $this, 'validate_phone_field' ),
            'url'            => array( $this, 'validate_url_field' ),
            'date'           => array( $this, 'validate_date_field' ),
            'time'           => array( $this, 'validate_time_field' ),
            'datetime-local' => array( $this, 'validate_datetime_field' ),
            'select'         => array( $this, 'validate_choice_field' ),
            'radio'          => array( $this, 'validate_choice_field' ),
            'checkboxes'     => array( $this, 'validate_checkboxes_field' ),
            'file'           => array( $this, 'validate_file_field' ),
            'country'        => array( $this, 'validate_country_field' ),
            'state'          => array( $this, 'validate_state_field' ),
            'password'       => array( $this, 'validate_password_field' ),
        );

        // Allow filtering of validators
        $this->field_validators = apply_filters( 'b2bsk_checkout_field_validators', $this->field_validators );
    }

    /**
     * Register validation hooks.
     */
    private function register_hooks() {
        // Allow custom validation patterns
        add_filter( 'b2bsk_validation_patterns', array( $this, 'add_custom_patterns' ) );
        
        // Validation error formatting
        add_filter( 'b2bsk_validation_error_message', array( $this, 'format_validation_error' ), 10, 3 );
    }

    /**
     * Validate a field based on its configuration.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value to validate.
     * @param array  $context     Additional validation context.
     * @return true|WP_Error True if valid, WP_Error if invalid.
     */
    public function validate_field( $field, $field_value, $context = array() ) {
        // Get field configuration
        $field_type = get_post_meta( $field->ID, '_b2bsk_field_type', true );
        $field_required = get_post_meta( $field->ID, '_b2bsk_field_required', true );
        $field_label = get_post_meta( $field->ID, '_b2bsk_field_label', true ) ?: $field->post_title;

        // Check if field is required and empty
        if ( 'yes' === $field_required && $this->is_empty_value( $field_value, $field_type ) ) {
            return new \WP_Error(
                'field_required',
                sprintf( __( '%s is required.', 'b2b-sales-kit' ), $field_label )
            );
        }

        // Skip validation if field is empty and not required
        if ( $this->is_empty_value( $field_value, $field_type ) ) {
            return true;
        }

        // Run field-type specific validation
        if ( isset( $this->field_validators[ $field_type ] ) ) {
            $validator = $this->field_validators[ $field_type ];
            $result = call_user_func( $validator, $field, $field_value, $context );
            
            if ( is_wp_error( $result ) ) {
                return $result;
            }
        }

        // Run custom validation rules
        $validation_result = $this->validate_custom_rules( $field, $field_value );
        if ( is_wp_error( $validation_result ) ) {
            return $validation_result;
        }

        // Run length validation
        $length_result = $this->validate_length_constraints( $field, $field_value );
        if ( is_wp_error( $length_result ) ) {
            return $length_result;
        }

        // Run value range validation
        $range_result = $this->validate_value_range( $field, $field_value );
        if ( is_wp_error( $range_result ) ) {
            return $range_result;
        }

        // Allow custom validation via hooks
        $custom_result = apply_filters( 'b2bsk_validate_checkout_field', true, $field, $field_value, $context );
        if ( is_wp_error( $custom_result ) ) {
            return $custom_result;
        }

        return true;
    }

    /**
     * Check if value is considered empty for validation purposes.
     *
     * @param mixed  $value      Field value.
     * @param string $field_type Field type.
     * @return bool True if empty.
     */
    private function is_empty_value( $value, $field_type ) {
        if ( is_array( $value ) ) {
            return empty( array_filter( $value ) );
        }

        if ( 'checkboxes' === $field_type ) {
            return empty( $value ) || ( is_array( $value ) && empty( array_filter( $value ) ) );
        }

        return empty( trim( (string) $value ) );
    }

    /**
     * Validate text field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_text_field( $field, $field_value, $context = array() ) {
        $value = trim( (string) $field_value );

        // Basic sanitization check
        if ( $value !== sanitize_text_field( $value ) ) {
            return new \WP_Error(
                'invalid_characters',
                __( 'Field contains invalid characters.', 'b2b-sales-kit' )
            );
        }

        return true;
    }

    /**
     * Validate textarea field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_textarea_field( $field, $field_value, $context = array() ) {
        $value = trim( (string) $field_value );

        // Check for potentially harmful content
        $disallowed_tags = array( 'script', 'iframe', 'object', 'embed', 'form' );
        
        foreach ( $disallowed_tags as $tag ) {
            if ( stripos( $value, "<$tag" ) !== false ) {
                return new \WP_Error(
                    'disallowed_content',
                    __( 'Field contains disallowed HTML tags.', 'b2b-sales-kit' )
                );
            }
        }

        return true;
    }

    /**
     * Validate number field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_number_field( $field, $field_value, $context = array() ) {
        if ( ! is_numeric( $field_value ) ) {
            return new \WP_Error(
                'not_numeric',
                __( 'Field must be a valid number.', 'b2b-sales-kit' )
            );
        }

        $number = floatval( $field_value );

        // Check for negative numbers if not allowed
        $allow_negative = get_post_meta( $field->ID, '_b2bsk_field_allow_negative', true );
        if ( 'yes' !== $allow_negative && $number < 0 ) {
            return new \WP_Error(
                'negative_not_allowed',
                __( 'Negative numbers are not allowed.', 'b2b-sales-kit' )
            );
        }

        // Check decimal places
        $decimal_places = get_post_meta( $field->ID, '_b2bsk_field_decimal_places', true );
        if ( $decimal_places !== '' && is_numeric( $decimal_places ) ) {
            $decimal_places = intval( $decimal_places );
            $current_decimals = strlen( substr( strrchr( (string) $field_value, '.' ), 1 ) );
            
            if ( $current_decimals > $decimal_places ) {
                return new \WP_Error(
                    'too_many_decimals',
                    sprintf( __( 'Maximum %d decimal places allowed.', 'b2b-sales-kit' ), $decimal_places )
                );
            }
        }

        return true;
    }

    /**
     * Validate email field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_email_field( $field, $field_value, $context = array() ) {
        $email = sanitize_email( $field_value );

        if ( ! is_email( $email ) ) {
            return new \WP_Error(
                'invalid_email',
                __( 'Please enter a valid email address.', 'b2b-sales-kit' )
            );
        }

        // Check for disposable email domains if configured
        $block_disposable = get_post_meta( $field->ID, '_b2bsk_field_block_disposable_email', true );
        if ( 'yes' === $block_disposable && $this->is_disposable_email( $email ) ) {
            return new \WP_Error(
                'disposable_email',
                __( 'Disposable email addresses are not allowed.', 'b2b-sales-kit' )
            );
        }

        return true;
    }

    /**
     * Validate phone field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_phone_field( $field, $field_value, $context = array() ) {
        // Clean phone number
        $phone = preg_replace( '/[^\d+\-\(\)\s]/', '', $field_value );

        // Check minimum length
        $digits_only = preg_replace( '/[^\d]/', '', $phone );
        if ( strlen( $digits_only ) < 7 ) {
            return new \WP_Error(
                'phone_too_short',
                __( 'Phone number is too short.', 'b2b-sales-kit' )
            );
        }

        // Validate format
        if ( ! preg_match( $this->validation_patterns['phone'], $digits_only ) ) {
            return new \WP_Error(
                'invalid_phone',
                __( 'Please enter a valid phone number.', 'b2b-sales-kit' )
            );
        }

        return true;
    }

    /**
     * Validate URL field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_url_field( $field, $field_value, $context = array() ) {
        $url = esc_url_raw( $field_value );

        if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
            return new \WP_Error(
                'invalid_url',
                __( 'Please enter a valid URL.', 'b2b-sales-kit' )
            );
        }

        // Check protocol restrictions
        $allowed_protocols = get_post_meta( $field->ID, '_b2bsk_field_allowed_protocols', true );
        if ( $allowed_protocols ) {
            $protocols = is_array( $allowed_protocols ) ? $allowed_protocols : explode( ',', $allowed_protocols );
            $url_protocol = parse_url( $url, PHP_URL_SCHEME );
            
            if ( ! in_array( $url_protocol, $protocols, true ) ) {
                return new \WP_Error(
                    'invalid_protocol',
                    sprintf( __( 'Only %s protocols are allowed.', 'b2b-sales-kit' ), implode( ', ', $protocols ) )
                );
            }
        }

        return true;
    }

    /**
     * Validate date field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_date_field( $field, $field_value, $context = array() ) {
        $date = \DateTime::createFromFormat( 'Y-m-d', $field_value );
        
        if ( ! $date || $date->format( 'Y-m-d' ) !== $field_value ) {
            return new \WP_Error(
                'invalid_date',
                __( 'Please enter a valid date in YYYY-MM-DD format.', 'b2b-sales-kit' )
            );
        }

        // Check date range
        $min_date = get_post_meta( $field->ID, '_b2bsk_field_min_date', true );
        $max_date = get_post_meta( $field->ID, '_b2bsk_field_max_date', true );

        if ( $min_date && $date < \DateTime::createFromFormat( 'Y-m-d', $min_date ) ) {
            return new \WP_Error(
                'date_too_early',
                sprintf( __( 'Date must be after %s.', 'b2b-sales-kit' ), $min_date )
            );
        }

        if ( $max_date && $date > \DateTime::createFromFormat( 'Y-m-d', $max_date ) ) {
            return new \WP_Error(
                'date_too_late',
                sprintf( __( 'Date must be before %s.', 'b2b-sales-kit' ), $max_date )
            );
        }

        return true;
    }

    /**
     * Validate time field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_time_field( $field, $field_value, $context = array() ) {
        if ( ! preg_match( '/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $field_value ) ) {
            return new \WP_Error(
                'invalid_time',
                __( 'Please enter a valid time in HH:MM format.', 'b2b-sales-kit' )
            );
        }

        return true;
    }

    /**
     * Validate datetime field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_datetime_field( $field, $field_value, $context = array() ) {
        $datetime = \DateTime::createFromFormat( 'Y-m-d\TH:i', $field_value );
        
        if ( ! $datetime ) {
            return new \WP_Error(
                'invalid_datetime',
                __( 'Please enter a valid date and time.', 'b2b-sales-kit' )
            );
        }

        return true;
    }

    /**
     * Validate choice field (select, radio).
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_choice_field( $field, $field_value, $context = array() ) {
        $choices = get_post_meta( $field->ID, '_b2bsk_field_choices', true );
        $choices = is_array( $choices ) ? $choices : json_decode( $choices, true );

        if ( ! is_array( $choices ) || empty( $choices ) ) {
            return true; // No choices to validate against
        }

        if ( ! in_array( $field_value, $choices, true ) ) {
            return new \WP_Error(
                'invalid_choice',
                __( 'Please select a valid option.', 'b2b-sales-kit' )
            );
        }

        return true;
    }

    /**
     * Validate checkboxes field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_checkboxes_field( $field, $field_value, $context = array() ) {
        if ( ! is_array( $field_value ) ) {
            $field_value = array( $field_value );
        }

        $choices = get_post_meta( $field->ID, '_b2bsk_field_choices', true );
        $choices = is_array( $choices ) ? $choices : json_decode( $choices, true );

        if ( ! is_array( $choices ) || empty( $choices ) ) {
            return true; // No choices to validate against
        }

        // Check if all selected values are valid choices
        foreach ( $field_value as $value ) {
            if ( ! in_array( $value, $choices, true ) ) {
                return new \WP_Error(
                    'invalid_checkbox_choice',
                    __( 'One or more selected options are invalid.', 'b2b-sales-kit' )
                );
            }
        }

        // Check minimum selections
        $min_selections = get_post_meta( $field->ID, '_b2bsk_field_min_selections', true );
        if ( $min_selections && count( $field_value ) < intval( $min_selections ) ) {
            return new \WP_Error(
                'too_few_selections',
                sprintf( __( 'Please select at least %d options.', 'b2b-sales-kit' ), $min_selections )
            );
        }

        // Check maximum selections
        $max_selections = get_post_meta( $field->ID, '_b2bsk_field_max_selections', true );
        if ( $max_selections && count( $field_value ) > intval( $max_selections ) ) {
            return new \WP_Error(
                'too_many_selections',
                sprintf( __( 'Please select no more than %d options.', 'b2b-sales-kit' ), $max_selections )
            );
        }

        return true;
    }

    /**
     * Validate file field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_file_field( $field, $field_value, $context = array() ) {
        // File validation is primarily handled by the security class
        // This is just a placeholder for any additional business logic

        if ( empty( $field_value ) ) {
            return true; // Empty file fields are validated by required check
        }

        // Check if it's a valid file token (already uploaded)
        if ( is_string( $field_value ) && strlen( $field_value ) === 64 ) {
            // Validate token format
            if ( ! ctype_alnum( $field_value ) ) {
                return new \WP_Error(
                    'invalid_file_token',
                    __( 'Invalid file token.', 'b2b-sales-kit' )
                );
            }
        }

        return true;
    }

    /**
     * Validate country field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_country_field( $field, $field_value, $context = array() ) {
        $countries = WC()->countries->get_countries();

        if ( ! array_key_exists( $field_value, $countries ) ) {
            return new \WP_Error(
                'invalid_country',
                __( 'Please select a valid country.', 'b2b-sales-kit' )
            );
        }

        return true;
    }

    /**
     * Validate state field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_state_field( $field, $field_value, $context = array() ) {
        // Get country from context or assume current
        $country = $context['country'] ?? WC()->customer->get_billing_country();

        if ( $country ) {
            $states = WC()->countries->get_states( $country );
            
            if ( ! empty( $states ) && ! array_key_exists( $field_value, $states ) ) {
                return new \WP_Error(
                    'invalid_state',
                    __( 'Please select a valid state/province.', 'b2b-sales-kit' )
                );
            }
        }

        return true;
    }

    /**
     * Validate password field.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @param array  $context     Validation context.
     * @return true|WP_Error Validation result.
     */
    public function validate_password_field( $field, $field_value, $context = array() ) {
        $password = (string) $field_value;

        // Check minimum strength requirements
        $min_strength = get_post_meta( $field->ID, '_b2bsk_field_password_strength', true ) ?: 'medium';

        switch ( $min_strength ) {
            case 'weak':
                if ( strlen( $password ) < 6 ) {
                    return new \WP_Error(
                        'password_too_weak',
                        __( 'Password must be at least 6 characters long.', 'b2b-sales-kit' )
                    );
                }
                break;

            case 'medium':
                if ( strlen( $password ) < 8 || ! preg_match( '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/', $password ) ) {
                    return new \WP_Error(
                        'password_too_weak',
                        __( 'Password must be at least 8 characters and contain uppercase, lowercase, and numeric characters.', 'b2b-sales-kit' )
                    );
                }
                break;

            case 'strong':
                if ( strlen( $password ) < 12 || ! preg_match( '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_])/', $password ) ) {
                    return new \WP_Error(
                        'password_too_weak',
                        __( 'Password must be at least 12 characters and contain uppercase, lowercase, numeric, and special characters.', 'b2b-sales-kit' )
                    );
                }
                break;
        }

        return true;
    }

    /**
     * Validate custom validation rules.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @return true|WP_Error Validation result.
     */
    private function validate_custom_rules( $field, $field_value ) {
        $validation_rules = get_post_meta( $field->ID, '_b2bsk_field_validation_rules', true );
        
        if ( empty( $validation_rules ) ) {
            return true;
        }

        $rules = is_array( $validation_rules ) ? $validation_rules : json_decode( $validation_rules, true );

        if ( ! is_array( $rules ) ) {
            return true;
        }

        foreach ( $rules as $rule ) {
            $rule_type = $rule['type'] ?? '';
            $rule_value = $rule['value'] ?? '';
            $error_message = $rule['message'] ?? '';

            switch ( $rule_type ) {
                case 'regex':
                    if ( ! empty( $rule_value ) && ! preg_match( $rule_value, $field_value ) ) {
                        return new \WP_Error(
                            'custom_regex_failed',
                            $error_message ?: __( 'Field format is invalid.', 'b2b-sales-kit' )
                        );
                    }
                    break;

                case 'contains':
                    if ( ! empty( $rule_value ) && strpos( $field_value, $rule_value ) === false ) {
                        return new \WP_Error(
                            'custom_contains_failed',
                            $error_message ?: sprintf( __( 'Field must contain "%s".', 'b2b-sales-kit' ), $rule_value )
                        );
                    }
                    break;

                case 'not_contains':
                    if ( ! empty( $rule_value ) && strpos( $field_value, $rule_value ) !== false ) {
                        return new \WP_Error(
                            'custom_not_contains_failed',
                            $error_message ?: sprintf( __( 'Field must not contain "%s".', 'b2b-sales-kit' ), $rule_value )
                        );
                    }
                    break;

                case 'starts_with':
                    if ( ! empty( $rule_value ) && strpos( $field_value, $rule_value ) !== 0 ) {
                        return new \WP_Error(
                            'custom_starts_with_failed',
                            $error_message ?: sprintf( __( 'Field must start with "%s".', 'b2b-sales-kit' ), $rule_value )
                        );
                    }
                    break;

                case 'ends_with':
                    $rule_length = strlen( $rule_value );
                    if ( ! empty( $rule_value ) && substr( $field_value, -$rule_length ) !== $rule_value ) {
                        return new \WP_Error(
                            'custom_ends_with_failed',
                            $error_message ?: sprintf( __( 'Field must end with "%s".', 'b2b-sales-kit' ), $rule_value )
                        );
                    }
                    break;
            }
        }

        return true;
    }

    /**
     * Validate length constraints.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @return true|WP_Error Validation result.
     */
    private function validate_length_constraints( $field, $field_value ) {
        $value_length = strlen( (string) $field_value );

        $min_length = get_post_meta( $field->ID, '_b2bsk_field_min_length', true );
        $max_length = get_post_meta( $field->ID, '_b2bsk_field_max_length', true );

        if ( $min_length && $value_length < intval( $min_length ) ) {
            return new \WP_Error(
                'min_length_failed',
                sprintf( __( 'Field must be at least %d characters long.', 'b2b-sales-kit' ), $min_length )
            );
        }

        if ( $max_length && $value_length > intval( $max_length ) ) {
            return new \WP_Error(
                'max_length_failed',
                sprintf( __( 'Field must be no more than %d characters long.', 'b2b-sales-kit' ), $max_length )
            );
        }

        return true;
    }

    /**
     * Validate value range constraints.
     *
     * @param object $field       Field configuration.
     * @param mixed  $field_value Field value.
     * @return true|WP_Error Validation result.
     */
    private function validate_value_range( $field, $field_value ) {
        if ( ! is_numeric( $field_value ) ) {
            return true; // Range validation only applies to numeric values
        }

        $numeric_value = floatval( $field_value );
        
        $min_value = get_post_meta( $field->ID, '_b2bsk_field_min_value', true );
        $max_value = get_post_meta( $field->ID, '_b2bsk_field_max_value', true );

        if ( $min_value !== '' && $numeric_value < floatval( $min_value ) ) {
            return new \WP_Error(
                'min_value_failed',
                sprintf( __( 'Value must be at least %s.', 'b2b-sales-kit' ), $min_value )
            );
        }

        if ( $max_value !== '' && $numeric_value > floatval( $max_value ) ) {
            return new \WP_Error(
                'max_value_failed',
                sprintf( __( 'Value must be no more than %s.', 'b2b-sales-kit' ), $max_value )
            );
        }

        return true;
    }

    /**
     * Check if email is from a disposable email service.
     *
     * @param string $email Email address.
     * @return bool True if disposable.
     */
    private function is_disposable_email( $email ) {
        $domain = substr( strrchr( $email, '@' ), 1 );
        
        // Common disposable email domains
        $disposable_domains = array(
            '10minutemail.com', 'guerrillamail.com', 'mailinator.com', 
            'tempmail.org', 'temp-mail.org', 'throwaway.email',
            'getnada.com', 'maildrop.cc', 'yopmail.com'
        );

        // Allow filtering of disposable domains
        $disposable_domains = apply_filters( 'b2bsk_disposable_email_domains', $disposable_domains );

        return in_array( strtolower( $domain ), array_map( 'strtolower', $disposable_domains ), true );
    }

    /**
     * Add custom validation patterns.
     *
     * @param array $patterns Current patterns.
     * @return array Modified patterns.
     */
    public function add_custom_patterns( $patterns ) {
        return array_merge( $this->validation_patterns, $patterns );
    }

    /**
     * Format validation error message.
     *
     * @param string $message Error message.
     * @param string $field_label Field label.
     * @param string $error_code Error code.
     * @return string Formatted message.
     */
    public function format_validation_error( $message, $field_label, $error_code ) {
        // Customize error message format
        return sprintf( '<strong>%s:</strong> %s', $field_label, $message );
    }

    /**
     * Batch validate multiple fields.
     *
     * @param array $fields Array of field configurations.
     * @param array $values Field values keyed by field ID.
     * @param array $context Validation context.
     * @return array Array of validation results.
     */
    public function batch_validate( $fields, $values, $context = array() ) {
        $results = array();

        foreach ( $fields as $field ) {
            $field_key = 'b2bsk_field_' . $field->ID;
            $field_value = $values[ $field_key ] ?? '';

            $results[ $field->ID ] = $this->validate_field( $field, $field_value, $context );
        }

        return $results;
    }

    /**
     * Get validation errors from batch results.
     *
     * @param array $results Batch validation results.
     * @return array Array of WP_Error objects.
     */
    public function get_validation_errors( $results ) {
        $errors = array();

        foreach ( $results as $field_id => $result ) {
            if ( is_wp_error( $result ) ) {
                $errors[ $field_id ] = $result;
            }
        }

        return $errors;
    }

    /**
     * Check if batch validation passed.
     *
     * @param array $results Batch validation results.
     * @return bool True if all validations passed.
     */
    public function batch_validation_passed( $results ) {
        foreach ( $results as $result ) {
            if ( is_wp_error( $result ) ) {
                return false;
            }
        }

        return true;
    }
}
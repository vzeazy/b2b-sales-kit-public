/**
 * B2C Registration JavaScript
 * Handles dynamic functionality for B2C custom fields in registration forms
 */

(function($) {
    'use strict';

    /**
     * B2C Registration Handler
     */
    var B2CSKRegistration = {
        
        /**
         * Initialize the B2C registration functionality
         */
        init: function() {
            this.bindEvents();
            this.validateFields();
            this.setupConditionalFields();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            var self = this;

            // Form validation on submit
            $('form.woocommerce-form-register, form#registerform').on('submit', function(e) {
                if (!self.validateAllFields()) {
                    e.preventDefault();
                    return false;
                }
            });

            // Real-time validation
            $('.b2bsk-b2c-custom-fields input, .b2bsk-b2c-custom-fields select, .b2bsk-b2c-custom-fields textarea').on('blur change', function() {
                self.validateField($(this));
            });

            // Phone number formatting
            $('.b2bsk-b2c-custom-fields input[type="tel"]').on('input', function() {
                self.formatPhoneNumber($(this));
            });

            // Number field constraints
            $('.b2bsk-b2c-custom-fields input[type="number"]').on('input', function() {
                self.validateNumberField($(this));
            });

            // URL field validation
            $('.b2bsk-b2c-custom-fields input[type="url"]').on('blur', function() {
                self.validateUrlField($(this));
            });

            // Checkbox groups - handle required validation
            $('.b2bsk-b2c-custom-fields input[type="checkbox"][required]').on('change', function() {
                self.validateCheckboxField($(this));
            });

            // Radio groups - handle required validation
            $('.b2bsk-b2c-custom-fields input[type="radio"][required]').on('change', function() {
                self.validateRadioGroup($(this));
            });
        },

        /**
         * Validate all B2C fields
         */
        validateAllFields: function() {
            var isValid = true;
            var self = this;

            $('.b2bsk-b2c-custom-fields input, .b2bsk-b2c-custom-fields select, .b2bsk-b2c-custom-fields textarea').each(function() {
                if (!self.validateField($(this))) {
                    isValid = false;
                }
            });

            return isValid;
        },

        /**
         * Validate individual field
         */
        validateField: function($field) {
            var fieldType = $field.attr('type') || $field.prop('tagName').toLowerCase();
            var value = $field.val();
            var isRequired = $field.prop('required');
            var isValid = true;
            var errorMessage = '';

            // Clear previous errors
            this.clearFieldError($field);

            // Required field validation
            if (isRequired && (!value || value.trim() === '')) {
                isValid = false;
                errorMessage = b2bsk_b2c_vars.strings.required || 'This field is required.';
            }

            // Type-specific validation
            if (isValid && value) {
                switch (fieldType) {
                    case 'email':
                        if (!this.isValidEmail(value)) {
                            isValid = false;
                            errorMessage = b2bsk_b2c_vars.strings.invalid_email || 'Please enter a valid email address.';
                        }
                        break;

                    case 'url':
                        if (!this.isValidUrl(value)) {
                            isValid = false;
                            errorMessage = b2bsk_b2c_vars.strings.invalid_url || 'Please enter a valid URL.';
                        }
                        break;

                    case 'tel':
                        if (!this.isValidPhone(value)) {
                            isValid = false;
                            errorMessage = b2bsk_b2c_vars.strings.invalid_phone || 'Please enter a valid phone number.';
                        }
                        break;

                    case 'number':
                        if (!this.isValidNumber(value)) {
                            isValid = false;
                            errorMessage = b2bsk_b2c_vars.strings.invalid_number || 'Please enter a valid number.';
                        }
                        break;
                }
            }

            // Show error if validation failed
            if (!isValid) {
                this.showFieldError($field, errorMessage);
            }

            return isValid;
        },

        /**
         * Validate checkbox field
         */
        validateCheckboxField: function($checkbox) {
            if ($checkbox.prop('required') && !$checkbox.is(':checked')) {
                this.showFieldError($checkbox, b2bsk_b2c_vars.strings.required || 'This field is required.');
                return false;
            }
            
            this.clearFieldError($checkbox);
            return true;
        },

        /**
         * Validate radio group
         */
        validateRadioGroup: function($radio) {
            var name = $radio.attr('name');
            var $radioGroup = $('input[type="radio"][name="' + name + '"]');
            var isChecked = $radioGroup.is(':checked');

            if ($radio.prop('required') && !isChecked) {
                this.showFieldError($radio, b2bsk_b2c_vars.strings.required || 'Please select an option.');
                return false;
            }

            // Clear errors for all radios in group
            $radioGroup.each(function() {
                $(this).closest('.form-row').removeClass('woocommerce-invalid');
            });
            
            return true;
        },

        /**
         * Validate number field constraints
         */
        validateNumberField: function($field) {
            var value = parseFloat($field.val());
            var min = parseFloat($field.attr('min'));
            var max = parseFloat($field.attr('max'));
            var step = parseFloat($field.attr('step'));

            if (!isNaN(value)) {
                // Min value check
                if (!isNaN(min) && value < min) {
                    $field.val(min);
                }

                // Max value check
                if (!isNaN(max) && value > max) {
                    $field.val(max);
                }

                // Step validation
                if (!isNaN(step) && step > 0) {
                    var remainder = (value - (min || 0)) % step;
                    if (Math.abs(remainder) > 0.001) {
                        var adjusted = Math.round((value - (min || 0)) / step) * step + (min || 0);
                        $field.val(adjusted.toFixed(2));
                    }
                }
            }
        },

        /**
         * Validate URL field
         */
        validateUrlField: function($field) {
            var value = $field.val();
            
            if (value && !value.match(/^https?:\/\//)) {
                // Auto-add http:// if missing
                $field.val('http://' + value);
            }
        },

        /**
         * Format phone number input
         */
        formatPhoneNumber: function($field) {
            var value = $field.val().replace(/\D/g, ''); // Remove all non-digits
            var formatted = '';

            if (value.length > 0) {
                if (value.length <= 3) {
                    formatted = value;
                } else if (value.length <= 6) {
                    formatted = value.slice(0, 3) + '-' + value.slice(3);
                } else if (value.length <= 10) {
                    formatted = value.slice(0, 3) + '-' + value.slice(3, 6) + '-' + value.slice(6);
                } else {
                    // For international numbers, just group digits
                    formatted = value.slice(0, 3) + '-' + value.slice(3, 6) + '-' + value.slice(6, 10);
                    if (value.length > 10) {
                        formatted += ' ext. ' + value.slice(10);
                    }
                }
            }

            $field.val(formatted);
        },

        /**
         * Setup conditional field logic
         */
        setupConditionalFields: function() {
            // This can be extended to support conditional field display
            // based on other field values
        },

        /**
         * Show field error
         */
        showFieldError: function($field, message) {
            var $formRow = $field.closest('.form-row, p');
            
            $formRow.addClass('woocommerce-invalid');
            
            // Remove existing error message
            $formRow.find('.woocommerce-error').remove();
            
            // Add new error message
            $formRow.append('<div class="woocommerce-error">' + message + '</div>');
        },

        /**
         * Clear field error
         */
        clearFieldError: function($field) {
            var $formRow = $field.closest('.form-row, p');
            
            $formRow.removeClass('woocommerce-invalid');
            $formRow.find('.woocommerce-error').remove();
        },

        /**
         * Email validation
         */
        isValidEmail: function(email) {
            var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return emailRegex.test(email);
        },

        /**
         * URL validation
         */
        isValidUrl: function(url) {
            try {
                new URL(url);
                return true;
            } catch (e) {
                return false;
            }
        },

        /**
         * Phone validation
         */
        isValidPhone: function(phone) {
            // Remove all non-digits and check if we have at least 10 digits
            var digitsOnly = phone.replace(/\D/g, '');
            return digitsOnly.length >= 10;
        },

        /**
         * Number validation
         */
        isValidNumber: function(value) {
            return !isNaN(parseFloat(value)) && isFinite(value);
        },

        /**
         * Setup field validation indicators
         */
        validateFields: function() {
            // Add visual indicators for required fields
            $('.b2bsk-b2c-custom-fields input[required], .b2bsk-b2c-custom-fields select[required], .b2bsk-b2c-custom-fields textarea[required]').each(function() {
                var $field = $(this);
                var $label = $field.closest('.form-row, p').find('label');
                
                if ($label.find('.required').length === 0) {
                    $label.append(' <span class="required">*</span>');
                }
            });
        },

        /**
         * Load B2C fields dynamically (for AJAX scenarios)
         */
        loadB2CFields: function(callback) {
            var self = this;

            $.ajax({
                url: b2bsk_b2c_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_load_b2c_fields',
                    nonce: b2bsk_b2c_vars.nonce
                },
                beforeSend: function() {
                    $('.b2bsk-b2c-custom-fields').addClass('b2bsk-b2c-loading');
                },
                success: function(response) {
                    if (response.success && response.data.fields) {
                        if (callback && typeof callback === 'function') {
                            callback(response.data.fields);
                        }
                    } else {
                        self.showError(response.data.message || b2bsk_b2c_vars.strings.error);
                    }
                },
                error: function() {
                    self.showError(b2bsk_b2c_vars.strings.error);
                },
                complete: function() {
                    $('.b2bsk-b2c-custom-fields').removeClass('b2bsk-b2c-loading');
                }
            });
        },

        /**
         * Show general error message
         */
        showError: function(message) {
            // Create or update error notice
            var $notice = $('.b2bsk-b2c-error-notice');
            
            if ($notice.length === 0) {
                $notice = $('<div class="woocommerce-error b2bsk-b2c-error-notice"></div>');
                $('.b2bsk-b2c-custom-fields').prepend($notice);
            }
            
            $notice.html(message).show();
            
            // Auto-hide after 5 seconds
            setTimeout(function() {
                $notice.fadeOut();
            }, 5000);
        }
    };

    /**
     * Initialize when document is ready
     */
    $(document).ready(function() {
        // Only initialize if B2C custom fields are present
        if ($('.b2bsk-b2c-custom-fields, .b2bsk-b2c-custom-fields-wp').length > 0) {
            B2CSKRegistration.init();
        }
    });

    // Make B2CSKRegistration globally accessible for extensibility
    window.B2CSKRegistration = B2CSKRegistration;

})(jQuery);
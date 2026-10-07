/**
 * Frontend Address Fields JavaScript
 * 
 * Handles country-state relationships for address fields
 */

(function($) {
    'use strict';

    // Global object
    window.B2BSKAddressFields = {
        countries: {},
        states: {},
        locale: {},

        init: function() {
            // Get WooCommerce data if available
            if (window.b2bsk_address_data) {
                this.countries = window.b2bsk_address_data.countries || {};
                this.states = window.b2bsk_address_data.states || {};
                this.locale = window.b2bsk_address_data.locale || {};
            }

            this.bindEvents();
            this.initAddressFields();
        },

        bindEvents: function() {
            // Country change events
            $(document).on('change', '.b2bsk-address-country select', this.handleCountryChange);
            
            // Form submission validation
            $(document).on('submit', 'form', this.validateAddressFields);
            
            // Dynamic field updates
            $(document).on('focus', '.b2bsk-address-field input, .b2bsk-address-field select', this.handleFieldFocus);
        },

        initAddressFields: function() {
            // Initialize each address section
            $('.b2bsk-address-section').each(function() {
                var $section = $(this);
                var addressType = $section.data('address-type');
                
                B2BSKAddressFields.initAddressSection($section, addressType);
            });
        },

        initAddressSection: function($section, addressType) {
            var $countryField = $section.find('.b2bsk-address-country select');
            
            if ($countryField.length) {
                // Initialize country-state relationship
                this.initCountryStateFields(addressType, $section);
                
                // Trigger initial state update if country is pre-selected
                if ($countryField.val()) {
                    $countryField.trigger('change');
                }
            }
        },

        initCountryStateFields: function(addressType, $section) {
            var $countrySelect = $section.find('.b2bsk-address-country select');
            var $stateField = $section.find('.b2bsk-address-state');
            
            if (!$countrySelect.length || !$stateField.length) {
                return;
            }

            // Store references for easy access
            $countrySelect.data('state-field', $stateField);
            $stateField.data('country-field', $countrySelect);
        },

        handleCountryChange: function(e) {
            var $countrySelect = $(e.target);
            var $stateField = $countrySelect.data('state-field');
            var countryCode = $countrySelect.val();
            
            if (!$stateField || !countryCode) {
                return;
            }

            B2BSKAddressFields.updateStateField($stateField, countryCode);
        },

        updateStateField: function($stateField, countryCode) {
            var states = this.states[countryCode] || {};
            var locale = this.locale[countryCode] || {};
            var stateLabel = locale.state?.label || 'State / County';
            
            // Get current state value
            var currentValue = '';
            if ($stateField.find('select').length) {
                currentValue = $stateField.find('select').val();
            } else {
                currentValue = $stateField.find('input').val();
            }

            if (Object.keys(states).length === 0) {
                // No states - use text input
                this.convertToTextInput($stateField, stateLabel, currentValue);
            } else {
                // Has states - use select dropdown
                this.convertToSelectInput($stateField, states, stateLabel, currentValue);
            }
        },

        convertToTextInput: function($stateField, label, currentValue) {
            var fieldName = this.extractFieldName($stateField);
            var fieldId = this.extractFieldId($stateField);
            
            var $newInput = $('<input>', {
                type: 'text',
                name: fieldName,
                id: fieldId,
                value: currentValue,
                placeholder: label,
                class: 'input-text b2bsk-address-field'
            });

            // Update label
            $stateField.find('label').text(label);
            
            // Replace field
            $stateField.find('input, select').replaceWith($newInput);
        },

        convertToSelectInput: function($stateField, states, label, currentValue) {
            var fieldName = this.extractFieldName($stateField);
            var fieldId = this.extractFieldId($stateField);
            
            var $newSelect = $('<select>', {
                name: fieldName,
                id: fieldId,
                class: 'select b2bsk-address-field'
            });

            // Add default option
            $newSelect.append('<option value="">' + 'Select ' + label + '</option>');

            // Add state options
            $.each(states, function(stateCode, stateName) {
                var $option = $('<option>', {
                    value: stateCode,
                    text: stateName
                });
                
                if (stateCode === currentValue) {
                    $option.prop('selected', true);
                }
                
                $newSelect.append($option);
            });

            // Update label
            $stateField.find('label').text(label);
            
            // Replace field
            $stateField.find('input, select').replaceWith($newSelect);

            // Initialize Select2 if available
            if (typeof $.fn.select2 !== 'undefined') {
                $newSelect.select2({
                    width: '100%'
                });
            }
        },

        extractFieldName: function($field) {
            var $input = $field.find('input, select').first();
            return $input.attr('name') || '';
        },

        extractFieldId: function($field) {
            var $input = $field.find('input, select').first();
            return $input.attr('id') || '';
        },

        validateAddressFields: function(e) {
            var isValid = true;
            var errors = [];

            $('.b2bsk-address-section').each(function() {
                var $section = $(this);
                var sectionErrors = B2BSKAddressFields.validateAddressSection($section);
                
                if (sectionErrors.length > 0) {
                    isValid = false;
                    errors = errors.concat(sectionErrors);
                }
            });

            if (!isValid) {
                B2BSKAddressFields.showValidationErrors(errors);
                e.preventDefault();
                return false;
            }

            return true;
        },

        validateAddressSection: function($section) {
            var errors = [];
            var addressType = $section.data('address-type') || 'address';

            // Check required fields
            $section.find('.b2bsk-address-field[required]').each(function() {
                var $field = $(this);
                var value = $field.val() || '';
                
                if (value.trim() === '') {
                    var label = $field.closest('.woocommerce-input-wrapper')
                                      .prev('label').text().replace('*', '').trim() || 
                               $field.attr('placeholder') || 'Field';
                    
                    errors.push(addressType + ': ' + label + ' is required.');
                }
            });

            return errors;
        },

        showValidationErrors: function(errors) {
            // Remove existing error notices
            $('.b2bsk-address-errors').remove();

            if (errors.length === 0) {
                return;
            }

            var $errorDiv = $('<div class="b2bsk-address-errors woocommerce-error"></div>');
            var $errorList = $('<ul></ul>');

            errors.forEach(function(error) {
                $errorList.append('<li>' + error + '</li>');
            });

            $errorDiv.append($errorList);

            // Insert before first address section or form
            var $target = $('.b2bsk-address-section').first();
            if (!$target.length) {
                $target = $('form').first();
            }

            $errorDiv.insertBefore($target);

            // Scroll to errors
            $('html, body').animate({
                scrollTop: $errorDiv.offset().top - 50
            }, 500);
        },

        handleFieldFocus: function(e) {
            var $field = $(e.target);
            var $section = $field.closest('.b2bsk-address-section');
            
            // Remove any error styling when user focuses on field
            $field.removeClass('error');
            $section.find('.b2bsk-address-errors').fadeOut();
        },

        // Utility methods
        formatAddress: function(addressData) {
            var formatted = [];
            
            if (addressData.first_name || addressData.last_name) {
                formatted.push((addressData.first_name + ' ' + addressData.last_name).trim());
            }
            
            if (addressData.company) {
                formatted.push(addressData.company);
            }
            
            if (addressData.address_1) {
                formatted.push(addressData.address_1);
            }
            
            if (addressData.address_2) {
                formatted.push(addressData.address_2);
            }
            
            var cityStateZip = [];
            if (addressData.city) cityStateZip.push(addressData.city);
            if (addressData.state) cityStateZip.push(addressData.state);
            if (addressData.postcode) cityStateZip.push(addressData.postcode);
            
            if (cityStateZip.length > 0) {
                formatted.push(cityStateZip.join(', '));
            }
            
            if (addressData.country && this.countries[addressData.country]) {
                formatted.push(this.countries[addressData.country]);
            }
            
            return formatted.join('<br>');
        },

        getAddressData: function($section) {
            var addressData = {};
            
            $section.find('.b2bsk-address-field').each(function() {
                var $field = $(this);
                var component = $field.data('field-component');
                
                if (component) {
                    addressData[component] = $field.val() || '';
                }
            });
            
            return addressData;
        }
    };

    // Initialize when DOM is ready
    $(document).ready(function() {
        B2BSKAddressFields.init();
    });

    // Also initialize on AJAX content load
    $(document).on('updated_checkout updated_cart', function() {
        B2BSKAddressFields.init();
    });

})(jQuery);
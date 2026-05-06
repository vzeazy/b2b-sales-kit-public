/**
 * B2B Sales Kit - Frontend Address Tools
 * 
 * Provides copy/paste functionality for address fields on checkout and account pages.
 * 
 * @package B2BSalesKit
 * @since 1.0.0
 */

(function($) {
    'use strict';

    /**
     * Frontend Address Tools functionality
     */
    var AddressTools = {
        
        /**
         * Initialize the address tools
         */
        init: function() {
            this.bindEvents();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            $(document).on('click', '.b2bsk-copy-address', this.copyAddress.bind(this));
            $(document).on('click', '.b2bsk-paste-address', this.pasteAddress.bind(this));
            $(document).on('click', '.b2bsk-cross-copy-address', this.crossCopyAddress.bind(this));
            
            // Handle dynamic content updates (checkout page updates)
            $(document.body).on('updated_checkout', function() {
                AddressTools.refreshEventHandlers();
            });
        },

        /**
         * Refresh event handlers for dynamically updated content
         */
        refreshEventHandlers: function() {
            // Event delegation handles this automatically, but we can add any additional setup here
        },

        /**
         * Copy address data to clipboard
         */
        copyAddress: function(e) {
            e.preventDefault();
            
            var $button = $(e.currentTarget);
            var $container = $button.closest('.b2bsk-address-tools');
            var addressType = $container.data('address-type');
            var format = $button.data('format') || 'formatted';
            
            var addressData = this.extractAddressData(addressType);
            
            if (addressData && Object.keys(addressData).length > 0) {
                var formattedData = this.formatAddressData(addressData, format);
                
                this.copyToClipboard(formattedData)
                    .then(function() {
                        AddressTools.showNotice(b2bsk_address_tools.i18n.copy_success, 'success');
                        AddressTools.setButtonState($button, 'success');
                    })
                    .catch(function() {
                        AddressTools.showNotice(b2bsk_address_tools.i18n.copy_error, 'error');
                        AddressTools.setButtonState($button, 'error');
                    });
            } else {
                this.showNotice(b2bsk_address_tools.i18n.copy_error, 'error');
                this.setButtonState($button, 'error');
            }
        },

        /**
         * Paste address data from clipboard
         */
        pasteAddress: function(e) {
            e.preventDefault();
            
            var $button = $(e.currentTarget);
            var $container = $button.closest('.b2bsk-address-tools');
            var addressType = $container.data('address-type');
            
            // Prompt user for address data
            var addressData = prompt(b2bsk_address_tools.i18n.clipboard_prompt);
            
            if (addressData && addressData.trim()) {
                this.setButtonState($button, 'loading');
                
                // Validate and parse address data via AJAX
                $.ajax({
                    url: b2bsk_address_tools.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'b2bsk_validate_address',
                        nonce: b2bsk_address_tools.nonce,
                        address_data: addressData,
                        format: 'auto'
                    },
                    success: function(response) {
                        if (response.success) {
                            AddressTools.fillAddressFields(addressType, response.data.address);
                            AddressTools.showNotice(b2bsk_address_tools.i18n.paste_success, 'success');
                            AddressTools.setButtonState($button, 'success');
                        } else {
                            AddressTools.showNotice(response.data || b2bsk_address_tools.i18n.paste_error, 'error');
                            AddressTools.setButtonState($button, 'error');
                        }
                    },
                    error: function() {
                        AddressTools.showNotice(b2bsk_address_tools.i18n.paste_error, 'error');
                        AddressTools.setButtonState($button, 'error');
                    }
                });
            }
        },

        /**
         * Copy address from one form to another (billing to shipping, etc.)
         */
        crossCopyAddress: function(e) {
            e.preventDefault();
            
            var $button = $(e.currentTarget);
            var sourceType = $button.data('source');
            var targetType = $button.data('target');
            
            var sourceData = this.extractAddressData(sourceType);
            
            if (sourceData && Object.keys(sourceData).length > 0) {
                this.fillAddressFields(targetType, sourceData);
                this.showNotice(b2bsk_address_tools.i18n.paste_success, 'success');
                this.setButtonState($button, 'success');
            } else {
                this.showNotice(b2bsk_address_tools.i18n.copy_error, 'error');
                this.setButtonState($button, 'error');
            }
        },

        /**
         * Extract address data from form fields
         */
        extractAddressData: function(addressType) {
            var data = {};
            var prefix = addressType + '_';
            
            // Common address fields
            var fields = [
                'first_name', 'last_name', 'company', 'address_1', 'address_2',
                'city', 'state', 'postcode', 'country', 'email', 'phone'
            ];
            
            fields.forEach(function(field) {
                var $field = $('#' + prefix + field + ', input[name="' + prefix + field + '"], select[name="' + prefix + field + '"]');
                if ($field.length && $field.val()) {
                    data[field] = $field.val();
                }
            });
            
            return data;
        },

        /**
         * Fill address fields with data
         */
        fillAddressFields: function(addressType, data) {
            var prefix = addressType + '_';
            
            Object.keys(data).forEach(function(field) {
                if (data[field]) {
                    var $field = $('#' + prefix + field + ', input[name="' + prefix + field + '"], select[name="' + prefix + field + '"]');
                    if ($field.length) {
                        $field.val(data[field]).trigger('change').trigger('blur');
                        
                        // Handle select2 fields if present
                        if ($field.hasClass('select2-hidden-accessible')) {
                            $field.trigger('change.select2');
                        }
                    }
                }
            });
            
            // Trigger checkout update if on checkout page
            if ($('body').hasClass('woocommerce-checkout')) {
                $(document.body).trigger('update_checkout');
            }
        },

        /**
         * Format address data for different output formats
         */
        formatAddressData: function(data, format) {
            switch (format) {
                case 'json':
                    return JSON.stringify(data, null, 2);
                
                case 'csv':
                    var csv = '';
                    Object.keys(data).forEach(function(key) {
                        if (data[key]) {
                            csv += key + ',' + data[key] + '\n';
                        }
                    });
                    return csv;
                
                case 'formatted':
                default:
                    var formatted = '';
                    if (data.first_name || data.last_name) {
                        formatted += (data.first_name + ' ' + data.last_name).trim() + '\n';
                    }
                    if (data.company) {
                        formatted += data.company + '\n';
                    }
                    if (data.address_1) {
                        formatted += data.address_1 + '\n';
                    }
                    if (data.address_2) {
                        formatted += data.address_2 + '\n';
                    }
                    
                    var cityLine = '';
                    if (data.city) cityLine += data.city;
                    if (data.state) cityLine += (cityLine ? ', ' : '') + data.state;
                    if (data.postcode) cityLine += (cityLine ? ' ' : '') + data.postcode;
                    if (cityLine) formatted += cityLine + '\n';
                    
                    if (data.country) {
                        formatted += data.country + '\n';
                    }
                    if (data.phone) {
                        formatted += 'Phone: ' + data.phone + '\n';
                    }
                    if (data.email) {
                        formatted += 'Email: ' + data.email + '\n';
                    }
                    
                    return formatted.trim();
            }
        },

        /**
         * Copy text to clipboard using modern API with fallback
         */
        copyToClipboard: function(text) {
            if (navigator.clipboard && window.isSecureContext) {
                return navigator.clipboard.writeText(text);
            } else {
                // Fallback for older browsers
                return new Promise(function(resolve, reject) {
                    var textArea = document.createElement('textarea');
                    textArea.value = text;
                    textArea.style.position = 'fixed';
                    textArea.style.left = '-999999px';
                    textArea.style.top = '-999999px';
                    document.body.appendChild(textArea);
                    textArea.focus();
                    textArea.select();
                    
                    try {
                        document.execCommand('copy');
                        textArea.remove();
                        resolve();
                    } catch (error) {
                        textArea.remove();
                        reject(error);
                    }
                });
            }
        },

        /**
         * Set button visual state
         */
        setButtonState: function($button, state) {
            $button.removeClass('loading success error');
            
            if (state) {
                $button.addClass(state);
                
                // Clear state after 2 seconds
                setTimeout(function() {
                    $button.removeClass('loading success error');
                }, 2000);
            }
        },

        /**
         * Show notification to user
         */
        showNotice: function(message, type) {
            type = type || 'info';
            
            // Remove existing notices
            $('.b2bsk-address-notice').remove();
            
            // Create notice element
            var $notice = $('<div class="woocommerce-message b2bsk-address-notice b2bsk-notice-' + type + '">' + message + '</div>');
            
            // Insert notice
            var $target = $('.woocommerce-checkout, .woocommerce-account, .woocommerce').first();
            if ($target.length) {
                $target.prepend($notice);
            } else {
                $('body').prepend($notice);
            }
            
            // Auto-dismiss after 4 seconds
            setTimeout(function() {
                $notice.fadeOut(function() {
                    $notice.remove();
                });
            }, 4000);
            
            // Scroll to notice if not visible
            if ($notice.offset().top < $(window).scrollTop()) {
                $('html, body').animate({
                    scrollTop: $notice.offset().top - 20
                }, 300);
            }
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        AddressTools.init();
    });

})(jQuery);
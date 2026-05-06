/**
 * B2B Sales Kit - Admin Address Tools
 * 
 * Provides copy/paste functionality for address fields in admin order pages.
 * 
 * @package B2BSalesKit
 * @since 1.0.0
 */

(function($) {
    'use strict';

    /**
     * Admin Address Tools functionality
     */
    var AdminAddressTools = {
        
        /**
         * Initialize the admin address tools
         */
        init: function() {
            this.bindEvents();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            $(document).on('click', '.b2bsk-admin-copy-address', this.copyAddress.bind(this));
            $(document).on('click', '.b2bsk-admin-paste-address', this.pasteAddress.bind(this));
        },

        /**
         * Copy address data to clipboard
         */
        copyAddress: function(e) {
            e.preventDefault();
            
            var $button = $(e.currentTarget);
            var $container = $button.closest('.b2bsk-admin-address-tools');
            var addressType = $container.data('address-type');
            var orderId = $container.data('order-id');
            
            var addressData = this.extractAddressData(addressType);
            
            if (addressData && Object.keys(addressData).length > 0) {
                this.copyToClipboard(JSON.stringify(addressData, null, 2))
                    .then(function() {
                        AdminAddressTools.showNotice(b2bsk_admin_address_tools.i18n.copy_success, 'success');
                    })
                    .catch(function() {
                        AdminAddressTools.showNotice(b2bsk_admin_address_tools.i18n.error, 'error');
                    });
            } else {
                this.showNotice(b2bsk_admin_address_tools.i18n.error, 'error');
            }
        },

        /**
         * Paste address data from clipboard
         */
        pasteAddress: function(e) {
            e.preventDefault();
            
            var $button = $(e.currentTarget);
            var $container = $button.closest('.b2bsk-admin-address-tools');
            var addressType = $container.data('address-type');
            
            // Prompt user for address data
            var addressData = prompt(b2bsk_admin_address_tools.i18n.clipboard_prompt || 'Paste address data:');
            
            if (addressData) {
                // Add visual feedback to paste button
                $button.addClass('triggering-edit');
                
                // Auto-trigger edit mode before pasting
                this.triggerAddressEdit(addressType);
                
                // Small delay to allow edit mode to activate
                setTimeout(function() {
                    $button.removeClass('triggering-edit');
                    try {
                        var parsedData = JSON.parse(addressData);
                        AdminAddressTools.fillAddressFields(addressType, parsedData);
                        AdminAddressTools.showNotice(b2bsk_admin_address_tools.i18n.paste_success, 'success');
                    } catch (error) {
                        // Try parsing as plain text
                        AdminAddressTools.parseAndFillAddress(addressType, addressData);
                    }
                }, 300);
            }
        },

        /**
         * Extract address data from admin form
         */
        extractAddressData: function(addressType) {
            var data = {};
            var prefix = '_' + addressType + '_';
            
            // Common address fields
            var fields = [
                'first_name', 'last_name', 'company', 'address_1', 'address_2',
                'city', 'state', 'postcode', 'country', 'email', 'phone'
            ];
            
            fields.forEach(function(field) {
                var $field = $('input[name="' + prefix + field + '"], select[name="' + prefix + field + '"]');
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
            var prefix = '_' + addressType + '_';
            
            Object.keys(data).forEach(function(field) {
                var $field = $('input[name="' + prefix + field + '"], select[name="' + prefix + field + '"]');
                if ($field.length && data[field]) {
                    $field.val(data[field]).trigger('change');
                }
            });
        },

        /**
         * Parse plain text address and fill fields
         */
        parseAndFillAddress: function(addressType, addressText) {
            var lines = addressText.split('\n').map(function(line) {
                return line.trim();
            }).filter(function(line) {
                return line.length > 0;
            });
            
            if (lines.length < 2) {
                this.showNotice(b2bsk_admin_address_tools.i18n.error, 'error');
                return;
            }
            
            var data = {
                address_1: lines[0] || '',
                city: '',
                state: '',
                postcode: ''
            };
            
            // Parse last line for city, state, postcode
            var lastLine = lines[lines.length - 1];
            var postcodeMatch = lastLine.match(/(\d{5}(?:-\d{4})?|\w\d\w\s\d\w\d)$/);
            if (postcodeMatch) {
                data.postcode = postcodeMatch[1];
                lastLine = lastLine.replace(postcodeMatch[1], '').trim();
            }
            
            var stateMatch = lastLine.match(/,?\s*([A-Z]{2})$/);
            if (stateMatch) {
                data.state = stateMatch[1];
                lastLine = lastLine.replace(stateMatch[1], '').trim();
            }
            
            data.city = lastLine.replace(/,$/, '').trim();
            
            this.fillAddressFields(addressType, data);
            this.showNotice(b2bsk_admin_address_tools.i18n.paste_success, 'success');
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
         * Programmatically triggers edit mode for address fields
         * Handles both classic and HPOS WooCommerce order pages
         */
        triggerAddressEdit: function(addressType) {
            if (addressType !== 'billing' && addressType !== 'shipping') {
                console.error('Invalid address type provided. Use "billing" or "shipping".');
                return;
            }

            // Selector for HPOS (new) order page edit button
            var hposSelector = '.woocommerce-order-details-' + addressType + '-address-block button.woocommerce-order-edit-address-button';
            
            // Selector for classic order page edit link
            var classicSelector = 'div.order_data_column:has(input[name^="_' + addressType + '_"]) a.edit_address';
            
            var $hposButton = $(hposSelector);
            var $classicButton = $(classicSelector);
            
            if ($hposButton.length > 0 && $hposButton.is(':visible')) {
                // HPOS interface is active
                console.log('HPOS ' + addressType + ' edit button found. Triggering click.');
                $hposButton.trigger('click');
                this.showEditModeNotice(addressType);
            } else if ($classicButton.length > 0) {
                // Classic interface is active
                var $column = $classicButton.closest('.order_data_column');
                // Only trigger click if not already in edit mode
                if ($column.find('.address').is(':visible')) {
                    console.log('Classic ' + addressType + ' edit button found. Triggering click.');
                    $classicButton.trigger('click');
                    this.showEditModeNotice(addressType);
                } else {
                    console.log('Classic ' + addressType + ' address is already in edit mode.');
                }
            } else {
                console.log('Could not find an edit button for the ' + addressType + ' address.');
            }
        },

        /**
         * Show brief notice that edit mode was activated
         */
        showEditModeNotice: function(addressType) {
            var message = 'Switched to edit mode for ' + addressType + ' address...';
            var $notice = $('<div class="notice notice-info b2bsk-edit-mode-notice" style="margin: 5px 0; padding: 8px 12px;"><p style="margin: 0; font-size: 12px;">' + message + '</p></div>');
            
            var $target = $('.wrap h1, .wrap h2').first();
            if ($target.length) {
                $('.b2bsk-edit-mode-notice').remove(); // Remove any existing
                $target.after($notice);
                
                // Auto-remove after 2 seconds
                setTimeout(function() {
                    $notice.fadeOut(300, function() {
                        $notice.remove();
                    });
                }, 2000);
            }
        },

        /**
         * Show admin notice
         */
        showNotice: function(message, type) {
            type = type || 'info';
            
            // Create notice element
            var $notice = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + message + '</p></div>');
            
            // Insert after page title or at top of content
            var $target = $('.wrap h1, .wrap h2').first();
            if ($target.length) {
                $target.after($notice);
            } else {
                $('.wrap').prepend($notice);
            }
            
            // Auto-dismiss after 3 seconds
            setTimeout(function() {
                $notice.fadeOut(function() {
                    $notice.remove();
                });
            }, 3000);
            
            // Handle dismiss button
            $notice.on('click', '.notice-dismiss', function() {
                $notice.remove();
            });
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        AdminAddressTools.init();
    });

})(jQuery);
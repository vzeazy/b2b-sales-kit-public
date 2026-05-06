/**
 * Admin Guest Conversion JavaScript - Minimalist Interface
 *
 * Handles the streamlined inline conversion interface for guest orders.
 *
 * @package B2BSalesKit
 * @since 1.0.0
 */

(function($) {
    'use strict';

    var AdminGuestConversion = {
        /**
         * Initialize the conversion interface.
         */
        init: function() {
            this.bindEvents();
            this.handleAddressEditMode();
        },

        /**
         * Bind event handlers.
         */
        bindEvents: function() {
            $(document).on('click', '.b2bsk-smart-convert', this.handleSmartConvert);
            $(document).on('click', '.b2bsk-convert-options', this.showOptionsDialog);
            $(document).on('click', '.b2bsk-confirm-conversion', this.confirmConversion);
            $(document).on('click', '.b2bsk-cancel-conversion', this.cancelConversion);
            $(document).on('click', '.b2bsk-dialog-close', this.closeDialog);
        },

        /**
         * Handle smart convert button click.
         */
        handleSmartConvert: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var $container = $button.closest('.b2bsk-inline-conversion');
            var orderId = $container.data('order-id');
            var action = $button.data('action');
            var userId = $button.data('user-id') || 0;

            // Show inline confirmation
            AdminGuestConversion.showInlineConfirmation($container, action, userId);
        },

        /**
         * Show options dialog for advanced settings.
         */
        showOptionsDialog: function(e) {
            e.preventDefault();
            
            var $container = $(this).closest('.b2bsk-inline-conversion');
            var orderId = $container.data('order-id');

            AdminGuestConversion.loadPreviewData(orderId, true);
        },

        /**
         * Show inline confirmation interface.
         */
        showInlineConfirmation: function($container, action, userId) {
            var orderId = $container.data('order-id');
            var email = $container.data('email');
            
            var confirmHtml = '<div class="b2bsk-inline-confirm">';
            
            if (action === 'link') {
                confirmHtml += '<p><strong>' + b2bsk_admin_conversion.strings.confirm_link + '</strong></p>';
            } else {
                confirmHtml += '<p><strong>' + b2bsk_admin_conversion.strings.confirm_convert + '</strong></p>';
            }
            
            confirmHtml += '<div class="b2bsk-confirm-actions">';
            confirmHtml += '<button type="button" class="button button-primary button-small b2bsk-confirm-conversion" ';
            confirmHtml += 'data-order-id="' + orderId + '" data-action="' + action + '" data-user-id="' + userId + '">';
            confirmHtml += b2bsk_admin_conversion.strings.confirm;
            confirmHtml += '</button>';
            confirmHtml += '<button type="button" class="button button-small b2bsk-cancel-conversion">';
            confirmHtml += b2bsk_admin_conversion.strings.cancel;
            confirmHtml += '</button>';
            confirmHtml += '</div></div>';
            
            $container.find('.b2bsk-conversion-notice').hide();
            $container.find('.b2bsk-conversion-status').html(confirmHtml).show();
        },

        /**
         * Load preview data for advanced options dialog.
         */
        loadPreviewData: function(orderId, showDialog) {
            showDialog = showDialog || false;
            
            if (showDialog) {
                this.createOptionsDialog();
                $('#b2bsk-options-dialog').show();
                $('#b2bsk-dialog-body').html('<div class="b2bsk-loading"><p>' + b2bsk_admin_conversion.strings.loading + '</p></div>');
            }

            $.ajax({
                url: b2bsk_admin_conversion.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_admin_preview_conversion',
                    order_id: orderId,
                    nonce: b2bsk_admin_conversion.nonce
                },
                success: function(response) {
                    if (response.success && response.data) {
                        if (showDialog) {
                            AdminGuestConversion.renderOptionsDialog(response.data, orderId);
                        }
                    } else {
                        AdminGuestConversion.showInlineError(response.data ? response.data.message : b2bsk_admin_conversion.strings.error);
                    }
                },
                error: function() {
                    AdminGuestConversion.showInlineError(b2bsk_admin_conversion.strings.error);
                }
            });
        },

        /**
         * Create options dialog for advanced settings.
         */
        createOptionsDialog: function() {
            if ($('#b2bsk-options-dialog').length) {
                return;
            }

            var dialogHtml = 
                '<div id="b2bsk-options-dialog" class="b2bsk-options-dialog" style="display: none;">' +
                    '<div class="b2bsk-dialog-content">' +
                        '<div class="b2bsk-dialog-header">' +
                            '<h3>Conversion Options</h3>' +
                            '<button class="b2bsk-dialog-close">&times;</button>' +
                        '</div>' +
                        '<div id="b2bsk-dialog-body"></div>' +
                        '<div class="b2bsk-dialog-footer">' +
                            '<button type="button" class="button b2bsk-dialog-close">Cancel</button>' +
                            '<button type="button" class="button button-primary b2bsk-confirm-conversion">Convert</button>' +
                        '</div>' +
                    '</div>' +
                '</div>';

            $('body').append(dialogHtml);
        },

        /**
         * Render options dialog content.
         */
        renderOptionsDialog: function(data, orderId) {
            var html = '<div class="b2bsk-options-content">';
            
            // Show existing customer if found
            if (data.existing_user) {
                html += '<div class="b2bsk-option-section">';
                html += '<h4>Existing Customer</h4>';
                html += '<label><input type="radio" name="conversion_action" value="link" data-user-id="' + data.existing_user.id + '" checked> ';
                html += 'Link to ' + data.existing_user.name + '</label><br>';
                html += '<label><input type="radio" name="conversion_action" value="new"> Create new account</label>';
                html += '</div>';
            }
            
            // Guest orders consolidation (only if multiple orders found)
            if (data.guest_orders && data.guest_orders.count > 0) {
                html += '<div class="b2bsk-option-section">';
                html += '<h4>Additional Orders (' + data.guest_orders.count + ' found)</h4>';
                html += '<label><input type="checkbox" class="b2bsk-consolidate-orders" checked> ';
                html += 'Also link ' + data.guest_orders.count + ' other guest orders</label>';
                html += '</div>';
            }
            
            // Group assignment (only if multiple groups available)
            if (data.available_groups && Object.keys(data.available_groups).length > 1) {
                html += '<div class="b2bsk-option-section">';
                html += '<h4>B2B Group</h4>';
                html += '<select class="b2bsk-selected-group" style="width: 100%;">';
                
                $.each(data.available_groups, function(id, name) {
                    var selected = (data.suggested_group && id == data.suggested_group) ? ' selected' : '';
                    html += '<option value="' + id + '"' + selected + '>' + name + '</option>';
                });
                
                html += '</select>';
                html += '</div>';
            }
            
            html += '</div>';
            
            $('#b2bsk-dialog-body').html(html);
            $('#b2bsk-options-dialog').data('order-id', orderId);
        },

        /**
         * Handle conversion confirmation.
         */
        confirmConversion: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var orderId, action, existingUserId;
            
            // Check if this is from inline confirmation or options dialog
            if ($button.closest('.b2bsk-inline-confirm').length) {
                // Inline confirmation
                orderId = $button.data('order-id');
                action = $button.data('action');
                existingUserId = $button.data('user-id') || 0;
            } else {
                // Options dialog
                var $dialog = $('#b2bsk-options-dialog');
                orderId = $dialog.data('order-id');
                var $actionRadio = $('input[name="conversion_action"]:checked');
                action = $actionRadio.val() || 'convert';
                existingUserId = $actionRadio.data('user-id') || 0;
            }
            
            var requestData = {
                action: 'b2bsk_admin_convert_guest',
                order_id: orderId,
                action_type: action,
                existing_user_id: existingUserId,
                selected_group: $('.b2bsk-selected-group').val() || 0,
                consolidate_orders: $('.b2bsk-consolidate-orders').is(':checked'),
                nonce: b2bsk_admin_conversion.nonce
            };
            
            // Show loading state
            $button.prop('disabled', true).text(b2bsk_admin_conversion.strings.converting);
            
            $.ajax({
                url: b2bsk_admin_conversion.ajax_url,
                type: 'POST',
                data: requestData,
                success: function(response) {
                    if (response.success) {
                        AdminGuestConversion.showInlineSuccess(response.data.message);
                        AdminGuestConversion.closeDialog();
                        
                        // Reload page after short delay
                        setTimeout(function() {
                            window.location.reload();
                        }, 2000);
                    } else {
                        AdminGuestConversion.showInlineError(response.data ? response.data.message : b2bsk_admin_conversion.strings.error);
                        $button.prop('disabled', false).text(b2bsk_admin_conversion.strings.confirm);
                    }
                },
                error: function() {
                    AdminGuestConversion.showInlineError(b2bsk_admin_conversion.strings.error);
                    $button.prop('disabled', false).text(b2bsk_admin_conversion.strings.confirm);
                }
            });
        },

        /**
         * Close dialog.
         */
        closeDialog: function() {
            $('#b2bsk-options-dialog').hide();
            $('.b2bsk-confirm-conversion').prop('disabled', false).text(b2bsk_admin_conversion.strings.confirm);
        },

        /**
         * Show inline success message.
         */
        showInlineSuccess: function(message) {
            $('.b2bsk-inline-conversion').each(function() {
                var $container = $(this);
                $container.find('.b2bsk-conversion-notice').hide();
                $container.find('.b2bsk-conversion-status').html(
                    '<div class="b2bsk-success-message"><span class="dashicons dashicons-yes"></span> ' + message + '</div>'
                ).show();
            });
        },

        /**
         * Show inline error message.
         */
        showInlineError: function(message) {
            $('.b2bsk-inline-conversion').each(function() {
                var $container = $(this);
                $container.find('.b2bsk-conversion-status').html(
                    '<div class="b2bsk-error-message"><span class="dashicons dashicons-warning"></span> ' + message + '</div>'
                ).show();
            });
        },

        /**
         * Cancel conversion and show original interface.
         */
        cancelConversion: function(e) {
            e.preventDefault();
            
            var $container = $(this).closest('.b2bsk-inline-conversion');
            $container.find('.b2bsk-conversion-notice').show();
            $container.find('.b2bsk-conversion-status').hide().empty();
        },

        /**
         * Handle WooCommerce address edit mode positioning issues.
         */
        handleAddressEditMode: function() {
            // Monitor for WooCommerce address edit mode changes
            $(document).on('click', '.edit_address', function() {
                setTimeout(function() {
                    AdminGuestConversion.stabilizeConversionInterface();
                }, 100);
            });

            // Monitor for address save/cancel actions
            $(document).on('click', '.cancel_edit_address, .save_address', function() {
                setTimeout(function() {
                    AdminGuestConversion.stabilizeConversionInterface();
                }, 100);
            });
        },

        /**
         * Stabilize conversion interface positioning.
         */
        stabilizeConversionInterface: function() {
            var $conversion = $('.b2bsk-inline-conversion');
            if ($conversion.length === 0) {
                return;
            }

            // Force re-positioning after layout changes
            $conversion.css({
                'position': 'static',
                'float': 'none',
                'clear': 'both',
                'width': '100%',
                'display': 'block'
            });

            // Ensure it's properly positioned after order details
            var $orderData = $('.order_data_column_container, .woocommerce_order_items_wrapper').last();
            if ($orderData.length && !$orderData.next('.b2bsk-inline-conversion').length) {
                $conversion.detach().insertAfter($orderData);
            }
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        AdminGuestConversion.init();
    });

    // Make globally accessible
    window.AdminGuestConversion = AdminGuestConversion;

})(jQuery);
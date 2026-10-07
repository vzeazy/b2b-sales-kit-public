/**
 * Guest to Account Conversion Frontend Script
 *
 * Handles the AJAX conversion process on the WooCommerce thank you page.
 *
 * @package B2BSalesKit
 * @since 1.0.0
 */

jQuery(document).ready(function($) {
    'use strict';

    // Handle conversion button click
    $('#b2bsk-convert-account').on('click', function(e) {
        e.preventDefault();

        var $button = $(this);
        var $statusDiv = $('#b2bsk-conversion-status');
        var $dismissButton = $('#b2bsk-dismiss-conversion');
        
        var email = $button.data('email');
        var orderId = $button.data('order');
        var orderKey = $button.data('order-key');

        if (!email || !orderId || !orderKey) {
            showStatus('error', b2bsk_guest_conversion.strings.error);
            return;
        }

        // Disable buttons and show loading
        $button.prop('disabled', true).text(b2bsk_guest_conversion.strings.creating);
        $dismissButton.prop('disabled', true);
        $statusDiv.hide();

        // Send AJAX request
        $.ajax({
            url: b2bsk_guest_conversion.ajax_url,
            type: 'POST',
            data: {
                action: 'b2bsk_convert_guest_to_account',
                email: email,
                order_id: orderId,
                order_key: orderKey,
                nonce: b2bsk_guest_conversion.nonce
            },
            success: function(response) {
                if (response.success) {
                    showStatus('success', response.data.message);
                    
                    // Hide the conversion notice after success
                    setTimeout(function() {
                        $('.b2bsk-conversion-notice').fadeOut();
                        
                        // Redirect if specified
                        if (response.data.redirect_url) {
                            setTimeout(function() {
                                window.location.href = response.data.redirect_url;
                            }, 2000);
                        }
                    }, 3000);
                } else {
                    showStatus('error', response.data.message || b2bsk_guest_conversion.strings.error);
                    resetButtons();
                }
            },
            error: function() {
                showStatus('error', b2bsk_guest_conversion.strings.error);
                resetButtons();
            }
        });

        function showStatus(type, message) {
            $statusDiv
                .removeClass('error success')
                .addClass(type)
                .html('<p>' + message + '</p>')
                .show();
        }

        function resetButtons() {
            $button.prop('disabled', false).text(b2bsk_guest_conversion.strings.create_account);
            $dismissButton.prop('disabled', false);
        }
    });

    // Handle dismiss button click
    $('#b2bsk-dismiss-conversion').on('click', function(e) {
        e.preventDefault();
        $('.b2bsk-conversion-notice').fadeOut();
    });

    // Add checkout conversion handling if present
    $('input[name="b2bsk_create_account"]').on('change', function() {
        var $checkbox = $(this);
        var $form = $checkbox.closest('form');
        
        if ($checkbox.is(':checked')) {
            // Store the checkbox state so we can process it after order creation
            $form.append('<input type="hidden" name="b2bsk_convert_after_checkout" value="yes">');
        } else {
            $form.find('input[name="b2bsk_convert_after_checkout"]').remove();
        }
    });
});

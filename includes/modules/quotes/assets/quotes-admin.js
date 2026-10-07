/**
 * B2B Sales Kit Quotes Admin - JavaScript
 * 
 * Handles admin functionality for quote requests including:
 * - Creating orders from quotes
 * - Sending quote responses
 * - Other admin interactions
 */
jQuery(document).ready(function($) {
    'use strict';
    
    /**
     * Handle quote response sending
     */
    $(document).on('click', '#send-quote-response', function(e) {
        e.preventDefault();
        
        const $button = $(this);
        const $result = $('#quote-response-result');
        const quoteId = $button.data('quote-id');
        const response = $('#quote_admin_response').val();
        const status = $('#quote_status').val();
        
        if (!response.trim()) {
            $result.html('<div class="notice notice-error"><p>Please enter a response message.</p></div>').show();
            return;
        }
        
        // Show loading state
        $button.prop('disabled', true).text('Sending...');
        $result.hide();
        
        // Send AJAX request
        $.ajax({
            url: b2bsk_quotes_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'b2b_sales_kit_send_quote_response',
                quote_id: quoteId,
                response: response,
                status: status,
                nonce: b2bsk_quotes_admin.nonce
            },
            success: function(data) {
                if (data.success) {
                    $result.html('<div class="notice notice-success"><p>' + data.data.message + '</p></div>').show();
                    
                    // Update the last updated date if provided
                    if (data.data.last_updated) {
                        // Update any last updated display
                        $('.last-updated-date').text(data.data.last_updated);
                    }
                } else {
                    $result.html('<div class="notice notice-error"><p>' + data.data + '</p></div>').show();
                }
            },
            error: function() {
                $result.html('<div class="notice notice-error"><p>An error occurred while sending the response.</p></div>').show();
            },
            complete: function() {
                $button.prop('disabled', false).text('Save & Send Response Email');
            }
        });
    });
});

/**
 * Create order from quote - Global function for button onclick
 */
function createOrderFromQuote(quoteId, nonce) {
    const $button = jQuery('button[onclick*="createOrderFromQuote(' + quoteId + '"]');
    const $result = jQuery('#create-order-result');
    
    if (!quoteId || !nonce) {
        $result.html('<div class="notice notice-error"><p>Invalid parameters.</p></div>').show();
        return;
    }
    
    // Show loading state
    $button.prop('disabled', true).text('Creating Order...');
    $result.hide();
    
    // Send AJAX request
    jQuery.ajax({
        url: ajaxurl, // WordPress admin AJAX URL
        type: 'POST',
        data: {
            action: 'b2b_sales_kit_create_order_from_quote',
            quote_id: quoteId,
            nonce: nonce
        },
        success: function(data) {
            if (data.success) {
                $result.html(
                    '<div class="notice notice-success">' +
                    '<p>' + data.data.message + '</p>' +
                    '<p><a href="' + data.data.edit_url + '" class="button button-primary">Edit Order #' + data.data.order_number + '</a></p>' +
                    '</div>'
                ).show();
                
                // Hide the create order button and show the existing order info
                $button.closest('.b2bsk-create-order-section').html(
                    '<h4>Order Created</h4>' +
                    '<p><strong>Order #' + data.data.order_number + ':</strong> ' +
                    '<a href="' + data.data.edit_url + '" class="button button-secondary">Edit Order</a></p>'
                );
            } else {
                $result.html('<div class="notice notice-error"><p>' + data.data + '</p></div>').show();
            }
        },
        error: function() {
            $result.html('<div class="notice notice-error"><p>An error occurred while creating the order.</p></div>').show();
        },
        complete: function() {
            $button.prop('disabled', false).text('Create Order from Quote');
        }
    });
}
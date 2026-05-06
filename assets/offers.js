(function($) {
    'use strict';

    $(document).ready(function() {
        
        // Handle both legacy and current button class names for compatibility
        $(document).on('click', '.single_add_to_cart_button, .add-offer-to-cart', function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var offerId = $button.data('offer-id');
            var $response = $button.closest('.offer-card, .offer-item').find('.offer-response');
            
            if (!offerId) {
                return;
            }
            
            // Check if required variables are available
            if (typeof b2bsk_offers === 'undefined' || !b2bsk_offers.ajax_url) {
                showMessage($response, 'error', 'Unable to add offer to cart. Please refresh the page and try again.');
                return;
            }
            
            // Disable button and show loading state
            $button.prop('disabled', true);
            var originalText = $button.text();
            $button.text('Adding...');
            
            // Make AJAX request
            $.ajax({
                url: b2bsk_offers.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_add_offer_to_cart',
                    offer_id: offerId,
                    nonce: b2bsk_offers.nonce
                },
                success: function(response) {
                    if (response.success) {
                        showMessage($response, 'success', response.data.message);
                        
                        // Optional: Update cart icon/count if available
                        if (typeof updateCartCount === 'function') {
                            updateCartCount();
                        }
                        
                        // Optional: Trigger custom event for theme integration
                        $(document).trigger('b2b_sales_kit_offer_added_to_cart', {
                            offerId: offerId,
                            data: response.data
                        });
                        
                    } else {
                        var errorMessage = response.data && response.data.message ? response.data.message : 'Failed to add offer to cart.';
                        showMessage($response, 'error', errorMessage);
                    }
                },
                error: function(xhr, status, error) {
                    showMessage($response, 'error', 'Network error. Please check your connection and try again.');
                },
                complete: function() {
                    // Re-enable button and restore text
                    $button.prop('disabled', false);
                    $button.text(originalText);
                }
            });
        });
        
        /**
         * Show response message to user
         */
        function showMessage($container, type, message) {
            // Clear any existing messages
            $container.empty();
            
            // Create message element
            var $message = $('<div class="' + type + '">' + escapeHtml(message) + '</div>');
            
            // Show the message
            $container.html($message).show();
            
            // Auto-hide success messages after 5 seconds
            if (type === 'success') {
                setTimeout(function() {
                    $container.fadeOut();
                }, 5000);
            }
        }
        
        /**
         * Escape HTML to prevent XSS
         */
        function escapeHtml(text) {
            var map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, function(m) { return map[m]; });
        }
        
        // Theme compatibility: Add body class when offers are present
        if ($('.b2bsk-offers').length) {
            $('body').addClass('has-b2bsk-offers');
        }
        
        // Accessibility improvements
        $('.single_add_to_cart_button, .add-offer-to-cart').each(function() {
            var $button = $(this);
            if (!$button.attr('aria-label')) {
                var offerId = $button.data('offer-id');
                $button.attr('aria-label', 'Add offer ' + offerId + ' to cart');
            }
        });
        
        // Optional: Keyboard navigation support
        $('.offer-card').each(function() {
            var $card = $(this);
            var $button = $card.find('.single_add_to_cart_button, .add-offer-to-cart');
            
            $card.on('keydown', function(e) {
                // Enter key on card focuses the button
                if (e.which === 13 && e.target === this) {
                    e.preventDefault();
                    $button.focus();
                }
            });
        });
        
    });

})(jQuery);
/**
 * B2B Sales Kit Quote System - Frontend JavaScript
 * 
 * Handles quote form submissions, product page quote buttons, and modal interactions
 */
jQuery(document).ready(function($) {
    'use strict';
    
    const QuoteSystem = {
        /**
         * Initialize the quote system
         */
        init: function() {
            this.bindEvents();
            this.initProductPageButtons();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Handle cart quote form submissions
            $(document).on('submit', '.b2bsk-quote-form', this.handleCartFormSubmission.bind(this));
            
            // Note: Product page quote buttons now redirect to smart page, no modal handling needed
        },

        /**
         * Initialize product page quote buttons
         */
        initProductPageButtons: function() {
            // Remove placeholder functionality and ensure buttons are properly styled
            $('.b2bsk-quote-button').each(function() {
                const $button = $(this);
                if (!$button.hasClass('initialized')) {
                    $button.addClass('initialized');
                }
            });
        },

        /**
         * Handle cart quote form submission
         */
        handleCartFormSubmission: function(e) {
            e.preventDefault();
            
            const $form = $(e.currentTarget);
            const $submitButton = $form.find('button[type="submit"]');
            const $responseDiv = $form.find('.b2bsk-quote-response');
            
            this.setLoadingState($submitButton, true);
            this.clearMessages($responseDiv);
            
            // Prepare form data
            const formData = new FormData(e.currentTarget);
            formData.append('action', b2bsk_quotes_ajax.actions.cart_quote);
            
            // Submit via AJAX
            $.ajax({
                url: b2bsk_quotes_ajax.ajax_url,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: (response) => {
                    if (response.success) {
                        this.showMessage($responseDiv, response.data.message, 'success');
                        $form[0].reset();
                        
                        // Reload page after delay for cart quotes
                        if ($form.attr('id') === 'b2bsk-cart-quote-form') {
                            setTimeout(() => {
                                window.location.reload();
                            }, 2000);
                        }
                    } else {
                        this.showMessage($responseDiv, response.data || 'An error occurred.', 'error');
                    }
                },
                error: () => {
                    this.showMessage($responseDiv, 'An error occurred. Please try again.', 'error');
                },
                complete: () => {
                    this.setLoadingState($submitButton, false);
                }
            });
        },

        // Modal methods removed - using smart page redirects instead

        /**
         * Set loading state for button
         */
        setLoadingState: function($button, loading) {
            if (loading) {
                $button.prop('disabled', true)
                       .addClass('loading')
                       .data('original-text', $button.text())
                       .text(b2bsk_quotes_ajax.strings.loading);
            } else {
                $button.prop('disabled', false)
                       .removeClass('loading')
                       .text($button.data('original-text') || $button.text());
            }
        },

        /**
         * Show message in response div
         */
        showMessage: function($responseDiv, message, type) {
            const cssClass = type === 'success' ? 'success' : 'error';
            $responseDiv.html(`<div class="b2bsk-quote-response ${cssClass}">${message}</div>`)
                       .show();
        },

        /**
         * Clear messages
         */
        clearMessages: function($responseDiv) {
            $responseDiv.empty().hide();
        }
    };

    // Initialize the quote system
    QuoteSystem.init();

    // Add CSS class to body for styling context
    if ($('.single-product').length) {
        $('body').addClass('b2bsk-has-quote-buttons');
    }
    
    if ($('.woocommerce-cart').length) {
        $('body').addClass('b2bsk-has-cart-quote');
    }
});
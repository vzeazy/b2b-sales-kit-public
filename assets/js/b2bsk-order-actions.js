/**
 * B2B Sales Kit Order Actions JavaScript
 * 
 * Handles the secondary action buttons in the order summary
 * 
 * @package B2BSalesKit
 * @since 1.0.0
 */

(function($) {
    'use strict';

    const B2BSKOrderActions = {
        
        /**
         * Initialize order actions
         */
        init: function() {
            this.bindEvents();
            this.observeOrderChanges();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // View Cart button
            $(document).on('click', '#view-cart-btn', this.handleViewCart.bind(this));
            
            // Copy Cart Link button
            $(document).on('click', '#copy-cart-link-btn', this.handleCopyCartLink.bind(this));
            
            // Request Quote button
            $(document).on('click', '#request-quote-btn', this.handleRequestQuote.bind(this));
            
            // Save as Purchase List button
            $(document).on('click', '#save-purchase-list-btn', this.handleSavePurchaseList.bind(this));
        },

        /**
         * Observe changes to enable/disable buttons based on cart state
         */
        observeOrderChanges: function() {
            // Watch for LiveOrder changes if available
            if (window.B2BSK && window.B2BSK.LiveOrder) {
                const liveOrder = window.B2BSK.LiveOrder.getInstance ? window.B2BSK.LiveOrder.getInstance() : window.B2BSK.LiveOrder;
                
                // Subscribe to LiveOrder changes
                if (typeof liveOrder.subscribe === 'function') {
                    liveOrder.subscribe((state) => {
                        this.updateButtonStates();
                    });
                }
            }

            // Also observe DOM changes as fallback
            const observer = new MutationObserver(() => {
                this.updateButtonStates();
            });

            const cartItems = document.querySelector('.b2bsk-cart-items');
            if (cartItems) {
                observer.observe(cartItems, { childList: true, subtree: true });
            }
            
            // Initial button state update
            this.updateButtonStates();
        },

        /**
         * Update button states based on cart contents
         */
        updateButtonStates: function() {
            const hasItems = this.getCartItems().length > 0;
            
            $('#view-cart-btn, #copy-cart-link-btn, #request-quote-btn, #save-purchase-list-btn')
                .prop('disabled', !hasItems);
        },

        /**
         * Get current cart items from LiveOrder
         */
        getCartItems: function() {
            if (window.B2BSK && window.B2BSK.LiveOrder) {
                // LiveOrder is a singleton, get the instance
                const liveOrder = window.B2BSK.LiveOrder.getInstance ? window.B2BSK.LiveOrder.getInstance() : window.B2BSK.LiveOrder;
                
                // Use the getItems() method if available
                if (typeof liveOrder.getItems === 'function') {
                    return liveOrder.getItems();
                }
                
                // Fallback to items property if exists
                return liveOrder.items || [];
            }
            return [];
        },

        /**
         * Handle View Cart button click
         */
        handleViewCart: function(e) {
            e.preventDefault();
            window.location.href = b2bsk_order_actions_vars.cart_url;
        },

        /**
         * Handle Copy Cart Link button click
         */
        handleCopyCartLink: function(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const items = this.getCartItems();
            
            if (!items.length) {
                return;
            }

            // Show loading state
            $button.addClass('loading').prop('disabled', true);

            $.ajax({
                url: b2bsk_order_actions_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_create_cart_link',
                    items: JSON.stringify(items),
                    nonce: b2bsk_order_actions_vars.nonce
                },
                success: (response) => {
                    $button.removeClass('loading').prop('disabled', false);
                    
                    if (response.success && response.data.cart_link) {
                        // Copy to clipboard
                        this.copyToClipboard(response.data.cart_link);
                        
                        // Show success state
                        $button.addClass('success');
                        this.showTooltip($button, b2bsk_order_actions_vars.i18n.link_copied);
                        
                        setTimeout(() => {
                            $button.removeClass('success');
                        }, 3000);
                    } else {
                        this.showNotice(response.data.message || b2bsk_order_actions_vars.i18n.error, 'error');
                    }
                },
                error: () => {
                    $button.removeClass('loading').prop('disabled', false);
                    this.showNotice(b2bsk_order_actions_vars.i18n.error, 'error');
                }
            });
        },

        /**
         * Handle Request Quote button click
         */
        handleRequestQuote: function(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const items = this.getCartItems();
            
            if (!items.length) {
                return;
            }

            // Show loading state
            $button.addClass('loading').prop('disabled', true);

            $.ajax({
                url: b2bsk_order_actions_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_create_quote_request',
                    items: JSON.stringify(items),
                    nonce: b2bsk_order_actions_vars.nonce
                },
                success: (response) => {
                    $button.removeClass('loading').prop('disabled', false);
                    
                    if (response.success) {
                        this.showNotice(response.data.message || b2bsk_order_actions_vars.i18n.quote_created, 'success');
                        
                        // Clear cart after successful quote creation
                        if (window.B2BSK && window.B2BSK.LiveOrder) {
                            window.B2BSK.LiveOrder.clearOrder();
                        }
                        
                        // Redirect to quote page if URL provided
                        if (response.data.quote_url) {
                            setTimeout(() => {
                                window.location.href = response.data.quote_url;
                            }, 1500);
                        }
                    } else {
                        this.showNotice(response.data.message || b2bsk_order_actions_vars.i18n.error, 'error');
                    }
                },
                error: () => {
                    $button.removeClass('loading').prop('disabled', false);
                    this.showNotice(b2bsk_order_actions_vars.i18n.error, 'error');
                }
            });
        },

        /**
         * Handle Save as Purchase List button click
         */
        handleSavePurchaseList: function(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const items = this.getCartItems();
            
            if (!items.length) {
                return;
            }

            // Prompt for list name
            const listName = prompt(b2bsk_order_actions_vars.i18n.enter_list_name);
            if (!listName) {
                return;
            }

            // Show loading state
            $button.addClass('loading').prop('disabled', true);

            $.ajax({
                url: b2bsk_order_actions_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_save_purchase_list',
                    items: JSON.stringify(items),
                    list_name: listName,
                    nonce: b2bsk_order_actions_vars.nonce
                },
                success: (response) => {
                    $button.removeClass('loading').prop('disabled', false);
                    
                    if (response.success) {
                        this.showNotice(response.data.message || b2bsk_order_actions_vars.i18n.list_saved, 'success');
                    } else {
                        this.showNotice(response.data.message || b2bsk_order_actions_vars.i18n.error, 'error');
                    }
                },
                error: () => {
                    $button.removeClass('loading').prop('disabled', false);
                    this.showNotice(b2bsk_order_actions_vars.i18n.error, 'error');
                }
            });
        },

        /**
         * Copy text to clipboard
         */
        copyToClipboard: function(text) {
            const tempInput = $('<input>');
            $('body').append(tempInput);
            tempInput.val(text).select();
            document.execCommand('copy');
            tempInput.remove();
        },

        /**
         * Show tooltip on button
         */
        showTooltip: function($button, text) {
            const $tooltip = $('<div class="b2bsk-tooltip">' + text + '</div>');
            $button.css('position', 'relative').append($tooltip);
            
            setTimeout(() => {
                $tooltip.addClass('show');
            }, 10);
            
            setTimeout(() => {
                $tooltip.removeClass('show');
                setTimeout(() => {
                    $tooltip.remove();
                }, 200);
            }, 2000);
        },

        /**
         * Show notice message
         */
        showNotice: function(message, type = 'success') {
            // Remove existing notices
            $('.b2bsk-notice').remove();
            
            const noticeClass = type === 'error' ? 'woocommerce-error' : 'woocommerce-message';
            const $notice = $('<div class="b2bsk-notice ' + noticeClass + '" role="alert">' + message + '</div>');
            
            $('.b2bsk-ordering-suite-container').prepend($notice);
            
            // Auto-remove after 5 seconds
            setTimeout(() => {
                $notice.fadeOut(() => $notice.remove());
            }, 5000);
        }
    };

    // Initialize when DOM is ready
    $(document).ready(function() {
        B2BSKOrderActions.init();
    });

})(jQuery);
/**
 * B2B Sales Kit Reorder Module JavaScript
 *
 * Handles the Re-order Pad functionality using the shared LiveOrder.js module
 * for state management and the unified AJAX endpoint for cart operations.
 *
 * @package B2B Sales Kit
 * @subpackage Reorder
 * @version 2.0.0
 */

(function($) {
    'use strict';
    
    console.log('B2B Sales Kit Reorder: Script loaded');

    /**
     * Re-order Pad controller
     */
    const ReorderPad = {
        // LiveOrder instance
        liveOrder: null,
        
        // DOM elements cache
        $container: null,
        $summaryItems: null,
        $summaryTotal: null,
        $addToCartBtn: null,
        $clearOrderBtn: null,
        $loadingOverlay: null,

        /**
         * Initialize the Re-order Pad
         */
        init: function() {
            console.log('B2B Sales Kit Reorder: Initializing...');
            
            // Check dependencies
            if (typeof b2bsk_reorder_vars === 'undefined') {
                console.error('B2B Sales Kit Reorder: Missing required variables');
                return;
            }
            
            if (typeof window.B2BSK === 'undefined' || typeof window.B2BSK.LiveOrder === 'undefined') {
                console.error('B2B Sales Kit Reorder: LiveOrder module not available');
                return;
            }
            
            // Get LiveOrder instance
            this.liveOrder = window.B2BSK.LiveOrder.getInstance();
            console.log('B2B Sales Kit Reorder: LiveOrder instance obtained');

            // Cache DOM elements
            this.cacheDOMElements();
            
            // Subscribe to LiveOrder changes
            this.liveOrder.subscribe(this.handleOrderStateChange.bind(this));
            
            // Bind events
            this.bindEvents();
            
            // Initialize UI
            this.initializeUI();
            
            console.log('B2B Sales Kit Reorder: Initialization complete');
        },

        /**
         * Cache frequently used DOM elements
         */
        cacheDOMElements: function() {
            this.$container = $('#reorder-pad-container');
            this.$orderSummary = $('.order-summary');
            this.$emptycart = $('.empty-cart');
            this.$cartItems = $('.cart-items');
            this.$cartTotals = $('.cart-totals');
            this.$cartActions = $('.cart-actions');
            this.$totalItems = $('.total-items');
            this.$totalAmount = $('.total-amount');
            this.$addToCartBtn = $('#add-all-to-cart-btn');
            this.$clearOrderBtn = $('#clear-order-btn');
            this.$loadingOverlay = $('#reorder-loading-overlay');
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Quantity input changes
            $(document).on('input change', '.quantity-input', this.handleQuantityChange.bind(this));
            
            // Add to cart button
            this.$addToCartBtn.on('click', this.handoffToCart.bind(this));
            
            // Clear order button
            this.$clearOrderBtn.on('click', this.clearOrder.bind(this));
        },

        /**
         * Initialize UI state
         */
        initializeUI: function() {
            // Hide loading overlay
            this.$loadingOverlay.hide();
            
            // Initial render
            this.renderLiveOrderSummary();
        },

        /**
         * Handle quantity input changes
         */
        handleQuantityChange: function(e) {
            const $input = $(e.target);
            const productId = $input.data('product-id');
            const quantity = parseInt($input.val()) || 0;

            if (!productId) {
                return;
            }

            if (quantity > 0) {
                // Check if item already exists
                const existingItem = this.liveOrder.getItem(productId);
                if (existingItem) {
                    // Update existing item quantity
                    this.liveOrder.updateQuantity(productId, quantity);
                } else {
                    // Add new item to LiveOrder
                    this.liveOrder.addItem({
                        product_id: productId,
                        name: $input.data('product-name'),
                        price: parseFloat($input.data('product-price')) || 0,
                        sku: $input.data('product-sku') || ''
                    }, quantity);
                }
            } else {
                // Remove item from LiveOrder
                this.liveOrder.removeItem(productId);
            }
        },

        /**
         * Handle LiveOrder state changes
         */
        handleOrderStateChange: function(orderState) {
            console.log('B2B Sales Kit Reorder: Order state changed', orderState);
            this.renderLiveOrderSummary();
        },

        /**
         * Render the live order summary
         */
        renderLiveOrderSummary: function() {
            const orderItems = this.liveOrder.getItems();
            const hasItems = orderItems.length > 0;
            const total = this.liveOrder.getTotal();
            const totalQuantity = this.liveOrder.getItemCount();
            
            if (!hasItems) {
                // Show empty state
                this.$emptycart.show();
                this.$cartItems.hide().empty();
                this.$cartTotals.hide();
                this.$cartActions.hide();
                this.$clearOrderBtn.hide();
                
                // Update buttons
                this.$addToCartBtn.prop('disabled', true);
                
                return;
            }

            // Hide empty state
            this.$emptycart.hide();
            
            // Build items HTML
            let itemsHtml = '';
            
            orderItems.forEach(function(item) {
                const itemTotal = item.price * item.quantity;
                
                itemsHtml += 
                    '<div class="cart-item" data-product-id="' + item.product_id + '">' +
                        '<div class="cart-item-info">' +
                            '<h4 class="cart-item-name">' + this.escapeHtml(item.name) + '</h4>' +
                            (item.sku ? '<div class="cart-item-sku">' + this.escapeHtml(item.sku) + '</div>' : '') +
                            '<div class="cart-item-price">' + this.formatPrice(item.price) + '</div>' +
                        '</div>' +
                        '<div class="cart-item-controls">' +
                            '<input type="number" class="quantity-stepper" value="' + item.quantity + '" ' +
                                'min="1" max="999" data-product-id="' + item.product_id + '">' +
                            '<button type="button" class="remove-item-btn" data-product-id="' + item.product_id + '">' +
                                '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">' +
                                    '<polyline points="3,6 5,6 21,6"></polyline>' +
                                    '<path d="M19,6v14a2,2,0,0,1-2,2H7a2,2,0,0,1-2-2V6m3,0V4a2,2,0,0,1,2-2h4a2,2,0,0,1,2,2V6"></path>' +
                                '</svg>' +
                            '</button>' +
                        '</div>' +
                        '<div class="cart-item-total">' + this.formatPrice(itemTotal) + '</div>' +
                    '</div>';
            }.bind(this));
            
            // Update cart items
            this.$cartItems.html(itemsHtml).show();
            
            // Update totals
            this.$totalItems.text(totalQuantity);
            this.$totalAmount.text(this.formatPrice(total));
            this.$cartTotals.show();
            
            // Show actions
            this.$cartActions.show();
            this.$clearOrderBtn.show();
            
            // Update buttons
            this.$addToCartBtn.prop('disabled', false);
            
            // Bind new item controls
            this.bindItemControls();
        },
        
        /**
         * Bind controls for cart items
         */
        bindItemControls: function() {
            const self = this;
            
            // Quantity steppers in cart
            $('.cart-item .quantity-stepper').off('change').on('change', function() {
                const $input = $(this);
                const productId = $input.data('product-id');
                const quantity = parseInt($input.val()) || 0;
                
                if (quantity > 0) {
                    // Update quantity in LiveOrder
                    const currentItem = self.liveOrder.getItem(productId);
                    if (currentItem) {
                        currentItem.quantity = quantity;
                        self.liveOrder.addItem(currentItem);
                    }
                } else {
                    // Remove item
                    self.liveOrder.removeItem(productId);
                }
                
                // Also update the main table input
                $('.quantity-input[data-product-id="' + productId + '"]').val(quantity);
            });
            
            // Remove buttons
            $('.remove-item-btn').off('click').on('click', function() {
                const productId = $(this).data('product-id');
                self.liveOrder.removeItem(productId);
                
                // Clear the main table input
                $('.quantity-input[data-product-id="' + productId + '"]').val('');
            });
        },

        /**
         * Clear the current order
         */
        clearOrder: function(e) {
            if (e && e.preventDefault) {
                e.preventDefault();
            }
            
            // Clear LiveOrder state
            this.liveOrder.clear();
            
            // Clear all quantity inputs
            $('.quantity-input').val('');
        },

        /**
         * Hand off the order to WooCommerce cart via unified AJAX endpoint
         */
        handoffToCart: function(e) {
            e.preventDefault();
            
            const orderItems = this.liveOrder.getItems();
            
            if (orderItems.length === 0) {
                alert('No items selected for ordering.');
                return;
            }

            // Show loading overlay
            this.showLoading();
            
            // Prepare items data for server
            const itemsData = orderItems.map(function(item) {
                return {
                    product_id: item.product_id,
                    quantity: item.quantity
                };
            });

            // Make AJAX request to unified endpoint
            $.ajax({
                url: b2bsk_reorder_vars.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'b2bsk_ordering_suite_add_to_cart',
                    nonce: b2bsk_reorder_vars.unified_nonce,
                    items: JSON.stringify(itemsData)
                },
                success: this.handleAjaxSuccess.bind(this),
                error: this.handleAjaxError.bind(this),
                complete: this.hideLoading.bind(this)
            });
        },

        /**
         * Handle successful AJAX response
         */
        handleAjaxSuccess: function(response) {
            if (response.success && response.data && response.data.cart_url) {
                // Clear the order
                this.clearOrder();
                
                // Show success message
                if (response.data.message) {
                    this.showNotice(response.data.message, 'success');
                }
                
                // Redirect to cart after short delay
                setTimeout(function() {
                    window.location.href = response.data.cart_url;
                }, 1000);
                
            } else {
                const message = response.data && response.data.message 
                    ? response.data.message 
                    : 'An error occurred while adding items to cart.';
                this.showNotice(message, 'error');
            }
        },

        /**
         * Handle AJAX errors
         */
        handleAjaxError: function(xhr, status, error) {
            console.error('AJAX Error:', { xhr: xhr, status: status, error: error });
            
            let message = 'Network error occurred. Please try again.';
            
            if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                message = xhr.responseJSON.data.message;
            }
            
            this.showNotice(message, 'error');
        },

        /**
         * Show loading overlay
         */
        showLoading: function() {
            this.$loadingOverlay.show();
            this.$addToCartBtn.prop('disabled', true);
        },

        /**
         * Hide loading overlay
         */
        hideLoading: function() {
            this.$loadingOverlay.hide();
            
            // Re-enable button if there are items
            if (this.liveOrder.getItemCount() > 0) {
                this.$addToCartBtn.prop('disabled', false);
            }
        },

        /**
         * Show notice message
         */
        showNotice: function(message, type) {
            type = type || 'info';
            
            // Create notice element
            const $notice = $('<div class="reorder-notice reorder-notice-' + type + '">' + 
                this.escapeHtml(message) + 
                '<button type="button" class="notice-dismiss">×</button>' +
                '</div>');
            
            // Insert notice
            this.$container.prepend($notice);
            
            // Auto-hide success notices
            if (type === 'success') {
                setTimeout(function() {
                    $notice.fadeOut(function() {
                        $notice.remove();
                    });
                }, 3000);
            }
            
            // Handle dismiss button
            $notice.find('.notice-dismiss').on('click', function() {
                $notice.fadeOut(function() {
                    $notice.remove();
                });
            });
        },

        /**
         * Format price using WooCommerce format
         */
        formatPrice: function(price) {
            // Basic price formatting - ideally this would use WC's format
            return '$' + parseFloat(price).toFixed(2);
        },

        /**
         * Escape HTML to prevent XSS
         */
        escapeHtml: function(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    };

    /**
     * Initialize when document is ready
     */
    $(document).ready(function() {
        // Initialize on reorder page or B2B portal with reorder tab
        const isReorderPage = $('#reorder-pad-container').length > 0;
        const isPortalReorderTab = $('.b2bsk-reorder-tab').length > 0;
        
        if (isReorderPage || isPortalReorderTab) {
            ReorderPad.init();
        }
    });

})(jQuery);
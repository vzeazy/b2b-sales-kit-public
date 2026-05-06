/**
 * LiveOrderManager - Frontend State Management for B2B Portal
 * 
 * Unified order state management across Quick Order and Re-order pads
 * for the customer-facing B2B Portal interface.
 * 
 * @package B2B Sales Kit
 * @version 1.0.0
 */
(function(window) {
    'use strict';

    /**
     * LiveOrderManager - Central state management for customer orders
     */
    const LiveOrderManager = {
        // State
        items: {},
        subscribers: [],
        isInitialized: false,
        storageKey: 'b2bsk_live_order',

        // Initialize
        init: function() {
            if (this.isInitialized) {
                return;
            }

            // Load from session storage
            this.loadFromStorage();
            
            // Set up storage sync across tabs
            window.addEventListener('storage', this.handleStorageChange.bind(this));
            
            this.isInitialized = true;
            this.notify();
        },

        // Load items from session storage
        loadFromStorage: function() {
            try {
                const stored = sessionStorage.getItem(this.storageKey);
                if (stored) {
                    const data = JSON.parse(stored);
                    this.items = data.items || {};
                }
            } catch (e) {
                console.error('Failed to load order from storage:', e);
            }
        },

        // Save items to session storage
        saveToStorage: function() {
            try {
                sessionStorage.setItem(this.storageKey, JSON.stringify({
                    items: this.items,
                    timestamp: Date.now()
                }));
            } catch (e) {
                console.error('Failed to save order to storage:', e);
            }
        },

        // Handle storage changes from other tabs
        handleStorageChange: function(e) {
            if (e.key === this.storageKey) {
                this.loadFromStorage();
                this.notify();
            }
        },

        // Add or update an item
        addItem: function(productData, quantity, options = {}) {
            const productId = productData.product_id || productData.id;
            
            if (this.items[productId]) {
                // Item exists, update quantity based on mode
                if (options.replace) {
                    this.items[productId].quantity = quantity;
                } else {
                    this.items[productId].quantity += quantity;
                }
            } else {
                // New item
                this.items[productId] = {
                    product_id: productId,
                    name: productData.name || productData.title,
                    sku: productData.sku || '-',
                    price: parseFloat(productData.price),
                    formatted_price: productData.formatted_price || this.formatPrice(productData.price),
                    quantity: quantity,
                    image: productData.image || null,
                    stock_status: productData.stock_status || 'instock',
                    max_quantity: productData.max_quantity || 9999
                };
            }
            
            this.saveToStorage();
            this.notify();
            
            // Visual feedback
            if (options.showFeedback !== false) {
                this.showAddedFeedback(productData.name || productData.title);
            }
        },

        // Update quantity for an item
        updateQuantity: function(productId, newQuantity) {
            if (this.items[productId]) {
                if (newQuantity <= 0) {
                    this.removeItem(productId);
                } else {
                    // Respect max quantity
                    const maxQty = this.items[productId].max_quantity || 9999;
                    this.items[productId].quantity = Math.min(newQuantity, maxQty);
                    this.saveToStorage();
                    this.notify();
                }
            }
        },

        // Remove an item
        removeItem: function(productId) {
            delete this.items[productId];
            this.saveToStorage();
            this.notify();
        },

        // Get all items as an array
        getItems: function() {
            return Object.values(this.items);
        },

        // Get item by product ID
        getItem: function(productId) {
            return this.items[productId] || null;
        },

        // Calculate subtotal
        getSubtotal: function() {
            let total = 0;
            for (let productId in this.items) {
                total += this.items[productId].price * this.items[productId].quantity;
            }
            return total;
        },

        // Get total item count
        getTotalItems: function() {
            let count = 0;
            for (let productId in this.items) {
                count += this.items[productId].quantity;
            }
            return count;
        },

        // Get total unique products
        getTotalProducts: function() {
            return Object.keys(this.items).length;
        },

        // Clear all items
        clear: function() {
            this.items = {};
            this.saveToStorage();
            this.notify();
        },

        // Subscribe to changes
        subscribe: function(callback) {
            this.subscribers.push(callback);
            // Return an unsubscribe function for cleanup by consumers
            return () => {
                this.unsubscribe(callback);
            };
        },

        // Unsubscribe
        unsubscribe: function(callback) {
            this.subscribers = this.subscribers.filter(cb => cb !== callback);
        },

        // Notify all subscribers
        notify: function() {
            const state = this.getState();
            this.subscribers.forEach(function(callback) {
                callback(state);
            });
        },

        // Get current state
        getState: function() {
            return {
                items: this.getItems(),
                subtotal: this.getSubtotal(),
                totalItems: this.getTotalItems(),
                totalProducts: this.getTotalProducts(),
                isEmpty: this.getTotalProducts() === 0
            };
        },

        // Format price (basic implementation - should match WooCommerce settings)
        formatPrice: function(price) {
            // Get currency settings from localized data or use defaults
            const currencySymbol = window.b2bsk_portal?.currency_symbol || '$';
            const decimals = window.b2bsk_portal?.currency_decimals || 2;
            
            const formattedPrice = parseFloat(price).toFixed(decimals);
            return currencySymbol + formattedPrice;
        },

        // Show visual feedback when item is added
        showAddedFeedback: function(productName) {
            // Create toast notification
            const toast = document.createElement('div');
            toast.className = 'b2bsk-toast b2bsk-toast-success';
            toast.innerHTML = `
                <span class="dashicons dashicons-yes-alt"></span>
                <span>${productName} added to order</span>
            `;
            
            document.body.appendChild(toast);
            
            // Trigger animation
            setTimeout(() => toast.classList.add('show'), 10);
            
            // Remove after 3 seconds
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        },

        // Submit order to cart
        submitToCart: function(options = {}) {
            const items = this.getItems();
            if (items.length === 0) {
                return Promise.reject('No items in order');
            }

            // Show loading state
            const submitButton = document.querySelector('.submit-order-btn');
            if (submitButton) {
                submitButton.disabled = true;
                submitButton.classList.add('submitting');
            }

            // Prepare data for submission
            const cartItems = items.map(item => ({
                product_id: item.product_id,
                quantity: item.quantity
            }));

            // Use unified ordering suite endpoint
            return jQuery.ajax({
                url: window.b2bsk_portal?.ajax_url || ajaxurl,
                type: 'POST',
                data: {
                    action: 'b2bsk_ordering_suite_add_to_cart',
                    nonce: window.b2bsk_portal?.nonce || '',
                    items: JSON.stringify(cartItems)
                }
            }).done((response) => {
                if (response.success) {
                    // Clear order on success
                    this.clear();
                    
                    // Redirect to cart or show success based on options
                    if (options.redirect !== false && response.data.cart_url) {
                        window.location.href = response.data.cart_url;
                    }
                }
            }).fail((xhr) => {
                console.error('Failed to add items to cart:', xhr);
                alert('Failed to add items to cart. Please try again.');
            }).always(() => {
                // Reset button state
                if (submitButton) {
                    submitButton.disabled = false;
                    submitButton.classList.remove('submitting');
                }
            });
        }
    };

    // Create B2BSK namespace if it doesn't exist
    window.B2BSK = window.B2BSK || {};
    
    // Expose LiveOrderManager
    window.B2BSK.LiveOrderManager = LiveOrderManager;
    
    // Auto-initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() {
            LiveOrderManager.init();
        });
    } else {
        LiveOrderManager.init();
    }

})(window);
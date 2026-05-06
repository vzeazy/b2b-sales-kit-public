/**
 * LiveOrder.js - Shared client-side state management module for B2B ordering suite
 * 
 * This singleton class manages the state of the "order-in-progress" and provides
 * a unified interface for both the React Quick Order Pad and jQuery Re-order Pad.
 * It uses a subscriber pattern to notify UI components when the order state changes.
 */

(function(window) {
    'use strict';

    // Private instance variable
    let instance = null;

    /**
     * LiveOrder class - Manages the state of items being ordered
     */
    class LiveOrder {
        constructor() {
            // Enforce singleton pattern
            if (instance) {
                return instance;
            }

            // Initialize state
            this.items = new Map(); // Using Map for efficient lookups: product_id -> {product_id, name, price, quantity}
            this.subscribers = [];
            this.storageKey = 'b2bsk_live_order_items';
            
            // Bind methods to ensure correct context
            this.addItem = this.addItem.bind(this);
            this.updateQuantity = this.updateQuantity.bind(this);
            this.removeItem = this.removeItem.bind(this);
            this.getItems = this.getItems.bind(this);
            this.getItem = this.getItem.bind(this);
            this.getTotal = this.getTotal.bind(this);
            this.getItemCount = this.getItemCount.bind(this);
            this.clear = this.clear.bind(this);
            this.subscribe = this.subscribe.bind(this);
            this.unsubscribe = this.unsubscribe.bind(this);
            this.notify = this.notify.bind(this);
            this.loadFromStorage = this.loadFromStorage.bind(this);
            this.saveToStorage = this.saveToStorage.bind(this);

            // Load persisted state
            this.loadFromStorage();

            instance = this;
        }

        /**
         * Add an item to the order
         * @param {Object} item - Item object containing product_id, name, price, and optionally quantity
         * @returns {boolean} Success status
         */
        addItem(item) {
            if (!item || !item.product_id) {
                console.error('LiveOrder: Invalid item - missing product_id');
                return false;
            }

            const productId = parseInt(item.product_id);
            const quantity = parseInt(item.quantity) || 1;

            if (this.items.has(productId)) {
                // Item already exists, update quantity and ensure all fields are present
                const existingItem = this.items.get(productId);
                existingItem.quantity += quantity;
                // Update missing fields if they weren't present before
                existingItem.sku = existingItem.sku || item.sku || '';
                existingItem.formatted_price = existingItem.formatted_price || ('$' + parseFloat(existingItem.price || 0).toFixed(2));
            } else {
                // New item
                const price = parseFloat(item.price) || 0;
                this.items.set(productId, {
                    product_id: productId,
                    name: item.name || '',
                    price: price,
                    sku: item.sku || '',
                    formatted_price: '$' + price.toFixed(2),
                    quantity: quantity
                });
            }

            this.saveToStorage();
            this.notify('item_added', { product_id: productId });
            return true;
        }

        /**
         * Update the quantity of an item
         * @param {number} productId - The product ID
         * @param {number} quantity - The new quantity (0 removes the item)
         * @returns {boolean} Success status
         */
        updateQuantity(productId, quantity) {
            productId = parseInt(productId);
            quantity = parseInt(quantity);

            if (!this.items.has(productId)) {
                console.warn('LiveOrder: Item not found for update');
                return false;
            }

            if (quantity <= 0) {
                return this.removeItem(productId);
            }

            const item = this.items.get(productId);
            item.quantity = quantity;
            
            this.saveToStorage();
            this.notify('quantity_updated', { product_id: productId, quantity: quantity });
            return true;
        }

        /**
         * Remove an item from the order
         * @param {number} productId - The product ID to remove
         * @returns {boolean} Success status
         */
        removeItem(productId) {
            productId = parseInt(productId);

            if (!this.items.has(productId)) {
                return false;
            }

            this.items.delete(productId);
            this.saveToStorage();
            this.notify('item_removed', { product_id: productId });
            return true;
        }

        /**
         * Get all items in the order
         * @returns {Array} Array of item objects
         */
        getItems() {
            return Array.from(this.items.values());
        }
        
        /**
         * Get a specific item by product ID
         * @param {number|string} productId - The product ID
         * @returns {Object|null} The item object or null if not found
         */
        getItem(productId) {
            productId = parseInt(productId);
            return this.items.get(productId) || null;
        }

        /**
         * Calculate the total value of the order
         * @returns {number} Total price
         */
        getTotal() {
            let total = 0;
            this.items.forEach(item => {
                total += (item.price * item.quantity);
            });
            return total;
        }

        /**
         * Get the total number of items (sum of quantities)
         * @returns {number} Total item count
         */
        getItemCount() {
            let count = 0;
            this.items.forEach(item => {
                count += item.quantity;
            });
            return count;
        }

        /**
         * Clear all items from the order
         */
        clear() {
            this.items.clear();
            this.saveToStorage();
            this.notify('order_cleared', {});
        }

        /**
         * Subscribe to order changes
         * @param {Function} callback - Function to call when order changes
         * @returns {Function} Unsubscribe function
         */
        subscribe(callback) {
            if (typeof callback !== 'function') {
                console.error('LiveOrder: Subscribe requires a function');
                return () => {};
            }

            this.subscribers.push(callback);

            // Return unsubscribe function
            return () => this.unsubscribe(callback);
        }

        /**
         * Unsubscribe from order changes
         * @param {Function} callback - The callback to remove
         */
        unsubscribe(callback) {
            this.subscribers = this.subscribers.filter(sub => sub !== callback);
        }

        /**
         * Notify all subscribers of a change
         * @param {string} event - The event type
         * @param {Object} data - Event data
         */
        notify(event, data = {}) {
            const orderState = {
                event: event,
                data: data,
                items: this.getItems(),
                total: this.getTotal(),
                itemCount: this.getItemCount()
            };

            this.subscribers.forEach(callback => {
                try {
                    callback(orderState);
                } catch (error) {
                    console.error('LiveOrder: Subscriber error', error);
                }
            });
        }

        /**
         * Load items from session storage
         */
        loadFromStorage() {
            try {
                const stored = sessionStorage.getItem(this.storageKey);
                if (stored) {
                    const items = JSON.parse(stored);
                    this.items.clear();
                    
                    // Convert back to Map format and ensure all required fields
                    items.forEach(item => {
                        // Migrate old items to new format
                        const migratedItem = {
                            product_id: item.product_id,
                            name: item.name || '',
                            price: parseFloat(item.price) || 0,
                            sku: item.sku || '',
                            formatted_price: item.formatted_price || ('$' + parseFloat(item.price || 0).toFixed(2)),
                            quantity: parseInt(item.quantity) || 1
                        };
                        this.items.set(item.product_id, migratedItem);
                    });
                    
                    console.log('LiveOrder: Loaded', this.items.size, 'items from storage');
                }
            } catch (error) {
                console.error('LiveOrder: Error loading from storage:', error);
            }
        }

        /**
         * Save items to session storage
         */
        saveToStorage() {
            try {
                const items = Array.from(this.items.values());
                sessionStorage.setItem(this.storageKey, JSON.stringify(items));
            } catch (error) {
                console.error('LiveOrder: Error saving to storage:', error);
            }
        }

        /**
         * Get the singleton instance
         * @returns {LiveOrder} The LiveOrder instance
         */
        static getInstance() {
            if (!instance) {
                instance = new LiveOrder();
            }
            return instance;
        }
    }

    // Export to global namespace
    window.B2BSK = window.B2BSK || {};
    window.B2BSK.LiveOrder = LiveOrder;

    // Also support module exports if available
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = LiveOrder;
    }

})(window);
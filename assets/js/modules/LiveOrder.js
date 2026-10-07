/**
 * LiveOrder.js - shared client-side order state for the B2B ordering suite.
 *
 * Variation lines are keyed by variation ID while simple lines are keyed by
 * product ID. This prevents two options of one variable product collapsing
 * into one pending line.
 */
(function(window) {
    'use strict';

    let instance = null;

    function toInt(value) {
        const parsed = Number.parseInt(value, 10);
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function toPrice(value) {
        if (value === '' || value === null || typeof value === 'undefined') return 0;
        const parsed = Number.parseFloat(value);
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function lineKey(item) {
        const variationId = toInt(item && item.variation_id);
        const productId = toInt(item && (item.product_id || item.id));
        if (variationId) return `variation-${variationId}`;
        if (productId) return `product-${productId}`;
        return String((item && item.line_key) || 'line-0');
    }

    function normalizeItem(item, quantityOverride) {
        const variationId = toInt(item && item.variation_id);
        const productId = toInt(item && (item.product_id || (variationId ? item.parent_id : item.id)));
        const quantity = quantityOverride === undefined ? toInt(item && item.quantity) : toInt(quantityOverride);
        const price = toPrice(item && item.price);
        return {
            product_id: productId,
            variation_id: variationId,
            variation: (item && (item.variation || item.variation_attributes)) || {},
            line_key: lineKey({ ...item, product_id: productId, variation_id: variationId }),
            client_key: item && item.client_key ? String(item.client_key) : lineKey({ ...item, product_id: productId, variation_id: variationId }),
            name: (item && item.name) || '',
            sku: (item && item.sku) || '',
            price,
            formatted_price: (item && (item.formatted_price || item.price_html)) || `$${price.toFixed(2)}`,
            quantity,
            stock_status: (item && item.stock_status) || 'instock',
            max_quantity: toInt(item && item.max_quantity) || 9999,
            quantity_rules: (item && item.quantity_rules) || {},
            purchasable: item && item.purchasable !== false,
            custom_price: item && item.custom_price !== undefined ? item.custom_price : undefined,
        };
    }

    class LiveOrder {
        constructor() {
            if (instance) return instance;
            this.items = new Map();
            this.subscribers = [];
            this.storageKey = 'b2bsk_live_order_items';

            this.addItem = this.addItem.bind(this);
            this.addItems = this.addItems.bind(this);
            this.updateQuantity = this.updateQuantity.bind(this);
            this.removeItem = this.removeItem.bind(this);
            this.removeItems = this.removeItems.bind(this);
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

            this.loadFromStorage();
            instance = this;
        }

        addItem(item, quantity, options = {}) {
            const itemQuantity = toInt(quantity === undefined ? item && item.quantity : quantity);
            if (!item || itemQuantity <= 0) return false;
            const result = this.addItems([normalizeItem(item, itemQuantity)], options);
            return result.added.length > 0;
        }

        /**
         * Add multiple lines in one map mutation, storage write, and notify.
         *
         * @param {Array} items Lines to add.
         * @param {Object} options Options such as replace.
         * @returns {{added: Array, failed: Array}} Per-line result.
         */
        addItems(items, options = {}) {
            if (!Array.isArray(items) || !items.length) return { added: [], failed: [] };
            const added = [];
            const failed = [];
            const nextItems = new Map(this.items);

            items.forEach((rawItem, index) => {
                const item = normalizeItem(rawItem, rawItem && rawItem.quantity);
                if (!item.product_id || item.quantity <= 0) {
                    failed.push({
                        client_key: rawItem && rawItem.client_key ? rawItem.client_key : `line-${index + 1}`,
                        status: 'failed',
                        reason_code: 'invalid_quantity',
                    });
                    return;
                }
                const key = item.line_key;
                const existing = nextItems.get(key);
                const nextQuantity = existing && !options.replace
                    ? existing.quantity + item.quantity
                    : item.quantity;
                nextItems.set(key, { ...(existing || {}), ...item, quantity: nextQuantity });
                added.push({
                    client_key: item.client_key,
                    line_key: key,
                    status: 'added',
                    product_id: item.product_id,
                    variation_id: item.variation_id,
                    quantity: item.quantity,
                });
            });

            if (added.length) {
                this.items = nextItems;
                this.saveToStorage();
                this.notify('items_added', { items: added });
            }
            return { added, failed };
        }

        updateQuantity(identity, quantity) {
            const key = this.resolveKey(identity);
            if (!key || !this.items.has(key)) return false;
            const parsedQuantity = toInt(quantity);
            if (parsedQuantity <= 0) return this.removeItem(identity);
            const item = this.items.get(key);
            item.quantity = Math.min(parsedQuantity, item.max_quantity || 9999);
            this.items.set(key, item);
            this.saveToStorage();
            this.notify('quantity_updated', { line_key: key, product_id: item.product_id, variation_id: item.variation_id, quantity: item.quantity });
            return true;
        }

        removeItem(identity) {
            const key = this.resolveKey(identity);
            if (!key || !this.items.has(key)) return false;
            const item = this.items.get(key);
            this.items.delete(key);
            this.saveToStorage();
            this.notify('item_removed', { line_key: key, product_id: item.product_id, variation_id: item.variation_id });
            return true;
        }

        removeItems(identities) {
            const requested = Array.isArray(identities) ? identities : [];
            const removed = [];
            requested.forEach((identity) => {
                const key = this.resolveKey(identity);
                if (key && this.items.has(key)) {
                    this.items.delete(key);
                    removed.push(key);
                }
            });
            if (removed.length) {
                this.saveToStorage();
                this.notify('items_removed', { line_keys: removed });
            }
            return removed;
        }

        getItems() {
            return Array.from(this.items.values());
        }

        getItem(identity) {
            const key = this.resolveKey(identity);
            return key && this.items.has(key) ? this.items.get(key) : null;
        }

        getTotal() {
            return this.getItems().reduce((total, item) => total + (toPrice(item.price) * toInt(item.quantity)), 0);
        }

        getItemCount() {
            return this.getItems().reduce((count, item) => count + toInt(item.quantity), 0);
        }

        clear() {
            this.items.clear();
            this.saveToStorage();
            this.notify('order_cleared', {});
        }

        subscribe(callback) {
            if (typeof callback !== 'function') return () => {};
            this.subscribers.push(callback);
            return () => this.unsubscribe(callback);
        }

        unsubscribe(callback) {
            this.subscribers = this.subscribers.filter((subscriber) => subscriber !== callback);
        }

        notify(event, data = {}) {
            const state = {
                event,
                data,
                items: this.getItems(),
                total: this.getTotal(),
                itemCount: this.getItemCount(),
            };
            this.subscribers.slice().forEach((callback) => {
                try { callback(state); } catch (error) { console.error('LiveOrder: subscriber error'); }
            });
        }

        resolveKey(identity) {
            if (identity && typeof identity === 'object') return lineKey(identity);
            const value = String(identity || '');
            if (this.items.has(value)) return value;
            const numeric = toInt(value);
            for (const [key, item] of this.items.entries()) {
                if (numeric && (item.product_id === numeric || item.variation_id === numeric)) return key;
            }
            return value;
        }

        loadFromStorage() {
            try {
                const stored = window.sessionStorage && window.sessionStorage.getItem(this.storageKey);
                if (!stored) return;
                const parsed = JSON.parse(stored);
                const values = Array.isArray(parsed) ? parsed : Object.values(parsed.items || parsed || {});
                this.items.clear();
                values.forEach((item) => {
                    const normalized = normalizeItem(item, item.quantity || 1);
                    if (normalized.product_id && normalized.quantity > 0) this.items.set(normalized.line_key, normalized);
                });
            } catch (error) {
                console.error('LiveOrder: storage load failed');
            }
        }

        saveToStorage() {
            try {
                if (window.sessionStorage) window.sessionStorage.setItem(this.storageKey, JSON.stringify(this.getItems()));
            } catch (error) {
                console.error('LiveOrder: storage save failed');
            }
        }

        static getInstance() {
            if (!instance) instance = new LiveOrder();
            return instance;
        }
    }

    window.B2BSK = window.B2BSK || {};
    window.B2BSK.LiveOrder = LiveOrder;
    if (typeof module !== 'undefined' && module.exports) module.exports = LiveOrder;
})(window);

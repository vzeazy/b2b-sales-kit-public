/**
 * LiveOrderManager - legacy/global B2B portal order state.
 *
 * Kept compatible with the historical object API while using variation-aware
 * line identities and the shared addItems contract.
 */
(function(window) {
    'use strict';

    function toInt(value) {
        const parsed = Number.parseInt(value, 10);
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function toPrice(value) {
        const parsed = Number.parseFloat(value);
        return Number.isFinite(parsed) ? parsed : 0;
    }

    function getLineKey(item) {
        const variationId = toInt(item && item.variation_id);
        const productId = toInt(item && (item.product_id || item.id));
        return variationId ? `variation-${variationId}` : `product-${productId}`;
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
            line_key: getLineKey({ product_id: productId, variation_id: variationId }),
            client_key: item && item.client_key ? String(item.client_key) : getLineKey({ product_id: productId, variation_id: variationId }),
            name: (item && (item.name || item.title)) || '',
            sku: (item && item.sku) || '',
            price,
            formatted_price: (item && (item.formatted_price || item.price_html)) || '',
            quantity,
            stock_status: (item && item.stock_status) || 'instock',
            max_quantity: toInt(item && item.max_quantity) || 9999,
            quantity_rules: (item && item.quantity_rules) || {},
            purchasable: item && item.purchasable !== false,
            custom_price: item && item.custom_price !== undefined ? item.custom_price : undefined,
            image: (item && item.image) || null,
        };
    }

    window.B2BSK = window.B2BSK || {};
    window.B2BSK.LiveOrderManager = {
        items: {},
        subscribers: [],
        customerId: null,
        isInitialized: false,
        storageKey: 'b2bsk_live_order',

        init: function() {
            if (this.isInitialized) return;
            this.loadFromStorage();
            window.addEventListener('storage', this.handleStorageChange.bind(this));
            this.isInitialized = true;
            this.notify('initialized', {});
        },

        loadFromStorage: function() {
            try {
                const stored = window.sessionStorage && window.sessionStorage.getItem(this.storageKey);
                if (!stored) return;
                const data = JSON.parse(stored);
                const values = Array.isArray(data) ? data : Object.values(data.items || data || {});
                this.items = {};
                values.forEach((item) => {
                    const normalized = normalizeItem(item, item.quantity || 1);
                    if (normalized.product_id && normalized.quantity > 0) this.items[normalized.line_key] = normalized;
                });
            } catch (error) {
                console.error('LiveOrderManager: storage load failed');
            }
        },

        saveToStorage: function() {
            try {
                if (window.sessionStorage) window.sessionStorage.setItem(this.storageKey, JSON.stringify({ items: this.items, timestamp: Date.now() }));
            } catch (error) {
                console.error('LiveOrderManager: storage save failed');
            }
        },

        handleStorageChange: function(event) {
            if (event.key === this.storageKey) {
                this.loadFromStorage();
                this.notify('storage_updated', {});
            }
        },

        setCustomer: function(customerId) {
            if (String(this.customerId || '') !== String(customerId || '')) {
                this.customerId = customerId || null;
                this.clear();
            }
        },

        addItem: function(productData, quantity, options = {}) {
            const item = normalizeItem(productData, quantity === undefined ? productData && productData.quantity : quantity);
            if (!item.product_id || item.quantity <= 0) return false;
            const result = this.addItems([item], options);
            if (options.showFeedback !== false && result.added.length) this.showAddedFeedback(item.name);
            return result.added.length > 0;
        },

        addItems: function(items, options = {}) {
            if (!Array.isArray(items) || !items.length) return { added: [], failed: [] };
            const next = { ...this.items };
            const added = [];
            const failed = [];
            items.forEach((rawItem, index) => {
                const item = normalizeItem(rawItem, rawItem && rawItem.quantity);
                if (!item.product_id || item.quantity <= 0) {
                    failed.push({ client_key: rawItem && rawItem.client_key ? rawItem.client_key : `line-${index + 1}`, status: 'failed', reason_code: 'invalid_quantity' });
                    return;
                }
                const existing = next[item.line_key];
                next[item.line_key] = { ...(existing || {}), ...item, quantity: existing && !options.replace ? existing.quantity + item.quantity : item.quantity };
                added.push({ client_key: item.client_key, line_key: item.line_key, status: 'added', product_id: item.product_id, variation_id: item.variation_id, quantity: item.quantity });
            });
            if (added.length) {
                this.items = next;
                this.saveToStorage();
                this.notify('items_added', { items: added });
            }
            return { added, failed };
        },

        resolveKey: function(identity) {
            if (identity && typeof identity === 'object') return getLineKey(identity);
            const value = String(identity || '');
            if (this.items[value]) return value;
            const numeric = toInt(value);
            return Object.keys(this.items).find((key) => numeric && (this.items[key].product_id === numeric || this.items[key].variation_id === numeric)) || value;
        },

        updateQuantity: function(identity, newQuantity) {
            const key = this.resolveKey(identity);
            if (!this.items[key]) return false;
            const quantity = toInt(newQuantity);
            if (quantity <= 0) return this.removeItem(identity);
            this.items[key].quantity = Math.min(quantity, this.items[key].max_quantity || 9999);
            this.saveToStorage();
            this.notify('quantity_updated', { line_key: key, quantity: this.items[key].quantity });
            return true;
        },

        removeItem: function(identity) {
            const key = this.resolveKey(identity);
            if (!this.items[key]) return false;
            delete this.items[key];
            this.saveToStorage();
            this.notify('item_removed', { line_key: key });
            return true;
        },

        removeItems: function(identities) {
            const removed = [];
            (Array.isArray(identities) ? identities : []).forEach((identity) => {
                const key = this.resolveKey(identity);
                if (this.items[key]) {
                    delete this.items[key];
                    removed.push(key);
                }
            });
            if (removed.length) {
                this.saveToStorage();
                this.notify('items_removed', { line_keys: removed });
            }
            return removed;
        },

        getItems: function() { return Object.values(this.items); },
        getItem: function(identity) { const key = this.resolveKey(identity); return this.items[key] || null; },
        getSubtotal: function() { return this.getItems().reduce((total, item) => total + (toPrice(item.price) * item.quantity), 0); },
        getTotal: function() { return this.getSubtotal(); },
        getTotalItems: function() { return this.getItems().reduce((count, item) => count + toInt(item.quantity), 0); },
        getItemCount: function() { return this.getTotalItems(); },
        getTotalProducts: function() { return this.getItems().length; },

        clear: function() {
            this.items = {};
            this.saveToStorage();
            this.notify('order_cleared', {});
        },

        subscribe: function(callback) {
            if (typeof callback !== 'function') return () => {};
            this.subscribers.push(callback);
            return () => this.unsubscribe(callback);
        },

        unsubscribe: function(callback) { this.subscribers = this.subscribers.filter((subscriber) => subscriber !== callback); },
        notify: function(event, data = {}) {
            const state = { event, data, items: this.getItems(), subtotal: this.getSubtotal(), total: this.getTotal(), totalItems: this.getTotalItems(), totalProducts: this.getTotalProducts(), isEmpty: this.getTotalProducts() === 0 };
            this.subscribers.slice().forEach((callback) => { try { callback(state); } catch (error) { console.error('LiveOrderManager: subscriber error'); } });
        },

        getState: function() { return { items: this.getItems(), customerId: this.customerId, subtotal: this.getSubtotal(), totalItems: this.getTotalItems(), totalProducts: this.getTotalProducts(), isEmpty: this.getTotalProducts() === 0 }; },

        formatPrice: function(price) {
            const format = window.b2bsk_create_order && window.b2bsk_create_order.currency_format;
            if (!format) return `$${toPrice(price).toFixed(2)}`;
            let formatted = toPrice(price).toFixed(format.decimals);
            if (format.thousand_sep) formatted = formatted.replace(/\B(?=(\d{3})+(?!\d))/g, format.thousand_sep);
            if (format.decimal_sep !== '.') formatted = formatted.replace('.', format.decimal_sep);
            return format.format.replace('%1$s', format.symbol).replace('%2$s', formatted);
        },

        showAddedFeedback: function(productName) {
            const toast = document.createElement('div');
            toast.className = 'b2bsk-toast b2bsk-toast-success';
            const text = document.createElement('span');
            text.textContent = `${productName || 'Item'} added to order`;
            toast.appendChild(text);
            document.body.appendChild(toast);
            setTimeout(() => toast.classList.add('show'), 10);
            setTimeout(() => { toast.classList.remove('show'); setTimeout(() => toast.remove(), 300); }, 3000);
        },

        submitToCart: function(options = {}) {
            const items = this.getItems();
            if (!items.length) return Promise.reject(new Error('No items in order'));
            const payload = items.map((item) => ({ client_key: item.client_key, product_id: item.product_id, variation_id: item.variation_id || 0, variation: item.variation || {}, quantity: item.quantity }));
            return window.jQuery.ajax({
                url: window.b2bsk_portal?.ajax_url || window.ajaxurl,
                type: 'POST',
                data: { action: 'b2bsk_ordering_suite_add_to_cart', nonce: window.b2bsk_portal?.nonce || '', items: JSON.stringify(payload), clear_cart: false, customer_id: this.customerId || 0 },
            }).done((response) => {
                if (response.success) {
                    const results = response.data && Array.isArray(response.data.results) ? response.data.results : [];
                    const failed = results.filter((result) => result.status === 'failed');
                    const added = results.filter((result) => result.status === 'added');
                    if (failed.length && added.length) this.removeItems(added.map((result) => result.client_key || result.line_key || result.variation_id || result.product_id));
                    else this.clear();
                }
                if (options.redirect !== false && response.success && response.data && response.data.cart_url && !(response.data.results || []).some((result) => result.status === 'failed')) window.location.href = response.data.cart_url;
            });
        },
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => window.B2BSK.LiveOrderManager.init());
    else window.B2BSK.LiveOrderManager.init();
})(window);

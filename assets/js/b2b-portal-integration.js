/**
 * B2B Portal Integration Script
 * 
 * Connects the Quick Order React app with LiveOrder for unified state management
 * across the B2B Portal tabs.
 * 
 * @package B2B Sales Kit
 * @version 1.0.0
 */
(function($, window) {
    'use strict';

    const B2BPortalIntegration = {
        // Current active tab
        activeTab: null,
        
        // LiveOrder instance
        liveOrder: null,
        
        // Quick Order app reference
        quickOrderApp: null,

        /**
         * Initialize the integration
         */
        init: function() {
            
            // Wait for LiveOrder to be available
            if (!window.B2BSK || !window.B2BSK.LiveOrder) {
                console.error('❌ B2B Portal Integration: LiveOrder not available');
                return;
            }

            // Get LiveOrder instance
            this.liveOrder = window.B2BSK.LiveOrder.getInstance();
            
            // Detect active tab
            this.detectActiveTab();
            
            // Initialize based on active tab
            this.initializeActiveTab();
            
            // Setup tab switching handler
            this.setupTabSwitching();
            
            // Initialize unified order sidebar
            this.initializeOrderSidebar();
            
            
        },

        /**
         * Detect which tab is currently active
         */
        detectActiveTab: function() {
            const urlParams = new URLSearchParams(window.location.search);
            this.activeTab = urlParams.get('tab') || 'dashboard';
        },

        /**
         * Initialize the active tab
         */
        initializeActiveTab: function() {
            switch (this.activeTab) {
                case 'quickorder':
                    this.initializeQuickOrderTab();
                    break;
                case 'reorder':
                    // Re-order tab is already initialized by its own script
                    break;
            }
        },

        /**
         * Initialize Quick Order tab with LiveOrder integration
         */
        initializeQuickOrderTab: function() {
            
            
            // Wait for React mount point
            const mountPoint = document.getElementById('b2bsk-quick-order-root');
            if (!mountPoint) {
                console.error('❌ B2B Portal Integration: Mount point #b2bsk-quick-order-root not found');
                return;
            }
            

            // Create external order manager adapter for React
            const wrappedMap = new Map();
            const externalOrderManager = {
                // State methods
                getState: () => {
                    const items = this.liveOrder.getItems();
                    return {
                        items: items,
                        isEmpty: items.length === 0,
                        subtotal: this.liveOrder.getTotal(),
                        totalItems: this.liveOrder.getItemCount(),
                        totalProducts: items.length
                    };
                },

                // Item management
                addItem: (productData, quantity, options = {}) => {
                    return this.liveOrder.addItem({
                        ...productData,
                        product_id: productData.product_id || (productData.variation_id ? productData.parent_id : productData.id),
                        variation_id: productData.variation_id || 0,
                        variation: productData.variation || productData.variation_attributes || {},
                        custom_price: options.custom_price ?? productData.custom_price,
                        name: productData.name,
                        price: parseFloat(productData.price) || 0,
                        sku: productData.sku || ''
                    }, quantity || 1, options);
                },

                addItems: (items, options = {}) => {
                    if (typeof this.liveOrder.addItems === 'function') {
                        return this.liveOrder.addItems(items, options);
                    }
                    const added = [];
                    (Array.isArray(items) ? items : []).forEach((item) => {
                        this.liveOrder.addItem(item, item.quantity, options);
                        added.push({ client_key: item.client_key, variation_id: item.variation_id || 0, product_id: item.product_id || item.id, quantity: item.quantity, status: 'added' });
                    });
                    return { added, failed: [] };
                },

                updateQuantity: (productId, quantity) => {
                    this.liveOrder.updateQuantity(productId, quantity);
                },

                removeItem: (productId) => {
                    return this.liveOrder.removeItem(productId);
                },

                removeItems: (identities) => {
                    if (typeof this.liveOrder.removeItems === 'function') return this.liveOrder.removeItems(identities);
                    return (Array.isArray(identities) ? identities : []).map((identity) => this.liveOrder.removeItem(identity));
                },

                clear: () => {
                    this.liveOrder.clear();
                },

                // Subscribe/unsubscribe
                subscribe: (callback) => {
                    // Wrap callback to provide expected format for React hook
                    const wrappedCallback = () => {
                        callback({
                            items: this.liveOrder.getItems(),
                            total: this.liveOrder.getTotal(),
                            itemCount: this.liveOrder.getItemCount()
                        });
                    };

                    // Store the wrapped callback in the map
                    wrappedMap.set(callback, wrappedCallback);

                    // Subscribe to underlying LiveOrder; it returns an unsubscribe function
                    const underlyingUnsub = this.liveOrder.subscribe(wrappedCallback);

                    // Return a proper unsubscribe function
                    return () => {
                        try {
                            if (typeof underlyingUnsub === 'function') {
                                underlyingUnsub();
                            } else if (this.liveOrder && typeof this.liveOrder.unsubscribe === 'function') {
                                this.liveOrder.unsubscribe(wrappedCallback);
                            }
                        } finally {
                            // Always clean up our wrapper map
                            wrappedMap.delete(callback);
                        }
                    };
                },

                unsubscribe: (callback) => {
                    if (wrappedMap.has(callback)) {
                        const wrappedCallback = wrappedMap.get(callback);
                        if (this.liveOrder && typeof this.liveOrder.unsubscribe === 'function') {
                            this.liveOrder.unsubscribe(wrappedCallback);
                        }
                        wrappedMap.delete(callback);
                    }
                },

                // Submit to cart
                submitToCart: (options = {}) => {
                    const items = this.liveOrder.getItems();
                    if (items.length === 0) {
                        return Promise.reject('No items in order');
                    }

                    // Prepare items for submission
                    const cartItems = items.map(item => ({
                        client_key: item.client_key || item.line_key,
                        product_id: item.product_id,
                        variation_id: item.variation_id || 0,
                        variation: item.variation || item.variation_attributes || {},
                        quantity: item.quantity
                    }));

                    // Use unified AJAX endpoint
                    return $.ajax({
                        url: window.b2bsk_portal?.ajax_url || ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'b2bsk_ordering_suite_add_to_cart',
                            nonce: window.b2bsk_portal?.nonce || '',
                            items: JSON.stringify(cartItems),
                            clear_cart: false,
                            customer_id: 0
                        }
                    }).done((response) => {
                        if (response.success) {
                            const results = response.data && Array.isArray(response.data.results) ? response.data.results : [];
                            const failed = results.filter((result) => result.status === 'failed');
                            const added = results.filter((result) => result.status === 'added');
                            if (failed.length && added.length && typeof this.liveOrder.removeItems === 'function') {
                                this.liveOrder.removeItems(added.map((result) => result.client_key || result.line_key || result.variation_id || result.product_id));
                            } else {
                                this.liveOrder.clear();
                            }
                            if (options.redirect !== false && response.data.cart_url && !failed.length) {
                                window.location.href = response.data.cart_url;
                            }
                        }
                    });
                }
            };

            // Store reference
            this.externalOrderManager = externalOrderManager;

            // Set data attribute for React app
            mountPoint.setAttribute('data-external-order-manager', 'true');
            
            // Make it available globally for React to pick up
            window.B2BSK_EXTERNAL_ORDER_MANAGER = externalOrderManager;
            

            // Trigger React app mount if not already mounted
            if (window.mountQuickOrderApp) {
                window.mountQuickOrderApp();
            } else {
                console.warn('⚠️ B2B Portal Integration: window.mountQuickOrderApp not available');
            }
        },

        /**
         * Setup tab switching handlers
         */
        setupTabSwitching: function() {
            // Listen for tab clicks
            $('.b2bsk-portal-nav-item').on('click', (e) => {
                // Update active tab
                const href = $(e.currentTarget).attr('href');
                const match = href.match(/tab=([^&]+)/);
                if (match) {
                    this.activeTab = match[1];
                    // Reinitialize if switching to quick order
                    if (this.activeTab === 'quickorder') {
                        setTimeout(() => this.initializeQuickOrderTab(), 100);
                    }
                }
            });
        },

        /**
         * Initialize unified order sidebar
         */
        initializeOrderSidebar: function() {
            // The sidebar is already initialized by UnifiedOrderSidebar.js
            // Just ensure LiveOrder is being used
            if (window.B2BSK && window.B2BSK.UnifiedOrderSidebar) {
            }
        }
    };

    // Initialize when DOM is ready
    $(document).ready(function() {
        // Only initialize on B2B Portal pages
        if ($('.b2bsk-portal').length > 0) {
            B2BPortalIntegration.init();
        }
    });

})(jQuery, window);
/**
 * Quick Order Store
 * 
 * Centralized state management using Zustand for the Quick Order application.
 * Integrates with LiveOrder.js for unified cart state across ordering pads.
 */

import { create } from 'zustand';

// Get LiveOrder instance
const getLiveOrder = () => {
    if (typeof window !== 'undefined' && window.B2BSK && window.B2BSK.LiveOrder) {
        return window.B2BSK.LiveOrder.getInstance();
    }
    console.warn('LiveOrder.js not available, using local state');
    return null;
};

export const useQuickOrderStore = create((set, get) => {
    // Initialize LiveOrder subscription
    const liveOrder = getLiveOrder();
    
    // Initialize pendingCart with LiveOrder items
    const initialPendingCart = liveOrder ? liveOrder.getItems() : [];
    
    if (liveOrder) {
        // Subscribe to LiveOrder changes to sync pendingCart
        liveOrder.subscribe((orderState) => {
            const items = orderState.items || [];
            // Convert LiveOrder format to React format
            const reactItems = items.map(item => ({
                id: item.product_id,
                product_id: item.product_id,
                name: item.name,
                sku: item.sku || '',
                price: parseFloat(item.price) || 0,
                quantity: item.quantity,
                formatted_price: item.formatted_price || ('$' + parseFloat(item.price || 0).toFixed(2))
            }));
            set({ pendingCart: reactItems });
        });
    }
    
    return {
        // Search & Filters
        searchTerm: '',
        category: '',
        
        // Customer context (for admin usage)
        customerId: '',
        
        // Hierarchical view settings - initialize from PHP data or defaults
        viewMode: window.b2bsk_quick_order_data?.user_preferences?.view_mode || 'flat', // 'flat' or 'hierarchical'
        hierarchyType: window.b2bsk_quick_order_data?.user_preferences?.hierarchy_type || 'category', // 'category', 'recent_orders', 'custom'
        groupingConfig: {}, // Flexible configuration from shortcode/context
        
        // Products
        products: [],
        groups: [], // For hierarchical view
        totalProducts: 0,
        totalGroups: 0,
        currentPage: 1,
        totalPages: 1,
        isLoading: false,
        error: null,
        
        // Sorting
        sortConfig: {
            key: null,        // 'name', 'sku', 'price', 'stock_status'
            direction: null   // 'asc', 'desc', null
        },
        
        // Cart - synced with LiveOrder
        pendingCart: initialPendingCart.map(item => ({
            id: item.product_id,
            product_id: item.product_id,
            name: item.name,
            sku: item.sku || '',
            price: parseFloat(item.price) || 0,
            quantity: item.quantity,
            formatted_price: '$' + parseFloat(item.price || 0).toFixed(2)
        })),
        
        // Notifications
        notifications: [],
        
        // Actions
        setSearchTerm: (term) => set({ searchTerm: term }),
        setCategory: (category) => set({ category }),
        setCustomerId: (customerId) => set({ customerId }),
        setViewMode: (viewMode) => set({ viewMode }),
        setHierarchyType: (hierarchyType) => set({ hierarchyType }),
        setGroups: (groups) => set({ groups }),
        setGroupingConfig: (groupingConfig) => set({ groupingConfig }),
        // Allow external integrations (React hook) to directly set pending cart
        setPendingCart: (items) => set({ pendingCart: items }),
        setProducts: (products) => {
            if (typeof products === 'function') {
                // Handle function updates (for infinite scroll append)
                const currentProducts = get().products;
                const newProducts = products(currentProducts);
                set({ products: newProducts });
            } else {
                // Handle direct array updates
                set({ products });
            }
        },
        setLoading: (isLoading) => set({ isLoading }),
        setError: (error) => set({ error }),
        setSortConfig: (sortConfig) => set({ sortConfig }),
        
        addToCart: (product, quantity) => {
            const liveOrder = getLiveOrder();
            
            if (liveOrder) {
                // Use LiveOrder for state management
                liveOrder.addItem({
                    product_id: product.id,
                    name: product.name,
                    price: parseFloat(product.price) || 0,
                    formatted_price: product.price_html || product.formatted_price,
                    sku: product.sku || '',
                    quantity: quantity
                });
                // pendingCart will be updated via subscription
            } else {
                // Fallback to local state
                const { pendingCart } = get();
                const existingItem = pendingCart.find(item => item.id === product.id);
                
                if (existingItem) {
                    set({
                        pendingCart: pendingCart.map(item =>
                            item.id === product.id
                                ? { ...item, quantity: item.quantity + quantity }
                                : item
                        )
                    });
                } else {
                    set({
                        pendingCart: [...pendingCart, { ...product, quantity }]
                    });
                }
            }
        },
        
        updateCartItem: (productId, quantity) => {
            const liveOrder = getLiveOrder();
            
            if (liveOrder) {
                // Use LiveOrder for state management
                if (quantity <= 0) {
                    liveOrder.removeItem(productId);
                } else {
                    liveOrder.updateQuantity(productId, quantity);
                }
                // pendingCart will be updated via subscription
            } else {
                // Fallback to local state
                const { pendingCart } = get();
                if (quantity <= 0) {
                    set({
                        pendingCart: pendingCart.filter(item => item.id !== productId)
                    });
                } else {
                    set({
                        pendingCart: pendingCart.map(item =>
                            item.id === productId
                                ? { ...item, quantity }
                                : item
                        )
                    });
                }
            }
        },
        
        clearCart: () => {
            const liveOrder = getLiveOrder();
            
            if (liveOrder) {
                liveOrder.clear();
                // pendingCart will be updated via subscription
            } else {
                set({ pendingCart: [] });
            }
        },
        
        // Get cart total from LiveOrder
        getCartTotal: () => {
            const liveOrder = getLiveOrder();
            if (liveOrder) {
                return liveOrder.getTotal();
            }
            // Fallback calculation
            const { pendingCart } = get();
            return pendingCart.reduce((total, item) => total + (item.price * item.quantity), 0);
        },
        
        // Get item count from LiveOrder
        getItemCount: () => {
            const liveOrder = getLiveOrder();
            if (liveOrder) {
                return liveOrder.getItemCount();
            }
            // Fallback calculation
            const { pendingCart } = get();
            return pendingCart.reduce((count, item) => count + item.quantity, 0);
        },
        
        // Notification actions
        addNotification: (message, type = 'success', duration = 3000) => {
            const id = Date.now() + Math.random();
            const notification = { id, message, type, duration };
            
            set(state => ({
                notifications: [...state.notifications, notification]
            }));
            
            // Auto-remove notification after duration
            if (duration > 0) {
                setTimeout(() => {
                    set(state => ({
                        notifications: state.notifications.filter(n => n.id !== id)
                    }));
                }, duration);
            }
        },
        
        removeNotification: (id) => {
            set(state => ({
                notifications: state.notifications.filter(n => n.id !== id)
            }));
        },
    };
});

// Export to global scope for admin usage
if (typeof window !== 'undefined') {
    window.useQuickOrderStore = useQuickOrderStore;
}
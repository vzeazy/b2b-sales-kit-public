/**
 * useExternalOrderManager - Hook to bridge external order manager with React app
 * 
 * Allows the Quick Order React app to use an external order manager
 * (like LiveOrderManager) when provided, while maintaining internal state compatibility
 */

import { useEffect, useCallback } from '@wordpress/element';
import { useQuickOrderStore } from '../store/quickOrderStore';

export function useExternalOrderManager(externalOrderManager) {
    const { 
        pendingCart,
        setPendingCart,
        addToCart: internalAddToCart,
        updateCartItem: internalUpdateCartItem,
        clearCart: internalClearCart
    } = useQuickOrderStore();

    // Sync external state to internal state
    useEffect(() => {
        if (!externalOrderManager || typeof externalOrderManager !== 'object') return;
        if (!externalOrderManager.subscribe || typeof externalOrderManager.subscribe !== 'function') return;
        if (!externalOrderManager.getState || typeof externalOrderManager.getState !== 'function') return;

        // Subscribe to external manager changes
        const handleExternalUpdate = (orderState) => {
            // Handle both direct items array and order state object
            const items = Array.isArray(orderState) ? orderState : (orderState.items || []);
            
            if (!Array.isArray(items)) return;
            
            // Convert external format to internal format
            const internalItems = items.map(item => ({
                id: item.product_id, // React app expects 'id' field
                product_id: item.product_id,
                name: item.name,
                sku: item.sku || '-',
                price: parseFloat(item.price) || 0,
                quantity: item.quantity,
                stock_status: item.stock_status || 'instock',
                max_quantity: item.max_quantity || 9999,
                formatted_price: '$' + parseFloat(item.price || 0).toFixed(2)
            }));
            
            setPendingCart(internalItems);
        };

        let wrappedCallback = null;
        
        try {
            wrappedCallback = externalOrderManager.subscribe(handleExternalUpdate);

            if (typeof wrappedCallback !== 'function') {
                wrappedCallback = () => {};
            }

            const currentState = externalOrderManager.getState();

            if (currentState) {
                handleExternalUpdate(currentState);
            }
        } catch (error) {
            console.error('Error setting up external order manager:', error);
            wrappedCallback = () => {}; // Ensure we have a function for cleanup
        }

        // Cleanup
        return () => {
            if (typeof wrappedCallback === 'function') {
                // wrappedCallback is the unsubscribe function returned by subscribe
                wrappedCallback();
            }
        };
    }, [externalOrderManager, setPendingCart]);

    // Override add to cart
    const addToCart = useCallback((product, quantity = 1) => {
        if (externalOrderManager && typeof externalOrderManager.addItem === 'function') {
            try {
                // Use external manager
                externalOrderManager.addItem({
                    product_id: product.id,
                    name: product.name,
                    sku: product.sku,
                    price: product.price,
                    formatted_price: product.formatted_price,
                    stock_status: product.stock_status,
                    max_quantity: product.stock_quantity || 9999
                }, quantity, { showFeedback: false });
            } catch (error) {
                console.error('Error adding item via external manager:', error);
                // Fallback to internal store
                internalAddToCart(product, quantity);
            }
        } else {
            // Use internal store
            internalAddToCart(product, quantity);
        }
    }, [externalOrderManager, internalAddToCart]);

    // Override update quantity
    const updateQuantity = useCallback((productId, quantity) => {
        if (externalOrderManager && typeof externalOrderManager.updateQuantity === 'function') {
            try {
                externalOrderManager.updateQuantity(productId, quantity);
            } catch (error) {
                console.error('Error updating quantity via external manager:', error);
                internalUpdateCartItem(productId, quantity);
            }
        } else {
            internalUpdateCartItem(productId, quantity);
        }
    }, [externalOrderManager, internalUpdateCartItem]);

    // Override remove from cart
    const removeFromCart = useCallback((productId) => {
        if (externalOrderManager && typeof externalOrderManager.removeItem === 'function') {
            try {
                externalOrderManager.removeItem(productId);
            } catch (error) {
                console.error('Error removing item via external manager:', error);
                internalUpdateCartItem(productId, 0);
            }
        } else {
            internalUpdateCartItem(productId, 0);
        }
    }, [externalOrderManager, internalUpdateCartItem]);

    // Override clear cart
    const clearCart = useCallback(() => {
        if (externalOrderManager && typeof externalOrderManager.clear === 'function') {
            try {
                externalOrderManager.clear();
            } catch (error) {
                console.error('Error clearing cart via external manager:', error);
                internalClearCart();
            }
        } else {
            internalClearCart();
        }
    }, [externalOrderManager, internalClearCart]);

    // Override submit to WooCommerce cart
    const submitToWooCart = useCallback(async () => {
        if (externalOrderManager && typeof externalOrderManager.submitToCart === 'function') {
            try {
                // Use external manager's submit method
                return await externalOrderManager.submitToCart({ redirect: true });
            } catch (error) {
                console.error('Error submitting cart via external manager:', error);
                // Fallback: no internal submit method exists; clearCart as a safe no-op placeholder
                internalClearCart();
                return { success: false };
            }
        } else {
            // TODO: Implement internal submit flow if required (no submit method in store currently)
            console.warn('submitToWooCart called without external manager; no internal submit implemented.');
            return { success: false };
        }
    }, [externalOrderManager, internalClearCart]);

    return {
        isExternal: !!externalOrderManager,
        addToCart,
        updateQuantity,
        removeFromCart,
        clearCart,
        submitToWooCart
    };
}
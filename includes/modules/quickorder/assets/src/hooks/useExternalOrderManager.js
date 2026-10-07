/**
 * Bridge an external order manager into the Quick Order store.
 */
import { useCallback, useEffect } from '@wordpress/element';
import { useQuickOrderStore } from '../store/quickOrderStore';

function mapExternalItem(item = {}) {
    const variationId = Number.parseInt(item.variation_id, 10) || 0;
    const productId = Number.parseInt(item.product_id ?? (variationId ? item.parent_id : item.id), 10) || 0;
    return {
        ...item,
        id: variationId || productId,
        product_id: productId,
        variation_id: variationId,
        variation: item.variation || item.variation_attributes || {},
        line_key: variationId ? `variation-${variationId}` : `product-${productId}`,
        price: Number.parseFloat(item.price) || 0,
        quantity: Number.parseInt(item.quantity, 10) || 0,
        sku: item.sku || '',
    };
}

export function useExternalOrderManager(externalOrderManager) {
    const setPendingCart = useQuickOrderStore((state) => state.setPendingCart);
    const internalAddToCart = useQuickOrderStore((state) => state.addToCart);
    const internalAddBatch = useQuickOrderStore((state) => state.addBatchToCart);
    const internalUpdate = useQuickOrderStore((state) => state.updateCartItem);
    const internalClear = useQuickOrderStore((state) => state.clearCart);

    useEffect(() => {
        if (!externalOrderManager || typeof externalOrderManager.subscribe !== 'function' || typeof externalOrderManager.getState !== 'function') return undefined;
        const handleUpdate = (orderState) => {
            const items = Array.isArray(orderState) ? orderState : orderState?.items;
            if (Array.isArray(items)) setPendingCart(items.map(mapExternalItem));
        };
        let unsubscribe = () => {};
        try {
            const maybeUnsubscribe = externalOrderManager.subscribe(handleUpdate);
            if (typeof maybeUnsubscribe === 'function') unsubscribe = maybeUnsubscribe;
            handleUpdate(externalOrderManager.getState());
        } catch (error) {
            console.error('Quick Order: external manager bridge failed');
        }
        return () => unsubscribe();
    }, [externalOrderManager, setPendingCart]);

    const addToCart = useCallback((product, quantity = 1, options = {}) => {
        if (externalOrderManager && typeof externalOrderManager.addItem === 'function') {
            try {
                return externalOrderManager.addItem({
                    ...product,
                    product_id: product.product_id || (product.variation_id ? product.parent_id : product.id),
                    variation_id: product.variation_id || 0,
                    variation: product.variation || product.variation_attributes || {},
                    custom_price: options.custom_price ?? product.custom_price,
                }, quantity, { ...options, showFeedback: false });
            } catch (error) {
                console.error('Quick Order: external add failed');
            }
        }
        return internalAddToCart(product, quantity, options);
    }, [externalOrderManager, internalAddToCart]);

    const addItems = useCallback((items, options = {}) => {
        if (externalOrderManager && typeof externalOrderManager.addItems === 'function') {
            try { return Promise.resolve(externalOrderManager.addItems(items, options)); } catch (error) { console.error('Quick Order: external batch add failed'); }
        }
        return internalAddBatch(items, null, options);
    }, [externalOrderManager, internalAddBatch]);

    const updateQuantity = useCallback((identity, quantity) => {
        if (externalOrderManager && typeof externalOrderManager.updateQuantity === 'function') {
            try { return externalOrderManager.updateQuantity(identity, quantity); } catch (error) { console.error('Quick Order: external update failed'); }
        }
        return internalUpdate(identity, quantity);
    }, [externalOrderManager, internalUpdate]);

    const removeFromCart = useCallback((identity) => updateQuantity(identity, 0), [updateQuantity]);

    const clearCart = useCallback(() => {
        if (externalOrderManager && typeof externalOrderManager.clear === 'function') {
            try { return externalOrderManager.clear(); } catch (error) { console.error('Quick Order: external clear failed'); }
        }
        return internalClear();
    }, [externalOrderManager, internalClear]);

    const submitToWooCart = useCallback(async (options = {}) => {
        if (externalOrderManager && typeof externalOrderManager.submitToCart === 'function') return externalOrderManager.submitToCart(options);
        return { success: false };
    }, [externalOrderManager]);

    return { isExternal: Boolean(externalOrderManager), addToCart, addItems, updateQuantity, removeFromCart, clearCart, submitToWooCart };
}

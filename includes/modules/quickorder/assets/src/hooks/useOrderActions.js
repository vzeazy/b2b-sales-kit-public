import { useCallback } from '@wordpress/element';
import { useQuickOrderStore } from '../store/quickOrderStore';
import { useOrderManagerContext } from '../context/OrderManagerContext';

/**
 * Single order-manager path for simple rows, variation rows, portal, and
 * admin/customer contexts.
 *
 * @returns {{addItem: Function, addItems: Function, updateQuantity: Function, removeItem: Function, clear: Function}}
 */
export function useOrderActions() {
    const externalManager = useOrderManagerContext();
    const storeAddToCart = useQuickOrderStore((state) => state.addToCart);
    const storeAddBatch = useQuickOrderStore((state) => state.addBatchToCart);
    const storeUpdate = useQuickOrderStore((state) => state.updateCartItem);
    const storeClear = useQuickOrderStore((state) => state.clearCart);

    const addItem = useCallback((product, quantity = 1, options = {}) => {
        if (externalManager && typeof externalManager.addItem === 'function') {
            return externalManager.addItem(product, quantity, { ...options, showFeedback: false });
        }
        return storeAddToCart(product, quantity, options);
    }, [externalManager, storeAddToCart]);

    const addItems = useCallback((items, options = {}) => {
        if (externalManager && typeof externalManager.addItems === 'function') {
            return Promise.resolve(externalManager.addItems(items, options));
        }
        return storeAddBatch(items, null, options);
    }, [externalManager, storeAddBatch]);

    const updateQuantity = useCallback((identity, quantity) => {
        if (externalManager && typeof externalManager.updateQuantity === 'function') {
            return externalManager.updateQuantity(identity, quantity);
        }
        return storeUpdate(identity, quantity);
    }, [externalManager, storeUpdate]);

    const removeItem = useCallback((identity) => updateQuantity(identity, 0), [updateQuantity]);

    const clear = useCallback(() => {
        if (externalManager && typeof externalManager.clear === 'function') return externalManager.clear();
        return storeClear();
    }, [externalManager, storeClear]);

    return { addItem, addItems, updateQuantity, removeItem, clear, isExternal: Boolean(externalManager) };
}

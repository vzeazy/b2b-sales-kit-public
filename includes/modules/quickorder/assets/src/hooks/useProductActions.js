/**
 * Shared Product Actions Hook
 * 
 * Centralizes shared logic for handling quantity changes, cart additions,
 * and keyboard events used by both ProductRow and ProductCard components.
 */

import { useState } from '@wordpress/element';
import { useQuickOrderStore } from '../store/quickOrderStore';
import { useOrderManagerContext } from '../context/OrderManagerContext';
import { useExternalOrderManager } from './useExternalOrderManager';

export function useProductActions(product, customPrice = null) {
    const [quantity, setQuantity] = useState(1);
    const [isAdding, setIsAdding] = useState(false);
    
    // Get external order manager from context
    const externalOrderManager = useOrderManagerContext();
    
    // Use external manager methods if available, otherwise fall back to store
    const { addToCart } = externalOrderManager 
        ? useExternalOrderManager(externalOrderManager)
        : useQuickOrderStore();

    const settings = window.b2bsk_quick_order_data?.settings || {};
    const maxQuantity = settings.max_quantity_per_item || 999;

    const handleQuantityChange = (event) => {
        const value = parseInt(event.target.value) || 1;
        setQuantity(Math.max(1, Math.min(value, maxQuantity)));
    };

    const handleQuickAdd = (amount) => {
        const newQuantity = Math.min(quantity + amount, maxQuantity);
        setQuantity(newQuantity);
    };

    const handleAddToCart = async () => {
        if (isAdding || quantity <= 0 || product.stock_status === 'outofstock') return;

        setIsAdding(true);
        try {
            // Create product object with custom price if provided
            const productWithCustomPrice = {
                ...product,
                price: customPrice !== null ? parseFloat(customPrice) || product.price : product.price,
                formatted_price: customPrice !== null ? `$${parseFloat(customPrice || 0).toFixed(2)}` : product.formatted_price
            };
            
            addToCart(productWithCustomPrice, quantity);
            setQuantity(1); // Reset for next addition
        } catch (error) {
            console.error('Error in addToCart:', error);
        } finally {
            setIsAdding(false);
        }
    };

    const handleKeyPress = (event) => {
        if (event.key === 'Enter') {
            handleAddToCart();
        }
    };

    return {
        quantity,
        isAdding,
        maxQuantity,
        handleQuantityChange,
        handleQuickAdd,
        handleAddToCart,
        handleKeyPress,
    };
}
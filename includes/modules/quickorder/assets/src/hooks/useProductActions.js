/**
 * Shared actions for simple-product rows/cards.
 */

import { useState } from '@wordpress/element';
import { useOrderActions } from './useOrderActions';

function getRules(product, fallbackMax) {
    const rules = product?.quantity_rules || {};
    return {
        min: Number.parseInt(rules.min, 10) || 1,
        max: Number.parseInt(rules.max, 10) || fallbackMax,
        step: Number.parseInt(rules.step, 10) || 1,
    };
}

export function useProductActions(product, customPrice = null) {
    const settings = window.b2bsk_quick_order_data?.settings || {};
    const fallbackMax = Number.parseInt(settings.max_quantity_per_item, 10) || 999;
    const rules = getRules(product, fallbackMax);
    const [quantity, setQuantity] = useState(rules.min);
    const [isAdding, setIsAdding] = useState(false);
    const [isJustAdded, setIsJustAdded] = useState(false);
    const { addItem } = useOrderActions();

    const clamp = (value) => Math.max(rules.min, Math.min(value, rules.max));

    const handleQuantityChange = (event) => {
        const raw = event.target.value;
        const parsed = Number.parseInt(raw, 10);
        setQuantity(Number.isFinite(parsed) && parsed > 0 ? clamp(parsed) : rules.min);
    };

    const handleQuickAdd = (amount) => {
        const delta = Number.parseInt(amount, 10) || 0;
        if (delta <= 0) return;
        if (quantity <= rules.min && delta > rules.min) {
            setQuantity(clamp(delta));
        } else {
            setQuantity(clamp(quantity + delta));
        }
    };

    const handleAddToCart = async () => {
        if (!product || isAdding || quantity <= 0 || product.stock_status === 'outofstock') return;
        setIsAdding(true);
        try {
            const line = {
                ...product,
                product_id: product.product_id || product.id,
                variation_id: product.variation_id || 0,
                variation: product.variation || product.variation_attributes || {},
            };
            const options = {};
            if (customPrice !== null && customPrice !== '' && Number.isFinite(Number.parseFloat(customPrice))) {
                options.custom_price = Number.parseFloat(customPrice);
                line.custom_price = options.custom_price;
            }
            await Promise.resolve(addItem(line, quantity, options));
            setQuantity(rules.min);
            setIsJustAdded(true);
            setTimeout(() => setIsJustAdded(false), 1400);
        } catch (error) {
            console.error('Quick Order: add item failed');
        } finally {
            setIsAdding(false);
        }
    };

    const handleKeyDown = (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            handleAddToCart();
        }
    };

    return {
        quantity,
        isAdding,
        isJustAdded,
        maxQuantity: rules.max,
        quantityRules: rules,
        handleQuantityChange,
        handleQuickAdd,
        handleAddToCart,
        handleKeyDown,
        handleKeyPress: handleKeyDown,
    };
}

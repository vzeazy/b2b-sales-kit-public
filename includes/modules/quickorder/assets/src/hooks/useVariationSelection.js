import { useCallback } from '@wordpress/element';
import { useQuickOrderStore } from '../store/quickOrderStore';
import { validateDraftQuantity } from '../utils/quantityRules';

export { validateDraftQuantity } from '../utils/quantityRules';
/**
 * Bind a variation to centralized draft quantity state.
 *
 * @param {Object} variation Variation data.
 * @returns {Object} Draft state and handlers.
 */
export function useVariationSelection(variation) {
    const variationId = variation?.id;
    const draft = useQuickOrderStore((state) => state.draftQuantities[String(variationId)] || { rawValue: '', quantity: 0, status: 'draft' });
    const setDraftQuantity = useQuickOrderStore((state) => state.setDraftQuantity);
    const clearDraftQuantity = useQuickOrderStore((state) => state.clearDraftQuantity);
    const validation = validateDraftQuantity(draft.rawValue, variation?.quantity_rules || {});

    const handleChange = useCallback((eventOrValue) => {
        const value = typeof eventOrValue === 'object' && eventOrValue !== null
            ? eventOrValue.target.value
            : eventOrValue;
        setDraftQuantity(variationId, value);
    }, [setDraftQuantity, variationId]);

    const clear = useCallback(() => clearDraftQuantity(variationId), [clearDraftQuantity, variationId]);

    return {
        rawValue: draft.rawValue,
        quantity: validation.quantity,
        validation,
        status: draft.status,
        handleChange,
        clear,
    };
}

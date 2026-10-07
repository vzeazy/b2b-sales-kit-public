import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useQuickOrderStore } from '../store/quickOrderStore';
import { validateDraftQuantity } from '../utils/quantityRules';
import { useOrderActions } from '../hooks/useOrderActions';
import VariationSubRow from './VariationSubRow';

export default function VariableProductCard({ product }) {
    const settings = window.b2bsk_quick_order_data?.settings || {};
    const expandAllVariations = useQuickOrderStore((state) => state.expandAllVariations);
    const [isExpanded, setIsExpanded] = useState((product.matched_variation_ids || []).length > 0 || expandAllVariations);
    const [isAdding, setIsAdding] = useState(false);
    const draftQuantities = useQuickOrderStore((state) => state.draftQuantities);
    const clearDraftQuantities = useQuickOrderStore((state) => state.clearDraftQuantities);
    const addNotification = useQuickOrderStore((state) => state.addNotification);
    const { addItems } = useOrderActions();
    const variations = Array.isArray(product.variations) ? product.variations : [];
    const selected = useMemo(() => variations.map((variation) => {
        const draft = draftQuantities[String(variation.id)] || { rawValue: '' };
        return { variation, validation: validateDraftQuantity(draft.rawValue, variation.quantity_rules || {}) };
    }).filter(({ validation }) => validation.valid && validation.quantity > 0), [draftQuantities, variations]);
    const selectedQuantity = selected.reduce((total, item) => total + item.validation.quantity, 0);
    const regionId = `b2bsk-mobile-variation-region-${product.id}`;
    const scopeId = `mobile-variable-product-${product.id}`;

    useEffect(() => {
        if ((product.matched_variation_ids || []).length) setIsExpanded(true);
        else setIsExpanded(expandAllVariations);
    }, [expandAllVariations, product.matched_variation_ids]);

    useEffect(() => {
        const matches = Array.isArray(product.matched_variation_ids) ? product.matched_variation_ids : [];
        variations.forEach((variation) => {
            document.querySelectorAll(`[data-variation-id="${variation.id}"].is-search-match`).forEach((element) => element.classList.remove('is-search-match'));
        });
        if (!matches.length || !isExpanded) return undefined;
        const timer = window.setTimeout(() => {
            const first = matches.map((id) => document.querySelector(`[data-variation-id="${id}"].variation-subcard`)).find(Boolean);
            if (!first) return;
            first.classList.add('is-search-match');
            if (document.activeElement?.id !== 'product-search') first.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }, 0);
        return () => window.clearTimeout(timer);
    }, [isExpanded, product.matched_variation_ids, variations]);

    const handleAddSelected = useCallback(async () => {
        if (!selected.length || isAdding) return { added: [], failed: [] };
        setIsAdding(true);
        try {
            const lines = selected.map(({ variation, validation }) => ({
                client_key: `variation-${variation.id}`,
                product_id: product.id,
                variation_id: variation.id,
                variation: variation.variation_attributes || {},
                name: variation.name,
                sku: variation.sku || '',
                price: variation.price,
                price_html: variation.price_html,
                quantity_rules: variation.quantity_rules || {},
                quantity: validation.quantity,
            }));
            const result = await addItems(lines, { showFeedback: false });
            const added = result?.added || [];
            const successfulIds = lines.filter((line) => added.some((item) => String(item.client_key || item.line_key || item.variation_id) === `variation-${line.variation_id}` || String(item.variation_id) === String(line.variation_id))).map((line) => line.variation_id);
            if (successfulIds.length) clearDraftQuantities(successfulIds);
            addNotification(added.length ? sprintf(__('Added %1$d variation lines (%2$d items).', 'b2b-sales-kit'), added.length, selectedQuantity) : __('No selected variations could be added.', 'b2b-sales-kit'), added.length ? 'success' : 'error', 4000);
            return result;
        } finally {
            setIsAdding(false);
        }
    }, [addItems, addNotification, clearDraftQuantities, isAdding, product.id, selected, selectedQuantity]);

    return (
        <div className={`variable-product-card ${isExpanded ? 'is-expanded' : 'is-collapsed'}`} data-product-id={product.id}>
            <div className="variable-card-header">
                {settings.show_product_images === true && product.image_url && <img src={product.image_url} alt="" className="product-image" loading="lazy" />}
                <div className="variable-card-info">
                    <button type="button" className="variable-toggle" aria-expanded={isExpanded ? 'true' : 'false'} aria-controls={regionId} onClick={() => setIsExpanded((expanded) => !expanded)}>
                        <span className="variable-toggle-icon" aria-hidden="true">{isExpanded ? '▾' : '▸'}</span>
                        <span className="product-name">{product.name}</span>
                    </button>
                    <div className="product-meta"><span className="product-sku">{product.sku || '—'}</span><span>{sprintf(__('%d variations', 'b2b-sales-kit'), product.variation_count || variations.length)}</span></div>
                    <div className="b2bsk-price-display"><span className="b2bsk-product-price" dangerouslySetInnerHTML={{ __html: product.price_html || '' }} /></div>
                </div>
                <button type="button" className="add-selected-btn" onClick={handleAddSelected} disabled={!selected.length || isAdding}>{isAdding ? <span className="adding-spinner" aria-hidden="true" /> : __('Add Selected', 'b2b-sales-kit')}</button>
            </div>
            <div id={regionId} className="variable-variation-region" role="region" hidden={!isExpanded}>
                <div className="variable-selection-summary" aria-live="polite">{selected.length ? sprintf(__('%1$d selected / %2$d items', 'b2b-sales-kit'), selected.length, selectedQuantity) : __('No variations selected', 'b2b-sales-kit')}</div>
                {isExpanded && variations.map((variation) => <VariationSubRow key={variation.id} variation={variation} parentId={product.id} scopeId={scopeId} mobile onEscape={() => setIsExpanded(false)} />)}
            </div>
        </div>
    );
}

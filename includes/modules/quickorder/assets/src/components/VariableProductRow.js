import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useQuickOrderStore } from '../store/quickOrderStore';
import { validateDraftQuantity } from '../utils/quantityRules';
import { useOrderActions } from '../hooks/useOrderActions';
import VariationSubRow from './VariationSubRow';

function CartIcon() {
    return (
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
            <circle cx="9" cy="21" r="1" /><circle cx="20" cy="21" r="1" />
            <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" />
        </svg>
    );
}

function ChevronIcon({ expanded }) {
    return (
        <svg
            width="14"
            height="14"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2.5"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={`variable-toggle-chevron ${expanded ? 'is-expanded' : ''}`}
            aria-hidden="true"
        >
            <polyline points="6 9 12 15 18 9" />
        </svg>
    );
}

export default function VariableProductRow({ product }) {
    const settings = window.b2bsk_quick_order_data?.settings || {};
    const showImages = settings.show_product_images === true;
    const showSku = settings.show_sku_column !== false;
    const showStock = settings.show_stock_status !== false;
    const expandAllVariations = useQuickOrderStore((state) => state.expandAllVariations);
    const [isExpanded, setIsExpanded] = useState((product.matched_variation_ids || []).length > 0 || expandAllVariations);
    const [isAdding, setIsAdding] = useState(false);
    const [isJustAdded, setIsJustAdded] = useState(false);
    const draftQuantities = useQuickOrderStore((state) => state.draftQuantities);
    const clearDraftQuantities = useQuickOrderStore((state) => state.clearDraftQuantities);
    const addNotification = useQuickOrderStore((state) => state.addNotification);
    const { addItems } = useOrderActions();
    const variations = Array.isArray(product.variations) ? product.variations : [];
    const regionId = `b2bsk-variation-region-${product.id}`;
    const toggleId = `b2bsk-variation-toggle-${product.id}`;
    const scopeId = `variable-product-${product.id}`;

    const selected = useMemo(() => variations.map((variation) => {
        const draft = draftQuantities[String(variation.id)] || { rawValue: '' };
        return { variation, validation: validateDraftQuantity(draft.rawValue, variation.quantity_rules || {}) };
    }).filter(({ validation }) => validation.valid && validation.quantity > 0), [draftQuantities, variations]);
    const selectedQuantity = selected.reduce((total, item) => total + item.validation.quantity, 0);

    useEffect(() => {
        if ((product.matched_variation_ids || []).length) setIsExpanded(true);
        else setIsExpanded(expandAllVariations);
    }, [expandAllVariations, product.matched_variation_ids]);

    useEffect(() => {
        const variationIds = variations.map((variation) => variation.id);
        variationIds.forEach((id) => {
            document.querySelectorAll(`[data-variation-id="${id}"].is-search-match`).forEach((element) => element.classList.remove('is-search-match'));
        });
        const matches = Array.isArray(product.matched_variation_ids) ? product.matched_variation_ids : [];
        if (!matches.length || !isExpanded) return undefined;
        const timer = window.setTimeout(() => {
            const input = matches.map((id) => document.querySelector(`[data-variation-id="${id}"] .variation-quantity-input`)).find(Boolean);
            if (!input) return;
            input.closest('[data-variation-id]')?.classList.add('is-search-match');
            if (document.activeElement?.id !== 'product-search') input.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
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
            const addedKeys = new Set(added.map((item) => String(item.client_key || item.line_key || item.variation_id)));
            const successfulIds = lines.filter((line) => addedKeys.has(`variation-${line.variation_id}`) || addedKeys.has(String(line.variation_id))).map((line) => line.variation_id);
            if (successfulIds.length) clearDraftQuantities(successfulIds);
            if (added.length && (result?.failed || []).length) {
                addNotification(sprintf(__('%1$d variation lines added; failed lines remain selected.', 'b2b-sales-kit'), added.length), 'error', 5000);
            } else if (added.length) {
                setIsJustAdded(true);
                setTimeout(() => setIsJustAdded(false), 1400);
                addNotification(sprintf(__('Added %1$d variation lines (%2$d items) to Order Pad.', 'b2b-sales-kit'), added.length, selectedQuantity), 'success', 3000);
            } else {
                addNotification(__('No selected variations could be added.', 'b2b-sales-kit'), 'error', 5000);
            }
            return result;
        } finally {
            setIsAdding(false);
        }
    }, [addItems, addNotification, clearDraftQuantities, isAdding, product.id, selected, selectedQuantity]);

    const handleRowClick = useCallback((event) => {
        if (event.target.closest('button, input, a, select, textarea')) {
            return;
        }
        setIsExpanded((expanded) => !expanded);
    }, []);

    return (
        <>
            <tr
                className={`product-row variable-parent-row ${isExpanded ? 'is-expanded' : 'is-collapsed'}`}
                data-product-id={product.id}
                onClick={handleRowClick}
            >
                {showImages && (
                    <td className="product-image-cell">
                        {product.image_url ? <img src={product.image_url} alt="" className="product-image" loading="lazy" /> : <span className="product-image-placeholder" aria-hidden="true" />}
                    </td>
                )}
                <td className="product-name-cell">
                    <span className="product-name">{product.name}</span>
                </td>
                {showSku && <td className="product-sku-cell"><span className="product-sku">{product.sku || '—'}</span></td>}
                <td className="product-price-cell">
                    <div className="b2bsk-price-display">
                        <span className="b2bsk-product-price" dangerouslySetInnerHTML={{ __html: product.price_html || '' }} />
                    </div>
                </td>
                {showStock && (
                    <td className="product-stock-cell">
                        <span className="stock-status stock-instock">{product.variation_count || variations.length} {__('options', 'b2b-sales-kit')}</span>
                    </td>
                )}
                <td className="product-quantity-cell variable-selection-summary">
                    {selected.length > 0 ? (
                        <span className="selection-badge" aria-live="polite">
                            {sprintf(__('%1$d selected (%2$d items)', 'b2b-sales-kit'), selected.length, selectedQuantity)}
                        </span>
                    ) : (
                        <span className="selection-empty">—</span>
                    )}
                </td>
                <td className="product-action-cell">
                    {selected.length > 0 ? (
                        <button
                            type="button"
                            className={`add-selected-btn ${isAdding ? 'adding' : ''} ${isJustAdded ? 'is-added' : ''}`}
                            onClick={handleAddSelected}
                            disabled={isAdding}
                            aria-label={sprintf(__('Add selected variations for %s', 'b2b-sales-kit'), product.name)}
                        >
                            {isAdding ? (
                                <span className="adding-spinner" aria-hidden="true" />
                            ) : isJustAdded ? (
                                <>
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" aria-hidden="true">
                                        <polyline points="20 6 9 17 4 12"></polyline>
                                    </svg>
                                    <span>{__('Added!', 'b2b-sales-kit')}</span>
                                </>
                            ) : (
                                <>
                                    <CartIcon />
                                    <span>{__('Add Selected', 'b2b-sales-kit')}</span>
                                </>
                            )}
                        </button>
                    ) : (
                        <button
                            type="button"
                            className="variable-row-toggle-btn"
                            id={toggleId}
                            aria-expanded={isExpanded ? 'true' : 'false'}
                            aria-controls={regionId}
                            onClick={() => setIsExpanded((expanded) => !expanded)}
                            aria-label={isExpanded ? __('Collapse options', 'b2b-sales-kit') : __('Expand options', 'b2b-sales-kit')}
                        >
                            <ChevronIcon expanded={isExpanded} />
                        </button>
                    )}
                </td>
            </tr>
            {isExpanded && variations.map((variation) => (
                <VariationSubRow
                    key={variation.id}
                    variation={variation}
                    parentId={product.id}
                    scopeId={scopeId}
                    showImages={showImages}
                    onEscape={() => setIsExpanded(false)}
                />
            ))}
        </>
    );
}

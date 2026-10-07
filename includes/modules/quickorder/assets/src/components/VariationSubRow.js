import { useCallback, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useQuickOrderStore } from '../store/quickOrderStore';
import { useVariationSelection } from '../hooks/useVariationSelection';
import { usePowerEntry } from '../hooks/usePowerEntry';
import { useOrderActions } from '../hooks/useOrderActions';

function CartIcon() {
    return (
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
            <circle cx="9" cy="21" r="1" /><circle cx="20" cy="21" r="1" />
            <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" />
        </svg>
    );
}

function StockStatus({ variation }) {
    if (variation.stock_status === 'onbackorder' || variation.backorders_allowed) {
        return <span className="stock-status stock-onbackorder">{__('Backorder', 'b2b-sales-kit')}</span>;
    }
    if (variation.stock_quantity !== null && typeof variation.stock_quantity !== 'undefined') {
        return <span className="stock-status stock-instock">{variation.stock_quantity} {__('in stock', 'b2b-sales-kit')}</span>;
    }
    return <span className="stock-status stock-instock">{__('In stock', 'b2b-sales-kit')}</span>;
}

function AttributeList({ variation }) {
    if (!Array.isArray(variation.attributes) || variation.attributes.length === 0) {
        return <span className="variation-name">{variation.name}</span>;
    }
    return (
        <div className="variation-attributes">
            {variation.attributes.map((attribute) => (
                <span className="variation-attribute" key={`${attribute.taxonomy}-${attribute.slug}`}>
                    <span className="variation-attribute-name">{attribute.name}:</span>{' '}
                    <span className="variation-attribute-value">{attribute.value}</span>
                </span>
            ))}
        </div>
    );
}

export default function VariationSubRow({
    variation,
    parentId,
    scopeId,
    showImages = true,
    mobile = false,
    onEscape,
}) {
    const settings = window.b2bsk_quick_order_data?.settings || {};
    const showSku = settings.show_sku_column !== false;
    const showStock = settings.show_stock_status !== false;
    const draft = useVariationSelection(variation);
    const { addItems } = useOrderActions();
    const addNotification = useQuickOrderStore((state) => state.addNotification);
    const [isAdding, setIsAdding] = useState(false);
    const [isJustAdded, setIsJustAdded] = useState(false);

    const line = {
        client_key: `variation-${variation.id}`,
        product_id: parentId,
        variation_id: variation.id,
        variation: variation.variation_attributes || {},
        name: variation.name,
        sku: variation.sku || '',
        price: variation.price,
        price_html: variation.price_html,
        quantity_rules: variation.quantity_rules || {},
        quantity: draft.quantity,
    };

    const handleAdd = useCallback(async () => {
        const qtyToAdd = draft.quantity > 0 ? draft.quantity : (variation.quantity_rules?.min || 1);
        setIsAdding(true);
        try {
            const lineToAdd = { ...line, quantity: qtyToAdd };
            const result = await addItems([lineToAdd], { showFeedback: false });
            if (result?.added?.length) {
                draft.clear();
                setIsJustAdded(true);
                setTimeout(() => setIsJustAdded(false), 1400);
                addNotification(sprintf(__('Added %1$d item of %2$s to Order Pad.', 'b2b-sales-kit'), qtyToAdd, variation.name), 'success', 2500);
            } else if (result?.failed?.length) {
                addNotification(__('This variation could not be added.', 'b2b-sales-kit'), 'error', 4000);
            }
            return result;
        } finally {
            setIsAdding(false);
        }
    }, [addItems, addNotification, draft, line, variation.name, variation.quantity_rules?.min]);

    const handleQuickAdd = (amount) => {
        const delta = Number.parseInt(amount, 10) || 0;
        if (delta <= 0) return;
        const current = draft.quantity;
        const min = variation.quantity_rules?.min || 1;
        const max = variation.quantity_rules?.max || 999;
        const clamp = (v) => Math.max(min, Math.min(v, max));
        if (current <= min && delta > min) {
            draft.setQuantity(clamp(delta));
        } else {
            draft.setQuantity(clamp((current || 0) + delta));
        }
    };

    const powerEntry = usePowerEntry({
        scopeId,
        enabled: settings.enable_keyboard_navigation !== false,
        getQuantity: () => draft.quantity,
        isValid: () => draft.validation.valid && draft.quantity > 0,
        onEnter: handleAdd,
        onEscape,
    });

    const quantityError = draft.validation.code && !['empty', 'zero'].includes(draft.validation.code) ? draft.validation.message : '';

    const inputProps = {
        ref: powerEntry.inputRef,
        type: 'number',
        className: `quantity-input variation-quantity-input ${quantityError ? 'has-error' : ''}`,
        value: draft.rawValue,
        min: variation.quantity_rules?.min || 1,
        ...(variation.quantity_rules?.max ? { max: variation.quantity_rules.max } : {}),
        step: variation.quantity_rules?.step || 1,
        placeholder: '1',
        onChange: draft.handleChange,
        onKeyDown: powerEntry.handleKeyDown,
        'data-variation-id': variation.id,
        'aria-invalid': quantityError ? 'true' : 'false',
        'aria-label': sprintf(__('Quantity for variation %s', 'b2b-sales-kit'), variation.name),
        disabled: isAdding || variation.purchasable === false,
    };

    const tierRows = Array.isArray(variation.pricing_tiers) ? variation.pricing_tiers : [];
    const tierNote = tierRows.length ? (
        <span className="variation-tier-badge" tabIndex="0" aria-label={__('Volume pricing is available for this variation.', 'b2b-sales-kit')}>
            {__('Volume pricing', 'b2b-sales-kit')}
            <span className="variation-tier-popover" role="tooltip">
                {tierRows.map((tier) => (
                    <span className="variation-tier-line" key={`${variation.id}-${tier.min_quantity}`}>
                        {sprintf(__('From %1$d: %2$s', 'b2b-sales-kit'), tier.min_quantity, tier.price_html || tier.price)}
                        {tier.applies_across_variations ? ` (${__('across options', 'b2b-sales-kit')})` : ''}
                    </span>
                ))}
            </span>
        </span>
    ) : null;

    const price = <span className="b2bsk-product-price" dangerouslySetInnerHTML={{ __html: variation.price_html || '' }} />;

    if (mobile) {
        return (
            <div className={`variation-subcard ${draft.validation.valid && draft.quantity > 0 ? 'is-selected' : ''}`} data-variation-id={variation.id}>
                <div className="variation-subcard-heading"><AttributeList variation={variation} /></div>
                <div className="variation-subcard-meta">
                    {showSku && <span className="product-sku">{variation.sku || '—'}</span>}
                    {showStock && <StockStatus variation={variation} />}
                </div>
                <div className="variation-subcard-price">{price}{tierNote}</div>
                {quantityError && <div className="quantity-error" role="alert">{quantityError}</div>}
                <div className="variation-subcard-actions">
                    <input {...inputProps} />
                    <button
                        type="button"
                        className={`add-to-cart-btn ${isAdding ? 'adding' : ''} ${isJustAdded ? 'is-added' : ''}`}
                        onClick={handleAdd}
                        disabled={isAdding || variation.purchasable === false || Boolean(quantityError)}
                    >
                        {isAdding ? (
                            <span className="adding-spinner" aria-hidden="true" />
                        ) : isJustAdded ? (
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" aria-hidden="true">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                        ) : (
                            <><CartIcon />{__('Add', 'b2b-sales-kit')}</>
                        )}
                    </button>
                </div>
            </div>
        );
    }

    return (
        <tr
            className={`product-row variation-sub-row ${draft.validation.valid && draft.quantity > 0 ? 'is-selected' : ''}`}
            data-variation-id={variation.id}
        >
            {showImages && (
                <td className="product-image-cell">
                    <span className="variation-indent-guide" aria-hidden="true">↳</span>
                </td>
            )}
            <td className="product-name-cell">
                <AttributeList variation={variation} />
            </td>
            {showSku && (
                <td className="product-sku-cell">
                    <span className="product-sku">{variation.sku || '—'}</span>
                </td>
            )}
            <td className="product-price-cell">
                <div className="b2bsk-price-display">{price}{tierNote}</div>
            </td>
            {showStock && (
                <td className="product-stock-cell">
                    <StockStatus variation={variation} />
                </td>
            )}
            <td className="product-quantity-cell">
                <div className="quantity-controls">
                    <input {...inputProps} />
                    <div className="quick-buttons">
                        <button
                            type="button"
                            className="quick-add-btn"
                            onClick={() => handleQuickAdd(1)}
                            disabled={isAdding || variation.purchasable === false}
                            aria-label={sprintf(__('Add 1 to %s', 'b2b-sales-kit'), variation.name)}
                        >+1</button>
                        <button
                            type="button"
                            className="quick-add-btn"
                            onClick={() => handleQuickAdd(5)}
                            disabled={isAdding || variation.purchasable === false}
                            aria-label={sprintf(__('Add 5 to %s', 'b2b-sales-kit'), variation.name)}
                        >+5</button>
                        <button
                            type="button"
                            className="quick-add-btn"
                            onClick={() => handleQuickAdd(10)}
                            disabled={isAdding || variation.purchasable === false}
                            aria-label={sprintf(__('Add 10 to %s', 'b2b-sales-kit'), variation.name)}
                        >+10</button>
                    </div>
                    {quantityError && <span className="quantity-error" role="alert">{quantityError}</span>}
                </div>
            </td>
            <td className="product-action-cell">
                <button
                    type="button"
                    className={`add-to-cart-btn ${isAdding ? 'adding' : ''} ${isJustAdded ? 'is-added' : ''}`}
                    onClick={handleAdd}
                    disabled={isAdding || variation.purchasable === false || Boolean(quantityError)}
                    aria-label={isJustAdded ? __('Added to Order Pad', 'b2b-sales-kit') : sprintf(__('Add variation %s to order', 'b2b-sales-kit'), variation.name)}
                    title={isJustAdded ? __('Added to Order Pad', 'b2b-sales-kit') : sprintf(__('Add variation %s to order', 'b2b-sales-kit'), variation.name)}
                >
                    {isAdding ? (
                        <span className="adding-spinner" aria-hidden="true" />
                    ) : isJustAdded ? (
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" aria-hidden="true">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                    ) : (
                        <CartIcon />
                    )}
                </button>
            </td>
        </tr>
    );
}

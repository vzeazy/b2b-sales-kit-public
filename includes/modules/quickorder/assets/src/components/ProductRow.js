/**
 * Product Row Component
 * 
 * Individual product row for the virtualized list.
 * Displays product info and quantity input with add to cart functionality.
 */

import { __, sprintf } from '@wordpress/i18n';
import { useProductActions } from '../hooks/useProductActions';
import { usePriceActions } from '../hooks/usePriceActions';

export default function ProductRow({ product }) {
    const { 
        customPrice, 
        originalPrice, 
        isModified, 
        handlePriceChange, 
        resetPrice, 
        validatePrice, 
        getSavingsIndicator 
    } = usePriceActions(product);
    // Get settings from PHP data
    const settings = window.b2bsk_quick_order_data?.settings || {};
    const showSku = settings.show_sku_column !== false;
    const showStock = settings.show_stock_status !== false;
    const isAdminMode = settings.admin_mode === true; // Admin context when admin_mode is set
    
    const { quantity, isAdding, isJustAdded, quantityRules, handleQuantityChange, handleQuickAdd, handleAddToCart, handleKeyDown } = useProductActions(product, isAdminMode ? customPrice : null);
    
    // Helper function to get price input classes based on pricing rules
    const getPriceInputClasses = () => {
        let classes = `b2bsk-quickorder-price-input wc_input_price ${!validatePrice(customPrice) ? 'invalid' : ''}`;
        
        if (isAdminMode && product.pricing_info) {
            if (product.pricing_info.has_rule && !isModified) {
                classes += ' has-dynamic-rule';
            }
            if (isModified) {
                classes += ' has-manual-override';
            }
        }
        
        return classes;
    };
    
    // Helper function to render price rule indicators
    const renderPriceIndicators = () => {
        if (!isAdminMode || !product.pricing_info) return null;
        
        const indicators = [];
        
        // Dynamic rule indicator
        if (product.pricing_info.has_rule && !isModified) {
            indicators.push(
                <div 
                    key="dynamic-rule"
                    className="price-rule-indicator dynamic-rule"
                    title={__('B2B pricing rule active', 'b2b-sales-kit')}
                />
            );
        }
        
        // Manual override indicator
        if (isModified) {
            indicators.push(
                <div 
                    key="manual-override"
                    className="price-rule-indicator manual-override"
                    title={__('Manual price override', 'b2b-sales-kit')}
                />
            );
        }
        
        return indicators;
    };
    const showImages = settings.show_product_images === true;
    const enableQuickButtons = settings.enable_quick_action_buttons === true;
    const quickButtons = enableQuickButtons ? (settings.quick_action_buttons || []) : [];
    
    if (!product) {
        return (
            <tr className="product-row product-row-skeleton">
                {showImages && <td className="product-image-cell"><div className="skeleton-image"></div></td>}
                <td className="product-name-cell"><div className="skeleton-text"></div></td>
                {showSku && <td className="product-sku-cell"><div className="skeleton-text skeleton-short"></div></td>}
                <td className="product-price-cell"><div className="skeleton-text skeleton-short"></div></td>
                {showStock && <td className="product-stock-cell"><div className="skeleton-text skeleton-short"></div></td>}
                <td className="product-quantity-cell"><div className="skeleton-text skeleton-short"></div></td>
                <td className="product-action-cell"><div className="skeleton-button"></div></td>
            </tr>
        );
    }
    
    
    
    return (
        <tr className="product-row" data-product-id={product.id}>
            {/* Product Image Column (conditional) */}
            {showImages && (
                <td className="product-image-cell">
                    {product.image_url ? (
                        <img
                            src={product.image_url}
                            alt={product.name}
                            className="product-image"
                            loading="lazy"
                        />
                    ) : (
                        <div className="product-image-placeholder">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5">
                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                <circle cx="8.5" cy="8.5" r="1.5"/>
                                <polyline points="21,15 16,10 5,21"/>
                            </svg>
                        </div>
                    )}
                </td>
            )}
            
            {/* Product Name Column */}
            <td className="product-name-cell">
                <div className="product-name" title={product.name}>
                    {product.name}
                </div>
                {product.type === 'variation' && Array.isArray(product.attributes) && (
                    <div className="flat-variation-attributes">
                        {product.attributes.map((attribute) => `${attribute.name}: ${attribute.value}`).join(' • ')}
                    </div>
                )}
            </td>
            
            {/* SKU Column (conditional) */}
            {showSku && (
                <td className="product-sku-cell">
                    <span className="product-sku">
                        {product.sku || '—'}
                    </span>
                </td>
            )}
            
            {/* Price Column */}
            <td className="product-price-cell">
                {isAdminMode ? (
                    <div className={`price-input-wrapper ${isModified ? 'price-modified' : ''}`} data-original-price={originalPrice}>
                        <div className="price-input-container">
                            <input 
                                type="number" 
                                className={getPriceInputClasses()}
                                name={`custom_prices[${product.id}]`}
                                value={customPrice}
                                onChange={handlePriceChange}
                                step="0.01" 
                                min="0"
                                placeholder={originalPrice}
                                data-product-id={product.id}
                                title={__('Click to edit price', 'b2b-sales-kit')}
                            />
                            {renderPriceIndicators()}
                        </div>
                        <div className="price-feedback">
                            {(() => {
                                const indicator = getSavingsIndicator();
                                return indicator.text ? (
                                    <span className={`savings-indicator ${indicator.className}`}>
                                        {indicator.text}
                                    </span>
                                ) : null;
                            })()}
                            {isModified && (
                                <button 
                                    type="button" 
                                    className="reset-price-btn"
                                    onClick={resetPrice}
                                    title={__('Reset to original price', 'b2b-sales-kit')}
                                    aria-label={__('Reset to original price', 'b2b-sales-kit')}
                                >
                                    ↺
                                </button>
                            )}
                        </div>
                    </div>
                ) : (
                    <div className="b2bsk-price-display">
                        <span 
                            className="b2bsk-product-price"
                            dangerouslySetInnerHTML={{ __html: product.price_html }}
                        />
                        {(() => {
                            const indicator = getSavingsIndicator();
                            return indicator.text ? (
                                <span className={`savings-indicator ${indicator.className}`}>
                                    {indicator.text}
                                </span>
                            ) : null;
                        })()}
                    </div>
                )}
            </td>
            
            {/* Stock Status Column (conditional) */}
            {showStock && (
                <td className="product-stock-cell">
                    <span className={`stock-status stock-${product.stock_status}`}>
                        {product.stock_status === 'instock' && (
                            product.stock_quantity 
                                ? `${product.stock_quantity} ${__('in stock', 'b2b-sales-kit')}`
                                : __('In stock', 'b2b-sales-kit')
                        )}
                        {product.stock_status === 'outofstock' && __('Out of stock', 'b2b-sales-kit')}
                        {product.stock_status === 'onbackorder' && __('Backorder', 'b2b-sales-kit')}
                    </span>
                </td>
            )}
            
            {/* Quantity Column */}
            <td className="product-quantity-cell">
                <div className="quantity-controls">
                    <input
                        type="number"
                        className="quantity-input"
                        min={quantityRules.min}
                        max={quantityRules.max}
                        step={quantityRules.step}
                        value={quantity}
                        onChange={handleQuantityChange}
                        onKeyDown={handleKeyDown}
                        disabled={product.stock_status === 'outofstock' || product.purchasable === false || isAdding}
                        aria-label={`Quantity for ${product.name}`}
                    />
                    
                    {/* Quick add buttons */}
                    {quickButtons.length > 0 && (
                        <div className="quick-buttons">
                            {quickButtons.map((button, index) => (
                                <button
                                    key={index}
                                    type="button"
                                    className="quick-add-btn"
                                    onClick={() => handleQuickAdd(button.value)}
                                    disabled={product.stock_status === 'outofstock' || product.purchasable === false}
                                    title={`Add ${button.value} to quantity`}
                                >
                                    {button.label}
                                </button>
                            ))}
                        </div>
                    )}
                </div>
            </td>
            
            {/* Add to Order Column */}
            <td className="product-action-cell">
                <button
                    type="button"
                    className={`add-to-cart-btn ${isAdding ? 'adding' : ''} ${isJustAdded ? 'is-added' : ''}`}
                    onClick={handleAddToCart}
                    disabled={product.stock_status === 'outofstock' || product.purchasable === false || isAdding}
                    aria-label={isJustAdded ? __('Added to Order Pad', 'b2b-sales-kit') : sprintf(__('Add %s to order', 'b2b-sales-kit'), product.name)}
                    title={isJustAdded ? __('Added to Order Pad', 'b2b-sales-kit') : sprintf(__('Add %s to order', 'b2b-sales-kit'), product.name)}
                >
                    {isAdding ? (
                        <span className="adding-spinner" aria-hidden="true"></span>
                    ) : isJustAdded ? (
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" aria-hidden="true">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                    ) : (
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
                            <circle cx="9" cy="21" r="1"></circle>
                            <circle cx="20" cy="21" r="1"></circle>
                            <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                            <line x1="12" y1="8" x2="12" y2="14"></line>
                            <line x1="9" y1="11" x2="15" y2="11"></line>
                        </svg>
                    )}
                </button>
            </td>
        </tr>
    );
}
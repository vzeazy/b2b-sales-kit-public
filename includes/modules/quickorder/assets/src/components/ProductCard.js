/**
 * Product Card Component
 * 
 * Mobile-optimized card layout for displaying products.
 * Provides better touch experience and cleaner design for small screens.
 */

import { __, sprintf } from '@wordpress/i18n';
import { useProductActions } from '../hooks/useProductActions';
import { usePriceActions } from '../hooks/usePriceActions';

export default function ProductCard({ product }) {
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
    const showImages = settings.show_product_images === true;
    const enableQuickButtons = settings.enable_quick_action_buttons === true;
    const quickButtons = enableQuickButtons ? (settings.quick_action_buttons || []) : [];
    const isAdminMode = settings.admin_mode === true; // Admin context when admin_mode is set
    
    const { quantity, isAdding, quantityRules, handleQuantityChange, handleQuickAdd, handleAddToCart, handleKeyDown } = useProductActions(product, isAdminMode ? customPrice : null);
    
    if (!product) {
        return (
            <div className="product-card-skeleton">
                <div className="skeleton-header">
                    <div className="skeleton-image"></div>
                    <div className="skeleton-info">
                        <div className="skeleton-title"></div>
                        <div className="skeleton-meta"></div>
                    </div>
                    <div className="skeleton-price"></div>
                </div>
                <div className="skeleton-actions"></div>
            </div>
        );
    }
    
    
    
    return (
        <div className="product-card" data-product-id={product.id}>
            <div className="product-card-header">
                {/* Product Image */}
                {showImages && (
                    product.image_url ? (
                        <img
                            src={product.image_url}
                            alt={product.name}
                            className="product-image"
                            loading="lazy"
                        />
                    ) : (
                        <div className="product-image-placeholder">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5">
                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                <circle cx="8.5" cy="8.5" r="1.5"/>
                                <polyline points="21,15 16,10 5,21"/>
                            </svg>
                        </div>
                    )
                )}
                
                {/* Product Info */}
                <div className="product-info">
                    <h3 className="product-name" title={product.name}>
                        {product.name}
                    </h3>
                    
                    <div className="product-meta">
                        {showSku && product.sku && (
                            <span className="product-sku">{product.sku}</span>
                        )}
                        {product.type === 'variation' && Array.isArray(product.attributes) && (
                            <span className="flat-variation-attributes">{product.attributes.map((attribute) => `${attribute.name}: ${attribute.value}`).join(' • ')}</span>
                        )}
                        
                        {showStock && (
                            <span className={`stock-status stock-${product.stock_status}`}>
                                {product.stock_status === 'instock' && (
                                    product.stock_quantity 
                                        ? `${product.stock_quantity} ${__('in stock', 'b2b-sales-kit')}`
                                        : __('In stock', 'b2b-sales-kit')
                                )}
                                {product.stock_status === 'outofstock' && __('Out of stock', 'b2b-sales-kit')}
                                {product.stock_status === 'onbackorder' && __('Backorder', 'b2b-sales-kit')}
                            </span>
                        )}
                    </div>
                </div>
                
                {/* Product Price */}
                {isAdminMode ? (
                    <div className={`price-input-wrapper ${isModified ? 'price-modified' : ''}`} data-original-price={originalPrice}>
                        <input 
                            type="number" 
                            className={`b2bsk-quickorder-price-input wc_input_price ${!validatePrice(customPrice) ? 'invalid' : ''}`}
                            name={`custom_prices[${product.id}]`}
                            value={customPrice}
                            onChange={handlePriceChange}
                            step="0.01" 
                            min="0"
                            placeholder={originalPrice}
                            data-product-id={product.id}
                            title={__('Click to edit price', 'b2b-sales-kit')}
                        />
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
            </div>
            
            <div className="product-card-actions">
                {/* Quantity Controls */}
                <div className="quantity-controls">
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
                </div>
                
                {/* Add to Cart Button */}
                <button
                    type="button"
                    className={`add-to-cart-btn ${isAdding ? 'adding' : ''}`}
                    onClick={handleAddToCart}
                    disabled={product.stock_status === 'outofstock' || product.purchasable === false || isAdding}
                    aria-label={`Add ${product.name} to cart`}
                    title={`Add ${product.name} to cart`}
                >
                    {isAdding ? (
                        <span className="adding-spinner" aria-hidden="true"></span>
                    ) : (
                        <>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
                                <circle cx="9" cy="21" r="1"></circle>
                                <circle cx="20" cy="21" r="1"></circle>
                                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                                <line x1="12" y1="8" x2="12" y2="14"></line>
                                <line x1="9" y1="11" x2="15" y2="11"></line>
                            </svg>
                            {__('Add', 'b2b-sales-kit')}
                        </>
                    )}
                </button>
            </div>
        </div>
    );
}
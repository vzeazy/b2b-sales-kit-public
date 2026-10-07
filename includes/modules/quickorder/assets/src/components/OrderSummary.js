/**
 * Order Summary Component
 * 
 * Shows items in the pending cart with ability to modify quantities
 * and finalize the order by adding to WooCommerce cart.
 */

import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useQuickOrderStore } from '../store/quickOrderStore';
import { formatPriceString } from '../utils/formatting';

export default function OrderSummary({ onClose }) {
    const [isSubmitting, setIsSubmitting] = useState(false);
    
    const {
        pendingCart,
        customerId,
        updateCartItem,
        clearCart,
        removeCartItems,
        addNotification,
    } = useQuickOrderStore();
    
    // Calculate totals
    const cartTotal = pendingCart.reduce((total, item) => {
        return total + ((parseFloat(item.price) || 0) * item.quantity);
    }, 0);
    
    const totalItems = pendingCart.reduce((total, item) => {
        return total + item.quantity;
    }, 0);
    
    const handleQuantityChange = (productId, newQuantity) => {
        updateCartItem(productId, parseInt(newQuantity) || 0);
    };
    
    const handleRemoveItem = (productId) => {
        updateCartItem(productId, 0);
    };
    
    const handleResponse = (data) => {
        if (data.success) {
            const settings = window.b2bsk_quick_order_data?.settings || {};
            const results = Array.isArray(data.results) ? data.results : [];
            const failed = results.filter((result) => result.status === 'failed');
            const added = results.filter((result) => result.status === 'added');
            const partial = added.length > 0 && failed.length > 0;
            if (partial) {
                removeCartItems(added.map((result) => result.client_key || result.line_key || result.variation_id || result.product_id));
                addNotification(sprintf(__('Added %1$d lines; %2$d failed lines remain in the order.', 'b2b-sales-kit'), added.length, failed.length), 'error', 6000);
            } else {
                clearCart();
                if (settings.show_success_message !== false) {
                    addNotification(
                        data.message || (data.data?.message) || __('Items added to cart successfully!', 'b2b-sales-kit'),
                        'success',
                        4000
                    );
                }
            }
            
            // Check if this was a draft order creation (admin context)
            if (data.order_id && data.edit_order_url && !partial) {
                // Show admin notice with link to order
                if (window.showAdminNotice) {
                    window.showAdminNotice(
                        `Draft Order <a href="${data.edit_order_url}" target="_blank">#${data.order_id}</a> created successfully.`,
                        'success'
                    );
                }
                
                // Clear and reset the interface
                document.dispatchEvent(new CustomEvent('b2bsk-clear-quick-order-app'));
            } else if (!partial) {
                // Regular cart addition - optionally redirect to cart
                const cart_url = data.cart_url || (data.data?.cart_url);
                if (settings.auto_redirect_to_cart === true && cart_url) {
                    const delay = Math.max(1000, (settings.redirect_delay_seconds || 2) * 1000);
                    setTimeout(() => {
                        window.location.href = cart_url;
                    }, delay);
                }
            }
            
        } else {
            throw new Error(data.message || (data.data?.message) || __('Failed to add items to cart', 'b2b-sales-kit'));
        }
    };
    
    const handleSubmitOrder = async () => {
        if (pendingCart.length === 0 || isSubmitting) return;
        
        setIsSubmitting(true);
        
        const payload = {
            items: pendingCart.map(item => ({
                client_key: item.client_key || item.line_key,
                product_id: item.product_id || item.id,
                variation_id: item.variation_id || 0,
                variation: item.variation || item.variation_attributes || {},
                quantity: item.quantity,
                ...(window.b2bsk_quick_order_data?.settings?.admin_mode === true && item.custom_price !== undefined ? { custom_price: item.custom_price } : {}),
            })),
            clear_cart: false,
            customer_id: customerId || 0,
        };

        const tryAjaxFallback = async () => {
            const formData = new FormData();
            formData.append('action', 'b2bsk_quickorder_add_to_cart');
            formData.append('nonce', window.b2bsk_quick_order_data?.nonce || '');
            formData.append('data', JSON.stringify(payload));
            
            const response = await fetch(window.b2bsk_quick_order_data?.ajax_url || '/wp-admin/admin-ajax.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            });
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }
            
            const data = await response.json();
            if (data.success && data.data) {
                return data.data;
            } else {
                throw new Error(data.data?.message || data.message || __('Failed to add items to cart', 'b2b-sales-kit'));
            }
        };

        try {
            let data;
            
            try {
                const response = await fetch(window.b2bsk_quick_order_data.api_url + 'add-to-cart', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': window.b2bsk_quick_order_data.nonce,
                    },
                    body: JSON.stringify(payload),
                });
                
                if (!response.ok) {
                    data = await tryAjaxFallback();
                } else {
                    data = await response.json();
                }
            } catch (restError) {
                console.warn('REST API error:', restError.message, '- trying AJAX fallback');
                data = await tryAjaxFallback();
            }

            handleResponse(data);
            
        } catch (error) {
            addNotification(
                error.message || __('An error occurred. Please try again.', 'b2b-sales-kit'),
                'error',
                5000
            );
        } finally {
            setIsSubmitting(false);
        }
    };
    
    
    return (
        <div className="order-summary">
            <div className="order-summary-header">
                <h3 className="order-summary-title">
                    {__('Order Summary', 'b2b-sales-kit')}
                </h3>
                <div className="order-summary-header-actions">
                    {pendingCart.length > 0 && (
                        <button
                            type="button"
                            className="clear-cart-btn"
                            onClick={clearCart}
                            aria-label={__('Clear all items from order', 'b2b-sales-kit')}
                        >
                            {__('Clear All', 'b2b-sales-kit')}
                        </button>
                    )}
                    {onClose && (
                        <button
                            type="button"
                            className="drawer-close-btn"
                            onClick={onClose}
                            aria-label={__('Close cart drawer', 'b2b-sales-kit')}
                            title={__('Close', 'b2b-sales-kit')}
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                <line x1="18" y1="6" x2="6" y2="18"></line>
                                <line x1="6" y1="6" x2="18" y2="18"></line>
                            </svg>
                        </button>
                    )}
                </div>
            </div>
            
            <div className="order-summary-content">
                {pendingCart.length === 0 ? (
                    <div className="empty-cart">
                        <div className="empty-cart-icon">
                            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5">
                                <circle cx="9" cy="21" r="1"></circle>
                                <circle cx="20" cy="21" r="1"></circle>
                                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                            </svg>
                        </div>
                        <p className="empty-cart-text">
                            {__('Your order is empty', 'b2b-sales-kit')}
                        </p>
                        <p className="empty-cart-hint">
                            {__('Add products from the grid to start building your order', 'b2b-sales-kit')}
                        </p>
                    </div>
                ) : (
                    <>
                        {/* Cart Items */}
                        <div className="cart-items">
                            {pendingCart.map((item) => (
                                <div key={item.id} className="cart-item">
                                    <div className="cart-item-info">
                                        <h4 className="cart-item-name" title={item.name}>
                                            {item.name}
                                        </h4>
                                        {item.sku && (
                                            <div className="cart-item-sku">
                                                {item.sku}
                                            </div>
                                        )}
                                        {item.variation && Object.keys(item.variation).length > 0 && (
                                            <div className="cart-item-variation">{Object.entries(item.variation).map(([key, value]) => `${key.replace(/^attribute_/, '').replace(/^pa_/, '')}: ${value}`).join(' • ')}</div>
                                        )}
                                        <div className="cart-item-price">
                                            {formatPriceString(item.price)}
                                        </div>
                                    </div>
                                    
                                    <div className="cart-item-controls">
                                        <input
                                            type="number"
                                            className="quantity-stepper"
                                            value={item.quantity}
                                            onChange={(e) => handleQuantityChange(item.line_key || item.id, e.target.value)}
                                            min={item.quantity_rules?.min || 1}
                                            max={item.quantity_rules?.max || 999}
                                            aria-label={sprintf(__('Quantity for %s', 'b2b-sales-kit'), item.name)}
                                            title={sprintf(__('Quantity for %s', 'b2b-sales-kit'), item.name)}
                                        />
                                        
                                        <button
                                            type="button"
                                            className="remove-item-btn"
                                            onClick={() => handleRemoveItem(item.line_key || item.id)}
                                            aria-label={sprintf(__('Remove %s from order', 'b2b-sales-kit'), item.name)}
                                            title={sprintf(__('Remove %s from order', 'b2b-sales-kit'), item.name)}
                                        >
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                                                <polyline points="3,6 5,6 21,6"></polyline>
                                                <path d="M19,6v14a2,2,0,0,1-2,2H7a2,2,0,0,1-2-2V6m3,0V4a2,2,0,0,1,2-2h4a2,2,0,0,1,2,2V6"></path>
                                            </svg>
                                        </button>
                                    </div>
                                    
                                    <div className="cart-item-total">
                                        {formatPriceString(item.price * item.quantity)}
                                    </div>
                                </div>
                            ))}
                        </div>
                        
                        {/* Cart Totals */}
                        <div className="cart-totals">
                            <div className="cart-summary-row">
                                <span className="summary-label">
                                    {sprintf(__('Items (%d)', 'b2b-sales-kit'), totalItems)}
                                </span>
                                <span className="summary-value">
                                    {formatPriceString(cartTotal)}
                                </span>
                            </div>
                        </div>
                        
                        {/* Submit Button */}
                        <div className="cart-actions">
                            <button
                                type="button"
                                className={`submit-order-btn ${isSubmitting ? 'submitting' : ''}`}
                                onClick={handleSubmitOrder}
                                disabled={isSubmitting}
                            >
                                {isSubmitting ? (
                                    <>
                                        <span className="submit-spinner" aria-hidden="true"></span>
                                        {customerId ? __('Creating Order...', 'b2b-sales-kit') : __('Adding to Cart...', 'b2b-sales-kit')}
                                    </>
                                ) : (
                                    <>
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                            <circle cx="9" cy="21" r="1"></circle>
                                            <circle cx="20" cy="21" r="1"></circle>
                                            <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                                        </svg>
                                        {customerId ? __('Create Draft Order', 'b2b-sales-kit') : __('Add to Cart & Checkout', 'b2b-sales-kit')}
                                    </>
                                )}
                            </button>
                        </div>
                    </>
                )}
            </div>
        </div>
    );
}
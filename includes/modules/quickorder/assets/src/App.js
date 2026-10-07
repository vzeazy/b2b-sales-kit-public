/**
 * Quick Order Pad Main Application Component
 * 
 * Three-panel responsive layout:
 * 1. Search & Filters Panel (left)
 * 2. Virtualized Product Grid (center) 
 * 3. Order Summary Panel (right)
 */

import { useState, useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import FilterPanel from './components/FilterPanel';
import ProductGrid from './components/ProductGrid';
import OrderSummary from './components/OrderSummary';
import LoadingSpinner from './components/LoadingSpinner';
import ErrorMessage from './components/ErrorMessage';
import NotificationContainer from './components/NotificationContainer';
import { useQuickOrderStore } from './store/quickOrderStore';
import { OrderManagerProvider } from './context/OrderManagerContext';
import { useExternalOrderManager } from './hooks/useExternalOrderManager';
import { formatPriceString } from './utils/formatting';

export default function App({ initialCategory = '', customerId = '', adminMode = false, externalOrderManager = null }) {
    const [initialized, setInitialized] = useState(false);
    const [summaryVisible, setSummaryVisible] = useState(false);
    const [isMobile, setIsMobile] = useState(false);
    const [recentAdded, setRecentAdded] = useState(null);
    const [isIconBouncing, setIsIconBouncing] = useState(false);
    
    // Select only what we need from Zustand
    const error = useQuickOrderStore((state) => state.error);
    const pendingCart = useQuickOrderStore((state) => state.pendingCart) || [];
    const lastAddedItem = useQuickOrderStore((state) => state.lastAddedItem);
    const clearCart = useQuickOrderStore((state) => state.clearCart);
    const setError = useQuickOrderStore((state) => state.setError);
    
    // Inbound animation & top drawer trigger when an item is added
    useEffect(() => {
        if (!lastAddedItem || !lastAddedItem.timestamp) return;
        setRecentAdded(lastAddedItem);
        setIsIconBouncing(true);
        const bounceTimer = setTimeout(() => setIsIconBouncing(false), 900);
        const hideTimer = setTimeout(() => setRecentAdded(null), 2600);
        return () => {
            clearTimeout(bounceTimer);
            clearTimeout(hideTimer);
        };
    }, [lastAddedItem]);
    
    // Detect mobile viewport
    useEffect(() => {
        const checkMobile = () => {
            setIsMobile(window.innerWidth <= 1024);
        };
        
        checkMobile();
        window.addEventListener('resize', checkMobile);
        return () => window.removeEventListener('resize', checkMobile);
    }, []);
    
    // Total items count and subtotal across all lines in pending cart
    const totalItems = pendingCart.reduce((total, item) => total + (item.quantity || 0), 0);
    const cartTotal = pendingCart.reduce((total, item) => total + ((parseFloat(item.price) || 0) * (item.quantity || 0)), 0);
    
    // Use external order manager if provided
    useExternalOrderManager(externalOrderManager);
    
    // Determine if we should hide the internal order summary
    const hideInternalSummary = adminMode || !!externalOrderManager;
    
    // Initialize app once on mount
    useEffect(() => {
        if (!window.b2bsk_quick_order_data) {
            setError(__('Quick Order Pad configuration not found. Please refresh the page.', 'b2b-sales-kit'));
            return;
        }
        
        const store = useQuickOrderStore.getState();
        const userPreferences = window.b2bsk_quick_order_data?.user_preferences || {};
        const hierarchicalConfig = window.b2bsk_quick_order_data?.hierarchical || {};
        
        const rootElement = document.getElementById('b2bsk-quick-order-root');
        let domGroupingConfig = {};
        
        if (rootElement) {
            const configAttr = rootElement.getAttribute('data-grouping-config');
            if (configAttr) {
                try {
                    domGroupingConfig = JSON.parse(configAttr);
                } catch (e) {
                    console.warn('Failed to parse grouping config:', e);
                    domGroupingConfig = {};
                }
            }
        }
        
        const groupingConfig = {
            ...domGroupingConfig,
            ...hierarchicalConfig,
            hierarchical_enabled: hierarchicalConfig.enabled !== false,
            available_groupings: hierarchicalConfig.available_groupings || ['category'],
            default_view_mode: userPreferences.view_mode || domGroupingConfig.default_view_mode,
            default_grouping: userPreferences.hierarchy_type || domGroupingConfig.default_grouping
        };
        
        store.setViewMode(groupingConfig.default_view_mode || 'flat');
        store.setHierarchyType(groupingConfig.default_grouping || 'category');
        store.setGroupingConfig(groupingConfig);
        
        if (initialCategory) {
            store.setCategory(initialCategory);
        }
        
        if (customerId) {
            store.setCustomerId(customerId);
        }
        
        setInitialized(true);
    }, [initialCategory, customerId, setError]);
    
    if (!initialized) {
        return <LoadingSpinner message={__('Initializing Quick Order Pad...', 'b2b-sales-kit')} />;
    }
    
    if (error) {
        return (
            <div className="b2bsk-quick-order-app">
                <ErrorMessage 
                    message={error}
                    onRetry={() => {
                        setError(null);
                        setInitialized(false);
                        setTimeout(() => setInitialized(true), 100);
                    }}
                />
            </div>
        );
    }

    return (
        <OrderManagerProvider externalOrderManager={externalOrderManager}>
            <div className="b2bsk-quick-order-app">
            {/* Global Notifications */}
            <NotificationContainer />
            
            {/* Horizontal Filters at Top */}
            <div className="quick-order-filters-horizontal">
                <FilterPanel />
            </div>
            
            <div className={`quick-order-main-layout ${summaryVisible && !hideInternalSummary ? 'summary-visible' : ''} ${hideInternalSummary ? 'external-order-manager' : ''}`}>
                {/* Left: Product Table */}
                <div className="quick-order-products">
                    <ProductGrid />
                </div>
                
                {/* Right: Order Summary Slide-Over Drawer - Hidden when using external order manager */}
                {!hideInternalSummary && (
                    <>
                        {summaryVisible && (
                            <div
                                className="quick-order-drawer-backdrop"
                                onClick={() => setSummaryVisible(false)}
                                aria-hidden="true"
                            />
                        )}
                        <div className={`quick-order-summary ${summaryVisible ? 'visible' : 'hidden'} ${isMobile ? 'mobile-floating' : ''}`}>
                            <div className="summary-toggle">
                                <button
                                    type="button"
                                    className="summary-toggle-btn"
                                    onClick={() => setSummaryVisible(!summaryVisible)}
                                    aria-label={summaryVisible ? __('Hide order summary', 'b2b-sales-kit') : __('Show order summary', 'b2b-sales-kit')}
                                >
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                                        <circle cx="9" cy="21" r="1"></circle>
                                        <circle cx="20" cy="21" r="1"></circle>
                                        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                                    </svg>
                                    {pendingCart.length > 0 && (
                                        <span className="cart-count">{pendingCart.length}</span>
                                    )}
                                    <span className="toggle-text">
                                        {summaryVisible ? __('Hide', 'b2b-sales-kit') : __('Cart', 'b2b-sales-kit')}
                                    </span>
                                </button>
                            </div>
                            {summaryVisible && <OrderSummary onClose={() => setSummaryVisible(false)} />}
                        </div>
                        
                        {/* Floating Bottom Order Dock when summary is closed */}
                        {!summaryVisible && pendingCart.length > 0 && (
                            <div className="quick-order-bottom-dock" role="region" aria-label={__('Staged Order Summary', 'b2b-sales-kit')}>
                                {/* Top Drawer Preview Tag on Inbound Addition */}
                                {recentAdded && (
                                    <div className="dock-preview-drawer" key={recentAdded.timestamp}>
                                        <span className="preview-indicator">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="3" aria-hidden="true">
                                                <polyline points="20 6 9 17 4 12"></polyline>
                                            </svg>
                                            <span className="preview-qty">+{recentAdded.quantity}</span>
                                        </span>
                                        <span className="preview-name">{recentAdded.name}</span>
                                        <span className="preview-tag">{__('staged', 'b2b-sales-kit')}</span>
                                    </div>
                                )}

                                <div className="dock-content">
                                    <div className="dock-info" onClick={() => setSummaryVisible(true)} role="button" tabIndex="0">
                                        <div className={`dock-icon ${isIconBouncing ? 'has-inbound' : ''}`}>
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                                <polyline points="14 2 14 8 20 8"></polyline>
                                                <line x1="16" y1="13" x2="8" y2="13"></line>
                                                <line x1="16" y1="17" x2="8" y2="17"></line>
                                                <polyline points="10 9 9 9 8 9"></polyline>
                                            </svg>
                                            <span className="dock-count-badge">{totalItems}</span>
                                        </div>
                                        <div className="dock-text">
                                            <div className="dock-title-row">
                                                <span className="dock-title">{__('Order Pad', 'b2b-sales-kit')}</span>
                                                <span className="dock-staging-tag">{__('Staging', 'b2b-sales-kit')}</span>
                                            </div>
                                            <div className="dock-details">
                                                <span className="dock-items-count">
                                                    {sprintf(__('%1$d %2$s staged', 'b2b-sales-kit'), totalItems, totalItems === 1 ? __('item', 'b2b-sales-kit') : __('items', 'b2b-sales-kit'))}
                                                </span>
                                                <span className="dock-separator">·</span>
                                                <span className="dock-subtotal">{formatPriceString(cartTotal)}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div className="dock-actions">
                                        <button
                                            type="button"
                                            className="dock-clear-btn"
                                            onClick={() => {
                                                if (window.confirm(__('Are you sure you want to clear your staged order?', 'b2b-sales-kit'))) {
                                                    clearCart();
                                                }
                                            }}
                                            aria-label={__('Clear staged items', 'b2b-sales-kit')}
                                        >
                                            {__('Clear', 'b2b-sales-kit')}
                                        </button>
                                        <button
                                            type="button"
                                            className="dock-review-btn"
                                            onClick={() => setSummaryVisible(true)}
                                            aria-label={__('Review and transfer staged order to cart', 'b2b-sales-kit')}
                                        >
                                            <span>{__('Review & Transfer to Cart', 'b2b-sales-kit')}</span>
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5">
                                                <polyline points="9 18 15 12 9 6"></polyline>
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        )}
                    </>
                )}
            </div>
            
        </div>
        </OrderManagerProvider>
    );
}

/**
 * Quick Order Pad Main Application Component
 * 
 * Three-panel responsive layout:
 * 1. Search & Filters Panel (left)
 * 2. Virtualized Product Grid (center) 
 * 3. Order Summary Panel (right)
 */

import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import FilterPanel from './components/FilterPanel';
import ProductGrid from './components/ProductGrid';
import OrderSummary from './components/OrderSummary';
import LoadingSpinner from './components/LoadingSpinner';
import ErrorMessage from './components/ErrorMessage';
import NotificationContainer from './components/NotificationContainer';
import { useQuickOrderStore } from './store/quickOrderStore';
import { OrderManagerProvider } from './context/OrderManagerContext';
import { useExternalOrderManager } from './hooks/useExternalOrderManager';


export default function App({ initialCategory = '', customerId = '', adminMode = false, externalOrderManager = null }) {
    const [initialized, setInitialized] = useState(false);
    const [summaryVisible, setSummaryVisible] = useState(false);
    const [isMobile, setIsMobile] = useState(false);
    const [hasAutoShown, setHasAutoShown] = useState(false);
    
    // Global state
    const {
        isLoading,
        error,
        pendingCart,
        setCategory,
        setError,
        setCustomerId,
        setViewMode,
        setHierarchyType,
        setGroupingConfig,
    } = useQuickOrderStore();
    
    // Detect mobile viewport
    useEffect(() => {
        const checkMobile = () => {
            setIsMobile(window.innerWidth <= 1024);
        };
        
        checkMobile();
        window.addEventListener('resize', checkMobile);
        return () => window.removeEventListener('resize', checkMobile);
    }, []);
    
    // Use external order manager if provided
    useExternalOrderManager(externalOrderManager);
    
    // Determine if we should hide the internal order summary
    const hideInternalSummary = adminMode || !!externalOrderManager;
    
    // Smart auto-show: Show summary only when first item is added, then allow full manual control
    // Disabled in admin mode or when using external order manager
    useEffect(() => {
        if (!hideInternalSummary && pendingCart.length > 0 && !summaryVisible && !hasAutoShown) {
            setSummaryVisible(true);
            setHasAutoShown(true);
        }
    }, [hideInternalSummary, pendingCart.length, summaryVisible, hasAutoShown]);
    
    // Initialize app
    useEffect(() => {
        // Validate that we have the required global data
        if (!window.b2bsk_quick_order_data) {
            setError(__('Quick Order Pad configuration not found. Please refresh the page.', 'b2b-sales-kit'));
            return;
        }
        
        // Read hierarchical configuration from global data (updated by admin interface)
        const userPreferences = window.b2bsk_quick_order_data?.user_preferences || {};
        const hierarchicalConfig = window.b2bsk_quick_order_data?.hierarchical || {};
        
        // Also check DOM element for static configuration (fallback)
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
        
        // Merge configurations, preferring user preferences from global data
        const groupingConfig = {
            ...domGroupingConfig,
            ...hierarchicalConfig,
            // Map hierarchical config to expected format for FilterPanel
            hierarchical_enabled: hierarchicalConfig.enabled !== false,
            available_groupings: hierarchicalConfig.available_groupings || ['category'],
            default_view_mode: userPreferences.view_mode || domGroupingConfig.default_view_mode,
            default_grouping: userPreferences.hierarchy_type || domGroupingConfig.default_grouping
        };
        
        // Apply configuration to store
        setViewMode(groupingConfig.default_view_mode || 'flat');
        setHierarchyType(groupingConfig.default_grouping || 'category');
        
        // Store the full configuration for the FilterPanel
        setGroupingConfig(groupingConfig);
        
        // Set initial category if provided
        if (initialCategory) {
            setCategory(initialCategory);
        }
        
        // Set customer ID if provided (admin context)
        if (customerId) {
            setCustomerId(customerId);
        }
        
        setInitialized(true);
    }, [initialCategory, customerId, setCategory, setCustomerId, setError, setViewMode, setHierarchyType, setGroupingConfig]);
    
    // Show loading while initializing
    if (!initialized) {
        return <LoadingSpinner message={__('Initializing Quick Order Pad...', 'b2b-sales-kit')} />;
    }
    
    // Show error state
    if (error) {
        return (
            <div className="b2bsk-quick-order-app">
                <ErrorMessage 
                    message={error}
                    onRetry={() => {
                        setError(null);
                        setInitialized(false);
                        // Re-initialize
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
                
                {/* Right: Order Summary with Smart Auto-Hide - Hidden when using external order manager */}
                {!hideInternalSummary && (
                    <>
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
                            {summaryVisible && <OrderSummary />}
                        </div>
                        
                        {/* Floating toggle button when summary is completely hidden */}
                        {!summaryVisible && (
                            <div className="floating-cart-toggle">
                                <button
                                    type="button"
                                    className="floating-toggle-btn"
                                    onClick={() => setSummaryVisible(true)}
                                    aria-label={__('Show order summary', 'b2b-sales-kit')}
                                    title={pendingCart.length > 0 ? `${pendingCart.length} items in cart` : __('Open cart', 'b2b-sales-kit')}
                                >
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                                        <circle cx="9" cy="21" r="1"></circle>
                                        <circle cx="20" cy="21" r="1"></circle>
                                        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                                    </svg>
                                    {pendingCart.length > 0 && (
                                        <span className="floating-cart-count">{pendingCart.length}</span>
                                    )}
                                </button>
                            </div>
                        )}
                    </>
                )}
            </div>
            
        </div>
        </OrderManagerProvider>
    );
}


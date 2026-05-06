/**
 * Product Grid Component - v2
 * 
 * B2B-focused product table with conditional columns and pagination.
 * Optimized for bulk ordering workflows.
 */

import { useState, useEffect, useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useQuickOrderStore } from '../store/quickOrderStore';
import ProductRow from './ProductRow';
import ProductCard from './ProductCard';
import ProductGroup from './ProductGroup';
import LoadingSpinner from './LoadingSpinner';
import ErrorMessage from './ErrorMessage';
import SortableHeader from './SortableHeader';
import { sortProducts } from '../utils/sortUtils';

export default function ProductGrid() {
    const {
        products,
        groups,
        totalProducts,
        totalGroups,
        currentPage,
        totalPages,
        isLoading,
        error,
        searchTerm,
        category,
        customerId,
        viewMode,
        hierarchyType,
        sortConfig,
        setProducts,
        setGroups,
        setLoading,
        setError,
        setViewMode,
        setHierarchyType,
        setSortConfig,
    } = useQuickOrderStore();
    
    // Get settings from PHP data
    const settings = window.b2bsk_quick_order_data?.settings || {};
    const showSku = settings.show_sku_column !== false;
    const showStock = settings.show_stock_status !== false;
    const showImages = settings.show_product_images === true;
    
    // Handle sorting
    const handleSort = useCallback((newSortConfig) => {
        setSortConfig(newSortConfig);
    }, [setSortConfig]);
    
    // Get sorted products
    const sortedProducts = sortProducts(products, sortConfig);
    
    // Fetch products from API with AJAX fallback
    const fetchProducts = useCallback(async (page = 1) => {
        setLoading(true);
        setError(null);
        
        // Helper function to try AJAX fallback
        const tryAjaxFallback = async () => {
            const requestData = {
                search: searchTerm,
                category: category,
                page: page,
                per_page: window.b2bsk_quick_order_data?.settings?.products_per_page || 20,
                customer_id: customerId || 0,
                view_mode: viewMode,
                hierarchy_type: hierarchyType,
            };
            
            const formData = new FormData();
            formData.append('action', 'b2bsk_quickorder_get_products');
            formData.append('nonce', window.b2bsk_quick_order_data.nonce);
            formData.append('data', JSON.stringify(requestData));
            
            const ajaxResponse = await fetch(window.b2bsk_quick_order_data.ajax_url || '/wp-admin/admin-ajax.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            });
            
            if (!ajaxResponse.ok) {
                throw new Error(`AJAX HTTP ${ajaxResponse.status}`);
            }
            
            const ajaxData = await ajaxResponse.json();
            
            if (ajaxData.success && ajaxData.data) {
                return ajaxData.data;
            } else {
                throw new Error(ajaxData.data?.message || 'AJAX request failed');
            }
        };
        
        try {
            let data;
            
            // First try REST API
            try {
                const requestBody = {
                    search: searchTerm,
                    category: category,
                    page: page,
                    per_page: window.b2bsk_quick_order_data?.settings?.products_per_page || 20,
                    customer_id: customerId || 0,
                    view_mode: viewMode,
                    hierarchy_type: hierarchyType,
                };
                
                const response = await fetch(window.b2bsk_quick_order_data.api_url + 'products', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': window.b2bsk_quick_order_data.nonce,
                    },
                    body: JSON.stringify(requestBody),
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
            
            // Handle both flat and hierarchical responses
            
            if (data.view_mode === 'hierarchical' && viewMode === 'hierarchical') {
                // Hierarchical response for hierarchical view
                if (data.groups && Array.isArray(data.groups)) {
                    setGroups(data.groups);
                    setProducts([]); // Clear flat products array
                    
                    // Update pagination info
                    useQuickOrderStore.setState({
                        totalProducts: data.total_products || 0,
                        totalGroups: data.total_groups || 0,
                        currentPage: data.current_page || page,
                        totalPages: data.total_pages || 1,
                    });
                } else {
                    console.error('Invalid hierarchical response - no groups array:', data);
                    setError(__('Invalid hierarchical response from server', 'b2b-sales-kit'));
                }
            } else if (data.view_mode === 'hierarchical' && viewMode === 'flat') {
                // Hierarchical response but flat view requested - flatten the groups
                if (data.groups && Array.isArray(data.groups)) {
                    const flattenedProducts = [];
                    data.groups.forEach(group => {
                        if (group.products && Array.isArray(group.products)) {
                            flattenedProducts.push(...group.products);
                        }
                    });
                    
                    setProducts(flattenedProducts);
                    setGroups([]); // Clear groups array
                    
                    // Update pagination info
                    useQuickOrderStore.setState({
                        totalProducts: flattenedProducts.length,
                        currentPage: data.current_page || page,
                        totalPages: data.total_pages || 1,
                    });
                } else {
                    setError(__('Invalid hierarchical response from server', 'b2b-sales-kit'));
                }
            } else {
                // Flat response (backward compatibility)
                if (data.products && Array.isArray(data.products)) {
                    setProducts(data.products);
                    setGroups([]); // Clear groups array
                    
                    // Update pagination info
                    useQuickOrderStore.setState({
                        totalProducts: data.total_products || 0,
                        currentPage: data.current_page || page,
                        totalPages: data.total_pages || 1,
                    });
                } else {
                    setError(__('Invalid response from server', 'b2b-sales-kit'));
                }
            }
            
        } catch (error) {
            console.error('Error in fetchProducts:', error);
            setError(error.message || __('Failed to load products', 'b2b-sales-kit'));
        } finally {
            setLoading(false);
        }
    }, [searchTerm, category, customerId, viewMode, hierarchyType, setProducts, setGroups, setLoading, setError]);
    
    // Initialize with restored page from sessionStorage, then load products
    useEffect(() => {
        let initialPage = 1;
        
        // Restore page from sessionStorage
        if (typeof window !== 'undefined' && typeof sessionStorage !== 'undefined') {
            const savedPage = sessionStorage.getItem('b2b_sales_kit_quickorder_page');
            if (savedPage) {
                initialPage = Math.max(1, parseInt(savedPage));
            }
        }
        
        // Update store with initial page and fetch products
        useQuickOrderStore.setState({ currentPage: initialPage });
        fetchProducts(initialPage);
    }, []); // Run only on mount
    
    useEffect(() => {
        if (currentPage > 1) {
            sessionStorage.removeItem('b2b_sales_kit_quickorder_page');
            fetchProducts(1);
        } else {
            fetchProducts(1);
        }
    }, [searchTerm, category, viewMode, hierarchyType]);

    // Handle customer ID changes - refetch products with new customer context
    useEffect(() => {
        // Only refetch if we have products already loaded (avoid double initial load)
        if (products.length > 0 || (customerId && products.length === 0)) {
            fetchProducts(currentPage);
        }
    }, [customerId]); // Only run when customer ID changes
    
    // Handle pagination
    const handlePageChange = (newPage) => {
        if (newPage >= 1 && newPage <= totalPages && !isLoading) {
            // Save page to sessionStorage for persistence
            if (typeof sessionStorage !== 'undefined') {
                if (newPage === 1) {
                    sessionStorage.removeItem('b2b_sales_kit_quickorder_page');
                } else {
                    sessionStorage.setItem('b2b_sales_kit_quickorder_page', newPage.toString());
                }
            }
            
            fetchProducts(newPage);
        }
    };
    
    // Show error state
    if (error) {
        return (
            <div className="product-grid">
                <ErrorMessage 
                    message={error}
                    onRetry={() => fetchProducts(currentPage)}
                />
            </div>
        );
    }
    
    // Show empty state - but only after initial load attempt
    const hasContent = viewMode === 'hierarchical' ? groups.length > 0 : products.length > 0;
    const hasAttemptedLoad = viewMode === 'hierarchical' ? 
        (groups.length > 0 || totalGroups === 0) : 
        (products.length > 0 || totalProducts === 0);
    
    if (!isLoading && !hasContent && hasAttemptedLoad) {
        return (
            <div className="product-grid">
                <div className="empty-state">
                    <div className="empty-state-icon">
                        <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5">
                            <circle cx="11" cy="11" r="8"></circle>
                            <path d="m21 21-4.35-4.35"></path>
                        </svg>
                    </div>
                    <h3 className="empty-state-title">
                        {searchTerm || category 
                            ? __('No products found', 'b2b-sales-kit')
                            : __('No products available', 'b2b-sales-kit')
                        }
                    </h3>
                    <p className="empty-state-description">
                        {searchTerm || category
                            ? __('Try adjusting your search or filters', 'b2b-sales-kit')
                            : __('Products will appear here when available', 'b2b-sales-kit')
                        }
                    </p>
                </div>
            </div>
        );
    }
    
    return (
        <div className={`product-grid ${isLoading ? 'loading' : ''}`}>
            {/* Localized Loading Overlay for Product Area Only */}
            {isLoading && (
                <div className="product-grid-loading-overlay">
                    <LoadingSpinner message={__('Loading products...', 'b2b-sales-kit')} />
                </div>
            )}
            
            {/* Header with product count */}
            <div className="product-grid-header">
                <div className="product-count">
                    {totalProducts > 0 && !isLoading && (
                        <span className="count-text">
                            {totalProducts === 1 
                                ? __('1 product found', 'b2b-sales-kit')
                                : `${totalProducts} ${__('products found', 'b2b-sales-kit')}`
                            }
                        </span>
                    )}
                </div>
                
                {isLoading && (
                    <div className="grid-loading">
                        <LoadingSpinner size="small" />
                    </div>
                )}
            </div>
            
            {/* Hierarchical View */}
            {viewMode === 'hierarchical' ? (
                <div className="product-groups-container">
                    {isLoading && groups.length === 0 ? (
                        // Show skeleton groups while loading
                        <div className="groups-loading">
                            <LoadingSpinner message={__('Loading groups...', 'b2b-sales-kit')} />
                        </div>
                    ) : (
                        groups.map((group) => {
                            return (
                                <ProductGroup 
                                    key={group.id} 
                                    group={group}
                                    showImages={showImages}
                                    showSku={showSku}
                                    showStock={showStock}
                                />
                            );
                        })
                    )}
                </div>
            ) : (
                /* Flat View (Default) */
                <>
                    {/* Product Table (Desktop) */}
                    <div className="product-table-container">
                        <table className="product-table">
                            <thead>
                                <tr>
                                    {showImages && <th className="product-image-header">{__('Image', 'b2b-sales-kit')}</th>}
                                    <SortableHeader 
                                        label={__('Product', 'b2b-sales-kit')} 
                                        sortKey="name" 
                                        currentSort={sortConfig} 
                                        onSort={handleSort} 
                                        className="product-name-header" 
                                    />
                                    {showSku && (
                                        <SortableHeader 
                                            label={__('SKU', 'b2b-sales-kit')} 
                                            sortKey="sku" 
                                            currentSort={sortConfig} 
                                            onSort={handleSort} 
                                            className="product-sku-header" 
                                        />
                                    )}
                                    <SortableHeader 
                                        label={__('Price', 'b2b-sales-kit')} 
                                        sortKey="price" 
                                        currentSort={sortConfig} 
                                        onSort={handleSort} 
                                        className="product-price-header" 
                                    />
                                    {showStock && (
                                        <SortableHeader 
                                            label={__('Stock', 'b2b-sales-kit')} 
                                            sortKey="stock_status" 
                                            currentSort={sortConfig} 
                                            onSort={handleSort} 
                                            className="product-stock-header" 
                                        />
                                    )}
                                    <th className="product-quantity-header">{__('Quantity', 'b2b-sales-kit')}</th>
                                    <th className="product-action-header">{__('Action', 'b2b-sales-kit')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {isLoading && products.length === 0 ? (
                                    // Show skeleton rows while loading
                                    Array.from({ length: 5 }).map((_, index) => (
                                        <ProductRow key={`skeleton-${index}`} product={null} />
                                    ))
                                ) : (
                                    sortedProducts.map((product) => (
                                        <ProductRow key={product.id} product={product} />
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                    
                    {/* Product Cards (Mobile) */}
                    <div className="product-cards">
                        {isLoading && products.length === 0 ? (
                            // Show skeleton cards while loading
                            Array.from({ length: 3 }).map((_, index) => (
                                <ProductCard key={`skeleton-${index}`} product={null} />
                            ))
                        ) : (
                            sortedProducts.map((product) => (
                                <ProductCard key={product.id} product={product} />
                            ))
                        )}
                    </div>
                </>
            )}
            
            {/* Pagination */}
            {totalPages > 1 && (
                <div className="pagination">
                    <button
                        type="button"
                        className="pagination-btn"
                        onClick={() => handlePageChange(currentPage - 1)}
                        disabled={currentPage <= 1 || isLoading}
                        aria-label={__('Previous page', 'b2b-sales-kit')}
                    >
                        ‹ {__('Previous', 'b2b-sales-kit')}
                    </button>
                    
                    <span className="pagination-info">
                        {__('Page', 'b2b-sales-kit')} {currentPage} {__('of', 'b2b-sales-kit')} {totalPages}
                    </span>
                    
                    <button
                        type="button"
                        className="pagination-btn"
                        onClick={() => handlePageChange(currentPage + 1)}
                        disabled={currentPage >= totalPages || isLoading}
                        aria-label={__('Next page', 'b2b-sales-kit')}
                    >
                        {__('Next', 'b2b-sales-kit')} ›
                    </button>
                </div>
            )}
        </div>
    );
}
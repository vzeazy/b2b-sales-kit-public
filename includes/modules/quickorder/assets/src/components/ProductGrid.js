/**
 * Product Grid Component - v2
 * 
 * B2B-focused product table with server-side sorting, configurable page size,
 * conditional columns, and pagination.
 */

import { useEffect, useCallback, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useQuickOrderStore } from '../store/quickOrderStore';
import ProductRow from './ProductRow';
import ProductCard from './ProductCard';
import ProductRenderer from './ProductRenderer';
import ProductGroup from './ProductGroup';
import LoadingSpinner from './LoadingSpinner';
import ErrorMessage from './ErrorMessage';
import SortableHeader from './SortableHeader';

/**
 * Generate smart pagination page numbers list with ellipsis.
 */
function getPageNumbers(current, total) {
    if (total <= 7) {
        return Array.from({ length: total }, (_, i) => i + 1);
    }
    if (current <= 4) {
        return [1, 2, 3, 4, 5, '...', total];
    }
    if (current >= total - 3) {
        return [1, '...', total - 4, total - 3, total - 2, total - 1, total];
    }
    return [1, '...', current - 1, current, current + 1, '...', total];
}

export default function ProductGrid() {
    const latestRequestIdRef = useRef(0);
    const isFirstMountRef = useRef(true);

    const {
        products = [],
        groups = [],
        totalProducts = 0,
        totalGroups = 0,
        currentPage = 1,
        totalPages = 1,
        isLoading = false,
        error = null,
        searchTerm = '',
        category = '',
        customerId = '',
        viewMode = 'flat',
        hierarchyType = 'category',
        sortConfig = { key: null, direction: null },
        perPage = 20,
        setProducts,
        setGroups,
        setLoading,
        setError,
        setViewMode,
        setSortConfig,
        setPerPage,
        setVariationDisplayMode,
    } = useQuickOrderStore();
    
    // Get settings from PHP data
    const settings = window.b2bsk_quick_order_data?.settings || {};
    const showSku = settings.show_sku_column !== false;
    const showStock = settings.show_stock_status !== false;
    const showImages = settings.show_product_images === true;
    
    const safeSortConfig = sortConfig || { key: null, direction: null };
    const sortKey = safeSortConfig.key || 'name';
    const sortDirection = safeSortConfig.direction || 'asc';
    
    // Handle sorting
    const handleSort = useCallback((newSortConfig) => {
        if (typeof setSortConfig === 'function') {
            setSortConfig(newSortConfig);
        }
    }, [setSortConfig]);
    
    // Fetch products from API with AJAX fallback (server-side sorting and pagination)
    const fetchProducts = useCallback(async (page = 1) => {
        const requestId = ++latestRequestIdRef.current;
        setLoading(true);
        setError(null);
        
        const tryAjaxFallback = async () => {
            const requestData = {
                search: searchTerm,
                category: category,
                page: page,
                per_page: perPage,
                orderby: sortKey,
                order: sortDirection,
                customer_id: customerId || 0,
                view_mode: viewMode,
                hierarchy_type: hierarchyType,
            };
            
            const formData = new FormData();
            formData.append('action', 'b2bsk_quickorder_get_products');
            formData.append('nonce', window.b2bsk_quick_order_data?.nonce || '');
            formData.append('data', JSON.stringify(requestData));
            
            const ajaxResponse = await fetch(window.b2bsk_quick_order_data?.ajax_url || '/wp-admin/admin-ajax.php', {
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
                    per_page: perPage,
                    orderby: sortKey,
                    order: sortDirection,
                    customer_id: customerId || 0,
                    view_mode: viewMode,
                    hierarchy_type: hierarchyType,
                };
                
                const response = await fetch((window.b2bsk_quick_order_data?.api_url || '/wp-json/b2b-sales-kit/v1/quick-order/') + 'products', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': window.b2bsk_quick_order_data?.nonce || '',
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
            
            if (requestId !== latestRequestIdRef.current) {
                return;
            }
            
            if (data.view_mode === 'hierarchical' && viewMode === 'hierarchical') {
                if (data.groups && Array.isArray(data.groups)) {
                    setGroups(data.groups);
                    setProducts([]);
                    
                    useQuickOrderStore.setState({
                        totalProducts: data.total_products || 0,
                        totalParentProducts: data.total_parent_products || 0,
                        totalVariations: data.total_variations || 0,
                        totalGroups: data.total_groups || 0,
                        currentPage: data.current_page || page,
                        totalPages: data.total_pages || 1,
                    });
                    setVariationDisplayMode(data.variation_display_mode || 'matrix');
                } else {
                    setError(__('Invalid hierarchical response from server', 'b2b-sales-kit'));
                }
            } else if (data.view_mode === 'hierarchical' && viewMode === 'flat') {
                if (data.groups && Array.isArray(data.groups)) {
                    const flattenedProducts = [];
                    data.groups.forEach(group => {
                        if (group.products && Array.isArray(group.products)) {
                            flattenedProducts.push(...group.products);
                        }
                    });
                    
                    setProducts(flattenedProducts);
                    setGroups([]);
                    
                    useQuickOrderStore.setState({
                        totalProducts: data.total_products || flattenedProducts.length,
                        totalParentProducts: data.total_parent_products || 0,
                        totalVariations: data.total_variations || 0,
                        currentPage: data.current_page || page,
                        totalPages: data.total_pages || 1,
                    });
                    setVariationDisplayMode(data.variation_display_mode || 'matrix');
                } else {
                    setError(__('Invalid hierarchical response from server', 'b2b-sales-kit'));
                }
            } else {
                if (data.products && Array.isArray(data.products)) {
                    if (viewMode === 'hierarchical' && data.compatibility?.fallback === 'flat') {
                        setViewMode('flat');
                    }
                    setProducts(data.products);
                    setGroups([]);
                    
                    useQuickOrderStore.setState({
                        totalProducts: data.total_products || 0,
                        totalParentProducts: data.total_parent_products || 0,
                        totalVariations: data.total_variations || 0,
                        currentPage: data.current_page || page,
                        totalPages: data.total_pages || 1,
                    });
                    setVariationDisplayMode(data.variation_display_mode || 'matrix');
                } else {
                    setError(__('Invalid response from server', 'b2b-sales-kit'));
                }
            }
            
        } catch (err) {
            if (requestId === latestRequestIdRef.current) {
                console.error('Error in fetchProducts:', err);
                setError(err.message || __('Failed to load products', 'b2b-sales-kit'));
            }
        } finally {
            if (requestId === latestRequestIdRef.current) {
                setLoading(false);
            }
        }
    }, [searchTerm, category, customerId, viewMode, hierarchyType, perPage, sortKey, sortDirection, setProducts, setGroups, setLoading, setError, setViewMode, setVariationDisplayMode]);
    
    // Consolidated effect for mount and filter/sort/perPage updates
    useEffect(() => {
        let pageToFetch = 1;
        if (isFirstMountRef.current) {
            isFirstMountRef.current = false;
            if (typeof window !== 'undefined' && typeof sessionStorage !== 'undefined') {
                const savedPage = sessionStorage.getItem('b2b_sales_kit_quickorder_page');
                if (savedPage) {
                    pageToFetch = Math.max(1, parseInt(savedPage, 10));
                }
            }
            useQuickOrderStore.setState({ currentPage: pageToFetch });
        } else {
            if (typeof sessionStorage !== 'undefined') {
                sessionStorage.removeItem('b2b_sales_kit_quickorder_page');
            }
            useQuickOrderStore.setState({ currentPage: 1 });
            pageToFetch = 1;
        }
        fetchProducts(pageToFetch);
    }, [searchTerm, category, customerId, viewMode, hierarchyType, perPage, safeSortConfig.key, safeSortConfig.direction]);
    
    // Handle pagination
    const handlePageChange = (newPage) => {
        if (newPage >= 1 && newPage <= totalPages && !isLoading) {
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
    
    const safeProducts = Array.isArray(products) ? products : [];
    const safeGroups = Array.isArray(groups) ? groups : [];
    
    // Show empty state - but only after initial load attempt
    const hasContent = viewMode === 'hierarchical' ? safeGroups.length > 0 : safeProducts.length > 0;
    const hasAttemptedLoad = viewMode === 'hierarchical' ? 
        (safeGroups.length > 0 || !isLoading) : 
        (safeProducts.length > 0 || !isLoading);
    
    if (!hasContent && hasAttemptedLoad && !isLoading) {
        return (
            <div className="product-grid empty">
                <div className="quick-order-empty-state">
                    <div className="empty-state-icon">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5">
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

    const startItem = totalProducts === 0 ? 0 : (currentPage - 1) * perPage + 1;
    const endItem = Math.min(currentPage * perPage, totalProducts);
    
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
                                : sprintf(__('%d products found', 'b2b-sales-kit'), totalProducts)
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
                    {isLoading && safeGroups.length === 0 ? (
                        <div className="groups-loading">
                            <LoadingSpinner message={__('Loading groups...', 'b2b-sales-kit')} />
                        </div>
                    ) : (
                        safeGroups.map((group) => (
                            <ProductGroup 
                                key={group.id} 
                                group={group}
                                showImages={showImages}
                                showSku={showSku}
                                showStock={showStock}
                            />
                        ))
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
                                        currentSort={safeSortConfig} 
                                        onSort={handleSort} 
                                        className="product-name-header" 
                                    />
                                    {showSku && (
                                        <SortableHeader 
                                            label={__('SKU', 'b2b-sales-kit')} 
                                            sortKey="sku" 
                                            currentSort={safeSortConfig} 
                                            onSort={handleSort} 
                                            className="product-sku-header" 
                                        />
                                    )}
                                    <SortableHeader 
                                        label={__('Price', 'b2b-sales-kit')} 
                                        sortKey="price" 
                                        currentSort={safeSortConfig} 
                                        onSort={handleSort} 
                                        className="product-price-header" 
                                    />
                                    {showStock && (
                                        <SortableHeader 
                                            label={__('Stock', 'b2b-sales-kit')} 
                                            sortKey="stock_status" 
                                            currentSort={safeSortConfig} 
                                            onSort={handleSort} 
                                            className="product-stock-header" 
                                        />
                                    )}
                                    <th className="product-quantity-header">{__('Quantity', 'b2b-sales-kit')}</th>
                                    <th className="product-action-header">{__('Action', 'b2b-sales-kit')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {isLoading && safeProducts.length === 0 ? (
                                    Array.from({ length: 5 }).map((_, index) => (
                                        <ProductRow key={`skeleton-${index}`} product={null} />
                                    ))
                                ) : (
                                    safeProducts.map((product) => (
                                        <ProductRenderer key={product.id} product={product} />
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                    
                    {/* Product Cards (Mobile) */}
                    <div className="product-cards">
                        {isLoading && safeProducts.length === 0 ? (
                            Array.from({ length: 3 }).map((_, index) => (
                                <ProductCard key={`skeleton-${index}`} product={null} />
                            ))
                        ) : (
                            safeProducts.map((product) => (
                                <ProductRenderer key={`mobile-${product.id}`} product={product} mobile />
                            ))
                        )}
                    </div>
                </>
            )}
            
            {/* Enterprise B2B Pagination & Page Size Toolbar */}
            {totalProducts > 0 && (
                <div className="quick-order-pagination-wrapper">
                    {/* Left: Showing Range Summary */}
                    <div className="pagination-summary">
                        <span className="summary-text">
                            {sprintf(
                                __('Showing %1$d–%2$d of %3$d products', 'b2b-sales-kit'),
                                startItem,
                                endItem,
                                totalProducts
                            )}
                        </span>
                    </div>

                    {/* Center: Numbered Page Navigation */}
                    {totalPages > 1 && (
                        <nav className="pagination-nav" aria-label={__('Product pages', 'b2b-sales-kit')}>
                            <button
                                type="button"
                                className="pagination-nav-btn pagination-prev-btn"
                                onClick={() => handlePageChange(currentPage - 1)}
                                disabled={currentPage <= 1 || isLoading}
                                aria-label={__('Previous page', 'b2b-sales-kit')}
                                title={__('Previous page', 'b2b-sales-kit')}
                            >
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
                                    <polyline points="15 18 9 12 15 6"></polyline>
                                </svg>
                                <span>{__('Prev', 'b2b-sales-kit')}</span>
                            </button>

                            <div className="pagination-pages">
                                {getPageNumbers(currentPage, totalPages).map((page, idx) => {
                                    if (page === '...') {
                                        return (
                                            <span key={`ellipsis-${idx}`} className="pagination-ellipsis" aria-hidden="true">
                                                …
                                            </span>
                                        );
                                    }
                                    const isCurrent = page === currentPage;
                                    return (
                                        <button
                                            key={`page-${page}`}
                                            type="button"
                                            className={`pagination-page-btn ${isCurrent ? 'is-active' : ''}`}
                                            onClick={() => handlePageChange(page)}
                                            disabled={isLoading || isCurrent}
                                            aria-current={isCurrent ? 'page' : undefined}
                                            aria-label={sprintf(__('Page %d', 'b2b-sales-kit'), page)}
                                        >
                                            {page}
                                        </button>
                                    );
                                })}
                            </div>

                            <button
                                type="button"
                                className="pagination-nav-btn pagination-next-btn"
                                onClick={() => handlePageChange(currentPage + 1)}
                                disabled={currentPage >= totalPages || isLoading}
                                aria-label={__('Next page', 'b2b-sales-kit')}
                                title={__('Next page', 'b2b-sales-kit')}
                            >
                                <span>{__('Next', 'b2b-sales-kit')}</span>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
                                    <polyline points="9 18 15 12 9 6"></polyline>
                                </svg>
                            </button>
                        </nav>
                    )}

                    {/* Right: Segmented 1-Click Page Size Selector */}
                    <div className="pagination-per-page">
                        <span className="per-page-label">{__('Show:', 'b2b-sales-kit')}</span>
                        <div className="per-page-options" role="group" aria-label={__('Products per page', 'b2b-sales-kit')}>
                            {[20, 50, 100].map((size) => (
                                <button
                                    key={`size-${size}`}
                                    type="button"
                                    className={`per-page-btn ${perPage === size ? 'is-active' : ''}`}
                                    onClick={() => setPerPage(size)}
                                    disabled={isLoading || perPage === size}
                                    aria-pressed={perPage === size}
                                    title={sprintf(__('Show %d products per page', 'b2b-sales-kit'), size)}
                                >
                                    {size}
                                </button>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
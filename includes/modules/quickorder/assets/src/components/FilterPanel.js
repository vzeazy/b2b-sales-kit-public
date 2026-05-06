/**
 * Filter Panel Component
 * 
 * Provides search input and category filters for the product grid.
 * Updates global state which triggers product grid re-render.
 */

import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useQuickOrderStore } from '../store/quickOrderStore';

export default function FilterPanel() {
    const [localSearchTerm, setLocalSearchTerm] = useState('');
    const [searchTimeout, setSearchTimeout] = useState(null);
    
    const {
        searchTerm,
        category,
        viewMode,
        hierarchyType,
        groupingConfig,
        setSearchTerm,
        setCategory,
        setViewMode,
        setHierarchyType,
    } = useQuickOrderStore();
    
    // Debounced search to avoid too many API calls
    useEffect(() => {
        if (searchTimeout) {
            clearTimeout(searchTimeout);
        }
        
        const timeout = setTimeout(() => {
            setSearchTerm(localSearchTerm);
        }, 300); // 300ms debounce
        
        setSearchTimeout(timeout);
        
        return () => {
            if (timeout) {
                clearTimeout(timeout);
            }
        };
    }, [localSearchTerm, setSearchTerm]);
    
    const handleSearchChange = (event) => {
        setLocalSearchTerm(event.target.value);
    };
    
    const handleCategoryChange = (event) => {
        setCategory(event.target.value);
    };
    
    const handleViewModeChange = (event) => {
        console.log('View Mode changed to:', event.target.value);
        setViewMode(event.target.value);
    };
    
    const handleHierarchyTypeChange = (event) => {
        console.log('Hierarchy Type changed to:', event.target.value);
        const newHierarchyType = event.target.value;
        setHierarchyType(newHierarchyType);
        
        // Automatically switch to hierarchical view when a hierarchical data source is selected
        // This ensures that grouped data sources like "All Products" are properly displayed
        if (newHierarchyType && newHierarchyType !== 'flat' && viewMode === 'flat') {
            console.log('Auto-switching to hierarchical view for grouped data source');
            setViewMode('hierarchical');
        }
    };
    
    const clearFilters = () => {
        setLocalSearchTerm('');
        setSearchTerm('');
        setCategory('');
    };
    
    // Check if search and category filter are enabled from settings
    const searchEnabled = window.b2bsk_quick_order_data?.settings?.enable_search !== false;
    const categoryEnabled = window.b2bsk_quick_order_data?.settings?.enable_category_filter !== false;
    
    // Get grouping configuration with fallbacks
    const hierarchicalEnabled = groupingConfig.hierarchical_enabled !== false;
    const availableGroupings = groupingConfig.available_groupings || ['category'];
    const showViewModeToggle = hierarchicalEnabled && availableGroupings.length > 0;
    
    
    // Create grouping options with human-readable labels
    const getGroupingLabel = (grouping) => {
        const labels = {
            'category': __('All Products', 'b2b-sales-kit'),
            'recent_orders': __('Recent Orders', 'b2b-sales-kit'),
            'purchase_lists': __('Purchase Lists', 'b2b-sales-kit'),
            'popular_products': __('Popular Products', 'b2b-sales-kit'),
        };
        return labels[grouping] || grouping;
    };
    
    return (
        <div className="filter-panel-horizontal">
            <div className="filter-panel-content">
                {/* Search Input */}
                {searchEnabled && (
                    <>
                        <label htmlFor="product-search" className="filter-label">
                            {__('Search', 'b2b-sales-kit')}
                        </label>
                        <div className="search-input-wrapper">
                            <input
                                type="search"
                                id="product-search"
                                className="search-input"
                                placeholder={window.b2bsk_quick_order_data?.strings?.search_placeholder || __('Search products...', 'b2b-sales-kit')}
                                value={localSearchTerm}
                                onChange={handleSearchChange}
                                aria-label={__('Search products by name or SKU', 'b2b-sales-kit')}
                            />
                            <div className="search-icon" aria-hidden="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                                    <circle cx="11" cy="11" r="8"></circle>
                                    <path d="m21 21-4.35-4.35"></path>
                                </svg>
                            </div>
                        </div>
                    </>
                )}
                
                {/* Category Filter */}
                {categoryEnabled && (
                    <>
                        <label htmlFor="category-filter" className="filter-label">
                            {__('Category', 'b2b-sales-kit')}
                        </label>
                        <select
                            id="category-filter"
                            className="filter-select category-select"
                            value={category}
                            onChange={handleCategoryChange}
                            aria-label={__('Filter by product category', 'b2b-sales-kit')}
                        >
                            <option value="">{__('All Categories', 'b2b-sales-kit')}</option>
                            {/* Note: In a real implementation, we would fetch categories from the API */}
                        </select>
                    </>
                )}
                
                {/* View Mode Controls - Only show if hierarchical view is enabled */}
                {showViewModeToggle && (
                    <>
                        <label htmlFor="view-mode" className="filter-label">
                            {__('View', 'b2b-sales-kit')}
                        </label>
                        <select
                            id="view-mode"
                            className="filter-select view-mode-select"
                            value={viewMode}
                            onChange={handleViewModeChange}
                            aria-label={__('Choose display mode', 'b2b-sales-kit')}
                        >
                            <option value="flat">{__('List View', 'b2b-sales-kit')}</option>
                            <option value="hierarchical">{__('Grouped View', 'b2b-sales-kit')}</option>
                        </select>
                    </>
                )}
                
                {/* Hierarchy Type - Show when hierarchical is enabled and multiple options available */}
                {showViewModeToggle && availableGroupings.length > 1 && (
                    <>
                        <label htmlFor="hierarchy-type" className="filter-label">
                            {__('Data Source', 'b2b-sales-kit')}
                        </label>
                        <select
                            id="hierarchy-type"
                            className="filter-select hierarchy-type-select"
                            value={hierarchyType}
                            onChange={handleHierarchyTypeChange}
                            aria-label={__('Choose data source', 'b2b-sales-kit')}
                        >
                            {availableGroupings.map(grouping => (
                                <option key={grouping} value={grouping}>
                                    {getGroupingLabel(grouping)}
                                </option>
                            ))}
                        </select>
                    </>
                )}
                
                {/* Clear Filters */}
                {(searchTerm || category) && (
                    <button
                        type="button"
                        className="clear-filters-btn"
                        onClick={clearFilters}
                        aria-label={__('Clear all filters', 'b2b-sales-kit')}
                    >
                        {__('Clear', 'b2b-sales-kit')}
                    </button>
                )}
                
                {/* Active Filter Tags */}
                <div className="filter-tags">
                    {searchTerm && (
                        <span className="filter-tag">
                            {__('Search:', 'b2b-sales-kit')} "{searchTerm}"
                        </span>
                    )}
                    {category && (
                        <span className="filter-tag">
                            {__('Category:', 'b2b-sales-kit')} {category}
                        </span>
                    )}
                </div>
            </div>
        </div>
    );
}
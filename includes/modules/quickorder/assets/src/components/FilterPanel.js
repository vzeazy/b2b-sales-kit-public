/**
 * Filter Panel Component - Enterprise B2B Toolbar
 * 
 * Provides:
 * 1. Fast search input with keyboard shortcut ('/' or '⌘K'), clear button, and debounce
 * 2. In-toolbar Category selector with product counts
 * 3. 1-Click Segmented View Mode switcher (List vs Grouped)
 * 4. Expand / Collapse Variations bulk toggle
 * 5. Active filter chips bar with 1-click individual removal and "Clear All"
 */

import { useState, useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useQuickOrderStore } from '../store/quickOrderStore';

export default function FilterPanel() {
    const [localSearchTerm, setLocalSearchTerm] = useState('');
    const [searchTimeout, setSearchTimeout] = useState(null);
    const searchInputRef = useRef(null);
    
    const {
        searchTerm,
        category,
        viewMode,
        totalProducts,
        isLoading,
        groupingConfig,
        expandAllVariations,
        toggleExpandAllVariations,
        setSearchTerm,
        setCategory,
        setViewMode,
    } = useQuickOrderStore();

    const categories = window.b2bsk_quick_order_data?.categories || [];
    const searchEnabled = window.b2bsk_quick_order_data?.settings?.enable_search !== false;
    const hierarchicalEnabled = groupingConfig.hierarchical_enabled !== false;
    
    // Sync local search term with store
    useEffect(() => {
        setLocalSearchTerm(searchTerm || '');
    }, [searchTerm]);
    
    // Keyboard shortcut to focus search input ('/' key)
    useEffect(() => {
        const handleKeyDown = (e) => {
            if (e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) {
                e.preventDefault();
                searchInputRef.current?.focus();
                searchInputRef.current?.select();
            } else if (e.key === 'Escape' && document.activeElement === searchInputRef.current) {
                searchInputRef.current?.blur();
            }
        };
        
        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, []);
    
    // Debounced search to prevent unnecessary queries
    useEffect(() => {
        if (searchTimeout) {
            clearTimeout(searchTimeout);
        }
        
        const timeout = setTimeout(() => {
            if (localSearchTerm !== searchTerm) {
                setSearchTerm(localSearchTerm);
            }
        }, 280);
        
        setSearchTimeout(timeout);
        
        return () => {
            if (timeout) {
                clearTimeout(timeout);
            }
        };
    }, [localSearchTerm, searchTerm, setSearchTerm]);
    
    const handleSearchChange = (e) => {
        setLocalSearchTerm(e.target.value);
    };
    
    const clearSearch = () => {
        setLocalSearchTerm('');
        setSearchTerm('');
    };

    const handleCategoryChange = (e) => {
        const newCat = e.target.value;
        setCategory(newCat);
    };

    const clearCategory = () => {
        setCategory('');
    };

    const clearAllFilters = () => {
        setLocalSearchTerm('');
        setSearchTerm('');
        setCategory('');
    };

    const currentCategoryObj = categories.find((c) => c.slug === category);
    const categoryLabel = currentCategoryObj ? currentCategoryObj.name : category;
    const hasActiveFilters = Boolean(searchTerm || category);

    return (
        <div className="quick-order-toolbar grt-local-search-toolbar mb-3">
            <div className="quick-order-toolbar__inner grt-local-search-toolbar__inner">
                {/* 1. Fast Search Input */}
                {searchEnabled && (
                    <div className="quick-order-toolbar__search grt-local-search-toolbar__search">
                        <label htmlFor="product-search" className="visually-hidden">
                            {__('Filter products', 'b2b-sales-kit')}
                        </label>
                        <div className="quick-order-search-input grt-filter-search-input">
                            <span className="quick-order-search-icon grt-filter-search-input__icon" aria-hidden="true">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round">
                                    <circle cx="11" cy="11" r="8"></circle>
                                    <path d="m21 21-4.35-4.35"></path>
                                </svg>
                            </span>
                            <input
                                ref={searchInputRef}
                                type="search"
                                id="product-search"
                                className="form-control"
                                placeholder={__('Search by SKU, product name, or attribute...', 'b2b-sales-kit')}
                                value={localSearchTerm}
                                onChange={handleSearchChange}
                                autoComplete="off"
                                aria-label={__('Search products', 'b2b-sales-kit')}
                            />
                            
                            <div className="quick-order-search-actions grt-search-input-actions">
                                {localSearchTerm ? (
                                    <button
                                        type="button"
                                        className="quick-order-search-clear grt-filter-search-input__clear"
                                        onClick={clearSearch}
                                        aria-label={__('Clear search text', 'b2b-sales-kit')}
                                        title={__('Clear search', 'b2b-sales-kit')}
                                    >
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                            <line x1="18" y1="6" x2="6" y2="18"></line>
                                            <line x1="6" y1="6" x2="18" y2="18"></line>
                                        </svg>
                                    </button>
                                ) : (
                                    <span className="quick-order-search-shortcut grt-search-shortcut-badge" title={__('Press / to search', 'b2b-sales-kit')}>
                                        /
                                    </span>
                                )}
                            </div>
                        </div>
                    </div>
                )}

                {/* 2. Category Dropdown Selector */}
                {categories.length > 0 && (
                    <div className="quick-order-toolbar__category grt-local-search-toolbar__category">
                        <label htmlFor="quick-order-category-select" className="visually-hidden">
                            {__('Filter by category', 'b2b-sales-kit')}
                        </label>
                        <select
                            id="quick-order-category-select"
                            className="form-select quick-order-category-select grt-category-select"
                            value={category}
                            onChange={handleCategoryChange}
                            aria-label={__('Choose product category', 'b2b-sales-kit')}
                        >
                            <option value="">{__('All Categories', 'b2b-sales-kit')}</option>
                            {categories.map((cat) => (
                                <option key={cat.id || cat.slug} value={cat.slug}>
                                    {cat.name} {cat.count > 0 ? `(${cat.count})` : ''}
                                </option>
                            ))}
                        </select>
                    </div>
                )}

                {/* 3. 1-Click Segmented View Mode Switcher */}
                {hierarchicalEnabled && (
                    <div className="quick-order-toolbar__view-segmented grt-local-search-toolbar__view-segmented">
                        <div className="segmented-view-group" role="radiogroup" aria-label={__('View display mode', 'b2b-sales-kit')}>
                            <button
                                type="button"
                                className={`segmented-view-btn ${viewMode === 'flat' ? 'is-active' : ''}`}
                                onClick={() => setViewMode('flat')}
                                role="radio"
                                aria-checked={viewMode === 'flat'}
                                title={__('Flat list view', 'b2b-sales-kit')}
                            >
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2">
                                    <line x1="8" y1="6" x2="21" y2="6"></line>
                                    <line x1="8" y1="12" x2="21" y2="12"></line>
                                    <line x1="8" y1="18" x2="21" y2="18"></line>
                                    <line x1="3" y1="6" x2="3.01" y2="6"></line>
                                    <line x1="3" y1="12" x2="3.01" y2="12"></line>
                                    <line x1="3" y1="18" x2="3.01" y2="18"></line>
                                </svg>
                                <span>{__('List', 'b2b-sales-kit')}</span>
                            </button>
                            <button
                                type="button"
                                className={`segmented-view-btn ${viewMode === 'hierarchical' ? 'is-active' : ''}`}
                                onClick={() => setViewMode('hierarchical')}
                                role="radio"
                                aria-checked={viewMode === 'hierarchical'}
                                title={__('Grouped by category view', 'b2b-sales-kit')}
                            >
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2">
                                    <rect x="3" y="3" width="7" height="7"></rect>
                                    <rect x="14" y="3" width="7" height="7"></rect>
                                    <rect x="14" y="14" width="7" height="7"></rect>
                                    <rect x="3" y="14" width="7" height="7"></rect>
                                </svg>
                                <span>{__('Grouped', 'b2b-sales-kit')}</span>
                            </button>
                        </div>
                    </div>
                )}

                {/* 4. Expand / Collapse Variations Toggle */}
                <div className="quick-order-toolbar__expand-toggle grt-local-search-toolbar__expand-toggle">
                    <button
                        type="button"
                        className={`btn quick-order-expand-toggle-btn grt-expand-toggle-btn ${expandAllVariations ? 'is-active' : ''}`}
                        onClick={toggleExpandAllVariations}
                        title={expandAllVariations ? __('Collapse all variation rows', 'b2b-sales-kit') : __('Expand all variation rows', 'b2b-sales-kit')}
                        aria-pressed={expandAllVariations ? 'true' : 'false'}
                    >
                        <span className="quick-order-expand-icon" aria-hidden="true">
                            {expandAllVariations ? (
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                    <polyline points="18 15 12 9 6 15"></polyline>
                                </svg>
                            ) : (
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                    <polyline points="6 9 12 15 18 9"></polyline>
                                </svg>
                            )}
                        </span>
                        <span className="expand-toggle-text">
                            {expandAllVariations ? __('Collapse All', 'b2b-sales-kit') : __('Expand All', 'b2b-sales-kit')}
                        </span>
                    </button>
                </div>
            </div>

            {/* 5. Active Filters Tray & Reset Bar */}
            {hasActiveFilters && (
                <div className="quick-order-active-filters grt-active-filters-bar">
                    <span className="active-filters-label">{__('Active Filters:', 'b2b-sales-kit')}</span>
                    
                    <div className="active-filters-chips">
                        {category && (
                            <span className="filter-chip">
                                <span className="chip-label">{__('Category:', 'b2b-sales-kit')}</span>
                                <span className="chip-value">{categoryLabel}</span>
                                <button
                                    type="button"
                                    className="chip-remove-btn"
                                    onClick={clearCategory}
                                    aria-label={sprintf(__('Remove %s filter', 'b2b-sales-kit'), categoryLabel)}
                                >
                                    ×
                                </button>
                            </span>
                        )}

                        {searchTerm && (
                            <span className="filter-chip">
                                <span className="chip-label">{__('Search:', 'b2b-sales-kit')}</span>
                                <span className="chip-value">"{searchTerm}"</span>
                                <button
                                    type="button"
                                    className="chip-remove-btn"
                                    onClick={clearSearch}
                                    aria-label={__('Remove search filter', 'b2b-sales-kit')}
                                >
                                    ×
                                </button>
                            </span>
                        )}

                        <button
                            type="button"
                            className="clear-all-filters-btn"
                            onClick={clearAllFilters}
                        >
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
                                <line x1="18" y1="6" x2="6" y2="18"></line>
                                <line x1="6" y1="6" x2="18" y2="18"></line>
                            </svg>
                            <span>{__('Clear all', 'b2b-sales-kit')}</span>
                        </button>
                    </div>

                    <div className="active-filters-count">
                        {!isLoading && totalProducts > 0 && (
                            <span>
                                {totalProducts === 1
                                    ? __('1 match', 'b2b-sales-kit')
                                    : sprintf(__('%d matches', 'b2b-sales-kit'), totalProducts)}
                            </span>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
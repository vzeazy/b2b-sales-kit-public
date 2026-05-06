/**
 * Product Group Component
 * 
 * Displays a collapsible group of products in hierarchical view.
 * Supports different group types: category, order, custom.
 */

import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import ProductRow from './ProductRow';
import ProductCard from './ProductCard';

export default function ProductGroup({ group, showImages, showSku, showStock }) {
    const [isExpanded, setIsExpanded] = useState(!group.collapsed);

    // Group header with expand/collapse
    const renderGroupHeader = () => {
        const getGroupIcon = () => {
            switch (group.type) {
                case 'category':
                    return (
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                            <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
                            <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
                        </svg>
                    );
                case 'order':
                    return (
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14,2 14,8 20,8"></polyline>
                        </svg>
                    );
                case 'purchase_list':
                    return (
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path>
                            <rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect>
                            <path d="M9 12l2 2 4-4"></path>
                        </svg>
                    );
                default:
                    return (
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                            <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                        </svg>
                    );
            }
        };

        const getGroupSubtext = () => {
            if (group.type === 'order' && group.meta.order_date) {
                return (
                    <span className="group-subtext">
                        {new Date(group.meta.order_date).toLocaleDateString()}
                    </span>
                );
            }
            return null;
        };

        return (
            <div className="product-group-header" onClick={() => setIsExpanded(!isExpanded)}>
                <div className="group-header-content">
                    <div className="group-icon">{getGroupIcon()}</div>
                    <div className="group-info">
                        <h3 className="group-name">{group.name}</h3>
                        {getGroupSubtext()}
                    </div>
                    <div className="group-stats">
                        <span className="group-count">
                            {group.total_items} {group.total_items === 1 ? __('item', 'b2b-sales-kit') : __('items', 'b2b-sales-kit')}
                        </span>
                    </div>
                </div>
                <div className={`group-toggle ${isExpanded ? 'expanded' : 'collapsed'}`}>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                        <polyline points="6,9 12,15 18,9"></polyline>
                    </svg>
                </div>
            </div>
        );
    };

    // Product table for desktop
    const renderProductTable = () => {
        if (!isExpanded) return null;
        
        if (!group.products.length) {
            return (
                <div className="group-empty-state">
                    <p className="empty-message">
                        {group.empty_message || __('No products found in this group.', 'b2b-sales-kit')}
                    </p>
                </div>
            );
        }

        return (
            <div className="group-products-table">
                <table className="product-table">
                    <tbody>
                        {group.products.map((product) => (
                            <ProductRow key={product.id} product={product} />
                        ))}
                    </tbody>
                </table>
            </div>
        );
    };

    // Product cards for mobile
    const renderProductCards = () => {
        if (!isExpanded) return null;
        
        if (!group.products.length) {
            return (
                <div className="group-empty-state">
                    <p className="empty-message">
                        {group.empty_message || __('No products found in this group.', 'b2b-sales-kit')}
                    </p>
                </div>
            );
        }

        return (
            <div className="group-products-cards">
                {group.products.map((product) => (
                    <ProductCard key={product.id} product={product} />
                ))}
            </div>
        );
    };

    return (
        <div className={`product-group ${group.type}-group ${isExpanded ? 'expanded' : 'collapsed'}`}>
            {renderGroupHeader()}
            
            {/* Desktop Table View */}
            <div className="desktop-group-content">
                {renderProductTable()}
            </div>
            
            {/* Mobile Card View */}
            <div className="mobile-group-content">
                {renderProductCards()}
            </div>
        </div>
    );
}
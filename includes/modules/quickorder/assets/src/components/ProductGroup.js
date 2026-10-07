import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import ProductRenderer from './ProductRenderer';

function getGroupIcon(type) {
    if (type === 'category') return <span aria-hidden="true">▦</span>;
    if (type === 'order') return <span aria-hidden="true">▤</span>;
    if (type === 'purchase_list') return <span aria-hidden="true">☑</span>;
    return <span aria-hidden="true">▣</span>;
}

export default function ProductGroup({ group }) {
    const groupProducts = Array.isArray(group.products) ? group.products : [];
    const [isExpanded, setIsExpanded] = useState(!group.collapsed);
    const contentId = `b2bsk-product-group-${String(group.id).replace(/[^a-zA-Z0-9_-]/g, '-')}`;

    useEffect(() => {
        setIsExpanded(!group.collapsed);
    }, [group.id, group.collapsed]);

    return (
        <section className={`product-group ${group.type || 'custom'}-group ${isExpanded ? 'expanded' : 'collapsed'}`}>
            <button type="button" className="product-group-header" aria-expanded={isExpanded ? 'true' : 'false'} aria-controls={contentId} onClick={() => setIsExpanded((expanded) => !expanded)}>
                <span className="group-header-content">
                    <span className="group-icon">{getGroupIcon(group.type)}</span>
                    <span className="group-info">
                        <span className="group-name">{group.name}</span>
                        {group.meta?.order_date && <span className="group-subtext">{new Date(group.meta.order_date).toLocaleDateString()}</span>}
                    </span>
                    <span className="group-stats"><span className="group-count">{group.total_items || 0} {(group.total_items || 0) === 1 ? __('item', 'b2b-sales-kit') : __('items', 'b2b-sales-kit')}</span></span>
                </span>
                <span className={`group-toggle ${isExpanded ? 'expanded' : 'collapsed'}`} aria-hidden="true">⌄</span>
            </button>

            <div id={contentId} className="product-group-content-region" role="region" hidden={!isExpanded}>
                {!groupProducts.length ? (
                    <div className="group-empty-state"><p className="empty-message">{group.empty_message || __('No products found in this group.', 'b2b-sales-kit')}</p></div>
                ) : (
                    <>
                        <div className="desktop-group-content">
                            <div className="group-products-table">
                                <table className="product-table"><tbody>{groupProducts.map((product) => <ProductRenderer key={product.id} product={product} />)}</tbody></table>
                            </div>
                        </div>
                        <div className="mobile-group-content">
                            <div className="group-products-cards">{groupProducts.map((product) => <ProductRenderer key={`mobile-${product.id}`} product={product} mobile />)}</div>
                        </div>
                    </>
                )}
            </div>
        </section>
    );
}

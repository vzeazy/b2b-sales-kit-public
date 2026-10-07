/**
 * Sortable Header Component
 * 
 * Renders a clickable table header with sort indicators.
 * Handles three states: no sort, ascending, descending.
 */

import { __ } from '@wordpress/i18n';

export default function SortableHeader({ label, sortKey, currentSort, onSort, className = '' }) {
    const safeSort = currentSort || { key: null, direction: null };
    const isActive = safeSort.key === sortKey;
    const direction = isActive ? safeSort.direction : null;
    
    const handleClick = () => {
        let newDirection;
        
        if (!isActive || direction === null) {
            newDirection = 'asc';
        } else if (direction === 'asc') {
            newDirection = 'desc';
        } else {
            newDirection = null; // Clear sort
        }
        
        if (typeof onSort === 'function') {
            onSort({
                key: newDirection ? sortKey : null,
                direction: newDirection
            });
        }
    };
    
    const getSortIcon = () => {
        if (!isActive || direction === null) {
            return '↕'; // Sortable indicator
        }
        return direction === 'asc' ? '↑' : '↓';
    };
    
    const getAriaLabel = () => {
        if (!isActive || direction === null) {
            return `${label} - ${__('Click to sort ascending', 'b2b-sales-kit')}`;
        }
        if (direction === 'asc') {
            return `${label} - ${__('Sorted ascending, click to sort descending', 'b2b-sales-kit')}`;
        }
        return `${label} - ${__('Sorted descending, click to clear sort', 'b2b-sales-kit')}`;
    };
    
    return (
        <th 
            className={`sortable-header ${className} ${isActive ? 'active' : ''} ${direction || ''}`}
            onClick={handleClick}
            role="columnheader"
            tabIndex="0"
            aria-label={getAriaLabel()}
            onKeyDown={(e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    handleClick();
                }
            }}
        >
            <span className="header-content">
                <span className="header-label">{label}</span>
                <span className="sort-icon" aria-hidden="true">{getSortIcon()}</span>
            </span>
        </th>
    );
}
/**
 * Sort Utilities
 * 
 * Sorting functions for different data types in the Quick Order table.
 */

/**
 * Sort products array based on sort configuration
 * @param {Array} products - Array of product objects to sort
 * @param {Object} sortConfig - Sort configuration {key, direction}
 * @returns {Array} Sorted products array
 */
export function sortProducts(products, sortConfig) {
    if (!sortConfig.key || !sortConfig.direction || !Array.isArray(products)) {
        return products;
    }
    
    // Create a copy to avoid mutating original array
    const sortedProducts = [...products];
    
    const { key, direction } = sortConfig;
    const multiplier = direction === 'asc' ? 1 : -1;
    
    return sortedProducts.sort((a, b) => {
        switch (key) {
            case 'name':
                return compareStrings(a.name, b.name) * multiplier;
                
            case 'sku':
                return compareStrings(a.sku || '', b.sku || '') * multiplier;
                
            case 'price':
                return compareNumbers(a.price, b.price) * multiplier;
                
            case 'stock_status':
                return compareStockStatus(a.stock_status, b.stock_status) * multiplier;
                
            default:
                return 0;
        }
    });
}

/**
 * Compare strings (case-insensitive, handles empty values)
 * @param {string} a - First string
 * @param {string} b - Second string
 * @returns {number} -1, 0, or 1
 */
function compareStrings(a, b) {
    const strA = String(a || '').toLowerCase();
    const strB = String(b || '').toLowerCase();
    
    if (strA < strB) return -1;
    if (strA > strB) return 1;
    return 0;
}

/**
 * Compare numbers (handles empty/null values)
 * @param {number} a - First number
 * @param {number} b - Second number
 * @returns {number} -1, 0, or 1
 */
function compareNumbers(a, b) {
    const numA = parseFloat(a) || 0;
    const numB = parseFloat(b) || 0;
    
    return numA - numB;
}

/**
 * Compare stock status with custom order
 * Priority: in_stock > on_backorder > out_of_stock > other
 * @param {string} a - First stock status
 * @param {string} b - Second stock status
 * @returns {number} -1, 0, or 1
 */
function compareStockStatus(a, b) {
    const statusOrder = {
        'instock': 0,
        'in_stock': 0,
        'onbackorder': 1,
        'on_backorder': 1,
        'outofstock': 2,
        'out_of_stock': 2
    };
    
    const statusA = String(a || '').toLowerCase().replace(/[^a-z]/g, '');
    const statusB = String(b || '').toLowerCase().replace(/[^a-z]/g, '');
    
    const orderA = statusOrder.hasOwnProperty(statusA) ? statusOrder[statusA] : 999;
    const orderB = statusOrder.hasOwnProperty(statusB) ? statusOrder[statusB] : 999;
    
    return orderA - orderB;
}
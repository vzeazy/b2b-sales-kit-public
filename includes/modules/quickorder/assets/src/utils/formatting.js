/**
 * Shared Formatting Utilities
 * 
 * Centralizes price formatting logic used across components.
 */

/**
 * Formats a price based on WooCommerce currency settings.
 * @param {string|number} price The price to format.
 * @returns {string} The formatted price string (e.g., "$12.34").
 */
export function formatPriceString(price) {
    const currencyFormat = window.b2bsk_quick_order_data?.currency_format;
    if (currencyFormat) {
        const tempDiv = document.createElement('div');
        tempDiv.innerHTML = currencyFormat.symbol;
        const decodedSymbol = tempDiv.textContent || tempDiv.innerText || '';
        return decodedSymbol + parseFloat(price).toFixed(currencyFormat.decimals);
    }
    return '$' + parseFloat(price).toFixed(2);
}

/**
 * Formats a price for use with dangerouslySetInnerHTML.
 * @param {object} product The product object which may contain price_html.
 * @returns {{__html: string}} The formatted price object.
 */
export function formatPriceHTML(product) {
    if (product.price_html) {
        const tempDiv = document.createElement('div');
        tempDiv.innerHTML = product.price_html;
        let cleanPrice = tempDiv.textContent || tempDiv.innerText || '';
        if (product.type === 'variable' && cleanPrice.includes('–')) {
            cleanPrice = cleanPrice.replace('–', '-').replace(/\s+/g, ' ').trim();
        }
        return { __html: cleanPrice };
    }
    return { __html: formatPriceString(product.price) };
}
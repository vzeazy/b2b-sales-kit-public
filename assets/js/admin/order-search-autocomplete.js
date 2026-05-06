/**
 * WooCommerce Order Search Autocomplete
 * 
 * Enhances the WooCommerce order search box with intelligent autocomplete
 * suggestions for B2B-specific data sources.
 * 
 * @package B2BSalesKit
 * @subpackage Assets\JS\Admin
 * @since 1.0.0
 */

(function($) {
    'use strict';

    /**
     * Order Search Autocomplete Class
     */
    class OrderSearchAutocomplete {
        
        /**
         * Constructor
         */
        constructor() {
            this.searchInput = null;
            this.searchTimeout = null;
            this.requestController = null;
            this.cache = new Map();
            this.isInitialized = false;
            this.settings = {};
            
            this.init();
        }
        
        /**
         * Initialize the autocomplete functionality
         */
        init() {
            // Wait for DOM ready and find search input
            $(document).ready(() => {
                this.settings = window.b2bskOrderSearch?.settings || {
                    maxSuggestions: 10,
                    minLength: 2,
                    delay: 300
                };
                
                this.findSearchInput();
                if (this.searchInput) {
                    this.setupAutocomplete();
                    this.isInitialized = true;
                }
            });
        }
        
        /**
         * Find the WooCommerce order search input
         */
        findSearchInput() {
            // Priority: Admin bar search input
            const adminBarInput = $('#b2bsk-admin-bar-search-input');
            if (adminBarInput.length) {
                this.searchInput = adminBarInput;
                return;
            }

            // Fallback: WooCommerce order search input
            const selectors = [
                '#post-search-input',                                // Classic orders
                '.wp-list-table .search-box input[type="search"]',   // HPOS
                'input[name="s"]'                                    // Generic fallback
            ];
            
            for (const selector of selectors) {
                const input = $(selector);
                
                // Ensure we're on the orders page by checking for nearby order-related elements
                if (input.length && this.isOrdersPage(input)) {
                    this.searchInput = input;
                    break;
                }
            }
            
            if (!this.searchInput) {
            }
        }
        
        /**
         * Check if the input is on an orders page
         * 
         * @param {jQuery} input - The input element
         * @returns {boolean}
         */
        isOrdersPage(input) {
            // Check for order-specific page indicators
            const pageIndicators = [
                '.wp-list-table.orders',
                '.wp-list-table.posts[data-wp-lists*="shop_order"]',
                '.woocommerce-orders-table',
                'body.post-type-shop_order',
                'body[class*="woocommerce_page_wc-orders"]'
            ];
            
            return pageIndicators.some(indicator => 
                $(indicator).length > 0 || input.closest('.wp-list-table').length > 0
            );
        }
        
        /**
         * Setup jQuery UI Autocomplete
         */
        setupAutocomplete() {
            if (!this.searchInput) return;
            
            this.searchInput.autocomplete({
                source: (request, response) => {
                    this.handleSearch(request.term, response);
                },
                minLength: this.settings.minLength,
                delay: this.settings.delay,
                select: (event, ui) => {
                    
                    // Handle different actions based on suggestion type
                    if (ui.item.action === 'navigate' && ui.item.order_id) {
                        // Direct navigation to order edit page
                        const editUrl = this.buildOrderEditUrl(ui.item.order_id);
                        
                        // Check for Ctrl/Cmd key to open in new tab
                        if (event.ctrlKey || event.metaKey) {
                            window.open(editUrl, '_blank');
                        } else {
                            window.location.href = editUrl;
                        }
                    } else {
                        // Check if we're in admin bar context
                        if (this.searchInput.attr('id') === 'b2bsk-admin-bar-search-input') {
                            // Admin bar context: navigate to orders page with search
                            const ordersUrl = this.buildOrdersSearchUrl(ui.item.value);
                            
                            // Check for Ctrl/Cmd key to open in new tab
                            if (event.ctrlKey || event.metaKey) {
                                window.open(ordersUrl, '_blank');
                            } else {
                                window.location.href = ordersUrl;
                            }
                        } else {
                            // Default search behavior for order page context
                            this.searchInput.val(ui.item.value);
                            const searchForm = this.searchInput.closest('form');
                            if (searchForm.length) {
                                searchForm.submit();
                            } else {
                                // Fallback: trigger Enter key press
                                const enterEvent = $.Event('keypress');
                                enterEvent.which = 13;
                                enterEvent.keyCode = 13;
                                this.searchInput.trigger(enterEvent);
                            }
                        }
                    }
                    
                    return false;
                },
                focus: (event, ui) => {
                    // Prevent input value change on focus
                    return false;
                },
                open: () => {
                    // Add custom class for styling
                    $('.ui-autocomplete').addClass('b2bsk-order-search-suggestions');
                },
                close: () => {
                }
            });
            
            // Customize the rendering of autocomplete items
            this.searchInput.autocomplete('instance')._renderItem = (ul, item) => {
                return $('<li>')
                    .addClass('b2bsk-search-item')
                    .append(`
                        <div class="b2bsk-search-item-content">
                            <span class="b2bsk-search-value">${item.label}</span>
                            <span class="b2bsk-search-type" data-type="${this.escapeHtml(item.type)}">${item.type}</span>
                        </div>
                    `)
                    .appendTo(ul);
            };
            
            // Handle keyboard events
            this.searchInput.on('keydown', (event) => {
                // Clear cache on Escape key
                if (event.key === 'Escape') {
                    this.clearCache();
                }
                
                // Handle Enter key when autocomplete is open
                if (event.keyCode === 13 || event.which === 13) {
                    // Check if autocomplete menu is open and has a selected item
                    const menu = this.searchInput.autocomplete('widget');
                    if (menu.is(':visible')) {
                        const activeItem = menu.find('.ui-state-focus');
                        if (activeItem.length > 0) {
                            // Let autocomplete handle the selection
                            return;
                        }
                    }
                    
                    // If no autocomplete selection, submit the form
                    const searchForm = this.searchInput.closest('form');
                    if (searchForm.length) {
                        event.preventDefault();
                        searchForm.submit();
                    }
                }
            });
            
        }
        
        /**
         * Handle search input and trigger autocomplete
         * 
         * @param {string} term - Search term
         * @param {Function} responseCallback - Callback to provide results
         */
        handleSearch(term, responseCallback) {
            // Clear previous timeout
            if (this.searchTimeout) {
                clearTimeout(this.searchTimeout);
            }
            
            // Cancel previous request
            if (this.requestController) {
                this.requestController.abort();
            }
            
            // Check cache first
            if (this.cache.has(term)) {
                responseCallback(this.cache.get(term));
                return;
            }
            
            // Debounced search
            this.searchTimeout = setTimeout(() => {
                this.performSearch(term, responseCallback);
            }, this.settings.delay);
        }
        
        /**
         * Perform AJAX search request
         * 
         * @param {string} term - Search term
         * @param {Function} responseCallback - Callback to provide results
         */
        performSearch(term, responseCallback) {
            if (!window.b2bskOrderSearch) {
                responseCallback([]);
                return;
            }
            
            
            // Use native fetch API with AbortController for better control
            this.requestController = new AbortController();
            
            const formData = new FormData();
            formData.append('action', 'b2bsk_order_search_autocomplete');
            formData.append('search_term', term);
            formData.append('security', window.b2bskOrderSearch.nonce);
            
            fetch(window.b2bskOrderSearch.ajaxUrl, {
                method: 'POST',
                body: formData,
                signal: this.requestController.signal
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && Array.isArray(data.data)) {
                    // Cache successful results (limit cache size)
                    if (this.cache.size >= 50) {
                        // Remove oldest entries
                        const firstKey = this.cache.keys().next().value;
                        this.cache.delete(firstKey);
                    }
                    
                    this.cache.set(term, data.data);
                    responseCallback(data.data);
                } else {
                    responseCallback([]);
                }
            })
            .catch(error => {
                if (error.name !== 'AbortError') {
                }
                responseCallback([]);
            })
            .finally(() => {
                this.requestController = null;
            });
        }
        
        /**
         * Build URL for order edit page
         * 
         * @param {number} orderId - Order ID
         * @returns {string} Edit URL
         */
        buildOrderEditUrl(orderId) {
            // WordPress admin edit URL for shop_order post type
            const adminUrl = window.location.origin + window.location.pathname.replace(/\/[^\/]*$/, '');
            return `${adminUrl}/post.php?post=${orderId}&action=edit`;
        }
        
        /**
         * Build URL for orders page with search term
         * 
         * @param {string} searchTerm - Search term
         * @returns {string} Orders search URL
         */
        buildOrdersSearchUrl(searchTerm) {
            // Get WordPress admin URL
            const adminUrl = window.location.origin + window.location.pathname.replace(/\/[^\/]*$/, '');
            
            // Build URL for WooCommerce orders page with search
            // Support both classic and HPOS orders pages
            const encodedTerm = encodeURIComponent(searchTerm);
            
            // Try HPOS first (WooCommerce >= 7.1)
            if (window.location.href.includes('wc-orders') || document.body.classList.contains('woocommerce_page_wc-orders')) {
                return `${adminUrl}/admin.php?page=wc-orders&s=${encodedTerm}`;
            }
            
            // Fallback to classic orders page
            return `${adminUrl}/edit.php?post_type=shop_order&s=${encodedTerm}`;
        }
        
        /**
         * Clear the search cache
         */
        clearCache() {
            this.cache.clear();
        }
        
        /**
         * Escape HTML to prevent XSS
         * 
         * @param {string} text - Text to escape
         * @returns {string} Escaped text
         */
        escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        
        /**
         * Get initialization status
         * 
         * @returns {boolean}
         */
        isReady() {
            return this.isInitialized;
        }
        
        /**
         * Destroy the autocomplete functionality
         */
        destroy() {
            if (this.searchInput && this.searchInput.hasClass('ui-autocomplete-input')) {
                this.searchInput.autocomplete('destroy');
            }
            
            if (this.searchTimeout) {
                clearTimeout(this.searchTimeout);
            }
            
            if (this.requestController) {
                this.requestController.abort();
            }
            
            this.clearCache();
            this.isInitialized = false;
        }
    }
    
    /**
     * Initialize when DOM is ready
     */
    let autocompleteInstance = null;
    
    $(document).ready(function() {
        // Initialize the autocomplete
        autocompleteInstance = new OrderSearchAutocomplete();
        
        // Make instance available globally for debugging
        if (window.b2bskOrderSearch?.debug) {
            window.b2bskOrderSearchInstance = autocompleteInstance;
        }
    });
    
    /**
     * Handle page navigation in admin (for AJAX-loaded content)
     */
    $(document).on('click', '.tablenav-pages a, .manage-column.sortable a, .manage-column.sorted a', function() {
        // Small delay to allow new content to load
        setTimeout(() => {
            if (autocompleteInstance && !autocompleteInstance.isReady()) {
                autocompleteInstance.init();
            }
        }, 100);
    });
    
    /**
     * Clean up on page unload
     */
    $(window).on('beforeunload', function() {
        if (autocompleteInstance) {
            autocompleteInstance.destroy();
        }
    });
    
})(jQuery);
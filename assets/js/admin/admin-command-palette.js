/**
 * Admin Command Palette
 * 
 * Global command palette interface that aggregates search results from
 * other enabled B2B Sales Kit tweaks for fast admin navigation.
 * 
 * @package B2BSalesKit
 * @since 1.0.0
 */

(function($) {
    'use strict';

    // Ensure b2bskCommandPalette is available
    if (typeof b2bskCommandPalette === 'undefined') {
        console.error('B2B Sales Kit: Command palette configuration not loaded');
        return;
    }

    const CommandPalette = {
        
        isOpen: false,
        searchTimeout: null,
        currentRequest: null,
        cooldownUntil: 0,
        selectedIndex: 0,
        results: [],
        
        /**
         * Initialize the command palette
         */
        init: function() {
            console.log('B2B Sales Kit: Initializing command palette');
            this.createModal();
            this.bindKeyboardShortcut();
            this.bindEvents();
            this.bindAdminBarTrigger();
            console.log('B2B Sales Kit: Command palette initialized, isOpen:', this.isOpen);
        },

        /**
         * Create the modal HTML structure
         */
        createModal: function() {
            console.log('B2B Sales Kit: Creating modal');
            const modalHtml = `
                <div id="b2bsk-command-palette-modal" class="b2bsk-command-palette-modal" style="display: none;">
                    <div class="b2bsk-command-palette-backdrop"></div>
                    <div class="b2bsk-command-palette-container">
                        <div class="b2bsk-command-palette-header">
                            <input type="text" 
                                   id="b2bsk-command-palette-input" 
                                   class="b2bsk-command-palette-input" 
                                   placeholder="${b2bskCommandPalette.strings.searchPlaceholder}"
                                   autocomplete="off"
                                   spellcheck="false" />
                            <div class="b2bsk-command-palette-loading" style="display: none;">
                                <div class="b2bsk-custom-spinner"></div>
                            </div>
                        </div>
                        <div class="b2bsk-command-palette-results" id="b2bsk-command-palette-results">
                            <div class="b2bsk-command-palette-empty">
                                <div class="b2bsk-command-palette-empty-icon">
                                    <span class="dashicons dashicons-search"></span>
                                </div>
                                <p>${b2bskCommandPalette.strings.searchPlaceholder}</p>
                            </div>
                        </div>
                        <div class="b2bsk-command-palette-footer">
                            <div class="b2bsk-command-palette-shortcuts">
                                <span class="b2bsk-shortcut-key">↑↓</span> Navigate
                                <span class="b2bsk-shortcut-key">↵</span> Select
                                <span class="b2bsk-shortcut-key">Esc</span> Close
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            $('body').append(modalHtml);
            
            // Ensure spinner is hidden initially
            $('.b2bsk-command-palette-loading').hide();
            
            console.log('B2B Sales Kit: Modal created, display style:', $('#b2bsk-command-palette-modal').css('display'));
        },

        /**
         * Bind global keyboard shortcut
         */
        bindKeyboardShortcut: function() {
            const shortcut = b2bskCommandPalette.keyboardShortcut.toLowerCase();
            const keys = shortcut.split('+');
            
            $(document).on('keydown', (e) => {
                // Don't trigger if user is typing in an input field (except our palette)
                if ($(e.target).is('input, textarea, select, [contenteditable]') && 
                    e.target.id !== 'b2bsk-command-palette-input') {
                    return;
                }
                
                // Get the main key (last part of shortcut)
                const mainKey = keys[keys.length - 1];
                
                // Check if this is the right key
                const isRightKey = e.key.toLowerCase() === mainKey || 
                                  e.code.toLowerCase() === 'key' + mainKey.toLowerCase();
                
                if (!isRightKey) {
                    return;
                }
                
                // Check exact modifier requirements
                const needsCtrl = keys.includes('ctrl');
                const needsAlt = keys.includes('alt');
                const needsShift = keys.includes('shift');
                const needsMeta = keys.includes('meta');
                
                // Must match exactly - no extra modifiers allowed
                if (e.ctrlKey !== needsCtrl ||
                    e.altKey !== needsAlt ||
                    e.shiftKey !== needsShift ||
                    e.metaKey !== needsMeta) {
                    return;
                }
                
                // All conditions met - trigger command palette
                e.preventDefault();
                e.stopPropagation();
                this.toggle();
            });
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Close on backdrop click
            $(document).on('click', '.b2bsk-command-palette-backdrop', () => {
                this.close();
            });
            
            // Close on escape key
            $(document).on('keydown', '#b2bsk-command-palette-input', (e) => {
                if (e.key === 'Escape') {
                    this.close();
                } else if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    this.navigateDown();
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    this.navigateUp();
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    this.selectCurrent();
                }
            });
            
            // Handle input changes for search
            $(document).on('input', '#b2bsk-command-palette-input', (e) => {
                this.handleSearch(e.target.value.trim());
            });
            
            // Handle result clicks
            $(document).on('click', '.b2bsk-command-palette-result-item', (e) => {
                const index = $(e.currentTarget).data('index');
                this.selectResult(index);
            });
            
            // Handle result hover for keyboard/mouse coordination
            $(document).on('mouseenter', '.b2bsk-command-palette-result-item', (e) => {
                this.selectedIndex = $(e.currentTarget).data('index');
                this.updateSelection();
            });
        },

        /**
         * Bind admin bar trigger
         */
        bindAdminBarTrigger: function() {
            $(document).on('click', '.b2bsk-command-palette-trigger', (e) => {
                e.preventDefault();
                this.open();
            });
        },

        /**
         * Toggle command palette visibility
         */
        toggle: function() {
            if (this.isOpen) {
                this.close();
            } else {
                this.open();
            }
        },

        /**
         * Open command palette
         */
        open: function() {
            console.log('B2B Sales Kit: Opening command palette, current isOpen:', this.isOpen);
            if (this.isOpen) return;
            
            const modal = $('#b2bsk-command-palette-modal');
            const input = $('#b2bsk-command-palette-input');
            
            modal.addClass('b2bsk-command-palette-open');
            this.isOpen = true;
            
            // Focus input after modal is visible
            setTimeout(() => {
                input.focus().select();
            }, 100);
            
            // Add body class to prevent scrolling
            $('body').addClass('b2bsk-command-palette-open');
            
            // Reset state and ensure spinner is hidden initially
            this.selectedIndex = 0;
            this.results = [];
            this.hideLoading(); // Ensure spinner starts hidden
            this.showEmptyState();
            console.log('B2B Sales Kit: Command palette opened');
        },

        /**
         * Close command palette
         */
        close: function() {
            console.log('B2B Sales Kit: Closing command palette, current isOpen:', this.isOpen);
            if (!this.isOpen) return;
            
            const modal = $('#b2bsk-command-palette-modal');
            const input = $('#b2bsk-command-palette-input');
            
            modal.removeClass('b2bsk-command-palette-open');
            this.isOpen = false;
            
            // Clear input
            input.val('');
            
            // Remove body class
            $('body').removeClass('b2bsk-command-palette-open');
            
            // Cancel any pending requests
            if (this.currentRequest && this.currentRequest.readyState !== 4) {
                this.currentRequest.abort();
            }
            
            if (this.searchTimeout) {
                clearTimeout(this.searchTimeout);
            }
            
            this.hideLoading();
            console.log('B2B Sales Kit: Command palette closed');
        },

        /**
         * Handle search input
         */
        handleSearch: function(query) {
            // Clear existing timeout
            if (this.searchTimeout) {
                clearTimeout(this.searchTimeout);
            }

            // Respect server-imposed cooldown if rate limited
            const now = Date.now();
            if (this.cooldownUntil && now < this.cooldownUntil) {
                const secondsLeft = Math.ceil((this.cooldownUntil - now) / 1000);
                this.showRateLimited(secondsLeft);
                return;
            }
            
            // Show empty state for short queries
            if (query.length < 2) {
                this.showEmptyState();
                return;
            }
            
            // Debounce search
            this.searchTimeout = setTimeout(() => {
                this.performSearch(query);
            }, parseInt(b2bskCommandPalette.searchDelay));
        },

        /**
         * Perform search across all data sources
         */
        performSearch: function(query) {
            // Cancel previous request
            if (this.currentRequest && this.currentRequest.readyState !== 4) {
                this.currentRequest.abort();
            }
            
            this.showLoading();
            
            // Make AJAX request to command palette endpoint
            this.currentRequest = $.ajax({
                url: b2bskCommandPalette.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'b2bsk_command_palette_search',
                    search_term: query,
                    security: b2bskCommandPalette.nonce
                },
                success: (response) => {
                    this.hideLoading();
                    
                    if (response.success && response.data) {
                        this.displayResults(response.data, query);
                    } else {
                        // Handle structured server errors (e.g., rate limiting)
                        if (response.data && response.data.code === 'rate_limited') {
                            const retry = parseInt(response.data.retry_after || 5, 10);
                            this.cooldownUntil = Date.now() + (retry * 1000);
                            this.showRateLimited(retry);
                        } else if (response.data && (response.data.message || typeof response.data === 'string')) {
                            const msg = response.data.message || response.data;
                            this.showServerMessage(msg);
                        } else {
                            this.showNoResults();
                        }
                    }
                },
                error: (xhr, status, error) => {
                    this.hideLoading();
                    
                    if (status !== 'abort') {
                        console.error('B2B Sales Kit Command Palette: Search error', error);
                        this.showError();
                    }
                }
            });
        },

        /**
         * Display search results
         */
        displayResults: function(data, query) {
            // Ensure loading spinner is hidden when displaying results
            this.hideLoading();
            
            this.results = [];
            let html = '';
            let resultIndex = 0;
            
            if (b2bskCommandPalette.settings.groupResults === 'yes' && typeof data === 'object' && !Array.isArray(data)) {
                // Handle grouped results
                for (const [sourceKey, sourceData] of Object.entries(data)) {
                    if (sourceData.results && sourceData.results.length > 0) {
                        html += `<div class="b2bsk-command-palette-group">`;
                        html += `<div class="b2bsk-command-palette-group-header">${sourceData.source_name}</div>`;
                        
                        sourceData.results.forEach((result) => {
                            html += this.renderResultItem(result, resultIndex);
                            this.results.push(result);
                            resultIndex++;
                        });
                        
                        html += `</div>`;
                    }
                }
            } else {
                // Handle flat results array
                const results = Array.isArray(data) ? data : [];
                results.forEach((result) => {
                    html += this.renderResultItem(result, resultIndex);
                    this.results.push(result);
                    resultIndex++;
                });
            }
            
            if (html === '') {
                this.showNoResults();
                return;
            }
            
            $('#b2bsk-command-palette-results').html(html);
            
            // Reset selection to first result
            this.selectedIndex = 0;
            this.updateSelection();
        },

        /**
         * Render individual result item
         */
        renderResultItem: function(result, index) {
            const showCategories = b2bskCommandPalette.settings.showCategories === 'yes';
            const typeClass = result.type ? `b2bsk-search-type-${result.type.toLowerCase().replace(/[^a-z0-9]/g, '-')}` : '';
            
            return `
                <div class="b2bsk-command-palette-result-item ${typeClass}" data-index="${index}">
                    <div class="b2bsk-command-palette-result-content">
                        <div class="b2bsk-command-palette-result-title">${result.label}</div>
                        ${showCategories && result.type ? `<div class="b2bsk-command-palette-result-type" data-type="${result.type}">${result.type}</div>` : ''}
                    </div>
                    <div class="b2bsk-command-palette-result-action">
                        ${result.action === 'navigate' ? '<span class="dashicons dashicons-arrow-right-alt2"></span>' : '<span class="dashicons dashicons-search"></span>'}
                    </div>
                </div>
            `;
        },

        /**
         * Show empty state
         */
        showEmptyState: function() {
            this.hideLoading();
            $('#b2bsk-command-palette-results').html(`
                <div class="b2bsk-command-palette-empty">
                    <div class="b2bsk-command-palette-empty-icon">
                        <span class="dashicons dashicons-search"></span>
                    </div>
                    <p>${b2bskCommandPalette.strings.searchPlaceholder}</p>
                </div>
            `);
        },

        /**
         * Show no results state
         */
        showNoResults: function() {
            this.hideLoading();
            $('#b2bsk-command-palette-results').html(`
                <div class="b2bsk-command-palette-empty">
                    <div class="b2bsk-command-palette-empty-icon">
                        <span class="dashicons dashicons-dismiss"></span>
                    </div>
                    <p>${b2bskCommandPalette.strings.noResults}</p>
                </div>
            `);
        },

        /**
         * Show error state
         */
        showError: function() {
            this.hideLoading();
            $('#b2bsk-command-palette-results').html(`
                <div class="b2bsk-command-palette-empty">
                    <div class="b2bsk-command-palette-empty-icon">
                        <span class="dashicons dashicons-warning"></span>
                    </div>
                    <p>Search error. Please try again.</p>
                </div>
            `);
        },

        /**
         * Show rate limited message and cooldown hint
         */
        showRateLimited: function(seconds) {
            this.hideLoading();
            const s = Math.max(1, parseInt(seconds || 5, 10));
            $('#b2bsk-command-palette-results').html(`
                <div class="b2bsk-command-palette-empty">
                    <div class="b2bsk-command-palette-empty-icon">
                        <span class="dashicons dashicons-clock"></span>
                    </div>
                    <p>Rate limit reached. Try again in ${s}s.</p>
                </div>
            `);
        },

        /**
         * Show a server-provided message
         */
        showServerMessage: function(message) {
            this.hideLoading();
            const msg = (message || '').toString();
            $('#b2bsk-command-palette-results').html(`
                <div class="b2bsk-command-palette-empty">
                    <div class="b2bsk-command-palette-empty-icon">
                        <span class="dashicons dashicons-info"></span>
                    </div>
                    <p>${msg}</p>
                </div>
            `);
        },

        /**
         * Show loading indicator
         */
        showLoading: function() {
            console.log('B2B Sales Kit: Showing loading spinner');
            $('.b2bsk-command-palette-loading').css('display', 'flex').show();
        },

        /**
         * Hide loading indicator
         */
        hideLoading: function() {
            console.log('B2B Sales Kit: Hiding loading spinner');
            $('.b2bsk-command-palette-loading').hide();
        },

        /**
         * Navigate down in results
         */
        navigateDown: function() {
            if (this.results.length === 0) return;
            
            this.selectedIndex = Math.min(this.selectedIndex + 1, this.results.length - 1);
            this.updateSelection();
        },

        /**
         * Navigate up in results
         */
        navigateUp: function() {
            if (this.results.length === 0) return;
            
            this.selectedIndex = Math.max(this.selectedIndex - 1, 0);
            this.updateSelection();
        },

        /**
         * Update visual selection
         */
        updateSelection: function() {
            $('.b2bsk-command-palette-result-item').removeClass('selected');
            $(`.b2bsk-command-palette-result-item[data-index="${this.selectedIndex}"]`).addClass('selected');
            
            // Scroll selected item into view
            const selectedItem = $(`.b2bsk-command-palette-result-item[data-index="${this.selectedIndex}"]`);
            if (selectedItem.length) {
                const container = $('#b2bsk-command-palette-results');
                const itemTop = selectedItem.position().top;
                const itemHeight = selectedItem.outerHeight();
                const containerHeight = container.height();
                const scrollTop = container.scrollTop();
                
                if (itemTop < 0) {
                    container.scrollTop(scrollTop + itemTop - 10);
                } else if (itemTop + itemHeight > containerHeight) {
                    container.scrollTop(scrollTop + itemTop + itemHeight - containerHeight + 10);
                }
            }
        },

        /**
         * Select current highlighted result
         */
        selectCurrent: function() {
            if (this.results.length === 0) return;
            this.selectResult(this.selectedIndex);
        },

        /**
         * Select specific result by index
         */
        selectResult: function(index) {
            if (!this.results[index]) return;
            
            const result = this.results[index];
            
            // Close palette first
            this.close();
            
            // Handle result action
            if (result.action === 'navigate') {
                if (result.url) {
                    // Navigate to custom URL (e.g., customer management page)
                    window.location.href = result.url;
                } else if (result.order_id) {
                    // Navigate to order edit page
                    window.location.href = `post.php?post=${result.order_id}&action=edit`;
                } else if (result.product_id) {
                    // Navigate to product edit page
                    window.location.href = `post.php?post=${result.product_id}&action=edit`;
                }
            } else if (result.action === 'search') {
                // Perform search on appropriate page
                if (result.source === 'orders') {
                    window.location.href = `edit.php?post_type=shop_order&s=${encodeURIComponent(result.value)}`;
                } else if (result.source === 'products') {
                    window.location.href = `edit.php?post_type=product&s=${encodeURIComponent(result.value)}`;
                }
            }
        }
    };

    // Initialize when DOM is ready
    $(document).ready(function() {
        // Only initialize if we have data sources available
        if (Object.keys(b2bskCommandPalette.dataSources).length > 0) {
            CommandPalette.init();
        } else {
            console.info('B2B Sales Kit: Command palette not initialized - no data sources available');
        }
    });

    // Expose to global scope for debugging
    window.B2BSK_CommandPalette = CommandPalette;

})(jQuery);

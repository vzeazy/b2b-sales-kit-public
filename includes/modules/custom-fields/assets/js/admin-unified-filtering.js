(function($) {
    'use strict';

    /**
     * Unified filtering system for both All Fields and Field Groups tabs
     */
    class UnifiedFieldFilter {
        constructor() {
            this.currentTab = this.determineCurrentTab();
            this.searchInput = null;
            this.filterSelects = null;
            this.currentFilters = this.getInitialFilters();
            this.debounceTimer = null;
            this.currentRequest = null;
            
            this.init();
        }

        /**
         * Initialize the filter system
         */
        init() {
            this.bindElements();
            this.bindEvents();
            this.restoreFilterState();
            
            // AJAX confirmed working - test removed
        }

        /**
         * Determine current tab from URL
         */
        determineCurrentTab() {
            const urlParams = new URLSearchParams(window.location.search);
            const tab = urlParams.get('tab');
            
            if (tab === 'groups') return 'groups';
            if (tab === 'organize') return 'organize';
            if (tab === 'all' || !tab) return 'all';
            return 'all'; // Default fallback
        }

        /**
         * Get initial filter values from URL and form elements
         */
        getInitialFilters() {
            const urlParams = new URLSearchParams(window.location.search);
            
            // Get sticky context from localStorage if not in URL
            const urlContext = urlParams.get('context');
            const stickyContext = this.getContextFromStorage();
            const defaultContext = urlContext || stickyContext || 'registration';
            
            return {
                search: urlParams.get('s') || '',
                context: defaultContext,
                field_type: urlParams.get('field_type') || 'all',
                required: urlParams.get('required') || 'all',
                status: urlParams.get('status') || 'all',
                group: urlParams.get('group') || 'all',
                view_mode: urlParams.get('mode') || 'flat'
            };
        }

        /**
         * Get context from dropdown (replaces old tab navigation)
         */
        getContextFromTab() {
            const contextFilter = $('#context-filter');
            if (contextFilter.length > 0) {
                return contextFilter.val() || 'all';
            }
            return 'all';
        }

        /**
         * Bind DOM elements
         */
        bindElements() {
            // Search input (different IDs for different tabs)
            if (this.currentTab === 'groups') {
                this.searchInput = $('#b2bsk-group-field-search');
                // Fallback selectors
                if (this.searchInput.length === 0) {
                    this.searchInput = $('input[name="s"]');
                }
            } else {
                this.searchInput = $('#b2bsk-field-search');
                if (this.searchInput.length === 0) {
                    this.searchInput = $('input[name="s"]');
                }
            }

            // Filter selects (different IDs for different tabs)
            if (this.currentTab === 'groups') {
                this.filterSelects = $('#context-filter, #group-type-filter, #group-required-filter, #group-status-filter');
                // Fallback to name-based selectors
                if (this.filterSelects.length === 0) {
                    this.filterSelects = $('select[name="context"], select[name="field_type"], select[name="required"], select[name="status"]');
                }
            } else {
                this.filterSelects = $('#context-filter, #group-filter, #type-filter, #status-filter, #required-filter');
                if (this.filterSelects.length === 0) {
                    this.filterSelects = $('select[name="context"], select[name="field_group"], select[name="field_type"], select[name="status"], select[name="required"]');
                }
            }

            this.filterSelects.each(function(index) {
            });

        }

        /**
         * Bind event handlers
         */
        bindEvents() {
            // Search input with debouncing
            if (this.searchInput.length > 0) {
                this.searchInput.on('input', (e) => {
                    const query = $(e.target).val().trim();
                    this.debouncedSearch(query);
                });

                // Prevent 'change' event on search input from triggering an unwanted AJAX refresh.
                // The 'input' event is used for client-side filtering.
                this.searchInput.on('change', (e) => {
                    e.stopPropagation();
                });

                // Handle Enter key for immediate search
                this.searchInput.on('keypress', (e) => {
                    if (e.which === 13) {
                        e.preventDefault();
                        this.clearDebounce();
                        this.handleSearchChange($(e.target).val().trim());
                    }
                });
            }

            // Filter dropdowns
            this.filterSelects.on('change', (e) => {
                const $select = $(e.target);
                const filterName = $select.attr('name') || $select.attr('id').replace('-filter', '').replace('group-', '');
                const value = $select.val();
                this.handleFilterChange(filterName, value);
            });

            // Context tabs - NEW: Handle tab-style context filters
            $(document).on('click', '.b2bsk-context-tab', (e) => {
                e.preventDefault();
                const $tab = $(e.currentTarget);
                const context = $tab.data('context');
                
                
                // Update tab states
                $('.b2bsk-context-tab').removeClass('active').attr('aria-selected', 'false');
                $tab.addClass('active').attr('aria-selected', 'true');
                
                // Update hidden input
                $('#context-filter').val(context);
                
                // Save context to localStorage for persistence
                this.saveContextToStorage(context);
                
                // Handle the filter change
                this.handleFilterChange('context', context);
            });

            // Clear filters button
            $(document).on('click', '.b2bsk-clear-filters', (e) => {
                e.preventDefault();
                this.clearAllFilters();
            });

            // Ensure "Add New Field" buttons work properly - prevent other handlers from interfering
            $(document).on('click', '.button-primary[href*="post-new.php?post_type=b2bsk_custom_field"]', (e) => {
                // Don't prevent default - let the link work normally
                // Stop propagation to prevent other handlers from interfering
                e.stopPropagation();
            });
        }

        /**
         * Debounced search to avoid excessive requests
         */
        debouncedSearch(query) {
            this.clearDebounce();
            this.debounceTimer = setTimeout(() => {
                this.handleSearchChange(query);
            }, 300);
        }

        /**
         * Clear debounce timer
         */
        clearDebounce() {
            if (this.debounceTimer) {
                clearTimeout(this.debounceTimer);
                this.debounceTimer = null;
            }
        }

        /**
         * Handle search input change
         */
        handleSearchChange(query) {
            this.currentFilters.search = query;
            
            // Use client-side search for better performance instead of AJAX
            this.performClientSideSearch(query);
            
            // Update URL without making AJAX request
            this.updateURLOnly();
        }

        /**
         * Perform client-side search to filter visible table rows
         */
        performClientSideSearch(query) {
            const searchTerm = query.toLowerCase().trim();
            const $table = $('.wp-list-table tbody tr');
            
            
            if (searchTerm === '') {
                // Show all rows if search is empty
                $table.show();
                this.updateSearchResults($table.length, $table.length);
                return;
            }
            
            let visibleCount = 0;
            
            $table.each(function() {
                const $row = $(this);
                
                // Skip group header rows and divider rows
                if ($row.hasClass('field-group-row') || 
                    $row.hasClass('ungrouped-row') || 
                    $row.hasClass('fields-container-row')) {
                    return;
                }
                
                // Get searchable text from the row
                const titleText = $row.find('.column-title').text().toLowerCase();
                const labelText = $row.find('.b2bsk-field-label').text().toLowerCase(); 
                const typeText = $row.find('.column-field_type').text().toLowerCase();
                const groupText = $row.find('.column-group').text().toLowerCase();
                
                const searchableText = `${titleText} ${labelText} ${typeText} ${groupText}`;
                
                if (searchableText.includes(searchTerm)) {
                    $row.show();
                    visibleCount++;
                } else {
                    $row.hide();
                }
            });
            
            this.updateSearchResults(visibleCount, $table.length);
        }
        
        /**
         * Update search results counter/message
         */
        updateSearchResults(visibleCount, totalCount) {
            // Remove existing result info
            $('.b2bsk-search-results').remove();
            
            // Add result info in a better location - after the search filters container
            const $searchContainer = $('.b2bsk-search-filters, .b2bsk-search-row').first();
            if ($searchContainer.length && visibleCount < totalCount) {
                const message = visibleCount === 0 
                    ? `No fields found matching your search`
                    : `Showing ${visibleCount} of ${totalCount} fields`;
                    
                const $resultDiv = $('<div class="b2bsk-search-results"></div>').html(message);
                $searchContainer.after($resultDiv);
            }
        }

        /**
         * Handle filter dropdown change
         */
        handleFilterChange(filterName, value) {
            
            // Map form field names to filter keys
            const filterMap = {
                'context': 'context',
                'field_group': 'group',
                'group': 'group',
                'field_type': 'field_type',
                'type': 'field_type',
                'status': 'status',
                'required': 'required'
            };

            const filterKey = filterMap[filterName] || filterName;
            this.currentFilters[filterKey] = value;
            
            // Update "Add New Field" buttons when context changes
            if (filterKey === 'context') {
                this.updateAddNewFieldButtons(value);
            }
            
            this.performFilteredRequest();
        }

        /**
         * Handle context change - now unified with other filters via dropdown
         */
        handleContextChange(context) {
            this.currentFilters.context = context;
            this.updateAddNewFieldButtons(context);
            this.performFilteredRequest();
        }
        
        /**
         * Update "Add New Field" button URLs with current context
         */
        updateAddNewFieldButtons(context) {
            const baseUrl = '/wp-admin/post-new.php?post_type=b2bsk_custom_field&context=';
            const newUrl = baseUrl + context;
            
            // Update all "Add New Field" buttons
            $('a.button[href*="post-new.php?post_type=b2bsk_custom_field"]').each(function() {
                $(this).attr('href', newUrl);
            });
        }

        /**
         * Clear all filters and reset to defaults
         */
        clearAllFilters() {
            this.currentFilters = {
                search: '',
                context: 'registration', // Default to "registration" context
                field_type: 'all',
                required: 'all',
                status: 'all',
                group: 'all',
                view_mode: 'flat'
            };

            this.updateFormElements();
            
            // Clear client-side search results
            $('.b2bsk-search-results').remove();
            $('.wp-list-table tbody tr').show();
            
            this.performFilteredRequest();
        }

        /**
         * Update form elements to match current filters
         */
        updateFormElements() {
            if (this.searchInput.length > 0) {
                this.searchInput.val(this.currentFilters.search);
            }

            this.filterSelects.each((index, element) => {
                const $element = $(element);
                const name = $element.attr('name') || $element.attr('id').replace('-filter', '').replace('group-', '');
                const filterKey = this.getFilterKeyForElement(name);
                
                if (this.currentFilters[filterKey]) {
                    $element.val(this.currentFilters[filterKey]);
                }
            });
            
            // Update context tabs
            this.updateContextTabs();
        }

        /**
         * Get filter key for form element name
         */
        getFilterKeyForElement(elementName) {
            const keyMap = {
                'context': 'context',
                'field_group': 'group',
                'group': 'group',
                'field_type': 'field_type',
                'type': 'field_type',
                'status': 'status',
                'required': 'required'
            };
            return keyMap[elementName] || elementName;
        }

        /**
         * Restore filter state from URL parameters and localStorage
         */
        restoreFilterState() {
            this.updateFormElements();
            this.updateContextTabs();
        }

        /**
         * Update context tab states to match current filter
         */
        updateContextTabs() {
            let currentContext = this.currentFilters.context;
            
            // Convert 'all' to 'registration' if needed
            if (currentContext === 'all') {
                currentContext = 'registration';
                this.currentFilters.context = 'registration';
                this.saveContextToStorage('registration');
            }
            
            // Update tab active states
            $('.b2bsk-context-tab').removeClass('active').attr('aria-selected', 'false');
            const $targetTab = $(`.b2bsk-context-tab[data-context="${currentContext}"]`);
            
            if ($targetTab.length > 0) {
                $targetTab.addClass('active').attr('aria-selected', 'true');
            } else {
                // Fallback to registration if target tab doesn't exist
                $('.b2bsk-context-tab[data-context="registration"]').addClass('active').attr('aria-selected', 'true');
                this.currentFilters.context = 'registration';
                this.saveContextToStorage('registration');
                currentContext = 'registration';
            }
            
            // Update hidden input value
            $('#context-filter').val(currentContext);
            
        }

        /**
         * Save context to localStorage for persistence across tabs
         */
        saveContextToStorage(context) {
            try {
                localStorage.setItem('b2bsk_context_filter', context);
            } catch (e) {
                console.warn('B2BSK: Could not save context to localStorage:', e);
            }
        }

        /**
         * Get context from localStorage
         */
        getContextFromStorage() {
            try {
                const savedContext = localStorage.getItem('b2bsk_context_filter');
                
                // Convert 'all' to 'registration' for backward compatibility
                if (savedContext === 'all') {
                    this.saveContextToStorage('registration'); // Update stored value
                    return 'registration';
                }
                
                // Ensure valid context
                const validContexts = ['registration', 'checkout', 'quote'];
                if (savedContext && validContexts.includes(savedContext)) {
                    return savedContext;
                }
                
                return null;
            } catch (e) {
                console.warn('B2BSK: Could not retrieve context from localStorage:', e);
                return null;
            }
        }

        /**
         * Perform AJAX request with current filters
         */
        performFilteredRequest() {
            // Skip if field sorting is in progress
            if (window.b2bskSortingInProgress) {
                return;
            }
            
            
            // Cancel previous request if still running
            if (this.currentRequest && this.currentRequest.readyState !== 4) {
                this.currentRequest.abort();
                this.currentRequest = null;
            }
            
            // Prevent multiple concurrent requests
            if (this.currentRequest) {
                return;
            }

            this.showLoadingState();

            // Prepare request data
            const requestData = {
                action: 'b2bsk_unified_field_filter',
                nonce: this.getNonce(),
                tab: this.currentTab,
                search: this.currentFilters.search,
                context: this.currentFilters.context,
                field_type: this.currentFilters.field_type,
                required: this.currentFilters.required,
                status: this.currentFilters.status,
                group: this.currentFilters.group,
                view_mode: this.currentFilters.view_mode
            };

            // Debug request data (minimal)

            this.currentRequest = $.ajax({
                url: this.getAjaxUrl(),
                type: 'POST',
                data: requestData,
                timeout: 10000,
                success: (response) => {
                    this.handleFilterSuccess(response);
                },
                error: (xhr, status, error) => {
                    this.handleFilterError(xhr, status, error);
                },
                complete: () => {
                    this.hideLoadingState();
                    this.currentRequest = null;
                }
            });
        }

        /**
         * Handle successful filter response
         */
        handleFilterSuccess(response) {
            
            if (response && response.success && response.data) {
                
                if (response.data.content) {
                    this.updateContent(response.data.content);
                    this.updateURL(response.data.filters_applied);
                } else {
                    this.showError('No content received from server');
                }
            } else {
                this.showError(response?.data?.message || 'Filter request failed');
            }
        }

        /**
         * Handle filter error
         */
        handleFilterError(xhr, status, error) {
            if (status === 'abort') return; // Ignore aborted requests
            
            console.error('B2BSK: Filter request failed');
            
            if (status === 'timeout') {
                this.showError('Request timed out. Please try again.');
            } else {
                this.showError('An error occurred while filtering. Please try again.');
            }
        }

        /**
         * Update page content with filtered results
         */
        updateContent(content) {
            
            // Parse the new content
            const $newContent = $(content);
            
            // For groups tab, only replace the table itself, not the entire form
            if (this.currentTab === 'groups') {
                // Find current table
                const $currentTable = $('.wp-list-table');
                let $newTable = $newContent.find('.wp-list-table');
                
                
                // If we can't find .wp-list-table, look for any table element
                if ($newTable.length === 0) {
                    const $anyTable = $newContent.find('table');
                    if ($anyTable.length > 0) {
                        // Add the wp-list-table class to the found table
                        $anyTable.addClass('wp-list-table widefat fixed striped');
                        $newTable = $anyTable;
                    }
                }
                
                if ($currentTable.length > 0 && $newTable.length > 0) {
                    // Only replace the table, keep the form and filter controls intact
                    $currentTable.replaceWith($newTable);
                } else {
                }
                
                // Also update any pagination if it exists
                const $currentPagination = $('.tablenav');
                const $newPagination = $newContent.find('.tablenav');
                
                if ($currentPagination.length > 0 && $newPagination.length > 0) {
                    $currentPagination.replaceWith($newPagination);
                }
                
            } else {
                // All Fields tab - need to be more careful here too
                const $currentTable = $('.wp-list-table');
                const $newTable = $newContent.find('.wp-list-table');
                
                
                // If we can't find .wp-list-table, look for any table element
                if ($newTable.length === 0) {
                    const $anyTable = $newContent.find('table');
                    if ($anyTable.length > 0) {
                        // Add the wp-list-table class to the found table
                        $anyTable.addClass('wp-list-table widefat fixed striped');
                        $newTable = $anyTable;
                    }
                }
                
                if ($currentTable.length > 0 && $newTable.length > 0) {
                    $currentTable.replaceWith($newTable);
                    
                    // Update pagination for All Fields tab too
                    const $currentPagination = $('.tablenav');
                    const $newPagination = $newContent.find('.tablenav');
                    
                    if ($currentPagination.length > 0 && $newPagination.length > 0) {
                        $currentPagination.replaceWith($newPagination);
                    }
                } else {
                }
            }
            
            // Since we're preserving filter controls, we shouldn't need to rebind
            // But trigger update events for other components
            $(document).trigger('b2bsk:content_updated', [this.currentTab]);
            
            // Re-apply client-side search if there's a search term
            if (this.currentFilters.search && this.currentFilters.search.trim() !== '') {
                this.performClientSideSearch(this.currentFilters.search);
            }
        }

        /**
         * Get the content container for current tab
         */
        getContentContainer() {
            let $container;
            
            if (this.currentTab === 'groups') {
                // Try multiple selectors for groups tab
                $container = $('.b2bsk-group-management-container');
                if ($container.length === 0) {
                    $container = $('.b2bsk-groups-table').closest('.wrap');
                }
                if ($container.length === 0) {
                    $container = $('.wp-list-table').closest('.wrap');
                }
            } else {
                // All Fields tab selectors
                $container = $('.tablenav').closest('.wrap');
                if ($container.length === 0) {
                    $container = $('.wp-list-table').closest('.wrap');
                }
            }
            
            // Fallback to main wrap
            if ($container.length === 0) {
                $container = $('.wrap').first();
            }
            
            return $container;
        }

        /**
         * Reinitialize dynamic elements after content update
         */
        reinitializeDynamicElements() {
            
            // Rebind filter elements since they may have been replaced
            this.bindElements();
            
            // Check if elements are still properly bound
            
            // Trigger any initialization hooks for other components
            $(document).trigger('b2bsk:content_updated', [this.currentTab]);
        }

        /**
         * Update URL only (for search) without making AJAX request
         */
        updateURLOnly() {
            this.updateURL(this.currentFilters);
        }

        /**
         * Update URL without page reload to persist filters on refresh
         */
        updateURL(appliedFilters) {
            const url = new URL(window.location);
            
            // Always ensure page and tab are preserved
            url.searchParams.set('page', 'b2bsk-custom-fields');
            url.searchParams.set('tab', this.currentTab);
            
            // Update search parameter
            if (appliedFilters.search && appliedFilters.search.trim() !== '') {
                url.searchParams.set('s', appliedFilters.search.trim());
            } else {
                url.searchParams.delete('s');
            }
            
            // Update field type filter
            if (appliedFilters.field_type && appliedFilters.field_type !== 'all') {
                url.searchParams.set('field_type', appliedFilters.field_type);
            } else {
                url.searchParams.delete('field_type');
            }
            
            // Update required filter
            if (appliedFilters.required && appliedFilters.required !== 'all') {
                url.searchParams.set('required', appliedFilters.required);
            } else {
                url.searchParams.delete('required');
            }
            
            // Update status filter
            if (appliedFilters.status && appliedFilters.status !== 'all') {
                url.searchParams.set('status', appliedFilters.status);
            } else {
                url.searchParams.delete('status');
            }
            
            // Update group filter
            if (appliedFilters.group && appliedFilters.group !== 'all') {
                url.searchParams.set('group', appliedFilters.group);
            } else {
                url.searchParams.delete('group');
            }
            
            // Update context (important for both tabs)
            const contextValue = appliedFilters.context === 'all' ? 'registration' : appliedFilters.context;
            if (contextValue && contextValue !== 'registration') {
                url.searchParams.set('context', contextValue);
            } else {
                // Default to registration, don't clutter URL
                url.searchParams.delete('context');
            }
            
            // Update view mode for All Fields tab
            if (this.currentTab === 'all' && appliedFilters.view_mode && appliedFilters.view_mode !== 'flat') {
                url.searchParams.set('mode', appliedFilters.view_mode);
            } else {
                url.searchParams.delete('mode');
            }
            
            // Update browser history to persist filters on page refresh
            window.history.replaceState(
                { 
                    filters: appliedFilters,
                    tab: this.currentTab 
                }, 
                '', 
                url.toString()
            );
            
        }

        /**
         * Show loading state
         */
        showLoadingState() {
            // Find the table container specifically
            const $tableWrapper = $('.wp-list-table').closest('.wp-list-table');
            const $tableContainer = $tableWrapper.parent();
            
            // Add loading overlay to table container instead of replacing table
            if ($tableContainer.length > 0) {
                // Remove any existing loading overlay
                $tableContainer.find('.b2bsk-loading-overlay').remove();
                
                // Create loading overlay
                const $overlay = $('<div class="b2bsk-loading-overlay">' +
                    '<div class="b2bsk-loading-spinner"></div>' +
                    '<div class="b2bsk-loading-text">Filtering results...</div>' +
                '</div>');
                
                // Position overlay relative to table container
                $tableContainer.css('position', 'relative');
                $tableContainer.append($overlay);
            }
            
            // Disable form controls
            this.searchInput.prop('disabled', true);
            this.filterSelects.prop('disabled', true);
            
            // Add visual feedback to buttons
            $('.b2bsk-search-submit').prop('disabled', true).addClass('button-disabled');
        }

        /**
         * Hide loading state
         */
        hideLoadingState() {
            // Remove loading overlay
            $('.b2bsk-loading-overlay').remove();
            
            // Re-enable form controls
            this.searchInput.prop('disabled', false);
            this.filterSelects.prop('disabled', false);
            
            // Re-enable buttons
            $('.b2bsk-search-submit').prop('disabled', false).removeClass('button-disabled');
        }

        /**
         * Show error message
         */
        showError(message) {
            // Create or update error notice
            let $notice = $('.b2bsk-filter-error');
            if ($notice.length === 0) {
                $notice = $('<div class="notice notice-error is-dismissible b2bsk-filter-error"><p></p></div>');
                $('.wrap').first().prepend($notice);
            }
            
            $notice.find('p').text(message);
            $notice.show();
            
            // Auto-hide after 5 seconds
            setTimeout(() => {
                $notice.fadeOut();
            }, 5000);
        }

        /**
         * Get AJAX URL
         */
        getAjaxUrl() {
            return window.b2bskUnifiedFiltering?.ajaxUrl || 
                   window.ajaxurl || 
                   window.b2bskUnifiedFields?.ajaxUrl || 
                   '/wp-admin/admin-ajax.php';
        }

        /**
         * Get security nonce
         */
        getNonce() {
            return window.b2bskUnifiedFiltering?.nonce || 
                   window.b2bskUnifiedFields?.nonces?.search || 
                   window.b2bskCustomFields?.nonce || 
                   window.b2bskGroupManagement?.nonce || '';
        }

        // Test endpoint method removed - AJAX confirmed working
    }

    /**
     * Initialize when document is ready
     */
    $(document).ready(() => {
        // Only initialize on custom fields pages
        const urlParams = new URLSearchParams(window.location.search);
        const page = urlParams.get('page');
        
        if (page === 'b2bsk-custom-fields') {
            const currentTab = urlParams.get('tab') || 'all';
            
            // Check if we have the required containers for this tab
            let hasRequiredElements = false;
            
            if (currentTab === 'groups') {
                hasRequiredElements = $('.b2bsk-group-management-container').length > 0;
            } else if (currentTab === 'all') {
                hasRequiredElements = $('#b2bsk-field-search').length > 0 || $('.wp-list-table').length > 0;
            }
            
            if (hasRequiredElements) {
                new UnifiedFieldFilter();
            } else {
            }
        }
    });

})(jQuery);
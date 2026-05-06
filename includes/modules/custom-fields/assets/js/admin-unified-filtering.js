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
            console.log('B2BSK: Unified filtering initialized for tab:', this.currentTab);
            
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

            console.log('B2BSK: Filter selects found:', this.filterSelects.length);
            this.filterSelects.each(function(index) {
                console.log('B2BSK: Filter select', index, '- ID:', $(this).attr('id'), 'Name:', $(this).attr('name'));
            });

            console.log('B2BSK: Elements bound - Search input:', this.searchInput.length, 'Filter selects:', this.filterSelects.length);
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
            console.log('B2BSK: Binding change events to', this.filterSelects.length, 'filter selects');
            this.filterSelects.on('change', (e) => {
                const $select = $(e.target);
                const filterName = $select.attr('name') || $select.attr('id').replace('-filter', '').replace('group-', '');
                const value = $select.val();
                console.log('B2BSK: Filter dropdown changed - Element:', $select.attr('id'), 'Name attr:', $select.attr('name'), 'Derived filterName:', filterName, 'Value:', value);
                this.handleFilterChange(filterName, value);
            });

            // Context tabs - NEW: Handle tab-style context filters
            $(document).on('click', '.b2bsk-context-tab', (e) => {
                e.preventDefault();
                const $tab = $(e.currentTarget);
                const context = $tab.data('context');
                
                console.log('B2BSK: Context tab clicked - Context:', context);
                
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
                console.log('B2BSK: Add New Field button clicked, allowing normal navigation');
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
            
            console.log('B2BSK: Performing client-side search for:', searchTerm);
            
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
            console.log('B2BSK: handleFilterChange called - filterName:', filterName, 'value:', value);
            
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
            console.log('B2BSK: Mapped filterKey:', filterKey);
            this.currentFilters[filterKey] = value;
            console.log('B2BSK: Updated currentFilters:', this.currentFilters);
            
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
            
            console.log('B2BSK: Updated context tabs for context:', currentContext);
        }

        /**
         * Save context to localStorage for persistence across tabs
         */
        saveContextToStorage(context) {
            try {
                localStorage.setItem('b2bsk_context_filter', context);
                console.log('B2BSK: Saved context to localStorage:', context);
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
                console.log('B2BSK: Retrieved context from localStorage:', savedContext);
                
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
                console.log('B2BSK: Skipping filtered request - sorting in progress');
                return;
            }
            
            console.log('B2BSK: Starting filtered request...');
            
            // Cancel previous request if still running
            if (this.currentRequest && this.currentRequest.readyState !== 4) {
                console.log('B2BSK: Cancelling previous request');
                this.currentRequest.abort();
                this.currentRequest = null;
            }
            
            // Prevent multiple concurrent requests
            if (this.currentRequest) {
                console.log('B2BSK: Request already in progress, skipping');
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
            console.log('B2BSK: AJAX Request Data:', {
                tab: requestData.tab, 
                context: requestData.context,
                group: requestData.group,
                field_type: requestData.field_type,
                search: requestData.search
            });

            this.currentRequest = $.ajax({
                url: this.getAjaxUrl(),
                type: 'POST',
                data: requestData,
                timeout: 10000,
                success: (response) => {
                    console.log('B2BSK: Raw AJAX Response:', response);
                    console.log('B2BSK: Response type:', typeof response);
                    console.log('B2BSK: Response success:', response?.success);
                    this.handleFilterSuccess(response);
                },
                error: (xhr, status, error) => {
                    console.log('B2BSK: AJAX Error Details:', {
                        xhr: xhr,
                        status: status,
                        error: error,
                        responseText: xhr.responseText,
                        statusCode: xhr.status
                    });
                    console.log('B2BSK: Full response text:', xhr.responseText);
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
            console.log('B2BSK: handleFilterSuccess called with response:', response);
            
            if (response && response.success && response.data) {
                console.log('B2BSK: Response has success=true and data');
                console.log('B2BSK: Content length:', response.data.content ? response.data.content.length : 'No content');
                
                if (response.data.content) {
                    console.log('B2BSK: Calling updateContent...');
                    this.updateContent(response.data.content);
                    this.updateURL(response.data.filters_applied);
                } else {
                    console.log('B2BSK: No content in response');
                    this.showError('No content received from server');
                }
            } else {
                console.log('B2BSK: Response failed or missing data');
                console.log('B2BSK: Response success:', response?.success);
                console.log('B2BSK: Response data:', response?.data);
                this.showError(response?.data?.message || 'Filter request failed');
            }
        }

        /**
         * Handle filter error
         */
        handleFilterError(xhr, status, error) {
            if (status === 'abort') return; // Ignore aborted requests
            
            console.error('B2BSK: Filter request failed:', {xhr, status, error});
            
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
            console.log('B2BSK: updateContent called with content length:', content.length);
            console.log('B2BSK: Content preview:', content.substring(0, 200));
            
            // Parse the new content
            const $newContent = $(content);
            console.log('B2BSK: Parsed content - elements found:', $newContent.length);
            
            // For groups tab, only replace the table itself, not the entire form
            if (this.currentTab === 'groups') {
                // Find current table
                const $currentTable = $('.wp-list-table');
                let $newTable = $newContent.find('.wp-list-table');
                
                console.log('B2BSK: Groups tab - Current table found:', $currentTable.length);
                console.log('B2BSK: Groups tab - New table found:', $newTable.length);
                
                // If we can't find .wp-list-table, look for any table element
                if ($newTable.length === 0) {
                    const $anyTable = $newContent.find('table');
                    console.log('B2BSK: Groups tab - Looking for any table element, found:', $anyTable.length);
                    if ($anyTable.length > 0) {
                        // Add the wp-list-table class to the found table
                        $anyTable.addClass('wp-list-table widefat fixed striped');
                        console.log('B2BSK: Groups tab - Added wp-list-table class to found table');
                        $newTable = $anyTable;
                    }
                }
                
                if ($currentTable.length > 0 && $newTable.length > 0) {
                    console.log('B2BSK: Groups tab - Replacing table');
                    // Only replace the table, keep the form and filter controls intact
                    $currentTable.replaceWith($newTable);
                } else {
                    console.log('B2BSK: Groups tab - Could not find table elements for replacement');
                    console.log('B2BSK: Groups tab - Available new content elements:', $newContent.map(function() { return this.tagName; }).get());
                    console.log('B2BSK: Groups tab - New content HTML preview:', content.substring(0, 500));
                }
                
                // Also update any pagination if it exists
                const $currentPagination = $('.tablenav');
                const $newPagination = $newContent.find('.tablenav');
                console.log('B2BSK: Groups tab - Current pagination found:', $currentPagination.length);
                console.log('B2BSK: Groups tab - New pagination found:', $newPagination.length);
                
                if ($currentPagination.length > 0 && $newPagination.length > 0) {
                    console.log('B2BSK: Groups tab - Replacing pagination');
                    $currentPagination.replaceWith($newPagination);
                }
                
            } else {
                // All Fields tab - need to be more careful here too
                const $currentTable = $('.wp-list-table');
                const $newTable = $newContent.find('.wp-list-table');
                
                console.log('B2BSK: All Fields tab - Current table found:', $currentTable.length);
                console.log('B2BSK: All Fields tab - New table found:', $newTable.length);
                
                // If we can't find .wp-list-table, look for any table element
                if ($newTable.length === 0) {
                    const $anyTable = $newContent.find('table');
                    console.log('B2BSK: Looking for any table element, found:', $anyTable.length);
                    if ($anyTable.length > 0) {
                        // Add the wp-list-table class to the found table
                        $anyTable.addClass('wp-list-table widefat fixed striped');
                        console.log('B2BSK: Added wp-list-table class to found table');
                        $newTable = $anyTable;
                    }
                }
                
                if ($currentTable.length > 0 && $newTable.length > 0) {
                    console.log('B2BSK: Replacing table for All Fields tab');
                    $currentTable.replaceWith($newTable);
                    
                    // Update pagination for All Fields tab too
                    const $currentPagination = $('.tablenav');
                    const $newPagination = $newContent.find('.tablenav');
                    console.log('B2BSK: Current pagination found:', $currentPagination.length);
                    console.log('B2BSK: New pagination found:', $newPagination.length);
                    
                    if ($currentPagination.length > 0 && $newPagination.length > 0) {
                        console.log('B2BSK: Replacing pagination');
                        $currentPagination.replaceWith($newPagination);
                    }
                } else {
                    console.log('B2BSK: Could not find table elements for replacement');
                    console.log('B2BSK: Available new content elements:', $newContent.map(function() { return this.tagName; }).get());
                    console.log('B2BSK: New content HTML preview:', content.substring(0, 500));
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
            
            console.log('B2BSK: Content container found:', $container.length > 0 ? 'Yes' : 'No', 'for tab:', this.currentTab);
            return $container;
        }

        /**
         * Reinitialize dynamic elements after content update
         */
        reinitializeDynamicElements() {
            console.log('B2BSK: Reinitializing elements after content update');
            
            // Rebind filter elements since they may have been replaced
            this.bindElements();
            
            // Check if elements are still properly bound
            console.log('B2BSK: After rebinding - Search input:', this.searchInput.length, 'Filter selects:', this.filterSelects.length);
            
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
            
            console.log('B2BSK: URL updated with filters:', url.toString());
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
                console.log('B2BSK: Initializing unified filtering for tab:', currentTab);
                new UnifiedFieldFilter();
            } else {
                console.log('B2BSK: Required elements not found for unified filtering on tab:', currentTab);
            }
        }
    });

})(jQuery);
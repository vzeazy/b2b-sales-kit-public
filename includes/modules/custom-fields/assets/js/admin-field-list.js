/**
 * Enhanced Field List Table JavaScript
 * 
 * Handles AJAX search, filtering, and view mode switching for the custom fields list table
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Assets
 */

(function($) {
    'use strict';

    /**
     * Field List Manager Class
     */
    class FieldListManager {
        constructor() {
            this.searchInput = null;
            this.filterSelects = [];
            this.viewToggle = null;
            this.tableContainer = null;
            this.searchTimer = null;
            this.currentFilters = {};
            
            this.init();
        }

        /**
         * Initialize the field list manager
         */
        init() {
            this.bindElements();
            this.bindEvents();
            this.bindDynamicEvents(); // Bind events for existing buttons on page load
            this.parseCurrentFilters();
            this.initViewMode();
            this.syncContextTabsWithUrl();
        }

        /**
         * Sync context tab visual state with current URL on page load
         */
        syncContextTabsWithUrl() {
            const urlParams = new URLSearchParams(window.location.search);
            const urlContext = urlParams.get('context');
            
            if (urlContext && ['registration', 'checkout', 'quote'].includes(urlContext)) {
                this.updateContextTabsVisualState(urlContext);
                console.log('Field List: Synced context tabs with URL context:', urlContext);
            } else {
                // Default to registration if no valid context in URL
                this.updateContextTabsVisualState('registration');
                console.log('Field List: Synced context tabs with default context: registration');
            }
        }

        /**
         * Bind DOM elements
         */
        bindElements() {
            this.searchInput = $('#b2bsk-field-search');
            this.filterSelects = $('.b2bsk-filter-select');
            this.viewToggle = $('.view-switch a, .b2bsk-view-switch-wrapper .view-switch a');
            this.tableContainer = $('.wp-list-table');
            this.searchSubmit = $('.b2bsk-search-submit');
        }

        /**
         * Bind event handlers
         */
        bindEvents() {
            // Search input with debouncing - REMOVED to prevent conflict with unified filtering
            // this.searchInput.on('input', (e) => {
            //     clearTimeout(this.searchTimer);
            //     this.searchTimer = setTimeout(() => {
            //         this.handleSearch(e.target.value);
            //     }, 300);
            // });

            // Search submit button - REMOVED
            // this.searchSubmit.on('click', (e) => {
            //     e.preventDefault();
            //     this.handleSearch(this.searchInput.val());
            // });

            // Filter selects
            this.filterSelects.on('change', (e) => {
                this.handleFilterChange(e.target.name, e.target.value);
            });

            // View mode toggle - use event delegation for dynamic content  
            $(document).on('click', '.view-switch a, .b2bsk-view-switch-wrapper .view-switch a', (e) => {
                e.preventDefault();
                const $target = $(e.target).closest('a');
                const mode = $target.data('mode');
                const tab = $target.data('tab');
                
                console.log('View switcher clicked:', mode, tab, $target); // Debug log
                
                // Handle tab switching (all vs groups)
                if (tab && (tab === 'all' || tab === 'groups')) {
                    this.handleTabSwitch(tab);
                }
                // Handle view mode switching (flat vs grouped) within All Fields tab
                else if (mode && (mode === 'flat' || mode === 'grouped')) {
                    this.handleViewModeSwitch(mode);
                }
            });

            // Clear filters
            $('.b2bsk-clear-filters').on('click', (e) => {
                e.preventDefault();
                this.clearAllFilters();
            });

            // Quick filter buttons removed - focusing on search and dropdowns only

            // Group toggle in grouped view
            $(document).on('click', '.b2bsk-group-toggle', (e) => {
                this.toggleGroupSection($(e.target).closest('tr'));
            });

            // Handle browser back/forward
            $(window).on('popstate', (e) => {
                this.handlePopState(e.originalEvent.state);
            });
        }

        /**
         * Parse current filters from URL and form elements
         */
        parseCurrentFilters() {
            // Get context with priority: URL > active context tab > context input > default
            const urlContext = new URLSearchParams(window.location.search).get('context');
            const activeContextTab = $('.b2bsk-context-tab.active').data('context');
            const contextInput = $('#context-filter').val();
            
            // Use the most reliable source - URL first, then active tab, then input, then default
            let currentContext = urlContext || activeContextTab || contextInput || 'registration';
            
            // Always ensure we have a valid context, never allow empty/undefined
            if (!currentContext || !['registration', 'checkout', 'quote'].includes(currentContext)) {
                currentContext = 'registration';
            }
            
            this.currentFilters = {
                search: this.searchInput.val() || '',
                context: currentContext,
                group: $('#group-filter').val() || 'all',
                field_type: $('#type-filter').val() || 'all',
                status: $('#status-filter').val() || 'all',
                required: $('#required-filter').val() || 'all'
            };
        }

        /**
         * Initialize view mode based on current state
         */
        initViewMode() {
            // For the List view, we're always in "flat" mode
            // Don't use data-mode since it contains tab information, not view mode
            const $currentButton = $('.view-switch .current');
            let currentMode = 'flat'; // Default to flat
            
            if ($currentButton.hasClass('view-flat')) {
                currentMode = 'flat';
            } else if ($currentButton.hasClass('view-grouped')) {
                currentMode = 'grouped';
            }
            
            this.updateViewToggle(currentMode);
        }

        /**
         * Handle search input
         * 
         * @param {string} query Search query
         */
        handleSearch(query) {
            this.currentFilters.search = query;
            this.performFilteredSearch();
        }

        /**
         * Handle filter change
         * 
         * @param {string} filterName Filter name
         * @param {string} value Filter value
         */
        handleFilterChange(filterName, value) {
            // Map form names to filter keys
            const filterMap = {
                'context': 'context',
                'field_group': 'group',
                'field_type': 'field_type',
                'status': 'status',
                'required': 'required'
            };

            const filterKey = filterMap[filterName] || filterName;
            this.currentFilters[filterKey] = value;
            
            this.performFilteredSearch();
        }

        /**
         * Handle tab switch between All Fields and Field Groups
         * 
         * @param {string} tab Target tab ('all' or 'groups')
         */
        handleTabSwitch(tab) {
            if (!tab) return;

            console.log('Switching to tab:', tab, 'with filters:', this.currentFilters); // Debug log

            // Get current context - prioritize active filtering system over URL
            const urlParams = new URLSearchParams(window.location.search);
            const urlContext = urlParams.get('context');
            
            // Check if the unified filtering system is active and has a current context
            const contextInput = $('#context-filter').val();
            const $activeContextTab = $('.b2bsk-context-tab.active');
            const activeContext = $activeContextTab.length ? $activeContextTab.data('context') : null;
            
            let currentContext;
            
            // Priority: Active filtering context > Hidden input > URL > default
            if (activeContext && ['registration', 'checkout', 'quote'].includes(activeContext)) {
                currentContext = activeContext;
                console.log('Field List: Using active tab context (from filtering system):', currentContext);
            } else if (contextInput && ['registration', 'checkout', 'quote'].includes(contextInput)) {
                currentContext = contextInput;
                console.log('Field List: Using hidden input context:', currentContext);
            } else if (urlContext && ['registration', 'checkout', 'quote'].includes(urlContext)) {
                currentContext = urlContext;
                console.log('Field List: Using URL context:', currentContext);
            } else {
                currentContext = 'registration';
                console.log('Field List: Using default context:', currentContext);
            }
            
            // Update our internal filters with the fresh context
            this.currentFilters.context = currentContext;
            
            // Build the target URL with context preservation
            const targetUrl = new URL(window.location.href);
            targetUrl.searchParams.set('page', 'b2bsk-custom-fields');
            targetUrl.searchParams.set('tab', tab);
            targetUrl.searchParams.set('context', currentContext);
            
            // Add current filters to URL if switching to All Fields tab
            if (tab === 'all') {
                if (this.currentFilters.search) {
                    targetUrl.searchParams.set('s', this.currentFilters.search);
                }
                if (this.currentFilters.field_type && this.currentFilters.field_type !== 'all') {
                    targetUrl.searchParams.set('field_type', this.currentFilters.field_type);
                }
                if (this.currentFilters.status && this.currentFilters.status !== 'all') {
                    targetUrl.searchParams.set('status', this.currentFilters.status);
                }
                if (this.currentFilters.required && this.currentFilters.required !== 'all') {
                    targetUrl.searchParams.set('required', this.currentFilters.required);
                }
                if (this.currentFilters.group && this.currentFilters.group !== 'all') {
                    targetUrl.searchParams.set('group', this.currentFilters.group);
                }
            }

            console.log('Navigating to:', targetUrl.toString()); // Debug log
            
            // Update the visual state of context tabs before navigation
            this.updateContextTabsVisualState(currentContext);
            
            // Navigate to the target URL
            window.location.href = targetUrl.toString();
        }

        /**
         * Update the visual state of context tabs to reflect current context
         * 
         * @param {string} currentContext The current context that should be shown as active
         */
        updateContextTabsVisualState(currentContext) {
            console.log('Field List: Updating context tabs visual state to:', currentContext);
            
            // Use the same class system as admin-unified-filtering.js
            $('.b2bsk-context-tab').removeClass('active').attr('aria-selected', 'false');
            
            const $currentContextTab = $(`.b2bsk-context-tab[data-context="${currentContext}"]`);
            if ($currentContextTab.length) {
                $currentContextTab.addClass('active').attr('aria-selected', 'true');
                
                // Also update the hidden input to keep systems in sync
                $('#context-filter').val(currentContext);
                
                console.log('Field List: Successfully updated context tab visual state to:', currentContext);
            } else {
                console.warn('Field List: Could not find context tab for:', currentContext);
            }
        }

        /**
         * Handle view mode switch
         * 
         * @param {string} mode View mode ('flat' or 'grouped')
         */
        handleViewModeSwitch(mode) {
            if (!mode) return;

            console.log('Switching to view mode:', mode, 'with filters:', this.currentFilters); // Debug log

            this.showLoadingState();

            const data = {
                action: 'b2bsk_switch_view_mode',
                nonce: b2bskCustomFields.nonce,
                mode: mode,
                filters: JSON.stringify(this.currentFilters)
            };

            $.ajax({
                url: b2bskCustomFields.ajaxUrl,
                type: 'POST',
                data: data,
                success: (response) => {
                    console.log('View mode switch response:', response); // Debug log
                    
                    if (response.success) {
                        // Replace the entire form content
                        const $formContainer = $('#custom-fields-filter, #grouped-fields-form').closest('.b2bsk-tab-content');
                        if ($formContainer.length) {
                            $formContainer.html(response.data.html);
                        } else {
                            // Fallback - replace just the table area
                            this.updateTableContent(response.data.html);
                        }
                        
                        this.updateViewToggle(mode);
                        
                        // Update current filters with context from response if provided
                        if (response.data.context) {
                            this.currentFilters.context = response.data.context;
                        }
                        
                        // Update URL with context preservation
                        this.updateURL();
                        
                        // Re-bind events for new content based on mode
                        if (mode === 'grouped') {
                            this.initGroupedViewEvents();
                        } else {
                            this.bindDynamicEvents();
                        }
                    } else {
                        this.showError(response.data.message || 'Failed to switch view mode.');
                    }
                },
                error: (xhr, status, error) => {
                    console.error('View mode switch error:', xhr, status, error); // Debug log
                    this.showError('Request failed. Please try again.');
                },
                complete: () => {
                    this.hideLoadingState();
                }
            });
        }

        /**
         * Perform filtered search
         */
        performFilteredSearch() {
            this.showLoadingState();

            const data = {
                action: 'b2bsk_field_search',
                nonce: b2bskCustomFields.nonce,
                query: this.currentFilters.search,
                filters: JSON.stringify(this.currentFilters)
            };

            $.ajax({
                url: b2bskCustomFields.ajaxUrl,
                type: 'POST',
                data: data,
                success: (response) => {
                    if (response.success) {
                        // Replace table body content
                        if (response.data.rows) {
                            $('.wp-list-table tbody').html(response.data.rows);
                        }
                        
                        // Update pagination
                        if (response.data.pagination) {
                            $('.tablenav-pages.top').replaceWith(response.data.pagination.top);
                            $('.tablenav-pages.bottom').replaceWith(response.data.pagination.bottom);
                        }
                        
                        this.updateResultsInfo(response.data.total_items, response.data.query);
                        this.updateURL();
                        
                        // Re-bind events for new content
                        this.bindDynamicEvents();
                        
                    } else {
                        this.showError(response.data.message || 'Search failed.');
                    }
                },
                error: () => {
                    this.showError('Search request failed. Please try again.');
                },
                complete: () => {
                    this.hideLoadingState();
                }
            });
        }

        /**
         * Clear all filters
         */
        clearAllFilters() {
            // Reset form elements
            this.searchInput.val('');
            this.filterSelects.each((index, element) => {
                $(element).val('all');
            });

            // Reset quick filter buttons
            $('.b2bsk-quick-filter').removeClass('button-primary').addClass('button-secondary');

            // Reset current filters
            this.currentFilters = {
                search: '',
                context: 'all',
                group: 'all',
                field_type: 'all',
                status: 'all',
                required: 'all'
            };

            // Perform search with cleared filters
            this.performFilteredSearch();
        }

        /**
         * Handle quick filter button clicks
         * 
         * @param {jQuery} $button Clicked button
         */
        handleQuickFilter($button) {
            // Get the filter data from the button
            const filterData = $button.data('filter');
            
            if (!filterData || typeof filterData !== 'object') {
                return;
            }

            // Clear current filters first
            this.currentFilters = {
                search: '',
                context: 'all',
                group: 'all',
                field_type: 'all',
                status: 'all',
                required: 'all'
            };

            // Apply the quick filter
            Object.keys(filterData).forEach(key => {
                if (this.currentFilters.hasOwnProperty(key)) {
                    this.currentFilters[key] = filterData[key];
                }
            });

            // Update form elements to reflect the new filters
            this.updateFormFromFilters();

            // Add active state to the clicked button
            $('.b2bsk-quick-filter').removeClass('button-primary').addClass('button-secondary');
            $button.removeClass('button-secondary').addClass('button-primary');

            // Perform the filtered search
            this.performFilteredSearch();
        }

        /**
         * Update only table rows
         * 
         * @param {string} rowsHtml Table rows HTML
         */
        updateTableRows(rowsHtml) {
            const $tbody = $('.wp-list-table tbody');
            if ($tbody.length) {
                $tbody.html(rowsHtml);
                
                // Re-bind events for new content
                this.bindDynamicEvents();
                
                // Initialize grouped view if needed
                this.initGroupedView();
            }
        }

        /**
         * Update pagination
         * 
         * @param {string} paginationHtml Pagination HTML
         */
        updatePagination(paginationHtml) {
            const $tablenav = $('.tablenav.top .tablenav-pages, .tablenav.bottom .tablenav-pages');
            if ($tablenav.length && paginationHtml) {
                $tablenav.replaceWith(paginationHtml);
            }
        }

        /**
         * Update table content (legacy fallback)
         * 
         * @param {string} html Table HTML
         */
        updateTableContent(html) {
            const $newTable = $(html);
            const $currentTable = $('.wp-list-table');
            
            if ($currentTable.length && $newTable.length) {
                $currentTable.replaceWith($newTable);
                
                // Re-bind events for new content
                this.bindDynamicEvents();
                
                // Initialize grouped view if needed
                this.initGroupedView();
            }
        }

        /**
         * Bind events for dynamically loaded content
         */
        bindDynamicEvents() {
            // Debug: Count buttons found during binding
            const $statusButtons = $('.b2bsk-status-toggle');
            console.log('bindDynamicEvents: Found status toggle buttons:', $statusButtons.length);
            console.log('bindDynamicEvents: Button elements:', $statusButtons.toArray());

            // Re-bind group toggles
            $('.b2bsk-group-toggle').off('click').on('click', (e) => {
                this.toggleGroupSection($(e.target).closest('tr'));
            });

            // Re-bind status toggles
            $('.b2bsk-status-toggle').off('click').on('click', (e) => {
                e.preventDefault();
                console.log('bindDynamicEvents: Status button clicked!', e.target);
                // Handle status toggle functionality
                this.handleStatusToggle($(e.target));
            });

            // Re-bind duplicate buttons
            $('.b2bsk-duplicate-field').off('click').on('click', (e) => {
                e.preventDefault();
                this.handleFieldDuplicate($(e.target));
            });
        }

        /**
         * Initialize grouped view
         */
        initGroupedView() {
            const $groupHeaders = $('.b2bsk-group-header');
            if ($groupHeaders.length) {
                // Set initial collapsed state based on user preferences
                $groupHeaders.each((index, header) => {
                    const $header = $(header);
                    const groupId = $header.data('group-id');
                    const isCollapsed = this.getGroupCollapsedState(groupId);
                    
                    if (isCollapsed) {
                        this.collapseGroup($header);
                    }
                });
            }
        }

        /**
         * Initialize events for grouped view
         */
        initGroupedViewEvents() {
            // Expand all / collapse all buttons
            $('.b2bsk-expand-all-groups').off('click').on('click', (e) => {
                e.preventDefault();
                this.expandAllGroups();
            });

            $('.b2bsk-collapse-all-groups').off('click').on('click', (e) => {
                e.preventDefault();
                this.collapseAllGroups();
            });

            // Group toggle buttons  
            $('.b2bsk-group-toggle, .b2bsk-toggle-fields').off('click').on('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.toggleGroup($(e.target).closest('tr'));
            });

            // Re-bind status toggles for fields
            $('.b2bsk-status-toggle').off('click').on('click', (e) => {
                e.preventDefault();
                this.handleStatusToggle($(e.target));
            });

            // Re-bind group edit/delete actions
            $('.b2bsk-edit-group').off('click').on('click', (e) => {
                e.preventDefault();
                // Trigger group management if available
                if (typeof window.B2BSKGroupManagement !== 'undefined') {
                    window.B2BSKGroupManagement.openEditModal($(e.target));
                }
            });

            $('.b2bsk-delete-group').off('click').on('click', (e) => {
                e.preventDefault();
                // Trigger group management if available
                if (typeof window.B2BSKGroupManagement !== 'undefined') {
                    window.B2BSKGroupManagement.confirmDeleteGroup($(e.target));
                }
            });
        }

        /**
         * Expand all groups
         */
        expandAllGroups() {
            $('.field-group-row').each((index, row) => {
                const $row = $(row);
                const $toggle = $row.find('.b2bsk-group-toggle');
                const $fields = $row.nextUntil('.field-group-row, .ungrouped-row');
                
                // Expand group
                $row.removeClass('is-collapsed');
                $toggle.find('.dashicons').removeClass('dashicons-arrow-right-alt2').addClass('dashicons-arrow-down-alt2');
                $toggle.attr('aria-expanded', 'true');
                $fields.show();
            });
        }

        /**
         * Collapse all groups
         */
        collapseAllGroups() {
            $('.field-group-row').each((index, row) => {
                const $row = $(row);
                const $toggle = $row.find('.b2bsk-group-toggle');
                const $fields = $row.nextUntil('.field-group-row, .ungrouped-row');
                
                // Collapse group
                $row.addClass('is-collapsed');
                $toggle.find('.dashicons').removeClass('dashicons-arrow-down-alt2').addClass('dashicons-arrow-right-alt2');
                $toggle.attr('aria-expanded', 'false');
                $fields.hide();
            });
        }

        /**
         * Toggle group collapse/expand
         * 
         * @param {jQuery} $row Group row element
         */
        toggleGroup($row) {
            const $toggle = $row.find('.b2bsk-group-toggle');
            const $fields = $row.nextUntil('.field-group-row, .ungrouped-row');
            const isCollapsed = $row.hasClass('is-collapsed');
            
            if (isCollapsed) {
                // Expand
                $row.removeClass('is-collapsed');
                $toggle.find('.dashicons').removeClass('dashicons-arrow-right-alt2').addClass('dashicons-arrow-down-alt2');
                $toggle.attr('aria-expanded', 'true');
                $fields.show();
            } else {
                // Collapse
                $row.addClass('is-collapsed');
                $toggle.find('.dashicons').removeClass('dashicons-arrow-down-alt2').addClass('dashicons-arrow-right-alt2');
                $toggle.attr('aria-expanded', 'false');
                $fields.hide();
            }
        }

        /**
         * Toggle group section collapse/expand
         * 
         * @param {jQuery} $groupHeader Group header element
         */
        toggleGroupSection($groupHeader) {
            const $toggle = $groupHeader.find('.b2bsk-group-toggle');
            const $groupFields = $groupHeader.next('.b2bsk-group-fields');
            const groupId = $groupHeader.data('group-id');
            
            if ($groupFields.is(':visible')) {
                // Collapse
                $groupFields.hide();
                $toggle.removeClass('dashicons-arrow-down-alt2').addClass('dashicons-arrow-right-alt2');
                this.setGroupCollapsedState(groupId, true);
            } else {
                // Expand
                $groupFields.show();
                $toggle.removeClass('dashicons-arrow-right-alt2').addClass('dashicons-arrow-down-alt2');
                this.setGroupCollapsedState(groupId, false);
            }
        }

        /**
         * Collapse a group
         * 
         * @param {jQuery} $groupHeader Group header element
         */
        collapseGroup($groupHeader) {
            const $toggle = $groupHeader.find('.b2bsk-group-toggle');
            const $groupFields = $groupHeader.next('.b2bsk-group-fields');
            
            $groupFields.hide();
            $toggle.removeClass('dashicons-arrow-down-alt2').addClass('dashicons-arrow-right-alt2');
        }

        /**
         * Get group collapsed state from localStorage
         * 
         * @param {string} groupId Group ID
         * @return {boolean} Collapsed state
         */
        getGroupCollapsedState(groupId) {
            const states = JSON.parse(localStorage.getItem('b2bsk_group_states') || '{}');
            return states[groupId] || false;
        }

        /**
         * Set group collapsed state in localStorage
         * 
         * @param {string} groupId Group ID
         * @param {boolean} collapsed Collapsed state
         */
        setGroupCollapsedState(groupId, collapsed) {
            const states = JSON.parse(localStorage.getItem('b2bsk_group_states') || '{}');
            states[groupId] = collapsed;
            localStorage.setItem('b2bsk_group_states', JSON.stringify(states));
        }

        /**
         * Update view toggle
         * 
         * @param {string} activeMode Active view mode
         */
        updateViewToggle(activeMode) {
            // Remove current class from all view toggle buttons
            $('.view-switch a, .b2bsk-view-switch-wrapper .view-switch a').removeClass('current');
            
            // Map view modes to actual CSS classes
            let targetClass = 'view-flat'; // Default
            if (activeMode === 'flat' || activeMode === 'all') {
                targetClass = 'view-flat';
            } else if (activeMode === 'grouped') {
                targetClass = 'view-grouped';
            } else if (activeMode === 'organize') {
                targetClass = 'view-organize';
            }
            
            // Add current class to the correct button
            $(`.${targetClass}, .b2bsk-view-switch-wrapper .${targetClass}`).addClass('current');
            console.log('Updated view toggle to:', activeMode, 'using class:', targetClass); // Debug log
        }

        /**
         * Update results information
         * 
         * @param {number} total Total results
         * @param {string} query Search query
         */
        updateResultsInfo(total, query) {
            let message = '';
            
            if (query) {
                message = `Found ${total} field(s) matching "${query}"`;
            } else if (this.hasActiveFilters()) {
                message = `Found ${total} field(s) with current filters`;
            }
            
            if (message) {
                // Update or create results info element
                let $resultsInfo = $('.b2bsk-results-info');
                if ($resultsInfo.length === 0) {
                    $resultsInfo = $('<div class="b2bsk-results-info"></div>');
                    $('.b2bsk-field-search-filters').after($resultsInfo);
                }
                $resultsInfo.text(message);
            } else {
                $('.b2bsk-results-info').remove();
            }
        }

        /**
         * Update search suggestions
         * 
         * @param {Array} suggestions Search suggestions
         */
        updateSearchSuggestions(suggestions) {
            if (!suggestions || suggestions.length === 0) {
                this.hideSearchSuggestions();
                return;
            }

            let $suggestions = $('.b2bsk-search-suggestions');
            if ($suggestions.length === 0) {
                $suggestions = $('<div class="b2bsk-search-suggestions"></div>');
                this.searchInput.parent().append($suggestions);
            }

            const suggestionsHtml = suggestions.map(suggestion => {
                return `<div class="b2bsk-suggestion-item" data-text="${suggestion.text}">
                    <span class="suggestion-label">${suggestion.label}</span>
                </div>`;
            }).join('');

            $suggestions.html(suggestionsHtml).show();

            // Bind suggestion clicks
            $suggestions.find('.b2bsk-suggestion-item').on('click', (e) => {
                const text = $(e.currentTarget).data('text');
                this.searchInput.val(text);
                this.handleSearch(text);
                this.hideSearchSuggestions();
            });
        }

        /**
         * Hide search suggestions
         */
        hideSearchSuggestions() {
            $('.b2bsk-search-suggestions').hide();
        }

        /**
         * Check if there are active filters
         * 
         * @return {boolean} Has active filters
         */
        hasActiveFilters() {
            return (
                this.currentFilters.context !== 'all' ||
                this.currentFilters.group !== 'all' ||
                this.currentFilters.field_type !== 'all' ||
                this.currentFilters.status !== 'all' ||
                this.currentFilters.required !== 'all'
            );
        }

        /**
         * Update URL to reflect current state
         */
        updateURL() {
            const url = new URL(window.location);
            
            // Preserve tab parameter if we're in the unified interface
            const currentTab = url.searchParams.get('tab');
            const currentPage = url.searchParams.get('page');
            
            // Update search parameters
            if (this.currentFilters.search) {
                url.searchParams.set('s', this.currentFilters.search);
            } else {
                url.searchParams.delete('s');
            }

            // Update filter parameters
            Object.keys(this.currentFilters).forEach(key => {
                if (key === 'context') {
                    // Always keep context parameter in URL for view switching
                    url.searchParams.set(key, this.currentFilters[key]);
                } else if (key !== 'search' && this.currentFilters[key] !== 'all') {
                    url.searchParams.set(key, this.currentFilters[key]);
                } else if (key !== 'search') {
                    url.searchParams.delete(key);
                }
            });
            
            // Ensure tab and page parameters are preserved if they were present
            if (currentTab) {
                url.searchParams.set('tab', currentTab);
            }
            if (currentPage) {
                url.searchParams.set('page', currentPage);
            }

            // Update browser history
            window.history.replaceState(
                { filters: this.currentFilters }, 
                '', 
                url.toString()
            );
        }

        /**
         * Handle browser back/forward button
         * 
         * @param {Object} state History state
         */
        handlePopState(state) {
            if (state && state.filters) {
                this.currentFilters = state.filters;
                this.updateFormFromFilters();
                this.performFilteredSearch();
            }
        }

        /**
         * Update form elements from current filters
         */
        updateFormFromFilters() {
            this.searchInput.val(this.currentFilters.search || '');
            $('#context-filter').val(this.currentFilters.context || 'all');
            $('#group-filter').val(this.currentFilters.group || 'all');
            $('#type-filter').val(this.currentFilters.field_type || 'all');
            $('#status-filter').val(this.currentFilters.status || 'all');
            $('#required-filter').val(this.currentFilters.required || 'all');
        }

        /**
         * Handle status toggle
         * 
         * @param {jQuery} $button Status toggle button
         */
        handleStatusToggle($button) {
            const fieldId = $button.data('field-id');
            const nonce = $button.data('nonce');

            // Debug 1: Confirm initial button and data attributes
            console.log('handleStatusToggle: Initializing for button:', $button[0]);
            console.log('handleStatusToggle: fieldId:', fieldId);
            console.log('handleStatusToggle: nonce:', nonce);
            console.log('handleStatusToggle: Button disabled status BEFORE AJAX:', $button.prop('disabled'));

            $button.prop('disabled', true);

            $.ajax({
                url: b2bskCustomFields.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'b2bsk_toggle_field_status',
                    field_id: fieldId,
                    nonce: nonce
                },
                success: (response) => {
                    // Debug 2: Confirm AJAX response
                    console.log('handleStatusToggle: AJAX success response:', response);

                    if (response.success) {
                        // Debug 3: Confirm response data for UI update
                        console.log('handleStatusToggle: Response data for UI update:', response.data);
                        console.log('handleStatusToggle: Current button classes BEFORE update:', $button.attr('class'));
                        console.log('handleStatusToggle: Current button text BEFORE update:', $button.text());

                        $button.removeClass('b2bsk-status-enabled b2bsk-status-disabled')
                               .addClass(response.data.status_class)
                               .text(response.data.status_text);

                        // Debug 4: Verify DOM updates AFTER manipulation
                        console.log('handleStatusToggle: Button classes AFTER update:', $button.attr('class'));
                        console.log('handleStatusToggle: Button text AFTER update:', $button.text());
                    } else {
                        // Debug 5: Log specific error message from server if available
                        console.error('handleStatusToggle: AJAX request failed (server-side):', response.data.message || 'Unknown error', response);
                        alert('Request failed: ' + (response.data.message || 'Unknown error'));
                    }
                },
                error: (jqXHR, textStatus, errorThrown) => {
                    // Debug 6: Log detailed AJAX error
                    console.error('handleStatusToggle: AJAX request failed (client-side):', textStatus, errorThrown, jqXHR);
                    alert('Request failed. Please check your connection and try again.');
                },
                complete: () => {
                    $button.prop('disabled', false);
                    // Debug 7: Confirm button re-enabled
                    console.log('handleStatusToggle: Button disabled status AFTER AJAX complete:', $button.prop('disabled'));
                    console.log('handleStatusToggle: AJAX request complete.');
                }
            });
        }

        /**
         * Handle field duplication
         * 
         * @param {jQuery} $button Duplicate button
         */
        handleFieldDuplicate($button) {
            const fieldId = $button.data('field-id');
            const nonce = $button.data('nonce');
            
            if (confirm(b2bskCustomFields.strings.confirmDuplicate || 'Duplicate this field?')) {
                $.ajax({
                    url: b2bskCustomFields.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'b2bsk_duplicate_field',
                        field_id: fieldId,
                        nonce: nonce
                    },
                    success: (response) => {
                        if (response.success) {
                            // Refresh the table
                            this.performFilteredSearch();
                            this.showSuccess(response.data.message);
                        } else {
                            this.showError(response.data.message);
                        }
                    }
                });
            }
        }

        /**
         * Show loading state
         */
        showLoadingState() {
            $('.wp-list-table').addClass('b2bsk-loading');
            this.searchInput.prop('disabled', true);
            this.filterSelects.prop('disabled', true);
        }

        /**
         * Hide loading state
         */
        hideLoadingState() {
            $('.wp-list-table').removeClass('b2bsk-loading');
            this.searchInput.prop('disabled', false);
            this.filterSelects.prop('disabled', false);
        }

        /**
         * Show error message
         * 
         * @param {string} message Error message
         */
        showError(message) {
            // Simple error display - could be enhanced with proper UI notifications
            console.error('B2BSK Field List Error:', message);
        }

        /**
         * Show success message
         * 
         * @param {string} message Success message
         */
        showSuccess(message) {
            // Simple success display - could be enhanced with proper UI notifications
            console.log('B2BSK Field List Success:', message);
        }
    }

    /**
     * Initialize when document is ready
     */
    $(document).ready(() => {
        // Initialize only on the legacy CPT page and the unified "all" tab
        const urlParams = new URLSearchParams(window.location.search);
        
        // Debug: Log all URL parameters
        console.log('admin-field-list.js: Current URL:', window.location.href);
        console.log('admin-field-list.js: URL params:', Object.fromEntries(urlParams));
        
        const isLegacyPage = $('body').hasClass('edit-php') && 
                           urlParams.get('post_type') === 'b2bsk_custom_field';
        const isUnifiedAllTab = urlParams.get('page') === 'b2bsk-custom-fields' &&
                              (urlParams.get('tab') === 'all' || !urlParams.get('tab')); // Default tab is 'all'
        
        // Explicitly avoid initialization on other tabs
        const isGroupsTab = urlParams.get('page') === 'b2bsk-custom-fields' &&
                           urlParams.get('tab') === 'groups';
        const isMigrationTab = urlParams.get('page') === 'b2bsk-custom-fields' &&
                              urlParams.get('tab') === 'migration';
        
        // Debug: Log all conditions
        console.log('admin-field-list.js: isLegacyPage:', isLegacyPage);
        console.log('admin-field-list.js: isUnifiedAllTab:', isUnifiedAllTab);
        console.log('admin-field-list.js: isGroupsTab:', isGroupsTab);
        console.log('admin-field-list.js: isMigrationTab:', isMigrationTab);
        
        if ((isLegacyPage || isUnifiedAllTab) && !isGroupsTab && !isMigrationTab) {
            console.log('B2BSK: Initializing FieldListManager on tab:', urlParams.get('tab') || 'default');
            new FieldListManager();
        } else {
            console.log('B2BSK: NOT initializing FieldListManager. Page:', urlParams.get('page'), 'Tab:', urlParams.get('tab'), 'isGroupsTab:', isGroupsTab);
        }
    });

})(jQuery);
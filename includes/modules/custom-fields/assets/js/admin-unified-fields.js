/**
 * Unified Custom Fields Admin Interface JavaScript
 * 
 * Handles tab navigation, search, filtering, and enhanced interactions
 * for the consolidated custom fields management interface.
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Assets
 */

(function($) {
    'use strict';

    /**
     * Unified Fields Manager Class
     */
    class B2BSKUnifiedFieldsManager {
        
        constructor() {
            this.currentTab = b2bskUnifiedFields.currentTab || 'all';
            this.searchTimer = null;
            this.currentFilters = {};
            
            this.init();
        }
        
        /**
         * Initialize the unified interface
         */
        init() {
            this.bindTabNavigation();
            this.bindSearchAndFilters();
            this.bindQuickFilters();
            this.bindFieldActions();
            this.bindBulkActions();
            this.initKeyboardNavigation();
            this.initURLStateManagement();
            
            // Tab-specific initialization
            this.initTabSpecificFeatures();
            
            // Initialize on page load
            $(document).trigger('b2bsk_unified_fields_init', [this]);
        }
        
        /**
         * Bind tab navigation events
         */
        bindTabNavigation() {
            // Only bind to tab navigation within the unified interface, not global nav-tabs
            // This prevents interference with context tabs in Field Groups tab
            $('.b2bsk-unified-nav .b2bsk-tab').on('click', (e) => {
                // Let the browser handle the navigation
                // Server-side tabs reload the page with new content
            });
            
            // Prevent form submission on tab key in search
            $('#b2bsk-field-search').on('keydown', (e) => {
                if (e.key === 'Tab') {
                    return; // Allow normal tab behavior
                }
                if (e.key === 'Enter') {
                    e.preventDefault();
                    this.performSearch();
                }
            });
        }
        
        /**
         * Bind search and filter events
         */
        bindSearchAndFilters() {
            // Search with debouncing - DISABLED to prevent conflict with admin-unified-filtering.js
            // $('#b2bsk-field-search').on('input', (e) => {
            //     clearTimeout(this.searchTimer);
            //     this.searchTimer = setTimeout(() => {
            //         this.performSearch($(e.target).val());
            //     }, 300);
            // });
            
            // Search submit button - DISABLED
            // $('.b2bsk-search-submit').on('click', (e) => {
            //     e.preventDefault();
            //     this.performSearch($('#b2bsk-field-search').val());
            // });
            
            // Filter dropdowns
            $('.b2bsk-filter-select').on('change', (e) => {
                this.handleFilterChange($(e.target));
            });
            
            // Clear filters
            $('.b2bsk-clear-filters').on('click', (e) => {
                e.preventDefault();
                this.clearAllFilters();
            });
        }
        
        /**
         * Bind quick filter buttons
         */
        bindQuickFilters() {
            $(document).on('click', '.b2bsk-quick-filter', (e) => {
                e.preventDefault();
                this.handleQuickFilter($(e.currentTarget));
            });
            
            $(document).on('click', '.b2bsk-clear-all-filters', (e) => {
                e.preventDefault();
                this.clearAllFilters();
            });
        }
        
        /**
         * Bind field-specific actions
         */
        bindFieldActions() {
            // Status toggles
            $(document).on('click', '.b2bsk-status-toggle', (e) => {
                e.preventDefault();
                this.handleStatusToggle($(e.currentTarget));
            });
            
            // Field duplication
            $(document).on('click', '.b2bsk-duplicate-field', (e) => {
                e.preventDefault();
                this.handleFieldDuplicate($(e.currentTarget));
            });
            
            // Field deletion with confirmation
            $(document).on('click', '.submitdelete', (e) => {
                if (!confirm(b2bskUnifiedFields.strings.confirmDelete)) {
                    e.preventDefault();
                }
            });
        }
        
        /**
         * Bind bulk actions
         */
        bindBulkActions() {
            // Custom bulk actions that require AJAX
            $('select[name="action"], select[name="action2"]').on('change', (e) => {
                const action = $(e.target).val();
                if (this.isCustomBulkAction(action)) {
                    $(e.target).closest('form').off('submit').on('submit', (submitEvent) => {
                        submitEvent.preventDefault();
                        this.handleCustomBulkAction(action);
                    });
                }
            });
        }
        
        /**
         * Initialize keyboard navigation
         */
        initKeyboardNavigation() {
            // Tab navigation with arrow keys - only for unified interface tabs
            $('.b2bsk-unified-nav .b2bsk-tab').on('keydown', (e) => {
                const $tabs = $('.b2bsk-unified-nav .b2bsk-tab');
                const currentIndex = $tabs.index(e.target);
                let newIndex = currentIndex;
                
                switch (e.key) {
                    case 'ArrowLeft':
                        newIndex = Math.max(0, currentIndex - 1);
                        break;
                    case 'ArrowRight':
                        newIndex = Math.min($tabs.length - 1, currentIndex + 1);
                        break;
                    case 'Home':
                        newIndex = 0;
                        break;
                    case 'End':
                        newIndex = $tabs.length - 1;
                        break;
                    case 'Enter':
                    case ' ':
                        e.preventDefault();
                        window.location.href = $(e.target).attr('href');
                        return;
                    default:
                        return;
                }
                
                if (newIndex !== currentIndex) {
                    e.preventDefault();
                    $tabs.attr('tabindex', '-1');
                    const $newTab = $tabs.eq(newIndex);
                    $newTab.attr('tabindex', '0').focus();
                }
            });
            
            // Escape key to clear filters
            $(document).on('keydown', (e) => {
                if (e.key === 'Escape') {
                    if ($('#b2bsk-field-search').is(':focus') && $('#b2bsk-field-search').val()) {
                        $('#b2bsk-field-search').val('').trigger('input');
                    }
                }
            });
        }
        
        /**
         * Initialize URL state management
         */
        initURLStateManagement() {
            // Parse current URL parameters
            this.parseURLFilters();
            
            // Handle browser back/forward
            $(window).on('popstate', (e) => {
                if (e.originalEvent.state && e.originalEvent.state.filters) {
                    this.currentFilters = e.originalEvent.state.filters;
                    this.updateFormFromFilters();
                    this.performSearch();
                }
            });
        }
        
        /**
         * Initialize tab-specific features
         */
        initTabSpecificFeatures() {
            switch (this.currentTab) {
                case 'all':
                    this.initAllFieldsTab();
                    break;
                case 'groups':
                    this.initGroupsTab();
                    break;
                case 'migration':
                    this.initMigrationTab();
                    break;
            }
        }
        
        /**
         * Initialize All Fields tab features
         */
        initAllFieldsTab() {
            // Sortable functionality
            if ($.fn.sortable && $('.wp-list-table tbody').length) {
                $('.wp-list-table tbody').sortable({
                    items: 'tr',
                    handle: '.b2bsk-sort-handle',
                    placeholder: 'ui-sortable-placeholder',
                    update: (event, ui) => {
                        this.handleFieldReorder();
                    }
                });
            }
            
            // Enhanced list table features
            this.initEnhancedListTable();
        }
        
        /**
         * Initialize Groups tab features
         */
        initGroupsTab() {
            // Delegate to existing group management if available
            if (typeof GroupManagement !== 'undefined') {
                // Group management is already initialized
                return;
            }
            
            // Basic group functionality fallback
            this.initBasicGroupFeatures();
        }
        
        /**
         * Initialize Migration tab features
         */
        initMigrationTab() {
            // Migration-specific functionality
            this.bindMigrationActions();
        }
        
        /**
         * Initialize enhanced list table features
         */
        initEnhancedListTable() {
            // Row actions enhancement
            $('.row-actions a').on('click', function(e) {
                if ($(this).hasClass('submitdelete')) {
                    // Already handled by bindFieldActions
                    return;
                }
            });
            
            // Checkbox selection management
            this.initCheckboxSelection();
        }
        
        /**
         * Initialize checkbox selection
         */
        initCheckboxSelection() {
            // Select all functionality
            $('thead .check-column input[type="checkbox"], tfoot .check-column input[type="checkbox"]').on('change', function() {
                const isChecked = $(this).prop('checked');
                $('tbody .check-column input[type="checkbox"]').prop('checked', isChecked);
            });
            
            // Individual checkbox management
            $('tbody').on('change', '.check-column input[type="checkbox"]', function() {
                const totalCheckboxes = $('tbody .check-column input[type="checkbox"]').length;
                const checkedCheckboxes = $('tbody .check-column input[type="checkbox"]:checked').length;
                
                const selectAllCheckbox = $('thead .check-column input[type="checkbox"], tfoot .check-column input[type="checkbox"]');
                
                if (checkedCheckboxes === 0) {
                    selectAllCheckbox.prop('checked', false).prop('indeterminate', false);
                } else if (checkedCheckboxes === totalCheckboxes) {
                    selectAllCheckbox.prop('checked', true).prop('indeterminate', false);
                } else {
                    selectAllCheckbox.prop('checked', false).prop('indeterminate', true);
                }
            });
        }
        
        /**
         * Perform search with current parameters
         */
        performSearch(query) {
            if (this.currentTab !== 'all') {
                // Only search in All Fields tab
                return;
            }
            
            const searchQuery = query !== undefined ? query : $('#b2bsk-field-search').val();
            
            // Update current filters
            this.currentFilters.search = searchQuery;
            this.parseFormFilters();
            
            // Show loading state
            this.showLoadingState();
            
            // Prepare AJAX data
            const data = {
                action: 'b2bsk_unified_search',
                nonce: b2bskUnifiedFields.nonces.search,
                query: searchQuery,
                tab: this.currentTab,
                filters: JSON.stringify(this.currentFilters)
            };
            
            // Perform AJAX request
            $.post(b2bskUnifiedFields.ajaxUrl, data)
                .done((response) => {
                    if (response.success) {
                        this.updateSearchResults(response.data);
                        this.updateURL();
                    } else {
                        this.showError(response.data.message || b2bskUnifiedFields.strings.error);
                    }
                })
                .fail(() => {
                    this.showError('Search request failed. Please try again.');
                })
                .always(() => {
                    this.hideLoadingState();
                });
        }
        
        /**
         * Handle filter changes
         */
        handleFilterChange($select) {
            this.parseFormFilters();
            this.performSearch();
        }
        
        /**
         * Handle quick filter button clicks
         */
        handleQuickFilter($button) {
            const filterData = $button.data('filter');
            
            if (!filterData || typeof filterData !== 'object') {
                return;
            }
            
            // Clear current filters
            this.currentFilters = {
                search: '',
                context: 'all',
                status: 'all',
                group: 'all',
                field_type: 'all',
                required: 'all'
            };
            
            // Apply quick filter
            Object.keys(filterData).forEach(key => {
                if (this.currentFilters.hasOwnProperty(key)) {
                    this.currentFilters[key] = filterData[key];
                }
            });
            
            // Update form elements
            this.updateFormFromFilters();
            
            // Update button states
            $('.b2bsk-quick-filter').removeClass('button-primary').addClass('button-secondary');
            $button.removeClass('button-secondary').addClass('button-primary');
            
            // Perform search
            this.performSearch();
        }
        
        /**
         * Clear all filters
         */
        clearAllFilters() {
            // Reset form elements
            $('#b2bsk-field-search').val('');
            $('.b2bsk-filter-select').val('all');
            
            // Reset quick filter buttons
            $('.b2bsk-quick-filter').removeClass('button-primary').addClass('button-secondary');
            
            // Reset filters object
            this.currentFilters = {
                search: '',
                context: 'all',
                status: 'all',
                group: 'all',
                field_type: 'all',
                required: 'all'
            };
            
            // Perform search
            this.performSearch();
        }
        
        /**
         * Handle status toggle
         */
        handleStatusToggle($button) {
            const fieldId = $button.data('field-id');
            const nonce = $button.data('nonce');
            
            if (!fieldId || !nonce) {
                return;
            }
            
            // Show loading state
            $button.prop('disabled', true);
            
            const data = {
                action: 'b2bsk_unified_field_action',
                field_action: 'toggle_status',
                field_id: fieldId,
                nonce: nonce
            };
            
            $.post(b2bskUnifiedFields.ajaxUrl, data)
                .done((response) => {
                    if (response.success) {
                        $button.removeClass('b2bsk-status-enabled b2bsk-status-disabled')
                               .addClass(response.data.status_class)
                               .text(response.data.status_text);
                        this.showSuccess('Field status updated successfully.');
                    } else {
                        this.showError(response.data.message || 'Failed to update field status.');
                    }
                })
                .fail(() => {
                    this.showError('Request failed. Please try again.');
                })
                .always(() => {
                    $button.prop('disabled', false);
                });
        }
        
        /**
         * Handle field duplication
         */
        handleFieldDuplicate($button) {
            const fieldId = $button.data('field-id');
            const nonce = $button.data('nonce');
            
            if (!fieldId || !nonce) {
                return;
            }
            
            if (!confirm(b2bskUnifiedFields.strings.confirmDuplicate)) {
                return;
            }
            
            const data = {
                action: 'b2bsk_unified_field_action',
                field_action: 'duplicate',
                field_id: fieldId,
                nonce: nonce
            };
            
            $.post(b2bskUnifiedFields.ajaxUrl, data)
                .done((response) => {
                    if (response.success) {
                        this.showSuccess(response.data.message || 'Field duplicated successfully.');
                        // Refresh the table
                        this.performSearch();
                    } else {
                        this.showError(response.data.message || 'Failed to duplicate field.');
                    }
                })
                .fail(() => {
                    this.showError('Request failed. Please try again.');
                });
        }
        
        /**
         * Handle field reordering
         */
        handleFieldReorder() {
            const fieldOrder = [];
            $('.wp-list-table tbody tr').each(function() {
                const fieldId = $(this).find('input[type="checkbox"]').val();
                if (fieldId) {
                    fieldOrder.push(fieldId);
                }
            });
            
            if (fieldOrder.length === 0) {
                return;
            }
            
            const data = {
                action: 'b2bsk_unified_field_action',
                field_action: 'reorder',
                field_order: fieldOrder,
                nonce: b2bskUnifiedFields.nonces.bulk
            };
            
            $.post(b2bskUnifiedFields.ajaxUrl, data)
                .done((response) => {
                    if (response.success) {
                        this.showSuccess('Field order updated successfully.');
                    } else {
                        this.showError(response.data.message || 'Failed to update field order.');
                    }
                })
                .fail(() => {
                    this.showError('Request failed. Please try again.');
                });
        }
        
        /**
         * Check if bulk action is custom (requires AJAX)
         */
        isCustomBulkAction(action) {
            const customActions = [
                'bulk-assign-group',
                'bulk-remove-group', 
                'bulk-export'
            ];
            return customActions.includes(action);
        }
        
        /**
         * Handle custom bulk actions
         */
        handleCustomBulkAction(action) {
            const selectedFields = this.getSelectedFields();
            
            if (selectedFields.length === 0) {
                alert('Please select fields to perform bulk actions.');
                return;
            }
            
            switch (action) {
                case 'bulk-assign-group':
                    this.showGroupAssignmentModal(selectedFields);
                    break;
                case 'bulk-remove-group':
                    this.handleBulkRemoveFromGroup(selectedFields);
                    break;
                case 'bulk-export':
                    this.handleBulkExport(selectedFields);
                    break;
            }
        }
        
        /**
         * Get selected field IDs
         */
        getSelectedFields() {
            const selectedFields = [];
            $('tbody .check-column input[type="checkbox"]:checked').each(function() {
                selectedFields.push($(this).val());
            });
            return selectedFields;
        }
        
        /**
         * Show group assignment modal
         */
        showGroupAssignmentModal(fieldIds) {
            // This would typically show a modal for group selection
            // For now, use a simple prompt
            const groupName = prompt('Enter group name to assign selected fields to:');
            if (groupName) {
                this.handleBulkGroupAssignment(fieldIds, groupName);
            }
        }
        
        /**
         * Handle bulk group assignment
         */
        handleBulkGroupAssignment(fieldIds, groupName) {
            const data = {
                action: 'b2bsk_unified_bulk_action',
                bulk_action: 'assign_group',
                field_ids: fieldIds,
                group_name: groupName,
                nonce: b2bskUnifiedFields.nonces.bulk
            };
            
            $.post(b2bskUnifiedFields.ajaxUrl, data)
                .done((response) => {
                    if (response.success) {
                        this.showSuccess(response.data.message);
                        this.performSearch(); // Refresh table
                    } else {
                        this.showError(response.data.message || 'Failed to assign fields to group.');
                    }
                })
                .fail(() => {
                    this.showError('Request failed. Please try again.');
                });
        }
        
        /**
         * Handle bulk remove from group
         */
        handleBulkRemoveFromGroup(fieldIds) {
            if (!confirm('Remove selected fields from their groups?')) {
                return;
            }
            
            const data = {
                action: 'b2bsk_unified_bulk_action',
                bulk_action: 'remove_from_group',
                field_ids: fieldIds,
                nonce: b2bskUnifiedFields.nonces.bulk
            };
            
            $.post(b2bskUnifiedFields.ajaxUrl, data)
                .done((response) => {
                    if (response.success) {
                        this.showSuccess(response.data.message);
                        this.performSearch(); // Refresh table
                    } else {
                        this.showError(response.data.message || 'Failed to remove fields from groups.');
                    }
                })
                .fail(() => {
                    this.showError('Request failed. Please try again.');
                });
        }
        
        /**
         * Handle bulk CSV export
         */
        handleBulkExport(fieldIds) {
            const data = {
                action: 'b2bsk_unified_bulk_action',
                bulk_action: 'export_csv',
                field_ids: fieldIds,
                nonce: b2bskUnifiedFields.nonces.bulk
            };
            
            // Create a temporary form to download the CSV
            const form = $('<form>', {
                method: 'post',
                action: b2bskUnifiedFields.ajaxUrl,
                style: 'display: none;'
            });
            
            // Add data fields
            Object.keys(data).forEach(key => {
                if (key === 'field_ids') {
                    data[key].forEach(id => {
                        form.append($('<input>', { type: 'hidden', name: 'field_ids[]', value: id }));
                    });
                } else {
                    form.append($('<input>', { type: 'hidden', name: key, value: data[key] }));
                }
            });
            
            $('body').append(form);
            form.submit();
            form.remove();
            
            this.showSuccess('CSV export started. Download should begin shortly.');
        }
        
        /**
         * Initialize basic group features
         */
        initBasicGroupFeatures() {
            // Basic group management functionality
            $('.b2bsk-create-group-btn').on('click', (e) => {
                e.preventDefault();
                const groupName = prompt('Enter group name:');
                if (groupName) {
                    this.createGroup(groupName);
                }
            });
        }
        
        /**
         * Create a new group
         */
        createGroup(groupName) {
            const data = {
                action: 'b2bsk_unified_group_action',
                group_action: 'create',
                group_name: groupName,
                nonce: b2bskUnifiedFields.nonces.group
            };
            
            $.post(b2bskUnifiedFields.ajaxUrl, data)
                .done((response) => {
                    if (response.success) {
                        this.showSuccess('Group created successfully.');
                        // Reload page to show new group
                        window.location.reload();
                    } else {
                        this.showError(response.data.message || 'Failed to create group.');
                    }
                })
                .fail(() => {
                    this.showError('Request failed. Please try again.');
                });
        }
        
        /**
         * Bind migration-specific actions
         */
        bindMigrationActions() {
            $('.b2bsk-start-migration').on('click', (e) => {
                e.preventDefault();
                if (confirm(b2bskUnifiedFields.strings.confirmMigration)) {
                    this.startMigration();
                }
            });
        }
        
        /**
         * Start migration process
         */
        startMigration() {
            const data = {
                action: 'b2bsk_unified_migration_action',
                migration_action: 'start',
                nonce: b2bskUnifiedFields.nonces.migration
            };
            
            $.post(b2bskUnifiedFields.ajaxUrl, data)
                .done((response) => {
                    if (response.success) {
                        this.showSuccess('Migration started successfully.');
                        // Redirect or reload as needed
                        if (response.data.redirect) {
                            window.location.href = response.data.redirect;
                        }
                    } else {
                        this.showError(response.data.message || 'Failed to start migration.');
                    }
                })
                .fail(() => {
                    this.showError('Request failed. Please try again.');
                });
        }
        
        /**
         * Update search results
         */
        updateSearchResults(data) {
            if (data.html) {
                $('.wp-list-table').replaceWith(data.html);
                this.initEnhancedListTable();
            }
            
            if (data.total !== undefined) {
                this.updateResultsInfo(data.total, data.query);
            }
        }
        
        /**
         * Update results information
         */
        updateResultsInfo(total, query) {
            let message = '';
            
            if (query) {
                message = `Found ${total} field(s) matching "${query}"`;
            } else if (this.hasActiveFilters()) {
                message = `Found ${total} field(s) with current filters`;
            }
            
            if (message) {
                let $resultsInfo = $('.b2bsk-results-info');
                if ($resultsInfo.length === 0) {
                    $resultsInfo = $('<div class="b2bsk-results-info"></div>');
                    $('.b2bsk-field-search-filters').after($resultsInfo);
                }
                $resultsInfo.text(message).show();
            } else {
                $('.b2bsk-results-info').hide();
            }
        }
        
        /**
         * Parse URL filters
         */
        parseURLFilters() {
            const params = new URLSearchParams(window.location.search);
            
            this.currentFilters = {
                search: params.get('s') || '',
                context: params.get('context') || 'all',
                status: params.get('status') || 'all',
                group: params.get('group') || 'all',
                field_type: params.get('field_type') || 'all',
                required: params.get('required') || 'all'
            };
        }
        
        /**
         * Parse form filters
         */
        parseFormFilters() {
            this.currentFilters = {
                search: $('#b2bsk-field-search').val() || '',
                context: $('#context-filter').val() || 'all',
                status: $('#status-filter').val() || 'all',
                group: $('#group-filter').val() || 'all',
                field_type: $('#type-filter').val() || 'all',
                required: $('#required-filter').val() || 'all'
            };
        }
        
        /**
         * Update form from filters
         */
        updateFormFromFilters() {
            $('#b2bsk-field-search').val(this.currentFilters.search || '');
            $('#context-filter').val(this.currentFilters.context || 'all');
            $('#status-filter').val(this.currentFilters.status || 'all');
            $('#group-filter').val(this.currentFilters.group || 'all');
            $('#type-filter').val(this.currentFilters.field_type || 'all');
            $('#required-filter').val(this.currentFilters.required || 'all');
        }
        
        /**
         * Check if there are active filters
         */
        hasActiveFilters() {
            return (
                this.currentFilters.context !== 'all' ||
                this.currentFilters.status !== 'all' ||
                this.currentFilters.group !== 'all' ||
                this.currentFilters.field_type !== 'all' ||
                this.currentFilters.required !== 'all'
            );
        }
        
        /**
         * Update URL with current state
         */
        updateURL() {
            const url = new URL(window.location);
            
            // Preserve essential parameters
            const currentTab = url.searchParams.get('tab') || this.currentTab;
            const currentPage = url.searchParams.get('page');
            
            // Update search parameters
            Object.keys(this.currentFilters).forEach(key => {
                if (key === 'search') {
                    if (this.currentFilters[key]) {
                        url.searchParams.set('s', this.currentFilters[key]);
                    } else {
                        url.searchParams.delete('s');
                    }
                } else {
                    if (this.currentFilters[key] !== 'all') {
                        url.searchParams.set(key, this.currentFilters[key]);
                    } else {
                        url.searchParams.delete(key);
                    }
                }
            });
            
            // Ensure tab and page parameters are preserved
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
         * Show loading state
         */
        showLoadingState() {
            $('.wp-list-table').addClass('b2bsk-loading');
            $('#b2bsk-field-search').prop('disabled', true);
            $('.b2bsk-filter-select').prop('disabled', true);
        }
        
        /**
         * Hide loading state
         */
        hideLoadingState() {
            $('.wp-list-table').removeClass('b2bsk-loading');
            $('#b2bsk-field-search').prop('disabled', false);
            $('.b2bsk-filter-select').prop('disabled', false);
        }
        
        /**
         * Show success message
         */
        showSuccess(message) {
            this.showNotice(message, 'success');
        }
        
        /**
         * Show error message
         */
        showError(message) {
            this.showNotice(message, 'error');
        }
        
        /**
         * Show admin notice
         */
        showNotice(message, type = 'info') {
            const notice = $(`
                <div class="notice notice-${type} is-dismissible" style="display: none;">
                    <p>${message}</p>
                </div>
            `);
            
            $('.b2bsk-unified-fields-admin .wp-heading-inline').after(notice);
            notice.slideDown();
            
            // Auto-dismiss after 5 seconds
            setTimeout(() => {
                notice.slideUp(() => notice.remove());
            }, 5000);
            
            // Manual dismiss
            notice.on('click', '.notice-dismiss', () => {
                notice.slideUp(() => notice.remove());
            });
        }
    }
    
    /**
     * Initialize when document is ready
     */
    $(document).ready(() => {
        // Only initialize on the unified custom fields page
        if ($('.b2bsk-unified-fields-admin').length) {
            window.B2BSKUnifiedFieldsManager = new B2BSKUnifiedFieldsManager();
        }
    });

})(jQuery);
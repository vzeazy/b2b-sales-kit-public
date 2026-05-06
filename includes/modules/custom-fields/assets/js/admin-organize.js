/**
 * B2BSK Organize Manager - Clean drag-and-drop field organization
 * 
 * Reuses proven patterns from admin-field-sorting.js
 * Integrates with unified filtering system
 * Provides optimized batch operations
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Assets
 */

(function($) {
    'use strict';

    class B2BSK_OrganizeManager {
        constructor() {
            this.state = {
                context: 'registration',
                filters: {
                    search: '',
                    field_type: 'all',
                    required: 'all', 
                    status: 'all'
                }
            };
            
            this.leftPanel = null;
            this.rightPanel = null;
            this.isProcessing = false;
            this.pendingOperations = [];
            this.operationTimer = null;
            
            this.init();
        }
        
        init() {
            console.log('B2BSK: Organize manager initializing...');
            
            if (!this.bindElements()) {
                console.error('B2BSK: Failed to bind elements, retrying in 1 second...');
                // Retry after a short delay in case the DOM isn't ready
                setTimeout(() => {
                    console.log('B2BSK: Retrying organize manager initialization...');
                    this.init();
                }, 1000);
                return;
            }
            
            this.syncWithUnifiedState();
            this.initializeSortables();
            this.bindEvents();
            this.updateUI({});
            
            console.log('B2BSK: Organize manager ready');
        }
        
        bindElements() {
            this.leftPanel = $('#ungrouped-sortable');
            this.rightPanel = $('#groups-panel');
            
            console.log('B2BSK: Looking for organize elements...');
            console.log('B2BSK: Left panel found:', this.leftPanel.length > 0);
            console.log('B2BSK: Right panel found:', this.rightPanel.length > 0);
            
            // Also check for organize container
            const organizeContainer = $('.b2bsk-organize-container');
            console.log('B2BSK: Organize container found:', organizeContainer.length > 0);
            
            if (!this.leftPanel.length && !this.rightPanel.length && !organizeContainer.length) {
                console.error('B2BSK: No organize elements found. Page may not be ready or organize tab not loaded.');
                return false;
            }
            
            if (!this.leftPanel.length) {
                console.warn('B2BSK: Left panel (ungrouped fields) not found, but continuing...');
            }
            
            if (!this.rightPanel.length) {
                console.warn('B2BSK: Right panel (groups) not found, but continuing...');
            }
            
            return true;
        }
        
        /**
         * Sync with unified filtering system state
         */
        syncWithUnifiedState() {
            // Get state from unified filtering system if available
            if (window.b2bskUnifiedFiltering && typeof window.b2bskUnifiedFiltering.getState === 'function') {
                try {
                    const unifiedState = window.b2bskUnifiedFiltering.getState();
                    if (unifiedState) {
                        this.state.context = unifiedState.context || 'registration';
                        this.state.filters = {...unifiedState.filters};
                        
                        console.log('B2BSK: Synced with unified state:', this.state);
                        return;
                    }
                } catch (error) {
                    console.warn('B2BSK: Error syncing with unified filtering:', error);
                }
            }
            
            // Fallback: get state from URL parameters and form elements
            const urlParams = new URLSearchParams(window.location.search);
            
            // Get context from URL
            this.state.context = urlParams.get('context') || 'registration';
            
            // Get filters from URL and form elements
            this.state.filters = {
                search: urlParams.get('s') || '',
                field_type: urlParams.get('field_type') || 'all',
                required: urlParams.get('required') || 'all',
                status: urlParams.get('status') || 'all'
            };
            
            console.log('B2BSK: Using fallback state sync:', this.state);
        }
        
        /**
         * Initialize sortables - reuse proven patterns from admin-field-sorting.js
         */
        initializeSortables() {
            console.log('B2BSK: Initializing sortables...');
            
            // Check if jQuery UI sortable is available
            if (!$.fn.sortable) {
                console.error('B2BSK: jQuery UI sortable not available');
                return;
            }
            
            // Destroy existing sortables
            if (this.leftPanel.length && this.leftPanel.hasClass('ui-sortable')) {
                this.leftPanel.sortable('destroy');
                console.log('B2BSK: Destroyed existing left panel sortable');
            }
            
            $('.b2bsk-group-fields').each(function() {
                if ($(this).hasClass('ui-sortable')) {
                    $(this).sortable('destroy');
                }
            });
            console.log('B2BSK: Destroyed existing group sortables');
            
            // Initialize left panel sortable only if it exists
            if (this.leftPanel.length > 0) {
                console.log('B2BSK: Initializing left panel sortable');
                this.leftPanel.sortable({
                items: '.b2bsk-organize-field',
                handle: '.b2bsk-sort-handle',
                connectWith: '.b2bsk-group-fields',
                placeholder: 'b2bsk-organize-placeholder',
                cursor: 'move',
                opacity: 0.8,
                tolerance: 'pointer',
                
                helper: (e, element) => {
                    // Maintain width during drag - proven pattern
                    const $original = element.children();
                    const $helper = element.clone();
                    $helper.children().each(function(index) {
                        $(this).width($original.eq(index).outerWidth());
                    });
                    return $helper;
                },
                
                start: (e, ui) => {
                    console.log('B2BSK: Started dragging ungrouped field:', ui.item.data('field-id'));
                    this.highlightDropZones(true);
                },
                
                stop: (e, ui) => {
                    console.log('B2BSK: Stopped dragging ungrouped field');
                    this.highlightDropZones(false);
                },
                
                update: (e, ui) => {
                    // Only handle if item is still in ungrouped area
                    if (ui.item.closest('#ungrouped-sortable').length) {
                        console.log('B2BSK: Reordered within ungrouped fields');
                        this.handleReorder(0); // 0 = ungrouped
                    }
                },
                
                remove: (e, ui) => {
                    console.log('B2BSK: Field removed from ungrouped');
                    this.handleFieldMove(ui.item);
                }
            });
                console.log('B2BSK: Left panel sortable initialized');
            } else {
                console.warn('B2BSK: Left panel not found, skipping sortable initialization');
            }
            
            // Initialize group field sortables
            const groupFields = $('.b2bsk-group-fields');
            if (groupFields.length > 0) {
                console.log('B2BSK: Initializing group field sortables, found', groupFields.length, 'groups');
                groupFields.sortable({
                items: '.b2bsk-organize-field',
                handle: '.b2bsk-sort-handle',
                connectWith: '#ungrouped-sortable, .b2bsk-group-fields',
                placeholder: 'b2bsk-organize-placeholder',
                cursor: 'move',
                opacity: 0.8,
                tolerance: 'pointer',
                
                helper: (e, element) => {
                    const $original = element.children();
                    const $helper = element.clone();
                    $helper.children().each(function(index) {
                        $(this).width($original.eq(index).outerWidth());
                    });
                    return $helper;
                },
                
                start: (e, ui) => {
                    const groupId = ui.item.closest('.b2bsk-group-container').data('group-id');
                    console.log('B2BSK: Started dragging group field:', ui.item.data('field-id'), 'from group:', groupId);
                    this.highlightDropZones(true);
                },
                
                stop: (e, ui) => {
                    console.log('B2BSK: Stopped dragging group field');
                    this.highlightDropZones(false);
                },
                
                update: (e, ui) => {
                    // Handle reorder within same group
                    const $container = ui.item.closest('.b2bsk-group-fields');
                    const groupId = $container.closest('.b2bsk-group-container').data('group-id');
                    
                    if (groupId) {
                        console.log('B2BSK: Reordered within group:', groupId);
                        this.handleReorder(groupId);
                    }
                },
                
                receive: (e, ui) => {
                    console.log('B2BSK: Field received in group');
                    this.handleFieldMove(ui.item);
                }
            });
                console.log('B2BSK: Group field sortables initialized');
            } else {
                console.warn('B2BSK: No group fields found, skipping group sortable initialization');
            }
            
            // Initialize group container sortables for reordering groups
            const $groupContainer = this.rightPanel.find('.b2bsk-panel-body');
            if ($groupContainer.length > 0) {
                console.log('B2BSK: Initializing group container sortable');
                $groupContainer.sortable({
                    items: '.b2bsk-group-container',
                    handle: '.b2bsk-group-drag-handle',
                    placeholder: 'b2bsk-group-placeholder',
                    cursor: 'move',
                    opacity: 0.8,
                    tolerance: 'pointer',
                    axis: 'y',
                    
                    start: (event, ui) => {
                        console.log('B2BSK: Started dragging group:', ui.item.data('group-id'));
                        ui.placeholder.height(ui.item.outerHeight());
                    },
                    
                    stop: (event, ui) => {
                        console.log('B2BSK: Stopped dragging group');
                        this.handleGroupReorder();
                    }
                });
                console.log('B2BSK: Group container sortable initialized');
            } else {
                console.warn('B2BSK: No group container found, skipping group sortable initialization');
            }
            
            console.log('B2BSK: Sortables initialization complete');
        }
        
        /**
         * Handle field reordering within a group/ungrouped
         */
        handleReorder(groupId) {
            if (this.isProcessing) return;
            
            let $container = groupId === 0 ? this.leftPanel : $(`.b2bsk-group-fields[data-group-id="${groupId}"]`);
            if (!$container.length) {
                // Find by parent container
                const $parentContainer = $(`[data-group-id="${groupId}"] .b2bsk-group-fields`);
                if ($parentContainer.length) {
                    $container = $parentContainer;
                } else {
                    console.error('B2BSK: Container not found for group:', groupId);
                    return;
                }
            }
            
            const fieldOrder = [];
            $container.find('.b2bsk-organize-field').each(function() {
                const fieldId = $(this).data('field-id');
                if (fieldId && fieldId !== 0) {
                    fieldOrder.push(parseInt(fieldId));
                }
            });
            
            if (fieldOrder.length === 0) {
                console.log('B2BSK: No fields to reorder');
                return;
            }
            
            console.log('B2BSK: Reordering group', groupId, 'with fields:', fieldOrder);
            
            // Add to pending operations
            this.pendingOperations.push({
                type: 'reorder',
                group_id: groupId,
                field_order: fieldOrder
            });
            
            // Process with delay to batch operations
            clearTimeout(this.operationTimer);
            this.operationTimer = setTimeout(() => {
                this.processPendingOperations();
            }, 300);
        }
        
        /**
         * Handle field moving between groups
         */
        handleFieldMove(fieldItem) {
            const fieldId = fieldItem.data('field-id');
            const $newContainer = fieldItem.closest('.b2bsk-group-fields, #ungrouped-sortable');
            
            let newGroupId = 0; // Default to ungrouped
            
            if ($newContainer.is('.b2bsk-group-fields')) {
                newGroupId = $newContainer.closest('.b2bsk-group-container').data('group-id');
            }
            
            console.log('B2BSK: Field', fieldId, 'moved to group:', newGroupId);
            
            // Update field's data attribute
            fieldItem.data('group-id', newGroupId);
            
            // Add assign operation
            this.pendingOperations.push({
                type: 'assign',
                field_id: fieldId,
                group_id: newGroupId
            });
            
            // Also reorder the target group
            this.handleReorder(newGroupId);
        }
        
        /**
         * Handle group reordering
         */
        handleGroupReorder() {
            if (this.isProcessing) return;
            
            const groupOrder = [];
            const context = this.state.context;
            
            this.rightPanel.find('.b2bsk-group-container').each(function() {
                const groupId = parseInt($(this).data('group-id'));
                if (groupId) {
                    groupOrder.push(groupId);
                }
            });
            
            if (groupOrder.length === 0) {
                console.warn('B2BSK: No groups to reorder');
                return;
            }
            
            console.log('B2BSK: Reordering groups:', groupOrder);
            
            this.isProcessing = true;
            
            // Get config from global or fallback
            const config = {
                ajaxurl: (typeof b2bskOrganize !== 'undefined' && b2bskOrganize.ajaxUrl) ? b2bskOrganize.ajaxUrl : 
                         (typeof b2bskGroupManagement !== 'undefined' && b2bskGroupManagement.ajaxurl) ? b2bskGroupManagement.ajaxurl :
                         ajaxurl || '/wp-admin/admin-ajax.php',
                nonce: (typeof b2bskOrganize !== 'undefined' && b2bskOrganize.groupManagementNonce) ? b2bskOrganize.groupManagementNonce :
                       (typeof b2bskGroupManagement !== 'undefined' && b2bskGroupManagement.nonce) ? b2bskGroupManagement.nonce :
                       $('input[name="b2bsk_group_management_nonce"]').val() || 'fallback-nonce'
            };
            
            console.log('B2BSK: Using config:', config);
            console.log('B2BSK: b2bskGroupManagement available:', typeof b2bskGroupManagement !== 'undefined');
            console.log('B2BSK: b2bskOrganize available:', typeof b2bskOrganize !== 'undefined');
            
            const postData = {
                action: 'b2bsk_update_group_order',
                nonce: config.nonce,
                group_order: groupOrder,
                context: context
            };
            
            console.log('B2BSK: Sending AJAX request:', postData);
            
            $.post(config.ajaxurl, postData)
            .done((response) => {
                console.log('B2BSK: AJAX response received:', response);
                if (response && response.success) {
                    console.log('B2BSK: Group order updated successfully');
                } else {
                    console.error('B2BSK: Failed to update group order:', response);
                    if (response && response.data && response.data.message) {
                        console.error('B2BSK: Error message:', response.data.message);
                    }
                }
            })
            .fail((xhr, status, error) => {
                console.error('B2BSK: Group reorder request failed:', {xhr, status, error});
                console.error('B2BSK: Response text:', xhr.responseText);
            })
            .always(() => {
                this.isProcessing = false;
            });
        }
        
        /**
         * Process pending operations in batch
         */
        processPendingOperations() {
            if (this.isProcessing || this.pendingOperations.length === 0) {
                return;
            }
            
            this.isProcessing = true;
            
            console.log('B2BSK: Processing batch operations:', this.pendingOperations);
            
            $.ajax({
                url: b2bskOrganize.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'b2bsk_batch_organize_fields',
                    nonce: b2bskOrganize.nonce,
                    operations: this.pendingOperations
                },
                success: (response) => {
                    console.log('B2BSK: Batch operations response:', response);
                    
                    if (response.success) {
                        this.updateUI(response.data);
                        this.showNotice('success', response.data.message || b2bskOrganize.strings.organized, 2000);
                    } else {
                        this.showNotice('error', response.data || b2bskOrganize.strings.error);
                        // Consider reverting UI changes
                    }
                },
                error: (xhr, status, error) => {
                    console.error('B2BSK: Batch operations error:', error);
                    this.showNotice('error', b2bskOrganize.strings.error);
                },
                complete: () => {
                    this.pendingOperations = [];
                    this.isProcessing = false;
                }
            });
        }
        
        /**
         * Update UI after successful operations
         */
        updateUI(data) {
            // Update order numbers
            this.updateOrderNumbers();
            
            // Update field counts
            this.updateFieldCounts();
            
            // Update drop zones visibility
            this.updateDropZones();
        }
        
        /**
         * Update order numbers display
         */
        updateOrderNumbers() {
            // Update ungrouped fields
            this.leftPanel.find('.b2bsk-organize-field').each((index, element) => {
                const $orderNum = $(element).find('.b2bsk-order-number');
                if ($orderNum.length) {
                    const newOrder = (index + 1) * 10;
                    $orderNum.text(newOrder);
                }
            });
            
            // Update grouped fields
            $('.b2bsk-group-fields').each(function() {
                $(this).find('.b2bsk-organize-field').each((index, element) => {
                    const $orderNum = $(element).find('.b2bsk-order-number');
                    if ($orderNum.length) {
                        const newOrder = (index + 1) * 10;
                        $orderNum.text(newOrder);
                    }
                });
            });
        }
        
        /**
         * Update field counts in headers
         */
        updateFieldCounts() {
            // Update ungrouped count
            const ungroupedCount = this.leftPanel.find('.b2bsk-organize-field').length;
            $('#ungrouped-count').text(`(${ungroupedCount})`);
            
            // Update group counts
            $('.b2bsk-group-container').each(function() {
                const $container = $(this);
                const groupCount = $container.find('.b2bsk-organize-field').length;
                $container.find('.b2bsk-panel-count').text(`(${groupCount})`);
            });
            
            // Update total groups count
            const totalGroups = $('.b2bsk-group-container').length;
            $('#groups-count').text(`(${totalGroups})`);
        }
        
        /**
         * Update drop zones visibility
         */
        updateDropZones() {
            // Show/hide ungrouped drop zone
            const ungroupedFields = this.leftPanel.find('.b2bsk-organize-field').length;
            const $ungroupedDropZone = $('#ungrouped-drop-zone');
            
            if (ungroupedFields === 0) {
                $ungroupedDropZone.show();
            } else {
                $ungroupedDropZone.hide();
            }
            
            // Show/hide group drop zones
            $('.b2bsk-group-container').each(function() {
                const $container = $(this);
                const fieldCount = $container.find('.b2bsk-organize-field').length;
                const $dropZone = $container.find('.b2bsk-drop-zone');
                
                if (fieldCount === 0) {
                    $dropZone.show();
                } else {
                    $dropZone.hide();
                }
            });
        }
        
        /**
         * Highlight drop zones during drag
         */
        highlightDropZones(highlight) {
            if (highlight) {
                $('.b2bsk-drop-zone').addClass('active');
                $('.b2bsk-group-fields').addClass('drop-target');
            } else {
                $('.b2bsk-drop-zone').removeClass('active');
                $('.b2bsk-group-fields').removeClass('drop-target');
            }
        }
        
        /**
         * Show notification message
         */
        showNotice(type, message, duration = 4000) {
            const notice = $(`
                <div class="notice notice-${type} is-dismissible b2bsk-organize-notice">
                    <p>${message}</p>
                </div>
            `);
            
            // Insert after page title
            const $target = $('.wrap h1, .wrap .wp-heading-inline').first();
            if ($target.length) {
                $target.after(notice);
            } else {
                $('.b2bsk-organize-wrapper').prepend(notice);
            }
            
            // Auto dismiss
            if (duration > 0) {
                setTimeout(() => {
                    notice.fadeOut(300, function() {
                        $(this).remove();
                    });
                }, duration);
            }
        }
        
        /**
         * Bind event handlers
         */
        bindEvents() {
            // Listen for unified filtering events
            $(document).on('b2bsk:context_changed', (e, context) => {
                console.log('B2BSK: Context changed to:', context);
                this.state.context = context;
                this.refresh();
            });
            
            $(document).on('b2bsk:filters_changed', (e, filters) => {
                console.log('B2BSK: Filters changed:', filters);
                this.state.filters = {...filters};
                this.refresh();
            });
            
            // Handle tab switches
            $(document).on('b2bsk:tab_switched', (e, tab) => {
                if (tab === 'organize') {
                    // Reinitialize if needed
                    this.refresh();
                }
            });
            
            // Add New Field button should work now - redirect issue fixed in PHP
            
            // Group management
            $(document).on('click', '.b2bsk-create-group-btn', this.openCreateGroupModal.bind(this));
            $(document).on('click', '.b2bsk-edit-group', this.openEditGroupModal.bind(this));
        }
        
        /**
         * Refresh organize view (reload data)
         */
        refresh() {
            // Show loading state
            $('.b2bsk-organize-container').addClass('b2bsk-loading');
            
            // Reload page with current context and filters
            const params = new URLSearchParams(window.location.search);
            params.set('context', this.state.context);
            
            Object.entries(this.state.filters).forEach(([key, value]) => {
                if (value && value !== 'all' && value !== '') {
                    params.set(key, value);
                } else {
                    params.delete(key);
                }
            });
            
            // Maintain organize tab
            params.set('tab', 'organize');
            
            window.location.href = `${window.location.pathname}?${params.toString()}`;
        }
        
        /**
         * Group management methods
         */
        openCreateGroupModal() {
            // Integrate with existing group creation modal
            if (window.GroupManagement && window.GroupManagement.openCreateModal) {
                window.GroupManagement.openCreateModal();
            }
        }
        
        openEditGroupModal(e) {
            const groupId = $(e.currentTarget).data('group-id');
            if (window.GroupManagement && window.GroupManagement.openEditModal) {
                // Trigger edit for specific group
                $(e.currentTarget).trigger('click');
            }
        }
    }

    // Initialize when DOM is ready
    $(document).ready(function() {
        // Only initialize on organize tab
        const urlParams = new URLSearchParams(window.location.search);
        const currentTab = urlParams.get('tab') || 'all';
        
        if (currentTab === 'organize' && $('.b2bsk-organize-container').length) {
            console.log('B2BSK: Initializing organize manager');
            window.b2bskOrganizeManager = new B2BSK_OrganizeManager();
        }
    });

    // Make available globally
    window.B2BSK_OrganizeManager = B2BSK_OrganizeManager;

})(jQuery);
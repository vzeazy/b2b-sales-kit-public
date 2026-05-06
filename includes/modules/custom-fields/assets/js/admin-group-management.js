/**
 * Admin Group Management JavaScript
 * 
 * Handles drag-and-drop field organization, group CRUD operations, and UI interactions
 */

(function($) {
    'use strict';

    const GroupManagement = {
        
        /**
         * Initialize the group management interface
         */
        init: function() {
            console.log('B2BSK: GroupManagement initializing...');
            console.log('B2BSK: Looking for expand/collapse buttons...');
            console.log('B2BSK: Expand buttons found:', $('.b2bsk-expand-all-groups').length);
            console.log('B2BSK: Collapse buttons found:', $('.b2bsk-collapse-all-groups').length);
            
            this.bindEvents();
            this.initializeCombinedSortable(); // Initialize one sortable for both groups and fields
            
            // Set all groups as collapsed by default after page load
            setTimeout(() => {
                this.initializeCollapsedGroups();
                
                // Check again for buttons after content is loaded
                console.log('B2BSK: After timeout - Expand buttons found:', $('.b2bsk-expand-all-groups').length);
                console.log('B2BSK: After timeout - Collapse buttons found:', $('.b2bsk-collapse-all-groups').length);
            }, 100);
        },
        
        /**
         * Initialize all groups as collapsed by default
         */
        initializeCollapsedGroups: function() {
            $('.field-group-row').each(function() {
                const $row = $(this);
                const groupId = $row.data('group-id');
                
                // Skip ungrouped section
                if ($row.hasClass('ungrouped-row')) {
                    return;
                }
                
                // Find all field rows that belong to this group
                const $fieldRows = $row.nextUntil('.field-group-row, .ungrouped-row').filter('.field-item, .b2bsk-field-item, .b2bsk-empty-drop-zone');
                
                // Add collapsed class and hide fields
                $row.addClass('is-collapsed');
                $fieldRows.hide();
                
                // Update toggle button state
                const $toggle = $row.find('.b2bsk-group-toggle');
                $toggle.attr('aria-expanded', 'false');
                $toggle.find('.dashicons').removeClass('dashicons-arrow-down-alt2').addClass('dashicons-arrow-down-alt2');
            });
            
            // Update expand/collapse all button states
            this.updateExpandCollapseButtonStates();
        },

        /**
         * Update expand/collapse all button states
         */
        updateExpandCollapseButtonStates: function() {
            const totalGroups = $('.field-group-row').length;
            const collapsedGroups = $('.field-group-row.is-collapsed').length;
            const expandedGroups = totalGroups - collapsedGroups;
            
            console.log('B2BSK: Updating button states - Total groups:', totalGroups, 'Collapsed:', collapsedGroups, 'Expanded:', expandedGroups);
            
            // Enable/disable buttons based on group states
            $('.b2bsk-expand-all-groups').prop('disabled', collapsedGroups === 0);
            $('.b2bsk-collapse-all-groups').prop('disabled', expandedGroups === 0);
        },

        /**
         * Expand all groups
         */
        expandAllGroups: function(e) {
            if (e) {
                e.preventDefault();
            }
            
            console.log('B2BSK: Expanding all groups...');
            console.log('B2BSK: Total field groups found:', $('.field-group-row').length);
            console.log('B2BSK: Collapsed field groups found:', $('.field-group-row.is-collapsed').length);
            
            // Find all collapsed groups and expand them
            $('.field-group-row.is-collapsed').each(function() {
                const $row = $(this);
                const groupId = $row.data('group-id');
                const $toggle = $row.find('.b2bsk-group-toggle');
                
                console.log('B2BSK: Expanding group', groupId, 'toggle found:', $toggle.length);
                
                // Find all field rows that belong to this group
                const $fieldRows = $row.nextUntil('.field-group-row, .ungrouped-row').filter('.field-item, .b2bsk-field-item, .b2bsk-empty-drop-zone');
                console.log('B2BSK: Field rows to show for group', groupId, ':', $fieldRows.length);
                
                // Expand this group directly
                $row.removeClass('is-collapsed');
                $toggle.attr('aria-expanded', 'true');
                
                // Show field rows with animation
                $fieldRows.slideDown(300);
            });
            
            console.log('B2BSK: All groups expanded');
            
            // Re-initialize sortable for newly shown field lists
            setTimeout(function() {
                // GroupManagement.initializeDragDrop(); // No longer needed, sortable is unified.
                GroupManagement.updateExpandCollapseButtonStates();
            }, 350);
        },
        
        /**
         * Collapse all groups  
         */
        collapseAllGroups: function(e) {
            if (e) {
                e.preventDefault();
            }
            
            console.log('B2BSK: Collapsing all groups...');
            console.log('B2BSK: Total field groups found:', $('.field-group-row').length);
            console.log('B2BSK: Expanded field groups found:', $('.field-group-row:not(.is-collapsed)').length);
            
            // Find all expanded groups and collapse them
            $('.field-group-row:not(.is-collapsed)').each(function() {
                const $row = $(this);
                const groupId = $row.data('group-id');
                const $toggle = $row.find('.b2bsk-group-toggle');
                
                console.log('B2BSK: Collapsing group', groupId, 'toggle found:', $toggle.length);
                
                // Find all field rows that belong to this group
                const $fieldRows = $row.nextUntil('.field-group-row, .ungrouped-row').filter('.field-item, .b2bsk-field-item, .b2bsk-empty-drop-zone');
                console.log('B2BSK: Field rows to hide for group', groupId, ':', $fieldRows.length);
                
                // Collapse this group directly
                $row.addClass('is-collapsed');
                $toggle.attr('aria-expanded', 'false');
                
                // Hide field rows with animation
                $fieldRows.slideUp(300);
            });
            
            console.log('B2BSK: All groups collapsed');
            
            // Update button states after animation
            setTimeout(function() {
                GroupManagement.updateExpandCollapseButtonStates();
            }, 350);
        },
        
        /**
         * Handle group row clicks (for expanding/collapsing)
         */
        handleGroupRowClick: function(e) {
            // Don't trigger on buttons, links, or other interactive elements
            if ($(e.target).is('button, a, input, .row-actions *, .b2bsk-edit-group, .b2bsk-delete-group')) {
                return;
            }
            
            // Don't trigger on drag handles
            if ($(e.target).hasClass('b2bsk-group-name-container') || $(e.target).closest('.b2bsk-group-name-container').length) {
                return;
            }
            
            // Toggle the group
            GroupManagement.toggleGroupCollapse.call($(this).find('.b2bsk-group-toggle')[0], e);
        },
        
        /**
         * Toggle group collapse/expand with smooth animation
         */
        toggleGroupCollapse: function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const $toggle = $(this);
            const $row = $toggle.closest('.field-group-row');
            const groupId = $row.data('group-id');
            const isCollapsed = $row.hasClass('is-collapsed');
            
            // Find all field rows that belong to this group
            const $fieldRows = $row.nextUntil('.field-group-row, .ungrouped-row').filter('.field-item, .b2bsk-field-item, .b2bsk-empty-drop-zone');
            
            if (isCollapsed) {
                // Expand
                $row.removeClass('is-collapsed');
                $toggle.attr('aria-expanded', 'true');
                
                // Show field rows with animation
                $fieldRows.slideDown(300);
                
                // The combined sortable is already active, so no re-initialization is needed.
                setTimeout(function() {
                    console.log('B2BSK: Field sortable is already active.');
                }, 350);
            } else {
                // Collapse
                $row.addClass('is-collapsed');
                $toggle.attr('aria-expanded', 'false');
                
                // Hide field rows with animation
                $fieldRows.slideUp(300);
            }
            
            // Update expand/collapse all button states after toggle
            setTimeout(function() {
                GroupManagement.updateExpandCollapseButtonStates();
            }, 350);
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Modal controls
            $(document).on('click', '.b2bsk-create-group-btn', this.openCreateModal);
            $(document).on('click', '.b2bsk-edit-group', this.openEditModal);
            $(document).on('click', '.b2bsk-delete-group', this.confirmDeleteGroup);
            $(document).on('click', '.b2bsk-modal-close, .b2bsk-modal-cancel', this.closeModal);
            $(document).on('click', '.b2bsk-save-group', this.saveGroup);

            // Group controls
            $(document).on('click', '.b2bsk-toggle-group', this.toggleGroup);
            $(document).on('click', '.b2bsk-toggle-fields', this.toggleTableGroup);
            $(document).on('click', '.b2bsk-remove-field', this.removeFieldFromGroup);
            
            // Collapsible group functionality
            $(document).on('click', '.b2bsk-group-toggle', this.toggleGroupCollapse);
            $(document).on('click', '.field-group-row', this.handleGroupRowClick);
            
            // Expand/Collapse all buttons
            $(document).on('click', '.b2bsk-expand-all-groups', function(e) {
                console.log('B2BSK: Expand all button clicked');
                GroupManagement.expandAllGroups(e);
            });
            $(document).on('click', '.b2bsk-collapse-all-groups', function(e) {
                console.log('B2BSK: Collapse all button clicked');
                GroupManagement.collapseAllGroups(e);
            });
            
            // Initialize all groups as collapsed by default
            this.initializeCollapsedGroups();

            // Note: Search and filter controls are now handled by admin-unified-filtering.js

            // Close modal on overlay click
            $(document).on('click', '.b2bsk-modal-overlay', function(e) {
                if (e.target === this) {
                    GroupManagement.closeModal();
                }
            });

            // Prevent form submission on enter in modal
            $('#b2bsk-group-form').on('keypress', function(e) {
                if (e.which === 13) {
                    e.preventDefault();
                    $('.b2bsk-save-group').click();
                }
            });
        },

        /**
         * Initialize a single, combined sortable functionality for both groups and fields.
         * This function is called once on init and handles all drag-and-drop logic.
         * Simplified to work properly with ungrouped fields like the working List view.
         */
        initializeCombinedSortable: function() {
            const $tableBody = $('#the-list');
            if (!$tableBody.length) {
                console.log('B2BSK Combined Sortable: #the-list not found, aborting initialization.');
                return;
            }

            // If a sortable instance already exists, destroy it to ensure a clean state.
            if ($tableBody.hasClass('ui-sortable')) {
                $tableBody.sortable('destroy');
            }

            console.log('B2BSK: Initializing new combined sortable for groups and fields.');
            
            $tableBody.sortable({
                // Simplified items selector - include all rows that can be dragged (groups and fields)
                // This matches the working List view implementation
                items: 'tr.field-group-row:not(.ungrouped-row), tr.field-item, tr.b2bsk-field-item',
                
                // Define separate drag handles for groups and fields.
                handle: '.b2bsk-group-name-container, .b2bsk-sort-handle',
                
                axis: 'y',
                tolerance: 'pointer',
                cursor: 'move',
                opacity: 0.8,
                delay: 100, // A small delay to prevent accidental drags on click
                
                // A helper function to clone the row being dragged and maintain its width.
                helper: function(e, tr) {
                    const $originals = tr.children();
                    const $helper = tr.clone();
                    $helper.children().each(function(index) {
                        $(this).width($originals.eq(index).outerWidth());
                    });
                    $helper.addClass('b2bsk-drag-helper');
                    return $helper;
                },
                
                // The 'start' event handler, triggered when a drag begins.
                start: function(event, ui) {
                    const $item = ui.item;
                    const isGroupRow = $item.hasClass('field-group-row');
                    const isFieldRow = $item.hasClass('field-item') || $item.hasClass('b2bsk-field-item');
                    
                    console.log('B2BSK: Drag started - isGroupRow:', isGroupRow, 'isFieldRow:', isFieldRow);
                    
                    if (isGroupRow) {
                        // Customize placeholder for group dragging.
                        ui.placeholder.addClass('b2bsk-group-placeholder');
                        const cellCount = ui.item.children().length;
                        ui.placeholder.html('<td colspan="' + cellCount + '">Drop group here</td>');
                    } else if (isFieldRow) {
                        // Customize placeholder for field dragging.
                        ui.placeholder.addClass('b2bsk-field-placeholder');
                        const cellCount = ui.item.children().length;
                        ui.placeholder.html('<td colspan="' + cellCount + '" class="b2bsk-placeholder-content">Drop field here</td>');
                        
                        // Store the original group ID to detect if a field moves between groups.
                        const originalGroupId = ui.item.prevAll('.field-group-row, .ungrouped-row').first().data('group-id');
                        ui.item.data('original-group-id', originalGroupId);
                        
                        console.log('B2BSK: Field drag - originalGroupId:', originalGroupId);
                        
                        // Only expand collapsed groups if there are actual groups (not just ungrouped)
                        const hasGroups = $('.field-group-row:not(.ungrouped-row)').length > 0;
                        if (hasGroups) {
                            // To allow dropping into collapsed groups, we temporarily expand them during the drag.
                            $('.field-group-row.is-collapsed').each(function() {
                                const $row = $(this);
                                $row.addClass('drag-temp-expanded');
                                
                                const $fieldRows = $row.nextUntil('.field-group-row, .ungrouped-row').filter('.field-item, .b2bsk-field-item, .b2bsk-empty-drop-zone');
                                $fieldRows.show().addClass('drag-temp-visible');
                            });
                        }
                    }
                },
                
                // The 'stop' event handler, triggered when a drag ends.
                stop: function(event, ui) {
                    console.log('B2BSK: Drag stopped');
                    
                    // This only handles cleanup for field dragging.
                    if (ui.item.hasClass('field-item') || ui.item.hasClass('b2bsk-field-item')) {
                        // Re-collapse any groups that were temporarily expanded (only if groups exist).
                        const hasGroups = $('.field-group-row:not(.ungrouped-row)').length > 0;
                        if (hasGroups) {
                            $('.field-group-row.drag-temp-expanded').each(function() {
                                const $row = $(this);
                                if ($row.hasClass('is-collapsed')) {
                                    const $fieldRows = $row.nextUntil('.field-group-row, .ungrouped-row').filter('.drag-temp-visible');
                                    $fieldRows.hide().removeClass('drag-temp-visible');
                                }
                            });
                            $('.field-group-row.drag-temp-expanded').removeClass('drag-temp-expanded');
                        }
                    }
                },
                
                // The 'update' event handler, triggered when the DOM position has changed.
                update: function(event, ui) {
                    const $item = ui.item;
                    const isGroupRow = $item.hasClass('field-group-row');
                    const isFieldRow = $item.hasClass('field-item') || $item.hasClass('b2bsk-field-item');
                    
                    console.log('B2BSK: Update triggered - isGroupRow:', isGroupRow, 'isFieldRow:', isFieldRow);
                    
                    if (isGroupRow) {
                        console.log('B2BSK: Group was moved, updating group order');
                        // If a group was moved, update the group order on the server.
                        GroupManagement.updateGroupOrder();
                    } else if (isFieldRow) {
                        // If a field was moved, process the reorder.
                        const fieldId = $item.data('field-id');
                        const originalGroupId = $item.data('original-group-id');
                        const newGroupId = $item.prevAll('.field-group-row, .ungrouped-row').first().data('group-id');

                        console.log('B2BSK: Field moved - fieldId:', fieldId, 'originalGroupId:', originalGroupId, 'newGroupId:', newGroupId);

                        if (!fieldId || fieldId === 0 || fieldId === '0') {
                            console.log('B2BSK: Ignoring invalid field ID or drop zone');
                            return; // Ignore drop zones or invalid items.
                        }

                        if (typeof newGroupId === 'undefined') {
                            console.error('B2BSK: Could not determine new group ID. Aborting.');
                            GroupManagement.showNotice('error', 'Error: Could not determine target group. Refreshing page...');
                            setTimeout(() => window.location.reload(), 2000);
                            return;
                        }

                        if (newGroupId !== originalGroupId) {
                            console.log('B2BSK: Field moved to new group');
                            // Field moved to a new group - batch all operations
                            GroupManagement.assignFieldToGroup(fieldId, newGroupId, function() {
                                // Update both group orders without individual cache clearing
                                var pendingUpdates = 0;
                                var totalUpdates = (typeof originalGroupId !== 'undefined') ? 2 : 1;
                                
                                function onUpdateComplete() {
                                    pendingUpdates++;
                                    if (pendingUpdates >= totalUpdates) {
                                        // Only clear cache once all updates are done
                                        GroupManagement.clearListTableCache();
                                        GroupManagement.showNotice('success', 'Field moved and reordered successfully', 2000);
                                    }
                                }
                                
                                GroupManagement.updateFieldOrderSilent(newGroupId, onUpdateComplete);
                                if (typeof originalGroupId !== 'undefined') {
                                    GroupManagement.updateFieldOrderSilent(originalGroupId, onUpdateComplete);
                                }
                            });
                        } else {
                            console.log('B2BSK: Field reordered within same group');
                            // Field reordered within the same group.
                            GroupManagement.updateFieldOrder(newGroupId);
                        }
                    }
                }
            });
            
            console.log('B2BSK: Combined sortable initialization complete.');
        },

        /**
         * Toggle table group expansion (legacy - now uses toggleGroupCollapse)
         */
        toggleTableGroup: function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            // Delegate to the new collapse function
            const $button = $(this);
            const $row = $button.closest('tr');
            const $toggle = $row.find('.b2bsk-group-toggle');
            
            if ($toggle.length) {
                GroupManagement.toggleGroupCollapse.call($toggle[0], e);
            } else {
                // Fallback to old behavior
                var $fieldsRow = $row.next('.fields-container-row');
                var isExpanded = $button.attr('aria-expanded') === 'true';
                
                if (isExpanded) {
                    // Collapse
                    $row.removeClass('is-expanded').addClass('is-collapsed');
                    $fieldsRow.removeClass('is-expanded').slideUp(300);
                    $button.attr('aria-expanded', 'false');
                    $button.find('.dashicons').removeClass('dashicons-arrow-down-alt2').addClass('dashicons-arrow-right-alt2');
                } else {
                    // Expand
                    $row.addClass('is-expanded').removeClass('is-collapsed');
                    $fieldsRow.addClass('is-expanded').slideDown(300);
                    $button.attr('aria-expanded', 'true');
                    $button.find('.dashicons').removeClass('dashicons-arrow-right-alt2').addClass('dashicons-arrow-down-alt2');
                    
                    // Re-initialize field sorting for newly shown field lists
                    setTimeout(function() {
                        console.log('B2BSK: Re-initializing field sortable after legacy toggle');
                        GroupManagement.initializeDragDrop();
                    }, 350);
                }
            }
        },

        /**
         * Remove drop zone from a group
         */
        removeDropZoneFromGroup: function(groupId) {
            const $groupHeaderRow = $(`tr[data-group-id="${groupId}"]`);
            $groupHeaderRow.nextUntil('.field-group-row, .ungrouped-row')
                .filter('.b2bsk-empty-drop-zone')
                .remove();
        },

        /**
         * Add drop zone to group if it's empty (excluding ungrouped)
         */
        addDropZoneIfEmpty: function(groupId) {
            // Don't add drop zones to ungrouped section (group ID 0)
            if (groupId === '0' || groupId === 0) return;
            
            const $groupHeaderRow = $(`tr[data-group-id="${groupId}"]`);
            const $fieldsInGroup = $groupHeaderRow.nextUntil('.field-group-row, .ungrouped-row')
                .filter('.field-item:not(.b2bsk-empty-drop-zone)');
            
            // If group is empty and doesn't already have a drop zone, add one
            if ($fieldsInGroup.length === 0 && 
                $groupHeaderRow.nextUntil('.field-group-row, .ungrouped-row').filter('.b2bsk-empty-drop-zone').length === 0) {
                
                const dropZoneHtml = `
                    <tr class="field-item b2bsk-field-item b2bsk-empty-drop-zone" data-field-id="0" data-group-id="${groupId}">
                        <td class="title column-title has-row-actions column-primary">
                            <span class="dashicons dashicons-plus-alt2" style="color: #ccc; margin-right: 8px;"></span>
                            <span class="b2bsk-drop-zone-text">Drop fields here or drag from ungrouped fields below</span>
                        </td>
                        <td class="field_type column-field_type">Drop Zone</td>
                        <td class="required column-required">—</td>
                        <td class="status column-status">—</td>
                        <td class="sort_order column-sort_order">—</td>
                        <td class="fields_count column-fields_count">—</td>
                    </tr>
                `;
                
                $groupHeaderRow.after(dropZoneHtml);
            }
        },

        /**
         * Update field order within a group - Silent version without cache clearing or notices
         */
        updateFieldOrderSilent: function(groupId, callback) {
            if (typeof groupId === 'undefined') {
                if (callback) callback();
                return;
            }

            // Find the group header row
            const $groupHeaderRow = $(`tr[data-group-id="${groupId}"]`);
            if (!$groupHeaderRow.length) {
                if (callback) callback();
                return;
            }

            // Find all subsequent field rows until the next group header
            const fieldOrder = $groupHeaderRow
                .nextUntil('.field-group-row, .ungrouped-row')
                .filter('.field-item, .b2bsk-field-item')
                .not('.b2bsk-empty-drop-zone')
                .map(function() {
                    return $(this).data('field-id');
                }).get();

            console.log('Silent updating order for group:', groupId, 'with fields:', fieldOrder);

            $.ajax({
                url: b2bskGroupManagement.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'b2bsk_update_field_order',
                    nonce: b2bskGroupManagement.nonce,
                    group_id: groupId,
                    field_order: fieldOrder
                },
                success: function(response) {
                    console.log('B2BSK: Silent field order update successful for group:', groupId);
                    if (response.success) {
                        // Update the order numbers in the UI using the new logic
                        GroupManagement.updateOrderNumbersAfterSave(groupId, fieldOrder);
                        // No cache clearing or notices in silent mode
                        if (callback) callback();
                    } else {
                        console.log('B2BSK: Silent field order update failed:', response.data);
                        if (callback) callback();
                    }
                },
                error: function(xhr, status, error) {
                    console.log('B2BSK: Silent AJAX error:', xhr.responseText, status, error);
                    if (callback) callback();
                }
            });
        },

        /**
         * Update field order within a group - Enhanced for collapsed groups
         */
        updateFieldOrder: function(groupId) {
            if (typeof groupId === 'undefined') return;

            // Find the group header row
            const $groupHeaderRow = $(`tr[data-group-id="${groupId}"]`);
            if (!$groupHeaderRow.length) return;

            // Find all subsequent field rows until the next group header
            const fieldOrder = $groupHeaderRow
                .nextUntil('.field-group-row, .ungrouped-row')
                .filter('.field-item, .b2bsk-field-item')
                .not('.b2bsk-empty-drop-zone')
                .map(function() {
                    return $(this).data('field-id');
                }).get();

            console.log('Updating order for group:', groupId, 'with fields:', fieldOrder);

            $.ajax({
                url: b2bskGroupManagement.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'b2bsk_update_field_order',
                    nonce: b2bskGroupManagement.nonce,
                    group_id: groupId,
                    field_order: fieldOrder
                },
                success: function(response) {
                    console.log('B2BSK: AJAX response received:', response);
                    if (response.success) {
                        console.log('B2BSK: Field order update successful');
                        // Update the order numbers in the UI using the new logic
                        GroupManagement.updateOrderNumbersAfterSave(groupId, fieldOrder);
                        
                        // Clear list table cache to ensure page reload shows correct order
                        GroupManagement.clearListTableCache();
                        
                        GroupManagement.showNotice('success', response.data.message || 'Field order updated.', 2000);
                    } else {
                        console.log('B2BSK: Field order update failed:', response.data);
                        GroupManagement.showNotice('error', response.data || 'Failed to update field order.');
                    }
                },
                error: function(xhr, status, error) {
                    console.log('B2BSK: AJAX error:', xhr.responseText, status, error);
                    GroupManagement.showNotice('error', 'AJAX error while updating field order.');
                }
            });
        },

        /**
         * Update order numbers in the UI after successful reorder
         */
        updateOrderNumbers: function(groupId, fieldOrder) {
            const $groupHeaderRow = $(`tr[data-group-id="${groupId}"]`);
            if (!$groupHeaderRow.length) {
                return;
            }

            // Find all field rows for this group and update their order numbers
            const $fieldRows = $groupHeaderRow
                .nextUntil('.field-group-row, .ungrouped-row')
                .filter('.field-item, .b2bsk-field-item')
                .not('.b2bsk-empty-drop-zone');

            // Update order numbers based on the actual field order array
            $fieldRows.each(function() {
                const $row = $(this);
                const fieldId = parseInt($row.data('field-id'));
                
                // Find this field's position in the fieldOrder array
                const positionInArray = fieldOrder.indexOf(fieldId);
                if (positionInArray !== -1) {
                    const newOrderNumber = (positionInArray + 1) * 10;
                    
                    // Update the order number display
                    const $orderNumber = $row.find('.b2bsk-order-number');
                    if ($orderNumber.length) {
                        const oldNumber = $orderNumber.text();
                        $orderNumber.text(newOrderNumber);
                        
                        // Add a brief highlight effect to show the change
                        if (oldNumber != newOrderNumber) {
                            $orderNumber.addClass('b2bsk-order-updated');
                            setTimeout(function() {
                                $orderNumber.removeClass('b2bsk-order-updated');
                            }, 1500);
                        }
                    }
                }
            });
        },

        /**
         * Update order numbers after successful database save - matches server logic
         */
        updateOrderNumbersAfterSave: function(groupId, fieldOrder) {
            const $groupHeaderRow = $(`tr[data-group-id="${groupId}"]`);
            if (!$groupHeaderRow.length) {
                return;
            }

            // Find all field rows for this group and update their order numbers
            const $fieldRows = $groupHeaderRow
                .nextUntil('.field-group-row, .ungrouped-row')
                .filter('.field-item, .b2bsk-field-item')
                .not('.b2bsk-empty-drop-zone');

            // Use the same calculation as the PHP server: max(100, (count * 10) + 10)
            const baseOrder = Math.max(100, (fieldOrder.length * 10) + 10);

            // Update order numbers based on the server calculation
            $fieldRows.each(function() {
                const $row = $(this);
                const fieldId = parseInt($row.data('field-id'));
                
                // Find this field's position in the fieldOrder array
                const positionInArray = fieldOrder.indexOf(fieldId);
                if (positionInArray !== -1) {
                    const newOrderNumber = baseOrder + (positionInArray * 10);
                    
                    // Update the order number display
                    const $orderNumber = $row.find('.b2bsk-order-number');
                    if ($orderNumber.length) {
                        const oldNumber = $orderNumber.text();
                        $orderNumber.text(newOrderNumber);
                        
                        // Add a brief highlight effect to show the change
                        if (oldNumber != newOrderNumber) {
                            $orderNumber.addClass('b2bsk-order-updated');
                            setTimeout(function() {
                                $orderNumber.removeClass('b2bsk-order-updated');
                            }, 1500);
                        }
                    }
                }
            });
        },

        /**
         * Clear list table cache to ensure fresh data on reload
         */
        clearListTableCache: function() {
            $.ajax({
                url: b2bskGroupManagement.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'b2bsk_clear_field_list_cache',
                    nonce: b2bskGroupManagement.nonce
                },
                success: function(response) {
                    // Cache clearing success - silent operation
                },
                error: function() {
                    // Cache clearing failed - but don't show error to user as it's not critical
                }
            });
        },

        /**
         * Assign field to group
         */
        assignFieldToGroup: function(fieldId, groupId, successCallback) {
            $.ajax({
                url: b2bskGroupManagement.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'b2bsk_assign_field_to_group',
                    nonce: b2bskGroupManagement.nonce,
                    field_id: fieldId,
                    group_id: groupId
                },
                success: function(response) {
                    if (response.success) {
                        // Update field count for affected groups
                        GroupManagement.updateFieldCounts();
                        GroupManagement.showNotice('success', response.data || 'Field moved successfully');
                        if (typeof successCallback === 'function') {
                            successCallback();
                        }


                    } else {
                        GroupManagement.showNotice('error', response.data || 'Failed to move field');
                        // Revert the UI change if needed
                        location.reload();
                    }
                },
                error: function() {
                    GroupManagement.showNotice('error', 'Failed to move field');
                    location.reload();
                }
            });
        },

        /**
         * Update field counts for all groups
         */
        updateFieldCounts: function() {
            $('.field-group-row').each(function() {
                var $row = $(this);
                var groupId = $row.data('group-id');
                if (typeof groupId === 'undefined') return;

                var $fieldsContainer = $('.field-list[data-group-id="' + groupId + '"]');
                if (!$fieldsContainer.length) return; // Skip if container not found
                var fieldCount = $fieldsContainer.find('.field-item').length;
                
                $row.find('.b2bsk-field-count').text(fieldCount);
            });
        },

        /**
         * Open create group modal
         */
        openCreateModal: function(e) {
            e.preventDefault();
            
            // Reset form
            $('#b2bsk-group-form')[0].reset();
            $('#group-id').val('');
            $('#b2bsk-modal-title').text('Create Field Group');
            
            // Show modal
            $('#b2bsk-group-modal').fadeIn(300);
        },

        /**
         * Open edit group modal - Fixed to work with proper selectors
         */
        openEditModal: function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const $editLink = $(this);
            const groupId = $editLink.data('group-id');
            
            // Handle both table rows (Groups tab) and organize containers (Organize tab)
            const $groupRow = $editLink.closest('tr');
            const $groupContainer = $editLink.closest('.b2bsk-group-container');
            
            if (!groupId) {
                console.error('Could not find group ID for editing');
                return;
            }
            
            console.log('Opening edit modal for group:', groupId);
            
            let groupName, groupDescription, groupIcon, groupColor, context;
            
            if ($groupContainer.length) {
                // Organize view - get data from data attributes
                groupName = $groupContainer.data('group-name');
                groupDescription = $groupContainer.data('group-description') || '';
                groupIcon = $groupContainer.data('group-icon') || 'dashicons-groups';
                groupColor = $groupContainer.data('group-color') || '#3498db';
                context = $groupContainer.data('group-context') || 'registration';
            } else if ($groupRow.length) {
                // Table view - extract from DOM elements
                const $groupNameContainer = $groupRow.find('.b2bsk-group-name-container');
                groupName = $groupNameContainer.find('strong').text().trim() || $groupRow.find('.column-title strong').first().text().trim();
                
                // Try to get description from various possible locations
                groupDescription = $groupRow.find('.column-description').text().trim();
                if (!groupDescription || groupDescription === '—' || groupDescription === '') {
                    groupDescription = $groupRow.find('[data-colname="Description"]').text().trim();
                }
                
                // Get icon and color with fallbacks
                let iconClass = $groupNameContainer.find('.b2bsk-group-icon, .dashicons').attr('class');
                if (iconClass) {
                    const iconMatch = iconClass.match(/dashicons-[\w-]+/);
                    groupIcon = iconMatch ? iconMatch[0] : 'dashicons-groups';
                } else {
                    groupIcon = 'dashicons-groups';
                }
                
                groupColor = $groupNameContainer.find('.b2bsk-group-icon, .dashicons').css('color') || '#3498db';
                
                // Get current context from container or URL
                context = $('.b2bsk-group-management-container').data('context') || 
                         new URLSearchParams(window.location.search).get('context') || 
                         'registration';
            } else {
                console.error('Could not find group container or row for editing');
                return;
            }
            
            // Populate form
            $('#group-id').val(groupId);
            $('#group-name').val(groupName);
            $('#group-description').val(groupDescription === '—' ? '' : groupDescription);
            $('#group-icon').val(groupIcon);
            $('#group-color').val(GroupManagement.rgbToHex(groupColor));
            $('#group-context').val(context);
            $('#b2bsk-modal-title').text('Edit Field Group');
            
            // Check collapsible checkbox based on current state or default to true
            const isCollapsible = !$groupRow.hasClass('non-collapsible');
            $('#group-collapsible').prop('checked', isCollapsible);
            
            console.log('Populated edit form with:', {
                groupId: groupId,
                groupName: groupName,
                groupDescription: groupDescription,
                groupIcon: groupIcon,
                groupColor: groupColor,
                context: context
            });
            
            $('#b2bsk-group-modal').fadeIn(300);
        },

        /**
         * Confirm group deletion
         */
        confirmDeleteGroup: function(e) {
            e.preventDefault();
            const $deleteLink = $(this);
            const groupId = $deleteLink.data('group-id');
            
            // Handle both table rows (Groups tab) and organize containers (Organize tab)
            const $groupRow = $deleteLink.closest('tr');
            const $groupContainer = $deleteLink.closest('.b2bsk-group-container');
            
            let groupName, fieldCount;
            
            if ($groupContainer.length) {
                // Organize view - get data from container
                groupName = $groupContainer.data('group-name');
                fieldCount = $groupContainer.find('.b2bsk-panel-count').text().match(/\d+/)?.[0] || 0;
            } else if ($groupRow.length) {
                // Table view - extract from DOM elements
                groupName = $groupRow.find('.b2bsk-group-name-container strong').text().trim();
                fieldCount = $groupRow.find('.b2bsk-fields-count').text().match(/\d+/)?.[0] || 0;
            } else {
                console.error('Could not find group container or row for deletion');
                return;
            }
            
            let message = b2bskGroupManagement.strings.confirmDelete;
            
            if (parseInt(fieldCount) > 0) {
                // Show reassignment options if group has fields
                const context = $('.b2bsk-group-management-container').data('context');
                GroupManagement.showDeleteWithReassignDialog(groupId, groupName, context);
            } else {
                if (confirm(message)) {
                    GroupManagement.deleteGroup(groupId);
                }
            }
        },

        /**
         * Show delete with reassign dialog
         */
        showDeleteWithReassignDialog: function(groupId, groupName, context) {
            // Get other groups in same context from table rows
            const otherGroups = [];
            $('.field-group-row').not(`[data-group-id="${groupId}"]`).not('.ungrouped-row').each(function() {
                const id = $(this).data('group-id');
                const name = $(this).find('.b2bsk-group-name-container strong').text().trim();
                otherGroups.push({ id, name });
            });

            let message = `${b2bskGroupManagement.strings.confirmDeleteWithReassign}\n\n`;
            
            if (otherGroups.length > 0) {
                message += 'Available groups:\n';
                otherGroups.forEach((group, index) => {
                    message += `${index + 1}. ${group.name}\n`;
                });
                message += `${otherGroups.length + 1}. Leave ungrouped\n\n`;
                message += 'Enter the number of your choice (or cancel):';

                const choice = prompt(message);
                if (choice !== null) {
                    const choiceIndex = parseInt(choice) - 1;
                    let reassignTo = 0; // Default to ungrouped
                    
                    if (choiceIndex >= 0 && choiceIndex < otherGroups.length) {
                        reassignTo = otherGroups[choiceIndex].id;
                    }
                    
                    GroupManagement.deleteGroup(groupId, reassignTo);
                }
            } else {
                message += 'Fields will be moved to ungrouped section.';
                if (confirm(message)) {
                    GroupManagement.deleteGroup(groupId, 0);
                }
            }
        },

        /**
         * Close modal
         */
        closeModal: function() {
            $('#b2bsk-group-modal').fadeOut(300);
        },

        /**
         * Save group (create or update)
         */
        saveGroup: function(e) {
            e.preventDefault();
            
            const form = $('#b2bsk-group-form');
            const groupId = $('#group-id').val();
            const isEdit = !!groupId;
            
            // Basic validation
            const name = $('#group-name').val().trim();
            if (!name) {
                alert(b2bskGroupManagement.strings.groupNameRequired);
                $('#group-name').focus();
                return;
            }

            // Show loading state
            const saveButton = $('.b2bsk-save-group');
            const originalText = saveButton.text();
            saveButton.text(b2bskGroupManagement.strings.loading).prop('disabled', true);

            // Prepare data
            const data = {
                action: isEdit ? 'b2bsk_update_field_group' : 'b2bsk_create_field_group',
                nonce: b2bskGroupManagement.nonce,
                name: name,
                context: $('#group-context').val(),
                description: $('#group-description').val(),
                color: $('#group-color').val(),
                icon: $('#group-icon').val(),
                collapsible: $('#group-collapsible').is(':checked') ? 'yes' : 'no'
            };


            if (isEdit) {
                data.group_id = groupId;
            }

            // Send AJAX request
            $.post(b2bskGroupManagement.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        GroupManagement.closeModal();
                        GroupManagement.showNotice('success', response.data.message);
                        
                        if (response.data.redirect) {
                            window.location.href = response.data.redirect;
                        } else {
                            window.location.reload();
                        }
                    } else {
                        // Close modal first so user can see the error message
                        GroupManagement.closeModal();
                        GroupManagement.showNotice('error', response.data || b2bskGroupManagement.strings.error, 8000);
                    }
                })
                .fail(function() {
                    // Close modal first so user can see the error message
                    GroupManagement.closeModal();
                    GroupManagement.showNotice('error', isEdit ? b2bskGroupManagement.strings.updateGroupError : b2bskGroupManagement.strings.createGroupError, 8000);
                })
                .always(function() {
                    saveButton.text(originalText).prop('disabled', false);
                });
        },

        /**
         * Delete group
         */
        deleteGroup: function(groupId, reassignTo = null) {
            const data = {
                action: 'b2bsk_delete_field_group',
                nonce: b2bskGroupManagement.nonce,
                group_id: groupId
            };

            if (reassignTo !== null) {
                data.reassign_to = reassignTo;
            }

            $.post(b2bskGroupManagement.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        GroupManagement.showNotice('success', response.data.message);
                        // Remove the group row and its fields container row
                        const $groupRow = $(`.field-group-row[data-group-id="${groupId}"]`);
                        const $fieldsRow = $groupRow.next('.fields-container-row');
                        $groupRow.fadeOut(300, function() {
                            $(this).remove();
                        });
                        $fieldsRow.fadeOut(300, function() {
                            $(this).remove();
                        });
                        
                        // Refresh page to show reassigned fields
                        setTimeout(() => window.location.reload(), 1000);
                    } else {
                        GroupManagement.showNotice('error', response.data || b2bskGroupManagement.strings.deleteGroupError);
                    }
                })
                .fail(function() {
                    GroupManagement.showNotice('error', b2bskGroupManagement.strings.deleteGroupError);
                });
        },

        /**
         * Toggle group visibility
         */
        toggleGroup: function(e) {
            e.preventDefault();
            const groupContent = $(this).closest('.b2bsk-group-item').find('.b2bsk-group-content');
            const icon = $(this).find('.dashicons');
            const isExpanded = $(this).attr('aria-expanded') === 'true';

            if (isExpanded) {
                groupContent.slideUp(300);
                icon.removeClass('dashicons-arrow-down-alt2').addClass('dashicons-arrow-right-alt2');
                $(this).attr('aria-expanded', 'false');
            } else {
                groupContent.slideDown(300);
                icon.removeClass('dashicons-arrow-right-alt2').addClass('dashicons-arrow-down-alt2');
                $(this).attr('aria-expanded', 'true');
            }
        },

        /**
         * Move field to different group
         */
        moveFieldToGroup: function(fieldId, groupId, fieldElement) {
            const data = {
                action: 'b2bsk_assign_field_to_group',
                nonce: b2bskGroupManagement.nonce,
                field_id: fieldId,
                group_id: groupId
            };

            $.post(b2bskGroupManagement.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        // Move element to new group
                        const targetGroup = $(`.b2bsk-group-fields[data-group-id="${groupId}"]`);
                        fieldElement.fadeOut(200, function() {
                            $(this).appendTo(targetGroup).fadeIn(200);
                        });
                        
                        GroupManagement.updateFieldCounts();
                        GroupManagement.showNotice('success', response.data.message, 2000);
                    } else {
                        GroupManagement.showNotice('error', response.data);
                        // Revert UI change
                        fieldElement.fadeOut(200).fadeIn(200);
                    }
                })
                .fail(function() {
                    GroupManagement.showNotice('error', 'Failed to move field');
                    fieldElement.fadeOut(200).fadeIn(200);
                });
        },

        /**
         * Remove field from group
         */
        removeFieldFromGroup: function(e) {
            e.preventDefault();
            const fieldId = $(this).data('field-id');
            const fieldElement = $(this).closest('.b2bsk-field-item');

            const data = {
                action: 'b2bsk_remove_field_from_group',
                nonce: b2bskGroupManagement.nonce,
                field_id: fieldId
            };

            $.post(b2bskGroupManagement.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        // Move to ungrouped section
                        const ungroupedSection = $('.ungrouped-fields .b2bsk-group-fields');
                        if (ungroupedSection.length > 0) {
                            fieldElement.fadeOut(200, function() {
                                $(this).appendTo(ungroupedSection).fadeIn(200);
                            });
                        } else {
                            // Create ungrouped section if it doesn't exist
                            window.location.reload();
                        }
                        
                        GroupManagement.updateFieldCounts();
                        GroupManagement.showNotice('success', response.data.message, 2000);
                    } else {
                        GroupManagement.showNotice('error', response.data);
                    }
                })
                .fail(function() {
                    GroupManagement.showNotice('error', 'Failed to remove field');
                });
        },

        /**
         * Update group order
         */
        updateGroupOrder: function() {
            const groupOrder = [];
            $('.b2bsk-group-item:not(.ungrouped-fields)').each(function() {
                groupOrder.push($(this).data('group-id'));
            });

            const context = $('.b2bsk-group-management-container').data('context');

            const data = {
                action: 'b2bsk_update_group_order',
                nonce: b2bskGroupManagement.nonce,
                group_order: groupOrder,
                context: context
            };

            $.post(b2bskGroupManagement.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        GroupManagement.showNotice('success', response.data.message, 2000);
                    }
                });
        },

        /**
         * Update field counts in group headers
         */
        updateFieldCounts: function() {
            $('.b2bsk-group-item').each(function() {
                const fieldCount = $(this).find('.b2bsk-field-item').length;
                $(this).find('.b2bsk-field-count').text(`${fieldCount} fields`);
            });
        },

        /**
         * Show admin notice
         */
        showNotice: function(type, message, duration = 4000) {
            const notice = $(`
                <div class="notice notice-${type} is-dismissible b2bsk-admin-notice">
                    <p>${message}</p>
                </div>
            `);

            // Find the best place to insert the notice
            let $insertAfter = $('.b2bsk-page-actions').first();
            if (!$insertAfter.length) {
                $insertAfter = $('.wrap h1').first();
            }
            if (!$insertAfter.length) {
                $insertAfter = $('.b2bsk-group-management-container').first();
            }
            
            if ($insertAfter.length) {
                $insertAfter.after(notice);
            } else {
                // Fallback: prepend to the group management container
                $('.b2bsk-group-management-container, .b2bsk-group-management-embedded').first().prepend(notice);
            }

            // Auto dismiss
            if (duration > 0) {
                setTimeout(() => {
                    notice.fadeOut(300, function() {
                        $(this).remove();
                    });
                }, duration);
            }

            // Manual dismiss
            notice.on('click', '.notice-dismiss', function() {
                notice.fadeOut(300, function() {
                    $(this).remove();
                });
            });
        },

        // DEPRECATED: Filtering now handled by admin-unified-filtering.js
        handleFormSubmit_OLD: function(e) {
            // Show simple loading state by disabling buttons
            const $form = $(e.target);
            $form.find('button, input[type="submit"]').prop('disabled', true);
            
            // Re-enable buttons after a timeout to prevent permanent disabling
            setTimeout(function() {
                $form.find('button, input[type="submit"]').prop('disabled', false);
            }, 5000); // Re-enable after 5 seconds maximum
        },

        /**
         * Handle search input with debouncing
         */
        handleSearchInput: function(e) {
            clearTimeout(GroupManagement.searchTimer);
            GroupManagement.searchTimer = setTimeout(function() {
                $(e.target).closest('form').submit();
            }, 500);
        },

        triggerFormSubmit: function(e) {
            $(e.target).closest('form').submit();
        },

        /**
         * Clear all filters
         */
        clearFilters: function(e) {
            e.preventDefault();
            // Redirect to base URL for the unified interface, preserving context and tab
            const params = new URLSearchParams(window.location.search);
            const context = params.get('context') || $('.b2bsk-group-management-container').data('context') || 'registration';
            const page = params.get('page') || 'b2bsk-custom-fields';
            const tab = params.get('tab') || 'groups'; // Default to groups tab since this is the group management JS
            
            let url = window.location.pathname + '?page=' + encodeURIComponent(page);
            
            // Always include tab parameter for unified interface
            if (page === 'b2bsk-custom-fields') {
                url += '&tab=' + encodeURIComponent(tab);
            }
            
            url += '&context=' + encodeURIComponent(context);
            
            window.location.href = url;
        },

        /**
         * Handle quick filter button clicks
         */
        handleQuickFilter: function(e) {
            e.preventDefault();
            const $button = $(e.currentTarget);
            const filterData = $button.data('filter');
            
            if (!filterData || typeof filterData !== 'object') {
                return;
            }

            // Clear search input
            $('#b2bsk-group-field-search').val('');

            // Reset all filter selects to 'all'
            $('.b2bsk-filter-select').val('all');

            // Apply the quick filter to the appropriate select
            Object.keys(filterData).forEach(key => {
                if (key === 'field_type') {
                    $('#group-type-filter').val(filterData[key]);
                } else if (key === 'required') {
                    $('#group-required-filter').val(filterData[key]);
                } else if (key === 'status') {
                    $('#group-status-filter').val(filterData[key]);
                }
            });

            // Update button states
            $('.b2bsk-quick-filter').removeClass('button-primary').addClass('button-secondary');
            $button.removeClass('button-secondary').addClass('button-primary');

            // Submit the form to apply the quick filter
            $('#b2bsk-group-filters').submit();
        },


        /**
         * Handle context tab clicks
         */
        handleContextTabClick: function(e) {
            const $tab = $(e.currentTarget);
            const targetContext = $tab.data('context');
            const currentContext = $('.b2bsk-group-management-container, .b2bsk-group-management-embedded').data('context');
            
            // If clicking the same context, prevent default to avoid unnecessary reload
            if (targetContext === currentContext) {
                e.preventDefault();
                return false;
            }
            
            // For all other cases, allow normal navigation to proceed
            // The browser will follow the href URL naturally
            return true;
        },

        /**
         * Load context content via AJAX (future enhancement)
         */
        loadContextContent: function(context, $tab) {
            // Show loading state
            const $container = $('.b2bsk-group-management-container');
            $container.addClass('b2bsk-loading');
            
            // Update active tab
            $('.b2bsk-context-tab').removeClass('active');
            $tab.addClass('active');
            
            // Update container context
            $container.attr('data-context', context);
            
            // In future versions, this could load content via AJAX
            // For now, we'll fall back to page navigation
            window.location.href = $tab.attr('href');
        },

        /**
         * Convert RGB color to hex
         */
        rgbToHex: function(rgb) {
            if (rgb.indexOf('#') === 0) {
                return rgb;
            }
            
            const result = rgb.match(/\d+/g);
            if (!result || result.length < 3) {
                return '#3498db';
            }
            
            const r = parseInt(result[0]);
            const g = parseInt(result[1]);
            const b = parseInt(result[2]);
            
            return '#' + ((1 << 24) + (r << 16) + (g << 8) + b).toString(16).slice(1);
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        if ($('.b2bsk-group-management-container').length > 0 || $('.b2bsk-groups-table').length > 0) {
            console.log('B2BSK: Initializing GroupManagement');
            GroupManagement.init();
            
            // Since groups are now collapsed by default, don't initialize sortable immediately
            // It will be initialized when groups are expanded
        } else {
            console.log('B2BSK: NOT initializing GroupManagement - containers not found');
        }
    });
    
    // Add expand all/collapse all functionality
    window.B2BSK_GroupManagement = {
        expandAllGroups: function() {
            GroupManagement.expandAllGroups();
        },
        
        collapseAllGroups: function() {
            $('.field-group-row:not(.is-collapsed)').each(function() {
                $(this).find('.b2bsk-group-toggle').trigger('click');
            });
        },
        
        /**
         * Expand all groups
         */
        expandAllGroups: function(e) {
            if (e) {
                e.preventDefault();
            }
            
            console.log('B2BSK: Expanding all groups...');
            console.log('B2BSK: Total field groups found:', $('.field-group-row').length);
            console.log('B2BSK: Collapsed field groups found:', $('.field-group-row.is-collapsed').length);
            
            // Find all collapsed groups and expand them
            $('.field-group-row.is-collapsed').each(function() {
                const $row = $(this);
                const groupId = $row.data('group-id');
                const $toggle = $row.find('.b2bsk-group-toggle');
                
                console.log('B2BSK: Expanding group', groupId, 'toggle found:', $toggle.length);
                
                // Find all field rows that belong to this group
                const $fieldRows = $row.nextUntil('.field-group-row, .ungrouped-row').filter('.field-item, .b2bsk-field-item, .b2bsk-empty-drop-zone');
                console.log('B2BSK: Field rows to show for group', groupId, ':', $fieldRows.length);
                
                // Expand this group directly
                $row.removeClass('is-collapsed');
                $toggle.attr('aria-expanded', 'true');
                
                // Show field rows with animation
                $fieldRows.slideDown(300);
            });
            
            console.log('B2BSK: All groups expanded');
            
            // Re-initialize sortable for newly shown field lists
            setTimeout(function() {
                // GroupManagement.initializeDragDrop(); // No longer needed, sortable is unified.
                GroupManagement.updateExpandCollapseButtonStates();
            }, 350);
        },
        
        /**
         * Collapse all groups  
         */
        collapseAllGroups: function(e) {
            if (e) {
                e.preventDefault();
            }
            
            console.log('B2BSK: Collapsing all groups...');
            console.log('B2BSK: Total field groups found:', $('.field-group-row').length);
            console.log('B2BSK: Expanded field groups found:', $('.field-group-row:not(.is-collapsed)').length);
            
            // Find all expanded groups and collapse them
            $('.field-group-row:not(.is-collapsed)').each(function() {
                const $row = $(this);
                const groupId = $row.data('group-id');
                const $toggle = $row.find('.b2bsk-group-toggle');
                
                console.log('B2BSK: Collapsing group', groupId, 'toggle found:', $toggle.length);
                
                // Find all field rows that belong to this group
                const $fieldRows = $row.nextUntil('.field-group-row, .ungrouped-row').filter('.field-item, .b2bsk-field-item, .b2bsk-empty-drop-zone');
                console.log('B2BSK: Field rows to hide for group', groupId, ':', $fieldRows.length);
                
                // Collapse this group directly
                $row.addClass('is-collapsed');
                $toggle.attr('aria-expanded', 'false');
                
                // Hide field rows with animation
                $fieldRows.slideUp(300);
            });
            
            console.log('B2BSK: All groups collapsed');
            
            // Update button states after animation
            setTimeout(function() {
                GroupManagement.updateExpandCollapseButtonStates();
            }, 350);
        },
        
        /**
         * Update expand/collapse button states based on current group states
         */
        updateExpandCollapseButtonStates: function() {
            const totalGroups = $('.field-group-row').length;
            const collapsedGroups = $('.field-group-row.is-collapsed').length;
            const expandedGroups = totalGroups - collapsedGroups;
            
            console.log('B2BSK: Total groups:', totalGroups, 'Collapsed:', collapsedGroups, 'Expanded:', expandedGroups);
            
            // Enable/disable buttons based on group states
            $('.b2bsk-expand-all-groups').prop('disabled', collapsedGroups === 0);
            $('.b2bsk-collapse-all-groups').prop('disabled', expandedGroups === 0);
        }
    };

})(jQuery);
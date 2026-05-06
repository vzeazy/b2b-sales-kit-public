jQuery(document).ready(function($) {
    'use strict';
    
    // Check if we're on the registration roles list page (not organize/templates tab)
    const urlParams = new URLSearchParams(window.location.search);
    const tab = urlParams.get('tab');
    const postType = urlParams.get('post_type');
    
    // Only run on registration roles list view (no tab or tab=list)
    if (postType !== 'b2bsk_reg_role' || (tab && tab !== 'list')) {
        return;
    }
    
    // Debug: Check if we have jQuery UI sortable
    if (typeof $.fn.sortable === 'undefined') {
        console.error('jQuery UI Sortable is not loaded');
        return;
    }
    
    // Initialize sortable with a small delay to ensure DOM is ready
    function initializeSortable() {
        // Check if we have the new card layout or old table layout
        if ($('.b2bsk-content-collection').length > 0) {
            console.log('Initializing sortable for registration roles cards');
            
            $('.b2bsk-content-collection').sortable({
                items: '.b2bsk-content-widget',
                cursor: 'move',
                tolerance: 'pointer',
                forcePlaceholderSize: true,
                placeholder: 'b2bsk-card-placeholder',
                start: function(event, ui) {
                    console.log('Card drag started');
                    ui.item.addClass('b2bsk-dragging');
                    ui.placeholder.height(ui.item.outerHeight());
                },
                stop: function(event, ui) {
                    console.log('Card drag stopped');
                    ui.item.removeClass('b2bsk-dragging');
                    
                    // Get the new order
                    var roleOrder = [];
                    $('.b2bsk-content-widget .b2bsk-role-card').each(function() {
                        var roleId = $(this).data('role-id');
                        if (roleId) {
                            roleOrder.push(roleId);
                        }
                    });
                    
                    console.log('New role order:', roleOrder);
                    
                    // Send AJAX request to update order
                    if (roleOrder.length > 0) {
                        updateRoleOrder(roleOrder);
                    }
                }
            });
            
            // Add info box above the grid if not already present
            if ($('.b2bsk-sort-info-box').length === 0) {
                var infoBox = $('<div class="b2bsk-sort-info-box"><p><span class="dashicons dashicons-info"></span> <strong>Tip:</strong> Drag cards to reorder registration roles. This affects the order they appear in the registration dropdown. Changes are saved automatically.</p></div>');
                $('.b2bsk-content-collection').before(infoBox);
            }
            
        } else if ($('#the-list').length > 0) {
            // Legacy table layout support
            console.log('Initializing sortable for registration roles table');
            console.log('Drag handles found:', $('.b2bsk-drag-handle').length);
            
            // If no drag handles found yet, try again with a limit
            if ($('.b2bsk-drag-handle').length === 0) {
                // Add a retry counter to prevent infinite loops
                if (!window.b2bskSortableRetries) {
                    window.b2bskSortableRetries = 0;
                }
                
                if (window.b2bskSortableRetries < 10) {
                    window.b2bskSortableRetries++;
                    console.log('No drag handles found, retrying in 100ms... (attempt ' + window.b2bskSortableRetries + '/10)');
                    setTimeout(initializeSortable, 100);
                } else {
                    console.log('Max retry attempts reached, stopping sortable initialization');
                }
                return;
            }
        
            $('#the-list').sortable({
                items: 'tr',
                handle: '.b2bsk-drag-handle',
                cursor: 'move',
                axis: 'y',
                containment: 'parent',
                scrollSensitivity: 40,
                tolerance: 'pointer',
                forcePlaceholderSize: true,
                helper: function(event, ui) {
                    // Create a helper that maintains column widths
                    var $originals = ui.children();
                    var $helper = ui.clone();
                    $helper.children().each(function(index) {
                        $(this).width($originals.eq(index).width());
                    });
                    return $helper;
                },
                placeholder: 'b2bsk-drag-placeholder',
                start: function(event, ui) {
                    console.log('Drag started');
                    ui.item.addClass('b2bsk-dragging');
                    ui.placeholder.html('<td colspan="' + ui.item.find('td').length + '"></td>');
                },
                stop: function(event, ui) {
                    console.log('Drag stopped');
                    ui.item.removeClass('b2bsk-dragging');
                    
                    // Get the new order
                    var roleOrder = [];
                    $('#the-list tr').each(function() {
                        var $row = $(this);
                        var postId = $row.attr('id');
                        
                        if (postId && postId.indexOf('post-') === 0) {
                            // Extract ID from "post-123" format
                            postId = postId.replace('post-', '');
                            roleOrder.push(postId);
                        }
                    });
                    
                    console.log('New role order:', roleOrder);
                    
                    // Send AJAX request to update order
                    if (roleOrder.length > 0) {
                        updateRoleOrder(roleOrder);
                    }
                }
            });
            
            // Add sortable class to table for proper WordPress styling
            $('#the-list').closest('.wp-list-table').addClass('sortable');
            
            // Add info box above the table if not already present
            if ($('.b2bsk-sort-info-box').length === 0) {
                var infoBox = $('<div class="b2bsk-sort-info-box"><p><span class="dashicons dashicons-info"></span> <strong>Tip:</strong> Drag rows by the handle to reorder registration roles. This affects the order they appear in the registration dropdown. Changes are saved automatically.</p></div>');
                $('.wp-list-table').before(infoBox);
            }
        } else {
            console.log('No sortable container found for registration roles');
        }
    }
    
    // Start initialization
    setTimeout(initializeSortable, 50);
    
    /**
     * Update role order via AJAX
     * @param {Array} roleOrder - Array of post IDs in new order
     */
    function updateRoleOrder(roleOrder) {
        // Show loading indicator
        var loadingIndicator = $('<div class="b2bsk-loading-indicator"><div class="b2bsk-spinner"></div> Updating role order...</div>');
        $('body').append(loadingIndicator);
        
        $.ajax({
            url: b2bsk_reg_roles_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'b2bsk_update_reg_role_order',
                role_order: roleOrder,
                nonce: b2bsk_reg_roles_admin.nonce
            },
            success: function(response) {
                loadingIndicator.remove();
                
                if (response.success) {
                    // Update the sort order numbers in the table
                    $('#the-list tr').each(function(index) {
                        var $sortOrderCell = $(this).find('.b2bsk-sort-order-number');
                        if ($sortOrderCell.length > 0) {
                            $sortOrderCell.text(index + 1);
                        }
                    });
                    
                    // Show success message temporarily
                    var successMessage = $('<div class="notice notice-success is-dismissible" style="margin: 10px 0;"><p>' + response.data.message + '</p></div>');
                    $('.wp-list-table').before(successMessage);
                    
                    // Auto-dismiss success message after 3 seconds
                    setTimeout(function() {
                        successMessage.fadeOut();
                    }, 3000);
                } else {
                    console.error('Error updating role order:', response.data.message);
                    
                    // Show error message
                    var errorMessage = $('<div class="notice notice-error is-dismissible" style="margin: 10px 0;"><p>Error: ' + response.data.message + '</p></div>');
                    $('.wp-list-table').before(errorMessage);
                }
            },
            error: function(xhr, status, error) {
                loadingIndicator.remove();
                console.error('AJAX error updating role order:', error);
                
                // Show error message
                var errorMessage = $('<div class="notice notice-error is-dismissible" style="margin: 10px 0;"><p>Error updating role order. Please try again.</p></div>');
                $('.wp-list-table').before(errorMessage);
            }
        });
    }
    
    /**
     * Handle status toggle button clicks
     */
    $(document).on('click', '.b2bsk-status-toggle', function(e) {
        e.preventDefault();
        
        const $button = $(this);
        const roleId = $button.data('role-id');
        const nonce = $button.data('nonce');
        const currentStatus = $button.hasClass('b2bsk-status-enabled') ? 'publish' : 'draft';
        const newStatus = currentStatus === 'publish' ? 'draft' : 'publish';
        
        // Disable button during request
        $button.prop('disabled', true).css('opacity', '0.6');
        
        $.ajax({
            url: b2bsk_reg_roles_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'b2bsk_toggle_reg_role_status',
                role_id: roleId,
                nonce: nonce
            },
            success: function(response) {
                if (response.success) {
                    // Update button appearance and text
                    $button.removeClass('b2bsk-status-enabled b2bsk-status-disabled');
                    
                    if (response.data.new_status === 'publish') {
                        $button.addClass('b2bsk-status-enabled');
                        $button.text(b2bsk_reg_roles_admin.strings.published || 'Published');
                    } else {
                        $button.addClass('b2bsk-status-disabled');
                        $button.text(b2bsk_reg_roles_admin.strings.draft || 'Draft');
                    }
                    
                    // Update the nonce for next request
                    $button.data('nonce', response.data.new_nonce);
                    
                } else {
                    console.error('Error toggling role status:', response.data.message);
                    alert('Error: ' + response.data.message);
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX error toggling role status:', error);
                alert('Error updating status. Please try again.');
            },
            complete: function() {
                // Re-enable button
                $button.prop('disabled', false).css('opacity', '1');
            }
        });
    });
});
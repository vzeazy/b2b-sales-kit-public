/**
 * Checkout Fields Sortable Interface
 *
 * Handles drag-and-drop reordering of checkout fields in the admin list table.
 * Uses jQuery UI Sortable with AJAX persistence.
 */

jQuery(document).ready(function($) {
    'use strict';

    const CheckoutFieldsSortable = {
        
        init() {
            this.initSortable();
            this.bindEvents();
        },

        initSortable() {
            const $tbody = $('#the-list');
            
            if (!$tbody.length) {
                return;
            }

            $tbody.sortable({
                items: '> tr',
                axis: 'y',
                helper: this.createSortHelper,
                placeholder: 'b2bsk-sort-placeholder',
                start: this.onSortStart,
                update: this.onSortUpdate,
                cursor: 'move',
                tolerance: 'pointer',
                opacity: 0.8,
                scroll: true,
                scrollSensitivity: 40,
                scrollSpeed: 40
            });

            // Add sortable indicators
            this.addSortableIndicators();
        },

        createSortHelper(event, ui) {
            // Create a helper that maintains the original width
            const $original = ui.clone();
            const $helper = $('<tr class="b2bsk-sort-helper"></tr>');
            
            $original.children().each(function() {
                $helper.append($('<td></td>').width($(this).width()));
            });
            
            $helper.width(ui.width());
            return $helper;
        },

        onSortStart(event, ui) {
            // Add visual feedback
            ui.placeholder.html('<td colspan="' + ui.item.children().length + '"><div class="b2bsk-sort-placeholder-inner">Drop here</div></td>');
            ui.item.addClass('b2bsk-sorting');
            
            // Store original position for potential rollback
            ui.item.data('original-index', ui.item.index());
        },

        onSortUpdate(event, ui) {
            ui.item.removeClass('b2bsk-sorting');
            
            const fieldOrder = CheckoutFieldsSortable.getFieldOrder();
            const originalIndex = ui.item.data('original-index');
            
            // Show loading indicator
            CheckoutFieldsSortable.showLoadingIndicator();
            
            // Send AJAX request to update order
            $.ajax({
                url: b2bskCheckoutFields.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_reorder_checkout_fields',
                    field_order: fieldOrder.join(','),
                    nonce: b2bskCheckoutFields.nonce
                },
                success(response) {
                    CheckoutFieldsSortable.hideLoadingIndicator();
                    
                    if (response.success) {
                        CheckoutFieldsSortable.showNotice('success', b2bskCheckoutFields.strings.reorder_success);
                        CheckoutFieldsSortable.updatePriorityDisplays();
                    } else {
                        CheckoutFieldsSortable.handleSortError(ui, originalIndex, response.data || b2bskCheckoutFields.strings.reorder_error);
                    }
                },
                error(xhr, status, error) {
                    CheckoutFieldsSortable.hideLoadingIndicator();
                    CheckoutFieldsSortable.handleSortError(ui, originalIndex, b2bskCheckoutFields.strings.reorder_error);
                    console.error('Sort error:', error);
                }
            });
        },

        getFieldOrder() {
            const fieldOrder = [];
            $('#the-list tr').each(function() {
                const fieldId = $(this).find('.check-column input[type="checkbox"]').val();
                if (fieldId && fieldId !== 'on') {
                    fieldOrder.push(parseInt(fieldId));
                }
            });
            return fieldOrder;
        },

        handleSortError(ui, originalIndex, message) {
            // Revert to original position
            const $tbody = ui.item.parent();
            const $rows = $tbody.children('tr');
            
            if (originalIndex < $rows.length) {
                ui.item.insertBefore($rows.eq(originalIndex));
            } else {
                $tbody.append(ui.item);
            }
            
            this.showNotice('error', message);
        },

        updatePriorityDisplays() {
            // Update priority display values to reflect new order
            let priority = 10;
            $('#the-list tr').each(function() {
                const $prioritySpan = $(this).find('.priority-value');
                if ($prioritySpan.length) {
                    $prioritySpan.text(priority);
                }
                priority += 10;
            });
        },

        addSortableIndicators() {
            // Add drag handles to each row
            $('#the-list tr').each(function() {
                const $row = $(this);
                const $titleCell = $row.find('.column-title');
                
                if ($titleCell.length) {
                    const $handle = $('<span class="b2bsk-drag-handle dashicons dashicons-move" title="Drag to reorder"></span>');
                    $titleCell.prepend($handle);
                }
            });

            // Add CSS for drag handles
            if (!$('#b2bsk-sortable-styles').length) {
                const styles = `
                    <style id="b2bsk-sortable-styles">
                        .b2bsk-drag-handle {
                            color: #c3c4c7;
                            cursor: move;
                            margin-right: 8px;
                            vertical-align: middle;
                        }
                        .b2bsk-drag-handle:hover {
                            color: #135e96;
                        }
                        .b2bsk-sort-helper {
                            background: #f0f0f1;
                            border: 2px dashed #c3c4c7;
                        }
                        .b2bsk-sort-placeholder {
                            height: 60px;
                            background: rgba(135, 196, 244, 0.1);
                            border: 2px dashed #87c4f4;
                        }
                        .b2bsk-sort-placeholder-inner {
                            text-align: center;
                            padding: 20px;
                            color: #646970;
                            font-style: italic;
                        }
                        .b2bsk-sorting {
                            opacity: 0.5;
                        }
                        .b2bsk-loading-overlay {
                            position: fixed;
                            top: 0;
                            left: 0;
                            width: 100%;
                            height: 100%;
                            background: rgba(255, 255, 255, 0.8);
                            z-index: 100000;
                            display: none;
                        }
                        .b2bsk-loading-spinner {
                            position: absolute;
                            top: 50%;
                            left: 50%;
                            transform: translate(-50%, -50%);
                            background: white;
                            padding: 20px;
                            border-radius: 4px;
                            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
                        }
                    </style>
                `;
                $('head').append(styles);
            }

            // Add loading overlay
            if (!$('#b2bsk-loading-overlay').length) {
                const $overlay = $(`
                    <div id="b2bsk-loading-overlay" class="b2bsk-loading-overlay">
                        <div class="b2bsk-loading-spinner">
                            <span class="spinner is-active"></span>
                            <span>Updating field order...</span>
                        </div>
                    </div>
                `);
                $('body').append($overlay);
            }
        },

        showLoadingIndicator() {
            $('#b2bsk-loading-overlay').fadeIn(200);
        },

        hideLoadingIndicator() {
            $('#b2bsk-loading-overlay').fadeOut(200);
        },

        showNotice(type, message) {
            // Remove existing notices
            $('.b2bsk-admin-notice').remove();
            
            const noticeClass = type === 'success' ? 'notice-success' : 'notice-error';
            const $notice = $(`
                <div class="notice ${noticeClass} is-dismissible b2bsk-admin-notice">
                    <p>${message}</p>
                </div>
            `);
            
            $('.wrap h1').after($notice);
            
            // Auto-hide success notices
            if (type === 'success') {
                setTimeout(() => {
                    $notice.fadeOut();
                }, 3000);
            }

            // Handle dismiss button
            $notice.on('click', '.notice-dismiss', function() {
                $notice.fadeOut();
            });
        },

        bindEvents() {
            // Handle bulk actions that might affect order
            $(document).on('submit', '#posts-filter', function() {
                const action = $('#bulk-action-selector-top').val() || $('#bulk-action-selector-bottom').val();
                
                if (action === 'trash' || action === 'delete') {
                    // Reset sortable after bulk delete
                    setTimeout(() => {
                        location.reload();
                    }, 1000);
                }
            });

            // Handle individual delete actions
            $(document).on('click', '.submitdelete', function() {
                setTimeout(() => {
                    location.reload();
                }, 1000);
            });

            // Handle quick edit saves that might affect order
            $(document).on('click', '.save', function() {
                const $row = $(this).closest('tr');
                if ($row.hasClass('inline-editor')) {
                    setTimeout(() => {
                        CheckoutFieldsSortable.updatePriorityDisplays();
                    }, 500);
                }
            });

            // Keyboard navigation for sortable items
            $(document).on('keydown', '#the-list tr', function(e) {
                if (!$(this).is(':focus')) {
                    return;
                }

                const $row = $(this);
                let $target = null;

                switch (e.which) {
                    case 38: // Up arrow
                        $target = $row.prev('tr');
                        break;
                    case 40: // Down arrow  
                        $target = $row.next('tr');
                        break;
                    default:
                        return;
                }

                if ($target && $target.length) {
                    e.preventDefault();
                    
                    if (e.shiftKey) {
                        // Move row with Shift+Arrow
                        if (e.which === 38) {
                            $row.insertBefore($target);
                        } else {
                            $row.insertAfter($target);
                        }
                        
                        // Trigger update
                        const fieldOrder = this.getFieldOrder();
                        this.updateFieldOrder(fieldOrder);
                    } else {
                        // Just move focus
                        $target.focus();
                    }
                }
            });

            // Make rows focusable
            $('#the-list tr').attr('tabindex', '0');
        },

        updateFieldOrder(fieldOrder) {
            this.showLoadingIndicator();
            
            $.ajax({
                url: b2bskCheckoutFields.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_reorder_checkout_fields',
                    field_order: fieldOrder.join(','),
                    nonce: b2bskCheckoutFields.nonce
                },
                success: (response) => {
                    this.hideLoadingIndicator();
                    
                    if (response.success) {
                        this.showNotice('success', b2bskCheckoutFields.strings.reorder_success);
                        this.updatePriorityDisplays();
                    } else {
                        this.showNotice('error', response.data || b2bskCheckoutFields.strings.reorder_error);
                        location.reload(); // Reload to reset order
                    }
                },
                error: (xhr, status, error) => {
                    this.hideLoadingIndicator();
                    this.showNotice('error', b2bskCheckoutFields.strings.reorder_error);
                    console.error('Update error:', error);
                    location.reload(); // Reload to reset order
                }
            });
        },

        // Public methods for external use
        destroy() {
            $('#the-list').sortable('destroy');
            $('.b2bsk-drag-handle').remove();
            $('#b2bsk-sortable-styles').remove();
            $('#b2bsk-loading-overlay').remove();
        },

        refresh() {
            this.destroy();
            this.init();
        },

        getCurrentOrder() {
            return this.getFieldOrder();
        }
    };

    // Initialize when DOM is ready
    CheckoutFieldsSortable.init();

    // Expose to global scope for external access
    window.CheckoutFieldsSortable = CheckoutFieldsSortable;

    // Handle page refresh after post status changes
    $(document).on('click', '.row-actions a', function(e) {
        const href = $(this).attr('href');
        
        if (href && (href.includes('action=trash') || href.includes('action=untrash'))) {
            // Give time for the action to complete then refresh
            setTimeout(() => {
                location.reload();
            }, 1500);
        }
    });

    // Re-initialize after AJAX requests that might change the list
    $(document).ajaxComplete(function(event, xhr, settings) {
        if (settings.url && settings.url.includes('admin-ajax.php') && 
            settings.data && (settings.data.includes('action=inline-save') || 
            settings.data.includes('action=add-tag'))) {
            setTimeout(() => {
                CheckoutFieldsSortable.refresh();
            }, 500);
        }
    });

    // Handle screen options changes that might affect the table
    $(document).on('change', '#adv-settings input[type="checkbox"]', function() {
        setTimeout(() => {
            CheckoutFieldsSortable.refresh();
        }, 100);
    });

    // Handle pagination that might reset sortable
    $(document).on('click', '.tablenav-pages a, .manage-column a', function() {
        // Don't interfere with pagination and sorting links
        setTimeout(() => {
            if ($('#the-list').length && !$('#the-list').hasClass('ui-sortable')) {
                CheckoutFieldsSortable.init();
            }
        }, 100);
    });
});
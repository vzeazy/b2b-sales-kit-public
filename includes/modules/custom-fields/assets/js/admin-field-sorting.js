/**
 * Field Sorting JavaScript for All Fields Tab
 * 
 * Handles drag and drop reordering of fields in the All Fields list table
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Assets
 */

(function($) {
    'use strict';

    /**
     * Field Sorting Manager
     */
    class FieldSortingManager {
        constructor() {
            this.tableBody = null;
            this.currentContext = this.getCurrentContext();
            this.isProcessing = false;
            
            this.init();
        }

        /**
         * Initialize the field sorting functionality
         */
        init() {
            this.bindElements();
            this.initializeSortable();
            this.bindEvents();
            
        }

        /**
         * Bind DOM elements
         */
        bindElements() {
            this.tableBody = $('#the-list');
            
            if (!this.tableBody.length) {
                return;
            }
        }

        /**
         * Get current context from URL or form
         */
        getCurrentContext() {
            const urlParams = new URLSearchParams(window.location.search);
            const contextFromUrl = urlParams.get('context');
            
            if (contextFromUrl && contextFromUrl !== 'all') {
                return contextFromUrl;
            }
            
            // Check context filter dropdown
            const contextFilter = $('#context-filter');
            if (contextFilter.length && contextFilter.val() !== 'all') {
                return contextFilter.val();
            }
            
            return 'all';
        }

        /**
         * Initialize jQuery UI sortable
         */
        initializeSortable() {
            if (!this.tableBody || !this.tableBody.length) {
                return;
            }

            // Destroy existing sortable if present
            if (this.tableBody.hasClass('ui-sortable')) {
                this.tableBody.sortable('destroy');
            }

            // Initialize sortable
            this.tableBody.sortable({
                items: 'tr:not(.no-items)',
                handle: '.b2bsk-sort-handle',
                axis: 'y',
                placeholder: 'b2bsk-field-sort-placeholder',
                cursor: 'move',
                opacity: 0.8,
                tolerance: 'pointer',
                
                helper: (e, tr) => {
                    // Preserve original column widths in helper
                    const $originals = tr.children();
                    const $helper = tr.clone();
                    $helper.children().each(function(index) {
                        $(this).width($originals.eq(index).width());
                    });
                    return $helper;
                },
                
                start: (e, ui) => {
                    // Add visual feedback
                    ui.item.addClass('b2bsk-sorting-active');
                    ui.placeholder.html('<td colspan="' + ui.item.children().length + '"></td>');
                },
                
                stop: (e, ui) => {
                    ui.item.removeClass('b2bsk-sorting-active');
                },

                update: (e, ui) => {
                    this.handleSortUpdate();
                }
            });
        }

        /**
         * Handle sort order update
         */
        handleSortUpdate() {
            if (this.isProcessing) {
                return;
            }
            
            this.isProcessing = true;
            
            // Get new field order
            const fieldOrder = [];
            this.tableBody.find('tr:not(.no-items)').each(function(index) {
                const $row = $(this);
                const fieldId = $row.find('[data-field-id]').data('field-id');
                
                if (fieldId) {
                    fieldOrder.push({
                        id: fieldId,
                        order: index + 1
                    });
                }
            });
            
            if (fieldOrder.length === 0) {
                this.isProcessing = false;
                return;
            }
            
            // Send AJAX request using the existing working endpoint
            $.ajax({
                url: window.b2bskGroupManagement?.ajaxUrl || ajaxurl,
                type: 'POST',
                data: {
                    action: 'b2bsk_update_field_order',
                    nonce: window.b2bskGroupManagement?.nonce || '',
                    group_id: 0, // Use 0 for "all fields" context
                    field_order: fieldOrder.map(item => item.id)
                },
                success: (response) => {
                    // Check if response is HTML (indicates an error)
                    if (typeof response === 'string' && response.includes('<!DOCTYPE html>')) {
                        this.showNotice('Server error occurred. Please check server logs.', 'error');
                        this.revertSortOrder();
                        return;
                    }
                    
                    if (response.success) {
                        const successMsg = response.data?.message || 'Field order updated successfully.';
                        this.showNotice(successMsg, 'success');
                        this.updateOrderNumbers();
                        
                        // Clear list table cache to ensure page reload shows correct order
                        this.clearListTableCache();
                    } else {
                        const errorMsg = response.data?.message || 'Error updating field order.';
                        this.showNotice(errorMsg, 'error');
                        this.revertSortOrder();
                    }
                },
                error: (xhr, status, error) => {
                    const errorMsg = 'Error updating field order.';
                    this.showNotice(errorMsg, 'error');
                    this.revertSortOrder();
                },
                complete: () => {
                    this.isProcessing = false;
                }
            });
        }

        /**
         * Update order numbers in the UI
         */
        updateOrderNumbers() {
            this.tableBody.find('tr:not(.no-items)').each(function(index) {
                const $orderNumber = $(this).find('.b2bsk-order-number');
                if ($orderNumber.length) {
                    $orderNumber.text(index + 1);
                }
            });
        }

        /**
         * Revert sort order (placeholder - would need to store original order)
         */
        revertSortOrder() {
            // For now, just refresh the page to restore proper order
            window.location.reload();
        }

        /**
         * Show admin notice
         */
        showNotice(message, type = 'info') {
            // Create notice element
            const $notice = $('<div>', {
                class: `notice notice-${type} is-dismissible b2bsk-sort-notice`,
                html: `<p>${message}</p><button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button>`
            });
            
            // Insert after h1 or at top of wrap
            const $target = $('.wrap h1, .wrap .wp-heading-inline').first();
            if ($target.length) {
                $target.after($notice);
            } else {
                $('.wrap').prepend($notice);
            }
            
            // Auto-dismiss after 3 seconds for success messages
            if (type === 'success') {
                setTimeout(() => {
                    $notice.fadeOut(300, function() {
                        $(this).remove();
                    });
                }, 3000);
            }
        }

        /**
         * Bind additional events
         */
        bindEvents() {
            // Handle context changes (reinitialize for new context)
            $(document).on('b2bsk:content_updated', (e, tab) => {
                if (tab === 'all' && !this.isProcessing) {
                    this.currentContext = this.getCurrentContext();
                    this.bindElements();
                    this.initializeSortable();
                }
            });
            
            // Handle notice dismissal
            $(document).on('click', '.b2bsk-sort-notice .notice-dismiss', function() {
                $(this).closest('.notice').fadeOut(300, function() {
                    $(this).remove();
                });
            });
        }

        /**
         * Clear list table cache to ensure fresh data on reload
         */
        clearListTableCache() {
            $.ajax({
                url: window.b2bskGroupManagement?.ajaxUrl || ajaxurl,
                type: 'POST',
                data: {
                    action: 'b2bsk_clear_field_list_cache',
                    nonce: window.b2bskGroupManagement?.nonce || ''
                }
            });
        }

        /**
         * Reinitialize sorting (called after AJAX content updates)
         */
        reinitialize() {
            this.currentContext = this.getCurrentContext();
            this.bindElements();
            this.initializeSortable();
        }
    }

    // Initialize when DOM is ready
    $(document).ready(function() {
        // Only initialize on the All Fields tab
        const urlParams = new URLSearchParams(window.location.search);
        const currentTab = urlParams.get('tab') || 'all';
        
        if (currentTab === 'all' && $('#the-list').length) {
            window.b2bskFieldSorting = new FieldSortingManager();
        }
    });

    // Make available globally for reinitializations
    window.B2BSK_FieldSortingManager = FieldSortingManager;

})(jQuery);
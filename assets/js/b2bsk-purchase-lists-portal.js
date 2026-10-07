/**
 * B2B Sales Kit Purchase Lists Portal JavaScript
 * 
 * Handles the purchase lists functionality in the B2B Portal
 * 
 * @package B2BSalesKit
 * @since 1.0.0
 */

(function($) {
    'use strict';

    const B2BSKPurchaseLists = {
        
        /**
         * Initialize purchase lists functionality
         */
        init: function() {
            this.bindEvents();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Toggle list details (accordion functionality)
            $(document).on('click', '.toggle-list-details', this.handleToggleDetails.bind(this));
            
            // Add list to order
            $(document).on('click', '.add-list-to-order', this.handleAddToOrder.bind(this));
            
            // Delete list
            $(document).on('click', '.delete-list', this.handleDeleteList.bind(this));
            
            // Edit list name
            $(document).on('click', '.edit-list-name', this.handleEditName.bind(this));
        },

        /**
         * Handle toggle list details (accordion)
         */
        handleToggleDetails: function(e) {
            e.preventDefault();
            
            const $link = $(e.currentTarget);
            const listId = $link.data('list-id');
            const $row = $link.closest('tr');
            const $detailsRow = $row.next('.list-details-row');
            const $icon = $link.find('.accordion-icon');
            
            if ($detailsRow.is(':visible')) {
                // Close details
                $detailsRow.hide();
                $icon.removeClass('dashicons-arrow-down').addClass('dashicons-arrow-right');
            } else {
                // Close all other open details
                $('.list-details-row').hide();
                $('.accordion-icon').removeClass('dashicons-arrow-down').addClass('dashicons-arrow-right');
                
                // Show this details row
                $detailsRow.show();
                $icon.removeClass('dashicons-arrow-right').addClass('dashicons-arrow-down');
                
                // Load list items if not already loaded
                const $content = $detailsRow.find('.list-items-table');
                if ($content.is(':empty')) {
                    this.loadListItems(listId, $content);
                }
            }
        },

        /**
         * Load list items via AJAX
         */
        loadListItems: function(listId, $container) {
            const $spinner = $container.siblings('.loading-spinner');
            $spinner.show();
            
            $.ajax({
                url: b2bsk_purchase_lists_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_get_purchase_list_items',
                    list_id: listId,
                    nonce: b2bsk_purchase_lists_vars.nonce
                },
                success: (response) => {
                    $spinner.hide();
                    
                    if (response.success) {
                        $container.html(response.data.html);
                    } else {
                        $container.html('<p class="error">' + (response.data || b2bsk_purchase_lists_vars.i18n.error) + '</p>');
                    }
                },
                error: () => {
                    $spinner.hide();
                    $container.html('<p class="error">' + b2bsk_purchase_lists_vars.i18n.error + '</p>');
                }
            });
        },

        /**
         * Handle add list to order
         */
        handleAddToOrder: function(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const listId = $button.data('list-id');
            
            if ($button.hasClass('loading')) {
                return;
            }
            
            $button.addClass('loading').prop('disabled', true);
            const originalText = $button.html();
            $button.text(b2bsk_purchase_lists_vars.i18n.adding);
            
            $.ajax({
                url: b2bsk_purchase_lists_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_get_purchase_list_items',
                    list_id: listId,
                    nonce: b2bsk_purchase_lists_vars.nonce
                },
                success: (response) => {
                    if (response.success && response.data.items) {
                        // Add items to LiveOrder
                        if (window.B2BSK && window.B2BSK.LiveOrder) {
                            const liveOrder = window.B2BSK.LiveOrder.getInstance();
                            
                            response.data.items.forEach(item => {
                                liveOrder.addItem({
                                    product_id: item.product_id,
                                    name: item.name,
                                    sku: item.sku,
                                    price: item.price,
                                    quantity: item.quantity
                                });
                            });
                            
                            // Show success message
                            $button.text(b2bsk_purchase_lists_vars.i18n.added);
                            $button.addClass('success');
                            
                            setTimeout(() => {
                                $button.removeClass('loading success').prop('disabled', false);
                                $button.html(originalText);
                            }, 2000);
                        }
                    } else {
                        $button.removeClass('loading').prop('disabled', false);
                        $button.html(originalText);
                        alert(response.data || b2bsk_purchase_lists_vars.i18n.error);
                    }
                },
                error: () => {
                    $button.removeClass('loading').prop('disabled', false);
                    $button.html(originalText);
                    alert(b2bsk_purchase_lists_vars.i18n.error);
                }
            });
        },

        /**
         * Handle delete list
         */
        handleDeleteList: function(e) {
            e.preventDefault();
            
            if (!confirm(b2bsk_purchase_lists_vars.i18n.confirm_delete)) {
                return;
            }
            
            const $button = $(e.currentTarget);
            const listId = $button.data('list-id');
            const $row = $button.closest('tr');
            const $detailsRow = $row.next('.list-details-row');
            
            $button.prop('disabled', true);
            
            $.ajax({
                url: b2bsk_purchase_lists_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_delete_purchase_list',
                    list_id: listId,
                    nonce: b2bsk_purchase_lists_vars.nonce
                },
                success: (response) => {
                    if (response.success) {
                        // Remove both the main row and details row
                        $row.fadeOut(() => $row.remove());
                        $detailsRow.fadeOut(() => $detailsRow.remove());
                        
                        // Check if table is now empty
                        if ($('.b2bsk-purchase-list-row').length === 1) {
                            location.reload();
                        }
                    } else {
                        $button.prop('disabled', false);
                        alert(response.data || b2bsk_purchase_lists_vars.i18n.error);
                    }
                },
                error: () => {
                    $button.prop('disabled', false);
                    alert(b2bsk_purchase_lists_vars.i18n.error);
                }
            });
        },

        /**
         * Handle edit list name
         */
        handleEditName: function(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const listId = $button.data('list-id');
            const $nameCell = $button.closest('tr').find('.list-name a');
            const currentName = $nameCell.text().trim();
            
            const newName = prompt('Enter new list name:', currentName);
            
            if (!newName || newName === currentName) {
                return;
            }
            
            $.ajax({
                url: b2bsk_purchase_lists_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_update_purchase_list_name',
                    list_id: listId,
                    list_name: newName,
                    nonce: b2bsk_purchase_lists_vars.nonce
                },
                success: (response) => {
                    if (response.success) {
                        $nameCell.contents().last().replaceWith(' ' + newName);
                    } else {
                        alert(response.data || b2bsk_purchase_lists_vars.i18n.error);
                    }
                },
                error: () => {
                    alert(b2bsk_purchase_lists_vars.i18n.error);
                }
            });
        }
    };

    // Initialize when DOM is ready
    $(document).ready(function() {
        B2BSKPurchaseLists.init();
    });

})(jQuery);
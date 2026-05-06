/**
 * B2B Sales Kit Reorder & Purchase Lists JavaScript
 * 
 * Unified script for handling reorder functionality and purchase lists
 * with consistent accordion interface and LiveOrder integration
 * 
 * @package B2BSalesKit
 * @since 1.0.0
 */

(function($) {
    'use strict';

    const B2BSKReorder = {
        
        /**
         * Initialize functionality
         */
        init: function() {
            this.bindEvents();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Purchase Lists: View button (accordion)
            $(document).on('click', '.b2bsk-list-view-btn', this.handleListView.bind(this));
            
            // Purchase Lists: Add to order
            $(document).on('click', '.b2bsk-add-list-to-order-btn', this.handleAddListToOrder.bind(this));
            
            // Purchase Lists: Delete list
            $(document).on('click', '.b2bsk-delete-list-btn', this.handleDeleteList.bind(this));
            
            // Purchase Lists: Edit list name
            $(document).on('click', '.b2bsk-edit-list-name-btn', this.handleEditListName.bind(this));
            
            // Purchase Lists: Add all items from expanded view
            $(document).on('click', '.add-list-to-order', this.handleAddListToOrder.bind(this));
            
            // Re-order Pad: Add individual item
            $(document).on('click', '.reorder-add-btn', this.handleReorderAddItem.bind(this));
            
            // Re-order Pad: Quantity changes  
            $(document).on('input change', '.reorder-quantity-input', this.handleReorderQuantityChange.bind(this));
        },

        /**
         * Handle list view button click (accordion)
         */
        handleListView: function(e) {
            e.preventDefault();
            console.log('B2BSK Reorder: View button clicked', e);
            
            const $link = $(e.currentTarget);
            const $row = $link.closest('tr');
            const listId = $link.data('list-id');
            console.log('B2BSK Reorder: List ID:', listId);
            
            // Check if details row already exists
            let $detailsRow = $row.next('.list-details-row');
            
            if ($detailsRow.length) {
                // Toggle existing row
                $detailsRow.toggle();
                $link.toggleClass('expanded');
                return;
            }

            // Create loading row
            $detailsRow = $('<tr class="list-details-row loading"><td colspan="4"><div class="list-details-content"><span class="spinner is-active"></span> ' + b2bsk_reorder_vars.i18n.loading_items + '</div></td></tr>');
            $row.after($detailsRow);
            $link.addClass('expanded');

            // Load list items
            this.loadPurchaseListItems(listId, $detailsRow);
        },

        /**
         * Load purchase list items via AJAX
         */
        loadPurchaseListItems: function(listId, $detailsRow) {
            $.ajax({
                url: b2bsk_order_actions_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_get_purchase_list_items',
                    list_id: listId,
                    nonce: b2bsk_order_actions_vars.nonce
                },
                success: (response) => {
                    if (response.success && response.data.html) {
                        $detailsRow.removeClass('loading');
                        $detailsRow.find('.list-details-content').html(response.data.html);
                        
                        // Store items data for quick access
                        $detailsRow.data('items', response.data.items);
                    } else {
                        $detailsRow.find('.list-details-content').html('<p class="error">' + (response.data || b2bsk_reorder_vars.i18n.no_items_found) + '</p>');
                    }
                },
                error: () => {
                    $detailsRow.find('.list-details-content').html('<p class="error">' + b2bsk_reorder_vars.i18n.add_to_cart_error + '</p>');
                }
            });
        },

        /**
         * Handle add purchase list to order
         */
        handleAddListToOrder: function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const $button = $(e.currentTarget);
            const listId = $button.data('list-id');
            
            if ($button.hasClass('loading')) {
                return;
            }
            
            // Check if we already have items data loaded
            const $row = $button.closest('tr');
            let cachedItems = null;
            
            if ($row.hasClass('list-details-row')) {
                // Button is inside expanded content
                cachedItems = $row.data('items');
            } else {
                // Button is in main row - check if details row exists and has data
                const $detailsRow = $row.next('.list-details-row');
                if ($detailsRow.length) {
                    cachedItems = $detailsRow.data('items');
                }
            }
            
            $button.addClass('loading').prop('disabled', true);
            const originalText = $button.html();
            $button.text(b2bsk_reorder_vars.i18n.loading_items);
            
            // If we have cached items, use them directly
            if (cachedItems && cachedItems.length > 0) {
                this.addItemsToLiveOrder(cachedItems, $button, originalText);
            } else {
                // Fetch items via AJAX
                $.ajax({
                    url: b2bsk_order_actions_vars.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'b2b_sales_kit_get_purchase_list_items',
                        list_id: listId,
                        nonce: b2bsk_order_actions_vars.nonce
                    },
                    success: (response) => {
                        if (response.success && response.data.items) {
                            this.addItemsToLiveOrder(response.data.items, $button, originalText);
                        } else {
                            $button.removeClass('loading').prop('disabled', false).html(originalText);
                            alert(response.data || b2bsk_reorder_vars.i18n.add_to_cart_error);
                        }
                    },
                    error: () => {
                        $button.removeClass('loading').prop('disabled', false).html(originalText);
                        alert(b2bsk_reorder_vars.i18n.add_to_cart_error);
                    }
                });
            }
        },

        /**
         * Add items to LiveOrder
         */
        addItemsToLiveOrder: function(items, $button, originalText) {
            if (window.B2BSK && window.B2BSK.LiveOrder) {
                const liveOrder = window.B2BSK.LiveOrder.getInstance();
                
                items.forEach(item => {
                    liveOrder.addItem({
                        product_id: item.product_id,
                        name: item.name,
                        sku: item.sku,
                        price: parseFloat(item.price) || 0,
                        quantity: parseInt(item.quantity) || 1,
                        variation_id: item.variation_id || 0
                    });
                });
                
                // Show success
                $button.text(b2bsk_reorder_vars.i18n.add_to_cart_success);
                $button.addClass('success');
                
                setTimeout(() => {
                    $button.removeClass('loading success').prop('disabled', false);
                    $button.html(originalText);
                }, 2000);
            } else {
                $button.removeClass('loading').prop('disabled', false).html(originalText);
                console.error('LiveOrder not available');
                alert(b2bsk_reorder_vars.i18n.add_to_cart_error);
            }
        },

        /**
         * Handle delete purchase list
         */
        handleDeleteList: function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            if (!confirm(b2bsk_reorder_vars.i18n.confirm_delete_list)) {
                return;
            }
            
            const $button = $(e.currentTarget);
            const listId = $button.data('list-id');
            const $row = $button.closest('tr');
            const $detailsRow = $row.next('.list-details-row');
            
            $button.prop('disabled', true);
            
            $.ajax({
                url: b2bsk_order_actions_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_delete_purchase_list',
                    list_id: listId,
                    nonce: b2bsk_order_actions_vars.nonce
                },
                success: (response) => {
                    if (response.success) {
                        // Fade out and remove both rows
                        $row.fadeOut(() => $row.remove());
                        if ($detailsRow.length) {
                            $detailsRow.fadeOut(() => $detailsRow.remove());
                        }
                        
                        // Check if table is now empty
                        setTimeout(() => {
                            if ($('.b2bsk-purchase-list-row').length === 0) {
                                location.reload();
                            }
                        }, 400);
                        
                        // Show success message
                        if (b2bsk_reorder_vars.i18n.list_deleted) {
                            this.showNotification(b2bsk_reorder_vars.i18n.list_deleted, 'success');
                        }
                    } else {
                        $button.prop('disabled', false);
                        alert(response.data || b2bsk_reorder_vars.i18n.failed_delete_list);
                    }
                },
                error: () => {
                    $button.prop('disabled', false);
                    alert(b2bsk_reorder_vars.i18n.failed_delete_list);
                }
            });
        },

        /**
         * Handle edit purchase list name
         */
        handleEditListName: function(e) {
            e.preventDefault();
            e.stopPropagation();
            console.log('B2BSK Reorder: Edit button clicked', e);
            
            const $button = $(e.currentTarget);
            const listId = $button.data('list-id');
            const $nameDisplay = $button.siblings('.list-title-display');
            const currentName = $nameDisplay.text().trim();
            
            console.log('B2BSK Reorder: Current name:', currentName, 'List ID:', listId);
            
            const newName = prompt(b2bsk_reorder_vars.i18n.enter_new_list_name, currentName);
            
            if (!newName || newName === currentName) {
                console.log('B2BSK Reorder: Edit cancelled or no change');
                return;
            }
            
            console.log('B2BSK Reorder: New name:', newName);
            
            $.ajax({
                url: b2bsk_order_actions_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_update_purchase_list_name',
                    list_id: listId,
                    list_name: newName,
                    nonce: b2bsk_order_actions_vars.nonce
                },
                success: (response) => {
                    if (response.success) {
                        $nameDisplay.text(' ' + newName);
                        this.showNotification(b2bsk_reorder_vars.i18n.list_name_updated, 'success');
                    } else {
                        alert(response.data || b2bsk_reorder_vars.i18n.failed_update_list_name);
                    }
                },
                error: () => {
                    alert(b2bsk_reorder_vars.i18n.failed_update_list_name);
                }
            });
        },

        /**
         * Handle adding an individual item from the re-order pad
         */
        handleReorderAddItem: function(e) {
            e.preventDefault();
            console.log('B2BSK Reorder: Add button clicked', e);
            
            const $button = $(e.currentTarget);
            const productId = $button.data('product-id');
            const listId = $button.data('list-id');
            
            // Handle Purchase List button (has data-list-id)
            if (listId) {
                console.log('B2BSK Reorder: Loading purchase list', listId);
                this.loadPurchaseListForCart(listId, $button);
                return;
            }
            
            // Handle individual product button (has data-product-id)
            const $quantityInput = $('.reorder-quantity-input[data-product-id="' + productId + '"]');
            
            if (!productId || !$quantityInput.length) {
                console.error('B2BSK Reorder: Missing product ID or quantity input', productId);
                return;
            }
            
            const quantity = parseInt($quantityInput.val()) || 1;
            
            if (quantity <= 0) {
                console.warn('B2BSK Reorder: Invalid quantity', quantity);
                return;
            }
            
            // Build item object from data attributes
            const item = {
                product_id: productId,
                name: $quantityInput.data('product-name') || '',
                sku: $quantityInput.data('product-sku') || '',
                price: parseFloat($quantityInput.data('product-price')) || 0,
                quantity: quantity,
                variation_id: $quantityInput.data('variation-id') || 0
            };
            
            console.log('B2BSK Reorder: Adding item to order', item);
            
            // Use existing LiveOrder integration
            this.addItemsToLiveOrder([item], $button, $button.html());
        },

        /**
         * Handle quantity changes in re-order pad
         */
        handleReorderQuantityChange: function(e) {
            const $input = $(e.target);
            const productId = $input.data('product-id');
            const quantity = parseInt($input.val()) || 0;
            
            console.log('B2BSK Reorder: Quantity changed', productId, quantity);
            
            // Check if we have LiveOrder access
            if (typeof window.B2BSK !== 'undefined' && typeof window.B2BSK.LiveOrder !== 'undefined') {
                const liveOrder = window.B2BSK.LiveOrder.getInstance();
                
                if (quantity > 0) {
                    const existingItem = liveOrder.getItem(productId);
                    if (existingItem) {
                        // Update existing item quantity
                        liveOrder.updateQuantity(productId, quantity);
                        console.log('B2BSK Reorder: Updated item quantity via LiveOrder', productId, quantity);
                    }
                } else {
                    // Remove item if quantity is 0
                    liveOrder.removeItem(productId);
                    console.log('B2BSK Reorder: Removed item via LiveOrder', productId);
                }
            }
        },

        /**
         * Show notification message
         */
        showNotification: function(message, type = 'info') {
            // Remove existing notifications
            $('.b2bsk-notice').remove();
            
            const noticeClass = type === 'error' ? 'woocommerce-error' : 'woocommerce-message';
            const $notice = $('<div class="b2bsk-notice ' + noticeClass + '" role="alert">' + message + '</div>');
            
            $('.b2bsk-purchase-lists-portal').prepend($notice);
            
            // Auto-remove after 5 seconds
            setTimeout(() => {
                $notice.fadeOut(() => $notice.remove());
            }, 5000);
        },

        /**
         * Load purchase list items and add them to cart/LiveOrder
         */
        loadPurchaseListForCart: function(listId, $button) {
            const originalText = $button.html();
            $button.prop('disabled', true).html('<span class="dashicons dashicons-update-alt b2bsk-spinning"></span>');

            $.ajax({
                url: b2bsk_order_actions_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_load_purchase_list',
                    list_id: listId,
                    nonce: b2bsk_order_actions_vars.nonce
                },
                success: (response) => {
                    if (response.success && response.data.items) {
                        console.log('B2BSK Reorder: Purchase list loaded', response.data.items);
                        
                        // Add all items to LiveOrder
                        this.addItemsToLiveOrder(response.data.items, $button, originalText);
                    } else {
                        console.error('B2BSK Reorder: Failed to load purchase list', response);
                        this.showNotification('Error adding items to cart.', 'error');
                        $button.prop('disabled', false).html(originalText);
                    }
                },
                error: (xhr, status, error) => {
                    console.error('B2BSK Reorder: AJAX error loading purchase list', {xhr, status, error});
                    this.showNotification('Error adding items to cart.', 'error');
                    $button.prop('disabled', false).html(originalText);
                }
            });
        }
    };

    // Initialize when DOM is ready
    $(document).ready(function() {
        console.log('B2BSK Reorder: Initializing...');
        B2BSKReorder.init();
        console.log('B2BSK Reorder: Initialized');
    });

})(jQuery);
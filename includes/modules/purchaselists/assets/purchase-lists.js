/**
 * B2B Sales Kit Purchase Lists JavaScript
 * 
 * Handles purchase list functionality including save cart, add to cart, 
 * delete lists, and CSV downloads.
 */
(function($) {
    'use strict';

    var PurchaseLists = {
        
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
            // Save cart as purchase list
            $(document).on('click', '.save-cart-as-list', this.saveCartAsList);
            
            // Add list to cart
            $(document).on('click', '.add-list-to-cart, .add-all-to-cart', this.addListToCart);
            
            // Add individual item to cart
            $(document).on('click', '.add-item-to-cart', this.addItemToCart);
            
            // Delete purchase list
            $(document).on('click', '.delete-list', this.deleteList);
            
            // Download CSV
            $(document).on('click', '.download-list-csv', this.downloadCSV);
            
            // Update list quantities
            $(document).on('click', '.update-list', this.updateList);
            
            // Quantity input changes
            $(document).on('change', '.quantity-input', this.updateSubtotal);
        },

        /**
         * Save current cart as a purchase list
         */
        saveCartAsList: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var $statusDiv = $button.siblings('.status-message');
            var listName = '';
            
            // Check if auto-naming is enabled via data attribute or setting
            var autoName = $button.data('auto-name') || (b2bsk_purchase_lists.settings && b2bsk_purchase_lists.settings.auto_name_lists === 'yes');
            
            if (!autoName) {
                // Get list name from user
                listName = prompt(b2bsk_purchase_lists.strings.list_name_prompt);
                if (listName === null) { // User clicked cancel
                    return;
                }
            }
            
            // Get cart items
            var cartItems = PurchaseLists.getCartItems();
            if (cartItems.length === 0) {
                alert('Your cart is empty. Add some products first.');
                return;
            }
            
            // Show loading state
            $button.prop('disabled', true).text(b2bsk_purchase_lists.strings.saving);
            
            $.ajax({
                url: b2bsk_purchase_lists.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_save_purchase_list',
                    nonce: b2bsk_purchase_lists.nonce,
                    list_name: listName,
                    items: cartItems
                },
                success: function(response) {
                    if (response.success) {
                        var message = response.data.message;
                        var listId = response.data.list_id;
                        
                        // Create enhanced success message with links
                        if (listId) {
                            message = response.data.message + '<br><br>' +
                                '<a href="' + PurchaseLists.getAccountUrl('purchase-list') + listId + '/" style="color: #007cba; text-decoration: underline; margin-right: 15px;">📋 View List</a>' +
                                '<a href="' + PurchaseLists.getAccountUrl('purchase-lists') + '" style="color: #007cba; text-decoration: underline;">📂 Manage All Lists</a>';
                        }
                        
                        PurchaseLists.showMessage($button, message, 'success');
                    } else {
                        PurchaseLists.showMessage($button, response.data || 'An error occurred', 'error');
                    }
                },
                error: function() {
                    PurchaseLists.showMessage($button, b2bsk_purchase_lists.strings.error, 'error');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Save Cart as Purchase List');
                }
            });
        },

        /**
         * Add entire purchase list to cart
         */
        addListToCart: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var listId = $button.data('list-id');
            
            if (!listId) {
                alert('Invalid list ID');
                return;
            }
            
            // Show loading state
            $button.prop('disabled', true).text(b2bsk_purchase_lists.strings.adding_to_cart);
            
            $.ajax({
                url: b2bsk_purchase_lists.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_add_list_to_cart',
                    nonce: b2bsk_purchase_lists.nonce,
                    list_id: listId
                },
                success: function(response) {
                    if (response.success) {
                        PurchaseLists.showMessage($button, response.data.message, 'success');
                        
                        // Optionally redirect to cart
                        if (response.data.cart_url && confirm('Items added to cart. Go to cart?')) {
                            window.location.href = response.data.cart_url;
                        }
                    } else {
                        var message = response.data.message || response.data || 'An error occurred';
                        PurchaseLists.showMessage($button, message, 'error');
                    }
                },
                error: function() {
                    PurchaseLists.showMessage($button, b2bsk_purchase_lists.strings.error, 'error');
                },
                complete: function() {
                    $button.prop('disabled', false).text($button.hasClass('add-all-to-cart') ? 'Add All to Cart' : 'Add to Cart');
                }
            });
        },

        /**
         * Add individual item to cart
         */
        addItemToCart: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var productId = $button.data('product-id');
            var $quantityInput = $button.closest('tr').find('.quantity-input');
            var quantity = $quantityInput.length ? parseInt($quantityInput.val()) : 1;
            
            if (!productId) {
                alert('Invalid product ID');
                return;
            }
            
            // Show loading state
            $button.prop('disabled', true).text(b2bsk_purchase_lists.strings.adding_to_cart);
            
            // Use WooCommerce's add to cart AJAX
            $.ajax({
                url: wc_add_to_cart_params ? wc_add_to_cart_params.ajax_url : b2bsk_purchase_lists.ajax_url,
                type: 'POST',
                data: {
                    action: 'woocommerce_add_to_cart',
                    product_id: productId,
                    quantity: quantity
                },
                success: function(response) {
                    if (response && response.fragments) {
                        // Update cart fragments
                        $(document.body).trigger('added_to_cart', [response.fragments, response.cart_hash]);
                        PurchaseLists.showMessage($button, b2bsk_purchase_lists.strings.added_to_cart, 'success');
                    } else {
                        PurchaseLists.showMessage($button, 'Product added to cart', 'success');
                    }
                },
                error: function() {
                    PurchaseLists.showMessage($button, b2bsk_purchase_lists.strings.error, 'error');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Add to Cart');
                }
            });
        },

        /**
         * Delete purchase list
         */
        deleteList: function(e) {
            e.preventDefault();
            
            if (!confirm(b2bsk_purchase_lists.strings.confirm_delete)) {
                return;
            }
            
            var $button = $(this);
            var listId = $button.data('list-id');
            
            if (!listId) {
                alert('Invalid list ID');
                return;
            }
            
            // Show loading state
            $button.prop('disabled', true);
            
            $.ajax({
                url: b2bsk_purchase_lists.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_delete_purchase_list',
                    nonce: b2bsk_purchase_lists.nonce,
                    list_id: listId
                },
                success: function(response) {
                    if (response.success) {
                        // Remove the list row or redirect
                        var $row = $button.closest('tr');
                        if ($row.length) {
                            $row.fadeOut(300, function() {
                                $(this).remove();
                            });
                        } else {
                            // If on single list page, redirect to lists
                            window.location.href = window.location.href.replace(/purchase-list\/\d+\/?/, 'purchase-lists/');
                        }
                        
                        PurchaseLists.showMessage($button, response.data, 'success');
                    } else {
                        PurchaseLists.showMessage($button, response.data || 'An error occurred', 'error');
                    }
                },
                error: function() {
                    PurchaseLists.showMessage($button, b2bsk_purchase_lists.strings.error, 'error');
                },
                complete: function() {
                    $button.prop('disabled', false);
                }
            });
        },

        /**
         * Download purchase list as CSV
         */
        downloadCSV: function(e) {
            e.preventDefault();
            
            var listId = $(this).data('list-id');
            
            if (!listId) {
                alert('Invalid list ID');
                return;
            }
            
            // Create a form to submit the download request
            var $form = $('<form>')
                .attr('method', 'POST')
                .attr('action', b2bsk_purchase_lists.ajax_url)
                .append($('<input>').attr('name', 'action').attr('value', 'b2b_sales_kit_download_purchase_list_csv'))
                .append($('<input>').attr('name', 'nonce').attr('value', b2bsk_purchase_lists.nonce))
                .append($('<input>').attr('name', 'list_id').attr('value', listId));
            
            $('body').append($form);
            $form.submit();
            $form.remove();
        },

        /**
         * Update purchase list with new quantities
         */
        updateList: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var listId = $button.data('list-id');
            var listName = $button.closest('.b2bsk-purchase-list-single').find('h3').text();
            
            if (!listId) {
                alert('Invalid list ID');
                return;
            }
            
            // Get updated items from the form
            var items = [];
            $button.closest('.b2bsk-purchase-list-single').find('.quantity-input').each(function() {
                var $input = $(this);
                var productId = $input.data('product-id');
                var quantity = parseInt($input.val());
                
                if (productId && quantity > 0) {
                    items.push({
                        product_id: productId,
                        quantity: quantity
                    });
                }
            });
            
            // Show loading state
            $button.prop('disabled', true).text(b2bsk_purchase_lists.strings.saving);
            
            $.ajax({
                url: b2bsk_purchase_lists.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_save_purchase_list',
                    nonce: b2bsk_purchase_lists.nonce,
                    list_id: listId,
                    list_name: listName,
                    items: items
                },
                success: function(response) {
                    if (response.success) {
                        var message = response.data.message + '<br><br>' +
                            '<a href="' + PurchaseLists.getAccountUrl('purchase-list') + listId + '/" style="color: #007cba; text-decoration: underline; margin-right: 15px;">📋 View Updated List</a>' +
                            '<a href="' + PurchaseLists.getAccountUrl('purchase-lists') + '" style="color: #007cba; text-decoration: underline;">📂 Manage All Lists</a>';
                        
                        PurchaseLists.showMessage($button, message, 'success');
                    } else {
                        PurchaseLists.showMessage($button, response.data || 'An error occurred', 'error');
                    }
                },
                error: function() {
                    PurchaseLists.showMessage($button, b2bsk_purchase_lists.strings.error, 'error');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Update List');
                }
            });
        },

        /**
         * Update subtotal when quantity changes
         */
        updateSubtotal: function() {
            var $input = $(this);
            var $row = $input.closest('tr');
            var $subtotalCell = $row.find('.subtotal');
            
            if ($subtotalCell.length) {
                var quantity = parseInt($input.val()) || 0;
                // This is a simple implementation - you might want to get the actual price via AJAX
                // For now, we'll just trigger a visual update
                $subtotalCell.addClass('updating');
                setTimeout(function() {
                    $subtotalCell.removeClass('updating');
                }, 500);
            }
        },

        /**
         * Get current cart items (for saving cart as list)
         */
        getCartItems: function() {
            var items = [];
            
            // Try to get cart items from WooCommerce cart table
            $('.woocommerce-cart-form .cart_item').each(function() {
                var $row = $(this);
                var $productLink = $row.find('.product-name a');
                var $quantityInput = $row.find('.qty');
                
                // Try to get product ID from various sources
                var productId = $quantityInput.attr('name');
                if (productId) {
                    // Extract product ID from name attribute like "cart[abc123][qty]"
                    var matches = productId.match(/cart\[([^\]]+)\]/);
                    if (matches) {
                        var cartKey = matches[1];
                        // This is complex - we might need the cart key to product ID mapping from PHP
                        // For now, try to get it from data attributes or hidden inputs
                        productId = $row.find('[data-product_id], [data-product-id]').attr('data-product_id') || 
                                   $row.find('[data-product_id], [data-product-id]').attr('data-product-id') ||
                                   $row.find('input[name*="[product_id]"]').val();
                    }
                }
                
                var quantity = parseInt($quantityInput.val()) || 1;
                
                if (productId && quantity > 0) {
                    items.push({
                        product_id: parseInt(productId),
                        quantity: quantity,
                        variation_attributes: {} // Could be enhanced to handle variations
                    });
                }
            });
            
            return items;
        },

        /**
         * Get account page URL for purchase lists
         */
        getAccountUrl: function(endpoint) {
            // Try to get the base account URL from WooCommerce
            var baseUrl = '';
            
            // Look for existing account links on the page
            var $accountLink = $('a[href*="/my-account/"]').first();
            if ($accountLink.length) {
                var href = $accountLink.attr('href');
                baseUrl = href.replace(/\/[^\/]*\/?$/, '/');
            } else {
                // Fallback - construct from current domain
                baseUrl = window.location.protocol + '//' + window.location.host + '/my-account/';
            }
            
            return baseUrl + endpoint + '/';
        },

        /**
         * Show a message near a button
         */
        showMessage: function($button, message, type) {
            type = type || 'info';
            
            // Look for existing message container or create one
            var $messageContainer = $button.siblings('.purchase-lists-message');
            if (!$messageContainer.length) {
                $messageContainer = $('<div class="purchase-lists-message"></div>');
                $button.after($messageContainer);
            }
            
            $messageContainer
                .removeClass('success error info')
                .addClass(type)
                .html(message)
                .show();
            
            // Auto-hide after 5 seconds
            setTimeout(function() {
                $messageContainer.fadeOut();
            }, 5000);
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        PurchaseLists.init();
    });

    // Add some basic CSS for messages
    $('head').append(
        '<style>' +
        '.purchase-lists-message { margin: 10px 0; padding: 10px; border-radius: 3px; display: none; } ' +
        '.purchase-lists-message.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; } ' +
        '.purchase-lists-message.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; } ' +
        '.purchase-lists-message.info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; } ' +
        '.updating { opacity: 0.6; transition: opacity 0.3s; }' +
        '</style>'
    );

})(jQuery);
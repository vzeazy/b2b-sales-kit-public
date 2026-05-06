/**
 * Admin Create Order page JavaScript
 *
 * Handles the Customer Command Center with unified state management
 */
(function($) {
    'use strict';

    

    // Initialize on document ready
    $(document).ready(function() {
        // Initialize LiveOrderManager
        LiveOrderManager.init();
        LiveOrderManager.subscribe(function() {
            LiveOrderManager.renderSummary();
        });

        // Initialize Select2 for customer search
        var $customerSelect = $('#b2bsk-customer-search');
        
        if ($customerSelect.length === 0) {
            console.error('Customer search field not found');
            return;
        }
        
        $customerSelect.select2({
            ajax: {
                url: b2bsk_create_order.ajax_url,
                dataType: 'json',
                delay: 250,
                data: function(params) {
                    return {
                        action: 'b2bsk_quickorder_search_customers',
                        term: params.term,
                        nonce: b2bsk_create_order.search_customers_nonce
                    };
                },
                processResults: function(response) {
                    if (response.success && response.data.results) {
                        return {
                            results: response.data.results
                        };
                    }
                    return {
                        results: []
                    };
                },
                cache: true
            },
            minimumInputLength: 2,
            placeholder: $('#b2bsk-customer-search').data('placeholder') || 'Search by name, username, or email...',
            allowClear: true,
            language: {
                searching: function() {
                    return b2bsk_create_order.strings.searching;
                },
                noResults: function() {
                    return b2bsk_create_order.strings.no_results;
                },
                errorLoading: function() {
                    return b2bsk_create_order.strings.error_loading;
                },
                inputTooShort: function() {
                    return b2bsk_create_order.strings.input_too_short;
                }
            }
        });

        // Handle customer selection
        $customerSelect.on('select2:select', function(e) {
            const customer = e.params.data;
            const $commandCenter = $('#b2bsk-customer-command-center');
            const $contextPanel = $('#customer-context-panel');
            
            // Set customer in LiveOrderManager
            LiveOrderManager.setCustomer(customer.id);
            
            // Reset tab cache for new customer
            orderHistoryLoaded = false;
            purchaseListsLoaded = false;
            
            // Add customer ID to URL for persistence
            updateUrlWithCustomer(customer.id);
            
            
            // Show customer context panel
            if (customer.text) {
                // Parse customer text to extract details
                const matches = customer.text.match(/^(.+?)\s*\((.+?)\)(.*)$/);
                if (matches) {
                    $('#customer-name').text(matches[1]);
                    $('#customer-email').text(matches[2]);
                    
                    // Extract group and B2B status from the rest
                    const extra = matches[3] || '';
                    const groupMatch = extra.match(/-\s*(.+?)(?:\s*\[|$)/);
                    if (groupMatch) {
                        $('#customer-group').text(groupMatch[1]).show();
                    } else {
                        $('#customer-group').hide();
                    }
                    
                    if (extra.includes('[B2B]')) {
                        $('#customer-status').text('B2B Customer').addClass('b2b-badge').show();
                    } else {
                        $('#customer-status').hide();
                    }
                }
                $contextPanel.slideDown();
            }
            
            // Show command center with slide animation
            $commandCenter.slideDown(400, function() {
                // Load data for the active tab
                loadActiveTabData();
                
                // Pass the customer ID to React app
                $('#b2bsk-quick-order-root').attr('data-customer-id', customer.id);
                
                // Mount React app if available
                if (typeof window.mountQuickOrderApp === 'function') {
                    window.mountQuickOrderApp();
                } else {
                    // Trigger mount event
                    document.dispatchEvent(new CustomEvent('b2bsk-mount-quick-order-app'));
                }
            });
            
        });

        // Handle customer deselection
        $customerSelect.on('select2:unselect', function(e) {
            resetInterface();
        });

        // Load customer from URL on page load
        setTimeout(function() {
            loadCustomerFromUrl();
        }, 500); // Delay to ensure Select2 is fully initialized

        // Tab switching now uses global B2BSKTabs system
        // Listen for tab activation events from global system
        $(document).on('b2bsk:tab:activated', function(event, data) {
            // Only handle our tabs
            if (data.targetId && data.targetId.indexOf('#tab-') === 0) {
                loadActiveTabData();
            }
        });

        // Change Customer button
        $('#change-customer-btn').on('click', function() {
            if (confirm('This will clear the current order. Continue?')) {
                resetInterface();
            }
        });

        // Clear Order button
        $('#clear-order').on('click', function() {
            if (confirm(b2bsk_create_order.strings.clear_confirm)) {
                LiveOrderManager.clear();
            }
        });

        // Create Draft Order button
        $('#create-draft-order').on('click', function() {
            createDraftOrder();
        });

        // Create Quote button
        $('#create-quote').on('click', function() {
            createQuote();
        });

        // Get Cart Link button
        $('#get-cart-link').on('click', function() {
            generateCartLink();
        });

        // Email Quote button
        $('#email-quote').on('click', function() {
            emailQuote();
        });

        // Event delegation for dynamic elements

        // Quantity inputs in live order summary
        $(document).on('change', '#live-order-summary .quantity-input', function() {
            const $input = $(this);
            const productId = $input.closest('.order-item').data('product-id');
            const newQuantity = parseInt($input.val()) || 0;
            
            LiveOrderManager.updateQuantity(productId, newQuantity);
        });

        // Remove buttons in live order summary
        $(document).on('click', '#live-order-summary .remove-item', function() {
            const productId = $(this).closest('.order-item').data('product-id');
            LiveOrderManager.removeItem(productId);
        });

        // Add to Order buttons in accordion lists
        $(document).on('click', '.accordion-item .add-to-order-btn', function() {
            const $btn = $(this);
            const $item = $btn.closest('.accordion-item');
            const $qtyInput = $item.find('.item-quantity');
            const quantity = parseInt($qtyInput.val()) || 1;
            
            const productData = {
                product_id: $item.data('product-id'),
                name: $item.find('.item-name').text(),
                sku: $item.find('.item-sku').text(),
                price: parseFloat($item.data('price')),
                formatted_price: $item.find('.item-price').text()
            };
            
            LiveOrderManager.addItem(productData, quantity);
            
            // Visual feedback
            $btn.text('Added!').addClass('success');
            setTimeout(function() {
                $btn.text(b2bsk_create_order.strings.add_to_order).removeClass('success');
            }, 1500);
        });

        // Load More Orders button
        $('#load-more-orders').on('click', function() {
            loadOrderHistory(true);
        });

        // Functions

        function loadActiveTabData() {
            const activeTab = $('.b2bsk-tab.active').data('tab');
            
            // Ensure we have a customer selected
            if (!LiveOrderManager.customerId) {
                return;
            }
            
            switch (activeTab) {
                case 'reorder':
                    loadOrderHistory();
                    break;
                case 'purchase-lists':
                    loadPurchaseLists();
                    break;
                case 'pricing':
                    loadCustomerPricing();
                    break;
                // 'quick-order' tab doesn't need data loading as React handles it
            }
        }

        let currentOrderPage = 1;
        let isLoadingOrderHistory = false;
        let orderHistoryLoaded = false;
        function loadOrderHistory(loadMore = false) {
            const customerId = LiveOrderManager.customerId;
            if (!customerId || (isLoadingOrderHistory && !loadMore)) return;
            
            // Don't reload if already loaded, unless explicitly loading more
            if (orderHistoryLoaded && !loadMore) return;
            
            if (!loadMore) {
                currentOrderPage = 1;
                $('#order-history-list').hide();
                $('#tab-reorder .loading-spinner').show();
            }
            
            isLoadingOrderHistory = true;
            
            console.log('Making AJAX call for order history:', {
                action: 'b2bsk_get_customer_order_history',
                customer_id: customerId,
                page: currentOrderPage
            });
            
            $.ajax({
                url: b2bsk_create_order.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_get_customer_order_history',
                    customer_id: customerId,
                    page: currentOrderPage,
                    nonce: b2bsk_create_order.order_history_nonce
                },
                success: function(response) {
                    if (response.success) {
                        renderOrderHistory(response.data, loadMore);
                        orderHistoryLoaded = true;
                        
                        if (response.data.has_more) {
                            $('#load-more-orders').show();
                            currentOrderPage++;
                        } else {
                            $('#load-more-orders').hide();
                        }
                    } else {
                        showError('#tab-reorder', response.data.message);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Order history AJAX error:', xhr.status, xhr.responseText);
                    showError('#tab-reorder', b2bsk_create_order.strings.error_generic);
                },
                complete: function() {
                    $('#tab-reorder .loading-spinner').hide();
                    isLoadingOrderHistory = false;
                }
            });
        }

        let isLoadingPurchaseLists = false;
        let purchaseListsLoaded = false;
        function loadPurchaseLists() {
            const customerId = LiveOrderManager.customerId;
            if (!customerId || isLoadingPurchaseLists) return;
            
            // Don't reload if already loaded
            if (purchaseListsLoaded) return;
            
            $('#purchase-lists-list').hide();
            $('#tab-purchase-lists .loading-spinner').show();
            
            isLoadingPurchaseLists = true;
            
            console.log('Making AJAX call for purchase lists:', {
                action: 'b2bsk_get_customer_purchase_lists',
                customer_id: customerId
            });
            
            $.ajax({
                url: b2bsk_create_order.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_get_customer_purchase_lists',
                    customer_id: customerId,
                    nonce: b2bsk_create_order.purchase_lists_nonce
                },
                success: function(response) {
                    if (response.success) {
                        renderPurchaseLists(response.data);
                        purchaseListsLoaded = true;
                    } else {
                        showError('#tab-purchase-lists', response.data.message);
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Purchase lists AJAX error:', xhr.status, xhr.responseText);
                    showError('#tab-purchase-lists', b2bsk_create_order.strings.error_generic);
                },
                complete: function() {
                    $('#tab-purchase-lists .loading-spinner').hide();
                    isLoadingPurchaseLists = false;
                }
            });
        }

        function loadCustomerPricing() {
            const customerId = LiveOrderManager.customerId;
            if (!customerId) return;
            
            // Show loading state
            $('#customer-pricing-interface').hide();
            $('#tab-pricing .loading-spinner').show();
            
            console.log('Loading customer pricing interface for customer:', customerId);
            
            // Use the pricing-manager module to render the interface
            const pricingInterface = $('#customer-pricing-interface');
            
            // Make AJAX call to get the pricing interface HTML
            $.ajax({
                url: b2bsk_create_order.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_load_customer_pricing_interface',
                    customer_id: customerId,
                    nonce: b2bsk_create_order.nonce
                },
                success: function(response) {
                    if (response.success) {
                        pricingInterface.html(response.data.html);
                        
                        // Initialize the pricing manager JavaScript if available
                        if (window.B2BSKPricingManager) {
                            window.B2BSKPricingManager.init();
                        }
                        
                        pricingInterface.show();
                    } else {
                        pricingInterface.html('<div class="notice notice-error"><p>' + 
                            (response.data.message || 'Failed to load pricing interface.') + 
                            '</p></div>');
                        pricingInterface.show();
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Customer pricing AJAX error:', xhr.status, xhr.responseText);
                    pricingInterface.html('<div class="notice notice-error"><p>Error loading pricing interface. Please try again.</p></div>');
                    pricingInterface.show();
                },
                complete: function() {
                    $('#tab-pricing .loading-spinner').hide();
                }
            });
        }

        function renderOrderHistory(data, append = false) {
            const $list = $('#order-history-list');
            
            if (data.orders.length === 0 && !append) {
                $list.html('<p class="no-results">' + b2bsk_create_order.strings.no_orders + '</p>');
                $list.show();
                return;
            }
            
            let html = append ? $list.html() : '';
            
            data.orders.forEach(function(order) {
                html += '<div class="accordion-item">';
                html += '<div class="accordion-header">';
                html += '<h4>Order #' + order.order_number + ' - ' + order.date_created + '</h4>';
                html += '<span class="order-total">' + order.formatted_total + '</span>';
                html += '<button type="button" class="accordion-toggle"><span class="dashicons dashicons-arrow-down"></span></button>';
                html += '</div>';
                html += '<div class="accordion-content" style="display: none;">';
                
                if (order.items.length > 0) {
                    html += '<table class="order-items-table">';
                    html += '<thead><tr><th>Product</th><th>SKU</th><th>Price</th><th>Qty</th><th>Action</th></tr></thead>';
                    html += '<tbody>';
                    
                    order.items.forEach(function(item) {
                        html += '<tr class="accordion-item" data-product-id="' + item.product_id + '" data-price="' + item.price + '">';
                        html += '<td class="item-name">' + item.name + '</td>';
                        html += '<td class="item-sku">' + item.sku + '</td>';
                        html += '<td class="item-price">' + item.formatted_price + '</td>';
                        html += '<td><input type="number" class="item-quantity" value="' + item.quantity + '" min="1" style="width: 60px;" ' + (item.is_purchasable ? '' : 'disabled') + ' /></td>';
                        html += '<td>';
                        if (item.is_purchasable) {
                            html += '<button type="button" class="button add-to-order-btn">' + b2bsk_create_order.strings.add_to_order + '</button>';
                        } else {
                            html += '<span class="unavailable">Unavailable</span>';
                        }
                        html += '</td>';
                        html += '</tr>';
                    });
                    
                    html += '</tbody></table>';
                } else {
                    html += '<p>No items found in this order.</p>';
                }
                
                html += '</div>';
                html += '</div>';
            });
            
            $list.html(html);
            $list.show();
            
            // Initialize accordion
            initAccordion($list);
        }

        function renderPurchaseLists(data) {
            const $list = $('#purchase-lists-list');
            
            if (data.lists.length === 0) {
                $list.html('<p class="no-results">' + b2bsk_create_order.strings.no_lists + '</p>');
                $list.show();
                return;
            }
            
            let html = '';
            
            data.lists.forEach(function(list) {
                html += '<div class="accordion-item">';
                html += '<div class="accordion-header">';
                html += '<h4>' + list.name + '</h4>';
                html += '<span class="list-meta">' + list.item_count + ' items - ' + list.date_created + '</span>';
                html += '<button type="button" class="accordion-toggle"><span class="dashicons dashicons-arrow-down"></span></button>';
                html += '</div>';
                html += '<div class="accordion-content" style="display: none;">';
                
                if (list.items.length > 0) {
                    html += '<table class="order-items-table">';
                    html += '<thead><tr><th>Product</th><th>SKU</th><th>Price</th><th>Qty</th><th>Action</th></tr></thead>';
                    html += '<tbody>';
                    
                    list.items.forEach(function(item) {
                        html += '<tr class="accordion-item" data-product-id="' + item.product_id + '" data-price="' + item.price + '">';
                        html += '<td class="item-name">' + item.name + '</td>';
                        html += '<td class="item-sku">' + item.sku + '</td>';
                        html += '<td class="item-price">' + item.formatted_price + '</td>';
                        html += '<td><input type="number" class="item-quantity" value="' + item.quantity + '" min="1" style="width: 60px;" ' + (item.is_purchasable ? '' : 'disabled') + ' /></td>';
                        html += '<td>';
                        if (item.is_purchasable) {
                            html += '<button type="button" class="button add-to-order-btn">' + b2bsk_create_order.strings.add_to_order + '</button>';
                        } else {
                            html += '<span class="unavailable">Unavailable</span>';
                        }
                        html += '</td>';
                        html += '</tr>';
                    });
                    
                    html += '</tbody></table>';
                } else {
                    html += '<p>No items found in this list.</p>';
                }
                
                html += '</div>';
                html += '</div>';
            });
            
            $list.html(html);
            $list.show();
            
            // Initialize accordion
            initAccordion($list);
        }

        function initAccordion($container) {
            $container.find('.accordion-toggle').on('click', function() {
                const $item = $(this).closest('.accordion-item');
                const $content = $item.find('.accordion-content');
                const $icon = $(this).find('.dashicons');
                
                if ($content.is(':visible')) {
                    $content.slideUp();
                    $icon.removeClass('dashicons-arrow-up').addClass('dashicons-arrow-down');
                } else {
                    // Close other items
                    $container.find('.accordion-content:visible').slideUp();
                    $container.find('.dashicons-arrow-up').removeClass('dashicons-arrow-up').addClass('dashicons-arrow-down');
                    
                    // Open this item
                    $content.slideDown();
                    $icon.removeClass('dashicons-arrow-down').addClass('dashicons-arrow-up');
                }
            });
        }

        function createDraftOrder() {
            const items = LiveOrderManager.getItems();
            const customerId = LiveOrderManager.customerId;
            
            if (items.length === 0 || !customerId) {
                return;
            }
            
            const $btn = $('#create-draft-order');
            $btn.prop('disabled', true).text(b2bsk_create_order.strings.creating_order);
            
            // Get custom pricing rule data
            const saveCustomPricing = $('#b2bsk-save-custom-pricing').is(':checked') ? 'yes' : 'no';
            const pricingRuleName = $('#pricing-rule-name').val() || '';
            
            $.ajax({
                url: b2bsk_create_order.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_create_draft_order',
                    customer_id: customerId,
                    items: JSON.stringify(items),
                    save_custom_pricing: saveCustomPricing,
                    pricing_rule_name: pricingRuleName,
                    nonce: b2bsk_create_order.create_order_nonce
                },
                success: function(response) {
                    if (response.success) {
                        showAdminNotice(response.data.message, 'success');
                        
                        // Clear the order
                        LiveOrderManager.clear();
                        
                        // Redirect to edit order page after a delay
                        setTimeout(function() {
                            window.location.href = response.data.order_url;
                        }, 2000);
                    } else {
                        showAdminNotice(response.data.message, 'error');
                        $btn.prop('disabled', false).text('Create Draft Order');
                    }
                },
                error: function() {
                    showAdminNotice(b2bsk_create_order.strings.error_generic, 'error');
                    $btn.prop('disabled', false).text('Create Draft Order');
                }
            });
        }

        function createQuote() {
            const items = LiveOrderManager.getItems();
            const customerId = LiveOrderManager.customerId;
            
            if (items.length === 0 || !customerId) {
                return;
            }
            
            const $btn = $('#create-quote');
            const originalText = $btn.text();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update spin"></span> ' + b2bsk_create_order.strings.creating_quote);
            
            $.ajax({
                url: b2bsk_create_order.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_create_quote',
                    customer_id: customerId,
                    items: JSON.stringify(items),
                    nonce: b2bsk_create_order.create_quote_nonce
                },
                success: function(response) {
                    if (response.success) {
                        showInlineNotice(response.data.message, 'success');
                    } else {
                        showInlineNotice(response.data.message, 'error');
                    }
                },
                error: function() {
                    showInlineNotice(b2bsk_create_order.strings.error_generic, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-media-text"></span> ' + originalText);
                }
            });
        }

        function generateCartLink() {
            const items = LiveOrderManager.getItems();
            
            if (items.length === 0) {
                return;
            }
            
            const $btn = $('#get-cart-link');
            const originalText = $btn.text();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update spin"></span> ' + b2bsk_create_order.strings.generating_link);
            
            $.ajax({
                url: b2bsk_create_order.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_generate_cart_link',
                    items: JSON.stringify(items),
                    nonce: b2bsk_create_order.cart_link_nonce
                },
                success: function(response) {
                    if (response.success) {
                        // Copy to clipboard
                        const $temp = $('<input>');
                        $('body').append($temp);
                        $temp.val(response.data.cart_link).select();
                        document.execCommand('copy');
                        $temp.remove();
                        
                        showInlineNotice(b2bsk_create_order.strings.link_generated + ' <a href="' + response.data.cart_link + '" target="_blank">View Link</a>', 'success', 6000);
                    } else {
                        showInlineNotice(response.data.message, 'error');
                    }
                },
                error: function() {
                    showInlineNotice(b2bsk_create_order.strings.error_generic, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-admin-links"></span> ' + originalText);
                }
            });
        }

        function emailQuote() {
            const items = LiveOrderManager.getItems();
            const customerId = LiveOrderManager.customerId;
            
            if (items.length === 0 || !customerId) {
                return;
            }
            
            const $btn = $('#email-quote');
            const originalText = $btn.text();
            $btn.prop('disabled', true).html('<span class="dashicons dashicons-update spin"></span> ' + b2bsk_create_order.strings.sending_email);
            
            $.ajax({
                url: b2bsk_create_order.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_email_quote',
                    customer_id: customerId,
                    items: JSON.stringify(items),
                    nonce: b2bsk_create_order.email_quote_nonce
                },
                success: function(response) {
                    if (response.success) {
                        showInlineNotice(response.data.message, 'success');
                    } else {
                        showInlineNotice(response.data.message, 'error');
                    }
                },
                error: function() {
                    showInlineNotice(b2bsk_create_order.strings.error_generic, 'error');
                },
                complete: function() {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-email"></span> ' + originalText);
                }
            });
        }

        function updateUrlWithCustomer(customerId) {
            // Get current URL without hash
            const url = new URL(window.location.href);
            
            if (customerId) {
                url.searchParams.set('customer_id', customerId);
            } else {
                url.searchParams.delete('customer_id');
            }
            
            // Update URL without page reload
            if (history.replaceState) {
                history.replaceState(null, null, url.toString());
            }
        }

        function getCustomerIdFromUrl() {
            const urlParams = new URLSearchParams(window.location.search);
            return urlParams.get('customer_id');
        }

        function loadCustomerFromUrl() {
            const customerId = getCustomerIdFromUrl();
            if (customerId) {
                // Load customer data via AJAX and trigger proper selection
                $.ajax({
                    url: b2bsk_create_order.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'b2bsk_get_customer_by_id',
                        nonce: b2bsk_create_order.nonce,
                        customer_id: customerId
                    },
                    success: function(response) {
                        if (response.success && response.data) {
                            const customer = response.data;
                            // Create option and select it, then trigger the select2:select event
                            const option = new Option(customer.display_name, customer.id, true, true);
                            $customerSelect.append(option);
                            
                            // Trigger the select2:select event with proper data structure
                            $customerSelect.trigger({
                                type: 'select2:select',
                                params: {
                                    data: {
                                        id: customer.id,
                                        text: customer.display_name
                                    }
                                }
                            });
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('Customer load AJAX error:', xhr.status, xhr.responseText);
                        // If customer loading fails, clean up URL
                        updateUrlWithCustomer(null);
                    }
                });
            }
        }

        function resetInterface() {
            
            // Hide panels
            $('#customer-context-panel').slideUp();
            $('#b2bsk-customer-command-center').slideUp();
            
            // Clear customer selection
            $customerSelect.val(null).trigger('change');
            
            // Clear URL parameter
            updateUrlWithCustomer(null);
            
            // Clear order
            LiveOrderManager.clear();
            LiveOrderManager.setCustomer(null);
            
            // Reset tab cache
            orderHistoryLoaded = false;
            purchaseListsLoaded = false;
            
            // Unmount React app
            document.dispatchEvent(new CustomEvent('b2bsk-unmount-quick-order-app'));
            
            // Reset tab to first using global tab system
            $('.b2bsk-tab').removeClass('active').attr('aria-selected', 'false');
            $('.b2bsk-tab[data-tab="quick-order"]').addClass('active').attr('aria-selected', 'true');
            $('.b2bsk-tab-content').removeClass('active');
            $('#tab-quick-order').addClass('active');
        }

        function showError(container, message) {
            $(container).find('.loading-spinner').hide();
            $(container).find('.accordion-list').html('<p class="error-message">' + message + '</p>').show();
        }

        function showAdminNotice(message, type) {
            type = type || 'info';
            
            const $notice = $('<div class="notice notice-' + type + ' is-dismissible">' +
                '<p>' + message + '</p>' +
                '<button type="button" class="notice-dismiss">' +
                '<span class="screen-reader-text">Dismiss this notice.</span>' +
                '</button>' +
                '</div>');
            
            $('.b2bsk-create-order-page h1').after($notice);
            
            // Make dismissible
            $notice.find('.notice-dismiss').on('click', function() {
                $notice.fadeOut(function() {
                    $(this).remove();
                });
            });
            
            // Auto-dismiss after 5 seconds for success messages
            if (type === 'success') {
                setTimeout(function() {
                    $notice.fadeOut(function() {
                        $(this).remove();
                    });
                }, 5000);
            }
        }

        function showInlineNotice(message, type, duration) {
            type = type || 'info';
            duration = duration || 4000;
            
            // Remove any existing inline notices
            $('.b2bsk-inline-notice').remove();
            
            // Create the inline notice
            const iconClass = {
                'success': 'dashicons-yes-alt',
                'error': 'dashicons-dismiss',
                'warning': 'dashicons-warning',
                'info': 'dashicons-info'
            }[type] || 'dashicons-info';
            
            const $notice = $('<div class="b2bsk-inline-notice b2bsk-inline-notice-' + type + '">' +
                '<span class="dashicons ' + iconClass + '"></span>' +
                '<span class="message">' + message + '</span>' +
                '<button type="button" class="dismiss-btn" title="Dismiss">&times;</button>' +
                '</div>');
            
            // Insert after the action buttons
            $('.action-buttons').after($notice);
            
            // Slide down animation
            $notice.hide().slideDown(300);
            
            // Make dismissible
            $notice.find('.dismiss-btn').on('click', function() {
                $notice.slideUp(200, function() {
                    $(this).remove();
                });
            });
            
            // Auto-dismiss after specified duration
            setTimeout(function() {
                if ($notice.is(':visible')) {
                    $notice.slideUp(200, function() {
                        $(this).remove();
                    });
                }
            }, duration);
            
            // Return notice element for chaining
            return $notice;
        }
    });

    // Expose notification functions globally for other scripts
    window.showAdminNotice = function(message, type) {
        // Create notice at top of page (original WordPress style)
        type = type || 'info';
        
        const $notice = $('<div class="notice notice-' + type + ' is-dismissible">' +
            '<p>' + message + '</p>' +
            '<button type="button" class="notice-dismiss">' +
            '<span class="screen-reader-text">Dismiss this notice.</span>' +
            '</button>' +
            '</div>');
        
        $('.b2bsk-create-order-page h1').after($notice);
        
        // Make dismissible
        $notice.find('.notice-dismiss').on('click', function() {
            $notice.fadeOut(function() {
                $(this).remove();
            });
        });
        
        // Auto-dismiss after 5 seconds for success messages
        if (type === 'success') {
            setTimeout(function() {
                $notice.fadeOut(function() {
                    $(this).remove();
                });
            }, 5000);
        }
    };

    window.showInlineNotice = function(message, type, duration) {
        // Create notice near action buttons (new inline style)
        type = type || 'info';
        duration = duration || 4000;
        
        // Remove any existing inline notices
        $('.b2bsk-inline-notice').remove();
        
        // Create the inline notice
        const iconClass = {
            'success': 'dashicons-yes-alt',
            'error': 'dashicons-dismiss',
            'warning': 'dashicons-warning',
            'info': 'dashicons-info'
        }[type] || 'dashicons-info';
        
        const $notice = $('<div class="b2bsk-inline-notice b2bsk-inline-notice-' + type + '">' +
            '<span class="dashicons ' + iconClass + '"></span>' +
            '<span class="message">' + message + '</span>' +
            '<button type="button" class="dismiss-btn" title="Dismiss">&times;</button>' +
            '</div>');
        
        // Insert after the action buttons
        $('.action-buttons').after($notice);
        
        // Slide down animation
        $notice.hide().slideDown(300);
        
        // Make dismissible
        $notice.find('.dismiss-btn').on('click', function() {
            $notice.slideUp(200, function() {
                $(this).remove();
            });
        });
        
        // Auto-dismiss after specified duration
        setTimeout(function() {
            if ($notice.is(':visible')) {
                $notice.slideUp(200, function() {
                    $(this).remove();
                });
            }
        }, duration);
        
        // Return notice element for chaining
        return $notice;
    };

    

})(jQuery);
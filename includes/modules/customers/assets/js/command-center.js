/**
 * Admin Create Order page JavaScript
 *
 * Handles the Customer Command Center with unified state management
 */
(function ($) {
    'use strict';

    function orderLineKey(item) {
        const variationId = Number.parseInt(item && item.variation_id, 10) || 0;
        const productId = Number.parseInt(item && (item.product_id || item.id), 10) || 0;
        return variationId ? `variation-${variationId}` : `product-${productId}`;
    }

    /**
     * LiveOrderManager - Central state management for the order
     * This follows the pub/sub pattern to keep all UI components in sync
     */
    window.LiveOrderManager = {
        // State
        items: {},
        subscribers: [],
        customerId: null,

        // Initialize
        init: function () {
            this.items = {};
            this.subscribers = [];
            this.customerId = null;
        },

        // Set current customer and prevent cross-customer order carry-over.
        setCustomer: function (customerId) {
            if (String(this.customerId || '') !== String(customerId || '')) {
                this.customerId = customerId || null;
                this.items = {};
                this.notify('customer_changed', {});
            }
        },

        // Add or update an item
        addItem: function (productData, quantity, options) {
            const item = { ...productData, quantity: quantity === undefined ? productData.quantity : quantity };
            const result = this.addItems([item], options || {});
            return result.added.length > 0;
        },

        // Add multiple lines with one state notification. Variation IDs are
        // the identity; parent IDs only describe the WooCommerce relationship.
        addItems: function (items, options) {
            options = options || {};
            const next = { ...this.items };
            const added = [];
            const failed = [];
            (Array.isArray(items) ? items : []).forEach(function (rawItem, index) {
                const productId = Number.parseInt(rawItem && (rawItem.product_id || (rawItem.variation_id ? rawItem.parent_id : rawItem.id)), 10) || 0;
                const variationId = Number.parseInt(rawItem && rawItem.variation_id, 10) || 0;
                const quantity = Number.parseInt(rawItem && rawItem.quantity, 10) || 0;
                if (!productId || quantity <= 0) {
                    failed.push({ client_key: rawItem && rawItem.client_key || `line-${index + 1}`, status: 'failed', reason_code: 'invalid_quantity' });
                    return;
                }
                const key = orderLineKey({ product_id: productId, variation_id: variationId });
                const existing = next[key];
                next[key] = {
                    ...(existing || {}),
                    ...rawItem,
                    product_id: productId,
                    variation_id: variationId,
                    variation: rawItem.variation || rawItem.variation_attributes || {},
                    line_key: key,
                    client_key: rawItem.client_key || key,
                    name: rawItem.name || 'Unknown Product',
                    sku: rawItem.sku || '-',
                    price: Number.parseFloat(rawItem.price) || 0,
                    formatted_price: rawItem.formatted_price || rawItem.price_html || this.formatPrice(rawItem.price),
                    quantity: existing && !options.replace ? existing.quantity + quantity : quantity
                };
                added.push({ client_key: rawItem.client_key || key, line_key: key, status: 'added', product_id: productId, variation_id: variationId, quantity: quantity });
            }, this);
            if (added.length) {
                this.items = next;
                this.notify('items_added', { items: added });
            }
            return { added: added, failed: failed };
        },

        // Update quantity for an item
        updateQuantity: function (identity, newQuantity) {
            const key = this.resolveKey(identity);
            if (!this.items[key]) return false;
            if (newQuantity <= 0) return this.removeItem(key);
            this.items[key].quantity = newQuantity;
            this.notify('quantity_updated', { line_key: key });
            return true;
        },

        // Remove an item
        removeItem: function (identity) {
            const key = this.resolveKey(identity);
            if (!this.items[key]) return false;
            delete this.items[key];
            this.notify('item_removed', { line_key: key });
            return true;
        },

        resolveKey: function (identity) {
            const value = String(identity || '');
            if (this.items[value]) return value;
            const numeric = Number.parseInt(value, 10) || 0;
            return Object.keys(this.items).find((key) => numeric && (this.items[key].product_id === numeric || this.items[key].variation_id === numeric)) || value;
        },

        // Get all items as an array
        getItems: function () {
            return Object.values(this.items);
        },

        // Calculate total
        getTotal: function () {
            let total = 0;
            for (let productId in this.items) {
                total += this.items[productId].price * this.items[productId].quantity;
            }
            return total;
        },

        // Get total item count
        getTotalItems: function () {
            let count = 0;
            for (let productId in this.items) {
                count += this.items[productId].quantity;
            }
            return count;
        },

        // Clear all items
        clear: function () {
            this.items = {};
            this.notify();
        },

        // Subscribe to changes
        subscribe: function (callback) {
            this.subscribers.push(callback);
            // Return an unsubscribe function
            return () => {
                this.unsubscribe(callback);
            };
        },

        // Unsubscribe from changes
        unsubscribe: function (callback) {
            const index = this.subscribers.indexOf(callback);
            if (index > -1) {
                this.subscribers.splice(index, 1);
            }
        },

        // Notify all subscribers
        notify: function (event, data) {
            const state = { event: event || 'updated', data: data || {}, items: this.getItems(), customerId: this.customerId };
            this.subscribers.forEach(function (callback) {
                if (typeof callback === 'function') {
                    try {
                        callback(state);
                    } catch (error) {
                        console.error('LiveOrderManager: Error calling subscriber callback:', error);
                    }
                }
            });
        },

        // Render the live order summary
        renderSummary: function () {
            const $summary = $('#live-order-summary');
            const items = this.getItems();

            if (items.length === 0) {
                $summary.html('<p class="empty-message">No items added yet. Add products from any tab to build your order.</p>');
                $('#create-draft-order').prop('disabled', true);
                $('#create-quote').prop('disabled', true);
                $('#get-cart-link').prop('disabled', true);
                $('#email-quote').prop('disabled', true);
            } else {
                const self = this; // Store reference to LiveOrderManager
                let html = '<div class="compact-order-list">';

                items.forEach(function (item) {
                    const lineTotal = parseFloat(item.price) * parseInt(item.quantity);
                    const formattedLineTotal = self.formatPrice(lineTotal);

                    html += '<div class="order-row" data-product-id="' + item.product_id + '" data-line-key="' + (item.line_key || orderLineKey(item)) + '">';
                    html += '<div class="row-main">';
                    html += '<div class="product-info">';
                    html += '<div class="product-name">' + item.name + '</div>';
                    html += '<div class="product-meta">';
                    if (item.sku) {
                        html += '<span class="sku">' + item.sku + '</span> • ';
                    }
                    html += '<span class="unit-price">' + item.formatted_price + '</span>';
                    html += '</div>';
                    html += '</div>';
                    html += '<button type="button" class="remove-btn" title="' + (b2bsk_create_order.strings.remove || 'Remove') + '">&times;</button>';
                    html += '</div>';
                    html += '<div class="row-controls">';
                    html += '<div class="qty-section">';
                    html += '<input type="number" class="quantity-input" value="' + item.quantity + '" min="1" />';
                    html += '<span class="qty-label">qty</span>';
                    html += '</div>';
                    html += '<div class="total-section">';
                    html += '<strong>' + formattedLineTotal + '</strong>';
                    html += '</div>';
                    html += '</div>';
                    html += '</div>';
                });

                html += '</div>';
                $summary.html(html);
                $('#create-draft-order').prop('disabled', false);
                $('#create-quote').prop('disabled', false);
                $('#get-cart-link').prop('disabled', false);
                $('#email-quote').prop('disabled', false);
            }

            // Update totals
            $('#total-items').text(this.getTotalItems());
            $('#order-total').html(this.formatPrice(this.getTotal()));
        },

        // Format price using WooCommerce settings
        formatPrice: function (price) {
            const format = b2bsk_create_order.currency_format;
            let formattedPrice = price.toFixed(format.decimals);

            // Add thousand separator if needed
            if (format.thousand_sep) {
                formattedPrice = formattedPrice.replace(/\B(?=(\d{3})+(?!\d))/g, format.thousand_sep);
            }

            // Replace decimal separator
            if (format.decimal_sep !== '.') {
                formattedPrice = formattedPrice.replace('.', format.decimal_sep);
            }

            // Apply format
            return format.format
                .replace('%1$s', format.symbol)
                .replace('%2$s', formattedPrice);
        }
    };

    // Initialize on document ready
    $(document).ready(function () {
        // Initialize LiveOrderManager
        LiveOrderManager.init();
        LiveOrderManager.subscribe(function () {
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
                data: function (params) {
                    return {
                        action: 'b2bsk_quickorder_search_customers',
                        term: params.term,
                        nonce: b2bsk_create_order.search_customers_nonce
                    };
                },
                processResults: function (response) {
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
                searching: function () {
                    return b2bsk_create_order.strings.searching;
                },
                noResults: function () {
                    return b2bsk_create_order.strings.no_results;
                },
                errorLoading: function () {
                    return b2bsk_create_order.strings.error_loading;
                },
                inputTooShort: function () {
                    return b2bsk_create_order.strings.input_too_short;
                }
            }
        });

        // Handle customer selection
        $customerSelect.on('select2:select', function (e) {
            const customer = e.params ? e.params.data : e.data;

            // Debug logging and null checking
            if (!customer) {
                console.error('Customer data not found in event:', e);
                return;
            }



            const $commandCenter = $('#b2bsk-customer-command-center');
            const $contextPanel = $('#customer-context-compact');

            // Set customer in LiveOrderManager
            LiveOrderManager.setCustomer(customer.id);

            // Add customer ID to URL for persistence
            updateUrlWithCustomer(customer.id);

            // Update compact customer context panel
            updateCustomerContext(customer, $contextPanel);

            // Check if command center is already visible
            const isCommandCenterVisible = $commandCenter.is(':visible');

            if (!isCommandCenterVisible) {
                // First time showing - hide landing page and show command center
                $('#customer-selection-landing').slideUp(300);

                $commandCenter.slideDown(300, function () {
                    // Show Quick Order root after command center is visible
                    $('#b2bsk-quick-order-root').show();

                    // Initialize for the selected customer
                    initializeCustomerInterface(customer);

                    // Update footer position after command center is fully visible
                    if (typeof b2bsk_update_footer === 'function') {
                        // Small delay to ensure DOM has updated
                        setTimeout(function () {
                            b2bsk_update_footer();
                        }, 100);
                    }
                });
            } else {
                // Command center is already visible - just switch customer


                // Update React app data attributes for Quick Order
                $('#b2bsk-quick-order-root').attr({
                    'data-customer-id': customer.id,
                    'data-admin-mode': 'true',
                    'data-external-order-manager': 'true'
                });

                // Load data for the active tab (this handles all tab types)
                loadActiveTabData();
            }
        });

        // Helper function to update customer context panel
        function updateCustomerContext(customer, $contextPanel) {
            if (customer.text) {
                // Parse customer text to extract details
                const matches = customer.text.match(/^(.+?)\s*\((.+?)\)(.*)$/);
                if (matches) {
                    $('#customer-name-compact').text(matches[1]);
                    $('#customer-email-compact').text(matches[2]);

                    // Extract group and B2B status from the rest
                    const extra = matches[3] || '';
                    const groupMatch = extra.match(/-\s*(.+?)(?:\s*\[|$)/);
                    if (groupMatch) {
                        $('#customer-group-compact').text(groupMatch[1]).show();
                    } else {
                        $('#customer-group-compact').hide();
                    }

                    if (extra.includes('[B2B]')) {
                        $('#customer-status-compact').text('B2B').show();
                    } else {
                        $('#customer-status-compact').text('B2C').show();
                    }
                }
                $contextPanel.slideDown(function () {
                    // Update footer position after context panel slides down
                    if (typeof b2bsk_update_footer === 'function') {
                        setTimeout(function () {
                            b2bsk_update_footer();
                        }, 50);
                    }
                });
            }
        }

        // Helper function to initialize customer interface (works whether showing for first time or switching)
        function initializeCustomerInterface(customer) {


            // Load data for the active tab
            loadActiveTabData();

            // Update React app data attributes
            $('#b2bsk-quick-order-root').attr({
                'data-customer-id': customer.id,
                'data-admin-mode': 'true',
                'data-external-order-manager': 'true'
            });

            // Ensure hierarchical configuration is available for React app
            if (window.b2bsk_quick_order_data) {
                // Ensure user preferences exist and are set to defaults
                if (!window.b2bsk_quick_order_data.user_preferences) {
                    window.b2bsk_quick_order_data.user_preferences = {
                        view_mode: 'flat', // Keep regular catalog as default per user request
                        hierarchy_type: 'category'
                    };
                }

                // Fetch available groupings for the specific customer
                const fetchAvailableGroupings = () => {
                    return new Promise((resolve) => {
                        // Default groupings as fallback
                        const defaultGroupings = ['category', 'recent_orders', 'purchase_lists'];

                        // Try to fetch customer-specific groupings
                        if (customer && customer.id) {
                            const formData = new FormData();
                            formData.append('action', 'b2bsk_quickorder_get_products');
                            formData.append('nonce', window.b2bsk_quick_order_data.nonce);
                            formData.append('data', JSON.stringify({
                                customer_id: customer.id,
                                page: 1,
                                per_page: 1, // Minimal request just to get groupings
                                view_mode: 'hierarchical',
                                hierarchy_type: 'category'
                            }));

                            fetch(window.b2bsk_quick_order_data.ajax_url, {
                                method: 'POST',
                                credentials: 'same-origin',
                                body: formData
                            })
                                .then(response => response.json())
                                .then(data => {
                                    if (data.success && data.data && data.data.available_groupings) {
                                        resolve(data.data.available_groupings);
                                    } else {
                                        console.warn('Could not fetch groupings for customer, using defaults:', defaultGroupings);
                                        resolve(defaultGroupings);
                                    }
                                })
                                .catch(error => {
                                    console.warn('Error fetching groupings, using defaults:', error);
                                    resolve(defaultGroupings);
                                });
                        } else {
                            resolve(defaultGroupings);
                        }
                    });
                };

                // Fetch and set hierarchical config, then mount React app
                fetchAvailableGroupings().then(availableGroupings => {

                    window.b2bsk_quick_order_data.hierarchical = {
                        enabled: true,
                        available_groupings: availableGroupings,
                        default_grouping: availableGroupings[0] || 'category',
                        admin_context: true,
                        show_grouping_selector: true
                    };


                    // Unmount then remount React app with new customer data
                    setTimeout(function () {
                        // First unmount the existing app if it exists
                        if (typeof window.unmountQuickOrderApp === 'function') {
                            window.unmountQuickOrderApp();
                        } else {
                            document.dispatchEvent(new CustomEvent('b2bsk-unmount-quick-order-app'));
                        }

                        // Then remount with new customer data after a brief delay
                        setTimeout(function () {
                            if (typeof window.mountQuickOrderApp === 'function') {
                                window.mountQuickOrderApp();
                            } else {
                                document.dispatchEvent(new CustomEvent('b2bsk-mount-quick-order-app'));
                            }
                        }, 50);
                    }, 100);
                });
            } else {
                console.error('window.b2bsk_quick_order_data not available during customer selection');
            }
        }

        // Handle customer deselection
        $customerSelect.on('select2:unselect', function (e) {
            resetInterface();
        });

        // Load customer from URL on page load
        setTimeout(function () {
            loadCustomerFromUrl();
        }, 500); // Delay to ensure Select2 is fully initialized

        // Load quick customer cards on page load
        setTimeout(function () {
            loadQuickCustomerCards();
        }, 100);

        // Tab switching now uses global B2BSKTabs system
        // Listen for tab activation events from global system
        $(document).on('b2bsk:tab:activated', function (event, data) {
            // Only handle our tabs
            if (data.targetId && data.targetId.indexOf('#tab-') === 0) {
                loadActiveTabData();
            }
        });

        // Change Customer buttons (both old and new)
        $('#change-customer-btn, #change-customer-compact').on('click', function () {
            if (confirm('This will clear the current session. Continue?')) {
                resetInterface();
            }
        });

        // Note: Hierarchical grouping is now handled by the Quick Order React component

        // Clear Order button
        $('#clear-order').on('click', function () {
            if (confirm(b2bsk_create_order.strings.clear_confirm)) {
                LiveOrderManager.clear();
            }
        });

        // Create Draft Order button
        $('#create-draft-order').on('click', function () {
            createDraftOrder();
        });

        // Create Quote button
        $('#create-quote').on('click', function () {
            createQuote();
        });

        // Get Cart Link button
        $('#get-cart-link').on('click', function () {
            generateCartLink();
        });

        // Email Quote button
        $('#email-quote').on('click', function () {
            emailQuote();
        });

        // Event delegation for dynamic elements

        // Quantity inputs in live order summary
        $(document).on('change', '#live-order-summary .quantity-input', function () {
            const $input = $(this);
            const $row = $input.closest('.order-row');
            const identity = $row.data('line-key') || $row.data('product-id');
            const newQuantity = parseInt($input.val()) || 0;
            
            LiveOrderManager.updateQuantity(identity, newQuantity);
        });

        // Remove buttons in live order summary
        $(document).on('click', '#live-order-summary .remove-btn', function () {
            const $row = $(this).closest('.order-row');
            LiveOrderManager.removeItem($row.data('line-key') || $row.data('product-id'));
        });

        // Note: Hierarchical grouping controls removed - handled by React component

        // Add to Order buttons in accordion lists
        $(document).on('click', '.accordion-item .add-to-order-btn', function () {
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
            setTimeout(function () {
                $btn.text(b2bsk_create_order.strings.add_to_order).removeClass('success');
            }, 1500);
        });


        // Handle tab switching buttons within dashboard
        $(document).on('click', '.tab-switch-btn', function (e) {
            e.preventDefault();
            const targetTab = $(this).data('tab');

            // Use the global tab system to switch tabs
            $('.b2bsk-tab').removeClass('active').attr('aria-selected', 'false');
            $('.b2bsk-tab[data-tab="' + targetTab + '"]').addClass('active').attr('aria-selected', 'true');
            $('.b2bsk-tab-content').removeClass('active');
            $('#tab-' + targetTab).addClass('active');

            // Load data for the new tab
            loadActiveTabData();
        });

        // Functions

        // Load quick customer cards for landing page
        function loadQuickCustomerCards() {
            $('#quick-customer-cards').html('<div class="loading-spinner"><span class="spinner is-active"></span><p>Loading recent customers...</p></div>');

            $.ajax({
                url: b2bsk_command_center.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_load_quick_customer_cards',
                    nonce: b2bsk_command_center.nonce
                },
                success: function (response) {
                    if (response.success && response.data.html) {
                        $('#quick-customer-cards').html(response.data.html);

                        // Bind click events to customer cards (excluding favorite button)
                        $('.customer-card').on('click', function (e) {
                            // Don't trigger card selection if clicking the favorite button
                            if ($(e.target).closest('.favorite-toggle-btn').length) {
                                return;
                            }
                            const customerId = $(this).data('customer-id');
                            if (customerId) {
                                loadCustomerFromCard(customerId);
                            }
                        });

                        // Bind favorite toggle button clicks
                        $('.favorite-toggle-btn').on('click', function (e) {
                            e.preventDefault();
                            e.stopPropagation();

                            const $btn = $(this);
                            const $card = $btn.closest('.customer-card');
                            const customerId = $btn.data('customer-id');
                            const $icon = $btn.find('.dashicons');
                            const isFavorite = $icon.hasClass('dashicons-star-filled');

                            // Optimistic UI update
                            if (isFavorite) {
                                $icon.removeClass('dashicons-star-filled').addClass('dashicons-star-empty');
                                $card.removeClass('is-favorite');
                                $btn.attr('title', 'Add to favorites');
                            } else {
                                $icon.removeClass('dashicons-star-empty').addClass('dashicons-star-filled');
                                $card.addClass('is-favorite');
                                $btn.attr('title', 'Remove from favorites');
                            }

                            // Make AJAX call to toggle favorite
                            $.ajax({
                                url: b2bsk_command_center.ajax_url,
                                type: 'POST',
                                data: {
                                    action: 'b2bsk_toggle_favorite_customer',
                                    customer_id: customerId,
                                    nonce: b2bsk_command_center.nonce
                                },
                                success: function (response) {
                                    if (!response.success) {
                                        // Revert on failure
                                        if (isFavorite) {
                                            $icon.removeClass('dashicons-star-empty').addClass('dashicons-star-filled');
                                            $card.addClass('is-favorite');
                                        } else {
                                            $icon.removeClass('dashicons-star-filled').addClass('dashicons-star-empty');
                                            $card.removeClass('is-favorite');
                                        }
                                        console.error('Toggle favorite failed');
                                    }
                                },
                                error: function () {
                                    // Revert on error
                                    if (isFavorite) {
                                        $icon.removeClass('dashicons-star-empty').addClass('dashicons-star-filled');
                                        $card.addClass('is-favorite');
                                    } else {
                                        $icon.removeClass('dashicons-star-filled').addClass('dashicons-star-empty');
                                        $card.removeClass('is-favorite');
                                    }
                                    console.error('Toggle favorite AJAX error');
                                }
                            });
                        });
                    } else {
                        $('#quick-customer-cards').html('<div class="no-recent-customers"><p>Unable to load customer cards. Please use the search above.</p></div>');
                    }
                },
                error: function () {
                    $('#quick-customer-cards').html('<div class="no-recent-customers"><p>Error loading customer cards. Please use the search above.</p></div>');
                }
            });
        }

        // Load customer from a customer card click
        function loadCustomerFromCard(customerId) {
            // Ensure Select2 is initialized
            if (!$customerSelect || $customerSelect.length === 0) {
                return;
            }

            // Check if Select2 is initialized
            if (!$customerSelect.data('select2')) {
                setTimeout(function () {
                    loadCustomerFromCard(customerId);
                }, 200);
                return;
            }

            // Get customer data from the card
            const $card = $('.customer-card[data-customer-id="' + customerId + '"]');
            const customerName = $card.find('.customer-name').text();
            const customerEmail = $card.find('.customer-email').text();
            const customerGroup = $card.find('.customer-group').text();

            // Build display name similar to Select2 format
            let displayName = customerName + ' (' + customerEmail + ')';
            if (customerGroup) {
                displayName += ' - ' + customerGroup;
            }

            // Create new option and select it
            const newOption = new Option(displayName, customerId, true, true);
            $customerSelect.append(newOption);

            // Add additional data to the option for later use
            $(newOption).data('text', displayName);
            $(newOption).data('id', customerId);

            // Trigger Select2 selection event
            $customerSelect.trigger('change');

            // Create proper event object for select2:select
            const eventData = {
                type: 'select2:select',
                params: {
                    data: {
                        id: customerId,
                        text: displayName
                    }
                }
            };

            $customerSelect.trigger(eventData);
        }

        function loadActiveTabData() {
            const activeTab = $('.b2bsk-tab.active').data('tab');

            // Ensure we have a customer selected
            if (!LiveOrderManager.customerId) {
                return;
            }

            switch (activeTab) {
                case 'dashboard':
                    loadCustomerDashboard();
                    break;
                case 'pricing':
                    loadCustomerPricing();
                    break;
                case 'quick-order':
                    loadQuickOrderForCustomer();
                    break;
            }
        }

        function loadQuickOrderForCustomer() {
            const customerId = LiveOrderManager.customerId;
            if (!customerId) return;


            // Update the React app's customer data attributes
            $('#b2bsk-quick-order-root').attr({
                'data-customer-id': customerId,
                'data-admin-mode': 'true',
                'data-external-order-manager': 'true'
            });

            // Ensure hierarchical configuration is available for React app
            if (window.b2bsk_quick_order_data) {
                // Fetch available groupings for the specific customer
                const fetchAvailableGroupings = () => {
                    return new Promise((resolve) => {
                        // Default groupings as fallback
                        const defaultGroupings = ['category', 'recent_orders', 'purchase_lists'];

                        // Try to fetch customer-specific groupings
                        const formData = new FormData();
                        formData.append('action', 'b2bsk_quickorder_get_products');
                        formData.append('nonce', window.b2bsk_quick_order_data.nonce);
                        formData.append('data', JSON.stringify({
                            customer_id: customerId,
                            page: 1,
                            per_page: 1, // Minimal request just to get groupings
                            view_mode: 'hierarchical',
                            hierarchy_type: 'category'
                        }));

                        fetch(window.b2bsk_quick_order_data.ajax_url, {
                            method: 'POST',
                            credentials: 'same-origin',
                            body: formData
                        })
                            .then(response => response.json())
                            .then(data => {
                                if (data.success && data.data && data.data.available_groupings) {
                                    resolve(data.data.available_groupings);
                                } else {
                                    console.warn('Could not fetch groupings for customer, using defaults:', defaultGroupings);
                                    resolve(defaultGroupings);
                                }
                            })
                            .catch(error => {
                                console.warn('Error fetching groupings, using defaults:', error);
                                resolve(defaultGroupings);
                            });
                    });
                };

                // Fetch and set hierarchical config, then remount React app
                fetchAvailableGroupings().then(availableGroupings => {
                    window.b2bsk_quick_order_data.hierarchical = {
                        enabled: true,
                        available_groupings: availableGroupings,
                        default_grouping: availableGroupings[0] || 'category',
                        admin_context: true,
                        show_grouping_selector: true
                    };

                    // Unmount then remount React app with new customer data
                    setTimeout(function () {
                        // First unmount the existing app
                        if (typeof window.unmountQuickOrderApp === 'function') {
                            window.unmountQuickOrderApp();
                        } else {
                            document.dispatchEvent(new CustomEvent('b2bsk-unmount-quick-order-app'));
                        }

                        // Then remount with new customer data after a brief delay
                        setTimeout(function () {
                            if (typeof window.mountQuickOrderApp === 'function') {
                                window.mountQuickOrderApp();
                            } else {
                                document.dispatchEvent(new CustomEvent('b2bsk-mount-quick-order-app'));
                            }
                        }, 50);
                    }, 100);
                });
            } else {
                console.error('window.b2bsk_quick_order_data not available during customer change');
            }
        }

        function loadCustomerDashboard() {
            const customerId = LiveOrderManager.customerId;
            if (!customerId) return;

            // Hide no-customer placeholder and show loading state
            $('#dashboard-no-customer').hide();
            $('#customer-dashboard-content').hide();
            $('#tab-dashboard .loading-spinner').show();


            $.ajax({
                url: b2bsk_command_center.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_load_customer_dashboard',
                    customer_id: customerId,
                    nonce: b2bsk_command_center.dashboard_nonce
                },
                success: function (response) {
                    if (response.success) {
                        $('#customer-dashboard-content').html(response.data.html);
                        $('#customer-dashboard-content').show();
                    } else {
                        $('#customer-dashboard-content').html('<div class="notice notice-error"><p>' +
                            (response.data.message || 'Failed to load customer dashboard.') +
                            '</p></div>');
                        $('#customer-dashboard-content').show();
                    }
                },
                error: function () {
                    console.error('Customer dashboard AJAX error');
                    $('#customer-dashboard-content').html('<div class="notice notice-error"><p>Error loading customer dashboard. Please try again.</p></div>');
                    $('#customer-dashboard-content').show();
                },
                complete: function () {
                    $('#tab-dashboard .loading-spinner').hide();
                    if (typeof b2bsk_update_footer === 'function') {
                        b2bsk_update_footer();
                    }
                }
            });
        }



        function loadCustomerPricing() {
            const customerId = LiveOrderManager.customerId;
            if (!customerId) return;

            // Hide no-customer placeholder and show loading state
            $('#pricing-no-customer').hide();
            $('#customer-pricing-interface').hide();
            $('#tab-pricing .loading-spinner').show();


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
                success: function (response) {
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
                error: function () {
                    console.error('Customer pricing AJAX error');
                    pricingInterface.html('<div class="notice notice-error"><p>Error loading pricing interface. Please try again.</p></div>');
                    pricingInterface.show();
                },
                complete: function () {
                    $('#tab-pricing .loading-spinner').hide();
                    if (typeof b2bsk_update_footer === 'function') {
                        b2bsk_update_footer();
                    }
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

            data.orders.forEach(function (order) {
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

                    order.items.forEach(function (item) {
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

            data.lists.forEach(function (list) {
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

                    list.items.forEach(function (item) {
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
            $container.find('.accordion-toggle').on('click', function () {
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
                    $content.slideDown(function () {
                        // Update footer position after accordion opens
                        if (typeof b2bsk_update_footer === 'function') {
                            setTimeout(function () {
                                b2bsk_update_footer();
                            }, 50);
                        }
                    });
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
                success: function (response) {
                    if (response.success) {
                        showAdminNotice(response.data.message, 'success');

                        // Clear the order
                        LiveOrderManager.clear();

                        // Redirect to edit order page after a delay
                        setTimeout(function () {
                            window.location.href = response.data.order_url;
                        }, 2000);
                    } else {
                        showAdminNotice(response.data.message, 'error');
                        $btn.prop('disabled', false).text('Create Draft Order');
                    }
                },
                error: function () {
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
                success: function (response) {
                    if (response.success) {
                        showInlineNotice(response.data.message, 'success');
                    } else {
                        showInlineNotice(response.data.message, 'error');
                    }
                },
                error: function () {
                    showInlineNotice(b2bsk_create_order.strings.error_generic, 'error');
                },
                complete: function () {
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
                success: function (response) {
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
                error: function () {
                    showInlineNotice(b2bsk_create_order.strings.error_generic, 'error');
                },
                complete: function () {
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
                success: function (response) {
                    if (response.success) {
                        showInlineNotice(response.data.message, 'success');
                    } else {
                        showInlineNotice(response.data.message, 'error');
                    }
                },
                error: function () {
                    showInlineNotice(b2bsk_create_order.strings.error_generic, 'error');
                },
                complete: function () {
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
                    success: function (response) {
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
                    error: function () {
                        console.error('Customer load AJAX error');
                        // If customer loading fails, clean up URL
                        updateUrlWithCustomer(null);
                    }
                });
            }
        }

        function resetInterface() {

            // Hide panels
            $('#customer-context-panel, #customer-context-compact').slideUp();
            $('#b2bsk-customer-command-center').slideUp();

            // Show landing state with customer cards
            $('#customer-selection-landing').show();

            // Clear customer selection
            $customerSelect.val(null).trigger('change');

            // Clear URL parameter
            updateUrlWithCustomer(null);

            // Clear order
            LiveOrderManager.clear();
            LiveOrderManager.setCustomer(null);

            // Reset tab cache

            // Unmount React app
            document.dispatchEvent(new CustomEvent('b2bsk-unmount-quick-order-app'));

            // Reset tab to dashboard using global tab system
            $('.b2bsk-tab').removeClass('active').attr('aria-selected', 'false');
            $('.b2bsk-tab[data-tab="dashboard"]').addClass('active').attr('aria-selected', 'true');
            $('.b2bsk-tab-content').removeClass('active');
            $('#tab-dashboard').addClass('active');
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

            $('.b2bsk-customer-management-page h1').after($notice);

            // Make dismissible
            $notice.find('.notice-dismiss').on('click', function () {
                $notice.fadeOut(function () {
                    $(this).remove();
                });
            });

            // Auto-dismiss after 5 seconds for success messages
            if (type === 'success') {
                setTimeout(function () {
                    $notice.fadeOut(function () {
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
            $notice.hide().slideDown(300, function () {
                // Update footer position after notification appears
                if (typeof b2bsk_update_footer === 'function') {
                    setTimeout(function () {
                        b2bsk_update_footer();
                    }, 50);
                }
            });

            // Make dismissible
            $notice.find('.dismiss-btn').on('click', function () {
                $notice.slideUp(200, function () {
                    $(this).remove();
                });
            });

            // Auto-dismiss after specified duration
            setTimeout(function () {
                if ($notice.is(':visible')) {
                    $notice.slideUp(200, function () {
                        $(this).remove();
                    });
                }
            }, duration);

            // Return notice element for chaining
            return $notice;
        }
    });

    // Expose notification functions globally for other scripts
    window.showAdminNotice = function (message, type) {
        // Create notice at top of page (original WordPress style)
        type = type || 'info';

        const $notice = $('<div class="notice notice-' + type + ' is-dismissible">' +
            '<p>' + message + '</p>' +
            '<button type="button" class="notice-dismiss">' +
            '<span class="screen-reader-text">Dismiss this notice.</span>' +
            '</button>' +
            '</div>');

        $('.b2bsk-customer-management-page h1').after($notice);

        // Make dismissible
        $notice.find('.notice-dismiss').on('click', function () {
            $notice.fadeOut(function () {
                $(this).remove();
            });
        });

        // Auto-dismiss after 5 seconds for success messages
        if (type === 'success') {
            setTimeout(function () {
                $notice.fadeOut(function () {
                    $(this).remove();
                });
            }, 5000);
        }
    };

    window.showInlineNotice = function (message, type, duration) {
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
        $notice.hide().slideDown(300, function () {
            // Update footer position after notification appears
            if (typeof b2bsk_update_footer === 'function') {
                setTimeout(function () {
                    b2bsk_update_footer();
                }, 50);
            }
        });

        // Make dismissible
        $notice.find('.dismiss-btn').on('click', function () {
            $notice.slideUp(200, function () {
                $(this).remove();
            });
        });

        // Auto-dismiss after specified duration
        setTimeout(function () {
            if ($notice.is(':visible')) {
                $notice.slideUp(200, function () {
                    $(this).remove();
                });
            }
        }, duration);

        // Return notice element for chaining
        return $notice;
    };

    // Create B2BSK namespace if it doesn't exist
    window.B2BSK = window.B2BSK || {};

    // Create LiveOrder adapter for React app compatibility
    window.B2BSK.LiveOrder = (function () {
        let instance;

        function createInstance() {
            return {
                // Map LiveOrderManager methods to expected interface
                getItems: function () {
                    return LiveOrderManager.getItems().map(function (item) {
                        return {
                            id: item.variation_id || item.product_id,
                            product_id: item.product_id,
                            variation_id: item.variation_id || 0,
                            variation: item.variation || item.variation_attributes || {},
                            line_key: item.line_key || orderLineKey(item),
                            client_key: item.client_key || item.line_key || orderLineKey(item),
                            name: item.name,
                            sku: item.sku,
                            price: item.price,
                            formatted_price: item.formatted_price,
                            custom_price: item.custom_price,
                            quantity_rules: item.quantity_rules || {},
                            purchasable: item.purchasable !== false,
                            quantity: item.quantity
                        };
                    });
                },

                addItem: function (productData, quantity, options) {
                    return LiveOrderManager.addItem({
                        ...productData,
                        product_id: productData.product_id || (productData.variation_id ? productData.parent_id : productData.id),
                        variation_id: productData.variation_id || 0,
                        variation: productData.variation || productData.variation_attributes || {},
                        custom_price: (options && options.custom_price) ?? productData.custom_price,
                        formatted_price: productData.formatted_price || LiveOrderManager.formatPrice(productData.price)
                    }, quantity === undefined ? productData.quantity : quantity, options || {});
                },

                addItems: function (items, options) {
                    return LiveOrderManager.addItems(items, options || {});
                },

                updateQuantity: function (productId, quantity) {
                    LiveOrderManager.updateQuantity(productId, quantity);
                },

                removeItem: function (productId) {
                    return LiveOrderManager.removeItem(productId);
                },

                removeItems: function (identities) {
                    return LiveOrderManager.removeItems(identities);
                },

                getTotal: function () {
                    return LiveOrderManager.getTotal();
                },

                getItemCount: function () {
                    return LiveOrderManager.getTotalItems();
                },

                clear: function () {
                    LiveOrderManager.clear();
                },

                subscribe: function (callback) {
                    // Ensure a valid callback
                    if (typeof callback !== 'function') {
                        console.error('B2BSK.LiveOrder.subscribe requires a function');
                        return function () { };
                    }
                    // Register the original callback with LiveOrderManager
                    LiveOrderManager.subscribe(callback);
                    // Return an unsubscribe function for React-style cleanup
                    function unsubscribeFn() {
                        LiveOrderManager.unsubscribe(callback);
                    }
                    // Attach marker so adapter.unsubscribe can resolve the original callback
                    unsubscribeFn.__b2bskOriginalCallback = callback;
                    return unsubscribeFn;
                },

                unsubscribe: function (arg) {
                    // Support either the original callback or the unsubscribe function
                    if (arg && typeof arg === 'function' && arg.__b2bskOriginalCallback) {
                        LiveOrderManager.unsubscribe(arg.__b2bskOriginalCallback);
                    } else {
                        LiveOrderManager.unsubscribe(arg);
                    }
                },

                getState: function () {
                    return {
                        items: this.getItems(),
                        customerId: LiveOrderManager.customerId
                    };
                }
            };
        }

        return {
            getInstance: function () {
                if (!instance) {
                    instance = createInstance();
                }
                return instance;
            }
        };
    })();

    // Set up external order manager for Quick Order React app compatibility
    window.B2BSK_EXTERNAL_ORDER_MANAGER = window.B2BSK.LiveOrder.getInstance();

})(jQuery);
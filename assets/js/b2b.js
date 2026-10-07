/**
 * B2B Sales Kit B2B-specific JavaScript
 * Only loaded for authenticated B2B users
 */

(function($) {
    'use strict';

    var B2BSKB2B = {
        
        /**
         * Initialize B2B-specific functionality
         */
        init: function() {
            // this.initQuickOrder(); // Quick Order panel on single product page disabled
            this.initBulkPricing();
            this.initSubaccountManagement();
            this.initQuoteManagement();
        },

        /**
         * Initialize quick order functionality
         */
        initQuickOrder: function() {
            // Add quick order form to product pages
            this.addQuickOrderForm();
            
            // Handle CSV upload for bulk orders
            this.initCSVUpload();
        },

        /**
         * Add quick order form to appropriate pages
         */
        addQuickOrderForm: function() {
            if ($('.single-product').length && !$('.quick-order-form').length) {
                var form = $('<div class="quick-order-form">' +
                    '<h4>Quick Order</h4>' +
                    '<div class="quick-order-inputs">' +
                    '<input type="number" class="qty-input" placeholder="Qty" min="1" value="1">' +
                    '<button type="button" class="b2bsk-button quick-add-to-cart">Quick Add to Cart</button>' +
                    '</div>' +
                    '</div>');
                
                $('.summary').append(form);
                
                // Bind quick add to cart
                $('.quick-add-to-cart').on('click', this.quickAddToCart);
            }
        },

        /**
         * Handle quick add to cart
         */
        quickAddToCart: function(e) {
            e.preventDefault();
            
            var button = $(this);
            var qty = button.siblings('.qty-input').val();
            var productId = $('input[name="add-to-cart"]').val() || 
                           $('button[name="add-to-cart"]').val() ||
                           $('.product').data('product-id');
            
            if (!productId || !qty) {
                return;
            }
            
            B2BSKPublic.showLoading(button);
            
            $.post(wc_add_to_cart_params.ajax_url, {
                action: 'woocommerce_add_to_cart',
                product_id: productId,
                quantity: qty
            })
            .done(function(response) {
                if (response.error) {
                    B2BSKPublic.showNotice('error', response.error);
                } else {
                    B2BSKPublic.showNotice('success', 'Product added to cart successfully!');
                    
                    // Update cart fragments
                    if (response.fragments) {
                        $.each(response.fragments, function(key, value) {
                            $(key).replaceWith(value);
                        });
                    }
                }
            })
            .fail(function() {
                B2BSKPublic.showNotice('error', 'Failed to add product to cart.');
            })
            .always(function() {
                B2BSKPublic.hideLoading(button);
            });
        },

        /**
         * Initialize CSV upload for bulk orders
         */
        initCSVUpload: function() {
            // Add CSV upload to shop pages
            if ($('.shop').length && !$('.csv-upload-form').length) {
                var uploadForm = $('<div class="csv-upload-form">' +
                    '<h4>Bulk Order via CSV</h4>' +
                    '<input type="file" accept=".csv" class="csv-file-input">' +
                    '<button type="button" class="b2bsk-button process-csv">Process CSV</button>' +
                    '<div class="csv-instructions">' +
                    '<small>CSV format: SKU, Quantity (one per line)</small>' +
                    '</div>' +
                    '</div>');
                
                $('.shop-header, .archive-header').first().after(uploadForm);
                
                $('.process-csv').on('click', this.processCSV);
            }
        },

        /**
         * Process CSV file for bulk orders
         */
        processCSV: function(e) {
            e.preventDefault();
            
            var button = $(this);
            var fileInput = $('.csv-file-input')[0];
            var file = fileInput.files[0];
            
            if (!file) {
                B2BSKPublic.showNotice('error', 'Please select a CSV file.');
                return;
            }
            
            var reader = new FileReader();
            reader.onload = function(e) {
                var csv = e.target.result;
                var lines = csv.split('\n');
                var orders = [];
                
                lines.forEach(function(line) {
                    var parts = line.split(',');
                    if (parts.length >= 2) {
                        orders.push({
                            sku: parts[0].trim(),
                            quantity: parseInt(parts[1].trim())
                        });
                    }
                });
                
                if (orders.length > 0) {
                    B2BSKB2B.processBulkOrders(orders, button);
                } else {
                    B2BSKPublic.showNotice('error', 'No valid orders found in CSV.');
                }
            };
            
            reader.readAsText(file);
        },

        /**
         * Process bulk orders
         */
        processBulkOrders: function(orders, button) {
            B2BSKPublic.showLoading(button);
            
            $.post(b2bsk_public.ajax_url, {
                action: 'b2b_sales_kit_process_bulk_orders',
                orders: orders,
                nonce: b2bsk_public.nonce
            })
            .done(function(response) {
                if (response.success) {
                    B2BSKPublic.showNotice('success', response.data.message);
                    
                    if (response.data.redirect) {
                        window.location.href = response.data.redirect;
                    }
                } else {
                    B2BSKPublic.showNotice('error', response.data.message || 'Failed to process bulk orders.');
                }
            })
            .fail(function() {
                B2BSKPublic.showNotice('error', 'Failed to process bulk orders.');
            })
            .always(function() {
                B2BSKPublic.hideLoading(button);
            });
        },

        /**
         * Initialize bulk pricing display
         */
        initBulkPricing: function() {
            $('.product').each(function() {
                var product = $(this);
                var productId = product.data('product-id');
                
                if (productId) {
                    B2BSKB2B.loadBulkPricing(productId, product);
                }
            });
        },

        /**
         * Load bulk pricing tiers
         */
        loadBulkPricing: function(productId, container) {
            $.post(b2bsk_public.ajax_url, {
                action: 'b2b_sales_kit_get_bulk_pricing',
                product_id: productId,
                nonce: b2bsk_public.nonce
            })
            .done(function(response) {
                if (response.success && response.data.tiers) {
                    var tiersHtml = '<div class="bulk-pricing-tiers"><h5>Bulk Pricing:</h5><ul>';
                    
                    response.data.tiers.forEach(function(tier) {
                        tiersHtml += '<li>' + tier.min_qty + '+: ' + tier.price + '</li>';
                    });
                    
                    tiersHtml += '</ul></div>';
                    
                    container.find('.price').after(tiersHtml);
                }
            });
        },

        /**
         * Initialize subaccount management
         */
        initSubaccountManagement: function() {
            // Add subaccount controls to My Account
            if ($('.woocommerce-MyAccount-content').length) {
                this.addSubaccountControls();
            }
        },

        /**
         * Add subaccount management controls
         */
        addSubaccountControls: function() {
            // This will be expanded by Team Bravo
        },

        /**
         * Initialize quote management
         */
        initQuoteManagement: function() {
            // Add quote-related functionality
            this.initQuoteRequests();
            this.initQuoteResponses();
        },

        /**
         * Initialize quote request functionality
         */
        initQuoteRequests: function() {
            // Add "Request Quote" buttons to products
            $('.product .add-to-cart-wrapper').each(function() {
                if (!$(this).find('.request-quote').length) {
                    $(this).append('<button type="button" class="b2bsk-button secondary request-quote" data-product-id="' + 
                        $(this).closest('.product').data('product-id') + '">Request Quote</button>');
                }
            });
        },

        /**
         * Initialize quote response handling
         */
        initQuoteResponses: function() {
            // Handle quote accept/decline actions
            $('.quote-actions').on('click', '.accept-quote, .decline-quote', function(e) {
                e.preventDefault();
                
                var button = $(this);
                var action = button.hasClass('accept-quote') ? 'accept' : 'decline';
                var quoteId = button.data('quote-id');
                
                B2BSKPublic.showLoading(button);
                
                $.post(b2bsk_public.ajax_url, {
                    action: 'b2b_sales_kit_quote_response',
                    quote_id: quoteId,
                    response: action,
                    nonce: b2bsk_public.nonce
                })
                .done(function(response) {
                    if (response.success) {
                        B2BSKPublic.showNotice('success', response.data.message);
                        
                        if (response.data.reload) {
                            location.reload();
                        }
                    } else {
                        B2BSKPublic.showNotice('error', response.data.message || 'Failed to process quote response.');
                    }
                })
                .fail(function() {
                    B2BSKPublic.showNotice('error', 'Failed to process quote response.');
                })
                .always(function() {
                    B2BSKPublic.hideLoading(button);
                });
            });
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        // Only initialize for B2B users
        if (b2bsk_public.is_b2b_user) {
            B2BSKB2B.init();
        }
    });

    // Expose to global scope
    window.B2BSKB2B = B2BSKB2B;

})(jQuery);
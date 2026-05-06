/**
 * B2B Sales Kit Public JavaScript
 */

(function($) {
    'use strict';

    var B2BSKPublic = {
        
        /**
         * Initialize public functionality
         */
        init: function() {
            this.bindEvents();
            this.initB2BFeatures();
            this.initAjaxLoading();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // B2B specific buttons
            $('.b2bsk-button').on('click', this.handleButtonClick);
            
            // Quote request functionality
            $('.request-quote').on('click', this.requestQuote);
            
            // Quick order functionality
            $('.quick-order').on('submit', this.handleQuickOrder);
            
            // Price visibility toggle
            $('.toggle-price-visibility').on('click', this.togglePriceVisibility);
        },

        /**
         * Initialize B2B specific features
         */
        initB2BFeatures: function() {
            // Only for B2B users
            if (!b2bsk_public.is_b2b_user) {
                return;
            }

            this.initGroupPricing();
            this.initBulkActions();
            this.initSubaccountFeatures();
        },

        /**
         * Initialize AJAX loading indicators
         */
        initAjaxLoading: function() {
            $(document).ajaxStart(function() {
                $('body').addClass('b2bsk-ajax-loading');
            });

            $(document).ajaxStop(function() {
                $('body').removeClass('b2bsk-ajax-loading');
            });
        },

        /**
         * Handle B2B button clicks
         */
        handleButtonClick: function(e) {
            var button = $(this);
            var action = button.data('action');
            
            if (!action) {
                return;
            }

            e.preventDefault();
            
            // Show loading state
            B2BSKPublic.showLoading(button);
            
            // Handle specific actions
            switch (action) {
                case 'add-to-quote':
                    B2BSKPublic.addToQuote(button);
                    break;
                case 'quick-reorder':
                    B2BSKPublic.quickReorder(button);
                    break;
                case 'save-for-later':
                    B2BSKPublic.saveForLater(button);
                    break;
                default:
                    B2BSKPublic.hideLoading(button);
                    break;
            }
        },

        /**
         * Initialize group pricing display
         */
        initGroupPricing: function() {
            // Skip if no group ID or AJAX not available
            if (!b2bsk_public.user_group_id || !b2bsk_public.ajax_url) {
                return;
            }

            var products = $('.product[data-product-id]');
            var maxConcurrent = 3; // Limit concurrent requests
            var delay = 100; // Delay between requests
            var processedCount = 0;

            products.each(function(index) {
                var product = $(this);
                var productId = product.data('product-id');
                
                if (productId && !product.hasClass('b2bsk-price-processed')) {
                    // Add processed class to prevent duplicate requests
                    product.addClass('b2bsk-price-processed');
                    
                    // Stagger requests to prevent overload
                    setTimeout(function() {
                        B2BSKPublic.loadGroupPrice(productId, product);
                    }, Math.floor(index / maxConcurrent) * delay);
                }
            });
        },

        /**
         * Load group-specific pricing with error handling
         */
        loadGroupPrice: function(productId, container) {
            // Add loading indicator
            var priceElement = container.find('.price');
            var originalHtml = priceElement.html();
            
            $.post(b2bsk_public.ajax_url, {
                action: 'b2b_sales_kit_get_group_price',
                product_id: productId,
                nonce: b2bsk_public.nonce
            })
            .done(function(response) {
                if (response.success && response.data.html) {
                    priceElement.html(response.data.html);
                } else {
                    // Log error but don't show to user
                    if (console && console.warn) {
                        console.warn('B2B Sales Kit: Failed to load group price for product ' + productId);
                    }
                }
            })
            .fail(function(xhr, status, error) {
                // Log error but don't break the page
                if (console && console.error) {
                    console.error('B2B Sales Kit: AJAX error loading group price', {
                        productId: productId,
                        status: status,
                        error: error
                    });
                }
            });
        },

        /**
         * Initialize bulk actions for B2B users
         */
        initBulkActions: function() {
            // Add bulk selection checkboxes
            $('.products .product').each(function() {
                var product = $(this);
                if (!product.find('.bulk-select').length) {
                    product.prepend('<input type="checkbox" class="bulk-select" data-product-id="' + product.data('product-id') + '">');
                }
            });

            // Add bulk actions toolbar
            if (!$('.bulk-actions-toolbar').length) {
                $('.products').before(
                    '<div class="bulk-actions-toolbar" style="display: none;">' +
                    '<select class="bulk-action-select">' +
                    '<option value="">' + 'Select Action' + '</option>' +
                    '<option value="add-to-cart">' + 'Add to Cart' + '</option>' +
                    '<option value="add-to-quote">' + 'Add to Quote' + '</option>' +
                    '</select>' +
                    '<button type="button" class="b2bsk-button apply-bulk-action">' + 'Apply' + '</button>' +
                    '</div>'
                );
            }

            // Handle bulk selection
            $('.bulk-select').on('change', this.handleBulkSelection);
            $('.apply-bulk-action').on('click', this.applyBulkAction);
        },

        /**
         * Handle bulk selection changes
         */
        handleBulkSelection: function() {
            var selectedCount = $('.bulk-select:checked').length;
            var toolbar = $('.bulk-actions-toolbar');
            
            if (selectedCount > 0) {
                toolbar.show();
            } else {
                toolbar.hide();
            }
        },

        /**
         * Apply bulk action to selected products
         */
        applyBulkAction: function(e) {
            e.preventDefault();
            
            var action = $('.bulk-action-select').val();
            var selectedProducts = $('.bulk-select:checked').map(function() {
                return $(this).data('product-id');
            }).get();
            
            if (!action || selectedProducts.length === 0) {
                return;
            }
            
            B2BSKPublic.showLoading($(this));
            
            $.post(b2bsk_public.ajax_url, {
                action: 'b2b_sales_kit_bulk_action',
                bulk_action: action,
                product_ids: selectedProducts,
                nonce: b2bsk_public.nonce
            })
            .done(function(response) {
                if (response.success) {
                    B2BSKPublic.showNotice('success', response.data.message);
                    
                    // Reset selections
                    $('.bulk-select').prop('checked', false);
                    $('.bulk-actions-toolbar').hide();
                } else {
                    B2BSKPublic.showNotice('error', response.data.message || b2bsk_public.strings.error);
                }
            })
            .fail(function() {
                B2BSKPublic.showNotice('error', b2bsk_public.strings.error);
            })
            .always(function() {
                B2BSKPublic.hideLoading($('.apply-bulk-action'));
            });
        },

        /**
         * Initialize subaccount features
         */
        initSubaccountFeatures: function() {
            // Add spending limit indicators
            $('.cart-totals').each(function() {
                B2BSKPublic.checkSpendingLimits($(this));
            });
        },

        /**
         * Handle quote requests
         */
        requestQuote: function(e) {
            e.preventDefault();
            
            var button = $(this);
            var productId = button.data('product-id');
            
            if (!b2bsk_public.is_b2b_user) {
                B2BSKPublic.showNotice('error', b2bsk_public.strings.login_required);
                return;
            }
            
            B2BSKPublic.showLoading(button);
            
            $.post(b2bsk_public.ajax_url, {
                action: 'b2b_sales_kit_request_quote',
                product_id: productId,
                nonce: b2bsk_public.nonce
            })
            .done(function(response) {
                if (response.success) {
                    B2BSKPublic.showNotice('success', response.data.message);
                } else {
                    B2BSKPublic.showNotice('error', response.data.message || b2bsk_public.strings.error);
                }
            })
            .fail(function() {
                B2BSKPublic.showNotice('error', b2bsk_public.strings.error);
            })
            .always(function() {
                B2BSKPublic.hideLoading(button);
            });
        },

        /**
         * Handle quick order form submission
         */
        handleQuickOrder: function(e) {
            e.preventDefault();
            
            var form = $(this);
            var formData = form.serialize();
            
            B2BSKPublic.showLoading(form.find('button[type="submit"]'));
            
            $.post(b2bsk_public.ajax_url, formData + '&action=b2b_sales_kit_quick_order&nonce=' + b2bsk_public.nonce)
                .done(function(response) {
                    if (response.success) {
                        B2BSKPublic.showNotice('success', response.data.message);
                        form[0].reset();
                    } else {
                        B2BSKPublic.showNotice('error', response.data.message || b2bsk_public.strings.error);
                    }
                })
                .fail(function() {
                    B2BSKPublic.showNotice('error', b2bsk_public.strings.error);
                })
                .always(function() {
                    B2BSKPublic.hideLoading(form.find('button[type="submit"]'));
                });
        },

        /**
         * Add product to quote
         */
        addToQuote: function(button) {
            var productId = button.data('product-id');
            var quantity = button.data('quantity') || 1;
            
            $.post(b2bsk_public.ajax_url, {
                action: 'b2b_sales_kit_add_to_quote',
                product_id: productId,
                quantity: quantity,
                nonce: b2bsk_public.nonce
            })
            .done(function(response) {
                if (response.success) {
                    B2BSKPublic.showNotice('success', response.data.message);
                } else {
                    B2BSKPublic.showNotice('error', response.data.message || b2bsk_public.strings.error);
                }
            })
            .fail(function() {
                B2BSKPublic.showNotice('error', b2bsk_public.strings.error);
            })
            .always(function() {
                B2BSKPublic.hideLoading(button);
            });
        },

        /**
         * Quick reorder functionality
         */
        quickReorder: function(button) {
            var orderId = button.data('order-id');
            
            $.post(b2bsk_public.ajax_url, {
                action: 'b2b_sales_kit_quick_reorder',
                order_id: orderId,
                nonce: b2bsk_public.nonce
            })
            .done(function(response) {
                if (response.success) {
                    B2BSKPublic.showNotice('success', response.data.message);
                    if (response.data.redirect) {
                        window.location.href = response.data.redirect;
                    }
                } else {
                    B2BSKPublic.showNotice('error', response.data.message || b2bsk_public.strings.error);
                }
            })
            .fail(function() {
                B2BSKPublic.showNotice('error', b2bsk_public.strings.error);
            })
            .always(function() {
                B2BSKPublic.hideLoading(button);
            });
        },

        /**
         * Save for later functionality
         */
        saveForLater: function(button) {
            var productId = button.data('product-id');
            
            $.post(b2bsk_public.ajax_url, {
                action: 'b2b_sales_kit_save_for_later',
                product_id: productId,
                nonce: b2bsk_public.nonce
            })
            .done(function(response) {
                if (response.success) {
                    B2BSKPublic.showNotice('success', response.data.message);
                } else {
                    B2BSKPublic.showNotice('error', response.data.message || b2bsk_public.strings.error);
                }
            })
            .fail(function() {
                B2BSKPublic.showNotice('error', b2bsk_public.strings.error);
            })
            .always(function() {
                B2BSKPublic.hideLoading(button);
            });
        },

        /**
         * Check spending limits for subaccounts
         */
        checkSpendingLimits: function(container) {
            var total = container.find('.order-total .amount').text();
            
            if (total) {
                $.post(b2bsk_public.ajax_url, {
                    action: 'b2b_sales_kit_check_spending_limit',
                    total: total,
                    nonce: b2bsk_public.nonce
                })
                .done(function(response) {
                    if (response.data.warning) {
                        container.after('<div class="spending-limit-warning">' + response.data.warning + '</div>');
                    }
                });
            }
        },

        /**
         * Toggle price visibility
         */
        togglePriceVisibility: function(e) {
            e.preventDefault();
            
            $('.price').toggle();
            $(this).text(function(i, text) {
                return text === 'Show Prices' ? 'Hide Prices' : 'Show Prices';
            });
        },

        /**
         * Show loading state
         */
        showLoading: function(element) {
            element.addClass('b2bsk-loading').prop('disabled', true);
        },

        /**
         * Hide loading state
         */
        hideLoading: function(element) {
            element.removeClass('b2bsk-loading').prop('disabled', false);
        },

        /**
         * Show user notice
         */
        showNotice: function(type, message) {
            var notice = $('<div class="woocommerce-message woocommerce-message--' + type + '">' + message + '</div>');
            
            if ($('.woocommerce-notices-wrapper').length) {
                $('.woocommerce-notices-wrapper').prepend(notice);
            } else {
                $('main, .main, .content').first().prepend(notice);
            }
            
            // Auto-hide success messages
            if (type === 'success') {
                setTimeout(function() {
                    notice.fadeOut();
                }, 5000);
            }

            // Scroll to notice
            $('html, body').animate({
                scrollTop: notice.offset().top - 100
            }, 500);
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        // Check if b2bsk_public object is available
        if (typeof b2bsk_public === 'undefined') {
            console.warn('B2B Sales Kit: Plugin script object not loaded. Skipping initialization.');
            return;
        }
        
        // Check for required properties
        if (!b2bsk_public.ajax_url || !b2bsk_public.nonce) {
            console.warn('B2B Sales Kit: Required AJAX parameters missing. Skipping initialization.');
            return;
        }
        
        B2BSKPublic.init();
    });

    // Expose to global scope
    window.B2BSKPublic = B2BSKPublic;

})(jQuery);
/**
 * B2B Sales Kit - Admin Order Duplication JavaScript
 *
 * Handles the frontend JavaScript for order duplication functionality
 * in the WordPress admin area.
 *
 * @package B2BSalesKit
 * @since 1.0.0
 */

(function($) {
    'use strict';

    /**
     * Order Duplication Handler
     */
    var OrderDuplication = {
        
        /**
         * Initialize the duplication functionality
         */
        init: function() {
            this.bindEvents();
            this.showNotices();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Handle duplicate action clicks
            $(document).on('click', '.b2bsk_duplicate', this.handleDuplicateClick);
            
            // Handle bulk duplication notices
            this.handleBulkNotices();
            
            // Show duplication success notice if redirected from duplication
            if (this.getUrlParameter('duplicated') === '1') {
                this.showSuccessNotice(b2bsk_order_duplication.strings.success);
            }
        },

        /**
         * Handle individual duplicate action click
         */
        handleDuplicateClick: function(e) {
            e.preventDefault();
            
            if (!confirm(b2bsk_order_duplication.strings.confirm_duplicate)) {
                return;
            }

            var $link = $(this);
            var originalText = $link.text();
            
            // Show loading state
            $link.text(b2bsk_order_duplication.strings.duplicating);
            $link.css('pointer-events', 'none');
            
            // The link already has the proper URL with nonce, so we can proceed
            window.location.href = $link.attr('href');
        },

        /**
         * Handle bulk action notices
         */
        handleBulkNotices: function() {
            var duplicatedCount = this.getUrlParameter('bulk_duplicated');
            var failedCount = this.getUrlParameter('bulk_failed');
            
            if (duplicatedCount || failedCount) {
                var message = '';
                
                if (duplicatedCount > 0) {
                    message += sprintf(
                        /* translators: %d: number of orders */
                        wp.i18n._n(
                            '%d order duplicated successfully.',
                            '%d orders duplicated successfully.',
                            duplicatedCount,
                            'b2b-sales-kit'
                        ),
                        duplicatedCount
                    );
                }
                
                if (failedCount > 0) {
                    if (message) message += ' ';
                    message += sprintf(
                        /* translators: %d: number of orders */
                        wp.i18n._n(
                            '%d order failed to duplicate.',
                            '%d orders failed to duplicate.',
                            failedCount,
                            'b2b-sales-kit'
                        ),
                        failedCount
                    );
                }
                
                if (message) {
                    var noticeType = (failedCount > 0 && duplicatedCount === 0) ? 'error' : 'success';
                    this.showAdminNotice(message, noticeType);
                }
            }
        },

        /**
         * Show admin notices
         */
        showNotices: function() {
            // This would typically be handled by PHP admin notices
            // But we can also show JavaScript-based notices if needed
        },

        /**
         * Show success notice
         */
        showSuccessNotice: function(message) {
            this.showAdminNotice(message, 'success');
        },

        /**
         * Show error notice
         */
        showErrorNotice: function(message) {
            this.showAdminNotice(message, 'error');
        },

        /**
         * Show admin notice
         */
        showAdminNotice: function(message, type) {
            type = type || 'info';
            
            var $notice = $('<div class="notice notice-' + type + ' is-dismissible b2bsk-order-duplication-notice ' + type + '">')
                .append('<p>' + message + '</p>')
                .append('<button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button>');
            
            // Add to the top of the main content area
            if ($('.wrap h1').length) {
                $notice.insertAfter('.wrap h1');
            } else {
                $notice.prependTo('.wrap');
            }
            
            // Make notice dismissible
            $notice.on('click', '.notice-dismiss', function() {
                $(this).parent().fadeOut();
            });
            
            // Auto-dismiss success notices after 5 seconds
            if (type === 'success') {
                setTimeout(function() {
                    $notice.fadeOut();
                }, 5000);
            }
        },

        /**
         * Get URL parameter value
         */
        getUrlParameter: function(name) {
            name = name.replace(/[\[]/, '\\[').replace(/[\]]/, '\\]');
            var regex = new RegExp('[\\?&]' + name + '=([^&#]*)');
            var results = regex.exec(location.search);
            return results === null ? '' : decodeURIComponent(results[1].replace(/\+/g, ' '));
        },

        /**
         * Simple sprintf implementation
         */
        sprintf: function(str) {
            var args = Array.prototype.slice.call(arguments, 1);
            var i = 0;
            return str.replace(/%[sdj%]/g, function(x) {
                if (x === '%%') return x;
                if (i >= args.length) return x;
                switch (x) {
                    case '%s': return String(args[i++]);
                    case '%d': return Number(args[i++]);
                    case '%j':
                        try {
                            return JSON.stringify(args[i++]);
                        } catch (_) {
                            return '[Circular]';
                        }
                    default:
                        return x;
                }
            });
        }
    };

    /**
     * Enhanced Order Edit Page Functionality
     */
    var OrderEditEnhancements = {
        
        /**
         * Initialize edit page enhancements
         */
        init: function() {
            if (this.isOrderEditPage()) {
                this.bindEditPageEvents();
            }
        },

        /**
         * Check if we're on an order edit page
         */
        isOrderEditPage: function() {
            return $('body').hasClass('post-type-shop_order') && 
                   ($('body').hasClass('post-php') || $('body').hasClass('post-new-php'));
        },

        /**
         * Bind events for order edit page
         */
        bindEditPageEvents: function() {
            // Handle order action selection change
            $(document).on('change', 'select[name="wc_order_action"]', this.handleOrderActionChange);
            
            // Add confirmation to duplicate action
            var self = this;
            $(document).on('click', 'button.wc-reload', function() {
                var selectedAction = $('select[name="wc_order_action"]').val();
                if (selectedAction === 'b2bsk_duplicate_order') {
                    if (!confirm(b2bsk_order_duplication.strings.confirm_duplicate)) {
                        return false;
                    }
                }
            });
        },

        /**
         * Handle order action selection change
         */
        handleOrderActionChange: function() {
            var selectedAction = $(this).val();
            
            if (selectedAction === 'b2bsk_duplicate_order') {
                // Could show additional information or settings here
                OrderEditEnhancements.showDuplicationInfo();
            }
        },

        /**
         * Show duplication information
         */
        showDuplicationInfo: function() {
            // Remove any existing info
            $('.b2bsk-duplication-info').remove();
            
            var infoHtml = '<div class="b2bsk-duplication-info notice notice-info inline" style="margin: 10px 0;">' +
                '<p><strong>' + wp.i18n.__('Order Duplication:', 'b2b-sales-kit') + '</strong> ' +
                wp.i18n.__('This will create a complete copy of this order with all items, customer information, and configured settings.', 'b2b-sales-kit') + '</p>' +
                '</div>';
            
            $('.wc-order-data-row .wc-order-bulk-actions').after(infoHtml);
        }
    };

    /**
     * Order Preview Modal Enhancements (if applicable)
     */
    var OrderPreviewEnhancements = {
        
        /**
         * Initialize preview enhancements
         */
        init: function() {
            this.bindPreviewEvents();
        },

        /**
         * Bind preview-related events
         */
        bindPreviewEvents: function() {
            // This could be used to add duplicate functionality to order preview modals
            // Currently WooCommerce order preview is limited, but this provides extensibility
        }
    };

    /**
     * Utility Functions
     */
    var Utils = {
        
        /**
         * Debounce function calls
         */
        debounce: function(func, wait, immediate) {
            var timeout;
            return function() {
                var context = this, args = arguments;
                var later = function() {
                    timeout = null;
                    if (!immediate) func.apply(context, args);
                };
                var callNow = immediate && !timeout;
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
                if (callNow) func.apply(context, args);
            };
        },

        /**
         * Show loading spinner
         */
        showSpinner: function($element) {
            $element.append('<span class="spinner is-active" style="float: none; margin-left: 5px;"></span>');
        },

        /**
         * Hide loading spinner
         */
        hideSpinner: function($element) {
            $element.find('.spinner').remove();
        }
    };

    /**
     * Simple sprintf function if not available globally
     */
    if (typeof sprintf === 'undefined') {
        window.sprintf = OrderDuplication.sprintf;
    }

    /**
     * Initialize everything when DOM is ready
     */
    $(document).ready(function() {
        OrderDuplication.init();
        OrderEditEnhancements.init();
        OrderPreviewEnhancements.init();
    });

    /**
     * Also initialize on AJAX complete for dynamic content
     */
    $(document).ajaxComplete(function(event, xhr, settings) {
        // Re-initialize for dynamically loaded content
        if (settings.url && settings.url.indexOf('admin-ajax.php') !== -1) {
            // Small delay to ensure DOM is updated
            setTimeout(function() {
                OrderDuplication.bindEvents();
            }, 100);
        }
    });

})(jQuery);
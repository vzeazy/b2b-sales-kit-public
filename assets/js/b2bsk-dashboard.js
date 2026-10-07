/**
 * B2B Sales Kit Dashboard JavaScript
 * 
 * Handles interactions for the Mission Control dashboard including:
 * - Re-order button functionality
 * - Accordion-style order view
 * 
 * @package B2BSalesKit
 * @since 1.0.0
 */

(function($) {
    'use strict';

    /**
     * Dashboard controller object
     */
    const B2BSKDashboard = {
        
        /**
         * Initialize dashboard functionality
         */
        init: function() {
            this.bindEvents();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Re-order button click handler
            $(document).on('click', '.reorder-btn', this.handleReorder.bind(this));
            
            // View button click handler for accordion
            $(document).on('click', '.b2bsk-order-view-btn', this.handleOrderView.bind(this));
        },

        /**
         * Handle re-order button click
         * 
         * @param {Event} e Click event
         */
        handleReorder: function(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const orderId = $button.data('order-id');
            
            if (!orderId) {
                return;
            }

            // Disable button and show loading state
            $button.prop('disabled', true).text(b2bsk_dashboard_vars.i18n.processing);

            // First, fetch order items
            $.ajax({
                url: b2bsk_dashboard_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_get_order_items',
                    order_id: orderId,
                    nonce: b2bsk_dashboard_vars.nonce
                },
                success: (response) => {
                    if (response.success && response.data.items) {
                        // Now add items to cart
                        this.addItemsToCart(response.data.items, $button);
                    } else {
                        this.showNotice(response.data.message || b2bsk_dashboard_vars.i18n.error, 'error');
                        $button.prop('disabled', false).text(b2bsk_dashboard_vars.i18n.reorder);
                    }
                },
                error: () => {
                    this.showNotice(b2bsk_dashboard_vars.i18n.error, 'error');
                    $button.prop('disabled', false).text(b2bsk_dashboard_vars.i18n.reorder);
                }
            });
        },

        /**
         * Add items to cart using unified AJAX handler
         * 
         * @param {Array} items Order items
         * @param {jQuery} $button Original button element
         */
        addItemsToCart: function(items, $button) {
            $.ajax({
                url: b2bsk_dashboard_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_ordering_suite_add_to_cart',
                    items: JSON.stringify(items),
                    nonce: b2bsk_dashboard_vars.ordering_nonce
                },
                success: (response) => {
                    if (response.success) {
                        // Show success message
                        this.showNotice(b2bsk_dashboard_vars.i18n.items_added, 'success');
                        
                        // Redirect to cart after short delay
                        setTimeout(() => {
                            window.location.href = b2bsk_dashboard_vars.cart_url;
                        }, 1000);
                    } else {
                        this.showNotice(response.data.message || b2bsk_dashboard_vars.i18n.error, 'error');
                        $button.prop('disabled', false).text(b2bsk_dashboard_vars.i18n.reorder);
                    }
                },
                error: () => {
                    this.showNotice(b2bsk_dashboard_vars.i18n.error, 'error');
                    $button.prop('disabled', false).text(b2bsk_dashboard_vars.i18n.reorder);
                }
            });
        },

        /**
         * Handle order view button click for accordion
         * 
         * @param {Event} e Click event
         */
        handleOrderView: function(e) {
            e.preventDefault();
            
            const $link = $(e.currentTarget);
            const $row = $link.closest('tr');
            const orderId = $link.data('order-id');
            
            // Check if details row already exists
            let $detailsRow = $row.next('.order-details-row');
            
            if ($detailsRow.length) {
                // Toggle existing row
                $detailsRow.toggle();
                $link.toggleClass('expanded');
                return;
            }

            // Create loading row
            $detailsRow = $('<tr class="order-details-row loading"><td colspan="5"><div class="order-details-content"><span class="spinner is-active"></span> ' + b2bsk_dashboard_vars.i18n.loading + '</div></td></tr>');
            $row.after($detailsRow);
            $link.addClass('expanded');

            // Fetch order details
            $.ajax({
                url: b2bsk_dashboard_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_get_order_details',
                    order_id: orderId,
                    nonce: b2bsk_dashboard_vars.nonce
                },
                success: (response) => {
                    if (response.success && response.data.html) {
                        $detailsRow.removeClass('loading');
                        $detailsRow.find('.order-details-content').html(response.data.html);
                    } else {
                        $detailsRow.remove();
                        $link.removeClass('expanded');
                        this.showNotice(response.data.message || b2bsk_dashboard_vars.i18n.error, 'error');
                    }
                },
                error: () => {
                    $detailsRow.remove();
                    $link.removeClass('expanded');
                    this.showNotice(b2bsk_dashboard_vars.i18n.error, 'error');
                }
            });
        },

        /**
         * Show notice message
         * 
         * @param {string} message Notice message
         * @param {string} type Notice type (success/error)
         */
        showNotice: function(message, type = 'success') {
            // Remove existing notices
            $('.b2bsk-notice').remove();
            
            const noticeClass = type === 'error' ? 'woocommerce-error' : 'woocommerce-message';
            const $notice = $('<div class="b2bsk-notice ' + noticeClass + '" role="alert">' + message + '</div>');
            
            $('.b2bsk-dashboard').prepend($notice);
            
            // Auto-remove after 5 seconds
            setTimeout(() => {
                $notice.fadeOut(() => $notice.remove());
            }, 5000);
        }
    };

    // Initialize when DOM is ready
    $(document).ready(function() {
        B2BSKDashboard.init();
    });

})(jQuery);
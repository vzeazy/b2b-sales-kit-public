/**
 * Enhanced B2B Payment Page - JavaScript
 * 
 * Handles B2B-specific payment page functionality including form validation,
 * AJAX interactions, and payment link management.
 * 
 * @package B2BSalesKit
 * @subpackage Assets/JS
 * @since 1.0.0
 */

(function($) {
    'use strict';

    /**
     * Enhanced B2B Payment functionality
     */
    var EnhancedPayment = {
        
        /**
         * Initialize the enhanced payment functionality
         */
        init: function() {
            this.bindEvents();
            this.initFormValidation();
            this.initTableFeatures();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Download order summary
            $(document).on('click', '#b2bsk-download-summary', this.downloadOrderSummary.bind(this));
            
            // QR Code smart conditional functionality
            this.initSmartQRCode();
            $(document).on('click', '#b2bsk-qr-toggle-mobile', this.toggleMobileQR.bind(this));
            
            // Download invoice from completion page
            $(document).on('click', '.b2bsk-download-invoice', this.downloadInvoice.bind(this));
            
            // Reference number validation
            $(document).on('blur', '#b2bsk-reference-number', this.validateReferenceNumber.bind(this));
            $(document).on('input', '#b2bsk-reference-number', this.clearValidationError.bind(this));
            
            // Form submission validation
            $(document).on('submit', 'form.checkout', this.validateCheckoutForm.bind(this));
            
            // Handle WooCommerce checkout updates
            $(document.body).on('checkout_error updated_checkout', function() {
                EnhancedPayment.refreshEventHandlers();
            });
        },

        /**
         * Refresh event handlers for dynamically updated content
         */
        refreshEventHandlers: function() {
            // Event delegation handles most cases, but reinitialize form validation
            this.initFormValidation();
        },

        /**
         * Initialize form validation
         */
        initFormValidation: function() {
            // Check if reference number is required
            var referenceRequired = $('input[name="b2bsk_reference_required"]').length > 0;
            
            if (referenceRequired) {
                this.setupReferenceValidation();
            }
        },

        /**
         * Setup reference number validation
         */
        setupReferenceValidation: function() {
            var $referenceField = $('#b2bsk-reference-number');
            
            if ($referenceField.length) {
                // Add required attribute for browser validation
                $referenceField.attr('required', 'required');
                
                // Add visual indicator
                var $label = $referenceField.closest('.b2bsk-field-group').find('label');
                if ($label.length && $label.find('.required').length === 0) {
                    $label.append(' <span class="required" style="color: #d63638;">*</span>');
                }
            }
        },

        /**
         * Validate reference number field
         */
        validateReferenceNumber: function(e) {
            var $field = $(e.target);
            var value = $field.val().trim();
            var isRequired = $('input[name="b2bsk_reference_required"]').length > 0;
            
            if (isRequired && !value) {
                this.showFieldError($field, b2bsk_enhanced_payment.i18n.reference_required);
                return false;
            } else {
                this.clearFieldError($field);
                return true;
            }
        },

        /**
         * Clear validation error on input
         */
        clearValidationError: function(e) {
            var $field = $(e.target);
            this.clearFieldError($field);
        },

        /**
         * Validate checkout form before submission
         */
        validateCheckoutForm: function(e) {
            var isValid = true;
            
            // Validate reference number if required
            var $referenceField = $('#b2bsk-reference-number');
            if ($referenceField.length) {
                if (!this.validateReferenceNumber({ target: $referenceField[0] })) {
                    isValid = false;
                }
            }
            
            if (!isValid) {
                e.preventDefault();
                $('html, body').animate({
                    scrollTop: $('.b2bsk-b2b-payment-enhancements').offset().top - 50
                }, 500);
            }
            
            return isValid;
        },

        /**
         * Show field validation error
         */
        showFieldError: function($field, message) {
            this.clearFieldError($field);
            
            var $errorElement = $('<div class="b2bsk-field-error" style="color: #d63638; font-size: 12px; margin-top: 4px;">' + 
                                  message + '</div>');
            
            $field.closest('.b2bsk-field-group').append($errorElement);
            $field.addClass('error').css('border-color', '#d63638');
        },

        /**
         * Clear field validation error
         */
        clearFieldError: function($field) {
            $field.removeClass('error').css('border-color', '');
            $field.closest('.b2bsk-field-group').find('.b2bsk-field-error').remove();
        },

        /**
         * Download order summary
         */
        downloadOrderSummary: function(e) {
            e.preventDefault();
            
            var $button = $(e.target);
            var orderId = $button.data('order-id');
            
            if (!orderId) {
                this.showNotice(b2bsk_enhanced_payment.i18n.download_error, 'error');
                return;
            }
            
            this.setButtonLoading($button, b2bsk_enhanced_payment.i18n.downloading);
            
            // Create download URL
            var downloadUrl = b2bsk_enhanced_payment.ajax_url + 
                             '?action=b2bsk_download_payment_summary' +
                             '&order_id=' + orderId +
                             '&order_key=' + (b2bsk_enhanced_payment.order_key || '') +
                             '&security=' + b2bsk_enhanced_payment.nonce;
            
            // Use direct navigation instead of programmatic clicking
            // This is more reliable across browsers for downloads
            window.location.href = downloadUrl;
            
            // Clear loading state after a brief delay
            setTimeout(function() {
                EnhancedPayment.clearButtonLoading($button);
            }, 1500);
        },

        /**
         * Initialize Smart QR Code (Desktop auto-load, Mobile on-demand)
         */
        initSmartQRCode: function() {
            var $qrSmart = $('.b2bsk-qr-smart');
            if (!$qrSmart.length) {
                return; // No QR section on page
            }
            
            // Check if QR functionality is available
            if (!b2bsk_enhanced_payment.qr_enabled || typeof QRCode === 'undefined') {
                // Hide entire QR section if library fails to load
                $qrSmart.hide();
                return;
            }
            
            // Auto-generate desktop QR code
            this.generateDesktopQR();
        },

        /**
         * Generate Desktop QR Code (auto-loads)
         */
        generateDesktopQR: function() {
            var $qrSmart = $('.b2bsk-qr-smart');
            var paymentUrl = $qrSmart.data('payment-url') || b2bsk_enhanced_payment.payment_url;
            
            if (!paymentUrl) {
                console.error('No payment URL available for QR code');
                $qrSmart.hide();
                return;
            }
            
            try {
                // Clear loading message
                $('#b2bsk-qr-code-desktop').empty();
                
                // Generate smaller QR code for desktop float
                var qrcode = new QRCode(document.getElementById('b2bsk-qr-code-desktop'), {
                    text: paymentUrl,
                    width: 120,
                    height: 120,
                    colorDark: '#000000',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.M
                });
                
            } catch (error) {
                console.error('Desktop QR Code generation error:', error);
                // Hide QR section on error instead of showing error message
                $qrSmart.hide();
            }
        },

        /**
         * Toggle Mobile QR Code accordion
         */
        toggleMobileQR: function(e) {
            e.preventDefault();
            
            var $toggle = $('#b2bsk-qr-toggle-mobile');
            var $content = $('#b2bsk-qr-content-mobile');
            var $icon = $toggle.find('.b2bsk-qr-toggle-icon');
            var $qrSmart = $('.b2bsk-qr-smart');
            
            if ($content.is(':visible')) {
                // Collapse
                $content.slideUp(200);
                $icon.text('▼');
                $toggle.removeClass('expanded');
            } else {
                // Expand and generate QR code if not already done
                $content.slideDown(200);
                $icon.text('▲');
                $toggle.addClass('expanded');
                
                // Generate QR code if not already generated
                if (!$content.data('qr-generated')) {
                    this.generateMobileQR();
                    $content.data('qr-generated', true);
                }
            }
        },

        /**
         * Generate Mobile QR Code (on-demand)
         */
        generateMobileQR: function() {
            var $qrSmart = $('.b2bsk-qr-smart');
            var paymentUrl = $qrSmart.data('payment-url') || b2bsk_enhanced_payment.payment_url;
            
            if (!paymentUrl) {
                console.error('No payment URL available for mobile QR code');
                return;
            }
            
            try {
                // Clear loading message
                $('#b2bsk-qr-code-mobile').empty();
                
                // Generate mobile QR code
                var qrcode = new QRCode(document.getElementById('b2bsk-qr-code-mobile'), {
                    text: paymentUrl,
                    width: 150,
                    height: 150,
                    colorDark: '#000000',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.M
                });
                
            } catch (error) {
                console.error('Mobile QR Code generation error:', error);
                // Hide mobile accordion on error
                $('.b2bsk-qr-mobile').hide();
            }
        },

        /**
         * Download invoice from completion page
         */
        downloadInvoice: function(e) {
            e.preventDefault();
            
            var $button = $(e.target);
            var orderId = $button.data('order-id');
            
            if (!orderId) {
                this.showNotice(b2bsk_enhanced_payment.i18n.download_error, 'error');
                return;
            }
            
            this.setButtonLoading($button, b2bsk_enhanced_payment.i18n.downloading);
            
            // For now, redirect to order view page
            // In the future, this could be enhanced with actual PDF generation
            window.location.href = wc_checkout_params.wc_ajax_url.replace('%%endpoint%%', 'get-order-details') + 
                                  '&order_id=' + orderId;
            
            setTimeout(function() {
                EnhancedPayment.clearButtonLoading($button);
            }, 1000);
        },

        /**
         * Set button to loading state
         */
        setButtonLoading: function($button, loadingText) {
            $button.addClass('loading')
                   .prop('disabled', true)
                   .data('original-text', $button.text())
                   .text(loadingText || 'Loading...');
        },

        /**
         * Clear button loading state
         */
        clearButtonLoading: function($button) {
            $button.removeClass('loading')
                   .prop('disabled', false)
                   .text($button.data('original-text') || $button.text());
        },

        /**
         * Show notice message
         */
        showNotice: function(message, type) {
            type = type || 'info';
            
            var $notice = $('<div class="woocommerce-' + type + ' wc-' + type + '">' + message + '</div>');
            
            // Try to add to WooCommerce notices area first
            var $noticeArea = $('.woocommerce-notices-wrapper').first();
            if ($noticeArea.length === 0) {
                $noticeArea = $('.b2bsk-b2b-payment-enhancements').first();
            }
            
            if ($noticeArea.length) {
                $noticeArea.prepend($notice);
                
                // Scroll to notice
                $('html, body').animate({
                    scrollTop: $notice.offset().top - 50
                }, 300);
                
                // Auto-remove after 5 seconds
                setTimeout(function() {
                    $notice.fadeOut(300, function() {
                        $notice.remove();
                    });
                }, 5000);
            } else {
                // Fallback to alert
                alert(message);
            }
        },

        /**
         * Initialize table features for saved payments
         */
        initTableFeatures: function() {
            var $table = $('.b2bsk-saved-payments .shop_table');
            
            if ($table.length) {
                this.addTableResponsiveness($table);
            }
        },

        /**
         * Add responsiveness features to table
         */
        addTableResponsiveness: function($table) {
            // Add data labels for mobile responsive tables
            $table.find('tbody tr').each(function() {
                var $row = $(this);
                var $cells = $row.find('td');
                var $headers = $table.find('thead th');
                
                $cells.each(function(index) {
                    var $cell = $(this);
                    var $header = $headers.eq(index);
                    
                    if ($header.length) {
                        $cell.attr('data-label', $header.text().trim());
                    }
                });
            });
        },

        /**
         * Utility function to get URL parameter
         */
        getUrlParameter: function(name) {
            name = name.replace(/[\[]/, '\\[').replace(/[\]]/, '\\]');
            var regex = new RegExp('[\\?&]' + name + '=([^&#]*)');
            var results = regex.exec(location.search);
            return results === null ? '' : decodeURIComponent(results[1].replace(/\+/g, ' '));
        },

        /**
         * Utility function to format currency
         */
        formatCurrency: function(amount, currency) {
            // Basic formatting - could be enhanced with proper localization
            if (typeof amount === 'string') {
                amount = parseFloat(amount);
            }
            
            if (isNaN(amount)) {
                return '0.00';
            }
            
            return amount.toFixed(2);
        },

        /**
         * Log debug information (only in debug mode)
         */
        log: function(message, data) {
            if (window.console && typeof b2bsk_enhanced_payment !== 'undefined' && 
                b2bsk_enhanced_payment.debug) {
                console.log('[B2BSK Enhanced Payment] ' + message, data || '');
            }
        }
    };

    /**
     * Initialize when document is ready
     */
    $(document).ready(function() {
        // Check if we're on a relevant page
        if (typeof b2bsk_enhanced_payment !== 'undefined') {
            EnhancedPayment.init();
            EnhancedPayment.log('Enhanced Payment initialized');
        }
    });

    /**
     * Also initialize on WooCommerce checkout updates
     */
    $(document.body).on('updated_checkout', function() {
        if (typeof b2bsk_enhanced_payment !== 'undefined') {
            EnhancedPayment.log('Reinitializing after checkout update');
            EnhancedPayment.init();
        }
    });

    /**
     * Handle page visibility changes to refresh data if needed
     */
    if (typeof document.addEventListener !== 'undefined') {
        document.addEventListener('visibilitychange', function() {
            if (!document.hidden && typeof b2bsk_enhanced_payment !== 'undefined') {
                // Page became visible - could refresh saved payments if needed
                EnhancedPayment.log('Page became visible');
            }
        });
    }

    // Expose EnhancedPayment to global scope for debugging
    if (typeof window.b2bsk_enhanced_payment_debug !== 'undefined' && 
        window.b2bsk_enhanced_payment_debug) {
        window.B2BSKEnhancedPayment = EnhancedPayment;
    }

})(jQuery);
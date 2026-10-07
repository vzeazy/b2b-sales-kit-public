/**
 * B2B Sales Kit Purchase Order Gateway JavaScript
 * 
 * Handles Purchase Order payment gateway functionality.
 */

(function($) {
    'use strict';

    // Initialize when document is ready
    $(document).ready(function() {
        initPOGateway();
    });

    /**
     * Initialize P.O. gateway functionality
     */
    function initPOGateway() {
        // File upload validation
        $(document).on('change', 'input[id$="_po_file"]', function() {
            validateFileUpload(this);
        });

        // Form validation on checkout
        $(document.body).on('checkout_error', function() {
            validatePOFields();
        });

        // Real-time P.O. number validation
        $(document).on('blur', 'input[id$="_po_number"]', function() {
            validatePONumber(this);
        });
    }

    /**
     * Validate file upload
     */
    function validateFileUpload(input) {
        var file = input.files[0];
        if (!file) return;

        var maxSize = 5 * 1024 * 1024; // 5MB
        var allowedTypes = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
        var fileExtension = file.name.split('.').pop().toLowerCase();

        // Clear previous errors
        $(input).removeClass('error');
        $(input).siblings('.error-message').remove();

        // Check file size
        if (file.size > maxSize) {
            showFieldError(input, 'File size must be less than 5MB.');
            input.value = '';
            return false;
        }

        // Check file type
        if (allowedTypes.indexOf(fileExtension) === -1) {
            showFieldError(input, 'Invalid file type. Allowed: PDF, DOC, DOCX, JPG, PNG.');
            input.value = '';
            return false;
        }

        // Show success indication
        showFieldSuccess(input, 'File is valid and ready for upload.');
        return true;
    }

    /**
     * Validate P.O. number field
     */
    function validatePONumber(input) {
        var value = $(input).val().trim();
        var isRequired = $(input).prop('required');

        // Clear previous errors
        $(input).removeClass('error');
        $(input).siblings('.error-message').remove();

        if (isRequired && !value) {
            showFieldError(input, 'Purchase Order Number is required.');
            return false;
        }

        if (value && value.length < 3) {
            showFieldError(input, 'Purchase Order Number must be at least 3 characters.');
            return false;
        }

        return true;
    }

    /**
     * Validate all P.O. fields
     */
    function validatePOFields() {
        var isValid = true;
        var selectedPaymentMethod = $('input[name="payment_method"]:checked').val();

        // Only validate if P.O. gateway is selected
        if (!selectedPaymentMethod || selectedPaymentMethod.indexOf('b2b_sales_kit_po_gateway') === -1) {
            return true;
        }

        // Validate P.O. number
        $('input[id$="_po_number"]').each(function() {
            if (!validatePONumber(this)) {
                isValid = false;
            }
        });

        // Validate file upload
        $('input[id$="_po_file"]').each(function() {
            if (this.files && this.files.length > 0) {
                if (!validateFileUpload(this)) {
                    isValid = false;
                }
            }
        });

        return isValid;
    }

    /**
     * Show field error
     */
    function showFieldError(input, message) {
        $(input).addClass('error');
        $(input).after('<span class="error-message" style="color: #e2401c; font-size: 0.875em; display: block; margin-top: 0.25em;">' + message + '</span>');
    }

    /**
     * Show field success
     */
    function showFieldSuccess(input, message) {
        $(input).removeClass('error');
        $(input).after('<span class="success-message" style="color: #46b450; font-size: 0.875em; display: block; margin-top: 0.25em;">' + message + '</span>');
        
        // Remove success message after 3 seconds
        setTimeout(function() {
            $(input).siblings('.success-message').fadeOut(function() {
                $(this).remove();
            });
        }, 3000);
    }

})(jQuery);
/**
 * B2B Sales Kit Tools JavaScript
 * 
 * Handles tools page functionality including price import/export and tab management.
 */

(function ($) {
    'use strict';

    // Initialize when document is ready
    $(document).ready(function () {
        initToolsPage();
        
        // Handle URL hash for direct tab navigation using global tab system
        if (window.location.hash) {
            var targetTab = window.location.hash.substring(1);
            if (window.B2BSKTabs && window.B2BSKTabs.setActiveTab) {
                setTimeout(function() {
                    window.B2BSKTabs.setActiveTab(targetTab);
                }, 200);
            }
        }
    });

    /**
     * Initialize tools page functionality
     */
    function initToolsPage() {
        // Global tab system handles navigation automatically via admin-tabs.js

        // Price list download
        $('#download-price-list').on('click', function () {
            downloadPriceList();
        });


        // Module data export buttons
        $('button[data-export]').on('click', function () {
            var exportType = $(this).data('export');
            var exportSubtype = $(this).data('export-type'); // Phase 1.2: Get export-type from button
            downloadModuleData(exportType, $(this), exportSubtype);
        });

        // Form enhancements
        initFormEnhancements();

        // File upload styling
        initFileUpload();

        // Category selector toggle
        $('#target_products').on('change', function () {
            if ($(this).val() === 'category') {
                $('#category-select').slideDown(300);
            } else {
                $('#category-select').slideUp(300);
            }
        });
    }

    // Tab switching is now handled by the global B2BSKTabs system
    // Listen for tab activation events to trigger any tab-specific initializations
    $(document).on('b2bsk:tab:activated', function(event, data) {
        var targetTab = data.targetId ? data.targetId.replace('#', '') : '';
        
        // Trigger any form initializations for the active tab
        if (targetTab === 'quantity-tools') {
            // Ensure category dropdown toggle works
            setTimeout(function () {
                $('#target_products').trigger('change');
            }, 100);
        } else if (targetTab === 'visibility-tools') {
            // Clear any existing status messages when switching to visibility tab
            $('#visibility-export-status').removeClass('success error loading').empty();
        }
    });

    /**
     * Initialize form enhancements
     */
    function initFormEnhancements() {
        // Add loading states to forms
        $('.bulk-form').on('submit', function () {
            var $form = $(this);
            var $submitBtn = $form.find('input[type="submit"]');
            var originalText = $submitBtn.val();

            $submitBtn.val('Processing...').prop('disabled', true);

            // Re-enable after 3 seconds (fallback)
            setTimeout(function () {
                $submitBtn.val(originalText).prop('disabled', false);
            }, 3000);
        });

        // Enhanced import form
        $('.import-form').on('submit', function () {
            var $form = $(this);
            var $submitBtn = $form.find('input[type="submit"]');
            var originalText = $submitBtn.val();

            $submitBtn.val('Uploading & Processing...').prop('disabled', true);

            // Show progress message
            showStatusMessage('import-status', 'loading', 'Processing your file upload...');
        });
    }

    /**
     * Initialize file upload enhancements
     */
    function initFileUpload() {
        $('.file-input').on('change', function () {
            var $input = $(this);
            var $label = $input.siblings('.file-label');
            var $description = $input.siblings('.file-description');
            var fileName = this.files[0] ? this.files[0].name : '';

            if (fileName) {
                $description.html('Selected: <strong>' + fileName + '</strong>');
                $label.addClass('file-selected');
            } else {
                $description.text('Choose a CSV file with pricing data to import.');
                $label.removeClass('file-selected');
            }
        });

        // Drag and drop enhancement
        $('.file-upload-section').on('dragover', function (e) {
            e.preventDefault();
            $(this).addClass('drag-over');
        }).on('dragleave', function (e) {
            e.preventDefault();
            $(this).removeClass('drag-over');
        }).on('drop', function (e) {
            e.preventDefault();
            $(this).removeClass('drag-over');

            var files = e.originalEvent.dataTransfer.files;
            if (files.length > 0) {
                $(this).find('.file-input')[0].files = files;
                $(this).find('.file-input').trigger('change');
            }
        });
    }

    /**
     * Download price list via AJAX
     */
    function downloadPriceList() {
        var $button = $('#download-price-list');
        var $status = $('#download-status');
        var originalText = $button.html();

        // Update button state with loading
        $button.prop('disabled', true).html('<span class="dashicons dashicons-update"></span> Downloading...');
        showStatusMessage('download-status', 'loading', 'Generating price list CSV file...');

        // Prepare form data
        var formData = new FormData();
        formData.append('action', 'b2b_sales_kit_download_price_list');
        formData.append('nonce', b2bsk_tools.nonce);

        // Use XMLHttpRequest for file download
        var xhr = new XMLHttpRequest();
        xhr.open('POST', b2bsk_tools.ajax_url, true);
        xhr.responseType = 'blob';

        xhr.onload = function () {
            if (xhr.status === 200) {
                // Create download link
                var blob = new Blob([xhr.response], { type: 'text/csv' });
                var url = window.URL.createObjectURL(blob);
                var a = document.createElement('a');
                a.href = url;
                a.download = 'b2bsk-price-list-' + getCurrentDate() + '.csv';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                window.URL.revokeObjectURL(url);

                // Update status
                showStatusMessage('download-status', 'success', 'Price list downloaded successfully!');
            } else {
                showStatusMessage('download-status', 'error', 'Download failed. Please try again.');
            }

            // Reset button
            $button.prop('disabled', false).html(originalText);
        };

        xhr.onerror = function () {
            showStatusMessage('download-status', 'error', 'Download failed. Please try again.');
            $button.prop('disabled', false).html(originalText);
        };

        xhr.send(formData);
    }


    /**
     * Download module data exports
     */
    function downloadModuleData(exportType, $button, exportSubtype) {
        var originalText = $button.html();
        var statusId = exportType + '-export-status';
        var actionMap = {
            'groups': 'b2b_sales_kit_export_groups',
            'pricing_rules': 'b2b_sales_kit_export_pricing_rules',
            'visibility_rules': 'b2b_sales_kit_export_visibility_rules',
            'offers': 'b2b_sales_kit_export_offers',
            'quantity_rules': 'b2b_sales_kit_export_quantity_rules',
            'quantity_template': 'b2b_sales_kit_export_quantity_template'
        };

        var fileNameMap = {
            'groups': 'groups-data',
            'pricing_rules': 'pricing-rules',
            'visibility_rules': 'visibility-rules',
            'offers': 'offers-data',
            'quantity_rules': 'quantity-rules',
            'quantity_template': 'quantity-template'
        };

        var action = actionMap[exportType];
        if (!action) {
            return;
        }

        // Update button state
        $button.prop('disabled', true).html('<span class="dashicons dashicons-update"></span> Exporting...');

        // Create or show status message area
        var $statusContainer = $('#' + statusId);
        if ($statusContainer.length === 0) {
            $statusContainer = $('<div id="' + statusId + '" class="export-status"></div>');
            $button.closest('.export-actions').after($statusContainer);
        }

        showStatusMessage(statusId, 'loading', 'Generating ' + exportType.replace('_', ' ') + ' export file...');

        // Prepare form data
        var formData = new FormData();
        formData.append('action', action);
        formData.append('nonce', b2bsk_tools.nonce);
        
        // Phase 1.2: Add export_type parameter for visibility exports
        if (exportSubtype) {
            formData.append('export_type', exportSubtype);
        }

        // Use XMLHttpRequest for file download
        var xhr = new XMLHttpRequest();
        xhr.open('POST', b2bsk_tools.ajax_url, true);
        xhr.responseType = 'blob';

        xhr.onload = function () {
            if (xhr.status === 200) {
                // Check if response is actually a file or an error
                var contentType = xhr.getResponseHeader('Content-Type');
                if (contentType && contentType.includes('application/json')) {
                    // Handle JSON error response
                    var reader = new FileReader();
                    reader.onload = function () {
                        try {
                            var response = JSON.parse(reader.result);
                            showStatusMessage(statusId, 'error', response.data || 'Export failed. Please try again.');
                        } catch (e) {
                            showStatusMessage(statusId, 'error', 'Export failed. Please try again.');
                        }
                    };
                    reader.readAsText(xhr.response);
                } else {
                    // Create download link
                    var blob = new Blob([xhr.response], { type: 'text/csv' });
                    var url = window.URL.createObjectURL(blob);
                    var a = document.createElement('a');
                    a.href = url;
                    a.download = 'b2bsk-' + fileNameMap[exportType] + '-' + getCurrentDate() + '.csv';
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    window.URL.revokeObjectURL(url);

                    // Update status
                    showStatusMessage(statusId, 'success', exportType.replace('_', ' ').replace(/\b\w/g, l => l.toUpperCase()) + ' exported successfully!');
                }
            } else {
                showStatusMessage(statusId, 'error', 'Export failed. Please try again.');
            }

            // Reset button
            $button.prop('disabled', false).html(originalText);
        };

        xhr.onerror = function () {
            showStatusMessage(statusId, 'error', 'Export failed. Please try again.');
            $button.prop('disabled', false).html(originalText);
        };

        xhr.send(formData);
    }

    /**
     * Show status message with different types
     */
    function showStatusMessage(containerId, type, message) {
        var $container = $('#' + containerId);
        var iconClass = '';

        switch (type) {
            case 'success':
                iconClass = 'dashicons-yes-alt';
                break;
            case 'error':
                iconClass = 'dashicons-dismiss';
                break;
            case 'loading':
                iconClass = 'dashicons-update';
                break;
        }

        $container.removeClass('success error loading')
            .addClass(type)
            .html('<span class="dashicons ' + iconClass + '"></span> ' + message)
            .fadeIn(300);
    }

    /**
     * Get current date in YYYY-MM-DD format
     */
    function getCurrentDate() {
        var today = new Date();
        var dd = String(today.getDate()).padStart(2, '0');
        var mm = String(today.getMonth() + 1).padStart(2, '0');
        var yyyy = today.getFullYear();

        return yyyy + '-' + mm + '-' + dd;
    }

})(jQuery);
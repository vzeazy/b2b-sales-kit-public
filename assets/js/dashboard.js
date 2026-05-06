/**
 * B2B Sales Kit Dashboard JavaScript
 * 
 * Handles dashboard functionality including charts and data refresh.
 */

(function($) {
    'use strict';

    // Initialize when document is ready
    $(document).ready(function() {
        initDashboard();
    });

    /**
     * Initialize dashboard functionality
     */
    function initDashboard() {
        initCharts();
        bindEvents();
        fixNoticesPosition();
    }

    /**
     * Initialize dashboard charts
     */
    function initCharts() {
        if (typeof Chart === 'undefined' || !b2bsk_dashboard.data) {
            return;
        }

        // Sales chart
        var salesCtx = document.getElementById('sales-chart');
        if (salesCtx && b2bsk_dashboard.data.sales_chart) {
            new Chart(salesCtx, {
                type: 'line',
                data: {
                    labels: b2bsk_dashboard.data.sales_chart.labels,
                    datasets: [{
                        label: 'B2B Sales',
                        data: b2bsk_dashboard.data.sales_chart.values,
                        borderColor: '#0073aa',
                        backgroundColor: 'rgba(0, 115, 170, 0.1)',
                        borderWidth: 2,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '$' + value.toFixed(2);
                                }
                            }
                        }
                    },
                    plugins: {
                        legend: {
                            display: false
                        }
                    }
                }
            });
        }

        // Comparison chart
        var comparisonCtx = document.getElementById('comparison-chart');
        if (comparisonCtx && b2bsk_dashboard.data.comparison_chart) {
            new Chart(comparisonCtx, {
                type: 'doughnut',
                data: {
                    labels: b2bsk_dashboard.data.comparison_chart.labels,
                    datasets: [{
                        data: b2bsk_dashboard.data.comparison_chart.values,
                        backgroundColor: ['#0073aa', '#00a32a'],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
        }
    }

    /**
     * Bind dashboard events
     */
    function bindEvents() {
        // Refresh dashboard data
        $('#refresh-dashboard').on('click', function() {
            refreshDashboard();
        });

        // Export report
        $('#export-report').on('click', function() {
            exportReport();
        });

        // Create New dropdown toggle
        $('#create-new-btn').on('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            toggleCreateNewDropdown();
        });

        // Close dropdown when clicking outside
        $(document).on('click', function(e) {
            if (!$(e.target).closest('.create-new-dropdown').length) {
                closeCreateNewDropdown();
            }
        });

        // Prevent dropdown from closing when clicking inside
        $('.create-new-dropdown .dropdown-content').on('click', function(e) {
            e.stopPropagation();
        });

        // Enhanced refresh with date range support
        $('#refresh-dashboard').data('original-handler', true);
    }

    /**
     * Toggle Create New dropdown
     */
    function toggleCreateNewDropdown() {
        $('.create-new-dropdown').toggleClass('active');
    }

    /**
     * Close Create New dropdown
     */
    function closeCreateNewDropdown() {
        $('.create-new-dropdown').removeClass('active');
    }

    /**
     * Refresh dashboard data
     */
    function refreshDashboard() {
        var $button = $('#refresh-dashboard');
        var $icon = $button.find('.dashicons');
        var originalText = $button.html();
        
        $button.prop('disabled', true);
        $icon.addClass('b2bsk-loading');

        // Get current date range values
        var dateFrom = $('#date_from').val();
        var dateTo = $('#date_to').val();

        $.ajax({
            url: b2bsk_dashboard.ajax_url,
            type: 'POST',
            data: {
                action: 'b2b_sales_kit_refresh_dashboard',
                nonce: b2bsk_dashboard.nonce,
                date_from: dateFrom,
                date_to: dateTo
            },
            success: function(response) {
                if (response.success) {
                    // Update dashboard data
                    b2bsk_dashboard.data = response.data;
                    
                    // Show success message
                    showSuccess('Dashboard data refreshed successfully!');
                    
                    // Reload the page to show updated data
                    setTimeout(function() {
                        location.reload();
                    }, 1000);
                } else {
                    showError(b2bsk_dashboard.strings.error);
                }
            },
            error: function() {
                showError(b2bsk_dashboard.strings.error);
            },
            complete: function() {
                $button.prop('disabled', false).html(originalText);
                $icon.removeClass('b2bsk-loading');
            }
        });
    }

    /**
     * Export report
     */
    function exportReport() {
        var $button = $('#export-report');
        var originalText = $button.text();
        
        $button.prop('disabled', true).text(b2bsk_dashboard.strings.exporting);

        // Get filter values
        var filters = {
            action: 'b2b_sales_kit_export_report',
            nonce: b2bsk_dashboard.nonce,
            date_from: $('#date_from').val(),
            date_to: $('#date_to').val(),
            group_id: $('#group_id').val(),
            report_type: $('#report_type').val()
        };

        // Create a form and submit it for file download
        var form = $('<form>', {
            method: 'POST',
            action: b2bsk_dashboard.ajax_url,
            target: '_blank'
        });

        $.each(filters, function(key, value) {
            form.append($('<input>', {
                type: 'hidden',
                name: key,
                value: value
            }));
        });

        $('body').append(form);
        form.submit();
        form.remove();

        // Reset button after a delay
        setTimeout(function() {
            $button.prop('disabled', false).text(originalText);
        }, 2000);
    }

    /**
     * Show error message
     */
    function showError(message) {
        showNotice(message, 'error');
    }

    /**
     * Show success message
     */
    function showSuccess(message) {
        showNotice(message, 'success');
    }

    /**
     * Show notice message
     */
    function showNotice(message, type) {
        var $notice = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + message + '</p></div>');
        $('.wrap h1').after($notice);
        
        // Auto-dismiss after 5 seconds
        setTimeout(function() {
            $notice.fadeOut();
        }, 5000);
    }

    /**
     * Fix notices position - move them outside dashboard header
     */
    function fixNoticesPosition() {
        const $header = $('.b2bsk-admin-dashboard .dashboard-header');
        const $notices = $header.find('.notice');
        
        if ($notices.length > 0) {
            // Move notices after the header
            $notices.each(function(index) {
                $(this).insertAfter($header);
                // Add some spacing between multiple notices
                if (index > 0) {
                    $(this).css('margin-top', '10px');
                }
            });
            
            // Adjust header margin to account for moved notices
            $header.css('margin-bottom', '25px');
        }
    }

})(jQuery);
/**
 * Admin Quick Switch JavaScript
 * 
 * Handles customer search modal and quick switching functionality
 */

(function($) {
    'use strict';

    // Global variables
    let searchTimeout;
    let currentResults = [];
    let selectedIndex = -1;
    let searchModal = null;

    // Initialize when document is ready
    $(document).ready(function() {
        initQuickSwitch();
    });

    /**
     * Initialize the quick switch functionality
     */
    function initQuickSwitch() {
        // Create search modal
        createSearchModal();

        // Handle search trigger click
        $(document).on('click', '#wp-admin-bar-b2bsk-switch-search', function(e) {
            e.preventDefault();
            openSearchModal();
        });

        // Handle recent customer clicks
        $(document).on('click', '.b2bsk-recent-customer-item > a', function(e) {
            const customerName = $(this).text().trim();
            const confirmMessage = b2bsk_quick_switch.i18n.switch_confirm.replace('{name}', customerName);
            
            return confirm(confirmMessage);
        });

        // Keyboard shortcuts
        $(document).on('keydown', function(e) {
            // Ctrl+Shift+S to open search
            if (e.ctrlKey && e.shiftKey && e.keyCode === 83) {
                e.preventDefault();
                openSearchModal();
            }
        });
    }

    /**
     * Create the search modal
     */
    function createSearchModal() {
        const modalHtml = `
            <div class="b2bsk-search-modal">
                <div class="b2bsk-search-modal-content">
                    <span class="b2bsk-search-modal-close">&times;</span>
                    <h3>${b2bsk_quick_switch.i18n.search_placeholder || 'Search Customers'}</h3>
                    <input type="text" id="b2bsk-modal-search-input" placeholder="${b2bsk_quick_switch.i18n.search_placeholder}" autofocus>
                    <div class="b2bsk-search-results"></div>
                </div>
            </div>
        `;

        $('body').append(modalHtml);
        searchModal = $('.b2bsk-search-modal');

        // Close modal handlers
        $('.b2bsk-search-modal-close').on('click', closeSearchModal);
        searchModal.on('click', function(e) {
            if ($(e.target).hasClass('b2bsk-search-modal')) {
                closeSearchModal();
            }
        });

        // ESC key to close
        $(document).on('keydown', function(e) {
            if (e.keyCode === 27 && searchModal.hasClass('active')) {
                closeSearchModal();
            }
        });

        // Search input handler
        $('#b2bsk-modal-search-input').on('input', function() {
            const searchTerm = $(this).val().trim();
            
            clearTimeout(searchTimeout);
            
            if (searchTerm.length < 2) {
                $('.b2bsk-search-results').html('');
                return;
            }

            searchTimeout = setTimeout(function() {
                performCustomerSearch(searchTerm);
            }, 300);
        });

        // Handle result clicks
        $(document).on('click', '.b2bsk-customer-item', handleCustomerSelect);
    }

    /**
     * Open the search modal
     */
    function openSearchModal() {
        searchModal.addClass('active');
        $('#b2bsk-modal-search-input').val('').focus();
        $('.b2bsk-search-results').html('');
    }

    /**
     * Close the search modal
     */
    function closeSearchModal() {
        searchModal.removeClass('active');
        $('#b2bsk-modal-search-input').val('');
        $('.b2bsk-search-results').html('');
    }

    /**
     * Perform customer search via AJAX
     */
    function performCustomerSearch(searchTerm) {
        showLoading();

        $.ajax({
            url: b2bsk_quick_switch.ajax_url,
            type: 'POST',
            data: {
                action: 'b2bsk_search_customers_quick',
                search: searchTerm,
                security: b2bsk_quick_switch.search_nonce
            },
            success: function(response) {
                if (response.success) {
                    displaySearchResults(response.data.customers);
                } else {
                    showError(response.data || b2bsk_quick_switch.i18n.search_error);
                }
            },
            error: function(xhr, status, error) {
                console.error('B2BSK Quick Switch Search Error:', error);
                showError(b2bsk_quick_switch.i18n.search_error);
            }
        });
    }

    /**
     * Display search results
     */
    function displaySearchResults(customers) {
        currentResults = customers;
        selectedIndex = -1;

        let resultsHtml = '';
        
        if (customers.length === 0) {
            resultsHtml = '<div class="b2bsk-no-results">' + b2bsk_quick_switch.i18n.no_results + '</div>';
        } else {
            customers.forEach(function(customer, index) {
                const b2bBadge = customer.is_b2b ? '<span class="b2bsk-b2b-badge">B2B</span>' : '';
                const groupInfo = customer.group && customer.group !== 'No Group' ? 
                    '<span class="b2bsk-group-badge">' + customer.group + '</span>' : '';
                
                resultsHtml += `
                    <div class="b2bsk-customer-item" data-index="${index}" data-customer-id="${customer.id}">
                        <span class="b2bsk-customer-name">${customer.name}${b2bBadge}${groupInfo}</span>
                        <span class="b2bsk-customer-details">${customer.email}</span>
                    </div>
                `;
            });
        }

        $('.b2bsk-search-results').html(resultsHtml);
    }

    /**
     * Show loading state
     */
    function showLoading() {
        const loadingHtml = '<div class="b2bsk-no-results">' + b2bsk_quick_switch.i18n.searching + '</div>';
        $('.b2bsk-search-results').html(loadingHtml);
    }

    /**
     * Show error message
     */
    function showError(message) {
        const errorHtml = '<div class="b2bsk-no-results" style="color: #d63638;">' + message + '</div>';
        $('.b2bsk-search-results').html(errorHtml);
    }

    /**
     * Handle customer selection from search results
     */
    function handleCustomerSelect(e) {
        e.preventDefault();
        
        const customerIndex = $(this).data('index');
        const customer = currentResults[customerIndex];
        
        if (!customer) {
            return;
        }

        const confirmMessage = b2bsk_quick_switch.i18n.switch_confirm.replace('{name}', customer.name);
        
        if (confirm(confirmMessage)) {
            // Close modal first
            closeSearchModal();
            
            // Show loading state
            $('body').append('<div class="b2bsk-switching-overlay" style="position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:999999;display:flex;align-items:center;justify-content:center;color:#fff;font-size:18px;">' + b2bsk_quick_switch.i18n.switching + '</div>');
            
            // Use AJAX to get the secure switch URL (fixes race condition)
            $.ajax({
                url: b2bsk_quick_switch.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_quick_switch_customer',
                    customer_id: customer.id,
                    _wpnonce: customer.nonce
                },
                success: function(response) {
                    if (response.success && response.data.switch_url) {
                        // Redirect to the secure switch URL
                        window.location.href = response.data.switch_url;
                    } else {
                        $('.b2bsk-switching-overlay').remove();
                        alert(response.data || 'Switch failed. Please try again.');
                    }
                },
                error: function(xhr, status, error) {
                    $('.b2bsk-switching-overlay').remove();
                    console.error('B2BSK Switch Error:', error);
                    alert(b2bsk_quick_switch.i18n.switch_error || 'Switch failed. Please try again.');
                }
            });
        }
    }

    // Expose functions for external use
    window.B2BSKQuickSwitch = {
        openSearch: openSearchModal,
        closeSearch: closeSearchModal
    };

})(jQuery);
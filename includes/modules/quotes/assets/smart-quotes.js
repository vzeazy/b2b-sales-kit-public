/**
 * B2B Sales Kit Smart Quote Page - Frontend JavaScript
 * 
 * Handles smart quote page functionality including form submission,
 * product search, and context-aware interactions.
 */
jQuery(document).ready(function($) {
    'use strict';
    
    const SmartQuoteSystem = {
        /**
         * Initialize the smart quote system
         */
        init: function() {
            this.bindEvents();
            this.initProductSearch();
            this.setupFormValidation();
            this.initAddressFields();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Handle smart quote form submission
            $(document).on('submit', '#b2bsk-smart-quote-form', this.handleFormSubmission.bind(this));
            
            // Handle product search
            $(document).on('click', '#search-products', this.performProductSearch.bind(this));
            $(document).on('keypress', '#product-search', this.handleSearchKeypress.bind(this));
            
            // Handle product selection
            $(document).on('click', '.product-select-btn', this.selectProduct.bind(this));
            $(document).on('click', '.remove-selected-product', this.removeSelectedProduct.bind(this));
        },

        /**
         * Setup form validation
         */
        setupFormValidation: function() {
            const $form = $('#b2bsk-smart-quote-form');
            
            // Real-time validation
            $form.find('input[required], textarea[required]').on('blur', function() {
                SmartQuoteSystem.validateField($(this));
            });
        },

        /**
         * Validate individual form field
         */
        validateField: function($field) {
            const value = $field.val().trim();
            const fieldName = $field.attr('name');
            
            // Remove previous error styling
            $field.removeClass('error');
            $field.siblings('.field-error').remove();
            
            // Check if required field is empty
            if ($field.prop('required') && !value) {
                this.showFieldError($field, b2bsk_smart_quotes.strings.required_field);
                return false;
            }
            
            // Email validation
            if (fieldName === 'email' && value) {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(value)) {
                    this.showFieldError($field, 'Please enter a valid email address.');
                    return false;
                }
            }
            
            return true;
        },

        /**
         * Show field error
         */
        showFieldError: function($field, message) {
            $field.addClass('error');
            $field.after('<span class="field-error" style="color: #d63638; font-size: 0.9em; display: block; margin-top: 5px;">' + message + '</span>');
        },

        /**
         * Handle smart quote form submission
         */
        handleFormSubmission: function(e) {
            e.preventDefault();
            
            const $form = $(e.currentTarget);
            const $submitButton = $form.find('button[type="submit"]');
            const $responseDiv = $form.find('.b2bsk-quote-response');
            
            // Validate all required fields
            let isValid = true;
            $form.find('input[required], textarea[required]').each(function() {
                if (!SmartQuoteSystem.validateField($(this))) {
                    isValid = false;
                }
            });
            
            if (!isValid) {
                this.showMessage($responseDiv, 'Please correct the errors above.', 'error');
                return;
            }
            
            this.setLoadingState($submitButton, true);
            this.clearMessages($responseDiv);
            
            // Prepare form data
            const formData = new FormData(e.currentTarget);
            
            // Add selected products if any
            const selectedProducts = this.getSelectedProducts();
            if (selectedProducts.length > 0) {
                formData.append('selected_products', JSON.stringify(selectedProducts));
            }
            
            // Submit via AJAX
            $.ajax({
                url: b2bsk_smart_quotes.ajax_url,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: (response) => {
                    if (response.success) {
                        this.showMessage($responseDiv, response.data.message || b2bsk_smart_quotes.strings.success, 'success');
                        $form[0].reset();
                        
                        // Redirect after delay if specified
                        if (response.data.redirect_url) {
                            setTimeout(() => {
                                window.location.href = response.data.redirect_url;
                            }, 2000);
                        }
                    } else {
                        this.showMessage($responseDiv, response.data || b2bsk_smart_quotes.strings.error, 'error');
                    }
                },
                error: () => {
                    this.showMessage($responseDiv, b2bsk_smart_quotes.strings.error, 'error');
                },
                complete: () => {
                    this.setLoadingState($submitButton, false);
                }
            });
        },

        /**
         * Initialize product search functionality
         */
        initProductSearch: function() {
            // Only initialize if product search exists on page
            if (!$('#product-search').length) {
                return;
            }
            
            // Add search suggestions container
            $('#product-search').after('<div id="search-suggestions" class="search-suggestions" style="display: none;"></div>');
        },

        /**
         * Handle search keypress (Enter key)
         */
        handleSearchKeypress: function(e) {
            if (e.which === 13) { // Enter key
                e.preventDefault();
                this.performProductSearch();
            }
        },

        /**
         * Perform product search
         */
        performProductSearch: function() {
            const searchTerm = $('#product-search').val().trim();
            if (!searchTerm) {
                return;
            }
            
            const $searchBtn = $('#search-products');
            const $suggestions = $('#search-suggestions');
            
            this.setLoadingState($searchBtn, true);
            
            $.ajax({
                url: b2bsk_smart_quotes.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_quotes_search_products',
                    search_term: searchTerm,
                    nonce: b2bsk_smart_quotes.nonce
                },
                success: (response) => {
                    if (response.success && response.data.products) {
                        this.displaySearchResults(response.data.products);
                    } else {
                        $suggestions.html('<p>No products found.</p>').show();
                    }
                },
                error: () => {
                    $suggestions.html('<p>Search failed. Please try again.</p>').show();
                },
                complete: () => {
                    this.setLoadingState($searchBtn, false);
                }
            });
        },

        /**
         * Display search results
         */
        displaySearchResults: function(products) {
            const $suggestions = $('#search-suggestions');
            let html = '<div class="search-results"><h4>Search Results:</h4>';
            
            products.forEach(product => {
                html += `
                    <div class="search-result-item" data-product-id="${product.id}">
                        <div class="product-info">
                            <strong>${product.name}</strong>
                            ${product.price ? '<span class="price">' + product.price + '</span>' : ''}
                        </div>
                        <button type="button" class="button product-select-btn" data-product-id="${product.id}" data-product-name="${product.name}" data-product-price="${product.price || 0}">
                            Select
                        </button>
                    </div>
                `;
            });
            
            html += '</div>';
            $suggestions.html(html).show();
        },

        /**
         * Select a product from search results
         */
        selectProduct: function(e) {
            const $btn = $(e.currentTarget);
            const productData = {
                id: $btn.data('product-id'),
                name: $btn.data('product-name'),
                price: $btn.data('product-price'),
                quantity: 1
            };
            
            this.addSelectedProduct(productData);
            $('#search-suggestions').hide();
            $('#product-search').val('');
        },

        /**
         * Add product to selected products
         */
        addSelectedProduct: function(product) {
            const $selectedSection = $('#selected-products');
            const $productsList = $('.selected-products-list');
            
            // Check if product already selected
            if ($productsList.find(`[data-product-id="${product.id}"]`).length > 0) {
                return;
            }
            
            const productHtml = `
                <div class="selected-product" data-product-id="${product.id}">
                    <div class="product-details">
                        <strong>${product.name}</strong>
                        ${product.price > 0 ? '<span class="price">' + product.price + '</span>' : ''}
                        <label>Quantity: <input type="number" class="product-quantity" value="${product.quantity}" min="1"></label>
                    </div>
                    <button type="button" class="remove-selected-product" data-product-id="${product.id}">Remove</button>
                </div>
            `;
            
            $productsList.append(productHtml);
            $selectedSection.show();
        },

        /**
         * Remove selected product
         */
        removeSelectedProduct: function(e) {
            const $btn = $(e.currentTarget);
            const productId = $btn.data('product-id');
            
            $(`[data-product-id="${productId}"]`).remove();
            
            // Hide section if no products selected
            if ($('.selected-products-list .selected-product').length === 0) {
                $('#selected-products').hide();
            }
        },

        /**
         * Get currently selected products
         */
        getSelectedProducts: function() {
            const products = [];
            
            $('.selected-product').each(function() {
                const $product = $(this);
                products.push({
                    id: $product.data('product-id'),
                    quantity: parseInt($product.find('.product-quantity').val()) || 1
                });
            });
            
            return products;
        },

        /**
         * Set loading state for button
         */
        setLoadingState: function($button, loading) {
            if (loading) {
                $button.prop('disabled', true)
                       .addClass('loading')
                       .data('original-text', $button.text())
                       .text(b2bsk_smart_quotes.strings.loading);
            } else {
                $button.prop('disabled', false)
                       .removeClass('loading')
                       .text($button.data('original-text') || $button.text());
            }
        },

        /**
         * Show message in response div
         */
        showMessage: function($responseDiv, message, type) {
            const cssClass = type === 'success' ? 'success' : 'error';
            $responseDiv.html(`<div class="quote-response-message ${cssClass}">${message}</div>`)
                       .show();
        },

        /**
         * Clear messages
         */
        clearMessages: function($responseDiv) {
            $responseDiv.empty().hide();
        },

        /**
         * Initialize address fields with country-state relationships
         */
        initAddressFields: function() {
            // Only initialize if WooCommerce data is available
            if (!window.b2bsk_smart_quotes || !window.b2bsk_smart_quotes.countries) {
                return;
            }

            const countries = window.b2bsk_smart_quotes.countries;
            const states = window.b2bsk_smart_quotes.states;
            const locale = window.b2bsk_smart_quotes.locale;

            // Initialize country-state pairs
            this.initCountryStateFields('billing', countries, states, locale);
            this.initCountryStateFields('shipping', countries, states, locale);
        },

        /**
         * Initialize country-state fields for a specific address type
         */
        initCountryStateFields: function(addressType, countries, states, locale) {
            const $countryField = $(`select[name="address_${addressType}_country"]`);
            
            if (!$countryField.length) {
                return;
            }

            // Handle country change (including Select2 events)
            $countryField.on('change', function() {
                const selectedCountry = $(this).val();
                SmartQuoteSystem.updateStateFieldForAddress(addressType, selectedCountry, states, locale);
            });

            // Handle Select2 change events
            $countryField.on('select2:select', function() {
                const selectedCountry = $(this).val();
                SmartQuoteSystem.updateStateFieldForAddress(addressType, selectedCountry, states, locale);
            });

            // Initialize state field based on current country selection
            const currentCountry = $countryField.val();
            if (currentCountry) {
                this.updateStateFieldForAddress(addressType, currentCountry, states, locale);
            }
        },

        /**
         * Update state field for a specific address type based on selected country
         */
        updateStateFieldForAddress: function(addressType, countryCode, states, locale) {
            const stateFieldName = `address_${addressType}_state`;
            const $stateField = $(`select[name="${stateFieldName}"], input[name="${stateFieldName}"]`);
            const $stateContainer = $stateField.closest('.form-row, .woocommerce-form-row, p');
            
            if (!$stateContainer.length) {
                return;
            }

            // Remove Select2 if it exists
            if ($stateField.hasClass('select2-hidden-accessible')) {
                $stateField.select2('destroy');
            }

            // Remove any additional state fields that might have been created
            $stateContainer.find(`select[name="${addressType}_state"], input[name="${addressType}_state"]`).remove();

            const fieldId = `address_${addressType}_state`;
            const fieldClass = 'input-text';

            if (!countryCode || !states[countryCode]) {
                // No states for this country - convert to text input
                const $newInput = $(`<input type="text" name="${stateFieldName}" id="${fieldId}" class="${fieldClass}" placeholder="State / County" />`);
                $stateField.replaceWith($newInput);
                return;
            }

            const countryStates = states[countryCode];
            const countryLocale = locale[countryCode] || {};
            const stateLabel = countryLocale.state?.label || 'State';

            // Create select dropdown with proper WooCommerce structure
            let selectHtml = `<select name="${stateFieldName}" id="${fieldId}" class="${fieldClass}">`;
            selectHtml += `<option value="">Select ${stateLabel}</option>`;

            for (const stateCode in countryStates) {
                selectHtml += `<option value="${stateCode}">${countryStates[stateCode]}</option>`;
            }

            selectHtml += '</select>';

            const $newSelect = $(selectHtml);
            $stateField.replaceWith($newSelect);

            // Reinitialize Select2 if it was being used
            if (typeof $.fn.select2 !== 'undefined') {
                $newSelect.select2({
                    placeholder: `Select ${stateLabel}`,
                    allowClear: false,
                    width: '100%'
                });
            }
        },

    };

    // Initialize the smart quote system
    SmartQuoteSystem.init();
    
    // Add CSS classes to body for styling context
    if ($('.b2bsk-smart-quote-page').length) {
        const context = $('.b2bsk-smart-quote-page').attr('class').match(/context-(\w+)/);
        if (context && context[1]) {
            $('body').addClass('b2bsk-quote-context-' + context[1]);
        }
    }
});
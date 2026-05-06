/**
 * B2B Sales Kit Dynamic Rules Enhanced Admin JavaScript
 * WordPress-native card-based rule type selector with enhanced UX
 */
(function($) {
    'use strict';


    // Enhanced Rule Editor Object - WordPress-style pattern
    const B2BSKRuleEditorEnhanced = {
        
        // Cache DOM elements
        $ruleTypeGrid: null,
        $ruleTypeWrapper: null,
        $selectedRuleType: null,
        $originalDropdown: null,
        $ruleValueRow: null,
        $ruleValueLabel: null,
        $ruleValueDescription: null,
        $discountNameRow: null,
        $discountSaleRow: null,
        
        // Rule type data for dynamic updates with enhanced guidance
        ruleTypeData: {
            'discount_percentage': {
                label: 'Discount Percentage',
                description: 'Enter the discount percentage (e.g., 10 for 10% off).',
                detailedHelp: 'Percentage discounts are applied to the product price before tax. For example, a 15% discount on a $100 product results in $85. Common B2B percentages: 5-10% (small volume), 15-25% (medium volume), 30%+ (high volume).',
                examples: ['5% for orders over $500', '15% for preferred customers', '25% for bulk orders (50+ items)'],
                icon: 'chart-pie',
                validation: 'percentage',
                placeholder: '10'
            },
            'discount_amount': {
                label: 'Discount Amount',
                description: 'Enter the discount amount in the store currency.',
                detailedHelp: 'Fixed amount discounts subtract a specific dollar value from each qualifying product. This is useful for promotional pricing or clearing inventory. The discount applies per item, not per order.',
                examples: ['$5 off clearance items', '$20 off premium products', '$2.50 off when buying 6+'],
                icon: 'money-alt',
                validation: 'currency',
                placeholder: '5.00'
            },
            'cart_discount_percentage': {
                label: 'Cart Discount Percentage',
                description: 'Enter the cart-wide discount percentage (e.g., 10 for 10% off entire cart).',
                detailedHelp: 'Cart discounts apply to the entire cart total, including all qualifying products. This is ideal for encouraging larger orders or rewarding customer loyalty. The discount is calculated on the cart subtotal before taxes and shipping.',
                examples: ['10% off orders over $500', '5% off for returning customers', '15% off first B2B order'],
                icon: 'cart',
                validation: 'percentage',
                placeholder: '10'
            },
            'cart_discount_amount': {
                label: 'Cart Discount Amount',
                description: 'Enter the fixed discount amount to apply to the entire cart.',
                detailedHelp: 'Fixed cart discounts subtract a specific amount from the cart total, regardless of the number of items. Perfect for promotional codes, loyalty rewards, or milestone incentives.',
                examples: ['$50 off orders over $1000', '$25 off for VIP customers', '$100 off bulk orders'],
                icon: 'money-alt',
                validation: 'currency',
                placeholder: '25.00'
            },
            'fixed_price': {
                label: 'Fixed Price',
                description: 'Enter the fixed price that will replace the original product price.',
                detailedHelp: 'Fixed pricing sets a specific price for products, overriding the original price completely. Commonly used for wholesale pricing, contract pricing, or special customer rates.',
                examples: ['$19.99 wholesale price', '$45.00 for VIP customers', '$12.50 bulk rate'],
                icon: 'admin-settings',
                validation: 'currency',
                placeholder: '19.99'
            },
            'meta_or_discount': {
                label: 'Fallback Discount Percentage',
                description: 'Use configured product meta price when present; otherwise apply this fallback discount percentage.',
                detailedHelp: 'This rule checks meta-based prices first. You configure where to read prices in the Meta Source fields below. If no valid meta price is found, this percentage discount is applied to the current product price.',
                examples: ['Read ERP price from JSON, else 10% off', 'Use _dealer_{group_id} key, else 5% off'],
                icon: 'database',
                validation: 'percentage',
                placeholder: '10'
            },
            'raise_price': {
                label: 'Price Increase Percentage',
                description: 'Enter the percentage to increase the price (e.g., 5 for 5% markup).',
                detailedHelp: 'Price increases add a percentage markup to the original price. Useful for premium service tiers, rush orders, or small quantity surcharges.',
                examples: ['5% markup for small orders', '15% for expedited shipping', '10% for premium support'],
                icon: 'arrow-up-alt',
                validation: 'percentage',
                placeholder: '5'
            },
            'min_order_qty': {
                label: 'Minimum Quantity',
                description: 'Enter the minimum number of items required.',
                detailedHelp: 'Minimum order quantities ensure customers purchase at least a specified amount. This helps with inventory management, shipping efficiency, and maintaining profit margins.',
                examples: ['Minimum 12 units per order', 'At least 50 pieces for wholesale', '6+ items for bulk pricing'],
                icon: 'arrow-down',
                validation: 'integer',
                placeholder: '12'
            },
            'max_order_qty': {
                label: 'Maximum Quantity',
                description: 'Enter the maximum number of items allowed.',
                detailedHelp: 'Maximum quantities limit how much customers can order at once. Useful for limited inventory, promotional items, or preventing stockouts.',
                examples: ['Maximum 100 per customer', 'Limit 5 on sale items', 'No more than 50 per order'],
                icon: 'arrow-up',
                validation: 'integer',
                placeholder: '100'
            },
            'min_order_value': {
                label: 'Minimum Order Value',
                description: 'Enter the minimum order value in store currency.',
                detailedHelp: 'Minimum order values ensure purchases meet a dollar threshold. This helps cover shipping costs, processing fees, and encourages larger orders.',
                examples: ['$250 minimum for free shipping', '$500 minimum for B2B pricing', '$100 minimum order'],
                icon: 'money',
                validation: 'currency',
                placeholder: '250.00'
            },
            'max_order_value': {
                label: 'Maximum Order Value',
                description: 'Enter the maximum order value in store currency.',
                detailedHelp: 'Maximum order values can limit order size for credit management, inventory control, or promotional restrictions.',
                examples: ['$5000 credit limit', '$1000 max for new customers', '$10000 per order limit'],
                icon: 'money',
                validation: 'currency',
                placeholder: '5000.00'
            },
            'free_shipping': {
                label: 'Free Shipping',
                description: 'No value needed - this rule enables free shipping when conditions are met.',
                detailedHelp: 'Free shipping rules automatically remove shipping charges when the specified conditions are met. The rule value is not used for this rule type.',
                examples: ['Free shipping for B2B customers', 'Free shipping on orders over $500', 'Free shipping for VIP members'],
                icon: 'cart',
                validation: 'none',
                placeholder: ''
            },
            'bogo': {
                label: 'BOGO Configuration',
                description: 'Enter the number of free items (e.g., 1 for "buy 2 get 1 free").',
                detailedHelp: 'Buy One Get One (BOGO) offers provide free items based on purchase quantity. Enter how many free items customers receive. For "Buy 2 Get 1 Free", enter 1.',
                examples: ['Buy 2 Get 1 Free (enter: 1)', 'Buy 3 Get 2 Free (enter: 2)', 'Buy 5 Get 1 Free (enter: 1)'],
                icon: 'plus',
                validation: 'integer',
                placeholder: '1'
            },
            'required_multiple': {
                label: 'Required Multiple',
                description: 'Enter the multiple that quantities must be ordered in (e.g., 6 for multiples of 6).',
                detailedHelp: 'Required multiples force customers to order in specific quantity increments. This is useful for products sold in cases, packs, or specific manufacturing quantities.',
                examples: ['Must order in multiples of 6', 'Case quantities (12 per case)', 'Dozen increments only'],
                icon: 'admin-multisite',
                validation: 'integer',
                placeholder: '6'
            }
        },

        /**
         * Initialize the enhanced rule editor
         */
        init: function() {
            
            // Cache DOM elements
            this.cacheElements();
            
            // Bind events
            this.bindEvents();
            
            // Initialize existing rule type if present
            this.initializeExistingRuleType();
            
            // Initialize validation
            this.initializeValidation();
            
            // Initialize applies to sections on page load
            this.initializeAppliesTo();
            
            // Check for group preselection (delayed to ensure other elements loaded)
            setTimeout(() => {
                this.checkForGroupPreselection();
            }, 100);
            
        },

        /**
         * Cache frequently used DOM elements
         */
        cacheElements: function() {
            this.$ruleTypeGrid = $('#rule-type-grid');
            this.$ruleTypeWrapper = $('#rule-type-selector-wrapper');
            this.$selectedRuleType = $('#selected-rule-type');
            this.$originalDropdown = $('#b2bsk_rule_type');
            this.$ruleValueRow = $('#rule-value-row');
            this.$ruleValueLabel = $('#rule-value-label');
            this.$ruleValueDescription = $('#rule-value-description');
            this.$discountNameRow = $('#discount-name-row');
            this.$discountSaleRow = $('#discount-sale-row');
            this.$metaSourceTypeRow = $('#meta-source-type-row');
            this.$metaSourceKeyRow = $('#meta-source-key-row');
            this.$metaSourceProfileRow = $('#meta-source-profile-row');
            this.$metaSourcePathsRow = $('#meta-source-paths-row');
            this.$metaAllowParentRow = $('#meta-allow-parent-row');
            
            // Cache elements for applies to functionality
            this.$appliesToTypeDropdown = $('#b2bsk_applies_to_type');
            this.$appliesToWhoTypeDropdown = $('#b2bsk_applies_to_who_type');
            this.$appliesToIdsRow = $('#applies-to-ids-row');
            this.$appliesToWhoIdsRow = $('#applies-to-who-ids-row');
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            const self = this;
            
            // Rule type card selection
            $(document).on('click', '.rule-type-card', function(e) {
                e.preventDefault();
                self.selectRuleType($(this));
            });
            
            // Change rule type button
            $(document).on('click', '#change-rule-type', function(e) {
                e.preventDefault();
                self.showRuleTypeSelector();
            });
            
            // Quick preset buttons
            $(document).on('click', '.preset-button', function(e) {
                e.preventDefault();
                self.applyPreset($(this));
            });
            
            // Real-time validation
            $(document).on('input change', '#b2bsk_rule_value', function() {
                self.validateRuleValue($(this));
            });
            
            // Original dropdown change (for backward compatibility)
            this.$originalDropdown.on('change', function() {
                const ruleType = $(this).val();
                if (ruleType) {
                    self.updateRuleValueFields(ruleType);
                }
            });
            
            // Handle applies to type changes
            this.$appliesToTypeDropdown.on('change', function() {
                const appliesTo = $(this).val();
                self.updateAppliesTo(appliesTo);
            });

            // Handle applies to who type changes
            this.$appliesToWhoTypeDropdown.on('change', function() {
                const appliesToWho = $(this).val();
                self.updateAppliesToWho(appliesToWho);
            });
        },

        /**
         * Select a rule type card
         */
        selectRuleType: function($card) {
            const ruleType = $card.data('rule-type');
            const ruleTitle = $card.data('rule-title');
            const ruleDescription = $card.data('rule-description');
            const ruleIcon = $card.data('rule-icon');
            
            // Remove selection from all cards
            $('.rule-type-card').removeClass('selected');
            
            // Add selection to clicked card
            $card.addClass('selected');
            
            // Update hidden dropdown
            this.$originalDropdown.val(ruleType).trigger('change');
            
            // Update selected rule type display
            this.updateSelectedRuleTypeDisplay(ruleType, ruleTitle, ruleDescription, ruleIcon);
            
            // Show selected state
            this.showSelectedRuleType();
            
            // Update rule value fields
            this.updateRuleValueFields(ruleType);
            
            // Clear any validation messages
            this.clearValidation();
            
            // Show success notice
            this.showNotice('Rule type selected: ' + ruleTitle, 'success');
            
        },

        /**
         * Apply a quick preset configuration
         */
        applyPreset: function($button) {
            const presetId = $button.data('preset');
            const ruleType = $button.data('rule-type');
            const settings = $button.data('settings');
            
            // Select the rule type first
            const $ruleCard = $('.rule-type-card[data-rule-type="' + ruleType + '"]');
            if ($ruleCard.length) {
                this.selectRuleType($ruleCard);
            }
            
            // Apply preset settings
            if (settings) {
                if (settings.rule_value) {
                    $('#b2bsk_rule_value').val(settings.rule_value);
                }
                if (settings.applies_to_type) {
                    $('#b2bsk_applies_to_type').val(settings.applies_to_type).trigger('change');
                }
                if (settings.applies_to_who_type) {
                    $('#b2bsk_applies_to_who_type').val(settings.applies_to_who_type).trigger('change');
                }
            }
            
            // Show success message
            this.showNotice('Applied preset: ' + $button.text().trim(), 'success');
            
        },

        /**
         * Update the selected rule type display
         */
        updateSelectedRuleTypeDisplay: function(ruleType, title, description, icon) {
            $('#selected-rule-type-title .dashicons').removeClass().addClass('dashicons dashicons-' + icon);
            $('#selected-rule-type-name').text(title);
            $('#selected-rule-type-description').text(description);
        },

        /**
         * Show the selected rule type section
         */
        showSelectedRuleType: function() {
            this.$ruleTypeWrapper.addClass('has-selection');
            this.$selectedRuleType.show();
            this.$ruleTypeGrid.hide();
            $('#preset-buttons').hide();
        },

        /**
         * Show the rule type selector grid
         */
        showRuleTypeSelector: function() {
            this.$ruleTypeWrapper.removeClass('has-selection');
            this.$selectedRuleType.hide();
            this.$ruleTypeGrid.show();
            $('#preset-buttons').show();
        },

        /**
         * Update rule value fields based on rule type with enhanced guidance
         */
        updateRuleValueFields: function(ruleType) {
            const ruleData = this.ruleTypeData[ruleType];
            
            if (ruleData) {
                // Update label and description
                this.$ruleValueLabel.text(ruleData.label);
                this.$ruleValueDescription.html(this.createEnhancedDescription(ruleData));
                
                // Update placeholder if available
                const $ruleValueInput = $('#b2bsk_rule_value');
                if (ruleData.placeholder) {
                    $ruleValueInput.attr('placeholder', ruleData.placeholder);
                } else {
                    $ruleValueInput.removeAttr('placeholder');
                }
                
                // Show/hide discount-specific fields
                if (ruleType === 'discount_amount' || ruleType === 'discount_percentage') {
                    this.$discountNameRow.show();
                    this.$discountSaleRow.show();
                } else {
                    this.$discountNameRow.hide();
                    this.$discountSaleRow.hide();
                }

                if (ruleType === 'meta_or_discount') {
                    this.$metaSourceTypeRow.show();
                    this.$metaSourceKeyRow.show();
                    this.$metaSourceProfileRow.show();
                    this.$metaSourcePathsRow.show();
                    this.$metaAllowParentRow.show();
                } else {
                    this.$metaSourceTypeRow.hide();
                    this.$metaSourceKeyRow.hide();
                    this.$metaSourceProfileRow.hide();
                    this.$metaSourcePathsRow.hide();
                    this.$metaAllowParentRow.hide();
                }
                
                // Show/hide value row for rules that don't need a value
                if (ruleData.validation === 'none') {
                    this.$ruleValueRow.hide();
                } else {
                    this.$ruleValueRow.show();
                }
            }
        },

        /**
         * Create enhanced description with examples and detailed help
         */
        createEnhancedDescription: function(ruleData) {
            let html = '<span class="description-main">' + ruleData.description + '</span>';
            
            // Add detailed help if available
            if (ruleData.detailedHelp) {
                html += '<div class="description-detailed" style="margin-top: 8px; padding: 8px; background: #f8f9fa; border-left: 3px solid #2271b1; font-size: 12px; line-height: 1.4;">';
                html += '<strong>💡 How it works:</strong> ' + ruleData.detailedHelp;
                html += '</div>';
            }
            
            // Add examples if available
            if (ruleData.examples && ruleData.examples.length > 0) {
                html += '<div class="description-examples" style="margin-top: 6px; font-size: 11px; color: #646970;">';
                html += '<strong>Examples:</strong> ';
                html += ruleData.examples.map(function(example) {
                    return '<span style="background: #fff; padding: 2px 4px; border-radius: 2px; margin-right: 4px; border: 1px solid #ddd;">' + example + '</span>';
                }).join(' ');
                html += '</div>';
            }
            
            return html;
        },

        /**
         * Initialize existing rule type on page load
         */
        initializeExistingRuleType: function() {
            const currentRuleType = this.$originalDropdown.val();
            
            if (currentRuleType) {
                const $selectedCard = $('.rule-type-card[data-rule-type="' + currentRuleType + '"]');
                if ($selectedCard.length) {
                    // Select the card without triggering change events
                    $selectedCard.addClass('selected');
                    
                    // Update display
                    const ruleTitle = $selectedCard.data('rule-title');
                    const ruleDescription = $selectedCard.data('rule-description');
                    const ruleIcon = $selectedCard.data('rule-icon');
                    
                    this.updateSelectedRuleTypeDisplay(currentRuleType, ruleTitle, ruleDescription, ruleIcon);
                    this.showSelectedRuleType();
                    this.updateRuleValueFields(currentRuleType);
                    
                }
            }
        },

        /**
         * Validate rule value based on rule type with enhanced feedback
         */
        validateRuleValue: function($input) {
            const ruleType = this.$originalDropdown.val();
            const value = $input.val().trim();
            const ruleData = this.ruleTypeData[ruleType];
            
            if (!ruleData || ruleData.validation === 'none') {
                return true;
            }
            
            let isValid = true;
            let message = '';
            let suggestion = '';
            
            // Skip validation if empty (let server-side handle required validation)
            if (!value) {
                this.clearFieldValidation($input);
                return true;
            }
            
            switch (ruleData.validation) {
                case 'percentage':
                    const percentValue = parseFloat(value);
                    if (isNaN(percentValue)) {
                        isValid = false;
                        message = 'Please enter a number for the percentage';
                        suggestion = 'Example: 10 (for 10% discount)';
                    } else if (percentValue < 0) {
                        isValid = false;
                        message = 'Percentage cannot be negative';
                        suggestion = 'Use a positive number like 5, 10, or 25';
                    } else if (percentValue > 100) {
                        isValid = false;
                        message = 'Percentage cannot exceed 100%';
                        suggestion = 'Most discounts are between 5% and 50%';
                    } else if (percentValue > 50) {
                        message = 'Large discount - double-check this is correct';
                        suggestion = 'Discounts over 50% are uncommon in B2B';
                    }
                    break;
                    
                case 'currency':
                    const currencyValue = parseFloat(value);
                    if (isNaN(currencyValue)) {
                        isValid = false;
                        message = 'Please enter a valid dollar amount';
                        suggestion = 'Example: 5.00 or 25.50';
                    } else if (currencyValue < 0) {
                        isValid = false;
                        message = 'Amount cannot be negative';
                        suggestion = 'Enter a positive dollar amount';
                    } else if (currencyValue === 0) {
                        isValid = false;
                        message = 'Amount must be greater than zero';
                        suggestion = 'Enter a value like 5.00 or 10.00';
                    } else if (currencyValue > 10000) {
                        message = 'Large amount - please verify this is correct';
                        suggestion = 'Most discounts are under $100';
                    }
                    break;
                    
                case 'integer':
                    const intValue = parseInt(value, 10);
                    if (isNaN(intValue) || intValue.toString() !== value) {
                        isValid = false;
                        message = 'Please enter a whole number';
                        suggestion = 'Example: 6, 12, or 50 (no decimals)';
                    } else if (intValue < 1) {
                        isValid = false;
                        message = 'Value must be at least 1';
                        suggestion = 'Enter a positive whole number';
                    } else if (intValue > 1000) {
                        message = 'Large quantity - verify this is correct';
                        suggestion = 'Most quantity rules are under 100';
                    }
                    break;
            }
            
            // Update validation display with enhanced messages
            if (isValid) {
                if (message) {
                    // Warning message
                    this.showFieldValidation($input, message + (suggestion ? ' (' + suggestion + ')' : ''), 'warning');
                } else {
                    this.showFieldValidation($input, '', 'success');
                }
            } else {
                this.showFieldValidation($input, message + (suggestion ? ' ' + suggestion : ''), 'error');
            }
            
            return isValid;
        },

        /**
         * Show field validation message with enhanced styling
         */
        showFieldValidation: function($input, message, type) {
            const $wrapper = $input.closest('.form-field-wrapper');
            const $validationMessage = $wrapper.find('.field-validation-message');
            
            // Remove existing validation classes
            $wrapper.removeClass('has-error has-success has-warning');
            $validationMessage.removeClass('error success warning');
            
            if (message) {
                $wrapper.addClass('has-' + type);
                $validationMessage.addClass(type).text(message).show();
            } else {
                $validationMessage.hide();
                if (type === 'success') {
                    $wrapper.addClass('has-success');
                }
            }
        },

        /**
         * Clear field validation
         */
        clearFieldValidation: function($input) {
            const $wrapper = $input.closest('.form-field-wrapper');
            $wrapper.removeClass('has-error has-success has-warning');
            $wrapper.find('.field-validation-message').hide();
        },

        /**
         * Clear all validation messages
         */
        clearValidation: function() {
            $('.form-field-wrapper').removeClass('has-error has-success has-warning');
            $('.field-validation-message').hide();
        },

        /**
         * Initialize validation for all fields
         */
        initializeValidation: function() {
            // Validate rule value on load
            const $ruleValueInput = $('#b2bsk_rule_value');
            if ($ruleValueInput.val()) {
                this.validateRuleValue($ruleValueInput);
            }
        },

        /**
         * Show admin notice
         */
        showNotice: function(message, type) {
            type = type || 'info';
            
            // Remove existing notices
            $('.b2bsk-admin-notice').remove();
            
            // Create new notice
            const $notice = $('<div class="b2bsk-admin-notice notice-' + type + '">' + 
                             '<p>' + message + '</p>' + 
                             '</div>');
            
            // Insert notice
            this.$ruleTypeWrapper.before($notice);
            
            // Auto-remove success notices
            if (type === 'success') {
                setTimeout(function() {
                    $notice.fadeOut(function() {
                        $(this).remove();
                    });
                }, 3000);
            }
        },
        
        /**
         * Initialize applies to sections on page load
         */
        initializeAppliesTo: function() {
            // Initialize existing applies to settings
            const currentAppliesTo = this.$appliesToTypeDropdown.val();
            if (currentAppliesTo) {
                this.updateAppliesTo(currentAppliesTo);
            }
            
            const currentAppliesToWho = this.$appliesToWhoTypeDropdown.val();
            if (currentAppliesToWho) {
                this.updateAppliesToWho(currentAppliesToWho);
            }
        },
        
        /**
         * Update applies to section based on selection
         */
        updateAppliesTo: function(appliesTo) {
            const $appliesToIdsRow = this.$appliesToIdsRow;
            const $appliesToIdsLabel = $('#applies-to-ids-label');
            const $appliesToIdsSelect = $('#b2bsk_applies_to_ids');

            if (appliesTo === 'all_products') {
                $appliesToIdsRow.hide();
            } else {
                $appliesToIdsRow.show();
                
                // Store existing selected values before clearing
                const existingOptions = [];
                $appliesToIdsSelect.find('option:selected').each(function() {
                    existingOptions.push({
                        id: $(this).val(),
                        text: $(this).text()
                    });
                });
                
                // Clear previous options
                $appliesToIdsSelect.empty();
                
                switch (appliesTo) {
                    case 'products':
                        $appliesToIdsLabel.text('Select Products');
                        this.initializeProductSelect($appliesToIdsSelect, existingOptions);
                        break;
                    case 'categories':
                        $appliesToIdsLabel.text('Select Categories');
                        this.initializeCategorySelect($appliesToIdsSelect, existingOptions);
                        break;
                    case 'tags':
                        $appliesToIdsLabel.text('Select Product Tags');
                        this.initializeTagSelect($appliesToIdsSelect, existingOptions);
                        break;
                }
            }
        },
        
        /**
         * Update applies to who section based on selection
         */
        updateAppliesToWho: function(appliesToWho) {
            const $appliesToWhoIdsRow = this.$appliesToWhoIdsRow;
            const $appliesToWhoIdsLabel = $('#applies-to-who-ids-label');
            const $appliesToWhoIdsSelect = $('#b2bsk_applies_to_who_ids');

            // Check if groups module is active (from localized script data)
            const groupsActive = typeof b2bsk_admin !== 'undefined' && b2bsk_admin.groups_active;

            if (appliesToWho === 'groups' || appliesToWho === 'users') {
                // Always show the row and try to initialize - let AJAX handle any errors
                $appliesToWhoIdsRow.show();
                
                // Store existing selected values before clearing
                const existingValues = [];
                const existingOptions = [];
                $appliesToWhoIdsSelect.find('option:selected').each(function() {
                    existingValues.push($(this).val());
                    existingOptions.push({
                        id: $(this).val(),
                        text: $(this).text()
                    });
                });
                
                // Clear previous options
                $appliesToWhoIdsSelect.empty();
                
                if (appliesToWho === 'groups') {
                    $appliesToWhoIdsLabel.text('Select Groups');
                    // Always try to initialize - let the AJAX endpoint handle module checks
                    this.initializeGroupSelect($appliesToWhoIdsSelect, existingOptions);
                } else {
                    $appliesToWhoIdsLabel.text('Select Users');
                    this.initializeUserSelect($appliesToWhoIdsSelect, existingOptions);
                }
            } else {
                $appliesToWhoIdsRow.hide();
            }
        },
        
        /**
         * Initialize product select with AJAX search
         */
        initializeProductSelect: function($select, existingOptions) {
            // Re-add existing options if any
            if (existingOptions && existingOptions.length > 0) {
                existingOptions.forEach(function(option) {
                    if (option.id && option.text) {
                        const newOption = new Option(option.text, option.id, true, true);
                        $select.append(newOption);
                    }
                });
            }
            
            if (typeof $.fn.select2 !== 'undefined') {
                $select.select2({
                    placeholder: 'Search for products...',
                    allowClear: true,
                    width: '100%',
                    ajax: {
                        url: b2bsk_admin.ajax_url,
                        dataType: 'json',
                        delay: 250,
                        data: function (params) {
                            return {
                                action: 'b2b_sales_kit_rules_search_products',
                                term: params.term,
                                security: b2bsk_admin.nonces.rules_search_products
                            };
                        },
                        processResults: function (data) {
                            if (!data.success) {
                                return { results: [] };
                            }
                            return {
                                results: data.data || []
                            };
                        },
                        cache: true
                    }
                });
                
                // Trigger change to notify Select2 of pre-selected values
                if (existingOptions && existingOptions.length > 0) {
                    $select.trigger('change');
                }
            }
        },
        
        /**
         * Initialize category select with AJAX search
         */
        initializeCategorySelect: function($select, existingOptions) {
            // Re-add existing options if any
            if (existingOptions && existingOptions.length > 0) {
                existingOptions.forEach(function(option) {
                    if (option.id && option.text) {
                        const newOption = new Option(option.text, option.id, true, true);
                        $select.append(newOption);
                    }
                });
            }
            
            if (typeof $.fn.select2 !== 'undefined') {
                $select.select2({
                    placeholder: 'Search for categories...',
                    allowClear: true,
                    width: '100%',
                    ajax: {
                        url: b2bsk_admin.ajax_url,
                        dataType: 'json',
                        delay: 250,
                        data: function (params) {
                            return {
                                action: 'b2b_sales_kit_search_categories',
                                term: params.term,
                                security: b2bsk_admin.nonce
                            };
                        },
                        processResults: function (data) {
                            if (!data.success) {
                                return { results: [] };
                            }
                            return {
                                results: data.data || []
                            };
                        },
                        cache: true
                    }
                });
                
                // Trigger change to notify Select2 of pre-selected values
                if (existingOptions && existingOptions.length > 0) {
                    $select.trigger('change');
                }
            }
        },
        
        /**
         * Initialize tag select with AJAX search
         */
        initializeTagSelect: function($select, existingOptions) {
            // Re-add existing options if any
            if (existingOptions && existingOptions.length > 0) {
                existingOptions.forEach(function(option) {
                    if (option.id && option.text) {
                        const newOption = new Option(option.text, option.id, true, true);
                        $select.append(newOption);
                    }
                });
            }
            
            if (typeof $.fn.select2 !== 'undefined') {
                $select.select2({
                    placeholder: 'Search for tags...',
                    allowClear: true,
                    width: '100%',
                    ajax: {
                        url: b2bsk_admin.ajax_url,
                        dataType: 'json',
                        delay: 250,
                        data: function (params) {
                            return {
                                action: 'b2b_sales_kit_search_tags',
                                term: params.term,
                                security: b2bsk_admin.nonce
                            };
                        },
                        processResults: function (data) {
                            if (!data.success) {
                                return { results: [] };
                            }
                            return {
                                results: data.data || []
                            };
                        },
                        cache: true
                    }
                });
                
                // Trigger change to notify Select2 of pre-selected values
                if (existingOptions && existingOptions.length > 0) {
                    $select.trigger('change');
                }
            }
        },
        
        /**
         * Initialize group select with AJAX search
         */
        initializeGroupSelect: function($select, existingOptions) {
            // Check if AJAX is available
            const adminAjaxAvailable = typeof b2bsk_admin !== 'undefined' && 
                                    b2bsk_admin.ajax_url && 
                                    b2bsk_admin.nonces && 
                                    b2bsk_admin.nonces.search_groups;
            
            if (!adminAjaxAvailable) {
                // Show user-friendly message in the select dropdown
                $select.html('<option disabled selected>AJAX not available</option>');
                return;
            }
            
            // Re-add existing options if any
            if (existingOptions && existingOptions.length > 0) {
                existingOptions.forEach(function(option) {
                    if (option.id && option.text) {
                        const newOption = new Option(option.text, option.id, true, true);
                        $select.append(newOption);
                    }
                });
            }
            
            if (typeof $.fn.select2 !== 'undefined') {
                $select.select2({
                    placeholder: 'Search for groups...',
                    allowClear: true,
                    width: '100%',
                    ajax: {
                        url: b2bsk_admin.ajax_url || '/wp-admin/admin-ajax.php',
                        dataType: 'json',
                        delay: 250,
                        type: 'POST',
                        data: function (params) {
                            return {
                                action: 'b2b_sales_kit_search_groups',
                                term: params.term || '',
                                security: b2bsk_admin.nonces.search_groups
                            };
                        },
                        error: function (xhr, status, error) {
                            return {
                                results: [{
                                    id: '',
                                    text: 'Network error occurred. Please try again.',
                                    disabled: true
                                }]
                            };
                        },
                        processResults: function (data) {
                            if (!data || !data.success) {
                                let errorMsg = 'The results could not be loaded';
                                if (data && data.data && typeof data.data === 'string') {
                                    errorMsg = data.data;
                                } else if (data && data.data && data.data.message) {
                                    errorMsg = data.data.message;
                                }
                                
                                // Show user-friendly error message
                                return {
                                    results: [{
                                        id: '',
                                        text: errorMsg,
                                        disabled: true
                                    }]
                                };
                            }
                            
                            const results = data.data || [];
                            
                            if (results.length === 0) {
                                return {
                                    results: [{
                                        id: '',
                                        text: 'No groups found. Try a different search term.',
                                        disabled: true
                                    }]
                                };
                            }
                            
                            return {
                                results: results
                            };
                        },
                        cache: true
                    }
                });
                
                // Trigger change to notify Select2 of pre-selected values
                if (existingOptions && existingOptions.length > 0) {
                    $select.trigger('change');
                }
            }
        },
        
        /**
         * Initialize user select with AJAX search
         */
        initializeUserSelect: function($select, existingOptions) {
            // Re-add existing options if any
            if (existingOptions && existingOptions.length > 0) {
                existingOptions.forEach(function(option) {
                    if (option.id && option.text) {
                        const newOption = new Option(option.text, option.id, true, true);
                        $select.append(newOption);
                    }
                });
            }
            
            if (typeof $.fn.select2 !== 'undefined') {
                $select.select2({
                    placeholder: 'Search for users...',
                    allowClear: true,
                    width: '100%',
                    ajax: {
                        url: b2bsk_admin.ajax_url || '/wp-admin/admin-ajax.php',
                        dataType: 'json',
                        delay: 250,
                        data: function (params) {
                            return {
                                action: 'b2b_sales_kit_search_users',
                                term: params.term,
                                security: b2bsk_admin.nonces.search_users
                            };
                        },
                        processResults: function (data) {
                            if (!data.success) {
                                return { results: [] };
                            }
                            return {
                                results: data.data || []
                            };
                        },
                        cache: true
                    }
                });
                
                // Trigger change to notify Select2 of pre-selected values
                if (existingOptions && existingOptions.length > 0) {
                    $select.trigger('change');
                }
            }
        },
        
        /**
         * Check for group preselection from URL parameters
         */
        checkForGroupPreselection: function() {
            // Check if groups module is active first
            const groupsActive = typeof b2bsk_admin !== 'undefined' && b2bsk_admin.groups_active;
            
            // Alternative check: see if groups option exists in dropdown (fallback detection)
            const groupsOptionExists = $('#b2bsk_applies_to_who_type option[value="groups"]').length > 0;
            const groupsDropdownExists = $('#b2bsk_applies_to_who_ids').length > 0;
            
            if (!groupsActive && !groupsOptionExists) {
                return; // Skip group preselection if groups module is truly not available
            }
            
            // Check if we have a group_id in the URL (with fallback for older browsers)
            let groupId = null;
            try {
                const urlParams = new URLSearchParams(window.location.search);
                groupId = urlParams.get('group_id');
            } catch (e) {
                // Fallback for older browsers
                const match = window.location.search.match(/[?&]group_id=([^&]+)/);
                groupId = match ? match[1] : null;
            }
            
            if (groupId) {
                // First, ensure the "For Whom" dropdown is set to "groups"
                const $whoTypeDropdown = this.$appliesToWhoTypeDropdown;
                if ($whoTypeDropdown.val() !== 'groups') {
                    $whoTypeDropdown.val('groups').trigger('change');
                    
                    // Wait a moment for the change event to process, then check the group selection
                    setTimeout(() => {
                        this.checkGroupSelection(groupId);
                    }, 100);
                } else {
                    this.checkGroupSelection(groupId);
                }
            }
        },
        
        /**
         * Check and handle group selection
         */
        checkGroupSelection: function(groupId) {
            const $dropdown = $('#b2bsk_applies_to_who_ids');
            const $selectedOption = $dropdown.find('option[value="' + groupId + '"]:selected');
            
            if ($selectedOption.length > 0) {
                // PHP already pre-selected the group, just show the message
                const groupName = $selectedOption.text();
                this.showGroupPreselectionMessage(groupName);
            } else {
                // Try to find the group option in the dropdown
                const $allGroupOptions = $dropdown.find('option[value="' + groupId + '"]');
                if ($allGroupOptions.length > 0) {
                    $allGroupOptions.prop('selected', true);
                    $dropdown.trigger('change');
                    this.showGroupPreselectionMessage($allGroupOptions.text());
                } else {
                    // If Select2 is initialized, trigger a search to load the group
                    if ($dropdown.data('select2')) {
                        // Search for the specific group to load it
                        this.loadSpecificGroup(groupId);
                    }
                }
            }
        },
        
        /**
         * Load specific group via AJAX
         */
        loadSpecificGroup: function(groupId) {
            // Make a direct AJAX call to get group info
            if (typeof b2bsk_admin !== 'undefined' && b2bsk_admin.ajax_url) {
                const self = this;
                $.post(b2bsk_admin.ajax_url, {
                    action: 'b2b_sales_kit_get_group_info',
                    group_id: groupId,
                    security: b2bsk_admin.nonces.rule_meta || b2bsk_admin.nonce
                }, function(response) {
                    if (response.success && response.data) {
                        const groupData = response.data;
                        const $dropdown = $('#b2bsk_applies_to_who_ids');
                        
                        // Add the group option and select it
                        const $option = $('<option value="' + groupData.id + '" selected>' + groupData.name + '</option>');
                        $dropdown.append($option);
                        $dropdown.trigger('change');
                        
                        self.showGroupPreselectionMessage(groupData.name);
                    }
                });
            }
        },
        
        /**
         * Show group preselection message and styling
         */
        showGroupPreselectionMessage: function(groupName) {
            const $dropdown = $('#b2bsk_applies_to_who_ids');
            const $description = $dropdown.siblings('.description');
            
            // Enhanced messaging with more prominent display
            $description.html('<strong style="color: #00a32a;">✓ Pre-selected:</strong> This rule will apply to the "<strong>' + groupName + '</strong>" group. You can change this selection if needed.');
            $description.css({
                'color': '#00a32a',
                'background': '#f0f8f0',
                'padding': '8px 12px',
                'border-left': '4px solid #00a32a',
                'margin-top': '8px',
                'border-radius': '4px'
            });
            
            // Update the title field with a suggested name
            const $titleField = $('#title');
            if (!$titleField.val()) {
                // Handle WordPress title prompt system properly
                const $titlePrompt = $('#title-prompt-text');
                
                if ($titlePrompt.length > 0) {
                    // Replace the default "Add title" text with our suggestion
                    $titlePrompt.text('e.g., ' + groupName + ' Discount Rule');
                    
                    // When user clicks on the field, clear the prompt as WordPress normally does
                    $titleField.on('focus.b2bsk-title', function() {
                        $titlePrompt.hide();
                    });
                    
                    // If user leaves field empty, show our custom prompt again
                    $titleField.on('blur.b2bsk-title', function() {
                        if (!$(this).val()) {
                            $titlePrompt.text('e.g., ' + groupName + ' Discount Rule').show();
                        }
                    });
                } else {
                    // Fallback: use placeholder if prompt element doesn't exist
                    $titleField.attr('placeholder', 'e.g., ' + groupName + ' Discount Rule');
                }
                
                $titleField.focus();
            }
            
            // Add visual highlight to the dropdown itself
            $dropdown.css({
                'border': '2px solid #00a32a',
                'background-color': '#f0f8f0'
            });
            
            // Show a brief notification at the top
            this.showNotice('Group "' + groupName + '" has been pre-selected for this rule.', 'success');
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        
        // Only initialize if we're on the rule edit page
        if ($('.rule-type-card').length > 0) {
            B2BSKRuleEditorEnhanced.init();
        }
        
        // Maintain backward compatibility with existing JavaScript
        if (typeof updateRuleValueFields === 'function') {
            // Legacy function found - enhanced script will take precedence
        }
    });

    // Export for backward compatibility and testing
    window.B2BSKRuleEditorEnhanced = B2BSKRuleEditorEnhanced;

})(jQuery);

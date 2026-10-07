/**
 * Dynamic Rules Admin JavaScript
 */
(function($) {
    'use strict';


    $(document).ready(function() {
        
        // Handle rule type changes
        $('#b2bsk_rule_type').on('change', function() {
            var ruleType = $(this).val();
            updateRuleValueFields(ruleType);
        });

        // Handle applies to type changes
        $('#b2bsk_applies_to_type').on('change', function() {
            var appliesTo = $(this).val();
            updateAppliesTo(appliesTo);
        });

        // Handle applies to who type changes
        $('#b2bsk_applies_to_who_type').on('change', function() {
            var appliesToWho = $(this).val();
            updateAppliesToWho(appliesToWho);
        });

        // Add condition
        $('#add-condition').on('click', function() {
            addCondition();
        });

        // Remove condition
        $(document).on('click', '.remove-condition', function() {
            $(this).closest('.b2bsk-condition').remove();
        });

        // Initialize on page load
        var initialRuleType = $('#b2bsk_rule_type').val();
        updateRuleValueFields(initialRuleType);

        var initialAppliesTo = $('#b2bsk_applies_to_type').val();
        updateAppliesTo(initialAppliesTo);

        var initialAppliesToWho = $('#b2bsk_applies_to_who_type').val();
        updateAppliesToWho(initialAppliesToWho);

        // Check if we're creating a rule from a group page - do this AFTER other initializations
        setTimeout(function() {
            checkForGroupPreselection();
        }, 100);
    });

    function updateRuleValueFields(ruleType) {
        var $valueLabel = $('#rule-value-label');
        var $valueDescription = $('#rule-value-description');
        var $discountNameRow = $('#discount-name-row');
        var $discountSaleRow = $('#discount-sale-row');
        var $metaSourceTypeRow = $('#meta-source-type-row');
        var $metaSourceKeyRow = $('#meta-source-key-row');
        var $metaSourceProfileRow = $('#meta-source-profile-row');
        var $metaSourcePathsRow = $('#meta-source-paths-row');
        var $metaAllowParentRow = $('#meta-allow-parent-row');

        // Show/hide discount-specific fields
        if (ruleType === 'discount_amount' || ruleType === 'discount_percentage') {
            $discountNameRow.show();
            $discountSaleRow.show();
        } else {
            $discountNameRow.hide();
            $discountSaleRow.hide();
        }

        // Show/hide meta-source fields
        if (ruleType === 'meta_or_discount') {
            $metaSourceTypeRow.show();
            $metaSourceKeyRow.show();
            $metaSourceProfileRow.show();
            $metaSourcePathsRow.show();
            $metaAllowParentRow.show();
        } else {
            $metaSourceTypeRow.hide();
            $metaSourceKeyRow.hide();
            $metaSourceProfileRow.hide();
            $metaSourcePathsRow.hide();
            $metaAllowParentRow.hide();
        }

        // Update labels and descriptions based on rule type
        switch (ruleType) {
            case 'discount_percentage':
                $valueLabel.text('Discount Percentage');
                $valueDescription.text('Enter the discount percentage (e.g., 10 for 10% off).');
                break;
            case 'discount_amount':
                $valueLabel.text('Discount Amount');
                $valueDescription.text('Enter the discount amount in the store currency.');
                break;
            case 'cart_discount_percentage':
                $valueLabel.text('Cart Discount Percentage');
                $valueDescription.text('Enter the cart-wide discount percentage (e.g., 10 for 10% off entire cart).');
                break;
            case 'cart_discount_amount':
                $valueLabel.text('Cart Discount Amount');
                $valueDescription.text('Enter the fixed discount amount to apply to the entire cart.');
                break;
            case 'raise_price':
                $valueLabel.text('Price Increase Percentage');
                $valueDescription.text('Enter the percentage to increase the price (e.g., 5 for 5% increase).');
                break;
            case 'fixed_price':
                $valueLabel.text('Fixed Price');
                $valueDescription.text('Enter the fixed price in the store currency.');
                break;
            case 'meta_or_discount':
                $valueLabel.text('Fallback Discount Percentage');
                $valueDescription.text('If no matching meta price is found, apply this fallback percentage discount.');
                break;
            case 'min_order_qty':
                $valueLabel.text('Minimum Quantity');
                $valueDescription.text('Enter the minimum order quantity.');
                break;
            case 'min_order_value':
                $valueLabel.text('Minimum Value');
                $valueDescription.text('Enter the minimum order value in the store currency.');
                break;
            case 'max_order_qty':
                $valueLabel.text('Maximum Quantity');
                $valueDescription.text('Enter the maximum order quantity.');
                break;
            case 'max_order_value':
                $valueLabel.text('Maximum Value');
                $valueDescription.text('Enter the maximum order value in the store currency.');
                break;
            case 'required_multiple':
                $valueLabel.text('Required Multiple');
                $valueDescription.text('Enter the quantity step/multiple (e.g., 5 means quantities must be 5, 10, 15, etc.).');
                break;
            default:
                $valueLabel.text('Value');
                $valueDescription.text('Enter the rule value.');
        }
    }

    function updateAppliesTo(appliesTo) {
        var $appliesToIdsRow = $('#applies-to-ids-row');
        var $appliesToIdsLabel = $('#applies-to-ids-label');
        var $appliesToIdsSelect = $('#b2bsk_applies_to_ids');

        if (appliesTo === 'all_products') {
            $appliesToIdsRow.hide();
        } else {
            $appliesToIdsRow.show();
            
            // Store existing selected values before clearing
            var existingOptions = [];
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
                    initializeProductSelect($appliesToIdsSelect, existingOptions);
                    break;
                case 'categories':
                    $appliesToIdsLabel.text('Select Categories');
                    initializeCategorySelect($appliesToIdsSelect, existingOptions);
                    break;
                case 'tags':
                    $appliesToIdsLabel.text('Select Product Tags');
                    initializeTagSelect($appliesToIdsSelect, existingOptions);
                    break;
            }
        }
    }

    function updateAppliesToWho(appliesToWho) {
        var $appliesToWhoIdsRow = $('#applies-to-who-ids-row');
        var $appliesToWhoIdsLabel = $('#applies-to-who-ids-label');
        var $appliesToWhoIdsSelect = $('#b2bsk_applies_to_who_ids');

        // Check if groups module is active (from localized script data)
        var groupsActive = typeof b2bsk_admin !== 'undefined' && b2bsk_admin.groups_active;

        if (appliesToWho === 'groups' || appliesToWho === 'users') {
            // Always show the row and try to initialize - let AJAX handle any errors
            $appliesToWhoIdsRow.show();
            
            // Store existing selected values before clearing
            var existingValues = [];
            var existingOptions = [];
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
                initializeGroupSelect($appliesToWhoIdsSelect, existingOptions);
            } else {
                $appliesToWhoIdsLabel.text('Select Users');
                initializeUserSelect($appliesToWhoIdsSelect, existingOptions);
            }
        } else {
            $appliesToWhoIdsRow.hide();
        }
    }

    function addCondition() {
        var $container = $('#b2bsk-conditions-list');
        var index = $container.find('.b2bsk-condition').length;
        
        var conditionHtml = '<div class="b2bsk-condition" data-index="' + index + '">' +
            '<select name="b2b_sales_kit_rule_conditions[' + index + '][type]" class="condition-type">' +
                '<option value="cart_total_qty">Cart Total Quantity</option>' +
                '<option value="cart_total_value">Cart Total Value</option>' +
                '<option value="product_qty_in_cart">Product Quantity in Cart</option>' +
                '<option value="product_value_in_cart">Product Value in Cart</option>' +
            '</select>' +
            '<select name="b2b_sales_kit_rule_conditions[' + index + '][operator]" class="condition-operator">' +
                '<option value=">">Greater than</option>' +
                '<option value="<">Less than</option>' +
                '<option value=">=">Greater than or equal</option>' +
                '<option value="<=">Less than or equal</option>' +
                '<option value="==">Equal to</option>' +
            '</select>' +
            '<input type="text" name="b2b_sales_kit_rule_conditions[' + index + '][value]" placeholder="Value" />' +
            '<button type="button" class="button remove-condition">Remove</button>' +
        '</div>';
        
        $container.append(conditionHtml);
    }

    function checkForGroupPreselection() {
        // Check if groups module is active first
        var groupsActive = typeof b2bsk_admin !== 'undefined' && b2bsk_admin.groups_active;
        
        // Alternative check: see if groups option exists in dropdown (fallback detection)
        var groupsOptionExists = $('#b2bsk_applies_to_who_type option[value="groups"]').length > 0;
        var groupsDropdownExists = $('#b2bsk_applies_to_who_ids').length > 0;
        
        if (!groupsActive && !groupsOptionExists) {
            return; // Skip group preselection if groups module is truly not available
        }
        
        // Check if we have a group_id in the URL (with fallback for older browsers)
        var groupId = null;
        try {
            var urlParams = new URLSearchParams(window.location.search);
            groupId = urlParams.get('group_id');
        } catch (e) {
            // Fallback for older browsers
            var match = window.location.search.match(/[?&]group_id=([^&]+)/);
            groupId = match ? match[1] : null;
        }
        
        if (groupId) {
            // First, ensure the "For Whom" dropdown is set to "groups"
            var $whoTypeDropdown = $('#b2bsk_applies_to_who_type');
            if ($whoTypeDropdown.val() !== 'groups') {
                $whoTypeDropdown.val('groups').trigger('change');
                
                // Wait a moment for the change event to process, then check the group selection
                setTimeout(function() {
                    checkGroupSelection();
                }, 100);
            } else {
                checkGroupSelection();
            }
            
            function checkGroupSelection() {
                var $dropdown = $('#b2bsk_applies_to_who_ids');
                var $selectedOption = $dropdown.find('option[value="' + groupId + '"]:selected');
                
                if ($selectedOption.length > 0) {
                    // PHP already pre-selected the group, just show the message
                    var groupName = $selectedOption.text();
                    showGroupPreselectionMessage(groupName);
                } else {
                    // Try to find the group option in the dropdown
                    var $allGroupOptions = $dropdown.find('option[value="' + groupId + '"]');
                    if ($allGroupOptions.length > 0) {
                        $allGroupOptions.prop('selected', true);
                        $dropdown.trigger('change');
                        showGroupPreselectionMessage($allGroupOptions.text());
                    } else {
                        // If Select2 is initialized, trigger a search to load the group
                        if ($dropdown.data('select2')) {
                            // Search for the specific group to load it
                            loadSpecificGroup(groupId);
                        }
                    }
                }
            }
        }
    }
    
    function loadSpecificGroup(groupId) {
        // Make a direct AJAX call to get group info
        if (typeof b2bsk_admin !== 'undefined' && b2bsk_admin.ajax_url) {
            $.post(b2bsk_admin.ajax_url, {
                action: 'b2b_sales_kit_get_group_info',
                group_id: groupId,
                security: b2bsk_admin.nonces.rule_meta || b2bsk_admin.nonce
            }, function(response) {
                if (response.success && response.data) {
                    var groupData = response.data;
                    var $dropdown = $('#b2bsk_applies_to_who_ids');
                    
                    // Add the group option and select it
                    var $option = $('<option value="' + groupData.id + '" selected>' + groupData.name + '</option>');
                    $dropdown.append($option);
                    $dropdown.trigger('change');
                    
                    showGroupPreselectionMessage(groupData.name);
                }
            });
        }
    }
    
    function showGroupPreselectionMessage(groupName) {
        var $dropdown = $('#b2bsk_applies_to_who_ids');
        var $description = $dropdown.siblings('.description');
        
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
        var $titleField = $('#title');
        if (!$titleField.val()) {
            // Handle WordPress title prompt system properly
            var $titlePrompt = $('#title-prompt-text');
            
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
        showNotification('Group "' + groupName + '" has been pre-selected for this rule.', 'success');
    }
    
    function showNotification(message, type) {
        var bgColor = type === 'success' ? '#d1edff' : '#fff2cc';
        var borderColor = type === 'success' ? '#0073aa' : '#d63638';
        
        var $notification = $('<div class="b2bsk-notification" style="background: ' + bgColor + '; border: 1px solid ' + borderColor + '; padding: 10px; margin: 10px 0; border-radius: 4px; position: relative;"><strong>' + message + '</strong></div>');
        
        $('.wrap h1').after($notification);
        
        // Auto-hide after 5 seconds
        setTimeout(function() {
            $notification.fadeOut(function() {
                $notification.remove();
            });
        }, 5000);
    }


    function initializeProductSelect($select, existingOptions) {
        // Re-add existing options if any
        if (existingOptions && existingOptions.length > 0) {
            existingOptions.forEach(function(option) {
                if (option.id && option.text) {
                    var newOption = new Option(option.text, option.id, true, true);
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
    }

    function initializeCategorySelect($select, existingOptions) {
        // Re-add existing options if any
        if (existingOptions && existingOptions.length > 0) {
            existingOptions.forEach(function(option) {
                if (option.id && option.text) {
                    var newOption = new Option(option.text, option.id, true, true);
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
    }

    function initializeTagSelect($select, existingOptions) {
        // Re-add existing options if any
        if (existingOptions && existingOptions.length > 0) {
            existingOptions.forEach(function(option) {
                if (option.id && option.text) {
                    var newOption = new Option(option.text, option.id, true, true);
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
    }

    function initializeGroupSelect($select, existingOptions) {
        // Check if AJAX is available
        var adminAjaxAvailable = typeof b2bsk_admin !== 'undefined' && 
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
                    var newOption = new Option(option.text, option.id, true, true);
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
                            var errorMsg = 'The results could not be loaded';
                            if (data && data.data && typeof data.data === 'string') {
                                errorMsg = data.data;
                            } else if (data && data.data && data.data.message) {
                                errorMsg = data.data.message;
                            } else {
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
                        
                        var results = data.data || [];
                        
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
    }

    function initializeUserSelect($select, existingOptions) {
        // Re-add existing options if any
        if (existingOptions && existingOptions.length > 0) {
            existingOptions.forEach(function(option) {
                if (option.id && option.text) {
                    var newOption = new Option(option.text, option.id, true, true);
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
    }

})(jQuery);

/**
 * B2B Sales Kit Group Pricing Admin JavaScript
 * Enhanced interactions for the B2B pricing interface
 */
(function($) {
    'use strict';

    $(document).ready(function() {
        initializePricingInterface();
    });

    function initializePricingInterface() {
        // Make group sections collapsible
        initializeCollapsibleSections();
        
        // Initialize tier management
        initializeTierManagement();
        
        // Initialize variation tier management
        initializeVariationTierManagement();
        
        // Check for data and update section states
        updateSectionStates();
        
        // Auto-save detection
        setupAutoSaveDetection();
    }

    function initializeCollapsibleSections() {
        $(document).on('click', '.b2bsk-group-pricing-section h4', function() {
            var $section = $(this).closest('.b2bsk-group-pricing-section');
            $section.toggleClass('collapsed');
            
            // Store collapse state
            var groupId = $section.data('group-id');
            var isCollapsed = $section.hasClass('collapsed');
            localStorage.setItem('b2b_sales_kit_group_collapsed_' + groupId, isCollapsed);
        });

        // Restore collapse states
        $('.b2bsk-group-pricing-section').each(function() {
            var $section = $(this);
            var groupId = $section.data('group-id');
            var isCollapsed = localStorage.getItem('b2b_sales_kit_group_collapsed_' + groupId) === 'true';
            
            if (isCollapsed) {
                $section.addClass('collapsed');
            }
        });
    }

    function initializeTierManagement() {
        // Add tier functionality
        $(document).on('click', '.add-tier', function() {
            var $button = $(this);
            var groupId = $button.data('group-id');
            var $container = $button.siblings('.b2bsk-tiered-prices');
            var index = $container.find('.b2bsk-tier-row').length;

            // Generate appropriate field names based on group type
            var fieldNamePrefix;
            if (groupId === 'b2c') {
                fieldNamePrefix = '_b2bsk_b2c_tiered';
            } else {
                fieldNamePrefix = '_b2bsk_group_tiered_' + groupId;
            }

            var tierHtml = `
                <div class="b2bsk-tier-row">
                    <input type="number" 
                           name="${fieldNamePrefix}[${index}][qty]" 
                           placeholder="Min qty (e.g., 10)" 
                           min="1" 
                           step="1" />
                    <input type="number" 
                           name="${fieldNamePrefix}[${index}][price]" 
                           placeholder="Price per unit" 
                           step="0.01" 
                           min="0" />
                    <button type="button" class="button remove-tier" title="Remove this pricing tier">×</button>
                </div>
            `;

            $container.append(tierHtml);
            $container.removeClass('empty'); // Remove empty state
            updateSectionStates();
            
            // Focus on the first input
            $container.find('.b2bsk-tier-row:last input:first').focus();
        });

        // Remove tier functionality
        $(document).on('click', '.remove-tier', function() {
            var $row = $(this).closest('.b2bsk-tier-row');
            var $container = $row.closest('.b2bsk-tiered-prices');
            
            // Add fade out animation
            $row.fadeOut(200, function() {
                $row.remove();
                updateSectionStates();
                
                // Show empty state if no tiers remain
                if ($container.find('.b2bsk-tier-row').length === 0) {
                    $container.addClass('empty');
                }
            });
        });

        // Tier input validation
        $(document).on('input', '.b2bsk-tier-row input', function() {
            var $input = $(this);
            var $row = $input.closest('.b2bsk-tier-row');
            
            if ($input.attr('name').includes('[qty]')) {
                validateQuantityInput($input);
            } else if ($input.attr('name').includes('[price]')) {
                validatePriceInput($input);
            }
            
            updateSectionStates();
        });
    }

    function initializeVariationTierManagement() {
        // Add variation tier functionality
        $(document).on('click', '.add-variation-tier', function() {
            var $button = $(this);
            var groupId = $button.data('group-id');
            var loop = $button.data('loop');
            var $container = $button.siblings('.b2bsk-variation-tiered-prices');
            var index = $container.find('.b2bsk-tier-row').length;

            var tierHtml = `
                <div class="b2bsk-tier-row">
                    <input type="number" 
                           name="_b2bsk_variation_group_tiered_${groupId}[${loop}][${index}][qty]" 
                           placeholder="Min qty (e.g., 10)" 
                           min="1" 
                           step="1" />
                    <input type="number" 
                           name="_b2bsk_variation_group_tiered_${groupId}[${loop}][${index}][price]" 
                           placeholder="Price per unit" 
                           step="0.01" 
                           min="0" />
                    <button type="button" class="button remove-variation-tier" title="Remove this pricing tier">×</button>
                </div>
            `;

            $container.append(tierHtml);
            
            // Focus on the first input
            $container.find('.b2bsk-tier-row:last input:first').focus();
        });

        // Remove variation tier functionality
        $(document).on('click', '.remove-variation-tier', function() {
            var $row = $(this).closest('.b2bsk-tier-row');
            
            // Add fade out animation
            $row.fadeOut(200, function() {
                $row.remove();
            });
        });
    }

    function validateQuantityInput($input) {
        var value = parseInt($input.val());
        var $row = $input.closest('.b2bsk-tier-row');
        
        // Remove existing validation messages
        $row.find('.b2bsk-validation-message').remove();
        
        if (value && value < 1) {
            $input.after('<span class="b2bsk-validation-message">Quantity must be 1 or greater</span>');
        }
    }

    function validatePriceInput($input) {
        var value = parseFloat($input.val());
        var $row = $input.closest('.b2bsk-tier-row');
        
        // Remove existing validation messages
        $row.find('.b2bsk-validation-message').remove();
        
        if (value && value < 0) {
            $input.after('<span class="b2bsk-validation-message">Price cannot be negative</span>');
        }
    }

    function updateSectionStates() {
        $('.b2bsk-group-pricing-section').each(function() {
            var $section = $(this);
            var hasData = false;
            
            // Check for pricing data
            $section.find('input').each(function() {
                if ($(this).val() !== '') {
                    hasData = true;
                    return false;
                }
            });
            
            // Check for tier data
            if ($section.find('.b2bsk-tier-row').length > 0) {
                hasData = true;
            }
            
            $section.toggleClass('has-data', hasData);
        });
    }

    function setupAutoSaveDetection() {
        var $inputs = $('#b2bsk_product_pricing_panel input');
        var hasUnsavedChanges = false;
        
        $inputs.on('input change', function() {
            hasUnsavedChanges = true;
            showUnsavedChangesIndicator();
        });
        
        // Clear indicator on form submit
        $('form#post').on('submit', function() {
            hasUnsavedChanges = false;
            hideUnsavedChangesIndicator();
        });
        
        // Warn about unsaved changes
        $(window).on('beforeunload', function(e) {
            if (hasUnsavedChanges) {
                var message = 'You have unsaved changes to the B2B pricing. Are you sure you want to leave?';
                e.returnValue = message;
                return message;
            }
        });
    }

    function showUnsavedChangesIndicator() {
        if (!$('.b2bsk-unsaved-indicator').length) {
            $('#b2bsk_product_pricing_panel h3').append(
                '<span class="b2bsk-unsaved-indicator" style="color: #ffc107; margin-left: 10px;">●</span>'
            );
        }
    }

    function hideUnsavedChangesIndicator() {
        $('.b2bsk-unsaved-indicator').remove();
    }

    // Utility function to format currency
    function formatCurrency(amount) {
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: 'USD'
        }).format(amount);
    }

    // Export functions for external use
    window.B2BSKGroupPricing = {
        updateSectionStates: updateSectionStates,
        formatCurrency: formatCurrency
    };

})(jQuery);
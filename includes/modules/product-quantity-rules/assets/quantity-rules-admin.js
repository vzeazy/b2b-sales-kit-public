/**
 * Product Quantity Rules Admin JavaScript
 *
 * Handles dynamic interactions for quantity rules in the WooCommerce product edit screen.
 *
 * @package B2B Sales Kit
 * @subpackage B2B Sales Kit/Modules/ProductQuantityRules/Assets
 */

'use strict';

(function($) {
    /**
     * Quantity Rules Admin Object
     */
    var B2BSKQuantityRules = {
        
        /**
         * Initialize the admin interface
         */
        init: function() {
            this.bindEvents();
            this.validateOnLoad();
        },
        
        /**
         * Bind event listeners
         */
        bindEvents: function() {
            // Validation on input change
            $(document).on('input', '.b2bsk-quantity-row input[type="number"]', this.validateField);
            
            // Cross-field validation
            $(document).on('blur', '.b2bsk-quantity-row input[type="number"]', this.validateGroup);
            
            // Help with step quantity calculation
            $(document).on('change', '[id*="_b2bsk_step_qty_"]', this.updateStepHints);
        },
        
        /**
         * Validate individual field
         */
        validateField: function() {
            var $field = $(this);
            var value = parseInt($field.val());
            var $wrapper = $field.closest('.form-field');
            
            // Remove existing error states
            $wrapper.removeClass('error').find('.error-message').remove();
            
            // Basic validation
            if (value < 0) {
                $wrapper.addClass('error')
                    .append('<span class="error-message">Value must be positive</span>');
                return false;
            }
            
            return true;
        },
        
        /**
         * Validate quantity group logic
         */
        validateGroup: function() {
            var $field = $(this);
            var $group = $field.closest('.b2bsk-quantity-rules-group');
            var groupId = $group.find('[id*="_min_qty_"]').attr('id').match(/_(\d+)$/)[1];
            
            var minQty = parseInt($group.find('[id*="_min_qty_' + groupId + '"]').val()) || 0;
            var maxQty = parseInt($group.find('[id*="_max_qty_' + groupId + '"]').val()) || 0;
            var stepQty = parseInt($group.find('[id*="_step_qty_' + groupId + '"]').val()) || 0;
            
            // Clear existing group errors
            $group.find('.form-field').removeClass('error').find('.error-message').remove();
            
            // Validate min vs max
            if (minQty > 0 && maxQty > 0 && minQty > maxQty) {
                $group.find('[id*="_max_qty_' + groupId + '"]').closest('.form-field')
                    .addClass('error')
                    .append('<span class="error-message">Max must be greater than min</span>');
            }
            
            // Validate step compatibility
            if (stepQty > 0 && minQty > 0 && minQty % stepQty !== 0) {
                $group.find('[id*="_min_qty_' + groupId + '"]').closest('.form-field')
                    .addClass('error')
                    .append('<span class="error-message">Min quantity should be compatible with step</span>');
            }
            
            if (stepQty > 0 && maxQty > 0 && maxQty % stepQty !== 0) {
                $group.find('[id*="_max_qty_' + groupId + '"]').closest('.form-field')
                    .addClass('error')
                    .append('<span class="error-message">Max quantity should be compatible with step</span>');
            }
        },
        
        /**
         * Update step quantity hints
         */
        updateStepHints: function() {
            var $field = $(this);
            var stepValue = parseInt($field.val());
            var $group = $field.closest('.b2bsk-quantity-rules-group');
            
            if (stepValue > 0) {
                var hint = 'Customers can order in multiples of ' + stepValue + ' (e.g., ' + stepValue + ', ' + (stepValue * 2) + ', ' + (stepValue * 3) + ')';
                
                // Remove existing hints
                $group.find('.step-hint').remove();
                
                // Add new hint
                $field.closest('.form-field').append('<div class="step-hint" style="font-size: 11px; color: #646970; margin-top: 4px;">' + hint + '</div>');
            } else {
                $group.find('.step-hint').remove();
            }
        },
        
        /**
         * Validate on page load
         */
        validateOnLoad: function() {
            $('.b2bsk-quantity-row input[type="number"]').each(function() {
                if ($(this).val()) {
                    B2BSKQuantityRules.validateGroup.call(this);
                }
            });
        },
        
        /**
         * Show/hide quantity rules panel based on product type
         */
        togglePanelVisibility: function() {
            var productType = $('#product-type').val();
            var $panel = $('#b2bsk_quantity_rules_data');
            
            // Hide for variable products (rules should be set on variations)
            if (productType === 'variable') {
                $panel.hide();
            } else {
                $panel.show();
            }
        }
    };
    
    /**
     * Initialize when document is ready
     */
    $(document).ready(function() {
        // Only initialize on product edit pages
        if ($('#woocommerce-product-data').length > 0) {
            B2BSKQuantityRules.init();
            
            // Handle product type changes
            $(document).on('change', '#product-type', B2BSKQuantityRules.togglePanelVisibility);
            B2BSKQuantityRules.togglePanelVisibility();
        }
    });
    
    /**
     * Expose to global scope for external access
     */
    window.B2BSKQuantityRules = B2BSKQuantityRules;
    
})(jQuery);
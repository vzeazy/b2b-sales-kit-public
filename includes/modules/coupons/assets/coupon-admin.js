/**
 * B2B Sales Kit Coupon Admin JavaScript
 */
(function($) {
    'use strict';

    $(document).ready(function() {
        
        // Add group amount row
        $('#add-group-amount').on('click', function() {
            addGroupAmountRow();
        });

        // Remove group amount row
        $(document).on('click', '.remove-group-amount', function() {
            $(this).closest('.b2bsk-group-amount-row').remove();
            reindexGroupAmountRows();
        });

        // Initialize help text
        initializeHelpText();
    });

    function addGroupAmountRow() {
        var $container = $('#b2bsk-group-amounts-list');
        var index = $container.find('.b2bsk-group-amount-row').length;
        
        var rowHtml = '<div class="b2bsk-group-amount-row" data-index="' + index + '">' +
            '<select name="b2b_sales_kit_coupon_group_amounts[' + index + '][group_id]" class="group-select">' +
                '<option value="">Select Group...</option>' +
                getGroupOptions() +
            '</select>' +
            '<input type="number" name="b2b_sales_kit_coupon_group_amounts[' + index + '][amount]" placeholder="Amount" step="0.01" min="0" />' +
            '<button type="button" class="button remove-group-amount">Remove</button>' +
        '</div>';
        
        $container.append(rowHtml);
    }

    function getGroupOptions() {
        // Get existing group options from the first select if available
        var $existingSelect = $('.group-select').first();
        if ($existingSelect.length) {
            return $existingSelect.html().replace(/<option[^>]*selected[^>]*>/g, '<option>');
        }
        return '';
    }

    function reindexGroupAmountRows() {
        $('#b2bsk-group-amounts-list .b2bsk-group-amount-row').each(function(index) {
            var $row = $(this);
            $row.attr('data-index', index);
            
            $row.find('select').attr('name', 'b2b_sales_kit_coupon_group_amounts[' + index + '][group_id]');
            $row.find('input[type="number"]').attr('name', 'b2b_sales_kit_coupon_group_amounts[' + index + '][amount]');
        });
    }

    function initializeHelpText() {
        // Add styling to help sections
        $('.b2bsk-allowed-options-help').css({
            'background': '#f9f9f9',
            'border': '1px solid #ddd',
            'border-radius': '4px',
            'padding': '15px',
            'margin-top': '10px'
        });

        $('.b2bsk-allowed-options-help ul').css({
            'margin': '10px 0',
            'padding-left': '20px'
        });

        $('.b2bsk-allowed-options-help code').css({
            'background': '#f1f1f1',
            'padding': '2px 4px',
            'border-radius': '3px',
            'font-family': 'monospace',
            'font-size': '12px'
        });
    }

})(jQuery);
/**
 * Dynamic Rules Public JavaScript
 */
(function($) {
    'use strict';

    $(document).ready(function() {
        
        // Handle quantity changes for tiered pricing
        $(document).on('change', '.qty, input[name="quantity"]', function() {
            updateTieredPricing();
        });

        // Handle variation changes
        $(document).on('found_variation', function(event, variation) {
            updateVariationTieredPricing(variation);
        });

        // Initialize tiered pricing on page load
        updateTieredPricing();
    });

    function updateTieredPricing() {
        var $quantityInput = $('.qty, input[name="quantity"]').first();
        var quantity = parseInt($quantityInput.val()) || 1;
        
        // Update tiered pricing table highlighting
        $('.b2bsk-tiered-pricing-table .shop_table tbody tr').each(function() {
            var $row = $(this);
            var tierQuantity = parseInt($row.find('td:first').text()) || 0;
            
            if (quantity >= tierQuantity) {
                $row.addClass('active-tier');
            } else {
                $row.removeClass('active-tier');
            }
        });

        // Show next tier information
        showNextTierInfo(quantity);
    }

    function updateVariationTieredPricing(variation) {
        // Handle variation-specific tiered pricing
        if (variation.b2bsk_tiered_pricing) {
            updateTieredPricingTable(variation.b2bsk_tiered_pricing);
        }
    }

    function showNextTierInfo(currentQuantity) {
        var nextTier = findNextTier(currentQuantity);
        
        if (nextTier) {
            var quantityNeeded = nextTier.quantity - currentQuantity;
            var message = 'Add ' + quantityNeeded + ' more items to get ' + nextTier.savings + '% off!';
            
            if (!$('.b2bsk-next-tier-info').length) {
                $('.single_add_to_cart_button').before(
                    '<div class="b2bsk-next-tier-info">' + message + '</div>'
                );
            } else {
                $('.b2bsk-next-tier-info').text(message);
            }
        } else {
            $('.b2bsk-next-tier-info').remove();
        }
    }

    function findNextTier(currentQuantity) {
        var nextTier = null;
        
        $('.b2bsk-tiered-pricing-table .shop_table tbody tr').each(function() {
            var $row = $(this);
            var tierQuantity = parseInt($row.find('td:first').text()) || 0;
            var savings = parseFloat($row.find('td:last').text()) || 0;
            
            if (tierQuantity > currentQuantity) {
                if (!nextTier || tierQuantity < nextTier.quantity) {
                    nextTier = {
                        quantity: tierQuantity,
                        savings: savings
                    };
                }
            }
        });
        
        return nextTier;
    }

    function updateTieredPricingTable(tierData) {
        var $table = $('.b2bsk-tiered-pricing-table .shop_table tbody');
        
        if (!$table.length) {
            return;
        }
        
        $table.empty();
        
        $.each(tierData, function(index, tier) {
            var row = '<tr>' +
                '<td>' + tier.quantity + '+</td>' +
                '<td>' + tier.price_html + '</td>' +
                '<td>' + tier.savings + '%</td>' +
            '</tr>';
            
            $table.append(row);
        });
    }

    // Add CSS for active tier highlighting
    $('<style>')
        .prop('type', 'text/css')
        .html(
            '.b2bsk-tiered-pricing-table .shop_table tbody tr.active-tier {' +
                'background-color: #e8f5e8 !important;' +
                'border-left: 3px solid #4caf50;' +
            '}' +
            '.b2bsk-next-tier-info {' +
                'background: #fff3cd;' +
                'border: 1px solid #ffeaa7;' +
                'color: #856404;' +
                'padding: 10px;' +
                'margin: 10px 0;' +
                'border-radius: 4px;' +
                'font-size: 14px;' +
                'text-align: center;' +
            '}'
        )
        .appendTo('head');

})(jQuery);
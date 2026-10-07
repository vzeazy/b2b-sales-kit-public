/**
 * B2B Sales Kit WCML Bridge Admin JavaScript
 *
 * Handles the UI toggling for multi-currency B2B pricing fields
 * in the WordPress admin area.
 */
(function($) {
    'use strict';

    $(document).ready(function() {
        // Handle simple product custom prices toggle
        $('#_wcml_custom_prices_status').on('change', function() {
            if ($(this).is(':checked')) {
                $('#b2b-multi-currency-prices').show();
            } else {
                $('#b2b-multi-currency-prices').hide();
            }
        }).trigger('change');

        // Handle variable product custom prices toggle
        $(document).on('change', '.wcml_custom_prices_status', function() {
            var $container = $(this).closest('.woocommerce_variation');
            var $b2bFields = $container.find('.b2b-multi-currency-variation-prices');
            
            if ($(this).is(':checked')) {
                $b2bFields.show();
            } else {
                $b2bFields.hide();
            }
        });

        // Initialize state for any existing variable products
        $('.wcml_custom_prices_status').each(function() {
            var $container = $(this).closest('.woocommerce_variation');
            var $b2bFields = $container.find('.b2b-multi-currency-variation-prices');
            
            if ($(this).is(':checked')) {
                $b2bFields.show();
            } else {
                $b2bFields.hide();
            }
        });

        // Handle dynamically added variations
        $(document).on('woocommerce_variations_loaded', function() {
            $('.wcml_custom_prices_status').each(function() {
                var $container = $(this).closest('.woocommerce_variation');
                var $b2bFields = $container.find('.b2b-multi-currency-variation-prices');
                
                if ($(this).is(':checked')) {
                    $b2bFields.show();
                } else {
                    $b2bFields.hide();
                }
            });
        });
    });

})(jQuery);
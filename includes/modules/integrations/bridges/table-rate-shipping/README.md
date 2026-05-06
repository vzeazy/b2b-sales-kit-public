# B2BAmigo Table Rate Shipping Integration

This bridge provides seamless integration between B2BAmigo and popular table rate shipping plugins for WooCommerce, enabling B2B-specific shipping rates based on customer groups.

## Features

- **Group-Based Shipping Rates**: Different shipping rates for different B2B customer groups
- **Rate Modifiers**: Apply percentage discounts, fixed adjustments, or multiplication factors
- **Free Shipping Thresholds**: Set custom free shipping thresholds per group
- **Min/Max Cost Limits**: Control the final shipping cost with minimum and maximum boundaries
- **Zone-Specific Configuration**: Configure B2B rates per shipping zone
- **Multiple Plugin Support**: Works with both WooCommerce Table Rate Shipping and Flexible Shipping

## Supported Plugins

### Primary: Table Rate Shipping for WooCommerce
- **Developer**: WooCommerce
- **Plugin Class**: `WC_Shipping_Table_Rate`
- **Compatibility**: Full integration with all features

### Secondary: Flexible Shipping
- **Developer**: WP Desk
- **Plugin Class**: `WPDesk\FS\TableRate\ShippingMethod\SingleShippingMethod`
- **Compatibility**: Full integration with all features

## Installation

1. Ensure B2BAmigo is installed and activated
2. Install and activate one of the supported table rate shipping plugins
3. The integration will automatically detect and activate when a compatible plugin is found
4. Navigate to B2BAmigo → Integrations to verify the bridge is active

## Configuration

### Global Settings

1. Go to **B2BAmigo → Settings → Shipping** (when available)
2. Enable group-based shipping modifications
3. Configure default behaviors

### Per-Method Configuration

1. Navigate to **WooCommerce → Settings → Shipping**
2. Edit any table rate shipping method
3. Enable "B2B Group Settings" checkbox
4. Configure rates for each B2B group:
   - **Rate Modifier**: Percentage (-100 to 100), Fixed amount, or Multiplication factor
   - **Free Shipping Threshold**: Order total for free shipping
   - **Min/Max Cost**: Limits for the final shipping cost
   - **Enabled**: Toggle to activate group-specific rates

### Group-Level Defaults

1. Edit any B2B group (B2BAmigo → Groups)
2. Find the "Shipping Settings" meta box
3. Set default modifiers and thresholds that apply to all shipping methods

## Rate Calculation

The integration modifies shipping rates in the following order:

1. **Base Rate**: Original rate from the table rate configuration
2. **Group Modifier**: Applied based on the modifier type:
   - Percentage: `base_rate * (1 + percentage/100)`
   - Fixed: `base_rate + fixed_amount`
   - Multiply: `base_rate * multiplier`
3. **Free Shipping Check**: If order total exceeds threshold, rate becomes 0
4. **Min/Max Limits**: Final rate is constrained to configured limits

## Developer Information

### Hooks and Filters

```php
// Modify rates after B2B calculations
add_filter( 'b2bamigo_table_rate_modified_rates', function( $modified_rates, $original_rates, $b2b_context, $package ) {
    // Custom rate modifications
    return $modified_rates;
}, 10, 4 );

// Modify query arguments for WooCommerce Table Rate
add_filter( 'b2bamigo_table_rate_query_args', function( $query_args, $b2b_context, $method ) {
    // Modify query before rates are fetched
    return $query_args;
}, 10, 3 );

// Customize shipping savings display
add_filter( 'b2bamigo_shipping_savings_display', function( $savings, $original_cost, $modified_cost, $group_id ) {
    // Customize savings message
    return $savings;
}, 10, 4 );
```

### Helper Functions

```php
// Check if shipping method is available for group
B2BAmigo_Helper::is_shipping_method_available_for_group( $method_id, $instance_id, $group_id );

// Get group shipping settings
B2BAmigo_Helper::get_group_shipping_settings( $group_id );

// Clear all shipping caches
B2BAmigo_Helper::clear_shipping_caches();
```

### Data Structure

Group shipping settings are stored as post meta:
```php
'_b2bamigo_shipping_settings' => array(
    'default_modifier' => array(
        'type' => 'percentage',
        'value' => -10
    ),
    'free_shipping_threshold' => 100,
    'methods' => array(
        'table_rate:5' => array(
            'enabled' => true,
            'modifier' => array(
                'type' => 'percentage',
                'value' => -15
            ),
            'free_shipping_threshold' => 75,
            'min_cost' => 0,
            'max_cost' => 50
        )
    )
)
```

## Troubleshooting

### Bridge Not Activating
1. Verify a supported table rate plugin is installed and activated
2. Check B2BAmigo → Integrations to see if the bridge is listed
3. Ensure the Integrations module is active in B2BAmigo → Modules

### Rates Not Changing
1. Clear all caches (WooCommerce and browser)
2. Verify B2B Group Settings are enabled for the shipping method
3. Check that the user is assigned to a B2B group
4. Ensure the group has enabled status for that shipping method

### Performance Issues
1. The integration uses transient caching for group settings
2. Clear transients if settings aren't updating: `B2BAmigo_Helper::clear_shipping_caches()`
3. Large numbers of shipping rules may impact checkout performance

## Changelog

### Version 1.0.0
- Initial release
- Support for WooCommerce Table Rate Shipping
- Support for Flexible Shipping
- Group-based rate modifications
- Admin UI integration
- Caching system
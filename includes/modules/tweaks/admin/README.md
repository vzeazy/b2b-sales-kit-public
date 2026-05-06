# Admin Order Duplication Tweak

## Overview

The Admin Order Duplication tweak provides powerful one-click order duplication functionality specifically designed for B2B scenarios. This feature enables store administrators to quickly create exact copies of existing orders, significantly improving productivity when dealing with repeat orders, templates, or bulk processing.

## Key Features

### Core Functionality
- **One-click duplication** from order list and edit pages
- **HPOS (High Performance Order Storage) compatible** - uses WooCommerce CRUD API exclusively
- **Complete order copying** including items, fees, shipping, coupons, and customer information
- **Configurable settings** for customizing duplication behavior
- **Bulk duplication support** (optional) for processing multiple orders
- **Admin UI integration** with native WooCommerce interface

### Security & Validation
- **Capability checks** - only users with `edit_shop_orders` permission can duplicate
- **Nonce verification** for all AJAX requests
- **Input sanitization** and validation throughout
- **Comprehensive error handling** and logging

### Tracking & Auditing
- **Order notes** indicating duplication source and date
- **Meta data tracking** linking duplicated orders to originals
- **User tracking** recording who performed the duplication
- **Admin notices** for success/failure feedback

## Installation & Activation

1. The tweak is automatically registered when the Tweaks Module is active
2. Navigate to **WooCommerce > Settings > B2B Sales Kit > Tweaks**
3. Enable the **Admin Order Duplication** tweak
4. Configure settings as needed
5. The duplication functionality will immediately become available

## Usage

### From Order List Page
1. Go to **WooCommerce > Orders**
2. Find the order you want to duplicate
3. Click the **Duplicate** action in the order actions column
4. Confirm the duplication when prompted
5. You'll be redirected to edit the new duplicated order

### From Order Edit Page
1. Open any order for editing
2. In the **Order Actions** dropdown, select **Duplicate Order**
3. Click **Update** to process the duplication
4. A success notice will appear with a link to the new order

### Bulk Duplication (if enabled)
1. Go to **WooCommerce > Orders**
2. Select multiple orders using checkboxes
3. Choose **Duplicate Orders** from the bulk actions dropdown
4. Click **Apply** to duplicate all selected orders
5. View the summary of successful and failed duplications

## Configuration Settings

### New Order Status
- **Default**: `pending`
- **Description**: The status assigned to newly duplicated orders
- **Options**: All available WooCommerce order statuses

### Copy Order Notes
- **Default**: `no`
- **Description**: Include existing customer and internal notes in duplicated orders

### Reduce Stock on Duplication
- **Default**: `no`
- **Description**: Automatically reduce product stock levels when duplicating orders
- **Note**: Use with caution as this affects inventory immediately

### Copy Custom Meta Data
- **Default**: `yes`
- **Description**: Include custom meta data from the original order (excludes payment and system meta)

### Add Duplication Note
- **Default**: `yes`
- **Description**: Add an order note indicating the order was duplicated and referencing the source order

### Enable Bulk Duplication
- **Default**: `no`
- **Description**: Add bulk duplication functionality to the orders list page

### Duplicate Applied Coupons
- **Default**: `yes`
- **Description**: Include coupons from the original order in the duplicated order

### Copy Shipping Items
- **Default**: `yes`
- **Description**: Include shipping methods and costs from the original order

### Copy Fee Items
- **Default**: `yes`
- **Description**: Include fee items (handling fees, payment fees, etc.) from the original order

### Excluded Meta Keys
- **Default**: Payment and system meta keys
- **Description**: Meta keys to exclude from duplication (one per line)
- **Note**: Payment and system meta are automatically excluded regardless of this setting

## Technical Implementation

### HPOS Compatibility
The tweak is fully compatible with WooCommerce's High Performance Order Storage (HPOS) by:
- Using `wc_get_order()` and `wc_create_order()` functions exclusively
- Leveraging WooCommerce CRUD API (`WC_Order`, `WC_Order_Item_Product`, etc.)
- Avoiding direct database queries or post meta manipulation
- Supporting both traditional post-based and HPOS storage methods

### Order Duplication Process
1. **Create new order** using `wc_create_order()`
2. **Copy customer data** (billing/shipping addresses, customer ID)
3. **Copy order items** (products, shipping, fees, coupons)
4. **Copy meta data** (excluding payment and system meta)
5. **Copy order notes** (if enabled)
6. **Set order status** and calculate totals
7. **Add tracking meta** and duplication notes
8. **Handle stock reduction** (if enabled)

### Excluded Meta Keys
The following meta keys are automatically excluded from duplication:
- Payment-related: `_payment_method`, `_transaction_id`, `_paid_date`, etc.
- System-specific: `_order_key`, `_order_number`, `_completed_date`, etc.
- Attribution data: WooCommerce order attribution meta
- Third-party payment gateways: Stripe, PayPal, etc.

## Hooks & Filters

### Actions
- `b2bsk_order_duplicated` - Fired after successful order duplication
  - Parameters: `$new_order`, `$original_order`

### Filters
- `b2bsk_order_duplication_excluded_meta_keys` - Modify excluded meta keys
  - Parameters: `$excluded_keys` (array)

## Developer Notes

### Extending Functionality
```php
// Add custom logic after order duplication
add_action( 'b2bsk_order_duplicated', 'custom_post_duplication_logic', 10, 2 );
function custom_post_duplication_logic( $new_order, $original_order ) {
    // Custom logic here
    $new_order->add_order_note( 'Custom processing completed.' );
}

// Exclude additional meta keys
add_filter( 'b2bsk_order_duplication_excluded_meta_keys', 'exclude_custom_meta' );
function exclude_custom_meta( $excluded_keys ) {
    $excluded_keys[] = '_my_custom_meta_key';
    return $excluded_keys;
}
```

### Performance Considerations
- Order duplication is memory-intensive for orders with many items
- Large orders (100+ items) may require increased PHP memory limits
- Stock reduction operations can be slow for high-volume products
- Consider enabling object caching for better performance

### Error Handling
- All errors are logged using the tweak's logging system
- Failed duplications return `false` and preserve original order
- AJAX errors display user-friendly messages
- Bulk operations continue processing even if individual orders fail

## Troubleshooting

### Common Issues

**Duplication fails silently**
- Check PHP error logs for detailed error messages
- Verify user has `edit_shop_orders` capability
- Ensure sufficient PHP memory limit (256MB+ recommended)

**Stock levels incorrect after duplication**
- Check "Reduce Stock on Duplication" setting
- Verify product stock management is enabled
- Review WooCommerce stock status after duplication

**Missing order items or data**
- Check excluded meta keys setting
- Verify original order data integrity
- Review order item types being copied

**Bulk duplication not available**
- Enable "Enable Bulk Duplication" setting
- Clear browser cache and try again
- Check user permissions

### Debug Mode
Enable WordPress debug logging to see detailed duplication logs:
```php
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
```

Logs will appear in `/wp-content/debug.log` with the prefix "B2B Sales Kit Tweak [admin_order_duplication]".

## Support

For technical support or feature requests related to the Admin Order Duplication tweak, please refer to the main B2B Sales Kit documentation or contact the development team.
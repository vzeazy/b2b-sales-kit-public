<?php
/**
 * Rule Type Selector View
 * WordPress-native card-based interface for selecting dynamic rule types
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/DynamicRules/Admin/Views
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Render the enhanced rule type selector
 *
 * @param string $current_rule_type Current selected rule type
 * @param int $post_id Current post ID
 */
function b2bsk_render_rule_type_selector( $current_rule_type = '', $post_id = 0 ) {
    // Define rule type categories with WordPress-native styling
    $rule_categories = array(
        'product_discounts' => array(
            'title' => __( 'Product Discounts', 'b2b-sales-kit' ),
            'icon' => 'tag',
            'description' => __( 'Apply discounts to specific products or product groups', 'b2b-sales-kit' ),
	            'rules' => array(
                'discount_percentage' => array(
                    'title' => __( 'Percentage Discount', 'b2b-sales-kit' ),
                    'description' => __( 'Apply a percentage discount (e.g., 10% off)', 'b2b-sales-kit' ),
                    'icon' => 'chart-pie',
                    'example' => __( 'Example: 15% off all B2B purchases', 'b2b-sales-kit' )
                ),
                'discount_amount' => array(
                    'title' => __( 'Fixed Amount Discount', 'b2b-sales-kit' ),
                    'description' => __( 'Apply a fixed dollar amount discount', 'b2b-sales-kit' ),
                    'icon' => 'money-alt',
                    'example' => __( 'Example: $5 off each product', 'b2b-sales-kit' )
                ),
	                'fixed_price' => array(
	                    'title' => __( 'Fixed Price', 'b2b-sales-kit' ),
	                    'description' => __( 'Set a specific price regardless of original cost', 'b2b-sales-kit' ),
	                    'icon' => 'admin-settings',
	                    'example' => __( 'Example: Set wholesale price to $19.99', 'b2b-sales-kit' )
	                ),
	                'meta_or_discount' => array(
	                    'title' => __( 'Meta Price or Discount', 'b2b-sales-kit' ),
	                    'description' => __( 'Use product meta price if available, otherwise apply a fallback discount', 'b2b-sales-kit' ),
	                    'icon' => 'database',
	                    'example' => __( 'Example: Read custom ERP price, else apply 10% off', 'b2b-sales-kit' )
	                ),
	                'raise_price' => array(
	                    'title' => __( 'Price Increase', 'b2b-sales-kit' ),
	                    'description' => __( 'Increase price by a percentage', 'b2b-sales-kit' ),
                    'icon' => 'arrow-up-alt',
                    'example' => __( 'Example: 5% markup for small orders', 'b2b-sales-kit' )
                )
            )
        ),
        'cart_rules' => array(
            'title' => __( 'Cart-Level Rules', 'b2b-sales-kit' ),
            'icon' => 'cart',
            'description' => __( 'Apply rules to the entire shopping cart', 'b2b-sales-kit' ),
            'rules' => array(
                'cart_discount_percentage' => array(
                    'title' => __( 'Cart Percentage Discount', 'b2b-sales-kit' ),
                    'description' => __( 'Apply percentage discount to entire cart', 'b2b-sales-kit' ),
                    'icon' => 'cart',
                    'example' => __( 'Example: 10% off orders over $500', 'b2b-sales-kit' )
                ),
                'cart_discount_amount' => array(
                    'title' => __( 'Cart Fixed Discount', 'b2b-sales-kit' ),
                    'description' => __( 'Apply fixed amount discount to cart total', 'b2b-sales-kit' ),
                    'icon' => 'money-alt',
                    'example' => __( 'Example: $50 off large orders', 'b2b-sales-kit' )
                ),
                'free_shipping' => array(
                    'title' => __( 'Free Shipping', 'b2b-sales-kit' ),
                    'description' => __( 'Provide free shipping for qualifying orders', 'b2b-sales-kit' ),
                    'icon' => 'cart',
                    'example' => __( 'Example: Free shipping for B2B customers', 'b2b-sales-kit' )
                )
            )
        ),
        'order_requirements' => array(
            'title' => __( 'Order Requirements', 'b2b-sales-kit' ),
            'icon' => 'list-view',
            'description' => __( 'Set minimum and maximum order constraints', 'b2b-sales-kit' ),
            'rules' => array(
                'min_order_qty' => array(
                    'title' => __( 'Minimum Order Quantity', 'b2b-sales-kit' ),
                    'description' => __( 'Require minimum number of items', 'b2b-sales-kit' ),
                    'icon' => 'arrow-down',
                    'example' => __( 'Example: Minimum 12 units per order', 'b2b-sales-kit' )
                ),
                'max_order_qty' => array(
                    'title' => __( 'Maximum Order Quantity', 'b2b-sales-kit' ),
                    'description' => __( 'Limit maximum number of items', 'b2b-sales-kit' ),
                    'icon' => 'arrow-up',
                    'example' => __( 'Example: Maximum 100 units per order', 'b2b-sales-kit' )
                ),
                'min_order_value' => array(
                    'title' => __( 'Minimum Order Value', 'b2b-sales-kit' ),
                    'description' => __( 'Require minimum dollar amount', 'b2b-sales-kit' ),
                    'icon' => 'money',
                    'example' => __( 'Example: Minimum $250 order value', 'b2b-sales-kit' )
                ),
                'max_order_value' => array(
                    'title' => __( 'Maximum Order Value', 'b2b-sales-kit' ),
                    'description' => __( 'Limit maximum dollar amount', 'b2b-sales-kit' ),
                    'icon' => 'money',
                    'example' => __( 'Example: Maximum $5000 per order', 'b2b-sales-kit' )
                )
            )
        ),
        'advanced_rules' => array(
            'title' => __( 'Advanced Rules', 'b2b-sales-kit' ),
            'icon' => 'admin-tools',
            'description' => __( 'Complex pricing and ordering rules', 'b2b-sales-kit' ),
            'rules' => array(
                'bogo' => array(
                    'title' => __( 'Buy One Get One (BOGO)', 'b2b-sales-kit' ),
                    'description' => __( 'Special promotional pricing structure', 'b2b-sales-kit' ),
                    'icon' => 'plus',
                    'example' => __( 'Example: Buy 2 get 1 free', 'b2b-sales-kit' )
                ),
                'required_multiple' => array(
                    'title' => __( 'Required Multiple', 'b2b-sales-kit' ),
                    'description' => __( 'Force orders in specific quantities', 'b2b-sales-kit' ),
                    'icon' => 'admin-multisite',
                    'example' => __( 'Example: Must order in multiples of 6', 'b2b-sales-kit' )
                )
            )
        )
    );

    // Define quick preset configurations
    $quick_presets = array(
        'b2b_discount' => array(
            'title' => __( 'B2B Customer Discount', 'b2b-sales-kit' ),
            'icon' => 'groups',
            'rule_type' => 'discount_percentage',
            'settings' => array(
                'rule_value' => '10',
                'applies_to_type' => 'all_products',
                'applies_to_who_type' => 'b2b_users'
            )
        ),
        'category_sale' => array(
            'title' => __( 'Category Sale', 'b2b-sales-kit' ),
            'icon' => 'category',
            'rule_type' => 'discount_percentage',
            'settings' => array(
                'rule_value' => '15',
                'applies_to_type' => 'categories',
                'applies_to_who_type' => 'all_users'
            )
        ),
        'minimum_order' => array(
            'title' => __( 'Minimum Order Requirement', 'b2b-sales-kit' ),
            'icon' => 'arrow-down',
            'rule_type' => 'min_order_value',
            'settings' => array(
                'rule_value' => '100',
                'applies_to_type' => 'all_products',
                'applies_to_who_type' => 'b2b_users'
            )
        )
    );

    ?>
    <div class="b2bsk-rule-editor">
        <div class="rule-type-selector-wrapper" id="rule-type-selector-wrapper">
            
            <!-- Selected Rule Type Display (Hidden initially) -->
            <div class="selected-rule-type" id="selected-rule-type">
                <div class="selected-rule-type-header">
                    <h4 class="selected-rule-type-title" id="selected-rule-type-title">
                        <span class="dashicons dashicons-tag"></span>
                        <span id="selected-rule-type-name"><?php esc_html_e( 'Selected Rule Type', 'b2b-sales-kit' ); ?></span>
                    </h4>
                    <button type="button" class="change-rule-type" id="change-rule-type">
                        <?php esc_html_e( 'Change Rule Type', 'b2b-sales-kit' ); ?>
                    </button>
                </div>
                <p class="selected-rule-type-description" id="selected-rule-type-description">
                    <?php esc_html_e( 'Rule type description will appear here.', 'b2b-sales-kit' ); ?>
                </p>
            </div>

            <!-- Quick Presets -->
            <div class="preset-buttons" id="preset-buttons">
                <h4><?php esc_html_e( 'Quick Start Templates', 'b2b-sales-kit' ); ?></h4>
                <div class="preset-button-group">
                    <?php foreach ( $quick_presets as $preset_id => $preset ) : ?>
                        <button type="button" 
                                class="preset-button" 
                                data-preset="<?php echo esc_attr( $preset_id ); ?>"
                                data-rule-type="<?php echo esc_attr( $preset['rule_type'] ); ?>"
                                data-settings="<?php echo esc_attr( wp_json_encode( $preset['settings'] ) ); ?>"
                                title="<?php echo esc_attr( $preset['title'] ); ?>">
                            <span class="dashicons dashicons-<?php echo esc_attr( $preset['icon'] ); ?>"></span>
                            <?php echo esc_html( $preset['title'] ); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Rule Type Grid -->
            <div class="b2bsk-rule-type-grid" id="rule-type-grid">
                <?php foreach ( $rule_categories as $category_id => $category ) : ?>
                    <div class="rule-type-category">
                        <h3>
                            <span class="dashicons dashicons-<?php echo esc_attr( $category['icon'] ); ?>"></span>
                            <?php echo esc_html( $category['title'] ); ?>
                        </h3>
                        <div class="rule-type-cards">
                            <?php foreach ( $category['rules'] as $rule_type => $rule ) : ?>
                                <div class="rule-type-card <?php echo $current_rule_type === $rule_type ? 'selected' : ''; ?>" 
                                     data-rule-type="<?php echo esc_attr( $rule_type ); ?>"
                                     data-rule-title="<?php echo esc_attr( $rule['title'] ); ?>"
                                     data-rule-description="<?php echo esc_attr( $rule['description'] ); ?>"
                                     data-rule-example="<?php echo esc_attr( $rule['example'] ); ?>"
                                     data-rule-icon="<?php echo esc_attr( $rule['icon'] ); ?>">
                                    <span class="rule-type-card-icon dashicons dashicons-<?php echo esc_attr( $rule['icon'] ); ?>"></span>
                                    <div class="rule-type-card-content">
                                        <h4 class="rule-type-card-title"><?php echo esc_html( $rule['title'] ); ?></h4>
                                        <p class="rule-type-card-description"><?php echo esc_html( $rule['description'] ); ?></p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Hidden original dropdown for form submission -->
        <div class="b2bsk-rule-type-dropdown">
            <select name="b2bsk_rule_type" id="b2bsk_rule_type" style="display: none;">
                <option value=""><?php esc_html_e( 'Select rule type...', 'b2b-sales-kit' ); ?></option>
                <optgroup label="<?php esc_attr_e( 'Pricing', 'b2b-sales-kit' ); ?>">
                    <option value="discount_amount" <?php selected( $current_rule_type, 'discount_amount' ); ?>><?php esc_html_e( 'Discount Amount', 'b2b-sales-kit' ); ?></option>
                    <option value="discount_percentage" <?php selected( $current_rule_type, 'discount_percentage' ); ?>><?php esc_html_e( 'Discount Percentage', 'b2b-sales-kit' ); ?></option>
                    <option value="raise_price" <?php selected( $current_rule_type, 'raise_price' ); ?>><?php esc_html_e( 'Raise Price (Percentage)', 'b2b-sales-kit' ); ?></option>
	                    <option value="fixed_price" <?php selected( $current_rule_type, 'fixed_price' ); ?>><?php esc_html_e( 'Fixed Price', 'b2b-sales-kit' ); ?></option>
	                    <option value="meta_or_discount" <?php selected( $current_rule_type, 'meta_or_discount' ); ?>><?php esc_html_e( 'Meta Price or Discount', 'b2b-sales-kit' ); ?></option>
	                    <option value="bogo" <?php selected( $current_rule_type, 'bogo' ); ?>><?php esc_html_e( 'Buy One Get One (BOGO)', 'b2b-sales-kit' ); ?></option>
	                </optgroup>
                <optgroup label="<?php esc_attr_e( 'Cart Discounts', 'b2b-sales-kit' ); ?>">
                    <option value="cart_discount_percentage" <?php selected( $current_rule_type, 'cart_discount_percentage' ); ?>><?php esc_html_e( 'Cart Discount (Percentage)', 'b2b-sales-kit' ); ?></option>
                    <option value="cart_discount_amount" <?php selected( $current_rule_type, 'cart_discount_amount' ); ?>><?php esc_html_e( 'Cart Discount (Fixed Amount)', 'b2b-sales-kit' ); ?></option>
                </optgroup>
                <optgroup label="<?php esc_attr_e( 'Order Rules', 'b2b-sales-kit' ); ?>">
                    <option value="free_shipping" <?php selected( $current_rule_type, 'free_shipping' ); ?>><?php esc_html_e( 'Free Shipping', 'b2b-sales-kit' ); ?></option>
                    <option value="min_order_qty" <?php selected( $current_rule_type, 'min_order_qty' ); ?>><?php esc_html_e( 'Minimum Order (Quantity)', 'b2b-sales-kit' ); ?></option>
                    <option value="min_order_value" <?php selected( $current_rule_type, 'min_order_value' ); ?>><?php esc_html_e( 'Minimum Order (Value)', 'b2b-sales-kit' ); ?></option>
                    <option value="max_order_qty" <?php selected( $current_rule_type, 'max_order_qty' ); ?>><?php esc_html_e( 'Maximum Order (Quantity)', 'b2b-sales-kit' ); ?></option>
                    <option value="max_order_value" <?php selected( $current_rule_type, 'max_order_value' ); ?>><?php esc_html_e( 'Maximum Order (Value)', 'b2b-sales-kit' ); ?></option>
                    <option value="required_multiple" <?php selected( $current_rule_type, 'required_multiple' ); ?>><?php esc_html_e( 'Required Multiple', 'b2b-sales-kit' ); ?></option>
                </optgroup>
            </select>
        </div>
    </div>

    <script type="text/javascript">
        // Initialize rule type selector on page load
        jQuery(document).ready(function($) {
            // If there's a current rule type, show it as selected
            var currentRuleType = '<?php echo esc_js( $current_rule_type ); ?>';
            if (currentRuleType) {
                var $selectedCard = $('.rule-type-card[data-rule-type="' + currentRuleType + '"]');
                if ($selectedCard.length) {
                    // Trigger the selection
                    $selectedCard.trigger('click');
                }
            }
        });
    </script>
    <?php
}
?>

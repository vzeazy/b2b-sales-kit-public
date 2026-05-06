<?php
/**
 * B2B Portal Unified Ordering Layout
 * 
 * Provides the two-column layout for Quick Order and Re-order tabs
 * with a persistent Live Order Summary sidebar
 * 
 * @package B2B Sales Kit
 * @version 1.0.0
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get the active tab
$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';

// Define tab headers
$tab_headers = array(
    'quickorder' => array(
        'title' => __( 'Quick Order Pad', 'b2b-sales-kit' ),
        'description' => __( 'Quickly find and add products to your order using our streamlined interface.', 'b2b-sales-kit' ),
    ),
    'reorder' => array(
        'title' => __( 'Re-order Pad', 'b2b-sales-kit' ),
        'description' => __( 'Easily reorder from your purchase history and manage your saved purchase lists.', 'b2b-sales-kit' ),
    ),
    'purchaselists' => array(
        'title' => __( 'Purchase Lists', 'b2b-sales-kit' ),
        'description' => __( 'Manage your saved purchase lists and quickly reorder your favorite products.', 'b2b-sales-kit' ),
    ),
);

?>

<!-- Unified Tab Header -->
<?php if ( isset( $tab_headers[ $active_tab ] ) ) : ?>
    <header class="b2bsk-tab-header">
        <h2><?php echo esc_html( $tab_headers[ $active_tab ]['title'] ); ?></h2>
        <p><?php echo esc_html( $tab_headers[ $active_tab ]['description'] ); ?></p>
    </header>
<?php endif; ?>

<div class="b2bsk-ordering-suite-container">
    <div class="ordering-suite-layout">
        <!-- Main Content Area -->
        <div class="ordering-main-content">
            <?php if ( $active_tab === 'quickorder' ) : ?>
                <!-- Quick Order Pad Content -->
                <div id="b2bsk-quick-order-root" 
                     data-external-order-manager="true"
                     class="quick-order-app-container"></div>
            <?php elseif ( $active_tab === 'reorder' ) : ?>
                <!-- Re-order Pad Content -->
                <?php do_action( 'b2bsk_portal_reorder_content' ); ?>
            <?php elseif ( $active_tab === 'purchaselists' ) : ?>
                <!-- Purchase Lists Content -->
                <?php do_action( 'b2bsk_portal_purchase_lists_content' ); ?>
            <?php endif; ?>
        </div>
        
        <!-- Live Order Summary Sidebar -->
        <div class="live-order-summary b2bsk-order-sidebar">
            <div class="b2bsk-order-summary">
                <div class="b2bsk-order-summary-header">
                    <h3 class="b2bsk-order-summary-title">
                        <?php esc_html_e( 'Order Summary', 'b2b-sales-kit' ); ?>
                    </h3>
                    <button
                        type="button"
                        class="b2bsk-clear-cart-btn"
                        id="clear-order-btn"
                        style="display: none;"
                        aria-label="<?php esc_attr_e( 'Clear all items from order', 'b2b-sales-kit' ); ?>"
                    >
                        <span class="dashicons dashicons-trash"></span>
                    </button>
                </div>
                
                <div class="b2bsk-order-summary-content">
                    <div class="b2bsk-empty-cart">
                        <div class="b2bsk-empty-cart-icon">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <circle cx="9" cy="21" r="1"></circle>
                                <circle cx="20" cy="21" r="1"></circle>
                                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                            </svg>
                        </div>
                        <p class="b2bsk-empty-cart-text">
                            <?php esc_html_e( 'Your order is empty', 'b2b-sales-kit' ); ?>
                        </p>
                        <p class="b2bsk-empty-cart-hint">
                            <?php esc_html_e( 'Add products to start building your order', 'b2b-sales-kit' ); ?>
                        </p>
                    </div>
                    
                    <!-- Cart items will be dynamically inserted here -->
                    <div class="b2bsk-cart-items" style="display: none;"></div>
                    
                    <!-- Cart totals will be dynamically inserted here -->
                    <div class="b2bsk-cart-totals" style="display: none;">
                        <div class="b2bsk-cart-summary-row">
                            <span class="summary-label"><?php esc_html_e( 'Items', 'b2b-sales-kit' ); ?> (<span class="total-items">0</span>)</span>
                            <span class="summary-value total-amount"><?php echo wc_price( 0 ); ?></span>
                        </div>
                    </div>
                    
                    <!-- Submit button -->
                    <div class="b2bsk-cart-actions" style="display: none;">
                        <button 
                            type="button" 
                            id="add-all-to-cart-btn" 
                            class="b2bsk-submit-order-btn"
                            disabled
                        >
                            <?php echo \B2BSalesKit\Core\B2BSK_Template_Helpers::get_cart_plus_icon(); ?>
                            <?php esc_html_e( 'Add to Cart & Checkout', 'b2b-sales-kit' ); ?>
                        </button>
                        
                        <!-- Additional Action Buttons -->
                        <div class="b2bsk-order-actions-secondary">
                            <button 
                                type="button" 
                                id="view-cart-btn" 
                                class="b2bsk-secondary-btn"
                                disabled
                            >
                                <?php echo \B2BSalesKit\Core\B2BSK_Template_Helpers::get_cart_plus_icon(); ?>
                                <?php esc_html_e( 'View Cart', 'b2b-sales-kit' ); ?>
                            </button>
                            
                            <button 
                                type="button" 
                                id="copy-cart-link-btn" 
                                class="b2bsk-secondary-btn"
                                disabled
                            >
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path>
                                    <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path>
                                </svg>
                                <?php esc_html_e( 'Copy Cart Link', 'b2b-sales-kit' ); ?>
                            </button>
                            
                            <button 
                                type="button" 
                                id="request-quote-btn" 
                                class="b2bsk-secondary-btn"
                                disabled
                            >
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                    <polyline points="14 2 14 8 20 8"></polyline>
                                    <line x1="16" y1="13" x2="8" y2="13"></line>
                                    <line x1="16" y1="17" x2="8" y2="17"></line>
                                    <polyline points="10 9 9 9 8 9"></polyline>
                                </svg>
                                <?php esc_html_e( 'Request Quote', 'b2b-sales-kit' ); ?>
                            </button>
                            
                            <button 
                                type="button" 
                                id="save-purchase-list-btn" 
                                class="b2bsk-secondary-btn"
                                disabled
                            >
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                                    <polyline points="17 21 17 13 7 13 7 21"></polyline>
                                    <polyline points="7 3 7 8 15 8"></polyline>
                                </svg>
                                <?php esc_html_e( 'Save as List', 'b2b-sales-kit' ); ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Loading Overlay -->
<div id="ordering-suite-loading-overlay" class="loading-overlay" style="display: none;">
    <div class="loading-content">
        <div class="spinner"></div>
        <p><?php esc_html_e( 'Processing your order...', 'b2b-sales-kit' ); ?></p>
    </div>
</div>
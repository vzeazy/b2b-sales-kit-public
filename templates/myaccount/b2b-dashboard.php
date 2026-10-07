<?php
/**
 * B2B Portal Template - Unified B2B Experience
 * 
 * This template provides the tabbed interface for the B2B Portal, combining:
 * - Mission Control Dashboard (with widget hooks)
 * - Re-order Pad
 * - Quick Order Pad
 *
 * @package B2B Sales Kit
 * @version 4.0.0
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$current_user = wp_get_current_user();

// Get active tab from URL parameter
$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';

?>

<div class="b2bsk-portal">
    <div class="b2bsk-portal-header">
        <h1><?php esc_html_e( 'B2B Portal', 'b2b-sales-kit' ); ?></h1>
        <p class="b2bsk-portal-subtitle">
            <?php printf( esc_html__( 'Welcome back, %s', 'b2b-sales-kit' ), esc_html( $current_user->first_name ? $current_user->first_name : $current_user->display_name ) ); ?>
        </p>
    </div>

    <div class="b2bsk-portal-tabs">
        <nav class="b2bsk-portal-nav" role="tablist">
            <a href="?tab=dashboard" 
               class="b2bsk-portal-nav-item <?php echo $active_tab === 'dashboard' ? 'active' : ''; ?>"
               role="tab" 
               aria-selected="<?php echo $active_tab === 'dashboard' ? 'true' : 'false'; ?>">
                <span class="dashicons dashicons-dashboard"></span>
                <?php esc_html_e( 'Mission Control', 'b2b-sales-kit' ); ?>
            </a>
            <a href="?tab=reorder" 
               class="b2bsk-portal-nav-item <?php echo $active_tab === 'reorder' ? 'active' : ''; ?>"
               role="tab" 
               aria-selected="<?php echo $active_tab === 'reorder' ? 'true' : 'false'; ?>">
                <span class="dashicons dashicons-update"></span>
                <?php esc_html_e( 'Re-order Pad', 'b2b-sales-kit' ); ?>
            </a>
            <a href="?tab=quickorder" 
               class="b2bsk-portal-nav-item <?php echo $active_tab === 'quickorder' ? 'active' : ''; ?>"
               role="tab" 
               aria-selected="<?php echo $active_tab === 'quickorder' ? 'true' : 'false'; ?>">
                <span class="dashicons dashicons-cart"></span>
                <?php esc_html_e( 'Quick Order Pad', 'b2b-sales-kit' ); ?>
            </a>
            <a href="?tab=purchaselists" 
               class="b2bsk-portal-nav-item <?php echo $active_tab === 'purchaselists' ? 'active' : ''; ?>"
               role="tab" 
               aria-selected="<?php echo $active_tab === 'purchaselists' ? 'true' : 'false'; ?>">
                <span class="dashicons dashicons-list-view"></span>
                <?php esc_html_e( 'Purchase Lists', 'b2b-sales-kit' ); ?>
            </a>
        </nav>

        <div class="b2bsk-portal-content" role="tabpanel">
            <?php if ( $active_tab === 'dashboard' ) : ?>
                <!-- Mission Control Dashboard -->
                <div class="b2bsk-dashboard">
                    <header class="b2bsk-tab-header">
                        <h2><?php esc_html_e( 'Mission Control Dashboard', 'b2b-sales-kit' ); ?></h2>
                        <p><?php esc_html_e( 'Your central hub for managing B2B orders, account details, and quick actions.', 'b2b-sales-kit' ); ?></p>
                    </header>
                    
                    <div class="b2bsk-dashboard-content">
                        <div class="b2bsk-dashboard-main">
                            <?php
                            /**
                             * Main content area for dashboard widgets
                             * 
                             * Hook: b2bsk_dashboard_widgets_main
                             * 
                             * Expected widgets:
                             * - Actionable Items (priority 10)
                             * - Recent Orders (priority 20)
                             */
                            do_action( 'b2bsk_dashboard_widgets_main' );
                            ?>
                        </div>

                        <div class="b2bsk-dashboard-sidebar">
                            <?php
                            /**
                             * Sidebar area for dashboard widgets
                             * 
                             * Hook: b2bsk_dashboard_widgets_sidebar
                             * 
                             * Expected widgets:
                             * - Quick Actions (priority 10)
                             * - My Account (priority 20)
                             */
                            do_action( 'b2bsk_dashboard_widgets_sidebar' );
                            ?>
                        </div>
                    </div>
                </div>

            <?php elseif ( $active_tab === 'reorder' || $active_tab === 'quickorder' || $active_tab === 'purchaselists' ) : ?>
                <!-- Unified Ordering Interface -->
                <?php include B2B_SALES_KIT_DIR . 'templates/myaccount/b2b-portal-ordering-layout.php'; ?>

            <?php endif; ?>
        </div>
        </div>
</div>
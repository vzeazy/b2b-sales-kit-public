<?php
/**
 * Subaccount email: Order approved (plain text)
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/plain/subaccount-order-approved.php.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Templates/Emails/Plain
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "= " . $email_heading . " =\n\n";

echo sprintf( __( 'Hi %s,', 'b2b-sales-kit' ), $subaccount_user ? $subaccount_user->display_name : __( 'Customer', 'b2b-sales-kit' ) ) . "\n\n";

echo __( 'Great news! Your order has been approved by your account manager and is now being processed.', 'b2b-sales-kit' ) . "\n\n";

echo "== " . __( 'Order Details', 'b2b-sales-kit' ) . " ==\n";

if ( $order ) {
	echo __( 'Order Number:', 'b2b-sales-kit' ) . ' #' . $order->get_order_number() . "\n";
	echo __( 'Order Total:', 'b2b-sales-kit' ) . ' ' . html_entity_decode( strip_tags( $order->get_formatted_order_total() ) ) . "\n";
	echo __( 'Order Status:', 'b2b-sales-kit' ) . ' ' . wc_get_order_status_name( $order->get_status() ) . "\n";
	echo __( 'Approved:', 'b2b-sales-kit' ) . ' ' . date_i18n( wc_date_format() . ' ' . wc_time_format() ) . "\n";
}

echo "\n";

if ( $order && $order->get_items() ) {
	echo "== " . __( 'Order Items', 'b2b-sales-kit' ) . " ==\n";
	foreach ( $order->get_items() as $item_id => $item ) {
		$product = $item->get_product();
		if ( ! $product ) continue;
		
		echo "- " . $item->get_name();
		echo " x" . $item->get_quantity();
		echo " - " . html_entity_decode( strip_tags( $order->get_formatted_line_subtotal( $item ) ) );
		echo "\n";
	}
	echo "\n";
}

echo "** " . __( 'Your order is now being processed and will be shipped according to our standard fulfillment schedule.', 'b2b-sales-kit' ) . " **\n\n";

echo __( 'View Order Details:', 'b2b-sales-kit' ) . "\n";
echo $order ? $order->get_view_order_url() : wc_get_page_permalink( 'myaccount' ) . 'orders/' . "\n\n";

echo __( 'You will receive shipping confirmation once your order has been dispatched.', 'b2b-sales-kit' ) . "\n\n";

/**
 * Show user-defined additional content - this is set in each email's settings.
 */
if ( $additional_content ) {
	echo esc_html( $additional_content );
}

echo "\n\n----------------------------------------\n\n";

echo apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) );
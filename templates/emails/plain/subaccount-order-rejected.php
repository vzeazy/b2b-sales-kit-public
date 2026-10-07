<?php
/**
 * Subaccount email: Order rejected (plain text)
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/plain/subaccount-order-rejected.php.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Templates/Emails/Plain
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "= " . $email_heading . " =\n\n";

echo sprintf( __( 'Hi %s,', 'b2b-sales-kit' ), $subaccount_user ? $subaccount_user->display_name : __( 'Customer', 'b2b-sales-kit' ) ) . "\n\n";

echo __( 'Unfortunately, your recent order has been rejected by your account manager.', 'b2b-sales-kit' ) . "\n\n";

echo "== " . __( 'Order Details', 'b2b-sales-kit' ) . " ==\n";

if ( $order ) {
	echo __( 'Order Number:', 'b2b-sales-kit' ) . ' #' . $order->get_order_number() . "\n";
	echo __( 'Order Total:', 'b2b-sales-kit' ) . ' ' . html_entity_decode( strip_tags( $order->get_formatted_order_total() ) ) . "\n";
	echo __( 'Rejection Date:', 'b2b-sales-kit' ) . ' ' . date_i18n( wc_date_format() . ' ' . wc_time_format() ) . "\n";
}

echo "\n";

if ( ! empty( $rejection_reason ) ) {
	echo "== " . __( 'Reason for Rejection', 'b2b-sales-kit' ) . " ==\n";
	echo strip_tags( $rejection_reason ) . "\n\n";
}

if ( $order && $order->get_items() ) {
	echo "== " . __( 'Rejected Order Items', 'b2b-sales-kit' ) . " ==\n";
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

echo "== " . __( 'What you can do next:', 'b2b-sales-kit' ) . " ==\n";
echo "- " . __( 'Contact your account manager to discuss the rejection', 'b2b-sales-kit' ) . "\n";
echo "- " . __( 'Modify your order based on the feedback provided', 'b2b-sales-kit' ) . "\n";
echo "- " . __( 'Submit a new order that addresses the concerns raised', 'b2b-sales-kit' ) . "\n\n";

echo __( 'Place New Order:', 'b2b-sales-kit' ) . "\n";
echo wc_get_page_permalink( 'shop' ) . "\n\n";

echo __( 'Contact Account Manager:', 'b2b-sales-kit' ) . "\n";


echo __( 'We apologize for any inconvenience and appreciate your understanding.', 'b2b-sales-kit' ) . "\n\n";

/**
 * Show user-defined additional content - this is set in each email's settings.
 */
if ( $additional_content ) {
	echo esc_html( $additional_content );
}

echo "\n\n----------------------------------------\n\n";

echo apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) );
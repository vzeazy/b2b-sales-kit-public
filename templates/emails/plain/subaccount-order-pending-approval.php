<?php
/**
 * Parent account email: Subaccount order pending approval (plain text)
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/plain/subaccount-order-pending-approval.php.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Templates/Emails/Plain
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "= " . $email_heading . " =\n\n";

echo sprintf( __( 'Hi %s,', 'b2b-sales-kit' ), $parent_user ? $parent_user->display_name : __( 'Account Manager', 'b2b-sales-kit' ) ) . "\n\n";

echo __( 'A subaccount under your main account has placed an order that requires your approval:', 'b2b-sales-kit' ) . "\n\n";

echo "== " . __( 'Order Details', 'b2b-sales-kit' ) . " ==\n";

if ( $order ) {
	echo __( 'Order Number:', 'b2b-sales-kit' ) . ' #' . $order->get_order_number() . "\n";
	echo __( 'Order Total:', 'b2b-sales-kit' ) . ' ' . html_entity_decode( strip_tags( $order->get_formatted_order_total() ) ) . "\n";
	echo __( 'Order Date:', 'b2b-sales-kit' ) . ' ' . wc_format_datetime( $order->get_date_created() ) . "\n";
}

if ( $subaccount_user ) {
	echo __( 'Placed by:', 'b2b-sales-kit' ) . ' ' . $subaccount_user->display_name . ' (' . $subaccount_user->user_email . ')' . "\n";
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

echo "** " . __( 'Action Required:', 'b2b-sales-kit' ) . " **\n";
echo __( 'Please review and approve or reject this order. The subaccount cannot proceed until you take action.', 'b2b-sales-kit' ) . "\n\n";

echo __( 'Review & Approve Order:', 'b2b-sales-kit' ) . "\n";
echo wc_get_page_permalink( 'myaccount' ) . 'subaccount-orders/?pending_approval=1' . "\n\n";

/**
 * Show user-defined additional content - this is set in each email's settings.
 */
if ( $additional_content ) {
	echo esc_html( $additional_content );
}

echo "\n\n----------------------------------------\n\n";

echo apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) );
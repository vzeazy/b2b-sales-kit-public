<?php
/**
 * Admin email: New quote request (plain text)
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/plain/new-quote-request-admin.php.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Templates/Emails/Plain
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "= " . $email_heading . " =\n\n";

echo __( 'A customer has submitted a new quote request:', 'b2b-sales-kit' ) . "\n\n";

echo "== " . __( 'Quote Request Details', 'b2b-sales-kit' ) . " ==\n";

if ( $conversation && isset( $conversation->customer_name ) ) {
	echo __( 'Customer:', 'b2b-sales-kit' ) . ' ' . $conversation->customer_name;
	if ( isset( $conversation->customer_email ) ) {
		echo ' (' . $conversation->customer_email . ')';
	}
	echo "\n";
}

if ( $conversation && isset( $conversation->subject ) ) {
	echo __( 'Subject:', 'b2b-sales-kit' ) . ' ' . $conversation->subject . "\n";
}

echo __( 'Request Date:', 'b2b-sales-kit' ) . ' ' . date_i18n( wc_date_format() . ' ' . wc_time_format() ) . "\n\n";

if ( isset( $quote_items ) && is_array( $quote_items ) && ! empty( $quote_items ) ) {
	echo "== " . __( 'Requested Items', 'b2b-sales-kit' ) . " ==\n";
	foreach ( $quote_items as $item ) {
		echo "- " . ( isset( $item['name'] ) ? $item['name'] : __( 'Product', 'b2b-sales-kit' ) );
		echo " x" . ( isset( $item['quantity'] ) ? $item['quantity'] : '1' ) . "\n";
	}
	echo "\n";
}

if ( isset( $quote_message ) && ! empty( $quote_message ) ) {
	echo "== " . __( 'Customer Message', 'b2b-sales-kit' ) . " ==\n";
	echo strip_tags( $quote_message ) . "\n\n";
}

echo __( 'Process Quote Request:', 'b2b-sales-kit' ) . "\n";


/**
 * Show user-defined additional content - this is set in each email's settings.
 */
if ( $additional_content ) {
	echo esc_html( $additional_content );
}

echo "\n\n----------------------------------------\n\n";

echo apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) );
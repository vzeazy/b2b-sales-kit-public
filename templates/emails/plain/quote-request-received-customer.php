<?php
/**
 * Customer email: Quote request received (plain text)
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/plain/quote-request-received-customer.php.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Templates/Emails/Plain
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "= " . $email_heading . " =\n\n";

echo sprintf( __( 'Hi %s,', 'b2b-sales-kit' ), $conversation && isset( $conversation->customer_name ) ? $conversation->customer_name : __( 'Customer', 'b2b-sales-kit' ) ) . "\n\n";

echo __( 'We have received your quote request and our team will review it shortly.', 'b2b-sales-kit' ) . "\n\n";

echo "== " . __( 'Quote Request Summary', 'b2b-sales-kit' ) . " ==\n";

if ( $conversation && isset( $conversation->subject ) ) {
	echo __( 'Subject:', 'b2b-sales-kit' ) . ' ' . $conversation->subject . "\n";
}

echo __( 'Submitted:', 'b2b-sales-kit' ) . ' ' . date_i18n( wc_date_format() . ' ' . wc_time_format() ) . "\n";

if ( $conversation && isset( $conversation->id ) ) {
	echo __( 'Reference ID:', 'b2b-sales-kit' ) . ' #' . $conversation->id . "\n";
}

echo "\n";

if ( isset( $quote_items ) && is_array( $quote_items ) && ! empty( $quote_items ) ) {
	echo "== " . __( 'Requested Items', 'b2b-sales-kit' ) . " ==\n";
	foreach ( $quote_items as $item ) {
		echo "- " . ( isset( $item['name'] ) ? $item['name'] : __( 'Product', 'b2b-sales-kit' ) );
		echo " x" . ( isset( $item['quantity'] ) ? $item['quantity'] : '1' ) . "\n";
	}
	echo "\n";
}

echo "== " . __( 'What happens next?', 'b2b-sales-kit' ) . " ==\n";
echo "- " . __( 'Our team will review your request within 1-2 business days', 'b2b-sales-kit' ) . "\n";
echo "- " . __( 'We will prepare a custom quote based on your requirements', 'b2b-sales-kit' ) . "\n";
echo "- " . __( 'You will receive a response to your quote request via email.', 'b2b-sales-kit' ) . "\n\n";

echo __( 'Track Your Quote Request:', 'b2b-sales-kit' ) . "\n";
echo wc_get_page_permalink( 'myaccount' ) . 'quotes/' . "\n\n";

echo __( 'Thank you for your business!', 'b2b-sales-kit' ) . "\n\n";

/**
 * Show user-defined additional content - this is set in each email's settings.
 */
if ( $additional_content ) {
	echo esc_html( $additional_content );
}

echo "\n\n----------------------------------------\n\n";

echo apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) );
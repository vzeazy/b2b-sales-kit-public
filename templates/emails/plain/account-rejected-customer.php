<?php
/**
 * Customer email: Account rejected (plain text)
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/plain/account-rejected-customer.php.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Templates/Emails/Plain
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "= " . $email_heading . " =\n\n";

echo sprintf( __( 'Hi %s,', 'b2b-sales-kit' ), $user_object ? $user_object->display_name : __( 'Customer', 'b2b-sales-kit' ) ) . "\n\n";

echo __( 'Thank you for your interest in our B2B program. Unfortunately, your application has not been approved at this time.', 'b2b-sales-kit' ) . "\n\n";

if ( ! empty( $user_data['rejection_reason'] ) ) {
	echo "== " . __( 'Reason', 'b2b-sales-kit' ) . " ==\n";
	echo strip_tags( $user_data['rejection_reason'] ) . "\n\n";
}

echo __( 'If you have any questions or would like to discuss your application, please feel free to contact us.', 'b2b-sales-kit' ) . "\n\n";

echo __( 'Continue Shopping:', 'b2b-sales-kit' ) . "\n";
echo wc_get_page_permalink( 'shop' ) . "\n\n";

/**
 * Show user-defined additional content - this is set in each email's settings.
 */
if ( $additional_content ) {
	echo esc_html( $additional_content );
}

echo "\n\n----------------------------------------\n\n";

echo apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) );
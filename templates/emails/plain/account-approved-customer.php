<?php
/**
 * Customer email: Account approved (plain text)
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/plain/account-approved-customer.php.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Templates/Emails/Plain
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "= " . $email_heading . " =\n\n";

echo sprintf( __( 'Hi %s,', 'b2b-sales-kit' ), $user_object->display_name ) . "\n\n";

echo __( 'Great news! Your B2B account has been approved and you can now access our wholesale pricing and features.', 'b2b-sales-kit' ) . "\n\n";

echo "== " . __( 'Account Information', 'b2b-sales-kit' ) . " ==\n";
echo __( 'Email:', 'b2b-sales-kit' ) . ' ' . $user_object->user_email . "\n";
echo __( 'Username:', 'b2b-sales-kit' ) . ' ' . $user_object->user_login . "\n\n";

echo __( 'Access My Account:', 'b2b-sales-kit' ) . "\n";
echo wc_get_page_permalink( 'myaccount' ) . "\n\n";

echo __( 'You can now:', 'b2b-sales-kit' ) . "\n";
echo "- " . __( 'View wholesale pricing on products', 'b2b-sales-kit' ) . "\n";
echo "- " . __( 'Request quotes for bulk orders', 'b2b-sales-kit' ) . "\n";
echo "- " . __( 'Access special B2B offers', 'b2b-sales-kit' ) . "\n";
echo "- " . __( 'Manage your account and orders', 'b2b-sales-kit' ) . "\n\n";

echo __( 'Thank you for choosing us for your business needs!', 'b2b-sales-kit' ) . "\n\n";

/**
 * Show user-defined additional content - this is set in each email's settings.
 */
if ( $additional_content ) {
	echo esc_html( $additional_content );
}

echo "\n\n----------------------------------------\n\n";

echo apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) );
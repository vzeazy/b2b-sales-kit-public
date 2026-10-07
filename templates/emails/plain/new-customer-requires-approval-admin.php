<?php
/**
 * Admin email: New customer requires approval (plain text)
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/plain/new-customer-requires-approval-admin.php.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Templates/Emails/Plain
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "= " . $email_heading . " =\n\n";

echo sprintf( __( 'A new B2B customer has registered and requires approval:', 'b2b-sales-kit' ) ) . "\n\n";

echo "== " . __( 'Customer Details', 'b2b-sales-kit' ) . " ==\n";
echo __( 'Name:', 'b2b-sales-kit' ) . ' ' . $user_object->display_name . "\n";
echo __( 'Email:', 'b2b-sales-kit' ) . ' ' . $user_object->user_email . "\n";
echo __( 'Username:', 'b2b-sales-kit' ) . ' ' . $user_object->user_login . "\n";
echo __( 'Registration Date:', 'b2b-sales-kit' ) . ' ' . date_i18n( wc_date_format(), strtotime( $user_object->user_registered ) ) . "\n";

if ( ! empty( $user_data ) && is_array( $user_data ) ) {
	foreach ( $user_data as $key => $value ) {
		if ( ! empty( $value ) ) {
			echo ucwords( str_replace( '_', ' ', $key ) ) . ': ' . $value . "\n";
		}
	}
}

echo "\n" . __( 'Review Customer Account:', 'b2b-sales-kit' ) . "\n";
echo admin_url( 'user-edit.php?user_id=' . $user_object->ID ) . "\n\n";

echo __( 'You can approve or reject this customer from their user profile page.', 'b2b-sales-kit' ) . "\n\n";

/**
 * Show user-defined additional content - this is set in each email's settings.
 */
if ( $additional_content ) {
	echo esc_html( $additional_content );
}

echo "\n\n----------------------------------------\n\n";

echo apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) );
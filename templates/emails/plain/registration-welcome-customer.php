<?php
/**
 * Registration welcome customer email (plain text)
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/plain/registration-welcome-customer.php.
 *
 * @package B2BSalesKit
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "= " . $email_heading . " =\n\n";

/* translators: %s: Customer first name */
printf( esc_html__( 'Hi %s,', 'b2b-sales-kit' ), esc_html( $user->first_name ) );

echo "\n\n";

echo "= " . esc_html( $role_name ) . " =\n\n";

if ( ! empty( $role_description ) ) {
	echo esc_html( $role_description ) . "\n\n";
}

echo wp_strip_all_tags( $welcome_message ) . "\n\n";

if ( ! empty( $next_steps ) ) {
	echo "= " . esc_html__( 'What\'s Next?', 'b2b-sales-kit' ) . " =\n\n";
	echo wp_strip_all_tags( $next_steps ) . "\n\n";
}

echo esc_html__( 'Access Your Account:', 'b2b-sales-kit' ) . " " . esc_url( $account_url ) . "\n\n";

echo "= " . esc_html__( 'Account Details', 'b2b-sales-kit' ) . " =\n\n";

echo esc_html__( 'Username:', 'b2b-sales-kit' ) . " " . esc_html( $user->user_login ) . "\n";
echo esc_html__( 'Email:', 'b2b-sales-kit' ) . " " . esc_html( $user->user_email ) . "\n";
echo esc_html__( 'Account Type:', 'b2b-sales-kit' ) . " " . esc_html( $role_name ) . "\n\n";

printf(
	/* translators: %s: Site title */
	esc_html__( 'Thanks for choosing %s!', 'b2b-sales-kit' ),
	esc_html( get_bloginfo( 'name' ) )
);

echo "\n\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

echo apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) );
?>
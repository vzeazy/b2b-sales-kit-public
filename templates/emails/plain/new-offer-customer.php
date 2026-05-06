<?php
/**
 * Customer email: New special offer (plain text)
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/plain/new-offer-customer.php.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Templates/Emails/Plain
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "= " . $email_heading . " =\n\n";

echo sprintf( __( 'Hi %s,', 'b2b-sales-kit' ), $user_object ? $user_object->display_name : __( 'Customer', 'b2b-sales-kit' ) ) . "\n\n";

echo __( 'We have a special offer available just for you!', 'b2b-sales-kit' ) . "\n\n";

echo "== " . __( 'Offer Details', 'b2b-sales-kit' ) . " ==\n";

if ( $offer && isset( $offer->title ) ) {
	echo __( 'Offer:', 'b2b-sales-kit' ) . ' ' . $offer->title . "\n";
}

if ( $offer && isset( $offer->description ) ) {
	echo __( 'Description:', 'b2b-sales-kit' ) . "\n";
	echo strip_tags( $offer->description ) . "\n";
}

if ( $offer && isset( $offer->valid_until ) ) {
	echo __( 'Valid Until:', 'b2b-sales-kit' ) . ' ' . date_i18n( wc_date_format(), strtotime( $offer->valid_until ) ) . "\n";
}

echo "\n";

if ( isset( $offer_products ) && is_array( $offer_products ) && ! empty( $offer_products ) ) {
	echo "== " . __( 'Featured Products', 'b2b-sales-kit' ) . " ==\n";
	foreach ( $offer_products as $product ) {
		echo "- " . ( isset( $product['name'] ) ? $product['name'] : __( 'Product', 'b2b-sales-kit' ) );
		if ( isset( $product['special_price'] ) ) {
			echo " - " . html_entity_decode( strip_tags( wc_price( $product['special_price'] ) ) );
		} else {
			echo " - " . __( 'Contact for pricing', 'b2b-sales-kit' );
		}
		echo "\n";
	}
	echo "\n";
}

echo "** " . __( 'This is an exclusive offer for our B2B customers. Don\'t miss out!', 'b2b-sales-kit' ) . " **\n\n";

echo __( 'View Full Offer Details:', 'b2b-sales-kit' ) . "\n";
echo wc_get_page_permalink( 'myaccount' ) . 'offers/' . ( $offer ? $offer->id : '' ) . "\n\n";

echo __( 'Questions about this offer? Contact us and we\'ll be happy to help!', 'b2b-sales-kit' ) . "\n\n";

/**
 * Show user-defined additional content - this is set in each email's settings.
 */
if ( $additional_content ) {
	echo esc_html( $additional_content );
}

echo "\n\n----------------------------------------\n\n";

echo apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) );
<?php
/**
 * Customer email: New special offer
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/new-offer-customer.php.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Templates/Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * @hooked WC_Emails::email_header() Output the email header
 */
do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<p><?php printf( esc_html__( 'Hi %s,', 'b2b-sales-kit' ), esc_html( $user_object ? $user_object->display_name : __( 'Customer', 'b2b-sales-kit' ) ) ); ?></p>

<p><?php esc_html_e( 'We have a special offer available just for you!', 'b2b-sales-kit' ); ?></p>

<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; margin-bottom: 20px;" border="1">
	<thead>
		<tr>
			<th class="td" style="text-align:left;"><?php esc_html_e( 'Offer Details', 'b2b-sales-kit' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php if ( $offer && isset( $offer->title ) ) : ?>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Offer:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $offer->title ); ?>
				</td>
			</tr>
		<?php endif; ?>
		<?php if ( $offer && isset( $offer->description ) ) : ?>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Description:', 'b2b-sales-kit' ); ?></strong><br>
					<?php echo wp_kses_post( wpautop( $offer->description ) ); ?>
				</td>
			</tr>
		<?php endif; ?>
		<?php if ( $offer && isset( $offer->valid_until ) ) : ?>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Valid Until:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( date_i18n( wc_date_format(), strtotime( $offer->valid_until ) ) ); ?>
				</td>
			</tr>
		<?php endif; ?>
	</tbody>
</table>

<?php if ( isset( $offer_products ) && is_array( $offer_products ) && ! empty( $offer_products ) ) : ?>
	<h3><?php esc_html_e( 'Featured Products', 'b2b-sales-kit' ); ?></h3>
	<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; margin-bottom: 20px;" border="1">
		<thead>
			<tr>
				<th class="td" style="text-align:left;"><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
				<th class="td" style="text-align:right;"><?php esc_html_e( 'Special Price', 'b2b-sales-kit' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $offer_products as $product ) : ?>
				<tr>
					<td class="td" style="text-align:left;">
						<?php echo esc_html( isset( $product['name'] ) ? $product['name'] : __( 'Product', 'b2b-sales-kit' ) ); ?>
					</td>
					<td class="td" style="text-align:right;">
						<?php 
						if ( isset( $product['special_price'] ) ) {
							echo wp_kses_post( wc_price( $product['special_price'] ) );
						} else {
							esc_html_e( 'Contact for pricing', 'b2b-sales-kit' );
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>

<p style="background: #f8f8f8; padding: 15px; border-left: 4px solid #96588a; margin: 20px 0;">
	<strong><?php esc_html_e( 'This is an exclusive offer for our B2B customers. Don\'t miss out!', 'b2b-sales-kit' ); ?></strong>
</p>

<p>
	<a class="link" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) . 'offers/' . ( $offer ? $offer->id : '' ) ); ?>" style="background-color: #96588a; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 3px; display: inline-block;">
		<?php esc_html_e( 'View Full Offer Details', 'b2b-sales-kit' ); ?>
	</a>
</p>

<p><?php esc_html_e( 'Questions about this offer? Contact us and we\'ll be happy to help!', 'b2b-sales-kit' ); ?></p>

<?php
/**
 * Show user-defined additional content - this is set in each email's settings.
 */
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

/*
 * @hooked WC_Emails::email_footer() Output the email footer
 */
do_action( 'woocommerce_email_footer', $email );
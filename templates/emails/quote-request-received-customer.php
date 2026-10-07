<?php
/**
 * Customer email: Quote request received
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/quote-request-received-customer.php.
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

<p><?php printf( esc_html__( 'Hi %s,', 'b2b-sales-kit' ), esc_html( $conversation && isset( $conversation->customer_name ) ? $conversation->customer_name : __( 'Customer', 'b2b-sales-kit' ) ) ); ?></p>

<p><?php esc_html_e( 'We have received your quote request and our team will review it shortly.', 'b2b-sales-kit' ); ?></p>

<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; margin-bottom: 20px;" border="1">
	<thead>
		<tr>
			<th class="td" style="text-align:left;"><?php esc_html_e( 'Quote Request Summary', 'b2b-sales-kit' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php if ( $conversation && isset( $conversation->subject ) ) : ?>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Subject:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $conversation->subject ); ?>
				</td>
			</tr>
		<?php endif; ?>
		<tr>
			<td class="td" style="text-align:left;">
				<strong><?php esc_html_e( 'Submitted:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( date_i18n( wc_date_format() . ' ' . wc_time_format() ) ); ?>
			</td>
		</tr>
		<?php if ( $conversation && isset( $conversation->id ) ) : ?>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Reference ID:', 'b2b-sales-kit' ); ?></strong> #<?php echo esc_html( $conversation->id ); ?>
				</td>
			</tr>
		<?php endif; ?>
	</tbody>
</table>

<?php if ( isset( $quote_items ) && is_array( $quote_items ) && ! empty( $quote_items ) ) : ?>
	<h3><?php esc_html_e( 'Requested Items', 'b2b-sales-kit' ); ?></h3>
	<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; margin-bottom: 20px;" border="1">
		<thead>
			<tr>
				<th class="td" style="text-align:left;"><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
				<th class="td" style="text-align:center;"><?php esc_html_e( 'Quantity', 'b2b-sales-kit' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $quote_items as $item ) : ?>
				<tr>
					<td class="td" style="text-align:left;">
						<?php echo esc_html( isset( $item['name'] ) ? $item['name'] : __( 'Product', 'b2b-sales-kit' ) ); ?>
					</td>
					<td class="td" style="text-align:center;">
						<?php echo esc_html( isset( $item['quantity'] ) ? $item['quantity'] : '1' ); ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>

<p><strong><?php esc_html_e( 'What happens next?', 'b2b-sales-kit' ); ?></strong></p>
<ul>
	<li><?php esc_html_e( 'Our team will review your request within 1-2 business days', 'b2b-sales-kit' ); ?></li>
	<li><?php esc_html_e( 'We will prepare a custom quote based on your requirements', 'b2b-sales-kit' ); ?></li>
	<li><?php esc_html_e( 'You will receive a response to your quote request via email.', 'b2b-sales-kit' ); ?></li>
</ul>

<p>
	<a class="link" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) . 'quotes/' ); ?>" style="background-color: #96588a; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 3px; display: inline-block;">
		<?php esc_html_e( 'View Your Quotes', 'b2b-sales-kit' ); ?>
	</a>
</p>

<p><?php esc_html_e( 'Thank you for your business!', 'b2b-sales-kit' ); ?></p>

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
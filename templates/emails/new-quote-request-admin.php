<?php
/**
 * Admin email: New quote request
 *
 * This template can be overridden by copying it to yourtheme/b2bsk/emails/new-quote-request-admin.php.
 *
 * @package B2B Sales Kit
 * @subpackage B2B Sales Kit/Templates/Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * @hooked WC_Emails::email_header() Output the email header
 */
do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<p><?php esc_html_e( 'A customer has submitted a new quote request:', 'b2b-sales-kit' ); ?></p>

<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; margin-bottom: 20px;" border="1">
	<thead>
		<tr>
			<th class="td" style="text-align:left;"><?php esc_html_e( 'Quote Request Details', 'b2b-sales-kit' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php if ( $conversation && isset( $conversation->customer_name ) ) : ?>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Customer:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $conversation->customer_name ); ?>
					<?php if ( isset( $conversation->customer_email ) ) : ?>
						(<?php echo esc_html( $conversation->customer_email ); ?>)
					<?php endif; ?>
				</td>
			</tr>
		<?php endif; ?>
		<?php if ( $conversation && isset( $conversation->subject ) ) : ?>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Subject:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $conversation->subject ); ?>
				</td>
			</tr>
		<?php endif; ?>
		<tr>
			<td class="td" style="text-align:left;">
				<strong><?php esc_html_e( 'Request Date:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( date_i18n( wc_date_format() . ' ' . wc_time_format() ) ); ?>
			</td>
		</tr>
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

<?php if ( isset( $quote_message ) && ! empty( $quote_message ) ) : ?>
	<h3><?php esc_html_e( 'Customer Message', 'b2b-sales-kit' ); ?></h3>
	<div style="background: #f8f8f8; padding: 15px; border-left: 4px solid #96588a; margin-bottom: 20px;">
		<?php echo wp_kses_post( wpautop( $quote_message ) ); ?>
	</div>
<?php endif; ?>

<p>
</p>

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
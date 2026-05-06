<?php
/**
 * Subaccount email: Order rejected
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/subaccount-order-rejected.php.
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

<p><?php printf( esc_html__( 'Hi %s,', 'b2b-sales-kit' ), esc_html( $subaccount_user ? $subaccount_user->display_name : __( 'Customer', 'b2b-sales-kit' ) ) ); ?></p>

<p><?php esc_html_e( 'Unfortunately, your recent order has been rejected by your account manager.', 'b2b-sales-kit' ); ?></p>

<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; margin-bottom: 20px;" border="1">
	<thead>
		<tr>
			<th class="td" style="text-align:left;"><?php esc_html_e( 'Order Details', 'b2b-sales-kit' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php if ( $order ) : ?>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Order Number:', 'b2b-sales-kit' ); ?></strong> #<?php echo esc_html( $order->get_order_number() ); ?>
				</td>
			</tr>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Order Total:', 'b2b-sales-kit' ); ?></strong> <?php echo wp_kses_post( $order->get_formatted_order_total() ); ?>
				</td>
			</tr>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Rejection Date:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( date_i18n( wc_date_format() . ' ' . wc_time_format() ) ); ?>
				</td>
			</tr>
		<?php endif; ?>
	</tbody>
</table>

<?php if ( ! empty( $rejection_reason ) ) : ?>
	<h3><?php esc_html_e( 'Reason for Rejection', 'b2b-sales-kit' ); ?></h3>
	<div style="background: #f8d7da; padding: 15px; border-left: 4px solid #dc3545; margin-bottom: 20px;">
		<?php echo wp_kses_post( wpautop( $rejection_reason ) ); ?>
	</div>
<?php endif; ?>

<?php if ( $order && $order->get_items() ) : ?>
	<h3><?php esc_html_e( 'Rejected Order Items', 'b2b-sales-kit' ); ?></h3>
	<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; margin-bottom: 20px;" border="1">
		<thead>
			<tr>
				<th class="td" style="text-align:left;"><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
				<th class="td" style="text-align:center;"><?php esc_html_e( 'Qty', 'b2b-sales-kit' ); ?></th>
				<th class="td" style="text-align:right;"><?php esc_html_e( 'Price', 'b2b-sales-kit' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php 
			foreach ( $order->get_items() as $item_id => $item ) {
				$product = $item->get_product();
				if ( ! $product ) continue;
				?>
				<tr>
					<td class="td" style="text-align:left;">
						<?php echo esc_html( $item->get_name() ); ?>
					</td>
					<td class="td" style="text-align:center;">
						<?php echo esc_html( $item->get_quantity() ); ?>
					</td>
					<td class="td" style="text-align:right;">
						<?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?>
					</td>
				</tr>
				<?php
			}
			?>
		</tbody>
	</table>
<?php endif; ?>

<p><strong><?php esc_html_e( 'What you can do next:', 'b2b-sales-kit' ); ?></strong></p>
<ul>
	<li><?php esc_html_e( 'Contact your account manager to discuss the rejection', 'b2b-sales-kit' ); ?></li>
	<li><?php esc_html_e( 'Modify your order based on the feedback provided', 'b2b-sales-kit' ); ?></li>
	<li><?php esc_html_e( 'Submit a new order that addresses the concerns raised', 'b2b-sales-kit' ); ?></li>
</ul>

<p>
	<a class="link" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>" style="background-color: #96588a; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 3px; display: inline-block; margin-right: 10px;">
		<?php esc_html_e( 'Place New Order', 'b2b-sales-kit' ); ?>
	</a>
</p>

<p><?php esc_html_e( 'We apologize for any inconvenience and appreciate your understanding.', 'b2b-sales-kit' ); ?></p>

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
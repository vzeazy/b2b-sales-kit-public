<?php
/**
 * Subaccount email: Order approved
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/subaccount-order-approved.php.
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

<p><?php esc_html_e( 'Great news! Your order has been approved by your account manager and is now being processed.', 'b2b-sales-kit' ); ?></p>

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
					<strong><?php esc_html_e( 'Order Status:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?>
				</td>
			</tr>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Approved:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( date_i18n( wc_date_format() . ' ' . wc_time_format() ) ); ?>
				</td>
			</tr>
		<?php endif; ?>
	</tbody>
</table>

<?php if ( $order && $order->get_items() ) : ?>
	<h3><?php esc_html_e( 'Order Items', 'b2b-sales-kit' ); ?></h3>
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

<p style="background: #d4edda; padding: 15px; border-left: 4px solid #28a745; margin: 20px 0;">
	<strong><?php esc_html_e( 'Your order is now being processed and will be shipped according to our standard fulfillment schedule.', 'b2b-sales-kit' ); ?></strong>
</p>

<p>
	<a class="link" href="<?php echo esc_url( $order ? $order->get_view_order_url() : wc_get_page_permalink( 'myaccount' ) . 'orders/' ); ?>" style="background-color: #96588a; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 3px; display: inline-block;">
		<?php esc_html_e( 'View Order Details', 'b2b-sales-kit' ); ?>
	</a>
</p>

<p><?php esc_html_e( 'You will receive shipping confirmation once your order has been dispatched.', 'b2b-sales-kit' ); ?></p>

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
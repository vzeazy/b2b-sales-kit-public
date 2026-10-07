<?php
/**
 * Parent account email: Subaccount order pending approval
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/subaccount-order-pending-approval.php.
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

<p><?php printf( esc_html__( 'Hi %s,', 'b2b-sales-kit' ), esc_html( $parent_user ? $parent_user->display_name : __( 'Account Manager', 'b2b-sales-kit' ) ) ); ?></p>

<p><?php esc_html_e( 'A subaccount under your main account has placed an order that requires your approval:', 'b2b-sales-kit' ); ?></p>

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
					<strong><?php esc_html_e( 'Order Date:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?>
				</td>
			</tr>
		<?php endif; ?>
		<?php if ( $subaccount_user ) : ?>
			<tr>
				<td class="td" style="text-align:left;">
					<strong><?php esc_html_e( 'Placed by:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $subaccount_user->display_name ); ?> (<?php echo esc_html( $subaccount_user->user_email ); ?>)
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

<p style="background: #fff2cc; padding: 15px; border-left: 4px solid #ffa500; margin: 20px 0;">
	<strong><?php esc_html_e( 'Action Required:', 'b2b-sales-kit' ); ?></strong><br>
	<?php esc_html_e( 'Please review and approve or reject this order. The subaccount cannot proceed until you take action.', 'b2b-sales-kit' ); ?>
</p>

<p>
	<a class="link" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) . 'subaccount-orders/?pending_approval=1' ); ?>" style="background-color: #96588a; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 3px; display: inline-block; margin-right: 10px;">
		<?php esc_html_e( 'Review & Approve Order', 'b2b-sales-kit' ); ?>
	</a>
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
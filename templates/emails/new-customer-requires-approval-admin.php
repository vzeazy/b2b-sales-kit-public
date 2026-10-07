<?php
/**
 * Admin email: New customer requires approval
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/new-customer-requires-approval-admin.php.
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

<p><?php printf( esc_html__( 'A new B2B customer has registered and requires approval:', 'b2b-sales-kit' ) ); ?></p>

<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; margin-bottom: 20px;" border="1">
	<thead>
		<tr>
			<th class="td" style="text-align:left;"><?php esc_html_e( 'Customer Details', 'b2b-sales-kit' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<tr>
			<td class="td" style="text-align:left;">
				<strong><?php esc_html_e( 'Name:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $user_object->display_name ); ?><br>
				<strong><?php esc_html_e( 'Email:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $user_object->user_email ); ?><br>
				<strong><?php esc_html_e( 'Username:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $user_object->user_login ); ?><br>
				<strong><?php esc_html_e( 'Registration Date:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( date_i18n( wc_date_format(), strtotime( $user_object->user_registered ) ) ); ?>
			</td>
		</tr>
		<?php if ( ! empty( $user_data ) && is_array( $user_data ) ) : ?>
			<?php foreach ( $user_data as $key => $value ) : ?>
				<?php if ( ! empty( $value ) ) : ?>
					<tr>
						<td class="td" style="text-align:left;">
							<strong><?php echo esc_html( ucwords( str_replace( '_', ' ', $key ) ) ); ?>:</strong> <?php echo esc_html( $value ); ?>
						</td>
					</tr>
				<?php endif; ?>
			<?php endforeach; ?>
		<?php endif; ?>
	</tbody>
</table>

<p>
	<a class="link" href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $user_object->ID ) ); ?>" style="background-color: #96588a; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 3px; display: inline-block;">
		<?php esc_html_e( 'Review Customer Account', 'b2b-sales-kit' ); ?>
	</a>
</p>

<p><?php esc_html_e( 'You can approve or reject this customer from their user profile page.', 'b2b-sales-kit' ); ?></p>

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
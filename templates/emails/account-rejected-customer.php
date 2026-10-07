<?php
/**
 * Customer email: Account rejected
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/account-rejected-customer.php.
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

<p><?php esc_html_e( 'Thank you for your interest in our B2B program. Unfortunately, your application has not been approved at this time.', 'b2b-sales-kit' ); ?></p>

<?php if ( ! empty( $user_data['rejection_reason'] ) ) : ?>
	<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; margin-bottom: 20px;" border="1">
		<thead>
			<tr>
				<th class="td" style="text-align:left;"><?php esc_html_e( 'Reason', 'b2b-sales-kit' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td class="td" style="text-align:left;">
					<?php echo wp_kses_post( $user_data['rejection_reason'] ); ?>
				</td>
			</tr>
		</tbody>
	</table>
<?php endif; ?>

<p><?php esc_html_e( 'If you have any questions or would like to discuss your application, please feel free to contact us.', 'b2b-sales-kit' ); ?></p>

<p>
	<a class="link" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>" style="background-color: #96588a; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 3px; display: inline-block;">
		<?php esc_html_e( 'Continue Shopping', 'b2b-sales-kit' ); ?>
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
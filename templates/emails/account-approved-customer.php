<?php
/**
 * Customer email: Account approved
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/emails/account-approved-customer.php.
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

<p><?php printf( esc_html__( 'Hi %s,', 'b2b-sales-kit' ), esc_html( $user_object->display_name ) ); ?></p>

<p><?php esc_html_e( 'Great news! Your B2B account has been approved and you can now access our wholesale pricing and features.', 'b2b-sales-kit' ); ?></p>

<table class="td" cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; margin-bottom: 20px;" border="1">
	<thead>
		<tr>
			<th class="td" style="text-align:left;"><?php esc_html_e( 'Account Information', 'b2b-sales-kit' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<tr>
			<td class="td" style="text-align:left;">
				<strong><?php esc_html_e( 'Email:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $user_object->user_email ); ?><br>
				<strong><?php esc_html_e( 'Username:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $user_object->user_login ); ?>
			</td>
		</tr>
	</tbody>
</table>

<p>
	<a class="link" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" style="background-color: #96588a; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 3px; display: inline-block;">
		<?php esc_html_e( 'Access My Account', 'b2b-sales-kit' ); ?>
	</a>
</p>

<p><?php esc_html_e( 'You can now:', 'b2b-sales-kit' ); ?></p>

<ul>
	<li><?php esc_html_e( 'View wholesale pricing on products', 'b2b-sales-kit' ); ?></li>
	<li><?php esc_html_e( 'Request quotes for bulk orders', 'b2b-sales-kit' ); ?></li>
	<li><?php esc_html_e( 'Access special B2B offers', 'b2b-sales-kit' ); ?></li>
	<li><?php esc_html_e( 'Manage your account and orders', 'b2b-sales-kit' ); ?></li>
</ul>

<p><?php esc_html_e( 'Thank you for choosing us for your business needs!', 'b2b-sales-kit' ); ?></p>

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
<?php
/**
 * Registration welcome customer email
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/registration-welcome-customer.php.
 *
 * @package B2BSalesKit
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * @hooked WC_Emails::email_header() Output the email header
 */
do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<?php /* translators: %s: Customer first name */ ?>
<p><?php printf( esc_html__( 'Hi %s,', 'b2b-sales-kit' ), esc_html( $user->first_name ) ); ?></p>

<div style="margin: 30px 0; padding: 20px; background: #f8f9fa; border-radius: 5px;">
	<h3 style="margin-top: 0; color: #2c3e50;"><?php echo esc_html( $role_name ); ?></h3>
	
	<?php if ( ! empty( $role_description ) ) : ?>
		<p style="color: #555; font-style: italic; margin-bottom: 20px;">
			<?php echo esc_html( $role_description ); ?>
		</p>
	<?php endif; ?>
	
	<p style="margin-bottom: 0;">
		<?php echo wp_kses_post( $welcome_message ); ?>
	</p>
</div>

<?php if ( ! empty( $next_steps ) ) : ?>
	<h3><?php esc_html_e( 'What\'s Next?', 'b2b-sales-kit' ); ?></h3>
	<p><?php echo wp_kses_post( $next_steps ); ?></p>
<?php endif; ?>

<div style="margin: 30px 0; text-align: center;">
	<a href="<?php echo esc_url( $account_url ); ?>" 
	   style="background: #007cba; color: white; padding: 12px 24px; text-decoration: none; border-radius: 5px; display: inline-block; font-weight: bold;">
		<?php esc_html_e( 'Access Your Account', 'b2b-sales-kit' ); ?>
	</a>
</div>

<hr style="margin: 30px 0; border: none; border-top: 1px solid #eee;">

<h3><?php esc_html_e( 'Account Details', 'b2b-sales-kit' ); ?></h3>
<table cellspacing="0" cellpadding="6" style="width: 100%; font-family: 'Helvetica Neue', Helvetica, Roboto, Arial, sans-serif; border: 1px solid #e5e5e5;" border="1">
	<tbody>
		<tr>
			<th scope="row" style="text-align: left; border: 1px solid #e5e5e5; padding: 12px; background: #f8f9fa;">
				<?php esc_html_e( 'Username:', 'b2b-sales-kit' ); ?>
			</th>
			<td style="text-align: left; border: 1px solid #e5e5e5; padding: 12px;">
				<?php echo esc_html( $user->user_login ); ?>
			</td>
		</tr>
		<tr>
			<th scope="row" style="text-align: left; border: 1px solid #e5e5e5; padding: 12px; background: #f8f9fa;">
				<?php esc_html_e( 'Email:', 'b2b-sales-kit' ); ?>
			</th>
			<td style="text-align: left; border: 1px solid #e5e5e5; padding: 12px;">
				<?php echo esc_html( $user->user_email ); ?>
			</td>
		</tr>
		<tr>
			<th scope="row" style="text-align: left; border: 1px solid #e5e5e5; padding: 12px; background: #f8f9fa;">
				<?php esc_html_e( 'Account Type:', 'b2b-sales-kit' ); ?>
			</th>
			<td style="text-align: left; border: 1px solid #e5e5e5; padding: 12px;">
				<?php echo esc_html( $role_name ); ?>
			</td>
		</tr>
	</tbody>
</table>

<p style="margin-top: 30px; color: #555; font-size: 14px;">
	<?php
	printf(
		/* translators: %s: Site title */
		esc_html__( 'Thanks for choosing %s!', 'b2b-sales-kit' ),
		esc_html( get_bloginfo( 'name' ) )
	);
	?>
</p>

<?php
/*
 * @hooked WC_Emails::email_footer() Output the email footer
 */
do_action( 'woocommerce_email_footer', $email );
?>
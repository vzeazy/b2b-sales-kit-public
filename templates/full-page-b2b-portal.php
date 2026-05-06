<?php
/**
 * Full-page B2B Portal Template
 * 
 * This template renders the B2B Portal without the My Account wrapper.
 *
 * @package B2B Sales Kit
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>

<div class="b2bsk-portal-fullpage">
	<div class="b2bsk-portal-container">
		<?php
		// Add My Account URL to the context
		$GLOBALS['b2bsk_my_account_url'] = wc_get_page_permalink( 'myaccount' );
		
		// Include the B2B dashboard template directly
		include B2B_SALES_KIT_DIR . 'templates/myaccount/b2b-dashboard.php';
		?>
	</div>
</div>

<?php
get_footer();
<?php
/**
 * Smart Quote Page Template
 *
 * This template can be overridden by copying it to yourtheme/b2b-sales-kit/smart-quote-page.php.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Quotes/Templates
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header(); ?>

<div class="b2bsk-smart-quote-page-wrapper">
	<div class="b2bsk-quote-container">
		<?php
		// Get the smart quote page instance
		$smart_quote_page = null;
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$quote_module = b2bsk()->get_core()->get_module( 'quotes' );
			if ( $quote_module && method_exists( $quote_module, 'get_smart_quote_page' ) ) {
				$smart_quote_page = $quote_module->get_smart_quote_page();
			}
		}

		// Debug logging to help troubleshoot
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit Debug Template: ' . print_r( array(
				'b2bsk_function_exists' => function_exists('b2bsk'),
				'has_core' => function_exists('b2bsk') && b2bsk()->get_core() ? 'yes' : 'no',
				'quote_module_found' => $quote_module ? 'yes' : 'no',
				'smart_quote_page_found' => $smart_quote_page ? 'yes' : 'no',
				'query_var' => get_query_var( 'b2bsk_quote_page' )
			), true ) );
		}

		if ( $smart_quote_page ) {
			echo $smart_quote_page->render_quote_page_content();
		} else {
			?>
			<div class="b2bsk-quote-error">
				<h1><?php esc_html_e( 'Quote Request', 'b2b-sales-kit' ); ?></h1>
				<p><?php esc_html_e( 'Sorry, the quote system is temporarily unavailable. Please try again later.', 'b2b-sales-kit' ); ?></p>
			</div>
			<?php
		}
		?>
	</div>
</div>

<?php get_footer(); ?>
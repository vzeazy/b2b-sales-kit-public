<?php
/**
 * DEPRECATED: QuickOrder Admin Page functionality moved to Customers module.
 *
 * This file provides a compatibility stub for the old QuickOrder admin page.
 * The actual functionality has been moved to the Customers module as part of
 * the module refactoring to separate concerns.
 *
 * @package B2B Sales Kit
 * @subpackage B2B Sales Kit/Modules/QuickOrder
 * @deprecated This functionality has been moved to the Customers module
 */

namespace B2BSalesKit\Modules\QuickOrder\Admin;

/**
 * DEPRECATED: Quick Order Admin Page class.
 * 
 * This class has been moved to B2BSalesKit\Modules\Customers\Admin\B2BSK_Customer_Command_Center
 * 
 * @deprecated Use the Customers module instead
 */
class B2BSK_QuickOrder_Admin_Page {

	/**
	 * Constructor - provides compatibility stub.
	 */
	public function __construct() {
		// Always do nothing in constructor to prevent AJAX handler conflicts
		// All functionality has been moved to the customers module
		
		// Show deprecation notice for developers
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'B2B Sales Kit: B2BSK_QuickOrder_Admin_Page is deprecated. Use the Customers module instead.' );
		}
	}

	/**
	 * DEPRECATED: Render the page.
	 * 
	 * @deprecated Use the Customers module instead
	 */
	public function render_page() {
		// If customers module is available, do nothing (admin class handles this)
		if ( class_exists( '\B2BSalesKit\Modules\Customers\Admin\B2BSK_Customer_Command_Center' ) ) {
			return;
		}
		
		// Fallback message for when customers module is not available
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Create Order', 'b2b-sales-kit' ); ?></h1>
			<div class="notice notice-warning">
				<p><?php esc_html_e( 'The Create Order functionality has been moved to the Customers module. Please activate the Customers module to access this feature.', 'b2b-sales-kit' ); ?></p>
			</div>
		</div>
		<?php
	}
}
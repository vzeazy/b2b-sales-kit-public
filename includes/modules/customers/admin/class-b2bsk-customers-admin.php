<?php
/**
 * Customers Admin Interface
 *
 * Coordinates admin interface for customer management functionality.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Customers/Admin
 */

namespace B2BSalesKit\Modules\Customers\Admin;

/**
 * Customers admin class.
 */
class B2BSK_Customers_Admin {

	/**
	 * Initialize the admin interface.
	 */
	public function init() {
		// Register admin menu
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ), 25 );
		
		// Handle admin page redirects from quickorder
		add_action( 'admin_init', array( $this, 'handle_legacy_redirects' ) );
	}

	/**
	 * Register admin menu items.
	 */
	public function register_admin_menu() {
		// Add customer management page (main interface)
		add_submenu_page(
			'b2b-sales-kit',
			__( 'Account Manager', 'b2b-sales-kit' ),
			__( 'Account Manager', 'b2b-sales-kit' ),
			'manage_woocommerce',
			'b2bsk-customer-management',
			array( $this, 'render_customer_management_page' )
		);
	}

	/**
	 * Handle legacy redirects from old quickorder admin pages.
	 */
	public function handle_legacy_redirects() {
		// Handle legacy redirects from old pages
		if ( isset( $_GET['page'] ) ) {
			if ( in_array( $_GET['page'], array( 'b2bsk-customers', 'b2bsk-quickorder-create-order', 'b2bsk-create-order' ) ) ) {
				wp_redirect( admin_url( 'admin.php?page=b2bsk-customer-management' ) );
				exit;
			}
		}
	}

	/**
	 * Render the customer management page.
	 */
	public function render_customer_management_page() {
		// Get the command center instance from the customers module
		$customers_module = b2bsk()->get_core()->get_module( 'customers' );
		if ( $customers_module && method_exists( $customers_module, 'get_command_center' ) ) {
			$command_center = $customers_module->get_command_center();
			if ( $command_center ) {
				$command_center->render_customer_management_page();
				return;
			}
		}

		// Fallback if command center is not available
		?>
		<div class="wrap b2bsk-admin">
			<h1><?php esc_html_e( 'Account Manager', 'b2b-sales-kit' ); ?></h1>
			<div class="notice notice-error">
				<p><?php esc_html_e( 'Account Manager interface is not available. Please ensure the Customers module is properly loaded.', 'b2b-sales-kit' ); ?></p>
			</div>
		</div>
		<?php
	}
}
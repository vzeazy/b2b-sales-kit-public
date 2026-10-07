<?php
/**
 * B2B Sales Kit Integrations Module
 *
 * Provides the central hub for managing third-party plugin integrations.
 * This module serves as a registry and loader for integration bridges.
 *
 * @package B2BSalesKit
 * @subpackage Integrations
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * B2B Sales Kit Integrations Module Class
 *
 * Manages the discovery, registration, and initialization of integration bridges.
 * Uses a registration pattern consistent with the rest of the plugin architecture.
 */
class B2BSK_Integrations_Module {

	/**
	 * Array of registered bridge classes
	 *
	 * @var array
	 */
	private $registered_bridges = array();

	/**
	 * Array of active bridge instances
	 *
	 * @var array
	 */
	private $active_bridges = array();

	/**
	 * Initialize the integrations module
	 *
	 * This method is called by the module manager during plugin initialization.
	 * It triggers the bridge registration action and initializes active bridges.
	 */
	public function init() {
		// Load the bridge interface
		$this->load_bridge_interface();
		
		// Load available bridges
		$this->load_bridges();
		
		// Allow bridges to register themselves
		do_action( 'b2bsk_register_bridges', $this );
		
		// Initialize bridges whose target plugins are active
		$this->initialize_active_bridges();
	}

	/**
	 * Load the bridge interface
	 */
	private function load_bridge_interface() {
		require_once B2B_SALES_KIT_DIR . 'includes/modules/integrations/interface-b2bsk-bridge.php';
	}

	/**
	 * Load available bridge files
	 */
	private function load_bridges() {
		// Load WCML bridge
		$wcml_bridge_file = B2B_SALES_KIT_DIR . 'includes/modules/integrations/bridges/wcml-multi-currency/class-b2bsk-bridge-wcml.php';
		if ( file_exists( $wcml_bridge_file ) ) {
			require_once $wcml_bridge_file;
		}
		
		// Load PDF Invoices bridge
		$pdf_bridge_file = B2B_SALES_KIT_DIR . 'includes/modules/integrations/bridges/pdf-invoices/class-b2bsk-bridge-pdf-invoices.php';
		if ( file_exists( $pdf_bridge_file ) ) {
			require_once $pdf_bridge_file;
		}
		
		// Load Table Rate Shipping bridge
		$table_rate_bridge_file = B2B_SALES_KIT_DIR . 'includes/modules/integrations/bridges/table-rate-shipping/class-b2bsk-bridge-table-rate.php';
		if ( file_exists( $table_rate_bridge_file ) ) {
			require_once $table_rate_bridge_file;
		}
	}

	/**
	 * Register a bridge with the hub
	 *
	 * @param string $id Bridge identifier
	 * @param string $class_name Fully qualified class name of the bridge
	 */
	public function register_bridge( $id, $class_name ) {
		if ( class_exists( $class_name ) ) {
			$this->registered_bridges[ $id ] = $class_name;
		}
	}

	/**
	 * Initialize bridges whose target plugins are active
	 *
	 * Loops through registered bridges, checks if their target plugin is active,
	 * and initializes those bridges that pass the check.
	 */
	private function initialize_active_bridges() {
		foreach ( $this->registered_bridges as $id => $class_name ) {
			$bridge = new $class_name();
			
			// Only initialize if the target plugin is active
			if ( $bridge->is_target_plugin_active() ) {
				$bridge->init();
				$this->active_bridges[ $id ] = $bridge;
			}
		}
	}

	/**
	 * Get all active bridge instances
	 *
	 * @return array Array of active bridge instances
	 */
	public function get_active_bridges() {
		return $this->active_bridges;
	}

	/**
	 * Get a specific active bridge by ID
	 *
	 * @param string $id Bridge identifier
	 * @return mixed Bridge instance or null if not found
	 */
	public function get_active_bridge( $id ) {
		return isset( $this->active_bridges[ $id ] ) ? $this->active_bridges[ $id ] : null;
	}

	/**
	 * Check if a specific bridge is active
	 *
	 * @param string $id Bridge identifier
	 * @return bool True if bridge is active, false otherwise
	 */
	public function is_bridge_active( $id ) {
		return isset( $this->active_bridges[ $id ] );
	}

	/**
	 * Get all registered bridges (both active and inactive)
	 *
	 * @return array Array of registered bridge class names
	 */
	public function get_registered_bridges() {
		return $this->registered_bridges;
	}

	/**
	 * Render the admin page for integrations
	 */
	public function render_admin_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Third-Party Integrations', 'b2b-sales-kit' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Manage connections between B2B Sales Kit and other WooCommerce plugins.', 'b2b-sales-kit' ); ?></p>

			<div class="b2bsk-integrations-dashboard">
				<div class="integrations-overview">
					<h2><?php esc_html_e( 'Integration Status', 'b2b-sales-kit' ); ?></h2>
					
					<?php $this->render_bridge_status_cards(); ?>
				</div>

				<div class="integrations-help">
					<h2><?php esc_html_e( 'Available Integrations', 'b2b-sales-kit' ); ?></h2>
					<?php $this->render_available_integrations(); ?>
				</div>
			</div>

			<style>
			.b2bsk-integrations-dashboard {
				display: grid;
				grid-template-columns: 2fr 1fr;
				gap: 20px;
				margin-top: 20px;
			}
			.bridge-status-card {
				background: #fff;
				border: 1px solid #ccd0d4;
				border-radius: 4px;
				padding: 20px;
				margin-bottom: 15px;
			}
			.bridge-status-card.active {
				border-left: 4px solid #00a32a;
			}
			.bridge-status-card.inactive {
				border-left: 4px solid #dba617;
			}
			.bridge-status-card h3 {
				margin: 0 0 10px 0;
				font-size: 16px;
			}
			.bridge-status {
				display: inline-block;
				padding: 4px 8px;
				border-radius: 3px;
				font-size: 12px;
				font-weight: 600;
				text-transform: uppercase;
			}
			.bridge-status.active {
				background: #d4edda;
				color: #155724;
			}
			.bridge-status.inactive {
				background: #fff3cd;
				color: #856404;
			}
			.integrations-help {
				background: #f8f9fa;
				padding: 20px;
				border-radius: 4px;
			}
			.integration-info {
				background: #fff;
				border: 1px solid #ddd;
				border-radius: 4px;
				padding: 15px;
				margin-bottom: 10px;
			}
			.integration-info h4 {
				margin: 0 0 8px 0;
				color: #0073aa;
			}
			</style>
		</div>
		<?php
	}

	/**
	 * Render bridge status cards
	 */
	private function render_bridge_status_cards() {
		$all_bridges = $this->get_registered_bridges();
		$active_bridges = $this->get_active_bridges();

		if ( empty( $all_bridges ) ) {
			echo '<p>' . esc_html__( 'No integration bridges are currently registered.', 'b2b-sales-kit' ) . '</p>';
			return;
		}

		foreach ( $all_bridges as $bridge_id => $bridge_class ) {
			$bridge = new $bridge_class();
			$is_active = isset( $active_bridges[ $bridge_id ] );
			$status_class = $is_active ? 'active' : 'inactive';
			$status_text = $is_active ? __( 'Active', 'b2b-sales-kit' ) : __( 'Inactive', 'b2b-sales-kit' );
			
			?>
			<div class="bridge-status-card <?php echo esc_attr( $status_class ); ?>">
				<h3><?php echo esc_html( $bridge->get_name() ); ?></h3>
				<p><strong><?php esc_html_e( 'Target Plugin:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $bridge->get_target_plugin_name() ); ?></p>
				<p><strong><?php esc_html_e( 'Status:', 'b2b-sales-kit' ); ?></strong> <span class="bridge-status <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status_text ); ?></span></p>
				<?php if ( ! $is_active ) : ?>
					<p class="description"><?php esc_html_e( 'This integration is not active because the target plugin is not installed or activated.', 'b2b-sales-kit' ); ?></p>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'This integration is active and working.', 'b2b-sales-kit' ); ?></p>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	/**
	 * Render available integrations information
	 */
	private function render_available_integrations() {
		$integrations = array(
			array(
				'name' => 'WCML Multi-Currency',
				'plugin' => 'WooCommerce Multilingual & Multicurrency',
				'description' => 'Enables B2B pricing with automatic currency conversion and manual price overrides per group/currency combination.',
				'features' => array(
					'Automatic currency conversion',
					'Manual price overrides',
					'Cart synchronization',
					'Import/export support'
				)
			),
			array(
				'name' => 'PDF Invoices & Packing Slips',
				'plugin' => 'PDF Invoices & Packing Slips for WooCommerce',
				'description' => 'Displays B2B-specific data on generated PDF documents including group information, PO numbers, custom fields, and pricing transparency.',
				'features' => array(
					'B2B group information display',
					'Purchase order numbers on documents',
					'Custom field display (VAT ID, Tax Exempt)',
					'Pricing rule transparency',
					'Customizable filename generation',
					'Conditional packing slip pricing',
					'Total savings display'
				)
			),
			array(
				'name' => 'Table Rate Shipping',
				'plugin' => 'Table Rate Shipping for WooCommerce / Flexible Shipping',
				'description' => 'Enable B2B-specific shipping rates based on customer groups, with custom rates, free shipping thresholds, and rate modifiers.',
				'features' => array(
					'Group-based shipping rates',
					'Percentage or fixed rate modifiers',
					'Custom free shipping thresholds',
					'Min/max shipping cost limits',
					'Support for multiple table rate plugins',
					'Zone-specific B2B configurations'
				)
			)
		);

		foreach ( $integrations as $integration ) {
			?>
			<div class="integration-info">
				<h4><?php echo esc_html( $integration['name'] ); ?></h4>
				<p><strong><?php esc_html_e( 'Integrates with:', 'b2b-sales-kit' ); ?></strong> <?php echo esc_html( $integration['plugin'] ); ?></p>
				<p><?php echo esc_html( $integration['description'] ); ?></p>
				<ul>
					<?php foreach ( $integration['features'] as $feature ) : ?>
						<li><?php echo esc_html( $feature ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
			<?php
		}
		?>
		<div class="integration-info">
			<h4><?php esc_html_e( 'Need a Custom Integration?', 'b2b-sales-kit' ); ?></h4>
			<p><?php esc_html_e( 'The B2B Sales Kit Integrations Hub provides a standardized way to connect with third-party plugins. Developers can create custom bridges using our Bridge Interface.', 'b2b-sales-kit' ); ?></p>
			<p><a href="#" target="_blank"><?php esc_html_e( 'View Developer Documentation', 'b2b-sales-kit' ); ?></a></p>
		</div>
		<?php
	}
}
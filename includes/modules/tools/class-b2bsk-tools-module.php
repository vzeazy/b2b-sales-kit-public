<?php
/**
 * Tools Module
 *
 * Handles import/export tools and administrative utilities.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tools
 */

namespace B2BSalesKit\Modules\Tools;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Tools Module class.
 */
class B2BSK_Tools_Module implements B2BSK_Module_Interface {

	/**
	 * Initialize the module.
	 */
	public function init() {
		if ( is_admin() ) {
			$this->init_admin();
		}
		$this->setup_conditional_features();
	}

	/**
	 * Setup features that depend on other modules.
	 */
	private function setup_conditional_features() {
		// Always register AJAX handlers - module checks are done within handlers
		add_action( 'wp_ajax_b2b_sales_kit_export_groups', array( $this, 'export_groups_data' ) );
		add_action( 'wp_ajax_b2b_sales_kit_export_pricing_rules', array( $this, 'export_pricing_rules' ) );
		add_action( 'wp_ajax_b2b_sales_kit_export_visibility_rules', array( $this, 'export_visibility_rules' ) );
		add_action( 'wp_ajax_b2b_sales_kit_export_offers', array( $this, 'export_offers_data' ) );
		add_action( 'wp_ajax_b2b_sales_kit_export_quantity_rules', array( $this, 'export_quantity_rules' ) );
		add_action( 'wp_ajax_b2b_sales_kit_export_quantity_template', array( $this, 'export_quantity_template' ) );
		add_action( 'wp_ajax_b2b_sales_kit_export_group_pricing', array( $this, 'export_group_pricing' ) );
		
		// Import handlers only for active modules
		if ( $this->is_module_active( 'groups' ) ) {
			add_action( 'admin_post_b2bsk_import_groups', array( $this, 'handle_groups_import' ) );
		}

		if ( $this->is_module_active( 'dynamic_rules' ) ) {
			add_action( 'admin_post_b2bsk_import_pricing_rules', array( $this, 'handle_pricing_rules_import' ) );
		}

		if ( $this->is_module_active( 'product_quantity_rules' ) ) {
			add_action( 'admin_post_b2bsk_quantity_import', array( $this, 'handle_quantity_import' ) );
		}

		if ( $this->is_module_active( 'visibility' ) ) {
			add_action( 'admin_post_b2bsk_import_visibility', array( $this, 'handle_visibility_import' ) );
		}
	}

	/**
	 * Check if a module is active.
	 *
	 * @param string $module_id Module ID to check.
	 * @return bool True if module is active.
	 */
	private function is_module_active( $module_id ) {
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			return false;
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			return false;
		}

		return $module_manager->is_module_active( $module_id );
	}

	/**
	 * Initialize admin functionality.
	 */
	private function init_admin() {
		// Register AJAX handlers.
		add_action( 'wp_ajax_b2b_sales_kit_download_price_list', array( $this, 'download_price_list' ) );
		add_action( 'admin_post_b2bsk_price_import', array( $this, 'handle_price_import' ) );
		
		// Enqueue scripts.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}


	/**
	 * Enqueue scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'b2b-sales-kit_page_b2b-sales-kit-tools' !== $hook ) {
			return;
		}

		// Enqueue global admin tabs system first
		wp_enqueue_script(
			'b2bsk-admin-tabs',
			B2B_SALES_KIT_URL . 'assets/js/admin-tabs.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_enqueue_script(
			'b2bsk-tools',
			B2B_SALES_KIT_URL . 'assets/js/tools.js',
			array( 'jquery', 'b2bsk-admin-tabs' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_localize_script(
			'b2bsk-tools',
			'b2bsk_tools',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_tools' ),
				'strings'  => array(
					'downloading'    => __( 'Downloading...', 'b2b-sales-kit' ),
					'processing'     => __( 'Processing import...', 'b2b-sales-kit' ),
					'import_success' => __( 'Import completed successfully!', 'b2b-sales-kit' ),
					'import_error'   => __( 'Import failed. Please check the file format.', 'b2b-sales-kit' ),
				),
			)
		);
	}

	/**
	 * Render the tools admin page.
	 */
	public function render_tools_page() {
		// Use the admin page shell for consistent styling
		if ( function_exists('b2bsk') && b2bsk()->get_core() && b2bsk()->get_core()->get_admin() ) {
			b2bsk()->get_core()->get_admin()->render_admin_page_shell( 'tools', __( 'B2B Sales Kit Tools', 'b2b-sales-kit' ) );
		} else {
			echo '<div class="wrap b2bsk-admin b2bsk-tools">';
			echo '<h1 class="wp-heading-inline">' . esc_html__( 'B2B Sales Kit Tools', 'b2b-sales-kit' ) . '</h1>';
			echo '<hr class="wp-header-end">';
		}
		?>
		
		<div class="b2bsk-tabs-container">
			<nav class="b2bsk-tabs-nav" role="tablist">
				<a href="#price-tools" class="b2bsk-tab active" data-tab="price-tools" role="tab" aria-selected="true">
					<span class="dashicons dashicons-download"></span>
					<?php esc_html_e( 'Price Import/Export', 'b2b-sales-kit' ); ?>
				</a>
				<a href="#module-tools" class="b2bsk-tab" data-tab="module-tools" role="tab" aria-selected="false">
					<span class="dashicons dashicons-admin-plugins"></span>
					<?php esc_html_e( 'Module Data', 'b2b-sales-kit' ); ?>
				</a>
				<?php if ( $this->is_module_active( 'visibility' ) ) : ?>
				<a href="#visibility-tools" class="b2bsk-tab" data-tab="visibility-tools" role="tab" aria-selected="false">
					<span class="dashicons dashicons-visibility"></span>
					<?php esc_html_e( 'Visibility Import/Export', 'b2b-sales-kit' ); ?>
				</a>
				<?php endif; ?>
				<a href="#quantity-tools" class="b2bsk-tab" data-tab="quantity-tools" role="tab" aria-selected="false">
					<span class="dashicons dashicons-admin-settings"></span>
					<?php esc_html_e( 'Quantity Rules', 'b2b-sales-kit' ); ?>
				</a>
			</nav>
		</div>
		
		<div class="b2bsk-tab-content-wrapper">
			<div id="price-tools" class="b2bsk-tab-content active" role="tabpanel">
				<?php $this->render_price_tools_tab(); ?>
			</div>

			<div id="module-tools" class="b2bsk-tab-content" role="tabpanel">
				<?php $this->render_module_tools_tab(); ?>
			</div>

			<?php if ( $this->is_module_active( 'visibility' ) ) : ?>
			<div id="visibility-tools" class="b2bsk-tab-content" role="tabpanel">
				<?php $this->render_visibility_tools_tab(); ?>
			</div>
			<?php endif; ?>

			<div id="quantity-tools" class="b2bsk-tab-content" role="tabpanel">
				<?php $this->render_quantity_tools_tab(); ?>
			</div>
		</div>
		
		<?php
		// Close the admin page shell
		if ( function_exists('b2bsk') && b2bsk()->get_core() && b2bsk()->get_core()->get_admin() ) {
			b2bsk()->get_core()->get_admin()->render_admin_page_footer();
		} else {
			echo '</div>';
		}
	}

	/**
	 * Render the price tools tab.
	 */
	private function render_price_tools_tab() {
		?>
		<div class="b2bsk-dashboard-widgets wide">
				<div class="b2bsk-widget card-style">
					<h3>
						<span class="dashicons dashicons-download"></span>
						<?php esc_html_e( 'Export Price List', 'b2b-sales-kit' ); ?>
					</h3>
					<div class="widget-content">
						<p class="description"><?php esc_html_e( 'Download a comprehensive CSV file containing all product prices including B2B group-specific pricing, tiered pricing, and sale prices.', 'b2b-sales-kit' ); ?></p>
						
						<div class="export-actions">
							<button type="button" id="download-price-list" class="button button-primary">
								<span class="dashicons dashicons-download"></span>
								<?php esc_html_e( 'Download Price List (CSV)', 'b2b-sales-kit' ); ?>
							</button>
						</div>
						
						<div id="download-status" class="status-message"></div>
						
						<div class="export-info">
							<h4><?php esc_html_e( 'Export Includes:', 'b2b-sales-kit' ); ?></h4>
							<ul>
								<li><?php esc_html_e( 'Product ID, SKU, and Name', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( 'Regular and Sale Prices (B2C)', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( 'Group-specific pricing for all B2B groups', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( 'Tiered pricing structures', 'b2b-sales-kit' ); ?></li>
							</ul>
						</div>
					</div>
				</div>

				<div class="b2bsk-widget card-style">
				<h3>
					<span class="dashicons dashicons-upload"></span>
					<?php esc_html_e( 'Import Price List', 'b2b-sales-kit' ); ?>
				</h3>
				<div class="widget-content">
					<p class="description"><?php esc_html_e( 'Upload a CSV file to update product prices in bulk. Use the same format as the exported file for best compatibility.', 'b2b-sales-kit' ); ?></p>
					
					<?php
					// Display import results if any
					if ( isset( $_GET['import_result'] ) ) {
						$result = sanitize_text_field( $_GET['import_result'] );
						if ( 'success' === $result ) {
							$updated = isset( $_GET['updated'] ) ? absint( $_GET['updated'] ) : 0;
							echo '<div class="notice notice-success inline"><p>' . 
								sprintf( 
									/* translators: %d: number of products updated */
									esc_html__( 'Import completed successfully! %d products updated.', 'b2b-sales-kit' ),
									$updated
								) . '</p></div>';
						} elseif ( 'error' === $result ) {
							$message = isset( $_GET['message'] ) ? sanitize_text_field( $_GET['message'] ) : __( 'Unknown error occurred.', 'b2b-sales-kit' );
							echo '<div class="notice notice-error inline"><p>' . esc_html( $message ) . '</p></div>';
						}
					}
					?>
					
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="import-form">
						<?php wp_nonce_field( 'b2bsk_price_import', 'b2bsk_price_import_nonce' ); ?>
						<input type="hidden" name="action" value="b2bsk_price_import">
						
						<div class="file-upload-section">
							<label for="price_import_file" class="file-label">
								<span class="dashicons dashicons-media-default"></span>
								<?php esc_html_e( 'Select CSV File', 'b2b-sales-kit' ); ?>
							</label>
							<input type="file" id="price_import_file" name="price_import_file" accept=".csv" required class="file-input">
							<p class="file-description"><?php esc_html_e( 'Choose a CSV file with pricing data to import.', 'b2b-sales-kit' ); ?></p>
						</div>
						
						<div class="import-actions">
							<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Upload and Import Prices', 'b2b-sales-kit' ); ?>">
						</div>
					</form>
					
					<div class="import-help">
						<h4><?php esc_html_e( 'Import Guidelines:', 'b2b-sales-kit' ); ?></h4>
						<ul>
							<li><?php esc_html_e( 'Use the exported CSV format for best results', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( 'Include Product ID or SKU for product identification', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( 'Leave fields empty to keep existing values', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( 'Backup your data before importing', 'b2b-sales-kit' ); ?></li>
						</ul>
					</div>
				</div>
		</div>
		</div>
		<?php
	}

	/**
	 * Render the module tools tab.
	 */
	private function render_module_tools_tab() {
		?>
		<div class="b2bsk-dashboard-widgets wide">
			<!-- DEBUG: Groups active: <?php echo $this->is_module_active( 'groups' ) ? 'YES' : 'NO'; ?> -->
			<?php if ( $this->is_module_active( 'groups' ) ) : ?>
			<div class="b2bsk-widget card-style">
				<h3>
					<span class="dashicons dashicons-groups"></span>
					<?php esc_html_e( 'Groups Data', 'b2b-sales-kit' ); ?>
				</h3>
				<div class="widget-content">
					<p class="description"><?php esc_html_e( 'Export customer groups, assignments, and settings.', 'b2b-sales-kit' ); ?></p>
					<div class="export-actions">
						<button type="button" class="button button-primary" data-export="groups">
							<span class="dashicons dashicons-download"></span>
							<?php esc_html_e( 'Export Groups', 'b2b-sales-kit' ); ?>
						</button>
					</div>
				</div>
			</div>
			<?php endif; ?>

			<?php if ( $this->is_module_active( 'dynamic_rules' ) ) : ?>
			<div class="b2bsk-widget card-style">
				<h3>
					<span class="dashicons dashicons-tag"></span>
					<?php esc_html_e( 'Pricing Rules', 'b2b-sales-kit' ); ?>
				</h3>
				<div class="widget-content">
					<p class="description"><?php esc_html_e( 'Export dynamic pricing rules and configurations.', 'b2b-sales-kit' ); ?></p>
					<div class="export-actions">
						<button type="button" class="button button-primary" data-export="pricing_rules">
							<span class="dashicons dashicons-download"></span>
							<?php esc_html_e( 'Export Rules', 'b2b-sales-kit' ); ?>
						</button>
					</div>
				</div>
			</div>
			<?php endif; ?>

			<?php if ( $this->is_module_active( 'offers' ) ) : ?>
			<div class="b2bsk-widget card-style">
				<h3>
					<span class="dashicons dashicons-megaphone"></span>
					<?php esc_html_e( 'Offers & Promotions', 'b2b-sales-kit' ); ?>
				</h3>
				<div class="widget-content">
					<p class="description"><?php esc_html_e( 'Export special offers and promotions.', 'b2b-sales-kit' ); ?></p>
					<div class="export-actions">
						<button type="button" class="button button-primary" data-export="offers">
							<span class="dashicons dashicons-download"></span>
							<?php esc_html_e( 'Export Offers', 'b2b-sales-kit' ); ?>
						</button>
					</div>
				</div>
			</div>
			<?php endif; ?>

			<?php if ( ! $this->has_any_module_exports() ) : ?>
			<div class="b2bsk-widget card-style">
				<h3>
					<span class="dashicons dashicons-info"></span>
					<?php esc_html_e( 'No Exports Available', 'b2b-sales-kit' ); ?>
				</h3>
				<div class="widget-content">
					<p class="description"><?php esc_html_e( 'Activate optional modules to see export options.', 'b2b-sales-kit' ); ?></p>
					<div class="export-actions">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=b2b-sales-kit-modules' ) ); ?>" class="button button-primary">
							<span class="dashicons dashicons-admin-plugins"></span>
							<?php esc_html_e( 'Activate Modules', 'b2b-sales-kit' ); ?>
						</a>
					</div>
				</div>
			</div>
			<?php endif; ?>

			<!-- System Status full width below -->
			<div class="b2bsk-widget card-style">
				<h3>
					<span class="dashicons dashicons-admin-tools"></span>
					<?php esc_html_e( 'System Information', 'b2b-sales-kit' ); ?>
				</h3>
				<div class="widget-content">
					<p class="description"><?php esc_html_e( 'View active modules and system status for troubleshooting.', 'b2b-sales-kit' ); ?></p>
					
					<?php $this->render_system_status(); ?>
					
					<div class="export-actions">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=b2b-sales-kit-modules' ) ); ?>" class="button button-secondary">
							<span class="dashicons dashicons-admin-plugins"></span>
							<?php esc_html_e( 'Manage Modules', 'b2b-sales-kit' ); ?>
						</a>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Check if any module exports are available.
	 *
	 * @return bool True if any module exports are available.
	 */
	private function has_any_module_exports() {
		return $this->is_module_active( 'groups' ) || 
		       $this->is_module_active( 'dynamic_rules' ) || 
		       $this->is_module_active( 'visibility' ) || 
		       $this->is_module_active( 'offers' );
	}

	/**
	 * Render system status information.
	 */
	private function render_system_status() {
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			echo '<p class="error">' . esc_html__( 'Module Manager not available.', 'b2b-sales-kit' ) . '</p>';
			return;
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			echo '<p class="error">' . esc_html__( 'Module Manager not initialized.', 'b2b-sales-kit' ) . '</p>';
			return;
		}

		$modules = $module_manager->get_registered_modules();
		$active_modules = get_option( 'b2b_sales_kit_active_modules', array() );

		$active_count = count( array_filter( $active_modules, function( $status ) { 
			return $status === 'yes'; 
		} ) );
		?>
		<div class="system-status">
			<div class="status-summary">
				<div class="status-item">
					<span class="status-label"><?php esc_html_e( 'Active Modules:', 'b2b-sales-kit' ); ?></span>
					<span class="status-value"><?php echo esc_html( $active_count ); ?>/<?php echo esc_html( count( $modules ) ); ?></span>
				</div>
				<div class="status-item">
					<span class="status-label"><?php esc_html_e( 'Groups Module:', 'b2b-sales-kit' ); ?></span>
					<span class="status-value <?php echo $this->is_module_active( 'groups' ) ? 'active' : 'inactive'; ?>">
						<?php echo $this->is_module_active( 'groups' ) ? esc_html__( 'Active', 'b2b-sales-kit' ) : esc_html__( 'Inactive', 'b2b-sales-kit' ); ?>
					</span>
				</div>
				<div class="status-item">
					<span class="status-label"><?php esc_html_e( 'Dynamic Rules:', 'b2b-sales-kit' ); ?></span>
					<span class="status-value <?php echo $this->is_module_active( 'dynamic_rules' ) ? 'active' : 'inactive'; ?>">
						<?php echo $this->is_module_active( 'dynamic_rules' ) ? esc_html__( 'Active', 'b2b-sales-kit' ) : esc_html__( 'Inactive', 'b2b-sales-kit' ); ?>
					</span>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the visibility tools tab.
	 */
	private function render_visibility_tools_tab() {
		?>
		<div class="b2bsk-dashboard-widgets wide">
				<div class="b2bsk-widget card-style">
					<h3>
						<span class="dashicons dashicons-download"></span>
						<?php esc_html_e( 'Export Visibility Rules', 'b2b-sales-kit' ); ?>
					</h3>
					<div class="widget-content">
						<p class="description"><?php esc_html_e( 'Download product visibility rules or generate a template for bulk editing.', 'b2b-sales-kit' ); ?></p>
						
						<div class="export-actions">
							<button type="button" class="button button-primary" data-export="visibility_rules" data-export-type="all">
								<span class="dashicons dashicons-media-spreadsheet"></span>
								<?php esc_html_e( 'Download Template (All Products)', 'b2b-sales-kit' ); ?>
							</button>
							<button type="button" class="button button-secondary" data-export="visibility_rules" data-export-type="custom">
								<span class="dashicons dashicons-download"></span>
								<?php esc_html_e( 'Export Active Rules Only', 'b2b-sales-kit' ); ?>
							</button>
						</div>
						
						<div id="visibility-export-status" class="status-message"></div>

						<div class="export-info">
							<h4><?php esc_html_e( 'Export Options:', 'b2b-sales-kit' ); ?></h4>
							<ul>
								<li><strong><?php esc_html_e( 'Template:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'All products for bulk editing', 'b2b-sales-kit' ); ?></li>
								<li><strong><?php esc_html_e( 'Active Rules:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Only products with existing rules', 'b2b-sales-kit' ); ?></li>
							</ul>
						</div>
					</div>
				</div>

				<div class="b2bsk-widget card-style">
					<h3>
						<span class="dashicons dashicons-upload"></span>
						<?php esc_html_e( 'Import Visibility Rules', 'b2b-sales-kit' ); ?>
					</h3>
					<div class="widget-content">
						<p class="description"><?php esc_html_e( 'Upload CSV to update product visibility rules in bulk. Use the template download for best compatibility.', 'b2b-sales-kit' ); ?></p>
						
						<?php
						// Display import results if any
						if ( isset( $_GET['import_result'] ) && isset( $_GET['import_type'] ) && 'visibility' === $_GET['import_type'] ) {
							$result = sanitize_text_field( $_GET['import_result'] );
							if ( 'success' === $result ) {
								$updated = isset( $_GET['updated'] ) ? absint( $_GET['updated'] ) : 0;
								echo '<div class="notice notice-success inline"><p>' . 
									sprintf( 
										/* translators: %d: number of products updated */
										esc_html__( 'Import completed! %d products updated.', 'b2b-sales-kit' ),
										$updated
									) . '</p></div>';
							} elseif ( 'error' === $result ) {
								$message = isset( $_GET['message'] ) ? sanitize_text_field( $_GET['message'] ) : __( 'Unknown error occurred.', 'b2b-sales-kit' );
								echo '<div class="notice notice-error inline"><p>' . esc_html( $message ) . '</p></div>';
							}
						}
						?>
						
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="import-form compact">
							<?php wp_nonce_field( 'b2bsk_visibility_import', 'b2bsk_visibility_import_nonce' ); ?>
							<input type="hidden" name="action" value="b2bsk_import_visibility">
							
							<div class="file-upload-section">
								<label for="visibility_import_file" class="file-label">
									<span class="dashicons dashicons-media-default"></span>
									<?php esc_html_e( 'Select CSV File', 'b2b-sales-kit' ); ?>
								</label>
								<input type="file" id="visibility_import_file" name="visibility_import_file" accept=".csv" required class="file-input">
								<p class="file-description"><?php esc_html_e( 'Choose a CSV file to import.', 'b2b-sales-kit' ); ?></p>
							</div>
							
							<div class="import-actions">
								<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Import Visibility Rules', 'b2b-sales-kit' ); ?>">
							</div>
						</form>
					</div>
				</div>
		</div>
		
		<!-- Visibility Management Guide (Full Width) -->
		<div class="b2bsk-dashboard-widgets">
			<!-- Full-width help section -->
			<div class="b2bsk-widget card-style">
				<h3>
					<span class="dashicons dashicons-editor-help"></span>
					<?php esc_html_e( 'Visibility Management Guide', 'b2b-sales-kit' ); ?>
				</h3>
				<div class="widget-content">
					<p class="description"><?php esc_html_e( 'Complete guide for managing product visibility rules through CSV import/export. Follow these guidelines for best results.', 'b2b-sales-kit' ); ?></p>
					
					<div class="help-grid">
						<div class="help-section">
							<h4><?php esc_html_e( 'CSV Format Requirements', 'b2b-sales-kit' ); ?></h4>
							<ul>
								<li><strong><?php esc_html_e( 'Product ID:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Numeric product ID (preferred)', 'b2b-sales-kit' ); ?></li>
								<li><strong><?php esc_html_e( 'SKU:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Product SKU (fallback identifier)', 'b2b-sales-kit' ); ?></li>
								<li><strong><?php esc_html_e( 'B2B Only:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( '"yes" or "no" - restrict to B2B users only', 'b2b-sales-kit' ); ?></li>
								<li><strong><?php esc_html_e( 'B2C Only:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( '"yes" or "no" - restrict to B2C users only', 'b2b-sales-kit' ); ?></li>
								<li><strong><?php esc_html_e( 'Allowed Groups:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Comma-separated group IDs: "123,456,789"', 'b2b-sales-kit' ); ?></li>
							</ul>
						</div>
						
						<div class="help-section">
							<h4><?php esc_html_e( 'Customer Group Reference', 'b2b-sales-kit' ); ?></h4>
							<?php
							// Get all customer groups for reference
							$groups = get_posts( array(
								'post_type'      => 'b2bsk_group',
								'posts_per_page' => -1,
								'post_status'    => 'publish',
								'orderby'        => 'title',
								'order'          => 'ASC',
							) );
							
							if ( ! empty( $groups ) ) : ?>
								<p class="description"><?php esc_html_e( 'Use these Group IDs in your CSV files:', 'b2b-sales-kit' ); ?></p>
								<div class="group-reference-table">
									<table class="wp-list-table widefat fixed striped">
										<thead>
											<tr>
												<th><?php esc_html_e( 'Group ID', 'b2b-sales-kit' ); ?></th>
												<th><?php esc_html_e( 'Group Name', 'b2b-sales-kit' ); ?></th>
											</tr>
										</thead>
										<tbody>
											<?php foreach ( $groups as $group ) : ?>
											<tr>
												<td><code><?php echo esc_html( $group->ID ); ?></code></td>
												<td><?php echo esc_html( $group->post_title ); ?></td>
											</tr>
											<?php endforeach; ?>
										</tbody>
									</table>
								</div>
								<p class="description">
									<strong><?php esc_html_e( 'Example:', 'b2b-sales-kit' ); ?></strong> 
									<?php esc_html_e( 'To allow multiple groups, use: ', 'b2b-sales-kit' ); ?>
									<code><?php echo esc_html( implode( ',', array_slice( wp_list_pluck( $groups, 'ID' ), 0, min( 3, count( $groups ) ) ) ) ); ?></code>
								</p>
							<?php else : ?>
								<p class="description">
									<span class="dashicons dashicons-info"></span>
									<?php esc_html_e( 'No customer groups found. Create groups first to use group-based visibility rules.', 'b2b-sales-kit' ); ?>
									<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=b2bsk_group' ) ); ?>" class="button button-secondary button-small">
										<?php esc_html_e( 'Manage Groups', 'b2b-sales-kit' ); ?>
									</a>
								</p>
							<?php endif; ?>
						</div>
						
						<div class="help-section">
							<h4><?php esc_html_e( 'Best Practices', 'b2b-sales-kit' ); ?></h4>
							<ul>
								<li><?php esc_html_e( 'Always start with the exported template', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( 'Test imports on small product batches first', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( 'Leave fields empty to preserve existing values', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( 'Copy group IDs from the reference table above', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( 'Backup existing rules before major changes', 'b2b-sales-kit' ); ?></li>
							</ul>
						</div>
						
						<div class="help-section">
							<h4><?php esc_html_e( 'Troubleshooting', 'b2b-sales-kit' ); ?></h4>
							<ul>
								<li><strong><?php esc_html_e( 'Product not found:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Check Product ID and SKU accuracy', 'b2b-sales-kit' ); ?></li>
								<li><strong><?php esc_html_e( 'Invalid group IDs:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Use IDs from reference table above', 'b2b-sales-kit' ); ?></li>
								<li><strong><?php esc_html_e( 'Changes not visible:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Cache clearing is automatic, check user permissions', 'b2b-sales-kit' ); ?></li>
								<li><strong><?php esc_html_e( 'File upload issues:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Ensure CSV format and file size limits', 'b2b-sales-kit' ); ?></li>
							</ul>
						</div>
					</div>
				</div>
		</div>
	</div>
		<?php
	}

	/**
	 * Render the quantity tools tab.
	 */
	private function render_quantity_tools_tab() {
		// Check if Product Quantity Rules module is active
		if ( ! $this->is_module_active( 'product_quantity_rules' ) ) {
			?>
			<div class="b2bsk-dashboard-widgets">
				<div class="b2bsk-widget card-style">
					<h3>
						<span class="dashicons dashicons-info"></span>
						<?php esc_html_e( 'Module Not Active', 'b2b-sales-kit' ); ?>
					</h3>
					<div class="widget-content">
						<p class="description"><?php esc_html_e( 'The Product Quantity Rules module must be activated to use quantity import/export tools.', 'b2b-sales-kit' ); ?></p>
						<div class="export-actions">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=b2b-sales-kit-modules' ) ); ?>" class="button button-primary">
								<span class="dashicons dashicons-admin-plugins"></span>
								<?php esc_html_e( 'Activate Module', 'b2b-sales-kit' ); ?>
							</a>
						</div>
					</div>
				</div>
			</div>
			<?php
			return;
		}
		?>
		<div class="b2bsk-dashboard-widgets wide">
			<!-- Export and Import widgets side by side -->
				<div class="b2bsk-widget card-style">
					<h3>
						<span class="dashicons dashicons-download"></span>
						<?php esc_html_e( 'Export Quantity Rules', 'b2b-sales-kit' ); ?>
					</h3>
					<div class="widget-content">
						<p class="description"><?php esc_html_e( 'Download quantity rules for all products in CSV format.', 'b2b-sales-kit' ); ?></p>
						
						<div class="export-actions">
							<button type="button" class="button button-primary" data-export="quantity_rules">
								<span class="dashicons dashicons-download"></span>
								<?php esc_html_e( 'Export Active Rules', 'b2b-sales-kit' ); ?>
							</button>
							<button type="button" class="button button-secondary" data-export="quantity_template">
								<span class="dashicons dashicons-media-spreadsheet"></span>
								<?php esc_html_e( 'Download Template', 'b2b-sales-kit' ); ?>
							</button>
						</div>
						
						<div id="quantity-download-status" class="status-message"></div>
						
						<div class="export-info">
							<h4><?php esc_html_e( 'Export Options:', 'b2b-sales-kit' ); ?></h4>
							<ul>
								<li><strong><?php esc_html_e( 'Active Rules:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Products with existing quantity rules', 'b2b-sales-kit' ); ?></li>
								<li><strong><?php esc_html_e( 'Template:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'All products for bulk rule creation', 'b2b-sales-kit' ); ?></li>
							</ul>
						</div>
					</div>
				</div>

				<div class="b2bsk-widget card-style">
					<h3>
						<span class="dashicons dashicons-upload"></span>
						<?php esc_html_e( 'Import Quantity Rules', 'b2b-sales-kit' ); ?>
					</h3>
					<div class="widget-content">
						<p class="description"><?php esc_html_e( 'Upload CSV to update quantity rules in bulk. Use the template download for a complete product list.', 'b2b-sales-kit' ); ?></p>
						
						<?php
						// Display import results if any
						if ( isset( $_GET['import_result'] ) && isset( $_GET['tab'] ) && 'quantity-tools' === $_GET['tab'] ) {
							$result = sanitize_text_field( $_GET['import_result'] );
							if ( 'success' === $result ) {
								$updated = isset( $_GET['updated'] ) ? absint( $_GET['updated'] ) : 0;
								echo '<div class="notice notice-success inline"><p>' . 
									sprintf( 
										/* translators: %d: number of products updated */
										esc_html__( 'Import completed! %d products updated.', 'b2b-sales-kit' ),
										$updated
									) . '</p></div>';
							} elseif ( 'error' === $result ) {
								$message = isset( $_GET['message'] ) ? sanitize_text_field( $_GET['message'] ) : __( 'Unknown error occurred.', 'b2b-sales-kit' );
								echo '<div class="notice notice-error inline"><p>' . esc_html( $message ) . '</p></div>';
							}
						}
						?>
						
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="import-form compact">
							<?php wp_nonce_field( 'b2bsk_quantity_import', 'b2bsk_quantity_import_nonce' ); ?>
							<input type="hidden" name="action" value="b2bsk_quantity_import">
							
							<div class="file-upload-section">
								<label for="quantity_import_file" class="file-label">
									<span class="dashicons dashicons-media-default"></span>
									<?php esc_html_e( 'Select CSV File', 'b2b-sales-kit' ); ?>
								</label>
								<input type="file" id="quantity_import_file" name="quantity_import_file" accept=".csv" required class="file-input">
								<p class="file-description"><?php esc_html_e( 'Choose a CSV file to import.', 'b2b-sales-kit' ); ?></p>
							</div>
							
							<div class="import-actions">
								<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Import Rules', 'b2b-sales-kit' ); ?>">
							</div>
						</form>
					</div>
				</div>
		</div>
		
		<!-- Bulk Quantity Rules Management (Full Width) -->
		<div class="b2bsk-dashboard-widgets">
			<!-- Bulk operations full width below -->
			<div class="b2bsk-widget card-style">
				<h3>
					<span class="dashicons dashicons-admin-settings"></span>
					<?php esc_html_e( 'Bulk Quantity Rules Management', 'b2b-sales-kit' ); ?>
				</h3>
				<div class="widget-content">
					<p class="description"><?php esc_html_e( 'Set minimum/maximum/step quantities for multiple products at once. Configure quantity rules by product selection and customer group.', 'b2b-sales-kit' ); ?></p>
					
					<form method="post" id="bulk-quantity-form" class="bulk-form">
						<?php wp_nonce_field( 'b2bsk_bulk_quantity', 'bulk_quantity_nonce' ); ?>
						
						<div class="form-sections">
							<div class="form-section">
								<h4><?php esc_html_e( 'Product Selection', 'b2b-sales-kit' ); ?></h4>
								<div class="form-grid">
									<div class="form-field">
										<label for="target_products"><?php esc_html_e( 'Target Products', 'b2b-sales-kit' ); ?></label>
										<select name="target_products" id="target_products" class="select-enhanced">
											<option value="all"><?php esc_html_e( 'All Products', 'b2b-sales-kit' ); ?></option>
											<option value="category"><?php esc_html_e( 'Products in Category', 'b2b-sales-kit' ); ?></option>
											<option value="tag"><?php esc_html_e( 'Products with Tag', 'b2b-sales-kit' ); ?></option>
										</select>
									</div>
									
									<div class="form-field" id="category-select" style="display: none;">
										<label for="product_category"><?php esc_html_e( 'Product Category', 'b2b-sales-kit' ); ?></label>
										<?php
										wp_dropdown_categories( array(
											'taxonomy'         => 'product_cat',
											'name'             => 'product_category',
											'id'               => 'product_category',
											'class'            => 'select-enhanced',
											'show_option_none' => __( 'Select a category', 'b2b-sales-kit' ),
											'hierarchical'     => true,
										) );
										?>
									</div>
								</div>
							</div>
							
							<div class="form-section">
								<h4><?php esc_html_e( 'Customer Group', 'b2b-sales-kit' ); ?></h4>
								<div class="form-field">
									<label for="target_group"><?php esc_html_e( 'Apply Rules To', 'b2b-sales-kit' ); ?></label>
									<select name="target_group" id="target_group" class="select-enhanced">
										<option value="b2c"><?php esc_html_e( 'B2C Users (Regular Customers)', 'b2b-sales-kit' ); ?></option>
										<?php
										$groups = get_posts( array(
											'post_type'      => 'b2bsk_group',
											'posts_per_page' => -1,
											'post_status'    => 'publish',
										) );
										foreach ( $groups as $group ) {
											echo '<option value="' . esc_attr( $group->ID ) . '">' . esc_html( $group->post_title ) . '</option>';
										}
										?>
									</select>
								</div>
							</div>
							
							<div class="form-section">
								<h4><?php esc_html_e( 'Quantity Rules', 'b2b-sales-kit' ); ?></h4>
								<div class="form-grid quantity-rules">
									<div class="form-field">
										<label for="min_quantity"><?php esc_html_e( 'Minimum Quantity', 'b2b-sales-kit' ); ?></label>
										<input type="number" id="min_quantity" name="min_quantity" min="0" step="1" placeholder="<?php esc_attr_e( 'Leave empty to keep current', 'b2b-sales-kit' ); ?>" class="number-input">
										<p class="field-description"><?php esc_html_e( 'Minimum quantity customers must order', 'b2b-sales-kit' ); ?></p>
									</div>
									
									<div class="form-field">
										<label for="max_quantity"><?php esc_html_e( 'Maximum Quantity', 'b2b-sales-kit' ); ?></label>
										<input type="number" id="max_quantity" name="max_quantity" min="0" step="1" placeholder="<?php esc_attr_e( 'Leave empty to keep current', 'b2b-sales-kit' ); ?>" class="number-input">
										<p class="field-description"><?php esc_html_e( 'Maximum quantity customers can order', 'b2b-sales-kit' ); ?></p>
									</div>
									
									<div class="form-field">
										<label for="step_quantity"><?php esc_html_e( 'Step Quantity', 'b2b-sales-kit' ); ?></label>
										<input type="number" id="step_quantity" name="step_quantity" min="1" step="1" placeholder="<?php esc_attr_e( 'Leave empty to keep current', 'b2b-sales-kit' ); ?>" class="number-input">
										<p class="field-description"><?php esc_html_e( 'Customers must order in multiples of this number', 'b2b-sales-kit' ); ?></p>
									</div>
								</div>
							</div>
						</div>
						
						<div class="form-actions">
							<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Update Quantity Rules', 'b2b-sales-kit' ); ?>">
							<button type="button" class="button button-secondary" onclick="document.getElementById('bulk-quantity-form').reset();">
								<?php esc_html_e( 'Reset Form', 'b2b-sales-kit' ); ?>
							</button>
						</div>
					</form>
					
					<div class="quantity-help">
						<h4><?php esc_html_e( 'Usage Tips:', 'b2b-sales-kit' ); ?></h4>
						<ul>
							<li><?php esc_html_e( 'Use minimum quantities to enforce bulk ordering', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( 'Set step quantities for products sold in packs (e.g., 6, 12, 24)', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( 'Maximum quantities help control inventory allocation', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( 'Different rules can be applied to different customer groups', 'b2b-sales-kit' ); ?></li>
						</ul>
					</div>
				</div>
		</div>
	</div>
		<?php
	}

	/**
	 * Handle price list download via AJAX.
	 */
	public function download_price_list() {
		// Verify nonce and capabilities.
		if ( ! check_ajax_referer( 'b2bsk_tools', 'nonce', false ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Set headers for CSV download.
		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename="b2bsk-price-list-' . date( 'Y-m-d' ) . '.csv"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Open output stream.
		$output = fopen( 'php://output', 'w' );

		// Generate CSV headers.
		$headers = $this->get_csv_headers();
		fputcsv( $output, $headers );

		// Get all products.
		$products = $this->get_products_for_export();

		foreach ( $products as $product ) {
			$row = $this->generate_product_csv_row( $product );
			fputcsv( $output, $row );
		}

		fclose( $output );
		exit;
	}

	/**
	 * Get CSV headers for price export.
	 *
	 * @return array CSV headers.
	 */
	private function get_csv_headers() {
		$headers = array(
			'Product ID',
			'SKU',
			'Product Name',
			'Regular Price (B2C)',
			'Sale Price (B2C)',
			'Tiered Price (B2C)',
		);

		// Add group-specific columns.
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		) );

		foreach ( $groups as $group ) {
			$group_name = $group->post_title;
			$headers[] = $group_name . ' Regular Price';
			$headers[] = $group_name . ' Sale Price';
			$headers[] = $group_name . ' Tiered Price';
		}

		return $headers;
	}

	/**
	 * Get products for export.
	 *
	 * @return array WC_Product objects.
	 */
	private function get_products_for_export() {
		$args = array(
			'status'         => 'publish',
			'type'           => array( 'simple', 'variable', 'variation' ),
			'limit'          => -1,
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'     => '_b2bsk_product_type',
					'value'   => array( 'offer', 'credit' ),
					'compare' => 'NOT IN',
				),
			),
		);

		return wc_get_products( $args );
	}

	/**
	 * Generate CSV row for a product.
	 *
	 * @param WC_Product $product Product object.
	 * @return array CSV row data.
	 */
	private function generate_product_csv_row( $product ) {
		$row = array(
			$product->get_id(),
			$product->get_sku(),
			$product->get_name(),
			$product->get_regular_price(),
			$product->get_sale_price(),
			$this->get_tiered_price_string( $product->get_id(), 'b2c' ),
		);

		// Add group-specific pricing.
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		) );

		foreach ( $groups as $group ) {
			$group_id = $group->ID;
			$row[] = get_post_meta( $product->get_id(), '_b2bsk_group_price_regular_' . $group_id, true );
			$row[] = get_post_meta( $product->get_id(), '_b2bsk_group_price_sale_' . $group_id, true );
			$row[] = $this->get_tiered_price_string( $product->get_id(), $group_id );
		}

		return $row;
	}

	/**
	 * Get tiered price string for CSV export.
	 *
	 * @param int        $product_id Product ID.
	 * @param int|string $group_id   Group ID or 'b2c'.
	 * @return string Formatted tiered price string.
	 */
	private function get_tiered_price_string( $product_id, $group_id ) {
		$meta_key = 'b2c' === $group_id ? '_b2bsk_b2c_tiered' : '_b2bsk_group_tiered_' . $group_id;
		$tiered = get_post_meta( $product_id, $meta_key, true );

		if ( ! is_array( $tiered ) || empty( $tiered ) ) {
			return '';
		}

		$parts = array();
		foreach ( $tiered as $tier ) {
			if ( isset( $tier['qty'], $tier['price'] ) ) {
				$parts[] = $tier['qty'] . ':' . $tier['price'];
			}
		}

		return implode( ';', $parts );
	}

	/**
	 * Handle price import.
	 */
	public function handle_price_import() {
		// Verify nonce and capabilities.
		if ( ! wp_verify_nonce( $_POST['b2bsk_price_import_nonce'], 'b2bsk_price_import' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check if file was uploaded.
		if ( ! isset( $_FILES['price_import_file'] ) || UPLOAD_ERR_OK !== $_FILES['price_import_file']['error'] ) {
			$this->redirect_with_error( __( 'No file uploaded or upload error occurred.', 'b2b-sales-kit' ) );
			return;
		}

		$file = $_FILES['price_import_file'];

		// Validate file type.
		if ( 'text/csv' !== $file['type'] && 'application/csv' !== $file['type'] ) {
			$this->redirect_with_error( __( 'Please upload a valid CSV file.', 'b2b-sales-kit' ) );
			return;
		}

		// Process the CSV file.
		$result = $this->process_price_import_file( $file['tmp_name'] );

		if ( is_wp_error( $result ) ) {
			$this->redirect_with_error( $result->get_error_message() );
		} else {
			// Clear plugin transients.
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
			
			// Redirect with success.
			wp_redirect( add_query_arg( array(
				'page'          => 'b2b-sales-kit-tools',
				'import_result' => 'success',
				'updated'       => $result,
			), admin_url( 'admin.php' ) ) );
			exit;
		}
	}

	/**
	 * Handle quantity rules import.
	 */
	public function handle_quantity_import() {
		// Verify nonce and capabilities.
		if ( ! wp_verify_nonce( $_POST['b2bsk_quantity_import_nonce'], 'b2bsk_quantity_import' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check if module is active
		if ( ! $this->is_module_active( 'product_quantity_rules' ) ) {
			$this->redirect_with_error( __( 'Product Quantity Rules module must be active.', 'b2b-sales-kit' ), 'quantity-tools' );
			return;
		}

		// Check if file was uploaded.
		if ( ! isset( $_FILES['quantity_import_file'] ) || UPLOAD_ERR_OK !== $_FILES['quantity_import_file']['error'] ) {
			$this->redirect_with_error( __( 'No file uploaded or upload error occurred.', 'b2b-sales-kit' ), 'quantity-tools' );
			return;
		}

		$file = $_FILES['quantity_import_file'];

		// Validate file type.
		if ( 'text/csv' !== $file['type'] && 'application/csv' !== $file['type'] ) {
			$this->redirect_with_error( __( 'Please upload a valid CSV file.', 'b2b-sales-kit' ), 'quantity-tools' );
			return;
		}

		// Process the CSV file.
		$result = $this->process_quantity_import_file( $file['tmp_name'] );

		if ( is_wp_error( $result ) ) {
			$this->redirect_with_error( $result->get_error_message(), 'quantity-tools' );
		} else {
			// Clear plugin transients.
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
			
			// Redirect with success.
			wp_redirect( add_query_arg( array(
				'page'          => 'b2b-sales-kit-tools',
				'import_result' => 'success',
				'updated'       => $result,
				'tab'           => 'quantity-tools',
			), admin_url( 'admin.php' ) ) . '#quantity-tools' );
			exit;
		}
	}

	/**
	 * Process the imported CSV file.
	 *
	 * @param string $file_path Path to uploaded file.
	 * @return int|WP_Error Number of products updated or error.
	 */
	private function process_price_import_file( $file_path ) {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return new \WP_Error( 'file_error', __( 'Could not read the uploaded file.', 'b2b-sales-kit' ) );
		}

		$handle = fopen( $file_path, 'r' );
		if ( ! $handle ) {
			return new \WP_Error( 'file_error', __( 'Could not open the uploaded file.', 'b2b-sales-kit' ) );
		}

		// Read header row.
		$headers = fgetcsv( $handle );
		if ( ! $headers ) {
			fclose( $handle );
			return new \WP_Error( 'format_error', __( 'Invalid CSV format - no headers found.', 'b2b-sales-kit' ) );
		}

		// Map headers to column indices.
		$column_map = $this->map_csv_columns( $headers );

		$updated_count = 0;
		$row_number = 1;

		// Process each row.
		while ( ( $row = fgetcsv( $handle ) ) !== false ) {
			$row_number++;
			
			if ( empty( array_filter( $row ) ) ) {
				continue; // Skip empty rows.
			}

			$result = $this->process_price_import_row( $row, $column_map );
			if ( $result ) {
				$updated_count++;
			}
		}

		fclose( $handle );
		return $updated_count;
	}

	/**
	 * Map CSV column headers to indices.
	 *
	 * @param array $headers CSV headers.
	 * @return array Column mapping.
	 */
	private function map_csv_columns( $headers ) {
		$map = array();
		
		foreach ( $headers as $index => $header ) {
			$header = trim( strtolower( $header ) );
			
			switch ( $header ) {
				case 'product id':
					$map['product_id'] = $index;
					break;
				case 'sku':
					$map['sku'] = $index;
					break;
				case 'regular price (b2c)':
					$map['regular_price'] = $index;
					break;
				case 'sale price (b2c)':
					$map['sale_price'] = $index;
					break;
				case 'tiered price (b2c)':
					$map['tiered_price'] = $index;
					break;
				default:
					// Check for group-specific columns.
					if ( strpos( $header, ' regular price' ) !== false ) {
						$group_name = str_replace( ' regular price', '', $header );
						$group_id = $this->get_group_id_by_name( $group_name );
						if ( $group_id ) {
							$map['group_regular_' . $group_id] = $index;
						}
					} elseif ( strpos( $header, ' sale price' ) !== false ) {
						$group_name = str_replace( ' sale price', '', $header );
						$group_id = $this->get_group_id_by_name( $group_name );
						if ( $group_id ) {
							$map['group_sale_' . $group_id] = $index;
						}
					} elseif ( strpos( $header, ' tiered price' ) !== false ) {
						$group_name = str_replace( ' tiered price', '', $header );
						$group_id = $this->get_group_id_by_name( $group_name );
						if ( $group_id ) {
							$map['group_tiered_' . $group_id] = $index;
						}
					}
					break;
			}
		}
		
		return $map;
	}

	/**
	 * Get group ID by name.
	 *
	 * @param string $group_name Group name.
	 * @return int|false Group ID or false if not found.
	 */
	private function get_group_id_by_name( $group_name ) {
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'title'          => $group_name,
			'posts_per_page' => 1,
			'post_status'    => 'publish',
		) );

		return ! empty( $groups ) ? $groups[0]->ID : false;
	}

	/**
	 * Process a single CSV row.
	 *
	 * @param array $row        CSV row data.
	 * @param array $column_map Column mapping.
	 * @return bool True if product was updated.
	 */
	private function process_price_import_row( $row, $column_map ) {
		// Get product ID.
		$product_id = null;
		
		if ( isset( $column_map['product_id'] ) && ! empty( $row[ $column_map['product_id'] ] ) ) {
			$product_id = absint( $row[ $column_map['product_id'] ] );
		} elseif ( isset( $column_map['sku'] ) && ! empty( $row[ $column_map['sku'] ] ) ) {
			$sku = sanitize_text_field( $row[ $column_map['sku'] ] );
			$product_id = wc_get_product_id_by_sku( $sku );
		}

		if ( ! $product_id ) {
			return false;
		}

		// Verify product exists.
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}

		$updated = false;

		// Update regular price.
		if ( isset( $column_map['regular_price'] ) && isset( $row[ $column_map['regular_price'] ] ) ) {
			$price = $this->sanitize_price( $row[ $column_map['regular_price'] ] );
			if ( '' !== $price ) {
				update_post_meta( $product_id, '_regular_price', $price );
				$updated = true;
			}
		}

		// Update sale price.
		if ( isset( $column_map['sale_price'] ) && isset( $row[ $column_map['sale_price'] ] ) ) {
			$price = $this->sanitize_price( $row[ $column_map['sale_price'] ] );
			update_post_meta( $product_id, '_sale_price', $price );
			$updated = true;
		}

		// Update tiered pricing.
		if ( isset( $column_map['tiered_price'] ) && isset( $row[ $column_map['tiered_price'] ] ) ) {
			$tiered = $this->parse_tiered_price_string( $row[ $column_map['tiered_price'] ] );
			update_post_meta( $product_id, '_b2bsk_b2c_tiered', $tiered );
			$updated = true;
		}

		// Update group-specific pricing.
		foreach ( $column_map as $key => $index ) {
			if ( strpos( $key, 'group_' ) === 0 && isset( $row[ $index ] ) ) {
				$parts = explode( '_', $key );
				if ( count( $parts ) >= 3 ) {
					$type = $parts[1]; // regular, sale, tiered
					$group_id = $parts[2];
					
					if ( 'tiered' === $type ) {
						$tiered = $this->parse_tiered_price_string( $row[ $index ] );
						update_post_meta( $product_id, '_b2bsk_group_tiered_' . $group_id, $tiered );
					} else {
						$price = $this->sanitize_price( $row[ $index ] );
						update_post_meta( $product_id, '_b2bsk_group_price_' . $type . '_' . $group_id, $price );
					}
					$updated = true;
				}
			}
		}

		// Update product price if needed.
		if ( $updated ) {
			wc_delete_product_transients( $product_id );
		}

		return $updated;
	}

	/**
	 * Sanitize price value.
	 *
	 * @param string $price Price string.
	 * @return string Sanitized price.
	 */
	private function sanitize_price( $price ) {
		$price = trim( $price );
		if ( '' === $price || ! is_numeric( $price ) ) {
			return '';
		}
		return number_format( (float) $price, 2, '.', '' );
	}

	/**
	 * Parse tiered price string.
	 *
	 * @param string $tiered_string Tiered price string (qty:price;qty:price).
	 * @return array Parsed tiered pricing array.
	 */
	private function parse_tiered_price_string( $tiered_string ) {
		$tiered = array();
		$tiered_string = trim( $tiered_string );
		
		if ( '' === $tiered_string ) {
			return $tiered;
		}

		$parts = explode( ';', $tiered_string );
		foreach ( $parts as $part ) {
			if ( strpos( $part, ':' ) !== false ) {
				list( $qty, $price ) = explode( ':', $part, 2 );
				$qty = absint( trim( $qty ) );
				$price = $this->sanitize_price( $price );
				
				if ( $qty > 0 && '' !== $price ) {
					$tiered[] = array(
						'qty'   => $qty,
						'price' => $price,
					);
				}
			}
		}

		return $tiered;
	}

	/**
	 * Process the quantity rules import file.
	 *
	 * @param string $file_path Path to uploaded file.
	 * @return int|WP_Error Number of products updated or error.
	 */
	private function process_quantity_import_file( $file_path ) {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return new \WP_Error( 'file_error', __( 'Could not read the uploaded file.', 'b2b-sales-kit' ) );
		}

		$handle = fopen( $file_path, 'r' );
		if ( ! $handle ) {
			return new \WP_Error( 'file_error', __( 'Could not open the uploaded file.', 'b2b-sales-kit' ) );
		}

		// Read header row.
		$headers = fgetcsv( $handle );
		if ( ! $headers ) {
			fclose( $handle );
			return new \WP_Error( 'format_error', __( 'Invalid CSV format - no headers found.', 'b2b-sales-kit' ) );
		}

		// Map headers to column indices and group IDs.
		$column_map = $this->map_quantity_csv_columns( $headers );

		$updated_count = 0;
		$row_number = 1;

		// Process each row.
		while ( ( $row = fgetcsv( $handle ) ) !== false ) {
			$row_number++;
			
			if ( empty( array_filter( $row ) ) ) {
				continue; // Skip empty rows.
			}

			$result = $this->process_quantity_import_row( $row, $column_map );
			if ( $result ) {
				$updated_count++;
			}
		}

		fclose( $handle );
		return $updated_count;
	}

	/**
	 * Map quantity CSV column headers to indices.
	 *
	 * @param array $headers CSV headers.
	 * @return array Column mapping.
	 */
	private function map_quantity_csv_columns( $headers ) {
		$map = array();
		
		foreach ( $headers as $index => $header ) {
			$header = trim( strtolower( $header ) );
			
			switch ( $header ) {
				case 'product id':
					$map['product_id'] = $index;
					break;
				case 'sku':
					$map['sku'] = $index;
					break;
				case 'product name':
					$map['product_name'] = $index;
					break;
				default:
					// Check for group-specific columns (e.g., "Group Name Min Qty")
					if ( preg_match( '/(.+)\s+(min|max|step)\s+qty/i', $header, $matches ) ) {
						$group_name = trim( $matches[1] );
						$rule_type = strtolower( $matches[2] );
						$group_id = $this->get_group_id_by_name( $group_name );
						if ( $group_id ) {
							$map['group_' . $rule_type . '_' . $group_id] = $index;
						}
					}
					break;
			}
		}
		
		return $map;
	}

	/**
	 * Process a single quantity import row.
	 *
	 * @param array $row        CSV row data.
	 * @param array $column_map Column mapping.
	 * @return bool True if product was updated.
	 */
	private function process_quantity_import_row( $row, $column_map ) {
		// Get product ID.
		$product_id = null;
		
		if ( isset( $column_map['product_id'] ) && ! empty( $row[ $column_map['product_id'] ] ) ) {
			$product_id = absint( $row[ $column_map['product_id'] ] );
		} elseif ( isset( $column_map['sku'] ) && ! empty( $row[ $column_map['sku'] ] ) ) {
			$sku = sanitize_text_field( $row[ $column_map['sku'] ] );
			$product_id = wc_get_product_id_by_sku( $sku );
		}

		if ( ! $product_id ) {
			return false;
		}

		// Verify product exists.
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}

		$updated = false;

		// Update quantity rules for each group.
		foreach ( $column_map as $key => $index ) {
			if ( strpos( $key, 'group_' ) === 0 && isset( $row[ $index ] ) ) {
				$parts = explode( '_', $key );
				if ( count( $parts ) >= 3 ) {
					$rule_type = $parts[1]; // min, max, or step
					$group_id = $parts[2];
					
					$value = trim( $row[ $index ] );
					if ( '' !== $value ) {
						$value = absint( $value );
						if ( $value > 0 || ( 'min' === $rule_type && $value == 0 ) ) {
							update_post_meta( $product_id, '_b2bsk_' . $rule_type . '_qty_' . $group_id, $value );
							$updated = true;
						}
					} elseif ( '' === $value ) {
						// Empty value means remove the rule
						delete_post_meta( $product_id, '_b2bsk_' . $rule_type . '_qty_' . $group_id );
						$updated = true;
					}
				}
			}
		}

		return $updated;
	}

	/**
	 * Handle visibility rules import. Phase 2.2
	 */
	public function handle_visibility_import() {
		// Phase 2.2: Security checks - Verify nonce and capabilities
		if ( ! wp_verify_nonce( $_POST['b2bsk_visibility_import_nonce'], 'b2bsk_visibility_import' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check if visibility module is active
		if ( ! $this->is_module_active( 'visibility' ) ) {
			$this->redirect_with_visibility_error( __( 'Visibility module must be active.', 'b2b-sales-kit' ) );
			return;
		}

		// Phase 2.2: File handling - Check if file was uploaded
		if ( ! isset( $_FILES['visibility_import_file'] ) || UPLOAD_ERR_OK !== $_FILES['visibility_import_file']['error'] ) {
			$this->redirect_with_visibility_error( __( 'No file uploaded or upload error occurred.', 'b2b-sales-kit' ) );
			return;
		}

		$file = $_FILES['visibility_import_file'];

		// Validate file type
		if ( 'text/csv' !== $file['type'] && 'application/csv' !== $file['type'] ) {
			$this->redirect_with_visibility_error( __( 'Please upload a valid CSV file.', 'b2b-sales-kit' ) );
			return;
		}

		// Phase 2.2: CSV processing - Process the CSV file
		$result = $this->process_visibility_import_file( $file['tmp_name'] );

		if ( is_wp_error( $result ) ) {
			$this->redirect_with_visibility_error( $result->get_error_message() );
		} else {
			// Phase 2.5: Cache invalidation - Clear plugin transients and visibility cache
			$this->clear_all_visibility_cache();
			
			// Phase 2.6: Redirect with success
			wp_redirect( add_query_arg( array(
				'page'          => 'b2b-sales-kit-tools',
				'import_result' => 'success',
				'updated'       => $result,
				'import_type'   => 'visibility',
			), admin_url( 'admin.php' ) ) . '#visibility-tools' );
			exit;
		}
	}

	/**
	 * Process the visibility import CSV file. Phase 2.2 & 2.3
	 *
	 * @param string $file_path Path to uploaded file.
	 * @return int|WP_Error Number of products updated or error.
	 */
	private function process_visibility_import_file( $file_path ) {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return new \WP_Error( 'file_error', __( 'Could not read the uploaded file.', 'b2b-sales-kit' ) );
		}

		$handle = fopen( $file_path, 'r' );
		if ( ! $handle ) {
			return new \WP_Error( 'file_error', __( 'Could not open the uploaded file.', 'b2b-sales-kit' ) );
		}

		// Read header row
		$headers = fgetcsv( $handle );
		if ( ! $headers ) {
			fclose( $handle );
			return new \WP_Error( 'format_error', __( 'Invalid CSV format - no headers found.', 'b2b-sales-kit' ) );
		}

		// Map headers to column indices
		$column_map = $this->map_visibility_csv_columns( $headers );

		$updated_count = 0;
		$row_number = 1;

		// Phase 2.2: CSV iteration - Process each row with low memory usage
		while ( ( $row = fgetcsv( $handle ) ) !== false ) {
			$row_number++;
			
			if ( empty( array_filter( $row ) ) ) {
				continue; // Skip empty rows
			}

			$result = $this->process_visibility_import_row( $row, $column_map );
			if ( $result ) {
				$updated_count++;
			}
		}

		fclose( $handle );
		return $updated_count;
	}

	/**
	 * Map visibility CSV column headers to indices. Phase 2.3
	 *
	 * @param array $headers CSV headers.
	 * @return array Column mapping.
	 */
	private function map_visibility_csv_columns( $headers ) {
		$map = array();
		
		foreach ( $headers as $index => $header ) {
			$header = trim( strtolower( $header ) );
			
			switch ( $header ) {
				case 'product id':
					$map['product_id'] = $index;
					break;
				case 'sku':
					$map['sku'] = $index;
					break;
				case 'product name':
					$map['product_name'] = $index;
					break;
				case 'b2b only':
					$map['b2b_only'] = $index;
					break;
				case 'b2c only':
					$map['b2c_only'] = $index;
					break;
				case 'allowed groups':
					$map['allowed_groups'] = $index;
					break;
			}
		}
		
		return $map;
	}

	/**
	 * Process a single visibility import row. Phase 2.3 & 2.4
	 *
	 * @param array $row        CSV row data.
	 * @param array $column_map Column mapping.
	 * @return bool True if product was updated.
	 */
	private function process_visibility_import_row( $row, $column_map ) {
		// Phase 2.3: Product matching - Get product ID (ID first, then SKU fallback)
		$product_id = null;
		
		if ( isset( $column_map['product_id'] ) && ! empty( $row[ $column_map['product_id'] ] ) ) {
			$product_id = absint( $row[ $column_map['product_id'] ] );
		} elseif ( isset( $column_map['sku'] ) && ! empty( $row[ $column_map['sku'] ] ) ) {
			$sku = sanitize_text_field( $row[ $column_map['sku'] ] );
			$product_id = wc_get_product_id_by_sku( $sku );
		}

		if ( ! $product_id ) {
			return false; // Skip rows that don't match a product
		}

		// Verify product exists
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}

		$updated = false;

		// Phase 2.3: Meta updates - Update B2B Only
		if ( isset( $column_map['b2b_only'] ) && isset( $row[ $column_map['b2b_only'] ] ) ) {
			$value = strtolower( trim( $row[ $column_map['b2b_only'] ] ) );
			if ( 'yes' === $value || 'no' === $value ) {
				update_post_meta( $product_id, '_b2bsk_b2b_only', $value );
				$updated = true;
			}
		}

		// Update B2C Only
		if ( isset( $column_map['b2c_only'] ) && isset( $row[ $column_map['b2c_only'] ] ) ) {
			$value = strtolower( trim( $row[ $column_map['b2c_only'] ] ) );
			if ( 'yes' === $value || 'no' === $value ) {
				update_post_meta( $product_id, '_b2bsk_b2c_only', $value );
				$updated = true;
			}
		}

		// Phase 2.4: Allowed Groups conversion - Convert comma-separated string to PHP array
		if ( isset( $column_map['allowed_groups'] ) && isset( $row[ $column_map['allowed_groups'] ] ) ) {
			$groups_string = trim( $row[ $column_map['allowed_groups'] ] );
			
			if ( '' === $groups_string ) {
				// Empty string means delete the meta key
				delete_post_meta( $product_id, '_b2bsk_allowed_groups' );
				$updated = true;
			} else {
				// Convert comma-separated string to clean PHP array of integers
				$group_ids = array_map( 'absint', explode( ',', $groups_string ) );
				$group_ids = array_filter( $group_ids ); // Remove zeros/invalid IDs
				
				if ( ! empty( $group_ids ) ) {
					update_post_meta( $product_id, '_b2bsk_allowed_groups', $group_ids );
					$updated = true;
				}
			}
		}

		return $updated;
	}

	/**
	 * Clear all visibility cache. Phase 2.5
	 */
	private function clear_all_visibility_cache() {
		// Clear general plugin transients
		if ( function_exists('b2bsk') && b2bsk()->get_core() && b2bsk()->get_core()->get_helper() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		// Check if visibility module has a specific cache clearing method
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$visibility_module = b2bsk()->get_core()->get_module( 'visibility' );
			if ( $visibility_module && method_exists( $visibility_module, 'clear_all_visibility_cache' ) ) {
				$visibility_module->clear_all_visibility_cache();
			}
		}
	}

	/**
	 * Redirect with visibility import error message. Phase 2.6
	 *
	 * @param string $message Error message.
	 */
	private function redirect_with_visibility_error( $message ) {
		wp_redirect( add_query_arg( array(
			'page'          => 'b2b-sales-kit-tools',
			'import_result' => 'error',
			'message'       => urlencode( $message ),
			'import_type'   => 'visibility',
		), admin_url( 'admin.php' ) ) . '#visibility-tools' );
		exit;
	}

	/**
	 * Redirect with error message.
	 *
	 * @param string $message Error message.
	 * @param string $tab Optional tab to redirect to.
	 */
	private function redirect_with_error( $message, $tab = '' ) {
		$args = array(
			'page'          => 'b2b-sales-kit-tools',
			'import_result' => 'error',
			'message'       => urlencode( $message ),
		);
		
		if ( $tab ) {
			$args['tab'] = $tab;
		}
		
		$url = add_query_arg( $args, admin_url( 'admin.php' ) );
		if ( $tab ) {
			$url .= '#' . $tab;
		}
		
		wp_redirect( $url );
		exit;
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Import/Export Tools', 'b2b-sales-kit' );
	}

	/**
	 * Get the version of the module.
	 *
	 * @return string The version number.
	 */
	public function get_version() {
		return '1.0.0';
	}

	/**
	 * Get the dependencies of this module.
	 *
	 * @return array Array of module IDs that this module depends on.
	 */
	public function get_dependencies() {
		return array(); // Tools module works independently
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		// Tools module doesn't need special activation
	}

	/**
	 * Export groups data via AJAX.
	 */
	public function export_groups_data() {
		// Check nonce and permissions
		if ( ! check_ajax_referer( 'b2bsk_tools', 'nonce', false ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Unauthorized access.', 'b2b-sales-kit' ), 'Error', array( 'response' => 403 ) );
		}

		// Check if groups module is active
		if ( ! $this->is_module_active( 'groups' ) ) {
			wp_die( __( 'Groups module is not active.', 'b2b-sales-kit' ), 'Error', array( 'response' => 400 ) );
		}

		try {
			$groups_data = $this->collect_groups_data();
			$this->output_csv_download( $groups_data, 'b2bsk-groups-data-' . gmdate( 'Y-m-d' ) . '.csv' );
		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Failed to export groups data: ' . $e->getMessage() );
			}
			wp_die( __( 'Failed to export groups data. Please try again.', 'b2b-sales-kit' ), __( 'Export Error', 'b2b-sales-kit' ), array( 'response' => 500 ) );
		}
	}

	/**
	 * Export pricing rules data via AJAX.
	 */
	public function export_pricing_rules() {
		// Check nonce and permissions
		if ( ! check_ajax_referer( 'b2bsk_tools', 'nonce', false ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Unauthorized access.', 'b2b-sales-kit' ), 'Error', array( 'response' => 403 ) );
		}

		// Check if dynamic_rules module is active
		if ( ! $this->is_module_active( 'dynamic_rules' ) ) {
			wp_die( __( 'Dynamic Rules module is not active.', 'b2b-sales-kit' ), 'Error', array( 'response' => 400 ) );
		}

		try {
			$pricing_data = $this->collect_pricing_rules_data();
			$this->output_csv_download( $pricing_data, 'b2bsk-pricing-rules-' . gmdate( 'Y-m-d' ) . '.csv' );
		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Failed to export pricing rules: ' . $e->getMessage() );
			}
			wp_die( __( 'Failed to export pricing rules. Please try again.', 'b2b-sales-kit' ), __( 'Export Error', 'b2b-sales-kit' ), array( 'response' => 500 ) );
		}
	}

	/**
	 * Export visibility rules data via AJAX.
	 */
	public function export_visibility_rules() {
		// Check nonce and permissions
		if ( ! check_ajax_referer( 'b2bsk_tools', 'nonce', false ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Unauthorized access.', 'b2b-sales-kit' ), 'Error', array( 'response' => 403 ) );
		}

		// Check if visibility module is active
		if ( ! $this->is_module_active( 'visibility' ) ) {
			wp_die( __( 'Visibility module is not active.', 'b2b-sales-kit' ), 'Error', array( 'response' => 400 ) );
		}

		// Get export type from request (Phase 1.3 requirement)
		$export_type = isset( $_POST['export_type'] ) ? sanitize_text_field( $_POST['export_type'] ) : 'custom';

		try {
			$visibility_data = $this->collect_visibility_rules_data( $export_type );
			$filename_suffix = 'custom' === $export_type ? 'active-rules' : 'all-products-template';
			$this->output_csv_download( $visibility_data, 'b2bsk-visibility-' . $filename_suffix . '-' . gmdate( 'Y-m-d' ) . '.csv' );
		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Failed to export visibility rules: ' . $e->getMessage() );
			}
			wp_die( __( 'Failed to export visibility rules. Please try again.', 'b2b-sales-kit' ), __( 'Export Error', 'b2b-sales-kit' ), array( 'response' => 500 ) );
		}
	}

	/**
	 * Export offers data via AJAX.
	 */
	public function export_offers_data() {
		// Check nonce and permissions
		if ( ! check_ajax_referer( 'b2bsk_tools', 'nonce', false ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Unauthorized access.', 'b2b-sales-kit' ), 'Error', array( 'response' => 403 ) );
		}

		// Check if offers module is active
		if ( ! $this->is_module_active( 'offers' ) ) {
			wp_die( __( 'Offers module is not active.', 'b2b-sales-kit' ), 'Error', array( 'response' => 400 ) );
		}

		try {
			$offers_data = $this->collect_offers_data();
			$this->output_csv_download( $offers_data, 'b2bsk-offers-data-' . gmdate( 'Y-m-d' ) . '.csv' );
		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Failed to export offers data: ' . $e->getMessage() );
			}
			wp_die( __( 'Failed to export offers data. Please try again.', 'b2b-sales-kit' ), __( 'Export Error', 'b2b-sales-kit' ), array( 'response' => 500 ) );
		}
	}

	/**
	 * Collect groups data for export.
	 *
	 * @return array Groups data.
	 */
	private function collect_groups_data() {
		$data = array();
		$headers = array( 'Group ID', 'Group Name', 'Group Description', 'Group Type', 'Date Created', 'User Count', 'Settings' );
		$data[] = $headers;

		// Get all groups
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		) );

		foreach ( $groups as $group ) {
			$user_count = $this->get_group_user_count( $group->ID );
			$group_settings = get_post_meta( $group->ID, '_b2bsk_group_settings', true );
			
			$data[] = array(
				$group->ID,
				$group->post_title,
				$group->post_content,
				get_post_meta( $group->ID, '_b2bsk_group_type', true ),
				$group->post_date,
				$user_count,
				wp_json_encode( $group_settings ?: array() ),
			);
		}

		return $data;
	}

	/**
	 * Collect pricing rules data for export.
	 *
	 * @return array Pricing rules data.
	 */
	private function collect_pricing_rules_data() {
		$data = array();
		$headers = array( 'Rule ID', 'Rule Name', 'Rule Type', 'Rule Value', 'Applies To', 'Target IDs', 'Conditions', 'Date Created', 'Status' );
		$data[] = $headers;

		// Get all pricing rules
		$rules = get_posts( array(
			'post_type'      => 'b2bsk_price_rule',
			'posts_per_page' => -1,
			'post_status'    => array( 'publish', 'draft' ),
		) );

		foreach ( $rules as $rule ) {
			$rule_type = get_post_meta( $rule->ID, '_b2bsk_rule_type', true );
			$rule_value = get_post_meta( $rule->ID, '_b2bsk_rule_value', true );
			$applies_to_type = get_post_meta( $rule->ID, '_b2bsk_applies_to_who_type', true );
			$applies_to_ids = get_post_meta( $rule->ID, '_b2bsk_applies_to_who_ids', true );
			$conditions = get_post_meta( $rule->ID, '_b2bsk_rule_conditions', true );
			
			$data[] = array(
				$rule->ID,
				$rule->post_title,
				$rule_type,
				$rule_value,
				$applies_to_type,
				is_array( $applies_to_ids ) ? implode( '|', $applies_to_ids ) : $applies_to_ids,
				wp_json_encode( $conditions ?: array() ),
				$rule->post_date,
				$rule->post_status,
			);
		}

		return $data;
	}

	/**
	 * Collect visibility rules data for export.
	 *
	 * @param string $export_type Export type: 'custom' for active rules only, 'all' for all products.
	 * @return array Visibility rules data.
	 */
	private function collect_visibility_rules_data( $export_type = 'custom' ) {
		$data = array();
		
		// Team Charlie specified headers (Phase 1.4 requirement)
		$headers = array( 'Product ID', 'SKU', 'Product Name', 'B2B Only', 'B2C Only', 'Allowed Groups' );
		$data[] = $headers;

		// Phase 1.4: Handle both export types with proper queries
		if ( 'custom' === $export_type ) {
			// Export only products with existing visibility rules
			$products = get_posts( array(
				'post_type'      => 'product',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => '_b2bsk_b2b_only',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_b2bsk_b2c_only',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_b2bsk_allowed_groups',
						'compare' => 'EXISTS',
					),
				),
			) );
		} else {
			// Export all published products (template)
			$products = get_posts( array(
				'post_type'      => 'product',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
			) );
		}

		foreach ( $products as $product ) {
			$wc_product = wc_get_product( $product->ID );
			if ( ! $wc_product ) {
				continue;
			}

			// Get Team Charlie specified meta keys
			$b2b_only = get_post_meta( $product->ID, '_b2bsk_b2b_only', true );
			$b2c_only = get_post_meta( $product->ID, '_b2bsk_b2c_only', true );
			$allowed_groups = get_post_meta( $product->ID, '_b2bsk_allowed_groups', true );
			
			// Phase 1.5: Format allowed groups as comma-separated string
			$allowed_groups_string = '';
			if ( is_array( $allowed_groups ) && ! empty( $allowed_groups ) ) {
				$allowed_groups_string = implode( ',', array_map( 'absint', $allowed_groups ) );
			}
			
			$data[] = array(
				$product->ID,
				$wc_product->get_sku(),
				$product->post_title,
				'yes' === $b2b_only ? 'yes' : 'no',
				'yes' === $b2c_only ? 'yes' : 'no',
				$allowed_groups_string,
			);
		}

		return $data;
	}

	/**
	 * Collect offers data for export.
	 *
	 * @return array Offers data.
	 */
	private function collect_offers_data() {
		$data = array();
		$headers = array( 'Offer ID', 'Offer Name', 'Offer Type', 'Discount Value', 'Target Groups', 'Products', 'Valid From', 'Valid Until', 'Usage Count', 'Status' );
		$data[] = $headers;

		// Get all offers
		$offers = get_posts( array(
			'post_type'      => 'b2bsk_offer',
			'posts_per_page' => -1,
			'post_status'    => array( 'publish', 'draft' ),
		) );

		foreach ( $offers as $offer ) {
			$offer_type = get_post_meta( $offer->ID, '_b2bsk_offer_type', true );
			$discount_value = get_post_meta( $offer->ID, '_b2bsk_discount_value', true );
			$target_groups = get_post_meta( $offer->ID, '_b2bsk_target_groups', true );
			$products = get_post_meta( $offer->ID, '_b2bsk_offer_products', true );
			$valid_from = get_post_meta( $offer->ID, '_b2bsk_valid_from', true );
			$valid_until = get_post_meta( $offer->ID, '_b2bsk_valid_until', true );
			$usage_count = get_post_meta( $offer->ID, '_b2bsk_usage_count', true );
			
			$data[] = array(
				$offer->ID,
				$offer->post_title,
				$offer_type,
				$discount_value,
				is_array( $target_groups ) ? implode( '|', $target_groups ) : $target_groups,
				is_array( $products ) ? implode( '|', $products ) : $products,
				$valid_from,
				$valid_until,
				$usage_count ?: 0,
				$offer->post_status,
			);
		}

		return $data;
	}

	/**
	 * Collect quantity rules data for export.
	 *
	 * @return array Quantity rules data.
	 */
	private function collect_quantity_rules_data() {
		$data = array();
		
		// Build headers dynamically based on active groups
		$headers = array( 'Product ID', 'SKU', 'Product Name' );
		
		// Get all customer groups
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		) );
		
		foreach ( $groups as $group ) {
			$group_name = $group->post_title;
			$headers[] = $group_name . ' Min Qty';
			$headers[] = $group_name . ' Max Qty';
			$headers[] = $group_name . ' Step Qty';
		}
		
		$data[] = $headers;
		
		// Get all products
		$products = get_posts( array(
			'post_type'      => 'product',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		) );
		
		foreach ( $products as $product_post ) {
			$product = wc_get_product( $product_post->ID );
			if ( ! $product ) {
				continue;
			}
			
			$row = array(
				$product->get_id(),
				$product->get_sku(),
				$product->get_name(),
			);
			
			// Add quantity rules for each group
			foreach ( $groups as $group ) {
				$group_id = $group->ID;
				
				// Get quantity rules for this product and group
				$min_qty = get_post_meta( $product->get_id(), '_b2bsk_min_qty_' . $group_id, true );
				$max_qty = get_post_meta( $product->get_id(), '_b2bsk_max_qty_' . $group_id, true );
				$step_qty = get_post_meta( $product->get_id(), '_b2bsk_step_qty_' . $group_id, true );
				
				$row[] = $min_qty ?: '';
				$row[] = $max_qty ?: '';
				$row[] = $step_qty ?: '';
			}
			
			// Only add row if it has at least one quantity rule
			$has_rules = false;
			for ( $i = 3; $i < count( $row ); $i++ ) {
				if ( ! empty( $row[ $i ] ) ) {
					$has_rules = true;
					break;
				}
			}
			
			if ( $has_rules ) {
				$data[] = $row;
			}
		}
		
		return $data;
	}

	/**
	 * Collect quantity rules template data for export.
	 *
	 * @return array Template data with all products and empty rule columns.
	 */
	private function collect_quantity_template_data() {
		$data = array();
		
		// Build headers dynamically based on active groups
		$headers = array( 'Product ID', 'SKU', 'Product Name' );
		
		// Get all customer groups
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		) );
		
		foreach ( $groups as $group ) {
			$group_name = $group->post_title;
			$headers[] = $group_name . ' Min Qty';
			$headers[] = $group_name . ' Max Qty';
			$headers[] = $group_name . ' Step Qty';
		}
		
		$data[] = $headers;
		
		// Get all products
		$products = get_posts( array(
			'post_type'      => 'product',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		) );
		
		foreach ( $products as $product_post ) {
			$product = wc_get_product( $product_post->ID );
			if ( ! $product ) {
				continue;
			}
			
			$row = array(
				$product->get_id(),
				$product->get_sku(),
				$product->get_name(),
			);
			
			// Add empty columns for each group (template format)
			foreach ( $groups as $group ) {
				$row[] = ''; // Min Qty
				$row[] = ''; // Max Qty  
				$row[] = ''; // Step Qty
			}
			
			$data[] = $row;
		}
		
		return $data;
	}

	/**
	 * Get user count for a specific group.
	 *
	 * @param int $group_id Group ID.
	 * @return int User count.
	 */
	private function get_group_user_count( $group_id ) {
		global $wpdb;

		$count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = '_b2bsk_group_id' AND meta_value = %s",
			$group_id
		) );

		return (int) $count;
	}

	/**
	 * Output CSV data as download.
	 *
	 * @param array  $data     CSV data array.
	 * @param string $filename Filename for download.
	 */
	private function output_csv_download( $data, $filename ) {
		// Set headers for CSV download
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Output CSV
		$output = fopen( 'php://output', 'w' );
		
		foreach ( $data as $row ) {
			fputcsv( $output, $row );
		}
		
		fclose( $output );
		exit;
	}

	/**
	 * Export quantity rules data via AJAX.
	 */
	public function export_quantity_rules() {
		// Check nonce and permissions
		if ( ! check_ajax_referer( 'b2bsk_tools', 'nonce', false ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Unauthorized access.', 'b2b-sales-kit' ), 'Error', array( 'response' => 403 ) );
		}

		// Check if product_quantity_rules module is active
		if ( ! $this->is_module_active( 'product_quantity_rules' ) ) {
			wp_die( __( 'Product Quantity Rules module is not active.', 'b2b-sales-kit' ), 'Error', array( 'response' => 400 ) );
		}

		try {
			$quantity_data = $this->collect_quantity_rules_data();
			$this->output_csv_download( $quantity_data, 'b2bsk-quantity-rules-' . gmdate( 'Y-m-d' ) . '.csv' );
		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Failed to export quantity rules: ' . $e->getMessage() );
			}
			wp_die( __( 'Failed to export quantity rules. Please try again.', 'b2b-sales-kit' ), __( 'Export Error', 'b2b-sales-kit' ), array( 'response' => 500 ) );
		}
	}

	/**
	 * Export quantity rules template via AJAX.
	 */
	public function export_quantity_template() {
		// Check nonce and permissions
		if ( ! check_ajax_referer( 'b2bsk_tools', 'nonce', false ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Unauthorized access.', 'b2b-sales-kit' ), 'Error', array( 'response' => 403 ) );
		}

		// Check if product_quantity_rules module is active
		if ( ! $this->is_module_active( 'product_quantity_rules' ) ) {
			wp_die( __( 'Product Quantity Rules module is not active.', 'b2b-sales-kit' ), 'Error', array( 'response' => 400 ) );
		}

		try {
			$template_data = $this->collect_quantity_template_data();
			$this->output_csv_download( $template_data, 'b2bsk-quantity-template-' . gmdate( 'Y-m-d' ) . '.csv' );
		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Failed to export quantity template: ' . $e->getMessage() );
			}
			wp_die( __( 'Failed to export quantity template. Please try again.', 'b2b-sales-kit' ), __( 'Export Error', 'b2b-sales-kit' ), array( 'response' => 500 ) );
		}
	}

	/**
	 * Export group-specific pricing data via AJAX.
	 */
	public function export_group_pricing() {
		// Check nonce and permissions
		if ( ! check_ajax_referer( 'b2bsk_tools', 'nonce', false ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Unauthorized access.', 'b2b-sales-kit' ), 'Error', array( 'response' => 403 ) );
		}

		// Get group ID from request
		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
		if ( ! $group_id ) {
			wp_die( __( 'Invalid group ID.', 'b2b-sales-kit' ), 'Error', array( 'response' => 400 ) );
		}

		// Verify group exists
		$group = get_post( $group_id );
		if ( ! $group || 'b2bsk_group' !== $group->post_type ) {
			wp_die( __( 'Group not found.', 'b2b-sales-kit' ), 'Error', array( 'response' => 404 ) );
		}

		try {
			$this->export_group_pricing_csv( $group_id, $group->post_title );
		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Failed to export group pricing: ' . $e->getMessage() );
			}
			wp_die( __( 'Failed to export group pricing. Please try again.', 'b2b-sales-kit' ), __( 'Export Error', 'b2b-sales-kit' ), array( 'response' => 500 ) );
		}
	}

	/**
	 * Generate and output group-specific pricing CSV.
	 *
	 * @param int    $group_id   Group ID.
	 * @param string $group_name Group name.
	 */
	private function export_group_pricing_csv( $group_id, $group_name ) {
		// Set headers for CSV download
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="b2bsk-group-pricing-' . sanitize_file_name( $group_name ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Open output stream
		$output = fopen( 'php://output', 'w' );

		// Add BOM for UTF-8
		fprintf( $output, chr(0xEF) . chr(0xBB) . chr(0xBF) );

		// Generate CSV headers for group-specific export
		$headers = array(
			'Product ID',
			'SKU',
			'Product Name',
			'Base Regular Price',
			'Base Sale Price',
			$group_name . ' Regular Price',
			$group_name . ' Sale Price',
			$group_name . ' Tiered Price',
			'Stock Status',
			'Category'
		);

		fputcsv( $output, $headers );

		// Get all products
		$products = $this->get_products_for_export();

		foreach ( $products as $product ) {
			$row = $this->generate_group_pricing_csv_row( $product, $group_id );
			fputcsv( $output, $row );
		}

		fclose( $output );
		exit;
	}

	/**
	 * Generate CSV row for group-specific pricing.
	 *
	 * @param WC_Product $product  Product object.
	 * @param int        $group_id Group ID.
	 * @return array CSV row data.
	 */
	private function generate_group_pricing_csv_row( $product, $group_id ) {
		$product_id = $product->get_id();
		
		// Get product categories
		$categories = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) );
		$category_names = is_array( $categories ) ? implode( '; ', $categories ) : '';

		// Get group-specific pricing
		$group_regular_price = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
		$group_sale_price = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );
		$group_tiered_price = $this->get_tiered_price_string( $product_id, $group_id );

		return array(
			$product_id,
			$product->get_sku(),
			$product->get_name(),
			$product->get_regular_price(),
			$product->get_sale_price(),
			$group_regular_price,
			$group_sale_price,
			$group_tiered_price,
			$product->get_stock_status(),
			$category_names
		);
	}

	/**
	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		// Clear any tool-related transients
		global $wpdb;
		$pattern = 'b2bsk_tools_%';
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			"_transient_$pattern"
		) );
	}
}
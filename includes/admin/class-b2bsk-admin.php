<?php
/**
 * Admin functionality for the plugin.
 *
 * Handles admin area functionality including menus, scripts, and CPT registration.
 *
 * @package B2B Sales Kit
 * @subpackage B2B Sales Kit/Admin
 */

namespace B2BSalesKit\Admin;

/**
 * Admin class.
 */
class B2BSK_Admin {

	/**
	 * Settings API instance.
	 *
	 * @var B2BSK_Settings
	 */
	private $settings_api;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_settings();
		$this->init_hooks();
		$this->init_modules_admin();
	}

	/**
	 * Initialize settings API.
	 */
	private function init_settings() {
		if ( class_exists( '\B2BSalesKit\Admin\B2BSK_Settings' ) ) {
			$this->settings_api = new \B2BSalesKit\Admin\B2BSK_Settings();
		}
	}

	/**
	 * Initialize modules admin interface.
	 */
	private function init_modules_admin() {
		// Initialize the modules admin interface
		if ( class_exists( '\B2BSalesKit\Admin\B2BSK_Modules_Admin' ) ) {
			new \B2BSalesKit\Admin\B2BSK_Modules_Admin();
		}
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Admin menu.
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_menu', array( $this, 'reorder_admin_menu' ), 999 );
		
		// Admin scripts and styles.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		
		// Admin notices.
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		
		// AJAX handlers.
		add_action( 'wp_ajax_b2b_sales_kit_dismiss_notice', array( $this, 'dismiss_notice' ) );
		
		// Plugin action links.
		add_filter( 'plugin_action_links_' . B2B_SALES_KIT_BASENAME, array( $this, 'add_action_links' ) );
		
		// Admin body class.
		add_filter( 'admin_body_class', array( $this, 'admin_body_class' ) );
		
		// WooCommerce order admin integration
		add_action( 'add_meta_boxes', array( $this, 'add_order_pricing_rule_metabox' ) );
		add_action( 'wp_ajax_b2bsk_create_pricing_rule_from_order', array( $this, 'ajax_create_pricing_rule_from_order' ) );
		
		// Initialize Create Order page early to register AJAX handlers
		$this->init_create_order_page();
	}

	/**
	 * Initialize Create Order page early to register AJAX handlers.
	 * 
	 * Note: This functionality has been moved to the Customers module.
	 * The customers module will handle the command center and create order functionality.
	 */
	private function init_create_order_page() {
		// This functionality is now handled by the customers module
		// No longer needed as AJAX handlers are registered by the customers module directly
	}

	/**
	 * Add admin menu pages.
	 */
	public function add_admin_menu() {
		// Main menu page.
		add_menu_page(
			__( 'B2B Sales Kit', 'b2b-sales-kit' ),
			__( 'B2B Sales Kit', 'b2b-sales-kit' ),
			'manage_options',
			'b2b-sales-kit',
			array( $this, 'render_dashboard_page' ),
			$this->get_menu_icon_svg(),
			56
		);

		// Dashboard submenu (only show if Dashboard module is active)
		if ( $this->is_module_active( 'dashboard' ) ) {
			add_submenu_page(
				'b2b-sales-kit',
				__( 'Dashboard', 'b2b-sales-kit' ),
				__( 'Dashboard', 'b2b-sales-kit' ),
				'manage_options',
				'b2b-sales-kit',
				array( $this, 'render_dashboard_page' ),
				0
			);
		}

		// Create Order submenu - Position 2 (Daily Operations)  
		// Create Order submenu is now handled by the Customers module
		// This avoids duplicate menu registrations

		// Customer Groups submenu - Position 3 (User Management)
		if ( $this->is_module_active( 'groups' ) ) {
			add_submenu_page(
				'b2b-sales-kit',
				__( 'Customer Groups', 'b2b-sales-kit' ),
				__( 'Customer Groups', 'b2b-sales-kit' ),
				'manage_woocommerce',
				'b2b-sales-kit-groups',
				array( $this, 'render_groups_page' ),
				3
			);
		}

		// Settings submenu - Position 10 (Admin & Setup)
		add_submenu_page(
			'b2b-sales-kit',
			__( 'Settings', 'b2b-sales-kit' ),
			__( 'Settings', 'b2b-sales-kit' ),
			'manage_options',
			'b2b-sales-kit-settings',
			array( $this, 'render_settings_page' ),
			10
		);

		// Tools submenu - Position 11 (Admin & Setup)
		if ( $this->is_module_active( 'tools' ) ) {
			add_submenu_page(
				'b2b-sales-kit',
				__( 'Tools', 'b2b-sales-kit' ),
				__( 'Tools', 'b2b-sales-kit' ),
				'manage_options',
				'b2b-sales-kit-tools',
				array( $this, 'render_tools_page' ),
				11
			);
		}

		// Integrations submenu - Position 12 (Admin & Setup)
		if ( $this->is_module_active( 'integrations' ) ) {
			add_submenu_page(
				'b2b-sales-kit',
				__( 'Integrations', 'b2b-sales-kit' ),
				__( 'Integrations', 'b2b-sales-kit' ),
				'manage_options',
				'b2b-sales-kit-integrations',
				array( $this, 'render_integrations_page' ),
				12
			);
		}
	}

	/**
	 * Reorder ALL submenu items to admin-optimized workflow order.
	 * Centralizes menu sorting to ensure consistent UI across all active modules.
	 */
	public function reorder_admin_menu() {
		global $submenu;

		// Ensure the B2B Sales Kit submenu exists
		if ( ! isset( $submenu['b2b-sales-kit'] ) ) {
			return;
		}

		// Define the desired order - admin workflow optimized (Daily Use Priority)
		$desired_order = array(
			0  => 'b2b-sales-kit',                      // Dashboard
			1  => 'edit.php?post_type=b2bsk_quote_req', // Quote Requests (Daily)
			2  => 'b2bsk-customer-management',         // Account Manager (Daily)
			3  => 'b2bsk-visibility-manager',          // Visibility Manager (Daily/Catalog)
			4  => 'b2bsk-reports',                     // Reports
			5  => 'edit.php?post_type=b2bsk_price_rule', // Dynamic Pricing
			6  => 'edit.php?post_type=b2bsk_offer',     // Special Offers
			7  => 'b2b-sales-kit-groups',               // Customer Groups
			8  => 'b2bsk-registration-roles',           // Registration Roles
			9  => 'b2bsk-custom-fields',                // Custom Fields
			10 => 'b2b-sales-kit-integrations',         // Integrations
			11 => 'b2b-sales-kit-settings',             // Settings
			12 => 'b2b-sales-kit-tools',                // Tools
		);

		// Create new ordered submenu
		$new_submenu = array();
		$found_items = array();

		// First, find all existing items and map them by slug
		foreach ( $submenu['b2b-sales-kit'] as $key => $menu_item ) {
			if ( isset( $menu_item[2] ) ) {
				$slug = $menu_item[2];
				$found_items[ $slug ] = $menu_item;
			}
		}

		// Build new menu in desired order
		foreach ( $desired_order as $position => $slug ) {
			if ( isset( $found_items[ $slug ] ) ) {
				$new_submenu[ $position ] = $found_items[ $slug ];
				unset( $found_items[ $slug ] );
			}
		}

		// Add any remaining items that weren't in our desired order
		$extra_position = 50;
		foreach ( $found_items as $menu_item ) {
			$new_submenu[ $extra_position ] = $menu_item;
			$extra_position++;
		}

		// Replace the submenu with our ordered version
		$submenu['b2b-sales-kit'] = $new_submenu;
		ksort( $submenu['b2b-sales-kit'] );
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_scripts( $hook ) {
		// Only load on our admin pages.
		if ( false === strpos( $hook, 'b2b-sales-kit' ) ) {
			return;
		}

		// Global admin styles.
		wp_enqueue_style(
			'b2bsk-admin',
			B2B_SALES_KIT_URL . 'assets/css/admin.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		// Global admin scripts.
		wp_enqueue_script(
			'b2bsk-admin',
			B2B_SALES_KIT_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		// Localize script.
		wp_localize_script(
			'b2bsk-admin',
			'b2bsk_admin',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_admin' ),
				'nonces'   => array(
					'rule_meta'      => wp_create_nonce( 'b2bsk_rule_meta' ),
					'search_groups'  => wp_create_nonce( 'b2bsk_search_groups' ),
					'search_users'   => wp_create_nonce( 'b2bsk_search_users' )
				),
				'groups_active' => $this->is_groups_module_active(),
				'strings'  => array(
					'confirm_delete' => __( 'Are you sure you want to delete this item?', 'b2b-sales-kit' ),
					'saving'         => __( 'Saving...', 'b2b-sales-kit' ),
					'saved'          => __( 'Saved!', 'b2b-sales-kit' ),
					'error'          => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
				),
			)
		);

		// Load specific scripts based on page.
		$screen = get_current_screen();
		
		if ( $screen && false !== strpos( $screen->id, 'b2bsk-settings' ) ) {
			// Color picker for settings.
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script( 'wp-color-picker' );
			
			// Media uploader.
			wp_enqueue_media();
		}

		// Load DataTables on list pages - Use CDN version as fallback.
		if ( $this->should_load_datatables( $hook ) ) {
			// Check if local files exist, otherwise use CDN
			$datatables_css = B2B_SALES_KIT_DIR . 'assets/lib/datatables/datatables.min.css';
			$datatables_js = B2B_SALES_KIT_DIR . 'assets/lib/datatables/datatables.min.js';
			
			if ( file_exists( $datatables_css ) && file_exists( $datatables_js ) ) {
				wp_enqueue_style(
					'datatables',
					B2B_SALES_KIT_URL . 'assets/lib/datatables/datatables.min.css',
					array(),
					B2B_SALES_KIT_VERSION
				);
				
				wp_enqueue_script(
					'datatables',
					B2B_SALES_KIT_URL . 'assets/lib/datatables/datatables.min.js',
					array( 'jquery' ),
					B2B_SALES_KIT_VERSION,
					true
				);
			} else {
				// Use CDN version
				wp_enqueue_style(
					'datatables',
					'https://cdn.datatables.net/1.13.7/css/jquery.dataTables.min.css',
					array(),
					'1.13.7'
				);
				
				wp_enqueue_script(
					'datatables',
					'https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js',
					array( 'jquery' ),
					'1.13.7',
					true
				);
			}
		}

		// Load Select2 where needed - Use CDN version as fallback.
		if ( $this->should_load_select2( $hook ) ) {
			// Check if local files exist, otherwise use CDN
			$select2_css = B2B_SALES_KIT_DIR . 'assets/lib/select2/select2.min.css';
			$select2_js = B2B_SALES_KIT_DIR . 'assets/lib/select2/select2.min.js';
			
			if ( file_exists( $select2_css ) && file_exists( $select2_js ) ) {
				wp_enqueue_style(
					'select2',
					B2B_SALES_KIT_URL . 'assets/lib/select2/select2.min.css',
					array(),
					B2B_SALES_KIT_VERSION
				);
				
				wp_enqueue_script(
					'select2',
					B2B_SALES_KIT_URL . 'assets/lib/select2/select2.min.js',
					array( 'jquery' ),
					B2B_SALES_KIT_VERSION,
					true
				);
			} else {
				// Use CDN version
				wp_enqueue_style(
					'select2',
					'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css',
					array(),
					'4.1.0'
				);
				
				wp_enqueue_script(
					'select2',
					'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js',
					array( 'jquery' ),
					'4.1.0',
					true
				);
			}
		}
	}

	/**
	 * Check if DataTables should be loaded.
	 *
	 * @param string $hook Current page hook.
	 * @return bool
	 */
	private function should_load_datatables( $hook ) {
		$datatables_pages = array(
			'b2b-sales-kit_page_b2b-sales-kit-groups',
			'b2b-sales-kit_page_b2b-sales-kit-rules',
			'edit.php',
		);

		return in_array( $hook, $datatables_pages, true );
	}

	/**
	 * Check if Select2 should be loaded.
	 *
	 * @param string $hook Current page hook.
	 * @return bool
	 */
	private function should_load_select2( $hook ) {
		$select2_pages = array(
			'b2b-sales-kit_page_b2b-sales-kit-settings',
			'b2b-sales-kit_page_b2b-sales-kit-groups',
			'b2b-sales-kit_page_b2b-sales-kit-rules',
		);

		return in_array( $hook, $select2_pages, true );
	}

	/**
	 * Render dashboard page.
	 */
	public function render_dashboard_page() {
		// Check if Dashboard Module is active and let it handle rendering
		if ( function_exists( 'b2bsk' ) && b2bsk()->get_core() ) {
			$dashboard_module = b2bsk()->get_core()->get_module( 'dashboard' );
			if ( $dashboard_module && method_exists( $dashboard_module, 'render_dashboard_page' ) ) {
				// Dashboard module is active - delegate completely to it
				$dashboard_module->render_dashboard_page();
				return;
			}
		}
		
		// Fallback to the old simple dashboard if module is not available
		$this->render_admin_page_shell( 'dashboard', __( 'B2B Sales Kit Dashboard', 'b2b-sales-kit' ) );
		?>
		<div class="b2bsk-dashboard">
			<div class="b2bsk-dashboard-widgets">
				<div class="b2bsk-widget">
					<h3><?php esc_html_e( 'Quick Stats', 'b2b-sales-kit' ); ?></h3>
					<div class="b2bsk-stats">
						<div class="stat-item">
							<span class="stat-number"><?php echo esc_html( $this->get_b2b_users_count() ); ?></span>
							<span class="stat-label"><?php esc_html_e( 'B2B Users', 'b2b-sales-kit' ); ?></span>
						</div>
						<div class="stat-item">
							<span class="stat-number"><?php echo esc_html( $this->get_groups_count() ); ?></span>
							<span class="stat-label"><?php esc_html_e( 'Groups', 'b2b-sales-kit' ); ?></span>
						</div>
						<div class="stat-item">
							<span class="stat-number"><?php echo esc_html( $this->get_pending_users_count() ); ?></span>
							<span class="stat-label"><?php esc_html_e( 'Pending Approval', 'b2b-sales-kit' ); ?></span>
						</div>
					</div>
				</div>

				<div class="b2bsk-widget">
					<h3><?php esc_html_e( 'Quick Actions', 'b2b-sales-kit' ); ?></h3>
					<div class="b2bsk-actions">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=b2b-sales-kit-settings' ) ); ?>" class="button button-primary">
							<?php esc_html_e( 'Configure Settings', 'b2b-sales-kit' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=b2bsk_group' ) ); ?>" class="button">
							<?php esc_html_e( 'Manage Groups', 'b2b-sales-kit' ); ?>
						</a>
						<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=b2bsk_price_rule' ) ); ?>" class="button">
							<?php esc_html_e( 'Dynamic Rules', 'b2b-sales-kit' ); ?>
						</a>
					</div>
				</div>
			</div>
		</div>
		<?php
		$this->render_admin_page_footer();
	}

	/**
	 * Render settings page.
	 */
	public function render_settings_page() {
		// Use the singleton instance to prevent multiple instantiations
		if ( $this->settings_api ) {
			$this->settings_api->render_settings_page();
		} else {
			$this->render_placeholder_page();
		}
	}

	/**
	 * Render tools page.
	 */
	public function render_tools_page() {
		// Check if the Tools module is available and delegate to it
		if ( function_exists( 'b2bsk' ) && b2bsk()->get_core() ) {
			$tools_module = b2bsk()->get_core()->get_module( 'tools' );
			if ( $tools_module && method_exists( $tools_module, 'render_tools_page' ) ) {
				$tools_module->render_tools_page();
				return;
			}
		}
		
		// Fallback to placeholder if module not available
		$this->render_placeholder_page();
	}

	/**
	 * Render integrations page.
	 */
	public function render_integrations_page() {
		// Check if the Integrations module is available and delegate to it
		if ( function_exists( 'b2bsk' ) && b2bsk()->get_core() ) {
			$integrations_module = b2bsk()->get_core()->get_module( 'integrations' );
			if ( $integrations_module && method_exists( $integrations_module, 'render_admin_page' ) ) {
				$integrations_module->render_admin_page();
				return;
			}
		}
		
		// Fallback to placeholder if module not available
		$this->render_placeholder_page();
	}

	/**
	 * DEPRECATED: Create order page rendering is now handled by the Customers module.
	 * This method is kept for backward compatibility but should not be used.
	 */

	/**
	 * Render groups page.
	 */
	public function render_groups_page() {
		// Show the groups list page where users can select which group to manage
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Customer Groups', 'b2b-sales-kit' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=b2bsk_group' ) ); ?>" class="page-title-action">
				<?php esc_html_e( 'Add New Group', 'b2b-sales-kit' ); ?>
			</a>
			<hr class="wp-header-end">
			
			<div class="b2bsk-groups-grid">
				<?php
				// Add B2C virtual group first
				$b2c_user_count = class_exists( '\B2BSalesKit\Core\B2BSK_Helper' ) ? \B2BSalesKit\Core\B2BSK_Helper::get_b2c_customer_count() : 0;
				$b2c_command_center_url = add_query_arg( array(
					'page'     => 'b2b-sales-kit-group-command-center',
					'group_id' => 'b2c',
				), admin_url( 'admin.php' ) );
				?>
				<div class="b2bsk-group-card b2c-group-card">
					<h3>
						<a href="<?php echo esc_url( $b2c_command_center_url ); ?>">
							<span class="dashicons dashicons-store" style="margin-right: 8px; color: #0073aa;"></span>
							<?php esc_html_e( 'B2C Customers (Retail)', 'b2b-sales-kit' ); ?>
						</a>
					</h3>
					<p class="description">
						<?php 
						printf( 
							_n( '%d customer', '%d customers', $b2c_user_count, 'b2b-sales-kit' ),
							$b2c_user_count 
						); 
						?>
						<?php esc_html_e( ' • Virtual group for regular retail customers', 'b2b-sales-kit' ); ?>
					</p>
					<div class="b2bsk-group-actions">
						<a href="<?php echo esc_url( $b2c_command_center_url ); ?>" class="button button-primary">
							<?php esc_html_e( 'Manage B2C Customers', 'b2b-sales-kit' ); ?>
						</a>
						<span class="button button-secondary disabled" title="<?php esc_attr_e( 'B2C is a virtual group and cannot be edited directly', 'b2b-sales-kit' ); ?>">
							<?php esc_html_e( 'Virtual Group', 'b2b-sales-kit' ); ?>
						</span>
					</div>
				</div>
				
				<?php
				// Get all published groups
				$groups = get_posts( array(
					'post_type'      => 'b2bsk_group',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'orderby'        => 'title',
					'order'          => 'ASC',
				) );
				
				if ( ! empty( $groups ) ) : 
					foreach ( $groups as $group ) : 
						$user_count = $this->get_group_user_count( $group->ID );
						$command_center_url = add_query_arg( array(
							'page'     => 'b2b-sales-kit-group-command-center',
							'group_id' => $group->ID,
						), admin_url( 'admin.php' ) );
						?>
						<div class="b2bsk-group-card">
							<h3>
								<a href="<?php echo esc_url( $command_center_url ); ?>">
									<?php echo esc_html( $group->post_title ); ?>
								</a>
							</h3>
							<p class="description">
								<?php 
								printf( 
									_n( '%d member', '%d members', $user_count, 'b2b-sales-kit' ),
									$user_count 
								); 
								?>
							</p>
							<div class="b2bsk-group-actions">
								<a href="<?php echo esc_url( $command_center_url ); ?>" class="button button-primary">
									<?php esc_html_e( 'Manage Group', 'b2b-sales-kit' ); ?>
								</a>
								<a href="<?php echo esc_url( get_edit_post_link( $group->ID ) ); ?>" class="button button-secondary">
									<?php esc_html_e( 'Quick Edit', 'b2b-sales-kit' ); ?>
								</a>
							</div>
						</div>
					<?php endforeach; 
				endif; ?>
			</div>
				
			
			<?php if ( empty( $groups ) ) : ?>
				<div class="b2bsk-no-b2b-groups" style="margin-top: 20px;">
					<h3><?php esc_html_e( 'No B2B Groups Yet', 'b2b-sales-kit' ); ?></h3>
					<p><?php esc_html_e( 'Create your first B2B customer group to start managing wholesale and business customers.', 'b2b-sales-kit' ); ?></p>
					<p>
						<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=b2bsk_group' ) ); ?>" class="button button-primary">
							<?php esc_html_e( 'Create Your First B2B Group', 'b2b-sales-kit' ); ?>
						</a>
					</p>
				</div>
			<?php endif; ?>
			
			<style>
			.b2bsk-groups-grid {
				display: grid;
				grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
				gap: 20px;
				margin-top: 20px;
			}
			.b2bsk-group-card {
				border: 1px solid #c3c4c7;
				padding: 20px;
				background: #fff;
				border-radius: 4px;
			}
			.b2bsk-group-card h3 {
				margin-top: 0;
				margin-bottom: 10px;
			}
			.b2bsk-group-card h3 a {
				text-decoration: none;
			}
			.b2bsk-group-actions {
				margin-top: 15px;
			}
			.b2bsk-group-actions .button {
				margin-right: 10px;
			}
			/* B2C Group Special Styling */
			.b2c-group-card {
				border: 2px solid #0073aa;
				background: linear-gradient(135deg, #f0f8ff 0%, #ffffff 100%);
				position: relative;
			}
			.b2c-group-card::before {
				content: "Virtual Group";
				position: absolute;
				top: 10px;
				right: 15px;
				background: #0073aa;
				color: white;
				font-size: 11px;
				padding: 3px 8px;
				border-radius: 3px;
				font-weight: 500;
			}
			.b2c-group-card h3 a {
				color: #0073aa;
				font-weight: 600;
			}
			.b2bsk-group-actions .disabled {
				opacity: 0.6;
				cursor: not-allowed;
			}
			</style>
		</div>
		<?php
	}

	/**
	 * Render emails page.
	 * 
	 * @deprecated Email settings are now integrated into the main settings page.
	 */
	public function render_emails_page() {
		// Redirect to settings page with emails tab
		wp_redirect( admin_url( 'admin.php?page=b2b-sales-kit-settings&tab=emails' ) );
		exit;
	}

	/**
	 * Render modules page.
	 * 
	 * @deprecated Modules management is now integrated into the main settings page.
	 */
	public function render_modules_page() {
		// Redirect to settings page with modules tab
		wp_redirect( admin_url( 'admin.php?page=b2b-sales-kit-settings&tab=modules' ) );
		exit;
	}

	/**
	 * Render placeholder page for modules not yet implemented.
	 */
	public function render_placeholder_page() {
		$page_title = __( 'Coming Soon', 'b2b-sales-kit' );
		$this->render_admin_page_shell( 'placeholder', $page_title );
		?>
		<div class="b2bsk-placeholder">
			<h2><?php esc_html_e( 'This feature is coming soon!', 'b2b-sales-kit' ); ?></h2>
			<p><?php esc_html_e( 'This module is currently under development and will be available in a future release.', 'b2b-sales-kit' ); ?></p>
		</div>
		<?php
		$this->render_admin_page_footer();
	}

	/**
	 * Render admin page shell.
	 *
	 * @param string $page_slug Page slug for CSS classes.
	 * @param string $page_title Page title.
	 */
	public function render_admin_page_shell( $page_slug, $page_title ) {
		?>
		<div class="wrap b2bsk-admin b2bsk-<?php echo esc_attr( $page_slug ); ?>">
			<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
			<hr class="wp-header-end">
		<?php
	}

	/**
	 * Render admin page footer.
	 */
	public function render_admin_page_footer() {
		?>
		</div>
		<?php
	}

	/**
	 * Register custom post type.
	 *
	 * @param string $slug          CPT slug.
	 * @param string $singular      Singular name.
	 * @param string $plural        Plural name.
	 * @param array  $labels_override Override default labels.
	 * @param array  $args_override Override default args.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function register_cpt( $slug, $singular, $plural, $labels_override = array(), $args_override = array() ) {
		$labels = wp_parse_args( $labels_override, array(
			'name'                  => $plural,
			'singular_name'         => $singular,
			'menu_name'             => $plural,
			'name_admin_bar'        => $singular,
			'archives'              => sprintf( __( '%s Archives', 'b2b-sales-kit' ), $singular ),
			'attributes'            => sprintf( __( '%s Attributes', 'b2b-sales-kit' ), $singular ),
			'parent_item_colon'     => sprintf( __( 'Parent %s:', 'b2b-sales-kit' ), $singular ),
			'all_items'             => sprintf( __( 'All %s', 'b2b-sales-kit' ), $plural ),
			'add_new_item'          => sprintf( __( 'Add New %s', 'b2b-sales-kit' ), $singular ),
			'add_new'               => __( 'Add New', 'b2b-sales-kit' ),
			'new_item'              => sprintf( __( 'New %s', 'b2b-sales-kit' ), $singular ),
			'edit_item'             => sprintf( __( 'Edit %s', 'b2b-sales-kit' ), $singular ),
			'update_item'           => sprintf( __( 'Update %s', 'b2b-sales-kit' ), $singular ),
			'view_item'             => sprintf( __( 'View %s', 'b2b-sales-kit' ), $singular ),
			'view_items'            => sprintf( __( 'View %s', 'b2b-sales-kit' ), $plural ),
			'search_items'          => sprintf( __( 'Search %s', 'b2b-sales-kit' ), $plural ),
			'not_found'             => __( 'Not found', 'b2b-sales-kit' ),
			'not_found_in_trash'    => __( 'Not found in Trash', 'b2b-sales-kit' ),
			'featured_image'        => __( 'Featured Image', 'b2b-sales-kit' ),
			'set_featured_image'    => __( 'Set featured image', 'b2b-sales-kit' ),
			'remove_featured_image' => __( 'Remove featured image', 'b2b-sales-kit' ),
			'use_featured_image'    => __( 'Use as featured image', 'b2b-sales-kit' ),
			'insert_into_item'      => sprintf( __( 'Insert into %s', 'b2b-sales-kit' ), strtolower( $singular ) ),
			'uploaded_to_this_item' => sprintf( __( 'Uploaded to this %s', 'b2b-sales-kit' ), strtolower( $singular ) ),
			'items_list'            => sprintf( __( '%s list', 'b2b-sales-kit' ), $plural ),
			'items_list_navigation' => sprintf( __( '%s list navigation', 'b2b-sales-kit' ), $plural ),
			'filter_items_list'     => sprintf( __( 'Filter %s list', 'b2b-sales-kit' ), strtolower( $plural ) ),
		) );

		$args = wp_parse_args( $args_override, array(
			'label'                 => $plural,
			'description'           => sprintf( __( '%s for B2B Sales Kit', 'b2b-sales-kit' ), $plural ),
			'labels'                => $labels,
			'supports'              => array( 'title', 'editor' ),
			'hierarchical'          => false,
			'public'                => false,
			'show_ui'               => true,
			'show_in_menu'          => 'b2b-sales-kit',
			'menu_position'         => 5,
			'show_in_admin_bar'     => false,
			'show_in_nav_menus'     => false,
			'can_export'            => true,
			'has_archive'           => false,
			'exclude_from_search'   => true,
			'publicly_queryable'    => false,
			'capability_type'       => 'product',
			'map_meta_cap'          => true,
		) );

		return register_post_type( $slug, $args );
	}

	/**
	 * Register taxonomy.
	 *
	 * @param string       $slug          Taxonomy slug.
	 * @param array|string $post_types    Post types to attach to.
	 * @param string       $singular      Singular name.
	 * @param string       $plural        Plural name.
	 * @param array        $labels_override Override default labels.
	 * @param array        $args_override Override default args.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function register_taxonomy( $slug, $post_types, $singular, $plural, $labels_override = array(), $args_override = array() ) {
		$labels = wp_parse_args( $labels_override, array(
			'name'                       => $plural,
			'singular_name'              => $singular,
			'menu_name'                  => $plural,
			'all_items'                  => sprintf( __( 'All %s', 'b2b-sales-kit' ), $plural ),
			'parent_item'                => sprintf( __( 'Parent %s', 'b2b-sales-kit' ), $singular ),
			'parent_item_colon'          => sprintf( __( 'Parent %s:', 'b2b-sales-kit' ), $singular ),
			'new_item_name'              => sprintf( __( 'New %s Name', 'b2b-sales-kit' ), $singular ),
			'add_new_item'               => sprintf( __( 'Add New %s', 'b2b-sales-kit' ), $singular ),
			'edit_item'                  => sprintf( __( 'Edit %s', 'b2b-sales-kit' ), $singular ),
			'update_item'                => sprintf( __( 'Update %s', 'b2b-sales-kit' ), $singular ),
			'view_item'                  => sprintf( __( 'View %s', 'b2b-sales-kit' ), $singular ),
			'separate_items_with_commas' => sprintf( __( 'Separate %s with commas', 'b2b-sales-kit' ), strtolower( $plural ) ),
			'add_or_remove_items'        => sprintf( __( 'Add or remove %s', 'b2b-sales-kit' ), strtolower( $plural ) ),
			'choose_from_most_used'      => sprintf( __( 'Choose from the most used', 'b2b-sales-kit' ) ),
			'popular_items'              => sprintf( __( 'Popular %s', 'b2b-sales-kit' ), $plural ),
			'search_items'               => sprintf( __( 'Search %s', 'b2b-sales-kit' ), $plural ),
			'not_found'                  => __( 'Not Found', 'b2b-sales-kit' ),
			'no_terms'                   => sprintf( __( 'No %s', 'b2b-sales-kit' ), strtolower( $plural ) ),
			'items_list'                 => sprintf( __( '%s list', 'b2b-sales-kit' ), $plural ),
			'items_list_navigation'      => sprintf( __( '%s list navigation', 'b2b-sales-kit' ), $plural ),
		) );

		$args = wp_parse_args( $args_override, array(
			'labels'                     => $labels,
			'hierarchical'               => true,
			'public'                     => false,
			'show_ui'                    => true,
			'show_admin_column'          => true,
			'show_in_nav_menus'          => false,
			'show_tagcloud'              => false,
			'capabilities'               => array(
				'manage_terms' => 'manage_woocommerce',
				'edit_terms'   => 'manage_woocommerce',
				'delete_terms' => 'manage_woocommerce',
				'assign_terms' => 'edit_products',
			),
		) );

		return register_taxonomy( $slug, $post_types, $args );
	}

	/**
	 * Display admin notices.
	 */
	public function admin_notices() {
		// Activation notice.
		if ( get_transient( 'b2b_sales_kit_activated' ) ) {
			?>
			<div class="notice notice-success is-dismissible">
				<p><?php esc_html_e( 'B2B Sales Kit has been activated successfully!', 'b2b-sales-kit' ); ?></p>
			</div>
			<?php
			delete_transient( 'b2b_sales_kit_activated' );
		}

		// License notice.
		$license_settings = get_option( 'b2b_sales_kit_license_settings', array() );
		if ( empty( $license_settings['license_key'] ) && ! get_user_meta( get_current_user_id(), 'b2bsk_license_notice_dismissed', true ) ) {
			?>
			<div class="notice notice-warning is-dismissible" data-notice="license">
				<p>
					<?php
					printf(
						/* translators: %s: settings page URL */
						__( 'Please enter your B2B Sales Kit license key to receive updates and support. <a href="%s">Enter License Key</a>', 'b2b-sales-kit' ),
						esc_url( admin_url( 'admin.php?page=b2b-sales-kit-settings&tab=license' ) )
					);
					?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * AJAX handler for dismissing notices.
	 */
	public function dismiss_notice() {
		check_ajax_referer( 'b2bsk_admin', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized access.', 'b2b-sales-kit' ) ), 403 );
		}

		$notice = sanitize_text_field( $_POST['notice'] ?? '' );
		
		if ( $notice ) {
			update_user_meta( get_current_user_id(), 'b2bsk_' . $notice . '_notice_dismissed', true );
		}

		wp_send_json_success();
	}

	/**
	 * Add plugin action links.
	 *
	 * @param array $links Existing links.
	 * @return array Modified links.
	 */
	public function add_action_links( $links ) {
		$action_links = array(
			'settings' => '<a href="' . admin_url( 'admin.php?page=b2b-sales-kit-settings' ) . '">' . __( 'Settings', 'b2b-sales-kit' ) . '</a>',
			'support'  => '<a href="https://b2bsaleskit.com/support/" target="_blank">' . __( 'Support', 'b2b-sales-kit' ) . '</a>',
		);

		return array_merge( $action_links, $links );
	}

	/**
	 * Add admin body class.
	 *
	 * @param string $classes Existing classes.
	 * @return string Modified classes.
	 */
	public function admin_body_class( $classes ) {
		$screen = get_current_screen();
		
		if ( $screen && false !== strpos( $screen->base, 'b2b-sales-kit' ) ) {
			$classes .= ' b2bsk-admin-page';
		}

		return $classes;
	}

	/**
	 * Get B2B users count.
	 *
	 * @return int
	 */
	private function get_b2b_users_count() {
		$count = get_transient( 'b2b_sales_kit_b2b_users_count' );
		
		if ( false === $count ) {
			$user_query = new \WP_User_Query( array(
				'meta_key'   => '_b2bsk_is_b2b',
				'meta_value' => 'yes',
				'count_total' => true,
				'fields' => 'ID',
			) );
			
			$count = $user_query->get_total();
			set_transient( 'b2b_sales_kit_b2b_users_count', $count, HOUR_IN_SECONDS );
		}

		return absint( $count );
	}

	/**
	 * Get groups count.
	 *
	 * @return int
	 */
	private function get_groups_count() {
		$count = wp_count_posts( 'b2bsk_group' );
		return isset( $count->publish ) ? absint( $count->publish ) : 0;
	}

	/**
	 * Get pending users count.
	 *
	 * @return int
	 */
	private function get_pending_users_count() {
		$count = get_transient( 'b2b_sales_kit_pending_users_count' );
		
		if ( false === $count ) {
			$user_query = new \WP_User_Query( array(
				'meta_key'   => '_b2bsk_account_approved',
				'meta_value' => 'pending',
				'count_total' => true,
				'fields' => 'ID',
			) );
			
			$count = $user_query->get_total();
			set_transient( 'b2b_sales_kit_pending_users_count', $count, HOUR_IN_SECONDS );
		}

		return absint( $count );
	}

	/**
	 * Check if a module is active.
	 *
	 * @param string $module_id Module ID to check.
	 * @return bool True if module is active, false otherwise.
	 */
	private function is_module_active( $module_id ) {
		// During early initialization, the module manager may not be available yet.
		// In such cases, we need to check if the core is fully loaded.
		if ( ! function_exists( 'b2bsk' ) || ! b2bsk()->get_core() ) {
			return false;
		}
		
		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			return false;
		}
		
		return $module_manager->is_module_active( $module_id );
	}
	
	/**
	 * Check if the groups module is active.
	 *
	 * @return bool True if groups module is active, false otherwise.
	 */
	private function is_groups_module_active() {
		if ( function_exists('b2bsk') && b2bsk()->get_core() && b2bsk()->get_core()->get_module_manager() ) {
			return b2bsk()->get_core()->get_module_manager()->is_module_active( 'groups' );
		}
		return false;
	}

	/**
	 * Get the settings API instance.
	 *
	 * @return \B2BSalesKit\Admin\B2BSK_Settings|null
	 */
	public function get_settings_api() {
		return $this->settings_api;
	}

	/**
	 * Get user count for a specific group.
	 *
	 * @param int $group_id Group ID.
	 * @return int User count.
	 */
	private function get_group_user_count( $group_id ) {
		$user_query = new \WP_User_Query( array(
			'meta_key'    => '_b2bsk_customergroup',
			'meta_value'  => $group_id,
			'count_total' => true,
			'fields'      => 'ID',
		) );
		
		return $user_query->get_total();
	}

	/**
	 * Get custom SVG icon for admin menu.
	 *
	 * @return string Base64 encoded SVG icon.
	 */
	private function get_menu_icon_svg() {
		$svg = '<svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
			<path d="M4 15V8L6 6H8V15H4Z" fill="currentColor"/>
			<path d="M12 15V5L14 3H16V15H12Z" fill="currentColor"/>
			<path d="M8.5 10H11.5C11.776 10 12 10.224 12 10.5C12 10.776 11.776 11 11.5 11H8.5C8.224 11 8 10.776 8 10.5C8 10.224 8.224 10 8.5 10Z" fill="currentColor"/>
			<rect x="2" y="15" width="16" height="2" fill="currentColor"/>
		</svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * Add pricing rule meta box to WooCommerce order edit screen.
	 */
	public function add_order_pricing_rule_metabox() {
		$screen = get_current_screen();
		
		// Only add to shop_order post type
		if ( ! $screen || 'shop_order' !== $screen->id ) {
			return;
		}
		
		// Only add if user can manage WooCommerce
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		
		add_meta_box(
			'b2bsk-order-pricing-rules',
			__( 'B2B Pricing Rules', 'b2b-sales-kit' ),
			array( $this, 'render_order_pricing_rule_metabox' ),
			'shop_order',
			'side',
			'default'
		);
	}

	/**
	 * Render the pricing rule meta box for order edit screen.
	 *
	 * @param WP_Post $post Order post object.
	 */
	public function render_order_pricing_rule_metabox( $post ) {
		$order = wc_get_order( $post->ID );
		if ( ! $order ) {
			echo '<p>' . esc_html__( 'Unable to load order data.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		
		$customer_id = $order->get_customer_id();
		if ( ! $customer_id ) {
			echo '<p>' . esc_html__( 'Only available for registered customers.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		
		// Check if order has custom pricing
		$custom_pricing_data = $this->extract_custom_pricing_from_order( $order );
		
		if ( empty( $custom_pricing_data ) ) {
			echo '<p>' . esc_html__( 'No custom pricing detected in this order.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		
		wp_nonce_field( 'b2bsk_order_pricing_rule', 'b2bsk_order_pricing_rule_nonce' );
		?>
		<div class="b2bsk-order-pricing-section">
			<div class="notice notice-info inline">
				<p><strong><?php esc_html_e( 'Custom Pricing Detected', 'b2b-sales-kit' ); ?></strong><br>
				<?php esc_html_e( 'This order contains custom pricing that differs from regular prices.', 'b2b-sales-kit' ); ?></p>
			</div>
			
			<div class="custom-pricing-mini-rows">
				<?php foreach ( $custom_pricing_data as $product_id => $price_data ) : ?>
					<div class="pricing-mini-row">
						<div class="product-name"><?php echo esc_html( $price_data['name'] ); ?></div>
						<div class="price-details">
							<span class="custom-price"><?php echo wc_price( $price_data['custom_price'] ); ?></span>
							<?php if ( $price_data['savings'] != 0 ) : ?>
								<span class="price-diff <?php echo $price_data['savings'] > 0 ? 'savings' : 'markup'; ?>">
									<?php echo $price_data['savings'] > 0 ? '-' : '+'; ?><?php echo wc_price( abs( $price_data['savings'] ) ); ?>
								</span>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
			
			<button type="button" id="create-pricing-rule-from-order" class="button button-primary" data-order-id="<?php echo esc_attr( $post->ID ); ?>" data-default-name="<?php echo esc_attr( sprintf( __( 'Order #%s Pricing', 'b2b-sales-kit' ), $order->get_order_number() ) ); ?>">
				<?php esc_html_e( 'Convert to Pricing Rule', 'b2b-sales-kit' ); ?>
			</button>
			<span class="spinner" style="float: none; margin-left: 10px;"></span>
			
			<div id="pricing-rule-result" class="b2bsk-result-area"></div>
		</div>
		
		<style>
		.custom-pricing-mini-rows {
			border: 1px solid #ddd;
			border-radius: 3px;
			background: #fff;
			margin: 12px 0;
		}
		
		.pricing-mini-row {
			display: flex;
			justify-content: space-between;
			align-items: center;
			padding: 8px 12px;
			border-bottom: 1px solid #f1f1f1;
			font-size: 13px;
		}
		
		.pricing-mini-row:last-child {
			border-bottom: none;
		}
		
		.pricing-mini-row:nth-child(even) {
			background: #f9f9f9;
		}
		
		.product-name {
			font-weight: 500;
			color: #333;
			flex: 1;
		}
		
		.price-details {
			display: flex;
			align-items: center;
			gap: 8px;
		}
		
		.custom-price {
			font-weight: 600;
			color: #2c3e50;
		}
		
		.price-diff {
			font-size: 11px;
			padding: 2px 5px;
			border-radius: 2px;
			font-weight: 500;
		}
		
		.price-diff.savings {
			background: #d4edda;
			color: #155724;
		}
		
		.price-diff.markup {
			background: #f8d7da;
			color: #721c24;
		}
		
		.b2bsk-result-area {
			margin-top: 10px;
			display: none;
		}
		
		.b2bsk-result-area.show {
			display: block;
		}
		</style>
		
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			$('#create-pricing-rule-from-order').on('click', function() {
				var $button = $(this);
				var $spinner = $button.siblings('.spinner');
				var $result = $('#pricing-rule-result');
				var orderId = $button.data('order-id');
				var defaultName = $button.data('default-name');
				
				// Use browser prompt for rule name
				var ruleName = prompt('<?php echo esc_js( __( 'Enter a name for this pricing rule:', 'b2b-sales-kit' ) ); ?>', defaultName);
				
				if (ruleName === null) {
					return; // User cancelled
				}
				
				if (ruleName.trim() === '') {
					ruleName = defaultName; // Use default if empty
				}
				
				$button.prop('disabled', true);
				$spinner.addClass('is-active');
				$result.removeClass('show').empty();
				
				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'b2bsk_create_pricing_rule_from_order',
						nonce: '<?php echo wp_create_nonce( 'b2bsk_order_pricing_rule' ); ?>',
						order_id: orderId,
						rule_name: ruleName
					},
					success: function(response) {
						if (response.success) {
							$result.html('<div class="notice notice-success inline"><p>' + response.data.message + '</p></div>').addClass('show');
							if (response.data.edit_url) {
								$result.append('<p><a href="' + response.data.edit_url + '" target="_blank" class="button button-secondary"><?php esc_html_e( 'View/Edit Rule', 'b2b-sales-kit' ); ?></a></p>');
							}
						} else {
							$result.html('<div class="notice notice-error inline"><p>' + response.data + '</p></div>').addClass('show');
						}
					},
					error: function() {
						$result.html('<div class="notice notice-error inline"><p><?php esc_html_e( 'An error occurred. Please try again.', 'b2b-sales-kit' ); ?></p></div>').addClass('show');
					},
					complete: function() {
						$button.prop('disabled', false);
						$spinner.removeClass('is-active');
					}
				});
			});
		});
		</script>
		<?php
	}

	/**
	 * Extract custom pricing data from an order.
	 *
	 * @param WC_Order $order Order object.
	 * @return array Custom pricing data.
	 */
	private function extract_custom_pricing_from_order( $order ) {
		$custom_pricing = array();
		
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( ! $product ) {
				continue;
			}
			
			$regular_price = $product->get_price();
			$order_price = $item->get_subtotal() / max( 1, $item->get_quantity() );
			
			// Check if there's a significant price difference (more than 1 cent)
			if ( abs( $regular_price - $order_price ) > 0.01 ) {
				$custom_pricing[ $product->get_id() ] = array(
					'name'         => $product->get_name(),
					'custom_price' => $order_price,
					'regular_price' => $regular_price,
					'savings'      => max( 0, $regular_price - $order_price ),
				);
			}
		}
		
		return $custom_pricing;
	}

	/**
	 * AJAX handler for creating pricing rule from order.
	 */
	public function ajax_create_pricing_rule_from_order() {
		check_ajax_referer( 'b2bsk_order_pricing_rule', 'nonce' );
		
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}
		
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$rule_name = isset( $_POST['rule_name'] ) ? sanitize_text_field( $_POST['rule_name'] ) : '';
		
		if ( ! $order_id ) {
			wp_send_json_error( __( 'Invalid order ID.', 'b2b-sales-kit' ) );
		}
		
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( __( 'Order not found.', 'b2b-sales-kit' ) );
		}
		
		$customer_id = $order->get_customer_id();
		if ( ! $customer_id ) {
			wp_send_json_error( __( 'Order must have a registered customer.', 'b2b-sales-kit' ) );
		}
		
		// Extract custom pricing data
		$custom_pricing_data = $this->extract_custom_pricing_from_order( $order );
		
		if ( empty( $custom_pricing_data ) ) {
			wp_send_json_error( __( 'No custom pricing found in this order.', 'b2b-sales-kit' ) );
		}
		
		// Convert to format expected by helper function
		$pricing_data = array();
		foreach ( $custom_pricing_data as $product_id => $price_data ) {
			$pricing_data[ $product_id ] = $price_data['custom_price'];
		}
		
		// Generate rule name if not provided
		if ( empty( $rule_name ) ) {
			$rule_name = sprintf( 
				__( 'Order #%s Pricing', 'b2b-sales-kit' ),
				$order->get_order_number()
			);
		}
		
		// Use helper function to create the pricing rule
		if ( ! class_exists( '\B2BSalesKit\Core\B2BSK_Helper' ) ) {
			wp_send_json_error( __( 'B2B Sales Kit helper functions not available.', 'b2b-sales-kit' ) );
		}
		
		$rule_id = \B2BSalesKit\Core\B2BSK_Helper::create_user_pricing_rule_from_data(
			$customer_id,
			$pricing_data,
			$rule_name,
			array(
				'priority' => 80,
				'created_via' => 'order_conversion',
				'created_by' => get_current_user_id(),
				'source_order_id' => $order_id,
			)
		);
		
		if ( is_wp_error( $rule_id ) ) {
			wp_send_json_error( $rule_id->get_error_message() );
		}
		
		// Prepare success response
		$response_data = array(
			'message' => __( 'Pricing rule created successfully!', 'b2b-sales-kit' ),
		);
		
		// Add edit URL if single rule was created
		if ( is_numeric( $rule_id ) ) {
			$response_data['rule_id'] = $rule_id;
			$response_data['edit_url'] = admin_url( 'post.php?post=' . $rule_id . '&action=edit' );
		} elseif ( is_array( $rule_id ) && ! empty( $rule_id ) ) {
			// Multiple rules created
			$response_data['rule_ids'] = $rule_id;
			$response_data['message'] = sprintf( 
				__( '%d pricing rules created successfully!', 'b2b-sales-kit' ),
				count( $rule_id )
			);
		}
		
		wp_send_json_success( $response_data );
	}
}
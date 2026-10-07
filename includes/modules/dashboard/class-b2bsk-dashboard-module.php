<?php
/**
 * Dashboard Module
 *
 * Handles B2B-specific dashboard and reporting functionality.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Dashboard
 */

namespace B2BSalesKit\Modules\Dashboard;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Dashboard Module class.
 */
class B2BSK_Dashboard_Module implements B2BSK_Module_Interface {

	/**
	 * Initialize the module.
	 */
	public function init() {
		if ( is_admin() ) {
			$this->init_admin();
		}
	}

	/**
	 * Initialize admin functionality.
	 */
	private function init_admin() {
		// Hook into admin menu to replace the dashboard placeholder.
		add_action( 'admin_menu', array( $this, 'replace_dashboard_menu' ), 20 );
		
		// Add reports submenu.
		add_action( 'admin_menu', array( $this, 'add_reports_menu' ), 21 );
		
		// Register AJAX handlers.
		add_action( 'wp_ajax_b2b_sales_kit_refresh_dashboard', array( $this, 'refresh_dashboard_data' ) );
		add_action( 'wp_ajax_b2b_sales_kit_export_report', array( $this, 'export_report' ) );
		
		// Enqueue scripts.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Replace the placeholder dashboard menu with actual functionality.
	 */
	public function replace_dashboard_menu() {
		// The admin class will delegate to us, so we don't need to replace the menu.
		// We just need to ensure we don't add duplicate menu items.
		
		// Also hook into the WordPress dashboard setup to add widgets.
		add_action('wp_dashboard_setup', array($this, 'register_dashboard_widgets'));
	}

	/**
	 * Register dashboard widgets for the main WordPress dashboard.
	 */
	public function register_dashboard_widgets() {
		// Restrict dashboard analytics widgets to WooCommerce managers/admins.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		
		// Register each part of our dashboard as a separate widget
		wp_add_dashboard_widget(
			'b2bsk_summary_widget',
			__('B2B Sales Kit: B2B Sales Summary', 'b2b-sales-kit'),
			array($this, 'render_summary_widget')
		);
		wp_add_dashboard_widget(
			'b2bsk_sales_chart_widget',
			__('B2B Sales Kit: Sales Over Time', 'b2b-sales-kit'),
			array($this, 'render_sales_chart_widget')
		);
		wp_add_dashboard_widget(
			'b2bsk_pending_users_widget',
			__('B2B Sales Kit: Pending User Approvals', 'b2b-sales-kit'),
			array($this, 'render_pending_users_widget')
		);
		
		// Add new widget
		wp_add_dashboard_widget(
			'b2bsk_top_groups_widget',
			__('B2B Sales Kit: Top Performing B2B Groups', 'b2b-sales-kit'),
			array($this, 'render_top_groups_widget')
		);
		
		// Recent Quote Requests widget
		wp_add_dashboard_widget(
			'b2bsk_recent_quotes_widget',
			__('B2B Sales Kit: Recent Quote Requests', 'b2b-sales-kit'),
			array($this, 'render_recent_quotes_widget')
		);
	}

	/**
	 * Add reports submenu.
	 */
	public function add_reports_menu() {
		add_submenu_page(
			'b2b-sales-kit',
			__( 'Reports', 'b2b-sales-kit' ),
			__( 'Reports', 'b2b-sales-kit' ),
			'manage_woocommerce',
			'b2bsk-reports',
			array( $this, 'render_reports_page' ),
			3
		);
	}

	/**
	 * Enqueue scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		// Enqueue for our specific pages AND the main dashboard
		$allowed_pages = array( 'toplevel_page_b2b-sales-kit', 'b2b-sales-kit_page_b2bsk-reports', 'dashboard' );
		if ( ! in_array( $hook, $allowed_pages, true ) && 'index.php' !== $hook ) {
			return;
		}

		// Chart.js for dashboard charts.
		wp_enqueue_script(
			'chartjs',
			B2B_SALES_KIT_URL . 'assets/lib/chartjs/chart.min.js',
			array(),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_enqueue_script(
			'b2bsk-dashboard',
			B2B_SALES_KIT_URL . 'assets/js/dashboard.js',
			array( 'jquery', 'chartjs' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		// Get date range if we're on the dashboard page
		$date_from = date('Y-m-d', strtotime('-29 days'));
		$date_to = date('Y-m-d');
		if ( 'toplevel_page_b2bsk' === $hook ) {
			$date_from = $this->get_filter_value('date_from', $date_from);
			$date_to = $this->get_filter_value('date_to', $date_to);
		}

		wp_localize_script(
			'b2bsk-dashboard',
			'b2bsk_dashboard',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_dashboard' ),
				'strings'  => array(
					'refreshing' => __( 'Refreshing data...', 'b2b-sales-kit' ),
					'exporting'  => __( 'Exporting report...', 'b2b-sales-kit' ),
					'error'      => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
				),
				'data'     => $this->get_dashboard_data($date_from, $date_to),
			)
		);
	}

	/**
	 * Render the enhanced dashboard page with new widget-based layout.
	 */
	public function render_dashboard_page() {
		// Get current filter values, with defaults for the last 30 days
		$date_from = $this->get_filter_value('date_from', date('Y-m-d', strtotime('-29 days')));
		$date_to   = $this->get_filter_value('date_to', date('Y-m-d'));
		
		// Get all dashboard data
		$data = $this->get_dashboard_data($date_from, $date_to);
		?>
		<div class="wrap b2bsk-admin-dashboard">
			<div class="dashboard-header">
				<h1><?php esc_html_e( 'B2B Sales Kit Dashboard', 'b2b-sales-kit' ); ?></h1>
				<div class="dashboard-actions">
					<?php $this->render_create_new_dropdown(); ?>
					<button type="button" id="refresh-dashboard" class="button">
						<span class="dashicons dashicons-update"></span> 
						<?php esc_html_e( 'Refresh Data', 'b2b-sales-kit' ); ?>
					</button>
				</div>
			</div>

			<!-- Date Range Filter -->
			<form method="get" class="b2bsk-dashboard-filters">
				<input type="hidden" name="page" value="b2b-sales-kit">
				<div class="filter-group">
					<label for="date_from"><?php esc_html_e( 'From:', 'b2b-sales-kit' ); ?></label>
					<input type="date" id="date_from" name="date_from" value="<?php echo esc_attr($date_from); ?>">
				</div>
				<div class="filter-group">
					<label for="date_to"><?php esc_html_e( 'To:', 'b2b-sales-kit' ); ?></label>
					<input type="date" id="date_to" name="date_to" value="<?php echo esc_attr($date_to); ?>">
				</div>
				<div class="filter-group">
					<input type="submit" class="button button-secondary" value="<?php esc_attr_e( 'Filter', 'b2b-sales-kit' ); ?>">
				</div>
			</form>

			<!-- Enhanced KPI Widgets Grid -->
			<div class="b2bsk-dashboard-grid">
				<!-- Sales KPI -->
				<div class="b2bsk-widget kpi-widget">
					<h3><?php esc_html_e( 'B2B Sales (Period)', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<div class="kpi-value"><?php echo wp_kses_post( wc_price( $data['sales']['period']['current'] ) ); ?></div>
						<div class="kpi-orders"><?php echo esc_html( sprintf( _n( '%d order', '%d orders', $data['orders']['period']['current'], 'b2b-sales-kit' ), $data['orders']['period']['current'] ) ); ?></div>
						<div class="kpi-change <?php echo esc_attr( $data['sales']['period']['change']['direction'] ); ?>">
							<span class="dashicons dashicons-arrow-<?php echo esc_attr( $data['sales']['period']['change']['direction'] === 'up' ? 'up' : ( $data['sales']['period']['change']['direction'] === 'down' ? 'down' : 'right' ) ); ?>-alt"></span>
							<?php echo esc_html( $data['sales']['period']['change']['label'] ); ?> vs previous period
						</div>
					</div>
				</div>

				<!-- B2B AOV KPI -->
				<div class="b2bsk-widget kpi-widget">
					<h3><?php esc_html_e( 'B2B Average Order Value', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<div class="kpi-value"><?php echo wp_kses_post( wc_price( $data['kpi_metrics']['b2b_aov']['current'] ) ); ?></div>
						<div class="kpi-description"><?php esc_html_e('per order', 'b2b-sales-kit'); ?></div>
						<div class="kpi-change <?php echo esc_attr( $data['kpi_metrics']['b2b_aov']['change']['direction'] ); ?>">
							<span class="dashicons dashicons-arrow-<?php echo esc_attr( $data['kpi_metrics']['b2b_aov']['change']['direction'] === 'up' ? 'up' : ( $data['kpi_metrics']['b2b_aov']['change']['direction'] === 'down' ? 'down' : 'right' ) ); ?>-alt"></span>
							<?php echo esc_html( $data['kpi_metrics']['b2b_aov']['change']['label'] ); ?> vs previous period
						</div>
					</div>
				</div>

				<!-- New B2B Customers KPI -->
				<div class="b2bsk-widget kpi-widget">
					<h3><?php esc_html_e( 'New B2B Customers', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<div class="kpi-value"><?php echo esc_html( $data['kpi_metrics']['new_b2b_customers']['current'] ); ?></div>
						<div class="kpi-description"><?php esc_html_e('registrations', 'b2b-sales-kit'); ?></div>
						<div class="kpi-change <?php echo esc_attr( $data['kpi_metrics']['new_b2b_customers']['change']['direction'] ); ?>">
							<span class="dashicons dashicons-arrow-<?php echo esc_attr( $data['kpi_metrics']['new_b2b_customers']['change']['direction'] === 'up' ? 'up' : ( $data['kpi_metrics']['new_b2b_customers']['change']['direction'] === 'down' ? 'down' : 'right' ) ); ?>-alt"></span>
							<?php echo esc_html( $data['kpi_metrics']['new_b2b_customers']['change']['label'] ); ?> vs previous period
						</div>
					</div>
				</div>

				<!-- Active B2B Customers KPI -->
				<div class="b2bsk-widget kpi-widget">
					<h3><?php esc_html_e( 'Active B2B Customers', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<div class="kpi-value"><?php echo esc_html( $data['kpi_metrics']['active_b2b_customers']['current'] ); ?></div>
						<div class="kpi-description"><?php esc_html_e('placed orders', 'b2b-sales-kit'); ?></div>
						<div class="kpi-change <?php echo esc_attr( $data['kpi_metrics']['active_b2b_customers']['change']['direction'] ); ?>">
							<span class="dashicons dashicons-arrow-<?php echo esc_attr( $data['kpi_metrics']['active_b2b_customers']['change']['direction'] === 'up' ? 'up' : ( $data['kpi_metrics']['active_b2b_customers']['change']['direction'] === 'down' ? 'down' : 'right' ) ); ?>-alt"></span>
							<?php echo esc_html( $data['kpi_metrics']['active_b2b_customers']['change']['label'] ); ?> vs previous period
						</div>
					</div>
				</div>

				<!-- Module Status Widget -->
				<?php $this->render_module_status_widget(); ?>

				<!-- Action Required Widget -->
				<div class="b2bsk-widget action-items">
					<h3><?php esc_html_e('Action Required', 'b2b-sales-kit'); ?></h3>
					<div class="widget-content">
						<?php if ( array_sum( array_column( $data['actionable_items'], 'count' ) ) > 0 ) : ?>
							<ul class="action-items-list">
								<?php foreach ( $data['actionable_items'] as $item ) : ?>
									<?php if ( $item['count'] > 0 ) : ?>
									<li class="action-item">
										<a href="<?php echo esc_url($item['url']); ?>" class="action-link">
											<span class="action-count"><?php echo esc_html($item['count']); ?></span>
											<span class="action-label"><?php echo esc_html($item['label']); ?></span>
											<span class="dashicons dashicons-arrow-right-alt2"></span>
										</a>
									</li>
									<?php endif; ?>
								<?php endforeach; ?>
							</ul>
						<?php else : ?>
							<p class="no-actions"><?php esc_html_e('No pending actions required.', 'b2b-sales-kit'); ?></p>
						<?php endif; ?>
					</div>
				</div>

				<!-- Recent B2B Activity Widget -->
				<div class="b2bsk-widget recent-activity">
					<h3><?php esc_html_e('Recent B2B Activity', 'b2b-sales-kit'); ?></h3>
					<div class="widget-content">
						<?php if ( !empty( $data['recent_activity'] ) ) : ?>
							<ul class="activity-feed">
								<?php foreach ( array_slice($data['recent_activity'], 0, 8) as $activity ) : ?>
								<li class="activity-item activity-<?php echo esc_attr($activity['type']); ?>">
									<div class="activity-icon">
										<?php
										$icon = 'admin-post';
										switch($activity['type']) {
											case 'order': $icon = 'cart'; break;
											case 'user_registration': $icon = 'admin-users'; break;
											case 'quote_request': $icon = 'format-chat'; break;
										}
										?>
										<span class="dashicons dashicons-<?php echo esc_attr($icon); ?>"></span>
									</div>
									<div class="activity-content">
										<a href="<?php echo esc_url($activity['url']); ?>" class="activity-title"><?php echo esc_html($activity['title']); ?></a>
										<p class="activity-description"><?php echo esc_html($activity['description']); ?></p>
										<span class="activity-date"><?php echo esc_html(human_time_diff(strtotime($activity['date']))); ?> ago</span>
									</div>
								</li>
								<?php endforeach; ?>
							</ul>
						<?php else : ?>
							<p class="no-activity"><?php esc_html_e('No recent B2B activity.', 'b2b-sales-kit'); ?></p>
						<?php endif; ?>
					</div>
				</div>
				
				<?php 
				// Recent Quote Requests Widget - conditional on quotes module
				$module_manager = b2bsk()->get_core()->get_module_manager();
				if ( $module_manager->is_module_active('quotes') ) :
					$recent_quotes_data = $this->get_recent_quotes_data();
					if ( !empty( $recent_quotes_data ) ) : 
				?>
				<div class="b2bsk-widget recent-quotes">
					<h3><?php esc_html_e('Recent Quote Requests', 'b2b-sales-kit'); ?></h3>
					<div class="widget-content">
						<div class="quotes-table-wrapper">
							<table class="widefat striped">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Quote #', 'b2b-sales-kit' ); ?></th>
										<th><?php esc_html_e( 'Customer', 'b2b-sales-kit' ); ?></th>
										<th><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></th>
										<th><?php esc_html_e( 'Date', 'b2b-sales-kit' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( array_slice($recent_quotes_data, 0, 5) as $quote ) : ?>
									<tr>
										<td>
											<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $quote['id'] . '&action=edit' ) ); ?>" class="quote-link">
												<?php echo esc_html( $quote['quote_number'] ); ?>
											</a>
										</td>
										<td class="customer-name"><?php echo esc_html( $quote['customer_name'] ); ?></td>
										<td>
											<span class="quote-status quote-status-<?php echo esc_attr( $quote['status'] ); ?>">
												<?php echo esc_html( $quote['status_label'] ); ?>
											</span>
										</td>
										<td class="quote-date"><?php echo esc_html( $quote['date'] ); ?></td>
									</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<div class="widget-actions">
							<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=b2bsk_quote_req' ) ); ?>" class="button button-secondary">
								<?php esc_html_e( 'View All Quotes', 'b2b-sales-kit' ); ?>
							</a>
						</div>
					</div>
				</div>
				<?php 
					endif; // end if !empty($recent_quotes_data)
					if ( empty( $recent_quotes_data ) ) : 
				?>
				<div class="b2bsk-widget recent-quotes">
					<h3><?php esc_html_e('Recent Quote Requests', 'b2b-sales-kit'); ?></h3>
					<div class="widget-content">
						<p class="no-quotes"><?php esc_html_e('No recent quote requests found.', 'b2b-sales-kit'); ?></p>
						<div class="widget-actions">
							<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=b2bsk_quote_req' ) ); ?>" class="button button-secondary">
								<?php esc_html_e( 'View All Quotes', 'b2b-sales-kit' ); ?>
							</a>
						</div>
					</div>
				</div>
				<?php 
					endif; // end if empty($recent_quotes_data)
				endif; // end if module active
				?>
			</div>

			<!-- Charts Section -->
			<!-- <div class="b2bsk-dashboard-charts">
				<div class="b2bsk-chart-container">
					<h3><?php esc_html_e( 'B2B Sales Over Time', 'b2b-sales-kit' ); ?></h3>
					<canvas id="sales-chart" width="400" height="200"></canvas>
				</div>

				<div class="b2bsk-chart-container">
					<h3><?php esc_html_e( 'B2B vs B2C Sales Comparison', 'b2b-sales-kit' ); ?></h3>
					<canvas id="comparison-chart" width="400" height="200"></canvas>
				</div>
			</div> -->

			<!-- Top Performing B2B Groups -->
			<?php if ( !empty( $data['top_groups'] ) ) : ?>
			<div class="b2bsk-widget-full">
				<h3><?php esc_html_e( 'Top Performing B2B Groups', 'b2b-sales-kit' ); ?></h3>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Group', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Orders', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Total Sales', 'b2b-sales-kit' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_slice($data['top_groups'], 0, 5) as $group ) : ?>
						<tr>
							<td>
								<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $group['group_id'] . '&action=edit' ) ); ?>">
									<?php echo esc_html( $group['group_name'] ); ?>
								</a>
							</td>
							<td><?php echo esc_html( $group['order_count'] ); ?></td>
							<td><?php echo wp_kses_post( wc_price( $group['total_sales'] ) ); ?></td>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render the reports page.
	 */
	public function render_reports_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'B2B Sales Kit Reports', 'b2b-sales-kit' ); ?></h1>

			<form method="get" class="b2bsk-reports-filters">
				<input type="hidden" name="page" value="b2bsk-reports">
				
				<div class="b2bsk-filter-row">
					<div class="b2bsk-filter-group">
						<label for="date_from"><?php esc_html_e( 'Date From:', 'b2b-sales-kit' ); ?></label>
						<input type="date" id="date_from" name="date_from" value="<?php echo esc_attr( $this->get_filter_value( 'date_from', date( 'Y-m-01' ) ) ); ?>">
					</div>

					<div class="b2bsk-filter-group">
						<label for="date_to"><?php esc_html_e( 'Date To:', 'b2b-sales-kit' ); ?></label>
						<input type="date" id="date_to" name="date_to" value="<?php echo esc_attr( $this->get_filter_value( 'date_to', date( 'Y-m-d' ) ) ); ?>">
					</div>

					<div class="b2bsk-filter-group">
						<label for="group_id"><?php esc_html_e( 'B2B Group:', 'b2b-sales-kit' ); ?></label>
						<select id="group_id" name="group_id">
							<option value=""><?php esc_html_e( 'All Groups', 'b2b-sales-kit' ); ?></option>
							<?php
							$groups = get_posts( array(
								'post_type'      => 'b2bsk_group',
								'posts_per_page' => -1,
								'post_status'    => 'publish',
							) );
							foreach ( $groups as $group ) {
								echo '<option value="' . esc_attr( $group->ID ) . '"' . selected( $this->get_filter_value( 'group_id' ), $group->ID, false ) . '>' . esc_html( $group->post_title ) . '</option>';
							}
							?>
						</select>
					</div>

					<div class="b2bsk-filter-group">
						<label for="report_type"><?php esc_html_e( 'Report Type:', 'b2b-sales-kit' ); ?></label>
						<select id="report_type" name="report_type">
							<option value="sales"<?php selected( $this->get_filter_value( 'report_type', 'sales' ), 'sales' ); ?>><?php esc_html_e( 'Sales Report', 'b2b-sales-kit' ); ?></option>
							<option value="customers"<?php selected( $this->get_filter_value( 'report_type' ), 'customers' ); ?>><?php esc_html_e( 'Top Customers', 'b2b-sales-kit' ); ?></option>
							<option value="products"<?php selected( $this->get_filter_value( 'report_type' ), 'products' ); ?>><?php esc_html_e( 'Top Products', 'b2b-sales-kit' ); ?></option>
						</select>
					</div>

					<div class="b2bsk-filter-group">
						<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Generate Report', 'b2b-sales-kit' ); ?>">
						<button type="button" id="export-report" class="button"><?php esc_html_e( 'Export CSV', 'b2b-sales-kit' ); ?></button>
					</div>
				</div>
			</form>

			<div class="b2bsk-report-results">
				<?php $this->render_report_results(); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Widget callback for the summary boxes.
	 */
	public function render_summary_widget() {
		try {
			$data = $this->get_dashboard_data(); // This would now use default date ranges
			
			// Check if we have valid data
			if (!$data || !isset($data['sales']) || !isset($data['orders'])) {
				echo '<p>' . esc_html__( 'Unable to load dashboard data.', 'b2b-sales-kit' ) . '</p>';
				return;
			}
			
			$sales_value = isset($data['sales']['month']['current']) ? $data['sales']['month']['current'] : 0;
			$orders_count = isset($data['orders']['month']['current']) ? $data['orders']['month']['current'] : 0;
			$pending_users = isset($data['pending_users']) ? $data['pending_users'] : 0;
			?>
			<div class="b2bsk-dashboard-summary">
				<div class="b2bsk-summary-box">
					<h3><?php esc_html_e( 'Last 30 Days', 'b2b-sales-kit' ); ?></h3>
					<div class="b2bsk-summary-value"><?php echo wp_kses_post( wc_price( $sales_value ) ); ?></div>
					<div class="b2bsk-summary-count"><?php echo esc_html( sprintf( _n( '%d order', '%d orders', $orders_count, 'b2b-sales-kit' ), $orders_count ) ); ?></div>
					<?php if (isset($data['sales']['month']['change'])): ?>
					<div class="b2bsk-summary-change <?php echo esc_attr( $data['sales']['month']['change']['direction'] ); ?>">
						<span class="dashicons dashicons-arrow-<?php echo esc_attr( $data['sales']['month']['change']['direction'] === 'up' ? 'up' : ( $data['sales']['month']['change']['direction'] === 'down' ? 'down' : 'right' ) ); ?>-alt"></span>
						<?php echo esc_html( $data['sales']['month']['change']['label'] ); ?> vs previous period
					</div>
					<?php endif; ?>
				</div>
			</div>
			<div class="b2bsk-summary-box clickable" onclick="window.location.href='<?php echo esc_url( admin_url( 'users.php?role=b2b_customer&meta_key=_b2bsk_account_approved&meta_value=pending' ) ); ?>'">
				<h3><?php esc_html_e( 'Pending Approvals', 'b2b-sales-kit' ); ?></h3>
				<div class="b2bsk-summary-value"><?php echo esc_html( $pending_users ); ?></div>
				<div class="b2bsk-summary-count"><?php esc_html_e( 'users awaiting approval', 'b2b-sales-kit' ); ?></div>
				<div class="b2bsk-summary-action">
					<span class="dashicons dashicons-external"></span>
					<?php esc_html_e( 'Click to manage', 'b2b-sales-kit' ); ?>
				</div>
			</div>
			<?php
		} catch (Exception $e) {
			echo '<p>' . esc_html__( 'Error loading dashboard data.', 'b2b-sales-kit' ) . '</p>';
		}
	}

	/**
	 * Widget callback for the sales chart.
	 */
	public function render_sales_chart_widget() {
		try {
			$data = $this->get_dashboard_data();
			
			if (!$data || !isset($data['sales_chart'])) {
				echo '<p>' . esc_html__( 'Unable to load sales chart data.', 'b2b-sales-kit' ) . '</p>';
				return;
			}
			?>
			<div class="b2bsk-chart-container">
				<canvas id="sales-chart-widget" height="200"></canvas>
			</div>
			<script>
			jQuery(document).ready(function($) {
				if (typeof Chart !== 'undefined') {
					var ctx = document.getElementById('sales-chart-widget');
					if (ctx) {
						var chartData = <?php echo json_encode($data['sales_chart']); ?>;
						var salesChart = new Chart(ctx, {
							type: 'line',
							data: {
								labels: chartData.labels || [],
								datasets: [{
									label: 'B2B Sales',
									data: chartData.values || [],
									borderColor: '#007cba',
									backgroundColor: 'rgba(0, 124, 186, 0.1)',
									tension: 0.4
								}]
							},
							options: {
								responsive: true,
								maintainAspectRatio: false,
								scales: {
									y: {
										beginAtZero: true
									}
								}
							}
						});
					}
				}
			});
			</script>
			<?php
		} catch (Exception $e) {
			echo '<p>' . esc_html__( 'Error loading sales chart.', 'b2b-sales-kit' ) . '</p>';
		}
	}

	/**
	 * Widget callback for pending users table.
	 */
	public function render_pending_users_widget() {
		try {
			$data = $this->get_dashboard_data();
			
			if (!$data || !isset($data['pending_users_list'])) {
				echo '<p>' . esc_html__( 'Unable to load pending users data.', 'b2b-sales-kit' ) . '</p>';
				return;
			}
			
			$this->render_pending_users_table( $data['pending_users_list'] );
		} catch (Exception $e) {
			echo '<p>' . esc_html__( 'Error loading pending users.', 'b2b-sales-kit' ) . '</p>';
		}
	}

	/**
	 * Widget callback for Top B2B Groups.
	 */
	public function render_top_groups_widget() {
		try {
			$data = $this->get_dashboard_data(); // Assuming default date range for widgets
			
			if (!$data || !isset($data['top_groups'])) {
				echo '<p>' . esc_html__( 'Unable to load top groups data.', 'b2b-sales-kit' ) . '</p>';
				return;
			}
			
			$top_groups = $data['top_groups'];

			if ( empty( $top_groups ) ) {
				echo '<p>' . esc_html__( 'No group sales data available for the selected period.', 'b2b-sales-kit' ) . '</p>';
				return;
			}
			?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Group', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Orders', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Total Sales', 'b2b-sales-kit' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $top_groups as $group ) : ?>
					<tr>
						<td>
							<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $group['group_id'] . '&action=edit' ) ); ?>">
								<?php echo esc_html( $group['group_name'] ); ?>
							</a>
						</td>
						<td><?php echo esc_html( $group['order_count'] ); ?></td>
						<td><?php echo wp_kses_post( wc_price( $group['total_sales'] ) ); ?></td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php
		} catch (Exception $e) {
			echo '<p>' . esc_html__( 'Error loading top groups data.', 'b2b-sales-kit' ) . '</p>';
		}
	}

	/**
	 * Widget callback for Recent Quote Requests.
	 */
	public function render_recent_quotes_widget() {
		try {
			// Call quotes data directly to avoid caching issues in WordPress dashboard context
			$recent_quotes = $this->get_recent_quotes_data();
			
			if ( $recent_quotes === false || $recent_quotes === null ) {
				echo '<p>' . esc_html__( 'Unable to load recent quotes data.', 'b2b-sales-kit' ) . '</p>';
				return;
			}

			if ( empty( $recent_quotes ) ) {
				echo '<p>' . esc_html__( 'No recent quote requests found.', 'b2b-sales-kit' ) . '</p>';
				return;
			}
			?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Quote #', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Customer', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Date', 'b2b-sales-kit' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $recent_quotes as $quote ) : ?>
					<tr>
						<td>
							<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $quote['id'] . '&action=edit' ) ); ?>">
								<?php echo esc_html( $quote['quote_number'] ); ?>
							</a>
						</td>
						<td><?php echo esc_html( $quote['customer_name'] ); ?></td>
						<td>
							<span class="quote-status quote-status-<?php echo esc_attr( $quote['status'] ); ?>">
								<?php echo esc_html( $quote['status_label'] ); ?>
							</span>
						</td>
						<td><?php echo esc_html( $quote['date'] ); ?></td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<div class="dashboard-widget-actions">
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=b2bsk_quote_req' ) ); ?>" class="button button-secondary">
					<?php esc_html_e( 'View All Quotes', 'b2b-sales-kit' ); ?>
				</a>
			</div>
			<?php
		} catch (Exception $e) {
			echo '<p>' . esc_html__( 'Error loading recent quotes data.', 'b2b-sales-kit' ) . '</p>';
		}
	}

	/**
	 * Get data for the "Action Required" widget.
	 * @return array
	 */
	private function get_actionable_items_data() {
		// Pending User Approvals
		$pending_users_query = new \WP_User_Query( array(
			'meta_key'   => '_b2bsk_account_approved',
			'meta_value' => 'pending',
			'count_total' => true,
			'fields' => 'ID',
		) );
		$pending_users_count = $pending_users_query->get_total();

		// Pending Quote Requests
		$pending_quotes_query = new \WP_Query( array(
			'post_type'   => 'b2bsk_quote_req',
			'post_status' => 'quote_pending_review',
			'fields'      => 'ids',
		));
		$pending_quotes_count = $pending_quotes_query->found_posts;

		// Subaccount Orders Awaiting Approval
		$pending_orders_count = $this->get_order_count_by_statuses( array( 'wc-pending-company-approval' ) );


		return array(
			'pending_users' => array(
				'count' => $pending_users_count,
				'url'   => admin_url('users.php?meta_key=_b2bsk_account_approved&meta_value=pending'),
				'label' => _n('User Approval', 'User Approvals', $pending_users_count, 'b2b-sales-kit'),
			),
			'pending_quotes' => array(
				'count' => $pending_quotes_count,
				'url'   => admin_url('edit.php?post_type=b2bsk_quote_req&post_status=quote_pending_review'),
				'label' => _n('Quote Request', 'Quote Requests', $pending_quotes_count, 'b2b-sales-kit'),
			),
			'pending_orders' => array(
				'count' => $pending_orders_count,
				'url'   => admin_url('edit.php?post_type=shop_order&post_status=wc-pending-company-approval'),
				'label' => _n('Order for Approval', 'Orders for Approval', $pending_orders_count, 'b2b-sales-kit'),
			),
		);
	}

	/**
	 * Get data for the "Recent B2B Activity" feed.
	 * @return array
	 */
	private function get_recent_activity_data() {
		$activities = array();

		// Recent B2B Orders (last 10)
		$b2b_orders = wc_get_orders(array(
			'status' => array('wc-completed', 'wc-processing', 'wc-pending'),
			'limit' => 10,
			'orderby' => 'date',
			'order' => 'DESC',
			'meta_query' => array(
				array(
					'key' => '_b2bsk_is_b2b_order',
					'value' => 'yes',
					'compare' => '='
				)
			)
		));

		foreach ($b2b_orders as $order) {
			$user = $order->get_user_id() ? get_user_by('id', $order->get_user_id()) : null;
			$activities[] = array(
				'type' => 'order',
				'title' => sprintf(__('New B2B Order #%s', 'b2b-sales-kit'), $order->get_order_number()),
				'description' => $user ? sprintf(__('by %s', 'b2b-sales-kit'), $user->display_name) : __('by Guest', 'b2b-sales-kit'),
				'date' => $order->get_date_created()->format('Y-m-d H:i:s'),
				'timestamp' => $order->get_date_created()->getTimestamp(),
				'url' => admin_url('post.php?post=' . $order->get_id() . '&action=edit'),
				'amount' => $order->get_total(),
			);
		}

		// Recent B2B User Registrations (last 10)
		$b2b_users = get_users(array(
			'meta_key' => '_b2bsk_is_b2b',
			'meta_value' => 'yes',
			'number' => 10,
			'orderby' => 'registered',
			'order' => 'DESC'
		));

		foreach ($b2b_users as $user) {
			$group_id = get_user_meta($user->ID, '_b2bsk_customergroup', true);
			$group_name = '';
			if ($group_id) {
				$group = get_post($group_id);
				$group_name = $group ? $group->post_title : '';
			}

			$activities[] = array(
				'type' => 'user_registration',
				'title' => sprintf(__('New B2B User Registration', 'b2b-sales-kit')),
				'description' => sprintf(__('%s joined%s', 'b2b-sales-kit'), $user->display_name, $group_name ? ' (' . $group_name . ')' : ''),
				'date' => $user->user_registered,
				'timestamp' => strtotime($user->user_registered),
				'url' => admin_url('user-edit.php?user_id=' . $user->ID),
			);
		}

		// Recent Quote Requests (last 5)
		$quote_requests = get_posts(array(
			'post_type'      => 'b2bsk_quote_req',
			'posts_per_page' => 5,
			'post_status'    => 'any',
			'orderby'        => 'date',
			'order'          => 'DESC',
		));

		foreach ($quote_requests as $quote) {
			$user_id = get_post_meta($quote->ID, '_b2bsk_quote_user_id', true);
			$user = $user_id ? get_user_by('id', $user_id) : null;

			$activities[] = array(
				'type' => 'quote_request',
				'title' => sprintf(__('Quote Request: %s', 'b2b-sales-kit'), $quote->post_title),
				'description' => $user ? sprintf(__('by %s', 'b2b-sales-kit'), $user->display_name) : __('by Guest', 'b2b-sales-kit'),
				'date' => $quote->post_date,
				'timestamp' => strtotime($quote->post_date),
				'url' => admin_url('post.php?post=' . $quote->ID . '&action=edit'),
			);
		}

		// Sort all activities by timestamp (most recent first)
		usort($activities, function($a, $b) {
			return $b['timestamp'] - $a['timestamp'];
		});

		// Return only the most recent 10 activities
		return array_slice($activities, 0, 10);
	}

	/**
	 * Get enhanced KPI metrics including B2B AOV and customer metrics.
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return array
	 */
	private function get_enhanced_kpi_metrics($date_from, $date_to) {
		// Calculate B2B Average Order Value (AOV) for the period
		$b2b_sales = $this->get_b2b_sales_for_date_range($date_from, $date_to);
		$b2b_orders_count = $this->get_b2b_orders_count_for_date_range($date_from, $date_to);
		$b2b_aov = $b2b_orders_count > 0 ? $b2b_sales / $b2b_orders_count : 0;

		// Calculate previous period AOV for comparison
		$date_diff = (new \DateTime($date_to))->diff(new \DateTime($date_from))->days + 1;
		$prev_date_to = date('Y-m-d', strtotime($date_from . ' -1 day'));
		$prev_date_from = date('Y-m-d', strtotime($prev_date_to . ' -' . ($date_diff - 1) . ' days'));
		
		$prev_b2b_sales = $this->get_b2b_sales_for_date_range($prev_date_from, $prev_date_to);
		$prev_b2b_orders_count = $this->get_b2b_orders_count_for_date_range($prev_date_from, $prev_date_to);
		$prev_b2b_aov = $prev_b2b_orders_count > 0 ? $prev_b2b_sales / $prev_b2b_orders_count : 0;

		// New B2B Customers in this period
		$new_b2b_customers = get_users(array(
			'meta_query' => array(
				array(
					'key' => '_b2bsk_is_b2b',
					'value' => 'yes',
					'compare' => '='
				)
			),
			'date_query' => array(
				array(
					'after' => $date_from,
					'before' => $date_to,
					'inclusive' => true
				)
			),
			'count_total' => true,
			'fields' => 'ID'
		));
		$new_b2b_customers_count = is_array($new_b2b_customers) ? count($new_b2b_customers) : 0;

		// Previous period new customers for comparison
		$prev_new_b2b_customers = get_users(array(
			'meta_query' => array(
				array(
					'key' => '_b2bsk_is_b2b',
					'value' => 'yes',
					'compare' => '='
				)
			),
			'date_query' => array(
				array(
					'after' => $prev_date_from,
					'before' => $prev_date_to,
					'inclusive' => true
				)
			),
			'count_total' => true,
			'fields' => 'ID'
		));
		$prev_new_b2b_customers_count = is_array($prev_new_b2b_customers) ? count($prev_new_b2b_customers) : 0;

		// Total Active B2B Customers (users who have placed orders)
		$active_b2b_customers = $this->get_active_b2b_customers_count($date_from, $date_to);
		$prev_active_b2b_customers = $this->get_active_b2b_customers_count($prev_date_from, $prev_date_to);

		return array(
			'b2b_aov' => array(
				'current' => $b2b_aov,
				'previous' => $prev_b2b_aov,
				'change' => $this->calculate_percentage_change($prev_b2b_aov, $b2b_aov),
			),
			'new_b2b_customers' => array(
				'current' => $new_b2b_customers_count,
				'previous' => $prev_new_b2b_customers_count,
				'change' => $this->calculate_percentage_change($prev_new_b2b_customers_count, $new_b2b_customers_count),
			),
			'active_b2b_customers' => array(
				'current' => $active_b2b_customers,
				'previous' => $prev_active_b2b_customers,
				'change' => $this->calculate_percentage_change($prev_active_b2b_customers, $active_b2b_customers),
			),
		);
	}

	/**
	 * Get count of B2B customers who placed orders in the given period.
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return int
	 */
	private function get_active_b2b_customers_count($date_from, $date_to) {
		return $this->get_distinct_b2b_customer_count( $date_from, $date_to );
	}

	/**
	 * Get dashboard data with caching.
	 *
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return array Dashboard data.
	 */
	public function get_dashboard_data($date_from = null, $date_to = null) {
		if (is_null($date_from)) $date_from = date('Y-m-d', strtotime('-29 days'));
		if (is_null($date_to)) $date_to = date('Y-m-d');

		// Make the cache key dynamic based on the date range
		$cache_key = 'b2bsk_dashboard_data_' . md5($date_from . $date_to);
		$data = get_transient( $cache_key );

		if ( false === $data ) {
			$data = array(
				'sales'              => $this->get_sales_data($date_from, $date_to),
				'orders'             => $this->get_orders_data($date_from, $date_to),
				'pending_users'      => $this->get_pending_users_count(),
				'pending_users_list' => $this->get_pending_users_list(),
				'sales_chart'        => $this->get_sales_chart_data($date_from, $date_to),
				'comparison_chart'   => $this->get_comparison_chart_data($date_from, $date_to),
				'top_groups'         => $this->get_top_groups_data($date_from, $date_to),
				'actionable_items'   => $this->get_actionable_items_data(),
				'recent_activity'    => $this->get_recent_activity_data(),
				'kpi_metrics'        => $this->get_enhanced_kpi_metrics($date_from, $date_to),
				'recent_quotes'      => $this->get_recent_quotes_data(),
			);

			// Cache for 1 hour.
			set_transient( $cache_key, $data, HOUR_IN_SECONDS );
		}

		return $data;
	}

	/**
	 * Get B2B sales data for different periods with comparison.
	 *
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return array Sales data with percentage changes.
	 */
	private function get_sales_data($date_from, $date_to) {
		// Calculate previous period for comparison
		$date_diff = (new \DateTime($date_to))->diff(new \DateTime($date_from))->days + 1;
		$prev_date_to = date('Y-m-d', strtotime($date_from . ' -1 day'));
		$prev_date_from = date('Y-m-d', strtotime($prev_date_to . ' -' . ($date_diff - 1) . ' days'));

		$current_sales = $this->get_b2b_sales_for_date_range($date_from, $date_to);
		$previous_sales = $this->get_b2b_sales_for_date_range($prev_date_from, $prev_date_to);

		// Keep the old structure for backward compatibility but use dynamic data
		$today_sales = $this->get_b2b_sales_for_period( 'today' );
		$yesterday_sales = $this->get_b2b_sales_for_date_range( date( 'Y-m-d', strtotime( '-1 day' ) ), date( 'Y-m-d', strtotime( '-1 day' ) ) );

		return array(
			'period' => array( // New structure to hold dynamic period data
				'current' => $current_sales,
				'previous' => $previous_sales,
				'change' => $this->calculate_percentage_change( $previous_sales, $current_sales ),
			),
			// Keep today's data static for quick reference
			'today' => array(
				'current' => $today_sales,
				'previous' => $yesterday_sales,
				'change' => $this->calculate_percentage_change( $yesterday_sales, $today_sales ),
			),
			// For the summary boxes, calculate based on the selected period
			'week' => array(
				'current' => $current_sales,
				'previous' => $previous_sales,
				'change' => $this->calculate_percentage_change( $previous_sales, $current_sales ),
			),
			'month' => array(
				'current' => $current_sales,
				'previous' => $previous_sales,
				'change' => $this->calculate_percentage_change( $previous_sales, $current_sales ),
			),
		);
	}

	/**
	 * Get B2B orders count for different periods with comparison.
	 *
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return array Orders data with percentage changes.
	 */
	private function get_orders_data($date_from, $date_to) {
		// Calculate previous period for comparison
		$date_diff = (new \DateTime($date_to))->diff(new \DateTime($date_from))->days + 1;
		$prev_date_to = date('Y-m-d', strtotime($date_from . ' -1 day'));
		$prev_date_from = date('Y-m-d', strtotime($prev_date_to . ' -' . ($date_diff - 1) . ' days'));

		$current_orders = $this->get_b2b_orders_count_for_date_range($date_from, $date_to);
		$previous_orders = $this->get_b2b_orders_count_for_date_range($prev_date_from, $prev_date_to);

		// Keep today's data static for quick reference
		$today_orders = $this->get_b2b_orders_count_for_period( 'today' );
		$yesterday_orders = $this->get_b2b_orders_count_for_date_range( date( 'Y-m-d', strtotime( '-1 day' ) ), date( 'Y-m-d', strtotime( '-1 day' ) ) );

		return array(
			'period' => array( // New structure to hold dynamic period data
				'current' => $current_orders,
				'previous' => $previous_orders,
				'change' => $this->calculate_percentage_change( $previous_orders, $current_orders ),
			),
			// Keep today's data static for quick reference
			'today' => array(
				'current' => $today_orders,
				'previous' => $yesterday_orders,
				'change' => $this->calculate_percentage_change( $yesterday_orders, $today_orders ),
			),
			// For the summary boxes, use dynamic data based on selected period
			'week' => array(
				'current' => $current_orders,
				'previous' => $previous_orders,
				'change' => $this->calculate_percentage_change( $previous_orders, $current_orders ),
			),
			'month' => array(
				'current' => $current_orders,
				'previous' => $previous_orders,
				'change' => $this->calculate_percentage_change( $previous_orders, $current_orders ),
			),
		);
	}

	/**
	 * Get B2B sales for a specific period.
	 *
	 * @param string $period Period string.
	 * @return float Sales total.
	 */
	private function get_b2b_sales_for_period( $period ) {
		$date_from = 'today' === $period ? date( 'Y-m-d' ) : date( 'Y-m-d', strtotime( $period ) );
		$date_to = date( 'Y-m-d' );

		return $this->get_order_total_for_date_range( $date_from, $date_to, true );
	}

	/**
	 * Get B2B orders count for a specific period.
	 *
	 * @param string $period Period string.
	 * @return int Orders count.
	 */
	private function get_b2b_orders_count_for_period( $period ) {
		$date_from = 'today' === $period ? date( 'Y-m-d' ) : date( 'Y-m-d', strtotime( $period ) );
		$date_to = date( 'Y-m-d' );

		return $this->get_order_count_for_date_range( $date_from, $date_to, true );
	}

	/**
	 * Get B2B sales for a specific date range.
	 *
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return float Sales total.
	 */
	private function get_b2b_sales_for_date_range( $date_from, $date_to ) {
		return $this->get_order_total_for_date_range( $date_from, $date_to, true );
	}

	/**
	 * Get B2B orders count for a specific date range.
	 *
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return int Orders count.
	 */
	private function get_b2b_orders_count_for_date_range( $date_from, $date_to ) {
		return $this->get_order_count_for_date_range( $date_from, $date_to, true );
	}

	/**
	 * Get order count for a date range.
	 *
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to End date (Y-m-d format).
	 * @param bool   $b2b_only Whether to include only B2B orders.
	 * @return int
	 */
	private function get_order_count_for_date_range( $date_from, $date_to, $b2b_only = false ) {
		return \B2BSalesKit\Core\B2BSK_Order_Query::count_for_date_range(
			$date_from,
			$date_to,
			$b2b_only,
			array( 'wc-completed', 'wc-processing' )
		);
	}

	/**
	 * Get order total for a date range.
	 *
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to End date (Y-m-d format).
	 * @param bool   $b2b_only Whether to include only B2B orders.
	 * @return float
	 */
	private function get_order_total_for_date_range( $date_from, $date_to, $b2b_only = false ) {
		return \B2BSalesKit\Core\B2BSK_Order_Query::sum_total_for_date_range(
			$date_from,
			$date_to,
			$b2b_only,
			array( 'wc-completed', 'wc-processing' )
		);
	}

	/**
	 * Get distinct B2B customers count for a date range.
	 *
	 * @param string $date_from Start date.
	 * @param string $date_to End date.
	 * @return int
	 */
	private function get_distinct_b2b_customer_count( $date_from, $date_to ) {
		global $wpdb;

		$statuses = array( 'wc-completed', 'wc-processing' );
		$status_placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$date_to_end = $date_to . ' 23:59:59';

		if ( \B2BSalesKit\Core\B2BSK_Order_Query::is_hpos() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			$meta_table   = $wpdb->prefix . 'wc_orders_meta';
			$query        = "
				SELECT COUNT( DISTINCT o.customer_id )
				FROM {$orders_table} o
				INNER JOIN {$meta_table} ob2b
					ON ob2b.order_id = o.id
					AND ob2b.meta_key = '_b2bsk_is_b2b_order'
					AND ob2b.meta_value = 'yes'
				WHERE o.type = 'shop_order'
					AND o.status IN ({$status_placeholders})
					AND o.date_created_gmt >= %s
					AND o.date_created_gmt <= %s
					AND o.customer_id > 0
			";
			$args = array_merge(
				$statuses,
				array(
					get_gmt_from_date( $date_from . ' 00:00:00' ),
					get_gmt_from_date( $date_to_end ),
				)
			);
			return (int) $wpdb->get_var( $wpdb->prepare( $query, ...$args ) );
		}

		$args = array_merge( $statuses, array( $date_from . ' 00:00:00', $date_to_end ) );

		$query = "
			SELECT COUNT( DISTINCT CAST( cu.meta_value AS UNSIGNED ) )
			FROM {$wpdb->posts} o
			INNER JOIN {$wpdb->postmeta} cu
				ON cu.post_id = o.ID
				AND cu.meta_key = '_customer_user'
			INNER JOIN {$wpdb->postmeta} ob2b
				ON ob2b.post_id = o.ID
				AND ob2b.meta_key = '_b2bsk_is_b2b_order'
				AND ob2b.meta_value = 'yes'
			WHERE o.post_type = 'shop_order'
				AND o.post_status IN ({$status_placeholders})
				AND o.post_date >= %s
				AND o.post_date <= %s
				AND CAST( cu.meta_value AS UNSIGNED ) > 0
		";

		return (int) $wpdb->get_var( $wpdb->prepare( $query, ...$args ) );
	}

	/**
	 * Get order count by statuses using direct SQL.
	 *
	 * @param array $statuses Order statuses.
	 * @return int
	 */
	private function get_order_count_by_statuses( array $statuses ) {
		global $wpdb;

		$statuses = array_filter( array_map( 'sanitize_text_field', $statuses ) );
		if ( empty( $statuses ) ) {
			return 0;
		}

		// Normalize and use HPOS-aware path.
		$normalized = array();
		foreach ( $statuses as $status ) {
			if ( 0 !== strpos( $status, 'wc-' ) ) {
				$status = 'wc-' . $status;
			}
			$normalized[] = $status;
		}
		$status_placeholders = implode( ',', array_fill( 0, count( $normalized ), '%s' ) );

		if ( \B2BSalesKit\Core\B2BSK_Order_Query::is_hpos() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			$query        = "SELECT COUNT( DISTINCT o.id ) FROM {$orders_table} o WHERE o.type = 'shop_order' AND o.status IN ({$status_placeholders})";
			return (int) $wpdb->get_var( $wpdb->prepare( $query, ...$normalized ) );
		}

		$query = "
			SELECT COUNT( DISTINCT o.ID )
			FROM {$wpdb->posts} o
			WHERE o.post_type = 'shop_order'
				AND o.post_status IN ({$status_placeholders})
		";

		return (int) $wpdb->get_var( $wpdb->prepare( $query, ...$normalized ) );
	}

	/**
	 * Calculate percentage change between two values.
	 *
	 * @param float $previous Previous value.
	 * @param float $current  Current value.
	 * @return array Percentage change data.
	 */
	private function calculate_percentage_change( $previous, $current ) {
		if ( $previous == 0 ) {
			if ( $current > 0 ) {
				return array(
					'percentage' => 100,
					'direction' => 'up',
					'label' => '+100%',
				);
			} else {
				return array(
					'percentage' => 0,
					'direction' => 'neutral',
					'label' => '0%',
				);
			}
		}

		$change = ( ( $current - $previous ) / $previous ) * 100;
		$direction = $change > 0 ? 'up' : ( $change < 0 ? 'down' : 'neutral' );
		$sign = $change > 0 ? '+' : '';

		return array(
			'percentage' => abs( $change ),
			'direction' => $direction,
			'label' => $sign . number_format( $change, 1 ) . '%',
		);
	}

	/**
	 * Get pending users count.
	 *
	 * @return int Pending users count.
	 */
	private function get_pending_users_count() {
		$args = array(
			'meta_query' => array(
				array(
					'key'     => '_b2bsk_account_approved',
					'value'   => 'no',
					'compare' => '=',
				),
			),
			'count_total' => true,
		);

		$user_query = new \WP_User_Query( $args );
		return $user_query->get_total();
	}

	/**
	 * Get pending users list.
	 *
	 * @return array Pending users data.
	 */
	private function get_pending_users_list() {
		$args = array(
			'meta_query' => array(
				array(
					'key'     => '_b2bsk_account_approved',
					'value'   => 'no',
					'compare' => '=',
				),
			),
			'number' => 10,
			'orderby' => 'registered',
			'order'   => 'DESC',
		);

		$users = get_users( $args );
		$pending_users = array();

		foreach ( $users as $user ) {
			$pending_users[] = array(
				'id'       => $user->ID,
				'name'     => $user->display_name,
				'email'    => $user->user_email,
				'reg_date' => $user->user_registered,
				'role'     => get_user_meta( $user->ID, '_b2bsk_registration_role', true ),
			);
		}

		return $pending_users;
	}


	/**
	 * Get sales chart data for the specified date range.
	 *
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return array Chart data.
	 */
	private function get_sales_chart_data($date_from, $date_to) {
		$data = array();
		$labels = array();
		$values = array();

		// Calculate the number of days in the range
		$start = new \DateTime($date_from);
		$end = new \DateTime($date_to);
		$interval = $start->diff($end);
		$days = $interval->days;

		// Generate data points for each day in the range
		for ($i = 0; $i <= $days; $i++) {
			$date = date('Y-m-d', strtotime($date_from . ' +' . $i . ' days'));
			$labels[] = date('M j', strtotime($date));
			$values[] = $this->get_b2b_sales_for_date($date);
		}

		return array(
			'labels' => $labels,
			'values' => $values,
		);
	}

	/**
	 * Get B2B vs B2C comparison chart data.
	 *
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return array Chart data.
	 */
	private function get_comparison_chart_data($date_from, $date_to) {
		$b2b_sales = $this->get_b2b_sales_for_date_range($date_from, $date_to);
		$total_sales = $this->get_total_sales_for_date_range($date_from, $date_to);
		$b2c_sales = $total_sales - $b2b_sales;

		return array(
			'labels' => array( __( 'B2B Sales', 'b2b-sales-kit' ), __( 'B2C Sales', 'b2b-sales-kit' ) ),
			'values' => array( $b2b_sales, $b2c_sales ),
		);
	}

	/**
	 * Get B2B sales for a specific date.
	 *
	 * @param string $date Date in Y-m-d format.
	 * @return float Sales total.
	 */
	private function get_b2b_sales_for_date( $date ) {
		return $this->get_order_total_for_date_range( $date, $date, true );
	}

	/**
	 * Get total sales for a period (B2B + B2C).
	 *
	 * @param string $period Period string.
	 * @return float Sales total.
	 */
	private function get_total_sales_for_period( $period ) {
		$date_from = date( 'Y-m-d', strtotime( $period ) );
		$date_to = date( 'Y-m-d' );

		return $this->get_order_total_for_date_range( $date_from, $date_to, false );
	}

	/**
	 * Get top performing B2B groups data.
	 *
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return array Top groups data.
	 */
	private function get_top_groups_data($date_from, $date_to) {
		global $wpdb;

		$date_to_end = $date_to . ' 23:59:59';

		if ( \B2BSalesKit\Core\B2BSK_Order_Query::is_hpos() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			$query        = $wpdb->prepare(
				"SELECT
					g.ID as group_id,
					g.post_title as group_name,
					COUNT(o.id) as order_count,
					SUM(o.total_amount) as total_sales
				FROM {$orders_table} o
				INNER JOIN {$wpdb->usermeta} um
					ON um.user_id = o.customer_id
					AND um.meta_key IN ( '_b2bsk_group_id', '_b2bsk_customergroup' )
				INNER JOIN {$wpdb->posts} g
					ON g.ID = CAST( um.meta_value AS UNSIGNED )
					AND g.post_type = 'b2bsk_group'
				WHERE o.type = 'shop_order'
					AND o.status IN ( 'wc-completed', 'wc-processing' )
					AND o.date_created_gmt >= %s
					AND o.date_created_gmt <= %s
					AND o.customer_id > 0
				GROUP BY g.ID
				ORDER BY total_sales DESC
				LIMIT 5",
				get_gmt_from_date( $date_from . ' 00:00:00' ),
				get_gmt_from_date( $date_to_end )
			);

			return $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$query = $wpdb->prepare(
			"SELECT
				g.ID as group_id,
				g.post_title as group_name,
				COUNT(o.ID) as order_count,
				SUM(om.meta_value) as total_sales
			FROM {$wpdb->posts} as o
			LEFT JOIN {$wpdb->postmeta} as om ON o.ID = om.post_id AND om.meta_key = '_order_total'
			LEFT JOIN {$wpdb->postmeta} as om_user ON o.ID = om_user.post_id AND om_user.meta_key = '_customer_user'
			LEFT JOIN {$wpdb->usermeta} as um ON om_user.meta_value = um.user_id AND um.meta_key IN ( '_b2bsk_group_id', '_b2bsk_customergroup' )
			LEFT JOIN {$wpdb->posts} as g ON um.meta_value = g.ID AND g.post_type = 'b2bsk_group'
			WHERE o.post_type = 'shop_order'
				AND o.post_status IN ('wc-completed', 'wc-processing')
				AND o.post_date >= %s
				AND o.post_date <= %s
				AND g.ID IS NOT NULL
			GROUP BY g.ID
			ORDER BY total_sales DESC
			LIMIT 5",
			$date_from . ' 00:00:00',
			$date_to_end
		);

		return $wpdb->get_results( $wpdb->prepare( $query ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Get total sales for a date range (B2B + B2C).
	 *
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return float Sales total.
	 */
	private function get_total_sales_for_date_range( $date_from, $date_to ) {
		return $this->get_order_total_for_date_range( $date_from, $date_to, false );
	}

	/**
	 * Render pending users table.
	 *
	 * @param array $users Pending users data.
	 */
	private function render_pending_users_table( $users ) {
		if ( empty( $users ) ) {
			echo '<p>' . esc_html__( 'No pending user approvals.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'User', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Email', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Registration Role', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Date', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $users as $user ) : ?>
				<tr>
					<td><?php echo esc_html( $user['name'] ); ?></td>
					<td><?php echo esc_html( $user['email'] ); ?></td>
					<td><?php echo esc_html( $user['role'] ?: __( 'N/A', 'b2b-sales-kit' ) ); ?></td>
					<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $user['reg_date'] ) ) ); ?></td>
					<td>
						<a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $user['id'] ) ); ?>" class="button button-small"><?php esc_html_e( 'Review', 'b2b-sales-kit' ); ?></a>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}


	/**
	 * Render report results based on current filters.
	 */
	private function render_report_results() {
		$report_type = $this->get_filter_value( 'report_type', 'sales' );

		switch ( $report_type ) {
			case 'customers':
				$this->render_customers_report();
				break;
			case 'products':
				$this->render_products_report();
				break;
			default:
				$this->render_sales_report();
				break;
		}
	}

	/**
	 * Render sales report.
	 */
	private function render_sales_report() {
		$date_from = $this->get_filter_value( 'date_from', date( 'Y-m-01' ) );
		$date_to = $this->get_filter_value( 'date_to', date( 'Y-m-d' ) );
		$group_id = absint( $this->get_filter_value( 'group_id' ) );
		
		echo '<h3>' . esc_html__( 'Sales Report', 'b2b-sales-kit' ) . '</h3>';
		
		// Get sales data for the period
		$sales_data = $this->get_sales_report_data( $date_from, $date_to, $group_id );
		
		if ( empty( $sales_data ) ) {
			echo '<p>' . esc_html__( 'No sales data found for the selected period.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		
		// Display summary
		$total_sales = array_sum( array_column( $sales_data, 'total' ) );
		$total_orders = count( $sales_data );
		
		echo '<div class="b2bsk-report-summary">';
		echo '<p><strong>' . sprintf( __( 'Total Sales: %s', 'b2b-sales-kit' ), wc_price( $total_sales ) ) . '</strong></p>';
		echo '<p><strong>' . sprintf( __( 'Total Orders: %d', 'b2b-sales-kit' ), $total_orders ) . '</strong></p>';
		echo '</div>';
		
		// Display table
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Order ID', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Customer', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Group', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Total', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $sales_data as $sale ) : ?>
				<tr>
					<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $sale['date'] ) ) ); ?></td>
					<td><a href="<?php echo esc_url( admin_url( 'post.php?post=' . $sale['order_id'] . '&action=edit' ) ); ?>">#<?php echo esc_html( $sale['order_id'] ); ?></a></td>
					<td><?php echo esc_html( $sale['customer_name'] ); ?></td>
					<td><?php echo esc_html( $sale['group_name'] ?: __( 'N/A', 'b2b-sales-kit' ) ); ?></td>
					<td><?php echo wp_kses_post( wc_price( $sale['total'] ) ); ?></td>
					<td><?php echo esc_html( ucfirst( $sale['status'] ) ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render customers report.
	 */
	private function render_customers_report() {
		$date_from = $this->get_filter_value( 'date_from', date( 'Y-m-01' ) );
		$date_to = $this->get_filter_value( 'date_to', date( 'Y-m-d' ) );
		$group_id = absint( $this->get_filter_value( 'group_id' ) );
		
		echo '<h3>' . esc_html__( 'Top Customers Report', 'b2b-sales-kit' ) . '</h3>';
		
		// Get top customers data
		$customers_data = $this->get_top_customers_data( $date_from, $date_to, $group_id );
		
		if ( empty( $customers_data ) ) {
			echo '<p>' . esc_html__( 'No customer data found for the selected period.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Rank', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Customer', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Group', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Total Spent', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Orders', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Avg. Order Value', 'b2b-sales-kit' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php $rank = 1; foreach ( $customers_data as $customer ) : ?>
				<tr>
					<td><?php echo esc_html( $rank++ ); ?></td>
					<td><a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $customer['user_id'] ) ); ?>"><?php echo esc_html( $customer['name'] ); ?></a></td>
					<td><?php echo esc_html( $customer['group_name'] ?: __( 'N/A', 'b2b-sales-kit' ) ); ?></td>
					<td><?php echo wp_kses_post( wc_price( $customer['total_spent'] ) ); ?></td>
					<td><?php echo esc_html( $customer['order_count'] ); ?></td>
					<td><?php echo wp_kses_post( wc_price( $customer['avg_order_value'] ) ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render products report.
	 */
	private function render_products_report() {
		$date_from = $this->get_filter_value( 'date_from', date( 'Y-m-01' ) );
		$date_to = $this->get_filter_value( 'date_to', date( 'Y-m-d' ) );
		$group_id = absint( $this->get_filter_value( 'group_id' ) );
		
		echo '<h3>' . esc_html__( 'Top Products Report', 'b2b-sales-kit' ) . '</h3>';
		
		// Get top products data
		$products_data = $this->get_top_products_data( $date_from, $date_to, $group_id );
		
		if ( empty( $products_data ) ) {
			echo '<p>' . esc_html__( 'No product data found for the selected period.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Rank', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'SKU', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Total Revenue', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Quantity Sold', 'b2b-sales-kit' ); ?></th>
					<th><?php esc_html_e( 'Avg. Price', 'b2b-sales-kit' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php $rank = 1; foreach ( $products_data as $product ) : ?>
				<tr>
					<td><?php echo esc_html( $rank++ ); ?></td>
					<td><a href="<?php echo esc_url( admin_url( 'post.php?post=' . $product['product_id'] . '&action=edit' ) ); ?>"><?php echo esc_html( $product['name'] ); ?></a></td>
					<td><?php echo esc_html( $product['sku'] ?: __( 'N/A', 'b2b-sales-kit' ) ); ?></td>
					<td><?php echo wp_kses_post( wc_price( $product['total_revenue'] ) ); ?></td>
					<td><?php echo esc_html( $product['quantity_sold'] ); ?></td>
					<td><?php echo wp_kses_post( wc_price( $product['avg_price'] ) ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Get filter value from GET parameters.
	 *
	 * @param string $key     Filter key.
	 * @param string $default Default value.
	 * @return string Filter value.
	 */
	private function get_filter_value( $key, $default = '' ) {
		return isset( $_GET[ $key ] ) ? sanitize_text_field( $_GET[ $key ] ) : $default;
	}

	/**
	 * AJAX handler to refresh dashboard data.
	 */
	public function refresh_dashboard_data() {
		// Verify nonce and capabilities.
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_dashboard' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Get date parameters from request
		$date_from = isset($_POST['date_from']) ? sanitize_text_field($_POST['date_from']) : date('Y-m-d', strtotime('-29 days'));
		$date_to = isset($_POST['date_to']) ? sanitize_text_field($_POST['date_to']) : date('Y-m-d');

		// Clear dashboard cache for this date range.
		$cache_key = 'b2bsk_dashboard_data_' . md5($date_from . $date_to);
		delete_transient( $cache_key );

		// Get fresh data.
		$data = $this->get_dashboard_data($date_from, $date_to);

		wp_send_json_success( $data );
	}

	/**
	 * AJAX handler to export report.
	 */
	public function export_report() {
		// Verify nonce and capabilities.
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_dashboard' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Get filters from POST data.
		$filters = array(
			'date_from'   => sanitize_text_field( $_POST['date_from'] ?? '' ),
			'date_to'     => sanitize_text_field( $_POST['date_to'] ?? '' ),
			'group_id'    => absint( $_POST['group_id'] ?? 0 ),
			'report_type' => sanitize_text_field( $_POST['report_type'] ?? 'sales' ),
		);

		// Generate report data based on filters.
		$report_data = $this->generate_report_data( $filters );

		// Set headers for CSV download.
		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename="b2bsk-report-' . date( 'Y-m-d' ) . '.csv"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Output CSV.
		$output = fopen( 'php://output', 'w' );
		fputcsv( $output, $report_data['headers'] );
		foreach ( $report_data['rows'] as $row ) {
			fputcsv( $output, $row );
		}
		fclose( $output );
		exit;
	}

	/**
	 * Generate report data for export.
	 *
	 * @param array $filters Report filters.
	 * @return array Report data with headers and rows.
	 */
	private function generate_report_data( $filters ) {
		// Extract filters
		$date_from = $filters['date_from'] ?? '';
		$date_to = $filters['date_to'] ?? '';
		$group_id = $filters['group_id'] ?? 0;
		$report_type = $filters['report_type'] ?? 'sales';

		// Set default date range if not provided
		if ( empty( $date_from ) ) {
			$date_from = date( 'Y-m-01' ); // First day of current month
		}
		if ( empty( $date_to ) ) {
			$date_to = date( 'Y-m-d' ); // Today
		}

		// Generate report based on type
		switch ( $report_type ) {
			case 'sales':
				return $this->generate_sales_report( $date_from, $date_to, $group_id );
			
			case 'customers':
				return $this->generate_customers_report( $date_from, $date_to, $group_id );
			
			case 'products':
				return $this->generate_products_report( $date_from, $date_to, $group_id );
			
			default:
				return $this->generate_sales_report( $date_from, $date_to, $group_id );
		}
	}

	/**
	 * Generate sales report data
	 */
	private function generate_sales_report( $date_from, $date_to, $group_id = 0 ) {
		$sales_data = $this->get_sales_report_data( $date_from, $date_to, $group_id );
		
		if ( empty( $sales_data ) ) {
			return array(
				'headers' => array( __( 'Date', 'b2b-sales-kit' ), __( 'Order ID', 'b2b-sales-kit' ), __( 'Total', 'b2b-sales-kit' ), __( 'Customer', 'b2b-sales-kit' ) ),
				'rows'    => array(
					array( date( 'Y-m-d' ), __( 'No data', 'b2b-sales-kit' ), '0', '' ),
				),
			);
		}

		$rows = array();
		foreach ( $sales_data as $sale ) {
			$order = wc_get_order( $sale['order_id'] );
			$rows[] = array(
				$sale['date'],
				$sale['order_id'],
				$sale['customer_name'],
				$sale['group_name'] ?: __( 'No Group', 'b2b-sales-kit' ),
				ucfirst( $sale['status'] ),
				number_format( (float) $sale['total'], 2, '.', '' ),
				$order ? $order->get_item_count() : 0,
				$order ? $order->get_billing_email() : '',
				$order ? $order->get_billing_company() : '',
				$order ? $order->get_payment_method_title() : '',
			);
		}

		return array(
			'headers' => array( 
				__( 'Date', 'b2b-sales-kit' ), 
				__( 'Order ID', 'b2b-sales-kit' ), 
				__( 'Customer', 'b2b-sales-kit' ), 
				__( 'B2B Group', 'b2b-sales-kit' ),
				__( 'Status', 'b2b-sales-kit' ),
				__( 'Total', 'b2b-sales-kit' ),
				__( 'Items', 'b2b-sales-kit' ),
				__( 'Email', 'b2b-sales-kit' ),
				__( 'Company', 'b2b-sales-kit' ),
				__( 'Payment Method', 'b2b-sales-kit' ),
			),
			'rows'    => $rows,
		);
	}

	/**
	 * Generate customers report data
	 */
	private function generate_customers_report( $date_from, $date_to, $group_id = 0 ) {
		global $wpdb;

		$statuses = array( 'wc-completed', 'wc-processing' );
		$status_placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		$query = "
			SELECT
				u.ID AS user_id,
				u.display_name,
				u.user_email,
				u.user_registered,
				umbilling.meta_value AS billing_company,
				umstatus.meta_value AS approval_status,
				COALESCE( g.post_title, '' ) AS group_name,
				COALESCE( orders.order_count, 0 ) AS order_count,
				COALESCE( orders.total_spent, 0 ) AS total_spent
			FROM {$wpdb->users} u
			INNER JOIN {$wpdb->usermeta} umb2b
				ON umb2b.user_id = u.ID
				AND umb2b.meta_key = '_b2bsk_is_b2b'
				AND umb2b.meta_value = 'yes'
			LEFT JOIN {$wpdb->usermeta} umgroup
				ON umgroup.user_id = u.ID
				AND umgroup.meta_key = '_b2bsk_group_id'
			LEFT JOIN {$wpdb->posts} g
				ON g.ID = CAST( umgroup.meta_value AS UNSIGNED )
				AND g.post_type = 'b2bsk_group'
			LEFT JOIN {$wpdb->usermeta} umbilling
				ON umbilling.user_id = u.ID
				AND umbilling.meta_key = 'billing_company'
			LEFT JOIN {$wpdb->usermeta} umstatus
				ON umstatus.user_id = u.ID
				AND umstatus.meta_key = '_b2bsk_account_approved'
			LEFT JOIN (
				SELECT
					o.post_author AS user_id,
					COUNT( DISTINCT o.ID ) AS order_count,
					COALESCE( SUM( CAST( ot.meta_value AS DECIMAL(20,4) ) ), 0 ) AS total_spent
				FROM {$wpdb->posts} o
				INNER JOIN {$wpdb->postmeta} ob2b
					ON ob2b.post_id = o.ID
					AND ob2b.meta_key = '_b2bsk_is_b2b_order'
					AND ob2b.meta_value = 'yes'
				INNER JOIN {$wpdb->postmeta} ot
					ON ot.post_id = o.ID
					AND ot.meta_key = '_order_total'
				WHERE o.post_type = 'shop_order'
					AND o.post_status IN ({$status_placeholders})
					AND o.post_date >= %s
					AND o.post_date <= %s
					AND o.post_author > 0
				GROUP BY o.post_author
			) AS orders ON orders.user_id = u.ID
		";

		$args = array_merge( $statuses, array( $date_from, $date_to . ' 23:59:59' ) );

		if ( $group_id > 0 ) {
			$query .= " WHERE CAST( umgroup.meta_value AS UNSIGNED ) = %d";
			$args[] = $group_id;
		}

		$query .= " ORDER BY total_spent DESC, u.display_name ASC";

		$results = $wpdb->get_results( $wpdb->prepare( $query, ...$args ) );
		$rows = array();

		foreach ( $results as $result ) {
			$rows[] = array(
				$result->display_name,
				$result->user_email,
				$result->billing_company ?: __( 'No Company', 'b2b-sales-kit' ),
				$result->group_name ?: __( 'No Group', 'b2b-sales-kit' ),
				ucfirst( $result->approval_status ?: 'pending' ),
				(int) $result->order_count,
				number_format( (float) $result->total_spent, 2, '.', '' ),
				$result->user_registered,
			);
		}

		return array(
			'headers' => array( 
				__( 'Customer', 'b2b-sales-kit' ), 
				__( 'Email', 'b2b-sales-kit' ), 
				__( 'Company', 'b2b-sales-kit' ),
				__( 'B2B Group', 'b2b-sales-kit' ),
				__( 'Status', 'b2b-sales-kit' ),
				__( 'Orders (Period)', 'b2b-sales-kit' ),
				__( 'Total Spent (Period)', 'b2b-sales-kit' ),
				__( 'Registered', 'b2b-sales-kit' ),
			),
			'rows'    => $rows,
		);
	}

	/**
	 * Generate products report data
	 */
	private function generate_products_report( $date_from, $date_to, $group_id = 0 ) {
		// Get product sales data from orders within date range
		global $wpdb;

		$query = "
			SELECT 
				p.ID as product_id,
				p.post_title as product_name,
				SUM(oi.quantity) as total_quantity,
				SUM(oi.total) as total_sales,
				COUNT(DISTINCT o.ID) as order_count
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->prefix}woocommerce_order_items oi ON p.ID = oi.product_id
			INNER JOIN {$wpdb->posts} o ON oi.order_id = o.ID
			INNER JOIN {$wpdb->postmeta} pm ON o.ID = pm.post_id
			WHERE p.post_type = 'product'
			AND o.post_type = 'shop_order'
			AND o.post_status IN ('wc-completed', 'wc-processing')
			AND o.post_date >= %s
			AND o.post_date <= %s
			AND pm.meta_key = '_b2bsk_is_b2b_order'
			AND pm.meta_value = 'yes'
		";

		if ( $group_id > 0 ) {
			$query .= $wpdb->prepare( "
				AND EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} gm 
					WHERE gm.post_id = o.ID 
					AND gm.meta_key = '_b2bsk_customer_group_id' 
					AND gm.meta_value = %d
				)
			", $group_id );
		}

		$query .= " GROUP BY p.ID ORDER BY total_sales DESC LIMIT 50";

		$results = $wpdb->get_results( $wpdb->prepare( $query, $date_from, $date_to ) );
		$rows = array();

		foreach ( $results as $result ) {
			$product = wc_get_product( $result->product_id );
			$sku = $product ? $product->get_sku() : '';
			$average_order_value = $result->order_count > 0 ? $result->total_sales / $result->order_count : 0;
			
			$rows[] = array(
				$result->product_name,
				$sku ?: __( 'No SKU', 'b2b-sales-kit' ),
				$result->total_quantity,
				number_format( (float) $result->total_sales, 2, '.', '' ),
				$result->order_count,
				number_format( (float) $average_order_value, 2, '.', '' ),
				$product ? $product->get_stock_quantity() : __( 'N/A', 'b2b-sales-kit' ),
			);
		}

		return array(
			'headers' => array( 
				__( 'Product', 'b2b-sales-kit' ), 
				__( 'SKU', 'b2b-sales-kit' ),
				__( 'Quantity Sold', 'b2b-sales-kit' ), 
				__( 'Total Sales', 'b2b-sales-kit' ), 
				__( 'Orders', 'b2b-sales-kit' ),
				__( 'Avg Order Value', 'b2b-sales-kit' ),
				__( 'Stock', 'b2b-sales-kit' ),
			),
			'rows'    => $rows,
		);
	}

	/**
	 * Get sales report data.
	 *
	 * @param string $date_from Start date.
	 * @param string $date_to End date.
	 * @param int    $group_id Group ID filter.
	 * @return array Sales data.
	 */
	private function get_sales_report_data( $date_from, $date_to, $group_id = 0 ) {
		$args = array(
			'status'     => array( 'wc-completed', 'wc-processing' ),
			'limit'      => 50,
			'date_query' => array(
				array(
					'after'     => $date_from,
					'before'    => $date_to,
					'inclusive' => true,
				),
			),
			'meta_query' => array(
				array(
					'key'     => '_b2bsk_is_b2b_order',
					'value'   => 'yes',
					'compare' => '=',
				),
			),
		);

		if ( $group_id > 0 ) {
			$args['meta_query'][] = array(
				'key'     => '_b2bsk_customer_group',
				'value'   => $group_id,
				'compare' => '=',
			);
		}

		$orders = wc_get_orders( $args );
		$sales_data = array();

		foreach ( $orders as $order ) {
			$user_id = $order->get_user_id();
			$user = $user_id ? get_user_by( 'id', $user_id ) : null;
			$group_id = $user_id ? get_user_meta( $user_id, '_b2bsk_customergroup', true ) : 0;
			$group_name = '';
			
			if ( $group_id ) {
				$group = get_post( $group_id );
				$group_name = $group ? $group->post_title : '';
			}

			$sales_data[] = array(
				'date'          => $order->get_date_created()->format( 'Y-m-d' ),
				'order_id'      => $order->get_id(),
				'customer_name' => $user ? $user->display_name : $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
				'group_name'    => $group_name,
				'total'         => $order->get_total(),
				'status'        => $order->get_status(),
			);
		}

		return $sales_data;
	}

	/**
	 * Get top customers data.
	 *
	 * @param string $date_from Start date.
	 * @param string $date_to End date.
	 * @param int    $group_id Group ID filter.
	 * @return array Customers data.
	 */
	private function get_top_customers_data( $date_from, $date_to, $group_id = 0 ) {
		$rows      = \B2BSalesKit\Core\B2BSK_Order_Query::top_b2b_customers( $date_from, $date_to, $group_id, 20 );
		$customers = array();

		foreach ( $rows as $row ) {
			$row_group_id = absint( $row['group_id'] ?? 0 );
			$group_name   = '';
			if ( $row_group_id ) {
				$group      = get_post( $row_group_id );
				$group_name = $group ? $group->post_title : '';
			}

			$order_count = (int) $row['order_count'];
			$total_spent = (float) $row['total_spent'];

			$customers[] = array(
				'user_id'         => (int) $row['user_id'],
				'name'            => $row['name'],
				'group_name'      => $group_name,
				'total_spent'     => $total_spent,
				'order_count'     => $order_count,
				'avg_order_value' => $order_count > 0 ? $total_spent / $order_count : 0,
			);
		}

		return $customers;
	}

	/**
	 * Get top products data.
	 *
	 * @param string $date_from Start date.
	 * @param string $date_to End date.
	 * @param int    $group_id Group ID filter.
	 * @return array Products data.
	 */
	private function get_top_products_data( $date_from, $date_to, $group_id = 0 ) {
		global $wpdb;

		$date_to_end = $date_to . ' 23:59:59';
		$group_id    = absint( $group_id );
		$items_table = $wpdb->prefix . 'woocommerce_order_items';
		$itemmeta    = $wpdb->prefix . 'woocommerce_order_itemmeta';

		if ( \B2BSalesKit\Core\B2BSK_Order_Query::is_hpos() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			$meta_table   = $wpdb->prefix . 'wc_orders_meta';

			$group_sql = '';
			$args      = array(
				get_gmt_from_date( $date_from . ' 00:00:00' ),
				get_gmt_from_date( $date_to_end ),
			);
			if ( $group_id > 0 ) {
				$group_sql = ' AND og.meta_value = %d ';
				$args[]    = $group_id;
			}

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$sql = "SELECT
				CAST( oim_pid.meta_value AS UNSIGNED ) AS product_id,
				p.post_title AS name,
				pm.meta_value AS sku,
				SUM( CAST( oim_qty.meta_value AS DECIMAL(20,4) ) ) AS quantity_sold,
				SUM( CAST( oim_total.meta_value AS DECIMAL(20,4) ) ) AS total_revenue
			FROM {$items_table} oi
			INNER JOIN {$orders_table} o ON o.id = oi.order_id
			INNER JOIN {$meta_table} ob2b ON ob2b.order_id = o.id AND ob2b.meta_key = '_b2bsk_is_b2b_order' AND ob2b.meta_value = 'yes'
			INNER JOIN {$itemmeta} oim_pid ON oim_pid.order_item_id = oi.order_item_id AND oim_pid.meta_key = '_product_id'
			INNER JOIN {$itemmeta} oim_qty ON oim_qty.order_item_id = oi.order_item_id AND oim_qty.meta_key = '_qty'
			INNER JOIN {$itemmeta} oim_total ON oim_total.order_item_id = oi.order_item_id AND oim_total.meta_key = '_line_total'
			LEFT JOIN {$wpdb->posts} p ON p.ID = CAST( oim_pid.meta_value AS UNSIGNED )
			LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_sku'
			" . ( $group_id > 0 ? " LEFT JOIN {$meta_table} og ON og.order_id = o.id AND og.meta_key = '_b2bsk_customer_group' " : '' ) . "
			WHERE oi.order_item_type = 'line_item'
			AND o.type = 'shop_order'
			AND o.status IN ( 'wc-completed', 'wc-processing' )
			AND o.date_created_gmt >= %s
			AND o.date_created_gmt <= %s
			{$group_sql}
			GROUP BY product_id
			ORDER BY total_revenue DESC
			LIMIT 20";
			// phpcs:enable

			$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A );
		} else {
			$where_group = '';
			$args        = array( $date_from . ' 00:00:00', $date_to_end );
			if ( $group_id > 0 ) {
				$where_group = ' AND om3.meta_value = %d ';
				$args[]      = $group_id;
			}

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$sql = "SELECT
				CAST( oim_pid.meta_value AS UNSIGNED ) AS product_id,
				p.post_title AS name,
				pm.meta_value AS sku,
				SUM( CAST( oim_qty.meta_value AS DECIMAL(20,4) ) ) AS quantity_sold,
				SUM( CAST( oim_total.meta_value AS DECIMAL(20,4) ) ) AS total_revenue
			FROM {$items_table} oi
			INNER JOIN {$wpdb->posts} o ON o.ID = oi.order_id
			INNER JOIN {$wpdb->postmeta} om ON o.ID = om.post_id AND om.meta_key = '_b2bsk_is_b2b_order' AND om.meta_value = 'yes'
			INNER JOIN {$itemmeta} oim_pid ON oim_pid.order_item_id = oi.order_item_id AND oim_pid.meta_key = '_product_id'
			INNER JOIN {$itemmeta} oim_qty ON oim_qty.order_item_id = oi.order_item_id AND oim_qty.meta_key = '_qty'
			INNER JOIN {$itemmeta} oim_total ON oim_total.order_item_id = oi.order_item_id AND oim_total.meta_key = '_line_total'
			LEFT JOIN {$wpdb->posts} p ON p.ID = CAST( oim_pid.meta_value AS UNSIGNED )
			LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_sku'
			" . ( $group_id > 0 ? " LEFT JOIN {$wpdb->postmeta} om3 ON o.ID = om3.post_id AND om3.meta_key = '_b2bsk_customer_group' " : '' ) . "
			WHERE oi.order_item_type = 'line_item'
			AND o.post_type = 'shop_order'
			AND o.post_status IN ( 'wc-completed', 'wc-processing' )
			AND o.post_date >= %s
			AND o.post_date <= %s
			{$where_group}
			GROUP BY product_id
			ORDER BY total_revenue DESC
			LIMIT 20";
			// phpcs:enable

			$results = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A );
		}

		if ( ! is_array( $results ) ) {
			return array();
		}

		return array_map(
			function( $row ) {
				$qty   = (float) ( $row['quantity_sold'] ?? 0 );
				$total = (float) ( $row['total_revenue'] ?? 0 );
				return array(
					'product_id'    => $row['product_id'],
					'name'          => $row['name'],
					'sku'           => $row['sku'],
					'quantity_sold' => $qty,
					'total_revenue' => $total,
					'avg_price'     => $qty > 0 ? $total / $qty : 0,
				);
			},
			$results
		);
	}

	/**
	 * Render module status widget.
	 */
	private function render_module_status_widget() {
		// Check if module manager is available
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			return;
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			return;
		}

		$modules = $module_manager->get_registered_modules();
		$active_modules = get_option( 'b2b_sales_kit_active_modules', array() );

		$core_modules = array_filter( $modules, function( $module ) {
			return ! empty( $module['core'] );
		} );

		$optional_modules = array_filter( $modules, function( $module ) {
			return empty( $module['core'] );
		} );

		$active_count = count( array_filter( $active_modules, function( $status ) { 
			return $status === 'yes'; 
		} ) );

		$total_count = count( $modules );
		$core_count = count( $core_modules );
		$optional_count = count( $optional_modules );
		?>
		<div class="b2bsk-widget module-status-widget">
			<h3>
				<?php esc_html_e( 'Module Status', 'b2b-sales-kit' ); ?>
				<span class="module-count"><?php echo esc_html( $active_count ); ?>/<?php echo esc_html( $total_count ); ?></span>
			</h3>
			<div class="widget-content">
				<div class="module-summary">
					<div class="summary-item">
						<span class="count active"><?php echo esc_html( $active_count ); ?></span>
						<span class="label"><?php esc_html_e( 'Active', 'b2b-sales-kit' ); ?></span>
					</div>
					<div class="summary-item">
						<span class="count core"><?php echo esc_html( $core_count ); ?></span>
						<span class="label"><?php esc_html_e( 'Core', 'b2b-sales-kit' ); ?></span>
					</div>
					<div class="summary-item">
						<span class="count optional"><?php echo esc_html( $optional_count ); ?></span>
						<span class="label"><?php esc_html_e( 'Optional', 'b2b-sales-kit' ); ?></span>
					</div>
				</div>

				<div class="module-quick-status">
					<?php foreach ( array_slice( $modules, 0, 6 ) as $module_id => $module_data ) : ?>
						<?php
						$is_active = isset( $active_modules[ $module_id ] ) && $active_modules[ $module_id ] === 'yes';
						$is_core = ! empty( $module_data['core'] );
						?>
						<div class="module-status-item <?php echo $is_active ? 'active' : 'inactive'; ?> <?php echo $is_core ? 'core' : ''; ?>">
							<span class="status-dot"></span>
							<span class="module-name" title="<?php echo esc_attr( $module_data['description'] ); ?>">
								<?php echo esc_html( $module_data['name'] ); ?>
							</span>
							<?php if ( $is_core ) : ?>
								<span class="module-type"><?php esc_html_e( '(Core)', 'b2b-sales-kit' ); ?></span>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
					
					<?php if ( count( $modules ) > 6 ) : ?>
						<div class="module-status-item more">
							<span class="module-name">
								<?php 
								printf( 
									/* translators: %d: number of additional modules */
									esc_html( _n( '+%d more module', '+%d more modules', count( $modules ) - 6, 'b2b-sales-kit' ) ), 
									count( $modules ) - 6 
								); 
								?>
							</span>
						</div>
					<?php endif; ?>
				</div>

				<div class="widget-actions">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=b2b-sales-kit-settings&tab=modules' ) ); ?>" class="button button-secondary">
						<?php esc_html_e( 'Manage Modules', 'b2b-sales-kit' ); ?>
					</a>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Dashboard', 'b2b-sales-kit' );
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
		return array(); // No hard dependencies - dashboard can work with any active modules
	}

	/**
	 * Module activation hook.
	 *
	 * This method is called when the module is activated.
	 */
	public function activate() {
		// No specific activation tasks needed for dashboard
		update_option( 'b2b_sales_kit_dashboard_version', $this->get_version() );
	}

	/**
	 * Render the Create New dropdown with conditional items based on active modules
	 */
	private function render_create_new_dropdown() {
		$module_manager = b2bsk()->get_core()->get_module_manager();
		$dropdown_items = array();

		// Groups - always available (core functionality)
		$dropdown_items['group'] = array(
			'url' => admin_url('post-new.php?post_type=b2bsk_group'),
			'label' => __('Group', 'b2b-sales-kit')
		);

		// Pricing Rules - conditional on dynamic_rules module
		if ($module_manager->is_module_active('dynamic_rules')) {
			$dropdown_items['pricing_rule'] = array(
				'url' => admin_url('post-new.php?post_type=b2bsk_price_rule'),
				'label' => __('Pricing Rule', 'b2b-sales-kit')
			);
		}

		// Offers - conditional on offers module
		if ($module_manager->is_module_active('offers')) {
			$dropdown_items['offer'] = array(
				'url' => admin_url('post-new.php?post_type=b2bsk_offer'),
				'label' => __('Offer', 'b2b-sales-kit')
			);
		}

		// Quote Fields - conditional on quotes module
		if ($module_manager->is_module_active('quotes')) {
			$dropdown_items['quote_field'] = array(
				'url' => admin_url('post-new.php?post_type=b2bsk_quote_field'),
				'label' => __('Quote Field', 'b2b-sales-kit')
			);
			// Allow creating a Quote Request manually
			$dropdown_items['quote_request'] = array(
				'url' => admin_url('post-new.php?post_type=b2bsk_quote_req'),
				'label' => __('Quote Request', 'b2b-sales-kit')
			);
		}

		// Conversations module removed; no new Conversation items should be created

		// User - always available
		$dropdown_items['user'] = array(
			'url' => admin_url('user-new.php'),
			'label' => __('User', 'b2b-sales-kit')
		);

		// Only show dropdown if there are items to display
		if (empty($dropdown_items)) {
			return;
		}
		?>
		<div class="create-new-dropdown">
			<button class="button button-primary" id="create-new-btn">
				<?php esc_html_e('Create New', 'b2b-sales-kit'); ?> 
				<span class="dashicons dashicons-arrow-down-alt2"></span>
			</button>
			<div class="dropdown-content" id="create-new-dropdown">
				<?php foreach ($dropdown_items as $key => $item) : ?>
					<a href="<?php echo esc_url($item['url']); ?>"><?php echo esc_html($item['label']); ?></a>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Get recent quote requests data for the dashboard widget.
	 *
	 * @return array Array of recent quote requests.
	 */
	private function get_recent_quotes_data() {
		// Check if quotes module is available using module manager
		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager->is_module_active('quotes') ) {
			return array();
		}

		$quotes_query = new \WP_Query( array(
			'post_type'      => 'b2bsk_quote_req',
			'post_status'    => 'any',
			'posts_per_page' => 5,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_quote_status',
					'value'   => array( 'quote_archived' ),
					'compare' => 'NOT IN',
				),
			),
		) );

		$recent_quotes = array();

		if ( $quotes_query->have_posts() ) {
			while ( $quotes_query->have_posts() ) {
				$quotes_query->the_post();
				$quote_id = get_the_ID();
				
				// Get quote metadata
				$quote_number = get_post_meta( $quote_id, '_b2bsk_quote_number', true );
				$customer_name = get_post_meta( $quote_id, '_b2bsk_quote_user_name', true );
				$quote_status = get_post_meta( $quote_id, '_b2bsk_quote_status', true );
				
				// Get human-readable status
				$status_labels = array(
					'pending_review'    => __( 'Pending Review', 'b2b-sales-kit' ),
					'pending_customer'  => __( 'Pending Customer', 'b2b-sales-kit' ),
					'converted'         => __( 'Converted', 'b2b-sales-kit' ),
					'converted_to_order' => __( 'Order Created', 'b2b-sales-kit' ),
					'accepted'          => __( 'Accepted', 'b2b-sales-kit' ),
					'rejected'          => __( 'Rejected', 'b2b-sales-kit' ),
				);
				
				$status_label = isset( $status_labels[ $quote_status ] ) ? $status_labels[ $quote_status ] : ucfirst( str_replace( 'quote_', '', $quote_status ) );
				
				$recent_quotes[] = array(
					'id'            => $quote_id,
					'quote_number'  => $quote_number ? $quote_number : '#' . $quote_id,
					'customer_name' => $customer_name ? $customer_name : __( 'Unknown Customer', 'b2b-sales-kit' ),
					'status'        => $quote_status,
					'status_label'  => $status_label,
					'date'          => get_the_date( 'M j, Y' ),
				);
			}
			wp_reset_postdata();
		}

		return $recent_quotes;
	}

	/**
	 * Clear dashboard cache to apply recent fixes.
	 */
	public function clear_dashboard_cache() {
		// Clear dashboard data transients to ensure quotes widget fix takes effect
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_dashboard_data_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_dashboard_data_' ) . '%'
			)
		);
	}

	/**
	 * Module deactivation hook.
	 *
	 * This method is called when the module is deactivated.
	 */
	public function deactivate() {
		// Clear related transients
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}
	}
}

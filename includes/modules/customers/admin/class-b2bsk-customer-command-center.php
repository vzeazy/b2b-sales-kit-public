<?php
/**
 * Customer Command Center
 *
 * Centralized interface for managing individual customer orders, history, and pricing.
 * Extracted from quickorder module to create focused customer management functionality.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Customers/Admin
 */

namespace B2BSalesKit\Modules\Customers\Admin;

require_once B2B_SALES_KIT_DIR . 'includes/modules/quickorder/class-b2bsk-quickorder-line-validator.php';
require_once B2B_SALES_KIT_DIR . 'includes/modules/quickorder/class-b2bsk-quickorder-order-service.php';

/**
 * Customer command center class.
 */
class B2BSK_Customer_Command_Center {

	/**
	 * Initialize the command center.
	 */
	public function init() {
		// Register AJAX handlers for command center functionality
		add_action( 'wp_ajax_b2bsk_create_draft_order', array( $this, 'ajax_create_draft_order' ) );
		add_action( 'wp_ajax_b2bsk_create_quote', array( $this, 'ajax_create_quote' ) );
		add_action( 'wp_ajax_b2bsk_generate_cart_link', array( $this, 'ajax_generate_cart_link' ) );
		add_action( 'wp_ajax_b2bsk_email_quote', array( $this, 'ajax_email_quote' ) );
		add_action( 'wp_ajax_b2bsk_load_customer_pricing_interface', array( $this, 'ajax_load_customer_pricing_interface' ) );
		add_action( 'wp_ajax_b2bsk_load_customer_dashboard', array( $this, 'ajax_load_customer_dashboard' ) );
		add_action( 'wp_ajax_b2bsk_load_quick_customer_cards', array( $this, 'ajax_load_quick_customer_cards' ) );
		add_action( 'wp_ajax_b2bsk_store_recent_customer', array( $this, 'ajax_store_recent_customer' ) );
		add_action( 'wp_ajax_b2bsk_toggle_favorite_customer', array( $this, 'ajax_toggle_favorite_customer' ) );
		add_action( 'wp_ajax_b2bsk_get_customer_address', array( $this, 'ajax_get_customer_address' ) );
		add_action( 'wp_ajax_b2bsk_update_customer_address', array( $this, 'ajax_update_customer_address' ) );
		
		// Hook for asset enqueuing
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_command_center_assets' ) );
	}

	/**
	 * Render the customer management page with command center interface.
	 */
	public function render_customer_management_page() {
		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'b2b-sales-kit' ) );
		}

		?>
		<div class="wrap b2bsk-admin b2bsk-customer-management-page">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Account Manager', 'b2b-sales-kit' ); ?></h1>
			<hr class="wp-header-end">

			<div class="b2bsk-create-order">
				
				<!-- Customer Toolbar -->
				<div class="customer-toolbar">
					<div class="customer-selector">
						<label for="b2bsk-customer-search"><?php esc_html_e( 'Customer:', 'b2b-sales-kit' ); ?></label>
						<select id="b2bsk-customer-search" class="customer-select">
							<option value=""><?php esc_html_e( 'Select customer...', 'b2b-sales-kit' ); ?></option>
						</select>
					</div>
					<div id="customer-info-toolbar" class="customer-info-toolbar" style="display:none;">
						<span class="customer-name" id="customer-name-toolbar"></span>
						<span class="customer-email" id="customer-email-toolbar"></span>
						<span class="customer-group" id="customer-group-toolbar"></span>
					</div>
				</div>

				<!-- Landing State (shown when no customer selected) -->
				<div id="customer-selection-landing">
					<div id="quick-customer-cards" class="quick-customer-cards">
						<div class="loading-spinner">
							<span class="spinner is-active"></span>
							<p><?php esc_html_e( 'Loading recent customers...', 'b2b-sales-kit' ); ?></p>
						</div>
					</div>
				</div>

				<!-- Customer Command Center (hidden until customer selected) -->
				<div id="b2bsk-customer-command-center" style="margin-top: 30px; display: none;">
					
					<div class="command-center-content">
						<!-- Tab Navigation -->
						<div class="b2bsk-tabs-container">
							<nav class="b2bsk-tabs-nav" role="tablist" aria-label="<?php esc_attr_e('Customer Management Methods', 'b2b-sales-kit'); ?>">
								<a href="#tab-dashboard" class="b2bsk-tab active" data-tab="dashboard" role="tab" aria-selected="true">
									<span class="dashicons dashicons-dashboard"></span>
									<?php esc_html_e( 'Dashboard', 'b2b-sales-kit' ); ?>
								</a>
								<a href="#tab-quick-order" class="b2bsk-tab" data-tab="quick-order" role="tab" aria-selected="false">
									<span class="dashicons dashicons-plus-alt2"></span>
									<?php esc_html_e( 'Quick Order', 'b2b-sales-kit' ); ?>
								</a>
								<a href="#tab-pricing" class="b2bsk-tab" data-tab="pricing" role="tab" aria-selected="false">
									<span class="dashicons dashicons-tag"></span>
									<?php esc_html_e( 'Pricing Management', 'b2b-sales-kit' ); ?>
								</a>
							</nav>
						</div>
						
						<div class="command-center-tabs-and-content">
							<!-- Tab Content Panels -->
							<div class="b2bsk-tab-content-wrapper">
								<!-- Dashboard Tab -->
								<div id="tab-dashboard" class="b2bsk-tab-content active">
									<div class="dashboard-container">
										<div class="no-customer-selected" id="dashboard-no-customer">
											<p><?php esc_html_e( 'Select a customer above to view their dashboard with account overview, recent activity, and quick actions.', 'b2b-sales-kit' ); ?></p>
										</div>
										<div class="loading-spinner" style="display: none;">
											<span class="spinner is-active"></span>
											<p><?php esc_html_e( 'Loading customer dashboard...', 'b2b-sales-kit' ); ?></p>
										</div>
										<div id="customer-dashboard-content" style="display: none;"></div>
									</div>
								</div>
								
								<!-- Quick Order Tab -->
								<div id="tab-quick-order" class="b2bsk-tab-content">
									<div class="quickorder-tab-layout">
										<!-- Main Quick Order Area -->
										<div class="quickorder-main-content">
											<div id="b2bsk-quick-order-root" data-admin-mode="true" style="display: none;"></div>
										</div>
										
										<!-- Live Order Sidebar - Only on Quick Order tab -->
										<div class="live-order-sidebar">
											<div class="sidebar-header">
												<h4><?php esc_html_e( 'Live Order Summary', 'b2b-sales-kit' ); ?></h4>
												<button type="button" class="button button-link clear-order-btn" id="clear-order">
													<?php esc_html_e( 'Clear All', 'b2b-sales-kit' ); ?>
												</button>
											</div>
											<div id="live-order-summary" class="order-items">
												<p class="empty-message"><?php esc_html_e( 'No items added yet. Add products to build your order.', 'b2b-sales-kit' ); ?></p>
											</div>
											<div class="order-totals">
												<div class="total-row">
													<span class="label"><?php esc_html_e( 'Total Items:', 'b2b-sales-kit' ); ?></span>
													<span class="value" id="total-items">0</span>
												</div>
												<div class="total-row">
													<span class="label"><?php esc_html_e( 'Order Total:', 'b2b-sales-kit' ); ?></span>
													<span class="value" id="order-total"><?php echo wc_price( 0 ); ?></span>
												</div>
											</div>
											<div class="sidebar-actions">
												<div class="action-buttons">
													<button type="button" class="button button-secondary" id="create-quote" disabled title="<?php esc_attr_e( 'Save current items as a quote for this customer', 'b2b-sales-kit' ); ?>">
														<?php esc_html_e( 'Save to Account', 'b2b-sales-kit' ); ?>
													</button>
													<button type="button" class="button button-secondary" id="get-cart-link" disabled title="<?php esc_attr_e( 'Generate a shareable cart link', 'b2b-sales-kit' ); ?>">
														<?php esc_html_e( 'Get Cart Link', 'b2b-sales-kit' ); ?>
													</button>
													<button type="button" class="button button-secondary" id="email-quote" disabled title="<?php esc_attr_e( 'Email quote to customer', 'b2b-sales-kit' ); ?>">
														<?php esc_html_e( 'Email Quote', 'b2b-sales-kit' ); ?>
													</button>
												</div>
												
												<button type="button" class="button button-primary" id="create-draft-order" disabled>
													<?php esc_html_e( 'Create Draft Order', 'b2b-sales-kit' ); ?>
												</button>
												
												<!-- Minimalist Custom Pricing Rules Section -->
												<div class="b2bsk-save-pricing-section-minimal">
													<label class="b2bsk-checkbox-minimal">
														<input type="checkbox" id="b2bsk-save-custom-pricing" name="save_custom_pricing" value="yes" />
														<?php esc_html_e( 'Save custom prices as permanent rules for this customer', 'b2b-sales-kit' ); ?>
														<span class="dashicons dashicons-info-outline b2bsk-info-icon" 
															  title="<?php esc_attr_e( 'When enabled, any custom prices will be saved as individual pricing rules. Future orders for this customer will automatically use these prices.', 'b2b-sales-kit' ); ?>"></span>
													</label>
													<div class="pricing-rule-options-minimal" id="pricing-rule-options" style="display:none;">
														<input type="text" 
															   id="pricing-rule-name" 
															   name="pricing_rule_name" 
															   placeholder="<?php esc_attr_e( 'Rule name (optional)', 'b2b-sales-kit' ); ?>" 
															   class="pricing-rule-name-input" />
													</div>
												</div>
											</div>
										</div>
									</div>
								</div>
									
									<!-- Pricing Management Tab -->
									<div id="tab-pricing" class="b2bsk-tab-content">
										<div class="pricing-management-container">
											<div class="no-customer-selected" id="pricing-no-customer">
												<p><?php esc_html_e( 'Select a customer above to manage their pricing, view group pricing rules, and set custom prices.', 'b2b-sales-kit' ); ?></p>
											</div>
											<div class="loading-spinner" style="display: none;">
												<span class="spinner is-active"></span>
												<p><?php esc_html_e( 'Loading customer pricing interface...', 'b2b-sales-kit' ); ?></p>
											</div>
											<div id="customer-pricing-interface" style="display: none;"></div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
		
		<!-- Address Edit Modal -->
		<div id="b2bsk-address-edit-modal" class="b2bsk-modal" style="display: none;">
			<div class="b2bsk-modal-content">
				<div class="b2bsk-modal-header">
					<h3 id="address-modal-title"><?php esc_html_e( 'Edit Address', 'b2b-sales-kit' ); ?></h3>
					<button type="button" class="b2bsk-modal-close">&times;</button>
				</div>
				<div class="b2bsk-modal-body">
					<form id="address-edit-form">
						<div class="address-form-grid">
							<div class="form-row">
								<label for="address_first_name"><?php esc_html_e( 'First Name', 'b2b-sales-kit' ); ?></label>
								<input type="text" id="address_first_name" name="first_name" class="regular-text" />
							</div>
							<div class="form-row">
								<label for="address_last_name"><?php esc_html_e( 'Last Name', 'b2b-sales-kit' ); ?></label>
								<input type="text" id="address_last_name" name="last_name" class="regular-text" />
							</div>
							<div class="form-row full-width">
								<label for="address_company"><?php esc_html_e( 'Company', 'b2b-sales-kit' ); ?></label>
								<input type="text" id="address_company" name="company" class="regular-text" />
							</div>
							<div class="form-row full-width">
								<label for="address_address_1"><?php esc_html_e( 'Address Line 1', 'b2b-sales-kit' ); ?> <span class="required">*</span></label>
								<input type="text" id="address_address_1" name="address_1" class="regular-text" required />
							</div>
							<div class="form-row full-width">
								<label for="address_address_2"><?php esc_html_e( 'Address Line 2', 'b2b-sales-kit' ); ?></label>
								<input type="text" id="address_address_2" name="address_2" class="regular-text" />
							</div>
							<div class="form-row">
								<label for="address_city"><?php esc_html_e( 'City', 'b2b-sales-kit' ); ?> <span class="required">*</span></label>
								<input type="text" id="address_city" name="city" class="regular-text" required />
							</div>
							<div class="form-row">
								<label for="address_state"><?php esc_html_e( 'State/Province', 'b2b-sales-kit' ); ?></label>
								<input type="text" id="address_state" name="state" class="regular-text" />
							</div>
							<div class="form-row">
								<label for="address_postcode"><?php esc_html_e( 'ZIP/Postal Code', 'b2b-sales-kit' ); ?></label>
								<input type="text" id="address_postcode" name="postcode" class="regular-text" />
							</div>
							<div class="form-row">
								<label for="address_country"><?php esc_html_e( 'Country', 'b2b-sales-kit' ); ?> <span class="required">*</span></label>
								<select id="address_country" name="country" class="regular-text" required>
									<option value=""><?php esc_html_e( 'Select Country', 'b2b-sales-kit' ); ?></option>
									<?php
									$countries = WC()->countries->get_countries();
									foreach ( $countries as $code => $name ) {
										echo '<option value="' . esc_attr( $code ) . '">' . esc_html( $name ) . '</option>';
									}
									?>
								</select>
							</div>
						</div>
						<div class="address-form-actions">
							<button type="submit" class="button button-primary has-icon">
								<span class="dashicons dashicons-yes"></span>
								<?php esc_html_e( 'Save Address', 'b2b-sales-kit' ); ?>
							</button>
							<button type="button" class="button" data-modal-close="true">
								<?php esc_html_e( 'Cancel', 'b2b-sales-kit' ); ?>
							</button>
						</div>
						<input type="hidden" id="address_type" name="address_type" value="" />
						<input type="hidden" id="address_customer_id" name="customer_id" value="" />
						<?php wp_nonce_field( 'b2bsk_update_address', 'address_nonce' ); ?>
					</form>
				</div>
			</div>
		</div>
		
		<!-- Inline CSS for Command Center -->
		<style>
		/* Minimalist Custom Pricing Rules Section */
		.b2bsk-save-pricing-section-minimal {
			margin: 12px 0 0 0;
			padding: 10px 12px;
			background: transparent;
			border: none;
			font-size: 13px;
		}
		
		.b2bsk-checkbox-minimal {
			display: flex;
			align-items: center;
			cursor: pointer;
			color: #50575e;
			font-weight: 400;
			margin: 0;
			line-height: 1.4;
		}
		
		.b2bsk-checkbox-minimal input[type="checkbox"] {
			margin: 0 8px 0 0;
			vertical-align: middle;
			cursor: pointer;
		}
		
		.b2bsk-info-icon {
			margin-left: 6px;
			color: #8c8f94;
			cursor: help;
			font-size: 14px;
			width: 14px;
			height: 14px;
			display: inline-flex;
			align-items: center;
			justify-content: center;
		}
		
		.b2bsk-info-icon:hover {
			color: #2271b1;
		}
		
		.pricing-rule-options-minimal {
			margin-top: 8px;
			padding-left: 20px;
		}
		
		.pricing-rule-name-input {
			width: 100%;
			max-width: 250px;
			padding: 4px 8px;
			border: 1px solid #c3c4c7;
			border-radius: 3px;
			font-size: 12px;
			color: #50575e;
		}
		
		.pricing-rule-name-input:focus {
			border-color: #2271b1;
			box-shadow: 0 0 0 1px #2271b1;
			outline: none;
		}
		
		.pricing-rule-name-input::placeholder {
			color: #8c8f94;
		}

		/* Customer selection and command center layout */
		.customer-selection-panel {
			background: #fff;
			border: 1px solid #ccd0d4;
			border-radius: 4px;
			padding: 20px;
			margin-bottom: 20px;
		}

		.customer-picker .customer-select {
			margin-top: 10px;
		}

		/* Fix vertical alignment for customer toolbar items */
		.customer-info-toolbar .customer-name,
		.customer-info-toolbar .customer-email,
		.customer-info-toolbar .customer-group {
			display: inline-block;
			vertical-align: middle;
			margin: 0;
			padding: 0;
			line-height: normal;
		}

		.customer-context {
			margin-top: 15px;
			padding: 15px;
			background: #f6f7f7;
			border-radius: 4px;
		}

		.customer-info {
			display: flex;
			align-items: center;
		}

		.customer-avatar {
			margin-right: 15px;
			font-size: 24px;
			color: #646970;
		}

		.customer-details h5 {
			margin: 0 0 5px 0;
			font-size: 16px;
		}

		.customer-details p {
			margin: 0 0 8px 0;
			color: #646970;
		}

		.customer-meta span {
			display: inline-block;
			margin-right: 10px;
			padding: 2px 8px;
			background: #2271b1;
			color: white;
			border-radius: 3px;
			font-size: 12px;
		}

		.command-center-header {
			display: flex;
			justify-content: space-between;
			align-items: center;
			margin-bottom: 20px;
			padding-bottom: 15px;
			border-bottom: 1px solid #ccd0d4;
		}

		.command-center-tabs-and-content {
			/* Remove flex layout since sidebar is now inside tab */
		}

		/* Quick Order Tab specific layout */
		.quickorder-tab-layout {
			display: flex;
			gap: 20px;
		}

		.quickorder-main-content {
			flex: 1;
		}

		/* Other tabs use full width */
		#tab-reorder,
		#tab-purchase-lists,
		#tab-pricing {
			width: 100%;
		}

		.live-order-sidebar {
			width: 350px;
			background: #fff;
			border: 1px solid #ccd0d4;
			border-radius: 4px;
			padding: 15px;
			height: fit-content;
		}

		.sidebar-header {
			display: flex;
			justify-content: space-between;
			align-items: center;
			margin-bottom: 15px;
			padding-bottom: 10px;
			border-bottom: 1px solid #e0e0e0;
		}

		.sidebar-header h4 {
			margin: 0;
		}

		.order-items {
			max-height: 400px;
			overflow-y: auto;
			margin-bottom: 15px;
		}

		.empty-message {
			text-align: center;
			color: #646970;
			font-style: italic;
			padding: 20px;
		}

		/* Compact Order List Styles */
		.compact-order-list {
			/* Remove max-height to prevent scrollbar issues */
		}

		.order-row {
			border-bottom: 1px solid #f0f0f1;
			padding: 8px;
			margin: 0 -8px;
			border-radius: 3px;
			transition: background-color 0.15s ease;
		}

		.order-row:last-child {
			border-bottom: none;
		}

		.order-row:hover {
			background: #f9f9f9;
		}

		/* Main row with product info and remove button */
		.row-main {
			display: flex;
			justify-content: space-between;
			align-items: flex-start;
			margin-bottom: 6px;
		}

		.product-info {
			flex: 1;
			min-width: 0; /* Allows text to truncate */
		}

		.product-name {
			font-weight: 500;
			color: #1d2327;
			font-size: 13px;
			line-height: 1.3;
			margin-bottom: 2px;
			word-wrap: break-word;
		}

		.product-meta {
			font-size: 11px;
			color: #646970;
			line-height: 1.2;
		}

		.product-meta .sku {
			color: #8c8f94;
		}

		.product-meta .unit-price {
			color: #646970;
			font-weight: 500;
		}

		.remove-btn {
			background: none;
			border: none;
			color: #b32d2e;
			cursor: pointer;
			font-size: 16px;
			font-weight: bold;
			padding: 2px 6px;
			margin-left: 8px;
			border-radius: 3px;
			line-height: 1;
			flex-shrink: 0;
		}

		.remove-btn:hover {
			background: #d63638;
			color: #fff;
		}

		/* Controls row with quantity and total */
		.row-controls {
			display: flex;
			justify-content: space-between;
			align-items: center;
		}

		.qty-section {
			display: flex;
			align-items: center;
			gap: 6px;
		}

		.quantity-input {
			width: 45px;
			padding: 3px 5px;
			border: 1px solid #ccd0d4;
			border-radius: 3px;
			font-size: 12px;
			text-align: center;
		}

		.quantity-input:focus {
			border-color: #2271b1;
			outline: none;
			box-shadow: 0 0 0 1px #2271b1;
		}

		.qty-label {
			font-size: 10px;
			color: #8c8f94;
			text-transform: uppercase;
			letter-spacing: 0.5px;
		}

		.total-section {
			font-size: 13px;
			font-weight: 600;
			color: #1d2327;
		}

		/* Legacy hierarchical grouping controls removed - now handled by React component */

		.order-totals {
			border-top: 1px solid #e0e0e0;
			padding-top: 15px;
			margin-bottom: 15px;
		}

		.total-row {
			display: flex;
			justify-content: space-between;
			margin-bottom: 5px;
		}

		.total-row .label {
			font-weight: 500;
		}

		.sidebar-actions .action-buttons {
			display: grid;
			grid-template-columns: 1fr 1fr;
			gap: 8px;
			margin-bottom: 15px;
		}

		.sidebar-actions .action-buttons button {
			font-size: 12px;
			padding: 6px 8px;
		}

		#create-draft-order {
			width: 100%;
			margin-bottom: 15px;
		}

		/* Tab styling */
		.b2bsk-tabs-nav {
			display: flex;
			border-bottom: 1px solid #ccd0d4;
			margin-bottom: 20px;
		}

		.b2bsk-tab {
			display: flex;
			align-items: center;
			padding: 12px 16px;
			border: 1px solid transparent;
			border-bottom: none;
			background: #f6f7f7;
			color: #646970;
			text-decoration: none;
			font-size: 14px;
			font-weight: 500;
			margin-right: 2px;
			border-radius: 4px 4px 0 0;
			transition: all 0.2s ease;
		}

		.b2bsk-tab:hover {
			background: #e8e9ea;
			color: #1d2327;
		}

		.b2bsk-tab.active {
			background: #fff;
			color: #1d2327;
			border-color: #ccd0d4;
			border-bottom-color: #fff;
			position: relative;
			z-index: 1;
		}

		.b2bsk-tab .dashicons {
			margin-right: 6px;
			font-size: 16px;
		}

		.b2bsk-tab-content {
			display: none;
		}

		.b2bsk-tab-content.active {
			display: block;
		}

		.tab-description {
			color: #646970;
			margin-bottom: 20px;
			font-style: italic;
		}

		.loading-spinner {
			text-align: center;
			padding: 40px;
		}

		.accordion-list {
			margin-top: 20px;
		}

		/* Dashboard specific styling */
		.dashboard-widgets {
			display: grid !important;
			grid-template-columns: repeat(3, 1fr) !important;
			gap: 20px !important;
			margin-top: 20px;
			width: 100%;
		}

		@media (max-width: 1200px) {
			.dashboard-widgets {
				grid-template-columns: 1fr !important;
			}
		}

		

		.dashboard-widget {
			background: #fff;
			border: 1px solid #ccd0d4;
			border-radius: 4px;
			padding: 20px;
		}

		.widget-header {
			display: flex;
			justify-content: space-between;
			align-items: center;
			margin-bottom: 15px;
			padding-bottom: 10px;
			border-bottom: 1px solid #e0e0e0;
		}

		.widget-header h4 {
			margin: 0;
			color: #1d2327;
		}

		.widget-icon {
			color: #646970;
			font-size: 18px;
		}

		.customer-overview-grid {
			display: grid;
			grid-template-columns: 1fr 1fr;
			gap: 15px;
		}

		.overview-item {
			display: flex;
			justify-content: space-between;
			padding: 8px 0;
			border-bottom: 1px solid #f0f0f1;
		}

		.overview-item:last-child {
			border-bottom: none;
		}

		.overview-label {
			color: #646970;
			font-size: 13px;
		}

		.overview-value {
			color: #1d2327;
			font-weight: 500;
			font-size: 13px;
		}

		.stats-grid {
			display: grid;
			grid-template-columns: repeat(2, 1fr);
			gap: 15px;
		}

		.stat-box {
			text-align: center;
			padding: 15px;
			background: #f6f7f7;
			border-radius: 4px;
		}

		.stats-grid .stat-number {
			display: block;
			font-size: 24px;
			font-weight: 600;
			color: #1d2327;
			line-height: 1;
			margin-bottom: 5px;
		}

		.stats-grid .stat-label {
			font-size: 12px;
			color: #646970;
		}

		.quick-actions-grid {
			display: grid;
			grid-template-columns: 1fr 1fr;
			gap: 10px;
		}

		.quick-action-btn {
			display: flex !important;
			align-items: center;
			justify-content: center;
			gap: 6px;
			padding: 8px 12px;
			font-size: 12px;
			text-decoration: none;
		}

		.quick-action-btn .dashicons {
			font-size: 16px;
			width: 16px;
			height: 16px;
		}

		.recent-orders-list {
			max-height: 200px;
			overflow-y: auto;
		}

		.recent-order-item {
			display: flex;
			justify-content: space-between;
			align-items: center;
			padding: 8px 0;
			border-bottom: 1px solid #f0f0f1;
			font-size: 13px;
		}

		.recent-order-item:last-child {
			border-bottom: none;
		}

		.order-info {
			flex: 1;
		}

		.order-number {
			font-weight: 500;
			color: #1d2327;
		}

		.order-number a {
			color: #2271b1;
			text-decoration: none;
		}

		.order-number a:hover {
			color: #135e96;
			text-decoration: underline;
		}

		.overview-value a {
			color: #2271b1;
			text-decoration: none;
		}

		.overview-value a:hover {
			color: #135e96;
			text-decoration: underline;
		}

		.order-date {
			color: #646970;
			font-size: 12px;
		}

		.order-total {
			font-weight: 500;
			color: #1d2327;
		}

		.no-data-message {
			text-align: center;
			color: #646970;
			font-style: italic;
			padding: 20px;
		}
		
		/* Address Edit Modal Styles */
		.b2bsk-modal {
			position: fixed;
			top: 0;
			left: 0;
			width: 100%;
			height: 100%;
			background: rgba(0, 0, 0, 0.7);
			z-index: 999999;
			display: flex;
			align-items: center;
			justify-content: center;
		}
		
		.b2bsk-modal-content {
			background: #fff;
			border-radius: 8px;
			max-width: 600px;
			width: 90%;
			max-height: 80vh;
			overflow-y: auto;
			box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
		}
		
		.b2bsk-modal-header {
			display: flex;
			justify-content: space-between;
			align-items: center;
			padding: 20px 25px;
			border-bottom: 1px solid #e0e0e0;
		}
		
		.b2bsk-modal-header h3 {
			margin: 0;
			font-size: 18px;
			font-weight: 600;
		}
		
		.b2bsk-modal-close {
			background: none;
			border: none;
			font-size: 24px;
			cursor: pointer;
			color: #666;
			padding: 0;
			width: 30px;
			height: 30px;
			display: flex;
			align-items: center;
			justify-content: center;
		}
		
		.b2bsk-modal-close:hover {
			color: #333;
		}
		
		.b2bsk-modal-body {
			padding: 25px;
		}
		
		.address-form-grid {
			display: grid;
			grid-template-columns: 1fr 1fr;
			gap: 15px 20px;
			margin-bottom: 25px;
		}
		
		.form-row.full-width {
			grid-column: 1 / -1;
		}
		
		.form-row label {
			display: block;
			margin-bottom: 6px;
			font-weight: 500;
			color: #1d2327;
		}
		
		.form-row .required {
			color: #d63638;
		}
		
		.form-row input,
		.form-row select {
			width: 100%;
			padding: 8px 12px;
			border: 1px solid #8c8f94;
			border-radius: 4px;
			font-size: 13px;
		}
		
		.form-row input:focus,
		.form-row select:focus {
			border-color: #2271b1;
			box-shadow: 0 0 0 1px #2271b1;
			outline: none;
		}
		
		.address-form-actions {
			display: flex;
			gap: 10px;
			justify-content: flex-end;
			padding-top: 20px;
			border-top: 1px solid #e0e0e0;
		}
		
		.address-form-actions .button {
			padding: 8px 16px;
		}
		
		@media (max-width: 768px) {
			.address-form-grid {
				grid-template-columns: 1fr;
			}
			
			.b2bsk-modal-content {
				width: 95%;
				margin: 20px;
			}
			
			.address-form-actions {
				flex-direction: column;
			}
		}
		
		/* Spinning animation for loading states */
		@keyframes rotation {
			0% {
				transform: rotate(0deg);
			}
			100% {
				transform: rotate(360deg);
			}
		}
		</style>
		
		<script type="text/javascript">
		jQuery(document).ready(function($) {

			function b2bsk_update_footer() {
				$(window).trigger('resize');
			}

			// Handle pricing rule checkbox toggle
			$('#b2bsk-save-custom-pricing').on('change', function() {
				const $options = $('#pricing-rule-options');
				if (this.checked) {
					$options.slideDown(200);
				} else {
					$options.slideUp(200);
				}
			});
			
			// Address Edit Modal functionality
			$(document).on('click', '.edit-address-btn', function() {
				const addressType = $(this).data('address-type');
				const customerId = $(this).data('customer-id');
				
				// Set modal title
				$('#address-modal-title').text(addressType === 'billing' ? 'Edit Billing Address' : 'Edit Shipping Address');
				
				// Set hidden fields
				$('#address_type').val(addressType);
				$('#address_customer_id').val(customerId);
				
				// Load current address data via AJAX
				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'b2bsk_get_customer_address',
						customer_id: customerId,
						address_type: addressType,
						nonce: '<?php echo wp_create_nonce( "b2bsk_get_address" ); ?>'
					},
					success: function(response) {
						if (response.success && response.data) {
							const address = response.data;
							
							// Populate form fields
							$('#address_first_name').val(address.first_name || '');
							$('#address_last_name').val(address.last_name || '');
							$('#address_company').val(address.company || '');
							$('#address_address_1').val(address.address_1 || '');
							$('#address_address_2').val(address.address_2 || '');
							$('#address_city').val(address.city || '');
							$('#address_state').val(address.state || '');
							$('#address_postcode').val(address.postcode || '');
							$('#address_country').val(address.country || '');
						}
						
						// Show modal
						$('#b2bsk-address-edit-modal').fadeIn(200);
						b2bsk_update_footer();
					},
					error: function() {
						alert('Error loading address data. Please try again.');
					}
				});
			});
			
			// Close modal
			$(document).on('click', '.b2bsk-modal-close, [data-modal-close]', function() {
				$('#b2bsk-address-edit-modal').fadeOut(200);
			});
			
			// Close modal on backdrop click
			$(document).on('click', '#b2bsk-address-edit-modal', function(e) {
				if (e.target === this) {
					$(this).fadeOut(200);
				}
			});
			
			// Handle address form submission
			$('#address-edit-form').on('submit', function(e) {
				e.preventDefault();
				
				const $form = $(this);
				const $submitBtn = $form.find('button[type="submit"]');
				const originalText = $submitBtn.html();
				
				// Show loading state
				$submitBtn.prop('disabled', true).html('<span class="dashicons dashicons-update spin" style="animation: rotation 1s infinite linear;"></span> Saving...');
				
				// Submit via AJAX
				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: $form.serialize() + '&action=b2bsk_update_customer_address',
					success: function(response) {
						if (response.success) {
							// Show success message
							if (window.showInlineNotice) {
								window.showInlineNotice(response.data.message, 'success');
							} else {
								alert(response.data.message);
							}
							
							// Close modal
							$('#b2bsk-address-edit-modal').fadeOut(200);
							
							// Reload the dashboard to show updated address
							if (typeof loadCustomerDashboard === 'function') {
								setTimeout(loadCustomerDashboard, 300);
							} else {
								// Fallback: reload the page
								setTimeout(function() {
									window.location.reload();
								}, 1000);
							}
						} else {
							alert(response.data.message || 'Error updating address. Please try again.');
						}
					},
					error: function() {
						alert('Error updating address. Please try again.');
					},
					complete: function() {
						$submitBtn.prop('disabled', false).html(originalText);
					}
				});
			});
		});
		</script>
		
		<?php
	}

	/**
	 * Enqueue command center specific assets.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_command_center_assets( $hook_suffix ) {
		// Only load on customer management page
		if ( strpos( $hook_suffix, 'b2bsk-customer-management' ) === false ) {
			return;
		}

		// Enqueue Select2 for customer search
		$this->enqueue_select2();

		// Enqueue customer management CSS for styling
		wp_enqueue_style(
			'b2bsk-customer-management',
			B2B_SALES_KIT_URL . 'assets/css/admin/create-order.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		// Enqueue global admin tabs system
		wp_enqueue_script(
			'b2bsk-admin-tabs',
			B2B_SALES_KIT_URL . 'assets/js/admin-tabs.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		// Enqueue command center admin script
		wp_enqueue_script(
			'b2bsk-command-center',
			B2B_SALES_KIT_URL . 'includes/modules/customers/assets/js/command-center.js',
			array( 'jquery', 'select2', 'b2bsk-admin-tabs' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		// Localize script data for command center
		wp_localize_script(
			'b2bsk-command-center',
			'b2bsk_command_center',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_customers' ),
				'search_customers_nonce' => wp_create_nonce( 'b2bsk_customer_search' ),
				'create_order_nonce' => wp_create_nonce( 'b2bsk_create_draft_order' ),
				'create_quote_nonce' => wp_create_nonce( 'b2bsk_create_quote' ),
				'cart_link_nonce' => wp_create_nonce( 'b2bsk_generate_cart_link' ),
				'email_quote_nonce' => wp_create_nonce( 'b2bsk_email_quote' ),
				'dashboard_nonce' => wp_create_nonce( 'b2bsk_load_customer_dashboard' ),
				'currency_format' => array(
					'symbol' => get_woocommerce_currency_symbol(),
					'decimal_sep' => wc_get_price_decimal_separator(),
					'thousand_sep' => wc_get_price_thousand_separator(),
					'decimals' => wc_get_price_decimals(),
					'format' => get_woocommerce_price_format(),
				),
				'strings'  => array(
					'searching'         => __( 'Searching...', 'b2b-sales-kit' ),
					'no_results'        => __( 'No customers found', 'b2b-sales-kit' ),
					'error_loading'     => __( 'Error loading results', 'b2b-sales-kit' ),
					'input_too_short'   => __( 'Please enter 2 or more characters', 'b2b-sales-kit' ),
					'loading_order_pad' => __( 'Loading order form...', 'b2b-sales-kit' ),
					'loading_history'   => __( 'Loading order history...', 'b2b-sales-kit' ),
					'loading_lists'     => __( 'Loading purchase lists...', 'b2b-sales-kit' ),
					'loading_dashboard' => __( 'Loading customer dashboard...', 'b2b-sales-kit' ),
					'no_orders'         => __( 'No order history found for this customer.', 'b2b-sales-kit' ),
					'no_lists'          => __( 'No purchase lists found for this customer.', 'b2b-sales-kit' ),
					'add_to_order'      => __( 'Add to Order', 'b2b-sales-kit' ),
					'quantity'          => __( 'Qty', 'b2b-sales-kit' ),
					'remove'            => __( 'Remove', 'b2b-sales-kit' ),
					'clear_confirm'     => __( 'Are you sure you want to clear all items from the order?', 'b2b-sales-kit' ),
					'creating_order'    => __( 'Creating order...', 'b2b-sales-kit' ),
					'order_created'     => __( 'Order created successfully!', 'b2b-sales-kit' ),
			'management_loaded' => __( 'Customer management interface loaded', 'b2b-sales-kit' ),
					'error_generic'     => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
					'creating_quote'    => __( 'Saving customer quote...', 'b2b-sales-kit' ),
					'quote_created'     => __( 'Items saved to customer account successfully!', 'b2b-sales-kit' ),
					'generating_link'   => __( 'Generating cart link...', 'b2b-sales-kit' ),
					'link_generated'    => __( 'Cart link copied to clipboard!', 'b2b-sales-kit' ),
					'sending_email'     => __( 'Sending quote email...', 'b2b-sales-kit' ),
					'email_sent'        => __( 'Quote email sent successfully!', 'b2b-sales-kit' ),
				),
			)
		);
		
        // Also localize as b2bsk_create_order for backward compatibility with command center JS
        wp_localize_script(
            'b2bsk-command-center',
            'b2bsk_create_order',
            array(
                'ajax_url' => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'b2bsk_customers' ),
                'search_customers_nonce' => wp_create_nonce( 'b2bsk_quickorder_search_customers' ), // Legacy compatibility
                // Provide action-specific nonces for backward-compatible JS that
                // reads from b2bsk_create_order.* instead of b2bsk_command_center.*
                'create_order_nonce' => wp_create_nonce( 'b2bsk_create_draft_order' ),
                'create_quote_nonce' => wp_create_nonce( 'b2bsk_create_quote' ),
                'cart_link_nonce'    => wp_create_nonce( 'b2bsk_generate_cart_link' ),
                'email_quote_nonce'  => wp_create_nonce( 'b2bsk_email_quote' ),
                'currency_format' => array(
                    'symbol' => get_woocommerce_currency_symbol(),
                    'decimal_sep' => wc_get_price_decimal_separator(),
                    'thousand_sep' => wc_get_price_thousand_separator(),
                    'decimals' => wc_get_price_decimals(),
                    'format' => get_woocommerce_price_format(),
                ),
                'strings' => array(
                    'searching' => __( 'Searching...', 'b2b-sales-kit' ),
                    'no_results' => __( 'No customers found', 'b2b-sales-kit' ),
                    'error_loading' => __( 'Error loading results', 'b2b-sales-kit' ),
                ),
            )
        );

		// Also enqueue QuickOrder module assets for the "Quick Order" tab
		$this->enqueue_quickorder_integration();
	}

	/**
	 * Enqueue Select2 library.
	 */
	private function enqueue_select2() {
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

	/**
	 * Enqueue QuickOrder module integration for "Quick Order" tab.
	 */
	private function enqueue_quickorder_integration() {
		// Get QuickOrder module assets
		$asset_file = B2B_SALES_KIT_DIR . 'includes/modules/quickorder/assets/dist/index.asset.php';
		$asset = file_exists( $asset_file ) 
			? require( $asset_file )
			: array( 'dependencies' => array( 'wp-element', 'wp-i18n' ), 'version' => B2B_SALES_KIT_VERSION );
		
		wp_enqueue_script(
			'b2bsk-quickorder-script',
			B2B_SALES_KIT_URL . 'includes/modules/quickorder/assets/dist/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		// Localize the QuickOrder React app data for admin context
		wp_localize_script(
			'b2bsk-quickorder-script',
			'b2bsk_quick_order_data',
			array(
				'api_url' => rest_url( 'b2b-sales-kit/v1/quick-order/' ),
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'currency_symbol' => get_woocommerce_currency_symbol(),
				'currency_format' => array(
					'symbol' => get_woocommerce_currency_symbol(),
					'decimal_sep' => wc_get_price_decimal_separator(),
					'thousand_sep' => wc_get_price_thousand_separator(),
					'decimals' => wc_get_price_decimals(),
					'format' => get_woocommerce_price_format(),
				),
				'settings' => array(
					'products_per_page' => 20,
					'show_sku_column' => true,
					'show_stock_status' => true,
					'show_product_images' => true,
					'enable_search' => true,
					'enable_category_filter' => true,
					'auto_redirect_to_cart' => false,
					'redirect_delay_seconds' => 2,
					'show_success_message' => true,
					'enable_quick_action_buttons' => false,
					'quick_action_buttons' => array(
						array( 'label' => '+1', 'value' => 1 ),
						array( 'label' => '+5', 'value' => 5 ),
						array( 'label' => '+10', 'value' => 10 ),
					),
					'max_quantity_per_item' => 999,
					'enable_order_persistence' => false,
					'admin_mode' => true,
				),
				'hierarchical' => array(
					'enabled' => true,
					'available_groupings' => array('category', 'recent_orders', 'purchase_lists'),
					'default_grouping' => 'category',
					'admin_context' => true,
					'show_grouping_selector' => true,
				),
				'user_preferences' => array(
					'view_mode' => 'flat', // Default to regular catalog view
					'hierarchy_type' => 'category',
				),
				'strings' => array(
					'search_placeholder' => __( 'Search products...', 'b2b-sales-kit' ),
					'add_to_cart' => __( 'Add to Cart', 'b2b-sales-kit' ),
					'quantity' => __( 'Quantity', 'b2b-sales-kit' ),
					'price' => __( 'Price', 'b2b-sales-kit' ),
					'total' => __( 'Total', 'b2b-sales-kit' ),
					'loading' => __( 'Loading...', 'b2b-sales-kit' ),
					'error' => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
					'no_products' => __( 'No products found.', 'b2b-sales-kit' ),
					'cart_updated' => __( 'Order created successfully!', 'b2b-sales-kit' ),
				),
			)
		);

		wp_enqueue_style(
			'b2bsk-quickorder-style',
			B2B_SALES_KIT_URL . 'includes/modules/quickorder/assets/dist/index.css',
			array(),
			B2B_SALES_KIT_VERSION
		);
	}


	/**
	 * AJAX handler to load customer pricing interface.
	 * 
	 * Extracted from quickorder module.
	 */
	public function ajax_load_customer_pricing_interface() {
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_customers', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID.', 'b2b-sales-kit' ) ) );
		}

		// Verify customer exists
		$user = get_user_by( 'id', $customer_id );
		if ( ! $user ) {
			wp_send_json_error( array( 'message' => __( 'Customer not found.', 'b2b-sales-kit' ) ) );
		}

		// Get the pricing manager module
		$pricing_module = b2bsk()->get_core()->get_module( 'pricing_manager' );
		if ( ! $pricing_module ) {
			wp_send_json_error( array( 'message' => __( 'Pricing Manager module not available.', 'b2b-sales-kit' ) ) );
		}

		// Capture the pricing interface HTML
		ob_start();
		if ( method_exists( $pricing_module, 'render_interface' ) ) {
			$pricing_module->render_interface( 'customer', $customer_id );
		} else {
			echo '<p>' . esc_html__( 'Pricing interface is not available.', 'b2b-sales-kit' ) . '</p>';
		}
		$html = ob_get_clean();

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * AJAX handler to create a draft order.
	 * 
	 * Extracted from quickorder module.
	 */
	public function ajax_create_draft_order() {
		nocache_headers();
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_create_draft_order', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to create orders.', 'b2b-sales-kit' ) ) );
		}

		// Get and validate data
		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID.', 'b2b-sales-kit' ) ) );
		}

		// Additional security check
		if ( ! current_user_can( 'edit_user', $customer_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to create orders for this customer.', 'b2b-sales-kit' ) ) );
		}

		// The canonical Quick Order service validates all parent/variation
		// identities before creating an order. The historical implementation
		// remains below as a private compatibility reference but is unreachable.
		$items_json = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		$items = json_decode( $items_json, true );
		if ( ! is_array( $items ) || empty( $items ) || strlen( $items_json ) > \B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Line_Validator::MAX_BODY_BYTES ) {
			wp_send_json_error( array( 'message' => __( 'No valid items were provided.', 'b2b-sales-kit' ) ), 400 );
		}
		if ( count( $items ) > \B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Line_Validator::MAX_ITEMS ) {
			wp_send_json_error( array( 'message' => __( 'Too many items were submitted.', 'b2b-sales-kit' ) ), 413 );
		}

		$service = new \B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Order_Service();
		$result = $service->create_draft_order(
			$customer_id,
			$items,
			array(
				'status' => 'pending',
				'created_via' => 'b2b_admin_create_order',
				'require_attributes' => true,
				'allow_legacy_variation' => false,
				'allow_price_override' => true,
				'note' => sprintf( __( 'Order created by %s via B2B Customer Command Center.', 'b2b-sales-kit' ), wp_get_current_user()->display_name ),
			)
		);
		if ( $result['success'] ) {
			wp_send_json_success( $result['response'], 200 );
		}
		wp_send_json_error( $result['response'], $result['status'] );
		return;

		// Legacy implementation below is retained only to avoid breaking old
		// source references; the return above is the sole active path.
		// Create the order
		$order = wc_create_order( array(
			'customer_id' => $customer_id,
			'status'      => 'pending',
			'created_via' => 'b2b_admin_create_order',
		) );

		if ( is_wp_error( $order ) ) {
			wp_send_json_error( array( 'message' => $order->get_error_message() ) );
		}

		// Switch to customer context for the whole loop to get correct pricing
		$original_user_id = get_current_user_id();
		if ( $customer_id !== $original_user_id ) {
			wp_set_current_user( $customer_id );
		}

		// Add items to the order
		foreach ( $items as $item ) {
			$product_id = absint( $item['product_id'] );
			$quantity = absint( $item['quantity'] );
			$override_price = isset( $item['price'] ) ? floatval( $item['price'] ) : null;

			if ( ! $product_id || ! $quantity ) {
				continue;
			}

			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}

			// Get B2B price for this customer, allowing for manual override
			$price = $product->get_price(); // This will now get the customer-specific price
			
			if ( isset( $override_price ) && is_numeric( $override_price ) ) {
				$price = $override_price;
			}

			// Apply filters for extensibility
			$price = apply_filters( 'b2bsk_quickorder_product_pricing', $price, $product_id, $customer_id );

			// Add the line item with the custom price
			$item_id = $order->add_product( $product, $quantity, array(
				'subtotal' => $price * $quantity,
				'total'    => $price * $quantity,
			) );

			// Set the custom price if different from product price
			if ( $item_id && $price != $product->get_price() ) {
				$item_obj = $order->get_item( $item_id );
				$item_obj->set_subtotal( $price * $quantity );
				$item_obj->set_total( $price * $quantity );
				$item_obj->save();
			}
		}

		// Restore original user context
		if ( $customer_id !== $original_user_id ) {
			wp_set_current_user( $original_user_id );
		}

		// Calculate totals
		$order->calculate_totals();

		// Add order note
		$order->add_order_note( 
			sprintf( __( 'Order created by %s via B2B Customer Command Center.', 'b2b-sales-kit' ), 
				wp_get_current_user()->display_name 
			) 
		);

		// Save the order
		$order->save();

		// Process custom pricing if enabled
		$pricing_rule_id = null;
		if ( isset( $_POST['save_custom_pricing'] ) && 'yes' === $_POST['save_custom_pricing'] ) {
			$pricing_rule_id = $this->process_custom_pricing_rules( $customer_id, $items );
		}

		// Prepare success response
		$response = array(
			'order_id' => $order->get_id(),
			'order_url' => $order->get_edit_order_url(),
			'message' => sprintf( 
				__( 'Order #%s created successfully!', 'b2b-sales-kit' ), 
				$order->get_order_number() 
			),
		);

		// Add pricing rule info if created
		if ( $pricing_rule_id && ! is_wp_error( $pricing_rule_id ) ) {
			$rule_edit_url = admin_url( 'post.php?post=' . $pricing_rule_id . '&action=edit' );
			$response['pricing_rule_id'] = $pricing_rule_id;
			$response['pricing_rule_url'] = $rule_edit_url;
			$response['message'] .= ' ' . sprintf(
				__( 'Custom pricing rule created. <a href="%s" target="_blank">View/Edit Rule</a>', 'b2b-sales-kit' ),
				esc_url( $rule_edit_url )
			);
		}

		wp_send_json_success( $response );
	}

	/**
	 * AJAX handler to create a quote.
	 * 
	 * Extracted from quickorder module.
	 */
	public function ajax_create_quote() {
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_create_quote', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to create quotes.', 'b2b-sales-kit' ) ) );
		}

		// Get and validate data
		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID.', 'b2b-sales-kit' ) ) );
		}

		// Get items
		$items_json = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		$items = json_decode( $items_json, true );

		if ( ! is_array( $items ) || empty( $items ) ) {
			wp_send_json_error( array( 'message' => __( 'No items provided.', 'b2b-sales-kit' ) ) );
		}

		// Create a purchase list as a quote
		$list_name = sprintf( __( 'Quote #%s', 'b2b-sales-kit' ), uniqid() );
		
		$list_id = wp_insert_post( array(
			'post_title'   => $list_name,
			'post_type'    => 'b2bsk_plist',
			'post_status'  => 'publish',
			'post_author'  => $customer_id,
		) );

		if ( is_wp_error( $list_id ) || ! $list_id ) {
			wp_send_json_error( array( 'message' => __( 'Failed to create quote.', 'b2b-sales-kit' ) ) );
		}

		// Save items to the list
		$list_items = array();
		foreach ( $items as $item ) {
			$list_items[] = array(
				'product_id' => absint( $item['product_id'] ),
				'quantity'   => absint( $item['quantity'] ),
			);
		}

		update_post_meta( $list_id, '_b2bsk_plist_items', $list_items );
		update_post_meta( $list_id, '_b2bsk_list_items', $list_items );
		update_post_meta( $list_id, '_b2bsk_is_quote', 'yes' );
		update_post_meta( $list_id, '_b2bsk_quote_created_by', get_current_user_id() );
		update_post_meta( $list_id, '_b2bsk_quote_date', current_time( 'mysql' ) );

		wp_send_json_success( array(
			'quote_id' => $list_id,
			'message' => sprintf( __( 'Items saved to customer account! The customer can now view and order these items from their My Account page. Purchase List ID: %s', 'b2b-sales-kit' ), $list_id ),
		) );
	}

	/**
	 * AJAX handler to generate a cart link.
	 * 
	 * Extracted from quickorder module.
	 */
	public function ajax_generate_cart_link() {
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_generate_cart_link', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to generate cart links.', 'b2b-sales-kit' ) ) );
		}

		// Get items
		$items_json = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		$items = json_decode( $items_json, true );

		if ( ! is_array( $items ) || empty( $items ) ) {
			wp_send_json_error( array( 'message' => __( 'No items provided.', 'b2b-sales-kit' ) ) );
		}

		// Generate a unique share token
		$share_token = wp_generate_password( 32, false );
		
		// Create a temporary purchase list
		$list_id = wp_insert_post( array(
			'post_title'   => sprintf( __( 'Cart Link %s', 'b2b-sales-kit' ), date( 'Y-m-d H:i:s' ) ),
			'post_type'    => 'b2bsk_plist',
			'post_status'  => 'private',
			'post_author'  => get_current_user_id(),
		) );

		if ( is_wp_error( $list_id ) || ! $list_id ) {
			wp_send_json_error( array( 'message' => __( 'Failed to generate cart link.', 'b2b-sales-kit' ) ) );
		}

		// Save items to the list
		$list_items = array();
		foreach ( $items as $item ) {
			$list_items[] = array(
				'product_id' => absint( $item['product_id'] ),
				'quantity'   => absint( $item['quantity'] ),
			);
		}

		update_post_meta( $list_id, '_b2bsk_plist_items', $list_items );
		update_post_meta( $list_id, '_b2bsk_share_token', $share_token );
		update_post_meta( $list_id, '_b2bsk_is_cart_link', 'yes' );

		// Generate the cart link URL
		$cart_link = home_url( '/cart-link/' . $share_token );

		wp_send_json_success( array(
			'cart_link' => $cart_link,
			'message' => __( 'Cart link generated successfully!', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * AJAX handler to email a quote.
	 * 
	 * Extracted from quickorder module.
	 */
	public function ajax_email_quote() {
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_email_quote', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to send quotes.', 'b2b-sales-kit' ) ) );
		}

		// Get and validate data
		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID.', 'b2b-sales-kit' ) ) );
		}

		$customer = get_userdata( $customer_id );
		if ( ! $customer ) {
			wp_send_json_error( array( 'message' => __( 'Customer not found.', 'b2b-sales-kit' ) ) );
		}

		// Get items
		$items_json = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		$items = json_decode( $items_json, true );

		if ( ! is_array( $items ) || empty( $items ) ) {
			wp_send_json_error( array( 'message' => __( 'No items provided.', 'b2b-sales-kit' ) ) );
		}

		// Build email content
		$subject = sprintf( __( 'Your Quote from %s', 'b2b-sales-kit' ), get_bloginfo( 'name' ) );
		
		ob_start();
		?>
		<p><?php printf( __( 'Hello %s,', 'b2b-sales-kit' ), esc_html( $customer->display_name ) ); ?></p>
		<p><?php _e( 'Here is your requested quote:', 'b2b-sales-kit' ); ?></p>
		
		<table style="width: 100%; border-collapse: collapse; margin: 20px 0;">
			<thead>
				<tr style="background: #f4f4f4;">
					<th style="padding: 10px; text-align: left; border: 1px solid #ddd;"><?php _e( 'Product', 'b2b-sales-kit' ); ?></th>
					<th style="padding: 10px; text-align: center; border: 1px solid #ddd;"><?php _e( 'Quantity', 'b2b-sales-kit' ); ?></th>
					<th style="padding: 10px; text-align: right; border: 1px solid #ddd;"><?php _e( 'Price', 'b2b-sales-kit' ); ?></th>
					<th style="padding: 10px; text-align: right; border: 1px solid #ddd;"><?php _e( 'Total', 'b2b-sales-kit' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$grand_total = 0;
				foreach ( $items as $item ) {
					$product = wc_get_product( $item['product_id'] );
					if ( ! $product ) continue;
					
					$quantity = absint( $item['quantity'] );
					$price = $product->get_price();
					
					// Apply B2B pricing if available
					$group_id = \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $customer_id );
					if ( $group_id ) {
						$group_price = \B2BSalesKit\Core\B2BSK_Helper::get_product_group_price( $product->get_id(), $group_id );
						if ( $group_price !== false ) {
							$price = $group_price;
						}
					}
					
					$line_total = $price * $quantity;
					$grand_total += $line_total;
					?>
					<tr>
						<td style="padding: 10px; border: 1px solid #ddd;"><?php echo esc_html( $product->get_name() ); ?></td>
						<td style="padding: 10px; text-align: center; border: 1px solid #ddd;"><?php echo esc_html( $quantity ); ?></td>
						<td style="padding: 10px; text-align: right; border: 1px solid #ddd;"><?php echo wc_price( $price ); ?></td>
						<td style="padding: 10px; text-align: right; border: 1px solid #ddd;"><?php echo wc_price( $line_total ); ?></td>
					</tr>
					<?php
				}
				?>
			</tbody>
			<tfoot>
				<tr style="background: #f4f4f4;">
					<td colspan="3" style="padding: 10px; text-align: right; border: 1px solid #ddd;"><strong><?php _e( 'Total:', 'b2b-sales-kit' ); ?></strong></td>
					<td style="padding: 10px; text-align: right; border: 1px solid #ddd;"><strong><?php echo wc_price( $grand_total ); ?></strong></td>
				</tr>
			</tfoot>
		</table>
		
		<p><?php _e( 'This quote is valid for 30 days. Please contact us if you have any questions.', 'b2b-sales-kit' ); ?></p>
		<p><?php _e( 'Best regards,', 'b2b-sales-kit' ); ?><br><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
		<?php
		$message = ob_get_clean();

		// Send the email
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$sent = wp_mail( $customer->user_email, $subject, $message, $headers );

		if ( $sent ) {
			wp_send_json_success( array(
				'message' => sprintf( __( 'Quote emailed to %s successfully!', 'b2b-sales-kit' ), $customer->user_email ),
			) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to send email. Please try again.', 'b2b-sales-kit' ) ) );
		}
	}

	/**
	 * Process and save custom pricing as rules.
	 *
	 * @param int   $customer_id Customer user ID.
	 * @param array $items       Order items data.
	 * @return int|WP_Error Rule ID on success, WP_Error on failure.
	 */
	private function process_custom_pricing_rules( $customer_id, $items ) {
		if ( ! $customer_id || ! is_array( $items ) || empty( $items ) ) {
			return new \WP_Error( 'invalid_data', __( 'Invalid customer ID or items data', 'b2b-sales-kit' ) );
		}

		// Get rule name from POST data
		$rule_name = isset( $_POST['pricing_rule_name'] ) ? sanitize_text_field( $_POST['pricing_rule_name'] ) : '';

		// Extract custom prices from items data and compare with original prices
		$pricing_data = array();
		foreach ( $items as $item ) {
			$product_id = absint( $item['product_id'] );
			$custom_price = isset( $item['price'] ) ? floatval( $item['price'] ) : null;
			
			if ( ! $product_id || $custom_price === null ) {
				continue;
			}

			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}

			// Get the original price for this customer (including B2B group pricing)
			$original_price = $product->get_price();
			
			// Apply existing group pricing if available
			$group_id = \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $customer_id );
			if ( $group_id ) {
				$group_price = \B2BSalesKit\Core\B2BSK_Helper::get_product_group_price( $product_id, $group_id );
				if ( $group_price !== false ) {
					$original_price = $group_price;
				}
			}

			// Only save if price actually changed from the original
			if ( abs( $original_price - $custom_price ) > 0.01 ) {
				$pricing_data[ $product_id ] = $custom_price;
			}
		}

		if ( empty( $pricing_data ) ) {
			return new \WP_Error( 'no_price_changes', __( 'No price changes detected', 'b2b-sales-kit' ) );
		}

		// Generate rule name if not provided
		if ( empty( $rule_name ) ) {
			$rule_name = __( 'Customer Command Center Custom Price', 'b2b-sales-kit' );
		}

		// Create the pricing rule using our helper function
		$rule_id = \B2BSalesKit\Core\B2BSK_Helper::create_user_pricing_rule_from_data(
			$customer_id,
			$pricing_data,
			$rule_name,
			array(
				'priority' => 100, // High priority for customer-specific rules
				'created_via' => 'customer_command_center',
				'created_by' => get_current_user_id(),
			)
		);

		return $rule_id;
	}

	/**
	 * AJAX handler to load customer dashboard data.
	 */
	public function ajax_load_customer_dashboard() {
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_load_customer_dashboard', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID.', 'b2b-sales-kit' ) ) );
		}

		// Verify customer exists
		$customer = get_user_by( 'id', $customer_id );
		if ( ! $customer ) {
			wp_send_json_error( array( 'message' => __( 'Customer not found.', 'b2b-sales-kit' ) ) );
		}

		// Generate dashboard HTML
		ob_start();
		$this->render_customer_dashboard_content( $customer );
		$html = ob_get_clean();

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Render the customer dashboard content.
	 *
	 * @param WP_User $customer Customer user object.
	 */
	private function render_customer_dashboard_content( $customer ) {
		$customer_id = $customer->ID;
		
		// Get customer data
		$is_b2b = get_user_meta( $customer_id, '_b2bsk_is_b2b', true ) === 'yes';
		$account_type = get_user_meta( $customer_id, '_b2bsk_account_type', true ) ?: 'main';
		$approval_status = get_user_meta( $customer_id, '_b2bsk_account_approved', true ) ?: 'approved';
		$group_id = get_user_meta( $customer_id, '_b2bsk_group_id', true );
		$group_name = '';
		
		if ( $group_id ) {
			$group_post = get_post( $group_id );
			$group_name = $group_post ? $group_post->post_title : __( 'Unknown Group', 'b2b-sales-kit' );
		}
		
		// Get order statistics
		$orders = wc_get_orders( array(
			'customer' => $customer_id,
			'status' => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
			'limit' => -1,
		) );
		
		$total_orders = count( $orders );
		$total_spent = 0;
		$recent_orders_count = 0;
		$last_order_date = '';
		
		foreach ( $orders as $order ) {
			$total_spent += $order->get_total();
			
			// Count orders from last 30 days
			if ( $order->get_date_created() && $order->get_date_created()->getTimestamp() > ( time() - 30 * DAY_IN_SECONDS ) ) {
				$recent_orders_count++;
			}
			
			// Get last order date
			if ( empty( $last_order_date ) && $order->get_date_created() ) {
				$last_order_date = $order->get_date_created()->date( 'F j, Y' );
			}
		}
		
		$average_order_value = $total_orders > 0 ? $total_spent / $total_orders : 0;
		
		// Get recent orders for display (last 5)
		$recent_orders = wc_get_orders( array(
			'customer' => $customer_id,
			'status' => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
			'limit' => 5,
			'orderby' => 'date',
			'order' => 'DESC',
		) );
		
		// Get pricing rules count
		$pricing_rules = get_posts( array(
			'post_type' => 'b2bsk_price_rule',
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'meta_query' => array(
				array(
					'key' => '_b2bsk_applies_to_user_id',
					'value' => $customer_id,
					'compare' => '=',
				),
			),
		) );
		
		$pricing_rules_count = count( $pricing_rules );
		
		// Get purchase lists count
		$purchase_lists = get_posts( array(
			'post_type' => 'b2bsk_plist',
			'author' => $customer_id,
			'post_status' => 'publish',
			'posts_per_page' => -1,
		) );
		
		$purchase_lists_count = count( $purchase_lists );
		
		?>
		<div class="dashboard-widgets">
			<!-- Customer Overview Widget -->
			<div class="dashboard-widget">
			<div class="widget-header">
				<h4><?php esc_html_e( 'Customer Overview', 'b2b-sales-kit' ); ?></h4>
				<span class="dashicons dashicons-admin-users widget-icon"></span>
			</div>
			<div class="customer-overview-grid">
				<div>
					<div class="overview-item">
						<span class="overview-label"><?php esc_html_e( 'Email:', 'b2b-sales-kit' ); ?></span>
						<span class="overview-value"><?php echo esc_html( $customer->user_email ); ?></span>
					</div>
					<div class="overview-item">
						<span class="overview-label"><?php esc_html_e( 'Account Type:', 'b2b-sales-kit' ); ?></span>
						<span class="overview-value"><?php echo $is_b2b ? esc_html__( 'B2B', 'b2b-sales-kit' ) : esc_html__( 'B2C', 'b2b-sales-kit' ); ?></span>
					</div>
					<div class="overview-item">
						<span class="overview-label"><?php esc_html_e( 'Status:', 'b2b-sales-kit' ); ?></span>
						<span class="overview-value"><?php echo esc_html( ucfirst( $approval_status ) ); ?></span>
					</div>
				</div>
				<div>
					<?php if ( $group_name ) : ?>
					<div class="overview-item">
						<span class="overview-label"><?php esc_html_e( 'Group:', 'b2b-sales-kit' ); ?></span>
						<span class="overview-value">
							<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $group_id . '&action=edit' ) ); ?>" target="_blank">
								<?php echo esc_html( $group_name ); ?>
							</a>
						</span>
					</div>
					<?php endif; ?>
					<div class="overview-item">
						<span class="overview-label"><?php esc_html_e( 'Joined:', 'b2b-sales-kit' ); ?></span>
						<span class="overview-value"><?php echo esc_html( date( 'M j, Y', strtotime( $customer->user_registered ) ) ); ?></span>
					</div>
					<div class="overview-item">
						<span class="overview-label"><?php esc_html_e( 'Last Order:', 'b2b-sales-kit' ); ?></span>
						<span class="overview-value"><?php echo $last_order_date ? esc_html( $last_order_date ) : esc_html__( 'No orders', 'b2b-sales-kit' ); ?></span>
					</div>
				</div>
			</div>
			</div>
			
			<!-- Order Statistics Widget -->
			<div class="dashboard-widget">
			<div class="widget-header">
				<h4><?php esc_html_e( 'Order Statistics', 'b2b-sales-kit' ); ?></h4>
				<span class="dashicons dashicons-chart-bar widget-icon"></span>
			</div>
			<div class="stats-grid">
				<div class="stat-box">
					<span class="stat-number"><?php echo esc_html( number_format( $total_orders ) ); ?></span>
					<span class="stat-label"><?php esc_html_e( 'Total Orders', 'b2b-sales-kit' ); ?></span>
				</div>
				<div class="stat-box">
					<span class="stat-number"><?php echo wp_kses_post( wc_price( $total_spent ) ); ?></span>
					<span class="stat-label"><?php esc_html_e( 'Total Spent', 'b2b-sales-kit' ); ?></span>
				</div>
				<div class="stat-box">
					<span class="stat-number"><?php echo wp_kses_post( wc_price( $average_order_value ) ); ?></span>
					<span class="stat-label"><?php esc_html_e( 'Avg Order Value', 'b2b-sales-kit' ); ?></span>
				</div>
				<div class="stat-box">
					<span class="stat-number"><?php echo esc_html( number_format( $recent_orders_count ) ); ?></span>
					<span class="stat-label"><?php esc_html_e( 'Last 30 Days', 'b2b-sales-kit' ); ?></span>
				</div>
			</div>
			</div>
			
			<!-- Quick Actions Widget -->
			<div class="dashboard-widget">
			<div class="widget-header">
				<h4><?php esc_html_e( 'Quick Actions', 'b2b-sales-kit' ); ?></h4>
				<span class="dashicons dashicons-admin-tools widget-icon"></span>
			</div>
			<div class="quick-actions-grid">
				<a href="#tab-quick-order" class="button button-secondary quick-action-btn tab-switch-btn" data-tab="quick-order">
					<span class="dashicons dashicons-plus-alt2"></span>
					<?php esc_html_e( 'Create Order', 'b2b-sales-kit' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=shop_order&_customer_user=' . $customer_id ) ); ?>" class="button button-secondary quick-action-btn" target="_blank">
					<span class="dashicons dashicons-list-view"></span>
					<?php esc_html_e( 'View Orders', 'b2b-sales-kit' ); ?>
				</a>
				<a href="mailto:<?php echo esc_attr( $customer->user_email ); ?>" class="button button-secondary quick-action-btn">
					<span class="dashicons dashicons-email-alt"></span>
					<?php esc_html_e( 'Email Customer', 'b2b-sales-kit' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $customer_id ) ); ?>" class="button button-secondary quick-action-btn" target="_blank">
					<span class="dashicons dashicons-edit"></span>
					<?php esc_html_e( 'Edit Profile', 'b2b-sales-kit' ); ?>
				</a>
			</div>
			</div>
			
			<!-- Recent Activity Widget -->
			<div class="dashboard-widget">
			<div class="widget-header">
				<h4><?php esc_html_e( 'Recent Activity', 'b2b-sales-kit' ); ?></h4>
				<span class="dashicons dashicons-clock widget-icon"></span>
			</div>
			<?php if ( ! empty( $recent_orders ) ) : ?>
				<div class="recent-orders-list">
					<?php foreach ( $recent_orders as $order ) : ?>
						<div class="recent-order-item">
							<div class="order-info">
								<div class="order-number">
									<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>" target="_blank">
										#<?php echo esc_html( $order->get_order_number() ); ?>
									</a>
								</div>
								<div class="order-date"><?php echo esc_html( $order->get_date_created()->date( 'M j, Y' ) ); ?></div>
							</div>
							<div class="order-total"><?php echo wp_kses_post( wc_price( $order->get_total() ) ); ?></div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<div class="no-data-message">
					<?php esc_html_e( 'No recent orders found.', 'b2b-sales-kit' ); ?>
				</div>
			<?php endif; ?>
			</div>
			
			<!-- Shipping & Billing Addresses Widget -->
			<div class="dashboard-widget">
			<div class="widget-header">
				<h4><?php esc_html_e( 'Addresses', 'b2b-sales-kit' ); ?></h4>
				<span class="dashicons dashicons-location widget-icon"></span>
			</div>
			<?php
			// Get billing and shipping addresses
			$billing_address = array(
				'first_name' => get_user_meta( $customer_id, 'billing_first_name', true ),
				'last_name' => get_user_meta( $customer_id, 'billing_last_name', true ),
				'company' => get_user_meta( $customer_id, 'billing_company', true ),
				'address_1' => get_user_meta( $customer_id, 'billing_address_1', true ),
				'address_2' => get_user_meta( $customer_id, 'billing_address_2', true ),
				'city' => get_user_meta( $customer_id, 'billing_city', true ),
				'state' => get_user_meta( $customer_id, 'billing_state', true ),
				'postcode' => get_user_meta( $customer_id, 'billing_postcode', true ),
				'country' => get_user_meta( $customer_id, 'billing_country', true ),
			);
			
			$shipping_address = array(
				'first_name' => get_user_meta( $customer_id, 'shipping_first_name', true ),
				'last_name' => get_user_meta( $customer_id, 'shipping_last_name', true ),
				'company' => get_user_meta( $customer_id, 'shipping_company', true ),
				'address_1' => get_user_meta( $customer_id, 'shipping_address_1', true ),
				'address_2' => get_user_meta( $customer_id, 'shipping_address_2', true ),
				'city' => get_user_meta( $customer_id, 'shipping_city', true ),
				'state' => get_user_meta( $customer_id, 'shipping_state', true ),
				'postcode' => get_user_meta( $customer_id, 'shipping_postcode', true ),
				'country' => get_user_meta( $customer_id, 'shipping_country', true ),
			);
			
			// Check if addresses have data
			$has_billing = array_filter( array_slice( $billing_address, 2 ) ); // Skip first/last name
			$has_shipping = array_filter( array_slice( $shipping_address, 2 ) ); // Skip first/last name
			?>
			
			<div class="addresses-container">
				<?php if ( $has_billing ) : ?>
					<div class="address-section">
						<div class="address-header">
							<strong><?php esc_html_e( 'Billing Address', 'b2b-sales-kit' ); ?></strong>
							<button type="button" class="button button-small edit-address-btn" data-address-type="billing" data-customer-id="<?php echo esc_attr( $customer_id ); ?>">
								<span class="dashicons dashicons-edit"></span>
								<?php esc_html_e( 'Edit', 'b2b-sales-kit' ); ?>
							</button>
						</div>
						<div class="address-content">
							<?php
							if ( $billing_address['company'] ) {
								echo '<div class="company">' . esc_html( $billing_address['company'] ) . '</div>';
							}
							$address_parts = array_filter( array(
								$billing_address['address_1'],
								$billing_address['address_2'],
							) );
							if ( $address_parts ) {
								echo '<div class="street">' . esc_html( implode( ', ', $address_parts ) ) . '</div>';
							}
							$city_parts = array_filter( array(
								$billing_address['city'],
								$billing_address['state'],
								$billing_address['postcode'],
							) );
							if ( $city_parts ) {
								echo '<div class="city">' . esc_html( implode( ', ', $city_parts ) ) . '</div>';
							}
							if ( $billing_address['country'] ) {
								$countries = WC()->countries->get_countries();
								$country_name = isset( $countries[ $billing_address['country'] ] ) ? $countries[ $billing_address['country'] ] : $billing_address['country'];
								echo '<div class="country">' . esc_html( $country_name ) . '</div>';
							}
							?>
						</div>
					</div>
				<?php endif; ?>
				
				<?php if ( $has_shipping ) : ?>
					<div class="address-section">
						<div class="address-header">
							<strong><?php esc_html_e( 'Shipping Address', 'b2b-sales-kit' ); ?></strong>
							<button type="button" class="button button-small edit-address-btn" data-address-type="shipping" data-customer-id="<?php echo esc_attr( $customer_id ); ?>">
								<span class="dashicons dashicons-edit"></span>
								<?php esc_html_e( 'Edit', 'b2b-sales-kit' ); ?>
							</button>
						</div>
						<div class="address-content">
							<?php
							if ( $shipping_address['company'] ) {
								echo '<div class="company">' . esc_html( $shipping_address['company'] ) . '</div>';
							}
							$address_parts = array_filter( array(
								$shipping_address['address_1'],
								$shipping_address['address_2'],
							) );
							if ( $address_parts ) {
								echo '<div class="street">' . esc_html( implode( ', ', $address_parts ) ) . '</div>';
							}
							$city_parts = array_filter( array(
								$shipping_address['city'],
								$shipping_address['state'],
								$shipping_address['postcode'],
							) );
							if ( $city_parts ) {
								echo '<div class="city">' . esc_html( implode( ', ', $city_parts ) ) . '</div>';
							}
							if ( $shipping_address['country'] ) {
								$countries = WC()->countries->get_countries();
								$country_name = isset( $countries[ $shipping_address['country'] ] ) ? $countries[ $shipping_address['country'] ] : $shipping_address['country'];
								echo '<div class="country">' . esc_html( $country_name ) . '</div>';
							}
							?>
						</div>
					</div>
				<?php endif; ?>
				
				<?php if ( ! $has_billing && ! $has_shipping ) : ?>
					<div class="no-data-message">
						<?php esc_html_e( 'No addresses on file for this customer.', 'b2b-sales-kit' ); ?>
						<br>
						<a href="<?php echo esc_url( admin_url( 'user-edit.php?user_id=' . $customer_id . '#billing-fields' ) ); ?>" target="_blank">
							<?php esc_html_e( 'Add addresses', 'b2b-sales-kit' ); ?>
						</a>
					</div>
				<?php endif; ?>
			</div>
			</div>
			
			<!-- Top Products Widget -->
			<div class="dashboard-widget">
			<div class="widget-header">
				<h4><?php esc_html_e( 'Top Products', 'b2b-sales-kit' ); ?></h4>
				<span class="dashicons dashicons-star-filled widget-icon"></span>
			</div>
			<?php
			// Get top products with caching (12-month lookback)
			$cache_key = 'b2b_sales_kit_top_products_' . $customer_id;
			$top_products = get_transient( $cache_key );
			
			if ( false === $top_products ) {
				global $wpdb;

				$items_table = $wpdb->prefix . 'woocommerce_order_items';
				$itemmeta    = $wpdb->prefix . 'woocommerce_order_itemmeta';
				$date_from   = gmdate( 'Y-m-d H:i:s', strtotime( '-12 months' ) );

				if ( \B2BSalesKit\Core\B2BSK_Order_Query::is_hpos() ) {
					$orders_table = $wpdb->prefix . 'wc_orders';
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$query = "
						SELECT
							p.ID as product_id,
							p.post_title as product_name,
							SUM( CAST( oim.meta_value AS DECIMAL(20,4) ) ) as total_quantity,
							COUNT( DISTINCT o.id ) as order_count,
							MAX( o.date_created_gmt ) as last_ordered
						FROM {$orders_table} o
						INNER JOIN {$items_table} oi ON o.id = oi.order_id
						INNER JOIN {$itemmeta} oim ON oi.order_item_id = oim.order_item_id AND oim.meta_key = '_qty'
						INNER JOIN {$itemmeta} oim2 ON oi.order_item_id = oim2.order_item_id AND oim2.meta_key = '_product_id'
						INNER JOIN {$wpdb->posts} p ON oim2.meta_value = p.ID
						WHERE o.type = 'shop_order'
							AND o.status IN ( 'wc-completed', 'wc-processing', 'wc-on-hold' )
							AND o.date_created_gmt >= %s
							AND o.customer_id = %d
							AND p.post_status = 'publish'
						GROUP BY p.ID
						ORDER BY total_quantity DESC, order_count DESC
						LIMIT 5
					";
					$results = $wpdb->get_results( $wpdb->prepare( $query, $date_from, $customer_id ) );
				} else {
					// Query for top products ordered by this customer in the last 12 months
					$query = "
						SELECT
							p.ID as product_id,
							p.post_title as product_name,
							SUM(oim.meta_value) as total_quantity,
							COUNT(DISTINCT o.ID) as order_count,
							MAX(o.post_date) as last_ordered
						FROM {$wpdb->posts} o
						INNER JOIN {$items_table} oi ON o.ID = oi.order_id
						INNER JOIN {$itemmeta} oim ON oi.order_item_id = oim.order_item_id
						INNER JOIN {$itemmeta} oim2 ON oi.order_item_id = oim2.order_item_id
						INNER JOIN {$wpdb->posts} p ON oim2.meta_value = p.ID
						WHERE o.post_type = 'shop_order'
							AND o.post_status IN ('wc-completed', 'wc-processing', 'wc-on-hold')
							AND o.post_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
							AND o.post_author = %d
							AND oim.meta_key = '_qty'
							AND oim2.meta_key = '_product_id'
							AND p.post_status = 'publish'
						GROUP BY p.ID
						ORDER BY total_quantity DESC, order_count DESC
						LIMIT 5
					";
					$results = $wpdb->get_results( $wpdb->prepare( $query, $customer_id ) );
				}
				
				$top_products = array();
				foreach ( $results as $result ) {
					$product = wc_get_product( $result->product_id );
					if ( $product ) {
						$top_products[] = array(
							'id' => $result->product_id,
							'name' => $result->product_name,
							'sku' => $product->get_sku() ?: '-',
							'total_quantity' => $result->total_quantity,
							'order_count' => $result->order_count,
							'last_ordered' => $result->last_ordered,
						);
					}
				}
				
				// Cache for 24 hours
				set_transient( $cache_key, $top_products, DAY_IN_SECONDS );
			}
			?>
			
			<?php if ( ! empty( $top_products ) ) : ?>
				<div class="top-products-list">
					<?php foreach ( $top_products as $product ) : ?>
						<div class="product-item">
							<div class="product-info">
								<div class="product-name">
									<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $product['id'] . '&action=edit' ) ); ?>" target="_blank">
										<?php echo esc_html( $product['name'] ); ?>
									</a>
								</div>
								<div class="product-meta">
									<span class="sku"><?php printf( esc_html__( 'SKU: %s', 'b2b-sales-kit' ), esc_html( $product['sku'] ) ); ?></span>
									<span class="last-ordered"><?php printf( esc_html__( 'Last: %s', 'b2b-sales-kit' ), esc_html( human_time_diff( strtotime( $product['last_ordered'] ) ) . ' ago' ) ); ?></span>
								</div>
							</div>
							<div class="product-stats">
								<div class="quantity-stat">
									<span class="stat-number"><?php echo esc_html( number_format( $product['total_quantity'] ) ); ?></span>
									<span class="stat-label"><?php esc_html_e( 'Total Qty', 'b2b-sales-kit' ); ?></span>
								</div>
								<div class="orders-stat">
									<span class="stat-number"><?php echo esc_html( number_format( $product['order_count'] ) ); ?></span>
									<span class="stat-label"><?php esc_html_e( 'Orders', 'b2b-sales-kit' ); ?></span>
								</div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<div class="no-data-message">
					<?php esc_html_e( 'No product purchase history found for this customer.', 'b2b-sales-kit' ); ?>
				</div>
			<?php endif; ?>
			</div>
			
			<!-- Pricing & Rules Summary Widget -->
			<div class="dashboard-widget">
			<div class="widget-header">
				<h4><?php esc_html_e( 'Pricing & Rules', 'b2b-sales-kit' ); ?></h4>
				<span class="dashicons dashicons-tag widget-icon"></span>
			</div>
			<div class="stats-grid">
				<div class="stat-box">
					<span class="stat-number"><?php echo esc_html( number_format( $pricing_rules_count ) ); ?></span>
					<span class="stat-label"><?php esc_html_e( 'Active Rules', 'b2b-sales-kit' ); ?></span>
				</div>
				<div class="stat-box">
					<span class="stat-number"><?php echo esc_html( number_format( $purchase_lists_count ) ); ?></span>
					<span class="stat-label"><?php esc_html_e( 'Purchase Lists', 'b2b-sales-kit' ); ?></span>
				</div>
			</div>
			<div class="quick-actions-grid" style="margin-top: 15px;">
				<a href="#tab-pricing" class="button button-secondary quick-action-btn tab-switch-btn" data-tab="pricing">
					<span class="dashicons dashicons-tag"></span>
					<?php esc_html_e( 'Manage Pricing', 'b2b-sales-kit' ); ?>
				</a>
				<a href="#tab-purchase-lists" class="button button-secondary quick-action-btn tab-switch-btn" data-tab="purchase-lists">
					<span class="dashicons dashicons-list-view"></span>
					<?php esc_html_e( 'View Lists', 'b2b-sales-kit' ); ?>
				</a>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX handler to load quick customer cards for landing page.
	 */
	public function ajax_load_quick_customer_cards() {
		if ( ! check_ajax_referer( 'b2bsk_customers', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ), 403 );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'b2b-sales-kit' ) ) );
		}

		global $wpdb;

		$current_user_id = get_current_user_id();
		$cards = array();
		$shown_ids = array();

		// === PRIORITY 1: Favorite customers (pinned by admin) ===
		$favorite_customers = get_user_meta( $current_user_id, '_b2bsk_favorite_customers', true );
		$favorite_customers = is_array( $favorite_customers ) ? $favorite_customers : array();

		foreach ( $favorite_customers as $customer_id ) {
			$user = get_userdata( $customer_id );
			if ( $user ) {
				$group_id = get_user_meta( $customer_id, '_b2bsk_group_id', true );
				$group_name = '';
				if ( $group_id ) {
					$group_post = get_post( $group_id );
					$group_name = $group_post ? $group_post->post_title : '';
				}

				$cards[] = array(
					'id'          => $customer_id,
					'name'        => $user->display_name ?: $user->user_login,
					'email'       => $user->user_email,
					'group'       => $group_name,
					'type'        => 'favorite',
					'label'       => __( 'Favorite', 'b2b-sales-kit' ),
					'is_favorite' => true,
				);
				$shown_ids[] = $customer_id;
			}
		}

		// === PRIORITY 2: Recent selections (from user meta) ===
		$recent_selections = get_user_meta( $current_user_id, '_b2bsk_recent_customers', true );
		$recent_selections = is_array( $recent_selections ) ? array_slice( $recent_selections, 0, 3 ) : array();

		foreach ( $recent_selections as $customer_id ) {
			if ( in_array( $customer_id, $shown_ids ) ) {
				continue; // Skip if already shown as favorite
			}
			$user = get_userdata( $customer_id );
			if ( $user ) {
				$group_id = get_user_meta( $customer_id, '_b2bsk_group_id', true );
				$group_name = '';
				if ( $group_id ) {
					$group_post = get_post( $group_id );
					$group_name = $group_post ? $group_post->post_title : '';
				}

				$cards[] = array(
					'id'          => $customer_id,
					'name'        => $user->display_name ?: $user->user_login,
					'email'       => $user->user_email,
					'group'       => $group_name,
					'type'        => 'recent',
					'label'       => __( 'Recently Viewed', 'b2b-sales-kit' ),
					'is_favorite' => in_array( $customer_id, $favorite_customers ),
				);
				$shown_ids[] = $customer_id;
			}
		}

		// === PRIORITY 3: High-value B2B customers (extended to 180 days) ===
		$date_from = gmdate( 'Y-m-d', strtotime( '-180 days' ) );
		$date_to   = gmdate( 'Y-m-d' );
		$high_value_rows = \B2BSalesKit\Core\B2BSK_Order_Query::top_b2b_customers( $date_from, $date_to, 0, 10 );

		foreach ( $high_value_rows as $row ) {
			$customer_id = (int) ( $row['user_id'] ?? 0 );
			if ( ! $customer_id || in_array( $customer_id, $shown_ids, true ) ) {
				continue;
			}
			if ( (float) ( $row['total_spent'] ?? 0 ) <= 0 ) {
				continue;
			}
			$user = get_userdata( $customer_id );
			if ( ! $user ) {
				continue;
			}
			// Prefer B2B users for this card type.
			if ( get_user_meta( $customer_id, '_b2bsk_is_b2b', true ) !== 'yes' ) {
				continue;
			}

			$group_id   = get_user_meta( $customer_id, '_b2bsk_group_id', true );
			$group_name = '';
			if ( $group_id ) {
				$group_post = get_post( $group_id );
				$group_name = $group_post ? $group_post->post_title : '';
			}

			$cards[] = array(
				'id'          => $customer_id,
				'name'        => $user->display_name ?: $user->user_login,
				'email'       => $user->user_email,
				'group'       => $group_name,
				'type'        => 'high_value',
				'label'       => __( 'High Value', 'b2b-sales-kit' ),
				'total_spent' => wc_price( $row['total_spent'] ),
				'order_count' => $row['order_count'],
				'is_favorite' => in_array( $customer_id, $favorite_customers, true ),
			);
			$shown_ids[] = $customer_id;
			if ( count( array_filter( $cards, function( $c ) { return ( $c['type'] ?? '' ) === 'high_value'; } ) ) >= 3 ) {
				break;
			}
		}

		// === PRIORITY 4: New B2B signups (extended to 90 days) ===
		$exclude_str = empty( $shown_ids ) ? '0' : implode( ',', array_map( 'intval', $shown_ids ) );
		$new_signups_query = "
			SELECT u.ID as customer_id, u.display_name, u.user_email, u.user_registered
			FROM {$wpdb->users} u
			INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id AND um.meta_key = '_b2bsk_is_b2b' AND um.meta_value = 'yes'
			LEFT JOIN {$wpdb->posts} p ON u.ID = p.post_author AND p.post_type = 'shop_order'
			WHERE u.user_registered >= DATE_SUB(NOW(), INTERVAL 90 DAY)
				AND p.ID IS NULL
				AND u.ID NOT IN ({$exclude_str})
			ORDER BY u.user_registered DESC
			LIMIT 2
		";

		$new_signups = $wpdb->get_results( $wpdb->prepare( $new_signups_query ) );

		foreach ( $new_signups as $customer ) {
			$group_id = get_user_meta( $customer->customer_id, '_b2bsk_group_id', true );
			$group_name = '';
			if ( $group_id ) {
				$group_post = get_post( $group_id );
				$group_name = $group_post ? $group_post->post_title : '';
			}

			$cards[] = array(
				'id'          => $customer->customer_id,
				'name'        => $customer->display_name ?: $customer->user_email,
				'email'       => $customer->user_email,
				'group'       => $group_name,
				'type'        => 'new',
				'label'       => __( 'New Signup', 'b2b-sales-kit' ),
				'registered'  => human_time_diff( strtotime( $customer->user_registered ) ) . ' ' . __( 'ago', 'b2b-sales-kit' ),
				'is_favorite' => in_array( $customer->customer_id, $favorite_customers ),
			);
			$shown_ids[] = $customer->customer_id;
		}

		// === FALLBACK: If still empty, get ANY B2B customers ===
		if ( empty( $cards ) ) {
			$exclude_str = '0';
			$fallback_query = "
				SELECT u.ID as customer_id, u.display_name, u.user_email
				FROM {$wpdb->users} u
				INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id AND um.meta_key = '_b2bsk_is_b2b' AND um.meta_value = 'yes'
				ORDER BY u.ID DESC
				LIMIT 6
			";

			$fallback_customers = $wpdb->get_results( $wpdb->prepare( $fallback_query ) );

			foreach ( $fallback_customers as $customer ) {
				$group_id = get_user_meta( $customer->customer_id, '_b2bsk_group_id', true );
				$group_name = '';
				if ( $group_id ) {
					$group_post = get_post( $group_id );
					$group_name = $group_post ? $group_post->post_title : '';
				}

				$cards[] = array(
					'id'          => $customer->customer_id,
					'name'        => $customer->display_name ?: $customer->user_email,
					'email'       => $customer->user_email,
					'group'       => $group_name,
					'type'        => 'b2b',
					'label'       => __( 'B2B Customer', 'b2b-sales-kit' ),
					'is_favorite' => in_array( $customer->customer_id, $favorite_customers ),
				);
			}
		}

		// === FALLBACK 2: If STILL empty, get ANY customers with orders ===
		if ( empty( $cards ) ) {
			if ( \B2BSalesKit\Core\B2BSK_Order_Query::is_hpos() ) {
				$orders_table = $wpdb->prefix . 'wc_orders';
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$fallback_query2 = "
					SELECT DISTINCT o.customer_id as customer_id
					FROM {$orders_table} o
					WHERE o.type = 'shop_order'
						AND o.status IN ('wc-completed', 'wc-processing', 'wc-on-hold')
						AND o.customer_id > 0
					ORDER BY o.date_created_gmt DESC
					LIMIT 6
				";
			} else {
				$fallback_query2 = "
					SELECT DISTINCT p.post_author as customer_id
					FROM {$wpdb->posts} p
					WHERE p.post_type = 'shop_order'
						AND p.post_status IN ('wc-completed', 'wc-processing', 'wc-on-hold')
						AND p.post_author > 0
					ORDER BY p.post_date DESC
					LIMIT 6
				";
			}

			$fallback_customers = $wpdb->get_results( $wpdb->prepare( $fallback_query2 ) );

			foreach ( $fallback_customers as $customer ) {
				$user = get_userdata( $customer->customer_id );
				if ( $user ) {
					$group_id = get_user_meta( $customer->customer_id, '_b2bsk_group_id', true );
					$group_name = '';
					if ( $group_id ) {
						$group_post = get_post( $group_id );
						$group_name = $group_post ? $group_post->post_title : '';
					}

					$cards[] = array(
						'id'          => $customer->customer_id,
						'name'        => $user->display_name ?: $user->user_login,
						'email'       => $user->user_email,
						'group'       => $group_name,
						'type'        => 'customer',
						'label'       => __( 'Customer', 'b2b-sales-kit' ),
						'is_favorite' => in_array( $customer->customer_id, $favorite_customers ),
					);
				}
			}
		}

		ob_start();
		$this->render_quick_customer_cards( $cards, $favorite_customers );
		$html = ob_get_clean();

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * Render quick customer cards HTML.
	 *
	 * @param array $cards            Array of customer card data.
	 * @param array $favorite_customers Array of favorite customer IDs.
	 */
	private function render_quick_customer_cards( $cards, $favorite_customers = array() ) {
		if ( empty( $cards ) ) {
			?>
			<div class="no-recent-customers">
				<p><?php esc_html_e( 'No recent customer activity found. Use the search bar above to find customers.', 'b2b-sales-kit' ); ?></p>
			</div>
			<?php
			return;
		}
		?>
		<div class="customer-cards-grid">
			<?php foreach ( $cards as $card ) : 
				$is_favorite = ! empty( $card['is_favorite'] );
			?>
				<div class="customer-card <?php echo $is_favorite ? 'is-favorite' : ''; ?>" data-customer-id="<?php echo esc_attr( $card['id'] ); ?>">
					<button type="button" class="favorite-toggle-btn" data-customer-id="<?php echo esc_attr( $card['id'] ); ?>" title="<?php echo $is_favorite ? esc_attr__( 'Remove from favorites', 'b2b-sales-kit' ) : esc_attr__( 'Add to favorites', 'b2b-sales-kit' ); ?>">
						<span class="dashicons <?php echo $is_favorite ? 'dashicons-star-filled' : 'dashicons-star-empty'; ?>"></span>
					</button>
					<div class="customer-card-header">
						<div class="customer-name"><?php echo esc_html( $card['name'] ); ?></div>
						<div class="customer-type-label <?php echo esc_attr( strtolower( str_replace( '_', '-', $card['type'] ) ) ); ?>">
							<?php echo esc_html( $card['label'] ); ?>
						</div>
					</div>
					<div class="customer-card-body">
						<div class="customer-email"><?php echo esc_html( $card['email'] ); ?></div>
						<?php if ( ! empty( $card['group'] ) ) : ?>
							<div class="customer-group"><?php echo esc_html( $card['group'] ); ?></div>
						<?php endif; ?>
						
						<?php if ( $card['type'] === 'high_value' ) : ?>
							<div class="customer-stats">
								<span class="stat"><?php echo wp_kses_post( $card['total_spent'] ); ?></span>
								<span class="stat-label"><?php printf( esc_html__( '%d orders', 'b2b-sales-kit' ), $card['order_count'] ); ?></span>
							</div>
						<?php elseif ( $card['type'] === 'new' ) : ?>
							<div class="customer-stats">
								<span class="stat-label"><?php echo esc_html( $card['registered'] ); ?></span>
							</div>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * AJAX handler to store recent customer selection for current admin.
	 */
	public function ajax_store_recent_customer() {
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'b2b-sales-kit' ) ) );
		}

		$customer_id = intval( $_POST['customer_id'] ?? 0 );
		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID.', 'b2b-sales-kit' ) ) );
		}

		$current_user_id = get_current_user_id();
		$recent_selections = get_user_meta( $current_user_id, '_b2bsk_recent_customers', true );
		$recent_selections = is_array( $recent_selections ) ? $recent_selections : array();

		// Remove the customer if it's already in the list
		$recent_selections = array_diff( $recent_selections, array( $customer_id ) );

		// Add to the beginning of the list
		array_unshift( $recent_selections, $customer_id );

		// Keep only the last 10 selections
		$recent_selections = array_slice( $recent_selections, 0, 10 );

		// Update user meta
		update_user_meta( $current_user_id, '_b2bsk_recent_customers', $recent_selections );

		wp_send_json_success();
	}

	/**
	 * AJAX handler to toggle favorite customer for current admin.
	 */
	public function ajax_toggle_favorite_customer() {
		if ( ! check_ajax_referer( 'b2bsk_customers', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ), 403 );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'b2b-sales-kit' ) ) );
		}

		$customer_id = intval( $_POST['customer_id'] ?? 0 );
		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID.', 'b2b-sales-kit' ) ) );
		}

		// Verify the customer exists
		$user = get_userdata( $customer_id );
		if ( ! $user ) {
			wp_send_json_error( array( 'message' => __( 'Customer not found.', 'b2b-sales-kit' ) ) );
		}

		$current_user_id = get_current_user_id();
		$favorites = get_user_meta( $current_user_id, '_b2bsk_favorite_customers', true );
		$favorites = is_array( $favorites ) ? $favorites : array();

		$is_favorite = in_array( $customer_id, $favorites );

		if ( $is_favorite ) {
			// Remove from favorites
			$favorites = array_diff( $favorites, array( $customer_id ) );
			$favorites = array_values( $favorites ); // Re-index array
			$action = 'removed';
		} else {
			// Add to favorites
			array_unshift( $favorites, $customer_id );
			$action = 'added';
		}

		// Update user meta
		update_user_meta( $current_user_id, '_b2bsk_favorite_customers', $favorites );

		wp_send_json_success( array(
			'action'      => $action,
			'is_favorite' => ! $is_favorite,
			'message'     => $action === 'added'
				? sprintf( __( '%s added to favorites.', 'b2b-sales-kit' ), $user->display_name ?: $user->user_login )
				: sprintf( __( '%s removed from favorites.', 'b2b-sales-kit' ), $user->display_name ?: $user->user_login ),
		) );
	}
	
	/**
	 * AJAX handler to get customer address data for editing.
	 */
	public function ajax_get_customer_address() {
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_get_address', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'b2b-sales-kit' ) ) );
		}

		$customer_id = intval( $_POST['customer_id'] ?? 0 );
		$address_type = sanitize_text_field( $_POST['address_type'] ?? '' );

		if ( ! $customer_id || ! in_array( $address_type, [ 'billing', 'shipping' ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid parameters.', 'b2b-sales-kit' ) ) );
		}

		// Get address data
		$address = array(
			'first_name' => get_user_meta( $customer_id, $address_type . '_first_name', true ),
			'last_name'  => get_user_meta( $customer_id, $address_type . '_last_name', true ),
			'company'    => get_user_meta( $customer_id, $address_type . '_company', true ),
			'address_1'  => get_user_meta( $customer_id, $address_type . '_address_1', true ),
			'address_2'  => get_user_meta( $customer_id, $address_type . '_address_2', true ),
			'city'       => get_user_meta( $customer_id, $address_type . '_city', true ),
			'state'      => get_user_meta( $customer_id, $address_type . '_state', true ),
			'postcode'   => get_user_meta( $customer_id, $address_type . '_postcode', true ),
			'country'    => get_user_meta( $customer_id, $address_type . '_country', true ),
		);

		wp_send_json_success( $address );
	}
	
	/**
	 * AJAX handler to update customer address.
	 */
	public function ajax_update_customer_address() {
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_update_address', 'address_nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'b2b-sales-kit' ) ) );
		}

		$customer_id = intval( $_POST['customer_id'] ?? 0 );
		$address_type = sanitize_text_field( $_POST['address_type'] ?? '' );

		if ( ! $customer_id || ! in_array( $address_type, [ 'billing', 'shipping' ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid parameters.', 'b2b-sales-kit' ) ) );
		}

		// Validate required fields
		$address_1 = sanitize_text_field( $_POST['address_1'] ?? '' );
		$city = sanitize_text_field( $_POST['city'] ?? '' );
		$country = sanitize_text_field( $_POST['country'] ?? '' );

		if ( empty( $address_1 ) || empty( $city ) || empty( $country ) ) {
			wp_send_json_error( array( 'message' => __( 'Please fill in all required fields (Address, City, Country).', 'b2b-sales-kit' ) ) );
		}

		// Validate country code
		$countries = WC()->countries->get_countries();
		if ( ! isset( $countries[ $country ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid country selected.', 'b2b-sales-kit' ) ) );
		}

		// Sanitize and update address fields
		$address_fields = array(
			'first_name' => sanitize_text_field( $_POST['first_name'] ?? '' ),
			'last_name'  => sanitize_text_field( $_POST['last_name'] ?? '' ),
			'company'    => sanitize_text_field( $_POST['company'] ?? '' ),
			'address_1'  => $address_1,
			'address_2'  => sanitize_text_field( $_POST['address_2'] ?? '' ),
			'city'       => $city,
			'state'      => sanitize_text_field( $_POST['state'] ?? '' ),
			'postcode'   => sanitize_text_field( $_POST['postcode'] ?? '' ),
			'country'    => $country,
		);

		// Update user meta
		foreach ( $address_fields as $field => $value ) {
			update_user_meta( $customer_id, $address_type . '_' . $field, $value );
		}

		// Log the action
		$user = get_userdata( $customer_id );
		$current_user = wp_get_current_user();
		
		// Add action hook for other plugins to use
		do_action( 'b2bsk_customer_address_updated', $customer_id, $address_type, $address_fields );

		wp_send_json_success( array( 
			'message' => sprintf( 
				__( '%s address updated successfully for %s.', 'b2b-sales-kit' ), 
				ucfirst( $address_type ),
				$user->display_name 
			) 
		) );
	}
}

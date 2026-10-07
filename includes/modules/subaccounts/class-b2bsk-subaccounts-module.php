<?php
/**
 * Subaccounts Module
 *
 * Handles subaccount functionality including My Account endpoints,
 * subaccount management, permissions, order approval, and account switching.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Subaccounts
 */

namespace B2BSalesKit\Modules\Subaccounts;

use B2BSalesKit\Core\B2BSK_Helper;
use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Subaccounts module class.
 */
class B2BSK_Subaccounts_Module implements B2BSK_Module_Interface {

	/**
	 * Parent-account enrollment service.
	 *
	 * @var B2BSK_Enrollment_Service|null
	 */
	private $enrollment_service;

	/**
	 * Initialize the subaccounts module.
	 */
	public function init() {
		// Check if groups module is active
		if ( ! $this->check_dependencies() ) {
			add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
			return; // Don't initialize if dependency missing
		}

		$this->init_hooks();

		// Parent enrollment is part of the subaccounts module so the same
		// parent ownership and eligibility rules apply to both flows.
		$this->enrollment_service = new B2BSK_Enrollment_Service();
		$this->enrollment_service->init();

		// Register with module manager
		add_action( 'b2bsk_register_modules', array( $this, 'register_with_manager' ) );
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// My Account endpoints
		add_action( 'init', array( $this, 'add_custom_endpoints' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_account_menu_items' ) );
		add_action( 'woocommerce_account_subaccounts_endpoint', array( $this, 'render_subaccounts_page' ) );
		add_action( 'woocommerce_account_subaccount_endpoint', array( $this, 'render_subaccount_page' ) );

		// AJAX handlers
		add_action( 'wp_ajax_b2b_sales_kit_create_subaccount', array( $this, 'ajax_create_subaccount' ) );
		add_action( 'wp_ajax_b2b_sales_kit_update_subaccount', array( $this, 'ajax_update_subaccount' ) );
		add_action( 'wp_ajax_b2b_sales_kit_delete_subaccount', array( $this, 'ajax_delete_subaccount' ) );
		add_action( 'wp_ajax_b2b_sales_kit_login_subaccount', array( $this, 'ajax_login_subaccount' ) );
		add_action( 'wp_ajax_b2b_sales_kit_switch_back', array( $this, 'ajax_switch_back' ) );

		// Order handling
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'handle_subaccount_order' ), 10, 3 );
		add_filter( 'woocommerce_order_status_pending', array( $this, 'maybe_set_pending_approval' ) );

		// Capability filters
		add_filter( 'user_has_cap', array( $this, 'subaccount_capabilities' ), 10, 4 );

		// Frontend switch back bar
		add_action( 'wp_footer', array( $this, 'render_switch_back_bar' ) );

		// Scripts and styles
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );

		// My Account tab restrictions
		add_filter( 'woocommerce_account_menu_items', array( $this, 'filter_subaccount_menu_items' ), 20 );

		// Order query modifications for subaccounts. WooCommerce applies this as a filter.
		add_filter( 'woocommerce_my_account_my_orders_query', array( $this, 'modify_orders_query' ) );
		
		// Dashboard integration
		add_action( 'b2bsk_dashboard_sidebar_account', array( $this, 'render_manage_team_button' ), 10 );
		add_action( 'b2bsk_dashboard_widgets_main', array( $this, 'render_actionable_items_widget' ), 10 );
	}

	/**
	 * Add custom My Account endpoints.
	 */
	public function add_custom_endpoints() {
		add_rewrite_endpoint( 'subaccounts', EP_PAGES );
		add_rewrite_endpoint( 'subaccount', EP_PAGES );
	}

	/**
	 * Add account menu items.
	 *
	 * @param array $menu_items Existing menu items.
	 * @return array Modified menu items.
	 */
	public function add_account_menu_items( $menu_items ) {
		// Check dependencies before proceeding
		if ( ! $this->check_dependencies() ) {
			return $menu_items;
		}

		$user_id = get_current_user_id();
		
		// Only show for main B2B accounts
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$helper = b2bsk()->get_core()->get_helper();
			if ( $helper->is_b2b_user( $user_id ) && ! $helper->is_subaccount( $user_id ) ) {
				$new_items = array();
				
				foreach ( $menu_items as $key => $item ) {
					$new_items[ $key ] = $item;
					
					// Add subaccounts after orders
					if ( 'orders' === $key ) {
						$new_items['subaccounts'] = __( 'Subaccounts', 'b2b-sales-kit' );
					}
				}
				
				return $new_items;
			}
		}
		
		return $menu_items;
	}

	/**
	 * Render subaccounts page.
	 */
	public function render_subaccounts_page() {
		$user_id = get_current_user_id();
		
		// Get subaccounts
		$subaccounts = get_users( array(
			'meta_key'   => '_b2bsk_parent_account_id',
			'meta_value' => $user_id,
			'orderby'    => 'display_name',
			'order'      => 'ASC',
		) );

		?>
		<div class="b2bsk-subaccounts">
			<h3><?php esc_html_e( 'Manage Subaccounts', 'b2b-sales-kit' ); ?></h3>

			<?php if ( $this->enrollment_service ) : ?>
				<?php $this->enrollment_service->render_parent_controls( $user_id ); ?>
			<?php endif; ?>
			
			<div class="b2bsk-subaccounts-actions">
				<button id="add-subaccount-btn" class="button button-primary"><?php esc_html_e( 'Add New Subaccount', 'b2b-sales-kit' ); ?></button>
			</div>

			<?php if ( ! empty( $subaccounts ) ) : ?>
				<table class="shop_table shop_table_responsive b2bsk-subaccounts-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Name', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Email', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Job Title', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Approval', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Permissions', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $subaccounts as $subaccount ) : ?>
							<tr data-subaccount-id="<?php echo esc_attr( $subaccount->ID ); ?>">
								<td data-title="<?php esc_attr_e( 'Name', 'b2b-sales-kit' ); ?>">
									<?php echo esc_html( $subaccount->display_name ); ?>
								</td>
								<td data-title="<?php esc_attr_e( 'Email', 'b2b-sales-kit' ); ?>">
									<?php echo esc_html( $subaccount->user_email ); ?>
								</td>
								<td data-title="<?php esc_attr_e( 'Job Title', 'b2b-sales-kit' ); ?>">
									<?php echo esc_html( get_user_meta( $subaccount->ID, '_b2bsk_job_title', true ) ); ?>
								</td>
								<td data-title="<?php esc_attr_e( 'Approval', 'b2b-sales-kit' ); ?>">
									<?php $approval_status = get_user_meta( $subaccount->ID, '_b2bsk_account_approved', true ); ?>
									<strong><?php echo esc_html( 'pending' === $approval_status ? __( 'Pending', 'b2b-sales-kit' ) : ( 'no' === $approval_status ? __( 'Rejected', 'b2b-sales-kit' ) : __( 'Approved', 'b2b-sales-kit' ) ) ); ?></strong>
									<?php if ( 'pending' === $approval_status ) : ?>
										<br><button type="button" class="button button-small b2bsk-approve-child" data-child-id="<?php echo esc_attr( $subaccount->ID ); ?>"><?php esc_html_e( 'Approve', 'b2b-sales-kit' ); ?></button>
										<button type="button" class="button button-small b2bsk-reject-child" data-child-id="<?php echo esc_attr( $subaccount->ID ); ?>"><?php esc_html_e( 'Reject', 'b2b-sales-kit' ); ?></button>
									<?php endif; ?>
								</td>
								<td data-title="<?php esc_attr_e( 'Permissions', 'b2b-sales-kit' ); ?>">
									<?php
									$permissions = array();
									$permission_labels = array(
										'buy' => __( 'Buy', 'b2b-sales-kit' ),
										'buy_approval' => __( 'Needs Approval', 'b2b-sales-kit' ),
										'view_orders' => __( 'View Orders', 'b2b-sales-kit' ),
										'view_offers' => __( 'View Offers', 'b2b-sales-kit' ),
											'view_lists' => __( 'View Lists', 'b2b-sales-kit' ),
									);
									
									foreach ( $permission_labels as $key => $label ) {
										if ( 'yes' === get_user_meta( $subaccount->ID, '_b2bsk_account_permission_' . $key, true ) ) {
											$permissions[] = $label;
										}
									}
									
									echo esc_html( implode( ', ', $permissions ) );
									?>
								</td>
								<td data-title="<?php esc_attr_e( 'Actions', 'b2b-sales-kit' ); ?>">
									<div class="b2bsk-subaccount-actions">
										<button class="button edit-subaccount" data-subaccount-id="<?php echo esc_attr( $subaccount->ID ); ?>"><?php esc_html_e( 'Edit', 'b2b-sales-kit' ); ?></button>
										<button class="button login-as-subaccount" data-subaccount-id="<?php echo esc_attr( $subaccount->ID ); ?>"><?php esc_html_e( 'Login As', 'b2b-sales-kit' ); ?></button>
										<button class="button delete-subaccount" data-subaccount-id="<?php echo esc_attr( $subaccount->ID ); ?>"><?php esc_html_e( 'Delete', 'b2b-sales-kit' ); ?></button>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p><?php esc_html_e( 'You haven\'t created any subaccounts yet.', 'b2b-sales-kit' ); ?></p>
			<?php endif; ?>

			<!-- Add/Edit Subaccount Modal -->
			<div id="subaccount-modal" class="b2bsk-modal" style="display: none;">
				<div class="b2bsk-modal-content">
					<div class="b2bsk-modal-header">
						<h4 id="modal-title"><?php esc_html_e( 'Add New Subaccount', 'b2b-sales-kit' ); ?></h4>
						<span class="b2bsk-modal-close">&times;</span>
					</div>
					<div class="b2bsk-modal-body">
						<form id="subaccount-form">
							<input type="hidden" id="subaccount-id" name="subaccount_id" value="">
							
							<div class="form-row">
								<label for="subaccount-email"><?php esc_html_e( 'Email', 'b2b-sales-kit' ); ?> <span class="required">*</span></label>
								<input type="email" id="subaccount-email" name="email" required>
							</div>
							
							<div class="form-row">
								<label for="subaccount-username"><?php esc_html_e( 'Username', 'b2b-sales-kit' ); ?></label>
								<input type="text" id="subaccount-username" name="username" placeholder="<?php esc_attr_e( 'Auto-generated if empty', 'b2b-sales-kit' ); ?>">
							</div>
							
							<div class="form-row">
								<label for="subaccount-password"><?php esc_html_e( 'Password', 'b2b-sales-kit' ); ?> <span class="required">*</span></label>
								<input type="password" id="subaccount-password" name="password" required>
							</div>
							
							<div class="form-row">
								<label for="subaccount-first-name"><?php esc_html_e( 'First Name', 'b2b-sales-kit' ); ?> <span class="required">*</span></label>
								<input type="text" id="subaccount-first-name" name="first_name" required>
							</div>
							
							<div class="form-row">
								<label for="subaccount-last-name"><?php esc_html_e( 'Last Name', 'b2b-sales-kit' ); ?> <span class="required">*</span></label>
								<input type="text" id="subaccount-last-name" name="last_name" required>
							</div>
							
							<div class="form-row">
								<label for="subaccount-job-title"><?php esc_html_e( 'Job Title', 'b2b-sales-kit' ); ?></label>
								<input type="text" id="subaccount-job-title" name="job_title">
							</div>
							
							<div class="form-row">
								<label for="subaccount-phone"><?php esc_html_e( 'Phone', 'b2b-sales-kit' ); ?></label>
								<input type="tel" id="subaccount-phone" name="phone">
							</div>
							
							<div class="form-row">
								<label><?php esc_html_e( 'Permissions', 'b2b-sales-kit' ); ?></label>
								<div class="permissions-checkboxes">
									<label><input type="checkbox" name="permissions[buy]" value="yes"> <?php esc_html_e( 'Can place orders', 'b2b-sales-kit' ); ?></label>
									<label><input type="checkbox" name="permissions[buy_approval]" value="yes"> <?php esc_html_e( 'Orders require parent approval', 'b2b-sales-kit' ); ?></label>
									<label><input type="checkbox" name="permissions[view_orders]" value="yes"> <?php esc_html_e( 'Can view all company orders', 'b2b-sales-kit' ); ?></label>
									<label><input type="checkbox" name="permissions[view_offers]" value="yes"> <?php esc_html_e( 'Can view offers', 'b2b-sales-kit' ); ?></label>
									<label><input type="checkbox" name="permissions[view_lists]" value="yes"> <?php esc_html_e( 'Can view lists', 'b2b-sales-kit' ); ?></label>
								</div>
							</div>
						</form>
					</div>
					<div class="b2bsk-modal-footer">
						<button type="button" class="button" id="cancel-subaccount"><?php esc_html_e( 'Cancel', 'b2b-sales-kit' ); ?></button>
						<button type="button" class="button button-primary" id="save-subaccount"><?php esc_html_e( 'Save Subaccount', 'b2b-sales-kit' ); ?></button>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render individual subaccount page.
	 */
	public function render_subaccount_page() {
		$user_id = get_current_user_id();
		
		// Check if user is a subaccount
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$helper = b2bsk()->get_core()->get_helper();
			if ( ! $helper->is_subaccount( $user_id ) ) {
				wc_add_notice( __( 'Access denied.', 'b2b-sales-kit' ), 'error' );
				return;
			}
		}

		$parent_id = get_user_meta( $user_id, '_b2bsk_parent_account_id', true );
		$parent_user = get_user_by( 'ID', $parent_id );

		?>
		<div class="b2bsk-subaccount-info">
			<h3><?php esc_html_e( 'Subaccount Information', 'b2b-sales-kit' ); ?></h3>
			
			<?php if ( $parent_user ) : ?>
				<p>
					<?php
					printf(
						/* translators: %s: parent account name */
						__( 'This is a subaccount of %s', 'b2b-sales-kit' ),
						'<strong>' . esc_html( $parent_user->display_name ) . '</strong>'
					);
					?>
				</p>
				
				<?php
				// Show parent's group
				$parent_group_id = get_user_meta( $parent_id, '_b2bsk_customergroup', true );
				if ( $parent_group_id ) {
					$parent_group = get_post( $parent_group_id );
					if ( $parent_group ) {
						echo '<p><strong>' . esc_html__( 'Parent Account Group:', 'b2b-sales-kit' ) . '</strong> ' . esc_html( $parent_group->post_title ) . '</p>';
					}
				}
				?>
				
				<h4><?php esc_html_e( 'Your Permissions', 'b2b-sales-kit' ); ?></h4>
				<ul>
					<?php
					$permissions = array(
						'buy' => __( 'Can place orders', 'b2b-sales-kit' ),
						'buy_approval' => __( 'Orders require parent approval', 'b2b-sales-kit' ),
						'view_orders' => __( 'Can view all company orders', 'b2b-sales-kit' ),
						'view_offers' => __( 'Can view offers', 'b2b-sales-kit' ),
						'view_lists' => __( 'Can view lists', 'b2b-sales-kit' ),
					);
					
					foreach ( $permissions as $key => $label ) {
						if ( 'yes' === get_user_meta( $user_id, '_b2bsk_account_permission_' . $key, true ) ) {
							echo '<li>' . esc_html( $label ) . '</li>';
						}
					}
					?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Create subaccount via AJAX.
	 */
	public function ajax_create_subaccount() {
		check_ajax_referer( 'b2bsk_subaccounts', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ), 403 );
		}

		$parent_id = get_current_user_id();
		
		// Validate parent account
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$helper = b2bsk()->get_core()->get_helper();
			if ( ! $helper->is_b2b_user( $parent_id ) || $helper->is_subaccount( $parent_id ) ) {
				wp_send_json_error( __( 'Only main B2B accounts can create subaccounts.', 'b2b-sales-kit' ) );
			}
		}

		// Sanitize and validate input
		$email = sanitize_email( $_POST['email'] ?? '' );
		$username = sanitize_user( $_POST['username'] ?? '' );
		$password = $_POST['password'] ?? '';
		$first_name = sanitize_text_field( $_POST['first_name'] ?? '' );
		$last_name = sanitize_text_field( $_POST['last_name'] ?? '' );
		$job_title = sanitize_text_field( $_POST['job_title'] ?? '' );
		$phone = sanitize_text_field( $_POST['phone'] ?? '' );
		$permissions = $_POST['permissions'] ?? array();

		// Validate required fields
		if ( empty( $email ) || empty( $password ) || empty( $first_name ) || empty( $last_name ) ) {
			wp_send_json_error( __( 'Please fill in all required fields.', 'b2b-sales-kit' ) );
		}

		// Generate username if not provided
		if ( empty( $username ) ) {
			$username = sanitize_user( $first_name . '.' . $last_name );
			$username = strtolower( $username );
			
			// Ensure username is unique
			$counter = 1;
			$original_username = $username;
			while ( username_exists( $username ) ) {
				$username = $original_username . $counter;
				$counter++;
			}
		}

		// Check if username or email already exists
		if ( username_exists( $username ) ) {
			wp_send_json_error( __( 'Username already exists.', 'b2b-sales-kit' ) );
		}

		if ( email_exists( $email ) ) {
			wp_send_json_error( __( 'Email already exists.', 'b2b-sales-kit' ) );
		}

		// Direct creation remains available to an authenticated parent for legacy
		// team-member workflows, but it must respect the same account cap as
		// enrollment-created children.
		$registration_settings = get_option( 'b2bsk_registration_settings', array() );
		$max_children = max( 1, absint( $registration_settings['enrollment_max_active_children_per_parent'] ?? 100 ) );
		if ( $this->count_children( $parent_id, false ) >= $max_children ) {
			wp_send_json_error( __( 'Your account has reached its child-account limit.', 'b2b-sales-kit' ) );
		}

		// Create the user
		$user_id = wc_create_new_customer( $email, $username, $password );

		if ( is_wp_error( $user_id ) ) {
			wp_send_json_error( $user_id->get_error_message() );
		}

		// Set user meta
		update_user_meta( $user_id, 'first_name', $first_name );
		update_user_meta( $user_id, 'last_name', $last_name );
		update_user_meta( $user_id, '_b2bsk_job_title', $job_title );
		update_user_meta( $user_id, 'billing_phone', $phone );
		update_user_meta( $user_id, '_b2bsk_account_type', 'subaccount' );
		update_user_meta( $user_id, '_b2bsk_parent_account_id', $parent_id );
		update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );
		update_user_meta( $user_id, '_b2bsk_account_approved', 'yes' );

		// Copy billing and shipping info from parent
		$parent_user = get_user_by( 'ID', $parent_id );
		$billing_fields = array( 'company', 'address_1', 'address_2', 'city', 'postcode', 'country', 'state' );
		$shipping_fields = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'postcode', 'country', 'state' );

		foreach ( $billing_fields as $field ) {
			$value = get_user_meta( $parent_id, 'billing_' . $field, true );
			if ( $value ) {
				update_user_meta( $user_id, 'billing_' . $field, $value );
			}
		}

		foreach ( $shipping_fields as $field ) {
			$value = get_user_meta( $parent_id, 'shipping_' . $field, true );
			if ( $value ) {
				update_user_meta( $user_id, 'shipping_' . $field, $value );
			}
		}

		// Set subaccount permissions
		$permission_keys = array( 'buy', 'buy_approval', 'view_orders', 'view_offers', 'view_lists' );
		foreach ( $permission_keys as $key ) {
			$value = isset( $permissions[ $key ] ) ? 'yes' : 'no';
			update_user_meta( $user_id, '_b2bsk_account_permission_' . $key, $value );
		}

		$parent_group_id = B2BSK_Helper::get_user_group( $parent_id );
		if ( $parent_group_id && 'b2c' !== $parent_group_id ) {
			update_user_meta( $user_id, '_b2bsk_group_id', absint( $parent_group_id ) );
			update_user_meta( $user_id, '_b2bsk_customergroup', absint( $parent_group_id ) );
		}
		do_action( 'b2bsk_subaccount_created', $user_id, $parent_id );

		wp_send_json_success( array(
			'message' => __( 'Subaccount created successfully.', 'b2b-sales-kit' ),
			'user_id' => $user_id,
		) );
	}

	/**
	 * Update subaccount via AJAX.
	 */
	public function ajax_update_subaccount() {
		check_ajax_referer( 'b2bsk_subaccounts', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ), 403 );
		}

		$parent_id = get_current_user_id();
		$subaccount_id = intval( $_POST['subaccount_id'] ?? 0 );

		// Verify subaccount belongs to parent
		$subaccount_parent = intval( get_user_meta( $subaccount_id, '_b2bsk_parent_account_id', true ) );
		if ( ! $parent_id || $subaccount_parent !== $parent_id ) {
			wp_send_json_error( __( 'You can only edit your own subaccounts.', 'b2b-sales-kit' ) );
		}

		// Sanitize input
		$first_name = sanitize_text_field( $_POST['first_name'] ?? '' );
		$last_name = sanitize_text_field( $_POST['last_name'] ?? '' );
		$job_title = sanitize_text_field( $_POST['job_title'] ?? '' );
		$phone = sanitize_text_field( $_POST['phone'] ?? '' );
		$permissions = $_POST['permissions'] ?? array();

		// Update user meta
		update_user_meta( $subaccount_id, 'first_name', $first_name );
		update_user_meta( $subaccount_id, 'last_name', $last_name );
		update_user_meta( $subaccount_id, '_b2bsk_job_title', $job_title );
		update_user_meta( $subaccount_id, 'billing_phone', $phone );

		// Update permissions
		$permission_keys = array( 'buy', 'buy_approval', 'view_orders', 'view_offers', 'view_lists' );
		foreach ( $permission_keys as $key ) {
			$value = isset( $permissions[ $key ] ) ? 'yes' : 'no';
			update_user_meta( $subaccount_id, '_b2bsk_account_permission_' . $key, $value );
		}

		wp_send_json_success( array(
			'message' => __( 'Subaccount updated successfully.', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * Delete subaccount via AJAX.
	 */
	public function ajax_delete_subaccount() {
		check_ajax_referer( 'b2bsk_subaccounts', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ), 403 );
		}

		$parent_id = get_current_user_id();
		$subaccount_id = intval( $_POST['subaccount_id'] ?? 0 );

		// Verify subaccount belongs to parent
		$subaccount_parent = intval( get_user_meta( $subaccount_id, '_b2bsk_parent_account_id', true ) );
		if ( ! $parent_id || $subaccount_parent !== $parent_id ) {
			wp_send_json_error( __( 'You can only delete your own subaccounts.', 'b2b-sales-kit' ) );
		}

		// Check if subaccount has orders
		$orders = wc_get_orders( array(
			'customer_id' => $subaccount_id,
			'limit'       => 1,
		) );

		if ( ! empty( $orders ) ) {
			// Reassign orders to parent in pages (never unbounded load).
			$page     = 1;
			$per_page = 50;
			do {
				$batch = wc_get_orders( array(
					'customer_id' => $subaccount_id,
					'limit'       => $per_page,
					'page'        => $page,
					'return'      => 'objects',
				) );
				foreach ( $batch as $order ) {
					$order->set_customer_id( $parent_id );
					$order->save();
				}
				$page++;
			} while ( count( $batch ) === $per_page );
		}

		// Delete the user
		if ( ! wp_delete_user( $subaccount_id ) ) {
			wp_send_json_error( __( 'Failed to delete subaccount.', 'b2b-sales-kit' ) );
		}

		wp_send_json_success( array(
			'message' => __( 'Subaccount deleted successfully.', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * Login as subaccount via AJAX.
	 */
	public function ajax_login_subaccount() {
		check_ajax_referer( 'b2bsk_subaccounts', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ), 403 );
		}

		$parent_id = get_current_user_id();
		$subaccount_id = intval( $_POST['subaccount_id'] ?? 0 );

		// Verify subaccount belongs to parent
		$subaccount_parent = intval( get_user_meta( $subaccount_id, '_b2bsk_parent_account_id', true ) );
		if ( ! $parent_id || $subaccount_parent !== $parent_id ) {
			wp_send_json_error( __( 'You can only login as your own subaccounts.', 'b2b-sales-kit' ) );
		}

		// Store original user ID in session
		if ( ! session_id() && ! headers_sent() ) {
			session_start();
		}
		if ( session_id() && ! headers_sent() ) {
			session_regenerate_id( true );
		}
		$_SESSION['b2bsk_original_user_id'] = $parent_id;
		$_SESSION['b2bsk_impersonated_child_id'] = $subaccount_id;

		// Set auth cookie for subaccount
		wp_set_auth_cookie( $subaccount_id, true );

		wp_send_json_success( array(
			'message' => __( 'Successfully logged in as subaccount.', 'b2b-sales-kit' ),
			'redirect' => wc_get_account_endpoint_url( 'dashboard' ),
		) );
	}

	/**
	 * Switch back to parent account via AJAX.
	 */
	public function ajax_switch_back() {
		check_ajax_referer( 'b2bsk_switch_back', 'nonce' );

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ), 403 );
		}

		if ( ! session_id() && ! headers_sent() ) {
			session_start();
		}

		$original_user_id = absint( $_SESSION['b2bsk_original_user_id'] ?? 0 );
		$impersonated_child_id = absint( $_SESSION['b2bsk_impersonated_child_id'] ?? 0 );
		$current_user_id = get_current_user_id();

		if ( ! $original_user_id || ! $impersonated_child_id || $current_user_id !== $impersonated_child_id || 'subaccount' !== get_user_meta( $current_user_id, '_b2bsk_account_type', true ) || $original_user_id !== absint( get_user_meta( $current_user_id, '_b2bsk_parent_account_id', true ) ) ) {
			wp_send_json_error( __( 'No valid parent account switch was found.', 'b2b-sales-kit' ) );
		}

		// Regenerate the session before restoring the parent identity.
		if ( session_id() && ! headers_sent() ) {
			session_regenerate_id( true );
		}

		// Set auth cookie for parent account
		wp_set_auth_cookie( $original_user_id, true );

		// Clear session data
		unset( $_SESSION['b2bsk_original_user_id'], $_SESSION['b2bsk_impersonated_child_id'] );

		wp_send_json_success( array(
			'message' => __( 'Successfully switched back to parent account.', 'b2b-sales-kit' ),
			'redirect' => wc_get_account_endpoint_url( 'subaccounts' ),
		) );
	}

	/**
	 * Handle subaccount orders.
	 *
	 * @param int   $order_id Order ID.
	 * @param array $posted_data Posted data.
	 * @param WC_Order $order Order object.
	 */
	public function handle_subaccount_order( $order_id, $posted_data, $order ) {
		$customer_id = $order->get_customer_id();
		
		if ( ! $customer_id ) {
			return;
		}

		// Check if customer is a subaccount
		$account_type = get_user_meta( $customer_id, '_b2bsk_account_type', true );
		if ( 'subaccount' !== $account_type ) {
			return;
		}

		// Check if orders require approval
		$needs_approval = get_user_meta( $customer_id, '_b2bsk_account_permission_buy_approval', true );
		if ( 'yes' === $needs_approval ) {
			$order->update_status( 'pending-approval', __( 'Order placed by subaccount - requires parent approval.', 'b2b-sales-kit' ) );

			// Send notification to parent account
			$parent_id = get_user_meta( $customer_id, '_b2bsk_parent_account_id', true );
			if ( $parent_id ) {
				$parent_user = get_user_by( 'ID', $parent_id );
				$subaccount_user = get_user_by( 'ID', $customer_id );
				
				if ( $parent_user && $subaccount_user ) {
					// Send email notification (would need email template)
					do_action( 'b2bsk_subaccount_order_needs_approval', $order, $parent_user, $subaccount_user );
				}
			}
		}
	}

	/**
	 * Maybe set order to pending approval status.
	 *
	 * @param string $status Order status.
	 * @return string Modified status.
	 */
	public function maybe_set_pending_approval( $status ) {
		// This would be called when order status is being set
		// Implementation depends on order flow requirements
		return $status;
	}

	/**
	 * Filter subaccount capabilities.
	 *
	 * @param array $allcaps All capabilities.
	 * @param array $caps    Requested capabilities.
	 * @param array $args    Capability arguments.
	 * @param WP_User $user  User object.
	 * @return array Modified capabilities.
	 */
	public function subaccount_capabilities( $allcaps, $caps, $args, $user ) {
		$account_type = get_user_meta( $user->ID, '_b2bsk_account_type', true );
		
		if ( 'subaccount' !== $account_type ) {
			return $allcaps;
		}

		$parent_id = absint( get_user_meta( $user->ID, '_b2bsk_parent_account_id', true ) );
		
		// Organization-wide child order visibility is explicit and view-only.
		// Never grant edit_shop_order to a child account through this filter.
		if ( in_array( 'view_order', $caps, true ) && isset( $args[2] ) ) {
			$order = wc_get_order( absint( $args[2] ) );
			if ( $order ) {
				$order_customer_id = absint( $order->get_customer_id() );
				$order_parent_id   = absint( get_user_meta( $order_customer_id, '_b2bsk_parent_account_id', true ) );
				$is_own_order      = $user->ID === $order_customer_id;
				$can_view_company   = 'yes' === get_user_meta( $user->ID, '_b2bsk_account_permission_view_orders', true ) && ( $parent_id === $order_customer_id || $parent_id === $order_parent_id );
				if ( $is_own_order || $can_view_company ) {
					$allcaps['view_order'] = true;
				}
			}
		}

		return $allcaps;
	}

	/**
	 * Render switch back bar.
	 */
	public function render_switch_back_bar() {
		if ( ! is_user_logged_in() ) {
			return;
		}

		if ( ! session_id() && ! headers_sent() ) {
			session_start();
		}

		$original_user_id = $_SESSION['b2bsk_original_user_id'] ?? 0;
		
		if ( ! $original_user_id ) {
			return;
		}

		$original_user = get_user_by( 'ID', $original_user_id );
		if ( ! $original_user ) {
			return;
		}

		?>
		<div id="b2bsk-switch-back-bar" style="position: fixed; top: 0; left: 0; right: 0; background: #0073aa; color: white; padding: 10px 20px; text-align: center; z-index: 99999;">
			<span>
				<?php
				printf(
					/* translators: %s: parent account name */
					__( 'You are currently logged in as a subaccount. Switch back to %s', 'b2b-sales-kit' ),
					'<strong>' . esc_html( $original_user->display_name ) . '</strong>'
				);
				?>
			</span>
			<button id="b2bsk-switch-back-btn" style="background: white; color: #0073aa; border: none; padding: 5px 15px; margin-left: 15px; cursor: pointer;">
				<?php esc_html_e( 'Switch Back', 'b2b-sales-kit' ); ?>
			</button>
		</div>
		<style>
			body { margin-top: 50px !important; }
		</style>
		<?php
	}

	/**
	 * Filter menu items for subaccounts.
	 *
	 * @param array $menu_items Menu items.
	 * @return array Filtered menu items.
	 */
	public function filter_subaccount_menu_items( $menu_items ) {
		$user_id = get_current_user_id();
		$account_type = get_user_meta( $user_id, '_b2bsk_account_type', true );
		
		if ( 'subaccount' !== $account_type ) {
			return $menu_items;
		}

		// Remove items based on permissions
		$permissions_required = array(
			'offers' => 'view_offers',
			'lists' => 'view_lists',
		);

		foreach ( $permissions_required as $menu_item => $permission ) {
			$has_permission = get_user_meta( $user_id, '_b2bsk_account_permission_' . $permission, true );
			if ( 'yes' !== $has_permission && isset( $menu_items[ $menu_item ] ) ) {
				unset( $menu_items[ $menu_item ] );
			}
		}

		return $menu_items;
	}

	/**
	 * Modify orders query for subaccounts.
	 *
	 * @param array $args Query arguments.
	 * @return array Modified arguments.
	 */
	public function modify_orders_query( $args ) {
		$user_id = get_current_user_id();
		$account_type = get_user_meta( $user_id, '_b2bsk_account_type', true );
		
		// Main accounts can review all direct child orders. A child only gets
		// the same organization-wide view when its permission is enabled.
		if ( 'subaccount' !== $account_type ) {
			$subaccounts = get_users( array(
				'meta_key'   => '_b2bsk_parent_account_id',
				'meta_value' => $user_id,
				'fields'     => 'ID',
			) );
			if ( ! empty( $subaccounts ) ) {
				$args['customer'] = array_merge( array( $user_id ), array_map( 'absint', $subaccounts ) );
			}
		} elseif ( 'yes' === get_user_meta( $user_id, '_b2bsk_account_permission_view_orders', true ) ) {
			$parent_id = get_user_meta( $user_id, '_b2bsk_parent_account_id', true );
			if ( $parent_id ) {
				$subaccounts = get_users( array(
					'meta_key'   => '_b2bsk_parent_account_id',
					'meta_value' => $parent_id,
					'fields'     => 'ID',
				) );
				$args['customer'] = array_merge( array( absint( $parent_id ) ), array_map( 'absint', $subaccounts ) );
			}
		}

		return $args;
	}

	/**
	 * Enqueue frontend scripts.
	 */
	public function enqueue_frontend_scripts() {
		if ( is_account_page() ) {
			wp_enqueue_script( 'b2bsk-subaccounts', B2B_SALES_KIT_URL . 'assets/js/subaccounts.js', array( 'jquery' ), B2B_SALES_KIT_VERSION, true );
			
			wp_localize_script( 'b2bsk-subaccounts', 'b2bsk_subaccounts', array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'b2bsk_subaccounts' ),
				'switch_back_nonce' => wp_create_nonce( 'b2bsk_switch_back' ),
				'strings' => array(
					'confirm_delete' => __( 'Are you sure you want to delete this subaccount?', 'b2b-sales-kit' ),
					'loading' => __( 'Loading...', 'b2b-sales-kit' ),
					'error' => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
				),
			) );

			wp_enqueue_style( 'b2bsk-subaccounts', B2B_SALES_KIT_URL . 'assets/css/subaccounts.css', array(), B2B_SALES_KIT_VERSION );
		}
	}

	/**
	 * Check dependencies.
	 *
	 * @return bool True if dependencies are met, false otherwise.
	 */
	private function check_dependencies() {
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			return false;
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			return false;
		}

		return $module_manager->is_module_active( 'groups' );
	}

	/**
	 * Display dependency notice.
	 */
	public function dependency_notice() {
		echo '<div class="error"><p>' . 
			esc_html__( 'Subaccounts module requires Groups module to be active.', 'b2b-sales-kit' ) . 
			'</p></div>';
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Subaccounts', 'b2b-sales-kit' );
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
		return array( 'groups' ); // Subaccounts depends on groups
	}

	/**
	 * Module activation hook.
	 *
	 * This method is called when the module is activated.
	 */
	public function activate() {
		// Flush rewrite rules for endpoints
		flush_rewrite_rules();

		// Update version option
		update_option( 'b2b_sales_kit_subaccounts_version', $this->get_version() );
	}

	/**
	 * Module deactivation hook.
	 *
	 * This method is called when the module is deactivated.
	 */
	public function deactivate() {
		wp_clear_scheduled_hook( 'b2bsk_enrollment_cleanup' );

		// Clear related transients
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		// Flush rewrite rules
		flush_rewrite_rules();
	}

	/**
	 * Register with module manager.
	 *
	 * @param object $module_manager The module manager instance.
	 */
	public function register_with_manager( $module_manager ) {
		$module_manager->register_module( 'subaccounts', array(
			'name'         => 'Subaccounts',
			'description'  => 'Create and manage subaccounts for B2B customers.',
			'class'        => get_class( $this ),
			'file'         => __FILE__,
			'version'      => $this->get_version(),
			'core'         => false,
			'dependencies' => $this->get_dependencies(),
		) );
	}

	/**
	 * Render manage team button for dashboard sidebar.
	 * 
	 * Only displays for main account holders (not subaccounts) and
	 * only if we are on the b2b-dashboard endpoint.
	 */
	public function render_manage_team_button() {
		// Only show on B2B dashboard endpoint
		if ( ! \is_wc_endpoint_url( 'b2b-dashboard' ) ) {
			return;
		}

		// Only show for main account holders, not subaccounts
		if ( ! class_exists( 'B2BSK_Helper' ) || \B2BSK_Helper::is_subaccount() ) {
			return;
		}

		// Get subaccounts page URL
		$subaccounts_url = \wc_get_endpoint_url( 'subaccounts', '', \wc_get_page_permalink( 'myaccount' ) );

		echo '<a href="' . esc_url( $subaccounts_url ) . '" class="button button-secondary">';
		echo '<span class="dashicons dashicons-groups"></span>';
		echo esc_html__( 'Manage Team / Buyers', 'b2b-sales-kit' );
		echo '</a>';
	}

	/**
	 * Render Actionable Items widget for dashboard main content.
	 * 
	 * Shows orders awaiting approval for main accounts.
	 * 
	 * @since 1.0.0
	 */
	public function render_actionable_items_widget() {
		// Check if we're on the main dashboard tab
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
		if ( $active_tab !== 'dashboard' ) {
			return;
		}

		$current_user_id = get_current_user_id();
		$is_main_account = get_user_meta( $current_user_id, '_b2bsk_account_type', true ) === 'main';
		
		// Only show for main accounts
		if ( ! $is_main_account ) {
			return;
		}

		// Get pending approval orders count
		$pending_orders = $this->get_pending_approval_orders_count( $current_user_id );
		
		if ( $pending_orders > 0 ) {
			echo '<div class="b2bsk-dashboard-widget actionable-items">';
			echo '<h3>' . esc_html__( 'Actionable Items', 'b2b-sales-kit' ) . '</h3>';
			echo '<div class="b2bsk-dashboard-widget-content">';
			
			echo '<div class="b2bsk-actionable-item pending-approvals">';
			echo '<span class="dashicons dashicons-warning"></span>';
			echo '<div class="item-content">';
			echo '<h4>' . esc_html__( 'Orders Awaiting Your Approval', 'b2b-sales-kit' ) . '</h4>';
			echo '<p>' . sprintf( 
				esc_html( _n( '%d order requires your approval', '%d orders require your approval', $pending_orders, 'b2b-sales-kit' ) ),
				$pending_orders
			) . '</p>';
			$orders_url = wc_get_endpoint_url( 'orders' );
			echo '<a href="' . esc_url( $orders_url ) . '" class="button button-primary">' . esc_html__( 'Review Orders', 'b2b-sales-kit' ) . '</a>';
			echo '</div>';
			echo '</div>';
			
			echo '</div>';
			echo '</div>';
		}
	}

	/**
	 * Get count of orders pending approval for a main account.
	 * 
	 * @param int $main_account_id Main account user ID.
	 * @return int Count of pending approval orders.
	 */
	private function get_pending_approval_orders_count( $main_account_id ) {
		// Get all subaccounts for this main account
		$subaccounts = get_users( array(
			'meta_key'   => '_b2bsk_parent_account_id',
			'meta_value' => $main_account_id,
			'fields'     => 'ID',
		) );

		if ( empty( $subaccounts ) ) {
			return 0;
		}

		// Count orders with pending-approval status from subaccounts
		$args = array(
			'status'      => 'pending-approval',
			'customer_id' => $subaccounts,
			'limit'       => -1,
			'return'      => 'ids',
		);

		$orders = wc_get_orders( $args );
		return count( $orders );
	}
}

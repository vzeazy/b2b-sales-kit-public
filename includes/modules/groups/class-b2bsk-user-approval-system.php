<?php
/**
 * User Approval System
 *
 * Handles user approval workflow including registration flow modifications,
 * login restrictions, admin approval UI, and email notifications.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Groups
 */

namespace B2BSalesKit\Modules\Groups;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * User approval system class.
 */
class B2BSK_User_Approval_System implements B2BSK_Module_Interface {

	/**
	 * Initialize the user approval system.
	 */
	public function init() {
		// Check if groups module is active
		if ( ! $this->check_dependencies() ) {
			add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
			return; // Don't initialize if dependency missing
		}

		$this->init_hooks();

		// Register with module manager
		add_action( 'b2bsk_register_modules', array( $this, 'register_with_manager' ) );
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Registration flow
		add_action( 'woocommerce_created_customer', array( $this, 'handle_registration_approval' ), 10, 3 );
		add_action( 'user_register', array( $this, 'handle_user_registration_approval' ) );

		// Login flow restrictions
		add_action( 'woocommerce_process_login_errors', array( $this, 'validate_login_approval' ), 10, 3 );
		add_action( 'wp_login', array( $this, 'handle_wp_login_approval' ), 10, 2 );

		// Admin approval UI
		add_action( 'wp_dashboard_setup', array( $this, 'add_dashboard_widget' ) );
		add_action( 'wp_ajax_b2b_sales_kit_approve_user', array( $this, 'ajax_approve_user' ) );
		add_action( 'wp_ajax_b2b_sales_kit_reject_user', array( $this, 'ajax_reject_user' ) );

		// Admin scripts
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

		// Email hooks - Disabled in favor of new email system
		// Note: Email notifications are now handled by the B2B Sales Kit Email Module
		// which integrates with WooCommerce's email system for better styling and management
		// add_action( 'b2bsk_user_needs_approval', array( $this, 'send_approval_needed_email' ), 10, 2 );
		// add_action( 'b2bsk_user_approved', array( $this, 'send_approval_granted_email' ) );
		// add_action( 'b2bsk_user_rejected', array( $this, 'send_approval_rejected_email' ) );

		// User list enhancements
		add_filter( 'user_row_actions', array( $this, 'add_user_row_actions' ), 10, 2 );
		add_action( 'admin_footer-users.php', array( $this, 'add_user_list_javascript' ) );
	}

	/**
	 * Handle registration approval for WooCommerce customers.
	 *
	 * @param int    $customer_id Customer ID.
	 * @param array  $new_customer_data Customer data.
	 * @param bool   $password_generated Whether password was generated.
	 */
	public function handle_registration_approval( $customer_id, $new_customer_data, $password_generated ) {
		$this->process_user_approval( $customer_id );
	}

	/**
	 * Handle registration approval for regular WordPress users.
	 *
	 * @param int $user_id User ID.
	 */
	public function handle_user_registration_approval( $user_id ) {
		$this->process_user_approval( $user_id );
	}

	/**
	 * Process user approval logic.
	 *
	 * @param int $user_id User ID.
	 */
	private function process_user_approval( $user_id ) {
		// Get selected registration role
		$user_type_id = isset( $_POST['b2bsk_user_type'] ) ? intval( $_POST['b2bsk_user_type'] ) : 0;
		
		$requires_approval = false;
		$auto_group = '';
		
		// Check if registration roles module is active
		if ( $user_type_id && $this->is_registration_roles_active() ) {
			// Check registration role settings
			$role_approval = get_post_meta( $user_type_id, '_b2bsk_reg_role_approval', true );
			$role_auto_group = get_post_meta( $user_type_id, '_b2bsk_reg_role_auto_group', true );
			
			if ( 'manual' === $role_approval ) {
				$requires_approval = true;
				$auto_group = $role_auto_group;
			} elseif ( 'automatic' === $role_approval && $role_auto_group ) {
				// Auto-approve and assign to group
				$this->auto_approve_user( $user_id, $role_auto_group );
				return;
			}
		} else {
			// Check global settings
			$settings = get_option( 'b2b_sales_kit_settings', array() );
			$global_approval = $settings['registration_approval'] ?? 'automatic';
			$global_auto_group = $settings['auto_approval_group'] ?? '';
			
			if ( 'manual' === $global_approval ) {
				$requires_approval = true;
				$auto_group = $global_auto_group;
			} elseif ( 'automatic' === $global_approval && $global_auto_group ) {
				$this->auto_approve_user( $user_id, $global_auto_group );
				return;
			}
		}

		if ( $requires_approval ) {
			// Set user as pending approval
			update_user_meta( $user_id, '_b2bsk_account_approved', 'pending' );
			
			// Store pending group for later assignment
			if ( $auto_group ) {
				update_user_meta( $user_id, '_b2bsk_pending_approval_group', $auto_group );
			}
			
			// Store registration role for reference
			if ( $user_type_id ) {
				update_user_meta( $user_id, '_b2bsk_registration_role', $user_type_id );
			}

			// Send notification to admin
			do_action( 'b2bsk_user_needs_approval', $user_id, $user_type_id );
		} else {
			// Auto-approve
			update_user_meta( $user_id, '_b2bsk_account_approved', 'yes' );
		}
	}

	/**
	 * Auto-approve user and assign to group.
	 *
	 * @param int    $user_id User ID.
	 * @param string $group   Group ID or 'b2c'.
	 */
	private function auto_approve_user( $user_id, $group ) {
		update_user_meta( $user_id, '_b2bsk_account_approved', 'yes' );
		
		if ( 'b2c' === $group ) {
			update_user_meta( $user_id, '_b2bsk_is_b2b', 'no' );
		} elseif ( is_numeric( $group ) ) {
			update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );
			update_user_meta( $user_id, '_b2bsk_customergroup', $group );
		}
	}

	/**
	 * Validate login approval for WooCommerce.
	 *
	 * @param WP_Error $errors Login errors.
	 * @param string   $username Username.
	 * @param string   $password Password.
	 * @return WP_Error Modified errors.
	 */
	public function validate_login_approval( $errors, $username, $password ) {
		$user = get_user_by( 'login', $username );
		if ( ! $user ) {
			$user = get_user_by( 'email', $username );
		}

		if ( $user && ! $this->is_user_approved( $user->ID ) ) {
			$errors->add( 'b2bsk_pending_approval', $this->get_pending_approval_message() );
		}

		return $errors;
	}

	/**
	 * Handle WordPress login approval.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       User object.
	 */
	public function handle_wp_login_approval( $user_login, $user ) {
		if ( ! $this->is_user_approved( $user->ID ) ) {
			// Log user out
			wp_logout();
			
			// Redirect with error message
			$redirect_to = add_query_arg( 'b2bsk_approval_error', '1', wp_login_url() );
			wp_safe_redirect( $redirect_to );
			exit;
		}
	}

	/**
	 * Check if user is approved.
	 *
	 * @param int $user_id User ID.
	 * @return bool True if approved.
	 */
	private function is_user_approved( $user_id ) {
		$approval_status = get_user_meta( $user_id, '_b2bsk_account_approved', true );
		
		// Default to approved if not set (for existing users)
		if ( '' === $approval_status ) {
			return true;
		}

		return 'yes' === $approval_status;
	}

	/**
	 * Get pending approval message.
	 *
	 * @return string Approval message.
	 */
	private function get_pending_approval_message() {
		return __( 'Your account is pending approval. Please wait for an administrator to approve your account before logging in.', 'b2b-sales-kit' );
	}

	/**
	 * Check if registration roles module is active.
	 *
	 * @return bool True if registration roles module is active.
	 */
	private function is_registration_roles_active() {
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			return false;
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			return false;
		}

		return $module_manager->is_module_active( 'registration_roles' );
	}

	/**
	 * Add dashboard widget for pending approvals.
	 */
	public function add_dashboard_widget() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			wp_add_dashboard_widget(
				'b2bsk_pending_approvals',
				__( 'B2B Sales Kit - Pending User Approvals', 'b2b-sales-kit' ),
				array( $this, 'render_dashboard_widget' )
			);
		}
	}

	/**
	 * Render dashboard widget content.
	 */
	public function render_dashboard_widget() {
		$pending_users = get_users( array(
			'meta_key'   => '_b2bsk_account_approved',
			'meta_value' => 'pending',
			'number'     => 10,
		) );

		if ( empty( $pending_users ) ) {
			echo '<p>' . esc_html__( 'No users pending approval.', 'b2b-sales-kit' ) . '</p>';
			return;
		}

		echo '<div class="b2bsk-pending-approvals">';
		
		foreach ( $pending_users as $user ) {
			$registration_role_id = get_user_meta( $user->ID, '_b2bsk_registration_role', true );
			$registration_role = '';
			
			if ( $registration_role_id ) {
				$role_post = get_post( $registration_role_id );
				$registration_role = $role_post ? $role_post->post_title : __( 'Unknown Role', 'b2b-sales-kit' );
			}

			echo '<div class="pending-user" data-user-id="' . esc_attr( $user->ID ) . '">';
			echo '<div class="user-info">';
			echo '<strong>' . esc_html( $user->display_name ) . '</strong> (' . esc_html( $user->user_email ) . ')';
			if ( $registration_role ) {
				echo '<br><small>' . sprintf( __( 'Role: %s', 'b2b-sales-kit' ), esc_html( $registration_role ) ) . '</small>';
			}
			echo '<br><small>' . sprintf( __( 'Registered: %s', 'b2b-sales-kit' ), esc_html( $user->user_registered ) ) . '</small>';
			echo '</div>';
			
			echo '<div class="user-actions">';
			echo '<button class="button button-primary approve-user" data-user-id="' . esc_attr( $user->ID ) . '">' . esc_html__( 'Approve', 'b2b-sales-kit' ) . '</button> ';
			echo '<button class="button reject-user" data-user-id="' . esc_attr( $user->ID ) . '">' . esc_html__( 'Reject', 'b2b-sales-kit' ) . '</button> ';
			echo '<a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '" class="button">' . esc_html__( 'Edit', 'b2b-sales-kit' ) . '</a>';
			echo '</div>';
			
			echo '</div>';
		}
		
		echo '</div>';
		
		$user_query = new \WP_User_Query( array(
			'meta_key'    => '_b2bsk_account_approved',
			'meta_value'  => 'pending',
			'count_total' => true,
			'fields'      => 'ID',
		) );
		$total_pending = $user_query->get_total();
		
		if ( $total_pending > 10 ) {
			echo '<p><a href="' . esc_url( admin_url( 'users.php?b2bsk_approval=pending' ) ) . '">';
			echo sprintf( __( 'View all %d pending users', 'b2b-sales-kit' ), $total_pending );
			echo '</a></p>';
		}
	}

	/**
	 * Approve user via AJAX.
	 */
	public function ajax_approve_user() {
		check_ajax_referer( 'b2bsk_admin', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		$user_id = intval( $_POST['user_id'] ?? 0 );
		$group_id = sanitize_text_field( $_POST['group_id'] ?? '' );

		if ( ! $user_id ) {
			wp_send_json_error( __( 'Invalid user ID.', 'b2b-sales-kit' ) );
		}

		// Approve user
		update_user_meta( $user_id, '_b2bsk_account_approved', 'yes' );

		// Assign to group
		if ( 'b2c' === $group_id ) {
			update_user_meta( $user_id, '_b2bsk_is_b2b', 'no' );
			delete_user_meta( $user_id, '_b2bsk_customergroup' );
		} elseif ( is_numeric( $group_id ) ) {
			update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );
			update_user_meta( $user_id, '_b2bsk_customergroup', $group_id );
		} else {
			// Use pending group if no group specified
			$pending_group = get_user_meta( $user_id, '_b2bsk_pending_approval_group', true );
			if ( $pending_group ) {
				if ( 'b2c' === $pending_group ) {
					update_user_meta( $user_id, '_b2bsk_is_b2b', 'no' );
				} elseif ( is_numeric( $pending_group ) ) {
					update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );
					update_user_meta( $user_id, '_b2bsk_customergroup', $pending_group );
				}
			}
		}

		// Clean up pending data
		delete_user_meta( $user_id, '_b2bsk_pending_approval_group' );

		// Send approval email
		do_action( 'b2bsk_user_approved', $user_id );

		// Clear caches
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		wp_send_json_success( array(
			'message' => __( 'User approved successfully.', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * Reject user via AJAX.
	 */
	public function ajax_reject_user() {
		check_ajax_referer( 'b2bsk_admin', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		$user_id = intval( $_POST['user_id'] ?? 0 );
		$delete_user = filter_var( $_POST['delete_user'] ?? false, FILTER_VALIDATE_BOOLEAN );

		if ( ! $user_id ) {
			wp_send_json_error( __( 'Invalid user ID.', 'b2b-sales-kit' ) );
		}

		if ( $delete_user ) {
			// Delete user completely
			if ( ! wp_delete_user( $user_id ) ) {
				wp_send_json_error( __( 'Failed to delete user.', 'b2b-sales-kit' ) );
			}
			
			$message = __( 'User deleted successfully.', 'b2b-sales-kit' );
		} else {
			// Just reject (keep as B2C or mark as rejected)
			update_user_meta( $user_id, '_b2bsk_account_approved', 'no' );
			update_user_meta( $user_id, '_b2bsk_is_b2b', 'no' );
			delete_user_meta( $user_id, '_b2bsk_customergroup' );
			
			$message = __( 'User rejected and set as B2C customer.', 'b2b-sales-kit' );
		}

		// Send rejection email
		do_action( 'b2bsk_user_rejected', $user_id );

		wp_send_json_success( array(
			'message' => $message,
		) );
	}

	/**
	 * Send approval needed email to admin.
	 *
	 * @param int $user_id         User ID.
	 * @param int $registration_role_id Registration role ID.
	 */
	public function send_approval_needed_email( $user_id, $registration_role_id ) {
		$user = get_user_by( 'ID', $user_id );
		if ( ! $user ) {
			return;
		}

		$admin_email = get_option( 'admin_email' );
		$site_name = get_bloginfo( 'name' );
		
		$subject = sprintf( __( '[%s] New Customer Requires Approval', 'b2b-sales-kit' ), $site_name );
		
		$registration_role = '';
		if ( $registration_role_id ) {
			$role_post = get_post( $registration_role_id );
			$registration_role = $role_post ? $role_post->post_title : '';
		}

		$message = sprintf(
			__( "A new customer has registered and requires approval:\n\nName: %s\nEmail: %s\nUsername: %s\nRegistration Role: %s\nRegistered: %s\n\nTo approve or reject this user, please visit: %s", 'b2b-sales-kit' ),
			$user->display_name,
			$user->user_email,
			$user->user_login,
			$registration_role ?: __( 'Not specified', 'b2b-sales-kit' ),
			$user->user_registered,
			admin_url( 'user-edit.php?user_id=' . $user_id )
		);

		wp_mail( $admin_email, $subject, $message );
	}

	/**
	 * Send approval granted email to user.
	 *
	 * @param int $user_id User ID.
	 */
	public function send_approval_granted_email( $user_id ) {
		$user = get_user_by( 'ID', $user_id );
		if ( ! $user ) {
			return;
		}

		$site_name = get_bloginfo( 'name' );
		$login_url = wp_login_url();
		
		$subject = sprintf( __( '[%s] Your Account Has Been Approved', 'b2b-sales-kit' ), $site_name );
		
		$message = sprintf(
			__( "Hello %s,\n\nYour account on %s has been approved!\n\nYou can now log in to your account: %s\n\nThank you for your patience.", 'b2b-sales-kit' ),
			$user->display_name,
			$site_name,
			$login_url
		);

		wp_mail( $user->user_email, $subject, $message );
	}

	/**
	 * Send approval rejected email to user.
	 *
	 * @param int $user_id User ID.
	 */
	public function send_approval_rejected_email( $user_id ) {
		$user = get_user_by( 'ID', $user_id );
		if ( ! $user ) {
			return;
		}

		$settings = get_option( 'b2b_sales_kit_settings', array() );
		$send_rejection_email = $settings['send_rejection_email'] ?? false;
		
		if ( ! $send_rejection_email ) {
			return;
		}

		$site_name = get_bloginfo( 'name' );
		
		$subject = sprintf( __( '[%s] Account Application Update', 'b2b-sales-kit' ), $site_name );
		
		$message = sprintf(
			__( "Hello %s,\n\nThank you for your interest in %s.\n\nAfter reviewing your application, we are unable to approve your B2B account at this time.\n\nIf you have any questions, please contact us.", 'b2b-sales-kit' ),
			$user->display_name,
			$site_name
		);

		wp_mail( $user->user_email, $subject, $message );
	}

	/**
	 * Add user row actions.
	 *
	 * @param array   $actions User row actions.
	 * @param WP_User $user    User object.
	 * @return array Modified actions.
	 */
	public function add_user_row_actions( $actions, $user ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return $actions;
		}

		$approval_status = get_user_meta( $user->ID, '_b2bsk_account_approved', true );
		
		if ( 'pending' === $approval_status ) {
			$actions['b2bsk_approve'] = '<a href="#" class="b2bsk-approve-user" data-user-id="' . esc_attr( $user->ID ) . '">' . __( 'Approve B2B', 'b2b-sales-kit' ) . '</a>';
			$actions['b2bsk_reject'] = '<a href="#" class="b2bsk-reject-user" data-user-id="' . esc_attr( $user->ID ) . '">' . __( 'Reject B2B', 'b2b-sales-kit' ) . '</a>';
		} elseif ( 'no' === $approval_status ) {
			$actions['b2bsk_approve'] = '<a href="#" class="b2bsk-approve-user" data-user-id="' . esc_attr( $user->ID ) . '">' . __( 'Approve B2B', 'b2b-sales-kit' ) . '</a>';
		}

		return $actions;
	}

	/**
	 * Add JavaScript to user list page.
	 */
	public function add_user_list_javascript() {
		?>
		<script>
		jQuery(document).ready(function($) {
			// Quick approval modal
			function showApprovalModal(userId) {
				var modal = $('<div id="b2bsk-approval-modal" style="display: none;"><div class="b2bsk-modal-content"><h3><?php esc_html_e( "Approve User", "b2b-sales-kit" ); ?></h3><p><?php esc_html_e( "Select customer group:", "b2b-sales-kit" ); ?></p><select id="approval-group"><option value=""><?php esc_html_e( "Use pending group", "b2b-sales-kit" ); ?></option><option value="b2c"><?php esc_html_e( "B2C", "b2b-sales-kit" ); ?></option><?php
				$groups = get_posts( array(
					'post_type'      => 'b2bsk_group',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'orderby'        => 'title',
					'order'          => 'ASC',
				) );
				foreach ( $groups as $group ) {
					echo '<option value="' . esc_attr( $group->ID ) . '">' . esc_html( $group->post_title ) . '</option>';
				}
				?></select><div class="modal-actions"><button class="button button-primary" id="confirm-approve"><?php esc_html_e( "Approve", "b2b-sales-kit" ); ?></button> <button class="button" id="cancel-approve"><?php esc_html_e( "Cancel", "b2b-sales-kit" ); ?></button></div></div></div>');
				
				$('body').append(modal);
				modal.show();
				
				$('#confirm-approve').click(function() {
					var groupId = $('#approval-group').val();
					approveUser(userId, groupId);
					modal.remove();
				});
				
				$('#cancel-approve').click(function() {
					modal.remove();
				});
			}
			
			function approveUser(userId, groupId) {
				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'b2bsk_approve_user',
						user_id: userId,
						group_id: groupId,
						nonce: '<?php echo wp_create_nonce( "b2bsk_admin" ); ?>'
					},
					success: function(response) {
						if (response.success) {
							location.reload();
						} else {
							alert(response.data);
						}
					}
				});
			}
			
			function rejectUser(userId) {
				if (confirm('<?php esc_html_e( "Reject this user? You can choose to delete the user or keep as B2C customer.", "b2b-sales-kit" ); ?>')) {
					var deleteUser = confirm('<?php esc_html_e( "Delete user completely? Click Cancel to keep as B2C customer.", "b2b-sales-kit" ); ?>');
					
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'b2bsk_reject_user',
							user_id: userId,
							delete_user: deleteUser,
							nonce: '<?php echo wp_create_nonce( "b2bsk_admin" ); ?>'
						},
						success: function(response) {
							if (response.success) {
								location.reload();
							} else {
								alert(response.data);
							}
						}
					});
				}
			}
			
			$(document).on('click', '.b2bsk-approve-user', function(e) {
				e.preventDefault();
				showApprovalModal($(this).data('user-id'));
			});
			
			$(document).on('click', '.b2bsk-reject-user', function(e) {
				e.preventDefault();
				rejectUser($(this).data('user-id'));
			});
		});
		</script>
		<style>
		#b2bsk-approval-modal {
			position: fixed;
			top: 0;
			left: 0;
			width: 100%;
			height: 100%;
			background: rgba(0,0,0,0.5);
			z-index: 999999;
		}
		.b2bsk-modal-content {
			position: absolute;
			top: 50%;
			left: 50%;
			transform: translate(-50%, -50%);
			background: white;
			padding: 20px;
			border-radius: 5px;
			min-width: 300px;
		}
		.modal-actions {
			margin-top: 15px;
		}
		</style>
		<?php
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_admin_scripts( $hook_suffix ) {
		if ( 'index.php' === $hook_suffix ) {
			wp_add_inline_script( 'jquery', '
				jQuery(document).ready(function($) {
					// Dashboard widget approval actions
					$(document).on("click", ".approve-user", function(e) {
						e.preventDefault();
						var userId = $(this).data("user-id");
						var $container = $(this).closest(".pending-user");
						
						$.ajax({
							url: ajaxurl,
							type: "POST",
							data: {
								action: "b2bsk_approve_user",
								user_id: userId,
								nonce: "' . wp_create_nonce( 'b2bsk_admin' ) . '"
							},
							success: function(response) {
								if (response.success) {
									$container.fadeOut();
								} else {
									alert(response.data);
								}
							}
						});
					});
					
					$(document).on("click", ".reject-user", function(e) {
						e.preventDefault();
						var userId = $(this).data("user-id");
						var $container = $(this).closest(".pending-user");
						
						if (confirm("' . esc_js( __( 'Reject this user?', 'b2b-sales-kit' ) ) . '")) {
							$.ajax({
								url: ajaxurl,
								type: "POST",
								data: {
									action: "b2bsk_reject_user",
									user_id: userId,
									delete_user: false,
									nonce: "' . wp_create_nonce( 'b2bsk_admin' ) . '"
								},
								success: function(response) {
									if (response.success) {
										$container.fadeOut();
									} else {
										alert(response.data);
									}
								}
							});
						}
					});
				});
			' );
			
			wp_add_inline_style( 'wp-admin', '
				.b2bsk-pending-approvals .pending-user {
					display: flex;
					justify-content: space-between;
					align-items: center;
					padding: 10px;
					border-bottom: 1px solid #eee;
				}
				.b2bsk-pending-approvals .user-info {
					flex: 1;
				}
				.b2bsk-pending-approvals .user-actions {
					white-space: nowrap;
				}
				.b2bsk-pending-approvals .user-actions .button {
					margin-left: 5px;
				}
			' );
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
			esc_html__( 'User Approval System requires Groups module to be active.', 'b2b-sales-kit' ) . 
			'</p></div>';
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'User Approval System', 'b2b-sales-kit' );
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
		return array( 'groups' ); // User Approval depends on groups
	}

	/**
	 * Module activation hook.
	 *
	 * This method is called when the module is activated.
	 */
	public function activate() {
		// Update version option
		update_option( 'b2b_sales_kit_user_approval_version', $this->get_version() );

		// Set any default approval settings
		$settings = get_option( 'b2b_sales_kit_general_settings', array() );
		if ( ! isset( $settings['default_approval_required'] ) ) {
			$settings['default_approval_required'] = 'no';
			update_option( 'b2b_sales_kit_general_settings', $settings );
		}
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

	/**
	 * Register with module manager.
	 *
	 * @param object $module_manager The module manager instance.
	 */
	public function register_with_manager( $module_manager ) {
		$module_manager->register_module( 'user_approval', array(
			'name'         => 'User Approval System',
			'description'  => 'Manage user registration approval workflows for B2B customers.',
			'class'        => get_class( $this ),
			'file'         => __FILE__,
			'version'      => $this->get_version(),
			'core'         => true,
			'dependencies' => $this->get_dependencies(),
		) );
	}
}

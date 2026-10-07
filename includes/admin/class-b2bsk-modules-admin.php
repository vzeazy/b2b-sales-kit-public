<?php
/**
 * Module Management Admin Interface
 *
 * Provides the admin UI for Team Alpha's modular architecture system.
 * Handles module activation/deactivation, dependency validation, and status display.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Admin
 */

namespace B2BSalesKit\Admin;

use B2BSalesKit\Core\B2BSK_Module_Manager;

/**
 * Modules Admin class.
 */
class B2BSK_Modules_Admin {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Note: Menu registration removed - modules management now integrated into main settings page
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_modules_assets' ) );
		add_action( 'wp_ajax_b2b_sales_kit_toggle_module', array( $this, 'ajax_toggle_module' ) );
		add_action( 'admin_notices', array( $this, 'show_module_notices' ) );
	}

	/**
	 * Add modules submenu page.
	 * Note: Deprecated - modules management now integrated into main settings page.
	 */
	public function add_modules_menu() {
		// This method is no longer used as modules management is integrated into the main settings page
	}

	/**
	 * Enqueue modules admin assets.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_modules_assets( $hook ) {
		// Check if we're on the B2B Sales Kit settings page with modules tab
		if ( 'b2b-sales-kit_page_b2b-sales-kit-settings' !== $hook || ( $_GET['tab'] ?? '' ) !== 'modules' ) {
			return;
		}

		// Enqueue modules-specific styles
		wp_enqueue_style(
			'b2bsk-modules',
			B2B_SALES_KIT_URL . 'assets/css/admin/modules.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		// Enqueue modules JavaScript
		wp_enqueue_script(
			'b2bsk-modules',
			B2B_SALES_KIT_URL . 'assets/js/admin/modules.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		// Localize script for AJAX
		wp_localize_script(
			'b2bsk-modules',
			'b2bsk_modules',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_modules' ),
				'strings'  => array(
					'activating'   => __( 'Activating...', 'b2b-sales-kit' ),
					'deactivating' => __( 'Deactivating...', 'b2b-sales-kit' ),
					'error'        => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
					'confirm_deactivate' => __( 'Are you sure you want to deactivate this module?', 'b2b-sales-kit' ),
				),
			)
		);
	}

	/**
	 * Render modules management page.
	 */
	public function render_modules_page() {
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			$this->render_error_page( __( 'Module Manager not available', 'b2b-sales-kit' ) );
			return;
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			$this->render_error_page( __( 'Module Manager not initialized', 'b2b-sales-kit' ) );
			return;
		}

		$modules = $module_manager->get_registered_modules();
		$active_modules = get_option( 'b2b_sales_kit_active_modules', array() );
		
		// Enhance module data with additional status information
		foreach ( $modules as $module_id => &$module_data ) {
			$module_info = $module_manager->get_module_info( $module_id );
			if ( $module_info ) {
				$module_data['status_info'] = $module_info['status'];
				$module_data['dependencies_satisfied'] = $module_info['dependencies_satisfied'];
				$module_data['loaded'] = $module_info['loaded'];
				$module_data['missing_dependencies'] = $module_manager->get_missing_dependencies( $module_id );
			}
		}

		// Handle form submission
		if ( isset( $_POST['b2bsk_save_modules'] ) && wp_verify_nonce( $_POST['modules_nonce'], 'b2bsk_modules' ) ) {
			$this->handle_module_settings_save( $modules, $module_manager );
			// Refresh active modules after save
			$active_modules = get_option( 'b2b_sales_kit_active_modules', array() );
		}

		include B2B_SALES_KIT_DIR . 'includes/admin/partials/modules-page.php';
	}

	/**
	 * Handle module settings save.
	 *
	 * @param array $modules All registered modules.
	 * @param B2BSK_Module_Manager $module_manager Module manager instance.
	 */
	private function handle_module_settings_save( $modules, $module_manager ) {
		$new_active_modules = array();

		foreach ( $modules as $module_id => $module_data ) {
			// Core modules are always active
			if ( ! empty( $module_data['core'] ) ) {
				$new_active_modules[ $module_id ] = 'yes';
				continue;
			}

			// Check if module was enabled in form
			if ( isset( $_POST['b2bsk_modules'][ $module_id ] ) ) {
				$new_active_modules[ $module_id ] = 'yes';
			} else {
				$new_active_modules[ $module_id ] = 'no';
			}
		}

		// Validate dependencies before saving
		$dependency_errors = $this->validate_module_dependencies( $new_active_modules, $modules );
		if ( empty( $dependency_errors ) ) {
			$result = $module_manager->reconcile_active_modules( $new_active_modules );
			if ( is_wp_error( $result ) ) {
				$this->add_admin_notice( 'error', $result->get_error_message() );
				return;
			}
			$this->add_admin_notice( 'success', __( 'Module settings saved successfully.', 'b2b-sales-kit' ) );
			
			// Clear any relevant caches
			$this->clear_module_caches();
		} else {
			foreach ( $dependency_errors as $error ) {
				$this->add_admin_notice( 'error', $error );
			}
		}
	}

	/**
	 * Validate module dependencies.
	 *
	 * @param array $active_modules New active modules configuration.
	 * @param array $all_modules All registered modules.
	 * @return array Array of error messages.
	 */
	private function validate_module_dependencies( $active_modules, $all_modules ) {
		$errors = array();

		foreach ( $active_modules as $module_id => $status ) {
			if ( $status !== 'yes' ) {
				continue;
			}

			$dependencies = $all_modules[ $module_id ]['dependencies'] ?? array();
			foreach ( $dependencies as $dependency ) {
				if ( ! isset( $active_modules[ $dependency ] ) || $active_modules[ $dependency ] !== 'yes' ) {
					$module_name = $all_modules[ $module_id ]['name'] ?? $module_id;
					$dependency_name = $all_modules[ $dependency ]['name'] ?? $dependency;
					$errors[] = sprintf(
						/* translators: %1$s: module name, %2$s: dependency name */
						__( 'Cannot activate %1$s: requires %2$s to be active.', 'b2b-sales-kit' ),
						$module_name,
						$dependency_name
					);
				}
			}
		}

		return $errors;
	}

	/**
	 * AJAX handler for toggling modules.
	 */
	public function ajax_toggle_module() {
		check_ajax_referer( 'b2bsk_modules', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		$module_id = sanitize_text_field( $_POST['module_id'] ?? '' );
		$action = sanitize_text_field( $_POST['action_type'] ?? '' );

		if ( ! $module_id || ! in_array( $action, array( 'activate', 'deactivate' ), true ) ) {
			wp_send_json_error( __( 'Invalid request.', 'b2b-sales-kit' ) );
		}

		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			wp_send_json_error( __( 'Module Manager not available.', 'b2b-sales-kit' ) );
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			wp_send_json_error( __( 'Module Manager not initialized.', 'b2b-sales-kit' ) );
		}

		$desired_states = get_option( 'b2b_sales_kit_active_modules', array() );
		$desired_states[ $module_id ] = ( 'activate' === $action ) ? 'yes' : 'no';
		$result = $module_manager->reconcile_active_modules( $desired_states );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array(
				'message' => $result->get_error_message(),
				'code' => $result->get_error_code(),
			) );
		}

		$this->clear_module_caches();
		
		// Get updated module info
		$module_info = $module_manager->get_module_info( $module_id );
		
		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %s: module action (activated/deactivated) */
				__( 'Module %s successfully.', 'b2b-sales-kit' ),
				$action === 'activate' ? __( 'activated', 'b2b-sales-kit' ) : __( 'deactivated', 'b2b-sales-kit' )
			),
			'module_status' => $module_info ? $module_info['status'] : null,
			'dependencies_satisfied' => $module_info ? $module_info['dependencies_satisfied'] : true,
		) );
	}

	/**
	 * Clear module-related caches.
	 */
	private function clear_module_caches() {
		// Clear user visibility caches
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_user_visibility_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_user_visibility_' ) . '%'
			)
		);
		
		// Clear other B2B Sales Kit transients
		delete_transient( 'b2b_sales_kit_b2b_users_count' );
		delete_transient( 'b2b_sales_kit_pending_users_count' );
	}

	/**
	 * Add admin notice.
	 *
	 * @param string $type Notice type (success, error, warning, info).
	 * @param string $message Notice message.
	 */
	private function add_admin_notice( $type, $message ) {
		$notices = get_transient( 'b2b_sales_kit_admin_notices' ) ?: array();
		$notices[] = array(
			'type'    => $type,
			'message' => $message,
		);
		set_transient( 'b2b_sales_kit_admin_notices', $notices, 30 );
	}

	/**
	 * Show admin notices.
	 */
	public function show_module_notices() {
		$notices = get_transient( 'b2b_sales_kit_admin_notices' );
		if ( ! $notices ) {
			return;
		}

		foreach ( $notices as $notice ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr( $notice['type'] ),
				esc_html( $notice['message'] )
			);
		}

		delete_transient( 'b2b_sales_kit_admin_notices' );
	}

	/**
	 * Render error page when module manager is unavailable.
	 *
	 * @param string $error_message Error message to display.
	 */
	private function render_error_page( $error_message ) {
		?>
		<div class="wrap b2bsk-modules-page">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'B2B Sales Kit Modules', 'b2b-sales-kit' ); ?></h1>
			<hr class="wp-header-end">
			
			<div class="notice notice-error">
				<p><?php echo esc_html( $error_message ); ?></p>
			</div>
		</div>
		<?php
	}
}
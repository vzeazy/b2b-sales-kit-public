<?php
/**
 * Quick Order Pad Admin Interface
 *
 * Integrates Quick Order Pad settings into the main B2B Sales Kit settings page.
 * Follows the established B2B Sales Kit pattern for module settings.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/QuickOrder
 */

namespace B2BSalesKit\Modules\QuickOrder;

/**
 * Quick Order Pad admin interface class.
 */
class B2BSK_QuickOrder_Admin {

	/**
	 * Settings API instance.
	 *
	 * @var \B2BSalesKit\Admin\B2BSK_Settings
	 */
	private $settings_api;

	/**
	 * Initialize admin hooks.
	 */
	public function init() {
		// Note: Settings are handled directly in the main B2BSK_Settings class
		// This admin class only handles Quick Order specific admin functionality
		add_action( 'admin_notices', array( $this, 'display_admin_notices' ) );
	}


	/**
	 * Display admin notices for settings validation.
	 */
	public function display_admin_notices() {
		// Only show on B2B Sales Kit settings pages
		$current_screen = get_current_screen();
		if ( ! $current_screen || strpos( $current_screen->id, 'b2b-sales-kit' ) === false ) {
			return;
		}

		// Only show if we're on the quickorder tab
		if ( ! isset( $_GET['tab'] ) || $_GET['tab'] !== 'quickorder' ) {
			return;
		}

		// Check for potential issues with settings
		$this->check_settings_validation();
	}

	/**
	 * Check settings validation and display warnings.
	 */
	private function check_settings_validation() {
		// Check if Quick Action Buttons are enabled but configured poorly
		if ( B2BSK_QuickOrder_Settings::get_setting( 'enable_quick_action_buttons' ) === 'yes' ) {
			$buttons_string = B2BSK_QuickOrder_Settings::get_setting( 'quick_action_buttons', '' );
			$buttons = B2BSK_QuickOrder_Settings::get_quick_action_buttons();
			
			// Only show warning if they have invalid/malformed buttons, not if they intentionally want none
			if ( ! empty( trim( $buttons_string ) ) && empty( $buttons ) ) {
				echo '<div class="notice notice-warning"><p>' . 
					esc_html__( 'Quick Action Buttons setting contains invalid values. Use format like +1,+5,+10 or leave empty for no buttons.', 'b2b-sales-kit' ) . 
					'</p></div>';
			}
		}

		// Info about B2B access control
		if ( B2BSK_QuickOrder_Settings::get_setting( 'require_b2b_user' ) !== 'yes' ) {
			echo '<div class="notice notice-info"><p>' . 
				esc_html__( 'B2B User requirement is disabled - Quick Order Pad is accessible to all logged-in users.', 'b2b-sales-kit' ) . 
				'</p></div>';
		}

		// Check if products per page is reasonable
		$per_page = B2BSK_QuickOrder_Settings::get_setting( 'products_per_page', 20 );
		if ( $per_page > 50 ) {
			echo '<div class="notice notice-info"><p>' . 
				esc_html__( 'Products per page is set quite high. This may affect page loading performance.', 'b2b-sales-kit' ) . 
				'</p></div>';
		}

		// Check cache duration
		$cache_duration = B2BSK_QuickOrder_Settings::get_setting( 'cache_duration_minutes', 5 );
		if ( $cache_duration < 1 ) {
			echo '<div class="notice notice-warning"><p>' . 
				esc_html__( 'Cache duration is very low. This may cause performance issues.', 'b2b-sales-kit' ) . 
				'</p></div>';
		}

		// Quick Order Pad is now always enabled when the module is active
	}

	/**
	 * AJAX handler for searching all customers.
	 * 
	 * DEPRECATED: This has been moved to B2BSK_QuickOrder_Admin_Page class
	 * 
	 * @deprecated
	 */
	/*
	public function ajax_search_all_customers() {
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_quickorder_search_customers', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capability - temporarily use manage_woocommerce
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to search customers.', 'b2b-sales-kit' ) ) );
		}

		// Get search term
		$search_term = isset( $_GET['term'] ) ? sanitize_text_field( $_GET['term'] ) : '';
		
		if ( strlen( $search_term ) < 2 ) {
			wp_send_json_error( array( 'message' => __( 'Please enter at least 2 characters.', 'b2b-sales-kit' ) ) );
		}

		// Search for users
		$args = array(
			'search'         => '*' . $search_term . '*',
			'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			'number'         => 20,
			'orderby'        => 'display_name',
			'order'          => 'ASC',
			'fields'         => array( 'ID', 'user_login', 'user_email', 'display_name' ),
		);

		// Exclude administrators and shop managers for security
		$args['role__not_in'] = array( 'administrator', 'shop_manager' );

		$user_query = new \WP_User_Query( $args );
		$users = $user_query->get_results();

		$results = array();
		foreach ( $users as $user ) {
			// Get additional user info
			$group_name = \B2BSalesKit\Core\B2BSK_Helper::get_user_group_name( $user->ID );
			$is_b2b = \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user->ID );
			
			// Format display text
			$display_text = sprintf(
				'%s (%s)',
				$user->display_name,
				$user->user_email
			);
			
			if ( $group_name ) {
				$display_text .= ' - ' . $group_name;
			}
			
			if ( $is_b2b ) {
				$display_text .= ' [B2B]';
			}

			$results[] = array(
				'id'   => $user->ID,
				'text' => $display_text,
			);
		}

		wp_send_json_success( array( 'results' => $results ) );
	}
	*/
}
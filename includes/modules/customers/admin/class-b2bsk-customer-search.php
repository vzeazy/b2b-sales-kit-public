<?php
/**
 * Customer Search Functionality
 *
 * Handles AJAX customer search and selection functionality extracted from quickorder module.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Customers/Admin
 */

namespace B2BSalesKit\Modules\Customers\Admin;

/**
 * Customer search class.
 */
class B2BSK_Customer_Search {

	/**
	 * Initialize the customer search functionality.
	 */
	public function init() {
		// Register AJAX handlers
		add_action( 'wp_ajax_b2bsk_customer_search', array( $this, 'ajax_search_customers' ) );
		add_action( 'wp_ajax_b2bsk_get_customer_by_id', array( $this, 'ajax_get_customer_by_id' ) );
		
		// Legacy support for quickorder AJAX handlers (for backward compatibility)
		add_action( 'wp_ajax_b2bsk_quickorder_search_customers', array( $this, 'ajax_search_customers' ) );
	}

	/**
	 * AJAX handler for searching customers.
	 * 
	 * Extracted from quickorder module with performance optimizations.
	 */
	public function ajax_search_customers() {
		// Determine which nonce to check based on the action
		$action = isset( $_REQUEST['action'] ) ? sanitize_text_field( $_REQUEST['action'] ) : '';
		$nonce_action = ( $action === 'b2bsk_quickorder_search_customers' ) ? 
			'b2bsk_quickorder_search_customers' : 'b2bsk_customer_search';
		
		// Verify nonce
		if ( ! check_ajax_referer( $nonce_action, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to search customers.', 'b2b-sales-kit' ) ) );
		}

		// Get search term
		$search_term = isset( $_GET['term'] ) ? sanitize_text_field( $_GET['term'] ) : '';
		
		// Get minimum characters setting
		$customers_module = b2bsk()->get_core()->get_module( 'customers' );
		$min_chars = $customers_module ? $customers_module->get_setting( 'search_min_chars', 2 ) : 2;
		
		if ( strlen( $search_term ) < $min_chars ) {
			wp_send_json_error( array( 'message' => sprintf( 
				__( 'Please enter at least %d characters.', 'b2b-sales-kit' ), 
				$min_chars 
			) ) );
		}

		// Get results limit setting
		$results_limit = $customers_module ? $customers_module->get_setting( 'search_results_limit', 20 ) : 20;

		// Search for users
		$args = array(
			'search'         => '*' . $search_term . '*',
			'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			'number'         => $results_limit,
			'orderby'        => 'display_name',
			'order'          => 'ASC',
			'fields'         => array( 'ID', 'user_login', 'user_email', 'display_name' ),
		);

		// Exclude administrators and shop managers for security
		$args['role__not_in'] = array( 'administrator', 'shop_manager' );

		$user_query = new \WP_User_Query( $args );
		$users = $user_query->get_results();

		if ( empty( $users ) ) {
			wp_send_json_success( array( 'results' => array() ) );
		}

		// Bulk load all user meta to avoid N+1 queries
		$user_ids = wp_list_pluck( $users, 'ID' );
		$meta_keys = array( '_b2bsk_group_id', '_b2bsk_customergroup', '_b2bsk_is_b2b' );
		$bulk_meta = \B2BSalesKit\Core\B2BSK_Helper::bulk_get_user_meta( $user_ids, $meta_keys );

		// Collect unique group IDs for bulk loading
		$group_ids = array();
		foreach ( $bulk_meta as $user_id => $meta ) {
			$group_id = ! empty( $meta['_b2bsk_group_id'] ) ? $meta['_b2bsk_group_id'] : 
						( ! empty( $meta['_b2bsk_customergroup'] ) ? $meta['_b2bsk_customergroup'] : null );
			if ( $group_id ) {
				$group_ids[] = $group_id;
			}
		}

		// Bulk load group names
		$groups = array();
		if ( ! empty( $group_ids ) ) {
			$group_posts = get_posts( array(
				'post_type'      => 'b2bsk_group',
				'post__in'       => array_unique( $group_ids ),
				'posts_per_page' => -1,
				'orderby'        => 'none',
			) );

			foreach ( $group_posts as $group ) {
				$groups[ $group->ID ] = $group->post_title;
			}
		}

		// Process results using bulk-loaded data
		$results = array();
		foreach ( $users as $user ) {
			$user_meta = isset( $bulk_meta[ $user->ID ] ) ? $bulk_meta[ $user->ID ] : array();
			
			// Get group ID and name from bulk-loaded data
			$group_id = ! empty( $user_meta['_b2bsk_group_id'] ) ? $user_meta['_b2bsk_group_id'] : 
						( ! empty( $user_meta['_b2bsk_customergroup'] ) ? $user_meta['_b2bsk_customergroup'] : null );
			$group_name = $group_id && isset( $groups[ $group_id ] ) ? $groups[ $group_id ] : '';
			
			// Determine B2B status from bulk-loaded data
			$is_b2b = ( isset( $user_meta['_b2bsk_is_b2b'] ) && 'yes' === $user_meta['_b2bsk_is_b2b'] ) || ! empty( $group_id );
			
			// Format display text
			$display_text = sprintf(
				'%s (%s)',
				esc_html( $user->display_name ),
				esc_html( $user->user_email )
			);
			
			if ( $group_name ) {
				$display_text .= ' - ' . esc_html( $group_name );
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

	/**
	 * AJAX handler to get customer by ID for URL persistence.
	 * 
	 * Extracted from quickorder module.
	 */
	public function ajax_get_customer_by_id() {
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

		$user = get_user_by( 'id', $customer_id );
		if ( ! $user ) {
			wp_send_json_error( array( 'message' => __( 'Customer not found.', 'b2b-sales-kit' ) ) );
		}

		// Build display text similar to search results
		$display_text = $user->display_name . ' (' . $user->user_email . ')';
		
		// Check if B2B user and get group
		$is_b2b = \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user->ID );
		if ( $is_b2b ) {
			$group_name = \B2BSalesKit\Core\B2BSK_Helper::get_user_group_name( $user->ID );
			if ( $group_name ) {
				$display_text .= ' - ' . $group_name;
			}
			$display_text .= ' [B2B]';
		}

		wp_send_json_success( array(
			'id' => $user->ID,
			'display_name' => $display_text
		) );
	}

	/**
	 * Get customer details for display.
	 *
	 * @param int $customer_id Customer ID.
	 * @return array|false Customer details or false if not found.
	 */
	public function get_customer_details( $customer_id ) {
		if ( ! $customer_id ) {
			return false;
		}

		$user = get_user_by( 'id', $customer_id );
		if ( ! $user ) {
			return false;
		}

		// Get B2B information
		$is_b2b = \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user->ID );
		$group_id = \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user->ID );
		$group_name = $group_id ? \B2BSalesKit\Core\B2BSK_Helper::get_user_group_name( $user->ID ) : '';

		// Get approval status
		$approval_status = get_user_meta( $user->ID, '_b2bsk_account_approved', true );
		if ( empty( $approval_status ) ) {
			$approval_status = $is_b2b ? 'approved' : 'n/a';
		}

		return array(
			'id' => $user->ID,
			'display_name' => $user->display_name,
			'email' => $user->user_email,
			'username' => $user->user_login,
			'is_b2b' => $is_b2b,
			'group_id' => $group_id,
			'group_name' => $group_name,
			'approval_status' => $approval_status,
			'formatted_display' => $this->format_customer_display( $user, $group_name, $is_b2b ),
		);
	}

	/**
	 * Format customer display text.
	 *
	 * @param \WP_User $user User object.
	 * @param string   $group_name Group name.
	 * @param bool     $is_b2b Whether user is B2B.
	 * @return string Formatted display text.
	 */
	private function format_customer_display( $user, $group_name = '', $is_b2b = false ) {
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

		return $display_text;
	}

	/**
	 * Search customers with filters.
	 *
	 * @param array $args Search arguments.
	 * @return array Search results.
	 */
	public function search_customers( $args = array() ) {
		$defaults = array(
			'search' => '',
			'number' => 20,
			'include_b2c' => true,
			'include_b2b' => true,
			'group_id' => 0,
			'approval_status' => '',
		);

		$args = wp_parse_args( $args, $defaults );

		$user_query_args = array(
			'number' => absint( $args['number'] ),
			'orderby' => 'display_name',
			'order' => 'ASC',
			'fields' => array( 'ID', 'user_login', 'user_email', 'display_name' ),
			'role__not_in' => array( 'administrator', 'shop_manager' ),
		);

		// Add search term
		if ( ! empty( $args['search'] ) ) {
			$user_query_args['search'] = '*' . sanitize_text_field( $args['search'] ) . '*';
			$user_query_args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}

		// Add meta query for B2B/B2C filtering
		$meta_query = array();

		if ( ! $args['include_b2b'] || ! $args['include_b2c'] ) {
			if ( $args['include_b2b'] && ! $args['include_b2c'] ) {
				$meta_query[] = array(
					'key' => '_b2bsk_is_b2b',
					'value' => 'yes',
					'compare' => '=',
				);
			} elseif ( $args['include_b2c'] && ! $args['include_b2b'] ) {
				$meta_query[] = array(
					'relation' => 'OR',
					array(
						'key' => '_b2bsk_is_b2b',
						'value' => 'yes',
						'compare' => '!=',
					),
					array(
						'key' => '_b2bsk_is_b2b',
						'compare' => 'NOT EXISTS',
					),
				);
			}
		}

		// Filter by group
		if ( ! empty( $args['group_id'] ) ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key' => '_b2bsk_group_id',
					'value' => absint( $args['group_id'] ),
					'compare' => '=',
				),
				array(
					'key' => '_b2bsk_customergroup',
					'value' => absint( $args['group_id'] ),
					'compare' => '=',
				),
			);
		}

		// Filter by approval status
		if ( ! empty( $args['approval_status'] ) ) {
			$meta_query[] = array(
				'key' => '_b2bsk_account_approved',
				'value' => sanitize_text_field( $args['approval_status'] ),
				'compare' => '=',
			);
		}

		if ( ! empty( $meta_query ) ) {
			$user_query_args['meta_query'] = $meta_query;
		}

		$user_query = new \WP_User_Query( $user_query_args );
		return $user_query->get_results();
	}
}
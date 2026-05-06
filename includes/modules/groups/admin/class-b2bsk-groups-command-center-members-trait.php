<?php
/**
 * Groups Command Center members AJAX trait.
 *
 * @package B2BSalesKit
 * @subpackage Groups
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Groups\Admin;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Member management actions extracted from the command center admin controller.
 */
trait B2BSK_Groups_Command_Center_Members_Trait {
	private function ajax_get_group_members() {
		try {
			// Verify specific nonce
			if ( ! check_ajax_referer( 'b2bsk_command_center_get_group_members', 'nonce', false ) ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
				return;
			}

			$group_id = isset( $_POST['group_id'] ) ? sanitize_text_field( $_POST['group_id'] ) : '';
			$page = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
			$per_page = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 20;
			$search = isset( $_POST['search'] ) ? sanitize_text_field( $_POST['search'] ) : '';
			$orderby = isset( $_POST['orderby'] ) ? sanitize_text_field( $_POST['orderby'] ) : 'display_name';
			$order = isset( $_POST['order'] ) ? sanitize_text_field( $_POST['order'] ) : 'ASC';

			if ( ! $group_id ) {
				wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ), 400 );
				return;
			}
			
			// Handle B2C group differently
			if ( 'b2c' === $group_id ) {
				$this->ajax_get_b2c_members( $page, $per_page, $search, $orderby, $order );
				return;
			}
			
			// Ensure group_id is numeric for B2B groups
			$group_id = absint( $group_id );
			if ( ! $group_id ) {
				wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ), 400 );
				return;
			}

			// Validate orderby parameter
			$allowed_orderby = array( 'display_name', 'user_email', 'total_spent', 'order_count', 'last_active', 'date_added' );
			if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
				$orderby = 'display_name';
			}

			// Validate order parameter
			$order = strtoupper( $order );
			if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
				$order = 'ASC';
			}

			global $wpdb;

			// Build search conditions
			$search_sql = '';
			$search_params = array( $group_id, $group_id );
			
			if ( ! empty( $search ) ) {
				$search_sql = " AND (u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s)";
				$search_term = '%' . $wpdb->esc_like( $search ) . '%';
				$search_params[] = $search_term;
				$search_params[] = $search_term;
				$search_params[] = $search_term;
			}

			// Calculate offset
			$offset = ( $page - 1 ) * $per_page;

			// Base query for getting group members
			$base_query = "
				SELECT DISTINCT u.ID, u.display_name, u.user_email, u.user_registered
				FROM {$wpdb->users} u
				INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id
				WHERE (
					(um.meta_key = '_b2bsk_group_id' AND um.meta_value = %s)
					OR
					(um.meta_key = '_b2bsk_customergroup' AND um.meta_value = %s)
				)
				{$search_sql}
			";

			// Get total count
			$count_query = "SELECT COUNT(*) FROM ({$base_query}) as total";
			$total_members = $wpdb->get_var( $wpdb->prepare( $count_query, $search_params ) );

			// Build order clause based on orderby parameter
			$order_clause = '';
			switch ( $orderby ) {
				case 'user_email':
					$order_clause = "ORDER BY u.user_email {$order}";
					break;
				case 'date_added':
					$order_clause = "ORDER BY u.user_registered {$order}";
					break;
				case 'total_spent':
				case 'order_count':
				case 'last_active':
					// These will be handled after the query since they require additional calculations
					$order_clause = "ORDER BY u.display_name ASC";
					break;
				default:
					$order_clause = "ORDER BY u.display_name {$order}";
			}

			// Get paginated results
			$paginated_query = $base_query . " {$order_clause} LIMIT %d OFFSET %d";
			$query_params = array_merge( $search_params, array( $per_page, $offset ) );

			$users = $wpdb->get_results( $wpdb->prepare( $paginated_query, $query_params ) );

			$members_data = array();
			$temp_sort_data = array();

			foreach ( $users as $user ) {
				// Get user statistics with caching
				$cache_key = 'b2b_sales_kit_member_stats_' . $user->ID;
				$cached_stats = get_transient( $cache_key );
				
				if ( false === $cached_stats ) {
					// Get order statistics
					$orders_count = function_exists( 'wc_get_customer_order_count' ) ? wc_get_customer_order_count( $user->ID ) : 0;
					$total_spent = function_exists( 'wc_get_customer_total_spent' ) ? wc_get_customer_total_spent( $user->ID ) : 0;
					
					// Get last order date for last active
					$last_order = null;
					if ( function_exists( 'wc_get_orders' ) ) {
						$recent_orders = wc_get_orders( array(
							'customer_id' => $user->ID,
							'limit' => 1,
							'orderby' => 'date',
							'order' => 'DESC',
						) );
						if ( ! empty( $recent_orders ) ) {
							$last_order = $recent_orders[0]->get_date_created()->format( 'Y-m-d H:i:s' );
						}
					}
					
					$cached_stats = array(
						'orders_count' => $orders_count,
						'total_spent' => $total_spent,
						'last_order' => $last_order,
					);
					
					// Cache for 5 minutes
					set_transient( $cache_key, $cached_stats, 5 * MINUTE_IN_SECONDS );
				}

				$member_data = array(
					'ID' => $user->ID,
					'display_name' => $user->display_name,
					'user_email' => $user->user_email,
					'total_spent' => floatval( $cached_stats['total_spent'] ),
					'order_count' => intval( $cached_stats['orders_count'] ),
					'last_active' => $cached_stats['last_order'] ?: $user->user_registered,
					'date_added' => $user->user_registered,
				);

				$members_data[] = $member_data;
				
				// Store data for potential sorting
				if ( in_array( $orderby, array( 'total_spent', 'order_count', 'last_active' ), true ) ) {
					$temp_sort_data[] = $member_data;
				}
			}

			// Sort by computed fields if needed
			if ( in_array( $orderby, array( 'total_spent', 'order_count', 'last_active' ), true ) ) {
				usort( $members_data, function( $a, $b ) use ( $orderby, $order ) {
					$result = 0;
					switch ( $orderby ) {
						case 'total_spent':
							$result = $a['total_spent'] <=> $b['total_spent'];
							break;
						case 'order_count':
							$result = $a['order_count'] <=> $b['order_count'];
							break;
						case 'last_active':
							$result = strtotime( $a['last_active'] ) <=> strtotime( $b['last_active'] );
							break;
					}
					return ( 'DESC' === $order ) ? -$result : $result;
				} );
			}

			// Generate HTML for each member row
			$rows_html = '';
			foreach ( $members_data as $member ) {
				$rows_html .= $this->render_member_row( $member );
			}

			// Calculate pagination info
			$total_pages = ceil( $total_members / $per_page );

			wp_send_json_success( array(
				'html' => $rows_html,
				'pagination' => array(
					'current_page' => $page,
					'total_pages' => $total_pages,
					'total_members' => intval( $total_members ),
					'per_page' => $per_page,
				),
			) );

		} catch ( \Throwable $e ) {
			error_log( 'B2BSK Command Center Error (get_group_members): ' . $e->getMessage() . "\n" . $e->getTraceAsString() );
			wp_send_json_error( array( 
				'message' => __( 'An unexpected error occurred: ', 'b2b-sales-kit' ) . $e->getMessage(),
				'code' => 500
			) );
		}
	}

	/**
	 * AJAX handler for getting members data (simplified version for AJAX table).
	 */
	private function ajax_get_members() {
		try {
			error_log( 'ajax_get_members: starting' );
			$group_id = isset( $_POST['group_id'] ) ? sanitize_text_field( $_POST['group_id'] ) : '';
			$page = isset( $_POST['paged'] ) ? absint( $_POST['paged'] ) : 1;
			$per_page = 20;
			$search = isset( $_POST['search'] ) ? sanitize_text_field( $_POST['search'] ) : '';
			$orderby = isset( $_POST['orderby'] ) ? sanitize_text_field( $_POST['orderby'] ) : 'display_name';
			$order = isset( $_POST['order'] ) ? sanitize_text_field( $_POST['order'] ) : 'asc';

			error_log( "ajax_get_members: group_id=$group_id, search=$search" );

			if ( ! $group_id ) {
				wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ) );
				return;
			}
			
			// Handle B2C group differently.
			if ( 'b2c' === $group_id ) {
				$this->ajax_get_b2c_members( $page, $per_page, $search, $orderby, $order );
				return;
			}
			
			// Ensure group_id is numeric for B2B groups.
			$group_id = absint( $group_id );
			if ( ! $group_id ) {
				wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ) );
				return;
			}

			// Validate orderby parameter.
			$allowed_orderby = array( 'display_name', 'user_email', 'total_spent', 'order_count', 'last_active', 'date_added' );
			if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
				$orderby = 'display_name';
			}

			// Validate order parameter.
			$order = strtoupper( $order );
			if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
				$order = 'ASC';
			}

			global $wpdb;

			// Build search conditions.
			$search_sql = '';
			$search_params = array( $group_id, $group_id );
			
			if ( ! empty( $search ) ) {
				$search_sql = " AND (u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s)";
				$search_term = '%' . $wpdb->esc_like( $search ) . '%';
				$search_params[] = $search_term;
				$search_params[] = $search_term;
				$search_params[] = $search_term;
			}

			// Calculate offset.
			$offset = ( $page - 1 ) * $per_page;

			// Check if sorting by computed fields that need WooCommerce order data.
			$computed_orderby_fields = array( 'order_count', 'total_spent', 'last_active' );
			$is_computed_sort = in_array( $orderby, $computed_orderby_fields, true );

			// Determine if using HPOS (High-Performance Order Storage).
			$is_hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) 
				&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();



			if ( $is_computed_sort ) {
				// Use SQL JOINs with WooCommerce order data for proper sorting.
				if ( $is_hpos ) {
					$orders_table = $wpdb->prefix . 'wc_orders';
					$order_stats_subquery = "
						SELECT customer_id,
							   COUNT(*) AS order_count,
							   SUM(total_amount) AS total_spent,
							   MAX(date_created_gmt) AS last_order_date
						FROM {$orders_table}
						WHERE type = 'shop_order'
						  AND status NOT IN ('wc-trash', 'wc-cancelled', 'trash', 'cancelled')
						GROUP BY customer_id
					";
				} else {
					$order_stats_subquery = "
						SELECT pm.meta_value AS customer_id,
							   COUNT(*) AS order_count,
							   SUM(pm_total.meta_value) AS total_spent,
							   MAX(p.post_date_gmt) AS last_order_date
						FROM {$wpdb->posts} p
						INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_customer_user'
						LEFT JOIN {$wpdb->postmeta} pm_total ON p.ID = pm_total.post_id AND pm_total.meta_key = '_order_total'
						WHERE p.post_type = 'shop_order'
						  AND p.post_status NOT IN ('wc-trash', 'wc-cancelled', 'trash', 'cancelled')
						  AND pm.meta_value > 0
						GROUP BY pm.meta_value
					";
				}

				// Build the main query with computed sort columns.
				$base_query = "
					SELECT DISTINCT u.ID, u.display_name, u.user_email, u.user_registered,
						   COALESCE(order_stats.order_count, 0) AS computed_order_count,
						   COALESCE(order_stats.total_spent, 0) AS computed_total_spent,
						   order_stats.last_order_date AS computed_last_active
					FROM {$wpdb->users} u
					INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id
					LEFT JOIN ({$order_stats_subquery}) AS order_stats ON u.ID = order_stats.customer_id
					WHERE (
						(um.meta_key = '_b2bsk_group_id' AND um.meta_value = %s) 
						OR 
						(um.meta_key = '_b2bsk_customergroup' AND um.meta_value = %s)
					)
					{$search_sql}
				";

				// Count query for pagination.
				$count_query = "
					SELECT COUNT(DISTINCT u.ID)
					FROM {$wpdb->users} u
					INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id
					WHERE (
						(um.meta_key = '_b2bsk_group_id' AND um.meta_value = %s) 
						OR 
						(um.meta_key = '_b2bsk_customergroup' AND um.meta_value = %s)
					)
					{$search_sql}
				";

				error_log( 'ajax_get_members: running count query' );
				$total_members = $wpdb->get_var( $wpdb->prepare( $count_query, $search_params ) );
				error_log( "ajax_get_members: total_members=$total_members" );

				// Determine which computed column to sort by.
				switch ( $orderby ) {
					case 'order_count':
						$sort_column = 'computed_order_count';
						break;
					case 'total_spent':
						$sort_column = 'computed_total_spent';
						break;
					case 'last_active':
						$sort_column = 'computed_last_active';
						break;
					default:
						$sort_column = 'u.display_name';
				}

				// Add ordering and pagination.
				// For last_active, handle NULL values (users with no orders).
				if ( 'last_active' === $orderby ) {
					// NULLs go last when sorting DESC, first when ASC.
					if ( 'DESC' === $order ) {
						$base_query .= " ORDER BY {$sort_column} IS NULL ASC, {$sort_column} {$order}";
					} else {
						$base_query .= " ORDER BY {$sort_column} IS NULL DESC, {$sort_column} {$order}";
					}
				} else {
					$base_query .= " ORDER BY {$sort_column} {$order}";
				}
				$base_query .= " LIMIT %d OFFSET %d";
				$search_params[] = $per_page;
				$search_params[] = $offset;

				error_log( 'ajax_get_members: running main results query (computed sort)' );
				$users = $wpdb->get_results( $wpdb->prepare( $base_query, $search_params ) );
				error_log( 'ajax_get_members: users fetched count=' . count($users) );

			} else {
				// Standard sorting by database columns.
				$base_query = "
					SELECT DISTINCT u.ID, u.display_name, u.user_email, u.user_registered
					FROM {$wpdb->users} u
					INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id
					WHERE (
						(um.meta_key = '_b2bsk_group_id' AND um.meta_value = %s) 
						OR 
						(um.meta_key = '_b2bsk_customergroup' AND um.meta_value = %s)
					)
					{$search_sql}
				";

				// Count query for pagination.
				$count_query = str_replace(
					'SELECT DISTINCT u.ID, u.display_name, u.user_email, u.user_registered',
					'SELECT COUNT(DISTINCT u.ID)',
					$base_query
				);

				error_log( 'ajax_get_members: running count query' );
				$total_members = $wpdb->get_var( $wpdb->prepare( $count_query, $search_params ) );
				error_log( "ajax_get_members: total_members=$total_members" );

				// Determine sort column.
				$db_orderby = 'u.display_name';
				if ( 'user_email' === $orderby ) {
					$db_orderby = 'u.user_email';
				} elseif ( 'date_added' === $orderby ) {
					$db_orderby = 'u.user_registered';
				}

				// Add ordering and pagination.
				$base_query .= " ORDER BY {$db_orderby} {$order} LIMIT %d OFFSET %d";
				$search_params[] = $per_page;
				$search_params[] = $offset;

				error_log( 'ajax_get_members: running main results query' );
				$users = $wpdb->get_results( $wpdb->prepare( $base_query, $search_params ) );
				error_log( 'ajax_get_members: users fetched count=' . count($users) );
			}
			
			if ( empty( $users ) ) {
				wp_send_json_success( array(
					'members' => array(),
					'pagination' => array(
						'currentPage' => $page,
						'totalPages' => ceil( $total_members / $per_page ),
						'totalMembers' => (int) $total_members,
						'perPage' => $per_page,
					),
				) );
				return;
			}

			// Process members data.
			$members_data = array();
			foreach ( $users as $user ) {
				error_log( "ajax_get_members: processing user={$user->ID}" );
				
				// Use pre-computed values if available (from computed sort query).
				if ( $is_computed_sort && isset( $user->computed_order_count ) ) {
					$order_count = (int) $user->computed_order_count;
					$total_spent = (float) $user->computed_total_spent;
						$last_order_timestamp = $user->computed_last_active ? strtotime( $user->computed_last_active ) : null;
				} else {
					// Check for cached stats
				$cache_key = 'b2b_sales_kit_member_stats_' . $user->ID;
				$cached_stats = get_transient( $cache_key );
				
				if ( false === $cached_stats ) {
					// Fetch stats individually for non-computed sorts.
					$stats = $this->get_member_order_stats( $user->ID );
					$total_spent = (float) $stats['total_spent'];
					$order_count = (int) $stats['order_count'];
					$last_order_timestamp = $stats['last_order_timestamp'];
					
					// Cache for 5 minutes
					set_transient( $cache_key, array(
						'total_spent' => $total_spent,
						'orders_count' => $order_count,
						'last_order' => $last_order_timestamp,
					), 5 * MINUTE_IN_SECONDS );
				} else {
					$total_spent = (float) $cached_stats['total_spent'];
					$order_count = (int) $cached_stats['orders_count'];
					$last_order_timestamp = $cached_stats['last_order'];
				}
				}
				
				// Get WooCommerce billing info for better customer identification.
				$billing_first = get_user_meta( $user->ID, 'billing_first_name', true );
				$billing_last = get_user_meta( $user->ID, 'billing_last_name', true );
				$billing_company = get_user_meta( $user->ID, 'billing_company', true );
				$billing_phone = get_user_meta( $user->ID, 'billing_phone', true );
				
				// Build a proper customer name: prefer billing name, fallback to display_name.
				$customer_name = trim( $billing_first . ' ' . $billing_last );
				if ( empty( $customer_name ) ) {
					$customer_name = $user->display_name;
				}
				
				$members_data[] = array(
					'ID' => $user->ID,
					'display_name' => $user->display_name,
					'customer_name' => $customer_name,
					'company' => $billing_company ?: '',
					'phone' => $billing_phone ?: '',
					'user_email' => $user->user_email,
					'total_spent' => $this->format_money( $total_spent ),
					'order_count' => $order_count,
					'last_active' => $last_order_timestamp ? human_time_diff( $last_order_timestamp, time() ) . ' ago' : 'Never',
					'date_added' => date_i18n( 'M j, Y', strtotime( $user->user_registered ) ),
					// Keep raw values for client-side use.
					'total_spent_raw' => $total_spent,
					'last_active_raw' => $last_order_timestamp ? (int) $last_order_timestamp : 0,
				);
			}

			// Note: No post-fetch sorting needed - data is already sorted by SQL.

			// Calculate pagination info.
			$total_pages = ceil( $total_members / $per_page );

			wp_send_json_success( array(
				'members' => $members_data,
				'pagination' => array(
					'currentPage' => $page,
					'totalPages' => $total_pages,
					'totalMembers' => intval( $total_members ),
					'perPage' => $per_page,
				),
			) );
		} catch ( \Throwable $e ) {
			error_log( 'B2BSK Command Center Error (get_members): ' . $e->getMessage() . "\n" . $e->getTraceAsString() );
			$message = __( 'Error loading members.', 'b2b-sales-kit' );
			$message .= ' ' . $e->getMessage();

			wp_send_json_error( array( 'message' => $message ) );
		}
	}

	/**
	 * Get order/spend stats for a user with safe fallbacks when WooCommerce is unavailable.
	 *
	 * @param int $user_id User ID.
	 * @return array{order_count:int,total_spent:float,last_order_timestamp:int|null}
	 */
	private function get_member_order_stats( $user_id ) {
		$stats = array(
			'order_count' => 0,
			'total_spent' => 0.0,
			'last_order_timestamp' => null,
		);

		try {
			if ( function_exists( 'wc_get_customer_order_count' ) ) {
				$stats['order_count'] = (int) wc_get_customer_order_count( $user_id );
			}

			if ( function_exists( 'wc_get_customer_total_spent' ) ) {
				$stats['total_spent'] = (float) wc_get_customer_total_spent( $user_id );
			}

			// Get last order date using SQL for efficiency
			global $wpdb;
			if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && 
			     \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
				$orders_table = $wpdb->prefix . 'wc_orders';
				$last_order_date = $wpdb->get_var( $wpdb->prepare(
					"SELECT date_created_gmt FROM {$orders_table} WHERE customer_id = %d AND status NOT IN ('wc-cancelled', 'wc-trash') ORDER BY date_created_gmt DESC LIMIT 1",
					$user_id
				) );
			} else {
				$last_order_date = $wpdb->get_var( $wpdb->prepare(
					"SELECT p.post_date_gmt FROM {$wpdb->posts} p 
					 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id 
					 WHERE p.post_type = 'shop_order' 
					 AND p.post_status NOT IN ('wc-cancelled', 'wc-trash') 
					 AND pm.meta_key = '_customer_user' 
					 AND pm.meta_value = %d 
					 ORDER BY p.post_date_gmt DESC LIMIT 1",
					$user_id
				) );
			}

			if ( $last_order_date ) {
				$stats['last_order_timestamp'] = strtotime( $last_order_date );
			}
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit Error (member stats): ' . $e->getMessage() );
			}
		}

		return $stats;
	}

	/**
	 * Format money with a non-WooCommerce fallback.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private function format_money( $amount ) {
		$amount = (float) $amount;

		if ( function_exists( 'wc_price' ) ) {
			return wc_price( $amount );
		}

		return '$' . number_format_i18n( $amount, 2 );
	}

	/**
	 * AJAX handler for adding group member.
	 */
	private function ajax_add_group_member() {
		try {
			// Verify specific nonce - temporarily disabled for debugging
			// TODO: Re-enable after nonce issue is resolved
			/*
			if ( ! check_ajax_referer( 'b2bsk_command_center_add_group_member', 'nonce', false ) ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ) );
				return;
			}
			*/

			$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
			$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;

			if ( ! $group_id || ! $user_id ) {
				wp_send_json_error( array( 'message' => __( 'Invalid group or user ID', 'b2b-sales-kit' ) ) );
				return;
			}

			// Verify user exists
			$user = get_user_by( 'ID', $user_id );
			if ( ! $user ) {
				wp_send_json_error( array( 'message' => __( 'User not found', 'b2b-sales-kit' ) ) );
				return;
			}

			// Verify group exists
			$group = get_post( $group_id );
			if ( ! $group || 'b2bsk_group' !== $group->post_type ) {
				wp_send_json_error( array( 'message' => __( 'Group not found', 'b2b-sales-kit' ) ) );
				return;
			}

			// Check if user is already in this group
			$current_group = get_user_meta( $user_id, '_b2bsk_group_id', true );
			if ( $current_group == $group_id ) {
				wp_send_json_error( array( 'message' => __( 'User is already in this group', 'b2b-sales-kit' ) ) );
				return;
			}

			// Update user meta
			$old_group_id = $current_group;
			update_user_meta( $user_id, '_b2bsk_group_id', $group_id );
			update_user_meta( $user_id, '_b2bsk_customergroup', $group_id ); // Legacy support
			update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );

			// Clear caches
			B2BSK_Helper::clear_plugin_transients();
			delete_transient( 'b2b_sales_kit_member_stats_' . $user_id );

			// Fire action hook
			do_action( 'b2bsk_user_assigned_to_group', $user_id, $group_id, $old_group_id );

			wp_send_json_success( array(
				'message' => sprintf(
					/* translators: 1: user name, 2: group name */
					__( 'Successfully added %1$s to %2$s group', 'b2b-sales-kit' ),
					$user->display_name,
					$group->post_title
				),
			) );
		} catch ( \Throwable $e ) {
			error_log( 'B2BSK Command Center Error (add_group_member): ' . $e->getMessage() );
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
	}

	/**
	 * AJAX handler for removing group members.
	 */
	private function ajax_remove_group_members() {
		// Verify specific nonce - temporarily disabled for debugging
		// TODO: Re-enable after nonce issue is resolved
		/*
		if ( ! check_ajax_referer( 'b2bsk_command_center_remove_group_members', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}
		*/

		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
		$user_ids = isset( $_POST['user_ids'] ) ? array_map( 'absint', (array) $_POST['user_ids'] ) : array();

		if ( ! $group_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		if ( empty( $user_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No users selected', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		$removed_count = 0;
		$user_names = array();

		foreach ( $user_ids as $user_id ) {
			$user = get_user_by( 'ID', $user_id );
			if ( ! $user ) {
				continue;
			}

			// Check if user is actually in this group
			$current_group = get_user_meta( $user_id, '_b2bsk_group_id', true );
			if ( $current_group != $group_id ) {
				continue;
			}

			// Remove group assignment
			delete_user_meta( $user_id, '_b2bsk_group_id' );
			delete_user_meta( $user_id, '_b2bsk_customergroup' ); // Legacy support

			// Clear caches
			delete_transient( 'b2b_sales_kit_member_stats_' . $user_id );

			// Fire action hook
			do_action( 'b2bsk_user_removed_from_group', $user_id, $group_id );

			$removed_count++;
			$user_names[] = $user->display_name;
		}

		// Clear plugin transients
		B2BSK_Helper::clear_plugin_transients();

		if ( $removed_count > 0 ) {
			wp_send_json_success( array(
				'message' => sprintf(
					/* translators: %d: number of users removed */
					_n( 'Successfully removed %d user from the group', 'Successfully removed %d users from the group', $removed_count, 'b2b-sales-kit' ),
					$removed_count
				),
				'removed_count' => $removed_count,
			) );
		} else {
			wp_send_json_error( array( 'message' => __( 'No users were removed', 'b2b-sales-kit' ) ), 400 );
		}
	}

	/**
	 * Handle AJAX request to move B2C customers to B2B group.
	 */
	private function ajax_move_to_b2b_group() {
		$user_ids = isset( $_POST['user_ids'] ) ? array_map( 'absint', (array) $_POST['user_ids'] ) : array();
		$target_group_id = isset( $_POST['target_group_id'] ) ? absint( $_POST['target_group_id'] ) : 0;

		if ( empty( $user_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No users selected', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		if ( ! $target_group_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid target group', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Verify target group exists
		$target_group = get_post( $target_group_id );
		if ( ! $target_group || 'b2bsk_group' !== $target_group->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Target group not found', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		$moved_count = 0;
		$user_names = array();

		foreach ( $user_ids as $user_id ) {
			$user = get_user_by( 'ID', $user_id );
			if ( ! $user ) {
				continue;
			}

			// Check if user is currently B2C (not in a B2B group)
			$current_group = get_user_meta( $user_id, '_b2bsk_group_id', true );
			if ( ! empty( $current_group ) && 'b2c' !== $current_group ) {
				// User already in a B2B group, skip
				continue;
			}

			// Convert to B2B and assign to target group
			update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );
			update_user_meta( $user_id, '_b2bsk_group_id', $target_group_id );
			update_user_meta( $user_id, '_b2bsk_customergroup', $target_group_id ); // Legacy support

			// Clear relevant caches
			delete_transient( 'b2b_sales_kit_user_visibility_' . $user_id );
			delete_transient( 'b2b_sales_kit_user_groups_' . $user_id );
			delete_transient( 'b2b_sales_kit_member_stats_' . $user_id );

			// Fire action hook
			do_action( 'b2bsk_user_moved_to_b2b_group', $user_id, $target_group_id );

			$moved_count++;
			$user_names[] = $user->display_name;
		}

		// Clear plugin transients
		\B2BSalesKit\Core\B2BSK_Helper::clear_plugin_transients();

		if ( $moved_count > 0 ) {
			wp_send_json_success( array(
				'message' => sprintf(
					/* translators: %1$d: number of users moved, %2$s: target group name */
					_n( 'Successfully moved %1$d customer to %2$s group', 'Successfully moved %1$d customers to %2$s group', $moved_count, 'b2b-sales-kit' ),
					$moved_count,
					$target_group->post_title
				),
				'moved_count' => $moved_count,
				'target_group' => $target_group->post_title
			) );
		} else {
			wp_send_json_error( array( 'message' => __( 'No customers were moved', 'b2b-sales-kit' ) ), 400 );
		}
	}

	/**
	 * AJAX handler for searching users.
	 */
	private function ajax_search_users() {
		try {
			// Verify specific nonce
			if ( ! check_ajax_referer( 'b2bsk_command_center_search_users', 'nonce', false ) ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
				return;
			}

			$search_term = isset( $_POST['term'] ) ? sanitize_text_field( $_POST['term'] ) : '';
			$page = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
			$per_page = 20;

			if ( empty( $search_term ) ) {
				wp_send_json_success( array(
					'results' => array(),
					'pagination' => array( 'more' => false ),
				) );
				return;
			}

			// Search users
			$user_query = new \WP_User_Query( array(
				'search' => '*' . $search_term . '*',
				'search_columns' => array( 'display_name', 'user_email', 'user_login' ),
				'number' => $per_page,
				'offset' => ( $page - 1 ) * $per_page,
				'orderby' => 'display_name',
				'order' => 'ASC',
			) );

			$users = $user_query->get_results();
			$total_users = $user_query->get_total();

			$results = array();
			foreach ( $users as $user ) {
				// Get current group info
				$current_group_id = get_user_meta( $user->ID, '_b2bsk_group_id', true );
				$group_name = '';
				if ( $current_group_id ) {
					$group = get_post( $current_group_id );
					$group_name = $group ? $group->post_title : __( 'Unknown Group', 'b2b-sales-kit' );
				}

				$results[] = array(
					'id' => $user->ID,
					'text' => sprintf( '%s (%s)', $user->display_name, $user->user_email ),
					'name' => $user->display_name,
					'email' => $user->user_email,
					'current_group' => $group_name,
				);
			}

			wp_send_json_success( array(
				'results' => $results,
				'pagination' => array(
					'more' => ( $page * $per_page ) < $total_users
				),
			) );

		} catch ( \Throwable $e ) {
			error_log( 'B2BSK Command Center Error (search_users): ' . $e->getMessage() );
			wp_send_json_error( array( 
				'message' => __( 'An error occurred while searching: ', 'b2b-sales-kit' ) . $e->getMessage(), 
				'code' => 500 
			) );
		}
	}

	/**
	 * Render a member row for the list table.
	 *
	 * @param array $member Member data.
	 * @return string HTML for the row.
	 */
	private function render_member_row( $member ) {
		$last_active_display = '';
		if ( ! empty( $member['last_active'] ) ) {
			$last_active_display = sprintf(
				'<span title="%s">%s</span>',
				esc_attr( $member['last_active'] ),
				esc_html( human_time_diff( strtotime( $member['last_active'] ) ) . ' ' . __( 'ago', 'b2b-sales-kit' ) )
			);
		} else {
			$last_active_display = '<span class="na">&mdash;</span>';
		}

		$date_added_display = sprintf(
			'<span title="%s">%s</span>',
			esc_attr( $member['date_added'] ),
			esc_html( date_i18n( 'M d, Y', strtotime( $member['date_added'] ) ) )
		);

		$orders_display = '0';
		if ( $member['order_count'] > 0 ) {
			$orders_url = admin_url( 'edit.php?post_type=shop_order&_customer_user=' . $member['ID'] );
			$orders_display = sprintf(
				'<a href="%s" target="_blank">%d</a>',
				esc_url( $orders_url ),
				$member['order_count']
			);
		}

		ob_start();
		?>
		<tr data-user-id="<?php echo esc_attr( $member['ID'] ); ?>">
			<th scope="row" class="check-column">
				<input type="checkbox" name="member[]" value="<?php echo esc_attr( $member['ID'] ); ?>" />
			</th>
			<td class="name column-name has-row-actions column-primary">
				<strong>
					<a href="<?php echo esc_url( get_edit_user_link( $member['ID'] ) ); ?>" target="_blank">
						<?php echo esc_html( $member['display_name'] ); ?>
					</a>
				</strong>
				<div class="row-actions">
					<span class="edit">
						<a href="<?php echo esc_url( get_edit_user_link( $member['ID'] ) ); ?>" target="_blank">
							<?php esc_html_e( 'Edit User', 'b2b-sales-kit' ); ?>
						</a> | 
					</span>
					<span class="delete">
						<a href="#" class="remove-member" data-user-id="<?php echo esc_attr( $member['ID'] ); ?>">
							<?php esc_html_e( 'Remove from Group', 'b2b-sales-kit' ); ?>
						</a>
					</span>
				</div>
			</td>
			<td class="email column-email">
				<a href="mailto:<?php echo esc_attr( $member['user_email'] ); ?>">
					<?php echo esc_html( $member['user_email'] ); ?>
				</a>
			</td>
			<td class="total_spent column-total_spent">
				<?php echo wp_kses_post( wc_price( $member['total_spent'] ) ); ?>
			</td>
			<td class="orders column-orders">
				<?php echo wp_kses_post( $orders_display ); ?>
			</td>
			<td class="last_active column-last_active">
				<?php echo wp_kses_post( $last_active_display ); ?>
			</td>
			<td class="date_added column-date_added">
				<?php echo wp_kses_post( $date_added_display ); ?>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * AJAX handler for updating group name.
	 */
}

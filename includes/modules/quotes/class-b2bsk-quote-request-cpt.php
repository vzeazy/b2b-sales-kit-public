<?php
/**
 * Quote Request Custom Post Type
 *
 * Handles the registration and management of the b2bsk_quote_request CPT,
 * replacing the conversation-based quote system with a dedicated, standalone approach.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Quotes
 */

namespace B2BSalesKit\Modules\Quotes;

/**
 * Quote Request CPT management class.
 */
class B2BSK_Quote_Request_CPT {

	/**
	 * Initialize the CPT management.
	 */
	public function init() {
		add_action( 'init', array( $this, 'register_cpt' ) );
		add_action( 'init', array( $this, 'register_quote_statuses' ) );
	}

	/**
	 * Register the quote request custom post type.
	 */
	public function register_cpt() {
		$labels = array(
			'name'                  => _x( 'Quote Requests', 'Post type general name', 'b2b-sales-kit' ),
			'singular_name'         => _x( 'Quote Request', 'Post type singular name', 'b2b-sales-kit' ),
			'menu_name'             => _x( 'Quote Requests', 'Admin Menu text', 'b2b-sales-kit' ),
			'name_admin_bar'        => _x( 'Quote Request', 'Add New on Toolbar', 'b2b-sales-kit' ),
			'add_new'               => __( 'Add New', 'b2b-sales-kit' ),
			'add_new_item'          => __( 'Add New Quote Request', 'b2b-sales-kit' ),
			'new_item'              => __( 'New Quote Request', 'b2b-sales-kit' ),
			'edit_item'             => __( 'Edit Quote Request', 'b2b-sales-kit' ),
			'view_item'             => __( 'View Quote Request', 'b2b-sales-kit' ),
			'all_items'             => __( 'Quote Requests', 'b2b-sales-kit' ),
			'search_items'          => __( 'Search Quote Requests', 'b2b-sales-kit' ),
			'parent_item_colon'     => __( 'Parent Quote Requests:', 'b2b-sales-kit' ),
			'not_found'             => __( 'No quote requests found.', 'b2b-sales-kit' ),
			'not_found_in_trash'    => __( 'No quote requests found in Trash.', 'b2b-sales-kit' ),
			'featured_image'        => __( 'Quote Request Image', 'b2b-sales-kit' ),
			'set_featured_image'    => __( 'Set quote request image', 'b2b-sales-kit' ),
			'remove_featured_image' => __( 'Remove quote request image', 'b2b-sales-kit' ),
			'use_featured_image'    => __( 'Use as quote request image', 'b2b-sales-kit' ),
			'archives'              => __( 'Quote Request archives', 'b2b-sales-kit' ),
			'insert_into_item'      => __( 'Insert into quote request', 'b2b-sales-kit' ),
			'uploaded_to_this_item' => __( 'Uploaded to this quote request', 'b2b-sales-kit' ),
			'filter_items_list'     => __( 'Filter quote requests list', 'b2b-sales-kit' ),
			'items_list_navigation' => __( 'Quote requests list navigation', 'b2b-sales-kit' ),
			'items_list'            => __( 'Quote requests list', 'b2b-sales-kit' ),
		);

		$args = array(
			'labels'             => $labels,
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => 'b2b-sales-kit',
			'query_var'          => true,
			'capability_type'    => 'product',
			'map_meta_cap'       => true,
			'has_archive'        => false,
			'hierarchical'       => false,
			'menu_position'      => 1,
			'menu_icon'          => 'dashicons-format-quote',
			'supports'           => array( 'title', 'author' ),
			'show_in_rest'       => false,
		);

		register_post_type( 'b2bsk_quote_req', $args );
	}

	/**
	 * Register custom quote statuses.
	 */
	public function register_quote_statuses() {
		// Register custom post statuses for quote management
		register_post_status( 'quote_pending_review', array(
			'label'                     => _x( 'Pending Review', 'Quote status', 'b2b-sales-kit' ),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'Pending Review <span class="count">(%s)</span>', 'Pending Review <span class="count">(%s)</span>', 'b2b-sales-kit' ),
		) );

		register_post_status( 'quote_pending_customer', array(
			'label'                     => _x( 'Pending Customer Response', 'Quote status', 'b2b-sales-kit' ),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'Pending Customer <span class="count">(%s)</span>', 'Pending Customer <span class="count">(%s)</span>', 'b2b-sales-kit' ),
		) );

		register_post_status( 'quote_converted', array(
			'label'                     => _x( 'Converted to Offer', 'Quote status', 'b2b-sales-kit' ),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'Converted <span class="count">(%s)</span>', 'Converted <span class="count">(%s)</span>', 'b2b-sales-kit' ),
		) );

		register_post_status( 'quote_accepted', array(
			'label'                     => _x( 'Accepted', 'Quote status', 'b2b-sales-kit' ),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'Accepted <span class="count">(%s)</span>', 'Accepted <span class="count">(%s)</span>', 'b2b-sales-kit' ),
		) );

		register_post_status( 'quote_rejected', array(
			'label'                     => _x( 'Rejected', 'Quote status', 'b2b-sales-kit' ),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'Rejected <span class="count">(%s)</span>', 'Rejected <span class="count">(%s)</span>', 'b2b-sales-kit' ),
		) );

		register_post_status( 'quote_converted_to_order', array(
			'label'                     => _x( 'Converted to Order', 'Quote status', 'b2b-sales-kit' ),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'Converted to Order <span class="count">(%s)</span>', 'Converted to Order <span class="count">(%s)</span>', 'b2b-sales-kit' ),
		) );

		register_post_status( 'quote_archived', array(
			'label'                     => _x( 'Archived', 'Quote status', 'b2b-sales-kit' ),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'Archived <span class="count">(%s)</span>', 'Archived <span class="count">(%s)</span>', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * Generate a clean, simple quote title for internal use.
	 * Following WooCommerce pattern - minimal title, main info in columns.
	 *
	 * @param array $quote_data Quote data array.
	 * @param int   $quote_number Quote number to use.
	 * @return string Generated quote title.
	 */
	private static function generate_quote_title( $quote_data, $quote_number ) {
		// Simple, clean title for internal use - similar to WooCommerce orders
		return sprintf( __( 'Quote #%s', 'b2b-sales-kit' ), $quote_number );
	}
	
	/**
	 * Get the next sequential quote number.
	 *
	 * @return int Next quote number.
	 */
	private static function get_next_quote_number() {
		$current_number = get_option( 'b2b_sales_kit_quote_number', 1000 );
		$next_number = $current_number + 1;
		update_option( 'b2b_sales_kit_quote_number', $next_number );
		return $next_number;
	}

	/**
	 * Get available quote statuses.
	 *
	 * @return array Array of status => label pairs.
	 */
	public static function get_quote_statuses() {
		return array(
			'quote_pending_review'   => __( 'Pending Review', 'b2b-sales-kit' ),
			'quote_pending_customer' => __( 'Pending Customer Response', 'b2b-sales-kit' ),
			'quote_converted'        => __( 'Converted to Offer', 'b2b-sales-kit' ),
			'quote_converted_to_order' => __( 'Converted to Order', 'b2b-sales-kit' ),
			'quote_accepted'         => __( 'Accepted', 'b2b-sales-kit' ),
			'quote_rejected'         => __( 'Rejected', 'b2b-sales-kit' ),
			'quote_archived'         => __( 'Archived', 'b2b-sales-kit' ),
		);
	}

	/**
	 * Get status label for a given status.
	 *
	 * @param string $status Quote status.
	 * @return string Status label.
	 */
	public static function get_status_label( $status ) {
		$statuses = self::get_quote_statuses();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : $status;
	}

	/**
	 * Create a new quote request.
	 *
	 * @param array $quote_data Quote data.
	 * @return int|WP_Error Quote request ID on success, WP_Error on failure.
	 */
	public static function create_quote_request( $quote_data ) {
		// Validate required fields
		$required_fields = array( 'user_name', 'user_email', 'initial_message' );
		foreach ( $required_fields as $field ) {
			if ( empty( $quote_data[ $field ] ) ) {
				return new \WP_Error( 'missing_required_field', sprintf( __( 'Missing required field: %s', 'b2b-sales-kit' ), $field ) );
			}
		}

		// Validate email
		if ( ! is_email( $quote_data['user_email'] ) ) {
			return new \WP_Error( 'invalid_email', __( 'Invalid email address.', 'b2b-sales-kit' ) );
		}

		// Generate quote title and number
		$quote_number = self::get_next_quote_number();
		$quote_title = self::generate_quote_title( $quote_data, $quote_number );
		
		// Create the post
		$post_data = array(
			'post_title'   => $quote_title,
			'post_type'    => 'b2bsk_quote_req',
			'post_status'  => 'quote_pending_review',
			'post_author'  => $quote_data['user_id'] ?? 0,
			'post_content' => '', // We store initial message in meta
		);

		$quote_id = wp_insert_post( $post_data );

		if ( is_wp_error( $quote_id ) ) {
			return $quote_id;
		}

		// Add meta data
		$meta_data = array(
			'_b2bsk_quote_user_id'             => $quote_data['user_id'] ?? 0,
			'_b2bsk_quote_user_name'           => sanitize_text_field( $quote_data['user_name'] ),
			'_b2bsk_quote_user_email'          => sanitize_email( $quote_data['user_email'] ),
			'_b2bsk_quote_initial_message'     => sanitize_textarea_field( $quote_data['initial_message'] ),
			'_b2bsk_quote_items'               => $quote_data['items'] ?? array(),
			'_b2bsk_quote_status'              => 'pending_review',
			'_b2bsk_quote_admin_response'      => '',
			'_b2bsk_quote_group_id'            => $quote_data['group_id'] ?? 0,
			'_b2bsk_quote_offer_id'            => 0,
			'_b2bsk_quote_custom_fields'       => $quote_data['custom_fields'] ?? array(),
			'_b2bsk_quote_context'             => $quote_data['context'] ?? 'general',
			'_b2bsk_quote_submission_date'     => current_time( 'mysql' ),
			'_b2bsk_quote_last_updated_date'   => current_time( 'mysql' ),
		);

		foreach ( $meta_data as $key => $value ) {
			update_post_meta( $quote_id, $key, $value );
		}
		
		// Store the quote number for reference
		update_post_meta( $quote_id, '_b2bsk_quote_number', $quote_number );

		// Fire action for other modules to hook into
		do_action( 'b2bsk_quote_request_created', $quote_id, $quote_data );

		return $quote_id;
	}

	/**
	 * Update quote request.
	 *
	 * @param int   $quote_id Quote request ID.
	 * @param array $update_data Data to update.
	 * @return bool Success status.
	 */
	public static function update_quote_request( $quote_id, $update_data ) {
		$quote = get_post( $quote_id );
		if ( ! $quote || 'b2bsk_quote_req' !== $quote->post_type ) {
			return false;
		}

		$old_status = get_post_meta( $quote_id, '_b2bsk_quote_status', true );

		// Update allowed meta fields
		$allowed_meta_fields = array(
			'_b2bsk_quote_status',
			'_b2bsk_quote_admin_response',
			'_b2bsk_quote_offer_id',
		);

		$updated = false;
		foreach ( $allowed_meta_fields as $meta_key ) {
			$field_key = str_replace( '_b2bsk_quote_', '', $meta_key );
			if ( isset( $update_data[ $field_key ] ) ) {
				update_post_meta( $quote_id, $meta_key, $update_data[ $field_key ] );
				$updated = true;
			}
		}

		// Update post status if status changed
		if ( isset( $update_data['status'] ) ) {
			$new_status = 'quote_' . $update_data['status'];
			if ( in_array( $new_status, array_keys( self::get_quote_statuses() ), true ) ) {
				wp_update_post( array(
					'ID'          => $quote_id,
					'post_status' => $new_status,
				) );
				update_post_meta( $quote_id, '_b2bsk_quote_status', $update_data['status'] );
				$updated = true;
			}
		}

		// Update last modified date
		if ( $updated ) {
			update_post_meta( $quote_id, '_b2bsk_quote_last_updated_date', current_time( 'mysql' ) );
			
			// Fire action for status changes
			if ( isset( $update_data['status'] ) && $update_data['status'] !== $old_status ) {
				/**
				 * Fires when a quote's status is changed.
				 *
				 * @since 1.1.0
				 * @param int    $quote_id   The quote request ID.
				 * @param string $new_status The new status.
				 * @param string $old_status The old status.
				 */
				do_action( 'b2bsk_quote_status_changed', $quote_id, $update_data['status'], $old_status );
			}
			
			// Fire action for admin responses
			if ( isset( $update_data['admin_response'] ) && ! empty( $update_data['admin_response'] ) ) {
				do_action( 'b2bsk_quote_admin_responded', $quote_id, $update_data['admin_response'] );
			}
		}

		return $updated;
	}

	/**
	 * Get quote request data.
	 *
	 * @param int $quote_id Quote request ID.
	 * @return array|false Quote data or false if not found.
	 */
	public static function get_quote_request( $quote_id ) {
		$quote = get_post( $quote_id );
		if ( ! $quote || 'b2bsk_quote_req' !== $quote->post_type ) {
			return false;
		}

		$meta_data = get_post_meta( $quote_id );
		$quote_data = array(
			'id'                => $quote_id,
			'title'             => $quote->post_title,
			'quote_number'      => get_post_meta( $quote_id, '_b2bsk_quote_number', true ),
			'user_id'           => get_post_meta( $quote_id, '_b2bsk_quote_user_id', true ),
			'user_name'         => get_post_meta( $quote_id, '_b2bsk_quote_user_name', true ),
			'user_email'        => get_post_meta( $quote_id, '_b2bsk_quote_user_email', true ),
			'initial_message'   => get_post_meta( $quote_id, '_b2bsk_quote_initial_message', true ),
			'items'             => get_post_meta( $quote_id, '_b2bsk_quote_items', true ),
			'status'            => get_post_meta( $quote_id, '_b2bsk_quote_status', true ),
			'admin_response'    => get_post_meta( $quote_id, '_b2bsk_quote_admin_response', true ),
			'group_id'          => get_post_meta( $quote_id, '_b2bsk_quote_group_id', true ),
			'offer_id'          => get_post_meta( $quote_id, '_b2bsk_quote_offer_id', true ),
			'custom_fields'     => get_post_meta( $quote_id, '_b2bsk_quote_custom_fields', true ),
			'context'           => get_post_meta( $quote_id, '_b2bsk_quote_context', true ),
			'submission_date'   => get_post_meta( $quote_id, '_b2bsk_quote_submission_date', true ),
			'last_updated_date' => get_post_meta( $quote_id, '_b2bsk_quote_last_updated_date', true ),
			'post_status'       => $quote->post_status,
		);

		// Ensure arrays
		if ( ! is_array( $quote_data['items'] ) ) {
			$quote_data['items'] = array();
		}
		if ( ! is_array( $quote_data['custom_fields'] ) ) {
			$quote_data['custom_fields'] = array();
		}

		return $quote_data;
	}

	/**
	 * Get quote requests for a user.
	 *
	 * @param int   $user_id User ID.
	 * @param array $args    Additional query arguments.
	 * @return array Quote requests.
	 */
	public static function get_user_quote_requests( $user_id, $args = array() ) {
		$defaults = array(
			'post_type'      => 'b2bsk_quote_req',
			'post_status'    => array_keys( self::get_quote_statuses() ),
			'posts_per_page' => -1,
			'meta_key'       => '_b2bsk_quote_submission_date',
			'orderby'        => 'meta_value',
			'order'          => 'DESC',
			'meta_query'     => array(
				array(
					'key'   => '_b2bsk_quote_user_id',
					'value' => $user_id,
				),
			),
		);

		$args = wp_parse_args( $args, $defaults );
		$quotes = get_posts( $args );

		$quote_data = array();
		foreach ( $quotes as $quote ) {
			$data = self::get_quote_request( $quote->ID );
			if ( $data ) {
				$quote_data[] = $data;
			}
		}

		return $quote_data;
	}

	/**
	 * Delete quote request (used during migration cleanup).
	 *
	 * @param int  $quote_id Quote request ID.
	 * @param bool $force_delete Whether to force delete (bypass trash).
	 * @return bool Success status.
	 */
	public static function delete_quote_request( $quote_id, $force_delete = false ) {
		$result = wp_delete_post( $quote_id, $force_delete );
		return $result !== false;
	}

	/**
	 * Get quote number for a specific quote request.
	 *
	 * @param int $quote_id Quote request ID.
	 * @return string|false Quote number or false if not found.
	 */
	public static function get_quote_number( $quote_id ) {
		$quote_number = get_post_meta( $quote_id, '_b2bsk_quote_number', true );
		return $quote_number ?: false;
	}

	/**
	 * Get quote request statistics.
	 *
	 * @return array Statistics array.
	 */
	public static function get_quote_statistics() {
		global $wpdb;

		$stats = array();
		$statuses = array_keys( self::get_quote_statuses() );

		foreach ( $statuses as $status ) {
			$count = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s",
				'b2bsk_quote_req',
				$status
			) );
			$stats[ $status ] = (int) $count;
		}

		$stats['total'] = array_sum( $stats );

		return $stats;
	}
}
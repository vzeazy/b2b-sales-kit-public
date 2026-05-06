<?php
/**
 * Admin Guest to Account Conversion Tweak
 *
 * Provides admin-side guest order conversion functionality with smart duplicate handling,
 * HPOS compatibility, and B2B group assignment logic.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks/Admin
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Admin;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Guest to Account Conversion Class
 *
 * Implements smart guest order conversion from admin with comprehensive duplicate handling,
 * B2B group assignment, and order consolidation features.
 *
 * @since 1.0.0
 */
class Admin_Guest_Conversion extends B2BSK_Tweak_Abstract {

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();
		
		$this->id          = 'admin_guest_conversion';
		$this->name        = __( 'Admin Guest Order Conversion', 'b2b-sales-kit' );
		$this->description = __( 'Convert guest orders to customer accounts directly from admin with smart duplicate handling and B2B group assignment.', 'b2b-sales-kit' );
		$this->category    = 'admin';
	}

	/**
	 * Check if this tweak is available.
	 *
	 * @since 1.0.0
	 * @return bool Whether the tweak is available.
	 */
	public function is_available() {
		// Requires WooCommerce and admin access
		return $this->is_woocommerce_available( '3.0.0' ) && is_admin();
	}

	/**
	 * Initialize the tweak functionality.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// Add inline conversion interface in a stable location
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'add_inline_conversion_interface' ) );
		
		// AJAX handlers
		add_action( 'wp_ajax_b2bsk_admin_convert_guest', array( $this, 'handle_guest_conversion' ) );
		add_action( 'wp_ajax_b2bsk_admin_preview_conversion', array( $this, 'handle_conversion_preview' ) );
		
		// Admin scripts and styles
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		
		// Admin notices
		add_action( 'admin_notices', array( $this, 'show_admin_notices' ) );
	}

	/**
	 * Get settings for this tweak.
	 *
	 * @since 1.0.0
	 * @return array Settings configuration.
	 */
	public function get_settings() {
		$settings = array(
			'default_group_assignment' => array(
				'type'        => 'select',
				'label'       => __( 'Default Group Assignment', 'b2b-sales-kit' ),
				'description' => __( 'How to assign B2B groups when converting guest orders.', 'b2b-sales-kit' ),
				'default'     => 'manual',
				'options'     => array(
					'none'     => __( 'No Group Assignment', 'b2b-sales-kit' ),
					'manual'   => __( 'Manual Selection (Admin Choice)', 'b2b-sales-kit' ),
					'default'  => __( 'Auto-assign to Default Group', 'b2b-sales-kit' ),
					'rules'    => __( 'Use Assignment Rules', 'b2b-sales-kit' ),
				),
			),
			'default_group_id' => array(
				'type'        => 'select',
				'label'       => __( 'Default B2B Group', 'b2b-sales-kit' ),
				'description' => __( 'The default group to assign when using auto-assignment.', 'b2b-sales-kit' ),
				'default'     => '',
				'options'     => $this->get_b2b_group_options(),
			),
			'duplicate_email_action' => array(
				'type'        => 'select',
				'label'       => __( 'Duplicate Email Handling', 'b2b-sales-kit' ),
				'description' => __( 'What to do when guest email matches an existing customer.', 'b2b-sales-kit' ),
				'default'     => 'link',
				'options'     => array(
					'prevent' => __( 'Prevent Conversion (Show Warning)', 'b2b-sales-kit' ),
					'link'    => __( 'Link Order to Existing Account', 'b2b-sales-kit' ),
					'ask'     => __( 'Ask Admin to Choose', 'b2b-sales-kit' ),
				),
			),
			'consolidate_guest_orders' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Consolidate Guest Orders', 'b2b-sales-kit' ),
				'description' => __( 'When converting, offer to link all other guest orders with the same email.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'domain_group_mapping' => array(
				'type'        => 'textarea',
				'label'       => __( 'Email Domain Group Mapping', 'b2b-sales-kit' ),
				'description' => __( 'Map email domains to groups (one per line): domain.com:group_id', 'b2b-sales-kit' ),
				'default'     => '',
			),
			'auto_send_credentials' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Send Login Credentials', 'b2b-sales-kit' ),
				'description' => __( 'Automatically send login credentials to converted customers.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'conversion_note_template' => array(
				'type'        => 'textarea',
				'label'       => __( 'Conversion Note Template', 'b2b-sales-kit' ),
				'description' => __( 'Template for order note added during conversion. Use {admin_name}, {user_id}, {email} placeholders.', 'b2b-sales-kit' ),
				'default'     => __( 'Order converted from guest to customer account by {admin_name}. New customer ID: {user_id}', 'b2b-sales-kit' ),
			),
		);

		return $settings;
	}

	/**
	 * Add inline conversion interface after billing address.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 */
	public function add_inline_conversion_interface( $order ) {
		if ( ! $order ) {
			return;
		}

		// Only show for guest orders
		if ( $order->get_customer_id() > 0 ) {
			$this->render_converted_status( $order );
			return;
		}

		$email = $order->get_billing_email();
		if ( empty( $email ) ) {
			return;
		}

		$this->render_inline_conversion_interface( $order, $email );
	}

	/**
	 * Get the correct screen ID for order pages.
	 *
	 * @since 1.0.0
	 * @return string The screen ID for order pages.
	 */
	private function get_order_screen_id() {
		// Check if HPOS is enabled
		if ( class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			if ( method_exists( 'Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled' ) ) {
				return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() 
					? 'woocommerce_page_wc-orders' 
					: 'shop_order';
			}
		}
		
		// Fallback: check for HPOS via feature controller (older method)
		if ( function_exists( 'wc_get_container' ) ) {
			try {
				$features_controller = wc_get_container()->get( \Automattic\WooCommerce\Internal\Features\FeaturesController::class );
				if ( $features_controller && method_exists( $features_controller, 'feature_is_enabled' ) ) {
					return $features_controller->feature_is_enabled( 'custom_order_tables' ) 
						? 'woocommerce_page_wc-orders' 
						: 'shop_order';
				}
			} catch ( Exception $e ) {
				// Continue to final fallback
			}
		}
		
		// Final fallback: assume traditional orders
		return 'shop_order';
	}

	/**
	 * Render inline conversion interface for guest orders.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 * @param string   $email The billing email.
	 */
	private function render_inline_conversion_interface( $order, $email ) {
		$existing_user = get_user_by( 'email', $email );
		$order_id = $order->get_id();
		
		echo '<div class="b2bsk-inline-conversion" data-order-id="' . esc_attr( $order_id ) . '" data-email="' . esc_attr( $email ) . '">';
		echo '<div class="b2bsk-conversion-notice">';
		
		// Icon and status
		echo '<span class="b2bsk-guest-icon">👤</span>';
		echo '<span class="b2bsk-guest-label">' . esc_html__( 'Guest Order', 'b2b-sales-kit' ) . '</span>';
		
		// Smart action button
		if ( $existing_user ) {
			echo '<button type="button" class="button button-primary button-small b2bsk-smart-convert" data-action="link" data-user-id="' . esc_attr( $existing_user->ID ) . '">';
			echo sprintf( esc_html__( 'Link to %s', 'b2b-sales-kit' ), esc_html( $existing_user->display_name ) );
			echo '</button>';
			echo '<button type="button" class="button button-small b2bsk-convert-options">' . esc_html__( 'More Options', 'b2b-sales-kit' ) . '</button>';
		} else {
			echo '<button type="button" class="button button-primary button-small b2bsk-smart-convert" data-action="convert">';
			echo esc_html__( 'Create Account', 'b2b-sales-kit' );
			echo '</button>';
		}
		
		echo '</div>';
		
		// Status area for updates
		echo '<div class="b2bsk-conversion-status" style="display: none;"></div>';
		echo '</div>';

		// Add nonce
		wp_nonce_field( 'b2bsk_admin_guest_conversion', 'b2bsk_conversion_nonce' );
	}

	/**
	 * Render status for already converted orders.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 */
	private function render_converted_status( $order ) {
		$customer = get_user_by( 'id', $order->get_customer_id() );
		if ( ! $customer ) {
			return;
		}

		$converted_from_guest = $order->get_meta( '_b2bsk_converted_from_guest' );
		if ( ! $converted_from_guest ) {
			return;
		}

		echo '<div class="b2bsk-inline-conversion converted">';
		echo '<span class="b2bsk-converted-icon">✓</span>';
		echo '<span class="b2bsk-converted-label">';
		echo sprintf( 
			esc_html__( 'Linked to %s', 'b2b-sales-kit' ), 
			'<a href="' . esc_url( admin_url( 'user-edit.php?user_id=' . $customer->ID ) ) . '">' . esc_html( $customer->display_name ) . '</a>'
		);
		echo '</span>';
		echo '</div>';
	}

	/**
	 * Handle guest conversion AJAX request.
	 *
	 * @since 1.0.0
	 */
	public function handle_guest_conversion() {
		// Verify nonce and permissions
		if ( ! $this->verify_admin_request() ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		$order_id = absint( $_POST['order_id'] ?? 0 );
		$action_type = sanitize_text_field( $_POST['action_type'] ?? 'convert' );
		$existing_user_id = absint( $_POST['existing_user_id'] ?? 0 );
		$selected_group = absint( $_POST['selected_group'] ?? 0 );
		$consolidate_orders = isset( $_POST['consolidate_orders'] ) ? (bool) $_POST['consolidate_orders'] : false;

		// Get and validate order
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Invalid order.', 'b2b-sales-kit' ) ) );
		}

		// Check if already linked to customer
		if ( $order->get_customer_id() > 0 ) {
			wp_send_json_error( array( 'message' => __( 'Order is already linked to a customer account.', 'b2b-sales-kit' ) ) );
		}

		$email = $order->get_billing_email();
		if ( empty( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Order has no billing email.', 'b2b-sales-kit' ) ) );
		}

		try {
			if ( $action_type === 'link' && $existing_user_id > 0 ) {
				$result = $this->link_order_to_existing_customer( $order, $existing_user_id, $consolidate_orders );
			} else {
				$result = $this->convert_guest_to_new_customer( $order, $selected_group, $consolidate_orders );
			}

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			wp_send_json_success( array(
				'message' => $result['message'],
				'user_id' => $result['user_id'],
				'redirect_url' => admin_url( 'post.php?post=' . $order_id . '&action=edit&converted=1' ),
			) );

		} catch ( Exception $e ) {
			wp_send_json_error( array( 'message' => __( 'Conversion failed: ', 'b2b-sales-kit' ) . $e->getMessage() ) );
		}
	}

	/**
	 * Handle conversion preview AJAX request.
	 *
	 * @since 1.0.0
	 */
	public function handle_conversion_preview() {
		// Verify nonce and permissions
		if ( ! $this->verify_admin_request() ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		$order_id = absint( $_POST['order_id'] ?? 0 );
		$order = wc_get_order( $order_id );
		
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => __( 'Invalid order.', 'b2b-sales-kit' ) ) );
		}

		$email = $order->get_billing_email();
		$existing_user = get_user_by( 'email', $email );
		
		// Find other guest orders
		$guest_orders = $this->find_guest_orders_by_email( $email, $order_id );
		
		// Determine group assignment
		$suggested_group = $this->determine_group_assignment( $order );
		
		$preview_data = array(
			'email' => $email,
			'existing_user' => $existing_user ? array(
				'id' => $existing_user->ID,
				'name' => $existing_user->display_name,
				'registration_date' => $existing_user->user_registered,
			) : null,
			'guest_orders' => array(
				'count' => count( $guest_orders ),
				'total_value' => array_sum( array_map( function( $o ) { 
					$order_obj = wc_get_order( $o );
					return $order_obj ? $order_obj->get_total() : 0;
				}, $guest_orders ) ),
				'orders' => array_slice( $guest_orders, 0, 5 ), // Limit for preview
			),
			'suggested_group' => $suggested_group,
			'available_groups' => $this->get_b2b_group_options(),
		);

		wp_send_json_success( $preview_data );
	}

	/**
	 * Link order to existing customer account.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order to link.
	 * @param int      $user_id The existing user ID.
	 * @param bool     $consolidate_orders Whether to consolidate other guest orders.
	 * @return array|WP_Error Result data or error.
	 */
	private function link_order_to_existing_customer( $order, $user_id, $consolidate_orders = false ) {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user ) {
			return new \WP_Error( 'invalid_user', __( 'Invalid user ID.', 'b2b-sales-kit' ) );
		}

		// Link the order
		$order->set_customer_id( $user_id );
		$order->save();

		// Add conversion tracking
		$order->update_meta_data( '_b2bsk_converted_from_guest', 'yes' );
		$order->update_meta_data( '_b2bsk_conversion_date', current_time( 'mysql' ) );
		$order->update_meta_data( '_b2bsk_conversion_type', 'linked_existing' );
		$order->update_meta_data( '_b2bsk_converted_by', get_current_user_id() );
		$order->save_meta_data();

		// Add order note
		$note_template = $this->get_setting( 'conversion_note_template', __( 'Order linked to existing customer account by {admin_name}. Customer ID: {user_id}', 'b2b-sales-kit' ) );
		$order->add_order_note( $this->parse_note_template( $note_template, $user_id, $user->user_email ) );

		$linked_count = 1;

		// Consolidate other guest orders if requested
		if ( $consolidate_orders ) {
			$guest_orders = $this->find_guest_orders_by_email( $user->user_email, $order->get_id() );
			foreach ( $guest_orders as $guest_order_id ) {
				$guest_order = wc_get_order( $guest_order_id );
				if ( $guest_order ) {
					$guest_order->set_customer_id( $user_id );
					$guest_order->update_meta_data( '_b2bsk_converted_from_guest', 'yes' );
					$guest_order->update_meta_data( '_b2bsk_conversion_date', current_time( 'mysql' ) );
					$guest_order->update_meta_data( '_b2bsk_conversion_type', 'bulk_linked' );
					$guest_order->save();
					$linked_count++;
				}
			}
		}

		// Trigger action
		do_action( 'b2bsk_admin_order_linked_to_customer', $order, $user_id, $linked_count );

		return array(
			'message' => sprintf(
				/* translators: %1$d: number of orders linked, %2$s: customer name */
				_n(
					'Successfully linked %1$d order to customer %2$s.',
					'Successfully linked %1$d orders to customer %2$s.',
					$linked_count,
					'b2b-sales-kit'
				),
				$linked_count,
				$user->display_name
			),
			'user_id' => $user_id,
		);
	}

	/**
	 * Convert guest to new customer account.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order to convert.
	 * @param int      $selected_group Selected B2B group ID.
	 * @param bool     $consolidate_orders Whether to consolidate other guest orders.
	 * @return array|WP_Error Result data or error.
	 */
	private function convert_guest_to_new_customer( $order, $selected_group = 0, $consolidate_orders = false ) {
		$email = $order->get_billing_email();
		
		// Check for existing user again (race condition protection)
		if ( email_exists( $email ) ) {
			return new \WP_Error( 'email_exists', __( 'A customer with this email already exists.', 'b2b-sales-kit' ) );
		}

		// Generate password
		$password = wp_generate_password( 12, false );

		// Create user account
		$user_id = wc_create_new_customer( $email, '', $password );
		
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		// Copy order data to user profile
		$this->copy_order_data_to_user( $order, $user_id );

		// Mark as B2B user
		update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );
		update_user_meta( $user_id, '_b2bsk_account_approved', 'yes' );

		// Handle group assignment
		$group_id = $this->assign_user_to_group( $user_id, $email, $order, $selected_group );

		// Link the order
		$order->set_customer_id( $user_id );
		$order->save();

		// Add conversion tracking
		$order->update_meta_data( '_b2bsk_converted_from_guest', 'yes' );
		$order->update_meta_data( '_b2bsk_conversion_date', current_time( 'mysql' ) );
		$order->update_meta_data( '_b2bsk_conversion_type', 'new_customer' );
		$order->update_meta_data( '_b2bsk_converted_by', get_current_user_id() );
		if ( $group_id ) {
			$order->update_meta_data( '_b2bsk_assigned_group', $group_id );
		}
		$order->save_meta_data();

		// Add order note
		$note_template = $this->get_setting( 'conversion_note_template', __( 'Order converted from guest to customer account by {admin_name}. New customer ID: {user_id}', 'b2b-sales-kit' ) );
		$order->add_order_note( $this->parse_note_template( $note_template, $user_id, $email ) );

		$converted_count = 1;

		// Consolidate other guest orders if requested
		if ( $consolidate_orders ) {
			$guest_orders = $this->find_guest_orders_by_email( $email, $order->get_id() );
			foreach ( $guest_orders as $guest_order_id ) {
				$guest_order = wc_get_order( $guest_order_id );
				if ( $guest_order ) {
					$guest_order->set_customer_id( $user_id );
					$guest_order->update_meta_data( '_b2bsk_converted_from_guest', 'yes' );
					$guest_order->update_meta_data( '_b2bsk_conversion_date', current_time( 'mysql' ) );
					$guest_order->update_meta_data( '_b2bsk_conversion_type', 'bulk_converted' );
					$guest_order->save();
					$converted_count++;
				}
			}
		}

		// Send credentials if enabled
		if ( $this->get_setting( 'auto_send_credentials', 'yes' ) === 'yes' ) {
			WC()->mailer()->customer_new_account( $user_id, '', true );
		}

		// Trigger action
		do_action( 'b2bsk_admin_guest_converted_to_customer', $user_id, $order, $converted_count );

		return array(
			'message' => sprintf(
				/* translators: %1$d: number of orders converted, %2$s: email address */
				_n(
					'Successfully converted %1$d guest order to customer account for %2$s.',
					'Successfully converted %1$d guest orders to customer account for %2$s.',
					$converted_count,
					'b2b-sales-kit'
				),
				$converted_count,
				$email
			),
			'user_id' => $user_id,
		);
	}

	/**
	 * Find guest orders by email address.
	 *
	 * @since 1.0.0
	 * @param string $email The email address.
	 * @param int    $exclude_order_id Order ID to exclude from results.
	 * @return array Array of order IDs.
	 */
	private function find_guest_orders_by_email( $email, $exclude_order_id = 0 ) {
		global $wpdb;

		// Query for orders with matching email but no customer ID
		$order_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
			LEFT JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = '_customer_user'
			WHERE p.post_type = 'shop_order'
			AND pm.meta_key = '_billing_email'
			AND pm.meta_value = %s
			AND (pm2.meta_value IS NULL OR pm2.meta_value = '0')
			AND p.ID != %d
			ORDER BY p.post_date DESC",
			$email,
			$exclude_order_id
		) );

		return array_map( 'absint', $order_ids );
	}

	/**
	 * Determine appropriate group assignment for user.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 * @return int|null Group ID or null if no assignment.
	 */
	private function determine_group_assignment( $order ) {
		$assignment_method = $this->get_setting( 'default_group_assignment', 'manual' );
		
		if ( $assignment_method === 'none' ) {
			return null;
		}

		$email = $order->get_billing_email();
		$domain = substr( strrchr( $email, '@' ), 1 );

		// Check domain mapping first
		$domain_mapping = $this->parse_domain_mapping();
		if ( isset( $domain_mapping[ $domain ] ) ) {
			return absint( $domain_mapping[ $domain ] );
		}

		// Use default group
		if ( $assignment_method === 'default' ) {
			return absint( $this->get_setting( 'default_group_id', '' ) );
		}

		// TODO: Implement rules-based assignment in future
		if ( $assignment_method === 'rules' ) {
			return $this->apply_assignment_rules( $order );
		}

		return null;
	}

	/**
	 * Assign user to B2B group.
	 *
	 * @since 1.0.0
	 * @param int      $user_id The user ID.
	 * @param string   $email The user email.
	 * @param WC_Order $order The order object.
	 * @param int      $selected_group Manually selected group ID.
	 * @return int|null Assigned group ID or null.
	 */
	private function assign_user_to_group( $user_id, $email, $order, $selected_group = 0 ) {
		$group_id = null;

		// Use manually selected group first
		if ( $selected_group > 0 && $this->is_valid_b2b_group( $selected_group ) ) {
			$group_id = $selected_group;
		} else {
			// Use automatic assignment
			$group_id = $this->determine_group_assignment( $order );
		}

		if ( $group_id && $this->is_valid_b2b_group( $group_id ) ) {
			update_user_meta( $user_id, '_b2bsk_group_id', $group_id );
			update_user_meta( $user_id, '_b2bsk_customergroup', $group_id ); // Legacy compatibility
			
			$this->log( sprintf( 'Assigned user %d to group %d during conversion', $user_id, $group_id ) );
			
			return $group_id;
		}

		return null;
	}

	/**
	 * Parse domain mapping configuration.
	 *
	 * @since 1.0.0
	 * @return array Domain to group ID mapping.
	 */
	private function parse_domain_mapping() {
		$mapping_text = $this->get_setting( 'domain_group_mapping', '' );
		$mapping = array();

		if ( empty( $mapping_text ) ) {
			return $mapping;
		}

		$lines = array_filter( array_map( 'trim', explode( "\n", $mapping_text ) ) );
		foreach ( $lines as $line ) {
			if ( strpos( $line, ':' ) !== false ) {
				list( $domain, $group_id ) = array_map( 'trim', explode( ':', $line, 2 ) );
				if ( ! empty( $domain ) && is_numeric( $group_id ) ) {
					$mapping[ $domain ] = absint( $group_id );
				}
			}
		}

		return $mapping;
	}

	/**
	 * Apply assignment rules (placeholder for future implementation).
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 * @return int|null Group ID or null.
	 */
	private function apply_assignment_rules( $order ) {
		// Placeholder for future rule-based assignment logic
		// Could include rules like:
		// - Order total thresholds
		// - Product categories
		// - Shipping locations
		// - Custom order meta
		
		return apply_filters( 'b2bsk_admin_conversion_assignment_rules', null, $order );
	}

	/**
	 * Copy order data to user profile.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 * @param int      $user_id The user ID.
	 */
	private function copy_order_data_to_user( $order, $user_id ) {
		// Update user profile with billing information
		wp_update_user( array(
			'ID'         => $user_id,
			'first_name' => $order->get_billing_first_name(),
			'last_name'  => $order->get_billing_last_name(),
		) );

		// Copy billing address to user meta
		$billing_fields = array(
			'billing_first_name', 'billing_last_name', 'billing_company',
			'billing_address_1', 'billing_address_2', 'billing_city',
			'billing_postcode', 'billing_country', 'billing_state',
			'billing_phone', 'billing_email',
		);

		foreach ( $billing_fields as $field ) {
			$getter_method = 'get_' . $field;
			if ( method_exists( $order, $getter_method ) ) {
				update_user_meta( $user_id, $field, $order->$getter_method() );
			}
		}

		// Copy shipping address if available
		if ( $order->get_shipping_first_name() ) {
			$shipping_fields = array(
				'shipping_first_name', 'shipping_last_name', 'shipping_company',
				'shipping_address_1', 'shipping_address_2', 'shipping_city',
				'shipping_postcode', 'shipping_country', 'shipping_state',
			);

			foreach ( $shipping_fields as $field ) {
				$getter_method = 'get_' . $field;
				if ( method_exists( $order, $getter_method ) ) {
					update_user_meta( $user_id, $field, $order->$getter_method() );
				}
			}
		}

		$this->log( sprintf( 'Copied order data to user meta for user %d', $user_id ) );
	}

	/**
	 * Parse note template with placeholders.
	 *
	 * @since 1.0.0
	 * @param string $template The note template.
	 * @param int    $user_id The user ID.
	 * @param string $email The email address.
	 * @return string Parsed note.
	 */
	private function parse_note_template( $template, $user_id, $email ) {
		$admin_user = get_current_user();
		$admin_name = $admin_user ? $admin_user->display_name : __( 'Admin', 'b2b-sales-kit' );

		$replacements = array(
			'{admin_name}' => $admin_name,
			'{user_id}'    => $user_id,
			'{email}'      => $email,
		);

		return str_replace( array_keys( $replacements ), array_values( $replacements ), $template );
	}

	/**
	 * Get available B2B groups for dropdown selection.
	 *
	 * @since 1.0.0
	 * @return array Group options for select field.
	 */
	private function get_b2b_group_options() {
		$groups = get_posts( array(
			'post_type'   => 'b2bsk_group',
			'post_status' => 'publish',
			'numberposts' => -1,
			'orderby'     => 'post_title',
			'order'       => 'ASC',
		) );
		
		$options = array( '' => __( 'No Group Assignment', 'b2b-sales-kit' ) );
		
		foreach ( $groups as $group ) {
			$options[ $group->ID ] = $group->post_title;
		}
		
		return $options;
	}

	/**
	 * Validate if a group ID corresponds to a valid B2B group.
	 *
	 * @since 1.0.0
	 * @param int $group_id The group ID to validate.
	 * @return bool Whether the group ID is valid.
	 */
	private function is_valid_b2b_group( $group_id ) {
		$group = get_post( $group_id );
		return $group && $group->post_type === 'b2bsk_group' && $group->post_status === 'publish';
	}

	/**
	 * Verify admin request with nonce and capabilities.
	 *
	 * @since 1.0.0
	 * @return bool Whether the request is valid.
	 */
	private function verify_admin_request() {
		// Verify nonce
		$nonce = sanitize_text_field( $_POST['nonce'] ?? '' );
		if ( ! wp_verify_nonce( $nonce, 'b2bsk_admin_guest_conversion' ) ) {
			return false;
		}

		// Verify capabilities
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page.
	 */
	public function enqueue_admin_scripts( $hook_suffix ) {
		$order_pages = array( 'post.php', 'post-new.php', 'woocommerce_page_wc-orders' );
		
		if ( ! in_array( $hook_suffix, $order_pages, true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || $screen->id !== $this->get_order_screen_id() ) {
			return;
		}

		wp_enqueue_script(
			'b2bsk-admin-guest-conversion',
			B2B_SALES_KIT_URL . 'includes/modules/tweaks/assets/js/admin-guest-conversion.js',
			array( 'jquery', 'wp-util' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_localize_script(
			'b2bsk-admin-guest-conversion',
			'b2bsk_admin_conversion',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_admin_guest_conversion' ),
				'strings'  => array(
					'converting'     => __( 'Converting...', 'b2b-sales-kit' ),
					'loading'        => __( 'Loading options...', 'b2b-sales-kit' ),
					'confirm_link'   => __( 'Link this order to the existing customer?', 'b2b-sales-kit' ),
					'confirm_convert' => __( 'Create a new customer account?', 'b2b-sales-kit' ),
					'confirm'        => __( 'Confirm', 'b2b-sales-kit' ),
					'cancel'         => __( 'Cancel', 'b2b-sales-kit' ),
					'error'          => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
					'success'        => __( 'Conversion completed successfully!', 'b2b-sales-kit' ),
				),
			)
		);

		// Add inline styles for minimalist interface
		wp_add_inline_style( 'wp-admin', '
			.b2bsk-inline-conversion {
				margin: 18px 0;
				padding: 10px 15px;
				background: #f8f9fa;
				top: 15px;
				border: 1px solid #e1e5e9;
				border-radius: 4px;
				font-size: 13px;
				position: relative;
				clear: both;
				width: 100%;
				box-sizing: border-box;
			}
			.b2bsk-conversion-notice {
				display: flex;
				align-items: center;
				gap: 8px;
			}
			.b2bsk-guest-icon {
				font-size: 14px;
			}
			.b2bsk-guest-label {
				color: #666;
				flex: 1;
			}
			.b2bsk-inline-conversion.converted {
				background: #d1ecf1;
				border-color: #bee5eb;
			}
			.b2bsk-converted-icon {
				color: #28a745;
				font-weight: bold;
			}
			.b2bsk-converted-label {
				color: #155724;
			}
			.b2bsk-inline-confirm {
				margin-top: 8px;
				padding-top: 8px;
				border-top: 1px solid #e1e5e9;
			}
			.b2bsk-confirm-actions {
				margin-top: 8px;
			}
			.b2bsk-confirm-actions .button {
				margin-right: 5px;
			}
			.b2bsk-success-message {
				color: #155724;
				background: #d4edda;
				border: 1px solid #c3e6cb;
				padding: 6px 10px;
				border-radius: 3px;
				margin-top: 8px;
			}
			.b2bsk-error-message {
				color: #721c24;
				background: #f8d7da;
				border: 1px solid #f5c6cb;
				padding: 6px 10px;
				border-radius: 3px;
				margin-top: 8px;
			}
			.b2bsk-options-dialog {
				position: fixed;
				top: 0;
				left: 0;
				width: 100%;
				height: 100%;
				background: rgba(0,0,0,0.5);
				z-index: 100000;
			}
			.b2bsk-dialog-content {
				background: white;
				margin: 5% auto;
				padding: 0;
				width: 90%;
				max-width: 500px;
				border-radius: 4px;
				box-shadow: 0 4px 6px rgba(0,0,0,0.1);
			}
			.b2bsk-dialog-header {
				display: flex;
				justify-content: space-between;
				align-items: center;
				padding: 15px 20px;
				border-bottom: 1px solid #ddd;
			}
			.b2bsk-dialog-header h3 {
				margin: 0;
				font-size: 16px;
			}
			.b2bsk-dialog-close {
				background: none;
				border: none;
				font-size: 20px;
				cursor: pointer;
				color: #666;
			}
			#b2bsk-dialog-body {
				padding: 20px;
			}
			.b2bsk-option-section {
				margin-bottom: 20px;
			}
			.b2bsk-option-section h4 {
				margin: 0 0 8px 0;
				font-size: 14px;
				font-weight: 600;
			}
			.b2bsk-dialog-footer {
				padding: 15px 20px;
				border-top: 1px solid #ddd;
				text-align: right;
			}
			.b2bsk-dialog-footer .button {
				margin-left: 8px;
			}
			
			/* Ensure stable positioning during WooCommerce address edit mode */
			.woocommerce_order_items_wrapper + .b2bsk-inline-conversion,
			.order_data_column_container + .b2bsk-inline-conversion {
				margin-top: 20px;
				float: none !important;
				display: block !important;
			}
			
			/* Handle edit mode layout changes */
			.wc-order-edit-address-active .b2bsk-inline-conversion {
				clear: both;
				margin: 20px 0;
				position: static !important;
				float: none !important;
			}
			
			/* Responsive adjustments */
			@media (max-width: 782px) {
				.b2bsk-inline-conversion {
					margin: 10px 0;
					padding: 8px 10px;
				}
				.b2bsk-conversion-notice {
					flex-wrap: wrap;
					gap: 5px;
				}
			}
		' );
	}

	/**
	 * Show admin notices for conversion results.
	 *
	 * @since 1.0.0
	 */
	public function show_admin_notices() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}

		// Show notice if redirected from successful conversion
		if ( isset( $_GET['converted'] ) && $_GET['converted'] === '1' ) {
			echo '<div class="notice notice-success is-dismissible">';
			echo '<p>' . esc_html__( 'Guest order converted to customer account successfully!', 'b2b-sales-kit' ) . '</p>';
			echo '</div>';
		}
	}
}

<?php
/**
 * Helper functions class.
 *
 * Provides common utility functions used throughout the plugin.
 *
 * @package B2B Sales Kit
 * @subpackage B2B Sales Kit/Core
 */

namespace B2BSalesKit\Core;

/**
 * Helper functions class.
 */
class B2BSK_Helper {

	/**
	 * Check if a user is a B2B user.
	 *
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return bool True if B2B user, false otherwise.
	 */
	public static function is_b2b_user( $user_id = 0 ) {
		static $request_cache = array();

		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		if ( ! $user_id ) {
			return false;
		}

		// Request-scoped raw status (before impersonation filters).
		if ( ! array_key_exists( $user_id, $request_cache ) ) {
			// Check if user has B2B meta.
			$is_b2b = get_user_meta( $user_id, '_b2bsk_is_b2b', true );

			// If not set, infer from stored group assignment WITHOUT writing meta on read.
			// Persistent migration happens via admin upgrade / assign-group write paths.
			if ( '' === $is_b2b ) {
				$group_id = get_user_meta( $user_id, '_b2bsk_group_id', true );
				if ( ! $group_id ) {
					$group_id = get_user_meta( $user_id, '_b2bsk_customergroup', true );
				}

				// Validate group exists (read-only — do not delete meta mid-request).
				if ( $group_id && 'b2bsk_group' !== get_post_type( $group_id ) ) {
					$group_id = false;
				}

				$is_b2b = $group_id ? 'yes' : 'no';
			}

			$request_cache[ $user_id ] = ( 'yes' === $is_b2b );
		}

		$final_is_b2b = $request_cache[ $user_id ];
		if ( $final_is_b2b && self::is_subaccount( $user_id ) && ( ! self::is_approved( $user_id ) || ! self::get_top_parent_account( $user_id ) ) ) {
			$final_is_b2b = false;
		}

		/**
		 * Filter whether a user is considered a B2B user.
		 *
		 * This allows modules like impersonation to override the B2B status.
		 *
		 * @param bool $is_b2b  Whether the user is a B2B user.
		 * @param int  $user_id The user ID.
		 */
		return apply_filters( 'b2bsk_is_b2b_user', $final_is_b2b, $user_id );
	}

	/**
	 * Get user's group ID (handles both B2B and B2C customers).
	 *
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return string|int|false Group ID, 'b2c' for B2C customers, or false if invalid user.
	 */
	public static function get_user_group( $user_id = 0 ) {
		static $request_cache = array();

		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		if ( ! $user_id ) {
			return false;
		}

		if ( ! array_key_exists( $user_id, $request_cache ) ) {
			// Pending/rejected child accounts do not receive the parent's group
			// context until approval. This prevents an invite from bypassing
			// the parent approval policy.
			if ( self::is_subaccount( $user_id ) && ! self::is_approved( $user_id ) ) {
				$request_cache[ $user_id ] = false;
				return apply_filters( 'b2bsk_get_user_group', false, $user_id );
			}

			// Child accounts inherit the effective group from their top parent.
			// If that parent was deleted, suspended, or converted away from B2B,
			// do not fall back to a stale child snapshot.
			$has_parent     = absint( get_user_meta( $user_id, '_b2bsk_parent_account_id', true ) );
			$lookup_user_id = self::get_top_parent_account( $user_id );
			if ( $has_parent && ! $lookup_user_id ) {
				$request_cache[ $user_id ] = false;
				return apply_filters( 'b2bsk_get_user_group', false, $user_id );
			}
			$lookup_user_id = $lookup_user_id ? $lookup_user_id : $user_id;

			// Check if user is B2B first (direct check to avoid recursion with is_b2b_user()).
			$is_b2b = get_user_meta( $user_id, '_b2bsk_is_b2b', true );
			if ( ! $is_b2b && $lookup_user_id !== $user_id ) {
				$is_b2b = get_user_meta( $lookup_user_id, '_b2bsk_is_b2b', true );
			}
			if ( 'no' === $is_b2b ) {
				$final_group_id = 'b2c';
			} else {
				$group_id = get_user_meta( $lookup_user_id, '_b2bsk_group_id', true );

				// Backward compatibility: read old meta key without write-on-read migration.
				if ( ! $group_id ) {
					$group_id = get_user_meta( $lookup_user_id, '_b2bsk_customergroup', true );
				}

				// Validate group exists (read-only).
				if ( $group_id && 'b2bsk_group' !== get_post_type( $group_id ) ) {
					$group_id = false;
				}

				$final_group_id = $group_id ? absint( $group_id ) : false;
			}

			$request_cache[ $user_id ] = $final_group_id;
		}

		$final_group_id = $request_cache[ $user_id ];

		/**
		 * Filter the user's group ID.
		 *
		 * This allows modules like impersonation to override the group context.
		 *
		 * @param string|int|false $group_id The user's group ID, 'b2c', or false.
		 * @param int              $user_id  The user ID.
		 */
		return apply_filters( 'b2bsk_get_user_group', $final_group_id, $user_id );
	}

	/**
	 * Get the effective group for a user, including parent inheritance.
	 *
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return string|int|false Effective group ID, b2c, or false.
	 */
	public static function get_effective_group_id( $user_id = 0 ) {
		return self::get_user_group( $user_id );
	}

	/**
	 * Get the user ID used for parent-scoped pricing context.
	 *
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return int
	 */
	public static function get_effective_pricing_user_id( $user_id = 0 ) {
		return self::get_top_parent_account( $user_id );
	}

	/**
	 * Get direct child accounts for a parent.
	 *
	 * @param int   $parent_id Parent user ID.
	 * @param array $args Additional WP_User_Query arguments.
	 * @return array
	 */
	public static function get_account_children( $parent_id, $args = array() ) {
		$defaults = array(
			'number'     => 100,
			'fields'     => 'all',
			'meta_key'   => '_b2bsk_parent_account_id',
			'meta_value' => absint( $parent_id ),
			'orderby'    => 'display_name',
			'order'      => 'ASC',
		);
		return get_users( wp_parse_args( $args, $defaults ) );
	}

	/**
	 * Confirm a parent owns a direct child account.
	 *
	 * @param int $parent_id Parent user ID.
	 * @param int $child_id Child user ID.
	 * @return bool
	 */
	public static function can_parent_manage_child( $parent_id, $child_id ) {
		return absint( get_user_meta( absint( $child_id ), '_b2bsk_parent_account_id', true ) ) === absint( $parent_id );
	}

	/**
	 * Get user's group name (handles both B2B and B2C customers).
	 *
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return string|false Group name or false if not in a group.
	 */
	public static function get_user_group_name( $user_id = 0 ) {
		$group_id = self::get_user_group( $user_id );
		
		if ( ! $group_id ) {
			return false;
		}

		if ( 'b2c' === $group_id ) {
			return __( 'Retail Customers', 'b2b-sales-kit' );
		}

		$group = get_post( $group_id );
		
		if ( ! $group ) {
			return false;
		}

		return $group->post_title;
	}

	/**
	 * Bulk load user meta for multiple users.
	 * 
	 * This method efficiently loads multiple meta values for multiple users
	 * in a single database query, avoiding N+1 query problems.
	 * 
	 * @since 1.0.0
	 * @param array $user_ids Array of user IDs.
	 * @param array $meta_keys Array of meta keys to fetch.
	 * @return array Structured array: [user_id => [meta_key => meta_value]].
	 */
	public static function bulk_get_user_meta( $user_ids, $meta_keys ) {
		global $wpdb;
		
		if ( empty( $user_ids ) || empty( $meta_keys ) ) {
			return array();
		}
		
		// Ensure all values are properly typed
		$user_ids = array_map( 'intval', (array) $user_ids );
		$meta_keys = array_map( 'strval', (array) $meta_keys );
		
		// Build placeholders for the query
		$user_placeholders = implode( ',', array_fill( 0, count( $user_ids ), '%d' ) );
		$meta_placeholders = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );
		
		// Build and execute query
		$query = $wpdb->prepare(
			"SELECT user_id, meta_key, meta_value 
			FROM {$wpdb->usermeta} 
			WHERE user_id IN ($user_placeholders) 
			AND meta_key IN ($meta_placeholders)",
			array_merge( $user_ids, $meta_keys )
		);
		
		$results = $wpdb->get_results( $query );
		
		// Structure results for easy access
		$user_meta = array();
		foreach ( $results as $row ) {
			if ( ! isset( $user_meta[ $row->user_id ] ) ) {
				$user_meta[ $row->user_id ] = array();
			}
			$user_meta[ $row->user_id ][ $row->meta_key ] = $row->meta_value;
		}
		
		// Ensure all requested users have entries (even if empty)
		foreach ( $user_ids as $user_id ) {
			if ( ! isset( $user_meta[ $user_id ] ) ) {
				$user_meta[ $user_id ] = array();
			}
		}
		
		return $user_meta;
	}

	/**
	 * Get top parent account ID for a user.
	 *
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return int Parent account ID or the user's own ID if main account.
	 */
	public static function get_top_parent_account( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		if ( ! $user_id ) {
			return 0;
		}

		// Check if this is a subaccount.
		$parent_id = absint( get_user_meta( $user_id, '_b2bsk_parent_account_id', true ) );
		
		if ( ! $parent_id ) {
			return $user_id;
		}

		// Recursively find the top parent (in case of nested subaccounts).
		$max_depth    = 10; // Prevent infinite loops.
		$current_depth = 0;
		
		while ( $parent_id && $current_depth < $max_depth ) {
			if ( ! get_user_by( 'id', $parent_id ) ) {
				return 0;
			}
			$next_parent = absint( get_user_meta( $parent_id, '_b2bsk_parent_account_id', true ) );
			if ( ! $next_parent ) {
				if ( ! self::is_approved( $parent_id ) || ! self::is_b2b_user( $parent_id ) ) {
					return 0;
				}
				return $parent_id;
			}
			$parent_id = $next_parent;
			$current_depth++;
		}

		return 0;
	}

	/**
	 * Clear all plugin transients.
	 */
	public static function clear_plugin_transients() {
		global $wpdb;

		// Delete all transients with our prefix.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} 
				WHERE option_name LIKE %s 
				OR option_name LIKE %s
				OR option_name LIKE %s
				OR option_name LIKE %s",
				'_transient_b2b_sales_kit_%',
				'_transient_timeout_b2b_sales_kit_%',
				'_transient_b2bsk_%',
				'_transient_timeout_b2bsk_%'
			)
		);

		// Clear object cache.
		wp_cache_flush();
		
		// Also clear B2C-specific caches
		self::clear_b2c_caches();

		/**
		 * Action fired after clearing plugin transients.
		 */
		do_action( 'b2bsk_transients_cleared' );
	}

	/**
	 * Check if current request is a REST API request.
	 *
	 * @return bool
	 */
	public static function is_rest_api_request() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return false;
		}

		$rest_prefix = trailingslashit( rest_get_url_prefix() );
		$request_uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );

		// Check if request URI contains REST prefix.
		if ( false !== strpos( $request_uri, $rest_prefix ) ) {
			return true;
		}

		// Check if REST request.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		return false;
	}

	/**
	 * Convert string to float.
	 *
	 * @param string|float|int $num Number to convert.
	 * @return float
	 */
	public static function tofloat( $num ) {
		if ( is_float( $num ) ) {
			return $num;
		}

		if ( is_numeric( $num ) ) {
			return (float) $num;
		}

		// Handle different decimal separators.
		$dot_pos = strrpos( $num, '.' );
		$comma_pos = strrpos( $num, ',' );

		if ( false !== $dot_pos && false !== $comma_pos ) {
			// Both exist, use the last one as decimal separator.
			if ( $comma_pos > $dot_pos ) {
				$num = str_replace( '.', '', $num );
				$num = str_replace( ',', '.', $num );
			} else {
				$num = str_replace( ',', '', $num );
			}
		} elseif ( false !== $comma_pos ) {
			// Only comma exists, check if it's a decimal separator.
			$parts = explode( ',', $num );
			if ( count( $parts ) === 2 && strlen( $parts[1] ) <= 2 ) {
				// Likely a decimal separator.
				$num = str_replace( ',', '.', $num );
			} else {
				// Likely a thousands separator.
				$num = str_replace( ',', '', $num );
			}
		}

		// Remove any remaining non-numeric characters except dots and minus.
		$num = preg_replace( '/[^0-9.-]/', '', $num );

		return (float) $num;
	}

	/**
	 * Get customer total spent without tax.
	 *
	 * @param int $user_id User ID.
	 * @return float Total spent amount.
	 */
	public static function get_customer_total_spent_without_tax( $user_id ) {
		if ( ! $user_id ) {
			return 0;
		}

		// First try to get pre-calculated value from user meta
		$meta_key = '_b2bsk_total_spent_cache';
		$cached_data = get_user_meta( $user_id, $meta_key, true );
		
		// Check if cached data is valid (less than 24 hours old)
		if ( is_array( $cached_data ) && 
			 isset( $cached_data['amount'], $cached_data['timestamp'] ) &&
			 ( time() - $cached_data['timestamp'] ) < DAY_IN_SECONDS ) {
			return (float) $cached_data['amount'];
		}

		// Try to get from transient as fallback
		$transient_key = 'b2bsk_user_spent_' . $user_id;
		$cached = get_transient( $transient_key );
		
		if ( false !== $cached ) {
			// Update user meta with transient value
			$cache_data = array(
				'amount' => (float) $cached,
				'timestamp' => time(),
			);
			update_user_meta( $user_id, $meta_key, $cache_data );
			return (float) $cached;
		}

		// Calculate total spent if no cache available
		$total_spent = self::calculate_user_total_spent( $user_id );

		// Cache in both transient and user meta
		set_transient( $transient_key, $total_spent, HOUR_IN_SECONDS );
		
		$cache_data = array(
			'amount' => $total_spent,
			'timestamp' => time(),
		);
		update_user_meta( $user_id, $meta_key, $cache_data );

		return (float) $total_spent;
	}

	/**
	 * Calculate user total spent (internal method).
	 *
	 * @param int $user_id User ID.
	 * @return float Total spent amount.
	 */
	private static function calculate_user_total_spent( $user_id ) {
		// Aggregate via HPOS-safe SQL — never hydrate every order object.
		if ( ! class_exists( __NAMESPACE__ . '\B2BSK_Order_Query' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/core/class-b2bsk-order-query.php';
		}

		return B2BSK_Order_Query::sum_customer_net_spent( $user_id, array( 'wc-completed' ) );
	}

	/**
	 * Update user total spent when order status changes.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $old_status Old status.
	 * @param string    $new_status New status.
	 * @param \WC_Order $order Order object.
	 */
	public static function update_user_spent_on_order_status_change( $order_id, $old_status, $new_status, $order ) {
		if ( ! $order ) {
			return;
		}

		$user_id = $order->get_customer_id();
		if ( ! $user_id ) {
			return;
		}

		// Only update on status changes that affect spending calculations
		$spending_statuses = array( 'completed' );
		$should_update = false;

		// Check if we're adding or removing from spending calculation
		if ( in_array( $new_status, $spending_statuses ) && ! in_array( $old_status, $spending_statuses ) ) {
			// Order became completed - add to total
			$should_update = true;
		} elseif ( ! in_array( $new_status, $spending_statuses ) && in_array( $old_status, $spending_statuses ) ) {
			// Order was un-completed - subtract from total
			$should_update = true;
		}

		if ( $should_update ) {
			// Incrementally maintain authoritative spend total (no full order rescan on next read).
			$order_net = (float) $order->get_total() - (float) $order->get_total_tax();
			$meta_key  = '_b2bsk_total_spent_cache';
			$cached    = get_user_meta( $user_id, $meta_key, true );
			$current   = ( is_array( $cached ) && isset( $cached['amount'] ) ) ? (float) $cached['amount'] : null;

			if ( null === $current ) {
				// Cold cache: rebuild once via aggregate SQL.
				self::clear_user_spent_cache( $user_id );
				self::get_customer_total_spent_without_tax( $user_id );
			} else {
				if ( in_array( $new_status, $spending_statuses, true ) && ! in_array( $old_status, $spending_statuses, true ) ) {
					$current += $order_net;
				} elseif ( ! in_array( $new_status, $spending_statuses, true ) && in_array( $old_status, $spending_statuses, true ) ) {
					$current -= $order_net;
				}
				if ( $current < 0 ) {
					$current = 0;
				}
				update_user_meta(
					$user_id,
					$meta_key,
					array(
						'amount'    => $current,
						'timestamp' => time(),
					)
				);
				delete_transient( 'b2bsk_user_spent_' . $user_id );
				delete_transient( 'b2b_sales_kit_user_spent_' . $user_id );
			}

			// Also clear purchase history cache if shortcodes module is active
			if ( class_exists( 'B2BSalesKit\Shortcodes\B2BSK_Shortcodes_Module' ) ) {
				\B2BSalesKit\Shortcodes\B2BSK_Shortcodes_Module::clear_user_purchase_cache( $user_id );
			}
		}
	}

	/**
	 * Clear user spent cache.
	 *
	 * @param int $user_id User ID.
	 */
	public static function clear_user_spent_cache( $user_id ) {
		if ( ! $user_id ) {
			return;
		}

		// Clear both transient and user meta cache
		delete_transient( 'b2b_sales_kit_user_spent_' . $user_id );
		delete_user_meta( $user_id, '_b2bsk_total_spent_cache' );
	}

	/**
	 * Check if user is a subaccount.
	 *
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return bool
	 */
	public static function is_subaccount( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		if ( ! $user_id ) {
			return false;
		}

		$account_type = get_user_meta( $user_id, '_b2bsk_account_type', true );
		
		return 'subaccount' === $account_type;
	}

	/**
	 * Check if user is approved.
	 *
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return bool
	 */
	public static function is_approved( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		if ( ! $user_id ) {
			return false;
		}

		$approved = get_user_meta( $user_id, '_b2bsk_account_approved', true );
		if ( self::is_subaccount( $user_id ) ) {
			return 'yes' === $approved && (bool) self::get_top_parent_account( $user_id );
		}
		
		// Default to approved if not set.
		if ( '' === $approved ) {
			return true;
		}

		return 'yes' === $approved;
	}

	/**
	 * Get a settings tab's values as saved on the B2B Sales Kit Settings screen.
	 *
	 * The Settings screen stores each tab in `b2bsk_{tab}_settings`. The
	 * activator's defaults (and older code) use `b2b_sales_kit_{tab}_settings`;
	 * those values are used only for keys the saved option does not contain.
	 *
	 * @param string $tab Settings tab slug, e.g. 'general' or 'registration'.
	 * @return array Settings.
	 */
	public static function get_settings_tab( $tab ) {
		$tab    = sanitize_key( $tab );
		$saved  = get_option( 'b2bsk_' . $tab . '_settings', array() );
		$legacy = get_option( 'b2b_sales_kit_' . $tab . '_settings', array() );

		return array_merge( is_array( $legacy ) ? $legacy : array(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Whether public B2B registration is closed (Registration Mode "Disabled").
	 *
	 * @return bool
	 */
	public static function is_b2b_registration_disabled() {
		$settings = self::get_settings_tab( 'registration' );
		return 'disabled' === ( $settings['registration_mode'] ?? 'auto_approve' );
	}

	/**
	 * Whether a new registration under a registration role must wait for approval.
	 *
	 * Precedence: a role set to manual approval always requires approval. The
	 * store-wide settings (General > Require Manual Approval, or Registration >
	 * Registration Mode = Manual Approval) can only make B2B roles stricter:
	 * they override a role's automatic approval. Roles whose auto group is
	 * "b2c" are retail signups, so only their own setting applies.
	 *
	 * @param int $role_id Registration role (b2bsk_reg_role) ID.
	 * @return bool
	 */
	public static function registration_requires_approval( $role_id ) {
		$role_id = absint( $role_id );

		if ( $role_id && 'manual' === get_post_meta( $role_id, '_b2bsk_reg_role_approval', true ) ) {
			return true;
		}

		if ( $role_id && 'b2c' === get_post_meta( $role_id, '_b2bsk_reg_role_auto_group', true ) ) {
			return false;
		}

		$general      = self::get_settings_tab( 'general' );
		$registration = self::get_settings_tab( 'registration' );

		return 'yes' === ( $general['require_approval'] ?? 'no' )
			|| 'manual' === ( $registration['registration_mode'] ?? 'auto_approve' );
	}

	/**
	 * Get user custom field value.
	 *
	 * @param int    $field_id Field ID.
	 * @param int    $user_id  User ID. Default 0 for current user.
	 * @return mixed Field value or empty string if not found.
	 */
	public static function get_user_custom_field( $field_id, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		if ( ! $user_id || ! $field_id ) {
			return '';
		}

		// Note: This method will still return stored field values even if 
		// registration_fields module is disabled, maintaining data accessibility
		return get_user_meta( $user_id, '_b2bsk_field_' . $field_id, true );
	}

	/**
	 * Update user's B2B group.
	 *
	 * @param int $user_id  User ID.
	 * @param int $group_id Group ID or 0 to remove.
	 * @return bool True on success, false on failure.
	 */
	public static function update_user_group( $user_id, $group_id ) {
		if ( ! $user_id ) {
			return false;
		}

		// Clear relevant caches.
		delete_transient( 'b2b_sales_kit_user_visibility_' . $user_id );
		delete_transient( 'b2b_sales_kit_user_groups_' . $user_id );

		if ( ! $group_id ) {
			// Remove from group.
			delete_user_meta( $user_id, '_b2bsk_group_id' );
			update_user_meta( $user_id, '_b2bsk_is_b2b', 'no' );
			
			/**
			 * Action fired when user is removed from all groups.
			 *
			 * @param int $user_id User ID.
			 */
			do_action( 'b2bsk_user_removed_from_groups', $user_id );
			
			return true;
		}

		// Validate group exists.
		if ( 'b2bsk_group' !== get_post_type( $group_id ) ) {
			return false;
		}

		$old_group_id = self::get_user_group( $user_id );

		// Update group.
		update_user_meta( $user_id, '_b2bsk_group_id', $group_id );
		update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );

		/**
		 * Action fired when user is assigned to a group.
		 *
		 * @param int      $user_id      User ID.
		 * @param int      $group_id     New group ID.
		 * @param int|false $old_group_id Previous group ID.
		 */
		do_action( 'b2bsk_user_assigned_to_group', $user_id, $group_id, $old_group_id );

		return true;
	}

	/**
	 * Safe wrapper for WooCommerce price display.
	 *
	 * @param \WC_Product $product Product object.
	 * @param array       $args    Price display arguments.
	 * @return float|string Price value or empty string on error.
	 */
	public static function wc_get_price_to_display_safe( $product, $args = array() ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return '';
		}

		try {
			return wc_get_price_to_display( $product, $args );
		} catch ( \Exception $e ) {
			return '';
		}
	}

	/**
	 * Get product price for a specific group.
	 *
	 * @param int $product_id Product ID.
	 * @param int $group_id   Group ID.
	 * @return float|false Price or false if not set.
	 */
	public static function get_product_group_price( $product_id, $group_id ) {
		if ( ! $product_id || ! $group_id ) {
			return false;
		}

		$product_id = absint( $product_id );
		$group_id   = absint( $group_id );

		$product = wc_get_product( $product_id );
		$product_ids = array( $product_id );

		// For variations, also allow fallback to parent product pricing keys.
		if ( $product && method_exists( $product, 'get_parent_id' ) ) {
			$parent_id = absint( $product->get_parent_id() );
			if ( $parent_id && $parent_id !== $product_id ) {
				$product_ids[] = $parent_id;
			}
		}

		foreach ( $product_ids as $candidate_product_id ) {
			$is_variation = 'product_variation' === get_post_type( $candidate_product_id );
			$prefix       = $is_variation ? '_b2bsk_variation_group_price_' : '_b2bsk_group_price_';

			$sale_price = get_post_meta( $candidate_product_id, $prefix . 'sale_' . $group_id, true );
			
			// Fallback for variations to generic key
			if ( $is_variation && ( '' === $sale_price || ! is_numeric( $sale_price ) ) ) {
				$sale_price = get_post_meta( $candidate_product_id, '_b2bsk_group_price_sale_' . $group_id, true );
			}

			if ( '' !== $sale_price && is_numeric( $sale_price ) ) {
				return (float) $sale_price;
			}

			$regular_price = get_post_meta( $candidate_product_id, $prefix . 'regular_' . $group_id, true );

			// Fallback for variations to generic key
			if ( $is_variation && ( '' === $regular_price || ! is_numeric( $regular_price ) ) ) {
				$regular_price = get_post_meta( $candidate_product_id, '_b2bsk_group_price_regular_' . $group_id, true );
			}

			if ( '' !== $regular_price && is_numeric( $regular_price ) ) {
				return (float) $regular_price;
			}

			$legacy_price = get_post_meta( $candidate_product_id, '_b2bsk_custom_pricing_' . $group_id, true );
			if ( '' !== $legacy_price && is_numeric( $legacy_price ) ) {
				return (float) $legacy_price;
			}
		}

		// Apply filters to allow dynamic rules module to provide pricing.
		return apply_filters( 'b2bsk_product_group_price', false, $product_id, $group_id );
	}

	/**
	 * Get applicable rules for a context.
	 *
	 * @param string $rule_type Rule type.
	 * @param array  $context   Context data.
	 * @return array Array of applicable rules.
	 */
	public static function get_applicable_rules( $rule_type, $context = array() ) {
		// Set default context values.
		$context = wp_parse_args( $context, array(
			'user_id'    => get_current_user_id(),
			'product_id' => 0,
			'group_id'   => 0,
			'quantity'   => 1,
			'cart'       => WC()->cart,
		));

		// Get user's group if not provided.
		if ( ! $context['group_id'] && $context['user_id'] ) {
			$context['group_id'] = self::get_user_group( $context['user_id'] );
		}

		// Apply filters to allow dynamic rules module to provide rules.
		return apply_filters( 'b2bsk_applicable_rules', array(), $rule_type, $context );
	}

	/**
	 * Check if product is visible to user.
	 * 
	 * PERFORMANCE OPTIMIZED: Uses direct meta checks instead of slow queries.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id    User ID. Default 0 for current user.
	 * @return bool True if visible, false otherwise.
	 */
	public static function is_product_visible_to_user( $product_id, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Quick visibility check using optimized logic
		$is_b2b = self::is_b2b_user( $user_id );

		// Check B2B/B2C restrictions
		if ( $is_b2b ) {
			if ( get_post_meta( $product_id, '_b2bsk_b2c_only', true ) === 'yes' ) {
				return false;
			}
		} else {
			if ( get_post_meta( $product_id, '_b2bsk_b2b_only', true ) === 'yes' ) {
				return false;
			}
		}

		// Check group restrictions (only for B2B users)
		if ( $is_b2b ) {
			$allowed_groups = get_post_meta( $product_id, '_b2bsk_allowed_groups', true );
			if ( ! empty( $allowed_groups ) && is_array( $allowed_groups ) ) {
				$group_id = self::get_user_group( $user_id );
				if ( ! in_array( $group_id, $allowed_groups ) ) {
					return false;
				}
			}
		}

		return apply_filters( 'b2bsk_is_product_visible', true, $product_id, $user_id );
	}

	/**
	 * Get visible product IDs for user.
	 * 
	 * NOTE: This function is deprecated in favor of database-level filtering
	 * implemented in the Visibility module for performance reasons.
	 * 
	 * @deprecated Use database-level filtering in Visibility module instead
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return array|null Array of product IDs or null if no filtering needed.
	 */
	public static function get_product_visibility_ids_for_user( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// For backwards compatibility, delegate to the visibility module
		$visibility_module = function_exists('b2bsk') ? 
			b2bsk()->get_core()->get_module( 'visibility' ) : null;
			
		if ( $visibility_module && method_exists( $visibility_module, 'get_product_visibility' ) ) {
			$product_visibility = $visibility_module->get_product_visibility();
			if ( $product_visibility && method_exists( $product_visibility, 'get_visible_product_ids_for_user' ) ) {
				return $product_visibility->get_visible_product_ids_for_user( $user_id );
			}
		}

		// Fallback: no restrictions (show all products)
		return apply_filters( 'b2bsk_user_visible_products', null, $user_id );
	}

	/**
	 * Format currency value.
	 *
	 * @param float $price Price to format.
	 * @return string Formatted price.
	 */
	public static function currency_format( $price ) {
		return wc_price( $price );
	}

	/**
	 * Apply rule priority to an array of rules.
	 *
	 * @param array $rules Array of rules.
	 * @return array Rules with highest priority only.
	 */
	public static function apply_rule_priority( $rules ) {
		if ( empty( $rules ) ) {
			return array();
		}

		// Sort by priority (higher first).
		usort( $rules, function( $a, $b ) {
			$priority_a = isset( $a['priority'] ) ? (int) $a['priority'] : 0;
			$priority_b = isset( $b['priority'] ) ? (int) $b['priority'] : 0;
			return $priority_b - $priority_a;
		});

		$highest_priority = isset( $rules[0]['priority'] ) ? (int) $rules[0]['priority'] : 0;

		// Return only rules with the highest priority.
		return array_filter( $rules, function( $rule ) use ( $highest_priority ) {
			$rule_priority = isset( $rule['priority'] ) ? (int) $rule['priority'] : 0;
			return $rule_priority === $highest_priority;
		});
	}

	/**
	 * Calculate rule discount for a price.
	 *
	 * @param array $rule          Rule data.
	 * @param float $original_price Original price.
	 * @param array $context       Context data.
	 * @return float Calculated discount amount.
	 */
	public static function calculate_rule_discount( $rule, $original_price, $context = array() ) {
		if ( ! isset( $rule['type'], $rule['value'] ) ) {
			return 0;
		}

		$rule_type = $rule['type'];
		$rule_value = (float) $rule['value'];
		$original_price = (float) $original_price;

		switch ( $rule_type ) {
			case 'discount_percentage':
				return $original_price * ( $rule_value / 100 );

			case 'discount_amount':
				return min( $rule_value, $original_price );

			case 'raise_price':
				return -( $original_price * ( $rule_value / 100 ) ); // Negative discount = surcharge.

			default:
				return 0;
		}
	}

	/**
	 * Evaluate rule conditions against context.
	 *
	 * @param array $rule    Rule data.
	 * @param array $context Context data.
	 * @return bool True if rule conditions are met.
	 */
	public static function evaluate_rule_conditions( $rule, $context ) {
		if ( ! isset( $rule['conditions'] ) || ! is_array( $rule['conditions'] ) ) {
			return true; // No conditions means rule applies.
		}

		foreach ( $rule['conditions'] as $condition ) {
			if ( ! self::evaluate_single_condition( $condition, $context ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Evaluate a single condition.
	 *
	 * @param array $condition Condition data.
	 * @param array $context   Context data.
	 * @return bool True if condition is met.
	 */
	private static function evaluate_single_condition( $condition, $context ) {
		if ( ! isset( $condition['type'], $condition['operator'], $condition['value'] ) ) {
			return true;
		}

		$actual_value = self::get_condition_actual_value( $condition['type'], $context );
		$expected_value = $condition['value'];
		$operator = $condition['operator'];

		return self::compare_condition_values( $actual_value, $operator, $expected_value );
	}

	/**
	 * Get actual value for a condition type.
	 *
	 * @param string $condition_type Condition type.
	 * @param array  $context        Context data.
	 * @return mixed Actual value.
	 */
	private static function get_condition_actual_value( $condition_type, $context ) {
		$cart = isset( $context['cart'] ) ? $context['cart'] : WC()->cart;

		switch ( $condition_type ) {
			case 'cart_total_qty':
				return $cart ? $cart->get_cart_contents_count() : 0;

			case 'cart_total_value':
				return $cart ? $cart->get_subtotal() : 0;

			case 'user_total_spent':
				$user_id = isset( $context['user_id'] ) ? $context['user_id'] : get_current_user_id();
				return self::get_customer_total_spent_without_tax( $user_id );

			default:
				return 0;
		}
	}

	/**
	 * Compare condition values.
	 *
	 * @param mixed  $actual   Actual value.
	 * @param string $operator Comparison operator.
	 * @param mixed  $expected Expected value.
	 * @return bool Comparison result.
	 */
	private static function compare_condition_values( $actual, $operator, $expected ) {
		switch ( $operator ) {
			case '>':
				return $actual > $expected;
			case '<':
				return $actual < $expected;
			case '>=':
				return $actual >= $expected;
			case '<=':
				return $actual <= $expected;
			case '==':
				return $actual == $expected;
			default:
				return false;
		}
	}

	/**
	 * Check if a module is active.
	 *
	 * Centralized method for checking module activation status throughout the plugin.
	 *
	 * @param string $module_id Module ID to check.
	 * @return bool True if module is active, false otherwise.
	 */
	public static function is_module_active( $module_id ) {
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			return false;
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			return false;
		}

		return $module_manager->is_module_active( $module_id );
	}

	/**
	 * Get a loaded module instance.
	 *
	 * Centralized method for accessing module instances throughout the plugin.
	 *
	 * @param string $module_id Module ID to get.
	 * @return object|null Module instance or null if not loaded.
	 */
	public static function get_module( $module_id ) {
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			return null;
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			return null;
		}

		return $module_manager->get_module( $module_id );
	}

	/**
	 * Check if a module is active and has a specific method.
	 *
	 * Utility method for checking both module availability and method existence.
	 *
	 * @param string $module_id Module ID to check.
	 * @param string $method_name Method name to check for.
	 * @return bool True if module is active and has the method, false otherwise.
	 */
	public static function module_has_method( $module_id, $method_name ) {
		$module = self::get_module( $module_id );
		return $module && method_exists( $module, $method_name );
	}

	/**
	 * Call a method on an optional module safely.
	 *
	 * Safely calls a method on an optional module with fallback handling.
	 *
	 * @param string $module_id Module ID.
	 * @param string $method_name Method name to call.
	 * @param array  $args Arguments to pass to the method.
	 * @param mixed  $fallback Fallback value if module/method not available.
	 * @return mixed Method result or fallback value.
	 */
	public static function call_module_method( $module_id, $method_name, $args = array(), $fallback = null ) {
		if ( ! self::module_has_method( $module_id, $method_name ) ) {
			return $fallback;
		}

		$module = self::get_module( $module_id );
		return call_user_func_array( array( $module, $method_name ), $args );
	}

	/**
	 * Get users in a specific B2B group.
	 *
	 * @param int $group_id B2B group ID.
	 * @return array Array of user IDs.
	 */
	public static function get_users_in_group( $group_id ) {
		if ( ! $group_id ) {
			return array();
		}

		$cache_key = 'b2bsk_users_in_group_' . $group_id;
		$user_ids = get_transient( $cache_key );

		if ( false === $user_ids ) {
			$args = array(
				'meta_key'   => '_b2bsk_group_id',
				'meta_value' => $group_id,
				'fields'     => 'ID',
			);

			$users = get_users( $args );
			$user_ids = is_array( $users ) ? $users : array();

			set_transient( $cache_key, $user_ids, HOUR_IN_SECONDS );
		}

		return $user_ids;
	}

	/**
	 * Check if user is approved B2B customer.
	 *
	 * @param int $user_id User ID.
	 * @return bool True if approved, false otherwise.
	 */
	public static function is_user_approved( $user_id = null ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		if ( ! $user_id ) {
			return false;
		}

		$approved = get_user_meta( $user_id, '_b2bsk_account_approved', true );
		if ( self::is_subaccount( $user_id ) ) {
			// A child is approved only while its own state and its parent
			// commercial context remain valid.
			return 'yes' === $approved && (bool) self::get_top_parent_account( $user_id );
		}

		// Check if user is B2B first.
		if ( ! self::is_b2b_user( $user_id ) ) {
			return true; // Non-B2B users are considered approved.
		}

		return 'yes' === $approved;
	}

	/**
	 * Get shipping settings for a B2B group.
	 *
	 * @param int $group_id Group ID.
	 * @return array Shipping settings.
	 */
	public static function get_group_shipping_settings( $group_id ) {
		if ( ! $group_id ) {
			return array();
		}

		$settings = get_post_meta( $group_id, '_b2bsk_shipping_settings', true );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Check if a shipping method is available for a B2B group.
	 *
	 * @param string $method_id Shipping method ID.
	 * @param int    $instance_id Method instance ID.
	 * @param int    $group_id Group ID.
	 * @return bool True if available, false otherwise.
	 */
	public static function is_shipping_method_available_for_group( $method_id, $instance_id, $group_id ) {
		// Check if table rate bridge is active
		$integrations = self::get_module( 'integrations' );
		if ( ! $integrations || ! method_exists( $integrations, 'get_active_bridge' ) ) {
			return true; // Default to available if no integration active
		}

		$table_rate_bridge = $integrations->get_active_bridge( 'table_rate_shipping' );
		if ( ! $table_rate_bridge ) {
			return true; // Default to available if bridge not active
		}

		// Use bridge calculator to check availability
		$calculator = $table_rate_bridge->get_calculator();
		if ( $calculator && method_exists( $calculator, 'is_method_available_for_group' ) ) {
			return $calculator->is_method_available_for_group( $method_id, $instance_id, $group_id );
		}

		return true;
	}

	/**
	 * Clear all shipping and payment related caches.
	 * 
	 * Note: Original function name kept for backward compatibility.
	 */
	public static function clear_shipping_caches() {
		global $wpdb;

		// Clear our custom shipping transients
		$wpdb->query( 
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_shipping_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_shipping_' ) . '%'
			)
		);

		// Clear shipping visibility transients (used by B2BSK_Shipping_Visibility class)
		$wpdb->query( 
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2bsk_shipping_available_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2bsk_shipping_available_' ) . '%',
				$wpdb->esc_like( '_transient_b2bsk_user_shipping_methods_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2bsk_user_shipping_methods_' ) . '%'
			)
		);

		// Clear payment visibility transients (used by B2BSK_Payment_Visibility class)
		$wpdb->query( 
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2bsk_payment_available_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2bsk_payment_available_' ) . '%',
				$wpdb->esc_like( '_transient_b2bsk_user_payment_methods_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2bsk_user_payment_methods_' ) . '%'
			)
		);

		// Clear WooCommerce shipping cache
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		}

		// Clear user group caches as they affect shipping/payment
		$wpdb->query( 
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_users_in_group_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_users_in_group_' ) . '%'
			)
		);
	}

	/**
	 * Get B2C customer count.
	 *
	 * @return int Number of B2C customers
	 */
	public static function get_b2c_customer_count() {
		$transient_key = 'b2b_sales_kit_b2c_count';
		$count = get_transient( $transient_key );
		
		if ( false === $count ) {
		$args = [
				'meta_query' => [
					'relation' => 'OR',
					[
						'key' => '_b2bsk_is_b2b',
						'compare' => 'NOT EXISTS'
					],
					[
						'key' => '_b2bsk_is_b2b',
						'value' => 'yes',
						'compare' => '!='
					]
				],
				'count_total' => true,
				'number'      => 1,      // LIMIT 1 - prevent loading all users into memory
				'fields'      => 'ids',  // Only fetch IDs, not full User objects
			];
			
			$user_query = new \WP_User_Query( $args );
			$count = $user_query->get_total();
			
			set_transient( $transient_key, $count, HOUR_IN_SECONDS );
		}
		
		return $count;
	}

	/**
	 * Get group member count (handles both B2B and B2C).
	 *
	 * @param string|int $group_id Group ID or 'b2c'
	 * @return int Member count
	 */
	public static function get_group_member_count( $group_id ) {
		if ( 'b2c' === $group_id ) {
			return self::get_b2c_customer_count();
		}
		
		// Existing B2B group count logic
		$users = self::get_users_in_group( $group_id );
		return count( $users );
	}

	/**
	 * Get B2C customers.
	 *
	 * @param array $args Query arguments
	 * @return \WP_User_Query User query object
	 */
	public static function get_b2c_customers( $args = [] ) {
		$defaults = [
			'number' => 20,
			'offset' => 0,
			'orderby' => 'display_name',
			'order' => 'ASC'
		];
		
		$args = wp_parse_args( $args, $defaults );
		
		// Use meta query to find non-B2B users
		$args['meta_query'] = [
			'relation' => 'OR',
			[
				'key' => '_b2bsk_is_b2b',
				'compare' => 'NOT EXISTS'
			],
			[
				'key' => '_b2bsk_is_b2b',
				'value' => 'yes',
				'compare' => '!='
			]
		];
		
		/**
		 * Filter B2C customer query arguments.
		 *
		 * @param array $args WP_User_Query arguments
		 * @return array Modified query arguments
		 */
		$args = apply_filters( 'b2bsk_b2c_customer_query_args', $args );
		
		return new \WP_User_Query( $args );
	}

	/**
	 * Get recent B2C orders.
	 *
	 * NOTE: We intentionally do NOT cache these order objects in transients.
	 * WC_Order objects are heavy (each can be 50-100KB when serialized).
	 * Caching 100 of them causes memory issues when unserializing.
	 *
	 * @param int $days Number of days to look back
	 * @return array Array of order objects
	 */
	public static function get_recent_b2c_orders( $days = 30 ) {
		$date_query = [
			'after' => date( 'Y-m-d', strtotime( "-{$days} days" ) )
		];
		
		// Run query directly - don't cache heavy order objects
		return wc_get_orders([
			'limit' => 100,
			'date_query' => $date_query,
			'meta_query' => [
				'relation' => 'OR',
				[
					'key' => '_b2bsk_is_b2b_order',
					'compare' => 'NOT EXISTS'
				],
				[
					'key' => '_b2bsk_is_b2b_order',
					'value' => 'yes',
					'compare' => '!='
				]
			]
		]);
	}

	/**
	 * Get count of recent B2C orders efficiently via SQL.
	 *
	 * @param int $days Number of days to look back
	 * @return int Number of orders
	 */
	public static function get_recent_b2c_orders_count( $days = 30 ) {
		global $wpdb;
		$date_cutoff = date( 'Y-m-d', strtotime( "-{$days} days" ) );

		// Check if using HPOS
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && 
		     \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			$meta_table = $wpdb->prefix . 'wc_orders_meta';

			$sql = "
				SELECT COUNT(o.id)
				FROM {$orders_table} o
				LEFT JOIN {$meta_table} m ON o.id = m.order_id AND m.meta_key = '_b2bsk_is_b2b_order'
				WHERE o.type = 'shop_order'
				AND o.status IN ('wc-completed', 'wc-processing')
				AND o.date_created_gmt >= %s
				AND (m.meta_value IS NULL OR m.meta_value != 'yes')
			";
		} else {
			$sql = "
				SELECT COUNT(p.ID)
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON p.ID = m.post_id AND m.meta_key = '_b2bsk_is_b2b_order'
				WHERE p.post_type = 'shop_order'
				AND p.post_status IN ('wc-completed', 'wc-processing')
				AND p.post_date >= %s
				AND (m.meta_value IS NULL OR m.meta_value != 'yes')
			";
		}

		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $date_cutoff ) );
	}

	/**
	 * Get B2C monthly revenue.
	 *
	 * Uses direct SQL query for memory efficiency instead of loading order objects.
	 *
	 * @return float Monthly revenue from B2C customers
	 */
	public static function get_b2c_monthly_revenue() {
		$transient_key = 'b2b_sales_kit_b2c_monthly_revenue';
		$revenue = get_transient( $transient_key );
		
		if ( false === $revenue ) {
			global $wpdb;
			
			// Direct SQL is much more memory efficient than loading order objects
			$date_cutoff = date( 'Y-m-d', strtotime( '-30 days' ) );
			
			// Check if using HPOS (High-Performance Order Storage)
			if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && 
			     \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
				// HPOS query - use wc_orders table
				$orders_table = $wpdb->prefix . 'wc_orders';
				$orders_meta_table = $wpdb->prefix . 'wc_orders_meta';
				
				$sql = "
					SELECT SUM(o.total_amount) 
					FROM {$orders_table} o
					LEFT JOIN {$orders_meta_table} meta_b2b ON o.id = meta_b2b.order_id AND meta_b2b.meta_key = '_b2bsk_is_b2b_order'
					WHERE o.type = 'shop_order'
					AND o.status IN ('wc-completed', 'wc-processing')
					AND o.date_created_gmt >= %s
					AND (meta_b2b.meta_value IS NULL OR meta_b2b.meta_value != 'yes')
				";
			} else {
				// Legacy posts table query
				$sql = "
					SELECT SUM(meta_total.meta_value) 
					FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} meta_total ON p.ID = meta_total.post_id
					LEFT JOIN {$wpdb->postmeta} meta_b2b ON p.ID = meta_b2b.post_id AND meta_b2b.meta_key = '_b2bsk_is_b2b_order'
					WHERE p.post_type = 'shop_order'
					AND p.post_status IN ('wc-completed', 'wc-processing')
					AND p.post_date >= %s
					AND meta_total.meta_key = '_order_total'
					AND (meta_b2b.meta_value IS NULL OR meta_b2b.meta_value != 'yes')
				";
			}
			
			$revenue = $wpdb->get_var( $wpdb->prepare( $sql, $date_cutoff ) );
			$revenue = floatval( $revenue );
			
			set_transient( $transient_key, $revenue, HOUR_IN_SECONDS );
		}
		
		return $revenue;
	}

	/**
	 * Clear B2C-related caches.
	 */
	public static function clear_b2c_caches() {
		delete_transient( 'b2b_sales_kit_b2c_count' );
		delete_transient( 'b2b_sales_kit_b2c_recent_orders_30' );
		delete_transient( 'b2b_sales_kit_b2c_monthly_revenue' );
		
		// Clear any other B2C-related transients
		global $wpdb;
		$wpdb->query( 
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_b2c_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_b2c_' ) . '%'
			)
		);
	}

	/**
	 * Create user-specific pricing rule from pricing data.
	 *
	 * @param int   $user_id      Target user ID.
	 * @param array $pricing_data Array of product_id => price mappings.
	 * @param string $rule_name   Human-readable rule name.
	 * @param array $options      Additional options.
	 * @return int|WP_Error Rule ID on success, WP_Error on failure.
	 */
	public static function create_user_pricing_rule_from_data( $user_id, $pricing_data, $rule_name, $options = array() ) {
		// Validate inputs
		if ( ! $user_id || ! is_array( $pricing_data ) || empty( $pricing_data ) ) {
			return new WP_Error( 'invalid_input', __( 'Invalid user ID or pricing data', 'b2b-sales-kit' ) );
		}
		
		// Validate user exists
		$user = get_user_by( 'id', $user_id );
		if ( ! $user ) {
			return new WP_Error( 'user_not_found', __( 'User not found', 'b2b-sales-kit' ) );
		}
		
		// Parse options
		$options = wp_parse_args( $options, array(
			'priority' => 50,
			'created_via' => 'manual',
			'created_by' => get_current_user_id(),
			'rule_type' => 'fixed_price', // Default to fixed price rules
		));
		
		// Validate all products exist
		$valid_pricing_data = array();
		foreach ( $pricing_data as $product_id => $price ) {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue; // Skip invalid products
			}
			
			$price = floatval( $price );
			if ( $price < 0 ) {
				continue; // Skip negative prices
			}
			
			$valid_pricing_data[ $product_id ] = $price;
		}
		
		if ( empty( $valid_pricing_data ) ) {
			return new WP_Error( 'no_valid_products', __( 'No valid products found in pricing data', 'b2b-sales-kit' ) );
		}
		
		// Strategy: Create separate rule for each product to maintain flexibility
		$created_rules = array();
		
		foreach ( $valid_pricing_data as $product_id => $price ) {
			$product = wc_get_product( $product_id );
			$product_name = $product->get_name();
			$product_sku = $product->get_sku();
			
			// Create individual rule with format: "Product Title - SKU"
			if ( $product_sku ) {
				$individual_rule_name = sprintf( '%s - %s', $product_name, $product_sku );
			} else {
				$individual_rule_name = sprintf( '%s - #%s', $product_name, $product_id );
			}
			
			$rule_data = array(
				'post_title'  => $individual_rule_name,
				'post_status' => 'publish',
				'post_type'   => 'b2bsk_price_rule',
				'menu_order'  => $options['priority'],
				'meta_input'  => array(
					'_b2bsk_rule_type'                => $options['rule_type'],
					'_b2bsk_rule_value'               => $price,
					'_b2bsk_applies_to_type'          => 'products',
					'_b2bsk_applies_to_who_type'      => 'users',
					'_b2bsk_rule_created_via'         => $options['created_via'],
					'_b2bsk_rule_created_by'          => $options['created_by'],
					'_b2bsk_rule_created_for_user'    => $user_id,
					'_b2bsk_rule_stackable'           => 'no', // Individual pricing shouldn't stack
				),
			);
			
			$rule_id = wp_insert_post( $rule_data );
			
			if ( is_wp_error( $rule_id ) ) {
				// Clean up any already created rules
				foreach ( $created_rules as $cleanup_rule_id ) {
					wp_delete_post( $cleanup_rule_id, true );
				}
				return $rule_id;
			}
			
			// Use optimized meta format for performance
			add_post_meta( $rule_id, '_b2bsk_applies_to_product_id', $product_id );
			add_post_meta( $rule_id, '_b2bsk_applies_to_user_id', $user_id );
			
			// Also save in backward-compatible format
			update_post_meta( $rule_id, '_b2bsk_applies_to_ids', array( $product_id ) );
			update_post_meta( $rule_id, '_b2bsk_applies_to_who_ids', array( $user_id ) );
			
			$created_rules[] = $rule_id;
		}
		
		// Clear pricing cache for this user
		self::clear_user_pricing_cache( $user_id );
		
		// Return first rule ID (for backward compatibility) or array if multiple
		return count( $created_rules ) === 1 ? $created_rules[0] : $created_rules;
	}

	/**
	 * Get custom pricing summary for a user.
	 *
	 * @param int $user_id User ID.
	 * @return array Summary data.
	 */
	public static function get_user_custom_pricing_summary( $user_id ) {
		if ( ! $user_id ) {
			return array();
		}
		
		$cache_key = 'b2bsk_user_pricing_summary_' . $user_id;
		$cached = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}
		
		// Get all rules targeting this user
		$rules = get_posts( array(
			'post_type'      => 'b2bsk_price_rule',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				'relation' => 'OR',
				// Optimized format
				array(
					'key'     => '_b2bsk_applies_to_user_id',
					'value'   => $user_id,
					'compare' => '=',
				),
				// Backward compatible format
				array(
					'key'     => '_b2bsk_applies_to_who_ids',
					'value'   => sprintf( '"%d"', $user_id ),
					'compare' => 'LIKE',
				),
			),
		) );
		
		$summary = array(
			'total_rules' => count( $rules ),
			'total_products' => 0,
			'total_savings' => 0,
			'rules' => array(),
		);
		
		$products_with_rules = array();
		
		foreach ( $rules as $rule ) {
			$rule_type = get_post_meta( $rule->ID, '_b2bsk_rule_type', true );
			$rule_value = get_post_meta( $rule->ID, '_b2bsk_rule_value', true );
			
			// Get affected products
			$product_ids = get_post_meta( $rule->ID, '_b2bsk_applies_to_product_id', false );
			if ( empty( $product_ids ) ) {
				// Fallback to old format
				$product_ids = get_post_meta( $rule->ID, '_b2bsk_applies_to_ids', true );
				if ( ! is_array( $product_ids ) ) {
					$product_ids = array();
				}
			}
			
			foreach ( $product_ids as $product_id ) {
				if ( ! isset( $products_with_rules[ $product_id ] ) ) {
					$products_with_rules[ $product_id ] = true;
					$summary['total_products']++;
				}
				
				// Calculate savings (simplified)
				if ( 'fixed_price' === $rule_type ) {
					$product = wc_get_product( $product_id );
					if ( $product ) {
						$original_price = $product->get_price();
						$savings = $original_price - floatval( $rule_value );
						$summary['total_savings'] += max( 0, $savings );
					}
				}
			}
			
			$summary['rules'][] = array(
				'id'           => $rule->ID,
				'name'         => $rule->post_title,
				'type'         => $rule_type,
				'value'        => $rule_value,
				'product_ids'  => $product_ids,
				'created_date' => $rule->post_date,
			);
		}
		
		// Cache for 1 hour
		set_transient( $cache_key, $summary, HOUR_IN_SECONDS );
		
		return $summary;
	}

	/**
	 * Clear pricing cache for a specific user.
	 *
	 * @param int $user_id User ID.
	 */
	public static function clear_user_pricing_cache( $user_id ) {
		if ( ! $user_id ) {
			return;
		}
		
		// Clear summary cache
		delete_transient( 'b2bsk_user_pricing_summary_' . $user_id );
		
		// Clear pricing rules cache
		global $wpdb;
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			'%b2bsk_rules_%_' . $user_id . '_%'
		));
		
		// Clear general pricing transients
		self::clear_plugin_transients();
	}
}

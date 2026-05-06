<?php
/**
 * Payment Method Visibility Handler
 *
 * Controls which payment methods are available to different user groups
 * and user types based on group settings and user overrides.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Visibility
 */

namespace B2BSalesKit\Modules\Visibility;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Payment visibility class.
 */
class B2BSK_Payment_Visibility {

	/**
	 * Initialize payment visibility.
	 */
	public function init() {
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks.
	 */
	private function init_hooks() {
		// Filter available payment gateways
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filter_payment_gateways' ), 10, 1 );
		
		// Filter payment gateway availability for specific contexts
		add_filter( 'woocommerce_gateway_description', array( $this, 'filter_gateway_description' ), 10, 2 );
		
		// Admin-side filtering for gateway management
		if ( is_admin() ) {
			add_filter( 'woocommerce_payment_gateway_supports', array( $this, 'filter_gateway_supports' ), 10, 3 );
		}
	}

	/**
	 * Filter available payment gateways based on user permissions.
	 *
	 * @param array $gateways Available payment gateways.
	 * @return array Filtered payment gateways.
	 */
	public function filter_payment_gateways( $gateways ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $gateways;
		}

		$user_id = get_current_user_id();
		
		// Get user context (handle gracefully if B2B Sales Kit not fully loaded)
		$is_b2b = function_exists('b2bsk') ? B2BSK_Helper::is_b2b_user( $user_id ) : false;
		$group_id = $this->is_groups_module_active() ? B2BSK_Helper::get_user_group( $user_id ) : null;
		$is_approved = $this->is_user_approved( $user_id );

		$filtered_gateways = array();

		foreach ( $gateways as $gateway_id => $gateway ) {
			if ( $this->is_payment_method_available_to_user( $gateway_id, $user_id, $is_b2b, $group_id, $is_approved ) ) {
				$filtered_gateways[ $gateway_id ] = $gateway;
			}
		}

		return apply_filters( 'b2bsk_filtered_payment_gateways', $filtered_gateways, $gateways, $user_id );
	}

	/**
	 * Check if a payment method is available to a specific user.
	 *
	 * @param string $gateway_id Payment gateway ID.
	 * @param int    $user_id User ID.
	 * @param bool   $is_b2b Whether user is B2B.
	 * @param int    $group_id User's group ID.
	 * @param bool   $is_approved Whether user is approved.
	 * @return bool True if available, false otherwise.
	 */
	public function is_payment_method_available_to_user( $gateway_id, $user_id = 0, $is_b2b = null, $group_id = null, $is_approved = null ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Cache key for this check
		$cache_key = "b2bsk_payment_available_{$gateway_id}_{$user_id}";
		$available = get_transient( $cache_key );

		if ( false !== $available ) {
			return (bool) $available;
		}

		// Get user context if not provided (handle case where B2B Sales Kit might not be fully loaded)
		if ( null === $is_b2b ) {
			$is_b2b = function_exists('b2bsk') ? B2BSK_Helper::is_b2b_user( $user_id ) : false;
		}
		if ( null === $group_id && $this->is_groups_module_active() ) {
			$group_id = B2BSK_Helper::get_user_group( $user_id );
		}
		if ( null === $is_approved ) {
			$is_approved = $this->is_user_approved( $user_id );
		}

		// Check basic availability (works without groups module)
		$available = $this->check_basic_payment_availability( $gateway_id, $user_id, $is_b2b, $is_approved );

		// Only check group-based availability if groups module is active
		if ( $this->is_groups_module_active() && $is_b2b && $group_id ) {
			$available = $this->is_payment_method_available_to_group( $gateway_id, $group_id, $user_id );
		}

		// Apply filters
		$available = apply_filters( 'b2bsk_payment_method_available', $available, $gateway_id, $user_id, $is_b2b, $group_id );

		// Cache for 30 minutes
		set_transient( $cache_key, $available ? 1 : 0, 30 * MINUTE_IN_SECONDS );

		return $available;
	}

	/**
	 * Check basic payment method availability (without group dependencies).
	 *
	 * @param string $gateway_id Payment gateway ID.
	 * @param int    $user_id User ID.
	 * @param bool   $is_b2b Whether user is B2B.
	 * @param bool   $is_approved Whether user is approved.
	 * @return bool True if available.
	 */
	private function check_basic_payment_availability( $gateway_id, $user_id, $is_b2b, $is_approved ) {
		// Guest users
		if ( ! $user_id ) {
			return $this->is_payment_method_available_to_guest( $gateway_id );
		}

		// Unapproved users get guest-level access
		if ( ! $is_approved ) {
			return $this->is_payment_method_available_to_guest( $gateway_id );
		}

		// B2C users
		if ( ! $is_b2b ) {
			return $this->is_payment_method_available_to_b2c( $gateway_id );
		}

		// B2B users without groups module active - use B2C settings as fallback
		return $this->is_payment_method_available_to_b2c( $gateway_id );
	}

	/**
	 * Check if payment method is available to guest users.
	 *
	 * @param string $gateway_id Payment gateway ID.
	 * @return bool True if available to guests.
	 */
	private function is_payment_method_available_to_guest( $gateway_id ) {
		// Get global guest payment method settings
		$guest_payment_methods = get_option( 'b2b_sales_kit_guest_payment_methods', array() );

		// If no restrictions set, allow all methods
		if ( empty( $guest_payment_methods ) ) {
			return true;
		}

		// Check if this method is explicitly allowed for guests
		return in_array( $gateway_id, $guest_payment_methods );
	}

	/**
	 * Check if payment method is available to B2C users.
	 *
	 * @param string $gateway_id Payment gateway ID.
	 * @return bool True if available to B2C users.
	 */
	private function is_payment_method_available_to_b2c( $gateway_id ) {
		// Get B2C payment method settings
		$b2c_payment_methods = get_option( 'b2bsk_b2c_payment_methods', array() );

		// If no restrictions set, allow all methods
		if ( empty( $b2c_payment_methods ) ) {
			return true;
		}

		// Check if this method is explicitly allowed for B2C
		return in_array( $gateway_id, $b2c_payment_methods );
	}

	/**
	 * Check if payment method is available to a specific group.
	 *
	 * @param string $gateway_id Payment gateway ID.
	 * @param int    $group_id Group ID.
	 * @param int    $user_id User ID for user-specific overrides.
	 * @return bool True if available to group.
	 */
	private function is_payment_method_available_to_group( $gateway_id, $group_id, $user_id ) {
		// Check user-specific overrides first
		$user_override = get_user_meta( $user_id, '_b2bsk_user_methods_override', true );
		
		if ( 'manual' === $user_override ) {
			// User has manual overrides - check user-specific settings
			$user_method_enabled = get_user_meta( $user_id, "_b2bsk_user_payment_method_{$gateway_id}", true );
			return 'yes' === $user_method_enabled;
		}

		// Use group settings
		$group_method_enabled = get_post_meta( $group_id, "_b2bsk_payment_method_{$gateway_id}", true );

		// Default to enabled if not explicitly set (backward compatibility)
		if ( '' === $group_method_enabled ) {
			return true;
		}

		return 'yes' === $group_method_enabled;
	}

	/**
	 * Check if user is approved.
	 *
	 * @param int $user_id User ID.
	 * @return bool True if approved or approval not required.
	 */
	private function is_user_approved( $user_id ) {
		if ( ! $user_id ) {
			return false; // Guests are not "approved"
		}

		$approved = get_user_meta( $user_id, '_b2bsk_account_approved', true );
		
		// If approval status is not set, assume approved (backward compatibility)
		if ( '' === $approved ) {
			return true;
		}

		return 'yes' === $approved;
	}

	/**
	 * Get available payment methods for a user.
	 *
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return array Array of available payment gateway IDs.
	 */
	public function get_available_payment_methods_for_user( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		$cache_key = "b2bsk_user_payment_methods_{$user_id}";
		$methods = get_transient( $cache_key );

		if ( false !== $methods ) {
			return $methods;
		}

		// Get all available gateways
		$all_gateways = WC()->payment_gateways->get_available_payment_gateways();
		$available_methods = array();

		foreach ( $all_gateways as $gateway_id => $gateway ) {
			if ( $this->is_payment_method_available_to_user( $gateway_id, $user_id ) ) {
				$available_methods[] = $gateway_id;
			}
		}

		// Cache for 30 minutes
		set_transient( $cache_key, $available_methods, 30 * MINUTE_IN_SECONDS );

		return $available_methods;
	}

	/**
	 * Filter gateway description to add B2B-specific information.
	 *
	 * @param string $description Gateway description.
	 * @param object $gateway Gateway object.
	 * @return string Filtered description.
	 */
	public function filter_gateway_description( $description, $gateway ) {
		$user_id = get_current_user_id();
		
		if ( ! $user_id || ! $this->is_groups_module_active() ) {
			return $description;
		}

		$is_b2b = B2BSK_Helper::is_b2b_user( $user_id );
		$group_id = B2BSK_Helper::get_user_group( $user_id );

		// Add group-specific gateway description if available
		if ( $is_b2b && $group_id ) {
			$group_description = get_post_meta( $group_id, "_b2bsk_payment_method_description_{$gateway->id}", true );
			if ( ! empty( $group_description ) ) {
				$description .= '<br><em>' . esc_html( $group_description ) . '</em>';
			}
		}

		return $description;
	}

	/**
	 * Filter gateway supports for admin contexts.
	 *
	 * @param bool   $supports Whether gateway supports feature.
	 * @param string $feature Feature being checked.
	 * @param object $gateway Gateway object.
	 * @return bool Filtered support status.
	 */
	public function filter_gateway_supports( $supports, $feature, $gateway ) {
		// Add any admin-specific gateway support filtering here
		return $supports;
	}

	/**
	 * Clear payment method cache for user.
	 *
	 * @param int $user_id User ID.
	 */
	public function clear_user_payment_cache( $user_id ) {
		delete_transient( "b2b_sales_kit_user_payment_methods_{$user_id}" );
		
		// Clear payment availability cache for all gateways
		$gateways = array_keys( WC()->payment_gateways->get_available_payment_gateways() );
		foreach ( $gateways as $gateway_id ) {
			delete_transient( "b2b_sales_kit_payment_available_{$gateway_id}_{$user_id}" );
		}
	}

	/**
	 * Clear payment method cache for group.
	 *
	 * @param int $group_id Group ID.
	 */
	public function clear_group_payment_cache( $group_id ) {
		// Only proceed if groups module is active
		if ( ! $this->is_groups_module_active() ) {
			return;
		}

		// Get all users in the group
		$users = get_users( array(
			'meta_key'   => '_b2bsk_group_id',
			'meta_value' => $group_id,
			'fields'     => 'ID',
		) );

		foreach ( $users as $user_id ) {
			$this->clear_user_payment_cache( $user_id );
		}
	}

	/**
	 * Check if groups module is active.
	 *
	 * @return bool True if groups module is active.
	 */
	private function is_groups_module_active() {
		return function_exists('b2bsk') && 
			   b2bsk()->get_core() && 
			   b2bsk()->get_core()->get_module_manager() && 
			   b2bsk()->get_core()->get_module_manager()->is_module_active( 'groups' );
	}
}
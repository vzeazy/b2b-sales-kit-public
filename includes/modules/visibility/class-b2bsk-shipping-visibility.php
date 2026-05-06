<?php
/**
 * Shipping Method Visibility Handler
 *
 * Controls which shipping methods are available to different user groups
 * and user types based on group settings and user overrides.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Visibility
 */

namespace B2BSalesKit\Modules\Visibility;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Shipping visibility class.
 */
class B2BSK_Shipping_Visibility {

	/**
	 * Initialize shipping visibility.
	 */
	public function init() {
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks.
	 */
	private function init_hooks() {
		// Filter available shipping methods
		add_filter( 'woocommerce_package_rates', array( $this, 'filter_shipping_methods' ), 10, 2 );
		
		// Filter shipping zones and methods based on user
		add_filter( 'woocommerce_shipping_zone_shipping_methods', array( $this, 'filter_zone_shipping_methods' ), 10, 3 );
		
		// Admin-side filtering for shipping management
		if ( is_admin() ) {
			add_filter( 'woocommerce_shipping_method_supports', array( $this, 'filter_shipping_supports' ), 10, 3 );
		}
	}

	/**
	 * Filter available shipping methods based on user permissions.
	 *
	 * @param array $rates Available shipping rates.
	 * @param array $package Shipping package data.
	 * @return array Filtered shipping rates.
	 */
	public function filter_shipping_methods( $rates, $package ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $rates;
		}

		$user_id = get_current_user_id();
		
		// Get user context (handle gracefully if B2B Sales Kit not fully loaded)
		$is_b2b = function_exists('b2bsk') ? B2BSK_Helper::is_b2b_user( $user_id ) : false;
		$group_id = $this->is_groups_module_active() ? B2BSK_Helper::get_user_group( $user_id ) : null;
		$is_approved = $this->is_user_approved( $user_id );

		$filtered_rates = array();

		foreach ( $rates as $rate_id => $rate ) {
			$method_id = $rate->get_method_id();
			
			if ( $this->is_shipping_method_available_to_user( $method_id, $user_id, $is_b2b, $group_id, $is_approved ) ) {
				$filtered_rates[ $rate_id ] = $rate;
			}
		}

		return apply_filters( 'b2bsk_filtered_shipping_rates', $filtered_rates, $rates, $package, $user_id );
	}

	/**
	 * Check if a shipping method is available to a specific user.
	 *
	 * @param string $method_id Shipping method ID.
	 * @param int    $user_id User ID.
	 * @param bool   $is_b2b Whether user is B2B.
	 * @param int    $group_id User's group ID.
	 * @param bool   $is_approved Whether user is approved.
	 * @return bool True if available, false otherwise.
	 */
	public function is_shipping_method_available_to_user( $method_id, $user_id = 0, $is_b2b = null, $group_id = null, $is_approved = null ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Cache key for this check
		$cache_key = "b2bsk_shipping_available_{$method_id}_{$user_id}";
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
		$available = $this->check_basic_shipping_availability( $method_id, $user_id, $is_b2b, $is_approved );

		// Only check group-based availability if groups module is active
		if ( $this->is_groups_module_active() && $is_b2b && $group_id ) {
			$available = $this->is_shipping_method_available_to_group( $method_id, $group_id, $user_id );
		}

		// Apply filters
		$available = apply_filters( 'b2bsk_shipping_method_available', $available, $method_id, $user_id, $is_b2b, $group_id );

		// Cache for 30 minutes
		set_transient( $cache_key, $available ? 1 : 0, 30 * MINUTE_IN_SECONDS );

		return $available;
	}

	/**
	 * Check basic shipping method availability (without group dependencies).
	 *
	 * @param string $method_id Shipping method ID.
	 * @param int    $user_id User ID.
	 * @param bool   $is_b2b Whether user is B2B.
	 * @param bool   $is_approved Whether user is approved.
	 * @return bool True if available.
	 */
	private function check_basic_shipping_availability( $method_id, $user_id, $is_b2b, $is_approved ) {
		// Guest users
		if ( ! $user_id ) {
			return $this->is_shipping_method_available_to_guest( $method_id );
		}

		// Unapproved users get guest-level access
		if ( ! $is_approved ) {
			return $this->is_shipping_method_available_to_guest( $method_id );
		}

		// B2C users
		if ( ! $is_b2b ) {
			return $this->is_shipping_method_available_to_b2c( $method_id );
		}

		// B2B users without groups module active - use B2C settings as fallback
		return $this->is_shipping_method_available_to_b2c( $method_id );
	}

	/**
	 * Check if shipping method is available to guest users.
	 *
	 * @param string $method_id Shipping method ID.
	 * @return bool True if available to guests.
	 */
	private function is_shipping_method_available_to_guest( $method_id ) {
		// Get global guest shipping method settings
		$guest_shipping_methods = get_option( 'b2b_sales_kit_guest_shipping_methods', array() );

		// If no restrictions set, allow all methods
		if ( empty( $guest_shipping_methods ) ) {
			return true;
		}

		// Check if this method is explicitly allowed for guests
		return in_array( $method_id, $guest_shipping_methods );
	}

	/**
	 * Check if shipping method is available to B2C users.
	 *
	 * @param string $method_id Shipping method ID.
	 * @return bool True if available to B2C users.
	 */
	private function is_shipping_method_available_to_b2c( $method_id ) {
		// Get B2C shipping method settings
		$b2c_shipping_methods = get_option( 'b2bsk_b2c_shipping_methods', array() );

		// If no restrictions set, allow all methods
		if ( empty( $b2c_shipping_methods ) ) {
			return true;
		}

		// Check if this method is explicitly allowed for B2C
		return in_array( $method_id, $b2c_shipping_methods );
	}

	/**
	 * Check if shipping method is available to a specific group.
	 *
	 * @param string $method_id Shipping method ID.
	 * @param int    $group_id Group ID.
	 * @param int    $user_id User ID for user-specific overrides.
	 * @return bool True if available to group.
	 */
	private function is_shipping_method_available_to_group( $method_id, $group_id, $user_id ) {
		// Check user-specific overrides first
		$user_override = get_user_meta( $user_id, '_b2bsk_user_methods_override', true );
		
		if ( 'manual' === $user_override ) {
			// User has manual overrides - check user-specific settings
			$user_method_enabled = get_user_meta( $user_id, "_b2bsk_user_shipping_method_{$method_id}", true );
			return 'yes' === $user_method_enabled;
		}

		// Use group settings
		$group_method_enabled = get_post_meta( $group_id, "_b2bsk_shipping_method_{$method_id}", true );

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
	 * Get available shipping methods for a user.
	 *
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return array Array of available shipping method IDs.
	 */
	public function get_available_shipping_methods_for_user( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		$cache_key = "b2bsk_user_shipping_methods_{$user_id}";
		$methods = get_transient( $cache_key );

		if ( false !== $methods ) {
			return $methods;
		}

		// Get all available shipping methods
		$shipping = WC()->shipping();
		$available_methods = array();

		// Get shipping methods from all zones
		$zones = \WC_Shipping_Zones::get_zones();
		$zones[0] = \WC_Shipping_Zones::get_zone( 0 )->get_data(); // Add default zone

		foreach ( $zones as $zone ) {
			if ( isset( $zone['shipping_methods'] ) ) {
				foreach ( $zone['shipping_methods'] as $method ) {
					$method_id = $method->id;
					if ( $this->is_shipping_method_available_to_user( $method_id, $user_id ) ) {
						$available_methods[] = $method_id;
					}
				}
			}
		}

		// Remove duplicates
		$available_methods = array_unique( $available_methods );

		// Cache for 30 minutes
		set_transient( $cache_key, $available_methods, 30 * MINUTE_IN_SECONDS );

		return $available_methods;
	}

	/**
	 * Filter zone shipping methods based on user permissions.
	 *
	 * @param array $methods Shipping methods.
	 * @param array $raw_methods Raw shipping methods.
	 * @param object $zone Shipping zone.
	 * @return array Filtered shipping methods.
	 */
	public function filter_zone_shipping_methods( $methods, $raw_methods, $zone ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $methods;
		}

		$user_id = get_current_user_id();
		$filtered_methods = array();

		foreach ( $methods as $instance_id => $method ) {
			$method_id = $method->id;
			
			if ( $this->is_shipping_method_available_to_user( $method_id, $user_id ) ) {
				$filtered_methods[ $instance_id ] = $method;
			}
		}

		return $filtered_methods;
	}

	/**
	 * Filter shipping supports for admin contexts.
	 *
	 * @param bool   $supports Whether method supports feature.
	 * @param string $feature Feature being checked.
	 * @param object $method Shipping method object.
	 * @return bool Filtered support status.
	 */
	public function filter_shipping_supports( $supports, $feature, $method ) {
		// Add any admin-specific shipping support filtering here
		return $supports;
	}

	/**
	 * Clear shipping method cache for user.
	 *
	 * @param int $user_id User ID.
	 */
	public function clear_user_shipping_cache( $user_id ) {
		delete_transient( "b2b_sales_kit_user_shipping_methods_{$user_id}" );
		
		// Clear shipping availability cache for all methods
		$shipping = WC()->shipping();
		$zones = \WC_Shipping_Zones::get_zones();
		$zones[0] = \WC_Shipping_Zones::get_zone( 0 )->get_data();

		foreach ( $zones as $zone ) {
			if ( isset( $zone['shipping_methods'] ) ) {
				foreach ( $zone['shipping_methods'] as $method ) {
					delete_transient( "b2b_sales_kit_shipping_available_{$method->id}_{$user_id}" );
				}
			}
		}
	}

	/**
	 * Get shipping method title with group-specific customization.
	 *
	 * @param string $title Original method title.
	 * @param string $method_id Shipping method ID.
	 * @param int    $user_id User ID.
	 * @return string Customized title.
	 */
	public function get_shipping_method_title( $title, $method_id, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Only proceed if groups module is active
		if ( ! $this->is_groups_module_active() ) {
			return $title;
		}

		$is_b2b = B2BSK_Helper::is_b2b_user( $user_id );
		$group_id = B2BSK_Helper::get_user_group( $user_id );

		// Add group-specific method title if available
		if ( $is_b2b && $group_id ) {
			$group_title = get_post_meta( $group_id, "_b2bsk_shipping_method_title_{$method_id}", true );
			if ( ! empty( $group_title ) ) {
				return $group_title;
			}
		}

		return $title;
	}

	/**
	 * Get shipping method description with group-specific customization.
	 *
	 * @param string $description Original method description.
	 * @param string $method_id Shipping method ID.
	 * @param int    $user_id User ID.
	 * @return string Customized description.
	 */
	public function get_shipping_method_description( $description, $method_id, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Only proceed if groups module is active
		if ( ! $this->is_groups_module_active() ) {
			return $description;
		}

		$is_b2b = B2BSK_Helper::is_b2b_user( $user_id );
		$group_id = B2BSK_Helper::get_user_group( $user_id );

		// Add group-specific method description if available
		if ( $is_b2b && $group_id ) {
			$group_description = get_post_meta( $group_id, "_b2bsk_shipping_method_description_{$method_id}", true );
			if ( ! empty( $group_description ) ) {
				return $group_description;
			}
		}

		return $description;
	}

	/**
	 * Clear shipping method cache for group.
	 *
	 * @param int $group_id Group ID.
	 */
	public function clear_group_shipping_cache( $group_id ) {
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
			$this->clear_user_shipping_cache( $user_id );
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
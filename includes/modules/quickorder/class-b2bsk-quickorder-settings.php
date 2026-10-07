<?php
/**
 * Quick Order Pad Settings Class
 *
 * Handles all settings management for the Quick Order Pad module.
 * Provides a clean interface for configuring B2B-focused ordering behavior.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/QuickOrder
 */

namespace B2BSalesKit\Modules\QuickOrder;

/**
 * Quick Order Pad settings management class.
 */
class B2BSK_QuickOrder_Settings {

	/**
	 * Settings option name in WordPress options table.
	 */
	const OPTION_NAME = 'b2b_sales_kit_quickorder_settings';

	/**
	 * Default settings values.
	 *
	 * @var array
	 */
	private static $default_settings = array(
		// General Settings
		'require_b2b_user'       => 'yes', // Only allow B2B users, not regular customers
		'restrict_to_b2b_groups' => array(), // Empty = accessible to all B2B users
		'access_denied_message'  => 'Quick Order Pad is available for B2B customers only.',

		// Display Options
		'products_per_page'      => 20,
		'show_sku_column'        => 'yes',
		'show_stock_status'      => 'yes',
		'show_product_images'    => 'yes',
		'allowed_product_types'  => array( 'simple', 'variable' ),
		'variation_display_mode' => 'matrix',

		// Search & Filtering
		'enable_search'          => 'yes',
		'enable_category_filter' => 'yes',
		
		// Hierarchical View Settings
		'enable_hierarchical_view' => 'yes',
		'default_view_mode'      => 'flat',
		'default_hierarchy_type' => 'category',
		'allow_user_view_preferences' => 'yes',
		
		// Popular Products Settings
		'popular_products_type' => 'store_wide',
		'popular_products_period' => '90',
		'popular_products_limit' => 50,
		'popular_products_min_orders' => 3,

		// Order Behavior
		'auto_redirect_to_cart'  => 'yes',
		'redirect_delay_seconds' => 2,
		'clear_cart_before_adding' => 'no',
		'show_success_message'   => 'yes',

		// Quantity Controls
		'enable_quick_action_buttons' => 'yes',
		'quick_action_buttons'   => '+1,+5,+10',
		'default_quantity'       => 1,
		'max_quantity_per_item'  => 999,
		'enable_keyboard_navigation' => 'yes',

		// Business Rules
		'minimum_order_value'    => 0,
		'show_pricing_to_users'  => 'yes',

		// Performance
		'cache_duration_minutes' => 5,
		'enable_order_persistence' => 'yes',
	);

	/**
	 * Settings sections configuration.
	 *
	 * @var array
	 */
	private static $settings_sections = array(
		'general' => array(
			'title' => 'General Settings',
			'description' => 'Basic access control and module configuration.',
		),
		'display' => array(
			'title' => 'Display Options',
			'description' => 'Control what information is shown to users.',
		),
		'behavior' => array(
			'title' => 'Order Behavior',
			'description' => 'Configure how the ordering process works.',
		),
		'performance' => array(
			'title' => 'Performance',
			'description' => 'Optimize performance and caching settings.',
		),
	);

	/**
	 * Settings fields configuration.
	 *
	 * @var array
	 */
	private static $settings_fields = array(
		'general' => array(
			'require_b2b_user' => array(
				'title' => 'Require B2B User',
				'type' => 'checkbox',
				'description' => 'Only allow B2B users to access Quick Order Pad (not regular WooCommerce customers).',
			),
			'restrict_to_b2b_groups' => array(
				'title' => 'Restrict to B2B Groups',
				'type' => 'multiselect',
				'description' => 'Leave empty to allow all B2B users. Select specific B2B groups to restrict access.',
				'options' => 'get_b2b_groups',
			),
			'access_denied_message' => array(
				'title' => 'Access Denied Message',
				'type' => 'textarea',
				'description' => 'Message shown to users without access.',
			),
		),
		'display' => array(
			'products_per_page' => array(
				'title' => 'Products per Page',
				'type' => 'number',
				'description' => 'Number of products to show at once (10-50).',
				'min' => 10,
				'max' => 50,
			),
			'show_sku_column' => array(
				'title' => 'Show SKU Column',
				'type' => 'checkbox',
				'description' => 'Display product SKUs in the table.',
			),
			'show_stock_status' => array(
				'title' => 'Show Stock Status',
				'type' => 'checkbox',
				'description' => 'Display stock availability information.',
			),
			'show_product_images' => array(
				'title' => 'Show Product Images',
				'type' => 'checkbox',
				'description' => 'Display product thumbnails (may affect performance).',
			),
			'allowed_product_types' => array(
				'title' => 'Allowed Product Types',
				'type' => 'multiselect',
				'description' => 'Which WooCommerce product types to show.',
				'options' => array(
					'simple' => 'Simple Products',
					'variable' => 'Variable Products',
					'grouped' => 'Grouped Products',
					'external' => 'External Products',
				),
			),
			'variation_display_mode' => array(
				'title' => 'Variable Product Display',
				'type' => 'select',
				'description' => 'Show variable products as one expandable matrix of variations or as separate variation rows. Existing installations retain flat mode until changed.',
				'options' => array(
					'matrix' => 'Matrix (parent with nested variations)',
					'flat' => 'Flat (one row per variation)',
				),
			),
			'enable_hierarchical_view' => array(
				'title' => 'Enable Hierarchical View',
				'type' => 'checkbox',
				'description' => 'Allow users to switch between flat and grouped product views.',
			),
			'default_view_mode' => array(
				'title' => 'Default View Mode',
				'type' => 'select',
				'description' => 'The default view mode for new users.',
				'options' => array(
					'flat' => 'Flat/List View',
					'hierarchical' => 'Hierarchical/Grouped View',
				),
			),
			'default_hierarchy_type' => array(
				'title' => 'Default Grouping Method',
				'type' => 'select',
				'description' => 'Default method for grouping products in hierarchical view.',
				'options' => array(
					'category' => 'Group by Category',
					'recent_orders' => 'Group by Recent Orders',
					'purchase_lists' => 'Group by Purchase Lists',
					'popular_products' => 'Group by Popular Products',
				),
			),
			'allow_user_view_preferences' => array(
				'title' => 'Allow User Preferences',
				'type' => 'checkbox',
				'description' => 'Allow users to save their preferred view mode and grouping method.',
			),
			'popular_products_type' => array(
				'title' => 'Popular Products Type',
				'type' => 'select',
				'description' => 'How to determine popular products.',
				'options' => array(
					'user_specific' => 'User-specific (their own purchase history)',
					'store_wide' => 'Store-wide (popular across all customers)',
					'hybrid' => 'Hybrid (user-specific with store-wide fallback)',
				),
			),
			'popular_products_period' => array(
				'title' => 'Popular Products Time Period',
				'type' => 'select',
				'description' => 'Time period for analyzing product popularity.',
				'options' => array(
					'30' => 'Last 30 days',
					'60' => 'Last 60 days',
					'90' => 'Last 90 days',
					'180' => 'Last 6 months',
					'365' => 'Last year',
				),
			),
			'popular_products_limit' => array(
				'title' => 'Popular Products Limit',
				'type' => 'number',
				'description' => 'Maximum number of popular products to display.',
				'default' => 50,
			),
			'popular_products_min_orders' => array(
				'title' => 'Minimum Orders Required',
				'type' => 'number',
				'description' => 'Minimum completed orders required for user-specific popular products.',
				'default' => 3,
			),
		),
		'behavior' => array(
			'enable_search' => array(
				'title' => 'Enable Search',
				'type' => 'checkbox',
				'description' => 'Allow users to search products.',
			),
			'enable_category_filter' => array(
				'title' => 'Enable Category Filter',
				'type' => 'checkbox',
				'description' => 'Allow filtering by product categories.',
			),
			'auto_redirect_to_cart' => array(
				'title' => 'Auto-redirect to Cart',
				'type' => 'checkbox',
				'description' => 'Automatically redirect to cart after adding items.',
			),
			'redirect_delay_seconds' => array(
				'title' => 'Redirect Delay (seconds)',
				'type' => 'number',
				'description' => 'Delay before redirecting to cart (1-10 seconds).',
				'min' => 1,
				'max' => 10,
			),
			'show_success_message' => array(
				'title' => 'Show Success Message',
				'type' => 'checkbox',
				'description' => 'Display success banner when items are added.',
			),
			'enable_quick_action_buttons' => array(
				'title' => 'Enable Quick Action Buttons',
				'type' => 'checkbox',
				'description' => 'Show +1, +5, +10 buttons for quick quantity selection.',
			),
			'enable_keyboard_navigation' => array(
				'title' => 'Enable Keyboard Navigation',
				'type' => 'checkbox',
				'description' => 'Allow Arrow keys to move between quantity fields and Enter to add the current line.',
			),
			'quick_action_buttons' => array(
				'title' => 'Quick Action Buttons',
				'type' => 'text',
				'description' => 'Comma-separated list (e.g., +1,+5,+10). Leave empty to show no buttons. Only applies when Quick Action Buttons are enabled.',
			),
			'max_quantity_per_item' => array(
				'title' => 'Maximum Quantity per Item',
				'type' => 'number',
				'description' => 'Prevent abuse with quantity limits.',
				'min' => 1,
				'max' => 9999,
			),
		),
		'performance' => array(
			'cache_duration_minutes' => array(
				'title' => 'Cache Duration (minutes)',
				'type' => 'number',
				'description' => 'How long to cache product queries.',
				'min' => 1,
				'max' => 60,
			),
			'enable_order_persistence' => array(
				'title' => 'Enable Order Persistence',
				'type' => 'checkbox',
				'description' => 'Save order contents in browser storage.',
			),
		),
	);

	/**
	 * Get all settings with defaults applied.
	 *
	 * @return array Settings array.
	 */
	public static function get_settings() {
		$saved_settings = get_option( self::OPTION_NAME, array() );

		// A non-empty option predates variation_display_mode. Preserve the
		// existing flat experience once, while fresh installs use matrix mode.
		if ( is_array( $saved_settings ) && ! empty( $saved_settings ) && ! array_key_exists( 'variation_display_mode', $saved_settings ) ) {
			$saved_settings['variation_display_mode'] = 'flat';
			update_option( self::OPTION_NAME, $saved_settings, false );
		}

		return wp_parse_args( $saved_settings, self::$default_settings );
	}

	/**
	 * Migrate an existing Quick Order option to the new display contract.
	 *
	 * @return bool Whether a migration was written.
	 */
	public static function maybe_migrate_existing_settings() {
		$saved_settings = get_option( self::OPTION_NAME, null );

		if ( is_array( $saved_settings ) && ! empty( $saved_settings ) && ! array_key_exists( 'variation_display_mode', $saved_settings ) ) {
			$saved_settings['variation_display_mode'] = 'flat';
			return update_option( self::OPTION_NAME, $saved_settings, false );
		}

		return false;
	}

	/**
	 * Get a specific setting value.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $default Default value if setting doesn't exist.
	 * @return mixed Setting value.
	 */
	public static function get_setting( $key, $default = null ) {
		$settings = self::get_settings();
		
		if ( isset( $settings[ $key ] ) ) {
			return $settings[ $key ];
		}
		
		return $default !== null ? $default : ( isset( self::$default_settings[ $key ] ) ? self::$default_settings[ $key ] : null );
	}

	/**
	 * Update a specific setting.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $value Setting value.
	 * @return bool Whether the update was successful.
	 */
	public static function update_setting( $key, $value ) {
		$settings = self::get_settings();
		$settings[ $key ] = $value;
		return update_option( self::OPTION_NAME, $settings );
	}

	/**
	 * Update multiple settings at once.
	 *
	 * @param array $new_settings Settings to update.
	 * @return bool Whether the update was successful.
	 */
	public static function update_settings( $new_settings ) {
		$settings = self::get_settings();
		$settings = array_merge( $settings, $new_settings );
		return update_option( self::OPTION_NAME, $settings );
	}

	/**
	 * Get default settings.
	 *
	 * @return array Default settings.
	 */
	public static function get_default_settings() {
		return self::$default_settings;
	}

	/**
	 * Reset settings to defaults.
	 *
	 * @return bool Whether the reset was successful.
	 */
	public static function reset_to_defaults() {
		return update_option( self::OPTION_NAME, self::$default_settings );
	}

	/**
	 * Get settings sections.
	 *
	 * @return array Settings sections.
	 */
	public static function get_settings_sections() {
		return self::$settings_sections;
	}

	/**
	 * Get settings fields.
	 *
	 * @return array Settings fields.
	 */
	public static function get_settings_fields() {
		return self::$settings_fields;
	}

	/**
	 * Sanitize and validate settings.
	 *
	 * @param array $input Raw input from form.
	 * @return array Sanitized settings.
	 */
	public static function sanitize_settings( $input ) {
		// Preserve unrelated values when a settings section or API client sends
		// only a partial option. Hidden checkbox fields still explicitly submit
		// "no" when the administrator unchecks a control.
		$current_settings = self::get_settings();
		$sanitized = $current_settings;

		if ( ! is_array( $input ) ) {
			return $sanitized;
		}
		
		// Handle checkbox fields that don't submit when unchecked
		$checkbox_fields = array(
			'require_b2b_user',
			'show_sku_column',
			'show_stock_status',
			'show_product_images',
			'enable_search',
			'enable_category_filter',
			'enable_hierarchical_view',
			'allow_user_view_preferences',
			'auto_redirect_to_cart',
			'show_success_message',
			'enable_quick_action_buttons',
			'enable_keyboard_navigation',
			'enable_order_persistence'
		);
		
		// A complete settings form includes the hidden checkbox values. For a
		// partial API/section update, preserve checkbox values that were not
		// included at all.
		$has_checkbox_input = (bool) array_intersect( $checkbox_fields, array_keys( $input ) );
		if ( $has_checkbox_input ) {
			foreach ( $checkbox_fields as $checkbox_field ) {
				if ( ! isset( $input[ $checkbox_field ] ) ) {
					$input[ $checkbox_field ] = 'no';
				}
			}
		}
		
		foreach ( $input as $key => $value ) {
			switch ( $key ) {
				case 'require_b2b_user':
				case 'show_sku_column':
				case 'show_stock_status':
				case 'show_product_images':
				case 'enable_search':
				case 'enable_category_filter':
				case 'enable_hierarchical_view':
				case 'allow_user_view_preferences':
				case 'auto_redirect_to_cart':
				case 'show_success_message':
				case 'enable_quick_action_buttons':
				case 'enable_keyboard_navigation':
				case 'enable_order_persistence':
					$sanitized[ $key ] = $value === 'yes' ? 'yes' : 'no';
					break;
					
				case 'variation_display_mode':
					$sanitized[ $key ] = in_array( $value, array( 'matrix', 'flat' ), true ) ? $value : self::get_setting( 'variation_display_mode', 'matrix' );
					break;

				case 'default_view_mode':
					$sanitized[ $key ] = in_array( $value, array( 'flat', 'hierarchical' ), true ) ? $value : 'flat';
					break;
					
				case 'default_hierarchy_type':
					$sanitized[ $key ] = in_array( $value, array( 'category', 'recent_orders', 'purchase_lists', 'popular_products' ), true ) ? $value : 'category';
					break;
					
				case 'products_per_page':
					$sanitized[ $key ] = max( 10, min( 50, absint( $value ) ) );
					break;
					
				case 'redirect_delay_seconds':
					$sanitized[ $key ] = max( 1, min( 10, absint( $value ) ) );
					break;
					
				case 'max_quantity_per_item':
					$sanitized[ $key ] = max( 1, min( 9999, absint( $value ) ) );
					break;
					
				case 'cache_duration_minutes':
					$sanitized[ $key ] = max( 1, min( 60, absint( $value ) ) );
					break;
					
				case 'minimum_order_value':
					$sanitized[ $key ] = max( 0, floatval( $value ) );
					break;
					
				case 'access_denied_message':
					$sanitized[ $key ] = wp_kses_post( $value );
					break;
					
				case 'quick_action_buttons':
					$sanitized[ $key ] = sanitize_text_field( $value );
					break;
					
				case 'restrict_to_b2b_groups':
					if ( is_array( $value ) ) {
						$sanitized[ $key ] = array_values( array_filter( array_map( 'absint', $value ) ) );
					} else {
						$sanitized[ $key ] = array();
					}
					break;

				case 'allowed_product_types':
					$allowed_types = array( 'simple', 'variable', 'grouped', 'external' );
					$requested_types = is_array( $value ) ? $value : array();
					$requested_types = array_map(
						function( $type ) {
							return is_scalar( $type ) ? sanitize_key( (string) $type ) : '';
						},
						$requested_types
					);
					$sanitized[ $key ] = array_values( array_unique( array_intersect( $allowed_types, $requested_types ) ) );
					break;
					
				default:
					$sanitized[ $key ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
					break;
			}
		}
		
		return $sanitized;
	}

	/**
	 * Get available user roles for settings.
	 *
	 * @return array User roles array.
	 */
	public static function get_user_roles() {
		global $wp_roles;
		
		if ( ! isset( $wp_roles ) ) {
			$wp_roles = new \WP_Roles();
		}
		
		$roles = array();
		foreach ( $wp_roles->roles as $role_key => $role ) {
			$roles[ $role_key ] = $role['name'];
		}
		
		return $roles;
	}

	/**
	 * Check if current user can access Quick Order Pad.
	 *
	 * @param int $user_id User ID to check.
	 * @return bool Whether user has access.
	 */
	public static function user_has_access( $user_id = null ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Administrators and shop managers always have access
		if ( $user_id && user_can( $user_id, 'manage_woocommerce' ) ) {
			return true;
		}

		$settings = self::get_settings();

		// If B2B user is not required, allow access for all users including guests
		if ( $settings['require_b2b_user'] !== 'yes' ) {
			return true;
		}

		// If B2B user is required, must be logged in
		if ( ! $user_id ) {
			return false;
		}

		// Check if B2B user
		if ( ! \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user_id ) ) {
			return false;
		}

		// Check B2B group restrictions
		$restricted_groups = $settings['restrict_to_b2b_groups'];
		if ( ! empty( $restricted_groups ) && is_array( $restricted_groups ) ) {
			$user_group = \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user_id );
			
			// User must have a group and it must be in the allowed list
			if ( ! $user_group || ! in_array( $user_group, $restricted_groups ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get parsed quick action buttons.
	 *
	 * @return array Array of button values.
	 */
	public static function get_quick_action_buttons() {
		// Check if quick action buttons are enabled
		if ( self::get_setting( 'enable_quick_action_buttons' ) !== 'yes' ) {
			return array();
		}
		
		$buttons_string = self::get_setting( 'quick_action_buttons', '+1,+5,+10' );
		$buttons = explode( ',', $buttons_string );
		
		$parsed_buttons = array();
		foreach ( $buttons as $button ) {
			$button = trim( $button );
			if ( preg_match( '/^\+(\d+)$/', $button, $matches ) ) {
				$value = intval( $matches[1] );
				if ( $value > 0 && $value <= 100 ) {
					$parsed_buttons[] = array(
						'label' => $button,
						'value' => $value,
					);
				}
			}
		}
		
		// Only provide fallback if the setting is completely empty (not just invalid buttons)
		if ( empty( $parsed_buttons ) && empty( trim( $buttons_string ) ) && self::get_setting( 'enable_quick_action_buttons' ) === 'yes' ) {
			$parsed_buttons = array(
				array( 'label' => '+1', 'value' => 1 ),
				array( 'label' => '+5', 'value' => 5 ),
				array( 'label' => '+10', 'value' => 10 ),
			);
		}
		
		return $parsed_buttons;
	}

	/**
	 * Get user's view mode preference.
	 *
	 * @param int $user_id User ID (optional, defaults to current user).
	 * @return string User's preferred view mode.
	 */
	public static function get_user_view_mode( $user_id = null ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		
		// Check if user preferences are enabled
		if ( self::get_setting( 'allow_user_view_preferences' ) !== 'yes' ) {
			return self::get_setting( 'default_view_mode', 'flat' );
		}
		
		// Get user preference or fallback to default
		$user_preference = get_user_meta( $user_id, '_b2bsk_quickorder_view_mode', true );
		if ( ! $user_preference ) {
			$user_preference = self::get_setting( 'default_view_mode', 'flat' );
		}
		
		// Validate preference
		return in_array( $user_preference, array( 'flat', 'hierarchical' ) ) ? $user_preference : 'flat';
	}

	/**
	 * Get user's hierarchy type preference.
	 *
	 * @param int $user_id User ID (optional, defaults to current user).
	 * @return string User's preferred hierarchy type.
	 */
	public static function get_user_hierarchy_type( $user_id = null ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		
		// Check if user preferences are enabled
		if ( self::get_setting( 'allow_user_view_preferences' ) !== 'yes' ) {
			return self::get_setting( 'default_hierarchy_type', 'category' );
		}
		
		// Get user preference or fallback to default
		$user_preference = get_user_meta( $user_id, '_b2bsk_quickorder_hierarchy_type', true );
		if ( ! $user_preference ) {
			$user_preference = self::get_setting( 'default_hierarchy_type', 'category' );
		}
		
		// Validate preference
		return in_array( $user_preference, array( 'category', 'recent_orders', 'purchase_lists', 'popular_products' ), true ) ? $user_preference : 'category';
	}

	/**
	 * Save user's view mode preference.
	 *
	 * @param string $view_mode View mode ('flat' or 'hierarchical').
	 * @param int $user_id User ID (optional, defaults to current user).
	 * @return bool Whether the preference was saved.
	 */
	public static function save_user_view_mode( $view_mode, $user_id = null ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		
		// Check if user preferences are enabled
		if ( self::get_setting( 'allow_user_view_preferences' ) !== 'yes' ) {
			return false;
		}
		
		// Validate view mode
		if ( ! in_array( $view_mode, array( 'flat', 'hierarchical' ) ) ) {
			return false;
		}
		
		return update_user_meta( $user_id, '_b2bsk_quickorder_view_mode', $view_mode );
	}

	/**
	 * Save user's hierarchy type preference.
	 *
	 * @param string $hierarchy_type Hierarchy type ('category', 'recent_orders').
	 * @param int $user_id User ID (optional, defaults to current user).
	 * @return bool Whether the preference was saved.
	 */
	public static function save_user_hierarchy_type( $hierarchy_type, $user_id = null ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		
		// Check if user preferences are enabled
		if ( self::get_setting( 'allow_user_view_preferences' ) !== 'yes' ) {
			return false;
		}
		
		// Validate hierarchy type
		if ( ! in_array( $hierarchy_type, array( 'category', 'recent_orders', 'purchase_lists', 'popular_products' ), true ) ) {
			return false;
		}
		
		return update_user_meta( $user_id, '_b2bsk_quickorder_hierarchy_type', $hierarchy_type );
	}

	/**
	 * Get available B2B groups for the multiselect option.
	 *
	 * @return array Array of group_id => group_name pairs.
	 */
	public static function get_b2b_groups() {
		$groups = get_posts( array(
			'post_type' => 'b2bsk_group',
			'post_status' => 'publish',
			'numberposts' => -1,
			'orderby' => 'title',
			'order' => 'ASC',
		) );

		$group_options = array();
		foreach ( $groups as $group ) {
			$group_options[ $group->ID ] = $group->post_title;
		}

		return $group_options;
	}

}
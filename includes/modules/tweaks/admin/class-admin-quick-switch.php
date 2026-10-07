<?php
/**
 * Admin Customer Quick-Switch Enhancement Tweak
 *
 * Extends the existing impersonation system with quick-switch functionality
 * accessible from the WordPress admin bar for instant customer context switching.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks/Admin
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Admin;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;
use B2BSalesKit\Core\B2BSK_Helper;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Customer Quick-Switch Enhancement Class
 *
 * Provides one-click customer impersonation from anywhere in WordPress admin:
 * - Admin bar integration with customer search
 * - Quick-switch dropdown with recent customers
 * - Integration with existing B2B Sales Kit impersonation system
 * - Customer search with group information
 * - Direct frontend redirection after switch
 *
 * @since 1.0.0
 */
class Admin_Quick_Switch extends B2BSK_Tweak_Abstract {

	/**
	 * Constructor.
	 *
	 * Sets up the tweak properties.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();

		$this->id          = 'admin_quick_switch';
		$this->name        = __( 'Admin Customer Quick-Switch', 'b2b-sales-kit' );
		$this->description = __( 'Adds quick customer switching to the admin bar with search and recent customers functionality.', 'b2b-sales-kit' );
		$this->category    = 'admin';
	}

	/**
	 * Check if this tweak is available.
	 *
	 * Requires proper admin permissions and B2B Sales Kit helper functions.
	 *
	 * @since 1.0.0
	 * @return bool Whether this tweak is available.
	 */
	public function is_available() {
		return current_user_can( 'manage_woocommerce' ) && class_exists( 'B2BSalesKit\Core\B2BSK_Helper' );
	}

	/**
	 * Initialize the tweak functionality.
	 *
	 * Sets up admin bar integration and AJAX handlers.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		if ( ! is_admin() && ! is_admin_bar_showing() ) {
			return;
		}

		// Add quick-switch to admin bar
		add_action( 'admin_bar_menu', array( $this, 'add_quick_switch_bar' ), 85 );

		// Enqueue admin assets
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );

		// AJAX handlers
		add_action( 'wp_ajax_b2bsk_quick_switch_customer', array( $this, 'handle_quick_switch' ) );
		add_action( 'wp_ajax_b2bsk_switch_back', array( $this, 'handle_switch_back' ) );
		add_action( 'wp_ajax_b2bsk_search_customers_quick', array( $this, 'search_customers' ) );
		add_action( 'wp_ajax_b2bsk_get_recent_customers', array( $this, 'get_recent_customers' ) );

		// Track customer switches for recent list
		add_action( 'b2bsk_impersonation_started', array( $this, 'track_customer_switch' ), 10, 2 );
		
		// Force admin bar to show when impersonating
		add_filter( 'show_admin_bar', array( $this, 'force_admin_bar_when_impersonating' ), 999 );
		
		// Add floating switch back button as fallback
		add_action( 'wp_footer', array( $this, 'add_floating_switch_back_button' ), 999 );
		
		// Also try admin_footer for admin pages
		add_action( 'admin_footer', array( $this, 'add_floating_switch_back_button' ), 999 );
		
		
		// Add WooCommerce My Account menu item
		if ( class_exists( 'WooCommerce' ) ) {
			add_filter( 'woocommerce_account_menu_items', array( $this, 'add_switch_back_account_menu_item' ), 999 );
			add_filter( 'woocommerce_get_endpoint_url', array( $this, 'switch_back_account_menu_url' ), 10, 4 );
		}
		
		// Add failsafe URL parameter handler
		add_action( 'init', array( $this, 'handle_failsafe_switch_back' ), 1 );
		
		// Add proper user switching handler (fixes race condition)
		add_action( 'wp_loaded', array( $this, 'handle_user_switch_redirect' ), 1 );
		
		// Add admin notice with failsafe instructions
		add_action( 'admin_notices', array( $this, 'show_impersonation_notice' ) );

		$this->log( 'Admin Quick-Switch tweak initialized' );
	}

	/**
	 * Add quick-switch menu to admin bar.
	 *
	 * Creates the admin bar menu with proper WordPress submenu structure.
	 *
	 * @since 1.0.0
	 * @param WP_Admin_Bar $wp_admin_bar The admin bar object.
	 */
	public function add_quick_switch_bar( $wp_admin_bar ) {
		$title_icon = '<span class="ab-icon dashicons-admin-users"></span>';

		
		// Check if impersonation is currently active FIRST
		$current_impersonation = $this->get_current_impersonation();
		
		// If we're impersonating, always show the switch back option
		// Otherwise, check for manage_woocommerce capability
		if ( ! $current_impersonation && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		
		if ( $current_impersonation ) {
			// Show "Switch Back" when impersonating
			$wp_admin_bar->add_node( array(
				'id'    => 'b2bsk-switch-back',
				'title' => $title_icon . sprintf( __( 'Switch back to %s', 'b2b-sales-kit' ), $current_impersonation['original_name'] ),
				'href'  => wp_nonce_url( 
					admin_url( 'admin-ajax.php?action=b2bsk_switch_back' ), 
					'b2bsk_switch_back' 
				),
				'meta'  => array(
					'class' => 'b2bsk-switch-back-active',
				),
			) );
		} else {
			// Main parent menu when not impersonating
			$wp_admin_bar->add_node( array(
				'id'    => 'b2bsk-quick-switch',
				'title' => $title_icon . __( 'Quick Switch', 'b2b-sales-kit' ),
				'href'  => '#',
			) );

			// Search customers link
			$wp_admin_bar->add_node( array(
				'parent' => 'b2bsk-quick-switch',
				'id'     => 'b2bsk-switch-search',
				'title'  => __( 'Search Customers...', 'b2b-sales-kit' ),
				'href'   => '#',
				'meta'   => array(
					'class' => 'b2bsk-search-trigger',
				),
			) );

			// Divider
			$wp_admin_bar->add_node( array(
				'parent' => 'b2bsk-quick-switch',
				'id'     => 'b2bsk-divider',
				'title'  => '',
				'href'   => false,
				'meta'   => array(
					'class' => 'ab-empty-item b2bsk-divider',
				),
			) );

			// Load recent customers dynamically
			$this->add_recent_customers_to_menu( $wp_admin_bar );
		}
	}

	/**
	 * Add recent customers to admin bar menu.
	 *
	 * @since 1.0.0
	 * @param WP_Admin_Bar $wp_admin_bar The admin bar object.
	 */
	private function add_recent_customers_to_menu( $wp_admin_bar ) {
		$recent_customers = get_user_meta( get_current_user_id(), 'b2bsk_recent_customer_switches', true );
		if ( ! is_array( $recent_customers ) ) {
			$recent_customers = array();
		}

		$max_recent = $this->get_setting( 'max_recent_customers', 5 );
		$recent_customers = array_slice( $recent_customers, 0, $max_recent );

		if ( empty( $recent_customers ) ) {
			$wp_admin_bar->add_node( array(
				'parent' => 'b2bsk-quick-switch',
				'id'     => 'b2bsk-no-recent',
				'title'  => __( 'No recent customers', 'b2b-sales-kit' ),
				'href'   => false,
				'meta'   => array(
					'class' => 'ab-empty-item',
				),
			) );
			return;
		}

		foreach ( $recent_customers as $index => $customer_data ) {
			$customer = get_user_by( 'ID', $customer_data['id'] );
			if ( ! $customer ) {
				continue;
			}

			$group_name = '';
			$is_b2b = false;
			
			// Check if B2BSK_Helper class exists and use it
			if ( class_exists( 'B2BSalesKit\Core\B2BSK_Helper' ) ) {
				$is_b2b = B2BSK_Helper::is_b2b_user( $customer->ID );
				if ( $is_b2b ) {
					$group_name = B2BSK_Helper::get_user_group_name( $customer->ID );
				}
			} else {
				// Fallback: Check user meta directly
				$is_b2b = get_user_meta( $customer->ID, '_b2bsk_is_b2b', true ) === 'yes';
			}

			// Keep titles simple in admin bar
			$title = $customer->display_name;
			if ( $is_b2b && $group_name ) {
				$title .= ' • ' . esc_html( $group_name );
			}

			$wp_admin_bar->add_node( array(
				'parent' => 'b2bsk-quick-switch',
				'id'     => 'b2bsk-recent-' . $customer->ID,
				'title'  => $title,
				'href'   => wp_nonce_url( 
					admin_url( 'admin-ajax.php?action=b2bsk_quick_switch_customer&customer_id=' . $customer->ID ), 
					'b2bsk_quick_switch_' . $customer->ID 
				),
				'meta'   => array(
					'class' => 'b2bsk-recent-customer-item',
				),
			) );
		}
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * Loads the JavaScript and CSS needed for quick-switch functionality.
	 *
	 * @since 1.0.0
	 */
	public function enqueue_admin_assets() {
		// Check if impersonation is active or user has permissions
		$current_impersonation = $this->get_current_impersonation();
		if ( ! $current_impersonation && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		wp_enqueue_script(
			'b2bsk-admin-quick-switch',
			B2B_SALES_KIT_URL . 'assets/js/admin-quick-switch.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_enqueue_style(
			'b2bsk-admin-quick-switch',
			B2B_SALES_KIT_URL . 'assets/css/admin-quick-switch.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		$this->localize_quick_switch_script();
	}

	/**
	 * Enqueue frontend scripts when admin bar is showing.
	 *
	 * Loads scripts for frontend quick-switch functionality.
	 *
	 * @since 1.0.0
	 */
	public function enqueue_frontend_assets() {
		if ( ! is_admin_bar_showing() ) {
			return;
		}
		
		// Reuse admin assets for the frontend admin bar to ensure consistency.
		$this->enqueue_admin_assets();
	}

	/**
	 * Localize script with data and translations.
	 *
	 * Provides JavaScript with necessary data and translations.
	 *
	 * @since 1.0.0
	 */
	private function localize_quick_switch_script() {
		$script_data = array(
			'ajax_url'     => admin_url( 'admin-ajax.php' ),
			'search_nonce' => $this->create_nonce( 'b2bsk_customer_search' ),
			'switch_nonce' => $this->create_nonce( 'b2bsk_quick_switch' ),
			'recent_nonce' => $this->create_nonce( 'b2bsk_recent_customers' ),
			'shop_url'     => wc_get_page_permalink( 'shop' ),
			'i18n'         => array(
				'searching'           => __( 'Searching...', 'b2b-sales-kit' ),
				'no_results'          => __( 'No customers found', 'b2b-sales-kit' ),
				'switch_confirm'      => __( 'Switch to customer: {name}?', 'b2b-sales-kit' ),
				'switching'           => __( 'Switching...', 'b2b-sales-kit' ),
				'switch_error'        => __( 'Failed to switch customer', 'b2b-sales-kit' ),
				'search_placeholder'  => __( 'Search customers...', 'b2b-sales-kit' ),
				'loading_recent'      => __( 'Loading recent customers...', 'b2b-sales-kit' ),
				'no_recent'           => __( 'No recent customers', 'b2b-sales-kit' ),
				'stop_confirm'        => __( 'Stop customer impersonation?', 'b2b-sales-kit' ),
			),
		);

		// Localize for both admin and frontend scripts
		if ( wp_script_is( 'b2bsk-admin-quick-switch', 'enqueued' ) ) {
			wp_localize_script( 'b2bsk-admin-quick-switch', 'b2bsk_quick_switch', $script_data );
		}
		
		if ( wp_script_is( 'b2bsk-quick-switch-frontend', 'enqueued' ) ) {
			wp_localize_script( 'b2bsk-quick-switch-frontend', 'b2bsk_quick_switch', $script_data );
		}
	}

	/**
	 * Search customers via AJAX.
	 *
	 * Provides customer search with B2B group information.
	 *
	 * @since 1.0.0
	 */
	public function search_customers() {
		// Verify nonce
		if ( ! $this->verify_nonce( $_POST['security'] ?? '', 'b2bsk_customer_search' ) ) {
			wp_send_json_error( __( 'Invalid security token.', 'b2b-sales-kit' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		$search_term = sanitize_text_field( $_POST['search'] ?? '' );
		
		if ( strlen( $search_term ) < 2 ) {
			wp_send_json_success( array( 'customers' => array() ) );
		}

		// Search customers with B2B filter if enabled
		$search_args = array(
			'search'         => '*' . esc_attr( $search_term ) . '*',
			'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			'fields'         => array( 'ID', 'user_login', 'user_email', 'display_name' ),
			'number'         => 15,
		);

		// Filter by B2B users if setting is enabled
		$b2b_only = $this->get_setting( 'b2b_customers_only', 'yes' );
		
		if ( 'yes' === $b2b_only ) {
			$search_args['meta_query'] = array(
				array(
					'key'     => '_b2bsk_is_b2b',
					'value'   => 'yes',
					'compare' => '=',
				),
			);
		}
		
		$customers = get_users( $search_args );

		$results = array();
		foreach ( $customers as $customer ) {
			$group_name = '';
			$is_b2b = false;
			
			// Check if B2BSK_Helper class exists and use it
			if ( class_exists( 'B2BSalesKit\Core\B2BSK_Helper' ) ) {
				$is_b2b = B2BSK_Helper::is_b2b_user( $customer->ID );
				if ( $is_b2b ) {
					$group_name = B2BSK_Helper::get_user_group_name( $customer->ID );
				}
			} else {
				// Fallback: Check user meta directly
				$is_b2b = get_user_meta( $customer->ID, '_b2bsk_is_b2b', true ) === 'yes';
				if ( $is_b2b ) {
					$group_id = get_user_meta( $customer->ID, '_b2bsk_group_id', true );
					if ( $group_id ) {
						$group_post = get_post( $group_id );
						$group_name = $group_post ? $group_post->post_title : '';
					}
				}
			}

			$results[] = array(
				'id'          => $customer->ID,
				'name'        => $customer->display_name,
				'email'       => $customer->user_email,
				'login'       => $customer->user_login,
				'group'       => $group_name ?: __( 'No Group', 'b2b-sales-kit' ),
				'is_b2b'      => $is_b2b,
				'nonce'       => wp_create_nonce( 'b2bsk_quick_switch_' . $customer->ID ),
				'switch_url'  => wp_nonce_url(
					admin_url( 'admin-ajax.php?action=b2bsk_quick_switch_customer&customer_id=' . $customer->ID ),
					'b2bsk_quick_switch_' . $customer->ID
				),
			);
		}

		wp_send_json_success( array( 'customers' => $results ) );
	}

	/**
	 * Get recent customers via AJAX.
	 *
	 * Returns recently switched customers for quick access.
	 *
	 * @since 1.0.0
	 */
	public function get_recent_customers() {
		// Verify nonce
		if ( ! $this->verify_nonce( $_POST['security'] ?? '', 'b2bsk_recent_customers' ) ) {
			wp_send_json_error( __( 'Invalid security token.', 'b2b-sales-kit' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		$recent_customers = get_user_meta( get_current_user_id(), 'b2bsk_recent_customer_switches', true );
		if ( ! is_array( $recent_customers ) ) {
			$recent_customers = array();
		}

		$results = array();
		$max_recent = $this->get_setting( 'max_recent_customers', 5 );
		$recent_customers = array_slice( $recent_customers, 0, $max_recent );

		foreach ( $recent_customers as $customer_data ) {
			// Verify customer still exists
			$customer = get_user_by( 'ID', $customer_data['id'] );
			if ( ! $customer ) {
				continue;
			}

			$group_name = '';
			$is_b2b = false;
			
			// Check if B2BSK_Helper class exists and use it
			if ( class_exists( 'B2BSalesKit\Core\B2BSK_Helper' ) ) {
				$is_b2b = B2BSK_Helper::is_b2b_user( $customer->ID );
				if ( $is_b2b ) {
					$group_name = B2BSK_Helper::get_user_group_name( $customer->ID );
				}
			} else {
				// Fallback: Check user meta directly
				$is_b2b = get_user_meta( $customer->ID, '_b2bsk_is_b2b', true ) === 'yes';
				if ( $is_b2b ) {
					$group_id = get_user_meta( $customer->ID, '_b2bsk_group_id', true );
					if ( $group_id ) {
						$group_post = get_post( $group_id );
						$group_name = $group_post ? $group_post->post_title : '';
					}
				}
			}

			$results[] = array(
				'id'          => $customer->ID,
				'name'        => $customer->display_name,
				'email'       => $customer->user_email,
				'group'       => $group_name ?: __( 'No Group', 'b2b-sales-kit' ),
				'is_b2b'      => $is_b2b,
				'last_switch' => $customer_data['timestamp'],
				'switch_url'  => wp_nonce_url(
					admin_url( 'admin-ajax.php?action=b2bsk_quick_switch_customer&customer_id=' . $customer->ID ),
					'b2bsk_quick_switch'
				),
			);
		}

		wp_send_json_success( array( 'customers' => $results ) );
	}

	/**
	 * Handle quick customer switch via AJAX.
	 *
	 * Uses secure WordPress user switching with proper cookie management.
	 *
	 * @since 1.0.0
	 */
	public function handle_quick_switch() {
		// Handle both GET (direct links) and POST (AJAX) requests
		$customer_id = absint( $_POST['customer_id'] ?? $_GET['customer_id'] ?? 0 );
		$nonce = $_POST['_wpnonce'] ?? $_GET['_wpnonce'] ?? '';
		
		// Verify nonce with customer-specific action
		if ( ! wp_verify_nonce( $nonce, 'b2bsk_quick_switch_' . $customer_id ) ) {
			if ( wp_doing_ajax() ) {
				wp_send_json_error( __( 'Invalid security token.', 'b2b-sales-kit' ) );
			} else {
				wp_die( __( 'Invalid security token.', 'b2b-sales-kit' ) );
			}
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			if ( wp_doing_ajax() ) {
				wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
			} else {
				wp_die( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
			}
		}

		if ( ! $customer_id ) {
			if ( wp_doing_ajax() ) {
				wp_send_json_error( __( 'Invalid customer ID.', 'b2b-sales-kit' ) );
			} else {
				wp_die( __( 'Invalid customer ID.', 'b2b-sales-kit' ) );
			}
		}

		$customer = get_user_by( 'ID', $customer_id );
		if ( ! $customer ) {
			if ( wp_doing_ajax() ) {
				wp_send_json_error( __( 'Customer not found.', 'b2b-sales-kit' ) );
			} else {
				wp_die( __( 'Customer not found.', 'b2b-sales-kit' ) );
			}
		}

		// Security: Don't allow switching to admin users
		if ( user_can( $customer, 'manage_options' ) ) {
			if ( wp_doing_ajax() ) {
				wp_send_json_error( __( 'Cannot switch to administrator accounts.', 'b2b-sales-kit' ) );
			} else {
				wp_die( __( 'Cannot switch to administrator accounts.', 'b2b-sales-kit' ) );
			}
		}

		// Store original user info for restoration
		$original_user_id = get_current_user_id();
		$original_user = get_userdata( $original_user_id );
		
		// Create secure one-time token instead of doing the switch here
		$switch_data = array(
			'admin_user_id'   => $original_user_id,
			'customer_id'     => $customer_id,
			'timestamp'       => time(),
			'nonce'           => wp_create_nonce( 'b2bsk_switch_' . $original_user_id . '_' . $customer_id ),
		);
		
		// Store in transient (expires in 5 minutes)
		$token = wp_generate_password( 32, false );
		set_transient( 'b2bsk_switch_token_' . $token, $switch_data, 5 * MINUTE_IN_SECONDS );
		
		// Create switch URL
		$switch_url = add_query_arg( array(
			'b2bsk_switch_user' => '1',
			'token' => $token,
		), home_url() );
		
		// Debug logging removed
		
		// Check if this is a real AJAX request or direct browser navigation
		$is_ajax = wp_doing_ajax() && ! empty( $_SERVER['HTTP_X_REQUESTED_WITH'] ) && strtolower( $_SERVER['HTTP_X_REQUESTED_WITH'] ) === 'xmlhttprequest';
		
		// Return URL for JavaScript redirect (prevents race condition)
		if ( $is_ajax ) {
			wp_send_json_success( array(
				'switch_url' => $switch_url,
				'message' => sprintf( __( 'Switching to %s...', 'b2b-sales-kit' ), $customer->display_name ),
			) );
		} else {
			// Direct browser access - redirect to switch URL
			wp_redirect( $switch_url );
			exit;
		}
	}

	/**
	 * Handle switching back to original user.
	 *
	 * @since 1.0.0
	 */
	public function handle_switch_back() {
		// Check if we have original user data
		if ( ! isset( $_COOKIE['b2bsk_original_user'] ) ) {
			wp_die( __( 'No original user session found.', 'b2b-sales-kit' ) );
		}

		$cookie_data = json_decode( base64_decode( $_COOKIE['b2bsk_original_user'] ), true );
		if ( ! $cookie_data || ! isset( $cookie_data['original_user_id'] ) ) {
			wp_die( __( 'Invalid session data.', 'b2b-sales-kit' ) );
		}

		$original_user_id = absint( $cookie_data['original_user_id'] );
		
		// Verify nonce
		if ( ! wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'b2bsk_switch_back' ) ) {
			wp_die( __( 'Invalid security token.', 'b2b-sales-kit' ) );
		}

		// Security: Verify the original user exists and has proper permissions
		$original_user = get_userdata( $original_user_id );
		if ( ! $original_user || ! user_can( $original_user, 'manage_woocommerce' ) ) {
			wp_die( __( 'Original user is not a valid administrator.', 'b2b-sales-kit' ) );
		}

		// Clear current user session
		wp_clear_auth_cookie();

		// Restore original user session
		wp_set_current_user( $original_user_id );
		wp_set_auth_cookie( $original_user_id, true );

		// Clean up the tracking cookie
		setcookie( 
			'b2bsk_original_user', 
			'', 
			array(
				'expires'  => time() - 3600,
				'path'     => SITECOOKIEPATH,
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);

		// Log the switch back
		do_action( 'b2bsk_user_switched', array(
			'admin_user_id'    => $original_user_id,
			'switched_user_id' => get_current_user_id(),
			'timestamp'        => time(),
			'event'            => 'switched_back',
		) );

		wp_redirect( admin_url() );
		exit;
	}

	/**
	 * Start customer impersonation.
	 *
	 * Integrates with the existing B2B Sales Kit impersonation system.
	 *
	 * @since 1.0.0
	 * @param int $customer_id The customer ID to impersonate.
	 * @return bool Whether impersonation was successful.
	 */
	private function start_customer_impersonation( $customer_id ) {
		// Check if B2B Sales Kit impersonation manager exists
		if ( function_exists( 'b2bsk' ) ) {
			$core = b2bsk()->get_core();
			if ( method_exists( $core, 'get_impersonation_manager' ) ) {
				$impersonation_manager = $core->get_impersonation_manager();
				if ( $impersonation_manager && method_exists( $impersonation_manager, 'start_user_impersonation' ) ) {
					return $impersonation_manager->start_user_impersonation( $customer_id );
				}
			}
		}

		// Fallback: Set session data directly
		if ( ! session_id() ) {
			session_start();
		}

		$_SESSION['b2bsk_impersonation'] = array(
			'user_id'    => $customer_id,
			'admin_id'   => get_current_user_id(),
			'started_at' => time(),
		);

		return true;
	}

	/**
	 * Get current impersonation status.
	 *
	 * Returns information about current impersonation if active.
	 *
	 * @since 1.0.0
	 * @return array|false Current impersonation data or false if not active.
	 */
	private function get_current_impersonation() {
		// First check if we have the secure cookie tracking original user
		if ( isset( $_COOKIE['b2bsk_original_user'] ) ) {
			$cookie_data = json_decode( base64_decode( $_COOKIE['b2bsk_original_user'] ), true );

			if ( $cookie_data && isset( $cookie_data['original_user_id'], $cookie_data['nonce'] ) ) {
				$original_user_id = absint( $cookie_data['original_user_id'] );
				$nonce            = $cookie_data['nonce'];

				// Verify the switch timestamp is within acceptable time window (1 hour) instead of using nonce
				$switched_at = isset( $cookie_data['switched_at'] ) ? absint( $cookie_data['switched_at'] ) : 0;
				$time_diff = time() - $switched_at;
				
				if ( $switched_at > 0 && $time_diff <= HOUR_IN_SECONDS ) {
					$original_user = get_userdata( $original_user_id );
					
					if ( $original_user ) {
						$impersonation_data = array(
							'original_user_id' => $original_user_id,
							'original_name'    => $original_user->display_name,
							'current_user_id'  => get_current_user_id(),
							'switched_at'      => isset( $cookie_data['switched_at'] ) ? $cookie_data['switched_at'] : time(),
						);
						return $impersonation_data;
					} else {
					}
				} else {
				}
			} else {
			}
		} else {
		}

		// Check B2B Sales Kit impersonation system
		if ( function_exists( 'b2bsk' ) ) {
			$core = b2bsk()->get_core();
			if ( method_exists( $core, 'get_impersonation_manager' ) ) {
				$impersonation_manager = $core->get_impersonation_manager();
				if ( $impersonation_manager && method_exists( $impersonation_manager, 'is_impersonating' ) ) {
					if ( $impersonation_manager->is_impersonating() ) {
						$user_id = $impersonation_manager->get_impersonated_user_id();
						$user = get_user_by( 'ID', $user_id );
						$impersonation_data = array(
							'user_id' => $user_id,
							'name'    => $user ? $user->display_name : __( 'Unknown User', 'b2b-sales-kit' ),
						);
						return $impersonation_data;
					} else {
					}
				} else {
				}
			} else {
			}
		} else {
		}

		// Fallback: Check session data (legacy support)
		if ( session_id() && isset( $_SESSION['b2bsk_impersonation'] ) ) {
			$impersonation = $_SESSION['b2bsk_impersonation'];
			$user = get_user_by( 'ID', $impersonation['user_id'] );
			$impersonation_data = array(
				'user_id' => $impersonation['user_id'],
				'name'    => $user ? $user->display_name : __( 'Unknown User', 'b2b-sales-kit' ),
			);
			return $impersonation_data;
		}

		return false;
	}

	/**
	 * Track customer switch for recent customers list.
	 *
	 * Stores customer switch in user meta for quick access.
	 *
	 * @since 1.0.0
	 * @param int $customer_id The customer ID that was switched to.
	 * @param int $admin_id    The admin ID who performed the switch.
	 */
	public function track_customer_switch( $customer_id, $admin_id = null ) {
		if ( ! $admin_id ) {
			$admin_id = get_current_user_id();
		}

		$recent_customers = get_user_meta( $admin_id, 'b2bsk_recent_customer_switches', true );
		if ( ! is_array( $recent_customers ) ) {
			$recent_customers = array();
		}

		// Remove existing entry for this customer
		$recent_customers = array_filter( $recent_customers, function( $item ) use ( $customer_id ) {
			return $item['id'] !== $customer_id;
		} );

		// Add to beginning of array
		array_unshift( $recent_customers, array(
			'id'        => $customer_id,
			'timestamp' => current_time( 'mysql' ),
		) );

		// Limit to max recent customers
		$max_recent = $this->get_setting( 'max_recent_customers', 5 );
		$recent_customers = array_slice( $recent_customers, 0, $max_recent );

		update_user_meta( $admin_id, 'b2bsk_recent_customer_switches', $recent_customers );
	}

	/**
	 * Force admin bar to show when impersonating.
	 *
	 * Ensures the admin bar is visible during impersonation so users can switch back.
	 *
	 * @since 1.0.0
	 * @param bool $show Whether to show the admin bar.
	 * @return bool Modified show value.
	 */
	public function force_admin_bar_when_impersonating( $show ) {
		// If we're impersonating, always show the admin bar
		if ( $this->get_current_impersonation() ) {
			return true;
		}
		
		return $show;
	}

	/**
	 * Add floating switch back button as fallback.
	 *
	 * Adds a visible floating button when admin bar might not be showing.
	 *
	 * @since 1.0.0
	 */
	public function add_floating_switch_back_button() {
		// Only show if we're impersonating
		if ( ! isset( $_COOKIE['b2bsk_original_user'] ) ) {
			return;
		}

		$cookie_data = json_decode( base64_decode( $_COOKIE['b2bsk_original_user'] ), true );
		if ( ! $cookie_data || ! isset( $cookie_data['original_user_id'] ) ) {
			return;
		}

		$original_user_id = absint( $cookie_data['original_user_id'] );
		$original_user = get_userdata( $original_user_id );
		
		if ( ! $original_user ) {
			return;
		}

		// Use failsafe URL that doesn't depend on admin-ajax.php
		$switch_back_url = $this->get_failsafe_switch_back_url();
		if ( ! $switch_back_url ) {
			return;
		}
		
		// Output the floating button
		?>
		<style>
			.b2bsk-floating-switch-back {
				position: fixed;
				bottom: 20px;
				right: 20px;
				background: #2271b1;
				color: white;
				padding: 12px 20px;
				border-radius: 5px;
				text-decoration: none;
				font-size: 14px;
				font-weight: 600;
				z-index: 999999;
				box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
				transition: background-color 0.3s ease;
				display: flex;
				align-items: center;
				gap: 8px;
			}
			.b2bsk-floating-switch-back:hover {
				background: #135e96;
				color: white;
				text-decoration: none;
			}
			.b2bsk-floating-switch-back .dashicons {
				font-size: 18px;
				width: 18px;
				height: 18px;
			}
			/* Mobile responsive */
			@media screen and (max-width: 600px) {
				.b2bsk-floating-switch-back {
					bottom: 10px;
					right: 10px;
					padding: 10px 16px;
					font-size: 13px;
				}
			}
		</style>
		<a href="<?php echo esc_url( $switch_back_url ); ?>" 
		   class="b2bsk-floating-switch-back" 
		   onclick="return confirm('<?php echo esc_js( __( 'Stop impersonating this customer and return to your admin account?', 'b2b-sales-kit' ) ); ?>');">
			<span class="dashicons dashicons-admin-users"></span>
			<?php echo esc_html( sprintf( __( 'Switch back to %s', 'b2b-sales-kit' ), $original_user->display_name ) ); ?>
		</a>
		<?php
	}


	/**
	 * Add switch back item to WooCommerce My Account menu.
	 *
	 * @since 1.0.0
	 * @param array $items Menu items.
	 * @return array Modified menu items.
	 */
	public function add_switch_back_account_menu_item( $items ) {
		// Only add if we're impersonating
		if ( isset( $_COOKIE['b2bsk_original_user'] ) ) {
			$cookie_data = json_decode( base64_decode( $_COOKIE['b2bsk_original_user'] ), true );
			if ( $cookie_data && isset( $cookie_data['original_user_id'] ) ) {
				$original_user = get_userdata( absint( $cookie_data['original_user_id'] ) );
				if ( $original_user ) {
					// Add at the beginning of the menu
					$new_items = array(
						'b2bsk-switch-back' => sprintf( 
							__( '⬅ Switch back to %s', 'b2b-sales-kit' ), 
							$original_user->display_name 
						),
					);
					$items = $new_items + $items;
				}
			}
		}
		
		return $items;
	}

	/**
	 * Set the URL for the switch back account menu item.
	 *
	 * @since 1.0.0
	 * @param string $url      The endpoint URL.
	 * @param string $endpoint The endpoint.
	 * @param string $value    The endpoint value.
	 * @param string $permalink The permalink.
	 * @return string Modified URL.
	 */
	public function switch_back_account_menu_url( $url, $endpoint, $value, $permalink ) {
		if ( 'b2bsk-switch-back' === $endpoint ) {
			$failsafe_url = $this->get_failsafe_switch_back_url();
			if ( $failsafe_url ) {
				$url = $failsafe_url;
			}
		}
		
		return $url;
	}

	/**
	 * Handle failsafe switch back via URL parameter.
	 *
	 * Provides a secure way to switch back that doesn't depend on admin bar.
	 * URL format: ?b2bsk_switch_back=1&token=SECURE_TOKEN
	 *
	 * @since 1.0.0
	 */
	public function handle_failsafe_switch_back() {
		// Only process if the parameter is present
		if ( ! isset( $_GET['b2bsk_switch_back'] ) || $_GET['b2bsk_switch_back'] !== '1' ) {
			return;
		}

		// Check if we're currently impersonating
		if ( ! isset( $_COOKIE['b2bsk_original_user'] ) ) {
			wp_die( 
				__( 'No active impersonation session found.', 'b2b-sales-kit' ),
				__( 'Switch Back Error', 'b2b-sales-kit' ),
				array( 'response' => 400 )
			);
		}

		// Verify the secure token
		$token = isset( $_GET['token'] ) ? sanitize_text_field( $_GET['token'] ) : '';
		if ( ! $this->verify_switch_back_token( $token ) ) {
			wp_die( 
				__( 'Invalid or expired security token.', 'b2b-sales-kit' ),
				__( 'Security Error', 'b2b-sales-kit' ),
				array( 'response' => 403 )
			);
		}

		// Parse cookie data
		$cookie_data = json_decode( base64_decode( $_COOKIE['b2bsk_original_user'] ), true );
		if ( ! $cookie_data || ! isset( $cookie_data['original_user_id'] ) ) {
			wp_die( 
				__( 'Invalid impersonation data.', 'b2b-sales-kit' ),
				__( 'Switch Back Error', 'b2b-sales-kit' ),
				array( 'response' => 400 )
			);
		}

		$original_user_id = absint( $cookie_data['original_user_id'] );
		$original_user = get_userdata( $original_user_id );

		if ( ! $original_user ) {
			wp_die( 
				__( 'Original admin user not found.', 'b2b-sales-kit' ),
				__( 'Switch Back Error', 'b2b-sales-kit' ),
				array( 'response' => 404 )
			);
		}

		// Perform the switch back
		wp_clear_auth_cookie();
		wp_set_current_user( $original_user_id );
		wp_set_auth_cookie( $original_user_id, true );

		// Clear the tracking cookie
		setcookie( 'b2bsk_original_user', '', array(
			'expires'  => time() - 3600,
			'path'     => SITECOOKIEPATH,
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		) );

		// Clear any cached data
		clean_user_cache( $original_user_id );

		// Redirect to admin dashboard
		wp_safe_redirect( admin_url() );
		exit;
	}

	/**
	 * Generate secure switch back token.
	 *
	 * Creates a time-limited token for secure failsafe switching.
	 *
	 * @since 1.0.0
	 * @return string Secure token.
	 */
	private function generate_switch_back_token() {
		$user_id = get_current_user_id();
		$timestamp = time();
		$data = $user_id . '|' . $timestamp;
		
		return hash_hmac( 'sha256', $data, wp_salt( 'nonce' ) . 'b2bsk_switch_back' );
	}

	/**
	 * Verify switch back token.
	 *
	 * Validates the secure token and checks expiration (1 hour).
	 *
	 * @since 1.0.0
	 * @param string $token Token to verify.
	 * @return bool True if valid.
	 */
	private function verify_switch_back_token( $token ) {
		if ( empty( $token ) ) {
			return false;
		}

		// Get original user from cookie
		if ( ! isset( $_COOKIE['b2bsk_original_user'] ) ) {
			return false;
		}

		$cookie_data = json_decode( base64_decode( $_COOKIE['b2bsk_original_user'] ), true );
		if ( ! $cookie_data || ! isset( $cookie_data['original_user_id'], $cookie_data['switched_at'] ) ) {
			return false;
		}

		$original_user_id = absint( $cookie_data['original_user_id'] );
		$switched_at = absint( $cookie_data['switched_at'] );

		// Check if token is expired (1 hour)
		if ( ( time() - $switched_at ) > HOUR_IN_SECONDS ) {
			return false;
		}

		// Generate expected token
		$data = $original_user_id . '|' . $switched_at;
		$expected_token = hash_hmac( 'sha256', $data, wp_salt( 'nonce' ) . 'b2bsk_switch_back' );

		return hash_equals( $expected_token, $token );
	}

	/**
	 * Get failsafe switch back URL.
	 *
	 * Generates a secure URL for switching back without admin bar.
	 *
	 * @since 1.0.0
	 * @return string|false Switch back URL or false if not impersonating.
	 */
	public function get_failsafe_switch_back_url() {
		if ( ! isset( $_COOKIE['b2bsk_original_user'] ) ) {
			return false;
		}

		$cookie_data = json_decode( base64_decode( $_COOKIE['b2bsk_original_user'] ), true );
		if ( ! $cookie_data || ! isset( $cookie_data['original_user_id'], $cookie_data['switched_at'] ) ) {
			return false;
		}

		$original_user_id = absint( $cookie_data['original_user_id'] );
		$switched_at = absint( $cookie_data['switched_at'] );

		// Generate secure token
		$data = $original_user_id . '|' . $switched_at;
		$token = hash_hmac( 'sha256', $data, wp_salt( 'nonce' ) . 'b2bsk_switch_back' );

		return add_query_arg( array(
			'b2bsk_switch_back' => '1',
			'token' => $token,
		), home_url() );
	}

	/**
	 * Handle user switch redirect (fixes race condition).
	 *
	 * Processes the secure token and performs the actual user switch.
	 *
	 * @since 1.0.0
	 */
	public function handle_user_switch_redirect() {
		// Prevent multiple executions
		static $processed = false;
		if ( $processed ) {
			return;
		}
		
		// Only process if the parameter is present
		if ( ! isset( $_GET['b2bsk_switch_user'] ) || $_GET['b2bsk_switch_user'] !== '1' ) {
			return;
		}
		
		$processed = true;

		$token = isset( $_GET['token'] ) ? sanitize_text_field( $_GET['token'] ) : '';
		if ( empty( $token ) ) {
			wp_die( 
				__( 'Missing security token.', 'b2b-sales-kit' ),
				__( 'Switch Error', 'b2b-sales-kit' ),
				array( 'response' => 400 )
			);
		}

		// Get switch data from transient
		$switch_data = get_transient( 'b2bsk_switch_token_' . $token );
		if ( ! $switch_data || ! is_array( $switch_data ) ) {
			wp_die( 
				__( 'Invalid or expired security token.', 'b2b-sales-kit' ),
				__( 'Switch Error', 'b2b-sales-kit' ),
				array( 'response' => 403 )
			);
		}

		// Delete the transient (one-time use)
		delete_transient( 'b2bsk_switch_token_' . $token );

		// Validate the data
		$admin_user_id = absint( $switch_data['admin_user_id'] ?? 0 );
		$customer_id = absint( $switch_data['customer_id'] ?? 0 );
		$timestamp = absint( $switch_data['timestamp'] ?? 0 );
		$nonce = $switch_data['nonce'] ?? '';

		if ( ! $admin_user_id || ! $customer_id || ! $timestamp || ! $nonce ) {
			wp_die( 
				__( 'Invalid switch data.', 'b2b-sales-kit' ),
				__( 'Switch Error', 'b2b-sales-kit' ),
				array( 'response' => 400 )
			);
		}

		// Verify the user is still the admin who initiated the switch
		if ( get_current_user_id() !== $admin_user_id ) {
			wp_die( 
				__( 'Permission denied. You must be the original admin who initiated the switch.', 'b2b-sales-kit' ),
				__( 'Switch Error', 'b2b-sales-kit' ),
				array( 'response' => 403 )
			);
		}

		// Verify nonce
		if ( ! wp_verify_nonce( $nonce, 'b2bsk_switch_' . $admin_user_id . '_' . $customer_id ) ) {
			wp_die( 
				__( 'Invalid security nonce.', 'b2b-sales-kit' ),
				__( 'Switch Error', 'b2b-sales-kit' ),
				array( 'response' => 403 )
			);
		}

		// Check token age (max 5 minutes)
		if ( ( time() - $timestamp ) > ( 5 * MINUTE_IN_SECONDS ) ) {
			wp_die( 
				__( 'Switch token has expired.', 'b2b-sales-kit' ),
				__( 'Switch Error', 'b2b-sales-kit' ),
				array( 'response' => 403 )
			);
		}

		// Final validation of customer
		$customer = get_user_by( 'ID', $customer_id );
		if ( ! $customer ) {
			wp_die( 
				__( 'Customer not found.', 'b2b-sales-kit' ),
				__( 'Switch Error', 'b2b-sales-kit' ),
				array( 'response' => 404 )
			);
		}

		// Security: Don't allow switching to admin users
		if ( user_can( $customer, 'manage_options' ) ) {
			wp_die( 
				__( 'Cannot switch to administrator accounts.', 'b2b-sales-kit' ),
				__( 'Security Error', 'b2b-sales-kit' ),
				array( 'response' => 403 )
			);
		}

		// NOW perform the actual switch (no race condition)
		wp_clear_auth_cookie();
		wp_set_current_user( $customer_id );
		wp_set_auth_cookie( $customer_id, true );

		// Set secure cookie to track original user AFTER auth switch
		$cookie_data = array(
			'original_user_id' => $admin_user_id,
			'switched_at' => time(),
			'nonce' => wp_create_nonce( 'b2bsk_switch_back_' . $admin_user_id ),
		);
		
		$cookie_result = setcookie( 
			'b2bsk_original_user', 
			base64_encode( json_encode( $cookie_data ) ), 
			time() + HOUR_IN_SECONDS,
			SITECOOKIEPATH,
			COOKIE_DOMAIN,
			is_ssl(),
			true
		);
		
		
		// Clear any user caches
		clean_user_cache( $customer_id );
		clean_user_cache( $admin_user_id );

		// Log the switch for auditing
		do_action( 'b2bsk_user_switched', array(
			'admin_user_id'    => $admin_user_id,
			'switched_user_id' => $customer_id,
			'timestamp'        => time(),
			'event'            => 'switched_to',
		) );

		// Track this switch for recent customers (using original admin ID)
		$this->track_customer_switch( $customer_id, $admin_user_id );

		// Redirect to my account page
		wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
		exit;
	}

	/**
	 * Debug logging method.
	 *
	 * @since 1.0.0
	 * @param string $message Debug message.
	 */
	// Removed custom debug_log helper

	/**
	 * Show impersonation notice in admin.
	 *
	 * Displays a prominent notice when impersonating with switch back options.
	 *
	 * @since 1.0.0
	 */
	public function show_impersonation_notice() {
		// Only show in admin area
		if ( ! is_admin() ) {
			return;
		}

		// Only show if impersonating
		if ( ! isset( $_COOKIE['b2bsk_original_user'] ) ) {
			return;
		}

		$cookie_data = json_decode( base64_decode( $_COOKIE['b2bsk_original_user'] ), true );
		if ( ! $cookie_data || ! isset( $cookie_data['original_user_id'] ) ) {
			return;
		}

		$original_user = get_userdata( absint( $cookie_data['original_user_id'] ) );
		if ( ! $original_user ) {
			return;
		}

		$current_user = wp_get_current_user();
		$failsafe_url = $this->get_failsafe_switch_back_url();
		?>
		<div class="notice notice-warning is-dismissible" style="border-left-color: #d63638;">
			<p>
				<strong>🔄 <?php esc_html_e( 'Admin Impersonation Active', 'b2b-sales-kit' ); ?></strong><br>
				<?php echo sprintf( 
					esc_html__( 'You are viewing the site as %1$s. Switch back to your admin account (%2$s):', 'b2b-sales-kit' ),
					'<strong>' . esc_html( $current_user->display_name ) . '</strong>',
					'<strong>' . esc_html( $original_user->display_name ) . '</strong>'
				); ?>
			</p>
			<p>
				<?php if ( $failsafe_url ) : ?>
					<a href="<?php echo esc_url( $failsafe_url ); ?>" class="button button-primary">
						<?php esc_html_e( 'Switch Back Now', 'b2b-sales-kit' ); ?>
					</a>
				<?php endif; ?>
				<button type="button" class="button" onclick="location.reload();">
					<?php esc_html_e( 'Refresh Page', 'b2b-sales-kit' ); ?>
				</button>
			</p>
		</div>
		<?php
	}

	/**
	 * Get tweak settings.
	 *
	 * @since 1.0.0
	 * @return array Array of settings field definitions.
	 */
	public function get_settings() {
		return array(
			'b2b_customers_only' => array(
				'type'        => 'checkbox',
				'label'       => __( 'B2B Customers Only', 'b2b-sales-kit' ),
				'description' => __( 'Only show B2B customers in search results.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'max_recent_customers' => array(
				'type'        => 'number',
				'label'       => __( 'Max Recent Customers', 'b2b-sales-kit' ),
				'description' => __( 'Maximum number of recent customers to remember.', 'b2b-sales-kit' ),
				'default'     => 5,
				'min'         => 1,
				'max'         => 20,
			),
			'redirect_after_switch' => array(
				'type'        => 'select',
				'label'       => __( 'Redirect After Switch', 'b2b-sales-kit' ),
				'description' => __( 'Where to redirect after switching customer context.', 'b2b-sales-kit' ),
				'default'     => 'shop',
				'options'     => array(
					'shop'    => __( 'Shop Page', 'b2b-sales-kit' ),
					'account' => __( 'My Account', 'b2b-sales-kit' ),
					'cart'    => __( 'Cart Page', 'b2b-sales-kit' ),
					'home'    => __( 'Home Page', 'b2b-sales-kit' ),
				),
			),
			'show_customer_info' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Show Customer Info', 'b2b-sales-kit' ),
				'description' => __( 'Display customer group and additional information in search results.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
		);
	}
}
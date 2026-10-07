<?php
/**
 * Gateway Manager
 *
 * Manages B2B Sales Kit payment gateways and custom order statuses.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Gateways
 */

namespace B2BSalesKit\Core;

/**
 * Gateway Manager class.
 */
class B2BSK_Gateway_Manager {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init();
	}

	/**
	 * Initialize the gateway manager.
	 */
	public function init() {
		// Register custom order status.
		add_action( 'init', array( $this, 'register_custom_order_status' ) );
		
		// Add custom order status to WooCommerce.
		add_filter( 'wc_order_statuses', array( $this, 'add_custom_order_status_to_list' ) );
		
		// Register payment gateways.
		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_payment_gateways' ) );
		
		// Load gateway classes. The manager is normally constructed during
		// plugins_loaded (priority 20), after an earlier-priority callback on
		// that hook could still fire, so load right away when plugins_loaded
		// has already started; otherwise wait for it.
		if ( did_action( 'plugins_loaded' ) ) {
			$this->load_gateway_classes();
		} else {
			add_action( 'plugins_loaded', array( $this, 'load_gateway_classes' ), 11 );
		}
		
		// Order status management.
		add_filter( 'woocommerce_valid_order_statuses_for_payment_complete', array( $this, 'add_valid_statuses_for_payment_complete' ) );
		add_filter( 'woocommerce_order_is_paid_statuses', array( $this, 'add_paid_statuses' ) );
		
		// Setup conditional integrations
		$this->setup_conditional_integrations();
	}

	/**
	 * Setup integrations that depend on other modules.
	 */
	private function setup_conditional_integrations() {
		// Enhanced gateway features with groups
		if ( $this->is_module_active( 'groups' ) ) {
			add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filter_gateways_by_group' ), 20 );
		}

		// Integration with visibility controls
		if ( $this->is_module_active( 'visibility' ) ) {
			add_filter( 'woocommerce_available_payment_gateways', array( $this, 'apply_visibility_restrictions' ), 25 );
		}
	}

	/**
	 * Check if a module is active.
	 *
	 * @param string $module_id Module ID to check.
	 * @return bool True if module is active.
	 */
	private function is_module_active( $module_id ) {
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
	 * Load gateway classes.
	 */
	public function load_gateway_classes() {
		// Only load if WooCommerce (and its gateway base class) is available.
		if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}

		// Load gateway files.
		require_once B2B_SALES_KIT_DIR . 'includes/gateways/class-b2bsk-invoice-gateway.php';
		require_once B2B_SALES_KIT_DIR . 'includes/gateways/class-b2bsk-purchase-order-gateway.php';
		require_once B2B_SALES_KIT_DIR . 'includes/gateways/class-b2bsk-company-approval-gateway.php';
	}

	/**
	 * Register payment gateways with WooCommerce.
	 *
	 * @param array $gateways Existing gateways.
	 * @return array Modified gateways.
	 */
	public function register_payment_gateways( $gateways ) {
		// Make sure the classes exist; WooCommerce silently drops unknown class names.
		$this->load_gateway_classes();

		$gateways[] = 'B2BSK_Invoice_Gateway';
		$gateways[] = 'B2BSK_Purchase_Order_Gateway';
		$gateways[] = 'B2BSK_Company_Approval_Gateway';
		
		return $gateways;
	}

	/**
	 * Register custom order status.
	 */
	public function register_custom_order_status() {
		register_post_status( 'wc-pending-company-approval', array(
			'label'                     => _x( 'Pending Company Approval', 'Order status', 'b2b-sales-kit' ),
			'public'                    => true,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => _n_noop( 'Pending Company Approval <span class="count">(%s)</span>', 'Pending Company Approval <span class="count">(%s)</span>', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * Add custom order status to WooCommerce order statuses list.
	 *
	 * @param array $order_statuses Existing order statuses.
	 * @return array Modified order statuses.
	 */
	public function add_custom_order_status_to_list( $order_statuses ) {
		$order_statuses['wc-pending-company-approval'] = _x( 'Pending Company Approval', 'Order status', 'b2b-sales-kit' );
		return $order_statuses;
	}

	/**
	 * Add valid statuses for payment complete.
	 *
	 * @param array $statuses Valid statuses.
	 * @return array Modified statuses.
	 */
	public function add_valid_statuses_for_payment_complete( $statuses ) {
		$statuses[] = 'pending-company-approval';
		return $statuses;
	}

	/**
	 * Add paid statuses.
	 *
	 * @param array $statuses Paid statuses.
	 * @return array Modified statuses.
	 */
	public function add_paid_statuses( $statuses ) {
		// Don't consider pending company approval as paid.
		return $statuses;
	}

	/**
	 * Get available B2B Sales Kit gateways.
	 *
	 * @return array Gateway class names.
	 */
	public function get_available_gateways() {
		return array(
			'B2BSK_Invoice_Gateway',
			'B2BSK_Purchase_Order_Gateway',
			'B2BSK_Company_Approval_Gateway',
		);
	}

	/**
	 * Check if a gateway is B2B Sales Kit gateway.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return bool
	 */
	public function is_b2bsk_gateway( $gateway_id ) {
		$b2bsk_gateways = array(
			'b2bsk_invoice_gateway',
			'b2bsk_po_gateway',
			'b2bsk_company_approval_gateway',
		);
		
		return in_array( $gateway_id, $b2bsk_gateways, true );
	}

	/**
	 * Get gateway by ID.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return WC_Payment_Gateway|null
	 */
	public function get_gateway( $gateway_id ) {
		$gateways = WC()->payment_gateways->payment_gateways();
		
		return isset( $gateways[ $gateway_id ] ) ? $gateways[ $gateway_id ] : null;
	}

	/**
	 * Filter available gateways by user group (when groups module is active).
	 *
	 * @param array $available_gateways Available payment gateways.
	 * @return array Filtered gateways.
	 */
	public function filter_gateways_by_group( $available_gateways ) {
		// Only apply filtering for B2B users
		$user_id = get_current_user_id();
		if ( ! $user_id || ! function_exists('b2bsk') ) {
			return $available_gateways;
		}

		$helper = b2bsk()->get_core()->get_helper();
		if ( ! $helper || ! $helper->is_b2b_user( $user_id ) ) {
			return $available_gateways;
		}

		// Get user's group
		$user_group = $helper->get_user_group( $user_id );
		if ( ! $user_group ) {
			return $available_gateways;
		}

		// Get allowed payment methods for this group
		$allowed_methods = get_post_meta( $user_group, '_b2bsk_allowed_payment_methods', true );
		if ( ! is_array( $allowed_methods ) || empty( $allowed_methods ) ) {
			// No restrictions set, allow all
			return $available_gateways;
		}

		// Filter gateways based on group settings
		$filtered_gateways = array();
		foreach ( $available_gateways as $gateway_id => $gateway ) {
			if ( in_array( $gateway_id, $allowed_methods, true ) ) {
				$filtered_gateways[ $gateway_id ] = $gateway;
			}
		}

		return $filtered_gateways;
	}

	/**
	 * Apply visibility restrictions (when visibility module is active).
	 *
	 * @param array $available_gateways Available payment gateways.
	 * @return array Filtered gateways.
	 */
	public function apply_visibility_restrictions( $available_gateways ) {
		// Check if visibility module has specific gateway restrictions
		if ( ! function_exists('b2bsk') ) {
			return $available_gateways;
		}

		$visibility_module = b2bsk()->get_core()->get_module( 'visibility' );
		if ( ! $visibility_module ) {
			return $available_gateways;
		}

		// Apply any additional visibility rules
		// This allows the visibility module to further restrict gateways
		$filtered_gateways = apply_filters( 'b2bsk_visibility_filter_payment_gateways', $available_gateways );

		return $filtered_gateways;
	}

	/**
	 * Get available gateways for a specific user/group (module-aware).
	 *
	 * @param int $user_id User ID (optional, defaults to current user).
	 * @return array Available gateway IDs.
	 */
	public function get_available_gateways_for_user( $user_id = null ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		$all_gateways = $this->get_available_gateways();
		$available = array();

		// Basic B2B check
		if ( function_exists('b2bsk') && b2bsk()->get_core()->get_helper() ) {
			$is_b2b = b2bsk()->get_core()->get_helper()->is_b2b_user( $user_id );
			
			if ( ! $is_b2b ) {
				// Non-B2B users don't get B2B Sales Kit gateways
				return array();
			}
		}

		foreach ( $all_gateways as $gateway_class ) {
			$gateway_id = $this->get_gateway_id_from_class( $gateway_class );
			
			// Check if gateway is available for this user
			if ( $this->is_gateway_available_for_user( $gateway_id, $user_id ) ) {
				$available[] = $gateway_id;
			}
		}

		return $available;
	}

	/**
	 * Check if a specific gateway is available for a user.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @param int    $user_id User ID.
	 * @return bool True if gateway is available.
	 */
	private function is_gateway_available_for_user( $gateway_id, $user_id ) {
		// B2B requirement check
		if ( function_exists('b2bsk') && b2bsk()->get_core()->get_helper() ) {
			if ( ! b2bsk()->get_core()->get_helper()->is_b2b_user( $user_id ) ) {
				return false;
			}

			// Group-based restrictions (if groups module is active)
			if ( $this->is_module_active( 'groups' ) ) {
				$user_group = b2bsk()->get_core()->get_helper()->get_user_group( $user_id );
				if ( $user_group ) {
					$allowed_methods = get_post_meta( $user_group, '_b2bsk_allowed_payment_methods', true );
					if ( is_array( $allowed_methods ) && ! empty( $allowed_methods ) ) {
						return in_array( $gateway_id, $allowed_methods, true );
					}
				}
			}
		}

		return true; // Default: allow if no specific restrictions
	}

	/**
	 * Get gateway ID from class name.
	 *
	 * @param string $gateway_class Gateway class name.
	 * @return string Gateway ID.
	 */
	private function get_gateway_id_from_class( $gateway_class ) {
		switch ( $gateway_class ) {
			case 'B2BSK_Invoice_Gateway':
				return 'b2bsk_invoice_gateway';
			case 'B2BSK_Purchase_Order_Gateway':
				return 'b2bsk_po_gateway';
			case 'B2BSK_Company_Approval_Gateway':
				return 'b2bsk_company_approval_gateway';
			default:
				return strtolower( str_replace( array( 'B2BSK_', '_Gateway' ), '', $gateway_class ) );
		}
	}
}
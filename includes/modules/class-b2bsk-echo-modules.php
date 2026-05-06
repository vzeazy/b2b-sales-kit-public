<?php
/**
 * Team Echo Module Loader
 *
 * Loads and initializes all Team Echo modules for Communication & Offers functionality.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules
 */

namespace B2BSalesKit\Modules;

/**
 * Team Echo modules loader class.
 */
class B2BSK_Echo_Modules {

	/**
	 * Module instances.
	 *
	 * @var array
	 */
	private $modules = array();

	/**
	 * Initialize Team Echo modules.
	 */
	public function init() {
		$this->load_modules();
		$this->init_modules();
		$this->init_hooks();
	}

	/**
	 * Load module classes.
	 */
	private function load_modules() {
		// Email Notifications
// ARCHIVED: 		require_once plugin_dir_path( __FILE__ ) . 'emails/class-b2bsk-module-emails.php';
	}

	/**
	 * Initialize module instances.
	 */
	private function init_modules() {
		// Email notifications module
// ARCHIVED: 		$this->modules['emails'] = new \B2BSalesKit\Modules\Emails\B2BSK_Module_Emails();
// ARCHIVED: 		$this->modules['emails']->init();
	}

	/**
	 * Initialize common hooks.
	 */
	private function init_hooks() {
		// Integration hooks with other teams
		add_action( 'b2bsk_modules_loaded', array( $this, 'setup_integrations' ) );

		// Cart item customization for offers (only if offers module is active)
		if ( $this->is_module_active( 'offers' ) ) {
			add_action( 'woocommerce_before_calculate_totals', array( $this, 'modify_cart_item_prices' ) );
		}

		// Flush rewrite rules when needed
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ) );
	}

	/**
	 * Setup integrations with other teams.
	 */
	public function setup_integrations() {
		// Integration with Team Bravo (Groups)
		if ( class_exists( 'B2BSalesKit\\Modules\\Groups\\B2BSK_Groups_Module' ) ) {
			add_action( 'b2bsk_user_assigned_to_group', array( $this, 'clear_user_caches' ) );
		}

		// Integration with Team Alpha (Core Helper)
		add_filter( 'b2bsk_helper_functions', array( $this, 'register_helper_functions' ) );
	}


	/**
	 * Register helper functions with core.
	 *
	 * @param array $functions Existing helper functions.
	 * @return array Modified helper functions.
	 */
	public function register_helper_functions( $functions ) {
		// Only register offer functions if offers module is active
		if ( $this->is_module_active( 'offers' ) ) {
			$functions['can_user_access_offer'] = array( $this, 'can_user_access_offer' );
		}
		
		$functions['send_email_notification'] = array( $this, 'send_email_notification' );

		return $functions;
	}

	/**
	 * Check if user can access offer (helper function).
	 *
	 * @param int $offer_id Offer ID.
	 * @param int $user_id  User ID.
	 * @return bool Whether user can access offer.
	 */
	public function can_user_access_offer( $offer_id, $user_id ) {
		// Check if offers module is active and available
		if ( ! $this->is_module_active( 'offers' ) ) {
			return false;
		}

		// Try to get offers module from module manager
		if ( function_exists('b2bsk') && b2bsk()->get_core() && b2bsk()->get_core()->get_module_manager() ) {
			$offers_module = b2bsk()->get_core()->get_module_manager()->get_module( 'offers' );
			if ( $offers_module && method_exists( $offers_module, 'can_user_access_offer' ) ) {
				return $offers_module->can_user_access_offer( $offer_id, $user_id );
			}
		}

		return false;
	}


	/**
	 * Send email notification (helper function).
	 *
	 * @param string $type Email type.
	 * @param array  $args Email arguments.
	 * @return bool Whether email was sent.
	 */
	public function send_email_notification( $type, $args ) {
		// Trigger appropriate action for email system
		switch ( $type ) {
			case 'new_quote_request':
				do_action( 'b2bsk_new_quote_request_admin', $args['quote_id'] ?? 0 );
				do_action( 'b2bsk_quote_request_received_customer', $args['quote_id'] ?? 0 );
				break;

			case 'new_offer':
				do_action( 'b2bsk_new_offer', $args['offer_id'] ?? 0, $args['user_ids'] ?? array() );
				break;

			default:
				return false;
		}

		return true;
	}


	/**
	 * Modify cart item prices for offers.
	 *
	 * @param WC_Cart $cart Cart object.
	 */
	public function modify_cart_item_prices( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( isset( $cart_item['b2bsk_offer_price'] ) ) {
				$cart_item['data']->set_price( $cart_item['b2bsk_offer_price'] );
			}
		}
	}

	/**
	 * Clear user-related caches.
	 *
	 * @param int $user_id User ID.
	 */
	public function clear_user_caches( $user_id ) {
		// Clear offers cache (only if offers module is active)
		if ( $this->is_module_active( 'offers' ) ) {
			delete_transient( 'b2b_sales_kit_user_offers_' . $user_id );
		}
	}

	/**
	 * Get user group (fallback if core helper not available).
	 *
	 * @param int $user_id User ID.
	 * @return int|false Group ID or false.
	 */
	private function get_user_group( $user_id ) {
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			return b2bsk()->get_core()->get_helper()->get_user_group( $user_id );
		}
		
		// Fallback
		return get_user_meta( $user_id, '_b2bsk_customergroup', true );
	}

	/**
	 * Maybe flush rewrite rules for new endpoints.
	 */
	public function maybe_flush_rewrite_rules() {
		$version = get_option( 'b2b_sales_kit_echo_endpoints_version' );
		
		if ( $version !== '1.0.0' ) {
			flush_rewrite_rules();
			update_option( 'b2b_sales_kit_echo_endpoints_version', '1.0.0' );
		}
	}

	/**
	 * Get module instance.
	 *
	 * @param string $module_name Module name.
	 * @return object|null Module instance or null.
	 */
	public function get_module( $module_name ) {
		return $this->modules[ $module_name ] ?? null;
	}

	/**
	 * Get all module instances.
	 *
	 * @return array Module instances.
	 */
	public function get_modules() {
		return $this->modules;
	}

	/**
	 * Check if a module is active.
	 *
	 * @param string $module_id Module ID.
	 * @return bool Whether the module is active.
	 */
	private function is_module_active( $module_id ) {
		if ( function_exists('b2bsk') && 
			 method_exists( b2bsk(), 'get_core' ) && 
			 method_exists( b2bsk()->get_core(), 'get_module_manager' ) ) {
			return b2bsk()->get_core()->get_module_manager()->is_module_active( $module_id );
		}
		
		// Fallback: assume active
		return true;
	}
}
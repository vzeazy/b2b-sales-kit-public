<?php
/**
 * Settings API for the plugin.
 *
 * Handles plugin settings registration and rendering.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Admin
 */

namespace B2BSalesKit\Admin;

/**
 * Settings class.
 */
class B2BSK_Settings {

	/**
	 * Settings sections.
	 *
	 * @var array
	 */
	private $sections = array();

	/**
	 * Settings fields.
	 *
	 * @var array
	 */
	private $fields = array();

	/**
	 * Flag to prevent multiple hook registrations.
	 *
	 * @var bool
	 */
	private static $hooks_registered = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Only register hooks once to prevent infinite loops
		if ( ! self::$hooks_registered ) {
			add_action( 'admin_init', array( $this, 'register_plugin_settings' ) );
			add_action( 'admin_init', array( $this, 'handle_module_settings_request' ) );
			add_action( 'update_option_b2b_sales_kit_quickorder_settings', array( $this, 'sync_quickorder_settings' ), 10, 2 );
			self::$hooks_registered = true;
		}
		$this->init_default_settings();
	}

	/**
	 * Handle module settings form submissions before page output begins.
	 *
	 * The modules UI changes which modules are loaded and which admin menu items
	 * are registered. Processing the form during page rendering leaves the current
	 * request with stale bootstrap state, so we save early and redirect.
	 *
	 * @since 1.0.0
	 */
	public function handle_module_settings_request() {
		if ( ! is_admin() ) {
			return;
		}

		if ( ! isset( $_GET['page'] ) || 'b2b-sales-kit-settings' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}

		if ( ! isset( $_GET['tab'] ) || 'modules' !== sanitize_key( wp_unslash( $_GET['tab'] ) ) ) {
			return;
		}

		if ( ! isset( $_POST['b2bsk_save_modules'], $_POST['modules_nonce'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['modules_nonce'] ) ), 'b2bsk_modules' ) ) {
			$this->add_admin_notice( 'error', __( 'Security check failed while saving module settings.', 'b2b-sales-kit' ) );
			$this->redirect_to_modules_settings_page();
		}

		$core = b2bsk()->get_core();
		if ( ! $core || ! $core->get_module_manager() ) {
			$this->add_admin_notice( 'error', __( 'Module manager not available.', 'b2b-sales-kit' ) );
			$this->redirect_to_modules_settings_page();
		}

		$module_manager = $core->get_module_manager();
		$modules        = $module_manager->get_registered_modules();

		$this->handle_module_settings_save( $modules, $module_manager );
		$this->redirect_to_modules_settings_page();
	}

	/**
	 * Check if a module is active for settings registration.
	 *
	 * @param string $module_id Module ID to check.
	 * @return bool True if module is active, false otherwise.
	 */
	private function is_module_active_for_settings( $module_id ) {
		// Check if we're too early in the loading process
		if ( ! did_action( 'b2bsk_modules_initialized' ) ) {
			// Fall back to checking the saved active modules option directly
			$active_modules = get_option( 'b2b_sales_kit_active_modules', array() );
			return isset( $active_modules[ $module_id ] ) && $active_modules[ $module_id ] === 'yes';
		}
		
		// Graceful fallback if module system isn't ready
		if ( ! function_exists( 'b2bsk' ) ) {
			return false;
		}

		$core = b2bsk()->get_core();
		if ( ! $core ) {
			return false;
		}

		$helper = $core->get_helper();
		if ( ! $helper || ! method_exists( $helper, 'is_module_active' ) ) {
			return false;
		}

		return $helper::is_module_active( $module_id );
	}

	/**
	 * Get available settings tabs based on active modules.
	 *
	 * @return array Array of tab_id => label pairs for active modules.
	 */
	private function get_available_tabs() {
		$tabs = array(
			'general'      => __( 'General', 'b2b-sales-kit' ),
			'registration' => __( 'Registration', 'b2b-sales-kit' ),
			'visibility'   => __( 'Visibility', 'b2b-sales-kit' ),
			'emails'       => __( 'Emails', 'b2b-sales-kit' ),
			'modules'      => __( 'Modules', 'b2b-sales-kit' ),
		);

		// Add module-specific tabs only if modules are active
		if ( $this->is_module_active_for_settings( 'tweaks' ) ) {
			$tabs['tweaks'] = __( 'Tweaks', 'b2b-sales-kit' );
		}

		if ( $this->is_module_active_for_settings( 'purchaselists' ) ) {
			$tabs['purchase_lists'] = __( 'Purchase Lists', 'b2b-sales-kit' );
		}

		if ( $this->is_module_active_for_settings( 'quickorder' ) ) {
			$tabs['quickorder'] = __( 'Quick Order', 'b2b-sales-kit' );
		}

		if ( $this->is_module_active_for_settings( 'quotes' ) ) {
			$tabs['quotes'] = __( 'Quotes', 'b2b-sales-kit' );
		}

		$tabs['integrations']      = __( 'Integrations', 'b2b-sales-kit' );
		$tabs['cache_accelerator'] = __( 'Cache Accelerator', 'b2b-sales-kit' );
		$tabs['license']           = __( 'License', 'b2b-sales-kit' );

		return $tabs;
	}

	/**
	 * Initialize default settings.
	 */
	private function init_default_settings() {
		// General settings tab.
		$this->add_section( 'general', 'general', __( 'General Settings', 'b2b-sales-kit' ) );
		
		$this->add_field( 'general', 'general', 'enable_b2b_mode', __( 'Enable B2B Mode', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Enable B2B functionality for your store.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'general', 'general', 'require_approval', __( 'Require Manual Approval', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Require manual approval for new B2B registrations, even when the registration role is set to automatic approval. Pending accounts get their customer group once approved.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		$this->add_field( 'general', 'general', 'enable_subaccounts', __( 'Enable Subaccounts', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Allow main accounts to create subaccounts.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		// Registration settings tab.
		$this->add_section( 'registration', 'registration', __( 'Registration Settings', 'b2b-sales-kit' ) );

		$this->add_field( 'registration', 'registration', 'registration_mode', __( 'Registration Mode', 'b2b-sales-kit' ), 'select', array(
			'description' => __( 'How should new B2B registrations be handled? Auto Approve follows each registration role\'s own approval setting. Manual Approval holds every B2B registration for approval. Disabled closes B2B registration forms (retail roles and child-account enrollment links still work).', 'b2b-sales-kit' ),
			'options'     => array(
				'auto_approve' => __( 'Auto Approve', 'b2b-sales-kit' ),
				'manual'       => __( 'Manual Approval', 'b2b-sales-kit' ),
				'disabled'     => __( 'Disabled', 'b2b-sales-kit' ),
			),
			'default'     => 'auto_approve',
		) );

		$this->add_field( 'registration', 'registration', 'email_notification', __( 'Email Notifications', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Send email notifications to users when their account status changes.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'registration', 'registration', 'enable_woocommerce_integration', __( 'WooCommerce Integration', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Add registration roles to the default WooCommerce registration form.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		$this->add_field( 'registration', 'registration', 'enable_b2c_default_integration', __( 'B2C Default Integration', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Apply B2C field mappings to default WooCommerce registration when no role is selected.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'registration', 'registration', 'registration_roles_dropdown', __( 'Enable Registration Roles', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Enable the registration roles system (required for both WooCommerce integration and dedicated pages).', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'registration', 'registration', 'registration_roles_interface', __( 'Interface Style', 'b2b-sales-kit' ), 'select', array(
			'description' => __( 'Choose how registration roles are displayed to users.', 'b2b-sales-kit' ),
			'options'     => array(
				'cards'    => __( 'Visual Cards', 'b2b-sales-kit' ),
				'dropdown' => __( 'Dropdown List', 'b2b-sales-kit' ),
			),
			'default'     => 'cards',
		) );

		$this->add_section( 'registration', 'enrollment', __( 'Parent Account Enrollment', 'b2b-sales-kit' ) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_enabled', __( 'Enable Child Enrollment', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Allow eligible parent B2B accounts to create child-store registration links.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_reusable_codes_enabled', __( 'Allow Reusable Codes', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Allow parents to create capped reusable enrollment codes. Single-use links remain the recommended default.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_default_expiry', __( 'Default Enrollment Expiry (Days)', 'b2b-sales-kit' ), 'number', array(
			'description' => __( 'Default lifetime for enrollment links.', 'b2b-sales-kit' ),
			'default'     => 7,
			'min'         => 1,
			'max'         => 365,
		) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_max_expiry', __( 'Maximum Enrollment Expiry (Days)', 'b2b-sales-kit' ), 'number', array(
			'description' => __( 'Site-wide maximum lifetime a parent can request.', 'b2b-sales-kit' ),
			'default'     => 30,
			'min'         => 1,
			'max'         => 365,
		) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_default_max_redemptions', __( 'Default Reusable-Code Redemptions', 'b2b-sales-kit' ), 'number', array(
			'description' => __( 'Default cap for reusable codes.', 'b2b-sales-kit' ),
			'default'     => 10,
			'min'         => 1,
			'max'         => 10000,
		) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_max_active_children_per_parent', __( 'Maximum Active Child Accounts', 'b2b-sales-kit' ), 'number', array(
			'description' => __( 'Maximum active child accounts any parent may create.', 'b2b-sales-kit' ),
			'default'     => 100,
			'min'         => 1,
			'max'         => 10000,
		) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_max_pending_children_per_parent', __( 'Maximum Pending Child Accounts', 'b2b-sales-kit' ), 'number', array(
			'description' => __( 'Maximum pending child accounts per parent.', 'b2b-sales-kit' ),
			'default'     => 25,
			'min'         => 1,
			'max'         => 10000,
		) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_max_active_invites_per_parent', __( 'Maximum Active Enrollment Links', 'b2b-sales-kit' ), 'number', array(
			'description' => __( 'Maximum active, unexpired invite links/codes per parent.', 'b2b-sales-kit' ),
			'default'     => 20,
			'min'         => 1,
			'max'         => 1000,
		) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_require_parent_approval', __( 'Require Parent Approval', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Keep new child accounts pending until the parent approves them.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_allow_auto_approval', __( 'Allow Parent Auto-Approval', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Allow parent accounts to opt out of approval. Keep disabled unless your onboarding process is trusted.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_rate_limit', __( 'Enrollment Attempts per Hour', 'b2b-sales-kit' ), 'number', array(
			'description' => __( 'Maximum token or registration attempts per client IP per hour.', 'b2b-sales-kit' ),
			'default'     => 30,
			'min'         => 5,
			'max'         => 1000,
		) );
		$this->add_field( 'registration', 'enrollment', 'enrollment_registration_page_url', __( 'Child Registration Page URL', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Page containing the [b2bsk_child_registration] shortcode. Leave empty to use /child-registration/.', 'b2b-sales-kit' ),
			'default'     => '',
		) );

		// Visibility settings tab.
		$this->add_section( 'visibility', 'visibility', __( 'Visibility Settings', 'b2b-sales-kit' ) );

		$this->add_field( 'visibility', 'visibility', 'hide_prices_guests', __( 'Hide Prices for Guests', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Hide product prices for non-logged-in users.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		$this->add_field( 'visibility', 'visibility', 'replace_prices_text', __( 'Price Replacement Text', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Text to show instead of prices when hidden.', 'b2b-sales-kit' ),
			'default'     => __( 'Login to see prices', 'b2b-sales-kit' ),
		) );

		$this->add_field( 'visibility', 'visibility', 'enable_guest_restrictions', __( 'Enable Guest Restrictions', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Restrict product visibility for guest (non-logged-in) users based on category restrictions.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		$this->add_field( 'visibility', 'visibility', 'guest_restricted_categories', __( 'Guest Restricted Categories', 'b2b-sales-kit' ), 'multiselect', array(
			'description' => __( 'Select product categories that should be hidden from guest users when Guest Restrictions are enabled.', 'b2b-sales-kit' ),
			'options'     => $this->get_product_categories_options(),
			'default'     => array(),
		) );

		// Email settings tab - WordPress native settings
		$this->add_section( 'emails', 'general', __( 'General Email Settings', 'b2b-sales-kit' ) );

		$this->add_field( 'emails', 'general', 'enable_email_notifications', __( 'Enable Email Notifications', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Master switch for all B2B email notifications. Individual emails can be configured in the table below and fine-tuned in WooCommerce > Settings > Emails.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'emails', 'general', 'admin_notification_email', __( 'Admin Notification Email', 'b2b-sales-kit' ), 'email', array(
			'description' => __( 'Email address to receive admin notifications. Leave empty to use WordPress admin email.', 'b2b-sales-kit' ),
			'default'     => '',
		) );

		$this->add_field( 'emails', 'general', 'email_from_name', __( 'Email From Name', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Name to use in the "From" field of B2B emails. Leave empty to use site name.', 'b2b-sales-kit' ),
			'default'     => '',
		) );

		$this->add_field( 'emails', 'general', 'email_from_address', __( 'Email From Address', 'b2b-sales-kit' ), 'email', array(
			'description' => __( 'Email address to use in the "From" field of B2B emails. Leave empty to use WordPress admin email.', 'b2b-sales-kit' ),
			'default'     => '',
		) );

		// Modules settings tab.
		$this->add_section( 'modules', 'modules', __( 'Module Management', 'b2b-sales-kit' ) );

		// Quotes settings tab - organized into logical sections (conditional on module activation).
		if ( $this->is_module_active_for_settings( 'quotes' ) ) {
			$this->add_section( 'quotes', 'general', __( 'General Settings', 'b2b-sales-kit' ) );
			$this->add_section( 'quotes', 'integration', __( 'Integration Options', 'b2b-sales-kit' ) );
			$this->add_section( 'quotes', 'text_customization', __( 'Text Customization', 'b2b-sales-kit' ) );
			$this->add_section( 'quotes', 'cart_options', __( 'Cart Quote Options', 'b2b-sales-kit' ) );
			$this->add_section( 'quotes', 'smart_page', __( 'Smart Quote Page', 'b2b-sales-kit' ) );

			// General Settings section
			$this->add_field( 'quotes', 'general', 'quotes_admin_notification_email', __( 'Admin Notification Email', 'b2b-sales-kit' ), 'email', array(
				'description' => __( 'Email address to receive new quote notifications. Leave empty to use WordPress admin email.', 'b2b-sales-kit' ),
				'default'     => '',
			) );

			$this->add_field( 'quotes', 'general', 'enable_guest_quotes', __( 'Allow Guest Quotes', 'b2b-sales-kit' ), 'checkbox', array(
				'description' => __( 'Allow non-logged-in users to submit quote requests.', 'b2b-sales-kit' ),
				'default'     => 'no',
			) );

			$this->add_field( 'quotes', 'general', 'clear_cart_after_quote', __( 'Clear Cart After Quote', 'b2b-sales-kit' ), 'checkbox', array(
				'description' => __( 'Empty the cart automatically when a quote is successfully submitted.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			) );

			$this->add_field( 'quotes', 'general', 'require_message_field', __( 'Require Message Field', 'b2b-sales-kit' ), 'checkbox', array(
				'description' => __( 'Make the message/description field mandatory in quote forms.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			) );

			$this->add_field( 'quotes', 'general', 'hide_prices_for_quote_products', __( 'Hide Prices for Quote Products', 'b2b-sales-kit' ), 'checkbox', array(
				'description' => __( 'Show "To be quoted" instead of prices in cart when Quote-Only Checkout Mode is enabled for applicable products.', 'b2b-sales-kit' ),
				'default'     => 'no',
			) );

			// Integration Options section
			$this->add_field( 'quotes', 'integration', 'quote_integration_modes', __( 'Quote Integration Methods', 'b2b-sales-kit' ), 'multiselect', array(
				'description' => __( 'Select which quote integration methods to enable. Multiple options can be selected.', 'b2b-sales-kit' ),
				'options'     => array(
					'product_buttons'    => __( 'Product Page Quote Buttons - Adds "Request Quote" button for single product quotes', 'b2b-sales-kit' ),
					'cart_option'        => __( 'Cart Quote Option - Shows secondary "Request Quote for Cart" button without forcing quote flow', 'b2b-sales-kit' ),
					'quote_only_checkout' => __( 'Quote-Only Checkout Mode - Replaces "Add to Cart" with "Add to Quote" and forces quote flow', 'b2b-sales-kit' ),
				),
				'default'     => array( 'product_buttons' ),
			) );

			// Text Customization section
			$this->add_field( 'quotes', 'text_customization', 'quote_button_text', __( 'Product Quote Button Text', 'b2b-sales-kit' ), 'text', array(
				'description' => __( 'Text displayed on "Request Quote" buttons for single product quotes.', 'b2b-sales-kit' ),
				'default'     => __( 'Request Quote', 'b2b-sales-kit' ),
			) );

			$this->add_field( 'quotes', 'text_customization', 'quote_cart_button_text', __( 'Cart Quote Button Text', 'b2b-sales-kit' ), 'text', array(
				'description' => __( 'Text displayed on cart buttons when Quote-Only Checkout Mode replaces "Add to Cart".', 'b2b-sales-kit' ),
				'default'     => __( 'Add to Quote', 'b2b-sales-kit' ),
			) );

			$this->add_field( 'quotes', 'text_customization', 'quote_success_message', __( 'Quote Success Message', 'b2b-sales-kit' ), 'textarea', array(
				'description' => __( 'Message displayed to customers after successful quote submission.', 'b2b-sales-kit' ),
				'default'     => __( 'Your quote request has been submitted successfully. We will get back to you soon!', 'b2b-sales-kit' ),
				'rows'        => 3,
			) );

			// Cart Quote Options section
			$this->add_field( 'quotes', 'cart_options', 'cart_quote_title', __( 'Cart Quote Box Title', 'b2b-sales-kit' ), 'text', array(
				'description' => __( 'Title displayed in the cart quote option box.', 'b2b-sales-kit' ),
				'default'     => __( 'Need a Custom Quote?', 'b2b-sales-kit' ),
			) );

			$this->add_field( 'quotes', 'cart_options', 'cart_quote_description', __( 'Cart Quote Box Description', 'b2b-sales-kit' ), 'textarea', array(
				'description' => __( 'Description text displayed in the cart quote option box.', 'b2b-sales-kit' ),
				'default'     => __( 'Get a personalized quote for your cart items instead of purchasing directly.', 'b2b-sales-kit' ),
				'rows'        => 3,
			) );

			$this->add_field( 'quotes', 'cart_options', 'cart_quote_button_text', __( 'Cart Quote Button Text', 'b2b-sales-kit' ), 'text', array(
				'description' => __( 'Text displayed on the cart quote request button.', 'b2b-sales-kit' ),
				'default'     => __( 'Request Quote for Cart', 'b2b-sales-kit' ),
			) );

			// Smart Quote Page section
			$this->add_field( 'quotes', 'smart_page', 'enable_smart_page', __( 'Enable Smart Quote Page', 'b2b-sales-kit' ), 'checkbox', array(
				'description' => __( 'When enabled, quote requests redirect to a dedicated full-page quote form. When disabled, quote forms appear as modal/popup overlays on the current page for a more seamless experience.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			) );

			$this->add_field( 'quotes', 'smart_page', 'smart_quote_page_slug', __( 'Quote Page URL Slug', 'b2b-sales-kit' ), 'text', array(
				'description' => __( 'URL slug for the quote request page (without slashes).', 'b2b-sales-kit' ),
				'default'     => 'request-quote',
				'placeholder' => 'request-quote',
			) );

			$this->add_field( 'quotes', 'smart_page', 'redirect_quote_only_carts', __( 'Redirect Quote-Only Carts', 'b2b-sales-kit' ), 'checkbox', array(
				'description' => __( 'Automatically redirect carts containing only quote products to the smart quote page. Requires Quote-Only Checkout Mode and Smart Quote Page to be enabled.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			) );
		} // End quotes module conditional settings

		// Purchase Lists settings tab.
		$this->add_section( 'purchase_lists', 'general', __( 'General Settings', 'b2b-sales-kit' ) );
		$this->add_section( 'purchase_lists', 'button', __( 'Save Button Settings', 'b2b-sales-kit' ) );
		$this->add_section( 'purchase_lists', 'limits', __( 'Limits & Restrictions', 'b2b-sales-kit' ) );
		$this->add_section( 'purchase_lists', 'behavior', __( 'Cart & List Behavior', 'b2b-sales-kit' ) );
		$this->add_section( 'purchase_lists', 'export', __( 'Export Settings', 'b2b-sales-kit' ) );
		$this->add_section( 'purchase_lists', 'account', __( 'My Account Integration', 'b2b-sales-kit' ) );

		// General purchase lists settings
		$this->add_field( 'purchase_lists', 'general', 'enable_purchase_lists', __( 'Enable Purchase Lists', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Enable purchase lists functionality for B2B users.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'purchase_lists', 'general', 'restrict_to_user_groups', __( 'Restrict to Specific Groups', 'b2b-sales-kit' ), 'multiselect', array(
			'description' => __( 'Limit purchase lists to specific B2B user groups. Leave empty for all B2B users.', 'b2b-sales-kit' ),
			'options'     => $this->get_user_groups_options(),
			'default'     => array(),
		) );

		$this->add_field( 'purchase_lists', 'general', 'require_approval_status', __( 'Require Approved Account', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Only allow approved B2B users to use purchase lists.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		// Button settings
		$this->add_field( 'purchase_lists', 'button', 'save_button_text', __( 'Save Button Text', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Text displayed on the "Save Cart as Purchase List" button.', 'b2b-sales-kit' ),
			'default'     => __( 'Save Cart as Purchase List', 'b2b-sales-kit' ),
		) );

		$this->add_field( 'purchase_lists', 'button', 'save_button_position', __( 'Button Position', 'b2b-sales-kit' ), 'select', array(
			'description' => __( 'Where to display the save cart button.', 'b2b-sales-kit' ),
			'options'     => array(
				'cart_actions'      => __( 'With Cart Actions (Default)', 'b2b-sales-kit' ),
				'after_cart_table'  => __( 'After Cart Table', 'b2b-sales-kit' ),
				'before_checkout'   => __( 'Before Checkout Button', 'b2b-sales-kit' ),
			),
			'default'     => 'cart_actions',
		) );

		$this->add_field( 'purchase_lists', 'button', 'save_button_style', __( 'Button Style', 'b2b-sales-kit' ), 'select', array(
			'description' => __( 'Visual style of the save cart button.', 'b2b-sales-kit' ),
			'options'     => array(
				'secondary' => __( 'Secondary (Subtle)', 'b2b-sales-kit' ),
				'primary'   => __( 'Primary (Prominent)', 'b2b-sales-kit' ),
				'link'      => __( 'Link Style', 'b2b-sales-kit' ),
			),
			'default'     => 'secondary',
		) );

		// Limits & restrictions
		$this->add_field( 'purchase_lists', 'limits', 'max_lists_per_user', __( 'Maximum Lists Per User', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Maximum number of purchase lists each user can create. Enter 0 for unlimited.', 'b2b-sales-kit' ),
			'default'     => '10',
			'type'        => 'number',
			'min'         => '0',
		) );

		$this->add_field( 'purchase_lists', 'limits', 'allow_duplicate_list_names', __( 'Allow Duplicate Names', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Allow users to create multiple lists with the same name.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		$this->add_field( 'purchase_lists', 'limits', 'allow_empty_lists', __( 'Allow Empty Lists', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Allow users to save empty purchase lists.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		// Cart & list behavior
		$this->add_field( 'purchase_lists', 'behavior', 'default_list_name_format', __( 'Default List Name Format', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Template for auto-generated list names. Use {date} and {time} placeholders.', 'b2b-sales-kit' ),
			'default'     => __( 'Cart {date}', 'b2b-sales-kit' ),
			'placeholder' => 'Cart {date}',
		) );

		$this->add_field( 'purchase_lists', 'behavior', 'auto_name_lists', __( 'Auto-Generate Names', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Skip the name prompt and automatically generate list names using the format above.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		$this->add_field( 'purchase_lists', 'behavior', 'clear_cart_after_save', __( 'Clear Cart After Save', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Empty the shopping cart after successfully saving it as a purchase list.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		$this->add_field( 'purchase_lists', 'behavior', 'add_to_cart_behavior', __( 'Add to Cart Behavior', 'b2b-sales-kit' ), 'select', array(
			'description' => __( 'How to handle adding purchase list items to cart when cart already contains items.', 'b2b-sales-kit' ),
			'options'     => array(
				'append'  => __( 'Add to Existing Cart', 'b2b-sales-kit' ),
				'replace' => __( 'Replace Cart Contents', 'b2b-sales-kit' ),
				'ask'     => __( 'Ask User Each Time', 'b2b-sales-kit' ),
			),
			'default'     => 'append',
		) );

		$this->add_field( 'purchase_lists', 'behavior', 'auto_redirect_after_save', __( 'Redirect After Save', 'b2b-sales-kit' ), 'select', array(
			'description' => __( 'Where to redirect users after successfully saving a purchase list.', 'b2b-sales-kit' ),
			'options'     => array(
				'stay'      => __( 'Stay on Current Page', 'b2b-sales-kit' ),
				'view_list' => __( 'View the Saved List', 'b2b-sales-kit' ),
				'all_lists' => __( 'View All Lists', 'b2b-sales-kit' ),
			),
			'default'     => 'stay',
		) );

		// Export settings
		$this->add_field( 'purchase_lists', 'export', 'enable_csv_export', __( 'Enable CSV Export', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Allow users to download their purchase lists as CSV files.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'purchase_lists', 'export', 'csv_include_prices', __( 'Include Prices in CSV', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Include product prices in CSV export files.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'purchase_lists', 'export', 'csv_include_skus', __( 'Include SKUs in CSV', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Include product SKUs in CSV export files.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'purchase_lists', 'export', 'csv_filename_format', __( 'CSV Filename Format', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Template for CSV filenames. Use {list_name} and {date} placeholders.', 'b2b-sales-kit' ),
			'default'     => '{list_name}_{date}',
			'placeholder' => '{list_name}_{date}',
		) );

		// My Account integration
		$this->add_field( 'purchase_lists', 'account', 'menu_item_text', __( 'Menu Item Text', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Text displayed in the My Account menu for purchase lists.', 'b2b-sales-kit' ),
			'default'     => __( 'Purchase Lists', 'b2b-sales-kit' ),
		) );

		$this->add_field( 'purchase_lists', 'account', 'lists_per_page', __( 'Lists Per Page', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Number of purchase lists to display per page in My Account.', 'b2b-sales-kit' ),
			'default'     => '10',
			'type'        => 'number',
			'min'         => '1',
		) );

		$this->add_field( 'purchase_lists', 'account', 'show_item_count', __( 'Show Item Count', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Display the number of items in each list in the lists table.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'purchase_lists', 'account', 'show_creation_date', __( 'Show Creation Date', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Display when each list was created in the lists table.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'purchase_lists', 'account', 'default_sort_order', __( 'Default Sort Order', 'b2b-sales-kit' ), 'select', array(
			'description' => __( 'How to sort purchase lists by default in My Account.', 'b2b-sales-kit' ),
			'options'     => array(
				'date_desc'  => __( 'Newest First', 'b2b-sales-kit' ),
				'date_asc'   => __( 'Oldest First', 'b2b-sales-kit' ),
				'name_asc'   => __( 'Name A-Z', 'b2b-sales-kit' ),
				'name_desc'  => __( 'Name Z-A', 'b2b-sales-kit' ),
			),
			'default'     => 'date_desc',
		) );

		// License settings tab.
		$this->add_section( 'license', 'license', __( 'License Settings', 'b2b-sales-kit' ) );

		$this->add_field( 'license', 'license', 'license_email', __( 'License Email', 'b2b-sales-kit' ), 'email', array(
			'description' => __( 'Email address associated with your license.', 'b2b-sales-kit' ),
		) );

		$this->add_field( 'license', 'license', 'license_key', __( 'License Key', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Enter your B2B Sales Kit license key.', 'b2b-sales-kit' ),
			'class'       => 'regular-text',
		) );

		// Quick Order Pad settings tab - dynamically loaded from module
		$this->init_quickorder_settings();

		// Integrations settings tab
		$this->add_section( 'integrations', 'pdf_invoices', __( 'PDF Invoices & Packing Slips', 'b2b-sales-kit' ) );

		// Group Display Settings
		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_show_group', __( 'Display B2B Group on Documents', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Show the B2B group name on invoices.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_group_label', __( 'Custom Label for Group Name', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Custom label to display before the group name.', 'b2b-sales-kit' ),
			'default'     => __( 'B2B Group:', 'b2b-sales-kit' ),
		) );

		// PO Number Settings
		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_show_po', __( 'Display PO Number on Documents', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Show purchase order numbers on all PDF documents.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_po_label', __( 'Custom Label for PO Number', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Custom label to display before the PO number.', 'b2b-sales-kit' ),
			'default'     => __( 'PO Number:', 'b2b-sales-kit' ),
		) );

		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_po_in_filename', __( 'Include PO Number in Filename', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Add the PO number to the PDF filename for easy identification.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		// Custom Fields Settings
		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_show_vat_id', __( 'Display VAT ID', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Show VAT ID on invoices if available.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_vat_id_label', __( 'Custom Label for VAT ID', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Custom label to display before the VAT ID.', 'b2b-sales-kit' ),
			'default'     => __( 'VAT ID:', 'b2b-sales-kit' ),
		) );

		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_show_tax_exempt', __( 'Display Tax Exempt Number', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Show tax exempt number on invoices if available.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_tax_exempt_label', __( 'Custom Label for Tax Exempt Number', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Custom label to display before the tax exempt number.', 'b2b-sales-kit' ),
			'default'     => __( 'Tax Exempt #:', 'b2b-sales-kit' ),
		) );

		// Pricing and Rules Settings
		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_show_rule_applied', __( 'Display Applied Pricing Rules', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Show which pricing rule was applied to each line item on invoices.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_show_tier_info', __( 'Display Tier Information', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Show tiered pricing information on line items.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_show_savings', __( 'Display Savings Information', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Show B2B savings on each line item.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_show_total_savings', __( 'Display Total Savings', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Show total B2B savings in the document footer.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		// Packing Slip Settings
		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_packing_slip_prices', __( 'Prices on Packing Slips', 'b2b-sales-kit' ), 'select', array(
			'description' => __( 'Control whether prices appear on packing slips for B2B orders.', 'b2b-sales-kit' ),
			'options'     => array(
				'default' => __( 'Use WooCommerce Default', 'b2b-sales-kit' ),
				'show'    => __( 'Always Show Prices', 'b2b-sales-kit' ),
				'hide'    => __( 'Always Hide Prices', 'b2b-sales-kit' ),
			),
			'default'     => 'default',
		) );

		// Account Type Settings
		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_show_account_type', __( 'Display Account Type Information', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Show account type for subaccounts and parent account information.', 'b2b-sales-kit' ),
			'default'     => 'no',
		) );

		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_account_type_label', __( 'Custom Label for Account Type', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Custom label to display before the account type.', 'b2b-sales-kit' ),
			'default'     => __( 'Account Type:', 'b2b-sales-kit' ),
		) );

		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_parent_account_label', __( 'Custom Label for Parent Account', 'b2b-sales-kit' ), 'text', array(
			'description' => __( 'Custom label to display before the parent account name.', 'b2b-sales-kit' ),
			'default'     => __( 'Main Account:', 'b2b-sales-kit' ),
		) );

		// Footer Settings
		$this->add_field( 'integrations', 'pdf_invoices', 'pdf_invoices_show_footer_data', __( 'Show B2B Footer Data', 'b2b-sales-kit' ), 'checkbox', array(
			'description' => __( 'Display B2B-specific information in the document footer.', 'b2b-sales-kit' ),
			'default'     => 'yes',
		) );

		// Cache Accelerator foundation. Runtime acceleration remains disabled by default.
		$this->add_section( 'cache_accelerator', 'cache_accelerator', __( 'Cache Accelerator Foundation', 'b2b-sales-kit' ) );
		$this->add_field( 'cache_accelerator', 'cache_accelerator', 'mode', __( 'Mode', 'b2b-sales-kit' ), 'select', array(
			'description' => __( 'Keep Off until validation passes. Shadow computes candidates but serves canonical results.', 'b2b-sales-kit' ),
			'options' => array( 'off' => __( 'Off', 'b2b-sales-kit' ), 'shadow' => __( 'Shadow', 'b2b-sales-kit' ), 'active' => __( 'Active (validated only)', 'b2b-sales-kit' ) ),
			'default' => 'off',
		) );
		$this->add_field( 'cache_accelerator', 'cache_accelerator', 'shadow_enabled', __( 'Enable Shadow Diagnostics', 'b2b-sales-kit' ), 'checkbox', array( 'default' => 'no' ) );
		$this->add_field( 'cache_accelerator', 'cache_accelerator', 'ttl_seconds', __( 'Object Cache TTL', 'b2b-sales-kit' ), 'number', array( 'default' => 3600, 'min' => 60, 'max' => DAY_IN_SECONDS ) );
		$this->add_field( 'cache_accelerator', 'cache_accelerator', 'diagnostics_enabled', __( 'Enable Diagnostics', 'b2b-sales-kit' ), 'checkbox', array( 'default' => 'no' ) );
	}

	/**
	 * Register plugin settings.
	 */
	public function register_plugin_settings() {
		// Keep track of registered options to avoid duplicates
		$registered_options = array();
		
		// Register settings for each section group.
		foreach ( $this->sections as $tab => $sections ) {
			// Use module-specific option names for consistency
			if ( $tab === 'quickorder' ) {
				$option_group = 'b2b_sales_kit_quickorder_settings'; // Match module's OPTION_NAME constant
			} else {
				$option_group = 'b2bsk_' . $tab . '_settings';
			}
			
			// Register each option only once per tab
			if ( ! in_array( $option_group, $registered_options ) ) {
				register_setting( $option_group, $option_group, array(
					'sanitize_callback' => array( $this, 'sanitize_settings' ),
				) );
				$registered_options[] = $option_group;
			}
			
			foreach ( $sections as $section_id => $section ) {
				// Use consistent page name with option group
				$page_name = ( $tab === 'quickorder' ) ? $option_group : 'b2bsk_' . $tab;
				
				add_settings_section(
					$section_id,
					$section['title'],
					isset( $section['callback'] ) ? $section['callback'] : null,
					$page_name
				);
			}
		}

		// Register fields.
		foreach ( $this->fields as $tab => $fields_by_section ) {
			// Use consistent page name with option group
			if ( $tab === 'quickorder' ) {
				$page_name = 'b2b_sales_kit_quickorder_settings';
			} else {
				$page_name = 'b2bsk_' . $tab;
			}
			
			foreach ( $fields_by_section as $section_id => $fields ) {
				foreach ( $fields as $field_id => $field ) {
					add_settings_field(
						$field_id,
						$field['title'],
						array( $this, 'render_field' ),
						$page_name,
						$section_id,
						array(
							'tab'      => $tab,
							'section'  => $section_id,
							'field'    => $field_id,
							'type'     => $field['type'],
							'args'     => $field['args'],
						)
					);
				}
			}
		}
	}

	/**
	 * Add settings section.
	 *
	 * @param string   $tab_slug      Tab slug.
	 * @param string   $section_id    Section ID.
	 * @param string   $section_title Section title.
	 * @param callable $section_callback Section callback.
	 */
	public function add_section( $tab_slug, $section_id, $section_title, $section_callback = null ) {
		if ( ! isset( $this->sections[ $tab_slug ] ) ) {
			$this->sections[ $tab_slug ] = array();
		}

		$this->sections[ $tab_slug ][ $section_id ] = array(
			'title'    => $section_title,
			'callback' => $section_callback,
		);
	}

	/**
	 * Add settings field.
	 *
	 * @param string $tab_slug    Tab slug.
	 * @param string $section_id  Section ID.
	 * @param string $field_id    Field ID.
	 * @param string $field_title Field title.
	 * @param string $field_type  Field type.
	 * @param array  $field_args  Field arguments.
	 */
	public function add_field( $tab_slug, $section_id, $field_id, $field_title, $field_type, $field_args = array() ) {
		if ( ! isset( $this->fields[ $tab_slug ] ) ) {
			$this->fields[ $tab_slug ] = array();
		}

		if ( ! isset( $this->fields[ $tab_slug ][ $section_id ] ) ) {
			$this->fields[ $tab_slug ][ $section_id ] = array();
		}

		$this->fields[ $tab_slug ][ $section_id ][ $field_id ] = array(
			'title' => $field_title,
			'type'  => $field_type,
			'args'  => $field_args,
		);
	}

	/**
	 * Render settings page.
	 */
	public function render_settings_page() {
		// Get available tabs based on active modules
		$tabs = $this->get_available_tabs();
		$allowed_tabs = array_keys( $tabs );
		
		// Sanitize and validate the active tab
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general';
		$active_tab = in_array( $active_tab, $allowed_tabs, true ) ? $active_tab : 'general';
		?>
		<div class="wrap b2bsk-settings">
			<h1><?php esc_html_e( 'B2B Sales Kit Settings', 'b2b-sales-kit' ); ?></h1>

			<nav class="nav-tab-wrapper">
				<?php

				foreach ( $tabs as $tab => $label ) {
					$class = ( $active_tab === $tab ) ? 'nav-tab nav-tab-active' : 'nav-tab';
					$url = add_query_arg( 'tab', $tab, admin_url( 'admin.php?page=b2b-sales-kit-settings' ) );
					echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</a>';
				}
				?>
			</nav>

			<?php if ( $active_tab === 'modules' ) : ?>
				<?php $this->render_modules_page(); ?>
			<?php elseif ( $active_tab === 'tweaks' ) : ?>
				<?php $this->render_tweaks_page(); ?>
			<?php elseif ( $active_tab === 'emails' ) : ?>
				<form method="post" action="options.php">
					<?php
					$option_group = 'b2bsk_emails_settings';
					settings_fields( $option_group );
					do_settings_sections( 'b2bsk_emails' );
					submit_button();
					?>
				</form>
				
				<?php
				// Enhanced email overview below standard form
				$this->render_email_overview_table();
				?>
			<?php else : ?>
				<form method="post" action="options.php">
					<?php
					// Use module-specific option names for consistency
					if ( $active_tab === 'quickorder' ) {
						$option_group = 'b2b_sales_kit_quickorder_settings';
					} else {
						$option_group = 'b2bsk_' . $active_tab . '_settings';
					}
					settings_fields( $option_group );
					// Use consistent page name with option group
					$page_name = ( $active_tab === 'quickorder' ) ? $option_group : 'b2bsk_' . $active_tab;
					do_settings_sections( $page_name );
					submit_button();
					?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render settings field.
	 *
	 * @param array $args Field arguments.
	 */
	public function render_field( $args ) {
		$tab = $args['tab'];
		$field = $args['field'];
		$type = $args['type'];
		$field_args = $args['args'];

		// Use module-specific option names for consistency
		if ( $tab === 'quickorder' ) {
			$option_group = 'b2b_sales_kit_quickorder_settings'; // Match module's OPTION_NAME constant
		} else {
			$option_group = 'b2bsk_' . $tab . '_settings';
		}
		
		// Special handling for quickorder settings - get values from QuickOrder settings class
		if ( $tab === 'quickorder' ) {
			// Load the QuickOrder settings class if not already loaded
			if ( ! class_exists( '\B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Settings' ) ) {
				require_once B2B_SALES_KIT_DIR . 'includes/modules/quickorder/class-b2bsk-quickorder-settings.php';
			}
			
			$value = \B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Settings::get_setting( $field, $field_args['default'] ?? '' );
		} else {
			$options = get_option( $option_group, array() );
			$value = $options[ $field ] ?? ( $field_args['default'] ?? '' );
		}

		$field_name = $option_group . '[' . $field . ']';
		$field_id = $option_group . '_' . $field;

		switch ( $type ) {
			case 'text':
				$this->render_text_field( $field_name, $field_id, $value, $field_args );
				break;
			case 'number':
				$this->render_number_field( $field_name, $field_id, $value, $field_args );
				break;
			case 'email':
				$this->render_email_field( $field_name, $field_id, $value, $field_args );
				break;
			case 'textarea':
				$this->render_textarea_field( $field_name, $field_id, $value, $field_args );
				break;
			case 'select':
				$this->render_select_field( $field_name, $field_id, $value, $field_args );
				break;
			case 'checkbox':
				$this->render_checkbox_field( $field_name, $field_id, $value, $field_args );
				break;
			case 'color':
				$this->render_color_field( $field_name, $field_id, $value, $field_args );
				break;
			case 'image':
				$this->render_image_field( $field_name, $field_id, $value, $field_args );
				break;
			case 'multiselect':
				$this->render_multiselect_field( $field_name, $field_id, $value, $field_args );
				break;
			case 'wysiwyg':
				$this->render_wysiwyg_field( $field_name, $field_id, $value, $field_args );
				break;
			case 'html':
				$this->render_html_field( $field_args );
				break;
			default:
				$this->render_text_field( $field_name, $field_id, $value, $field_args );
				break;
		}
	}

	/**
	 * Render text field.
	 */
	private function render_text_field( $name, $id, $value, $args ) {
		$class = $args['class'] ?? 'regular-text';
		$placeholder = $args['placeholder'] ?? '';
		?>
		<input type="text" 
			   name="<?php echo esc_attr( $name ); ?>" 
			   id="<?php echo esc_attr( $id ); ?>" 
			   value="<?php echo esc_attr( $value ); ?>" 
			   class="<?php echo esc_attr( $class ); ?>"
			   placeholder="<?php echo esc_attr( $placeholder ); ?>" />
		<?php
		$this->render_field_description( $args );
	}

	/**
	 * Render number field.
	 */
	private function render_number_field( $name, $id, $value, $args ) {
		$class = $args['class'] ?? 'small-text';
		$min = isset( $args['min'] ) ? ' min="' . esc_attr( $args['min'] ) . '"' : '';
		$max = isset( $args['max'] ) ? ' max="' . esc_attr( $args['max'] ) . '"' : '';
		$step = isset( $args['step'] ) ? ' step="' . esc_attr( $args['step'] ) . '"' : '';
		?>
		<input type="number" 
			   name="<?php echo esc_attr( $name ); ?>" 
			   id="<?php echo esc_attr( $id ); ?>" 
			   value="<?php echo esc_attr( $value ); ?>" 
			   class="<?php echo esc_attr( $class ); ?>"<?php echo $min . $max . $step; ?> />
		<?php
		$this->render_field_description( $args );
	}

	/**
	 * Render email field.
	 */
	private function render_email_field( $name, $id, $value, $args ) {
		$class = $args['class'] ?? 'regular-text';
		?>
		<input type="email" 
			   name="<?php echo esc_attr( $name ); ?>" 
			   id="<?php echo esc_attr( $id ); ?>" 
			   value="<?php echo esc_attr( $value ); ?>" 
			   class="<?php echo esc_attr( $class ); ?>" />
		<?php
		$this->render_field_description( $args );
	}

	/**
	 * Render textarea field.
	 */
	private function render_textarea_field( $name, $id, $value, $args ) {
		$rows = $args['rows'] ?? 4;
		$cols = $args['cols'] ?? 50;
		?>
		<textarea name="<?php echo esc_attr( $name ); ?>" 
				  id="<?php echo esc_attr( $id ); ?>" 
				  rows="<?php echo esc_attr( $rows ); ?>" 
				  cols="<?php echo esc_attr( $cols ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
		<?php
		$this->render_field_description( $args );
	}

	/**
	 * Render select field.
	 */
	private function render_select_field( $name, $id, $value, $args ) {
		$options = $args['options'] ?? array();
		?>
		<select name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>">
			<?php foreach ( $options as $option_value => $option_label ) : ?>
				<option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $value, $option_value ); ?>>
					<?php echo esc_html( $option_label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
		$this->render_field_description( $args );
	}

	/**
	 * Render checkbox field.
	 */
	private function render_checkbox_field( $name, $id, $value, $args ) {
		?>
		<!-- Hidden input ensures field is always submitted, even when unchecked -->
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="no" />
		<label for="<?php echo esc_attr( $id ); ?>">
			<input type="checkbox" 
				   name="<?php echo esc_attr( $name ); ?>" 
				   id="<?php echo esc_attr( $id ); ?>" 
				   value="yes" 
				   <?php checked( 'yes', $value ); ?> />
			<?php echo esc_html( $args['label'] ?? __( 'Enable', 'b2b-sales-kit' ) ); ?>
		</label>
		<?php
		$this->render_field_description( $args );
	}

	/**
	 * Render color field.
	 */
	private function render_color_field( $name, $id, $value, $args ) {
		?>
		<input type="text" 
			   name="<?php echo esc_attr( $name ); ?>" 
			   id="<?php echo esc_attr( $id ); ?>" 
			   value="<?php echo esc_attr( $value ); ?>" 
			   class="color-picker" />
		<?php
		$this->render_field_description( $args );
	}

	/**
	 * Render image upload field.
	 */
	private function render_image_field( $name, $id, $value, $args ) {
		?>
		<div class="image-upload-field">
			<input type="text" 
				   name="<?php echo esc_attr( $name ); ?>" 
				   id="<?php echo esc_attr( $id ); ?>" 
				   value="<?php echo esc_attr( $value ); ?>" 
				   class="regular-text image-url" />
			<button type="button" class="button upload-image"><?php esc_html_e( 'Upload Image', 'b2b-sales-kit' ); ?></button>
			<button type="button" class="button remove-image" style="<?php echo $value ? '' : 'display:none;'; ?>"><?php esc_html_e( 'Remove', 'b2b-sales-kit' ); ?></button>
			<?php if ( $value ) : ?>
				<div class="image-preview">
					<img src="<?php echo esc_url( $value ); ?>" style="max-width: 200px; height: auto;" />
				</div>
			<?php endif; ?>
		</div>
		<?php
		$this->render_field_description( $args );
	}

	/**
	 * Render multiselect field.
	 */
	private function render_multiselect_field( $name, $id, $value, $args ) {
		$options = $args['options'] ?? array();
		$selected = is_array( $value ) ? $value : array();
		?>
		<select name="<?php echo esc_attr( $name ); ?>[]" id="<?php echo esc_attr( $id ); ?>" multiple="multiple" class="multiselect">
			<?php foreach ( $options as $option_value => $option_label ) : ?>
				<option value="<?php echo esc_attr( $option_value ); ?>" <?php echo in_array( $option_value, $selected, true ) ? 'selected' : ''; ?>>
					<?php echo esc_html( $option_label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
		$this->render_field_description( $args );
	}

	/**
	 * Render WYSIWYG field.
	 */
	private function render_wysiwyg_field( $name, $id, $value, $args ) {
		$settings = $args['settings'] ?? array(
			'textarea_name' => $name,
			'media_buttons' => false,
			'teeny'         => true,
			'textarea_rows' => 5,
		);
		
		wp_editor( $value, $id, $settings );
		$this->render_field_description( $args );
	}

	/**
	 * Render HTML field.
	 */
	private function render_html_field( $args ) {
		echo wp_kses_post( $args['content'] ?? '' );
	}

	/**
	 * Render field description.
	 */
	private function render_field_description( $args ) {
		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array $input Input values.
	 * @return array Sanitized values.
	 */
	public function sanitize_settings( $input ) {
		$sanitized = array();

		if ( ! is_array( $input ) ) {
			return $sanitized;
		}

		// Get the current option group being saved to determine if this is quickorder settings
		$current_option = isset( $_POST['option_page'] ) ? sanitize_text_field( $_POST['option_page'] ) : '';
		
		// If this is quickorder settings, delegate to the QuickOrder settings class
		if ( $current_option === 'b2b_sales_kit_quickorder_settings' ) {
			// Load the QuickOrder settings class if not already loaded
			if ( ! class_exists( '\B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Settings' ) ) {
				require_once B2B_SALES_KIT_DIR . 'includes/modules/quickorder/class-b2bsk-quickorder-settings.php';
			}
			
			return \B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Settings::sanitize_settings( $input );
		}

		foreach ( $input as $key => $value ) {
			switch ( $key ) {
				case 'enrollment_enabled':
				case 'enrollment_reusable_codes_enabled':
				case 'enrollment_require_parent_approval':
				case 'enrollment_allow_auto_approval':
					$sanitized[ $key ] = ( 'yes' === $value ) ? 'yes' : 'no';
					break;
				case 'license_email':
				case 'admin_notification_email':
				case 'quotes_admin_notification_email':
					$sanitized[ $key ] = sanitize_email( $value );
					break;
				case 'enrollment_registration_page_url':
					$sanitized[ $key ] = esc_url_raw( $value );
					break;
				case 'license_key':
				case 'quote_button_text':
				case 'replace_prices_text':
					$sanitized[ $key ] = sanitize_text_field( $value );
					break;
				case 'quote_success_message':
				case 'cart_quote_description':
					$sanitized[ $key ] = sanitize_textarea_field( $value );
					break;
				case 'cart_quote_title':
				case 'cart_quote_button_text':
					$sanitized[ $key ] = sanitize_text_field( $value );
					break;
				case 'quote_integration_modes':
					$allowed_modes = array( 'product_buttons', 'cart_option', 'quote_only_checkout' );
					if ( is_array( $value ) ) {
						$sanitized[ $key ] = array_intersect( $value, $allowed_modes );
					} else {
						$sanitized[ $key ] = array();
					}
					break;
				case 'smart_quote_page_slug':
					$sanitized[ $key ] = sanitize_title( $value );
					break;
				case 'shadow_enabled':
					$sanitized[ $key ] = ( 'yes' === $value ) ? 'yes' : 'no';
					break;
				case 'diagnostics_enabled':
					$sanitized[ $key ] = ( 'yes' === $value ) ? 'yes' : 'no';
					break;
				case 'mode':
					$sanitized[ $key ] = in_array( $value, array( 'off', 'shadow', 'active' ), true ) ? $value : 'off';
					break;
				case 'ttl_seconds':
					$sanitized[ $key ] = min( DAY_IN_SECONDS, max( 60, absint( $value ) ) );
					break;
				case 'enable_guest_quotes':
				case 'clear_cart_after_quote':
				case 'hide_prices_for_quote_products':
				case 'require_message_field':
				case 'enable_smart_page':
				case 'redirect_quote_only_carts':
				case 'enable_guest_restrictions':
				// Purchase Lists boolean settings
				case 'enable_purchase_lists':
				case 'require_approval_status':
				case 'allow_duplicate_list_names':
				case 'allow_empty_lists':
				case 'auto_name_lists':
				case 'clear_cart_after_save':
				case 'enable_csv_export':
				case 'csv_include_prices':
				case 'csv_include_skus':
				case 'show_item_count':
				case 'show_creation_date':
					$sanitized[ $key ] = ( $value === 'yes' ) ? 'yes' : 'no';
					break;
				// Purchase Lists numeric settings
				case 'enrollment_default_expiry':
				case 'enrollment_max_expiry':
				case 'enrollment_default_max_redemptions':
				case 'enrollment_max_active_children_per_parent':
				case 'enrollment_max_pending_children_per_parent':
				case 'enrollment_max_active_invites_per_parent':
				case 'enrollment_rate_limit':
				case 'max_lists_per_user':
				case 'lists_per_page':
					$sanitized[ $key ] = absint( $value );
					break;
				// Purchase Lists text settings
				case 'save_button_text':
				case 'default_list_name_format':
				case 'csv_filename_format':
				case 'menu_item_text':
					$sanitized[ $key ] = sanitize_text_field( $value );
					break;
				// Purchase Lists select settings
				case 'save_button_position':
					$allowed_positions = array( 'cart_actions', 'after_cart_table', 'before_checkout' );
					$sanitized[ $key ] = in_array( $value, $allowed_positions ) ? $value : 'cart_actions';
					break;
				case 'save_button_style':
					$allowed_styles = array( 'secondary', 'primary', 'link' );
					$sanitized[ $key ] = in_array( $value, $allowed_styles ) ? $value : 'secondary';
					break;
				case 'add_to_cart_behavior':
					$allowed_behaviors = array( 'append', 'replace', 'ask' );
					$sanitized[ $key ] = in_array( $value, $allowed_behaviors ) ? $value : 'append';
					break;
				case 'auto_redirect_after_save':
					$allowed_redirects = array( 'stay', 'view_list', 'all_lists' );
					$sanitized[ $key ] = in_array( $value, $allowed_redirects ) ? $value : 'stay';
					break;
				case 'default_sort_order':
					$allowed_sorts = array( 'date_desc', 'date_asc', 'name_asc', 'name_desc' );
					$sanitized[ $key ] = in_array( $value, $allowed_sorts ) ? $value : 'date_desc';
					break;
				// Purchase Lists multiselect settings
				case 'restrict_to_user_groups':
					if ( is_array( $value ) ) {
						$sanitized[ $key ] = array_map( 'absint', $value );
					} else {
						$sanitized[ $key ] = array();
					}
					break;
				case 'guest_restricted_categories':
					if ( is_array( $value ) ) {
						$sanitized[ $key ] = array_filter( array_map( 'absint', $value ) );
					} else {
						$sanitized[ $key ] = array();
					}
					break;
				default:
					if ( is_array( $value ) ) {
						$sanitized[ $key ] = array_map( 'sanitize_text_field', $value );
					} else {
						$sanitized[ $key ] = sanitize_text_field( $value );
					}
					break;
			}
		}

		return $sanitized;
	}

	/**
	 * Render the modules management page
	 *
	 * @since 1.0.0
	 */
	public function render_modules_page() {
		// Add timeout protection to prevent hanging
		$original_time_limit = ini_get( 'max_execution_time' );
		if ( $original_time_limit < 60 ) {
			set_time_limit( 60 );
		}

		// Get module manager instance
		$core = b2bsk()->get_core();
		if ( ! $core || ! $core->get_module_manager() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Module manager not available.', 'b2b-sales-kit' ) . '</p></div>';
			return;
		}

		$module_manager = $core->get_module_manager();
		$modules = $module_manager->get_registered_modules();
		$active_modules = get_option( 'b2b_sales_kit_active_modules', array() );

		// Cache file existence checks to prevent blocking I/O operations
		$file_cache_key = 'b2bsk_module_files_' . md5( serialize( array_keys( $modules ) ) );
		$module_file_cache = get_transient( $file_cache_key );
		if ( false === $module_file_cache ) {
			$module_file_cache = array();
			foreach ( $modules as $module_id => $module_data ) {
				$module_file_cache[ $module_id ] = file_exists( $module_data['file'] );
			}
			set_transient( $file_cache_key, $module_file_cache, HOUR_IN_SECONDS );
		}

		?>
		<div class="b2bsk-modules-section">
			<p class="description">
				<?php esc_html_e( 'Control which B2B Sales Kit features are active to customize the plugin for your specific needs. Core modules cannot be deactivated.', 'b2b-sales-kit' ); ?>
			</p>

			<div class="b2bsk-module-stats">
				<div class="b2bsk-stats-card">
					<span class="b2bsk-stats-number"><?php echo count( array_filter( $active_modules, function( $status ) { return $status === 'yes'; } ) ); ?></span>
					<span class="b2bsk-stats-label"><?php esc_html_e( 'Active Modules', 'b2b-sales-kit' ); ?></span>
				</div>
				<div class="b2bsk-stats-card">
					<span class="b2bsk-stats-number"><?php echo count( $modules ); ?></span>
					<span class="b2bsk-stats-label"><?php esc_html_e( 'Total Available', 'b2b-sales-kit' ); ?></span>
				</div>
			</div>

			<form method="post" class="modules-form">
				<div class="b2bsk-modules-grid">
					<?php foreach ( $modules as $module_id => $module_data ) : ?>
						<?php 
						$is_active = isset( $active_modules[ $module_id ] ) && $active_modules[ $module_id ] === 'yes';
						$is_core = ! empty( $module_data['core'] );
						$is_premium = ! empty( $module_data['premium'] );
						$file_exists = isset( $module_file_cache[ $module_id ] ) ? $module_file_cache[ $module_id ] : false;
						$dependencies_met = $module_manager->are_dependencies_satisfied( $module_id );
						?>
						<div class="b2bsk-module-card <?php echo $is_active ? 'active' : 'inactive'; ?> <?php echo $is_core ? 'core' : ''; ?> <?php echo ! $file_exists ? 'missing' : ''; ?>">
							<div class="b2bsk-module-header">
								<div class="module-toggle">
									<?php if ( $is_core ) : ?>
										<input type="hidden" name="b2bsk_modules[<?php echo esc_attr( $module_id ); ?>]" value="yes" />
										<span class="b2bsk-toggle core" title="<?php esc_attr_e( 'Core module - always active', 'b2b-sales-kit' ); ?>">
											<span class="b2bsk-toggle-slider"></span>
										</span>
									<?php elseif ( ! $file_exists ) : ?>
										<span class="b2bsk-toggle missing" title="<?php esc_attr_e( 'Module files not found', 'b2b-sales-kit' ); ?>">
											<span class="b2bsk-toggle-slider"></span>
										</span>
									<?php else : ?>
										<label class="b2bsk-toggle">
											<input type="checkbox" 
												   name="b2bsk_modules[<?php echo esc_attr( $module_id ); ?>]" 
												   value="yes" 
												   <?php checked( $is_active ); ?>
												   <?php disabled( ! $dependencies_met ); ?>
												   class="module-checkbox"
												   data-module="<?php echo esc_attr( $module_id ); ?>" />
											<span class="b2bsk-toggle-slider"></span>
										</label>
									<?php endif; ?>
								</div>
								
								<div class="module-info">
									<h3 class="module-name">
										<?php echo esc_html( $module_data['name'] ); ?>
										<?php if ( $is_core ) : ?>
											<span class="b2bsk-module-badge core"><?php esc_html_e( 'Core', 'b2b-sales-kit' ); ?></span>
										<?php elseif ( $is_premium ) : ?>
											<span class="b2bsk-module-badge premium"><?php esc_html_e( 'Premium', 'b2b-sales-kit' ); ?></span>
										<?php endif; ?>
									</h3>
									<p class="module-description"><?php echo esc_html( $module_data['description'] ); ?></p>
									
									<?php if ( ! empty( $module_data['dependencies'] ) ) : ?>
										<div class="module-dependencies">
											<strong><?php esc_html_e( 'Requires:', 'b2b-sales-kit' ); ?></strong>
											<?php foreach ( $module_data['dependencies'] as $dep ) : ?>
												<?php 
												$dep_active = isset( $active_modules[ $dep ] ) && $active_modules[ $dep ] === 'yes';
												$dep_name = isset( $modules[ $dep ]['name'] ) ? $modules[ $dep ]['name'] : $dep;
												?>
												<span class="b2bsk-dependency-badge <?php echo $dep_active ? 'met' : 'unmet'; ?>">
													<?php echo esc_html( $dep_name ); ?>
												</span>
											<?php endforeach; ?>
										</div>
									<?php endif; ?>

									<?php if ( ! $file_exists ) : ?>
										<div class="b2bsk-module-error">
											<span class="dashicons dashicons-warning"></span>
											<?php esc_html_e( 'Module files not found', 'b2b-sales-kit' ); ?>
										</div>
									<?php elseif ( ! $dependencies_met && ! $is_core ) : ?>
										<div class="b2bsk-module-warning">
											<span class="dashicons dashicons-info"></span>
											<?php esc_html_e( 'Some dependencies are not active', 'b2b-sales-kit' ); ?>
										</div>
									<?php endif; ?>
								</div>
							</div>
							
							<div class="module-status">
								<?php if ( $is_active && $file_exists ) : ?>
									<span class="b2bsk-status-indicator active">
										<span class="dashicons dashicons-yes-alt"></span>
										<?php esc_html_e( 'Active', 'b2b-sales-kit' ); ?>
									</span>
								<?php elseif ( ! $file_exists ) : ?>
									<span class="b2bsk-status-indicator missing">
										<span class="dashicons dashicons-dismiss"></span>
										<?php esc_html_e( 'Missing', 'b2b-sales-kit' ); ?>
									</span>
								<?php else : ?>
									<span class="b2bsk-status-indicator inactive">
										<span class="dashicons dashicons-minus"></span>
										<?php esc_html_e( 'Inactive', 'b2b-sales-kit' ); ?>
									</span>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				
				<?php wp_nonce_field( 'b2bsk_modules', 'modules_nonce' ); ?>
				<div class="b2bsk-form-actions">
					<button type="submit" name="b2bsk_save_modules" class="button button-primary">
						<?php esc_html_e( 'Save Module Settings', 'b2b-sales-kit' ); ?>
					</button>
				</div>
			</form>

		</div>
		<?php
	}

	/**
	 * Handle module settings save
	 *
	 * @since 1.0.0
	 * @param array $modules        Available modules
	 * @param object $module_manager Module manager instance
	 */
	private function handle_module_settings_save( $modules, $module_manager ) {
		$new_active_modules = array();
		$errors = array();

		// Initialize all modules as inactive first
		foreach ( $modules as $module_id => $module_data ) {
			$new_active_modules[ $module_id ] = 'no';
		}

		// Process submitted modules (checked checkboxes)
		if ( isset( $_POST['b2bsk_modules'] ) && is_array( $_POST['b2bsk_modules'] ) ) {
			foreach ( $_POST['b2bsk_modules'] as $module_id => $value ) {
				if ( $value === 'yes' && isset( $modules[ $module_id ] ) ) {
					$new_active_modules[ $module_id ] = 'yes';
				}
			}
		}

		// Ensure core modules are always active (override any other setting)
		foreach ( $modules as $module_id => $module_data ) {
			if ( ! empty( $module_data['core'] ) ) {
				$new_active_modules[ $module_id ] = 'yes';
			}
		}

		// Validate dependencies
		foreach ( $new_active_modules as $module_id => $status ) {
			if ( $status !== 'yes' || ! isset( $modules[ $module_id ] ) ) {
				continue;
			}

			$dependencies = $modules[ $module_id ]['dependencies'] ?? array();
			foreach ( $dependencies as $dependency ) {
				if ( ! isset( $new_active_modules[ $dependency ] ) || $new_active_modules[ $dependency ] !== 'yes' ) {
					$module_name = $modules[ $module_id ]['name'] ?? $module_id;
					$dependency_name = isset( $modules[ $dependency ]['name'] ) ? $modules[ $dependency ]['name'] : $dependency;
					$errors[] = sprintf(
						__( 'Cannot activate %s: requires %s to be active.', 'b2b-sales-kit' ),
						$module_name,
						$dependency_name
					);
				}
			}
		}

		// Save if no errors
		if ( empty( $errors ) ) {
			$result = $module_manager->reconcile_active_modules( $new_active_modules );
			if ( is_wp_error( $result ) ) {
				$this->add_admin_notice( 'error', $result->get_error_message() );
				return;
			}
			$this->clear_module_caches();
			$this->add_admin_notice( 'success', __( 'Module settings saved successfully.', 'b2b-sales-kit' ) );
		} else {
			foreach ( $errors as $error ) {
				$this->add_admin_notice( 'error', $error );
			}
		}
	}

	/**
	 * Render the tweaks management page
	 *
	 * @since 1.0.0
	 */
	public function render_tweaks_page() {
		// Check if Tweaks module is active
		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager || ! $module_manager->is_module_active( 'tweaks' ) ) {
			?>
			<div class="b2bsk-modules-section">
				<div class="notice notice-info">
					<p><?php esc_html_e( 'The Tweaks module is not active. Please enable it in the Modules tab to access tweaks functionality.', 'b2b-sales-kit' ); ?></p>
				</div>
			</div>
			<?php
			return;
		}

		// Get the Tweaks admin instance and render the content
		$tweaks_module = $module_manager->get_module( 'tweaks' );
		if ( $tweaks_module ) {
			// Render using the integrated design
			$this->render_tweaks_tab_content();
		}
	}

	/**
	 * Render tweaks tab content
	 *
	 * @since 1.0.0
	 */
	private function render_tweaks_tab_content() {
		// This will be called by the Tweaks Admin class
		$tweaks_admin = new \B2BSalesKit\Modules\Tweaks\Admin\B2BSK_Tweaks_Admin();
		$tweaks_admin->render_integrated_page();
	}



	/**
	 * Render email overview table.
	 * 
	 * @since 1.0.6
	 */
	private function render_email_overview_table() {
		?>
		<hr style="margin: 30px 0;">
		<div class="b2bsk-email-management">
			<h2><?php esc_html_e( 'B2B Email Overview', 'b2b-sales-kit' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Overview of all B2B email notifications. Configure templates and advanced settings in', 'b2b-sales-kit' ); ?>
				<strong><a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=email' ) ); ?>"><?php esc_html_e( 'WooCommerce > Settings > Emails', 'b2b-sales-kit' ); ?></a></strong>.
			</p>
			
			<table class="wp-list-table widefat fixed striped" style="margin-top: 20px;">
				<thead>
					<tr>
						<th style="width: 25%;"><?php esc_html_e( 'Email Type', 'b2b-sales-kit' ); ?></th>
						<th style="width: 30%;"><?php esc_html_e( 'Trigger Event', 'b2b-sales-kit' ); ?></th>
						<th style="width: 15%;"><?php esc_html_e( 'Recipients', 'b2b-sales-kit' ); ?></th>
						<th style="width: 10%;"><?php esc_html_e( 'Module', 'b2b-sales-kit' ); ?></th>
						<th style="width: 10%;"><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></th>
						<th style="width: 10%;"><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php $this->render_email_management_rows(); ?>
				</tbody>
			</table>
			
			<div class="b2bsk-email-test" style="margin-top: 30px; padding: 20px; background: #f9f9f9; border-left: 4px solid #2271b1;">
				<h3><?php esc_html_e( 'Test Email Functionality', 'b2b-sales-kit' ); ?></h3>
				<p><?php esc_html_e( 'Send a test email to verify your email configuration is working properly.', 'b2b-sales-kit' ); ?></p>
				
				<form id="b2bsk-test-email-form" style="display: inline-block;">
					<input type="email" id="test_email_address" name="test_email_address" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" placeholder="<?php esc_attr_e( 'Test email address', 'b2b-sales-kit' ); ?>" class="regular-text" required />
					<select id="test_email_type" name="test_email_type" style="margin-left: 10px;">
						<option value="account_approved"><?php esc_html_e( 'Account Approved', 'b2b-sales-kit' ); ?></option>
						<option value="new_customer_approval"><?php esc_html_e( 'New Customer Approval', 'b2b-sales-kit' ); ?></option>
					</select>
					<?php wp_nonce_field( 'b2bsk_test_email', 'test_email_nonce' ); ?>
					<button type="submit" class="button button-secondary" style="margin-left: 10px;"><?php esc_html_e( 'Send Test Email', 'b2b-sales-kit' ); ?></button>
					<span class="spinner" id="test-email-spinner" style="margin-left: 10px;"></span>
				</form>
				
				<div id="test-email-result" style="margin-top: 15px;"></div>
			</div>
		</div>
		
		<style>
		.b2bsk-email-management .wp-list-table th {
			background: #f1f1f1;
			font-weight: 600;
		}
		.b2bsk-module-badge {
			display: inline-block;
			padding: 2px 8px;
			background: #e1ecf4;
			color: #39739d;
			border-radius: 3px;
			font-size: 11px;
			font-weight: 600;
			text-transform: uppercase;
		}
		.b2bsk-module-badge.inactive {
			background: #f0f0f1;
			color: #646970;
		}
		.b2bsk-status-enabled {
			color: #00a32a;
			font-weight: 600;
		}
		.b2bsk-status-enabled:before {
			content: "●";
			margin-right: 5px;
		}
		.b2bsk-status-disabled {
			color: #d63638;
			font-weight: 600;
		}
		.b2bsk-status-disabled:before {
			content: "●";
			margin-right: 5px;
		}
		.b2bsk-status-unavailable {
			color: #646970;
			font-style: italic;
		}
		.b2bsk-recipient-badge {
			display: inline-block;
			padding: 1px 6px;
			background: #dcdcde;
			color: #2c3338;
			border-radius: 2px;
			font-size: 11px;
			margin-right: 3px;
		}
		.b2bsk-recipient-admin { background: #d63638; color: white; }
		.b2bsk-recipient-customer { background: #135e96; color: white; }
		.b2bsk-recipient-parent { background: #ca4a1f; color: white; }
		</style>
		<?php
	}

	/**
	 * Render email management table rows.
	 * 
	 * @since 1.0.6
	 */
	private function render_email_management_rows() {
		$emails_data = $this->get_emails_management_data();
		
		// Get WooCommerce emails (always fresh for admin interface)
		$wc_emails = array();
		if ( function_exists( 'WC' ) && WC()->mailer() ) {
			$wc_emails = WC()->mailer()->get_emails();
		}
		
		// Get module manager for status checking
		$module_manager = null;
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$module_manager = b2bsk()->get_core()->get_module_manager();
		}

		foreach ( $emails_data as $email_id => $email_info ) {
			// Check module status
			$module_active = true;
			if ( $module_manager && ! empty( $email_info['module'] ) ) {
				$module_active = $module_manager->is_module_active( $email_info['module'] );
			}
			
			// Skip if module is inactive (unless it's a core email)
			if ( ! $module_active && $email_info['module'] !== 'core' ) {
				continue;
			}
			
			// Get email status
			$email_registered = isset( $wc_emails[ $email_id ] );
			$email_enabled = $email_registered && $wc_emails[ $email_id ]->is_enabled();
			
			echo '<tr>';
			
			// Email Type
			echo '<td><strong>' . esc_html( $email_info['title'] ) . '</strong></td>';
			
			// Trigger Event
			echo '<td>' . esc_html( $email_info['trigger'] ) . '</td>';
			
			// Recipients
			echo '<td>';
			foreach ( $email_info['recipients'] as $recipient ) {
				$class = 'b2bsk-recipient-badge b2bsk-recipient-' . strtolower( $recipient );
				echo '<span class="' . esc_attr( $class ) . '">' . esc_html( $recipient ) . '</span>';
			}
			echo '</td>';
			
			// Module
			$module_class = $module_active ? '' : ' inactive';
			echo '<td><span class="b2bsk-module-badge' . $module_class . '">' . esc_html( ucfirst( $email_info['module'] ) ) . '</span></td>';
			
			// Status
			echo '<td>';
			if ( ! $module_active ) {
				echo '<span class="b2bsk-status-unavailable">' . esc_html__( 'Module Inactive', 'b2b-sales-kit' ) . '</span>';
			} elseif ( ! $email_registered ) {
				echo '<span class="b2bsk-status-unavailable">' . esc_html__( 'Not Registered', 'b2b-sales-kit' ) . '</span>';
			} elseif ( $email_enabled ) {
				echo '<span class="b2bsk-status-enabled">' . esc_html__( 'Enabled', 'b2b-sales-kit' ) . '</span>';
			} else {
				echo '<span class="b2bsk-status-disabled">' . esc_html__( 'Disabled', 'b2b-sales-kit' ) . '</span>';
			}
			echo '</td>';
			
			// Actions
			echo '<td>';
			if ( $module_active && $email_registered ) {
				// Use the exact email ID as the section name for WooCommerce
				echo '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=email&section=' . $email_id ) ) . '" class="button button-small">' . esc_html__( 'Configure', 'b2b-sales-kit' ) . '</a>';
			} else {
				echo '<span class="description">' . esc_html__( 'N/A', 'b2b-sales-kit' ) . '</span>';
			}
			echo '</td>';
			
			echo '</tr>';
		}
	}

	/**
	 * Get emails management data structure.
	 * 
	 * @since 1.0.6
	 * @return array Email management data
	 */
	private function get_emails_management_data() {
		return array(
			// User Management & Registration (Implemented)
			'b2bsk_new_customer_requires_approval_admin' => array(
				'title' => __( 'New Customer Requires Approval', 'b2b-sales-kit' ),
				'trigger' => __( 'When B2B customer registers and needs admin approval', 'b2b-sales-kit' ),
				'recipients' => array( 'Admin' ),
				'module' => 'groups',
			),
			'b2bsk_account_approved_customer' => array(
				'title' => __( 'Account Approved', 'b2b-sales-kit' ),
				'trigger' => __( 'When admin approves a B2B customer account', 'b2b-sales-kit' ),
				'recipients' => array( 'Customer' ),
				'module' => 'groups',
			),
			'b2bsk_account_rejected_customer' => array(
				'title' => __( 'Account Rejected', 'b2b-sales-kit' ),
				'trigger' => __( 'When admin rejects a B2B customer account', 'b2b-sales-kit' ),
				'recipients' => array( 'Customer' ),
				'module' => 'groups',
			),
			'b2bsk_registration_welcome_customer' => array(
				'title' => __( 'Registration Welcome', 'b2b-sales-kit' ),
				'trigger' => __( 'When customer completes registration and is automatically approved', 'b2b-sales-kit' ),
				'recipients' => array( 'Customer' ),
				'module' => 'registration_roles',
			),
			
			// Quote System (Implemented)
			'b2bsk_new_quote_request_admin' => array(
				'title' => __( 'New Quote Request', 'b2b-sales-kit' ),
				'trigger' => __( 'When customer submits a quote request', 'b2b-sales-kit' ),
				'recipients' => array( 'Admin' ),
				'module' => 'quotes',
			),
			'b2bsk_quote_request_received_customer' => array(
				'title' => __( 'Quote Request Received', 'b2b-sales-kit' ),
				'trigger' => __( 'Confirmation when quote request is successfully submitted', 'b2b-sales-kit' ),
				'recipients' => array( 'Customer' ),
				'module' => 'quotes',
			),
			
			// Communications & Offers (Implemented)
			'b2bsk_new_offer_customer' => array(
				'title' => __( 'New Special Offer', 'b2b-sales-kit' ),
				'trigger' => __( 'When new special offer becomes available to customer', 'b2b-sales-kit' ),
				'recipients' => array( 'Customer' ),
				'module' => 'offers',
			),
			
			// Subaccount Management (Implemented)
			'b2bsk_subaccount_order_pending_approval_parent' => array(
				'title' => __( 'Subaccount Order Pending', 'b2b-sales-kit' ),
				'trigger' => __( 'When subaccount places order requiring parent approval', 'b2b-sales-kit' ),
				'recipients' => array( 'Parent' ),
				'module' => 'subaccounts',
			),
			'b2bsk_subaccount_order_approved_subaccount' => array(
				'title' => __( 'Order Approved', 'b2b-sales-kit' ),
				'trigger' => __( 'When parent account approves subaccount order', 'b2b-sales-kit' ),
				'recipients' => array( 'Customer' ),
				'module' => 'subaccounts',
			),
			'b2bsk_subaccount_order_rejected_subaccount' => array(
				'title' => __( 'Order Rejected', 'b2b-sales-kit' ),
				'trigger' => __( 'When parent account rejects subaccount order', 'b2b-sales-kit' ),
				'recipients' => array( 'Customer' ),
				'module' => 'subaccounts',
			),
		);
	}


	/**
	 * Get user groups options for select fields.
	 *
	 * @return array User groups options array.
	 */
	private function get_user_groups_options() {
		$options = array();
		
		// Check if groups module is active
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$groups = get_posts( array(
				'post_type'      => 'b2bsk_group',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
				'orderby'        => 'title',
				'order'          => 'ASC',
			) );

			foreach ( $groups as $group ) {
				$options[ $group->ID ] = $group->post_title;
			}
		}

		return $options;
	}

	/**
	 * Get product categories options for multiselect fields.
	 *
	 * @return array Category options (term_id => name).
	 */
	private function get_product_categories_options() {
		$options = array();

		$categories = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
		) );

		if ( is_wp_error( $categories ) || empty( $categories ) ) {
			return $options;
		}

		foreach ( $categories as $category ) {
			$options[ $category->term_id ] = $category->name;
		}

		return $options;
	}

	/**
	 * Get user roles options for select fields.
	 *
	 * @return array User roles options array.
	 */
	private function get_user_roles_options() {
		global $wp_roles;
		
		if ( ! isset( $wp_roles ) ) {
			$wp_roles = new \WP_Roles();
		}
		
		$options = array();
		foreach ( $wp_roles->roles as $role_key => $role ) {
			$options[ $role_key ] = $role['name'];
		}
		
		return $options;
	}

	/**
	 * Get B2B groups options for multiselect fields.
	 *
	 * @return array B2B groups options array.
	 */
	private function get_b2b_groups() {
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );

		$options = array();
		foreach ( $groups as $group ) {
			$options[ $group->ID ] = $group->post_title;
		}

		return $options;
	}

	/**
	 * Initialize QuickOrder settings dynamically from the module's settings class.
	 */
	private function init_quickorder_settings() {
		// Load the QuickOrder settings class if not already loaded
		if ( ! class_exists( '\B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Settings' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/modules/quickorder/class-b2bsk-quickorder-settings.php';
		}

		// Get the settings fields from the module's settings class
		$settings_fields = \B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Settings::get_settings_fields();

		// Create sections and add fields
		foreach ( $settings_fields as $section_id => $section_fields ) {
			// Create section with translated title
			$section_title = $this->get_section_title( $section_id );
			$this->add_section( 'quickorder', $section_id, $section_title );

			// Add fields to the section
			foreach ( $section_fields as $field_id => $field_config ) {
				// Convert field config format to what add_field expects
				$field_args = $this->prepare_field_args( $field_config );
				
				$this->add_field(
					'quickorder',
					$section_id,
					$field_id,
					$field_config['title'],
					$field_config['type'],
					$field_args
				);
			}
		}
	}

	/**
	 * Prepare field arguments from module field config.
	 *
	 * @param array $field_config Field configuration from module.
	 * @return array Prepared arguments for add_field method.
	 */
	private function prepare_field_args( $field_config ) {
		$args = array();
		
		// Copy supported properties
		$supported_props = array( 'description', 'default', 'min', 'max', 'class', 'step' );
		foreach ( $supported_props as $prop ) {
			if ( isset( $field_config[ $prop ] ) ) {
				$args[ $prop ] = $field_config[ $prop ];
			}
		}

		// Handle options - could be array or method name
		if ( isset( $field_config['options'] ) ) {
			if ( is_string( $field_config['options'] ) && method_exists( $this, $field_config['options'] ) ) {
				$args['options'] = $this->{$field_config['options']}();
			} elseif ( is_array( $field_config['options'] ) ) {
				$args['options'] = $field_config['options'];
			}
		}

		return $args;
	}

	/**
	 * Get section title for QuickOrder settings.
	 *
	 * @param string $section_id Section ID.
	 * @return string Translated section title.
	 */
	private function get_section_title( $section_id ) {
		$section_titles = array(
			'general'     => __( 'General Settings', 'b2b-sales-kit' ),
			'display'     => __( 'Display Options', 'b2b-sales-kit' ),
			'behavior'    => __( 'Order Behavior', 'b2b-sales-kit' ),
			'performance' => __( 'Performance', 'b2b-sales-kit' ),
			'access'      => __( 'Access Control', 'b2b-sales-kit' ),
		);

		return $section_titles[ $section_id ] ?? ucfirst( $section_id );
	}

	/**
	 * Redirect to the modules settings tab.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function redirect_to_modules_settings_page() {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => 'b2b-sales-kit-settings',
					'tab'  => 'modules',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Clear module-related caches after activation changes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	private function clear_module_caches() {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_user_visibility_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_user_visibility_' ) . '%'
			)
		);

		delete_transient( 'b2b_sales_kit_b2b_users_count' );
		delete_transient( 'b2b_sales_kit_pending_users_count' );
	}

	/**
	 * Store a temporary admin notice for display after redirect.
	 *
	 * @since 1.0.0
	 * @param string $type Notice type.
	 * @param string $message Notice message.
	 * @return void
	 */
	private function add_admin_notice( $type, $message ) {
		$notices   = get_transient( 'b2b_sales_kit_admin_notices' ) ?: array();
		$notices[] = array(
			'type'    => $type,
			'message' => $message,
		);

		set_transient( 'b2b_sales_kit_admin_notices', $notices, 30 );
	}

	/**
	 * Sync quickorder settings when they are updated via WordPress settings API.
	 * This ensures the QuickOrder module can read the settings properly.
	 *
	 * @param mixed $old_value Previous option value.
	 * @param mixed $new_value New option value.
	 */
	public function sync_quickorder_settings( $old_value, $new_value ) {
		// This hook is already called when the option is updated, so the data is already in the database
		// We just need to clear any transients that might be caching the old values
		if ( function_exists('b2bsk') && method_exists( b2bsk(), 'helper' ) ) {
			b2bsk()->helper->clear_plugin_transients();
		}
	}
}

<?php
/**
 * B2B Sales Kit Groups Command Center Admin
 *
 * @package B2BSalesKit
 * @subpackage Groups
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Groups\Admin;

use B2BSalesKit\Core\B2BSK_Helper;
use B2BSalesKit\Core\B2BSK_Group_Provider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Groups Command Center Admin class.
 *
 * Provides a centralized interface for managing all aspects of a B2B group.
 *
 * @since 1.0.0
 */
class B2BSK_Groups_Command_Center_Admin {

	use B2BSK_Groups_Command_Center_Quote_Order_Trait;
	use B2BSK_Groups_Command_Center_Members_Trait;
	use B2BSK_Groups_Command_Center_Pricing_Visibility_Trait;

	/**
	 * The group ID being managed.
	 *
	 * @var int
	 */
	private $group_id = 0;

	/**
	 * Available tabs in the command center.
	 *
	 * @var array
	 */
	private $tabs = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( sprintf( '[B2BSK Command Center] Constructor. Memory: %.2f MB', memory_get_usage( true ) / 1024 / 1024 ) );
		}
		add_action( 'admin_menu', array( $this, 'register_hidden_page' ), 99 );
		add_action( 'wp_ajax_b2bsk_command_center_action', array( $this, 'handle_ajax' ) );
		
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		
		// Fix menu highlighting for Command Center - try multiple approaches
		add_filter( 'parent_file', array( $this, 'fix_menu_highlighting' ) );
		add_filter( 'submenu_file', array( $this, 'fix_submenu_highlighting' ) );
		add_action( 'admin_head', array( $this, 'add_menu_fix_script' ) );
		
		// Fix page title for Command Center
		add_filter( 'admin_title', array( $this, 'fix_admin_title' ), 10, 2 );
		
		// Initialize default tabs
		add_action( 'init', array( $this, 'setup_default_tabs' ) );

		add_action( 'admin_init', function() {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( sprintf( '[B2BSK Command Center] Admin Init. Memory: %.2f MB', memory_get_usage( true ) / 1024 / 1024 ) );
			}
		} );
	}

	/**
	 * Get available tabs based on group capabilities.
	 *
	 * @param string|int $group_id Group ID or 'b2c'
	 * @return array Available tabs
	 */
	private function get_available_tabs( $group_id ) {
		$capabilities = B2BSK_Group_Provider::get_group_capabilities( $group_id );
		$available_tabs = [];
		
		foreach ( $this->tabs as $tab_id => $tab_config ) {
			// Check if current group supports this tab
			if ( isset( $capabilities[ $tab_id ] ) && $capabilities[ $tab_id ] ) {
				$available_tabs[ $tab_id ] = $tab_config;
			}
		}
		
		return $available_tabs;
	}

	/**
	 * Setup default tabs.
	 */
	public function setup_default_tabs() {
		$this->tabs = array(
			'dashboard' => array(
				'title' => __( 'Dashboard', 'b2b-sales-kit' ),
				'callback' => array( $this, 'render_dashboard_tab' ),
				'priority' => 10,
				'icon' => 'dashicons-dashboard',
			),
			'members' => array(
				'title' => __( 'Members', 'b2b-sales-kit' ),
				'callback' => array( $this, 'render_members_tab' ),
				'priority' => 15,
				'icon' => 'dashicons-admin-users',
			),
			'settings' => array(
				'title' => __( 'Settings', 'b2b-sales-kit' ),
				'callback' => array( $this, 'render_settings_tab' ),
				'priority' => 18,
				'icon' => 'dashicons-admin-settings',
			),
			'pricing' => array(
				'title' => __( 'Pricing Management', 'b2b-sales-kit' ),
				'callback' => array( $this, 'render_pricing_tab' ),
				'priority' => 20,
				'icon' => 'dashicons-tag',
			),
			'visibility' => array(
				'title' => __( 'Catalog Visibility', 'b2b-sales-kit' ),
				'callback' => array( $this, 'render_visibility_tab' ),
				'priority' => 30,
				'icon' => 'dashicons-visibility',
			),
			'offers' => array(
				'title' => __( 'Offers & Promotions', 'b2b-sales-kit' ),
				'callback' => array( $this, 'render_offers_tab' ),
				'priority' => 40,
				'icon' => 'dashicons-tickets-alt',
			),
			// DEPRECATED: Create Order functionality moved to main menu
			// Removed in favor of new standalone "Create Order" page under B2B Sales Kit menu
			// 'create_order' => array(
			// 	'title' => __( 'Create Order / Quote', 'b2b-sales-kit' ),
			// 	'callback' => array( $this, 'render_create_order_tab' ),
			// 	'priority' => 50,
			// ),
			'shop_as' => array(
				'title' => __( 'Shop As Group', 'b2b-sales-kit' ),
				'callback' => array( $this, 'render_shop_as_tab' ),
				'priority' => 60,
				'icon' => 'dashicons-cart',
			),
		);

		// Allow other modules to modify tabs
		$this->tabs = apply_filters( 'b2bsk_group_command_center_tabs', $this->tabs, $this->group_id );
		
		// Sort tabs by priority
		uasort( $this->tabs, function( $a, $b ) {
			return $a['priority'] <=> $b['priority'];
		} );
	}

	/**
	 * Register the hidden admin page.
	 */
	public function register_hidden_page() {
		add_submenu_page(
			null, // No parent menu (hidden)
			__( 'Group Command Center', 'b2b-sales-kit' ),
			__( 'Group Command Center', 'b2b-sales-kit' ),
			'manage_woocommerce',
			'b2b-sales-kit-group-command-center',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Fix menu highlighting to keep B2B Sales Kit menu expanded.
	 *
	 * @param string $parent_file The parent file.
	 * @return string Modified parent file.
	 */
	public function fix_menu_highlighting( $parent_file ) {
		global $plugin_page;
		
		if ( $plugin_page === 'b2b-sales-kit-group-command-center' ) {
			$parent_file = 'b2b-sales-kit';
		}
		
		return $parent_file;
	}

	/**
	 * Fix submenu highlighting to highlight Groups submenu.
	 *
	 * @param string $submenu_file The submenu file.
	 * @return string Modified submenu file.
	 */
	public function fix_submenu_highlighting( $submenu_file ) {
		global $plugin_page;
		
		if ( $plugin_page === 'b2b-sales-kit-group-command-center' ) {
			// Highlight the Customer Groups submenu item
			$submenu_file = 'b2b-sales-kit-groups';
		}
		
		return $submenu_file;
	}

	/**
	 * Add JavaScript to fix menu highlighting when filters don't work.
	 */
	public function add_menu_fix_script() {
		$screen = get_current_screen();
		if ( ! $screen || $screen->id !== 'admin_page_b2b-sales-kit-group-command-center' ) {
			return;
		}
		?>
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			// Force the B2B Sales Kit menu to be highlighted and expanded
			$('#adminmenu #toplevel_page_b2b-sales-kit').addClass('wp-has-current-submenu wp-menu-open current').removeClass('wp-not-current-submenu');
			$('#adminmenu #toplevel_page_b2b-sales-kit > a').addClass('wp-has-current-submenu wp-menu-open current').removeClass('wp-not-current-submenu');
			
			// Highlight the Customer Groups submenu item
			$('#adminmenu #toplevel_page_b2b-sales-kit .wp-submenu li a[href*="page=b2b-sales-kit-groups"]').parent().addClass('current');
			
			// Remove current class from other menu items that might have it
			$('#adminmenu .wp-has-current-submenu').not('#toplevel_page_b2b-sales-kit').removeClass('wp-has-current-submenu wp-menu-open current').addClass('wp-not-current-submenu');
		});
		</script>
		<?php
	}

	/**
	 * Fix admin title for Command Center page.
	 *
	 * @param string $admin_title The admin title.
	 * @param string $title       The title.
	 * @return string Modified admin title.
	 */
	public function fix_admin_title( $admin_title, $title ) {
		$screen = get_current_screen();
		
		if ( ! $screen || $screen->id !== 'admin_page_b2b-sales-kit-group-command-center' ) {
			return $admin_title;
		}
		
		$group_id = $this->get_current_group_id();
		if ( ! $group_id ) {
			return __( 'Group Command Center', 'b2b-sales-kit' ) . ' &lsaquo; ' . get_bloginfo( 'name' );
		}
		
		$group = B2BSK_Group_Provider::get_group( $group_id );
		if ( ! $group ) {
			return __( 'Group Command Center', 'b2b-sales-kit' ) . ' &lsaquo; ' . get_bloginfo( 'name' );
		}
		
		$group_title = sprintf(
			/* translators: %s: group name */
			__( 'Command Center: %s', 'b2b-sales-kit' ),
			$group->post_title
		);
		
		return $group_title . ' &lsaquo; ' . get_bloginfo( 'name' );
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'admin_page_b2b-sales-kit-group-command-center' !== $hook ) {
			return;
		}

		// Enqueue WordPress dependencies
		wp_enqueue_script( 'jquery' );
		wp_enqueue_script( 'jquery-ui-tabs' );
		wp_enqueue_script( 'jquery-ui-dialog' );
		wp_enqueue_style( 'wp-jquery-ui-dialog' );
		
		// Use WordPress/WooCommerce native select libraries
		if ( function_exists( 'WC' ) ) {
			// WooCommerce provides selectWoo (enhanced Select2)
			wp_enqueue_script( 'selectWoo' );
			
			// Try multiple possible style handles for Select2/selectWoo
			$possible_styles = array( 'select2', 'selectWoo', 'woocommerce_admin_styles' );
			$style_enqueued = false;
			
			foreach ( $possible_styles as $style_handle ) {
				if ( wp_style_is( $style_handle, 'registered' ) ) {
					wp_enqueue_style( $style_handle );
					$style_enqueued = true;
					break;
				}
			}
			
			// If no Select2 styles found, load from CDN as fallback
			if ( ! $style_enqueued ) {
				wp_enqueue_style(
					'select2-fallback',
					'https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css',
					array(),
					'4.0.13'
				);
			}
		} else {
			// Fallback to loading Select2 from CDN if WooCommerce isn't available
			wp_enqueue_script(
				'select2-fallback',
				'https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/js/select2.min.js',
				array( 'jquery' ),
				'4.0.13',
				true
			);
			wp_enqueue_style(
				'select2-fallback',
				'https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css',
				array(),
				'4.0.13'
			);
		}

		// Enqueue global admin styles first (contains b2bsk-tabs-nav system)
		wp_enqueue_style(
			'b2bsk-admin',
			plugins_url( 'assets/css/admin.css', dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) ),
			array(),
			'1.0.0'
		);

		// Enqueue our assets
		wp_enqueue_style(
			'b2b-sales-kit-group-command-center',
			plugins_url( 'assets/css/admin/group-command-center.css', dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) ),
			array( 'b2bsk-admin' ), // Depend on global admin styles
			'1.0.0'
		);

		wp_enqueue_style(
			'b2b-sales-kit-group-command-center-pricing-visibility',
			plugins_url( 'assets/css/admin/group-command-center-pricing-visibility.css', dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) ),
			array( 'b2b-sales-kit-group-command-center' ),
			'1.0.0'
		);

		wp_enqueue_style(
			'b2b-sales-kit-group-command-center-create-order',
			plugins_url( 'assets/css/admin/group-command-center-create-order.css', dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) ),
			array( 'b2b-sales-kit-group-command-center' ),
			'1.0.0'
		);

		wp_enqueue_style(
			'b2b-sales-kit-group-command-center-members',
			plugins_url( 'assets/css/admin/group-command-center-members.css', dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) ),
			array( 'b2b-sales-kit-group-command-center' ),
			'1.0.0'
		);

		// Enqueue global admin tabs system
		wp_enqueue_script(
			'b2bsk-admin-tabs',
			plugins_url( 'assets/js/admin-tabs.js', dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) ),
			array( 'jquery' ),
			'1.0.0',
			true
		);

		// Determine the correct dependencies  
		$js_dependencies = array( 'jquery', 'b2bsk-admin-tabs' );
		if ( function_exists( 'WC' ) ) {
			$js_dependencies[] = 'selectWoo';
		} else {
			$js_dependencies[] = 'select2-fallback';
		}

		wp_enqueue_script(
			'b2b-sales-kit-group-command-center-pricing-visibility',
			plugins_url( 'assets/js/admin/group-command-center-pricing-visibility.js', dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) ),
			$js_dependencies,
			defined( 'B2B_SALES_KIT_VERSION' ) ? B2B_SALES_KIT_VERSION : time(),
			true
		);

		wp_enqueue_script(
			'b2b-sales-kit-group-command-center-members',
			plugins_url( 'assets/js/admin/group-command-center-members.js', dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) ),
			$js_dependencies,
			defined( 'B2B_SALES_KIT_VERSION' ) ? B2B_SALES_KIT_VERSION : time(),
			true
		);

		wp_enqueue_script(
			'b2b-sales-kit-group-command-center-create-order',
			plugins_url( 'assets/js/admin/group-command-center-create-order.js', dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) ),
			$js_dependencies,
			defined( 'B2B_SALES_KIT_VERSION' ) ? B2B_SALES_KIT_VERSION : time(),
			true
		);

		wp_enqueue_script(
			'b2b-sales-kit-group-command-center',
			plugins_url( 'assets/js/admin/group-command-center.js', dirname( dirname( dirname( dirname( __FILE__ ) ) ) ) ),
			array(
				'b2b-sales-kit-group-command-center-pricing-visibility',
				'b2b-sales-kit-group-command-center-members',
				'b2b-sales-kit-group-command-center-create-order',
			),
			defined( 'B2B_SALES_KIT_VERSION' ) ? B2B_SALES_KIT_VERSION : time(),
			true
		);

		// Localize script
		wp_localize_script(
			'b2b-sales-kit-group-command-center',
			'b2bsk_command_center',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'admin_url' => admin_url(),
				'group_id' => $this->get_current_group_id(),
				'has_woocommerce' => function_exists( 'WC' ),
				'currency' => array(
					'symbol' => get_woocommerce_currency_symbol(),
					'position' => get_option( 'woocommerce_currency_pos' ),
					'decimal_separator' => wc_get_price_decimal_separator(),
					'thousand_separator' => wc_get_price_thousand_separator(),
					'decimals' => wc_get_price_decimals(),
				),
				'nonces' => array(
					'command_center' => wp_create_nonce( 'b2bsk_command_center' ),
					'get_visibility_products' => wp_create_nonce( 'b2bsk_command_center_get_visibility_products' ),
					'update_product_visibility' => wp_create_nonce( 'b2bsk_command_center_update_product_visibility' ),
					'get_group_offers' => wp_create_nonce( 'b2bsk_command_center_get_group_offers' ),
					'start_impersonation' => wp_create_nonce( 'b2bsk_command_center_start_impersonation' ),
					'end_impersonation' => wp_create_nonce( 'b2bsk_command_center_end_impersonation' ),
					'get_group_customers' => wp_create_nonce( 'b2bsk_command_center_get_group_customers' ),
					'load_customer_context' => wp_create_nonce( 'b2bsk_command_center_load_customer_context' ),
					'create_draft_order' => wp_create_nonce( 'b2bsk_command_center_create_draft_order' ),
					'generate_quote' => wp_create_nonce( 'b2bsk_command_center_generate_quote' ),
					'save_for_later' => wp_create_nonce( 'b2bsk_command_center_save_for_later' ),
					'email_quote' => wp_create_nonce( 'b2bsk_command_center_email_quote' ),
					'load_customer_history' => wp_create_nonce( 'b2bsk_command_center_load_customer_history' ),
					'get_group_members' => wp_create_nonce( 'b2bsk_command_center_get_group_members' ),
					'get_members' => wp_create_nonce( 'b2bsk_command_center_get_members' ),
					'add_group_member' => wp_create_nonce( 'b2bsk_command_center_add_group_member' ),
					'remove_group_members' => wp_create_nonce( 'b2bsk_command_center_remove_group_members' ),
					'search_users' => wp_create_nonce( 'b2bsk_command_center_search_users' ),
					'update_group_name' => wp_create_nonce( 'b2bsk_command_center_update_group_name' ),
					'update_group_description' => wp_create_nonce( 'b2bsk_command_center_update_group_description' ),
					'update_group_methods' => wp_create_nonce( 'b2bsk_command_center_update_group_methods' ),
				),
				'i18n' => array(
					'unsaved_changes' => __( 'You have unsaved changes. Are you sure you want to leave?', 'b2b-sales-kit' ),
					'save_success' => __( 'Changes saved successfully.', 'b2b-sales-kit' ),
					'save_error' => __( 'Error saving changes. Please try again.', 'b2b-sales-kit' ),
					'loading' => __( 'Loading...', 'b2b-sales-kit' ),
				),
				'strings' => array(
					'choose_customer' => __( 'Choose a customer from this group...', 'b2b-sales-kit' ),
					'select_customer_first' => __( 'Please select a customer first', 'b2b-sales-kit' ),
					'add_items_first' => __( 'Please add items to cart first', 'b2b-sales-kit' ),
					'draft_order_created' => __( 'Draft order created successfully', 'b2b-sales-kit' ),
					'quote_generated' => __( 'Quote generated successfully', 'b2b-sales-kit' ),
				),
			)
		);
	}

	/**
	 * Get the current group ID from request.
	 *
	 * @return int
	 */
	private function get_current_group_id() {
		if ( ! $this->group_id && isset( $_GET['group_id'] ) ) {
			$group_id = sanitize_text_field( $_GET['group_id'] );
			
			// Handle B2C group
			if ( 'b2c' === $group_id ) {
				$this->group_id = 'b2c';
			} else {
				$this->group_id = absint( $group_id );
			}
		}
		return $this->group_id;
	}

	/**
	 * Handle AJAX requests.
	 */
	public function handle_ajax() {
		// Prevent PHP notices/warnings from corrupting JSON AJAX responses.
		// This can otherwise leave the Members UI stuck in a loading state.
		@ini_set( 'display_errors', 0 );

		// Check general nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ) );
			return;
		}

		// Check capability
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'b2b-sales-kit' ) ) );
			return;
		}

		$sub_action = isset( $_POST['sub_action'] ) ? sanitize_text_field( $_POST['sub_action'] ) : '';
		
			switch ( $sub_action ) {
			case 'get_visibility_products':
				$this->ajax_get_visibility_products();
				break;
			case 'update_product_visibility':
				$this->ajax_update_product_visibility();
				break;
			case 'get_group_offers':
				$this->ajax_get_group_offers();
				break;
			case 'start_impersonation':
				$this->ajax_start_impersonation();
				break;
			case 'end_impersonation':
				$this->ajax_end_impersonation();
				break;
			case 'get_group_customers':
				$this->ajax_get_group_customers();
				break;
			case 'load_customer_context':
				$this->ajax_load_customer_context();
				break;
			case 'create_draft_order':
				$this->ajax_create_draft_order();
				break;
			case 'generate_quote':
				$this->ajax_generate_quote();
				break;
			case 'save_for_later':
				$this->ajax_save_for_later();
				break;
			case 'email_quote':
				$this->ajax_email_quote();
				break;
			case 'load_customer_history':
				$this->ajax_load_customer_history();
				break;
			case 'get_group_members':
				$this->ajax_get_group_members();
				break;
			case 'get_members':
				$this->ajax_get_members();
				break;
			case 'add_group_member':
				$this->ajax_add_group_member();
				break;
			case 'remove_group_members':
				$this->ajax_remove_group_members();
				break;
			case 'search_users':
				$this->ajax_search_users();
				break;
			case 'update_group_name':
				$this->ajax_update_group_name();
				break;
			case 'update_group_description':
				$this->ajax_update_group_description();
				break;
			case 'update_group_methods':
				$this->ajax_update_group_methods();
				break;
			case 'move_to_b2b_group':
				$this->ajax_move_to_b2b_group();
				break;
			default:
				wp_send_json_error( array( 'message' => __( 'Invalid action', 'b2b-sales-kit' ) ), 400 );
		}
	}

	/**
	 * AJAX handler for getting products.
	 */
	private function ajax_get_products() {
		try {
			// Verify specific nonce
			if ( ! check_ajax_referer( 'b2bsk_command_center_get_products', 'nonce', false ) ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ) );
				return;
			}

		$group_id = isset( $_POST['group_id'] ) ? sanitize_text_field( $_POST['group_id'] ) : '';
		$paged = isset( $_POST['paged'] ) ? absint( $_POST['paged'] ) : 1;
		$search = isset( $_POST['search'] ) ? sanitize_text_field( $_POST['search'] ) : '';
		$filter_status = isset( $_POST['filter_status'] ) ? sanitize_text_field( $_POST['filter_status'] ) : 'all';
		$category_id = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		$stock_status = isset( $_POST['stock_status'] ) ? sanitize_text_field( $_POST['stock_status'] ) : '';

		// Validate group ID (can be numeric for B2B groups or 'b2c' for B2C virtual group)
		if ( empty( $group_id ) || ( 'b2c' !== $group_id && ! absint( $group_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Build query args
		$args = array(
			'post_type' => 'product',
			'post_status' => 'publish',
			'posts_per_page' => 20,
			'paged' => $paged,
			'orderby' => 'title',
			'order' => 'ASC',
		);

		// Handle search functionality
		if ( $search ) {
			// Search by title first (WordPress default)
			$title_query = new \WP_Query( array(
				'post_type' => 'product',
				'post_status' => 'publish',
				's' => $search,
				'posts_per_page' => -1,
				'fields' => 'ids',
			) );
			
			// Search by SKU
			$sku_query = new \WP_Query( array(
				'post_type' => 'product',
				'post_status' => 'publish',
				'meta_query' => array(
					array(
						'key' => '_sku',
						'value' => $search,
						'compare' => 'LIKE',
					),
				),
				'posts_per_page' => -1,
				'fields' => 'ids',
			) );
			
			// Combine results
			$search_product_ids = array_unique( array_merge( $title_query->posts, $sku_query->posts ) );
			
			if ( ! empty( $search_product_ids ) ) {
				$args['post__in'] = $search_product_ids;
			} else {
				// No products found, return empty result
				$args['post__in'] = array( 0 ); // This will return no results
			}
		}

		// Filter by pricing status if needed (skip for B2C as it doesn't have custom pricing)
		if ( 'b2c' !== $group_id ) {
			if ( 'custom_only' === $filter_status ) {
				$args['meta_query'] = array(
					'relation' => 'OR',
					array(
						'key' => '_b2bsk_group_price_regular_' . $group_id,
						'compare' => 'EXISTS',
					),
					array(
						'key' => '_b2bsk_group_price_sale_' . $group_id,
						'compare' => 'EXISTS',
					),
				);
			} elseif ( 'no_custom' === $filter_status ) {
				$args['meta_query'] = array(
					'relation' => 'AND',
					array(
						'key' => '_b2bsk_group_price_regular_' . $group_id,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key' => '_b2bsk_group_price_sale_' . $group_id,
						'compare' => 'NOT EXISTS',
					),
				);
			}
		}

		// Add category filter
		if ( $category_id ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'product_cat',
					'field' => 'term_id',
					'terms' => $category_id,
				),
			);
		}

		// Add stock status filter
		if ( $stock_status ) {
			if ( ! isset( $args['meta_query'] ) ) {
				$args['meta_query'] = array( 'relation' => 'AND' );
			}
			
			$args['meta_query'][] = array(
				'key' => '_stock_status',
				'value' => $stock_status,
				'compare' => '=',
			);
		}

		$query = new \WP_Query( $args );
		
		// Ensure clean output - close any existing buffers and start fresh
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		
		ob_start();
		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				try {
					$product = wc_get_product( get_the_ID() );
					if ( ! $product ) {
						continue;
					}
					$this->render_product_row( $product, $group_id );
				} catch ( \Exception $e ) {
					if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
						error_log( 'B2BSK Command Center: Error rendering product ' . get_the_ID() . ': ' . $e->getMessage() );
					}
					echo '<tr><td colspan="7">' . sprintf( esc_html__( 'Error loading product %d.', 'b2b-sales-kit' ), get_the_ID() ) . '</td></tr>';
				}
			}
		} else {
			echo '<tr class="no-items"><td colspan="7" class="colspanchange">' . esc_html__( 'No products found.', 'b2b-sales-kit' ) . '</td></tr>';
		}
		$html = ob_get_clean();
		
		// Reset post data
		wp_reset_postdata();

		wp_send_json_success( array(
			'html' => $html,
			'pagination' => array(
				'currentPage' => $paged,
				'totalPages' => $query->max_num_pages,
				'totalProducts' => $query->found_posts,
			),
		) );
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2BSK Command Center Error (get_products): ' . $e->getMessage() );
			}
			wp_send_json_error( array( 'message' => __( 'Something went wrong. Please try again.', 'b2b-sales-kit' ) ) );
		}
	}

	/**
	 * AJAX handler for saving prices.
	 */
	private function ajax_save_prices() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_save_prices', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$group_id = isset( $_POST['group_id'] ) ? sanitize_text_field( $_POST['group_id'] ) : '';
		$products = isset( $_POST['products'] ) ? $_POST['products'] : array();

		// Validate group ID and check if it's B2C
		if ( empty( $group_id ) || ( 'b2c' !== $group_id && ! absint( $group_id ) ) || ! is_array( $products ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// B2C group uses different pricing logic (WooCommerce standard pricing vs group-specific pricing)

		$updated_count = 0;
		
		foreach ( $products as $product_data ) {
			if ( ! isset( $product_data['product_id'] ) ) {
				continue;
			}

			$product_id = absint( $product_data['product_id'] );
			$regular_price = isset( $product_data['regular_price'] ) ? wc_format_decimal( $product_data['regular_price'] ) : '';
			$sale_price = isset( $product_data['sale_price'] ) ? wc_format_decimal( $product_data['sale_price'] ) : '';

			if ( 'b2c' === $group_id ) {
				// B2C Logic: Update standard WooCommerce pricing
				if ( '' !== $regular_price ) {
					update_post_meta( $product_id, '_regular_price', $regular_price );
				}
				
				if ( '' !== $sale_price ) {
					update_post_meta( $product_id, '_sale_price', $sale_price );
				} else {
					delete_post_meta( $product_id, '_sale_price' );
				}
				
				// Update the main price (WooCommerce logic: use sale price if available and less than regular)
				if ( $sale_price && $regular_price && $sale_price < $regular_price ) {
					update_post_meta( $product_id, '_price', $sale_price );
				} else {
					update_post_meta( $product_id, '_price', $regular_price );
				}
				
				// Clear WooCommerce product cache
				wc_delete_product_transients( $product_id );
				
			} else {
				// B2B Logic: Save to group price keys (unified system)
				if ( '' !== $regular_price ) {
					update_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, $regular_price );
				} else {
					delete_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id );
				}

				if ( '' !== $sale_price ) {
					update_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, $sale_price );
				} else {
					delete_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id );
				}
			}

			$updated_count++;
		}

		// Clear relevant caches
		B2BSK_Helper::clear_plugin_transients();

		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: number of products updated */
				__( 'Successfully updated %d products.', 'b2b-sales-kit' ),
				$updated_count
			),
		) );
	}

	/**
	 * AJAX handler to save manual price overrides.
	 */
	private function ajax_save_manual_override() {
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$group_id = isset( $_POST['group_id'] ) ? sanitize_text_field( $_POST['group_id'] ) : '';
		$regular_price = isset( $_POST['regular_price'] ) ? wc_format_decimal( $_POST['regular_price'] ) : '';
		$sale_price = isset( $_POST['sale_price'] ) ? wc_format_decimal( $_POST['sale_price'] ) : '';

		if ( ! $product_id || empty( $group_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Save manual overrides with specific meta keys
		if ( '' !== $regular_price ) {
			update_post_meta( $product_id, '_b2bsk_manual_price_override_regular_' . $group_id, $regular_price );
		}

		if ( '' !== $sale_price ) {
			update_post_meta( $product_id, '_b2bsk_manual_price_override_sale_' . $group_id, $sale_price );
		} else {
			delete_post_meta( $product_id, '_b2bsk_manual_price_override_sale_' . $group_id );
		}

		// Clear relevant caches
		B2BSK_Helper::clear_plugin_transients();

		wp_send_json_success( array(
			'message' => __( 'Manual price override saved successfully.', 'b2b-sales-kit' ),
			'final_regular_price' => $regular_price,
			'final_sale_price' => $sale_price,
			'override_active' => true
		) );
	}

	/**
	 * AJAX handler to clear manual price overrides.
	 */
	private function ajax_clear_manual_override() {
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$group_id = isset( $_POST['group_id'] ) ? sanitize_text_field( $_POST['group_id'] ) : '';

		if ( ! $product_id || empty( $group_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Clear manual overrides
		delete_post_meta( $product_id, '_b2bsk_manual_price_override_regular_' . $group_id );
		delete_post_meta( $product_id, '_b2bsk_manual_price_override_sale_' . $group_id );

		// Recalculate final prices without overrides
		$base_regular_price = '';
		$base_sale_price = '';

		if ( 'b2c' === $group_id ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				$base_regular_price = $product->get_regular_price();
				$base_sale_price = $product->get_sale_price();
			}
		} else {
			$base_regular_price = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
			$base_sale_price = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );
		}

		$final_pricing_data = $this->calculate_final_product_pricing( $product_id, $group_id, $base_regular_price, $base_sale_price );

		// Clear relevant caches
		B2BSK_Helper::clear_plugin_transients();

		wp_send_json_success( array(
			'message' => __( 'Manual price override cleared successfully.', 'b2b-sales-kit' ),
			'final_regular_price' => $final_pricing_data['final_regular_price'],
			'final_sale_price' => $final_pricing_data['final_sale_price'],
			'has_rule_modifications' => $final_pricing_data['has_rule_modifications'],
			'override_active' => false
		) );
	}

	/**
	 * AJAX handler for toggling rules summary expansion.
	 */
	private function ajax_toggle_rules_summary() {
		$group_id = isset( $_POST['group_id'] ) ? sanitize_text_field( $_POST['group_id'] ) : '';
		$expanded = isset( $_POST['expanded'] ) ? (bool) $_POST['expanded'] : false;

		if ( empty( $group_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Get fresh rules data for the expanded view
		if ( $expanded ) {
			$rules_data = $this->get_group_rules_summary( $group_id );
			
			// Render the rules management section
			ob_start();
			$this->render_rules_management_section( $group_id, $rules_data );
			$rules_html = ob_get_clean();

			wp_send_json_success( array(
				'rules_html' => $rules_html,
				'rules_count' => $rules_data['total_rules'],
				'expanded' => true
			) );
		} else {
			wp_send_json_success( array(
				'expanded' => false
			) );
		}
	}

	/**
	 * AJAX handler for inspecting price.
	 */
	private function ajax_inspect_price() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_inspect_price', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;

		if ( ! $group_id || ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Get the pricing auditor from Dynamic Rules module
		$dynamic_rules_module = b2bsk()->get_core()->get_module( 'dynamic_rules' );
		
		// Ensure the pricing auditor class is loaded
		if ( $dynamic_rules_module && ! class_exists( 'B2BSalesKit\Modules\DynamicRules\B2BSK_Pricing_Auditor' ) ) {
			$auditor_file = dirname( dirname( __DIR__ ) ) . '/dynamic-rules/class-b2bsk-pricing-auditor.php';
			if ( file_exists( $auditor_file ) ) {
				require_once $auditor_file;
			}
		}
		
		if ( ! $dynamic_rules_module || ! class_exists( 'B2BSalesKit\Modules\DynamicRules\B2BSK_Pricing_Auditor' ) ) {
			// Graceful degradation: return basic pricing info when Dynamic Rules module is unavailable
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				wp_send_json_error( array( 'message' => __( 'Product not found', 'b2b-sales-kit' ) ), 404 );
				return;
			}

			// Get custom group pricing
			$custom_regular_price = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
			$custom_sale_price = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );

			$fallback_audit_data = array(
				'product_id' => $product_id,
				'product_name' => $product->get_name(),
				'group_id' => $group_id,
				'standard_price' => $product->get_regular_price(),
				'custom_regular_price' => $custom_regular_price ?: null,
				'custom_sale_price' => $custom_sale_price ?: null,
				'final_price' => $custom_sale_price ?: $custom_regular_price ?: $product->get_price(),
				'rules_applied' => array(),
				'note' => __( 'Dynamic Rules module is not active. Showing basic pricing information only.', 'b2b-sales-kit' ),
			);

			wp_send_json_success( $fallback_audit_data );
			return;
		}

		$pricing_auditor = new \B2BSalesKit\Modules\DynamicRules\B2BSK_Pricing_Auditor();
		$audit_data = $pricing_auditor->audit_price( $product_id, $group_id );

		// Transform the auditor data to match the expected format
		$product = wc_get_product( $product_id );
		$transformed_data = array(
			'product_id'     => $product_id,
			'group_id'       => $group_id,
			'product_name'   => $product->get_name(),
			'sku'            => $product->get_sku(),
			'standard_price' => $product->get_regular_price(),
			'final_price'    => isset( $audit_data['final_price_raw'] ) ? $audit_data['final_price_raw'] : $product->get_price(),
			'audit_steps'    => array(),
			'note'           => isset( $audit_data['note'] ) ? $audit_data['note'] : '',
		);
		
		// Standardize audit steps for the new tape design
		if ( ! empty( $audit_data['steps'] ) ) {
			$current_price = null;
			
			foreach ( $audit_data['steps'] as $index => $step ) {
				$new_price = isset( $step['raw_value'] ) ? $step['raw_value'] : 0;
				
				// For the first step, current_price should be 0 (no previous price)
				// For subsequent steps, use the previous step's price
				if ( $index === 0 ) {
					$current_price = 0;
					$price_change = 0; // No change for the first step
					$adjustment_text = ''; // No adjustment for base price
				} else {
					$price_change = $new_price - $current_price;
					$adjustment_text = $this->generate_adjustment_text( $step, $current_price, $new_price );
				}
		
				$transformed_data['audit_steps'][] = array(
					'name'           => $step['name'],
					'price_before'   => $current_price,
					'price_after'    => $new_price,
					'price_change'   => $price_change,
					'adjustment'     => $adjustment_text,
					'source'         => isset( $step['source'] ) ? $step['source'] : 'B2B Sales Kit',
					'status'         => $step['status'],
					'rule_type'      => isset( $step['rule_type'] ) ? $step['rule_type'] : 'base',
					'note'           => isset( $step['note'] ) ? $step['note'] : '',
				);
		
				// Update current_price for next iteration
				$current_price = $new_price;
			}
		}
		
		wp_send_json_success( $transformed_data );
	}

	/**
	 * Generate meaningful adjustment text for pricing steps.
	 *
	 * @param array $step The pricing step data.
	 * @param float $old_price The price before this step.
	 * @param float $new_price The price after this step.
	 * @return string The adjustment text.
	 */
	private function generate_adjustment_text( $step, $old_price, $new_price ) {
		$rule_type = isset( $step['rule_type'] ) ? $step['rule_type'] : '';
		$note = isset( $step['note'] ) ? $step['note'] : '';
		
		// Manual group prices
		if ( $rule_type === 'manual_group_price' ) {
			return sprintf( __( 'Set to %s', 'b2b-sales-kit' ), wc_price( $new_price ) );
		}
		
		// Dynamic rules - extract percentage or amount from note
		if ( strpos( $note, '%' ) !== false ) {
			// Extract percentage from note like "-25% applied."
			if ( preg_match( '/(\d+(?:\.\d+)?)%/', $note, $matches ) ) {
				return '-' . $matches[1] . '%';
			}
		}
		
		// Amount-based discounts
		if ( $rule_type === 'discount_amount' || strpos( $note, 'discount applied' ) !== false ) {
			$discount = $old_price - $new_price;
			if ( $discount > 0 ) {
				return '-' . wc_price( $discount );
			}
		}
		
		// Fixed price rules
		if ( $rule_type === 'fixed_price' ) {
			return sprintf( __( 'Fixed at %s', 'b2b-sales-kit' ), wc_price( $new_price ) );
		}
		
		// Price increases
		if ( $new_price > $old_price ) {
			$increase = $new_price - $old_price;
			return '+' . wc_price( $increase );
		}
		
		// General price decreases
		if ( $new_price < $old_price ) {
			$decrease = $old_price - $new_price;
			return '-' . wc_price( $decrease );
		}
		
		// Fallback to price difference
		return wc_price( abs( $new_price - $old_price ) );
	}

	/**
	 * Render the main page.
	 */
	public function render_page() {
		$group_id = $this->get_current_group_id();
		
		if ( ! $group_id ) {
			wp_die( __( 'Invalid group ID.', 'b2b-sales-kit' ) );
		}

		$group = B2BSK_Group_Provider::get_group( $group_id );
		if ( ! $group ) {
			wp_die( __( 'Invalid group.', 'b2b-sales-kit' ) );
		}

		?>
		<div class="wrap b2bsk-command-center">
			<h1 class="wp-heading-inline">
				<?php esc_html_e( 'Command Center: ', 'b2b-sales-kit' ); ?>
				<span id="group-title-display"><?php echo esc_html( $group->post_title ); ?></span>
				<span id="group-title-edit" class="hidden">
					<input type="text" id="group-title-input" value="<?php echo esc_attr( $group->post_title ); ?>" class="regular-text" />
					<button type="button" id="save-group-title" class="button button-small">
						<?php esc_html_e( 'Save', 'b2b-sales-kit' ); ?>
					</button>
					<button type="button" id="cancel-group-title" class="button button-small">
						<?php esc_html_e( 'Cancel', 'b2b-sales-kit' ); ?>
					</button>
				</span>
				<button type="button" id="edit-group-title" class="button button-small button-link" style="margin-left: 8px;">
					<span class="dashicons dashicons-edit" style="font-size: 16px; width: 16px; height: 16px;"></span>
				</button>
			</h1>
			<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=b2bsk_group' ) ); ?>" class="page-title-action">
				<?php esc_html_e( 'Back to Groups', 'b2b-sales-kit' ); ?>
			</a>
			
			<!-- Group Switcher -->
			<div class="b2bsk-group-switcher">
				<label for="group-switcher-select" class="screen-reader-text"><?php esc_html_e( 'Switch to another group', 'b2b-sales-kit' ); ?></label>
				<select id="group-switcher-select" class="group-switcher-dropdown">
					<option value=""><?php esc_html_e( 'Switch to another group...', 'b2b-sales-kit' ); ?></option>
					<?php
					$all_groups = B2BSK_Group_Provider::get_all_groups();
					foreach ( $all_groups as $available_group ) :
						if ( $available_group->ID !== $group_id ) : // Don't show current group
					?>
						<option value="<?php echo esc_attr( $available_group->ID ); ?>">
							<?php 
							echo esc_html( $available_group->post_title );
							if ( B2BSK_Group_Provider::is_b2c_group( $available_group ) ) {
								echo ' ' . esc_html__( '(Virtual)', 'b2b-sales-kit' );
							}
							?>
						</option>
					<?php 
						endif;
					endforeach; 
					?>
				</select>
				<button type="button" id="group-switcher-go" class="button button-primary" disabled>
					<span class="dashicons dashicons-arrow-right-alt2"></span>
					<?php esc_html_e( 'Go', 'b2b-sales-kit' ); ?>
				</button>
			</div>
			
			<hr class="wp-header-end">

			<nav id="b2bsk-command-center-tabs" class="b2bsk-tabs-nav" role="tablist">
				<?php 
				$available_tabs = $this->get_available_tabs( $group_id );
				$is_first_tab = true;
				foreach ( $available_tabs as $tab_id => $tab ) : ?>
					<a href="#<?php echo esc_attr( $tab_id ); ?>" class="b2bsk-tab<?php echo $is_first_tab ? ' active' : ''; ?>" role="tab">
						<?php if ( isset( $tab['icon'] ) ) : ?>
							<span class="dashicons <?php echo esc_attr( $tab['icon'] ); ?>"></span>
						<?php endif; ?>
						<?php echo esc_html( $tab['title'] ); ?>
					</a>
					<?php $is_first_tab = false; ?>
				<?php endforeach; ?>
			</nav>

			<div class="b2bsk-tab-content-wrapper">
				<?php 
				$is_first_tab = true;
				foreach ( $available_tabs as $tab_id => $tab ) : ?>
					<div id="<?php echo esc_attr( $tab_id ); ?>" class="b2bsk-tab-content<?php echo $is_first_tab ? ' active' : ''; ?>" role="tabpanel">
						<?php
						if ( is_callable( $tab['callback'] ) ) {
							call_user_func( $tab['callback'], $group_id );
						}
						?>
					</div>
					<?php $is_first_tab = false; ?>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a product row for the pricing table.
	 *
	 * @param WC_Product $product  Product object.
	 * @param int        $group_id Group ID.
	 */
	private function render_product_row( $product, $group_id ) {
		_deprecated_function( __METHOD__, '1.1.0', 'B2BSK_Pricing_Interface_Renderer::render_product_row' );

		try {
			$product_id = $product->get_id();
			
			// Get base prices (always from original product, regardless of group)
			// Use get_post_meta to get the raw, unfiltered price. $product->get_regular_price() can be filtered.
			$product_regular_price = get_post_meta( $product_id, '_regular_price', true );
			$product_sale_price = get_post_meta( $product_id, '_sale_price', true );

			// This is the starting price for calculations. For B2B, it's the group price if set, otherwise the product price.
			$base_regular_price = $product_regular_price;
			$base_sale_price = $product_sale_price;

			// For B2B groups, check if there are group-specific base prices set
			if ( 'b2c' !== $group_id ) {
				$group_regular_price = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
				$group_sale_price = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );
				
				// Use group prices as starting point if set, otherwise use product prices
				if ( '' !== $group_regular_price ) {
					$base_regular_price = $group_regular_price;
				}
				if ( '' !== $group_sale_price ) {
					$base_sale_price = $group_sale_price;
				}
			}

			// Calculate final prices after dynamic rules
			$final_pricing_data = $this->calculate_final_product_pricing( $product_id, $group_id, $base_regular_price, $base_sale_price );
			$final_regular_price = $final_pricing_data['final_regular_price'];
			$final_sale_price = $final_pricing_data['final_sale_price'];
			$has_rule_modifications = $final_pricing_data['has_rule_modifications'];
			$group_regular_price_active = $final_pricing_data['group_regular_price_active'];
			$group_sale_price_active = $final_pricing_data['group_sale_price_active'];
			$last_applied_rule_type = isset( $final_pricing_data['last_applied_rule_type'] ) ? $final_pricing_data['last_applied_rule_type'] : '';
			$last_applied_rule_id = isset( $final_pricing_data['last_applied_rule_id'] ) ? $final_pricing_data['last_applied_rule_id'] : 0;
			
			// Helper function to get rule type icon
			$get_rule_icon = function( $rule_type ) {
				$rule_type_icons = array(
					'discount_percentage'      => 'chart-pie',
					'discount_amount'          => 'money-alt',
					'raise_price'             => 'arrow-up-alt',
					'fixed_price'             => 'admin-settings',
					'bogo'                    => 'plus',
					'cart_discount_percentage' => 'cart',
					'cart_discount_amount'     => 'money-alt',
					'free_shipping'           => 'cart',
					'min_order_qty'           => 'arrow-down',
					'max_order_qty'           => 'arrow-up',
					'min_order_value'         => 'money',
					'max_order_value'         => 'money',
					'required_multiple'       => 'admin-multisite',
				);
				return isset( $rule_type_icons[ $rule_type ] ) ? $rule_type_icons[ $rule_type ] : 'admin-generic';
			};
			
			// Get product data safely
			$product_name = $product->get_name() ? $product->get_name() : 'No name';
			$product_sku = $product->get_sku() ? $product->get_sku() : 'No SKU';
			// Base Price column should ALWAYS show original WooCommerce price, which we fetched into $product_regular_price
			
			?>
			<tr data-product-id="<?php echo esc_attr( $product_id ); ?>">
				<td><?php echo esc_html( $product_name ); ?></td>
				<td><?php echo esc_html( $product_sku ); ?></td>
				<td>
					<?php
					$stock_status = $product->get_stock_status();
					$stock_class = 'stock-' . $stock_status;
					$stock_text = '';
					
					switch ( $stock_status ) {
						case 'instock':
							$stock_text = __( 'In Stock', 'b2b-sales-kit' );
							if ( $product->get_manage_stock() && $product->get_stock_quantity() !== null ) {
								$stock_text .= ' (' . $product->get_stock_quantity() . ')';
							}
							break;
						case 'outofstock':
							$stock_text = __( 'Out of Stock', 'b2b-sales-kit' );
							break;
						case 'onbackorder':
							$stock_text = __( 'On Backorder', 'b2b-sales-kit' );
							break;
						default:
							$stock_text = __( 'Unknown', 'b2b-sales-kit' );
							break;
					}
					?>
					<span class="stock-status <?php echo esc_attr( $stock_class ); ?>">
						<?php echo esc_html( $stock_text ); ?>
					</span>
				</td>
				<td><?php echo wc_price( $product_regular_price ); ?></td>
			<td>
				<div class="price-input-wrapper">
					<input type="text" 
						   class="b2bsk-price-input regular-price wc_input_price <?php echo $group_regular_price_active ? 'has-manual-price' : ''; ?><?php echo $has_rule_modifications && !empty($final_regular_price) && !$group_regular_price_active ? ' has-rules' : ''; ?>" 
						   data-product-id="<?php echo esc_attr( $product_id ); ?>"
						   data-group-id="<?php echo esc_attr( $group_id ); ?>"
						   data-base-price="<?php echo esc_attr( $base_regular_price ); ?>"
						   value="<?php echo esc_attr( $final_regular_price ); ?>" 
						   placeholder="<?php echo esc_attr( $product_regular_price ); ?>"
						   title="<?php 
							   if ( $group_regular_price_active ) {
								   esc_attr_e( 'Group price set - edit to change group pricing', 'b2b-sales-kit' );
							   } elseif ( $has_rule_modifications ) {
								   esc_attr_e( 'Final price after rules applied - edit to set manual override', 'b2b-sales-kit' );
							   } elseif ( 'b2c' === $group_id ) {
								   esc_attr_e( 'Edit standard WooCommerce regular price', 'b2b-sales-kit' );
							   } else {
								   esc_attr_e( 'Edit group-specific regular price', 'b2b-sales-kit' );
							   }
							   ?>">
					<?php if ( $group_regular_price_active ) : ?>
						<span class="price-help-icon dashicons dashicons-editor-help" 
							  title="<?php esc_attr_e( 'Group pricing: This price has been manually set for this customer group and overrides all other pricing rules.', 'b2b-sales-kit' ); ?>"></span>
					<?php elseif ( $has_rule_modifications && !empty($final_regular_price) ) : 
						$rule_icon = $last_applied_rule_type ? $get_rule_icon( $last_applied_rule_type ) : 'admin-generic';
						$rule_title = $last_applied_rule_type ? 
							sprintf( __( 'Rule-based: This price is calculated by a %s rule', 'b2b-sales-kit' ), 
								str_replace( '_', ' ', $last_applied_rule_type ) ) :
							__( 'Rule-based: This price is calculated by dynamic pricing rules', 'b2b-sales-kit' );
					?>
						<span class="price-info-icon dashicons dashicons-<?php echo esc_attr( $rule_icon ); ?>" 
							  title="<?php echo esc_attr( $rule_title ); ?>"></span>
					<?php endif; ?>
				</div>
			</td>
			<td>
				<div class="price-input-wrapper">
					<input type="text" 
						   class="b2bsk-price-input sale-price wc_input_price <?php echo $group_sale_price_active ? 'has-manual-price' : ''; ?><?php echo $has_rule_modifications && !empty($final_sale_price) && !$group_sale_price_active ? ' has-rules' : ''; ?>" 
						   data-product-id="<?php echo esc_attr( $product_id ); ?>"
						   data-group-id="<?php echo esc_attr( $group_id ); ?>"
						   data-base-price="<?php echo esc_attr( $base_sale_price ); ?>"
						   value="<?php echo esc_attr( $final_sale_price ); ?>" 
						   placeholder="<?php echo esc_attr( $product->get_sale_price() ? $product->get_sale_price() : '' ); ?>"
						   title="<?php 
							   if ( $group_sale_price_active ) {
								   esc_attr_e( 'Group sale price set - edit to change group pricing', 'b2b-sales-kit' );
							   } elseif ( $has_rule_modifications ) {
								   esc_attr_e( 'Final price after rules applied - edit to set manual override', 'b2b-sales-kit' );
							   } elseif ( 'b2c' === $group_id ) {
								   esc_attr_e( 'Edit standard WooCommerce sale price', 'b2b-sales-kit' );
							   } else {
								   esc_attr_e( 'Edit group-specific sale price', 'b2b-sales-kit' );
							   }
							   ?>">
					<?php if ( $group_sale_price_active ) : ?>
						<span class="price-help-icon dashicons dashicons-editor-help" 
							  title="<?php esc_attr_e( 'Group sale pricing: This sale price has been manually set for this customer group and overrides all other pricing rules.', 'b2b-sales-kit' ); ?>"></span>
					<?php elseif ( $has_rule_modifications && !empty($final_sale_price) ) : 
						$rule_icon = $last_applied_rule_type ? $get_rule_icon( $last_applied_rule_type ) : 'admin-generic';
						$rule_title = $last_applied_rule_type ? 
							sprintf( __( 'Rule-based: This price is calculated by a %s rule', 'b2b-sales-kit' ), 
								str_replace( '_', ' ', $last_applied_rule_type ) ) :
							__( 'Rule-based: This price is calculated by dynamic pricing rules', 'b2b-sales-kit' );
					?>
						<span class="price-info-icon dashicons dashicons-<?php echo esc_attr( $rule_icon ); ?>" 
							  title="<?php echo esc_attr( $rule_title ); ?>"></span>
					<?php endif; ?>
				</div>
			</td>
			<td>
				<div class="product-actions">
					<button type="button" 
							class="button button-small inspect-price" 
							data-product-id="<?php echo esc_attr( $product_id ); ?>"
							title="<?php esc_attr_e( 'View price calculation details', 'b2b-sales-kit' ); ?>">
						<span class="dashicons dashicons-visibility"></span>
						<?php esc_html_e( 'Details', 'b2b-sales-kit' ); ?>
					</button>
					<a href="<?php echo esc_url( get_edit_post_link( $product_id ) ); ?>" 
					   class="button button-small" 
					   target="_blank"
					   title="<?php esc_attr_e( 'Edit product in new tab', 'b2b-sales-kit' ); ?>">
						<span class="dashicons dashicons-edit"></span>
						<?php esc_html_e( 'Edit', 'b2b-sales-kit' ); ?>
					</a>
				</div>
			</td>
		</tr>
		<?php
		} catch ( Exception $e ) {
			// Log the error and display a safe row
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2BSK Command Center: Error rendering product ' . ( $product ? $product->get_id() : 'unknown' ) . ': ' . $e->getMessage() );
			}
			?>
			<tr>
				<td colspan="6" style="color: #d63384;">Error loading product <?php echo $product ? esc_html( $product->get_id() ) : 'unknown'; ?></td>
			</tr>
			<?php
		}
	}

	/**
	 * Render dashboard tab content.
	 *
	 * @param int $group_id Group ID.
	 */
	public function render_dashboard_tab( $group_id ) {
		// Use unified dashboard interface for both B2B and B2C groups
		$this->render_unified_dashboard_tab( $group_id );
	}
	
	/**
	 * Render unified dashboard tab for both B2B and B2C groups.
	 *
	 * @param string|int $group_id Group ID ('b2c' for B2C, numeric for B2B)
	 */
	private function render_unified_dashboard_tab( $group_id ) {
		if ( 'b2c' === $group_id ) {
			$this->render_unified_b2c_dashboard();
			return;
		}
		
		// Calculate actual member count from database
		$member_count = $this->get_group_member_count( $group_id );
		$recent_members = $this->get_recent_group_members( $group_id, 5 );
		
		?>
		<div class="b2bsk-content-collection">
				<!-- Group Statistics Widget -->
				<div class="b2bsk-widget card-style">
					<h3><?php esc_html_e( 'Group Statistics', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<div class="stat-grid">
							<div class="stat-item">
								<span class="stat-number"><?php echo esc_html( $member_count ); ?></span>
								<span class="stat-label"><?php esc_html_e( 'Total Members', 'b2b-sales-kit' ); ?></span>
							</div>
							<?php
							$group_stats = $this->get_group_statistics( $group_id );
							?>
							<div class="stat-item">
								<span class="stat-number"><?php echo esc_html( $group_stats['total_orders'] ); ?></span>
								<span class="stat-label"><?php esc_html_e( 'Total Orders', 'b2b-sales-kit' ); ?></span>
							</div>
							<div class="stat-item">
								<span class="stat-number"><?php echo wp_kses_post( wc_price( $group_stats['total_spent'] ) ); ?></span>
								<span class="stat-label"><?php esc_html_e( 'Total Spent', 'b2b-sales-kit' ); ?></span>
							</div>
							<div class="stat-item">
								<span class="stat-number"><?php echo esc_html( $group_stats['custom_prices'] ); ?></span>
								<span class="stat-label"><?php esc_html_e( 'Custom Prices', 'b2b-sales-kit' ); ?></span>
							</div>
						</div>
					</div>
				</div>

				<!-- Quick Actions Widget -->
				<div class="b2bsk-widget card-style">
					<h3><?php esc_html_e( 'Quick Actions', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<div class="quick-actions">
							<a href="#pricing" class="button button-secondary quick-action-btn">
								<span class="dashicons dashicons-tag"></span>
								<?php esc_html_e( 'Manage Pricing', 'b2b-sales-kit' ); ?>
							</a>
							<a href="#visibility" class="button button-secondary quick-action-btn">
								<span class="dashicons dashicons-visibility"></span>
								<?php esc_html_e( 'Catalog Visibility', 'b2b-sales-kit' ); ?>
							</a>
							<a href="#offers" class="button button-secondary quick-action-btn">
								<span class="dashicons dashicons-megaphone"></span>
								<?php esc_html_e( 'Create Offer', 'b2b-sales-kit' ); ?>
							</a>
							<a href="#shop_as" class="button button-primary quick-action-btn">
								<span class="dashicons dashicons-visibility"></span>
								<?php esc_html_e( 'Shop As Group', 'b2b-sales-kit' ); ?>
							</a>
						</div>
					</div>
				</div>

				<!-- Recent Members Widget -->
				<?php if ( $member_count > 0 && ! empty( $recent_members ) ) : ?>
				<div class="b2bsk-widget card-style">
					<h3><?php esc_html_e( 'Recent Members', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<div class="recent-members">
							<ul>
								<?php foreach ( $recent_members as $member ) : ?>
								<li>
									<div class="member-info">
										<a href="<?php echo esc_url( get_edit_user_link( $member->ID ) ); ?>" class="member-name">
											<?php echo esc_html( $member->display_name ); ?>
										</a>
										<span class="user-email"><?php echo esc_html( $member->user_email ); ?></span>
										<span class="member-since"><?php echo esc_html( sprintf( __( 'Member since %s', 'b2b-sales-kit' ), date( 'M Y', strtotime( $member->user_registered ) ) ) ); ?></span>
									</div>
								</li>
								<?php endforeach; ?>
							</ul>
							<?php if ( $member_count > 5 ) : ?>
							<div class="widget-footer">
								<a href="<?php echo esc_url( admin_url( 'users.php?meta_key=_b2bsk_group_id&meta_value=' . $group_id ) ); ?>" class="view-all-link">
									<?php echo esc_html( sprintf( __( 'View all %d members →', 'b2b-sales-kit' ), $member_count ) ); ?>
								</a>
							</div>
							<?php endif; ?>
						</div>
					</div>
				</div>
				<?php endif; ?>

				<!-- Recent Activity Widget -->
				<div class="b2bsk-widget card-style">
					<h3><?php esc_html_e( 'Recent Activity', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<?php $recent_activity = $this->get_recent_group_activity( $group_id, 5 ); ?>
						<?php if ( ! empty( $recent_activity ) ) : ?>
						<div class="recent-activity">
							<ul>
								<?php foreach ( $recent_activity as $activity ) : ?>
								<li class="activity-item activity-<?php echo esc_attr( $activity['type'] ); ?>">
									<div class="activity-content">
										<span class="activity-text"><?php echo wp_kses_post( $activity['text'] ); ?></span>
										<span class="activity-time"><?php echo esc_html( $activity['time'] ); ?></span>
									</div>
								</li>
								<?php endforeach; ?>
							</ul>
						</div>
						<?php else : ?>
						<p class="no-activity"><?php esc_html_e( 'No recent activity for this group.', 'b2b-sales-kit' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			
			<?php
			// Allow other modules to add dashboard widgets
			do_action( 'b2bsk_command_center_dashboard_widgets', $group_id );
			?>
		</div>
		<?php
	}

	/**
	 * Render members tab content.
	 *
	 * @param int $group_id Group ID.
	 */
	public function render_members_tab( $group_id ) {
		// Include the list table class
		if ( ! class_exists( 'B2BSalesKit\Modules\Groups\Admin\B2BSK_Group_Members_List_Table' ) ) {
			require_once dirname( __FILE__ ) . '/class-b2bsk-group-members-list-table.php';
		}

		// Check if this is B2C group
		$is_b2c = \B2BSalesKit\Core\B2BSK_Group_Provider::is_b2c_group( $group_id );
		
		if ( $is_b2c ) {
			$group_name = __( 'Retail Customers', 'b2b-sales-kit' );
			$group_description = __( 'Manage retail customers who are not assigned to any B2B group. You can view customer information and move customers to B2B groups as needed.', 'b2b-sales-kit' );
		} else {
			$group = get_post( $group_id );
			$group_name = $group ? $group->post_title : __( 'Unknown Group', 'b2b-sales-kit' );
			$group_description = sprintf(
				/* translators: %s: group name */
				esc_html__( 'Manage members for the %s group. You can add new members, remove existing ones, and view detailed member information.', 'b2b-sales-kit' ),
				'<strong>' . esc_html( $group_name ) . '</strong>'
			);
		}

		$list_table = new \B2BSalesKit\Modules\Groups\Admin\B2BSK_Group_Members_List_Table( $group_id, $is_b2c );
		?>
		<div class="b2bsk-content-widget">
			<div class="content-header">
				<h3><?php echo $is_b2c ? esc_html__( 'Retail Customers', 'b2b-sales-kit' ) : esc_html__( 'Group Members', 'b2b-sales-kit' ); ?></h3>
				<p><?php echo wp_kses_post( $group_description ); ?></p>
			</div>
			
			<div class="content-body">
				<?php if ( ! $is_b2c ) : ?>
				<div class="members-section">
					<h4><?php esc_html_e( 'Add New Members', 'b2b-sales-kit' ); ?></h4>
				<div class="add-member-form">
					<div class="form-field">
						<label for="add-member-search"><?php esc_html_e( 'Search Users', 'b2b-sales-kit' ); ?></label>
						<select id="add-member-search" class="add-member-select" style="width: 100%; max-width: 400px;" data-placeholder="<?php esc_attr_e( 'Search for users to add...', 'b2b-sales-kit' ); ?>">
							<option value=""><?php esc_html_e( 'Start typing to search users...', 'b2b-sales-kit' ); ?></option>
						</select>
						<p class="description">
							<?php esc_html_e( 'Search by name, email, or username. Users can be B2B or B2C - adding them here will convert them to B2B and assign them to this group.', 'b2b-sales-kit' ); ?>
						</p>
					</div>
					<div class="form-actions">
						<button type="button" id="add-member-btn" class="button button-primary" disabled>
							<span class="dashicons dashicons-plus-alt"></span>
							<?php esc_html_e( 'Add to Group', 'b2b-sales-kit' ); ?>
						</button>
						<button type="button" id="bulk-add-members-btn" class="button button-secondary" style="display:none;">
							<span class="dashicons dashicons-groups"></span>
							<?php esc_html_e( 'Bulk Add Selected', 'b2b-sales-kit' ); ?>
						</button>
					</div>
				</div>
				</div>
				<?php endif; ?>

				<div class="members-section">
					<h4><?php echo $is_b2c ? esc_html__( 'Retail Customers', 'b2b-sales-kit' ) : esc_html__( 'Current Members', 'b2b-sales-kit' ); ?></h4>
					
					<div class="members-controls">
						<div class="members-filters">
							<input type="search" id="members-search" placeholder="<?php esc_attr_e( 'Search members...', 'b2b-sales-kit' ); ?>" />
							<button type="button" id="members-filter-btn" class="button button-secondary"><?php esc_html_e( 'Search', 'b2b-sales-kit' ); ?></button>
						</div>
					</div>
					
					<div class="members-list-container">
						<div class="tablenav top">
							<div class="alignleft actions bulkactions">
								<label for="bulk-action-selector-top" class="screen-reader-text"><?php esc_html_e( 'Select bulk action', 'b2b-sales-kit' ); ?></label>
								<select name="action" id="bulk-action-selector-top">
									<option value="-1"><?php esc_html_e( 'Bulk Actions', 'b2b-sales-kit' ); ?></option>
									<?php if ( $is_b2c ) : ?>
										<option value="move_to_b2b"><?php esc_html_e( 'Move to B2B Group', 'b2b-sales-kit' ); ?></option>
									<?php else : ?>
										<option value="remove_from_group"><?php esc_html_e( 'Remove from Group', 'b2b-sales-kit' ); ?></option>
									<?php endif; ?>
								</select>
								<?php if ( $is_b2c ) : ?>
								<select name="target_group" id="target-group-selector" style="display:none;">
									<option value=""><?php esc_html_e( 'Select B2B Group...', 'b2b-sales-kit' ); ?></option>
									<?php
									$b2b_groups = \B2BSalesKit\Core\B2BSK_Group_Provider::get_groups_for_options( false );
									foreach ( $b2b_groups as $group_id_option => $group_name_option ) :
									?>
										<option value="<?php echo esc_attr( $group_id_option ); ?>"><?php echo esc_html( $group_name_option ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php endif; ?>
								<input type="submit" id="doaction" class="button action" value="<?php esc_attr_e( 'Apply', 'b2b-sales-kit' ); ?>">
							</div>
							<br class="clear">
						</div>
						<table class="wp-list-table widefat fixed striped members-table">
							<thead>
								<tr>
									<td id="cb" class="manage-column column-cb check-column">
										<input id="cb-select-all-1" type="checkbox">
									</td>
									<th scope="col" id="name" class="manage-column column-name column-sortable">
										<a href="#" data-orderby="display_name">
											<span><?php esc_html_e( 'Customer Name', 'b2b-sales-kit' ); ?></span>
											<span class="sorting-indicator"></span>
										</a>
									</th>
									<th scope="col" id="email" class="manage-column column-email column-sortable">
										<a href="#" data-orderby="user_email">
											<span><?php esc_html_e( 'Email', 'b2b-sales-kit' ); ?></span>
											<span class="sorting-indicator"></span>
										</a>
									</th>
									<th scope="col" id="total_spent" class="manage-column column-total_spent column-sortable">
										<a href="#" data-orderby="total_spent">
											<span><?php esc_html_e( 'Total Spent', 'b2b-sales-kit' ); ?></span>
											<span class="sorting-indicator"></span>
										</a>
									</th>
									<th scope="col" id="orders" class="manage-column column-orders column-sortable">
										<a href="#" data-orderby="order_count">
											<span><?php esc_html_e( 'Orders', 'b2b-sales-kit' ); ?></span>
											<span class="sorting-indicator"></span>
										</a>
									</th>
									<th scope="col" id="last_active" class="manage-column column-last_active column-sortable">
										<a href="#" data-orderby="last_active">
											<span><?php esc_html_e( 'Last Active', 'b2b-sales-kit' ); ?></span>
											<span class="sorting-indicator"></span>
										</a>
									</th>
									<th scope="col" id="date_added" class="manage-column column-date_added column-sortable">
										<a href="#" data-orderby="date_added">
											<span><?php esc_html_e( 'Date Added', 'b2b-sales-kit' ); ?></span>
											<span class="sorting-indicator"></span>
										</a>
									</th>
								</tr>
							</thead>
							<tbody>
								<tr>
									<td colspan="7" class="loading"><?php esc_html_e( 'Loading members...', 'b2b-sales-kit' ); ?></td>
								</tr>
							</tbody>
						</table>
						
						<div class="tablenav bottom">
							<div class="alignleft actions bulkactions">
								<select name="action2" id="bulk-action-selector-bottom">
									<option value="-1"><?php esc_html_e( 'Bulk Actions', 'b2b-sales-kit' ); ?></option>
									<?php if ( $is_b2c ) : ?>
										<option value="move_to_b2b"><?php esc_html_e( 'Move to B2B Group', 'b2b-sales-kit' ); ?></option>
									<?php else : ?>
										<option value="remove_from_group"><?php esc_html_e( 'Remove from Group', 'b2b-sales-kit' ); ?></option>
									<?php endif; ?>
								</select>
								<?php if ( $is_b2c ) : ?>
								<select name="target_group2" id="target-group-selector-bottom" style="display:none;">
									<option value=""><?php esc_html_e( 'Select B2B Group...', 'b2b-sales-kit' ); ?></option>
									<?php
									$b2b_groups = \B2BSalesKit\Core\B2BSK_Group_Provider::get_groups_for_options( false );
									foreach ( $b2b_groups as $group_id_option => $group_name_option ) :
									?>
										<option value="<?php echo esc_attr( $group_id_option ); ?>"><?php echo esc_html( $group_name_option ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php endif; ?>
								<input type="submit" id="doaction2" class="button action" value="<?php esc_attr_e( 'Apply', 'b2b-sales-kit' ); ?>">
							</div>
							<div class="tablenav-pages">
								<span class="displaying-num"></span>
								<span class="pagination-links members-pagination"></span>
							</div>
						</div>
					</div>
				</div>

				<!-- Status Messages -->
				<div id="members-messages" class="notice" style="display:none;">
					<p></p>
				</div>
			</div>
		</div>

		<script type="text/javascript">
		jQuery(document).ready(function($) {
			var groupId = <?php echo absint( $group_id ); ?>;
			var isLoading = false;
			var selectMethod = 'select2'; // Default to select2

			// Initialize user search select (works with both select2 and selectWoo)
			if (typeof $.fn.selectWoo !== 'undefined' || typeof $.fn.select2 !== 'undefined') {
				selectMethod = typeof $.fn.selectWoo !== 'undefined' ? 'selectWoo' : 'select2';
				$('#add-member-search')[selectMethod]({
					placeholder: '<?php esc_js( _e( 'Search for users to add...', 'b2b-sales-kit' ) ); ?>',
					allowClear: true,
					width: '100%',
					minimumInputLength: 2, // Require at least 2 characters
					ajax: {
						url: ajaxurl,
						dataType: 'json',
						delay: 250,
						type: 'POST',
						data: function (params) {
							return {
								action: 'b2bsk_command_center_action',
								sub_action: 'search_users',
								term: params.term || '',
								page: params.page || 1,
								security: b2bsk_command_center.nonces.command_center,
								nonce: b2bsk_command_center.nonces.search_users
							};
						},
						processResults: function (data, params) {
							params.page = params.page || 1;
							
							if (!data || !data.success) {
								console.error('Select2 AJAX Error:', data);
								return {
									results: [{
										id: '',
										text: data && data.data && data.data.message ? data.data.message : '<?php esc_js( _e( 'Error loading results', 'b2b-sales-kit' ) ); ?>',
										disabled: true
									}]
								};
							}
							
							return {
								results: data.data.results || [],
								pagination: data.data.pagination || { more: false }
							};
						},
						error: function(xhr, status, error) {
							console.error('Select2 AJAX Request Failed:', status, error);
							console.error('Response:', xhr.responseText);
						},
						cache: true
					},
					templateResult: function(user) {
						if (user.loading) return user.text;
						if (user.disabled) return user.text;
						
						var markup = '<div class="user-result">';
						markup += '<div class="user-name">' + user.name + '</div>';
						markup += '<div class="user-email">' + user.email + '</div>';
						if (user.current_group) {
							markup += '<div class="user-group">Current group: ' + user.current_group + '</div>';
						}
						markup += '</div>';
						
						return $(markup);
					},
					templateSelection: function(user) {
						return user.name || user.text;
					}
				});

				// Enable add button when user is selected
				$('#add-member-search').on(selectMethod + ':select', function (e) {
					console.log('User selected:', e.params.data);
					$('#add-member-btn').prop('disabled', false);
				});

				$('#add-member-search').on(selectMethod + ':unselect ' + selectMethod + ':clear', function (e) {
					console.log('User unselected/cleared');
					$('#add-member-btn').prop('disabled', true);
				});

				// Also listen for change events as fallback
				$('#add-member-search').on('change', function() {
					var hasSelection = $(this).val() && $(this).val().length > 0;
					console.log('Select change event:', hasSelection, $(this).val());
					$('#add-member-btn').prop('disabled', !hasSelection);
				});
			}

			// Add member functionality
			$('#add-member-btn').on('click', function() {
				var selectedValue = $('#add-member-search').val();
				var selectedData = $('#add-member-search')[selectMethod]('data');
				var selectedUser = selectedData && selectedData.length > 0 ? selectedData[0] : null;
				
				console.log('Add button clicked - Value:', selectedValue, 'Data:', selectedData, 'User:', selectedUser);
				
				// Try to get user ID from value if data object doesn't work
				var userId = null;
				if (selectedUser && selectedUser.id) {
					userId = selectedUser.id;
				} else if (selectedValue) {
					userId = selectedValue;
				}
				
				if (!userId) {
					showMessage('<?php esc_js( _e( 'Please select a user to add', 'b2b-sales-kit' ) ); ?>', 'error');
					return;
				}

				if (isLoading) return;
				isLoading = true;

				$(this).prop('disabled', true).find('.dashicons').addClass('spin');

				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'b2bsk_command_center_action',
						sub_action: 'add_group_member',
						group_id: groupId,
						user_id: userId,
						security: b2bsk_command_center.nonces.command_center,
						nonce: b2bsk_command_center.nonces.add_group_member
					},
					success: function(response) {
						if (response.success) {
							showMessage(response.data.message, 'success');
							// Clear the select2/selectWoo selection
							$('#add-member-search').val(null).trigger('change');
							if (typeof $('#add-member-search')[selectMethod] === 'function') {
								$('#add-member-search')[selectMethod]('val', null);
							}
							// Refresh the members list
							if (typeof B2BSKCommandCenter !== 'undefined' && B2BSKCommandCenter.loadMembersData) {
								B2BSKCommandCenter.loadMembersData();
							}
						} else {
							showMessage(response.data.message, 'error');
						}
					},
					error: function() {
						showMessage('<?php esc_js( _e( 'An error occurred while adding the member', 'b2b-sales-kit' ) ); ?>', 'error');
					},
					complete: function() {
						isLoading = false;
						$('#add-member-btn').prop('disabled', true).find('.dashicons').removeClass('spin');
					}
				});
			});

			// Load members table data
			function loadMembersTable(page = 1, search = '', orderby = 'display_name', order = 'ASC') {
				$('#the-list').html('<tr class="no-items"><td colspan="7" class="colspanchange"><span class="loading"><?php esc_js( _e( 'Loading members...', 'b2b-sales-kit' ) ); ?></span></td></tr>');

				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'b2bsk_command_center_action',
						sub_action: 'get_group_members',
						group_id: groupId,
						page: page,
						search: search,
						orderby: orderby,
						order: order,
						security: b2bsk_command_center.nonces.command_center,
						nonce: b2bsk_command_center.nonces.get_group_members
					},
					success: function(response) {
						if (response.success) {
							$('#the-list').html(response.data.html);
							updatePagination(response.data.pagination);
						} else {
							$('#the-list').html('<tr class="no-items"><td colspan="7" class="colspanchange">' + response.data.message + '</td></tr>');
						}
					},
					error: function() {
						$('#the-list').html('<tr class="no-items"><td colspan="7" class="colspanchange"><?php esc_js( _e( 'Error loading members', 'b2b-sales-kit' ) ); ?></td></tr>');
					}
				});
			}

			// Update pagination
			function updatePagination(pagination) {
				var paginationHtml = '';
				if (pagination.total_pages > 1) {
					paginationHtml += '<span class="displaying-num">' + pagination.total_members + ' items</span>';
					
					if (pagination.current_page > 1) {
						paginationHtml += '<a class="first-page button" href="#" data-page="1">‹‹</a>';
						paginationHtml += '<a class="prev-page button" href="#" data-page="' + (pagination.current_page - 1) + '">‹</a>';
					}
					
					paginationHtml += '<span class="paging-input">';
					paginationHtml += '<span class="tablenav-paging-text">';
					paginationHtml += pagination.current_page + ' of <span class="total-pages">' + pagination.total_pages + '</span>';
					paginationHtml += '</span>';
					paginationHtml += '</span>';
					
					if (pagination.current_page < pagination.total_pages) {
						paginationHtml += '<a class="next-page button" href="#" data-page="' + (pagination.current_page + 1) + '">›</a>';
						paginationHtml += '<a class="last-page button" href="#" data-page="' + pagination.total_pages + '">››</a>';
					}
				}
				$('#members-pagination').html(paginationHtml);
			}

			// Handle pagination clicks
			$(document).on('click', '#members-pagination a', function(e) {
				e.preventDefault();
				var page = $(this).data('page');
				if (page) {
					if (typeof B2BSKCommandCenter !== 'undefined' && B2BSKCommandCenter.loadMembersData) {
					B2BSKCommandCenter.loadMembersData(page);
				}
				}
			});

			// Handle member search
			$('#member-search-btn').on('click', function() {
				var search = $('#member-search').val();
				if (typeof B2BSKCommandCenter !== 'undefined' && B2BSKCommandCenter.loadMembersData) {
					B2BSKCommandCenter.loadMembersData(1, 'display_name', 'asc');
				}
			});

			$('#member-search').on('keypress', function(e) {
				if (e.which === 13) {
					var search = $(this).val();
					if (typeof B2BSKCommandCenter !== 'undefined' && B2BSKCommandCenter.loadMembersData) {
					B2BSKCommandCenter.loadMembersData(1, 'display_name', 'asc');
				}
				}
			});

			// Handle remove member
			$(document).on('click', '.remove-member', function(e) {
				e.preventDefault();
				var userId = $(this).data('user-id');
				var userName = $(this).closest('tr').find('.column-name a').text();
				
				if (!confirm('<?php esc_js( _e( 'Are you sure you want to remove this member from the group?', 'b2b-sales-kit' ) ); ?>')) {
					return;
				}

				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'b2bsk_command_center_action',
						sub_action: 'remove_group_members',
						group_id: groupId,
						user_ids: [userId],
						security: b2bsk_command_center.nonces.command_center,
						nonce: b2bsk_command_center.nonces.remove_group_members
					},
					success: function(response) {
						if (response.success) {
							showMessage(response.data.message, 'success');
							// Refresh the members list
							if (typeof B2BSKCommandCenter !== 'undefined' && B2BSKCommandCenter.loadMembersData) {
								B2BSKCommandCenter.loadMembersData();
							}
						} else {
							showMessage(response.data.message, 'error');
						}
					},
					error: function() {
						showMessage('<?php esc_js( _e( 'An error occurred while removing the member', 'b2b-sales-kit' ) ); ?>', 'error');
					}
				});
			});

			// Handle select all checkbox
			$(document).on('change', '#cb-select-all-1, #cb-select-all-2', function() {
				var isChecked = $(this).prop('checked');
				$('input[name="member[]"]').prop('checked', isChecked);
				
				// Sync both select all checkboxes (top and bottom)
				$('#cb-select-all-1, #cb-select-all-2').prop('checked', isChecked);
			});
			
			// Handle individual checkbox changes to update select all state
			$(document).on('change', 'input[name="member[]"]', function() {
				var totalCheckboxes = $('input[name="member[]"]').length;
				var checkedCheckboxes = $('input[name="member[]"]:checked').length;
				
				// Update select all checkboxes based on individual selections
				var allChecked = totalCheckboxes > 0 && totalCheckboxes === checkedCheckboxes;
				$('#cb-select-all-1, #cb-select-all-2').prop('checked', allChecked);
			});

			// Handle bulk actions
			$('#doaction').on('click', function(e) {
				var action = $('#bulk-action-selector-top').val();
				if (action === 'remove_from_group') {
					e.preventDefault();
					
					var selectedMembers = [];
					$('input[name="member[]"]:checked').each(function() {
						selectedMembers.push($(this).val());
					});
					
					if (selectedMembers.length === 0) {
						showMessage('<?php esc_js( _e( 'Please select members to remove', 'b2b-sales-kit' ) ); ?>', 'error');
						return;
					}
					
					if (!confirm('<?php esc_js( _e( 'Are you sure you want to remove the selected members from the group?', 'b2b-sales-kit' ) ); ?>')) {
						return;
					}

					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'b2bsk_command_center_action',
							sub_action: 'remove_group_members',
							group_id: groupId,
							user_ids: selectedMembers,
							security: b2bsk_command_center.nonces.command_center,
							nonce: b2bsk_command_center.nonces.remove_group_members
						},
						success: function(response) {
							if (response.success) {
								showMessage(response.data.message, 'success');
								// Refresh the members list
							if (typeof B2BSKCommandCenter !== 'undefined' && B2BSKCommandCenter.loadMembersData) {
								B2BSKCommandCenter.loadMembersData();
							}
							} else {
								showMessage(response.data.message, 'error');
							}
						},
						error: function() {
							showMessage('<?php esc_js( _e( 'An error occurred while removing members', 'b2b-sales-kit' ) ); ?>', 'error');
						}
					});
				}
			});

			// Show message function
			function showMessage(message, type) {
				var $notice = $('#members-messages');
				$notice.removeClass('notice-success notice-error notice-warning')
					   .addClass('notice-' + type)
					   .find('p').text(message);
				$notice.show();
				
				setTimeout(function() {
					$notice.fadeOut();
				}, 5000);
			}

			// Load initial data - handled by the main JavaScript when Members tab is activated
		});
		</script>
		<?php
	}

	/**
	 * Render settings tab content.
	 *
	 * @param int $group_id Group ID.
	 */
	public function render_settings_tab( $group_id ) {
		// Check if this is B2C group
		$is_b2c = \B2BSalesKit\Core\B2BSK_Group_Provider::is_b2c_group( $group_id );
		
		if ( $is_b2c ) {
			$group_name = __( 'Retail Customers', 'b2b-sales-kit' );
			$group_description = __( 'Configure shipping methods, payment methods, and other settings for retail customers.', 'b2b-sales-kit' );
		} else {
			$group = get_post( $group_id );
			if ( ! $group ) {
				return;
			}
			$group_name = $group->post_title;
			$group_description = __( 'Configure the basic settings and restrictions for this group.', 'b2b-sales-kit' );
		}

		// Get current shipping and payment methods
		$available_shipping_methods = array();
		$available_payment_gateways = array();

		if ( function_exists( 'WC' ) ) {
			// Get shipping methods
			$shipping_methods = WC()->shipping()->get_shipping_methods();
			foreach ( $shipping_methods as $method_id => $method ) {
				$available_shipping_methods[ $method_id ] = $method->get_method_title();
			}

			// Get payment gateways
			$payment_gateways = WC()->payment_gateways()->payment_gateways();
			foreach ( $payment_gateways as $gateway_id => $gateway ) {
				if ( $gateway->enabled === 'yes' ) {
					$available_payment_gateways[ $gateway_id ] = $gateway->get_title();
				}
			}
		}

		// Get current settings
		$group_shipping_methods = array();
		$group_payment_methods = array();

		foreach ( $available_shipping_methods as $method_id => $method_title ) {
			if ( $is_b2c ) {
				// For B2C, use options instead of post meta
				$enabled = get_option( 'b2bsk_b2c_shipping_method_' . $method_id, 'yes' );
			} else {
				$enabled = get_post_meta( $group_id, '_b2bsk_shipping_method_' . $method_id, true );
			}
			// 'yes' = enabled, 'no' = disabled, '' (empty/never set) = enabled for backward compat
			$group_shipping_methods[ $method_id ] = ( 'no' !== $enabled );
		}

		foreach ( $available_payment_gateways as $gateway_id => $gateway_title ) {
			if ( $is_b2c ) {
				// For B2C, use options instead of post meta
				$enabled = get_option( 'b2bsk_b2c_payment_method_' . $gateway_id, 'yes' );
			} else {
				$enabled = get_post_meta( $group_id, '_b2bsk_payment_method_' . $gateway_id, true );
			}
			// 'yes' = enabled, 'no' = disabled, '' (empty/never set) = enabled for backward compat
			$group_payment_methods[ $gateway_id ] = ( 'no' !== $enabled );
		}

		?>
		<div class="b2bsk-content-widget">
			<div class="content-header">
				<h3><?php echo $is_b2c ? esc_html__( 'Retail Customer Settings', 'b2b-sales-kit' ) : esc_html__( 'Group Settings', 'b2b-sales-kit' ); ?></h3>
				<p><?php echo esc_html( $group_description ); ?></p>
			</div>

			<div class="content-body">
				<?php if ( ! $is_b2c ) : ?>
				<!-- Basic Information Section - Only for B2B Groups -->
				<div class="settings-section">
					<h4><?php esc_html_e( 'Basic Information', 'b2b-sales-kit' ); ?></h4>
					
					<table class="form-table">
						<tr>
							<th scope="row">
								<label for="group-name"><?php esc_html_e( 'Group Name', 'b2b-sales-kit' ); ?></label>
							</th>
							<td>
								<div class="group-name-field">
									<input type="text" id="group-name" name="group_name" value="<?php echo esc_attr( $group->post_title ); ?>" class="regular-text" />
									<button type="button" id="update-group-name" class="button button-secondary">
										<?php esc_html_e( 'Update', 'b2b-sales-kit' ); ?>
									</button>
								</div>
								<p class="description"><?php esc_html_e( 'The display name for this customer group.', 'b2b-sales-kit' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="group-description"><?php esc_html_e( 'Group Description', 'b2b-sales-kit' ); ?></label>
							</th>
							<td>
								<div class="group-description-field">
									<textarea id="group-description" name="group_description" class="large-text" rows="4"><?php echo esc_textarea( $group->post_content ); ?></textarea>
									<button type="button" id="update-group-description" class="button button-secondary">
										<?php esc_html_e( 'Update', 'b2b-sales-kit' ); ?>
									</button>
								</div>
								<p class="description"><?php esc_html_e( 'Optional description for this group (for internal reference).', 'b2b-sales-kit' ); ?></p>
							</td>
						</tr>
					</table>
				</div>
				<?php endif; ?>

				<!-- Shipping & Payment Methods Section -->
				<div class="settings-section">
					<h4><?php esc_html_e( 'Shipping & Payment Methods', 'b2b-sales-kit' ); ?></h4>
					<p class="section-description">
						<?php 
						if ( $is_b2c ) {
							esc_html_e( 'Control which shipping and payment methods are available to retail customers (both logged-in customers and guests). Unchecked methods will be hidden from all B2C customers.', 'b2b-sales-kit' );
						} else {
							esc_html_e( 'Control which shipping and payment methods are available to members of this group. Unchecked methods will be hidden from group members.', 'b2b-sales-kit' );
						}
						?>
					</p>

					<div class="methods-grid">
						<!-- Shipping Methods -->
						<div class="methods-column">
							<h5><?php esc_html_e( 'Shipping Methods', 'b2b-sales-kit' ); ?></h5>
							<?php if ( ! empty( $available_shipping_methods ) ) : ?>
								<div class="methods-list">
									<?php foreach ( $available_shipping_methods as $method_id => $method_title ) : ?>
									<label class="method-item">
										<input type="checkbox" 
											   name="shipping_methods[]" 
											   value="<?php echo esc_attr( $method_id ); ?>"
											   <?php checked( $group_shipping_methods[ $method_id ] ); ?> />
										<span class="method-title"><?php echo esc_html( $method_title ); ?></span>
									</label>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<p class="no-methods"><?php esc_html_e( 'No shipping methods available.', 'b2b-sales-kit' ); ?></p>
							<?php endif; ?>
						</div>

						<!-- Payment Methods -->
						<div class="methods-column">
							<h5><?php esc_html_e( 'Payment Methods', 'b2b-sales-kit' ); ?></h5>
							<?php if ( ! empty( $available_payment_gateways ) ) : ?>
								<div class="methods-list">
									<?php foreach ( $available_payment_gateways as $gateway_id => $gateway_title ) : ?>
									<label class="method-item">
										<input type="checkbox" 
											   name="payment_methods[]" 
											   value="<?php echo esc_attr( $gateway_id ); ?>"
											   <?php checked( $group_payment_methods[ $gateway_id ] ); ?> />
										<span class="method-title"><?php echo esc_html( $gateway_title ); ?></span>
									</label>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<p class="no-methods"><?php esc_html_e( 'No payment methods available.', 'b2b-sales-kit' ); ?></p>
							<?php endif; ?>
						</div>
					</div>

					<div class="methods-actions">
						<button type="button" id="save-group-methods" class="button button-primary">
							<span class="dashicons dashicons-yes"></span>
							<?php esc_html_e( 'Save Shipping & Payment Settings', 'b2b-sales-kit' ); ?>
						</button>
						<button type="button" id="select-all-methods" class="button button-secondary">
							<?php esc_html_e( 'Select All', 'b2b-sales-kit' ); ?>
						</button>
						<button type="button" id="deselect-all-methods" class="button button-secondary">
							<?php esc_html_e( 'Deselect All', 'b2b-sales-kit' ); ?>
						</button>
					</div>
				</div>

			</div>

			<!-- Status Messages -->
			<div id="settings-messages" class="notice" style="display:none;">
				<p></p>
			</div>
		</div>

		<script type="text/javascript">
		jQuery(document).ready(function($) {
			var groupId = <?php echo absint( $group_id ); ?>;

			// Update group name
			$('#update-group-name').on('click', function() {
				var newName = $('#group-name').val().trim();
				if (!newName) {
					showSettingsMessage('<?php esc_js( _e( 'Group name cannot be empty', 'b2b-sales-kit' ) ); ?>', 'error');
					return;
				}

				$(this).prop('disabled', true).text('<?php esc_js( _e( 'Updating...', 'b2b-sales-kit' ) ); ?>');

				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'b2bsk_command_center_action',
						sub_action: 'update_group_name',
						group_id: groupId,
						group_name: newName,
						security: b2bsk_command_center.nonces.command_center,
						nonce: b2bsk_command_center.nonces.update_group_name
					},
					success: function(response) {
						if (response.success) {
							showSettingsMessage(response.data.message, 'success');
							// Update page title
							$('.wp-heading-inline').text('<?php esc_js( _e( 'Command Center: ', 'b2b-sales-kit' ) ); ?>' + newName);
						} else {
							showSettingsMessage(response.data.message, 'error');
						}
					},
					error: function() {
						showSettingsMessage('<?php esc_js( _e( 'An error occurred while updating the group name', 'b2b-sales-kit' ) ); ?>', 'error');
					},
					complete: function() {
						$('#update-group-name').prop('disabled', false).text('<?php esc_js( _e( 'Update', 'b2b-sales-kit' ) ); ?>');
					}
				});
			});

			// Update group description
			$('#update-group-description').on('click', function() {
				var newDescription = $('#group-description').val();

				$(this).prop('disabled', true).text('<?php esc_js( _e( 'Updating...', 'b2b-sales-kit' ) ); ?>');

				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'b2bsk_command_center_action',
						sub_action: 'update_group_description',
						group_id: groupId,
						group_description: newDescription,
						security: b2bsk_command_center.nonces.command_center,
						nonce: b2bsk_command_center.nonces.update_group_description
					},
					success: function(response) {
						if (response.success) {
							showSettingsMessage(response.data.message, 'success');
						} else {
							showSettingsMessage(response.data.message, 'error');
						}
					},
					error: function() {
						showSettingsMessage('<?php esc_js( _e( 'An error occurred while updating the group description', 'b2b-sales-kit' ) ); ?>', 'error');
					},
					complete: function() {
						$('#update-group-description').prop('disabled', false).text('<?php esc_js( _e( 'Update', 'b2b-sales-kit' ) ); ?>');
					}
				});
			});

			// Save shipping and payment methods
			$('#save-group-methods').on('click', function() {
				var shippingMethods = [];
				var paymentMethods = [];

				$('input[name="shipping_methods[]"]:checked').each(function() {
					shippingMethods.push($(this).val());
				});

				$('input[name="payment_methods[]"]:checked').each(function() {
					paymentMethods.push($(this).val());
				});

				$(this).prop('disabled', true).find('.dashicons').addClass('spin');

				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'b2bsk_command_center_action',
						sub_action: 'update_group_methods',
						group_id: groupId,
						shipping_methods: shippingMethods,
						payment_methods: paymentMethods,
						security: b2bsk_command_center.nonces.command_center,
						nonce: b2bsk_command_center.nonces.update_group_methods
					},
					success: function(response) {
						if (response.success) {
							showSettingsMessage(response.data.message, 'success');
						} else {
							showSettingsMessage(response.data.message, 'error');
						}
					},
					error: function() {
						showSettingsMessage('<?php esc_js( _e( 'An error occurred while saving the methods', 'b2b-sales-kit' ) ); ?>', 'error');
					},
					complete: function() {
						$('#save-group-methods').prop('disabled', false).find('.dashicons').removeClass('spin');
					}
				});
			});

			// Select/Deselect all methods
			$('#select-all-methods').on('click', function() {
				$('input[name="shipping_methods[]"], input[name="payment_methods[]"]').prop('checked', true);
			});

			$('#deselect-all-methods').on('click', function() {
				$('input[name="shipping_methods[]"], input[name="payment_methods[]"]').prop('checked', false);
			});

			// Show message function
			function showSettingsMessage(message, type) {
				var $notice = $('#settings-messages');
				$notice.removeClass('notice-success notice-error notice-warning')
					   .addClass('notice-' + type)
					   .find('p').text(message);
				$notice.show();
				
				setTimeout(function() {
					$notice.fadeOut();
				}, 5000);
			}
		});
		</script>
		<?php
	}

	/**
	 * Render pricing tab content.
	 *
	 * @param int $group_id Group ID.
	 */
	public function render_pricing_tab( $group_id ) {
		// Use new pricing-manager module for unified pricing interface
		$pricing_module = b2bsk()->get_core()->get_module( 'pricing_manager' );
		
		if ( $pricing_module ) {
			// Determine context type
			$context_type = ( 'b2c' === $group_id ) ? 'b2c' : 'group';
			$pricing_module->render_interface( $context_type, $group_id );
		} else {
			// Fallback to legacy interface if module not available
			echo '<div class="notice notice-warning"><p>';
			esc_html_e( 'Pricing Manager module not available. Please ensure the module is properly loaded.', 'b2b-sales-kit' );
			echo '</p></div>';
			
			// Try to use old method as fallback
			if ( method_exists( $this, 'render_unified_pricing_tab' ) ) {
				$this->render_unified_pricing_tab( $group_id );
			}
		}
	}

	/**
	 * Render visibility tab content.
	 *
	 * @param int $group_id Group ID.
	 */
	public function render_visibility_tab( $group_id ) {
		// Use unified visibility interface for both B2B and B2C groups
		$this->render_unified_visibility_tab( $group_id );
	}
	
	/**
	 * Render unified visibility tab for both B2B and B2C groups.
	 *
	 * @param string|int $group_id Group ID ('b2c' for B2C, numeric for B2B)
	 */
	private function render_unified_visibility_tab( $group_id ) {
		// Check if visibility module is active
		$visibility_module = b2bsk()->get_core()->get_module( 'visibility' );
		if ( ! $visibility_module ) {
			?>
			<div class="b2bsk-content-widget">
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'The Visibility module is not active. Please activate it to manage product visibility.', 'b2b-sales-kit' ); ?></p>
				</div>
			</div>
			<?php
			return;
		}
		
		// Get group details
		if ( 'b2c' === $group_id ) {
			$group_name = __( 'B2C/Retail Customers', 'b2b-sales-kit' );
			$group_description = __( 'Manage which products are visible to B2C customers. Products moved to "Hidden" will be B2B-only and not visible to retail customers.', 'b2b-sales-kit' );
			$hidden_label = __( 'Hidden from B2C (B2B-Only)', 'b2b-sales-kit' );
			$visible_label = __( 'Visible to B2C Customers', 'b2b-sales-kit' );
		} else {
			$group = get_post( $group_id );
			$group_name = $group ? $group->post_title : __( 'Unknown Group', 'b2b-sales-kit' );
			$group_description = sprintf(
				/* translators: %s: group name */
				esc_html__( 'Control which products the %s group can see in your store. Changes are saved automatically.', 'b2b-sales-kit' ),
				'<strong>' . esc_html( $group_name ) . '</strong>'
			);
			$hidden_label = __( 'Hidden Products', 'b2b-sales-kit' );
			$visible_label = __( 'Visible Products', 'b2b-sales-kit' );
		}
		?>
		<div class="b2bsk-content-widget">
			<div class="content-header">
				<h3><?php echo esc_html( $group_name ); ?></h3>
				<p><?php echo $group_description; ?></p>
			</div>
			
			<div class="content-body">
				<div class="visibility-controls">
				<div class="tablenav top">
					<div class="alignleft actions">
						<input type="search" id="visibility-search" placeholder="<?php esc_attr_e( 'Search products by name or SKU...', 'b2b-sales-kit' ); ?>">
						<select id="visibility-category-filter">
							<option value=""><?php esc_html_e( 'All Categories', 'b2b-sales-kit' ); ?></option>
							<?php
							$categories = get_terms( array(
								'taxonomy' => 'product_cat',
								'hide_empty' => false,
							) );
							foreach ( $categories as $category ) {
								printf(
									'<option value="%d">%s</option>',
									esc_attr( $category->term_id ),
									esc_html( $category->name )
								);
							}
							?>
						</select>
						<button type="button" class="button" id="visibility-filter-btn"><?php esc_html_e( 'Filter', 'b2b-sales-kit' ); ?></button>
					</div>
				</div>

				<div class="dual-listbox-container">
					<div class="listbox-section">
						<h4><?php echo esc_html( $hidden_label ); ?></h4>
						<select id="hidden-products" class="dual-listbox" multiple size="15" data-group-id="<?php echo esc_attr( $group_id ); ?>">
							<option disabled><?php esc_html_e( 'Loading...', 'b2b-sales-kit' ); ?></option>
						</select>
						<div class="listbox-actions">
							<button type="button" class="button button-primary" id="add-to-visible">
								<?php 
								if ( 'b2c' === $group_id ) {
									esc_html_e( 'Make Visible to B2C →', 'b2b-sales-kit' );
								} else {
									esc_html_e( 'Add to Visible →', 'b2b-sales-kit' );
								}
								?>
							</button>
						</div>
					</div>

					<div class="listbox-section">
						<h4><?php echo esc_html( $visible_label ); ?></h4>
						<select id="visible-products" class="dual-listbox" multiple size="15" data-group-id="<?php echo esc_attr( $group_id ); ?>">
							<option disabled><?php esc_html_e( 'Loading...', 'b2b-sales-kit' ); ?></option>
						</select>
						<div class="listbox-actions">
							<button type="button" class="button" id="remove-from-visible">
								<?php 
								if ( 'b2c' === $group_id ) {
									esc_html_e( '← Hide from B2C (B2B-Only)', 'b2b-sales-kit' );
								} else {
									esc_html_e( '← Remove from Visible', 'b2b-sales-kit' );
								}
								?>
							</button>
						</div>
					</div>
				</div>

					<div class="visibility-status">
						<span id="visibility-status-message"><?php esc_html_e( 'Ready', 'b2b-sales-kit' ); ?></span>
						<span class="b2bsk-spinner" id="visibility-spinner" style="display:none;"></span>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render offers tab content.
	 *
	 * @param int $group_id Group ID.
	 */
	public function render_offers_tab( $group_id ) {
		// Use unified offers interface for both B2B and B2C groups
		$this->render_unified_offers_tab( $group_id );
	}
	
	/**
	 * Render unified offers & promotions tab for both B2B and B2C groups.
	 *
	 * @param string|int $group_id Group ID ('b2c' for B2C, numeric for B2B)
	 */
	private function render_unified_offers_tab( $group_id ) {
		// Check if offers module is active
		$offers_module = b2bsk()->get_core()->get_module( 'offers' );
		if ( ! $offers_module ) {
			?>
			<div class="b2bsk-content-widget">
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'The Offers module is not active. Please activate it to manage special offers.', 'b2b-sales-kit' ); ?></p>
				</div>
			</div>
			<?php
			return;
		}
		
		// Get group details
		if ( 'b2c' === $group_id ) {
			$group_name = __( 'B2C/Retail Customers', 'b2b-sales-kit' );
			$group_description = __( 'Manage offers and promotions for retail customers. This includes both B2BSK offers and WooCommerce promotions.', 'b2b-sales-kit' );
			$is_b2c = true;
		} else {
			$group = get_post( $group_id );
			$group_name = $group ? $group->post_title : __( 'Unknown Group', 'b2b-sales-kit' );
			$group_description = sprintf(
				/* translators: %s: group name */
				esc_html__( 'Manage special offers and promotions for the %s group. Create targeted deals and promotional campaigns.', 'b2b-sales-kit' ),
				'<strong>' . esc_html( $group_name ) . '</strong>'
			);
			$is_b2c = false;
		}
		?>
		<div class="b2bsk-content-widget">
			<div class="content-header">
				<h3><?php echo esc_html( $group_name ); ?> - <?php esc_html_e( 'Offers & Promotions', 'b2b-sales-kit' ); ?></h3>
				<p><?php echo $group_description; ?></p>
			</div>
			
			<div class="content-body">
				<div class="offers-actions">
					<?php if ( $is_b2c ) : ?>
						<div class="button-group">
							<button type="button" class="button button-primary dropdown-toggle" id="create-promotion-dropdown" aria-expanded="false">
								<span class="dashicons dashicons-plus-alt"></span>
								<?php esc_html_e( 'Create Promotion', 'b2b-sales-kit' ); ?>
								<span class="dashicons dashicons-arrow-down-alt2"></span>
							</button>
							<div class="promotion-dropdown-menu" id="promotion-dropdown-menu" style="display:none;">
								<a href="<?php echo esc_url( add_query_arg( array(
									'post_type' => 'b2bsk_offer',
									'target_group_id' => 'b2c',
								), admin_url( 'post-new.php' ) ) ); ?>" class="dropdown-item">
									<span class="dashicons dashicons-megaphone"></span>
									<?php esc_html_e( 'Create B2BSK Offer', 'b2b-sales-kit' ); ?>
									<small><?php esc_html_e( 'Announcements, welcome messages, content', 'b2b-sales-kit' ); ?></small>
								</a>
								<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=shop_coupon' ) ); ?>" class="dropdown-item">
									<span class="dashicons dashicons-tickets-alt"></span>
									<?php esc_html_e( 'Create WooCommerce Coupon', 'b2b-sales-kit' ); ?>
									<small><?php esc_html_e( 'Discount codes, percentage/fixed amounts', 'b2b-sales-kit' ); ?></small>
								</a>
							</div>
						</div>
					<?php else : ?>
						<a href="<?php echo esc_url( add_query_arg( array(
							'post_type' => 'b2bsk_offer',
							'target_group_id' => $group_id,
						), admin_url( 'post-new.php' ) ) ); ?>" class="button button-primary">
							<span class="dashicons dashicons-plus-alt"></span>
							<?php esc_html_e( 'Create New Offer for This Group', 'b2b-sales-kit' ); ?>
						</a>
					<?php endif; ?>
				</div>
				
				<div class="promotions-filters">
					<div class="tablenav top">
						<div class="alignleft actions">
							<select id="promotion-filter-type">
								<option value="all"><?php esc_html_e( 'All Promotions', 'b2b-sales-kit' ); ?></option>
								<option value="b2bsk_offers"><?php esc_html_e( 'B2BSK Offers', 'b2b-sales-kit' ); ?></option>
								<?php if ( $is_b2c ) : ?>
									<option value="woocommerce_coupons"><?php esc_html_e( 'WooCommerce Coupons', 'b2b-sales-kit' ); ?></option>
								<?php endif; ?>
							</select>
							<select id="promotion-filter-status">
								<option value="all"><?php esc_html_e( 'All Status', 'b2b-sales-kit' ); ?></option>
								<option value="active"><?php esc_html_e( 'Active', 'b2b-sales-kit' ); ?></option>
								<option value="scheduled"><?php esc_html_e( 'Scheduled', 'b2b-sales-kit' ); ?></option>
								<option value="expired"><?php esc_html_e( 'Expired', 'b2b-sales-kit' ); ?></option>
							</select>
							<button type="button" class="button" id="promotion-filter-btn"><?php esc_html_e( 'Filter', 'b2b-sales-kit' ); ?></button>
						</div>
					</div>
				</div>

				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Name/Title', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Type', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Summary/Discount', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
						</tr>
					</thead>
					<tbody id="promotions-list">
						<tr>
							<td colspan="5" class="loading"><?php esc_html_e( 'Loading promotions...', 'b2b-sales-kit' ); ?></td>
						</tr>
					</tbody>
				</table>

				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<span class="pagination-links" id="promotions-pagination"></span>
					</div>
				</div>
			</div>
		</div>
		
		<script type="text/javascript">
			jQuery(document).ready(function($) {
				var groupId = <?php echo wp_json_encode( $group_id ); ?>;
				var isB2C = <?php echo wp_json_encode( $is_b2c ); ?>;
				
				// Dropdown toggle functionality
				$('#create-promotion-dropdown').on('click', function(e) {
					e.preventDefault();
					var menu = $('#promotion-dropdown-menu');
					var isVisible = menu.is(':visible');
					
					if (isVisible) {
						menu.hide();
						$(this).removeClass('active').attr('aria-expanded', 'false');
					} else {
						menu.show();
						$(this).addClass('active').attr('aria-expanded', 'true');
					}
				});
				
				// Close dropdown when clicking outside
				$(document).on('click', function(e) {
					if (!$(e.target).closest('#create-promotion-dropdown, #promotion-dropdown-menu').length) {
						$('#promotion-dropdown-menu').hide();
						$('#create-promotion-dropdown').removeClass('active').attr('aria-expanded', 'false');
					}
				});
				
				// Filter functionality
				$('#promotion-filter-btn').on('click', function() {
					loadOffersData();
				});
				
				// Load initial offers data
				loadOffersData();
				
				function loadOffersData() {
					var filterType = $('#promotion-filter-type').val();
					var filterStatus = $('#promotion-filter-status').val();
					
					$('#promotions-list').html('<tr><td colspan="5" class="loading"><?php esc_js( _e( 'Loading promotions...', 'b2b-sales-kit' ) ); ?></td></tr>');
					
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						data: {
							action: 'b2bsk_command_center_action',
							sub_action: 'get_group_offers',
							group_id: groupId,
							filter_type: filterType,
							filter_status: filterStatus,
							nonce: b2bsk_command_center.nonces.get_group_offers,
							security: b2bsk_command_center.nonces.command_center
						},
						success: function(response) {
							if (response.success && response.data.offers) {
								renderOffersTable(response.data.offers);
							} else {
								$('#promotions-list').html('<tr><td colspan="5" class="no-items"><?php esc_js( _e( 'No promotions found', 'b2b-sales-kit' ) ); ?></td></tr>');
							}
						},
						error: function() {
							$('#promotions-list').html('<tr><td colspan="5" class="error"><?php esc_js( _e( 'Error loading promotions', 'b2b-sales-kit' ) ); ?></td></tr>');
						}
					});
				}
				
				function renderOffersTable(offers) {
					var html = '';
					
					if (offers.length === 0) {
						html = '<tr><td colspan="5" class="no-items"><?php esc_js( _e( 'No promotions found for the selected filters', 'b2b-sales-kit' ) ); ?></td></tr>';
					} else {
						$.each(offers, function(index, offer) {
							var statusClass = offer.status === 'publish' ? 'status-active' : 'status-draft';
							var statusText = offer.status === 'publish' ? '<?php esc_js( _e( 'Active', 'b2b-sales-kit' ) ); ?>' : '<?php esc_js( _e( 'Draft', 'b2b-sales-kit' ) ); ?>';
							
							var summary = '';
							if (offer.type === 'woocommerce_coupon' && offer.discount_display) {
								summary = '<span class="discount-amount">' + offer.discount_display + '</span>';
							} else if (offer.visibility_type) {
								summary = offer.visibility_type === 'all_users' ? '<?php esc_js( _e( 'All Users', 'b2b-sales-kit' ) ); ?>' : '<?php esc_js( _e( 'Specific Groups', 'b2b-sales-kit' ) ); ?>';
							}
							
							html += '<tr>';
							html += '<td><strong>' + offer.title + '</strong></td>';
							html += '<td><span class="type-badge type-' + offer.type + '">' + offer.type_label + '</span></td>';
							html += '<td>' + summary + '</td>';
							html += '<td><span class="status-indicator ' + statusClass + '">' + statusText + '</span></td>';
							html += '<td>';
							html += '<a href="' + offer.edit_url + '" class="button button-small"><?php esc_js( _e( 'Edit', 'b2b-sales-kit' ) ); ?></a>';
							html += '</td>';
							html += '</tr>';
						});
					}
					
					$('#promotions-list').html(html);
				}
			});
		</script>
		<?php
	}

	/**
	 * DEPRECATED: Render create order tab content.
	 * This functionality has been moved to the main B2B Sales Kit menu.
	 * 
	 * @deprecated Use the new "Create Order" page under B2B Sales Kit menu
	 * @param int $group_id Group ID.
	 */
	public function render_create_order_tab( $group_id ) {
		// This method is deprecated - functionality moved to main menu
		?>
		<div class="b2bsk-create-order">
			<div class="notice notice-info">
				<p>
					<?php 
					printf(
						__( 'The Create Order functionality has been moved. <a href="%s">Click here to access the new Customer Management page</a>.', 'b2b-sales-kit' ),
						esc_url( admin_url( 'admin.php?page=b2bsk-customer-management' ) )
					);
					?>
				</p>
			</div>
		</div>
		<?php
		return;
	}

	// DEPRECATED: Original create order implementation has been removed.
	// The functionality has been moved to the main B2B Sales Kit menu.
	// Use the new "Customer Management" page at admin.php?page=b2bsk-customer-management

	/**
	 * Render shop as tab content.
	 *
	 * @param int|string $group_id Group ID or 'b2c' for B2C virtual group.
	 */
	public function render_shop_as_tab( $group_id ) {
		// Handle B2C virtual group
		if ( 'b2c' === $group_id ) {
			$this->render_b2c_shop_as_tab();
			return;
		}

		$group = get_post( $group_id );
		if ( ! $group ) {
			return;
		}
		?>
		<div class="b2bsk-content-widget">
			<div class="content-header">
				<h3><?php esc_html_e( 'Shop As Group', 'b2b-sales-kit' ); ?></h3>
				<p><?php esc_html_e( 'Experience the store exactly as a member of this group would see it. This includes group-specific pricing, product visibility, and available payment methods.', 'b2b-sales-kit' ); ?></p>
			</div>
			
			<div class="shop-as-content content-body">
				<div class="shop-as-section">
					<h4><?php esc_html_e( 'Group Simulation', 'b2b-sales-kit' ); ?></h4>
					<div class="shop-as-card">
						<div class="shop-as-info">
							<h5><?php echo esc_html( sprintf( __( 'Simulate "%s" Group Experience', 'b2b-sales-kit' ), $group->post_title ) ); ?></h5>
					<p><?php esc_html_e( 'When you click the button below:', 'b2b-sales-kit' ); ?></p>
					<ul>
						<li><?php esc_html_e( '✓ A new tab will open showing the shop page', 'b2b-sales-kit' ); ?></li>
						<li><?php esc_html_e( '✓ You\'ll see prices exactly as group members see them', 'b2b-sales-kit' ); ?></li>
						<li><?php esc_html_e( '✓ Only products visible to this group will be shown', 'b2b-sales-kit' ); ?></li>
						<li><?php esc_html_e( '✓ Payment and shipping methods will match group restrictions', 'b2b-sales-kit' ); ?></li>
						<li><?php esc_html_e( '✓ A notice bar will remind you that you\'re in simulation mode', 'b2b-sales-kit' ); ?></li>
					</ul>
				</div>

				<div class="shop-as-actions">
					<button type="button" id="start-impersonation" class="button button-primary button-large" data-group-id="<?php echo esc_attr( $group_id ); ?>">
						<span class="dashicons dashicons-visibility"></span>
						<?php echo esc_html( sprintf( __( 'View Store as "%s"', 'b2b-sales-kit' ), $group->post_title ) ); ?>
					</button>
					<p class="description">
						<?php esc_html_e( 'The simulation will automatically expire after 1 hour for security.', 'b2b-sales-kit' ); ?>
					</p>
					</div>
					</div>
				</div>
				
				<div class="shop-as-section">
					<h4><?php esc_html_e( 'Security & Privacy', 'b2b-sales-kit' ); ?></h4>
					<div class="shop-as-security-note">
						<ul>
							<li><?php esc_html_e( '• Your admin session remains secure and unchanged', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( '• Only group context is simulated - no user data is accessed', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( '• Session automatically expires for security', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( '• Click "Exit Simulation" in the admin bar to end early', 'b2b-sales-kit' ); ?></li>
						</ul>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render B2C shop as tab content.
	 */
	private function render_b2c_shop_as_tab() {
		?>
		<div class="b2bsk-content-widget">
			<div class="content-header">
				<h3><?php esc_html_e( 'Shop As B2C Customer', 'b2b-sales-kit' ); ?></h3>
				<p><?php esc_html_e( 'Experience the store exactly as a regular B2C (retail) customer would see it. This includes standard WooCommerce pricing, all public products, and default payment methods.', 'b2b-sales-kit' ); ?></p>
			</div>
			
			<div class="shop-as-content content-body">
				<div class="shop-as-section">
					<h4><?php esc_html_e( 'B2C Customer Simulation', 'b2b-sales-kit' ); ?></h4>
					<div class="shop-as-card b2c-card">
						<div class="shop-as-info">
							<h5><?php esc_html_e( 'Simulate Regular Customer Experience', 'b2b-sales-kit' ); ?></h5>
							<p><?php esc_html_e( 'When you click the button below, you\'ll experience the store as a B2C customer:', 'b2b-sales-kit' ); ?></p>
							<ul>
								<li><?php esc_html_e( '✓ All public products visible (no B2B restrictions)', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( '✓ Standard WooCommerce retail pricing', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( '✓ Default payment and shipping methods', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( '✓ No group-specific discounts or rules', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( '✓ Regular customer registration flow', 'b2b-sales-kit' ); ?></li>
								<li><?php esc_html_e( '✓ B2C-specific promotions and coupons', 'b2b-sales-kit' ); ?></li>
							</ul>
						</div>

						<div class="shop-as-actions">
							<button type="button" id="start-b2c-preview" class="button button-primary button-large">
								<span class="dashicons dashicons-visibility"></span>
								<?php esc_html_e( 'View Store as B2C Customer', 'b2b-sales-kit' ); ?>
							</button>
							<p class="description">
								<?php esc_html_e( 'Opens the store in a new tab with B2C customer context. No account simulation required.', 'b2b-sales-kit' ); ?>
							</p>
						</div>
					</div>
				</div>

				<div class="shop-as-section">
					<h4><?php esc_html_e( 'Preview Information', 'b2b-sales-kit' ); ?></h4>
					<div class="shop-as-info-note b2c-info-note shop-as-security-note">
						<ul>
							<li><?php esc_html_e( '• No authentication required - this is a public store view', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( '• B2B-specific features and pricing will not be applied', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( '• Perfect for testing the customer experience', 'b2b-sales-kit' ); ?></li>
							<li><?php esc_html_e( '• Compare with B2B group experiences for feature validation', 'b2b-sales-kit' ); ?></li>
						</ul>
					</div>
				</div>
			</div>
		</div>

		<script type="text/javascript">
		jQuery(document).ready(function($) {
			$('#start-b2c-preview').on('click', function() {
				// Simply open the shop page in a new tab - no impersonation needed for B2C
				var shopUrl = '<?php echo esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ) ); ?>';
				var previewUrl = shopUrl + (shopUrl.indexOf('?') > -1 ? '&' : '?') + 'b2c_preview=1';
				window.open(previewUrl, '_blank');
			});
		});
		</script>
		<?php
	}

	/**
	 * AJAX handler for getting visibility products.
	 */
	private function ajax_start_impersonation() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_start_impersonation', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;

		if ( ! $group_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Get the impersonation manager
		$impersonation_manager = b2bsk()->get_core()->get_impersonation_manager();
		if ( ! $impersonation_manager ) {
			wp_send_json_error( array( 'message' => __( 'Impersonation system not available', 'b2b-sales-kit' ) ), 500 );
			return;
		}

		// Start impersonation
		$success = $impersonation_manager->start_impersonation( $group_id );
		if ( ! $success ) {
			wp_send_json_error( array( 'message' => __( 'Failed to start impersonation', 'b2b-sales-kit' ) ), 500 );
			return;
		}

		// Get redirect URL
		$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );

		wp_send_json_success( array(
			'message' => __( 'Impersonation started successfully', 'b2b-sales-kit' ),
			'redirect_url' => $shop_url,
		) );
	}

	/**
	 * AJAX handler for ending impersonation.
	 */
	private function ajax_end_impersonation() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_end_impersonation', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		// Get the impersonation manager
		$impersonation_manager = b2bsk()->get_core()->get_impersonation_manager();
		if ( ! $impersonation_manager ) {
			wp_send_json_error( array( 'message' => __( 'Impersonation system not available', 'b2b-sales-kit' ) ), 500 );
			return;
		}

		// End impersonation
		$impersonation_manager->end_impersonation();

		wp_send_json_success( array(
			'message' => __( 'Impersonation ended successfully', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * Get the actual member count for a group.
	 *
	 * @param int $group_id Group ID.
	 * @return int Member count.
	 */
	private function get_group_member_count( $group_id ) {
		global $wpdb;

		// Query for users with either meta key
		$query = "
			SELECT COUNT(DISTINCT user_id) as count
			FROM {$wpdb->usermeta}
			WHERE (
				(meta_key = '_b2bsk_group_id' AND meta_value = %s)
				OR
				(meta_key = '_b2bsk_customergroup' AND meta_value = %s)
			)
		";

		$count = $wpdb->get_var( $wpdb->prepare( $query, $group_id, $group_id ) );
		return absint( $count );
	}

	/**
	 * Get recent members of a group.
	 *
	 * @param int $group_id Group ID.
	 * @param int $limit    Number of members to retrieve.
	 * @return array Array of user objects.
	 */
	private function get_recent_group_members( $group_id, $limit = 5 ) {
		global $wpdb;

		// Query for user IDs with either meta key
		$query = "
			SELECT DISTINCT user_id
			FROM {$wpdb->usermeta}
			WHERE (
				(meta_key = '_b2bsk_group_id' AND meta_value = %s)
				OR
				(meta_key = '_b2bsk_customergroup' AND meta_value = %s)
			)
			ORDER BY umeta_id DESC
			LIMIT %d
		";

		$user_ids = $wpdb->get_col( $wpdb->prepare( $query, $group_id, $group_id, $limit ) );

		if ( empty( $user_ids ) ) {
			return array();
		}

		// Get user objects
		$users = get_users( array(
			'include' => $user_ids,
			'orderby' => 'registered',
			'order' => 'DESC',
		) );

		return $users;
	}

	/**
	 * Get group statistics.
	 *
	 * @param int $group_id Group ID.
	 * @return array Statistics array.
	 */
	private function get_group_statistics( $group_id ) {
		global $wpdb;

		$stats = array(
			'total_orders' => 0,
			'total_spent' => 0,
			'custom_prices' => 0,
		);

		// Get user IDs for this group
		$user_ids_query = "
			SELECT DISTINCT user_id
			FROM {$wpdb->usermeta}
			WHERE (
				(meta_key = '_b2bsk_group_id' AND meta_value = %s)
				OR
				(meta_key = '_b2bsk_customergroup' AND meta_value = %s)
			)
		";
		
		$user_ids = $wpdb->get_col( $wpdb->prepare( $user_ids_query, $group_id, $group_id ) );

		if ( ! empty( $user_ids ) ) {
			// Direct SQL for orders statistics to save memory
			$user_ids_string = implode( ',', array_map( 'intval', $user_ids ) );
			
			// Check if using HPOS
			if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && 
			     \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
				$orders_table = $wpdb->prefix . 'wc_orders';
				
				$sql = "
					SELECT COUNT(id) as order_count, SUM(total_amount) as total_spent
					FROM {$orders_table}
					WHERE customer_id IN ($user_ids_string)
					AND status IN ('wc-completed', 'wc-processing')
				";
			} else {
				$sql = "
					SELECT COUNT(p.ID) as order_count, SUM(pm.meta_value) as total_spent
					FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_order_total'
					INNER JOIN {$wpdb->postmeta} pm_customer ON p.ID = pm_customer.post_id AND pm_customer.meta_key = '_customer_user'
					WHERE p.post_type = 'shop_order'
					AND p.post_status IN ('wc-completed', 'wc-processing')
					AND pm_customer.meta_value IN ($user_ids_string)
				";
			}
			
			$order_stats = $wpdb->get_row( $wpdb->prepare( $sql ) );
			
			if ( $order_stats ) {
				$stats['total_orders'] = intval( $order_stats->order_count );
				$stats['total_spent'] = floatval( $order_stats->total_spent );
			}
		}

		// Get custom pricing count
		$custom_prices_query = "
			SELECT COUNT(*)
			FROM {$wpdb->postmeta}
			WHERE meta_key LIKE %s
		";
		$stats['custom_prices'] = $wpdb->get_var( $wpdb->prepare( $custom_prices_query, '_b2bsk_group_price_regular_' . $group_id ) );

		return $stats;
	}

	/**
	 * Get recent group activity.
	 *
	 * @param int $group_id Group ID.
	 * @param int $limit    Number of activities to retrieve.
	 * @return array Array of activity items.
	 */
	private function get_recent_group_activity( $group_id, $limit = 5 ) {
		global $wpdb;

		$activities = array();

		// Get user IDs for this group
		$user_ids_query = "
			SELECT DISTINCT user_id
			FROM {$wpdb->usermeta}
			WHERE (
				(meta_key = '_b2bsk_group_id' AND meta_value = %s)
				OR
				(meta_key = '_b2bsk_customergroup' AND meta_value = %s)
			)
		";
		
		$user_ids = $wpdb->get_col( $wpdb->prepare( $user_ids_query, $group_id, $group_id ) );

		if ( ! empty( $user_ids ) && function_exists( 'wc_get_orders' ) ) {
			// Get recent orders
			$recent_orders = wc_get_orders( array(
				'customer' => $user_ids,
				'limit' => $limit,
				'orderby' => 'date',
				'order' => 'DESC',
			) );

			foreach ( $recent_orders as $order ) {
				$customer = $order->get_user();
				$customer_name = $customer ? $customer->display_name : $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
				
				$activities[] = array(
					'type' => 'order',
					'text' => sprintf(
						/* translators: 1: customer name, 2: order total, 3: order number */
						__( '<strong>%1$s</strong> placed order %3$s for %2$s', 'b2b-sales-kit' ),
						esc_html( $customer_name ),
						wc_price( $order->get_total() ),
						'<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . $order->get_order_number() . '</a>'
					),
					'time' => sprintf( __( '%s ago', 'b2b-sales-kit' ), human_time_diff( $order->get_date_created()->getTimestamp() ) ),
				);
			}
		}

		// Get recently added members
		$recent_member_additions = $wpdb->get_results( $wpdb->prepare( "
			SELECT user_id, MAX(umeta_id) as latest_meta_id
			FROM {$wpdb->usermeta}
			WHERE (
				(meta_key = '_b2bsk_group_id' AND meta_value = %s)
				OR
				(meta_key = '_b2bsk_customergroup' AND meta_value = %s)
			)
			GROUP BY user_id
			ORDER BY latest_meta_id DESC
			LIMIT %d
		", $group_id, $group_id, 3 ) );

		foreach ( $recent_member_additions as $member_addition ) {
			$user = get_user_by( 'ID', $member_addition->user_id );
			if ( $user ) {
				$activities[] = array(
					'type' => 'member',
					'text' => sprintf(
						/* translators: %s: user name */
						__( '<strong>%s</strong> was added to the group', 'b2b-sales-kit' ),
						esc_html( $user->display_name )
					),
					'time' => sprintf( __( '%s ago', 'b2b-sales-kit' ), human_time_diff( strtotime( $user->user_registered ) ) ),
				);
			}
		}

		// Sort activities by time (newest first) and limit
		usort( $activities, function( $a, $b ) {
			return strcmp( $b['time'], $a['time'] );
		} );

		return array_slice( $activities, 0, $limit );
	}

	/**
	 * AJAX handler for getting group customers with Select2 support.
	 */
	private function ajax_get_group_customers() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_get_group_customers', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
		$search = isset( $_POST['search'] ) ? sanitize_text_field( $_POST['search'] ) : '';
		$page = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
		$per_page = 20; // Select2 recommended page size

		if ( ! $group_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		global $wpdb;

		// Build search conditions
		$search_sql = '';
		$search_params = array( $group_id, $group_id );
		
		if ( ! empty( $search ) ) {
			$search_sql = " AND (u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s)";
			$search_term = '%' . $wpdb->esc_like( $search ) . '%';
			$search_params[] = $search_term;
			$search_params[] = $search_term;
			$search_params[] = $search_term;
		}

		// Calculate offset
		$offset = ( $page - 1 ) * $per_page;

		// Query for user IDs with search and pagination
		$query = "
			SELECT DISTINCT u.ID, u.display_name, u.user_email, u.user_registered
			FROM {$wpdb->users} u
			INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id
			WHERE (
				(um.meta_key = '_b2bsk_group_id' AND um.meta_value = %s)
				OR
				(um.meta_key = '_b2bsk_customergroup' AND um.meta_value = %s)
			)
			{$search_sql}
			ORDER BY u.display_name ASC
			LIMIT %d OFFSET %d
		";

		$search_params[] = $per_page;
		$search_params[] = $offset;

		$users = $wpdb->get_results( $wpdb->prepare( $query, $search_params ) );
		
		// Check for database errors
		if ( $wpdb->last_error ) {
			wp_send_json_error( array( 'message' => __( 'Database error occurred', 'b2b-sales-kit' ) ), 500 );
			return;
		}

		// Get total count for pagination
		$count_query = "
			SELECT COUNT(DISTINCT u.ID)
			FROM {$wpdb->users} u
			INNER JOIN {$wpdb->usermeta} um ON u.ID = um.user_id
			WHERE (
				(um.meta_key = '_b2bsk_group_id' AND um.meta_value = %s)
				OR
				(um.meta_key = '_b2bsk_customergroup' AND um.meta_value = %s)
			)
			{$search_sql}
		";

		$count_params = array( $group_id, $group_id );
		if ( ! empty( $search ) ) {
			$count_params[] = $search_term;
			$count_params[] = $search_term;
			$count_params[] = $search_term;
		}

		$total_customers = $wpdb->get_var( $wpdb->prepare( $count_query, $count_params ) );
		
		// Check for database errors in count query
		if ( $wpdb->last_error ) {
			$total_customers = 0; // Set default value instead of failing
		}

		// Format results for Select2
		$results = array();
		foreach ( $users as $user ) {
			// Check cache first for performance
			$cache_key = 'b2bsk_customer_stats_' . $user->ID;
			$cached_stats = get_transient( $cache_key );
			
			if ( false === $cached_stats ) {
				// Get additional user info - with WooCommerce function checks
				$orders_count = 0;
				$total_spent = 0;
				
				if ( function_exists( 'wc_get_customer_order_count' ) ) {
					$orders_count = wc_get_customer_order_count( $user->ID );
				}
				
				if ( function_exists( 'wc_get_customer_total_spent' ) ) {
					$total_spent = wc_get_customer_total_spent( $user->ID );
				}
				
				$cached_stats = array(
					'orders_count' => $orders_count,
					'total_spent' => $total_spent,
				);
				
				// Cache for 5 minutes to improve performance
				set_transient( $cache_key, $cached_stats, 5 * MINUTE_IN_SECONDS );
			}
			
			$results[] = array(
				'id' => $user->ID,
				'text' => sprintf( '%s (%s)', $user->display_name, $user->user_email ),
				'name' => $user->display_name,
				'email' => $user->user_email,
				'registration_date' => $user->user_registered,
				'orders_count' => $cached_stats['orders_count'],
				'total_spent' => $cached_stats['total_spent'],
			);
		}

		// Select2 pagination format
		wp_send_json_success( array(
			'results' => $results,
			'pagination' => array(
				'more' => ( $page * $per_page ) < $total_customers
			),
			'total_count' => absint( $total_customers ),
		) );
	}

	/**
	 * AJAX handler for loading customer context.
	 */
	private function ajax_update_group_name() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_update_group_name', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
		$group_name = isset( $_POST['group_name'] ) ? sanitize_text_field( $_POST['group_name'] ) : '';

		if ( ! $group_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		if ( empty( $group_name ) ) {
			wp_send_json_error( array( 'message' => __( 'Group name cannot be empty', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Verify group exists
		$group = get_post( $group_id );
		if ( ! $group || 'b2bsk_group' !== $group->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Group not found', 'b2b-sales-kit' ) ), 404 );
			return;
		}

		// Update the group name
		$updated = wp_update_post( array(
			'ID' => $group_id,
			'post_title' => $group_name,
		) );

		if ( is_wp_error( $updated ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to update group name', 'b2b-sales-kit' ) ), 500 );
			return;
		}

		// Clear caches
		B2BSK_Helper::clear_plugin_transients();

		// Fire action hook
		do_action( 'b2bsk_group_updated', $group_id, get_post( $group_id ) );

		wp_send_json_success( array(
			'message' => __( 'Group name updated successfully', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * AJAX handler for updating group description.
	 */
	private function ajax_update_group_description() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_update_group_description', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
		$group_description = isset( $_POST['group_description'] ) ? sanitize_textarea_field( $_POST['group_description'] ) : '';

		if ( ! $group_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Verify group exists
		$group = get_post( $group_id );
		if ( ! $group || 'b2bsk_group' !== $group->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Group not found', 'b2b-sales-kit' ) ), 404 );
			return;
		}

		// Update the group description
		$updated = wp_update_post( array(
			'ID' => $group_id,
			'post_content' => $group_description,
		) );

		if ( is_wp_error( $updated ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to update group description', 'b2b-sales-kit' ) ), 500 );
			return;
		}

		// Clear caches
		B2BSK_Helper::clear_plugin_transients();

		// Fire action hook
		do_action( 'b2bsk_group_updated', $group_id, get_post( $group_id ) );

		wp_send_json_success( array(
			'message' => __( 'Group description updated successfully', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * AJAX handler for updating group shipping and payment methods.
	 */
	private function ajax_update_group_methods() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_update_group_methods', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
		$shipping_methods = isset( $_POST['shipping_methods'] ) ? array_map( 'sanitize_text_field', (array) $_POST['shipping_methods'] ) : array();
		$payment_methods = isset( $_POST['payment_methods'] ) ? array_map( 'sanitize_text_field', (array) $_POST['payment_methods'] ) : array();

		if ( ! $group_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Verify group exists
		$group = get_post( $group_id );
		if ( ! $group || 'b2bsk_group' !== $group->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Group not found', 'b2b-sales-kit' ) ), 404 );
			return;
		}

		// Get all available methods for validation
		$available_shipping_methods = array();
		$available_payment_gateways = array();

		if ( function_exists( 'WC' ) ) {
			// Get shipping methods
			$wc_shipping_methods = WC()->shipping()->get_shipping_methods();
			foreach ( $wc_shipping_methods as $method_id => $method ) {
				$available_shipping_methods[] = $method_id;
			}

			// Get payment gateways
			$wc_payment_gateways = WC()->payment_gateways()->payment_gateways();
			foreach ( $wc_payment_gateways as $gateway_id => $gateway ) {
				$available_payment_gateways[] = $gateway_id;
			}
		}

		// Update shipping methods
		// Save 'no' for disabled methods instead of deleting, so visibility filter can distinguish
		// between "explicitly disabled" and "never configured" (backward compat defaults to enabled)
		foreach ( $available_shipping_methods as $method_id ) {
			$meta_key = '_b2bsk_shipping_method_' . $method_id;
			if ( in_array( $method_id, $shipping_methods, true ) ) {
				update_post_meta( $group_id, $meta_key, 'yes' );
			} else {
				update_post_meta( $group_id, $meta_key, 'no' );
			}
		}

		// Update payment methods
		// Save 'no' for disabled methods instead of deleting
		foreach ( $available_payment_gateways as $gateway_id ) {
			$meta_key = '_b2bsk_payment_method_' . $gateway_id;
			if ( in_array( $gateway_id, $payment_methods, true ) ) {
				update_post_meta( $group_id, $meta_key, 'yes' );
			} else {
				update_post_meta( $group_id, $meta_key, 'no' );
			}
		}

		// Clear caches
		B2BSK_Helper::clear_plugin_transients();
		
		// Clear shipping-specific caches to ensure visibility settings take effect immediately
		B2BSK_Helper::clear_shipping_caches();

		// Fire action hook
		do_action( 'b2bsk_group_updated', $group_id, get_post( $group_id ) );

		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: 1: number of shipping methods, 2: number of payment methods */
				__( 'Successfully updated %1$d shipping methods and %2$d payment methods', 'b2b-sales-kit' ),
				count( $shipping_methods ),
				count( $payment_methods )
			),
		) );
	}

	/**
	 * Render unified B2C dashboard with enhanced metrics and consistent interface.
	 */
	private function render_unified_b2c_dashboard() {
		// Get B2C statistics
		$stats = [
			'total_customers' => B2BSK_Helper::get_b2c_customer_count(),
			'recent_orders' => B2BSK_Helper::get_recent_b2c_orders_count( 30 ),
			'monthly_revenue' => B2BSK_Helper::get_b2c_monthly_revenue(),
			'active_coupons' => $this->count_active_coupons(),
		];
		$recent_customers = $this->get_recent_b2c_customers( 5 );
		
		?>
		<div class="b2bsk-content-collection">
				<!-- B2C Statistics Widget -->
				<div class="b2bsk-widget card-style">
					<h3><?php esc_html_e( 'Retail Customer Statistics', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<div class="stat-grid">
							<div class="stat-item">
								<span class="stat-number"><?php echo number_format( $stats['total_customers'] ); ?></span>
								<span class="stat-label"><?php esc_html_e( 'Total Customers', 'b2b-sales-kit' ); ?></span>
							</div>
							<div class="stat-item">
								<span class="stat-number"><?php echo esc_html( $stats['recent_orders'] ); ?></span>
								<span class="stat-label"><?php esc_html_e( 'Orders (30 days)', 'b2b-sales-kit' ); ?></span>
							</div>
							<div class="stat-item">
								<span class="stat-number"><?php echo wp_kses_post( wc_price( $stats['monthly_revenue'] ) ); ?></span>
								<span class="stat-label"><?php esc_html_e( 'Revenue (30 days)', 'b2b-sales-kit' ); ?></span>
							</div>
							<div class="stat-item">
								<span class="stat-number"><?php echo esc_html( $stats['active_coupons'] ); ?></span>
								<span class="stat-label"><?php esc_html_e( 'Active Coupons', 'b2b-sales-kit' ); ?></span>
							</div>
						</div>
					</div>
				</div>

				<!-- Quick Actions Widget -->
				<div class="b2bsk-widget card-style">
					<h3><?php esc_html_e( 'Quick Actions', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<div class="quick-actions">
							<a href="#pricing" class="button button-secondary quick-action-btn">
								<span class="dashicons dashicons-tag"></span>
								<?php esc_html_e( 'Retail Pricing', 'b2b-sales-kit' ); ?>
							</a>
							<a href="#visibility" class="button button-secondary quick-action-btn">
								<span class="dashicons dashicons-visibility"></span>
								<?php esc_html_e( 'Product Visibility', 'b2b-sales-kit' ); ?>
							</a>
							<a href="#offers" class="button button-secondary quick-action-btn">
								<span class="dashicons dashicons-megaphone"></span>
								<?php esc_html_e( 'Promotions', 'b2b-sales-kit' ); ?>
							</a>
							<a href="#shop_as" class="button button-primary quick-action-btn">
								<span class="dashicons dashicons-visibility"></span>
								<?php esc_html_e( 'Preview Store', 'b2b-sales-kit' ); ?>
							</a>
						</div>
					</div>
				</div>
			</div>

				<!-- Recent Customers Widget -->
				<?php if ( $stats['total_customers'] > 0 && ! empty( $recent_customers ) ) : ?>
				<div class="b2bsk-widget card-style">
					<h3><?php esc_html_e( 'Recent Customers', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<div class="recent-members">
							<ul>
								<?php foreach ( $recent_customers as $customer ) : ?>
								<li>
									<div class="member-info">
										<a href="<?php echo esc_url( get_edit_user_link( $customer->ID ) ); ?>" class="member-name">
											<?php echo esc_html( $customer->display_name ); ?>
										</a>
										<span class="user-email"><?php echo esc_html( $customer->user_email ); ?></span>
										<span class="member-since"><?php echo esc_html( sprintf( __( 'Customer since %s', 'b2b-sales-kit' ), date( 'M Y', strtotime( $customer->user_registered ) ) ) ); ?></span>
									</div>
								</li>
								<?php endforeach; ?>
							</ul>
							<?php if ( $stats['total_customers'] > 5 ) : ?>
							<div class="widget-footer">
								<a href="<?php echo esc_url( admin_url( 'users.php?role=customer' ) ); ?>" class="view-all-link">
									<?php echo esc_html( sprintf( __( 'View all %d customers →', 'b2b-sales-kit' ), $stats['total_customers'] ) ); ?>
								</a>
							</div>
							<?php endif; ?>
						</div>
					</div>
				</div>
				<?php endif; ?>

				<!-- Recent Activity Widget -->
				<div class="b2bsk-widget card-style">
					<h3><?php esc_html_e( 'Recent Activity', 'b2b-sales-kit' ); ?></h3>
					<div class="widget-content">
						<?php $recent_activity = $this->get_recent_b2c_activity( 5 ); ?>
						<?php if ( ! empty( $recent_activity ) ) : ?>
						<div class="recent-activity">
							<ul>
								<?php foreach ( $recent_activity as $activity ) : ?>
								<li class="activity-item activity-<?php echo esc_attr( $activity['type'] ); ?>">
									<div class="activity-content">
										<span class="activity-text"><?php echo wp_kses_post( $activity['text'] ); ?></span>
										<span class="activity-time"><?php echo esc_html( $activity['time'] ); ?></span>
									</div>
								</li>
								<?php endforeach; ?>
							</ul>
						</div>
						<?php else : ?>
						<p class="no-activity"><?php esc_html_e( 'No recent retail customer activity.', 'b2b-sales-kit' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			
			<?php
			// Allow other modules to add dashboard widgets for B2C
			do_action( 'b2bsk_command_center_dashboard_widgets', 'b2c' );
			?>
		</div>
		<?php
	}

	/**
	 * DEPRECATED: Original B2C dashboard method - replaced with unified version.
	 */
	private function render_b2c_dashboard() {
		// This method is deprecated - functionality moved to render_unified_b2c_dashboard()
		$this->render_unified_b2c_dashboard();
	}

	/**
	 * AJAX handler for getting B2C members.
	 *
	 * @param int    $page     Page number
	 * @param int    $per_page Items per page
	 * @param string $search   Search term
	 * @param string $orderby  Order by field
	 * @param string $order    Order direction
	 */
	private function ajax_get_b2c_members( $page, $per_page, $search, $orderby, $order ) {
		try {
			global $wpdb;
			
			// Validate orderby parameter.
			$allowed_orderby = array( 'display_name', 'user_email', 'total_spent', 'order_count', 'last_active', 'date_added' );
			if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
				$orderby = 'display_name';
			}

			// Validate order parameter.
			$order = strtoupper( $order );
			if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
				$order = 'ASC';
			}

			// Check if sorting by computed fields that need WooCommerce order data.
			$computed_orderby_fields = array( 'order_count', 'total_spent', 'last_active' );
			$is_computed_sort = in_array( $orderby, $computed_orderby_fields, true );

			// Determine if using HPOS (High-Performance Order Storage).
			$is_hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) 
				&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

			// Calculate offset.
			$offset = ( $page - 1 ) * $per_page;

			// Build search conditions.
			$search_sql = '';
			$search_params = array();
			
			if ( ! empty( $search ) ) {
				$search_sql = " AND (u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s)";
				$search_term = '%' . $wpdb->esc_like( $search ) . '%';
				$search_params[] = $search_term;
				$search_params[] = $search_term;
				$search_params[] = $search_term;
			}

			// B2C users are those without _b2bsk_is_b2b = 'yes'
			$b2c_condition = "
				NOT EXISTS (
					SELECT 1 FROM {$wpdb->usermeta} um_check 
					WHERE um_check.user_id = u.ID 
					AND um_check.meta_key = '_b2bsk_is_b2b' 
					AND um_check.meta_value = 'yes'
				)
			";

			if ( $is_computed_sort ) {
				// Use SQL JOINs with WooCommerce order data for proper sorting.
				if ( $is_hpos ) {
					$orders_table = $wpdb->prefix . 'wc_orders';
					$order_stats_subquery = "
						SELECT customer_id,
							   COUNT(*) AS order_count,
							   SUM(total_amount) AS total_spent,
							   MAX(date_created_gmt) AS last_order_date
						FROM {$orders_table}
						WHERE type = 'shop_order'
						  AND status NOT IN ('wc-trash', 'wc-cancelled', 'trash', 'cancelled')
						GROUP BY customer_id
					";
				} else {
					$order_stats_subquery = "
						SELECT pm.meta_value AS customer_id,
							   COUNT(*) AS order_count,
							   SUM(pm_total.meta_value) AS total_spent,
							   MAX(p.post_date_gmt) AS last_order_date
						FROM {$wpdb->posts} p
						INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_customer_user'
						LEFT JOIN {$wpdb->postmeta} pm_total ON p.ID = pm_total.post_id AND pm_total.meta_key = '_order_total'
						WHERE p.post_type = 'shop_order'
						  AND p.post_status NOT IN ('wc-trash', 'wc-cancelled', 'trash', 'cancelled')
						  AND pm.meta_value > 0
						GROUP BY pm.meta_value
					";
				}

				// Build the main query with computed sort columns.
				$base_query = "
					SELECT u.ID, u.display_name, u.user_email, u.user_registered,
						   COALESCE(order_stats.order_count, 0) AS computed_order_count,
						   COALESCE(order_stats.total_spent, 0) AS computed_total_spent,
						   order_stats.last_order_date AS computed_last_active
					FROM {$wpdb->users} u
					LEFT JOIN ({$order_stats_subquery}) AS order_stats ON u.ID = order_stats.customer_id
					WHERE {$b2c_condition}
					{$search_sql}
				";

				// Count query for pagination.
				$count_query = "
					SELECT COUNT(*)
					FROM {$wpdb->users} u
					WHERE {$b2c_condition}
					{$search_sql}
				";

				$total_users = $wpdb->get_var( $wpdb->prepare( $count_query, $search_params ) );

				// Determine which computed column to sort by.
				switch ( $orderby ) {
					case 'order_count':
						$sort_column = 'computed_order_count';
						break;
					case 'total_spent':
						$sort_column = 'computed_total_spent';
						break;
					case 'last_active':
						$sort_column = 'computed_last_active';
						break;
					default:
						$sort_column = 'u.display_name';
				}

				// Add ordering and pagination.
				if ( 'last_active' === $orderby ) {
					if ( 'DESC' === $order ) {
						$base_query .= " ORDER BY {$sort_column} IS NULL ASC, {$sort_column} {$order}";
					} else {
						$base_query .= " ORDER BY {$sort_column} IS NULL DESC, {$sort_column} {$order}";
					}
				} else {
					$base_query .= " ORDER BY {$sort_column} {$order}";
				}
				$base_query .= " LIMIT %d OFFSET %d";

				$query_params = array_merge( $search_params, array( $per_page, $offset ) );
				$users = $wpdb->get_results( $wpdb->prepare( $base_query, $query_params ) );

			} else {
				// Standard sorting by database columns.
				$db_orderby = 'u.display_name';
				if ( 'user_email' === $orderby ) {
					$db_orderby = 'u.user_email';
				} elseif ( 'date_added' === $orderby ) {
					$db_orderby = 'u.user_registered';
				}

				$base_query = "
					SELECT u.ID, u.display_name, u.user_email, u.user_registered
					FROM {$wpdb->users} u
					WHERE {$b2c_condition}
					{$search_sql}
					ORDER BY {$db_orderby} {$order}
					LIMIT %d OFFSET %d
				";

				$count_query = "
					SELECT COUNT(*)
					FROM {$wpdb->users} u
					WHERE {$b2c_condition}
					{$search_sql}
				";

				$total_users = $wpdb->get_var( $wpdb->prepare( $count_query, $search_params ) );
				$query_params = array_merge( $search_params, array( $per_page, $offset ) );
				$users = $wpdb->get_results( $wpdb->prepare( $base_query, $query_params ) );
			}
			
			// Format data for the table
			$data = [];
			foreach ( $users as $user ) {
				// Use pre-computed values if available.
				if ( $is_computed_sort && isset( $user->computed_order_count ) ) {
					$orders_count = (int) $user->computed_order_count;
					$total_spent = (float) $user->computed_total_spent;
					$last_order_timestamp = $user->computed_last_active ? strtotime( $user->computed_last_active ) : null;
				} else {
					$stats = $this->get_member_order_stats( $user->ID );
					$orders_count = (int) $stats['order_count'];
					$total_spent = (float) $stats['total_spent'];
					$last_order_timestamp = $stats['last_order_timestamp'];
				}
				
				// Get WooCommerce billing info for better customer identification.
				$billing_first = get_user_meta( $user->ID, 'billing_first_name', true );
				$billing_last = get_user_meta( $user->ID, 'billing_last_name', true );
				$billing_company = get_user_meta( $user->ID, 'billing_company', true );
				$billing_phone = get_user_meta( $user->ID, 'billing_phone', true );
				
				// Build a proper customer name: prefer billing name, fallback to display_name.
				$customer_name = trim( $billing_first . ' ' . $billing_last );
				if ( empty( $customer_name ) ) {
					$customer_name = $user->display_name;
				}
				
				$data[] = [
					'ID' => $user->ID,
					'display_name' => $user->display_name,
					'customer_name' => $customer_name,
					'company' => $billing_company ?: '',
					'phone' => $billing_phone ?: '',
					'user_email' => $user->user_email,
					'total_spent' => $this->format_money( $total_spent ),
					'order_count' => $orders_count,
					'last_active' => $last_order_timestamp ? human_time_diff( $last_order_timestamp, time() ) . ' ago' : 'Never',
					'date_added' => date_i18n( 'M j, Y', strtotime( $user->user_registered ) ),
					'avatar' => get_avatar_url( $user->ID, 32 ),
					'profile_url' => get_edit_user_link( $user->ID ),
					// Keep raw values for client-side use.
					'total_spent_raw' => $total_spent,
					'last_active_raw' => $last_order_timestamp ? (int) $last_order_timestamp : 0,
				];
			}
			
			wp_send_json_success([
				'members' => $data,
				'pagination' => [
					'currentPage' => $page,
					'totalPages' => ceil( $total_users / $per_page ),
					'totalMembers' => (int) $total_users,
					'perPage' => $per_page,
				],
			]);
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2BSK Command Center Error (get_b2c_members): ' . $e->getMessage() );
			}
			wp_send_json_error( array( 'message' => __( 'Something went wrong. Please try again.', 'b2b-sales-kit' ) ) );
		}
	}

}

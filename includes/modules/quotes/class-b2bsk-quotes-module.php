<?php
/**
 * Quotes Module
 *
 * Handles quote request functionality including quote fields and quote request system.
 * This module can be activated/deactivated independently.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Quotes
 */

namespace B2BSalesKit\Modules\Quotes;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Quotes module class.
 */
class B2BSK_Quotes_Module implements B2BSK_Module_Interface {

	/**
	 * Module instances.
	 *
	 * @var array
	 */
	private $modules = array();

	/**
	 * Initialize the quotes module.
	 */
	public function init() {
		$this->load_modules();
		$this->init_modules();
		$this->init_hooks();
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Quote System', 'b2b-sales-kit' );
	}

	/**
	 * Get the version of the module.
	 *
	 * @return string The version number.
	 */
	public function get_version() {
		return '1.0.0';
	}

	/**
	 * Get the dependencies of this module.
	 *
	 * @return array Array of module IDs that this module depends on.
	 */
	public function get_dependencies() {
		return array( 'groups' );
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		// Flush rewrite rules to ensure quote endpoints work
		flush_rewrite_rules();
		
		// Clear any cached data
		$this->clear_quote_caches();
	}

	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		// Clear caches
		$this->clear_quote_caches();
		
		// Flush rewrite rules
		flush_rewrite_rules();
	}

	/**
	 * Load module classes.
	 */
	private function load_modules() {
		// Quote Request System
		require_once plugin_dir_path( __FILE__ ) . 'class-b2bsk-module-quote-request.php';
		// Quote fields functionality moved to unified Custom Fields module
	}

	/**
	 * Initialize module instances.
	 */
	private function init_modules() {
		// Quote Request System (quote fields moved to unified Custom Fields module)
		$this->modules['quote_request'] = new B2BSK_Module_Quote_Request();
		$this->modules['quote_request']->init();
	}

	/**
	 * Initialize common hooks.
	 */
	private function init_hooks() {
		// Integration hooks with other teams
		add_action( 'b2bsk_modules_loaded', array( $this, 'setup_integrations' ) );

		// Quote request integration with core
		add_action( 'wp_ajax_b2b_sales_kit_quotes_search_products', array( $this, 'handle_product_search' ) );
		add_action( 'wp_ajax_nopriv_b2b_sales_kit_quotes_search_products', array( $this, 'handle_product_search' ) );

		// Clear caches when user groups change
		add_action( 'b2bsk_user_assigned_to_group', array( $this, 'clear_user_caches' ) );

		// Add notification container for admin notices
		add_action( 'admin_footer', array( $this, 'add_notifications_container' ) );
		
		// Dashboard integration
		add_action( 'b2bsk_dashboard_main_content', array( $this, 'render_quotes_summary_for_dashboard' ), 20 );
		add_action( 'b2bsk_dashboard_sidebar_actions', array( $this, 'render_request_quote_button' ), 30 );
	}

	/**
	 * Setup integrations with other teams.
	 */
	public function setup_integrations() {
		// Integration with Team Charlie (Dynamic Rules)
		if ( class_exists( 'B2BSalesKit\\Modules\\DynamicRules\\B2BSK_Dynamic_Rules_Module' ) ) {
			add_filter( 'b2bsk_dynamic_rule_types', array( $this, 'register_quote_rule_types' ) );
		}

		// Integration with Team Alpha (Core Helper)
		add_filter( 'b2bsk_helper_functions', array( $this, 'register_helper_functions' ) );
	}

	/**
	 * Register quote-related dynamic rule types.
	 *
	 * @param array $rule_types Existing rule types.
	 * @return array Modified rule types.
	 */
	public function register_quote_rule_types( $rule_types ) {
		$rule_types['replace_cart_with_quote'] = array(
			'label'       => __( 'Replace Cart with Quote System', 'b2b-sales-kit' ),
			'description' => __( 'Replace entire cart/checkout with quote system for targeted users/products.', 'b2b-sales-kit' ),
			'module'      => 'quotes',
			'callback'    => array( $this, 'evaluate_replace_cart_rule' ),
		);

		$rule_types['quotes_on_specific_products'] = array(
			'label'       => __( 'Enable Quotes on Specific Products', 'b2b-sales-kit' ),
			'description' => __( 'Show "Request Quote" button for specific products, alongside or instead of "Add to Cart".', 'b2b-sales-kit' ),
			'module'      => 'quotes',
			'callback'    => array( $this, 'evaluate_product_quote_rule' ),
		);

		return $rule_types;
	}

	/**
	 * Evaluate replace cart with quote rule.
	 *
	 * @param array $rule_data Rule data.
	 * @param array $context   Context data.
	 * @return bool Whether rule applies.
	 */
	public function evaluate_replace_cart_rule( $rule_data, $context ) {
		$user_id = $context['user_id'] ?? get_current_user_id();
		
		if ( ! $user_id ) {
			return false;
		}

		// Check if user is in target groups
		if ( ! empty( $rule_data['target_groups'] ) ) {
			$user_group = $this->get_user_group( $user_id );
			return in_array( $user_group, $rule_data['target_groups'], true );
		}

		return false;
	}

	/**
	 * Evaluate product quote rule.
	 *
	 * @param array $rule_data Rule data.
	 * @param array $context   Context data.
	 * @return bool Whether rule applies.
	 */
	public function evaluate_product_quote_rule( $rule_data, $context ) {
		$product_id = $context['product_id'] ?? 0;
		$user_id = $context['user_id'] ?? get_current_user_id();

		if ( ! $product_id ) {
			return false;
		}

		// Check if product is in target products
		if ( ! empty( $rule_data['target_products'] ) ) {
			if ( ! in_array( $product_id, $rule_data['target_products'], true ) ) {
				return false;
			}
		}

		// Check if user is in target groups
		if ( ! empty( $rule_data['target_groups'] ) && $user_id ) {
			$user_group = $this->get_user_group( $user_id );
			if ( ! in_array( $user_group, $rule_data['target_groups'], true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Register helper functions with core.
	 *
	 * @param array $functions Existing helper functions.
	 * @return array Modified helper functions.
	 */
	public function register_helper_functions( $functions ) {
		$functions['get_quote_fields_for_user'] = array( $this, 'get_quote_fields_for_user' );

		return $functions;
	}

	/**
	 * Get quote fields for user (helper function).
	 * Now delegates to unified Custom Fields module.
	 *
	 * @param int $user_id User ID.
	 * @return array Quote fields.
	 */
	public function get_quote_fields_for_user( $user_id = 0 ) {
		// Quote fields now handled by unified Custom Fields module
		if ( function_exists( 'b2bsk' ) ) {
			$custom_fields = b2bsk()->get_core()->get_module( 'custom_fields' );
			if ( $custom_fields && method_exists( $custom_fields, 'get_fields_for_context' ) ) {
				return $custom_fields->get_fields_for_context( 'quote', $user_id );
			}
		}
		return array();
	}

	/**
	 * Handle AJAX product search.
	 */
	public function handle_product_search() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_quotes_search_products' ) ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		$search_term = sanitize_text_field( $_POST['search_term'] ?? '' );
		
		if ( empty( $search_term ) ) {
			wp_send_json_success( array() );
		}

		$products = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			's'              => $search_term,
			'meta_query'     => array(
				array(
					'key'     => '_visibility',
					'value'   => array( 'catalog', 'visible' ),
					'compare' => 'IN',
				),
			),
		) );

		$results = array();
		foreach ( $products as $product_post ) {
			$product = wc_get_product( $product_post->ID );
			if ( $product ) {
				$results[] = array(
					'id'    => $product->get_id(),
					'text'  => $product->get_name() . ' (#' . $product->get_id() . ')',
					'price' => $product->get_price(),
				);
			}
		}

		wp_send_json_success( $results );
	}

	/**
	 * Add notifications container to admin footer.
	 */
	public function add_notifications_container() {
		$screen = get_current_screen();
		// Only add container on quote-related admin pages
		if ( $screen && $screen->post_type === 'b2bsk_quote_req' ) {
			echo '<div id="b2bsk-notifications-container"></div>';
		}
	}

	/**
	 * Clear user-related caches.
	 *
	 * @param int $user_id User ID.
	 */
	public function clear_user_caches( $user_id ) {
		// Clear quote fields cache (now handled by unified Custom Fields module)
		if ( function_exists( 'b2bsk' ) ) {
			$custom_fields = b2bsk()->get_core()->get_module( 'custom_fields' );
			if ( $custom_fields && method_exists( $custom_fields, 'clear_user_context_cache' ) ) {
				$custom_fields->clear_user_context_cache( $user_id, 'quote' );
			}
		}
		// Legacy cache cleanup
		delete_transient( 'b2b_sales_kit_quote_fields_' . $user_id );
	}

	/**
	 * Clear all quote-related caches.
	 */
	private function clear_quote_caches() {
		global $wpdb;
		
		// Clear all quote-related transients
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_quote_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_quote_' ) . '%'
			)
		);
	}

	/**
	 * Get standardized quote statuses with labels and colors.
	 *
	 * @return array Array of quote statuses with labels and colors.
	 */
	public static function get_quote_statuses() {
		$statuses = array(
			'pending_review' => array(
				'label' => __( 'Pending Review', 'b2b-sales-kit' ),
				'color' => '#d63638',
			),
			'pending_customer_response' => array(
				'label' => __( 'Pending Customer Response', 'b2b-sales-kit' ),
				'color' => '#dba617',
			),
			'converted_to_offer' => array(
				'label' => __( 'Converted to Offer', 'b2b-sales-kit' ),
				'color' => '#135e96',
			),
			'converted_to_order' => array(
				'label' => __( 'Converted to Order', 'b2b-sales-kit' ),
				'color' => '#0073aa',
			),
			'accepted' => array(
				'label' => __( 'Accepted', 'b2b-sales-kit' ),
				'color' => '#00a32a',
			),
			'rejected' => array(
				'label' => __( 'Rejected', 'b2b-sales-kit' ),
				'color' => '#d63638',
			),
			'archived' => array(
				'label' => __( 'Archived', 'b2b-sales-kit' ),
				'color' => '#787c82',
			),
		);

		/**
		 * Filter quote statuses.
		 *
		 * Allows other developers to add or modify quote statuses.
		 *
		 * @param array $statuses Array of quote statuses with labels and colors.
		 */
		return apply_filters( 'b2bsk_quote_statuses', $statuses );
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
	 * Get the Smart Quote Page instance.
	 *
	 * @return B2BSK_Smart_Quote_Page|null Smart Quote Page instance.
	 */
	public function get_smart_quote_page() {
		if ( isset( $this->modules['quote_request'] ) && method_exists( $this->modules['quote_request'], 'get_smart_quote_page' ) ) {
			return $this->modules['quote_request']->get_smart_quote_page();
		}
		return null;
	}

	/**
	 * Render quote form shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Shortcode output.
	 */
	public function render_quote_form_shortcode( $atts ) {
		if ( isset( $this->modules['quote_request'] ) && method_exists( $this->modules['quote_request'], 'render_quote_form_shortcode' ) ) {
			return $this->modules['quote_request']->render_quote_form_shortcode( $atts );
		}
		return '<p>' . esc_html__( 'Quote request form is currently unavailable.', 'b2b-sales-kit' ) . '</p>';
	}

	/**
	 * Render pending quotes summary for dashboard.
	 * 
	 * Shows quotes with "Pending" or "Needs Action" status.
	 * Only displays if we are on the b2b-dashboard endpoint.
	 */
	public function render_quotes_summary_for_dashboard() {
		// Only show on B2B dashboard endpoint
		if ( ! \is_wc_endpoint_url( 'b2b-dashboard' ) ) {
			return;
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return;
		}

		// Get pending quotes for current user
		$quotes = get_posts( array(
			'post_type'      => 'b2bsk_quote',
			'post_status'    => array( 'pending', 'needs-action' ),
			'meta_query'     => array(
				array(
					'key'     => '_quote_user_id',
					'value'   => $user_id,
					'compare' => '='
				)
			),
			'posts_per_page' => 5,
			'orderby'        => 'date',
			'order'          => 'DESC'
		) );

		if ( empty( $quotes ) ) {
			return;
		}

		echo '<div class="b2bsk-dashboard-widget pending-quotes">';
		echo '<h3>' . esc_html__( 'Pending Quotes', 'b2b-sales-kit' ) . '</h3>';
		echo '<div class="quotes-list">';

		foreach ( $quotes as $quote ) {
			$quote_id = $quote->ID;
			$date_created = get_the_date( 'M j, Y', $quote );
			$status = get_post_status( $quote );

			echo '<div class="quote-item">';
			echo '<div class="quote-info">';
			echo '<span class="quote-number">' . esc_html__( 'Quote #', 'b2b-sales-kit' ) . esc_html( $quote_id ) . '</span>';
			echo '<span class="quote-date">' . esc_html( $date_created ) . '</span>';
			echo '<span class="quote-status status-' . esc_attr( $status ) . '">' . esc_html( ucfirst( str_replace( '-', ' ', $status ) ) ) . '</span>';
			echo '</div>';
			echo '<div class="quote-actions">';
			echo '<a href="' . esc_url( get_permalink( $quote_id ) ) . '" class="button button-primary">' . esc_html__( 'View & Respond', 'b2b-sales-kit' ) . '</a>';
			echo '</div>';
			echo '</div>';
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render request quote button for dashboard sidebar.
	 * 
	 * Only displays if we are on the b2b-dashboard endpoint.
	 */
	public function render_request_quote_button() {
		// Only show on B2B dashboard endpoint
		if ( ! \is_wc_endpoint_url( 'b2b-dashboard' ) ) {
			return;
		}

		// Get the smart quote page URL
		$smart_quote_page = $this->get_smart_quote_page();
		$quote_url = $smart_quote_page ? home_url( '/request-quote/' ) : '#';

		echo '<a href="' . esc_url( $quote_url ) . '" class="button button-primary">';
		echo '<span class="dashicons dashicons-clipboard"></span>';
		echo esc_html__( 'Request a New Quote', 'b2b-sales-kit' );
		echo '</a>';
	}
}
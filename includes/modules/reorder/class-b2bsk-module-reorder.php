<?php
/**
 * Reorder Module
 *
 * Handles Live Order Pad functionality for rapid B2B re-ordering.
 * Provides a hyper-instant re-ordering experience on the My Account page.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Reorder
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Reorder;

use B2BSalesKit\Core\B2BSK_Module_Interface;
use B2BSalesKit\Core\B2BSK_Helper;

require_once B2B_SALES_KIT_DIR . 'includes/modules/quickorder/class-b2bsk-quickorder-line-validator.php';

/**
 * Reorder module class.
 */
class B2BSK_Module_Reorder implements B2BSK_Module_Interface {

	/**
	 * Initialize the reorder module.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		add_action( 'init', array( $this, 'add_reorder_endpoint' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_reorder_menu_item' ) );
		add_action( 'woocommerce_account_reorder-items_endpoint', array( $this, 'render_reorder_page' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_b2b_sales_kit_reorder_add_to_cart', array( $this, 'ajax_reorder_add_to_cart' ) );
		
		// Unified ordering suite AJAX action
		add_action( 'wp_ajax_b2bsk_ordering_suite_add_to_cart', array( $this, 'ajax_unified_add_to_cart' ) );
		
		// Dashboard integration
		add_action( 'b2bsk_dashboard_widgets_main', array( $this, 'render_dashboard_summary' ), 20 );
		add_action( 'b2bsk_dashboard_widgets_main', array( $this, 'render_quote_status_widget' ), 30 );
		add_action( 'b2bsk_dashboard_widgets_sidebar', array( $this, 'render_export_actions_widget' ), 30 );
		
		// B2B Portal integration
		add_action( 'b2bsk_portal_reorder_content', array( $this, 'render_reorder_portal_content' ) );
		
		// Dashboard AJAX actions
		add_action( 'wp_ajax_b2bsk_get_order_items', array( $this, 'ajax_get_order_items' ) );
		add_action( 'wp_ajax_b2bsk_get_order_details', array( $this, 'ajax_get_order_details' ) );
		
		// Order action AJAX handlers
		add_action( 'wp_ajax_b2bsk_create_cart_link', array( $this, 'ajax_create_cart_link' ) );
		add_action( 'wp_ajax_b2bsk_create_quote_request', array( $this, 'ajax_create_quote_request' ) );
		
		// Export AJAX handlers (customer-facing)
		add_action( 'wp_ajax_b2bsk_export_order_history', array( $this, 'ajax_export_order_history' ) );
		add_action( 'wp_ajax_b2bsk_export_price_list', array( $this, 'ajax_export_price_list' ) );

	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @since 1.0.0
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Quick Re-order Pad', 'b2b-sales-kit' );
	}

	/**
	 * Get the version of the module.
	 *
	 * @since 1.0.0
	 * @return string The version number.
	 */
	public function get_version() {
		return '1.0.0';
	}

	/**
	 * Get the dependencies of this module.
	 *
	 * @since 1.0.0
	 * @return array Array of module IDs that this module depends on.
	 */
	public function get_dependencies() {
		return array( 'groups' );
	}

	/**
	 * Module activation hook.
	 *
	 * @since 1.0.0
	 */
	public function activate() {
		flush_rewrite_rules();
	}

	/**
	 * Module deactivation hook.
	 *
	 * @since 1.0.0
	 */
	public function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Add rewrite endpoint for the reorder page.
	 *
	 * @since 1.0.0
	 */
	public function add_reorder_endpoint() {
		add_rewrite_endpoint( 'reorder-items', EP_ROOT | EP_PAGES );
	}

	/**
	 * Add reorder menu item to My Account menu.
	 *
	 * @since 1.0.0
	 * @param array $items Existing menu items.
	 * @return array Modified menu items.
	 */
	public function add_reorder_menu_item( $items ) {
		// Only show for B2B users
		if ( ! B2BSK_Helper::is_b2b_user() ) {
			return $items;
		}

		// Insert before logout
		$logout = $items['customer-logout'];
		unset( $items['customer-logout'] );
		$items['reorder-items'] = __( 'Re-order Items', 'b2b-sales-kit' );
		$items['customer-logout'] = $logout;

		return $items;
	}

	/**
	 * Render the reorder page content.
	 *
	 * @since 1.0.0
	 */
	public function render_reorder_page() {
		// Debug logging
		// Verify user is B2B
		if ( ! B2BSK_Helper::is_b2b_user() ) {
			wc_print_notice( __( 'Access denied. This feature is only available for B2B customers.', 'b2b-sales-kit' ), 'error' );
			return;
		}

		// Get purchase history data
		$past_orders = $this->get_purchase_history_data();

		// Load template
		wc_get_template(
			'reorder-pad-template.php',
			array(
				'past_orders' => $past_orders,
			),
			'b2b-sales-kit/reorder/',
			B2B_SALES_KIT_DIR . 'includes/modules/reorder/templates/'
		);
	}

	/**
	 * Get user's purchase history data.
	 *
	 * @since 1.0.0
	 * @return array Array of past orders with items.
	 */
	private function get_purchase_history_data() {
		$user_id = get_current_user_id();
		$history = array();

		// Debug logging
		// Get user's orders - try broader status criteria first
		$orders = wc_get_orders( array(
			'customer_id' => $user_id,
			'status'      => array( 'wc-completed', 'wc-processing', 'completed', 'processing' ),
			'limit'       => 20,
			'orderby'     => 'date',
			'order'       => 'DESC',
		) );

		// Debug logging
		// If no orders found with strict criteria, try all orders except cancelled/failed
		if ( empty( $orders ) ) {
			$orders = wc_get_orders( array(
				'customer_id' => $user_id,
				'limit'       => 20,
				'orderby'     => 'date',
				'order'       => 'DESC',
				'exclude'     => array(),
			) );

			// Filter out cancelled and failed orders manually
			$orders = array_filter( $orders, function( $order ) {
				$status = $order->get_status();
				return ! in_array( $status, array( 'cancelled', 'failed', 'refunded', 'trash' ) );
			} );

		}

		foreach ( $orders as $order ) {
			$order_data = array(
				'order_id'   => $order->get_id(),
				'order_date' => $order->get_date_created()->format( 'F j, Y' ),
				'order_status' => $order->get_status(),
				'items'      => array(),
			);

			// Get order line items
			$line_items = $order->get_items();
			foreach ( $line_items as $item_id => $item ) {
				$product = $item->get_product();
				if ( ! $product ) {
					continue;
				}

				$order_data['items'][] = array(
					'product_id' => $product->get_id(),
					'name'       => $product->get_name(),
					'sku'        => $product->get_sku() ?: '-',
					'price'      => wc_get_price_to_display( $product ),
					'quantity'   => $item->get_quantity(),
				);
			}

			// Include order even if it has no items for debugging
			$history[] = $order_data;
		}

		return $history;
	}

	/**
	 * Enqueue scripts and styles for the reorder page.
	 *
	 * @since 1.0.0
	 */
	public function enqueue_scripts() {
		// Debug logging
		// Load on reorder endpoint or B2B Portal with reorder tab
		$is_reorder_page = is_account_page() && is_wc_endpoint_url( 'reorder-items' );
		$is_portal_reorder = is_account_page() && is_wc_endpoint_url( 'b2b-dashboard' ) && isset( $_GET['tab'] ) && $_GET['tab'] === 'reorder';
		
		if ( ! $is_reorder_page && ! $is_portal_reorder ) {
			// Also load on main B2B portal page for tab switching
			if ( ! is_account_page() || ! is_wc_endpoint_url( 'b2b-dashboard' ) ) {
				return;
			}
		}

		// Enqueue shared styles first
		wp_enqueue_style(
			'b2bsk-my-account-shared',
			B2B_SALES_KIT_URL . 'assets/css/my-account-shared.css',
			array(),
			B2B_SALES_KIT_VERSION
		);
		
		// Enqueue unified table styles
		wp_enqueue_style(
			'b2bsk-table-styles',
			B2B_SALES_KIT_URL . 'assets/css/b2b-table-styles.css',
			array(),
			B2B_SALES_KIT_VERSION
		);
		
		// Enqueue ordering suite unified styles
		wp_enqueue_style(
			'b2bsk-ordering-suite',
			B2B_SALES_KIT_URL . 'assets/css/ordering-suite.css',
			array( 'b2bsk-my-account-shared', 'b2bsk-table-styles' ),
			B2B_SALES_KIT_VERSION
		);
		
		// Enqueue minimal module-specific CSS
		wp_enqueue_style(
			'b2bsk-reorder',
			plugin_dir_url( __FILE__ ) . 'assets/reorder.css',
			array( 'b2bsk-ordering-suite' ),
			'1.0.0'
		);

		// Enqueue LiveOrder.js module first
		wp_enqueue_script(
			'b2bsk-liveorder',
			B2B_SALES_KIT_URL . 'assets/js/modules/LiveOrder.js',
			array(),
			'1.0.0',
			true
		);

		// Enqueue JavaScript with LiveOrder as dependency
		wp_enqueue_script(
			'b2bsk-reorder',
			B2B_SALES_KIT_URL . 'assets/js/reorder.js',
			array( 'jquery', 'b2bsk-liveorder' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		// Localize script with AJAX data
		wp_localize_script(
			'b2bsk-reorder',
			'b2bsk_reorder_vars',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_dashboard_nonce' ), // Use dashboard nonce for compatibility
				'unified_nonce' => wp_create_nonce( 'b2bsk_ordering_suite_nonce' ),
				'i18n' => array(
					'confirm_delete_list' => __( 'Are you sure you want to delete this purchase list? This action cannot be undone.', 'b2b-sales-kit' ),
					'list_deleted' => __( 'Purchase list deleted successfully.', 'b2b-sales-kit' ),
					'failed_delete_list' => __( 'Failed to delete purchase list.', 'b2b-sales-kit' ),
					'enter_new_list_name' => __( 'Enter new name for this list:', 'b2b-sales-kit' ),
					'list_name_updated' => __( 'Purchase list name updated.', 'b2b-sales-kit' ),
					'failed_update_list_name' => __( 'Failed to update purchase list name.', 'b2b-sales-kit' ),
					'loading_items' => __( 'Loading items...', 'b2b-sales-kit' ),
					'no_items_found' => __( 'No items found for this list.', 'b2b-sales-kit' ),
					'add_to_cart_success' => __( 'Items added to cart!', 'b2b-sales-kit' ),
					'add_to_cart_error' => __( 'Error adding items to cart.', 'b2b-sales-kit' ),
				),
			)
		);
		
		// Enqueue dashboard-specific scripts on dashboard tab
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
		if ( is_wc_endpoint_url( 'b2b-dashboard' ) ) {
			// Enqueue order actions styles on all B2B portal tabs
			wp_enqueue_style(
				'b2bsk-order-actions',
				B2B_SALES_KIT_URL . 'assets/css/b2bsk-order-actions.css',
				array( 'b2bsk-ordering-suite' ),
				B2B_SALES_KIT_VERSION
			);
			
			// Enqueue order actions script
			wp_enqueue_script(
				'b2bsk-order-actions',
				B2B_SALES_KIT_URL . 'assets/js/b2bsk-order-actions.js',
				array( 'jquery', 'b2bsk-liveorder' ),
				B2B_SALES_KIT_VERSION,
				true
			);
			
			wp_localize_script(
				'b2bsk-order-actions',
				'b2bsk_order_actions_vars',
				array(
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'b2bsk_order_actions_nonce' ),
					'cart_url' => wc_get_cart_url(),
					'i18n' => array(
						'error' => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
						'link_copied' => __( 'Link copied to clipboard!', 'b2b-sales-kit' ),
						'quote_created' => __( 'Quote request created successfully!', 'b2b-sales-kit' ),
						'list_saved' => __( 'Purchase list saved successfully!', 'b2b-sales-kit' ),
						'enter_list_name' => __( 'Enter a name for this purchase list:', 'b2b-sales-kit' ),
					),
				)
			);
			
			if ( $active_tab === 'dashboard' || $active_tab === 'purchaselists' ) {
				// Enqueue dashboard accordion styles
				wp_enqueue_style(
					'b2bsk-dashboard-accordion',
					B2B_SALES_KIT_URL . 'assets/css/b2bsk-dashboard-accordion.css',
					array( 'b2bsk-table-styles' ),
					B2B_SALES_KIT_VERSION
				);
				
				// Enqueue action buttons styles with higher priority
				wp_enqueue_style(
					'b2bsk-action-buttons',
					B2B_SALES_KIT_URL . 'assets/css/b2bsk-action-buttons.css',
					array( 'b2bsk-table-styles', 'b2bsk-dashboard-accordion' ),
					B2B_SALES_KIT_VERSION
				);
				
				wp_enqueue_script(
					'b2bsk-dashboard',
					B2B_SALES_KIT_URL . 'assets/js/b2bsk-dashboard.js',
					array( 'jquery' ),
					B2B_SALES_KIT_VERSION,
					true
				);
				
				wp_localize_script(
					'b2bsk-dashboard',
					'b2bsk_dashboard_vars',
					array(
						'ajax_url' => admin_url( 'admin-ajax.php' ),
						'nonce' => wp_create_nonce( 'b2bsk_dashboard_nonce' ),
						'ordering_nonce' => wp_create_nonce( 'b2bsk_ordering_suite_nonce' ),
						'cart_url' => wc_get_cart_url(),
						'i18n' => array(
							'processing' => __( 'Processing...', 'b2b-sales-kit' ),
							'reorder' => __( 'Re-order', 'b2b-sales-kit' ),
							'error' => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
							'items_added' => __( 'Items added to cart!', 'b2b-sales-kit' ),
							'loading' => __( 'Loading order details...', 'b2b-sales-kit' ),
						),
					)
				);
			}
		}

	}

	/**
	 * AJAX handler for adding reorder items to cart.
	 *
	 * @since 1.0.0
	 */
	public function ajax_reorder_add_to_cart() {
		// Security checks
		if ( ! check_ajax_referer( 'b2bsk_reorder_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		if ( ! current_user_can( 'read' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		// Get and sanitize input
		$items_json = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		$items = json_decode( $items_json, true );

		if ( ! is_array( $items ) || empty( $items ) ) {
			wp_send_json_error( array( 'message' => __( 'No items provided', 'b2b-sales-kit' ) ) );
			return;
		}

		// Sanitize items data
		$sanitized_items = array();
		foreach ( $items as $item ) {
			if ( ! isset( $item['product_id'] ) || ! isset( $item['quantity'] ) ) {
				continue;
			}

			$product_id = absint( $item['product_id'] );
			$quantity = absint( $item['quantity'] );

			if ( $product_id > 0 && $quantity > 0 ) {
				$sanitized_items[] = array(
					'product_id' => $product_id,
					'quantity'   => $quantity,
				);
			}
		}

		if ( empty( $sanitized_items ) ) {
			wp_send_json_error( array( 'message' => __( 'No valid items provided', 'b2b-sales-kit' ) ) );
			return;
		}

		// Get reorder behavior setting (default to replace)
		$behavior = get_option( 'b2b_sales_kit_reorder_behavior', 'replace' );

		// Clear cart if replace mode
		if ( 'replace' === $behavior ) {
			WC()->cart->empty_cart();
		}

		// Add items to cart
		$added_count = 0;
		foreach ( $sanitized_items as $item ) {
			$product = wc_get_product( $item['product_id'] );
			
			// Final security check
			if ( ! $product || ! $product->is_purchasable() ) {
				continue;
			}

			// Add to cart
			$result = WC()->cart->add_to_cart( $item['product_id'], $item['quantity'] );
			if ( $result ) {
				$added_count++;
			}
		}

		if ( $added_count === 0 ) {
			wp_send_json_error( array( 'message' => __( 'No items could be added to cart', 'b2b-sales-kit' ) ) );
			return;
		}

		// Success response
		wp_send_json_success( array(
			'message'  => sprintf( _n( '%d item added to cart', '%d items added to cart', $added_count, 'b2b-sales-kit' ), $added_count ),
			'cart_url' => wc_get_cart_url(),
		) );
	}

	/**
	 * Render recent orders summary for dashboard.
	 * 
	 * Shows the 3-5 most recent orders with View and Re-order buttons.
	 * Only displays if we are on the b2b-dashboard endpoint.
	 */
	public function render_dashboard_summary() {
		// Debug logging
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			if ( function_exists( 'wc_get_current_endpoint' ) ) {
			}
		}
		
		// Only show on B2B dashboard endpoint
		if ( ! \is_wc_endpoint_url( 'b2b-dashboard' ) ) {
			return;
		}

		// Only show on dashboard tab
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
		if ( $active_tab !== 'dashboard' ) {
			return;
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return;
		}

		// Get recent orders - try to be more flexible with statuses
		try {
			$orders = \wc_get_orders( array(
				'customer' => $user_id,
				'limit'    => 5,
				'status'   => array( 'wc-completed', 'wc-processing', 'wc-on-hold', 'completed', 'processing', 'on-hold' ),
				'orderby'  => 'date',
				'order'    => 'DESC',
			) );
		} catch ( \Exception $e ) {
			return;
		}

		if ( empty( $orders ) ) {
			return;
		}

		echo '<div class="b2bsk-dashboard-widget recent-orders">';
		echo '<h3>' . esc_html__( 'Recent Orders', 'b2b-sales-kit' ) . '</h3>';
		echo '<div class="b2bsk-dashboard-widget-content">';
		
		// Add count header like reorder table
		echo '<div class="recent-orders-header">';
		echo '<div class="count-text">';
		printf( _n( '%d recent order', '%d recent orders', count( $orders ), 'b2b-sales-kit' ), count( $orders ) );
		echo '</div>';
		echo '</div>';
		
		// Use unified table styling with container wrapper
		echo '<div class="b2bsk-table-container recent-orders-table-container">';
		echo '<table class="b2bsk-table b2bsk-table--striped recent-orders-table">';
		echo '<thead>';
		echo '<tr>';
		echo '<th>' . esc_html__( 'Order', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Date', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'b2b-sales-kit' ) . '</th>';
		echo '<th class="price-column">' . esc_html__( 'Total', 'b2b-sales-kit' ) . '</th>';
		echo '<th class="actions-column">' . esc_html__( 'Actions', 'b2b-sales-kit' ) . '</th>';
		echo '</tr>';
		echo '</thead>';
		echo '<tbody>';

		foreach ( $orders as $order ) {
			$status = $order->get_status();
			echo '<tr data-order-id="' . esc_attr( $order->get_id() ) . '">';
			echo '<td>';
			echo '<div class="b2bsk-product-info">';
			echo '<div class="b2bsk-product-name">';
			echo '<a href="' . esc_url( $order->get_view_order_url() ) . '" class="order-number">#' . esc_html( $order->get_order_number() ) . '</a>';
			echo '</div>';
			echo '</div>';
			echo '</td>';
			$date_created = $order->get_date_created();
			$date_string = $date_created ? $date_created->date( 'M j, Y' ) : __( 'N/A', 'b2b-sales-kit' );
			echo '<td>';
			echo '<div class="b2bsk-text-muted b2bsk-text-sm">' . esc_html( $date_string ) . '</div>';
			echo '</td>';
			echo '<td class="status-column">';
			echo '<span class="b2bsk-badge b2bsk-badge--' . esc_attr( $this->get_status_badge_variant( $status ) ) . '">' . esc_html( wc_get_order_status_name( $status ) ) . '</span>';
			echo '</td>';
			echo '<td class="price-column">';
			echo '<div class="b2bsk-price">' . wp_kses_post( $order->get_formatted_order_total() ) . '</div>';
			echo '</td>';
			echo '<td class="actions-column">';
			echo '<div class="b2bsk-flex b2bsk-items-center b2bsk-gap-8">';
			echo '<a href="' . esc_url( $order->get_view_order_url() ) . '" class="b2bsk-btn b2bsk-btn--secondary b2bsk-btn--small" aria-label="' . esc_attr( sprintf( __( 'View order %s', 'b2b-sales-kit' ), $order->get_order_number() ) ) . '">' . esc_html__( 'View', 'b2b-sales-kit' ) . '</a>';
			echo '<button class="b2bsk-btn b2bsk-btn--primary b2bsk-btn--small reorder-btn" data-order-id="' . esc_attr( $order->get_id() ) . '" aria-label="' . esc_attr( sprintf( __( 'Reorder from order %s', 'b2b-sales-kit' ), $order->get_order_number() ) ) . '">' . esc_html__( 'Re-order', 'b2b-sales-kit' ) . '</button>';
			echo '</div>';
			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody>';
		echo '</table>';
		echo '</div>';
		
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render Quote Status widget for dashboard.
	 * 
	 * Shows the status of recent quote requests.
	 * 
	 * @since 1.0.0
	 */
	public function render_quote_status_widget() {
		// Only show on dashboard tab
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
		if ( $active_tab !== 'dashboard' ) {
			return;
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return;
		}

		// Check if quotes module is active
		$quotes_module = b2bsk()->get_core()->get_module( 'quotes' );
		$quotes = array();

		if ( $quotes_module ) {
			// Get user's quotes if module is active
			$quotes = get_posts( array(
				'post_type' => 'b2bsk_quote',
				'post_status' => array( 'publish', 'private' ),
				'author' => $user_id,
				'orderby' => 'date',
				'order' => 'DESC',
				'posts_per_page' => 5,
			) );
		} else {
			// Fallback: Get draft orders marked as quotes
			$quotes = wc_get_orders( array(
				'customer' => $user_id,
				'status' => 'draft',
				'limit' => 5,
				'orderby' => 'date',
				'order' => 'DESC',
				'meta_query' => array(
					array(
						'key' => '_is_quote',
						'value' => 'yes',
					),
				),
			) );
		}

		if ( empty( $quotes ) ) {
			return;
		}

		echo '<div class="b2bsk-dashboard-widget quote-status">';
		echo '<h3>' . esc_html__( 'Quote Status', 'b2b-sales-kit' ) . '</h3>';
		echo '<div class="b2bsk-dashboard-widget-content">';
		
		// Add count header like reorder table
		echo '<div class="quote-status-header">';
		echo '<div class="count-text">';
		printf( _n( '%d active quote', '%d active quotes', count( $quotes ), 'b2b-sales-kit' ), count( $quotes ) );
		echo '</div>';
		echo '</div>';
		
		// Use unified table styling with container wrapper
		echo '<div class="b2bsk-table-container quote-status-table-container">';
		echo '<table class="b2bsk-table b2bsk-table--striped quote-status-table">';
		echo '<thead>';
		echo '<tr>';
		echo '<th>' . esc_html__( 'Quote', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Date', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'b2b-sales-kit' ) . '</th>';
		echo '<th class="price-column">' . esc_html__( 'Total', 'b2b-sales-kit' ) . '</th>';
		echo '<th class="actions-column">' . esc_html__( 'Actions', 'b2b-sales-kit' ) . '</th>';
		echo '</tr>';
		echo '</thead>';
		echo '<tbody>';

		foreach ( $quotes as $quote ) {
			// Handle both quote posts and draft orders
			if ( $quote instanceof \WC_Order ) {
				$quote_id = $quote->get_id();
				$quote_number = '#' . $quote_id;
				$quote_date = $quote->get_date_created();
				$quote_status = 'pending';
				$quote_total = $quote->get_formatted_order_total();
				$view_url = $quote->get_view_order_url();
			} else {
				$quote_id = $quote->ID;
				$quote_number = '#' . $quote_id;
				$quote_date = get_post_datetime( $quote );
				$quote_status = get_post_meta( $quote_id, '_quote_status', true ) ?: 'pending';
				$quote_total = wc_price( get_post_meta( $quote_id, '_quote_total', true ) ?: 0 );
				$view_url = wc_get_account_endpoint_url( 'quotes' ) . $quote_id;
			}

			$date_string = $quote_date ? $quote_date->format( 'M j, Y' ) : __( 'N/A', 'b2b-sales-kit' );
			
			echo '<tr data-quote-id="' . esc_attr( $quote_id ) . '">';
			echo '<td>';
			echo '<div class="b2bsk-product-info">';
			echo '<div class="b2bsk-product-name">';
			echo '<a href="' . esc_url( $view_url ) . '" class="quote-number">' . esc_html( $quote_number ) . '</a>';
			echo '</div>';
			echo '</div>';
			echo '</td>';
			echo '<td>';
			echo '<div class="b2bsk-text-muted b2bsk-text-sm">' . esc_html( $date_string ) . '</div>';
			echo '</td>';
			echo '<td class="status-column">';
			echo '<span class="b2bsk-badge b2bsk-badge--' . esc_attr( $this->get_quote_status_badge_variant( $quote_status ) ) . '">' . esc_html( ucfirst( $quote_status ) ) . '</span>';
			echo '</td>';
			echo '<td class="price-column">';
			echo '<div class="b2bsk-price">' . wp_kses_post( $quote_total ) . '</div>';
			echo '</td>';
			echo '<td class="actions-column">';
			echo '<div class="b2bsk-flex b2bsk-items-center b2bsk-gap-8">';
			echo '<a href="' . esc_url( $view_url ) . '" class="b2bsk-btn b2bsk-btn--secondary b2bsk-btn--small" aria-label="' . esc_attr( sprintf( __( 'View quote %s', 'b2b-sales-kit' ), $quote_number ) ) . '">' . esc_html__( 'View', 'b2b-sales-kit' ) . '</a>';
			
			// Add convert to order button for pending quotes
			if ( $quote_status === 'pending' ) {
				echo '<button class="b2bsk-btn b2bsk-btn--primary b2bsk-btn--small convert-quote-btn" data-quote-id="' . esc_attr( $quote_id ) . '" aria-label="' . esc_attr( sprintf( __( 'Convert quote %s to order', 'b2b-sales-kit' ), $quote_number ) ) . '">' . esc_html__( 'Convert to Order', 'b2b-sales-kit' ) . '</button>';
			}
			
			echo '</div>';
			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody>';
		echo '</table>';
		echo '</div>';
		
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render Export Actions widget for dashboard sidebar.
	 * 
	 * Provides export options for price lists and order history.
	 * 
	 * @since 1.0.0
	 */
	public function render_export_actions_widget() {
		// Only show on dashboard tab
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
		if ( $active_tab !== 'dashboard' ) {
			return;
		}

		\B2BSalesKit\Core\B2BSK_Template_Helpers::render_card( array(
			'title'   => __( 'Export Actions', 'b2b-sales-kit' ),
			'content' => $this->get_export_actions_content(),
			'class'   => 'b2bsk-dashboard-widget export-actions',
		) );
	}

	/**
	 * Get the content for export actions widget.
	 *
	 * @return string Widget content HTML.
	 */
	private function get_export_actions_content() {
		ob_start();
		echo '<div class="b2bsk-export-actions">';
		
		// Export Price List button
		if ( current_user_can( 'view_b2b_prices' ) || current_user_can( 'manage_woocommerce' ) ) {
			\B2BSalesKit\Core\B2BSK_Template_Helpers::render_button( array(
				'text'       => __( 'Export Price List', 'b2b-sales-kit' ),
				'type'       => 'button',
				'variant'    => 'secondary',
				'icon'       => 'download',
				'full'       => true,
				'class'      => 'b2bsk-mb-1',
				'attributes' => array( 'id' => 'export-price-list-btn' ),
			) );
		}
		
		// Export Order History button
		\B2BSalesKit\Core\B2BSK_Template_Helpers::render_button( array(
			'text'       => __( 'Export Order History', 'b2b-sales-kit' ),
			'type'       => 'button',
			'variant'    => 'secondary',
			'icon'       => 'media-spreadsheet',
			'full'       => true,
			'class'      => 'b2bsk-mb-1',
			'attributes' => array( 'id' => 'export-order-history-btn' ),
		) );
		
		// Export Purchase Lists button
		\B2BSalesKit\Core\B2BSK_Template_Helpers::render_button( array(
			'text'       => __( 'Export Purchase Lists', 'b2b-sales-kit' ),
			'type'       => 'button',
			'variant'    => 'secondary',
			'icon'       => 'archive',
			'full'       => true,
			'attributes' => array( 'id' => 'export-purchase-lists-btn' ),
		) );
		
		echo '</div>';
		
		echo '<div class="export-note">';
		echo '<p class="b2bsk-text-muted">' . esc_html__( 'Export data in CSV format for analysis or backup.', 'b2b-sales-kit' ) . '</p>';
		echo '</div>';
		
		return ob_get_clean();
	}

	/**
	 * Render Re-order Pad content for the B2B Portal tab.
	 * 
	 * This renders the same content as the standalone page but within
	 * the unified B2B Portal context.
	 * 
	 * @since 1.0.0
	 */
	public function render_reorder_portal_content() {
		// Get purchase history data
		$past_orders = $this->get_purchase_history_data();

		// Load template
		wc_get_template(
			'reorder-pad-template.php',
			array(
				'past_orders' => $past_orders,
			),
			'b2b-sales-kit/reorder/',
			B2B_SALES_KIT_DIR . 'includes/modules/reorder/templates/'
		);
	}

	/**
	 * Unified variation-aware AJAX handler for the ordering suite.
	 *
	 * @since 1.16.0
	 */
	public function ajax_unified_add_to_cart() {
		nocache_headers();
		if ( ! check_ajax_referer( 'b2bsk_ordering_suite_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'b2b-sales-kit' ) ), 403 );
			return;
		}
		if ( ! is_user_logged_in() || ! current_user_can( 'read' ) ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in to add items to cart.', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$items_json = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		if ( strlen( $items_json ) > \B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Line_Validator::MAX_BODY_BYTES ) {
			wp_send_json_error( array( 'message' => __( 'The request is too large.', 'b2b-sales-kit' ) ), 413 );
			return;
		}
		$items = json_decode( $items_json, true );
		if ( ! is_array( $items ) || empty( $items ) || count( $items ) > \B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Line_Validator::MAX_ITEMS ) {
			wp_send_json_error( array( 'message' => __( 'No valid items were provided.', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		if ( ! function_exists( 'WC' ) ) {
			wp_send_json_error( array( 'message' => __( 'WooCommerce is not available.', 'b2b-sales-kit' ) ), 500 );
			return;
		}
		if ( ! did_action( 'woocommerce_init' ) && method_exists( WC(), 'init' ) ) WC()->init();
		if ( ! WC()->session && method_exists( WC(), 'initialize_session' ) ) WC()->initialize_session();
		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) wc_load_cart();
		if ( ! WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'The cart is not available.', 'b2b-sales-kit' ) ), 500 );
			return;
		}

		$user_id = get_current_user_id();
		$validator = new \B2BSalesKit\Modules\QuickOrder\B2BSK_QuickOrder_Line_Validator();
		$validation = $validator->validate_items(
			$items,
			$user_id,
			0,
			array(
				'require_attributes' => false,
				'allow_legacy_variation' => true,
				'check_visibility' => true,
				'check_existing_cart' => true,
			)
		);
		if ( empty( $validation['items'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No valid items could be added to the cart.', 'b2b-sales-kit' ), 'results' => $validation['failures'], 'failed_items' => $validation['failures'] ), 400 );
			return;
		}

		$clear_cart = isset( $_POST['clear_cart'] ) && filter_var( wp_unslash( $_POST['clear_cart'] ), FILTER_VALIDATE_BOOLEAN );
		if ( $clear_cart ) WC()->cart->empty_cart();
		$results = $validation['failures'];
		$added_lines = 0;
		$added_quantity = 0;
		foreach ( $validation['items'] as $line ) {
			try {
				$cart_key = $line['variation_id']
					? WC()->cart->add_to_cart( $line['product_id'], $line['quantity'], $line['variation_id'], $line['variation'] )
					: WC()->cart->add_to_cart( $line['product_id'], $line['quantity'] );
				if ( $cart_key ) {
					$added_lines++;
					$added_quantity += (int) $line['quantity'];
					$results[] = array( 'client_key' => $line['client_key'], 'status' => 'added', 'product_id' => $line['product_id'], 'variation_id' => $line['variation_id'], 'quantity' => (int) $line['quantity'] );
				} else {
					$results[] = $validator->failure( $line, 0, 'woocommerce_rejected' );
					wc_clear_notices();
				}
			} catch ( \Throwable $error ) {
				$results[] = $validator->failure( $line, 0, 'woocommerce_rejected' );
			}
		}
		if ( method_exists( WC()->cart, 'calculate_totals' ) ) WC()->cart->calculate_totals();
		$response = array(
			'success' => $added_lines > 0,
			'added_items' => $added_lines,
			'added_quantity' => $added_quantity,
			'results' => $results,
			'cart_url' => wc_get_cart_url(),
			'message' => sprintf( _n( '%d line added (%d item).', '%d lines added (%d items).', $added_lines, 'b2b-sales-kit' ), $added_lines, $added_quantity ),
		);
		$response['warnings'] = array_values( array_filter( $results, function( $result ) { return isset( $result['status'] ) && 'failed' === $result['status']; } ) );
		if ( $added_lines > 0 ) {
			wp_send_json_success( $response );
		} else {
			wp_send_json_error( $response, 400 );
		}
	}

	/**
	 * Legacy unified handler retained for older direct callers.
	 *
	 * @since 1.0.0
	 */
	public function ajax_unified_add_to_cart_legacy() {
		// Security check: Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_ordering_suite_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Security verification failed. Please refresh the page and try again.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Capability check: User must be logged in and able to shop
		if ( ! is_user_logged_in() || ! current_user_can( 'read' ) ) {
			wp_send_json_error( array( 
				'message' => __( 'You must be logged in to add items to cart.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Get and validate input
		$items_json = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		$items = json_decode( $items_json, true );

		if ( ! is_array( $items ) || empty( $items ) ) {
			wp_send_json_error( array( 
				'message' => __( 'No items provided.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		// Sanitize and validate each item
		$validated_items = array();
		$validation_errors = array();

		foreach ( $items as $index => $item ) {
			// Check required fields
			if ( ! isset( $item['product_id'] ) || ! isset( $item['quantity'] ) ) {
				$validation_errors[] = sprintf( __( 'Item %d is missing required fields.', 'b2b-sales-kit' ), $index + 1 );
				continue;
			}

			$product_id = absint( $item['product_id'] );
			$quantity = absint( $item['quantity'] );

			// Validate product ID and quantity
			if ( $product_id <= 0 ) {
				$validation_errors[] = sprintf( __( 'Item %d has invalid product ID.', 'b2b-sales-kit' ), $index + 1 );
				continue;
			}

			if ( $quantity <= 0 ) {
				$validation_errors[] = sprintf( __( 'Item %d has invalid quantity.', 'b2b-sales-kit' ), $index + 1 );
				continue;
			}

			// Get the product
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				$validation_errors[] = sprintf( __( 'Product %d not found.', 'b2b-sales-kit' ), $product_id );
				continue;
			}

			// Check if product is purchasable
			if ( ! $product->is_purchasable() ) {
				$validation_errors[] = sprintf( __( '"%s" cannot be purchased.', 'b2b-sales-kit' ), $product->get_name() );
				continue;
			}

			// Check stock status
			if ( ! $product->is_in_stock() ) {
				$validation_errors[] = sprintf( __( '"%s" is out of stock.', 'b2b-sales-kit' ), $product->get_name() );
				continue;
			}

			// Check quantity limits
			if ( $product->managing_stock() ) {
				$max_qty = $product->get_stock_quantity();
				if ( $quantity > $max_qty ) {
					$validation_errors[] = sprintf( 
						__( 'Only %d units of "%s" are available.', 'b2b-sales-kit' ), 
						$max_qty, 
						$product->get_name() 
					);
					continue;
				}
			}

			// Apply B2B visibility check
			$user_id = get_current_user_id();
			if ( ! B2BSK_Helper::is_product_visible_to_user( $product_id, $user_id ) ) {
				$validation_errors[] = sprintf( __( 'You do not have permission to purchase "%s".', 'b2b-sales-kit' ), $product->get_name() );
				continue;
			}

			// Item passed all checks
			$validated_items[] = array(
				'product_id' => $product_id,
				'quantity'   => $quantity,
				'product'    => $product
			);
		}

		// If no valid items, return error
		if ( empty( $validated_items ) ) {
			$error_message = __( 'No valid items to add to cart.', 'b2b-sales-kit' );
			if ( ! empty( $validation_errors ) ) {
				$error_message .= ' ' . implode( ' ', $validation_errors );
			}
			wp_send_json_error( array( 'message' => $error_message ), 400 );
			return;
		}

		// Clear cart first (based on ordering suite behavior)
		WC()->cart->empty_cart();

		// Add validated items to cart
		$added_items = array();
		$add_errors = array();

		foreach ( $validated_items as $item ) {
			try {
				$cart_item_key = WC()->cart->add_to_cart( 
					$item['product_id'], 
					$item['quantity'] 
				);

				if ( $cart_item_key ) {
					$added_items[] = array(
						'product_id' => $item['product_id'],
						'name'       => $item['product']->get_name(),
						'quantity'   => $item['quantity']
					);
				} else {
					$add_errors[] = sprintf( 
						__( 'Failed to add "%s" to cart.', 'b2b-sales-kit' ), 
						$item['product']->get_name() 
					);
				}
			} catch ( \Exception $e ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( 'B2B Sales Kit: Reorder add item exception for product ' . $item['product']->get_id() . ': ' . $e->getMessage() );
				}
				$add_errors[] = sprintf( 
					__( 'Failed to add "%s" to cart.', 'b2b-sales-kit' ), 
					$item['product']->get_name()
				);
			}
		}

		// Prepare response
		if ( ! empty( $added_items ) ) {
			$response = array(
				'success'     => true,
				'message'     => sprintf( 
					_n( '%d item added to cart.', '%d items added to cart.', count( $added_items ), 'b2b-sales-kit' ), 
					count( $added_items ) 
				),
				'cart_url'    => wc_get_cart_url(),
				'added_items' => $added_items
			);

			// Include warnings if some items failed
			if ( ! empty( $validation_errors ) || ! empty( $add_errors ) ) {
				$response['warnings'] = array_merge( $validation_errors, $add_errors );
			}

			wp_send_json_success( $response );
		} else {
			// All items failed
			$error_message = __( 'Failed to add items to cart.', 'b2b-sales-kit' );
			if ( ! empty( $add_errors ) ) {
				$error_message .= ' ' . implode( ' ', $add_errors );
			}
			wp_send_json_error( array( 'message' => $error_message ), 500 );
		}
	}

	/**
	 * AJAX handler for getting order items.
	 * 
	 * @since 1.0.0
	 */
	public function ajax_get_order_items() {
		// Security check
		if ( ! check_ajax_referer( 'b2bsk_dashboard_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Security verification failed.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Get order ID
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		if ( ! $order_id ) {
			wp_send_json_error( array( 
				'message' => __( 'Invalid order ID.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		// Get order
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array( 
				'message' => __( 'Order not found.', 'b2b-sales-kit' ) 
			), 404 );
			return;
		}

		// Check permissions - user must own the order
		$current_user_id = get_current_user_id();
		if ( ! is_user_logged_in() || ( (int) $order->get_customer_id() !== $current_user_id && ! current_user_can( 'manage_woocommerce' ) ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Access denied.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Get order items
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				continue;
			}

			$items[] = array(
				'product_id' => $product->get_id(),
				'quantity' => $item->get_quantity(),
			);
		}

		if ( empty( $items ) ) {
			wp_send_json_error( array( 
				'message' => __( 'No valid items found in this order.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		wp_send_json_success( array( 'items' => $items ) );
	}

	/**
	 * AJAX handler for getting order details for accordion view.
	 * 
	 * @since 1.0.0
	 */
	public function ajax_get_order_details() {
		// Security check
		if ( ! check_ajax_referer( 'b2bsk_dashboard_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Security verification failed.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Get order ID
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		if ( ! $order_id ) {
			wp_send_json_error( array( 
				'message' => __( 'Invalid order ID.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		// Get order
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array( 
				'message' => __( 'Order not found.', 'b2b-sales-kit' ) 
			), 404 );
			return;
		}

		// Check permissions - user must own the order
		$current_user_id = get_current_user_id();
		if ( ! is_user_logged_in() || ( (int) $order->get_customer_id() !== $current_user_id && ! current_user_can( 'manage_woocommerce' ) ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Access denied.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Build order details HTML
		ob_start();
		?>
		<div class="order-details-accordion">
			<h4><?php printf( esc_html__( 'Order #%s Details', 'b2b-sales-kit' ), $order->get_order_number() ); ?></h4>
			
			<table class="b2bsk-table order-items-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Quantity', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Price', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Total', 'b2b-sales-kit' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $order->get_items() as $item ) : ?>
						<?php
						$product = $item->get_product();
						if ( ! $product ) {
							continue;
						}
						?>
						<tr>
							<td><?php echo esc_html( $item->get_name() ); ?></td>
							<td><?php echo esc_html( $item->get_quantity() ); ?></td>
							<td><?php echo wp_kses_post( wc_price( $order->get_item_subtotal( $item ) ) ); ?></td>
							<td><?php echo wp_kses_post( wc_price( $order->get_line_total( $item ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
				<tfoot>
					<tr>
						<th colspan="3"><?php esc_html_e( 'Subtotal', 'b2b-sales-kit' ); ?></th>
						<td><?php echo wp_kses_post( wc_price( $order->get_subtotal() ) ); ?></td>
					</tr>
					<?php if ( $order->get_shipping_total() > 0 ) : ?>
					<tr>
						<th colspan="3"><?php esc_html_e( 'Shipping', 'b2b-sales-kit' ); ?></th>
						<td><?php echo wp_kses_post( wc_price( $order->get_shipping_total() ) ); ?></td>
					</tr>
					<?php endif; ?>
					<?php if ( $order->get_total_tax() > 0 ) : ?>
					<tr>
						<th colspan="3"><?php esc_html_e( 'Tax', 'b2b-sales-kit' ); ?></th>
						<td><?php echo wp_kses_post( wc_price( $order->get_total_tax() ) ); ?></td>
					</tr>
					<?php endif; ?>
					<tr class="order-total">
						<th colspan="3"><?php esc_html_e( 'Total', 'b2b-sales-kit' ); ?></th>
						<td><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></td>
					</tr>
				</tfoot>
			</table>
		</div>
		<?php
		$html = ob_get_clean();

		wp_send_json_success( array( 'html' => $html ) );
	}

	/**
	 * AJAX handler for creating a cart link.
	 * 
	 * @since 1.0.0
	 */
	public function ajax_create_cart_link() {
		// Security check
		if ( ! check_ajax_referer( 'b2bsk_order_actions_nonce', 'nonce', false ) || ! is_user_logged_in() ) {
			wp_send_json_error( array( 
				'message' => __( 'Security verification failed.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Get items
		$items_json = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		$items = json_decode( $items_json, true );

		if ( ! is_array( $items ) || empty( $items ) ) {
			wp_send_json_error( array( 
				'message' => __( 'No items provided.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		// Generate share token
		$share_token = wp_generate_password( 32, false );
		
		// Get current user info
		$current_user_id = get_current_user_id();
		$user_group_id = B2BSK_Helper::get_user_group( $current_user_id );

		// Create purchase list post
		$post_data = array(
			'post_title' => sprintf( __( 'Cart Link - %s', 'b2b-sales-kit' ), current_time( 'mysql' ) ),
			'post_status' => 'private',
			'post_type' => 'b2bsk_plist',
			'post_author' => $current_user_id,
		);

		$list_id = wp_insert_post( $post_data );

		if ( is_wp_error( $list_id ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Failed to create cart link.', 'b2b-sales-kit' ) 
			), 500 );
			return;
		}

		// Save metadata
		update_post_meta( $list_id, '_b2bsk_share_token', $share_token );
		update_post_meta( $list_id, '_b2bsk_expires', time() + ( 7 * DAY_IN_SECONDS ) ); // 7 days expiry
		update_post_meta( $list_id, '_b2bsk_cart_link_type', 'user_generated' );
		update_post_meta( $list_id, '_b2bsk_group_id', $user_group_id );
		
		// Process and save items with pricing
		$processed_items = array();
		foreach ( $items as $item ) {
			$product_id = absint( $item['product_id'] );
			$quantity = absint( $item['quantity'] );
			
			// Get group-specific pricing
			$price = B2BSK_Helper::get_product_group_price( $product_id, $user_group_id );
			
			$processed_items[] = array(
				'product_id' => $product_id,
				'quantity' => $quantity,
				'variation_id' => isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0,
				'price' => $price,
			);
		}
		
		update_post_meta( $list_id, '_b2bsk_list_items', $processed_items );

		// Generate cart link URL
		$cart_link = home_url( '/cart-link/' . $share_token );

		wp_send_json_success( array( 
			'cart_link' => $cart_link,
			'message' => __( 'Cart link created successfully!', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * AJAX handler for creating a quote request.
	 * 
	 * @since 1.0.0
	 */
	public function ajax_create_quote_request() {
		// Security check
		if ( ! check_ajax_referer( 'b2bsk_order_actions_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Security verification failed.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Get items
		$items_json = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		$items = json_decode( $items_json, true );

		if ( ! is_array( $items ) || empty( $items ) ) {
			wp_send_json_error( array( 
				'message' => __( 'No items provided.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		// Get current user info
		$current_user_id = get_current_user_id();
		$user_group_id = B2BSK_Helper::get_user_group( $current_user_id );

		// Check if quotes module is active
		$quotes_module = b2bsk()->get_core()->get_module( 'quotes' );
		
		if ( $quotes_module && method_exists( 'B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT', 'create_quote_request' ) ) {
			// Use quotes module to create quote
			$quote_id = \B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::create_quote_request( array(
				'customer_id' => $current_user_id,
				'items' => $items,
				'group_id' => $user_group_id,
				'source' => 'b2b_portal',
			) );

			if ( $quote_id ) {
				wp_send_json_success( array( 
					'message' => __( 'Quote request created successfully!', 'b2b-sales-kit' ),
					'quote_url' => wc_get_account_endpoint_url( 'quotes' ) . $quote_id,
				) );
			} else {
				wp_send_json_error( array( 
					'message' => __( 'Failed to create quote request.', 'b2b-sales-kit' ) 
				), 500 );
			}
		} else {
			// Fallback: Create draft order as quote
			$order = wc_create_order( array(
				'customer_id' => $current_user_id,
				'status' => 'draft',
			) );

			if ( is_wp_error( $order ) ) {
				wp_send_json_error( array( 
					'message' => __( 'Failed to create quote.', 'b2b-sales-kit' ) 
				), 500 );
				return;
			}

			// Add items to order
			foreach ( $items as $item ) {
				$product_id = absint( $item['product_id'] );
				$quantity = absint( $item['quantity'] );
				$product = wc_get_product( $product_id );
				
				if ( $product ) {
					$order->add_product( $product, $quantity );
				}
			}

			// Add order note
			$order->add_order_note( __( 'Quote request created from B2B Portal', 'b2b-sales-kit' ) );
			$order->save();

			wp_send_json_success( array( 
				'message' => __( 'Quote created successfully!', 'b2b-sales-kit' ),
			) );
		}
	}


	/**
	 * AJAX handler for exporting order history (customer-facing)
	 */
	public function ajax_export_order_history() {
		// Verify nonce
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_order_actions_nonce' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Only allow logged-in B2B users to export their own order history
		if ( ! is_user_logged_in() || ! B2BSK_Helper::is_b2b_user() ) {
			wp_die( __( 'Access denied.', 'b2b-sales-kit' ) );
		}

		$current_user_id = get_current_user_id();
		
		// Cap export size — full history downloads must not load unlimited orders.
		$orders = wc_get_orders( array(
			'customer_id' => $current_user_id,
			'status'      => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
			'limit'       => 200,
			'orderby'     => 'date',
			'order'       => 'DESC',
		) );

		// Set headers for CSV download
		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename="my-order-history-' . date( 'Y-m-d' ) . '.csv"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Output CSV
		$output = fopen( 'php://output', 'w' );

		// CSV headers
		fputcsv( $output, array(
			__( 'Order ID', 'b2b-sales-kit' ),
			__( 'Date', 'b2b-sales-kit' ),
			__( 'Status', 'b2b-sales-kit' ),
			__( 'Total', 'b2b-sales-kit' ),
			__( 'Items', 'b2b-sales-kit' ),
		) );

		// Process orders
		foreach ( $orders as $order ) {
			$items_summary = array();
			foreach ( $order->get_items() as $item ) {
				$product = $item->get_product();
				$items_summary[] = sprintf( '%s (x%d)', 
					$product ? $product->get_name() : $item->get_name(), 
					$item->get_quantity() 
				);
			}

			fputcsv( $output, array(
				$order->get_order_number(),
				$order->get_date_created()->format( 'Y-m-d H:i:s' ),
				wc_get_order_status_name( $order->get_status() ),
				$order->get_formatted_order_total(),
				implode( '; ', $items_summary ),
			) );
		}

		fclose( $output );
		exit;
	}

	/**
	 * AJAX handler for exporting price list (customer-facing - filtered by user's group)
	 */
	public function ajax_export_price_list() {
		// Verify nonce
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_order_actions_nonce' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check permissions - B2B users can export their group's prices
		if ( ! is_user_logged_in() || ! B2BSK_Helper::is_b2b_user() ) {
			wp_die( __( 'Access denied.', 'b2b-sales-kit' ) );
		}

		$current_user_id = get_current_user_id();
		$user_group_id = B2BSK_Helper::get_user_group( $current_user_id );
		
		if ( ! $user_group_id ) {
			wp_die( __( 'No group assigned to your account.', 'b2b-sales-kit' ) );
		}

		// Get all published products
		$products = wc_get_products( array(
			'status' => 'publish',
			'limit' => -1,
		) );

		// Set headers for CSV download
		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename="my-price-list-' . date( 'Y-m-d' ) . '.csv"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Output CSV
		$output = fopen( 'php://output', 'w' );

		// CSV headers
		fputcsv( $output, array(
			__( 'Product ID', 'b2b-sales-kit' ),
			__( 'SKU', 'b2b-sales-kit' ),
			__( 'Product Name', 'b2b-sales-kit' ),
			__( 'Regular Price', 'b2b-sales-kit' ),
			__( 'Your Group Price', 'b2b-sales-kit' ),
			__( 'Group', 'b2b-sales-kit' ),
		) );

		$group_name = get_the_title( $user_group_id );

		// Process products
		foreach ( $products as $product ) {
			// Skip products user can't see
			if ( ! B2BSK_Helper::is_product_visible_to_user( $product->get_id(), $current_user_id ) ) {
				continue;
			}

			// Get group-specific price for this user
			$group_price = B2BSK_Helper::get_product_group_price( $product->get_id(), $user_group_id );
			
			fputcsv( $output, array(
				$product->get_id(),
				$product->get_sku(),
				$product->get_name(),
				$product->get_regular_price(),
				$group_price ? $group_price : $product->get_price(),
				$group_name,
			) );
		}

		fclose( $output );
		exit;
	}

	/**
	 * Get badge variant class for order status.
	 *
	 * @param string $status Order status.
	 * @return string Badge variant class.
	 */
	private function get_status_badge_variant( $status ) {
		$status_map = array(
			'completed'   => 'success',
			'processing'  => 'primary',
			'on-hold'     => 'warning',
			'pending'     => 'secondary',
			'cancelled'   => 'danger',
			'refunded'    => 'secondary',
			'failed'      => 'danger',
		);

		return isset( $status_map[ $status ] ) ? $status_map[ $status ] : 'secondary';
	}

	/**
	 * Get badge variant class for quote status.
	 *
	 * @param string $status Quote status.
	 * @return string Badge variant class.
	 */
	private function get_quote_status_badge_variant( $status ) {
		$status_map = array(
			'pending'   => 'warning',
			'accepted'  => 'success',
			'rejected'  => 'danger',
			'expired'   => 'secondary',
		);

		return isset( $status_map[ $status ] ) ? $status_map[ $status ] : 'secondary';
	}
}
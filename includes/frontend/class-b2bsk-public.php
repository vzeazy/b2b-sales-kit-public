<?php
/**
 * Public-facing functionality of the plugin.
 *
 * Handles frontend functionality including scripts, styles, and user-facing features.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Frontend
 */

namespace B2BSalesKit\Frontend;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Public class.
 */
class B2BSK_Public {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->init_hooks();
		$this->maybe_flush_rewrite_rules();
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Enqueue scripts and styles.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		
		// Add body classes.
		add_filter( 'body_class', array( $this, 'add_body_classes' ) );
		
		// WooCommerce hooks.
		add_action( 'init', array( $this, 'init_woocommerce_hooks' ) );
		
		// Custom endpoints.
		add_action( 'init', array( $this, 'add_custom_endpoints' ) );
		
		// Handle endpoint content.
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_account_menu_items' ) );
		add_action( 'woocommerce_account_b2b-dashboard_endpoint', array( $this, 'render_b2b_dashboard' ) );
		
		// Register endpoints with WooCommerce
		add_filter( 'woocommerce_get_query_vars', array( $this, 'add_query_vars' ) );
		
		// Also add to WooCommerce endpoints for proper recognition
		add_filter( 'woocommerce_get_endpoints', array( $this, 'add_wc_endpoints' ) );
		
		// Debug endpoint status on admin pages when debug logging is active.
		if ( is_admin() && defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			add_action( 'admin_notices', array( $this, 'debug_endpoint_status' ) );
		}
		
		// Content filters.
		add_filter( 'the_content', array( $this, 'filter_content' ) );
		
		// Price display modifications.
		add_filter( 'woocommerce_get_price_html', array( $this, 'modify_price_display' ), 10, 2 );
		
		// Add to cart modifications.
		add_filter( 'woocommerce_is_purchasable', array( $this, 'modify_purchasable' ), 10, 2 );
		
		// Login/logout redirects.
		add_filter( 'woocommerce_login_redirect', array( $this, 'login_redirect' ), 10, 2 );
		add_filter( 'wp_logout_url', array( $this, 'logout_redirect' ) );
		
		// Dashboard account links.
		add_action( 'b2bsk_dashboard_sidebar_account', array( $this, 'add_account_links' ), 100 );
	}

	/**
	 * Enqueue public scripts and styles.
	 */
	public function enqueue_scripts() {
		// Main public stylesheet.
		wp_enqueue_style(
			'b2bsk-public',
			B2B_SALES_KIT_URL . 'assets/css/public.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		// Enqueue dashboard CSS on B2B dashboard endpoint
		if ( is_account_page() && is_wc_endpoint_url( 'b2b-dashboard' ) ) {
			// Portal core styles
			wp_enqueue_style(
				'b2bsk-portal',
				B2B_SALES_KIT_URL . 'assets/css/b2b-portal.css',
				array( 'b2bsk-public' ),
				B2B_SALES_KIT_VERSION
			);
			
			// Unified design system - replaces table-styles, ordering-suite, and order-summary-widget
			wp_enqueue_style(
				'b2bsk-shared-design-system',
				B2B_SALES_KIT_URL . 'assets/css/shared-design-system.css',
				array( 'b2bsk-portal' ),
				B2B_SALES_KIT_VERSION
			);
			
			// Dashboard widget styles
			wp_enqueue_style(
				'b2bsk-dashboard',
				B2B_SALES_KIT_URL . 'assets/css/b2b-dashboard.css',
				array( 'b2bsk-shared-design-system' ),
				B2B_SALES_KIT_VERSION
			);
			
			// Get active tab
			$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
			
			// Enqueue reorder-specific styles and script for the reorder tab
			if ( $active_tab === 'reorder' ) {
				wp_enqueue_style(
					'b2bsk-reorder-styles',
					B2B_SALES_KIT_URL . 'assets/css/reorder-styles.css',
					array( 'b2bsk-shared-design-system' ),
					B2B_SALES_KIT_VERSION
				);
				
				// Enqueue reorder functionality script
				wp_enqueue_script(
					'b2bsk-reorder',
					B2B_SALES_KIT_URL . 'assets/js/reorder.js',
					array( 'jquery', 'b2bsk-liveorder' ),
					B2B_SALES_KIT_VERSION,
					true
				);
			}
			
			// LiveOrder.js - shared state management (needed for all dashboard tabs)
			wp_enqueue_script(
				'b2bsk-liveorder',
				B2B_SALES_KIT_URL . 'assets/js/modules/LiveOrder.js',
				array(),
				B2B_SALES_KIT_VERSION,
				true
			);
			
			// Enqueue scripts for ordering tabs
			if ( in_array( $active_tab, array( 'quickorder', 'reorder', 'purchaselists' ), true ) ) {
				
				// UnifiedOrderSidebar.js
				wp_enqueue_script(
					'b2bsk-unified-order-sidebar',
					B2B_SALES_KIT_URL . 'assets/js/modules/UnifiedOrderSidebar.js',
					array( 'jquery', 'b2bsk-liveorder' ),
					B2B_SALES_KIT_VERSION,
					true
				);
				
				// Quick Order React App (only for quickorder tab)
				if ( $active_tab === 'quickorder' ) {
					// Get asset dependencies from the built PHP file
					$asset_file = B2B_SALES_KIT_DIR . 'includes/modules/quickorder/assets/dist/index.asset.php';
					$asset = file_exists( $asset_file ) 
						? require( $asset_file )
						: array( 'dependencies' => array( 'wp-element', 'wp-i18n' ), 'version' => B2B_SALES_KIT_VERSION );

					// Enqueue Quick Order React app
					wp_enqueue_script(
						'b2bsk-quickorder-script',
						B2B_SALES_KIT_URL . 'includes/modules/quickorder/assets/dist/index.js',
						$asset['dependencies'],
						$asset['version'],
						true
					);

					// Enqueue Quick Order styles
					wp_enqueue_style(
						'b2bsk-quickorder-style',
						B2B_SALES_KIT_URL . 'includes/modules/quickorder/assets/dist/index.css',
						array(),
						$asset['version']
					);

					// Localize the React app data
					wp_localize_script(
						'b2bsk-quickorder-script',
						'b2bsk_quick_order_data',
						array(
							'api_url'         => rest_url( 'b2b-sales-kit/v1/quick-order/' ),
							'nonce'           => wp_create_nonce( 'wp_rest' ),
							'ajax_url'        => admin_url( 'admin-ajax.php' ),
							'user_id'         => get_current_user_id(),
							'currency'        => get_woocommerce_currency(),
							'currency_symbol' => get_woocommerce_currency_symbol(),
							'price_decimals'  => wc_get_price_decimals(),
						)
					);
				}
				
				// B2B Portal Integration
				$integration_deps = array( 'jquery', 'b2bsk-liveorder', 'b2bsk-unified-order-sidebar' );
				if ( $active_tab === 'quickorder' ) {
					$integration_deps[] = 'b2bsk-quickorder-script';
				}
				
				wp_enqueue_script(
					'b2bsk-portal-integration',
					B2B_SALES_KIT_URL . 'assets/js/b2b-portal-integration.js',
					$integration_deps,
					B2B_SALES_KIT_VERSION,
					true
				);
				
				// Localize portal data
				wp_localize_script(
					'b2bsk-portal-integration',
					'b2bsk_portal',
					array(
						'ajax_url' => admin_url( 'admin-ajax.php' ),
						'nonce' => wp_create_nonce( 'b2bsk_ordering_suite_nonce' ),
						'currency_symbol' => get_woocommerce_currency_symbol(),
						'currency_decimals' => wc_get_price_decimals()
					)
				);
			}
		}

		// Main public script.
		wp_enqueue_script(
			'b2bsk-public',
			B2B_SALES_KIT_URL . 'assets/js/public.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		// Localize script for AJAX.
		wp_localize_script(
			'b2bsk-public',
			'b2bsk_public',
			array(
				'ajax_url'        => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( 'b2bsk_public' ),
				'is_b2b_user'     => is_user_logged_in() ? B2BSK_Helper::is_b2b_user() : false,
				'user_group_id'   => is_user_logged_in() ? B2BSK_Helper::get_user_group() : 0,
				'strings'         => array(
					'loading'         => __( 'Loading...', 'b2b-sales-kit' ),
					'error'           => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
					'login_required'  => __( 'Please log in to continue.', 'b2b-sales-kit' )
				)
			)
		);

		// Load additional scripts for B2B users.
		if ( is_user_logged_in() && B2BSK_Helper::is_b2b_user() ) {
			wp_enqueue_script(
				'b2bsk-b2b',
				B2B_SALES_KIT_URL . 'assets/js/b2b.js',
				array( 'b2bsk-public' ),
				B2B_SALES_KIT_VERSION,
				true
			);
		}
	}

	/**
	 * Add body classes.
	 *
	 * @param array $classes Existing body classes.
	 * @return array Modified body classes.
	 */
	public function add_body_classes( $classes ) {
		// Add plugin class.
		$classes[] = 'b2bsk-enabled';

		// User-specific classes.
		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			
			if ( B2BSK_Helper::is_b2b_user( $user_id ) ) {
				$classes[] = 'b2bsk-b2b-user';
				
				// Group-specific classes.
				$group_id = B2BSK_Helper::get_user_group( $user_id );
				if ( $group_id ) {
					$classes[] = 'b2bsk-group-' . $group_id;
					
					$group = get_post( $group_id );
					if ( $group ) {
						$classes[] = 'b2bsk-group-' . sanitize_html_class( $group->post_name );
					}
				}
				
				// Account type classes.
				if ( B2BSK_Helper::is_subaccount( $user_id ) ) {
					$classes[] = 'b2bsk-subaccount';
				}
				
				// Approval status.
				if ( ! B2BSK_Helper::is_approved( $user_id ) ) {
					$classes[] = 'b2bsk-pending-approval';
				}
			} else {
				$classes[] = 'b2bsk-b2c-user';
			}
		} else {
			$classes[] = 'b2bsk-guest-user';
		}

		return $classes;
	}

	/**
	 * Initialize WooCommerce-specific hooks.
	 */
	public function init_woocommerce_hooks() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Shop page modifications.
		add_action( 'woocommerce_before_shop_loop', array( $this, 'before_shop_loop' ) );
		add_action( 'woocommerce_after_shop_loop', array( $this, 'after_shop_loop' ) );
		
		// Product page modifications.
		add_action( 'woocommerce_single_product_summary', array( $this, 'before_product_summary' ), 6 );
		
		// Cart modifications.
		add_action( 'woocommerce_before_cart', array( $this, 'before_cart' ) );
		
		// Checkout modifications.
		add_action( 'woocommerce_before_checkout_form', array( $this, 'before_checkout' ) );
		
		// My Account modifications.
		add_action( 'woocommerce_before_account_navigation', array( $this, 'before_account_navigation' ) );
		
		// Template override for full-page B2B Portal
		add_filter( 'template_include', array( $this, 'maybe_override_b2b_portal_template' ), 99 );
	}

	/**
	 * Add custom WooCommerce endpoints.
	 */
	public function add_custom_endpoints() {
		// Prevent duplicate endpoint registration
		static $endpoints_added = false;
		if ( $endpoints_added ) {
			return;
		}
		$endpoints_added = true;
		
		// B2B-specific endpoints.
		add_rewrite_endpoint( 'b2b-dashboard', EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( 'subaccounts', EP_ROOT | EP_PAGES );
		// Quote endpoints are handled by the quotes module
		add_rewrite_endpoint( 'group-orders', EP_ROOT | EP_PAGES );
		
	}

	/**
	 * Add endpoints to WooCommerce query vars.
	 *
	 * @param array $vars Query vars.
	 * @return array Modified query vars.
	 */
	public function add_query_vars( $vars ) {
		
		$vars['b2b-dashboard'] = 'b2b-dashboard';
		$vars['subaccounts'] = 'subaccounts';
		$vars['group-orders'] = 'group-orders';
		
		
		return $vars;
	}

	/**
	 * Add endpoints to WooCommerce endpoints array.
	 *
	 * @param array $endpoints Existing endpoints.
	 * @return array Modified endpoints.
	 */
	public function add_wc_endpoints( $endpoints ) {
		$endpoints['b2b-dashboard'] = 'b2b-dashboard';
		$endpoints['subaccounts'] = 'subaccounts';
		$endpoints['group-orders'] = 'group-orders';
		
		return $endpoints;
	}

	/**
	 * Add custom menu items to My Account.
	 *
	 * @param array $items Existing menu items.
	 * @return array Modified menu items.
	 */
	public function add_account_menu_items( $items ) {
		if ( ! is_user_logged_in() ) {
			return $items;
		}
		
		// Only show B2B menu items to B2B users
		if ( ! B2BSK_Helper::is_b2b_user() ) {
			return $items;
		}

		// Insert B2B items after orders.
		$new_items = array();
		foreach ( $items as $key => $item ) {
			$new_items[ $key ] = $item;
			
			if ( 'orders' === $key ) {
				$new_items['b2b-dashboard'] = __( 'B2B Dashboard', 'b2b-sales-kit' );
				
				// Add subaccounts menu for main accounts only if module is active.
				if ( ! B2BSK_Helper::is_subaccount() && B2BSK_Helper::is_module_active( 'subaccounts' ) ) {
					$new_items['subaccounts'] = __( 'Subaccounts', 'b2b-sales-kit' );
				}
				
				// Add quotes menu only if module is active.
				if ( B2BSK_Helper::is_module_active( 'quotes' ) ) {
					$new_items['quotes'] = __( 'Quotes', 'b2b-sales-kit' );
				}
			}
		}

		return $new_items;
	}

	/**
	 * Filter content for B2B-specific content.
	 *
	 * @param string $content Post content.
	 * @return string Modified content.
	 */
	public function filter_content( $content ) {
		// Add B2B-specific content filtering here.
		// This will be extended by other modules.
		return apply_filters( 'b2bsk_filter_content', $content );
	}

	/**
	 * Modify price display for different user types.
	 *
	 * @param string     $price_html Price HTML.
	 * @param WC_Product $product    Product object.
	 * @return string Modified price HTML.
	 */
	public function modify_price_display( $price_html, $product ) {
		// Guest users.
		if ( ! is_user_logged_in() ) {
			$visibility_settings = get_option( 'b2b_sales_kit_visibility_settings', array() );
			
			if ( 'yes' === ( $visibility_settings['hide_prices_guests'] ?? 'no' ) ) {
				$replacement_text = $visibility_settings['replace_prices_text'] ?? __( 'Login to see prices', 'b2b-sales-kit' );
				return '<span class="b2bsk-price-hidden">' . esc_html( $replacement_text ) . '</span>';
			}
		}

		// B2B users - will be extended by Team Charlie for group pricing.
		if ( is_user_logged_in() && B2BSK_Helper::is_b2b_user() ) {
			$price_html = apply_filters( 'b2bsk_b2b_price_html', $price_html, $product );
		}

		return $price_html;
	}

	/**
	 * Modify product purchasable status.
	 *
	 * @param bool       $purchasable Whether product is purchasable.
	 * @param WC_Product $product     Product object.
	 * @return bool Modified purchasable status.
	 */
	public function modify_purchasable( $purchasable, $product ) {
		// Guest users.
		if ( ! is_user_logged_in() ) {
			$visibility_settings = get_option( 'b2b_sales_kit_visibility_settings', array() );
			
			if ( 'yes' === ( $visibility_settings['hide_add_to_cart_guests'] ?? 'no' ) ) {
				return false;
			}
		}

		// Apply visibility filters from Team Delta.
		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			if ( ! B2BSK_Helper::is_product_visible_to_user( $product->get_id(), $user_id ) ) {
				return false;
			}
		}

		return apply_filters( 'b2bsk_is_purchasable', $purchasable, $product );
	}

	/**
	 * Handle login redirect for B2B users.
	 *
	 * @param string  $redirect_url Redirect URL.
	 * @param WP_User $user         User object.
	 * @return string Modified redirect URL.
	 */
	public function login_redirect( $redirect_url, $user ) {
		if ( ! B2BSK_Helper::is_b2b_user( $user->ID ) ) {
			return $redirect_url;
		}

		// Unapproved users land on My Account, which shows the pending notice.
		// (There is no "pending-approval" endpoint.)
		if ( ! B2BSK_Helper::is_approved( $user->ID ) ) {
			return \wc_get_page_permalink( 'myaccount' );
		}

		// Redirect to B2B dashboard.
		return \wc_get_page_permalink( 'myaccount' ) . 'b2b-dashboard/';
	}

	/**
	 * Handle logout redirect.
	 *
	 * @param string $logout_url Logout URL.
	 * @return string Modified logout URL.
	 */
	public function logout_redirect( $logout_url ) {
		// Add redirect parameter if needed.
		return $logout_url;
	}

	/**
	 * Before shop loop hook.
	 */
	public function before_shop_loop() {
		// Add B2B-specific content before shop loop.
		if ( is_user_logged_in() && B2BSK_Helper::is_b2b_user() ) {
			echo '<div class="b2bsk-shop-notice">';
			echo '<p>' . esc_html__( 'B2B pricing and features are active for your account.', 'b2b-sales-kit' ) . '</p>';
			echo '</div>';
		}
	}

	/**
	 * After shop loop hook.
	 */
	public function after_shop_loop() {
		// Add B2B-specific content after shop loop.
		do_action( 'b2bsk_after_shop_loop' );
	}

	/**
	 * Product summary hook - displays after product title.
	 */
	public function before_product_summary() {
		// Add B2B-specific content before product summary.
		if ( is_user_logged_in() && B2BSK_Helper::is_b2b_user() ) {
			$user_id = get_current_user_id();
			$group_id = B2BSK_Helper::get_user_group( $user_id );
			
			if ( $group_id ) {
				$group_name = B2BSK_Helper::get_user_group_name( $user_id );
				
				// Allow filtering of the group display name
				$display_name = apply_filters( 'b2bsk_product_group_display_name', $group_name, $group_id, $user_id );
				
				// Allow filtering of the entire widget HTML
				$widget_html = apply_filters( 'b2bsk_product_group_widget_html', 
					sprintf(
						'<div class="b2bsk-product-group-info" role="status" aria-label="%s">
							<span class="b2bsk-group-badge" title="%s">%s</span>
						</div>',
						esc_attr__( 'Customer Group Information', 'b2b-sales-kit' ),
						esc_attr( sprintf( __( 'You are in the %s customer group', 'b2b-sales-kit' ), $display_name ) ),
						esc_html( $display_name )
					),
					$group_id,
					$user_id,
					$display_name
				);
				
				echo $widget_html;
			}
		}
	}

	/**
	 * Before cart hook.
	 */
	public function before_cart() {
		// Add B2B-specific content before cart.
		do_action( 'b2bsk_before_cart' );
	}

	/**
	 * Before checkout hook.
	 */
	public function before_checkout() {
		// Add B2B-specific content before checkout.
		do_action( 'b2bsk_before_checkout' );
	}

	/**
	 * Before account navigation hook.
	 */
	public function before_account_navigation() {
		// Add B2B-specific content before account navigation.
		if ( is_user_logged_in() && B2BSK_Helper::is_b2b_user() ) {
			$user_id = get_current_user_id();
			
			echo '<div class="b2bsk-account-info">';
			
			// Show group info.
			$group_name = B2BSK_Helper::get_user_group_name( $user_id );
			if ( $group_name ) {
				echo '<p class="b2bsk-group-info">';
				echo esc_html__( 'Group:', 'b2b-sales-kit' ) . ' <strong>' . esc_html( $group_name ) . '</strong>';
				echo '</p>';
			}
			
			// Show account type.
			if ( B2BSK_Helper::is_subaccount( $user_id ) ) {
				echo '<p class="b2bsk-account-type">';
				echo esc_html__( 'Account Type:', 'b2b-sales-kit' ) . ' <strong>' . esc_html__( 'Subaccount', 'b2b-sales-kit' ) . '</strong>';
				echo '</p>';
			}
			
			echo '</div>';
		}
	}

	/**
	 * Handle custom endpoints content.
	 *
	 * @param string $endpoint Endpoint name.
	 */
	public function handle_custom_endpoint_content( $endpoint ) {
		// This will be implemented by specific modules.
		switch ( $endpoint ) {
			case 'b2b-dashboard':
				$this->render_b2b_dashboard();
				break;
			case 'subaccounts':
				$this->render_subaccounts_page();
				break;
			case 'quotes':
				$this->render_quotes_page();
				break;
			default:
				do_action( 'b2bsk_render_endpoint_' . $endpoint );
				break;
		}
	}

	/**
	 * Render B2B dashboard.
	 */
	public function render_b2b_dashboard() {
		// Load the new dashboard template
		$template_path = B2B_SALES_KIT_DIR . 'templates/myaccount/b2b-dashboard.php';
		
		if ( file_exists( $template_path ) ) {
			include $template_path;
		} else {
			// Fallback if template doesn't exist
			echo '<div class="b2bsk-dashboard">';
			echo '<h2>' . esc_html__( 'B2B Dashboard', 'b2b-sales-kit' ) . '</h2>';
			echo '<p>' . esc_html__( 'Welcome to your B2B dashboard. Here you can manage your account and access B2B features.', 'b2b-sales-kit' ) . '</p>';
			
			// Dashboard widgets will be added by modules.
			do_action( 'b2bsk_b2b_dashboard_content' );
			
			echo '</div>';
		}
	}

	/**
	 * Render subaccounts page.
	 */
	private function render_subaccounts_page() {
		echo '<div class="b2bsk-subaccounts">';
		echo '<h2>' . esc_html__( 'Subaccounts', 'b2b-sales-kit' ) . '</h2>';
		echo '<p>' . esc_html__( 'Manage your subaccounts here. This feature will be available soon.', 'b2b-sales-kit' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Render quotes page.
	 */
	private function render_quotes_page() {
		echo '<div class="b2bsk-quotes">';
		echo '<h2>' . esc_html__( 'Quotes', 'b2b-sales-kit' ) . '</h2>';
		echo '<p>' . esc_html__( 'View and manage your quotes here. This feature will be available soon.', 'b2b-sales-kit' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Add account links to dashboard sidebar.
	 * 
	 * This function adds standard WooCommerce account management links
	 * to ensure they are always present in the B2B dashboard.
	 */
	public function add_account_links() {
		// Only show on B2B dashboard endpoint
		if ( ! \wc_get_page_id( 'myaccount' ) || ! \is_wc_endpoint_url( 'b2b-dashboard' ) ) {
			return;
		}

		$account_links = array(
			'edit-address' => array(
				'title' => __( 'Addresses', 'b2b-sales-kit' ),
				'url'   => \wc_get_endpoint_url( 'edit-address', '', \wc_get_page_permalink( 'myaccount' ) ),
				'icon'  => 'location-alt'
			),
			'edit-account' => array(
				'title' => __( 'Account Details', 'b2b-sales-kit' ),
				'url'   => \wc_get_endpoint_url( 'edit-account', '', \wc_get_page_permalink( 'myaccount' ) ),
				'icon'  => 'admin-users'
			)
		);

		foreach ( $account_links as $link ) {
			echo '<a href="' . esc_url( $link['url'] ) . '" class="button button-secondary">';
			echo '<span class="dashicons dashicons-' . esc_attr( $link['icon'] ) . '"></span>';
			echo esc_html( $link['title'] );
			echo '</a>';
		}
	}

	/**
	 * Maybe flush rewrite rules if endpoints are not recognized.
	 */
	private function maybe_flush_rewrite_rules() {
		// Check if our endpoints are properly registered by checking for the option
		$endpoints_flushed = get_option( 'b2b_sales_kit_endpoints_flushed', false );
		
		// Force a flush if requested via URL parameter (admin + nonce).
		if (
			isset( $_GET['b2bsk_force_flush'] )
			&& '1' === $_GET['b2bsk_force_flush']
			&& current_user_can( 'manage_options' )
			&& isset( $_GET['_wpnonce'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'b2bsk_force_flush' )
		) {
			delete_option( 'b2b_sales_kit_endpoints_flushed' );
			$endpoints_flushed = false;
		}
		
		if ( ! $endpoints_flushed ) {
			// Only flush on admin or AJAX requests to avoid performance issues
			if ( is_admin() || wp_doing_ajax() ) {
				
				flush_rewrite_rules();
				update_option( 'b2b_sales_kit_endpoints_flushed', true );
				
			}
		}
	}

	/**
	 * Debug endpoint status (only shown when WP_DEBUG is true).
	 */
	public function debug_endpoint_status() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Only show on relevant admin pages
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'toplevel_page_b2bsk', 'woocommerce_page_wc-settings' ), true ) ) {
			return;
		}

		$endpoints_flushed = get_option( 'b2b_sales_kit_endpoints_flushed', false );
		$wc_query_vars = function_exists( 'WC' ) && WC()->query ? WC()->query->get_query_vars() : array();
		$has_b2b_dashboard = array_key_exists( 'b2b-dashboard', $wc_query_vars );

		if ( ! $has_b2b_dashboard ) {
			echo '<div class="notice notice-warning"><p>';
			echo '<strong>B2B Sales Kit Debug:</strong> b2b-dashboard endpoint not found in WooCommerce query vars. ';
			echo 'Endpoints flushed: ' . ( $endpoints_flushed ? 'Yes' : 'No' ) . '. ';
			$flush_url = wp_nonce_url(
				add_query_arg( 'b2bsk_force_flush', '1' ),
				'b2bsk_force_flush'
			);
			echo '<a href="' . esc_url( $flush_url ) . '">Force flush rewrite rules</a>';
			echo '</p></div>';
		}

		// Handle force flush (admin-only).
		if (
			isset( $_GET['b2bsk_force_flush'] )
			&& '1' === $_GET['b2bsk_force_flush']
		) {
			check_admin_referer( 'b2bsk_force_flush' );
			delete_option( 'b2b_sales_kit_endpoints_flushed' );
			flush_rewrite_rules();
			update_option( 'b2b_sales_kit_endpoints_flushed', true );

			echo '<div class="notice notice-info"><p>';
			echo '<strong>B2B Sales Kit:</strong> Rewrite rules flushed and endpoints re-registered.';
			echo '</p></div>';
		}
	}

	/**
	 * Override template for B2B Portal to make it full-page.
	 *
	 * @param string $template The template to load.
	 * @return string Modified template path.
	 */
	public function maybe_override_b2b_portal_template( $template ) {
		// Only override on B2B dashboard endpoint
		if ( ! is_account_page() || ! is_wc_endpoint_url( 'b2b-dashboard' ) ) {
			return $template;
		}

		// Load our custom full-page template
		$custom_template = B2B_SALES_KIT_DIR . 'templates/full-page-b2b-portal.php';
		
		// Create the template if it doesn't exist
		if ( ! file_exists( $custom_template ) ) {
			$this->create_full_page_template( $custom_template );
		}
		
		if ( file_exists( $custom_template ) ) {
			return $custom_template;
		}

		return $template;
	}

	/**
	 * Create the full-page template for B2B Portal.
	 *
	 * @param string $template_path Path where template should be created.
	 */
	private function create_full_page_template( $template_path ) {
		$template_content = '<?php
/**
 * Full-page B2B Portal Template
 * 
 * This template renders the B2B Portal without the My Account wrapper.
 *
 * @package B2B Sales Kit
 */

// Exit if accessed directly
if ( ! defined( \'ABSPATH\' ) ) {
	exit;
}

get_header();
?>

<div class="b2bsk-portal-fullpage">
	<div class="b2bsk-portal-container">
		<?php
		// Add My Account URL to the context
		$GLOBALS[\'b2bsk_my_account_url\'] = wc_get_page_permalink( \'myaccount\' );
		
		// Include the B2B dashboard template directly
		include B2B_SALES_KIT_DIR . \'templates/myaccount/b2b-dashboard.php\';
		?>
	</div>
</div>

<?php
get_footer();
';
		
		// Write the template file
		file_put_contents( $template_path, $template_content );
	}

}
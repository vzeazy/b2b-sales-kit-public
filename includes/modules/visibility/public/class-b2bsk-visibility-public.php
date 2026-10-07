<?php
/**
 * Visibility Public Class
 *
 * Handles frontend WooCommerce integration for visibility controls.
 * 
 * PERFORMANCE OPTIMIZED: Uses database-level filtering instead of 
 * PHP array filtering to prevent N+1 query performance issues.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Visibility/Public
 */

namespace B2BSalesKit\Modules\Visibility;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Visibility public class.
 */
class B2BSK_Visibility_Public {

	/**
	 * Flag to prevent recursive filtering.
	 * @var boolean
	 */
	private static $is_filtering = false;

	/**
	 * Initialize public visibility features.
	 */
	public function init() {
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks.
	 */
	private function init_hooks() {
		// Main product query filtering - PERFORMANCE OPTIMIZED
		add_action( 'woocommerce_product_query', array( $this, 'modify_product_query' ), 10, 2 );
		
		// Individual product visibility - Security fallback
		add_filter( 'woocommerce_product_is_visible', array( $this, 'filter_is_product_visible' ), 99, 2 );
		// Purchasability uses a dedicated callback (WC passes WC_Product as $product, not int)
		add_filter( 'woocommerce_is_purchasable', array( $this, 'filter_is_product_purchasable' ), 99, 2 );
		
		// Shortcode and widget filtering
		add_filter( 'woocommerce_shortcode_products_query', array( $this, 'filter_shortcode_products' ), 10, 2 );
		add_filter( 'woocommerce_products_widget_query_args', array( $this, 'filter_widget_products' ) );
		
		// REST API filtering
		add_filter( 'woocommerce_rest_product_query', array( $this, 'modify_rest_product_query' ), 10, 2 );
		
		// Cart and checkout integration
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_add_to_cart' ), 10, 3 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'check_cart_items' ) );
		
		// Hide prices and buttons for restricted products
		add_filter( 'woocommerce_get_price_html', array( $this, 'filter_price_html' ), 10, 2 );
		
		// Body classes for styling
		add_filter( 'body_class', array( $this, 'add_body_classes' ) );

		// Tell pending/rejected B2B applicants about their account status.
		add_action( 'template_redirect', array( $this, 'display_account_status_notice' ) );
	}

	/**
	 * The main function to modify product queries based on visibility rules.
	 * PERFORMANCE OPTIMIZED: Uses database-level filtering instead of PHP filtering.
	 *
	 * @param \WP_Query $q The WP_Query object.
	 * @param \WC_Query $wc_query The WC_Query object.
	 */
	public function modify_product_query( $q, $wc_query ) {
		// Prevent recursion and only apply to frontend main queries.
		if ( self::$is_filtering || is_admin() || ! $q->is_main_query() ) {
			return;
		}

		self::$is_filtering = true;

		$user_id = get_current_user_id();
		
		// Get existing meta query to append to it.
		$meta_query = $q->get( 'meta_query' );
		if ( ! is_array( $meta_query ) ) {
			$meta_query = array();
		}
		$meta_query['relation'] = 'AND';

		if ( ! $user_id ) { // Guest User
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => '_b2bsk_b2b_only',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_b2bsk_b2b_only',
					'value'   => 'yes',
					'compare' => '!=',
				),
			);
		} else { // Logged-in User
			$is_b2b = B2BSK_Helper::is_b2b_user( $user_id );
			
			if ( $is_b2b ) {
				// B2B user: must NOT be B2C only.
				$meta_query[] = array(
					'relation' => 'OR',
					array(
						'key'     => '_b2bsk_c2c_only', // fallback check
						'compare' => 'NOT EXISTS',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => '_b2bsk_b2c_only',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_b2bsk_b2c_only',
							'value'   => 'yes',
							'compare' => '!=',
						),
					),
				);
			} else {
				// B2C user: must NOT be B2B only.
				$meta_query[] = array(
					'relation' => 'OR',
					array(
						'key'     => '_b2bsk_b2b_only',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_b2bsk_b2b_only',
						'value'   => 'yes',
						'compare' => '!=',
					),
				);
			}
		}

		$q->set( 'meta_query', $meta_query );

		// These filters add the complex JOIN and WHERE clauses for group visibility.
		add_filter( 'posts_join', array( $this, 'add_visibility_join' ), 10, 2 );
		add_filter( 'posts_where', array( $this, 'add_visibility_where' ), 10, 2 );
		
		self::$is_filtering = false;
	}

	/**
	 * Adds a JOIN clause to the product query for group visibility meta.
	 *
	 * @param string    $join  The JOIN clause.
	 * @param \WP_Query $query The WP_Query object.
	 * @return string Modified JOIN clause.
	 */
	/**
	 * Helper to determine if a WP_Query targets main product listings.
	 *
	 * @param \WP_Query $query The query object.
	 * @return bool
	 */
	private function is_target_product_query( $query ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}
		$post_type = $query->get( 'post_type' );
		if ( 'product' === $post_type ) {
			return true;
		}
		if ( is_array( $post_type ) && in_array( 'product', $post_type, true ) ) {
			return true;
		}
		if ( ( empty( $post_type ) || 'any' === $post_type ) && ( $query->is_post_type_archive( 'product' ) || $query->is_search() ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Adds JOIN clauses for visibility post meta.
	 *
	 * @param string    $join  The JOIN clause.
	 * @param \WP_Query $query The WP_Query object.
	 * @return string Modified JOIN clause.
	 */
	public function add_visibility_join( $join, $query ) {
		global $wpdb;
		
		if ( ! $this->is_target_product_query( $query ) ) {
			return $join;
		}

		if ( false === strpos( $join, 'b2b_allowed_groups_meta' ) ) {
			$join .= " LEFT JOIN {$wpdb->postmeta} as b2b_allowed_groups_meta ON ({$wpdb->posts}.ID = b2b_allowed_groups_meta.post_id AND b2b_allowed_groups_meta.meta_key = '_b2bsk_allowed_groups')";
		}
		if ( false === strpos( $join, 'b2b_hidden_groups_meta' ) ) {
			$join .= " LEFT JOIN {$wpdb->postmeta} as b2b_hidden_groups_meta ON ({$wpdb->posts}.ID = b2b_hidden_groups_meta.post_id AND b2b_hidden_groups_meta.meta_key = '_b2bsk_hidden_groups')";
		}
		if ( false === strpos( $join, 'b2b_group_visibility_mode_meta' ) ) {
			$join .= " LEFT JOIN {$wpdb->postmeta} as b2b_group_visibility_mode_meta ON ({$wpdb->posts}.ID = b2b_group_visibility_mode_meta.post_id AND b2b_group_visibility_mode_meta.meta_key = '_b2bsk_group_visibility_mode')";
		}
		
		return $join;
	}

	/**
	 * Adds a WHERE clause to the product query to filter by group visibility.
	 *
	 * @param string    $where The WHERE clause.
	 * @param \WP_Query $query The WP_Query object.
	 * @return string Modified WHERE clause.
	 */
	public function add_visibility_where( $where, $query ) {
		global $wpdb;

		if ( ! $this->is_target_product_query( $query ) ) {
			return $where;
		}

		$user_id = get_current_user_id();
		$is_b2b  = $user_id ? B2BSK_Helper::is_b2b_user( $user_id ) : false;

		// For group-based visibility, treat guests + B2C users as virtual 'b2c' group.
		$group_token = 'b2c';
		if ( $is_b2b && $user_id ) {
			$group_id = B2BSK_Helper::get_user_group( $user_id );
			$group_token = $group_id ? (string) absint( $group_id ) : 'b2c';
		}
		$group_like = '%"' . $group_token . '"%';

		$empty_serialized = 'a:0:{}';
		$where .= $wpdb->prepare(
			" AND ( " .
				"( b2b_group_visibility_mode_meta.meta_value = 'allowlist' AND b2b_allowed_groups_meta.meta_value LIKE %s ) " .
				" OR ( b2b_group_visibility_mode_meta.meta_value = 'denylist' ) " .
				" OR ( ( b2b_group_visibility_mode_meta.meta_value IS NULL OR b2b_group_visibility_mode_meta.meta_value = '' OR b2b_group_visibility_mode_meta.meta_value = 'inherit' )" .
					" AND ( b2b_allowed_groups_meta.meta_value IS NULL OR b2b_allowed_groups_meta.meta_value = '' OR b2b_allowed_groups_meta.meta_value = %s OR b2b_allowed_groups_meta.meta_value LIKE %s )" .
				" ) " .
			" )",
			$group_like,
			$empty_serialized,
			$group_like
		);

		$where .= $wpdb->prepare(
			" AND ( " .
				"( b2b_group_visibility_mode_meta.meta_value = 'denylist' AND ( b2b_hidden_groups_meta.meta_value IS NULL OR b2b_hidden_groups_meta.meta_value = '' OR b2b_hidden_groups_meta.meta_value = %s OR b2b_hidden_groups_meta.meta_value NOT LIKE %s ) ) " .
				" OR ( b2b_group_visibility_mode_meta.meta_value IS NULL OR b2b_group_visibility_mode_meta.meta_value = '' OR b2b_group_visibility_mode_meta.meta_value != 'denylist' ) " .
			" )",
			$empty_serialized,
			$group_like
		);

		return $where;
	}

	/**
	 * Filters individual product visibility.
	 * This is a fallback and security check for single product pages.
	 *
	 * Called by woocommerce_product_is_visible (args: bool $is_visible, int $product_id).
	 *
	 * @param bool       $is_visible Whether the product is visible.
	 * @param int|string $product_id Product ID.
	 * @return bool
	 */
	public function filter_is_product_visible( $is_visible, $product_id ) {
		if ( ! $is_visible ) {
			return false;
		}

		$product_id = is_numeric( $product_id ) ? absint( $product_id ) : 0;

		if ( $product_id <= 0 ) {
			return $is_visible;
		}

		return $this->check_visibility_policy( $product_id, $is_visible );
	}

	/**
	 * Filters individual product purchasability.
	 * Dedicated callback for woocommerce_is_purchasable (args: bool $purchasable, WC_Product $product).
	 *
	 * @param bool       $purchasable Whether the product is purchasable.
	 * @param WC_Product $product     Product object.
	 * @return bool
	 */
	public function filter_is_product_purchasable( $purchasable, $product ) {
		if ( ! $purchasable ) {
			return false;
		}

		$product_id = 0;
		if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
			$product_id = (int) $product->get_id();
		} elseif ( is_numeric( $product ) ) {
			$product_id = absint( $product );
		}

		if ( $product_id <= 0 ) {
			return $purchasable;
		}

		return $this->check_visibility_policy( $product_id, $purchasable );
	}

	/**
	 * Shared policy evaluation for visibility and purchasability.
	 *
	 * @param int  $product_id Product ID.
	 * @param bool $default    Default visibility/purchasability value.
	 * @return bool
	 */
	private function check_visibility_policy( $product_id, $default ) {
		$visibility_module = function_exists( 'b2bsk' ) ? b2bsk()->get_core()->get_module( 'visibility' ) : null;
		$policy = ( $visibility_module && method_exists( $visibility_module, 'get_policy' ) ) ? $visibility_module->get_policy() : null;

		if ( $policy ) {
			return $policy->is_visible_to_user( $product_id );
		}

		return $default;
	}

	/**
	 * Filter products shortcode queries.
	 * Uses the same meta_query approach for consistency.
	 *
	 * @param array $query_args Query arguments.
	 * @param array $attributes Shortcode attributes.
	 * @return array Filtered query arguments.
	 */
	public function filter_shortcode_products( $query_args, $attributes ) {
		$user_id = get_current_user_id();
		
		// Get existing meta query to append to it.
		$meta_query = isset( $query_args['meta_query'] ) ? $query_args['meta_query'] : array();
		if ( ! is_array( $meta_query ) ) {
			$meta_query = array();
		}
		$meta_query['relation'] = 'AND';

		if ( ! $user_id ) { // Guest User
			$meta_query[] = array(
				'key'     => '_b2bsk_b2b_only',
				'value'   => 'yes',
				'compare' => '!=',
			);
		} else { // Logged-in User
			$is_b2b = B2BSK_Helper::is_b2b_user( $user_id );
			
			if ( $is_b2b ) {
				$meta_query[] = array(
					'key'     => '_b2bsk_b2c_only',
					'value'   => 'yes',
					'compare' => '!=',
				);
			} else {
				$meta_query[] = array(
					'key'     => '_b2bsk_b2b_only',
					'value'   => 'yes',
					'compare' => '!=',
				);
			}
		}

		$query_args['meta_query'] = $meta_query;

		return $query_args;
	}

	/**
	 * Filter product widget queries.
	 * Uses the same meta_query approach for consistency.
	 *
	 * @param array $query_args Widget query arguments.
	 * @return array Filtered query arguments.
	 */
	public function filter_widget_products( $query_args ) {
		$user_id = get_current_user_id();
		
		// Get existing meta query to append to it.
		$meta_query = isset( $query_args['meta_query'] ) ? $query_args['meta_query'] : array();
		if ( ! is_array( $meta_query ) ) {
			$meta_query = array();
		}
		$meta_query['relation'] = 'AND';

		if ( ! $user_id ) { // Guest User
			$meta_query[] = array(
				'key'     => '_b2bsk_b2b_only',
				'value'   => 'yes',
				'compare' => '!=',
			);
		} else { // Logged-in User
			$is_b2b = B2BSK_Helper::is_b2b_user( $user_id );
			
			if ( $is_b2b ) {
				$meta_query[] = array(
					'key'     => '_b2bsk_b2c_only',
					'value'   => 'yes',
					'compare' => '!=',
				);
			} else {
				$meta_query[] = array(
					'key'     => '_b2bsk_b2b_only',
					'value'   => 'yes',
					'compare' => '!=',
				);
			}
		}

		$query_args['meta_query'] = $meta_query;

		return $query_args;
	}

	/**
	 * Validate add to cart based on visibility.
	 *
	 * @param bool $passed Validation status.
	 * @param int  $product_id Product ID.
	 * @param int  $quantity Quantity.
	 * @return bool Validation result.
	 */
	public function validate_add_to_cart( $passed, $product_id, $quantity ) {
		if ( ! $passed ) {
			return false;
		}

		if ( ! $this->check_visibility_policy( $product_id, true ) ) {
			wc_add_notice( __( 'This product is not available to you.', 'b2b-sales-kit' ), 'error' );
			return false;
		}

		return $passed;
	}

	/**
	 * Check cart items for visibility violations.
	 */
	public function check_cart_items() {
		$cart_contents = WC()->cart->get_cart_contents();
		
		foreach ( $cart_contents as $cart_item_key => $cart_item ) {
			$product_id = $cart_item['product_id'];
			
			if ( ! $this->check_visibility_policy( $product_id, true ) ) {
				WC()->cart->remove_cart_item( $cart_item_key );
				wc_add_notice( 
					sprintf(
						__( '%s has been removed from your cart as it is no longer available to you.', 'b2b-sales-kit' ),
						$cart_item['data']->get_name()
					), 
					'notice' 
				);
			}
		}
	}

	/**
	 * Filter price HTML for restricted products.
	 *
	 * @param string     $price_html Price HTML.
	 * @param WC_Product $product Product object.
	 * @return string Filtered price HTML.
	 */
	public function filter_price_html( $price_html, $product ) {
		if ( ! $this->check_visibility_policy( $product->get_id(), true ) ) {
			return '<span class="b2bsk-restricted-price">' . __( 'Price not available', 'b2b-sales-kit' ) . '</span>';
		}

		return $price_html;
	}

	/**
	 * Modifies the REST API product query.
	 *
	 * @param array $args The query arguments.
	 * @param \WP_REST_Request $request The REST request.
	 * @return array
	 */
	public function modify_rest_product_query( $args, $request ) {
		// This mimics the logic from modify_product_query for REST API consistency.
		$user_id = get_current_user_id();
		
		$meta_query = $args['meta_query'] ?? [];
		if (!is_array($meta_query)) $meta_query = [];
		$meta_query['relation'] = 'AND';

		if ( ! $user_id ) { // Guest User
			$meta_query[] = [
				'key'     => '_b2bsk_b2b_only',
				'value'   => 'yes',
				'compare' => '!=',
			];
		} else {
			$is_b2b = B2BSK_Helper::is_b2b_user( $user_id );
			if ( $is_b2b ) {
				$meta_query[] = [
					'key'     => '_b2bsk_b2c_only',
					'value'   => 'yes',
					'compare' => '!=',
				];
			} else {
				$meta_query[] = [
					'key'     => '_b2bsk_b2b_only',
					'value'   => 'yes',
					'compare' => '!=',
				];
			}
		}

		$args['meta_query'] = $meta_query;

		// Note: Filtering by serialized group meta is not easily done here. 
		// A more advanced REST API would need a custom controller to handle this.
		// For now, this handles the simple B2B/B2C restrictions.

		return $args;
	}

	/**
	 * Filter category archive queries.
	 * This is handled by the main modify_product_query now.
	 *
	 * @param WP_Query $query Query object.
	 */
	public function filter_category_archives( $query ) {
		// This is now handled by modify_product_query automatically
		// No additional processing needed
		return;
	}

	/**
	 * Add body classes for visibility context.
	 *
	 * @param array $classes Body classes.
	 * @return array Filtered body classes.
	 */
	public function add_body_classes( $classes ) {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			$classes[] = 'b2bsk-guest-user';
		} else {
			$is_b2b = B2BSK_Helper::is_b2b_user( $user_id );
			$group_id = B2BSK_Helper::get_user_group( $user_id );
			$approved = get_user_meta( $user_id, '_b2bsk_account_approved', true );

			if ( $is_b2b ) {
				$classes[] = 'b2bsk-b2b-user';
				
				if ( $group_id ) {
					$classes[] = 'b2bsk-group-' . $group_id;
					
					$group = get_post( $group_id );
					if ( $group ) {
						$classes[] = 'b2bsk-group-' . sanitize_html_class( $group->post_name );
					}
				}
			} else {
				$classes[] = 'b2bsk-b2c-user';
			}

			if ( 'no' === $approved || 'pending' === $approved ) {
				$classes[] = 'b2bsk-pending-approval';
			} elseif ( 'yes' === $approved ) {
				$classes[] = 'b2bsk-approved-user';
			}
		}

		return $classes;
	}

	/**
	 * Display visibility notices for restricted content.
	 */
	public function display_visibility_notices() {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			if ( is_product() || is_shop() || is_product_category() ) {
				$message = __( 'Please log in to view all available products and pricing.', 'b2b-sales-kit' );
				wc_add_notice( $message, 'notice' );
			}
		} else {
			$this->display_account_status_notice();
		}
	}

	/**
	 * Add a WooCommerce notice for logged-in users whose B2B account is
	 * pending approval (shop, product, cart, checkout and My Account pages)
	 * or was rejected (My Account only).
	 *
	 * @return void
	 */
	public function display_account_status_notice() {
		$user_id = get_current_user_id();
		if ( ! $user_id || is_admin() || wp_doing_ajax() || ! function_exists( 'wc_add_notice' ) || ! function_exists( 'is_account_page' ) ) {
			return;
		}

		$approved = get_user_meta( $user_id, '_b2bsk_account_approved', true );
		$message  = '';

		if ( 'pending' === $approved ) {
			if ( is_account_page() || is_woocommerce() || is_cart() || is_checkout() ) {
				$message = __( 'Your account is pending approval. Business pricing and features will become available once your account has been approved.', 'b2b-sales-kit' );
			}
		} elseif ( 'no' === $approved && is_account_page() ) {
			$message = __( 'Your business account application was not approved. Please contact us if you have any questions.', 'b2b-sales-kit' );
		}

		if ( '' !== $message && ! wc_has_notice( $message, 'notice' ) ) {
			wc_add_notice( $message, 'notice' );
		}
	}
}

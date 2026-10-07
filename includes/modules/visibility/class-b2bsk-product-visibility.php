<?php
/**
 * Product Visibility Handler
 *
 * Handles product and category visibility based on user groups,
 * B2B/B2C status, and approval status.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Visibility
 */

namespace B2BSalesKit\Modules\Visibility;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Product visibility class.
 */
class B2BSK_Product_Visibility {

	/**
	 * Initialize product visibility (legacy full hook set).
	 *
	 * Prefer init_service_only() when Visibility_Public owns storefront hooks.
	 */
	public function init() {
		$this->init_hooks();
	}

	/**
	 * Initialize as a policy service without storefront query hooks.
	 *
	 * Keeps cart validation + helpers; avoids dual woocommerce_product_query stacks.
	 *
	 * @since 1.16.0
	 */
	public function init_service_only() {
		// Server-side cart validation remains here (Public also validates; both are cheap checks).
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_cart_access' ), 10, 6 );
	}

	/**
	 * Initialize WordPress hooks (full dual-path mode — deprecated for storefront).
	 */
	private function init_hooks() {
		// WooCommerce product query filtering
		add_action( 'woocommerce_product_query', array( $this, 'filter_product_query' ) );
		add_filter( 'woocommerce_product_is_visible', array( $this, 'filter_product_is_visible' ), 10, 2 );
		
		// Shop and archive filtering
		add_filter( 'woocommerce_shortcode_products_query', array( $this, 'filter_shortcode_products' ), 10, 2 );
		add_filter( 'posts_where', array( $this, 'filter_posts_where' ), 10, 2 );
		
		// Security validation hooks
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_cart_access' ), 10, 6 );
		
		// Admin product filtering (for search, etc.)
		if ( is_admin() ) {
			add_filter( 'parse_query', array( $this, 'filter_admin_product_query' ) );
		}
	}

	/**
	 * Check if a product is visible to a specific user.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return bool True if visible, false otherwise.
	 */
	public function is_product_visible_to_user( $product_id, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// High-cardinality key: use object cache only (never options-table transients).
		$visibility_generation = 'canonical';
		$visibility_cache_allowed = true;
		if ( class_exists( '\\B2BSalesKit\\Modules\\CacheAccelerator\\B2BSK_Cache_Accelerator_Module' ) && method_exists( '\\B2BSalesKit\\Modules\\CacheAccelerator\\B2BSK_Cache_Accelerator_Module', 'visibility_token' ) ) {
			$visibility_generation = \B2BSalesKit\Modules\CacheAccelerator\B2BSK_Cache_Accelerator_Module::visibility_token();
			$visibility_cache_allowed = false !== $visibility_generation;
		}
		$cache_key = "b2bsk_product_visible_{$product_id}_{$user_id}_{$visibility_generation}";
		$cached    = $visibility_cache_allowed ? wp_cache_get( $cache_key, 'b2bsk_visibility' ) : false;

		if ( false !== $cached ) {
			return (bool) $cached;
		}

		// Default visibility is true
		$visible = true;

		// Get product
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}

		// Check guest user restrictions
		if ( ! $user_id ) {
			$visible = $this->is_product_visible_to_guest( $product );
		} else {
			$visible = $this->is_product_visible_to_registered_user( $product, $user_id );
		}

		// Apply filters for extensibility
		$visible = apply_filters( 'b2bsk_product_visibility_check', $visible, $product_id, $user_id, $product );

		/**
		 * Filters the final visibility status of a product for a specific user.
		 *
		 * @since 1.1.0
		 * @param bool $visible    The calculated visibility status.
		 * @param int  $product_id The ID of the product being checked.
		 * @param int  $user_id    The ID of the user being checked.
		 */
		$visible = apply_filters( 'b2bsk_product_is_visible', $visible, $product_id, $user_id );

		// Object-cache only — avoids wp_options bloat from product×user keys.
		if ( $visibility_cache_allowed ) {
			wp_cache_set( $cache_key, $visible ? 1 : 0, 'b2bsk_visibility', HOUR_IN_SECONDS );
		}

		return $visible;
	}

	/**
	 * Get visible product IDs for a user.
	 *
	 * @param int $user_id User ID. Default 0 for current user.
	 * @return array Array of visible product IDs.
	 */
	public function get_visible_product_ids_for_user( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		/*
		 * Do NOT materialize the full catalog into a transient/array.
		 * Callers that need query constraints should use meta_query/JOIN
		 * (Visibility_Public) or check single products via is_product_visible_to_user().
		 *
		 * Returning null means "no ID list restriction — rely on SQL filters".
		 * Returning array(0) would hide everything; empty array means none visible
		 * only when filtering is required AND a small explicit allow-list is known.
		 */
		if ( ! $this->should_filter_products( $user_id ) ) {
			return null;
		}

		// Signal that filtering is required but full ID lists are not provided.
		// Shortcode/widget paths should append meta_query via Visibility_Public instead.
		return null;
	}

	/**
	 * Get visible products using optimized database-level filtering.
	 *
	 * @param int $user_id User ID.
	 * @return array Array of visible product IDs.
	 */
	private function get_visible_products_optimized( $user_id ) {
		// Get user context
		$is_b2b = function_exists('b2bsk') ? B2BSK_Helper::is_b2b_user( $user_id ) : false;
		$group_id = ( $this->is_groups_module_active() && $is_b2b ) ? B2BSK_Helper::get_user_group( $user_id ) : 0;
		$is_approved = B2BSK_Helper::is_approved( $user_id );

		// Start with base query (capped — never load entire catalog).
		// Prefer Visibility_Public SQL filters for storefront; this method is legacy/admin only.
		$query_args = array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'posts_per_page'         => 500,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// Catalog visibility is a taxonomy in modern WC — do not use legacy _visibility meta.
			'tax_query'              => array(
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => array( 'exclude-from-catalog' ),
					'operator' => 'NOT IN',
				),
			),
			'meta_query'             => array(
				'relation' => 'AND',
			),
		);

		// Build visibility meta query
		$visibility_conditions = $this->build_visibility_meta_query( $user_id, $is_b2b, $group_id, $is_approved );
		if ( ! empty( $visibility_conditions ) ) {
			$query_args['meta_query'][] = $visibility_conditions;
		}

		// Add taxonomy query for category restrictions
		$tax_query = $this->build_visibility_tax_query( $user_id, $is_b2b, $group_id );
		if ( ! empty( $tax_query ) ) {
			$query_args['tax_query'] = $tax_query;
		}

		// Execute optimized query
		$products = get_posts( $query_args );

		// Apply any remaining complex visibility checks that couldn't be done in SQL
		return $this->apply_remaining_visibility_filters( $products, $user_id, $is_b2b, $group_id );
	}

	/**
	 * Build meta query for visibility filtering.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $is_b2b Whether user is B2B.
	 * @param int  $group_id User's group ID.
	 * @param bool $is_approved Whether user is approved.
	 * @return array Meta query conditions.
	 */
	private function build_visibility_meta_query( $user_id, $is_b2b, $group_id, $is_approved ) {
		$meta_conditions = array( 'relation' => 'AND' );

		// Handle unapproved users (treat as guests)
		if ( ! $is_approved ) {
			$meta_conditions[] = array(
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
			return $meta_conditions;
		}

		// B2B/B2C restrictions
		if ( $is_b2b ) {
			// B2B user - exclude B2C-only products
			$meta_conditions[] = array(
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
			);
		} else {
			// B2C user - exclude B2B-only products
			$meta_conditions[] = array(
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

		// Group-based restrictions (only if groups module is active)
		if ( $this->is_groups_module_active() && $is_b2b && $group_id ) {
			// This is complex - we'll handle group restrictions in the remaining filters
			// since they involve serialized arrays that are hard to query efficiently
		}

		return count( $meta_conditions ) > 1 ? $meta_conditions : array();
	}

	/**
	 * Build taxonomy query for category-based visibility.
	 *
	 * @param int  $user_id User ID.
	 * @param bool $is_b2b Whether user is B2B.
	 * @param int  $group_id User's group ID.
	 * @return array Taxonomy query conditions.
	 */
	private function build_visibility_tax_query( $user_id, $is_b2b, $group_id ) {
		// Get guest restricted categories
		$settings = get_option( 'b2b_sales_kit_visibility_settings', array() );
		$guest_restricted = get_option( 'b2b_sales_kit_guest_restricted_categories', array() );

		if ( ! empty( $guest_restricted ) && ( ! $user_id || ! B2BSK_Helper::is_approved( $user_id ) ) ) {
			return array(
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => $guest_restricted,
					'operator' => 'NOT IN',
				),
			);
		}

		return array();
	}

	/**
	 * Apply remaining visibility filters that couldn't be done in SQL.
	 *
	 * @param array $products Product IDs from query.
	 * @param int   $user_id User ID.
	 * @param bool  $is_b2b Whether user is B2B.
	 * @param int   $group_id User's group ID.
	 * @return array Filtered product IDs.
	 */
	private function apply_remaining_visibility_filters( $products, $user_id, $is_b2b, $group_id ) {
		if ( empty( $products ) || ! $this->is_groups_module_active() || ! $is_b2b || ! $group_id ) {
			return $products;
		}

		$filtered_products = array();

		foreach ( $products as $product_id ) {
			if ( $this->check_group_restrictions( $product_id, $group_id ) ) {
				$filtered_products[] = $product_id;
			}
		}

		return $filtered_products;
	}

	/**
	 * Get group restrictions for multiple products in one query.
	 *
	 * @param array $product_ids Product IDs.
	 * @return array Group restrictions keyed by product ID.
	 */
	/**
	 * Check if product passes group restrictions (canonical policy).
	 *
	 * @param int   $product_id Product ID.
	 * @param int   $group_id User's group ID.
	 * @return bool True if product is visible.
	 */
	private function check_group_restrictions( $product_id, $group_id ) {
		$visibility_module = function_exists( 'b2bsk' ) ? b2bsk()->get_core()->get_module( 'visibility' ) : null;
		if ( ! $visibility_module || ! method_exists( $visibility_module, 'get_policy' ) ) {
			return true; // Fail open if policy isn't available.
		}

		$policy = $visibility_module->get_policy();
		if ( ! $policy ) {
			return true;
		}

		return $policy->is_visible_to_group( $product_id, $group_id );
	}

	/**
	 * Cache visible products with granular invalidation support.
	 *
	 * @param int   $user_id User ID.
	 * @param array $visible_products Visible product IDs.
	 */
	private function cache_user_visible_products( $user_id, $visible_products ) {
		$cache_key = "b2bsk_user_visible_products_{$user_id}";
		set_transient( $cache_key, $visible_products, 30 * MINUTE_IN_SECONDS );

		// Store a lightweight reference for faster invalidation
		$user_cache_refs = get_option( 'b2b_sales_kit_user_visibility_cache_refs', array() );
		$user_cache_refs[ $user_id ] = time();
		update_option( 'b2b_sales_kit_user_visibility_cache_refs', $user_cache_refs );
	}

	/**
	 * Check if products should be filtered for this user.
	 *
	 * @param int $user_id User ID.
	 * @return bool True if filtering is needed.
	 */
	private function should_filter_products( $user_id ) {
		// Check if guest restrictions are enabled
		$visibility_settings = get_option( 'b2b_sales_kit_visibility_settings', array() );
		if ( ! $user_id && ! empty( $visibility_settings['enable_guest_restrictions'] ) ) {
			return true;
		}

		// Check if any B2B/B2C restrictions exist
		$products_with_restrictions = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array(
				'relation' => 'OR',
				array(
					'key'   => '_b2bsk_b2b_only',
					'value' => 'yes',
				),
				array(
					'key'   => '_b2bsk_b2c_only',
					'value' => 'yes',
				),
			),
		) );

		if ( ! empty( $products_with_restrictions ) ) {
			return true;
		}

		// Check if group-based restrictions exist (only if groups module is active)
		if ( $this->is_groups_module_active() ) {
			$products_with_group_restrictions = get_posts( array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => '_b2bsk_allowed_groups',
						'compare' => 'EXISTS',
					),
				),
			) );

			if ( ! empty( $products_with_group_restrictions ) ) {
				return true;
			}
		}

		return false; // No filtering needed
	}

	/**
	 * Check if product is visible to guest users.
	 *
	 * @param WC_Product $product Product object.
	 * @return bool True if visible to guests.
	 */
	private function is_product_visible_to_guest( $product ) {
		// Get visibility settings
		$settings = get_option( 'b2b_sales_kit_visibility_settings', array() );

		// If guest restrictions are disabled, show all products
		if ( empty( $settings['enable_guest_restrictions'] ) ) {
			return true;
		}

		// Check if product has B2B-only visibility meta
		$b2b_only = get_post_meta( $product->get_id(), '_b2bsk_b2b_only', true );
		if ( 'yes' === $b2b_only ) {
			return false;
		}

		// Check category restrictions
		$product_categories = wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'ids' ) );
		$restricted_categories = get_option( 'b2b_sales_kit_guest_restricted_categories', array() );

		if ( ! empty( $restricted_categories ) && ! empty( $product_categories ) ) {
			$intersection = array_intersect( $product_categories, $restricted_categories );
			if ( ! empty( $intersection ) ) {
				return false;
			}
		}

		// Apply guest visibility filter
		return apply_filters( 'b2bsk_product_visible_to_guest', true, $product );
	}

	/**
	 * Check if product is visible to registered user.
	 *
	 * @param WC_Product $product Product object.
	 * @param int        $user_id User ID.
	 * @return bool True if visible to user.
	 */
	private function is_product_visible_to_registered_user( $product, $user_id ) {
		// Check user approval status
		$approved = get_user_meta( $user_id, '_b2bsk_account_approved', true );
		if ( in_array( $approved, array( 'no', 'pending' ), true ) ) {
			// Unapproved users have guest-level access and must not receive
			// the parent account's restricted catalog.
			return $this->is_product_visible_to_guest( $product );
		}

		// Check basic visibility (works without groups module)
		$basic_visible = $this->check_basic_product_visibility( $product, $user_id );
		
		// Only check group-based visibility if groups module is active
		if ( $this->is_groups_module_active() ) {
			return $this->check_group_product_visibility( $product, $user_id, $basic_visible );
		}
		
		return $basic_visible;
	}

	/**
	 * Check basic product visibility (without group dependencies).
	 *
	 * @param WC_Product $product Product object.
	 * @param int        $user_id User ID.
	 * @return bool True if visible to user.
	 */
	private function check_basic_product_visibility( $product, $user_id ) {
		// Check if user is B2B
		$is_b2b = function_exists('b2bsk') ? B2BSK_Helper::is_b2b_user( $user_id ) : false;

		// Check B2B-only restriction
		$b2b_only = get_post_meta( $product->get_id(), '_b2bsk_b2b_only', true );
		if ( 'yes' === $b2b_only && ! $is_b2b ) {
			return false;
		}

		// Check B2C-only restriction
		$b2c_only = get_post_meta( $product->get_id(), '_b2bsk_b2c_only', true );
		if ( 'yes' === $b2c_only && $is_b2b ) {
			return false;
		}

		return true;
	}

	/**
	 * Check group-based product visibility (only if groups module is active).
	 *
	 * @param WC_Product $product Product object.
	 * @param int        $user_id User ID.
	 * @param bool       $default_visibility Default visibility result.
	 * @return bool True if visible to user.
	 */
	private function check_group_product_visibility( $product, $user_id, $default_visibility ) {
		// Only proceed if groups module is active
		if ( ! $this->is_groups_module_active() ) {
			return $default_visibility;
		}

		$is_b2b   = B2BSK_Helper::is_b2b_user( $user_id );
		$group_id = B2BSK_Helper::get_user_group( $user_id );

		$visibility_module = function_exists( 'b2bsk' ) ? b2bsk()->get_core()->get_module( 'visibility' ) : null;
		$policy = ( $visibility_module && method_exists( $visibility_module, 'get_policy' ) ) ? $visibility_module->get_policy() : null;

		if ( $policy ) {
			$group_token = ( $is_b2b && $group_id ) ? $group_id : 'b2c';
			$default_visibility = $default_visibility && $policy->is_visible_to_group( $product->get_id(), $group_token );
		}

		// Apply registered user visibility filter.
		return apply_filters( 'b2bsk_product_visible_to_registered_user', $default_visibility, $product, $user_id, $is_b2b, $group_id );
	}

	/**
	 * Check if groups module is active.
	 *
	 * @return bool True if groups module is active.
	 */
	private function is_groups_module_active() {
		return function_exists('b2bsk') && 
			   b2bsk()->get_core() && 
			   b2bsk()->get_core()->get_module_manager() && 
			   b2bsk()->get_core()->get_module_manager()->is_module_active( 'groups' );
	}

	/**
	 * Filter WooCommerce product query.
	 *
	 * @param WP_Query $query Product query object.
	 */
	public function filter_product_query( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$user_id = get_current_user_id();
		
		// DIRECT QUERY MANIPULATION (Memory fix)
		// Instead of fetching all IDs first, we apply the filters directly to the main query
		
		$is_b2b = function_exists('b2bsk') ? B2BSK_Helper::is_b2b_user( $user_id ) : false;
		$group_id = ( $this->is_groups_module_active() && $is_b2b ) ? B2BSK_Helper::get_user_group( $user_id ) : 0;
		$is_approved = B2BSK_Helper::is_approved( $user_id );

		// 1. Basic Visibility (Meta Query)
		$visibility_conditions = $this->build_visibility_meta_query( $user_id, $is_b2b, $group_id, $is_approved );
		
		if ( ! empty( $visibility_conditions ) ) {
			$meta_query = $query->get( 'meta_query' );
			if ( ! is_array( $meta_query ) ) {
				$meta_query = array();
			}
			$meta_query[] = $visibility_conditions;
			$query->set( 'meta_query', $meta_query );
		}

		// 2. Category Restrictions (Tax Query)
		$tax_query_conditions = $this->build_visibility_tax_query( $user_id, $is_b2b, $group_id );
		
		if ( ! empty( $tax_query_conditions ) ) {
			$tax_query = $query->get( 'tax_query' );
			if ( ! is_array( $tax_query ) ) {
				$tax_query = array();
			}
			// Merge tax queries properly
			foreach ( $tax_query_conditions as $condition ) {
				$tax_query[] = $condition;
			}
			$query->set( 'tax_query', $tax_query );
		}

		// 3. Group Restrictions (The "Complex" Part -> Converted to SQL)
		// Logic: If _b2bsk_allowed_groups exists, User's Group MUST be in it.
		// So: Show if (Not Exists) OR (Value LIKE %"group_id"%)
		
		if ( $this->is_groups_module_active() ) {
			$group_meta_query = array();
			
			if ( $is_b2b && $group_id ) {
				// B2B User in Group
				$group_search = sprintf( '"%d"', $group_id ); // Serialized format "123"
				$group_meta_query = array(
					'relation' => 'OR',
					array(
						'key'     => '_b2bsk_allowed_groups',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_b2bsk_allowed_groups',
						'value'   => $group_search,
						'compare' => 'LIKE',
					),
				);
			} else {
				// B2C or B2B without group (should they see group restricted stuff? strictly speaking no if it's restricted)
				// B2C users check for 'b2c' in allowed groups if restricted
				$group_search = '"b2c"';
				$group_meta_query = array(
					'relation' => 'OR',
					array(
						'key'     => '_b2bsk_allowed_groups',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_b2bsk_allowed_groups',
						'value'   => $group_search,
						'compare' => 'LIKE',
					),
				);
			}
			
			if ( ! empty( $group_meta_query ) ) {
				$meta_query = $query->get( 'meta_query' );
				$meta_query[] = $group_meta_query;
				$query->set( 'meta_query', $meta_query );
			}
		}
	}

	/**
	 * Filter individual product visibility.
	 *
	 * @param bool       $visible Current visibility.
	 * @param WC_Product $product Product object.
	 * @return bool Filtered visibility.
	 */
	public function filter_product_is_visible( $visible, $product ) {
		if ( ! $visible ) {
			return false;
		}

		// Handle both product objects and product IDs
		$product_id = is_object( $product ) ? $product->get_id() : (int) $product;
		
		return $this->is_product_visible_to_user( $product_id );
	}

	/**
	 * Filter shortcode products query.
	 *
	 * @param array $query_args Query arguments.
	 * @param array $attributes Shortcode attributes.
	 * @return array Filtered query arguments.
	 */
	public function filter_shortcode_products( $query_args, $attributes ) {
		$user_id = get_current_user_id();
		$visible_products = $this->get_visible_product_ids_for_user( $user_id );

		// Handle different return cases
		if ( null === $visible_products ) {
			// No filtering needed - return unchanged query args
			return $query_args;
		} elseif ( ! empty( $visible_products ) ) {
			if ( isset( $query_args['post__in'] ) && ! empty( $query_args['post__in'] ) ) {
				// Intersect with existing restrictions
				$query_args['post__in'] = array_intersect( $query_args['post__in'], $visible_products );
			} else {
				$query_args['post__in'] = $visible_products;
			}
		} else {
			// No visible products - show none
			$query_args['post__in'] = array( 0 );
		}

		return $query_args;
	}

	/**
	 * Filter posts WHERE clause for additional product filtering.
	 *
	 * @param string   $where WHERE clause.
	 * @param WP_Query $query Query object.
	 * @return string Filtered WHERE clause.
	 */
	public function filter_posts_where( $where, $query ) {
		// Only apply to product queries on frontend
		if ( is_admin() || ! isset( $query->query_vars['post_type'] ) || 'product' !== $query->query_vars['post_type'] ) {
			return $where;
		}

		// Additional WHERE conditions can be added here if needed
		return $where;
	}

	/**
	 * Filter admin product queries.
	 *
	 * @param WP_Query $query Query object.
	 */
	public function filter_admin_product_query( $query ) {
		// Only filter specific admin contexts where visibility matters
		if ( ! is_admin() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// Add any admin-specific filtering here if needed
	}

	/**
	 * Validate product access for security.
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id User ID.
	 * @return bool True if access is allowed.
	 */
	public function validate_product_access( $product_id, $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Always validate access server-side
		$has_access = $this->is_product_visible_to_user( $product_id, $user_id );

		// Log access attempts for security auditing
		if ( ! $has_access && WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( "B2B Sales Kit Security: Access denied for user {$user_id} to product {$product_id}" );
		}

		// Allow other modules to hook into access validation
		$has_access = apply_filters( 'b2bsk_validate_product_access', $has_access, $product_id, $user_id );

		return $has_access;
	}

	/**
	 * Validate and enforce product access (dies on failure).
	 *
	 * @param int $product_id Product ID.
	 * @param int $user_id User ID.
	 */
	public function enforce_product_access( $product_id, $user_id = 0 ) {
		if ( ! $this->validate_product_access( $product_id, $user_id ) ) {
			// Log security violation
			if ( WP_DEBUG && WP_DEBUG_LOG ) {
				$user_id = $user_id ?: get_current_user_id();
				error_log( "B2B Sales Kit Security: Unauthorized access attempt by user {$user_id} to product {$product_id}" );
			}

			// Die with appropriate message
			wp_die(
				esc_html__( 'Access denied. You do not have permission to view this product.', 'b2b-sales-kit' ),
				esc_html__( 'Access Denied', 'b2b-sales-kit' ),
				array(
					'response' => 403,
					'back_link' => true,
				)
			);
		}
	}

	/**
	 * Validate cart access for security.
	 *
	 * @param bool   $passed Current validation status.
	 * @param int    $product_id Product ID.
	 * @param int    $quantity Quantity.
	 * @param int    $variation_id Variation ID.
	 * @param array  $variations Variations.
	 * @param array  $cart_item_data Cart item data.
	 * @return bool True if validation passes.
	 */
	public function validate_cart_access( $passed, $product_id, $quantity, $variation_id = 0, $variations = array(), $cart_item_data = array() ) {
		if ( ! $passed ) {
			return false;
		}

		$user_id = get_current_user_id();
		
		// Check main product access
		if ( ! $this->validate_product_access( $product_id, $user_id ) ) {
			wc_add_notice( 
				esc_html__( 'You do not have permission to add this product to your cart.', 'b2b-sales-kit' ), 
				'error' 
			);
			return false;
		}

		// Check variation access if applicable
		if ( $variation_id && ! $this->validate_product_access( $variation_id, $user_id ) ) {
			wc_add_notice( 
				esc_html__( 'You do not have permission to add this product variation to your cart.', 'b2b-sales-kit' ), 
				'error' 
			);
			return false;
		}

		return true;
	}

	/**
	 * Clear visibility cache for specific users or all users.
	 *
	 * @param int $user_id Optional. User ID to clear cache for. 0 = all users.
	 * @param int $group_id Optional. Group ID - clears cache for all users in group.
	 */
	public function clear_visibility_cache( $user_id = 0, $group_id = 0 ) {
		if ( $user_id ) {
			// Clear specific user cache
			delete_transient( "b2b_sales_kit_user_visible_products_{$user_id}" );
			delete_transient( "b2bsk_user_visible_products_{$user_id}" );
		} elseif ( $group_id ) {
			// Clear cache for all users in a specific group
			$this->clear_group_visibility_cache( $group_id );
		} else {
			// Clear all visibility caches
			$this->clear_all_visibility_caches();
		}

		// Clear cache references
		if ( $user_id ) {
			$user_cache_refs = get_option( 'b2b_sales_kit_user_visibility_cache_refs', array() );
			unset( $user_cache_refs[ $user_id ] );
			update_option( 'b2b_sales_kit_user_visibility_cache_refs', $user_cache_refs );
		}
	}

	/**
	 * Clear visibility cache for all users in a group.
	 *
	 * @param int $group_id Group ID.
	 */
	private function clear_group_visibility_cache( $group_id ) {
		if ( ! $group_id || ! $this->is_groups_module_active() ) {
			return;
		}

		// Get all users in the group
		$users_in_group = get_users( array(
			'meta_key'   => '_b2bsk_group_id',
			'meta_value' => $group_id,
			'fields'     => 'ID',
		) );

		foreach ( $users_in_group as $user_id ) {
			$this->clear_visibility_cache( $user_id );
		}
	}

	/**
	 * Clear all visibility caches efficiently.
	 */
	private function clear_all_visibility_caches() {
		global $wpdb;

		// Clear all visibility transients
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_user_visible_products_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_user_visible_products_' ) . '%',
				$wpdb->esc_like( '_transient_b2b_sales_kit_product_visible_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_product_visible_' ) . '%'
			)
		);

		// Clear cache references
		delete_option( 'b2b_sales_kit_user_visibility_cache_refs' );
	}
}

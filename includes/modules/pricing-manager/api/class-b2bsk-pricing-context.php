<?php
/**
 * B2B Sales Kit Pricing Context
 *
 * @package B2BSalesKit
 * @subpackage PricingManager
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\PricingManager\API;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pricing Context class.
 *
 * Handles context abstraction for different pricing scenarios (groups, customers, B2C).
 *
 * @since 1.0.0
 */
class B2BSK_Pricing_Context {

	/**
	 * Context type.
	 *
	 * @var string group|customer|b2c
	 */
	private $type;

	/**
	 * Context ID.
	 *
	 * @var mixed
	 */
	private $id;

	/**
	 * Context data cache.
	 *
	 * @var array
	 */
	private $data_cache = array();

	/**
	 * Constructor.
	 *
	 * @param string $type Context type (group, customer, b2c).
	 * @param mixed  $id   Context ID.
	 */
	public function __construct( $type, $id ) {
		$this->type = $type;
		$this->id = $id;
	}

	/**
	 * Get context type.
	 *
	 * @return string
	 */
	public function get_type() {
		return $this->type;
	}

	/**
	 * Get context ID.
	 *
	 * @return mixed
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Get display name for this context.
	 *
	 * @return string
	 */
	public function get_display_name() {
		switch ( $this->type ) {
			case 'customer':
				$user = get_user_by( 'id', $this->id );
				return $user ? $user->display_name : __( 'Unknown Customer', 'b2b-sales-kit' );

			case 'group':
				$group = get_post( $this->id );
				return $group ? $group->post_title : __( 'Unknown Group', 'b2b-sales-kit' );

			case 'b2c':
				return __( 'Retail Customers', 'b2b-sales-kit' );

			default:
				return __( 'Unknown Context', 'b2b-sales-kit' );
		}
	}

	/**
	 * Get description for this context.
	 *
	 * @return string
	 */
	public function get_description() {
		switch ( $this->type ) {
			case 'customer':
				$user = get_user_by( 'id', $this->id );
				if ( ! $user ) {
					return __( 'Customer not found', 'b2b-sales-kit' );
				}
				$group_name = B2BSK_Helper::get_user_group_name( $this->id );
				return sprintf(
					/* translators: 1: customer email, 2: group name */
					__( 'Individual pricing for %1$s (Member of: %2$s)', 'b2b-sales-kit' ),
					$user->user_email,
					$group_name
				);

			case 'group':
				$group = get_post( $this->id );
				if ( ! $group ) {
					return __( 'Group not found', 'b2b-sales-kit' );
				}
				return sprintf(
					/* translators: %s: group name */
					__( 'Manage custom pricing for the %s group. Set group-specific regular and sale prices for products.', 'b2b-sales-kit' ),
					'<strong>' . esc_html( $group->post_title ) . '</strong>'
				);

			case 'b2c':
				return __( 'Manage standard WooCommerce pricing for retail customers. Changes will affect your main product catalog pricing.', 'b2b-sales-kit' );

			default:
				return __( 'Unknown pricing context', 'b2b-sales-kit' );
		}
	}

	/**
	 * Get group ID for this context.
	 *
	 * @return int|string Group ID or 'b2c'
	 */
	public function get_group_id() {
		switch ( $this->type ) {
			case 'customer':
				return B2BSK_Helper::get_user_group( $this->id );

			case 'group':
				return $this->id;

			case 'b2c':
				return 'b2c';

			default:
				return 0;
		}
	}

	/**
	 * Get pricing filters for this context.
	 *
	 * @return array
	 */
	public function get_pricing_filters() {
		switch ( $this->type ) {
			case 'customer':
				return array(
					'all' => __( 'All Products', 'b2b-sales-kit' ),
					'custom_pricing' => __( 'Has Custom Pricing', 'b2b-sales-kit' ),
					'no_custom_pricing' => __( 'Standard Pricing Only', 'b2b-sales-kit' ),
					'recent_orders' => __( 'From Recent Orders', 'b2b-sales-kit' ),
				);

			case 'group':
				return array(
					'all' => __( 'All Products', 'b2b-sales-kit' ),
					'custom_only' => __( 'With Custom Pricing', 'b2b-sales-kit' ),
					'no_custom' => __( 'No Custom Pricing', 'b2b-sales-kit' ),
				);

			case 'b2c':
				return array(
					'all' => __( 'All Products', 'b2b-sales-kit' ),
					'on_sale' => __( 'On Sale', 'b2b-sales-kit' ),
					'not_on_sale' => __( 'Not On Sale', 'b2b-sales-kit' ),
				);

			default:
				return array();
		}
	}

	/**
	 * Check if this context supports a feature.
	 *
	 * @param string $feature Feature name.
	 * @return bool
	 */
	public function supports( $feature ) {
		$features = array(
			'pricing_audit' => array( 'customer', 'group' ),
			'inline_editing' => array( 'customer', 'group', 'b2c' ),
			'rule_creation' => array( 'customer' ),
			'bulk_pricing' => array( 'group' ),
			'individual_rules' => array( 'customer' ),
		);

		return isset( $features[ $feature ] ) && in_array( $this->type, $features[ $feature ], true );
	}

	/**
	 * Get context metadata.
	 *
	 * @param string $key Metadata key.
	 * @return mixed
	 */
	public function get_meta( $key ) {
		if ( isset( $this->data_cache[ $key ] ) ) {
			return $this->data_cache[ $key ];
		}

		$value = null;

		switch ( $this->type ) {
			case 'customer':
				if ( 'user_object' === $key ) {
					$value = get_user_by( 'id', $this->id );
				} elseif ( 'group_id' === $key ) {
					$value = B2BSK_Helper::get_user_group( $this->id );
				} elseif ( 'is_b2b' === $key ) {
					$value = B2BSK_Helper::is_b2b_user( $this->id );
				} elseif ( 'pricing_summary' === $key ) {
					$value = B2BSK_Helper::get_user_custom_pricing_summary( $this->id );
				}
				break;

			case 'group':
				if ( 'group_object' === $key ) {
					$value = get_post( $this->id );
				} elseif ( 'member_count' === $key ) {
					$value = $this->get_group_member_count();
				}
				break;

			case 'b2c':
				if ( 'customer_count' === $key ) {
					$value = $this->get_b2c_customer_count();
				}
				break;
		}

		$this->data_cache[ $key ] = $value;
		return $value;
	}

	/**
	 * Get group member count.
	 *
	 * @return int
	 */
	private function get_group_member_count() {
		$users = get_users( array(
			'meta_key' => '_b2bsk_group_id',
			'meta_value' => $this->id,
			'count_total' => true,
		) );

		return is_array( $users ) ? count( $users ) : 0;
	}

	/**
	 * Get B2C customer count.
	 *
	 * @return int
	 */
	private function get_b2c_customer_count() {
		$count = get_transient( 'b2bsk_b2c_customer_count' );
		if ( false === $count ) {
			$users = get_users( array(
				'meta_query' => array(
					'relation' => 'OR',
					array(
						'key' => '_b2bsk_is_b2b',
						'value' => 'no',
						'compare' => '=',
					),
					array(
						'key' => '_b2bsk_is_b2b',
						'compare' => 'NOT EXISTS',
					),
				),
				'count_total' => true,
			) );

			$count = is_array( $users ) ? count( $users ) : 0;
			set_transient( 'b2bsk_b2c_customer_count', $count, HOUR_IN_SECONDS );
		}

		return $count;
	}

	/**
	 * Get applicable products for this context.
	 *
	 * @param array $filters Filters to apply.
	 * @return array Product IDs or WC_Product objects.
	 */
	public function get_applicable_products( $filters = array() ) {
		$defaults = array(
			'limit' => 20,
			'offset' => 0,
			'search' => '',
			'category' => '',
			'status' => 'all',
			'return' => 'objects', // 'objects' or 'ids'
		);

		$filters = wp_parse_args( $filters, $defaults );

		// Base query args
		$args = array(
			'status' => 'publish',
			'limit' => $filters['limit'],
			'offset' => $filters['offset'],
			'orderby' => 'name',
			'order' => 'ASC',
		);

		// Search by both product name and SKU
		if ( ! empty( $filters['search'] ) ) {
			$search_term = sanitize_text_field( $filters['search'] );
			
			// Use a more sophisticated search approach that includes SKU
			// First, try to get products by exact SKU match
			$sku_products = wc_get_products( array(
				'sku' => $search_term,
				'status' => 'publish',
				'limit' => -1,
			) );
			
			// If we found exact SKU match, use those product IDs
			if ( ! empty( $sku_products ) ) {
				$args['include'] = wp_list_pluck( $sku_products, 'id' );
			} else {
				// No exact SKU match, so search by title and partial SKU
				$args['s'] = $search_term;
				
				// Also add meta query for partial SKU search
				$meta_query = isset( $args['meta_query'] ) ? $args['meta_query'] : array();
				$meta_query['relation'] = 'OR';
				$meta_query[] = array(
					'key' => '_sku',
					'value' => $search_term,
					'compare' => 'LIKE',
				);
				$args['meta_query'] = $meta_query;
			}
		}

		// Category filter
		if ( ! empty( $filters['category'] ) ) {
			$category_id = absint( $filters['category'] );
			if ( $category_id > 0 ) {
				$args['tax_query'] = array(
					array(
						'taxonomy' => 'product_cat',
						'field'    => 'term_id',
						'terms'    => $category_id,
					),
				);
			}
		}

		// Stock status filter
		if ( ! empty( $filters['stock'] ) ) {
			$stock_status = sanitize_text_field( $filters['stock'] );
			$valid_stock_statuses = array( 'instock', 'outofstock', 'onbackorder' );
			if ( in_array( $stock_status, $valid_stock_statuses, true ) ) {
				$args['stock_status'] = $stock_status;
			}
		}

		// Context-specific filtering
		$products = wc_get_products( $args );

		// Apply context-specific filters
		if ( 'all' !== $filters['status'] ) {
			$products = $this->filter_products_by_status( $products, $filters['status'] );
		}

		return 'ids' === $filters['return'] ? wp_list_pluck( $products, 'id' ) : $products;
	}

	/**
	 * Filter products by status based on context.
	 *
	 * @param array  $products Products to filter.
	 * @param string $status   Status to filter by.
	 * @return array Filtered products.
	 */
	private function filter_products_by_status( $products, $status ) {
		$filtered = array();

		foreach ( $products as $product ) {
			$include = false;

			switch ( $this->type ) {
				case 'customer':
					$include = $this->customer_product_matches_status( $product, $status );
					break;

				case 'group':
					$include = $this->group_product_matches_status( $product, $status );
					break;

				case 'b2c':
					$include = $this->b2c_product_matches_status( $product, $status );
					break;
			}

			if ( $include ) {
				$filtered[] = $product;
			}
		}

		return $filtered;
	}

	/**
	 * Check if customer product matches status filter.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $status  Status to check.
	 * @return bool
	 */
	private function customer_product_matches_status( $product, $status ) {
		switch ( $status ) {
			case 'custom_pricing':
				// Check if customer has individual pricing rules for this product
				$rules = get_posts( array(
					'post_type' => 'b2bsk_price_rule',
					'post_status' => 'publish',
					'meta_query' => array(
						array(
							'key' => '_b2bsk_applies_to_user_id',
							'value' => $this->id,
							'compare' => '=',
						),
						array(
							'key' => '_b2bsk_applies_to_product_id',
							'value' => $product->get_id(),
							'compare' => '=',
						),
					),
				) );
				return ! empty( $rules );

			case 'no_custom_pricing':
				// Inverse of above
				$rules = get_posts( array(
					'post_type' => 'b2bsk_price_rule',
					'post_status' => 'publish',
					'meta_query' => array(
						array(
							'key' => '_b2bsk_applies_to_user_id',
							'value' => $this->id,
							'compare' => '=',
						),
						array(
							'key' => '_b2bsk_applies_to_product_id',
							'value' => $product->get_id(),
							'compare' => '=',
						),
					),
				) );
				return empty( $rules );

			case 'recent_orders':
				// Check if customer has ordered this product recently
				return $this->customer_has_ordered_product( $product->get_id() );

			default:
				return true;
		}
	}

	/**
	 * Check if group product matches status filter.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $status  Status to check.
	 * @return bool
	 */
	private function group_product_matches_status( $product, $status ) {
		switch ( $status ) {
			case 'custom_only':
				$group_price = get_post_meta( $product->get_id(), '_b2bsk_group_price_regular_' . $this->id, true );
				return ! empty( $group_price );

			case 'no_custom':
				$group_price = get_post_meta( $product->get_id(), '_b2bsk_group_price_regular_' . $this->id, true );
				return empty( $group_price );

			default:
				return true;
		}
	}

	/**
	 * Check if B2C product matches status filter.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $status  Status to check.
	 * @return bool
	 */
	private function b2c_product_matches_status( $product, $status ) {
		switch ( $status ) {
			case 'on_sale':
				return $product->is_on_sale();

			case 'not_on_sale':
				return ! $product->is_on_sale();

			default:
				return true;
		}
	}

	/**
	 * Check if customer has ordered a product recently.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	private function customer_has_ordered_product( $product_id ) {
		if ( 'customer' !== $this->type ) {
			return false;
		}

		$orders = wc_get_orders( array(
			'customer_id' => $this->id,
			'status' => array( 'completed', 'processing' ),
			'limit' => 10,
			'date_created' => '>' . ( time() - 6 * MONTH_IN_SECONDS ), // Last 6 months
		) );

		foreach ( $orders as $order ) {
			foreach ( $order->get_items() as $item ) {
				if ( $item->get_product_id() === $product_id ) {
					return true;
				}
			}
		}

		return false;
	}
}
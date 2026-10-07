<?php
/**
 * HPOS-safe order query helpers.
 *
 * Centralizes order aggregates and lookups so admin/dashboard/helper
 * code never needs raw `wp_posts` shop_order SQL.
 *
 * @package B2BSalesKit
 * @subpackage Core
 * @since 1.16.0
 */

namespace B2BSalesKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order query utility class.
 */
class B2BSK_Order_Query {

	/**
	 * Whether High-Performance Order Storage is in use.
	 *
	 * @return bool
	 */
	public static function is_hpos() {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Count orders in a date range (optional B2B-only filter).
	 *
	 * @param string $date_from Y-m-d start (inclusive).
	 * @param string $date_to   Y-m-d end (inclusive).
	 * @param bool   $b2b_only  Only orders with _b2bsk_is_b2b_order = yes.
	 * @param array  $statuses  Order statuses (with or without wc- prefix).
	 * @return int
	 */
	public static function count_for_date_range( $date_from, $date_to, $b2b_only = false, $statuses = array( 'wc-completed', 'wc-processing' ) ) {
		global $wpdb;

		$statuses = self::normalize_statuses( $statuses );
		$status_placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$date_to_end = $date_to . ' 23:59:59';

		if ( self::is_hpos() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			$meta_table   = $wpdb->prefix . 'wc_orders_meta';

			$sql = "SELECT COUNT( DISTINCT o.id ) FROM {$orders_table} o";
			if ( $b2b_only ) {
				$sql .= " INNER JOIN {$meta_table} ob2b ON ob2b.order_id = o.id AND ob2b.meta_key = '_b2bsk_is_b2b_order' AND ob2b.meta_value = 'yes'";
			}
			$sql .= " WHERE o.type = 'shop_order' AND o.status IN ({$status_placeholders}) AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s";

			$args = array_merge(
				$statuses,
				array(
					get_gmt_from_date( $date_from . ' 00:00:00' ),
					get_gmt_from_date( $date_to_end ),
				)
			);

			return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$sql = "SELECT COUNT( DISTINCT o.ID ) FROM {$wpdb->posts} o";
		if ( $b2b_only ) {
			$sql .= " INNER JOIN {$wpdb->postmeta} ob2b ON ob2b.post_id = o.ID AND ob2b.meta_key = '_b2bsk_is_b2b_order' AND ob2b.meta_value = 'yes'";
		}
		$sql .= " WHERE o.post_type = 'shop_order' AND o.post_status IN ({$status_placeholders}) AND o.post_date >= %s AND o.post_date <= %s";

		$args = array_merge( $statuses, array( $date_from . ' 00:00:00', $date_to_end ) );

		return (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Sum order totals in a date range (optional B2B-only filter).
	 *
	 * @param string $date_from Y-m-d start.
	 * @param string $date_to   Y-m-d end.
	 * @param bool   $b2b_only  Only B2B orders.
	 * @param array  $statuses  Statuses.
	 * @return float
	 */
	public static function sum_total_for_date_range( $date_from, $date_to, $b2b_only = false, $statuses = array( 'wc-completed', 'wc-processing' ) ) {
		global $wpdb;

		$statuses = self::normalize_statuses( $statuses );
		$status_placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$date_to_end = $date_to . ' 23:59:59';

		if ( self::is_hpos() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			$meta_table   = $wpdb->prefix . 'wc_orders_meta';

			$sql = "SELECT COALESCE( SUM( o.total_amount ), 0 ) FROM {$orders_table} o";
			if ( $b2b_only ) {
				$sql .= " INNER JOIN {$meta_table} ob2b ON ob2b.order_id = o.id AND ob2b.meta_key = '_b2bsk_is_b2b_order' AND ob2b.meta_value = 'yes'";
			}
			$sql .= " WHERE o.type = 'shop_order' AND o.status IN ({$status_placeholders}) AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s";

			$args = array_merge(
				$statuses,
				array(
					get_gmt_from_date( $date_from . ' 00:00:00' ),
					get_gmt_from_date( $date_to_end ),
				)
			);

			return (float) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$sql = "SELECT COALESCE( SUM( CAST( ot.meta_value AS DECIMAL(20,4) ) ), 0 )
			FROM {$wpdb->posts} o
			INNER JOIN {$wpdb->postmeta} ot ON ot.post_id = o.ID AND ot.meta_key = '_order_total'";
		if ( $b2b_only ) {
			$sql .= " INNER JOIN {$wpdb->postmeta} ob2b ON ob2b.post_id = o.ID AND ob2b.meta_key = '_b2bsk_is_b2b_order' AND ob2b.meta_value = 'yes'";
		}
		$sql .= " WHERE o.post_type = 'shop_order' AND o.post_status IN ({$status_placeholders}) AND o.post_date >= %s AND o.post_date <= %s";

		$args = array_merge( $statuses, array( $date_from . ' 00:00:00', $date_to_end ) );

		return (float) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Sum net spend (total - tax) for a customer without hydrating order objects.
	 *
	 * @param int   $user_id  Customer user ID.
	 * @param array $statuses Statuses to include.
	 * @return float
	 */
	public static function sum_customer_net_spent( $user_id, $statuses = array( 'wc-completed' ) ) {
		global $wpdb;

		$user_id  = absint( $user_id );
		$statuses = self::normalize_statuses( $statuses );
		if ( ! $user_id || empty( $statuses ) ) {
			return 0.0;
		}

		$status_placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		if ( self::is_hpos() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			// total_amount is gross; tax_amount available on HPOS orders table in WC 7+.
			$sql = "SELECT COALESCE( SUM( o.total_amount - COALESCE( o.tax_amount, 0 ) ), 0 )
				FROM {$orders_table} o
				WHERE o.type = 'shop_order'
				AND o.customer_id = %d
				AND o.status IN ({$status_placeholders})";

			$args = array_merge( array( $user_id ), $statuses );
			return (float) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$sql = "SELECT COALESCE( SUM(
					CAST( total.meta_value AS DECIMAL(20,4) ) - COALESCE( CAST( tax.meta_value AS DECIMAL(20,4) ), 0 )
				), 0 )
			FROM {$wpdb->posts} o
			INNER JOIN {$wpdb->postmeta} total ON total.post_id = o.ID AND total.meta_key = '_order_total'
			LEFT JOIN {$wpdb->postmeta} tax ON tax.post_id = o.ID AND tax.meta_key = '_order_tax'
			INNER JOIN {$wpdb->postmeta} cust ON cust.post_id = o.ID AND cust.meta_key = '_customer_user' AND cust.meta_value = %d
			WHERE o.post_type = 'shop_order'
			AND o.post_status IN ({$status_placeholders})";

		$args = array_merge( array( $user_id ), $statuses );
		return (float) $wpdb->get_var( $wpdb->prepare( $sql, ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Paginated order IDs via wc_get_orders (always HPOS-safe).
	 *
	 * @param array $args WC_Order_Query-compatible args. Defaults force sane limits.
	 * @return array|object Array of IDs or paginate object when paginate=true.
	 */
	public static function get_orders( $args = array() ) {
		$defaults = array(
			'limit'   => 50,
			'return'  => 'ids',
			'orderby' => 'date',
			'order'   => 'DESC',
			'type'    => 'shop_order',
		);

		$args = wp_parse_args( $args, $defaults );

		// Guard against accidental full-table scans.
		if ( isset( $args['limit'] ) && (int) $args['limit'] < 0 ) {
			$args['limit'] = 100;
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'B2B Sales Kit: B2BSK_Order_Query::get_orders refused limit=-1; capped at 100. Use paginate or explicit rebuild tools.' );
			}
		}

		return wc_get_orders( $args );
	}

	/**
	 * Normalize status slugs to include wc- prefix.
	 *
	 * @param array $statuses Status list.
	 * @return array
	 */
	private static function normalize_statuses( $statuses ) {
		$out = array();
		foreach ( (array) $statuses as $status ) {
			$status = (string) $status;
			if ( 0 !== strpos( $status, 'wc-' ) && 'trash' !== $status && 'auto-draft' !== $status ) {
				$status = 'wc-' . $status;
			}
			$out[] = $status;
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Search order IDs by numeric prefix (admin autocomplete).
	 *
	 * @param string $prefix ID prefix.
	 * @param int    $limit  Max results.
	 * @return array List of objects with ->ID.
	 */
	public static function search_ids_by_prefix( $prefix, $limit = 10 ) {
		global $wpdb;

		$prefix = preg_replace( '/[^0-9]/', '', (string) $prefix );
		$limit  = max( 1, min( 50, (int) $limit ) );
		if ( '' === $prefix ) {
			return array();
		}

		if ( self::is_hpos() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id AS ID FROM {$orders_table}
					WHERE type = 'shop_order'
					AND status NOT IN ( 'trash', 'auto-draft', 'wc-trash' )
					AND CAST( id AS CHAR ) LIKE %s
					ORDER BY id DESC
					LIMIT %d",
					$prefix . '%',
					$limit
				)
			);
			return is_array( $rows ) ? $rows : array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				WHERE p.post_type = 'shop_order'
				AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				AND p.ID LIKE %s
				ORDER BY p.ID DESC
				LIMIT %d",
				$prefix . '%',
				$limit
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Search orders by meta key/value LIKE (admin autocomplete).
	 *
	 * @param array  $meta_keys Meta keys to search.
	 * @param string $search    Search term.
	 * @param int    $limit     Max rows.
	 * @return array List of objects: meta_value, meta_key, order_id.
	 */
	public static function search_by_meta_like( array $meta_keys, $search, $limit = 20 ) {
		global $wpdb;

		$meta_keys = array_values( array_filter( array_map( 'strval', $meta_keys ) ) );
		$limit     = max( 1, min( 50, (int) $limit ) );
		$search    = (string) $search;
		if ( empty( $meta_keys ) || '' === $search ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
		$like         = '%' . $wpdb->esc_like( $search ) . '%';

		if ( self::is_hpos() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			$meta_table   = $wpdb->prefix . 'wc_orders_meta';
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$sql  = "SELECT DISTINCT om.meta_value, om.meta_key, o.id AS order_id
				FROM {$meta_table} om
				INNER JOIN {$orders_table} o ON o.id = om.order_id
				WHERE o.type = 'shop_order'
				AND o.status NOT IN ( 'trash', 'auto-draft', 'wc-trash' )
				AND om.meta_key IN ( {$placeholders} )
				AND om.meta_value LIKE %s
				AND om.meta_value != ''
				ORDER BY o.date_created_gmt DESC
				LIMIT %d";
			// phpcs:enable
			$args = array_merge( $meta_keys, array( $like, $limit ) );
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) );
			return is_array( $rows ) ? $rows : array();
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$sql  = "SELECT DISTINCT om.meta_value, om.meta_key, p.ID AS order_id
			FROM {$wpdb->postmeta} om
			INNER JOIN {$wpdb->posts} p ON om.post_id = p.ID
			WHERE p.post_type = 'shop_order'
			AND p.post_status NOT IN ( 'trash', 'auto-draft' )
			AND om.meta_key IN ( {$placeholders} )
			AND om.meta_value LIKE %s
			AND om.meta_value != ''
			ORDER BY p.post_date DESC
			LIMIT %d";
		// phpcs:enable
		$args = array_merge( $meta_keys, array( $like, $limit ) );
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Search orders by billing first/last name LIKE.
	 *
	 * @param string $search Search term.
	 * @param int    $limit  Max rows.
	 * @return array Objects: full_name, first_name, last_name, order_id.
	 */
	public static function search_by_billing_name( $search, $limit = 15 ) {
		global $wpdb;

		$limit = max( 1, min( 50, (int) $limit ) );
		$like  = '%' . $wpdb->esc_like( (string) $search ) . '%';
		if ( '' === $search ) {
			return array();
		}

		if ( self::is_hpos() ) {
			$orders_table   = $wpdb->prefix . 'wc_orders';
			$addresses      = $wpdb->prefix . 'wc_order_addresses';
			// Prefer addresses table when present.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$has_addresses = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $addresses ) );
			if ( $has_addresses === $addresses ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT DISTINCT
							TRIM( CONCAT( COALESCE(a.first_name,''), ' ', COALESCE(a.last_name,'') ) ) AS full_name,
							a.first_name,
							a.last_name,
							o.id AS order_id
						FROM {$orders_table} o
						INNER JOIN {$addresses} a ON a.order_id = o.id AND a.address_type = 'billing'
						WHERE o.type = 'shop_order'
						AND o.status NOT IN ( 'trash', 'auto-draft', 'wc-trash' )
						AND (
							a.first_name LIKE %s
							OR a.last_name LIKE %s
							OR CONCAT( a.first_name, ' ', a.last_name ) LIKE %s
						)
						AND a.first_name != ''
						AND a.last_name != ''
						ORDER BY o.date_created_gmt DESC
						LIMIT %d",
						$like,
						$like,
						$like,
						$limit
					)
				);
				return is_array( $rows ) ? $rows : array();
			}

			// Fallback: orders meta.
			return self::search_by_meta_like( array( '_billing_first_name', '_billing_last_name' ), $search, $limit );
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT
					CONCAT( om1.meta_value, ' ', om2.meta_value ) AS full_name,
					om1.meta_value AS first_name,
					om2.meta_value AS last_name,
					p.ID AS order_id
				FROM {$wpdb->postmeta} om1
				INNER JOIN {$wpdb->postmeta} om2 ON om1.post_id = om2.post_id
				INNER JOIN {$wpdb->posts} p ON om1.post_id = p.ID
				WHERE p.post_type = 'shop_order'
				AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				AND om1.meta_key = '_billing_first_name'
				AND om2.meta_key = '_billing_last_name'
				AND (
					om1.meta_value LIKE %s
					OR om2.meta_value LIKE %s
					OR CONCAT( om1.meta_value, ' ', om2.meta_value ) LIKE %s
				)
				AND om1.meta_value != ''
				AND om2.meta_value != ''
				ORDER BY p.post_date DESC
				LIMIT %d",
				$like,
				$like,
				$like,
				$limit
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Find guest order IDs by billing email (no customer_user).
	 *
	 * @param string $email            Email.
	 * @param int    $exclude_order_id Exclude ID.
	 * @param int    $limit            Cap.
	 * @return int[]
	 */
	public static function find_guest_order_ids_by_email( $email, $exclude_order_id = 0, $limit = 100 ) {
		global $wpdb;

		$email            = sanitize_email( $email );
		$exclude_order_id = absint( $exclude_order_id );
		$limit            = max( 1, min( 500, (int) $limit ) );
		if ( ! $email ) {
			return array();
		}

		if ( self::is_hpos() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT o.id FROM {$orders_table} o
					WHERE o.type = 'shop_order'
					AND o.billing_email = %s
					AND ( o.customer_id IS NULL OR o.customer_id = 0 )
					AND o.id != %d
					ORDER BY o.date_created_gmt DESC
					LIMIT %d",
					$email,
					$exclude_order_id,
					$limit
				)
			);
			return array_map( 'absint', (array) $ids );
		}

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
				LEFT JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = '_customer_user'
				WHERE p.post_type = 'shop_order'
				AND pm.meta_key = '_billing_email'
				AND pm.meta_value = %s
				AND ( pm2.meta_value IS NULL OR pm2.meta_value = '0' )
				AND p.ID != %d
				ORDER BY p.post_date DESC
				LIMIT %d",
				$email,
				$exclude_order_id,
				$limit
			)
		);
		return array_map( 'absint', (array) $ids );
	}

	/**
	 * Top B2B customers by spend in a date range (HPOS-aware).
	 *
	 * @param string $date_from Y-m-d.
	 * @param string $date_to   Y-m-d.
	 * @param int    $group_id  Optional group filter (order meta _b2bsk_customer_group).
	 * @param int    $limit     Limit.
	 * @return array Rows: user_id, name, group_id, order_count, total_spent.
	 */
	public static function top_b2b_customers( $date_from, $date_to, $group_id = 0, $limit = 20 ) {
		global $wpdb;

		$statuses            = self::normalize_statuses( array( 'wc-completed', 'wc-processing' ) );
		$status_placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$date_to_end         = $date_to . ' 23:59:59';
		$limit               = max( 1, min( 100, (int) $limit ) );
		$group_id            = absint( $group_id );

		if ( self::is_hpos() ) {
			$orders_table = $wpdb->prefix . 'wc_orders';
			$meta_table   = $wpdb->prefix . 'wc_orders_meta';

			$sql = "SELECT
				u.ID AS user_id,
				u.display_name AS name,
				umg.meta_value AS group_id,
				COUNT( DISTINCT o.id ) AS order_count,
				COALESCE( SUM( o.total_amount ), 0 ) AS total_spent
			FROM {$orders_table} o
			INNER JOIN {$meta_table} ob2b
				ON ob2b.order_id = o.id AND ob2b.meta_key = '_b2bsk_is_b2b_order' AND ob2b.meta_value = 'yes'
			INNER JOIN {$wpdb->users} u ON u.ID = o.customer_id
			LEFT JOIN {$wpdb->usermeta} umg
				ON umg.user_id = u.ID AND umg.meta_key IN ( '_b2bsk_group_id', '_b2bsk_customergroup' )
			";

			$args = array();
			if ( $group_id > 0 ) {
				$sql   .= " INNER JOIN {$meta_table} og ON og.order_id = o.id AND og.meta_key = '_b2bsk_customer_group' AND og.meta_value = %d ";
				$args[] = $group_id;
			}

			$sql .= " WHERE o.type = 'shop_order'
				AND o.status IN ( {$status_placeholders} )
				AND o.date_created_gmt >= %s
				AND o.date_created_gmt <= %s
				AND o.customer_id > 0
				GROUP BY u.ID, u.display_name, umg.meta_value
				ORDER BY total_spent DESC
				LIMIT %d";

			$args = array_merge(
				$args,
				$statuses,
				array(
					get_gmt_from_date( $date_from . ' 00:00:00' ),
					get_gmt_from_date( $date_to_end ),
					$limit,
				)
			);

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A );
			return is_array( $rows ) ? $rows : array();
		}

		$sql = "SELECT
			u.ID AS user_id,
			u.display_name AS name,
			umg.meta_value AS group_id,
			COUNT( DISTINCT o.ID ) AS order_count,
			COALESCE( SUM( CAST( ot.meta_value AS DECIMAL(20,4) ) ), 0 ) AS total_spent
		FROM {$wpdb->posts} o
		INNER JOIN {$wpdb->postmeta} ob2b ON ob2b.post_id = o.ID AND ob2b.meta_key = '_b2bsk_is_b2b_order' AND ob2b.meta_value = 'yes'
		INNER JOIN {$wpdb->postmeta} ot ON ot.post_id = o.ID AND ot.meta_key = '_order_total'
		INNER JOIN {$wpdb->postmeta} ocu ON ocu.post_id = o.ID AND ocu.meta_key = '_customer_user'
		INNER JOIN {$wpdb->users} u ON u.ID = CAST( ocu.meta_value AS UNSIGNED )
		LEFT JOIN {$wpdb->usermeta} umg ON umg.user_id = u.ID AND umg.meta_key IN ( '_b2bsk_group_id', '_b2bsk_customergroup' )
		";

		$args = array();
		if ( $group_id > 0 ) {
			$sql   .= " INNER JOIN {$wpdb->postmeta} og ON og.post_id = o.ID AND og.meta_key = '_b2bsk_customer_group' AND og.meta_value = %d ";
			$args[] = $group_id;
		}

		$sql .= " WHERE o.post_type = 'shop_order'
			AND o.post_status IN ( {$status_placeholders} )
			AND o.post_date >= %s
			AND o.post_date <= %s
			AND CAST( ocu.meta_value AS UNSIGNED ) > 0
			GROUP BY u.ID, u.display_name, umg.meta_value
			ORDER BY total_spent DESC
			LIMIT %d";

		$args = array_merge( $args, $statuses, array( $date_from . ' 00:00:00', $date_to_end, $limit ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}
}

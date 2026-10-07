<?php
/**
 * Performance Migration Handler
 *
 * Handles migration of existing data to optimized formats for better performance.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Admin
 */

namespace B2BSalesKit\Admin;

/**
 * Performance Migration Handler Class
 */
class B2BSK_Performance_Migration {

	/**
	 * Run performance migrations.
	 */
	public static function run_performance_migrations() {
		$migrated = get_option( 'b2b_sales_kit_performance_migrations_completed', array() );

		// Migration 1: Convert dynamic rules to optimized format
		if ( ! in_array( 'rules_optimization_v1', $migrated ) ) {
			self::migrate_dynamic_rules_to_optimized_format();
			$migrated[] = 'rules_optimization_v1';
			update_option( 'b2b_sales_kit_performance_migrations_completed', $migrated );
		}

		// Migration 2: Pre-calculate user spending data
		if ( ! in_array( 'user_spending_cache_v1', $migrated ) ) {
			self::pre_calculate_user_spending_data();
			$migrated[] = 'user_spending_cache_v1';
			update_option( 'b2b_sales_kit_performance_migrations_completed', $migrated );
		}
	}

	/**
	 * Migrate dynamic rules to optimized format.
	 */
	private static function migrate_dynamic_rules_to_optimized_format() {
		// Get all pricing rules
		$rules = get_posts( array(
			'post_type'      => 'b2bsk_price_rule',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => -1,
			'meta_query'     => array(
				'relation' => 'OR',
				array(
					'key'     => '_b2bsk_applies_to_who_ids',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => '_b2bsk_applies_to_ids',
					'compare' => 'EXISTS',
				),
			),
		) );

		$migrated_count = 0;

		foreach ( $rules as $rule ) {
			// Check if already migrated by looking for optimized meta keys
			$has_optimized_data = get_post_meta( $rule->ID, '_b2bsk_applies_to_group_id', false ) ||
								 get_post_meta( $rule->ID, '_b2bsk_applies_to_user_id', false ) ||
								 get_post_meta( $rule->ID, '_b2bsk_applies_to_product_id', false ) ||
								 get_post_meta( $rule->ID, '_b2bsk_applies_to_category_id', false );

			if ( ! $has_optimized_data ) {
				\B2BSalesKit\Modules\DynamicRules\B2BSK_Dynamic_Pricing::migrate_rule_data( $rule->ID );
				$migrated_count++;
			}
		}

	}

	/**
	 * Pre-calculate user spending data for improved performance.
	 */
	private static function pre_calculate_user_spending_data() {
		// Get all B2B users with orders
		$users_with_orders = get_users( array(
			'meta_key'   => '_b2bsk_is_b2b',
			'meta_value' => 'yes',
			'fields'     => 'ID',
			'number'     => 100, // Process in batches to avoid memory issues
		) );

		$processed_count = 0;

		foreach ( $users_with_orders as $user_id ) {
			// Only pre-calculate for users who have orders
			$order_count = wc_get_orders( array(
				'customer_id' => $user_id,
				'status'      => array( 'wc-completed' ),
				'limit'       => 1,
				'return'      => 'ids',
			) );

			if ( ! empty( $order_count ) ) {
				// This will calculate and cache the spending data
				\B2BSalesKit\Core\B2BSK_Helper::get_customer_total_spent_without_tax( $user_id );
				$processed_count++;
			}
		}

	}

	/**
	 * Get migration status for admin display.
	 *
	 * @return array Migration status information.
	 */
	public static function get_migration_status() {
		$completed = get_option( 'b2b_sales_kit_performance_migrations_completed', array() );
		
		$migrations = array(
			'rules_optimization_v1' => array(
				'name'        => __( 'Dynamic Rules Optimization', 'b2b-sales-kit' ),
				'description' => __( 'Convert pricing rules to optimized database format for faster queries.', 'b2b-sales-kit' ),
				'completed'   => in_array( 'rules_optimization_v1', $completed ),
			),
			'user_spending_cache_v1' => array(
				'name'        => __( 'User Spending Cache', 'b2b-sales-kit' ),
				'description' => __( 'Pre-calculate user spending totals for improved performance.', 'b2b-sales-kit' ),
				'completed'   => in_array( 'user_spending_cache_v1', $completed ),
			),
		);

		return $migrations;
	}

	/**
	 * Force run a specific migration (for admin use).
	 *
	 * @param string $migration_key Migration key to run.
	 * @return bool Success status.
	 */
	public static function force_run_migration( $migration_key ) {
		switch ( $migration_key ) {
			case 'rules_optimization_v1':
				self::migrate_dynamic_rules_to_optimized_format();
				break;
			
			case 'user_spending_cache_v1':
				self::pre_calculate_user_spending_data();
				break;
			
			default:
				return false;
		}

		// Mark as completed
		$completed = get_option( 'b2b_sales_kit_performance_migrations_completed', array() );
		if ( ! in_array( $migration_key, $completed ) ) {
			$completed[] = $migration_key;
			update_option( 'b2b_sales_kit_performance_migrations_completed', $completed );
		}

		return true;
	}

	/**
	 * Clear all performance-related caches.
	 */
	public static function clear_all_performance_caches() {
		global $wpdb;

		// Clear visibility caches
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_user_visible_products_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_user_visible_products_' ) . '%'
			)
		);

		// Clear pricing rules caches
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_rules_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_rules_' ) . '%'
			)
		);

		// Clear user spending caches
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_user_spent_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_user_spent_' ) . '%'
			)
		);

		// Clear purchase history caches
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_user_bought_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_user_bought_' ) . '%',
				$wpdb->esc_like( '_transient_b2b_sales_kit_user_purchases_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_b2b_sales_kit_user_purchases_' ) . '%'
			)
		);

		// Clear user meta caches
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->usermeta} WHERE meta_key = %s",
				'_b2bsk_total_spent_cache'
			)
		);

		// Clear visibility cache references
		delete_option( 'b2b_sales_kit_user_visibility_cache_refs' );

		// Clear object cache groups
		wp_cache_flush_group( 'b2bsk_pricing' );
		wp_cache_flush_group( 'b2bsk_rules' );
		wp_cache_flush_group( 'b2bsk_visibility' );

	}

	/**
	 * Get performance cache statistics.
	 *
	 * @return array Cache statistics.
	 */
	public static function get_cache_statistics() {
		global $wpdb;

		// Count different types of cached data
		$stats = array();

		// Visibility caches
		$visibility_count = $wpdb->get_var( 
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_user_visible_products_' ) . '%'
			)
		);
		$stats['visibility_caches'] = (int) $visibility_count;

		// Rules caches
		$rules_count = $wpdb->get_var( 
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_rules_' ) . '%'
			)
		);
		$stats['rules_caches'] = (int) $rules_count;

		// User spending caches
		$spending_count = $wpdb->get_var( 
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s",
				'_b2bsk_total_spent_cache'
			)
		);
		$stats['spending_caches'] = (int) $spending_count;

		// Purchase history caches
		$purchase_count = $wpdb->get_var( 
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_b2b_sales_kit_user_purchases_' ) . '%'
			)
		);
		$stats['purchase_caches'] = (int) $purchase_count;

		return $stats;
	}
}
<?php
/**
 * Unified storefront price resolver.
 *
 * Single authority for resolving the effective product price for a user/group.
 * Request-scoped caching prevents repeated meta/rule work on product loops.
 *
 * @package B2BSalesKit
 * @subpackage DynamicRules
 * @since 1.16.0
 */

namespace B2BSalesKit\Modules\DynamicRules;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Price resolver service.
 */
class B2BSK_Price_Resolver {

	/**
	 * Request-level resolved prices.
	 *
	 * @var array<string,float|false>
	 */
	private static $request_cache = array();

	/**
	 * Request-level user group cache (local to pricing).
	 *
	 * @var array<int,int|string|false>
	 */
	private static $group_cache = array();

	/**
	 * Dynamic pricing engine (optional).
	 *
	 * @var B2BSK_Dynamic_Pricing|null
	 */
	private $dynamic_pricing;

	/**
	 * Constructor.
	 *
	 * @param B2BSK_Dynamic_Pricing|null $dynamic_pricing Engine instance.
	 */
	public function __construct( $dynamic_pricing = null ) {
		$this->dynamic_pricing = $dynamic_pricing;
	}

	/**
	 * Resolve effective price for a product.
	 *
	 * @param \WC_Product $product  Product.
	 * @param float       $base     Incoming price from WC (may already be raw).
	 * @param int         $user_id  User ID (0 = current).
	 * @param int         $quantity Quantity context.
	 * @return float|false Resolved price, or false when no B2B adjustment applies.
	 */
	public function resolve( $product, $base, $user_id = 0, $quantity = 1 ) {
		if ( ! $product instanceof \WC_Product ) {
			return false;
		}

		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		$product_id = $product->get_id();
		$group_id   = $this->get_group_id( $user_id );
		$cache_key  = $product_id . '|' . (int) $user_id . '|' . (string) $group_id . '|' . (int) $quantity . '|' . (string) $base;

		if ( array_key_exists( $cache_key, self::$request_cache ) ) {
			return self::$request_cache[ $cache_key ];
		}

		$result = false;

		// Prefer dynamic pricing engine (includes native group meta + rules).
		if ( $this->dynamic_pricing ) {
			$engine_price = $this->dynamic_pricing->get_product_price( $product_id, $user_id, $quantity, $group_id ? (int) $group_id : 0 );
			if ( false !== $engine_price && is_numeric( $engine_price ) ) {
				$result = (float) $engine_price;
			}
		} elseif ( $group_id && 'b2c' !== $group_id ) {
			// Fallback: direct group meta when dynamic rules module is inactive.
			$group_price = B2BSK_Helper::get_product_group_price( $product_id, $group_id );
			if ( false !== $group_price && is_numeric( $group_price ) ) {
				$result = (float) $group_price;
			}
		}

		self::$request_cache[ $cache_key ] = $result;
		return $result;
	}

	/**
	 * Get user group with request cache.
	 *
	 * @param int $user_id User ID.
	 * @return int|string|false
	 */
	private function get_group_id( $user_id ) {
		$user_id = (int) $user_id;
		if ( isset( self::$group_cache[ $user_id ] ) ) {
			return self::$group_cache[ $user_id ];
		}
		$group = B2BSK_Helper::get_user_group( $user_id );
		self::$group_cache[ $user_id ] = $group;
		return $group;
	}

	/**
	 * Clear request caches (tests / after cart context changes).
	 */
	public static function clear_request_cache() {
		self::$request_cache = array();
		self::$group_cache   = array();
	}
}

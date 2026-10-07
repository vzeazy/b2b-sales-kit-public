<?php
/**
 * Page cache compatibility for user-specific B2B pricing/visibility.
 *
 * Logged-in B2B customers (and group impersonation) must never receive a
 * shared full-page cache that was rendered for another user/group.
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
 * Page cache guard.
 */
class B2BSK_Page_Cache {

	/**
	 * Boot hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_disable_page_cache' ), 0 );
		add_action( 'send_headers', array( __CLASS__, 'maybe_send_nocache_headers' ), 0 );
	}

	/**
	 * Whether the current request needs uncached, user-specific HTML.
	 *
	 * @return bool
	 */
	public static function needs_private_response() {
		if ( is_admin() ) {
			return false;
		}

		// Group "shop as" simulation always user-specific.
		if ( ! empty( $_COOKIE['b2bsk_impersonation_token'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return true;
		}

		// Enrollment pages contain a short-lived bearer session and must never
		// be served from a shared full-page cache.
		if ( ! empty( $_COOKIE['b2bsk_enrollment_session'] ) || isset( $_GET['invite'] ) || isset( $_GET['code'] ) ) {
			return true;
		}

		if ( ! is_user_logged_in() ) {
			return false;
		}

		$user_id = get_current_user_id();

		// B2B users, subaccounts, or anyone with a non-default group context.
		if ( B2BSK_Helper::is_b2b_user( $user_id ) ) {
			return true;
		}

		$group = B2BSK_Helper::get_user_group( $user_id );
		if ( $group && 'b2c' !== $group ) {
			return true;
		}

		/**
		 * Filter whether B2B Sales Kit should force a private/no-cache response.
		 *
		 * @param bool $needs   Whether private response is required.
		 * @param int  $user_id Current user ID.
		 */
		return (bool) apply_filters( 'b2bsk_needs_private_page_cache', false, $user_id );
	}

	/**
	 * Define DONOTCACHEPAGE and similar constants for popular cache plugins.
	 */
	public static function maybe_disable_page_cache() {
		if ( ! self::needs_private_response() ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! defined( 'DONOTCACHEOBJECT' ) ) {
			define( 'DONOTCACHEOBJECT', true );
		}
		if ( ! defined( 'DONOTCACHEDB' ) ) {
			// Do not set DONOTCACHEDB — object/db cache is fine; only full page HTML is unsafe.
		}

		// LiteSpeed / WP Rocket / SG / others.
		if ( ! defined( 'LSCACHE_NO_CACHE' ) ) {
			define( 'LSCACHE_NO_CACHE', true );
		}

		if ( function_exists( 'wp_cache_no_postid' ) && function_exists( 'get_the_ID' ) ) {
			// WP Super Cache helper when available mid-request.
		}
	}

	/**
	 * Send Cache-Control headers for intermediaries.
	 */
	public static function maybe_send_nocache_headers() {
		if ( ! self::needs_private_response() ) {
			return;
		}

		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}

		// Reinforce private vary for logged-in B2B.
		if ( ! headers_sent() ) {
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', false );
			header( 'Pragma: no-cache', false );
			header( 'Vary: Cookie', false );
		}
	}
}

<?php
/** Cache Accelerator generation tokens. */
namespace B2BSalesKit\Modules\CacheAccelerator;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Durable, fail-closed generation token service. */
class B2BSK_Cache_Accelerator_Generation {
	const OPTION_PREFIX = 'b2b_sales_kit_cache_accelerator_generation_';
	const TRANSITION_OPTION = 'b2b_sales_kit_cache_accelerator_transition';
	const FAILURE_OPTION = 'b2b_sales_kit_cache_accelerator_persistence_failure';
	const DOMAINS = array( 'pricing', 'rules', 'visibility', 'user_context' );
	private static $local_failure = false;

	/** @return string|false */
	public static function get( $domain ) {
		if ( ! in_array( $domain, self::DOMAINS, true ) ) { return false; }
		$value = get_option( self::OPTION_PREFIX . $domain, '' );
		return is_string( $value ) && preg_match( '/^[a-f0-9]{32}$/', $value ) ? $value : false;
	}

	/** Read a generation directly from the durable options table, bypassing option/object caches. */
	public static function get_fresh( $domain ) {
		global $wpdb;
		if ( ! in_array( $domain, self::DOMAINS, true ) || ! isset( $wpdb ) ) { return false; }
		try {
			$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::OPTION_PREFIX . $domain ) );
			$value = maybe_unserialize( $raw );
			return is_string( $value ) && preg_match( '/^[a-f0-9]{32}$/', $value ) ? $value : false;
		} catch ( \Throwable $error ) {
			return false;
		}
	}

	/** Ensure all tokens and a ready marker exist. */
	public static function initialize() {
		self::$local_failure = false;
		$had_existing_token = false;
		foreach ( self::DOMAINS as $domain ) {
			if ( self::get( $domain ) ) { $had_existing_token = true; continue; }
			$option = self::OPTION_PREFIX . $domain; $token = self::new_token(); $written = false;
			if ( false === get_option( $option, false ) ) {
				$written = add_option( $option, $token, '', 'no' );
				if ( ! $written && self::get( $domain ) ) { $token = self::get( $domain ); $written = true; }
			}
			if ( ! $written && $token !== self::get( $domain ) ) { $written = update_option( $option, $token, false ); }
			if ( ! $written || $token !== self::get( $domain ) ) { self::$local_failure = true; return false; }
		}
		// A persisted failure sentinel always wins over a stale ready marker.
		if ( false !== get_option( self::FAILURE_OPTION, false ) ) { return false; }
		$marker = get_option( self::TRANSITION_OPTION, false );
		if ( is_array( $marker ) && 'pending' === ( isset( $marker['state'] ) ? $marker['state'] : '' ) ) { return false; }
		if ( false === $marker || empty( $marker ) ) {
			// Existing generations without a marker indicate a failed transition,
			// not a fresh install. Never recreate a ready marker in that state.
			if ( $had_existing_token ) { self::$local_failure = true; return false; }
			$marker = false;
		}
		if ( false === $marker || 'ready' !== ( isset( $marker['state'] ) ? $marker['state'] : '' ) ) {
			$ready = array( 'schema' => 1, 'state' => 'ready', 'domains' => self::DOMAINS, 'replacement_tokens' => array_combine( self::DOMAINS, array_map( array( __CLASS__, 'get' ), self::DOMAINS ) ), 'bump_confirmed' => true, 'updated_at' => time() );
			if ( ! self::persist_transition( $ready ) ) { return false; }
		}
		return self::reads_allowed();
	}

	/** Bump domains and fail closed until the complete transition is durable. */
	public static function bump( $domains, $reason = 'invalidation' ) {
		$domains = array_values( array_intersect( (array) $domains, self::DOMAINS ) );
		if ( empty( $domains ) ) { return true; }
		self::$local_failure = false;
		if ( ! self::initialize() ) { return false; }
		$prior = array(); $replacement = array();
		foreach ( $domains as $domain ) { $prior[ $domain ] = self::get( $domain ); if ( ! $prior[ $domain ] ) { self::$local_failure = true; return false; } $replacement[ $domain ] = self::new_token(); }
		$all_tokens = array();
		foreach ( self::DOMAINS as $domain ) { $all_tokens[ $domain ] = self::get( $domain ); }
		$marker = array( 'schema' => 1, 'state' => 'pending', 'domains' => $domains, 'reason_enum' => sanitize_key( $reason ), 'prior_tokens' => $prior, 'replacement_tokens' => array_merge( $all_tokens, $replacement ), 'bump_confirmed' => false, 'updated_at' => time() );
		// Persist the independent failure sentinel before touching the ready
		// marker. If marker deletion fails, the sentinel still blocks reads in
		// later requests. If sentinel persistence fails, remove and verify the
		// old marker before returning; never claim durable failure if neither
		// option API path succeeded.
		if ( ! self::persist_failure_sentinel( $reason ) ) {
			if ( delete_option( self::TRANSITION_OPTION ) && false === get_option( self::TRANSITION_OPTION, false ) ) { self::$local_failure = true; return false; }
			self::$local_failure = true;
			return false;
		}
		if ( ! delete_option( self::TRANSITION_OPTION ) || false !== get_option( self::TRANSITION_OPTION, false ) ) { self::$local_failure = true; return false; }
		if ( ! self::persist_transition( $marker ) ) { self::$local_failure = true; return false; }
		foreach ( $replacement as $domain => $token ) { $written = update_option( self::OPTION_PREFIX . $domain, $token, false ); if ( ! $written || $token !== self::get( $domain ) ) { self::$local_failure = true; return false; } }
		$marker['state'] = 'ready'; $marker['bump_confirmed'] = true;
		if ( ! self::persist_transition( $marker ) ) { self::$local_failure = true; return false; }
		if ( ! delete_option( self::FAILURE_OPTION ) || false !== get_option( self::FAILURE_OPTION, false ) ) { self::$local_failure = true; return false; }
		return self::reads_allowed();
	}

	/** True only when the current persisted marker and every token agree. */
	public static function reads_allowed() {
		if ( self::$local_failure || false !== get_option( self::FAILURE_OPTION, false ) ) { return false; }
		$marker = get_option( self::TRANSITION_OPTION, false );
		if ( ! is_array( $marker ) || 'ready' !== ( isset( $marker['state'] ) ? $marker['state'] : '' ) || empty( $marker['bump_confirmed'] ) ) { return false; }
		foreach ( self::DOMAINS as $domain ) { if ( ! self::get( $domain ) || empty( $marker['replacement_tokens'][ $domain ] ) || self::get( $domain ) !== $marker['replacement_tokens'][ $domain ] ) { return false; } }
		return true;
	}

	/** @return bool */
	private static function persist_failure_sentinel( $reason ) {
		$value = array( 'schema' => 1, 'state' => 'pending', 'reason_enum' => sanitize_key( $reason ), 'updated_at' => time() );
		$written = add_option( self::FAILURE_OPTION, $value, '', 'no' );
		if ( ! $written ) { $written = update_option( self::FAILURE_OPTION, $value, false ); }
		$readback = get_option( self::FAILURE_OPTION, null );
		return $written && is_array( $readback ) && $readback === $value;
	}

	/** @return bool */
	private static function persist_transition( $marker ) {
		$written = add_option( self::TRANSITION_OPTION, $marker, '', 'no' );
		if ( ! $written ) { $written = update_option( self::TRANSITION_OPTION, $marker, false ); }
		$readback = get_option( self::TRANSITION_OPTION, null );
		if ( ! $written || ! is_array( $readback ) || $readback !== $marker ) { self::$local_failure = true; return false; }
		return true;
	}

	/** @return string */
	private static function new_token() { return md5( wp_generate_uuid4() . microtime( true ) . wp_rand() ); }
}

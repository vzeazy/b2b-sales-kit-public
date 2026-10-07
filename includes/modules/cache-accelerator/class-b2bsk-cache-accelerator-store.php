<?php
/** Cache Accelerator object-cache store. */
namespace B2BSalesKit\Modules\CacheAccelerator;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Request-local L0 and WordPress Object Cache L1 store. */
class B2BSK_Cache_Accelerator_Store {
	const GROUP = 'b2bsk_cache_accelerator';
	const MAX_PAYLOAD_BYTES = 1024 * 1024;
	private $l0 = array();
	/** Get a generation-qualified value. */
	public function get( $domain, $key ) {
		try {
			if ( ! B2BSK_Cache_Accelerator_Generation::reads_allowed() ) { return false; }
			$generation = B2BSK_Cache_Accelerator_Generation::get( $domain );
			if ( ! $generation ) { return false; }
			$full = $domain . ':' . $generation . ':' . hash( 'sha256', (string) $key );
			if ( array_key_exists( $full, $this->l0 ) ) { return $this->l0[ $full ]; }
			$value = wp_cache_get( $full, self::GROUP );
			if ( false !== $value ) { $this->l0[ $full ] = $value; }
			return $value;
		} catch ( \Throwable $error ) {
			return false;
		}
	}
	/**
	 * Publish a value only when the generation observed before the build is current.
	 *
	 * @param string      $domain Domain.
	 * @param string      $key Cache identity.
	 * @param mixed       $value Value.
	 * @param int         $ttl TTL.
	 * @param string|null $expected_generation Generation captured before building.
	 * @return string|false Full key or false.
	 */
	public function set( $domain, $key, $value, $ttl = HOUR_IN_SECONDS, $expected_generation = null ) {
		try {
			$payload = serialize( $value );
			if ( strlen( $payload ) > self::MAX_PAYLOAD_BYTES ) { return false; }
			$current = B2BSK_Cache_Accelerator_Generation::get_fresh( $domain );
			if ( ! $current || ! B2BSK_Cache_Accelerator_Generation::reads_allowed() ) { return false; }
			if ( null !== $expected_generation && $current !== $expected_generation ) { return false; }
			$full = $domain . ':' . $current . ':' . hash( 'sha256', (string) $key );
			if ( ! wp_cache_set( $full, $value, self::GROUP, absint( $ttl ) ) ) { return false; }
			// Re-read durable storage so a concurrent process cannot publish into a
			// generation invalidated after this request's option cache was populated.
			if ( $current !== B2BSK_Cache_Accelerator_Generation::get_fresh( $domain ) ) { return false; }
			$this->l0[ $full ] = $value;
			return $full;
		} catch ( \Throwable $error ) {
			return false;
		}
	}
	/** Clear only local state; generations make persistent entries unreachable. */
	public function clear_request() { $this->l0 = array(); }
}

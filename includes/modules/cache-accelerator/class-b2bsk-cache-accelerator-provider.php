<?php
/** Native group-meta pricing provider. */
namespace B2BSalesKit\Modules\CacheAccelerator;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Caches only raw native group meta, never contextual/final prices. */
class B2BSK_Cache_Accelerator_Provider implements B2BSK_Cache_Accelerator_Price_Provider {
	private $store;
	private $build_generations = array();
	public function __construct( B2BSK_Cache_Accelerator_Store $store ) { $this->store = $store; }
	public function resolve_native_meta( $context, $config ) {
		$settings = get_option( B2BSK_Cache_Accelerator_Module::SETTINGS_OPTION, array() );
		if ( ( defined( 'B2BSK_CACHE_ACCELERATOR_KILL_SWITCH' ) && B2BSK_CACHE_ACCELERATOR_KILL_SWITCH ) || ! is_array( $settings ) || 'active' !== ( isset( $settings['mode'] ) ? $settings['mode'] : 'off' ) ) { return null; }
		if ( ! is_array( $context ) || ! is_array( $config ) || empty( $context['product_id'] ) || empty( $context['group_id'] ) || 'native' !== ( isset( $config['type'] ) ? $config['type'] : '' ) ) { return null; }
		if ( ! empty( $context['user_id'] ) && ! B2BSK_Cache_Accelerator_Module::is_safe_user( absint( $context['user_id'] ) ) ) { return null; }
		$key = array( 'product_id' => absint( $context['product_id'] ), 'group_id' => absint( $context['group_id'] ), 'allow_parent' => ! empty( $config['allow_parent'] ) );
		$key_hash = wp_json_encode( $key );
		$value = $this->store->get( 'pricing', $key_hash );
		if ( false === $value ) { $this->build_generations[ md5( $key_hash ) ] = B2BSK_Cache_Accelerator_Generation::get( 'pricing' ); }
		return ( false !== $value && is_array( $value ) ) ? $value : null;
	}
	public function remember_native_meta( $context, $config, $result ) {
		if ( ! is_array( $result ) || ! array_key_exists( 'found', $result ) || ! is_array( $context ) || ! is_array( $config ) || 'native' !== ( isset( $config['type'] ) ? $config['type'] : '' ) || empty( $context['product_id'] ) || empty( $context['group_id'] ) ) { return false; }
		$key = array( 'product_id' => absint( $context['product_id'] ), 'group_id' => absint( $context['group_id'] ), 'allow_parent' => ! empty( $config['allow_parent'] ) );
		$key_hash = wp_json_encode( $key );
		$expected = isset( $this->build_generations[ md5( $key_hash ) ] ) ? $this->build_generations[ md5( $key_hash ) ] : B2BSK_Cache_Accelerator_Generation::get( 'pricing' );
		unset( $this->build_generations[ md5( $key_hash ) ] );
		return false !== $this->store->set( 'pricing', $key_hash, $result, HOUR_IN_SECONDS, $expected );
	}
}

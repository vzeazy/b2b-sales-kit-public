<?php
/** Safe raw pricing provider contract. */
namespace B2BSalesKit\Modules\CacheAccelerator;
if ( ! defined( 'ABSPATH' ) ) { exit; }
interface B2BSK_Cache_Accelerator_Price_Provider {
	/** Return a native raw meta result, or null when canonical resolution must run. */
	public function resolve_native_meta( $context, $config );
	/** Store a canonical raw result when it is safe and complete. */
	public function remember_native_meta( $context, $config, $result );
}

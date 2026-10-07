<?php
/**
 * Cache Accelerator foundation module.
 *
 * @package B2BSalesKit
 */
namespace B2BSalesKit\Modules\CacheAccelerator;

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/interface-b2bsk-cache-provider.php';
require_once __DIR__ . '/class-b2bsk-cache-accelerator-generation.php';
require_once __DIR__ . '/class-b2bsk-cache-accelerator-store.php';
require_once __DIR__ . '/class-b2bsk-cache-accelerator-provider.php';

use B2BSalesKit\Core\B2BSK_Module_Interface;

/** Optional, disabled-by-default safe acceleration foundation. */
class B2BSK_Cache_Accelerator_Module implements B2BSK_Module_Interface {
	const SETTINGS_OPTION = 'b2bsk_cache_accelerator_settings';
	private $store;
	private $provider;
	private $invalidation_running = false;
	private $request_invalidation_reasons = array();
	private static $instance;
	private static $transition_hook_registered = false;

	public function __construct() { self::$instance = $this; $this->store = new B2BSK_Cache_Accelerator_Store(); $this->provider = new B2BSK_Cache_Accelerator_Provider( $this->store ); }
	/** Initialize safe defaults without activating runtime hooks. */
	public static function bootstrap_defaults() {
		if ( ! self::$transition_hook_registered ) { add_action( 'updated_option', array( __CLASS__, 'handle_global_settings_transition' ), 20, 3 ); self::$transition_hook_registered = true; }
		$defaults = array( 'mode' => 'off', 'shadow_enabled' => 'no', 'ttl_seconds' => 3600, 'diagnostics_enabled' => 'no' );
		$current = get_option( self::SETTINGS_OPTION, array() );
		if ( ! is_array( $current ) ) { $current = array(); }
		if ( false === get_option( self::SETTINGS_OPTION, false ) ) { add_option( self::SETTINGS_OPTION, wp_parse_args( $current, $defaults ), '', 'no' ); }
		B2BSK_Cache_Accelerator_Generation::initialize();
	}
	/** Bump even when configuration is changed while the optional module is inactive. */
	public static function handle_global_settings_transition( $option, $old, $new ) {
		if ( self::SETTINGS_OPTION === $option && wp_json_encode( $old ) !== wp_json_encode( $new ) ) { B2BSK_Cache_Accelerator_Generation::bump( B2BSK_Cache_Accelerator_Generation::DOMAINS, 'settings_transition' ); }
	}
	public function init() {
		$this->ensure_defaults();
		B2BSK_Cache_Accelerator_Generation::initialize();
		if ( defined( 'B2BSK_CACHE_ACCELERATOR_KILL_SWITCH' ) && B2BSK_CACHE_ACCELERATOR_KILL_SWITCH ) {
			$marker = get_option( B2BSK_Cache_Accelerator_Generation::TRANSITION_OPTION, array() );
			if ( ! is_array( $marker ) || 'environment_kill_switch' !== ( isset( $marker['reason_enum'] ) ? $marker['reason_enum'] : '' ) ) { B2BSK_Cache_Accelerator_Generation::bump( B2BSK_Cache_Accelerator_Generation::DOMAINS, 'environment_kill_switch' ); }
		}
		$this->install_hooks();
		$this->inject_provider();
	}
	public function get_name() { return __( 'Cache Accelerator', 'b2b-sales-kit' ); }
	public function get_version() { return '1.0.0'; }
	public function get_dependencies() { return array( 'groups', 'dynamic_rules' ); }
	public function activate() { $this->ensure_defaults(); B2BSK_Cache_Accelerator_Generation::initialize(); }
	public function deactivate() { B2BSK_Cache_Accelerator_Generation::bump( B2BSK_Cache_Accelerator_Generation::DOMAINS, 'module_deactivation' ); }
	public function get_store() { return $this->store; }
	public function get_generation( $domain ) { return B2BSK_Cache_Accelerator_Generation::get( $domain ); }
	/** Non-sensitive diagnostics for trusted admin tooling. */
	public function get_diagnostics() {
		$settings = get_option( self::SETTINGS_OPTION, array( 'mode' => 'off' ) );
		$presence = array();
		foreach ( B2BSK_Cache_Accelerator_Generation::DOMAINS as $domain ) { $presence[ $domain ] = (bool) B2BSK_Cache_Accelerator_Generation::get( $domain ); }
		return array( 'mode' => isset( $settings['mode'] ) ? sanitize_key( $settings['mode'] ) : 'off', 'reads_allowed' => B2BSK_Cache_Accelerator_Generation::reads_allowed(), 'generation_present' => $presence, 'cache_group' => B2BSK_Cache_Accelerator_Store::GROUP );
	}
	public static function is_safe_user( $user_id ) { return ! $user_id || ( function_exists( 'b2bsk' ) && \B2BSalesKit\Core\B2BSK_Helper::is_approved( $user_id ) ); }
	public static function visibility_token() { if ( ! B2BSK_Cache_Accelerator_Generation::reads_allowed() ) { return false; } $value = B2BSK_Cache_Accelerator_Generation::get( 'visibility' ); return $value ? $value : false; }

	private function ensure_defaults() {
		self::bootstrap_defaults();
		$defaults = array( 'mode' => 'off', 'shadow_enabled' => 'no', 'ttl_seconds' => 3600, 'diagnostics_enabled' => 'no' );
		$current = get_option( self::SETTINGS_OPTION, array() );
		update_option( self::SETTINGS_OPTION, wp_parse_args( is_array( $current ) ? $current : array(), $defaults ), false );
	}
	private function inject_provider() {
		if ( ! function_exists( 'b2bsk' ) || ! b2bsk()->get_core() ) { return; }
		$manager = b2bsk()->get_core()->get_module_manager();
		$dynamic = $manager ? $manager->get_module( 'dynamic_rules' ) : null;
		if ( $dynamic && method_exists( $dynamic, 'get_dynamic_pricing' ) ) {
			$pricing = $dynamic->get_dynamic_pricing();
			if ( $pricing && method_exists( $pricing, 'set_native_meta_provider' ) ) { $pricing->set_native_meta_provider( $this->provider ); }
		}
	}
	private function install_hooks() {
		add_action( 'save_post', array( $this, 'invalidate_post' ), 20, 3 );
		add_action( 'deleted_post', array( $this, 'invalidate_post_delete' ), 20 );
		add_action( 'added_post_meta', array( $this, 'invalidate_post_meta' ), 20, 4 );
		add_action( 'updated_post_meta', array( $this, 'invalidate_post_meta' ), 20, 4 );
		add_action( 'deleted_post_meta', array( $this, 'invalidate_post_meta' ), 20, 4 );
		add_action( 'set_object_terms', array( $this, 'invalidate_object_terms' ), 20, 6 );
		add_action( 'created_term', array( $this, 'invalidate_term' ), 20, 3 );
		add_action( 'edited_term', array( $this, 'invalidate_term' ), 20, 3 );
		add_action( 'delete_term', array( $this, 'invalidate_term' ), 20, 4 );
		add_action( 'added_user_meta', array( $this, 'invalidate_user_meta' ), 20, 4 );
		add_action( 'updated_user_meta', array( $this, 'invalidate_user_meta' ), 20, 4 );
		add_action( 'deleted_user_meta', array( $this, 'invalidate_user_meta' ), 20, 4 );
		add_action( 'added_option', array( $this, 'invalidate_option_added' ), 20, 2 );
		add_action( 'updated_option', array( $this, 'invalidate_option' ), 20, 3 );
		add_action( 'deleted_option', array( $this, 'invalidate_option_deleted' ), 20, 1 );
		add_action( 'send_headers', array( $this, 'protect_authenticated_response' ), 1 );
		add_action( 'admin_menu', array( $this, 'register_diagnostics_page' ), 30 );
		add_action( 'b2bsk_cache_accelerator_invalidate', array( $this, 'invalidate_all' ) );
	}
	public function invalidate_post( $post_id, $post, $update ) { if ( wp_is_post_revision( $post_id ) ) { return; } $type = get_post_type( $post_id ); if ( in_array( $type, array( 'product', 'product_variation' ), true ) ) { $this->invalidate_domains( array( 'pricing', 'visibility' ), 'post_change_' . $type ); } elseif ( in_array( $type, array( 'b2bsk_price_rule', 'b2bsk_group' ), true ) ) { $this->invalidate_domains( array( 'pricing', 'rules', 'visibility' ), 'post_change_' . $type ); } }
	public function invalidate_post_delete( $post_id ) { $this->invalidate_domains( array( 'pricing', 'rules', 'visibility' ), 'post_delete' ); }
	public function invalidate_post_meta( $meta_id, $post_id, $meta_key, $meta_value ) {
		$pricing_keys = array( '_regular_price', '_sale_price', '_price', '_b2bsk_group_price_regular_', '_b2bsk_group_price_sale_', '_b2bsk_custom_pricing_', '_b2bsk_rule_type', '_b2bsk_rule_value', '_b2bsk_rule_conditions', '_b2bsk_applies_to_who_type', '_b2bsk_applies_to_who_ids' );
		$visibility_keys = array( '_b2bsk_visibility', '_b2bsk_visibility_type', '_b2bsk_visibility_groups', '_b2bsk_restricted_groups', '_b2bsk_hide_price' );
		$domains = array();
		foreach ( $pricing_keys as $key ) { if ( $meta_key === $key || 0 === strpos( $meta_key, $key ) ) { $domains = array( 'pricing', 'rules' ); break; } }
		foreach ( $visibility_keys as $key ) { if ( $meta_key === $key || 0 === strpos( $meta_key, $key ) ) { $domains[] = 'visibility'; break; } }
		if ( ! empty( $domains ) ) { $this->invalidate_domains( array_unique( $domains ), 'post_meta_' . sanitize_key( $meta_key ) ); }
	}
	public function invalidate_object_terms( $object_id, $terms, $tt_ids, $taxonomy ) { if ( in_array( $taxonomy, array( 'product_cat', 'product_tag', 'b2bsk_group' ), true ) ) { $this->invalidate_domains( array( 'visibility', 'pricing', 'rules' ), 'term_relationship_change' ); } }
	public function invalidate_term( $term_id, $tt_id, $taxonomy ) { if ( in_array( $taxonomy, array( 'product_cat', 'product_tag', 'b2bsk_group' ), true ) ) { $this->invalidate_domains( array( 'visibility', 'pricing', 'rules' ), 'term_change' ); } }
	public function invalidate_user_meta( $meta_id, $user_id, $meta_key, $meta_value ) { $keys = array( '_b2bsk_group_id', '_b2bsk_customergroup', '_b2bsk_account_approved', '_b2bsk_parent_account_id', '_b2bsk_account_type', '_b2bsk_is_b2b' ); if ( in_array( $meta_key, $keys, true ) ) { $this->invalidate_domains( array( 'pricing', 'rules', 'visibility', 'user_context' ), 'user_context_' . sanitize_key( $meta_key ) ); } }
	public function invalidate_option_added( $option, $value ) { $this->invalidate_option( $option, null, $value, 'option_added' ); }
	public function invalidate_option_deleted( $option ) { $this->invalidate_option( $option, null, null, 'option_deleted' ); }
	public function invalidate_option( $option, $old = null, $new = null, $event = 'option_change' ) {
		if ( 0 === strpos( $option, B2BSK_Cache_Accelerator_Generation::OPTION_PREFIX ) || B2BSK_Cache_Accelerator_Generation::TRANSITION_OPTION === $option || B2BSK_Cache_Accelerator_Generation::FAILURE_OPTION === $option ) { return; }
		if ( self::SETTINGS_OPTION === $option ) { return; }
		if ( 0 === strpos( $option, 'b2b_sales_kit_' ) || 0 === strpos( $option, 'b2bsk_' ) ) { $this->invalidate_domains( array( 'pricing', 'rules', 'visibility' ), $event ); }
	}
	public function register_diagnostics_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
		add_submenu_page( 'b2b-sales-kit', __( 'Cache Accelerator Diagnostics', 'b2b-sales-kit' ), __( 'Cache Diagnostics', 'b2b-sales-kit' ), 'manage_woocommerce', 'b2bsk-cache-accelerator-diagnostics', array( $this, 'render_diagnostics_page' ) );
	}
	public function render_diagnostics_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'Insufficient permissions.', 'b2b-sales-kit' ) ); }
		if ( isset( $_POST['b2bsk_cache_accelerator_invalidate'], $_POST['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'b2bsk_cache_accelerator_invalidate' ) ) { $this->invalidate_all( 'admin_manual' ); }
		$diagnostics = $this->get_diagnostics();
		?>
		<div class="wrap"><h1><?php esc_html_e( 'Cache Accelerator Diagnostics', 'b2b-sales-kit' ); ?></h1>
		<p><?php esc_html_e( 'Read-only operational status. Authenticated HTML is never cached by this module.', 'b2b-sales-kit' ); ?></p>
		<table class="widefat striped"><tbody>
		<tr><th><?php esc_html_e( 'Mode', 'b2b-sales-kit' ); ?></th><td><?php echo esc_html( $diagnostics['mode'] ); ?></td></tr>
		<tr><th><?php esc_html_e( 'Reads allowed', 'b2b-sales-kit' ); ?></th><td><?php echo $diagnostics['reads_allowed'] ? esc_html__( 'Yes', 'b2b-sales-kit' ) : esc_html__( 'No', 'b2b-sales-kit' ); ?></td></tr>
		</tbody></table>
		<form method="post"><?php wp_nonce_field( 'b2bsk_cache_accelerator_invalidate' ); ?><p><button class="button" name="b2bsk_cache_accelerator_invalidate" value="1"><?php esc_html_e( 'Invalidate accelerator generations', 'b2b-sales-kit' ); ?></button></p></form></div>
		<?php
	}
	public function protect_authenticated_response() {
		if ( ! is_user_logged_in() ) { return; }
		$is_sensitive = ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() );
		if ( $is_sensitive || ! headers_sent() ) {
			header( 'Cache-Control: private, no-store, no-cache, max-age=0' );
			header( 'Pragma: no-cache' );
		}
	}
	public function invalidate_all( $reason = 'manual' ) { $this->invalidate_domains( array( 'pricing', 'rules', 'visibility', 'user_context' ), $reason ); }
	private function invalidate_domains( $domains, $reason ) {
		$domains = array_values( array_unique( array_intersect( (array) $domains, B2BSK_Cache_Accelerator_Generation::DOMAINS ) ) );
		if ( empty( $domains ) ) { return; }
		$this->clear_dynamic_pricing_caches();
		$this->delete_legacy_transients();
	$reason = sanitize_key( $reason );
	$pending = array();
	foreach ( $domains as $domain ) { if ( ! isset( $this->request_invalidation_reasons[ $domain ] ) || $this->request_invalidation_reasons[ $domain ] !== $reason ) { $pending[] = $domain; } }
	if ( empty( $pending ) ) { return; }
	foreach ( $pending as $domain ) { $this->request_invalidation_reasons[ $domain ] = $reason; }
		if ( $this->invalidation_running ) { return; }
		$this->invalidation_running = true;
		B2BSK_Cache_Accelerator_Generation::bump( $pending, $reason );
		$this->invalidation_running = false;
	}
	private function clear_dynamic_pricing_caches() {
		if ( ! function_exists( 'b2bsk' ) || ! b2bsk()->get_core() ) { return; }
		$manager = b2bsk()->get_core()->get_module_manager();
		$dynamic = $manager ? $manager->get_module( 'dynamic_rules' ) : null;
		if ( $dynamic && method_exists( $dynamic, 'get_dynamic_pricing' ) ) { $pricing = $dynamic->get_dynamic_pricing(); if ( $pricing && method_exists( $pricing, 'clear_request_caches' ) ) { $pricing->clear_request_caches(); } }
	}
	private function delete_legacy_transients() {
		global $wpdb;
		if ( ! isset( $wpdb ) ) { return; }
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_b2bsk_rules_ug_' ) . '%' ) );
		foreach ( (array) $names as $option_name ) { $name = preg_replace( '/^_transient_/', '', $option_name ); if ( 0 === strpos( $name, 'b2bsk_rules_ug_' ) ) { delete_transient( $name ); wp_cache_delete( $name, 'transient' ); } }
	}
}

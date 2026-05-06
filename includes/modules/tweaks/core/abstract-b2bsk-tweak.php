<?php
/**
 * B2BSK Tweak Abstract Base Class
 *
 * Provides common functionality and default implementations for all tweaks.
 * Extends this class to create new tweaks with standardized behavior.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks/Core
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Core;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstract class B2BSK_Tweak_Abstract
 *
 * Base implementation of the B2BSK_Tweak_Interface with common functionality
 * that most tweaks will need. Provides sensible defaults and utility methods.
 *
 * @since 1.0.0
 */
abstract class B2BSK_Tweak_Abstract implements B2BSK_Tweak_Interface {

	/**
	 * The unique identifier for this tweak.
	 *
	 * @var string
	 */
	protected $id;

	/**
	 * The display name for this tweak.
	 *
	 * @var string
	 */
	protected $name;

	/**
	 * The description for this tweak.
	 *
	 * @var string
	 */
	protected $description;

	/**
	 * The category for this tweak.
	 *
	 * @var string
	 */
	protected $category;

	/**
	 * Constructor.
	 *
	 * Sets up the basic properties for the tweak. Child classes should call
	 * parent::__construct() and then set their specific properties.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		// Child classes should override these properties
		$this->id          = '';
		$this->name        = '';
		$this->description = '';
		$this->category    = 'utility';
	}

	/**
	 * Get unique tweak identifier.
	 *
	 * @since 1.0.0
	 * @return string Unique identifier for this tweak.
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Get display name for admin.
	 *
	 * @since 1.0.0
	 * @return string Display name for admin interface.
	 */
	public function get_name() {
		return $this->name;
	}

	/**
	 * Get description for admin settings.
	 *
	 * @since 1.0.0
	 * @return string Description for admin interface.
	 */
	public function get_description() {
		return $this->description;
	}

	/**
	 * Get category for grouping in admin.
	 *
	 * @since 1.0.0
	 * @return string Category identifier.
	 */
	public function get_category() {
		return $this->category;
	}

	/**
	 * Check if this tweak is currently enabled.
	 *
	 * Checks the global enabled tweaks option to see if this specific
	 * tweak is currently enabled.
	 *
	 * @since 1.0.0
	 * @return bool Whether this tweak is enabled.
	 */
	public function is_enabled() {
		$enabled_tweaks = get_option( 'b2b_sales_kit_tweaks_enabled', array() );
		return isset( $enabled_tweaks[ $this->get_id() ] ) && $enabled_tweaks[ $this->get_id() ] === 'yes';
	}

	/**
	 * Get tweak-specific settings.
	 *
	 * Retrieves the settings for this specific tweak from the global
	 * tweaks settings option.
	 *
	 * @since 1.0.0
	 * @return array Array of settings for this tweak.
	 */
	protected function get_tweak_settings() {
		$all_settings = get_option( 'b2b_sales_kit_tweaks_settings', array() );
		return isset( $all_settings[ $this->get_id() ] ) ? $all_settings[ $this->get_id() ] : array();
	}

	/**
	 * Get a specific setting value.
	 *
	 * Utility method to get a specific setting value with a default fallback.
	 *
	 * @since 1.0.0
	 * @param string $setting_key The setting key to retrieve.
	 * @param mixed  $default     Default value if setting doesn't exist.
	 * @return mixed The setting value or default.
	 */
	protected function get_setting( $setting_key, $default = null ) {
		$settings = $this->get_tweak_settings();
		return isset( $settings[ $setting_key ] ) ? $settings[ $setting_key ] : $default;
	}

	/**
	 * Default availability check.
	 *
	 * Override this method in child classes to add specific dependency checks.
	 * By default, all tweaks are considered available.
	 *
	 * @since 1.0.0
	 * @return bool Whether this tweak is available.
	 */
	public function is_available() {
		return true;
	}

	/**
	 * Default settings definition.
	 *
	 * Override this method in child classes to define tweak-specific settings.
	 * Return an empty array if no settings are needed.
	 *
	 * Settings should follow this format:
	 * array(
	 *     'setting_key' => array(
	 *         'type'        => 'text|number|checkbox|select|textarea',
	 *         'label'       => __('Setting Label', 'b2b-sales-kit'),
	 *         'description' => __('Setting description', 'b2b-sales-kit'),
	 *         'default'     => 'default_value',
	 *         'options'     => array() // For select fields
	 *     )
	 * )
	 *
	 * @since 1.0.0
	 * @return array Array of settings field definitions.
	 */
	public function get_settings() {
		return array();
	}

	/**
	 * Validate setting value.
	 *
	 * Override this method to add custom validation for setting values.
	 * Should return the sanitized value or WP_Error on validation failure.
	 *
	 * @since 1.0.0
	 * @param string $setting_key The setting key being validated.
	 * @param mixed  $value       The value to validate.
	 * @return mixed|WP_Error Sanitized value or WP_Error on failure.
	 */
	public function validate_setting( $setting_key, $value ) {
		$settings = $this->get_settings();
		
		if ( ! isset( $settings[ $setting_key ] ) ) {
			return new \WP_Error( 'invalid_setting', __( 'Invalid setting key.', 'b2b-sales-kit' ) );
		}

		$setting_config = $settings[ $setting_key ];
		$type = isset( $setting_config['type'] ) ? $setting_config['type'] : 'text';

		// Basic validation based on type
		switch ( $type ) {
			case 'checkbox':
				return in_array( $value, array( 'yes', 'no' ), true ) ? $value : 'no';

			case 'number':
				$sanitized = absint( $value );
				$min = isset( $setting_config['min'] ) ? $setting_config['min'] : 0;
				$max = isset( $setting_config['max'] ) ? $setting_config['max'] : PHP_INT_MAX;
				return max( $min, min( $max, $sanitized ) );

			case 'select':
				$options = isset( $setting_config['options'] ) ? $setting_config['options'] : array();
				return in_array( $value, array_keys( $options ), true ) ? $value : '';

			case 'multiselect':
				$options = isset( $setting_config['options'] ) ? $setting_config['options'] : array();
				$values = is_array( $value ) ? $value : array();
				$validated_values = array();
				foreach ( $values as $v ) {
					if ( in_array( $v, array_keys( $options ), true ) ) {
						$validated_values[] = sanitize_text_field( $v );
					}
				}
				return $validated_values;

			case 'textarea':
				return sanitize_textarea_field( $value );

			case 'text':
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Log a message for this tweak.
	 *
	 * Utility method for logging tweak-specific messages during development.
	 * Only logs when WP_DEBUG and WP_DEBUG_LOG are enabled.
	 *
	 * @since 1.0.0
	 * @param string $message The message to log.
	 * @param string $level   Log level (info, warning, error).
	 */
	protected function log( $message, $level = 'info' ) {
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			$formatted_message = sprintf(
				'B2B Sales Kit Tweak [%s] %s: %s',
				$this->get_id(),
				strtoupper( $level ),
				$message
			);
			error_log( $formatted_message );
		}
	}

	/**
	 * Check if a required plugin is active.
	 *
	 * Utility method to check if a specific plugin is active.
	 * Useful for dependency checking in the is_available() method.
	 *
	 * @since 1.0.0
	 * @param string $plugin_file The plugin file to check (e.g., 'woocommerce/woocommerce.php').
	 * @return bool Whether the plugin is active.
	 */
	protected function is_plugin_active( $plugin_file ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			include_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( $plugin_file );
	}

	/**
	 * Check if a WooCommerce feature is available.
	 *
	 * Utility method to check if WooCommerce is active and a specific
	 * version requirement is met.
	 *
	 * @since 1.0.0
	 * @param string $min_version Minimum required WooCommerce version.
	 * @return bool Whether WooCommerce is available with the required version.
	 */
	protected function is_woocommerce_available( $min_version = '3.0.0' ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return false;
		}

		if ( defined( 'WC_VERSION' ) ) {
			return version_compare( WC_VERSION, $min_version, '>=' );
		}

		return true; // Fallback if version can't be determined
	}

	/**
	 * Add a nonce field for AJAX requests.
	 *
	 * Utility method to generate a nonce for tweak-specific AJAX requests.
	 *
	 * @since 1.0.0
	 * @param string $action The action name for the nonce.
	 * @return string The nonce value.
	 */
	protected function create_nonce( $action = '' ) {
		$nonce_action = empty( $action ) ? 'b2bsk_tweak_' . $this->get_id() : $action;
		return wp_create_nonce( $nonce_action );
	}

	/**
	 * Verify a nonce for AJAX requests.
	 *
	 * Utility method to verify a nonce for tweak-specific AJAX requests.
	 *
	 * @since 1.0.0
	 * @param string $nonce  The nonce to verify.
	 * @param string $action The action name for the nonce.
	 * @return bool Whether the nonce is valid.
	 */
	protected function verify_nonce( $nonce, $action = '' ) {
		$nonce_action = empty( $action ) ? 'b2bsk_tweak_' . $this->get_id() : $action;
		return wp_verify_nonce( $nonce, $nonce_action );
	}
}
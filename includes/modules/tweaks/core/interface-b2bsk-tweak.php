<?php
/**
 * B2BSK Tweak Interface
 *
 * Defines the contract that all tweaks must implement to work with the Tweaks Module system.
 * This interface ensures consistent behavior and provides a standardized API for tweak management.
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
 * Interface B2BSK_Tweak_Interface
 *
 * Defines the standard methods that all B2BSK tweaks must implement
 * to ensure consistent behavior across the tweaks system.
 *
 * @since 1.0.0
 */
interface B2BSK_Tweak_Interface {

	/**
	 * Get unique tweak identifier.
	 *
	 * Must return a unique string identifier for this tweak.
	 * Used for settings storage, registry management, and admin interface.
	 *
	 * @since 1.0.0
	 * @return string Unique identifier for this tweak.
	 */
	public function get_id();

	/**
	 * Get display name for admin.
	 *
	 * Returns the human-readable name displayed in the admin interface.
	 * Should be translatable.
	 *
	 * @since 1.0.0
	 * @return string Display name for admin interface.
	 */
	public function get_name();

	/**
	 * Get description for admin settings.
	 *
	 * Returns a brief description of what this tweak does.
	 * Displayed in the admin interface to help users understand the feature.
	 * Should be translatable.
	 *
	 * @since 1.0.0
	 * @return string Description for admin interface.
	 */
	public function get_description();

	/**
	 * Get category for grouping in admin.
	 *
	 * Returns the category this tweak belongs to for admin organization.
	 * Valid categories: 'conversion', 'ordering', 'admin', 'utility'
	 *
	 * @since 1.0.0
	 * @return string Category identifier (conversion|ordering|admin|utility).
	 */
	public function get_category();

	/**
	 * Check if tweak dependencies are met.
	 *
	 * Returns whether this tweak can be enabled based on current system state.
	 * Check for required plugins, modules, or other dependencies here.
	 *
	 * @since 1.0.0
	 * @return bool Whether this tweak is available for use.
	 */
	public function is_available();

	/**
	 * Initialize tweak functionality.
	 *
	 * Called only when the tweak is enabled. Set up hooks, actions, filters,
	 * and any other initialization logic here. This method should not be called
	 * if the tweak is disabled or unavailable.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function init();

	/**
	 * Get optional settings fields.
	 *
	 * Returns an array of settings fields for this tweak.
	 * Each field should follow WordPress Settings API conventions.
	 * Return empty array if no settings are needed.
	 *
	 * @since 1.0.0
	 * @return array Array of settings field definitions.
	 */
	public function get_settings();

	/**
	 * Check if this tweak is currently enabled.
	 *
	 * Returns whether this specific tweak is enabled in the system.
	 * This is a convenience method that checks the global enabled tweaks setting.
	 *
	 * @since 1.0.0
	 * @return bool Whether this tweak is enabled.
	 */
	public function is_enabled();
}
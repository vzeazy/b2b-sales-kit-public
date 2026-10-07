<?php
namespace B2BSalesKit\Core;

/**
 * B2BSK Module Interface
 *
 * This interface defines the contract that all B2BSK modules must implement
 * to work with the modular architecture system.
 *
 * @package    B2BSalesKit
 * @subpackage Core
 * @since      1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Interface B2BSK_Module_Interface
 *
 * Defines the standard methods that all B2BSK modules must implement
 * to ensure consistent behavior across the modular system.
 *
 * @since 1.0.0
 */
interface B2BSK_Module_Interface {

    /**
     * Initialize the module
     *
     * This method is called when the module is loaded and should set up
     * all necessary hooks, actions, and functionality for the module.
     *
     * @since 1.0.0
     * @return void
     */
    public function init();

    /**
     * Get the human-readable name of the module
     *
     * @since 1.0.0
     * @return string The display name of the module
     */
    public function get_name();

    /**
     * Get the version of the module
     *
     * @since 1.0.0
     * @return string The version number (e.g., '1.0.0')
     */
    public function get_version();

    /**
     * Get the dependencies of this module
     *
     * Returns an array of module IDs that this module depends on.
     * These dependencies must be active for this module to function properly.
     *
     * @since 1.0.0
     * @return array Array of module IDs that this module depends on
     */
    public function get_dependencies();

    /**
     * Module activation hook
     *
     * This method is called when the module is activated.
     * Use this for one-time setup tasks like creating database tables,
     * setting default options, etc.
     *
     * @since 1.0.0
     * @return void
     */
    public function activate();

    /**
     * Module deactivation hook
     *
     * This method is called when the module is deactivated.
     * Use this for cleanup tasks like clearing caches, removing
     * temporary data, etc. Do NOT delete user data here.
     *
     * @since 1.0.0
     * @return void
     */
    public function deactivate();
}
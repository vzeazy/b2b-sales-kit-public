<?php
/**
 * B2BSK Tweaks Registry
 *
 * Singleton registry for managing all available tweaks in the system.
 * Provides centralized registration, retrieval, and management of tweaks.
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
 * B2BSK Tweaks Registry Class
 *
 * Manages the registration and retrieval of all tweaks in the system.
 * Uses the singleton pattern to ensure a single source of truth for all tweaks.
 *
 * @since 1.0.0
 */
class B2BSK_Tweaks_Registry {

	/**
	 * The single instance of the class.
	 *
	 * @var B2BSK_Tweaks_Registry|null
	 */
	private static $instance = null;

	/**
	 * Array of registered tweaks.
	 *
	 * @var array
	 */
	private $tweaks = array();

	/**
	 * Array of tweak categories for organization.
	 *
	 * @var array
	 */
	private $categories = array();

	/**
	 * Private constructor to prevent direct instantiation.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		$this->init_categories();
	}

	/**
	 * Get the singleton instance.
	 *
	 * @since 1.0.0
	 * @return B2BSK_Tweaks_Registry The singleton instance.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize default categories.
	 *
	 * Sets up the default categories that tweaks can be organized into.
	 *
	 * @since 1.0.0
	 */
	private function init_categories() {
		$this->categories = array(
			'conversion' => array(
				'label'       => __( 'Customer Conversion', 'b2b-sales-kit' ),
				'description' => __( 'Tools to convert visitors into registered B2B customers.', 'b2b-sales-kit' ),
				'icon'        => 'dashicons-groups',
			),
			'ordering'   => array(
				'label'       => __( 'Order Management', 'b2b-sales-kit' ),
				'description' => __( 'Enhancements to the order creation and management process.', 'b2b-sales-kit' ),
				'icon'        => 'dashicons-cart',
			),
			'admin'      => array(
				'label'       => __( 'Admin Tools', 'b2b-sales-kit' ),
				'description' => __( 'Backend productivity tools for store administrators.', 'b2b-sales-kit' ),
				'icon'        => 'dashicons-admin-tools',
			),
			'utility'    => array(
				'label'       => __( 'Utilities', 'b2b-sales-kit' ),
				'description' => __( 'General utility features and workflow improvements.', 'b2b-sales-kit' ),
				'icon'        => 'dashicons-admin-generic',
			),
		);

		// Allow filtering of categories
		$this->categories = apply_filters( 'b2bsk_tweak_categories', $this->categories );
	}

	/**
	 * Register a tweak.
	 *
	 * Adds a tweak to the registry if it implements the required interface
	 * and has a unique ID.
	 *
	 * @since 1.0.0
	 * @param string                    $id    The unique ID for the tweak.
	 * @param B2BSK_Tweak_Interface $tweak The tweak instance.
	 * @return bool Whether the tweak was registered successfully.
	 */
	public function register( $id, B2BSK_Tweak_Interface $tweak ) {
		// Validate ID
		if ( empty( $id ) || ! is_string( $id ) ) {
			$this->log_error( 'Invalid tweak ID provided for registration.' );
			return false;
		}

		// Check for duplicates
		if ( isset( $this->tweaks[ $id ] ) ) {
			$this->log_error( sprintf( 'Tweak with ID "%s" is already registered.', $id ) );
			return false;
		}

		// Validate that the tweak ID matches the interface method
		if ( $tweak->get_id() !== $id ) {
			$this->log_error( sprintf( 'Tweak ID mismatch: registry ID "%s" does not match tweak->get_id() "%s".', $id, $tweak->get_id() ) );
			return false;
		}

		// Validate category
		$category = $tweak->get_category();
		if ( ! isset( $this->categories[ $category ] ) ) {
			$this->log_error( sprintf( 'Invalid category "%s" for tweak "%s".', $category, $id ) );
			return false;
		}

		// Register the tweak
		$this->tweaks[ $id ] = $tweak;

		// Allow other plugins to hook into tweak registration
		do_action( 'b2bsk_tweak_registered', $id, $tweak );

		$this->log_info( sprintf( 'Tweak "%s" registered successfully.', $id ) );
		return true;
	}

	/**
	 * Unregister a tweak.
	 *
	 * Removes a tweak from the registry.
	 *
	 * @since 1.0.0
	 * @param string $id The ID of the tweak to unregister.
	 * @return bool Whether the tweak was unregistered successfully.
	 */
	public function unregister( $id ) {
		if ( ! isset( $this->tweaks[ $id ] ) ) {
			return false;
		}

		$tweak = $this->tweaks[ $id ];
		unset( $this->tweaks[ $id ] );

		// Allow other plugins to hook into tweak unregistration
		do_action( 'b2bsk_tweak_unregistered', $id, $tweak );

		$this->log_info( sprintf( 'Tweak "%s" unregistered successfully.', $id ) );
		return true;
	}

	/**
	 * Get a specific tweak.
	 *
	 * Retrieves a tweak instance by its ID.
	 *
	 * @since 1.0.0
	 * @param string $id The ID of the tweak to retrieve.
	 * @return B2BSK_Tweak_Interface|null The tweak instance or null if not found.
	 */
	public function get_tweak( $id ) {
		return isset( $this->tweaks[ $id ] ) ? $this->tweaks[ $id ] : null;
	}

	/**
	 * Get all registered tweaks.
	 *
	 * Returns an array of all registered tweaks indexed by their IDs.
	 *
	 * @since 1.0.0
	 * @return array Array of registered tweaks.
	 */
	public function get_all_tweaks() {
		return $this->tweaks;
	}

	/**
	 * Get tweaks by category.
	 *
	 * Returns an array of tweaks that belong to a specific category.
	 *
	 * @since 1.0.0
	 * @param string $category The category to filter by.
	 * @return array Array of tweaks in the specified category.
	 */
	public function get_tweaks_by_category( $category ) {
		$filtered_tweaks = array();

		foreach ( $this->tweaks as $id => $tweak ) {
			if ( $tweak->get_category() === $category ) {
				$filtered_tweaks[ $id ] = $tweak;
			}
		}

		return $filtered_tweaks;
	}

	/**
	 * Get all available categories.
	 *
	 * Returns an array of all available categories with their metadata.
	 *
	 * @since 1.0.0
	 * @return array Array of categories with labels and descriptions.
	 */
	public function get_categories() {
		return $this->categories;
	}

	/**
	 * Get a specific category.
	 *
	 * Returns the metadata for a specific category.
	 *
	 * @since 1.0.0
	 * @param string $category_id The category ID to retrieve.
	 * @return array|null The category metadata or null if not found.
	 */
	public function get_category( $category_id ) {
		return isset( $this->categories[ $category_id ] ) ? $this->categories[ $category_id ] : null;
	}

	/**
	 * Check if a tweak is registered.
	 *
	 * Checks whether a tweak with the given ID is registered.
	 *
	 * @since 1.0.0
	 * @param string $id The tweak ID to check.
	 * @return bool Whether the tweak is registered.
	 */
	public function is_registered( $id ) {
		return isset( $this->tweaks[ $id ] );
	}

	/**
	 * Get enabled tweaks.
	 *
	 * Returns an array of tweaks that are currently enabled.
	 *
	 * @since 1.0.0
	 * @return array Array of enabled tweaks.
	 */
	public function get_enabled_tweaks() {
		$enabled_tweaks = get_option( 'b2b_sales_kit_tweaks_enabled', array() );
		$enabled_instances = array();

		foreach ( $enabled_tweaks as $tweak_id => $status ) {
			if ( 'yes' === $status && isset( $this->tweaks[ $tweak_id ] ) ) {
				$enabled_instances[ $tweak_id ] = $this->tweaks[ $tweak_id ];
			}
		}

		return $enabled_instances;
	}

	/**
	 * Get available tweaks.
	 *
	 * Returns an array of tweaks that are available (dependencies met).
	 *
	 * @since 1.0.0
	 * @return array Array of available tweaks.
	 */
	public function get_available_tweaks() {
		$available_tweaks = array();

		foreach ( $this->tweaks as $id => $tweak ) {
			if ( $tweak->is_available() ) {
				$available_tweaks[ $id ] = $tweak;
			}
		}

		return $available_tweaks;
	}

	/**
	 * Get registry statistics.
	 *
	 * Returns useful statistics about the current state of the registry.
	 *
	 * @since 1.0.0
	 * @return array Array of statistics.
	 */
	public function get_stats() {
		$enabled_tweaks = $this->get_enabled_tweaks();
		$available_tweaks = $this->get_available_tweaks();

		$stats = array(
			'total_registered' => count( $this->tweaks ),
			'total_enabled'    => count( $enabled_tweaks ),
			'total_available'  => count( $available_tweaks ),
			'by_category'      => array(),
		);

		// Count by category
		foreach ( $this->categories as $category_id => $category ) {
			$category_tweaks = $this->get_tweaks_by_category( $category_id );
			$stats['by_category'][ $category_id ] = count( $category_tweaks );
		}

		return $stats;
	}

	/**
	 * Clear the registry.
	 *
	 * Removes all registered tweaks. Useful for testing or reset scenarios.
	 *
	 * @since 1.0.0
	 */
	public function clear() {
		$this->tweaks = array();
		do_action( 'b2bsk_tweaks_registry_cleared' );
	}

	/**
	 * Log an informational message.
	 *
	 * @since 1.0.0
	 * @param string $message The message to log.
	 */
	private function log_info( $message ) {
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit Tweaks Registry INFO: ' . $message );
		}
	}

	/**
	 * Log an error message.
	 *
	 * @since 1.0.0
	 * @param string $message The error message to log.
	 */
	private function log_error( $message ) {
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit Tweaks Registry ERROR: ' . $message );
		}
	}

	/**
	 * Prevent cloning of the singleton.
	 *
	 * @since 1.0.0
	 */
	private function __clone() {}

	/**
	 * Prevent unserialization of the singleton.
	 *
	 * @since 1.0.0
	 */
	public function __wakeup() {
		throw new \Exception( 'Cannot unserialize singleton' );
	}
}
<?php
/**
 * B2B Sales Kit Bridge Interface
 *
 * Standard contract for all integration bridges. This interface defines the
 * required methods that all bridges must implement to work with the 
 * Integrations Hub.
 *
 * @package B2BSalesKit
 * @subpackage Integrations
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * B2B Sales Kit Bridge Interface
 *
 * Defines the contract that all integration bridges must implement
 * to be compatible with the Integrations Hub system.
 */
interface B2BSK_Bridge_Interface {

	/**
	 * Get the unique identifier for this bridge
	 *
	 * @return string Bridge identifier (e.g., 'wcml', 'pdf_invoices')
	 */
	public function get_id();

	/**
	 * Get the human-readable name for this bridge
	 *
	 * @return string Bridge name (e.g., 'WCML Multi-Currency')
	 */
	public function get_name();

	/**
	 * Get the name of the target plugin this bridge integrates with
	 *
	 * @return string Target plugin name (e.g., 'WooCommerce Multilingual & Multicurrency')
	 */
	public function get_target_plugin_name();

	/**
	 * Check if the target plugin is active and available
	 *
	 * This method should perform all necessary checks to determine if the
	 * target plugin is properly installed and active. The bridge will only
	 * be initialized if this method returns true.
	 *
	 * @return bool True if target plugin is active, false otherwise
	 */
	public function is_target_plugin_active();

	/**
	 * Initialize the bridge
	 *
	 * This method is called by the Integrations Hub when the bridge
	 * should be activated. It should set up all necessary hooks,
	 * filters, and initialization logic.
	 */
	public function init();
}
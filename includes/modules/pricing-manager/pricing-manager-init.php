<?php
/**
 * Pricing Manager Module Initialization
 *
 * @package B2BSalesKit
 * @subpackage PricingManager
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load the module class
require_once __DIR__ . '/class-b2bsk-pricing-manager-module.php';

// Initialize the module
new \B2BSalesKit\Modules\PricingManager\B2BSK_Pricing_Manager_Module();
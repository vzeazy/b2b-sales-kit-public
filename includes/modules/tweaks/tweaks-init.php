<?php
/**
 * Tweaks Module Initialization
 *
 * Instantiates the Tweaks Module to register it with the module manager.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Ensure the module interface is loaded first
if ( ! interface_exists( 'B2BSalesKit\Core\B2BSK_Module_Interface' ) ) {
	require_once B2B_SALES_KIT_DIR . 'includes/core/interface-b2bsk-module.php';
}

// Include all required core files for the Tweaks Module
require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/core/interface-b2bsk-tweak.php';
require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/core/abstract-b2bsk-tweak.php';
require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/core/class-b2bsk-tweaks-registry.php';

// Include the admin class
require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/admin/class-b2bsk-tweaks-admin.php';

// Include all tweak implementations
require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/conversion/class-guest-to-account.php';
require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/ordering/class-random-order-salt.php';
require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/admin/class-admin-order-duplication.php';
require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/admin/class-admin-guest-conversion.php';
require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/admin/class-product-list-admin-autocomplete.php';
require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/utility/class-copy-paste-address.php';

// Include the main module class
require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/class-b2bsk-tweaks-module.php';

// Instantiate the Tweaks Module to trigger registration
new \B2BSalesKit\Modules\Tweaks\B2BSK_Tweaks_Module();
<?php
/**
 * Custom Fields Module Initialization
 *
 * This file initializes the Custom Fields module for the B2B Sales Kit plugin.
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Only initialize once
if ( class_exists( 'B2BSalesKit\\Modules\\CustomFields\\B2BSK_Custom_Fields_Module' ) ) {
    return;
}

// Load the Custom Fields module class
require_once __DIR__ . '/class-b2bsk-custom-fields-module.php';

// The module will be instantiated by the module manager - no need to create instance here
<?php
/**
 * Product Quantity Rules Module
 *
 * Handles per-product/per-group quantity constraints (min, max, step).
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/ProductQuantityRules
 */

namespace B2BSalesKit\Modules\ProductQuantityRules;

use B2BSalesKit\Core\B2BSK_Module_Interface;
use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Product Quantity Rules module class.
 * 
 * Self-contained module for managing all quantity constraints and validation.
 * Consolidates quantity logic from dynamic-rules and groups modules.
 */
class B2BSK_Module_Product_Quantity_Rules implements B2BSK_Module_Interface {

    /**
     * Admin integration instance.
     *
     * @var B2BSK_Product_Quantity_Admin
     */
    private $admin;

    /**
     * Cart validation instance.
     *
     * @var B2BSK_Product_Quantity_Cart
     */
    private $cart_validator;

    /**
     * Get the human-readable name of the module.
     */
    public function get_name() {
        return __('Product Quantity Rules', 'b2b-sales-kit');
    }

    /**
     * Get the version of the module.
     */
    public function get_version() {
        return '1.0.0';
    }

    /**
     * Get the dependencies of this module.
     * This module requires the 'groups' module to function, as rules are set per group.
     */
    public function get_dependencies() {
        return ['groups'];
    }

    /**
     * Initialize the module.
     * Sets up admin interfaces, cart validation, and frontend hooks.
     */
    public function init() {
        // Load required classes
        $this->load_dependencies();

        // Initialize admin interface (if in admin)
        if ( is_admin() ) {
            $this->admin = new \B2BSalesKit\Modules\ProductQuantityRules\B2BSK_Product_Quantity_Admin();
            $this->admin->init();
        }

        // Initialize cart validation
        $this->cart_validator = new \B2BSalesKit\Modules\ProductQuantityRules\B2BSK_Product_Quantity_Cart();
        $this->cart_validator->init();

        // Frontend quantity input modifications
        add_filter('woocommerce_quantity_input_args', array($this, 'modify_quantity_input_args'), 10, 2);
        add_filter('woocommerce_add_to_cart_validation', array($this, 'validate_add_to_cart'), 10, 3);
        add_action('woocommerce_check_cart_items', array($this, 'validate_cart_items'));
    }

    /**
     * Load module dependencies.
     */
    private function load_dependencies() {
        require_once __DIR__ . '/admin/class-b2bsk-product-quantity-admin.php';
        require_once __DIR__ . '/class-b2bsk-product-quantity-cart.php';
    }

    /**
     * Module activation hook.
     */
    public function activate() {
        // This module doesn't require any special activation tasks.
    }

    /**
     * Module deactivation hook.
     */
    public function deactivate() {
        // This module doesn't require any special deactivation tasks.
    }

    /**
     * Modify quantity input arguments.
     *
     * @param array       $args    Quantity input arguments.
     * @param \WC_Product $product Product object.
     * @return array Modified arguments.
     */
    public function modify_quantity_input_args( $args, $product ) {
        if ( ! $this->should_modify_price() || ! $this->cart_validator ) {
            return $args;
        }

        $user_id = get_current_user_id();
        $product_id = $product->get_id();
        $group_id = \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user_id );

        if ( ! $group_id ) {
            return $args;
        }

        // Get minimum quantity.
        $min_qty = $this->cart_validator->get_product_minimum_quantity( $product_id, $group_id );
        if ( $min_qty ) {
            $args['min_value'] = max( $args['min_value'], $min_qty );
        }

        // Get maximum quantity.
        $max_qty = $this->cart_validator->get_product_maximum_quantity( $product_id, $group_id );
        if ( $max_qty ) {
            $args['max_value'] = $max_qty;
        }

        // Get required multiple (step).
        $required_multiple = $this->cart_validator->get_product_required_multiple( $product_id, $group_id );
        if ( $required_multiple ) {
            $args['step'] = max( $args['step'], $required_multiple );
        }

        return $args;
    }

    /**
     * Validate add to cart.
     *
     * @param bool $passed      Validation passed.
     * @param int  $product_id  Product ID.
     * @param int  $quantity    Quantity.
     * @return bool Validation result.
     */
    public function validate_add_to_cart( $passed, $product_id, $quantity ) {
        if ( ! $passed || ! $this->cart_validator ) {
            return $passed;
        }

        $validation = $this->cart_validator->check_quantity_limits( $product_id, $quantity );

        if ( ! $validation['valid'] ) {
            wc_add_notice( $validation['message'], 'error' );
            return false;
        }

        return $passed;
    }

    /**
     * Validate cart items.
     */
    public function validate_cart_items() {
        if ( ! $this->cart_validator ) {
            return;
        }

        $cart = WC()->cart;
        if ( ! $cart ) {
            return;
        }

        $errors = $this->cart_validator->validate_cart_quantities( $cart );

        foreach ( $errors as $error ) {
            wc_add_notice( $error, 'error' );
        }
    }

    // Quantity validation methods moved to B2BSK_Product_Quantity_Cart class

    /**
     * Check if we should modify prices.
     *
     * @return bool True if prices should be modified.
     */
    private function should_modify_price() {
        // Don't modify prices in admin.
        if ( is_admin() && ! wp_doing_ajax() ) {
            return false;
        }

        // Don't modify prices during REST API requests.
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return false;
        }

        // Don't modify prices when doing cron.
        if ( wp_doing_cron() ) {
            return false;
        }

        return true;
    }
}
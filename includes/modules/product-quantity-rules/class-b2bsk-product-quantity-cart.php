<?php
/**
 * Product Quantity Cart Validation
 *
 * Handles cart-level quantity validation and enforcement.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/ProductQuantityRules
 */

namespace B2BSalesKit\Modules\ProductQuantityRules;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Product Quantity Cart Validation Class
 */
class B2BSK_Product_Quantity_Cart {

    /**
     * Initialize cart validation hooks.
     */
    public function init() {
        // Cart validation hooks will be handled by main module class
        // This class provides the validation logic
    }

    /**
     * Validate cart quantities against quantity rules.
     *
     * @param \WC_Cart $cart Cart object.
     * @return array Array of validation errors.
     */
    public function validate_cart_quantities( $cart ) {
        $errors = array();
        $user_id = get_current_user_id();
        $group_id = 0;
        
        // Only get group if groups module is active
        if ( $this->is_groups_module_active() ) {
            $group_id = B2BSK_Helper::get_user_group( $user_id );
        }

        if ( ! $group_id ) {
            return $errors;
        }

        foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
            $product_id = $cart_item['product_id'];
            $quantity = $cart_item['quantity'];

            $validation = $this->check_quantity_limits( $product_id, $quantity, $user_id );
            if ( ! $validation['valid'] ) {
                $errors[] = $validation['message'];
            }
        }

        return $errors;
    }

    /**
     * Enforce minimum quantities in cart.
     *
     * @param \WC_Cart $cart Cart object.
     */
    public function enforce_minimum_quantities( $cart ) {
        if ( ! $cart ) {
            return;
        }

        $user_id = get_current_user_id();
        $group_id = 0;
        
        // Only get group if groups module is active
        if ( $this->is_groups_module_active() ) {
            $group_id = B2BSK_Helper::get_user_group( $user_id );
        }

        if ( ! $group_id ) {
            return;
        }

        foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
            $product_id = $cart_item['product_id'];
            $min_qty = $this->get_product_minimum_quantity( $product_id, $group_id );

            if ( $min_qty && $cart_item['quantity'] < $min_qty ) {
                $cart->set_quantity( $cart_item_key, $min_qty );
            }
        }
    }

    /**
     * Check quantity limits for a product.
     *
     * @param int $product_id Product ID.
     * @param int $quantity   Requested quantity.
     * @param int $user_id    User ID.
     * @return array Validation result with 'valid' boolean and 'message' string.
     */
    public function check_quantity_limits( $product_id, $quantity, $user_id = 0 ) {
        if ( ! $user_id ) {
            $user_id = get_current_user_id();
        }

        $group_id = 0;
        
        // Only get group if groups module is active
        if ( $this->is_groups_module_active() ) {
            $group_id = B2BSK_Helper::get_user_group( $user_id );
        }

        if ( ! $group_id ) {
            return array( 'valid' => true, 'message' => '' );
        }

        // Check minimum quantity.
        $min_qty = $this->get_product_minimum_quantity( $product_id, $group_id );
        if ( $min_qty && $quantity < $min_qty ) {
            $product = wc_get_product( $product_id );
            $product_name = $product ? $product->get_name() : __( 'Product', 'b2b-sales-kit' );
            
            return array(
                'valid'   => false,
                'message' => sprintf( __( 'Minimum quantity for %s is %d.', 'b2b-sales-kit' ), $product_name, $min_qty ),
            );
        }

        // Check maximum quantity.
        $max_qty = $this->get_product_maximum_quantity( $product_id, $group_id );
        if ( $max_qty && $quantity > $max_qty ) {
            $product = wc_get_product( $product_id );
            $product_name = $product ? $product->get_name() : __( 'Product', 'b2b-sales-kit' );
            
            return array(
                'valid'   => false,
                'message' => sprintf( __( 'Maximum quantity for %s is %d.', 'b2b-sales-kit' ), $product_name, $max_qty ),
            );
        }

        // Check required multiple.
        $required_multiple = $this->get_product_required_multiple( $product_id, $group_id );
        if ( $required_multiple && ( $quantity % $required_multiple ) !== 0 ) {
            $product = wc_get_product( $product_id );
            $product_name = $product ? $product->get_name() : __( 'Product', 'b2b-sales-kit' );
            
            return array(
                'valid'   => false,
                'message' => sprintf( __( '%s must be ordered in multiples of %d.', 'b2b-sales-kit' ), $product_name, $required_multiple ),
            );
        }

        return array( 'valid' => true, 'message' => '' );
    }

    /**
     * Get product minimum quantity for a group.
     *
     * @param int $product_id Product ID.
     * @param int $group_id   Group ID.
     * @return int|false Minimum quantity or false if not set.
     */
    public function get_product_minimum_quantity( $product_id, $group_id ) {
        // Check both naming conventions for compatibility
        $min_qty = get_post_meta( $product_id, '_b2bsk_min_quantity_' . $group_id, true );
        if ( ! $min_qty ) {
            $min_qty = get_post_meta( $product_id, '_b2bsk_min_qty_' . $group_id, true );
        }
        return $min_qty ? absint( $min_qty ) : false;
    }

    /**
     * Get product maximum quantity for a group.
     *
     * @param int $product_id Product ID.
     * @param int $group_id   Group ID.
     * @return int|false Maximum quantity or false if not set.
     */
    public function get_product_maximum_quantity( $product_id, $group_id ) {
        // Check both naming conventions for compatibility
        $max_qty = get_post_meta( $product_id, '_b2bsk_max_quantity_' . $group_id, true );
        if ( ! $max_qty ) {
            $max_qty = get_post_meta( $product_id, '_b2bsk_max_qty_' . $group_id, true );
        }
        return $max_qty ? absint( $max_qty ) : false;
    }

    /**
     * Get product required multiple for a group.
     *
     * @param int $product_id Product ID.
     * @param int $group_id   Group ID.
     * @return int|false Required multiple or false if not set.
     */
    public function get_product_required_multiple( $product_id, $group_id ) {
        // Check both naming conventions for compatibility
        $multiple = get_post_meta( $product_id, '_b2bsk_required_multiple_' . $group_id, true );
        if ( ! $multiple ) {
            $multiple = get_post_meta( $product_id, '_b2bsk_step_qty_' . $group_id, true );
        }
        return $multiple ? absint( $multiple ) : false;
    }

    /**
     * Check if groups module is active.
     *
     * @return bool True if groups module is active.
     */
    private function is_groups_module_active() {
        return function_exists('b2bsk') && 
               b2bsk()->get_core() && 
               b2bsk()->get_core()->get_module_manager() && 
               b2bsk()->get_core()->get_module_manager()->is_module_active( 'groups' );
    }
}
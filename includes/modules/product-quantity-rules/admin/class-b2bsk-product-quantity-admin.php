<?php
/**
 * Product Quantity Rules Admin Integration
 *
 * Handles admin interfaces for quantity rule management.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/ProductQuantityRules/Admin
 */

namespace B2BSalesKit\Modules\ProductQuantityRules;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Product Quantity Rules Admin Class
 */
class B2BSK_Product_Quantity_Admin {

    /**
     * Initialize admin hooks.
     */
    public function init() {
        // Add quantity rules tab to product edit screen
        add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_quantity_rules_tab' ) );
        add_action( 'woocommerce_product_data_panels', array( $this, 'add_quantity_rules_panel' ) );
        add_action( 'woocommerce_process_product_meta', array( $this, 'save_quantity_rules' ) );
        
        // Enqueue admin assets
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
    }

    /**
     * Add quantity rules tab to WooCommerce product data tabs.
     *
     * @param array $tabs Existing tabs.
     * @return array Modified tabs.
     */
    public function add_quantity_rules_tab( $tabs ) {
        // Only show if groups module is active
        if ( ! $this->is_groups_module_active() ) {
            return $tabs;
        }

        $tabs['b2bsk_quantity_rules'] = array(
            'label'    => __( 'Quantity Rules', 'b2b-sales-kit' ),
            'target'   => 'b2bsk_quantity_rules_data',
            'class'    => array( 'show_if_simple', 'show_if_variable' ),
            'priority' => 25,
        );

        return $tabs;
    }

    /**
     * Add quantity rules panel to WooCommerce product data tabs.
     */
    public function add_quantity_rules_panel() {
        global $post;
        
        if ( ! $post || $post->post_type !== 'product' ) {
            return;
        }

        // Only show if groups module is active
        if ( ! $this->is_groups_module_active() ) {
            return;
        }

        $product_id = $post->ID;
        $groups = $this->get_customer_groups();
        
        if ( empty( $groups ) ) {
            return;
        }

        echo '<div id="b2bsk_quantity_rules_data" class="panel woocommerce_options_panel">';
        echo '<div class="options_group">';
        echo '<h3>' . esc_html__( 'Quantity Rules', 'b2b-sales-kit' ) . '</h3>';
        echo '<p>' . esc_html__( 'Set minimum, maximum, and step quantity rules for each customer group.', 'b2b-sales-kit' ) . '</p>';

        foreach ( $groups as $group ) {
            $group_id = $group->ID;
            $group_name = $group->post_title;
            
            // Load existing values
            $min_qty = get_post_meta( $product_id, '_b2bsk_min_qty_' . $group_id, true );
            $max_qty = get_post_meta( $product_id, '_b2bsk_max_qty_' . $group_id, true );
            $step_qty = get_post_meta( $product_id, '_b2bsk_step_qty_' . $group_id, true );

            echo '<div class="b2bsk-quantity-rules-group">';
            echo '<h4>' . esc_html( $group_name ) . '</h4>';
            echo '<div class="b2bsk-quantity-row">';

            woocommerce_wp_text_input( array(
                'id'          => '_b2bsk_min_qty_' . $group_id,
                'label'       => __( 'Min Qty', 'b2b-sales-kit' ),
                'placeholder' => __( 'e.g., 5', 'b2b-sales-kit' ),
                'value'       => $min_qty,
                'type'        => 'number',
                'desc_tip'    => true,
                'description' => __( 'Minimum purchase quantity for this group', 'b2b-sales-kit' ),
                'custom_attributes' => array(
                    'min' => '1',
                    'step' => '1',
                ),
            ) );

            woocommerce_wp_text_input( array(
                'id'          => '_b2bsk_max_qty_' . $group_id,
                'label'       => __( 'Max Qty', 'b2b-sales-kit' ),
                'placeholder' => __( 'e.g., 100', 'b2b-sales-kit' ),
                'value'       => $max_qty,
                'type'        => 'number',
                'desc_tip'    => true,
                'description' => __( 'Maximum purchase quantity for this group', 'b2b-sales-kit' ),
                'custom_attributes' => array(
                    'min' => '1',
                    'step' => '1',
                ),
            ) );

            woocommerce_wp_text_input( array(
                'id'          => '_b2bsk_step_qty_' . $group_id,
                'label'       => __( 'Step Qty', 'b2b-sales-kit' ),
                'placeholder' => __( 'e.g., 5', 'b2b-sales-kit' ),
                'value'       => $step_qty,
                'type'        => 'number',
                'desc_tip'    => true,
                'description' => __( 'Quantity must be in multiples of this number', 'b2b-sales-kit' ),
                'custom_attributes' => array(
                    'min' => '1',
                    'step' => '1',
                ),
            ) );

            echo '</div>'; // .b2bsk-quantity-row
            echo '</div>'; // .b2bsk-quantity-rules-group
        }

        echo '</div>'; // .options_group
        echo '</div>'; // #b2bsk_quantity_rules_data
    }

    /**
     * Save quantity rules data.
     *
     * @param int $post_id Product ID.
     */
    public function save_quantity_rules( $post_id ) {
        // Security checks
        if ( ! current_user_can( 'edit_product', $post_id ) ) {
            return;
        }

        // Only process if groups module is active
        if ( ! $this->is_groups_module_active() ) {
            return;
        }

        $groups = $this->get_customer_groups();
        
        foreach ( $groups as $group ) {
            $group_id = $group->ID;
            
            // Save quantity rules
            $qty_fields = array( 'min_qty', 'max_qty', 'step_qty' );
            foreach ( $qty_fields as $field ) {
                $meta_key = '_b2bsk_' . $field . '_' . $group_id;
                if ( isset( $_POST[ $meta_key ] ) ) {
                    $value = sanitize_text_field( $_POST[ $meta_key ] );
                    if ( $value !== '' ) {
                        update_post_meta( $post_id, $meta_key, absint( $value ) );
                    } else {
                        delete_post_meta( $post_id, $meta_key );
                    }
                }
            }
        }
    }

    /**
     * Enqueue admin assets.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_admin_assets( $hook ) {
        // Only load on product edit screens
        if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ) ) ) {
            return;
        }

        global $post;
        if ( ! $post || $post->post_type !== 'product' ) {
            return;
        }

        // Enqueue styles
        wp_enqueue_style(
            'b2bsk-quantity-rules-admin',
            plugin_dir_url( __FILE__ ) . '../assets/quantity-rules-admin.css',
            array(),
            '1.0.0'
        );

        // Enqueue scripts
        wp_enqueue_script(
            'b2bsk-quantity-rules-admin',
            plugin_dir_url( __FILE__ ) . '../assets/quantity-rules-admin.js',
            array( 'jquery' ),
            '1.0.0',
            true
        );
    }

    /**
     * Get customer groups.
     *
     * @return array Array of group post objects.
     */
    private function get_customer_groups() {
        return get_posts( array(
            'post_type'      => 'b2bsk_group',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ) );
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
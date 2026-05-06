<?php
/**
 * Checkout Fields Module
 *
 * Manages custom checkout fields for B2B customers with advanced
 * visibility controls, conditional logic, and HPOS compatibility.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/CheckoutFields
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\CheckoutFields;

use B2BSalesKit\Core\B2BSK_Module_Interface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Main checkout fields module class.
 */
class B2BSK_Checkout_Fields_Module implements B2BSK_Module_Interface {

    /**
     * Admin instance.
     *
     * @var object
     */
    private $admin;

    /**
     * Frontend instance.
     *
     * @var object
     */
    private $frontend;

    /**
     * API instance.
     *
     * @var object
     */
    private $api;

    /**
     * Cache instance.
     *
     * @var object
     */
    private $cache;

    /**
     * Security instance.
     *
     * @var object
     */
    private $security;

    /**
     * HPOS compatibility instance.
     *
     * @var object
     */
    private $hpos;

    /**
     * Module identifier.
     *
     * @var string
     */
    private $module_id = 'checkout_fields';

    /**
     * Initialize the module.
     */
    public function init() {
        $this->declare_hpos_compatibility();
        $this->register_post_type();
        $this->init_components();
        $this->register_hooks();
    }

    /**
     * Get the human-readable name of the module.
     *
     * @return string The display name of the module.
     */
    public function get_name() {
        return __( 'Checkout Fields', 'b2b-sales-kit' );
    }

    /**
     * Get the version of the module.
     *
     * @return string The version number.
     */
    public function get_version() {
        return '1.0.0';
    }

    /**
     * Get the dependencies of this module.
     *
     * @return array Array of module IDs that this module depends on.
     */
    public function get_dependencies() {
        return array( 'groups' );
    }

    /**
     * Module activation hook.
     */
    public function activate() {
        // Flush rewrite rules
        flush_rewrite_rules();

        // Create default options
        add_option( 'b2b_sales_kit_checkout_fields_enabled', 'yes' );
        add_option( 'b2b_sales_kit_checkout_fields_version', '1.0.0' );

        // Create database tables
        if ( class_exists( '\B2BSalesKit\Modules\CheckoutFields\B2BSK_Checkout_Fields_Security' ) ) {
            \B2BSalesKit\Modules\CheckoutFields\B2BSK_Checkout_Fields_Security::create_files_table();
        }

        do_action( 'b2bsk_checkout_fields_activated' );
    }

    /**
     * Module deactivation hook.
     */
    public function deactivate() {
        // Clear all caches
        if ( $this->cache ) {
            $this->cache->invalidate_cache( 'all' );
        }

        do_action( 'b2bsk_checkout_fields_deactivated' );
    }

    /**
     * Check if module is enabled.
     *
     * @return bool True if enabled.
     */
    public function is_enabled() {
        return get_option( 'b2b_sales_kit_checkout_fields_enabled', 'yes' ) === 'yes';
    }

    /**
     * Declare HPOS compatibility.
     */
    private function declare_hpos_compatibility() {
        add_action( 'before_woocommerce_init', function() {
            if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 
                    'custom_order_tables', 
                    B2B_SALES_KIT_PLUGIN_FILE, 
                    true 
                );
            }
        });
    }

    /**
     * Register custom post type for checkout fields.
     */
    private function register_post_type() {
        add_action( 'init', array( $this, 'register_checkout_field_cpt' ) );
    }

    /**
     * Register the checkout field custom post type.
     */
    public function register_checkout_field_cpt() {
        register_post_type( 'b2bsk_checkout_field', array(
            'labels' => array(
                'name'               => __( 'Checkout Fields', 'b2b-sales-kit' ),
                'singular_name'      => __( 'Checkout Field', 'b2b-sales-kit' ),
                'add_new'           => __( 'Add New Field', 'b2b-sales-kit' ),
                'add_new_item'      => __( 'Add New Checkout Field', 'b2b-sales-kit' ),
                'edit_item'         => __( 'Edit Checkout Field', 'b2b-sales-kit' ),
                'new_item'          => __( 'New Checkout Field', 'b2b-sales-kit' ),
                'view_item'         => __( 'View Checkout Field', 'b2b-sales-kit' ),
                'search_items'      => __( 'Search Checkout Fields', 'b2b-sales-kit' ),
                'not_found'         => __( 'No checkout fields found', 'b2b-sales-kit' ),
                'not_found_in_trash' => __( 'No checkout fields found in trash', 'b2b-sales-kit' ),
            ),
            'public'              => false,
            'show_ui'             => true,
            'show_in_menu'        => 'b2b-sales-kit',
            'show_in_nav_menus'   => false,
            'exclude_from_search' => true,
            'publicly_queryable'  => false,
            'supports'            => array( 'title' ),
            'capability_type'     => 'product',
            'capabilities'        => array(
                'edit_post'          => 'manage_woocommerce',
                'read_post'          => 'manage_woocommerce',
                'delete_post'        => 'manage_woocommerce',
                'edit_posts'         => 'manage_woocommerce',
                'edit_others_posts'  => 'manage_woocommerce',
                'publish_posts'      => 'manage_woocommerce',
                'read_private_posts' => 'manage_woocommerce',
            ),
            'show_in_rest'        => true,
            'rest_base'           => 'b2bsk-checkout-fields',
            'rewrite'             => false,
        ) );
    }

    /**
     * Initialize module components.
     */
    private function init_components() {
        // Load includes
        require_once __DIR__ . '/includes/class-b2bsk-checkout-fields-cache.php';
        require_once __DIR__ . '/includes/class-b2bsk-checkout-fields-hpos.php';
        require_once __DIR__ . '/includes/class-b2bsk-checkout-fields-security.php';

        // Initialize core components
        $this->cache = new B2BSK_Checkout_Fields_Cache();
        $this->hpos = new B2BSK_Checkout_Fields_HPOS();
        $this->security = new B2BSK_Checkout_Fields_Security();

        // Initialize admin components
        if ( is_admin() ) {
            $this->init_admin_components();
        }

        // Initialize frontend components
        if ( ! is_admin() || wp_doing_ajax() ) {
            $this->init_frontend_components();
        }
    }

    /**
     * Initialize admin components.
     */
    private function init_admin_components() {
        require_once __DIR__ . '/admin/class-b2bsk-checkout-fields-admin.php';
        require_once __DIR__ . '/admin/class-b2bsk-checkout-fields-metabox.php';

        $this->admin = new Admin\B2BSK_Checkout_Fields_Admin();
        $this->admin->init();
    }

    /**
     * Initialize frontend components.
     */
    private function init_frontend_components() {
        require_once __DIR__ . '/frontend/class-b2bsk-checkout-fields-frontend.php';
        require_once __DIR__ . '/frontend/class-b2bsk-checkout-fields-renderer.php';
        require_once __DIR__ . '/frontend/class-b2bsk-checkout-fields-validator.php';

        $this->frontend = new Frontend\B2BSK_Checkout_Fields_Frontend();
        $this->frontend->init();
    }

    /**
     * Register WordPress hooks.
     */
    private function register_hooks() {
        // Module activation/deactivation
        add_action( 'b2bsk_module_activated_checkout_fields', array( $this, 'activate' ) );
        add_action( 'b2bsk_module_deactivated_checkout_fields', array( $this, 'deactivate' ) );

        // WooCommerce hooks
        add_action( 'woocommerce_init', array( $this, 'on_woocommerce_init' ) );

        // Order hooks for HPOS compatibility
        add_action( 'woocommerce_checkout_order_processed', array( $this, 'save_checkout_fields_to_order' ), 10, 3 );
        add_action( 'woocommerce_thankyou', array( $this, 'clear_checkout_session_data' ) );

        // Admin hooks
        add_action( 'add_meta_boxes', array( $this->hpos, 'add_admin_order_metabox' ) );

        // Cache invalidation
        add_action( 'save_post', array( $this, 'invalidate_field_cache' ) );
        add_action( 'deleted_post', array( $this, 'invalidate_field_cache' ) );
    }

    /**
     * Handle WooCommerce initialization.
     */
    public function on_woocommerce_init() {
        // Additional WooCommerce-specific initialization
        if ( $this->is_enabled() ) {
            do_action( 'b2bsk_checkout_fields_woocommerce_init' );
        }
    }

    /**
     * Save checkout fields to order on checkout completion.
     *
     * @param int   $order_id Order ID.
     * @param array $posted_data Posted checkout data.
     * @param object $order WooCommerce order object.
     */
    public function save_checkout_fields_to_order( $order_id, $posted_data, $order ) {
        if ( ! $this->is_enabled() ) {
            return;
        }

        $fields = $this->get_active_checkout_fields();

        foreach ( $fields as $field ) {
            $field_key = 'b2bsk_field_' . $field->ID;
            
            if ( isset( $posted_data[ $field_key ] ) ) {
                $value = $this->sanitize_field_value( $posted_data[ $field_key ], $field );
                
                // Use HPOS-compatible method to save
                $this->hpos->save_field_to_order( $order, '_' . $field_key, $value );

                // Save to user meta if configured
                if ( 'yes' === get_post_meta( $field->ID, '_b2bsk_field_save_to_user', true ) ) {
                    $user_id = $order->get_customer_id();
                    if ( $user_id ) {
                        update_user_meta( $user_id, '_' . $field_key, $value );
                    }
                }
            }
        }

        do_action( 'b2bsk_checkout_fields_saved_to_order', $order_id, $posted_data, $order );
    }

    /**
     * Clear checkout session data after successful order.
     *
     * @param int $order_id Order ID.
     */
    public function clear_checkout_session_data( $order_id ) {
        if ( WC()->session ) {
            WC()->session->set( 'b2bsk_checkout_field_values', null );
        }
    }

    /**
     * Get active checkout fields for current user.
     *
     * @return array Array of field objects.
     */
    public function get_active_checkout_fields() {
        $user_id = get_current_user_id();
        $context = array(
            'checkout' => true,
            'user_id'  => $user_id,
        );

        return $this->cache->get_fields_for_user( $user_id, $context );
    }

    /**
     * Sanitize field value based on field type.
     *
     * @param mixed  $value Field value.
     * @param object $field Field configuration.
     * @return mixed Sanitized value.
     */
    private function sanitize_field_value( $value, $field ) {
        $field_type = get_post_meta( $field->ID, '_b2bsk_field_type', true );

        switch ( $field_type ) {
            case 'email':
                return sanitize_email( $value );
            case 'url':
                return esc_url_raw( $value );
            case 'number':
                return floatval( $value );
            case 'textarea':
                return sanitize_textarea_field( $value );
            case 'file':
                // File handling is done separately by security class
                return $value;
            default:
                return sanitize_text_field( $value );
        }
    }

    /**
     * Invalidate field cache when fields are modified.
     *
     * @param int $post_id Post ID.
     */
    public function invalidate_field_cache( $post_id ) {
        if ( get_post_type( $post_id ) === 'b2bsk_checkout_field' ) {
            $this->cache->invalidate_cache( 'all' );
        }
    }


    /**
     * Get cache instance.
     *
     * @return B2BSK_Checkout_Fields_Cache Cache instance.
     */
    public function get_cache() {
        return $this->cache;
    }

    /**
     * Get HPOS instance.
     *
     * @return B2BSK_Checkout_Fields_HPOS HPOS instance.
     */
    public function get_hpos() {
        return $this->hpos;
    }

    /**
     * Get security instance.
     *
     * @return B2BSK_Checkout_Fields_Security Security instance.
     */
    public function get_security() {
        return $this->security;
    }

    /**
     * Get supported field types.
     *
     * @return array Field types configuration.
     */
    public function get_supported_field_types() {
        return array(
            'text'           => array( 'label' => __( 'Text Field', 'b2b-sales-kit' ), 'icon' => 'dashicons-editor-textcolor' ),
            'textarea'       => array( 'label' => __( 'Textarea', 'b2b-sales-kit' ), 'icon' => 'dashicons-editor-paragraph' ),
            'number'         => array( 'label' => __( 'Number', 'b2b-sales-kit' ), 'icon' => 'dashicons-editor-ol' ),
            'email'          => array( 'label' => __( 'Email', 'b2b-sales-kit' ), 'icon' => 'dashicons-email' ),
            'tel'            => array( 'label' => __( 'Phone', 'b2b-sales-kit' ), 'icon' => 'dashicons-phone' ),
            'url'            => array( 'label' => __( 'URL', 'b2b-sales-kit' ), 'icon' => 'dashicons-admin-links' ),
            'date'           => array( 'label' => __( 'Date', 'b2b-sales-kit' ), 'icon' => 'dashicons-calendar' ),
            'time'           => array( 'label' => __( 'Time', 'b2b-sales-kit' ), 'icon' => 'dashicons-clock' ),
            'datetime-local' => array( 'label' => __( 'Date & Time', 'b2b-sales-kit' ), 'icon' => 'dashicons-calendar-alt' ),
            'select'         => array( 'label' => __( 'Dropdown', 'b2b-sales-kit' ), 'icon' => 'dashicons-arrow-down-alt2' ),
            'radio'          => array( 'label' => __( 'Radio Buttons', 'b2b-sales-kit' ), 'icon' => 'dashicons-marker' ),
            'checkboxes'     => array( 'label' => __( 'Checkboxes', 'b2b-sales-kit' ), 'icon' => 'dashicons-yes' ),
            'file'           => array( 'label' => __( 'File Upload', 'b2b-sales-kit' ), 'icon' => 'dashicons-upload' ),
            'heading'        => array( 'label' => __( 'Heading', 'b2b-sales-kit' ), 'icon' => 'dashicons-heading' ),
            'paragraph'      => array( 'label' => __( 'Paragraph', 'b2b-sales-kit' ), 'icon' => 'dashicons-text' ),
            'hidden'         => array( 'label' => __( 'Hidden Field', 'b2b-sales-kit' ), 'icon' => 'dashicons-hidden' ),
            'country'        => array( 'label' => __( 'Country', 'b2b-sales-kit' ), 'icon' => 'dashicons-location-alt' ),
            'state'          => array( 'label' => __( 'State/Province', 'b2b-sales-kit' ), 'icon' => 'dashicons-location' ),
            'password'       => array( 'label' => __( 'Password', 'b2b-sales-kit' ), 'icon' => 'dashicons-lock' ),
        );
    }
}
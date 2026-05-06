<?php
/**
 * Checkout Fields Frontend Interface
 *
 * Handles the frontend display and processing of checkout fields,
 * including integration with WooCommerce checkout process.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/CheckoutFields/Frontend
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\CheckoutFields\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Checkout fields frontend class.
 */
class B2BSK_Checkout_Fields_Frontend {

    /**
     * Field renderer instance.
     *
     * @var B2BSK_Checkout_Fields_Renderer
     */
    private $renderer;

    /**
     * Field validator instance.
     *
     * @var B2BSK_Checkout_Fields_Validator
     */
    private $validator;

    /**
     * Initialize frontend functionality.
     */
    public function init() {
        $this->load_dependencies();
        $this->register_hooks();
    }

    /**
     * Load frontend dependencies.
     */
    private function load_dependencies() {
        require_once __DIR__ . '/class-b2bsk-checkout-fields-renderer.php';
        require_once __DIR__ . '/class-b2bsk-checkout-fields-validator.php';

        $this->renderer = new B2BSK_Checkout_Fields_Renderer();
        $this->validator = new B2BSK_Checkout_Fields_Validator();
    }

    /**
     * Register frontend hooks.
     */
    private function register_hooks() {
        // Enqueue frontend assets
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );

        // Checkout field hooks
        add_action( 'woocommerce_checkout_billing', array( $this, 'display_billing_fields' ), 20 );
        add_action( 'woocommerce_checkout_shipping', array( $this, 'display_shipping_fields' ), 20 );
        add_action( 'woocommerce_checkout_order_review', array( $this, 'display_order_fields' ), 5 );
        add_action( 'woocommerce_before_checkout_form', array( $this, 'display_custom_section_fields' ), 5 );

        // Checkout validation
        add_action( 'woocommerce_checkout_process', array( $this, 'validate_checkout_fields' ) );
        add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_checkout_field_data' ) );

        // AJAX handlers for dynamic functionality
        add_action( 'wp_ajax_b2bsk_load_checkout_field', array( $this, 'handle_lazy_load_field' ) );
        add_action( 'wp_ajax_nopriv_b2bsk_load_checkout_field', array( $this, 'handle_lazy_load_field' ) );
        add_action( 'wp_ajax_b2bsk_validate_field', array( $this, 'handle_field_validation' ) );
        add_action( 'wp_ajax_nopriv_b2bsk_validate_field', array( $this, 'handle_field_validation' ) );

        // File upload handling
        add_action( 'wp_ajax_b2bsk_upload_checkout_file', array( $this, 'handle_file_upload' ) );
        add_action( 'wp_ajax_nopriv_b2bsk_upload_checkout_file', array( $this, 'handle_file_upload' ) );

        // Block checkout support (if available)
        if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
            add_action( 'woocommerce_blocks_loaded', array( $this, 'register_block_support' ) );
        }

        // Session management for field values
        add_action( 'woocommerce_checkout_update_order_review', array( $this, 'update_session_field_values' ) );
    }

    /**
     * Enqueue frontend scripts and styles.
     */
    public function enqueue_frontend_scripts() {
        if ( ! is_checkout() ) {
            return;
        }

        // Only try to enqueue if file exists
        $css_file = dirname( __DIR__ ) . '/assets/frontend/css/checkout-fields.css';
        if ( file_exists( $css_file ) ) {
            wp_enqueue_style(
                'b2bsk-checkout-fields',
                plugin_dir_url( dirname( __DIR__ ) ) . '/assets/frontend/css/checkout-fields.css',
                array(),
                '1.0.0'
            );
        }

        // Only try to enqueue if files exist
        $js_file = dirname( __DIR__ ) . '/assets/frontend/js/checkout-fields.js';
        if ( file_exists( $js_file ) ) {
            wp_enqueue_script(
                'b2bsk-checkout-fields',
                plugin_dir_url( dirname( __DIR__ ) ) . '/assets/frontend/js/checkout-fields.js',
                array( 'jquery', 'wc-checkout' ),
                '1.0.0',
                true
            );
        }

        $conditional_js = dirname( __DIR__ ) . '/assets/frontend/js/checkout-fields-conditional.js';
        if ( file_exists( $conditional_js ) ) {
            wp_enqueue_script(
                'b2bsk-checkout-fields-conditional',
                plugin_dir_url( dirname( __DIR__ ) ) . '/assets/frontend/js/checkout-fields-conditional.js',
                array( 'b2bsk-checkout-fields' ),
                '1.0.0',
                true
            );
        }

        // Localize script data
        wp_localize_script( 'b2bsk-checkout-fields', 'b2bskCheckout', array(
            'ajax_url'       => admin_url( 'admin-ajax.php' ),
            'nonce'          => wp_create_nonce( 'b2bsk_checkout_fields' ),
            'checkout_url'   => wc_get_checkout_url(),
            'strings'        => array(
                'validation_error'   => __( 'Please correct the errors below.', 'b2b-sales-kit' ),
                'upload_progress'    => __( 'Uploading...', 'b2b-sales-kit' ),
                'upload_success'     => __( 'File uploaded successfully.', 'b2b-sales-kit' ),
                'upload_error'       => __( 'Upload failed. Please try again.', 'b2b-sales-kit' ),
                'file_too_large'     => __( 'File is too large.', 'b2b-sales-kit' ),
                'invalid_file_type'  => __( 'Invalid file type.', 'b2b-sales-kit' ),
            ),
            'max_file_size'  => wp_max_upload_size(),
        ) );
    }

    /**
     * Display billing section fields.
     *
     * @param WC_Checkout $checkout WooCommerce checkout object.
     */
    public function display_billing_fields( $checkout ) {
        $this->display_section_fields( 'billing', $checkout );
    }

    /**
     * Display shipping section fields.
     *
     * @param WC_Checkout $checkout WooCommerce checkout object.
     */
    public function display_shipping_fields( $checkout ) {
        $this->display_section_fields( 'shipping', $checkout );
    }

    /**
     * Display order review section fields.
     */
    public function display_order_fields() {
        $this->display_section_fields( 'order' );
    }

    /**
     * Display custom section fields.
     */
    public function display_custom_section_fields() {
        $this->display_section_fields( 'custom' );
    }

    /**
     * Display fields for a specific section.
     *
     * @param string      $section Section name.
     * @param WC_Checkout $checkout Optional. WooCommerce checkout object.
     */
    private function display_section_fields( $section, $checkout = null ) {
        $fields = $this->get_section_fields( $section );

        if ( empty( $fields ) ) {
            return;
        }

        echo '<div class="b2bsk-checkout-fields b2bsk-section-' . esc_attr( $section ) . '">';

        foreach ( $fields as $field ) {
            $this->render_field( $field, $checkout );
        }

        echo '</div>';
    }

    /**
     * Get fields for a specific section.
     *
     * @param string $section Section name.
     * @return array Array of field objects.
     */
    private function get_section_fields( $section ) {
        $checkout_fields_module = b2bsk()->get_core()->get_module( 'checkout_fields' );
        
        if ( ! $checkout_fields_module ) {
            return array();
        }

        $all_fields = $checkout_fields_module->get_active_checkout_fields();
        $section_fields = array();

        foreach ( $all_fields as $field ) {
            $field_section = get_post_meta( $field->ID, '_b2bsk_field_section', true );
            
            if ( $field_section === $section && $this->is_field_visible( $field ) ) {
                $section_fields[] = $field;
            }
        }

        // Sort by priority
        usort( $section_fields, function( $a, $b ) {
            $priority_a = get_post_meta( $a->ID, '_b2bsk_field_priority', true ) ?: 50;
            $priority_b = get_post_meta( $b->ID, '_b2bsk_field_priority', true ) ?: 50;
            return $priority_a - $priority_b;
        });

        return $section_fields;
    }

    /**
     * Check if field is visible to current user.
     *
     * @param object $field Field object.
     * @return bool True if field is visible.
     */
    private function is_field_visible( $field ) {
        $visibility = get_post_meta( $field->ID, '_b2bsk_field_visibility', true );
        $user_id = get_current_user_id();

        switch ( $visibility ) {
            case 'guest':
                return ! is_user_logged_in();

            case 'logged_in':
                return is_user_logged_in();

            case 'b2b':
                return is_user_logged_in() && \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user_id );

            case 'b2c':
                return ! is_user_logged_in() || ! \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $user_id );

            case 'groups':
                if ( ! is_user_logged_in() ) {
                    return false;
                }
                $visible_groups = get_post_meta( $field->ID, '_b2bsk_field_visible_groups', true );
                $visible_groups = is_array( $visible_groups ) ? $visible_groups : json_decode( $visible_groups, true );
                $user_group = \B2BSalesKit\Core\B2BSK_Helper::get_user_group( $user_id );
                return is_array( $visible_groups ) && in_array( $user_group, $visible_groups );

            case 'roles':
                if ( ! is_user_logged_in() ) {
                    return false;
                }
                $visible_roles = get_post_meta( $field->ID, '_b2bsk_field_visible_roles', true );
                $visible_roles = is_array( $visible_roles ) ? $visible_roles : json_decode( $visible_roles, true );
                $user = wp_get_current_user();
                return is_array( $visible_roles ) && array_intersect( $user->roles, $visible_roles );

            case 'all':
            default:
                return true;
        }
    }

    /**
     * Render individual field.
     *
     * @param object      $field Field object.
     * @param WC_Checkout $checkout Optional. WooCommerce checkout object.
     */
    private function render_field( $field, $checkout = null ) {
        // Check conditional logic
        if ( ! $this->evaluate_conditional_logic( $field ) ) {
            return;
        }

        $field_data = $this->prepare_field_data( $field );
        
        echo $this->renderer->render_field( $field_data, $checkout );
    }

    /**
     * Evaluate conditional logic for field.
     *
     * @param object $field Field object.
     * @return bool True if field should be displayed.
     */
    private function evaluate_conditional_logic( $field ) {
        $conditional_logic = get_post_meta( $field->ID, '_b2bsk_field_conditional_logic', true );
        
        if ( empty( $conditional_logic ) ) {
            return true;
        }

        $conditions = json_decode( $conditional_logic, true );
        
        if ( ! is_array( $conditions ) ) {
            return true;
        }

        // For now, return true - conditional logic will be implemented in Phase 3
        return true;
    }

    /**
     * Prepare field data for rendering.
     *
     * @param object $field Field object.
     * @return array Field data array.
     */
    private function prepare_field_data( $field ) {
        $field_data = array(
            'ID' => $field->ID,
            'title' => $field->post_title,
        );

        // Get all field meta
        $meta_keys = array(
            'type', 'label', 'placeholder', 'description', 'required',
            'choices', 'default_value', 'css_class', 'validation_rules',
            'width', 'has_fee', 'fee_amount'
        );

        foreach ( $meta_keys as $key ) {
            $value = get_post_meta( $field->ID, '_b2bsk_field_' . $key, true );
            
            if ( in_array( $key, array( 'choices', 'validation_rules' ), true ) ) {
                $value = json_decode( $value, true );
            }
            
            $field_data[ $key ] = $value;
        }

        // Get saved value from session or user meta
        $field_data['value'] = $this->get_field_saved_value( $field );

        return $field_data;
    }

    /**
     * Get saved field value.
     *
     * @param object $field Field object.
     * @return mixed Saved field value.
     */
    private function get_field_saved_value( $field ) {
        $field_key = 'b2bsk_field_' . $field->ID;

        // Check session first
        if ( WC()->session ) {
            $session_values = WC()->session->get( 'b2bsk_checkout_field_values', array() );
            if ( isset( $session_values[ $field_key ] ) ) {
                return $session_values[ $field_key ];
            }
        }

        // Check user meta for logged-in users
        if ( is_user_logged_in() ) {
            $save_to_user = get_post_meta( $field->ID, '_b2bsk_field_save_to_user', true );
            if ( 'yes' === $save_to_user ) {
                return get_user_meta( get_current_user_id(), '_' . $field_key, true );
            }
        }

        // Return default value
        return get_post_meta( $field->ID, '_b2bsk_field_default_value', true );
    }

    /**
     * Validate checkout fields.
     */
    public function validate_checkout_fields() {
        $checkout_fields_module = b2bsk()->get_core()->get_module( 'checkout_fields' );
        
        if ( ! $checkout_fields_module ) {
            return;
        }

        $fields = $checkout_fields_module->get_active_checkout_fields();
        $errors = array();

        foreach ( $fields as $field ) {
            if ( ! $this->is_field_visible( $field ) ) {
                continue;
            }

            $field_key = 'b2bsk_field_' . $field->ID;
            $field_value = $_POST[ $field_key ] ?? '';

            $validation_result = $this->validator->validate_field( $field, $field_value );

            if ( is_wp_error( $validation_result ) ) {
                $field_label = get_post_meta( $field->ID, '_b2bsk_field_label', true ) ?: $field->post_title;
                wc_add_notice( sprintf( '%s: %s', $field_label, $validation_result->get_error_message() ), 'error' );
            }
        }
    }

    /**
     * Save checkout field data to order.
     *
     * @param int $order_id Order ID.
     */
    public function save_checkout_field_data( $order_id ) {
        // This is handled by the main module's save_checkout_fields_to_order method
        // but we can add any additional processing here
        
        do_action( 'b2bsk_checkout_fields_saved_frontend', $order_id, $_POST );
    }

    /**
     * Update session field values.
     *
     * @param string $posted_data Posted checkout data.
     */
    public function update_session_field_values( $posted_data ) {
        if ( ! WC()->session ) {
            return;
        }

        parse_str( $posted_data, $posted_array );
        $field_values = array();

        foreach ( $posted_array as $key => $value ) {
            if ( strpos( $key, 'b2bsk_field_' ) === 0 ) {
                $field_values[ $key ] = sanitize_text_field( $value );
            }
        }

        WC()->session->set( 'b2bsk_checkout_field_values', $field_values );
    }

    /**
     * Handle lazy loading of fields via AJAX.
     */
    public function handle_lazy_load_field() {
        check_ajax_referer( 'b2bsk_checkout_fields', 'nonce' );

        $field_id = intval( $_POST['field_id'] ?? 0 );

        if ( $field_id <= 0 ) {
            wp_send_json_error( __( 'Invalid field ID.', 'b2b-sales-kit' ) );
        }

        $field = get_post( $field_id );

        if ( ! $field || $field->post_type !== 'b2bsk_checkout_field' ) {
            wp_send_json_error( __( 'Field not found.', 'b2b-sales-kit' ) );
        }

        if ( ! $this->is_field_visible( $field ) ) {
            wp_send_json_error( __( 'Field not visible.', 'b2b-sales-kit' ) );
        }

        $field_data = $this->prepare_field_data( $field );
        $html = $this->renderer->render_field( $field_data );

        wp_send_json_success( array( 'html' => $html ) );
    }

    /**
     * Handle field validation via AJAX.
     */
    public function handle_field_validation() {
        check_ajax_referer( 'b2bsk_checkout_fields', 'nonce' );

        $field_id = intval( $_POST['field_id'] ?? 0 );
        $field_value = $_POST['field_value'] ?? '';

        if ( $field_id <= 0 ) {
            wp_send_json_error( __( 'Invalid field ID.', 'b2b-sales-kit' ) );
        }

        $field = get_post( $field_id );

        if ( ! $field || $field->post_type !== 'b2bsk_checkout_field' ) {
            wp_send_json_error( __( 'Field not found.', 'b2b-sales-kit' ) );
        }

        $validation_result = $this->validator->validate_field( $field, $field_value );

        if ( is_wp_error( $validation_result ) ) {
            wp_send_json_error( $validation_result->get_error_message() );
        }

        wp_send_json_success( __( 'Field is valid.', 'b2b-sales-kit' ) );
    }

    /**
     * Handle file upload via AJAX.
     */
    public function handle_file_upload() {
        check_ajax_referer( 'b2bsk_checkout_fields', 'nonce' );

        $field_id = intval( $_POST['field_id'] ?? 0 );

        if ( $field_id <= 0 ) {
            wp_send_json_error( __( 'Invalid field ID.', 'b2b-sales-kit' ) );
        }

        if ( empty( $_FILES['file'] ) ) {
            wp_send_json_error( __( 'No file uploaded.', 'b2b-sales-kit' ) );
        }

        $checkout_fields_module = b2bsk()->get_core()->get_module( 'checkout_fields' );
        
        if ( ! $checkout_fields_module ) {
            wp_send_json_error( __( 'Upload service unavailable.', 'b2b-sales-kit' ) );
        }

        $security = $checkout_fields_module->get_security();
        $upload_result = $security->handle_secure_upload( $_FILES['file'], $field_id, 0 );

        if ( is_wp_error( $upload_result ) ) {
            wp_send_json_error( $upload_result->get_error_message() );
        }

        wp_send_json_success( array(
            'filename' => $upload_result['filename'],
            'token' => $upload_result['token'],
            'message' => __( 'File uploaded successfully.', 'b2b-sales-kit' )
        ) );
    }

    /**
     * Register block checkout support.
     */
    public function register_block_support() {
        // Block checkout support will be implemented in Phase 4
        // For now, just register the hook
        add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'register_checkout_block' ) );
    }

    /**
     * Register checkout block (placeholder for Phase 4).
     */
    public function register_checkout_block() {
        // Block registration will be implemented in Phase 4
    }
}
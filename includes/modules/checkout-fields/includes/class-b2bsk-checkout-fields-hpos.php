<?php
/**
 * HPOS Compatibility Layer for Checkout Fields
 *
 * Handles compatibility with WooCommerce High Performance Order Storage (HPOS).
 * Ensures all order-related operations work correctly with both traditional
 * post-based orders and the new custom order tables.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/CheckoutFields/Includes
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\CheckoutFields;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * HPOS compatibility class for checkout fields.
 */
class B2BSK_Checkout_Fields_HPOS {

    /**
     * Check if HPOS is enabled in WooCommerce.
     *
     * @return bool True if HPOS is enabled.
     */
    public function is_hpos_enabled() {
        return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) 
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
    }

    /**
     * Save field value to order using HPOS-compatible method.
     *
     * @param WC_Order|int $order Order object or ID.
     * @param string       $field_key Meta key for the field.
     * @param mixed        $value Field value to save.
     * @return bool True on success, false on failure.
     */
    public function save_field_to_order( $order, $field_key, $value ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            $order = wc_get_order( $order );
        }

        if ( ! $order ) {
            return false;
        }

        // Use WooCommerce's CRUD methods for HPOS compatibility
        $order->update_meta_data( $field_key, $value );
        $order->save();

        return true;
    }

    /**
     * Get field value from order using HPOS-compatible method.
     *
     * @param WC_Order|int $order Order object or ID.
     * @param string       $field_key Meta key for the field.
     * @return mixed Field value or empty string if not found.
     */
    public function get_field_from_order( $order, $field_key ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            $order = wc_get_order( $order );
        }

        if ( ! $order ) {
            return '';
        }

        // Use WooCommerce's CRUD methods for HPOS compatibility
        return $order->get_meta( $field_key );
    }

    /**
     * Get all checkout field values from an order.
     *
     * @param WC_Order|int $order Order object or ID.
     * @return array Array of field key => value pairs.
     */
    public function get_all_fields_from_order( $order ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            $order = wc_get_order( $order );
        }

        if ( ! $order ) {
            return array();
        }

        $all_meta = $order->get_meta_data();
        $checkout_fields = array();

        foreach ( $all_meta as $meta ) {
            $key = $meta->get_data()['key'];
            
            // Only return B2B Sales Kit checkout fields
            if ( strpos( $key, '_b2bsk_field_' ) === 0 ) {
                $checkout_fields[ $key ] = $meta->get_data()['value'];
            }
        }

        return $checkout_fields;
    }

    /**
     * Delete field value from order using HPOS-compatible method.
     *
     * @param WC_Order|int $order Order object or ID.
     * @param string       $field_key Meta key for the field.
     * @return bool True on success, false on failure.
     */
    public function delete_field_from_order( $order, $field_key ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            $order = wc_get_order( $order );
        }

        if ( ! $order ) {
            return false;
        }

        $order->delete_meta_data( $field_key );
        $order->save();

        return true;
    }

    /**
     * Add metabox to order edit screen (HPOS compatible).
     */
    public function add_admin_order_metabox() {
        $screen_id = $this->is_hpos_enabled() 
            ? 'woocommerce_page_wc-orders' 
            : 'shop_order';

        add_meta_box(
            'b2bsk_checkout_fields',
            __( 'Custom Checkout Fields', 'b2b-sales-kit' ),
            array( $this, 'render_order_metabox' ),
            $screen_id,
            'normal',
            'default'
        );
    }

    /**
     * Render the checkout fields metabox on order edit screen.
     *
     * @param WP_Post|WC_Order $post_or_order_object Post or order object.
     */
    public function render_order_metabox( $post_or_order_object ) {
        $order = ( $post_or_order_object instanceof \WC_Order ) 
            ? $post_or_order_object 
            : wc_get_order( $post_or_order_object->ID );

        if ( ! $order ) {
            echo '<p>' . esc_html__( 'Order not found.', 'b2b-sales-kit' ) . '</p>';
            return;
        }

        $checkout_fields = $this->get_all_fields_from_order( $order );

        if ( empty( $checkout_fields ) ) {
            echo '<p>' . esc_html__( 'No custom checkout fields found for this order.', 'b2b-sales-kit' ) . '</p>';
            return;
        }

        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr><th>' . esc_html__( 'Field', 'b2b-sales-kit' ) . '</th><th>' . esc_html__( 'Value', 'b2b-sales-kit' ) . '</th></tr></thead>';
        echo '<tbody>';

        foreach ( $checkout_fields as $field_key => $field_value ) {
            $field_id = str_replace( '_b2bsk_field_', '', $field_key );
            $field_title = get_the_title( $field_id );
            
            if ( ! $field_title ) {
                $field_title = str_replace( '_', ' ', $field_key );
                $field_title = ucwords( $field_title );
            }

            echo '<tr>';
            echo '<td><strong>' . esc_html( $field_title ) . '</strong></td>';
            echo '<td>' . $this->format_field_value_for_display( $field_value, $field_id ) . '</td>';
            echo '</tr>';
        }

        echo '</tbody>';
        echo '</table>';

        // Add nonce for potential editing functionality
        wp_nonce_field( 'b2bsk_checkout_fields_order_meta', 'b2bsk_checkout_fields_nonce' );
    }

    /**
     * Format field value for display in admin.
     *
     * @param mixed $value Field value.
     * @param int   $field_id Field ID for getting field type.
     * @return string Formatted value.
     */
    private function format_field_value_for_display( $value, $field_id ) {
        if ( empty( $value ) ) {
            return '<em>' . esc_html__( 'Empty', 'b2b-sales-kit' ) . '</em>';
        }

        $field_type = get_post_meta( $field_id, '_b2bsk_field_type', true );

        switch ( $field_type ) {
            case 'file':
                // Handle file display
                if ( is_array( $value ) && isset( $value['filename'] ) ) {
                    return '<a href="' . esc_url( admin_url( 'admin-ajax.php?action=b2bsk_download_checkout_file&token=' . urlencode( $value['token'] ) ) ) . '" target="_blank">' 
                        . esc_html( $value['filename'] ) . '</a>';
                }
                return esc_html( $value );

            case 'checkboxes':
                // Handle multiple checkbox values
                if ( is_array( $value ) ) {
                    return esc_html( implode( ', ', $value ) );
                }
                return esc_html( $value );

            case 'textarea':
                return wpautop( esc_html( $value ) );

            case 'email':
                return '<a href="mailto:' . esc_attr( $value ) . '">' . esc_html( $value ) . '</a>';

            case 'url':
                return '<a href="' . esc_url( $value ) . '" target="_blank">' . esc_html( $value ) . '</a>';

            case 'tel':
                return '<a href="tel:' . esc_attr( $value ) . '">' . esc_html( $value ) . '</a>';

            default:
                return esc_html( $value );
        }
    }

    /**
     * Get orders that contain specific field values (HPOS compatible).
     *
     * @param string $field_key Field meta key to search for.
     * @param mixed  $field_value Optional. Field value to match.
     * @param array  $args Additional query arguments.
     * @return array Array of order IDs.
     */
    public function get_orders_with_field( $field_key, $field_value = null, $args = array() ) {
        $defaults = array(
            'limit'        => -1,
            'status'       => 'any',
            'date_created' => '',
        );

        $args = wp_parse_args( $args, $defaults );

        // Build the query arguments
        $query_args = array(
            'limit'        => $args['limit'],
            'status'       => $args['status'],
            'meta_key'     => $field_key,
            'return'       => 'ids',
        );

        if ( ! is_null( $field_value ) ) {
            $query_args['meta_value'] = $field_value;
        }

        if ( ! empty( $args['date_created'] ) ) {
            $query_args['date_created'] = $args['date_created'];
        }

        // Use WooCommerce's order query
        $orders = wc_get_orders( $query_args );

        return $orders;
    }

    /**
     * Bulk update field values across multiple orders (HPOS compatible).
     *
     * @param array  $order_ids Array of order IDs.
     * @param string $field_key Field meta key.
     * @param mixed  $field_value New field value.
     * @return int Number of orders updated.
     */
    public function bulk_update_field( $order_ids, $field_key, $field_value ) {
        if ( empty( $order_ids ) || ! is_array( $order_ids ) ) {
            return 0;
        }

        $updated_count = 0;

        foreach ( $order_ids as $order_id ) {
            $order = wc_get_order( $order_id );
            
            if ( ! $order ) {
                continue;
            }

            if ( $this->save_field_to_order( $order, $field_key, $field_value ) ) {
                $updated_count++;
            }
        }

        return $updated_count;
    }

    /**
     * Export order field data (HPOS compatible).
     *
     * @param array $order_ids Array of order IDs to export.
     * @param array $field_keys Array of field keys to export.
     * @return array Export data.
     */
    public function export_order_field_data( $order_ids, $field_keys = array() ) {
        if ( empty( $order_ids ) ) {
            return array();
        }

        $export_data = array();

        foreach ( $order_ids as $order_id ) {
            $order = wc_get_order( $order_id );
            
            if ( ! $order ) {
                continue;
            }

            $order_data = array(
                'order_id'     => $order_id,
                'order_number' => $order->get_order_number(),
                'order_date'   => $order->get_date_created()->format( 'Y-m-d H:i:s' ),
                'customer_id'  => $order->get_customer_id(),
                'fields'       => array(),
            );

            if ( empty( $field_keys ) ) {
                // Export all checkout fields
                $order_data['fields'] = $this->get_all_fields_from_order( $order );
            } else {
                // Export specific fields only
                foreach ( $field_keys as $field_key ) {
                    $value = $this->get_field_from_order( $order, $field_key );
                    if ( ! empty( $value ) ) {
                        $order_data['fields'][ $field_key ] = $value;
                    }
                }
            }

            if ( ! empty( $order_data['fields'] ) ) {
                $export_data[] = $order_data;
            }
        }

        return $export_data;
    }

    /**
     * Get customer ID from order (HPOS compatible).
     *
     * @param int $order_id Order ID.
     * @return int Customer user ID or 0 if guest.
     */
    private function get_order_customer_id( $order_id ) {
        $order = wc_get_order( $order_id );
        return $order ? $order->get_customer_id() : 0;
    }

    /**
     * Handle AJAX request for downloading checkout field files.
     */
    public function handle_file_download_request() {
        // Verify nonce and permissions
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( __( 'You do not have permission to download this file.', 'b2b-sales-kit' ) );
        }

        $token = sanitize_text_field( $_GET['token'] ?? '' );
        
        if ( empty( $token ) ) {
            wp_die( __( 'Invalid file token.', 'b2b-sales-kit' ) );
        }

        // Get security instance to handle file serving
        $checkout_fields_module = b2bsk()->get_core()->get_module( 'checkout_fields' );
        if ( $checkout_fields_module ) {
            $security = $checkout_fields_module->get_security();
            $security->serve_secure_file( $token, 0 ); // 0 for admin access
        } else {
            wp_die( __( 'File download service unavailable.', 'b2b-sales-kit' ) );
        }
    }
}
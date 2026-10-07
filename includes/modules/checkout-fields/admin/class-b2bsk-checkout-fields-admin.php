<?php
/**
 * Checkout Fields Admin Interface
 *
 * Handles the admin interface for managing checkout fields,
 * including the list table, metaboxes, and admin-side functionality.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/CheckoutFields/Admin
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\CheckoutFields\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Checkout fields admin class.
 */
class B2BSK_Checkout_Fields_Admin {

    /**
     * Metabox instance.
     *
     * @var B2BSK_Checkout_Fields_Metabox
     */
    private $metabox;

    /**
     * Initialize admin functionality.
     */
    public function init() {
        $this->load_dependencies();
        $this->register_hooks();
    }

    /**
     * Load admin dependencies.
     */
    private function load_dependencies() {
        require_once __DIR__ . '/class-b2bsk-checkout-fields-metabox.php';
        $this->metabox = new B2BSK_Checkout_Fields_Metabox();
    }

    /**
     * Register admin hooks.
     */
    private function register_hooks() {
        // Admin menu and screens
        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

        // Post type customizations
        add_filter( 'manage_b2bsk_checkout_field_posts_columns', array( $this, 'customize_columns' ) );
        add_action( 'manage_b2bsk_checkout_field_posts_custom_column', array( $this, 'populate_custom_columns' ), 10, 2 );
        add_filter( 'manage_edit-b2bsk_checkout_field_sortable_columns', array( $this, 'make_columns_sortable' ) );

        // Post list modifications
        add_action( 'pre_get_posts', array( $this, 'modify_admin_query' ) );
        add_filter( 'post_row_actions', array( $this, 'modify_row_actions' ), 10, 2 );

        // Bulk actions
        add_filter( 'bulk_actions-edit-b2bsk_checkout_field', array( $this, 'add_bulk_actions' ) );
        add_filter( 'handle_bulk_actions-edit-b2bsk_checkout_field', array( $this, 'handle_bulk_actions' ), 10, 3 );

        // Admin notices
        add_action( 'admin_notices', array( $this, 'display_admin_notices' ) );

        // AJAX handlers
        add_action( 'wp_ajax_b2bsk_reorder_checkout_fields', array( $this, 'handle_field_reorder' ) );
        add_action( 'wp_ajax_b2bsk_preview_checkout_field', array( $this, 'handle_field_preview' ) );

        // Initialize metabox
        $this->metabox->init();
    }

    /**
     * Add admin menu items.
     */
    public function add_admin_menu() {
        // The CPT will automatically appear under the main B2B Sales Kit menu
        // We can add additional submenu items here if needed
    }

    /**
     * Enqueue admin scripts and styles.
     *
     * @param string $hook_suffix Current admin page hook suffix.
     */
    public function enqueue_admin_scripts( $hook_suffix ) {
        $screen = get_current_screen();
        
        if ( ! $screen || strpos( $screen->id, 'b2bsk_checkout_field' ) === false ) {
            return;
        }

        // Get the checkout-fields module directory and URL
        $module_dir = dirname( __DIR__ ); // Go from admin/ to checkout-fields/
        $module_url = plugins_url( '', $module_dir . '/dummy' ); // This will give us the module URL
        
        // Only enqueue if files exist
        $css_file = $module_dir . '/assets/admin/css/checkout-fields-admin.css';
        if ( file_exists( $css_file ) ) {
            wp_enqueue_style(
                'b2bsk-checkout-fields-admin',
                $module_url . '/assets/admin/css/checkout-fields-admin.css',
                array(),
                '1.0.0'
            );
        }

        $js_file = $module_dir . '/assets/admin/js/checkout-fields-admin.js';
        if ( file_exists( $js_file ) ) {
            wp_enqueue_script(
                'b2bsk-checkout-fields-admin',
                $module_url . '/assets/admin/js/checkout-fields-admin.js',
                array( 'jquery', 'jquery-ui-sortable' ),
                '1.0.0',
                true
            );
        }

        // Localize script data
        wp_localize_script( 'b2bsk-checkout-fields-admin', 'b2bskCheckoutFields', array(
            'ajax_url'    => admin_url( 'admin-ajax.php' ),
            'nonce'       => wp_create_nonce( 'b2bsk_checkout_fields_admin' ),
            'strings'     => array(
                'confirm_delete'     => __( 'Are you sure you want to delete this field?', 'b2b-sales-kit' ),
                'reorder_success'    => __( 'Field order updated successfully.', 'b2b-sales-kit' ),
                'reorder_error'      => __( 'Failed to update field order.', 'b2b-sales-kit' ),
                'preview_loading'    => __( 'Loading preview...', 'b2b-sales-kit' ),
            ),
        ) );

        // Enqueue sortable script on edit.php page if it exists
        if ( $hook_suffix === 'edit.php' ) {
            $sortable_js = $module_dir . '/assets/admin/js/checkout-fields-sortable.js';
            if ( file_exists( $sortable_js ) ) {
                wp_enqueue_script(
                    'b2bsk-checkout-fields-sortable',
                    $module_url . '/assets/admin/js/checkout-fields-sortable.js',
                    array( 'jquery', 'jquery-ui-sortable' ),
                    '1.0.0',
                    true
                );
            }
        }
    }

    /**
     * Customize admin columns for checkout fields.
     *
     * @param array $columns Existing columns.
     * @return array Modified columns.
     */
    public function customize_columns( $columns ) {
        // Remove default columns we don't need
        unset( $columns['date'] );

        // Add custom columns
        $new_columns = array();
        
        // Keep checkbox and title
        if ( isset( $columns['cb'] ) ) {
            $new_columns['cb'] = $columns['cb'];
        }
        if ( isset( $columns['title'] ) ) {
            $new_columns['title'] = $columns['title'];
        }

        // Add custom columns
        $new_columns['field_type'] = __( 'Type', 'b2b-sales-kit' );
        $new_columns['section'] = __( 'Section', 'b2b-sales-kit' );
        $new_columns['visibility'] = __( 'Visibility', 'b2b-sales-kit' );
        $new_columns['required'] = __( 'Required', 'b2b-sales-kit' );
        $new_columns['status'] = __( 'Status', 'b2b-sales-kit' );
        $new_columns['priority'] = __( 'Order', 'b2b-sales-kit' );
        $new_columns['date'] = __( 'Date', 'b2b-sales-kit' );

        return $new_columns;
    }

    /**
     * Populate custom columns with data.
     *
     * @param string $column Column name.
     * @param int    $post_id Post ID.
     */
    public function populate_custom_columns( $column, $post_id ) {
        switch ( $column ) {
            case 'field_type':
                $field_type = get_post_meta( $post_id, '_b2bsk_field_type', true );
                $field_types = $this->get_field_types();
                echo esc_html( $field_types[ $field_type ]['label'] ?? ucfirst( $field_type ) );
                break;

            case 'section':
                $section = get_post_meta( $post_id, '_b2bsk_field_section', true );
                echo esc_html( ucfirst( str_replace( '_', ' ', $section ) ) );
                break;

            case 'visibility':
                $visibility = get_post_meta( $post_id, '_b2bsk_field_visibility', true );
                $this->display_visibility_badge( $visibility, $post_id );
                break;

            case 'required':
                $required = get_post_meta( $post_id, '_b2bsk_field_required', true );
                if ( 'yes' === $required ) {
                    echo '<span class="dashicons dashicons-yes-alt" style="color: #46b450;" title="' . esc_attr__( 'Required', 'b2b-sales-kit' ) . '"></span>';
                } else {
                    echo '<span class="dashicons dashicons-minus" style="color: #ccc;" title="' . esc_attr__( 'Optional', 'b2b-sales-kit' ) . '"></span>';
                }
                break;

            case 'status':
                $enabled = get_post_meta( $post_id, '_b2bsk_field_enabled', true );
                if ( 'yes' === $enabled ) {
                    echo '<span class="dashicons dashicons-yes-alt" style="color: #46b450;" title="' . esc_attr__( 'Enabled', 'b2b-sales-kit' ) . '"></span>';
                } else {
                    echo '<span class="dashicons dashicons-dismiss" style="color: #dc3232;" title="' . esc_attr__( 'Disabled', 'b2b-sales-kit' ) . '"></span>';
                }
                break;

            case 'priority':
                $priority = get_post_meta( $post_id, '_b2bsk_field_priority', true );
                echo '<span class="priority-value">' . esc_html( $priority ?: '50' ) . '</span>';
                break;
        }
    }

    /**
     * Make columns sortable.
     *
     * @param array $columns Sortable columns.
     * @return array Modified sortable columns.
     */
    public function make_columns_sortable( $columns ) {
        $columns['field_type'] = 'field_type';
        $columns['section'] = 'section';
        $columns['priority'] = 'priority';
        $columns['status'] = 'status';

        return $columns;
    }

    /**
     * Modify admin query for custom sorting.
     *
     * @param WP_Query $query WordPress query object.
     */
    public function modify_admin_query( $query ) {
        if ( ! is_admin() || ! $query->is_main_query() ) {
            return;
        }

        if ( $query->get( 'post_type' ) !== 'b2bsk_checkout_field' ) {
            return;
        }

        $orderby = $query->get( 'orderby' );

        switch ( $orderby ) {
            case 'field_type':
                $query->set( 'meta_key', '_b2bsk_field_type' );
                $query->set( 'orderby', 'meta_value' );
                break;

            case 'section':
                $query->set( 'meta_key', '_b2bsk_field_section' );
                $query->set( 'orderby', 'meta_value' );
                break;

            case 'priority':
                $query->set( 'meta_key', '_b2bsk_field_priority' );
                $query->set( 'orderby', 'meta_value_num' );
                break;

            case 'status':
                $query->set( 'meta_key', '_b2bsk_field_enabled' );
                $query->set( 'orderby', 'meta_value' );
                break;
        }
    }

    /**
     * Modify row actions for checkout fields.
     *
     * @param array   $actions Row actions.
     * @param WP_Post $post Post object.
     * @return array Modified row actions.
     */
    public function modify_row_actions( $actions, $post ) {
        if ( $post->post_type !== 'b2bsk_checkout_field' ) {
            return $actions;
        }

        // Add preview action
        $actions['preview'] = sprintf(
            '<a href="#" class="b2bsk-preview-field" data-field-id="%d">%s</a>',
            $post->ID,
            __( 'Preview', 'b2b-sales-kit' )
        );

        // Add duplicate action
        $actions['duplicate'] = sprintf(
            '<a href="%s">%s</a>',
            wp_nonce_url(
                admin_url( 'admin.php?action=b2bsk_duplicate_checkout_field&field_id=' . $post->ID ),
                'duplicate_field_' . $post->ID
            ),
            __( 'Duplicate', 'b2b-sales-kit' )
        );

        return $actions;
    }

    /**
     * Add bulk actions.
     *
     * @param array $bulk_actions Existing bulk actions.
     * @return array Modified bulk actions.
     */
    public function add_bulk_actions( $bulk_actions ) {
        $bulk_actions['enable_fields'] = __( 'Enable', 'b2b-sales-kit' );
        $bulk_actions['disable_fields'] = __( 'Disable', 'b2b-sales-kit' );

        return $bulk_actions;
    }

    /**
     * Handle bulk actions.
     *
     * @param string $redirect_to Redirect URL.
     * @param string $doaction Action being performed.
     * @param array  $post_ids Array of post IDs.
     * @return string Modified redirect URL.
     */
    public function handle_bulk_actions( $redirect_to, $doaction, $post_ids ) {
        if ( ! in_array( $doaction, array( 'enable_fields', 'disable_fields' ), true ) ) {
            return $redirect_to;
        }

        $new_status = ( $doaction === 'enable_fields' ) ? 'yes' : 'no';
        $updated_count = 0;

        foreach ( $post_ids as $post_id ) {
            if ( get_post_type( $post_id ) === 'b2bsk_checkout_field' ) {
                update_post_meta( $post_id, '_b2bsk_field_enabled', $new_status );
                $updated_count++;
            }
        }

        // Clear cache after bulk update
        $checkout_fields_module = b2bsk()->get_core()->get_module( 'checkout_fields' );
        if ( $checkout_fields_module && $checkout_fields_module->get_cache() ) {
            $checkout_fields_module->get_cache()->invalidate_cache( 'all' );
        }

        $redirect_to = add_query_arg( 'bulk_updated', $updated_count, $redirect_to );
        
        return $redirect_to;
    }

    /**
     * Display admin notices.
     */
    public function display_admin_notices() {
        if ( ! empty( $_GET['bulk_updated'] ) ) {
            $count = intval( $_GET['bulk_updated'] );
            printf(
                '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                sprintf(
                    _n(
                        '%d field updated.',
                        '%d fields updated.',
                        $count,
                        'b2b-sales-kit'
                    ),
                    $count
                )
            );
        }
    }

    /**
     * Display visibility badge.
     *
     * @param string $visibility Visibility setting.
     * @param int    $post_id Post ID.
     */
    private function display_visibility_badge( $visibility, $post_id ) {
        switch ( $visibility ) {
            case 'all':
                echo '<span class="b2bsk-badge b2bsk-badge-primary">' . esc_html__( 'All Users', 'b2b-sales-kit' ) . '</span>';
                break;
            case 'guest':
                echo '<span class="b2bsk-badge b2bsk-badge-secondary">' . esc_html__( 'Guests Only', 'b2b-sales-kit' ) . '</span>';
                break;
            case 'logged_in':
                echo '<span class="b2bsk-badge b2bsk-badge-info">' . esc_html__( 'Logged In', 'b2b-sales-kit' ) . '</span>';
                break;
            case 'b2b':
                echo '<span class="b2bsk-badge b2bsk-badge-success">' . esc_html__( 'B2B Users', 'b2b-sales-kit' ) . '</span>';
                break;
            case 'b2c':
                echo '<span class="b2bsk-badge b2bsk-badge-warning">' . esc_html__( 'B2C Users', 'b2b-sales-kit' ) . '</span>';
                break;
            case 'groups':
                $groups = get_post_meta( $post_id, '_b2bsk_field_visible_groups', true );
                $groups = is_array( $groups ) ? $groups : json_decode( $groups, true );
                $count = is_array( $groups ) ? count( $groups ) : 0;
                echo '<span class="b2bsk-badge b2bsk-badge-dark">' . 
                     sprintf( esc_html__( '%d Groups', 'b2b-sales-kit' ), $count ) . '</span>';
                break;
            default:
                echo '<span class="b2bsk-badge b2bsk-badge-light">' . esc_html( ucfirst( $visibility ) ) . '</span>';
        }
    }


    /**
     * Get field types configuration.
     *
     * @return array Field types.
     */
    private function get_field_types() {
        $checkout_fields_module = b2bsk()->get_core()->get_module( 'checkout_fields' );
        return $checkout_fields_module ? $checkout_fields_module->get_supported_field_types() : array();
    }

    /**
     * Handle AJAX field reordering.
     */
    public function handle_field_reorder() {
        check_ajax_referer( 'b2bsk_checkout_fields_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( -1, 403 );
        }

        $field_order = sanitize_text_field( $_POST['field_order'] ?? '' );
        
        if ( empty( $field_order ) ) {
            wp_send_json_error( __( 'Invalid field order data.', 'b2b-sales-kit' ) );
        }

        $field_ids = explode( ',', $field_order );
        $priority = 10;

        foreach ( $field_ids as $field_id ) {
            $field_id = intval( $field_id );
            if ( $field_id > 0 ) {
                update_post_meta( $field_id, '_b2bsk_field_priority', $priority );
                $priority += 10;
            }
        }

        // Clear cache
        $checkout_fields_module = b2bsk()->get_core()->get_module( 'checkout_fields' );
        if ( $checkout_fields_module && $checkout_fields_module->get_cache() ) {
            $checkout_fields_module->get_cache()->invalidate_cache( 'all' );
        }

        wp_send_json_success( __( 'Field order updated successfully.', 'b2b-sales-kit' ) );
    }


    /**
     * Handle AJAX field preview.
     */
    public function handle_field_preview() {
        check_ajax_referer( 'b2bsk_checkout_fields_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( -1, 403 );
        }

        $field_id = intval( $_POST['field_id'] ?? 0 );

        if ( $field_id <= 0 ) {
            wp_send_json_error( __( 'Invalid field ID.', 'b2b-sales-kit' ) );
        }

        // Load frontend renderer
        require_once dirname( __DIR__ ) . '/frontend/class-b2bsk-checkout-fields-renderer.php';
        $renderer = new \B2BSalesKit\Modules\CheckoutFields\Frontend\B2BSK_Checkout_Fields_Renderer();

        $field_data = $this->get_field_preview_data( $field_id );
        $preview_html = $renderer->render_field_preview( $field_data );

        wp_send_json_success( array(
            'html' => $preview_html
        ) );
    }

    /**
     * Get field data for preview.
     *
     * @param int $field_id Field ID.
     * @return array Field data.
     */
    private function get_field_preview_data( $field_id ) {
        $field = get_post( $field_id );
        
        if ( ! $field || $field->post_type !== 'b2bsk_checkout_field' ) {
            return array();
        }

        $field_data = array(
            'ID' => $field_id,
            'title' => $field->post_title,
        );

        // Get all meta data
        $meta_keys = array(
            'type', 'label', 'placeholder', 'description', 'required',
            'choices', 'default_value', 'validation_rules'
        );

        foreach ( $meta_keys as $key ) {
            $value = get_post_meta( $field_id, '_b2bsk_field_' . $key, true );
            
            if ( in_array( $key, array( 'choices', 'validation_rules' ), true ) ) {
                $value = json_decode( $value, true );
            }
            
            $field_data[ $key ] = $value;
        }

        return $field_data;
    }
}
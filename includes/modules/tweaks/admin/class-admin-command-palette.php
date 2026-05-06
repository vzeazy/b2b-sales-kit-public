<?php
/**
 * Admin Command Palette Tweak
 * 
 * Provides a global command palette interface that aggregates search results
 * from other enabled tweaks (order search, product search) into a unified
 * keyboard-driven admin interface.
 *
 * @package B2BSalesKit
 * @subpackage Tweaks\Admin
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Admin;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;
use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweaks_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Admin Command Palette class
 */
class Admin_Command_Palette extends B2BSK_Tweak_Abstract {

    /**
     * Available data sources based on enabled tweaks
     *
     * @var array
     */
    private $available_sources = array();

    /**
     * Get tweak unique identifier
     *
     * @return string
     */
    public function get_id() {
        return 'admin_command_palette';
    }

    /**
     * Get tweak name
     *
     * @return string
     */
    public function get_name() {
        return __( 'Admin Command Palette', 'b2b-sales-kit' );
    }

    /**
     * Get tweak description
     *
     * @return string
     */
    public function get_description() {
        return __( 'Global command palette interface for fast navigation across customers, orders, and products. Aggregates data from other enabled search tweaks.', 'b2b-sales-kit' );
    }

    /**
     * Get tweak category
     *
     * @return string
     */
    public function get_category() {
        return 'admin';
    }

    /**
     * Check if tweak is available
     *
     * @return bool
     */
    public function is_available() {
        return current_user_can( 'manage_woocommerce' );
    }

    /**
     * Initialize the tweak
     */
    public function init() {
        // Detect available data sources from enabled tweaks
        $this->detect_data_sources();

        // Only initialize if we have data sources
        if ( empty( $this->available_sources ) ) {
            return;
        }

        // Enqueue assets on all admin pages
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        
        // AJAX endpoint for command palette search
        add_action( 'wp_ajax_b2bsk_command_palette_search', array( $this, 'ajax_command_palette_search' ) );

        // Add to admin bar if enabled
        if ( 'yes' === $this->get_setting( 'show_in_admin_bar', 'no' ) ) {
            add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_trigger' ), 999 );
        }

        // Add keyboard shortcut hint to admin footer
        if ( 'yes' === $this->get_setting( 'show_keyboard_hint', 'yes' ) ) {
            add_action( 'admin_footer', array( $this, 'add_keyboard_hint' ) );
        }
    }

    /**
     * Detect available data sources from enabled tweaks
     */
    private function detect_data_sources() {
        $registry = B2BSK_Tweaks_Registry::get_instance();
        $enabled_tweaks = get_option( 'b2b_sales_kit_tweaks_enabled', array() );

        // Check for order search tweak
        if ( isset( $enabled_tweaks['order_search_autocomplete'] ) && $enabled_tweaks['order_search_autocomplete'] === 'yes' ) {
            $this->available_sources['orders'] = array(
                'name'     => __( 'Orders', 'b2b-sales-kit' ),
                'action'   => 'b2bsk_order_search_autocomplete',
                'nonce'    => 'b2bsk_order_search',
                'priority' => 1,
            );
        }

        // Check for product search tweak
        if ( isset( $enabled_tweaks['product_list_admin_autocomplete'] ) && $enabled_tweaks['product_list_admin_autocomplete'] === 'yes' ) {
            $this->available_sources['products'] = array(
                'name'     => __( 'Products', 'b2b-sales-kit' ),
                'action'   => 'b2bsk_product_search_autocomplete',
                'nonce'    => 'b2bsk_product_search',
                'priority' => 2,
            );
        }

        // Check for customer management module
        $core = b2bsk()->get_core();
        $customers_module = $core->get_module( 'customers' );
        if ( $customers_module && $customers_module->get_setting( 'enable_command_center', 'yes' ) === 'yes' ) {
            $this->available_sources['customers'] = array(
                'name'     => __( 'Customers', 'b2b-sales-kit' ),
                'action'   => 'b2bsk_customer_search_internal',
                'nonce'    => 'b2bsk_customer_search',
                'priority' => 0, // Highest priority
            );
        }

        // Allow other tweaks or plugins to register data sources
        $this->available_sources = apply_filters( 'b2bsk_command_palette_data_sources', $this->available_sources );
    }

    /**
     * Enqueue admin assets
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_admin_assets( $hook ) {
        // Only load on admin pages, skip login/install pages
        if ( ! is_admin() || in_array( $hook, array( 'login.php', 'wp-login.php' ) ) ) {
            return;
        }

        // Enqueue command palette JavaScript
        wp_enqueue_script(
            'b2bsk-admin-command-palette',
            B2B_SALES_KIT_URL . 'assets/js/admin/admin-command-palette.js',
            array( 'jquery' ),
            B2B_SALES_KIT_VERSION,
            true
        );

        // Localize script with data sources and settings
        wp_localize_script(
            'b2bsk-admin-command-palette',
            'b2bskCommandPalette',
            array(
                'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
                'nonce'            => wp_create_nonce( 'b2bsk_command_palette' ),
                'dataSources'      => $this->available_sources,
                'keyboardShortcut' => $this->get_setting( 'keyboard_shortcut', 'ctrl+k' ),
                'maxResults'       => $this->get_setting( 'max_results_per_source', 5 ),
                'searchDelay'      => $this->get_setting( 'search_delay', 300 ),
                'settings' => array(
                    'showCategories'   => $this->get_setting( 'show_categories', 'yes' ),
                    'groupResults'     => $this->get_setting( 'group_results', 'yes' ),
                    'showKeyboardHint' => $this->get_setting( 'show_keyboard_hint', 'yes' ),
                ),
                'strings' => array(
                    'searchPlaceholder' => __( 'Search orders, products, customers...', 'b2b-sales-kit' ),
                    'noResults'         => __( 'No results found', 'b2b-sales-kit' ),
                    'loading'          => __( 'Searching...', 'b2b-sales-kit' ),
                    'keyboardHint'     => sprintf( __( 'Press %s to search', 'b2b-sales-kit' ), strtoupper( str_replace( '+', ' + ', $this->get_setting( 'keyboard_shortcut', 'Ctrl+K' ) ) ) ),
                ),
            )
        );

        // Enqueue command palette CSS
        wp_enqueue_style(
            'b2bsk-admin-command-palette',
            B2B_SALES_KIT_URL . 'assets/css/admin/admin-command-palette.css',
            array(),
            B2B_SALES_KIT_VERSION
        );
    }

    /**
     * AJAX handler for command palette search
     */
    public function ajax_command_palette_search() {
        // Security checks
        check_ajax_referer( 'b2bsk_command_palette', 'security' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
        }

        // Rate limiting for command palette
        $this->check_rate_limit();

        $search_term = sanitize_text_field( $_POST['search_term'] ?? '' );

        if ( strlen( $search_term ) < 2 ) {
            wp_send_json_error( __( 'Search term too short.', 'b2b-sales-kit' ) );
        }

        // Get search results from all available sources
        $results = $this->aggregate_search_results( $search_term );

        wp_send_json_success( $results );
    }

    /**
     * Aggregate search results from all data sources
     *
     * @param string $search_term Search term
     * @return array Aggregated and formatted results
     */
    private function aggregate_search_results( $search_term ) {
        $aggregated_results = array();
        $max_results_per_source = $this->get_setting( 'max_results_per_source', 5 );

        foreach ( $this->available_sources as $source_key => $source_config ) {
            // Make internal AJAX call to the source tweak
            $source_results = $this->get_source_results( $source_config['action'], $source_config['nonce'], $search_term );

            if ( ! empty( $source_results ) ) {
                // Limit results per source
                $limited_results = array_slice( $source_results, 0, $max_results_per_source );

                // Add source information to each result
                foreach ( $limited_results as &$result ) {
                    $result['source'] = $source_key;
                    $result['source_name'] = $source_config['name'];
                    $result['priority'] = $source_config['priority'];
                }

                $aggregated_results = array_merge( $aggregated_results, $limited_results );
            }
        }

        // Sort results by priority and relevance
        $aggregated_results = $this->sort_and_prioritize_results( $aggregated_results, $search_term );

        // Group results by source if enabled
        if ( 'yes' === $this->get_setting( 'group_results', 'yes' ) ) {
            $aggregated_results = $this->group_results_by_source( $aggregated_results );
        }

        return $aggregated_results;
    }

    /**
     * Get search results from a specific data source
     *
     * @param string $action AJAX action name
     * @param string $nonce_action Nonce action name  
     * @param string $search_term Search term
     * @return array Search results
     */
    private function get_source_results( $action, $nonce_action, $search_term ) {
        $registry = B2BSK_Tweaks_Registry::get_instance();
        
        // Call the appropriate search method based on action
        if ( $action === 'b2bsk_order_search_autocomplete' ) {
            return $this->get_order_search_results_safe( $search_term );
        } elseif ( $action === 'b2bsk_product_search_autocomplete' ) {
            return $this->get_product_search_results_safe( $search_term );
        } elseif ( $action === 'b2bsk_customer_search_internal' ) {
            return $this->get_customer_search_results_safe( $search_term );
        }
        
        return array();
    }

    /**
     * Get order search results safely (without AJAX security checks)
     *
     * @param string $search_term Search term
     * @return array Search results
     */
    private function get_order_search_results_safe( $search_term ) {
        // Check if order search tweak is available
        $registry = B2BSK_Tweaks_Registry::get_instance();
        $order_search_tweak = $registry->get_tweak( 'order_search_autocomplete' );
        
        if ( ! $order_search_tweak ) {
            return array();
        }

        // Simplified order search using same logic as the tweak but without AJAX checks
        global $wpdb;
        $results = array();
        $max_results = 5;

        // Search order IDs if numeric
        if ( is_numeric( $search_term ) ) {
            $query = $wpdb->prepare("
                SELECT p.ID, p.post_title, p.post_status, p.post_date
                FROM {$wpdb->posts} p
                WHERE p.post_type = 'shop_order'
                AND p.post_status NOT IN ('trash', 'auto-draft')
                AND p.ID LIKE %s
                ORDER BY p.ID DESC
                LIMIT %d
            ", $search_term . '%', $max_results );

            $order_results = $wpdb->get_results( $query );

            foreach ( $order_results as $result ) {
                $order = wc_get_order( $result->ID );
                if ( $order ) {
                    $customer_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
                    $label = sprintf( '#%d - %s', $result->ID, $customer_name ?: __( 'Guest', 'b2b-sales-kit' ) );
                } else {
                    $label = '#' . $result->ID;
                }

                $results[] = array(
                    'label'    => $label,
                    'value'    => $result->ID,
                    'type'     => 'Order#',
                    'action'   => 'navigate',
                    'order_id' => $result->ID
                );
            }
        }

        // Search company names
        if ( strlen( $search_term ) >= 2 && count( $results ) < $max_results ) {
            $like_term = '%' . $wpdb->esc_like( $search_term ) . '%';
            $remaining_slots = $max_results - count( $results );

            $query = $wpdb->prepare("
                SELECT DISTINCT om.meta_value, p.ID as order_id
                FROM {$wpdb->postmeta} om
                INNER JOIN {$wpdb->posts} p ON om.post_id = p.ID
                WHERE p.post_type = 'shop_order'
                AND p.post_status NOT IN ('trash', 'auto-draft')
                AND om.meta_key IN ('_billing_company', '_b2bsk_field_company_name')
                AND om.meta_value LIKE %s
                AND om.meta_value != ''
                ORDER BY p.post_date DESC
                LIMIT %d
            ", $like_term, $remaining_slots );

            $company_results = $wpdb->get_results( $query );

            foreach ( $company_results as $result ) {
                $results[] = array(
                    'label'    => $result->meta_value,
                    'value'    => $result->order_id,
                    'type'     => 'Company',
                    'action'   => 'navigate',
                    'order_id' => $result->order_id
                );
            }
        }

        return array_slice( $results, 0, $max_results );
    }

    /**
     * Get product search results safely (without AJAX security checks)
     *
     * @param string $search_term Search term
     * @return array Search results
     */
    private function get_product_search_results_safe( $search_term ) {
        // Check if product search tweak is available
        $registry = B2BSK_Tweaks_Registry::get_instance();
        $product_search_tweak = $registry->get_tweak( 'product_list_admin_autocomplete' );
        
        if ( ! $product_search_tweak ) {
            return array();
        }

        // Simplified product search using same logic as the tweak but without AJAX checks
        global $wpdb;
        $results = array();
        $max_results = 5;

        // Search product names
        if ( strlen( $search_term ) >= 2 ) {
            $like_term = '%' . $wpdb->esc_like( $search_term ) . '%';

            $query = $wpdb->prepare("
                SELECT p.ID, p.post_title
                FROM {$wpdb->posts} p
                WHERE p.post_type IN ('product', 'product_variation')
                AND p.post_status = 'publish'
                AND p.post_title LIKE %s
                ORDER BY p.post_title ASC
                LIMIT %d
            ", $like_term, $max_results );

            $name_results = $wpdb->get_results( $query );

            foreach ( $name_results as $result ) {
                $product = wc_get_product( $result->ID );
                if ( $product ) {
                    $sku = $product->get_sku();
                    $label = $result->post_title . ( $sku ? ' (SKU: ' . $sku . ')' : '' );
                } else {
                    $label = $result->post_title;
                }

                $results[] = array(
                    'label'      => $label,
                    'value'      => $result->ID,
                    'type'       => 'Product',
                    'action'     => 'navigate',
                    'product_id' => $result->ID
                );
            }
        }

        // Search SKUs if not full yet
        if ( strlen( $search_term ) >= 3 && count( $results ) < $max_results ) {
            $like_term = '%' . $wpdb->esc_like( $search_term ) . '%';
            $remaining_slots = $max_results - count( $results );

            $query = $wpdb->prepare("
                SELECT DISTINCT pm.meta_value as sku, p.ID, p.post_title
                FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
                WHERE pm.meta_key = '_sku'
                AND pm.meta_value LIKE %s
                AND pm.meta_value != ''
                AND p.post_type IN ('product', 'product_variation')
                AND p.post_status = 'publish'
                ORDER BY pm.meta_value ASC
                LIMIT %d
            ", $like_term, $remaining_slots );

            $sku_results = $wpdb->get_results( $query );

            foreach ( $sku_results as $result ) {
                $results[] = array(
                    'label'      => sprintf( '%s - %s', $result->sku, $result->post_title ),
                    'value'      => $result->ID,
                    'type'       => 'SKU',
                    'action'     => 'navigate',
                    'product_id' => $result->ID
                );
            }
        }

        return array_slice( $results, 0, $max_results );
    }

    /**
     * Get customer search results safely (without AJAX security checks)
     *
     * @param string $search_term Search term
     * @return array Search results
     */
    private function get_customer_search_results_safe( $search_term ) {
        // Check if customer management module is available
        $core = b2bsk()->get_core();
        $customers_module = $core->get_module( 'customers' );
        
        if ( ! $customers_module ) {
            return array();
        }

        // Check minimum characters requirement
        $min_chars = $customers_module->get_setting( 'search_min_chars', 2 );
        if ( strlen( $search_term ) < $min_chars ) {
            return array();
        }

        $results = array();
        $max_results = 5;

        // Search for users using WordPress user query
        $args = array(
            'search'         => '*' . sanitize_text_field( $search_term ) . '*',
            'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
            'number'         => $max_results,
            'orderby'        => 'display_name',
            'order'          => 'ASC',
            'fields'         => array( 'ID', 'user_login', 'user_email', 'display_name' ),
            'role__not_in'   => array( 'administrator', 'shop_manager' ), // Exclude administrators for security
        );

        $user_query = new \WP_User_Query( $args );
        $users = $user_query->get_results();

        if ( empty( $users ) ) {
            return array();
        }

        // Bulk load user meta to avoid N+1 queries
        $user_ids = wp_list_pluck( $users, 'ID' );
        $meta_keys = array( '_b2bsk_group_id', '_b2bsk_customergroup', '_b2bsk_is_b2b' );
        $bulk_meta = \B2BSalesKit\Core\B2BSK_Helper::bulk_get_user_meta( $user_ids, $meta_keys );

        // Collect unique group IDs for bulk loading
        $group_ids = array();
        foreach ( $bulk_meta as $user_id => $meta ) {
            $group_id = ! empty( $meta['_b2bsk_group_id'] ) ? $meta['_b2bsk_group_id'] : 
                        ( ! empty( $meta['_b2bsk_customergroup'] ) ? $meta['_b2bsk_customergroup'] : null );
            if ( $group_id ) {
                $group_ids[] = $group_id;
            }
        }

        // Bulk load group names
        $groups = array();
        if ( ! empty( $group_ids ) ) {
            $group_posts = get_posts( array(
                'post_type'      => 'b2bsk_group',
                'post__in'       => array_unique( $group_ids ),
                'posts_per_page' => -1,
                'orderby'        => 'none',
            ) );

            foreach ( $group_posts as $group ) {
                $groups[ $group->ID ] = $group->post_title;
            }
        }

        // Process results using bulk-loaded data
        foreach ( $users as $user ) {
            $user_meta = isset( $bulk_meta[ $user->ID ] ) ? $bulk_meta[ $user->ID ] : array();
            
            // Get group ID and name from bulk-loaded data
            $group_id = ! empty( $user_meta['_b2bsk_group_id'] ) ? $user_meta['_b2bsk_group_id'] : 
                        ( ! empty( $user_meta['_b2bsk_customergroup'] ) ? $user_meta['_b2bsk_customergroup'] : null );
            $group_name = $group_id && isset( $groups[ $group_id ] ) ? $groups[ $group_id ] : '';
            
            // Determine B2B status from bulk-loaded data
            $is_b2b = ( isset( $user_meta['_b2bsk_is_b2b'] ) && 'yes' === $user_meta['_b2bsk_is_b2b'] ) || ! empty( $group_id );
            
            // Format display text
            $display_text = sprintf(
                '%s (%s)',
                $user->display_name,
                $user->user_email
            );
            
            if ( $group_name ) {
                $display_text .= ' - ' . $group_name;
            }
            
            if ( $is_b2b ) {
                $display_text .= ' [B2B]';
            }

            // Create admin URL for customer management page
            $admin_url = admin_url( 'admin.php?page=b2bsk-customer-management&customer_id=' . $user->ID );

            $results[] = array(
                'label'       => $display_text,
                'value'       => $user->ID,
                'type'        => 'Customer',
                'action'      => 'navigate',
                'url'         => $admin_url,
                'customer_id' => $user->ID,
                'is_b2b'      => $is_b2b,
                'group_name'  => $group_name,
            );
        }

        return $results;
    }

    /**
     * Sort and prioritize results
     *
     * @param array  $results Search results
     * @param string $search_term Original search term
     * @return array Sorted results
     */
    private function sort_and_prioritize_results( $results, $search_term ) {
        // Sort by priority first, then by relevance
        usort( $results, function( $a, $b ) use ( $search_term ) {
            // Priority comparison
            if ( $a['priority'] !== $b['priority'] ) {
                return $a['priority'] <=> $b['priority'];
            }

            // Relevance comparison (exact matches first)
            $a_exact = ( stripos( $a['label'], $search_term ) === 0 );
            $b_exact = ( stripos( $b['label'], $search_term ) === 0 );

            if ( $a_exact !== $b_exact ) {
                return $b_exact <=> $a_exact;
            }

            // Alphabetical as final tiebreaker
            return strcasecmp( $a['label'], $b['label'] );
        });

        return $results;
    }

    /**
     * Group results by source
     *
     * @param array $results Search results
     * @return array Grouped results
     */
    private function group_results_by_source( $results ) {
        $grouped = array();

        foreach ( $results as $result ) {
            $source = $result['source'];
            if ( ! isset( $grouped[ $source ] ) ) {
                $grouped[ $source ] = array(
                    'source_name' => $result['source_name'],
                    'results'     => array(),
                );
            }
            $grouped[ $source ]['results'][] = $result;
        }

        return $grouped;
    }

    /**
     * Check rate limit for command palette
     */
    private function check_rate_limit() {
        $user_id        = get_current_user_id();
        $rate_limit_key = 'b2bsk_command_palette_rate_limit_' . $user_id;
        $window_seconds = MINUTE_IN_SECONDS;
        $limit          = (int) $this->get_setting( 'rate_limit_per_minute', 60 );

        $data = get_transient( $rate_limit_key );

        // Backward compatibility: previously stored as integer count
        if ( false === $data ) {
            $data = array( 'count' => 0, 'window_start' => time() );
        } elseif ( is_numeric( $data ) ) {
            $data = array( 'count' => (int) $data, 'window_start' => time() );
        }

        $now = time();
        if ( $now - (int) $data['window_start'] >= $window_seconds ) {
            // New window
            $data['count']        = 0;
            $data['window_start'] = $now;
        }

        if ( (int) $data['count'] >= $limit ) {
            $retry_after = max( 1, $window_seconds - ( $now - (int) $data['window_start'] ) );
            wp_send_json_error( array(
                'code'        => 'rate_limited',
                'message'     => __( 'Rate limit exceeded. Please wait a moment and try again.', 'b2b-sales-kit' ),
                'retry_after' => $retry_after,
            ) );
        }

        $data['count']++;
        set_transient( $rate_limit_key, $data, $window_seconds );
    }

    /**
     * Add command palette trigger to admin bar
     *
     * @param \WP_Admin_Bar $wp_admin_bar
     */
    public function add_admin_bar_trigger( $wp_admin_bar ) {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $shortcut_display = strtoupper( str_replace( '+', ' + ', $this->get_setting( 'keyboard_shortcut', 'Ctrl+K' ) ) );

        $wp_admin_bar->add_node( array(
            'id'     => 'b2bsk-command-palette-trigger',
            'title'  => '<span class="dashicons dashicons-search" style="margin-right: 5px;"></span>' . 
                        sprintf( __( 'Search (%s)', 'b2b-sales-kit' ), $shortcut_display ),
            'href'   => '#',
            'parent' => 'top-secondary',
            'meta'   => array(
                'class'   => 'b2bsk-command-palette-trigger',
                'onclick' => 'return false;',
            ),
        ) );
    }

    /**
     * Add keyboard shortcut hint to admin footer
     */
    public function add_keyboard_hint() {
        $shortcut_display = strtoupper( str_replace( '+', ' + ', $this->get_setting( 'keyboard_shortcut', 'Ctrl+K' ) ) );
        echo '<div id="b2bsk-keyboard-hint" style="display: none;">' . 
             sprintf( __( 'Press %s to search', 'b2b-sales-kit' ), $shortcut_display ) . 
             '</div>';
    }

    /**
     * Get tweak settings configuration
     *
     * @return array Settings configuration
     */
    public function get_settings() {
        return array(
            'rate_limit_per_minute' => array(
                'type'        => 'number',
                'label'       => __( 'Rate Limit (requests/minute)', 'b2b-sales-kit' ),
                'default'     => 60,
                'min'         => 15,
                'max'         => 240,
                'description' => __( 'Maximum search requests per minute per admin user for the command palette.', 'b2b-sales-kit' ),
            ),
            'keyboard_shortcut' => array(
                'type'        => 'select',
                'label'       => __( 'Keyboard Shortcut', 'b2b-sales-kit' ),
                'options'     => array(
                    'ctrl+k'  => __( 'Ctrl + K', 'b2b-sales-kit' ),
                    'ctrl+/'  => __( 'Ctrl + /', 'b2b-sales-kit' ),
                    'alt+s'   => __( 'Alt + S', 'b2b-sales-kit' ),
                    'ctrl+p'  => __( 'Ctrl + P', 'b2b-sales-kit' ),
                ),
                'default'     => 'ctrl+k',
                'description' => __( 'Keyboard shortcut to open the command palette.', 'b2b-sales-kit' )
            ),
            'max_results_per_source' => array(
                'type'        => 'number',
                'label'       => __( 'Max Results Per Source', 'b2b-sales-kit' ),
                'default'     => 5,
                'min'         => 3,
                'max'         => 10,
                'description' => __( 'Maximum number of results to show from each data source (3-10).', 'b2b-sales-kit' )
            ),
            'search_delay' => array(
                'type'        => 'select',
                'label'       => __( 'Search Delay', 'b2b-sales-kit' ),
                'options'     => array(
                    '200' => __( '200ms (Fast)', 'b2b-sales-kit' ),
                    '300' => __( '300ms (Balanced)', 'b2b-sales-kit' ),
                    '500' => __( '500ms (Slower)', 'b2b-sales-kit' ),
                ),
                'default'     => '300',
                'description' => __( 'Delay before triggering search to reduce server requests.', 'b2b-sales-kit' )
            ),
            'group_results' => array(
                'type'        => 'checkbox',
                'label'       => __( 'Group Results by Source', 'b2b-sales-kit' ),
                'default'     => 'yes',
                'description' => __( 'Group search results by data source (Orders, Products, etc.).', 'b2b-sales-kit' )
            ),
            'show_categories' => array(
                'type'        => 'checkbox',
                'label'       => __( 'Show Result Categories', 'b2b-sales-kit' ),
                'default'     => 'yes',
                'description' => __( 'Display category badges for result types (Order#, Product, SKU, etc.).', 'b2b-sales-kit' )
            ),
            'show_in_admin_bar' => array(
                'type'        => 'checkbox',
                'label'       => __( 'Show in Admin Bar', 'b2b-sales-kit' ),
                'default'     => 'no',
                'description' => __( 'Add a search trigger button to the WordPress admin bar.', 'b2b-sales-kit' )
            ),
            'show_keyboard_hint' => array(
                'type'        => 'checkbox',
                'label'       => __( 'Show Keyboard Shortcut Hint', 'b2b-sales-kit' ),
                'default'     => 'yes',
                'description' => __( 'Display keyboard shortcut hint in admin footer.', 'b2b-sales-kit' )
            )
        );
    }
}

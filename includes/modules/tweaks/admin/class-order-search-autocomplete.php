<?php
/**
 * Order Search Autocomplete Tweak
 * 
 * Adds intelligent autocomplete suggestions to the WooCommerce order search box
 * for faster order lookup with B2B-specific data sources.
 *
 * @package B2BSalesKit
 * @subpackage Tweaks\Admin
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Admin;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;

defined( 'ABSPATH' ) || exit;

/**
 * Order Search Autocomplete class
 */
class Order_Search_Autocomplete extends B2BSK_Tweak_Abstract {

    /**
     * Current search term
     *
     * @var string
     */
    private $current_search_term = '';

    /**
     * Execution time for performance tracking
     *
     * @var float
     */
    private $execution_time = 0;

    /**
     * Query count for performance tracking
     *
     * @var int
     */
    private $query_count = 0;

    /**
     * Whether last search was cache hit
     *
     * @var bool
     */
    private $was_cache_hit = false;

    /**
     * Search results
     *
     * @var array
     */
    private $search_results = array();

    /**
     * Get tweak unique identifier
     *
     * @return string
     */
    public function get_id() {
        return 'order_search_autocomplete';
    }

    /**
     * Get tweak name
     *
     * @return string
     */
    public function get_name() {
        return __( 'Order Search Autocomplete', 'b2b-sales-kit' );
    }

    /**
     * Get tweak description
     *
     * @return string
     */
    public function get_description() {
        return __( 'Adds intelligent autocomplete suggestions to the WooCommerce order search box for faster order lookup.', 'b2b-sales-kit' );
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
        return $this->is_woocommerce_available() && 
               version_compare( WC()->version, '6.0', '>=' ) &&
               current_user_can( 'manage_woocommerce' );
    }

    /**
     * Initialize the tweak
     */
    public function init() {
        // Extend existing WooCommerce search fields
        add_filter( 'woocommerce_shop_order_search_fields', array( $this, 'extend_search_fields' ) );
        
        // Add autocomplete functionality to admin pages
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        
        // AJAX endpoint for autocomplete suggestions
        add_action( 'wp_ajax_b2bsk_order_search_autocomplete', array( $this, 'ajax_search_suggestions' ) );
        
        // Performance monitoring (optional)
        if ( 'yes' === $this->get_setting( 'enable_performance_logging', 'no' ) ) {
            add_action( 'wp_ajax_b2bsk_order_search_autocomplete', array( $this, 'log_performance_metrics' ), 99 );
        }

        // Add admin bar search if enabled
        if ( 'yes' === $this->get_setting( 'enable_admin_bar_search', 'no' ) ) {
            add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_search' ), 999 );
        }
    }

    /**
     * Add search form to the admin bar
     *
     * @param \WP_Admin_Bar $wp_admin_bar
     */
    public function add_admin_bar_search( $wp_admin_bar ) {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $wp_admin_bar->add_node( array(
            'id'     => 'b2bsk-admin-bar-search',
            'title'  => '<div class="b2bsk-admin-bar-search-container">' .
                        '<input type="search" id="b2bsk-admin-bar-search-input" name="s" placeholder="' . __( 'Search Orders...', 'b2b-sales-kit' ) . '" />' .
                        '</div>',
            'parent' => 'top-secondary',
            'meta'   => array(
                'class' => 'b2bsk-admin-bar-search-node',
            ),
        ) );
    }

    /**
     * Extend WooCommerce order search fields
     *
     * @param array $search_fields Existing search fields
     * @return array Extended search fields
     */
    public function extend_search_fields( $search_fields ) {
        $b2b_fields = array(
            '_billing_company',
            '_b2bsk_group_name',
            '_b2bsk_po_number',
            '_b2bsk_field_company_name',
            '_billing_first_name',
            '_billing_last_name',
        );

        return array_merge( $search_fields, $b2b_fields );
    }

    /**
     * Enqueue admin assets
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_admin_assets( $hook ) {
        $is_admin_bar_search_enabled = 'yes' === $this->get_setting( 'enable_admin_bar_search', 'no' );

        // Load on WC order pages OR if admin bar search is enabled and showing
        if ( ! $this->is_woocommerce_orders_page( $hook ) && ! ( $is_admin_bar_search_enabled && is_admin_bar_showing() ) ) {
            return;
        }

        // Enqueue jQuery UI Autocomplete
        wp_enqueue_script( 'jquery-ui-autocomplete' );

        // Enqueue custom JavaScript
        wp_enqueue_script(
            'b2bsk-order-search-autocomplete',
            B2B_SALES_KIT_URL . 'assets/js/admin/order-search-autocomplete.js',
            array( 'jquery', 'jquery-ui-autocomplete' ),
            B2B_SALES_KIT_VERSION,
            true
        );

        // Localize script with AJAX data
        wp_localize_script(
            'b2bsk-order-search-autocomplete',
            'b2bskOrderSearch',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'b2bsk_order_search' ),
                'settings' => array(
                    'maxSuggestions' => $this->get_setting( 'max_suggestions', 10 ),
                    'minLength'      => 2,
                    'delay'          => 300,
                ),
            )
        );

        // Enqueue shared CSS with unique handle for order search
        wp_enqueue_style(
            'b2bsk-order-search-autocomplete-styles',
            B2B_SALES_KIT_URL . 'assets/css/admin/admin-search-autocomplete.css',
            array(),
            B2B_SALES_KIT_VERSION
        );

        // Also enqueue on the frontend if the admin bar is showing
        if ( $is_admin_bar_search_enabled ) {
            add_action( 'wp_enqueue_scripts', function() {
                if ( is_admin_bar_showing() && current_user_can( 'manage_woocommerce' ) ) {
                    wp_enqueue_script( 'jquery-ui-autocomplete' );
                    wp_enqueue_script( 'b2bsk-order-search-autocomplete' );
                    wp_enqueue_style( 'b2bsk-order-search-autocomplete-styles' );
                    wp_localize_script(
                        'b2bsk-order-search-autocomplete',
                        'b2bskOrderSearch',
                        array(
                            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                            'nonce'   => wp_create_nonce( 'b2bsk_order_search' ),
                            'settings' => array(
                                'maxSuggestions' => $this->get_setting( 'max_suggestions', 10 ),
                                'minLength'      => 2,
                                'delay'          => 300,
                            ),
                        )
                    );
                }
            } );
        }
    }

    /**
     * Check if current page is WooCommerce orders page
     *
     * @param string $hook Current admin page hook
     * @return bool
     */
    private function is_woocommerce_orders_page( $hook ) {
        // Classic orders page
        if ( 'edit.php' === $hook && isset( $_GET['post_type'] ) && 'shop_order' === $_GET['post_type'] ) {
            return true;
        }

        // HPOS orders page
        if ( 'woocommerce_page_wc-orders' === $hook ) {
            return true;
        }

        return false;
    }

    /**
     * AJAX handler for search suggestions
     */
    public function ajax_search_suggestions() {
        $start_time = microtime( true );
        $start_queries = get_num_queries();

        // Security checks
        check_ajax_referer( 'b2bsk_order_search', 'security' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
        }

        // Rate limiting
        $this->check_rate_limit();

        $search_term = sanitize_text_field( $_POST['search_term'] ?? '' );
        $this->current_search_term = $search_term;

        if ( strlen( $search_term ) < 2 ) {
            wp_send_json_error( __( 'Search term too short.', 'b2b-sales-kit' ) );
        }

        // Check cache first
        $cache_key = $this->get_cache_key( $search_term );
        $cached_results = get_transient( $cache_key );

        if ( false !== $cached_results ) {
            $this->was_cache_hit = true;
            $this->search_results = $cached_results;
            
            // Track performance
            $this->execution_time = microtime( true ) - $start_time;
            $this->query_count = get_num_queries() - $start_queries;
            
            wp_send_json_success( $cached_results );
        }

        // Perform search
        $suggestions = $this->get_search_suggestions( $search_term );
        $this->search_results = $suggestions;

        // Cache results
        $cache_duration = $this->get_setting( 'cache_duration', 300 );
        set_transient( $cache_key, $suggestions, $cache_duration );

        // Track performance
        $this->execution_time = microtime( true ) - $start_time;
        $this->query_count = get_num_queries() - $start_queries;

        wp_send_json_success( $suggestions );
    }

    /**
     * Check rate limit for current user
     */
    private function check_rate_limit() {
        $user_id = get_current_user_id();
        $rate_limit_key = 'b2bsk_search_rate_limit_' . $user_id;

        $requests = get_transient( $rate_limit_key ) ?: 0;
        if ( $requests >= 10 ) { // Max 10 requests per minute
            wp_send_json_error( __( 'Rate limit exceeded. Please wait.', 'b2b-sales-kit' ) );
        }

        set_transient( $rate_limit_key, ++$requests, MINUTE_IN_SECONDS );
    }

    /**
     * Generate cache key for search term
     *
     * @param string $search_term Search term
     * @return string Cache key
     */
    private function get_cache_key( $search_term ) {
        return 'b2bsk_order_search_' . md5( $search_term . get_current_user_id() );
    }

    /**
     * Get search suggestions
     *
     * @param string $search_term Search term
     * @return array Formatted suggestions
     */
    private function get_search_suggestions( $search_term ) {
        $suggestions = array();

        // First, check if searching for order IDs (numeric search)
        if ( is_numeric( $search_term ) ) {
            $order_id_suggestions = $this->search_order_ids( $search_term );
            $suggestions = array_merge( $suggestions, $order_id_suggestions );
        }

        // Search order meta for B2B-specific fields
        $meta_suggestions = $this->search_order_meta( $search_term );
        $suggestions = array_merge( $suggestions, $meta_suggestions );

        // Search customer data
        $customer_suggestions = $this->search_customer_data( $search_term );
        $suggestions = array_merge( $suggestions, $customer_suggestions );

        // Search product SKUs (limited scope for performance)
        if ( strlen( $search_term ) >= 3 ) {
            $sku_suggestions = $this->search_recent_skus( $search_term );
            $suggestions = array_merge( $suggestions, $sku_suggestions );
        }

        // Remove duplicates and limit results
        $suggestions = $this->deduplicate_suggestions( $suggestions );
        $max_suggestions = $this->get_setting( 'max_suggestions', 10 );
        $suggestions = array_slice( $suggestions, 0, $max_suggestions - 1 ); // Reserve space for failsafe

        // Always add failsafe search option at the end
        $suggestions[] = array(
            'label'    => sprintf( __( 'Search for "%s"', 'b2b-sales-kit' ), $search_term ),
            'value'    => $search_term,
            'type'     => 'Search',
            'action'   => 'search',
            'order_id' => null
        );

        return $this->format_suggestions( $suggestions );
    }

    /**
     * Search order IDs
     *
     * @param string $search_term Search term (numeric)
     * @return array Raw suggestions
     */
    private function search_order_ids( $search_term ) {
        global $wpdb;

        // Search for orders by ID
        $query = $wpdb->prepare("
            SELECT p.ID, p.post_title, p.post_status, p.post_date
            FROM {$wpdb->posts} p
            WHERE p.post_type = 'shop_order'
            AND p.post_status NOT IN ('trash', 'auto-draft')
            AND p.ID LIKE %s
            ORDER BY p.ID DESC
            LIMIT 10
        ", $search_term . '%' );

        $results = $wpdb->get_results( $query );

        $suggestions = array();
        foreach ( $results as $result ) {
            // Get order object for better formatting
            $order = wc_get_order( $result->ID );
            if ( $order ) {
                $customer_name = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
                $label = sprintf( '#%d - %s', $result->ID, trim( $customer_name ) ?: __( 'Guest', 'b2b-sales-kit' ) );
            } else {
                $label = '#' . $result->ID;
            }

            $suggestions[] = array(
                'label'    => $label,
                'value'    => $result->ID,
                'type'     => 'Order#',
                'action'   => 'navigate',
                'order_id' => $result->ID
            );
        }

        return $suggestions;
    }

    /**
     * Search order meta fields
     *
     * @param string $search_term Search term
     * @return array Raw suggestions
     */
    private function search_order_meta( $search_term ) {
        global $wpdb;

        $search_sources = $this->get_setting( 'search_sources', array( 'company_names', 'group_names', 'po_numbers', 'contact_names' ) );
        
        $search_fields = array();
        if ( in_array( 'company_names', $search_sources ) ) {
            $search_fields['_billing_company'] = 'Company';
            $search_fields['_b2bsk_field_company_name'] = 'Company';
        }
        if ( in_array( 'group_names', $search_sources ) ) {
            $search_fields['_b2bsk_group_name'] = 'Group';
        }
        if ( in_array( 'po_numbers', $search_sources ) ) {
            $search_fields['_b2bsk_po_number'] = 'PO#';
        }

        if ( empty( $search_fields ) ) {
            return array();
        }

        $meta_keys = array_keys( $search_fields );
        $placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
        $like_term = '%' . $wpdb->esc_like( $search_term ) . '%';

        // Prepare query arguments properly
        $query_args = array_merge( $meta_keys, array( $like_term ) );
        
        $query = $wpdb->prepare(
            "
            SELECT DISTINCT om.meta_value, om.meta_key, p.ID as order_id
            FROM {$wpdb->postmeta} om
            INNER JOIN {$wpdb->posts} p ON om.post_id = p.ID
            WHERE p.post_type = 'shop_order'
            AND p.post_status NOT IN ('trash', 'auto-draft')
            AND om.meta_key IN ($placeholders)
            AND om.meta_value LIKE %s
            AND om.meta_value != ''
            ORDER BY p.post_date DESC
            LIMIT 20
            ",
            ...$query_args
        );

        $results = $wpdb->get_results( $query );

        $suggestions = array();
        foreach ( $results as $result ) {
            $suggestions[] = array(
                'label'    => $result->meta_value,
                'value'    => $result->order_id, // Use order ID for navigation
                'type'     => $search_fields[ $result->meta_key ] ?? 'Order',
                'action'   => 'navigate', // Navigate to specific order
                'order_id' => $result->order_id
            );
        }

        return $suggestions;
    }

    /**
     * Search customer data
     *
     * @param string $search_term Search term
     * @return array Raw suggestions
     */
    private function search_customer_data( $search_term ) {
        global $wpdb;

        $search_sources = $this->get_setting( 'search_sources', array( 'company_names', 'group_names', 'po_numbers', 'contact_names' ) );

        if ( ! in_array( 'contact_names', $search_sources ) ) {
            return array();
        }

        $like_term = '%' . $wpdb->esc_like( $search_term ) . '%';

        $query = $wpdb->prepare("
            SELECT DISTINCT 
                CONCAT(om1.meta_value, ' ', om2.meta_value) as full_name,
                om1.meta_value as first_name,
                om2.meta_value as last_name,
                p.ID as order_id
            FROM {$wpdb->postmeta} om1
            INNER JOIN {$wpdb->postmeta} om2 ON om1.post_id = om2.post_id
            INNER JOIN {$wpdb->posts} p ON om1.post_id = p.ID
            WHERE p.post_type = 'shop_order'
            AND p.post_status NOT IN ('trash', 'auto-draft')
            AND om1.meta_key = '_billing_first_name'
            AND om2.meta_key = '_billing_last_name'
            AND (
                om1.meta_value LIKE %s 
                OR om2.meta_value LIKE %s
                OR CONCAT(om1.meta_value, ' ', om2.meta_value) LIKE %s
            )
            AND om1.meta_value != ''
            AND om2.meta_value != ''
            ORDER BY p.post_date DESC
            LIMIT 15
        ", $like_term, $like_term, $like_term );

        $results = $wpdb->get_results( $query );

        $suggestions = array();
        foreach ( $results as $result ) {
            $suggestions[] = array(
                'label'    => $result->full_name,
                'value'    => $result->order_id, // Use order ID for navigation
                'type'     => 'Customer',
                'action'   => 'navigate', // Navigate to specific order
                'order_id' => $result->order_id
            );
        }

        return $suggestions;
    }

    /**
     * Search recent product SKUs
     *
     * @param string $search_term Search term
     * @return array Raw suggestions
     */
    private function search_recent_skus( $search_term ) {
        global $wpdb;

        if ( ! in_array( 'product_skus', $this->get_setting( 'search_sources', array( 'company_names', 'group_names', 'po_numbers', 'contact_names' ) ) ) ) {
            return array();
        }

        $like_term = '%' . $wpdb->esc_like( $search_term ) . '%';

        // Search recent orders (last 3 months) for performance
        $query = $wpdb->prepare("
            SELECT DISTINCT 
                pm.meta_value as sku,
                p.ID as order_id
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} prod ON pm.post_id = prod.ID
            INNER JOIN {$wpdb->woocommerce_order_items} oi ON oi.order_item_name = prod.post_title
            INNER JOIN {$wpdb->posts} p ON oi.order_id = p.ID
            WHERE pm.meta_key = '_sku'
            AND pm.meta_value LIKE %s
            AND pm.meta_value != ''
            AND p.post_type = 'shop_order'
            AND p.post_status NOT IN ('trash', 'auto-draft')
            AND p.post_date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)
            ORDER BY p.post_date DESC
            LIMIT 10
        ", $like_term );

        $results = $wpdb->get_results( $query );

        $suggestions = array();
        foreach ( $results as $result ) {
            $suggestions[] = array(
                'label'    => $result->sku,
                'value'    => $result->order_id, // Use order ID for navigation
                'type'     => 'SKU',
                'action'   => 'navigate', // Navigate to specific order
                'order_id' => $result->order_id
            );
        }

        return $suggestions;
    }

    /**
     * Remove duplicate suggestions
     *
     * @param array $suggestions Raw suggestions
     * @return array Deduplicated suggestions
     */
    private function deduplicate_suggestions( $suggestions ) {
        $seen = array();
        $unique = array();

        foreach ( $suggestions as $suggestion ) {
            $key = strtolower( $suggestion['value'] );
            if ( ! isset( $seen[ $key ] ) ) {
                $seen[ $key ] = true;
                $unique[] = $suggestion;
            }
        }

        return $unique;
    }

    /**
     * Format suggestions for frontend
     *
     * @param array $suggestions Raw suggestions
     * @return array Formatted suggestions
     */
    private function format_suggestions( $suggestions ) {
        $formatted = array();

        foreach ( $suggestions as $suggestion ) {
            $formatted[] = array(
                'label'    => esc_html( $suggestion['label'] ),
                'value'    => esc_attr( $suggestion['value'] ),
                'type'     => esc_html( $suggestion['type'] ),
                'action'   => $suggestion['action'] ?? 'search',
                'order_id' => $suggestion['order_id'] ?? null,
            );
        }

        return $formatted;
    }

    /**
     * Log performance metrics (debug mode only)
     */
    public function log_performance_metrics() {
    if ( 'yes' !== $this->get_setting( 'enable_performance_logging', 'no' ) ) {
            return;
        }

        $metrics = array(
            'search_term'     => $this->current_search_term,
            'execution_time'  => $this->execution_time,
            'query_count'     => $this->query_count,
            'memory_usage'    => memory_get_peak_usage( true ),
            'cache_hit'       => $this->was_cache_hit,
            'result_count'    => count( $this->search_results )
        );

    }

    /**
     * Get tweak settings configuration
     *
     * @return array Settings configuration
     */
    public function get_settings() {
        return array(
            'search_sources' => array(
                'type'        => 'multiselect',
                'label'       => __( 'Search Data Sources', 'b2b-sales-kit' ),
                'options'     => array(
                    'company_names' => __( 'Company Names', 'b2b-sales-kit' ),
                    'group_names'   => __( 'Customer Groups', 'b2b-sales-kit' ),
                    'po_numbers'    => __( 'Purchase Order Numbers', 'b2b-sales-kit' ),
                    'product_skus'  => __( 'Product SKUs', 'b2b-sales-kit' ),
                    'contact_names' => __( 'Contact Names', 'b2b-sales-kit' )
                ),
                'default'     => array( 'company_names', 'group_names', 'po_numbers', 'contact_names' ),
                'description' => __( 'Select which data sources to include in autocomplete suggestions.', 'b2b-sales-kit' )
            ),
            'max_suggestions' => array(
                'type'        => 'number',
                'label'       => __( 'Maximum Suggestions', 'b2b-sales-kit' ),
                'default'     => 10,
                'min'         => 5,
                'max'         => 20,
                'description' => __( 'Maximum number of suggestions to display (5-20).', 'b2b-sales-kit' )
            ),
            'cache_duration' => array(
                'type'        => 'select',
                'label'       => __( 'Cache Duration', 'b2b-sales-kit' ),
                'options'     => array(
                    '300'  => __( '5 minutes', 'b2b-sales-kit' ),
                    '900'  => __( '15 minutes', 'b2b-sales-kit' ),
                    '1800' => __( '30 minutes', 'b2b-sales-kit' )
                ),
                'default'     => '300',
                'description' => __( 'How long to cache search results.', 'b2b-sales-kit' )
            ),
            'enable_performance_logging' => array(
                'type'        => 'checkbox',
                'label'       => __( 'Enable Performance Logging', 'b2b-sales-kit' ),
                'default'     => 'no',
                'description' => __( 'Log search performance metrics for debugging (not recommended for production).', 'b2b-sales-kit' )
            ),
            'enable_admin_bar_search' => array(
                'type'        => 'checkbox',
                'label'       => __( 'Enable Admin Bar Search', 'b2b-sales-kit' ),
                'default'     => 'no',
                'description' => __( 'Adds the order search autocomplete to the WordPress admin bar for global access.', 'b2b-sales-kit' )
            )
        );
    }
}
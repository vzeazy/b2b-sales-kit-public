<?php
/**
 * Product List Admin Autocomplete Tweak
 * 
 * Adds intelligent autocomplete suggestions to the WooCommerce product list search box
 * for faster product lookup with advanced search capabilities.
 *
 * @package B2BSalesKit
 * @subpackage Tweaks\Admin
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Admin;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;

defined( 'ABSPATH' ) || exit;

/**
 * Product List Admin Autocomplete class
 */
class Product_List_Admin_Autocomplete extends B2BSK_Tweak_Abstract {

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
        return 'product_list_admin_autocomplete';
    }

    /**
     * Get tweak name
     *
     * @return string
     */
    public function get_name() {
        return __( 'Product List Admin Autocomplete', 'b2b-sales-kit' );
    }

    /**
     * Get tweak description
     *
     * @return string
     */
    public function get_description() {
        return __( 'Adds intelligent autocomplete suggestions to the WooCommerce product list search box for faster product lookup by name, SKU, categories, and more.', 'b2b-sales-kit' );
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
        // Add autocomplete functionality to admin pages
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        
        // AJAX endpoint for autocomplete suggestions
        add_action( 'wp_ajax_b2bsk_product_search_autocomplete', array( $this, 'ajax_search_suggestions' ) );
        
        // Performance monitoring (optional)
        if ( 'yes' === $this->get_setting( 'enable_performance_logging', 'no' ) ) {
            add_action( 'wp_ajax_b2bsk_product_search_autocomplete', array( $this, 'log_performance_metrics' ), 99 );
        }
    }

    /**
     * Enqueue admin assets
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_admin_assets( $hook ) {
        // Load only on WooCommerce product list page
        if ( ! $this->is_woocommerce_products_page( $hook ) ) {
            return;
        }

        // Enqueue jQuery UI Autocomplete
        wp_enqueue_script( 'jquery-ui-autocomplete' );

        // Enqueue custom JavaScript
        wp_enqueue_script(
            'b2bsk-product-search-autocomplete',
            B2B_SALES_KIT_URL . 'assets/js/admin/product-search-autocomplete.js',
            array( 'jquery', 'jquery-ui-autocomplete' ),
            B2B_SALES_KIT_VERSION,
            true
        );

        // Localize script with AJAX data
        wp_localize_script(
            'b2bsk-product-search-autocomplete',
            'b2bskProductSearch',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'b2bsk_product_search' ),
                'settings' => array(
                    'maxSuggestions' => $this->get_setting( 'max_suggestions', 10 ),
                    'minLength'      => 2,
                    'delay'          => 300,
                ),
                'bulk'    => array(
                    'open_without_confirm_limit' => 10,
                ),
                'i18n'    => array(
                    'shortcut_enter'                => __( 'Enter opens active result', 'b2b-sales-kit' ),
                    'shortcut_cmd_enter'            => __( 'Cmd/Ctrl + Enter opens active in new tab', 'b2b-sales-kit' ),
                    'shortcut_escape'               => __( 'Esc closes results', 'b2b-sales-kit' ),
                    'bulk_open_selected'            => __( 'Open Selected', 'b2b-sales-kit' ),
                    'bulk_filter_selected'          => __( 'Filter Table to Selected', 'b2b-sales-kit' ),
                    'bulk_copy_selected'            => __( 'Copy Selected IDs', 'b2b-sales-kit' ),
                    'bulk_confirm_many_tabs'        => __( 'You are about to open %d product tabs. Continue?', 'b2b-sales-kit' ),
                    'bulk_copy_failed'              => __( 'Could not copy selected IDs automatically. Please copy manually:', 'b2b-sales-kit' ),
                    'bulk_copy_success'             => __( 'Selected IDs copied.', 'b2b-sales-kit' ),
                    'metadata_id'                   => __( 'ID', 'b2b-sales-kit' ),
                    'metadata_sku'                  => __( 'SKU', 'b2b-sales-kit' ),
                    'metadata_status'               => __( 'Status', 'b2b-sales-kit' ),
                    'metadata_type'                 => __( 'Type', 'b2b-sales-kit' ),
                    'metadata_not_available'        => __( 'N/A', 'b2b-sales-kit' ),
                ),
            )
        );

        // Enqueue shared CSS with unique handle for product search
        wp_enqueue_style(
            'b2bsk-product-search-autocomplete-styles',
            B2B_SALES_KIT_URL . 'assets/css/admin/admin-search-autocomplete.css',
            array(),
            B2B_SALES_KIT_VERSION
        );
    }

    /**
     * Check if current page is WooCommerce products page
     *
     * @param string $hook Current admin page hook
     * @return bool
     */
    private function is_woocommerce_products_page( $hook ) {
        return 'edit.php' === $hook && isset( $_GET['post_type'] ) && 'product' === $_GET['post_type'];
    }

    /**
     * AJAX handler for search suggestions
     */
    public function ajax_search_suggestions() {
        $start_time = microtime( true );
        $start_queries = get_num_queries();

        // Security checks
        check_ajax_referer( 'b2bsk_product_search', 'security' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
        }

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

        // Rate-limit only cache misses to avoid blocking normal typing interactions.
        $this->check_rate_limit();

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
        $rate_limit_key = 'b2bsk_product_search_rate_limit_' . $user_id;

        $requests = get_transient( $rate_limit_key ) ?: 0;
        if ( $requests >= 120 ) { // Max 120 cache misses per minute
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
        return 'b2b_sales_kit_product_search_' . md5( $search_term . get_current_user_id() );
    }

    /**
     * Get search suggestions
     *
     * @param string $search_term Search term
     * @return array Formatted suggestions
     */
    private function get_search_suggestions( $search_term ) {
        $suggestions = array();

        // First, check if searching for product IDs (numeric search)
        if ( is_numeric( $search_term ) ) {
            $product_id_suggestions = $this->search_product_ids( $search_term );
            $suggestions = array_merge( $suggestions, $product_id_suggestions );
        }

        // Search product names
        $name_suggestions = $this->search_product_names( $search_term );
        $suggestions = array_merge( $suggestions, $name_suggestions );

        // Search SKUs if enabled
        $search_sources = $this->get_setting( 'search_sources', array( 'names', 'skus', 'categories' ) );
        if ( in_array( 'skus', $search_sources ) ) {
            $sku_suggestions = $this->search_product_skus( $search_term );
            $suggestions = array_merge( $suggestions, $sku_suggestions );
        }

        // Search categories if enabled
        if ( in_array( 'categories', $search_sources ) ) {
            $category_suggestions = $this->search_product_categories( $search_term );
            $suggestions = array_merge( $suggestions, $category_suggestions );
        }

        // Search tags if enabled
        if ( in_array( 'tags', $search_sources ) ) {
            $tag_suggestions = $this->search_product_tags( $search_term );
            $suggestions = array_merge( $suggestions, $tag_suggestions );
        }

        // Remove duplicates and limit results
        $suggestions = $this->deduplicate_suggestions( $suggestions );
        $max_suggestions = $this->get_setting( 'max_suggestions', 10 );
        $suggestions = array_slice( $suggestions, 0, $max_suggestions - 1 ); // Reserve space for failsafe

        // Always add failsafe search option at the end
            $suggestions[] = array(
                'label'      => sprintf( __( 'Search for "%s"', 'b2b-sales-kit' ), $search_term ),
                'value'      => $search_term,
                'type'       => 'Search',
                'action'     => 'search',
                'product_id' => null,
                'edit_url'   => '',
                'status'     => '',
                'sku'        => '',
                'product_type' => '',
            );

        return $this->format_suggestions( $suggestions );
    }

    /**
     * Search product IDs
     *
     * @param string $search_term Search term (numeric)
     * @return array Raw suggestions
     */
    private function search_product_ids( $search_term ) {
        global $wpdb;

        $query = $wpdb->prepare("
            SELECT p.ID, p.post_title, p.post_status
            FROM {$wpdb->posts} p
            WHERE p.post_type IN ('product', 'product_variation')
            AND p.post_status NOT IN ('trash', 'auto-draft')
            AND p.ID LIKE %s
            ORDER BY p.ID DESC
            LIMIT 10
        ", $search_term . '%' );

        $results = $wpdb->get_results( $query );

        $suggestions = array();
        foreach ( $results as $result ) {
            $product = wc_get_product( $result->ID );
            if ( $product ) {
                $sku = $product->get_sku();
                $label = sprintf( 
                    '#%d - %s%s', 
                    $result->ID, 
                    $result->post_title,
                    $sku ? ' (SKU: ' . $sku . ')' : ''
                );
            } else {
                $label = '#' . $result->ID;
            }

            $suggestions[] = $this->build_product_suggestion( $result->ID, $label, 'Product#' );
        }

        return $suggestions;
    }

    /**
     * Search product names
     *
     * @param string $search_term Search term
     * @return array Raw suggestions
     */
    private function search_product_names( $search_term ) {
        global $wpdb;

        $like_term = '%' . $wpdb->esc_like( $search_term ) . '%';

        $query = $wpdb->prepare("
            SELECT p.ID, p.post_title
            FROM {$wpdb->posts} p
            WHERE p.post_type IN ('product', 'product_variation')
            AND p.post_status = 'publish'
            AND p.post_title LIKE %s
            ORDER BY p.post_title ASC
            LIMIT 15
        ", $like_term );

        $results = $wpdb->get_results( $query );

        $suggestions = array();
        foreach ( $results as $result ) {
            $product = wc_get_product( $result->ID );
            if ( $product ) {
                $sku = $product->get_sku();
                $label = $result->post_title . ( $sku ? ' (SKU: ' . $sku . ')' : '' );
                
                // Add stock status if enabled
                if ( 'yes' === $this->get_setting( 'show_stock_status', 'no' ) ) {
                    $stock_status = $product->is_in_stock() ? __( 'In Stock', 'b2b-sales-kit' ) : __( 'Out of Stock', 'b2b-sales-kit' );
                    $label .= ' - ' . $stock_status;
                }
            } else {
                $label = $result->post_title;
            }

            $suggestions[] = $this->build_product_suggestion( $result->ID, $label, 'Product' );
        }

        return $suggestions;
    }

    /**
     * Search product SKUs
     *
     * @param string $search_term Search term
     * @return array Raw suggestions
     */
    private function search_product_skus( $search_term ) {
        global $wpdb;

        $like_term = '%' . $wpdb->esc_like( $search_term ) . '%';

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
            LIMIT 10
        ", $like_term );

        $results = $wpdb->get_results( $query );

        $suggestions = array();
        foreach ( $results as $result ) {
            $suggestions[] = $this->build_product_suggestion(
                $result->ID,
                sprintf( '%s - %s', $result->sku, $result->post_title ),
                'SKU'
            );
        }

        return $suggestions;
    }

    /**
     * Search product categories
     *
     * @param string $search_term Search term
     * @return array Raw suggestions
     */
    private function search_product_categories( $search_term ) {
        global $wpdb;

        $like_term = '%' . $wpdb->esc_like( $search_term ) . '%';

        $query = $wpdb->prepare("
            SELECT DISTINCT t.name, t.term_id, tt.count
            FROM {$wpdb->terms} t
            INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
            WHERE tt.taxonomy = 'product_cat'
            AND t.name LIKE %s
            AND tt.count > 0
            ORDER BY tt.count DESC, t.name ASC
            LIMIT 8
        ", $like_term );

        $results = $wpdb->get_results( $query );

        $suggestions = array();
        foreach ( $results as $result ) {
            $suggestions[] = array(
                'label'      => sprintf( '%s (%d products)', $result->name, $result->count ),
                'value'      => $result->name,
                'type'       => 'Category',
                'action'     => 'search',
                'product_id' => null,
                'edit_url'   => '',
                'status'     => '',
                'sku'        => '',
                'product_type' => '',
            );
        }

        return $suggestions;
    }

    /**
     * Search product tags
     *
     * @param string $search_term Search term
     * @return array Raw suggestions
     */
    private function search_product_tags( $search_term ) {
        global $wpdb;

        $like_term = '%' . $wpdb->esc_like( $search_term ) . '%';

        $query = $wpdb->prepare("
            SELECT DISTINCT t.name, t.term_id, tt.count
            FROM {$wpdb->terms} t
            INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
            WHERE tt.taxonomy = 'product_tag'
            AND t.name LIKE %s
            AND tt.count > 0
            ORDER BY tt.count DESC, t.name ASC
            LIMIT 5
        ", $like_term );

        $results = $wpdb->get_results( $query );

        $suggestions = array();
        foreach ( $results as $result ) {
            $suggestions[] = array(
                'label'      => sprintf( '%s (%d products)', $result->name, $result->count ),
                'value'      => $result->name,
                'type'       => 'Tag',
                'action'     => 'search',
                'product_id' => null,
                'edit_url'   => '',
                'status'     => '',
                'sku'        => '',
                'product_type' => '',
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
                'label'      => esc_html( $suggestion['label'] ),
                'value'      => esc_attr( $suggestion['value'] ),
                'type'       => esc_html( $suggestion['type'] ),
                'action'     => $suggestion['action'] ?? 'search',
                'product_id' => $suggestion['product_id'] ?? null,
                'edit_url'   => esc_url_raw( $suggestion['edit_url'] ?? '' ),
                'status'     => esc_html( $suggestion['status'] ?? '' ),
                'sku'        => esc_html( $suggestion['sku'] ?? '' ),
                'product_type' => esc_html( $suggestion['product_type'] ?? '' ),
            );
        }

        return $formatted;
    }

    /**
     * Build a product navigation suggestion payload with stable row metadata.
     *
     * @param int    $product_id Product ID.
     * @param string $label      Display label.
     * @param string $type       Suggestion type badge.
     * @return array
     */
    private function build_product_suggestion( $product_id, $label, $type ) {
        $product = wc_get_product( $product_id );
        $sku = $product ? (string) $product->get_sku() : '';
        $product_type = $product ? (string) $product->get_type() : '';
        $status = $this->get_product_status_label( get_post_status( $product_id ) );

        return array(
            'label'        => $label,
            'value'        => $product_id,
            'type'         => $type,
            'action'       => 'navigate',
            'product_id'   => $product_id,
            'edit_url'     => get_edit_post_link( $product_id, '' ) ?: '',
            'status'       => $status,
            'sku'          => $sku,
            'product_type' => $product_type,
        );
    }

    /**
     * Convert post status to a human-readable status label.
     *
     * @param string $status_key Post status slug.
     * @return string
     */
    private function get_product_status_label( $status_key ) {
        $status_object = get_post_status_object( $status_key );
        if ( $status_object && ! empty( $status_object->label ) ) {
            return (string) $status_object->label;
        }

        return (string) $status_key;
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

        $this->log( 'Product search performance: ' . wp_json_encode( $metrics ) );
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
                    'names'      => __( 'Product Names', 'b2b-sales-kit' ),
                    'skus'       => __( 'Product SKUs', 'b2b-sales-kit' ),
                    'categories' => __( 'Product Categories', 'b2b-sales-kit' ),
                    'tags'       => __( 'Product Tags', 'b2b-sales-kit' ),
                ),
                'default'     => array( 'names', 'skus', 'categories' ),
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
            'show_stock_status' => array(
                'type'        => 'checkbox',
                'label'       => __( 'Show Stock Status', 'b2b-sales-kit' ),
                'default'     => 'no',
                'description' => __( 'Display stock status (In Stock/Out of Stock) in suggestions.', 'b2b-sales-kit' )
            ),
            'include_variations' => array(
                'type'        => 'checkbox',
                'label'       => __( 'Include Product Variations', 'b2b-sales-kit' ),
                'default'     => 'no',
                'description' => __( 'Include product variations in search results.', 'b2b-sales-kit' )
            ),
            'enable_performance_logging' => array(
                'type'        => 'checkbox',
                'label'       => __( 'Enable Performance Logging', 'b2b-sales-kit' ),
                'default'     => 'no',
                'description' => __( 'Log search performance metrics for debugging (not recommended for production).', 'b2b-sales-kit' )
            )
        );
    }
}

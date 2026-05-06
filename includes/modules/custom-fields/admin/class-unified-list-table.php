<?php
/**
 * Unified Fields List Table
 *
 * Enhanced WordPress List Table for the unified custom fields interface.
 * Extends WP_List_Table with tab-aware filtering and advanced features.
 *
 * @package B2BSalesKit\Modules\CustomFields\Admin
 * @since 2.0.0
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

// Ensure WP_List_Table is available
if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Unified Fields List Table Class
 *
 * Provides a tab-aware, enhanced list table for custom fields management
 */
class B2BSK_Unified_Fields_List_Table extends \WP_List_Table {
    
    /**
     * Available contexts
     *
     * @var array
     */
    private $contexts;
    
    /**
     * Current tab
     *
     * @var string
     */
    private $current_tab;
    
    /**
     * URL Manager instance
     *
     * @var B2BSK_Tab_URL_Manager
     */
    private $url_manager;
    
    /**
     * Total items count
     *
     * @var int
     */
    private $total_items_count = 0;
    
    /**
     * Constructor
     *
     * @param array $contexts Available field contexts
     * @param string $current_tab Current active tab
     */
    public function __construct($contexts = [], $current_tab = 'all') {
        $this->contexts = $contexts;
        $this->current_tab = $current_tab;
        $this->url_manager = new B2BSK_Tab_URL_Manager();
        
        parent::__construct([
            'singular' => __('Custom Field', 'b2b-sales-kit'),
            'plural' => __('Custom Fields', 'b2b-sales-kit'),
            'ajax' => false // We'll handle AJAX separately for enhanced features
        ]);
    }
    
    /**
     * Get table columns
     *
     * @return array Column configuration
     */
    public function get_columns() {
        $columns = [
            'cb' => '<input type="checkbox" />',
            'title' => __('Field Name', 'b2b-sales-kit'),
            'label' => __('Label', 'b2b-sales-kit'),
            'context' => __('Context', 'b2b-sales-kit'),
            'field_type' => __('Type', 'b2b-sales-kit'),
            'group' => __('Group', 'b2b-sales-kit'),
            'status' => __('Status', 'b2b-sales-kit'),
            'sort_order' => __('Order', 'b2b-sales-kit'),
            'modified' => __('Modified', 'b2b-sales-kit')
        ];
        
        /**
         * Filter list table columns
         *
         * @param array $columns Column configuration
         * @param string $current_tab Current tab
         */
        return apply_filters('b2bsk_unified_fields_columns', $columns, $this->current_tab);
    }
    
    /**
     * Get sortable columns
     *
     * @return array Sortable column configuration
     */
    public function get_sortable_columns() {
        $sortable = [
            'title' => ['title', true],        // Most useful - field names
            'context' => ['context', false],   // Useful - group by purpose
            'field_type' => ['field_type', false], // Useful - group by type
            'sort_order' => ['menu_order', false], // Useful - manual ordering
            'modified' => ['modified', false]  // Useful - find recent changes
        ];
        
        // Note: Removed 'label', 'required', 'status' as they provide limited sorting value
        // 'group' is intentionally not sortable due to taxonomy complexity
        
        return $sortable;
    }
    
    /**
     * Get bulk actions
     *
     * @return array Bulk actions
     */
    public function get_bulk_actions() {
        $actions = [
            'bulk-enable' => __('Enable', 'b2b-sales-kit'),
            'bulk-disable' => __('Disable', 'b2b-sales-kit'),
            'bulk-require' => __('Make Required', 'b2b-sales-kit'),
            'bulk-optional' => __('Make Optional', 'b2b-sales-kit'),
            'bulk-assign-group' => __('Assign to Group', 'b2b-sales-kit'),
            'bulk-remove-group' => __('Remove from Group', 'b2b-sales-kit'),
            'bulk-export' => __('Export to CSV', 'b2b-sales-kit'),
            'bulk-delete' => __('Delete', 'b2b-sales-kit')
        ];
        
        /**
         * Filter bulk actions
         *
         * @param array $actions Bulk actions
         * @param string $current_tab Current tab
         */
        return apply_filters('b2bsk_unified_fields_bulk_actions', $actions, $this->current_tab);
    }
    
    /**
     * Prepare items for display
     */
    public function prepare_items() {
        // Set column headers
        $this->_column_headers = [
            $this->get_columns(),
            [], // Hidden columns
            $this->get_sortable_columns(),
            'title' // Primary column
        ];
        
        // Handle bulk actions
        $this->process_bulk_action();
        
        // Get per page option
        $per_page = $this->get_items_per_page('b2bsk_fields_per_page', 20);
        $current_page = $this->get_pagenum();
        
        // Build query arguments
        $args = $this->build_query_args($per_page, $current_page);
        
        // Execute query
        $query = new \WP_Query($args);
        
        // Set items
        $this->items = $query->posts;
        $this->total_items_count = $query->found_posts;
        
        
        // Set pagination
        $this->set_pagination_args([
            'total_items' => $this->total_items_count,
            'per_page' => $per_page,
            'total_pages' => ceil($this->total_items_count / $per_page)
        ]);
    }
    
    /**
     * Build query arguments based on current filters
     *
     * @param int $per_page Items per page
     * @param int $current_page Current page number
     * @return array Query arguments
     */
    private function build_query_args($per_page, $current_page) {
        $args = [
            'post_type' => 'b2bsk_custom_field',
            'post_status' => ['publish', 'draft'],
            'posts_per_page' => $per_page,
            'paged' => $current_page,
            'orderby' => 'menu_order title',
            'order' => 'ASC'
        ];
        
        // Add search query
        if (!empty($_GET['s'])) {
            $args['s'] = sanitize_text_field($_GET['s']);
        }
        
        // Add meta query for filters
        $meta_query = [];
        
        // Context filter
        $context = sanitize_key($_GET['context'] ?? '');
        if (!empty($context) && $context !== 'all') {
            $meta_query[] = [
                'key' => '_b2bsk_field_context',
                'value' => $context,
                'compare' => '='
            ];
        }
        
        // Status filter
        $status = sanitize_key($_GET['status'] ?? '');
        if (!empty($status) && in_array($status, ['enabled', 'disabled'])) {
            $meta_query[] = [
                'key' => '_b2bsk_field_enabled',
                'value' => ($status === 'enabled') ? 'yes' : 'no',
                'compare' => '='
            ];
        }
        
        // Required filter
        $required = sanitize_key($_GET['required'] ?? '');
        if (!empty($required) && in_array($required, ['yes', 'no'])) {
            $meta_query[] = [
                'key' => '_b2bsk_field_required',
                'value' => $required,
                'compare' => '='
            ];
        }
        
        // Group filter - use taxonomy query instead of meta query
        $tax_query = [];
        $group = sanitize_text_field($_GET['group'] ?? '');
        error_log('B2BSK: Group filter processing - group value: "' . $group . '"');
        
        if (!empty($group) && $group !== 'all') {
            if ($group === 'ungrouped') {
                // Find fields without groups using NOT EXISTS
                $tax_query[] = [
                    'taxonomy' => 'b2bsk_field_group',
                    'operator' => 'NOT EXISTS'
                ];
                error_log('B2BSK: Added ungrouped tax_query');
            } else if (is_numeric($group) && $group > 0) {
                // Find fields in specific group
                $tax_query[] = [
                    'taxonomy' => 'b2bsk_field_group',
                    'field' => 'term_id',
                    'terms' => intval($group),
                    'operator' => 'IN'
                ];
                error_log('B2BSK: Added group tax_query for group ID: ' . $group);
            }
        }
        
        // Field type filter
        $field_type = sanitize_key($_GET['field_type'] ?? '');
        if (!empty($field_type) && $field_type !== 'all') {
            $meta_query[] = [
                'key' => '_b2bsk_field_type',
                'value' => $field_type,
                'compare' => '='
            ];
        }
        
        if (!empty($meta_query)) {
            $args['meta_query'] = $meta_query;
        }
        
        if (!empty($tax_query)) {
            $args['tax_query'] = $tax_query;
            error_log('B2BSK: Group filter applied - tax_query: ' . print_r($tax_query, true));
        }
        
        // Handle sorting
        $orderby = sanitize_key($_GET['orderby'] ?? 'menu_order');
        $order = strtoupper(sanitize_key($_GET['order'] ?? 'ASC'));
        
        switch ($orderby) {
            case 'title':
                $args['orderby'] = 'title';
                break;
            case 'modified':
                $args['orderby'] = 'modified';
                break;
            case 'menu_order':
                $args['orderby'] = 'menu_order title';
                break;
            case 'context':
                $args['orderby'] = 'meta_value';
                $args['meta_key'] = '_b2bsk_field_context';
                break;
            case 'field_type':
                $args['orderby'] = 'meta_value';
                $args['meta_key'] = '_b2bsk_field_type';
                break;
        }
        
        $args['order'] = in_array($order, ['ASC', 'DESC']) ? $order : 'ASC';
        
        // Debug the final args
        if (!empty($_GET['group'])) {
            error_log('B2BSK: Final WP_Query args: ' . print_r($args, true));
            
            // Test if taxonomy exists
            $taxonomy_exists = taxonomy_exists('b2bsk_field_group');
            error_log('B2BSK: Taxonomy b2bsk_field_group exists: ' . ($taxonomy_exists ? 'YES' : 'NO'));
            
            // Test if there are any terms
            $terms = get_terms(['taxonomy' => 'b2bsk_field_group', 'hide_empty' => false]);
            error_log('B2BSK: Found ' . (is_array($terms) ? count($terms) : 0) . ' terms in b2bsk_field_group taxonomy');
            
            // Test if any posts have this taxonomy
            $posts_with_tax = get_posts([
                'post_type' => 'b2bsk_custom_field',
                'posts_per_page' => 1,
                'tax_query' => [
                    [
                        'taxonomy' => 'b2bsk_field_group',
                        'operator' => 'EXISTS'
                    ]
                ]
            ]);
            error_log('B2BSK: Found ' . count($posts_with_tax) . ' posts with b2bsk_field_group taxonomy assigned');
        }
        
        /**
         * Filter query arguments
         *
         * @param array $args Query arguments
         * @param string $current_tab Current tab
         */
        return apply_filters('b2bsk_unified_fields_query_args', $args, $this->current_tab);
    }
    
    /**
     * Process bulk actions
     */
    public function process_bulk_action() {
        $action = $this->current_action();
        
        if (!$action) {
            return;
        }
        
        // Verify nonce
        if (!isset($_REQUEST['_wpnonce']) || !wp_verify_nonce($_REQUEST['_wpnonce'], 'bulk-' . $this->_args['plural'])) {
            wp_die(__('Security check failed.', 'b2b-sales-kit'));
        }
        
        // Check permissions
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('You do not have permission to perform this action.', 'b2b-sales-kit'));
        }
        
        // Get selected items
        $field_ids = isset($_REQUEST['field']) ? array_map('absint', $_REQUEST['field']) : [];
        
        if (empty($field_ids)) {
            return;
        }
        
        // Handle different bulk actions
        switch ($action) {
            case 'bulk-enable':
                $this->bulk_toggle_status($field_ids, 'yes');
                break;
                
            case 'bulk-disable':
                $this->bulk_toggle_status($field_ids, 'no');
                break;
                
            case 'bulk-require':
                $this->bulk_toggle_required($field_ids, 'yes');
                break;
                
            case 'bulk-optional':
                $this->bulk_toggle_required($field_ids, 'no');
                break;
                
            case 'bulk-delete':
                $this->bulk_delete_fields($field_ids);
                break;
                
            case 'bulk-assign-group':
            case 'bulk-remove-group':
            case 'bulk-export':
                // These are handled via AJAX for better UX
                break;
        }
    }
    
    /**
     * Bulk toggle field status
     *
     * @param array $field_ids Field IDs
     * @param string $status New status (yes/no)
     */
    private function bulk_toggle_status($field_ids, $status) {
        $count = 0;
        
        foreach ($field_ids as $field_id) {
            update_post_meta($field_id, '_b2bsk_field_enabled', $status);
            $count++;
        }
        
        $message = sprintf(
            _n('%d field status updated.', '%d field statuses updated.', $count, 'b2b-sales-kit'),
            $count
        );
        
        $this->add_admin_notice($message, 'success');
    }
    
    /**
     * Bulk toggle field required status
     *
     * @param array $field_ids Field IDs
     * @param string $required Required status (yes/no)
     */
    private function bulk_toggle_required($field_ids, $required) {
        $count = 0;
        
        foreach ($field_ids as $field_id) {
            update_post_meta($field_id, '_b2bsk_field_required', $required);
            $count++;
        }
        
        $message = sprintf(
            _n('%d field requirement updated.', '%d field requirements updated.', $count, 'b2b-sales-kit'),
            $count
        );
        
        $this->add_admin_notice($message, 'success');
    }
    
    /**
     * Bulk delete fields
     *
     * @param array $field_ids Field IDs to delete
     */
    private function bulk_delete_fields($field_ids) {
        $count = 0;
        
        foreach ($field_ids as $field_id) {
            if (current_user_can('delete_post', $field_id)) {
                wp_delete_post($field_id, true);
                $count++;
            }
        }
        
        $message = sprintf(
            _n('%d field deleted.', '%d fields deleted.', $count, 'b2b-sales-kit'),
            $count
        );
        
        $this->add_admin_notice($message, 'success');
    }
    
    /**
     * Add admin notice
     *
     * @param string $message Notice message
     * @param string $type Notice type (success, error, warning, info)
     */
    private function add_admin_notice($message, $type = 'success') {
        add_action('admin_notices', function() use ($message, $type) {
            ?>
            <div class="notice notice-<?php echo esc_attr($type); ?> is-dismissible">
                <p><?php echo esc_html($message); ?></p>
            </div>
            <?php
        });
    }
    
    /**
     * Get views (filter links)
     *
     * @return array View links
     */
    public function get_views() {
        $views = [];
        $current = sanitize_key($_GET['filter'] ?? 'all');
        $base_url = $this->url_manager->get_clean_url(['filter', 'paged']);
        
        // All fields
        $all_count = $this->get_view_count('all');
        $views['all'] = sprintf(
            '<a href="%s" class="%s">%s <span class="count">(%s)</span></a>',
            esc_url($base_url),
            ($current === 'all') ? 'current' : '',
            __('All', 'b2b-sales-kit'),
            number_format_i18n($all_count)
        );
        
        // Enabled fields
        $enabled_count = $this->get_view_count('enabled');
        if ($enabled_count > 0) {
            $views['enabled'] = sprintf(
                '<a href="%s" class="%s">%s <span class="count">(%s)</span></a>',
                esc_url(add_query_arg('status', 'enabled', $base_url)),
                ($current === 'enabled') ? 'current' : '',
                __('Enabled', 'b2b-sales-kit'),
                number_format_i18n($enabled_count)
            );
        }
        
        // Disabled fields
        $disabled_count = $this->get_view_count('disabled');
        if ($disabled_count > 0) {
            $views['disabled'] = sprintf(
                '<a href="%s" class="%s">%s <span class="count">(%s)</span></a>',
                esc_url(add_query_arg('status', 'disabled', $base_url)),
                ($current === 'disabled') ? 'current' : '',
                __('Disabled', 'b2b-sales-kit'),
                number_format_i18n($disabled_count)
            );
        }
        
        // Context-specific views
        foreach ($this->contexts as $context_id => $context_label) {
            $context_count = $this->get_view_count('context_' . $context_id);
            if ($context_count > 0) {
                $views['context_' . $context_id] = sprintf(
                    '<a href="%s" class="%s">%s <span class="count">(%s)</span></a>',
                    esc_url(add_query_arg('context', $context_id, $base_url)),
                    ($current === 'context_' . $context_id) ? 'current' : '',
                    esc_html($context_label),
                    number_format_i18n($context_count)
                );
            }
        }
        
        /**
         * Filter view links
         *
         * @param array $views View links
         * @param string $current_tab Current tab
         */
        return apply_filters('b2bsk_unified_fields_views', $views, $this->current_tab);
    }
    
    /**
     * Get count for a specific view
     *
     * @param string $view View identifier
     * @return int Count
     */
    private function get_view_count($view) {
        global $wpdb;
        
        $cache_key = 'b2bsk_field_view_count_' . $view;
        $count = wp_cache_get($cache_key, 'b2bsk_unified_fields');
        
        if ($count === false) {
            $query = "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'b2bsk_custom_field' AND post_status IN ('publish', 'draft')";
            
            switch ($view) {
                case 'all':
                    // Base query is sufficient
                    break;
                    
                case 'enabled':
                    $query = $wpdb->prepare(
                        "SELECT COUNT(p.ID) FROM {$wpdb->posts} p 
                        INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id 
                        WHERE p.post_type = 'b2bsk_custom_field' 
                        AND p.post_status IN ('publish', 'draft')
                        AND pm.meta_key = '_b2bsk_field_enabled' 
                        AND pm.meta_value = %s",
                        'yes'
                    );
                    break;
                    
                case 'disabled':
                    $query = $wpdb->prepare(
                        "SELECT COUNT(p.ID) FROM {$wpdb->posts} p 
                        LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_b2bsk_field_enabled'
                        WHERE p.post_type = 'b2bsk_custom_field' 
                        AND p.post_status IN ('publish', 'draft')
                        AND (pm.meta_value = %s OR pm.meta_value IS NULL)",
                        'no'
                    );
                    break;
                    
                default:
                    // Handle context views
                    if (strpos($view, 'context_') === 0) {
                        $context = str_replace('context_', '', $view);
                        $query = $wpdb->prepare(
                            "SELECT COUNT(p.ID) FROM {$wpdb->posts} p 
                            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id 
                            WHERE p.post_type = 'b2bsk_custom_field' 
                            AND p.post_status IN ('publish', 'draft')
                            AND pm.meta_key = '_b2bsk_field_context' 
                            AND pm.meta_value = %s",
                            $context
                        );
                    }
                    break;
            }
            
            $count = (int) $wpdb->get_var($query);
            wp_cache_set($cache_key, $count, 'b2bsk_unified_fields', 300); // Cache for 5 minutes
        }
        
        return $count;
    }
    
    /**
     * Column callback: Checkbox
     *
     * @param object $item Field post object
     * @return string Column HTML
     */
    public function column_cb($item) {
        return sprintf(
            '<input type="checkbox" name="field[]" value="%d" />',
            $item->ID
        );
    }
    
    /**
     * Column callback: Title
     *
     * @param object $item Field post object
     * @return string Column HTML
     */
    public function column_title($item) {
        // Build row actions
        $actions = [];
        
        $edit_url = get_edit_post_link($item->ID);
        $actions['edit'] = sprintf(
            '<a href="%s">%s</a>',
            esc_url($edit_url),
            __('Edit', 'b2b-sales-kit')
        );
        
        $actions['duplicate'] = sprintf(
            '<a href="#" class="b2bsk-duplicate-field" data-field-id="%d" data-nonce="%s">%s</a>',
            $item->ID,
            wp_create_nonce('duplicate_field_' . $item->ID),
            __('Duplicate', 'b2b-sales-kit')
        );
        
        if (current_user_can('delete_post', $item->ID)) {
            $delete_url = get_delete_post_link($item->ID, '', true);
            $actions['delete'] = sprintf(
                '<a href="%s" class="submitdelete" onclick="return confirm(\'%s\');">%s</a>',
                esc_url($delete_url),
                esc_js(__('Are you sure you want to delete this field?', 'b2b-sales-kit')),
                __('Delete', 'b2b-sales-kit')
            );
        }
        
        // Field name
        $field_name = get_post_meta($item->ID, '_b2bsk_field_name', true) ?: $item->post_title;
        
        // Check if field is required
        $is_required = get_post_meta($item->ID, '_b2bsk_field_required', true) === 'yes';
        $required_indicator = $is_required ? '*' : '';
        
        return sprintf(
            '<strong><a href="%s" class="row-title">%s%s</a></strong>%s',
            esc_url($edit_url),
            esc_html($field_name),
            $required_indicator,
            $this->row_actions($actions)
        );
    }
    
    /**
     * Column callback: Label
     *
     * @param object $item Field post object
     * @return string Column HTML
     */
    public function column_label($item) {
        $label = get_post_meta($item->ID, '_b2bsk_field_label', true);
        return esc_html($label ?: '-');
    }
    
    /**
     * Column callback: Context
     *
     * @param object $item Field post object
     * @return string Column HTML
     */
    public function column_context($item) {
        $context = get_post_meta($item->ID, '_b2bsk_field_context', true);
        $context_label = $this->contexts[$context] ?? ucfirst($context);
        
        $class = 'b2bsk-context-badge b2bsk-context-' . sanitize_html_class($context);
        
        return sprintf(
            '<span class="%s">%s</span>',
            esc_attr($class),
            esc_html($context_label)
        );
    }
    
    /**
     * Column callback: Field Type
     *
     * @param object $item Field post object
     * @return string Column HTML
     */
    public function column_field_type($item) {
        $type = get_post_meta($item->ID, '_b2bsk_field_type', true);
        $type_label = $this->get_field_type_label($type);
        
        return sprintf(
            '<span class="b2bsk-field-type">%s</span>',
            esc_html($type_label)
        );
    }
    
    /**
     * Column callback: Group
     *
     * @param object $item Field post object
     * @return string Column HTML
     */
    public function column_group($item) {
        $groups = wp_get_post_terms($item->ID, 'b2bsk_field_group', ['fields' => 'names']);
        
        if (empty($groups)) {
            return '<span class="b2bsk-ungrouped-indicator">' . __('Ungrouped', 'b2b-sales-kit') . '</span>';
        }
        
        $group_links = array_map(function($group_name) {
            $url = $this->url_manager->modify_current_url(['group' => sanitize_title($group_name)]);
            return sprintf(
                '<a href="%s" class="b2bsk-group-tag">%s</a>',
                esc_url($url),
                esc_html($group_name)
            );
        }, $groups);
        
        return implode(' ', $group_links);
    }
    
    
    /**
     * Column callback: Status
     *
     * @param object $item Field post object
     * @return string Column HTML
     */
    public function column_status($item) {
        $enabled = get_post_meta($item->ID, '_b2bsk_field_enabled', true) !== 'no';
        
        $status_class = $enabled ? 'b2bsk-status-enabled' : 'b2bsk-status-disabled';
        $status_text = $enabled ? __('Enabled', 'b2b-sales-kit') : __('Disabled', 'b2b-sales-kit');
        
        return sprintf(
            '<button type="button" class="b2bsk-status-toggle %s" data-field-id="%d" data-nonce="%s">%s</button>',
            esc_attr($status_class),
            $item->ID,
            wp_create_nonce('toggle_status_' . $item->ID),
            esc_html($status_text)
        );
    }
    
    /**
     * Column callback: Sort Order
     *
     * @param object $item Field post object
     * @return string Column HTML
     */
    public function column_sort_order($item) {
        $order = $item->menu_order;
        
        return sprintf(
            '<span class="b2bsk-sort-handle">
                <span class="dashicons dashicons-menu"></span>
                <span class="b2bsk-order-number">%d</span>
            </span>',
            $order
        );
    }
    
    /**
     * Column callback: Modified
     *
     * @param object $item Field post object
     * @return string Column HTML
     */
    public function column_modified($item) {
        $modified = get_the_modified_date('Y/m/d', $item);
        $modified_time = get_the_modified_time('g:i a', $item);
        
        return sprintf(
            '<abbr title="%s">%s</abbr>',
            esc_attr($modified . ' ' . $modified_time),
            esc_html($modified)
        );
    }
    
    /**
     * Get field type label
     *
     * @param string $type Field type
     * @return string Field type label
     */
    private function get_field_type_label($type) {
        $types = [
            'text' => __('Text', 'b2b-sales-kit'),
            'textarea' => __('Textarea', 'b2b-sales-kit'),
            'select' => __('Select', 'b2b-sales-kit'),
            'checkbox' => __('Checkbox', 'b2b-sales-kit'),
            'radio' => __('Radio', 'b2b-sales-kit'),
            'email' => __('Email', 'b2b-sales-kit'),
            'tel' => __('Phone', 'b2b-sales-kit'),
            'number' => __('Number', 'b2b-sales-kit'),
            'date' => __('Date', 'b2b-sales-kit'),
            'time' => __('Time', 'b2b-sales-kit'),
            'file' => __('File Upload', 'b2b-sales-kit'),
            'country' => __('Country', 'b2b-sales-kit'),
            'state' => __('State', 'b2b-sales-kit')
        ];
        
        return $types[$type] ?? ucfirst($type);
    }
    
    /**
     * Display when no items found
     */
    public function no_items() {
        ?>
        <div class="b2bsk-no-fields">
            <div class="b2bsk-no-fields-icon">
                <span class="dashicons dashicons-format-aside"></span>
            </div>
            <div class="b2bsk-no-fields-title">
                <?php esc_html_e('No custom fields found', 'b2b-sales-kit'); ?>
            </div>
            <div class="b2bsk-no-fields-description">
                <?php
                if (!empty($_GET['s'])) {
                    printf(
                        __('No fields match your search for "%s".', 'b2b-sales-kit'),
                        esc_html($_GET['s'])
                    );
                } elseif ($this->has_active_filters()) {
                    esc_html_e('No fields match your current filters.', 'b2b-sales-kit');
                } else {
                    esc_html_e('Get started by creating your first custom field.', 'b2b-sales-kit');
                }
                ?>
            </div>
            <?php if ($this->has_active_filters()): ?>
                <a href="<?php echo esc_url($this->url_manager->get_clean_url(['s', 'context', 'status', 'group', 'field_type', 'required'])); ?>" 
                   class="button">
                    <?php esc_html_e('Clear Filters', 'b2b-sales-kit'); ?>
                </a>
            <?php else: ?>
                <?php $current_context = sanitize_key($_GET['context'] ?? 'registration'); ?>
                <a href="<?php echo esc_url(admin_url('post-new.php?post_type=b2bsk_custom_field&context=' . $current_context)); ?>" 
                   class="button button-primary">
                    <?php esc_html_e('Add New Field', 'b2b-sales-kit'); ?>
                </a>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Check if there are active filters
     *
     * @return bool Has active filters
     */
    private function has_active_filters() {
        $filters = ['s', 'context', 'status', 'group', 'field_type', 'required'];
        
        foreach ($filters as $filter) {
            if (!empty($_GET[$filter])) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Generate the table navigation above or below the table
     *
     * @param string $which Top or bottom
     */
    protected function display_tablenav($which) {
        if ('top' === $which) {
            wp_nonce_field('bulk-' . $this->_args['plural']);
        }
        ?>
        <div class="tablenav <?php echo esc_attr($which); ?>">
            
            <?php if ($this->has_items()): ?>
                <div class="alignleft actions bulkactions">
                    <?php $this->bulk_actions($which); ?>
                </div>
            <?php endif;
            
            $this->extra_tablenav($which);
            $this->pagination($which);
            ?>
            
            <br class="clear" />
        </div>
        <?php
    }
    
    /**
     * Extra controls to be displayed between bulk actions and pagination
     *
     * @param string $which Top or bottom
     */
    protected function extra_tablenav($which) {
        if ('top' !== $which) {
            return;
        }
        ?>
        <div class="alignleft actions">
            <?php
            // Add any extra navigation elements here
            do_action('b2bsk_unified_fields_extra_tablenav', $which, $this->current_tab);
            ?>
        </div>
        <?php
    }
}
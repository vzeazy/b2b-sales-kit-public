<?php
/**
 * Enhanced Custom Fields List Table
 * 
 * Advanced WordPress list table for custom fields management with search and filtering
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Admin
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Ensure screen functions are available before loading WP_List_Table
if (!function_exists('\\convert_to_screen')) {
    require_once ABSPATH . 'wp-admin/includes/screen.php';
}

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Enhanced Field List Table Class
 * 
 * Extends WP_List_Table with advanced search, filtering and grouped display capabilities
 */
class B2BSK_Field_List_Table extends \WP_List_Table {

    /**
     * Registered contexts
     * @var array
     */
    private $contexts;

    /**
     * Display mode - 'flat' or 'grouped'
     * @var string
     */
    private $display_mode;

    /**
     * Current search parameters
     * @var array
     */
    private $search_params = [];

    /**
     * Field manager instance
     * @var object
     */
    private $field_manager;

    /**
     * Group manager instance
     * @var object
     */
    private $group_manager;

    /**
     * Cache for grouped data
     * @var array
     */
    private $grouped_data_cache = null;

    /**
     * Query cache
     * @var array
     */
    private $query_cache = [];

    /**
     * Performance monitoring
     * @var array
     */
    private $performance_stats = [];

    /**
     * Query found posts count (from WP_Query)
     * @var int
     */
    private $query_found_posts = 0;

    /**
     * Query max number of pages (from WP_Query)
     * @var int
     */
    private $query_max_num_pages = 0;

    /**
     * Constructor
     * 
     * @param array $contexts Registered contexts
     */
    public function __construct($contexts) {
        $this->contexts = $contexts;
        $this->display_mode = get_user_meta(get_current_user_id(), '_b2bsk_field_list_display_mode', true) ?: 'flat';
        
        // Runtime safety: ensure screen functions are loaded before calling parent constructor
        if (!function_exists('\\convert_to_screen')) {
            if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
                error_log('B2BSK_Field_List_Table: convert_to_screen missing before include, loading screen.php');
            }
            require_once ABSPATH . 'wp-admin/includes/screen.php';
            if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
                error_log('B2BSK_Field_List_Table: screen.php loaded, convert_to_screen exists=' . (function_exists('\\convert_to_screen') ? 'yes' : 'no'));
            }
        }

        parent::__construct([
            'singular' => 'field',
            'plural' => 'fields',
            'ajax' => false, // Disabled to prevent interference with custom drag and drop
        ]);

        $this->init_managers();
        $this->parse_search_params();
    }

    /**
     * Initialize manager instances
     */
    private function init_managers() {
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $this->field_manager = $custom_fields_module->get_field_manager();
                $this->group_manager = $custom_fields_module->get_group_manager();
            }
        }
    }

    /**
     * Parse search parameters from request
     */
    private function parse_search_params() {
        $this->search_params = [
            'search' => sanitize_text_field($_REQUEST['s'] ?? ''),
            'context' => sanitize_text_field($_REQUEST['context'] ?? 'registration'),
            'group' => sanitize_text_field($_REQUEST['group'] ?? $_REQUEST['field_group'] ?? 'all'),
            'field_type' => sanitize_text_field($_REQUEST['field_type'] ?? 'all'),
            'status' => sanitize_text_field($_REQUEST['status'] ?? 'all'),
            'required' => sanitize_text_field($_REQUEST['required'] ?? 'all'),
        ];
    }

    /**
     * Get columns for the table
     * 
     * @return array Columns array
     */
    public function get_columns() {
        $columns = [
            'cb' => '<input type="checkbox" />',
            'title' => __('Field Name / Label', 'b2b-sales-kit'),
            'field_type' => __('Type', 'b2b-sales-kit'),
            'group' => __('Group', 'b2b-sales-kit'),
            'status' => __('Status', 'b2b-sales-kit'),
            'sort_order' => __('Order', 'b2b-sales-kit')
        ];

        return apply_filters('b2bsk_field_list_table_columns', $columns);
    }

    /**
     * Get sortable columns
     * 
     * @return array Sortable columns
     */
    public function get_sortable_columns() {
        return [
            'title' => ['title', false],        // Most useful - field names
            'field_type' => ['field_type', false], // Useful - group by type
            'sort_order' => ['menu_order', false], // Useful - manual ordering
        ];
        
        // Note: Removed 'context', 'group', 'required', 'status' as they provide limited sorting value
        // Context is typically filtered via tabs, not sorted
        // Group sorting is complex due to taxonomy relationships
        // Required and Status are binary values with limited utility for sorting
    }

    /**
     * Get available bulk actions
     * 
     * @return array Bulk actions
     */
    public function get_bulk_actions() {
        $actions = [];

        // Standard WordPress bulk actions
        $actions['bulk-delete'] = __('Move to Trash', 'b2b-sales-kit');
        
        // Custom bulk operations for filtered results
        $actions['bulk-enable'] = __('Enable Fields', 'b2b-sales-kit');
        $actions['bulk-disable'] = __('Disable Fields', 'b2b-sales-kit');
        $actions['bulk-require'] = __('Make Required', 'b2b-sales-kit');
        $actions['bulk-optional'] = __('Make Optional', 'b2b-sales-kit');
        
        // Group assignment actions
        if ($this->group_manager) {
            $actions['bulk-assign-group'] = __('Assign to Group', 'b2b-sales-kit');
            $actions['bulk-remove-from-groups'] = __('Remove from All Groups', 'b2b-sales-kit');
        }
        
        // Context change actions
        $actions['bulk-change-context'] = __('Change Context', 'b2b-sales-kit');
        
        // Export action
        $actions['bulk-export'] = __('Export to CSV', 'b2b-sales-kit');

        return $actions;
    }

    /**
     * Render checkbox column
     * 
     * @param object $item Item object
     * @return string Checkbox HTML
     */
    protected function column_cb($item) {
        return sprintf(
            '<input type="checkbox" name="field[]" value="%s" />',
            $item->ID
        );
    }

    /**
     * Render title column with actions (combines name and label)
     * 
     * @param object $item Item object
     * @return string Title HTML
     */
    protected function column_title($item) {
        $edit_link = get_edit_post_link($item->ID);
        $field_name = $item->post_title;
        $field_label = get_post_meta($item->ID, '_b2bsk_field_label', true);
        
        // Check if field is required
        $is_required = get_post_meta($item->ID, '_b2bsk_field_required', true) === 'yes';
        $required_indicator = $is_required ? '*' : '';
        
        // Show label when it exists, always show the field name
        $title = '<strong><a href="' . esc_url($edit_link) . '">' . esc_html($field_name) . $required_indicator . '</a></strong>';
        if ($field_label) {
            $title .= '<span class="b2bsk-field-label">' . esc_html($field_label) . '</span>';
        }
        
        // Add row actions
        $actions = [
            'edit' => sprintf('<a href="%s">%s</a>', esc_url($edit_link), __('Edit', 'b2b-sales-kit')),
            'duplicate' => sprintf(
                '<a href="#" class="b2bsk-duplicate-field" data-field-id="%d" data-nonce="%s">%s</a>',
                $item->ID,
                wp_create_nonce('duplicate_field_' . $item->ID),
                __('Duplicate', 'b2b-sales-kit')
            ),
            'trash' => sprintf(
                '<a href="%s" class="submitdelete">%s</a>',
                get_delete_post_link($item->ID),
                __('Trash', 'b2b-sales-kit')
            )
        ];
        
        $title .= $this->row_actions($actions);
        return $title;
    }



    /**
     * Render field type column
     * 
     * @param object $item Item object
     * @return string Type HTML
     */
    protected function column_field_type($item) {
        $type = get_post_meta($item->ID, '_b2bsk_field_type', true);
        $type_label = $this->get_field_type_label($type);
        return '<span class="b2bsk-field-type">' . esc_html($type_label) . '</span>';
    }

    /**
     * Render group column
     * 
     * @param object $item Item object
     * @return string Group HTML
     */
    protected function column_group($item) {
        if (!$this->group_manager) {
            return '—';
        }
        
        $groups = $this->group_manager->get_field_groups($item->ID);
        if (empty($groups)) {
            return '<span class="b2bsk-ungrouped-indicator">' . __('Ungrouped', 'b2b-sales-kit') . '</span>';
        }
        
        $group_names = array_map(function($group) {
            // Get group metadata like in the Organize view
            $group_icon = get_term_meta($group->term_id, '_b2bsk_group_icon', true) ?: 'dashicons-category';
            $group_color = get_term_meta($group->term_id, '_b2bsk_group_color', true) ?: '#2271b1';
            
            return sprintf(
                '<span class="b2bsk-group-tag" data-group-id="%d">
                    <span class="dashicons b2bsk-group-icon %s" style="color: %s"></span>
                    %s
                </span>',
                $group->term_id,
                esc_attr($group_icon),
                esc_attr($group_color),
                esc_html($group->name)
            );
        }, $groups);
        
        return '<div class="b2bsk-group-tags-container">' . implode('', $group_names) . '</div>';
    }


    /**
     * Render status column
     * 
     * @param object $item Item object
     * @return string Status HTML
     */
    protected function column_status($item) {
        $enabled = get_post_meta($item->ID, '_b2bsk_field_enabled', true) !== 'no';
        $status_class = $enabled ? 'b2bsk-status-enabled' : 'b2bsk-status-disabled';
        $status_text = $enabled ? __('Enabled', 'b2b-sales-kit') : __('Disabled', 'b2b-sales-kit');
        
        return sprintf(
            '<button type="button" class="b2bsk-status-toggle %s" data-field-id="%d" data-nonce="%s" title="%s">%s</button>',
            esc_attr($status_class),
            $item->ID,
            wp_create_nonce('b2bsk_custom_fields_admin'),
            esc_attr__('Click to toggle status', 'b2b-sales-kit'),
            esc_html($status_text)
        );
    }

    /**
     * Render sort order column
     * 
     * @param object $item Item object
     * @return string Order HTML
     */
    protected function column_sort_order($item) {
        // Use the same meta field as Field Groups system
        $order = get_post_meta($item->ID, '_b2bsk_field_sort_order', true);
        $order = $order ? intval($order) : 0;
        $context = get_post_meta($item->ID, '_b2bsk_field_context', true);
        
        return sprintf(
            '<span class="b2bsk-sort-handle" data-field-id="%d" data-context="%s" title="%s">
                <span class="dashicons dashicons-move"></span>
            </span>',
            $item->ID,
            esc_attr($context),
            esc_attr__('Drag to reorder', 'b2b-sales-kit')
        );
    }


    /**
     * Prepare items for display
     */
    public function prepare_items() {
        $this->start_performance_timer('prepare_items');
        
        // Preload data for large datasets
        $this->preload_data();
        
        $columns = $this->get_columns();
        $hidden = get_hidden_columns($this->screen);
        $sortable = $this->get_sortable_columns();
        
        $this->_column_headers = [$columns, $hidden, $sortable];
        
        // Get items based on display mode
        if ($this->display_mode === 'grouped') {
            $this->items = $this->get_grouped_field_data();
        } else {
            $this->items = $this->get_flat_field_data();
        }
        
        // Handle pagination for flat view
        if ($this->display_mode === 'flat') {
            $per_page = $this->get_items_per_page('fields_per_page', 20);
            
            // Use WP_Query data directly for better performance
            $total_items = $this->query_found_posts > 0 ? $this->query_found_posts : $this->get_total_items_count();
            $total_pages = $this->query_max_num_pages > 0 ? $this->query_max_num_pages : ceil($total_items / $per_page);
            
            $this->set_pagination_args([
                'total_items' => $total_items,
                'per_page' => $per_page,
                'total_pages' => $total_pages
            ]);
            
            // Items are already paginated from the database query, no need to slice
        }
        
        $this->end_performance_timer('prepare_items');
        
        // Log performance in debug mode
        $this->log_performance_stats();
    }


    /**
     * Get grouped field data
     * 
     * @return array Grouped field data
     */
    private function get_grouped_field_data() {
        if ($this->grouped_data_cache !== null) {
            return $this->grouped_data_cache;
        }
        
        if (!$this->group_manager) {
            return $this->get_flat_field_data();
        }
        
        $context = $this->search_params['context'] !== 'all' ? $this->search_params['context'] : null;
        $grouped_fields = $this->group_manager->get_grouped_fields_by_context($context);
        
        // Apply search filters to grouped results
        if (!empty($this->search_params['search']) || $this->has_active_filters()) {
            $grouped_fields = $this->filter_grouped_results($grouped_fields);
        }
        
        $this->grouped_data_cache = $grouped_fields;
        return $grouped_fields;
    }

    /**
     * Build query arguments
     * 
     * @return array Query arguments
     */
    private function build_query_args() {
        // Get current page for pagination
        $current_page = $this->get_pagenum();
        $per_page = $this->get_items_per_page('b2bsk_fields_per_page', 20);
        
        $orderby = $this->get_orderby();
        $order = $this->get_order();
        
        $args = [
            'post_type' => 'b2bsk_custom_field',
            'post_status' => ['publish'], // Explicitly use array to be more clear
            'posts_per_page' => $per_page,
            'paged' => $current_page,
            'orderby' => $orderby,
            'order' => $order,
            'meta_query' => ['relation' => 'AND'],
        ];
        
        // Handle different sorting types
        switch ($orderby) {
            case 'menu_order':
                $args['orderby'] = 'meta_value_num';
                $args['meta_key'] = '_b2bsk_field_sort_order';
                $args['order'] = 'ASC'; // Always ASC for sort order
                break;
                
            case 'field_type':
                $args['orderby'] = 'meta_value';
                $args['meta_key'] = '_b2bsk_field_type';
                break;
        }
        
        // Add search
        if (!empty($this->search_params['search'])) {
            $args['s'] = $this->search_params['search'];
        }
        
        // Add context filter
        if ($this->search_params['context'] !== 'all') {
            $args['meta_query'][] = [
                'key' => '_b2bsk_field_context',
                'value' => $this->search_params['context'],
                'compare' => '='
            ];
        }
        
        // Add field type filter
        if ($this->search_params['field_type'] !== 'all') {
            $args['meta_query'][] = [
                'key' => '_b2bsk_field_type',
                'value' => $this->search_params['field_type'],
                'compare' => '='
            ];
        }
        
        // Add status filter
        if ($this->search_params['status'] !== 'all') {
            $enabled_value = $this->search_params['status'] === 'enabled' ? ['yes', ''] : 'no';
            $args['meta_query'][] = [
                'key' => '_b2bsk_field_enabled',
                'value' => $enabled_value,
                'compare' => is_array($enabled_value) ? 'IN' : '='
            ];
        }
        
        // Add required filter
        if ($this->search_params['required'] !== 'all') {
            $args['meta_query'][] = [
                'key' => '_b2bsk_field_required',
                'value' => $this->search_params['required'],
                'compare' => '='
            ];
        }
        
        // Add group filter
        if ($this->search_params['group'] !== 'all' && $this->group_manager) {
            if ($this->search_params['group'] === 'ungrouped') {
                // Get fields not in any group
                $args = $this->add_ungrouped_filter($args);
            } else {
                // Get fields in specific group
                $args['tax_query'] = [
                    [
                        'taxonomy' => 'b2bsk_field_group',
                        'field' => 'term_id',
                        'terms' => intval($this->search_params['group'])
                    ]
                ];
            }
        }
        
        return $args;
    }

    /**
     * Add ungrouped filter to query
     * 
     * @param array $args Query arguments
     * @return array Modified query arguments
     */
    private function add_ungrouped_filter($args) {
        // Get all field IDs that have groups assigned
        $grouped_fields = get_objects_in_term(
            get_terms([
                'taxonomy' => 'b2bsk_field_group',
                'fields' => 'ids'
            ]),
            'b2bsk_field_group'
        );
        
        if (!empty($grouped_fields)) {
            $args['post__not_in'] = $grouped_fields;
        }
        
        return $args;
    }

    /**
     * Get orderby parameter
     * 
     * @return string Orderby value
     */
    private function get_orderby() {
        $orderby = $_REQUEST['orderby'] ?? 'menu_order';
        $allowed = ['title', 'modified', 'menu_order', 'date', 'field_type'];
        return in_array($orderby, $allowed) ? $orderby : 'menu_order';
    }

    /**
     * Get order parameter
     * 
     * @return string Order value
     */
    private function get_order() {
        // Default to ASC for menu_order (drag and drop order), DESC for others
        $orderby = $this->get_orderby();
        $default_order = ($orderby === 'menu_order') ? 'ASC' : 'DESC';
        
        $order = strtoupper($_REQUEST['order'] ?? $default_order);
        return in_array($order, ['ASC', 'DESC']) ? $order : $default_order;
    }

    /**
     * Get total items count for pagination
     * 
     * @return int Total count
     */
    private function get_total_items_count() {
        // Use cached query result from WP_Query instead of separate query
        if ($this->query_found_posts > 0) {
            return $this->query_found_posts;
        }
        
        // Fallback for cases where get_flat_field_data() hasn't been called yet
        $args = $this->build_query_args();
        // Override pagination params for counting
        $args['posts_per_page'] = -1;
        $args['fields'] = 'ids';
        unset($args['paged']); // Remove paged param for count query
        
        $posts = get_posts($args);
        return count($posts);
    }

    /**
     * Check if there are active filters
     * 
     * @return bool Has active filters
     */
    private function has_active_filters() {
        return (
            $this->search_params['context'] !== 'registration' ||
            $this->search_params['group'] !== 'all' ||
            $this->search_params['field_type'] !== 'all' ||
            $this->search_params['status'] !== 'all' ||
            $this->search_params['required'] !== 'all'
        );
    }

    /**
     * Filter grouped results
     * 
     * @param array $grouped_fields Grouped field data
     * @return array Filtered grouped field data
     */
    private function filter_grouped_results($grouped_fields) {
        // This would be implemented to apply search and filters to grouped data
        // For now, return as-is
        return $grouped_fields;
    }

    /**
     * Get field type label
     * 
     * @param string $type Field type
     * @return string Type label
     */
    private function get_field_type_label($type) {
        $labels = [
            'text' => __('Text', 'b2b-sales-kit'),
            'textarea' => __('Textarea', 'b2b-sales-kit'),
            'select' => __('Select', 'b2b-sales-kit'),
            'multiselect' => __('Multi-Select', 'b2b-sales-kit'),
            'radio' => __('Radio', 'b2b-sales-kit'),
            'checkbox' => __('Checkbox', 'b2b-sales-kit'),
            'checkboxes' => __('Checkboxes', 'b2b-sales-kit'),
            'number' => __('Number', 'b2b-sales-kit'),
            'email' => __('Email', 'b2b-sales-kit'),
            'tel' => __('Phone', 'b2b-sales-kit'),
            'url' => __('URL', 'b2b-sales-kit'),
            'date' => __('Date', 'b2b-sales-kit'),
            'time' => __('Time', 'b2b-sales-kit'),
            'file' => __('File', 'b2b-sales-kit'),
            'password' => __('Password', 'b2b-sales-kit'),
            'hidden' => __('Hidden', 'b2b-sales-kit'),
            'address_billing' => __('Billing Address', 'b2b-sales-kit'),
            'address_shipping' => __('Shipping Address', 'b2b-sales-kit'),
            'address_company' => __('Company Address', 'b2b-sales-kit'),
        ];
        
        return $labels[$type] ?? ucfirst(str_replace('_', ' ', $type));
    }

    /**
     * Display table navigation
     * 
     * @param string $which Position
     */
    protected function display_tablenav($which) {
        if ('top' === $which) {
            // Only render search/filters - context tabs and view toggle are now handled by unified admin
            $this->render_search_and_filters_simplified();
        }
        parent::display_tablenav($which);
    }

    /**
     * Render simplified search and filter interface (without context tabs)
     */
    private function render_search_and_filters_simplified() {
        ?>
        <div class="b2bsk-search-filters">
            <div class="b2bsk-search-row">
                <div class="b2bsk-search-input-wrapper">
                    <input type="search" id="b2bsk-field-search" name="s" 
                           value="<?php echo esc_attr($this->search_params['search']); ?>" 
                           placeholder="<?php esc_attr_e('Search fields...', 'b2b-sales-kit'); ?>" 
                           class="b2bsk-field-search-input" />
                    <button type="submit" class="button b2bsk-search-submit">
                        <span class="dashicons dashicons-search"></span>
                        <span class="screen-reader-text"><?php _e('Search', 'b2b-sales-kit'); ?></span>
                    </button>
                </div>

                <!-- Advanced Filters -->
                <div class="b2bsk-quick-filters">
                <!-- Field Group Filter -->
                <select name="field_group" class="b2bsk-filter-select" id="group-filter">
                    <option value="all"><?php _e('All Groups', 'b2b-sales-kit'); ?></option>
                    <option value="ungrouped" <?php selected($this->search_params['group'], 'ungrouped'); ?>>
                        <?php _e('Ungrouped Fields', 'b2b-sales-kit'); ?>
                    </option>
                    <?php if ($this->group_manager && method_exists($this->group_manager, 'get_all_groups')): ?>
                        <?php $groups = $this->group_manager->get_all_groups(); ?>
                        <?php if (is_array($groups)): ?>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?php echo esc_attr($group->term_id); ?>" <?php selected($this->search_params['group'], $group->term_id); ?>>
                                    <?php echo esc_html($group->name); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </select>

                <!-- Field Type Filter -->
                <select name="field_type" class="b2bsk-filter-select" id="type-filter">
                    <option value="all"><?php _e('All Types', 'b2b-sales-kit'); ?></option>
                    <?php foreach ($this->get_field_type_options() as $type => $label): ?>
                        <option value="<?php echo esc_attr($type); ?>" <?php selected($this->search_params['field_type'], $type); ?>>
                            <?php echo esc_html($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <!-- Required Filter -->
                <select name="required" class="b2bsk-filter-select" id="required-filter">
                    <option value="all"><?php _e('All Fields', 'b2b-sales-kit'); ?></option>
                    <option value="yes" <?php selected($this->search_params['required'], 'yes'); ?>><?php _e('Required', 'b2b-sales-kit'); ?></option>
                    <option value="no" <?php selected($this->search_params['required'], 'no'); ?>><?php _e('Optional', 'b2b-sales-kit'); ?></option>
                </select>

                <!-- Status Filter -->
                <select name="status" class="b2bsk-filter-select" id="status-filter">
                    <option value="all"><?php _e('All Status', 'b2b-sales-kit'); ?></option>
                    <option value="enabled" <?php selected($this->search_params['status'], 'enabled'); ?>><?php _e('Enabled', 'b2b-sales-kit'); ?></option>
                    <option value="disabled" <?php selected($this->search_params['status'], 'disabled'); ?>><?php _e('Disabled', 'b2b-sales-kit'); ?></option>
                </select>
                </div>
                
                <div class="b2bsk-filter-actions">
                    <button type="button" class="button b2bsk-clear-filters">
                        <span class="dashicons dashicons-dismiss"></span>
                        <?php _e('Clear', 'b2b-sales-kit'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render search and filter interface (old method - kept for compatibility)
     */
    private function render_search_and_filters() {
        ?>
        <div class="b2bsk-search-filters">
            <!-- Context Filter Tabs -->
            <div class="b2bsk-context-tabs-wrapper">
                    <nav class="b2bsk-context-tabs" role="tablist" aria-label="<?php esc_attr_e('Select field context', 'b2b-sales-kit'); ?>">
                        <?php foreach ($this->contexts as $key => $context): ?>
                            <a href="#" class="b2bsk-context-tab<?php echo ($this->search_params['context'] === $key || ($this->search_params['context'] === 'all' && $key === 'registration')) ? ' active' : ''; ?>" 
                               data-context="<?php echo esc_attr($key); ?>" role="tab"
                               aria-selected="<?php echo ($this->search_params['context'] === $key || ($this->search_params['context'] === 'all' && $key === 'registration')) ? 'true' : 'false'; ?>">
                                <?php
                                // Choose appropriate icon based on context
                                $icon_class = 'dashicons-portfolio';
                                switch ($key) {
                                    case 'registration':
                                        $icon_class = 'dashicons-admin-users';
                                        break;
                                    case 'checkout':
                                        $icon_class = 'dashicons-cart';
                                        break;
                                    case 'quote':
                                        $icon_class = 'dashicons-format-quote';
                                        break;
                                }
                                ?>
                                <span class="dashicons <?php echo esc_attr($icon_class); ?>"></span>
                                <span class="tab-text"><?php echo esc_html($context->get_context_label()); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                    <!-- Hidden input to store the selected context -->
                    <input type="hidden" name="context" id="context-filter" value="<?php echo esc_attr($this->search_params['context'] === 'all' ? 'registration' : $this->search_params['context']); ?>">
                </div>
            
            <div class="b2bsk-search-row">
                <!-- Search Input -->
                <div class="b2bsk-search-input-wrapper">
                    <input type="search" 
                           id="b2bsk-field-search" 
                           name="s" 
                           value="<?php echo esc_attr($this->search_params['search']); ?>"
                           placeholder="<?php _e('Search fields...', 'b2b-sales-kit'); ?>"
                           class="b2bsk-field-search-input">
                    <button type="button" class="b2bsk-search-submit button">
                        <span class="dashicons dashicons-search"></span>
                    </button>
                </div>
            </div>

                <!-- Advanced Filters -->
                <div class="b2bsk-quick-filters">
                    
                    <select name="field_group" id="group-filter" class="b2bsk-filter-select">
                        <option value="all"><?php _e('All Groups', 'b2b-sales-kit'); ?></option>
                        <option value="ungrouped" <?php selected($this->search_params['group'], 'ungrouped'); ?>>
                            <?php _e('Ungrouped Fields', 'b2b-sales-kit'); ?>
                        </option>
                        <?php if ($this->group_manager): ?>
                            <?php foreach ($this->group_manager->get_all_groups() as $group): ?>
                                <option value="<?php echo esc_attr($group->term_id); ?>" <?php selected($this->search_params['group'], $group->term_id); ?>>
                                    <?php echo esc_html($group->name); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    
                    <select name="field_type" id="type-filter" class="b2bsk-filter-select">
                        <option value="all"><?php _e('All Types', 'b2b-sales-kit'); ?></option>
                        <?php foreach ($this->get_field_type_options() as $type => $label): ?>
                            <option value="<?php echo esc_attr($type); ?>" <?php selected($this->search_params['field_type'], $type); ?>>
                                <?php echo esc_html($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <select name="required" id="required-filter" class="b2bsk-filter-select">
                        <option value="all"><?php _e('All Fields', 'b2b-sales-kit'); ?></option>
                        <option value="yes" <?php selected($this->search_params['required'], 'yes'); ?>>
                            <?php _e('Required Only', 'b2b-sales-kit'); ?>
                        </option>
                        <option value="no" <?php selected($this->search_params['required'], 'no'); ?>>
                            <?php _e('Optional Only', 'b2b-sales-kit'); ?>
                        </option>
                    </select>
                    
                    <select name="status" id="status-filter" class="b2bsk-filter-select">
                        <option value="all"><?php _e('All Status', 'b2b-sales-kit'); ?></option>
                        <option value="enabled" <?php selected($this->search_params['status'], 'enabled'); ?>>
                            <?php _e('Enabled Only', 'b2b-sales-kit'); ?>
                        </option>
                        <option value="disabled" <?php selected($this->search_params['status'], 'disabled'); ?>>
                            <?php _e('Disabled Only', 'b2b-sales-kit'); ?>
                        </option>
                    </select>
                </div>
                
                <!-- Filter Actions -->
                <div class="b2bsk-filter-actions">
                    <button type="button" class="b2bsk-clear-filters button">
                        <?php _e('Clear Filters', 'b2b-sales-kit'); ?>
                    </button>
                </div>
            </div>
            
            <!-- Results Info -->
            <div class="b2bsk-results-info" style="display: none;">
                <span class="b2bsk-results-count"></span>
            </div>
        </div>
        <?php
    }

    /**
     * Render view toggle between flat and grouped
     */
    private function render_view_toggle() {
        $flat_active = $this->display_mode === 'flat' ? 'current' : '';
        $grouped_active = $this->display_mode === 'grouped' ? 'current' : '';
        
        ?>
        <div class="b2bsk-view-switch-wrapper">
            <div class="view-switch">
                <a href="#" 
                   class="view-flat <?php echo esc_attr($flat_active); ?>" 
                   data-mode="flat"
                   title="<?php esc_attr_e('Flat view', 'b2b-sales-kit'); ?>">
                    <span class="screen-reader-text"><?php _e('Flat view', 'b2b-sales-kit'); ?></span>
                </a>
                <a href="#" 
                   class="view-grouped <?php echo esc_attr($grouped_active); ?>" 
                   data-mode="grouped"
                   title="<?php esc_attr_e('Grouped view', 'b2b-sales-kit'); ?>">
                    <span class="screen-reader-text"><?php _e('Grouped view', 'b2b-sales-kit'); ?></span>
                </a>
            </div>
        </div>
        <?php
    }

    /**
     * Get field type options for filter
     * 
     * @return array Field type options
     */
    private function get_field_type_options() {
        return [
            'text' => __('Text', 'b2b-sales-kit'),
            'textarea' => __('Textarea', 'b2b-sales-kit'),
            'select' => __('Select', 'b2b-sales-kit'),
            'radio' => __('Radio', 'b2b-sales-kit'),
            'checkbox' => __('Checkbox', 'b2b-sales-kit'),
            'number' => __('Number', 'b2b-sales-kit'),
            'email' => __('Email', 'b2b-sales-kit'),
            'date' => __('Date', 'b2b-sales-kit'),
            'file' => __('File', 'b2b-sales-kit'),
        ];
    }

    /**
     * Display the table rows
     */
    public function display_rows() {
        if ($this->display_mode === 'grouped') {
            $this->display_grouped_rows();
        } else {
            parent::display_rows();
        }
    }

    /**
     * Display grouped rows
     */
    private function display_grouped_rows() {
        $grouped_data = $this->items;
        
        if (empty($grouped_data)) {
            echo '<tr class="no-items"><td class="colspanchange" colspan="' . $this->get_column_count() . '">';
            $this->no_items();
            echo '</td></tr>';
            return;
        }
        
        foreach ($grouped_data as $group_data) {
            $this->display_group_section($group_data);
        }
    }

    /**
     * Display a group section
     * 
     * @param array $group_data Group data
     */
    private function display_group_section($group_data) {
        $group_id = $group_data['group_id'] ?? 'ungrouped';
        $group_name = $group_data['group_name'] ?? __('Ungrouped Fields', 'b2b-sales-kit');
        $fields = $group_data['fields'] ?? [];
        
        if (empty($fields)) {
            return;
        }
        
        // Group header row
        echo '<tr class="b2bsk-group-header" data-group-id="' . esc_attr($group_id) . '">';
        echo '<td colspan="' . $this->get_column_count() . '" class="b2bsk-group-header-cell">';
        echo '<div class="b2bsk-group-header-content">';
        echo '<span class="b2bsk-group-toggle dashicons dashicons-arrow-down-alt2"></span>';
        echo '<strong class="b2bsk-group-name">' . esc_html($group_name) . '</strong>';
        echo '<span class="b2bsk-group-count">(' . count($fields) . ' fields)</span>';
        echo '</div>';
        echo '</td>';
        echo '</tr>';
        
        // Group fields
        echo '<tbody class="b2bsk-group-fields" data-group-id="' . esc_attr($group_id) . '">';
        foreach ($fields as $field) {
            $this->single_row($field);
        }
        echo '</tbody>';
    }

    /**
     * Set display mode
     * 
     * @param string $mode Display mode
     */
    public function set_display_mode($mode) {
        if (in_array($mode, ['flat', 'grouped'])) {
            $this->display_mode = $mode;
            update_user_meta(get_current_user_id(), '_b2bsk_field_list_display_mode', $mode);
        }
    }

    /**
     * Get current display mode
     * 
     * @return string Display mode
     */
    public function get_display_mode() {
        return $this->display_mode;
    }

    /**
     * Start performance monitoring
     * 
     * @param string $operation Operation name
     */
    private function start_performance_timer($operation) {
        $this->performance_stats[$operation] = [
            'start' => microtime(true),
            'memory_start' => memory_get_usage(true)
        ];
    }

    /**
     * End performance monitoring
     * 
     * @param string $operation Operation name
     */
    private function end_performance_timer($operation) {
        if (!isset($this->performance_stats[$operation])) {
            return;
        }
        
        $this->performance_stats[$operation]['end'] = microtime(true);
        $this->performance_stats[$operation]['memory_end'] = memory_get_usage(true);
        $this->performance_stats[$operation]['duration'] = 
            $this->performance_stats[$operation]['end'] - $this->performance_stats[$operation]['start'];
        $this->performance_stats[$operation]['memory_used'] = 
            $this->performance_stats[$operation]['memory_end'] - $this->performance_stats[$operation]['memory_start'];
    }

    /**
     * Get performance statistics
     * 
     * @return array Performance stats
     */
    public function get_performance_stats() {
        return $this->performance_stats;
    }

    /**
     * Get cached query result
     * 
     * @param string $cache_key Cache key
     * @return mixed Cached data or false
     */
    private function get_cached_query($cache_key) {
        // Memory cache first
        if (isset($this->query_cache[$cache_key])) {
            return $this->query_cache[$cache_key];
        }
        
        // WordPress transient cache
        $cached_data = get_transient($cache_key);
        if ($cached_data !== false) {
            // Store in memory cache for subsequent calls
            $this->query_cache[$cache_key] = $cached_data;
            return $cached_data;
        }
        
        return false;
    }

    /**
     * Cache query result
     * 
     * @param string $cache_key Cache key
     * @param mixed $data Data to cache
     * @param int $expiration Cache expiration in seconds
     */
    private function cache_query($cache_key, $data, $expiration = 300) {
        // Store in memory cache
        $this->query_cache[$cache_key] = $data;
        
        // Store in WordPress transient cache
        set_transient($cache_key, $data, $expiration);
    }

    /**
     * Generate cache key for query
     * 
     * @param array $args Query arguments
     * @return string Cache key
     */
    private function generate_cache_key($args) {
        $key_data = [
            'search_params' => $this->search_params,
            'display_mode' => $this->display_mode,
            'user_id' => get_current_user_id(),
            'query_args' => $args
        ];
        
        return 'b2bsk_field_list_' . md5(serialize($key_data));
    }

    /**
     * Optimized get_flat_field_data with caching
     * 
     * @return array Field data
     */
    private function get_flat_field_data() {
        $this->start_performance_timer('flat_query');
        
        $args = $this->build_query_args();
        
        $cache_key = $this->generate_cache_key($args);
        
        // Check cache first
        $cached_result = $this->get_cached_query($cache_key);
        if ($cached_result !== false) {
            // Restore query metadata from cache
            if (is_array($cached_result) && isset($cached_result['posts'])) {
                $this->query_found_posts = $cached_result['found_posts'] ?? 0;
                $this->query_max_num_pages = $cached_result['max_num_pages'] ?? 0;
                $posts = $cached_result['posts'];
            } else {
                // Legacy cache format (just posts array)
                $posts = $cached_result;
            }
            
            $this->end_performance_timer('flat_query');
            return $posts;
        }
        
        // Optimize query for large datasets
        if ($this->is_large_dataset()) {
            $args = $this->optimize_query_for_large_dataset($args);
        }
        
        // Use WP_Query for better performance and pagination support
        $query = new \WP_Query($args);
        $posts = $query->posts;
        
        // Store both posts and total count for pagination
        $result = [
            'posts' => $posts,
            'found_posts' => $query->found_posts,
            'max_num_pages' => $query->max_num_pages
        ];
        
        // Cache the complete result
        $this->cache_query($cache_key, $result);
        
        // Store query metadata for pagination
        $this->query_found_posts = $query->found_posts;
        $this->query_max_num_pages = $query->max_num_pages;
        
        $this->end_performance_timer('flat_query');
        return $posts;
    }

    /**
     * Check if dealing with large dataset
     * 
     * @return bool Is large dataset
     */
    private function is_large_dataset() {
        static $total_fields = null;
        
        if ($total_fields === null) {
            $total_fields = wp_count_posts('b2bsk_custom_field')->publish ?? 0;
        }
        
        return $total_fields > 100; // Consider large if more than 100 fields
    }

    /**
     * Optimize query for large datasets
     * 
     * @param array $args Query arguments
     * @return array Optimized arguments
     */
    private function optimize_query_for_large_dataset($args) {
        // Limit fields returned
        if (!isset($args['fields'])) {
            $args['fields'] = ['ID', 'post_title', 'post_status', 'post_modified', 'menu_order'];
        }
        
        // Use more efficient ordering
        if ($args['orderby'] === 'modified') {
            $args['orderby'] = 'post_modified';
        }
        
        // Optimize meta queries
        if (isset($args['meta_query']) && count($args['meta_query']) > 2) {
            // Use EXISTS queries where possible for better performance
            $args = $this->optimize_meta_queries($args);
        }
        
        return $args;
    }

    /**
     * Optimize meta queries for performance
     * 
     * @param array $args Query arguments
     * @return array Optimized arguments
     */
    private function optimize_meta_queries($args) {
        foreach ($args['meta_query'] as $key => $meta_query) {
            if (is_array($meta_query) && isset($meta_query['key'])) {
                // Convert value comparisons to EXISTS where appropriate
                if ($meta_query['compare'] === '=' && !empty($meta_query['value'])) {
                    $args['meta_query'][$key]['compare'] = 'EXISTS';
                    unset($args['meta_query'][$key]['value']);
                }
            }
        }
        
        return $args;
    }

    /**
     * Preload commonly accessed data
     */
    public function preload_data() {
        if (!$this->is_large_dataset()) {
            return; // Skip preloading for small datasets
        }
        
        $this->start_performance_timer('preload');
        
        // Preload field groups
        if ($this->group_manager) {
            $this->group_manager->get_all_groups();
        }
        
        // Preload common meta values
        $this->preload_meta_values();
        
        $this->end_performance_timer('preload');
    }

    /**
     * Preload commonly accessed meta values
     */
    private function preload_meta_values() {
        global $wpdb;
        
        $meta_keys = [
            '_b2bsk_field_context',
            '_b2bsk_field_type',
            '_b2bsk_field_label',
            '_b2bsk_field_enabled',
            '_b2bsk_field_required'
        ];
        
        $field_ids = get_posts([
            'post_type' => 'b2bsk_custom_field',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids'
        ]);
        
        if (empty($field_ids)) {
            return;
        }
        
        // Batch load meta values
        $placeholders = implode(',', array_fill(0, count($field_ids), '%d'));
        $meta_keys_placeholders = implode(',', array_fill(0, count($meta_keys), '%s'));
        
        $query = "
            SELECT post_id, meta_key, meta_value 
            FROM {$wpdb->postmeta} 
            WHERE post_id IN ($placeholders) 
            AND meta_key IN ($meta_keys_placeholders)
        ";
        
        $params = array_merge($field_ids, $meta_keys);
        $results = $wpdb->get_results($wpdb->prepare($query, $params));
        
        // Cache results in WordPress object cache
        foreach ($results as $result) {
            wp_cache_set($result->post_id . ':' . $result->meta_key, $result->meta_value, 'post_meta');
        }
    }

    /**
     * Clear field list caches
     */
    public function clear_caches() {
        // Clear memory cache
        $this->query_cache = [];
        $this->grouped_data_cache = null;
        
        // Clear transient caches
        global $wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} 
                 WHERE option_name LIKE %s 
                 OR option_name LIKE %s",
                $wpdb->esc_like( '_transient_b2bsk_field_list_' ) . '%',
                $wpdb->esc_like( '_transient_timeout_b2bsk_field_list_' ) . '%'
            )
        );
    }

    /**
     * Log performance statistics for debugging
     */
    public function log_performance_stats() {
        if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG || ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
            return;
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            foreach ( $this->performance_stats as $operation => $stats ) {
                if ( isset( $stats['duration'] ) ) {
                    $total_time   += $stats['duration'];
                    $total_memory += $stats['memory_used'];

                    error_log(
                        sprintf(
                            'B2BSK Field List Performance: %s took %.4fs and used %s memory',
                            $operation,
                            $stats['duration'],
                            size_format( $stats['memory_used'] )
                        )
                    );
                }
            }

            error_log(
                sprintf(
                    'B2BSK Field List Performance: Total time %.4fs, Total memory %s',
                    $total_time,
                    size_format( $total_memory )
                )
            );
        }
    }
}
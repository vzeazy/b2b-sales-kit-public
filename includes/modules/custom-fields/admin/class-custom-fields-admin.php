<?php
/**
 * Custom Fields Admin Interface
 * 
 * Unified admin interface for managing custom fields across all contexts
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Admin
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Custom Fields Admin Class
 * 
 * Manages the admin interface for unified custom fields
 */
class B2BSK_Custom_Fields_Admin {

    /**
     * Registered contexts
     * @var array
     */
    private $contexts;

    /**
     * List table instance
     * @var B2BSK_Field_List_Table
     */
    private $list_table;

    /**
     * Metaboxes handler
     * @var B2BSK_Field_Metaboxes
     */
    private $metaboxes;

    /**
     * Bulk actions handler
     * @var B2BSK_Field_Bulk_Actions
     */
    private $bulk_actions;

    /**
     * Templates handler
     * @var B2BSK_Field_Templates
     */
    private $templates;

    /**
     * Group management handler
     * @var B2BSK_Group_Management_Admin
     */
    private $group_management;

    /**
     * Migration handler
     * @var B2BSK_Migration_Admin
     */
    private $migration;

    /**
     * Role-field mapper
     * @var B2BSK_Role_Field_Mapper
     */
    private $role_mapper;

    /**
     * Constructor
     * 
     * @param array $contexts Registered contexts
     */
    public function __construct($contexts) {
        $this->contexts = $contexts;
    }

    /**
     * Initialize admin interface
     */
    public function init() {
        // Only initialize if we're actually in admin context and all admin functions are loaded
        if (!is_admin() || !function_exists('get_current_screen')) {
            return;
        }

        // Ensure screen functions are available before any list table is instantiated
        if (!function_exists('\\convert_to_screen')) {
            require_once ABSPATH . 'wp-admin/includes/screen.php';
        }
        
        // Include role field mapper class
        require_once plugin_dir_path(__FILE__) . 'class-role-field-mapper.php';

        // Initialize components
        $this->list_table = new B2BSK_Field_List_Table($this->contexts);
        $this->metaboxes = new B2BSK_Field_Metaboxes($this->contexts);
        $this->bulk_actions = new B2BSK_Field_Bulk_Actions($this->contexts);
        $this->templates = new B2BSK_Field_Templates($this->contexts);
        $this->group_management = new B2BSK_Group_Management_Admin();
        $this->migration = new B2BSK_Migration_Admin();
        $this->role_mapper = new B2BSK_Role_Field_Mapper();

        // Initialize components
        $this->metaboxes->init();
        $this->bulk_actions->init();
        $this->role_mapper->init();
        $this->templates->init();
        $this->group_management->init(); // Initialize AJAX handlers and scripts
        $this->migration->init();

        // Admin hooks (menu is registered at module level)
        // add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        add_action('admin_init', [$this, 'handle_admin_actions']);

        // Post type customizations
        add_filter('manage_b2bsk_custom_field_posts_columns', [$this, 'customize_columns']);
        add_action('manage_b2bsk_custom_field_posts_custom_column', [$this, 'render_custom_columns'], 10, 2);
        add_filter('manage_edit-b2bsk_custom_field_sortable_columns', [$this, 'make_columns_sortable']);

        // Custom post states
        add_filter('display_post_states', [$this, 'add_custom_post_states'], 10, 2);

        // Admin notices
        add_action('admin_notices', [$this, 'display_admin_notices']);
        
        // Add template button to list table
        add_action('manage_posts_extra_tablenav', [$this, 'add_template_button']);

        // AJAX handlers
        add_action('wp_ajax_b2bsk_reorder_custom_fields', [$this, 'handle_field_reorder']);
        add_action('wp_ajax_b2bsk_duplicate_field', [$this, 'handle_field_duplication']);
        add_action('wp_ajax_b2bsk_toggle_field_status', [$this, 'handle_field_toggle']);
        add_action('wp_ajax_b2bsk_field_search', [$this, 'handle_field_search']);
        add_action('wp_ajax_b2bsk_switch_view_mode', [$this, 'handle_view_mode_switch']);
        add_action('wp_ajax_b2bsk_load_field_list', [$this, 'handle_load_field_list']);
        
        // Template AJAX handlers are registered by the templates class during init()
    }

    /**
     * Add admin menu items
     */
    public function add_admin_menu() {
        // Add to B2B Sales Kit menu
        add_submenu_page(
            'b2b-sales-kit',
            __('Custom Fields', 'b2b-sales-kit'),
            __('Custom Fields', 'b2b-sales-kit'),
            'manage_woocommerce',
            'edit.php?post_type=b2bsk_custom_field'
        );

        // Add context-specific quick access
        $context_counts = $this->get_context_counts();

        foreach ($this->contexts as $context_key => $context) {
            $count = $context_counts[$context_key] ?? 0;
            $menu_title = sprintf('%s (%d)', $context->get_context_label(), $count);

            add_submenu_page(
                null, // Hidden from menu
                $context->get_context_label() . ' Fields',
                $menu_title,
                'manage_woocommerce',
                'edit.php?post_type=b2bsk_custom_field&context=' . $context_key
            );
        }
    }

    /**
     * Enqueue admin scripts and styles
     * 
     * @param string $hook Current admin page hook
     */
    public function enqueue_admin_scripts($hook) {
        $custom_field_pages = [
            'edit.php',
            'post.php',
            'post-new.php'
        ];

        $is_custom_field_page = (
            in_array($hook, $custom_field_pages) && 
            (($_GET['post_type'] ?? '') === 'b2bsk_custom_field' || 
             (get_post_type() === 'b2bsk_custom_field'))
        );

        if (!$is_custom_field_page) {
            return;
        }

        // Enqueue main admin CSS
        wp_enqueue_style(
            'b2bsk-custom-fields-admin',
            $this->get_asset_url('css/admin-custom-fields.css'),
            ['wp-admin'],
            $this->get_version()
        );

        // Enhanced field list styles now use unified CSS
        if ($hook === 'edit.php') {
            wp_enqueue_style(
                'b2bsk-admin-field-list',
                $this->get_asset_url('css/admin-unified-fields.css'),
                ['b2bsk-custom-fields-admin'],
                $this->get_version()
            );
        }

        // Enqueue main admin JS
        wp_enqueue_script(
            'b2bsk-custom-fields-admin',
            $this->get_asset_url('js/admin-custom-fields.js'),
            ['jquery', 'jquery-ui-sortable', 'wp-util'],
            $this->get_version(),
            true
        );

        // Context switcher
        wp_enqueue_script(
            'b2bsk-context-switcher',
            $this->get_asset_url('js/context-switcher.js'),
            ['jquery'],
            $this->get_version(),
            true
        );

        // Field reordering and enhanced list functionality
        if ($hook === 'edit.php') {
            wp_enqueue_script(
                'b2bsk-field-reordering',
                $this->get_asset_url('js/field-reordering.js'),
                ['jquery', 'jquery-ui-sortable'],
                $this->get_version(),
                true
            );
            
            // Enhanced field list with AJAX search and filtering
            wp_enqueue_script(
                'b2bsk-admin-field-list',
                $this->get_asset_url('js/admin-field-list.js'),
                ['jquery', 'wp-util'],
                $this->get_version(),
                true
            );
        }

        // Metabox scripts (for post edit pages)
        if (in_array($hook, ['post.php', 'post-new.php'])) {
            wp_enqueue_script(
                'b2bsk-admin-metabox',
                $this->get_asset_url('js/admin-metabox.js'),
                ['jquery'],
                $this->get_version(),
                true
            );
        }

        // Localize scripts
        wp_localize_script('b2bsk-custom-fields-admin', 'b2bskCustomFields', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2bsk_custom_fields_admin'),
            'contexts' => $this->get_context_data(),
            'strings' => [
                'confirmDelete' => __('Are you sure you want to delete this field?', 'b2b-sales-kit'),
                'confirmBulkDelete' => __('Are you sure you want to delete the selected fields?', 'b2b-sales-kit'),
                'fieldUpdated' => __('Field updated successfully.', 'b2b-sales-kit'),
                'reorderSuccess' => __('Fields reordered successfully.', 'b2b-sales-kit'),
                'reorderError' => __('Failed to reorder fields.', 'b2b-sales-kit'),
                'duplicateSuccess' => __('Field duplicated successfully.', 'b2b-sales-kit'),
                'duplicateError' => __('Failed to duplicate field.', 'b2b-sales-kit'),
                'savingChanges' => __('Saving changes...', 'b2b-sales-kit'),
                'loading' => __('Loading...', 'b2b-sales-kit'),
                'createFromTemplate' => __('Create Fields from Template', 'b2b-sales-kit'),
                'selectContext' => __('Select Context', 'b2b-sales-kit'),
                'creatingFields' => __('Creating fields...', 'b2b-sales-kit'),
            ],
        ]);
        
        // Localize template scripts
        wp_localize_script('b2bsk-custom-fields-admin', 'b2bskFieldTemplates', [
            'nonce' => wp_create_nonce('b2bsk_field_templates'),
        ]);
    }

    /**
     * Handle admin actions
     */
    public function handle_admin_actions() {
        if (!isset($_GET['post_type']) || $_GET['post_type'] !== 'b2bsk_custom_field') {
            return;
        }

        // Handle context filtering
        if (isset($_GET['context'])) {
            $context = sanitize_text_field($_GET['context']);
            if (array_key_exists($context, $this->contexts)) {
                add_filter('pre_get_posts', [$this, 'filter_by_context']);
            }
        }

        // Handle bulk template creation
        if (isset($_POST['create_from_template']) && wp_verify_nonce($_POST['_wpnonce'], 'bulk-posts')) {
            $this->handle_bulk_template_creation();
        }
    }

    /**
     * Filter posts by context
     * 
     * @param WP_Query $query Query object
     */
    public function filter_by_context($query) {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }

        $context = sanitize_text_field($_GET['context']);
        
        $query->set('meta_query', [
            [
                'key' => '_b2bsk_field_context',
                'value' => $context,
                'compare' => '='
            ]
        ]);
    }

    /**
     * Customize list table columns
     * 
     * @param array $columns Default columns
     * @return array Modified columns
     */
    public function customize_columns($columns) {
        // Remove default date column
        unset($columns['date']);

        // Add custom columns after title
        $new_columns = [];
        foreach ($columns as $key => $label) {
            $new_columns[$key] = $label;
            
            if ($key === 'title') {
                $new_columns['field_label'] = __('Display Label', 'b2b-sales-kit');
                $new_columns['context'] = __('Context', 'b2b-sales-kit');
                $new_columns['field_type'] = __('Type', 'b2b-sales-kit');
                $new_columns['visibility'] = __('Visibility', 'b2b-sales-kit');
                $new_columns['required'] = __('Required', 'b2b-sales-kit');
                $new_columns['status'] = __('Status', 'b2b-sales-kit');
                $new_columns['sort_order'] = __('Order', 'b2b-sales-kit');
            }
        }

        $new_columns['date'] = __('Date', 'b2b-sales-kit');

        return $new_columns;
    }

    /**
     * Render custom columns
     * 
     * @param string $column Column name
     * @param int $post_id Post ID
     */
    public function render_custom_columns($column, $post_id) {
        switch ($column) {
            case 'field_label':
                $label = get_post_meta($post_id, '_b2bsk_field_label', true);
                echo esc_html($label ?: get_the_title($post_id));
                break;

            case 'context':
                $context_key = get_post_meta($post_id, '_b2bsk_field_context', true);
                $context = $this->contexts[$context_key] ?? null;
                
                if ($context) {
                    $badge_class = 'b2bsk-context-badge b2bsk-context-' . $context_key;
                    printf(
                        '<span class="%s">%s</span>',
                        esc_attr($badge_class),
                        esc_html($context->get_context_label())
                    );
                } else {
                    echo '<span class="b2bsk-context-invalid">Invalid Context</span>';
                }
                break;

            case 'field_type':
                $type = get_post_meta($post_id, '_b2bsk_field_type', true);
                $type_label = $this->get_field_type_label($type);
                echo '<span class="b2bsk-field-type">' . esc_html($type_label) . '</span>';
                break;

            case 'visibility':
                $settings = json_decode(get_post_meta($post_id, '_b2bsk_field_settings', true) ?: '{}', true);
                $visibility = $settings['visibility'] ?? ['user_types' => ['all']];
                echo $this->render_visibility_badge($visibility);
                break;

            case 'required':
                $required = get_post_meta($post_id, '_b2bsk_field_required', true) === 'yes';
                if ($required) {
                    echo '<span class="dashicons dashicons-yes b2bsk-required-icon" title="' . esc_attr__('Required', 'b2b-sales-kit') . '"></span>';
                } else {
                    echo '<span class="dashicons dashicons-minus b2bsk-optional-icon" title="' . esc_attr__('Optional', 'b2b-sales-kit') . '"></span>';
                }
                break;

            case 'status':
                $enabled = get_post_meta($post_id, '_b2bsk_field_enabled', true) !== 'no';
                $status_class = $enabled ? 'b2bsk-status-enabled' : 'b2bsk-status-disabled';
                $status_text = $enabled ? __('Enabled', 'b2b-sales-kit') : __('Disabled', 'b2b-sales-kit');
                
                printf(
                    '<button class="b2bsk-status-toggle %s" data-field-id="%d" data-nonce="%s" title="%s">%s</button>',
                    esc_attr($status_class),
                    $post_id,
                    wp_create_nonce('toggle_field_status_' . $post_id),
                    esc_attr__('Click to toggle status', 'b2b-sales-kit'),
                    esc_html($status_text)
                );
                break;

            case 'sort_order':
                $order = get_post($post_id)->menu_order;
                $context = get_post_meta($post_id, '_b2bsk_field_context', true);
                
                printf(
                    '<span class="b2bsk-sort-handle" data-field-id="%d" data-context="%s" title="%s">
                        <span class="dashicons dashicons-sort"></span>
                        <span class="b2bsk-order-number">%d</span>
                    </span>',
                    $post_id,
                    esc_attr($context),
                    esc_attr__('Drag to reorder', 'b2b-sales-kit'),
                    $order
                );
                break;
        }
    }

    /**
     * Make columns sortable
     * 
     * @param array $sortable_columns Sortable columns
     * @return array Modified sortable columns
     */
    public function make_columns_sortable($sortable_columns) {
        $sortable_columns['context'] = 'context';
        $sortable_columns['field_type'] = 'field_type';
        $sortable_columns['required'] = 'required';
        $sortable_columns['status'] = 'status';
        $sortable_columns['sort_order'] = 'menu_order';

        return $sortable_columns;
    }

    /**
     * Add custom post states
     * 
     * @param array $post_states Post states
     * @param WP_Post $post Post object
     * @return array Modified post states
     */
    public function add_custom_post_states($post_states, $post) {
        if ($post->post_type !== 'b2bsk_custom_field') {
            return $post_states;
        }

        $enabled = get_post_meta($post->ID, '_b2bsk_field_enabled', true) !== 'no';
        $required = get_post_meta($post->ID, '_b2bsk_field_required', true) === 'yes';

        if (!$enabled) {
            $post_states['disabled'] = __('Disabled', 'b2b-sales-kit');
        }

        if ($required) {
            $post_states['required'] = __('Required', 'b2b-sales-kit');
        }

        return $post_states;
    }

    /**
     * Display admin notices
     */
    public function display_admin_notices() {
        if (!isset($_GET['post_type']) || $_GET['post_type'] !== 'b2bsk_custom_field') {
            return;
        }

        // Check if migration is needed
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module && method_exists($custom_fields_module, 'needs_migration') && $custom_fields_module->needs_migration()) {
                $this->display_migration_notice();
            }
        }

        // Display success/error messages
        if (isset($_GET['message'])) {
            $this->display_message_notice($_GET['message']);
        }
    }

    /**
     * Display migration notice
     */
    private function display_migration_notice() {
        $migration_url = add_query_arg([
            'page' => 'b2bsk_field_migration',
        ], admin_url('admin.php'));

        printf(
            '<div class="notice notice-warning is-dismissible">
                <p>
                    <strong>%s</strong><br>
                    %s
                    <a href="%s" class="button button-primary">%s</a>
                </p>
            </div>',
            esc_html__('Migration Required', 'b2b-sales-kit'),
            esc_html__('Your existing checkout fields, registration fields, and quote fields need to be migrated to the new unified system.', 'b2b-sales-kit'),
            esc_url($migration_url),
            esc_html__('Start Migration', 'b2b-sales-kit')
        );
    }

    /**
     * Handle field reordering via AJAX
     */
    public function handle_field_reorder() {
        check_ajax_referer('b2bsk_custom_fields_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'b2b-sales-kit')]);
        }
        
        $field_order = $_POST['field_order'] ?? [];
        $context = sanitize_text_field($_POST['context'] ?? 'all');
        
        if (empty($field_order) || !is_array($field_order)) {
            wp_send_json_error(['message' => __('Invalid field order data.', 'b2b-sales-kit')]);
        }
        
        // Get field manager
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $field_manager = $custom_fields_module->get_field_manager();
                $updated_count = $field_manager->bulk_update_order($field_order, $context !== 'all' ? $context : null);
                
                wp_send_json_success([
                    'message' => sprintf(__('Updated order for %d fields.', 'b2b-sales-kit'), $updated_count),
                    'updated_count' => $updated_count,
                ]);
            }
        }
        
        wp_send_json_error(['message' => __('Field manager not available.', 'b2b-sales-kit')]);
    }

    /**
     * Handle field duplication via AJAX
     */
    public function handle_field_duplication() {
        check_ajax_referer('b2bsk_custom_fields_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'b2b-sales-kit')]);
        }
        
        $field_id = intval($_POST['field_id'] ?? 0);
        $target_context = sanitize_text_field($_POST['target_context'] ?? '');
        
        if (!$field_id) {
            wp_send_json_error(['message' => __('Invalid field ID.', 'b2b-sales-kit')]);
        }
        
        try {
            $field = new \B2BSalesKit\Modules\CustomFields\Core\B2BSK_Custom_Field($field_id);
            $new_field_id = $field->clone_to_context($target_context, ['title' => $field->get_title() . ' (Copy)']);
            
            if (is_wp_error($new_field_id)) {
                wp_send_json_error(['message' => $new_field_id->get_error_message()]);
            }
            
            wp_send_json_success([
                'message' => __('Field duplicated successfully.', 'b2b-sales-kit'),
                'new_field_id' => $new_field_id,
                'edit_url' => admin_url("post.php?post={$new_field_id}&action=edit"),
            ]);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    /**
     * Handle field status toggle via AJAX
     */
    public function handle_field_toggle() {
        $field_id = intval($_POST['field_id'] ?? 0);
        
        if (!$field_id || !wp_verify_nonce($_POST['nonce'], 'toggle_field_status_' . $field_id)) {
            wp_send_json_error(['message' => __('Invalid request.', 'b2b-sales-kit')]);
        }
        
        if (!current_user_can('edit_post', $field_id)) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'b2b-sales-kit')]);
        }
        
        $current_status = get_post_meta($field_id, '_b2bsk_field_enabled', true);
        $new_status = ($current_status === 'no') ? 'yes' : 'no';
        
        update_post_meta($field_id, '_b2bsk_field_enabled', $new_status);
        
        wp_send_json_success([
            'new_status' => $new_status,
            'status_text' => ($new_status === 'yes') ? __('Enabled', 'b2b-sales-kit') : __('Disabled', 'b2b-sales-kit'),
            'status_class' => ($new_status === 'yes') ? 'b2bsk-status-enabled' : 'b2bsk-status-disabled',
        ]);
    }

    

    /**
     * Add template button to list table
     * 
     * @param string $which Position ('top' or 'bottom')
     */
    public function add_template_button($which) {
        $screen = get_current_screen();
        
        if (!$screen || $screen->post_type !== 'b2bsk_custom_field' || $which !== 'top') {
            return;
        }
        
        echo '<div class="alignleft actions">';
        echo '<button type="button" class="button b2bsk-create-from-template">';
        echo '<span class="dashicons dashicons-admin-page" style="margin-top: 3px;"></span> ';
        echo esc_html__('Create from Template', 'b2b-sales-kit');
        echo '</button>';
        echo '</div>';
    }

    /**
     * Handle bulk template creation
     */
    private function handle_bulk_template_creation() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions.', 'b2b-sales-kit'));
        }
        
        $template_id = sanitize_text_field($_POST['template_id'] ?? '');
        $context = sanitize_text_field($_POST['template_context'] ?? '');
        
        if (empty($template_id) || empty($context)) {
            wp_redirect(add_query_arg(['message' => 'template_error'], wp_get_referer()));
            exit;
        }
        
        // Create fields from template
        $result = $this->templates->create_from_template($template_id, $context);
        
        if (is_wp_error($result)) {
            wp_redirect(add_query_arg(['message' => 'template_error'], wp_get_referer()));
        } else {
            wp_redirect(add_query_arg(['message' => 'template_success'], wp_get_referer()));
        }
        
        exit;
    }

    /**
     * Display message notice
     * 
     * @param string $message Message code
     */
    private function display_message_notice($message) {
        $messages = [
            'template_success' => [
                'type' => 'success',
                'text' => __('Fields created from template successfully.', 'b2b-sales-kit'),
            ],
            'template_error' => [
                'type' => 'error',
                'text' => __('Failed to create fields from template.', 'b2b-sales-kit'),
            ],
            'reorder_success' => [
                'type' => 'success',
                'text' => __('Fields reordered successfully.', 'b2b-sales-kit'),
            ],
            'reorder_error' => [
                'type' => 'error',
                'text' => __('Failed to reorder fields.', 'b2b-sales-kit'),
            ],
        ];
        
        $notice = $messages[$message] ?? null;
        
        if ($notice) {
            printf(
                '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
                esc_attr($notice['type']),
                esc_html($notice['text'])
            );
        }
    }

    /**
     * Get asset URL
     * 
     * @param string $asset Asset path
     * @return string Asset URL
     */
    private function get_asset_url($asset) {
        return plugin_dir_url(__FILE__) . '../assets/' . $asset;
    }

    /**
     * Get plugin version
     * 
     * @return string Version
     */
    private function get_version() {
        return defined('B2B_SALES_KIT_VERSION') ? B2B_SALES_KIT_VERSION : '1.0.0';
    }

    /**
     * Get context data for JavaScript
     * 
     * @return array Context data
     */
    private function get_context_data() {
        $context_data = [];
        
        foreach ($this->contexts as $key => $context) {
            $context_data[$key] = [
                'name' => $context->get_context_name(),
                'label' => $context->get_context_label(),
                'supported_types' => $context->get_supported_field_types(),
            ];
        }
        
        return $context_data;
    }

    /**
     * Get context counts
     * 
     * @return array Context counts
     */
    private function get_context_counts() {
        $counts = [];
        
        foreach ($this->contexts as $context_key => $context) {
            $count = get_posts([
                'post_type' => 'b2bsk_custom_field',
                'post_status' => ['publish', 'draft'],
                'meta_query' => [
                    [
                        'key' => '_b2bsk_field_context',
                        'value' => $context_key,
                        'compare' => '='
                    ]
                ],
                'fields' => 'ids',
            ]);
            
            $counts[$context_key] = count($count);
        }
        
        return $counts;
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
     * Render visibility badge
     * 
     * @param array $visibility Visibility settings
     * @return string HTML badge
     */
    private function render_visibility_badge($visibility) {
        $user_types = $visibility['user_types'] ?? ['all'];
        
        if (in_array('all', $user_types)) {
            return '<span class="b2bsk-visibility-badge b2bsk-visibility-all">' . __('All Users', 'b2b-sales-kit') . '</span>';
        }
        
        if (in_array('b2b', $user_types)) {
            return '<span class="b2bsk-visibility-badge b2bsk-visibility-b2b">' . __('B2B Users', 'b2b-sales-kit') . '</span>';
        }
        
        if (in_array('guest', $user_types)) {
            return '<span class="b2bsk-visibility-badge b2bsk-visibility-guest">' . __('Guests Only', 'b2b-sales-kit') . '</span>';
        }
        
        return '<span class="b2bsk-visibility-badge b2bsk-visibility-custom">' . __('Custom', 'b2b-sales-kit') . '</span>';
    }

    /**
     * Handle test AJAX request
     */
    public function handle_test_ajax() {
        error_log('B2BSK: Test AJAX handler called');
        wp_send_json_success([
            'message' => 'AJAX is working!',
            'templates_exists' => $this->templates ? 'yes' : 'no',
            'has_method' => ($this->templates && method_exists($this->templates, 'handle_get_templates')) ? 'yes' : 'no'
        ]);
    }

    /**
     * Handle field search via AJAX
     */
    public function handle_field_search() {
        check_ajax_referer('b2bsk_custom_fields_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'b2b-sales-kit')]);
        }
        
        $search_query = sanitize_text_field($_POST['query'] ?? '');
        $filters = json_decode(stripslashes($_POST['filters'] ?? '{}'), true);
        
        // Prepare search parameters
        $_REQUEST['s'] = $search_query;
        $_REQUEST['context'] = $filters['context'] ?? 'all';
        $_REQUEST['field_group'] = $filters['group'] ?? 'all';
        $_REQUEST['field_type'] = $filters['field_type'] ?? 'all';
        $_REQUEST['status'] = $filters['status'] ?? 'all';
        $_REQUEST['required'] = $filters['required'] ?? 'all';
        
        // Create new list table instance with current search
        $list_table = new B2BSK_Field_List_Table($this->contexts);
        $list_table->prepare_items();
        
        // Capture the table output
        ob_start();
        $list_table->display();
        $table_html = ob_get_clean();
        
        // Get search suggestions
        $suggestions = $this->generate_search_suggestions($search_query);
        
        wp_send_json_success([
            'html' => $table_html,
            'total' => count($list_table->items),
            'suggestions' => $suggestions,
            'query' => $search_query,
            'filters' => $filters
        ]);
    }

    /**
     * Handle view mode switch via AJAX
     */
    public function handle_view_mode_switch() {
        check_ajax_referer('b2bsk_custom_fields_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'b2b-sales-kit')]);
        }
        
        $mode = sanitize_text_field($_POST['mode'] ?? 'flat');
        
        if (!in_array($mode, ['flat', 'grouped'])) {
            wp_send_json_error(['message' => __('Invalid view mode.', 'b2b-sales-kit')]);
        }
        
        // Update user preference
        update_user_meta(get_current_user_id(), '_b2bsk_field_list_display_mode', $mode);
        
        // Return updated table HTML
        $this->handle_load_field_list();
    }

    /**
     * Handle loading field list via AJAX
     */
    public function handle_load_field_list() {
        check_ajax_referer('b2bsk_custom_fields_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'b2b-sales-kit')]);
        }
        
        // Get current filters from request
        $filters = json_decode(stripslashes($_POST['filters'] ?? '{}'), true);
        
        // Set request parameters for list table
        $_REQUEST['s'] = $filters['search'] ?? '';
        $_REQUEST['context'] = $filters['context'] ?? 'all';
        $_REQUEST['field_group'] = $filters['group'] ?? 'all';
        $_REQUEST['field_type'] = $filters['field_type'] ?? 'all';
        $_REQUEST['status'] = $filters['status'] ?? 'all';
        $_REQUEST['required'] = $filters['required'] ?? 'all';
        
        // Create new list table instance
        $list_table = new B2BSK_Field_List_Table($this->contexts);
        $list_table->prepare_items();
        
        // Capture the table output
        ob_start();
        $list_table->display();
        $table_html = ob_get_clean();
        
        wp_send_json_success([
            'html' => $table_html,
            'total' => count($list_table->items),
            'display_mode' => $list_table->get_display_mode(),
            'filters' => $filters
        ]);
    }

    /**
     * Generate search suggestions
     * 
     * @param string $query Search query
     * @return array Suggestions
     */
    private function generate_search_suggestions($query) {
        if (empty($query) || strlen($query) < 2) {
            return [];
        }
        
        $suggestions = [];
        
        // Get field names that match
        $fields = get_posts([
            'post_type' => 'b2bsk_custom_field',
            'post_status' => 'publish',
            's' => $query,
            'posts_per_page' => 5,
            'fields' => ['ID', 'post_title']
        ]);
        
        foreach ($fields as $field) {
            $suggestions[] = [
                'type' => 'field_name',
                'text' => $field->post_title,
                'label' => sprintf(__('Field: %s', 'b2b-sales-kit'), $field->post_title)
            ];
        }
        
        // Get matching field labels
        global $wpdb;
        $label_results = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT meta_value 
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
             WHERE p.post_type = 'b2bsk_custom_field' 
             AND p.post_status = 'publish'
             AND pm.meta_key = '_b2bsk_field_label' 
             AND pm.meta_value LIKE %s
             LIMIT 5",
            '%' . $wpdb->esc_like($query) . '%'
        ));
        
        foreach ($label_results as $result) {
            $suggestions[] = [
                'type' => 'field_label',
                'text' => $result->meta_value,
                'label' => sprintf(__('Label: %s', 'b2b-sales-kit'), $result->meta_value)
            ];
        }
        
        return array_slice($suggestions, 0, 8); // Limit to 8 suggestions
    }

    /**
     * Get group management admin instance
     * 
     * @return B2BSK_Group_Management_Admin|null
     */
    public function get_group_management() {
        return $this->group_management;
    }

    /**
     * Get migration admin instance
     * 
     * @return B2BSK_Migration_Admin|null
     */
    public function get_migration() {
        return $this->migration;
    }
}
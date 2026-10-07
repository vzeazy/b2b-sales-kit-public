<?php
/**
 * Organize Admin Interface
 *
 * Provides a streamlined drag-and-drop interface for organizing custom fields 
 * into groups while maintaining full compatibility with the existing unified interface system.
 *
 * @package B2BSalesKit\Modules\CustomFields\Admin
 * @since 1.8.0
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Organize Admin Class
 *
 * Manages the organize tab functionality including drag-and-drop field organization,
 * batch operations, and seamless integration with the unified admin system.
 */
class B2BSK_Organize_Admin {
    
    /**
     * Group manager instance
     *
     * @var mixed
     */
    private $group_manager;
    
    /**
     * Field manager instance
     *
     * @var mixed
     */
    private $field_manager;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->init_managers();
        
        // AJAX handlers - reuse existing proven endpoints where possible
        add_action('wp_ajax_b2bsk_batch_organize_fields', [$this, 'ajax_batch_organize_fields']);
        
        // Add AJAX handler for group reordering
        add_action('wp_ajax_b2bsk_update_group_order', [$this, 'ajax_update_group_order']);
        
        // Hook into admin enqueue to add organize-specific assets
        add_action('admin_enqueue_scripts', [$this, 'maybe_enqueue_organize_assets']);
    }
    
    /**
     * Initialize managers
     */
    private function init_managers() {
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $this->group_manager = $custom_fields_module->get_group_manager();
                $this->field_manager = $custom_fields_module->get_field_manager();
            }
        }
    }
    
    /**
     * Check if organize assets should be enqueued
     *
     * @param string $hook Current admin page hook
     */
    public function maybe_enqueue_organize_assets($hook) {
        // Debug: Always enqueue on our custom fields page for now
        $valid_hooks = [
            'b2b-sales-kit_page_b2bsk-custom-fields',
            'admin_page_b2bsk-custom-fields',
            'sales-kit_page_b2bsk-custom-fields'
        ];
        
        // Check if we're on the custom fields page
        $on_custom_fields_page = false;
        foreach ($valid_hooks as $valid_hook) {
            if ($hook === $valid_hook) {
                $on_custom_fields_page = true;
                break;
            }
        }
        
        // Also check URL parameters as fallback
        if (!$on_custom_fields_page && isset($_GET['page']) && $_GET['page'] === 'b2bsk-custom-fields') {
            $on_custom_fields_page = true;
        }
        
        if (!$on_custom_fields_page) {
            return;
        }
        
        // Only on organize tab
        $current_tab = sanitize_key($_GET['tab'] ?? 'organize');
        if ($current_tab !== 'organize') {
            return;
        }
        
        $this->enqueue_organize_assets();
    }
    
    /**
     * Enqueue organize-specific assets
     */
    private function enqueue_organize_assets() {
        $asset_url = B2B_SALES_KIT_URL . 'includes/modules/custom-fields/assets/';
        $version = B2B_SALES_KIT_VERSION;
        
        // Ensure jQuery UI sortable is loaded
        wp_enqueue_script('jquery-ui-sortable');
        
        // Organize JavaScript - group management assets now loaded globally
        wp_enqueue_script(
            'b2bsk-admin-organize',
            $asset_url . 'js/admin-organize.js',
            ['jquery', 'jquery-ui-sortable', 'b2bsk-admin-group-management'],
            $version,
            true
        );
        
        // Organize CSS
        wp_enqueue_style(
            'b2bsk-admin-organize',
            $asset_url . 'css/admin-organize.css',
            ['b2bsk-unified-fields', 'b2bsk-admin-group-management'],
            $version
        );
        
        // Localize organize script (group management localization now handled globally)
        wp_localize_script('b2bsk-admin-organize', 'b2bskOrganize', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2bsk_organize'),
            'groupManagementNonce' => wp_create_nonce('b2bsk_group_management'),
            'strings' => [
                'organizing' => __('Organizing fields...', 'b2b-sales-kit'),
                'organized' => __('Fields organized successfully', 'b2b-sales-kit'),
                'error' => __('Error organizing fields', 'b2b-sales-kit'),
                'confirmDelete' => __('Are you sure you want to delete this group?', 'b2b-sales-kit'),
                'noFields' => __('No fields to organize', 'b2b-sales-kit'),
                'emptyGroup' => __('This group is empty', 'b2b-sales-kit'),
            ],
        ]);
    }
    
    /**
     * Render the organize tab content
     *
     * @param string $context Current context (registration, checkout, quote)
     * @param array $filters Applied filters
     */
    public function render_organize_tab($context = 'registration', $filters = []) {
        // Ensure managers are available
        if (!$this->group_manager || !$this->field_manager) {
            echo '<div class="notice notice-error"><p>' . __('Field managers not available.', 'b2b-sales-kit') . '</p></div>';
            return;
        }
        
        // Get data for current context and filters
        $groups = $this->get_groups_for_context($context);
        $ungrouped_fields = $this->get_ungrouped_fields($context, $filters);
        
        // Add fields to groups and apply filters
        foreach ($groups as $group) {
            $group->fields = $this->get_group_fields($group->term_id, $context, $filters);
            // Add group metadata
            $group->icon = get_term_meta($group->term_id, '_b2bsk_group_icon', true) ?: 'dashicons-category';
            $group->color = get_term_meta($group->term_id, '_b2bsk_group_color', true) ?: '#2271b1';
        }
        
        // Include organize template
        $this->render_organize_template($context, $groups, $ungrouped_fields, $filters);
    }
    
    /**
     * Get groups for context
     *
     * @param string $context Context name
     * @return array Groups array
     */
    private function get_groups_for_context($context) {
        if (method_exists($this->group_manager, 'get_groups_by_context')) {
            return $this->group_manager->get_groups_by_context($context);
        }
        
        // Fallback to getting all groups for the context
        $groups = get_terms([
            'taxonomy' => 'b2bsk_field_group',
            'hide_empty' => false,
            'meta_key' => '_b2bsk_group_sort_order',
            'orderby' => 'meta_value_num',
            'order' => 'ASC',
            'meta_query' => [
                [
                    'key' => '_b2bsk_group_context',
                    'value' => $context,
                    'compare' => 'LIKE'
                ]
            ]
        ]);
        
        return is_array($groups) ? $groups : [];
    }
    
    /**
     * Get ungrouped fields for context
     *
     * @param string $context Context name
     * @param array $filters Applied filters
     * @return array Fields array
     */
    private function get_ungrouped_fields($context, $filters = []) {
        // Force use of fallback query to ensure proper sort order
        // The group manager methods may not respect field sort order properly
        // if (method_exists($this->group_manager, 'get_ungrouped_fields')) {
        //     return $this->group_manager->get_ungrouped_fields($context, $filters);
        // }
        
        // Fallback query for ungrouped fields
        $args = [
            'post_type' => 'b2bsk_custom_field',
            'post_status' => ['publish', 'draft'],
            'posts_per_page' => -1,
            'meta_query' => [
                [
                    'key' => '_b2bsk_field_context',
                    'value' => $context,
                    'compare' => '='
                ]
            ],
            'tax_query' => [
                [
                    'taxonomy' => 'b2bsk_field_group',
                    'operator' => 'NOT EXISTS'
                ]
            ],
            'meta_key' => '_b2bsk_field_sort_order',
            'orderby' => 'meta_value_num',
            'order' => 'ASC'
        ];
        
        // Apply filters
        $args = $this->apply_field_filters($args, $filters);
        
        return get_posts($args);
    }
    
    /**
     * Get fields for a specific group
     *
     * @param int $group_id Group term ID
     * @param string $context Context name
     * @param array $filters Applied filters
     * @return array Fields array
     */
    private function get_group_fields($group_id, $context, $filters = []) {
        // Force use of fallback query to ensure proper sort order
        // The group manager methods may not respect field sort order properly
        // if (method_exists($this->group_manager, 'get_group_fields')) {
        //     return $this->group_manager->get_group_fields($group_id, $filters);
        // }
        
        // Fallback query for group fields
        $args = [
            'post_type' => 'b2bsk_custom_field',
            'post_status' => ['publish', 'draft'],
            'posts_per_page' => -1,
            'meta_query' => [
                [
                    'key' => '_b2bsk_field_context',
                    'value' => $context,
                    'compare' => '='
                ]
            ],
            'tax_query' => [
                [
                    'taxonomy' => 'b2bsk_field_group',
                    'field' => 'term_id',
                    'terms' => $group_id
                ]
            ],
            'meta_key' => '_b2bsk_field_sort_order',
            'orderby' => 'meta_value_num',
            'order' => 'ASC'
        ];
        
        // Apply filters
        $args = $this->apply_field_filters($args, $filters);
        
        return get_posts($args);
    }
    
    /**
     * Apply field filters to query args
     *
     * @param array $args WP_Query args
     * @param array $filters Filter values
     * @return array Modified args
     */
    private function apply_field_filters($args, $filters) {
        if (empty($filters)) {
            return $args;
        }
        
        // Search filter
        if (!empty($filters['search'])) {
            $args['s'] = sanitize_text_field($filters['search']);
        }
        
        // Field type filter
        if (!empty($filters['field_type']) && $filters['field_type'] !== 'all') {
            $args['meta_query'][] = [
                'key' => '_b2bsk_field_type',
                'value' => sanitize_text_field($filters['field_type']),
                'compare' => '='
            ];
        }
        
        // Required filter
        if (!empty($filters['required']) && $filters['required'] !== 'all') {
            $args['meta_query'][] = [
                'key' => '_b2bsk_field_required',
                'value' => $filters['required'] === 'yes' ? 'yes' : 'no',
                'compare' => '='
            ];
        }
        
        // Status filter
        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $args['meta_query'][] = [
                'key' => '_b2bsk_field_enabled',
                'value' => $filters['status'] === 'yes' ? 'yes' : 'no',
                'compare' => '='
            ];
        }
        
        return $args;
    }
    
    /**
     * Render organize template
     *
     * @param string $context Current context
     * @param array $groups Groups data
     * @param array $ungrouped_fields Ungrouped fields
     * @param array $filters Applied filters
     */
    private function render_organize_template($context, $groups, $ungrouped_fields, $filters) {
        ?>
        <div class="b2bsk-organize-wrapper">
            
            <div class="b2bsk-organize-container">
                <!-- Left Panel: Ungrouped Fields -->
                <div class="b2bsk-organize-panel" id="ungrouped-panel">
                    <div class="b2bsk-panel-header">
                        <span class="dashicons dashicons-list-view"></span>
                        <?php _e('Ungrouped Fields', 'b2b-sales-kit'); ?>
                        <span class="b2bsk-panel-count" id="ungrouped-count">(<?php echo count($ungrouped_fields); ?>)</span>
                    </div>
                    <div class="b2bsk-panel-body">
                        <div class="b2bsk-ungrouped-fields" id="ungrouped-sortable">
                            <?php foreach ($ungrouped_fields as $field): ?>
                                <?php $this->render_organize_field($field); ?>
                            <?php endforeach; ?>
                        </div>
                        <?php if (empty($ungrouped_fields)): ?>
                            <div class="b2bsk-drop-zone" id="ungrouped-drop-zone">
                                <span class="dashicons dashicons-plus-alt2"></span>
                                <?php _e('Drop fields here to ungroup them', 'b2b-sales-kit'); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Right Panel: Groups -->
                <div class="b2bsk-organize-panel" id="groups-panel">
                    <div class="b2bsk-panel-header">
                        <span class="dashicons dashicons-category"></span>
                        <?php _e('Field Groups', 'b2b-sales-kit'); ?>
                        <span class="b2bsk-panel-count" id="groups-count">(<?php echo count($groups); ?>)</span>
                        <button type="button" class="button button-secondary b2bsk-create-group-btn" style="margin-left: auto;">
                            <span class="dashicons dashicons-plus-alt2"></span>
                            <?php _e('Add Group', 'b2b-sales-kit'); ?>
                        </button>
                    </div>
                    <div class="b2bsk-panel-body">
                        <?php foreach ($groups as $group): ?>
                            <div class="b2bsk-group-container" 
                                 data-group-id="<?php echo esc_attr($group->term_id); ?>"
                                 data-group-name="<?php echo esc_attr($group->name); ?>"
                                 data-group-description="<?php echo esc_attr($group->description ?? ''); ?>"
                                 data-group-color="<?php echo esc_attr($group->color); ?>"
                                 data-group-icon="<?php echo esc_attr($group->icon); ?>"
                                 data-group-context="<?php echo esc_attr($context); ?>">
                                <div class="b2bsk-group-header">
                                    <span class="dashicons dashicons-move b2bsk-group-drag-handle" title="<?php esc_attr_e('Drag to reorder group', 'b2b-sales-kit'); ?>"></span>
                                    <span class="dashicons b2bsk-group-icon <?php echo esc_attr($group->icon); ?>" 
                                          style="color: <?php echo esc_attr($group->color); ?>"></span>
                                    <strong><?php echo esc_html($group->name); ?></strong>
                                    <span class="b2bsk-panel-count">(<?php echo count($group->fields); ?>)</span>
                                    <div class="b2bsk-group-actions">
                                        <button type="button" class="button-link b2bsk-edit-group" data-group-id="<?php echo esc_attr($group->term_id); ?>" title="<?php esc_attr_e('Edit group', 'b2b-sales-kit'); ?>">
                                            <span class="dashicons dashicons-edit"></span>
                                        </button>
                                        <button type="button" class="button-link b2bsk-delete-group" data-group-id="<?php echo esc_attr($group->term_id); ?>" title="<?php esc_attr_e('Delete group', 'b2b-sales-kit'); ?>">
                                            <span class="dashicons dashicons-trash"></span>
                                        </button>
                                    </div>
                                </div>
                                <div class="b2bsk-group-fields" id="group-<?php echo esc_attr($group->term_id); ?>-sortable">
                                    <?php foreach ($group->fields as $field): ?>
                                        <?php $this->render_organize_field($field, $group->term_id); ?>
                                    <?php endforeach; ?>
                                    <?php if (empty($group->fields)): ?>
                                        <div class="b2bsk-drop-zone" data-group-id="<?php echo esc_attr($group->term_id); ?>">
                                            <span class="dashicons dashicons-plus-alt2"></span>
                                            <?php _e('Drop fields here', 'b2b-sales-kit'); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <?php if (empty($groups)): ?>
                            <div class="b2bsk-empty-state">
                                <div class="b2bsk-empty-icon">
                                    <span class="dashicons dashicons-category"></span>
                                </div>
                                <h3><?php _e('No groups yet', 'b2b-sales-kit'); ?></h3>
                                <p><?php _e('Create your first group to organize your fields.', 'b2b-sales-kit'); ?></p>
                                <button type="button" class="button button-primary b2bsk-create-group-btn">
                                    <?php _e('Create First Group', 'b2b-sales-kit'); ?>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render modern organize field chip
     *
     * @param mixed $field Field post object or field instance
     * @param int $group_id Group ID (0 for ungrouped)
     */
    private function render_organize_field($field, $group_id = 0) {
        $field_id = is_object($field) && method_exists($field, 'get_id') ? $field->get_id() : $field->ID;
        $field_title = is_object($field) && method_exists($field, 'get_title') ? $field->get_title() : $field->post_title;
        $field_type = is_object($field) && method_exists($field, 'get_type') ? $field->get_type() : get_post_meta($field_id, '_b2bsk_field_type', true);
        $is_required = is_object($field) && method_exists($field, 'is_required') ? $field->is_required() : (get_post_meta($field_id, '_b2bsk_field_required', true) === 'yes');
        $is_enabled = is_object($field) && method_exists($field, 'is_enabled') ? $field->is_enabled() : (get_post_meta($field_id, '_b2bsk_field_enabled', true) !== 'no');
        
        ?>
        
        <div class="b2bsk-organize-field field-item b2bsk-field-item" 
             data-field-id="<?php echo esc_attr($field_id); ?>" 
             data-group-id="<?php echo esc_attr($group_id); ?>"
             title="<?php echo esc_attr(sprintf(__('%s field - %s', 'b2b-sales-kit'), ucfirst($field_type), $field_title)); ?>">
            
            <!-- Modern drag handle -->
            <span class="b2bsk-sort-handle" data-field-id="<?php echo esc_attr($field_id); ?>" title="<?php esc_attr_e('Drag to move', 'b2b-sales-kit'); ?>">
                <span class="dashicons dashicons-move"></span>
            </span>
            
            
            <div class="b2bsk-field-info">
                <div class="b2bsk-field-title">
                    <?php echo esc_html($field_title); ?>
                    <?php if ($is_required): ?><span class="required-asterisk">*</span><?php endif; ?>
                </div>
                <div class="b2bsk-field-type"><?php echo esc_html($field_type); ?></div>
            </div>
            
            <div class="b2bsk-field-meta">
                
                <?php if (!$is_enabled): ?>
                    <span class="b2bsk-field-badge disabled" title="<?php esc_attr_e('Disabled field', 'b2b-sales-kit'); ?>"></span>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Get appropriate icon for field type
     *
     * @param string $field_type Field type
     * @return string Dashicon class
     */
    private function get_field_type_icon($field_type) {
        $icons = [
            'text' => 'dashicons-edit',
            'textarea' => 'dashicons-text',
            'select' => 'dashicons-menu-alt',
            'checkbox' => 'dashicons-yes-alt',
            'radio' => 'dashicons-marker',
            'email' => 'dashicons-email-alt',
            'tel' => 'dashicons-phone',
            'url' => 'dashicons-admin-links',
            'number' => 'dashicons-calculator',
            'date' => 'dashicons-calendar-alt',
            'file' => 'dashicons-paperclip',
            'password' => 'dashicons-lock',
            'hidden' => 'dashicons-hidden'
        ];
        
        return isset($icons[$field_type]) ? $icons[$field_type] : 'dashicons-admin-generic';
    }
    
    /**
     * Batch organize fields - New optimized endpoint
     */
    public function ajax_batch_organize_fields() {
        try {
            check_ajax_referer('b2bsk_organize', 'nonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(__('Insufficient permissions', 'b2b-sales-kit'));
                return;
            }

            $operations = $_POST['operations'] ?? [];
            
            if (empty($operations)) {
                wp_send_json_error(__('No operations provided', 'b2b-sales-kit'));
                return;
            }

            $results = [];
            $updated_groups = [];
            
            // Process operations in batch
            foreach ($operations as $operation) {
                $type = $operation['type'] ?? '';
                
                switch ($type) {
                    case 'assign':
                        $field_id = intval($operation['field_id']);
                        $group_id = intval($operation['group_id']);
                        
                        // Assign field to group (or remove if group_id is 0)
                        $result = wp_set_post_terms($field_id, $group_id ? [$group_id] : [], 'b2bsk_field_group');
                        $results[] = ['type' => 'assign', 'field_id' => $field_id, 'group_id' => $group_id, 'success' => !is_wp_error($result)];
                        
                        // Track affected groups for reordering
                        if (!in_array($group_id, $updated_groups)) {
                            $updated_groups[] = $group_id;
                        }
                        break;
                        
                    case 'reorder':
                        $group_id = intval($operation['group_id']);
                        $field_order = array_map('intval', $operation['field_order'] ?? []);
                        
                        // Update field order using improved sorting logic
                        // Use group-specific base order to avoid conflicts between groups
                        $base_order = ($group_id * 1000) + 100; // Group 0 = 100, Group 1 = 1100, etc.
                        $success_count = 0;
                        
                        foreach ($field_order as $index => $field_id) {
                            $new_order = $base_order + ($index * 10);
                            $result = update_post_meta($field_id, '_b2bsk_field_sort_order', $new_order);
                            if ($result !== false || get_post_meta($field_id, '_b2bsk_field_sort_order', true) == $new_order) {
                                $success_count++;
                            }
                        }
                        
                        $results[] = ['type' => 'reorder', 'group_id' => $group_id, 'updated' => $success_count, 'total' => count($field_order)];
                        break;
                }
            }
            
            // Clear caches once for all affected groups
            $this->clear_organize_caches($updated_groups);
            
            wp_send_json_success([
                'operations' => $results,
                'affected_groups' => $updated_groups,
                'message' => __('Fields organized successfully', 'b2b-sales-kit')
            ]);

        } catch (Exception $e) {
            wp_send_json_error(__('An error occurred while organizing fields', 'b2b-sales-kit'));
        }
    }
    
    /**
     * Handle group reordering AJAX request
     */
    public function ajax_update_group_order() {
        try {
            // Verify nonce - try both possible nonce keys
            $nonce_verified = false;
            if (isset($_POST['nonce'])) {
                if (wp_verify_nonce($_POST['nonce'], 'b2bsk_organize') || 
                    wp_verify_nonce($_POST['nonce'], 'b2bsk_group_management')) {
                    $nonce_verified = true;
                }
            }
            
            if (!$nonce_verified) {
                wp_send_json_error(array('message' => __('Security check failed', 'b2b-sales-kit')));
                return;
            }

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(array('message' => __('Insufficient permissions', 'b2b-sales-kit')));
                return;
            }

            $group_order = isset($_POST['group_order']) ? array_map('intval', $_POST['group_order']) : array();
            $context = sanitize_text_field($_POST['context'] ?? 'registration');
            
            if (empty($group_order)) {
                wp_send_json_error(array('message' => __('No group order provided', 'b2b-sales-kit')));
                return;
            }

            // Update group sort order
            $updated_count = 0;
            foreach ($group_order as $index => $group_id) {
                $new_order = ($index + 1) * 10; // 10, 20, 30, etc.
                $result = update_term_meta($group_id, '_b2bsk_group_sort_order', $new_order);
                if ($result !== false) {
                    $updated_count++;
                }
            }

            // Clear relevant caches
            $this->clear_group_ordering_caches($context);

            wp_send_json_success(array(
                'message' => sprintf(__('Updated order for %d groups', 'b2b-sales-kit'), $updated_count),
                'updated_count' => $updated_count,
                'total_groups' => count($group_order)
            ));

        } catch (Exception $e) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            	error_log('B2BSK Group Reorder Error: ' . $e->getMessage());
            }
            wp_send_json_error(array('message' => __('An error occurred while updating group order', 'b2b-sales-kit')));
        }
    }

    /**
     * Clear caches related to group ordering
     *
     * @param string $context Context name
     */
    private function clear_group_ordering_caches($context) {
        // Clear term caches
        wp_cache_delete('b2bsk_field_groups_' . $context, 'terms');
        wp_cache_delete('b2bsk_groups_by_context_' . $context, 'terms');
        
        // Clear transients
        global $wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} 
                 WHERE option_name LIKE %s 
                 OR option_name LIKE %s",
                $wpdb->esc_like( '_transient_b2bsk_group_' ) . '%',
                $wpdb->esc_like( '_transient_timeout_b2bsk_group_' ) . '%'
            )
        );
        
        // Clear object cache if available
        if (function_exists('wp_cache_flush_group')) {
            wp_cache_flush_group('terms');
        }
    }

    /**
     * Clear caches for organize operations
     *
     * @param array $group_ids Affected group IDs
     */
    private function clear_organize_caches($group_ids = []) {
        // Clear field list caches
        global $wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} 
                 WHERE option_name LIKE %s 
                 OR option_name LIKE %s
                 OR option_name LIKE %s 
                 OR option_name LIKE %s
                 OR option_name LIKE %s 
                 OR option_name LIKE %s
                 OR option_name LIKE %s 
                 OR option_name LIKE %s",
                $wpdb->esc_like( '_transient_b2bsk_field_list_' ) . '%',
                $wpdb->esc_like( '_transient_timeout_b2bsk_field_list_' ) . '%',
                $wpdb->esc_like( '_transient_b2bsk_ungrouped_fields_' ) . '%',
                $wpdb->esc_like( '_transient_timeout_b2bsk_ungrouped_fields_' ) . '%',
                $wpdb->esc_like( '_transient_b2bsk_group_fields_' ) . '%',
                $wpdb->esc_like( '_transient_timeout_b2bsk_group_fields_' ) . '%',
                $wpdb->esc_like( '_transient_b2bsk_context_structure_' ) . '%',
                $wpdb->esc_like( '_transient_timeout_b2bsk_context_structure_' ) . '%'
            )
        );
        
        // Clear group-specific caches if we have group manager
        if ($this->group_manager && !empty($group_ids)) {
            try {
                $reflection = new \ReflectionClass($this->group_manager);
                if ($reflection->hasMethod('clear_context_caches')) {
                    $clearMethod = $reflection->getMethod('clear_context_caches');
                    $clearMethod->setAccessible(true);
                    
                    $contexts = ['registration', 'checkout', 'quote'];
                    foreach ($contexts as $context) {
                        $clearMethod->invoke($this->group_manager, $context);
                    }
                }
            } catch (Exception $e) {
                // Fallback to basic cache clearing
                wp_cache_flush();
            }
        }
    }
}
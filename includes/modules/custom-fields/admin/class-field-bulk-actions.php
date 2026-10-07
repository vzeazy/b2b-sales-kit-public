<?php
/**
 * Field Bulk Actions Handler
 * 
 * Bulk operations for custom fields
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Admin
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Field Bulk Actions Class
 */
class B2BSK_Field_Bulk_Actions {

    /**
     * Registered contexts
     * @var array
     */
    private $contexts;

    /**
     * Group manager instance
     * @var object
     */
    private $group_manager;

    /**
     * Constructor
     * 
     * @param array $contexts Registered contexts
     */
    public function __construct($contexts) {
        $this->contexts = $contexts;
    }

    /**
     * Initialize bulk actions
     */
    public function init() {
        // Hook into WordPress admin actions
        add_action('load-edit.php', [$this, 'handle_bulk_actions']);
        add_action('admin_notices', [$this, 'show_bulk_action_notices']);
        
        // AJAX handlers for dynamic bulk actions
        add_action('wp_ajax_b2bsk_bulk_assign_group', [$this, 'ajax_bulk_assign_group']);
        add_action('wp_ajax_b2bsk_bulk_change_context', [$this, 'ajax_bulk_change_context']);
        add_action('wp_ajax_b2bsk_bulk_export_csv', [$this, 'ajax_bulk_export_csv']);
        add_action('wp_ajax_b2bsk_get_bulk_group_options', [$this, 'ajax_get_bulk_group_options']);
        
        // Role-specific bulk action handlers
        add_action('wp_ajax_b2bsk_bulk_set_role_visibility', [$this, 'ajax_bulk_set_role_visibility']);
        add_action('wp_ajax_b2bsk_bulk_assign_to_role', [$this, 'ajax_bulk_assign_to_role']);
        add_action('wp_ajax_b2bsk_bulk_require_for_role', [$this, 'ajax_bulk_require_for_role']);
        add_action('wp_ajax_b2bsk_get_role_options', [$this, 'ajax_get_role_options']);
        
        // Enqueue admin scripts
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        
        // Initialize group manager if available
        if (class_exists('B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Group_Management_Admin')) {
            $this->group_manager = new \B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Group_Management_Admin();
        }
    }

    /**
     * Handle bulk actions
     */
    public function handle_bulk_actions() {
        // Only process on the custom fields post type
        if (!isset($_GET['post_type']) || $_GET['post_type'] !== 'b2bsk_custom_field') {
            return;
        }

        $current_action = current_action();
        if (strpos($current_action, 'load-edit.php') === false) {
            return;
        }

        // Check if this is a bulk action request
        $action = !empty($_POST['action']) ? $_POST['action'] : (!empty($_POST['action2']) ? $_POST['action2'] : '');
        
        if (empty($action) || !isset($_POST['field']) || empty($_POST['field'])) {
            return;
        }

        // Verify nonce
        if (!wp_verify_nonce($_POST['_wpnonce'], 'bulk-posts')) {
            wp_die(__('Security check failed', 'b2b-sales-kit'));
        }

        $field_ids = array_map('intval', $_POST['field']);
        $redirect_to = remove_query_arg(['action', 'action2', 'field', '_wpnonce'], wp_get_referer());

        switch ($action) {
            case 'bulk-enable':
                $result = $this->bulk_enable_fields($field_ids);
                $redirect_to = add_query_arg('bulk_enabled', count($field_ids), $redirect_to);
                break;

            case 'bulk-disable':
                $result = $this->bulk_disable_fields($field_ids);
                $redirect_to = add_query_arg('bulk_disabled', count($field_ids), $redirect_to);
                break;

            case 'bulk-require':
                $result = $this->bulk_require_fields($field_ids);
                $redirect_to = add_query_arg('bulk_required', count($field_ids), $redirect_to);
                break;

            case 'bulk-optional':
                $result = $this->bulk_optional_fields($field_ids);
                $redirect_to = add_query_arg('bulk_optional', count($field_ids), $redirect_to);
                break;

            case 'bulk-remove-from-groups':
                $result = $this->bulk_remove_from_groups($field_ids);
                $redirect_to = add_query_arg('bulk_ungrouped', count($field_ids), $redirect_to);
                break;

            case 'bulk-delete':
                // Let WordPress handle the default bulk delete
                return;

            default:
                // Handle custom actions that require additional parameters
                return;
        }

        // Redirect with success message
        if (isset($result) && !is_wp_error($result)) {
            wp_redirect($redirect_to);
            exit;
        }
    }

    /**
     * Bulk enable fields
     * 
     * @param array $field_ids Field IDs to enable
     * @return bool|WP_Error Success status
     */
    private function bulk_enable_fields($field_ids) {
        $updated = 0;
        
        foreach ($field_ids as $field_id) {
            if (get_post_type($field_id) !== 'b2bsk_custom_field') {
                continue;
            }
            
            if (update_post_meta($field_id, '_b2bsk_field_enabled', 'yes')) {
                $updated++;
            }
        }
        
        // Clear caches
        $this->clear_related_caches();
        
        return $updated > 0;
    }

    /**
     * Bulk disable fields
     * 
     * @param array $field_ids Field IDs to disable
     * @return bool|WP_Error Success status
     */
    private function bulk_disable_fields($field_ids) {
        $updated = 0;
        
        foreach ($field_ids as $field_id) {
            if (get_post_type($field_id) !== 'b2bsk_custom_field') {
                continue;
            }
            
            if (update_post_meta($field_id, '_b2bsk_field_enabled', 'no')) {
                $updated++;
            }
        }
        
        // Clear caches
        $this->clear_related_caches();
        
        return $updated > 0;
    }

    /**
     * Bulk make fields required
     * 
     * @param array $field_ids Field IDs to make required
     * @return bool|WP_Error Success status
     */
    private function bulk_require_fields($field_ids) {
        $updated = 0;
        
        foreach ($field_ids as $field_id) {
            if (get_post_type($field_id) !== 'b2bsk_custom_field') {
                continue;
            }
            
            if (update_post_meta($field_id, '_b2bsk_field_required', 'yes')) {
                $updated++;
            }
        }
        
        // Clear caches
        $this->clear_related_caches();
        
        return $updated > 0;
    }

    /**
     * Bulk make fields optional
     * 
     * @param array $field_ids Field IDs to make optional
     * @return bool|WP_Error Success status
     */
    private function bulk_optional_fields($field_ids) {
        $updated = 0;
        
        foreach ($field_ids as $field_id) {
            if (get_post_type($field_id) !== 'b2bsk_custom_field') {
                continue;
            }
            
            if (update_post_meta($field_id, '_b2bsk_field_required', 'no')) {
                $updated++;
            }
        }
        
        // Clear caches
        $this->clear_related_caches();
        
        return $updated > 0;
    }

    /**
     * Bulk remove fields from all groups
     * 
     * @param array $field_ids Field IDs to remove from groups
     * @return bool|WP_Error Success status
     */
    private function bulk_remove_from_groups($field_ids) {
        if (!$this->group_manager) {
            return new \WP_Error('no_group_manager', __('Group manager not available', 'b2b-sales-kit'));
        }
        
        $updated = 0;
        
        foreach ($field_ids as $field_id) {
            if (get_post_type($field_id) !== 'b2bsk_custom_field') {
                continue;
            }
            
            // Remove from all field groups
            $removed = wp_set_object_terms($field_id, [], 'b2bsk_field_group');
            if (!is_wp_error($removed)) {
                $updated++;
            }
        }
        
        // Clear caches
        $this->clear_related_caches();
        
        return $updated > 0;
    }

    /**
     * AJAX handler for bulk assign to group
     */
    public function ajax_bulk_assign_group() {
        check_ajax_referer('b2bsk_bulk_actions', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'b2b-sales-kit'));
        }
        
        $field_ids = !empty($_POST['field_ids']) ? array_map('intval', $_POST['field_ids']) : [];
        $group_id = !empty($_POST['group_id']) ? intval($_POST['group_id']) : 0;
        
        if (empty($field_ids) || !$group_id) {
            wp_send_json_error(__('Invalid parameters', 'b2b-sales-kit'));
        }
        
        $updated = 0;
        foreach ($field_ids as $field_id) {
            if (get_post_type($field_id) !== 'b2bsk_custom_field') {
                continue;
            }
            
            $result = wp_set_object_terms($field_id, [$group_id], 'b2bsk_field_group', true);
            if (!is_wp_error($result)) {
                $updated++;
            }
        }
        
        // Clear caches
        $this->clear_related_caches();
        
        wp_send_json_success([
            'message' => sprintf(
                _n('1 field assigned to group', '%d fields assigned to group', $updated, 'b2b-sales-kit'), 
                $updated
            ),
            'updated' => $updated
        ]);
    }

    /**
     * AJAX handler for bulk change context
     */
    public function ajax_bulk_change_context() {
        check_ajax_referer('b2bsk_bulk_actions', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'b2b-sales-kit'));
        }
        
        $field_ids = !empty($_POST['field_ids']) ? array_map('intval', $_POST['field_ids']) : [];
        $context = !empty($_POST['context']) ? sanitize_text_field($_POST['context']) : '';
        
        if (empty($field_ids) || !$context || !isset($this->contexts[$context])) {
            wp_send_json_error(__('Invalid parameters', 'b2b-sales-kit'));
        }
        
        $updated = 0;
        foreach ($field_ids as $field_id) {
            if (get_post_type($field_id) !== 'b2bsk_custom_field') {
                continue;
            }
            
            if (update_post_meta($field_id, '_b2bsk_field_context', $context)) {
                $updated++;
            }
        }
        
        // Clear caches
        $this->clear_related_caches();
        
        wp_send_json_success([
            'message' => sprintf(
                _n('1 field context updated', '%d field contexts updated', $updated, 'b2b-sales-kit'), 
                $updated
            ),
            'updated' => $updated
        ]);
    }

    /**
     * AJAX handler for bulk CSV export
     */
    public function ajax_bulk_export_csv() {
        check_ajax_referer('b2bsk_bulk_actions', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'b2b-sales-kit'));
        }
        
        $field_ids = !empty($_POST['field_ids']) ? array_map('intval', $_POST['field_ids']) : [];
        
        if (empty($field_ids)) {
            wp_send_json_error(__('No fields selected', 'b2b-sales-kit'));
        }
        
        $csv_data = $this->generate_csv_export($field_ids);
        
        if (is_wp_error($csv_data)) {
            wp_send_json_error($csv_data->get_error_message());
        }
        
        wp_send_json_success([
            'csv_data' => $csv_data,
            'filename' => 'b2bsk-custom-fields-' . date('Y-m-d-H-i-s') . '.csv',
            'count' => count($field_ids)
        ]);
    }

    /**
     * AJAX handler to get bulk group options
     */
    public function ajax_get_bulk_group_options() {
        check_ajax_referer('b2bsk_bulk_actions', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'b2b-sales-kit'));
        }
        
        $groups = get_terms([
            'taxonomy' => 'b2bsk_field_group',
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC'
        ]);
        
        $options = [];
        if (!is_wp_error($groups) && !empty($groups)) {
            foreach ($groups as $group) {
                $options[] = [
                    'id' => $group->term_id,
                    'name' => $group->name,
                    'count' => $group->count
                ];
            }
        }
        
        wp_send_json_success($options);
    }

    /**
     * Generate CSV export data
     * 
     * @param array $field_ids Field IDs to export
     * @return string|WP_Error CSV data or error
     */
    private function generate_csv_export($field_ids) {
        $fields_data = [];
        
        // CSV Headers
        $headers = [
            'ID',
            'Field Name',
            'Display Label',
            'Context',
            'Field Type',
            'Groups',
            'Required',
            'Enabled',
            'Sort Order',
            'Description',
            'Created Date',
            'Modified Date'
        ];
        
        $fields_data[] = $headers;
        
        foreach ($field_ids as $field_id) {
            $post = get_post($field_id);
            if (!$post || $post->post_type !== 'b2bsk_custom_field') {
                continue;
            }
            
            // Get field metadata
            $field_label = get_post_meta($field_id, '_b2bsk_field_label', true);
            $context = get_post_meta($field_id, '_b2bsk_field_context', true);
            $field_type = get_post_meta($field_id, '_b2bsk_field_type', true);
            $required = get_post_meta($field_id, '_b2bsk_field_required', true);
            $enabled = get_post_meta($field_id, '_b2bsk_field_enabled', true);
            $description = get_post_meta($field_id, '_b2bsk_field_description', true);
            $sort_order = get_post_meta($field_id, '_b2bsk_sort_order', true);
            
            // Get groups
            $groups = wp_get_object_terms($field_id, 'b2bsk_field_group');
            $group_names = [];
            if (!is_wp_error($groups) && !empty($groups)) {
                $group_names = array_map(function($group) {
                    return $group->name;
                }, $groups);
            }
            
            $fields_data[] = [
                $field_id,
                $post->post_title,
                $field_label ?: $post->post_title,
                $context,
                $field_type,
                implode('; ', $group_names),
                $required === 'yes' ? 'Yes' : 'No',
                $enabled === 'yes' ? 'Yes' : 'No',
                $sort_order ?: '0',
                $description,
                $post->post_date,
                $post->post_modified
            ];
        }
        
        // Convert to CSV string
        ob_start();
        $output = fopen('php://output', 'w');
        
        foreach ($fields_data as $row) {
            fputcsv($output, $row);
        }
        
        fclose($output);
        return ob_get_clean();
    }

    /**
     * Show bulk action notices
     */
    public function show_bulk_action_notices() {
        if (!isset($_GET['post_type']) || $_GET['post_type'] !== 'b2bsk_custom_field') {
            return;
        }
        
        $messages = [];
        
        if (!empty($_GET['bulk_enabled'])) {
            $count = intval($_GET['bulk_enabled']);
            $messages[] = sprintf(
                _n('1 field enabled.', '%d fields enabled.', $count, 'b2b-sales-kit'),
                $count
            );
        }
        
        if (!empty($_GET['bulk_disabled'])) {
            $count = intval($_GET['bulk_disabled']);
            $messages[] = sprintf(
                _n('1 field disabled.', '%d fields disabled.', $count, 'b2b-sales-kit'),
                $count
            );
        }
        
        if (!empty($_GET['bulk_required'])) {
            $count = intval($_GET['bulk_required']);
            $messages[] = sprintf(
                _n('1 field made required.', '%d fields made required.', $count, 'b2b-sales-kit'),
                $count
            );
        }
        
        if (!empty($_GET['bulk_optional'])) {
            $count = intval($_GET['bulk_optional']);
            $messages[] = sprintf(
                _n('1 field made optional.', '%d fields made optional.', $count, 'b2b-sales-kit'),
                $count
            );
        }
        
        if (!empty($_GET['bulk_ungrouped'])) {
            $count = intval($_GET['bulk_ungrouped']);
            $messages[] = sprintf(
                _n('1 field removed from groups.', '%d fields removed from groups.', $count, 'b2b-sales-kit'),
                $count
            );
        }
        
        foreach ($messages as $message) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($message) . '</p></div>';
        }
    }

    /**
     * Enqueue admin scripts
     * 
     * @param string $hook Current admin page hook
     */
    public function enqueue_scripts($hook) {
        if ($hook !== 'edit.php' || !isset($_GET['post_type']) || $_GET['post_type'] !== 'b2bsk_custom_field') {
            return;
        }
        
        wp_enqueue_script(
            'b2bsk-bulk-actions',
            plugins_url('assets/js/admin-bulk-actions.js', dirname(__FILE__)),
            ['jquery'],
            '1.0.0',
            true
        );
        
        wp_localize_script('b2bsk-bulk-actions', 'b2bskBulkActions', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2bsk_bulk_actions'),
            'strings' => [
                'selectGroup' => __('Select Group', 'b2b-sales-kit'),
                'selectContext' => __('Select Context', 'b2b-sales-kit'),
                'confirmExport' => __('Export selected fields to CSV?', 'b2b-sales-kit'),
                'processing' => __('Processing...', 'b2b-sales-kit'),
                'error' => __('An error occurred. Please try again.', 'b2b-sales-kit'),
                'noFieldsSelected' => __('Please select fields first.', 'b2b-sales-kit'),
            ]
        ]);
    }

    /**
     * Clear related caches after bulk operations
     */
    private function clear_related_caches() {
        // Clear field list transients
        $cache_keys = [
            'b2bsk_field_list_flat',
            'b2bsk_field_list_grouped',
            'b2bsk_field_groups_count',
            'b2bsk_ungrouped_fields_count'
        ];
        
        foreach ($cache_keys as $key) {
            delete_transient($key);
        }
        
        // Clear user-specific caches
        global $wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $wpdb->esc_like( '_transient_b2bsk_field_' ) . '%',
                $wpdb->esc_like( '_transient_timeout_b2bsk_field_' ) . '%'
            )
        );
    }

    /**
     * AJAX handler for bulk role visibility assignment
     */
    public function ajax_bulk_set_role_visibility() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'b2bsk_bulk_actions')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')]);
        }

        // Check permissions
        if (!current_user_can('manage_b2bsk_custom_fields')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'b2b-sales-kit')]);
        }

        $field_ids = array_map('intval', $_POST['field_ids'] ?? []);
        $visibility_mode = sanitize_text_field($_POST['visibility_mode'] ?? 'all');
        $allowed_roles = array_map('intval', $_POST['allowed_roles'] ?? []);

        if (empty($field_ids)) {
            wp_send_json_error(['message' => __('No fields selected', 'b2b-sales-kit')]);
        }

        $updated_count = 0;
        foreach ($field_ids as $field_id) {
            // Only update registration fields
            $context = get_post_meta($field_id, '_b2bsk_field_context', true);
            if ($context !== 'registration') {
                continue;
            }

            // Update visibility mode
            update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', $visibility_mode);

            // Update allowed roles if specific mode
            if ($visibility_mode === 'specific') {
                update_post_meta($field_id, '_b2bsk_field_allowed_roles', maybe_serialize($allowed_roles));
            } else {
                delete_post_meta($field_id, '_b2bsk_field_allowed_roles');
            }

            $updated_count++;
        }

        $this->clear_related_caches();

        wp_send_json_success([
            'message' => sprintf(
                __('Role visibility updated for %d fields.', 'b2b-sales-kit'),
                $updated_count
            )
        ]);
    }

    /**
     * AJAX handler for bulk role assignment
     */
    public function ajax_bulk_assign_to_role() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'b2bsk_bulk_actions')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')]);
        }

        // Check permissions
        if (!current_user_can('manage_b2bsk_custom_fields')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'b2b-sales-kit')]);
        }

        $field_ids = array_map('intval', $_POST['field_ids'] ?? []);
        $role_ids = array_map('intval', $_POST['role_ids'] ?? []);
        $action_type = sanitize_text_field($_POST['action_type'] ?? 'add'); // add or remove

        if (empty($field_ids) || empty($role_ids)) {
            wp_send_json_error(['message' => __('Fields and roles must be selected', 'b2b-sales-kit')]);
        }

        $updated_count = 0;
        foreach ($field_ids as $field_id) {
            // Only update registration fields
            $context = get_post_meta($field_id, '_b2bsk_field_context', true);
            if ($context !== 'registration') {
                continue;
            }

            // Get current allowed roles
            $current_allowed = get_post_meta($field_id, '_b2bsk_field_allowed_roles', true);
            $current_allowed = $current_allowed ? maybe_unserialize($current_allowed) : [];

            if ($action_type === 'add') {
                // Add roles to allowed list
                $new_allowed = array_unique(array_merge($current_allowed, $role_ids));
                
                // Set to specific mode if not already
                update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', 'specific');
                update_post_meta($field_id, '_b2bsk_field_allowed_roles', maybe_serialize($new_allowed));
            } else {
                // Remove roles from allowed list
                $new_allowed = array_diff($current_allowed, $role_ids);
                
                if (empty($new_allowed)) {
                    // If no roles left, set to all
                    update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', 'all');
                    delete_post_meta($field_id, '_b2bsk_field_allowed_roles');
                } else {
                    update_post_meta($field_id, '_b2bsk_field_allowed_roles', maybe_serialize($new_allowed));
                }
            }

            $updated_count++;
        }

        $this->clear_related_caches();

        wp_send_json_success([
            'message' => sprintf(
                __('Role assignment updated for %d fields.', 'b2b-sales-kit'),
                $updated_count
            )
        ]);
    }

    /**
     * AJAX handler for bulk role requirement assignment
     */
    public function ajax_bulk_require_for_role() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'b2bsk_bulk_actions')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')]);
        }

        // Check permissions
        if (!current_user_can('manage_b2bsk_custom_fields')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'b2b-sales-kit')]);
        }

        $field_ids = array_map('intval', $_POST['field_ids'] ?? []);
        $role_ids = array_map('intval', $_POST['role_ids'] ?? []);
        $action_type = sanitize_text_field($_POST['action_type'] ?? 'add'); // add or remove

        if (empty($field_ids) || empty($role_ids)) {
            wp_send_json_error(['message' => __('Fields and roles must be selected', 'b2b-sales-kit')]);
        }

        $updated_count = 0;
        foreach ($field_ids as $field_id) {
            // Only update registration fields
            $context = get_post_meta($field_id, '_b2bsk_field_context', true);
            if ($context !== 'registration') {
                continue;
            }

            // Get current required roles
            $current_required = get_post_meta($field_id, '_b2bsk_field_required_for_roles', true);
            $current_required = $current_required ? maybe_unserialize($current_required) : [];

            if ($action_type === 'add') {
                // Add roles to required list
                $new_required = array_unique(array_merge($current_required, $role_ids));
                update_post_meta($field_id, '_b2bsk_field_required_for_roles', maybe_serialize($new_required));
            } else {
                // Remove roles from required list
                $new_required = array_diff($current_required, $role_ids);
                
                if (empty($new_required)) {
                    delete_post_meta($field_id, '_b2bsk_field_required_for_roles');
                } else {
                    update_post_meta($field_id, '_b2bsk_field_required_for_roles', maybe_serialize($new_required));
                }
            }

            $updated_count++;
        }

        $this->clear_related_caches();

        wp_send_json_success([
            'message' => sprintf(
                __('Role requirements updated for %d fields.', 'b2b-sales-kit'),
                $updated_count
            )
        ]);
    }

    /**
     * AJAX handler for getting role options
     */
    public function ajax_get_role_options() {
        // Verify nonce and capability
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_bulk_actions') || !current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')], 403);
        }

        // Get all registration roles
        $roles = get_posts([
            'post_type' => 'b2bsk_reg_role',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'menu_order',
            'order' => 'ASC'
        ]);

        $role_options = [];
        foreach ($roles as $role) {
            $description = get_post_meta($role->ID, '_b2bsk_reg_role_description', true);
            $role_options[] = [
                'id' => $role->ID,
                'title' => $role->post_title,
                'description' => $description ? wp_trim_words($description, 10) : ''
            ];
        }

        wp_send_json_success(['roles' => $role_options]);
    }
}
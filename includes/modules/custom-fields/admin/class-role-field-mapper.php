<?php
/**
 * Role Field Relationship Mapper
 * 
 * Visual interface for managing role-field relationships
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Admin
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Role Field Mapper Class
 * 
 * Provides a visual matrix interface for managing field-role relationships
 */
class B2BSK_Role_Field_Mapper {

    /**
     * Initialize the mapper
     */
    public function init() {
        // Add admin page hook
        add_action('admin_menu', [$this, 'add_admin_page']);
        
        // AJAX handlers
        add_action('wp_ajax_b2bsk_update_field_role_relationship', [$this, 'ajax_update_relationship']);
        add_action('wp_ajax_b2bsk_get_relationship_data', [$this, 'ajax_get_relationship_data']);
        
        // Enqueue scripts and styles
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
    }

    /**
     * Add admin page to Custom Fields menu
     */
    public function add_admin_page() {
        add_submenu_page(
            'edit.php?post_type=b2bsk_custom_field',
            __('Role-Field Relationships', 'b2b-sales-kit'),
            __('Role Relationships', 'b2b-sales-kit'),
            'manage_b2bsk_custom_fields',
            'b2bsk-role-field-mapper',
            [$this, 'render_mapper_page']
        );
    }

    /**
     * Render the mapper page
     */
    public function render_mapper_page() {
        // Get registration roles
        $roles = get_posts([
            'post_type' => 'b2bsk_reg_role',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'menu_order',
            'order' => 'ASC'
        ]);

        // Get registration fields
        $field_manager = null;
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $field_manager = $custom_fields_module->get_field_manager();
            }
        }

        $fields = [];
        if ($field_manager) {
            $fields = $field_manager->get_fields_by_context('registration');
        }

        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php _e('Role-Field Relationships', 'b2b-sales-kit'); ?></h1>
            
            <div class="b2bsk-mapper-header">
                <p class="description">
                    <?php _e('Manage which fields are visible and required for each registration role. Click cells to toggle relationships.', 'b2b-sales-kit'); ?>
                </p>
                
                <div class="b2bsk-mapper-controls">
                    <div class="b2bsk-legend">
                        <span class="legend-item">
                            <span class="legend-color visible"></span>
                            <?php _e('Visible', 'b2b-sales-kit'); ?>
                        </span>
                        <span class="legend-item">
                            <span class="legend-color required"></span>
                            <?php _e('Required', 'b2b-sales-kit'); ?>
                        </span>
                        <span class="legend-item">
                            <span class="legend-color hidden"></span>
                            <?php _e('Hidden', 'b2b-sales-kit'); ?>
                        </span>
                    </div>
                    
                    <div class="b2bsk-bulk-actions">
                        <button type="button" class="button" id="b2bsk-select-all-fields">
                            <?php _e('Select All Fields', 'b2b-sales-kit'); ?>
                        </button>
                        <button type="button" class="button" id="b2bsk-select-all-roles">
                            <?php _e('Select All Roles', 'b2b-sales-kit'); ?>
                        </button>
                        <button type="button" class="button button-primary" id="b2bsk-bulk-apply">
                            <?php _e('Apply to Selected', 'b2b-sales-kit'); ?>
                        </button>
                    </div>
                </div>
            </div>

            <?php if (empty($roles)): ?>
                <div class="notice notice-warning">
                    <p>
                        <?php printf(
                            __('No registration roles found. <a href="%s">Create registration roles</a> first to manage field relationships.', 'b2b-sales-kit'),
                            admin_url('edit.php?post_type=b2bsk_reg_role')
                        ); ?>
                    </p>
                </div>
            <?php elseif (empty($fields)): ?>
                <div class="notice notice-warning">
                    <p>
                        <?php printf(
                            __('No registration fields found. <a href="%s">Create custom fields</a> first to manage relationships.', 'b2b-sales-kit'),
                            admin_url('post-new.php?post_type=b2bsk_custom_field')
                        ); ?>
                    </p>
                </div>
            <?php else: ?>
                <div class="b2bsk-relationship-mapper">
                    <div class="b2bsk-mapper-container">
                        <table class="b2bsk-mapper-table">
                            <thead>
                                <tr>
                                    <th class="field-header">
                                        <input type="checkbox" id="select-all-fields" title="<?php esc_attr_e('Select all fields', 'b2b-sales-kit'); ?>">
                                        <?php _e('Fields', 'b2b-sales-kit'); ?>
                                    </th>
                                    <?php foreach ($roles as $role): ?>
                                        <th class="role-header" data-role-id="<?php echo esc_attr($role->ID); ?>">
                                            <input type="checkbox" class="select-role" data-role-id="<?php echo esc_attr($role->ID); ?>" title="<?php esc_attr_e('Select all fields for this role', 'b2b-sales-kit'); ?>">
                                            <div class="role-info">
                                                <span class="role-title"><?php echo esc_html($role->post_title); ?></span>
                                                <?php 
                                                $description = get_post_meta($role->ID, '_b2bsk_reg_role_description', true);
                                                if ($description): ?>
                                                    <span class="role-description"><?php echo esc_html(wp_trim_words($description, 6)); ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($fields as $field): ?>
                                    <tr data-field-id="<?php echo esc_attr($field->get_id()); ?>">
                                        <td class="field-info">
                                            <input type="checkbox" class="select-field" data-field-id="<?php echo esc_attr($field->get_id()); ?>">
                                            <div class="field-details">
                                                <span class="field-label"><?php echo esc_html($field->get_label()); ?></span>
                                                <span class="field-type"><?php echo esc_html($field->get_type()); ?></span>
                                                <?php if ($field->is_required()): ?>
                                                    <span class="field-base-required" title="<?php esc_attr_e('Required by default', 'b2b-sales-kit'); ?>">*</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <?php foreach ($roles as $role): ?>
                                            <?php 
                                            $is_visible = $field->is_visible_for_role($role->ID);
                                            $is_required = $field->is_required_for_role($role->ID);
                                            $cell_class = $is_required ? 'required' : ($is_visible ? 'visible' : 'hidden');
                                            ?>
                                            <td class="relationship-cell <?php echo esc_attr($cell_class); ?>" 
                                                data-field-id="<?php echo esc_attr($field->get_id()); ?>"
                                                data-role-id="<?php echo esc_attr($role->ID); ?>"
                                                data-visible="<?php echo $is_visible ? '1' : '0'; ?>"
                                                data-required="<?php echo $is_required ? '1' : '0'; ?>"
                                                title="<?php echo esc_attr(sprintf('%s: %s for %s', $field->get_label(), $cell_class, $role->post_title)); ?>">
                                                <span class="relationship-status"><?php echo $is_required ? 'R' : ($is_visible ? 'V' : 'H'); ?></span>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Bulk Action Modal -->
                    <div id="b2bsk-bulk-modal" class="b2bsk-modal" style="display: none;">
                        <div class="b2bsk-modal-content">
                            <div class="b2bsk-modal-header">
                                <h3><?php _e('Bulk Update Relationships', 'b2b-sales-kit'); ?></h3>
                                <button type="button" class="b2bsk-modal-close">&times;</button>
                            </div>
                            <div class="b2bsk-modal-body">
                                <p><?php _e('Set relationship for selected fields and roles:', 'b2b-sales-kit'); ?></p>
                                <div class="b2bsk-relationship-options">
                                    <label>
                                        <input type="radio" name="bulk_relationship" value="visible" checked>
                                        <?php _e('Visible (Optional)', 'b2b-sales-kit'); ?>
                                    </label>
                                    <label>
                                        <input type="radio" name="bulk_relationship" value="required">
                                        <?php _e('Required', 'b2b-sales-kit'); ?>
                                    </label>
                                    <label>
                                        <input type="radio" name="bulk_relationship" value="hidden">
                                        <?php _e('Hidden', 'b2b-sales-kit'); ?>
                                    </label>
                                </div>
                            </div>
                            <div class="b2bsk-modal-footer">
                                <button type="button" class="button button-primary" id="b2bsk-apply-bulk">
                                    <?php _e('Apply Changes', 'b2b-sales-kit'); ?>
                                </button>
                                <button type="button" class="button" id="b2bsk-cancel-bulk">
                                    <?php _e('Cancel', 'b2b-sales-kit'); ?>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Loading overlay -->
                    <div id="b2bsk-mapper-loading" class="b2bsk-loading-overlay" style="display: none;">
                        <div class="b2bsk-spinner"></div>
                        <span><?php _e('Updating relationships...', 'b2b-sales-kit'); ?></span>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Enqueue scripts and styles for the mapper
     */
    public function enqueue_scripts($hook) {
        // Only load on our mapper page
        if ($hook !== 'b2bsk_custom_field_page_b2bsk-role-field-mapper') {
            return;
        }

        // Enqueue styles
        wp_add_inline_style('admin-css', $this->get_mapper_styles());

        // Enqueue script
        wp_add_inline_script('jquery', $this->get_mapper_script());

        // Localize script
        wp_localize_script('jquery', 'b2bskMapper', [
            'nonce' => wp_create_nonce('b2bsk_mapper'),
            'ajaxurl' => admin_url('admin-ajax.php'),
            'strings' => [
                'updating' => __('Updating...', 'b2b-sales-kit'),
                'updated' => __('Relationships updated successfully.', 'b2b-sales-kit'),
                'error' => __('An error occurred. Please try again.', 'b2b-sales-kit'),
                'noSelection' => __('Please select fields and roles first.', 'b2b-sales-kit'),
                'confirmBulk' => __('Apply this relationship to all selected fields and roles?', 'b2b-sales-kit'),
            ]
        ]);
    }

    /**
     * Get mapper CSS styles
     */
    private function get_mapper_styles() {
        return '
        .b2bsk-mapper-header {
            background: #f6f7f7;
            padding: 15px;
            margin: 20px 0;
            border: 1px solid #c3c4c7;
            border-radius: 4px;
        }
        .b2bsk-mapper-controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 10px;
        }
        .b2bsk-legend {
            display: flex;
            gap: 20px;
        }
        .legend-item {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .legend-color {
            width: 20px;
            height: 20px;
            border-radius: 3px;
            border: 1px solid #ccc;
        }
        .legend-color.visible { background: #00a32a; }
        .legend-color.required { background: #d63638; }
        .legend-color.hidden { background: #dcdcde; }
        
        .b2bsk-bulk-actions {
            display: flex;
            gap: 10px;
        }
        
        .b2bsk-relationship-mapper {
            position: relative;
            margin-top: 20px;
        }
        .b2bsk-mapper-container {
            overflow-x: auto;
            border: 1px solid #c3c4c7;
            border-radius: 4px;
        }
        .b2bsk-mapper-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 600px;
        }
        .b2bsk-mapper-table th,
        .b2bsk-mapper-table td {
            padding: 8px;
            border: 1px solid #c3c4c7;
            text-align: center;
        }
        .b2bsk-mapper-table th {
            background: #f6f7f7;
            font-weight: bold;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        .field-header {
            position: sticky;
            left: 0;
            z-index: 11;
            background: #f6f7f7 !important;
            text-align: left;
            min-width: 200px;
        }
        .field-info {
            position: sticky;
            left: 0;
            background: #fff;
            text-align: left;
            min-width: 200px;
            z-index: 9;
        }
        .role-header {
            min-width: 120px;
            max-width: 150px;
        }
        .role-info {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }
        .role-title {
            font-weight: bold;
        }
        .role-description {
            font-size: 0.9em;
            color: #666;
            font-weight: normal;
        }
        .field-details {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }
        .field-label {
            font-weight: bold;
        }
        .field-type {
            font-size: 0.9em;
            color: #666;
            text-transform: uppercase;
        }
        .field-base-required {
            color: #d63638;
            font-weight: bold;
        }
        
        .relationship-cell {
            cursor: pointer;
            position: relative;
            transition: all 0.2s ease;
        }
        .relationship-cell:hover {
            opacity: 0.8;
            transform: scale(1.1);
        }
        .relationship-cell.visible {
            background: #00a32a;
            color: white;
        }
        .relationship-cell.required {
            background: #d63638;
            color: white;
        }
        .relationship-cell.hidden {
            background: #dcdcde;
            color: #666;
        }
        .relationship-status {
            font-weight: bold;
            font-size: 12px;
        }
        
        .b2bsk-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 100000;
        }
        .b2bsk-modal-content {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            border-radius: 4px;
            min-width: 400px;
            max-width: 500px;
        }
        .b2bsk-modal-header {
            padding: 15px 20px;
            border-bottom: 1px solid #c3c4c7;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .b2bsk-modal-body {
            padding: 20px;
        }
        .b2bsk-modal-footer {
            padding: 15px 20px;
            border-top: 1px solid #c3c4c7;
            text-align: right;
        }
        .b2bsk-modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
        }
        .b2bsk-relationship-options {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 15px;
        }
        .b2bsk-relationship-options label {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
        }
        
        .b2bsk-loading-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255,255,255,0.9);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }
        .b2bsk-spinner {
            width: 40px;
            height: 40px;
            border: 4px solid #f3f3f3;
            border-top: 4px solid #0073aa;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        ';
    }

    /**
     * Get mapper JavaScript
     */
    private function get_mapper_script() {
        return '
        jQuery(document).ready(function($) {
            // Cell click handler
            $(".relationship-cell").on("click", function() {
                var $cell = $(this);
                var fieldId = $cell.data("field-id");
                var roleId = $cell.data("role-id");
                var currentVisible = $cell.data("visible") == 1;
                var currentRequired = $cell.data("required") == 1;
                
                var newState;
                if (!currentVisible) {
                    newState = "visible";
                } else if (currentVisible && !currentRequired) {
                    newState = "required";
                } else {
                    newState = "hidden";
                }
                
                updateRelationship(fieldId, roleId, newState, $cell);
            });
            
            // Select all functionality
            $("#select-all-fields").on("change", function() {
                $(".select-field").prop("checked", this.checked);
            });
            
            $(".select-role").on("change", function() {
                var roleId = $(this).data("role-id");
                $(".relationship-cell[data-role-id=\"" + roleId + "\"]").each(function() {
                    var fieldId = $(this).data("field-id");
                    $(".select-field[data-field-id=\"" + fieldId + "\"]").prop("checked", $(this).is(":checked"));
                });
            });
            
            // Bulk actions
            $("#b2bsk-bulk-apply").on("click", function() {
                var selectedFields = $(".select-field:checked").length;
                var selectedRoles = $(".select-role:checked").length;
                
                if (selectedFields === 0 || selectedRoles === 0) {
                    alert(b2bskMapper.strings.noSelection);
                    return;
                }
                
                $("#b2bsk-bulk-modal").show();
            });
            
            $("#b2bsk-apply-bulk").on("click", function() {
                var relationship = $("input[name=\"bulk_relationship\"]:checked").val();
                var fieldIds = [];
                var roleIds = [];
                
                $(".select-field:checked").each(function() {
                    fieldIds.push($(this).data("field-id"));
                });
                
                $(".select-role:checked").each(function() {
                    roleIds.push($(this).data("role-id"));
                });
                
                if (confirm(b2bskMapper.strings.confirmBulk)) {
                    bulkUpdateRelationships(fieldIds, roleIds, relationship);
                }
                
                $("#b2bsk-bulk-modal").hide();
            });
            
            $("#b2bsk-cancel-bulk, .b2bsk-modal-close").on("click", function() {
                $("#b2bsk-bulk-modal").hide();
            });
            
            // Functions
            function updateRelationship(fieldId, roleId, relationship, $cell) {
                showLoading();
                
                $.post(b2bskMapper.ajaxurl, {
                    action: "b2bsk_update_field_role_relationship",
                    nonce: b2bskMapper.nonce,
                    field_id: fieldId,
                    role_id: roleId,
                    relationship: relationship
                }, function(response) {
                    hideLoading();
                    
                    if (response.success) {
                        updateCellDisplay($cell, relationship);
                    } else {
                        alert(response.data.message || b2bskMapper.strings.error);
                    }
                }).fail(function() {
                    hideLoading();
                    alert(b2bskMapper.strings.error);
                });
            }
            
            function bulkUpdateRelationships(fieldIds, roleIds, relationship) {
                showLoading();
                
                $.post(b2bskMapper.ajaxurl, {
                    action: "b2bsk_update_field_role_relationship",
                    nonce: b2bskMapper.nonce,
                    field_ids: fieldIds,
                    role_ids: roleIds,
                    relationship: relationship,
                    bulk: true
                }, function(response) {
                    hideLoading();
                    
                    if (response.success) {
                        // Update all affected cells
                        fieldIds.forEach(function(fieldId) {
                            roleIds.forEach(function(roleId) {
                                var $cell = $(".relationship-cell[data-field-id=\"" + fieldId + "\"][data-role-id=\"" + roleId + "\"]");
                                updateCellDisplay($cell, relationship);
                            });
                        });
                        alert(b2bskMapper.strings.updated);
                    } else {
                        alert(response.data.message || b2bskMapper.strings.error);
                    }
                }).fail(function() {
                    hideLoading();
                    alert(b2bskMapper.strings.error);
                });
            }
            
            function updateCellDisplay($cell, relationship) {
                $cell.removeClass("visible required hidden").addClass(relationship);
                
                var visible = relationship !== "hidden";
                var required = relationship === "required";
                var status = required ? "R" : (visible ? "V" : "H");
                
                $cell.data("visible", visible ? 1 : 0);
                $cell.data("required", required ? 1 : 0);
                $cell.find(".relationship-status").text(status);
            }
            
            function showLoading() {
                $("#b2bsk-mapper-loading").show();
            }
            
            function hideLoading() {
                $("#b2bsk-mapper-loading").hide();
            }
        });
        ';
    }

    /**
     * AJAX handler for updating field-role relationships
     */
    public function ajax_update_relationship() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'b2bsk_mapper')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')]);
        }

        // Check permissions
        if (!current_user_can('manage_b2bsk_custom_fields')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'b2b-sales-kit')]);
        }

        $is_bulk = !empty($_POST['bulk']);
        $relationship = sanitize_text_field($_POST['relationship']);

        if ($is_bulk) {
            $field_ids = array_map('intval', $_POST['field_ids'] ?? []);
            $role_ids = array_map('intval', $_POST['role_ids'] ?? []);
        } else {
            $field_ids = [intval($_POST['field_id'])];
            $role_ids = [intval($_POST['role_id'])];
        }

        if (empty($field_ids) || empty($role_ids)) {
            wp_send_json_error(['message' => __('Invalid field or role ID', 'b2b-sales-kit')]);
        }

        $updated_count = 0;
        foreach ($field_ids as $field_id) {
            foreach ($role_ids as $role_id) {
                if ($this->update_field_role_relationship($field_id, $role_id, $relationship)) {
                    $updated_count++;
                }
            }
        }

        wp_send_json_success([
            'message' => sprintf(
                __('Updated %d relationships', 'b2b-sales-kit'),
                $updated_count
            )
        ]);
    }

    /**
     * Update a single field-role relationship
     */
    private function update_field_role_relationship($field_id, $role_id, $relationship) {
        // Only update registration fields
        $context = get_post_meta($field_id, '_b2bsk_field_context', true);
        if ($context !== 'registration') {
            return false;
        }

        // Get current settings
        $visibility_mode = get_post_meta($field_id, '_b2bsk_field_role_visibility_mode', true) ?: 'all';
        $allowed_roles = get_post_meta($field_id, '_b2bsk_field_allowed_roles', true);
        $allowed_roles = $allowed_roles ? maybe_unserialize($allowed_roles) : [];
        $required_roles = get_post_meta($field_id, '_b2bsk_field_required_for_roles', true);
        $required_roles = $required_roles ? maybe_unserialize($required_roles) : [];

        switch ($relationship) {
            case 'visible':
                // Make visible but not required
                if ($visibility_mode === 'all') {
                    // Already visible to all, just remove from required if present
                    $required_roles = array_diff($required_roles, [$role_id]);
                } else {
                    // Add to allowed roles if not present
                    if (!in_array($role_id, $allowed_roles)) {
                        $allowed_roles[] = $role_id;
                    }
                    // Remove from required
                    $required_roles = array_diff($required_roles, [$role_id]);
                }
                break;

            case 'required':
                // Make visible and required
                if ($visibility_mode === 'all') {
                    // Already visible to all, just add to required
                    if (!in_array($role_id, $required_roles)) {
                        $required_roles[] = $role_id;
                    }
                } else {
                    // Add to allowed roles if not present
                    if (!in_array($role_id, $allowed_roles)) {
                        $allowed_roles[] = $role_id;
                    }
                    // Add to required
                    if (!in_array($role_id, $required_roles)) {
                        $required_roles[] = $role_id;
                    }
                }
                break;

            case 'hidden':
                // Hide field for this role
                if ($visibility_mode === 'all') {
                    // Switch to specific mode and exclude this role
                    $all_roles = get_posts([
                        'post_type' => 'b2bsk_reg_role',
                        'post_status' => 'publish',
                        'posts_per_page' => -1,
                        'fields' => 'ids'
                    ]);
                    $allowed_roles = array_diff($all_roles, [$role_id]);
                    update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', 'specific');
                } else {
                    // Remove from allowed roles
                    $allowed_roles = array_diff($allowed_roles, [$role_id]);
                }
                // Remove from required
                $required_roles = array_diff($required_roles, [$role_id]);
                break;
        }

        // Update meta
        update_post_meta($field_id, '_b2bsk_field_allowed_roles', maybe_serialize($allowed_roles));
        update_post_meta($field_id, '_b2bsk_field_required_for_roles', maybe_serialize($required_roles));

        return true;
    }

    /**
     * AJAX handler for getting relationship data
     */
    public function ajax_get_relationship_data() {
        // Verify nonce and capability
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_mapper') || !current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')], 403);
        }

        // Get all relationships data
        // This can be used for future enhancements like importing/exporting relationships
        wp_send_json_success(['relationships' => []]);
    }
}
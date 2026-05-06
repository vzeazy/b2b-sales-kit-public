<?php
/**
 * Role-Field Relationship Mapper
 * 
 * Interface for managing which custom registration fields appear for which registration roles
 *
 * @package B2BSalesKit
 * @subpackage Modules\Registration\Admin
 */

namespace B2BSalesKit\Modules\Registration\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Role Field Mapper Class
 * 
 * Provides an interface to map custom fields to registration roles
 */
class B2BSK_Role_Field_Mapper {

    /**
     * Initialize the mapper
     */
    public function init() {
        // AJAX handlers only - assets are handled by registration tabs
        add_action('wp_ajax_b2bsk_save_field_mappings', [$this, 'ajax_save_field_mappings']);
        add_action('wp_ajax_b2bsk_bulk_field_action', [$this, 'ajax_bulk_field_action']);
    }

    /**
     * Add admin menu page
     */
    public function add_admin_menu() {
        add_submenu_page(
            'b2b-sales-kit', // Add under main B2B Sales Kit menu
            __('Registration Field Mapping', 'b2b-sales-kit'),
            __('Field Mapping', 'b2b-sales-kit'),
            'manage_options', // Back to manage_options since it's under main menu
            'b2bsk-field-mapper',
            [$this, 'render_mapper_page']
        );
    }

    /**
     * Render the field mapper page
     */
    public function render_mapper_page() {
        // Check for role focus parameter
        $role_focus = isset($_GET['role_focus']) ? sanitize_text_field($_GET['role_focus']) : '';
        $focused_role = null;
        $is_focused_mode = !empty($role_focus);

        // Get all registration roles
        $roles = get_posts([
            'post_type' => 'b2bsk_reg_role',
            'post_status' => ['publish', 'draft'],
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC'
        ]);
        
        // Add virtual B2C role for field management
        $virtual_b2c_role = (object) [
            'ID' => 'b2c',
            'post_title' => __('B2C Customer (Default)', 'b2b-sales-kit'),
            'post_status' => 'publish',
            'is_virtual' => true
        ];
        
        // Prepend virtual role to the list
        array_unshift($roles, $virtual_b2c_role);

        // If in focused mode, filter roles to show only the focused one
        if ($is_focused_mode) {
            $filtered_roles = array_filter($roles, function($role) use ($role_focus) {
                return ($role->ID == $role_focus);
            });
            
            if (!empty($filtered_roles)) {
                $focused_role = reset($filtered_roles);
                $roles = $filtered_roles; // Show only the focused role
            } else {
                $is_focused_mode = false; // Invalid role ID, fall back to full view
            }
        }

        // Always use direct query for unified custom fields to ensure reliability
        $fields = get_posts([
            'post_type' => 'b2bsk_custom_field',
            'post_status' => ['publish'],
            'posts_per_page' => -1,
            'meta_key' => '_b2bsk_field_sort_order',
            'orderby' => 'meta_value_num',
            'order' => 'ASC',
            'meta_query' => [
                [
                    'key' => '_b2bsk_field_context',
                    'value' => 'registration',
                    'compare' => '='
                ],
                [
                    'key' => '_b2bsk_field_enabled',
                    'value' => 'yes',
                    'compare' => '='
                ]
            ]
        ]);


        // Debug: Check what we're getting
        if (WP_DEBUG) {
            error_log('Field Mapper Debug - Total fields found: ' . count($fields));
            foreach ($fields as $field) {
                $context = get_post_meta($field->ID, '_b2bsk_field_context', true);
                error_log('Field: ' . $field->post_title . ' (ID: ' . $field->ID . ', Status: ' . $field->post_status . ', Context: ' . $context . ')');
            }
        }

        // Get existing field mappings enhanced with group assignments
        $mappings = $this->get_enhanced_field_mappings();

        // Get field groups for organization
        $field_groups = $this->get_field_groups_structure($fields);

        ?>
        <?php if ($is_focused_mode): ?>
            <div class="b2bsk-focused-header">
                <div class="focused-title-section">
                    <h1 class="wp-heading-inline">
                        <?php printf(__('Field Mapping: %s', 'b2b-sales-kit'), esc_html($focused_role->post_title)); ?>
                    </h1>
                    <?php if (!empty($focused_role->is_virtual)): ?>
                        <span class="focused-role-badge virtual-role"><?php _e('Virtual Role', 'b2b-sales-kit'); ?></span>
                    <?php else: ?>
                        <span class="focused-role-badge regular-role"><?php _e('Registration Role', 'b2b-sales-kit'); ?></span>
                    <?php endif; ?>
                </div>
                <div class="focused-navigation">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=b2bsk-registration-roles')); ?>" class="button">
                        <span class="dashicons dashicons-arrow-left-alt"></span>
                        <?php _e('Back to All Roles', 'b2b-sales-kit'); ?>
                    </a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=b2bsk-registration-roles&tab=field-mapping')); ?>" class="button">
                        <span class="dashicons dashicons-admin-settings"></span>
                        <?php _e('Full Field Mapping', 'b2b-sales-kit'); ?>
                    </a>
                    <?php if (!empty($focused_role->is_virtual)): ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=wc-settings&tab=account')); ?>" class="button">
                            <span class="dashicons dashicons-admin-generic"></span>
                            <?php _e('Registration Settings', 'b2b-sales-kit'); ?>
                        </a>
                    <?php else: ?>
                        <a href="<?php echo esc_url(get_edit_post_link($focused_role->ID)); ?>" class="button">
                            <span class="dashicons dashicons-edit"></span>
                            <?php _e('Edit Role', 'b2b-sales-kit'); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <hr class="wp-header-end">
            <p class="description">
                <?php printf(__('Configure which custom registration fields appear for users selecting the "%s" role.', 'b2b-sales-kit'), esc_html($focused_role->post_title)); ?>
            </p>
        <?php else: ?>
            <h1 class="wp-heading-inline"><?php _e('Registration Field Mapping', 'b2b-sales-kit'); ?></h1>
            <hr class="wp-header-end">
            <p class="description">
                <?php _e('Configure which custom registration fields appear for each registration role.', 'b2b-sales-kit'); ?>
            </p>
        <?php endif; ?>

            <?php if (empty($roles)): ?>
                <div class="notice notice-info">
                    <p>
                        <?php _e('No registration roles found.', 'b2b-sales-kit'); ?>
                        <a href="<?php echo admin_url('post-new.php?post_type=b2bsk_reg_role'); ?>" class="button button-small">
                            <?php _e('Create First Role', 'b2b-sales-kit'); ?>
                        </a>
                    </p>
                </div>
            <?php elseif (empty($fields)): ?>
                <div class="notice notice-info">
                    <p>
                        <?php if ($is_focused_mode): ?>
                            <?php printf(__('No custom registration fields available for mapping to "%s".', 'b2b-sales-kit'), esc_html($focused_role->post_title)); ?>
                        <?php else: ?>
                            <?php _e('No custom registration fields found.', 'b2b-sales-kit'); ?>
                        <?php endif; ?>
                        <a href="<?php echo admin_url('admin.php?page=b2bsk-custom-fields&context=registration'); ?>" class="button button-primary">
                            <?php _e('Create Registration Fields', 'b2b-sales-kit'); ?>
                        </a>
                    </p>
                </div>
            <?php else: ?>
                
                <div class="b2bsk-field-mapper">
                    <!-- Filter Toolbar -->
                    <?php if (!$is_focused_mode): ?>
                    <div class="mapping-filter-toolbar">
                        <div class="filter-section">
                            <label for="field-search" class="filter-label"><?php _e('Search:', 'b2b-sales-kit'); ?></label>
                            <input type="text" id="field-search" class="filter-input" placeholder="<?php esc_attr_e('Search fields...', 'b2b-sales-kit'); ?>">
                        </div>
                        
                        <div class="filter-section">
                            <label for="field-type-filter" class="filter-label"><?php _e('Type:', 'b2b-sales-kit'); ?></label>
                            <select id="field-type-filter" class="filter-select">
                                <option value="all"><?php _e('All Types', 'b2b-sales-kit'); ?></option>
                                <option value="text"><?php _e('Text', 'b2b-sales-kit'); ?></option>
                                <option value="email"><?php _e('Email', 'b2b-sales-kit'); ?></option>
                                <option value="select"><?php _e('Select', 'b2b-sales-kit'); ?></option>
                                <option value="textarea"><?php _e('Textarea', 'b2b-sales-kit'); ?></option>
                                <option value="checkbox"><?php _e('Checkbox', 'b2b-sales-kit'); ?></option>
                                <option value="radio"><?php _e('Radio', 'b2b-sales-kit'); ?></option>
                                <option value="number"><?php _e('Number', 'b2b-sales-kit'); ?></option>
                                <option value="tel"><?php _e('Phone', 'b2b-sales-kit'); ?></option>
                                <option value="url"><?php _e('URL', 'b2b-sales-kit'); ?></option>
                                <option value="date"><?php _e('Date', 'b2b-sales-kit'); ?></option>
                            </select>
                        </div>
                        
                        <div class="filter-section">
                            <label for="field-group-filter" class="filter-label"><?php _e('Group:', 'b2b-sales-kit'); ?></label>
                            <select id="field-group-filter" class="filter-select">
                                <option value="all"><?php _e('All Groups', 'b2b-sales-kit'); ?></option>
                                <option value="ungrouped"><?php _e('Ungrouped', 'b2b-sales-kit'); ?></option>
                                <?php if (!empty($field_groups['grouped'])): ?>
                                    <?php foreach ($field_groups['grouped'] as $group_id => $group_data): ?>
                                        <option value="<?php echo esc_attr($group_id); ?>">
                                            <?php echo esc_html($group_data['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        
                        <div class="filter-section">
                            <label for="mapping-status-filter" class="filter-label"><?php _e('Status:', 'b2b-sales-kit'); ?></label>
                            <select id="mapping-status-filter" class="filter-select">
                                <option value="all"><?php _e('All Fields', 'b2b-sales-kit'); ?></option>
                                <option value="mapped"><?php _e('Mapped to Roles', 'b2b-sales-kit'); ?></option>
                                <option value="unmapped"><?php _e('Not Mapped', 'b2b-sales-kit'); ?></option>
                                <option value="required"><?php _e('Required Fields', 'b2b-sales-kit'); ?></option>
                            </select>
                        </div>
                        
                        <div class="filter-actions">
                            <button type="button" id="clear-filters" class="button button-secondary">
                                <span class="dashicons dashicons-dismiss"></span>
                                <?php _e('Clear', 'b2b-sales-kit'); ?>
                            </button>
                            <button type="button" id="expand-all-groups" class="button button-secondary">
                                <span class="dashicons dashicons-arrow-down"></span>
                                <?php _e('Expand All', 'b2b-sales-kit'); ?>
                            </button>
                            <button type="button" id="collapse-all-groups" class="button button-secondary">
                                <span class="dashicons dashicons-arrow-right"></span>
                                <?php _e('Collapse All', 'b2b-sales-kit'); ?>
                            </button>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Single Hierarchical Table -->
                    <div class="mapping-table-container">
                        <table class="wp-list-table widefat fixed striped b2bsk-mapping-table hierarchical-table role-mapping-table<?php echo $is_focused_mode ? ' focused-mode' : ''; ?>">
                            <thead>
                                <tr>
                                    <th class="field-column field-header">
                                        <?php _e('Custom Field', 'b2b-sales-kit'); ?>
                                    </th>
                                    <?php foreach ($roles as $role): ?>
                                        <th class="role-column" data-role-id="<?php echo esc_attr($role->ID); ?>">
                                            <div class="role-header"><?php // This is the proper place for role-header class ?>
                                                <?php if (!empty($role->is_virtual)): ?>
                                                    <span class="role-title"><?php echo esc_html($role->post_title); ?></span>
                                                    <?php if ($is_focused_mode): ?>
                                                        <p class="role-description"><?php _e('Default WooCommerce Registration', 'b2b-sales-kit'); ?></p>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <a href="<?php echo esc_url(get_edit_post_link($role->ID)); ?>" class="role-title-link" title="<?php esc_attr_e('Edit Registration Role', 'b2b-sales-kit'); ?>">
                                                        <span class="role-title"><?php echo esc_html($role->post_title); ?></span>
                                                    </a>
                                                    <?php if ($role->post_status === 'draft'): ?>
                                                        <span class="role-status draft"><?php _e('Draft', 'b2b-sales-kit'); ?></span>
                                                    <?php endif; ?>
                                                    <?php if ($is_focused_mode): ?>
                                                        <?php 
                                                        $description = get_post_meta($role->ID, '_b2bsk_reg_role_description', true);
                                                        if ($description): ?>
                                                            <p class="role-description"><?php echo esc_html(wp_trim_words($description, 8)); ?></p>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($field_groups['grouped'])): ?>
                                    <?php foreach ($field_groups['grouped'] as $group_id => $group_data): ?>
                                        <?php $this->render_group_header_row($group_id, $group_data, $roles); ?>
                                        <?php foreach ($group_data['fields'] as $field): ?>
                                            <?php $this->render_field_row($field, $roles, $mappings, $group_id); ?>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                
                                <?php if (!empty($field_groups['ungrouped'])): ?>
                                    <?php $this->render_group_header_row('ungrouped', [
                                        'name' => __('Ungrouped Fields', 'b2b-sales-kit'),
                                        'icon' => 'dashicons-format-aside',
                                        'color' => '#666',
                                        'fields' => $field_groups['ungrouped']
                                    ], $roles); ?>
                                    <?php foreach ($field_groups['ungrouped'] as $field): ?>
                                        <?php $this->render_field_row($field, $roles, $mappings, 'ungrouped'); ?>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="mapping-save-controls" style="display: none;">
                        <button type="button" class="button button-primary button-large" id="save-mappings">
                            <span class="dashicons dashicons-yes"></span>
                            <?php _e('Save Field Mappings', 'b2b-sales-kit'); ?>
                        </button>
                        <span class="description">
                            <?php _e('Changes are saved automatically as you make them.', 'b2b-sales-kit'); ?>
                        </span>
                    </div>
                </div>

            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Get current field mappings
     */
    private function get_field_mappings() {
        $mappings = [];
        
        // Get unified custom fields
        $unified_fields = get_posts([
            'post_type' => 'b2bsk_custom_field',
            'post_status' => ['publish'],
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_query' => [
                [
                    'key' => '_b2bsk_field_context',
                    'value' => 'registration',
                    'compare' => '='
                ]
            ]
        ]);

        $fields = $unified_fields;

        foreach ($fields as $field_id) {
            // Handle unified custom fields
            $visibility_mode = get_post_meta($field_id, '_b2bsk_field_role_visibility_mode', true) ?: 'all';
            $allowed_roles = get_post_meta($field_id, '_b2bsk_field_allowed_roles', true);
            
            // Handle serialized data
            if (is_string($allowed_roles)) {
                $allowed_roles = maybe_unserialize($allowed_roles);
            }
            
            // Ensure allowed_roles is an array
            if (!is_array($allowed_roles)) {
                $allowed_roles = [];
            }
            
            if ($visibility_mode === 'all') {
                // Get all registration roles to show as mapped
                $all_roles = get_posts([
                    'post_type' => 'b2bsk_reg_role',
                    'post_status' => ['publish', 'draft'],
                    'posts_per_page' => -1,
                    'fields' => 'ids'
                ]);
                
                // Include B2C virtual role in "all" mappings
                $all_role_ids = array_map('intval', $all_roles);
                $all_role_ids[] = 'b2c'; // Add B2C virtual role
                $mappings[$field_id] = $all_role_ids;
                
            } elseif ($visibility_mode === 'specific' && $allowed_roles && is_array($allowed_roles)) {
                // Convert numeric strings to integers, but keep 'b2c' as string
                $processed_roles = [];
                foreach ($allowed_roles as $role) {
                    if ($role === 'b2c') {
                        $processed_roles[] = 'b2c';
                    } else {
                        $processed_roles[] = intval($role);
                    }
                }
                $mappings[$field_id] = $processed_roles;
            }
            
            // Debug logging
            if (WP_DEBUG) {
                $field_title = get_the_title($field_id);
                $mapped_roles = $mappings[$field_id] ?? [];
                error_log("Field Mapping Debug - Field: {$field_title} (ID: {$field_id}), Mapped roles: " . print_r($mapped_roles, true));
            }
        }

        return $mappings;
    }

    /**
     * Enqueue scripts and styles
     */
    public function enqueue_scripts($hook) {
        if ($hook !== 'b2bsk_reg_role_page_b2bsk-field-mapper') {
            return;
        }

        wp_enqueue_style(
            'b2bsk-field-mapper',
            plugin_dir_url(__FILE__) . '../assets/field-mapper.css',
            [],
            '1.0.0'
        );

        wp_enqueue_script(
            'b2bsk-field-mapper',
            plugin_dir_url(__FILE__) . '../assets/field-mapper.js',
            ['jquery'],
            '1.0.0',
            true
        );

        wp_localize_script('b2bsk-field-mapper', 'b2bskFieldMapper', [
            'nonce' => wp_create_nonce('b2bsk_field_mapper'),
            'ajaxurl' => admin_url('admin-ajax.php'),
            'strings' => [
                'saving' => __('Saving...', 'b2b-sales-kit'),
                'saved' => __('Mappings saved successfully!', 'b2b-sales-kit'),
                'error' => __('An error occurred while saving.', 'b2b-sales-kit'),
                'confirmBulk' => __('Apply this action to selected fields?', 'b2b-sales-kit'),
                'noSelection' => __('Please select fields first.', 'b2b-sales-kit'),
            ]
        ]);
    }

    /**
     * AJAX handler for saving field mappings
     */
    public function ajax_save_field_mappings() {
        try {
            if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_field_mapper')) {
                wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')]);
            }

            if (!current_user_can('manage_options')) {
                wp_send_json_error(['message' => __('Insufficient permissions', 'b2b-sales-kit')]);
            }

            $data = $_POST['mappings'] ?? [];
            
            if (empty($data) || !is_array($data)) {
                error_log('B2BSK Field Mapper: No mappings provided in AJAX request');
                wp_send_json_error(['message' => __('No mappings provided', 'b2b-sales-kit')]);
            }
        } catch (Exception $e) {
            error_log('B2BSK Field Mapper: Error in initial validation: ' . $e->getMessage());
            wp_send_json_error(['message' => __('Validation error: ', 'b2b-sales-kit') . $e->getMessage()]);
        }
        
        try {
            // Debug log the received data
            if (WP_DEBUG) {
                error_log('B2BSK Field Mapper: Received mappings data: ' . print_r($data, true));
            }
            
            // Handle format with visibility and required data
            if (isset($data['visibility']) && isset($data['required'])) {
                $mappings = $data['visibility'];
                $required_mappings = $data['required'];
            } else {
                // Fallback - treat data as just visibility mappings
                $mappings = $data;
                $required_mappings = [];
            }

            $saved = 0;
            
            // Get all registration roles to determine if a field should be visible to all
            $all_roles = get_posts([
                'post_type' => 'b2bsk_reg_role',
                'post_status' => ['publish', 'draft'],
                'posts_per_page' => -1,
                'fields' => 'ids'
            ]);
            $all_role_ids = array_map('intval', $all_roles);
        } catch (Exception $e) {
            error_log('B2BSK Field Mapper: Error in data processing setup: ' . $e->getMessage());
            wp_send_json_error(['message' => __('Data processing error: ', 'b2b-sales-kit') . $e->getMessage()]);
        }
        
        try {
            foreach ($mappings as $field_id => $role_ids) {
                $field_id = intval($field_id);
                
                // Process role IDs, keeping 'b2c' as string and converting others to int
                $processed_role_ids = [];
                foreach ($role_ids as $role_id) {
                    if ($role_id === 'b2c') {
                        $processed_role_ids[] = 'b2c';
                    } else {
                        $role_id = intval($role_id);
                        if ($role_id > 0) {
                            $processed_role_ids[] = $role_id;
                        }
                    }
                }
                $role_ids = array_filter($processed_role_ids);
                
                if ($field_id > 0) {
                    try {
                        // Include B2C in the "all roles" check
                        $all_role_ids_with_b2c = array_merge($all_role_ids, ['b2c']);
                        
                        // Determine visibility mode based on selected roles
                        if (empty($role_ids)) {
                            // No roles selected - hide from all
                            update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', 'specific');
                            update_post_meta($field_id, '_b2bsk_field_allowed_roles', maybe_serialize([]));
                        } elseif (count($role_ids) === count($all_role_ids_with_b2c) && !array_diff($role_ids, $all_role_ids_with_b2c)) {
                            // All roles selected (including B2C) - visible to all
                            update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', 'all');
                            delete_post_meta($field_id, '_b2bsk_field_allowed_roles');
                        } else {
                            // Specific roles selected
                            update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', 'specific');
                            update_post_meta($field_id, '_b2bsk_field_allowed_roles', maybe_serialize($role_ids));
                        }
                        
                        $saved++;
                        
                        if (WP_DEBUG) {
                            error_log("B2BSK Field Mapper: Successfully saved field $field_id with roles: " . print_r($role_ids, true));
                        }
                        
                    } catch (Exception $e) {
                        error_log("B2BSK Field Mapper: Error saving field $field_id: " . $e->getMessage());
                    }
                }
            }
        } catch (Exception $e) {
            error_log('B2BSK Field Mapper: Error in main mapping loop: ' . $e->getMessage());
            wp_send_json_error(['message' => __('Mapping processing error: ', 'b2b-sales-kit') . $e->getMessage()]);
        }
        
        // Apply group-level role assignments before processing individual field mappings
        try {
            $this->apply_group_role_assignments($mappings);
        } catch (Exception $e) {
            error_log("B2BSK Field Mapper: Error applying group role assignments: " . $e->getMessage());
        }

        // Process required status mappings
        try {
            $all_field_ids = array_merge(array_keys($mappings), array_keys($required_mappings));
            $all_field_ids = array_unique($all_field_ids);
            
            foreach ($all_field_ids as $field_id) {
                $field_id = intval($field_id);
                if ($field_id > 0) {
                    $required_role_ids = [];
                    if (isset($required_mappings[$field_id]) && is_array($required_mappings[$field_id])) {
                        foreach ($required_mappings[$field_id] as $role_id) {
                            if ($role_id === 'b2c') {
                                $required_role_ids[] = 'b2c';
                            } else {
                                $role_id = intval($role_id);
                                if ($role_id > 0) {
                                    $required_role_ids[] = $role_id;
                                }
                            }
                        }
                    }
                    
                    // Update the per-role required settings
                    update_post_meta($field_id, '_b2bsk_field_required_for_roles', maybe_serialize($required_role_ids));
                }
            }
        } catch (Exception $e) {
            error_log('B2BSK Field Mapper: Error processing required mappings: ' . $e->getMessage());
            wp_send_json_error(['message' => __('Required field processing error: ', 'b2b-sales-kit') . $e->getMessage()]);
        }

        // Update the custom fields count in the registration roles
        try {
            $this->update_roles_field_counts($mappings);
        } catch (Exception $e) {
            error_log("B2BSK Field Mapper: Error updating role field counts: " . $e->getMessage());
        }

        wp_send_json_success([
            'message' => sprintf(__('%d field mappings saved successfully', 'b2b-sales-kit'), $saved),
            'saved' => $saved
        ]);
    }

    /**
     * Update the field counts for registration roles
     */
    private function update_roles_field_counts($mappings) {
        $role_field_counts = [];
        
        // Count fields for each role
        foreach ($mappings as $field_id => $role_ids) {
            foreach ($role_ids as $role_id) {
                // Skip B2C virtual role - it doesn't have a post_meta to update
                if ($role_id === 'b2c') {
                    continue;
                }
                
                if (!isset($role_field_counts[$role_id])) {
                    $role_field_counts[$role_id] = 0;
                }
                $role_field_counts[$role_id]++;
            }
        }
        
        // Get all registration roles to reset counts for roles with no fields
        $all_roles = get_posts([
            'post_type' => 'b2bsk_reg_role',
            'post_status' => ['publish', 'draft'],
            'posts_per_page' => -1,
            'fields' => 'ids'
        ]);
        
        // Reset all role counts first
        foreach ($all_roles as $role_id) {
            update_post_meta($role_id, '_b2bsk_role_field_count', 0);
        }
        
        // Update role meta with new counts
        foreach ($role_field_counts as $role_id => $count) {
            update_post_meta($role_id, '_b2bsk_role_field_count', $count);
        }
    }

    /**
     * AJAX handler for bulk field actions
     */
    public function ajax_bulk_field_action() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'b2bsk_field_mapper')) {
            wp_send_json_error(['message' => __('Security check failed', 'b2b-sales-kit')]);
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'b2b-sales-kit')]);
        }

        $action = sanitize_text_field($_POST['bulk_action'] ?? '');
        $field_ids = array_map('intval', $_POST['field_ids'] ?? []);

        if (empty($action) || empty($field_ids)) {
            wp_send_json_error(['message' => __('Invalid parameters', 'b2b-sales-kit')]);
        }

        $updated = 0;
        $all_roles = get_posts([
            'post_type' => 'b2bsk_reg_role',
            'post_status' => ['publish', 'draft'],
            'posts_per_page' => -1,
            'fields' => 'ids'
        ]);

        foreach ($field_ids as $field_id) {
            switch ($action) {
                case 'assign_to_all':
                    // Set visibility to all
                    update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', 'all');
                    delete_post_meta($field_id, '_b2bsk_field_allowed_roles');
                    // Legacy compatibility
                    update_post_meta($field_id, '_b2bsk_field_roles', $all_roles);
                    $updated++;
                    break;

                case 'remove_from_all':
                    // Set visibility to specific with empty roles (hidden from all)
                    update_post_meta($field_id, '_b2bsk_field_role_visibility_mode', 'specific');
                    update_post_meta($field_id, '_b2bsk_field_allowed_roles', maybe_serialize([]));
                    // Legacy compatibility
                    update_post_meta($field_id, '_b2bsk_field_roles', []);
                    $updated++;
                    break;
            }
        }

        wp_send_json_success([
            'message' => sprintf(__('%d fields updated', 'b2b-sales-kit'), $updated),
            'updated' => $updated
        ]);
    }

    /**
     * Get field groups structure for organizing fields
     * 
     * @param array $fields Array of WP_Post field objects
     * @return array Structure with grouped and ungrouped fields
     */
    private function get_field_groups_structure($fields) {
        $structure = [
            'grouped' => [],
            'ungrouped' => []
        ];

        // Get field group manager if available
        $group_manager = null;
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module && method_exists($custom_fields_module, 'get_group_manager')) {
                $group_manager = $custom_fields_module->get_group_manager();
            }
        }

        if (!$group_manager) {
            // No group manager available, all fields are ungrouped
            $structure['ungrouped'] = $fields;
            return $structure;
        }

        // Get all field groups for registration context
        $field_groups = $group_manager->get_groups_by_context('registration');

        // Initialize group structure
        foreach ($field_groups as $group) {
            $group_meta = $group_manager->get_group_meta($group->term_id);
            
            $structure['grouped'][$group->term_id] = [
                'id' => $group->term_id,
                'name' => $group->name,
                'description' => $group->description,
                'color' => $group_meta['color'] ?: '#3498db',
                'icon' => $group_meta['icon'] ?: 'dashicons-groups',
                'fields' => []
            ];
        }

        // Organize fields by their groups
        foreach ($fields as $field) {
            $field_groups_assigned = wp_get_post_terms($field->ID, 'b2bsk_field_group', ['fields' => 'ids']);
            
            if (empty($field_groups_assigned) || is_wp_error($field_groups_assigned)) {
                // Field is not assigned to any group
                $structure['ungrouped'][] = $field;
            } else {
                // Field is assigned to group(s) - use the first group for display
                $group_id = $field_groups_assigned[0];
                if (isset($structure['grouped'][$group_id])) {
                    $structure['grouped'][$group_id]['fields'][] = $field;
                } else {
                    // Group doesn't exist in registration context, treat as ungrouped
                    $structure['ungrouped'][] = $field;
                }
            }
        }

        // Remove empty groups
        $structure['grouped'] = array_filter($structure['grouped'], function($group_data) {
            return !empty($group_data['fields']);
        });

        return $structure;
    }

    /**
     * Render a group header row with collapse/expand and bulk toggle functionality
     * 
     * @param string|int $group_id Group ID or 'ungrouped'
     * @param array $group_data Group data array
     * @param array $roles Array of role post objects
     */
    private function render_group_header_row($group_id, $group_data, $roles) {
        $field_count = is_array($group_data['fields']) ? count($group_data['fields']) : 0;
        ?>
        <tr class="group-header-row" data-group-id="<?php echo esc_attr($group_id); ?>">
            <td class="group-header-cell">
                <div class="group-header-content">
                    <button type="button" class="group-toggle-btn" aria-expanded="true" data-group-id="<?php echo esc_attr($group_id); ?>">
                        <span class="toggle-indicator dashicons dashicons-arrow-down"></span>
                        <span class="group-icon dashicons <?php echo esc_attr($group_data['icon']); ?>" style="color: <?php echo esc_attr($group_data['color']); ?>;"></span>
                        <span class="group-title"><?php echo esc_html($group_data['name']); ?></span>
                        <span class="group-field-count">(<?php echo $field_count; ?> <?php echo _n('field', 'fields', $field_count, 'b2b-sales-kit'); ?>)</span>
                    </button>
                </div>
            </td>
            <?php foreach ($roles as $role): ?>
                <td class="group-toggle-cell" data-role-id="<?php echo esc_attr($role->ID); ?>" data-group-id="<?php echo esc_attr($group_id); ?>">
                    <div class="group-bulk-controls">
                        <label class="group-visibility-toggle" title="<?php esc_attr_e('Toggle all fields in this group for this role', 'b2b-sales-kit'); ?>">
                            <input type="checkbox" 
                                   class="group-visibility-checkbox"
                                   data-group-id="<?php echo esc_attr($group_id); ?>"
                                   data-role-id="<?php echo esc_attr($role->ID); ?>">
                            <span class="group-toggle-slider"></span>
                        </label>
                    </div>
                </td>
            <?php endforeach; ?>
        </tr>
        <?php
    }

    /**
     * Render a single field row for the mapping table
     * 
     * @param WP_Post $field Field post object
     * @param array $roles Array of role post objects
     * @param array $mappings Field mappings array
     * @param string|int $group_id Group ID or 'ungrouped'
     */
    private function render_field_row($field, $roles, $mappings, $group_id = null) {
        ?>
        <tr class="field-row" data-field-id="<?php echo esc_attr($field->ID); ?>" data-group-id="<?php echo esc_attr($group_id ?: 'ungrouped'); ?>">
            <td class="field-info hierarchical-field">
                <strong>
                    <a href="<?php echo esc_url(get_edit_post_link($field->ID)); ?>" class="field-edit-link">
                        <?php echo esc_html($field->post_title); ?>
                    </a>
                </strong>
                <?php 
                $field_type = get_post_meta($field->ID, '_b2bsk_field_type', true);
                ?>
                <div class="field-meta">
                    <span class="field-type"><?php echo esc_html(ucfirst($field_type ?: 'text')); ?></span>
                </div>
            </td>
            <?php foreach ($roles as $role): ?>
                <td class="mapping-cell" data-field-id="<?php echo esc_attr($field->ID); ?>" data-role-id="<?php echo esc_attr($role->ID); ?>">
                    <?php 
                    $field_mappings = isset($mappings[$field->ID]) ? $mappings[$field->ID] : [];
                    
                    // Handle both integer role IDs and 'b2c' virtual role
                    $role_id_for_comparison = ($role->ID === 'b2c') ? 'b2c' : (int)$role->ID;
                    $is_mapped = in_array($role_id_for_comparison, $field_mappings);
                    
                    // Check if mapping is due to group assignment
                    $base_mappings = $this->get_field_mappings(); // Get base mappings without group enhancement
                    $base_field_mappings = isset($base_mappings[$field->ID]) ? $base_mappings[$field->ID] : [];
                    $is_base_mapped = in_array($role_id_for_comparison, $base_field_mappings);
                    $is_group_assigned = $is_mapped && !$is_base_mapped;
                    
                    // Check per-role required status
                    $required_for_roles = get_post_meta($field->ID, '_b2bsk_field_required_for_roles', true);
                    $required_for_roles = $required_for_roles ? maybe_unserialize($required_for_roles) : [];
                    
                    // Handle required check for both int and string role IDs
                    $is_required_for_role = false;
                    if (is_array($required_for_roles)) {
                        foreach ($required_for_roles as $req_role) {
                            if (($role->ID === 'b2c' && $req_role === 'b2c') || 
                                ($role->ID !== 'b2c' && intval($req_role) === intval($role->ID))) {
                                $is_required_for_role = true;
                                break;
                            }
                        }
                    }
                    
                    // Check global required status
                    $global_required = get_post_meta($field->ID, '_b2bsk_field_required', true);
                    
                    ?>
                    <div class="field-mapping-controls <?php echo $is_group_assigned ? 'group-assigned' : ''; ?>">
                        <!-- Visibility Toggle Switch -->
                        <div class="visibility-toggle-wrapper">
                            <label class="visibility-toggle">
                                <input type="checkbox" 
                                       class="visibility-checkbox"
                                       data-field-id="<?php echo esc_attr($field->ID); ?>"
                                       data-role-id="<?php echo esc_attr($role->ID); ?>"
                                       <?php checked($is_mapped); ?>
                                       <?php echo $is_group_assigned ? 'disabled title="' . esc_attr__('Assigned via field group', 'b2b-sales-kit') . '"' : ''; ?>>
                                <span class="toggle-slider"></span>
                            </label>
                            <?php if ($is_group_assigned): ?>
                                <span class="group-indicator" title="<?php esc_attr_e('This field is visible because it belongs to a field group assigned to this role', 'b2b-sales-kit'); ?>">
                                    <span class="dashicons dashicons-groups"></span>
                                </span>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Required Button -->
                        <button type="button" 
                                class="required-button <?php echo $is_required_for_role ? 'active' : 'inactive'; ?> <?php echo !$is_mapped ? 'disabled' : ''; ?>"
                                data-field-id="<?php echo esc_attr($field->ID); ?>"
                                data-role-id="<?php echo esc_attr($role->ID); ?>"
                                data-global-required="<?php echo $global_required ? 'true' : 'false'; ?>"
                                title="<?php 
                                    if (!$is_mapped) {
                                        esc_attr_e('Enable field visibility first', 'b2b-sales-kit');
                                    } elseif ($is_required_for_role) {
                                        esc_attr_e('Required - click to make optional', 'b2b-sales-kit');
                                    } else {
                                        esc_attr_e('Optional - click to make required', 'b2b-sales-kit');
                                        if ($global_required) {
                                            echo ' ' . esc_attr__('(global default: required)', 'b2b-sales-kit');
                                        }
                                    }
                                ?>"
                                <?php echo !$is_mapped ? 'disabled' : ''; ?>>
                            <span class="dashicons dashicons-warning"></span>
                        </button>
                    </div>
                </td>
            <?php endforeach; ?>
        </tr>
        <?php
    }

    /**
     * Apply group-level role assignments to field mappings
     * 
     * @param array &$mappings Field mappings array (passed by reference)
     */
    private function apply_group_role_assignments(&$mappings) {
        try {
            // Get all registration roles
            $all_roles = get_posts([
                'post_type' => 'b2bsk_reg_role',
                'post_status' => ['publish', 'draft'],
                'posts_per_page' => -1,
                'fields' => 'ids'
            ]);

            // Get field group manager if available
            $group_manager = null;
            if (function_exists('b2bsk') && b2bsk()->get_core()) {
                $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
                if ($custom_fields_module && method_exists($custom_fields_module, 'get_group_manager')) {
                    $group_manager = $custom_fields_module->get_group_manager();
                }
            }

            if (!$group_manager) {
                return; // No group manager available
            }
        } catch (Exception $e) {
            error_log('B2BSK Field Mapper: Error in apply_group_role_assignments setup: ' . $e->getMessage());
            return;
        }

        // For each role, check if they have assigned field groups
        foreach ($all_roles as $role_id) {
            $assigned_groups = get_post_meta($role_id, '_b2bsk_role_assigned_field_groups', true);
            $assigned_groups = $assigned_groups ? maybe_unserialize($assigned_groups) : [];

            if (empty($assigned_groups)) {
                continue; // No groups assigned to this role
            }

            // For each assigned group, get all fields and ensure they're visible for this role
            foreach ($assigned_groups as $group_id) {
                $group_fields = $group_manager->get_group_fields($group_id);
                
                foreach ($group_fields as $field_obj) {
                    $field_id = $field_obj->get_id();
                    
                    // Ensure this field is visible for this role
                    if (!isset($mappings[$field_id])) {
                        $mappings[$field_id] = [];
                    }
                    
                    if (!in_array($role_id, $mappings[$field_id])) {
                        $mappings[$field_id][] = $role_id;
                    }
                }
            }
        }
    }

    /**
     * Get enhanced field mappings that consider group assignments
     * 
     * @return array Enhanced field mappings
     */
    private function get_enhanced_field_mappings() {
        // Get base mappings
        $mappings = $this->get_field_mappings();
        
        // Apply group-level assignments
        $this->apply_group_role_assignments($mappings);
        
        return $mappings;
    }
}
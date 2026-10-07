<?php
/**
 * Field Groups List Table
 *
 * Renders the list table for managing field groups using WordPress list table standards.
 * This version uses a flat table structure, rendering fields as direct child rows of their groups.
 *
 * @package B2BSalesKit\Modules\CustomFields\Admin
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class B2BSK_Group_List_Table extends \WP_List_Table {

    private $group_manager;
    private $field_manager;
    private $current_context;

    public function __construct($context = 'registration') {
        $this->current_context = $context;
        parent::__construct([
            'singular' => __('Field Group', 'b2b-sales-kit'),
            'plural'   => __('Field Groups', 'b2b-sales-kit'),
            'ajax'     => false,
        ]);
        $this->init_managers();
    }

    private function init_managers() {
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $this->group_manager = $custom_fields_module->get_group_manager();
                $this->field_manager = $custom_fields_module->get_field_manager();
            }
        }
    }

    public function prepare_items() {
        $this->_column_headers = [$this->get_columns(), [], $this->get_sortable_columns()];

        // Ensure managers are available
        if (!$this->group_manager || !$this->field_manager) {
            $this->items = [];
            return;
        }

        // Read all filter parameters from the request
        $filters = [
            'search'      => isset($_REQUEST['s']) ? sanitize_text_field($_REQUEST['s']) : '',
            'field_type'  => isset($_REQUEST['field_type']) ? sanitize_text_field($_REQUEST['field_type']) : 'all',
            'required'    => isset($_REQUEST['required']) ? sanitize_text_field($_REQUEST['required']) : 'all',
            'status'      => isset($_REQUEST['status']) ? sanitize_text_field($_REQUEST['status']) : 'all',
        ];


        $is_filtered = !empty($filters['search']) || 
                      $filters['field_type'] !== 'all' || 
                      $filters['required'] !== 'all' || 
                      $filters['status'] !== 'all';

        // Handle "all" context to get groups from all contexts
        if ($this->current_context === 'all') {
            $all_groups = $this->group_manager->get_all_groups();
            // For ungrouped fields across all contexts, we'll get them from all contexts
            $all_contexts = ['registration', 'checkout', 'quote'];
            $ungrouped_fields = [];
            foreach ($all_contexts as $ctx) {
                $ctx_ungrouped = $this->group_manager->get_ungrouped_fields($ctx, $filters);
                if (!empty($ctx_ungrouped)) {
                    $ungrouped_fields = array_merge($ungrouped_fields, $ctx_ungrouped);
                }
            }
        } else {
            $all_groups = $this->group_manager->get_groups_by_context($this->current_context);
            $ungrouped_fields = $this->group_manager->get_ungrouped_fields($this->current_context, $filters);
        }

        $items = [];

        if (is_array($all_groups)) {
            foreach ($all_groups as $group) {
                // For "all" context, get group fields across all contexts, 
                // otherwise use context-specific filtering within get_group_fields
                $group->fields = $this->group_manager->get_group_fields($group->term_id, $filters);
                $group->is_ungrouped = false;
                
                // Always show groups - empty groups are still useful to see and manage
                $items[] = $group;
            }
        }

        // Only show ungrouped fields section if there are fields or no filters applied
        if (!empty($ungrouped_fields) || (!$is_filtered && empty($ungrouped_fields))) {
            $items[] = (object) [
                'term_id'      => '0',
                'name'         => __('Ungrouped Fields', 'b2b-sales-kit'),
                'description'  => __('Fields not assigned to any group.', 'b2b-sales-kit'),
                'fields'       => $ungrouped_fields,
                'is_ungrouped' => true,
            ];
        }

        $this->items = $items;
    }

    public function get_columns() {
        return [
            'title'        => __('Group / Field Name', 'b2b-sales-kit'),
            'field_type'   => __('Type', 'b2b-sales-kit'),
            'required'     => '<span class="dashicons dashicons-yes-alt" title="' . esc_attr__('Required', 'b2b-sales-kit') . '"></span>',
            'status'       => '<span class="dashicons dashicons-admin-settings" title="' . esc_attr__('Status', 'b2b-sales-kit') . '"></span>',
            'sort_order'   => __('Order', 'b2b-sales-kit'),
            'fields_count' => __('Fields', 'b2b-sales-kit'),
        ];
    }

    public function get_sortable_columns() {
        return [
            'title' => ['name', false],
            'fields_count' => ['fields_count', false],
        ];
    }

    public function single_row($item) {
        $is_ungrouped = !empty($item->is_ungrouped);
        $group_id = $item->term_id;
        $row_class = $is_ungrouped ? 'ungrouped-row' : 'field-group-row is-collapsed';

        // Render the main group header row - collapsed by default
        echo "<tr id='group-{$group_id}' class='{$row_class}' data-group-id='{$group_id}'>";
        $this->single_row_columns($item);
        echo '</tr>';

        // Render field rows directly as table rows (not nested tables)
        if (isset($item->fields) && !empty($item->fields)) {
            foreach ($item->fields as $field) {
                if (is_object($field) && (isset($field->ID) || method_exists($field, 'get_id'))) {
                    echo $this->render_field_item_html($field, $is_ungrouped, $group_id);
                }
            }
        } else if (!$is_ungrouped) {
            // Add a drop zone for empty groups (but not for ungrouped section)
            echo $this->render_empty_group_drop_zone($group_id);
        }
    }

    protected function column_cb($item) {
        // Checkbox column removed - no longer needed
        return '';
    }

    protected function column_title($item) {
        if (!empty($item->is_ungrouped)) {
            $title = '<div class="b2bsk-group-name-container">';
            $title .= '<span class="b2bsk-group-toggle" aria-expanded="false"><span class="dashicons dashicons-arrow-down-alt2"></span></span>';
            $title .= '<span class="dashicons b2bsk-folder-icon dashicons-category"></span>';
            $title .= '<strong>' . esc_html($item->name) . '</strong>';
            $title .= '</div>';
            if (!empty($item->description)) {
                $title .= '<br><span class="b2bsk-field-label">' . esc_html($item->description) . '</span>';
            }
            return $title;
        }
        
        // Get group metadata
        $group_icon = get_term_meta($item->term_id, '_b2bsk_group_icon', true) ?: 'dashicons-category';
        $group_color = get_term_meta($item->term_id, '_b2bsk_group_color', true) ?: '#0073aa';
        
        // Add checkbox for bulk operations
        $checkbox = sprintf('<input type="checkbox" name="group[]" value="%s" class="b2bsk-group-checkbox" style="margin-right: 8px;" />', $item->term_id);
        
        $actions = [
            'edit'   => sprintf('<a href="#" class="b2bsk-edit-group" data-group-id="%d">%s</a>', $item->term_id, __('Edit', 'b2b-sales-kit')),
            'delete' => sprintf('<a href="#" class="b2bsk-delete-group" data-group-id="%d">%s</a>', $item->term_id, __('Delete', 'b2b-sales-kit')),
        ];
        
        $title = '<div class="b2bsk-group-name-container">';
        $title .= $checkbox; // Add checkbox directly to title
        $title .= '<span class="b2bsk-group-toggle" aria-expanded="false"><span class="dashicons dashicons-arrow-down-alt2"></span></span>';
        $title .= '<span class="dashicons b2bsk-folder-icon ' . esc_attr($group_icon) . '" style="color: ' . esc_attr($group_color) . '"></span>';
        $title .= '<strong>' . esc_html($item->name) . '</strong>';
        $title .= '</div>';
        
        if (!empty($item->description)) {
            $title .= '<br><span class="b2bsk-field-label">' . esc_html($item->description) . '</span>';
        }
        return $title . $this->row_actions($actions);
    }

    protected function column_field_type($item) {
        if (!empty($item->is_ungrouped)) {
            return '—';
        }
        return '<span class="b2bsk-context-badge b2bsk-context-' . esc_attr($this->current_context) . '">' . esc_html(ucfirst($this->current_context)) . '</span>';
    }

    protected function column_required($item) {
        if (!empty($item->is_ungrouped)) {
            return '—';
        }
        return '<span class="dashicons dashicons-admin-users" title="' . esc_attr__('Group', 'b2b-sales-kit') . '"></span>';
    }

    protected function column_status($item) {
        if (!empty($item->is_ungrouped)) {
            return '—';
        }
        return '<span class="dashicons dashicons-yes b2bsk-required-icon" title="' . esc_attr__('Active Group', 'b2b-sales-kit') . '"></span>';
    }

    protected function column_sort_order($item) {
        // For group headers, show empty column
        return '—';
    }

    protected function column_fields_count($item) {
        $count = isset($item->fields) ? count($item->fields) : 0;
        $expand_text = __('Click to expand/collapse', 'b2b-sales-kit');
        
        if (!empty($item->is_ungrouped)) {
            return sprintf('<span class="b2bsk-fields-count"><strong>%d</strong> %s</span>', 
                $count, _n('field', 'fields', $count, 'b2b-sales-kit'));
        }
        
        $html = '<span class="b2bsk-fields-count">';
        $html .= sprintf('<strong>%d</strong> %s', $count, _n('field', 'fields', $count, 'b2b-sales-kit'));
        $html .= '</span>';
        $html .= '<button type="button" class="b2bsk-toggle-fields" aria-expanded="false" title="' . esc_attr($expand_text) . '">';
        $html .= '<span class="dashicons dashicons-arrow-right-alt2"></span>';
        $html .= '</button>';
        
        return $html;
    }

    private function render_nested_field_item_html($field, $is_ungrouped, $group_id) {
        // Handle both field objects and WP_Post objects
        if (is_object($field) && method_exists($field, 'get_id')) {
            // B2BSK_Custom_Field object
            $field_id = $field->get_id();
            $field_title = $field->get_title();
            $field_label = $field->get_label();
            $field_type = $field->get_type();
            $is_required = $field->is_required();
            $is_enabled = $field->is_enabled();
        } else if (is_object($field) && isset($field->ID)) {
            // WP_Post object
            $field_id = $field->ID;
            $field_title = $field->post_title;
            $field_label = get_post_meta($field_id, '_b2bsk_field_label', true) ?: $field_title;
            $field_type = get_post_meta($field_id, '_b2bsk_field_type', true);
            $is_required = get_post_meta($field_id, '_b2bsk_field_required', true) === 'yes';
            $is_enabled = get_post_meta($field_id, '_b2bsk_field_enabled', true) !== 'no';
        } else {
            // Invalid field object
            return '';
        }

        $edit_link = get_edit_post_link($field_id);
        ob_start();
        ?>
        <tr class="field-item b2bsk-field-item" data-field-id="<?php echo intval($field_id); ?>">
            <td class="column-cb">
                <span class="dashicons dashicons-move field-handle" style="color: #666; cursor: move;" title="<?php esc_attr_e('Drag to reorder', 'b2b-sales-kit'); ?>"></span>
            </td>
            <td class="column-title">
                <strong><a href="<?php echo esc_url($edit_link); ?>"><?php echo esc_html($field_title); ?></a></strong>
                <?php if ($field_label && $field_label !== $field_title): ?>
                    <br><span class="b2bsk-field-label"><?php echo esc_html($field_label); ?></span>
                <?php endif; ?>
            </td>
            <td class="column-field_type">
                <span class="b2bsk-field-type"><?php echo esc_html(ucfirst(str_replace('_', ' ', $field_type))); ?></span>
            </td>
            <td class="column-required">
                <?php if ($is_required): ?>
                    <span class="dashicons dashicons-yes b2bsk-required-icon" title="<?php esc_attr_e('Required', 'b2b-sales-kit'); ?>"></span>
                <?php else: ?>
                    <span class="dashicons dashicons-minus b2bsk-optional-icon" title="<?php esc_attr_e('Optional', 'b2b-sales-kit'); ?>"></span>
                <?php endif; ?>
            </td>
            <td class="column-status">
                <?php 
                $status_class = $is_enabled ? 'b2bsk-status-enabled' : 'b2bsk-status-disabled';
                $status_text = $is_enabled ? __('Enabled', 'b2b-sales-kit') : __('Disabled', 'b2b-sales-kit');
                ?>
                <button class="b2bsk-status-toggle <?php echo esc_attr($status_class); ?>" 
                        data-field-id="<?php echo intval($field_id); ?>" 
                        data-nonce="<?php echo wp_create_nonce('b2bsk_custom_fields_admin'); ?>" 
                        title="<?php esc_attr_e('Click to toggle status', 'b2b-sales-kit'); ?>">
                    <?php echo esc_html($status_text); ?>
                </button>
            </td>
            <td class="column-fields_count">
                <div class="row-actions">
                    <span class="edit"><a href="<?php echo esc_url($edit_link); ?>"><?php _e('Edit', 'b2b-sales-kit'); ?></a></span>
                    <?php if (!$is_ungrouped): ?>
                        <span class="remove"> | <a href="#" class="b2bsk-remove-field" data-field-id="<?php echo intval($field_id); ?>"><?php _e('Remove', 'b2b-sales-kit'); ?></a></span>
                    <?php endif; ?>
                    <span class="trash"> | <a href="<?php echo esc_url(get_delete_post_link($field_id)); ?>" class="submitdelete"><?php _e('Trash', 'b2b-sales-kit'); ?></a></span>
                </div>
            </td>
        </tr>
        <?php
        return ob_get_clean();
    }

    private function render_field_item_html($field, $is_ungrouped, $group_id) {
        // Handle both field objects and WP_Post objects
        if (is_object($field) && method_exists($field, 'get_id')) {
            // B2BSK_Custom_Field object
            $field_id = $field->get_id();
            $field_title = $field->get_title();
            $field_label = $field->get_label();
            $field_type = $field->get_type();
            $is_required = $field->is_required();
            $is_enabled = $field->is_enabled();
        } else if (is_object($field) && isset($field->ID)) {
            // WP_Post object
            $field_id = $field->ID;
            $field_title = $field->post_title;
            $field_label = get_post_meta($field_id, '_b2bsk_field_label', true) ?: $field_title;
            $field_type = get_post_meta($field_id, '_b2bsk_field_type', true);
            $is_required = get_post_meta($field_id, '_b2bsk_field_required', true) === 'yes';
            $is_enabled = get_post_meta($field_id, '_b2bsk_field_enabled', true) !== 'no';
        } else {
            // Invalid field object
            return '';
        }

        $edit_link = get_edit_post_link($field_id);
        $row_classes = ['field-item', 'b2bsk-field-item'];
        ob_start();
        ?>
        <tr class="<?php echo implode(' ', $row_classes); ?>" data-field-id="<?php echo intval($field_id); ?>" data-group-id="<?php echo esc_attr($group_id); ?>">
            <td class="title column-title has-row-actions column-primary">
                <span class="field-title-prefix">&mdash; </span><strong><a href="<?php echo esc_url($edit_link); ?>"><?php echo esc_html($field_title); ?></a></strong>
                <?php if ($field_label && $field_label !== $field_title): ?>
                    <br><span class="b2bsk-field-label"><?php echo esc_html($field_label); ?></span>
                <?php endif; ?>
                <div class="row-actions">
                    <span class="edit"><a href="<?php echo esc_url($edit_link); ?>"><?php _e('Edit', 'b2b-sales-kit'); ?></a></span>
                    <?php if (!$is_ungrouped): ?>
                        <span class="remove"> | <a href="#" class="b2bsk-remove-field" data-field-id="<?php echo intval($field_id); ?>"><?php _e('Remove from Group', 'b2b-sales-kit'); ?></a></span>
                    <?php endif; ?>
                    <span class="trash"> | <a href="<?php echo esc_url(get_delete_post_link($field_id)); ?>" class="submitdelete"><?php _e('Trash', 'b2b-sales-kit'); ?></a></span>
                </div>
            </td>
            <td class="field_type column-field_type">
                <span class="b2bsk-field-type"><?php echo esc_html(ucfirst(str_replace('_', ' ', $field_type))); ?></span>
            </td>
            <td class="required column-required">
                <?php if ($is_required): ?>
                    <span class="dashicons dashicons-yes b2bsk-required-icon" title="<?php esc_attr_e('Required', 'b2b-sales-kit'); ?>"></span>
                <?php else: ?>
                    <span class="dashicons dashicons-minus b2bsk-optional-icon" title="<?php esc_attr_e('Optional', 'b2b-sales-kit'); ?>"></span>
                <?php endif; ?>
            </td>
            <td class="status column-status">
                <?php 
                $status_class = $is_enabled ? 'b2bsk-status-enabled' : 'b2bsk-status-disabled';
                $status_text = $is_enabled ? __('Enabled', 'b2b-sales-kit') : __('Disabled', 'b2b-sales-kit');
                ?>
                <button class="b2bsk-status-toggle <?php echo esc_attr($status_class); ?>" 
                        data-field-id="<?php echo intval($field_id); ?>" 
                        data-nonce="<?php echo wp_create_nonce('b2bsk_custom_fields_admin'); ?>" 
                        title="<?php esc_attr_e('Click to toggle status', 'b2b-sales-kit'); ?>">
                    <?php echo esc_html($status_text); ?>
                </button>
            </td>
            <td class="sort_order column-sort_order">
                <?php
                $order = get_post_meta($field_id, '_b2bsk_field_sort_order', true);
                $order = $order ? intval($order) : 0;
                $context = get_post_meta($field_id, '_b2bsk_field_context', true);
                ?>
                <span class="b2bsk-sort-handle" data-field-id="<?php echo intval($field_id); ?>" data-context="<?php echo esc_attr($context); ?>" title="<?php esc_attr_e('Drag to reorder', 'b2b-sales-kit'); ?>">
                    <span class="dashicons dashicons-sort"></span>
                    <span class="b2bsk-order-number"><?php echo intval($order); ?></span>
                </span>
            </td>
            <td class="fields_count column-fields_count">
                <span class="dashicons dashicons-admin-post" title="<?php esc_attr_e('Field', 'b2b-sales-kit'); ?>"></span>
            </td>
        </tr>
        <?php
        return ob_get_clean();
    }

    public function no_items() {
        ?>
        <div class="b2bsk-empty-state">
            <div class="b2bsk-empty-icon">
                <span class="dashicons dashicons-groups"></span>
            </div>
            <h3><?php _e('No field groups yet', 'b2b-sales-kit'); ?></h3>
            <p><?php _e('Create your first field group to organize your custom fields.', 'b2b-sales-kit'); ?></p>
            <button type="button" class="button button-primary b2bsk-create-group-btn">
                <?php _e('Create First Group', 'b2b-sales-kit'); ?>
            </button>
        </div>
        <?php
    }

    protected function column_default($item, $column_name) {
        return '';
    }

    /**
     * Get table classes
     * 
     * @return array Table CSS classes
     */
    protected function get_table_classes() {
        return array_merge(parent::get_table_classes(), ['b2bsk-groups-table', 'b2bsk-fields-table']);
    }

    /**
     * Display the table
     */
    public function display() {
        $singular = $this->_args['singular'];

        $this->display_tablenav('top');
        
        $this->screen->render_screen_reader_content('heading_list');
        ?>
        <table class="wp-list-table <?php echo implode(' ', $this->get_table_classes()); ?>">
            <thead>
            <tr>
                <?php $this->print_column_headers(); ?>
            </tr>
            </thead>

            <tbody id="the-list"<?php
                if ($singular) {
                    echo " data-wp-lists='list:$singular'";
                } ?>
            >
                <?php $this->display_rows_or_placeholder(); ?>
            </tbody>
        </table>
        <?php
        
        $this->display_tablenav('bottom');
    }

    private function render_empty_group_drop_zone($group_id) {
        ob_start();
        ?>
        <tr class="field-item b2bsk-field-item b2bsk-empty-drop-zone" data-field-id="0" data-group-id="<?php echo esc_attr($group_id); ?>">
            <td class="title column-title has-row-actions column-primary">
                <span class="dashicons dashicons-plus-alt2" style="color: #ccc; margin-right: 8px;"></span>
                <span class="b2bsk-drop-zone-text"><?php _e('Drop fields here or drag from ungrouped fields below', 'b2b-sales-kit'); ?></span>
            </td>
            <td class="field_type column-field_type"><?php _e('Drop Zone', 'b2b-sales-kit'); ?></td>
            <td class="required column-required">—</td>
            <td class="status column-status">—</td>
            <td class="sort_order column-sort_order">—</td>
            <td class="fields_count column-fields_count">—</td>
        </tr>
        <?php
        return ob_get_clean();
    }
}

<?php
/**
 * Field Metaboxes Handler
 * 
 * Context-aware metaboxes for custom fields
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Admin
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

use B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Cache;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Field Metaboxes Class
 */
class B2BSK_Field_Metaboxes {

    /**
     * Registered contexts
     * @var array
     */
    private $contexts;

    /**
     * Constructor
     * 
     * @param array $contexts Registered contexts
     */
    public function __construct($contexts) {
        $this->contexts = $contexts;
    }

    /**
     * Initialize metaboxes
     */
    public function init() {
        add_action('add_meta_boxes_b2bsk_custom_field', [$this, 'add_metaboxes']);
        add_action('save_post_b2bsk_custom_field', [$this, 'save_metaboxes']);
    }

    /**
     * Add metaboxes to custom field post type
     * 
     * @param WP_Post $post Current post object
     */
    public function add_metaboxes($post) {
        // Core field settings metabox
        add_meta_box(
            'b2bsk-field-settings',
            __('Field Settings', 'b2b-sales-kit'),
            [$this, 'render_field_settings_metabox'],
            'b2bsk_custom_field',
            'normal',
            'high'
        );

        // Validation rules metabox
        add_meta_box(
            'b2bsk-field-validation',
            __('Validation Rules', 'b2b-sales-kit'),
            [$this, 'render_validation_metabox'],
            'b2bsk_custom_field',
            'side',
            'default'
        );

        // Display options metabox
        add_meta_box(
            'b2bsk-field-display',
            __('Display Options', 'b2b-sales-kit'),
            [$this, 'render_display_metabox'],
            'b2bsk_custom_field',
            'side',
            'default'
        );

        // Field group assignment metabox
        add_meta_box(
            'b2bsk-field-group',
            __('Field Group', 'b2b-sales-kit'),
            [$this, 'render_field_group_metabox'],
            'b2bsk_custom_field',
            'side',
            'default'
        );

        // Field preview metabox
        add_meta_box(
            'b2bsk-field-preview',
            __('Field Preview', 'b2b-sales-kit'),
            [$this, 'render_preview_metabox'],
            'b2bsk_custom_field',
            'side',
            'high'
        );

        // Role visibility metabox (only for registration context)
        $context = get_post_meta($post->ID, '_b2bsk_field_context', true);
        if ($context === 'registration') {
            add_meta_box(
                'b2bsk-field-role-visibility',
                __('Role Visibility', 'b2b-sales-kit'),
                [$this, 'render_role_visibility_metabox'],
                'b2bsk_custom_field',
                'normal',
                'default'
            );
        }
    }

    /**
     * Render field settings metabox
     * 
     * @param WP_Post $post Current post object
     */
    public function render_field_settings_metabox($post) {
        // Nonce for security
        \wp_nonce_field('b2bsk_field_settings', 'b2bsk_field_nonce');

        // Get current values
        $field_type = \get_post_meta($post->ID, '_b2bsk_field_type', true) ?: 'text';
        // For context, prioritize URL parameter for new fields, then post meta, then default
        $url_context = sanitize_key($_GET['context'] ?? '');
        $meta_context = \get_post_meta($post->ID, '_b2bsk_field_context', true);
        $field_context = $meta_context ?: ($url_context ?: 'registration');
        $field_label = \get_post_meta($post->ID, '_b2bsk_field_label', true) ?: $post->post_title;
        $field_placeholder = \get_post_meta($post->ID, '_b2bsk_field_placeholder', true);
        $field_options = \get_post_meta($post->ID, '_b2bsk_field_options', true);
        $field_default = \get_post_meta($post->ID, '_b2bsk_field_default', true);
        $field_required = \get_post_meta($post->ID, '_b2bsk_field_required', true) === 'yes';
        $field_enabled = \get_post_meta($post->ID, '_b2bsk_field_enabled', true) !== 'no';

        ?>
        <div class="b2bsk-metabox-wrapper">
            <table class="form-table b2bsk-field-settings">
                <tbody>
                    <tr>
                        <th scope="row">
                            <label for="field_context"><?php _e('Display Context', 'b2b-sales-kit'); ?></label>
                        </th>
                        <td>
                            <select id="field_context" name="field_context" class="b2bsk-field-context-selector">
                                <?php foreach ($this->contexts as $context_key => $context_obj): ?>
                                    <option value="<?php echo \esc_attr($context_key); ?>" <?php \selected($field_context, $context_key); ?>>
                                        <?php echo \esc_html($context_obj->get_context_label()); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">
                                <?php _e('Choose where this field should appear.', 'b2b-sales-kit'); ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="field_type"><?php _e('Field Type', 'b2b-sales-kit'); ?></label>
                        </th>
                        <td>
                            <select id="field_type" name="field_type" class="b2bsk-field-type-selector">
                                <?php
                                $field_types = [
                                    'text' => __('Text', 'b2b-sales-kit'),
                                    'textarea' => __('Textarea', 'b2b-sales-kit'),
                                    'select' => __('Select Dropdown', 'b2b-sales-kit'),
                                    'multiselect' => __('Multi-Select', 'b2b-sales-kit'),
                                    'radio' => __('Radio Buttons', 'b2b-sales-kit'),
                                    'checkbox' => __('Single Checkbox', 'b2b-sales-kit'),
                                    'checkboxes' => __('Multiple Checkboxes', 'b2b-sales-kit'),
                                    'number' => __('Number', 'b2b-sales-kit'),
                                    'email' => __('Email', 'b2b-sales-kit'),
                                    'tel' => __('Phone', 'b2b-sales-kit'),
                                    'url' => __('URL', 'b2b-sales-kit'),
                                    'date' => __('Date', 'b2b-sales-kit'),
                                    'time' => __('Time', 'b2b-sales-kit'),
                                    'file' => __('File Upload', 'b2b-sales-kit'),
                                    'password' => __('Password', 'b2b-sales-kit'),
                                    'hidden' => __('Hidden', 'b2b-sales-kit'),
                                ];

                                foreach ($field_types as $value => $label) {
                                    printf(
                                        '<option value="%s"%s>%s</option>',
                                        \esc_attr($value),
                                        selected($field_type, $value, false),
                                        \esc_html($label)
                                    );
                                }
                                ?>
                            </select>
                            <p class="description">
                                <?php _e('Select the type of input field to display.', 'b2b-sales-kit'); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="field_label"><?php _e('Field Label', 'b2b-sales-kit'); ?></label>
                        </th>
                        <td>
                            <input type="text" id="field_label" name="field_label" 
                                   value="<?php echo \esc_attr($field_label); ?>" class="regular-text" />
                            <p class="description">
                                <?php _e('The label displayed to users.', 'b2b-sales-kit'); ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr class="b2bsk-options-row" style="display: none;">
                        <th scope="row">
                            <label for="field_options"><?php _e('Field Options', 'b2b-sales-kit'); ?></label>
                        </th>
                        <td>
                            <textarea id="field_options" name="field_options" rows="8" class="large-text"><?php echo \esc_textarea($field_options); ?></textarea>
                            <p class="description">
                                <?php _e('Enter one option per line. For different values and labels, use: value|Label', 'b2b-sales-kit'); ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="field_placeholder"><?php _e('Placeholder Text', 'b2b-sales-kit'); ?></label>
                        </th>
                        <td>
                            <input type="text" id="field_placeholder" name="field_placeholder" 
                                   value="<?php echo \esc_attr($field_placeholder); ?>" class="regular-text" />
                            <p class="description">
                                <?php _e('Placeholder text shown inside the field.', 'b2b-sales-kit'); ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="field_default"><?php _e('Default Value', 'b2b-sales-kit'); ?></label>
                        </th>
                        <td>
                            <input type="text" id="field_default" name="field_default" 
                                   value="<?php echo \esc_attr($field_default); ?>" class="regular-text" />
                            <p class="description">
                                <?php _e('Default value for the field.', 'b2b-sales-kit'); ?>
                            </p>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div class="b2bsk-field-toggles">
                <label class="b2bsk-toggle-wrapper">
                    <input type="checkbox" name="field_enabled" value="yes" <?php checked($field_enabled); ?> />
                    <span class="b2bsk-toggle-label"><?php _e('Enable this field', 'b2b-sales-kit'); ?></span>
                </label>

                <label class="b2bsk-toggle-wrapper">
                    <input type="checkbox" name="field_required" value="yes" <?php checked($field_required); ?> />
                    <span class="b2bsk-toggle-label"><?php _e('Make this field required', 'b2b-sales-kit'); ?></span>
                </label>
            </div>
        </div>
        <?php
    }

    /**
     * Render validation metabox
     * 
     * @param WP_Post $post Current post object
     */
    public function render_validation_metabox($post) {
        $validation_rules = \get_post_meta($post->ID, '_b2bsk_field_validation_rules', true) ?: [];

        ?>
        <div class="b2bsk-validation-wrapper">
            <p class="description"><?php _e('Set validation rules for this field.', 'b2b-sales-kit'); ?></p>

            <div class="validation-option checkbox-option" data-types="text,textarea,email">
                <label>
                    <input type="checkbox" name="validation_rules[required]" value="1" 
                           <?php checked(isset($validation_rules['required'])); ?> />
                    <?php _e('Required field', 'b2b-sales-kit'); ?>
                </label>
            </div>

            <div class="validation-option" data-types="text,textarea">
                <label for="min_length"><?php _e('Minimum Length:', 'b2b-sales-kit'); ?></label>
                <input type="number" id="min_length" name="validation_rules[min_length]" 
                       value="<?php echo \esc_attr($validation_rules['min_length'] ?? ''); ?>" 
                       min="0" class="small-text" />
            </div>

            <div class="validation-option" data-types="text,textarea">
                <label for="max_length"><?php _e('Maximum Length:', 'b2b-sales-kit'); ?></label>
                <input type="number" id="max_length" name="validation_rules[max_length]" 
                       value="<?php echo \esc_attr($validation_rules['max_length'] ?? ''); ?>" 
                       min="1" class="small-text" />
            </div>

            <div class="validation-option" data-types="text,email,url">
                <label for="pattern"><?php _e('Custom Pattern (Regex):', 'b2b-sales-kit'); ?></label>
                <input type="text" id="pattern" name="validation_rules[pattern]" 
                       value="<?php echo \esc_attr($validation_rules['pattern'] ?? ''); ?>" 
                       class="regular-text" />
                <p class="description"><?php _e('Regular expression pattern for validation.', 'b2b-sales-kit'); ?></p>
            </div>
        </div>
        <?php
    }

    /**
     * Render display options metabox
     * 
     * @param WP_Post $post Current post object
     */
    public function render_display_metabox($post) {
        $css_class = \get_post_meta($post->ID, '_b2bsk_field_css_class', true);
        $width = \get_post_meta($post->ID, '_b2bsk_field_width', true) ?: 'full';
        $show_on_account = \get_post_meta($post->ID, '_b2bsk_field_show_on_account', true) === 'yes';
        $show_on_order = \get_post_meta($post->ID, '_b2bsk_field_show_on_order', true) === 'yes';

        ?>
        <div class="b2bsk-display-options">
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="field_css_class"><?php _e('CSS Class', 'b2b-sales-kit'); ?></label>
                    </th>
                    <td>
                        <input type="text" id="field_css_class" name="field_css_class" 
                               value="<?php echo \esc_attr($css_class); ?>" class="regular-text" />
                        <p class="description"><?php _e('Additional CSS classes.', 'b2b-sales-kit'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="field_width"><?php _e('Field Width', 'b2b-sales-kit'); ?></label>
                    </th>
                    <td>
                        <select id="field_width" name="field_width">
                            <option value="full" <?php selected($width, 'full'); ?>><?php _e('Full Width', 'b2b-sales-kit'); ?></option>
                            <option value="half" <?php selected($width, 'half'); ?>><?php _e('Half Width', 'b2b-sales-kit'); ?></option>
                            <option value="third" <?php selected($width, 'third'); ?>><?php _e('One Third', 'b2b-sales-kit'); ?></option>
                        </select>
                    </td>
                </tr>
            </table>

            <div class="b2bsk-display-toggles">
                <label class="b2bsk-toggle-wrapper">
                    <input type="checkbox" name="show_on_account" value="yes" <?php checked($show_on_account); ?> />
                    <span class="b2bsk-toggle-label"><?php _e('Show in My Account', 'b2b-sales-kit'); ?></span>
                </label>

                <label class="b2bsk-toggle-wrapper">
                    <input type="checkbox" name="show_on_order" value="yes" <?php checked($show_on_order); ?> />
                    <span class="b2bsk-toggle-label"><?php _e('Show in Order Details', 'b2b-sales-kit'); ?></span>
                </label>
            </div>
        </div>
        <?php
    }

    /**
     * Render field preview metabox
     * 
     * @param WP_Post $post Current post object
     */
    public function render_preview_metabox($post) {
        ?>
        <div class="b2bsk-field-preview">
            <p class="description"><?php _e('Live preview of how your field will appear:', 'b2b-sales-kit'); ?></p>
            <div id="b2bsk-preview-container" class="b2bsk-preview-area">
                <!-- Preview will be populated by JavaScript -->
                <div class="b2bsk-preview-placeholder">
                    <p><?php _e('Configure field settings to see preview', 'b2b-sales-kit'); ?></p>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Save metabox data
     * 
     * @param int $post_id Post ID
     */
    public function save_metaboxes($post_id) {
        // Security checks
        if (!isset($_POST['b2bsk_field_nonce']) || 
            !\wp_verify_nonce($_POST['b2bsk_field_nonce'], 'b2bsk_field_settings')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!\current_user_can('edit_post', $post_id)) {
            return;
        }

        // Sanitize and save field data
        $field_data = [
            '_b2bsk_field_type' => \sanitize_text_field($_POST['field_type'] ?? 'text'),
            '_b2bsk_field_context' => \sanitize_text_field($_POST['field_context'] ?? 'registration'),
            '_b2bsk_field_label' => \sanitize_text_field($_POST['field_label'] ?? ''),
            '_b2bsk_field_placeholder' => \sanitize_text_field($_POST['field_placeholder'] ?? ''),
            '_b2bsk_field_default' => \sanitize_text_field($_POST['field_default'] ?? ''),
            '_b2bsk_field_options' => $this->sanitize_field_options($_POST['field_options'] ?? ''),
            '_b2bsk_field_required' => isset($_POST['field_required']) ? 'yes' : 'no',
            '_b2bsk_field_enabled' => isset($_POST['field_enabled']) ? 'yes' : 'no',
            '_b2bsk_field_show_on_account' => isset($_POST['show_on_account']) ? 'yes' : 'no',
            '_b2bsk_field_show_on_order' => isset($_POST['show_on_order']) ? 'yes' : 'no',
            '_b2bsk_field_css_class' => \sanitize_text_field($_POST['field_css_class'] ?? ''),
            '_b2bsk_field_width' => \sanitize_text_field($_POST['field_width'] ?? 'full'),
        ];

        // Save validation rules
        if (isset($_POST['validation_rules']) && \is_array($_POST['validation_rules'])) {
            $validation_rules = [];
            foreach ($_POST['validation_rules'] as $rule => $value) {
                switch ($rule) {
                    case 'required':
                        $validation_rules[$rule] = (bool) $value;
                        break;
                    case 'min_length':
                    case 'max_length':
                        $validation_rules[$rule] = \absint($value);
                        break;
                    case 'pattern':
                        $validation_rules[$rule] = \sanitize_text_field($value);
                        break;
                }
            }
            $field_data['_b2bsk_field_validation_rules'] = $validation_rules;
        }

        // Save all field data
        foreach ($field_data as $key => $value) {
            \update_post_meta($post_id, $key, $value);
        }

        // Handle field group assignment
        $field_group = \absint($_POST['b2bsk_field_group'] ?? 0);
        if ($field_group > 0) {
            // Assign to group
            \wp_set_object_terms($post_id, [$field_group], 'b2bsk_field_group', false);
        } else {
            // Remove from all groups (make ungrouped)
            \wp_set_object_terms($post_id, [], 'b2bsk_field_group');
        }

        // Handle role visibility settings (only for registration context)
        $context = $field_data['_b2bsk_field_context'] ?? 'registration';
        if ($context === 'registration') {
            // Save role visibility mode
            $visibility_mode = \sanitize_text_field($_POST['_b2bsk_field_role_visibility_mode'] ?? 'all');
            \update_post_meta($post_id, '_b2bsk_field_role_visibility_mode', $visibility_mode);

            // Save allowed roles
            $allowed_roles = [];
            if (isset($_POST['_b2bsk_field_allowed_roles']) && \is_array($_POST['_b2bsk_field_allowed_roles'])) {
                $allowed_roles = array_map('absint', $_POST['_b2bsk_field_allowed_roles']);
                $allowed_roles = array_filter($allowed_roles); // Remove zeros
            }
            \update_post_meta($post_id, '_b2bsk_field_allowed_roles', maybe_serialize($allowed_roles));

            // Save required for roles
            $required_for_roles = [];
            if (isset($_POST['_b2bsk_field_required_for_roles']) && \is_array($_POST['_b2bsk_field_required_for_roles'])) {
                $required_for_roles = array_map('absint', $_POST['_b2bsk_field_required_for_roles']);
                $required_for_roles = array_filter($required_for_roles); // Remove zeros
            }
            \update_post_meta($post_id, '_b2bsk_field_required_for_roles', maybe_serialize($required_for_roles));
        }

        // Update post title if label was changed
        if (!empty($_POST['field_label']) && $_POST['field_label'] !== \get_the_title($post_id)) {
            \wp_update_post([
                'ID' => $post_id,
                'post_title' => \sanitize_text_field($_POST['field_label'])
            ]);
        }

        // Clear related caches
        if (class_exists('B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Cache')) {
            $field_cache = new B2BSK_Field_Cache();
            $field_cache->clear_context($field_data['_b2bsk_field_context']);
        }
    }

    /**
     * Sanitize field options
     * 
     * @param string $options Raw options string
     * @return string Sanitized options
     */
    private function sanitize_field_options($options) {
        if (empty($options)) {
            return '';
        }

        $lines = explode("\n", $options);
        $sanitized = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (!empty($line)) {
                if (strpos($line, '|') !== false) {
                    list($value, $label) = explode('|', $line, 2);
                    $sanitized[] = \sanitize_key(trim($value)) . '|' . \sanitize_text_field(trim($label));
                } else {
                    $sanitized[] = \sanitize_text_field($line);
                }
            }
        }

        return implode("\n", $sanitized);
    }

    /**
     * Render field group metabox
     * 
     * @param WP_Post $post Current post object
     */
    public function render_field_group_metabox($post) {
        // Get current field context
        $context = \get_post_meta($post->ID, '_b2bsk_field_context', true) ?: 'registration';
        
        // Get current group assignment
        $assigned_groups = \wp_get_object_terms($post->ID, 'b2bsk_field_group', ['fields' => 'ids']);
        $current_group = !empty($assigned_groups) ? $assigned_groups[0] : '';
        
        // Get available groups for this context
        $groups = \get_terms([
            'taxonomy' => 'b2bsk_field_group',
            'hide_empty' => false,
            'meta_query' => [
                [
                    'key' => '_b2bsk_group_context',
                    'value' => $context,
                    'compare' => '='
                ]
            ],
            'orderby' => 'meta_value_num',
            'meta_key' => '_b2bsk_group_sort_order',
            'order' => 'ASC'
        ]);
        
        ?>
        <div class="b2bsk-field-group-selector">
            <p class="description"><?php _e('Assign this field to a group for better organization.', 'b2b-sales-kit'); ?></p>
            
            <table class="form-table">
                <tr>
                    <td>
                        <select name="b2bsk_field_group" id="b2bsk-field-group" style="width: 100%;">
                            <option value=""><?php _e('No Group (Ungrouped)', 'b2b-sales-kit'); ?></option>
                            <?php if (!empty($groups)): ?>
                                <?php foreach ($groups as $group): ?>
                                    <option value="<?php echo \esc_attr($group->term_id); ?>" <?php \selected($current_group, $group->term_id); ?>>
                                        <?php echo \esc_html($group->name); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </td>
                </tr>
                <?php if (empty($groups)): ?>
                <tr>
                    <td>
                        <p class="description">
                            <?php 
                            printf(
                                __('No groups found for the %s context. <a href="%s">Create a field group</a> first.', 'b2b-sales-kit'),
                                '<strong>' . \esc_html(\ucfirst($context)) . '</strong>',
                                admin_url('admin.php?page=b2bsk-custom-fields&tab=groups&context=' . $context)
                            ); 
                            ?>
                        </p>
                    </td>
                </tr>
                <?php endif; ?>
            </table>
        </div>
        <?php
    }

    /**
     * Render role visibility metabox
     * 
     * @param WP_Post $post Current post object
     */
    public function render_role_visibility_metabox($post) {
        // Get current role visibility settings
        $visibility_mode = get_post_meta($post->ID, '_b2bsk_field_role_visibility_mode', true) ?: 'all';
        $allowed_roles = get_post_meta($post->ID, '_b2bsk_field_allowed_roles', true);
        $allowed_roles = $allowed_roles ? maybe_unserialize($allowed_roles) : [];
        $required_for_roles = get_post_meta($post->ID, '_b2bsk_field_required_for_roles', true);
        $required_for_roles = $required_for_roles ? maybe_unserialize($required_for_roles) : [];

        // Get all available registration roles
        $registration_roles = get_posts([
            'post_type' => 'b2bsk_reg_role',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'menu_order',
            'order' => 'ASC'
        ]);

        ?>
        <div class="b2bsk-role-visibility-container">
            <p class="description"><?php _e('Configure which registration roles can see and are required to fill this field.', 'b2b-sales-kit'); ?></p>
            
            <table class="form-table">
                <!-- Visibility Mode -->
                <tr>
                    <th scope="row">
                        <label for="b2bsk-visibility-mode"><?php _e('Visibility Mode', 'b2b-sales-kit'); ?></label>
                    </th>
                    <td>
                        <select name="_b2bsk_field_role_visibility_mode" id="b2bsk-visibility-mode" class="regular-text">
                            <option value="all" <?php selected($visibility_mode, 'all'); ?>>
                                <?php _e('Visible to All Roles', 'b2b-sales-kit'); ?>
                            </option>
                            <option value="specific" <?php selected($visibility_mode, 'specific'); ?>>
                                <?php _e('Visible to Specific Roles', 'b2b-sales-kit'); ?>
                            </option>
                        </select>
                        <p class="description"><?php _e('Choose whether this field is visible to all registration roles or only specific ones.', 'b2b-sales-kit'); ?></p>
                    </td>
                </tr>

                <!-- Role Selection (shown when specific mode is selected) -->
                <tr class="b2bsk-specific-roles-row" style="<?php echo $visibility_mode === 'specific' ? '' : 'display: none;'; ?>">
                    <th scope="row">
                        <label><?php _e('Allowed Roles', 'b2b-sales-kit'); ?></label>
                    </th>
                    <td>
                        <?php if (!empty($registration_roles)): ?>
                            <div class="b2bsk-role-checkboxes">
                                <?php foreach ($registration_roles as $role): ?>
                                    <label class="b2bsk-role-checkbox">
                                        <input type="checkbox" 
                                               name="_b2bsk_field_allowed_roles[]" 
                                               value="<?php echo esc_attr($role->ID); ?>"
                                               <?php checked(in_array($role->ID, $allowed_roles)); ?> />
                                        <span class="role-title"><?php echo esc_html($role->post_title); ?></span>
                                        <?php
                                        $description = get_post_meta($role->ID, '_b2bsk_reg_role_description', true);
                                        if ($description): ?>
                                            <span class="role-description"><?php echo esc_html(wp_trim_words($description, 8)); ?></span>
                                        <?php endif; ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="description">
                                <?php printf(
                                    __('No registration roles found. <a href="%s">Create registration roles</a> first.', 'b2b-sales-kit'),
                                    admin_url('edit.php?post_type=b2bsk_reg_role')
                                ); ?>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>

                <!-- Role-Specific Requirements -->
                <?php if (!empty($registration_roles)): ?>
                <tr>
                    <th scope="row">
                        <label><?php _e('Required for Roles', 'b2b-sales-kit'); ?></label>
                    </th>
                    <td>
                        <div class="b2bsk-role-requirements">
                            <p class="description"><?php _e('Select roles for which this field is required (field must also be visible to the role).', 'b2b-sales-kit'); ?></p>
                            <div class="b2bsk-role-checkboxes">
                                <?php foreach ($registration_roles as $role): ?>
                                    <label class="b2bsk-role-checkbox">
                                        <input type="checkbox" 
                                               name="_b2bsk_field_required_for_roles[]" 
                                               value="<?php echo esc_attr($role->ID); ?>"
                                               <?php checked(in_array($role->ID, $required_for_roles)); ?> />
                                        <span class="role-title"><?php echo esc_html($role->post_title); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </td>
                </tr>
                <?php endif; ?>
            </table>

            <!-- Role Summary -->
            <?php if (!empty($registration_roles)): ?>
            <div class="b2bsk-role-summary" style="margin-top: 15px; padding: 10px; background: #f6f7f7; border-radius: 4px;">
                <h4 style="margin: 0 0 10px 0;"><?php _e('Role Summary', 'b2b-sales-kit'); ?></h4>
                <div id="b2bsk-role-summary-content">
                    <!-- JavaScript will populate this -->
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- JavaScript for dynamic behavior -->
        <script type="text/javascript">
        jQuery(document).ready(function($) {
            // Toggle specific roles visibility
            function toggleSpecificRoles() {
                var mode = $('#b2bsk-visibility-mode').val();
                if (mode === 'specific') {
                    $('.b2bsk-specific-roles-row').show();
                } else {
                    $('.b2bsk-specific-roles-row').hide();
                }
                updateRoleSummary();
            }

            // Update role summary
            function updateRoleSummary() {
                var mode = $('#b2bsk-visibility-mode').val();
                var visibleRoles = [];
                var requiredRoles = [];

                if (mode === 'all') {
                    visibleRoles = ['All registration roles'];
                } else {
                    $('input[name="_b2bsk_field_allowed_roles[]"]:checked').each(function() {
                        var roleTitle = $(this).siblings('.role-title').text();
                        visibleRoles.push(roleTitle);
                    });
                }

                $('input[name="_b2bsk_field_required_for_roles[]"]:checked').each(function() {
                    var roleTitle = $(this).siblings('.role-title').text();
                    requiredRoles.push(roleTitle);
                });

                var summary = '<p><strong>Visible to:</strong> ' + (visibleRoles.length ? visibleRoles.join(', ') : 'None') + '</p>';
                summary += '<p><strong>Required for:</strong> ' + (requiredRoles.length ? requiredRoles.join(', ') : 'None') + '</p>';

                $('#b2bsk-role-summary-content').html(summary);
            }

            // Event listeners
            $('#b2bsk-visibility-mode').on('change', toggleSpecificRoles);
            $('input[name="_b2bsk_field_allowed_roles[]"], input[name="_b2bsk_field_required_for_roles[]"]').on('change', updateRoleSummary);

            // Initialize
            toggleSpecificRoles();
        });
        </script>

        <!-- CSS for styling -->
        <style>
        .b2bsk-role-checkboxes {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 10px;
            margin-top: 10px;
        }
        .b2bsk-role-checkbox {
            display: flex;
            flex-direction: column;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background: #fff;
            cursor: pointer;
        }
        .b2bsk-role-checkbox:hover {
            background: #f9f9f9;
        }
        .b2bsk-role-checkbox input[type="checkbox"] {
            margin: 0 0 5px 0;
        }
        .b2bsk-role-checkbox .role-title {
            font-weight: bold;
            margin-bottom: 3px;
        }
        .b2bsk-role-checkbox .role-description {
            font-size: 0.9em;
            color: #666;
        }
        .b2bsk-role-summary {
            border: 1px solid #c3c4c7;
        }
        .b2bsk-role-summary h4 {
            color: #1d2327;
        }
        .b2bsk-role-summary p {
            margin: 5px 0;
        }
        </style>
        <?php
    }
}
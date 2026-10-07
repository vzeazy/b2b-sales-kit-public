<?php
/**
 * Group Management Admin Interface
 * 
 * Handles the field groups management UI and AJAX operations
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Admin
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Group Management Admin Class
 */
class B2BSK_Group_Management_Admin {

    /**
     * Group manager instance
     * @var \B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Group_Manager
     */
    private $group_manager;

    /**
     * Field manager instance
     * @var \B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Manager
     */
    private $field_manager;

    /**
     * Constructor
     */
    public function __construct() {
        // Get managers from module
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module) {
                $this->group_manager = $custom_fields_module->get_group_manager();
                $this->field_manager = $custom_fields_module->get_field_manager();
            }
        }
    }

    /**
     * Get available contexts from the module
     * 
     * @return array
     */
    private function get_available_contexts() {
        if (function_exists('b2bsk') && b2bsk()->get_core()) {
            $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
            if ($custom_fields_module && method_exists($custom_fields_module, 'get_available_contexts')) {
                return $custom_fields_module->get_available_contexts();
            }
        }
        
        // Fallback to default contexts
        return ['registration', 'checkout'];
    }

    /**
     * Initialize hooks
     */
    public function init() {
        // Register standalone field groups page
        add_action('admin_menu', [$this, 'add_admin_menu'], 20);
        
        // AJAX handlers
        add_action('wp_ajax_b2bsk_create_field_group', [$this, 'ajax_create_group']);
        add_action('wp_ajax_b2bsk_update_field_group', [$this, 'ajax_update_group']);
        add_action('wp_ajax_b2bsk_delete_field_group', [$this, 'ajax_delete_group']);
        add_action('wp_ajax_b2bsk_assign_field_to_group', [$this, 'ajax_assign_field']);
        add_action('wp_ajax_b2bsk_remove_field_from_group', [$this, 'ajax_remove_field']);
        add_action('wp_ajax_b2bsk_get_group_fields', [$this, 'ajax_get_group_fields']);
        add_action('wp_ajax_b2bsk_bulk_assign_fields', [$this, 'ajax_bulk_assign']);
        add_action('wp_ajax_b2bsk_update_group_order', [$this, 'ajax_update_group_order']);
        add_action('wp_ajax_b2bsk_update_field_order', [$this, 'ajax_update_field_order']);
        add_action('wp_ajax_b2bsk_group_field_search', [$this, 'ajax_group_field_search']);

        // Assets
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
    }

    /**
     * Add admin menu item
     */
    public function add_admin_menu() {
        add_submenu_page(
            'b2b-sales-kit',
            __('Field Groups', 'b2b-sales-kit'),
            __('Field Groups', 'b2b-sales-kit'),
            'manage_woocommerce',
            'b2bsk-field-groups',
            [$this, 'render_admin_page']
        );
    }

    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_scripts($hook) {
        // Only load on the standalone field groups page
        // For unified interface, scripts are handled by B2BSK_Custom_Fields_Unified_Admin
        $is_field_groups_page = ($hook === 'b2b-sales-kit_page_b2bsk-field-groups');
        
        if (!$is_field_groups_page) {
            return;
        }

        wp_enqueue_script('jquery-ui-sortable');
        wp_enqueue_script('jquery-ui-draggable');
        wp_enqueue_script('jquery-ui-droppable');

        wp_enqueue_script(
            'b2bsk-group-management',
            plugin_dir_url(__FILE__) . '../assets/js/admin-group-management.js',
            ['jquery', 'jquery-ui-sortable', 'jquery-ui-draggable', 'jquery-ui-droppable'],
            '1.0.0',
            true
        );

        wp_enqueue_style(
            'b2bsk-admin-unified-fields',
            plugin_dir_url(__FILE__) . '../assets/css/admin-unified-fields.css',
            ['dashicons'],
            '1.0.0'
        );

        // Localize script
        wp_localize_script('b2bsk-group-management', 'b2bskGroupManagement', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2bsk_group_management'),
            'strings' => [
                'confirmDelete' => __('Are you sure you want to delete this group? Fields in this group will become ungrouped.', 'b2b-sales-kit'),
                'confirmDeleteWithReassign' => __('Delete this group and move its fields to:', 'b2b-sales-kit'),
                'groupNameRequired' => __('Group name is required', 'b2b-sales-kit'),
                'createGroupError' => __('Failed to create group', 'b2b-sales-kit'),
                'updateGroupError' => __('Failed to update group', 'b2b-sales-kit'),
                'deleteGroupError' => __('Failed to delete group', 'b2b-sales-kit'),
                'loading' => __('Loading...', 'b2b-sales-kit'),
                'saved' => __('Saved', 'b2b-sales-kit'),
                'error' => __('Error', 'b2b-sales-kit'),
            ]
        ]);
    }

    /**
     * Render group management interface for unified admin
     * 
     * @param string $context Current context (registration, checkout, quote)
     */
    public function render_group_management_interface($context = 'registration') {
        $this->render_interface($context, false, false, false, false); // No header, no context tabs, no embedded actions, no search filters
    }

    /**
     * Render the admin page
     */
    public function render_admin_page() {
        $current_context = isset($_GET['context']) ? sanitize_text_field($_GET['context']) : 'registration';
        $this->render_interface($current_context, true, true, true, true); // Include header, context tabs, embedded actions, and search filters
        ?>
        </div> <!-- Close .wrap div -->
        <?php
    }
    
    /**
     * Render the group management interface
     * 
     * @param string $current_context Current context
     * @param bool $include_header Whether to include the admin header
     * @param bool $include_context_tabs Whether to include context tabs
     * @param bool $include_embedded_actions Whether to include embedded action buttons
     * @param bool $include_search_filters Whether to include search/filter interface
     */
    private function render_interface($current_context = 'registration', $include_header = true, $include_context_tabs = true, $include_embedded_actions = true, $include_search_filters = true) {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('You do not have sufficient permissions to access this page.'));
        }

        $valid_contexts = ['registration', 'checkout', 'quote'];
        
        // Convert 'all' to 'registration' for backward compatibility
        if ($current_context === 'all' || !in_array($current_context, $valid_contexts)) {
            $current_context = 'registration';
        }

        // Get field counts for tab display (list table will handle the actual data)
        $field_counts = [];
        
        if ($this->field_manager) {
            $field_counts = $this->field_manager->get_field_statistics();
        }

        ?>
        <?php if ($include_header): ?>
        <div class="wrap">
            <h1 class="wp-heading-inline">
                <?php echo esc_html(get_admin_page_title()); ?>
            </h1>
            
            <div class="b2bsk-page-actions" style="margin: 15px 0; display: flex; gap: 10px; align-items: center;">
                <a href="#" class="button button-primary b2bsk-create-group-btn">
                    <span class="dashicons dashicons-plus-alt2"></span>
                    <?php _e('Add New Group', 'b2b-sales-kit'); ?>
                </a>
                
                <div class="b2bsk-group-controls" style="margin-left: auto; display: flex; gap: 8px;">
                    <button type="button" class="button b2bsk-expand-all-groups" title="<?php esc_attr_e('Expand all groups to show fields', 'b2b-sales-kit'); ?>">
                        <span class="dashicons dashicons-plus-alt2"></span>
                        <?php _e('Expand All', 'b2b-sales-kit'); ?>
                    </button>
                    <button type="button" class="button b2bsk-collapse-all-groups" title="<?php esc_attr_e('Collapse all groups to folder view', 'b2b-sales-kit'); ?>">
                        <span class="dashicons dashicons-minus-alt2"></span>
                        <?php _e('Collapse All', 'b2b-sales-kit'); ?>
                    </button>
                </div>
            </div>

            <hr class="wp-header-end">
        <?php elseif ($include_embedded_actions): ?>
        <div class="b2bsk-group-management-embedded">
            <!-- Add New Group button for embedded view -->
            <div class="b2bsk-page-actions" style="margin: 15px 0; display: flex; gap: 10px; align-items: center;">
                <a href="#" class="button button-primary b2bsk-create-group-btn">
                    <span class="dashicons dashicons-plus-alt2"></span>
                    <?php _e('Add New Group', 'b2b-sales-kit'); ?>
                </a>
                
                <div class="b2bsk-group-controls" style="margin-left: auto; display: flex; gap: 8px;">
                    <button type="button" class="button b2bsk-expand-all-groups" title="<?php esc_attr_e('Expand all groups to show fields', 'b2b-sales-kit'); ?>">
                        <span class="dashicons dashicons-plus-alt2"></span>
                        <?php _e('Expand All', 'b2b-sales-kit'); ?>
                    </button>
                    <button type="button" class="button b2bsk-collapse-all-groups" title="<?php esc_attr_e('Collapse all groups to folder view', 'b2b-sales-kit'); ?>">
                        <span class="dashicons dashicons-minus-alt2"></span>
                        <?php _e('Collapse All', 'b2b-sales-kit'); ?>
                    </button>
                </div>
            </div>
        <?php endif; ?>

            <?php if ($include_context_tabs): ?>
            <!-- Context Filter Tabs -->
            <div class="b2bsk-context-tabs-wrapper">
                <nav class="b2bsk-context-tabs" role="tablist" aria-label="<?php esc_attr_e('Select field context', 'b2b-sales-kit'); ?>">
                    <?php
                    $available_contexts = $this->get_available_contexts();
                    $context_metadata = [
                        'registration' => [
                            'label' => __('Registration Forms', 'b2b-sales-kit'),
                            'icon' => 'dashicons-admin-users'
                        ],
                        'checkout' => [
                            'label' => __('Checkout Forms', 'b2b-sales-kit'),
                            'icon' => 'dashicons-cart'
                        ],
                        'quote' => [
                            'label' => __('Quote Forms', 'b2b-sales-kit'),
                            'icon' => 'dashicons-format-quote'
                        ]
                    ];
                    
                    foreach ($available_contexts as $context_key):
                        if (!isset($context_metadata[$context_key])) continue;
                        $context_data = $context_metadata[$context_key];
                        $is_active = ($current_context === $context_key) || ($context_key === 'registration' && $current_context === 'all');
                    ?>
                    <a href="#" class="b2bsk-context-tab<?php echo $is_active ? ' active' : ''; ?>" 
                       data-context="<?php echo esc_attr($context_key); ?>" role="tab"
                       aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>">
                        <span class="dashicons <?php echo esc_attr($context_data['icon']); ?>"></span>
                        <span class="tab-text"><?php echo esc_html($context_data['label']); ?></span>
                        <?php if (isset($field_counts['contexts'][$context_key]['groups_count']) && $field_counts['contexts'][$context_key]['groups_count'] > 0): ?>
                            <span class="count"><?php echo intval($field_counts['contexts'][$context_key]['groups_count']); ?></span>
                        <?php endif; ?>
                    </a>
                    <?php endforeach; ?>
                </nav>
                <!-- Hidden input to store the selected context -->
                <input type="hidden" name="context" id="context-filter" value="<?php echo esc_attr($current_context === 'all' ? 'registration' : $current_context); ?>">
            </div>
            <?php endif; ?>

            <?php if ($include_search_filters): ?>
            <!-- Search and Filter Interface -->
            <?php
                $search_query = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
                $selected_status = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : 'all';
                $selected_required = isset($_GET['required']) ? sanitize_text_field($_GET['required']) : 'all';
                $selected_type = isset($_GET['field_type']) ? sanitize_text_field($_GET['field_type']) : 'all';
                $page_param = isset($_GET['page']) ? sanitize_text_field($_GET['page']) : 'b2bsk-field-groups';
                $tab_param  = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : '';
            ?>
            <form id="b2bsk-group-filters" method="get">
                <input type="hidden" name="page" value="<?php echo esc_attr($page_param); ?>" />
                <?php if ( !empty($tab_param) ) : ?>
                    <input type="hidden" name="tab" value="<?php echo esc_attr($tab_param); ?>" />
                <?php endif; ?>
            <div class="b2bsk-search-filters">
                <div class="b2bsk-search-row">
                    <div class="b2bsk-search-input-wrapper">
                        <input type="search" 
                               id="b2bsk-group-field-search" 
                               name="s"
                               value="<?php echo esc_attr($search_query); ?>"
                               placeholder="<?php _e('Search fields within groups...', 'b2b-sales-kit'); ?>" 
                               class="b2bsk-field-search-input">
                        <button type="submit" class="b2bsk-search-submit button">
                            <span class="dashicons dashicons-search"></span>
                        </button>
                    </div>
                    
                    <!-- Advanced Filters -->
                    <div class="b2bsk-quick-filters">
                        
                        <select name="field_type" id="group-type-filter" class="b2bsk-filter-select">
                            <option value="all" <?php selected($selected_type, 'all'); ?>><?php _e('All Field Types', 'b2b-sales-kit'); ?></option>
                            <option value="text" <?php selected($selected_type, 'text'); ?>><?php _e('Text Fields', 'b2b-sales-kit'); ?></option>
                            <option value="textarea" <?php selected($selected_type, 'textarea'); ?>><?php _e('Textarea Fields', 'b2b-sales-kit'); ?></option>
                            <option value="select" <?php selected($selected_type, 'select'); ?>><?php _e('Select Fields', 'b2b-sales-kit'); ?></option>
                            <option value="checkbox" <?php selected($selected_type, 'checkbox'); ?>><?php _e('Checkbox Fields', 'b2b-sales-kit'); ?></option>
                            <option value="radio" <?php selected($selected_type, 'radio'); ?>><?php _e('Radio Fields', 'b2b-sales-kit'); ?></option>
                        </select>
                        
                        <select name="required" id="group-required-filter" class="b2bsk-filter-select">
                            <option value="all" <?php selected($selected_required, 'all'); ?>><?php _e('All Fields', 'b2b-sales-kit'); ?></option>
                            <option value="yes" <?php selected($selected_required, 'yes'); ?>><?php _e('Required Only', 'b2b-sales-kit'); ?></option>
                            <option value="no" <?php selected($selected_required, 'no'); ?>><?php _e('Optional Only', 'b2b-sales-kit'); ?></option>
                        </select>
                        
                        <select name="status" id="group-status-filter" class="b2bsk-filter-select">
                            <option value="all" <?php selected($selected_status, 'all'); ?>><?php _e('All Status', 'b2b-sales-kit'); ?></option>
                            <option value="yes" <?php selected($selected_status, 'yes'); ?>><?php _e('Enabled Only', 'b2b-sales-kit'); ?></option>
                            <option value="no" <?php selected($selected_status, 'no'); ?>><?php _e('Disabled Only', 'b2b-sales-kit'); ?></option>
                        </select>
                    </div>
                    
                    <div class="b2bsk-filter-actions">
                        <button type="button" class="b2bsk-clear-filters button">
                            <?php _e('Clear Filters', 'b2b-sales-kit'); ?>
                        </button>
                    </div>
                </div>
                
                <div class="b2bsk-results-info" style="display: none;">
                    <span class="b2bsk-results-count"></span>
                </div>
            </div>
            </form>
            <?php endif; ?>

            <!-- Groups List Table Container -->
            <div class="b2bsk-group-management-container" data-context="<?php echo esc_attr($current_context); ?>">
                <?php
                // Include the new list table class
                require_once plugin_dir_path(__FILE__) . 'class-group-list-table.php';
                
                $list_table = new B2BSK_Group_List_Table($current_context);
                $list_table->prepare_items();
                $list_table->display();
                ?>
            </div>

                <!-- Group Creation/Edit Modal -->
                <div id="b2bsk-group-modal" class="b2bsk-modal" style="display: none;">
                    <div class="b2bsk-modal-overlay">
                        <div class="b2bsk-modal-content">
                            <div class="b2bsk-modal-header">
                                <h2 id="b2bsk-modal-title"><?php _e('Create Field Group', 'b2b-sales-kit'); ?></h2>
                                <button type="button" class="b2bsk-modal-close">
                                    <span class="dashicons dashicons-no-alt"></span>
                                </button>
                            </div>
                            <form id="b2bsk-group-form" class="b2bsk-modal-body">
                                <input type="hidden" id="group-id" name="group_id" value="">
                                
                                <table class="form-table">
                                    <tr>
                                        <th scope="row">
                                            <label for="group-name"><?php _e('Group Name', 'b2b-sales-kit'); ?> <span class="required">*</span></label>
                                        </th>
                                        <td>
                                            <input type="text" id="group-name" name="name" class="regular-text" required>
                                            <p class="description"><?php _e('Enter a descriptive name for this field group', 'b2b-sales-kit'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="group-context"><?php _e('Context', 'b2b-sales-kit'); ?> <span class="required">*</span></label>
                                        </th>
                                        <td>
                                            <select id="group-context" name="context" class="regular-text" required>
                                                <?php 
                                                $available_contexts = $this->get_available_contexts();
                                                $context_labels = [
                                                    'registration' => __('Registration', 'b2b-sales-kit'),
                                                    'checkout' => __('Checkout', 'b2b-sales-kit'),
                                                    'quote' => __('Quote Request', 'b2b-sales-kit'),
                                                ];
                                                foreach ($available_contexts as $context_key) {
                                                    $label = isset($context_labels[$context_key]) ? $context_labels[$context_key] : ucfirst($context_key);
                                                    echo '<option value="' . esc_attr($context_key) . '" ' . selected($current_context, $context_key, false) . '>' . esc_html($label) . '</option>';
                                                }
                                                ?>
                                            </select>
                                            <p class="description"><?php _e('Choose the context where this group will be used', 'b2b-sales-kit'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="group-description"><?php _e('Description', 'b2b-sales-kit'); ?></label>
                                        </th>
                                        <td>
                                            <textarea id="group-description" name="description" class="large-text" rows="3"></textarea>
                                            <p class="description"><?php _e('Optional description for this group', 'b2b-sales-kit'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="group-color"><?php _e('Color', 'b2b-sales-kit'); ?></label>
                                        </th>
                                        <td>
                                            <input type="color" id="group-color" name="color" value="#3498db">
                                            <p class="description"><?php _e('Choose a color to identify this group', 'b2b-sales-kit'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="group-icon"><?php _e('Icon', 'b2b-sales-kit'); ?></label>
                                        </th>
                                        <td>
                                            <select id="group-icon" name="icon" class="regular-text">
                                                <option value="dashicons-groups"><?php _e('Groups', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-businessman"><?php _e('Contact', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-building"><?php _e('Company', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-location-alt"><?php _e('Address', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-phone"><?php _e('Phone', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-email"><?php _e('Email', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-cart"><?php _e('Order', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-money-alt"><?php _e('Payment', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-products"><?php _e('Shipping', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-portfolio"><?php _e('Project', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-calendar-alt"><?php _e('Schedule', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-admin-tools"><?php _e('Technical', 'b2b-sales-kit'); ?></option>
                                                <option value="dashicons-info"><?php _e('Information', 'b2b-sales-kit'); ?></option>
                                            </select>
                                            <p class="description"><?php _e('Select an icon to represent this group', 'b2b-sales-kit'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="group-collapsible"><?php _e('Collapsible', 'b2b-sales-kit'); ?></label>
                                        </th>
                                        <td>
                                            <label>
                                                <input type="checkbox" id="group-collapsible" name="collapsible" value="yes" checked>
                                                <?php _e('Allow this group to be collapsed in admin views', 'b2b-sales-kit'); ?>
                                            </label>
                                        </td>
                                    </tr>
                                </table>
                            </form>
                            <div class="b2bsk-modal-footer">
                                <button type="button" class="button b2bsk-modal-cancel"><?php _e('Cancel', 'b2b-sales-kit'); ?></button>
                                <button type="button" class="button button-primary b2bsk-save-group"><?php _e('Save Group', 'b2b-sales-kit'); ?></button>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
        <?php
    }


    /**
     * AJAX: Create new group
     */
    public function ajax_create_group() {
        check_ajax_referer('b2bsk_group_management', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions'));
        }

        $name = sanitize_text_field($_POST['name'] ?? '');
        $context = sanitize_text_field($_POST['context'] ?? '');
        $description = sanitize_textarea_field($_POST['description'] ?? '');
        $color = sanitize_hex_color($_POST['color'] ?? '#3498db');
        $icon = sanitize_text_field($_POST['icon'] ?? 'dashicons-groups');
        $collapsible = ($_POST['collapsible'] ?? '') === 'yes' ? 'yes' : 'no';


        if (empty($name) || empty($context)) {
            wp_send_json_error(__('Name and context are required', 'b2b-sales-kit'));
        }

        if (!$this->group_manager) {
            wp_send_json_error(__('Group manager not available', 'b2b-sales-kit'));
        }

        $result = $this->group_manager->create_group($name, $context, [
            'description' => $description,
            'color' => $color,
            'icon' => $icon,
            'collapsible' => $collapsible,
        ]);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        // Determine redirect URL based on the current tab from referrer
        $redirect_tab = 'groups'; // Default to groups tab
        
        if (isset($_SERVER['HTTP_REFERER'])) {
            $referrer = $_SERVER['HTTP_REFERER'];
            if (strpos($referrer, 'tab=all') !== false) {
                $redirect_tab = 'all';
            } elseif (strpos($referrer, 'tab=organize') !== false) {
                $redirect_tab = 'organize';
            }
        }
        
        wp_send_json_success([
            'group_id' => $result,
            'message' => __('Group created successfully', 'b2b-sales-kit'),
            'redirect' => admin_url('admin.php?page=b2bsk-custom-fields&tab=' . $redirect_tab . '&context=' . $context)
        ]);
    }

    /**
     * AJAX: Update group
     */
    public function ajax_update_group() {
        check_ajax_referer('b2bsk_group_management', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions'));
        }

        $group_id = intval($_POST['group_id'] ?? 0);
        $name = sanitize_text_field($_POST['name'] ?? '');
        $description = sanitize_textarea_field($_POST['description'] ?? '');
        $color = sanitize_hex_color($_POST['color'] ?? '#3498db');
        $icon = sanitize_text_field($_POST['icon'] ?? 'dashicons-groups');
        $collapsible = ($_POST['collapsible'] ?? '') === 'yes' ? 'yes' : 'no';

        if (!$group_id || empty($name)) {
            wp_send_json_error(__('Group ID and name are required', 'b2b-sales-kit'));
        }

        if (!$this->group_manager) {
            wp_send_json_error(__('Group manager not available', 'b2b-sales-kit'));
        }

        $result = $this->group_manager->update_group($group_id, [
            'name' => $name,
            'description' => $description,
            'color' => $color,
            'icon' => $icon,
            'collapsible' => $collapsible,
        ]);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        // Determine redirect URL based on the current tab from referrer
        $redirect_tab = 'groups'; // Default to groups tab
        
        if (isset($_SERVER['HTTP_REFERER'])) {
            $referrer = $_SERVER['HTTP_REFERER'];
            if (strpos($referrer, 'tab=all') !== false) {
                $redirect_tab = 'all';
            } elseif (strpos($referrer, 'tab=organize') !== false) {
                $redirect_tab = 'organize';
            }
        }

        // Get the group's context for proper redirect
        $group_term = get_term($group_id, 'b2bsk_field_group');
        $context = 'registration'; // default
        if ($group_term && !is_wp_error($group_term)) {
            $context = get_term_meta($group_id, '_b2bsk_group_context', true) ?: 'registration';
        }

        wp_send_json_success([
            'message' => __('Group updated successfully', 'b2b-sales-kit'),
            'redirect' => admin_url('admin.php?page=b2bsk-custom-fields&tab=' . $redirect_tab . '&context=' . $context)
        ]);
    }

    /**
     * AJAX: Delete group
     */
    public function ajax_delete_group() {
        check_ajax_referer('b2bsk_group_management', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions'));
        }

        $group_id = intval($_POST['group_id'] ?? 0);
        $reassign_to = intval($_POST['reassign_to'] ?? 0);

        if (!$group_id) {
            wp_send_json_error(__('Group ID is required', 'b2b-sales-kit'));
        }

        if (!$this->group_manager) {
            wp_send_json_error(__('Group manager not available', 'b2b-sales-kit'));
        }

        $result = $this->group_manager->delete_group($group_id, $reassign_to ?: null);

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        // Determine redirect URL based on the current tab from referrer
        $redirect_tab = 'groups'; // Default to groups tab
        
        if (isset($_SERVER['HTTP_REFERER'])) {
            $referrer = $_SERVER['HTTP_REFERER'];
            if (strpos($referrer, 'tab=all') !== false) {
                $redirect_tab = 'all';
            } elseif (strpos($referrer, 'tab=organize') !== false) {
                $redirect_tab = 'organize';
            }
        }

        // Use the current context from the request or default
        $context = sanitize_text_field($_POST['context'] ?? 'registration');

        wp_send_json_success([
            'message' => __('Group deleted successfully', 'b2b-sales-kit'),
            'redirect' => admin_url('admin.php?page=b2bsk-custom-fields&tab=' . $redirect_tab . '&context=' . $context)
        ]);
    }

    /**
     * AJAX: Assign field to group
     */
    public function ajax_assign_field() {
        check_ajax_referer('b2bsk_group_management', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions'));
        }

        $field_id = intval($_POST['field_id'] ?? 0);
        $group_id = intval($_POST['group_id'] ?? 0);

        if (!$field_id) {
            wp_send_json_error(__('Field ID is required', 'b2b-sales-kit'));
        }

        if (!$this->group_manager) {
            wp_send_json_error(__('Group manager not available', 'b2b-sales-kit'));
        }

        if ($group_id === 0) {
            // Remove from all groups (move to ungrouped)
            $result = $this->group_manager->remove_field_from_groups($field_id);
        } else {
            $result = $this->group_manager->assign_field_to_group($field_id, $group_id);
        }

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } elseif ($result === false) {
            wp_send_json_error(__('Failed to assign field', 'b2b-sales-kit'));
        }

        wp_send_json_success([
            'message' => __('Field assignment updated', 'b2b-sales-kit')
        ]);
    }

    /**
     * AJAX: Remove field from group
     */
    public function ajax_remove_field() {
        check_ajax_referer('b2bsk_group_management', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions'));
        }

        $field_id = intval($_POST['field_id'] ?? 0);

        if (!$field_id) {
            wp_send_json_error(__('Field ID is required', 'b2b-sales-kit'));
        }

        if (!$this->group_manager) {
            wp_send_json_error(__('Group manager not available', 'b2b-sales-kit'));
        }

        $result = $this->group_manager->remove_field_from_groups($field_id);

        if (!$result) {
            wp_send_json_error(__('Failed to remove field from group', 'b2b-sales-kit'));
        }

        wp_send_json_success([
            'message' => __('Field removed from group', 'b2b-sales-kit')
        ]);
    }

    /**
     * AJAX: Get group fields
     */
    public function ajax_get_group_fields() {
        check_ajax_referer('b2bsk_group_management', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions'));
        }

        $group_id = intval($_POST['group_id'] ?? 0);

        if (!$group_id) {
            wp_send_json_error(__('Group ID is required', 'b2b-sales-kit'));
        }

        if (!$this->group_manager) {
            wp_send_json_error(__('Group manager not available', 'b2b-sales-kit'));
        }

        $fields = $this->group_manager->get_group_fields($group_id);
        $field_data = [];

        foreach ($fields as $field) {
            $field_data[] = [
                'id' => $field->get_id(),
                'title' => $field->get_title(),
                'label' => $field->get_label(),
                'type' => $field->get_type(),
                'required' => $field->is_required(),
                'enabled' => $field->is_enabled(),
            ];
        }

        wp_send_json_success($field_data);
    }

    /**
     * AJAX: Bulk assign fields
     */
    public function ajax_bulk_assign() {
        check_ajax_referer('b2bsk_group_management', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions'));
        }

        $field_ids = array_map('intval', $_POST['field_ids'] ?? []);
        $group_id = intval($_POST['group_id'] ?? 0);

        if (empty($field_ids)) {
            wp_send_json_error(__('No fields specified', 'b2b-sales-kit'));
        }

        if (!$this->field_manager || !$this->group_manager) {
            wp_send_json_error(__('Managers not available', 'b2b-sales-kit'));
        }

        if ($group_id === 0) {
            // Remove from all groups
            $assigned_count = 0;
            foreach ($field_ids as $field_id) {
                if ($this->group_manager->remove_field_from_groups($field_id)) {
                    $assigned_count++;
                }
            }
        } else {
            $assigned_count = $this->field_manager->bulk_assign_to_group($field_ids, $group_id);
        }

        wp_send_json_success([
            'assigned_count' => $assigned_count,
            'message' => sprintf(_n('%d field updated', '%d fields updated', $assigned_count, 'b2b-sales-kit'), $assigned_count)
        ]);
    }

    /**
     * AJAX: Update group order
     */
    public function ajax_update_group_order() {
        check_ajax_referer('b2bsk_group_management', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions'));
        }

        $group_order = array_map('intval', $_POST['group_order'] ?? []);
        $context = sanitize_text_field($_POST['context'] ?? '');

        if (empty($group_order) || empty($context)) {
            wp_send_json_error(__('Group order and context are required', 'b2b-sales-kit'));
        }

        if (!$this->group_manager) {
            wp_send_json_error(__('Group manager not available', 'b2b-sales-kit'));
        }

        $updated_count = 0;
        foreach ($group_order as $index => $group_id) {
            $new_order = ($index + 1) * 10;
            $result = $this->group_manager->update_group($group_id, [
                'sort_order' => $new_order
            ]);

            if ($result === true) {
                $updated_count++;
            }
        }

        wp_send_json_success([
            'updated_count' => $updated_count,
            'message' => __('Group order updated', 'b2b-sales-kit')
        ]);
    }

    /**
     * AJAX: Update field order within a group
     */
    public function ajax_update_field_order() {
        try {
            check_ajax_referer('b2bsk_group_management', 'nonce');

            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(__('Insufficient permissions', 'b2b-sales-kit'));
                return;
            }

            $group_id = intval($_POST['group_id'] ?? 0);
            $field_order = array_map('intval', $_POST['field_order'] ?? []);


            if (empty($field_order)) {
                wp_send_json_error(__('Field order is required', 'b2b-sales-kit'));
                return;
            }

            // Validate field IDs exist
            $valid_fields = [];
            foreach ($field_order as $field_id) {
                $post = get_post($field_id);
                if ($post && $post->post_type === 'b2bsk_custom_field') {
                    $valid_fields[] = $field_id;
                } else {
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        error_log('B2BSK: Invalid field ID: ' . $field_id);
                    }
                }
            }

            if (empty($valid_fields)) {
                wp_send_json_error(__('No valid fields to update', 'b2b-sales-kit'));
                return;
            }

            // Update field order for each valid field - ensure uniqueness
            $updated_count = 0;
            $errors = [];
            
            // Start with a higher base to avoid conflicts with existing orders
            $base_order = max(100, (count($valid_fields) * 10) + 10);
            
            foreach ($valid_fields as $index => $field_id) {
                $new_order = $base_order + ($index * 10);
                $old_order = get_post_meta($field_id, '_b2bsk_field_sort_order', true);
                
                // Always update to ensure uniqueness and proper sequence
                $result = update_post_meta($field_id, '_b2bsk_field_sort_order', $new_order);
                
                // update_post_meta returns false if the value is the same, but that's still a success
                // It returns the meta ID on insert, true on update, false only on actual failure
                // Since we're doing an update operation, we need to check differently
                $current_order = get_post_meta($field_id, '_b2bsk_field_sort_order', true);
                
                if ($current_order == $new_order) {
                    $updated_count++;
                } else {
                    $errors[] = "Failed to update field {$field_id} (old: {$old_order}, new: {$new_order}, current: {$current_order})";
                }
            }

            if ($updated_count === 0) {
                wp_send_json_error(__('No fields were updated', 'b2b-sales-kit'));
                return;
            }

            // Clear relevant caches after successful update - use same method as unified admin
            $this->clear_field_list_caches();

            wp_send_json_success([
                'updated_count' => $updated_count,
                'total_fields' => count($valid_fields),
                'group_id' => $group_id,
                'message' => sprintf(__('%d field(s) order updated successfully', 'b2b-sales-kit'), $updated_count)
            ]);

        } catch (Exception $e) {
            wp_send_json_error(__('An error occurred while updating field order', 'b2b-sales-kit'));
        }
    }

    /**
     * Clear field list table caches (same as unified admin)
     */
    private function clear_field_list_caches() {
        // Clear transient caches that might contain old field order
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
        
        // Clear object cache if available (Redis, Memcached, etc.)
        if (function_exists('wp_cache_flush_group')) {
            wp_cache_flush_group('b2bsk_fields');
        }
        
        // Clear any remaining context-specific caches manually
        $contexts = ['registration', 'checkout', 'quote', 'all'];
        foreach ($contexts as $context) {
            delete_transient('b2bsk_context_structure_' . $context);
            delete_transient('b2bsk_ungrouped_fields_' . $context);
        }

        // Also clear group-specific caches if we have group manager
        if ($this->group_manager) {
            try {
                // Clear all context caches using reflection to access private method
                $reflection = new \ReflectionClass($this->group_manager);
                $clearMethod = $reflection->getMethod('clear_context_caches');
                $clearMethod->setAccessible(true);
                
                foreach ($contexts as $context) {
                    $clearMethod->invoke($this->group_manager, $context);
                }
            } catch (Exception $e) {
                // Fallback - manual cache clearing
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('B2BSK: Failed to clear group manager caches: ' . $e->getMessage());
                }
            }
        }
    }

    /**
     * AJAX: Search fields within groups
     */
    public function ajax_group_field_search() {
        check_ajax_referer('b2bsk_group_management', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Insufficient permissions'));
        }

        $search_query = sanitize_text_field($_POST['query'] ?? '');
        $context = sanitize_text_field($_POST['context'] ?? '');
        $filters = json_decode(stripslashes($_POST['filters'] ?? '{}'), true);

        if (empty($context)) {
            wp_send_json_error(__('Context is required', 'b2b-sales-kit'));
        }

        if (!$this->field_manager || !$this->group_manager) {
            wp_send_json_error(__('Field or group manager not available', 'b2b-sales-kit'));
        }

        // Build search parameters
        $search_params = [
            'search' => $search_query,
            'context' => $context,
            'field_type' => $filters['field_type'] ?? 'all',
            'required' => $filters['required'] ?? 'all',
            'status' => $filters['status'] ?? 'all'
        ];

        // Get all fields matching criteria
        $all_matching_fields = $this->search_fields_with_criteria($search_params);
        
        // Organize results by groups
        $results = [
            'groups' => [],
            'ungrouped' => [],
            'total_matches' => count($all_matching_fields),
            'query' => $search_query
        ];

        // Get groups for context
        $groups = $this->group_manager->get_groups_by_context($context);
        
        foreach ($groups as $group) {
            $group_fields = [];
            foreach ($all_matching_fields as $field) {
                if ($this->field_belongs_to_group($field, $group->term_id)) {
                    $group_fields[] = $field;
                }
            }
            
            if (!empty($group_fields)) {
                $results['groups'][] = [
                    'id' => $group->term_id,
                    'name' => $group->name,
                    'description' => $group->description ?? '',
                    'fields' => $group_fields,
                    'field_count' => count($group_fields)
                ];
            }
        }

        // Find ungrouped matching fields
        foreach ($all_matching_fields as $field) {
            if (!$this->field_has_groups($field)) {
                $results['ungrouped'][] = $field;
            }
        }

        // Generate HTML for the filtered results
        $html = $this->render_search_results($results, $search_params);

        wp_send_json_success([
            'html' => $html,
            'total_matches' => $results['total_matches'],
            'query' => $search_query,
            'filters_active' => $this->has_active_filters($search_params)
        ]);
    }

    /**
     * Search fields with criteria
     * 
     * @param array $search_params Search parameters
     * @return array Matching fields
     */
    private function search_fields_with_criteria($search_params) {
        $args = [
            'post_type' => 'b2bsk_custom_field',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'meta_query' => [
                'relation' => 'AND'
            ]
        ];

        // Context filter
        $args['meta_query'][] = [
            'key' => '_b2bsk_field_context',
            'value' => $search_params['context'],
            'compare' => '='
        ];

        // Text search
        if (!empty($search_params['search'])) {
            $args['s'] = $search_params['search'];
        }

        // Field type filter
        if (!empty($search_params['field_type']) && $search_params['field_type'] !== 'all') {
            $args['meta_query'][] = [
                'key' => '_b2bsk_field_type',
                'value' => $search_params['field_type'],
                'compare' => '='
            ];
        }

        // Required filter
        if (!empty($search_params['required']) && $search_params['required'] !== 'all') {
            $args['meta_query'][] = [
                'key' => '_b2bsk_field_required',
                'value' => $search_params['required'],
                'compare' => '='
            ];
        }

        // Status filter
        if (!empty($search_params['status']) && $search_params['status'] !== 'all') {
            $args['meta_query'][] = [
                'key' => '_b2bsk_field_enabled',
                'value' => $search_params['status'],
                'compare' => '='
            ];
        }

        $query = new \WP_Query($args);
        return $query->posts;
    }

    /**
     * Check if field belongs to group
     * 
     * @param \WP_Post $field Field post object
     * @param int $group_id Group ID
     * @return bool Field belongs to group
     */
    private function field_belongs_to_group($field, $group_id) {
        $field_groups = wp_get_object_terms($field->ID, 'b2bsk_field_group', ['fields' => 'ids']);
        return !is_wp_error($field_groups) && in_array($group_id, $field_groups);
    }

    /**
     * Check if field has any groups
     * 
     * @param \WP_Post $field Field post object
     * @return bool Field has groups
     */
    private function field_has_groups($field) {
        $field_groups = wp_get_object_terms($field->ID, 'b2bsk_field_group');
        return !is_wp_error($field_groups) && !empty($field_groups);
    }

    /**
     * Check if there are active filters
     * 
     * @param array $search_params Search parameters
     * @return bool Has active filters
     */
    private function has_active_filters($search_params) {
        return (
            !empty($search_params['search']) ||
            ($search_params['field_type'] !== 'all') ||
            ($search_params['required'] !== 'all') ||
            ($search_params['status'] !== 'all')
        );
    }

    /**
     * Render search results HTML
     * 
     * @param array $results Search results
     * @param array $search_params Search parameters
     * @return string HTML output
     */
    private function render_search_results($results, $search_params) {
        ob_start();
        
        if ($results['total_matches'] === 0) {
            ?>
            <div class="b2bsk-no-results">
                <div class="b2bsk-no-results-icon">
                    <span class="dashicons dashicons-search"></span>
                </div>
                <h3><?php _e('No fields found', 'b2b-sales-kit'); ?></h3>
                <?php if (!empty($search_params['search'])): ?>
                    <p><?php printf(__('No fields match "%s" with the current filters.', 'b2b-sales-kit'), esc_html($search_params['search'])); ?></p>
                <?php else: ?>
                    <p><?php _e('No fields match the current filters.', 'b2b-sales-kit'); ?></p>
                <?php endif; ?>
            </div>
            <?php
        } else {
            ?>
            <div class="b2bsk-search-results-container">
                <!-- Groups with matching fields -->
                <?php foreach ($results['groups'] as $group_data): ?>
                    <div class="b2bsk-group-item search-result" data-group-id="<?php echo esc_attr($group_data['id']); ?>">
                        <div class="b2bsk-group-header">
                            <div class="b2bsk-group-info">
                                <span class="b2bsk-group-icon dashicons dashicons-category"></span>
                                <h3 class="b2bsk-group-title"><?php echo esc_html($group_data['name']); ?></h3>
                                <span class="b2bsk-field-count"><?php echo intval($group_data['field_count']); ?> <?php _e('matching fields', 'b2b-sales-kit'); ?></span>
                                <?php if (!empty($search_params['search'])): ?>
                                    <span class="b2bsk-search-highlight"><?php _e('Search results', 'b2b-sales-kit'); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="b2bsk-group-actions">
                                <button type="button" class="button b2bsk-toggle-group" aria-expanded="true">
                                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                                </button>
                            </div>
                        </div>
                        <div class="b2bsk-group-content">
                            <div class="b2bsk-group-fields" data-group-id="<?php echo esc_attr($group_data['id']); ?>">
                                <?php foreach ($group_data['fields'] as $field): ?>
                                    <?php $this->render_filtered_field_item($field, $search_params['search']); ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- Ungrouped matching fields -->
                <?php if (!empty($results['ungrouped'])): ?>
                    <div class="b2bsk-group-item ungrouped-fields search-result" data-group-id="0">
                        <div class="b2bsk-group-header">
                            <div class="b2bsk-group-info">
                                <span class="b2bsk-group-icon dashicons dashicons-category"></span>
                                <h3 class="b2bsk-group-title"><?php _e('Ungrouped Fields', 'b2b-sales-kit'); ?></h3>
                                <span class="b2bsk-field-count"><?php echo count($results['ungrouped']); ?> <?php _e('matching fields', 'b2b-sales-kit'); ?></span>
                                <?php if (!empty($search_params['search'])): ?>
                                    <span class="b2bsk-search-highlight"><?php _e('Search results', 'b2b-sales-kit'); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="b2bsk-group-actions">
                                <button type="button" class="button b2bsk-toggle-group" aria-expanded="true">
                                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                                </button>
                            </div>
                        </div>
                        <div class="b2bsk-group-content">
                            <div class="b2bsk-group-fields" data-group-id="0">
                                <?php foreach ($results['ungrouped'] as $field): ?>
                                    <?php $this->render_filtered_field_item($field, $search_params['search']); ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <?php
        }
        
        return ob_get_clean();
    }

    /**
     * Render filtered field item with search highlighting
     * 
     * @param \WP_Post $field Field post object
     * @param string $search_query Search query for highlighting
     */
    private function render_filtered_field_item($field, $search_query = '') {
        $field_id = $field->ID;
        $field_title = $field->post_title;
        $field_label = get_post_meta($field_id, '_b2bsk_field_label', true) ?: $field_title;
        $field_type = get_post_meta($field_id, '_b2bsk_field_type', true);
        $required = get_post_meta($field_id, '_b2bsk_field_required', true) === 'yes';
        $enabled = get_post_meta($field_id, '_b2bsk_field_enabled', true) !== 'no';
        
        // Highlight search terms
        if (!empty($search_query)) {
            $field_title = $this->highlight_search_terms($field_title, $search_query);
            $field_label = $this->highlight_search_terms($field_label, $search_query);
        }
        
        ?>
        <div class="b2bsk-field-item search-result-field" data-field-id="<?php echo esc_attr($field_id); ?>">
            <div class="b2bsk-field-info">
                <div class="b2bsk-field-title"><?php echo $field_title; ?></div>
                <?php if ($field_label !== strip_tags($field_title)): ?>
                    <div class="b2bsk-field-label"><?php echo $field_label; ?></div>
                <?php endif; ?>
                <div class="b2bsk-field-meta">
                    <span class="b2bsk-field-type"><?php echo esc_html(ucfirst($field_type)); ?></span>
                    <?php if ($required): ?>
                        <span class="b2bsk-field-required"><?php _e('Required', 'b2b-sales-kit'); ?></span>
                    <?php endif; ?>
                    <?php if (!$enabled): ?>
                        <span class="b2bsk-field-disabled"><?php _e('Disabled', 'b2b-sales-kit'); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="b2bsk-field-actions">
                <a href="<?php echo esc_url(get_edit_post_link($field_id)); ?>" class="button button-small">
                    <?php _e('Edit', 'b2b-sales-kit'); ?>
                </a>
            </div>
        </div>
        <?php
    }

    /**
     * Highlight search terms in text
     * 
     * @param string $text Text to highlight
     * @param string $search_query Search query
     * @return string Highlighted text
     */
    private function highlight_search_terms($text, $search_query) {
        if (empty($search_query)) {
            return $text;
        }
        
        $highlighted = preg_replace(
            '/(' . preg_quote($search_query, '/') . ')/i',
            '<mark class="b2bsk-search-highlight">$1</mark>',
            $text
        );
        
        return $highlighted ?: $text;
    }
}
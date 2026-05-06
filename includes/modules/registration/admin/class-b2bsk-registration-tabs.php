<?php
/**
 * Registration Roles Admin Interface
 * 
 * Provides a unified admin interface for registration roles management with tabs
 *
 * @package B2BSalesKit
 * @subpackage Modules\Registration\Admin
 */

namespace B2BSalesKit\Modules\Registration\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Registration Roles Admin Class
 * 
 * Provides tabbed interface for registration roles management
 */
class B2BSK_Registration_Tabs {

    /**
     * Field mapper instance
     * @var B2BSK_Role_Field_Mapper
     */
    private $field_mapper;

    /**
     * Current active tab
     * @var string
     */
    private $current_tab = 'list';

    /**
     * Valid tab identifiers
     * @var array
     */
    private $valid_tabs = ['list', 'field-mapping', 'quick-setup'];

    /**
     * Initialize the interface
     */
    public function init() {
        // Initialize field mapper
        require_once plugin_dir_path(__FILE__) . 'class-b2bsk-role-field-mapper.php';
        $this->field_mapper = new B2BSK_Role_Field_Mapper();
        $this->field_mapper->init();
        
        // Initialize quick setup wizard
        require_once plugin_dir_path(__FILE__) . 'class-b2bsk-quick-setup-wizard.php';
        $this->quick_setup_wizard = new \B2BSalesKit\Modules\Registration\Admin\B2BSK_Quick_Setup_Wizard();
        $this->quick_setup_wizard->init();
        
        // Register the menu page
        add_action('admin_menu', [$this, 'register_admin_menu'], 15);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        
        // Highlight correct menu when editing registration roles
        add_filter('parent_file', [$this, 'set_current_menu']);
    }

    /**
     * Register admin menu
     */
    public function register_admin_menu() {
        add_submenu_page(
            'b2b-sales-kit',
            __('Registration Roles', 'b2b-sales-kit'),
            __('Registration Roles', 'b2b-sales-kit'),
            'manage_woocommerce',
            'b2bsk-registration-roles',
            [$this, 'render_admin_page'],
            4  // Position after Customer Groups (3) but before Settings (10)
        );
    }

    /**
     * Render the main admin page
     */
    public function render_admin_page() {
        $this->current_tab = $this->get_current_tab();
        
        ?>
        <div class="wrap b2bsk-registration-roles-admin">
            <h1 class="wp-heading-inline">
                <?php esc_html_e('Registration Roles', 'b2b-sales-kit'); ?>
            </h1>
            
            <?php if ($this->current_tab === 'list'): ?>
                <a href="<?php echo esc_url(admin_url('post-new.php?post_type=b2bsk_reg_role')); ?>" class="page-title-action">
                    <?php esc_html_e('Add New', 'b2b-sales-kit'); ?>
                </a>
            <?php endif; ?>
            
            <hr class="wp-header-end">
            
            <?php $this->render_tab_navigation(); ?>
            
            <div class="b2bsk-tab-content-wrapper">
                <?php $this->render_tab_content(); ?>
            </div>
        </div>
        <?php
    }

    /**
     * Get current tab
     */
    private function get_current_tab() {
        $tab = sanitize_key($_GET['tab'] ?? 'list');
        return in_array($tab, $this->valid_tabs) ? $tab : 'list';
    }

    /**
     * Render tab navigation
     */
    private function render_tab_navigation() {
        $base_url = admin_url('admin.php?page=b2bsk-registration-roles');
        
        ?>
        <nav class="b2bsk-tabs-nav b2bsk-registration-tabs" role="tablist">
            <a href="<?php echo esc_url($base_url); ?>" 
               class="b2bsk-tab<?php echo $this->current_tab === 'list' ? ' active' : ''; ?>" role="tab" aria-selected="<?php echo $this->current_tab === 'list' ? 'true' : 'false'; ?>">
                <span class="dashicons dashicons-list-view"></span>
                <?php _e('All Roles', 'b2b-sales-kit'); ?>
            </a>
            <a href="<?php echo esc_url($base_url . '&tab=field-mapping'); ?>" 
               class="b2bsk-tab<?php echo $this->current_tab === 'field-mapping' ? ' active' : ''; ?>" role="tab" aria-selected="<?php echo $this->current_tab === 'field-mapping' ? 'true' : 'false'; ?>">
                <span class="dashicons dashicons-admin-settings"></span>
                <?php _e('Field Mapping', 'b2b-sales-kit'); ?>
            </a>
            <a href="<?php echo esc_url($base_url . '&tab=quick-setup'); ?>" 
               class="b2bsk-tab<?php echo $this->current_tab === 'quick-setup' ? ' active' : ''; ?>" role="tab" aria-selected="<?php echo $this->current_tab === 'quick-setup' ? 'true' : 'false'; ?>">
                <span class="dashicons dashicons-lightbulb"></span>
                <?php _e('Quick Setup', 'b2b-sales-kit'); ?>
            </a>
        </nav>
        <?php
    }

    /**
     * Render tab content
     */
    private function render_tab_content() {
        switch ($this->current_tab) {
            case 'list':
                $this->render_roles_list();
                break;
            case 'field-mapping':
                $this->render_field_mapping_tab();
                break;
            case 'quick-setup':
                $this->render_quick_setup_tab();
                break;
            default:
                $this->render_roles_list();
        }
    }

    /**
     * Render roles list
     */
    private function render_roles_list() {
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
        
        ?>
        <div class="b2bsk-content-collection">
            <?php if (empty($roles)): ?>
                <div class="b2bsk-content-widget">
                    <div class="content-body">
                        <div class="b2bsk-empty-state">
                            <div class="b2bsk-empty-icon">
                                <span class="dashicons dashicons-admin-users" style="font-size: 48px; color: #ccc;"></span>
                            </div>
                            <h3><?php _e('No registration roles found', 'b2b-sales-kit'); ?></h3>
                            <p><?php _e('Create your first registration role to get started.', 'b2b-sales-kit'); ?></p>
                            <a href="<?php echo esc_url(admin_url('post-new.php?post_type=b2bsk_reg_role')); ?>" class="button button-primary">
                                <?php _e('Create First Role', 'b2b-sales-kit'); ?>
                            </a>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($roles as $role): ?>
                        <?php 
                        $is_virtual = !empty($role->is_virtual);
                        
                        if ($is_virtual) {
                            // Virtual B2C role data
                            $description = __('Controls which custom fields appear in the standard WooCommerce registration form for B2C customers.', 'b2b-sales-kit');
                            $field_count = $this->get_b2c_field_count();
                            $approval_type = 'automatic';
                            $is_published = true;
                            $status_class = 'b2bsk-status-enabled b2bsk-virtual-role';
                            $status_text = __('Virtual', 'b2b-sales-kit');
                            $field_preview = $this->get_b2c_field_preview();
                        } else {
                            // Regular role data
                            $description = get_post_meta($role->ID, '_b2bsk_reg_role_description', true);
                            $field_preview = $this->get_role_field_preview($role->ID);
                            $field_count = count($field_preview); // Use actual mapped fields count
                            $approval_type = get_post_meta($role->ID, '_b2bsk_approval_type', true) ?: 'automatic';
                            $is_published = $role->post_status === 'publish';
                            $status_class = $is_published ? 'b2bsk-status-enabled' : 'b2bsk-status-disabled';
                            $status_text = $is_published ? __('Published', 'b2b-sales-kit') : __('Draft', 'b2b-sales-kit');
                        }
                        ?>
                    <div class="b2bsk-content-widget">
                        <div class="b2bsk-role-card <?php echo $is_published ? 'published' : 'draft'; ?> <?php echo $is_virtual ? 'virtual-role' : ''; ?>" data-role-id="<?php echo esc_attr($role->ID); ?>">
                            <!-- Card Header -->
                            <div class="role-card-header">
                                <div class="role-title-section">
                                    <span class="role-icon dashicons <?php echo $is_virtual ? 'dashicons-admin-settings' : 'dashicons-admin-users'; ?>"></span>
                                    <h3 class="role-title">
                                        <?php if ($is_virtual): ?>
                                            <span class="virtual-role-title"><?php echo esc_html($role->post_title); ?></span>
                                        <?php else: ?>
                                            <a href="<?php echo esc_url(get_edit_post_link($role->ID)); ?>">
                                                <?php echo esc_html($role->post_title); ?>
                                            </a>
                                        <?php endif; ?>
                                    </h3>
                                </div>
                                <div class="role-badges">
                                    <span class="approval-badge approval-<?php echo esc_attr($approval_type); ?>">
                                        <?php echo esc_html(ucfirst($approval_type)); ?>
                                    </span>
                                    <?php if (!$is_virtual): ?>
                                    <button type="button" class="b2bsk-status-toggle <?php echo esc_attr($status_class); ?>" 
                                            data-role-id="<?php echo esc_attr($role->ID); ?>" 
                                            data-nonce="<?php echo esc_attr(wp_create_nonce('toggle_role_status_' . $role->ID)); ?>"
                                            title="<?php esc_attr_e('Click to toggle status', 'b2b-sales-kit'); ?>">
                                        <?php echo esc_html($status_text); ?>
                                    </button>
                                    <?php else: ?>
                                    <span class="<?php echo esc_attr($status_class); ?>">
                                        <?php echo esc_html($status_text); ?>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Card Description -->
                            <?php if ($description): ?>
                            <div class="role-description">
                                <?php echo esc_html(wp_trim_words($description, 20, '...')); ?>
                            </div>
                            <?php endif; ?>

                            <!-- Fields Overview -->
                            <div class="role-fields-overview">
                                <div class="fields-count">
                                    <span class="dashicons dashicons-forms"></span>
                                    <strong><?php echo $field_count; ?></strong>
                                    <?php printf(_n('Custom Field', 'Custom Fields', $field_count, 'b2b-sales-kit')); ?>
                                </div>
                                <?php if (!empty($field_preview)): ?>
                                <div class="fields-preview">
                                    <?php foreach (array_slice($field_preview, 0, 3) as $field): ?>
                                        <span class="field-tag"><?php echo esc_html($field['label']); ?></span>
                                    <?php endforeach; ?>
                                    <?php if (count($field_preview) > 3): ?>
                                        <span class="field-tag more">+<?php echo count($field_preview) - 3; ?> more</span>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Card Meta -->
                            <div class="role-meta">
                                <?php if ($is_virtual): ?>
                                    <?php 
                                    // Get B2C integration status
                                    $settings = get_option('b2b_sales_kit_registration_settings', array());
                                    $b2c_integration = $settings['enable_b2c_default_integration'] ?? 'yes';
                                    $woo_integration = $settings['enable_woocommerce_integration'] ?? 'no';
                                    ?>
                                    <span class="meta-item">
                                        <span class="dashicons dashicons-<?php echo $b2c_integration === 'yes' ? 'yes-alt' : 'dismiss'; ?>"></span>
                                        <?php echo $b2c_integration === 'yes' ? __('Active', 'b2b-sales-kit') : __('Inactive', 'b2b-sales-kit'); ?>
                                    </span>
                                    <span class="meta-item">
                                        <span class="dashicons dashicons-cart"></span>
                                        <?php echo $woo_integration === 'yes' ? __('WooCommerce Forms', 'b2b-sales-kit') : __('Default Registration', 'b2b-sales-kit'); ?>
                                    </span>
                                <?php else: ?>
                                    <?php 
                                    // Get role configuration
                                    $role_status = get_post_meta($role->ID, '_b2bsk_reg_role_status', true);
                                    $approval_type = get_post_meta($role->ID, '_b2bsk_reg_role_approval', true) ?: 'automatic';
                                    $auto_group = get_post_meta($role->ID, '_b2bsk_reg_role_auto_group', true);
                                    $is_active = ($role_status === 'yes' && $role->post_status === 'publish');
                                    
                                    // Count users in this role (for context)
                                    $user_count = 0;
                                    if ($auto_group && $auto_group !== 'b2c') {
                                        // Count users assigned to the auto group
                                        if (is_numeric($auto_group)) {
                                            $user_count = count(get_users(array(
                                                'meta_key' => '_b2bsk_group_id',
                                                'meta_value' => $auto_group,
                                                'fields' => 'ID'
                                            )));
                                        }
                                    }
                                    ?>
                                    <span class="meta-item">
                                        <span class="dashicons dashicons-<?php echo $is_active ? 'yes-alt' : 'dismiss'; ?>"></span>
                                        <?php echo $is_active ? __('Active', 'b2b-sales-kit') : __('Inactive', 'b2b-sales-kit'); ?>
                                    </span>
                                    <span class="meta-item">
                                        <span class="dashicons dashicons-<?php echo $approval_type === 'automatic' ? 'yes' : 'clock'; ?>"></span>
                                        <?php echo $approval_type === 'automatic' ? __('Auto Approval', 'b2b-sales-kit') : __('Manual Approval', 'b2b-sales-kit'); ?>
                                    </span>
                                    <?php if ($user_count > 0): ?>
                                    <span class="meta-item">
                                        <span class="dashicons dashicons-groups"></span>
                                        <?php printf(_n('%d User', '%d Users', $user_count, 'b2b-sales-kit'), $user_count); ?>
                                    </span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>

                            <!-- Card Actions -->
                            <div class="role-actions">
                                <?php if ($is_virtual): ?>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=b2bsk-registration-roles&tab=field-mapping&role_focus=b2c')); ?>" class="button button-primary">
                                        <span class="dashicons dashicons-admin-settings"></span>
                                        <?php _e('Manage Fields', 'b2b-sales-kit'); ?>
                                    </a>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=wc-settings&tab=account')); ?>" class="button">
                                        <span class="dashicons dashicons-admin-generic"></span>
                                        <?php _e('Registration Settings', 'b2b-sales-kit'); ?>
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo esc_url(get_edit_post_link($role->ID)); ?>" class="button button-primary">
                                        <span class="dashicons dashicons-edit"></span>
                                        <?php _e('Edit', 'b2b-sales-kit'); ?>
                                    </a>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=b2bsk-registration-roles&tab=field-mapping&role_focus=' . $role->ID)); ?>" class="button">
                                        <span class="dashicons dashicons-admin-settings"></span>
                                        <?php _e('Fields', 'b2b-sales-kit'); ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <?php
    }

    /**
     * Get preview of fields associated with a role
     * 
     * @param int $role_id Registration role ID
     * @return array Array of field data for preview
     */
    private function get_role_field_preview($role_id) {
        // Get fields that are mapped to this role
        $custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
        
        if (!$custom_fields_module || !method_exists($custom_fields_module, 'get_field_manager')) {
            return [];
        }
        
        $field_manager = $custom_fields_module->get_field_manager();
        $all_fields = $field_manager->get_fields_by_context('registration');
        
        $role_fields = [];
        
        foreach ($all_fields as $field_obj) {
            $field_id = $field_obj->get_id();
            
            // Check if field is visible to this role
            $visibility_mode = get_post_meta($field_id, '_b2bsk_field_role_visibility_mode', true) ?: 'all';
            $allowed_roles = get_post_meta($field_id, '_b2bsk_field_allowed_roles', true);
            $allowed_roles = $allowed_roles ? maybe_unserialize($allowed_roles) : [];
            
            $is_visible = false;
            if ($visibility_mode === 'all') {
                $is_visible = true;
            } elseif ($visibility_mode === 'specific' && in_array((int)$role_id, array_map('intval', $allowed_roles))) {
                $is_visible = true;
            }
            
            if ($is_visible) {
                $role_fields[] = [
                    'id' => $field_id,
                    'label' => $field_obj->get_label(),
                    'type' => $field_obj->get_type(),
                    'required' => $field_obj->is_required()
                ];
            }
        }
        
        return $role_fields;
    }

    /**
     * Render field mapping tab content
     */
    private function render_field_mapping_tab() {
        ?>
        <div class="b2bsk-content-widget-full">
            <div class="content-body">
                <div class="b2bsk-field-mapping-content" 
                     data-ajax-url="<?php echo esc_attr(admin_url('admin-ajax.php')); ?>"
                     data-nonce="<?php echo esc_attr(wp_create_nonce('b2bsk_field_mapper')); ?>">
                    <?php $this->field_mapper->render_mapper_page(); ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render quick setup tab content
     */
    private function render_quick_setup_tab() {
        ?>
        <div class="b2bsk-content-widget-full">
            <div class="content-body">
                <div class="b2bsk-quick-setup-content">
                    <?php $this->quick_setup_wizard->render_wizard_page(); ?>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook) {
        if ($hook !== 'b2b-sales-kit_page_b2bsk-registration-roles') {
            return;
        }

        // Enqueue global admin styles (contains b2bsk-tabs-nav system)
        wp_enqueue_style(
            'b2bsk-admin',
            plugins_url('assets/css/admin.css', dirname(dirname(dirname(dirname(__FILE__))))),
            [],
            defined('B2B_SALES_KIT_VERSION') ? B2B_SALES_KIT_VERSION : '1.0.0'
        );

        // Enqueue main roles admin styles
        wp_enqueue_style(
            'b2bsk-roles-admin',
            plugin_dir_url(__FILE__) . '../assets/roles-admin.css',
            ['b2bsk-admin'], // Depend on global admin styles
            '1.0.0'
        );


        // Enqueue field mapper assets if on field mapping tab
        if ($this->get_current_tab() === 'field-mapping') {
            // Debug - output what tab we're on
            if (WP_DEBUG) {
                error_log('Enqueuing field mapper assets for tab: ' . $this->get_current_tab());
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

        // Enqueue quick setup wizard assets if on quick setup tab
        if ($this->get_current_tab() === 'quick-setup') {
            wp_enqueue_style(
                'b2bsk-quick-setup-wizard',
                plugin_dir_url(__FILE__) . '../assets/quick-setup-wizard.css',
                [],
                '1.0.0'
            );

            wp_enqueue_script(
                'b2bsk-quick-setup-wizard',
                plugin_dir_url(__FILE__) . '../assets/quick-setup-wizard.js',
                ['jquery', 'jquery-ui-sortable'],
                '1.0.0',
                true
            );

            wp_localize_script('b2bsk-quick-setup-wizard', 'b2bskQuickSetup', [
                'nonce' => wp_create_nonce('b2bsk_quick_setup'),
                'ajaxurl' => admin_url('admin-ajax.php'),
                'strings' => [
                    'creating' => __('Creating Scenario...', 'b2b-sales-kit'),
                    'validating' => __('Validating...', 'b2b-sales-kit'),
                    'success' => __('B2B Scenario created successfully!', 'b2b-sales-kit'),
                    'error' => __('An error occurred. Please try again.', 'b2b-sales-kit'),
                ]
            ]);
        }
    }

    /**
     * Set the current menu to highlight Registration Roles when editing individual roles
     */
    public function set_current_menu($parent_file) {
        global $current_screen;

        // Check if we're on a registration role edit screen
        if (isset($current_screen->post_type) && $current_screen->post_type === 'b2bsk_reg_role') {
            // Set the parent file to our custom admin page
            $parent_file = 'b2b-sales-kit';
            
            // Also set the submenu file to highlight the correct submenu item
            global $submenu_file;
            $submenu_file = 'b2bsk-registration-roles';
        }

        return $parent_file;
    }

    /**
     * Get field count for virtual B2C role
     */
    private function get_b2c_field_count() {
        // Get all registration custom fields
        $registration_fields = get_posts(array(
            'post_type'      => 'b2bsk_custom_field',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => array(
                array(
                    'key'     => '_b2bsk_field_context',
                    'value'   => 'registration',
                    'compare' => '=',
                ),
            ),
        ));

        $count = 0;
        foreach ($registration_fields as $field_id) {
            if ($this->is_field_mapped_to_b2c($field_id)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Get field preview for virtual B2C role
     */
    private function get_b2c_field_preview() {
        // Get all registration custom fields
        $registration_fields = get_posts(array(
            'post_type'      => 'b2bsk_custom_field',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'meta_query'     => array(
                array(
                    'key'     => '_b2bsk_field_context',
                    'value'   => 'registration',
                    'compare' => '=',
                ),
            ),
        ));

        $preview = array();
        foreach ($registration_fields as $field) {
            if ($this->is_field_mapped_to_b2c($field->ID)) {
                $preview[] = array(
                    'id' => $field->ID,
                    'label' => $field->post_title
                );
            }
        }
        
        return $preview;
    }

    /**
     * Check if a field is mapped to B2C virtual role
     * 
     * @param int $field_id Field ID
     * @return bool True if mapped to B2C
     */
    private function is_field_mapped_to_b2c($field_id) {
        $visibility_mode = get_post_meta($field_id, '_b2bsk_field_role_visibility_mode', true) ?: 'all';
        
        if ($visibility_mode === 'all') {
            return true; // B2C is included in "all"
        }

        if ($visibility_mode === 'specific') {
            $allowed_roles = get_post_meta($field_id, '_b2bsk_field_allowed_roles', true);
            $allowed_roles = $allowed_roles ? maybe_unserialize($allowed_roles) : array();
            return in_array('b2c', $allowed_roles);
        }

        return false;
    }
}
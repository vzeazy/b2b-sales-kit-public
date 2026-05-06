<?php
/**
 * Unified Custom Fields Admin Interface
 *
 * Consolidates the fragmented custom fields interfaces into a single, 
 * tab-based management system following WordPress admin patterns.
 *
 * @package B2BSalesKit\Modules\CustomFields\Admin
 * @since 2.0.0
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

use B2BSalesKit\Modules\CustomFields\B2BSK_Custom_Fields_Module;

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Unified Custom Fields Admin Class
 *
 * Manages the consolidated tab-based interface for all custom field functionality.
 * Replaces the fragmented interfaces across multiple admin pages.
 */
class B2BSK_Custom_Fields_Unified_Admin {
    
    /**
     * Module instance
     *
     * @var B2BSK_Custom_Fields_Module
     */
    private $module;
    
    /**
     * Available contexts for fields
     *
     * @var array
     */
    private $contexts = [];
    
    /**
     * Valid tab identifiers
     *
     * @var array
     */
    private $valid_tabs = ['organize', 'all', 'groups'];
    
    /**
     * Current active tab
     *
     * @var string
     */
    private $current_tab = 'all';
    
    /**
     * Tab URL Manager instance
     *
     * @var B2BSK_Tab_URL_Manager
     */
    private $url_manager;
    
    /**
     * List table instance
     *
     * @var B2BSK_Unified_Fields_List_Table
     */
    private $list_table;
    
    /**
     * Organize admin instance
     *
     * @var B2BSK_Organize_Admin
     */
    private $organize_admin;
    
    /**
     * Constructor
     *
     * @param B2BSK_Custom_Fields_Module $module Module instance
     */
    public function __construct($module) {
        $this->module = $module;
        $this->contexts = $this->module->get_all_contexts();
        
        // Initialize URL manager
        $this->url_manager = new B2BSK_Tab_URL_Manager();
        
        // Initialize organize admin early so it can hook into admin_enqueue_scripts
        if (!class_exists('B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Organize_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-organize-admin.php';
        }
        $this->organize_admin = new B2BSK_Organize_Admin();
        
        // Menu registration is handled by module initialization timing
        $this->register_unified_menu();
        add_action('admin_enqueue_scripts', [$this, 'enqueue_unified_assets']);
        add_action('admin_init', [$this, 'handle_redirects']);
        
        // Initialize group management admin early for AJAX handlers
        $this->init_group_management_admin();
        
        // Initialize AJAX handlers
        $this->init_ajax_handlers();
        
        // Add admin notices for migration
        add_action('admin_notices', [$this, 'display_migration_notices']);
        
        // Hook for contextual help
        add_action('current_screen', [$this, 'add_contextual_help']);
    }
    
    /**
     * Register unified admin menu
     *
     * Replaces the fragmented menu structure with a single entry point
     */
    public function register_unified_menu() {
        // Remove existing fragmented menu items first
        $this->remove_legacy_menus();
        
        // Add new unified interface
        add_submenu_page(
            'b2b-sales-kit',
            __('Custom Fields', 'b2b-sales-kit'),
            __('Custom Fields', 'b2b-sales-kit'),
            'manage_woocommerce',
            'b2bsk-custom-fields',
            [$this, 'render_unified_page'],
            7
        );
        
        // Preserve CPT menu for WordPress compatibility but redirect it
        add_submenu_page(
            null, // Hidden from menu
            __('Custom Fields CPT', 'b2b-sales-kit'),
            __('Custom Fields CPT', 'b2b-sales-kit'),
            'manage_woocommerce',
            'edit.php?post_type=b2bsk_custom_field',
            '__return_false'
        );
    }
    
    /**
     * Remove legacy fragmented menu items
     */
    private function remove_legacy_menus() {
        global $submenu;
        
        if (isset($submenu['b2b-sales-kit'])) {
            foreach ($submenu['b2b-sales-kit'] as $key => $item) {
                // Remove old field groups menu
                if (isset($item[2]) && $item[2] === 'b2bsk-field-groups') {
                    unset($submenu['b2b-sales-kit'][$key]);
                }
                // Remove old migration menu
                if (isset($item[2]) && $item[2] === 'b2bsk-field-migration') {
                    unset($submenu['b2b-sales-kit'][$key]);
                }
            }
        }
    }
    
    /**
     * Handle redirects from legacy URLs to unified interface
     */
    public function handle_redirects() {
        if (!is_admin()) {
            return;
        }
        
        $current_page = $_GET['page'] ?? '';
        $post_type = $_GET['post_type'] ?? '';
        
        // Get current context to preserve in redirects
        $current_context = sanitize_key($_GET['context'] ?? 'registration');
        
        // Redirect from legacy field groups page
        if ($current_page === 'b2bsk-field-groups') {
            wp_safe_redirect(admin_url('admin.php?page=b2bsk-custom-fields&tab=groups&context=' . $current_context));
            exit;
        }
        
        // Redirect from legacy migration page
        if ($current_page === 'b2bsk-field-migration') {
            wp_safe_redirect(admin_url('admin.php?page=b2bsk-custom-fields&tab=migration&context=' . $current_context));
            exit;
        }
        
        // Allow post-new.php for our CPT - don't redirect, let WordPress handle field creation
        // The redirect was preventing users from accessing the field creation form
        // Comment out the redirect to allow proper field creation workflow
        
        // Redirect from CPT list table (only if not an edit action and not post-new.php)
        global $pagenow;
        $action = $_GET['action'] ?? '';
        $is_post_new = ($pagenow === 'post-new.php') || (strpos($_SERVER['REQUEST_URI'] ?? '', 'post-new.php') !== false);
        
        if ($post_type === 'b2bsk_custom_field' && empty($action) && empty($_GET['post']) && !$is_post_new) {
            wp_safe_redirect(admin_url('admin.php?page=b2bsk-custom-fields&tab=all&context=' . $current_context));
            exit;
        }
    }
    
    /**
     * Render the unified admin page
     */
    public function render_unified_page() {
        // Determine current tab
        $this->current_tab = $this->get_current_tab();
        
        
        // Initialize list table if needed
        if ($this->current_tab === 'all') {
            $this->init_list_table();
        }
        
        ?>
        <div class="wrap b2bsk-unified-fields-admin">
            <h1 class="wp-heading-inline">
                <?php esc_html_e('Custom Fields', 'b2b-sales-kit'); ?>
            </h1>
            
            <hr class="wp-header-end">
            
            <?php 
            // Show context navigation for All Fields, Groups, and Organize tabs
            if (in_array($this->current_tab, ['organize', 'all', 'groups'])) {
                $this->render_context_navigation();
            } else {
                $this->render_tab_navigation();
            }
            ?>
            
            <div class="b2bsk-tab-content-wrapper b2bsk-group-management-container">
                <?php $this->render_tab_content(); ?>
            </div>
            
            <!-- Group Management Modal - Available on all tabs -->
            <?php $this->render_group_modal(); ?>
        </div>
        <?php
    }
    
    /**
     * Get current tab from URL parameter
     *
     * @return string Current tab identifier
     */
    private function get_current_tab() {
        $tab = sanitize_key($_GET['tab'] ?? 'all');
        
        if (!in_array($tab, $this->valid_tabs, true)) {
            $tab = 'all';
        }
        
        return $tab;
    }
    
    /**
     * Initialize list table for 'all' tab
     */
    private function init_list_table() {
        // Use the existing enhanced field list table
        if (!class_exists('B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Field_List_Table')) {
            require_once plugin_dir_path(__FILE__) . 'class-field-list-table.php';
        }
        
        
        $this->list_table = new \B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Field_List_Table($this->contexts);
        $this->list_table->prepare_items();
        
    }
    
    /**
     * Initialize group management admin early for AJAX handlers
     */
    private function init_group_management_admin() {
        // Initialize group management admin if not already loaded
        if (!class_exists('B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Group_Management_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-group-management-admin.php';
        }
        
        // Create and initialize the group management admin to register AJAX handlers
        $group_admin = new \B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Group_Management_Admin();
        $group_admin->init(); // This registers all the AJAX handlers
    }
    
    /**
     * Render context navigation for All Fields and Groups tabs
     */
    private function render_context_navigation() {
        $current_context = sanitize_key($_GET['context'] ?? 'registration');
        $current_tab = $this->current_tab;
        
        // Get available contexts dynamically
        $available_contexts = $this->module->get_available_contexts();
        
        // Define context metadata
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
        
        // Build contexts array with only available contexts
        $contexts = [];
        foreach ($available_contexts as $context_key) {
            if (isset($context_metadata[$context_key])) {
                $contexts[$context_key] = $context_metadata[$context_key];
            }
        }
        ?>
        <div class="b2bsk-context-navigation-wrapper">
            <div class="b2bsk-context-tabs-wrapper">
                <nav class="b2bsk-tabs-nav b2bsk-context-tabs" role="tablist" aria-label="<?php esc_attr_e('Select field context', 'b2b-sales-kit'); ?>">
                    <?php foreach ($contexts as $context_key => $context_data): ?>
                        <?php
                        $is_active = ($context_key === $current_context);
                        $url = add_query_arg([
                            'page' => 'b2bsk-custom-fields',
                            'tab' => $current_tab,
                            'context' => $context_key
                        ], admin_url('admin.php'));
                        ?>
                        <a href="<?php echo esc_url($url); ?>" 
                           class="b2bsk-tab b2bsk-context-tab<?php echo $is_active ? ' active' : ''; ?>" 
                           data-context="<?php echo esc_attr($context_key); ?>"
                           role="tab"
                           aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>">
                            <span class="dashicons <?php echo esc_attr($context_data['icon']); ?>"></span>
                            <span class="tab-text"><?php echo esc_html($context_data['label']); ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
                <input type="hidden" name="context" id="context-filter" value="<?php echo esc_attr($current_context); ?>">
            </div>
        </div>
        <?php
    }

    /**
     * Render tab navigation
     */
    private function render_tab_navigation() {
        $tabs = $this->get_available_tabs();
        ?>
        <nav class="b2bsk-tabs-nav b2bsk-custom-fields-tabs" 
             role="tablist" 
             aria-label="<?php esc_attr_e('Custom Fields Management', 'b2b-sales-kit'); ?>">
            <?php foreach ($tabs as $tab_id => $tab_data): ?>
                <?php
                $is_active = ($tab_id === $this->current_tab);
                $url = add_query_arg([
                    'page' => 'b2bsk-custom-fields',
                    'tab' => $tab_id
                ], admin_url('admin.php'));
                ?>
                <a href="<?php echo esc_url($url); ?>" 
                   class="b2bsk-tab<?php echo $is_active ? ' active' : ''; ?>"
                   role="tab"
                   id="tab-<?php echo esc_attr($tab_id); ?>"
                   aria-selected="<?php echo $is_active ? 'true' : 'false'; ?>"
                   aria-controls="tabpanel-<?php echo esc_attr($tab_id); ?>"
                   <?php if ($is_active): ?>aria-current="page"<?php endif; ?>
                   <?php if (!$is_active): ?>tabindex="-1"<?php endif; ?>>
                    <?php if (isset($tab_data['icon'])): ?>
                        <span class="dashicons <?php echo esc_attr($tab_data['icon']); ?>"></span>
                    <?php endif; ?>
                    <span class="b2bsk-tab-text"><?php echo esc_html($tab_data['label']); ?></span>
                    <?php if (isset($tab_data['count']) && $tab_data['count'] > 0): ?>
                        <span class="count" 
                              aria-label="<?php echo esc_attr(sprintf(__('%d items', 'b2b-sales-kit'), $tab_data['count'])); ?>">
                            (<?php echo number_format_i18n($tab_data['count']); ?>)
                        </span>
                    <?php endif; ?>
                    <?php if (isset($tab_data['badge']) && $tab_data['badge']): ?>
                        <span class="update-plugins count-1">
                            <span class="plugin-count">1</span>
                        </span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php
    }
    
    /**
     * Get available tabs with metadata
     *
     * @return array Tab configuration
     */
    private function get_available_tabs() {
        $tabs = [
            'organize' => [
                'label' => __('Organize', 'b2b-sales-kit'),
                'icon' => 'dashicons-move',
                'count' => null // No count for organize tab
            ],
            'all' => [
                'label' => __('All Fields', 'b2b-sales-kit'),
                'icon' => 'dashicons-list-view',
                'count' => $this->get_field_count('all')
            ],
            'groups' => [
                'label' => __('Field Groups', 'b2b-sales-kit'),
                'icon' => 'dashicons-category',
                'count' => $this->get_group_count()
            ],
            'migration' => [
                'label' => __('Import & Migration', 'b2b-sales-kit'),
                'icon' => 'dashicons-database-import',
                'badge' => $this->has_pending_migration()
            ]
        ];
        
        /**
         * Filter available tabs
         *
         * @param array $tabs Tab configuration
         * @param string $current_tab Current active tab
         */
        return apply_filters('b2bsk_unified_fields_tabs', $tabs, $this->current_tab);
    }
    
    /**
     * Render tab content based on active tab
     */
    private function render_tab_content() {
        ?>
        <div id="tabpanel-<?php echo esc_attr($this->current_tab); ?>" 
             class="b2bsk-tab-content active" 
             role="tabpanel" 
             aria-labelledby="tab-<?php echo esc_attr($this->current_tab); ?>"
             tabindex="0">
            <?php
            switch ($this->current_tab) {
                case 'organize':
                    $this->render_organize_tab();
                    break;
                    
                case 'all':
                    $this->render_all_fields_tab();
                    break;
                    
                case 'groups':
                    $this->render_groups_tab();
                    break;
                    
                case 'migration':
                    $this->render_migration_tab();
                    break;
                    
                default:
                    // Default to organize tab for unknown tabs
                    $this->render_organize_tab();
                    break;
            }
            ?>
        </div>
        <?php
    }
    
    /**
     * Render Organize tab content
     */
    private function render_organize_tab() {
        // Organize admin is already initialized in constructor
        
        // Get context from URL parameter, default to 'registration'
        $context = sanitize_key($_GET['context'] ?? 'registration');
        $valid_contexts = $this->module->get_available_contexts();
        
        if (!in_array($context, $valid_contexts)) {
            $context = 'registration';
        }
        
        // Get filters from URL parameters
        $filters = [
            'search' => sanitize_text_field($_GET['s'] ?? ''),
            'field_type' => sanitize_key($_GET['field_type'] ?? 'all'),
            'required' => sanitize_key($_GET['required'] ?? 'all'),
            'status' => sanitize_key($_GET['status'] ?? 'all')
        ];
        
        ?>
        <div class="b2bsk-unified-page-header">
            <div class="b2bsk-page-actions">
                <?php $current_context = sanitize_key($_GET['context'] ?? 'registration'); ?>
                <a href="<?php echo esc_url(admin_url('post-new.php?post_type=b2bsk_custom_field&context=' . $current_context)); ?>" 
                   class="button button-primary">
                    <span class="dashicons dashicons-plus-alt2"></span>
                    <?php esc_html_e('Add New Field', 'b2b-sales-kit'); ?>
                </a>
                <a href="#" class="button button-secondary b2bsk-create-group-btn">
                    <span class="dashicons dashicons-category"></span>
                    <?php esc_html_e('Add New Group', 'b2b-sales-kit'); ?>
                </a>
            </div>
            <div class="b2bsk-view-switch-wrapper">
                <div class="view-switch">
                    <a href="<?php echo esc_url(add_query_arg(['tab' => 'organize', 'context' => $context], admin_url('admin.php?page=b2bsk-custom-fields'))); ?>" 
                       class="view-organize current" 
                       data-mode="organize" data-tab="organize" title="<?php esc_attr_e('Organize view - Drag and drop fields', 'b2b-sales-kit'); ?>">
                        <span class="dashicons dashicons-move"></span>
                        <span class="view-text"><?php esc_html_e('Organize', 'b2b-sales-kit'); ?></span>
                    </a>
                    <a href="<?php echo esc_url(add_query_arg(['tab' => 'all', 'context' => $context], admin_url('admin.php?page=b2bsk-custom-fields'))); ?>" 
                       class="view-flat" 
                       data-mode="all" data-tab="all" title="<?php esc_attr_e('All Fields list view', 'b2b-sales-kit'); ?>">
                        <span class="dashicons dashicons-list-view"></span>
                        <span class="view-text"><?php esc_html_e('List', 'b2b-sales-kit'); ?></span>
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Context navigation is already rendered by main render() method, no need to duplicate -->
        
        <div class="b2bsk-organize-tab-wrapper" data-context="<?php echo esc_attr($context); ?>">
            <?php $this->organize_admin->render_organize_tab($context, $filters); ?>
        </div>
        <?php
    }
    
    /**
     * Render All Fields tab content
     */
    private function render_all_fields_tab() {
        // Use the existing enhanced list table functionality
        if (!$this->list_table) {
            $this->init_list_table();
        }
        
        ?>
        <div class="b2bsk-unified-page-header">
            <div class="b2bsk-page-actions">
                <?php $current_context = sanitize_key($_GET['context'] ?? 'registration'); ?>
                <a href="<?php echo esc_url(admin_url('post-new.php?post_type=b2bsk_custom_field&context=' . $current_context)); ?>" 
                   class="button button-primary">
                    <span class="dashicons dashicons-plus-alt2"></span>
                    <?php esc_html_e('Add New Field', 'b2b-sales-kit'); ?>
                </a>
                <a href="#" class="button button-secondary b2bsk-create-group-btn">
                    <span class="dashicons dashicons-category"></span>
                    <?php esc_html_e('Add New Group', 'b2b-sales-kit'); ?>
                </a>
            </div>
            <div class="b2bsk-view-switch-wrapper">
                <div class="view-switch">
                    <a href="<?php echo esc_url(add_query_arg(['tab' => 'organize'], admin_url('admin.php?page=b2bsk-custom-fields'))); ?>" 
                       class="view-organize <?php echo $this->current_tab === 'organize' ? 'current' : ''; ?>" 
                       data-mode="organize" data-tab="organize" title="<?php esc_attr_e('Organize view - Drag and drop fields', 'b2b-sales-kit'); ?>">
                        <span class="dashicons dashicons-move"></span>
                        <span class="view-text"><?php esc_html_e('Organize', 'b2b-sales-kit'); ?></span>
                    </a>
                    <a href="<?php echo esc_url(add_query_arg(['tab' => 'all'], admin_url('admin.php?page=b2bsk-custom-fields'))); ?>" 
                       class="view-flat <?php echo $this->current_tab === 'all' ? 'current' : ''; ?>" 
                       data-mode="all" data-tab="all" title="<?php esc_attr_e('All Fields list view', 'b2b-sales-kit'); ?>">
                        <span class="dashicons dashicons-list-view"></span>
                        <span class="view-text"><?php esc_html_e('List', 'b2b-sales-kit'); ?></span>
                    </a>
                </div>
            </div>
        </div>
        
        <form id="custom-fields-filter" method="get">
            <input type="hidden" name="page" value="b2bsk-custom-fields">
            <input type="hidden" name="tab" value="all">
            
            <?php
            // Let the enhanced list table handle its own search/filter rendering
            // This preserves all existing quick filter functionality
            $this->list_table->prepare_items();
            $this->list_table->display();
            ?>
        </form>
        <?php
    }
    
    /**
     * Render Field Groups tab content
     */
    private function render_groups_tab() {
        // Initialize group management admin if not already loaded
        if (!class_exists('B2BSK_Group_Management_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-group-management-admin.php';
        }
        
        $group_admin = new B2BSK_Group_Management_Admin();
        $group_admin->init(); // Ensure AJAX handlers and scripts are registered
        
        // Get context from URL parameter or form data, default to 'registration'
        $context = sanitize_key($_GET['context'] ?? $_POST['context'] ?? 'registration');
        $valid_contexts = $this->module->get_available_contexts();
        
        // Convert 'all' to 'registration' for backward compatibility
        if ($context === 'all' || !in_array($context, $valid_contexts)) {
            $context = 'registration';
        }
        
        ?>
        <div class="b2bsk-unified-page-header">
            <div class="b2bsk-page-actions">
                <?php $current_context = sanitize_key($_GET['context'] ?? 'registration'); ?>
                <a href="<?php echo esc_url(admin_url('post-new.php?post_type=b2bsk_custom_field&context=' . $current_context)); ?>" 
                   class="button button-primary">
                    <span class="dashicons dashicons-plus-alt2"></span>
                    <?php esc_html_e('Add New Field', 'b2b-sales-kit'); ?>
                </a>
                <a href="#" class="button button-secondary b2bsk-create-group-btn">
                    <span class="dashicons dashicons-category"></span>
                    <?php esc_html_e('Add New Group', 'b2b-sales-kit'); ?>
                </a>
            </div>
            <div class="b2bsk-view-switch-wrapper">
                <div class="view-switch">
                    <a href="<?php echo esc_url(add_query_arg(['tab' => 'organize'], admin_url('admin.php?page=b2bsk-custom-fields'))); ?>" 
                       class="view-organize <?php echo $this->current_tab === 'organize' ? 'current' : ''; ?>" 
                       data-mode="organize" data-tab="organize" title="<?php esc_attr_e('Organize view - Drag and drop fields', 'b2b-sales-kit'); ?>">
                        <span class="dashicons dashicons-move"></span>
                        <span class="view-text"><?php esc_html_e('Organize', 'b2b-sales-kit'); ?></span>
                    </a>
                    <a href="<?php echo esc_url(add_query_arg(['tab' => 'all'], admin_url('admin.php?page=b2bsk-custom-fields'))); ?>" 
                       class="view-flat <?php echo $this->current_tab === 'all' ? 'current' : ''; ?>" 
                       data-mode="all" data-tab="all" title="<?php esc_attr_e('All Fields list view', 'b2b-sales-kit'); ?>">
                        <span class="dashicons dashicons-list-view"></span>
                        <span class="view-text"><?php esc_html_e('List', 'b2b-sales-kit'); ?></span>
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Unified search/filter interface for groups -->
        <div class="b2bsk-group-search-filters">
            <div class="b2bsk-search-row">
                <div class="b2bsk-search-input-wrapper">
                    <input type="search" 
                           id="b2bsk-group-field-search" 
                           name="s"
                           value="<?php echo esc_attr($_GET['s'] ?? ''); ?>"
                           placeholder="<?php esc_attr_e('Search fields within groups...', 'b2b-sales-kit'); ?>" 
                           class="b2bsk-field-search-input">
                    <button type="submit" class="b2bsk-search-submit button">
                        <span class="dashicons dashicons-search"></span>
                    </button>
                </div>
                
                <!-- Advanced Filters -->
                <div class="b2bsk-quick-filters">
                    <select name="field_type" id="group-type-filter" class="b2bsk-filter-select">
                        <option value="all" <?php selected($_GET['field_type'] ?? 'all', 'all'); ?>><?php esc_html_e('All Field Types', 'b2b-sales-kit'); ?></option>
                        <option value="text" <?php selected($_GET['field_type'] ?? 'all', 'text'); ?>><?php esc_html_e('Text Fields', 'b2b-sales-kit'); ?></option>
                        <option value="textarea" <?php selected($_GET['field_type'] ?? 'all', 'textarea'); ?>><?php esc_html_e('Textarea Fields', 'b2b-sales-kit'); ?></option>
                        <option value="select" <?php selected($_GET['field_type'] ?? 'all', 'select'); ?>><?php esc_html_e('Select Fields', 'b2b-sales-kit'); ?></option>
                        <option value="checkbox" <?php selected($_GET['field_type'] ?? 'all', 'checkbox'); ?>><?php esc_html_e('Checkbox Fields', 'b2b-sales-kit'); ?></option>
                        <option value="radio" <?php selected($_GET['field_type'] ?? 'all', 'radio'); ?>><?php esc_html_e('Radio Fields', 'b2b-sales-kit'); ?></option>
                    </select>
                    
                    <select name="required" id="group-required-filter" class="b2bsk-filter-select">
                        <option value="all" <?php selected($_GET['required'] ?? 'all', 'all'); ?>><?php esc_html_e('All Fields', 'b2b-sales-kit'); ?></option>
                        <option value="yes" <?php selected($_GET['required'] ?? 'all', 'yes'); ?>><?php esc_html_e('Required Only', 'b2b-sales-kit'); ?></option>
                        <option value="no" <?php selected($_GET['required'] ?? 'all', 'no'); ?>><?php esc_html_e('Optional Only', 'b2b-sales-kit'); ?></option>
                    </select>
                    
                    <select name="status" id="group-status-filter" class="b2bsk-filter-select">
                        <option value="all" <?php selected($_GET['status'] ?? 'all', 'all'); ?>><?php esc_html_e('All Status', 'b2b-sales-kit'); ?></option>
                        <option value="yes" <?php selected($_GET['status'] ?? 'all', 'yes'); ?>><?php esc_html_e('Enabled Only', 'b2b-sales-kit'); ?></option>
                        <option value="no" <?php selected($_GET['status'] ?? 'all', 'no'); ?>><?php esc_html_e('Disabled Only', 'b2b-sales-kit'); ?></option>
                    </select>
                </div>
                
                <div class="b2bsk-filter-actions">
                    <button type="button" class="b2bsk-clear-filters button">
                        <?php esc_html_e('Clear Filters', 'b2b-sales-kit'); ?>
                    </button>
                </div>
            </div>
        </div>
        
        <div class="b2bsk-group-management-wrapper" data-context="<?php echo esc_attr($context); ?>">
            <?php $group_admin->render_group_management_interface($context); ?>
        </div>
        <?php
    }
    
    /**
     * Render Migration tab content
     */
    private function render_migration_tab() {
        // Initialize migration admin if not already loaded
        if (!class_exists('B2BSK_Migration_Admin')) {
            require_once plugin_dir_path(__FILE__) . 'class-migration-admin.php';
        }
        
        $migration_admin = new B2BSK_Migration_Admin();
        
        ?>
        <div class="b2bsk-migration-wrapper">
            <?php $migration_admin->render_migration_interface(); ?>
        </div>
        <?php
    }
    
    
    /**
     * Enqueue assets for unified interface
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_unified_assets($hook) {
        error_log('B2BSK: enqueue_unified_assets called for hook: ' . $hook);
        
        // Only load on our unified page
        if ($hook !== 'b2b-sales-kit_page_b2bsk-custom-fields') {
            error_log('B2BSK: Hook mismatch. Expected b2b-sales-kit_page_b2bsk-custom-fields, got ' . $hook);
            return;
        }
        
        // Determine current tab early for script enqueuing
        $current_tab = $this->get_current_tab();
        error_log('B2BSK: Current tab determined as: ' . $current_tab);
        
        $asset_url = B2B_SALES_KIT_URL . 'includes/modules/custom-fields/assets/';
        $version = B2B_SALES_KIT_VERSION;
        
        // Enqueue global admin styles (contains b2bsk-tabs-nav system)
        wp_enqueue_style(
            'b2bsk-admin',
            B2B_SALES_KIT_URL . 'assets/css/admin.css',
            ['wp-admin', 'common', 'forms'],
            $version
        );
        
        // Core unified styles
        wp_enqueue_style(
            'b2bsk-unified-fields',
            $asset_url . 'css/admin-unified-fields.css',
            ['b2bsk-admin'], // Depend on global admin styles
            $version
        );
        
        // Group management CSS for modal functionality (all tabs)
        wp_enqueue_style(
            'b2bsk-admin-group-management',
            $asset_url . 'css/admin-group-management.css',
            [],
            $version
        );
        
        // Tab-specific styles
        $this->enqueue_tab_specific_styles($current_tab);
        
        // OLD unified fields JS removed - replaced by admin-unified-filtering.js
        // The old script was causing conflicts with the new unified filtering system
        
        // Tab-specific scripts
        $this->enqueue_tab_specific_scripts($current_tab);
        
        // OLD localization removed - no longer needed without admin-unified-fields.js
        
        // Localize field list script only on the 'all' tab
        if ($current_tab === 'all') {
            error_log('B2BSK: Localizing b2bsk-field-list script.');
            wp_localize_script('b2bsk-field-list', 'b2bskCustomFields', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('b2bsk_custom_fields_admin'),
                'contexts' => $this->module->get_all_contexts(),
                'availableContexts' => $this->module->get_available_contexts(),
                'contextLabels' => [
                    'registration' => __('Registration Forms', 'b2b-sales-kit'),
                    'checkout' => __('Checkout Forms', 'b2b-sales-kit'),
                    'quote' => __('Quote Forms', 'b2b-sales-kit'),
                ],
                'strings' => [
                    'confirmDelete' => __('Are you sure you want to delete this field?', 'b2b-sales-kit'),
                    'duplicateSuccess' => __('Field duplicated successfully.', 'b2b-sales-kit'),
                    'duplicateError' => __('Failed to duplicate field.', 'b2b-sales-kit'),
                    'loading' => __('Loading...', 'b2b-sales-kit'),
                    'confirmDuplicate' => __('Create a copy of this field?', 'b2b-sales-kit'),
                    'selectContext' => __('Select Context', 'b2b-sales-kit')
                ]
            ]);
        }
        
        // Localization for bulk actions script (only on 'all' tab)
        if ($current_tab === 'all') {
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
    }
    
    /**
     * Enqueue tab-specific styles
     */
    private function enqueue_tab_specific_styles($current_tab = null) {
        if (!$current_tab) {
            $current_tab = $this->current_tab;
        }
        
        $asset_url = B2B_SALES_KIT_URL . 'includes/modules/custom-fields/assets/css/';
        $version = B2B_SALES_KIT_VERSION;
        
        // All tabs now use the same unified CSS file
        // (No need for separate CSS files per tab anymore)
        
        switch ($current_tab) {
            case 'migration':
                wp_enqueue_style('b2bsk-migration', $asset_url . 'admin-migration.css', [], $version);
                break;
        }
    }
    
    /**
     * Enqueue tab-specific scripts
     */
    private function enqueue_tab_specific_scripts($current_tab = null) {
        if (!$current_tab) {
            $current_tab = $this->current_tab;
        }
        
        $asset_url = B2B_SALES_KIT_URL . 'includes/modules/custom-fields/assets/js/';
        $version = B2B_SALES_KIT_VERSION;
        
        // Load unified filtering for all tabs
        wp_enqueue_script('b2bsk-unified-filtering', $asset_url . 'admin-unified-filtering.js', ['jquery'], $version, true);
        
        // Load unified context navigation for all tabs (handles view switcher)
        wp_enqueue_script('b2bsk-unified-context', $asset_url . 'admin-unified-context.js', ['jquery'], $version, true);
        
        // Load group management for all tabs (needed for "Add New Group" modal)
        wp_enqueue_script('b2bsk-admin-group-management', $asset_url . 'admin-group-management.js', ['jquery', 'jquery-ui-dialog'], $version, true);
        
        // Localize unified context script
        wp_localize_script('b2bsk-unified-context', 'b2bskUnifiedContext', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2bsk_custom_fields_admin'),
            'currentTab' => $current_tab,
            'currentContext' => sanitize_key($_GET['context'] ?? 'registration'),
        ]);
        
        // Localize unified filtering script
        wp_localize_script('b2bsk-unified-filtering', 'b2bskUnifiedFiltering', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2bsk_custom_fields_admin'),
            'currentTab' => $current_tab,
            'strings' => [
                'loading' => __('Loading...', 'b2b-sales-kit'),
                'error' => __('An error occurred while filtering. Please try again.', 'b2b-sales-kit'),
                'timeout' => __('Request timed out. Please try again.', 'b2b-sales-kit')
            ]
        ]);
        
        // Localize group management script for all tabs (needed for modal functionality)
        wp_localize_script('b2bsk-admin-group-management', 'b2bskGroupManagement', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2bsk_group_management'),
            'strings' => [
                'confirmDelete' => __('Are you sure you want to delete this group?', 'b2b-sales-kit'),
                'confirmDeleteWithReassign' => __('This group contains fields. Please choose where to move them:', 'b2b-sales-kit'),
                'groupNameRequired' => __('Group name is required', 'b2b-sales-kit'),
                'loading' => __('Saving...', 'b2b-sales-kit'),
                'error' => __('An error occurred', 'b2b-sales-kit'),
                'createGroupError' => __('Error creating group', 'b2b-sales-kit'),
                'updateGroupError' => __('Error updating group', 'b2b-sales-kit'),
                'deleteGroupError' => __('Error deleting group', 'b2b-sales-kit'),
            ],
        ]);
        
        switch ($current_tab) {
            case 'all':
                error_log('B2BSK: Enqueuing scripts for "all" tab.');
                wp_enqueue_script('b2bsk-bulk-actions', $asset_url . 'admin-bulk-actions.js', ['jquery'], $version, true);
                wp_enqueue_script('b2bsk-field-sorting', $asset_url . 'admin-field-sorting.js', ['jquery', 'jquery-ui-sortable'], $version, true);
                wp_enqueue_script('b2bsk-field-list', $asset_url . 'admin-field-list.js', ['jquery'], $version, true);
                error_log('B2BSK: b2bsk-field-list enqueued.');
                
                // Localize field sorting script - need group management localization for AJAX
                wp_localize_script('b2bsk-field-sorting', 'b2bskGroupManagement', [
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('b2bsk_group_management'),
                    'strings' => [
                        'sortingSuccess' => __('Field order updated successfully.', 'b2b-sales-kit'),
                        'sortingError' => __('Error updating field order.', 'b2b-sales-kit')
                    ]
                ]);
                break;
                
            case 'groups':
                // Load group management for drag/drop and group creation/editing
                wp_enqueue_script('b2bsk-group-management', $asset_url . 'admin-group-management.js', ['jquery', 'jquery-ui-sortable'], $version, true);
                
                // Localize group management script
                wp_localize_script('b2bsk-group-management', 'b2bskGroupManagement', [
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('b2bsk_group_management'),
                    'strings' => [
                        'createGroup' => __('Create Field Group', 'b2b-sales-kit'),
                        'editGroup' => __('Edit Field Group', 'b2b-sales-kit'),
                        'confirmDelete' => __('Are you sure you want to delete this group?', 'b2b-sales-kit'),
                        'confirmDeleteWithReassign' => __('This group contains fields. Where should they be moved?', 'b2b-sales-kit'),
                        'groupNameRequired' => __('Group name is required.', 'b2b-sales-kit'),
                        'loading' => __('Loading...', 'b2b-sales-kit'),
                        'error' => __('An error occurred. Please try again.', 'b2b-sales-kit'),
                        'createGroupError' => __('Failed to create group.', 'b2b-sales-kit'),
                        'updateGroupError' => __('Failed to update group.', 'b2b-sales-kit'),
                        'deleteGroupError' => __('Failed to delete group.', 'b2b-sales-kit')
                    ]
                ]);
                break;
                
            case 'migration':
                wp_enqueue_script('b2bsk-migration', $asset_url . 'admin-migration.js', ['jquery'], $version, true);
                break;
        }
    }
    
    /**
     * Initialize AJAX handlers
     */
    private function init_ajax_handlers() {
        // Unified AJAX endpoints
        add_action('wp_ajax_b2bsk_unified_field_action', [$this, 'handle_field_action']);
        add_action('wp_ajax_b2bsk_unified_search', [$this, 'handle_search']);
        add_action('wp_ajax_b2bsk_unified_group_action', [$this, 'handle_group_action']);
        add_action('wp_ajax_b2bsk_unified_bulk_action', [$this, 'handle_bulk_action']);
        add_action('wp_ajax_b2bsk_unified_migration_action', [$this, 'handle_migration_action']);
        
        // Unified filtering endpoint for both tabs
        add_action('wp_ajax_b2bsk_unified_field_filter', [$this, 'handle_unified_field_filter']);
        
        // Test endpoint removed - AJAX confirmed working
        
        // Legacy field list AJAX endpoints (for backward compatibility)
        add_action('wp_ajax_b2bsk_field_search', [$this, 'handle_field_search']);
        add_action('wp_ajax_b2bsk_switch_view_mode', [$this, 'handle_view_mode_switch']);
        add_action('wp_ajax_b2bsk_toggle_field_status', [$this, 'handle_toggle_field_status']);
        add_action('wp_ajax_b2bsk_duplicate_field', [$this, 'handle_duplicate_field_ajax']);
        
        // Field sorting endpoint
        add_action('wp_ajax_b2bsk_clear_field_list_cache', [$this, 'handle_clear_cache']);
        
        // Group management AJAX endpoints are handled by group management admin
        // Removing duplicate handlers to avoid conflicts
        
        // Hook into bulk action redirects to preserve tab parameter
        add_filter('wp_redirect', [$this, 'preserve_tab_in_bulk_redirect'], 10, 2);
    }
    
    /**
     * Preserve tab parameter in bulk action redirects
     *
     * @param string $location Redirect location
     * @param int $status Status code
     * @return string Modified location
     */
    public function preserve_tab_in_bulk_redirect($location, $status) {
        // Only apply to our unified interface redirects
        if (strpos($location, 'page=b2bsk-custom-fields') === false) {
            return $location;
        }
        
        // If the current request has a tab parameter, preserve it
        $current_tab = sanitize_key($_GET['tab'] ?? 'all');
        if ($current_tab && strpos($location, 'tab=') === false) {
            $location = add_query_arg('tab', $current_tab, $location);
        }
        
        return $location;
    }
    
    /**
     * Display migration notices
     */
    public function display_migration_notices() {
        // Only show on our admin page
        if (!isset($_GET['page']) || $_GET['page'] !== 'b2bsk-custom-fields') {
            return;
        }
        
        // Check if migration is needed
        if ($this->has_pending_migration() && $this->current_tab !== 'migration') {
            ?>
            <div class="notice notice-warning is-dismissible">
                <p>
                    <?php 
                    printf(
                        __('You have legacy custom fields that need to be migrated. <a href="%s">Start migration</a>.', 'b2b-sales-kit'),
                        esc_url(add_query_arg('tab', 'migration', remove_query_arg('tab')))
                    );
                    ?>
                </p>
            </div>
            <?php
        }
    }
    
    /**
     * Add contextual help
     *
     * @param WP_Screen $screen Current screen object
     */
    public function add_contextual_help($screen) {
        if ($screen->id !== 'b2b-sales-kit_page_b2bsk-custom-fields') {
            return;
        }
        
        $tab = $this->get_current_tab();
        
        // General overview help
        $screen->add_help_tab([
            'id' => 'b2bsk-overview',
            'title' => __('Overview', 'b2b-sales-kit'),
            'content' => '<p>' . __('The Custom Fields interface allows you to manage all aspects of your B2B custom fields in one unified location.', 'b2b-sales-kit') . '</p>' .
                        '<p>' . __('Use the tabs to navigate between different management areas:', 'b2b-sales-kit') . '</p>' .
                        '<ul>' .
                        '<li>' . __('<strong>All Fields</strong> - View and manage all custom fields', 'b2b-sales-kit') . '</li>' .
                        '<li>' . __('<strong>Field Groups</strong> - Organize fields into logical groups', 'b2b-sales-kit') . '</li>' .
                        '<li>' . __('<strong>Import & Migration</strong> - Import fields from other sources', 'b2b-sales-kit') . '</li>' .
                        '</ul>'
        ]);
        
        // Tab-specific help
        switch ($tab) {
            case 'all':
                $screen->add_help_tab([
                    'id' => 'b2bsk-all-fields',
                    'title' => __('Managing Fields', 'b2b-sales-kit'),
                    'content' => '<p>' . __('The All Fields tab displays all your custom fields in a searchable, filterable list.', 'b2b-sales-kit') . '</p>' .
                                '<p>' . __('You can:', 'b2b-sales-kit') . '</p>' .
                                '<ul>' .
                                '<li>' . __('Search fields by name or label', 'b2b-sales-kit') . '</li>' .
                                '<li>' . __('Filter by context, status, or group', 'b2b-sales-kit') . '</li>' .
                                '<li>' . __('Use quick filters for common views', 'b2b-sales-kit') . '</li>' .
                                '<li>' . __('Perform bulk actions on multiple fields', 'b2b-sales-kit') . '</li>' .
                                '<li>' . __('Export field data to CSV', 'b2b-sales-kit') . '</li>' .
                                '</ul>'
                ]);
                break;
                
            case 'groups':
                $screen->add_help_tab([
                    'id' => 'b2bsk-groups',
                    'title' => __('Field Groups', 'b2b-sales-kit'),
                    'content' => '<p>' . __('Field Groups help you organize related fields together for better management.', 'b2b-sales-kit') . '</p>' .
                                '<p>' . __('Features:', 'b2b-sales-kit') . '</p>' .
                                '<ul>' .
                                '<li>' . __('Drag and drop fields between groups', 'b2b-sales-kit') . '</li>' .
                                '<li>' . __('Create custom groups with colors and icons', 'b2b-sales-kit') . '</li>' .
                                '<li>' . __('Organize by context (Registration, Checkout, Quote)', 'b2b-sales-kit') . '</li>' .
                                '<li>' . __('Reorder groups to control display order', 'b2b-sales-kit') . '</li>' .
                                '</ul>'
                ]);
                break;
                
            case 'migration':
                $screen->add_help_tab([
                    'id' => 'b2bsk-migration',
                    'title' => __('Field Migration', 'b2b-sales-kit'),
                    'content' => '<p>' . __('The Migration tab helps you import fields from other sources or legacy systems.', 'b2b-sales-kit') . '</p>' .
                                '<p>' . __('Migration options:', 'b2b-sales-kit') . '</p>' .
                                '<ul>' .
                                '<li>' . __('Import from CSV files', 'b2b-sales-kit') . '</li>' .
                                '<li>' . __('Migrate legacy B2B fields', 'b2b-sales-kit') . '</li>' .
                                '<li>' . __('Import field templates', 'b2b-sales-kit') . '</li>' .
                                '<li>' . __('Preview before importing', 'b2b-sales-kit') . '</li>' .
                                '</ul>'
                ]);
                break;
        }
        
        // Add sidebar with links
        $screen->set_help_sidebar(
            '<p><strong>' . __('For more information:', 'b2b-sales-kit') . '</strong></p>' .
            '<p><a href="https://docs.b2bsaleskit.com/custom-fields" target="_blank">' . __('Custom Fields Documentation', 'b2b-sales-kit') . '</a></p>' .
            '<p><a href="https://support.b2bsaleskit.com" target="_blank">' . __('Support Forum', 'b2b-sales-kit') . '</a></p>'
        );
    }
    
    /**
     * Get field count for tab
     *
     * @param string $context Context to count
     * @return int Field count
     */
    private function get_field_count($context = 'all') {
        global $wpdb;
        
        $cache_key = 'b2bsk_field_count_' . $context;
        $count = wp_cache_get($cache_key, 'b2bsk_unified_fields');
        
        if ($count === false) {
            $query = "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'b2bsk_custom_field' AND post_status IN ('publish', 'draft')";
            
            if ($context !== 'all') {
                $query = $wpdb->prepare(
                    "SELECT COUNT(p.ID) FROM {$wpdb->posts} p 
                    INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id 
                    WHERE p.post_type = 'b2bsk_custom_field' 
                    AND p.post_status IN ('publish', 'draft')
                    AND pm.meta_key = '_b2bsk_field_context' 
                    AND pm.meta_value = %s",
                    $context
                );
            }
            
            $count = (int) $wpdb->get_var($query);
            wp_cache_set($cache_key, $count, 'b2bsk_unified_fields', HOUR_IN_SECONDS);
        }
        
        return $count;
    }
    
    /**
     * Get group count
     *
     * @return int Group count
     */
    private function get_group_count() {
        $groups = get_terms([
            'taxonomy' => 'b2bsk_field_group',
            'hide_empty' => false,
            'count' => true
        ]);
        
        return is_array($groups) ? count($groups) : 0;
    }
    
    /**
     * Get field groups for filter
     *
     * @return array Groups array
     */
    private function get_field_groups() {
        $groups = get_terms([
            'taxonomy' => 'b2bsk_field_group',
            'hide_empty' => false,
            'fields' => 'id=>name'
        ]);
        
        return is_array($groups) ? $groups : [];
    }
    
    /**
     * Check if migration is pending
     *
     * @return bool Has pending migration
     */
    private function has_pending_migration() {
        // Migration system disabled for new installations
        return false;
    }
    
    /**
     * Handle unified field actions via AJAX
     */
    public function handle_field_action() {
        check_ajax_referer('b2bsk_field_action', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Insufficient permissions.', 'b2b-sales-kit'));
        }
        
        $action = sanitize_text_field($_POST['field_action'] ?? '');
        $field_id = absint($_POST['field_id'] ?? 0);
        
        if (!$field_id) {
            wp_send_json_error(__('Invalid field ID.', 'b2b-sales-kit'));
        }
        
        switch ($action) {
            case 'toggle_status':
                $this->handle_toggle_status($field_id);
                break;
                
            case 'duplicate':
                $this->handle_duplicate_field($field_id);
                break;
                
            case 'delete':
                $this->handle_delete_field($field_id);
                break;
                
            default:
                wp_send_json_error(__('Invalid action.', 'b2b-sales-kit'));
        }
    }
    
    /**
     * Handle field status toggle
     *
     * @param int $field_id Field ID
     */
    private function handle_toggle_status($field_id) {
        $current_status = get_post_meta($field_id, '_b2bsk_field_enabled', true);
        $new_status = ($current_status === 'yes') ? 'no' : 'yes';
        
        update_post_meta($field_id, '_b2bsk_field_enabled', $new_status);
        
        wp_send_json_success([
            'status' => $new_status,
            'status_text' => ($new_status === 'yes') ? __('Enabled', 'b2b-sales-kit') : __('Disabled', 'b2b-sales-kit'),
            'status_class' => ($new_status === 'yes') ? 'b2bsk-status-enabled' : 'b2bsk-status-disabled'
        ]);
    }
    
    /**
     * Handle field duplication
     *
     * @param int $field_id Field ID to duplicate
     */
    private function handle_duplicate_field($field_id) {
        // Implementation would duplicate the field and its meta
        $original = get_post($field_id);
        
        if (!$original) {
            wp_send_json_error(__('Field not found.', 'b2b-sales-kit'));
        }
        
        // Create duplicate
        $new_id = wp_insert_post([
            'post_type' => $original->post_type,
            'post_status' => 'draft',
            'post_title' => $original->post_title . ' (Copy)',
            'post_content' => $original->post_content
        ]);
        
        if (is_wp_error($new_id)) {
            wp_send_json_error(__('Failed to duplicate field.', 'b2b-sales-kit'));
        }
        
        // Copy meta
        $meta = get_post_meta($field_id);
        foreach ($meta as $key => $values) {
            foreach ($values as $value) {
                add_post_meta($new_id, $key, maybe_unserialize($value));
            }
        }
        
        wp_send_json_success([
            'message' => __('Field duplicated successfully.', 'b2b-sales-kit'),
            'new_id' => $new_id
        ]);
    }
    
    /**
     * Handle field deletion
     *
     * @param int $field_id Field ID to delete
     */
    private function handle_delete_field($field_id) {
        if (!current_user_can('delete_post', $field_id)) {
            wp_send_json_error(__('Insufficient permissions to delete this field.', 'b2b-sales-kit'));
        }
        
        $result = wp_delete_post($field_id, true);
        
        if ($result) {
            wp_send_json_success([
                'message' => __('Field deleted successfully.', 'b2b-sales-kit')
            ]);
        } else {
            wp_send_json_error(__('Failed to delete field.', 'b2b-sales-kit'));
        }
    }
    
    /**
     * Handle field search AJAX requests
     */
    public function handle_field_search() {
        check_ajax_referer('b2bsk_custom_fields_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Insufficient permissions.', 'b2b-sales-kit'));
        }
        
        // Initialize the list table
        if (!$this->list_table) {
            $this->init_list_table();
        }
        
        // Get search parameters
        $query = sanitize_text_field($_POST['query'] ?? '');
        $filters = json_decode(stripslashes($_POST['filters'] ?? '{}'), true);
        
        // Apply filters to list table
        if ($filters && is_array($filters)) {
            foreach ($filters as $key => $value) {
                $_GET[$key] = $value;
            }
            if ($query) {
                $_GET['s'] = $query;
            }
        }
        
        // Re-prepare items with new filters
        $this->list_table->prepare_items();
        
        // Capture the necessary parts to avoid sending back the whole form
        ob_start();
        $this->list_table->display_rows_or_placeholder();
        $rows_html = ob_get_clean();
        
        ob_start();
        $this->list_table->pagination('top');
        $pagination_top = ob_get_clean();
        
        ob_start();
        $this->list_table->pagination('bottom');
        $pagination_bottom = ob_get_clean();
        
        // Get total items properly
        $total_items = method_exists($this->list_table, 'get_pagination_arg') 
            ? $this->list_table->get_pagination_arg('total_items') 
            : (isset($this->list_table->items) ? count($this->list_table->items) : 0);
        
        wp_send_json_success([
            'rows' => $rows_html,
            'pagination' => [
                'top' => $pagination_top,
                'bottom' => $pagination_bottom,
            ],
            'total_items' => $total_items,
            'query' => $query,
        ]);
    }
    
    /**
     * Handle view mode switch AJAX requests
     */
    public function handle_view_mode_switch() {
        check_ajax_referer('b2bsk_custom_fields_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Insufficient permissions.', 'b2b-sales-kit'));
        }
        
        $mode = sanitize_text_field($_POST['mode'] ?? 'flat');
        $filters = json_decode(stripslashes($_POST['filters'] ?? '{}'), true);
        
        if (!in_array($mode, ['flat', 'grouped'])) {
            wp_send_json_error(__('Invalid view mode.', 'b2b-sales-kit'));
        }
        
        // Set the view mode preference
        update_user_meta(get_current_user_id(), 'b2bsk_fields_view_mode', $mode);
        
        // Get current context from filters or default to registration
        $context = isset($filters['context']) ? sanitize_key($filters['context']) : 'registration';
        if ($context === 'all' || !in_array($context, $this->module->get_available_contexts())) {
            $context = 'registration';
        }
        
        // Preserve context parameter in URL
        $current_url = admin_url('admin.php?page=b2bsk-custom-fields&tab=all&context=' . $context);
        
        ob_start();
        
        if ($mode === 'grouped') {
            // Use the collapsible folder interface from Field Groups tab
            if (!class_exists('B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Group_List_Table')) {
                require_once plugin_dir_path(__FILE__) . 'class-group-list-table.php';
            }
            
            $groups_table = new \B2BSalesKit\Modules\CustomFields\Admin\B2BSK_Group_List_Table($context);
            $groups_table->prepare_items();
            
            ?>
            <div class="b2bsk-grouped-view-wrapper">
                <div class="b2bsk-grouped-view-header">
                    <div class="b2bsk-expand-collapse-buttons">
                        <button type="button" class="button b2bsk-expand-all-groups">
                            <span class="dashicons dashicons-arrow-down-alt2"></span>
                            <?php _e('Expand All', 'b2b-sales-kit'); ?>
                        </button>
                        <button type="button" class="button b2bsk-collapse-all-groups">
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                            <?php _e('Collapse All', 'b2b-sales-kit'); ?>
                        </button>
                    </div>
                </div>
                
                <form id="grouped-fields-form" method="get">
                    <input type="hidden" name="page" value="b2bsk-custom-fields">
                    <input type="hidden" name="tab" value="all">
                    <input type="hidden" name="context" value="<?php echo esc_attr($context); ?>">
                    <input type="hidden" name="mode" value="grouped">
                    
                    <?php $groups_table->display(); ?>
                </form>
            </div>
            <?php
            
        } else {
            // Use flat view (regular field list table)
            // Apply filters to request
            if ($filters && is_array($filters)) {
                foreach ($filters as $key => $value) {
                    $_GET[$key] = $value;
                }
            }
            $_GET['mode'] = $mode;
            
            // Initialize list table with new mode
            $this->init_list_table();
            $this->list_table->prepare_items();
            
            ?>
            <form id="custom-fields-filter" method="get">
                <input type="hidden" name="page" value="b2bsk-custom-fields">
                <input type="hidden" name="tab" value="all">
                <input type="hidden" name="context" value="<?php echo esc_attr($context); ?>">
                <input type="hidden" name="mode" value="flat">
                
                <?php $this->list_table->display(); ?>
            </form>
            <?php
        }
        
        $html = ob_get_clean();
        
        wp_send_json_success([
            'html' => $html,
            'mode' => $mode,
            'context' => $context,
            'url' => $current_url
        ]);
    }
    
    /**
     * Handle field status toggle AJAX requests  
     */
    public function handle_toggle_field_status() {
        check_ajax_referer('b2bsk_custom_fields_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Insufficient permissions.', 'b2b-sales-kit'));
        }
        
        $field_id = absint($_POST['field_id'] ?? 0);
        if (!$field_id) {
            wp_send_json_error(__('Invalid field ID.', 'b2b-sales-kit'));
        }
        
        $current_status = get_post_meta($field_id, '_b2bsk_field_enabled', true);
        $new_status = ($current_status === 'yes') ? 'no' : 'yes';
        
        update_post_meta($field_id, '_b2bsk_field_enabled', $new_status);
        
        // Clear field caches to ensure UI updates properly
        $this->clear_field_caches();
        
        wp_send_json_success([
            'status' => $new_status,
            'status_text' => ($new_status === 'yes') ? __('Enabled', 'b2b-sales-kit') : __('Disabled', 'b2b-sales-kit'),
            'status_class' => ($new_status === 'yes') ? 'b2bsk-status-enabled' : 'b2bsk-status-disabled'
        ]);
    }
    
    /**
     * Clear field caches to ensure UI updates properly
     */
    private function clear_field_caches() {
        // Clear field list caches
        global $wpdb;
        $wpdb->query(
            "DELETE FROM {$wpdb->options} 
             WHERE option_name LIKE '_transient_b2bsk_field_list_%' 
             OR option_name LIKE '_transient_timeout_b2bsk_field_list_%'
             OR option_name LIKE '_transient_b2bsk_ungrouped_fields_%' 
             OR option_name LIKE '_transient_timeout_b2bsk_ungrouped_fields_%'
             OR option_name LIKE '_transient_b2bsk_group_fields_%' 
             OR option_name LIKE '_transient_timeout_b2bsk_group_fields_%'
             OR option_name LIKE '_transient_b2bsk_context_structure_%' 
             OR option_name LIKE '_transient_timeout_b2bsk_context_structure_%'
             OR option_name LIKE '_transient_b2bsk_fields_%' 
             OR option_name LIKE '_transient_timeout_b2bsk_fields_%'"
        );
        
        // Clear any WordPress object cache
        wp_cache_flush();
        
        // Clear group-specific caches if we have access to the group manager
        if ($this->module) {
            $group_manager = $this->module->get_group_manager();
            if ($group_manager) {
                try {
                    $reflection = new \ReflectionClass($group_manager);
                    if ($reflection->hasMethod('clear_context_caches')) {
                        $clearMethod = $reflection->getMethod('clear_context_caches');
                        $clearMethod->setAccessible(true);
                        
                        $contexts = $this->module->get_available_contexts();
                        foreach ($contexts as $context) {
                            $clearMethod->invoke($group_manager, $context);
                        }
                    }
                } catch (Exception $e) {
                    // Fallback already covered by wp_cache_flush above
                }
            }
        }
    }
    
    /**
     * Handle field duplication AJAX requests
     */
    public function handle_duplicate_field_ajax() {
        check_ajax_referer('b2bsk_custom_fields_admin', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Insufficient permissions.', 'b2b-sales-kit'));
        }
        
        $field_id = absint($_POST['field_id'] ?? 0);
        if (!$field_id) {
            wp_send_json_error(__('Invalid field ID.', 'b2b-sales-kit'));
        }
        
        // Use the existing duplicate method
        $this->handle_duplicate_field($field_id);
    }
    
    /**
     * Handle bulk action AJAX requests
     */
    public function handle_bulk_action() {
        check_ajax_referer('b2bsk_bulk_actions', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Insufficient permissions.', 'b2b-sales-kit'));
        }
        
        $action = sanitize_text_field($_POST['bulk_action'] ?? '');
        $field_ids = array_map('absint', $_POST['field_ids'] ?? []);
        
        if (empty($action) || empty($field_ids)) {
            wp_send_json_error(__('Invalid request parameters.', 'b2b-sales-kit'));
        }
        
        $success_count = 0;
        $error_count = 0;
        
        switch ($action) {
            case 'delete':
                foreach ($field_ids as $field_id) {
                    if (wp_delete_post($field_id, true)) {
                        $success_count++;
                    } else {
                        $error_count++;
                    }
                }
                break;
                
            case 'enable':
                foreach ($field_ids as $field_id) {
                    update_post_meta($field_id, '_b2bsk_field_enabled', 'yes');
                    $success_count++;
                }
                break;
                
            case 'disable':
                foreach ($field_ids as $field_id) {
                    update_post_meta($field_id, '_b2bsk_field_enabled', 'no');
                    $success_count++;
                }
                break;
                
            case 'assign_group':
                $group_id = absint($_POST['group_id'] ?? 0);
                if ($group_id) {
                    foreach ($field_ids as $field_id) {
                        wp_set_post_terms($field_id, [$group_id], 'b2bsk_field_group', false);
                        $success_count++;
                    }
                } else {
                    wp_send_json_error(__('Invalid group ID.', 'b2b-sales-kit'));
                }
                break;
                
            case 'change_context':
                $context = sanitize_text_field($_POST['context'] ?? '');
                if ($context && in_array($context, array_keys($this->module->get_all_contexts()))) {
                    foreach ($field_ids as $field_id) {
                        update_post_meta($field_id, '_b2bsk_field_context', $context);
                        $success_count++;
                    }
                } else {
                    wp_send_json_error(__('Invalid context.', 'b2b-sales-kit'));
                }
                break;
                
            default:
                wp_send_json_error(__('Unknown bulk action.', 'b2b-sales-kit'));
        }
        
        $message = sprintf(
            __('%d field(s) processed successfully. %d error(s).', 'b2b-sales-kit'),
            $success_count,
            $error_count
        );
        
        wp_send_json_success([
            'message' => $message,
            'success_count' => $success_count,
            'error_count' => $error_count
        ]);
    }
    

    /**
     * Handle cache clearing AJAX request
     */
    public function handle_clear_cache() {
        // Nonce verification
        if (!check_ajax_referer('b2bsk_group_management', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security verification failed.', 'b2b-sales-kit')]);
        }
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Insufficient permissions.', 'b2b-sales-kit')]);
        }
        
        $this->clear_field_list_caches();
        
        wp_send_json_success(['message' => __('Cache cleared successfully.', 'b2b-sales-kit')]);
    }

    /**
     * Clear field list table caches
     */
    private function clear_field_list_caches() {
        // Clear transient caches that might contain old field order
        global $wpdb;
        $wpdb->query(
            "DELETE FROM {$wpdb->options} 
             WHERE option_name LIKE '_transient_b2bsk_field_list_%' 
             OR option_name LIKE '_transient_timeout_b2bsk_field_list_%'"
        );
        
        // Clear any context-specific caches
        $contexts = array_merge($this->module->get_available_contexts(), ['all']);
        foreach ($contexts as $context) {
            delete_transient('b2bsk_context_structure_' . $context);
            delete_transient('b2bsk_ungrouped_fields_' . $context);
        }
        
        error_log('B2BSK: Cleared field list caches');
    }

    /**
     * Handle migration action AJAX requests
     */
    public function handle_migration_action() {
        check_ajax_referer('b2bsk_migration', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Insufficient permissions.', 'b2b-sales-kit'));
        }
        
        $action = sanitize_text_field($_POST['migration_action'] ?? '');
        
        switch ($action) {
            case 'check_legacy':
                // Check for legacy fields that need migration
                $legacy_count = $this->check_legacy_fields();
                wp_send_json_success([
                    'legacy_count' => $legacy_count,
                    'message' => sprintf(__('Found %d legacy field(s) to migrate.', 'b2b-sales-kit'), $legacy_count)
                ]);
                break;
                
            case 'migrate_batch':
                // Migrate a batch of legacy fields
                $batch_size = absint($_POST['batch_size'] ?? 10);
                $offset = absint($_POST['offset'] ?? 0);
                
                $result = $this->migrate_legacy_batch($batch_size, $offset);
                
                wp_send_json_success([
                    'migrated' => $result['migrated'],
                    'remaining' => $result['remaining'],
                    'message' => sprintf(__('Migrated %d field(s). %d remaining.', 'b2b-sales-kit'), 
                                       $result['migrated'], $result['remaining'])
                ]);
                break;
                
            case 'export_fields':
                // Export fields to JSON
                $fields = $this->export_fields_to_json();
                wp_send_json_success([
                    'fields' => $fields,
                    'count' => count($fields),
                    'message' => __('Fields exported successfully.', 'b2b-sales-kit')
                ]);
                break;
                
            case 'import_fields':
                // Import fields from JSON
                $fields_json = wp_unslash($_POST['fields_json'] ?? '');
                $fields = json_decode($fields_json, true);
                
                if (!is_array($fields)) {
                    wp_send_json_error(__('Invalid JSON data.', 'b2b-sales-kit'));
                }
                
                $imported = $this->import_fields_from_json($fields);
                wp_send_json_success([
                    'imported' => $imported,
                    'message' => sprintf(__('Imported %d field(s) successfully.', 'b2b-sales-kit'), $imported)
                ]);
                break;
                
            default:
                wp_send_json_error(__('Unknown migration action.', 'b2b-sales-kit'));
        }
    }
    
    /**
     * Check for legacy fields
     */
    private function check_legacy_fields() {
        // Check for old meta keys or different field storage
        global $wpdb;
        
        $count = $wpdb->get_var("
            SELECT COUNT(DISTINCT user_id) 
            FROM {$wpdb->usermeta} 
            WHERE meta_key LIKE '_b2bsk_old_field_%' 
               OR meta_key LIKE '_b2bamigo_field_%'
        ");
        
        return intval($count);
    }
    
    /**
     * Migrate a batch of legacy fields
     */
    private function migrate_legacy_batch($batch_size = 10, $offset = 0) {
        // Implementation would migrate old field data to new structure
        // This is a placeholder implementation
        return [
            'migrated' => 0,
            'remaining' => 0
        ];
    }
    
    /**
     * Export fields to JSON
     */
    private function export_fields_to_json() {
        $fields = get_posts([
            'post_type' => 'b2bsk_custom_field',
            'posts_per_page' => -1,
            'post_status' => 'publish'
        ]);
        
        $export_data = [];
        foreach ($fields as $field) {
            $export_data[] = [
                'title' => $field->post_title,
                'name' => $field->post_name,
                'content' => $field->post_content,
                'meta' => get_post_meta($field->ID)
            ];
        }
        
        return $export_data;
    }
    
    /**
     * Import fields from JSON
     */
    private function import_fields_from_json($fields) {
        $imported = 0;
        
        foreach ($fields as $field_data) {
            $post_id = wp_insert_post([
                'post_type' => 'b2bsk_custom_field',
                'post_title' => $field_data['title'],
                'post_name' => $field_data['name'],
                'post_content' => $field_data['content'],
                'post_status' => 'publish'
            ]);
            
            if ($post_id && !is_wp_error($post_id)) {
                foreach ($field_data['meta'] as $key => $value) {
                    update_post_meta($post_id, $key, maybe_unserialize($value[0]));
                }
                $imported++;
            }
        }
        
        return $imported;
    }
    
    /**
     * Handle unified field filtering for both All Fields and Field Groups tabs
     */
    public function handle_unified_field_filter() {
        // Clean the output buffer to prevent any unwanted output
        while (ob_get_level()) {
            ob_end_clean();
        }
        ob_start();
        
        // Nonce verification
        if (!check_ajax_referer('b2bsk_custom_fields_admin', 'nonce', false)) {
            ob_end_clean();
            wp_send_json_error(['message' => 'Security verification failed']);
        }
        
        if (!current_user_can('manage_woocommerce')) {
            ob_end_clean();
            wp_send_json_error(['message' => 'Insufficient permissions']);
        }
        
        // Get request parameters
        $tab = sanitize_text_field($_POST['tab'] ?? 'all');
        $context = sanitize_text_field($_POST['context'] ?? 'registration');
        $search = sanitize_text_field($_POST['search'] ?? '');
        $field_type = sanitize_text_field($_POST['field_type'] ?? 'all');
        $required = sanitize_text_field($_POST['required'] ?? 'all');
        $status = sanitize_text_field($_POST['status'] ?? 'all');
        $group = sanitize_text_field($_POST['group'] ?? 'all');
        $view_mode = sanitize_text_field($_POST['view_mode'] ?? 'flat');
        
        error_log('B2BSK: Processing tab: ' . $tab . ', context: ' . $context . ', group: ' . $group);
        
        try {
            if ($tab === 'groups') {
                // Handle Field Groups tab filtering
                error_log('B2BSK: Calling render_field_groups_content with context: ' . $context);
                $content = $this->render_field_groups_content($context, [
                    'search' => $search,
                    'field_type' => $field_type,
                    'required' => $required,
                    'status' => $status
                ]);
            } else {
                // Handle All Fields tab filtering
                error_log('B2BSK: Calling render_all_fields_content');
                $content = $this->render_all_fields_content([
                    'search' => $search,
                    'context' => $context,
                    'field_type' => $field_type,
                    'required' => $required,
                    'status' => $status,
                    'group' => $group,
                    'view_mode' => $view_mode
                ]);
            }
            
            error_log('B2BSK: Content length: ' . strlen($content));
            error_log('B2BSK: Sending success response');
            
            // Clean any output that might have leaked
            ob_end_clean();
            
            wp_send_json_success([
                'content' => $content,
                'tab' => $tab,
                'filters_applied' => [
                    'search' => $search,
                    'context' => $context,
                    'field_type' => $field_type,
                    'required' => $required,
                    'status' => $status,
                    'group' => $group
                ]
            ]);
            
        } catch (Exception $e) {
            error_log('B2BSK: Exception in unified field filter: ' . $e->getMessage());
            error_log('B2BSK: Exception trace: ' . $e->getTraceAsString());
            ob_end_clean();
            wp_send_json_error([
                'message' => __('Error loading filtered content.', 'b2b-sales-kit'),
                'debug' => WP_DEBUG ? $e->getMessage() : 'See server logs for details'
            ]);
        }
    }
    
    /**
     * Render Field Groups tab content with filters
     */
    private function render_field_groups_content($context, $filters) {
        // Include the list table class
        require_once plugin_dir_path(__FILE__) . 'class-group-list-table.php';
        
        // Create and prepare list table
        $list_table = new B2BSK_Group_List_Table($context);
        
        // Set filters in $_REQUEST for list table processing
        $_REQUEST['s'] = $filters['search'];
        $_REQUEST['field_type'] = $filters['field_type'];
        $_REQUEST['required'] = $filters['required'];
        $_REQUEST['status'] = $filters['status'];
        
        // Clear cached data to ensure filters work properly
        wp_cache_delete('b2bsk_context_structure_' . $context);
        
        // Clear filter-specific caches when filters are active
        if (!empty($filters['search']) || $filters['field_type'] !== 'all' || 
            $filters['required'] !== 'all' || $filters['status'] !== 'all') {
            delete_transient('b2bsk_context_structure_' . $context);
            delete_transient('b2bsk_ungrouped_fields_' . $context);
        }
        
        $list_table->prepare_items();
        
        // Capture the output - extract only table and pagination parts
        ob_start();
        $list_table->display();
        $full_output = ob_get_clean();
        
        error_log('B2BSK: Groups display output length: ' . strlen($full_output));
        error_log('B2BSK: Groups output contains wp-list-table: ' . (strpos($full_output, 'wp-list-table') !== false ? 'YES' : 'NO'));
        
        // Extract just the table and pagination parts using regex
        $pattern = '/(<div class="tablenav top">.*?<\/div>).*?(<table class="wp-list-table.*?<\/table>).*?(<div class="tablenav bottom">.*?<\/div>)/s';
        if (preg_match($pattern, $full_output, $matches)) {
            error_log('B2BSK: Successfully extracted groups table parts');
            return $matches[1] . $matches[2] . $matches[3];
        } else {
            error_log('B2BSK: Could not extract groups table parts, returning full output');
            return $full_output;
        }
    }
    
    /**
     * Render All Fields tab content with filters
     */
    private function render_all_fields_content($filters) {
        // Initialize the list table if needed
        if (!$this->list_table) {
            $this->init_list_table();
        }
        
        // Apply filters to request
        $_GET['s'] = $filters['search'];
        $_GET['context'] = $filters['context'];
        $_GET['field_type'] = $filters['field_type'];
        $_GET['required'] = $filters['required'];
        $_GET['status'] = $filters['status'];
        $_GET['group'] = $filters['group'];
        $_GET['mode'] = $filters['view_mode'];
        
        // Clear cache for filtered results
        $has_active_filters = !empty($filters['search']) || 
                            ($filters['context'] !== 'all') ||
                            ($filters['field_type'] !== 'all') ||
                            ($filters['required'] !== 'all') ||
                            ($filters['status'] !== 'all');
        
        if ($has_active_filters) {
            // Clear relevant caches for filtered data
            if ($filters['context'] !== 'all') {
                wp_cache_delete('b2bsk_context_structure_' . $filters['context']);
            }
        }
        
        // Prepare items
        $this->list_table->prepare_items();
        
        // Capture the output - first let's see what display() actually renders
        ob_start();
        $this->list_table->display();
        $full_output = ob_get_clean();
        
        error_log('B2BSK: Full display output length: ' . strlen($full_output));
        error_log('B2BSK: Output contains wp-list-table: ' . (strpos($full_output, 'wp-list-table') !== false ? 'YES' : 'NO'));
        
        // Extract just the table and pagination parts using regex
        $pattern = '/(<div class="tablenav top">.*?<\/div>).*?(<table class="wp-list-table.*?<\/table>).*?(<div class="tablenav bottom">.*?<\/div>)/s';
        if (preg_match($pattern, $full_output, $matches)) {
            error_log('B2BSK: Successfully extracted table parts');
            return $matches[1] . $matches[2] . $matches[3];
        } else {
            error_log('B2BSK: Could not extract table parts, returning full output');
            return $full_output;
        }
    }
    
    /**
     * Handle create field group AJAX request
     */
    public function handle_create_field_group() {
        try {
            check_ajax_referer('b2bsk_group_management', 'nonce');
            
            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(__('Insufficient permissions', 'b2b-sales-kit'));
                return;
            }
            
            $name = sanitize_text_field($_POST['name'] ?? '');
            $context = sanitize_text_field($_POST['context'] ?? 'registration');
            $description = sanitize_textarea_field($_POST['description'] ?? '');
            $color = sanitize_hex_color($_POST['color'] ?? '#3498db');
            $icon = sanitize_text_field($_POST['icon'] ?? 'dashicons-groups');
            $collapsible = ($_POST['collapsible'] ?? '') === 'yes' ? 'yes' : 'no';
            
            if (empty($name) || empty($context)) {
                wp_send_json_error(__('Name and context are required', 'b2b-sales-kit'));
                return;
            }
            
            // Get group manager from module
            $custom_fields_module = $this->module;
            $group_manager = $custom_fields_module ? $custom_fields_module->get_group_manager() : null;
            
            if (!$group_manager) {
                wp_send_json_error(__('Group manager not available', 'b2b-sales-kit'));
                return;
            }
            
            // Create group using group manager (same as original method)
            $result = $group_manager->create_group($name, $context, [
                'description' => $description,
                'color' => $color,
                'icon' => $icon,
                'collapsible' => $collapsible,
            ]);
            
            if (is_wp_error($result)) {
                wp_send_json_error($result->get_error_message());
                return;
            }
            
            wp_send_json_success([
                'group_id' => $result,
                'message' => __('Group created successfully', 'b2b-sales-kit'),
                'redirect' => admin_url('admin.php?page=b2bsk-custom-fields&tab=groups&context=' . $context)
            ]);
            
        } catch (Exception $e) {
            wp_send_json_error(__('Error creating group', 'b2b-sales-kit'));
        }
    }
    
    /**
     * Handle update field group AJAX request
     */
    public function handle_update_field_group() {
        try {
            check_ajax_referer('b2bsk_group_management', 'nonce');
            
            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(__('Insufficient permissions', 'b2b-sales-kit'));
                return;
            }
            
            $term_id = intval($_POST['group_id'] ?? 0);
            $name = sanitize_text_field($_POST['name'] ?? '');
            $context = sanitize_text_field($_POST['context'] ?? 'registration');
            $description = sanitize_textarea_field($_POST['description'] ?? '');
            $color = sanitize_hex_color($_POST['color'] ?? '#3498db');
            $icon = sanitize_text_field($_POST['icon'] ?? 'dashicons-groups');
            $collapsible = ($_POST['collapsible'] ?? '') === 'yes' ? 'yes' : 'no';
            
            if (empty($name) || empty($term_id)) {
                wp_send_json_error(__('Group name and ID are required', 'b2b-sales-kit'));
                return;
            }
            
            // Update the term
            $result = wp_update_term($term_id, 'b2bsk_field_group', ['name' => $name]);
            
            if (is_wp_error($result)) {
                wp_send_json_error($result->get_error_message());
                return;
            }
            
            // Update all meta data
            update_term_meta($term_id, '_b2bsk_group_context', $context);
            update_term_meta($term_id, '_b2bsk_group_description', $description);
            update_term_meta($term_id, '_b2bsk_group_color', $color);
            update_term_meta($term_id, '_b2bsk_group_icon', $icon);
            update_term_meta($term_id, '_b2bsk_group_collapsible', $collapsible);
            
            wp_send_json_success([
                'message' => __('Group updated successfully', 'b2b-sales-kit')
            ]);
            
        } catch (Exception $e) {
            wp_send_json_error(__('Error updating group', 'b2b-sales-kit'));
        }
    }
    
    /**
     * Handle delete field group AJAX request
     */
    public function handle_delete_field_group() {
        try {
            check_ajax_referer('b2bsk_group_management', 'nonce');
            
            if (!current_user_can('manage_woocommerce')) {
                wp_send_json_error(__('Insufficient permissions', 'b2b-sales-kit'));
                return;
            }
            
            $term_id = intval($_POST['group_id'] ?? 0);
            
            if (empty($term_id)) {
                wp_send_json_error(__('Group ID is required', 'b2b-sales-kit'));
                return;
            }
            
            // Delete the term
            $result = wp_delete_term($term_id, 'b2bsk_field_group');
            
            if (is_wp_error($result)) {
                wp_send_json_error($result->get_error_message());
                return;
            }
            
            wp_send_json_success([
                'message' => __('Group deleted successfully', 'b2b-sales-kit')
            ]);
            
        } catch (Exception $e) {
            wp_send_json_error(__('Error deleting group', 'b2b-sales-kit'));
        }
    }
    
    /**
     * Render group management modal HTML
     * 
     * This modal is used by the "Add New Group" buttons on all tabs
     */
    private function render_group_modal() {
        $current_context = sanitize_key($_GET['context'] ?? 'registration');
        ?>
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
                                        $available_contexts = $this->module->get_available_contexts();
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
        <?php
    }
}
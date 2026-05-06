<?php
/**
 * Migration Admin Interface
 * 
 * Handles field grouping migration UI and operations
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Admin
 */

namespace B2BSalesKit\Modules\CustomFields\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Migration Admin Class
 */
class B2BSK_Migration_Admin {

    /**
     * Migration instance
     * @var \B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Grouping_Migration
     */
    private $migration;

    /**
     * Constructor
     */
    public function __construct() {
        $this->migration = new \B2BSalesKit\Modules\CustomFields\Core\B2BSK_Field_Grouping_Migration();
    }

    /**
     * Initialize hooks
     */
    public function init() {
        // Admin menu is now registered at module level
        // add_action('admin_menu', [$this, 'add_admin_menu'], 25);
        
        // AJAX handlers
        add_action('wp_ajax_b2bsk_run_field_migration', [$this, 'ajax_run_migration']);
        add_action('wp_ajax_b2bsk_get_migration_status', [$this, 'ajax_get_migration_status']);
        add_action('wp_ajax_b2bsk_reset_migration', [$this, 'ajax_reset_migration']);

        // Assets
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);

        // Admin notices
        add_action('admin_notices', [$this, 'show_migration_notices']);
    }

    /**
     * Add admin menu item
     */
    public function add_admin_menu() {
        $migration_status = $this->migration->get_migration_status();
        
        $menu_title = __('Field Migration', 'b2b-sales-kit');
        if ($migration_status['migration_needed']) {
            $menu_title .= ' <span class="awaiting-mod">!</span>';
        }

        add_submenu_page(
            'b2b-sales-kit',
            __('Field Migration', 'b2b-sales-kit'),
            $menu_title,
            'manage_b2bsk_field_groups',
            'b2bsk-field-migration',
            [$this, 'render_admin_page']
        );
    }

    /**
     * Show admin notices
     */
    public function show_migration_notices() {
        $current_screen = get_current_screen();
        
        // Only show on custom fields related pages
        if (!$current_screen || strpos($current_screen->id, 'b2bsk') === false) {
            return;
        }

        $migration_status = $this->migration->get_migration_status();
        
        if ($migration_status['migration_needed'] && $current_screen->id !== 'b2b-sales-kit_page_b2bsk-field-migration') {
            ?>
            <div class="notice notice-warning is-dismissible">
                <p>
                    <strong><?php _e('B2B Sales Kit Field Migration Available', 'b2b-sales-kit'); ?></strong><br>
                    <?php _e('You have custom fields that can be automatically organized into groups for better management.', 'b2b-sales-kit'); ?>
                    <a href="<?php echo admin_url('admin.php?page=b2bsk-field-migration'); ?>" class="button button-secondary" style="margin-left: 10px;">
                        <?php _e('Run Migration', 'b2b-sales-kit'); ?>
                    </a>
                </p>
            </div>
            <?php
        }
    }

    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_scripts($hook) {
        // Load for both standalone page and unified interface
        $allowed_hooks = [
            'b2b-sales-kit_page_b2bsk-field-migration',
            'b2b-sales-kit_page_b2bsk-custom-fields'
        ];
        
        if (!in_array($hook, $allowed_hooks)) {
            return;
        }

        wp_enqueue_script(
            'b2bsk-migration-admin',
            plugin_dir_url(__FILE__) . '../assets/js/admin-migration.js',
            ['jquery'],
            '1.0.0',
            true
        );

        wp_enqueue_style(
            'b2bsk-migration-admin',
            plugin_dir_url(__FILE__) . '../assets/css/admin-migration.css',
            ['dashicons'],
            '1.0.0'
        );

        // Localize script
        wp_localize_script('b2bsk-migration-admin', 'b2bskMigration', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('b2bsk_migration'),
            'strings' => [
                'confirmReset' => __('Are you sure you want to reset the migration? This will remove all field groups and assignments.', 'b2b-sales-kit'),
                'confirmMigration' => __('This will automatically organize your fields into logical groups. Continue?', 'b2b-sales-kit'),
                'migrationRunning' => __('Migration in progress...', 'b2b-sales-kit'),
                'migrationComplete' => __('Migration completed successfully!', 'b2b-sales-kit'),
                'migrationError' => __('Migration failed. Please try again.', 'b2b-sales-kit'),
                'loading' => __('Loading...', 'b2b-sales-kit'),
                'dryRunComplete' => __('Dry run completed. Review the results below.', 'b2b-sales-kit'),
            ]
        ]);
    }

    /**
     * Render migration interface for unified admin
     */
    public function render_migration_interface() {
        $this->render_interface(false);
    }
    
    /**
     * Render the admin page
     */
    public function render_admin_page() {
        $this->render_interface(true);
    }
    
    /**
     * Render the migration interface
     * 
     * @param bool $include_header Whether to include the admin header
     */
    private function render_interface($include_header = true) {
        if (!current_user_can('manage_b2bsk_field_groups')) {
            wp_die(__('You do not have sufficient permissions to access this page.'));
        }

        $migration_status = $this->migration->get_migration_status();

        ?>
        <?php if ($include_header): ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <?php else: ?>
        <div class="b2bsk-migration-content">
        <?php endif; ?>

            <div class="b2bsk-migration-container">
                
                <!-- Migration Status -->
                <div class="b2bsk-migration-status">
                    <div class="b2bsk-status-card">
                        <h2><span class="dashicons dashicons-chart-pie"></span> <?php _e('Current Status', 'b2b-sales-kit'); ?></h2>
                        
                        <div class="b2bsk-status-stats">
                            <div class="b2bsk-stat">
                                <div class="b2bsk-stat-number"><?php echo intval($migration_status['total_fields']); ?></div>
                                <div class="b2bsk-stat-label"><?php _e('Total Fields', 'b2b-sales-kit'); ?></div>
                            </div>
                            <div class="b2bsk-stat">
                                <div class="b2bsk-stat-number"><?php echo intval($migration_status['grouped_fields']); ?></div>
                                <div class="b2bsk-stat-label"><?php _e('Grouped Fields', 'b2b-sales-kit'); ?></div>
                            </div>
                            <div class="b2bsk-stat">
                                <div class="b2bsk-stat-number"><?php echo intval($migration_status['ungrouped_fields']); ?></div>
                                <div class="b2bsk-stat-label"><?php _e('Ungrouped Fields', 'b2b-sales-kit'); ?></div>
                            </div>
                        </div>

                        <?php if ($migration_status['migration_needed']): ?>
                            <div class="b2bsk-status-message warning">
                                <span class="dashicons dashicons-warning"></span>
                                <strong><?php _e('Migration Recommended', 'b2b-sales-kit'); ?></strong><br>
                                <?php _e('You have ungrouped fields that can be automatically organized for better management.', 'b2b-sales-kit'); ?>
                            </div>
                        <?php else: ?>
                            <div class="b2bsk-status-message success">
                                <span class="dashicons dashicons-yes-alt"></span>
                                <strong><?php _e('Fields Organized', 'b2b-sales-kit'); ?></strong><br>
                                <?php _e('Your fields are well organized into groups.', 'b2b-sales-kit'); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Context Breakdown -->
                <div class="b2bsk-context-breakdown">
                    <h2><span class="dashicons dashicons-category"></span> <?php _e('By Context', 'b2b-sales-kit'); ?></h2>
                    
                    <div class="b2bsk-context-cards">
                        <?php foreach ($migration_status['contexts'] as $context => $stats): ?>
                            <?php if ($stats['total_fields'] > 0): ?>
                                <div class="b2bsk-context-card">
                                    <h3><?php echo esc_html(ucfirst($context)); ?></h3>
                                    <div class="b2bsk-context-stats">
                                        <div class="b2bsk-context-stat">
                                            <span class="number"><?php echo intval($stats['total_fields']); ?></span>
                                            <span class="label"><?php _e('Fields', 'b2b-sales-kit'); ?></span>
                                        </div>
                                        <div class="b2bsk-context-stat">
                                            <span class="number"><?php echo intval($stats['groups_count']); ?></span>
                                            <span class="label"><?php _e('Groups', 'b2b-sales-kit'); ?></span>
                                        </div>
                                        <div class="b2bsk-context-stat">
                                            <span class="number"><?php echo intval($stats['ungrouped_fields']); ?></span>
                                            <span class="label"><?php _e('Ungrouped', 'b2b-sales-kit'); ?></span>
                                        </div>
                                    </div>
                                    
                                    <?php if ($stats['ungrouped_fields'] > 0): ?>
                                        <div class="b2bsk-context-progress">
                                            <?php 
                                            $grouped_percentage = $stats['total_fields'] > 0 ? 
                                                ($stats['grouped_fields'] / $stats['total_fields']) * 100 : 0;
                                            ?>
                                            <div class="b2bsk-progress-bar">
                                                <div class="b2bsk-progress-fill" style="width: <?php echo floatval($grouped_percentage); ?>%;"></div>
                                            </div>
                                            <span class="b2bsk-progress-text">
                                                <?php echo intval($grouped_percentage); ?>% <?php _e('organized', 'b2b-sales-kit'); ?>
                                            </span>
                                        </div>
                                    <?php else: ?>
                                        <div class="b2bsk-context-complete">
                                            <span class="dashicons dashicons-yes-alt"></span>
                                            <?php _e('Fully organized', 'b2b-sales-kit'); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Migration Actions -->
                <div class="b2bsk-migration-actions">
                    <h2><span class="dashicons dashicons-migrate"></span> <?php _e('Migration Tools', 'b2b-sales-kit'); ?></h2>
                    
                    <div class="b2bsk-action-cards">
                        
                        <!-- Dry Run -->
                        <div class="b2bsk-action-card">
                            <div class="b2bsk-action-header">
                                <h3><?php _e('Preview Migration', 'b2b-sales-kit'); ?></h3>
                                <span class="b2bsk-action-badge safe"><?php _e('Safe', 'b2b-sales-kit'); ?></span>
                            </div>
                            <p><?php _e('See what changes would be made without actually modifying your fields. This is completely safe and reversible.', 'b2b-sales-kit'); ?></p>
                            <div class="b2bsk-action-buttons">
                                <button type="button" class="button button-secondary b2bsk-dry-run" <?php echo !$migration_status['migration_needed'] ? 'disabled' : ''; ?>>
                                    <span class="dashicons dashicons-visibility"></span>
                                    <?php _e('Preview Changes', 'b2b-sales-kit'); ?>
                                </button>
                            </div>
                        </div>

                        <!-- Full Migration -->
                        <div class="b2bsk-action-card">
                            <div class="b2bsk-action-header">
                                <h3><?php _e('Run Migration', 'b2b-sales-kit'); ?></h3>
                                <span class="b2bsk-action-badge primary"><?php _e('Recommended', 'b2b-sales-kit'); ?></span>
                            </div>
                            <p><?php _e('Automatically organize your fields into logical groups based on their names and types. This will make field management much easier.', 'b2b-sales-kit'); ?></p>
                            <div class="b2bsk-action-buttons">
                                <button type="button" class="button button-primary b2bsk-run-migration" <?php echo !$migration_status['migration_needed'] ? 'disabled' : ''; ?>>
                                    <span class="dashicons dashicons-migrate"></span>
                                    <?php _e('Organize Fields', 'b2b-sales-kit'); ?>
                                </button>
                            </div>
                        </div>

                        <!-- Reset -->
                        <?php if (!$migration_status['migration_needed']): ?>
                            <div class="b2bsk-action-card">
                                <div class="b2bsk-action-header">
                                    <h3><?php _e('Reset Migration', 'b2b-sales-kit'); ?></h3>
                                    <span class="b2bsk-action-badge danger"><?php _e('Caution', 'b2b-sales-kit'); ?></span>
                                </div>
                                <p><?php _e('Remove all field groups and assignments. This will return all fields to an ungrouped state. Use this if you want to start over.', 'b2b-sales-kit'); ?></p>
                                <div class="b2bsk-action-buttons">
                                    <button type="button" class="button button-link-delete b2bsk-reset-migration">
                                        <span class="dashicons dashicons-undo"></span>
                                        <?php _e('Reset to Ungrouped', 'b2b-sales-kit'); ?>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>

                <!-- Migration Results -->
                <div id="b2bsk-migration-results" class="b2bsk-migration-results" style="display: none;">
                    <h2><span class="dashicons dashicons-format-aside"></span> <?php _e('Migration Results', 'b2b-sales-kit'); ?></h2>
                    <div id="b2bsk-results-content"></div>
                </div>

            </div>
        </div>
        <?php
    }

    /**
     * AJAX: Run migration
     */
    public function ajax_run_migration() {
        check_ajax_referer('b2bsk_migration', 'nonce');

        if (!current_user_can('manage_b2bsk_field_groups')) {
            wp_die(__('Insufficient permissions'));
        }

        $dry_run = isset($_POST['dry_run']) && $_POST['dry_run'] === 'true';
        
        $results = $this->migration->migrate_existing_fields($dry_run);

        if ($results['success']) {
            wp_send_json_success([
                'results' => $results,
                'message' => $dry_run ? 
                    __('Dry run completed successfully', 'b2b-sales-kit') : 
                    __('Migration completed successfully', 'b2b-sales-kit'),
                'redirect' => !$dry_run ? admin_url('admin.php?page=b2bsk-field-groups') : null
            ]);
        } else {
            wp_send_json_error([
                'results' => $results,
                'message' => implode(', ', $results['errors'])
            ]);
        }
    }

    /**
     * AJAX: Get migration status
     */
    public function ajax_get_migration_status() {
        check_ajax_referer('b2bsk_migration', 'nonce');

        if (!current_user_can('manage_b2bsk_field_groups')) {
            wp_die(__('Insufficient permissions'));
        }

        $status = $this->migration->get_migration_status();
        wp_send_json_success($status);
    }

    /**
     * AJAX: Reset migration
     */
    public function ajax_reset_migration() {
        check_ajax_referer('b2bsk_migration', 'nonce');

        if (!current_user_can('manage_b2bsk_field_groups')) {
            wp_die(__('Insufficient permissions'));
        }

        $result = $this->migration->reset_migration();

        if ($result) {
            wp_send_json_success([
                'message' => __('Migration reset successfully', 'b2b-sales-kit'),
                'redirect' => admin_url('admin.php?page=b2bsk-field-migration')
            ]);
        } else {
            wp_send_json_error([
                'message' => __('Failed to reset migration', 'b2b-sales-kit')
            ]);
        }
    }
}
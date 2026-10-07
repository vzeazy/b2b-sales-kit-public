<?php
/**
 * B2B Quick Setup Wizard Admin Interface
 * 
 * Multi-step wizard for creating complete B2B scenarios
 * Replaces the Templates tab with enhanced scenario-based setup
 *
 * @package B2BSalesKit
 * @subpackage Modules\Registration\Admin
 */

namespace B2BSalesKit\Modules\Registration\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Quick Setup Wizard Class
 * 
 * Provides multi-step wizard interface for B2B scenario creation
 */
class B2BSK_Quick_Setup_Wizard {

    /**
     * Quick setup instance
     * @var \B2BSalesKit\Modules\Registration\B2BSK_Scenario_Quick_Setup
     */
    private $quick_setup;

    /**
     * Current wizard step
     * @var string
     */
    private $current_step = 'choose';

    /**
     * Valid wizard steps
     * @var array
     */
    private $valid_steps = ['choose', 'configure', 'review', 'complete'];

    /**
     * Initialize the wizard
     */
    public function init() {
        // Load the quick setup class
        require_once plugin_dir_path(__FILE__) . '../class-b2bsk-scenario-quick-setup.php';
        $this->quick_setup = new \B2BSalesKit\Modules\Registration\B2BSK_Scenario_Quick_Setup();
        
        // AJAX handlers
        add_action('wp_ajax_b2bsk_wizard_get_template_preview', [$this, 'ajax_get_template_preview']);
        add_action('wp_ajax_b2bsk_wizard_create_scenario', [$this, 'ajax_create_scenario']);
        add_action('wp_ajax_b2bsk_wizard_validate_step', [$this, 'ajax_validate_step']);
    }

    /**
     * Render the quick setup wizard interface
     */
    public function render_wizard_page() {
        $this->current_step = $this->get_current_step();
        
        ?>
        <?php $this->render_wizard_header(); ?>
        
        <div class="b2bsk-quick-setup-wizard" 
             data-ajax-url="<?php echo esc_attr(admin_url('admin-ajax.php')); ?>"
             data-nonce="<?php echo esc_attr(wp_create_nonce('b2bsk_quick_setup')); ?>">
            <div class="wizard-content">
                <?php $this->render_current_step(); ?>
            </div>
        </div>
        <?php
    }

    /**
     * Get current wizard step
     */
    private function get_current_step() {
        $step = sanitize_key($_GET['step'] ?? 'choose');
        return in_array($step, $this->valid_steps) ? $step : 'choose';
    }

    /**
     * Render wizard header with progress indicator
     */
    private function render_wizard_header() {
        $steps = [
            'choose' => __('Choose Scenario', 'b2b-sales-kit'),
            'configure' => __('Configure Settings', 'b2b-sales-kit'),
            'review' => __('Review Setup', 'b2b-sales-kit'),
            'complete' => __('Complete', 'b2b-sales-kit')
        ];
        
        $current_index = array_search($this->current_step, array_keys($steps));
        
        ?>
        <div class="wizard-header">
            <h1 class="wizard-title">
                <?php _e('B2B Scenario Quick Setup', 'b2b-sales-kit'); ?>
            </h1>
            <p class="wizard-subtitle">
                <?php _e('Set up complete B2B customer scenarios with registration roles, customer groups, and pricing rules', 'b2b-sales-kit'); ?>
            </p>
            
            <div class="wizard-progress">
                <?php foreach ($steps as $step_key => $step_label): ?>
                    <?php
                    $step_index = array_search($step_key, array_keys($steps));
                    $is_current = ($step_key === $this->current_step);
                    $is_completed = ($step_index < $current_index);
                    $is_accessible = ($step_index <= $current_index);
                    ?>
                    <div class="progress-step <?php echo $is_current ? 'current' : ''; ?> <?php echo $is_completed ? 'completed' : ''; ?> <?php echo $is_accessible ? 'accessible' : ''; ?>"
                         data-step="<?php echo esc_attr($step_key); ?>">
                        <div class="step-number">
                            <?php if ($is_completed): ?>
                                <span class="dashicons dashicons-yes-alt"></span>
                            <?php else: ?>
                                <?php echo $step_index + 1; ?>
                            <?php endif; ?>
                        </div>
                        <div class="step-label"><?php echo esc_html($step_label); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render current step content
     */
    private function render_current_step() {
        switch ($this->current_step) {
            case 'choose':
                $this->render_choose_scenario_step();
                break;
            case 'configure':
                $this->render_configure_step();
                break;
            case 'review':
                $this->render_review_step();
                break;
            case 'complete':
                $this->render_complete_step();
                break;
            default:
                $this->render_choose_scenario_step();
        }
    }

    /**
     * Step 1: Choose B2B Scenario
     */
    private function render_choose_scenario_step() {
        $templates = $this->quick_setup->get_scenario_templates();
        
        ?>
        <div class="wizard-step" id="step-choose">
            <div class="step-content">
                <h2><?php _e('Choose Your B2B Customer Scenario', 'b2b-sales-kit'); ?></h2>
                <p class="step-description">
                    <?php _e('Select a pre-configured scenario that matches your business needs. Each scenario includes registration forms, customer groups, and pricing rules.', 'b2b-sales-kit'); ?>
                </p>
                
                <div class="scenario-grid">
                    <?php foreach ($templates as $template_id => $template): ?>
                        <div class="scenario-card" data-template="<?php echo esc_attr($template_id); ?>">
                            <div class="card-header">
                                <div class="card-icon">
                                    <span class="dashicons <?php echo esc_attr($template['icon']); ?>"></span>
                                </div>
                                <div class="card-category"><?php echo esc_html(ucfirst($template['category'])); ?></div>
                            </div>
                            
                            <div class="card-content">
                                <h3 class="card-title"><?php echo esc_html($template['title']); ?></h3>
                                <p class="card-description"><?php echo esc_html($template['description']); ?></p>
                                
                                <div class="card-features">
                                    <h4><?php _e('Includes:', 'b2b-sales-kit'); ?></h4>
                                    <ul>
                                        <?php foreach (array_slice($template['role']['features'], 0, 3) as $feature): ?>
                                            <li><?php echo esc_html($feature); ?></li>
                                        <?php endforeach; ?>
                                        <?php if (count($template['role']['features']) > 3): ?>
                                            <li class="more-features">
                                                <?php printf(__('+ %d more features', 'b2b-sales-kit'), count($template['role']['features']) - 3); ?>
                                            </li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                                
                                <div class="card-meta">
                                    <div class="setup-time">
                                        <span class="dashicons dashicons-clock"></span>
                                        <?php echo esc_html($template['setup_time']); ?>
                                    </div>
                                    <div class="fields-count">
                                        <span class="dashicons dashicons-forms"></span>
                                        <?php printf(_n('%d field', '%d fields', count($template['fields']), 'b2b-sales-kit'), count($template['fields'])); ?>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="card-actions">
                                <button type="button" class="button button-secondary preview-template" 
                                        data-template="<?php echo esc_attr($template_id); ?>">
                                    <?php _e('Preview Details', 'b2b-sales-kit'); ?>
                                </button>
                                <button type="button" class="button button-primary select-template" 
                                        data-template="<?php echo esc_attr($template_id); ?>">
                                    <?php _e('Select Scenario', 'b2b-sales-kit'); ?>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    
                    <!-- Custom setup option -->
                    <div class="scenario-card custom-setup">
                        <div class="card-header">
                            <div class="card-icon">
                                <span class="dashicons dashicons-admin-tools"></span>
                            </div>
                            <div class="card-category"><?php _e('Advanced', 'b2b-sales-kit'); ?></div>
                        </div>
                        
                        <div class="card-content">
                            <h3 class="card-title"><?php _e('Custom Setup', 'b2b-sales-kit'); ?></h3>
                            <p class="card-description">
                                <?php _e('Create a registration role manually with full control over all settings and configurations.', 'b2b-sales-kit'); ?>
                            </p>
                            
                            <div class="card-features">
                                <ul>
                                    <li><?php _e('Complete manual control', 'b2b-sales-kit'); ?></li>
                                    <li><?php _e('Custom field selection', 'b2b-sales-kit'); ?></li>
                                    <li><?php _e('Advanced configuration options', 'b2b-sales-kit'); ?></li>
                                </ul>
                            </div>
                        </div>
                        
                        <div class="card-actions">
                            <a href="<?php echo esc_url(admin_url('post-new.php?post_type=b2bsk_reg_role')); ?>" 
                               class="button button-secondary">
                                <?php _e('Manual Setup', 'b2b-sales-kit'); ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Template Preview Modal -->
        <div id="template-preview-modal" class="template-modal" style="display: none;">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 id="preview-title"></h3>
                    <button type="button" class="modal-close">
                        <span class="dashicons dashicons-no-alt"></span>
                    </button>
                </div>
                <div class="modal-body">
                    <div id="preview-content">
                        <!-- Content loaded via AJAX -->
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="button button-secondary modal-close">
                        <?php _e('Close', 'b2b-sales-kit'); ?>
                    </button>
                    <button type="button" class="button button-primary select-from-preview">
                        <?php _e('Select This Scenario', 'b2b-sales-kit'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Step 2: Configure Scenario Settings
     */
    private function render_configure_step() {
        $template_id = sanitize_key($_GET['template'] ?? '');
        $template = $this->quick_setup->get_scenario_template($template_id);
        
        if (!$template) {
            $this->redirect_to_step('choose');
            return;
        }
        
        ?>
        <div class="wizard-step" id="step-configure">
            <div class="step-content">
                <div class="step-header">
                    <h2><?php printf(__('Configure: %s', 'b2b-sales-kit'), esc_html($template['title'])); ?></h2>
                    <p class="step-description">
                        <?php _e('Customize the settings for your B2B scenario. All settings can be changed later if needed.', 'b2b-sales-kit'); ?>
                    </p>
                </div>
                
                <form id="scenario-configuration-form" data-template="<?php echo esc_attr($template_id); ?>">
                    <?php wp_nonce_field('b2bsk_quick_setup', 'setup_nonce'); ?>
                    
                    <div class="configuration-sections">
                        
                        <!-- Basic Settings Section -->
                        <div class="config-section">
                            <h3><?php _e('Basic Settings', 'b2b-sales-kit'); ?></h3>
                            
                            <table class="form-table">
                                <tr>
                                    <th scope="row">
                                        <label for="role_name"><?php _e('Role Name', 'b2b-sales-kit'); ?></label>
                                    </th>
                                    <td>
                                        <input type="text" id="role_name" name="role_name" 
                                               value="<?php echo esc_attr($template['role']['title']); ?>" 
                                               class="regular-text" />
                                        <p class="description">
                                            <?php _e('Name for this registration role', 'b2b-sales-kit'); ?>
                                        </p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row">
                                        <label for="role_description"><?php _e('Description', 'b2b-sales-kit'); ?></label>
                                    </th>
                                    <td>
                                        <textarea id="role_description" name="role_description" 
                                                  rows="3" class="large-text"><?php echo esc_textarea($template['role']['description']); ?></textarea>
                                        <p class="description">
                                            <?php _e('Brief description of this role type', 'b2b-sales-kit'); ?>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </div>
                        
                        <!-- Configuration Options Section -->
                        <?php if (isset($template['config_options']) && !empty($template['config_options'])): ?>
                            <div class="config-section">
                                <h3><?php _e('Scenario Settings', 'b2b-sales-kit'); ?></h3>
                                
                                <table class="form-table">
                                    <?php foreach ($template['config_options'] as $option_key => $option_config): ?>
                                        <tr>
                                            <th scope="row">
                                                <label for="<?php echo esc_attr($option_key); ?>">
                                                    <?php echo esc_html($option_config['label']); ?>
                                                </label>
                                            </th>
                                            <td>
                                                <?php $this->render_config_field($option_key, $option_config); ?>
                                                <?php if (isset($option_config['description'])): ?>
                                                    <p class="description">
                                                        <?php echo esc_html($option_config['description']); ?>
                                                    </p>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </table>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Customer Group Section -->
                        <?php if (isset($template['customer_group']) && $template['customer_group']['create_group']): ?>
                            <div class="config-section">
                                <h3><?php _e('Customer Group', 'b2b-sales-kit'); ?></h3>
                                
                                <table class="form-table">
                                    <tr>
                                        <th scope="row">
                                            <?php _e('Group Creation', 'b2b-sales-kit'); ?>
                                        </th>
                                        <td>
                                            <label>
                                                <input type="radio" name="group_option" value="create" checked />
                                                <?php printf(__('Create new group: "%s"', 'b2b-sales-kit'), esc_html($template['customer_group']['group_name'])); ?>
                                            </label>
                                            <br>
                                            <label>
                                                <input type="radio" name="group_option" value="existing" />
                                                <?php _e('Use existing group:', 'b2b-sales-kit'); ?>
                                                <select name="existing_group_id" disabled>
                                                    <option value=""><?php _e('Select Group', 'b2b-sales-kit'); ?></option>
                                                    <?php $this->render_existing_groups_options(); ?>
                                                </select>
                                            </label>
                                            <br>
                                            <label>
                                                <input type="radio" name="group_option" value="none" />
                                                <?php _e('No customer group (manual assignment)', 'b2b-sales-kit'); ?>
                                            </label>
                                        </td>
                                    </tr>
                                    <tr class="group-name-row">
                                        <th scope="row">
                                            <label for="group_name"><?php _e('Group Name', 'b2b-sales-kit'); ?></label>
                                        </th>
                                        <td>
                                            <input type="text" id="group_name" name="group_name" 
                                                   value="<?php echo esc_attr($template['customer_group']['group_name']); ?>" 
                                                   class="regular-text" />
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Required Fields Section -->
                        <div class="config-section">
                            <h3><?php _e('Required Fields', 'b2b-sales-kit'); ?></h3>
                            <p class="section-description">
                                <?php _e('Select which custom fields should be required for this registration role.', 'b2b-sales-kit'); ?>
                            </p>
                            
                            <div class="notice notice-info inline" style="margin: 0 0 20px 0; padding: 12px;">
                                <p style="margin: 0;">
                                    <span class="dashicons dashicons-info" style="float: left; margin: 1px 6px 0 0;"></span>
                                    <strong><?php _e('Note:', 'b2b-sales-kit'); ?></strong> 
                                    <?php _e('These are the core fields for this scenario. You can add additional custom fields anytime after setup using the Field Mapping interface.', 'b2b-sales-kit'); ?>
                                </p>
                            </div>
                            
                            <div class="fields-checklist">
                                <?php foreach ($template['fields'] as $field_config): ?>
                                    <?php 
                                    $field_key = 'require_' . $field_config['name'];
                                    $is_configurable = isset($field_config['configurable']) && $field_config['configurable'];
                                    $is_required_by_default = $field_config['required'];
                                    ?>
                                    <label class="field-checkbox">
                                        <input type="checkbox" 
                                               name="<?php echo esc_attr($field_key); ?>" 
                                               value="1" 
                                               <?php checked(!$is_configurable || $is_required_by_default); ?>
                                               <?php disabled(!$is_configurable); ?> />
                                        <strong><?php echo esc_html($field_config['label']); ?></strong>
                                        <span class="field-type"><?php echo esc_html(ucfirst($field_config['type'])); ?></span>
                                        <?php if (isset($field_config['description'])): ?>
                                            <br><span class="field-description"><?php echo esc_html($field_config['description']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!$is_configurable): ?>
                                            <em class="required-note"><?php _e('(Required)', 'b2b-sales-kit'); ?></em>
                                        <?php endif; ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                    </div>
                    
                    <div class="wizard-actions">
                        <button type="button" class="button button-secondary wizard-back">
                            <?php _e('← Back', 'b2b-sales-kit'); ?>
                        </button>
                        <button type="button" class="button button-primary wizard-continue" id="continue-to-review">
                            <?php _e('Continue to Review →', 'b2b-sales-kit'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php
    }

    /**
     * Render configuration field based on type
     */
    private function render_config_field($option_key, $option_config) {
        $default_value = $option_config['default'] ?? '';
        
        switch ($option_config['type']) {
            case 'number':
                ?>
                <input type="number" 
                       id="<?php echo esc_attr($option_key); ?>" 
                       name="<?php echo esc_attr($option_key); ?>" 
                       value="<?php echo esc_attr($default_value); ?>"
                       min="<?php echo esc_attr($option_config['min'] ?? ''); ?>"
                       max="<?php echo esc_attr($option_config['max'] ?? ''); ?>"
                       step="<?php echo esc_attr($option_config['step'] ?? '1'); ?>"
                       class="small-text" />
                <?php
                break;
                
            case 'checkbox':
                ?>
                <label>
                    <input type="checkbox" 
                           id="<?php echo esc_attr($option_key); ?>" 
                           name="<?php echo esc_attr($option_key); ?>" 
                           value="1" 
                           <?php checked($default_value); ?> />
                    <?php echo esc_html($option_config['label']); ?>
                </label>
                <?php
                break;
                
            case 'select':
                ?>
                <select id="<?php echo esc_attr($option_key); ?>" 
                        name="<?php echo esc_attr($option_key); ?>">
                    <?php foreach ($option_config['options'] as $value => $label): ?>
                        <option value="<?php echo esc_attr($value); ?>" 
                                <?php selected($default_value, $value); ?>>
                            <?php echo esc_html($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php
                break;
                
            default:
                ?>
                <input type="text" 
                       id="<?php echo esc_attr($option_key); ?>" 
                       name="<?php echo esc_attr($option_key); ?>" 
                       value="<?php echo esc_attr($default_value); ?>"
                       class="regular-text" />
                <?php
                break;
        }
    }

    /**
     * Render existing customer groups options
     */
    private function render_existing_groups_options() {
        $groups = get_posts([
            'post_type' => 'b2bsk_group',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'title',
            'order' => 'ASC'
        ]);
        
        foreach ($groups as $group) {
            echo '<option value="' . esc_attr($group->ID) . '">' . esc_html($group->post_title) . '</option>';
        }
    }

    /**
     * Step 3: Review Setup
     */
    private function render_review_step() {
        $template_id = sanitize_key($_GET['template'] ?? '');
        $template = $this->quick_setup->get_scenario_template($template_id);
        
        ?>
        <div class="wizard-step" id="step-review">
            <div class="step-content">
                <h2><?php _e('Review Setup', 'b2b-sales-kit'); ?></h2>
                <p class="step-description">
                    <?php _e('Review your B2B scenario configuration before creating. You can make changes later if needed.', 'b2b-sales-kit'); ?>
                </p>
                
                <div id="review-content">
                    <?php if ($template): ?>
                        <div class="review-section">
                            <h3><?php _e('Selected Template', 'b2b-sales-kit'); ?></h3>
                            <div class="review-content">
                                <ul class="review-list">
                                    <li><strong><?php _e('Template:', 'b2b-sales-kit'); ?></strong> <?php echo esc_html($template['title']); ?></li>
                                    <li><?php echo esc_html($template['description']); ?></li>
                                </ul>
                            </div>
                        </div>
                        <div class="notice notice-info">
                            <p><?php _e('Complete configuration details will appear here after you configure your settings.', 'b2b-sales-kit'); ?></p>
                        </div>
                    <?php else: ?>
                        <div class="notice notice-warning">
                            <p><?php _e('Please select a template and configure your settings first.', 'b2b-sales-kit'); ?></p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="wizard-actions">
                    <button type="button" class="button button-secondary wizard-back">
                        <?php _e('← Back to Configure', 'b2b-sales-kit'); ?>
                    </button>
                    <button type="button" class="button button-primary wizard-create" id="create-scenario">
                        <?php _e('Create B2B Scenario', 'b2b-sales-kit'); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Step 4: Complete
     */
    private function render_complete_step() {
        ?>
        <div class="wizard-step" id="step-complete">
            <div class="step-content">
                <div id="completion-content">
                    <!-- Content loaded after successful creation -->
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * AJAX: Get template preview details
     */
    public function ajax_get_template_preview() {
        check_ajax_referer('b2bsk_quick_setup', 'nonce');
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Unauthorized access.', 'b2b-sales-kit')], 403);
        }

        $template_id = sanitize_key($_POST['template_id'] ?? '');
        $template = $this->quick_setup->get_scenario_template($template_id);
        
        if (!$template) {
            wp_send_json_error(['message' => __('Template not found', 'b2b-sales-kit')]);
        }
        
        ob_start();
        ?>
        <div class="template-preview">
            <div class="preview-header">
                <div class="template-icon">
                    <span class="dashicons <?php echo esc_attr($template['icon']); ?>"></span>
                </div>
                <div class="template-meta">
                    <h4><?php echo esc_html($template['title']); ?></h4>
                    <p><?php echo esc_html($template['description']); ?></p>
                    <div class="template-stats">
                        <span class="stat">
                            <span class="dashicons dashicons-clock"></span>
                            <?php echo esc_html($template['setup_time']); ?>
                        </span>
                        <span class="stat">
                            <span class="dashicons dashicons-forms"></span>
                            <?php printf(_n('%d field', '%d fields', count($template['fields']), 'b2b-sales-kit'), count($template['fields'])); ?>
                        </span>
                    </div>
                </div>
            </div>
            
            <div class="preview-sections">
                <div class="preview-section">
                    <h5><?php _e('Features Included', 'b2b-sales-kit'); ?></h5>
                    <ul class="features-list">
                        <?php foreach ($template['role']['features'] as $feature): ?>
                            <li><?php echo esc_html($feature); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
                <div class="preview-section">
                    <h5><?php _e('Registration Fields', 'b2b-sales-kit'); ?></h5>
                    <ul class="fields-list">
                        <?php foreach ($template['fields'] as $field): ?>
                            <li>
                                <strong><?php echo esc_html($field['label']); ?></strong>
                                <span class="field-type">(<?php echo esc_html(ucfirst($field['type'])); ?>)</span>
                                <?php if ($field['required']): ?>
                                    <span class="required">*</span>
                                <?php endif; ?>
                                <?php if (isset($field['description'])): ?>
                                    <br><small><?php echo esc_html($field['description']); ?></small>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
                <?php if (isset($template['customer_group']) && $template['customer_group']['create_group']): ?>
                    <div class="preview-section">
                        <h5><?php _e('Customer Group', 'b2b-sales-kit'); ?></h5>
                        <p><?php printf(__('Creates "%s" customer group with auto-assignment', 'b2b-sales-kit'), esc_html($template['customer_group']['group_name'])); ?></p>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($template['pricing_rules']) && !empty($template['pricing_rules'])): ?>
                    <div class="preview-section">
                        <h5><?php _e('Pricing Rules', 'b2b-sales-kit'); ?></h5>
                        <ul class="pricing-list">
                            <?php foreach ($template['pricing_rules'] as $rule): ?>
                                <li>
                                    <?php if ($rule['type'] === 'percentage_discount'): ?>
                                        <?php printf(__('%d%% base discount', 'b2b-sales-kit'), $rule['value']); ?>
                                    <?php elseif ($rule['type'] === 'tiered_discount'): ?>
                                        <?php _e('Volume tier pricing', 'b2b-sales-kit'); ?>
                                        <?php if (isset($rule['tiers'])): ?>
                                            <ul class="tier-list">
                                                <?php foreach ($rule['tiers'] as $tier): ?>
                                                    <li><?php printf(__('%d+ items: +%d%% discount', 'b2b-sales-kit'), $tier['min_qty'], $tier['discount']); ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
        
        $html = ob_get_clean();
        wp_send_json_success(['html' => $html, 'title' => $template['title']]);
    }

    /**
     * AJAX: Create B2B scenario
     */
    public function ajax_create_scenario() {
        check_ajax_referer('b2bsk_quick_setup', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Unauthorized access.', 'b2b-sales-kit')], 403);
        }
        
        $template_id = sanitize_key($_POST['template_id'] ?? '');
        $configuration = $this->sanitize_configuration($_POST['configuration'] ?? []);
        
        $result = $this->quick_setup->apply_scenario($template_id, $configuration);
        
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()]);
        }
        
        $summary = $this->quick_setup->get_scenario_summary($result, $template_id);
        
        wp_send_json_success([
            'summary' => $summary,
            'created_items' => $result
        ]);
    }

    /**
     * AJAX: Validate wizard step
     */
    public function ajax_validate_step() {
        check_ajax_referer('b2bsk_quick_setup', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Unauthorized access.', 'b2b-sales-kit')], 403);
        }
        
        $step = sanitize_key($_POST['step'] ?? '');
        $data = $_POST['data'] ?? [];
        
        $errors = [];
        
        switch ($step) {
            case 'configure':
                $errors = $this->validate_configuration_step($data);
                break;
        }
        
        if (empty($errors)) {
            wp_send_json_success(['valid' => true]);
        } else {
            wp_send_json_error(['errors' => $errors]);
        }
    }

    /**
     * Validate configuration step data
     */
    private function validate_configuration_step($data) {
        $errors = [];
        
        if (empty($data['role_name'])) {
            $errors['role_name'] = __('Role name is required', 'b2b-sales-kit');
        }
        
        if (isset($data['discount_percentage'])) {
            $discount = intval($data['discount_percentage']);
            if ($discount < 0 || $discount > 100) {
                $errors['discount_percentage'] = __('Discount percentage must be between 0 and 100', 'b2b-sales-kit');
            }
        }
        
        return $errors;
    }

    /**
     * Sanitize configuration data
     */
    private function sanitize_configuration($configuration) {
        $sanitized = [];
        
        foreach ($configuration as $key => $value) {
            if (is_array($value)) {
                $sanitized[$key] = array_map('sanitize_text_field', $value);
            } else {
                $sanitized[$key] = sanitize_text_field($value);
            }
        }
        
        return $sanitized;
    }

    /**
     * Redirect to specific wizard step
     */
    private function redirect_to_step($step) {
        $url = admin_url('admin.php?page=b2bsk-registration-roles&tab=quick-setup&step=' . $step);
        wp_redirect($url);
        exit;
    }
}
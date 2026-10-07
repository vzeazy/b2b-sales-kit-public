<?php
/**
 * Registration Role Cards Template
 * 
 * Displays visual role cards to replace the dropdown
 *
 * @package B2BSalesKit
 * @subpackage Modules\Registration\Templates
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Get enabled registration roles
$roles = get_posts(array(
    'post_type'      => 'b2bsk_reg_role',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'orderby'        => 'menu_order',
    'order'          => 'ASC',
    'meta_query'     => array(
        array(
            'key'     => '_b2bsk_reg_role_status',
            'value'   => 'yes',
            'compare' => '=',
        ),
    ),
));

if (empty($roles)) {
    return;
}

$selected_role = isset($_POST['b2bsk_user_type']) ? sanitize_text_field($_POST['b2bsk_user_type']) : '';
?>

<div class="b2bsk-registration-roles-section">
    <h3 class="b2bsk-roles-heading"><?php esc_html_e('Select Your Account Type', 'b2b-sales-kit'); ?></h3>
    <p class="b2bsk-roles-description"><?php esc_html_e('Choose the option that best describes your business needs:', 'b2b-sales-kit'); ?></p>
    
    <div class="b2bsk-role-cards-container" role="radiogroup" aria-labelledby="b2bsk-roles-heading">
        <?php foreach ($roles as $role): 
            $non_selectable = get_post_meta($role->ID, '_b2bsk_reg_role_non_selectable', true);
            if ('yes' === $non_selectable) {
                continue; // Skip placeholder roles in card view
            }
            if (\B2BSalesKit\Core\B2BSK_Helper::is_b2b_registration_disabled() && 'b2c' !== get_post_meta($role->ID, '_b2bsk_reg_role_auto_group', true)) {
                continue; // Registration Mode "Disabled" closes B2B roles
            }
            
            // Get role metadata (description and features are the useful ones)
            $description = get_post_meta($role->ID, '_b2bsk_reg_role_description', true) ?: '';
            $features = get_post_meta($role->ID, '_b2bsk_reg_role_features', true);
            $features = $features ? unserialize($features) : array();
            $approval = \B2BSalesKit\Core\B2BSK_Helper::registration_requires_approval($role->ID) ? 'manual' : 'automatic';
            
            $is_selected = ($selected_role == $role->ID);
            $card_classes = 'b2bsk-role-card';
            if ($is_selected) {
                $card_classes .= ' b2bsk-role-card--selected';
            }
        ?>
        <label class="<?php echo esc_attr($card_classes); ?>" 
               data-role-id="<?php echo esc_attr($role->ID); ?>"
               data-approval="<?php echo esc_attr($approval); ?>">
            
            <input type="radio" 
                   name="b2bsk_user_type_radio" 
                   value="<?php echo esc_attr($role->ID); ?>" 
                   <?php checked($is_selected); ?>
                   data-role-id="<?php echo esc_attr($role->ID); ?>"
                   class="b2bsk-role-radio">
            
            <div class="b2bsk-role-card__content">
                <div class="b2bsk-role-card__header">
                    <h4 class="b2bsk-role-card__title"><?php echo esc_html($role->post_title); ?></h4>
                    <?php if ('manual' === $approval): ?>
                        <span class="b2bsk-approval-badge b2bsk-approval-badge--manual" title="<?php esc_attr_e('Requires manual approval', 'b2b-sales-kit'); ?>">
                            <?php esc_html_e('Approval Required', 'b2b-sales-kit'); ?>
                        </span>
                    <?php endif; ?>
                </div>
                
                <?php if ($description): ?>
                <div class="b2bsk-role-card__description">
                    <p><?php echo esc_html($description); ?></p>
                </div>
                <?php endif; ?>
                
                <?php if (!empty($features) && count($features) > 0): ?>
                <div class="b2bsk-role-card__features">
                    <span class="b2bsk-features-preview">
                        <?php 
                        // Show first 2 features as a preview
                        $preview_features = array_slice($features, 0, 2);
                        echo esc_html(implode(' • ', $preview_features));
                        
                        if (count($features) > 2): ?>
                            <span class="b2bsk-features-more"> • <?php printf(esc_html__('and %d more', 'b2b-sales-kit'), count($features) - 2); ?></span>
                        <?php endif; ?>
                    </span>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Selection indicator -->
            <div class="b2bsk-role-card__selection-indicator" aria-hidden="true">
                <span class="dashicons dashicons-yes-alt"></span>
            </div>
        </label>
        <?php endforeach; ?>
    </div>
    
    <!-- Hidden input for form submission -->
    <input type="hidden" name="b2bsk_user_type" id="b2bsk_user_type" value="<?php echo esc_attr($selected_role); ?>" required>
    
    <!-- Error message container -->
    <div class="b2bsk-role-error" style="display: none;" role="alert" aria-live="polite">
        <span class="dashicons dashicons-warning"></span>
        <span class="b2bsk-error-text"><?php esc_html_e('Please select an account type to continue.', 'b2b-sales-kit'); ?></span>
    </div>
</div>

<!-- Loading overlay for dynamic field loading -->
<div class="b2bsk-loading-overlay" style="display: none;">
    <div class="b2bsk-loading-content">
        <div class="b2bsk-spinner"></div>
        <p><?php esc_html_e('Loading registration form...', 'b2b-sales-kit'); ?></p>
    </div>
</div>
<?php
/**
 * Checkout Fields Metabox Configuration
 *
 * Handles the metabox interface for configuring checkout field
 * settings, validation, visibility, and other options.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/CheckoutFields/Admin
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\CheckoutFields\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Checkout fields metabox class.
 */
class B2BSK_Checkout_Fields_Metabox {

    /**
     * Initialize metabox functionality.
     */
    public function init() {
        $this->register_hooks();
    }

    /**
     * Register metabox hooks.
     */
    private function register_hooks() {
        add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
        add_action( 'save_post', array( $this, 'save_meta_data' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_metabox_scripts' ) );
    }

    /**
     * Add metaboxes to checkout field edit screen.
     */
    public function add_meta_boxes() {
        add_meta_box(
            'b2bsk_field_configuration',
            __( 'Field Configuration', 'b2b-sales-kit' ),
            array( $this, 'render_field_configuration_metabox' ),
            'b2bsk_checkout_field',
            'normal',
            'high'
        );

        add_meta_box(
            'b2bsk_field_visibility',
            __( 'Visibility & Access Control', 'b2b-sales-kit' ),
            array( $this, 'render_field_visibility_metabox' ),
            'b2bsk_checkout_field',
            'normal',
            'high'
        );

        add_meta_box(
            'b2bsk_field_placement',
            __( 'Field Placement', 'b2b-sales-kit' ),
            array( $this, 'render_field_placement_metabox' ),
            'b2bsk_checkout_field',
            'side',
            'default'
        );

        add_meta_box(
            'b2bsk_field_validation',
            __( 'Validation Rules', 'b2b-sales-kit' ),
            array( $this, 'render_field_validation_metabox' ),
            'b2bsk_checkout_field',
            'normal',
            'default'
        );

        add_meta_box(
            'b2bsk_field_data_handling',
            __( 'Data Handling', 'b2b-sales-kit' ),
            array( $this, 'render_field_data_handling_metabox' ),
            'b2bsk_checkout_field',
            'side',
            'default'
        );

        add_meta_box(
            'b2bsk_field_preview',
            __( 'Field Preview', 'b2b-sales-kit' ),
            array( $this, 'render_field_preview_metabox' ),
            'b2bsk_checkout_field',
            'side',
            'low'
        );
    }

    /**
     * Enqueue metabox-specific scripts.
     *
     * @param string $hook_suffix Current admin page hook suffix.
     */
    public function enqueue_metabox_scripts( $hook_suffix ) {
        if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || $screen->post_type !== 'b2bsk_checkout_field' ) {
            return;
        }

        // Field configuration script - only if file exists
        $admin_js = dirname( __DIR__ ) . '/assets/admin/js/checkout-fields-admin.js';
        if ( file_exists( $admin_js ) ) {
            wp_enqueue_script(
                'b2bsk-field-configuration',
                plugin_dir_url( dirname( __DIR__ ) ) . '/assets/admin/js/checkout-fields-admin.js',
                array( 'jquery', 'wp-color-picker' ),
                '1.0.0',
                true
            );
        }

        // Color picker for CSS customization
        wp_enqueue_style( 'wp-color-picker' );

        // Localize data
        wp_localize_script( 'b2bsk-field-configuration', 'b2bskFieldConfig', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'b2bsk_field_config' ),
            'groups' => $this->get_b2b_groups(),
            'roles' => $this->get_wp_roles(),
            'field_types' => $this->get_field_types(),
            'strings' => array(
                'loading_groups' => __( 'Loading groups...', 'b2b-sales-kit' ),
                'no_groups_found' => __( 'No groups found.', 'b2b-sales-kit' ),
                'add_choice' => __( 'Add Choice', 'b2b-sales-kit' ),
                'remove_choice' => __( 'Remove', 'b2b-sales-kit' ),
            ),
        ) );
    }

    /**
     * Render field configuration metabox.
     *
     * @param WP_Post $post Post object.
     */
    public function render_field_configuration_metabox( $post ) {
        wp_nonce_field( 'b2bsk_checkout_field_meta', 'b2bsk_checkout_field_nonce' );

        $field_type = get_post_meta( $post->ID, '_b2bsk_field_type', true );
        $field_label = get_post_meta( $post->ID, '_b2bsk_field_label', true );
        $field_placeholder = get_post_meta( $post->ID, '_b2bsk_field_placeholder', true );
        $field_description = get_post_meta( $post->ID, '_b2bsk_field_description', true );
        $field_required = get_post_meta( $post->ID, '_b2bsk_field_required', true );
        $field_enabled = get_post_meta( $post->ID, '_b2bsk_field_enabled', true );
        $field_choices = get_post_meta( $post->ID, '_b2bsk_field_choices', true );
        $field_default_value = get_post_meta( $post->ID, '_b2bsk_field_default_value', true );
        $field_css_class = get_post_meta( $post->ID, '_b2bsk_field_css_class', true );

        // Decode choices if JSON
        if ( is_string( $field_choices ) ) {
            $choices_decoded = json_decode( $field_choices, true );
            if ( json_last_error() === JSON_ERROR_NONE ) {
                $field_choices = $choices_decoded;
            }
        }

        // Set defaults
        $field_enabled = $field_enabled ?: 'yes';
        $field_required = $field_required ?: 'no';
        ?>

        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="b2bsk_field_enabled"><?php esc_html_e( 'Field Status', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <label>
                        <input type="checkbox" id="b2bsk_field_enabled" name="b2bsk_field_enabled" value="yes" <?php checked( $field_enabled, 'yes' ); ?> />
                        <?php esc_html_e( 'Enable this field', 'b2b-sales-kit' ); ?>
                    </label>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_type"><?php esc_html_e( 'Field Type', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <select id="b2bsk_field_type" name="b2bsk_field_type" class="regular-text">
                        <?php foreach ( $this->get_field_types() as $type => $config ) : ?>
                            <option value="<?php echo esc_attr( $type ); ?>" <?php selected( $field_type, $type ); ?>>
                                <?php echo esc_html( $config['label'] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php esc_html_e( 'Select the type of field to display.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_label"><?php esc_html_e( 'Field Label', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <input type="text" id="b2bsk_field_label" name="b2bsk_field_label" value="<?php echo esc_attr( $field_label ); ?>" class="regular-text" />
                    <p class="description"><?php esc_html_e( 'The label displayed to users.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_placeholder"><?php esc_html_e( 'Placeholder Text', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <input type="text" id="b2bsk_field_placeholder" name="b2bsk_field_placeholder" value="<?php echo esc_attr( $field_placeholder ); ?>" class="regular-text" />
                    <p class="description"><?php esc_html_e( 'Placeholder text shown inside the field.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_description"><?php esc_html_e( 'Help Text', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <textarea id="b2bsk_field_description" name="b2bsk_field_description" rows="3" class="large-text"><?php echo esc_textarea( $field_description ); ?></textarea>
                    <p class="description"><?php esc_html_e( 'Additional help text displayed below the field.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_required"><?php esc_html_e( 'Required Field', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <label>
                        <input type="checkbox" id="b2bsk_field_required" name="b2bsk_field_required" value="yes" <?php checked( $field_required, 'yes' ); ?> />
                        <?php esc_html_e( 'Make this field required', 'b2b-sales-kit' ); ?>
                    </label>
                </td>
            </tr>

            <tr id="b2bsk-field-choices" style="display: none;">
                <th scope="row">
                    <label><?php esc_html_e( 'Field Choices', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <div class="b2bsk-choices-container">
                        <?php if ( is_array( $field_choices ) && ! empty( $field_choices ) ) : ?>
                            <?php foreach ( $field_choices as $index => $choice ) : ?>
                                <div class="b2bsk-choice-row">
                                    <input type="text" name="b2bsk_field_choices[]" value="<?php echo esc_attr( $choice ); ?>" class="regular-text" />
                                    <button type="button" class="button b2bsk-remove-choice"><?php esc_html_e( 'Remove', 'b2b-sales-kit' ); ?></button>
                                </div>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <div class="b2bsk-choice-row">
                                <input type="text" name="b2bsk_field_choices[]" value="" class="regular-text" placeholder="<?php esc_attr_e( 'Choice option', 'b2b-sales-kit' ); ?>" />
                                <button type="button" class="button b2bsk-remove-choice"><?php esc_html_e( 'Remove', 'b2b-sales-kit' ); ?></button>
                            </div>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="button b2bsk-add-choice"><?php esc_html_e( 'Add Choice', 'b2b-sales-kit' ); ?></button>
                    <p class="description"><?php esc_html_e( 'Options for select, radio, and checkbox fields.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_default_value"><?php esc_html_e( 'Default Value', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <input type="text" id="b2bsk_field_default_value" name="b2bsk_field_default_value" value="<?php echo esc_attr( $field_default_value ); ?>" class="regular-text" />
                    <p class="description"><?php esc_html_e( 'Default value for the field.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_css_class"><?php esc_html_e( 'CSS Classes', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <input type="text" id="b2bsk_field_css_class" name="b2bsk_field_css_class" value="<?php echo esc_attr( $field_css_class ); ?>" class="regular-text" />
                    <p class="description"><?php esc_html_e( 'Additional CSS classes for styling (space-separated).', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Render field visibility metabox.
     *
     * @param WP_Post $post Post object.
     */
    public function render_field_visibility_metabox( $post ) {
        $field_visibility = get_post_meta( $post->ID, '_b2bsk_field_visibility', true );
        $visible_groups = get_post_meta( $post->ID, '_b2bsk_field_visible_groups', true );
        $visible_roles = get_post_meta( $post->ID, '_b2bsk_field_visible_roles', true );
        $conditional_logic = get_post_meta( $post->ID, '_b2bsk_field_conditional_logic', true );

        // Decode JSON arrays
        if ( is_string( $visible_groups ) ) {
            $groups_decoded = json_decode( $visible_groups, true );
            if ( json_last_error() === JSON_ERROR_NONE ) {
                $visible_groups = $groups_decoded;
            }
        }

        if ( is_string( $visible_roles ) ) {
            $roles_decoded = json_decode( $visible_roles, true );
            if ( json_last_error() === JSON_ERROR_NONE ) {
                $visible_roles = $roles_decoded;
            }
        }

        // Set defaults
        $field_visibility = $field_visibility ?: 'all';
        $visible_groups = is_array( $visible_groups ) ? $visible_groups : array();
        $visible_roles = is_array( $visible_roles ) ? $visible_roles : array();
        ?>

        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="b2bsk_field_visibility"><?php esc_html_e( 'Show Field To', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <select id="b2bsk_field_visibility" name="b2bsk_field_visibility" class="regular-text">
                        <option value="all" <?php selected( $field_visibility, 'all' ); ?>><?php esc_html_e( 'All Users', 'b2b-sales-kit' ); ?></option>
                        <option value="guest" <?php selected( $field_visibility, 'guest' ); ?>><?php esc_html_e( 'Guests Only', 'b2b-sales-kit' ); ?></option>
                        <option value="logged_in" <?php selected( $field_visibility, 'logged_in' ); ?>><?php esc_html_e( 'Logged In Users', 'b2b-sales-kit' ); ?></option>
                        <option value="b2b" <?php selected( $field_visibility, 'b2b' ); ?>><?php esc_html_e( 'B2B Users Only', 'b2b-sales-kit' ); ?></option>
                        <option value="b2c" <?php selected( $field_visibility, 'b2c' ); ?>><?php esc_html_e( 'B2C Users Only', 'b2b-sales-kit' ); ?></option>
                        <option value="groups" <?php selected( $field_visibility, 'groups' ); ?>><?php esc_html_e( 'Specific Groups', 'b2b-sales-kit' ); ?></option>
                        <option value="roles" <?php selected( $field_visibility, 'roles' ); ?>><?php esc_html_e( 'Specific Roles', 'b2b-sales-kit' ); ?></option>
                    </select>
                </td>
            </tr>

            <tr id="b2bsk-groups-selection" style="display: <?php echo $field_visibility === 'groups' ? 'table-row' : 'none'; ?>;">
                <th scope="row">
                    <label><?php esc_html_e( 'Select Groups', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <div class="b2bsk-checkbox-group">
                        <?php 
                        $groups = $this->get_b2b_groups();
                        if ( ! empty( $groups ) ) :
                            foreach ( $groups as $group ) : ?>
                                <label>
                                    <input type="checkbox" name="b2bsk_field_visible_groups[]" value="<?php echo esc_attr( $group->ID ); ?>" <?php checked( in_array( (int) $group->ID, (array) $visible_groups ) ); ?> />
                                    <?php echo esc_html( $group->post_title ); ?>
                                </label><br />
                            <?php endforeach;
                        else : ?>
                            <p><em><?php esc_html_e( 'No B2B groups found. Create groups first in the Groups section.', 'b2b-sales-kit' ); ?></em></p>
                            <?php if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) : ?>
                                <p><strong>Debug:</strong> Searched for post_type: 'b2bsk_group' with status 'publish'</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <p class="description"><?php esc_html_e( 'Select which B2B groups can see this field.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr id="b2bsk-roles-selection" style="display: <?php echo $field_visibility === 'roles' ? 'table-row' : 'none'; ?>;">
                <th scope="row">
                    <label><?php esc_html_e( 'Select Roles', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <div class="b2bsk-checkbox-group">
                        <?php foreach ( $this->get_wp_roles() as $role_key => $role_name ) : ?>
                            <label>
                                <input type="checkbox" name="b2bsk_field_visible_roles[]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( $role_key, $visible_roles ) ); ?> />
                                <?php echo esc_html( $role_name ); ?>
                            </label><br />
                        <?php endforeach; ?>
                    </div>
                    <p class="description"><?php esc_html_e( 'Select which user roles can see this field.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label><?php esc_html_e( 'Conditional Logic', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <p class="description">
                        <?php esc_html_e( 'Conditional logic will be available in Phase 3 of the implementation.', 'b2b-sales-kit' ); ?>
                    </p>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Render field placement metabox.
     *
     * @param WP_Post $post Post object.
     */
    public function render_field_placement_metabox( $post ) {
        $field_section = get_post_meta( $post->ID, '_b2bsk_field_section', true );
        $field_position = get_post_meta( $post->ID, '_b2bsk_field_position', true );
        $field_priority = get_post_meta( $post->ID, '_b2bsk_field_priority', true );
        $field_width = get_post_meta( $post->ID, '_b2bsk_field_width', true );

        // Set defaults
        $field_section = $field_section ?: 'billing';
        $field_position = $field_position ?: 'after';
        $field_priority = $field_priority ?: '50';
        $field_width = $field_width ?: 'full';
        ?>

        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="b2bsk_field_section"><?php esc_html_e( 'Section', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <select id="b2bsk_field_section" name="b2bsk_field_section" class="widefat">
                        <option value="billing" <?php selected( $field_section, 'billing' ); ?>><?php esc_html_e( 'Billing', 'b2b-sales-kit' ); ?></option>
                        <option value="shipping" <?php selected( $field_section, 'shipping' ); ?>><?php esc_html_e( 'Shipping', 'b2b-sales-kit' ); ?></option>
                        <option value="order" <?php selected( $field_section, 'order' ); ?>><?php esc_html_e( 'Order Review', 'b2b-sales-kit' ); ?></option>
                        <option value="account" <?php selected( $field_section, 'account' ); ?>><?php esc_html_e( 'Account', 'b2b-sales-kit' ); ?></option>
                        <option value="custom" <?php selected( $field_section, 'custom' ); ?>><?php esc_html_e( 'Custom Section', 'b2b-sales-kit' ); ?></option>
                    </select>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_priority"><?php esc_html_e( 'Display Order', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <input type="number" id="b2bsk_field_priority" name="b2bsk_field_priority" value="<?php echo esc_attr( $field_priority ); ?>" min="1" max="999" class="small-text" />
                    <p class="description"><?php esc_html_e( 'Lower numbers display first.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_width"><?php esc_html_e( 'Field Width', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <select id="b2bsk_field_width" name="b2bsk_field_width" class="widefat">
                        <option value="full" <?php selected( $field_width, 'full' ); ?>><?php esc_html_e( 'Full Width', 'b2b-sales-kit' ); ?></option>
                        <option value="half" <?php selected( $field_width, 'half' ); ?>><?php esc_html_e( 'Half Width', 'b2b-sales-kit' ); ?></option>
                        <option value="third" <?php selected( $field_width, 'third' ); ?>><?php esc_html_e( 'Third Width', 'b2b-sales-kit' ); ?></option>
                    </select>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Render field validation metabox.
     *
     * @param WP_Post $post Post object.
     */
    public function render_field_validation_metabox( $post ) {
        $min_value = get_post_meta( $post->ID, '_b2bsk_field_min_value', true );
        $max_value = get_post_meta( $post->ID, '_b2bsk_field_max_value', true );
        $min_length = get_post_meta( $post->ID, '_b2bsk_field_min_length', true );
        $max_length = get_post_meta( $post->ID, '_b2bsk_field_max_length', true );
        $regex_pattern = get_post_meta( $post->ID, '_b2bsk_field_regex_pattern', true );
        $validation_message = get_post_meta( $post->ID, '_b2bsk_field_validation_message', true );
        ?>

        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="b2bsk_field_min_value"><?php esc_html_e( 'Minimum Value', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <input type="number" id="b2bsk_field_min_value" name="b2bsk_field_min_value" value="<?php echo esc_attr( $min_value ); ?>" class="regular-text" />
                    <p class="description"><?php esc_html_e( 'For number fields only.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_max_value"><?php esc_html_e( 'Maximum Value', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <input type="number" id="b2bsk_field_max_value" name="b2bsk_field_max_value" value="<?php echo esc_attr( $max_value ); ?>" class="regular-text" />
                    <p class="description"><?php esc_html_e( 'For number fields only.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_min_length"><?php esc_html_e( 'Minimum Length', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <input type="number" id="b2bsk_field_min_length" name="b2bsk_field_min_length" value="<?php echo esc_attr( $min_length ); ?>" min="0" class="regular-text" />
                    <p class="description"><?php esc_html_e( 'Minimum number of characters.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_max_length"><?php esc_html_e( 'Maximum Length', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <input type="number" id="b2bsk_field_max_length" name="b2bsk_field_max_length" value="<?php echo esc_attr( $max_length ); ?>" min="1" class="regular-text" />
                    <p class="description"><?php esc_html_e( 'Maximum number of characters.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_regex_pattern"><?php esc_html_e( 'Custom Pattern', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <input type="text" id="b2bsk_field_regex_pattern" name="b2bsk_field_regex_pattern" value="<?php echo esc_attr( $regex_pattern ); ?>" class="regular-text" />
                    <p class="description"><?php esc_html_e( 'Regular expression pattern for advanced validation.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <label for="b2bsk_field_validation_message"><?php esc_html_e( 'Custom Error Message', 'b2b-sales-kit' ); ?></label>
                </th>
                <td>
                    <input type="text" id="b2bsk_field_validation_message" name="b2bsk_field_validation_message" value="<?php echo esc_attr( $validation_message ); ?>" class="regular-text" />
                    <p class="description"><?php esc_html_e( 'Custom message shown when validation fails.', 'b2b-sales-kit' ); ?></p>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Render data handling metabox.
     *
     * @param WP_Post $post Post object.
     */
    public function render_field_data_handling_metabox( $post ) {
        $save_to_order = get_post_meta( $post->ID, '_b2bsk_field_save_to_order', true );
        $save_to_user = get_post_meta( $post->ID, '_b2bsk_field_save_to_user', true );
        $display_in_emails = get_post_meta( $post->ID, '_b2bsk_field_display_in_emails', true );
        $display_in_admin = get_post_meta( $post->ID, '_b2bsk_field_display_in_admin', true );
        $meta_key = get_post_meta( $post->ID, '_b2bsk_field_meta_key', true );

        // Set defaults
        $save_to_order = $save_to_order ?: 'yes';
        $save_to_user = $save_to_user ?: 'no';
        $display_in_emails = $display_in_emails ?: 'yes';
        $display_in_admin = $display_in_admin ?: 'yes';
        ?>

        <p>
            <label>
                <input type="checkbox" name="b2bsk_field_save_to_order" value="yes" <?php checked( $save_to_order, 'yes' ); ?> />
                <?php esc_html_e( 'Save with Order', 'b2b-sales-kit' ); ?>
            </label>
        </p>

        <p>
            <label>
                <input type="checkbox" name="b2bsk_field_save_to_user" value="yes" <?php checked( $save_to_user, 'yes' ); ?> />
                <?php esc_html_e( 'Save to User Profile', 'b2b-sales-kit' ); ?>
            </label>
        </p>

        <p>
            <label>
                <input type="checkbox" name="b2bsk_field_display_in_emails" value="yes" <?php checked( $display_in_emails, 'yes' ); ?> />
                <?php esc_html_e( 'Show in Emails', 'b2b-sales-kit' ); ?>
            </label>
        </p>

        <p>
            <label>
                <input type="checkbox" name="b2bsk_field_display_in_admin" value="yes" <?php checked( $display_in_admin, 'yes' ); ?> />
                <?php esc_html_e( 'Show in Admin', 'b2b-sales-kit' ); ?>
            </label>
        </p>

        <p>
            <label><?php esc_html_e( 'Custom Meta Key', 'b2b-sales-kit' ); ?></label><br />
            <input type="text" name="b2bsk_field_meta_key" value="<?php echo esc_attr( $meta_key ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Leave blank for auto-generation', 'b2b-sales-kit' ); ?>" />
        </p>
        <?php
    }

    /**
     * Render field preview metabox.
     *
     * @param WP_Post $post Post object.
     */
    public function render_field_preview_metabox( $post ) {
        ?>
        <div class="b2bsk-preview-container">
            <div class="b2bsk-preview-content">
                <?php if ( $post->ID ) : ?>
                    <em><?php esc_html_e( 'Save the field to see preview', 'b2b-sales-kit' ); ?></em>
                <?php else : ?>
                    <em><?php esc_html_e( 'Configure field settings to see preview', 'b2b-sales-kit' ); ?></em>
                <?php endif; ?>
            </div>
        </div>

        <div class="b2bsk-preview-actions" style="margin-top: 10px;">
            <button type="button" class="button button-secondary b2bsk-refresh-preview" data-field-id="<?php echo esc_attr( $post->ID ); ?>">
                <?php esc_html_e( 'Refresh Preview', 'b2b-sales-kit' ); ?>
            </button>
        </div>
        <?php
    }

    /**
     * Save meta data when post is saved.
     *
     * @param int $post_id Post ID.
     */
    public function save_meta_data( $post_id ) {
        // Check if this is our post type
        if ( get_post_type( $post_id ) !== 'b2bsk_checkout_field' ) {
            return;
        }

        // Check nonce
        if ( ! isset( $_POST['b2bsk_checkout_field_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_checkout_field_nonce'], 'b2bsk_checkout_field_meta' ) ) {
            return;
        }

        // Check permissions
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        // Don't save on autosave
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        // Field configuration
        $field_enabled = isset( $_POST['b2bsk_field_enabled'] ) ? 'yes' : 'no';
        update_post_meta( $post_id, '_b2bsk_field_enabled', $field_enabled );

        $simple_fields = array(
            'label', 'placeholder', 'description', 'default_value', 'css_class',
            'position', 'width', 'visibility', 'meta_key',
            'regex_pattern', 'validation_message'
        );

        foreach ( $simple_fields as $field ) {
            if ( isset( $_POST[ 'b2bsk_field_' . $field ] ) ) {
                $value = sanitize_text_field( $_POST[ 'b2bsk_field_' . $field ] );
                update_post_meta( $post_id, '_b2bsk_field_' . $field, $value );
            }
        }

        // Sanitized separately
        if ( isset( $_POST['b2bsk_field_type'] ) ) {
            $supported_types = array_keys( $this->get_field_types() );
            $field_type = sanitize_text_field( $_POST['b2bsk_field_type'] );
            if ( in_array( $field_type, $supported_types, true ) ) {
                update_post_meta( $post_id, '_b2bsk_field_type', $field_type );
            }
        }

        if ( isset( $_POST['b2bsk_field_section'] ) ) {
            $supported_sections = array( 'billing', 'shipping', 'order', 'account', 'custom' );
            $section = sanitize_text_field( $_POST['b2bsk_field_section'] );
            if ( in_array( $section, $supported_sections, true ) ) {
                update_post_meta( $post_id, '_b2bsk_field_section', $section );
            }
        }

        $numeric_fields = array(
            'priority', 'min_value', 'max_value', 'min_length', 'max_length'
        );

        foreach ( $numeric_fields as $field ) {
            if ( isset( $_POST[ 'b2bsk_field_' . $field ] ) && '' !== $_POST[ 'b2bsk_field_' . $field ] ) {
                $value = intval( $_POST[ 'b2bsk_field_' . $field ] );
                update_post_meta( $post_id, '_b2bsk_field_' . $field, $value );
            } else {
                delete_post_meta( $post_id, '_b2bsk_field_' . $field );
            }
        }

        // Checkbox fields
        $checkbox_fields = array(
            'required', 'save_to_order', 'save_to_user', 'display_in_emails', 'display_in_admin'
        );

        foreach ( $checkbox_fields as $field ) {
            $value = isset( $_POST[ 'b2bsk_field_' . $field ] ) ? 'yes' : 'no';
            update_post_meta( $post_id, '_b2bsk_field_' . $field, $value );
        }

        // Array fields (JSON encoded)
        if ( isset( $_POST['b2bsk_field_choices'] ) && is_array( $_POST['b2bsk_field_choices'] ) ) {
            $choices = array_map( 'sanitize_text_field', $_POST['b2bsk_field_choices'] );
            $choices = array_filter( $choices ); // Remove empty values
            update_post_meta( $post_id, '_b2bsk_field_choices', wp_json_encode( array_values( $choices ) ) );
        }

        if ( isset( $_POST['b2bsk_field_visible_groups'] ) && is_array( $_POST['b2bsk_field_visible_groups'] ) ) {
            $visible_groups = array_map( 'intval', $_POST['b2bsk_field_visible_groups'] );
            update_post_meta( $post_id, '_b2bsk_field_visible_groups', wp_json_encode( $visible_groups ) );
        } else {
            delete_post_meta( $post_id, '_b2bsk_field_visible_groups' );
        }

        if ( isset( $_POST['b2bsk_field_visible_roles'] ) && is_array( $_POST['b2bsk_field_visible_roles'] ) ) {
            $visible_roles = array_map( 'sanitize_text_field', $_POST['b2bsk_field_visible_roles'] );
            update_post_meta( $post_id, '_b2bsk_field_visible_roles', wp_json_encode( $visible_roles ) );
        } else {
            delete_post_meta( $post_id, '_b2bsk_field_visible_roles' );
        }

        // Auto-generate meta key if not provided
        $meta_key = get_post_meta( $post_id, '_b2bsk_field_meta_key', true );
        if ( empty( $meta_key ) ) {
            $meta_key = 'b2bsk_field_' . $post_id;
            update_post_meta( $post_id, '_b2bsk_field_meta_key', $meta_key );
        }

        // Set default priority if not set
        $priority = get_post_meta( $post_id, '_b2bsk_field_priority', true );
        if ( empty( $priority ) ) {
            // Get next priority from query class
            require_once dirname( __DIR__ ) . '/includes/class-b2bsk-checkout-fields-query.php';
            $query = new \B2BSalesKit\Modules\CheckoutFields\B2BSK_Checkout_Fields_Query();
            $next_priority = $query->get_next_priority();
            update_post_meta( $post_id, '_b2bsk_field_priority', $next_priority );
        }

        // Clear cache after saving
        $checkout_fields_module = b2bsk()->get_core()->get_module( 'checkout_fields' );
        if ( $checkout_fields_module ) {
            $checkout_fields_module->get_cache()->invalidate_cache( 'all' );
        }

        do_action( 'b2bsk_checkout_field_meta_saved', $post_id );
    }

    /**
     * Get field types configuration.
     *
     * @return array Field types.
     */
    private function get_field_types() {
        $checkout_fields_module = b2bsk()->get_core()->get_module( 'checkout_fields' );
        return $checkout_fields_module ? $checkout_fields_module->get_supported_field_types() : array();
    }

    /**
     * Get B2B groups.
     *
     * @return array B2B groups.
     */
    private function get_b2b_groups() {
        $groups = get_posts( array(
            'post_type' => 'b2bsk_group',
            'posts_per_page' => -1,
            'post_status' => 'publish',
            'orderby' => 'title',
            'order' => 'ASC',
        ) );

        // Debug: Log groups found for troubleshooting
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'B2BSK Checkout Fields: Found ' . count( $groups ) . ' B2B groups' );
            foreach ( $groups as $group ) {
                error_log( 'B2BSK Checkout Fields: Group - ID: ' . $group->ID . ', Title: ' . $group->post_title );
            }
        }

        return $groups;
    }

    /**
     * Get WordPress roles.
     *
     * @return array WordPress roles.
     */
    private function get_wp_roles() {
        global $wp_roles;

        if ( ! isset( $wp_roles ) ) {
            $wp_roles = new \WP_Roles();
        }

        return $wp_roles->get_names();
    }
}
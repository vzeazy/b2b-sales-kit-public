<?php
/**
 * Checkout Fields Renderer
 *
 * Handles the HTML rendering of checkout fields with proper styling,
 * accessibility features, and integration with WooCommerce checkout.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/CheckoutFields/Frontend
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\CheckoutFields\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Checkout fields renderer class.
 */
class B2BSK_Checkout_Fields_Renderer {

    /**
     * Render a checkout field.
     *
     * @param array       $field_data Field configuration data.
     * @param WC_Checkout $checkout   WooCommerce checkout object.
     * @return string Field HTML.
     */
    public function render_field( $field_data, $checkout = null ) {
        $field_type = $field_data['type'] ?? 'text';
        $field_name = 'b2bsk_field_' . $field_data['ID'];

        // Get renderer method
        $render_method = 'render_' . str_replace( '-', '_', $field_type ) . '_field';
        
        if ( method_exists( $this, $render_method ) ) {
            return $this->$render_method( $field_data, $field_name, $checkout );
        }

        // Fallback to generic renderer
        return $this->render_generic_field( $field_data, $field_name, $checkout );
    }

    /**
     * Render field for preview purposes.
     *
     * @param array $field_data Field configuration data.
     * @return string Preview HTML.
     */
    public function render_field_preview( $field_data ) {
        $field_type = $field_data['type'] ?? 'text';
        $preview_method = 'preview_' . str_replace( '-', '_', $field_type ) . '_field';
        
        if ( method_exists( $this, $preview_method ) ) {
            return $this->$preview_method( $field_data );
        }

        // Use regular renderer for preview
        return $this->render_field( $field_data );
    }

    /**
     * Render text field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_text_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'        => 'text',
            'class'       => array( 'form-row-wide' ),
            'label'       => $field_data['label'],
            'placeholder' => $field_data['placeholder'] ?? '',
            'required'    => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'     => $field_data['value'] ?? $field_data['default_value'] ?? '',
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render textarea field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_textarea_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'        => 'textarea',
            'class'       => array( 'form-row-wide' ),
            'label'       => $field_data['label'],
            'placeholder' => $field_data['placeholder'] ?? '',
            'required'    => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'     => $field_data['value'] ?? $field_data['default_value'] ?? '',
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render number field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_number_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'        => 'number',
            'class'       => array( 'form-row-wide' ),
            'label'       => $field_data['label'],
            'placeholder' => $field_data['placeholder'] ?? '',
            'required'    => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'     => $field_data['value'] ?? $field_data['default_value'] ?? '',
            'input_class' => array( 'input-text' ),
        );

        // Add min/max attributes
        $custom_attributes = array();
        
        $min_value = get_post_meta( $field_data['ID'], '_b2bsk_field_min_value', true );
        if ( $min_value !== '' ) {
            $custom_attributes['min'] = $min_value;
        }

        $max_value = get_post_meta( $field_data['ID'], '_b2bsk_field_max_value', true );
        if ( $max_value !== '' ) {
            $custom_attributes['max'] = $max_value;
        }

        if ( ! empty( $custom_attributes ) ) {
            $field_args['custom_attributes'] = $custom_attributes;
        }

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render email field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_email_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'        => 'email',
            'class'       => array( 'form-row-wide' ),
            'label'       => $field_data['label'],
            'placeholder' => $field_data['placeholder'] ?? '',
            'required'    => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'     => $field_data['value'] ?? $field_data['default_value'] ?? '',
            'validate'    => array( 'email' ),
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render telephone field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_tel_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'        => 'tel',
            'class'       => array( 'form-row-wide' ),
            'label'       => $field_data['label'],
            'placeholder' => $field_data['placeholder'] ?? '',
            'required'    => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'     => $field_data['value'] ?? $field_data['default_value'] ?? '',
            'validate'    => array( 'phone' ),
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render URL field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_url_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'        => 'url',
            'class'       => array( 'form-row-wide' ),
            'label'       => $field_data['label'],
            'placeholder' => $field_data['placeholder'] ?? '',
            'required'    => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'     => $field_data['value'] ?? $field_data['default_value'] ?? '',
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render date field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_date_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'        => 'date',
            'class'       => array( 'form-row-wide' ),
            'label'       => $field_data['label'],
            'required'    => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'     => $field_data['value'] ?? $field_data['default_value'] ?? '',
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render time field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_time_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'        => 'time',
            'class'       => array( 'form-row-wide' ),
            'label'       => $field_data['label'],
            'required'    => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'     => $field_data['value'] ?? $field_data['default_value'] ?? '',
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render datetime-local field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_datetime_local_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'        => 'datetime-local',
            'class'       => array( 'form-row-wide' ),
            'label'       => $field_data['label'],
            'required'    => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'     => $field_data['value'] ?? $field_data['default_value'] ?? '',
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render select field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_select_field( $field_data, $field_name, $checkout = null ) {
        $choices = $field_data['choices'] ?? array();
        $options = array();

        // Add placeholder option
        if ( ! empty( $field_data['placeholder'] ) ) {
            $options[''] = $field_data['placeholder'];
        }

        // Add choices
        if ( is_array( $choices ) ) {
            foreach ( $choices as $choice ) {
                $options[ $choice ] = $choice;
            }
        }

        $field_args = array(
            'type'     => 'select',
            'class'    => array( 'form-row-wide' ),
            'label'    => $field_data['label'],
            'required' => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'  => $field_data['value'] ?? $field_data['default_value'] ?? '',
            'options'  => $options,
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render radio field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_radio_field( $field_data, $field_name, $checkout = null ) {
        $choices = $field_data['choices'] ?? array();
        $default_value = $field_data['value'] ?? $field_data['default_value'] ?? '';
        $required = 'yes' === ( $field_data['required'] ?? 'no' );

        ob_start();
        ?>
        <div class="form-row form-row-wide b2bsk-radio-field" data-field-id="<?php echo esc_attr( $field_data['ID'] ); ?>">
            <fieldset>
                <legend><?php echo esc_html( $field_data['label'] ); ?><?php if ( $required ) : ?> <abbr class="required" title="required">*</abbr><?php endif; ?></legend>
                <?php if ( is_array( $choices ) ) : ?>
                    <?php foreach ( $choices as $index => $choice ) : ?>
                        <label class="radio">
                            <input type="radio" 
                                   name="<?php echo esc_attr( $field_name ); ?>" 
                                   value="<?php echo esc_attr( $choice ); ?>" 
                                   <?php checked( $default_value, $choice ); ?>
                                   <?php echo $required ? 'required' : ''; ?> />
                            <?php echo esc_html( $choice ); ?>
                        </label>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php if ( ! empty( $field_data['description'] ) ) : ?>
                    <span class="description"><?php echo esc_html( $field_data['description'] ); ?></span>
                <?php endif; ?>
            </fieldset>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render checkboxes field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_checkboxes_field( $field_data, $field_name, $checkout = null ) {
        $choices = $field_data['choices'] ?? array();
        $selected_values = $field_data['value'] ?? $field_data['default_value'] ?? array();
        
        if ( ! is_array( $selected_values ) && ! empty( $selected_values ) ) {
            $selected_values = explode( ',', (string) $selected_values );
        }

        $required = 'yes' === ( $field_data['required'] ?? 'no' );

        ob_start();
        ?>
        <div class="form-row form-row-wide b2bsk-checkboxes-field" data-field-id="<?php echo esc_attr( $field_data['ID'] ); ?>">
            <fieldset>
                <legend><?php echo esc_html( $field_data['label'] ); ?><?php if ( $required ) : ?> <abbr class="required" title="required">*</abbr><?php endif; ?></legend>
                <?php if ( is_array( $choices ) ) : ?>
                    <?php foreach ( $choices as $index => $choice ) : ?>
                        <label class="checkbox">
                            <input type="checkbox" 
                                   name="<?php echo esc_attr( $field_name ); ?>[]" 
                                   value="<?php echo esc_attr( $choice ); ?>" 
                                   <?php checked( in_array( $choice, (array) $selected_values, true ) ); ?>
                                   <?php echo $required && $index === 0 ? 'data-required="true"' : ''; ?> />
                            <?php echo esc_html( $choice ); ?>
                        </label>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php if ( ! empty( $field_data['description'] ) ) : ?>
                    <span class="description"><?php echo esc_html( $field_data['description'] ); ?></span>
                <?php endif; ?>
            </fieldset>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render file field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_file_field( $field_data, $field_name, $checkout = null ) {
        $required = 'yes' === ( $field_data['required'] ?? 'no' );
        $current_file = $field_data['value'] ?? '';
        $multiple = get_post_meta( $field_data['ID'], '_b2bsk_field_multiple_files', true ) === 'yes';

        // Get file type restrictions
        $allowed_types = get_post_meta( $field_data['ID'], '_b2bsk_field_allowed_file_types', true );
        if ( is_string( $allowed_types ) ) {
            $decoded = json_decode( $allowed_types, true );
            if ( json_last_error() === JSON_ERROR_NONE ) {
                $allowed_types = $decoded;
            }
        }

        $accept_attr = '';
        if ( is_array( $allowed_types ) && ! empty( $allowed_types ) ) {
            $accept_attr = 'accept="' . esc_attr( implode( ',', $allowed_types ) ) . '"';
        }

        ob_start();
        ?>
        <div class="form-row form-row-wide b2bsk-file-field" data-field-id="<?php echo esc_attr( $field_data['ID'] ); ?>">
            <label for="<?php echo esc_attr( $field_name ); ?>">
                <?php echo esc_html( $field_data['label'] ); ?>
                <?php if ( $required ) : ?> <abbr class="required" title="required">*</abbr><?php endif; ?>
            </label>
            
            <?php if ( ! empty( $current_file ) ) : ?>
                <div class="current-file">
                    <span class="file-info">
                        <span class="dashicons dashicons-paperclip"></span>
                        <span class="filename"><?php echo esc_html( basename( $current_file ) ); ?></span>
                        <button type="button" class="remove-file button-link" data-field="<?php echo esc_attr( $field_name ); ?>">
                            <?php esc_html_e( 'Remove', 'b2b-sales-kit' ); ?>
                        </button>
                    </span>
                    <input type="hidden" name="<?php echo esc_attr( $field_name ); ?>_existing" value="<?php echo esc_attr( $current_file ); ?>" />
                </div>
            <?php endif; ?>
            
            <div class="file-upload-container">
                <input type="file" 
                       id="<?php echo esc_attr( $field_name ); ?>" 
                       name="<?php echo esc_attr( $field_name ); ?><?php echo $multiple ? '[]' : ''; ?>" 
                       class="input-text"
                       <?php echo $accept_attr; ?>
                       <?php echo $multiple ? 'multiple' : ''; ?>
                       <?php echo $required ? 'required' : ''; ?> />
                
                <div class="upload-progress" style="display: none;">
                    <div class="progress-bar">
                        <div class="progress-fill"></div>
                    </div>
                    <span class="progress-text">0%</span>
                </div>
            </div>
            
            <?php if ( ! empty( $field_data['description'] ) ) : ?>
                <span class="description"><?php echo esc_html( $field_data['description'] ); ?></span>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render heading field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_heading_field( $field_data, $field_name, $checkout = null ) {
        $heading_level = get_post_meta( $field_data['ID'], '_b2bsk_field_heading_level', true ) ?: 'h3';
        
        ob_start();
        ?>
        <div class="form-row form-row-wide b2bsk-heading-field">
            <<?php echo esc_attr( $heading_level ); ?> class="checkout-heading">
                <?php echo esc_html( $field_data['label'] ); ?>
            </<?php echo esc_attr( $heading_level ); ?>>
            <?php if ( ! empty( $field_data['description'] ) ) : ?>
                <div class="heading-description">
                    <?php echo wp_kses_post( wpautop( $field_data['description'] ) ); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render paragraph field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_paragraph_field( $field_data, $field_name, $checkout = null ) {
        ob_start();
        ?>
        <div class="form-row form-row-wide b2bsk-paragraph-field">
            <?php if ( ! empty( $field_data['label'] ) ) : ?>
                <h4 class="paragraph-title"><?php echo esc_html( $field_data['label'] ); ?></h4>
            <?php endif; ?>
            <?php if ( ! empty( $field_data['description'] ) ) : ?>
                <div class="paragraph-content">
                    <?php echo wp_kses_post( wpautop( $field_data['description'] ) ); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render hidden field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_hidden_field( $field_data, $field_name, $checkout = null ) {
        $value = $field_data['value'] ?? $field_data['default_value'] ?? '';
        
        return sprintf(
            '<input type="hidden" name="%s" value="%s" />',
            esc_attr( $field_name ),
            esc_attr( $value )
        );
    }

    /**
     * Render country field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_country_field( $field_data, $field_name, $checkout = null ) {
        $countries = WC()->countries->get_countries();
        
        $field_args = array(
            'type'     => 'country',
            'class'    => array( 'form-row-wide', 'update_totals_on_change' ),
            'label'    => $field_data['label'],
            'required' => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'  => $field_data['value'] ?? $field_data['default_value'] ?? '',
            'options'  => array( '' => __( 'Select a country&hellip;', 'woocommerce' ) ) + $countries,
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render state field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_state_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'     => 'state',
            'class'    => array( 'form-row-wide', 'update_totals_on_change' ),
            'label'    => $field_data['label'],
            'required' => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'  => $field_data['value'] ?? $field_data['default_value'] ?? '',
            'validate' => array( 'state' ),
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render password field.
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_password_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'        => 'password',
            'class'       => array( 'form-row-wide' ),
            'label'       => $field_data['label'],
            'placeholder' => $field_data['placeholder'] ?? '',
            'required'    => 'yes' === ( $field_data['required'] ?? 'no' ),
            'input_class' => array( 'input-text' ),
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render generic field (fallback).
     *
     * @param array       $field_data Field data.
     * @param string      $field_name Field name.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    public function render_generic_field( $field_data, $field_name, $checkout = null ) {
        $field_args = array(
            'type'        => $field_data['type'] ?? 'text',
            'class'       => array( 'form-row-wide' ),
            'label'       => $field_data['label'],
            'placeholder' => $field_data['placeholder'] ?? '',
            'required'    => 'yes' === ( $field_data['required'] ?? 'no' ),
            'default'     => $field_data['value'] ?? $field_data['default_value'] ?? '',
        );

        return $this->render_woocommerce_field( $field_name, $field_args, $field_data, $checkout );
    }

    /**
     * Render field using WooCommerce field function.
     *
     * @param string      $field_name Field name.
     * @param array       $field_args Field arguments.
     * @param array       $field_data Original field data.
     * @param WC_Checkout $checkout   Checkout object.
     * @return string Field HTML.
     */
    private function render_woocommerce_field( $field_name, $field_args, $field_data, $checkout = null ) {
        // Add field width class
        $width = $field_data['width'] ?? 'full';
        $width_classes = array(
            'full'  => 'form-row-wide',
            'half'  => 'form-row-first',
            'third' => 'form-row-first form-row-third',
        );

        if ( isset( $width_classes[ $width ] ) ) {
            $field_args['class'] = array_merge( 
                (array) ( $field_args['class'] ?? array() ), 
                explode( ' ', $width_classes[ $width ] )
            );
        }

        // Add custom CSS classes
        if ( ! empty( $field_data['css_class'] ) ) {
            $custom_classes = explode( ' ', trim( $field_data['css_class'] ) );
            $field_args['class'] = array_merge( 
                (array) ( $field_args['class'] ?? array() ), 
                $custom_classes 
            );
        }

        // Add description
        if ( ! empty( $field_data['description'] ) ) {
            $field_args['description'] = $field_data['description'];
        }

        // Add field ID for targeting
        $field_args['custom_attributes'] = array_merge(
            (array) ( $field_args['custom_attributes'] ?? array() ),
            array( 'data-b2bsk-field-id' => $field_data['ID'] )
        );

        // Get current value (for checkout context)
        if ( $checkout ) {
            $current_value = $checkout->get_value( $field_name );
            if ( $current_value ) {
                $field_args['default'] = $current_value;
            }
        }

        // Allow filtering of field arguments
        $field_args = apply_filters( 'b2bsk_checkout_field_args', $field_args, $field_name, $field_data );

        // Generate field HTML
        ob_start();
        woocommerce_form_field( $field_name, $field_args, $field_args['default'] ?? '' );
        $field_html = ob_get_clean();

        // Wrap in container with field metadata
        $container_classes = array(
            'b2bsk-checkout-field',
            'b2bsk-field-type-' . ( $field_data['type'] ?? 'text' ),
            'b2bsk-field-' . $field_data['ID']
        );

        $container_html = sprintf(
            '<div class="%s" data-field-id="%d" data-field-type="%s">%s</div>',
            esc_attr( implode( ' ', $container_classes ) ),
            $field_data['ID'],
            esc_attr( $field_data['type'] ?? 'text' ),
            $field_html
        );

        return $container_html;
    }

    /**
     * Add field assets (CSS/JS) if needed.
     */
    public function enqueue_field_assets() {
        // Enqueue any field-specific assets
        wp_enqueue_script( 'jquery' );
        
        // Add inline styles for field layouts
        $inline_css = '
            .b2bsk-checkout-field { margin-bottom: 20px; }
            .b2bsk-radio-field fieldset, .b2bsk-checkboxes-field fieldset { 
                border: 1px solid #ddd; 
                padding: 10px; 
                border-radius: 4px; 
                margin-bottom: 20px;
            }
            .b2bsk-radio-field legend, .b2bsk-checkboxes-field legend { 
                font-weight: bold; 
                padding: 0 10px; 
            }
            .b2bsk-file-field .current-file { 
                margin-bottom: 10px; 
                padding: 8px; 
                background: #f9f9f9; 
                border-radius: 4px; 
            }
            .b2bsk-file-field .upload-progress { 
                margin-top: 10px; 
            }
            .b2bsk-file-field .progress-bar { 
                width: 100%; 
                height: 20px; 
                background: #f0f0f0; 
                border-radius: 10px; 
                overflow: hidden; 
            }
            .b2bsk-file-field .progress-fill { 
                height: 100%; 
                background: #0073aa; 
                width: 0%; 
                transition: width 0.3s ease; 
            }
            .b2bsk-heading-field .checkout-heading { 
                margin: 20px 0 10px 0; 
                border-bottom: 2px solid #0073aa; 
                padding-bottom: 5px; 
            }
            .b2bsk-paragraph-field { 
                margin: 15px 0; 
            }
        ';

        wp_add_inline_style( 'woocommerce-layout', $inline_css );
    }
}
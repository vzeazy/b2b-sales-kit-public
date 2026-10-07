<?php
/**
 * Radio Field Template
 * 
 * Template for radio button fields
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

$field_classes = [
    'b2bsk-field-group',
    'b2bsk-field-group-' . $field_type,
    'b2bsk-context-' . $context,
];

if ($css_class) {
    $field_classes[] = $css_class;
}

if ($required) {
    $field_classes[] = 'required';
}

// Parse options
$parsed_options = [];
if (!empty($options)) {
    foreach ($options as $option_value => $option_label) {
        if (is_array($option_label)) {
            $parsed_options[] = $option_label;
        } else {
            $parsed_options[] = [
                'value' => $option_value,
                'label' => $option_label
            ];
        }
    }
}
?>

<div class="b2bsk-field-wrapper b2bsk-field-wrapper-<?php echo esc_attr($field_type); ?>">
    <?php if ($field_label): ?>
        <fieldset class="<?php echo implode(' ', array_map('esc_attr', $field_classes)); ?>">
            <legend class="b2bsk-field-label">
                <?php echo esc_html($field_label); ?>
                <?php if ($required): ?>
                    <span class="required">*</span>
                <?php endif; ?>
            </legend>
            
            <div class="b2bsk-radio-options">
                <?php foreach ($parsed_options as $index => $option): 
                    $option_id = $field_id . '_' . $index;
                    $is_checked = ($field_value == $option['value']);
                ?>
                    <div class="b2bsk-radio-option">
                        <input type="radio" 
                               id="<?php echo esc_attr($option_id); ?>" 
                               name="<?php echo esc_attr($field_name); ?>" 
                               value="<?php echo esc_attr($option['value']); ?>"
                               <?php checked($is_checked); ?>
                               <?php echo $required ? 'required' : ''; ?> />
                        <label for="<?php echo esc_attr($option_id); ?>" class="b2bsk-radio-label">
                            <?php echo esc_html($option['label']); ?>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
        </fieldset>
    <?php endif; ?>
</div>
<?php
/**
 * Text Field Template
 * 
 * Template for text input fields
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

$field_classes = [
    'b2bsk-field',
    'b2bsk-field-' . $field_type,
    'b2bsk-context-' . $context,
];

if ($css_class) {
    $field_classes[] = $css_class;
}

if ($required) {
    $field_classes[] = 'required';
}

$field_attributes = array_merge([
    'type' => 'text',
    'id' => $field_id,
    'name' => $field_name,
    'value' => esc_attr($field_value),
    'class' => implode(' ', $field_classes),
], $attributes);

if ($placeholder) {
    $field_attributes['placeholder'] = $placeholder;
}

if ($required) {
    $field_attributes['required'] = 'required';
}
?>

<div class="b2bsk-field-wrapper b2bsk-field-wrapper-<?php echo esc_attr($field_type); ?>">
    <?php if ($field_label): ?>
        <label for="<?php echo esc_attr($field_id); ?>" class="b2bsk-field-label">
            <?php echo esc_html($field_label); ?>
            <?php if ($required): ?>
                <span class="required">*</span>
            <?php endif; ?>
        </label>
    <?php endif; ?>
    
    <input<?php
        foreach ($field_attributes as $attr => $value) {
            if (is_bool($value)) {
                if ($value) {
                    echo ' ' . esc_attr($attr);
                }
            } else {
                echo ' ' . esc_attr($attr) . '="' . esc_attr($value) . '"';
            }
        }
    ?> />
</div>
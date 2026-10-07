<?php
/**
 * Select Field Template
 * 
 * Template for select dropdown fields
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
    'id' => $field_id,
    'name' => $field_name,
    'class' => implode(' ', $field_classes),
], $attributes);

if ($required) {
    $field_attributes['required'] = 'required';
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
        <label for="<?php echo esc_attr($field_id); ?>" class="b2bsk-field-label">
            <?php echo esc_html($field_label); ?>
            <?php if ($required): ?>
                <span class="required">*</span>
            <?php endif; ?>
        </label>
    <?php endif; ?>
    
    <select<?php
        foreach ($field_attributes as $attr => $value) {
            if (is_bool($value)) {
                if ($value) {
                    echo ' ' . esc_attr($attr);
                }
            } else {
                echo ' ' . esc_attr($attr) . '="' . esc_attr($value) . '"';
            }
        }
    ?>>
        <?php if ($placeholder && !$required): ?>
            <option value=""><?php echo esc_html($placeholder); ?></option>
        <?php endif; ?>
        
        <?php foreach ($parsed_options as $option): ?>
            <option value="<?php echo esc_attr($option['value']); ?>" <?php selected($field_value, $option['value']); ?>>
                <?php echo esc_html($option['label']); ?>
            </option>
        <?php endforeach; ?>
    </select>
</div>
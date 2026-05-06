<?php
/**
 * Default Field Template
 * 
 * Fallback template for all field types
 *
 * Available variables:
 * @var string $field_id     Field ID
 * @var string $field_name   Field name attribute
 * @var mixed  $field_value  Current field value
 * @var string $field_label  Field label
 * @var string $field_type   Field type
 * @var string $placeholder  Placeholder text
 * @var bool   $required     Whether field is required
 * @var string $css_class    Additional CSS classes
 * @var array  $options      Field options (for select, radio, etc.)
 * @var array  $attributes   Additional HTML attributes
 * @var string $context      Field context (registration, checkout, quote)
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

if ($placeholder) {
    $field_attributes['placeholder'] = $placeholder;
}

if ($required) {
    $field_attributes['required'] = 'required';
}

// Determine input type
$input_type = in_array($field_type, ['text', 'email', 'tel', 'url', 'number', 'date', 'time', 'password']) 
             ? $field_type : 'text';

$field_attributes['type'] = $input_type;
$field_attributes['value'] = esc_attr($field_value);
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
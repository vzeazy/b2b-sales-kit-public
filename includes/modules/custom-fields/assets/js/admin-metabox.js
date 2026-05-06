/**
 * Admin Metabox JavaScript
 * 
 * Handles dynamic behavior in custom field metaboxes
 */

(function($) {
    'use strict';

    window.B2BSKMetaboxes = {
        
        init: function() {
            this.bindEvents();
            this.initFieldTypeHandling();
            this.initFieldPreview();
            this.initValidationRules();
        },

        bindEvents: function() {
            // Field type changes
            $(document).on('change', '#field_type', this.handleFieldTypeChange);
            
            // Context changes  
            $(document).on('change', '#field_context', this.handleContextChange);
            
            // Field options validation
            $(document).on('blur', '#field_options', this.validateOptions);
            
            // All input changes for preview
            $(document).on('change keyup', '.b2bsk-field-input', this.debouncePreviewUpdate);
            
            // Toggle sections
            $(document).on('click', '.b2bsk-section-toggle', this.toggleSection);
        },

        initFieldTypeHandling: function() {
            // Initialize field type state on page load
            if ($('#field_type').length) {
                this.handleFieldTypeChange.call($('#field_type')[0]);
            }
        },

        initFieldPreview: function() {
            // Initialize preview
            this.updatePreview();
        },

        initValidationRules: function() {
            this.updateValidationOptions($('#field_type').val());
        },

        handleFieldTypeChange: function() {
            var fieldType = $(this).val();
            B2BSKMetaboxes.toggleFieldTypeOptions(fieldType);
            B2BSKMetaboxes.updateValidationOptions(fieldType);
            B2BSKMetaboxes.updatePlaceholderExample(fieldType);
            B2BSKMetaboxes.updatePreview();
        },

        handleContextChange: function() {
            var context = $(this).val();
            B2BSKMetaboxes.updateContextSpecificOptions(context);
            B2BSKMetaboxes.updatePreview();
        },

        toggleFieldTypeOptions: function(fieldType) {
            // Show/hide options row based on field type
            var choiceTypes = ['select', 'multiselect', 'radio', 'checkboxes'];
            var $optionsRow = $('.b2bsk-options-row');
            
            if (choiceTypes.includes(fieldType)) {
                $optionsRow.show();
                $('#field_options').prop('required', true);
            } else {
                $optionsRow.hide();
                $('#field_options').prop('required', false);
            }

            // Show/hide file-specific options
            var fileTypes = ['file'];
            var $fileOptionsRow = $('.b2bsk-file-options-row');
            
            if (fileTypes.includes(fieldType)) {
                $fileOptionsRow.show();
            } else {
                $fileOptionsRow.hide();
            }

            // Update field attributes
            this.updateFieldAttributes(fieldType);
        },

        updateFieldAttributes: function(fieldType) {
            var $placeholder = $('#field_placeholder');
            var $defaultValue = $('#field_default');

            // Clear previous attributes
            $placeholder.removeAttr('pattern data-type');
            $defaultValue.removeAttr('pattern data-type');

            // Set type-specific attributes
            switch (fieldType) {
                case 'email':
                    $placeholder.attr('data-type', 'email');
                    $defaultValue.attr('data-type', 'email');
                    break;
                case 'url':
                    $placeholder.attr('data-type', 'url');
                    $defaultValue.attr('data-type', 'url');
                    break;
                case 'number':
                    $placeholder.attr('data-type', 'number');
                    $defaultValue.attr('data-type', 'number');
                    break;
                case 'tel':
                    $placeholder.attr('data-type', 'tel');
                    $defaultValue.attr('data-type', 'tel');
                    break;
            }
        },

        updateValidationOptions: function(fieldType) {
            var $validationOptions = $('.validation-option');
            
            // Hide all validation options first
            $validationOptions.hide();
            
            // Show relevant validation options based on field type
            $validationOptions.each(function() {
                var $option = $(this);
                var types = $option.data('types');
                
                if (!types) {
                    $option.show(); // Show options without type restrictions
                    return;
                }
                
                var typeArray = types.split(',');
                if (typeArray.includes(fieldType) || typeArray.includes('all')) {
                    $option.show();
                }
            });
        },

        updatePlaceholderExample: function(fieldType) {
            var $placeholder = $('#field_placeholder');
            var examples = {
                'text': 'Enter your company name',
                'email': 'your.email@company.com', 
                'tel': '+1 (555) 123-4567',
                'number': '0',
                'url': 'https://www.example.com',
                'date': 'YYYY-MM-DD',
                'time': 'HH:MM',
                'password': 'Enter password'
            };

            if (examples[fieldType] && !$placeholder.val()) {
                $placeholder.attr('placeholder', examples[fieldType]);
            }
        },

        updateContextSpecificOptions: function(context) {
            // Show/hide context-specific metabox sections
            $('.context-specific-section').hide();
            $('.context-specific-section[data-context="' + context + '"]').show();
            $('.context-specific-section[data-context="all"]').show();
        },

        validateOptions: function() {
            var options = $(this).val();
            var $error = $('.options-error');
            
            // Remove previous error
            $error.remove();
            
            if (!options.trim()) {
                return;
            }

            var lines = options.split('\n');
            var hasErrors = false;

            lines.forEach(function(line, index) {
                line = line.trim();
                if (line && line.indexOf('|') > -1) {
                    var parts = line.split('|');
                    if (parts.length !== 2 || !parts[0].trim() || !parts[1].trim()) {
                        hasErrors = true;
                    }
                }
            });

            if (hasErrors) {
                $(this).after(
                    '<div class="options-error notice notice-error inline" style="margin: 5px 0; padding: 5px 10px;">' +
                    '<p><strong>Invalid format:</strong> Use "value|Label" or just "Label" for each option.</p>' +
                    '</div>'
                );
            }
        },

        updatePreview: function() {
            var $previewContainer = $('#b2bsk-preview-container');
            if (!$previewContainer.length) {
                return;
            }

            var fieldData = this.getFieldData();
            var previewHtml = this.generatePreviewHtml(fieldData);

            $previewContainer.html('<div class="b2bsk-field-preview-wrapper">' + previewHtml + '</div>');
        },

        getFieldData: function() {
            return {
                type: $('#field_type').val() || 'text',
                label: $('#field_label').val() || 'Field Label',
                placeholder: $('#field_placeholder').val(),
                required: $('#field_required').is(':checked'),
                enabled: $('#field_enabled').is(':checked'),
                options: $('#field_options').val(),
                default_value: $('#field_default').val(),
                css_class: $('#field_css_class').val(),
                width: $('#field_width').val() || 'full',
                context: $('#field_context').val() || 'registration'
            };
        },

        generatePreviewHtml: function(fieldData) {
            var wrapperClass = 'b2bsk-field-wrapper b2bsk-field-wrapper-' + fieldData.type + 
                              ' b2bsk-width-' + fieldData.width +
                              (fieldData.enabled ? '' : ' b2bsk-disabled');

            if (fieldData.css_class) {
                wrapperClass += ' ' + fieldData.css_class;
            }

            var labelHtml = '';
            if (fieldData.label) {
                labelHtml = '<label class="b2bsk-field-label">' + 
                           B2BSKMetaboxes.escapeHtml(fieldData.label);
                           
                if (fieldData.required) {
                    labelHtml += ' <span class="required" style="color: red;">*</span>';
                }
                labelHtml += '</label>';
            }

            var fieldHtml = this.generateFieldHtml(fieldData);
            
            var statusBadge = fieldData.enabled ? 
                '<span class="b2bsk-status-badge b2bsk-status-enabled">Enabled</span>' :
                '<span class="b2bsk-status-badge b2bsk-status-disabled">Disabled</span>';

            return '<div class="' + wrapperClass + '">' +
                   '<div class="b2bsk-preview-header">' +
                   '<span class="b2bsk-context-badge b2bsk-context-' + fieldData.context + '">' + 
                   fieldData.context + '</span>' + statusBadge + '</div>' +
                   labelHtml + fieldHtml + '</div>';
        },

        generateFieldHtml: function(fieldData) {
            var commonAttrs = 'class="b2bsk-field b2bsk-field-' + fieldData.type + '"';
            
            if (fieldData.placeholder) {
                commonAttrs += ' placeholder="' + B2BSKMetaboxes.escapeHtml(fieldData.placeholder) + '"';
            }
            
            if (!fieldData.enabled) {
                commonAttrs += ' disabled';
            }

            var value = fieldData.default_value ? B2BSKMetaboxes.escapeHtml(fieldData.default_value) : '';

            switch (fieldData.type) {
                case 'textarea':
                    return '<textarea ' + commonAttrs + '>' + value + '</textarea>';

                case 'select':
                case 'multiselect':
                    var multiple = fieldData.type === 'multiselect' ? ' multiple' : '';
                    var html = '<select ' + commonAttrs + multiple + '>';
                    
                    if (fieldData.placeholder && fieldData.type === 'select') {
                        html += '<option value="">' + B2BSKMetaboxes.escapeHtml(fieldData.placeholder) + '</option>';
                    }
                    
                    var options = this.parseOptions(fieldData.options);
                    options.forEach(function(option) {
                        var selected = option.value === fieldData.default_value ? ' selected' : '';
                        html += '<option value="' + B2BSKMetaboxes.escapeHtml(option.value) + '"' + selected + '>' + 
                               B2BSKMetaboxes.escapeHtml(option.label) + '</option>';
                    });
                    
                    html += '</select>';
                    return html;

                case 'radio':
                    var html = '<div class="b2bsk-radio-group">';
                    var options = this.parseOptions(fieldData.options);
                    
                    options.forEach(function(option, index) {
                        var checked = option.value === fieldData.default_value ? ' checked' : '';
                        var id = 'preview_radio_' + index;
                        html += '<label for="' + id + '" class="b2bsk-radio-label">' +
                               '<input type="radio" id="' + id + '" name="preview_radio" value="' + 
                               B2BSKMetaboxes.escapeHtml(option.value) + '"' + checked + ' disabled> ' +
                               B2BSKMetaboxes.escapeHtml(option.label) + '</label><br>';
                    });
                    
                    html += '</div>';
                    return html;

                case 'checkboxes':
                    var html = '<div class="b2bsk-checkbox-group">';
                    var options = this.parseOptions(fieldData.options);
                    var defaultValues = fieldData.default_value ? fieldData.default_value.split(',') : [];
                    
                    options.forEach(function(option, index) {
                        var checked = defaultValues.includes(option.value) ? ' checked' : '';
                        var id = 'preview_checkbox_' + index;
                        html += '<label for="' + id + '" class="b2bsk-checkbox-label">' +
                               '<input type="checkbox" id="' + id + '" value="' + 
                               B2BSKMetaboxes.escapeHtml(option.value) + '"' + checked + ' disabled> ' +
                               B2BSKMetaboxes.escapeHtml(option.label) + '</label><br>';
                    });
                    
                    html += '</div>';
                    return html;

                case 'checkbox':
                    var checked = fieldData.default_value ? ' checked' : '';
                    return '<label class="b2bsk-single-checkbox"><input type="checkbox"' + checked + ' disabled> ' + 
                           (fieldData.label || 'Checkbox Option') + '</label>';

                case 'file':
                    return '<input type="file" ' + commonAttrs + '>';

                case 'hidden':
                    return '<input type="hidden" value="' + value + '"> <em>(Hidden field with value: "' + 
                           (value || 'empty') + '")</em>';

                default:
                    // text, email, tel, url, number, date, time, password
                    var inputType = ['text', 'email', 'tel', 'url', 'number', 'date', 'time', 'password'].includes(fieldData.type) 
                                   ? fieldData.type : 'text';
                    
                    return '<input type="' + inputType + '" ' + commonAttrs + ' value="' + value + '">';
            }
        },

        parseOptions: function(optionsString) {
            if (!optionsString) {
                return [{value: 'option1', label: 'Option 1'}, {value: 'option2', label: 'Option 2'}];
            }

            var options = [];
            var lines = optionsString.split('\n');

            lines.forEach(function(line) {
                line = line.trim();
                if (line) {
                    if (line.indexOf('|') > -1) {
                        var parts = line.split('|');
                        options.push({
                            value: parts[0].trim(),
                            label: parts[1].trim()
                        });
                    } else {
                        options.push({
                            value: line,
                            label: line
                        });
                    }
                }
            });

            return options.length > 0 ? options : [{value: 'option1', label: 'Option 1'}];
        },

        toggleSection: function(e) {
            e.preventDefault();
            var $toggle = $(this);
            var $section = $toggle.next('.b2bsk-section-content');
            
            $section.slideToggle();
            $toggle.toggleClass('b2bsk-section-collapsed');
        },

        debouncePreviewUpdate: function() {
            clearTimeout(this.previewTimeout);
            this.previewTimeout = setTimeout(function() {
                B2BSKMetaboxes.updatePreview();
            }, 300);
        },

        escapeHtml: function(text) {
            var map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, function(m) { return map[m]; });
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        if ($('#post').length && $('#post').find('input[name="post_type"][value="b2bsk_custom_field"]').length) {
            B2BSKMetaboxes.init();
        }
    });

})(jQuery);
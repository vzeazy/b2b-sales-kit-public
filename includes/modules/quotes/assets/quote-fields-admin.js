jQuery(document).ready(function($) {
    'use strict';
    
    // Field configuration object defining properties of each field type
    var B2BSK_FIELD_CONFIG = {
        'text': { 
            hasChoices: false, 
            isCompound: false,
            placeholder: 'Enter text...'
        },
        'textarea': { 
            hasChoices: false, 
            isCompound: false,
            placeholder: 'Enter detailed information...'
        },
        'number': { 
            hasChoices: false, 
            isCompound: false,
            placeholder: 'Enter number...'
        },
        'tel': { 
            hasChoices: false, 
            isCompound: false,
            placeholder: 'Enter phone number...'
        },
        'email': { 
            hasChoices: false, 
            isCompound: false,
            placeholder: 'Enter email address...'
        },
        'select': { 
            hasChoices: true, 
            isCompound: false,
            placeholder: 'Select an option...'
        },
        'checkboxes': { 
            hasChoices: true, 
            isCompound: false,
            placeholder: ''
        },
        'file': { 
            hasChoices: false, 
            isCompound: false,
            placeholder: ''
        },
        'date': { 
            hasChoices: false, 
            isCompound: false,
            placeholder: 'YYYY-MM-DD'
        },
        'time': { 
            hasChoices: false, 
            isCompound: false,
            placeholder: 'HH:MM'
        },
        'address_billing': { 
            hasChoices: false, 
            isCompound: true,
            placeholder: ''
        },
        'address_shipping': { 
            hasChoices: false, 
            isCompound: true,
            placeholder: ''
        },
        'address_company': { 
            hasChoices: false, 
            isCompound: true,
            placeholder: ''
        }
    };
    
    // Toggle group selection based on visibility setting
    $('#b2bsk_field_visibility').on('change', function() {
        var visibility = $(this).val();
        var groupsRow = $('#b2bsk-groups-selection');
        
        if (visibility === 'b2b_groups') {
            groupsRow.show();
        } else {
            groupsRow.hide();
        }
    });
    
    // Context-aware field visibility based on field type
    function toggleFieldsBasedOnType(fieldType) {
        var labelRow = $('#b2bsk_field_label').closest('tr');
        var placeholderRow = $('#b2bsk_field_placeholder').closest('tr');
        var choicesRow = $('#b2bsk-field-choices');
        
        var config = B2BSK_FIELD_CONFIG[fieldType];
        if (config) {
            // Show/hide label and placeholder for compound fields
            if (config.isCompound) {
                labelRow.hide();
                placeholderRow.hide();
            } else {
                labelRow.show();
                placeholderRow.show();
            }
            
            // Show/hide choices field
            if (config.hasChoices) {
                choicesRow.show();
            } else {
                choicesRow.hide();
            }
        }
    }
    
    // Toggle fields based on field type selection
    $('#b2bsk_field_type').on('change', function() {
        var fieldType = $(this).val();
        toggleFieldsBasedOnType(fieldType);
        setSmartDefaults(fieldType);
        updateFieldPreview();
    });
    
    // Set smart defaults based on field type
    function setSmartDefaults(fieldType) {
        var labelField = $('#b2bsk_field_label');
        var placeholderField = $('#b2bsk_field_placeholder');
        var titleField = $('#title');
        
        var config = B2BSK_FIELD_CONFIG[fieldType];
        if (config) {
            // Clear existing values for compound fields
            if (config.isCompound) {
                labelField.val('');
                placeholderField.val('');
                return;
            }
            
            // Only set placeholder if field is empty
            if (!placeholderField.val() && config.placeholder) {
                placeholderField.val(config.placeholder);
            }
            
            // Auto-generate label from title if empty
            if (!labelField.val() && titleField.val()) {
                labelField.val(titleField.val());
            }
        }
    }
    
    // Auto-generate field label from title if empty (enhanced)
    $('#title').on('blur', function() {
        var title = $(this).val();
        var labelField = $('#b2bsk_field_label');
        var fieldType = $('#b2bsk_field_type').val();
        
        var config = B2BSK_FIELD_CONFIG[fieldType];
        // Only auto-populate for non-compound fields
        if (title && !labelField.val() && config && !config.isCompound) {
            labelField.val(title);
        }
    });
    
    // Live preview functionality
    function updateFieldPreview() {
        var fieldType = $('#b2bsk_field_type').val();
        var fieldLabel = $('#b2bsk_field_label').val() || $('#title').val() || 'Field Label';
        var placeholder = $('#b2bsk_field_placeholder').val() || '';
        var required = $('#b2bsk_field_required').is(':checked');
        var choices = $('#b2bsk_field_choices').val() || '';
        var enabled = $('#b2bsk_field_enabled').is(':checked');
        
        var previewContent = $('.b2bsk-preview-content');
        if (previewContent.length === 0) {
            return;
        }
        
        var previewHtml = '';
        
        // Add field label (only for non-compound fields)
        var labelHtml = '';
        var config = B2BSK_FIELD_CONFIG[fieldType];
        if (config && !config.isCompound) {
            labelHtml = '<label style="display: block; margin-bottom: 5px; font-weight: 600;">';
            labelHtml += $('<div>').text(fieldLabel).html();
            if (required) {
                labelHtml += ' <span style="color: #d63384;">*</span>';
            }
            labelHtml += '</label>';
        }
        
        // Generate field HTML based on type
        switch (fieldType) {
            case 'text':
            case 'number':
            case 'tel':
            case 'email':
                previewHtml = labelHtml + '<input type="' + fieldType + '" placeholder="' + $('<div>').text(placeholder).html() + '" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" ' + (enabled ? '' : 'disabled') + ' />';
                break;
                
            case 'textarea':
                previewHtml = labelHtml + '<textarea placeholder="' + $('<div>').text(placeholder).html() + '" rows="4" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; resize: vertical;" ' + (enabled ? '' : 'disabled') + '></textarea>';
                break;
                
            case 'select':
                var options = '<option value="">' + $('<div>').text(placeholder || 'Select an option...').html() + '</option>';
                if (choices) {
                    var choiceLines = choices.split('\n');
                    choiceLines.forEach(function(choice) {
                        choice = choice.trim();
                        if (choice) {
                            options += '<option value="' + $('<div>').text(choice).html() + '">' + $('<div>').text(choice).html() + '</option>';
                        }
                    });
                }
                previewHtml = labelHtml + '<select style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" ' + (enabled ? '' : 'disabled') + '>' + options + '</select>';
                break;
                
            case 'checkboxes':
                var checkboxHtml = labelHtml + '<div style="border: 1px solid #ddd; padding: 10px; border-radius: 4px; background: #fafafa;">';
                if (choices) {
                    var choiceLines = choices.split('\n');
                    choiceLines.forEach(function(choice) {
                        choice = choice.trim();
                        if (choice) {
                            checkboxHtml += '<label style="display: block; margin-bottom: 5px; font-weight: normal;"><input type="checkbox" style="margin-right: 8px;" ' + (enabled ? '' : 'disabled') + ' /> ' + $('<div>').text(choice).html() + '</label>';
                        }
                    });
                } else {
                    checkboxHtml += '<em>No choices defined</em>';
                }
                checkboxHtml += '</div>';
                previewHtml = checkboxHtml;
                break;
                
            case 'file':
                previewHtml = labelHtml + '<input type="file" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" ' + (enabled ? '' : 'disabled') + ' />';
                break;
                
            case 'date':
                previewHtml = labelHtml + '<input type="date" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" ' + (enabled ? '' : 'disabled') + ' />';
                break;
                
            case 'time':
                previewHtml = labelHtml + '<input type="time" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" ' + (enabled ? '' : 'disabled') + ' />';
                break;
                
            case 'address_billing':
            case 'address_shipping':
            case 'address_company':
                var addressType = fieldType.replace('address_', '');
                previewHtml = '<div style="border: 1px solid #ddd; padding: 15px; border-radius: 4px; background: #fafafa;">';
                previewHtml += '<h4 style="margin-top: 0; margin-bottom: 10px; text-transform: capitalize;">' + addressType.replace('_', ' ') + ' Address</h4>';
                previewHtml += '<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px;">';
                previewHtml += '<div><label style="display: block; margin-bottom: 3px; font-weight: 600;">First Name</label><input type="text" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;" ' + (enabled ? '' : 'disabled') + ' /></div>';
                previewHtml += '<div><label style="display: block; margin-bottom: 3px; font-weight: 600;">Last Name</label><input type="text" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;" ' + (enabled ? '' : 'disabled') + ' /></div>';
                previewHtml += '</div>';
                previewHtml += '<div style="margin-bottom: 10px;"><label style="display: block; margin-bottom: 3px; font-weight: 600;">Company</label><input type="text" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;" ' + (enabled ? '' : 'disabled') + ' /></div>';
                previewHtml += '<div style="margin-bottom: 10px;"><label style="display: block; margin-bottom: 3px; font-weight: 600;">Address</label><input type="text" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;" ' + (enabled ? '' : 'disabled') + ' /></div>';
                previewHtml += '<div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px;">';
                previewHtml += '<div><label style="display: block; margin-bottom: 3px; font-weight: 600;">City</label><input type="text" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;" ' + (enabled ? '' : 'disabled') + ' /></div>';
                previewHtml += '<div><label style="display: block; margin-bottom: 3px; font-weight: 600;">State</label><input type="text" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;" ' + (enabled ? '' : 'disabled') + ' /></div>';
                previewHtml += '<div><label style="display: block; margin-bottom: 3px; font-weight: 600;">ZIP Code</label><input type="text" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 3px;" ' + (enabled ? '' : 'disabled') + ' /></div>';
                previewHtml += '</div>';
                previewHtml += '</div>';
                break;
                
            default:
                previewHtml = '<em>Please select a field type to see preview</em>';
        }
        
        // Add disabled overlay if field is disabled
        if (!enabled) {
            previewHtml = '<div style="position: relative; opacity: 0.6;">' + previewHtml + '<div style="position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(255,255,255,0.5); display: flex; align-items: center; justify-content: center; font-weight: bold; color: #666;">DISABLED</div></div>';
        }
        
        previewContent.html(previewHtml);
    }
    
    // Update preview when relevant fields change
    $('#b2bsk_field_label, #b2bsk_field_placeholder, #b2bsk_field_choices, #title').on('input blur', function() {
        updateFieldPreview();
    });
    
    $('#b2bsk_field_required, #b2bsk_field_enabled').on('change', function() {
        updateFieldPreview();
    });
    
    // Initialize field visibility and preview on page load
    var initialFieldType = $('#b2bsk_field_type').val();
    if (initialFieldType) {
        toggleFieldsBasedOnType(initialFieldType);
        updateFieldPreview();
    } else {
        // If no field type is selected, show default preview
        updateFieldPreview();
    }
});
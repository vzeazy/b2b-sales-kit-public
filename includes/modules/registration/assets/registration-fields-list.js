jQuery(document).ready(function($) {
    'use strict';
    
    // Debug: Check if we have jQuery UI sortable
    if (typeof $.fn.sortable === 'undefined') {
        console.error('jQuery UI Sortable is not loaded');
        return;
    }
    
    // Initialize sortable with a small delay to ensure DOM is ready
    function initializeSortable() {
        if ($('#the-list').length > 0) {
            console.log('Initializing sortable for registration fields');
            console.log('Drag handles found:', $('.b2bsk-drag-handle').length);
            
            // If no drag handles found yet, try again
            if ($('.b2bsk-drag-handle').length === 0) {
                console.log('No drag handles found, retrying in 100ms...');
                setTimeout(initializeSortable, 100);
                return;
            }
        
        $('#the-list').sortable({
            items: 'tr',
            handle: '.b2bsk-drag-handle',
            cursor: 'move',
            axis: 'y',
            containment: 'parent',
            scrollSensitivity: 40,
            tolerance: 'pointer',
            forcePlaceholderSize: true,
            helper: function(event, ui) {
                // Create a helper that maintains column widths
                var $originals = ui.children();
                var $helper = ui.clone();
                $helper.children().each(function(index) {
                    $(this).width($originals.eq(index).width());
                });
                return $helper;
            },
            placeholder: 'b2bsk-drag-placeholder',
            start: function(event, ui) {
                console.log('Drag started');
                ui.item.addClass('b2bsk-dragging');
                ui.placeholder.html('<td colspan="' + ui.item.find('td').length + '"></td>');
            },
            stop: function(event, ui) {
                console.log('Drag stopped');
                ui.item.removeClass('b2bsk-dragging');
                
                // Get the new order
                var fieldOrder = [];
                $('#the-list tr').each(function() {
                    var $row = $(this);
                    var postId = $row.attr('id');
                    
                    if (postId && postId.indexOf('post-') === 0) {
                        // Extract ID from "post-123" format
                        postId = postId.replace('post-', '');
                        fieldOrder.push(postId);
                    }
                });
                
                console.log('New field order:', fieldOrder);
                
                // Send AJAX request to update order
                if (fieldOrder.length > 0) {
                    updateFieldOrder(fieldOrder);
                }
            }
        });
        
            // Add sortable class to table for proper WordPress styling
            $('#the-list').closest('.wp-list-table').addClass('sortable');
            
            // Add info box above the table if not already present
            if ($('.b2bsk-sort-info-box').length === 0) {
                var infoBox = $('<div class="b2bsk-sort-info-box"><p><span class="dashicons dashicons-info"></span> <strong>Tip:</strong> Drag rows by the handle to reorder registration fields. Changes are saved automatically.</p></div>');
                $('.wp-list-table').before(infoBox);
            }
        } else {
            console.log('No #the-list element found for registration fields');
        }
    }
    
    // Start initialization
    setTimeout(initializeSortable, 50);
    
    /**
     * Update field order via AJAX
     * @param {Array} fieldOrder - Array of post IDs in new order
     */
    function updateFieldOrder(fieldOrder) {
        // Show loading indicator
        var loadingIndicator = $('<div class="b2bsk-loading-indicator"><div class="b2bsk-spinner"></div> Updating field order...</div>');
        $('body').append(loadingIndicator);
        
        $.ajax({
            url: b2bsk_reg_fields_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'b2bsk_update_reg_field_order',
                field_order: fieldOrder,
                nonce: b2bsk_reg_fields_admin.nonce
            },
            success: function(response) {
                loadingIndicator.remove();
                
                if (response.success) {
                    // Update the sort order numbers in the table
                    $('#the-list tr').each(function(index) {
                        var $sortOrderCell = $(this).find('.b2bsk-sort-order-number');
                        if ($sortOrderCell.length > 0) {
                            $sortOrderCell.text(index + 1);
                        }
                    });
                    
                    // Show success message temporarily
                    var successMessage = $('<div class="notice notice-success is-dismissible" style="margin: 10px 0;"><p>' + response.data.message + '</p></div>');
                    $('.wp-list-table').before(successMessage);
                    
                    // Auto-dismiss success message after 3 seconds
                    setTimeout(function() {
                        successMessage.fadeOut();
                    }, 3000);
                } else {
                    console.error('Error updating field order:', response.data.message);
                    
                    // Show error message
                    var errorMessage = $('<div class="notice notice-error is-dismissible" style="margin: 10px 0;"><p>Error: ' + response.data.message + '</p></div>');
                    $('.wp-list-table').before(errorMessage);
                }
            },
            error: function(xhr, status, error) {
                loadingIndicator.remove();
                console.error('AJAX error updating field order:', error);
                
                // Show error message
                var errorMessage = $('<div class="notice notice-error is-dismissible" style="margin: 10px 0;"><p>Error updating field order. Please try again.</p></div>');
                $('.wp-list-table').before(errorMessage);
            }
        });
    }
    
    // Template functionality
    var templateModal = null;
    var currentTemplates = null;
    var selectedTemplate = null;
    
    /**
     * Initialize template button functionality
     */
    function initializeTemplateButton() {
        // Add template button after the "Add New" button (following quotes module pattern)
        var addNewBtn = $('.page-title-action');
        if (addNewBtn.length > 0) {
            var templateBtn = $('<button type="button" class="b2bsk-create-template page-title-action" style="margin-left: 8px;">' + 
                             b2bsk_reg_fields_admin.strings.template_button + '</button>');
            templateBtn.insertAfter(addNewBtn);
            
            templateBtn.on('click', function(e) {
                e.preventDefault();
                openTemplateModal();
            });
        }
    }
    
    /**
     * Open the template selection modal
     */
    function openTemplateModal() {
        if (!templateModal) {
            createTemplateModal();
        }
        
        // Show modal
        templateModal.show();
        $('body').addClass('b2bsk-modal-open');
        
        // Load templates
        loadTemplatesData();
    }
    
    /**
     * Create the template modal HTML structure
     */
    function createTemplateModal() {
        var modalHtml = '<div class="b2bsk-templates-modal">' +
                       '<div class="b2bsk-templates-modal-content">' +
                       '<h2>' + b2bsk_reg_fields_admin.strings.template_modal_title + '</h2>' +
                       '<p>' + b2bsk_reg_fields_admin.strings.template_modal_description + '</p>' +
                       '<div class="b2bsk-template-grid">' +
                       '<div class="b2bsk-template-loading">' + b2bsk_reg_fields_admin.strings.template_loading + '</div>' +
                       '</div>' +
                       '<div class="b2bsk-templates-modal-footer">' +
                       '<button type="button" class="b2bsk-template-cancel">' + b2bsk_reg_fields_admin.strings.cancel + '</button>' +
                       '<button type="button" class="b2bsk-template-create primary" disabled>' + b2bsk_reg_fields_admin.strings.create_fields + '</button>' +
                       '</div>' +
                       '</div>' +
                       '</div>';
        
        templateModal = $(modalHtml);
        $('body').append(templateModal);
        
        // Show modal
        templateModal.show();
        
        // Bind modal events
        templateModal.on('click', function(e) {
            if (e.target === templateModal[0]) {
                closeTemplateModal();
            }
        });
        
        templateModal.find('.b2bsk-template-cancel').on('click', closeTemplateModal);
        templateModal.find('.b2bsk-template-create').on('click', function() {
            var selectedTemplate = templateModal.find('.b2bsk-template-item.selected');
            if (selectedTemplate.length > 0) {
                var templateId = selectedTemplate.data('template-id');
                createFieldsFromTemplate(templateId);
            } else {
                alert(b2bsk_reg_fields_admin.strings.select_template);
            }
        });
        
        // Close on Escape key
        $(document).on('keydown', function(e) {
            if (e.keyCode === 27 && templateModal.is(':visible')) {
                closeTemplateModal();
            }
        });
    }
    
    /**
     * Load templates data via AJAX
     */
    function loadTemplatesData() {
        $.ajax({
            url: b2bsk_reg_fields_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'b2bsk_get_field_templates',
                security: b2bsk_reg_fields_admin.template_nonce
            },
            success: function(response) {
                if (response.success) {
                    currentTemplates = response.data;
                    renderTemplateList(response.data);
                } else {
                    templateModal.find('.b2bsk-template-loading').html('Error loading templates: ' + (response.data.message || 'Unknown error'));
                }
            },
            error: function(xhr, status, error) {
                console.error('Error loading templates:', error);
                templateModal.find('.b2bsk-template-loading').html('Error loading templates: ' + error);
            }
        });
    }
    
    /**
     * Render the template list
     */
    function renderTemplateList(templates) {
        var grid = templateModal.find('.b2bsk-template-grid');
        grid.empty();
        
        if (!templates || Object.keys(templates).length === 0) {
            grid.html('<p class="no-templates">No templates available.</p>');
            return;
        }
        
        $.each(templates, function(templateId, template) {
            var fieldCount = template.fields.length;
            var fieldList = template.fields.map(function(field) {
                return field.label;
            }).join(', ');
            
            var templateHtml = '<div class="b2bsk-template-item" data-template-id="' + templateId + '">' +
                              '<h3>' + template.name + '</h3>' +
                              '<p>' + template.description + '</p>' +
                              '<div class="template-fields">' + fieldCount + ' fields: ' + fieldList + '</div>' +
                              '</div>';
            
            grid.append(templateHtml);
        });
        
        // Handle template selection
        grid.find('.b2bsk-template-item').on('click', function() {
            grid.find('.b2bsk-template-item').removeClass('selected');
            $(this).addClass('selected');
            templateModal.find('.b2bsk-template-create').prop('disabled', false);
        });
    }
    
    /**
     * Create fields from selected template
     */
    function createFieldsFromTemplate(templateId) {
        // Disable button and show loading state
        var $createBtn = templateModal.find('.b2bsk-template-create');
        $createBtn.prop('disabled', true).text(b2bsk_reg_fields_admin.strings.creating_fields);
        
        $.ajax({
            url: b2bsk_reg_fields_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'b2bsk_create_from_template',
                template_id: templateId,
                security: b2bsk_reg_fields_admin.template_nonce
            },
            success: function(response) {
                if (response.success) {
                    // Close modal
                    closeTemplateModal();
                    
                    // Show success message
                    var successMessage = $('<div class="notice notice-success is-dismissible" style="margin: 10px 0;"><p>' + response.data.message + '</p></div>');
                    $('.wp-header-end').after(successMessage);
                    
                    // Reload the page to show new fields
                    setTimeout(function() {
                        window.location.reload();
                    }, 1500);
                } else {
                    alert('Error: ' + (response.data.message || 'Failed to create fields from template'));
                    $createBtn.prop('disabled', false).text(b2bsk_reg_fields_admin.strings.create_fields);
                }
            },
            error: function(xhr, status, error) {
                console.error('Error creating fields from template:', error);
                alert('Error creating fields from template. Please try again.');
                $createBtn.prop('disabled', false).text(b2bsk_reg_fields_admin.strings.create_fields);
            }
        });
    }
    
    /**
     * Close the template modal
     */
    function closeTemplateModal() {
        if (templateModal) {
            templateModal.remove();
            templateModal = null;
            selectedTemplate = null;
        }
    }
    
    // Initialize template functionality when DOM is ready
    setTimeout(function() {
        initializeTemplateButton();
    }, 100);
});
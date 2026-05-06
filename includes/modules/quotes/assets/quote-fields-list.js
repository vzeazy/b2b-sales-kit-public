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
            console.log('Initializing sortable for quote fields');
            console.log('Drag handles found:', $('.b2bsk-drag-handle').length);
            
            // If no drag handles found yet, try again
            if ($('.b2bsk-drag-handle').length === 0) {
                console.log('No drag handles found, retrying in 100ms...');
                // Debug: Check what's in the table
                console.log('Table HTML sample:', $('#the-list').html() ? $('#the-list').html().substring(0, 500) : 'No HTML');
                console.log('Looking for handles in table cells:', $('#the-list .column-title').length);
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
                var infoBox = $('<div class="b2bsk-sort-info-box"><p><span class="dashicons dashicons-info"></span> <strong>Tip:</strong> Drag rows by the handle to reorder quote fields. Changes are saved automatically.</p></div>');
                $('.wp-list-table').before(infoBox);
            }
        } else {
            console.log('No #the-list element found for quote fields');
        }
    }
    
    // Start initialization
    setTimeout(initializeSortable, 50);
    
    // Add template button to the page
    addTemplateButton();
    
    // Function to update field order via AJAX
    function updateFieldOrder(fieldOrder) {
        // Show loading indicator
        showLoadingIndicator();
        
        $.ajax({
            url: b2bsk_quote_fields_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'b2b_sales_kit_reorder_quote_fields',
                security: b2bsk_quote_fields_admin.nonces.reorder_fields,
                field_order: fieldOrder
            },
            success: function(response) {
                hideLoadingIndicator();
                
                if (response.success) {
                    showNotice(response.data.message, 'success');
                    // Update the sort order display values
                    updateSortOrderDisplay(fieldOrder);
                } else {
                    showNotice(response.data.message || b2bsk_quote_fields_admin.strings.reorder_error, 'error');
                    // Refresh the page to reset the order
                    location.reload();
                }
            },
            error: function(xhr, status, error) {
                hideLoadingIndicator();
                showNotice(b2bsk_quote_fields_admin.strings.reorder_error, 'error');
                console.error('AJAX Error:', error);
                // Refresh the page to reset the order
                location.reload();
            }
        });
    }
    
    // Function to update sort order display values
    function updateSortOrderDisplay(fieldOrder) {
        fieldOrder.forEach(function(postId, index) {
            var newOrder = (index + 1) * 10;
            var row = $('#post-' + postId);
            var sortOrderCell = row.find('.column-sort_order');
            if (sortOrderCell.length > 0) {
                sortOrderCell.text(newOrder);
            }
        });
    }
    
    // Function to show loading indicator
    function showLoadingIndicator() {
        if ($('.b2bsk-loading-indicator').length === 0) {
            $('body').append('<div class="b2bsk-loading-indicator"><div class="b2bsk-spinner"></div><span>Updating field order...</span></div>');
        }
    }
    
    // Function to hide loading indicator
    function hideLoadingIndicator() {
        $('.b2bsk-loading-indicator').remove();
    }
    
    // Function to show admin notice
    function showNotice(message, type) {
        type = type || 'info';
        var noticeClass = 'notice-' + type;
        
        // Remove existing notices
        $('.b2bsk-admin-notice').remove();
        
        // Add new notice to dedicated container (fallback to wp-header-end if container doesn't exist)
        var notice = $('<div class="notice ' + noticeClass + ' is-dismissible b2bsk-admin-notice"><p>' + message + '</p></div>');
        var container = $('#b2bsk-notifications-container');
        if (container.length > 0) {
            container.append(notice);
        } else {
            $('.wp-header-end').after(notice);
        }
        
        // Auto-dismiss success notices after 3 seconds
        if (type === 'success') {
            setTimeout(function() {
                notice.fadeOut(300, function() {
                    $(this).remove();
                });
            }, 3000);
        }
    }
    
    // Handle bulk action success messages
    var urlParams = new URLSearchParams(window.location.search);
    var bulkAction = urlParams.get('b2b_sales_kit_bulk_action');
    var processedCount = urlParams.get('b2b_sales_kit_processed');
    
    if (bulkAction && processedCount) {
        var message = '';
        if (bulkAction === 'b2b_sales_kit_enable_fields') {
            message = processedCount + ' field(s) enabled successfully';
        } else if (bulkAction === 'b2b_sales_kit_disable_fields') {
            message = processedCount + ' field(s) disabled successfully';
        }
        
        if (message) {
            showNotice(message, 'success');
            
            // Clean up URL parameters
            var cleanUrl = window.location.pathname + window.location.search
                .replace(/[?&]b2bsk_bulk_action=[^&]*/g, '')
                .replace(/[?&]b2bsk_processed=[^&]*/g, '')
                .replace(/^\?$/, '');
            
            if (cleanUrl !== window.location.pathname + window.location.search) {
                window.history.replaceState({}, '', cleanUrl);
            }
        }
    }
    
    // Make drag handle clickable for accessibility
    $(document).on('click', '.b2bsk-drag-handle', function(e) {
        e.preventDefault();
        $(this).closest('tr').focus();
    });
    
    // Add keyboard support for reordering
    $(document).on('keydown', '#the-list tr', function(e) {
        if (e.ctrlKey || e.metaKey) {
            var $row = $(this);
            var moved = false;
            
            switch (e.keyCode) {
                case 38: // Up arrow
                    e.preventDefault();
                    if ($row.prev().length > 0) {
                        $row.insertBefore($row.prev());
                        moved = true;
                    }
                    break;
                case 40: // Down arrow
                    e.preventDefault();
                    if ($row.next().length > 0) {
                        $row.insertAfter($row.next());
                        moved = true;
                    }
                    break;
            }
            
            if (moved) {
                // Update order after keyboard move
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
                
                if (fieldOrder.length > 0) {
                    updateFieldOrder(fieldOrder);
                }
            }
        }
    });
    
    // Template functionality
    function addTemplateButton() {
        // Add template button after the "Add New" button
        var addNewBtn = $('.page-title-action');
        if (addNewBtn.length > 0) {
            var templateBtn = $('<button type="button" class="b2bsk-create-template page-title-action" style="margin-left: 8px;">' + 
                             b2bsk_quote_fields_admin.strings.template_button + '</button>');
            templateBtn.insertAfter(addNewBtn);
            
            templateBtn.on('click', function() {
                showTemplateModal();
            });
        }
    }
    
    function showTemplateModal() {
        // Create modal HTML
        var modalHtml = '<div class="b2bsk-templates-modal">' +
                       '<div class="b2bsk-templates-modal-content">' +
                       '<h2>' + b2bsk_quote_fields_admin.strings.template_modal_title + '</h2>' +
                       '<p>' + b2bsk_quote_fields_admin.strings.template_modal_description + '</p>' +
                       '<div class="b2bsk-template-grid">' +
                       '<div class="b2bsk-template-loading">' + b2bsk_quote_fields_admin.strings.template_loading + '</div>' +
                       '</div>' +
                       '<div class="b2bsk-templates-modal-footer">' +
                       '<button type="button" class="b2bsk-template-cancel">' + b2bsk_quote_fields_admin.strings.template_cancel_button + '</button>' +
                       '<button type="button" class="b2bsk-template-create primary" disabled>' + b2bsk_quote_fields_admin.strings.template_create_button + '</button>' +
                       '</div>' +
                       '</div>' +
                       '</div>';
        
        // Add modal to page
        $('body').append(modalHtml);
        var modal = $('.b2bsk-templates-modal');
        
        // Show modal
        modal.show();
        
        // Load templates
        loadTemplates();
        
        // Handle modal close
        modal.on('click', function(e) {
            if (e.target === modal[0]) {
                modal.remove();
            }
        });
        
        $('.b2bsk-template-cancel').on('click', function() {
            modal.remove();
        });
        
        // Handle template creation
        $('.b2bsk-template-create').on('click', function() {
            var selectedTemplate = $('.b2bsk-template-item.selected');
            if (selectedTemplate.length > 0) {
                var templateId = selectedTemplate.data('template-id');
                createFromTemplate(templateId);
            }
        });
    }
    
    function loadTemplates() {
        $.ajax({
            url: b2bsk_quote_fields_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'b2b_sales_kit_get_field_templates',
                security: b2bsk_quote_fields_admin.nonces.field_templates
            },
            success: function(response) {
                if (response.success) {
                    renderTemplates(response.data);
                } else {
                    $('.b2bsk-template-loading').html('Error loading templates: ' + (response.data.message || 'Unknown error'));
                }
            },
            error: function(xhr, status, error) {
                $('.b2bsk-template-loading').html('Error loading templates: ' + error);
            }
        });
    }
    
    function renderTemplates(templates) {
        var grid = $('.b2bsk-template-grid');
        grid.empty();
        
        $.each(templates, function(templateId, template) {
            var fieldCount = template.fields.length;
            var fieldList = template.fields.map(function(field) {
                return field.title;
            }).join(', ');
            
            var templateHtml = '<div class="b2bsk-template-item" data-template-id="' + templateId + '">' +
                              '<h3>' + template.name + '</h3>' +
                              '<p>' + template.description + '</p>' +
                              '<div class="template-fields">' + fieldCount + ' fields: ' + fieldList + '</div>' +
                              '</div>';
            
            grid.append(templateHtml);
        });
        
        // Handle template selection
        $('.b2bsk-template-item').on('click', function() {
            $('.b2bsk-template-item').removeClass('selected');
            $(this).addClass('selected');
            $('.b2bsk-template-create').prop('disabled', false);
        });
    }
    
    function createFromTemplate(templateId) {
        // Disable button and show loading
        $('.b2bsk-template-create').prop('disabled', true).text(b2bsk_quote_fields_admin.strings.template_creating);
        
        $.ajax({
            url: b2bsk_quote_fields_admin.ajax_url,
            type: 'POST',
            data: {
                action: 'b2b_sales_kit_create_from_template',
                security: b2bsk_quote_fields_admin.nonces.field_templates,
                template_id: templateId
            },
            success: function(response) {
                if (response.success) {
                    // Close modal
                    $('.b2bsk-templates-modal').remove();
                    
                    // Show success message
                    showNotice(response.data.message, 'success');
                    
                    // Refresh the page to show new fields
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                } else {
                    showNotice(response.data.message || b2bsk_quote_fields_admin.strings.template_error, 'error');
                    $('.b2bsk-template-create').prop('disabled', false).text(b2bsk_quote_fields_admin.strings.template_create_button);
                }
            },
            error: function(xhr, status, error) {
                showNotice(b2bsk_quote_fields_admin.strings.template_error + ': ' + error, 'error');
                $('.b2bsk-template-create').prop('disabled', false).text(b2bsk_quote_fields_admin.strings.template_create_button);
            }
        });
    }
});
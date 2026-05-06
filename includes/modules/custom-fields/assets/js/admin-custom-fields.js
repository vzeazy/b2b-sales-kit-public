/**
 * Admin Custom Fields JavaScript
 * 
 * Main JavaScript for the unified custom fields admin interface
 */

(function($) {
    'use strict';

    // Global object
    window.B2BSKCustomFields = {
        init: function() {
            this.bindEvents();
            this.initSortable();
            this.initMetaboxTabs();
            this.initFieldTypeHandling();
            this.initContextHandling();
            this.initStatusToggles();
        },

        bindEvents: function() {
            // Duplicate field buttons
            $(document).on('click', '.b2bsk-duplicate-field', this.handleFieldDuplication);
            
            // Delete field confirmation
            $(document).on('click', '.submitdelete', this.confirmDelete);
            
            // Bulk action confirmation
            $(document).on('submit', '#posts-filter', this.confirmBulkAction);
            
            // Template creation
            $(document).on('click', '.b2bsk-create-from-template', this.showTemplateModal);
            
            // Template modal events
            $(document).on('click', '.b2bsk-template-modal-overlay, .b2bsk-template-cancel, .b2bsk-template-close', this.hideTemplateModal);
            $(document).on('click', '.b2bsk-template-card', this.selectTemplate);
            $(document).on('click', '.b2bsk-template-create', this.createFromTemplate);
            $(document).on('change', '.b2bsk-template-context-select', this.handleContextChange);
            
            // Field preview updates
            $(document).on('change', '.b2bsk-field-input', this.updateFieldPreview);
            
            // Quick edit fields
            $(document).on('click', '.editinline', this.setupQuickEdit);
        },

        initSortable: function() {
            if (!$('.wp-list-table tbody').length) {
                return;
            }

            $('.wp-list-table tbody').sortable({
                items: 'tr:not(.no-items)',
                cursor: 'move',
                axis: 'y',
                helper: 'clone',
                placeholder: 'ui-sortable-placeholder',
                start: function(event, ui) {
                    ui.helper.addClass('ui-sortable-helper');
                    ui.placeholder.height(ui.item.height());
                },
                stop: function(event, ui) {
                    B2BSKCustomFields.handleFieldReorder();
                }
            });
        },

        initMetaboxTabs: function() {
            $('.b2bsk-metabox-tabs .b2bsk-tab').on('click', function(e) {
                e.preventDefault();
                
                var $tab = $(this);
                var target = $tab.attr('href');
                var $container = $tab.closest('.b2bsk-metabox-tabs');
                
                // Update tab states
                $container.find('.b2bsk-tab').removeClass('active');
                $tab.addClass('active');
                
                // Update content visibility
                $container.find('.tab-content').removeClass('active');
                $container.find(target).addClass('active');
            });
        },

        initFieldTypeHandling: function() {
            $(document).on('change', '#field_type', function() {
                var fieldType = $(this).val();
                B2BSKCustomFields.toggleFieldTypeOptions(fieldType);
                B2BSKCustomFields.updateSupportedTypes();
            });

            // Initialize on page load
            if ($('#field_type').length) {
                B2BSKCustomFields.toggleFieldTypeOptions($('#field_type').val());
            }
        },

        initContextHandling: function() {
            $(document).on('change', '#field_context', function() {
                var context = $(this).val();
                B2BSKCustomFields.updateContextSpecificOptions(context);
                B2BSKCustomFields.updateSupportedTypes();
            });

            // Initialize on page load
            if ($('#field_context').length) {
                B2BSKCustomFields.updateContextSpecificOptions($('#field_context').val());
            }
        },

        initStatusToggles: function() {
            $(document).on('click', '.b2bsk-status-toggle', function(e) {
                e.preventDefault();
                
                var $button = $(this);
                var fieldId = $button.data('field-id');
                var nonce = $button.data('nonce');
                
                if (!fieldId || !nonce) {
                    return;
                }
                
                $button.prop('disabled', true);
                
                $.post(b2bskCustomFields.ajaxUrl, {
                    action: 'b2bsk_toggle_field_status',
                    field_id: fieldId,
                    nonce: nonce
                })
                .done(function(response) {
                    if (response.success) {
                        $button.removeClass('b2bsk-status-enabled b2bsk-status-disabled');
                        $button.addClass(response.data.status_class);
                        $button.text(response.data.status_text);
                        
                        B2BSKCustomFields.showNotice(b2bskCustomFields.strings.fieldUpdated, 'success');
                    } else {
                        B2BSKCustomFields.showNotice(response.data.message || 'Unknown error', 'error');
                    }
                })
                .fail(function() {
                    B2BSKCustomFields.showNotice('Request failed', 'error');
                })
                .always(function() {
                    $button.prop('disabled', false);
                });
            });
        },

        toggleFieldTypeOptions: function(fieldType) {
            var choiceTypes = ['select', 'radio', 'checkboxes', 'multiselect'];
            var validationTypes = ['text', 'textarea', 'number', 'tel', 'email', 'url'];
            var fileTypes = ['file'];
            var addressTypes = ['address_billing', 'address_shipping', 'address_company'];

            // Show/hide choices row
            if (choiceTypes.includes(fieldType)) {
                $('.field-choices-row').show();
            } else {
                $('.field-choices-row').hide();
            }

            // Show/hide validation options
            if (validationTypes.includes(fieldType)) {
                $('.field-validation-row').show();
            } else {
                $('.field-validation-row').hide();
            }

            // Show/hide file options
            if (fileTypes.includes(fieldType)) {
                $('.field-file-options-row').show();
            } else {
                $('.field-file-options-row').hide();
            }

            // Show/hide address options
            if (addressTypes.includes(fieldType)) {
                $('.field-address-options-row').show();
            } else {
                $('.field-address-options-row').hide();
            }
        },

        updateContextSpecificOptions: function(context) {
            // Hide all context-specific sections
            $('.context-specific-section').hide();
            
            // Show relevant sections
            $('.context-specific-section[data-context="' + context + '"]').show();
            
            // Update metabox visibility
            this.updateMetaboxVisibility(context);
        },

        updateMetaboxVisibility: function(context) {
            // This would be handled server-side, but we can show/hide
            // context-specific metabox content here if needed
        },

        updateSupportedTypes: function() {
            var context = $('#field_context').val();
            var $typeSelect = $('#field_type');
            
            if (!context || !b2bskCustomFields.contexts[context]) {
                return;
            }
            
            var supportedTypes = b2bskCustomFields.contexts[context].supported_types;
            
            $typeSelect.find('option').each(function() {
                var $option = $(this);
                var type = $option.val();
                
                if (type === '' || supportedTypes.includes(type)) {
                    $option.prop('disabled', false);
                } else {
                    $option.prop('disabled', true);
                    
                    // If currently selected type is not supported, change to first supported
                    if ($option.is(':selected')) {
                        $typeSelect.val(supportedTypes[0] || '');
                        $typeSelect.trigger('change');
                    }
                }
            });
        },

        handleFieldReorder: function() {
            var fieldOrder = [];
            var context = new URLSearchParams(window.location.search).get('context') || 'all';
            
            $('.wp-list-table tbody tr').each(function() {
                var fieldId = $(this).find('.b2bsk-sort-handle').data('field-id');
                if (fieldId) {
                    fieldOrder.push(fieldId);
                }
            });
            
            if (fieldOrder.length === 0) {
                return;
            }
            
            $.post(b2bskCustomFields.ajaxUrl, {
                action: 'b2bsk_reorder_custom_fields',
                field_order: fieldOrder,
                context: context,
                nonce: b2bskFieldTemplates.nonce
            })
            .done(function(response) {
                if (response.success) {
                    B2BSKCustomFields.showNotice(b2bskCustomFields.strings.reorderSuccess, 'success');
                    
                    // Update order numbers in UI
                    $('.wp-list-table tbody tr').each(function(index) {
                        $(this).find('.b2bsk-order-number').text(index + 1);
                    });
                } else {
                    B2BSKCustomFields.showNotice(response.data.message || b2bskCustomFields.strings.reorderError, 'error');
                }
            })
            .fail(function() {
                B2BSKCustomFields.showNotice(b2bskCustomFields.strings.reorderError, 'error');
            });
        },

        handleFieldDuplication: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var fieldId = $button.data('field-id');
            var targetContext = $button.data('target-context') || '';
            
            if (!fieldId) {
                return;
            }
            
            $button.prop('disabled', true).text(b2bskCustomFields.strings.savingChanges);
            
            $.post(b2bskCustomFields.ajaxUrl, {
                action: 'b2bsk_duplicate_field',
                field_id: fieldId,
                target_context: targetContext,
                nonce: b2bskFieldTemplates.nonce
            })
            .done(function(response) {
                if (response.success) {
                    B2BSKCustomFields.showNotice(b2bskCustomFields.strings.duplicateSuccess, 'success');
                    
                    // Optionally redirect to edit the new field
                    if (response.data.edit_url) {
                        window.location.href = response.data.edit_url;
                    } else {
                        window.location.reload();
                    }
                } else {
                    B2BSKCustomFields.showNotice(response.data.message || b2bskCustomFields.strings.duplicateError, 'error');
                }
            })
            .fail(function() {
                B2BSKCustomFields.showNotice(b2bskCustomFields.strings.duplicateError, 'error');
            })
            .always(function() {
                $button.prop('disabled', false).text($button.data('original-text') || 'Duplicate');
            });
        },

        showTemplateModal: function(e) {
            e.preventDefault();
            
            var currentContext = new URLSearchParams(window.location.search).get('context') || 'all';
            var targetContext = currentContext === 'all' ? 'registration' : currentContext;
            
            // Create modal HTML
            var modalHtml = B2BSKCustomFields.createTemplateModalHtml(targetContext);
            
            // Remove existing modal
            $('.b2bsk-template-modal').remove();
            
            // Add to body
            $('body').append(modalHtml);
            
            // Show modal
            $('.b2bsk-template-modal').fadeIn();
            
            // Load templates for context
            B2BSKCustomFields.loadTemplatesForContext(targetContext);
        },

        hideTemplateModal: function(e) {
            // Check if click is on overlay or close/cancel buttons
            if (e.target === e.currentTarget || 
                $(e.target).hasClass('b2bsk-template-close') || 
                $(e.target).hasClass('b2bsk-template-cancel')) {
                e.preventDefault();
                $('.b2bsk-template-modal').fadeOut(function() {
                    $(this).remove();
                });
            }
        },

        handleContextChange: function(e) {
            var newContext = $(e.target).val();
            console.log('Context changed to:', newContext);
            
            // Clear current selection
            $('.b2bsk-template-card').removeClass('selected');
            $('.b2bsk-template-create').prop('disabled', true);
            
            // Load templates for new context
            B2BSKCustomFields.loadTemplatesForContext(newContext);
        },

        createTemplateModalHtml: function(context) {
            return `
                <div class="b2bsk-template-modal">
                    <div class="b2bsk-template-modal-overlay">
                        <div class="b2bsk-template-modal-content">
                            <div class="b2bsk-template-modal-header">
                                <h2>${b2bskCustomFields.strings.createFromTemplate || 'Create Fields from Template'}</h2>
                                <button class="b2bsk-template-close">&times;</button>
                            </div>
                            <div class="b2bsk-template-modal-body">
                                <div class="b2bsk-template-context-selector">
                                    <label for="template_context">${b2bskCustomFields.strings.selectContext || 'Select Context'}:</label>
                                    <select id="template_context" class="b2bsk-template-context-select">
                                        ${(b2bskCustomFields.availableContexts || ['registration', 'checkout']).map(contextKey => {
                                            const label = (b2bskCustomFields.contextLabels && b2bskCustomFields.contextLabels[contextKey]) 
                                                ? b2bskCustomFields.contextLabels[contextKey] 
                                                : contextKey.charAt(0).toUpperCase() + contextKey.slice(1) + ' Forms';
                                            return `<option value="${contextKey}" ${context === contextKey ? 'selected' : ''}>${label}</option>`;
                                        }).join('')}
                                    </select>
                                </div>
                                <div class="b2bsk-templates-loading">
                                    <p>Loading templates...</p>
                                </div>
                                <div class="b2bsk-template-grid" style="display: none;"></div>
                            </div>
                            <div class="b2bsk-template-modal-footer">
                                <button class="button b2bsk-template-cancel">Cancel</button>
                                <button class="button button-primary b2bsk-template-create" disabled>Create Fields</button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
        },

        loadTemplatesForContext: function(context) {
            var $grid = $('.b2bsk-template-grid');
            var $loading = $('.b2bsk-templates-loading');
            
            // Debug logging
            console.log('Loading templates for context:', context);
            console.log('b2bskCustomFields object:', b2bskCustomFields);
            console.log('b2bskFieldTemplates object:', typeof b2bskFieldTemplates !== 'undefined' ? b2bskFieldTemplates : 'undefined');
            
            $grid.hide();
            $loading.show();
            
            $.post(b2bskCustomFields.ajaxUrl, {
                action: 'b2bsk_get_field_templates',
                context: context,
                nonce: b2bskFieldTemplates.nonce
            })
            .done(function(response) {
                if (response.success && response.data.templates) {
                    B2BSKCustomFields.renderTemplateCards(response.data.templates);
                    $loading.hide();
                    $grid.show();
                } else {
                    $loading.html('<p>No templates available for this context.</p>');
                }
            })
            .fail(function(xhr, status, error) {
                console.error('Template loading failed:', {
                    xhr: xhr,
                    status: status,
                    error: error,
                    responseText: xhr.responseText
                });
                $loading.html('<p>Failed to load templates. Check console for details.</p>');
            });
        },

        renderTemplateCards: function(templates) {
            var $grid = $('.b2bsk-template-grid');
            $grid.empty();
            
            $.each(templates, function(templateId, template) {
                var fieldCount = template.fields ? template.fields.length : 0;
                var cardHtml = `
                    <div class="b2bsk-template-card" data-template-id="${templateId}">
                        <h3>${template.name}</h3>
                        <p>${template.description}</p>
                        <div class="b2bsk-template-meta">
                            <span class="b2bsk-template-field-count">${fieldCount} fields</span>
                        </div>
                    </div>
                `;
                $grid.append(cardHtml);
            });
        },

        selectTemplate: function(e) {
            var $card = $(this);
            var templateId = $card.data('template-id');
            
            // Update selection
            $('.b2bsk-template-card').removeClass('selected');
            $card.addClass('selected');
            
            // Enable create button
            $('.b2bsk-template-create').prop('disabled', false);
            
            // Store selected template
            $('.b2bsk-template-create').data('template-id', templateId);
        },

        createFromTemplate: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var templateId = $button.data('template-id');
            var context = $('#template_context').val();
            
            if (!templateId || !context) {
                B2BSKCustomFields.showNotice('Please select a template', 'error');
                return;
            }
            
            // Show loading state with spinner
            $button.prop('disabled', true).html(
                '<span class="dashicons dashicons-update" style="animation: rotation 1s infinite linear; margin-right: 5px;"></span>' +
                (b2bskCustomFields.strings.creatingFields || 'Creating fields...')
            );
            
            // Add CSS for spinner animation if not already present
            if (!$('#b2bsk-spinner-css').length) {
                $('<style id="b2bsk-spinner-css">@keyframes rotation { from { transform: rotate(0deg); } to { transform: rotate(359deg); } }</style>')
                    .appendTo('head');
            }
            
            $.post(b2bskCustomFields.ajaxUrl, {
                action: 'b2bsk_create_from_template',
                template_id: templateId,
                context: context,
                nonce: b2bskFieldTemplates.nonce
            })
            .done(function(response) {
                console.log('Template creation response:', response);
                
                if (response.success) {
                    // Close modal immediately
                    $('.b2bsk-template-modal').fadeOut(200, function() {
                        $(this).remove();
                    });
                    
                    // Show prominent success message
                    var successMessage = response.data.message || 'Fields created successfully!';
                    var createdCount = response.data.created_count || 0;
                    
                    console.log('Success! Created count:', createdCount, 'Message:', successMessage);
                    
                    B2BSKCustomFields.showSuccessNotice(
                        successMessage + ' The page will refresh to show your new fields.',
                        createdCount
                    );
                    
                    // Reload page after showing success message
                    setTimeout(function() {
                        console.log('Reloading page now...');
                        window.location.reload();
                    }, 2500);
                } else {
                    console.error('Template creation failed:', response.data);
                    B2BSKCustomFields.showNotice(response.data.message || 'Template creation failed', 'error');
                }
            })
            .fail(function() {
                B2BSKCustomFields.showNotice('Template creation failed', 'error');
            })
            .always(function() {
                // Only re-enable button if there was an error (success will reload page)
                if (!$('.notice-success').length) {
                    $button.prop('disabled', false).html('Create Fields');
                }
            });
        },

        updateFieldPreview: function() {
            // This would update the field preview in real-time
            // For now, just trigger a custom event
            $(document).trigger('b2bsk:field-preview-update');
        },

        setupQuickEdit: function() {
            // Enhanced quick edit functionality
            // This would set up quick editing of field properties
        },

        confirmDelete: function(e) {
            return confirm(b2bskCustomFields.strings.confirmDelete);
        },

        confirmBulkAction: function(e) {
            var action = $('#bulk-action-selector-top').val();
            if (action === 'trash') {
                return confirm(b2bskCustomFields.strings.confirmBulkDelete);
            }
            return true;
        },

        showNotice: function(message, type) {
            type = type || 'info';
            
            var $notice = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + message + '</p></div>');
            
            $('.wrap h1').after($notice);
            
            // Auto-dismiss after 5 seconds
            setTimeout(function() {
                $notice.fadeOut(function() {
                    $(this).remove();
                });
            }, 5000);
            
            // Handle dismiss button
            $notice.on('click', '.notice-dismiss', function() {
                $notice.fadeOut(function() {
                    $(this).remove();
                });
            });
        },

        showSuccessNotice: function(message, createdCount) {
            // Remove any existing notices
            $('.notice').remove();
            
            // Create prominent success notice with animation
            var $notice = $('<div class="notice notice-success" style="border-left: 4px solid #46b450; padding: 15px; margin: 15px 0; background: #fff; box-shadow: 0 2px 5px rgba(0,0,0,0.1);">' +
                '<div style="display: flex; align-items: center; gap: 10px;">' +
                    '<span class="dashicons dashicons-yes-alt" style="color: #46b450; font-size: 24px;"></span>' +
                    '<div>' +
                        '<p style="margin: 0; font-size: 16px; font-weight: 600; color: #333;">' + 
                            'Success! Template Applied' +
                        '</p>' +
                        '<p style="margin: 5px 0 0 0; color: #666;">' + message + '</p>' +
                        (createdCount > 0 ? '<p style="margin: 5px 0 0 0; font-weight: 500; color: #46b450;">' + 
                            '✓ Created ' + createdCount + ' new fields' +
                        '</p>' : '') +
                    '</div>' +
                '</div>' +
            '</div>');
            
            // Add to page with slide-down animation
            $('.wrap h1').after($notice);
            $notice.hide().slideDown(300);
            
            // Scroll to notice
            $('html, body').animate({
                scrollTop: $notice.offset().top - 20
            }, 300);
        },

        // Utility functions
        debounce: function(func, wait, immediate) {
            var timeout;
            return function() {
                var context = this, args = arguments;
                var later = function() {
                    timeout = null;
                    if (!immediate) func.apply(context, args);
                };
                var callNow = immediate && !timeout;
                clearTimeout(timeout);
                timeout = setTimeout(later, wait);
                if (callNow) func.apply(context, args);
            };
        },

        throttle: function(func, limit) {
            var inThrottle;
            return function() {
                var args = arguments;
                var context = this;
                if (!inThrottle) {
                    func.apply(context, args);
                    inThrottle = true;
                    setTimeout(function() { inThrottle = false; }, limit);
                }
            };
        }
    };

    // Enhanced Context Switcher
    window.B2BSKContextSwitcher = {
        init: function() {
            this.bindEvents();
            this.updateCounts();
        },

        bindEvents: function() {
            // Context filter clicks
            $(document).on('click', '.subsubsub a[data-context]', this.handleContextSwitch);
            
            // Context dropdown changes
            $(document).on('change', '.b2bsk-context-filter', this.handleContextChange);
        },

        handleContextSwitch: function(e) {
            var $link = $(this);
            var context = $link.data('context');
            
            // Update URL with context filter
            var url = new URL(window.location.href);
            if (context === 'all') {
                url.searchParams.delete('context');
            } else {
                url.searchParams.set('context', context);
            }
            
            window.location.href = url.toString();
        },

        handleContextChange: function() {
            var context = $(this).val();
            B2BSKContextSwitcher.handleContextSwitch.call($('<a data-context="' + context + '">')[0]);
        },

        updateCounts: function() {
            // Update context counts via AJAX
            $.post(b2bskCustomFields.ajaxUrl, {
                action: 'b2bsk_get_context_counts',
                nonce: b2bskFieldTemplates.nonce
            })
            .done(function(response) {
                if (response.success) {
                    $.each(response.data, function(context, count) {
                        $('.subsubsub .count[data-context="' + context + '"]').text('(' + count + ')');
                    });
                }
            });
        }
    };

    // Field Preview System
    window.B2BSKFieldPreview = {
        init: function() {
            this.bindEvents();
            this.updatePreview();
        },

        bindEvents: function() {
            $(document).on('change keyup', '.b2bsk-field-input', this.debounceUpdatePreview);
            $(document).on('b2bsk:field-preview-update', this.updatePreview);
        },

        debounceUpdatePreview: B2BSKCustomFields.debounce(function() {
            B2BSKFieldPreview.updatePreview();
        }, 300),

        updatePreview: function() {
            var $preview = $('.b2bsk-field-preview-content');
            if (!$preview.length) {
                return;
            }

            var fieldData = {
                type: $('#field_type').val(),
                label: $('#field_label').val(),
                placeholder: $('#field_placeholder').val(),
                required: $('#field_required').is(':checked'),
                choices: $('#field_choices').val()
            };

            // Generate preview HTML based on field data
            var previewHtml = B2BSKFieldPreview.generatePreviewHtml(fieldData);
            $preview.html(previewHtml);
        },

        generatePreviewHtml: function(fieldData) {
            var html = '';
            var labelHtml = '<label>' + (fieldData.label || 'Field Label') + 
                           (fieldData.required ? ' <span style="color: red;">*</span>' : '') + '</label>';

            switch (fieldData.type) {
                case 'text':
                case 'email':
                case 'tel':
                case 'url':
                case 'number':
                    html = labelHtml + '<br><input type="' + fieldData.type + '" placeholder="' + 
                           (fieldData.placeholder || '') + '" disabled>';
                    break;

                case 'textarea':
                    html = labelHtml + '<br><textarea placeholder="' + 
                           (fieldData.placeholder || '') + '" disabled></textarea>';
                    break;

                case 'select':
                    var options = fieldData.choices ? fieldData.choices.split('\n') : ['Option 1', 'Option 2'];
                    html = labelHtml + '<br><select disabled>';
                    html += '<option>Select an option...</option>';
                    options.forEach(function(option) {
                        if (option.trim()) {
                            html += '<option>' + option.trim() + '</option>';
                        }
                    });
                    html += '</select>';
                    break;

                case 'radio':
                    var options = fieldData.choices ? fieldData.choices.split('\n') : ['Option 1', 'Option 2'];
                    html = labelHtml + '<br>';
                    options.forEach(function(option, index) {
                        if (option.trim()) {
                            html += '<label><input type="radio" name="preview_radio" disabled> ' + 
                                   option.trim() + '</label><br>';
                        }
                    });
                    break;

                case 'checkboxes':
                    var options = fieldData.choices ? fieldData.choices.split('\n') : ['Option 1', 'Option 2'];
                    html = labelHtml + '<br>';
                    options.forEach(function(option, index) {
                        if (option.trim()) {
                            html += '<label><input type="checkbox" disabled> ' + 
                                   option.trim() + '</label><br>';
                        }
                    });
                    break;

                case 'file':
                    html = labelHtml + '<br><input type="file" disabled>';
                    break;

                case 'address_billing':
                case 'address_shipping':
                case 'address_company':
                    var addressType = fieldData.type.replace('address_', '');
                    html = labelHtml + '<br><div class="b2bsk-address-preview">';
                    html += '<div style="border: 1px solid #ddd; padding: 15px; border-radius: 4px; background: #fafafa;">';
                    html += '<h5>' + addressType.charAt(0).toUpperCase() + addressType.slice(1) + ' Address</h5>';
                    html += '<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px;">';
                    html += '<div><label>First Name</label><input type="text" disabled /></div>';
                    html += '<div><label>Last Name</label><input type="text" disabled /></div>';
                    html += '</div>';
                    html += '<div style="margin-bottom: 10px;">';
                    html += '<label>Company</label><input type="text" disabled />';
                    html += '</div>';
                    html += '<div style="margin-bottom: 10px;">';
                    html += '<label>Address Line 1</label><input type="text" disabled />';
                    html += '</div>';
                    html += '<div style="margin-bottom: 10px;">';
                    html += '<label>Address Line 2</label><input type="text" disabled />';
                    html += '</div>';
                    html += '<div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; margin-bottom: 10px;">';
                    html += '<div><label>City</label><input type="text" disabled /></div>';
                    html += '<div><label>State</label><select disabled><option>Select State</option></select></div>';
                    html += '<div><label>Postal Code</label><input type="text" disabled /></div>';
                    html += '</div>';
                    html += '<div><label>Country</label><select disabled><option>Select Country</option></select></div>';
                    html += '</div>';
                    html += '</div>';
                    break;

                default:
                    html = labelHtml + '<br><input type="text" placeholder="' + 
                           (fieldData.placeholder || '') + '" disabled>';
            }

            return html;
        }
    };

    // Initialize everything when document is ready
    $(document).ready(function() {
        // Only initialize on custom fields pages
        if (B2BSKCustomFields.isCustomFieldsPage()) {
            B2BSKCustomFields.init();
            B2BSKContextSwitcher.init();
            B2BSKFieldPreview.init();
        }
    });

    // Helper to check if we're on custom fields page
    B2BSKCustomFields.isCustomFieldsPage = function() {
        return window.location.href.indexOf('post_type=b2bsk_custom_field') !== -1 ||
               (window.post && window.post.post_type === 'b2bsk_custom_field');
    };

})(jQuery);
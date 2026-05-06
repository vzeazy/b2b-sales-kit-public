/**
 * Role-Field Mapping Interface JavaScript
 * 
 * Handles the interactive mapping interface
 */

(function($) {
    'use strict';

    /**
     * Field Mapper Controller
     */
    class B2BSKFieldMapper {
        constructor() {
            this.init();
        }

        /**
         * Initialize the field mapper
         */
        init() {
            this.bindEvents();
            this.updateStats();
            this.restoreGroupState();
            this.updateFilterStatus();
            this.updateGroupToggleStates();
        }

        /**
         * Bind event handlers
         */
        bindEvents() {
            // Save mappings
            $(document).on('click', '#save-mappings', this.handleSaveMappings.bind(this));
            
            // Bulk actions
            $(document).on('click', '#apply-bulk-action', this.handleBulkAction.bind(this));
            
            // Select all fields checkbox
            $(document).on('change', '#select-all-fields', this.handleSelectAllFields.bind(this));
            
            // Select all for role checkboxes
            $(document).on('change', '.select-all-role', this.handleSelectAllRole.bind(this));
            
            // Individual field selection
            $(document).on('change', '.select-field', this.handleFieldSelection.bind(this));
            
            // Visibility toggle switches
            $(document).on('change', '.visibility-checkbox', this.handleVisibilityToggle.bind(this));
            
            // Required buttons
            $(document).on('click', '.required-button:not(.disabled)', this.handleRequiredToggle.bind(this));
            
            // Hierarchical table group toggle buttons
            $(document).on('click', '.group-toggle-btn', this.handleHierarchicalGroupToggle.bind(this));
            
            // Group bulk toggle switches
            $(document).on('change', '.group-visibility-checkbox', this.handleGroupBulkToggle.bind(this));
            
            // Filter toolbar events
            $(document).on('input', '#field-search', this.handleSearch.bind(this));
            $(document).on('change', '#field-type-filter', this.handleFilter.bind(this));
            $(document).on('change', '#field-group-filter', this.handleFilter.bind(this));
            $(document).on('change', '#mapping-status-filter', this.handleFilter.bind(this));
            $(document).on('click', '#clear-filters', this.clearFilters.bind(this));
            $(document).on('click', '#expand-all-groups', this.expandAllGroups.bind(this));
            $(document).on('click', '#collapse-all-groups', this.collapseAllGroups.bind(this));
        }

        /**
         * Handle save mappings
         */
        handleSaveMappings(e) {
            e.preventDefault();
            
            // Create fallback configuration if localization failed
            let config;
            if (typeof b2bskFieldMapper !== 'undefined') {
                config = b2bskFieldMapper;
            } else {
                // Try to get from data attributes
                const $content = $('.b2bsk-field-mapping-content');
                config = {
                    ajaxurl: $content.data('ajax-url') || ajaxurl || '/wp-admin/admin-ajax.php',
                    nonce: $content.data('nonce') || 'fallback-nonce',
                    strings: {
                        saving: 'Saving...',
                        error: 'An error occurred while saving.',
                        saved: 'Mappings saved successfully!'
                    }
                };
            }
            
            console.log('Save mappings called with config:', config);
            
            const button = $(e.currentTarget);
            const originalText = button.text();
            
            // Show loading state
            button.prop('disabled', true)
                  .text(config.strings.saving)
                  .addClass('updating-message');
            
            $('.b2bsk-field-mapper').addClass('loading');
            
            // Collect all mappings
            const mappings = this.collectMappings();
            console.log('Collected mappings:', mappings);
            
            // Send AJAX request
            $.post(config.ajaxurl, {
                action: 'b2bsk_save_field_mappings',
                nonce: config.nonce,
                mappings: mappings
            })
            .done((response) => {
                console.log('AJAX response:', response);
                if (response && response.success) {
                    this.showMessage(response.data?.message || config.strings.saved, 'success');
                    this.updateStats();
                } else {
                    this.showMessage(response?.data?.message || config.strings.error, 'error');
                }
            })
            .fail((xhr, status, error) => {
                console.error('AJAX failed:', {xhr, status, error});
                this.showMessage(config.strings.error, 'error');
            })
            .always(() => {
                // Reset button state
                button.prop('disabled', false)
                      .text(originalText)
                      .removeClass('updating-message');
                
                $('.b2bsk-field-mapper').removeClass('loading');
            });
        }

        /**
         * Collect current mappings from the interface
         */
        collectMappings() {
            const mappings = {};
            const requiredMappings = {};
            
            // Collect visibility data from toggle switches
            $('.visibility-checkbox').each(function() {
                const $checkbox = $(this);
                const fieldId = $checkbox.data('field-id');
                const roleId = $checkbox.data('role-id');
                const isChecked = $checkbox.is(':checked');
                
                if (!mappings[fieldId]) {
                    mappings[fieldId] = [];
                }
                
                if (isChecked) {
                    mappings[fieldId].push(roleId);
                }
            });
            
            // Collect required data from buttons
            $('.required-button.active').each(function() {
                const $button = $(this);
                const fieldId = $button.data('field-id');
                const roleId = $button.data('role-id');
                
                if (!requiredMappings[fieldId]) {
                    requiredMappings[fieldId] = [];
                }
                
                requiredMappings[fieldId].push(roleId);
            });
            
            return {
                visibility: mappings,
                required: requiredMappings
            };
        }

        /**
         * Handle bulk actions
         */
        handleBulkAction(e) {
            e.preventDefault();
            
            const action = $('#bulk-field-action').val();
            const selectedFields = $('.select-field:checked').map(function() {
                return $(this).val();
            }).get();
            
            if (!action) {
                return;
            }
            
            if (selectedFields.length === 0) {
                alert(b2bskFieldMapper.strings?.noSelection || 'Please select fields first.');
                return;
            }
            
            if (!confirm(b2bskFieldMapper.strings?.confirmBulk || 'Apply this action to selected fields?')) {
                return;
            }
            
            // Apply bulk action
            $.post(b2bskFieldMapper.ajaxurl, {
                action: 'b2bsk_bulk_field_action',
                nonce: b2bskFieldMapper.nonce,
                bulk_action: action,
                field_ids: selectedFields
            })
            .done((response) => {
                if (response.success) {
                    this.showMessage(response.data.message, 'success');
                    this.applyBulkActionToUI(action, selectedFields);
                    this.updateStats();
                } else {
                    this.showMessage(response.data.message || b2bskFieldMapper.strings?.error || 'An error occurred while saving.', 'error');
                }
            })
            .fail(() => {
                this.showMessage(b2bskFieldMapper.strings?.error || 'An error occurred while saving.', 'error');
            });
            
            // Reset selection
            $('#bulk-field-action').val('');
            $('.select-field:checked').prop('checked', false);
        }

        /**
         * Apply bulk action to UI immediately
         */
        applyBulkActionToUI(action, fieldIds) {
            fieldIds.forEach(fieldId => {
                const mappingCheckboxes = $(`.field-role-mapping[data-field-id="${fieldId}"]`);
                
                switch (action) {
                    case 'assign_to_all':
                        mappingCheckboxes.prop('checked', true);
                        break;
                    case 'remove_from_all':
                        mappingCheckboxes.prop('checked', false);
                        break;
                }
            });
        }

        /**
         * Handle select all fields
         */
        handleSelectAllFields(e) {
            const isChecked = $(e.currentTarget).is(':checked');
            $('.select-field').prop('checked', isChecked);
        }

        /**
         * Handle select all for role
         */
        handleSelectAllRole(e) {
            const roleId = $(e.currentTarget).data('role-id');
            const isChecked = $(e.currentTarget).is(':checked');
            
            $(`.field-role-mapping[data-role-id="${roleId}"]`).prop('checked', isChecked);
            this.updateStats();
        }

        /**
         * Handle field selection
         */
        handleFieldSelection() {
            // Update select all checkbox state
            const totalFields = $('.select-field').length;
            const selectedFields = $('.select-field:checked').length;
            
            $('#select-all-fields').prop('indeterminate', selectedFields > 0 && selectedFields < totalFields);
            $('#select-all-fields').prop('checked', selectedFields === totalFields);
        }

        /**
         * Handle visibility toggle change
         */
        handleVisibilityToggle(e) {
            const $checkbox = $(e.currentTarget);
            const fieldId = $checkbox.data('field-id');
            const roleId = $checkbox.data('role-id');
            const isVisible = $checkbox.is(':checked');
            
            // Find the corresponding required button
            const $requiredButton = $(`.required-button[data-field-id="${fieldId}"][data-role-id="${roleId}"]`);
            
            if (isVisible) {
                // Field is now visible - enable required button
                $requiredButton.removeClass('disabled').prop('disabled', false);
                
                // Check if field should be required by default
                const isGlobalRequired = $requiredButton.data('global-required') === 'true';
                if (isGlobalRequired && !$requiredButton.hasClass('active')) {
                    // Auto-activate if globally required
                    $requiredButton.removeClass('inactive').addClass('active');
                    $requiredButton.attr('title', 'Required - click to make optional');
                }
            } else {
                // Field is not visible - disable and deactivate required button
                $requiredButton.addClass('disabled').prop('disabled', true);
                $requiredButton.removeClass('active').addClass('inactive');
                $requiredButton.attr('title', 'Enable field visibility first');
            }
            
            this.updateStats();
            this.updateGroupToggleStates();
            
            // Auto-save the change
            this.autoSaveMapping(fieldId, roleId, isVisible);
        }

        /**
         * Auto-save individual field mapping change
         */
        autoSaveMapping(fieldId, roleId, isVisible) {
            // Skip auto-save for bulk operations
            const $fieldCheckbox = $(`.visibility-checkbox[data-field-id="${fieldId}"][data-role-id="${roleId}"]`);
            if ($fieldCheckbox.data('bulk-operation')) {
                return;
            }
            
            // Create fallback configuration if localization failed
            let config;
            if (typeof b2bskFieldMapper !== 'undefined') {
                config = b2bskFieldMapper;
            } else {
                const $content = $('.b2bsk-field-mapping-content');
                config = {
                    ajaxurl: $content.data('ajax-url') || ajaxurl || '/wp-admin/admin-ajax.php',
                    nonce: $content.data('nonce') || 'fallback-nonce'
                };
            }

            // Get current visibility state of this field across all roles
            const currentVisibleRoles = [];
            $(`.visibility-checkbox[data-field-id="${fieldId}"]:checked`).each(function() {
                const roleId = $(this).data('role-id');
                // Handle both string 'b2c' and numeric role IDs
                if (roleId === 'b2c') {
                    currentVisibleRoles.push('b2c');
                } else {
                    currentVisibleRoles.push(parseInt(roleId));
                }
            });

            // Get current required state of this field across all roles
            const currentRequiredRoles = [];
            $(`.required-button[data-field-id="${fieldId}"].active`).each(function() {
                const roleId = $(this).data('role-id');
                // Handle both string 'b2c' and numeric role IDs
                if (roleId === 'b2c') {
                    currentRequiredRoles.push('b2c');
                } else {
                    currentRequiredRoles.push(parseInt(roleId));
                }
            });

            // Show subtle saving indicator
            this.showAutoSaveIndicator();

            $.post(config.ajaxurl, {
                action: 'b2bsk_save_field_mappings',
                nonce: config.nonce,
                mappings: {
                    visibility: {[fieldId]: currentVisibleRoles},
                    required: {[fieldId]: currentRequiredRoles}
                },
                auto_save: true
            })
            .done((response) => {
                if (response && response.success) {
                    this.hideAutoSaveIndicator();
                } else {
                    this.showMessage('Failed to save changes automatically', 'error');
                }
            })
            .fail((xhr, status, error) => {
                console.error('Auto-save failed:', {xhr, status, error});
                let errorMessage = 'Failed to save changes automatically';
                if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                    errorMessage += ': ' + xhr.responseJSON.data.message;
                } else if (xhr.responseText) {
                    console.error('Server response:', xhr.responseText);
                    errorMessage += ' (check console for details)';
                }
                this.showMessage(errorMessage, 'error');
            });
        }

        /**
         * Auto-save bulk field mapping changes (for group toggles)
         */
        autoSaveBulkMapping(fieldIds, roleId) {
            // Create fallback configuration if localization failed
            let config;
            if (typeof b2bskFieldMapper !== 'undefined') {
                config = b2bskFieldMapper;
            } else {
                const $content = $('.b2bsk-field-mapping-content');
                config = {
                    ajaxurl: $content.data('ajax-url') || ajaxurl || '/wp-admin/admin-ajax.php',
                    nonce: $content.data('nonce') || 'fallback-nonce'
                };
            }

            // Build mappings for all affected fields
            const mappings = {};
            fieldIds.forEach(fieldId => {
                const currentRoles = [];
                $(`.visibility-checkbox[data-field-id="${fieldId}"]:checked`).each(function() {
                    const roleId = $(this).data('role-id');
                    // Handle both string 'b2c' and numeric role IDs
                    if (roleId === 'b2c') {
                        currentRoles.push('b2c');
                    } else {
                        currentRoles.push(parseInt(roleId));
                    }
                });
                mappings[fieldId] = currentRoles;
            });

            // Show subtle saving indicator
            this.showAutoSaveIndicator();

            $.post(config.ajaxurl, {
                action: 'b2bsk_save_field_mappings',
                nonce: config.nonce,
                mappings: mappings,
                auto_save: true,
                bulk: true
            })
            .done((response) => {
                if (response && response.success) {
                    this.hideAutoSaveIndicator();
                } else {
                    this.showMessage('Failed to save bulk changes automatically', 'error');
                }
            })
            .fail((xhr, status, error) => {
                console.error('Bulk auto-save failed:', {xhr, status, error});
                let errorMessage = 'Failed to save bulk changes automatically';
                if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                    errorMessage += ': ' + xhr.responseJSON.data.message;
                } else if (xhr.responseText) {
                    console.error('Server response:', xhr.responseText);
                    errorMessage += ' (check console for details)';
                }
                this.showMessage(errorMessage, 'error');
            });
        }

        /**
         * Auto-save required field mapping change
         */
        autoSaveRequiredMapping(fieldId, roleId, isRequired) {
            // Skip auto-save for bulk operations
            const $requiredButton = $(`.required-button[data-field-id="${fieldId}"][data-role-id="${roleId}"]`);
            if ($requiredButton.data('bulk-operation')) {
                return;
            }
            
            // Create fallback configuration if localization failed
            let config;
            if (typeof b2bskFieldMapper !== 'undefined') {
                config = b2bskFieldMapper;
            } else {
                const $content = $('.b2bsk-field-mapping-content');
                config = {
                    ajaxurl: $content.data('ajax-url') || ajaxurl || '/wp-admin/admin-ajax.php',
                    nonce: $content.data('nonce') || 'fallback-nonce'
                };
            }

            // Get current required state of this field across all roles
            const currentRequiredRoles = [];
            $(`.required-button[data-field-id="${fieldId}"].active`).each(function() {
                const roleId = $(this).data('role-id');
                // Handle both string 'b2c' and numeric role IDs
                if (roleId === 'b2c') {
                    currentRequiredRoles.push('b2c');
                } else {
                    currentRequiredRoles.push(parseInt(roleId));
                }
            });

            // Get current visibility state for this field (needed for full mapping)
            const currentVisibleRoles = [];
            $(`.visibility-checkbox[data-field-id="${fieldId}"]:checked`).each(function() {
                const roleId = $(this).data('role-id');
                // Handle both string 'b2c' and numeric role IDs
                if (roleId === 'b2c') {
                    currentVisibleRoles.push('b2c');
                } else {
                    currentVisibleRoles.push(parseInt(roleId));
                }
            });

            // Show subtle saving indicator
            this.showAutoSaveIndicator();

            $.post(config.ajaxurl, {
                action: 'b2bsk_save_field_mappings',
                nonce: config.nonce,
                mappings: {
                    visibility: {[fieldId]: currentVisibleRoles},
                    required: {[fieldId]: currentRequiredRoles}
                },
                auto_save: true
            })
            .done((response) => {
                if (response && response.success) {
                    this.hideAutoSaveIndicator();
                } else {
                    this.showMessage('Failed to save required field change automatically', 'error');
                }
            })
            .fail((xhr, status, error) => {
                console.error('Auto-save required field failed:', {xhr, status, error});
                let errorMessage = 'Failed to save required field change automatically';
                if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                    errorMessage += ': ' + xhr.responseJSON.data.message;
                } else if (xhr.responseText) {
                    console.error('Server response:', xhr.responseText);
                    errorMessage += ' (check console for details)';
                }
                this.showMessage(errorMessage, 'error');
            });
        }

        /**
         * Update group toggle states based on their field states
         */
        updateGroupToggleStates() {
            $('.group-visibility-checkbox').each((index, checkbox) => {
                const $groupCheckbox = $(checkbox);
                const groupId = $groupCheckbox.data('group-id');
                const roleId = $groupCheckbox.data('role-id');
                
                // Get all field checkboxes for this group and role
                const $fieldCheckboxes = $(`.field-row[data-group-id="${groupId}"] .visibility-checkbox[data-role-id="${roleId}"]`);
                const $enabledFieldCheckboxes = $fieldCheckboxes.filter(':not(:disabled)');
                const $checkedFieldCheckboxes = $enabledFieldCheckboxes.filter(':checked');
                
                if ($enabledFieldCheckboxes.length === 0) {
                    // No enabled fields - disable group toggle
                    $groupCheckbox.prop('disabled', true);
                } else if ($checkedFieldCheckboxes.length === $enabledFieldCheckboxes.length) {
                    // All enabled fields are checked - check group toggle
                    $groupCheckbox.prop('checked', true).prop('disabled', false);
                } else if ($checkedFieldCheckboxes.length === 0) {
                    // No fields are checked - uncheck group toggle
                    $groupCheckbox.prop('checked', false).prop('disabled', false);
                } else {
                    // Some fields are checked - show indeterminate state
                    $groupCheckbox.prop('checked', false).prop('disabled', false);
                    // Add visual indicator for partial state
                    $groupCheckbox.closest('.group-visibility-toggle').addClass('partial-state');
                    return;
                }
                
                // Remove partial state class
                $groupCheckbox.closest('.group-visibility-toggle').removeClass('partial-state');
            });
        }

        /**
         * Show subtle auto-save indicator
         */
        showAutoSaveIndicator() {
            if (!$('.auto-save-indicator').length) {
                $('.b2bsk-field-mapper').prepend('<div class="auto-save-indicator">Saving...</div>');
            }
        }

        /**
         * Hide auto-save indicator
         */
        hideAutoSaveIndicator() {
            $('.auto-save-indicator').fadeOut(() => {
                $('.auto-save-indicator').remove();
            });
        }

        /**
         * Handle required button toggle
         */
        handleRequiredToggle(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const fieldId = $button.data('field-id');
            const roleId = $button.data('role-id');
            const isCurrentlyActive = $button.hasClass('active');
            
            if (isCurrentlyActive) {
                // Currently required - make it optional
                $button.removeClass('active').addClass('inactive');
                $button.attr('title', 'Optional - click to make required');
            } else {
                // Currently optional - make it required
                $button.removeClass('inactive').addClass('active');
                $button.attr('title', 'Required - click to make optional');
            }
            
            // Visual feedback animation
            $button.css('transform', 'scale(1.1)');
            setTimeout(() => {
                $button.css('transform', '');
            }, 150);
            
            this.updateStats();
            
            // Auto-save the required field change
            this.autoSaveRequiredMapping(fieldId, roleId, !isCurrentlyActive);
        }

        /**
         * Handle hierarchical table group toggle
         */
        handleHierarchicalGroupToggle(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const groupId = $button.data('group-id');
            const $indicator = $button.find('.toggle-indicator');
            const isExpanded = $button.attr('aria-expanded') === 'true';
            
            if (isExpanded) {
                // Collapse the group
                this.collapseGroup(groupId);
                $button.attr('aria-expanded', 'false');
                $indicator.removeClass('dashicons-arrow-down').addClass('dashicons-arrow-right');
            } else {
                // Expand the group
                this.expandGroup(groupId);
                $button.attr('aria-expanded', 'true');
                $indicator.removeClass('dashicons-arrow-right').addClass('dashicons-arrow-down');
            }
            
            // Save collapsed state to localStorage
            this.saveGroupState();
        }

        /**
         * Handle group bulk toggle switches
         */
        handleGroupBulkToggle(e) {
            const $checkbox = $(e.currentTarget);
            const groupId = $checkbox.data('group-id');
            const roleId = $checkbox.data('role-id');
            const isChecked = $checkbox.is(':checked');
            
            // Remove partial state class
            $checkbox.closest('.group-visibility-toggle').removeClass('partial-state');
            
            // Find all field rows for this group
            const $fieldRows = $(`.field-row[data-group-id="${groupId}"]`);
            const changedFields = [];
            
            $fieldRows.each((index, row) => {
                const $row = $(row);
                const fieldId = $row.data('field-id');
                const $fieldCheckbox = $row.find(`.visibility-checkbox[data-field-id="${fieldId}"][data-role-id="${roleId}"]`);
                
                if (!$fieldCheckbox.prop('disabled')) {
                    // Temporarily disable the auto-save for individual field changes
                    $fieldCheckbox.data('bulk-operation', true);
                    $fieldCheckbox.prop('checked', isChecked).trigger('change');
                    $fieldCheckbox.removeData('bulk-operation');
                    
                    // Track changed field for bulk auto-save
                    changedFields.push(fieldId);
                }
            });
            
            // Auto-save all changed fields in one operation
            if (changedFields.length > 0) {
                this.autoSaveBulkMapping(changedFields, roleId);
            }
            
            // Visual feedback on the toggle
            const $toggle = $checkbox.closest('.group-visibility-toggle');
            $toggle.css('transform', 'scale(1.1)');
            setTimeout(() => {
                $toggle.css('transform', '');
            }, 200);
        }

        /**
         * Collapse a group in hierarchical table
         */
        collapseGroup(groupId) {
            const $fieldRows = $(`.field-row[data-group-id="${groupId}"]`);
            $fieldRows.fadeOut(200);
        }

        /**
         * Expand a group in hierarchical table  
         */
        expandGroup(groupId) {
            const $fieldRows = $(`.field-row[data-group-id="${groupId}"]`);
            $fieldRows.fadeIn(200);
        }

        /**
         * Save hierarchical group states to localStorage
         */
        saveGroupState() {
            const states = {};
            $('.group-toggle-btn').each(function() {
                const groupId = $(this).data('group-id');
                const isExpanded = $(this).attr('aria-expanded') === 'true';
                states[groupId] = isExpanded;
            });
            
            localStorage.setItem('b2bsk_field_groups_state', JSON.stringify(states));
        }

        /**
         * Restore hierarchical group states from localStorage
         */
        restoreGroupState() {
            const savedStates = localStorage.getItem('b2bsk_field_groups_state');
            if (!savedStates) return;
            
            try {
                const states = JSON.parse(savedStates);
                $('.group-toggle-btn').each(function() {
                    const $button = $(this);
                    const groupId = $button.data('group-id');
                    const $indicator = $button.find('.toggle-indicator');
                    
                    if (states.hasOwnProperty(groupId) && states[groupId] === false) {
                        // Collapse this group (without animation on page load)
                        $(`.field-row[data-group-id="${groupId}"]`).hide();
                        $button.attr('aria-expanded', 'false');
                        $indicator.removeClass('dashicons-arrow-down').addClass('dashicons-arrow-right');
                    }
                });
            } catch (e) {
                console.warn('Could not restore field group states:', e);
            }
        }

        /**
         * Handle search input
         */
        handleSearch(e) {
            this.applyFilters();
        }

        /**
         * Handle filter dropdown changes
         */
        handleFilter(e) {
            this.applyFilters();
        }

        /**
         * Apply all active filters
         */
        applyFilters() {
            const searchTerm = $('#field-search').val().toLowerCase();
            const typeFilter = $('#field-type-filter').val();
            const groupFilter = $('#field-group-filter').val();
            const statusFilter = $('#mapping-status-filter').val();

            // Filter each field row
            $('.field-group-section').each((index, section) => {
                const $section = $(section);
                const sectionGroupId = $section.data('group-id');
                let visibleRowsCount = 0;

                $section.find('tbody tr').each((rowIndex, row) => {
                    const $row = $(row);
                    const fieldTitle = $row.find('.field-info strong').text().toLowerCase();
                    const fieldType = $row.find('.field-type').text().toLowerCase();
                    const fieldId = $row.data('field-id');

                    let showRow = true;

                    // Search filter
                    if (searchTerm && !fieldTitle.includes(searchTerm)) {
                        showRow = false;
                    }

                    // Type filter
                    if (typeFilter !== 'all' && fieldType !== typeFilter) {
                        showRow = false;
                    }

                    // Group filter
                    if (groupFilter !== 'all') {
                        if (groupFilter === 'ungrouped' && sectionGroupId !== 'ungrouped') {
                            showRow = false;
                        } else if (groupFilter !== 'ungrouped' && sectionGroupId !== groupFilter) {
                            showRow = false;
                        }
                    }

                    // Status filter
                    if (statusFilter !== 'all') {
                        const hasMappings = $row.find('.visibility-checkbox:checked').length > 0;
                        const hasRequired = $row.find('.required-button.active').length > 0;

                        if (statusFilter === 'mapped' && !hasMappings) {
                            showRow = false;
                        } else if (statusFilter === 'unmapped' && hasMappings) {
                            showRow = false;
                        } else if (statusFilter === 'required' && !hasRequired) {
                            showRow = false;
                        }
                    }

                    if (showRow) {
                        $row.show();
                        visibleRowsCount++;
                    } else {
                        $row.hide();
                    }
                });

                // Hide/show group sections based on visible rows
                if (visibleRowsCount > 0) {
                    $section.show();
                    // Update group field count
                    $section.find('.group-field-count').text(`(${visibleRowsCount} fields)`);
                } else {
                    $section.hide();
                }
            });

            this.updateFilterStatus();
        }

        /**
         * Clear all filters
         */
        clearFilters() {
            $('#field-search').val('');
            $('#field-type-filter').val('all');
            $('#field-group-filter').val('all');
            $('#mapping-status-filter').val('all');
            
            // Show all rows and sections
            $('.field-group-section').show();
            $('.field-group-section tbody tr').show();
            
            // Restore original field counts
            $('.field-group-section').each((index, section) => {
                const $section = $(section);
                const originalCount = $section.find('tbody tr').length;
                $section.find('.group-field-count').text(`(${originalCount} fields)`);
            });

            this.updateFilterStatus();
        }

        /**
         * Expand all field groups in hierarchical table
         */
        expandAllGroups() {
            $('.group-toggle-btn').each((index, button) => {
                const $button = $(button);
                const groupId = $button.data('group-id');
                const $indicator = $button.find('.toggle-indicator');

                if ($button.attr('aria-expanded') !== 'true') {
                    this.expandGroup(groupId);
                    $button.attr('aria-expanded', 'true');
                    $indicator.removeClass('dashicons-arrow-right').addClass('dashicons-arrow-down');
                }
            });

            this.saveGroupState();
        }

        /**
         * Collapse all field groups in hierarchical table
         */
        collapseAllGroups() {
            $('.group-toggle-btn').each((index, button) => {
                const $button = $(button);
                const groupId = $button.data('group-id');
                const $indicator = $button.find('.toggle-indicator');

                if ($button.attr('aria-expanded') === 'true') {
                    this.collapseGroup(groupId);
                    $button.attr('aria-expanded', 'false');
                    $indicator.removeClass('dashicons-arrow-down').addClass('dashicons-arrow-right');
                }
            });

            this.saveGroupState();
        }

        /**
         * Update filter status indicator
         */
        updateFilterStatus() {
            const hasActiveFilters = (
                $('#field-search').val() !== '' ||
                $('#field-type-filter').val() !== 'all' ||
                $('#field-group-filter').val() !== 'all' ||
                $('#mapping-status-filter').val() !== 'all'
            );

            if (hasActiveFilters) {
                $('.mapping-filter-toolbar').addClass('has-active-filters');
                $('#clear-filters').show();
            } else {
                $('.mapping-filter-toolbar').removeClass('has-active-filters');
                $('#clear-filters').hide();
            }
        }

        /**
         * Update mapping statistics
         */
        updateStats() {
            // Count total visible mappings (checked toggle switches)
            const totalMappings = $('.visibility-checkbox:checked').length;
            
            // Count unique field IDs that have no visible mappings
            const uniqueFieldIds = new Set();
            $('.visibility-checkbox').each(function() {
                uniqueFieldIds.add($(this).data('field-id'));
            });
            
            let unmappedFields = 0;
            uniqueFieldIds.forEach(fieldId => {
                const visibleMappings = $(`.visibility-checkbox[data-field-id="${fieldId}"]:checked`).length;
                if (visibleMappings === 0) {
                    unmappedFields++;
                }
            });
            
            // Update display (if stats elements exist)
            const $totalMappings = $('#total-mappings');
            const $unmappedFields = $('#unmapped-fields');
            
            if ($totalMappings.length) {
                $totalMappings.text(totalMappings);
            }
            if ($unmappedFields.length) {
                $unmappedFields.text(unmappedFields);
            }
        }

        /**
         * Show message to user
         */
        showMessage(message, type = 'info') {
            // Remove existing messages
            $('.b2bsk-mapper-message').remove();
            
            const messageClass = type === 'error' ? 'error' : 
                               type === 'warning' ? 'warning' : '';
            
            const messageHtml = `
                <div class="b2bsk-mapper-message ${messageClass}">
                    ${message}
                </div>
            `;
            
            $('.b2bsk-field-mapper').prepend(messageHtml);
            
            // Auto-remove success messages after 5 seconds
            if (type === 'success') {
                setTimeout(() => {
                    $('.b2bsk-mapper-message').fadeOut(() => {
                        $('.b2bsk-mapper-message').remove();
                    });
                }, 5000);
            }
        }
    }

    /**
     * Initialize when document is ready
     */
    $(document).ready(function() {
        // Debug: Check if localization is available
        console.log('Field mapper initializing...');
        console.log('b2bskFieldMapper object:', typeof b2bskFieldMapper !== 'undefined' ? b2bskFieldMapper : 'UNDEFINED');
        
        if ($('.b2bsk-field-mapper').length > 0) {
            console.log('Field mapper element found, initializing...');
            window.b2bskFieldMapperInstance = new B2BSKFieldMapper();
        } else {
            console.log('No field mapper element found on page');
        }
    });

})(jQuery);
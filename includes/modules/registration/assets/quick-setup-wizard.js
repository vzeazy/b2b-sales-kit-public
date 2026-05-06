/**
 * B2B Quick Setup Wizard JavaScript
 * 
 * Handles the multi-step wizard interface for B2B scenario creation
 */

(function($) {
    'use strict';

    /**
     * Quick Setup Wizard Controller
     */
    class B2BSKQuickSetupWizard {
        constructor() {
            this.wizard = $('.b2bsk-quick-setup-wizard');
            this.currentStep = 'choose';
            this.selectedTemplate = null;
            this.configuration = {};
            
            if (this.wizard.length > 0) {
                this.init();
            }
        }

        /**
         * Initialize wizard functionality
         */
        init() {
            this.bindEvents();
            this.initializeCurrentStep();
        }

        /**
         * Bind event handlers
         */
        bindEvents() {
            // Template selection
            $(document).on('click', '.select-template', this.handleTemplateSelection.bind(this));
            $(document).on('click', '.preview-template', this.handleTemplatePreview.bind(this));
            
            // Modal handlers
            $(document).on('click', '.modal-close', this.closeModal.bind(this));
            $(document).on('click', '.select-from-preview', this.selectFromPreview.bind(this));
            
            // Navigation
            $(document).on('click', '.wizard-back', this.handleStepBack.bind(this));
            $(document).on('click', '.wizard-continue', this.handleStepForward.bind(this));
            $(document).on('click', '#continue-to-review', this.continueToReview.bind(this));
            $(document).on('click', '#create-scenario', this.createScenario.bind(this));
            
            // Configuration form changes
            $(document).on('change', '#scenario-configuration-form input, #scenario-configuration-form select, #scenario-configuration-form textarea', this.updateConfiguration.bind(this));
            $(document).on('change', 'input[name="group_option"]', this.toggleGroupOptions.bind(this));
            
            // Progress step navigation
            $(document).on('click', '.progress-step.accessible', this.navigateToStep.bind(this));
        }

        /**
         * Initialize current step based on URL
         */
        initializeCurrentStep() {
            const urlParams = new URLSearchParams(window.location.search);
            this.currentStep = urlParams.get('step') || 'choose';
            this.selectedTemplate = urlParams.get('template');
            
            // Update progress indicator
            this.updateProgressIndicator();
            
            // Generate review content if on review step
            if (this.currentStep === 'review') {
                this.generateReviewContent();
            }
        }

        /**
         * Handle template selection
         */
        handleTemplateSelection(e) {
            e.preventDefault();
            
            const templateId = $(e.currentTarget).data('template');
            this.selectedTemplate = templateId;
            
            // Navigate to configuration step
            this.navigateToStep({target: {dataset: {step: 'configure'}}}, templateId);
        }

        /**
         * Handle template preview
         */
        handleTemplatePreview(e) {
            e.preventDefault();
            
            const templateId = $(e.currentTarget).data('template');
            const button = $(e.currentTarget);
            
            // Show loading state
            button.prop('disabled', true).text('Loading...');
            
            // Get template preview via AJAX
            $.post(this.wizard.data('ajax-url'), {
                action: 'b2bsk_wizard_get_template_preview',
                nonce: this.wizard.data('nonce'),
                template_id: templateId
            })
            .done((response) => {
                if (response.success) {
                    this.showTemplatePreview(templateId, response.data.title, response.data.html);
                } else {
                    this.showError(response.data?.message || 'Failed to load template preview');
                }
            })
            .fail(() => {
                this.showError('Failed to load template preview');
            })
            .always(() => {
                button.prop('disabled', false).text('Preview Details');
            });
        }

        /**
         * Show template preview modal
         */
        showTemplatePreview(templateId, title, html) {
            const modal = $('#template-preview-modal');
            
            modal.find('#preview-title').text(title);
            modal.find('#preview-content').html(html);
            modal.find('.select-from-preview').data('template', templateId);
            
            modal.show();
            
            // Focus trap and escape key
            modal.focus();
            $(document).on('keydown.modal', (e) => {
                if (e.keyCode === 27) { // Escape key
                    this.closeModal();
                }
            });
        }

        /**
         * Close preview modal
         */
        closeModal() {
            $('#template-preview-modal').hide();
            $(document).off('keydown.modal');
        }

        /**
         * Select template from preview modal
         */
        selectFromPreview(e) {
            const templateId = $(e.currentTarget).data('template');
            this.closeModal();
            this.selectedTemplate = templateId;
            this.navigateToStep({target: {dataset: {step: 'configure'}}}, templateId);
        }

        /**
         * Navigate to specific step
         */
        navigateToStep(e, templateId = null) {
            const step = e.target.dataset.step;
            
            if (!step) return;
            
            // Build URL parameters
            const params = new URLSearchParams();
            params.set('page', 'b2bsk-registration-roles');
            params.set('tab', 'quick-setup');
            params.set('step', step);
            
            if (templateId || this.selectedTemplate) {
                params.set('template', templateId || this.selectedTemplate);
            }
            
            // Navigate to new step
            const url = window.location.origin + window.location.pathname + '?' + params.toString();
            window.location.href = url;
        }

        /**
         * Handle step back navigation
         */
        handleStepBack(e) {
            e.preventDefault();
            
            const stepMap = {
                'configure': 'choose',
                'review': 'configure',
                'complete': 'review'
            };
            
            const previousStep = stepMap[this.currentStep];
            if (previousStep) {
                this.navigateToStep({target: {dataset: {step: previousStep}}});
            }
        }

        /**
         * Handle step forward navigation
         */
        handleStepForward(e) {
            e.preventDefault();
            
            const stepMap = {
                'choose': 'configure',
                'configure': 'review',
                'review': 'complete'
            };
            
            const nextStep = stepMap[this.currentStep];
            if (nextStep) {
                // Validate current step before proceeding
                this.validateStep(this.currentStep)
                    .then(() => {
                        this.navigateToStep({target: {dataset: {step: nextStep}}});
                    })
                    .catch((errors) => {
                        this.showValidationErrors(errors);
                    });
            }
        }

        /**
         * Continue to review step
         */
        continueToReview(e) {
            e.preventDefault();
            
            // Collect configuration
            this.collectConfiguration();
            
            // Validate configuration
            this.validateStep('configure')
                .then(() => {
                    // Store configuration in session storage for review
                    sessionStorage.setItem('b2bsk_wizard_config', JSON.stringify({
                        template: this.selectedTemplate,
                        configuration: this.configuration
                    }));
                    
                    this.navigateToStep({target: {dataset: {step: 'review'}}});
                })
                .catch((errors) => {
                    this.showValidationErrors(errors);
                });
        }

        /**
         * Create B2B scenario
         */
        createScenario(e) {
            e.preventDefault();
            
            const button = $(e.currentTarget);
            const originalText = button.text();
            
            // Show loading state
            button.prop('disabled', true)
                  .text('Creating Scenario...')
                  .addClass('updating-message');
            
            // Get stored configuration
            const stored = sessionStorage.getItem('b2bsk_wizard_config');
            const wizardData = stored ? JSON.parse(stored) : {};
            
            // Create scenario via AJAX
            $.post(this.wizard.data('ajax-url'), {
                action: 'b2bsk_wizard_create_scenario',
                nonce: this.wizard.data('nonce'),
                template_id: wizardData.template || this.selectedTemplate,
                configuration: wizardData.configuration || this.configuration
            })
            .done((response) => {
                if (response.success) {
                    this.showCompletionScreen(response.data.summary, response.data.created_items);
                    
                    // Clear stored configuration
                    sessionStorage.removeItem('b2bsk_wizard_config');
                } else {
                    this.showError(response.data?.message || 'Failed to create B2B scenario');
                }
            })
            .fail(() => {
                this.showError('Failed to create B2B scenario');
            })
            .always(() => {
                button.prop('disabled', false)
                      .text(originalText)
                      .removeClass('updating-message');
            });
        }

        /**
         * Show completion screen
         */
        showCompletionScreen(summary, createdItems) {
            // Navigate to completion step with URL update
            const completionUrl = new URL(window.location);
            completionUrl.searchParams.set('step', 'complete');
            completionUrl.searchParams.set('role_id', summary.role_id);
            
            // Update browser URL without reload
            history.pushState(null, '', completionUrl.toString());
            
            // Show the completion step
            this.currentStep = 'complete';
            
            // Hide all wizard steps and show completion
            $('.wizard-step').removeClass('active');
            $('#step-complete').addClass('active');
            
            // Update progress indicator
            this.updateProgressIndicator();
            
            const completionHtml = `
                <div class="scenario-completion">
                    <div class="completion-header">
                        <div class="success-icon">
                            <span class="dashicons dashicons-yes-alt"></span>
                        </div>
                        <h2>B2B Setup Complete!</h2>
                        <p class="success-message">${summary.success_message}</p>
                    </div>
                    
                    <div class="completion-summary">
                        <h3>What Was Created:</h3>
                        <ul class="created-items">
                            <li>
                                <span class="dashicons dashicons-admin-users"></span>
                                <strong>Registration Role:</strong> ${summary.template_title}
                            </li>
                            ${summary.group_created ? `
                                <li>
                                    <span class="dashicons dashicons-groups"></span>
                                    <strong>Customer Group:</strong> Auto-created and linked
                                </li>
                            ` : ''}
                            <li>
                                <span class="dashicons dashicons-forms"></span>
                                <strong>Custom Fields:</strong> ${summary.field_count} registration fields
                            </li>
                            ${summary.pricing_rules_count > 0 ? `
                                <li>
                                    <span class="dashicons dashicons-money-alt"></span>
                                    <strong>Pricing Rules:</strong> ${summary.pricing_rules_count} dynamic rules
                                </li>
                            ` : ''}
                        </ul>
                    </div>
                    
                    <div class="next-steps">
                        <h3>Next Steps:</h3>
                        <ul class="steps-list">
                            <li>Test the registration process</li>
                            <li>Customize email templates</li>
                            <li>Configure payment methods</li>
                            <li>Set up approval notifications</li>
                        </ul>
                    </div>
                    
                    <div class="completion-actions">
                        <div class="primary-actions">
                            <a href="post.php?post=${summary.role_id}&action=edit" class="button button-primary button-large">
                                <span class="dashicons dashicons-edit"></span>
                                Configure Role Settings
                            </a>
                            <a href="admin.php?page=b2bsk-field-mapper" class="button button-primary button-large">
                                <span class="dashicons dashicons-networking"></span>
                                Map Registration Fields
                            </a>
                        </div>
                        <div class="secondary-actions">
                            <a href="edit.php?post_type=b2bsk_reg_role" class="button button-secondary">
                                <span class="dashicons dashicons-admin-users"></span>
                                View All Registration Roles
                            </a>
                            <a href="admin.php?page=b2bsk-registration-roles&tab=quick-setup" class="button button-secondary">
                                <span class="dashicons dashicons-plus-alt2"></span>
                                Create Another Scenario
                            </a>
                        </div>
                    </div>
                </div>
            `;
            
            $('#completion-content').html(completionHtml);
        }

        /**
         * Generate review content from stored configuration
         */
        generateReviewContent() {
            // Get stored configuration
            const stored = sessionStorage.getItem('b2bsk_wizard_config');
            const wizardData = stored ? JSON.parse(stored) : {};
            
            if (!wizardData.template || !wizardData.configuration) {
                // If no stored data, try to get from current template
                if (this.selectedTemplate) {
                    this.getTemplateInfoForReview();
                    return;
                }
                
                $('#review-content').html(`
                    <div class="notice notice-warning">
                        <p>No configuration data found. Please go back and complete the configuration step.</p>
                    </div>
                `);
                return;
            }
            
            const config = wizardData.configuration;
            const templateId = wizardData.template;
            
            // Generate review HTML
            const reviewHtml = `
                <div class="review-sections">
                    <div class="review-section">
                        <h3>Basic Configuration</h3>
                        <div class="review-content">
                            <ul class="review-list">
                                <li><strong>Role Name:</strong> ${config.role_name || 'Not specified'}</li>
                                <li><strong>Role Description:</strong> ${config.role_description || 'Not specified'}</li>
                                <li><strong>Approval Type:</strong> ${this.formatApprovalType(config.approval_type)}</li>
                            </ul>
                        </div>
                    </div>
                    
                    ${this.generateCustomerGroupReview(config)}
                    ${this.generatePricingReview(config)}
                    ${this.generateFieldsReview(config)}
                    
                    <div class="review-section">
                        <h3>Next Steps After Creation</h3>
                        <div class="review-content">
                            <ul class="review-list">
                                <li>Registration role and custom fields will be created and mapped</li>
                                <li>Customer group will be auto-created and linked to the role</li>
                                <li>Pricing rules will be configured and activated</li>
                                <li>You can further customize settings after initial setup</li>
                            </ul>
                        </div>
                    </div>
                </div>
            `;
            
            $('#review-content').html(reviewHtml);
        }

        /**
         * Generate customer group review section
         */
        generateCustomerGroupReview(config) {
            if (config.group_option === 'none') {
                return `
                    <div class="review-section">
                        <h3>Customer Group</h3>
                        <div class="review-content">
                            <ul class="review-list">
                                <li>No customer group will be created (manual assignment)</li>
                            </ul>
                        </div>
                    </div>
                `;
            }
            
            if (config.group_option === 'existing') {
                return `
                    <div class="review-section">
                        <h3>Customer Group</h3>
                        <div class="review-content">
                            <ul class="review-list">
                                <li>Will use existing customer group (ID: ${config.existing_group_id || 'Not selected'})</li>
                            </ul>
                        </div>
                    </div>
                `;
            }
            
            return `
                <div class="review-section">
                    <h3>Customer Group</h3>
                    <div class="review-content">
                        <ul class="review-list">
                            <li><strong>Group Name:</strong> ${config.group_name || 'Default group name'}</li>
                            <li>New customer group will be created and auto-assigned to new users</li>
                        </ul>
                    </div>
                </div>
            `;
        }

        /**
         * Generate pricing review section
         */
        generatePricingReview(config) {
            let content = '<li>Base discount: ' + (config.discount_percentage || '10') + '%</li>';
            
            if (config.enable_volume_tiers === '1') {
                content += '<li>Volume tier pricing will be enabled</li>';
            }
            
            return `
                <div class="review-section">
                    <h3>Pricing Configuration</h3>
                    <div class="review-content">
                        <ul class="review-list">
                            ${content}
                        </ul>
                    </div>
                </div>
            `;
        }

        /**
         * Generate fields review section
         */
        generateFieldsReview(config) {
            const requiredFields = [];
            
            // Check which fields are required
            Object.keys(config).forEach(key => {
                if (key.startsWith('require_') && config[key] === '1') {
                    const fieldName = key.replace('require_', '').replace('_', ' ');
                    requiredFields.push(fieldName.charAt(0).toUpperCase() + fieldName.slice(1));
                }
            });
            
            let fieldsContent = '';
            if (requiredFields.length > 0) {
                fieldsContent = requiredFields.map(field => `<li>${field}</li>`).join('');
            } else {
                fieldsContent = '<li>Default template fields will be used</li>';
            }
            
            return `
                <div class="review-section">
                    <h3>Required Registration Fields</h3>
                    <div class="review-content">
                        <ul class="review-list">
                            ${fieldsContent}
                        </ul>
                    </div>
                </div>
            `;
        }

        /**
         * Format approval type for display
         */
        formatApprovalType(approvalType) {
            const types = {
                'auto': 'Auto-approve registrations',
                'manual': 'Manual approval required',
                'credit_check': 'Auto-approve with credit verification'
            };
            
            return types[approvalType] || approvalType || 'Manual approval';
        }

        /**
         * Get template info for review when no stored config
         */
        getTemplateInfoForReview() {
            $.post(this.wizard.data('ajax-url'), {
                action: 'b2bsk_wizard_get_template_preview',
                nonce: this.wizard.data('nonce'),
                template_id: this.selectedTemplate
            })
            .done((response) => {
                if (response.success) {
                    // Basic template info
                    $('#review-content').html(`
                        <div class="review-section">
                            <h3>Selected Template</h3>
                            <div class="review-content">
                                <ul class="review-list">
                                    <li><strong>Template:</strong> ${response.data.title}</li>
                                    <li>Please go back to configure your specific settings</li>
                                </ul>
                            </div>
                        </div>
                    `);
                }
            });
        }

        /**
         * Update configuration from form
         */
        updateConfiguration() {
            this.collectConfiguration();
        }

        /**
         * Collect configuration from form
         */
        collectConfiguration() {
            const form = $('#scenario-configuration-form');
            if (form.length === 0) return;
            
            const formData = form.serializeArray();
            this.configuration = {};
            
            formData.forEach(item => {
                if (item.name !== 'setup_nonce' && item.name !== '_wp_http_referer') {
                    this.configuration[item.name] = item.value;
                }
            });
            
            // Handle checkboxes separately (they don't appear in serializeArray if unchecked)
            form.find('input[type="checkbox"]').each((index, element) => {
                const $checkbox = $(element);
                this.configuration[$checkbox.attr('name')] = $checkbox.is(':checked') ? '1' : '0';
            });
        }

        /**
         * Toggle group options based on selection
         */
        toggleGroupOptions(e) {
            const value = $(e.currentTarget).val();
            const existingSelect = $('select[name="existing_group_id"]');
            const groupNameField = $('#group_name');
            
            switch (value) {
                case 'create':
                    existingSelect.prop('disabled', true);
                    groupNameField.prop('disabled', false);
                    $('.group-name-row').show();
                    break;
                case 'existing':
                    existingSelect.prop('disabled', false);
                    groupNameField.prop('disabled', true);
                    $('.group-name-row').hide();
                    break;
                case 'none':
                    existingSelect.prop('disabled', true);
                    groupNameField.prop('disabled', true);
                    $('.group-name-row').hide();
                    break;
            }
        }

        /**
         * Validate current step
         */
        validateStep(step) {
            return new Promise((resolve, reject) => {
                if (step === 'choose' && !this.selectedTemplate) {
                    reject(['Please select a scenario template']);
                    return;
                }
                
                if (step === 'configure') {
                    this.collectConfiguration();
                    
                    // Client-side validation
                    const errors = [];
                    
                    if (!this.configuration.role_name || this.configuration.role_name.trim() === '') {
                        errors.push('Role name is required');
                    }
                    
                    if (this.configuration.discount_percentage) {
                        const discount = parseInt(this.configuration.discount_percentage);
                        if (isNaN(discount) || discount < 0 || discount > 100) {
                            errors.push('Discount percentage must be between 0 and 100');
                        }
                    }
                    
                    if (errors.length > 0) {
                        reject(errors);
                        return;
                    }
                    
                    // Server-side validation
                    $.post(this.wizard.data('ajax-url'), {
                        action: 'b2bsk_wizard_validate_step',
                        nonce: this.wizard.data('nonce'),
                        step: step,
                        data: this.configuration
                    })
                    .done((response) => {
                        if (response.success) {
                            resolve();
                        } else {
                            reject(response.data?.errors || ['Validation failed']);
                        }
                    })
                    .fail(() => {
                        reject(['Validation request failed']);
                    });
                } else {
                    resolve();
                }
            });
        }

        /**
         * Show validation errors
         */
        showValidationErrors(errors) {
            // Remove existing error messages
            $('.validation-error').remove();
            
            if (Array.isArray(errors)) {
                const errorHtml = `
                    <div class="notice notice-error validation-error">
                        <p><strong>Please correct the following errors:</strong></p>
                        <ul>
                            ${errors.map(error => `<li>${error}</li>`).join('')}
                        </ul>
                    </div>
                `;
                $('.step-content').prepend(errorHtml);
            } else if (typeof errors === 'object') {
                // Field-specific errors
                Object.keys(errors).forEach(field => {
                    const fieldElement = $(`[name="${field}"]`);
                    if (fieldElement.length > 0) {
                        fieldElement.closest('td, .field-checkbox').append(
                            `<p class="validation-error error-text">${errors[field]}</p>`
                        );
                    }
                });
            }
            
            // Scroll to first error
            const firstError = $('.validation-error').first();
            if (firstError.length > 0) {
                $('html, body').animate({
                    scrollTop: firstError.offset().top - 100
                }, 500);
            }
        }

        /**
         * Show error message
         */
        showError(message) {
            const errorHtml = `
                <div class="notice notice-error">
                    <p><strong>Error:</strong> ${message}</p>
                </div>
            `;
            $('.step-content').prepend(errorHtml);
            
            $('html, body').animate({
                scrollTop: $('.step-content').offset().top - 100
            }, 500);
        }

        /**
         * Update progress indicator
         */
        updateProgressIndicator() {
            const steps = ['choose', 'configure', 'review', 'complete'];
            const currentIndex = steps.indexOf(this.currentStep);
            
            $('.progress-step').each(function(index) {
                const $step = $(this);
                const stepKey = $step.data('step');
                const stepIndex = steps.indexOf(stepKey);
                
                $step.removeClass('current completed accessible');
                
                if (stepIndex === currentIndex) {
                    $step.addClass('current accessible');
                } else if (stepIndex < currentIndex) {
                    $step.addClass('completed accessible');
                } else if (stepIndex <= currentIndex) {
                    $step.addClass('accessible');
                }
            });
        }
    }

    /**
     * Initialize wizard when DOM is ready
     */
    $(document).ready(function() {
        window.b2bskQuickSetupWizard = new B2BSKQuickSetupWizard();
    });

})(jQuery);
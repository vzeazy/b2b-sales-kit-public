/**
 * Bulk Actions JavaScript
 * 
 * Handles advanced bulk actions for custom fields list table
 *
 * @package B2BSalesKit
 * @subpackage Modules\CustomFields\Assets
 */

(function($) {
    'use strict';

    /**
     * Bulk Actions Manager Class
     */
    class BulkActionsManager {
        constructor() {
            this.bulkSelector = '#bulk-action-selector-top, #bulk-action-selector-bottom';
            this.checkboxes = 'input[name="field[]"]';
            this.selectAllCheckbox = '#cb-select-all-1, #cb-select-all-2';
            this.actionButton = '#doaction, #doaction2';
            
            this.init();
        }

        /**
         * Initialize bulk actions manager
         */
        init() {
            this.bindEvents();
            this.enhanceBulkActionsInterface();
        }

        /**
         * Bind event handlers
         */
        bindEvents() {
            // Intercept bulk action form submission
            $(document).on('click', this.actionButton, (e) => {
                const selectedAction = $(e.target).siblings('select').val();
                if (this.isCustomBulkAction(selectedAction)) {
                    e.preventDefault();
                    this.handleCustomBulkAction(selectedAction);
                }
            });

            // Handle select all functionality
            $(document).on('change', this.selectAllCheckbox, (e) => {
                $(this.checkboxes).prop('checked', e.target.checked);
                this.updateBulkActionState();
            });

            // Handle individual checkbox changes
            $(document).on('change', this.checkboxes, () => {
                this.updateBulkActionState();
                this.updateSelectAllState();
            });

            // Handle bulk action dropdown changes
            $(document).on('change', this.bulkSelector, (e) => {
                this.handleBulkActionChange($(e.target));
            });
        }

        /**
         * Check if the action is a custom bulk action
         * 
         * @param {string} action Action name
         * @return {boolean} Is custom action
         */
        isCustomBulkAction(action) {
            const customActions = [
                'bulk-assign-group',
                'bulk-change-context',
                'bulk-export'
            ];
            return customActions.includes(action);
        }

        /**
         * Handle custom bulk actions
         * 
         * @param {string} action Action name
         */
        handleCustomBulkAction(action) {
            const selectedFields = this.getSelectedFields();
            
            if (selectedFields.length === 0) {
                alert(b2bskBulkActions.strings.noFieldsSelected);
                return;
            }

            switch (action) {
                case 'bulk-assign-group':
                    this.showGroupAssignmentModal(selectedFields);
                    break;
                    
                case 'bulk-change-context':
                    this.showContextChangeModal(selectedFields);
                    break;
                    
                case 'bulk-export':
                    this.handleBulkExport(selectedFields);
                    break;
            }
        }

        /**
         * Get selected field IDs
         * 
         * @return {Array} Array of field IDs
         */
        getSelectedFields() {
            const selected = [];
            $(this.checkboxes + ':checked').each(function() {
                selected.push(parseInt($(this).val()));
            });
            return selected;
        }

        /**
         * Show group assignment modal
         * 
         * @param {Array} fieldIds Selected field IDs
         */
        showGroupAssignmentModal(fieldIds) {
            // First, get available groups via AJAX
            this.showLoadingOverlay();
            
            $.post(b2bskBulkActions.ajaxUrl, {
                action: 'b2bsk_get_bulk_group_options',
                nonce: b2bskBulkActions.nonce
            })
            .done((response) => {
                this.hideLoadingOverlay();
                
                if (response.success) {
                    this.renderGroupAssignmentModal(fieldIds, response.data);
                } else {
                    alert(b2bskBulkActions.strings.error);
                }
            })
            .fail(() => {
                this.hideLoadingOverlay();
                alert(b2bskBulkActions.strings.error);
            });
        }

        /**
         * Render group assignment modal
         * 
         * @param {Array} fieldIds Selected field IDs
         * @param {Array} groups Available groups
         */
        renderGroupAssignmentModal(fieldIds, groups) {
            const modal = this.createModal('bulk-group-assignment', 'Assign Fields to Group');
            
            let groupOptions = '<option value="">' + b2bskBulkActions.strings.selectGroup + '</option>';
            groups.forEach(group => {
                groupOptions += `<option value="${group.id}">${group.name} (${group.count} fields)</option>`;
            });

            const content = `
                <div class="b2bsk-modal-content">
                    <p>Assign ${fieldIds.length} selected field(s) to a group:</p>
                    <div class="b2bsk-form-field">
                        <label for="bulk-group-select">Select Group:</label>
                        <select id="bulk-group-select" class="widefat">${groupOptions}</select>
                    </div>
                    <div class="b2bsk-modal-actions">
                        <button type="button" class="button button-primary" id="confirm-group-assignment">
                            Assign to Group
                        </button>
                        <button type="button" class="button" id="cancel-group-assignment">
                            Cancel
                        </button>
                    </div>
                </div>
            `;

            modal.find('.b2bsk-modal-body').html(content);
            this.showModal(modal);

            // Bind modal events
            $('#confirm-group-assignment').on('click', () => {
                const groupId = $('#bulk-group-select').val();
                if (!groupId) {
                    alert(b2bskBulkActions.strings.selectGroup);
                    return;
                }
                this.executeBulkGroupAssignment(fieldIds, groupId);
                this.hideModal(modal);
            });

            $('#cancel-group-assignment').on('click', () => {
                this.hideModal(modal);
            });
        }

        /**
         * Execute bulk group assignment
         * 
         * @param {Array} fieldIds Field IDs
         * @param {number} groupId Group ID
         */
        executeBulkGroupAssignment(fieldIds, groupId) {
            this.showLoadingOverlay();
            
            $.post(b2bskBulkActions.ajaxUrl, {
                action: 'b2bsk_bulk_assign_group',
                nonce: b2bskBulkActions.nonce,
                field_ids: fieldIds,
                group_id: groupId
            })
            .done((response) => {
                this.hideLoadingOverlay();
                
                if (response.success) {
                    this.showSuccessMessage(response.data.message);
                    this.refreshPage();
                } else {
                    alert(response.data.message || b2bskBulkActions.strings.error);
                }
            })
            .fail(() => {
                this.hideLoadingOverlay();
                alert(b2bskBulkActions.strings.error);
            });
        }

        /**
         * Show context change modal
         * 
         * @param {Array} fieldIds Selected field IDs
         */
        showContextChangeModal(fieldIds) {
            const modal = this.createModal('bulk-context-change', 'Change Field Context');
            
            const contextOptions = `
                <option value="">Select Context</option>
                <option value="registration">Registration</option>
                <option value="checkout">Checkout</option>
                <option value="quote">Quote Request</option>
            `;

            const content = `
                <div class="b2bsk-modal-content">
                    <p>Change context for ${fieldIds.length} selected field(s):</p>
                    <div class="b2bsk-form-field">
                        <label for="bulk-context-select">New Context:</label>
                        <select id="bulk-context-select" class="widefat">${contextOptions}</select>
                    </div>
                    <div class="b2bsk-modal-actions">
                        <button type="button" class="button button-primary" id="confirm-context-change">
                            Change Context
                        </button>
                        <button type="button" class="button" id="cancel-context-change">
                            Cancel
                        </button>
                    </div>
                </div>
            `;

            modal.find('.b2bsk-modal-body').html(content);
            this.showModal(modal);

            // Bind modal events
            $('#confirm-context-change').on('click', () => {
                const context = $('#bulk-context-select').val();
                if (!context) {
                    alert(b2bskBulkActions.strings.selectContext);
                    return;
                }
                this.executeBulkContextChange(fieldIds, context);
                this.hideModal(modal);
            });

            $('#cancel-context-change').on('click', () => {
                this.hideModal(modal);
            });
        }

        /**
         * Execute bulk context change
         * 
         * @param {Array} fieldIds Field IDs
         * @param {string} context New context
         */
        executeBulkContextChange(fieldIds, context) {
            this.showLoadingOverlay();
            
            $.post(b2bskBulkActions.ajaxUrl, {
                action: 'b2bsk_bulk_change_context',
                nonce: b2bskBulkActions.nonce,
                field_ids: fieldIds,
                context: context
            })
            .done((response) => {
                this.hideLoadingOverlay();
                
                if (response.success) {
                    this.showSuccessMessage(response.data.message);
                    this.refreshPage();
                } else {
                    alert(response.data.message || b2bskBulkActions.strings.error);
                }
            })
            .fail(() => {
                this.hideLoadingOverlay();
                alert(b2bskBulkActions.strings.error);
            });
        }

        /**
         * Handle bulk export
         * 
         * @param {Array} fieldIds Selected field IDs
         */
        handleBulkExport(fieldIds) {
            if (!confirm(b2bskBulkActions.strings.confirmExport)) {
                return;
            }

            this.showLoadingOverlay();
            
            $.post(b2bskBulkActions.ajaxUrl, {
                action: 'b2bsk_bulk_export_csv',
                nonce: b2bskBulkActions.nonce,
                field_ids: fieldIds
            })
            .done((response) => {
                this.hideLoadingOverlay();
                
                if (response.success) {
                    this.downloadCSV(response.data.csv_data, response.data.filename);
                    this.showSuccessMessage(`Exported ${response.data.count} fields to CSV`);
                } else {
                    alert(response.data.message || b2bskBulkActions.strings.error);
                }
            })
            .fail(() => {
                this.hideLoadingOverlay();
                alert(b2bskBulkActions.strings.error);
            });
        }

        /**
         * Download CSV data as file
         * 
         * @param {string} csvData CSV content
         * @param {string} filename Filename
         */
        downloadCSV(csvData, filename) {
            const blob = new Blob([csvData], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            
            if (link.download !== undefined) {
                const url = URL.createObjectURL(blob);
                link.setAttribute('href', url);
                link.setAttribute('download', filename);
                link.style.visibility = 'hidden';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            }
        }

        /**
         * Create modal element
         * 
         * @param {string} id Modal ID
         * @param {string} title Modal title
         * @return {jQuery} Modal element
         */
        createModal(id, title) {
            const modal = $(`
                <div id="${id}" class="b2bsk-modal">
                    <div class="b2bsk-modal-backdrop"></div>
                    <div class="b2bsk-modal-dialog">
                        <div class="b2bsk-modal-header">
                            <h3>${title}</h3>
                            <button type="button" class="b2bsk-modal-close">&times;</button>
                        </div>
                        <div class="b2bsk-modal-body"></div>
                    </div>
                </div>
            `);

            modal.find('.b2bsk-modal-close, .b2bsk-modal-backdrop').on('click', () => {
                this.hideModal(modal);
            });

            return modal;
        }

        /**
         * Show modal
         * 
         * @param {jQuery} modal Modal element
         */
        showModal(modal) {
            $('body').append(modal);
            modal.addClass('active');
            $('body').addClass('b2bsk-modal-open');
        }

        /**
         * Hide modal
         * 
         * @param {jQuery} modal Modal element
         */
        hideModal(modal) {
            modal.removeClass('active');
            $('body').removeClass('b2bsk-modal-open');
            setTimeout(() => {
                modal.remove();
            }, 300);
        }

        /**
         * Show loading overlay
         */
        showLoadingOverlay() {
            if ($('.b2bsk-loading-overlay').length === 0) {
                const overlay = $(`
                    <div class="b2bsk-loading-overlay">
                        <div class="b2bsk-spinner"></div>
                        <div class="b2bsk-loading-text">${b2bskBulkActions.strings.processing}</div>
                    </div>
                `);
                $('body').append(overlay);
            }
        }

        /**
         * Hide loading overlay
         */
        hideLoadingOverlay() {
            $('.b2bsk-loading-overlay').remove();
        }

        /**
         * Show success message
         * 
         * @param {string} message Success message
         */
        showSuccessMessage(message) {
            const notice = $(`
                <div class="notice notice-success is-dismissible b2bsk-bulk-notice">
                    <p>${message}</p>
                </div>
            `);
            
            $('.wp-header-end').after(notice);
            
            setTimeout(() => {
                notice.fadeOut(() => notice.remove());
            }, 5000);
        }

        /**
         * Update bulk action state based on selections
         */
        updateBulkActionState() {
            const selectedCount = $(this.checkboxes + ':checked').length;
            const bulkSelectors = $(this.bulkSelector);
            
            if (selectedCount === 0) {
                bulkSelectors.prop('disabled', true);
                $(this.actionButton).prop('disabled', true);
            } else {
                bulkSelectors.prop('disabled', false);
                $(this.actionButton).prop('disabled', false);
            }
        }

        /**
         * Update select all checkbox state
         */
        updateSelectAllState() {
            const totalCheckboxes = $(this.checkboxes).length;
            const checkedCheckboxes = $(this.checkboxes + ':checked').length;
            const selectAllCheckboxes = $(this.selectAllCheckbox);
            
            if (checkedCheckboxes === 0) {
                selectAllCheckboxes.prop('checked', false).prop('indeterminate', false);
            } else if (checkedCheckboxes === totalCheckboxes) {
                selectAllCheckboxes.prop('checked', true).prop('indeterminate', false);
            } else {
                selectAllCheckboxes.prop('checked', false).prop('indeterminate', true);
            }
        }

        /**
         * Handle bulk action dropdown change
         * 
         * @param {jQuery} dropdown Dropdown element
         */
        handleBulkActionChange(dropdown) {
            const selectedAction = dropdown.val();
            const actionButton = dropdown.siblings(this.actionButton.replace('#', ''));
            
            if (selectedAction && selectedAction !== '-1') {
                actionButton.prop('disabled', false);
            } else {
                actionButton.prop('disabled', true);
            }
        }

        /**
         * Enhance bulk actions interface
         */
        enhanceBulkActionsInterface() {
            // Add CSS for modals and loading states
            this.injectBulkActionsCSS();
            
            // Initial state update
            this.updateBulkActionState();
            this.updateSelectAllState();
        }

        /**
         * Inject CSS for bulk actions
         */
        injectBulkActionsCSS() {
            const css = `
                <style>
                .b2bsk-modal {
                    display: none;
                    position: fixed;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 100%;
                    z-index: 160000;
                }

                .b2bsk-modal.active {
                    display: block;
                }

                .b2bsk-modal-backdrop {
                    position: absolute;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 100%;
                    background: rgba(0, 0, 0, 0.5);
                }

                .b2bsk-modal-dialog {
                    position: relative;
                    top: 50%;
                    left: 50%;
                    transform: translate(-50%, -50%);
                    background: #fff;
                    min-width: 400px;
                    max-width: 600px;
                    border-radius: 4px;
                    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
                }

                .b2bsk-modal-header {
                    padding: 20px;
                    border-bottom: 1px solid #ddd;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                }

                .b2bsk-modal-header h3 {
                    margin: 0;
                    font-size: 18px;
                }

                .b2bsk-modal-close {
                    background: none;
                    border: none;
                    font-size: 24px;
                    cursor: pointer;
                    padding: 0;
                    width: 30px;
                    height: 30px;
                }

                .b2bsk-modal-body {
                    padding: 20px;
                }

                .b2bsk-form-field {
                    margin-bottom: 15px;
                }

                .b2bsk-form-field label {
                    display: block;
                    margin-bottom: 5px;
                    font-weight: 600;
                }

                .b2bsk-modal-actions {
                    padding-top: 20px;
                    text-align: right;
                }

                .b2bsk-modal-actions .button {
                    margin-left: 10px;
                }

                .b2bsk-loading-overlay {
                    position: fixed;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 100%;
                    background: rgba(255, 255, 255, 0.8);
                    display: flex;
                    flex-direction: column;
                    justify-content: center;
                    align-items: center;
                    z-index: 170000;
                }

                .b2bsk-spinner {
                    width: 40px;
                    height: 40px;
                    border: 4px solid #ddd;
                    border-top: 4px solid #0073aa;
                    border-radius: 50%;
                    animation: b2bsk-spin 1s linear infinite;
                    margin-bottom: 15px;
                }

                .b2bsk-loading-text {
                    font-size: 16px;
                    color: #666;
                }

                @keyframes b2bsk-spin {
                    0% { transform: rotate(0deg); }
                    100% { transform: rotate(360deg); }
                }

                .b2bsk-bulk-notice {
                    margin-top: 10px;
                }

                body.b2bsk-modal-open {
                    overflow: hidden;
                }
                </style>
            `;
            
            $('head').append(css);
        }

        /**
         * Refresh the current page
         */
        refreshPage() {
            window.location.reload();
        }
    }

    /**
     * Initialize when document is ready
     */
    $(document).ready(() => {
        // Only initialize on the custom fields list page
        if ($('body').hasClass('edit-php') && 
            new URLSearchParams(window.location.search).get('post_type') === 'b2bsk_custom_field') {
            
            new BulkActionsManager();
        }
    });

})(jQuery);
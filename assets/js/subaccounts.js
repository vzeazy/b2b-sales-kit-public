/**
 * B2B Sales Kit Subaccounts Management
 *
 * Handles frontend functionality for subaccount management including
 * modal dialogs, AJAX operations, and user interactions.
 */

(function($) {
    'use strict';

    var B2BSK_Subaccounts = {
        
        /**
         * Initialize subaccounts functionality
         */
        init: function() {
            this.bindEvents();
            this.initModal();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Add new subaccount button
            $(document).on('click', '#add-subaccount-btn', this.showAddModal);
            
            // Edit subaccount button
            $(document).on('click', '.edit-subaccount', this.showEditModal);
            
            // Delete subaccount button
            $(document).on('click', '.delete-subaccount', this.deleteSubaccount);
            
            // Login as subaccount button
            $(document).on('click', '.login-as-subaccount', this.loginAsSubaccount);
            
            // Modal controls
            $(document).on('click', '.b2bsk-modal-close, #cancel-subaccount', this.hideModal);
            $(document).on('click', '#save-subaccount', this.saveSubaccount);
            
            // Switch back functionality
            $(document).on('click', '#b2bsk-switch-back-btn', this.switchBack);

            // Parent enrollment functionality
            $(document).on('submit', '#b2bsk-enrollment-form', this.createEnrollment);
            $(document).on('click', '.b2bsk-revoke-enrollment', this.revokeEnrollment);
            $(document).on('click', '.b2bsk-approve-child, .b2bsk-reject-child', this.updateChildApproval);
            
            // Close modal when clicking outside
            $(document).on('click', '#subaccount-modal', function(e) {
                if (e.target === this) {
                    B2BSK_Subaccounts.hideModal();
                }
            });
        },

        /**
         * Initialize modal
         */
        initModal: function() {
            // Create modal if it doesn't exist
            if ($('#subaccount-modal').length === 0) {
                // Modal is created in PHP, so this is just a safety check
            }
        },

        /**
         * Show add subaccount modal
         */
        showAddModal: function(e) {
            e.preventDefault();
            
            $('#modal-title').text(b2bsk_subaccounts.strings.add_subaccount || 'Add New Subaccount');
            $('#subaccount-form')[0].reset();
            $('#subaccount-id').val('');
            $('#subaccount-modal').show();
        },

        /**
         * Show edit subaccount modal
         */
        showEditModal: function(e) {
            e.preventDefault();
            
            var subaccountId = $(this).data('subaccount-id');
            var $row = $(this).closest('tr');
            
            // Extract data from table row
            var name = $row.find('td:first').text().trim();
            var email = $row.find('td:nth-child(2)').text().trim();
            var jobTitle = $row.find('td:nth-child(3)').text().trim();
            
            // Parse name
            var nameParts = name.split(' ');
            var firstName = nameParts[0] || '';
            var lastName = nameParts.slice(1).join(' ') || '';
            
            // Populate form
            $('#modal-title').text(b2bsk_subaccounts.strings.edit_subaccount || 'Edit Subaccount');
            $('#subaccount-id').val(subaccountId);
            $('#subaccount-email').val(email);
            $('#subaccount-first-name').val(firstName);
            $('#subaccount-last-name').val(lastName);
            $('#subaccount-job-title').val(jobTitle);
            
            // Password not required for editing
            $('#subaccount-password').removeAttr('required');
            
            $('#subaccount-modal').show();
        },

        /**
         * Hide modal
         */
        hideModal: function() {
            $('#subaccount-modal').hide();
            $('#subaccount-form')[0].reset();
            $('#subaccount-password').attr('required', 'required');
        },

        /**
         * Save subaccount (create or update)
         */
        saveSubaccount: function(e) {
            e.preventDefault();
            
            var $form = $('#subaccount-form');
            var formData = new FormData($form[0]);
            var isEdit = $('#subaccount-id').val() !== '';
            
            // Add AJAX parameters
            formData.append('action', isEdit ? 'b2b_sales_kit_update_subaccount' : 'b2b_sales_kit_create_subaccount');
            formData.append('nonce', b2bsk_subaccounts.nonce);
            
            // Collect permissions
            var permissions = {};
            $('input[name^="permissions["]:checked').each(function() {
                var permissionName = $(this).attr('name').match(/permissions\[([^\]]+)\]/)[1];
                permissions[permissionName] = $(this).val();
            });
            
            // Add permissions to form data
            $.each(permissions, function(key, value) {
                formData.append('permissions[' + key + ']', value);
            });
            
            // Show loading state
            var $saveBtn = $('#save-subaccount');
            var originalText = $saveBtn.text();
            $saveBtn.text(b2bsk_subaccounts.strings.loading || 'Saving...').prop('disabled', true);
            
            $.ajax({
                url: b2bsk_subaccounts.ajax_url,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    if (response.success) {
                        // Reload page to show updated data
                        location.reload();
                    } else {
                        alert(response.data || b2bsk_subaccounts.strings.error);
                    }
                },
                error: function() {
                    alert(b2bsk_subaccounts.strings.error || 'An error occurred. Please try again.');
                },
                complete: function() {
                    $saveBtn.text(originalText).prop('disabled', false);
                }
            });
        },

        /**
         * Delete subaccount
         */
        deleteSubaccount: function(e) {
            e.preventDefault();
            
            if (!confirm(b2bsk_subaccounts.strings.confirm_delete || 'Are you sure you want to delete this subaccount?')) {
                return;
            }
            
            var subaccountId = $(this).data('subaccount-id');
            var $row = $(this).closest('tr');
            
            $.ajax({
                url: b2bsk_subaccounts.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_delete_subaccount',
                    subaccount_id: subaccountId,
                    nonce: b2bsk_subaccounts.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $row.fadeOut(function() {
                            $(this).remove();
                            
                            // Check if table is empty
                            if ($('.b2bsk-subaccounts-table tbody tr').length === 0) {
                                location.reload();
                            }
                        });
                    } else {
                        alert(response.data || b2bsk_subaccounts.strings.error);
                    }
                },
                error: function() {
                    alert(b2bsk_subaccounts.strings.error || 'An error occurred. Please try again.');
                }
            });
        },

        /**
         * Login as subaccount
         */
        loginAsSubaccount: function(e) {
            e.preventDefault();
            
            var subaccountId = $(this).data('subaccount-id');
            
            $.ajax({
                url: b2bsk_subaccounts.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_login_subaccount',
                    subaccount_id: subaccountId,
                    nonce: b2bsk_subaccounts.nonce
                },
                success: function(response) {
                    if (response.success) {
                        if (response.data.redirect) {
                            window.location.href = response.data.redirect;
                        } else {
                            location.reload();
                        }
                    } else {
                        alert(response.data || b2bsk_subaccounts.strings.error);
                    }
                },
                error: function() {
                    alert(b2bsk_subaccounts.strings.error || 'An error occurred. Please try again.');
                }
            });
        },

        /**
         * Create a parent-scoped enrollment link.
         */
        createEnrollment: function(e) {
            e.preventDefault();

            var $form = $(this);
            var $result = $form.find('.b2bsk-enrollment-result');
            var $button = $form.find('button[type="submit"]');
            var originalText = $button.text();
            var data = $form.serializeArray();
            data.push({ name: 'action', value: 'b2bsk_create_enrollment' });
            data.push({ name: 'nonce', value: b2bsk_subaccounts.nonce });

            $button.prop('disabled', true).text(b2bsk_subaccounts.strings.loading || 'Creating...');
            $result.removeClass('error success').text('');

            $.ajax({
                url: b2bsk_subaccounts.ajax_url,
                type: 'POST',
                data: data,
                success: function(response) {
                    if (response.success) {
                        $result.addClass('success').html('<strong>' + (response.data.message || 'Created') + '</strong><br><input type="text" readonly class="b2bsk-enrollment-created-url" value="' + $('<div>').text(response.data.url).html() + '">');
                        $form[0].reset();
                    } else {
                        $result.addClass('error').text((response.data && response.data.message) || response.data || b2bsk_subaccounts.strings.error);
                    }
                },
                error: function(xhr) {
                    var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
                    $result.addClass('error').text(message || b2bsk_subaccounts.strings.error || 'An error occurred.');
                },
                complete: function() {
                    $button.prop('disabled', false).text(originalText);
                }
            });
        },

        /**
         * Revoke a parent-scoped enrollment.
         */
        revokeEnrollment: function(e) {
            e.preventDefault();
            if (!window.confirm('Revoke this enrollment? Existing completed child accounts will not be removed.')) {
                return;
            }
            var $button = $(this);
            $.ajax({
                url: b2bsk_subaccounts.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_revoke_enrollment',
                    enrollment_id: $button.data('enrollment-id'),
                    nonce: b2bsk_subaccounts.nonce
                },
                success: function(response) {
                    if (response.success) {
                        location.reload();
                    } else {
                        alert((response.data && response.data.message) || response.data || b2bsk_subaccounts.strings.error);
                    }
                },
                error: function() {
                    alert(b2bsk_subaccounts.strings.error || 'An error occurred. Please try again.');
                }
            });
        },

        /**
         * Approve or reject a pending child account.
         */
        updateChildApproval: function(e) {
            e.preventDefault();
            var $button = $(this);
            var approved = $button.hasClass('b2bsk-approve-child');
            if (!approved && !window.confirm('Reject this child account?')) {
                return;
            }
            $.ajax({
                url: b2bsk_subaccounts.ajax_url,
                type: 'POST',
                data: {
                    action: approved ? 'b2bsk_approve_child_account' : 'b2bsk_reject_child_account',
                    child_id: $button.data('child-id'),
                    nonce: b2bsk_subaccounts.nonce
                },
                success: function(response) {
                    if (response.success) {
                        location.reload();
                    } else {
                        alert((response.data && response.data.message) || response.data || b2bsk_subaccounts.strings.error);
                    }
                },
                error: function() {
                    alert(b2bsk_subaccounts.strings.error || 'An error occurred. Please try again.');
                }
            });
        },

        /**
         * Switch back to parent account
         */
        switchBack: function(e) {
            e.preventDefault();
            
            $.ajax({
                url: b2bsk_subaccounts.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_switch_back',
                    nonce: b2bsk_subaccounts.switch_back_nonce
                },
                success: function(response) {
                    if (response.success) {
                        if (response.data.redirect) {
                            window.location.href = response.data.redirect;
                        } else {
                            location.reload();
                        }
                    } else {
                        alert(response.data || b2bsk_subaccounts.strings.error);
                    }
                },
                error: function() {
                    alert(b2bsk_subaccounts.strings.error || 'An error occurred. Please try again.');
                }
            });
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        B2BSK_Subaccounts.init();
    });

})(jQuery);
/**
 * B2B Sales Kit Admin JavaScript
 */

(function($) {
    'use strict';

    var B2BSKAdmin = {
        
        /**
         * Initialize admin functionality
         */
        init: function() {
            this.bindEvents();
            this.initColorPickers();
            this.initImageUploads();
            this.initDataTables();
            this.initSelect2();
            this.initNotices();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Form validation
            $('form').on('submit', this.validateForm);
            
            // Confirm delete actions
            $('.delete-action').on('click', this.confirmDelete);
            
            // Toggle visibility
            $('.toggle-visibility').on('click', this.toggleVisibility);
            
            // Quick actions
            $('.quick-action').on('click', this.handleQuickAction);
        },

        /**
         * Initialize color pickers
         */
        initColorPickers: function() {
            if ($.fn.wpColorPicker) {
                $('.color-picker').wpColorPicker({
                    change: function(event, ui) {
                        $(this).trigger('change');
                    }
                });
            }
        },

        /**
         * Initialize image upload functionality
         */
        initImageUploads: function() {
            var self = this;
            
            $('.upload-image').on('click', function(e) {
                e.preventDefault();
                
                var button = $(this);
                var input = button.siblings('.image-url');
                var preview = button.siblings('.image-preview');
                var removeBtn = button.siblings('.remove-image');
                
                var mediaUploader = wp.media({
                    title: 'Select Image',
                    button: {
                        text: 'Use This Image'
                    },
                    multiple: false
                });
                
                mediaUploader.on('select', function() {
                    var attachment = mediaUploader.state().get('selection').first().toJSON();
                    input.val(attachment.url);
                    
                    if (preview.length) {
                        preview.html('<img src="' + attachment.url + '" style="max-width: 200px; height: auto;" />');
                    } else {
                        button.after('<div class="image-preview"><img src="' + attachment.url + '" style="max-width: 200px; height: auto;" /></div>');
                    }
                    
                    removeBtn.show();
                });
                
                mediaUploader.open();
            });
            
            $('.remove-image').on('click', function(e) {
                e.preventDefault();
                
                var button = $(this);
                var input = button.siblings('.image-url');
                var preview = button.siblings('.image-preview');
                
                input.val('');
                preview.remove();
                button.hide();
            });
        },

        /**
         * Initialize DataTables
         */
        initDataTables: function() {
            if ($.fn.DataTable && $('.b2bsk-table').length) {
                $('.b2bsk-table').DataTable({
                    pageLength: 25,
                    responsive: true,
                    language: {
                        search: 'Search:',
                        lengthMenu: 'Show _MENU_ entries',
                        info: 'Showing _START_ to _END_ of _TOTAL_ entries',
                        paginate: {
                            first: 'First',
                            last: 'Last',
                            next: 'Next',
                            previous: 'Previous'
                        }
                    }
                });
            }
        },

        /**
         * Initialize Select2
         */
        initSelect2: function() {
            if ($.fn.select2) {
                $('.multiselect').select2({
                    width: '100%',
                    placeholder: 'Select options...'
                });
                
                $('.select2-enhanced').select2({
                    width: '100%'
                });
            }
        },

        /**
         * Initialize dismissible notices
         */
        initNotices: function() {
            $('.notice.is-dismissible').on('click', '.notice-dismiss', function(e) {
                var notice = $(this).closest('.notice');
                var noticeType = notice.data('notice');
                
                if (noticeType) {
                    $.post(b2bsk_admin.ajax_url, {
                        action: 'b2b_sales_kit_dismiss_notice',
                        notice: noticeType,
                        nonce: b2bsk_admin.nonce
                    });
                }
            });
        },

        /**
         * Validate form before submission
         */
        validateForm: function(e) {
            var form = $(this);
            var isValid = true;
            
            // Clear previous errors
            form.find('.error').removeClass('error');
            form.find('.error-message').remove();
            
            // Check required fields
            form.find('[required]').each(function() {
                var field = $(this);
                var value = field.val();
                
                if (!value || (Array.isArray(value) && value.length === 0)) {
                    field.addClass('error');
                    field.after('<div class="error-message" style="color: #dc3232; font-size: 12px; margin-top: 5px;">This field is required.</div>');
                    isValid = false;
                }
            });
            
            // Check email fields
            form.find('input[type="email"]').each(function() {
                var field = $(this);
                var value = field.val();
                
                if (value && !B2BSKAdmin.isValidEmail(value)) {
                    field.addClass('error');
                    field.after('<div class="error-message" style="color: #dc3232; font-size: 12px; margin-top: 5px;">Please enter a valid email address.</div>');
                    isValid = false;
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                $('html, body').animate({
                    scrollTop: form.find('.error').first().offset().top - 100
                }, 500);
            }
            
            return isValid;
        },

        /**
         * Confirm delete actions
         */
        confirmDelete: function(e) {
            if (!confirm(b2bsk_admin.strings.confirm_delete)) {
                e.preventDefault();
                return false;
            }
        },

        /**
         * Toggle visibility of elements
         */
        toggleVisibility: function(e) {
            e.preventDefault();
            
            var button = $(this);
            var target = $(button.data('target'));
            
            if (target.length) {
                target.slideToggle();
                button.toggleClass('active');
            }
        },

        /**
         * Handle quick actions via AJAX
         */
        handleQuickAction: function(e) {
            e.preventDefault();
            
            var button = $(this);
            var action = button.data('action');
            var id = button.data('id');
            
            if (!action || !id) {
                return;
            }
            
            // Show loading state
            button.prop('disabled', true);
            button.text(b2bsk_admin.strings.saving);
            
            $.post(b2bsk_admin.ajax_url, {
                action: 'b2b_sales_kit_' + action,
                id: id,
                nonce: b2bsk_admin.nonce
            })
            .done(function(response) {
                if (response.success) {
                    B2BSKAdmin.showNotice('success', response.data.message || b2bsk_admin.strings.saved);
                    
                    // Refresh the page or update the UI
                    if (response.data.reload) {
                        location.reload();
                    }
                } else {
                    B2BSKAdmin.showNotice('error', response.data.message || b2bsk_admin.strings.error);
                }
            })
            .fail(function() {
                B2BSKAdmin.showNotice('error', b2bsk_admin.strings.error);
            })
            .always(function() {
                button.prop('disabled', false);
                button.text(button.data('original-text') || 'Action');
            });
        },

        /**
         * Show admin notice
         */
        showNotice: function(type, message) {
            var notice = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + message + '</p></div>');
            $('.wrap h1').after(notice);
            
            // Auto-dismiss success notices
            if (type === 'success') {
                setTimeout(function() {
                    notice.fadeOut();
                }, 3000);
            }
        },

        /**
         * Validate email address
         */
        isValidEmail: function(email) {
            var regex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return regex.test(email);
        },

        /**
         * Show loading spinner
         */
        showLoading: function(element) {
            element.addClass('b2bsk-loading');
        },

        /**
         * Hide loading spinner
         */
        hideLoading: function(element) {
            element.removeClass('b2bsk-loading');
        },

        /**
         * AJAX wrapper with error handling
         */
        ajaxRequest: function(data, successCallback, errorCallback) {
            data.nonce = b2bsk_admin.nonce;
            
            return $.post(b2bsk_admin.ajax_url, data)
                .done(function(response) {
                    if (response.success) {
                        if (typeof successCallback === 'function') {
                            successCallback(response.data);
                        }
                    } else {
                        if (typeof errorCallback === 'function') {
                            errorCallback(response.data.message || b2bsk_admin.strings.error);
                        }
                    }
                })
                .fail(function() {
                    if (typeof errorCallback === 'function') {
                        errorCallback(b2bsk_admin.strings.error);
                    }
                });
        }
    };

    /**
     * B2B Sales Kit Tweaks Admin
     */
    var B2BSKTweaksAdmin = {
        
        /**
         * Initialize tweaks functionality
         */
        init: function() {
            if (!window.b2bsk_tweaks_admin) {
                return; // Not on tweaks page
            }
            
            this.bindEvents();
            this.initToggles();
            this.initModal();
        },

        /**
         * Bind event handlers for tweaks
         */
        bindEvents: function() {
            // Toggle switches
            $(document).on('change', '.tweak-toggle-input', this.handleToggle.bind(this));
            
            // Settings buttons
            $(document).on('click', '.tweak-settings-btn', this.openSettings.bind(this));
            
            // Modal events
            $(document).on('click', '.b2bsk-modal-close, #b2bsk-cancel-settings', this.closeModal.bind(this));
            $(document).on('click', '#b2bsk-save-settings', this.saveSettings.bind(this));
            
            // Close modal on background click
            $(document).on('click', '.b2bsk-modal', function(e) {
                if (e.target === this) {
                    B2BSKTweaksAdmin.closeModal();
                }
            });
            
            // Escape key to close modal
            $(document).on('keydown', function(e) {
                if (e.keyCode === 27) { // ESC key
                    B2BSKTweaksAdmin.closeModal();
                }
            });
        },

        /**
         * Initialize toggle switches
         */
        initToggles: function() {
            $('.tweak-toggle-input').each(function() {
                var $input = $(this);
                var $card = $input.closest('.b2bsk-tweak-card');
                var $settingsBtn = $card.find('.tweak-settings-btn');
                
                // Update settings button state
                $settingsBtn.prop('disabled', !$input.is(':checked'));
            });
        },

        /**
         * Initialize modal
         */
        initModal: function() {
            // Ensure modal is hidden initially
            $('#b2bsk-tweak-settings-modal').hide();
        },

        /**
         * Handle toggle switch changes
         */
        handleToggle: function(e) {
            var $input = $(e.target);
            var $card = $input.closest('.b2bsk-tweak-card');
            var $status = $card.find('.status-indicator');
            var $settingsBtn = $card.find('.tweak-settings-btn');
            var tweakId = $input.data('tweak-id');
            var enabled = $input.is(':checked');
            
            // Disable input during request
            $input.prop('disabled', true);
            
            // Update UI immediately for better UX
            if (enabled) {
                $card.addClass('tweak-enabled');
                $status.removeClass('disabled').addClass('enabled').text(b2bsk_tweaks_admin.strings.saving);
                $settingsBtn.prop('disabled', false);
            } else {
                $card.removeClass('tweak-enabled');
                $status.removeClass('enabled').addClass('disabled').text(b2bsk_tweaks_admin.strings.saving);
                $settingsBtn.prop('disabled', true);
            }
            
            // Send AJAX request
            $.post(b2bsk_tweaks_admin.ajax_url, {
                action: 'b2bsk_toggle_tweak',
                tweak_id: tweakId,
                enabled: enabled ? 'yes' : 'no',
                nonce: b2bsk_tweaks_admin.nonces.toggle_tweak
            })
            .done(function(response) {
                if (response.success) {
                    // Update status text
                    $status.text(enabled ? 'Enabled' : 'Disabled');
                    
                    // Show success message briefly
                    B2BSKTweaksAdmin.showMessage(response.data.message, 'success');
                } else {
                    // Revert toggle on error
                    $input.prop('checked', !enabled);
                    B2BSKTweaksAdmin.revertToggleUI($card, !enabled);
                    B2BSKTweaksAdmin.showMessage(response.data.message || 'Error occurred', 'error');
                }
            })
            .fail(function() {
                // Revert toggle on failure
                $input.prop('checked', !enabled);
                B2BSKTweaksAdmin.revertToggleUI($card, !enabled);
                B2BSKTweaksAdmin.showMessage('Network error occurred', 'error');
            })
            .always(function() {
                // Re-enable input
                $input.prop('disabled', false);
            });
        },

        /**
         * Revert toggle UI state
         */
        revertToggleUI: function($card, enabled) {
            var $status = $card.find('.status-indicator');
            var $settingsBtn = $card.find('.tweak-settings-btn');
            
            if (enabled) {
                $card.addClass('tweak-enabled');
                $status.removeClass('disabled').addClass('enabled').text('Enabled');
                $settingsBtn.prop('disabled', false);
            } else {
                $card.removeClass('tweak-enabled');
                $status.removeClass('enabled').addClass('disabled').text('Disabled');
                $settingsBtn.prop('disabled', true);
            }
        },

        /**
         * Open settings modal for a tweak
         */
        openSettings: function(e) {
            var $btn = $(e.target).closest('.tweak-settings-btn');
            var tweakId = $btn.data('tweak-id');
            var $card = $btn.closest('.b2bsk-tweak-card');
            var tweakName = $card.find('.tweak-title h4').text();
            
            // Update modal title
            $('#b2bsk-modal-title').text('Settings: ' + tweakName);
            
            // Load settings form
            this.loadSettingsForm(tweakId);
            
            // Show modal
            $('#b2bsk-tweak-settings-modal').show();
        },

        /**
         * Load settings form for a tweak
         */
        loadSettingsForm: function(tweakId) {
            var $modalBody = $('#b2bsk-modal-body');
            
            // Show loading
            $modalBody.html('<div class="b2bsk-loading"><p>Loading settings...</p></div>');
            
            // In a real implementation, this would load via AJAX
            // For now, we'll create a simple form based on available data
            setTimeout(function() {
                $modalBody.html(
                    '<form id="tweak-settings-form">' +
                    '<input type="hidden" name="tweak_id" value="' + tweakId + '">' +
                    '<p>Settings form for <strong>' + tweakId + '</strong> would be loaded here.</p>' +
                    '<p><small>In a full implementation, this would display the actual settings fields defined by the tweak.</small></p>' +
                    '</form>'
                );
            }, 500);
        },

        /**
         * Close settings modal
         */
        closeModal: function() {
            $('#b2bsk-tweak-settings-modal').hide();
            $('#b2bsk-modal-body').empty();
        },

        /**
         * Save tweak settings
         */
        saveSettings: function() {
            var $form = $('#tweak-settings-form');
            var formData = $form.serializeArray();
            var tweakId = $form.find('input[name="tweak_id"]').val();
            var settings = {};
            
            // Convert form data to settings object
            $.each(formData, function(i, field) {
                if (field.name !== 'tweak_id') {
                    settings[field.name] = field.value;
                }
            });
            
            // Show saving state
            $('#b2bsk-save-settings').prop('disabled', true).text(b2bsk_tweaks_admin.strings.saving);
            
            // Send AJAX request
            $.post(b2bsk_tweaks_admin.ajax_url, {
                action: 'b2bsk_save_tweak_settings',
                tweak_id: tweakId,
                settings: settings,
                nonce: b2bsk_tweaks_admin.nonces.save_settings
            })
            .done(function(response) {
                if (response.success) {
                    B2BSKTweaksAdmin.showMessage(response.data.message, 'success');
                    B2BSKTweaksAdmin.closeModal();
                } else {
                    B2BSKTweaksAdmin.showMessage(response.data.message || 'Error saving settings', 'error');
                }
            })
            .fail(function() {
                B2BSKTweaksAdmin.showMessage('Network error occurred', 'error');
            })
            .always(function() {
                $('#b2bsk-save-settings').prop('disabled', false).text('Save Settings');
            });
        },

        /**
         * Show message to user
         */
        showMessage: function(message, type) {
            // Create notice element
            var $notice = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + message + '</p></div>');
            
            // Insert after header
            $('.b2bsk-tweaks .wp-header-end').after($notice);
            
            // Auto-remove after 3 seconds
            setTimeout(function() {
                $notice.fadeOut(function() {
                    $notice.remove();
                });
            }, 3000);
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        B2BSKAdmin.init();
        B2BSKTweaksAdmin.init();
    });

    // Expose to global scope
    window.B2BSKAdmin = B2BSKAdmin;
    window.B2BSKTweaksAdmin = B2BSKTweaksAdmin;

})(jQuery);
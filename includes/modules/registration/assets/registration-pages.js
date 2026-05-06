/**
 * B2B Sales Kit - Registration Pages JavaScript
 * Handles dynamic functionality for dedicated B2B registration pages
 */

(function($) {
    'use strict';

    var B2BSKRegistrationPages = {
        
        /**
         * Initialize registration pages functionality
         */
        init: function() {
            this.bindEvents();
            this.initializeRoleCards();
            this.validateForms();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            var self = this;
            
            // Dynamic role selection (when no redirect_base)
            $(document).on('click', '.b2bsk-role-dynamic-select', function(e) {
                self.handleDynamicRoleSelection.call(self, e);
            });
            
            // Role card selection (fallback)
            $(document).on('click', '.b2bsk-role-card', function(e) {
                self.handleRoleCardClick.call(self, e);
            });
            
            // Role list selection
            $(document).on('click', '.b2bsk-role-list-item .b2bsk-role-select-btn', function(e) {
                self.handleRoleSelection.call(self, e);
            });
            
            // Form validation
            $(document).on('submit', '.b2bsk-registration-form', function(e) {
                self.handleFormSubmit.call(self, e);
            });
            
            // Password confirmation
            $(document).on('input', '#b2bsk_password_confirm', function(e) {
                self.validatePasswordConfirmation.call(self, e);
            });
        },

        /**
         * Initialize role cards with hover effects and accessibility
         */
        initializeRoleCards: function() {
            $('.b2bsk-role-card').each(function() {
                var $card = $(this);
                var $selectBtn = $card.find('.b2bsk-role-select-btn');
                
                // Make entire card clickable
                $card.on('click', function(e) {
                    if (e.target !== $selectBtn[0] && !$selectBtn.is(e.target)) {
                        window.location.href = $selectBtn.attr('href');
                    }
                });
                
                // Add keyboard navigation
                $card.attr('tabindex', '0').on('keypress', function(e) {
                    if (e.which === 13 || e.which === 32) { // Enter or Space
                        e.preventDefault();
                        $selectBtn[0].click();
                    }
                });
                
                // Improve accessibility
                $card.attr('role', 'button');
                $card.attr('aria-label', 'Select ' + $card.find('.b2bsk-role-title').text() + ' registration type');
            });
        },

        /**
         * Handle role card click events
         */
        handleRoleCardClick: function(e) {
            var $card = $(this);
            var $selectBtn = $card.find('.b2bsk-role-select-btn');
            
            // Don't trigger if clicking directly on the button or if button has dynamic selection
            if (e.target !== $selectBtn[0] && !$selectBtn.is(e.target) && !$selectBtn.hasClass('b2bsk-role-dynamic-select')) {
                e.preventDefault();
                
                // Add visual feedback
                $card.addClass('b2bsk-loading');
                
                // Navigate to the role page
                if ($selectBtn.attr('href') && $selectBtn.attr('href') !== '#') {
                    window.location.href = $selectBtn.attr('href');
                }
            }
        },

        /**
         * Handle role selection in list view
         */
        handleRoleSelection: function(e) {
            var $btn = $(this);
            var $item = $btn.closest('.b2bsk-role-list-item');
            
            // Add visual feedback
            $item.addClass('b2bsk-loading');
            $btn.prop('disabled', true).text('Loading...');
        },

        /**
         * Handle dynamic role selection (when no redirect_base provided)
         */
        handleDynamicRoleSelection: function(e) {
            e.preventDefault();
            
            var $btn = $(e.target);
            var $card = $btn.closest('.b2bsk-role-card');
            var $listItem = $btn.closest('.b2bsk-role-list-item');
            var roleId = $card.length ? $card.data('role-id') : $listItem.data('role-id');
            
            if (!roleId) {
                console.error('No role ID found');
                return;
            }
            
            // Check if this is a proper dynamic registration form
            var $dynamicContainer = $('.b2bsk-dynamic-registration');
            
            if ($dynamicContainer.length) {
                // Transform entire interface to focused single-role view
                this.transformToSingleRoleInterface(roleId, $card, $dynamicContainer);
            } else {
                // For basic role selector, transform the entire role selector container
                var $roleSelector = $('.b2bsk-role-selector');
                if ($roleSelector.length) {
                    this.transformBasicRoleSelector(roleId, $card, $roleSelector);
                } else {
                    // Fallback to old behavior for compatibility
                    this.createLegacyFormContainer(roleId, $card);
                }
            }
        },
        
        /**
         * Transform entire interface to focused single-role view
         */
        transformToSingleRoleInterface: function(roleId, $selectedCard, $dynamicContainer) {
            var roleName = $selectedCard.find('.b2bsk-role-title').text() || 'Selected Role';
            var roleDescription = $selectedCard.find('.b2bsk-role-description').text() || '';
            var $featuresContainer = $selectedCard.find('.b2bsk-role-features');
            var approvalBadge = $selectedCard.find('.b2bsk-approval-badge').clone();
            
            // Update URL with role_id parameter (without page reload)
            if (history.pushState) {
                var newUrl = new URL(window.location);
                newUrl.searchParams.set('role_id', roleId);
                history.pushState({roleId: roleId}, '', newUrl);
            }
            
            // Create single-role focused interface
            var singleRoleHtml = '<div class="b2bsk-single-role-interface" data-role-id="' + roleId + '">' +
                '<div class="b2bsk-single-role-header">' +
                    '<div class="b2bsk-single-role-header-content">' +
                        '<div class="b2bsk-single-role-title-section">' +
                            '<h2 class="b2bsk-single-role-title">' + roleName + ' Registration</h2>' +
                            '<div class="b2bsk-single-role-approval-badge">' + approvalBadge.prop('outerHTML') + '</div>' +
                        '</div>' +
                        (roleDescription ? '<p class="b2bsk-single-role-description">' + roleDescription + '</p>' : '') +
                    '</div>' +
                    '<div class="b2bsk-single-role-header-actions">' +
                        '<a href="#" class="b2bsk-back-to-roles-btn" onclick="return B2BSKRegistrationPages.showRoleSelector();">' +
                            '<span class="dashicons dashicons-arrow-left-alt2"></span>' +
                            'Back to Account Types' +
                        '</a>' +
                    '</div>' +
                '</div>';
            
            // Add features section if available
            if ($featuresContainer.length) {
                singleRoleHtml += '<div class="b2bsk-single-role-features">' + $featuresContainer.prop('outerHTML') + '</div>';
            }
            
            // Add form section
            singleRoleHtml += '<div class="b2bsk-single-role-form">' +
                '<h3 class="b2bsk-form-section-title">Complete Your Registration</h3>' +
                '<div id="b2bsk-dynamic-form-container">' +
                    '<div class="b2bsk-loading-spinner">Loading registration form...</div>' +
                '</div>' +
            '</div></div>';
            
            // Fade out current content and replace with single-role interface
            $dynamicContainer.fadeOut(400, function() {
                $dynamicContainer.html(singleRoleHtml);
                $dynamicContainer.fadeIn(400, function() {
                    // Load the registration form
                    var $formContainer = $('#b2bsk-dynamic-form-container');
                    B2BSKRegistrationPages.renderRegistrationForm(roleId, roleName, $formContainer);
                    B2BSKRegistrationPages.loadCustomFields(roleId);
                    
                    // Scroll to top of new interface
                    $('html, body').animate({
                        scrollTop: $dynamicContainer.offset().top - 20
                    }, 500);
                });
            });
        },
        
        /**
         * Transform basic role selector to focused single-role view
         */
        transformBasicRoleSelector: function(roleId, $selectedCard, $roleSelector) {
            var roleName = $selectedCard.find('.b2bsk-role-title').text() || 'Selected Role';
            var roleDescription = $selectedCard.find('.b2bsk-role-description').text() || '';
            var $featuresContainer = $selectedCard.find('.b2bsk-role-features');
            var approvalBadge = $selectedCard.find('.b2bsk-approval-badge').clone();
            
            // Update URL with role_id parameter (without page reload)
            if (history.pushState) {
                var newUrl = new URL(window.location);
                newUrl.searchParams.set('role_id', roleId);
                history.pushState({roleId: roleId}, '', newUrl);
            }
            
            // Create single-role focused interface (same as dynamic version but wrapped differently)
            var singleRoleHtml = '<div class="b2bsk-single-role-interface" data-role-id="' + roleId + '">' +
                '<div class="b2bsk-single-role-header">' +
                    '<div class="b2bsk-single-role-header-content">' +
                        '<div class="b2bsk-single-role-title-section">' +
                            '<h2 class="b2bsk-single-role-title">' + roleName + ' Registration</h2>' +
                            '<div class="b2bsk-single-role-approval-badge">' + approvalBadge.prop('outerHTML') + '</div>' +
                        '</div>' +
                        (roleDescription ? '<p class="b2bsk-single-role-description">' + roleDescription + '</p>' : '') +
                    '</div>' +
                    '<div class="b2bsk-single-role-header-actions">' +
                        '<a href="#" class="b2bsk-back-to-roles-btn" onclick="return B2BSKRegistrationPages.showBasicRoleSelector();">' +
                            '<span class="dashicons dashicons-arrow-left-alt2"></span>' +
                            'Back to Account Types' +
                        '</a>' +
                    '</div>' +
                '</div>';
            
            // Add features section if available
            if ($featuresContainer.length) {
                singleRoleHtml += '<div class="b2bsk-single-role-features">' + $featuresContainer.prop('outerHTML') + '</div>';
            }
            
            // Add form section
            singleRoleHtml += '<div class="b2bsk-single-role-form">' +
                '<h3 class="b2bsk-form-section-title">Complete Your Registration</h3>' +
                '<div id="b2bsk-dynamic-form-container">' +
                    '<div class="b2bsk-loading-spinner">Loading registration form...</div>' +
                '</div>' +
            '</div></div>';
            
            // Fade out current content and replace with single-role interface
            $roleSelector.fadeOut(400, function() {
                $roleSelector.html(singleRoleHtml);
                $roleSelector.fadeIn(400, function() {
                    // Load the registration form
                    var $formContainer = $('#b2bsk-dynamic-form-container');
                    B2BSKRegistrationPages.renderRegistrationForm(roleId, roleName, $formContainer);
                    B2BSKRegistrationPages.loadCustomFields(roleId);
                    
                    // Scroll to top of new interface
                    $('html, body').animate({
                        scrollTop: $roleSelector.offset().top - 20
                    }, 500);
                });
            });
        },
        
        /**
         * Show basic role selector (back button functionality for basic selector)
         */
        showBasicRoleSelector: function() {
            // Update URL (remove role_id parameter)
            if (history.pushState) {
                var newUrl = new URL(window.location);
                newUrl.searchParams.delete('role_id');
                history.pushState({}, '', newUrl);
            }
            
            // Refresh the page to get original state
            window.location.reload();
            
            return false; // Prevent default link behavior
        },
        
        /**
         * Show role selector (back button functionality)
         */
        showRoleSelector: function() {
            var $dynamicContainer = $('.b2bsk-dynamic-registration');
            
            // Update URL (remove role_id parameter)
            if (history.pushState) {
                var newUrl = new URL(window.location);
                newUrl.searchParams.delete('role_id');
                history.pushState({}, '', newUrl);
            }
            
            // Check if we have a single-role interface that needs to be restored
            var $singleRoleInterface = $dynamicContainer.find('.b2bsk-single-role-interface');
            
            if ($singleRoleInterface.length) {
                // Restore original dynamic registration interface
                this.restoreOriginalInterface($dynamicContainer);
            } else {
                // Handle legacy step-based interface
                var $step1 = $dynamicContainer.find('.b2bsk-step-1');
                var $step2 = $dynamicContainer.find('.b2bsk-step-2');
                
                $step2.fadeOut(400, function() {
                    $step1.fadeIn(400);
                    
                    // Scroll to role selector
                    $('html, body').animate({
                        scrollTop: $step1.offset().top - 20
                    }, 500);
                });
            }
            
            return false; // Prevent default link behavior
        },
        
        /**
         * Restore original role selector interface from single-role view
         */
        restoreOriginalInterface: function($dynamicContainer) {
            var originalHtml = '<div class="b2bsk-step-1">' +
                '<h3>Choose Your Account Type</h3>' +
                '<p class="b2bsk-step-description">Select the registration type that best matches your business needs.</p>' +
                '<div class="b2bsk-loading-spinner">Loading account types...</div>' +
            '</div>' +
            '<div class="b2bsk-step-2" style="display: none;">' +
                '<div class="b2bsk-form-header">' +
                    '<h3>Complete Registration</h3>' +
                    '<div class="b2bsk-form-header-actions">' +
                        '<a href="#" class="b2bsk-back-to-roles-btn" onclick="return B2BSKRegistration.showRoleSelector();">' +
                            '<span class="dashicons dashicons-arrow-left-alt2"></span>' +
                            'Back to Account Types' +
                        '</a>' +
                    '</div>' +
                '</div>' +
                '<div id="b2bsk-dynamic-form-container"></div>' +
            '</div>';
            
            $dynamicContainer.fadeOut(400, function() {
                $dynamicContainer.html(originalHtml);
                $dynamicContainer.fadeIn(400, function() {
                    // Reload the role selector cards via AJAX or refresh
                    B2BSKRegistrationPages.loadRoleSelectorCards();
                    
                    // Scroll to top of container
                    $('html, body').animate({
                        scrollTop: $dynamicContainer.offset().top - 20
                    }, 500);
                });
            });
        },
        
        /**
         * Load role selector cards (for restoration after single-role view)
         */
        loadRoleSelectorCards: function() {
            var $step1 = $('.b2bsk-step-1');
            var $loadingContainer = $step1.find('.b2bsk-loading-spinner').parent();
            
            // Use AJAX to reload the role selector, or fallback to page refresh
            if (typeof b2bsk_pages_vars !== 'undefined' && b2bsk_pages_vars.ajax_url) {
                $.ajax({
                    url: b2bsk_pages_vars.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'b2bsk_load_role_selector',
                        nonce: b2bsk_pages_vars.nonce
                    },
                    success: function(response) {
                        if (response.success && response.data.html) {
                            $loadingContainer.html(response.data.html);
                            // Re-initialize role cards
                            B2BSKRegistrationPages.initializeRoleCards();
                        } else {
                            // Fallback: refresh the page to get original state
                            window.location.reload();
                        }
                    },
                    error: function() {
                        // Fallback: refresh the page
                        window.location.reload();
                    }
                });
            } else {
                // No AJAX available, refresh the page
                window.location.reload();
            }
        },
        
        /**
         * Legacy form container creation (for backward compatibility)
         */
        createLegacyFormContainer: function(roleId, $card) {
            // Create or show registration form container
            var $formContainer = $('#b2bsk-dynamic-form-container');
            if (!$formContainer.length) {
                $('.b2bsk-role-selector').after('<div id="b2bsk-registration-section" style="margin-top: 2rem;"><h3>Complete Your Registration</h3><div id="b2bsk-dynamic-form-container"></div></div>');
                $formContainer = $('#b2bsk-dynamic-form-container');
            }
            
            // Get role name for form title
            var roleName = $card.find('.b2bsk-role-title').text() || 'Selected Role';
            
            // Generate and display registration form directly
            this.renderRegistrationForm(roleId, roleName, $formContainer);
            
            // Load custom fields for this role
            this.loadCustomFields(roleId);
            
            // Scroll to form
            $('html, body').animate({
                scrollTop: $('#b2bsk-registration-section').offset().top - 20
            }, 500);
        },

        /**
         * Load registration form for specific role via AJAX
         */
        loadRoleRegistrationForm: function(roleId) {
            var $container = $('#b2bsk-dynamic-form-container');
            
            $container.html('<div class="b2bsk-loading-spinner">Loading registration form...</div>');
            
            $.ajax({
                url: b2bsk_pages_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2bsk_load_role_form',
                    role_id: roleId,
                    nonce: b2bsk_pages_vars.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $container.html(response.data.form_html);
                        
                        // Re-initialize form validation
                        B2BSKRegistrationPages.validateForms();
                    } else {
                        $container.html('<div class="b2bsk-error">' + (response.data.message || 'Failed to load form') + '</div>');
                    }
                },
                error: function() {
                    $container.html('<div class="b2bsk-error">Network error occurred. Please refresh and try again.</div>');
                }
            });
        },

        /**
         * Handle form submission with validation
         */
        handleFormSubmit: function(e) {
            var $form = $(this);
            var isValid = true;
            
            // Clear previous errors
            $form.find('.b2bsk-field-error').remove();
            
            // Validate required fields
            $form.find('input[required], select[required], textarea[required]').each(function() {
                var $field = $(this);
                var value = $field.val().trim();
                
                if (!value) {
                    isValid = false;
                    B2BSKRegistrationPages.showFieldError($field, 'This field is required.');
                }
            });
            
            // Validate email format
            var $emailField = $form.find('input[type="email"]');
            if ($emailField.length) {
                var email = $emailField.val().trim();
                if (email && !B2BSKRegistrationPages.isValidEmail(email)) {
                    isValid = false;
                    B2BSKRegistrationPages.showFieldError($emailField, 'Please enter a valid email address.');
                }
            }
            
            // Validate password confirmation
            var $password = $form.find('#b2bsk_password');
            var $passwordConfirm = $form.find('#b2bsk_password_confirm');
            
            if ($password.length && $passwordConfirm.length) {
                if ($password.val() !== $passwordConfirm.val()) {
                    isValid = false;
                    B2BSKRegistrationPages.showFieldError($passwordConfirm, 'Passwords do not match.');
                }
            }
            
            if (!isValid) {
                e.preventDefault();
                
                // Scroll to first error
                var $firstError = $form.find('.b2bsk-field-error').first();
                if ($firstError.length) {
                    $('html, body').animate({
                        scrollTop: $firstError.offset().top - 100
                    }, 300);
                }
                
                return false;
            }
            
            // Show loading state
            var $submitBtn = $form.find('.b2bsk-submit-btn');
            $submitBtn.prop('disabled', true).text('Creating Account...');
            
            // Add loading class to form
            $form.addClass('b2bsk-loading');
        },

        /**
         * Validate password confirmation in real-time
         */
        validatePasswordConfirmation: function() {
            var $confirmField = $(this);
            var $passwordField = $('#b2bsk_password');
            var password = $passwordField.val();
            var confirmPassword = $confirmField.val();
            
            // Remove existing error
            $confirmField.next('.b2bsk-field-error').remove();
            
            if (confirmPassword && password !== confirmPassword) {
                B2BSKRegistrationPages.showFieldError($confirmField, 'Passwords do not match.');
            }
        },

        /**
         * Initialize form validation
         */
        validateForms: function() {
            $('.b2bsk-registration-form').each(function() {
                var $form = $(this);
                
                // Add real-time validation to required fields
                $form.find('input[required], select[required], textarea[required]').on('blur', function() {
                    var $field = $(this);
                    var value = $field.val().trim();
                    
                    // Remove existing error
                    $field.next('.b2bsk-field-error').remove();
                    
                    if (!value) {
                        B2BSKRegistrationPages.showFieldError($field, 'This field is required.');
                    }
                });
                
                // Email validation
                $form.find('input[type="email"]').on('blur', function() {
                    var $field = $(this);
                    var email = $field.val().trim();
                    
                    // Remove existing error
                    $field.next('.b2bsk-field-error').remove();
                    
                    if (email && !B2BSKRegistrationPages.isValidEmail(email)) {
                        B2BSKRegistrationPages.showFieldError($field, 'Please enter a valid email address.');
                    }
                });
            });
        },

        /**
         * Show field validation error
         */
        showFieldError: function($field, message) {
            // Remove existing error
            $field.next('.b2bsk-field-error').remove();
            
            // Add error message
            $field.after('<div class="b2bsk-field-error" style="color: #e74c3c; font-size: 12px; margin-top: 5px;">' + message + '</div>');
            
            // Add error styling to field
            $field.css('border-color', '#e74c3c');
            
            // Remove error styling when field is focused
            $field.one('focus', function() {
                $(this).css('border-color', '');
                $(this).next('.b2bsk-field-error').fadeOut(300, function() {
                    $(this).remove();
                });
            });
        },

        /**
         * Validate email format
         */
        isValidEmail: function(email) {
            var emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return emailRegex.test(email);
        },

        /**
         * Show loading spinner
         */
        showLoading: function($element, message) {
            message = message || 'Loading...';
            $element.html('<div class="b2bsk-loading-spinner">' + message + '</div>');
        },

        /**
         * Animate elements on scroll (for better UX)
         */
        initScrollAnimations: function() {
            $(window).on('scroll', function() {
                $('.b2bsk-role-card, .b2bsk-role-list-item').each(function() {
                    var $element = $(this);
                    var elementTop = $element.offset().top;
                    var windowBottom = $(window).scrollTop() + $(window).height();
                    
                    if (elementTop < windowBottom - 50) {
                        $element.addClass('animate-in');
                    }
                });
            }).trigger('scroll');
        },

        /**
         * Render registration form directly (fallback for no AJAX)
         */
        renderRegistrationForm: function(roleId, roleName, $container) {
            var formHtml = '<div class="woocommerce">' +
                '<div class="b2bsk-role-info-header woocommerce-form-row">' +
                '<div class="b2bsk-role-info-icon">' +
                '<span class="dashicons dashicons-businessman"></span>' +
                '</div>' +
                '<div class="b2bsk-role-info-content">' +
                '<h2>' + roleName + ' Registration</h2>' +
                '<p class="b2bsk-role-info-description">Complete the form below to register for this account type.</p>' +
                '</div>' +
                '</div>' +
                
                '<form method="post" class="woocommerce-form woocommerce-form-register register b2bsk-registration-form" data-role-id="' + roleId + '">' +
                '<input type="hidden" name="b2bsk_registration_nonce" value="' + (typeof b2bsk_pages_vars !== 'undefined' ? b2bsk_pages_vars.nonce : '') + '">' +
                '<input type="hidden" name="b2bsk_selected_role" value="' + roleId + '">' +
                
                '<div class="woocommerce-form-row-section">' +
                '<h3>Account Information</h3>' +
                
                '<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">' +
                '<label for="b2bsk_username">Username&nbsp;<span class="required">*</span></label>' +
                '<input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="b2bsk_username" id="b2bsk_username" required>' +
                '</p>' +
                
                '<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">' +
                '<label for="b2bsk_email">Email address&nbsp;<span class="required">*</span></label>' +
                '<input type="email" class="woocommerce-Input woocommerce-Input--text input-text" name="b2bsk_email" id="b2bsk_email" required>' +
                '</p>' +
                
                '<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">' +
                '<label for="b2bsk_password">Password&nbsp;<span class="required">*</span></label>' +
                '<input type="password" class="woocommerce-Input woocommerce-Input--text input-text" name="b2bsk_password" id="b2bsk_password" required>' +
                '</p>' +
                
                '<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">' +
                '<label for="b2bsk_password_confirm">Confirm password&nbsp;<span class="required">*</span></label>' +
                '<input type="password" class="woocommerce-Input woocommerce-Input--text input-text" name="b2bsk_password_confirm" id="b2bsk_password_confirm" required>' +
                '</p>' +
                
                '</div>' +
                
                '<div class="woocommerce-form-row-section">' +
                '<h3>Additional Information</h3>' +
                '<div id="b2bsk-custom-fields-container">' +
                '<p class="b2bsk-loading-fields">Loading custom fields...</p>' +
                '</div>' +
                '</div>' +
                
                '<div class="woocommerce-form-row">' +
                '<button type="submit" class="woocommerce-Button woocommerce-button button woocommerce-form-register__submit" name="b2bsk_register" value="Register">Create Account</button>' +
                '</div>' +
                
                '</form>' +
                '</div>';
                
            $container.html(formHtml);
            
            // Custom fields container will be populated by AJAX
            
            // Re-initialize form validation
            this.validateForms();
        },

        /**
         * Load custom fields for a specific role via AJAX
         */
        loadCustomFields: function(roleId) {
            var $container = $('#b2bsk-custom-fields-container');
            
            console.log('Loading custom fields for role:', roleId);
            console.log('Container found:', $container.length);
            
            if (!$container.length || !roleId) {
                console.log('Missing container or role ID, aborting');
                return;
            }

            console.log('Making AJAX request...');
            
            // Make AJAX request to load custom fields
            $.ajax({
                url: typeof b2bsk_pages_vars !== 'undefined' ? b2bsk_pages_vars.ajax_url : '/wp-admin/admin-ajax.php',
                type: 'POST',
                data: {
                    action: 'b2bsk_load_role_custom_fields',
                    role_id: roleId,
                    nonce: typeof b2bsk_pages_vars !== 'undefined' ? b2bsk_pages_vars.nonce : ''
                },
                success: function(response) {
                    console.log('AJAX response:', response);
                    if (response.success && response.data.fields_html) {
                        console.log('Fields HTML received:', response.data.fields_html);
                        $container.html(response.data.fields_html);
                        
                        // Re-initialize form validation for new fields
                        B2BSKRegistrationPages.validateForms();
                    } else {
                        console.log('AJAX failed or no fields HTML');
                        $container.html('<p class="b2bsk-fields-error">Failed to load custom fields.</p>');
                    }
                },
                error: function(xhr, status, error) {
                    console.log('AJAX error:', status, error, xhr.responseText);
                    $container.html('<p class="b2bsk-fields-error">Error loading custom fields.</p>');
                }
            });
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        B2BSKRegistrationPages.init();
        B2BSKRegistrationPages.initScrollAnimations();
    });

    // Auto-dismiss messages after 5 seconds
    setTimeout(function() {
        $('.b2bsk-messages').fadeOut(500);
    }, 5000);

    // Global object for external access
    window.B2BSKRegistrationPages = B2BSKRegistrationPages;
    window.B2BSKRegistration = B2BSKRegistrationPages; // Alias for backward compatibility

})(jQuery);
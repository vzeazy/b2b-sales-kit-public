/**
 * B2B Sales Kit Registration Form JavaScript
 * 
 * Handles dynamic field visibility based on selected registration role.
 */

jQuery(document).ready(function($) {
    'use strict';

    // Cache the registration fields container
    var $fieldsContainer = $('.b2bsk-registration-fields');
    var $userTypeSelect = $('#b2bsk_user_type');

    // If no user type dropdown exists, exit
    if ($userTypeSelect.length === 0) {
        return;
    }

    /**
     * Update visible fields based on selected role
     */
    function updateFieldVisibility() {
        var selectedRole = $userTypeSelect.val();
        
        // Hide all custom registration fields first
        $('.b2bsk-registration-field').hide();
        
        if (selectedRole) {
            // Show fields for the selected role
            $('.b2bsk-registration-field[data-role="' + selectedRole + '"]').show();
            $('.b2bsk-registration-field[data-role="all"]').show();
        }
    }

    /**
     * Load fields via AJAX for selected role
     */
    function loadFieldsForRole(roleId) {
        // Get dynamic container (role-specific fields)
        var $dynamicContainer = $('.b2bsk-dynamic-fields');
        
        // Static fields always remain visible - never hide them
        
        if (!roleId) {
            // No role selected - just clear dynamic fields
            $dynamicContainer.empty();
            return;
        }

        // Check if we have a dynamic fields container
        if ($dynamicContainer.length === 0) {
            // Create one if it doesn't exist
            $userTypeSelect.closest('p').after('<div class="b2bsk-dynamic-fields"></div>');
            $dynamicContainer = $('.b2bsk-dynamic-fields');
        }

        // Show loading for role-specific fields
        $dynamicContainer.html('<p class="loading">' + b2bsk_registration.loading_text + '</p>');

        // AJAX request to get role-specific fields (excludes 'all' role fields)
        $.ajax({
            url: b2bsk_registration.ajax_url,
            type: 'POST',
            data: {
                action: 'b2b_sales_kit_get_registration_fields',
                role_id: roleId,
                nonce: b2bsk_registration.nonce
            },
            success: function(response) {
                if (response.success) {
                    $dynamicContainer.html(response.data);
                } else {
                    $dynamicContainer.html('<p class="error">' + response.data + '</p>');
                }
            },
            error: function() {
                $dynamicContainer.html('<p class="error">' + b2bsk_registration.error_text + '</p>');
            }
        });
    }

    // Handle role selection change
    $userTypeSelect.on('change', function() {
        var selectedRole = $(this).val();
        
        // Update field visibility (for static fields)
        updateFieldVisibility();
        
        // Load dynamic fields (for AJAX-loaded fields)
        loadFieldsForRole(selectedRole);
    });

    // Initialize on page load
    updateFieldVisibility();
    
    // Check initial state
    var initialRole = $userTypeSelect.val();
    if (initialRole) {
        // Pre-selected role (maybe from form submission with errors)
        loadFieldsForRole(initialRole);
    } else {
        // No role selected - just ensure dynamic fields are empty
        $('.b2bsk-dynamic-fields').empty();
    }
    
    // Static fields are always visible - no need to manage their visibility
    
    /**
     * Reposition B2B fields before privacy policy text if needed
     */
    function repositionB2BFields() {
        var $privacyText = $('.woocommerce-privacy-policy-text');
        var $b2bFields = $('.b2bsk-static-fields, .b2bsk-dynamic-fields');
        
        // If privacy policy text exists and B2B fields come after it, move them before
        if ($privacyText.length > 0 && $b2bFields.length > 0) {
            var privacyOffset = $privacyText.offset().top;
            var fieldsOffset = $b2bFields.first().offset().top;
            
            if (fieldsOffset > privacyOffset) {
                // B2B fields come after privacy text, move them before
                $b2bFields.insertBefore($privacyText);
            }
        }
    }
    
    // Reposition B2B fields on page load
    repositionB2BFields();
    
    // Also check positioning after AJAX field loading
    $(document).ajaxComplete(function() {
        repositionB2BFields();
    });
});
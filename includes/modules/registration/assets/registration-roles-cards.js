/**
 * Registration Role Cards JavaScript
 * Handles radio button selection and form interaction
 */

jQuery(document).ready(function($) {
    var $roleCards = $('.b2bsk-role-card');
    var $hiddenInput = $('#b2bsk_user_type');
    var $errorContainer = $('.b2bsk-role-error');
    
    // Handle radio button changes
    $roleCards.on('change', '.b2bsk-role-radio', function() {
        var $radio = $(this);
        var $card = $radio.closest('.b2bsk-role-card');
        var roleId = $radio.val();
        
        // Update visual selection
        updateRoleSelection($card, roleId);
        
        // Update hidden input for form submission
        $hiddenInput.val(roleId);
        
        // Hide any error messages
        $errorContainer.hide();
        
        // Trigger custom event for other scripts to listen to
        $(document).trigger('b2bsk:role-selected', {
            roleId: roleId,
            card: $card,
            approval: $card.data('approval')
        });
    });
    
    // Handle card click (not just radio button)
    $roleCards.on('click', function(e) {
        // Don't double-trigger if radio button was clicked directly
        if ($(e.target).hasClass('b2bsk-role-radio')) {
            return;
        }
        
        var $card = $(this);
        var $radio = $card.find('.b2bsk-role-radio');
        
        // Trigger the radio button
        $radio.prop('checked', true).trigger('change');
    });
    
    // Keyboard navigation support
    $roleCards.on('keydown', '.b2bsk-role-radio', function(e) {
        var $radio = $(this);
        var $allRadios = $('.b2bsk-role-radio');
        var currentIndex = $allRadios.index($radio);
        
        switch(e.which) {
            case 37: // Left arrow
            case 38: // Up arrow
                e.preventDefault();
                var prevIndex = currentIndex > 0 ? currentIndex - 1 : $allRadios.length - 1;
                $allRadios.eq(prevIndex).focus().prop('checked', true).trigger('change');
                break;
                
            case 39: // Right arrow
            case 40: // Down arrow
                e.preventDefault();
                var nextIndex = currentIndex < $allRadios.length - 1 ? currentIndex + 1 : 0;
                $allRadios.eq(nextIndex).focus().prop('checked', true).trigger('change');
                break;
                
            case 32: // Space
            case 13: // Enter
                e.preventDefault();
                $radio.prop('checked', true).trigger('change');
                break;
        }
    });
    
    // Form validation: only the form that holds the role selector. Other forms on
    // the page (e.g. the My Account login form) must submit untouched.
    $(document).on('submit', 'form', function(e) {
        if (!$(this).find('#b2bsk_user_type, .b2bsk-role-card').length) {
            return;
        }

        var selectedRole = $hiddenInput.val();
        
        if (!selectedRole) {
            e.preventDefault();
            showError(b2bsk_registration_vars.role_selection_required || 'Please select an account type to continue.');
            
            // Focus the first role card for accessibility
            $('.b2bsk-role-radio').first().focus();
            
            return false;
        }
    });
    
    // Initialize selection if there's a pre-selected value
    var preselectedRole = $hiddenInput.val();
    if (preselectedRole) {
        var $preselectedRadio = $('.b2bsk-role-radio[value="' + preselectedRole + '"]');
        if ($preselectedRadio.length) {
            $preselectedRadio.prop('checked', true);
            updateRoleSelection($preselectedRadio.closest('.b2bsk-role-card'), preselectedRole);
        }
    }
    
    /**
     * Update visual selection state
     */
    function updateRoleSelection($selectedCard, roleId) {
        // Remove selection from all cards
        $roleCards.removeClass('b2bsk-role-card--selected')
                  .find('.b2bsk-role-radio')
                  .prop('checked', false);
        
        // Add selection to chosen card
        $selectedCard.addClass('b2bsk-role-card--selected');
        $selectedCard.find('.b2bsk-role-radio').prop('checked', true);
        
        // Update aria states for accessibility
        $roleCards.attr('aria-checked', 'false');
        $selectedCard.attr('aria-checked', 'true');
    }
    
    /**
     * Show error message
     */
    function showError(message) {
        $errorContainer.find('.b2bsk-error-text').text(message);
        $errorContainer.show();
        
        // Scroll to error if needed
        if ($errorContainer.length) {
            $('html, body').animate({
                scrollTop: $errorContainer.offset().top - 100
            }, 300);
        }
    }
    
    /**
     * Hide error message
     */
    function hideError() {
        $errorContainer.hide();
    }
    
    // Public API for other scripts
    window.B2BSKRoleCards = {
        getSelectedRole: function() {
            return $hiddenInput.val();
        },
        
        selectRole: function(roleId) {
            var $radio = $('.b2bsk-role-radio[value="' + roleId + '"]');
            if ($radio.length) {
                $radio.prop('checked', true).trigger('change');
                return true;
            }
            return false;
        },
        
        clearSelection: function() {
            $roleCards.removeClass('b2bsk-role-card--selected')
                      .find('.b2bsk-role-radio')
                      .prop('checked', false);
            $hiddenInput.val('');
            hideError();
        },
        
        showError: showError,
        hideError: hideError
    };
});
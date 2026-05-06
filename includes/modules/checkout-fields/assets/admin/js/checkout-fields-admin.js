/**
 * B2B Sales Kit - Checkout Fields Admin JavaScript
 * 
 * @package B2BSalesKit
 * @version 1.0.0
 */

(function($) {
    'use strict';

    // Admin functionality
    var B2BSK_CheckoutFields = {

        /**
         * Initialize admin functionality
         */
        init: function() {
            this.bindEvents();
            this.initFieldConfiguration();
            this.initVisibilityControls();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Field type change handler
            $(document).on('change', '#b2bsk_field_type', this.onFieldTypeChange);
            
            // Visibility change handler
            $(document).on('change', '#b2bsk_field_visibility', this.onVisibilityChange);
            
            // Choice management
            $(document).on('click', '.b2bsk-add-choice', this.addChoice);
            $(document).on('click', '.b2bsk-remove-choice', this.removeChoice);
        },

        /**
         * Initialize field configuration
         */
        initFieldConfiguration: function() {
            // Show/hide field type specific options on load
            this.onFieldTypeChange();
        },

        /**
         * Initialize visibility controls
         */
        initVisibilityControls: function() {
            // PHP handles initial state, but we also trigger the change handler
            // to ensure JavaScript state is consistent
            this.onVisibilityChange();
        },

        /**
         * Handle field type changes
         */
        onFieldTypeChange: function() {
            var fieldType = $('#b2bsk_field_type').val();
            var $choicesRow = $('#b2bsk-field-choices');
            
            // Show choices for select, radio, and checkboxes
            if (['select', 'radio', 'checkboxes'].indexOf(fieldType) !== -1) {
                $choicesRow.show();
            } else {
                $choicesRow.hide();
            }
        },

        /**
         * Handle visibility changes
         */
        onVisibilityChange: function() {
            var visibility = $('#b2bsk_field_visibility').val();
            var $groupsSection = $('#b2bsk-groups-selection');
            var $rolesSection = $('#b2bsk-roles-selection');
            
            console.log('Visibility changed to:', visibility);
            console.log('Groups section found:', $groupsSection.length > 0);
            console.log('Roles section found:', $rolesSection.length > 0);
            
            // Hide all conditional sections first
            $groupsSection.hide();
            $rolesSection.hide();
            
            // Show relevant sections
            if (visibility === 'groups') {
                $groupsSection.show();
                console.log('Showing groups section - should be visible now');
            } else if (visibility === 'roles') {
                $rolesSection.show();
                console.log('Showing roles section - should be visible now');
            }
        },

        /**
         * Add new choice option
         */
        addChoice: function(e) {
            e.preventDefault();
            
            var $container = $('.b2bsk-choices-container');
            var choiceHtml = '<div class="b2bsk-choice-row">' +
                '<input type="text" name="b2bsk_field_choices[]" value="" class="regular-text" placeholder="Choice option" />' +
                '<button type="button" class="button b2bsk-remove-choice">Remove</button>' +
                '</div>';
            
            $container.append(choiceHtml);
        },

        /**
         * Remove choice option
         */
        removeChoice: function(e) {
            e.preventDefault();
            
            var $container = $('.b2bsk-choices-container');
            
            // Keep at least one choice
            if ($container.find('.b2bsk-choice-row').length > 1) {
                $(this).closest('.b2bsk-choice-row').remove();
            } else {
                // Just clear the value
                $(this).siblings('input').val('');
            }
        }
    };

    // Initialize when DOM is ready
    $(document).ready(function() {
        B2BSK_CheckoutFields.init();
    });

    // Export for external access
    window.B2BSK_CheckoutFields = B2BSK_CheckoutFields;

})(jQuery);
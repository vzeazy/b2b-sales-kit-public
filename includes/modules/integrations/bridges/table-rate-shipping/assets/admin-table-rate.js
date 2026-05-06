/**
 * B2B Sales Kit Table Rate Shipping Admin Scripts
 */

(function($) {
	'use strict';

	/**
	 * Table Rate Admin Handler
	 */
	var B2BSKTableRateAdmin = {
		
		/**
		 * Initialize
		 */
		init: function() {
			this.bindEvents();
			this.initTooltips();
			this.validateModifiers();
		},

		/**
		 * Bind event handlers
		 */
		bindEvents: function() {
			// Modifier type change
			$(document).on('change', '.b2b-modifier-type', this.onModifierTypeChange);
			
			// Validate modifier values
			$(document).on('blur', 'input[name*="[modifier][value]"]', this.validateModifierValue);
			
			// Validate threshold values
			$(document).on('blur', 'input[name*="[free_shipping_threshold]"]', this.validatePositiveNumber);
			
			// Validate min/max costs
			$(document).on('blur', 'input[name*="[min_cost]"], input[name*="[max_cost]"]', this.validatePositiveNumber);
			
			// Preview calculations
			$(document).on('input', '.b2bsk-group-shipping-table input[type="number"], .b2bsk-group-shipping-table select', this.updatePreview);
			
			// Toggle all groups
			$(document).on('click', '.toggle-all-groups', this.toggleAllGroups);
			
			// Reset settings
			$(document).on('click', '.reset-b2b-settings', this.resetSettings);
		},

		/**
		 * Initialize tooltips
		 */
		initTooltips: function() {
			if ($.fn.tipTip) {
				$('.b2bsk-help-tip').tipTip({
					'attribute': 'data-tip',
					'fadeIn': 50,
					'fadeOut': 50,
					'delay': 200
				});
			}
		},

		/**
		 * Handle modifier type change
		 */
		onModifierTypeChange: function() {
			var $select = $(this);
			var $valueInput = $select.siblings('input[name*="[modifier][value]"]');
			var type = $select.val();
			
			// Update placeholder and validation based on type
			switch(type) {
				case 'percentage':
					$valueInput.attr('placeholder', '-50')
						.attr('min', '-100')
						.attr('max', '100')
						.attr('step', '0.01');
					break;
				case 'fixed':
					$valueInput.attr('placeholder', '-10')
						.removeAttr('min')
						.removeAttr('max')
						.attr('step', '0.01');
					break;
				case 'multiply':
					$valueInput.attr('placeholder', '0.9')
						.attr('min', '0')
						.removeAttr('max')
						.attr('step', '0.01');
					break;
				default:
					$valueInput.attr('placeholder', '0')
						.removeAttr('min')
						.removeAttr('max');
			}
			
			// Clear value if type is none
			if (!type) {
				$valueInput.val('');
			}
		},

		/**
		 * Validate modifier value based on type
		 */
		validateModifierValue: function() {
			var $input = $(this);
			var value = parseFloat($input.val());
			var $typeSelect = $input.siblings('.b2b-modifier-type');
			var type = $typeSelect.val();
			
			if (!type || isNaN(value)) {
				return;
			}
			
			var isValid = true;
			var message = '';
			
			switch(type) {
				case 'percentage':
					if (value < -100 || value > 100) {
						isValid = false;
						message = b2bsk_table_rate.strings.percentage_range || 'Percentage must be between -100 and 100';
					}
					break;
				case 'multiply':
					if (value < 0) {
						isValid = false;
						message = b2bsk_table_rate.strings.multiply_range || 'Multiplier must be 0 or greater';
					}
					break;
			}
			
			// Show/hide error
			if (!isValid) {
				$input.addClass('error');
				if (!$input.next('.b2b-error-message').length) {
					$input.after('<span class="b2b-error-message" style="color:#d63638;display:block;margin-top:5px;">' + message + '</span>');
				}
			} else {
				$input.removeClass('error');
				$input.next('.b2b-error-message').remove();
			}
		},

		/**
		 * Validate positive number inputs
		 */
		validatePositiveNumber: function() {
			var $input = $(this);
			var value = parseFloat($input.val());
			
			if ($input.val() && (isNaN(value) || value < 0)) {
				$input.addClass('error');
				if (!$input.next('.b2b-error-message').length) {
					$input.after('<span class="b2b-error-message" style="color:#d63638;display:block;margin-top:5px;">Value must be 0 or greater</span>');
				}
			} else {
				$input.removeClass('error');
				$input.next('.b2b-error-message').remove();
			}
		},

		/**
		 * Update preview calculations
		 */
		updatePreview: function() {
			// This could be enhanced to show real-time preview of shipping costs
			// For now, just trigger change event for other handlers
			$(this).trigger('b2bsk:shipping:updated');
		},

		/**
		 * Toggle all groups enabled/disabled
		 */
		toggleAllGroups: function(e) {
			e.preventDefault();
			
			var $checkboxes = $('.b2bsk-group-shipping-table input[type="checkbox"]');
			var allChecked = $checkboxes.filter(':checked').length === $checkboxes.length;
			
			$checkboxes.prop('checked', !allChecked);
		},

		/**
		 * Reset all B2B settings
		 */
		resetSettings: function(e) {
			e.preventDefault();
			
			if (!confirm(b2bsk_table_rate.strings.confirm_reset)) {
				return;
			}
			
			// Clear all inputs
			$('.b2bsk-group-shipping-table input[type="number"]').val('');
			$('.b2bsk-group-shipping-table select').val('');
			$('.b2bsk-group-shipping-table input[type="checkbox"]').prop('checked', false);
		},

		/**
		 * Validate all modifiers on load
		 */
		validateModifiers: function() {
			$('.b2b-modifier-type').each(function() {
				$(this).trigger('change');
			});
		}
	};

	/**
	 * Initialize on document ready
	 */
	$(document).ready(function() {
		B2BSKTableRateAdmin.init();
	});

})(jQuery);
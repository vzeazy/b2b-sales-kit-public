/**
 * B2B Sales Kit Tweaks Module - Frontend JavaScript
 *
 * @package B2BSalesKit
 * @subpackage Tweaks
 * @since 1.0.0
 */

(function($) {
	'use strict';

	/**
	 * Guest Conversion functionality
	 */
	var GuestConversion = {

		/**
		 * Initialize guest conversion
		 */
		init: function() {
			if (typeof b2bsk_guest_conversion === 'undefined') {
				return;
			}

			this.bindEvents();
		},

		/**
		 * Bind event handlers
		 */
		bindEvents: function() {
			$(document).on('click', '#b2bsk-create-account', this.handleConversion);
		},

		/**
		 * Handle account conversion
		 */
		handleConversion: function(e) {
			e.preventDefault();

			var $button = $(this);
			var $notice = $button.closest('.b2bsk-guest-conversion-notice');
			var orderId = $button.data('order-id');

			// Add loading state
			$notice.addClass('b2bsk-conversion-loading');
			$button.prop('disabled', true);

			// Make AJAX request
			$.ajax({
				url: b2bsk_guest_conversion.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_convert_guest_account',
					order_id: orderId,
					security: b2bsk_guest_conversion.nonce
				},
				success: function(response) {
					if (response.success) {
						// Show success message
						$notice.html('<div class="success-message">' + 
							'<h3>' + b2bsk_guest_conversion.i18n.success_title + '</h3>' +
							'<p>' + (response.data.message || b2bsk_guest_conversion.i18n.success_message) + '</p>' +
						'</div>');

						// Redirect if provided
						if (response.data.redirect) {
							setTimeout(function() {
								window.location.href = response.data.redirect;
							}, 2000);
						}
					} else {
						// Show error message
						GuestConversion.showMessage($notice, 'error', response.data || b2bsk_guest_conversion.i18n.error_message);
						
						// Reset button
						$button.prop('disabled', false);
						$notice.removeClass('b2bsk-conversion-loading');
					}
				},
				error: function() {
					GuestConversion.showMessage($notice, 'error', b2bsk_guest_conversion.i18n.ajax_error);
					
					// Reset button
					$button.prop('disabled', false);
					$notice.removeClass('b2bsk-conversion-loading');
				}
			});
		},

		/**
		 * Show message in notice
		 */
		showMessage: function($notice, type, message) {
			var $message = $('<div class="b2bsk-conversion-message ' + type + '">' + message + '</div>');
			$notice.find('.b2bsk-conversion-message').remove();
			$notice.prepend($message);

			// Auto-hide after 5 seconds
			setTimeout(function() {
				$message.fadeOut();
			}, 5000);
		}
	};

	/**
	 * Address Tools functionality
	 */
	var AddressTools = {

		/**
		 * Initialize address tools
		 */
		init: function() {
			if (typeof b2bsk_address_tools === 'undefined') {
				return;
			}

			this.bindEvents();
		},

		/**
		 * Bind event handlers
		 */
		bindEvents: function() {
			$(document).on('click', '.b2bsk-copy-address', this.handleCopyAddress);
			$(document).on('click', '.b2bsk-paste-address', this.handlePasteAddress);
			$(document).on('click', '.b2bsk-cross-copy-address', this.handleCrossCopyAddress);
			$(document).on('click', '.b2bsk-paste-apply', this.handlePasteApply);
			$(document).on('click', '.b2bsk-paste-cancel', this.handlePasteCancel);
			$(document).on('keydown', this.handleKeydown);
		},

		/**
		 * Handle copy address button click
		 */
		handleCopyAddress: function(e) {
			e.preventDefault();

			var $button = $(this);
			var format = $button.data('format') || 'formatted';
			var $tools = $button.closest('.b2bsk-address-tools');
			var addressType = $tools.data('address-type');

			// Collect address data
			var addressData = AddressTools.collectAddressData(addressType);
			
			if (!addressData || Object.keys(addressData).length === 0) {
				AddressTools.showMessage($tools, 'error', b2bsk_address_tools.i18n.copy_error);
				return;
			}

			// Format address data
			var formattedData = AddressTools.formatAddressData(addressData, format);

			// Copy to clipboard
			AddressTools.copyToClipboard(formattedData).then(function() {
				AddressTools.showMessage($tools, 'success', b2bsk_address_tools.i18n.copy_success);
			}).catch(function() {
				AddressTools.showMessage($tools, 'error', b2bsk_address_tools.i18n.copy_error);
			});
		},

		/**
		 * Handle paste address button click
		 */
		handlePasteAddress: function(e) {
			e.preventDefault();

			var $button = $(this);
			var $tools = $button.closest('.b2bsk-address-tools');

			// Show paste modal
			AddressTools.showPasteModal($tools);
		},

		/**
		 * Handle cross-copy address (billing to shipping or vice versa)
		 */
		handleCrossCopyAddress: function(e) {
			e.preventDefault();

			var $button = $(this);
			var sourceType = $button.data('source');
			var targetType = $button.data('target');
			var $tools = $button.closest('.b2bsk-address-tools');

			// Collect source address data
			var sourceData = AddressTools.collectAddressData(sourceType);
			
			if (!sourceData || Object.keys(sourceData).length === 0) {
				AddressTools.showMessage($tools, 'error', b2bsk_address_tools.i18n.copy_error);
				return;
			}

			// Apply to target fields
			AddressTools.applyAddressData(targetType, sourceData);
			AddressTools.showMessage($tools, 'success', b2bsk_address_tools.i18n.paste_success);
		},

		/**
		 * Handle paste apply button click
		 */
		handlePasteApply: function(e) {
			e.preventDefault();

			var $button = $(this);
			var $modal = $button.closest('.b2bsk-paste-modal');
			var $textarea = $modal.find('.b2bsk-paste-textarea');
			var addressData = $textarea.val().trim();
			var $tools = $modal.data('tools');
			var addressType = $tools.data('address-type');

			if (!addressData) {
				AddressTools.showMessage($tools, 'error', b2bsk_address_tools.i18n.paste_error);
				AddressTools.hidePasteModal();
				return;
			}

			// Add loading state
			$button.prop('disabled', true).text(b2bsk_address_tools.i18n.processing || 'Processing...');

			// Validate and parse address data
			$.ajax({
				url: b2bsk_address_tools.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_validate_address',
					address_data: addressData,
					format: 'auto',
					nonce: b2bsk_address_tools.nonce
				},
				success: function(response) {
					if (response.success) {
						// Apply parsed address data
						AddressTools.applyAddressData(addressType, response.data.address);
						AddressTools.showMessage($tools, 'success', b2bsk_address_tools.i18n.paste_success);
					} else {
						AddressTools.showMessage($tools, 'error', response.data || b2bsk_address_tools.i18n.validation_error);
					}
				},
				error: function() {
					AddressTools.showMessage($tools, 'error', b2bsk_address_tools.i18n.paste_error);
				},
				complete: function() {
					AddressTools.hidePasteModal();
				}
			});
		},

		/**
		 * Handle paste cancel button click
		 */
		handlePasteCancel: function(e) {
			e.preventDefault();
			AddressTools.hidePasteModal();
		},

		/**
		 * Handle keyboard events
		 */
		handleKeydown: function(e) {
			// Close modal on Escape key
			if (e.keyCode === 27 && $('.b2bsk-paste-modal').length > 0) {
				AddressTools.hidePasteModal();
			}
		},

		/**
		 * Collect address data from form fields
		 */
		collectAddressData: function(addressType) {
			var data = {};
			var fields = [
				'first_name', 'last_name', 'company', 'address_1', 'address_2',
				'city', 'state', 'postcode', 'country', 'email', 'phone'
			];

			fields.forEach(function(field) {
				var selector = '#' + addressType + '_' + field;
				var $field = $(selector);
				
				if ($field.length > 0) {
					var value = $field.val();
					if (value && value.trim() !== '') {
						data[field] = value.trim();
					}
				}
			});

			return data;
		},

		/**
		 * Apply address data to form fields
		 */
		applyAddressData: function(addressType, data) {
			Object.keys(data).forEach(function(field) {
				var selector = '#' + addressType + '_' + field;
				var $field = $(selector);
				
				if ($field.length > 0 && data[field]) {
					$field.val(data[field]).trigger('change');
					
					// Trigger additional events for some checkout forms
					if ($field.is('select')) {
						$field.trigger('wc_address_i18n_field_change');
					}
				}
			});

			// Trigger checkout update if on checkout page
			if ($('body').hasClass('woocommerce-checkout')) {
				$('body').trigger('update_checkout');
			}
		},

		/**
		 * Format address data for copying
		 */
		formatAddressData: function(data, format) {
			switch (format) {
				case 'json':
					return JSON.stringify(data, null, 2);

				case 'csv':
					var csv = '';
					Object.keys(data).forEach(function(key) {
						if (data[key]) {
							csv += key + ',"' + data[key].replace(/"/g, '""') + '"\n';
						}
					});
					return csv;

				case 'formatted':
				default:
					var formatted = '';
					
					// Name line
					if (data.first_name || data.last_name) {
						formatted += (data.first_name || '') + ' ' + (data.last_name || '') + '\n';
					}
					
					// Company line
					if (data.company) {
						formatted += data.company + '\n';
					}
					
					// Address lines
					if (data.address_1) {
						formatted += data.address_1 + '\n';
					}
					if (data.address_2) {
						formatted += data.address_2 + '\n';
					}
					
					// City, state, postcode line
					var cityLine = '';
					if (data.city) cityLine += data.city;
					if (data.state) cityLine += (cityLine ? ', ' : '') + data.state;
					if (data.postcode) cityLine += ' ' + data.postcode;
					if (cityLine) formatted += cityLine + '\n';
					
					// Country line
					if (data.country) {
						formatted += data.country + '\n';
					}
					
					// Contact info
					if (data.email) {
						formatted += data.email + '\n';
					}
					if (data.phone) {
						formatted += data.phone + '\n';
					}
					
					return formatted.trim();
			}
		},

		/**
		 * Copy text to clipboard
		 */
		copyToClipboard: function(text) {
			return new Promise(function(resolve, reject) {
				if (navigator.clipboard && navigator.clipboard.writeText) {
					// Modern clipboard API
					navigator.clipboard.writeText(text).then(resolve).catch(reject);
				} else {
					// Fallback for older browsers
					var $temp = $('<textarea>');
					$('body').append($temp);
					$temp.val(text).select();
					
					try {
						var success = document.execCommand('copy');
						$temp.remove();
						
						if (success) {
							resolve();
						} else {
							reject(new Error('Copy command failed'));
						}
					} catch (err) {
						$temp.remove();
						reject(err);
					}
				}
			});
		},

		/**
		 * Show paste modal
		 */
		showPasteModal: function($tools) {
			var $modal = $('<div class="b2bsk-paste-modal">' +
				'<div class="b2bsk-paste-modal-content">' +
					'<h4>' + b2bsk_address_tools.i18n.clipboard_prompt + '</h4>' +
					'<textarea class="b2bsk-paste-textarea" placeholder="' + b2bsk_address_tools.i18n.paste_placeholder + '"></textarea>' +
					'<div class="b2bsk-paste-buttons">' +
						'<button type="button" class="b2bsk-paste-apply">' + b2bsk_address_tools.i18n.apply + '</button>' +
						'<button type="button" class="b2bsk-paste-cancel">' + b2bsk_address_tools.i18n.cancel + '</button>' +
					'</div>' +
				'</div>' +
			'</div>');

			$modal.data('tools', $tools);
			$('body').append($modal);
			
			// Focus on textarea
			$modal.find('.b2bsk-paste-textarea').focus();
		},

		/**
		 * Hide paste modal
		 */
		hidePasteModal: function() {
			$('.b2bsk-paste-modal').remove();
		},

		/**
		 * Show message
		 */
		showMessage: function($container, type, message) {
			var $message = $('<div class="b2bsk-address-message ' + type + '">' + message + '</div>');
			
			// Remove existing messages
			$container.find('.b2bsk-address-message').remove();
			
			// Add new message
			$container.append($message);
			
			// Auto-hide after 3 seconds
			setTimeout(function() {
				$message.fadeOut('slow', function() {
					$(this).remove();
				});
			}, 3000);
		}
	};

	/**
	 * Initialize when document is ready
	 */
	$(document).ready(function() {
		GuestConversion.init();
		AddressTools.init();
	});

	// Export for potential external use
	window.B2BSKGuestConversion = GuestConversion;
	window.B2BSKAddressTools = AddressTools;

})(jQuery);
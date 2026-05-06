/**
 * B2B Sales Kit Email Admin JavaScript
 */

(function($) {
	'use strict';

	/**
	 * Email Admin functionality
	 */
	var EmailAdmin = {
		
		/**
		 * Initialize the email admin functionality
		 */
		init: function() {
			this.bindEvents();
		},

		/**
		 * Bind events
		 */
		bindEvents: function() {
			$('#b2bsk-test-email-form').on('submit', this.handleTestEmail);
		},

		/**
		 * Handle test email form submission
		 */
		handleTestEmail: function(e) {
			e.preventDefault();
			
			var $form = $(this);
			var $spinner = $('#test-email-spinner');
			var $result = $('#test-email-result');
			var $button = $form.find('button[type="submit"]');
			
			// Show spinner and disable button
			$spinner.addClass('is-active');
			$button.prop('disabled', true);
			$result.hide().removeClass('success error');
			
			// Get form data
			var formData = {
				action: 'b2b_sales_kit_test_email',
				test_email_address: $('#test_email_address').val(),
				test_email_type: $('#test_email_type').val(),
				test_email_nonce: $('input[name="test_email_nonce"]').val()
			};
			
			// Send AJAX request
			$.post(b2bskEmailAdmin.ajax_url, formData)
				.done(function(response) {
					if (response.success) {
						EmailAdmin.showResult('success', response.data || b2bskEmailAdmin.strings.success);
					} else {
						EmailAdmin.showResult('error', response.data || b2bskEmailAdmin.strings.error);
					}
				})
				.fail(function() {
					EmailAdmin.showResult('error', b2bskEmailAdmin.strings.error);
				})
				.always(function() {
					// Hide spinner and re-enable button
					$spinner.removeClass('is-active');
					$button.prop('disabled', false);
				});
		},

		/**
		 * Show result message
		 */
		showResult: function(type, message) {
			var $result = $('#test-email-result');
			$result
				.removeClass('success error')
				.addClass(type)
				.text(message)
				.slideDown();
		}
	};

	/**
	 * Email Configuration Helper
	 */
	var EmailConfigHelper = {
		
		/**
		 * Initialize helper functionality
		 */
		init: function() {
			this.addQuickLinks();
		},

		/**
		 * Add quick links for common email configurations
		 */
		addQuickLinks: function() {
			var quickLinksHTML = '<div class="b2bsk-quick-links">' +
				'<h3>' + 'Quick Configuration Links' + '</h3>' +
				'<ul>' +
				'<li><a href="' + 'admin.php?page=wc-settings&tab=email' + '">' + 'WooCommerce Email Settings' + '</a></li>' +
				'<li><a href="' + 'admin.php?page=wc-settings&tab=email&section=wc_email_customer_new_account' + '">' + 'Customer Account Emails' + '</a></li>' +
				'<li><a href="' + 'options-general.php' + '">' + 'WordPress General Settings' + '</a></li>' +
				'</ul>' +
				'</div>';
			
			$('.b2bsk-email-info').after(quickLinksHTML);
		}
	};

	/**
	 * Status Indicator Enhancement
	 */
	var StatusIndicator = {
		
		/**
		 * Initialize status indicators
		 */
		init: function() {
			this.enhanceStatusDisplay();
		},

		/**
		 * Enhance status display with visual indicators
		 */
		enhanceStatusDisplay: function() {
			$('.wp-list-table tbody tr').each(function() {
				var $row = $(this);
				var $statusCell = $row.find('td:nth-child(3)');
				var statusText = $statusCell.text().trim();
				
				var indicatorClass = statusText.toLowerCase() === 'enabled' ? 'enabled' : 'disabled';
				var indicator = '<span class="email-status-indicator ' + indicatorClass + '"></span>';
				
				$statusCell.prepend(indicator);
			});
		}
	};

	/**
	 * Documentation Links
	 */
	var DocumentationHelper = {
		
		/**
		 * Initialize documentation helper
		 */
		init: function() {
			this.addHelpText();
		},

		/**
		 * Add helpful text and links
		 */
		addHelpText: function() {
			// Add help text to test email section
			var helpText = '<p class="description">' +
				'<strong>Note:</strong> Test emails use simplified content and may not reflect the exact styling of actual notifications. ' +
				'For full testing, trigger the actual events (e.g., approve a customer account) to see the complete email formatting.' +
				'</p>';
			
			$('.b2bsk-email-test .form-table').after(helpText);
		}
	};

	// Initialize when document is ready
	$(document).ready(function() {
		EmailAdmin.init();
		EmailConfigHelper.init();
		StatusIndicator.init();
		DocumentationHelper.init();
	});

})(jQuery);
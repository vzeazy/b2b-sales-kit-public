/**
 * B2B Sales Kit Group Command Center Admin JavaScript
 *
 * @package B2B Sales Kit
 * @since 1.0.0
 */

(function ($) {
	'use strict';

	var B2BSKCommandCenter = {
		/**
		 * Initialize the command center.
		 */
		init: function () {
			this.bindEvents();

			// Listen for global tab activation events
			$(document).on('b2bsk:tab:activated', this.handleTabActivation.bind(this));

			// Initialize the first tab on page load
			setTimeout(function () {
				// Trigger initial tab activation if no hash is present
				if (!window.location.hash) {
					var $firstTab = $('#b2bsk-command-center-tabs .b2bsk-tab.active');
					if ($firstTab.length) {
						var target = $firstTab.attr('href');
						if (target) {
							B2BSKCommandCenter.handleTabActivation(target);
						}
					}
				}
			}, 100);
		},

		/**
		 * Handle tab-specific activation logic (data loading, initialization).
		 * @param {Object} event - Event object or target string for direct calls
		 * @param {Object} data - Tab data from global tab system (optional)
		 */
		handleTabActivation: function (event, data) {
			var self = this;
			var target;

			// Handle both event-based calls and direct string calls
			if (typeof event === 'string') {
				target = event; // Direct call with target string
			} else if (data && data.targetId) {
				target = data.targetId; // Event-based call
			} else {
				return; // No valid target
			}

			if (target === '#visibility') {
				this.loadVisibilityProducts();
			} else if (target === '#offers') {
				this.loadGroupOffers();
			} else if (target === '#create_order') {
				// Initialize customer select when tab becomes active
				setTimeout(function () {
					if (!self.customersLoaded) {
						self.initCustomerSelect2();
					}
				}, 300);
			} else if (target === '#members') {
				// Load members data with slight delay for proper tab transition
				setTimeout(function () {
					self.loadMembersData();
				}, 100);
			}

			// Trigger custom event for other scripts to listen to
			$(document).trigger('b2bsk:tabActivated', [target]);
		},

		/**
		 * Bind event handlers.
		 */
		bindEvents: function () {
			var self = this;

			// Group switcher functionality
			this.initGroupSwitcher();

			// Members tab events
			$('#members-search').on('keypress', function (e) {
				if (e.which === 13) {
					self.loadMembersData();
				}
			});

			// Handle members search clearing
			$('#members-search').on('input', function () {
				if ($(this).val().trim() === '') {
					self.loadMembersData();
				}
			});

			$('#members-filter-btn').on('click', function () {
				self.loadMembersData();
			});


			// Members table sorting
			$(document).on('click', '.members-table .column-sortable a', function (e) {
				e.preventDefault();
				var $link = $(this);
				var orderby = $link.data('orderby');
				var order = $link.hasClass('desc') ? 'asc' : 'desc';

				// Update sort indicators
				$('.members-table .column-sortable').removeClass('sorted asc desc');
				$link.closest('.column-sortable').addClass('sorted ' + order);
				$link.removeClass('asc desc').addClass(order);

				self.loadMembersData(1, orderby, order);
			});

			// Members pagination
			$(document).on('click', '.members-pagination a', function (e) {
				e.preventDefault();
				var page = $(this).data('page');
				self.loadMembersData(page);
			});

			// Individual member actions
			$(document).on('click', '.remove-member-link', function (e) {
				e.preventDefault();
				var userId = $(this).data('user-id');
				var userName = $(this).data('user-name');

				if (!confirm('Are you sure you want to remove ' + userName + ' from this group?')) {
					return;
				}

				self.removeMemberFromGroup(userId);
			});

			// Individual assign to B2B group action for B2C customers
			$(document).on('click', '.assign-member-link', function (e) {
				e.preventDefault();
				var userId = $(this).data('user-id');
				var userName = $(this).data('user-name');

				self.showAssignToGroupModal(userId, userName);
			});

			// Bulk actions
			$(document).on('click', '#doaction, #doaction2', function (e) {
				e.preventDefault();
				var $button = $(this);
				var action = $button.prev('select').val();

				if (action === 'remove_from_group') {
					self.handleBulkRemoveMembers();
				} else if (action === 'move_to_b2b') {
					self.handleBulkMoveToB2B();
				}
			});

			// Show/hide target group selector for B2C (both top and bottom)
			$(document).on('change', '#bulk-action-selector-top, #bulk-action-selector-bottom', function () {
				var action = $(this).val();
				var isTop = $(this).attr('id') === 'bulk-action-selector-top';
				var $targetGroupSelector = isTop ? $('#target-group-selector') : $('#target-group-selector-bottom');

				if (action === 'move_to_b2b') {
					$targetGroupSelector.show();
				} else {
					$targetGroupSelector.hide();
				}
			});

			// Select all checkbox
			$(document).on('change', '.members-table thead input[type="checkbox"]', function () {
				var checked = $(this).prop('checked');
				$('.members-table tbody input[type="checkbox"]').prop('checked', checked);
			});

			// Individual checkbox changes
			$(document).on('change', '.members-table tbody input[type="checkbox"]', function () {
				var allChecked = $('.members-table tbody input[type="checkbox"]').length === $('.members-table tbody input[type="checkbox"]:checked').length;
				$('.members-table thead input[type="checkbox"]').prop('checked', allChecked);
			});

			// Visibility tab events
			$('#visibility-filter-btn').on('click', function () {
				self.loadVisibilityProducts();
			});

			$('#visibility-search').on('keypress', function (e) {
				if (e.which === 13) {
					self.loadVisibilityProducts();
				}
			});

			// Handle visibility search clearing
			$('#visibility-search').on('input', function () {
				if ($(this).val().trim() === '') {
					self.loadVisibilityProducts();
				}
			});


			// Dual listbox actions
			$('#add-to-visible').on('click', function () {
				self.moveSelectedProducts('add');
			});

			$('#remove-from-visible').on('click', function () {
				self.moveSelectedProducts('remove');
			});

			// Tab switching is now handled by global admin-tabs.js

			// Quick action button events - trigger proper tab activation
			$(document).on('click', '.quick-action-btn', function (e) {
				e.preventDefault();
				var target = $(this).attr('href');

				// Use global tab system to activate the tab
				if (target && window.B2BSKTabs) {
					var targetId = target.replace('#', '');
					window.B2BSKTabs.setActive(targetId);
				}
			});

			// Shop as Group events
			$(document).on('click', '#start-impersonation', function () {
				var groupId = $(this).data('group-id');
				if (groupId) {
					self.startImpersonation(groupId);
				}
			});

			// Quick action buttons (duplicate handler - remove this one)
			// This is handled above in the first quick-action-btn handler

			// Quick edit group title events
			$('#edit-group-title').on('click', function () {
				self.startEditGroupTitle();
			});

			$('#save-group-title').on('click', function () {
				self.saveGroupTitle();
			});

			$('#cancel-group-title').on('click', function () {
				self.cancelEditGroupTitle();
			});

			$('#group-title-input').on('keypress', function (e) {
				if (e.which === 13) {
					self.saveGroupTitle();
				} else if (e.which === 27) {
					self.cancelEditGroupTitle();
				}
			});

			// Initialize Create Order tab functionality
			this.initCreateOrderTab();

			// Warn on unsaved changes
			window.onbeforeunload = function () {
				if ($('.is-dirty').length > 0) {
					return b2bsk_command_center.i18n.unsaved_changes;
				}
			};
		},

		/**
		 * Show a notice in the command center UI.
		 *
		 * @param {string} message Notice message.
		 * @param {string} type Notice type.
		 */
		showNotice: function (message, type) {
			type = type || 'info';
			var noticeClass = 'notice-' + type;
			var $notice = $('<div class="notice ' + noticeClass + ' is-dismissible"><p>' + message + '</p><button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button></div>');

			// Remove any existing notices first
			$('.wrap .notice, .b2bsk-admin-notice').remove();

			// Check if we're in the Create Order tab and place notice there
			var $activeTab = $('.b2bsk-tab-content:visible');
			var $createOrderTab = $('#create_order');
			var $target = null;

			// If Create Order tab is active, place notice within it
			if ($createOrderTab.length && $createOrderTab.is(':visible')) {
				// Specifically target the order actions panel where the buttons are
				var $orderActionsPanel = $('#order-actions-panel');

				if ($orderActionsPanel.length && $orderActionsPanel.is(':visible')) {
					// Place notice right after the h4 heading in the order actions panel
					var $heading = $orderActionsPanel.find('h4').first();
					if ($heading.length) {
						$heading.after($notice);
					} else {
						// Fallback: prepend to order actions panel
						$orderActionsPanel.prepend($notice);
					}
				} else {
					// If order actions panel not visible, place at top of create order tab
					$createOrderTab.prepend($notice);
				}
			} else {
				// For other tabs or general notices, use original placement logic
				var selectors = [
					'.wrap h1',
					'.wrap .wp-header-end',
					'.wrap .page-title-action',
					'#b2bsk-command-center',
					'.wrap'
				];

				for (var i = 0; i < selectors.length; i++) {
					$target = $(selectors[i]).first();
					if ($target.length) {
						break;
					}
				}

				if ($target.length) {
					if (selectors[i] === '.wrap') {
						$target.prepend($notice);
					} else {
						$target.after($notice);
					}
				} else {
					// Fallback: insert at very top of body
					$('body').prepend($notice);
				}
			}

			// Add class for easier identification
			$notice.addClass('b2bsk-admin-notice');

			// Trigger animation after a brief delay
			setTimeout(function () {
				$notice.addClass('show');

				// If notice is in Create Order tab, scroll it into view
				if ($createOrderTab.length && $createOrderTab.is(':visible') && $notice.offset()) {
					// Smooth scroll to notice
					var noticeTop = $notice.offset().top - 100; // 100px offset for header

					// Only scroll if notice is not already in viewport
					var scrollTop = $(window).scrollTop();
					var windowHeight = $(window).height();
					var noticeBottom = noticeTop + $notice.outerHeight();

					if (noticeTop < scrollTop || noticeBottom > scrollTop + windowHeight) {
						$('html, body').animate({
							scrollTop: noticeTop
						}, 300);
					}
				}
			}, 50);

			// Auto-dismiss after 5 seconds with smooth animation
			setTimeout(function () {
				$notice.removeClass('show');
				setTimeout(function () {
					$notice.remove();
				}, 300); // Wait for CSS transition to complete
			}, 5000);

			// Make dismissible with smooth animation
			$notice.on('click', '.notice-dismiss', function () {
				$notice.removeClass('show');
				setTimeout(function () {
					$notice.remove();
				}, 300); // Wait for CSS transition to complete
			});
		},

		/**
		 * Start impersonation session.
		 *
		 * @param {number} groupId Group ID to impersonate.
		 */
		startImpersonation: function (groupId) {
			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'start_impersonation',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.start_impersonation,
				group_id: groupId
			};

			var $button = $('#start-impersonation');
			$button.prop('disabled', true).addClass('b2bsk-loading');
			$button.find('.dashicons').removeClass('dashicons-visibility').addClass('dashicons-update').addClass('spin');

			$.post(b2bsk_command_center.ajax_url, data, function (response) {
				if (response.success) {
					// Show success message
					B2BSKCommandCenter.showNotice(response.data.message, 'success');

					// Open store in new tab
					window.open(response.data.redirect_url, '_blank');

					// Reset button after short delay
					setTimeout(function () {
						$button.prop('disabled', false).removeClass('b2bsk-loading');
						$button.find('.dashicons').removeClass('dashicons-update spin').addClass('dashicons-visibility');
					}, 2000);
				} else {
					B2BSKCommandCenter.showNotice(response.data.message || 'Failed to start impersonation', 'error');
					$button.prop('disabled', false).removeClass('b2bsk-loading');
					$button.find('.dashicons').removeClass('dashicons-update spin').addClass('dashicons-visibility');
				}
			}).fail(function () {
				B2BSKCommandCenter.showNotice('Network error. Please try again.', 'error');
				$button.prop('disabled', false).removeClass('b2bsk-loading');
				$button.find('.dashicons').removeClass('dashicons-update spin').addClass('dashicons-visibility');
			});
		},

		/**
		 * End impersonation session.
		 */
		endImpersonation: function () {
			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'end_impersonation',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.end_impersonation
			};

			$.post(b2bsk_command_center.ajax_url, data, function (response) {
				if (response.success) {
					// Reload page to reflect changes
					window.location.reload();
				} else {
					alert(response.data.message || 'Failed to end impersonation');
				}
			}).fail(function () {
				alert('Network error. Please try again.');
			});
		},

		/**
		 * Initialize Create Order/Quote functionality.
		 */
		startEditGroupTitle: function () {
			$('#group-title-display').hide();
			$('#edit-group-title').hide();
			$('#group-title-edit').removeClass('hidden').show();
			$('#group-title-input').focus().select();
		},

		/**
		 * Cancel editing group title.
		 */
		cancelEditGroupTitle: function () {
			var originalTitle = $('#group-title-display').text();
			$('#group-title-input').val(originalTitle);
			$('#group-title-edit').hide().addClass('hidden');
			$('#group-title-display').show();
			$('#edit-group-title').show();
		},

		/**
		 * Save group title via AJAX.
		 */
		saveGroupTitle: function () {
			var self = this;
			var newTitle = $('#group-title-input').val().trim();
			var originalTitle = $('#group-title-display').text();

			if (!newTitle) {
				alert('Group name cannot be empty.');
				return;
			}

			if (newTitle === originalTitle) {
				this.cancelEditGroupTitle();
				return;
			}

			// Disable buttons during save
			$('#save-group-title, #cancel-group-title').prop('disabled', true);
			$('#save-group-title').text('Saving...');

			$.ajax({
				url: ajaxurl,
				type: 'POST',
				data: {
					action: 'b2bsk_command_center_action',
					sub_action: 'update_group_name',
					group_id: b2bsk_command_center.group_id,
					group_name: newTitle,
					security: b2bsk_command_center.nonces.command_center,
					nonce: b2bsk_command_center.nonces.update_group_name
				},
				success: function (response) {
					if (response.success) {
						// Update all instances of the group name
						$('#group-title-display').text(newTitle);
						$('#group-title-input').val(newTitle);

						// Update page title if needed
						document.title = document.title.replace(originalTitle, newTitle);

						// Show success feedback
						self.showNotice('Group name updated successfully!', 'success');

						// Exit edit mode
						self.cancelEditGroupTitle();
					} else {
						alert('Error updating group name: ' + (response.data.message || 'Unknown error'));
					}
				},
				error: function () {
					alert('Network error. Please try again.');
				},
				complete: function () {
					// Re-enable buttons
					$('#save-group-title, #cancel-group-title').prop('disabled', false);
					$('#save-group-title').text('Save');
				}
			});
		},

		/**
		 * Format price for display.
		 *
		 * @param {number|string} price Price value.
		 * @return {string} Formatted price.
		 */
		formatPrice: function (price) {
			if (!price || price === '0' || price === '') {
				return 'Not set';
			}

			var numPrice = parseFloat(price);
			if (isNaN(numPrice)) {
				return 'Invalid price';
			}

			// Use WooCommerce currency settings if available
			if (typeof b2bsk_command_center !== 'undefined' && b2bsk_command_center.currency) {
				var currency = b2bsk_command_center.currency;
				var symbol = currency.symbol || '$';
				var decimals = parseInt(currency.decimals) || 2;
				var decimalSep = currency.decimal_separator || '.';
				var thousandSep = currency.thousand_separator || ',';
				var position = currency.position || 'left';

				// Format the number
				var formattedPrice = numPrice.toFixed(decimals);

				// Add thousand separators if needed
				if (thousandSep) {
					var parts = formattedPrice.split('.');
					parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousandSep);
					formattedPrice = parts.join(decimalSep);
				}

				// Position the currency symbol
				switch (position) {
					case 'left':
						return symbol + formattedPrice;
					case 'right':
						return formattedPrice + symbol;
					case 'left_space':
						return symbol + ' ' + formattedPrice;
					case 'right_space':
						return formattedPrice + ' ' + symbol;
					default:
						return symbol + formattedPrice;
				}
			}

			// Fallback formatting
			return '$' + numPrice.toFixed(2);
		},

		/**
		 * Initialize group switcher functionality.
		 */
		initGroupSwitcher: function () {
			var self = this;

			// Enable/disable Go button based on selection
			$('#group-switcher-select').on('change', function () {
				var selectedValue = $(this).val();
				$('#group-switcher-go').prop('disabled', !selectedValue);
			});

			// Handle group switch button click
			$('#group-switcher-go').on('click', function () {
				var selectedGroupId = $('#group-switcher-select').val();
				if (selectedGroupId) {
					self.switchToGroup(selectedGroupId);
				}
			});

			// Handle Enter key on dropdown
			$('#group-switcher-select').on('keypress', function (e) {
				if (e.which === 13) { // Enter key
					var selectedValue = $(this).val();
					if (selectedValue) {
						self.switchToGroup(selectedValue);
					}
				}
			});
		},

		/**
		 * Switch to a different group.
		 * @param {string} groupId - The ID of the group to switch to
		 */
		switchToGroup: function (groupId) {
			// Show loading state
			$('#group-switcher-go').prop('disabled', true).html(
				'<span class="dashicons dashicons-update-alt" style="animation: spin 1s linear infinite;"></span> ' +
				'Switching...'
			);

			// Build the new Command Center URL
			var baseUrl = window.location.href.split('?')[0]; // Remove query parameters
			var newUrl = baseUrl + '?page=b2b-sales-kit-group-command-center&group_id=' + encodeURIComponent(groupId);

			// Preserve the current tab hash if present
			var currentHash = window.location.hash;
			if (currentHash) {
				newUrl += currentHash;
			}

			// Navigate to the new group's Command Center
			window.location.href = newUrl;
		}

	};

	if (window.B2BSKGroupCommandCenterMembers) {
		$.extend(B2BSKCommandCenter, window.B2BSKGroupCommandCenterMembers);
	}

	if (window.B2BSKGroupCommandCenterPricingVisibility) {
		$.extend(B2BSKCommandCenter, window.B2BSKGroupCommandCenterPricingVisibility);
	}

	if (window.B2BSKGroupCommandCenterCreateOrder) {
		$.extend(B2BSKCommandCenter, window.B2BSKGroupCommandCenterCreateOrder);
	}

	// Expose to global scope so inline scripts can access it
	window.B2BSKCommandCenter = B2BSKCommandCenter;

	// Initialize when ready
	$(document).ready(function () {
		B2BSKCommandCenter.init();
	});

})(jQuery);

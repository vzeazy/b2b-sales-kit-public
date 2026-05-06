/**
 * Group Command Center members extension.
 */
(function ($, window) {
	'use strict';

	window.B2BSKGroupCommandCenterMembers = {
		loadMembersData: function (page, orderby, order) {
			page = page || 1;
			orderby = orderby || 'display_name';
			order = order || 'asc';

			// Check if b2bsk_command_center is available
			if (typeof b2bsk_command_center === 'undefined') {
				console.error('Configuration error: b2bsk_command_center not available');
				return;
			}

			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'get_members',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.get_members,
				group_id: b2bsk_command_center.group_id,
				paged: page,
				orderby: orderby,
				order: order,
				search: $('#members-search').val()
			};

			// Show loading state
			var $tbody = $('.members-table tbody');
			var colCount = $('.members-table thead th').length;
			$tbody.html('<tr><td colspan="' + colCount + '" class="loading">' + (b2bsk_command_center.i18n.loading || 'Loading members...') + '</td></tr>');

			$.post(ajaxurl, data, function (response) {
				if (response.success && response.data) {
					if (response.data.members && response.data.members.length > 0) {
						// Ensure we have the proper table structure (restore if replaced by empty state)
						B2BSKCommandCenter.ensureMembersTableStructure();

						// Build table rows
						var html = '';
						$.each(response.data.members, function (index, member) {
							// Use customer_name if available (billing name), fallback to display_name
							var displayName = member.customer_name || member.display_name;
							var usernameHint = (member.customer_name && member.customer_name !== member.display_name)
								? ' <span class="member-username">(@' + member.display_name + ')</span>'
								: '';
							var companyLine = member.company
								? '<div class="member-company">' + member.company + '</div>'
								: '';

							html += '<tr>';
							html += '<td><input type="checkbox" name="member[]" value="' + member.ID + '" /></td>';
							html += '<td class="column-name column-primary">';
							html += '<strong><a href="' + (b2bsk_command_center.admin_url || '/wp-admin/') + 'user-edit.php?user_id=' + member.ID + '" target="_blank">' + displayName + '</a></strong>' + usernameHint;
							html += companyLine;
							html += '<div class="row-actions">';
							html += '<span class="edit"><a href="' + (b2bsk_command_center.admin_url || '/wp-admin/') + 'user-edit.php?user_id=' + member.ID + '" target="_blank">Edit</a> | </span>';
							if (parseInt(member.order_count) > 0) {
								html += '<span class="view-orders"><a href="' + (b2bsk_command_center.admin_url || '/wp-admin/') + 'edit.php?post_type=shop_order&_customer_user=' + member.ID + '" target="_blank">View Orders (' + member.order_count + ')</a> | </span>';
							}

							// Different actions for B2C vs B2B groups
							if (b2bsk_command_center.group_id === 'b2c') {
								html += '<span class="assign-to-group"><a href="#" class="assign-member-link" data-user-id="' + member.ID + '" data-user-name="' + displayName + '">Assign to B2B Group</a></span>';
							} else {
								html += '<span class="remove"><a href="#" class="remove-member-link submitdelete" data-user-id="' + member.ID + '" data-user-name="' + displayName + '">Remove from Group</a></span>';
							}
							html += '</div>';
							html += '</td>';
							// Email + Phone column
							html += '<td>';
							html += '<div class="member-email">' + member.user_email + '</div>';
							if (member.phone) {
								html += '<div class="member-phone"><a href="tel:' + member.phone + '">' + member.phone + '</a></div>';
							}
							html += '</td>';
							html += '<td>' + (member.total_spent || '$0.00') + '</td>';
							html += '<td>' + (member.order_count || '0') + '</td>';
							html += '<td>' + (member.last_active || 'Never') + '</td>';
							html += '<td>' + (member.date_added || 'Unknown') + '</td>';
							html += '</tr>';
						});

						$('.members-table tbody').html(html);

						// Update pagination if provided
						if (response.data.pagination) {
							B2BSKCommandCenter.updateMembersPagination(response.data.pagination);
						}
					} else {
						// Show empty state - replace the entire section
						B2BSKCommandCenter.showMembersEmptyState();
					}
				} else {
					$tbody.html('<tr><td colspan="' + colCount + '" class="error">Error loading members: ' + (response.data && response.data.message ? response.data.message : 'Unknown error') + '</td></tr>');
				}
			}).fail(function (jqXHR, textStatus, errorThrown) {
				// Enhanced error logging for debugging
				console.error('Members AJAX failed:', {
					status: jqXHR.status,
					statusText: jqXHR.statusText,
					textStatus: textStatus,
					errorThrown: errorThrown,
					responseText: jqXHR.responseText ? jqXHR.responseText.substring(0, 500) : 'No response'
				});
				var errorMsg = 'Network error loading members.';
				if (jqXHR.status === 0) {
					errorMsg = 'Connection failed. Check if admin-ajax.php is accessible.';
				} else if (jqXHR.status === 403) {
					errorMsg = 'Access denied (403). Security check may have failed.';
				} else if (jqXHR.status === 500) {
					errorMsg = 'Server error (500). Check PHP error logs.';
				} else if (textStatus === 'parsererror') {
					errorMsg = 'Invalid JSON response. Server may have output unexpected content.';
					console.error('Response causing parse error:', jqXHR.responseText);
				}
				$tbody.html('<tr><td colspan="' + colCount + '" class="error">' + errorMsg + '</td></tr>');
			});
		},

		/**
		 * Show helpful empty state when no members found.
		 */
		showMembersEmptyState: function () {
			// Find the "Current Members" section and replace it with empty state
			var $currentMembersSection = $('.members-section').has('h4').filter(function () {
				return $(this).find('h4').text().trim().indexOf('Current Members') !== -1;
			});

			if ($currentMembersSection.length === 0) {
				// Fallback to table body if section not found
				var $tbody = $('.members-table tbody');
				var colCount = $('.members-table thead th').length;
				$tbody.html('<tr><td colspan="' + colCount + '" class="no-members-found">No members found in this group.</td></tr>');
				return;
			}

			// Create compact empty state
			var html = '<div class="members-section members-empty-state">';
			html += '<div class="empty-state-container">';
			html += '<div class="empty-state-icon">';
			html += '<span class="dashicons dashicons-groups"></span>';
			html += '</div>';
			html += '<h3>No Members in This Group Yet</h3>';
			html += '<p class="empty-state-description">Use the "Add New Members" section above to get started.</p>';

			html += '<div class="empty-state-actions">';
			html += '<h4>Quick Options:</h4>';
			html += '<div class="action-grid">';
			html += '<div class="action-item">';
			html += '<span class="dashicons dashicons-search"></span>';
			html += '<div class="action-item-content">';
			html += '<strong>Search existing users</strong>';
			html += '<p>- find customers to add to this group</p>';
			html += '</div>';
			html += '</div>';
			html += '<div class="action-item">';
			html += '<span class="dashicons dashicons-admin-users"></span>';
			html += '<div class="action-item-content">';
			html += '<strong>Import from other groups</strong>';
			html += '<p>- move users between customer groups</p>';
			html += '</div>';
			html += '</div>';
			html += '<div class="action-item">';
			html += '<span class="dashicons dashicons-email-alt"></span>';
			html += '<div class="action-item-content">';
			html += '<strong>Invite new customers</strong>';
			html += '<p>- send B2B registration invitations</p>';
			html += '</div>';
			html += '</div>';
			html += '</div>';
			html += '</div>';

			html += '<div class="empty-state-help">';
			html += '<p><strong>Tip:</strong> Group members inherit pricing, visibility, and payment settings.</p>';
			html += '</div>';
			html += '</div>';
			html += '</div>';

			$currentMembersSection.replaceWith(html);
		},

		/**
		 * Ensure the members table structure exists (restore if replaced by empty state).
		 */
		ensureMembersTableStructure: function () {
			// Check if we currently have an empty state instead of the table
			if ($('.members-empty-state').length > 0) {
				// We need to restore the table structure
				var tableHtml = '<div class="members-section">';
				tableHtml += '<h4>Current Members</h4>';
				tableHtml += '<div class="members-controls">';
				tableHtml += '<div class="members-filters">';
				tableHtml += '<input type="search" id="members-search" placeholder="Search members..." />';
				tableHtml += '<button type="button" id="members-filter-btn" class="button">Search</button>';
				tableHtml += '</div>';
				tableHtml += '</div>';
				tableHtml += '<div class="members-list-container">';
				tableHtml += '<div class="tablenav top">';
				tableHtml += '<div class="alignleft actions bulkactions">';
				tableHtml += '<label for="bulk-action-selector-top" class="screen-reader-text">Select bulk action</label>';
				tableHtml += '<select name="action" id="bulk-action-selector-top">';
				tableHtml += '<option value="-1">Bulk Actions</option>';
				tableHtml += '<option value="remove_from_group">Remove from Group</option>';
				tableHtml += '</select>';
				tableHtml += '<input type="submit" id="doaction" class="button action" value="Apply">';
				tableHtml += '</div>';
				tableHtml += '<br class="clear">';
				tableHtml += '</div>';
				tableHtml += '<table class="wp-list-table widefat fixed striped members-table">';
				tableHtml += '<thead>';
				tableHtml += '<tr>';
				tableHtml += '<td id="cb" class="manage-column column-cb check-column"><input type="checkbox" /></td>';
				tableHtml += '<th scope="col" id="name" class="manage-column column-name column-primary sortable desc">';
				tableHtml += '<a href="#" data-orderby="display_name"><span>Customer Name</span><span class="sorting-indicator"></span></a>';
				tableHtml += '</th>';
				tableHtml += '<th scope="col" id="email" class="manage-column column-email sortable desc">';
				tableHtml += '<a href="#" data-orderby="user_email"><span>Email</span><span class="sorting-indicator"></span></a>';
				tableHtml += '</th>';
				tableHtml += '<th scope="col" id="total_spent" class="manage-column column-total_spent sortable desc">';
				tableHtml += '<a href="#" data-orderby="total_spent"><span>Total Spent</span><span class="sorting-indicator"></span></a>';
				tableHtml += '</th>';
				tableHtml += '<th scope="col" id="orders" class="manage-column column-orders sortable desc">';
				tableHtml += '<a href="#" data-orderby="order_count"><span>Orders</span><span class="sorting-indicator"></span></a>';
				tableHtml += '</th>';
				tableHtml += '<th scope="col" id="last_active" class="manage-column column-last_active sortable desc">';
				tableHtml += '<a href="#" data-orderby="last_active"><span>Last Active</span><span class="sorting-indicator"></span></a>';
				tableHtml += '</th>';
				tableHtml += '<th scope="col" id="date_added" class="manage-column column-date_added sortable desc">';
				tableHtml += '<a href="#" data-orderby="date_added"><span>Date Added</span><span class="sorting-indicator"></span></a>';
				tableHtml += '</th>';
				tableHtml += '</tr>';
				tableHtml += '</thead>';
				tableHtml += '<tbody id="the-list"></tbody>';
				tableHtml += '</table>';
				tableHtml += '<div class="tablenav bottom">';
				tableHtml += '<div class="alignleft actions bulkactions">';
				tableHtml += '<label for="bulk-action-selector-bottom" class="screen-reader-text">Select bulk action</label>';
				tableHtml += '<select name="action2" id="bulk-action-selector-bottom">';
				tableHtml += '<option value="-1">Bulk Actions</option>';
				tableHtml += '<option value="remove_from_group">Remove from Group</option>';
				tableHtml += '</select>';
				tableHtml += '<input type="submit" id="doaction2" class="button action" value="Apply">';
				tableHtml += '</div>';
				tableHtml += '<div class="members-pagination"></div>';
				tableHtml += '<br class="clear">';
				tableHtml += '</div>';
				tableHtml += '</div>';
				tableHtml += '</div>';

				// Replace the empty state with the table structure
				$('.members-empty-state').replaceWith(tableHtml);
			}
		},

		/**
		 * Update members pagination.
		 */
		updateMembersPagination: function (pagination) {
			var html = '';

			if (pagination.totalPages > 1) {
				// Previous
				if (pagination.currentPage > 1) {
					html += '<a href="#" class="members-pagination-link" data-page="' + (pagination.currentPage - 1) + '">&laquo;</a>';
				}

				// Page numbers
				var startPage = Math.max(1, pagination.currentPage - 2);
				var endPage = Math.min(pagination.totalPages, pagination.currentPage + 2);

				for (var i = startPage; i <= endPage; i++) {
					if (i === pagination.currentPage) {
						html += '<span class="current">' + i + '</span>';
					} else {
						html += '<a href="#" class="members-pagination-link" data-page="' + i + '">' + i + '</a>';
					}
				}

				// Next
				if (pagination.currentPage < pagination.totalPages) {
					html += '<a href="#" class="members-pagination-link" data-page="' + (pagination.currentPage + 1) + '">&raquo;</a>';
				}
			}

			$('.members-pagination').html(html);
		},

		/**
		 * Remove individual member from group.
		 */
		removeMemberFromGroup: function (userId) {
			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'remove_group_members',
				security: b2bsk_command_center.nonces.command_center,
				group_id: b2bsk_command_center.group_id,
				user_ids: [userId]
			};

			$.post(ajaxurl, data, function (response) {
				if (response.success) {
					B2BSKCommandCenter.showNotice(response.data.message, 'success');
					B2BSKCommandCenter.loadMembersData(); // Refresh the table
				} else {
					B2BSKCommandCenter.showNotice(response.data.message || 'Failed to remove member', 'error');
				}
			}).fail(function () {
				B2BSKCommandCenter.showNotice('Network error removing member', 'error');
			});
		},

		/**
		 * Show modal to assign B2C customer to B2B group.
		 */
		showAssignToGroupModal: function (userId, userName) {
			// Check if we have any available B2B groups in the target group selector
			var $targetGroupSelector = $('#target-group-selector');

			if ($targetGroupSelector.length === 0 || $targetGroupSelector.find('option[value!=""]').length === 0) {
				B2BSKCommandCenter.showNotice('No B2B groups available for assignment', 'error');
				return;
			}

			// Remove any existing modal
			$('#b2bsk-assign-group-modal').remove();

			// Build dropdown options from the target group selector
			var optionsHtml = '<option value="">' + (b2bsk_command_center.i18n.select_group || 'Select a B2B Group...') + '</option>';
			$targetGroupSelector.find('option[value!=""]').each(function () {
				optionsHtml += '<option value="' + $(this).val() + '">' + $(this).text() + '</option>';
			});

			// Create modal HTML
			var modalHtml = '<div id="b2bsk-assign-group-modal" class="b2bsk-modal">' +
				'<div class="b2bsk-modal-overlay"></div>' +
				'<div class="b2bsk-modal-content b2bsk-assign-modal-content">' +
				'<div class="b2bsk-modal-header">' +
				'<h3><span class="dashicons dashicons-groups"></span> Assign to B2B Group</h3>' +
				'<button type="button" class="b2bsk-modal-close" aria-label="Close">&times;</button>' +
				'</div>' +
				'<div class="b2bsk-modal-body">' +
				'<p class="assign-modal-description">Select a B2B group to assign <strong>' + userName + '</strong> to:</p>' +
				'<div class="assign-modal-field">' +
				'<label for="assign-group-select" class="screen-reader-text">B2B Group</label>' +
				'<select id="assign-group-select" class="assign-group-dropdown">' + optionsHtml + '</select>' +
				'</div>' +
				'</div>' +
				'<div class="b2bsk-modal-footer">' +
				'<button type="button" class="button b2bsk-modal-cancel">Cancel</button>' +
				'<button type="button" class="button button-primary b2bsk-assign-confirm" disabled>' +
				'<span class="dashicons dashicons-yes"></span> Assign to Group' +
				'</button>' +
				'</div>' +
				'</div>' +
				'</div>';

			// Append modal to body
			$('body').append(modalHtml);

			var $modal = $('#b2bsk-assign-group-modal');
			var $select = $('#assign-group-select');
			var $confirmBtn = $modal.find('.b2bsk-assign-confirm');

			// Show modal with animation
			setTimeout(function () {
				$modal.addClass('b2bsk-modal-open');
				$select.focus();
			}, 10);

			// Enable/disable confirm button based on selection
			$select.on('change', function () {
				$confirmBtn.prop('disabled', !$(this).val());
			});

			// Close modal function
			function closeModal() {
				$modal.removeClass('b2bsk-modal-open');
				setTimeout(function () {
					$modal.remove();
				}, 200);
			}

			// Close on overlay click
			$modal.find('.b2bsk-modal-overlay').on('click', closeModal);

			// Close on X button click
			$modal.find('.b2bsk-modal-close').on('click', closeModal);

			// Close on Cancel button click
			$modal.find('.b2bsk-modal-cancel').on('click', closeModal);

			// Close on ESC key
			$(document).on('keydown.assignModal', function (e) {
				if (e.which === 27) {
					closeModal();
					$(document).off('keydown.assignModal');
				}
			});

			// Handle confirm button click
			$confirmBtn.on('click', function () {
				var targetGroupId = $select.val();
				if (!targetGroupId) {
					return;
				}

				var groupName = $select.find('option:selected').text();

				// Show loading state
				$confirmBtn.prop('disabled', true).html('<span class="dashicons dashicons-update b2bsk-spin"></span> Assigning...');

				var data = {
					action: 'b2bsk_command_center_action',
					sub_action: 'move_to_b2b_group',
					security: b2bsk_command_center.nonces.command_center,
					user_ids: [userId],
					target_group_id: targetGroupId
				};

				$.post(ajaxurl, data, function (response) {
					closeModal();
					$(document).off('keydown.assignModal');

					if (response.success) {
						B2BSKCommandCenter.showNotice(response.data.message || userName + ' has been assigned to ' + groupName, 'success');
						B2BSKCommandCenter.loadMembersData(); // Refresh the table
					} else {
						B2BSKCommandCenter.showNotice(response.data.message || 'Failed to assign customer', 'error');
					}
				}).fail(function () {
					closeModal();
					$(document).off('keydown.assignModal');
					B2BSKCommandCenter.showNotice('Network error assigning customer', 'error');
				});
			});
		},

		/**
		 * Handle bulk removal of members.
		 */
		handleBulkRemoveMembers: function () {
			var selectedMembers = [];
			$('.members-table tbody input[type="checkbox"]:checked').each(function () {
				selectedMembers.push($(this).val());
			});

			if (selectedMembers.length === 0) {
				B2BSKCommandCenter.showNotice('Please select members to remove', 'error');
				return;
			}

			var confirmMessage = selectedMembers.length === 1
				? 'Are you sure you want to remove this member from the group?'
				: 'Are you sure you want to remove these ' + selectedMembers.length + ' members from the group?';

			if (!confirm(confirmMessage)) {
				return;
			}

			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'remove_group_members',
				security: b2bsk_command_center.nonces.command_center,
				group_id: b2bsk_command_center.group_id,
				user_ids: selectedMembers
			};

			$.post(ajaxurl, data, function (response) {
				if (response.success) {
					B2BSKCommandCenter.showNotice(response.data.message, 'success');
					B2BSKCommandCenter.loadMembersData(); // Refresh the table
				} else {
					B2BSKCommandCenter.showNotice(response.data.message || 'Failed to remove members', 'error');
				}
			}).fail(function () {
				B2BSKCommandCenter.showNotice('Network error removing members', 'error');
			});
		},

		/**
		 * Handle bulk move to B2B group action.
		 */
		handleBulkMoveToB2B: function () {
			var selectedMembers = [];
			$('.members-table tbody input[type="checkbox"]:checked').each(function () {
				selectedMembers.push($(this).val());
			});

			if (selectedMembers.length === 0) {
				B2BSKCommandCenter.showNotice('Please select customers to move', 'error');
				return;
			}

			// Check both top and bottom target group selectors
			var targetGroupId = $('#target-group-selector').val();
			var $targetSelector = $('#target-group-selector');

			// If top selector is empty or not visible, check bottom selector
			if (!targetGroupId && $('#target-group-selector-bottom').length > 0) {
				targetGroupId = $('#target-group-selector-bottom').val();
				$targetSelector = $('#target-group-selector-bottom');
			}

			if (!targetGroupId) {
				B2BSKCommandCenter.showNotice('Please select a target B2B group', 'error');
				return;
			}

			var targetGroupName = $targetSelector.find('option:selected').text();
			var confirmMessage = selectedMembers.length === 1
				? 'Are you sure you want to move this customer to the "' + targetGroupName + '" B2B group?'
				: 'Are you sure you want to move these ' + selectedMembers.length + ' customers to the "' + targetGroupName + '" B2B group?';

			if (!confirm(confirmMessage)) {
				return;
			}

			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'move_to_b2b_group',
				security: b2bsk_command_center.nonces.command_center,
				user_ids: selectedMembers,
				target_group_id: targetGroupId
			};

			$.post(ajaxurl, data, function (response) {
				if (response.success) {
					B2BSKCommandCenter.showNotice(response.data.message, 'success');
					B2BSKCommandCenter.loadMembersData(); // Refresh the table
					// Hide both target group selectors and reset both bulk action dropdowns
					$('#target-group-selector, #target-group-selector-bottom').hide();
					$('#bulk-action-selector-top, #bulk-action-selector-bottom').val('-1');
				} else {
					B2BSKCommandCenter.showNotice(response.data.message || 'Failed to move customers', 'error');
				}
			}).fail(function () {
				B2BSKCommandCenter.showNotice('Network error moving customers', 'error');
			});
		},

		/**
		 * Load visibility products for dual listbox.
		 */
	};
}(jQuery, window));

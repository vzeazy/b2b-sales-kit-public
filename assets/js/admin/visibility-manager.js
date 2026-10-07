(function($) {
	'use strict';

	var B2BSKVisibilityManager = {
		isInitialized: false,
		eventNamespace: '.b2bskVisibilityManager',
		context: {
			group_id: 'b2c'
		},
		pagination: {
			currentPage: 1,
			perPage: 20,
			totalPages: 1,
			totalItems: 0
		},

		init: function() {
			var $interface = $('.visibility-manager-interface');
			if (!$interface.length || typeof b2bsk_visibility_manager === 'undefined') {
				return;
			}

			this.context.group_id = String($interface.data('context-id') || 'b2c');
			this.bindEvents();
			this.loadProducts(1);
			this.isInitialized = true;
		},

		bindEvents: function() {
			var self = this;
			var ns = this.eventNamespace;

			$(document).off(ns);

			$(document).on('click' + ns, '#visibility-filter-btn', function() {
				self.pagination.currentPage = 1;
				self.loadProducts(1);
			});

			$(document).on('change' + ns, '#visibility-filter-group', function() {
				self.context.group_id = String($(this).val() || 'b2c');
				self.pagination.currentPage = 1;
				self.loadProducts(1);
			});

			$(document).on('change' + ns, '#visibility-filter-category, #visibility-filter-status', function() {
				self.pagination.currentPage = 1;
				self.loadProducts(1);
			});

			$(document).on('keypress' + ns, '#visibility-search', function(e) {
				if (e.which === 13) {
					e.preventDefault();
					self.pagination.currentPage = 1;
					self.loadProducts(1);
				}
			});

			$(document).on('input' + ns, '#visibility-search', function() {
				if ($(this).val() === '') {
					self.pagination.currentPage = 1;
					self.loadProducts(1);
				}
			});

			$(document).on('click' + ns, '#visibility-pagination a', function(e) {
				e.preventDefault();
				var page = parseInt($(this).data('page'), 10);
				if (!isNaN(page) && page > 0) {
					self.loadProducts(page);
				}
			});

			$(document).on('click' + ns, '.visibility-toggle-btn', function(e) {
				e.preventDefault();
				self.toggleVisibility($(this));
			});

			$(document).on('change' + ns, '#visibility-select-all', function() {
				var checked = $(this).is(':checked');
				$('.visibility-row-check').prop('checked', checked);
				self.updateBulkSelectionState();
			});

			$(document).on('change' + ns, '.visibility-row-check', function() {
				self.syncSelectAllState();
				self.updateBulkSelectionState();
			});

			$(document).on('click' + ns, '#visibility-bulk-apply', function(e) {
				e.preventDefault();
				self.applyBulkAction();
			});

			$(document).on('change' + ns, '#visibility-bulk-action', function() {
				self.updateBulkSelectionState();
			});

			$(document).on('click' + ns, '.visibility-inspect-btn', function(e) {
				e.preventDefault();
				self.openInspectorModal($(this));
			});
		},

		loadProducts: function(page) {
			var self = this;
			var $tbody = $('#visibility-products-list');

			if (typeof page === 'number' && page > 0) {
				this.pagination.currentPage = page;
			}

			$tbody.html(
				'<tr><td colspan="6" class="loading"><span class="spinner is-active"></span> ' +
				this.escapeHtml(b2bsk_visibility_manager.strings.loading) +
				'</td></tr>'
			);

			$.ajax({
				url: b2bsk_visibility_manager.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_visibility_manager_get_products',
					group_id: this.context.group_id,
					category_id: $('#visibility-filter-category').val() || '',
					status_filter: $('#visibility-filter-status').val() || '',
					search: $('#visibility-search').val() || '',
					paged: this.pagination.currentPage,
					per_page: this.pagination.perPage,
					nonce: b2bsk_visibility_manager.nonce
				}
			}).done(function(response) {
				if (response.success && response.data) {
					$tbody.html(response.data.html || '<tr><td colspan="6" class="no-products">' + self.escapeHtml(b2bsk_visibility_manager.strings.no_products) + '</td></tr>');
					$('#visibility-select-all').prop('checked', false);
					self.updateBulkSelectionState();
					self.renderPagination(response.data.pagination || {});
				} else {
					$tbody.html('<tr><td colspan="6" class="error">' + self.escapeHtml((response.data && response.data.message) || b2bsk_visibility_manager.strings.error) + '</td></tr>');
					self.renderPagination({ total_items: 0, total_pages: 1, current_page: 1, per_page: self.pagination.perPage });
				}
			}).fail(function() {
				$tbody.html('<tr><td colspan="6" class="error">' + self.escapeHtml(b2bsk_visibility_manager.strings.error) + '</td></tr>');
				self.renderPagination({ total_items: 0, total_pages: 1, current_page: 1, per_page: self.pagination.perPage });
			});
		},

		toggleVisibility: function($button) {
			var self = this;
			var productId = parseInt($button.data('product-id'), 10);
			var action = String($button.data('action') || '');
			var $row = $button.closest('tr');

			if (!productId || (action !== 'show' && action !== 'hide')) {
				this.showNotice(b2bsk_visibility_manager.strings.error, 'error');
				return;
			}

			if (action === 'hide' && !window.confirm(b2bsk_visibility_manager.strings.confirm_hide)) {
				return;
			}

			$button.addClass('updating').prop('disabled', true);

			$.ajax({
				url: b2bsk_visibility_manager.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_visibility_manager_toggle',
					product_id: productId,
					group_id: this.context.group_id,
					visibility_action: action,
					nonce: b2bsk_visibility_manager.nonce
				}
			}).done(function(response) {
				if (response.success && response.data && response.data.row_html) {
					$row.replaceWith(response.data.row_html);
					self.syncSelectAllState();
					self.updateBulkSelectionState();
					self.showNotice(response.data.message || b2bsk_visibility_manager.strings.updated, 'success');
				} else {
					self.showNotice((response.data && response.data.message) || b2bsk_visibility_manager.strings.error, 'error');
					$button.removeClass('updating').prop('disabled', false);
				}
			}).fail(function() {
				self.showNotice(b2bsk_visibility_manager.strings.error, 'error');
				$button.removeClass('updating').prop('disabled', false);
			});
		},

		applyBulkAction: function() {
			var self = this;
			var action = $('#visibility-bulk-action').val() || '';
			var selectedIds = this.getSelectedProductIds();
			var $apply = $('#visibility-bulk-apply');

			if (!selectedIds.length) {
				this.showNotice(b2bsk_visibility_manager.strings.select_items, 'error');
				return;
			}

			if (action !== 'show' && action !== 'hide') {
				this.showNotice(b2bsk_visibility_manager.strings.error, 'error');
				return;
			}

			if (action === 'hide' && !window.confirm(b2bsk_visibility_manager.strings.confirm_bulk_hide)) {
				return;
			}

			$apply.prop('disabled', true).addClass('updating');

			$.ajax({
				url: b2bsk_visibility_manager.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_visibility_manager_bulk_toggle',
					group_id: this.context.group_id,
					visibility_action: action,
					product_ids: selectedIds,
					nonce: b2bsk_visibility_manager.nonce
				}
			}).done(function(response) {
				if (response.success && response.data && response.data.rows) {
					Object.keys(response.data.rows).forEach(function(productId) {
						var $row = $('#visibility-products-list').find('tr[data-product-id="' + productId + '"]');
						if ($row.length) {
							$row.replaceWith(response.data.rows[productId]);
						}
					});
					$('#visibility-select-all').prop('checked', false);
					$('#visibility-bulk-action').val('');
					self.syncSelectAllState();
					self.updateBulkSelectionState();
					self.showNotice(response.data.message || b2bsk_visibility_manager.strings.bulk_updated, 'success');
				} else {
					self.showNotice((response.data && response.data.message) || b2bsk_visibility_manager.strings.error, 'error');
				}
			}).fail(function() {
				self.showNotice(b2bsk_visibility_manager.strings.error, 'error');
			}).always(function() {
				$apply.removeClass('updating');
				self.updateBulkSelectionState();
			});
		},

		getSelectedProductIds: function() {
			var ids = [];
			$('.visibility-row-check:checked').each(function() {
				var id = parseInt($(this).val(), 10);
				if (!isNaN(id) && id > 0) {
					ids.push(id);
				}
			});
			return ids;
		},

		syncSelectAllState: function() {
			var total = $('.visibility-row-check').length;
			var selected = $('.visibility-row-check:checked').length;
			$('#visibility-select-all').prop('checked', total > 0 && total === selected);
		},

		updateBulkSelectionState: function() {
			var selected = this.getSelectedProductIds().length;
			var hasAction = ($('#visibility-bulk-action').val() || '') !== '';
			$('#visibility-bulk-apply').prop('disabled', !(selected > 0 && hasAction));
			$('#visibility-selected-count').text(selected > 0 ? selected + ' ' + this.escapeHtml(b2bsk_visibility_manager.strings.selected) : '');
		},

		openInspectorModal: function($button) {
			var self = this;
			var productId = parseInt($button.data('product-id'), 10);
			var $modal = $('#visibility-inspector-modal');
			var $content = $modal.find('.visibility-inspector-content');

			if (!productId || !$modal.length) {
				return;
			}

			$content.html('<div class="loading"><span class="spinner is-active"></span> ' + this.escapeHtml(b2bsk_visibility_manager.strings.loading) + '</div>');

			$modal.dialog({
				modal: true,
				width: 600,
				maxHeight: 560,
				buttons: {
					Close: function() {
						$(this).dialog('close');
					}
				}
			});

			$.ajax({
				url: b2bsk_visibility_manager.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_visibility_inspect',
					product_id: productId,
					group_id: this.context.group_id,
					nonce: b2bsk_visibility_manager.nonce
				}
			}).done(function(response) {
				if (response.success && response.data) {
					$content.html(self.renderInspectorContent(response.data));
				} else {
					$content.html('<div class="error">' + self.escapeHtml((response.data && response.data.message) || b2bsk_visibility_manager.strings.error) + '</div>');
				}
			}).fail(function() {
				$content.html('<div class="error">' + self.escapeHtml(b2bsk_visibility_manager.strings.error) + '</div>');
			});
		},

		renderInspectorContent: function(data) {
			var html = '';
			var strings = b2bsk_visibility_manager.strings || {};
			html += '<div class="visibility-inspector-header">';
			html += '<h3>' + this.escapeHtml(data.product_name || 'Product') + '</h3>';
			html += '<p class="product-info">' + this.escapeHtml(strings.product_id || 'Product ID') + ': ' + this.escapeHtml(String(data.product_id || '')) + ' | ' + this.escapeHtml(strings.context || 'Context') + ': ' + this.escapeHtml(data.context_label || '') + '</p>';
			html += '</div>';

			html += '<div class="visibility-inspector-state">';
			html += '<span class="visibility-badge ' + this.escapeHtml(data.state_class || 'visible') + '">';
			html += '<span class="dashicons ' + (data.state_class === 'hidden' ? 'dashicons-hidden' : 'dashicons-visibility') + '"></span>';
			html += this.escapeHtml(data.state_label || 'Visible');
			html += '</span>';
			html += '</div>';

			if (Array.isArray(data.reasons) && data.reasons.length) {
				html += '<div class="visibility-inspector-reasons">';
				html += '<h4>' + this.escapeHtml(strings.evaluation_reasons || 'Evaluation Reasons') + '</h4>';
				data.reasons.forEach(function(reason) {
					html += '<div class="reason-row">';
					html += '<div class="reason-icon"><span class="dashicons ' + (reason.icon || 'dashicons-info-outline') + '"></span></div>';
					html += '<div class="reason-content">';
					html += '<strong>' + (reason.label ? B2BSKVisibilityManager.escapeHtml(reason.label) : '') + '</strong>';
					if (reason.detail) {
						html += '<p>' + B2BSKVisibilityManager.escapeHtml(reason.detail) + '</p>';
					}
					if (reason.meta_key) {
						html += '<code>' + B2BSKVisibilityManager.escapeHtml(reason.meta_key) + '</code>';
					}
					html += '</div>';
					html += '</div>';
				});
				html += '</div>';
			}

			if (Array.isArray(data.evaluation_steps) && data.evaluation_steps.length) {
				html += '<div class="visibility-inspector-steps">';
				html += '<h4>' + this.escapeHtml(strings.evaluation_steps || 'Evaluation Steps') + '</h4>';
				data.evaluation_steps.forEach(function(step) {
					var icon = step.status === 'no' ? 'dashicons-no-alt' : 'dashicons-yes-alt';
					html += '<div class="step-row">';
					html += '<span class="dashicons ' + icon + '"></span>';
					html += '<span>' + B2BSKVisibilityManager.escapeHtml(step.label || '') + '</span>';
					html += '</div>';
				});
				html += '</div>';
			}

			html += '<details class="visibility-inspector-meta-snapshot">';
			html += '<summary>' + this.escapeHtml(strings.raw_meta_snapshot || 'Raw Meta Snapshot') + '</summary>';
			html += '<pre>' + this.escapeHtml(JSON.stringify(data.meta_snapshot || {}, null, 2)) + '</pre>';
			html += '</details>';

			return html;
		},

		renderPagination: function(pagination) {
			var strings = b2bsk_visibility_manager.strings || {};
			var currentPage = parseInt(pagination.current_page || 1, 10);
			var totalPages = parseInt(pagination.total_pages || 1, 10);
			var totalItems = parseInt(pagination.total_items || 0, 10);
			var html = '';

			this.pagination.currentPage = currentPage;
			this.pagination.totalPages = totalPages;
			this.pagination.totalItems = totalItems;

			if (totalPages > 1) {
				if (currentPage > 1) {
					html += '<a href="#" class="prev-page button" data-page="' + (currentPage - 1) + '">&laquo;</a>';
				}

				html += '<span class="tablenav-paging-text">' + currentPage + ' ' + this.escapeHtml(strings.pagination_of || 'of') + ' <span class="total-pages">' + totalPages + '</span></span>';

				if (currentPage < totalPages) {
					html += '<a href="#" class="next-page button" data-page="' + (currentPage + 1) + '">&raquo;</a>';
				}
			}

			$('#visibility-pagination').html(html);
			$('#visibility-item-count').text(totalItems + ' ' + (totalItems === 1 ? this.escapeHtml(strings.item || 'item') : this.escapeHtml(strings.items || 'items')));
		},

		showNotice: function(message, type) {
			var noticeClass = type === 'success' ? 'notice-success' : 'notice-error';
			$('.visibility-manager-interface .b2bsk-admin-notice').remove();
			var $notice = $('<div class="notice b2bsk-admin-notice ' + noticeClass + '"><p></p></div>');
			$notice.find('p').text(message);
			$('.visibility-manager-interface .content-header').after($notice);

			setTimeout(function() {
				$notice.fadeOut(300, function() {
					$(this).remove();
				});
			}, 3000);
		},

		escapeHtml: function(value) {
			return String(value)
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;')
				.replace(/"/g, '&quot;')
				.replace(/'/g, '&#039;');
		}
	};

	$(document).ready(function() {
		B2BSKVisibilityManager.init();
	});

	window.B2BSKVisibilityManager = B2BSKVisibilityManager;
})(jQuery);

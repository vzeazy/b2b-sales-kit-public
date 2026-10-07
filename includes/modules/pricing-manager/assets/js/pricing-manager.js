/**
 * B2B Sales Kit Pricing Manager JavaScript
 *
 * @package B2B Sales Kit
 * @since 1.0.0
 */

(function ($) {
	'use strict';

	/**
	 * Pricing Manager Class
	 */
	var B2BSKPricingManager = {
		isInitialized: false,
		eventNamespace: '.b2bskPricingManager',

		/**
		 * Current context
		 */
		context: {
			type: null,
			id: null
		},
		pagination: {
			currentPage: 1,
			perPage: 20,
			totalPages: 1,
			totalItems: 0
		},

		/**
		 * Cache for product details
		 */
		productDetailsCache: {},

		/**
		 * Initialize the pricing manager
		 */
		init: function () {
			if (!$('.pricing-manager-interface').length) {
				return;
			}

			this.bindEvents();
			this.loadInitialData();
			this.initRulesSummary();
			this.isInitialized = true;
		},

		/**
		 * Bind event handlers
		 */
		bindEvents: function () {
			var self = this;
			var ns = this.eventNamespace;

			$(document).off(ns);

			// Filter button
			$(document).on('click' + ns, '#pricing-filter-btn', function () {
				self.loadProducts();
			});

			// Auto-filter when dropdowns change
			$(document).on('change' + ns, '#pricing-filter-status, #pricing-filter-category, #pricing-filter-stock', function () {
				self.loadProducts();
			});

			// Search on enter key
			$(document).on('keypress' + ns, '#pricing-search', function (e) {
				if (e.which === 13) {
					self.loadProducts();
				}
			});

			// Clear search on ESC key
			$(document).on('keydown' + ns, '#pricing-search', function (e) {
				if (e.which === 27) { // ESC key
					$(this).val('');
					self.loadProducts();
				}
			});

			// Handle search input changes (for clearing via X button)
			$(document).on('input' + ns, '#pricing-search', function () {
				// If search field is empty, reload products
				if ($(this).val() === '') {
					self.loadProducts();
				}
			});

			// Price input changes (for group and B2C contexts)
			$(document).on('input' + ns, '.group-price-input, .b2c-price-input', function () {
				self.handlePriceChange($(this));
			});

			// Pricing audit toggle
			$(document).on('click' + ns, '.pricing-audit-toggle', function (e) {
				e.preventDefault();
				self.togglePricingAudit($(this));
			});

			// Save all prices
			$(document).on('click' + ns, '#save-all-prices', function () {
				self.saveAllPrices();
			});

			// Clear prices
			$(document).on('click' + ns, '.clear-prices, .clear-sale-price', function () {
				self.clearPrices($(this));
			});

			// Set custom price (for customer context)
			$(document).on('click' + ns, '.set-custom-price', function () {
				self.openCustomPriceModal($(this));
			});

			// Customer price input changes - track for batch save
			$(document).on('input' + ns, '.customer-price-input', function () {
				self.trackUnsavedChanges($(this));
			});

			// Pricing inspector modal (for customer context)
			$(document).on('click' + ns, '.pricing-inspector-btn', function (e) {
				e.preventDefault();
				self.openPricingInspectorModal($(this));
			});

			// Clear custom price
			$(document).on('click' + ns, '.clear-custom-price', function () {
				self.clearCustomPrice($(this));
			});

			// Export pricing
			$(document).on('click' + ns, '#export-pricing', function () {
				self.exportPricing();
			});

			// Product Details Modal
			$(document).on('click' + ns, '.product-info.clickable', function (e) {
				e.preventDefault();
				self.openProductDetailsModal($(this));
			});

			// Pagination
			$(document).on('click' + ns, '#pricing-pagination a', function (e) {
				e.preventDefault();
				var page = parseInt($(this).data('page'), 10);
				if (!isNaN(page) && page > 0) {
					self.loadProducts(page);
				}
			});

		},

		/**
		 * Load initial data
		 */
		loadInitialData: function () {
			var $interface = $('.pricing-manager-interface');
			if ($interface.length) {
				this.context.type = $interface.data('context-type');
				this.context.id = $interface.data('context-id');
				this.pagination.currentPage = 1;
				this.loadProducts(1);
			}
		},

		/**
		 * Load products based on current filters
		 */
		loadProducts: function (page) {
			var self = this;
			var $tbody = $('#pricing-products-list');
			var columnCount = this.getColumnCount();

			if (typeof page === 'number' && page > 0) {
				this.pagination.currentPage = page;
			}

			// Show loading
			$tbody.html('<tr><td colspan="' + columnCount + '" class="loading"><span class="spinner is-active"></span> ' + b2bsk_pricing_manager.strings.loading + '</td></tr>');

			// Collect filters
			var filters = {
				status: $('#pricing-filter-status').val() || 'all',
				category: $('#pricing-filter-category').val() || '',
				stock: $('#pricing-filter-stock').val() || '',
				search: $('#pricing-search').val() || '',
				limit: this.pagination.perPage,
				offset: (this.pagination.currentPage - 1) * this.pagination.perPage
			};

			// AJAX request
			$.ajax({
				url: b2bsk_pricing_manager.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_pricing_manager_get_products',
					context_type: this.context.type,
					context_id: this.context.id,
					filters: filters,
					nonce: b2bsk_pricing_manager.nonce
				},
				success: function (response) {
					if (response.success) {
						$tbody.html(response.data.html);
						self.updatePagination(response.data.pagination || response.data.total);
					} else {
						$tbody.html('<tr><td colspan="' + columnCount + '" class="error">' + (response.data.message || b2bsk_pricing_manager.strings.error) + '</td></tr>');
					}
				},
				error: function () {
					$tbody.html('<tr><td colspan="' + columnCount + '" class="error">' + b2bsk_pricing_manager.strings.error + '</td></tr>');
				}
			});
		},

		/**
		 * Resolve table column count for current context.
		 *
		 * @return {number}
		 */
		getColumnCount: function () {
			if (this.context.type === 'customer') {
				return 6;
			}

			return 7;
		},

		/**
		 * Handle price input changes
		 */
		handlePriceChange: function ($input) {
			var originalValue = $input.data('original-value') || '';
			var currentValue = $input.val();

			// Validate price input
			var validation = this.validatePriceInput(currentValue);
			if (!validation.valid) {
				$input.addClass('error');
				this.showInputError($input, validation.message);
				return;
			} else {
				$input.removeClass('error');
				this.hideInputError($input);
			}

			// Mark as changed
			if (originalValue !== currentValue) {
				$input.addClass('changed');
				this.enableSaveButton();
			} else {
				$input.removeClass('changed');
				this.checkSaveButtonState();
			}

			// Visual feedback
			this.updatePriceInputFeedback($input);
			this.updateInputSourceState($input);
		},

		/**
		 * Update price input visual feedback
		 */
		updatePriceInputFeedback: function ($input) {
			var $row = $input.closest('tr');
			var hasChanges = $row.find('.changed').length > 0;

			$row.toggleClass('has-changes', hasChanges);
		},

		/**
		 * Update source-state classes for inline price inputs.
		 */
		updateInputSourceState: function ($input) {
			var $wrapper = $input.closest('.price-input-wrapper');
			if (!$wrapper.length) {
				return;
			}
			var $indicator = $wrapper.find('.price-source-indicator');
			var contextType = this.context.type;
			var priceType = $input.data('price-type') || 'custom';

			var hasValue = $.trim($input.val()) !== '';
			$wrapper.removeClass('custom-price standard-price source-state-custom source-state-standard');

			if (hasValue) {
				$wrapper.addClass('custom-price source-state-custom').attr('data-source-state', 'custom');
				if (contextType === 'group') {
					$indicator.attr('title', priceType === 'sale' ? 'Custom group sale price' : 'Custom group regular price');
				} else {
					$indicator.attr('title', 'Custom price override');
				}
			} else {
				$wrapper.addClass('standard-price source-state-standard').attr('data-source-state', 'standard');
				if (contextType === 'group') {
					$indicator.attr('title', priceType === 'sale' ? 'No group sale override' : 'Inherits catalog regular price');
				} else {
					$indicator.attr('title', 'Uses standard catalog pricing');
				}
			}
		},

		/**
		 * Toggle pricing audit details
		 */
		togglePricingAudit: function ($button) {
			var productId = $button.data('product-id');
			var $auditRow = $('#audit-' + productId);
			var $icon = $button.find('.dashicons');

			if ($auditRow.is(':visible')) {
				$auditRow.slideUp();
				$icon.removeClass('dashicons-arrow-up').addClass('dashicons-arrow-down');
			} else {
				// Load audit data if not already loaded
				if (!$auditRow.hasClass('loaded')) {
					this.loadPricingAudit(productId, $auditRow);
				}
				$auditRow.slideDown();
				$icon.removeClass('dashicons-arrow-down').addClass('dashicons-arrow-up');
			}
		},

		/**
		 * Load pricing audit data
		 */
		loadPricingAudit: function (productId, $auditRow) {
			var self = this;
			var $content = $auditRow.find('td');

			$content.html('<div class="loading"><span class="spinner is-active"></span> ' + b2bsk_pricing_manager.strings.loading + '</div>');

			$.ajax({
				url: b2bsk_pricing_manager.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_pricing_manager_get_audit',
					context_type: this.context.type,
					context_id: this.context.id,
					product_id: productId,
					quantity: 1,
					nonce: b2bsk_pricing_manager.nonce
				},
				success: function (response) {
					if (response.success) {
						$content.html(response.data.html);
						$auditRow.addClass('loaded');
					} else {
						$content.html('<div class="error">' + (response.data.message || b2bsk_pricing_manager.strings.error) + '</div>');
					}
				},
				error: function () {
					$content.html('<div class="error">' + b2bsk_pricing_manager.strings.error + '</div>');
				}
			});
		},

		/**
		 * Save all price changes
		 */
		saveAllPrices: function () {
			var self = this;

			if (this.context.type === 'customer') {
				this.saveAllCustomerPrices();
				return;
			}

			// Handle group and B2C pricing (existing logic)
			var $changedInputs = $('.group-price-input.changed, .b2c-price-input.changed');
			var changes = [];

			if ($changedInputs.length === 0) {
				return;
			}

			// Collect all changes
			$changedInputs.each(function () {
				var $input = $(this);
				changes.push({
					product_id: $input.data('product-id'),
					price_type: $input.data('price-type'),
					price_value: $input.val()
				});
			});

			// Disable save button and show loading
			var $saveBtn = $('#save-all-prices');
			$saveBtn.prop('disabled', true).text(b2bsk_pricing_manager.strings.loading + '...');

			// Process changes sequentially
			this.processPriceChanges(changes, 0, function () {
				$saveBtn.prop('disabled', false).text(b2bsk_pricing_manager.strings.price_updated);
				setTimeout(function () {
					$saveBtn.text('Save All Changes');
					self.checkSaveButtonState();
				}, 2000);

				// Clear changed state
				$changedInputs.removeClass('changed').each(function () {
					$(this).data('original-value', $(this).val());
				});
				$('.has-changes').removeClass('has-changes');
			});
		},

		/**
		 * Save all customer prices at once
		 */
		saveAllCustomerPrices: function () {
			var self = this;
			var $button = $('#save-all-prices');
			var $modifiedInputs = $('.customer-price-input').filter(function () {
				return $(this).closest('.price-input-wrapper').hasClass('modified');
			});

			if ($modifiedInputs.length === 0) {
				return;
			}

			// Disable button and show loading
			$button.prop('disabled', true).text(b2bsk_pricing_manager.strings.saving || 'Saving...');

			// Collect all changed prices
			var customerId = this.context.id;
			var products = [];

			$modifiedInputs.each(function () {
				var $input = $(this);
				var productId = $input.data('product-id');
				var price = $input.val();

				products.push({
					product_id: productId,
					custom_price: price
				});
			});

			// AJAX request
			$.ajax({
				url: b2bsk_pricing_manager.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_pricing_manager_save_customer_prices',
					customer_id: customerId,
					products: products,
					nonce: b2bsk_pricing_manager.nonce
				},
				success: function (response) {
					if (response.success) {
						// Update visual state
						$modifiedInputs.each(function () {
							var $input = $(this);
							var $wrapper = $input.closest('.price-input-wrapper');
							var $row = $input.closest('tr');
							var price = $input.val();

							$wrapper.removeClass('modified saving').addClass('saved')
								.removeClass('custom-price rule-price group-price standard-price source-state-custom source-state-rule source-state-group source-state-standard');
							$row.removeClass('row-state-modified').addClass('row-state-saved');

							if (price && price !== '') {
								$wrapper.addClass('custom-price source-state-custom').attr('data-source-state', 'custom');
							} else {
								$wrapper.addClass('standard-price source-state-standard').attr('data-source-state', 'standard');
							}
						});

						// Hide unsaved changes indicator
						self.hideUnsavedChangesIndicator();

						// Show success message
						self.showNotice(response.data.message || b2bsk_pricing_manager.strings.save_success, 'success');

						// Remove saved class after delay
						setTimeout(function () {
							$('.price-input-wrapper.saved').removeClass('saved');
							$('.pricing-manager-table .row-state-saved').removeClass('row-state-saved');
						}, 2000);

					} else {
						self.showNotice(response.data.message || b2bsk_pricing_manager.strings.save_error, 'error');
					}
				},
				error: function () {
					self.showNotice(b2bsk_pricing_manager.strings.save_error || 'Error saving prices.', 'error');
				},
				complete: function () {
					// Re-enable button
					$button.prop('disabled', false).text(b2bsk_pricing_manager.strings.save_all || 'Save All Changes');
				}
			});
		},

		/**
		 * Track unsaved changes
		 */
		trackUnsavedChanges: function ($input) {
			var $wrapper = $input.closest('.price-input-wrapper');
			var $row = $input.closest('tr');

			// Mark as modified
			$wrapper.addClass('modified');
			$row.addClass('row-state-modified');

			// Enable save button and show indicator
			this.showUnsavedChangesIndicator();
		},

		/**
		 * Show unsaved changes indicator
		 */
		showUnsavedChangesIndicator: function () {
			var $button = $('#save-all-prices');
			$button.prop('disabled', false);

			if (!$('.b2bsk-unsaved-indicator').length) {
				$('.content-header h3').append(
					'<span class="b2bsk-unsaved-indicator" style="color: #ffc107; margin-left: 10px;">●</span>'
				);
			}
		},

		/**
		 * Hide unsaved changes indicator
		 */
		hideUnsavedChangesIndicator: function () {
			$('#save-all-prices').prop('disabled', true);
			$('.b2bsk-unsaved-indicator').remove();
		},

		/**
		 * Show notice message
		 */
		showNotice: function (message, type) {
			var $notice = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + message + '</p></div>');
			$('.pricing-manager-interface .content-header').after($notice);

			// Auto-dismiss after 5 seconds
			setTimeout(function () {
				$notice.fadeOut(500, function () {
					$(this).remove();
				});
			}, 5000);
		},

		/**
		 * Process price changes sequentially
		 */
		processPriceChanges: function (changes, index, callback) {
			var self = this;

			if (index >= changes.length) {
				if (callback) callback();
				return;
			}

			var change = changes[index];

			$.ajax({
				url: b2bsk_pricing_manager.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_pricing_manager_update_price',
					context_type: this.context.type,
					context_id: this.context.id,
					product_id: change.product_id,
					price_type: change.price_type,
					price_value: change.price_value,
					nonce: b2bsk_pricing_manager.nonce
				},
				success: function (response) {
					// Continue with next change regardless of individual success/failure
					self.processPriceChanges(changes, index + 1, callback);
				},
				error: function () {
					// Continue with next change even on error
					self.processPriceChanges(changes, index + 1, callback);
				}
			});
		},

		/**
		 * Clear prices for a product
		 */
		clearPrices: function ($button) {
			var productId = $button.data('product-id');
			var $row = $button.closest('tr');

			if ($button.hasClass('clear-sale-price')) {
				// Clear only sale price
				$row.find('[data-price-type="sale"]').val('').trigger('input');
			} else {
				// Clear all prices for this product
				$row.find('.group-price-input').val('').trigger('input');
			}
		},

		/**
		 * Set custom price (for customer context)
		 */
		openCustomPriceModal: function ($button) {
			var productId = $button.data('product-id');
			// This would open a modal for setting custom customer pricing
			alert('Custom price setting for product ' + productId + ' is handled directly in the table.');
		},

		/**
		 * Track custom price changes
		 */
		handleCustomerPriceChange: function ($input) {
			this.trackUnsavedChanges($input);
		},


		/**
		 * Pricing inspector modal (for customer context)
		 */
		openPricingInspectorModal: function ($button) {
			var self = this;
			var productId = $button.data('product-id');

			// Load pricing audit data first
			$.ajax({
				url: b2bsk_pricing_manager.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_pricing_manager_get_audit',
					context_type: this.context.type,
					context_id: this.context.id,
					product_id: productId,
					quantity: 1,
					nonce: b2bsk_pricing_manager.nonce
				},
				success: function (response) {
					if (response.success && response.data.audit_data) {
						self.showPriceInspector(response.data.audit_data);
					} else {
						alert(response.data.message || b2bsk_pricing_manager.strings.error);
					}
				},
				error: function () {
					alert(b2bsk_pricing_manager.strings.error);
				}
			});
		},

		/**
		 * Show price inspector modal (refined implementation from Groups module).
		 *
		 * @param {Object} data Price calculation data.
		 */
		showPriceInspector: function (data) {
			var productName = data.product_name || 'Product';
			var contextLabel = 'Customer ID';
			if (this.context.type === 'group') {
				contextLabel = 'Group ID';
			} else if (this.context.type === 'b2c') {
				contextLabel = 'Context';
			}
			var contextValue = this.context.type === 'b2c' ? 'Retail (B2C)' : this.context.id;
			var html = '<div class="price-inspector-header">';
			html += '<h3>' + productName + '</h3>';
			html += '<p class="product-info">Product ID: ' + data.product_id + ' | ' + contextLabel + ': ' + contextValue + '</p>';
			html += '</div>';

			// Hybrid Table/Tape Approach
			html += '<div class="b2bsk-pricing-tape">';

			// Table Header
			html += '<div class="tape-header">';
			html += '<div class="tape-cell-step">Step</div>';
			html += '<div class="tape-cell-calc">Calculation</div>';
			html += '<div class="tape-cell-result">Result</div>';
			html += '</div>';

			// Audit Steps
			if (data.audit_steps && data.audit_steps.length > 0) {
				var self = this;
				data.audit_steps.forEach(function (step, index) {
					var rowClass = 'tape-row-' + step.status; // applied, overridden, etc.
					// Apply initial styling to first step (Standard Price)
					if (index === 0 && step.status === 'base') {
						rowClass = 'tape-row-initial';
					}
					// Add manual price class for manual customer prices
					if (step.rule_type === 'manual_customer_price') {
						rowClass += ' manual-price-row';
					}
					var changeClass = step.price_change >= 0 ? 'increase' : 'decrease';
					var changeSign = step.price_change >= 0 ? '+' : '-';
					var iconClass = self.getStepIcon(step);
					var iconExtraClass = step.rule_type === 'manual_customer_price' ? ' manual-price' : '';

					html += '<div class="tape-row ' + rowClass + '">';
					html += '<div class="tape-cell-step">';
					html += '<span class="step-icon' + iconExtraClass + '" data-rule-type="' + (step.rule_type || '') + '"><span class="dashicons ' + iconClass + '"></span></span>';
					html += '<div class="step-content">';
					html += '<span class="step-name">' + step.name + '</span>';
					html += '<span class="step-source">' + step.source + '</span>';
					html += '</div>';
					html += '</div>';
					html += '<div class="tape-cell-calc">';
					if (step.adjustment && index > 0) {
						var adjustmentClass = 'adjustment-badge';
						// Add color coding based on price change direction
						if (step.price_change !== undefined) {
							if (step.price_change < 0) {
								adjustmentClass += ' decrease'; // Red for price decreases
							} else if (step.price_change > 0) {
								adjustmentClass += ' increase'; // Green for price increases
							}
						}
						html += '<span class="' + adjustmentClass + '">' + step.adjustment + '</span>';
					}
					html += '</div>';
					html += '<div class="tape-cell-result">';
					html += '<span class="price-value">' + step.price + '</span>';
					// Only show price change effect for steps after the first one (not the starting price)
					if (step.price_change !== undefined && Math.abs(step.price_change) > 0.01 && index > 0) {
						var effectClass = 'price-change';
						if (step.price_change < 0) {
							effectClass += ' decrease'; // Red for decreases
						} else if (step.price_change > 0) {
							effectClass += ' increase'; // Green for increases
						}
						var effectSign = step.price_change < 0 ? '(' : '(+';
						html += '<span class="' + effectClass + '">' + effectSign + step.price_change_formatted + ')</span>';
					}
					html += '</div>';
					html += '</div>';
				});
			}

			// Final Price Row
			if (data.final_price) {
				html += '<div class="tape-row tape-row-final">';
				html += '<div class="tape-cell-step">';
				html += '<span class="step-icon"><span class="dashicons dashicons-yes-alt"></span></span>';
				html += '<div class="step-content">';
				html += '<span class="step-name">Final Price</span>';
				html += '<span class="step-source">Customer Pricing</span>';
				html += '</div>';
				html += '</div>';
				html += '<div class="tape-cell-calc"></div>';
				html += '<div class="tape-cell-result">';
				html += '<span class="final-price">' + data.final_price + '</span>';
				html += '</div>';
				html += '</div>';
			}

			html += '</div>'; // Close pricing tape

			// Optional note
			if (data.note) {
				html += '<div class="pricing-note">' + data.note + '</div>';
			}

			$('.price-inspector-content').html(html);

			$('#price-inspector-modal').dialog({
				modal: true,
				width: 700,
				maxHeight: 600,
				dialogClass: 'b2bsk-pricing-manager-dialog price-inspector-dialog',
				open: function () {
					$('.ui-widget-overlay').addClass('b2bsk-modal-overlay').on('click', function () {
						$('#price-inspector-modal').dialog('close');
					});
				},
				buttons: {
					Close: function () {
						$(this).dialog('close');
					}
				}
			});
		},

		/**
		 * Get appropriate icon for a pricing step.
		 *
		 * @param {Object} step Step data.
		 * @return {string} Dashicon class.
		 */
		getStepIcon: function (step) {
			// Check for rule type first
			if (step.rule_type) {
				var ruleTypeIcons = {
					'discount_percentage': 'dashicons-chart-pie',
					'discount_amount': 'dashicons-money-alt',
					'raise_price': 'dashicons-arrow-up-alt',
					'fixed_price': 'dashicons-admin-settings',
					'manual_customer_price': 'dashicons-edit',
					'manual_group_price': 'dashicons-edit',
					'bogo': 'dashicons-plus',
					'cart_discount_percentage': 'dashicons-cart',
					'cart_discount_amount': 'dashicons-money-alt',
					'free_shipping': 'dashicons-cart',
					'min_order_qty': 'dashicons-arrow-down',
					'max_order_qty': 'dashicons-arrow-up',
					'min_order_value': 'dashicons-money',
					'max_order_value': 'dashicons-money',
					'required_multiple': 'dashicons-admin-multisite'
				};
				return ruleTypeIcons[step.rule_type] || 'dashicons-admin-generic';
			}

			// Fallback based on step name
			if (step.name && step.name.toLowerCase().indexOf('customer') !== -1) {
				return 'dashicons-admin-users';
			} else if (step.name && step.name.toLowerCase().indexOf('group') !== -1) {
				return 'dashicons-groups';
			} else if (step.name && step.name.toLowerCase().indexOf('rule') !== -1) {
				return 'dashicons-admin-generic';
			}

			return 'dashicons-tag';
		},

		/**
		 * Clear custom price
		 */
		clearCustomPrice: function ($button) {
			var $row = $button.closest('tr');
			var $input = $row.find('.customer-price-input');

			// Clear the input value
			$input.val('').trigger('input');
		},


		/**
		 * Export pricing data
		 */
		exportPricing: function () {
			var contextType = this.context.type;
			var contextId = this.context.id;

			// Create download link
			var url = b2bsk_pricing_manager.ajax_url +
				'?action=b2bsk_export_pricing' +
				'&context_type=' + encodeURIComponent(contextType) +
				'&context_id=' + encodeURIComponent(contextId) +
				'&nonce=' + encodeURIComponent(b2bsk_pricing_manager.nonce);

			// Trigger download
			window.open(url, '_blank');
		},

		/**
		 * Open product details modal
		 */
		openProductDetailsModal: function ($element) {
			var self = this;
			var productId = $element.data('product-id');
			var $modal = $('#product-details-modal');

			if (!$modal.length) return;

			// Initialize dialog if not already done
			if (!$modal.hasClass('ui-dialog-content')) {
				$modal.dialog({
					autoOpen: false,
					modal: true,
					width: 700,
					resizable: false,
					draggable: true,
					dialogClass: 'b2bsk-pricing-manager-dialog product-details-dialog',
					closeText: '',
					open: function () {
						$('.ui-widget-overlay').addClass('b2bsk-modal-overlay').on('click', function () {
							$modal.dialog('close');
						});
					}
				});
			}

			$modal.dialog('open');
			this.loadProductDetails(productId, $modal);
		},

		/**
		 * Load product details via AJAX (with caching)
		 */
		loadProductDetails: function (productId, $modal) {
			var self = this;
			var $content = $modal.find('.product-details-content');

			// Check cache first
			if (this.productDetailsCache[productId]) {
				this.renderProductDetails(this.productDetailsCache[productId], $content);
				return;
			}

			// Show loading
			$content.html('<div class="loading-spinner"><span class="spinner is-active"></span><p>' + b2bsk_pricing_manager.strings.loading + '</p></div>');

			$.ajax({
				url: b2bsk_pricing_manager.ajax_url,
				type: 'POST',
				data: {
					action: 'b2bsk_pricing_manager_get_product_details',
					product_id: productId,
					context_type: this.context.type,
					context_id: this.context.id,
					nonce: b2bsk_pricing_manager.nonce
				},
				success: function (response) {
					if (response.success) {
						// Store in cache
						self.productDetailsCache[productId] = response.data;
						self.renderProductDetails(response.data, $content);
					} else {
						$content.html('<div class="notice notice-error"><p>' + (response.data.message || b2bsk_pricing_manager.strings.error) + '</p></div>');
					}
				},
				error: function () {
					$content.html('<div class="notice notice-error"><p>' + b2bsk_pricing_manager.strings.error + '</p></div>');
				}
			});
		},

		/**
		 * Render product details HTML
		 */
		renderProductDetails: function (data, $container) {
			var html = '<div class="product-details-grid">';

			// Header with image and basic info
			html += '<div class="product-header">';
			html += '    <div class="product-image">' + data.image + '</div>';
			html += '    <div class="product-main-info">';
			html += '        <h3>' + data.name + '</h3>';
			html += '        <p class="sku">' + b2bsk_pricing_manager.strings.sku + ': <strong>' + (data.sku || '-') + '</strong></p>';
			html += '        <p class="stock">Status: <span class="stock-status stock-' + data.stock_status + '">' + data.stock_label + '</span></p>';
			html += '        <div class="product-categories">Categories: ' + data.categories + '</div>';
			html += '    </div>';
			html += '</div>';

			// Pricing section
			html += '<div class="product-section pricing-section">';
			html += '    <h4>Pricing Information</h4>';
			html += '    <div class="price-grid">';
			html += '        <div class="price-item"><span class="label">Regular Price:</span> <span class="value">' + data.regular_price_html + '</span></div>';
			if (data.sale_price_html) {
				html += '        <div class="price-item"><span class="label">Sale Price:</span> <span class="value">' + data.sale_price_html + '</span></div>';
			}
			html += '        <div class="price-item context-price"><span class="label">Effective Price for this Context:</span> <span class="value">' + data.context_price_html + '</span></div>';
			html += '    </div>';
			html += '</div>';

			// Cross-group pricing comparison (Idea A)
			if (Array.isArray(data.group_pricing) && data.group_pricing.length) {
				var getVsRetailStyle = function (diffRaw) {
					var v = parseFloat(diffRaw);
					if (!isFinite(v) || v === 0) return '';

					// Intensity: cap at 50% difference; keep it subtle in wp-admin.
					var intensity = Math.min(Math.abs(v) / 50, 1);
					var alpha = 0.08 + (0.22 * intensity);

					// Negative = cheaper (green), Positive = more expensive (red)
					var bg = (v < 0) ? 'rgba(0, 163, 42, ' + alpha.toFixed(3) + ')' : 'rgba(214, 54, 56, ' + alpha.toFixed(3) + ')';
					return ' style="background-color:' + bg + ';"';
				};

				html += '<div class="product-section group-pricing-comparison-section">';
				html += '    <h4>Price Across Groups</h4>';
				html += '    <table class="b2bsk-group-pricing-comparison-table">';
				html += '        <thead><tr><th>Group</th><th>Price</th><th>vs Retail</th><th>Source</th></tr></thead>';
				html += '        <tbody>';

				data.group_pricing.forEach(function (row) {
					var diffStyle = getVsRetailStyle(row.vs_retail_raw);
					html += '            <tr>';
					html += '                <td class="group-name">' + row.group_name + '</td>';
					html += '                <td class="group-price">' + row.price_html + '</td>';
					html += '                <td class="group-vs-retail"' + diffStyle + '>' + (row.vs_retail || '') + '</td>';
					html += '                <td class="group-source">' + (row.source || '') + '</td>';
					html += '            </tr>';
				});

				html += '        </tbody>';
				html += '    </table>';
				html += '</div>';
			}

			// Description
			if (data.short_description) {
				html += '<div class="product-section">';
				html += '    <h4>Short Description</h4>';
				html += '    <div class="short-description">' + data.short_description + '</div>';
				html += '</div>';
			}

			// Stats (weight/dimensions)
			if (data.weight || data.dimensions) {
				html += '<div class="product-section">';
				html += '    <h4>Specifications</h4>';
				html += '    <div class="specs-grid">';
				if (data.weight) {
					html += '        <div class="spec-item"><span class="label">Weight:</span> <span class="value">' + data.weight + '</span></div>';
				}
				if (data.dimensions) {
					html += '        <div class="spec-item"><span class="label">Dimensions:</span> <span class="value">' + data.dimensions + '</span></div>';
				}
				html += '    </div>';
				html += '</div>';
			}

			// Attributes
			if (data.attributes) {
				html += '<div class="product-section">';
				html += '    <h4>Attributes</h4>';
				html += '    <div class="product-attributes-wrapper">' + data.attributes + '</div>';
				html += '</div>';
			}

			html += '</div>';

			$container.html(html);
		},

		/**
		 * Enable save button
		 */
		enableSaveButton: function () {
			$('#save-all-prices').prop('disabled', false);
		},

		/**
		 * Check save button state
		 */
		checkSaveButtonState: function () {
			var hasChanges = $('.group-price-input.changed, .b2c-price-input.changed').length > 0;
			$('#save-all-prices').prop('disabled', !hasChanges);
		},

		/**
		 * Update pagination
		 */
		updatePagination: function (paginationData) {
			var $pagination = $('#pricing-pagination');
			var html = '';
			var totalItems = 0;
			var currentPage = this.pagination.currentPage;
			var totalPages = this.pagination.totalPages;

			if (typeof paginationData === 'object' && paginationData !== null) {
				totalItems = parseInt(paginationData.total_items || 0, 10);
				currentPage = parseInt(paginationData.current_page || 1, 10);
				totalPages = parseInt(paginationData.total_pages || 1, 10);

				this.pagination.currentPage = currentPage;
				this.pagination.totalPages = totalPages;
				this.pagination.totalItems = totalItems;
			} else {
				totalItems = parseInt(paginationData || 0, 10);
			}

			if (totalPages > 1) {
				if (currentPage > 1) {
					html += '<a href="#" data-page="' + (currentPage - 1) + '">&laquo;</a>';
				}

				var startPage = Math.max(1, currentPage - 2);
				var endPage = Math.min(totalPages, currentPage + 2);

				if (startPage > 1) {
					html += '<a href="#" data-page="1">1</a>';
					if (startPage > 2) {
						html += '<span>...</span>';
					}
				}

				for (var i = startPage; i <= endPage; i++) {
					if (i === currentPage) {
						html += '<span class="current">' + i + '</span>';
					} else {
						html += '<a href="#" data-page="' + i + '">' + i + '</a>';
					}
				}

				if (endPage < totalPages) {
					if (endPage < totalPages - 1) {
						html += '<span>...</span>';
					}
					html += '<a href="#" data-page="' + totalPages + '">' + totalPages + '</a>';
				}

				if (currentPage < totalPages) {
					html += '<a href="#" data-page="' + (currentPage + 1) + '">&raquo;</a>';
				}
			}

			html += '<span class="displaying-num">' + totalItems + ' items</span>';
			$pagination.html(html);
		},

		/**
		 * Validate price input
		 */
		validatePriceInput: function (value) {
			if (value === '') {
				return { valid: true, value: '' };
			}

			var price = parseFloat(value);
			if (isNaN(price)) {
				return {
					valid: false,
					message: 'Please enter a valid number.'
				};
			}

			// Check for negative values
			if (price < 0) {
				return {
					valid: false,
					message: 'Price cannot be negative.'
				};
			}

			// Check for unreasonably high values
			if (price > 999999.99) {
				return {
					valid: false,
					message: 'Price is too high. Maximum allowed is $999,999.99.'
				};
			}

			// Check decimal places
			var decimalPlaces = (price.toString().split('.')[1] || '').length;
			if (decimalPlaces > 2) {
				return {
					valid: false,
					message: 'Price can have at most 2 decimal places.'
				};
			}

			return { valid: true, value: price };
		},

		/**
		 * Show input error message
		 */
		showInputError: function ($input, message) {
			var $wrapper = $input.closest('td');
			var $error = $wrapper.find('.price-error');

			if ($error.length === 0) {
				$error = $('<div class="price-error"></div>');
				$wrapper.append($error);
			}

			$error.text(message).show();
		},

		/**
		 * Hide input error message
		 */
		hideInputError: function ($input) {
			var $wrapper = $input.closest('td');
			$wrapper.find('.price-error').hide();
		},

		/**
		 * Initialize rules summary toggle functionality
		 */
		initRulesSummary: function () {
			var self = this;
			var ns = this.eventNamespace;

			// Handle rules summary toggle click
			$(document).on('click' + ns, '#rules-summary-toggle', function (e) {
				e.preventDefault();
				var $header = $(this);
				var $widget = $header.closest('.rules-summary-widget');
				var $details = $widget.find('#rules-summary-details');
				var $icon = $header.find('#rules-expand-icon');
				var isExpanded = $header.attr('aria-expanded') === 'true';
				var contextType = $header.data('context-type');
				var contextId = $header.data('context-id');

				if (!isExpanded) {
					// Expanding - load content via AJAX
					$icon.addClass('rotating');

					$.ajax({
						url: b2bsk_pricing_manager.ajax_url,
						type: 'POST',
						data: {
							action: 'b2bsk_pricing_manager_toggle_rules',
							context_type: contextType,
							context_id: contextId,
							expanded: true,
							nonce: b2bsk_pricing_manager.nonce
						},
						success: function (response) {
							$icon.removeClass('rotating');

							if (response.success) {
								$details.html(response.data.rules_html);
								$details.slideDown(300);
								$header.attr('aria-expanded', 'true');
								$icon.removeClass('dashicons-arrow-down-alt2').addClass('dashicons-arrow-up-alt2');
							} else {
								alert(response.data.message || b2bsk_pricing_manager.strings.error);
							}
						},
						error: function () {
							$icon.removeClass('rotating');
							alert(b2bsk_pricing_manager.strings.error);
						}
					});
				} else {
					// Collapsing
					$details.slideUp(300);
					$header.attr('aria-expanded', 'false');
					$icon.removeClass('dashicons-arrow-up-alt2').addClass('dashicons-arrow-down-alt2');
				}
			});

			// Handle keyboard accessibility
			$(document).on('keydown' + ns, '#rules-summary-toggle', function (e) {
				if (e.key === 'Enter' || e.key === ' ') {
					e.preventDefault();
					$(this).click();
				}
			});
		}
	};

	/**
	 * Initialize when DOM is ready
	 */
	$(document).ready(function () {
		// Only initialize on pages with pricing manager interface
		if ($('.pricing-manager-interface').length) {
			B2BSKPricingManager.init();
		}
	});

	// Make available globally
	window.B2BSKPricingManager = B2BSKPricingManager;

})(jQuery);

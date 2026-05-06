/**
 * Group Command Center pricing, visibility, and offers extension.
 */
(function ($, window) {
	'use strict';

window.B2BSKGroupCommandCenterPricingVisibility = {
		/**
		 * Legacy pricing handlers were removed during Pricing Table Unification.
		 * Pricing tab behavior now runs exclusively through pricing-manager.js.
		 */

		/**
		 * Load members data with AJAX support for search, sorting, and pagination.
		 */
		loadVisibilityProducts: function () {
			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'get_visibility_products',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.get_visibility_products,
				group_id: b2bsk_command_center.group_id,
				search: $('#visibility-search').val(),
				category_id: $('#visibility-category-filter').val()
			};

			this.setVisibilityStatus('Loading products...', 'loading');

			$.post(b2bsk_command_center.ajax_url, data, function (response) {
				if (response.success) {
					B2BSKCommandCenter.populateListboxes(response.data);
					B2BSKCommandCenter.setVisibilityStatus('Ready', 'success');
				} else {
					B2BSKCommandCenter.setVisibilityStatus(response.data.message || 'Error loading products', 'error');
				}
			}).fail(function () {
				B2BSKCommandCenter.setVisibilityStatus('Network error. Please try again.', 'error');
			});
		},

		/**
		 * Populate the dual listboxes with product data.
		 *
		 * @param {Object} data Response data with visible_products and hidden_products.
		 */
		populateListboxes: function (data) {
			var $hiddenSelect = $('#hidden-products');
			var $visibleSelect = $('#visible-products');

			// Clear existing options
			$hiddenSelect.empty();
			$visibleSelect.empty();

			// Populate hidden products
			if (data.hidden_products && data.hidden_products.length > 0) {
				data.hidden_products.forEach(function (product) {
					var optionText = product.name + (product.sku !== '-' ? ' (' + product.sku + ')' : '');
					$hiddenSelect.append(new Option(optionText, product.id));
				});
			} else {
				$hiddenSelect.append(new Option('No hidden products found', ''));
			}

			// Populate visible products
			if (data.visible_products && data.visible_products.length > 0) {
				data.visible_products.forEach(function (product) {
					var optionText = product.name + (product.sku !== '-' ? ' (' + product.sku + ')' : '');
					$visibleSelect.append(new Option(optionText, product.id));
				});
			} else {
				$visibleSelect.append(new Option('No visible products found', ''));
			}
		},

		/**
		 * Move selected products between listboxes.
		 *
		 * @param {string} action 'add' to make visible, 'remove' to hide.
		 */
		moveSelectedProducts: function (action) {
			var $sourceSelect = action === 'add' ? $('#hidden-products') : $('#visible-products');
			var $targetSelect = action === 'add' ? $('#visible-products') : $('#hidden-products');
			var $selectedOptions = $sourceSelect.find('option:selected');

			if ($selectedOptions.length === 0) {
				this.setVisibilityStatus('Please select products to move', 'error');
				return;
			}

			var self = this;
			var productIds = [];

			$selectedOptions.each(function () {
				var productId = parseInt($(this).val());
				if (productId > 0) {
					productIds.push(productId);
				}
			});

			if (productIds.length === 0) {
				return;
			}

			this.setVisibilityStatus('Updating visibility...', 'loading');

			// Process each product
			var processed = 0;
			var errors = [];

			productIds.forEach(function (productId) {
				var data = {
					action: 'b2bsk_command_center_action',
					sub_action: 'update_product_visibility',
					security: b2bsk_command_center.nonces.command_center,
					nonce: b2bsk_command_center.nonces.update_product_visibility,
					group_id: b2bsk_command_center.group_id,
					product_id: productId,
					visibility_action: action
				};

				$.post(b2bsk_command_center.ajax_url, data, function (response) {
					processed++;

					if (response.success) {
						// Move the option to target listbox
						var $option = $sourceSelect.find('option[value="' + productId + '"]');
						$option.remove();
						$targetSelect.append($option);
					} else {
						errors.push(response.data.message || 'Unknown error');
					}

					// Update status when all are processed
					if (processed === productIds.length) {
						if (errors.length > 0) {
							self.setVisibilityStatus('Some updates failed: ' + errors.join(', '), 'error');
						} else {
							self.setVisibilityStatus('Visibility updated successfully', 'success');
						}
					}
				}).fail(function () {
					processed++;
					errors.push('Network error for product ' + productId);

					if (processed === productIds.length) {
						self.setVisibilityStatus('Network errors occurred', 'error');
					}
				});
			});
		},

		/**
		 * Set visibility status message.
		 *
		 * @param {string} message Status message.
		 * @param {string} type    Status type (loading/success/error).
		 */
		setVisibilityStatus: function (message, type) {
			var $status = $('#visibility-status-message');
			var $spinner = $('#visibility-spinner');
			var $container = $('.visibility-status');

			$status.text(message);

			// Remove existing classes
			$container.removeClass('success error');

			if (type === 'loading') {
				$spinner.show();
			} else {
				$spinner.hide();
				if (type === 'success') {
					$container.addClass('success');
				} else if (type === 'error') {
					$container.addClass('error');
				}
			}
		},

		/**
		 * Load group offers.
		 */
		loadGroupOffers: function () {
			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'get_group_offers',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.get_group_offers,
				group_id: b2bsk_command_center.group_id
			};

			$.post(b2bsk_command_center.ajax_url, data, function (response) {
				if (response.success) {
					B2BSKCommandCenter.displayGroupOffers(response.data.offers);
				} else {
					// Failed to load offers
				}
			}).fail(function () {
				// Network error loading offers
			});
		},

		/**
		 * Display group offers in the offers tab.
		 *
		 * @param {Array} offers Array of offer objects.
		 */
		displayGroupOffers: function (offers) {
			var $container = $('.offers-list');

			if (!$container.length) {
				// Create container if it doesn't exist
				$('#offers .b2bsk-content-widget .content-body').append('<div class="offers-list"></div>');
				$container = $('.offers-list');
			}

			if (offers.length === 0) {
				$container.html('<p>No offers found targeting this group.</p>');
				return;
			}

			var html = '';
			offers.forEach(function (offer) {
				html += '<div class="offer-item">';
				html += '<div class="offer-info">';
				html += '<h4>' + offer.title + '</h4>';
				html += '<div class="offer-meta">Created: ' + offer.date + '</div>';
				html += '</div>';
				html += '<div class="offer-actions">';
				html += '<span class="offer-status ' + offer.status + '">' + offer.status + '</span>';
				html += '<a href="' + offer.edit_url + '" class="button button-small">Edit</a>';
				html += '</div>';
				html += '</div>';
			});

			$container.html(html);
		}
	};
}(jQuery, window));

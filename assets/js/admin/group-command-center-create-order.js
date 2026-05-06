/**
 * Group Command Center create-order and quote extension.
 */
(function ($, window) {
	'use strict';

	window.B2BSKGroupCommandCenterCreateOrder = {
		initCreateOrderTab: function () {
			// Initialize Select2 when create_order tab is accessed
			$(document).on('click', 'a[href="#create_order"]', function () { // Fixed: underscore
				setTimeout(function () {
					if (!B2BSKCommandCenter.customersLoaded) {
						B2BSKCommandCenter.initCustomerSelect2();
					}
				}, 100); // Small delay to ensure tab content is visible
			});

			// Also try to initialize on tab content show
			$(document).on('tabsactivate', '#b2bsk-command-center-tabs', function (event, ui) {
				if (ui.newPanel.attr('id') === 'create_order') { // Fixed: underscore
					setTimeout(function () {
						if (!B2BSKCommandCenter.customersLoaded) {
							B2BSKCommandCenter.initCustomerSelect2();
						}
					}, 100);
				}
			});

			// Customer selection change
			$(document).on('change', '#order-customer-select', function () {
				var customerId = $(this).val();
				if (customerId) {
					B2BSKCommandCenter.loadCustomerContext(customerId);
				} else {
					B2BSKCommandCenter.hideOrderPanels();
				}
			});

			// Auto-load QuickOrder functionality is now called directly when customer is selected

			// Load customer history
			$(document).on('click', '#load-customer-history', function () {
				var customerId = $('#order-customer-select').val();
				if (customerId) {
					B2BSKCommandCenter.loadCustomerHistory(customerId);
				}
			});

			// Order creation actions
			$(document).on('click', '#create-draft-order', function () {
				B2BSKCommandCenter.createDraftOrder();
			});

			$(document).on('click', '#generate-quote', function () {
				B2BSKCommandCenter.generateQuote();
			});

			$(document).on('click', '#save-for-later', function () {
				B2BSKCommandCenter.saveForLater();
			});

			$(document).on('click', '#email-quote', function () {
				B2BSKCommandCenter.emailQuote();
			});

			// Manual load customers button
			$(document).on('click', '#load-customers-btn', function () {
				var $btn = $(this);
				$btn.prop('disabled', true).find('.dashicons').addClass('spin');
				B2BSKCommandCenter.customersLoaded = false; // Reset flag
				B2BSKCommandCenter.initCustomerSelect2();
				setTimeout(function () {
					$btn.prop('disabled', false).find('.dashicons').removeClass('spin');
				}, 2000);
			});

			// Initialize immediately if create_order tab is already visible
			if ($('#create_order').is(':visible') && $('#order-customer-select').length) { // Fixed: underscore
				setTimeout(function () {
					B2BSKCommandCenter.initCustomerSelect2();
				}, 500);
			}
		},

		/**
		 * Initialize Select2 for customer selection with AJAX.
		 */
		initCustomerSelect2: function () {
			if (B2BSKCommandCenter.customersLoaded) {
				return;
			}

			var $select = $('#order-customer-select');

			if (!$select.length) {
				return;
			}

			// Check if already initialized as SelectWoo/Select2
			if ($select.hasClass('select2-hidden-accessible') || $select.data('select2') || $select.data('selectWoo')) {
				B2BSKCommandCenter.customersLoaded = true;
				return;
			}

			// Check if the parent tab is visible - Select2 needs visible elements
			var $tab = $('#create_order');

			if (!$tab.hasClass('active') && !$tab.is(':visible')) {
				// Force tab to be active for initialization
				$tab.addClass('active').show();
			}

			// Check if selectWoo (WooCommerce) or select2 is available
			var hasSelectLibrary = false;
			var selectMethod = '';

			if (typeof $.fn.selectWoo !== 'undefined') {
				hasSelectLibrary = true;
				selectMethod = 'selectWoo';
			} else if (typeof $.fn.select2 !== 'undefined') {
				hasSelectLibrary = true;
				selectMethod = 'select2';
			}

			if (!hasSelectLibrary) {
				B2BSKCommandCenter.loadBasicCustomers();
				return;
			}

			try {
				// Initialize with the detected library
				var selectConfig = {
					ajax: {
						url: b2bsk_command_center.ajax_url,
						dataType: 'json',
						delay: 250,
						type: 'POST',
						data: function (params) {
							return {
								action: 'b2bsk_command_center_action',
								sub_action: 'get_group_customers',
								security: b2bsk_command_center.nonces.command_center,
								nonce: b2bsk_command_center.nonces.get_group_customers,
								group_id: b2bsk_command_center.group_id,
								search: params.term || '',
								page: params.page || 1
							};
						},
						processResults: function (data, params) {
							params.page = params.page || 1;

							if (data.success) {
								return {
									results: data.data.results,
									pagination: {
										more: data.data.pagination.more
									}
								};
							} else {
								B2BSKCommandCenter.showNotice(data.data ? data.data.message : 'Failed to load customers', 'error');
								return { results: [] };
							}
						},
						cache: true
					},
					placeholder: b2bsk_command_center.strings.choose_customer || 'Choose a customer from this group...',
					allowClear: true,
					minimumInputLength: 0,
					templateResult: B2BSKCommandCenter.formatCustomerResult,
					templateSelection: B2BSKCommandCenter.formatCustomerSelection,
					escapeMarkup: function (markup) {
						return markup;
					}
				};

				// Initialize with the appropriate method
				$select[selectMethod](selectConfig);

				// Load initial data on focus if empty (use dynamic event name)
				var openEvent = selectMethod + ':open';
				$select.on(openEvent, function () {
					if ($select.find('option').length <= 1) {
						// Trigger a search to load initial results
						$select[selectMethod]('trigger', 'query', {
							term: ''
						});
					}
				});

				// Hide load button since select library handles loading
				$('#load-customers-btn').hide();
				$('#customer-count').text(selectMethod + ' search enabled');

				B2BSKCommandCenter.customersLoaded = true;

			} catch (error) {
				B2BSKCommandCenter.loadBasicCustomers();
			}
		},

		/**
		 * Fallback method to load customers without Select2.
		 */
		loadBasicCustomers: function () {
			var $select = $('#order-customer-select');
			var $loadBtn = $('#load-customers-btn');
			var $count = $('#customer-count');


			// Show load button as fallback
			$loadBtn.show();

			// Auto-load customers immediately for better UX
			this.performBasicCustomerLoad();

			// Add retry button for Select2 initialization
			var $retryBtn = $('<button type="button" class="button button-secondary" style="margin-left: 10px;">' +
				'<span class="dashicons dashicons-update"></span> Try Select2 Again</button>');
			$retryBtn.on('click', function () {
				B2BSKCommandCenter.customersLoaded = false;
				B2BSKCommandCenter.initCustomerSelect2();
			});
			$loadBtn.after($retryBtn);
		},

		/**
		 * Perform the actual customer loading via AJAX.
		 */
		performBasicCustomerLoad: function () {
			var $select = $('#order-customer-select');
			var $loadBtn = $('#load-customers-btn');
			var $count = $('#customer-count');

			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'get_group_customers',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.get_group_customers,
				group_id: b2bsk_command_center.group_id,
				search: '',
				page: 1
			};

			$count.text('Loading customers...');

			$.post(b2bsk_command_center.ajax_url, data, function (response) {
				if (response.success && response.data.results) {
					$select.empty().append('<option value="">Choose a customer from this group...</option>');

					response.data.results.forEach(function (customer) {
						$select.append('<option value="' + customer.id + '">' + customer.text + '</option>');
					});

					var totalCount = response.data.total_count || response.data.results.length;
					$count.text(totalCount + ' customers available');

					B2BSKCommandCenter.customersLoaded = true;
				} else {
					$count.text('Failed to load customers');
					B2BSKCommandCenter.showNotice(response.data.message || 'Failed to load customers', 'error');
				}
			}).fail(function (xhr, status, error) {
				$count.text('Network error');
				B2BSKCommandCenter.showNotice('Network error loading customers', 'error');
			});
		},

		/**
		 * Format customer result for Select2 dropdown.
		 *
		 * @param {Object} customer Customer data.
		 * @return {string} HTML markup.
		 */
		formatCustomerResult: function (customer) {
			if (customer.loading) {
				return customer.text;
			}

			if (!customer.name) {
				return customer.text;
			}

			var html = '<div class="select2-customer-result">';
			html += '<div class="customer-name">' + customer.name + '</div>';
			html += '<div class="customer-email">' + customer.email + '</div>';
			if (customer.orders_count > 0) {
				html += '<div class="customer-stats">';
				html += '<span class="orders">' + customer.orders_count + ' orders</span>';
				if (customer.total_spent > 0) {
					html += '<span class="spent">$' + parseFloat(customer.total_spent).toFixed(2) + ' spent</span>';
				}
				html += '</div>';
			}
			html += '</div>';

			return html;
		},

		/**
		 * Format customer selection for Select2.
		 *
		 * @param {Object} customer Customer data.
		 * @return {string} Text to display.
		 */
		formatCustomerSelection: function (customer) {
			if (customer.name) {
				return customer.name + ' (' + customer.email + ')';
			}
			return customer.text;
		},


		/**
		 * Load customer context information.
		 *
		 * @param {number} customerId Customer ID.
		 */
		loadCustomerContext: function (customerId) {
			// First try to get data from select library selection
			var $select = $('#order-customer-select');
			var selectedData = null;

			// Try to get data from whichever select library is active
			try {
				if (typeof $.fn.selectWoo !== 'undefined' && $select.data('selectWoo')) {
					selectedData = $select.selectWoo('data')[0];
				} else if (typeof $.fn.select2 !== 'undefined' && $select.data('select2')) {
					selectedData = $select.select2('data')[0];
				}
			} catch (e) {
			}

			// If we have rich data from Select2, use it for quick display
			if (selectedData && selectedData.name) {
				B2BSKCommandCenter.displayCustomerContext({
					name: selectedData.name,
					email: selectedData.email,
					total_orders: selectedData.orders_count || 0,
					total_spent: selectedData.total_spent ? '$' + parseFloat(selectedData.total_spent).toFixed(2) : '$0.00',
					last_order: 'Loading...',
					group_name: 'Loading...',
					status: '<span class="status-active">Active</span>'
				});

				// Progressive disclosure - show customer context and auto-load QuickOrder
				$('#customer-context-panel').show();
				B2BSKCommandCenter.autoLoadQuickOrder(); // Auto-load QuickOrder interface
				B2BSKCommandCenter.updateProgressStep(2); // Move to step 2 (Add Products)
			}

			// Load complete customer context via AJAX
			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'load_customer_context',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.load_customer_context,
				customer_id: customerId,
				group_id: b2bsk_command_center.group_id
			};

			$.post(b2bsk_command_center.ajax_url, data, function (response) {
				if (response.success) {
					var customer = response.data.customer;
					B2BSKCommandCenter.displayCustomerContext(customer);
				} else {
					B2BSKCommandCenter.showNotice(response.data.message || 'Failed to load customer context', 'error');
				}
			}).fail(function () {
				B2BSKCommandCenter.showNotice('Network error loading customer context', 'error');
			});
		},

		/**
		 * Display customer context in the UI.
		 *
		 * @param {Object} customer Customer data.
		 */
		displayCustomerContext: function (customer) {
			// Update customer context panel
			$('#customer-name').text(customer.name);
			$('#customer-email').text(customer.email);
			$('#customer-group').text(customer.group_name);
			$('#customer-status').html(customer.status);
			$('#customer-orders').text(customer.total_orders);
			$('#customer-spent').html(customer.total_spent);
			$('#customer-last-order').text(customer.last_order);

			// Show panels
			$('#customer-context-panel').show();
			B2BSKCommandCenter.autoLoadQuickOrder(); // Auto-load QuickOrder interface
			B2BSKCommandCenter.updateProgressStep(2); // Move to step 2 (Add Products)

			// Update pricing customer name
			$('#pricing-customer-name').text(customer.name);
		},

		/**
		 * Hide order panels when no customer selected.
		 */
		hideOrderPanels: function () {
			$('#customer-context-panel').hide();
			$('#quickorder-container').hide();
			$('#order-actions-panel').hide();
			B2BSKCommandCenter.updateProgressStep(1); // Reset to step 1
		},

		/**
		 * Update progress step indicator.
		 *
		 * @param {int} step Step number (1, 2, or 3).
		 */
		updateProgressStep: function (step) {
			// Reset all steps
			$('.step').removeClass('active completed');

			// Mark completed steps
			for (var i = 1; i < step; i++) {
				$('#step-' + i).addClass('completed');
			}

			// Mark current step as active
			$('#step-' + step).addClass('active');
		},

		/**
		 * Auto-load QuickOrder interface when customer is selected.
		 */
		autoLoadQuickOrder: function () {
			var customerId = $('#order-customer-select').val();

			if (!customerId) {
				return; // No customer selected, nothing to do
			}

			// Show QuickOrder interface immediately
			$('#quickorder-container').show();
			$('#order-actions-panel').show();

			// Move to step 3 when order actions are available
			B2BSKCommandCenter.updateProgressStep(3); // Move to step 3 (Create Order)

			// Initialize QuickOrder React app if not already done
			if (typeof window.React !== 'undefined' && $('#b2bsk-quick-order-root').length) {
				// Trigger React app initialization if available
				var event = new CustomEvent('b2bsk-quickorder-init', {
					detail: {
						adminMode: true,
						groupContext: b2bsk_command_center.group_id,
						customerId: customerId
					}
				});
				document.dispatchEvent(event);
			}
		},

		/**
		 * Load customer order history.
		 *
		 * @param {number} customerId Customer ID.
		 */
		loadCustomerHistory: function (customerId) {
			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'load_customer_history',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.load_customer_history,
				customer_id: customerId
			};

			$.post(b2bsk_command_center.ajax_url, data, function (response) {
				if (response.success) {
					B2BSKCommandCenter.displayCustomerHistory(response.data.orders);
				} else {
					B2BSKCommandCenter.showNotice(response.data.message || 'Failed to load customer history', 'error');
				}
			}).fail(function () {
				B2BSKCommandCenter.showNotice('Network error loading customer history', 'error');
			});
		},

		/**
		 * Display customer order history.
		 *
		 * @param {Array} orders Array of order objects.
		 */
		displayCustomerHistory: function (orders) {
			var $container = $('.customer-stats');

			if (orders.length === 0) {
				B2BSKCommandCenter.showNotice('No order history found for this customer', 'info');
				return;
			}

			// Create history modal or expand existing stats
			var html = '<div class="customer-history-modal">';
			html += '<div class="history-header"><h4>Recent Orders</h4></div>';
			html += '<div class="history-list">';

			orders.forEach(function (order) {
				html += '<div class="history-item">';
				html += '<div class="order-info">';
				html += '<strong>Order #' + order.id + '</strong>';
				html += '<span class="order-date">' + order.date + '</span>';
				html += '</div>';
				html += '<div class="order-meta">';
				html += '<span class="order-status ' + order.status + '">' + order.status + '</span>';
				html += '<span class="order-total">' + order.total + '</span>';
				html += '<span class="order-items">' + order.item_count + ' items</span>';
				html += '</div>';
				html += '</div>';
			});

			html += '</div>';
			html += '<div class="history-footer">';
			html += '<button type="button" class="button close-history-modal">Close</button>';
			html += '</div>';
			html += '</div>';

			// Remove any existing modal
			$('.customer-history-modal').remove();

			// Add modal to body with overlay
			var $modal = $('<div class="customer-history-overlay">' + html + '</div>');
			$('body').append($modal);

			// Close modal on button click or overlay click
			$modal.on('click', '.close-history-modal, .customer-history-overlay', function (e) {
				if (e.target === this) {
					$modal.remove();
				}
			});

			B2BSKCommandCenter.showNotice('Customer history loaded successfully', 'success');
		},

		/**
		 * Create draft order from current cart.
		 */
		createDraftOrder: function () {
			var customerId = $('#order-customer-select').val();

			if (!customerId) {
				B2BSKCommandCenter.showNotice('Please select a customer first', 'error');
				return;
			}

			// Get cart items (this would integrate with QuickOrder's cart)
			var cartItems = B2BSKCommandCenter.getQuickOrderCartItems();


			if (!cartItems || cartItems.length === 0) {
				B2BSKCommandCenter.showNotice('Please add items to cart first', 'error');
				return;
			}

			var $button = $('#create-draft-order');
			$button.prop('disabled', true).addClass('b2bsk-loading');

			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'create_draft_order',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.create_draft_order,
				customer_id: customerId,
				cart_items: cartItems
			};

			$.post(b2bsk_command_center.ajax_url, data, function (response) {
				$button.prop('disabled', false).removeClass('b2bsk-loading');

				if (response.success) {
					B2BSKCommandCenter.showNotice(response.data.message, 'success');
					// Optionally redirect to edit order
					if (response.data.edit_url) {
						setTimeout(function () {
							window.open(response.data.edit_url, '_blank');
						}, 1000);
					}
				} else {
					B2BSKCommandCenter.showNotice(response.data.message || 'Failed to create draft order', 'error');
				}
			}).fail(function () {
				$button.prop('disabled', false).removeClass('b2bsk-loading');
				B2BSKCommandCenter.showNotice('Network error creating order', 'error');
			});
		},

		/**
		 * Generate quote from current cart.
		 */
		generateQuote: function () {
			var customerId = $('#order-customer-select').val();

			if (!customerId) {
				B2BSKCommandCenter.showNotice('Please select a customer first', 'error');
				return;
			}

			var cartItems = B2BSKCommandCenter.getQuickOrderCartItems();

			if (!cartItems || cartItems.length === 0) {
				B2BSKCommandCenter.showNotice('Please add items to cart first', 'error');
				return;
			}

			var $button = $('#generate-quote');
			$button.prop('disabled', true).addClass('b2bsk-loading');

			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'generate_quote',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.generate_quote,
				customer_id: customerId,
				cart_items: cartItems
			};

			$.post(b2bsk_command_center.ajax_url, data, function (response) {
				$button.prop('disabled', false).removeClass('b2bsk-loading');

				if (response.success) {
					B2BSKCommandCenter.showNotice(response.data.message, 'success');

					// If redirect URL is provided, redirect to the quote/order
					if (response.data.redirect_url) {
						setTimeout(function () {
							window.location.href = response.data.redirect_url;
						}, 1500); // Short delay to show success message
					}
				} else {
					B2BSKCommandCenter.showNotice(response.data.message || 'Failed to generate quote', 'error');
				}
			}).fail(function () {
				$button.prop('disabled', false).removeClass('b2bsk-loading');
				B2BSKCommandCenter.showNotice('Network error generating quote', 'error');
			});
		},

		/**
		 * Generate cart link.
		 */
		saveForLater: function () {
			var customerId = $('#order-customer-select').val();

			if (!customerId) {
				B2BSKCommandCenter.showNotice('Please select a customer first', 'error');
				return;
			}

			var cartItems = B2BSKCommandCenter.getQuickOrderCartItems();

			if (!cartItems || cartItems.length === 0) {
				B2BSKCommandCenter.showNotice('Please add items to cart first', 'error');
				return;
			}

			var $button = $('#save-for-later');
			$button.prop('disabled', true).addClass('b2bsk-loading');

			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'save_for_later',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.save_for_later,
				customer_id: customerId,
				cart_items: cartItems
			};

			$.post(b2bsk_command_center.ajax_url, data, function (response) {
				$button.prop('disabled', false).removeClass('b2bsk-loading');

				if (response.success) {
					// Show the cart link in a modal or copy-to-clipboard interface
					B2BSKCommandCenter.showCartLinkModal(response.data);
				} else {
					B2BSKCommandCenter.showNotice(response.data.message || 'Failed to generate cart link', 'error');
				}
			}).fail(function () {
				$button.prop('disabled', false).removeClass('b2bsk-loading');
				B2BSKCommandCenter.showNotice('Network error generating cart link', 'error');
			});
		},

		/**
		 * Show cart link modal with copy functionality.
		 */
		showCartLinkModal: function (data) {
			var modalHtml = '<div id="cart-link-modal" class="b2bsk-modal">' +
				'<div class="b2bsk-modal-content">' +
				'<div class="b2bsk-modal-header">' +
				'<h3><span class="dashicons dashicons-share"></span> Cart Link Generated</h3>' +
				'<button type="button" class="b2bsk-modal-close">&times;</button>' +
				'</div>' +
				'<div class="b2bsk-modal-body">' +
				'<p><strong>Cart created for:</strong> ' + data.customer_name + '</p>' +
				'<p><strong>Items:</strong> ' + data.item_count + '</p>' +
				'<p><strong>Expires:</strong> ' + data.expires + '</p>' +
				'<div class="cart-link-container">' +
				'<label for="cart-link-input">Shareable Cart Link:</label>' +
				'<div class="cart-link-input-group">' +
				'<input type="text" id="cart-link-input" value="' + data.cart_link + '" readonly>' +
				'<button type="button" id="copy-cart-link" class="button button-primary">' +
				'<span class="dashicons dashicons-admin-page"></span> Copy' +
				'</button>' +
				'</div>' +
				'<p class="description">Send this link to the customer so they can add these items to their cart with the correct pricing.</p>' +
				'</div>' +
				'</div>' +
				'<div class="b2bsk-modal-footer">' +
				'<button type="button" class="button button-secondary b2bsk-modal-close">Close</button>' +
				'</div>' +
				'</div>' +
				'</div>';

			// Remove existing modal if present
			$('#cart-link-modal').remove();

			// Add modal to page
			$('body').append(modalHtml);

			// Show modal
			$('#cart-link-modal').show();

			// Select the link text for easy copying
			$('#cart-link-input').select();

			// Copy to clipboard functionality
			$('#copy-cart-link').on('click', function () {
				var $input = $('#cart-link-input');
				$input.select();
				document.execCommand('copy');

				var $button = $(this);
				var originalText = $button.html();
				$button.html('<span class="dashicons dashicons-yes"></span> Copied!');

				setTimeout(function () {
					$button.html(originalText);
				}, 2000);

				B2BSKCommandCenter.showNotice('Cart link copied to clipboard!', 'success');
			});

			// Close modal functionality
			$('.b2bsk-modal-close').on('click', function () {
				$('#cart-link-modal').remove();
			});

			// Close on outside click
			$('#cart-link-modal').on('click', function (e) {
				if (e.target === this) {
					$(this).remove();
				}
			});
		},

		/**
		 * Email quote to customer.
		 */
		emailQuote: function () {
			var customerId = $('#order-customer-select').val();

			if (!customerId) {
				B2BSKCommandCenter.showNotice('Please select a customer first', 'error');
				return;
			}

			var cartItems = B2BSKCommandCenter.getQuickOrderCartItems();

			if (!cartItems || cartItems.length === 0) {
				B2BSKCommandCenter.showNotice('Please add items to cart first', 'error');
				return;
			}


			var $button = $('#email-quote');
			$button.prop('disabled', true).addClass('b2bsk-loading');

			var data = {
				action: 'b2bsk_command_center_action',
				sub_action: 'email_quote',
				security: b2bsk_command_center.nonces.command_center,
				nonce: b2bsk_command_center.nonces.email_quote,
				customer_id: customerId,
				cart_items: cartItems
			};


			$.post(b2bsk_command_center.ajax_url, data, function (response) {
				$button.prop('disabled', false).removeClass('b2bsk-loading');


				if (response.success) {
					B2BSKCommandCenter.showNotice(response.data.message, 'success');
				} else {
					B2BSKCommandCenter.showNotice(response.data.message || 'Failed to email quote', 'error');
				}
			}).fail(function (xhr, status, error) {
				$button.prop('disabled', false).removeClass('b2bsk-loading');
				B2BSKCommandCenter.showNotice('Network error emailing quote', 'error');
			});
		},

		/**
		 * Get cart items from QuickOrder interface.
		 *
		 * @return {Array} Array of cart items.
		 */
		getQuickOrderCartItems: function () {
			// Try to get cart data from QuickOrder React app Zustand store
			if (window.React && document.getElementById('b2bsk-quick-order-root')) {
				// Try to access the cart from React component state
				try {
					// Look for cart data in the QuickOrder component's order summary
					var cartItems = [];
					$('.cart-item').each(function () {
						var $item = $(this);
						var productName = $item.find('.cart-item-name').text().trim();
						var quantity = parseInt($item.find('.quantity-stepper').val()) || 0;

						// Try to extract product ID from data attributes or other sources
						var productId = $item.closest('[data-product-id]').data('product-id');
						if (!productId) {
							// If no data attribute, try to find it from the product table
							$('.product-row').each(function () {
								var $productRow = $(this);
								if ($productRow.find('.product-name').text().trim() === productName) {
									productId = $productRow.data('product-id');
									return false; // break
								}
							});
						}

						if (productId && quantity > 0) {
							cartItems.push({
								product_id: parseInt(productId),
								quantity: quantity,
								variation_id: 0
							});
						}
					});

					if (cartItems.length > 0) {
						return cartItems;
					}
				} catch (e) {
				}
			}

			// Fallback: Try to get cart data from localStorage if QuickOrder uses it
			try {
				var storedCart = localStorage.getItem('b2b_sales_kit_quickorder_cart');
				if (storedCart) {
					var cartData = JSON.parse(storedCart);
					return cartData.items || [];
				}
			} catch (e) {
			}

			// Final fallback: Check if there are any visible product rows with quantities
			var cartItems = [];
			$('#b2bsk-quick-order-root').find('[data-product-id]').each(function () {
				var $row = $(this);
				var productId = $row.data('product-id');
				var quantity = parseInt($row.find('input[type="number"], .quantity-input').val()) || 0;

				if (quantity > 0) {
					cartItems.push({
						product_id: productId,
						quantity: quantity,
						variation_id: $row.data('variation-id') || 0
					});
				}
			});

			return cartItems;
		},

		/**
		 * Start editing group title.
		 */
	};
}(jQuery, window));

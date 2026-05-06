/**
 * UnifiedOrderSidebar - Shared order summary component for B2B Portal
 * 
 * Renders and manages the live order sidebar across Quick Order and Re-order tabs
 * 
 * @package B2B Sales Kit
 * @version 1.0.0
 */
(function($, window) {
    'use strict';

    const UnifiedOrderSidebar = {
        // Configuration
        selectors: {
            container: '.live-order-summary',
            mainLayout: '.ordering-suite-layout',
            emptyState: '.b2bsk-empty-cart',
            itemsContainer: '.b2bsk-cart-items',
            totalsContainer: '.b2bsk-cart-totals',
            actionsContainer: '.b2bsk-cart-actions',
            clearButton: '#clear-order-btn',
            submitButton: '#add-all-to-cart-btn',
            totalItems: '.total-items',
            totalAmount: '.total-amount',
            toggleButton: '.b2bsk-summary-toggle-btn',
            floatingToggle: '.b2bsk-floating-cart-toggle'
        },

        // State - exactly like React app
        summaryVisible: false,
        isMobile: false,
        hasAutoShown: false,

        // Initialize the sidebar
        init: function() {
            // Get LiveOrder instance
            this.liveOrder = B2BSK.LiveOrder.getInstance();
            
            // Detect mobile and set initial state
            this.detectMobile();
            this.initializeState();
            
            // Subscribe to LiveOrder changes
            this.liveOrder.subscribe(this.handleOrderUpdate.bind(this));
            
            // Bind events
            this.bindEvents();
            
            // Setup responsive behavior
            this.setupResponsiveBehavior();
            
            // Initial render and state application
            this.render();
            this.applyVisibilityState();
        },

        // Initialize state - exactly like React app with localStorage persistence
        initializeState: function() {
            // Check if user has a saved preference
            const savedState = localStorage.getItem('b2bsk_sidebar_visible');
            
            if (savedState !== null) {
                // Use saved preference
                this.summaryVisible = savedState === 'true';
                console.log('📦 UnifiedOrderSidebar: Restored saved state:', this.summaryVisible);
            } else {
                // Default to hidden (collapsed)
                this.summaryVisible = false;
            }
            
            this.hasAutoShown = false;
            
            // Create floating button if starting hidden
            if (!this.summaryVisible) {
                this.createFloatingToggle();
            }
        },

        // Detect mobile viewport - match React app breakpoint
        detectMobile: function() {
            this.isMobile = window.innerWidth <= 1024;
        },

        // Setup responsive behavior like React version
        setupResponsiveBehavior: function() {
            const self = this;
            
            // Listen for resize events
            $(window).on('resize', function() {
                self.detectMobile();
                self.applyVisibilityState();
            });
        },

        // Apply visibility state - replaces updateDisplayMode
        applyVisibilityState: function() {
            const $container = $(this.selectors.container);
            const $mainLayout = $(this.selectors.mainLayout);
            const $floatingToggle = $('.b2bsk-floating-cart-toggle, .floating-cart-toggle');
            
            // Apply mobile class
            if (this.isMobile) {
                $container.addClass('mobile-floating');
            } else {
                $container.removeClass('mobile-floating');
            }
            
            if (this.summaryVisible) {
                // Summary is visible
                if (this.isMobile) {
                    // Mobile: slide up from bottom
                    $container.removeClass('hidden').addClass('visible');
                } else {
                    // Desktop: show as sidebar column
                    $container.removeClass('hidden').show();
                    $mainLayout.addClass('summary-visible');
                }
                // Hide floating toggle when summary is visible
                $floatingToggle.hide();
            } else {
                // Summary is hidden
                if (this.isMobile) {
                    // Mobile: slide down, show only toggle bar
                    $container.removeClass('visible').addClass('hidden');
                } else {
                    // Desktop: completely hide
                    $container.addClass('hidden').hide();
                    $mainLayout.removeClass('summary-visible');
                }
                // Show floating toggle when summary is hidden
                this.createFloatingToggle();
                $floatingToggle.show();
            }
        },

        // Detect if Quick Order module CSS is available
        detectQuickOrderModule: function() {
            // Check for Quick Order specific CSS classes in stylesheets
            const stylesheets = document.styleSheets;
            
            for (let i = 0; i < stylesheets.length; i++) {
                try {
                    const sheet = stylesheets[i];
                    if (!sheet.cssRules && !sheet.rules) continue;
                    
                    const rules = sheet.cssRules || sheet.rules;
                    for (let j = 0; j < rules.length; j++) {
                        const rule = rules[j];
                        if (rule.selectorText && rule.selectorText.includes('.floating-cart-toggle')) {
                            console.log('✅ UnifiedOrderSidebar: Quick Order CSS detected');
                            return true;
                        }
                    }
                } catch (e) {
                    // Cross-origin or other CSS access issues - continue checking
                    continue;
                }
            }
            
            // Alternative check: Look for Quick Order elements in DOM
            if ($('.qo-floating-cart-toggle, .quick-order-floating').length > 0) {
                console.log('✅ UnifiedOrderSidebar: Quick Order DOM elements detected');
                return true;
            }
            
            console.log('🔍 UnifiedOrderSidebar: Quick Order CSS not detected, using fallback');
            return false;
        },

        // Create floating toggle button with Quick Order style detection
        createFloatingToggle: function() {
            if ($('.b2bsk-floating-cart-toggle, .floating-cart-toggle').length) return;
            
            const itemCount = this.liveOrder ? this.liveOrder.getItemCount() : 0;
            
            // Detect if Quick Order module is available by checking for its CSS
            const hasQuickOrderCSS = this.detectQuickOrderModule();
            
            if (hasQuickOrderCSS) {
                // Use Quick Order's exact classes and structure
                const countBadge = itemCount > 0 ? `<span class="floating-cart-count">${itemCount}</span>` : '';
                const toggleHtml = `
                    <div class="floating-cart-toggle">
                        <button type="button" class="floating-toggle-btn" aria-label="Show order summary">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="9" cy="21" r="1"></circle>
                                <circle cx="20" cy="21" r="1"></circle>
                                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                            </svg>
                            ${countBadge}
                        </button>
                    </div>
                `;
                console.log('✨ UnifiedOrderSidebar: Using Quick Order floating button styles');
                $('body').append(toggleHtml);
            } else {
                // Fallback to our custom styles with improved design
                const countBadge = itemCount > 0 ? `<span class="b2bsk-floating-cart-count">${itemCount}</span>` : '';
                const toggleHtml = `
                    <div class="b2bsk-floating-cart-toggle">
                        <button type="button" class="b2bsk-floating-toggle-btn" aria-label="Show order summary">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="9" cy="21" r="1"></circle>
                                <circle cx="20" cy="21" r="1"></circle>
                                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                            </svg>
                            ${countBadge}
                        </button>
                    </div>
                `;
                console.log('🔧 UnifiedOrderSidebar: Using fallback floating button styles');
                $('body').append(toggleHtml);
            }
        },

        // Remove floating toggle button
        removeFloatingToggle: function() {
            $('.b2bsk-floating-cart-toggle, .floating-cart-toggle').remove();
        },

        // Save state to localStorage
        saveState: function() {
            try {
                localStorage.setItem('b2bsk_sidebar_visible', this.summaryVisible.toString());
                console.log('💾 UnifiedOrderSidebar: State saved:', this.summaryVisible);
                
                // Brief visual feedback that preference was saved
                this.showPreferenceSaved();
            } catch (error) {
                console.warn('⚠️ UnifiedOrderSidebar: Failed to save state to localStorage:', error);
            }
        },

        // Clear saved preference (utility method)
        clearSavedState: function() {
            try {
                localStorage.removeItem('b2bsk_sidebar_visible');
                console.log('🗑️ UnifiedOrderSidebar: Saved state cleared');
            } catch (error) {
                console.warn('⚠️ UnifiedOrderSidebar: Failed to clear saved state:', error);
            }
        },

        // Show brief visual feedback that preference was saved
        showPreferenceSaved: function() {
            // Create a tiny notification element
            const $notification = $('<div class="b2bsk-preference-saved">Preference saved</div>');
            
            // Add to body with positioning
            $('body').append($notification);
            
            // Position near the sidebar toggle area
            const toggleButton = $('.b2bsk-summary-toggle-btn, .b2bsk-floating-toggle-btn, .floating-toggle-btn').first();
            if (toggleButton.length) {
                const offset = toggleButton.offset();
                $notification.css({
                    position: 'absolute',
                    top: offset.top - 30,
                    left: offset.left,
                    zIndex: 10001,
                    fontSize: '11px',
                    background: 'var(--b2bsk-success)',
                    color: 'white',
                    padding: '4px 8px',
                    borderRadius: '3px',
                    opacity: 0
                });
            }
            
            // Animate in and out
            $notification.animate({ opacity: 1 }, 200)
                        .delay(1000)
                        .animate({ opacity: 0 }, 200, function() {
                            $notification.remove();
                        });
        },

        // Show sidebar - like React setSummaryVisible(true)
        show: function() {
            this.summaryVisible = true;
            this.applyVisibilityState();
            this.updateToggleButton();
            this.saveState(); // Persist user preference
        },

        // Hide sidebar - like React setSummaryVisible(false)
        hide: function() {
            this.summaryVisible = false;
            this.applyVisibilityState();
            this.updateToggleButton();
            this.saveState(); // Persist user preference
        },

        // Toggle sidebar visibility - like React setSummaryVisible(!summaryVisible)
        toggle: function() {
            this.summaryVisible = !this.summaryVisible;
            this.applyVisibilityState();
            this.updateToggleButton();
            this.saveState(); // Persist user preference
        },

        // Update toggle button state
        updateToggleButton: function() {
            const itemCount = this.liveOrder ? this.liveOrder.getItemCount() : 0;
            
            // Update floating toggle count for both Quick Order and fallback styles
            const $floatingCountQO = $('.floating-cart-count');
            const $floatingCountFallback = $('.b2bsk-floating-cart-count');
            
            if (itemCount > 0) {
                // Update Quick Order style count
                if ($floatingCountQO.length) {
                    $floatingCountQO.text(itemCount);
                } else if ($('.floating-toggle-btn').length) {
                    $('.floating-toggle-btn').append(`<span class="floating-cart-count">${itemCount}</span>`);
                }
                
                // Update fallback style count
                if ($floatingCountFallback.length) {
                    $floatingCountFallback.text(itemCount);
                } else if ($('.b2bsk-floating-toggle-btn').length) {
                    $('.b2bsk-floating-toggle-btn').append(`<span class="b2bsk-floating-cart-count">${itemCount}</span>`);
                }
            } else {
                // Remove count badges when no items
                $floatingCountQO.remove();
                $floatingCountFallback.remove();
            }
        },

        // Bind UI events
        bindEvents: function() {
            const self = this;

            // Clear all button
            $(document).on('click', this.selectors.clearButton, function(e) {
                e.preventDefault();
                if (confirm('Are you sure you want to clear all items from your order?')) {
                    self.liveOrder.clear();
                }
            });

            // Floating toggle button (both Quick Order and fallback styles)
            $(document).on('click', '.b2bsk-floating-toggle-btn, .floating-toggle-btn', function(e) {
                e.preventDefault();
                self.show();
            });

            // Summary toggle button (if exists)
            $(document).on('click', this.selectors.toggleButton, function(e) {
                e.preventDefault();
                self.toggle();
            });

            // Submit order button
            $(document).on('click', this.selectors.submitButton, function(e) {
                e.preventDefault();
                self.submitOrder();
            });

            // Quantity change in sidebar
            $(document).on('change', '.b2bsk-cart-item .b2bsk-quantity-stepper', function() {
                const productId = $(this).closest('.b2bsk-cart-item').data('product-id');
                const newQuantity = parseInt($(this).val()) || 0;
                self.liveOrder.updateQuantity(productId, newQuantity);
            });

            // Remove item button
            $(document).on('click', '.b2bsk-cart-item .b2bsk-remove-item-btn', function(e) {
                e.preventDefault();
                const productId = $(this).closest('.b2bsk-cart-item').data('product-id');
                self.liveOrder.removeItem(productId);
            });
        },

        // Handle order updates from LiveOrderManager
        handleOrderUpdate: function(state) {
            this.render(state);
            
            // Smart auto-show logic - respect user preference
            const itemCount = this.liveOrder ? this.liveOrder.getItemCount() : 0;
            const hasUserPreference = localStorage.getItem('b2bsk_sidebar_visible') !== null;
            
            if (itemCount > 0 && !this.summaryVisible && !this.hasAutoShown && !hasUserPreference) {
                // Only auto-show if user hasn't set a preference
                this.summaryVisible = true;
                this.hasAutoShown = true;
                this.applyVisibilityState();
                console.log('📺 UnifiedOrderSidebar: Auto-showed (no user preference set)');
            }
            
            // Update toggle button states
            this.updateToggleButton();
        },

        // Render the sidebar based on current state
        render: function(state) {
            const $container = $(this.selectors.container);
            if (!$container.length) return;

            // Get current state from LiveOrder
            const items = this.liveOrder ? this.liveOrder.getItems() : [];
            const isEmpty = items.length === 0;

            if (isEmpty) {
                // Show empty state
                $(this.selectors.emptyState).show();
                $(this.selectors.itemsContainer).hide();
                $(this.selectors.totalsContainer).hide();
                $(this.selectors.actionsContainer).hide();
                $(this.selectors.clearButton).hide();
            } else {
                // Hide empty state
                $(this.selectors.emptyState).hide();
                $(this.selectors.itemsContainer).show();
                $(this.selectors.totalsContainer).show();
                $(this.selectors.actionsContainer).show();
                $(this.selectors.clearButton).show();

                // Render items
                this.renderItems(items);
                
                // Update totals
                this.updateTotals();
                
                // Enable/disable submit button
                $(this.selectors.submitButton).prop('disabled', false);
            }
        },

        // Render individual cart items
        renderItems: function(items) {
            const $container = $(this.selectors.itemsContainer);
            const self = this;
            let html = '';

            items.forEach(function(item) {
                // Ensure item has required properties
                if (!item || !item.product_id) {
                    console.warn('UnifiedOrderSidebar: Skipping invalid item:', item);
                    return;
                }
                
                // Provide defaults for missing properties
                const name = item.name || 'Unknown Product';
                const sku = item.sku || '';
                const price = parseFloat(item.price) || 0;
                const quantity = parseInt(item.quantity) || 1;
                const formattedPrice = item.formatted_price || self.formatPrice(price);
                
                html += `
                    <div class="b2bsk-cart-item" data-product-id="${item.product_id}">
                        <div class="b2bsk-cart-item-info">
                            <h4 class="b2bsk-cart-item-name">${self.escapeHtml(name)}</h4>
                            <div class="b2bsk-cart-item-sku">SKU: ${self.escapeHtml(sku)}</div>
                            <div class="b2bsk-cart-item-price">${formattedPrice}</div>
                        </div>
                        <div class="b2bsk-cart-item-controls">
                            <input type="number" 
                                   class="b2bsk-quantity-stepper" 
                                   value="${quantity}" 
                                   min="1" 
                                   max="${item.max_quantity || 9999}"
                                   aria-label="Quantity for ${self.escapeHtml(name)}">
                            <button type="button" 
                                    class="b2bsk-remove-item-btn" 
                                    aria-label="Remove ${self.escapeHtml(name)} from order">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polyline points="3,6 5,6 21,6"></polyline>
                                    <path d="m19,6v14a2,2 0 0,1 -2,2H7a2,2 0 0,1 -2,-2V6m3,0V4a2,2 0 0,1 2,-2h4a2,2 0 0,1 2,2v2"></path>
                                </svg>
                            </button>
                        </div>
                        <div class="b2bsk-cart-item-total">
                            ${self.formatPrice(price * quantity)}
                        </div>
                    </div>
                `;
            });

            $container.html(html);
        },

        // Update totals display
        updateTotals: function() {
            const itemCount = this.liveOrder ? this.liveOrder.getItemCount() : 0;
            const total = this.liveOrder ? this.liveOrder.getTotal() : 0;
            
            $(this.selectors.totalItems).text(itemCount);
            $(this.selectors.totalAmount).text(this.formatPrice(total));
        },

        // Submit order to cart
        submitOrder: function() {
            const items = this.liveOrder.getItems();
            if (items.length === 0) {
                alert('No items to submit.');
                return;
            }

            // Use the unified AJAX endpoint from b2b-portal-integration.js
            if (window.B2BSK_EXTERNAL_ORDER_MANAGER && window.B2BSK_EXTERNAL_ORDER_MANAGER.submitToCart) {
                window.B2BSK_EXTERNAL_ORDER_MANAGER.submitToCart({
                    redirect: true
                }).fail(function() {
                    alert('Failed to submit order. Please try again.');
                });
            } else {
                console.error('UnifiedOrderSidebar: External order manager not available');
                alert('Order submission system not available. Please refresh the page.');
            }
        },

        // Format price (basic implementation)
        formatPrice: function(price) {
            return '$' + parseFloat(price).toFixed(2);
        },

        // Utility: Escape HTML
        escapeHtml: function(text) {
            // Handle undefined, null, or non-string values
            if (text === null || text === undefined) {
                return '';
            }
            
            // Convert to string if not already a string
            text = String(text);
            
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, m => map[m]);
        }
    };

    // Expose globally with utility methods
    window.B2BSK = window.B2BSK || {};
    window.B2BSK.UnifiedOrderSidebar = UnifiedOrderSidebar;
    
    // Debug utilities (accessible via browser console)
    window.B2BSK.UnifiedOrderSidebar.debug = {
        getSavedState: function() {
            return localStorage.getItem('b2bsk_sidebar_visible');
        },
        clearSavedState: function() {
            return UnifiedOrderSidebar.clearSavedState();
        },
        getCurrentState: function() {
            return {
                summaryVisible: UnifiedOrderSidebar.summaryVisible,
                hasAutoShown: UnifiedOrderSidebar.hasAutoShown,
                isMobile: UnifiedOrderSidebar.isMobile,
                savedPreference: localStorage.getItem('b2bsk_sidebar_visible')
            };
        }
    };

    // Auto-initialize when DOM is ready
    $(document).ready(function() {
        // Only initialize if we're on a page with the sidebar
        if ($('.live-order-summary').length > 0) {
            UnifiedOrderSidebar.init();
        }
    });

})(jQuery, window);
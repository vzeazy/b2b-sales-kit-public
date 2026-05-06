/**
 * B2B Sales Kit Global Tab System
 * 
 * Provides tab navigation functionality for admin interfaces
 */

(function($) {
    'use strict';

    /**
     * Initialize tab system
     */
    function initTabs() {
        // Handle tab clicks
        $(document).on('click', '.b2bsk-tabs-nav .b2bsk-tab', function(e) {
            // Only handle JavaScript tabs (not page-level URL tabs)
            if ($(this).attr('href') && $(this).attr('href').indexOf('#') !== 0) {
                return; // Let browser handle URL navigation
            }
            
            e.preventDefault();
            
            var $tab = $(this);
            var $tabContainer = $tab.closest('.b2bsk-tabs-nav');
            var targetId = $tab.attr('href') || $tab.data('target');
            
            // Skip if disabled
            if ($tab.hasClass('disabled')) {
                return;
            }
            
            // Update tab states
            $tabContainer.find('.b2bsk-tab').removeClass('active').attr('aria-selected', 'false');
            $tab.addClass('active').attr('aria-selected', 'true');
            
            // Simple approach: find the content wrapper and target content directly
            if (targetId) {
                // Find all tab content in the document and remove active class
                $('.b2bsk-tab-content').removeClass('active');
                
                // Add active class to the target content
                var $targetContent = $(targetId);
                if ($targetContent.length) {
                    $targetContent.addClass('active');
                }
            }
            
            // Update URL hash without triggering page scroll
            if (targetId && targetId.indexOf('#') === 0) {
                var hashValue = targetId.substring(1);
                if (history.replaceState) {
                    history.replaceState(null, null, '#' + hashValue);
                } else {
                    // Fallback for older browsers
                    window.location.hash = hashValue;
                }
            }
            
            // Trigger custom event on both the tab and document level for better compatibility
            $tab.trigger('b2bsk:tab:activated', {
                tab: $tab,
                targetId: targetId
            });
            
            // Also trigger on document for global listeners
            $(document).trigger('b2bsk:tab:activated', {
                tab: $tab,
                targetId: targetId
            });
        });
    }

    /**
     * Set active tab by ID
     */
    function setActiveTab(tabId, navContainer) {
        console.log('B2BSK Tabs: setActiveTab called with tabId:', tabId);
        
        // Ensure navContainer is a jQuery object if a selector is passed.
        if (typeof navContainer === 'string') {
            navContainer = $(navContainer);
        }

        // If no container is specified, search the whole document.
        var $container = (navContainer && navContainer.length) ? navContainer : $(document);
        
        var $tab = $container.find('.b2bsk-tab[href="#' + tabId + '"], .b2bsk-tab[data-target="#' + tabId + '"]');
        console.log('B2BSK Tabs: Found tab elements:', $tab.length);
        
        if ($tab.length) {
            // Use .first() to avoid triggering multiple times if selector finds more than one
            $tab.first().trigger('click');
        } else {
            console.log('B2BSK Tabs: No tab found for ID:', tabId);
        }
    }

    /**
     * Get currently active tab
     */
    function getActiveTab(containerId) {
        var container = containerId ? $(containerId) : $(document);
        var $activeTab = container.find('.b2bsk-tabs-nav .b2bsk-tab.active');
        
        if ($activeTab.length) {
            var targetId = $activeTab.attr('href') || $activeTab.data('target');
            return targetId ? targetId.replace('#', '') : null;
        }
        
        return null;
    }

    /**
     * Auto-initialize on DOM ready
     */
    $(document).ready(function() {
        initTabs();
        
        // Handle hash-based navigation on page load
        if (window.location.hash) {
            var tabId = window.location.hash.substring(1);
            console.log('B2BSK Tabs: Loading page with hash:', tabId);
            setTimeout(function() {
                setActiveTab(tabId);
            }, 150);
        }
        
        // Handle browser back/forward buttons
        $(window).on('hashchange', function() {
            if (window.location.hash) {
                var tabId = window.location.hash.substring(1);
                console.log('B2BSK Tabs: Hash changed to:', tabId);
                setActiveTab(tabId);
            }
        });
    });

    // Expose API
    window.B2BSKTabs = {
        init: initTabs,
        setActive: setActiveTab,
        getActive: getActiveTab
    };

})(jQuery);
/**
 * Unified Context Navigation JavaScript
 * 
 * Handles the context navigation and view switcher functionality
 * for the unified custom fields admin interface.
 */

jQuery(document).ready(function($) {
    'use strict';

    /**
     * Unified Context Navigation Handler
     */
    class B2BSKUnifiedContext {
        constructor() {
            this.init();
        }

        init() {
            this.bindEvents();
            this.syncContextTabsWithUrl();
            console.log('Unified context navigation initialized');
        }

        /**
         * Sync context tab visual state with current URL on page load
         */
        syncContextTabsWithUrl() {
            const urlParams = new URLSearchParams(window.location.search);
            const urlContext = urlParams.get('context');
            
            if (urlContext && ['registration', 'checkout', 'quote'].includes(urlContext)) {
                this.updateContextTabsVisualState(urlContext);
                console.log('Synced context tabs with URL context:', urlContext);
            } else {
                // Default to registration if no valid context in URL
                this.updateContextTabsVisualState('registration');
                console.log('Synced context tabs with default context: registration');
            }
        }

        bindEvents() {
            // Handle context navigation view switcher (All Fields vs Field Groups)
            $(document).on('click', '.b2bsk-context-navigation-wrapper .view-switch a, .b2bsk-view-switch-wrapper .view-switch a', (e) => {
                e.preventDefault();
                const $target = $(e.target).closest('a');
                const mode = $target.data('mode');
                const tab = $target.data('tab');
                
                console.log('Context navigation view switcher clicked:', mode, tab, $target);
                
                // Handle tab switching (all vs groups vs organize)
                if (tab && (tab === 'all' || tab === 'groups' || tab === 'organize')) {
                    this.handleTabSwitch(tab);
                }
            });
        }

        /**
         * Handle tab switch between All Fields and Field Groups
         * 
         * @param {string} tab Target tab ('all' or 'groups')
         */
        handleTabSwitch(tab) {
            if (!tab) return;

            console.log('Switching to tab:', tab);

            // Get current context - prioritize active filtering system over URL
            const urlParams = new URLSearchParams(window.location.search);
            const urlContext = urlParams.get('context');
            
            // Check if the unified filtering system is active and has a current context
            const contextInput = $('#context-filter').val();
            const $activeContextTab = $('.b2bsk-context-tab.active');
            const activeContext = $activeContextTab.length ? $activeContextTab.data('context') : null;
            
            let currentContext;
            
            // Priority: Active filtering context > Hidden input > URL > default
            if (activeContext && ['registration', 'checkout', 'quote'].includes(activeContext)) {
                currentContext = activeContext;
                console.log('Unified Context: Using active tab context (from filtering system):', currentContext);
            } else if (contextInput && ['registration', 'checkout', 'quote'].includes(contextInput)) {
                currentContext = contextInput;
                console.log('Unified Context: Using hidden input context:', currentContext);
            } else if (urlContext && ['registration', 'checkout', 'quote'].includes(urlContext)) {
                currentContext = urlContext;
                console.log('Unified Context: Using URL context:', currentContext);
            } else {
                currentContext = 'registration';
                console.log('Unified Context: Using default context:', currentContext);
            }
            
            // Build the target URL with context preservation
            const targetUrl = new URL(window.location.href);
            targetUrl.searchParams.set('page', 'b2bsk-custom-fields');
            targetUrl.searchParams.set('tab', tab);
            targetUrl.searchParams.set('context', currentContext);
            
            // Preserve other relevant search parameters
            const currentSearch = urlParams.get('s');
            if (currentSearch && tab === 'all') {
                targetUrl.searchParams.set('s', currentSearch);
            }
            
            const currentFieldType = urlParams.get('field_type');
            if (currentFieldType && currentFieldType !== 'all' && tab === 'all') {
                targetUrl.searchParams.set('field_type', currentFieldType);
            }
            
            const currentStatus = urlParams.get('status');
            if (currentStatus && currentStatus !== 'all' && tab === 'all') {
                targetUrl.searchParams.set('status', currentStatus);
            }
            
            const currentRequired = urlParams.get('required');
            if (currentRequired && currentRequired !== 'all' && tab === 'all') {
                targetUrl.searchParams.set('required', currentRequired);
            }
            
            const currentGroup = urlParams.get('group');
            if (currentGroup && currentGroup !== 'all' && tab === 'all') {
                targetUrl.searchParams.set('group', currentGroup);
            }

            console.log('Navigating to:', targetUrl.toString());
            
            // Update the visual state of context tabs before navigation
            this.updateContextTabsVisualState(currentContext);
            
            // Navigate to the target URL
            window.location.href = targetUrl.toString();
        }

        /**
         * Update the visual state of context tabs to reflect current context
         * 
         * @param {string} currentContext The current context that should be shown as active
         */
        updateContextTabsVisualState(currentContext) {
            console.log('Updating context tabs visual state to:', currentContext);
            
            // Use the same class system as admin-unified-filtering.js
            $('.b2bsk-context-tab').removeClass('active').attr('aria-selected', 'false');
            
            const $currentContextTab = $(`.b2bsk-context-tab[data-context="${currentContext}"]`);
            if ($currentContextTab.length) {
                $currentContextTab.addClass('active').attr('aria-selected', 'true');
                
                // Also update the hidden input to keep systems in sync
                $('#context-filter').val(currentContext);
                
                console.log('Successfully updated context tab visual state to:', currentContext);
            } else {
                console.warn('Could not find context tab for:', currentContext);
            }
        }
    }

    // Initialize the unified context navigation
    window.B2BSKUnifiedContext = new B2BSKUnifiedContext();
});
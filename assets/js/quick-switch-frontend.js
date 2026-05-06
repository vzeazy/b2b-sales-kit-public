/**
 * Quick Switch Frontend JavaScript
 * 
 * Loads the admin quick switch script on frontend when admin bar is present
 */

(function($) {
    'use strict';

    // Initialize when document is ready
    $(document).ready(function() {
        // Only run if admin bar is present and user has permissions
        if (!$('#wpadminbar').length || typeof b2bsk_quick_switch === 'undefined') {
            return;
        }

        // Load the main admin quick switch script by including its functionality
        // Since the script is already enqueued, we just need to ensure it initializes
        if (typeof window.B2BSKQuickSwitch === 'undefined') {
            console.log('B2BSK Quick Switch: Waiting for main script to load...');
        }
    });

})(jQuery);
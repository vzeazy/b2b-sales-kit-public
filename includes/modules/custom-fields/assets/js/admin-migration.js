/**
 * Admin Migration JavaScript
 * 
 * Handles field migration interface and operations
 */

(function($) {
    'use strict';

    const Migration = {
        
        /**
         * Initialize the migration interface
         */
        init: function() {
            this.bindEvents();
        },

        /**
         * Bind event handlers
         */
        bindEvents: function() {
            // Migration actions
            $(document).on('click', '.b2bsk-dry-run', this.runDryRun);
            $(document).on('click', '.b2bsk-run-migration', this.runMigration);
            $(document).on('click', '.b2bsk-reset-migration', this.resetMigration);

            // Status refresh
            $(document).on('click', '.b2bsk-refresh-status', this.refreshStatus);
        },

        /**
         * Run dry run migration
         */
        runDryRun: function(e) {
            e.preventDefault();
            
            const button = $(this);
            const originalText = button.html();
            
            if (!confirm(b2bskMigration.strings.confirmMigration)) {
                return;
            }

            // Show loading state
            button.prop('disabled', true).html(
                '<span class="dashicons dashicons-update spin"></span> ' + 
                b2bskMigration.strings.loading
            );

            // Run dry run
            Migration.executeMigration(true, function(success, data) {
                button.prop('disabled', false).html(originalText);
                
                if (success) {
                    Migration.displayResults(data.results, true);
                    Migration.showNotice('success', data.message);
                } else {
                    Migration.showNotice('error', data.message || b2bskMigration.strings.migrationError);
                    if (data.results) {
                        Migration.displayResults(data.results, true);
                    }
                }
            });
        },

        /**
         * Run full migration
         */
        runMigration: function(e) {
            e.preventDefault();
            
            const button = $(this);
            const originalText = button.html();
            
            if (!confirm(b2bskMigration.strings.confirmMigration)) {
                return;
            }

            // Show loading state
            button.prop('disabled', true).html(
                '<span class="dashicons dashicons-update spin"></span> ' + 
                b2bskMigration.strings.migrationRunning
            );

            // Run migration
            Migration.executeMigration(false, function(success, data) {
                if (success) {
                    Migration.displayResults(data.results, false);
                    Migration.showNotice('success', data.message);
                    
                    // Redirect after success
                    if (data.redirect) {
                        setTimeout(() => {
                            window.location.href = data.redirect;
                        }, 2000);
                    } else {
                        // Refresh page
                        setTimeout(() => {
                            window.location.reload();
                        }, 2000);
                    }
                } else {
                    button.prop('disabled', false).html(originalText);
                    Migration.showNotice('error', data.message || b2bskMigration.strings.migrationError);
                    if (data.results) {
                        Migration.displayResults(data.results, false);
                    }
                }
            });
        },

        /**
         * Reset migration
         */
        resetMigration: function(e) {
            e.preventDefault();
            
            const button = $(this);
            const originalText = button.html();
            
            if (!confirm(b2bskMigration.strings.confirmReset)) {
                return;
            }

            // Show loading state
            button.prop('disabled', true).html(
                '<span class="dashicons dashicons-update spin"></span> ' + 
                b2bskMigration.strings.loading
            );

            const data = {
                action: 'b2bsk_reset_migration',
                nonce: b2bskMigration.nonce
            };

            $.post(b2bskMigration.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        Migration.showNotice('success', response.data.message);
                        
                        if (response.data.redirect) {
                            setTimeout(() => {
                                window.location.href = response.data.redirect;
                            }, 1000);
                        } else {
                            window.location.reload();
                        }
                    } else {
                        Migration.showNotice('error', response.data.message);
                    }
                })
                .fail(function() {
                    Migration.showNotice('error', 'Failed to reset migration');
                })
                .always(function() {
                    button.prop('disabled', false).html(originalText);
                });
        },

        /**
         * Execute migration
         */
        executeMigration: function(dryRun, callback) {
            const data = {
                action: 'b2bsk_run_field_migration',
                nonce: b2bskMigration.nonce,
                dry_run: dryRun ? 'true' : 'false'
            };

            $.post(b2bskMigration.ajaxUrl, data)
                .done(function(response) {
                    callback(response.success, response.data);
                })
                .fail(function() {
                    callback(false, { message: 'Network error occurred' });
                });
        },

        /**
         * Display migration results
         */
        displayResults: function(results, isDryRun) {
            const resultsContainer = $('#b2bsk-migration-results');
            const contentContainer = $('#b2bsk-results-content');

            // Build results HTML
            let html = '';

            // Header
            html += `<div class="b2bsk-results-header">`;
            html += `<h3>`;
            html += isDryRun ? 
                '<span class="dashicons dashicons-visibility"></span> Preview Results' : 
                '<span class="dashicons dashicons-yes-alt"></span> Migration Results';
            html += `</h3>`;
            if (isDryRun) {
                html += `<p class="description">These changes would be made if you run the full migration:</p>`;
            }
            html += `</div>`;

            // Summary stats
            html += `<div class="b2bsk-results-summary">`;
            html += `<div class="b2bsk-summary-stats">`;
            html += `<div class="b2bsk-summary-stat">`;
            html += `<span class="number">${results.groups_created}</span>`;
            html += `<span class="label">Groups ${isDryRun ? 'to create' : 'created'}</span>`;
            html += `</div>`;
            html += `<div class="b2bsk-summary-stat">`;
            html += `<span class="number">${results.fields_assigned}</span>`;
            html += `<span class="label">Fields ${isDryRun ? 'to organize' : 'organized'}</span>`;
            html += `</div>`;
            if (results.errors && results.errors.length > 0) {
                html += `<div class="b2bsk-summary-stat error">`;
                html += `<span class="number">${results.errors.length}</span>`;
                html += `<span class="label">Errors</span>`;
                html += `</div>`;
            }
            html += `</div>`;
            html += `</div>`;

            // Context breakdown
            if (results.contexts) {
                html += `<div class="b2bsk-results-contexts">`;
                html += `<h4>By Context</h4>`;
                html += `<div class="b2bsk-context-results">`;

                Object.keys(results.contexts).forEach(context => {
                    const contextData = results.contexts[context];
                    html += `<div class="b2bsk-context-result">`;
                    html += `<h5>${context.charAt(0).toUpperCase() + context.slice(1)}</h5>`;
                    html += `<div class="b2bsk-context-result-stats">`;
                    html += `<span><strong>${contextData.groups_created}</strong> groups ${isDryRun ? 'to create' : 'created'}</span>`;
                    html += `<span><strong>${contextData.fields_assigned}</strong> fields ${isDryRun ? 'to organize' : 'organized'}</span>`;
                    html += `<span><strong>${contextData.fields_processed}</strong> fields processed</span>`;
                    html += `</div>`;
                    html += `</div>`;
                });

                html += `</div>`;
                html += `</div>`;
            }

            // Errors
            if (results.errors && results.errors.length > 0) {
                html += `<div class="b2bsk-results-errors">`;
                html += `<h4><span class="dashicons dashicons-warning"></span> Errors</h4>`;
                html += `<ul>`;
                results.errors.forEach(error => {
                    html += `<li>${error}</li>`;
                });
                html += `</ul>`;
                html += `</div>`;
            }

            // Next steps
            if (isDryRun && results.success) {
                html += `<div class="b2bsk-results-next-steps">`;
                html += `<h4>Next Steps</h4>`;
                html += `<p>If these results look good, run the full migration to apply these changes:</p>`;
                html += `<button type="button" class="button button-primary b2bsk-run-migration">`;
                html += `<span class="dashicons dashicons-migrate"></span> Run Full Migration`;
                html += `</button>`;
                html += `</div>`;
            }

            // Timing info
            if (results.started_at) {
                html += `<div class="b2bsk-results-meta">`;
                html += `<small>`;
                html += `Started: ${results.started_at}`;
                if (results.completed_at) {
                    html += ` | Completed: ${results.completed_at}`;
                }
                html += `</small>`;
                html += `</div>`;
            }

            contentContainer.html(html);
            resultsContainer.slideDown(400);
        },

        /**
         * Refresh status
         */
        refreshStatus: function(e) {
            e.preventDefault();
            
            const button = $(this);
            const originalText = button.html();
            
            button.prop('disabled', true).html(
                '<span class="dashicons dashicons-update spin"></span> ' + 
                b2bskMigration.strings.loading
            );

            const data = {
                action: 'b2bsk_get_migration_status',
                nonce: b2bskMigration.nonce
            };

            $.post(b2bskMigration.ajaxUrl, data)
                .done(function(response) {
                    if (response.success) {
                        // Reload page to show updated status
                        window.location.reload();
                    }
                })
                .always(function() {
                    button.prop('disabled', false).html(originalText);
                });
        },

        /**
         * Show admin notice
         */
        showNotice: function(type, message, duration = 5000) {
            const notice = $(`
                <div class="notice notice-${type} is-dismissible b2bsk-migration-notice">
                    <p>${message}</p>
                </div>
            `);

            $('.wrap h1').after(notice);

            // Auto dismiss
            if (duration > 0) {
                setTimeout(() => {
                    notice.fadeOut(300, function() {
                        $(this).remove();
                    });
                }, duration);
            }

            // Manual dismiss
            notice.on('click', '.notice-dismiss', function() {
                notice.fadeOut(300, function() {
                    $(this).remove();
                });
            });

            // Scroll to top to show notice
            $('html, body').animate({ scrollTop: 0 }, 300);
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        if ($('.b2bsk-migration-container').length > 0) {
            Migration.init();
        }
    });

    // Add CSS for spinning animation
    if ($('<style>').length) {
        $('<style>').prop('type', 'text/css').html(`
            .dashicons.spin {
                animation: dashicons-spin 1s infinite linear;
            }
            @keyframes dashicons-spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
        `).appendTo('head');
    }

})(jQuery);
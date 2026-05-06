(function($) {
    'use strict';

    $(document).ready(function() {
        var itemIndex = $('.offer-item-row').length;

        // Handle prefill data from Groups Command Center
        if (typeof b2bsk_offer_prefill !== 'undefined' && b2bsk_offer_prefill.type === 'group') {
            console.log('B2B Sales Kit Offers: Applying group prefill', b2bsk_offer_prefill);
            
            // Function to apply prefill once Select2 is ready
            function applyGroupPrefill() {
                console.log('B2B Sales Kit Offers: Attempting to apply group prefill');
                
                // Set visibility type to specific groups
                $('#offer_visibility_type').val(b2bsk_offer_prefill.visibility_type).trigger('change');
                
                // Wait for visibility change to show the groups selection
                setTimeout(function() {
                    if (b2bsk_offer_prefill.visible_groups && b2bsk_offer_prefill.visible_groups.length > 0) {
                        console.log('B2B Sales Kit Offers: Setting group selection to:', b2bsk_offer_prefill.visible_groups);
                        
                        // Groups are displayed as checkboxes, not select dropdown
                        var groupsFound = 0;
                        var groupsChecked = 0;
                        
                        b2bsk_offer_prefill.visible_groups.forEach(function(groupId) {
                            var $checkbox = $('input[name="offer_visible_groups[]"][value="' + groupId + '"]');
                            if ($checkbox.length > 0) {
                                groupsFound++;
                                $checkbox.prop('checked', true);
                                groupsChecked++;
                                console.log('B2B Sales Kit Offers: Checked group checkbox for group ID:', groupId);
                            } else {
                                console.log('B2B Sales Kit Offers: Checkbox not found for group ID:', groupId);
                            }
                        });
                        
                        // Update checkbox styling after prefill
                        updateCheckboxStyling();
                        
                        console.log('B2B Sales Kit Offers: Group prefill applied successfully');
                        console.log('B2B Sales Kit Offers: Found ' + groupsFound + ' group checkboxes, checked ' + groupsChecked);
                        
                        // Verify selection by logging all checked checkboxes
                        var checkedGroups = [];
                        $('input[name="offer_visible_groups[]"]:checked').each(function() {
                            checkedGroups.push($(this).val());
                        });
                        console.log('B2B Sales Kit Offers: Currently checked groups:', checkedGroups);
                    } else {
                        console.log('B2B Sales Kit Offers: No groups to select for prefill');
                    }
                }, 200);
            }
            
            // Apply prefill immediately and also retry after a delay to handle async Select2 initialization
            applyGroupPrefill();
            setTimeout(applyGroupPrefill, 500);
        }

        // Add Product button handler
        $('#add-offer-item').on('click', function() {
            addOfferItem();
        });

        // Remove item handlers
        $(document).on('click', '.remove-offer-item', function() {
            $(this).closest('.offer-item-row').remove();
            
            // Show "no items" message if no items remain
            if ($('.offer-item-row').length === 0) {
                $('.no-items').show();
            }
            
            calculateTotal();
        });

        // Quantity change handler  
        $(document).on('change', '.quantity-input, .price-override-input', function() {
            calculateTotal();
        });

        // Auto-calculate toggle handler
        $('#offer_auto_calculate').on('change', function() {
            if ($(this).is(':checked')) {
                $('#manual-total-row').hide();
                $('#calculated-total').show();
                calculateTotal();
            } else {
                $('#manual-total-row').show(); 
                $('#calculated-total').hide();
            }
        });
        
        // Visibility type change handler
        $('#offer_visibility_type').on('change', function() {
            var visibilityType = $(this).val();
            
            // Hide all selection divs first
            $('#offer-groups-selection, #offer-users-selection').hide();
            
            // Show the appropriate selection div
            if (visibilityType === 'specific_groups') {
                $('#offer-groups-selection').show();
            } else if (visibilityType === 'specific_users') {
                $('#offer-users-selection').show();
            }
        });
        
        // Handle checkbox styling for groups
        function updateCheckboxStyling() {
            $('.offer-groups-checkboxes input[type="checkbox"]').each(function() {
                var $checkbox = $(this);
                var $label = $checkbox.closest('label');
                
                if ($checkbox.is(':checked')) {
                    $label.addClass('checked');
                } else {
                    $label.removeClass('checked');
                }
            });
        }
        
        // Initialize checkbox styling
        updateCheckboxStyling();
        
        // Update styling on checkbox change
        $(document).on('change', '.offer-groups-checkboxes input[type="checkbox"]', function() {
            updateCheckboxStyling();
        });

        // Initialize existing Select2 elements
        initializeExistingSelects();
        
        // Initialize user Select2 for offer visibility
        initializeUserSelect();
        
        // Initial calculation
        calculateTotal();
        
        // Copy offer link handler
        $('#copy-offer-link').on('click', function() {
            var url = $(this).data('offer-url');
            copyToClipboard(url);
        });
        
        // Email offer handler
        $('#email-offer').on('click', function() {
            var offerId = $(this).data('offer-id');
            showEmailModal(offerId);
        });
        
        // Email form submit handler
        $(document).on('submit', '#email-offer-form', function(e) {
            e.preventDefault();
            sendOfferEmail();
        });
        
        // Cancel email handler
        $(document).on('click', '#cancel-email', function() {
            hideEmailModal();
        });

        /**
         * Add a new offer item row
         */
        function addOfferItem() {
            var template = $('#offer-item-template').html();
            if (!template) {
                console.error('Offer item template not found');
                return;
            }

            // Hide the "no items" message
            $('.no-items').hide();

            // Replace placeholders with actual index
            template = template.replace(/\{\{INDEX\}\}/g, itemIndex);

            // Create new row
            var $newRow = $(template);
            
            // Add to container
            $('#offer-items-list').append($newRow);
            
            // Initialize Select2 for the new row
            initializeProductSelect($newRow);
            
            // Increment index
            itemIndex++;
        }

        /**
         * Initialize Select2 for existing product selects
         */
        function initializeExistingSelects() {
            $('.product-select').each(function() {
                initializeProductSelect($(this).closest('.offer-item-row'));
            });
        }

        /**
         * Initialize user Select2 for offer visibility.
         */
        function initializeUserSelect() {
            var $userSelect = $('#offer-user-select');
            
            if (!$userSelect.length) {
                return; // User select not present on this page
            }
            
            // Check if Select2 is available
            if (typeof $.fn.select2 === 'undefined') {
                console.error('Select2 library not loaded for user selection');
                $userSelect.after('<p style="color: red;"><em>Select2 library not loaded. Falling back to textarea input.</em></p>');
                showUserSelectFallback();
                return;
            }
            
            // Check if required variables are available
            if (typeof b2bsk_admin === 'undefined' || !b2bsk_admin.nonces || !b2bsk_admin.nonces.search_offer_users) {
                console.error('Admin script variables not available for user search');
                $userSelect.after('<p style="color: orange;"><em>Script variables not loaded. Falling back to textarea input.</em></p>');
                showUserSelectFallback();
                return;
            }
            
            // Initialize Select2 with AJAX search
            $userSelect.select2({
                placeholder: 'Search for users by name, email, or username...',
                allowClear: true,
                multiple: true,
                minimumInputLength: 2,
                width: '100%',
                ajax: {
                    url: b2bsk_admin.ajax_url,
                    dataType: 'json',
                    delay: 300,
                    data: function(params) {
                        return {
                            action: 'b2bsk_search_offer_users',
                            term: params.term || '',
                            page: params.page || 1,
                            security: b2bsk_admin.nonces.search_offer_users
                        };
                    },
                    processResults: function(data, params) {
                        params.page = params.page || 1;
                        
                        if (data && data.success) {
                            console.log('User search success:', data.data.results.length + ' results');
                            return {
                                results: data.data.results,
                                pagination: {
                                    more: data.data.pagination.more
                                }
                            };
                        } else {
                            console.error('User search failed:', data);
                            return {
                                results: [{
                                    id: '',
                                    text: 'No users found or search failed',
                                    disabled: true
                                }]
                            };
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('User search AJAX error:', status, error);
                    },
                    cache: true
                },
                templateResult: formatUserResult,
                templateSelection: formatUserSelection,
                escapeMarkup: function(markup) {
                    return markup; // Allow HTML in results
                }
            });
            
            // Handle Select2 errors gracefully
            $userSelect.on('select2:select', function(e) {
                console.log('User selected:', e.params.data);
            });
            
            $userSelect.on('select2:error', function(e) {
                console.error('Select2 error occurred:', e);
                showUserSelectFallback();
            });
        }
        
        /**
         * Format user result for Select2 dropdown.
         */
        function formatUserResult(user) {
            if (user.loading) {
                return user.text;
            }
            
            if (!user.name) {
                return user.text;
            }
            
            var html = '<div class="select2-user-result">';
            html += '<div class="user-name">' + user.name + '</div>';
            html += '<div class="user-email">' + user.email + '</div>';
            if (user.meta) {
                html += '<div class="user-meta" style="font-size: 11px; color: #666; margin-top: 2px;">' + user.meta + '</div>';
            }
            html += '</div>';
            
            return html;
        }
        
        /**
         * Format user selection for Select2.
         */
        function formatUserSelection(user) {
            if (user.name && user.email) {
                return user.name + ' (' + user.email + ')';
            }
            return user.text || user.id;
        }
        
        /**
         * Show fallback textarea when Select2 fails.
         */
        function showUserSelectFallback() {
            $('#offer-user-select').hide();
            $('#user-select-fallback').show();
            
            // Copy selected values to fallback textarea if any exist
            var selectedValues = $('#offer-user-select').val();
            if (selectedValues && selectedValues.length > 0) {
                $('#offer_visible_users_fallback').val(selectedValues.join('\n'));
            }
        }

        /**
         * Initialize product select with AJAX search
         */
        function initializeProductSelect($row) {
            var $select = $row.find('.product-select');
            
            // Check if Select2 is available
            if (typeof $.fn.select2 === 'undefined') {
                console.error('Select2 library not loaded');
                $select.after('<p style="color: red;"><em>Select2 library not loaded. Product search disabled.</em></p>');
                return;
            }
            
            // Check if required variables are available
            if (typeof b2bsk_admin === 'undefined' || !b2bsk_admin.nonces || !b2bsk_admin.nonces.search_offer_products) {
                console.error('Admin script variables not available');
                $select.after('<p style="color: red;"><em>Script variables not loaded. Product search disabled.</em></p>');
                return;
            }
            
            $select.select2({
                placeholder: 'Search for products...',
                allowClear: true,
                minimumInputLength: 1,
                width: '100%',
                ajax: {
                    url: b2bsk_admin.ajax_url,
                    dataType: 'json',
                    delay: 250,
                    data: function(params) {
                        var requestData = {
                            action: 'b2b_sales_kit_search_offer_products',
                            term: params.term,
                            security: b2bsk_admin.nonces.search_offer_products
                        };
                        console.log('B2B Sales Kit Offers: Sending AJAX request:', JSON.stringify(requestData, null, 2));
                        console.log('B2B Sales Kit Offers: Available nonces:', JSON.stringify(b2bsk_admin.nonces, null, 2));
                        return requestData;
                    },
                    processResults: function(data) {
                        console.log('B2B Sales Kit Offers: Received AJAX response:', data);
                        if (data && data.success) {
                            console.log('B2B Sales Kit Offers: Success with data:', JSON.stringify(data.data, null, 2));
                            console.log('B2B Sales Kit Offers: Number of results:', (data.data || []).length);
                            console.log('B2B Sales Kit Offers: First result structure:', JSON.stringify(data.data[0], null, 2));
                            
                            // Check if each result has id and text properties
                            var results = data.data || [];
                            results.forEach(function(item, index) {
                                console.log('B2B Sales Kit Offers: Result ' + index + ':', {
                                    id: item.id,
                                    text: item.text,
                                    hasId: typeof item.id !== 'undefined',
                                    hasText: typeof item.text !== 'undefined'
                                });
                            });
                            
                            return {
                                results: results
                            };
                        } else {
                            console.error('Product search failed:', data);
                            return { 
                                results: [{
                                    id: '',
                                    text: 'No products found or search failed',
                                    disabled: true
                                }]
                            };
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('AJAX error:', status, error);
                    },
                    cache: true
                }
            });

            // Update price when product is selected
            $select.on('select2:select', function(e) {
                var data = e.params.data;
                if (data.price && parseFloat(data.price) > 0) {
                    $row.find('.price-override-input').attr('placeholder', '$' + parseFloat(data.price).toFixed(2));
                    calculateTotal();
                }
            });
            
            // Clear price placeholder when selection is cleared
            $select.on('select2:clear', function(e) {
                $row.find('.price-override-input').attr('placeholder', '');
                calculateTotal();
            });
        }

        /**
         * Calculate total offer value
         */
        function calculateTotal() {
            var total = 0;
            
            $('.offer-item-row').each(function() {
                var $row = $(this);
                var $select = $row.find('.product-select');
                var quantity = parseFloat($row.find('.quantity-input').val()) || 0;
                var priceOverride = parseFloat($row.find('.price-override-input').val()) || 0;
                
                // Get original product price from Select2 data or placeholder
                var originalPrice = 0;
                if ($select.length && $select.select2('data').length > 0) {
                    originalPrice = parseFloat($select.select2('data')[0].price) || 0;
                }
                
                // Use override price if set, otherwise use original price
                var price = priceOverride || originalPrice;
                var itemTotal = quantity * price;
                
                // Update the subtotal display
                $row.find('.item-subtotal').text('$' + itemTotal.toFixed(2));
                total += itemTotal;
            });
            
            // Update the total display
            $('#total-display').text('$' + total.toFixed(2));
        }
        
        /**
         * Copy text to clipboard
         */
        function copyToClipboard(text) {
            if (navigator.clipboard && window.isSecureContext) {
                // Modern async clipboard API
                navigator.clipboard.writeText(text).then(function() {
                    $('#copy-success').show().delay(2000).fadeOut();
                }).catch(function(err) {
                    console.error('Failed to copy: ', err);
                    fallbackCopyToClipboard(text);
                });
            } else {
                // Fallback for older browsers
                fallbackCopyToClipboard(text);
            }
        }
        
        /**
         * Fallback copy method for older browsers
         */
        function fallbackCopyToClipboard(text) {
            var textArea = document.createElement('textarea');
            textArea.value = text;
            textArea.style.position = 'fixed';
            textArea.style.left = '-999999px';
            textArea.style.top = '-999999px';
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();
            
            try {
                document.execCommand('copy');
                $('#copy-success').show().delay(2000).fadeOut();
            } catch (err) {
                console.error('Fallback copy failed: ', err);
                alert('Failed to copy link. Please copy manually: ' + text);
            }
            
            document.body.removeChild(textArea);
        }
        
        /**
         * Show email modal
         */
        function showEmailModal(offerId) {
            $('#email-offer-modal').show();
            $('#email-offer-modal').data('offer-id', offerId);
        }
        
        /**
         * Hide email modal
         */
        function hideEmailModal() {
            $('#email-offer-modal').hide();
            $('#email-offer-response').hide();
            $('#email-offer-form')[0].reset();
        }
        
        /**
         * Send offer email
         */
        function sendOfferEmail() {
            var offerId = $('#email-offer-modal').data('offer-id');
            var recipients = $('#email_recipients').val();
            var subject = $('#email_subject').val();
            var message = $('#email_message').val();
            
            if (!recipients || !subject) {
                alert('Please fill in recipients and subject.');
                return;
            }
            
            $.ajax({
                url: b2bsk_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'b2b_sales_kit_email_offer',
                    offer_id: offerId,
                    email_recipients: recipients,
                    email_subject: subject,
                    email_message: message,
                    nonce: b2bsk_admin.nonces.email_offer
                },
                beforeSend: function() {
                    $('#email-offer-form button[type="submit"]').prop('disabled', true).text('Sending...');
                },
                success: function(response) {
                    if (response.success) {
                        $('#email-offer-response').html('<div class="notice notice-success"><p>' + response.data.message + '</p></div>').show();
                        setTimeout(hideEmailModal, 2000);
                    } else {
                        $('#email-offer-response').html('<div class="notice notice-error"><p>' + (response.data.message || 'Failed to send email.') + '</p></div>').show();
                    }
                },
                error: function() {
                    $('#email-offer-response').html('<div class="notice notice-error"><p>Network error. Please try again.</p></div>').show();
                },
                complete: function() {
                    $('#email-offer-form button[type="submit"]').prop('disabled', false).text('Send Email');
                }
            });
        }
    });

})(jQuery);
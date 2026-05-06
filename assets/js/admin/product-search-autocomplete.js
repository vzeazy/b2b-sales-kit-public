/**
 * Product Search Autocomplete
 *
 * Enhances the WooCommerce product list search box with intelligent autocomplete
 * functionality for faster product lookup.
 *
 * @package B2BSalesKit
 * @since 1.0.0
 */

(function($) {
    'use strict';

    if (typeof b2bskProductSearch === 'undefined') {
        console.error('B2B Sales Kit: Product search configuration not loaded');
        return;
    }

    const ProductSearchAutocomplete = {
        initialized: false,
        currentRequest: null,
        searchInput: null,
        lastSearchTerm: '',
        lastSuggestions: [],
        shouldRestoreMenu: false,
        menuOpenOnWindowBlur: false,
        selectedIds: [],
        lastSelectedIndex: null,
        activeIndex: -1,

        init: function() {
            if (this.initialized) {
                return;
            }

            this.bindEvents();
            this.setupAutocomplete();
            this.initialized = true;
        },

        bindEvents: function() {
            $(window).on('blur.b2bsk-product-search', () => {
                this.handleWindowBlur();
            });

            $(window).on('focus.b2bsk-product-search', () => {
                this.handleWindowFocus();
            });

            $(document).on('visibilitychange.b2bsk-product-search', () => {
                if (document.hidden) {
                    this.handleWindowBlur();
                    return;
                }

                this.handleWindowFocus();
            });
        },

        setupAutocomplete: function() {
            let searchInput = $('#post-search-input');

            if (searchInput.length === 0) {
                const fallbackSelectors = [
                    'input[name="s"]',
                    '.search-box input[type="search"]',
                    '#posts-filter input[name="s"]'
                ];

                for (let selector of fallbackSelectors) {
                    const element = $(selector);
                    if (element.length > 0) {
                        searchInput = element;
                        break;
                    }
                }

                if (searchInput.length === 0) {
                    console.warn('B2B Sales Kit: Product search input not found');
                    return;
                }
            }

            this.searchInput = searchInput;

            if (searchInput.hasClass('ui-autocomplete-input')) {
                return;
            }

            searchInput.autocomplete({
                source: this.getAutocompleteSuggestions.bind(this),
                minLength: b2bskProductSearch.settings.minLength,
                delay: b2bskProductSearch.settings.delay,
                select: this.onSuggestionSelect.bind(this),
                focus: this.onSuggestionFocus.bind(this),
                response: this.onAutocompleteResponse.bind(this),
                create: this.onAutocompleteCreate.bind(this),
                open: this.onAutocompleteOpen.bind(this),
                close: this.onAutocompleteClose.bind(this),
                position: {
                    my: 'left top',
                    at: 'left bottom',
                    collision: 'flip'
                }
            });

            const autocompleteInstance = searchInput.autocomplete('instance');

            autocompleteInstance._renderItem = (ul, item) => {
                const selectable = this.isSelectableItem(item);
                const row = $('<li>')
                    .addClass('ui-menu-item b2bsk-product-search-item')
                    .attr('data-index', item.suggestion_index)
                    .attr('data-product-id', item.product_id || '')
                    .attr('data-selectable', selectable ? 'yes' : 'no');

                const wrapper = $('<div>').addClass('ui-menu-item-wrapper b2bsk-search-row-wrapper');

                if (!selectable) {
                    wrapper.addClass('b2bsk-search-row-shortcut');
                }

                const content = $('<div>').addClass('b2bsk-search-row-content');

                if (selectable) {
                    const checkbox = $('<input>')
                        .attr('type', 'checkbox')
                        .attr('tabindex', '-1')
                        .addClass('b2bsk-result-checkbox')
                        .prop('checked', this.selectedIds.indexOf(String(item.product_id)) !== -1);
                    content.append($('<span>').addClass('b2bsk-result-checkbox-wrap').append(checkbox));
                } else {
                    content.append($('<span>').addClass('b2bsk-result-checkbox-wrap b2bsk-result-checkbox-placeholder'));
                }

                const main = $('<div>').addClass('b2bsk-search-main');
                const title = $('<span>').addClass('b2bsk-search-value').text(item.label);
                const metadata = $('<div>').addClass('b2bsk-product-metadata');

                if (selectable) {
                    metadata.append(this.createMetadataChip(this.getI18n('metadata_id', 'ID'), item.product_id || this.getI18n('metadata_not_available', 'N/A')));
                    metadata.append(this.createMetadataChip(this.getI18n('metadata_sku', 'SKU'), item.sku || this.getI18n('metadata_not_available', 'N/A')));
                    metadata.append(this.createMetadataChip(this.getI18n('metadata_status', 'Status'), item.status || this.getI18n('metadata_not_available', 'N/A')));
                    metadata.append(this.createMetadataChip(this.getI18n('metadata_type', 'Type'), item.product_type || this.getI18n('metadata_not_available', 'N/A')));
                }

                main.append(title);
                if (selectable) {
                    main.append(metadata);
                }

                const typeBadge = $('<span>')
                    .addClass('b2bsk-search-type')
                    .attr('data-type', item.type)
                    .text(item.type);

                const right = $('<div>').addClass('b2bsk-search-side').append(typeBadge);

                content.append(main, right);

                if (item.action === 'navigate' && item.product_id) {
                    const link = $('<a>')
                        .addClass('b2bsk-search-link')
                        .attr('href', item.edit_url || this.getProductEditUrl(item.product_id))
                        .attr('data-product-id', item.product_id)
                        .append(content);
                    wrapper.append(link);
                } else {
                    wrapper.append(content);
                }

                return row.append(wrapper).appendTo(ul);
            };

            autocompleteInstance._resizeMenu = function() {
                const menu = this.menu.element;
                const input = this.element;
                const viewportWidth = $(window).width();
                const scrollLeft = $(window).scrollLeft();
                const inputOffset = input.offset();
                const spaceOnRight = viewportWidth - (inputOffset.left - scrollLeft);

                let menuWidth;
                if (spaceOnRight >= 500) {
                    menuWidth = Math.max(input.outerWidth(), Math.min(640, spaceOnRight - 20));
                } else {
                    menuWidth = Math.max(300, spaceOnRight - 20);
                }

                menu.outerWidth(Math.max(
                    input.outerWidth(),
                    Math.min(menuWidth, viewportWidth - 40)
                ));
            };

            searchInput.addClass('b2bsk-product-search-enhanced');

            if (!searchInput.parent().hasClass('b2bsk-product-search-input-wrap')) {
                searchInput.wrap('<span class="b2bsk-product-search-input-wrap"></span>');
            }

            const inputWrap = searchInput.parent('.b2bsk-product-search-input-wrap');
            if (inputWrap.find('.b2bsk-search-loading').length === 0) {
                inputWrap.append('<div class="b2bsk-search-loading" style="display: none;"><span class="spinner is-active"></span></div>');
            }

            searchInput.on('keydown.b2bsk-product-search', (event) => {
                this.handleInputKeydown(event);
            });

            $(window).on('resize.b2bsk-product-search', () => {
                if (searchInput.autocomplete('widget').is(':visible')) {
                    searchInput.autocomplete('instance')._resizeMenu();
                }
            });
        },

        getAutocompleteSuggestions: function(request, response) {
            const searchTerm = request.term;

            if (this.isMaterialSearchTermChange(this.lastSearchTerm, searchTerm)) {
                this.clearSelectionState();
            }

            this.lastSearchTerm = searchTerm;
            this.showLoading(true);

            if (this.currentRequest && this.currentRequest.readyState !== 4) {
                this.currentRequest.abort();
            }

            this.currentRequest = $.ajax({
                url: b2bskProductSearch.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'b2bsk_product_search_autocomplete',
                    search_term: searchTerm,
                    security: b2bskProductSearch.nonce
                },
                success: function(data) {
                    this.showLoading(false);

                    if (data.success && Array.isArray(data.data)) {
                        const suggestions = this.formatSuggestions(data.data);
                        this.lastSuggestions = suggestions;
                        this.restrictSelectionToCurrentSuggestions();
                        response(suggestions);
                    } else {
                        console.error('B2B Sales Kit: Invalid response format', data);
                        this.lastSuggestions = [];
                        this.clearSelectionState();
                        response([]);
                    }
                }.bind(this),
                error: function(xhr, status, error) {
                    this.showLoading(false);

                    if (status !== 'abort') {
                        console.error('B2B Sales Kit: AJAX error', status, error);

                        response([{
                            label: 'Search for "' + searchTerm + '"',
                            value: searchTerm,
                            type: 'Search',
                            action: 'search',
                            product_id: null,
                            edit_url: '',
                            status: '',
                            sku: '',
                            product_type: ''
                        }]);
                    }
                }.bind(this)
            });
        },

        formatSuggestions: function(suggestions) {
            return suggestions.map(function(item, index) {
                return {
                    label: item.label,
                    value: item.value,
                    type: item.type,
                    action: item.action,
                    product_id: item.product_id,
                    edit_url: item.edit_url,
                    status: item.status,
                    sku: item.sku,
                    product_type: item.product_type,
                    suggestion_index: index
                };
            });
        },

        onSuggestionSelect: function(event, ui) {
            const item = ui.item;
            const originalEvent = event.originalEvent || null;
            const interactionTarget = originalEvent
                ? $(originalEvent.target).closest('.b2bsk-result-checkbox, .b2bsk-bulk-action, .b2bsk-search-link')
                : $();

            if (item.action === 'navigate' && item.product_id) {
                // Mouse interactions on links/checkboxes are handled by delegated menu handlers.
                if (interactionTarget.length) {
                    return false;
                }

                const index = this.getSuggestionIndex(item);
                const productId = String(item.product_id);
                const isToggleModifier = originalEvent && (originalEvent.ctrlKey || originalEvent.metaKey);
                const isShiftSelection = originalEvent && originalEvent.shiftKey && this.isMultiSelectModeActive();
                const isMiddleClick = originalEvent && originalEvent.which === 2;

                if (isShiftSelection) {
                    event.preventDefault();
                    this.selectRange(index);
                    return false;
                }

                if (isToggleModifier || isMiddleClick) {
                    event.preventDefault();
                    this.toggleSelection(productId, index);
                    return false;
                }

                this.selectOnly(productId, index);
                event.preventDefault();
                this.openProduct(item, false);
                return false;
            }

            if (item.action === 'search') {
                const searchInput = $(event.target);
                searchInput.val(item.value);
                setTimeout(function() {
                    searchInput.closest('form').submit();
                }, 50);
            }

            return false;
        },

        onSuggestionFocus: function(event, ui) {
            this.activeIndex = this.getSuggestionIndex(ui.item);
            return false;
        },

        onAutocompleteResponse: function(event, ui) {
            this.lastSuggestions = Array.isArray(ui.content) ? ui.content : [];
            this.restrictSelectionToCurrentSuggestions();
        },

        onAutocompleteCreate: function() {},

        onAutocompleteOpen: function() {
            this.shouldRestoreMenu = false;
            const widget = this.searchInput.autocomplete('widget');
            widget.addClass('b2bsk-product-autocomplete-menu');
            this.bindMenuEvents(widget);
            this.renderMenuFooter(widget);
            this.syncMenuSelectionState();
        },

        onAutocompleteClose: function() {
            if (this.menuOpenOnWindowBlur) {
                this.shouldRestoreMenu = true;
            }
        },

        bindMenuEvents: function(widget) {
            widget.off('.b2bsk-product-select');

            widget.on('mousedown.b2bsk-product-select', '.b2bsk-result-checkbox, .b2bsk-bulk-action', (event) => {
                event.preventDefault();
            });

            widget.on('click.b2bsk-product-select', '.b2bsk-result-checkbox', (event) => {
                event.preventDefault();
                event.stopPropagation();

                const row = $(event.currentTarget).closest('.b2bsk-product-search-item');
                const index = parseInt(row.attr('data-index'), 10);
                const productId = row.attr('data-product-id');

                if (!productId || Number.isNaN(index)) {
                    return;
                }

                if (event.shiftKey && this.isMultiSelectModeActive()) {
                    this.selectRange(index);
                    return;
                }

                this.toggleSelection(productId, index);
            });

            widget.on('click.b2bsk-product-select', '.b2bsk-search-link', (event) => {
                const row = $(event.currentTarget).closest('.b2bsk-product-search-item');
                const index = parseInt(row.attr('data-index'), 10);
                const productId = row.attr('data-product-id');

                if (!productId || Number.isNaN(index)) {
                    return;
                }

                if (event.shiftKey && this.isMultiSelectModeActive()) {
                    event.preventDefault();
                    this.selectRange(index);
                    return;
                }

                if (event.ctrlKey || event.metaKey) {
                    this.toggleSelection(productId, index);
                    return;
                }

                this.selectOnly(productId, index);
            });

            widget.on('click.b2bsk-product-select', '.b2bsk-bulk-action', (event) => {
                event.preventDefault();
                event.stopPropagation();

                const action = $(event.currentTarget).data('action');

                if (action === 'open') {
                    this.handleBulkOpen();
                }

                if (action === 'filter') {
                    this.handleFilterToSelected();
                }

                if (action === 'copy') {
                    this.handleCopySelectedIds();
                }
            });
        },

        renderMenuFooter: function(widget) {
            widget.find('.b2bsk-autocomplete-footer').remove();

            const count = this.selectedIds.length;
            const openLabel = this.getI18n('bulk_open_selected', 'Open Selected') + ' (' + count + ')';
            const filterLabel = this.getI18n('bulk_filter_selected', 'Filter Table to Selected');
            const copyLabel = this.getI18n('bulk_copy_selected', 'Copy Selected IDs');

            const footer = $('<li>')
                .addClass('b2bsk-autocomplete-footer')
                .attr('role', 'presentation')
                .append(
                    $('<div>').addClass('b2bsk-shortcuts-row').text(
                        this.getI18n('shortcut_enter', 'Enter opens active result') + ' • ' +
                        this.getI18n('shortcut_cmd_enter', 'Cmd/Ctrl + Enter opens active in new tab') + ' • ' +
                        this.getI18n('shortcut_escape', 'Esc closes results')
                    ),
                    $('<div>').addClass('b2bsk-bulk-actions-row').append(
                        $('<button>')
                            .attr('type', 'button')
                            .addClass('button button-small b2bsk-bulk-action')
                            .attr('data-action', 'open')
                            .prop('disabled', count === 0)
                            .text(openLabel),
                        $('<button>')
                            .attr('type', 'button')
                            .addClass('button button-small b2bsk-bulk-action')
                            .attr('data-action', 'filter')
                            .prop('disabled', count === 0)
                            .text(filterLabel),
                        $('<button>')
                            .attr('type', 'button')
                            .addClass('button button-small b2bsk-bulk-action')
                            .attr('data-action', 'copy')
                            .prop('disabled', count === 0)
                            .text(copyLabel)
                    )
                );

            widget.append(footer);
        },

        handleInputKeydown: function(event) {
            if (!this.searchInput || !this.searchInput.length) {
                return;
            }

            const widget = this.searchInput.autocomplete('widget');
            if (!widget.is(':visible')) {
                return;
            }

            if (event.key === 'Escape') {
                event.preventDefault();
                this.searchInput.autocomplete('close');
                return;
            }

            if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && event.shiftKey) {
                setTimeout(() => {
                    this.syncActiveIndexFromWidget(widget);
                    this.selectRange(this.activeIndex);
                }, 0);
                return;
            }

            if (event.key === ' ' || event.code === 'Space') {
                if (this.activeIndex >= 0) {
                    event.preventDefault();
                    const activeItem = this.lastSuggestions[this.activeIndex];
                    if (activeItem && this.isSelectableItem(activeItem)) {
                        this.toggleSelection(String(activeItem.product_id), this.activeIndex);
                    }
                }
                return;
            }

            if (event.key === 'Enter') {
                const activeItem = this.getActiveSuggestion(widget);
                if (!activeItem) {
                    return;
                }

                event.preventDefault();

                if (!this.isSelectableItem(activeItem)) {
                    if (activeItem.action === 'search') {
                        this.searchInput.val(activeItem.value);
                        this.searchInput.closest('form').submit();
                    }
                    return;
                }

                if (event.metaKey || event.ctrlKey) {
                    this.openProduct(activeItem, true);
                    return;
                }

                if (this.selectedIds.length > 1 && this.selectedIds.indexOf(String(activeItem.product_id)) !== -1) {
                    this.handleBulkOpen();
                    return;
                }

                this.openProduct(activeItem, false);
            }
        },

        handleBulkOpen: function() {
            const selectedItems = this.getSelectedItems();
            if (!selectedItems.length) {
                return;
            }

            const openWithoutConfirmLimit = parseInt(
                (b2bskProductSearch.bulk && b2bskProductSearch.bulk.open_without_confirm_limit) || 10,
                10
            );

            if (selectedItems.length > openWithoutConfirmLimit) {
                const messageTemplate = this.getI18n('bulk_confirm_many_tabs', 'You are about to open %d product tabs. Continue?');
                const message = messageTemplate.replace('%d', selectedItems.length);
                if (!window.confirm(message)) {
                    return;
                }
            }

            selectedItems.forEach((item) => {
                this.openProduct(item, true);
            });
        },

        handleFilterToSelected: function() {
            if (!this.selectedIds.length) {
                return;
            }

            const url = new URL(window.location.href, window.location.origin);
            url.searchParams.set('post_type', 'product');
            url.searchParams.set('post__in', this.selectedIds.join(','));
            url.searchParams.set('orderby', 'post__in');
            window.location.href = url.toString();
        },

        handleCopySelectedIds: function() {
            if (!this.selectedIds.length) {
                return;
            }

            const text = this.selectedIds.join(', ');

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(() => {
                    this.flashBulkMessage(this.getI18n('bulk_copy_success', 'Selected IDs copied.'));
                }).catch(() => {
                    window.prompt(this.getI18n('bulk_copy_failed', 'Could not copy selected IDs automatically. Please copy manually:'), text);
                });
                return;
            }

            window.prompt(this.getI18n('bulk_copy_failed', 'Could not copy selected IDs automatically. Please copy manually:'), text);
        },

        flashBulkMessage: function(message) {
            const widget = this.searchInput ? this.searchInput.autocomplete('widget') : $();
            const footer = widget.find('.b2bsk-autocomplete-footer');
            if (!footer.length) {
                return;
            }

            let flash = footer.find('.b2bsk-bulk-flash');
            if (!flash.length) {
                flash = $('<div>').addClass('b2bsk-bulk-flash');
                footer.find('.b2bsk-bulk-actions-row').after(flash);
            }

            flash.text(message).stop(true, true).fadeIn(100);
            setTimeout(() => flash.fadeOut(250), 1400);
        },

        isSelectableItem: function(item) {
            return !!(item && item.action === 'navigate' && item.product_id);
        },

        selectOnly: function(productId, index) {
            this.selectedIds = [String(productId)];
            this.lastSelectedIndex = index;
            this.activeIndex = index;
            this.syncMenuSelectionState();
        },

        toggleSelection: function(productId, index) {
            const normalizedId = String(productId);
            const existingIndex = this.selectedIds.indexOf(normalizedId);

            if (existingIndex === -1) {
                this.selectedIds.push(normalizedId);
            } else {
                this.selectedIds.splice(existingIndex, 1);
            }

            this.lastSelectedIndex = index;
            this.activeIndex = index;
            this.syncMenuSelectionState();
        },

        selectRange: function(index) {
            if (index < 0 || Number.isNaN(index)) {
                return;
            }

            const selectableIndexes = this.getSelectableSuggestionIndexes();
            if (!selectableIndexes.length) {
                return;
            }

            const anchor = this.lastSelectedIndex !== null ? this.lastSelectedIndex : index;
            const startPosition = selectableIndexes.indexOf(anchor);
            const endPosition = selectableIndexes.indexOf(index);

            if (startPosition === -1 || endPosition === -1) {
                return;
            }

            const [from, to] = startPosition <= endPosition
                ? [startPosition, endPosition]
                : [endPosition, startPosition];

            const rangeIndexes = selectableIndexes.slice(from, to + 1);
            const rangeIds = rangeIndexes
                .map((suggestionIndex) => this.lastSuggestions[suggestionIndex])
                .filter((item) => this.isSelectableItem(item))
                .map((item) => String(item.product_id));

            this.selectedIds = Array.from(new Set(this.selectedIds.concat(rangeIds)));
            this.lastSelectedIndex = index;
            this.activeIndex = index;
            this.syncMenuSelectionState();
        },

        getSelectableSuggestionIndexes: function() {
            return this.lastSuggestions
                .map((item, index) => this.isSelectableItem(item) ? index : -1)
                .filter((index) => index !== -1);
        },

        isMultiSelectModeActive: function() {
            return this.selectedIds.length > 0 && this.lastSelectedIndex !== null;
        },

        restrictSelectionToCurrentSuggestions: function() {
            const validIds = this.lastSuggestions
                .filter((item) => this.isSelectableItem(item))
                .map((item) => String(item.product_id));

            this.selectedIds = this.selectedIds.filter((id) => validIds.indexOf(id) !== -1);

            if (this.lastSelectedIndex !== null && !this.lastSuggestions[this.lastSelectedIndex]) {
                this.lastSelectedIndex = null;
            }

            if (this.activeIndex >= this.lastSuggestions.length) {
                this.activeIndex = -1;
            }

            this.syncMenuSelectionState();
        },

        syncMenuSelectionState: function() {
            if (!this.searchInput || !this.searchInput.length) {
                return;
            }

            const widget = this.searchInput.autocomplete('widget');
            if (!widget.length) {
                return;
            }

            widget.find('.b2bsk-product-search-item').each((_, element) => {
                const row = $(element);
                const productId = row.attr('data-product-id');
                const isSelected = productId && this.selectedIds.indexOf(String(productId)) !== -1;

                row.toggleClass('b2bsk-is-selected', !!isSelected);
                row.find('.b2bsk-result-checkbox').prop('checked', !!isSelected);
            });

            this.renderMenuFooter(widget);
        },

        getSuggestionIndex: function(item) {
            if (typeof item.suggestion_index === 'number') {
                return item.suggestion_index;
            }

            if (!item.product_id) {
                return -1;
            }

            return this.lastSuggestions.findIndex((suggestion) => {
                return suggestion.product_id && String(suggestion.product_id) === String(item.product_id);
            });
        },

        getSelectedItems: function() {
            return this.lastSuggestions.filter((item) => {
                return this.isSelectableItem(item) && this.selectedIds.indexOf(String(item.product_id)) !== -1;
            });
        },

        getActiveSuggestion: function(widget) {
            this.syncActiveIndexFromWidget(widget);

            if (this.activeIndex >= 0 && this.lastSuggestions[this.activeIndex]) {
                return this.lastSuggestions[this.activeIndex];
            }

            return this.lastSuggestions.find((item) => this.isSelectableItem(item)) || null;
        },

        syncActiveIndexFromWidget: function(widget) {
            const active = widget.find('.ui-menu-item .ui-state-active').closest('.b2bsk-product-search-item');
            if (!active.length) {
                return;
            }

            const index = parseInt(active.attr('data-index'), 10);
            if (!Number.isNaN(index)) {
                this.activeIndex = index;
            }
        },

        openProduct: function(item, openInNewTab) {
            if (!item || !this.isSelectableItem(item)) {
                return;
            }

            const url = item.edit_url || this.getProductEditUrl(item.product_id);
            if (openInNewTab) {
                window.open(url, '_blank');
                return;
            }

            window.location.href = url;
        },

        clearSelectionState: function() {
            this.selectedIds = [];
            this.lastSelectedIndex = null;
            this.activeIndex = -1;
            this.syncMenuSelectionState();
        },

        isMaterialSearchTermChange: function(previousTerm, nextTerm) {
            const previous = (previousTerm || '').trim().toLowerCase();
            const next = (nextTerm || '').trim().toLowerCase();

            if (!previous || !next || previous === next) {
                return false;
            }

            return !(next.indexOf(previous) === 0 || previous.indexOf(next) === 0);
        },

        createMetadataChip: function(label, value) {
            return $('<span>')
                .addClass('b2bsk-product-meta-chip')
                .append(
                    $('<strong>').text(label + ':'),
                    document.createTextNode(' ' + value)
                );
        },

        showLoading: function(show) {
            const loadingEl = this.searchInput && this.searchInput.length
                ? this.searchInput.parent('.b2bsk-product-search-input-wrap').find('.b2bsk-search-loading')
                : $('.b2bsk-search-loading');
            if (show) {
                loadingEl.show();
            } else {
                loadingEl.hide();
            }
        },

        getProductEditUrl: function(productId) {
            return 'post.php?post=' + encodeURIComponent(productId) + '&action=edit';
        },

        getI18n: function(key, fallback) {
            if (b2bskProductSearch.i18n && b2bskProductSearch.i18n[key]) {
                return b2bskProductSearch.i18n[key];
            }

            return fallback;
        },

        handleWindowBlur: function() {
            if (!this.searchInput || !this.searchInput.length) {
                return;
            }

            const widget = this.searchInput.autocomplete('widget');
            this.menuOpenOnWindowBlur = widget.is(':visible');

            if (this.menuOpenOnWindowBlur) {
                this.shouldRestoreMenu = true;
            }
        },

        handleWindowFocus: function() {
            if (!this.shouldRestoreMenu || !this.searchInput || !this.searchInput.length) {
                this.menuOpenOnWindowBlur = false;
                return;
            }

            const searchTerm = this.searchInput.val();

            if (!searchTerm || searchTerm.length < b2bskProductSearch.settings.minLength) {
                this.shouldRestoreMenu = false;
                this.menuOpenOnWindowBlur = false;
                return;
            }

            this.searchInput.trigger('focus');
            this.searchInput.autocomplete('search', searchTerm);

            this.shouldRestoreMenu = false;
            this.menuOpenOnWindowBlur = false;
        }
    };

    $(document).ready(function() {
        ProductSearchAutocomplete.init();
    });

    $(window).on('load', function() {
        ProductSearchAutocomplete.init();
    });

    window.B2BSK_ProductSearchAutocomplete = ProductSearchAutocomplete;

})(jQuery);

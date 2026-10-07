/**
 * Quick Order shared state.
 *
 * Draft quantities are deliberately separate from the pending order. A blank
 * matrix field therefore remains blank and is never converted into an item or
 * an implicit quantity of one.
 */

import { create } from 'zustand';

function getLiveOrder() {
    if (typeof window !== 'undefined' && window.B2BSK && window.B2BSK.LiveOrder) {
        return window.B2BSK.LiveOrder.getInstance();
    }
    return null;
}

function parsePrice(value) {
    if (value === '' || value === null || typeof value === 'undefined') {
        return 0;
    }
    const parsed = Number.parseFloat(value);
    return Number.isFinite(parsed) ? parsed : 0;
}

export function getLineKey(item) {
    const variationId = Number.parseInt(item?.variation_id, 10) || 0;
    const productId = Number.parseInt(item?.product_id ?? item?.id, 10) || 0;
    if (variationId) return `variation-${variationId}`;
    if (productId) return `product-${productId}`;
    return String(item?.line_key || 'line-0');
}

export function normalizeOrderItem(item = {}, quantityOverride = null) {
    const variationId = Number.parseInt(item.variation_id, 10) || 0;
    const productId = Number.parseInt(item.product_id ?? (variationId ? item.parent_id : item.id), 10) || 0;
    const id = variationId || productId;
    const quantity = quantityOverride === null
        ? Number.parseInt(item.quantity, 10) || 0
        : Number.parseInt(quantityOverride, 10) || 0;

    return {
        ...item,
        id,
        product_id: productId,
        variation_id: variationId,
        variation: item.variation || item.variation_attributes || {},
        line_key: getLineKey({ ...item, product_id: productId, variation_id: variationId }),
        name: item.name || '',
        sku: item.sku || '',
        price: parsePrice(item.price),
        formatted_price: item.formatted_price || item.price_html || '',
        quantity,
    };
}

function mapManagerItems(items) {
    return (Array.isArray(items) ? items : []).map((item) => normalizeOrderItem(item)).filter((item) => item.quantity > 0);
}

function findItemIndex(items, identity) {
    const key = typeof identity === 'object' ? getLineKey(identity) : String(identity);
    const numeric = Number.parseInt(identity, 10) || 0;
    return items.findIndex((item) => getLineKey(item) === key || (numeric > 0 && (item.id === numeric || item.product_id === numeric || item.variation_id === numeric)));
}

const liveOrder = getLiveOrder();
const initialPendingCart = liveOrder ? mapManagerItems(liveOrder.getItems()) : [];

export const useQuickOrderStore = create((set, get) => {
    if (liveOrder && typeof liveOrder.subscribe === 'function') {
        liveOrder.subscribe((orderState) => {
            set({ pendingCart: mapManagerItems(orderState?.items || []) });
        });
    }

    return {
        // Search and filters.
        searchTerm: '',
        category: typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('category') || '') : '',
        customerId: '',
        viewMode: window.b2bsk_quick_order_data?.user_preferences?.view_mode || 'flat',
        hierarchyType: window.b2bsk_quick_order_data?.user_preferences?.hierarchy_type || 'category',
        groupingConfig: {},
        variationDisplayMode: window.b2bsk_quick_order_data?.settings?.variation_display_mode || 'matrix',
        expandAllVariations: typeof localStorage !== 'undefined' ? localStorage.getItem('b2bsk_expand_all_variations') === 'true' : false,

        // Product data and counts.
        products: [],
        groups: [],
        totalProducts: 0,
        totalParentProducts: 0,
        totalVariations: 0,
        totalGroups: 0,
        currentPage: 1,
        totalPages: 1,
        isLoading: false,
        error: null,
        sortConfig: { key: null, direction: null },
        perPage: typeof localStorage !== 'undefined' && Number.parseInt(localStorage.getItem('b2bsk_products_per_page'), 10)
            ? Number.parseInt(localStorage.getItem('b2bsk_products_per_page'), 10)
            : (window.b2bsk_quick_order_data?.settings?.products_per_page || 20),

        // Shared pending order and matrix drafts.
        pendingCart: initialPendingCart,
        draftQuantities: {},
        lastAddedItem: null,

        // Notifications.
        notifications: [],

        // Basic state actions.
        setSearchTerm: (term) => set({ searchTerm: String(term || ''), currentPage: 1 }),
        setCategory: (category) => {
            const nextCat = String(category || '');
            if (typeof document !== 'undefined') {
                document.dispatchEvent(new CustomEvent('b2bsk-category-changed', { detail: nextCat }));
            }
            if (typeof window !== 'undefined' && window.history?.replaceState) {
                const url = new URL(window.location.href);
                if (nextCat) {
                    url.searchParams.set('category', nextCat);
                } else {
                    url.searchParams.delete('category');
                }
                window.history.replaceState({}, '', url.toString());
            }
            set({ category: nextCat, currentPage: 1 });
        },
        setCustomerId: (customerId) => {
            const nextId = customerId || '';
            if (String(get().customerId || '') === String(nextId)) {
                return;
            }
            const manager = getLiveOrder();
            if (manager && typeof manager.clear === 'function') {
                manager.clear();
            }
            set({ customerId: nextId, draftQuantities: {}, pendingCart: [], currentPage: 1 });
        },
        setViewMode: (viewMode) => set({ viewMode: viewMode === 'hierarchical' ? 'hierarchical' : 'flat' }),
        setHierarchyType: (hierarchyType) => set({ hierarchyType: String(hierarchyType || 'category') }),
        setGroupingConfig: (groupingConfig) => set({ groupingConfig: groupingConfig || {} }),
        setVariationDisplayMode: (mode) => set({ variationDisplayMode: mode === 'flat' ? 'flat' : 'matrix' }),
        toggleExpandAllVariations: () => {
            const next = !get().expandAllVariations;
            if (typeof localStorage !== 'undefined') {
                localStorage.setItem('b2bsk_expand_all_variations', String(next));
            }
            set({ expandAllVariations: next });
        },
        setExpandAllVariations: (expanded) => {
            const next = Boolean(expanded);
            if (typeof localStorage !== 'undefined') {
                localStorage.setItem('b2bsk_expand_all_variations', String(next));
            }
            set({ expandAllVariations: next });
        },
        setGroups: (groups) => set({ groups: Array.isArray(groups) ? groups : [] }),
        setLoading: (isLoading) => set({ isLoading: Boolean(isLoading) }),
        setError: (error) => set({ error: error || null }),
        setSortConfig: (sortConfig) => set((state) => ({
            sortConfig: typeof sortConfig === 'function' ? sortConfig(state.sortConfig) : (sortConfig || { key: null, direction: null }),
            currentPage: 1,
        })),
        setPerPage: (perPage) => {
            const count = Math.max(10, Math.min(200, Number.parseInt(perPage, 10) || 20));
            if (typeof localStorage !== 'undefined') {
                localStorage.setItem('b2bsk_products_per_page', String(count));
            }
            set({ perPage: count, currentPage: 1 });
        },
        setPendingCart: (items) => set({ pendingCart: mapManagerItems(items) }),
        setProducts: (products) => set((state) => ({ products: typeof products === 'function' ? products(state.products) : (Array.isArray(products) ? products : []) })),

        // Draft quantity actions.
        setDraftQuantity: (variationId, rawValue) => {
            const id = String(Number.parseInt(variationId, 10) || variationId);
            const raw = rawValue === null || typeof rawValue === 'undefined' ? '' : String(rawValue);
            const parsed = /^\d+$/.test(raw) ? Number.parseInt(raw, 10) : 0;
            set((state) => ({
                draftQuantities: {
                    ...state.draftQuantities,
                    [id]: { rawValue: raw, quantity: parsed > 0 ? parsed : 0, status: 'draft' },
                },
            }));
        },
        clearDraftQuantity: (variationId) => set((state) => {
            const next = { ...state.draftQuantities };
            delete next[String(Number.parseInt(variationId, 10) || variationId)];
            return { draftQuantities: next };
        }),
        clearDraftQuantities: (ids) => set((state) => {
            const next = { ...state.draftQuantities };
            (Array.isArray(ids) ? ids : []).forEach((id) => delete next[String(Number.parseInt(id, 10) || id)]);
            return { draftQuantities: next };
        }),

        // Pending order actions. The shared manager owns the real state when
        // present; the local fallback still performs one Zustand mutation.
        addToCart: (product, quantity, options = {}) => {
            const manager = getLiveOrder();
            const line = normalizeOrderItem({
                ...product,
                product_id: product.product_id || (product.variation_id ? product.parent_id : product.id),
                variation_id: product.variation_id || 0,
                variation: product.variation || product.variation_attributes || {},
                custom_price: options.custom_price ?? product.custom_price,
            }, quantity);
            const lastItem = {
                name: line.name || product.name || 'Item',
                quantity: line.quantity || quantity || 1,
                timestamp: Date.now(),
            };
            if (manager && typeof manager.addItem === 'function') {
                set({ lastAddedItem: lastItem });
                return manager.addItem(line, quantity, options);
            }
            set((state) => {
                const index = findItemIndex(state.pendingCart, line.line_key);
                if (index < 0) {
                    return { pendingCart: [...state.pendingCart, line], lastAddedItem: lastItem };
                }
                const next = state.pendingCart.slice();
                next[index] = normalizeOrderItem({ ...next[index], ...line }, next[index].quantity + line.quantity);
                return { pendingCart: next, lastAddedItem: lastItem };
            });
            return true;
        },
        addBatchToCart: async (items, orderManager = null, options = {}) => {
            const lines = (Array.isArray(items) ? items : [])
                .map((item) => normalizeOrderItem(item, item.quantity))
                .filter((item) => item.quantity > 0);
            if (!lines.length) {
                return { added: [], failed: [] };
            }

            const totalQty = lines.reduce((t, l) => t + l.quantity, 0);
            const firstName = lines[0]?.name || 'Item';
            const lastItem = {
                name: lines.length === 1 ? firstName : `${lines.length} lines (${firstName}${lines.length > 1 ? ', ...' : ''})`,
                quantity: totalQty,
                timestamp: Date.now(),
            };

            const manager = orderManager || getLiveOrder();
            if (manager && typeof manager.addItems === 'function') {
                set({ lastAddedItem: lastItem });
                return Promise.resolve(manager.addItems(lines, options));
            }
            if (manager && typeof manager.addItem === 'function') {
                const added = [];
                lines.forEach((line) => {
                    manager.addItem(line, line.quantity, { ...options, showFeedback: false });
                    added.push({ client_key: line.client_key, line_key: line.line_key, status: 'added', product_id: line.product_id, variation_id: line.variation_id, quantity: line.quantity });
                });
                set({ lastAddedItem: lastItem });
                return { added, failed: [] };
            }
            set((state) => {
                const next = state.pendingCart.slice();
                lines.forEach((line) => {
                    const index = findItemIndex(next, line.line_key);
                    if (index < 0) {
                        next.push(line);
                    } else {
                        next[index] = normalizeOrderItem({ ...next[index], ...line }, next[index].quantity + line.quantity);
                    }
                });
                return { pendingCart: next, lastAddedItem: lastItem };
            });
            return { added: lines.map((line) => ({ client_key: line.client_key, line_key: line.line_key, status: 'added', product_id: line.product_id, variation_id: line.variation_id, quantity: line.quantity })), failed: [] };
        },
        removeCartItems: (identities) => {
            const values = Array.isArray(identities) ? identities : [];
            const manager = getLiveOrder();
            if (manager && typeof manager.removeItems === 'function') {
                manager.removeItems(values);
                return;
            }
            set((state) => ({ pendingCart: state.pendingCart.filter((item) => !values.some((identity) => findItemIndex([item], identity) === 0)) }));
        },
        updateCartItem: (identity, quantity) => {
            const manager = getLiveOrder();
            if (manager && typeof manager.updateQuantity === 'function') {
                return manager.updateQuantity(identity, quantity);
            }
            set((state) => {
                const index = findItemIndex(state.pendingCart, identity);
                if (index < 0) return state;
                if (Number.parseInt(quantity, 10) <= 0) {
                    return { pendingCart: state.pendingCart.filter((_, itemIndex) => itemIndex !== index) };
                }
                const next = state.pendingCart.slice();
                next[index] = normalizeOrderItem(next[index], quantity);
                return { pendingCart: next };
            });
            return true;
        },
        clearCart: () => {
            const manager = getLiveOrder();
            if (manager && typeof manager.clear === 'function') {
                manager.clear();
            } else {
                set({ pendingCart: [] });
            }
            set({ draftQuantities: {} });
        },
        getCartTotal: () => get().pendingCart.reduce((total, item) => total + (parsePrice(item.price) * item.quantity), 0),
        getItemCount: () => get().pendingCart.reduce((count, item) => count + item.quantity, 0),

        // Notification actions.
        addNotification: (message, type = 'success', duration = 3000) => {
            const id = Date.now() + Math.random();
            set((state) => ({ notifications: [...state.notifications, { id, message, type, duration }] }));
            if (duration > 0) {
                setTimeout(() => set((state) => ({ notifications: state.notifications.filter((notification) => notification.id !== id) })), duration);
            }
        },
        removeNotification: (id) => set((state) => ({ notifications: state.notifications.filter((notification) => notification.id !== id) })),
    };
});

if (typeof window !== 'undefined') {
    window.useQuickOrderStore = useQuickOrderStore;
}

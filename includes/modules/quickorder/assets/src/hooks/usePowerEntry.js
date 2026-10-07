import { useCallback, useEffect, useRef } from '@wordpress/element';

const scopeRegistry = new Map();

function isVisibleEnabled(input, allowInvalid = false) {
    if (!input || input.disabled) return false;
    if (!allowInvalid && input.getAttribute('aria-invalid') === 'true') return false;
    const style = window.getComputedStyle ? window.getComputedStyle(input) : null;
    if (style && (style.display === 'none' || style.visibility === 'hidden')) return false;
    return input.getClientRects ? input.getClientRects().length > 0 : true;
}

function registeredInputs(scope, current) {
    const entries = scopeRegistry.get(scope) || new Set();
    return Array.from(entries).filter((input) => isVisibleEnabled(input) || input === current && isVisibleEnabled(input, true)).sort((left, right) => {
        if (left === right) return 0;
        const position = left.compareDocumentPosition(right);
        if (position & Node.DOCUMENT_POSITION_FOLLOWING) return -1;
        if (position & Node.DOCUMENT_POSITION_PRECEDING) return 1;
        return 0;
    });
}

function register(scope, input) {
    if (!scope || !input) return;
    if (!scopeRegistry.has(scope)) scopeRegistry.set(scope, new Set());
    scopeRegistry.get(scope).add(input);
}

function unregister(scope, input) {
    const entries = scopeRegistry.get(scope);
    if (!entries) return;
    entries.delete(input);
    if (!entries.size) scopeRegistry.delete(scope);
}

/**
 * Scoped keyboard power-entry behavior for a variation matrix.
 *
 * @param {Object} options Hook options.
 * @returns {{inputRef: Function, handleKeyDown: Function}}
 */
export function usePowerEntry({ scopeId, enabled = true, getQuantity, isValid, onEnter, onEscape }) {
    const elementRef = useRef(null);
    const callbacks = useRef({ getQuantity, isValid, onEnter, onEscape });
    callbacks.current = { getQuantity, isValid, onEnter, onEscape };

    const inputRef = useCallback((node) => {
        if (elementRef.current && elementRef.current !== node) unregister(scopeId, elementRef.current);
        elementRef.current = node;
        if (enabled && node) {
            node.setAttribute('data-power-entry-scope', scopeId);
            register(scopeId, node);
        }
    }, [scopeId, enabled]);

    useEffect(() => () => {
        if (elementRef.current) unregister(scopeId, elementRef.current);
    }, [scopeId]);

    const focusRelative = useCallback((direction) => {
        const current = elementRef.current || document.activeElement;
        const inputs = registeredInputs(scopeId, current);
        const index = inputs.indexOf(current);
        if (index < 0) return;
        const next = inputs[index + direction];
        if (next) {
            next.focus();
            next.select?.();
        }
    }, [scopeId]);

    const handleKeyDown = useCallback((event) => {
        if (!enabled) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            focusRelative(event.key === 'ArrowDown' ? 1 : -1);
            return;
        }
        if (event.key === 'Enter') {
            const quantity = callbacks.current.getQuantity ? callbacks.current.getQuantity() : 0;
            const valid = callbacks.current.isValid ? callbacks.current.isValid() : quantity > 0;
            if (!valid || quantity <= 0) return;
            event.preventDefault();
            Promise.resolve(callbacks.current.onEnter ? callbacks.current.onEnter() : null)
                .catch(() => null)
                .finally(() => {
                    window.setTimeout(() => focusRelative(1), 0);
                });
            return;
        }
        if (event.key === 'Escape' && callbacks.current.onEscape) {
            event.preventDefault();
            callbacks.current.onEscape();
        }
    }, [enabled, focusRelative]);

    return { inputRef, handleKeyDown };
}

export function clearPowerEntryRegistry() {
    scopeRegistry.clear();
}

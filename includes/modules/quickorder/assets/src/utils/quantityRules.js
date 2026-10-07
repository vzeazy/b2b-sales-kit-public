import { __ } from '@wordpress/i18n';

/**
 * Validate a draft quantity while preserving blank/zero as not selected.
 *
 * @param {string|number} rawValue Raw input value.
 * @param {{min?: number, max?: number, step?: number}} rules Server rules.
 * @return {{valid: boolean, quantity: number, code: string, message: string}} Result.
 */
export function validateDraftQuantity(rawValue, rules = {}) {
    const raw = rawValue === null || typeof rawValue === 'undefined' ? '' : String(rawValue);
    const min = Number.parseInt(rules.min, 10) || 1;
    const max = Number.parseInt(rules.max, 10) || 0;
    const step = Number.parseInt(rules.step, 10) || 1;

    if (raw === '') return { valid: false, quantity: 0, code: 'empty', message: '' };
    if (!/^\d+$/.test(raw)) return { valid: false, quantity: 0, code: 'invalid', message: __('Enter a whole-number quantity.', 'b2b-sales-kit') };
    const quantity = Number.parseInt(raw, 10);
    if (quantity <= 0) return { valid: false, quantity: 0, code: 'zero', message: '' };
    if (quantity < min) return { valid: false, quantity, code: 'minimum', message: `${__('Minimum quantity is', 'b2b-sales-kit')} ${min}.` };
    if (max > 0 && quantity > max) return { valid: false, quantity, code: 'maximum', message: `${__('Maximum quantity is', 'b2b-sales-kit')} ${max}.` };
    if (step > 1 && quantity % step !== 0) return { valid: false, quantity, code: 'step', message: `${__('Quantity must be in multiples of', 'b2b-sales-kit')} ${step}.` };
    return { valid: true, quantity, code: '', message: '' };
}

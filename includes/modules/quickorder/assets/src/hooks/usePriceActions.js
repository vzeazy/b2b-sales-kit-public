/**
 * Price Actions Hook
 * 
 * Handles inline price editing functionality with real-time feedback,
 * savings calculation, and validation for individual customer pricing.
 */

import { useState, useEffect, useCallback, useRef } from '@wordpress/element';
import { formatPriceString } from '../utils/formatting';

export function usePriceActions(product) {
    // Add null checks for product and price properties
    const productPrice = product?.price || product?.regular_price || '0';
    
    const [customPrice, setCustomPrice] = useState(productPrice);
    const [originalPrice, setOriginalPrice] = useState(productPrice);
    const [isModified, setIsModified] = useState(false);
    const [savings, setSavings] = useState(0);
    const [savingsPercentage, setSavingsPercentage] = useState(0);
    const [pricingInfo, setPricingInfo] = useState(product?.pricing_info || {});
    
    // Track the last product ID to detect when product actually changes
    const lastProductId = useRef(product?.id);

    // Calculate savings when custom price changes
    const calculateSavings = useCallback((newPrice) => {
        const original = parseFloat(originalPrice) || 0;
        const custom = parseFloat(newPrice) || 0;
        
        if (original > 0 && custom > 0 && custom !== original) {
            const savingsAmount = original - custom;
            const savingsPercent = (savingsAmount / original) * 100;
            
            setSavings(savingsAmount);
            setSavingsPercentage(savingsPercent);
            setIsModified(true);
        } else {
            setSavings(0);
            setSavingsPercentage(0);
            setIsModified(custom !== original);
        }
    }, [originalPrice]);

    // Handle price input change
    const handlePriceChange = useCallback((event) => {
        const newPrice = event.target.value;
        setCustomPrice(newPrice);
        calculateSavings(newPrice);
    }, [calculateSavings]);

    // Reset price to original
    const resetPrice = useCallback(() => {
        setCustomPrice(originalPrice);
        setIsModified(false);
        setSavings(0);
        setSavingsPercentage(0);
    }, [originalPrice]);

    // Validate price input
    const validatePrice = useCallback((price) => {
        const numPrice = parseFloat(price);
        return !isNaN(numPrice) && numPrice >= 0;
    }, []);

    // Format price for display
    const formatPrice = useCallback((price) => {
        return formatPriceString(price);
    }, []);

    // Get pricing context classes for styling
    const getPricingClasses = useCallback(() => {
        let classes = '';
        
        if (pricingInfo.has_rule && !isModified) {
            classes += ' has-dynamic-rule';
        }
        
        if (isModified) {
            classes += ' has-manual-override';
        }
        
        return classes;
    }, [pricingInfo, isModified]);

    // Get savings indicator text and class
    const getSavingsIndicator = useCallback(() => {
        if (!isModified || savings === 0) {
            return { text: '', className: '' };
        }

        if (savings > 0) {
            return {
                text: `Save ${formatPrice(savings)} (${Math.abs(savingsPercentage).toFixed(1)}%)`,
                className: 'savings-positive'
            };
        } else {
            return {
                text: `+${formatPrice(Math.abs(savings))} (${Math.abs(savingsPercentage).toFixed(1)}%)`,
                className: 'savings-negative'
            };
        }
    }, [isModified, savings, savingsPercentage, formatPrice]);

    // Update prices when product ID changes OR when price changes (for customer context switching)
    useEffect(() => {
        const currentProductId = product?.id;
        const currentPrice = product?.price || product?.regular_price || '0';
        const currentPricingInfo = product?.pricing_info || {};
        
        // Update if product ID changed (new product) OR if price changed (customer context switch)
        if (currentProductId !== lastProductId.current || currentPrice !== originalPrice) {
            const newPrice = currentPrice;
            
            setCustomPrice(newPrice);
            setOriginalPrice(newPrice);
            setIsModified(false);
            setSavings(0);
            setSavingsPercentage(0);
            setPricingInfo(currentPricingInfo);
            lastProductId.current = currentProductId;
        }
    }, [product?.id, product?.price, product?.regular_price, product?.pricing_info]);

    return {
        customPrice,
        originalPrice,
        isModified,
        savings,
        savingsPercentage,
        pricingInfo,
        handlePriceChange,
        resetPrice,
        validatePrice,
        formatPrice,
        getSavingsIndicator,
        getPricingClasses
    };
}
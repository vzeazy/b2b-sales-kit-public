/**
 * OrderManagerContext - Provides external order manager to React components
 */

import { createContext, useContext } from '@wordpress/element';

const OrderManagerContext = createContext(null);

export function OrderManagerProvider({ children, externalOrderManager }) {
    return (
        <OrderManagerContext.Provider value={externalOrderManager}>
            {children}
        </OrderManagerContext.Provider>
    );
}

export function useOrderManagerContext() {
    return useContext(OrderManagerContext);
}
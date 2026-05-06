/**
 * B2B Sales Kit Quick Order Pad - Main Entry Point
 * 
 * High-performance React application for bulk B2B ordering with:
 * - Virtualized product grid for handling large catalogs
 * - Real-time search and filtering
 * - User-specific pricing and visibility
 * - Responsive three-panel interface
 */

import { render, unmountComponentAtNode } from '@wordpress/element';
import App from './App';
import './index.scss';

// Function to mount the app
function mountQuickOrderApp() {
    const rootElement = document.getElementById('b2bsk-quick-order-root');
    
    if (rootElement && rootElement.getAttribute('data-react-mounted') !== 'true') {
        // Get initial configuration from DOM attributes
        const category = rootElement.getAttribute('data-category') || '';
        const customerId = rootElement.getAttribute('data-customer-id') || '';
        const adminMode = rootElement.getAttribute('data-admin-mode') === 'true';
        const hasExternalOrderManager = rootElement.getAttribute('data-external-order-manager') === 'true';
        
        // Get external order manager if available
        const externalOrderManager = hasExternalOrderManager && window.B2BSK_EXTERNAL_ORDER_MANAGER 
            ? window.B2BSK_EXTERNAL_ORDER_MANAGER 
            : null;
        
        // Render the React application
        render(
            <App 
                initialCategory={category} 
                customerId={customerId} 
                adminMode={adminMode}
                externalOrderManager={externalOrderManager}
            />,
            rootElement
        );

        rootElement.setAttribute('data-react-mounted', 'true');
    }
}

// Function to unmount the app
function unmountQuickOrderApp() {
    const rootElement = document.getElementById('b2bsk-quick-order-root');
    if (rootElement) {
        unmountComponentAtNode(rootElement);
        rootElement.removeAttribute('data-react-mounted');
    }
}

// Wait for DOM to be ready
document.addEventListener('DOMContentLoaded', function() {
    // Check if the root element exists on page load (frontend usage)
    const rootElement = document.getElementById('b2bsk-quick-order-root');
    if (rootElement && !rootElement.hasAttribute('data-customer-id')) {
        // Frontend usage - mount immediately
        mountQuickOrderApp();
    }
});

// Listen for custom events to mount/unmount the app (admin usage)
document.addEventListener('b2bsk-mount-quick-order-app', mountQuickOrderApp);
document.addEventListener('b2bsk-unmount-quick-order-app', unmountQuickOrderApp);

// Also expose mount function globally for debugging
window.mountQuickOrderApp = mountQuickOrderApp;
window.unmountQuickOrderApp = unmountQuickOrderApp;

// Listen for clear event (used after successful order creation in admin)
document.addEventListener('b2bsk-clear-quick-order-app', function() {
    // Clear the store state
    if (window.useQuickOrderStore) {
        window.useQuickOrderStore.getState().clearCart();
    }
    
    // Hide the order area and reset customer selection
    const orderArea = document.getElementById('order-creation-area');
    if (orderArea) {
        orderArea.style.display = 'none';
        orderArea.innerHTML = '';
    }
    
    // Reset customer search if jQuery and Select2 are available
    if (window.jQuery && window.jQuery('#b2bsk-customer-search').length) {
        window.jQuery('#b2bsk-customer-search').val(null).trigger('change');
    }
});
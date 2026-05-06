/**
 * Notification Container Component
 * 
 * Global notification system for showing success/error messages.
 * Positioned at the top of the screen with auto-dismiss functionality.
 */

import { __ } from '@wordpress/i18n';
import { useQuickOrderStore } from '../store/quickOrderStore';

export default function NotificationContainer() {
    const { notifications, removeNotification } = useQuickOrderStore();
    
    if (notifications.length === 0) {
        return null;
    }
    
    return (
        <div className="notification-container">
            {notifications.map((notification) => (
                <div 
                    key={notification.id}
                    className={`notification notification-${notification.type}`}
                    role="alert"
                    aria-live="polite"
                >
                    <div className="notification-content">
                        <div className="notification-icon">
                            {notification.type === 'success' ? (
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                                    <polyline points="20,6 9,17 4,12"></polyline>
                                </svg>
                            ) : (
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                                    <circle cx="12" cy="12" r="10"></circle>
                                    <line x1="15" y1="9" x2="9" y2="15"></line>
                                    <line x1="9" y1="9" x2="15" y2="15"></line>
                                </svg>
                            )}
                        </div>
                        
                        <div className="notification-message">
                            {notification.message}
                        </div>
                        
                        <button
                            type="button"
                            className="notification-close"
                            onClick={() => removeNotification(notification.id)}
                            aria-label={__('Close notification', 'b2b-sales-kit')}
                        >
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                                <line x1="18" y1="6" x2="6" y2="18"></line>
                                <line x1="6" y1="6" x2="18" y2="18"></line>
                            </svg>
                        </button>
                    </div>
                </div>
            ))}
        </div>
    );
}
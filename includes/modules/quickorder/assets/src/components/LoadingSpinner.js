/**
 * Loading Spinner Component
 * 
 * Reusable loading indicator with optional message and size variants.
 */

import { __ } from '@wordpress/i18n';

export default function LoadingSpinner({ 
    message = null, 
    size = 'medium',
    className = ''
}) {
    const sizeClasses = {
        small: 'spinner-small',
        medium: 'spinner-medium',
        large: 'spinner-large'
    };
    
    return (
        <div className={`loading-spinner ${sizeClasses[size]} ${className}`}>
            <div className="spinner-container">
                <div className="spinner" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none">
                        <circle 
                            cx="12" 
                            cy="12" 
                            r="10" 
                            stroke="currentColor" 
                            strokeWidth="2" 
                            strokeLinecap="round"
                            strokeDasharray="60"
                            strokeDashoffset="60"
                        >
                            <animateTransform
                                attributeName="transform"
                                type="rotate"
                                values="0 12 12;360 12 12"
                                dur="1s"
                                repeatCount="indefinite"
                            />
                            <animate
                                attributeName="stroke-dashoffset"
                                values="60;0;60"
                                dur="1.5s"
                                repeatCount="indefinite"
                            />
                        </circle>
                    </svg>
                </div>
                {message && (
                    <div className="spinner-message">
                        {message}
                    </div>
                )}
            </div>
        </div>
    );
}
/**
 * Error Message Component
 * 
 * Displays error messages with optional retry functionality.
 */

import { __ } from '@wordpress/i18n';

export default function ErrorMessage({ 
    message, 
    onRetry = null,
    className = ''
}) {
    return (
        <div className={`error-message ${className}`}>
            <div className="error-content">
                <div className="error-icon" aria-hidden="true">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="15" y1="9" x2="9" y2="15"></line>
                        <line x1="9" y1="9" x2="15" y2="15"></line>
                    </svg>
                </div>
                
                <div className="error-text">
                    <h3 className="error-title">
                        {__('Something went wrong', 'b2b-sales-kit')}
                    </h3>
                    <p className="error-description">
                        {message || __('An unexpected error occurred. Please try again.', 'b2b-sales-kit')}
                    </p>
                </div>
                
                {onRetry && (
                    <div className="error-actions">
                        <button
                            type="button"
                            className="retry-btn"
                            onClick={onRetry}
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                <polyline points="23,4 23,10 17,10"></polyline>
                                <polyline points="1,20 1,14 7,14"></polyline>
                                <path d="M20.49,9A9,9,0,0,0,5.64,5.64L1,10m22,4a9,9,0,0,1-14.85,4.36L23,14"></path>
                            </svg>
                            {__('Try Again', 'b2b-sales-kit')}
                        </button>
                    </div>
                )}
            </div>
        </div>
    );
}
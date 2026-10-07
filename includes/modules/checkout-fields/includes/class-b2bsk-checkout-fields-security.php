<?php
/**
 * Checkout Fields Security System
 *
 * Comprehensive security layer for handling file uploads and protecting
 * against malicious files, ensuring secure storage and controlled access.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/CheckoutFields/Includes
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\CheckoutFields;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Checkout fields security class.
 */
class B2BSK_Checkout_Fields_Security {

    /**
     * Strict whitelist of allowed MIME types.
     *
     * @var array
     */
    private $allowed_mime_types = array(
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv'  => 'text/csv',
        'txt'  => 'text/plain',
        'rtf'  => 'application/rtf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'bmp'  => 'image/bmp',
        'tiff' => 'image/tiff',
        'zip'  => 'application/zip',
    );

    /**
     * Maximum file size in bytes (default 10MB).
     *
     * @var int
     */
    private $max_file_size = 10485760;

    /**
     * Quarantine directory for suspicious files.
     *
     * @var string
     */
    private $quarantine_dir = '';

    /**
     * Constructor.
     */
    public function __construct() {
        $this->init_security_settings();
        $this->register_hooks();
    }

    /**
     * Initialize security settings.
     */
    private function init_security_settings() {
        // Allow filtering of allowed types
        $this->allowed_mime_types = apply_filters( 'b2bsk_checkout_fields_allowed_mime_types', $this->allowed_mime_types );
        
        // Allow filtering of max file size
        $this->max_file_size = apply_filters( 'b2bsk_checkout_fields_max_file_size', $this->max_file_size );
        
        // Set quarantine directory
        $upload_dir = wp_upload_dir();
        $this->quarantine_dir = $upload_dir['basedir'] . '/b2bsk_quarantine';
    }

    /**
     * Register security hooks.
     */
    private function register_hooks() {
        // File download handler
        add_action( 'wp_ajax_b2bsk_download_checkout_file', array( $this, 'handle_file_download_request' ) );
        add_action( 'wp_ajax_nopriv_b2bsk_download_checkout_file', array( $this, 'handle_file_download_request' ) );
        
        // Security scanning on upload
        add_action( 'b2bsk_file_uploaded', array( $this, 'schedule_security_scan' ), 10, 2 );
        
        // Cleanup old files
        add_action( 'b2bsk_daily_maintenance', array( $this, 'cleanup_old_files' ) );
    }

    /**
     * Handle secure file upload with comprehensive validation.
     *
     * @param array $file      File array from $_FILES.
     * @param int   $field_id  Field ID.
     * @param int   $order_id  Order ID (0 if not yet created).
     * @return array|WP_Error Upload result or error.
     */
    public function handle_secure_upload( $file, $field_id, $order_id = 0 ) {
        // Step 1: Basic validation
        $validation_result = $this->validate_upload_basic( $file );
        if ( is_wp_error( $validation_result ) ) {
            return $validation_result;
        }

        // Step 2: Security validation
        $security_result = $this->validate_upload_security( $file, $field_id );
        if ( is_wp_error( $security_result ) ) {
            return $security_result;
        }

        // Step 3: File type validation
        $type_result = $this->validate_file_type( $file, $field_id );
        if ( is_wp_error( $type_result ) ) {
            return $type_result;
        }

        // Step 4: File size validation
        $size_result = $this->validate_file_size( $file, $field_id );
        if ( is_wp_error( $size_result ) ) {
            return $size_result;
        }

        // Step 5: Content scanning
        $scan_result = $this->scan_file_content( $file );
        if ( is_wp_error( $scan_result ) ) {
            return $scan_result;
        }

        // Step 6: Secure storage
        $storage_result = $this->store_file_securely( $file, $field_id, $order_id );
        if ( is_wp_error( $storage_result ) ) {
            return $storage_result;
        }

        // Step 7: Log successful upload
        $this->log_file_upload( $storage_result, $field_id, $order_id );

        return $storage_result;
    }

    /**
     * Validate basic upload parameters.
     *
     * @param array $file File array.
     * @return true|WP_Error True if valid, error otherwise.
     */
    private function validate_upload_basic( $file ) {
        // Check for upload errors
        if ( $file['error'] !== UPLOAD_ERR_OK ) {
            return new \WP_Error( 'upload_error', $this->get_upload_error_message( $file['error'] ) );
        }

        // Check if file exists
        if ( ! file_exists( $file['tmp_name'] ) ) {
            return new \WP_Error( 'file_not_found', __( 'Uploaded file not found.', 'b2b-sales-kit' ) );
        }

        // Check if it's actually an uploaded file
        if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
            return new \WP_Error( 'not_uploaded_file', __( 'Invalid file upload.', 'b2b-sales-kit' ) );
        }

        return true;
    }

    /**
     * Validate security aspects of upload.
     *
     * @param array $file     File array.
     * @param int   $field_id Field ID.
     * @return true|WP_Error True if valid, error otherwise.
     */
    private function validate_upload_security( $file, $field_id ) {
        // Check filename for suspicious patterns
        if ( $this->has_suspicious_filename( $file['name'] ) ) {
            $this->quarantine_file( $file, 'suspicious_filename' );
            return new \WP_Error( 'suspicious_filename', __( 'Filename contains suspicious characters.', 'b2b-sales-kit' ) );
        }

        // Check for double extensions
        if ( $this->has_double_extension( $file['name'] ) ) {
            $this->quarantine_file( $file, 'double_extension' );
            return new \WP_Error( 'double_extension', __( 'Files with multiple extensions are not allowed.', 'b2b-sales-kit' ) );
        }

        // Check for executable file patterns
        if ( $this->is_executable_file( $file['name'], $file['tmp_name'] ) ) {
            $this->quarantine_file( $file, 'executable_file' );
            return new \WP_Error( 'executable_file', __( 'Executable files are not allowed.', 'b2b-sales-kit' ) );
        }

        return true;
    }

    /**
     * Validate file type against whitelist.
     *
     * @param array $file     File array.
     * @param int   $field_id Field ID.
     * @return true|WP_Error True if valid, error otherwise.
     */
    private function validate_file_type( $file, $field_id ) {
        // Get field-specific allowed types
        $field_allowed_types = get_post_meta( $field_id, '_b2bsk_field_allowed_file_types', true );
        
        if ( is_string( $field_allowed_types ) ) {
            $decoded = json_decode( $field_allowed_types, true );
            if ( json_last_error() === JSON_ERROR_NONE ) {
                $field_allowed_types = $decoded;
            }
        }

        $allowed_types = is_array( $field_allowed_types ) ? $field_allowed_types : array_values( $this->allowed_mime_types );

        // Check file type
        $file_type = wp_check_filetype( $file['name'], $this->allowed_mime_types );
        
        if ( ! $file_type['type'] || ! in_array( $file_type['type'], $allowed_types, true ) ) {
            return new \WP_Error( 'invalid_type', sprintf( 
                __( 'File type "%s" is not allowed. Allowed types: %s', 'b2b-sales-kit' ), 
                $file_type['ext'] ?: 'unknown',
                implode( ', ', array_keys( $this->allowed_mime_types ) )
            ) );
        }

        // Verify MIME type matches file content
        if ( function_exists( 'finfo_open' ) ) {
            $finfo = finfo_open( FILEINFO_MIME_TYPE );
            $detected_mime = finfo_file( $finfo, $file['tmp_name'] );
            finfo_close( $finfo );

            if ( $detected_mime !== $file_type['type'] ) {
                $this->quarantine_file( $file, 'mime_mismatch' );
                return new \WP_Error( 'mime_mismatch', __( 'File content does not match file extension.', 'b2b-sales-kit' ) );
            }
        }

        return true;
    }

    /**
     * Validate file size.
     *
     * @param array $file     File array.
     * @param int   $field_id Field ID.
     * @return true|WP_Error True if valid, error otherwise.
     */
    private function validate_file_size( $file, $field_id ) {
        // Get field-specific max size
        $field_max_size = get_post_meta( $field_id, '_b2bsk_field_max_file_size', true );
        $max_size = $field_max_size ? $field_max_size * 1024 * 1024 : $this->max_file_size; // Convert MB to bytes

        if ( $file['size'] > $max_size ) {
            return new \WP_Error( 'file_too_large', sprintf( 
                __( 'File size %s exceeds the maximum allowed size of %s.', 'b2b-sales-kit' ), 
                size_format( $file['size'] ),
                size_format( $max_size )
            ) );
        }

        return true;
    }

    /**
     * Scan file content for malicious patterns.
     *
     * @param array $file File array.
     * @return true|WP_Error True if safe, error otherwise.
     */
    private function scan_file_content( $file ) {
        // Basic content scanning for common attack patterns
        $malicious_patterns = array(
            '/<\?php/',                          // PHP opening tags
            '/<script/',                         // Script tags
            '/eval\s*\(/',                       // Eval functions
            '/base64_decode\s*\(/',             // Base64 decode
            '/system\s*\(/',                     // System calls
            '/exec\s*\(/',                       // Exec functions
            '/shell_exec\s*\(/',                 // Shell exec
            '/passthru\s*\(/',                   // Passthru
            '/file_get_contents\s*\([^)]*http/', // Remote file inclusion
            '/curl_exec\s*\(/',                  // CURL execution
        );

        // Read first 8KB of file for scanning
        $content = file_get_contents( $file['tmp_name'], false, null, 0, 8192 );
        
        if ( $content === false ) {
            return new \WP_Error( 'read_error', __( 'Could not read uploaded file.', 'b2b-sales-kit' ) );
        }

        // Check for malicious patterns
        foreach ( $malicious_patterns as $pattern ) {
            if ( preg_match( $pattern, $content ) ) {
                $this->quarantine_file( $file, 'malicious_content' );
                return new \WP_Error( 'malicious_content', __( 'File contains potentially malicious content.', 'b2b-sales-kit' ) );
            }
        }

        // Additional checks for specific file types
        $file_type = wp_check_filetype( $file['name'] );
        
        switch ( $file_type['type'] ) {
            case 'application/pdf':
                if ( $this->scan_pdf_content( $file['tmp_name'] ) ) {
                    $this->quarantine_file( $file, 'malicious_pdf' );
                    return new \WP_Error( 'malicious_pdf', __( 'PDF file contains suspicious content.', 'b2b-sales-kit' ) );
                }
                break;
                
            case 'application/zip':
                if ( $this->scan_zip_content( $file['tmp_name'] ) ) {
                    $this->quarantine_file( $file, 'malicious_zip' );
                    return new \WP_Error( 'malicious_zip', __( 'ZIP file contains suspicious content.', 'b2b-sales-kit' ) );
                }
                break;
        }

        return true;
    }

    /**
     * Store file in secure location with access control.
     *
     * @param array $file     File array.
     * @param int   $field_id Field ID.
     * @param int   $order_id Order ID.
     * @return array Storage result.
     */
    private function store_file_securely( $file, $field_id, $order_id ) {
        // Generate secure directory structure
        $upload_dir = $this->get_secure_upload_dir();
        
        // Sanitize and rename file
        $original_name = sanitize_file_name( $file['name'] );
        $file_extension = pathinfo( $original_name, PATHINFO_EXTENSION );
        $secure_filename = $this->generate_secure_filename( $original_name, $file_extension );
        
        $file_path = $upload_dir . '/' . $secure_filename;
        
        // Move file to secure location
        if ( ! move_uploaded_file( $file['tmp_name'], $file_path ) ) {
            return new \WP_Error( 'move_failed', __( 'Failed to move uploaded file to secure location.', 'b2b-sales-kit' ) );
        }
        
        // Set restrictive permissions
        chmod( $file_path, 0644 );
        
        // Generate secure access token
        $access_token = $this->generate_access_token( $file_path, $field_id, $order_id );
        
        // Protect upload directory
        $this->protect_upload_directory( $upload_dir );
        
        // Create file record
        $file_record = array(
            'original_name' => $original_name,
            'secure_name'   => $secure_filename,
            'file_path'     => $file_path,
            'access_token'  => $access_token,
            'field_id'      => $field_id,
            'order_id'      => $order_id,
            'file_size'     => filesize( $file_path ),
            'mime_type'     => wp_check_filetype( $original_name )['type'],
            'upload_date'   => current_time( 'mysql' ),
            'upload_user'   => get_current_user_id(),
        );
        
        // Store file metadata
        $this->store_file_metadata( $access_token, $file_record );
        
        return array(
            'token'         => $access_token,
            'filename'      => $original_name,
            'secure_name'   => $secure_filename,
            'path'          => $file_path,
            'size'          => $file_record['file_size'],
            'type'          => $file_record['mime_type'],
        );
    }

    /**
     * Serve secure file with access control.
     *
     * @param string $token    Access token.
     * @param int    $order_id Order ID for permission check.
     */
    public function serve_secure_file( $token, $order_id = 0 ) {
        // Validate token
        $file_record = $this->get_file_record( $token );
        
        if ( ! $file_record ) {
            wp_die( __( 'Invalid file token.', 'b2b-sales-kit' ), 404 );
        }
        
        // Check permissions
        if ( ! $this->can_access_file( $file_record, $order_id ) ) {
            wp_die( __( 'You do not have permission to access this file.', 'b2b-sales-kit' ), 403 );
        }
        
        // Check if file exists
        if ( ! file_exists( $file_record['file_path'] ) ) {
            wp_die( __( 'File not found.', 'b2b-sales-kit' ), 404 );
        }
        
        // Log file access
        $this->log_file_access( $token, get_current_user_id() );
        
        // Serve file with appropriate headers
        $this->stream_file( $file_record );
    }

    /**
     * Get secure upload directory.
     *
     * @return string Secure directory path.
     */
    private function get_secure_upload_dir() {
        $upload_dir = wp_upload_dir();
        $secure_dir = $upload_dir['basedir'] . '/b2bsk_secure/' . date( 'Y/m' );
        
        if ( ! file_exists( $secure_dir ) ) {
            wp_mkdir_p( $secure_dir );
        }
        
        return $secure_dir;
    }

    /**
     * Generate secure filename.
     *
     * @param string $original_name Original filename.
     * @param string $extension     File extension.
     * @return string Secure filename.
     */
    private function generate_secure_filename( $original_name, $extension ) {
        $hash = wp_hash( $original_name . time() . wp_generate_password( 12, false ) );
        return substr( $hash, 0, 32 ) . '.' . $extension;
    }

    /**
     * Generate secure access token.
     *
     * @param string $file_path File path.
     * @param int    $field_id  Field ID.
     * @param int    $order_id  Order ID.
     * @return string Access token.
     */
    private function generate_access_token( $file_path, $field_id, $order_id ) {
        $data = array(
            'file_path' => $file_path,
            'field_id'  => $field_id,
            'order_id'  => $order_id,
            'timestamp' => time(),
            'nonce'     => wp_generate_password( 32, false ),
        );
        
        return wp_hash( serialize( $data ) );
    }

    /**
     * Protect upload directory with .htaccess.
     *
     * @param string $dir Directory to protect.
     */
    private function protect_upload_directory( $dir ) {
        $htaccess_file = $dir . '/.htaccess';
        
        if ( ! file_exists( $htaccess_file ) ) {
            $htaccess_content = "Order Deny,Allow\nDeny from all\n";
            file_put_contents( $htaccess_file, $htaccess_content );
        }
        
        // Also add index.php to prevent directory listing
        $index_file = $dir . '/index.php';
        if ( ! file_exists( $index_file ) ) {
            file_put_contents( $index_file, '<?php // Silence is golden' );
        }
    }

    /**
     * Store file metadata for later retrieval.
     *
     * @param string $token       Access token.
     * @param array  $file_record File record data.
     */
    private function store_file_metadata( $token, $file_record ) {
        set_transient( 'b2bsk_file_' . $token, $file_record, MONTH_IN_SECONDS );
        
        // Also store in database for permanent record
        global $wpdb;
        
        $wpdb->insert(
            $wpdb->prefix . 'b2bsk_uploaded_files',
            array(
                'access_token'  => $token,
                'original_name' => $file_record['original_name'],
                'secure_name'   => $file_record['secure_name'],
                'file_path'     => $file_record['file_path'],
                'field_id'      => $file_record['field_id'],
                'order_id'      => $file_record['order_id'],
                'file_size'     => $file_record['file_size'],
                'mime_type'     => $file_record['mime_type'],
                'upload_date'   => $file_record['upload_date'],
                'upload_user'   => $file_record['upload_user'],
            ),
            array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%d' )
        );
    }

    /**
     * Get file record by token.
     *
     * @param string $token Access token.
     * @return array|false File record or false.
     */
    private function get_file_record( $token ) {
        // Try transient first
        $file_record = get_transient( 'b2bsk_file_' . $token );
        
        if ( $file_record ) {
            if ( ! empty( $file_record['upload_date'] ) ) {
                $created_time = strtotime( $file_record['upload_date'] );
                // Token expires after 30 days, regardless of storage layer.
                if ( $created_time && ( time() - $created_time ) > ( 30 * DAY_IN_SECONDS ) ) {
                    delete_transient( 'b2bsk_file_' . $token );
                    return false;
                }
            }

            return $file_record;
        }
        
        // Try database
        global $wpdb;
        
        $record = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}b2bsk_uploaded_files WHERE access_token = %s",
                $token
            ),
            ARRAY_A
        );
        
        if ( $record && ! empty( $record['upload_date'] ) ) {
            $created_time = strtotime( $record['upload_date'] );
            // Token expires after 30 days
            if ( $created_time && ( time() - $created_time ) > ( 30 * DAY_IN_SECONDS ) ) {
                return false;
            }
        }

        return $record ?: false;
    }

    /**
     * Check if current user can access file.
     *
     * @param array $file_record File record.
     * @param int   $order_id    Order ID for context.
     * @return bool True if allowed.
     */
    private function can_access_file( $file_record, $order_id = 0 ) {
        $current_user_id = get_current_user_id();
        if ( ! $current_user_id ) {
            return false;
        }

        // Admin can access all files
        if ( current_user_can( 'manage_woocommerce' ) ) {
            return true;
        }
        
        // When a caller supplies an order context, bind the token to that order.
        // This prevents a valid token from being replayed against another order.
        if ( $order_id > 0 && (int) ( $file_record['order_id'] ?? 0 ) !== absint( $order_id ) ) {
            return false;
        }

        // Check if user uploaded the file
        if ( ! empty( $file_record['upload_user'] ) && (int) $file_record['upload_user'] === $current_user_id ) {
            return true;
        }
        
        // Check if user owns the order
        if ( ! empty( $file_record['order_id'] ) ) {
            $order = wc_get_order( $file_record['order_id'] );
            if ( $order && (int) $order->get_customer_id() === $current_user_id ) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * Stream file with proper headers.
     *
     * @param array $file_record File record.
     */
    private function stream_file( $file_record ) {
        $file_path = $file_record['file_path'];
        $filename = sanitize_file_name( $file_record['original_name'] ?? '' );
        $filename = preg_replace( '/[^A-Za-z0-9._-]/', '_', $filename );
        $filename = $filename ?: 'download';

        $mime_type = sanitize_mime_type( $file_record['mime_type'] ?? '' );
        if ( ! in_array( $mime_type, array_values( $this->allowed_mime_types ), true ) ) {
            $mime_type = 'application/octet-stream';
        }
        
        // Validate against the stable secure root so files from prior months
        // remain downloadable while sibling-prefix paths stay rejected.
        $upload_base = wp_upload_dir();
        $secure_root = trailingslashit( $upload_base['basedir'] ) . 'b2bsk_secure';
        $real_upload_dir = realpath( $secure_root );
        $real_file_path = realpath( $file_path );
        $real_upload_dir_trailing = $real_upload_dir ? rtrim( $real_upload_dir, '/\\' ) . DIRECTORY_SEPARATOR : '';

        if ( ! $real_file_path || ! $real_upload_dir || ( strpos( $real_file_path, $real_upload_dir_trailing ) !== 0 && $real_file_path !== $real_upload_dir ) || ! file_exists( $real_file_path ) ) {
            wp_die( __( 'Invalid or inaccessible file path.', 'b2b-sales-kit' ) );
        }

        // Set headers from validated, header-safe values. HTML escaping is not a
        // substitute for HTTP header validation.
        header( 'Content-Type: ' . $mime_type );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Content-Length: ' . filesize( $real_file_path ) );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        header( 'Cache-Control: must-revalidate, post-check=0, pre-check=0' );
        
        // Clear any previous output
        if ( ob_get_level() ) {
            ob_clean();
        }
        flush();
        
        // Stream file
        readfile( $real_file_path );
        exit;
    }

    /**
     * Check for suspicious filename patterns.
     *
     * @param string $filename Filename to check.
     * @return bool True if suspicious.
     */
    private function has_suspicious_filename( $filename ) {
        $suspicious_patterns = array(
            '/\.\.//',              // Directory traversal
            '/[<>:"|?*]/',         // Invalid characters
            '/\.php$/i',           // PHP files
            '/\.asp$/i',           // ASP files
            '/\.jsp$/i',           // JSP files
            '/\.exe$/i',           // Executables
            '/\.bat$/i',           // Batch files
            '/\.sh$/i',            // Shell scripts
            '/\.cmd$/i',           // Command files
        );
        
        foreach ( $suspicious_patterns as $pattern ) {
            if ( preg_match( $pattern, $filename ) ) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * Check for double file extensions.
     *
     * @param string $filename Filename to check.
     * @return bool True if has double extension.
     */
    private function has_double_extension( $filename ) {
        $parts = explode( '.', $filename );
        return count( $parts ) > 2;
    }

    /**
     * Check if file is executable.
     *
     * @param string $filename Filename.
     * @param string $filepath File path.
     * @return bool True if executable.
     */
    private function is_executable_file( $filename, $filepath ) {
        $executable_extensions = array( 'exe', 'bat', 'cmd', 'com', 'scr', 'php', 'asp', 'jsp' );
        $extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        
        if ( in_array( $extension, $executable_extensions, true ) ) {
            return true;
        }
        
        // Check file permissions
        if ( is_executable( $filepath ) ) {
            return true;
        }
        
        return false;
    }

    /**
     * Quarantine suspicious file.
     *
     * @param array  $file   File array.
     * @param string $reason Quarantine reason.
     */
    private function quarantine_file( $file, $reason ) {
        if ( ! file_exists( $this->quarantine_dir ) ) {
            wp_mkdir_p( $this->quarantine_dir );
        }
        
        $quarantine_name = time() . '_' . sanitize_key( $reason ) . '_' . sanitize_file_name( $file['name'] );
        $quarantine_path = $this->quarantine_dir . '/' . $quarantine_name;
        
        if ( ! empty( $file['tmp_name'] ) && file_exists( $file['tmp_name'] ) && is_uploaded_file( $file['tmp_name'] ) ) {
            copy( $file['tmp_name'], $quarantine_path );
            
            // Log quarantine
            error_log( sprintf( 
                'B2B Sales Kit: File quarantined. Reason: %s, Original: %s, Quarantined: %s',
                $reason,
                $file['name'],
                $quarantine_name
            ) );
        }
    }

    /**
     * Scan PDF content for malicious patterns.
     *
     * @param string $filepath File path.
     * @return bool True if malicious.
     */
    private function scan_pdf_content( $filepath ) {
        $content = file_get_contents( $filepath, false, null, 0, 4096 );
        
        // Check for PDF header
        if ( strpos( $content, '%PDF' ) !== 0 ) {
            return true; // Not a valid PDF
        }
        
        // Check for suspicious JavaScript
        if ( preg_match( '/(JavaScript|JS|this\.print|app\.alert)/i', $content ) ) {
            return true;
        }
        
        return false;
    }

    /**
     * Scan ZIP content for malicious files.
     *
     * @param string $filepath File path.
     * @return bool True if malicious.
     */
    private function scan_zip_content( $filepath ) {
        if ( ! class_exists( 'ZipArchive' ) ) {
            return false; // Can't scan without ZipArchive
        }
        
        $zip = new \ZipArchive();
        if ( $zip->open( $filepath ) !== true ) {
            return true; // Can't open, consider malicious
        }
        
        for ( $i = 0; $i < $zip->numFiles; $i++ ) {
            $filename = $zip->getNameIndex( $i );
            
            // Check for suspicious files inside ZIP
            if ( $this->has_suspicious_filename( $filename ) ) {
                $zip->close();
                return true;
            }
        }
        
        $zip->close();
        return false;
    }

    /**
     * Get upload error message.
     *
     * @param int $error_code Upload error code.
     * @return string Error message.
     */
    private function get_upload_error_message( $error_code ) {
        switch ( $error_code ) {
            case UPLOAD_ERR_INI_SIZE:
                return __( 'File size exceeds server maximum.', 'b2b-sales-kit' );
            case UPLOAD_ERR_FORM_SIZE:
                return __( 'File size exceeds form maximum.', 'b2b-sales-kit' );
            case UPLOAD_ERR_PARTIAL:
                return __( 'File was only partially uploaded.', 'b2b-sales-kit' );
            case UPLOAD_ERR_NO_FILE:
                return __( 'No file was uploaded.', 'b2b-sales-kit' );
            case UPLOAD_ERR_NO_TMP_DIR:
                return __( 'Missing temporary upload directory.', 'b2b-sales-kit' );
            case UPLOAD_ERR_CANT_WRITE:
                return __( 'Failed to write file to disk.', 'b2b-sales-kit' );
            case UPLOAD_ERR_EXTENSION:
                return __( 'File upload stopped by extension.', 'b2b-sales-kit' );
            default:
                return __( 'Unknown upload error.', 'b2b-sales-kit' );
        }
    }

    /**
     * Log file upload.
     *
     * @param array $upload_result Upload result.
     * @param int   $field_id      Field ID.
     * @param int   $order_id      Order ID.
     */
    private function log_file_upload( $upload_result, $field_id, $order_id ) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( sprintf(
                'B2B Sales Kit: File uploaded. Token: %s, Field: %d, Order: %d, Size: %s',
                substr( $upload_result['token'], 0, 10 ) . '...',
                $field_id,
                $order_id,
                size_format( $upload_result['size'] )
            ) );
        }
        
        do_action( 'b2bsk_file_uploaded', $upload_result, $field_id );
    }

    /**
     * Log file access.
     *
     * @param string $token   Access token.
     * @param int    $user_id User ID.
     */
    private function log_file_access( $token, $user_id ) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( sprintf(
                'B2B Sales Kit: File accessed. Token: %s, User: %d, IP: %s',
                substr( $token, 0, 10 ) . '...',
                $user_id,
                $_SERVER['REMOTE_ADDR'] ?? 'unknown'
            ) );
        }
        
        do_action( 'b2bsk_file_accessed', $token, $user_id );
    }

    /**
     * Handle file download request.
     */
    public function handle_file_download_request() {
        $token = sanitize_text_field( $_GET['token'] ?? '' );
        $order_id = intval( $_GET['order_id'] ?? 0 );
        
        if ( empty( $token ) ) {
            wp_die( __( 'Invalid download request.', 'b2b-sales-kit' ), 400 );
        }
        
        $this->serve_secure_file( $token, $order_id );
    }

    /**
     * Schedule security scan for uploaded file.
     *
     * @param array $upload_result Upload result.
     * @param int   $field_id      Field ID.
     */
    public function schedule_security_scan( $upload_result, $field_id ) {
        // Schedule background security scan
        wp_schedule_single_event( time() + 60, 'b2bsk_security_scan_file', array( $upload_result['token'] ) );
    }

    /**
     * Cleanup old quarantined and uploaded files.
     */
    public function cleanup_old_files() {
        $this->cleanup_quarantine_files();
        $this->cleanup_expired_uploads();
    }

    /**
     * Cleanup old quarantine files.
     */
    private function cleanup_quarantine_files() {
        $real_quarantine = realpath( $this->quarantine_dir );
        if ( ! $real_quarantine || ! file_exists( $real_quarantine ) ) {
            return;
        }
        
        $files = glob( $real_quarantine . '/*' );
        $cutoff_time = time() - ( 30 * DAY_IN_SECONDS ); // 30 days
        
        $real_quarantine_trailing = rtrim( $real_quarantine, '/\\' ) . DIRECTORY_SEPARATOR;

        foreach ( $files as $file ) {
            $real_file = realpath( $file );
            if ( $real_file && strpos( $real_file, $real_quarantine_trailing ) === 0 && is_file( $real_file ) && filemtime( $real_file ) < $cutoff_time ) {
                unlink( $real_file );
            }
        }
    }

    /**
     * Cleanup expired upload records.
     */
    private function cleanup_expired_uploads() {
        global $wpdb;
        
        // Remove database records older than 1 year
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}b2bsk_uploaded_files 
                WHERE upload_date < %s",
                date( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS )
            )
        );
    }

    /**
     * Create database table for uploaded files.
     */
    public static function create_files_table() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'b2bsk_uploaded_files';
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            access_token varchar(255) NOT NULL,
            original_name varchar(255) NOT NULL,
            secure_name varchar(255) NOT NULL,
            file_path text NOT NULL,
            field_id mediumint(9) NOT NULL,
            order_id mediumint(9) DEFAULT 0,
            file_size bigint(20) NOT NULL,
            mime_type varchar(100) NOT NULL,
            upload_date datetime DEFAULT CURRENT_TIMESTAMP,
            upload_user mediumint(9) DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY access_token (access_token),
            KEY field_id (field_id),
            KEY order_id (order_id),
            KEY upload_user (upload_user)
        ) $charset_collate;";
        
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }
}

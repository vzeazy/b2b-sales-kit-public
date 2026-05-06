<?php
/**
 * B2B Sales Kit Extension Updater
 *
 * Handles premium extension downloads, installations, and updates.
 * Integrates with the licensing system to provide secure extension management.
 *
 * @package    B2BSalesKit
 * @subpackage Core
 * @since      1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class B2BSK_Extension_Updater
 *
 * Manages premium extension installation and updates
 *
 * @since 1.0.0
 */
class B2BSK_Extension_Updater {

    /**
     * API URL for extension downloads
     *
     * @since 1.0.0
     * @var string
     */
    private $api_url = 'https://api.b2bsaleskit.com/download';

    /**
     * License validation API URL
     *
     * @since 1.0.0
     * @var string
     */
    private $validate_url = 'https://api.b2bsaleskit.com/validate_license';

    /**
     * Current license key
     *
     * @since 1.0.0
     * @var string
     */
    private $license_key;

    /**
     * Constructor
     *
     * @since 1.0.0
     */
    public function __construct() {
        $license_settings = get_option( 'b2b_sales_kit_license_settings', array() );
        $this->license_key = isset( $license_settings['license_key'] ) ? $license_settings['license_key'] : '';
        
        $this->setup_hooks();
    }

    /**
     * Setup WordPress hooks
     *
     * @since 1.0.0
     */
    private function setup_hooks() {
        // License validation hook
        add_action( 'update_option_b2bsk_license_settings', array( $this, 'validate_license_on_save' ), 10, 2 );
        
        // Extension check hooks
        add_action( 'admin_init', array( $this, 'check_extension_updates' ) );
    }

    /**
     * Validate license when license settings are saved
     *
     * @since 1.0.0
     * @param array $old_value Old license settings
     * @param array $new_value New license settings
     */
    public function validate_license_on_save( $old_value, $new_value ) {
        if ( isset( $new_value['license_key'] ) && ! empty( $new_value['license_key'] ) ) {
            $this->license_key = $new_value['license_key'];
            $this->validate_license();
        }
    }

    /**
     * Validate the current license key
     *
     * @since 1.0.0
     * @return array|WP_Error Validation result or error
     */
    public function validate_license() {
        if ( empty( $this->license_key ) ) {
            return new WP_Error( 'no_license', __( 'No license key provided.', 'b2b-sales-kit' ) );
        }

        $response = wp_remote_post( $this->validate_url, array(
            'timeout' => 30,
            'body' => array(
                'license_key' => $this->license_key,
                'site_url' => home_url(),
                'plugin_version' => B2B_SALES_KIT_VERSION,
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            error_log( 'B2B Sales Kit License Validation Error: ' . $response->get_error_message() );
            return $response;
        }

        $response_code = wp_remote_retrieve_response_code( $response );
        if ( $response_code !== 200 ) {
            return new WP_Error( 'api_error', __( 'License validation server error.', 'b2b-sales-kit' ) );
        }

        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return new WP_Error( 'invalid_response', __( 'Invalid response from license server.', 'b2b-sales-kit' ) );
        }

        // Store validation result in transients
        if ( isset( $data['valid'] ) && $data['valid'] ) {
            set_transient( 'b2b_sales_kit_license_status', 'valid', DAY_IN_SECONDS );
            set_transient( 'b2b_sales_kit_license_expires', $data['expires'], DAY_IN_SECONDS );
            set_transient( 'b2b_sales_kit_available_extensions', $data['extensions'], DAY_IN_SECONDS );
        } else {
            set_transient( 'b2b_sales_kit_license_status', 'invalid', HOUR_IN_SECONDS );
            delete_transient( 'b2b_sales_kit_available_extensions' );
        }

        return $data;
    }

    /**
     * Check if the current license is valid
     *
     * @since 1.0.0
     * @return bool True if valid, false otherwise
     */
    public function is_license_valid() {
        $status = get_transient( 'b2b_sales_kit_license_status' );
        return $status === 'valid';
    }

    /**
     * Get available extensions for the current license
     *
     * @since 1.0.0
     * @return array Available extension slugs
     */
    public function get_available_extensions() {
        if ( ! $this->is_license_valid() ) {
            return array();
        }

        $extensions = get_transient( 'b2b_sales_kit_available_extensions' );
        return is_array( $extensions ) ? $extensions : array();
    }

    /**
     * Install a premium extension
     *
     * @since 1.0.0
     * @param string $extension_slug Extension slug to install
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public function install_extension( $extension_slug ) {
        if ( ! $this->is_license_valid() ) {
            return new WP_Error( 'no_license', __( 'A valid license key is required to install premium extensions.', 'b2b-sales-kit' ) );
        }

        // Check if extension is available for this license
        $available_extensions = $this->get_available_extensions();
        if ( ! in_array( $extension_slug, $available_extensions ) ) {
            return new WP_Error( 'extension_not_available', __( 'This extension is not available for your license.', 'b2b-sales-kit' ) );
        }

        // Get download URL from API
        $download_data = $this->get_download_url( $extension_slug );
        if ( is_wp_error( $download_data ) ) {
            return $download_data;
        }

        // Download and install the extension
        return $this->download_and_install( $extension_slug, $download_data['download_link'] );
    }

    /**
     * Get download URL for an extension
     *
     * @since 1.0.0
     * @param string $extension_slug Extension slug
     * @return array|WP_Error Download data or error
     */
    private function get_download_url( $extension_slug ) {
        $response = wp_remote_post( $this->api_url, array(
            'timeout' => 30,
            'body' => array(
                'license_key' => $this->license_key,
                'extension' => $extension_slug,
                'site_url' => home_url(),
                'plugin_version' => B2B_SALES_KIT_VERSION,
            ),
        ) );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        if ( wp_remote_retrieve_response_code( $response ) !== 200 ) {
            return new WP_Error( 'download_error', __( 'Could not retrieve the extension from the server.', 'b2b-sales-kit' ) );
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( empty( $body['success'] ) || empty( $body['data']['download_link'] ) ) {
            $message = isset( $body['data']['message'] ) ? $body['data']['message'] : __( 'Invalid response from server.', 'b2b-sales-kit' );
            return new WP_Error( 'api_error', $message );
        }

        return $body['data'];
    }

    /**
     * Download and install an extension
     *
     * @since 1.0.0
     * @param string $extension_slug Extension slug
     * @param string $download_url   Download URL
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    private function download_and_install( $extension_slug, $download_url ) {
        // Include required WordPress files for upgrader
        if ( ! class_exists( 'Plugin_Upgrader' ) ) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        }

        // Create upgrader instance
        $upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );

        // Download the package
        $downloaded_package = $upgrader->download_package( $download_url );
        if ( is_wp_error( $downloaded_package ) ) {
            return $downloaded_package;
        }

        // Unpack the package
        $working_dir = $upgrader->unpack_package( $downloaded_package, true );
        if ( is_wp_error( $working_dir ) ) {
            return $working_dir;
        }

        // Create destination directory
        $destination = B2B_SALES_KIT_DIR . 'includes/modules/premium/' . $extension_slug;
        if ( ! wp_mkdir_p( $destination ) ) {
            $upgrader->cleanup_package( $downloaded_package );
            return new WP_Error( 'mkdir_failed', __( 'Could not create extension directory.', 'b2b-sales-kit' ) );
        }

        // Find the plugin directory in the unpacked package
        $plugin_dir = $this->find_plugin_directory( $working_dir );
        if ( ! $plugin_dir ) {
            $upgrader->cleanup_package( $downloaded_package );
            return new WP_Error( 'install_error', __( 'Could not find the plugin directory in the package.', 'b2b-sales-kit' ) );
        }

        // Copy files to destination
        $copy_result = copy_dir( $plugin_dir, $destination );
        if ( is_wp_error( $copy_result ) ) {
            $upgrader->cleanup_package( $downloaded_package );
            return $copy_result;
        }

        // Clean up temporary files
        $upgrader->cleanup_package( $downloaded_package );

        // Register the extension with the module manager
        $this->register_installed_extension( $extension_slug );

        return true;
    }

    /**
     * Find the main plugin directory in an unpacked package
     *
     * @since 1.0.0
     * @param string $path Path to search
     * @return string|false Plugin directory path or false if not found
     */
    private function find_plugin_directory( $path ) {
        if ( ! is_dir( $path ) ) {
            return false;
        }

        $files = scandir( $path );
        foreach ( $files as $file ) {
            if ( $file === '.' || $file === '..' ) {
                continue;
            }

            $file_path = $path . '/' . $file;
            if ( is_dir( $file_path ) ) {
                // Check if this directory contains a main.php file (our extension entry point)
                if ( file_exists( $file_path . '/main.php' ) ) {
                    return $file_path;
                }
            }
        }

        return false;
    }

    /**
     * Register an installed extension with the module manager
     *
     * @since 1.0.0
     * @param string $extension_slug Extension slug
     */
    private function register_installed_extension( $extension_slug ) {
        $main_file = B2B_SALES_KIT_DIR . 'includes/modules/premium/' . $extension_slug . '/main.php';
        if ( file_exists( $main_file ) ) {
            // Include the extension main file to trigger self-registration
            include_once $main_file;
        }
    }

    /**
     * Check for extension updates
     *
     * @since 1.0.0
     */
    public function check_extension_updates() {
        // Only check on admin pages and if license is valid
        if ( ! is_admin() || ! $this->is_license_valid() ) {
            return;
        }

        // Throttle update checks to once per day
        $last_check = get_transient( 'b2b_sales_kit_last_update_check' );
        if ( $last_check ) {
            return;
        }

        set_transient( 'b2b_sales_kit_last_update_check', time(), DAY_IN_SECONDS );

        // Get installed premium extensions
        $installed_extensions = $this->get_installed_extensions();
        if ( empty( $installed_extensions ) ) {
            return;
        }

        // Check for updates (implementation would depend on specific API requirements)
        $this->check_for_updates( $installed_extensions );
    }

    /**
     * Get list of installed premium extensions
     *
     * @since 1.0.0
     * @return array Installed extension slugs
     */
    private function get_installed_extensions() {
        $extensions = array();
        $premium_dir = B2B_SALES_KIT_DIR . 'includes/modules/premium/';

        if ( ! is_dir( $premium_dir ) ) {
            return $extensions;
        }

        $dirs = scandir( $premium_dir );
        foreach ( $dirs as $dir ) {
            if ( $dir === '.' || $dir === '..' ) {
                continue;
            }

            $dir_path = $premium_dir . $dir;
            if ( is_dir( $dir_path ) && file_exists( $dir_path . '/main.php' ) ) {
                $extensions[] = $dir;
            }
        }

        return $extensions;
    }

    /**
     * Check for extension updates
     *
     * @since 1.0.0
     * @param array $installed_extensions List of installed extensions
     */
    private function check_for_updates( $installed_extensions ) {
        // This would implement update checking logic
        // For now, we'll just log that the check was performed
        error_log( 'B2B Sales Kit: Checking for extension updates: ' . implode( ', ', $installed_extensions ) );

        // Future implementation would:
        // 1. Send installed extension versions to API
        // 2. Get available updates
        // 3. Store update information
        // 4. Provide admin notices for available updates
    }

    /**
     * Uninstall an extension
     *
     * @since 1.0.0
     * @param string $extension_slug Extension slug
     * @return bool|WP_Error True on success, WP_Error on failure
     */
    public function uninstall_extension( $extension_slug ) {
        $extension_dir = B2B_SALES_KIT_DIR . 'includes/modules/premium/' . $extension_slug;

        if ( ! is_dir( $extension_dir ) ) {
            return new WP_Error( 'extension_not_found', __( 'Extension not found.', 'b2b-sales-kit' ) );
        }

        // Deactivate the extension module first if it's active
        $module_manager = b2bsk()->get_core()->get_module_manager();
        if ( $module_manager && $module_manager->is_module_active( $extension_slug ) ) {
            $deactivate_result = $module_manager->deactivate_module( $extension_slug );
            if ( is_wp_error( $deactivate_result ) ) {
                return $deactivate_result;
            }
        }

        // Remove the extension directory
        $filesystem = $this->get_filesystem();
        if ( ! $filesystem ) {
            return new WP_Error( 'filesystem_error', __( 'Could not access filesystem.', 'b2b-sales-kit' ) );
        }

        $delete_result = $filesystem->delete( $extension_dir, true );
        if ( ! $delete_result ) {
            return new WP_Error( 'delete_failed', __( 'Could not delete extension files.', 'b2b-sales-kit' ) );
        }

        return true;
    }

    /**
     * Get WordPress filesystem instance
     *
     * @since 1.0.0
     * @return WP_Filesystem_Base|false Filesystem instance or false on failure
     */
    private function get_filesystem() {
        global $wp_filesystem;

        if ( ! $wp_filesystem ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        return $wp_filesystem;
    }
}
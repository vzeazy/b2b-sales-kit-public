<?php
/**
 * B2B Sales Kit
 *
 * @package           B2BSalesKit
 * @author            B2B Sales Kit Team
 * @copyright         2025 B2B Sales Kit
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       B2B Sales Kit
 * Plugin URI:        https://b2bsaleskit.com
 * Description:       Comprehensive B2B & Wholesale plugin for WooCommerce. Transform your store with advanced features for business customers including dynamic pricing, visibility controls, custom registration, and more.
 * Version:           1.15.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            B2B Sales Kit Team
 * Author URI:        https://b2bsaleskit.com
 * Text Domain:       b2b-sales-kit
 * Domain Path:       /languages
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * WC requires at least: 7.0
 * WC tested up to:   8.5
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Define plugin constants.
define( 'B2B_SALES_KIT_VERSION', '1.15.0' );
define( 'B2B_SALES_KIT_PLUGIN_FILE', __FILE__ );
define( 'B2B_SALES_KIT_DIR', plugin_dir_path( __FILE__ ) );
define( 'B2B_SALES_KIT_URL', plugin_dir_url( __FILE__ ) );
define( 'B2B_SALES_KIT_BASENAME', plugin_basename( __FILE__ ) );
define( 'B2B_SALES_KIT_LANG_PATH', dirname( plugin_basename( __FILE__ ) ) . '/languages' );

/**
 * The code that runs during plugin activation.
 * This action is documented in includes/core/class-b2bsk-activator.php
 */
function b2b_sales_kit_activate() {
	require_once B2B_SALES_KIT_DIR . 'includes/core/class-b2bsk-activator.php';
	B2BSalesKit\Core\B2BSK_Activator::activate();
}

/**
 * The code that runs during plugin deactivation.
 * This action is documented in includes/core/class-b2bsk-deactivator.php
 */
function b2b_sales_kit_deactivate() {
	require_once B2B_SALES_KIT_DIR . 'includes/core/class-b2bsk-deactivator.php';
	B2BSalesKit\Core\B2BSK_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'b2b_sales_kit_activate' );
register_deactivation_hook( __FILE__, 'b2b_sales_kit_deactivate' );

/**
 * PSR-4 Autoloader for B2B Sales Kit classes.
 *
 * @param string $class The fully-qualified class name.
 * @return void
 */
spl_autoload_register( function ( $class ) {
	// Project-specific namespace prefix.
	$prefix = 'B2BSalesKit\\';

	// Base directory for the namespace prefix.
	$base_dir = B2B_SALES_KIT_DIR . 'includes/';

	// Does the class use the namespace prefix?
	$len = strlen( $prefix );
	if ( strncmp( $prefix, $class, $len ) !== 0 ) {
		// No, move to the next registered autoloader.
		return;
	}

	// Get the relative class name.
	$relative_class = substr( $class, $len );

	// Convert namespace to directory structure.
	// B2BSalesKit\Core\B2BSK_Core becomes core/class-b2bsk-core.php
	$parts = explode( '\\', $relative_class );
	
	// Extract the class name (last part).
	$class_name = array_pop( $parts );
	
	// Convert class name to filename format.
	$class_file = 'class-' . str_replace( '_', '-', strtolower( $class_name ) ) . '.php';
	
	// Build the path.
	$path = $base_dir;
	if ( ! empty( $parts ) ) {
		$path .= strtolower( implode( '/', $parts ) ) . '/';
	}
	$path .= $class_file;

	// If the file exists, require it.
	if ( file_exists( $path ) ) {
		require $path;
	}
} );

/**
 * Main plugin class.
 */
class B2BSK_Main_Plugin {

	/**
	 * The single instance of the class.
	 *
	 * @var B2BSK_Main_Plugin
	 */
	private static $instance = null;

	/**
	 * Core plugin instance.
	 *
	 * @var B2BSalesKit\Core\B2BSK_Core
	 */
	private $core;

	/**
	 * Main B2B Sales Kit Instance.
	 *
	 * Ensures only one instance of B2B Sales Kit is loaded or can be loaded.
	 *
	 * @static
	 * @return B2BSK_Main_Plugin Main instance.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->load_dependencies();
		$this->init_hooks();
	}

	/**
	 * Load required dependencies.
	 */
	private function load_dependencies() {
		// Core files are autoloaded via PSR-4.
		// Additional non-class files can be included here if needed.
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Load plugin textdomain after WordPress has initialized translations.
		add_action( 'init', array( $this, 'load_textdomain' ) );
		
		// Initialize the plugin.
		add_action( 'plugins_loaded', array( $this, 'init' ), 20 );
		
		// Add plugin action links.
		add_filter( 'plugin_action_links_' . B2B_SALES_KIT_BASENAME, array( $this, 'add_plugin_action_links' ) );
		
		// WooCommerce HPOS compatibility.
		add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compatibility' ) );
	}

	/**
	 * Load plugin textdomain.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'b2b-sales-kit', false, B2B_SALES_KIT_LANG_PATH );
	}

	/**
	 * Initialize the plugin.
	 */
	public function init() {
		
		// Check if WooCommerce is active.
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit Main: WooCommerce not available, stopping initialization' );
			}
			return;
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit Main: WooCommerce found, initializing core' );
		}

		// Load modules before core initialization
		$this->load_modules();

		// Initialize core.
		$this->core = B2BSalesKit\Core\B2BSK_Core::get_instance();
		$this->core->run();
		
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit Main: Core initialization completed' );
		}
	}

	/**
	 * Add plugin action links.
	 *
	 * @param array $links Existing links.
	 * @return array Modified links.
	 */
	public function add_plugin_action_links( $links ) {
		$action_links = array(
			'settings' => '<a href="' . admin_url( 'admin.php?page=b2b-sales-kit-settings' ) . '">' . esc_html__( 'Settings', 'b2b-sales-kit' ) . '</a>',
		);

		return array_merge( $action_links, $links );
	}

	/**
	 * Declare WooCommerce HPOS compatibility.
	 */
	public function declare_hpos_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', B2B_SALES_KIT_PLUGIN_FILE, true );
		}
	}

	/**
	 * WooCommerce missing notice.
	 */
	public function woocommerce_missing_notice() {
		?>
		<div class="notice notice-error">
			<p><?php esc_html_e( 'B2B Sales Kit requires WooCommerce to be installed and active.', 'b2b-sales-kit' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Load plugin modules.
	 *
	 * Loads all plugin modules for registration with the module manager.
	 *
	 * @since 1.0.0
	 */
	private function load_modules() {
		// Load Tweaks Module
		if ( file_exists( B2B_SALES_KIT_DIR . 'includes/modules/tweaks/tweaks-init.php' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/modules/tweaks/tweaks-init.php';
		}
		
		// Load Custom Fields Module
		if ( file_exists( B2B_SALES_KIT_DIR . 'includes/modules/custom-fields/custom-fields-init.php' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/modules/custom-fields/custom-fields-init.php';
		}
		
		// Load Pricing Manager Module
		if ( file_exists( B2B_SALES_KIT_DIR . 'includes/modules/pricing-manager/pricing-manager-init.php' ) ) {
			require_once B2B_SALES_KIT_DIR . 'includes/modules/pricing-manager/pricing-manager-init.php';
		}
		
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit Main: Modules loaded' );
		}
	}

	/**
	 * Get the plugin core instance.
	 *
	 * @return B2BSalesKit\Core\B2BSK_Core
	 */
	public function get_core() {
		return $this->core;
	}
}

/**
 * Returns the main instance of B2B Sales Kit.
 *
 * @return B2BSK_Main_Plugin
 */
function b2bsk() {
	return B2BSK_Main_Plugin::get_instance();
}

// Initialize the plugin.
b2bsk();

// Database migration script is available as a separate file if needed

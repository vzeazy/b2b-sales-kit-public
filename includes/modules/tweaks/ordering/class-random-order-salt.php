<?php
/**
 * Random Order Number Salt Tweak
 *
 * Adds random salt to order numbers to obscure business velocity from competitors.
 * Compatible with Sequential Order Numbers plugins and maintains admin searchability.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks/Ordering
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Ordering;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Random Order Salt Tweak Class
 *
 * Implements random salt addition to order numbers while maintaining:
 * - Compatibility with Sequential Order Numbers plugins
 * - Admin search functionality
 * - Order tracking capabilities
 * - Original number preservation
 *
 * @since 1.0.0
 */
class Random_Order_Salt extends B2BSK_Tweak_Abstract {

	/**
	 * Constructor.
	 *
	 * Sets up the tweak properties.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();

		$this->id          = 'random_order_salt';
		$this->name        = __( 'Random Order Number Salt', 'b2b-sales-kit' );
		$this->description = __( 'Adds random characters to order numbers to obscure business velocity from competitors while maintaining admin searchability.', 'b2b-sales-kit' );
		$this->category    = 'ordering';
	}

	/**
	 * Check if this tweak is available.
	 *
	 * Requires WooCommerce to be active.
	 *
	 * @since 1.0.0
	 * @return bool Whether this tweak is available.
	 */
	public function is_available() {
		return $this->is_woocommerce_available( '3.0.0' );
	}

	/**
	 * Initialize the tweak functionality.
	 *
	 * Sets up hooks for order number modification and admin search integration.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// High priority to run after sequential number plugins
		add_filter( 'woocommerce_order_number', array( $this, 'add_random_salt' ), 99, 2 );

		// Save salt on order creation
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_salt_meta' ) );
		add_action( 'woocommerce_new_order', array( $this, 'save_salt_meta' ) );

		// Add to admin search fields for findability
		add_filter( 'woocommerce_shop_order_search_fields', array( $this, 'add_search_fields' ) );

		// Admin order list customization
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'display_admin_column_content' ), 10, 2 );

		// Legacy post-based orders support
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'display_admin_column_content' ), 10, 2 );

		// Admin scripts for order management
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

		$this->log( 'Random Order Salt tweak initialized' );
	}

	/**
	 * Add random salt to order number.
	 *
	 * Generates and stores random salt for the order number while preserving
	 * the original number for internal use.
	 *
	 * @since 1.0.0
	 * @param string   $order_number The current order number.
	 * @param WC_Order $order        The order object.
	 * @return string The salted order number.
	 */
	public function add_random_salt( $order_number, $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return $order_number;
		}

		// Check if salt already exists to prevent regeneration
		$salted_number = $order->get_meta( '_b2bsk_salted_order_number' );
		if ( $salted_number ) {
			return $salted_number;
		}

		// Get salt configuration
		$salt_length = $this->get_setting( 'salt_length', 4 );
		$salt_chars = $this->get_setting( 'salt_chars', '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ' );
		$salt_format = $this->get_setting( 'salt_format', 'suffix' );
		$salt_separator = $this->get_setting( 'salt_separator', '-' );

		// Generate salt
		$salt = $this->generate_salt( $salt_length, $salt_chars );

		// Store original and generate salted number
		$order->update_meta_data( '_b2bsk_original_order_number', $order_number );
		$order->update_meta_data( '_b2bsk_order_salt', $salt );

		// Apply salt based on format
		switch ( $salt_format ) {
			case 'prefix':
				$salted_number = $salt . $salt_separator . $order_number;
				break;
			case 'suffix':
			default:
				$salted_number = $order_number . $salt_separator . $salt;
				break;
		}

		$order->update_meta_data( '_b2bsk_salted_order_number', $salted_number );
		$order->save_meta_data();

		$this->log( sprintf( 'Salt added to order #%s: %s', $order_number, $salted_number ) );

		return $salted_number;
	}

	/**
	 * Save salt meta on order creation.
	 *
	 * Ensures salt is properly saved when orders are created.
	 *
	 * @since 1.0.0
	 * @param int $order_id The order ID.
	 */
	public function save_salt_meta( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Trigger order number generation if not already done
		$salted_number = $order->get_meta( '_b2bsk_salted_order_number' );
		if ( ! $salted_number ) {
			$order_number = $order->get_order_number();
			$this->add_random_salt( $order_number, $order );
		}
	}

	/**
	 * Add search fields for admin order search.
	 *
	 * Ensures both original and salted order numbers are searchable.
	 *
	 * @since 1.0.0
	 * @param array $search_fields Existing search fields.
	 * @return array Modified search fields.
	 */
	public function add_search_fields( $search_fields ) {
		$search_fields[] = '_b2bsk_salted_order_number';
		$search_fields[] = '_b2bsk_original_order_number';
		$search_fields[] = '_b2bsk_order_salt';

		return $search_fields;
	}

	/**
	 * Add admin columns for order management.
	 *
	 * Adds columns to show original order numbers in admin.
	 *
	 * @since 1.0.0
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_admin_columns( $columns ) {
		// Only add if user can manage orders
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return $columns;
		}

		// Insert after order number column
		$new_columns = array();
		foreach ( $columns as $key => $column ) {
			$new_columns[ $key ] = $column;
			if ( 'order_number' === $key ) {
				$new_columns['b2bsk_original_number'] = __( 'Original #', 'b2b-sales-kit' );
			}
		}

		return $new_columns;
	}

	/**
	 * Display admin column content.
	 *
	 * Shows original order number in admin columns.
	 *
	 * @since 1.0.0
	 * @param string $column  The column being displayed.
	 * @param int    $order_id The order ID.
	 */
	public function display_admin_column_content( $column, $order_id ) {
		if ( 'b2bsk_original_number' !== $column ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$original_number = $order->get_meta( '_b2bsk_original_order_number' );
		$salt = $order->get_meta( '_b2bsk_order_salt' );

		if ( $original_number ) {
			echo '<span class="b2bsk-original-number" title="' . esc_attr__( 'Original order number', 'b2b-sales-kit' ) . '">';
			echo esc_html( $original_number );
			if ( $salt ) {
				echo '<br><small class="b2bsk-salt" title="' . esc_attr__( 'Random salt', 'b2b-sales-kit' ) . '">';
				echo esc_html( sprintf( __( 'Salt: %s', 'b2b-sales-kit' ), $salt ) );
				echo '</small>';
			}
			echo '</span>';
		} else {
			echo '<span class="b2bsk-no-salt" title="' . esc_attr__( 'No salt applied', 'b2b-sales-kit' ) . '">';
			echo '—';
			echo '</span>';
		}
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * Adds styling for admin columns and salt information.
	 *
	 * @since 1.0.0
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_admin_scripts( $hook ) {
		// Only load on order admin pages
		if ( ! in_array( $hook, array( 'edit.php', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}

		// Check if we're on the orders page
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}

		// Inline CSS for admin styling
		wp_add_inline_style( 'woocommerce_admin_styles', $this->get_admin_css() );
	}

	/**
	 * Get admin CSS for styling.
	 *
	 * Returns CSS for styling the admin columns and salt information.
	 *
	 * @since 1.0.0
	 * @return string CSS styles.
	 */
	private function get_admin_css() {
		return '
			.b2bsk-original-number {
				font-family: monospace;
				font-size: 12px;
			}
			.b2bsk-salt {
				color: #666;
				font-style: italic;
			}
			.b2bsk-no-salt {
				color: #999;
			}
			.column-b2bsk_original_number {
				width: 120px;
			}
		';
	}

	/**
	 * Generate random salt.
	 *
	 * Creates a random string using specified characters and length.
	 *
	 * @since 1.0.0
	 * @param int    $length     The length of the salt to generate.
	 * @param string $characters The characters to use for generation.
	 * @return string The generated salt.
	 */
	private function generate_salt( $length, $characters ) {
		$salt = '';
		$max = strlen( $characters ) - 1;

		for ( $i = 0; $i < $length; $i++ ) {
			$salt .= $characters[ wp_rand( 0, $max ) ];
		}

		return $salt;
	}

	/**
	 * Get tweak settings.
	 *
	 * Defines the configuration options for this tweak.
	 *
	 * @since 1.0.0
	 * @return array Array of settings field definitions.
	 */
	public function get_settings() {
		return array(
			'salt_length' => array(
				'type'        => 'number',
				'label'       => __( 'Salt Length', 'b2b-sales-kit' ),
				'description' => __( 'Number of characters to add to order numbers (2-8).', 'b2b-sales-kit' ),
				'default'     => 4,
				'min'         => 2,
				'max'         => 8,
			),
			'salt_chars' => array(
				'type'        => 'text',
				'label'       => __( 'Salt Characters', 'b2b-sales-kit' ),
				'description' => __( 'Characters to use for generating random salt.', 'b2b-sales-kit' ),
				'default'     => '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ',
			),
			'salt_format' => array(
				'type'        => 'select',
				'label'       => __( 'Salt Position', 'b2b-sales-kit' ),
				'description' => __( 'Where to place the salt in relation to the order number.', 'b2b-sales-kit' ),
				'default'     => 'suffix',
				'options'     => array(
					'suffix' => __( 'After order number (123-ABC4)', 'b2b-sales-kit' ),
					'prefix' => __( 'Before order number (ABC4-123)', 'b2b-sales-kit' ),
				),
			),
			'salt_separator' => array(
				'type'        => 'text',
				'label'       => __( 'Separator Character', 'b2b-sales-kit' ),
				'description' => __( 'Character(s) to separate salt from order number.', 'b2b-sales-kit' ),
				'default'     => '-',
			),
			'preserve_search' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable Admin Search', 'b2b-sales-kit' ),
				'description' => __( 'Allow searching by original order numbers and salt in admin.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'show_admin_column' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Show Original Number Column', 'b2b-sales-kit' ),
				'description' => __( 'Display original order numbers in admin order list.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
		);
	}

	/**
	 * Validate setting values.
	 *
	 * Provides custom validation for salt-specific settings.
	 *
	 * @since 1.0.0
	 * @param string $setting_key The setting key being validated.
	 * @param mixed  $value       The value to validate.
	 * @return mixed|WP_Error Sanitized value or WP_Error on failure.
	 */
	public function validate_setting( $setting_key, $value ) {
		switch ( $setting_key ) {
			case 'salt_chars':
				// Ensure we have at least 2 characters for salt generation
				$sanitized = sanitize_text_field( $value );
				if ( strlen( $sanitized ) < 2 ) {
					return new \WP_Error( 'invalid_salt_chars', __( 'Salt characters must contain at least 2 characters.', 'b2b-sales-kit' ) );
				}
				return $sanitized;

			case 'salt_separator':
				// Limit separator to reasonable characters
				$sanitized = sanitize_text_field( $value );
				if ( strlen( $sanitized ) > 3 ) {
					return new \WP_Error( 'invalid_separator', __( 'Separator must be 3 characters or less.', 'b2b-sales-kit' ) );
				}
				return $sanitized;

			default:
				return parent::validate_setting( $setting_key, $value );
		}
	}

	/**
	 * Get order original number by order ID.
	 *
	 * Utility method to retrieve the original order number.
	 *
	 * @since 1.0.0
	 * @param int $order_id The order ID.
	 * @return string|false The original order number or false if not found.
	 */
	public function get_original_order_number( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return false;
		}

		return $order->get_meta( '_b2bsk_original_order_number' );
	}

	/**
	 * Get order salt by order ID.
	 *
	 * Utility method to retrieve the salt for an order.
	 *
	 * @since 1.0.0
	 * @param int $order_id The order ID.
	 * @return string|false The order salt or false if not found.
	 */
	public function get_order_salt( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return false;
		}

		return $order->get_meta( '_b2bsk_order_salt' );
	}
}
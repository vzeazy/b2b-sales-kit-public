<?php
/**
 * Copy/Paste Address Fields Tweak
 *
 * Adds copy/paste functionality to WooCommerce address fields for improved B2B workflow.
 * Provides JSON, formatted text, and CSV export/import capabilities.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks/Utility
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Utility;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Copy/Paste Address Fields Tweak Class
 *
 * Enhances WooCommerce address forms with copy/paste functionality:
 * - Copy addresses in multiple formats (JSON, formatted text, CSV)
 * - Paste addresses with intelligent field mapping
 * - Cross-address copying (billing to shipping, vice versa)
 * - Admin integration for customer management
 *
 * @since 1.0.0
 */
class Copy_Paste_Address extends B2BSK_Tweak_Abstract {

	/**
	 * Constructor.
	 *
	 * Sets up the tweak properties.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();

		$this->id          = 'copy_paste_address';
		$this->name        = __( 'Copy/Paste Address Fields', 'b2b-sales-kit' );
		$this->description = __( 'Adds copy/paste functionality to address forms with support for JSON, formatted text, and CSV formats.', 'b2b-sales-kit' );
		$this->category    = 'utility';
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
	 * Sets up hooks for address form enhancement and admin integration.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// Frontend address form enhancements
		if ( ! is_admin() ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
			add_action( 'woocommerce_after_checkout_billing_form', array( $this, 'add_address_tools' ) );
			add_action( 'woocommerce_after_checkout_shipping_form', array( $this, 'add_address_tools' ) );
			add_action( 'woocommerce_before_edit_account_address_form', array( $this, 'add_account_address_tools' ) );
		}

		// Admin integration
		if ( is_admin() ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
			add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'add_admin_address_tools' ) );
			add_action( 'woocommerce_admin_order_data_after_shipping_address', array( $this, 'add_admin_address_tools' ) );
			
			// Enhanced user profile integration for JSON copy/paste
			if ( $this->get_setting( 'enable_user_profile', 'yes' ) === 'yes' ) {
				add_action( 'show_user_profile', array( $this, 'add_user_profile_address_tools' ) );
				add_action( 'edit_user_profile', array( $this, 'add_user_profile_address_tools' ) );
				add_action( 'wp_ajax_b2bsk_copy_user_address', array( $this, 'ajax_copy_user_address' ) );
				add_action( 'wp_ajax_b2bsk_paste_user_address', array( $this, 'ajax_paste_user_address' ) );
			}
		}

		// AJAX handlers
		add_action( 'wp_ajax_b2bsk_validate_address', array( $this, 'ajax_validate_address' ) );
		add_action( 'wp_ajax_nopriv_b2bsk_validate_address', array( $this, 'ajax_validate_address' ) );

		$this->log( 'Copy/Paste Address tweak initialized' );
	}

	/**
	 * Enqueue frontend scripts and styles.
	 *
	 * Loads the JavaScript and CSS needed for address copy/paste functionality.
	 *
	 * @since 1.0.0
	 */
	public function enqueue_frontend_scripts() {
		// Only load on relevant pages
		if ( ! is_checkout() && ! is_account_page() ) {
			return;
		}

		wp_enqueue_script(
			'b2bsk-address-tools',
			B2B_SALES_KIT_URL . 'assets/js/address-tools.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_enqueue_style(
			'b2bsk-address-tools',
			B2B_SALES_KIT_URL . 'assets/css/address-tools.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		wp_localize_script( 'b2bsk-address-tools', 'b2bsk_address_tools', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => $this->create_nonce( 'b2bsk_address_tools' ),
			'i18n'     => array(
				'copy_success'       => __( 'Address copied to clipboard!', 'b2b-sales-kit' ),
				'paste_success'      => __( 'Address pasted successfully!', 'b2b-sales-kit' ),
				'copy_error'         => __( 'Failed to copy address.', 'b2b-sales-kit' ),
				'paste_error'        => __( 'Failed to paste address. Please check the format.', 'b2b-sales-kit' ),
				'validation_error'   => __( 'Invalid address format.', 'b2b-sales-kit' ),
				'clipboard_prompt'   => __( 'Paste your address data:', 'b2b-sales-kit' ),
				'copy_formatted'     => __( 'Copy as Formatted Text', 'b2b-sales-kit' ),
				'copy_json'          => __( 'Copy as JSON', 'b2b-sales-kit' ),
				'copy_csv'           => __( 'Copy as CSV', 'b2b-sales-kit' ),
				'paste_data'         => __( 'Paste Address Data', 'b2b-sales-kit' ),
				'copy_to_billing'    => __( 'Copy to Billing', 'b2b-sales-kit' ),
				'copy_to_shipping'   => __( 'Copy to Shipping', 'b2b-sales-kit' ),
			),
		) );
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * Loads admin-specific functionality for order management.
	 *
	 * @since 1.0.0
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_admin_scripts( $hook ) {
		// Only load on order edit pages
		if ( ! in_array( $hook, array( 'post.php', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}

		wp_enqueue_script(
			'b2bsk-admin-address-tools',
			B2B_SALES_KIT_URL . 'assets/js/admin-address-tools.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_enqueue_style(
			'b2bsk-admin-address-tools',
			B2B_SALES_KIT_URL . 'assets/css/admin-address-tools.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		wp_localize_script( 'b2bsk-admin-address-tools', 'b2bsk_admin_address_tools', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => $this->create_nonce( 'b2bsk_admin_address_tools' ),
			'i18n'     => array(
				'copy_success' => __( 'Address copied!', 'b2b-sales-kit' ),
				'paste_success' => __( 'Address updated!', 'b2b-sales-kit' ),
				'error' => __( 'Operation failed.', 'b2b-sales-kit' ),
			),
		) );
	}

	/**
	 * Add address tools to checkout forms.
	 *
	 * Adds copy/paste buttons to billing and shipping forms during checkout.
	 *
	 * @since 1.0.0
	 * @param WC_Checkout $checkout The checkout object.
	 */
	public function add_address_tools( $checkout ) {
		$current_filter = current_filter();
		$address_type = strpos( $current_filter, 'billing' ) !== false ? 'billing' : 'shipping';

		$enable_checkout = $this->get_setting( 'enable_checkout', 'yes' );
		if ( 'yes' !== $enable_checkout ) {
			return;
		}

		echo '<div class="b2bsk-address-tools" data-address-type="' . esc_attr( $address_type ) . '">';
		echo '<h4>' . __( 'Address Tools', 'b2b-sales-kit' ) . '</h4>';
		echo '<div class="b2bsk-address-buttons">';
		
		// Copy buttons
		echo '<div class="b2bsk-copy-buttons">';
		echo '<button type="button" class="button b2bsk-copy-address" data-format="formatted">' . __( 'Copy Formatted', 'b2b-sales-kit' ) . '</button>';
		echo '<button type="button" class="button b2bsk-copy-address" data-format="json">' . __( 'Copy JSON', 'b2b-sales-kit' ) . '</button>';
		echo '<button type="button" class="button b2bsk-copy-address" data-format="csv">' . __( 'Copy CSV', 'b2b-sales-kit' ) . '</button>';
		echo '</div>';

		// Paste button
		echo '<div class="b2bsk-paste-buttons">';
		echo '<button type="button" class="button b2bsk-paste-address">' . __( 'Paste Address', 'b2b-sales-kit' ) . '</button>';
		echo '</div>';

		// Cross-copy buttons
		if ( $checkout && $checkout->get_checkout_fields() ) {
			$other_type = 'billing' === $address_type ? 'shipping' : 'billing';
			echo '<div class="b2bsk-cross-copy-buttons">';
			echo '<button type="button" class="button b2bsk-cross-copy-address" data-source="' . esc_attr( $address_type ) . '" data-target="' . esc_attr( $other_type ) . '">';
			echo sprintf( __( 'Copy to %s', 'b2b-sales-kit' ), ucfirst( $other_type ) );
			echo '</button>';
			echo '</div>';
		}

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Add address tools to account address edit forms.
	 *
	 * Adds copy/paste functionality to my account address edit pages.
	 *
	 * @since 1.0.0
	 * @param string $load_address The address type being edited.
	 */
	public function add_account_address_tools( $load_address ) {
		$enable_account = $this->get_setting( 'enable_account', 'yes' );
		if ( 'yes' !== $enable_account ) {
			return;
		}

		echo '<div class="b2bsk-address-tools" data-address-type="' . esc_attr( $load_address ) . '">';
		echo '<div class="b2bsk-address-buttons">';
		
		echo '<button type="button" class="button b2bsk-copy-address" data-format="formatted">' . __( 'Copy Address', 'b2b-sales-kit' ) . '</button>';
		echo '<button type="button" class="button b2bsk-paste-address">' . __( 'Paste Address', 'b2b-sales-kit' ) . '</button>';

		echo '</div>';
		echo '</div>';
	}

	/**
	 * Add address tools to admin order edit page.
	 *
	 * Adds copy/paste functionality for admin order management.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order The order object.
	 */
	public function add_admin_address_tools( $order ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		$current_filter = current_filter();
		$address_type = strpos( $current_filter, 'billing' ) !== false ? 'billing' : 'shipping';

		echo '<div class="b2bsk-admin-address-tools" data-address-type="' . esc_attr( $address_type ) . '" data-order-id="' . esc_attr( $order->get_id() ) . '">';
		echo '<button type="button" class="button-secondary b2bsk-admin-copy-address">' . __( 'Copy', 'b2b-sales-kit' ) . '</button>';
		echo '<button type="button" class="button-secondary b2bsk-admin-paste-address">' . __( 'Paste', 'b2b-sales-kit' ) . '</button>';
		echo '</div>';
	}

	/**
	 * Add enhanced address tools to user profile pages.
	 *
	 * Adds JSON copy/paste functionality to user profile edit pages for admin users.
	 *
	 * @since 1.0.0
	 * @param WP_User $user The user object.
	 */
	public function add_user_profile_address_tools( $user ) {
		if ( ! current_user_can( 'edit_users' ) ) {
			return;
		}

		?>
		<h3><?php _e( 'B2B Address Tools', 'b2b-sales-kit' ); ?></h3>
		<table class="form-table">
			<tr>
				<th><label><?php _e( 'Address Data Transfer', 'b2b-sales-kit' ); ?></label></th>
				<td>
					<div class="b2bsk-user-address-tools" data-user-id="<?php echo esc_attr( $user->ID ); ?>">
						<div class="b2bsk-address-actions">
							<h4><?php _e( 'Billing Address', 'b2b-sales-kit' ); ?></h4>
							<div class="b2bsk-action-buttons">
								<button type="button" class="button b2bsk-copy-user-address" data-address-type="billing" data-format="json">
									<?php _e( 'Copy Billing (JSON)', 'b2b-sales-kit' ); ?>
								</button>
								<button type="button" class="button b2bsk-paste-user-address" data-address-type="billing">
									<?php _e( 'Paste Billing', 'b2b-sales-kit' ); ?>
								</button>
							</div>

							<h4><?php _e( 'Shipping Address', 'b2b-sales-kit' ); ?></h4>
							<div class="b2bsk-action-buttons">
								<button type="button" class="button b2bsk-copy-user-address" data-address-type="shipping" data-format="json">
									<?php _e( 'Copy Shipping (JSON)', 'b2b-sales-kit' ); ?>
								</button>
								<button type="button" class="button b2bsk-paste-user-address" data-address-type="shipping">
									<?php _e( 'Paste Shipping', 'b2b-sales-kit' ); ?>
								</button>
							</div>
						</div>

						<div class="b2bsk-address-json-area">
							<h4><?php _e( 'Address JSON Data', 'b2b-sales-kit' ); ?></h4>
							<textarea 
								id="b2bsk-address-json" 
								class="large-text code" 
								rows="8" 
								placeholder="<?php esc_attr_e( 'Address JSON will appear here...', 'b2b-sales-kit' ); ?>"
							></textarea>
							<p class="description">
								<?php _e( 'Copy address data as JSON to transfer between customers or orders. Paste JSON data here and click the paste buttons to apply.', 'b2b-sales-kit' ); ?>
							</p>
						</div>
					</div>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * AJAX handler for copying user address.
	 *
	 * Copies user address data in JSON format.
	 *
	 * @since 1.0.0
	 */
	public function ajax_copy_user_address() {
		// Verify nonce
		if ( ! $this->verify_nonce( $_POST['nonce'] ?? '', 'b2bsk_address_tools' ) ) {
			wp_send_json_error( __( 'Invalid security token.', 'b2b-sales-kit' ) );
		}

		if ( ! current_user_can( 'edit_users' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		$user_id = absint( $_POST['user_id'] ?? 0 );
		$address_type = sanitize_text_field( $_POST['address_type'] ?? 'billing' );

		if ( ! $user_id ) {
			wp_send_json_error( __( 'Invalid user ID.', 'b2b-sales-kit' ) );
		}

		$user = get_user_by( 'ID', $user_id );
		if ( ! $user ) {
			wp_send_json_error( __( 'User not found.', 'b2b-sales-kit' ) );
		}

		// Get address fields
		$address_data = array();
		$fields = $address_type === 'shipping' ? 
			array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) :
			array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' );

		foreach ( $fields as $field ) {
			$meta_key = $address_type . '_' . $field;
			$value = get_user_meta( $user_id, $meta_key, true );
			if ( ! empty( $value ) ) {
				$address_data[ $field ] = $value;
			}
		}

		// Add metadata for identification
		$address_data['_meta'] = array(
			'copied_from'    => 'user_profile',
			'user_id'        => $user_id,
			'user_login'     => $user->user_login,
			'address_type'   => $address_type,
			'timestamp'      => current_time( 'c' ),
			'copied_by'      => get_current_user_id(),
		);

		wp_send_json_success( array(
			'address_json' => json_encode( $address_data, JSON_PRETTY_PRINT ),
			'message'      => sprintf( 
				__( '%s address copied successfully for user: %s', 'b2b-sales-kit' ), 
				ucfirst( $address_type ), 
				$user->display_name 
			),
		) );
	}

	/**
	 * AJAX handler for pasting user address.
	 *
	 * Applies JSON address data to user profile fields.
	 *
	 * @since 1.0.0
	 */
	public function ajax_paste_user_address() {
		// Verify nonce
		if ( ! $this->verify_nonce( $_POST['nonce'] ?? '', 'b2bsk_address_tools' ) ) {
			wp_send_json_error( __( 'Invalid security token.', 'b2b-sales-kit' ) );
		}

		if ( ! current_user_can( 'edit_users' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		$user_id = absint( $_POST['user_id'] ?? 0 );
		$address_json = wp_unslash( $_POST['address_json'] ?? '' );
		$address_type = sanitize_text_field( $_POST['address_type'] ?? 'billing' );

		if ( ! $user_id ) {
			wp_send_json_error( __( 'Invalid user ID.', 'b2b-sales-kit' ) );
		}

		$user = get_user_by( 'ID', $user_id );
		if ( ! $user ) {
			wp_send_json_error( __( 'User not found.', 'b2b-sales-kit' ) );
		}

		$address_data = json_decode( $address_json, true );
		if ( ! is_array( $address_data ) ) {
			wp_send_json_error( __( 'Invalid JSON format.', 'b2b-sales-kit' ) );
		}

		// Normalize address data
		$normalized_address = $this->normalize_address_fields( $address_data );

		// Apply address data to user meta
		$updated_fields = array();
		$fields = $address_type === 'shipping' ? 
			array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) :
			array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' );

		foreach ( $fields as $field ) {
			if ( isset( $normalized_address[ $field ] ) && ! empty( $normalized_address[ $field ] ) ) {
				$meta_key = $address_type . '_' . $field;
				update_user_meta( $user_id, $meta_key, $normalized_address[ $field ] );
				$updated_fields[] = $field;
			}
		}

		// Special handling for email and phone in billing address
		if ( $address_type === 'billing' ) {
			if ( isset( $normalized_address['email'] ) && ! empty( $normalized_address['email'] ) && is_email( $normalized_address['email'] ) ) {
				// Only update email if user doesn't have one or if it's different
				if ( empty( $user->user_email ) || $user->user_email !== $normalized_address['email'] ) {
					wp_update_user( array(
						'ID'         => $user_id,
						'user_email' => $normalized_address['email'],
					) );
					$updated_fields[] = 'user_email';
				}
			}
		}

		if ( empty( $updated_fields ) ) {
			wp_send_json_error( __( 'No valid address data found to update.', 'b2b-sales-kit' ) );
		}

		wp_send_json_success( array(
			'updated_fields' => $updated_fields,
			'message'        => sprintf( 
				__( '%s address updated successfully for user: %s. %d fields modified.', 'b2b-sales-kit' ), 
				ucfirst( $address_type ), 
				$user->display_name,
				count( $updated_fields ) 
			),
		) );
	}

	/**
	 * AJAX handler for address validation.
	 *
	 * Validates pasted address data before applying to forms.
	 *
	 * @since 1.0.0
	 */
	public function ajax_validate_address() {
		// Verify nonce
		if ( ! $this->verify_nonce( $_POST['nonce'] ?? '', 'b2bsk_address_tools' ) ) {
			wp_send_json_error( __( 'Invalid security token.', 'b2b-sales-kit' ) );
		}

		$address_data = sanitize_textarea_field( $_POST['address_data'] ?? '' );
		$format = sanitize_text_field( $_POST['format'] ?? 'auto' );

		if ( empty( $address_data ) ) {
			wp_send_json_error( __( 'No address data provided.', 'b2b-sales-kit' ) );
		}

		$parsed_address = $this->parse_address_data( $address_data, $format );

		if ( is_wp_error( $parsed_address ) ) {
			wp_send_json_error( $parsed_address->get_error_message() );
		}

		wp_send_json_success( array(
			'address' => $parsed_address,
			'format'  => $format,
		) );
	}

	/**
	 * Parse address data from various formats.
	 *
	 * Attempts to parse address data from JSON, CSV, or formatted text.
	 *
	 * @since 1.0.0
	 * @param string $data   The address data to parse.
	 * @param string $format The expected format (json|csv|formatted|auto).
	 * @return array|WP_Error Parsed address array or error.
	 */
	private function parse_address_data( $data, $format = 'auto' ) {
		$data = trim( $data );

		// Auto-detect format if not specified
		if ( 'auto' === $format ) {
			$format = $this->detect_address_format( $data );
		}

		switch ( $format ) {
			case 'json':
				return $this->parse_json_address( $data );

			case 'csv':
				return $this->parse_csv_address( $data );

			case 'formatted':
			default:
				return $this->parse_formatted_address( $data );
		}
	}

	/**
	 * Detect address data format.
	 *
	 * Attempts to automatically detect the format of pasted address data.
	 *
	 * @since 1.0.0
	 * @param string $data The address data to analyze.
	 * @return string The detected format (json|csv|formatted).
	 */
	private function detect_address_format( $data ) {
		// Check for JSON
		$json_data = json_decode( $data, true );
		if ( json_last_error() === JSON_ERROR_NONE && is_array( $json_data ) ) {
			return 'json';
		}

		// Check for CSV (simple heuristic)
		if ( substr_count( $data, ',' ) >= 3 && substr_count( $data, "\n" ) <= 2 ) {
			return 'csv';
		}

		// Default to formatted text
		return 'formatted';
	}

	/**
	 * Parse JSON address data.
	 *
	 * @since 1.0.0
	 * @param string $data JSON address data.
	 * @return array|WP_Error Parsed address or error.
	 */
	private function parse_json_address( $data ) {
		$decoded = json_decode( $data, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			return new \WP_Error( 'invalid_json', __( 'Invalid JSON format.', 'b2b-sales-kit' ) );
		}

		if ( ! is_array( $decoded ) ) {
			return new \WP_Error( 'invalid_json_structure', __( 'JSON must contain an object.', 'b2b-sales-kit' ) );
		}

		return $this->normalize_address_fields( $decoded );
	}

	/**
	 * Parse CSV address data.
	 *
	 * @since 1.0.0
	 * @param string $data CSV address data.
	 * @return array|WP_Error Parsed address or error.
	 */
	private function parse_csv_address( $data ) {
		$lines = explode( "\n", $data );
		$fields = array();

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( empty( $line ) ) {
				continue;
			}

			$parts = str_getcsv( $line );
			if ( count( $parts ) >= 2 ) {
				$fields[ trim( $parts[0] ) ] = trim( $parts[1] );
			}
		}

		if ( empty( $fields ) ) {
			return new \WP_Error( 'invalid_csv', __( 'No valid CSV data found.', 'b2b-sales-kit' ) );
		}

		return $this->normalize_address_fields( $fields );
	}

	/**
	 * Parse formatted address text.
	 *
	 * @since 1.0.0
	 * @param string $data Formatted address text.
	 * @return array|WP_Error Parsed address or error.
	 */
	private function parse_formatted_address( $data ) {
		$lines = explode( "\n", $data );
		$lines = array_map( 'trim', $lines );
		$lines = array_filter( $lines );

		if ( count( $lines ) < 2 ) {
			return new \WP_Error( 'insufficient_data', __( 'Address must contain at least 2 lines.', 'b2b-sales-kit' ) );
		}

		$address = array();

		// Simple parsing logic - this can be enhanced
		$address['first_name'] = '';
		$address['last_name'] = '';
		$address['company'] = '';
		$address['address_1'] = $lines[0] ?? '';
		$address['address_2'] = '';
		$address['city'] = '';
		$address['state'] = '';
		$address['postcode'] = '';
		$address['country'] = '';

		// Try to extract name from first line if it looks like a name
		if ( isset( $lines[0] ) && ! preg_match( '/\d/', $lines[0] ) ) {
			$name_parts = explode( ' ', $lines[0], 2 );
			$address['first_name'] = $name_parts[0] ?? '';
			$address['last_name'] = $name_parts[1] ?? '';
			$address['address_1'] = $lines[1] ?? '';
		}

		// Last line often contains city, state, postcode
		$last_line = end( $lines );
		if ( $last_line ) {
			$this->parse_city_state_postcode( $last_line, $address );
		}

		return $this->normalize_address_fields( $address );
	}

	/**
	 * Parse city, state, and postcode from a line.
	 *
	 * @since 1.0.0
	 * @param string $line    The line to parse.
	 * @param array  $address The address array to update.
	 */
	private function parse_city_state_postcode( $line, &$address ) {
		// Look for postcode patterns
		if ( preg_match( '/(\d{5}(?:-\d{4})?)$/', $line, $matches ) ) {
			// US ZIP code
			$address['postcode'] = $matches[1];
			$line = trim( str_replace( $matches[1], '', $line ) );
		} elseif ( preg_match( '/([A-Z]\d[A-Z] \d[A-Z]\d)$/', $line, $matches ) ) {
			// Canadian postal code
			$address['postcode'] = $matches[1];
			$line = trim( str_replace( $matches[1], '', $line ) );
		}

		// Look for state abbreviations
		if ( preg_match( '/,?\s*([A-Z]{2})$/', $line, $matches ) ) {
			$address['state'] = $matches[1];
			$line = trim( str_replace( $matches[1], '', $line ) );
		}

		// Remaining is likely the city
		$address['city'] = trim( $line, ', ' );
	}

	/**
	 * Normalize address fields to WooCommerce standards.
	 *
	 * @since 1.0.0
	 * @param array $fields Raw address fields.
	 * @return array Normalized address fields.
	 */
	private function normalize_address_fields( $fields ) {
		$wc_fields = array(
			'first_name',
			'last_name',
			'company',
			'address_1',
			'address_2',
			'city',
			'state',
			'postcode',
			'country',
			'email',
			'phone',
		);

		$normalized = array();

		// Map common field variations
		$field_map = array(
			'firstname' => 'first_name',
			'lastname' => 'last_name',
			'street' => 'address_1',
			'street1' => 'address_1',
			'street2' => 'address_2',
			'zip' => 'postcode',
			'zipcode' => 'postcode',
			'postal_code' => 'postcode',
			'province' => 'state',
			'region' => 'state',
			'country_code' => 'country',
		);

		foreach ( $fields as $key => $value ) {
			$key = strtolower( $key );
			$key = str_replace( array( ' ', '-' ), '_', $key );

			// Map to standard field name
			if ( isset( $field_map[ $key ] ) ) {
				$key = $field_map[ $key ];
			}

			// Only include WooCommerce address fields
			if ( in_array( $key, $wc_fields, true ) ) {
				$normalized[ $key ] = sanitize_text_field( $value );
			}
		}

		return $normalized;
	}

	/**
	 * Get tweak settings.
	 *
	 * @since 1.0.0
	 * @return array Array of settings field definitions.
	 */
	public function get_settings() {
		return array(
			'enable_checkout' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable on Checkout', 'b2b-sales-kit' ),
				'description' => __( 'Show address tools on checkout forms.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'enable_account' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable on Account Page', 'b2b-sales-kit' ),
				'description' => __( 'Show address tools on my account address edit forms.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'enable_admin' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable in Admin', 'b2b-sales-kit' ),
				'description' => __( 'Show address tools in admin order edit pages.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'enable_user_profile' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable on User Profile', 'b2b-sales-kit' ),
				'description' => __( 'Show address tools on user profile edit pages for admin users.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'default_format' => array(
				'type'        => 'select',
				'label'       => __( 'Default Copy Format', 'b2b-sales-kit' ),
				'description' => __( 'Default format for copying addresses.', 'b2b-sales-kit' ),
				'default'     => 'json',
				'options'     => array(
					'formatted' => __( 'Formatted Text', 'b2b-sales-kit' ),
					'json'      => __( 'JSON', 'b2b-sales-kit' ),
					'csv'       => __( 'CSV', 'b2b-sales-kit' ),
				),
			),
			'enable_validation' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable Address Validation', 'b2b-sales-kit' ),
				'description' => __( 'Validate pasted addresses before applying to forms.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
			'auto_populate_missing' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Auto-populate Missing Fields', 'b2b-sales-kit' ),
				'description' => __( 'Attempt to intelligently fill missing address fields from available data.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
		);
	}
}
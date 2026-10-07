<?php
/**
 * SKU to Draft Order Bulk Uploader Tweak
 *
 * Allows admin users to create draft orders by pasting or uploading a list of SKUs and quantities.
 * Provides validation, customer assignment, and batch processing capabilities.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Tweaks/Admin
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Tweaks\Admin;

use B2BSalesKit\Modules\Tweaks\Core\B2BSK_Tweak_Abstract;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SKU to Draft Order Bulk Uploader Class
 *
 * Provides functionality to create WooCommerce draft orders from SKU lists:
 * - Paste or upload SKU lists with quantities
 * - Validate SKUs against product catalog
 * - Create draft orders with proper WooCommerce structure
 * - Assign orders to specific customers
 * - Batch processing with progress feedback
 *
 * @since 1.0.0
 */
class SKU_To_Draft_Order extends B2BSK_Tweak_Abstract {

	/**
	 * Constructor.
	 *
	 * Sets up the tweak properties.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();

		$this->id          = 'sku_to_draft_order';
		$this->name        = __( 'SKU to Draft Order Uploader', 'b2b-sales-kit' );
		$this->description = __( 'Create draft orders from SKU lists. Supports paste input, CSV upload, and customer assignment.', 'b2b-sales-kit' );
		$this->category    = 'admin';
	}

	/**
	 * Check if this tweak is available.
	 *
	 * Requires WooCommerce and proper admin permissions.
	 *
	 * @since 1.0.0
	 * @return bool Whether this tweak is available.
	 */
	public function is_available() {
		return $this->is_woocommerce_available( '3.0.0' ) && current_user_can( 'edit_shop_orders' );
	}

	/**
	 * Initialize the tweak functionality.
	 *
	 * Sets up admin menu, AJAX handlers, and asset loading.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		if ( ! is_admin() ) {
			return;
		}

		// Add admin menu item
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );

		// Handle AJAX requests
		add_action( 'wp_ajax_b2bsk_process_sku_upload', array( $this, 'process_sku_upload' ) );
		add_action( 'wp_ajax_b2bsk_search_customers', array( $this, 'search_customers' ) );

		// Enqueue admin assets
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		$this->log( 'SKU to Draft Order tweak initialized' );
	}

	/**
	 * Add admin menu item.
	 *
	 * Adds the bulk SKU uploader page under the WooCommerce Orders menu.
	 *
	 * @since 1.0.0
	 */
	public function add_admin_menu() {
		add_submenu_page(
			'edit.php?post_type=shop_order',
			__( 'Bulk SKU Order Creator', 'b2b-sales-kit' ),
			__( 'Bulk SKU Creator', 'b2b-sales-kit' ),
			'edit_shop_orders',
			'b2bsk-sku-uploader',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * Loads the JavaScript and CSS needed for the SKU uploader interface.
	 *
	 * @since 1.0.0
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		// Only load on our specific page
		if ( 'shop_order_page_b2bsk-sku-uploader' !== $hook ) {
			return;
		}

		wp_enqueue_script(
			'b2bsk-sku-uploader',
			B2B_SALES_KIT_URL . 'assets/js/sku-uploader.js',
			array( 'jquery', 'select2' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_enqueue_style(
			'b2bsk-sku-uploader',
			B2B_SALES_KIT_URL . 'assets/css/sku-uploader.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		// Load Select2 for customer search
		wp_enqueue_script( 'select2' );
		wp_enqueue_style( 'select2' );

		wp_localize_script( 'b2bsk-sku-uploader', 'b2bsk_sku_uploader', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => $this->create_nonce( 'b2bsk_sku_upload' ),
			'search_nonce' => $this->create_nonce( 'b2bsk_customer_search' ),
			'i18n'     => array(
				'processing'         => __( 'Processing...', 'b2b-sales-kit' ),
				'validating'         => __( 'Validating SKUs...', 'b2b-sales-kit' ),
				'creating_order'     => __( 'Creating draft order...', 'b2b-sales-kit' ),
				'success'            => __( 'Draft order created successfully!', 'b2b-sales-kit' ),
				'error'              => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
				'no_valid_skus'      => __( 'No valid SKUs found. Please check your input.', 'b2b-sales-kit' ),
				'confirm_create'     => __( 'Create draft order with {count} valid items?', 'b2b-sales-kit' ),
				'invalid_format'     => __( 'Invalid format. Use: SKU,Quantity (one per line)', 'b2b-sales-kit' ),
			),
		) );
	}

	/**
	 * Render the admin page.
	 *
	 * Displays the SKU uploader interface with input methods and validation results.
	 *
	 * @since 1.0.0
	 */
	public function render_admin_page() {
		?>
		<div class="wrap b2bsk-sku-uploader">
			<h1><?php _e( 'Bulk SKU Order Creator', 'b2b-sales-kit' ); ?></h1>
			<p><?php _e( 'Create draft orders by pasting or uploading lists of SKUs and quantities. Perfect for processing phone orders or external requests.', 'b2b-sales-kit' ); ?></p>

			<div class="b2bsk-upload-container">
				<div class="b2bsk-input-section">
					<div class="b2bsk-input-methods">
						<div class="b2bsk-method active" data-method="paste">
							<h3><?php _e( 'Paste SKU List', 'b2b-sales-kit' ); ?></h3>
							<textarea 
								id="b2bsk-sku-paste" 
								placeholder="<?php esc_attr_e( 'SKU123,5', 'b2b-sales-kit' ); ?>&#10;<?php esc_attr_e( 'SKU456,2', 'b2b-sales-kit' ); ?>&#10;<?php esc_attr_e( 'SKU789,10', 'b2b-sales-kit' ); ?>" 
								rows="10" 
								cols="50"
							></textarea>
							<p class="description">
								<?php _e( 'Format: SKU,Quantity (one per line). Supports comma, colon, or space separators.', 'b2b-sales-kit' ); ?>
							</p>
						</div>

						<div class="b2bsk-method" data-method="csv">
							<h3><?php _e( 'Upload CSV File', 'b2b-sales-kit' ); ?></h3>
							<input type="file" id="b2bsk-csv-upload" accept=".csv,.txt" />
							<p class="description">
								<?php _e( 'CSV should have columns: SKU, Quantity', 'b2b-sales-kit' ); ?>
							</p>
						</div>
					</div>

					<div class="b2bsk-method-toggle">
						<button type="button" class="button b2bsk-toggle-method" data-target="paste"><?php _e( 'Paste Text', 'b2b-sales-kit' ); ?></button>
						<button type="button" class="button b2bsk-toggle-method" data-target="csv"><?php _e( 'Upload File', 'b2b-sales-kit' ); ?></button>
					</div>
				</div>

				<div class="b2bsk-options-section">
					<div class="b2bsk-customer-selection">
						<h3><?php _e( 'Customer Assignment', 'b2b-sales-kit' ); ?></h3>
						<select id="b2bsk-customer-select" style="width: 100%;">
							<option value=""><?php _e( 'Create as draft order (no customer)', 'b2b-sales-kit' ); ?></option>
						</select>
						<p class="description"><?php _e( 'Optional: Assign the order to a specific customer.', 'b2b-sales-kit' ); ?></p>
					</div>

					<div class="b2bsk-order-options">
						<h3><?php _e( 'Order Options', 'b2b-sales-kit' ); ?></h3>
						<label>
							<input type="checkbox" id="b2bsk-calculate-tax" checked>
							<?php _e( 'Calculate taxes', 'b2b-sales-kit' ); ?>
						</label>
						<br>
						<label>
							<input type="checkbox" id="b2bsk-apply-coupons">
							<?php _e( 'Apply automatic coupons', 'b2b-sales-kit' ); ?>
						</label>
					</div>
				</div>

				<div class="b2bsk-upload-actions">
					<button id="b2bsk-validate-skus" class="button button-secondary">
						<?php _e( 'Validate SKUs', 'b2b-sales-kit' ); ?>
					</button>
					<button id="b2bsk-process-skus" class="button button-primary" disabled>
						<?php _e( 'Create Draft Order', 'b2b-sales-kit' ); ?>
					</button>
				</div>

				<div id="b2bsk-upload-results" style="display: none;">
					<h3><?php _e( 'Validation Results', 'b2b-sales-kit' ); ?></h3>
					<div id="b2bsk-results-content"></div>
				</div>

				<div id="b2bsk-progress" style="display: none;">
					<div class="b2bsk-progress-bar">
						<div class="b2bsk-progress-fill"></div>
					</div>
					<div class="b2bsk-progress-text"></div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Process SKU upload via AJAX.
	 *
	 * Handles both validation and order creation based on the mode parameter.
	 *
	 * @since 1.0.0
	 */
	public function process_sku_upload() {
		// Verify nonce
		if ( ! $this->verify_nonce( $_POST['security'] ?? '', 'b2bsk_sku_upload' ) ) {
			wp_send_json_error( __( 'Invalid security token.', 'b2b-sales-kit' ) );
		}

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		$mode = sanitize_text_field( $_POST['mode'] ?? 'validate' );
		$sku_input = sanitize_textarea_field( $_POST['sku_input'] ?? '' );
		$customer_id = absint( $_POST['customer_id'] ?? 0 );
		$calculate_tax = isset( $_POST['calculate_tax'] ) && $_POST['calculate_tax'] === 'true';
		$apply_coupons = isset( $_POST['apply_coupons'] ) && $_POST['apply_coupons'] === 'true';

		if ( empty( $sku_input ) ) {
			wp_send_json_error( __( 'No SKU data provided.', 'b2b-sales-kit' ) );
		}

		// Parse SKU input
		$sku_data = $this->parse_sku_input( $sku_input );
		if ( empty( $sku_data ) ) {
			wp_send_json_error( __( 'No valid SKU data found. Please check your format.', 'b2b-sales-kit' ) );
		}

		// Validate SKUs
		$validation_results = $this->validate_skus( $sku_data );

		if ( 'validate' === $mode ) {
			wp_send_json_success( array(
				'validation'     => $validation_results,
				'total_valid'    => count( $validation_results['valid'] ),
				'total_invalid'  => count( $validation_results['invalid'] ),
				'total_items'    => count( $sku_data ),
			) );
		}

		// Create draft order
		if ( 'create' === $mode && ! empty( $validation_results['valid'] ) ) {
			$order_id = $this->create_draft_order( 
				$validation_results['valid'], 
				$customer_id, 
				$calculate_tax, 
				$apply_coupons 
			);

			if ( $order_id ) {
				wp_send_json_success( array(
					'order_id'    => $order_id,
					'edit_url'    => admin_url( 'post.php?post=' . $order_id . '&action=edit' ),
					'validation'  => $validation_results,
					'message'     => sprintf( 
						__( 'Draft order #%d created with %d items.', 'b2b-sales-kit' ), 
						$order_id, 
						count( $validation_results['valid'] ) 
					),
				) );
			}
		}

		wp_send_json_error( __( 'Failed to create draft order.', 'b2b-sales-kit' ) );
	}

	/**
	 * Search customers via AJAX.
	 *
	 * Provides customer search functionality for the Select2 dropdown.
	 *
	 * @since 1.0.0
	 */
	public function search_customers() {
		// Verify nonce
		if ( ! $this->verify_nonce( $_POST['security'] ?? '', 'b2bsk_customer_search' ) ) {
			wp_send_json_error( __( 'Invalid security token.', 'b2b-sales-kit' ) );
		}

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		$search_term = sanitize_text_field( $_POST['q'] ?? '' );
		if ( strlen( $search_term ) < 2 ) {
			wp_send_json_success( array( 'results' => array() ) );
		}

		$customers = get_users( array(
			'search'         => '*' . esc_attr( $search_term ) . '*',
			'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			'fields'         => array( 'ID', 'user_login', 'user_email', 'display_name' ),
			'number'         => 20,
		) );

		$results = array();
		foreach ( $customers as $customer ) {
			$results[] = array(
				'id'   => $customer->ID,
				'text' => sprintf( 
					'%s (%s) - %s', 
					$customer->display_name, 
					$customer->user_login, 
					$customer->user_email 
				),
			);
		}

		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * Parse SKU input from various formats.
	 *
	 * Supports multiple separator formats and handles common input variations.
	 *
	 * @since 1.0.0
	 * @param string $input The raw SKU input.
	 * @return array Array of SKU data with 'sku' and 'quantity' keys.
	 */
	private function parse_sku_input( $input ) {
		$lines = explode( "\n", trim( $input ) );
		$sku_data = array();

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( empty( $line ) ) {
				continue;
			}

			// Support multiple formats: SKU,QTY or SKU:QTY or SKU QTY or SKU\tQTY
			$parts = preg_split( '/[,:\s\t]+/', $line, 2 );
			if ( count( $parts ) >= 2 ) {
				$sku = sanitize_text_field( trim( $parts[0] ) );
				$qty = absint( trim( $parts[1] ) );
				
				if ( ! empty( $sku ) && $qty > 0 ) {
					// Check for duplicate SKUs and combine quantities
					$existing_key = null;
					foreach ( $sku_data as $key => $item ) {
						if ( $item['sku'] === $sku ) {
							$existing_key = $key;
							break;
						}
					}

					if ( $existing_key !== null ) {
						$sku_data[ $existing_key ]['quantity'] += $qty;
					} else {
						$sku_data[] = array(
							'sku'      => $sku,
							'quantity' => $qty,
						);
					}
				}
			}
		}

		return $sku_data;
	}

	/**
	 * Validate SKUs against the product catalog.
	 *
	 * Checks if SKUs exist, are purchasable, and have sufficient stock.
	 *
	 * @since 1.0.0
	 * @param array $sku_data Array of SKU data to validate.
	 * @return array Validation results with 'valid' and 'invalid' arrays.
	 */
	private function validate_skus( $sku_data ) {
		$valid = array();
		$invalid = array();

		foreach ( $sku_data as $item ) {
			$product_id = wc_get_product_id_by_sku( $item['sku'] );
			
			if ( ! $product_id ) {
				$invalid[] = array(
					'sku'      => $item['sku'],
					'quantity' => $item['quantity'],
					'reason'   => __( 'SKU not found', 'b2b-sales-kit' ),
				);
				continue;
			}

			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				$invalid[] = array(
					'sku'      => $item['sku'],
					'quantity' => $item['quantity'],
					'reason'   => __( 'Product not found', 'b2b-sales-kit' ),
				);
				continue;
			}

			if ( ! $product->is_purchasable() ) {
				$invalid[] = array(
					'sku'      => $item['sku'],
					'quantity' => $item['quantity'],
					'reason'   => __( 'Product not purchasable', 'b2b-sales-kit' ),
				);
				continue;
			}

			// Check stock if stock management is enabled
			if ( $product->managing_stock() && ! $product->has_enough_stock( $item['quantity'] ) ) {
				$invalid[] = array(
					'sku'      => $item['sku'],
					'quantity' => $item['quantity'],
					'reason'   => sprintf( 
						__( 'Insufficient stock (available: %d)', 'b2b-sales-kit' ), 
						$product->get_stock_quantity() 
					),
				);
				continue;
			}

			// Valid item
			$valid[] = array(
				'sku'          => $item['sku'],
				'quantity'     => $item['quantity'],
				'product_id'   => $product_id,
				'name'         => $product->get_name(),
				'price'        => $product->get_price(),
				'stock_status' => $product->get_stock_status(),
				'stock_qty'    => $product->get_stock_quantity(),
				'type'         => $product->get_type(),
			);
		}

		return array(
			'valid'   => $valid,
			'invalid' => $invalid,
		);
	}

	/**
	 * Create a draft order from validated items.
	 *
	 * Creates a WooCommerce order with proper totals calculation and metadata.
	 *
	 * @since 1.0.0
	 * @param array $valid_items    Array of validated product items.
	 * @param int   $customer_id    Customer ID to assign order to (0 for guest).
	 * @param bool  $calculate_tax  Whether to calculate taxes.
	 * @param bool  $apply_coupons  Whether to apply automatic coupons.
	 * @return int|false Order ID on success, false on failure.
	 */
	private function create_draft_order( $valid_items, $customer_id = 0, $calculate_tax = true, $apply_coupons = false ) {
		try {
			// Create order
			$order = wc_create_order( array(
				'status'      => 'draft',
				'customer_id' => $customer_id,
			) );

			if ( is_wp_error( $order ) ) {
				$this->log( 'Failed to create order: ' . $order->get_error_message(), 'error' );
				return false;
			}

			// Add items to order
			foreach ( $valid_items as $item ) {
				$product = wc_get_product( $item['product_id'] );
				if ( ! $product ) {
					continue;
				}

				$order->add_product( $product, $item['quantity'] );
			}

			// Set customer address if assigned
			if ( $customer_id > 0 ) {
				$customer = new \WC_Customer( $customer_id );
				if ( $customer->get_id() ) {
					$order->set_address( $customer->get_billing(), 'billing' );
					$order->set_address( $customer->get_shipping(), 'shipping' );
				}
			}

			// Calculate totals
			$order->calculate_totals( $calculate_tax );

			// Apply coupons if requested
			if ( $apply_coupons ) {
				// This would need custom logic based on store's coupon rules
				do_action( 'b2bsk_apply_automatic_coupons', $order );
			}

			// Add order metadata
			$order->update_meta_data( '_b2bsk_created_from_sku_upload', current_time( 'mysql' ) );
			$order->update_meta_data( '_b2bsk_upload_user_id', get_current_user_id() );
			$order->update_meta_data( '_b2bsk_upload_item_count', count( $valid_items ) );

			// Add order note
			$order->add_order_note( sprintf(
				__( 'Draft order created from SKU bulk upload by %s. %d items added.', 'b2b-sales-kit' ),
				wp_get_current_user()->display_name,
				count( $valid_items )
			) );

			$order->save();

			$this->log( sprintf( 'Created draft order #%d with %d items', $order->get_id(), count( $valid_items ) ) );

			return $order->get_id();

		} catch ( Exception $e ) {
			$this->log( 'SKU Upload Error: ' . $e->getMessage(), 'error' );
			return false;
		}
	}

	/**
	 * Get tweak settings.
	 *
	 * @since 1.0.0
	 * @return array Array of settings field definitions.
	 */
	public function get_settings() {
		return array(
			'max_items' => array(
				'type'        => 'number',
				'label'       => __( 'Maximum Items per Upload', 'b2b-sales-kit' ),
				'description' => __( 'Maximum number of SKU items that can be processed in a single upload.', 'b2b-sales-kit' ),
				'default'     => 100,
				'min'         => 1,
				'max'         => 1000,
			),
			'default_customer' => array(
				'type'        => 'select',
				'label'       => __( 'Default Customer Assignment', 'b2b-sales-kit' ),
				'description' => __( 'Default option for customer assignment when creating orders.', 'b2b-sales-kit' ),
				'default'     => 'none',
				'options'     => array(
					'none'    => __( 'No Customer (Guest Order)', 'b2b-sales-kit' ),
					'current' => __( 'Current Admin User', 'b2b-sales-kit' ),
					'prompt'  => __( 'Always Prompt', 'b2b-sales-kit' ),
				),
			),
			'auto_calculate_tax' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Auto-calculate Taxes', 'b2b-sales-kit' ),
				'description' => __( 'Automatically calculate taxes when creating draft orders.', 'b2b-sales-kit' ),
				'default'     => 'yes',
			),
		);
	}
}
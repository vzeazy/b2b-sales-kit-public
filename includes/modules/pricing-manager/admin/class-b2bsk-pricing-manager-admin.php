<?php
/**
 * B2B Sales Kit Pricing Manager Admin
 *
 * @package B2BSalesKit
 * @subpackage PricingManager
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\PricingManager\Admin;

use B2BSalesKit\Modules\PricingManager\API\B2BSK_Pricing_Context;
use B2BSalesKit\Modules\PricingManager\API\B2BSK_Pricing_Calculator;
use B2BSalesKit\Core\B2BSK_Group_Provider;
use B2BSalesKit\Modules\DynamicRules\B2BSK_Pricing_Auditor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pricing Manager Admin class.
 *
 * Handles admin interface for pricing management across different contexts.
 *
 * @since 1.0.0
 */
class B2BSK_Pricing_Manager_Admin {

	/**
	 * Interface renderer instance.
	 *
	 * @var B2BSK_Pricing_Interface_Renderer
	 */
	private $renderer;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->renderer = new B2BSK_Pricing_Interface_Renderer();
		$this->init();
	}

	/**
	 * Get the pricing interface renderer.
	 *
	 * @return B2BSK_Pricing_Interface_Renderer
	 */
	public function get_renderer() {
		return $this->renderer;
	}

	/**
	 * Initialize admin functionality.
	 */
	private function init() {
		// AJAX handlers
		add_action( 'wp_ajax_b2bsk_pricing_manager_get_products', array( $this, 'ajax_get_products' ) );
		add_action( 'wp_ajax_b2bsk_pricing_manager_update_price', array( $this, 'ajax_update_price' ) );
		add_action( 'wp_ajax_b2bsk_pricing_manager_get_audit', array( $this, 'ajax_get_pricing_audit' ) );
		add_action( 'wp_ajax_b2bsk_pricing_manager_get_product_details', array( $this, 'ajax_get_product_details' ) );
		add_action( 'wp_ajax_b2bsk_pricing_manager_toggle_rules', array( $this, 'ajax_toggle_rules_summary' ) );
		add_action( 'wp_ajax_b2bsk_pricing_manager_save_customer_prices', array( $this, 'ajax_save_customer_prices' ) );
		add_action( 'wp_ajax_b2bsk_export_pricing', array( $this, 'ajax_export_pricing' ) );

		// Enqueue assets
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Render pricing interface for a given context.
	 *
	 * @param string $context_type Context type (group, customer, b2c).
	 * @param mixed  $context_id   Context ID.
	 * @param array  $options      Additional options.
	 */
	public function render_pricing_interface( $context_type, $context_id, $options = array() ) {
		// Validate context
		if ( ! in_array( $context_type, array( 'group', 'customer', 'b2c' ), true ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Invalid pricing context.', 'b2b-sales-kit' ) . '</p></div>';
			return;
		}

		// Create context object
		$context = new B2BSK_Pricing_Context( $context_type, $context_id );

		// Verify context is valid
		if ( 'customer' === $context_type && ! $context->get_meta( 'user_object' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Customer not found.', 'b2b-sales-kit' ) . '</p></div>';
			return;
		}

		if ( 'group' === $context_type && ! $context->get_meta( 'group_object' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Group not found.', 'b2b-sales-kit' ) . '</p></div>';
			return;
		}

		// Render interface
		$this->renderer->render( $context, $options );
	}

	/**
	 * Get pricing data for a context.
	 *
	 * @param string $context_type Context type.
	 * @param mixed  $context_id   Context ID.
	 * @param array  $filters      Filters to apply.
	 * @return array Pricing data.
	 */
	public function get_pricing_data( $context_type, $context_id, $filters = array() ) {
		$context = new B2BSK_Pricing_Context( $context_type, $context_id );
		$products = $context->get_applicable_products( $filters );

		$pricing_data = array();
		foreach ( $products as $product ) {
			$pricing = B2BSK_Pricing_Calculator::calculate_pricing( $product->get_id(), $context, 1 );
			$pricing_data[] = array(
				'product' => $product,
				'pricing' => $pricing,
			);
		}

		return $pricing_data;
	}

	/**
	 * AJAX handler for getting products with pricing data.
	 */
	public function ajax_get_products() {
		check_ajax_referer( 'b2bsk_pricing_manager', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$context_type = isset( $_POST['context_type'] ) ? sanitize_text_field( $_POST['context_type'] ) : '';
		$context_id = isset( $_POST['context_id'] ) ? sanitize_text_field( $_POST['context_id'] ) : '';
		$filters = isset( $_POST['filters'] ) ? $_POST['filters'] : array();

		if ( empty( $context_type ) || empty( $context_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid context.', 'b2b-sales-kit' ) ) );
		}

		// Sanitize filters with validation
		$filters = $this->validate_and_sanitize_filters( $filters );

		try {
			$context = new B2BSK_Pricing_Context( $context_type, $context_id );
			$per_page = isset( $filters['limit'] ) ? absint( $filters['limit'] ) : 20;
			$offset = isset( $filters['offset'] ) ? absint( $filters['offset'] ) : 0;
			$current_page = ( $per_page > 0 ) ? (int) floor( $offset / $per_page ) + 1 : 1;

			$products = $context->get_applicable_products( $filters );
			$total_items = count( $context->get_applicable_products( array_merge(
				$filters,
				array(
					'limit' => -1,
					'offset' => 0,
					'return' => 'ids',
				)
			) ) );
			$total_pages = ( $per_page > 0 ) ? (int) ceil( $total_items / $per_page ) : 1;

			$html = '';
			$total_count = 0;

			if ( ! empty( $products ) ) {
				ob_start();
				foreach ( $products as $product ) {
					$pricing = B2BSK_Pricing_Calculator::calculate_pricing( $product->get_id(), $context, 1 );
					$this->renderer->render_product_row( $product, $pricing, $context );
					$total_count++;
				}
				$html = ob_get_clean();
			} else {
				$html = '<tr><td colspan="' . absint( $this->renderer->get_table_column_count( $context ) ) . '" class="no-products">' . __( 'No products found.', 'b2b-sales-kit' ) . '</td></tr>';
			}

				wp_send_json_success( array(
					'html' => $html,
					'total' => $total_count,
					'pagination' => array(
						'current_page' => max( 1, $current_page ),
						'total_pages' => max( 1, $total_pages ),
						'total_items' => $total_items,
						'per_page' => $per_page,
					),
				) );

		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit Pricing Manager AJAX Error: ' . $e->getMessage() );
			}
			wp_send_json_error( array( 'message' => __( 'Something went wrong. Please try again.', 'b2b-sales-kit' ) ) );
		}
	}

	/**
	 * AJAX handler for updating product price.
	 */
	public function ajax_update_price() {
		check_ajax_referer( 'b2bsk_pricing_manager', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$context_type = isset( $_POST['context_type'] ) ? sanitize_text_field( $_POST['context_type'] ) : '';
		$context_id = isset( $_POST['context_id'] ) ? sanitize_text_field( $_POST['context_id'] ) : '';
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$price_type = isset( $_POST['price_type'] ) ? sanitize_text_field( $_POST['price_type'] ) : 'regular';
		$price_value = isset( $_POST['price_value'] ) ? $_POST['price_value'] : '';

		// Validate context parameters
		$context_validation = $this->validate_context_parameters( $context_type, $context_id );
		if ( is_wp_error( $context_validation ) ) {
			wp_send_json_error( array( 'message' => $context_validation->get_error_message() ) );
		}

		// Validate product ID
		$validated_product_id = $this->validate_product_id( $product_id );
		if ( is_wp_error( $validated_product_id ) ) {
			wp_send_json_error( array( 'message' => $validated_product_id->get_error_message() ) );
		}

		// Validate price value
		$validated_price = $this->validate_price_input( $price_value );
		if ( is_wp_error( $validated_price ) ) {
			wp_send_json_error( array( 'message' => $validated_price->get_error_message() ) );
		}

		// Validate price type
		$valid_price_types = array( 'regular', 'sale', 'custom' );
		if ( ! in_array( $price_type, $valid_price_types, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid price type.', 'b2b-sales-kit' ) ) );
		}

		$result = $this->update_product_price( $context_type, $context_id, $validated_product_id, $price_type, $validated_price );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => __( 'Price updated successfully.', 'b2b-sales-kit' ) ) );
	}

	/**
	 * AJAX handler for getting product details.
	 */
	public function ajax_get_product_details() {
		check_ajax_referer( 'b2bsk_pricing_manager', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$context_type = isset( $_POST['context_type'] ) ? sanitize_text_field( $_POST['context_type'] ) : '';
		$context_id = isset( $_POST['context_id'] ) ? sanitize_text_field( $_POST['context_id'] ) : '';

		if ( ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product ID.', 'b2b-sales-kit' ) ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			wp_send_json_error( array( 'message' => __( 'Product not found.', 'b2b-sales-kit' ) ) );
		}

		// Get pricing data for the context
		$context = new B2BSK_Pricing_Context( $context_type, $context_id );
		$pricing = B2BSK_Pricing_Calculator::calculate_pricing( $product_id, $context, 1 );

		// Build a cross-group comparison payload (Idea A).
		$group_pricing = $this->get_cross_group_pricing_comparison( $product_id, $product );

		$details = array(
			'id' => $product->get_id(),
			'name' => $product->get_name(),
			'sku' => $product->get_sku(),
			'image' => $product->get_image( 'thumbnail' ),
			'stock_status' => $product->get_stock_status(),
			'stock_label' => $this->renderer->get_stock_status_label( $product ),
			'regular_price_html' => wc_price( $product->get_regular_price() ),
			'sale_price_html' => $product->get_sale_price() ? wc_price( $product->get_sale_price() ) : '',
			'context_price_html' => wc_price( $pricing['final_price'] ),
			'short_description' => apply_filters( 'woocommerce_short_description', $product->get_short_description() ),
			'weight' => $product->get_weight() ? $product->get_weight() . ' ' . get_option( 'woocommerce_weight_unit' ) : '',
			'dimensions' => $product->get_dimensions( false ) ? wc_format_dimensions( $product->get_dimensions( false ) ) : '',
			'categories' => wc_get_product_category_list( $product->get_id() ),
			'attributes' => $this->get_product_attributes_html( $product ),
			'group_pricing' => $group_pricing,
		);

		wp_send_json_success( $details );
	}

	/**
	 * Get cross-group pricing comparison for a product (qty=1).
	 *
	 * @param int        $product_id Product ID.
	 * @param WC_Product $product    Product object.
	 * @return array
	 */
	private function get_cross_group_pricing_comparison( $product_id, $product ) {
		$rows = array();

		// Retail (B2C) effective price (sale-aware).
		$regular_price = (float) $product->get_regular_price( 'edit' );
		if ( $regular_price <= 0 ) {
			$regular_price = (float) $product->get_price( 'edit' );
		}
		$sale_price = get_post_meta( $product_id, '_sale_price', true );
		if ( '' === $sale_price ) {
			$sale_price = $product->get_sale_price();
		}
		$sale_price = is_numeric( $sale_price ) ? (float) $sale_price : 0.0;

		$retail_effective = $regular_price;
		$retail_source = __( 'Catalog', 'b2b-sales-kit' );
		if ( $sale_price > 0 && $sale_price < $regular_price ) {
			$retail_effective = $sale_price;
			$retail_source = __( 'Sale', 'b2b-sales-kit' );
		}

		$rows[] = array(
			'group_id' => 'b2c',
			'group_name' => __( 'Retail Customers', 'b2b-sales-kit' ),
			'price_raw' => $retail_effective,
			'price_html' => wc_price( $retail_effective ),
			'vs_retail' => '&mdash;',
			'vs_retail_raw' => null,
			'source' => $retail_source,
		);

		$groups = B2BSK_Group_Provider::get_groups_for_options( false );
		$auditor = new B2BSK_Pricing_Auditor();

		foreach ( $groups as $group_id => $group_name ) {
			$group_id = absint( $group_id );
			if ( ! $group_id ) {
				continue;
			}

			$audit = $auditor->audit_price( $product_id, $group_id, 1 );
			$final_price = isset( $audit['final_price_raw'] ) ? (float) $audit['final_price_raw'] : $retail_effective;

			$diff_percent = '';
			$diff_raw = null;
			if ( $retail_effective > 0 ) {
				$diff_raw = ( ( $final_price - $retail_effective ) / $retail_effective ) * 100;
				$diff_percent = number_format( $diff_raw, 1 ) . '%';
				if ( $diff_raw > 0.01 ) {
					$diff_percent = '+' . $diff_percent;
				}
			}

			$group_regular_override = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
			$group_sale_override = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );
			$has_manual_override = ( '' !== $group_regular_override ) || ( '' !== $group_sale_override );

			$has_dynamic_rule = false;
			if ( ! empty( $audit['steps'] ) && is_array( $audit['steps'] ) ) {
				foreach ( $audit['steps'] as $step ) {
					if ( empty( $step['rule_type'] ) ) {
						continue;
					}
					if ( in_array( $step['rule_type'], array( 'discount_percentage', 'discount_amount', 'fixed_price', 'meta_or_discount' ), true ) ) {
						$has_dynamic_rule = true;
						break;
					}
				}
			}

			if ( $has_manual_override ) {
				$source = __( 'Group Price', 'b2b-sales-kit' );
			} elseif ( $has_dynamic_rule ) {
				$source = __( 'Dynamic Rule', 'b2b-sales-kit' );
			} elseif ( $sale_price > 0 && $sale_price < $regular_price ) {
				$source = __( 'Sale', 'b2b-sales-kit' );
			} else {
				$source = __( 'Catalog', 'b2b-sales-kit' );
			}

			$rows[] = array(
				'group_id' => $group_id,
				'group_name' => $group_name,
				'price_raw' => $final_price,
				'price_html' => wc_price( $final_price ),
				'vs_retail' => $diff_percent,
				'vs_retail_raw' => $diff_raw,
				'source' => $source,
			);
		}

		return $rows;
	}

	/**
	 * Get product attributes HTML.
	 *
	 * @param WC_Product $product
	 * @return string
	 */
	private function get_product_attributes_html( $product ) {
		$attributes = $product->get_attributes();
		if ( empty( $attributes ) ) {
			return '';
		}

		ob_start();
		?>
		<table class="product-attributes">
			<?php foreach ( $attributes as $attribute ) : ?>
				<tr>
					<th><?php echo wc_attribute_label( $attribute->get_name() ); ?></th>
					<td>
						<?php
						if ( $attribute->is_taxonomy() ) {
							$values = wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) );
							echo apply_filters( 'woocommerce_attribute', wptexturize( implode( ', ', $values ) ), $attribute, $values );
						} else {
							$values = $attribute->get_options();
							echo apply_filters( 'woocommerce_attribute', wptexturize( implode( ', ', $values ) ), $attribute, $values );
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php
		return ob_get_clean();
	}

	/**
	 * AJAX handler for getting pricing audit data.
	 */
	public function ajax_get_pricing_audit() {
		check_ajax_referer( 'b2bsk_pricing_manager', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$context_type = isset( $_POST['context_type'] ) ? sanitize_text_field( $_POST['context_type'] ) : '';
		$context_id = isset( $_POST['context_id'] ) ? sanitize_text_field( $_POST['context_id'] ) : '';
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$quantity = isset( $_POST['quantity'] ) ? absint( $_POST['quantity'] ) : 1;

		if ( empty( $context_type ) || empty( $context_id ) || ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data.', 'b2b-sales-kit' ) ) );
		}

		$context = new B2BSK_Pricing_Context( $context_type, $context_id );
		$pricing = B2BSK_Pricing_Calculator::calculate_pricing( $product_id, $context, $quantity );
		$product = wc_get_product( $product_id );

		// Format audit data for the refined pricing inspector
		$audit_data = $this->format_audit_data_for_inspector( $pricing, $product, $context );

		wp_send_json_success( array( 'audit_data' => $audit_data ) );
	}

	/**
	 * Format pricing data for the pricing inspector.
	 *
	 * @param array                  $pricing Pricing calculation data.
	 * @param WC_Product             $product Product object.
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 * @return array Formatted audit data.
	 */
	private function format_audit_data_for_inspector( $pricing, $product, $context ) {
		$audit_data = array(
			'product_id' => $product->get_id(),
			'product_name' => $product->get_name(),
			'customer_id' => $context->get_id(),
			'final_price' => wc_price( $pricing['final_price'] ),
			'audit_steps' => array(),
		);

		// Convert pricing steps to the expected format
		if ( ! empty( $pricing['pricing_steps'] ) ) {
			$current_price = 0;
			foreach ( $pricing['pricing_steps'] as $index => $step ) {
				$new_price = isset( $step['raw_value'] ) ? $step['raw_value'] : ( isset( $step['value'] ) ? floatval( strip_tags( $step['value'] ) ) : 0 );
				
				// Generate adjustment text if not already provided
				$adjustment_text = $step['adjustment'] ?? null;
				if ( empty( $adjustment_text ) && $index > 0 ) {
					$adjustment_text = $this->generate_adjustment_text( $step, $current_price, $new_price );
				}
				
				$formatted_step = array(
					'name' => $step['name'] ?? __( 'Pricing Step', 'b2b-sales-kit' ),
					'source' => $step['source'] ?? __( 'Unknown Source', 'b2b-sales-kit' ),
					'price' => isset( $step['value'] ) ? $step['value'] : wc_price( $new_price ),
					'status' => $step['status'] ?? 'applied',
					'rule_type' => $step['rule_type'] ?? null,
					'adjustment' => $adjustment_text,
					'price_change' => $step['price_change'] ?? ( $new_price - $current_price ),
					'price_change_formatted' => isset( $step['price_change'] ) ? wc_price( abs( $step['price_change'] ) ) : wc_price( abs( $new_price - $current_price ) ),
				);

				// Add manual customer price detection
				if ( ! empty( $pricing['from_custom'] ) ) {
					$formatted_step['rule_type'] = 'manual_customer_price';
				} elseif ( ! empty( $pricing['from_group'] ) ) {
					$formatted_step['rule_type'] = 'manual_group_price';
				}

				$audit_data['audit_steps'][] = $formatted_step;
				$current_price = $new_price;
			}
		} else {
			// If no detailed steps, create a basic step structure
			$audit_data['audit_steps'][] = array(
				'name' => __( 'Base Price', 'b2b-sales-kit' ),
				'source' => __( 'Product Catalog', 'b2b-sales-kit' ),
				'price' => wc_price( $pricing['standard_price'] ),
				'status' => 'base',
				'rule_type' => null,
				'adjustment' => null,
				'price_change' => 0,
				'price_change_formatted' => '',
			);

			// Add final price step if different from base
			if ( abs( $pricing['final_price'] - $pricing['standard_price'] ) > 0.01 ) {
				$price_change = $pricing['final_price'] - $pricing['standard_price'];
				$step_name = __( 'Customer Price', 'b2b-sales-kit' );
				$rule_type = null;

				if ( ! empty( $pricing['from_custom'] ) ) {
					$step_name = __( 'Custom Customer Price', 'b2b-sales-kit' );
					$rule_type = 'manual_customer_price';
				} elseif ( ! empty( $pricing['from_group'] ) ) {
					$step_name = __( 'Group Price', 'b2b-sales-kit' );
					$rule_type = 'manual_group_price';
				} elseif ( ! empty( $pricing['from_rule'] ) ) {
					$step_name = __( 'Dynamic Rule Applied', 'b2b-sales-kit' );
					$rule_type = 'dynamic_rule';
				}

				$audit_data['audit_steps'][] = array(
					'name' => $step_name,
					'source' => B2BSK_Pricing_Calculator::get_pricing_source( $pricing ),
					'price' => wc_price( $pricing['final_price'] ),
					'status' => 'applied',
					'rule_type' => $rule_type,
					'adjustment' => $price_change > 0 ? '+' . wc_price( $price_change ) : '-' . wc_price( abs( $price_change ) ),
					'price_change' => $price_change,
					'price_change_formatted' => wc_price( abs( $price_change ) ),
				);
			}
		}

		// Add note if there are savings
		if ( ! empty( $pricing['has_savings'] ) ) {
			$audit_data['note'] = sprintf(
				__( 'Customer saves %s (%s%%) compared to standard pricing.', 'b2b-sales-kit' ),
				wc_price( $pricing['savings'] ),
				number_format( $pricing['savings_percentage'], 1 )
			);
		}

		return $audit_data;
	}

	/**
	 * Update product price for a context.
	 *
	 * @param string $context_type Context type.
	 * @param mixed  $context_id   Context ID.
	 * @param int    $product_id   Product ID.
	 * @param string $price_type   Price type (regular, sale).
	 * @param float  $price_value  Price value.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function update_product_price( $context_type, $context_id, $product_id, $price_type, $price_value ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new \WP_Error( 'invalid_product', __( 'Product not found.', 'b2b-sales-kit' ) );
		}

		switch ( $context_type ) {
			case 'group':
				return $this->update_group_price( $context_id, $product_id, $price_type, $price_value );

			case 'b2c':
				return $this->update_b2c_price( $product_id, $price_type, $price_value );

			case 'customer':
				return $this->update_customer_price( $context_id, $product_id, $price_type, $price_value );

			default:
				return new \WP_Error( 'invalid_context', __( 'Invalid context type.', 'b2b-sales-kit' ) );
		}
	}

	/**
	 * Update group price.
	 *
	 * @param int    $group_id    Group ID.
	 * @param int    $product_id  Product ID.
	 * @param string $price_type  Price type.
	 * @param float  $price_value Price value.
	 * @return bool
	 */
	private function update_group_price( $group_id, $product_id, $price_type, $price_value ) {
		$meta_key = '_b2bsk_group_price_' . $price_type . '_' . $group_id;
		
		if ( $price_value > 0 ) {
			update_post_meta( $product_id, $meta_key, $price_value );
		} else {
			delete_post_meta( $product_id, $meta_key );
		}

		// Clear pricing cache
		\B2BSalesKit\Core\B2BSK_Helper::clear_plugin_transients();

		return true;
	}

	/**
	 * Update B2C price.
	 *
	 * @param int    $product_id  Product ID.
	 * @param string $price_type  Price type.
	 * @param float  $price_value Price value.
	 * @return bool
	 */
	private function update_b2c_price( $product_id, $price_type, $price_value ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}

		if ( 'regular' === $price_type ) {
			$product->set_regular_price( $price_value );
		} elseif ( 'sale' === $price_type ) {
			$product->set_sale_price( $price_value > 0 ? $price_value : '' );
		}

		$product->save();

		return true;
	}

	/**
	 * Update customer price (creates pricing rule).
	 *
	 * @param int    $customer_id Customer ID.
	 * @param int    $product_id  Product ID.
	 * @param string $price_type  Price type.
	 * @param float  $price_value Price value.
	 * @return bool|WP_Error
	 */
	private function update_customer_price( $customer_id, $product_id, $price_type, $price_value ) {
		if ( 'custom' === $price_type ) {
			// Store custom price as user meta
			if ( empty( $price_value ) || '' === $price_value ) {
				// Remove custom price
				delete_user_meta( $customer_id, '_b2bsk_custom_price_' . $product_id );
			} else {
				// Set custom price
				update_user_meta( $customer_id, '_b2bsk_custom_price_' . $product_id, (float) $price_value );
			}
			
			// Clear any cached pricing data
			\B2BSalesKit\Core\B2BSK_Helper::clear_plugin_transients();
			
			return true;
		}
		
		return new \WP_Error( 'invalid_price_type', __( 'Invalid price type for customer pricing.', 'b2b-sales-kit' ) );
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook_suffix Admin page hook suffix.
	 */
	public function enqueue_assets( $hook_suffix ) {
		// Only enqueue on relevant admin pages
		$relevant_pages = array(
			'toplevel_page_b2b-sales-kit',
			'b2b-sales-kit_page_b2b-sales-kit-groups',
			'b2b-sales-kit_page_b2b-sales-kit-quickorder',
			'b2b-sales-kit_page_b2bsk-customer-management', // Customer Command Center
			'admin_page_b2b-sales-kit-group-command-center', // Group Command Center
		);

		if ( ! in_array( $hook_suffix, $relevant_pages, true ) ) {
			return;
		}

		// Enqueue JavaScript
		wp_enqueue_script(
			'b2bsk-pricing-manager',
			plugin_dir_url( __FILE__ ) . '../assets/js/pricing-manager.js',
			array( 'jquery', 'wp-util', 'jquery-ui-dialog' ),
			'1.0.0',
			true
		);

		// Enqueue CSS
		wp_enqueue_style(
			'b2bsk-pricing-manager',
			plugin_dir_url( __FILE__ ) . '../assets/css/pricing-manager.css',
			array(),
			'1.0.0'
		);

		// Enqueue jQuery UI theme for modal
		wp_enqueue_style( 'wp-jquery-ui-dialog' );

		// Localize script
		wp_localize_script( 'b2bsk-pricing-manager', 'b2bsk_pricing_manager', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'b2bsk_pricing_manager' ),
			'strings' => array(
				'loading' => __( 'Loading...', 'b2b-sales-kit' ),
				'error' => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
				'confirm_update' => __( 'Are you sure you want to update this price?', 'b2b-sales-kit' ),
				'price_updated' => __( 'Price updated successfully.', 'b2b-sales-kit' ),
				'sku'           => __( 'SKU', 'b2b-sales-kit' ),
			),
		) );
	}

	/**
	 * AJAX handler for toggling rules summary expansion.
	 */
	public function ajax_toggle_rules_summary() {
		check_ajax_referer( 'b2bsk_pricing_manager', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$context_type = isset( $_POST['context_type'] ) ? sanitize_text_field( $_POST['context_type'] ) : '';
		$context_id = isset( $_POST['context_id'] ) ? sanitize_text_field( $_POST['context_id'] ) : '';
		$expanded = isset( $_POST['expanded'] ) ? (bool) $_POST['expanded'] : false;

		if ( empty( $context_type ) || empty( $context_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data.', 'b2b-sales-kit' ) ) );
		}

		// Get fresh rules data for the expanded view
		if ( $expanded ) {
			if ( 'customer' === $context_type ) {
				$rules_data = $this->renderer->get_customer_rules_summary( $context_id );
				
				// Render the rules management section
				ob_start();
				$this->renderer->render_customer_rules_management_section( $context_id, $rules_data );
				$rules_html = ob_get_clean();
			} elseif ( in_array( $context_type, array( 'group', 'b2c' ), true ) ) {
				$group_context_id = 'b2c' === $context_type ? 'b2c' : absint( $context_id );
				$rules_data = $this->renderer->get_group_rules_summary( $group_context_id );

				ob_start();
				$this->renderer->render_group_rules_management_section( $group_context_id, $rules_data );
				$rules_html = ob_get_clean();
			} else {
				wp_send_json_error( array( 'message' => __( 'Invalid context.', 'b2b-sales-kit' ) ) );
			}

			wp_send_json_success( array(
				'rules_html' => $rules_html,
				'rules_count' => $rules_data['total_rules'],
				'expanded' => true
			) );
		} else {
			wp_send_json_success( array(
				'expanded' => false
			) );
		}
	}

	/**
	 * Generate meaningful adjustment text for pricing steps.
	 *
	 * @param array $step The pricing step data.
	 * @param float $old_price The price before this step.
	 * @param float $new_price The price after this step.
	 * @return string The adjustment text.
	 */
	private function generate_adjustment_text( $step, $old_price, $new_price ) {
		$rule_type = isset( $step['rule_type'] ) ? $step['rule_type'] : '';
		$note = isset( $step['note'] ) ? $step['note'] : '';
		
		// Manual group prices
		if ( $rule_type === 'manual_group_price' ) {
			return sprintf( __( 'Set to %s', 'b2b-sales-kit' ), wc_price( $new_price ) );
		}
		
		// Dynamic rules - extract percentage or amount from note
		if ( strpos( $note, '%' ) !== false ) {
			// Extract percentage from note like "-25% applied."
			if ( preg_match( '/(\d+(?:\.\d+)?)%/', $note, $matches ) ) {
				return '-' . $matches[1] . '%';
			}
		}
		
		// Amount-based discounts
		if ( $rule_type === 'discount_amount' || strpos( $note, 'discount applied' ) !== false ) {
			$discount = $old_price - $new_price;
			if ( $discount > 0 ) {
				return '-' . wc_price( $discount );
			}
		}
		
		// Fixed price rules
		if ( $rule_type === 'fixed_price' ) {
			return sprintf( __( 'Fixed at %s', 'b2b-sales-kit' ), wc_price( $new_price ) );
		}
		
		// Price increases
		if ( $new_price > $old_price ) {
			$increase = $new_price - $old_price;
			return '+' . wc_price( $increase );
		}
		
		// General price decreases
		if ( $new_price < $old_price ) {
			$decrease = $old_price - $new_price;
			return '-' . wc_price( $decrease );
		}
		
		// Fallback to price difference
		return wc_price( abs( $new_price - $old_price ) );
	}

	/**
	 * AJAX handler for batch saving customer prices.
	 */
	public function ajax_save_customer_prices() {
		check_ajax_referer( 'b2bsk_pricing_manager', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$products = isset( $_POST['products'] ) ? $_POST['products'] : array();

		// Validate customer ID
		$context_validation = $this->validate_context_parameters( 'customer', $customer_id );
		if ( is_wp_error( $context_validation ) ) {
			wp_send_json_error( array( 'message' => $context_validation->get_error_message() ) );
		}

		// Validate products data
		$validated_products = $this->validate_bulk_operation_data( $products );
		if ( is_wp_error( $validated_products ) ) {
			wp_send_json_error( array( 'message' => $validated_products->get_error_message() ) );
		}

		$updated_count = 0;
		$errors = array();

		foreach ( $validated_products as $product_data ) {
			$product_id = $product_data['product_id'];
			$custom_price = isset( $product_data['custom_price'] ) ? $product_data['custom_price'] : '';

			try {
				if ( '' !== $custom_price && $custom_price > 0 ) {
					// Create/update customer-specific pricing rule (similar to quickorder)
					$rule_id = $this->create_customer_pricing_rule( $customer_id, $product_id, $custom_price );
					
					if ( $rule_id ) {
						// Also store in user meta for faster access
						update_user_meta( $customer_id, '_b2bsk_custom_price_' . $product_id, $custom_price );
						$updated_count++;
					} else {
						$errors[] = sprintf( __( 'Failed to create rule for product %d', 'b2b-sales-kit' ), $product_id );
					}
				} else {
					// Remove custom pricing by deleting user meta and any existing rules
					delete_user_meta( $customer_id, '_b2bsk_custom_price_' . $product_id );
					$this->remove_customer_pricing_rule( $customer_id, $product_id );
					$updated_count++;
				}
			} catch ( Exception $e ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( 'B2B Sales Kit: Pricing manager bulk update exception: ' . $e->getMessage() );
				}
				$errors[] = sprintf( __( 'Failed to update product %d.', 'b2b-sales-kit' ), $product_id );
			}
		}

		// Clear relevant caches
		\B2BSalesKit\Core\B2BSK_Helper::clear_plugin_transients();

		if ( ! empty( $errors ) ) {
			wp_send_json_error( array( 
				'message' => sprintf( __( 'Updated %d products with %d errors.', 'b2b-sales-kit' ), $updated_count, count( $errors ) ),
				'errors' => $errors
			) );
		}

		wp_send_json_success( array(
			'message' => sprintf(
				/* translators: %d: number of products updated */
				__( 'Successfully updated %d products.', 'b2b-sales-kit' ),
				$updated_count
			),
			'updated_count' => $updated_count
		) );
	}

	/**
	 * Create customer-specific pricing rule.
	 *
	 * @param int   $customer_id Customer user ID.
	 * @param int   $product_id  Product ID.
	 * @param float $price       Custom price.
	 * @return int|false Rule post ID or false on failure.
	 */
	private function create_customer_pricing_rule( $customer_id, $product_id, $price ) {
		// Check if rule already exists
		$existing_rules = get_posts( array(
			'post_type' => 'b2bsk_price_rule',
			'meta_query' => array(
				'relation' => 'AND',
				array(
					'key' => '_b2bsk_rule_created_for_user',
					'value' => $customer_id,
					'compare' => '='
				),
				array(
					'key' => '_b2bsk_applies_to_product_id',
					'value' => $product_id,
					'compare' => '='
				),
				array(
					'key' => '_b2bsk_rule_created_via',
					'value' => 'pricing_manager',
					'compare' => '='
				)
			),
			'fields' => 'ids',
			'numberposts' => 1
		) );

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}

		$rule_title = sprintf( 
			__( 'Custom Price - %s ($%s)', 'b2b-sales-kit' ), 
			$product->get_name(), 
			$price 
		);

		if ( $existing_rules ) {
			// Update existing rule
			$rule_id = $existing_rules[0];
			$result = wp_update_post( array(
				'ID' => $rule_id,
				'post_title' => $rule_title
			) );
			if ( is_wp_error( $result ) ) {
				return false;
			}
		} else {
			// Create new rule
			$rule_id = wp_insert_post( array(
				'post_type' => 'b2bsk_price_rule',
				'post_title' => $rule_title,
				'post_status' => 'publish',
				'post_author' => get_current_user_id()
			) );
			
			if ( is_wp_error( $rule_id ) ) {
				return false;
			}
		}

		if ( ! $rule_id ) {
			return false;
		}

		// Set rule meta
		update_post_meta( $rule_id, '_b2bsk_rule_type', 'fixed_price' );
		update_post_meta( $rule_id, '_b2bsk_rule_value', $price );
		update_post_meta( $rule_id, '_b2bsk_applies_to_type', 'products' );
		update_post_meta( $rule_id, '_b2bsk_applies_to_who_type', 'users' );
		update_post_meta( $rule_id, '_b2bsk_rule_created_via', 'pricing_manager' );
		update_post_meta( $rule_id, '_b2bsk_rule_created_by', get_current_user_id() );
		update_post_meta( $rule_id, '_b2bsk_rule_created_for_user', $customer_id );
		update_post_meta( $rule_id, '_b2bsk_rule_stackable', 'no' );
		update_post_meta( $rule_id, '_b2bsk_applies_to_product_id', $product_id );
		update_post_meta( $rule_id, '_b2bsk_applies_to_user_id', $customer_id );
		update_post_meta( $rule_id, '_b2bsk_applies_to_ids', serialize( array( $product_id ) ) );
		update_post_meta( $rule_id, '_b2bsk_applies_to_who_ids', serialize( array( $customer_id ) ) );

		return $rule_id;
	}

	/**
	 * Remove customer-specific pricing rule.
	 *
	 * @param int $customer_id Customer user ID.
	 * @param int $product_id  Product ID.
	 */
	private function remove_customer_pricing_rule( $customer_id, $product_id ) {
		$existing_rules = get_posts( array(
			'post_type' => 'b2bsk_price_rule',
			'meta_query' => array(
				'relation' => 'AND',
				array(
					'key' => '_b2bsk_rule_created_for_user',
					'value' => $customer_id,
					'compare' => '='
				),
				array(
					'key' => '_b2bsk_applies_to_product_id',
					'value' => $product_id,
					'compare' => '='
				),
				array(
					'key' => '_b2bsk_rule_created_via',
					'value' => 'pricing_manager',
					'compare' => '='
				)
			),
			'fields' => 'ids',
			'numberposts' => -1
		) );

		foreach ( $existing_rules as $rule_id ) {
			wp_delete_post( $rule_id, true );
		}
	}

	/**
	 * AJAX handler for exporting pricing data.
	 */
	public function ajax_export_pricing() {
		// Verify nonce
		if ( ! wp_verify_nonce( $_GET['nonce'], 'b2bsk_pricing_manager' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}

		$context_type = isset( $_GET['context_type'] ) ? sanitize_text_field( $_GET['context_type'] ) : '';
		$context_id = isset( $_GET['context_id'] ) ? sanitize_text_field( $_GET['context_id'] ) : '';

		if ( empty( $context_type ) || empty( $context_id ) ) {
			wp_die( __( 'Invalid export parameters.', 'b2b-sales-kit' ) );
		}

		// Create pricing context
		$context = new B2BSK_Pricing_Context( $context_type, $context_id );

		// Get all products with pricing data
		$products_data = $this->get_products_for_export( $context );

		if ( empty( $products_data ) ) {
			wp_die( __( 'No products found for export.', 'b2b-sales-kit' ) );
		}

		// Generate filename
		$filename = sprintf(
			'b2bsk-pricing-%s-%s-%s.csv',
			$context_type,
			$context_id,
			date( 'Y-m-d-H-i-s' )
		);

		// Set headers for CSV download
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Open output stream
		$output = fopen( 'php://output', 'w' );

		// Write CSV headers
		$headers = array(
			'Product ID',
			'Product Name',
			'SKU',
			'Base Price',
			'Context Price',
			'Savings',
			'Pricing Source'
		);
		fputcsv( $output, $headers );

		// Write product data
		foreach ( $products_data as $product_data ) {
			fputcsv( $output, array(
				$product_data['id'],
				$product_data['name'],
				$product_data['sku'],
				$product_data['base_price'],
				$product_data['context_price'],
				$product_data['savings'],
				$product_data['pricing_source']
			) );
		}

		fclose( $output );
		exit;
	}

	/**
	 * Get products data for export.
	 *
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 * @return array Products data for export.
	 */
	private function get_products_for_export( $context ) {
		$products_data = array();

		// Get all published products
		$products = wc_get_products( array(
			'status' => 'publish',
			'limit' => -1, // Get all products
		) );

		foreach ( $products as $product ) {
			$pricing = B2BSK_Pricing_Calculator::calculate_pricing( $product->get_id(), $context );
			
			$base_price = $product->get_regular_price();
			$context_price = $pricing['final_price'] ?? $base_price;
			$savings = $base_price - $context_price;
			$pricing_source = B2BSK_Pricing_Calculator::get_pricing_source( $pricing );

			$products_data[] = array(
				'id' => $product->get_id(),
				'name' => $product->get_name(),
				'sku' => $product->get_sku() ?: 'N/A',
				'base_price' => number_format( (float) $base_price, 2 ),
				'context_price' => number_format( (float) $context_price, 2 ),
				'savings' => number_format( $savings, 2 ),
				'pricing_source' => $pricing_source ?: 'Standard'
			);
		}

		return $products_data;
	}

	/**
	 * Validate and sanitize filter inputs.
	 *
	 * @param array $filters Raw filter data.
	 * @return array Validated and sanitized filters.
	 */
	private function validate_and_sanitize_filters( $filters ) {
		$sanitized_filters = array();
		
		// Validate and sanitize status filter
		if ( isset( $filters['status'] ) ) {
			$valid_statuses = array( 'all', 'custom_pricing', 'no_custom_pricing', 'recent_orders', 'custom_only', 'no_custom', 'on_sale', 'not_on_sale' );
			$status = sanitize_text_field( $filters['status'] );
			$sanitized_filters['status'] = in_array( $status, $valid_statuses, true ) ? $status : 'all';
		}
		
		// Validate and sanitize category filter
		if ( isset( $filters['category'] ) ) {
			$category = absint( $filters['category'] );
			if ( $category > 0 && term_exists( $category, 'product_cat' ) ) {
				$sanitized_filters['category'] = $category;
			}
		}
		
		// Validate and sanitize stock filter
		if ( isset( $filters['stock'] ) ) {
			$valid_stock_statuses = array( 'instock', 'outofstock', 'onbackorder' );
			$stock = sanitize_text_field( $filters['stock'] );
			if ( in_array( $stock, $valid_stock_statuses, true ) ) {
				$sanitized_filters['stock'] = $stock;
			}
		}
		
		// Validate and sanitize search term
		if ( isset( $filters['search'] ) ) {
			$search = sanitize_text_field( trim( $filters['search'] ) );
			if ( ! empty( $search ) && strlen( $search ) >= 2 ) {
				$sanitized_filters['search'] = $search;
			}
		}
		
		// Validate pagination parameters
		if ( isset( $filters['limit'] ) ) {
			$limit = absint( $filters['limit'] );
			$sanitized_filters['limit'] = min( max( $limit, 1 ), 100 ); // Between 1 and 100
		}
		
		if ( isset( $filters['offset'] ) ) {
			$sanitized_filters['offset'] = absint( $filters['offset'] );
		}
		
		return $sanitized_filters;
	}

	/**
	 * Validate price input.
	 *
	 * @param mixed $price_value Raw price value.
	 * @return float|WP_Error Validated price or error.
	 */
	private function validate_price_input( $price_value ) {
		// Convert to float
		$price = floatval( $price_value );
		
		// Check for negative values
		if ( $price < 0 ) {
			return new \WP_Error( 'invalid_price', __( 'Price cannot be negative.', 'b2b-sales-kit' ) );
		}
		
		// Check for unreasonably high values (adjust as needed)
		if ( $price > 999999.99 ) {
			return new \WP_Error( 'invalid_price', __( 'Price is too high. Maximum allowed is $999,999.99.', 'b2b-sales-kit' ) );
		}
		
		// Check for too many decimal places
		if ( round( $price, 2 ) !== $price ) {
			$price = round( $price, 2 );
		}
		
		return $price;
	}

	/**
	 * Validate context parameters.
	 *
	 * @param string $context_type Context type.
	 * @param mixed  $context_id   Context ID.
	 * @return bool|WP_Error True if valid, error otherwise.
	 */
	private function validate_context_parameters( $context_type, $context_id ) {
		$valid_types = array( 'group', 'customer', 'b2c' );
		
		if ( ! in_array( $context_type, $valid_types, true ) ) {
			return new \WP_Error( 'invalid_context_type', __( 'Invalid context type.', 'b2b-sales-kit' ) );
		}
		
		if ( empty( $context_id ) ) {
			return new \WP_Error( 'missing_context_id', __( 'Context ID is required.', 'b2b-sales-kit' ) );
		}
		
		// Validate context ID based on type
		switch ( $context_type ) {
			case 'customer':
				$user = get_user_by( 'id', absint( $context_id ) );
				if ( ! $user ) {
					return new \WP_Error( 'invalid_customer', __( 'Customer not found.', 'b2b-sales-kit' ) );
				}
				break;
				
			case 'group':
				if ( 'b2c' !== $context_id ) {
					$group = get_post( absint( $context_id ) );
					if ( ! $group || 'b2bsk_group' !== $group->post_type ) {
						return new \WP_Error( 'invalid_group', __( 'Group not found.', 'b2b-sales-kit' ) );
					}
				}
				break;
		}
		
		return true;
	}

	/**
	 * Validate product ID.
	 *
	 * @param mixed $product_id Raw product ID.
	 * @return int|WP_Error Valid product ID or error.
	 */
	private function validate_product_id( $product_id ) {
		$product_id = absint( $product_id );
		
		if ( $product_id <= 0 ) {
			return new \WP_Error( 'invalid_product_id', __( 'Invalid product ID.', 'b2b-sales-kit' ) );
		}
		
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new \WP_Error( 'product_not_found', __( 'Product not found.', 'b2b-sales-kit' ) );
		}
		
		return $product_id;
	}

	/**
	 * Validate bulk operation data.
	 *
	 * @param array $products Products data.
	 * @return array|WP_Error Validated data or error.
	 */
	private function validate_bulk_operation_data( $products ) {
		if ( ! is_array( $products ) ) {
			return new \WP_Error( 'invalid_products_data', __( 'Products data must be an array.', 'b2b-sales-kit' ) );
		}
		
		if ( empty( $products ) ) {
			return new \WP_Error( 'no_products_selected', __( 'No products selected for bulk operation.', 'b2b-sales-kit' ) );
		}
		
		if ( count( $products ) > 100 ) {
			return new \WP_Error( 'too_many_products', __( 'Maximum 100 products can be processed at once.', 'b2b-sales-kit' ) );
		}
		
		$validated_products = array();
		foreach ( $products as $product_data ) {
			if ( ! isset( $product_data['product_id'] ) ) {
				continue;
			}
			
			$product_id = $this->validate_product_id( $product_data['product_id'] );
			if ( is_wp_error( $product_id ) ) {
				continue; // Skip invalid products
			}
			
			$validated_product = array( 'product_id' => $product_id );
			
			// Validate custom price if provided
			if ( isset( $product_data['custom_price'] ) ) {
				$price = $this->validate_price_input( $product_data['custom_price'] );
				if ( ! is_wp_error( $price ) ) {
					$validated_product['custom_price'] = $price;
				}
			}
			
			$validated_products[] = $validated_product;
		}
		
		if ( empty( $validated_products ) ) {
			return new \WP_Error( 'no_valid_products', __( 'No valid products found in the request.', 'b2b-sales-kit' ) );
		}
		
		return $validated_products;
	}
}

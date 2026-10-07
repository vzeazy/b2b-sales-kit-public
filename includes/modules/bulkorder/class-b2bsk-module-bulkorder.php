<?php
/**
 * Bulk Order Form Module
 *
 * Handles bulk ordering functionality with multiple themes.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/BulkOrder
 */

namespace B2BSalesKit\Modules\BulkOrder;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Bulk Order Module class.
 */
class B2BSK_BulkOrder_Module implements B2BSK_Module_Interface {

	/**
	 * Initialize the module.
	 */
	public function init() {
		// Register AJAX handlers.
		add_action( 'wp_ajax_b2b_sales_kit_bulkorder_search_products', array( $this, 'ajax_search_products' ) );
		add_action( 'wp_ajax_nopriv_b2b_sales_kit_bulkorder_search_products', array( $this, 'ajax_search_products' ) );
		add_action( 'wp_ajax_b2b_sales_kit_bulkorder_get_product_details', array( $this, 'ajax_get_product_details' ) );
		add_action( 'wp_ajax_nopriv_b2b_sales_kit_bulkorder_get_product_details', array( $this, 'ajax_get_product_details' ) );
		add_action( 'wp_ajax_b2b_sales_kit_bulkorder_add_to_cart', array( $this, 'ajax_add_to_cart' ) );
		add_action( 'wp_ajax_nopriv_b2b_sales_kit_bulkorder_add_to_cart', array( $this, 'ajax_add_to_cart' ) );
		
		// Enqueue scripts.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Enqueue scripts and styles.
	 */
	public function enqueue_scripts() {
		wp_enqueue_script(
			'b2bsk-bulkorder',
			B2B_SALES_KIT_URL . 'assets/js/bulkorder.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_localize_script(
			'b2bsk-bulkorder',
			'b2bsk_bulkorder',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_bulkorder' ),
				'strings'  => array(
					'adding_to_cart' => __( 'Adding to cart...', 'b2b-sales-kit' ),
					'added_to_cart'  => __( 'Added to cart!', 'b2b-sales-kit' ),
					'error'          => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
					'no_products'    => __( 'No products found.', 'b2b-sales-kit' ),
				),
			)
		);

		wp_enqueue_style(
			'b2bsk-bulkorder',
			B2B_SALES_KIT_URL . 'assets/css/bulkorder.css',
			array(),
			B2B_SALES_KIT_VERSION
		);
	}

	/**
	 * Render shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered content.
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'theme'        => 'classic',
			'category'     => '',
			'tag'          => '',
			'sku'          => 'yes',
			'multiselect'  => 'no',
			'stock'        => 'yes',
			'sortby'       => 'atoz',
			'exclude'      => '',
			'product_list' => '',
			'attributes'   => '',
			'instock'      => 'all',
		), $atts, 'b2bsk_bulkorder' );

		switch ( $atts['theme'] ) {
			case 'indigo':
				return $this->render_indigo_theme( $atts );
			case 'cream':
				return $this->render_cream_theme( $atts );
			default:
				return $this->render_classic_theme( $atts );
		}
	}

	/**
	 * Render classic theme.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered content.
	 */
	private function render_classic_theme( $atts ) {
		ob_start();
		?>
		<div class="b2bsk-bulkorder classic-theme" data-theme="classic">
			<div class="bulkorder-header">
				<h3><?php esc_html_e( 'Bulk Order Form', 'b2b-sales-kit' ); ?></h3>
			</div>
			
			<div class="bulkorder-rows">
				<div class="bulkorder-row-header">
					<div class="col-product"><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></div>
					<div class="col-quantity"><?php esc_html_e( 'Quantity', 'b2b-sales-kit' ); ?></div>
					<div class="col-subtotal"><?php esc_html_e( 'Subtotal', 'b2b-sales-kit' ); ?></div>
					<div class="col-actions"></div>
				</div>
				
				<div class="bulkorder-row" data-row="1">
					<div class="col-product">
						<select class="product-search" data-placeholder="<?php esc_attr_e( 'Search for a product...', 'b2b-sales-kit' ); ?>">
							<option value=""><?php esc_html_e( 'Select a product...', 'b2b-sales-kit' ); ?></option>
						</select>
					</div>
					<div class="col-quantity">
						<input type="number" class="quantity-input" min="1" value="1" />
					</div>
					<div class="col-subtotal">
						<span class="subtotal-display">-</span>
					</div>
					<div class="col-actions">
						<button type="button" class="remove-row button-secondary"><?php esc_html_e( 'Remove', 'b2b-sales-kit' ); ?></button>
					</div>
				</div>
			</div>
			
			<div class="bulkorder-actions">
				<button type="button" class="add-new-row button"><?php esc_html_e( 'Add New Line', 'b2b-sales-kit' ); ?></button>
				<button type="button" class="add-to-cart button-primary"><?php esc_html_e( 'Add to Cart', 'b2b-sales-kit' ); ?></button>
				<?php if ( $this->is_purchase_lists_enabled() ) : ?>
				<button type="button" class="save-as-list button"><?php esc_html_e( 'Save as Purchase List', 'b2b-sales-kit' ); ?></button>
				<?php endif; ?>
			</div>
			
			<div class="bulkorder-total">
				<strong><?php esc_html_e( 'Total:', 'b2b-sales-kit' ); ?> <span class="total-display">$0.00</span></strong>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render indigo theme.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered content.
	 */
	private function render_indigo_theme( $atts ) {
		ob_start();
		?>
		<div class="b2bsk-bulkorder indigo-theme" data-theme="indigo">
			<div class="bulkorder-header">
				<h3><?php esc_html_e( 'Bulk Order', 'b2b-sales-kit' ); ?></h3>
				<div class="search-bar">
					<input type="text" class="product-search-input" placeholder="<?php esc_attr_e( 'Search products...', 'b2b-sales-kit' ); ?>" />
					<button type="button" class="search-button"><?php esc_html_e( 'Search', 'b2b-sales-kit' ); ?></button>
				</div>
			</div>
			
			<div class="products-listing" data-atts="<?php echo esc_attr( json_encode( $atts ) ); ?>">
				<div class="loading"><?php esc_html_e( 'Loading products...', 'b2b-sales-kit' ); ?></div>
			</div>
			
			<div class="bulkorder-summary" style="display: none;">
				<div class="cart-items"></div>
				<div class="cart-actions">
					<button type="button" class="add-all-to-cart button-primary"><?php esc_html_e( 'Add All to Cart', 'b2b-sales-kit' ); ?></button>
					<div class="cart-total"><strong><?php esc_html_e( 'Total:', 'b2b-sales-kit' ); ?> <span class="total-display">$0.00</span></strong></div>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render cream theme.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered content.
	 */
	private function render_cream_theme( $atts ) {
		ob_start();
		?>
		<div class="b2bsk-bulkorder cream-theme" data-theme="cream">
			<div class="bulkorder-header">
				<h3><?php esc_html_e( 'Product Selection', 'b2b-sales-kit' ); ?></h3>
			</div>
			
			<div class="bulkorder-filters">
				<div class="filter-group">
					<label><?php esc_html_e( 'Sort by:', 'b2b-sales-kit' ); ?></label>
					<select class="sort-filter">
						<option value="atoz"><?php esc_html_e( 'Name: A to Z', 'b2b-sales-kit' ); ?></option>
						<option value="ztoa"><?php esc_html_e( 'Name: Z to A', 'b2b-sales-kit' ); ?></option>
						<option value="latest"><?php esc_html_e( 'Latest', 'b2b-sales-kit' ); ?></option>
						<option value="bestselling"><?php esc_html_e( 'Best Selling', 'b2b-sales-kit' ); ?></option>
					</select>
				</div>
				
				<div class="filter-group">
					<label><?php esc_html_e( 'Search:', 'b2b-sales-kit' ); ?></label>
					<input type="text" class="search-filter" placeholder="<?php esc_attr_e( 'Search products...', 'b2b-sales-kit' ); ?>" />
				</div>
				
				<?php if ( 'yes' === $atts['multiselect'] ) : ?>
				<div class="filter-group">
					<button type="button" class="add-selected-to-cart button-primary"><?php esc_html_e( 'Add Selected to Cart', 'b2b-sales-kit' ); ?></button>
				</div>
				<?php endif; ?>
			</div>
			
			<div class="products-listing" data-atts="<?php echo esc_attr( json_encode( $atts ) ); ?>">
				<div class="loading"><?php esc_html_e( 'Loading products...', 'b2b-sales-kit' ); ?></div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * AJAX handler for product search.
	 */
	public function ajax_search_products() {
		// Verify nonce.
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_bulkorder' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		$search_term = sanitize_text_field( $_POST['search'] ?? '' );
		$category = sanitize_text_field( $_POST['category'] ?? '' );
		$tag = sanitize_text_field( $_POST['tag'] ?? '' );
		$product_list = sanitize_text_field( $_POST['product_list'] ?? '' );
		$instock = sanitize_text_field( $_POST['instock'] ?? 'all' );
		$sortby = sanitize_text_field( $_POST['sortby'] ?? 'atoz' );

		$args = array(
			'post_type'      => 'product',
			'posts_per_page' => 50,
			'post_status'    => 'publish',
			'tax_query'      => array(
				'relation' => 'AND',
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => array( 'exclude-from-catalog' ),
					'operator' => 'NOT IN',
				),
			),
		);

		// Add search term.
		if ( ! empty( $search_term ) ) {
			$args['s'] = $search_term;
		}

		// Add category filter.
		if ( ! empty( $category ) && 'all' !== $category ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => explode( ',', $category ),
			);
		}

		// Add tag filter.
		if ( ! empty( $tag ) && 'all' !== $tag ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'product_tag',
				'field'    => 'term_id',
				'terms'    => explode( ',', $tag ),
			);
		}

		// Add sorting.
		switch ( $sortby ) {
			case 'ztoa':
				$args['orderby'] = 'title';
				$args['order'] = 'DESC';
				break;
			case 'latest':
				$args['orderby'] = 'date';
				$args['order'] = 'DESC';
				break;
			default:
				$args['orderby'] = 'title';
				$args['order'] = 'ASC';
				break;
		}

		$products = get_posts( $args );
		$results = array();

		foreach ( $products as $product_post ) {
			$product = wc_get_product( $product_post->ID );
			if ( ! $product ) {
				continue;
			}

			// Check visibility.
			if ( ! b2bsk()->get_core()->get_helper()->is_product_visible_to_user( $product->get_id() ) ) {
				continue;
			}

			$results[] = array(
				'id'            => $product->get_id(),
				'name'          => $product->get_name(),
				'sku'           => $product->get_sku(),
				'price'         => $product->get_price(),
				'price_html'    => $product->get_price_html(),
				'image_url'     => wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ),
				'stock_status'  => $product->get_stock_status(),
				'stock_quantity' => $product->get_stock_quantity(),
				'permalink'     => get_permalink( $product->get_id() ),
			);
		}

		wp_send_json_success( $results );
	}

	/**
	 * AJAX handler for getting product details.
	 */
	public function ajax_get_product_details() {
		// Verify nonce.
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_bulkorder' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		$product_id = absint( $_POST['product_id'] ?? 0 );
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			wp_send_json_error( __( 'Product not found.', 'b2b-sales-kit' ) );
		}

		// Get tiered pricing if available.
		$user_id = get_current_user_id();
		$group_id = b2bsk()->get_core()->get_helper()->get_user_group( $user_id );
		$tiered_pricing = array();

		if ( $group_id ) {
			$group_tiered = get_post_meta( $product_id, '_b2bsk_group_tiered_' . $group_id, true );
			if ( is_array( $group_tiered ) ) {
				$tiered_pricing = $group_tiered;
			}
		} else {
			$b2c_tiered = get_post_meta( $product_id, '_b2bsk_b2c_tiered', true );
			if ( is_array( $b2c_tiered ) ) {
				$tiered_pricing = $b2c_tiered;
			}
		}

		$response = array(
			'id'             => $product->get_id(),
			'name'           => $product->get_name(),
			'price'          => $product->get_price(),
			'price_html'     => $product->get_price_html(),
			'tiered_pricing' => $tiered_pricing,
			'min_quantity'   => $product->get_min_purchase_quantity(),
			'max_quantity'   => $product->get_max_purchase_quantity(),
		);

		wp_send_json_success( $response );
	}

	/**
	 * AJAX handler for adding multiple items to cart.
	 */
	public function ajax_add_to_cart() {
		// Verify nonce.
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_bulkorder' ) ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		$items = $_POST['items'] ?? array();
		$added_count = 0;
		$errors = array();

		foreach ( $items as $item ) {
			$product_id = absint( $item['product_id'] ?? 0 );
			$quantity = absint( $item['quantity'] ?? 1 );
			$variation_id = absint( $item['variation_id'] ?? 0 );

			if ( ! $product_id || $quantity <= 0 ) {
				continue;
			}

			$added = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id );
			
			if ( $added ) {
				$added_count++;
			} else {
				$product = wc_get_product( $product_id );
				$errors[] = sprintf( __( 'Could not add %s to cart.', 'b2b-sales-kit' ), $product ? $product->get_name() : '#' . $product_id );
			}
		}

		if ( $added_count > 0 ) {
			wp_send_json_success( array(
				'message'     => sprintf( _n( '%d item added to cart.', '%d items added to cart.', $added_count, 'b2b-sales-kit' ), $added_count ),
				'added_count' => $added_count,
				'errors'      => $errors,
				'cart_url'    => wc_get_cart_url(),
			) );
		} else {
			wp_send_json_error( array(
				'message' => __( 'No items were added to cart.', 'b2b-sales-kit' ),
				'errors'  => $errors,
			) );
		}
	}

	/**
	 * Check if purchase lists module is enabled.
	 *
	 * @return bool
	 */
	private function is_purchase_lists_enabled() {
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			return false;
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			return false;
		}

		return $module_manager->is_module_active( 'purchaselists' );
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Bulk Order Form', 'b2b-sales-kit' );
	}

	/**
	 * Get the version of the module.
	 *
	 * @return string The version number.
	 */
	public function get_version() {
		return '1.0.0';
	}

	/**
	 * Get the dependencies of this module.
	 *
	 * @return array Array of module IDs that this module depends on.
	 */
	public function get_dependencies() {
		return array(); // No hard dependencies
	}

	/**
	 * Module activation hook.
	 *
	 * This method is called when the module is activated.
	 */
	public function activate() {
		// No specific activation tasks needed
		update_option( 'b2b_sales_kit_bulkorder_version', $this->get_version() );
	}

	/**
	 * Module deactivation hook.
	 *
	 * This method is called when the module is deactivated.
	 */
	public function deactivate() {
		// Clear related transients
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}
	}
}

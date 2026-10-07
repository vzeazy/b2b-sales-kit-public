<?php
/**
 * Purchase Lists Module
 *
 * Handles purchase list functionality for B2B customers.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/PurchaseLists
 */

namespace B2BSalesKit\Modules\PurchaseLists;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Purchase Lists Module class.
 */
class B2BSK_PurchaseLists_Module implements B2BSK_Module_Interface {

	/**
	 * Purchase Lists settings cache.
	 *
	 * @var array
	 */
	private $settings = null;

	/**
	 * Initialize the module.
	 */
	public function init() {
		// Register CPT.
		add_action( 'init', array( $this, 'register_cpt' ) );
		
		// Register URL rewrite rules for cart links.
		add_action( 'init', array( $this, 'add_cart_link_rewrite_rules' ) );
		
		// Handle cart link requests.
		add_action( 'template_redirect', array( $this, 'handle_cart_link_request' ) );
		
		// Register My Account endpoints.
		add_action( 'init', array( $this, 'add_endpoints' ) );
		
		// Add My Account menu items.
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_menu_items' ) );
		
		// Handle endpoint content.
		add_action( 'woocommerce_account_purchase-lists_endpoint', array( $this, 'purchase_lists_content' ) );
		add_action( 'woocommerce_account_purchase-list_endpoint', array( $this, 'purchase_list_content' ) );
		
		// Register AJAX handlers.
		add_action( 'wp_ajax_b2b_sales_kit_save_purchase_list', array( $this, 'ajax_save_purchase_list' ) );
		add_action( 'wp_ajax_b2b_sales_kit_delete_purchase_list', array( $this, 'ajax_delete_purchase_list' ) );
		add_action( 'wp_ajax_b2b_sales_kit_add_list_to_cart', array( $this, 'ajax_add_list_to_cart' ) );
		add_action( 'wp_ajax_b2b_sales_kit_download_purchase_list_csv', array( $this, 'ajax_download_csv' ) );
		add_action( 'wp_ajax_b2b_sales_kit_get_purchase_list_items', array( $this, 'ajax_get_purchase_list_items' ) );
		add_action( 'wp_ajax_b2b_sales_kit_load_purchase_list', array( $this, 'ajax_load_purchase_list' ) );
		add_action( 'wp_ajax_b2b_sales_kit_update_purchase_list_name', array( $this, 'ajax_update_purchase_list_name' ) );
		add_action( 'wp_ajax_b2b_sales_kit_get_customer_purchase_lists', array( $this, 'ajax_get_customer_purchase_lists' ) );
		
		// Add cart save button based on position setting.
		$this->register_cart_button_hooks();
		
		// Enqueue scripts.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		
		// Dashboard integration
		add_action( 'b2bsk_dashboard_sidebar_actions', array( $this, 'render_purchase_lists_button' ), 20 );
		
		// B2B Portal integration
		add_action( 'b2bsk_portal_purchase_lists_content', array( $this, 'render_portal_content' ) );
	}

	/**
	 * Register Custom Post Type.
	 */
	public function register_cpt() {
		register_post_type( 'b2bsk_plist', array(
			'labels' => array(
				'name'          => _x( 'Purchase Lists', 'post type general name', 'b2b-sales-kit' ),
				'singular_name' => _x( 'Purchase List', 'post type singular name', 'b2b-sales-kit' ),
			),
			'public'        => false,
			'show_ui'       => false,
			'supports'      => array( 'title', 'author' ),
			'capability_type' => 'post',
		) );
	}

	/**
	 * Add My Account endpoints.
	 */
	public function add_endpoints() {
		add_rewrite_endpoint( 'purchase-lists', EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( 'purchase-list', EP_ROOT | EP_PAGES );
	}

	/**
	 * Add menu items to My Account.
	 *
	 * @param array $items Menu items.
	 * @return array Modified menu items.
	 */
	public function add_menu_items( $items ) {
		// Only show to users who can use purchase lists.
		if ( $this->can_user_use_purchase_lists() ) {
			$menu_text = $this->get_settings( 'menu_item_text' );
			$items['purchase-lists'] = $menu_text;
		}
		return $items;
	}

	/**
	 * Enqueue scripts and styles.
	 */
	public function enqueue_scripts() {
		if ( is_account_page() || is_cart() ) {
			wp_enqueue_script(
				'b2bsk-purchase-lists',
				plugin_dir_url( __FILE__ ) . 'assets/purchase-lists.js',
				array( 'jquery' ),
				'1.0.0',
				true
			);

			wp_localize_script(
				'b2bsk-purchase-lists',
				'b2bsk_purchase_lists',
				array(
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'nonce'    => wp_create_nonce( 'b2bsk_purchase_lists' ),
					'settings' => array(
						'auto_name_lists'         => $this->get_settings( 'auto_name_lists' ),
						'clear_cart_after_save'   => $this->get_settings( 'clear_cart_after_save' ),
						'auto_redirect_after_save' => $this->get_settings( 'auto_redirect_after_save' ),
						'add_to_cart_behavior'    => $this->get_settings( 'add_to_cart_behavior' ),
						'enable_csv_export'       => $this->get_settings( 'enable_csv_export' ),
					),
					'strings'  => array(
						'saving'           => __( 'Saving...', 'b2b-sales-kit' ),
						'saved'            => __( 'List saved!', 'b2b-sales-kit' ),
						'adding_to_cart'   => __( 'Adding to cart...', 'b2b-sales-kit' ),
						'added_to_cart'    => __( 'Added to cart!', 'b2b-sales-kit' ),
						'error'            => __( 'An error occurred. Please try again.', 'b2b-sales-kit' ),
						'confirm_delete'   => __( 'Are you sure you want to delete this list?', 'b2b-sales-kit' ),
						'list_name_prompt' => __( 'Enter a name for your purchase list:', 'b2b-sales-kit' ),
						'clear_cart_confirm' => __( 'Cart saved! Clear your cart now?', 'b2b-sales-kit' ),
						'csv_not_enabled'  => __( 'CSV export is not enabled.', 'b2b-sales-kit' ),
						'replace_cart_confirm' => __( 'Replace current cart contents with this list?', 'b2b-sales-kit' ),
					),
				)
			);

			// Enqueue shared styles first
			wp_enqueue_style(
				'b2bsk-my-account-shared',
				B2B_SALES_KIT_URL . 'assets/css/my-account-shared.css',
				array(),
				B2B_SALES_KIT_VERSION
			);

			// Enqueue unified design system
			wp_enqueue_style(
				'b2bsk-shared-design-system',
				B2B_SALES_KIT_URL . 'assets/css/shared-design-system.css',
				array( 'b2bsk-my-account-shared' ),
				B2B_SALES_KIT_VERSION
			);
			
			// Enqueue minimal module-specific styles
			wp_enqueue_style(
				'b2bsk-purchase-lists',
				plugin_dir_url( __FILE__ ) . 'assets/purchase-lists.css',
				array( 'b2bsk-shared-design-system' ),
				'1.0.0'
			);
		}
	}

	/**
	 * Render shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Rendered content.
	 */
	public function render_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'list_id' => '',
			'user_id' => get_current_user_id(),
		), $atts, 'b2bsk_purchaselists' );

		if ( ! empty( $atts['list_id'] ) ) {
			return $this->render_single_list( $atts['list_id'] );
		}

		return $this->render_user_lists( $atts['user_id'] );
	}

	/**
	 * Render user's purchase lists.
	 *
	 * @param int $user_id User ID.
	 * @return string Rendered content.
	 */
	private function render_user_lists( $user_id ) {
		$lists = $this->get_user_lists( $user_id );

		ob_start();
		?>
		<div class="b2bsk-purchase-lists b2bsk-ordering-suite-container">
			<?php if ( empty( $lists ) ) : ?>
				<?php
				\B2BSalesKit\Core\B2BSK_Template_Helpers::render_empty_state( array(
					'icon'        => 'package',
					'title'       => __( 'No Purchase Lists', 'b2b-sales-kit' ),
					'description' => __( 'You have no purchase lists yet. Create your first list to get started.', 'b2b-sales-kit' ),
				) );
				?>
			<?php else : ?>
				<div class="purchase-lists-grid">
					<div class="purchase-lists-header">
						<div class="count-text">
							<?php printf( _n( '%d purchase list', '%d purchase lists', count( $lists ), 'b2b-sales-kit' ), count( $lists ) ); ?>
						</div>
					</div>
					
					<!-- Unified B2B Table View -->
					<div class="b2bsk-table-container purchase-lists-table-container">
						<table class="b2bsk-table b2bsk-table--striped purchase-lists-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'List Name', 'b2b-sales-kit' ); ?></th>
									<th><?php esc_html_e( 'Items', 'b2b-sales-kit' ); ?></th>
									<th><?php esc_html_e( 'Created', 'b2b-sales-kit' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $lists as $list ) : ?>
									<?php $items = $this->get_list_items( $list->ID ); ?>
									<tr data-list-id="<?php echo esc_attr( $list->ID ); ?>">
										<td>
											<div class="b2bsk-product-info">
												<div class="b2bsk-product-name">
													<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'purchase-list' ) . $list->ID . '/' ); ?>">
														<?php echo esc_html( $list->post_title ); ?>
													</a>
												</div>
											</div>
										</td>
										<td>
											<span class="b2bsk-badge b2bsk-badge--secondary"><?php echo esc_html( count( $items ) ); ?></span>
										</td>
										<td>
											<div class="b2bsk-text-muted b2bsk-text-sm">
												<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $list->post_date ) ) ); ?>
											</div>
										</td>
										<td>
											<div class="b2bsk-flex b2bsk-items-center b2bsk-gap-8">
												<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'purchase-list' ) . $list->ID . '/' ); ?>" 
												   class="b2bsk-btn b2bsk-btn--secondary b2bsk-btn--small"
												   aria-label="<?php echo esc_attr( sprintf( __( 'View %s list', 'b2b-sales-kit' ), $list->post_title ) ); ?>">
													<?php esc_html_e( 'View', 'b2b-sales-kit' ); ?>
												</a>
												<button type="button" 
														class="b2bsk-btn b2bsk-btn--primary b2bsk-btn--small add-list-to-cart" 
														data-list-id="<?php echo esc_attr( $list->ID ); ?>"
														aria-label="<?php echo esc_attr( sprintf( __( 'Add %s to cart', 'b2b-sales-kit' ), $list->post_title ) ); ?>">
													<?php echo \B2BSalesKit\Core\B2BSK_Template_Helpers::get_cart_plus_icon(); ?>
												</button>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					
					<!-- Mobile Card Layout (responsive) -->
					<div class="b2bsk-mobile-cards purchase-lists-mobile-cards">
						<?php foreach ( $lists as $list ) : ?>
							<?php $items = $this->get_list_items( $list->ID ); ?>
							<div class="b2bsk-card b2bsk-mobile-card" data-list-id="<?php echo esc_attr( $list->ID ); ?>">
								<div class="b2bsk-card-header">
									<div class="b2bsk-card-title">
										<h4>
											<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'purchase-list' ) . $list->ID . '/' ); ?>">
												<?php echo esc_html( $list->post_title ); ?>
											</a>
										</h4>
										<div class="b2bsk-text-muted b2bsk-text-sm">
											<?php printf( _n( '%d item', '%d items', count( $items ), 'b2b-sales-kit' ), count( $items ) ); ?>
											&middot;
											<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $list->post_date ) ) ); ?>
										</div>
									</div>
								</div>
								
								<div class="b2bsk-card-content">
									<div class="b2bsk-flex b2bsk-items-center b2bsk-gap-8">
										<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'purchase-list' ) . $list->ID . '/' ); ?>" 
										   class="b2bsk-btn b2bsk-btn--secondary b2bsk-btn--small"
										   aria-label="<?php echo esc_attr( sprintf( __( 'View %s list', 'b2b-sales-kit' ), $list->post_title ) ); ?>">
											<?php esc_html_e( 'View', 'b2b-sales-kit' ); ?>
										</a>
										<button type="button" 
												class="b2bsk-btn b2bsk-btn--primary b2bsk-btn--small add-list-to-cart" 
												data-list-id="<?php echo esc_attr( $list->ID ); ?>"
												aria-label="<?php echo esc_attr( sprintf( __( 'Add %s to cart', 'b2b-sales-kit' ), $list->post_title ) ); ?>">
											<?php echo \B2BSalesKit\Core\B2BSK_Template_Helpers::get_cart_plus_icon(); ?>
										</button>
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
			
			<div class="purchase-lists-actions">
				<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>" class="b2bsk-btn b2bsk-btn--primary"><?php esc_html_e( 'Create New List', 'b2b-sales-kit' ); ?></a>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render single purchase list.
	 *
	 * @param int $list_id List ID.
	 * @return string Rendered content.
	 */
	private function render_single_list( $list_id ) {
		$list = get_post( $list_id );
		
		if ( ! $list || 'b2bsk_plist' !== $list->post_type ) {
			return '<p>' . esc_html__( 'Purchase list not found.', 'b2b-sales-kit' ) . '</p>';
		}

		// Check ownership.
		if ( $list->post_author != get_current_user_id() ) {
			return '<p>' . esc_html__( 'You do not have permission to view this list.', 'b2b-sales-kit' ) . '</p>';
		}

		$items = $this->get_list_items( $list_id );

		ob_start();
		?>
		<div class="b2bsk-purchase-list-single b2bsk-ordering-suite-container">
			<h3><?php echo esc_html( $list->post_title ); ?></h3>
			
			<?php if ( empty( $items ) ) : ?>
				<?php
				\B2BSalesKit\Core\B2BSK_Template_Helpers::render_empty_state( array(
					'icon'        => 'package',
					'title'       => __( 'Empty List', 'b2b-sales-kit' ),
					'description' => __( 'This list is empty. Add products from the shop to build your list.', 'b2b-sales-kit' ),
				) );
				?>
			<?php else : ?>
				<div class="purchase-list-items-grid">
					<div class="purchase-list-items-header">
						<div class="count-text">
							<?php printf( _n( '%d product in list', '%d products in list', count( $items ), 'b2b-sales-kit' ), count( $items ) ); ?>
						</div>
					</div>
					
					<!-- Unified B2B Table View -->
					<div class="b2bsk-table-container purchase-list-items-container">
					<table class="b2bsk-table b2bsk-table--striped purchase-list-items">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
								<th><?php esc_html_e( 'SKU', 'b2b-sales-kit' ); ?></th>
								<th><?php esc_html_e( 'Quantity', 'b2b-sales-kit' ); ?></th>
								<th><?php esc_html_e( 'Price', 'b2b-sales-kit' ); ?></th>
								<th><?php esc_html_e( 'Subtotal', 'b2b-sales-kit' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $items as $item ) : ?>
								<?php $product = wc_get_product( $item['product_id'] ); ?>
								<?php if ( $product ) : ?>
								<tr data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>">
									<td>
										<div class="b2bsk-product-info">
											<div class="b2bsk-product-name"><?php echo esc_html( $product->get_name() ); ?></div>
										</div>
									</td>
									<td>
										<?php if ( $product->get_sku() ) : ?>
											<span class="b2bsk-sku"><?php echo esc_html( $product->get_sku() ); ?></span>
										<?php else : ?>
											<span class="b2bsk-text-muted">-</span>
										<?php endif; ?>
									</td>
									<td>
										<input type="number" 
											   class="b2bsk-quantity-input quantity-input" 
											   value="<?php echo esc_attr( $item['quantity'] ); ?>" 
											   min="1" 
											   data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>" />
									</td>
									<td>
										<div class="b2bsk-price"><?php echo wp_kses_post( $product->get_price_html() ); ?></div>
									</td>
									<td>
										<div class="b2bsk-price subtotal"><?php echo wp_kses_post( wc_price( $product->get_price() * $item['quantity'] ) ); ?></div>
									</td>
									<td>
										<button type="button" 
												class="b2bsk-btn b2bsk-btn--primary b2bsk-btn--small add-item-to-cart" 
												data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>"
												aria-label="<?php echo esc_attr( sprintf( __( 'Add %s to cart', 'b2b-sales-kit' ), $product->get_name() ) ); ?>">
											<?php echo \B2BSalesKit\Core\B2BSK_Template_Helpers::get_cart_plus_icon(); ?>
										</button>
									</td>
								</tr>
								<?php endif; ?>
							<?php endforeach; ?>
						</tbody>
					</table>
					</div>
					
					<!-- Mobile Card Layout (responsive) -->
					<div class="b2bsk-mobile-cards purchase-list-items-mobile-cards">
						<?php foreach ( $items as $item ) : ?>
							<?php $product = wc_get_product( $item['product_id'] ); ?>
							<?php if ( $product ) : ?>
							<div class="b2bsk-card b2bsk-mobile-card" data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>">
								<div class="b2bsk-card-header">
									<div class="b2bsk-card-title">
										<h4><?php echo esc_html( $product->get_name() ); ?></h4>
										<?php if ( $product->get_sku() ) : ?>
											<div class="b2bsk-sku"><?php echo esc_html( $product->get_sku() ); ?></div>
										<?php endif; ?>
									</div>
									<div class="b2bsk-price">
										<?php echo wp_kses_post( $product->get_price_html() ); ?>
									</div>
								</div>
								
								<div class="b2bsk-card-content">
									<div class="b2bsk-flex b2bsk-items-center b2bsk-gap-8">
										<label class="b2bsk-label"><?php esc_html_e( 'Qty:', 'b2b-sales-kit' ); ?></label>
										<input type="number" 
											   class="b2bsk-quantity-input quantity-input" 
											   value="<?php echo esc_attr( $item['quantity'] ); ?>" 
											   min="1" 
											   data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>" />
										<span class="b2bsk-text-muted b2bsk-text-sm"><?php printf( esc_html__( 'Subtotal: %s', 'b2b-sales-kit' ), wc_price( $product->get_price() * $item['quantity'] ) ); ?></span>
										<button type="button" 
												class="b2bsk-btn b2bsk-btn--primary b2bsk-btn--small add-item-to-cart" 
												data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>"
												aria-label="<?php echo esc_attr( sprintf( __( 'Add %s to cart', 'b2b-sales-kit' ), $product->get_name() ) ); ?>">
											<?php echo \B2BSalesKit\Core\B2BSK_Template_Helpers::get_cart_plus_icon(); ?>
										</button>
									</div>
								</div>
							</div>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
			
			<div class="purchase-list-actions">
				<div class="b2bsk-flex b2bsk-items-center b2bsk-gap-8">
					<button type="button" class="b2bsk-btn b2bsk-btn--secondary update-list" data-list-id="<?php echo esc_attr( $list_id ); ?>"><?php esc_html_e( 'Update List', 'b2b-sales-kit' ); ?></button>
					<button type="button" class="b2bsk-btn b2bsk-btn--primary add-all-to-cart" data-list-id="<?php echo esc_attr( $list_id ); ?>">
						<?php echo \B2BSalesKit\Core\B2BSK_Template_Helpers::get_cart_plus_icon(); ?>
						<?php esc_html_e( 'Add All to Cart', 'b2b-sales-kit' ); ?>
					</button>
					<button type="button" class="b2bsk-btn b2bsk-btn--danger delete-list" data-list-id="<?php echo esc_attr( $list_id ); ?>"><?php esc_html_e( 'Delete List', 'b2b-sales-kit' ); ?></button>
					<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'purchase-lists' ) ); ?>" class="b2bsk-btn b2bsk-btn--secondary"><?php esc_html_e( 'Back to Lists', 'b2b-sales-kit' ); ?></a>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Purchase lists content for My Account.
	 */
	public function purchase_lists_content() {
		echo $this->render_user_lists( get_current_user_id() );
	}

	/**
	 * Purchase list content for My Account.
	 *
	 * @param string $list_id List ID from URL.
	 */
	public function purchase_list_content( $list_id ) {
		echo $this->render_single_list( absint( $list_id ) );
	}

	/**
	 * Get user's purchase lists.
	 *
	 * @param int $user_id User ID.
	 * @return array Purchase lists.
	 */
	private function get_user_lists( $user_id ) {
		return get_posts( array(
			'post_type'      => 'b2bsk_plist',
			'author'         => $user_id,
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
	}

	/**
	 * Get list items.
	 *
	 * @param int $list_id List ID.
	 * @return array List items.
	 */
	private function get_list_items( $list_id ) {
		$items = get_post_meta( $list_id, '_b2bsk_list_items', true );
		return is_array( $items ) ? $items : array();
	}

	/**
	 * Register cart button hooks based on position setting.
	 */
	private function register_cart_button_hooks() {
		$position = $this->get_settings( 'save_button_position' );
		
		switch ( $position ) {
			case 'after_cart_table':
				add_action( 'woocommerce_after_cart_table', array( $this, 'add_save_cart_button' ) );
				break;
			case 'before_checkout':
				add_action( 'woocommerce_proceed_to_checkout', array( $this, 'add_save_cart_button' ) );
				break;
			case 'cart_actions':
			default:
				add_action( 'woocommerce_cart_actions', array( $this, 'add_save_cart_button' ) );
				break;
		}
	}

	/**
	 * Add save cart button.
	 */
	public function add_save_cart_button() {
		if ( ! $this->can_user_use_purchase_lists() ) {
			return;
		}

		// Check if user has reached list limit
		if ( $this->has_reached_list_limit() ) {
			return;
		}

		$button_text = $this->get_settings( 'save_button_text' );
		$button_style = $this->get_settings( 'save_button_style' );
		
		$button_classes = array( 'button', 'save-cart-as-list' );
		
		switch ( $button_style ) {
			case 'primary':
				$button_classes[] = 'button-primary';
				break;
			case 'link':
				$button_classes[] = 'button-link';
				break;
			case 'secondary':
			default:
				$button_classes[] = 'button-secondary';
				break;
		}

		?>
		<button type="button" class="<?php echo esc_attr( implode( ' ', $button_classes ) ); ?>"><?php echo esc_html( $button_text ); ?></button>
		<?php
	}

	/**
	 * AJAX handler to save purchase list.
	 */
	public function ajax_save_purchase_list() {
		// Verify nonce and user.
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_purchase_lists' ) || ! is_user_logged_in() ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check if user can use purchase lists
		if ( ! $this->can_user_use_purchase_lists() ) {
			wp_send_json_error( __( 'You do not have permission to use purchase lists.', 'b2b-sales-kit' ) );
		}

		$list_name = sanitize_text_field( $_POST['list_name'] ?? '' );
		$items = $_POST['items'] ?? array();
		$list_id = absint( $_POST['list_id'] ?? 0 );

		// Auto-generate name if enabled and no name provided
		if ( empty( $list_name ) && 'yes' === $this->get_settings( 'auto_name_lists' ) ) {
			$list_name = $this->generate_list_name();
		}

		if ( empty( $list_name ) ) {
			wp_send_json_error( __( 'List name is required.', 'b2b-sales-kit' ) );
		}

		// Check for empty lists if not allowed
		if ( empty( $items ) && 'no' === $this->get_settings( 'allow_empty_lists' ) ) {
			wp_send_json_error( __( 'Cannot save empty lists.', 'b2b-sales-kit' ) );
		}

		// Check for duplicate names if not allowed
		if ( ! $list_id && 'no' === $this->get_settings( 'allow_duplicate_list_names' ) ) {
			$existing_lists = get_posts( array(
				'post_type'   => 'b2bsk_plist',
				'author'      => get_current_user_id(),
				'post_status' => 'publish',
				'title'       => $list_name,
				'numberposts' => 1,
			) );

			if ( ! empty( $existing_lists ) ) {
				wp_send_json_error( __( 'A list with this name already exists.', 'b2b-sales-kit' ) );
			}
		}

		// Check list limit for new lists
		if ( ! $list_id && $this->has_reached_list_limit() ) {
			$max_lists = absint( $this->get_settings( 'max_lists_per_user' ) );
			wp_send_json_error( sprintf( __( 'You have reached the maximum limit of %d lists.', 'b2b-sales-kit' ), $max_lists ) );
		}

		// Sanitize items.
		$sanitized_items = array();
		foreach ( $items as $item ) {
			$sanitized_items[] = array(
				'product_id' => absint( $item['product_id'] ?? 0 ),
				'quantity'   => absint( $item['quantity'] ?? 1 ),
				'variation_attributes' => is_array( $item['variation_attributes'] ?? null ) ? $item['variation_attributes'] : array(),
			);
		}

		if ( $list_id ) {
			// Update existing list.
			$list = get_post( $list_id );
			if ( ! $list || $list->post_author != get_current_user_id() ) {
				wp_send_json_error( __( 'You do not have permission to edit this list.', 'b2b-sales-kit' ) );
			}

			wp_update_post( array(
				'ID'         => $list_id,
				'post_title' => $list_name,
			) );
		} else {
			// Create new list.
			$list_id = wp_insert_post( array(
				'post_type'   => 'b2bsk_plist',
				'post_title'  => $list_name,
				'post_status' => 'publish',
				'post_author' => get_current_user_id(),
			) );

			if ( is_wp_error( $list_id ) ) {
				wp_send_json_error( __( 'Failed to create list.', 'b2b-sales-kit' ) );
			}
		}

		// Save items.
		update_post_meta( $list_id, '_b2bsk_list_items', $sanitized_items );

		wp_send_json_success( array(
			'message' => __( 'Purchase list saved successfully.', 'b2b-sales-kit' ),
			'list_id' => $list_id,
		) );
	}

	/**
	 * AJAX handler to delete purchase list.
	 */
	public function ajax_delete_purchase_list() {
		// Verify nonce and user.
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_purchase_lists' ) || ! is_user_logged_in() ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		$list_id = absint( $_POST['list_id'] ?? 0 );
		$list = get_post( $list_id );

		if ( ! $list || 'b2bsk_plist' !== $list->post_type || $list->post_author != get_current_user_id() ) {
			wp_send_json_error( __( 'You do not have permission to delete this list.', 'b2b-sales-kit' ) );
		}

		$deleted = wp_delete_post( $list_id, true );

		if ( $deleted ) {
			wp_send_json_success( __( 'Purchase list deleted successfully.', 'b2b-sales-kit' ) );
		} else {
			wp_send_json_error( __( 'Failed to delete list.', 'b2b-sales-kit' ) );
		}
	}

	/**
	 * AJAX handler to add list to cart.
	 */
	public function ajax_add_list_to_cart() {
		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_purchase_lists' ) || ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ), 403 );
		}

		$list_id = absint( $_POST['list_id'] ?? 0 );
		$list = get_post( $list_id );
		if ( ! $list || $list->post_type !== 'b2bsk_plist' ) {
			wp_send_json_error( array( 'message' => __( 'Purchase list not found.', 'b2b-sales-kit' ) ), 404 );
		}

		$current_user_id = get_current_user_id();
		if ( (int) $list->post_author !== $current_user_id && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Access denied.', 'b2b-sales-kit' ) ), 403 );
		}

		$items = $this->get_list_items( $list_id );

		if ( empty( $items ) ) {
			wp_send_json_error( __( 'List is empty.', 'b2b-sales-kit' ) );
		}

		$added_count = 0;
		$errors = array();

		foreach ( $items as $item ) {
			$product_id = $item['product_id'];
			$quantity = $item['quantity'];
			$variation_id = 0;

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
	 * AJAX handler to download CSV.
	 */
	public function ajax_download_csv() {
		// Verify nonce and user.
		if ( ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_purchase_lists' ) || ! is_user_logged_in() ) {
			wp_die( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		// Check if CSV export is enabled
		if ( 'yes' !== $this->get_settings( 'enable_csv_export' ) ) {
			wp_send_json_error( __( 'CSV export is not enabled.', 'b2b-sales-kit' ) );
		}

		// Check if user can use purchase lists
		if ( ! $this->can_user_use_purchase_lists() ) {
			wp_send_json_error( __( 'You do not have permission to access purchase lists.', 'b2b-sales-kit' ) );
		}

		$list_id = absint( $_POST['list_id'] ?? 0 );
		$list = get_post( $list_id );

		if ( ! $list || 'b2bsk_plist' !== $list->post_type || $list->post_author != get_current_user_id() ) {
			wp_send_json_error( __( 'You do not have permission to download this list.', 'b2b-sales-kit' ) );
		}

		$items = $this->get_list_items( $list_id );

		// Generate filename using template
		$filename_template = $this->get_settings( 'csv_filename_format' );
		$filename_replacements = array(
			'{list_name}' => sanitize_file_name( $list->post_title ),
			'{date}'      => date( 'Y-m-d' ),
		);
		$filename = str_replace( array_keys( $filename_replacements ), array_values( $filename_replacements ), $filename_template );
		$filename = sanitize_file_name( $filename ) . '.csv';

		// Set headers for CSV download.
		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Open output stream.
		$output = fopen( 'php://output', 'w' );

		// Build CSV headers based on settings
		$csv_headers = array( 'Product Name' );
		
		if ( 'yes' === $this->get_settings( 'csv_include_skus' ) ) {
			$csv_headers[] = 'SKU';
		}
		
		$csv_headers[] = 'Quantity';
		
		if ( 'yes' === $this->get_settings( 'csv_include_prices' ) ) {
			$csv_headers[] = 'Price';
			$csv_headers[] = 'Subtotal';
		}

		fputcsv( $output, $csv_headers );

		// CSV rows.
		foreach ( $items as $item ) {
			$product = wc_get_product( $item['product_id'] );
			if ( $product ) {
				$row_data = array( $product->get_name() );
				
				if ( 'yes' === $this->get_settings( 'csv_include_skus' ) ) {
					$row_data[] = $product->get_sku();
				}
				
				$row_data[] = $item['quantity'];
				
				if ( 'yes' === $this->get_settings( 'csv_include_prices' ) ) {
					$price = $product->get_price();
					$row_data[] = wc_price( $price );
					$row_data[] = wc_price( $price * $item['quantity'] );
				}

				fputcsv( $output, $row_data );
			}
		}

		fclose( $output );
		exit;
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Purchase Lists', 'b2b-sales-kit' );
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
		// Flush rewrite rules for endpoints
		flush_rewrite_rules();

		// Update version option
		update_option( 'b2b_sales_kit_purchaselists_version', $this->get_version() );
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

		// Flush rewrite rules
		flush_rewrite_rules();
	}

	/**
	 * Get purchase lists settings.
	 *
	 * @param string $key Optional. Setting key to retrieve.
	 * @return mixed Settings array or specific setting value.
	 */
	private function get_settings( $key = '' ) {
		if ( null === $this->settings ) {
			$defaults = array(
				'enable_purchase_lists'        => 'yes',
				'restrict_to_user_groups'      => array(),
				'require_approval_status'      => 'yes',
				'save_button_text'             => __( 'Save Cart as Purchase List', 'b2b-sales-kit' ),
				'save_button_position'         => 'cart_actions',
				'save_button_style'            => 'secondary',
				'max_lists_per_user'           => 10,
				'allow_duplicate_list_names'   => 'no',
				'allow_empty_lists'            => 'no',
				'default_list_name_format'     => __( 'Cart {date}', 'b2b-sales-kit' ),
				'auto_name_lists'              => 'no',
				'clear_cart_after_save'        => 'no',
				'add_to_cart_behavior'         => 'append',
				'auto_redirect_after_save'     => 'stay',
				'enable_csv_export'            => 'yes',
				'csv_include_prices'           => 'yes',
				'csv_include_skus'             => 'yes',
				'csv_filename_format'          => '{list_name}_{date}',
				'menu_item_text'               => __( 'Purchase Lists', 'b2b-sales-kit' ),
				'lists_per_page'               => 10,
				'show_item_count'              => 'yes',
				'show_creation_date'           => 'yes',
				'default_sort_order'           => 'date_desc',
			);

			$stored_settings = get_option( 'b2b_sales_kit_purchase_lists_settings', array() );
			$this->settings = wp_parse_args( $stored_settings, $defaults );
		}

		if ( empty( $key ) ) {
			return $this->settings;
		}

		return isset( $this->settings[ $key ] ) ? $this->settings[ $key ] : null;
	}

	/**
	 * Check if purchase lists are enabled and user can use them.
	 *
	 * @param int $user_id Optional. User ID to check. Defaults to current user.
	 * @return bool Whether user can use purchase lists.
	 */
	private function can_user_use_purchase_lists( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		// Check if feature is enabled
		if ( 'yes' !== $this->get_settings( 'enable_purchase_lists' ) ) {
			return false;
		}

		// Check if user is B2B
		if ( ! b2bsk() || ! b2bsk()->get_core() || ! b2bsk()->get_core()->get_helper()->is_b2b_user( $user_id ) ) {
			return false;
		}

		// Check approval status requirement
		if ( 'yes' === $this->get_settings( 'require_approval_status' ) ) {
			$approval_status = get_user_meta( $user_id, '_b2bsk_account_approved', true );
			if ( 'yes' !== $approval_status ) {
				return false;
			}
		}

		// Check group restrictions
		$restricted_groups = $this->get_settings( 'restrict_to_user_groups' );
		if ( ! empty( $restricted_groups ) ) {
			$user_group_id = b2bsk()->get_core()->get_helper()->get_user_group( $user_id );
			if ( ! in_array( $user_group_id, $restricted_groups ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check if user has reached maximum lists limit.
	 *
	 * @param int $user_id Optional. User ID to check. Defaults to current user.
	 * @return bool Whether user has reached limit.
	 */
	private function has_reached_list_limit( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}

		$max_lists = absint( $this->get_settings( 'max_lists_per_user' ) );
		
		// 0 means unlimited
		if ( 0 === $max_lists ) {
			return false;
		}

		$user_lists = $this->get_user_lists( $user_id );
		return count( $user_lists ) >= $max_lists;
	}

	/**
	 * Generate list name using template.
	 *
	 * @param string $template Optional. Name template. Uses setting if not provided.
	 * @return string Generated list name.
	 */
	private function generate_list_name( $template = '' ) {
		if ( empty( $template ) ) {
			$template = $this->get_settings( 'default_list_name_format' );
		}

		$replacements = array(
			'{date}' => date_i18n( get_option( 'date_format' ) ),
			'{time}' => date_i18n( get_option( 'time_format' ) ),
		);

		return str_replace( array_keys( $replacements ), array_values( $replacements ), $template );
	}

	/**
	 * Render purchase lists button for dashboard sidebar.
	 * 
	 * Only displays if we are on the b2b-dashboard endpoint.
	 */
	public function render_purchase_lists_button() {
		// Only show on B2B dashboard endpoint
		if ( ! \is_wc_endpoint_url( 'b2b-dashboard' ) ) {
			return;
		}

		// Get purchase lists page URL
		$purchase_lists_url = \wc_get_endpoint_url( 'purchase-lists', '', \wc_get_page_permalink( 'myaccount' ) );

		\B2BSalesKit\Core\B2BSK_Template_Helpers::render_button( array(
			'text'    => __( 'My Purchase Lists', 'b2b-sales-kit' ),
			'url'     => $purchase_lists_url,
			'type'    => 'link',
			'variant' => 'primary',
			'icon'    => 'list-view',
		) );
	}

	/**
	 * Add rewrite rules for cart links.
	 */
	public function add_cart_link_rewrite_rules() {
		add_rewrite_rule( '^cart-link/([^/]+)/?$', 'index.php?b2bsk_cart_link=$matches[1]', 'top' );
		add_rewrite_tag( '%b2bsk_cart_link%', '([^&]+)' );
		
		// Flush rewrite rules if needed
		if ( get_option( 'b2b_sales_kit_cart_link_rewrite_rules_flushed' ) !== 'yes' ) {
			flush_rewrite_rules();
			update_option( 'b2b_sales_kit_cart_link_rewrite_rules_flushed', 'yes' );
		}
	}

	/**
	 * Handle cart link requests.
	 */
	public function handle_cart_link_request() {
		$cart_token = get_query_var( 'b2bsk_cart_link' );
		
		if ( ! $cart_token ) {
			return;
		}

		// Find the purchase list with this token
		$lists = get_posts( array(
			'post_type' => 'b2bsk_plist',
			'post_status' => 'private',
			'meta_query' => array(
				array(
					'key' => '_b2bsk_share_token',
					'value' => $cart_token,
					'compare' => '='
				)
			),
			'posts_per_page' => 1
		) );

		if ( empty( $lists ) ) {
			// Token not found, redirect to shop with error
			wc_add_notice( __( 'The cart link you followed is invalid or has expired.', 'b2b-sales-kit' ), 'error' );
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}

		$list = $lists[0];
		
		// Check if expired
		$expires = get_post_meta( $list->ID, '_b2bsk_expires', true );
		if ( $expires && time() > $expires ) {
			wc_add_notice( __( 'This cart link has expired.', 'b2b-sales-kit' ), 'error' );
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}

		// Get the list items
		$items = get_post_meta( $list->ID, '_b2bsk_list_items', true );
		
		if ( empty( $items ) ) {
			wc_add_notice( __( 'This cart link contains no items.', 'b2b-sales-kit' ), 'error' );
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}

		// Clear current cart and add items
		WC()->cart->empty_cart();
		
		$added_count = 0;
		$errors = array();

		foreach ( $items as $item ) {
			$product_id = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
			$variation_id = isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0;
			$quantity = isset( $item['quantity'] ) ? absint( $item['quantity'] ) : 1;

			if ( $product_id ) {
				$product = wc_get_product( $variation_id ? $variation_id : $product_id );
				
				if ( $product && $product->is_purchasable() && $product->is_in_stock() ) {
					try {
						$cart_item_data = array();
						
						// Add group context if this was admin-generated
						$group_id = get_post_meta( $list->ID, '_b2bsk_group_id', true );
						if ( $group_id ) {
							$cart_item_data['b2bsk_group_context'] = $group_id;
						}

						$cart_item_key = WC()->cart->add_to_cart( 
							$product_id, 
							$quantity, 
							$variation_id, 
							array(), 
							$cart_item_data 
						);
						
						if ( $cart_item_key ) {
							$added_count++;
						} else {
							$errors[] = sprintf( __( 'Could not add %s to cart.', 'b2b-sales-kit' ), $product->get_name() );
						}
					} catch ( Exception $e ) {
						if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
							error_log( 'B2B Sales Kit: Purchase list add to cart exception: ' . $e->getMessage() );
						}
						$errors[] = sprintf( __( 'Could not add %s to cart.', 'b2b-sales-kit' ), $product->get_name() );
					}
				} else {
					$product_name = $product ? $product->get_name() : __( 'Unknown Product', 'b2b-sales-kit' );
					$errors[] = sprintf( __( '%s is not available for purchase.', 'b2b-sales-kit' ), $product_name );
				}
			}
		}

		// Show success/error messages
		if ( $added_count > 0 ) {
			wc_add_notice( sprintf( 
				_n( '%d item added to your cart.', '%d items added to your cart.', $added_count, 'b2b-sales-kit' ), 
				$added_count 
			), 'success' );
		}

		if ( ! empty( $errors ) ) {
			foreach ( $errors as $error ) {
				wc_add_notice( $error, 'error' );
			}
		}

		// Redirect to cart page
		wp_safe_redirect( wc_get_cart_url() );
		exit;
	}

	/**
	 * Render Purchase Lists content for the B2B Portal tab.
	 * 
	 * @since 1.0.0
	 */
	public function render_portal_content() {
		$current_user_id = get_current_user_id();
		
		// Check if user can use purchase lists
		if ( ! $this->can_user_use_purchase_lists( $current_user_id ) ) {
			?>
			<div class="b2bsk-purchase-lists-portal">
				<div class="b2bsk-notice notice-info">
					<p><?php esc_html_e( 'You do not have permission to use purchase lists. Please contact your administrator.', 'b2b-sales-kit' ); ?></p>
				</div>
			</div>
			<?php
			return;
		}
		
		// Get user's purchase lists
		$lists = get_posts( array(
			'post_type' => 'b2bsk_plist',
			'post_status' => 'publish',
			'author' => $current_user_id,
			'orderby' => 'date',
			'order' => 'DESC',
			'posts_per_page' => -1,
		) );
		
		// Ensure purchase lists script is loaded
		if ( ! wp_script_is( 'b2bsk-purchase-lists', 'enqueued' ) ) {
			wp_enqueue_script(
				'b2bsk-purchase-lists',
				B2B_SALES_KIT_URL . 'assets/js/purchase-lists.js',
				array( 'jquery' ),
				B2B_SALES_KIT_VERSION,
				true
			);
		}
		
		?>
		<div class="b2bsk-reorder-pad-wrapper b2bsk-purchase-lists-portal">
			<div class="b2bsk-reorder-content">
				<?php if ( empty( $lists ) ) : ?>
					<div class="b2bsk-empty-state">
						<span class="dashicons dashicons-list-view"></span>
						<h3><?php esc_html_e( 'No Purchase Lists Found', 'b2b-sales-kit' ); ?></h3>
						<p><?php esc_html_e( 'You haven\'t created any purchase lists yet. Create your first list by saving items from the Quick Order Pad or Re-order Pad.', 'b2b-sales-kit' ); ?></p>
					</div>
				<?php else : ?>
					<div class="b2bsk-purchase-lists-table">
						<table class="b2bsk-table purchase-lists-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'List Name', 'b2b-sales-kit' ); ?></th>
									<th><?php esc_html_e( 'Items', 'b2b-sales-kit' ); ?></th>
									<th><?php esc_html_e( 'Created', 'b2b-sales-kit' ); ?></th>
									<th class="actions-column"><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $lists as $list ) : ?>
									<?php
									$items = get_post_meta( $list->ID, '_b2bsk_list_items', true );
									$item_count = is_array( $items ) ? count( $items ) : 0;
									?>
									<tr class="b2bsk-purchase-list-row" data-list-id="<?php echo esc_attr( $list->ID ); ?>">
										<td class="list-name" data-label="<?php esc_attr_e( 'List Name', 'b2b-sales-kit' ); ?>">
											<div class="list-name-container">
												<span class="list-title-display"><?php echo esc_html( $list->post_title ); ?></span>
											</div>
										</td>
										<td class="item-count" data-label="<?php esc_attr_e( 'Items', 'b2b-sales-kit' ); ?>"><?php echo esc_html( $item_count ); ?></td>
										<td class="list-date" data-label="<?php esc_attr_e( 'Created', 'b2b-sales-kit' ); ?>"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $list->post_date ) ) ); ?></td>
										<td class="list-actions actions-column" data-label="<?php esc_attr_e( 'Actions', 'b2b-sales-kit' ); ?>">
											<div class="button-group">
												<!-- Utility Actions: View, Edit, Delete -->
												<button class="b2bsk-action-btn b2bsk-action-btn--minimal b2bsk-list-view-btn b2bsk-action-btn--view" 
												        data-list-id="<?php echo esc_attr( $list->ID ); ?>"
												        title="<?php esc_attr_e( 'View list items', 'b2b-sales-kit' ); ?>"
												        aria-label="<?php esc_attr_e( 'View list items', 'b2b-sales-kit' ); ?>">
													<span class="dashicons dashicons-visibility"></span>
												</button>
												<button class="b2bsk-action-btn b2bsk-action-btn--minimal b2bsk-action-btn--danger b2bsk-delete-list-btn" 
												        data-list-id="<?php echo esc_attr( $list->ID ); ?>" 
												        title="<?php esc_attr_e( 'Delete list', 'b2b-sales-kit' ); ?>"
												        aria-label="<?php esc_attr_e( 'Delete list', 'b2b-sales-kit' ); ?>">
													<span class="dashicons dashicons-trash"></span>
												</button>
												
												<!-- Visual separator -->
												<span class="button-separator"></span>
												
												<!-- Primary Action: Add to Cart (far right) -->
												<button class="b2bsk-btn b2bsk-btn--primary b2bsk-btn--small reorder-add-btn" 
												        data-list-id="<?php echo esc_attr( $list->ID ); ?>"
												        title="<?php esc_attr_e( 'Add to Cart', 'b2b-sales-kit' ); ?>"
												        aria-label="<?php esc_attr_e( 'Add to Cart', 'b2b-sales-kit' ); ?>">
													<?php echo \B2BSalesKit\Core\B2BSK_Template_Helpers::get_cart_plus_icon(); ?>
												</button>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
			<?php wc_get_template( 'ordering-suite/unified-order-builder-sidebar.php', array(), 'b2b-sales-kit/', B2B_SALES_KIT_DIR . 'templates/' ); ?>
		</div>
		<?php
	}

	/**
	 * AJAX handler for getting purchase list items.
	 * 
	 * @since 1.0.0
	 */
	public function ajax_get_purchase_list_items() {
		// Security check
		if ( ! check_ajax_referer( 'b2bsk_order_actions_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Security verification failed.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		$list_id = isset( $_POST['list_id'] ) ? absint( $_POST['list_id'] ) : 0;
		if ( ! $list_id ) {
			wp_send_json_error( array( 
				'message' => __( 'Invalid list ID.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		// Get the list
		$list = get_post( $list_id );
		if ( ! $list || $list->post_type !== 'b2bsk_plist' ) {
			wp_send_json_error( array( 
				'message' => __( 'Purchase list not found.', 'b2b-sales-kit' ) 
			), 404 );
			return;
		}

		// Check permissions
		$current_user_id = get_current_user_id();
		if ( ! is_user_logged_in() || ( (int) $list->post_author !== $current_user_id && ! current_user_can( 'manage_woocommerce' ) ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Access denied.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Get list items
		$items = get_post_meta( $list_id, '_b2bsk_list_items', true );
		if ( ! is_array( $items ) ) {
			$items = array();
		}

		// Build HTML response
		ob_start();
		?>
		<?php if ( empty( $items ) ) : ?>
			<p class="no-items"><?php esc_html_e( 'This list has no items.', 'b2b-sales-kit' ); ?></p>
		<?php else : ?>
			<table class="b2bsk-list-items-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'SKU', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Price', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Quantity', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Subtotal', 'b2b-sales-kit' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php 
					$total = 0;
					foreach ( $items as $item ) : 
						$product = wc_get_product( $item['product_id'] );
						if ( ! $product ) continue;
						
						$price = $product->get_price();
						$quantity = $item['quantity'];
						$subtotal = $price * $quantity;
						$total += $subtotal;
						?>
						<tr>
							<td><?php echo esc_html( $product->get_name() ); ?></td>
							<td><?php echo esc_html( $product->get_sku() ); ?></td>
							<td><?php echo wp_kses_post( wc_price( $price ) ); ?></td>
							<td><?php echo esc_html( $quantity ); ?></td>
							<td><?php echo wp_kses_post( wc_price( $subtotal ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
				<tfoot>
					<tr>
						<td colspan="4" class="text-right"><strong><?php esc_html_e( 'Total:', 'b2b-sales-kit' ); ?></strong></td>
						<td><strong><?php echo wp_kses_post( wc_price( $total ) ); ?></strong></td>
					</tr>
				</tfoot>
			</table>
			<div class="list-item-actions">
				<button class="button button-primary add-list-to-order" data-list-id="<?php echo esc_attr( $list_id ); ?>">
					<span class="dashicons dashicons-cart"></span>
					<?php esc_html_e( 'Add All to Order', 'b2b-sales-kit' ); ?>
				</button>
			</div>
		<?php endif; ?>
		<?php
		$html = ob_get_clean();

		// Also return the items data for the add to order functionality
		$formatted_items = array();
		foreach ( $items as $item ) {
			$product = wc_get_product( $item['product_id'] );
			if ( $product ) {
				$formatted_items[] = array(
					'product_id' => $item['product_id'],
					'name' => $product->get_name(),
					'sku' => $product->get_sku(),
					'price' => $product->get_price(),
					'quantity' => $item['quantity'],
				);
			}
		}

		wp_send_json_success( array(
			'html' => $html,
			'items' => $formatted_items,
		) );
	}

	/**
	 * AJAX handler for loading a purchase list.
	 * 
	 * @since 1.0.0
	 */
	public function ajax_load_purchase_list() {
		// Security check
		if ( ! check_ajax_referer( 'b2bsk_order_actions_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Security verification failed.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Get list ID
		$list_id = isset( $_POST['list_id'] ) ? absint( $_POST['list_id'] ) : 0;
		if ( ! $list_id ) {
			wp_send_json_error( array( 
				'message' => __( 'Invalid list ID.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		// Get the list
		$list = get_post( $list_id );
		if ( ! $list || $list->post_type !== 'b2bsk_plist' ) {
			wp_send_json_error( array( 
				'message' => __( 'Purchase list not found.', 'b2b-sales-kit' ) 
			), 404 );
			return;
		}

		// Check permissions
		$current_user_id = get_current_user_id();
		if ( $list->post_author != $current_user_id ) {
			wp_send_json_error( array( 
				'message' => __( 'Access denied.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Get list items
		$items = get_post_meta( $list_id, '_b2bsk_list_items', true );
		if ( ! is_array( $items ) || empty( $items ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Purchase list is empty.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		// Process items
		$processed_items = array();
		foreach ( $items as $item ) {
			$product_id = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
			$product = wc_get_product( $product_id );
			
			if ( ! $product ) {
				continue;
			}

			$processed_items[] = array(
				'product_id' => $product_id,
				'quantity' => isset( $item['quantity'] ) ? absint( $item['quantity'] ) : 1,
				'variation_id' => isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0,
				'name' => $product->get_name(),
				'price' => $product->get_price(),
			);
		}

		if ( empty( $processed_items ) ) {
			wp_send_json_error( array( 
				'message' => __( 'No valid products found in this list.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		wp_send_json_success( array( 
			'items' => $processed_items,
			'message' => sprintf( __( 'Loaded %d items from "%s"', 'b2b-sales-kit' ), count( $processed_items ), $list->post_title ),
		) );
	}

	/**
	 * AJAX handler for updating a purchase list name.
	 * 
	 * @since 1.0.0
	 */
	public function ajax_update_purchase_list_name() {
		// Security check
		if ( ! check_ajax_referer( 'b2bsk_order_actions_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Security verification failed.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		$list_id = isset( $_POST['list_id'] ) ? absint( $_POST['list_id'] ) : 0;
		$new_name = isset( $_POST['new_name'] ) ? sanitize_text_field( $_POST['new_name'] ) : '';

		if ( ! $list_id || empty( $new_name ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Invalid data provided.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		// Get the list
		$list = get_post( $list_id );
		if ( ! $list || $list->post_type !== 'b2bsk_plist' ) {
			wp_send_json_error( array( 
				'message' => __( 'Purchase list not found.', 'b2b-sales-kit' ) 
			), 404 );
			return;
		}

		// Check permissions
		$current_user_id = get_current_user_id();
		if ( $list->post_author != $current_user_id ) {
			wp_send_json_error( array( 
				'message' => __( 'Access denied.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		// Update the list name
		$result = wp_update_post( array(
			'ID' => $list_id,
			'post_title' => $new_name,
		) );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Failed to update list name.', 'b2b-sales-kit' ) 
			), 500 );
			return;
		}

		wp_send_json_success( array( 
			'message' => __( 'List name updated successfully.', 'b2b-sales-kit' ),
			'new_name' => $new_name
		) );
	}

	/**
	 * AJAX handler for getting customer purchase lists (admin function).
	 * 
	 * @since 1.0.0
	 */
	public function ajax_get_customer_purchase_lists() {
		// Security check
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Access denied.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		if ( ! check_ajax_referer( 'b2bsk_quickorder_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Security verification failed.', 'b2b-sales-kit' ) 
			), 403 );
			return;
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		if ( ! $customer_id ) {
			wp_send_json_error( array( 
				'message' => __( 'Invalid customer ID.', 'b2b-sales-kit' ) 
			), 400 );
			return;
		}

		// Get customer's purchase lists
		$lists = get_posts( array(
			'post_type' => 'b2bsk_plist',
			'post_status' => 'publish',
			'author' => $customer_id,
			'orderby' => 'date',
			'order' => 'DESC',
			'posts_per_page' => -1,
		) );

		$formatted_lists = array();
		foreach ( $lists as $list ) {
			$items = get_post_meta( $list->ID, '_b2bsk_list_items', true );
			$item_count = is_array( $items ) ? count( $items ) : 0;

			$formatted_lists[] = array(
				'id' => $list->ID,
				'name' => $list->post_title,
				'item_count' => $item_count,
				'created' => $list->post_date,
			);
		}

		wp_send_json_success( array( 
			'lists' => $formatted_lists
		) );
	}
}
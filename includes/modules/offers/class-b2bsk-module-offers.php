<?php
/**
 * Offers/Bundles Module
 *
 * Handles special offers and product bundles for specific customers or groups,
 * including CPT registration, admin interface, and My Account integration.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Offers
 */

namespace B2BSalesKit\Modules\Offers;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Offers module class.
 */
class B2BSK_Module_Offers implements B2BSK_Module_Interface {

	/**
	 * Prefill data for offer form.
	 *
	 * @var array|null
	 */
	private $prefill_data = null;

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Special Offers & Promotions', 'b2b-sales-kit' );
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
		return array( 'groups' ); // Offers typically target specific groups
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		// Register CPT and flush rewrite rules
		$this->register_cpt();
		flush_rewrite_rules();
		
		// Set up default settings
		$this->setup_default_settings();
	}

	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		// Clean up offers-related transients
		$this->cleanup_offer_caches();
	}

	/**
	 * Initialize the offers module.
	 */
	public function init() {
		// Check dependencies before full initialization
		if ( ! $this->check_dependencies() ) {
			$this->init_limited_mode();
			return;
		}
		
		$this->init_full_mode();
	}

	/**
	 * Check if dependencies are met.
	 *
	 * @return bool Whether dependencies are active.
	 */
	private function check_dependencies() {
		return $this->is_module_active( 'groups' );
	}

	/**
	 * Initialize limited mode (without group targeting).
	 */
	private function init_limited_mode() {
		// Add admin notice about limitations
		add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
		
		// Setup basic offer functionality
		$this->setup_basic_offer_functionality();
	}

	/**
	 * Initialize full mode (with all features).
	 */
	private function init_full_mode() {
		$this->setup_basic_offer_functionality();
		$this->setup_group_targeting();
		$this->setup_advanced_features();
	}

	/**
	 * Display dependency notice.
	 */
	public function dependency_notice() {
		$screen = get_current_screen();
		if ( $screen && $screen->post_type === 'b2bsk_offer' ) {
			echo '<div class="notice notice-warning"><p>' . 
				 esc_html__( 'Groups module is not active. Offers will be limited to basic targeting options.', 'b2b-sales-kit' ) . 
				 '</p></div>';
		}
	}

	/**
	 * Setup basic offer functionality that works without dependencies.
	 */
	private function setup_basic_offer_functionality() {
		$this->register_cpt();
		$this->init_hooks();
	}

	/**
	 * Setup group targeting features.
	 */
	private function setup_group_targeting() {
		// Enhanced group-based targeting is available
		add_filter( 'b2bsk_offer_targeting_options', array( $this, 'add_group_targeting_options' ) );
	}

	/**
	 * Setup advanced features when dependencies are met.
	 */
	private function setup_advanced_features() {
		// Additional features that require other modules
		add_action( 'b2bsk_offer_activated', array( $this, 'send_group_notifications' ), 10, 2 );
	}

	/**
	 * Check if a module is active.
	 *
	 * @param string $module_id Module ID to check.
	 * @return bool Whether the module is active.
	 */
	private function is_module_active( $module_id ) {
		if ( function_exists('b2bsk') && 
			 method_exists( b2bsk(), 'get_core' ) && 
			 method_exists( b2bsk()->get_core(), 'get_module_manager' ) ) {
			return b2bsk()->get_core()->get_module_manager()->is_module_active( $module_id );
		}
		
		// Fallback: check if specific classes exist
		$class_map = array(
			'groups' => 'B2BSK_Groups_Module',
		);
		
		return isset( $class_map[ $module_id ] ) && class_exists( $class_map[ $module_id ] );
	}

	/**
	 * Register the offers CPT.
	 */
	private function register_cpt() {
		$args = array(
			'label'               => __( 'Offers', 'b2b-sales-kit' ),
			'labels'             => array(
				'name'                  => _x( 'Offers', 'Post type general name', 'b2b-sales-kit' ),
				'singular_name'         => _x( 'Offer', 'Post type singular name', 'b2b-sales-kit' ),
				'menu_name'             => _x( 'Offers', 'Admin Menu text', 'b2b-sales-kit' ),
				'name_admin_bar'        => _x( 'Offer', 'Add New on Toolbar', 'b2b-sales-kit' ),
				'add_new'               => __( 'Add New', 'b2b-sales-kit' ),
				'add_new_item'          => __( 'Add New Offer', 'b2b-sales-kit' ),
				'new_item'              => __( 'New Offer', 'b2b-sales-kit' ),
				'edit_item'             => __( 'Edit Offer', 'b2b-sales-kit' ),
				'view_item'             => __( 'View Offer', 'b2b-sales-kit' ),
				'all_items'             => __( 'Special Offers', 'b2b-sales-kit' ),
				'search_items'          => __( 'Search Offers', 'b2b-sales-kit' ),
				'parent_item_colon'     => __( 'Parent Offers:', 'b2b-sales-kit' ),
				'not_found'             => __( 'No offers found.', 'b2b-sales-kit' ),
				'not_found_in_trash'    => __( 'No offers found in Trash.', 'b2b-sales-kit' ),
			),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => 'b2b-sales-kit',
			'query_var'          => true,
			'capability_type'    => 'product',
			'map_meta_cap'       => true,
			'has_archive'        => false,
			'hierarchical'       => false,
			'menu_position'      => 5,
			'supports'           => array( 'title' ),
		);

		register_post_type( 'b2bsk_offer', $args );
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Admin metaboxes
		add_action( 'add_meta_boxes', array( $this, 'add_metaboxes' ) );
		add_action( 'save_post_b2bsk_offer', array( $this, 'save_offer_meta' ), 10, 2 );

		// Admin columns
		add_filter( 'manage_b2bsk_offer_posts_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_b2bsk_offer_posts_custom_column', array( $this, 'display_admin_columns' ), 10, 2 );

		// AJAX handlers
		add_action( 'wp_ajax_b2bsk_add_offer_to_cart', array( $this, 'handle_add_offer_to_cart' ) );
		add_action( 'wp_ajax_nopriv_b2bsk_add_offer_to_cart', array( $this, 'handle_add_offer_to_cart' ) );
		add_action( 'wp_ajax_b2bsk_email_offer', array( $this, 'handle_email_offer' ) );
		add_action( 'wp_ajax_b2b_sales_kit_search_offer_products', array( $this, 'handle_search_products' ) );
		add_action( 'wp_ajax_b2bsk_search_offer_users', array( $this, 'handle_search_users' ) );
		add_action( 'wp_ajax_b2bsk_mark_quote_converted', array( $this, 'handle_mark_quote_converted' ) );

		// My Account integration
		add_action( 'init', array( $this, 'add_my_account_endpoints' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_my_account_menu_item' ) );
		add_action( 'woocommerce_account_offers_endpoint', array( $this, 'render_offers_page' ) );

		// Cart integration
		add_filter( 'woocommerce_cart_item_name', array( $this, 'modify_cart_item_name' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_price', array( $this, 'modify_cart_item_price' ), 10, 3 );
		
		// Critical: Modify actual product price for calculations
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'modify_cart_item_prices_for_calculation' ), 10, 1 );
		
		// Add offer savings information to cart
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'modify_cart_item_subtotal' ), 10, 3 );
		add_action( 'woocommerce_cart_totals_after_order_total', array( $this, 'display_offer_savings_in_cart' ) );
		add_action( 'woocommerce_review_order_after_order_total', array( $this, 'display_offer_savings_in_cart' ) );

		// Admin scripts
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );

		// Pre-fill from quote requests
		add_action( 'load-post-new.php', array( $this, 'handle_quote_prefill_action' ) );
	}

	/**
	 * Add My Account endpoints.
	 */
	public function add_my_account_endpoints() {
		add_rewrite_endpoint( 'offers', EP_ROOT | EP_PAGES );
	}

	/**
	 * Add metaboxes for offers.
	 */
	public function add_metaboxes() {
		add_meta_box(
			'b2bsk-offer-access',
			__( 'Offer Access', 'b2b-sales-kit' ),
			array( $this, 'render_offer_access_metabox' ),
			'b2bsk_offer',
			'side',
			'high'
		);

		add_meta_box(
			'b2bsk-offer-details',
			__( 'Offer Details', 'b2b-sales-kit' ),
			array( $this, 'render_offer_details_metabox' ),
			'b2bsk_offer',
			'normal',
			'high'
		);

		add_meta_box(
			'b2bsk-offer-custom-text',
			__( 'Offer Custom Text', 'b2b-sales-kit' ),
			array( $this, 'render_custom_text_metabox' ),
			'b2bsk_offer',
			'normal',
			'default'
		);

		add_meta_box(
			'b2bsk-offer-share',
			__( 'Share Offer', 'b2b-sales-kit' ),
			array( $this, 'render_share_metabox' ),
			'b2bsk_offer',
			'side',
			'default'
		);
	}

	/**
	 * Render offer access metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_offer_access_metabox( $post ) {
		wp_nonce_field( 'b2bsk_offer_meta', 'b2bsk_offer_meta_nonce' );
		
		$visibility_type = get_post_meta( $post->ID, '_b2bsk_offer_visibility_type', true );
		$visible_groups = get_post_meta( $post->ID, '_b2bsk_offer_visible_groups', true );
		$visible_users = get_post_meta( $post->ID, '_b2bsk_offer_visible_users', true );
		
		if ( ! is_array( $visible_groups ) ) {
			$visible_groups = array();
		}
		if ( ! is_array( $visible_users ) ) {
			$visible_users = array();
		}
		
		// Set default
		if ( ! $visibility_type ) {
			$visibility_type = 'all_users';
		}
		
		$groups_active = $this->is_module_active( 'groups' );
		
		?>
		<p>
			<label for="offer_visibility_type"><strong><?php esc_html_e( 'Visible To', 'b2b-sales-kit' ); ?></strong></label><br>
			<select name="offer_visibility_type" id="offer_visibility_type">
				<option value="all_users" <?php selected( 'all_users', $visibility_type ); ?>><?php esc_html_e( 'All Users', 'b2b-sales-kit' ); ?></option>
				<option value="b2b_only" <?php selected( 'b2b_only', $visibility_type ); ?>><?php esc_html_e( 'B2B Users Only', 'b2b-sales-kit' ); ?></option>
				<option value="new_users" <?php selected( 'new_users', $visibility_type ); ?>><?php esc_html_e( 'New Users (First 30 Days)', 'b2b-sales-kit' ); ?></option>
				<?php if ( $groups_active ) : ?>
					<option value="specific_groups" <?php selected( 'specific_groups', $visibility_type ); ?>><?php esc_html_e( 'Specific Groups', 'b2b-sales-kit' ); ?></option>
				<?php else : ?>
					<option value="specific_groups" disabled><?php esc_html_e( 'Specific Groups (Groups module required)', 'b2b-sales-kit' ); ?></option>
				<?php endif; ?>
				<option value="specific_users" <?php selected( 'specific_users', $visibility_type ); ?>><?php esc_html_e( 'Specific Users', 'b2b-sales-kit' ); ?></option>
			</select>
		</p>

		<div id="offer-groups-selection" style="<?php echo 'specific_groups' === $visibility_type ? '' : 'display: none;'; ?>">
			<h4><?php esc_html_e( 'Select Groups', 'b2b-sales-kit' ); ?></h4>
			<?php $this->render_groups_selection( $visible_groups ); ?>
		</div>

		<div id="offer-users-selection" style="<?php echo 'specific_users' === $visibility_type ? '' : 'display: none;'; ?>">
			<h4><?php esc_html_e( 'Select Users', 'b2b-sales-kit' ); ?></h4>
			<?php $this->render_users_selection( $visible_users ); ?>
		</div>
		<?php
	}

	/**
	 * Render groups selection.
	 *
	 * @param array $selected_groups Selected group IDs.
	 */
	private function render_groups_selection( $selected_groups ) {
		if ( ! $this->is_module_active( 'groups' ) ) {
			echo '<p><em>' . esc_html__( 'Groups module is not active. Group targeting is disabled.', 'b2b-sales-kit' ) . '</em></p>';
			return;
		}
		
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );
		
		if ( empty( $groups ) ) {
			echo '<p><em>' . esc_html__( 'No customer groups available.', 'b2b-sales-kit' ) . '</em></p>';
			return;
		}
		
		echo '<div class="offer-groups-checkboxes">';
		foreach ( $groups as $group ) {
			$checked = in_array( $group->ID, $selected_groups, true );
			echo '<label>';
			echo '<input type="checkbox" name="offer_visible_groups[]" value="' . esc_attr( $group->ID ) . '"' . checked( true, $checked, false ) . ' />';
			echo ' ' . esc_html( $group->post_title );
			echo '</label><br>';
		}
		echo '</div>';
	}

	/**
	 * Render users selection.
	 *
	 * @param array $selected_users Selected user IDs.
	 */
	private function render_users_selection( $selected_users ) {
		echo '<div class="offer-users-input">';
		echo '<p>' . esc_html__( 'Search and select users:', 'b2b-sales-kit' ) . '</p>';
		
		// Use Select2 multi-select for user selection
		echo '<select name="offer_visible_users[]" id="offer-user-select" class="offer-user-select" multiple="multiple" style="width: 100%;" data-placeholder="' . esc_attr__( 'Search for users by name, email, or username...', 'b2b-sales-kit' ) . '">';
		
		// Pre-populate with selected users
		if ( ! empty( $selected_users ) ) {
			foreach ( $selected_users as $user_identifier ) {
				$user = null;
				$display_text = $user_identifier;
				
				// Check if it's a user ID or email
				if ( is_numeric( $user_identifier ) ) {
					$user = get_userdata( absint( $user_identifier ) );
				} elseif ( is_email( $user_identifier ) ) {
					$user = get_user_by( 'email', $user_identifier );
				}
				
				if ( $user ) {
					$display_text = $user->display_name . ' (' . $user->user_email . ')';
					$value = $user->ID;
				} else {
					// Keep original value if user not found (for backwards compatibility)
					$value = $user_identifier;
				}
				
				echo '<option value="' . esc_attr( $value ) . '" selected="selected">' . esc_html( $display_text ) . '</option>';
			}
		}
		
		echo '</select>';
		
		echo '<p class="description">' . esc_html__( 'Start typing to search for users. You can search by name, email, or username. Selected users will be able to see this offer.', 'b2b-sales-kit' ) . '</p>';
		
		// Legacy textarea fallback (hidden by default, shown if Select2 fails to load)
		echo '<div id="user-select-fallback" style="display: none;">';
		echo '<p><strong>' . esc_html__( 'Fallback Mode:', 'b2b-sales-kit' ) . '</strong> ' . esc_html__( 'Enter user IDs or email addresses (one per line):', 'b2b-sales-kit' ) . '</p>';
		echo '<textarea name="offer_visible_users_fallback" rows="5" style="width: 100%;">' . esc_textarea( implode( "\n", $selected_users ) ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'You can enter user IDs (e.g., 123) or email addresses (e.g., user@example.com)', 'b2b-sales-kit' ) . '</p>';
		echo '</div>';
		
		echo '</div>';
	}

	/**
	 * Render offer details metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_offer_details_metabox( $post ) {
		$offer_items = get_post_meta( $post->ID, '_b2bsk_offer_items', true );
		$total_price = get_post_meta( $post->ID, '_b2bsk_offer_total_price', true );
		$auto_calculate = get_post_meta( $post->ID, '_b2bsk_offer_auto_calculate', true );
		
		if ( ! is_array( $offer_items ) ) {
			$offer_items = array();
		}
		
		if ( ! $auto_calculate ) {
			$auto_calculate = 'yes';
		}
		
		?>
		<div class="offer-items-container">
			<div class="offer-items-header">
				<h4><?php esc_html_e( 'Products in Offer', 'b2b-sales-kit' ); ?></h4>
				<button type="button" id="add-offer-item" class="button"><?php esc_html_e( 'Add Product', 'b2b-sales-kit' ); ?></button>
			</div>
			
			<div id="offer-items-list">
				<?php if ( empty( $offer_items ) ) : ?>
					<p class="no-items"><?php esc_html_e( 'No products added yet.', 'b2b-sales-kit' ); ?></p>
				<?php else : ?>
					<?php foreach ( $offer_items as $index => $item ) : ?>
						<?php $this->render_offer_item_row( $index, $item ); ?>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
			
			<div class="offer-total-section">
				<table class="form-table">
					<tr>
						<th scope="row">
							<label for="offer_auto_calculate"><?php esc_html_e( 'Calculate Total', 'b2b-sales-kit' ); ?></label>
						</th>
						<td>
							<label>
								<input type="checkbox" name="offer_auto_calculate" id="offer_auto_calculate" value="yes" <?php checked( 'yes', $auto_calculate ); ?> />
								<?php esc_html_e( 'Auto-calculate total from product prices', 'b2b-sales-kit' ); ?>
							</label>
						</td>
					</tr>
					<tr id="manual-total-row" style="<?php echo 'yes' === $auto_calculate ? 'display: none;' : ''; ?>">
						<th scope="row">
							<label for="offer_total_price"><?php esc_html_e( 'Manual Total Price', 'b2b-sales-kit' ); ?></label>
						</th>
						<td>
							<input type="number" name="offer_total_price" id="offer_total_price" value="<?php echo esc_attr( $total_price ); ?>" step="0.01" min="0" />
							<p class="description"><?php esc_html_e( 'Override the calculated total with a custom price.', 'b2b-sales-kit' ); ?></p>
						</td>
					</tr>
				</table>
				
				<div id="calculated-total" class="calculated-total">
					<strong><?php esc_html_e( 'Calculated Total:', 'b2b-sales-kit' ); ?> <span id="total-display">-</span></strong>
				</div>
			</div>
		</div>

		<script type="text/template" id="offer-item-template">
			<?php $this->render_offer_item_template(); ?>
		</script>
		<?php
	}

	/**
	 * Render individual offer item row.
	 *
	 * @param int   $index Item index.
	 * @param array $item  Item data.
	 */
	private function render_offer_item_row( $index, $item ) {
		$product_id = $item['product_id'] ?? 0;
		$quantity = $item['quantity'] ?? 1;
		$price_override = $item['price_override'] ?? '';
		
		$product = $product_id ? wc_get_product( $product_id ) : null;
		$product_name = $product ? $product->get_name() : __( 'Product not found', 'b2b-sales-kit' );
		$product_price = $product ? $product->get_price() : 0;
		
		?>
		<div class="offer-item-row" data-index="<?php echo esc_attr( $index ); ?>">
			<table class="widefat">
				<tr>
					<td style="width: 35%;">
						<strong><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></strong><br>
						<select name="offer_items[<?php echo esc_attr( $index ); ?>][product_id]" class="product-select" style="width: 100%;">
							<?php if ( $product ) : ?>
								<option value="<?php echo esc_attr( $product_id ); ?>" selected><?php echo esc_html( $product_name ); ?></option>
							<?php else : ?>
								<option value=""><?php esc_html_e( 'Select a product...', 'b2b-sales-kit' ); ?></option>
							<?php endif; ?>
						</select>
					</td>
					<td style="width: 15%;">
						<strong><?php esc_html_e( 'Quantity', 'b2b-sales-kit' ); ?></strong><br>
						<input type="number" name="offer_items[<?php echo esc_attr( $index ); ?>][quantity]" value="<?php echo esc_attr( $quantity ); ?>" min="1" class="quantity-input" />
					</td>
					<td style="width: 20%;">
						<strong><?php esc_html_e( 'Price Override', 'b2b-sales-kit' ); ?></strong><br>
						<input type="number" name="offer_items[<?php echo esc_attr( $index ); ?>][price_override]" value="<?php echo esc_attr( $price_override ); ?>" step="0.01" min="0" class="price-override-input" placeholder="<?php echo esc_attr( wc_price( $product_price ) ); ?>" />
					</td>
					<td style="width: 18%;">
						<strong><?php esc_html_e( 'Subtotal', 'b2b-sales-kit' ); ?></strong><br>
						<span class="item-subtotal">-</span>
					</td>
					<td style="width: 12%;">
						<br>
						<button type="button" class="remove-offer-item button-secondary"><?php esc_html_e( 'Remove', 'b2b-sales-kit' ); ?></button>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Render offer item template for JavaScript.
	 */
	private function render_offer_item_template() {
		?>
		<div class="offer-item-row" data-index="{{INDEX}}">
			<table class="widefat">
				<tr>
					<td style="width: 35%;">
						<strong><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></strong><br>
						<select name="offer_items[{{INDEX}}][product_id]" class="product-select" style="width: 100%;">
							<option value=""><?php esc_html_e( 'Select a product...', 'b2b-sales-kit' ); ?></option>
						</select>
					</td>
					<td style="width: 15%;">
						<strong><?php esc_html_e( 'Quantity', 'b2b-sales-kit' ); ?></strong><br>
						<input type="number" name="offer_items[{{INDEX}}][quantity]" value="1" min="1" class="quantity-input" />
					</td>
					<td style="width: 20%;">
						<strong><?php esc_html_e( 'Price Override', 'b2b-sales-kit' ); ?></strong><br>
						<input type="number" name="offer_items[{{INDEX}}][price_override]" value="" step="0.01" min="0" class="price-override-input" />
					</td>
					<td style="width: 18%;">
						<strong><?php esc_html_e( 'Subtotal', 'b2b-sales-kit' ); ?></strong><br>
						<span class="item-subtotal">-</span>
					</td>
					<td style="width: 12%;">
						<br>
						<button type="button" class="remove-offer-item button-secondary"><?php esc_html_e( 'Remove', 'b2b-sales-kit' ); ?></button>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Render custom text metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_custom_text_metabox( $post ) {
		$custom_text = get_post_meta( $post->ID, '_b2bsk_offer_custom_text', true );
		
		wp_editor( $custom_text, 'offer_custom_text', array(
			'textarea_name' => 'offer_custom_text',
			'textarea_rows' => 8,
			'media_buttons' => false,
			'teeny'         => true,
		) );
		
		echo '<div class="description" style="margin-top: 10px;">';
		echo '<p><strong>' . esc_html__( 'This text will be displayed to customers above the product list.', 'b2b-sales-kit' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'Use this field to provide context, terms, or promotional details about your offer. Examples:', 'b2b-sales-kit' ) . '</p>';
		echo '<ul style="margin-left: 20px;">';
		echo '<li>' . esc_html__( 'Promotional copy: "Limited time bundle - save 25% on this complete starter kit"', 'b2b-sales-kit' ) . '</li>';
		echo '<li>' . esc_html__( 'Terms & conditions: "Offer expires December 31st. Cannot be combined with other promotions"', 'b2b-sales-kit' ) . '</li>';
		echo '<li>' . esc_html__( 'Special instructions: "All items are custom-configured for your business needs"', 'b2b-sales-kit' ) . '</li>';
		echo '<li>' . esc_html__( 'Additional details: "Free shipping included on orders over $500"', 'b2b-sales-kit' ) . '</li>';
		echo '</ul>';
		echo '</div>';
	}

	/**
	 * Render share metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_share_metabox( $post ) {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p><em>' . esc_html__( 'Save the offer first to enable sharing options.', 'b2b-sales-kit' ) . '</em></p>';
			return;
		}
		
		$offer_url = add_query_arg( array(
			'offer_id' => $post->ID,
			'preview' => 'true'
		), wc_get_account_endpoint_url( 'offers' ) );
		
		?>
		<div class="share-offer-actions">
			<p>
				<button type="button" id="copy-offer-link" class="button button-secondary" data-offer-url="<?php echo esc_attr( $offer_url ); ?>">
					<?php esc_html_e( 'Copy Customer Link', 'b2b-sales-kit' ); ?>
				</button>
				<span id="copy-success" style="color: green; margin-left: 10px; display: none;"><?php esc_html_e( 'Link copied!', 'b2b-sales-kit' ); ?></span>
			</p>
			<p>
				<button type="button" id="email-offer" class="button button-secondary" data-offer-id="<?php echo esc_attr( $post->ID ); ?>">
					<?php esc_html_e( 'Email Offer', 'b2b-sales-kit' ); ?>
				</button>
			</p>
			<div id="email-offer-response" style="display: none;"></div>
			
			<div class="offer-preview-info" style="margin-top: 15px; padding: 10px; background: #f0f6fc; border-left: 4px solid #0073aa;">
				<p><strong><?php esc_html_e( 'Customer Preview:', 'b2b-sales-kit' ); ?></strong></p>
				<p><?php esc_html_e( 'Customers can view this offer at:', 'b2b-sales-kit' ); ?></p>
				<code style="background: white; padding: 4px 8px; font-size: 12px; word-break: break-all;"><?php echo esc_html( $offer_url ); ?></code>
			</div>
		</div>

		<!-- Email Offer Modal -->
		<div id="email-offer-modal" style="display: none;">
			<div class="modal-content">
				<h4><?php esc_html_e( 'Email Offer', 'b2b-sales-kit' ); ?></h4>
				<form id="email-offer-form">
					<p>
						<label for="email_recipients"><?php esc_html_e( 'Recipients', 'b2b-sales-kit' ); ?></label>
						<textarea name="email_recipients" id="email_recipients" rows="3" style="width: 100%;" placeholder="<?php esc_attr_e( 'Enter email addresses (one per line)', 'b2b-sales-kit' ); ?>"></textarea>
					</p>
					<p>
						<label for="email_subject"><?php esc_html_e( 'Subject', 'b2b-sales-kit' ); ?></label>
						<input type="text" name="email_subject" id="email_subject" value="<?php echo esc_attr( sprintf( __( 'Special Offer: %s', 'b2b-sales-kit' ), $post->post_title ) ); ?>" style="width: 100%;" />
					</p>
					<p>
						<label for="email_message"><?php esc_html_e( 'Message', 'b2b-sales-kit' ); ?></label>
						<textarea name="email_message" id="email_message" rows="5" style="width: 100%;"><?php echo esc_textarea( sprintf( __( 'Hi,\n\nWe have a special offer for you: %s\n\nPlease check your account to view the details.\n\nBest regards,\n%s', 'b2b-sales-kit' ), $post->post_title, get_bloginfo( 'name' ) ) ); ?></textarea>
					</p>
					<p>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Send Email', 'b2b-sales-kit' ); ?></button>
						<button type="button" id="cancel-email" class="button"><?php esc_html_e( 'Cancel', 'b2b-sales-kit' ); ?></button>
					</p>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Save offer meta data.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_offer_meta( $post_id, $post ) {
		// Verify nonce
		if ( ! isset( $_POST['b2bsk_offer_meta_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_offer_meta_nonce'], 'b2bsk_offer_meta' ) ) {
			return;
		}

		// Check permissions
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Don't save on autosave
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Save visibility settings
		$visibility_type = sanitize_text_field( $_POST['offer_visibility_type'] ?? 'all_users' );
		update_post_meta( $post_id, '_b2bsk_offer_visibility_type', $visibility_type );

		$visible_groups = array();
		if ( 'specific_groups' === $visibility_type && isset( $_POST['offer_visible_groups'] ) ) {
			$visible_groups = array_map( 'absint', $_POST['offer_visible_groups'] );
		}
		update_post_meta( $post_id, '_b2bsk_offer_visible_groups', $visible_groups );

		$visible_users = array();
		if ( 'specific_users' === $visibility_type ) {
			// Handle new Select2 format (array of user IDs)
			if ( isset( $_POST['offer_visible_users'] ) && is_array( $_POST['offer_visible_users'] ) ) {
				foreach ( $_POST['offer_visible_users'] as $user_id ) {
					$user_id = absint( $user_id );
					if ( $user_id > 0 ) {
						$visible_users[] = $user_id;
					}
				}
			}
			// Handle fallback textarea format for backwards compatibility
			elseif ( isset( $_POST['offer_visible_users_fallback'] ) ) {
				$users_input = sanitize_textarea_field( $_POST['offer_visible_users_fallback'] );
				$users_lines = array_filter( array_map( 'trim', explode( "\n", $users_input ) ) );
				
				foreach ( $users_lines as $user_input ) {
					if ( is_numeric( $user_input ) ) {
						$visible_users[] = absint( $user_input );
					} elseif ( is_email( $user_input ) ) {
						$visible_users[] = $user_input;
					}
				}
			}
		}
		update_post_meta( $post_id, '_b2bsk_offer_visible_users', $visible_users );

		// Save offer items
		$offer_items = array();
		if ( isset( $_POST['offer_items'] ) && is_array( $_POST['offer_items'] ) ) {
			foreach ( $_POST['offer_items'] as $item ) {
				$product_id = absint( $item['product_id'] ?? 0 );
				$quantity = absint( $item['quantity'] ?? 1 );
				$price_override = $item['price_override'] ? floatval( $item['price_override'] ) : '';
				
				if ( $product_id && $quantity > 0 ) {
					$offer_items[] = array(
						'product_id'     => $product_id,
						'quantity'       => $quantity,
						'price_override' => $price_override,
					);
				}
			}
		}
		update_post_meta( $post_id, '_b2bsk_offer_items', $offer_items );

		// Save pricing settings
		$auto_calculate = isset( $_POST['offer_auto_calculate'] ) ? 'yes' : 'no';
		update_post_meta( $post_id, '_b2bsk_offer_auto_calculate', $auto_calculate );

		$total_price = '';
		if ( 'no' === $auto_calculate && isset( $_POST['offer_total_price'] ) ) {
			$total_price = floatval( $_POST['offer_total_price'] );
		}
		update_post_meta( $post_id, '_b2bsk_offer_total_price', $total_price );

		// Save custom text
		$custom_text = wp_kses_post( $_POST['offer_custom_text'] ?? '' );
		update_post_meta( $post_id, '_b2bsk_offer_custom_text', $custom_text );

		// Clear relevant caches
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}
	}

	/**
	 * Add admin columns for offers.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_admin_columns( $columns ) {
		$new_columns = array();
		
		$new_columns['cb'] = $columns['cb'];
		$new_columns['title'] = $columns['title'];
		$new_columns['visible_to'] = __( 'Visible To', 'b2b-sales-kit' );
		$new_columns['total_price'] = __( 'Total Price', 'b2b-sales-kit' );
		$new_columns['items_count'] = __( 'Number of Items', 'b2b-sales-kit' );
		$new_columns['status'] = __( 'Status', 'b2b-sales-kit' );
		$new_columns['date'] = $columns['date'];
		
		return $new_columns;
	}

	/**
	 * Display admin column content.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 */
	public function display_admin_columns( $column, $post_id ) {
		switch ( $column ) {
			case 'visible_to':
				$visibility_type = get_post_meta( $post_id, '_b2bsk_offer_visibility_type', true );
				$visibility_labels = array(
					'all_users'       => __( 'All Users', 'b2b-sales-kit' ),
					'b2b_only'        => __( 'B2B Only', 'b2b-sales-kit' ),
					'specific_groups' => __( 'Specific Groups', 'b2b-sales-kit' ),
					'specific_users'  => __( 'Specific Users', 'b2b-sales-kit' ),
				);
				echo esc_html( $visibility_labels[ $visibility_type ] ?? $visibility_type );
				break;
				
			case 'total_price':
				$total = $this->get_offer_total_price( $post_id );
				echo $total ? wc_price( $total ) : '<em>' . esc_html__( 'Not set', 'b2b-sales-kit' ) . '</em>';
				break;
				
			case 'items_count':
				$items = get_post_meta( $post_id, '_b2bsk_offer_items', true );
				echo esc_html( is_array( $items ) ? count( $items ) : 0 );
				break;
				
			case 'status':
				$post = get_post( $post_id );
				if ( 'publish' === $post->post_status ) {
					echo '<span style="color: green;">' . esc_html__( 'Active', 'b2b-sales-kit' ) . '</span>';
				} else {
					echo '<span style="color: orange;">' . esc_html( ucfirst( $post->post_status ) ) . '</span>';
				}
				break;
		}
	}

	/**
	 * Get offer total price.
	 *
	 * @param int $offer_id Offer ID.
	 * @return float Total price.
	 */
	private function get_offer_total_price( $offer_id ) {
		$auto_calculate = get_post_meta( $offer_id, '_b2bsk_offer_auto_calculate', true );
		
		if ( 'no' === $auto_calculate ) {
			return floatval( get_post_meta( $offer_id, '_b2bsk_offer_total_price', true ) );
		}
		
		$items = get_post_meta( $offer_id, '_b2bsk_offer_items', true );
		if ( ! is_array( $items ) ) {
			return 0;
		}
		
		$total = 0;
		foreach ( $items as $item ) {
			$product = wc_get_product( $item['product_id'] );
			if ( ! $product ) {
				continue;
			}
			
			$price = ! empty( $item['price_override'] ) ? floatval( $item['price_override'] ) : $product->get_price();
			$quantity = intval( $item['quantity'] );
			
			$total += $price * $quantity;
		}
		
		return $total;
	}

	/**
	 * Handle adding offer to cart via AJAX.
	 */
	public function handle_add_offer_to_cart() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'b2bsk_add_offer' ) ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ) );
		}

		$offer_id = absint( $_POST['offer_id'] ?? 0 );
		$user_id = get_current_user_id();

		if ( ! $offer_id ) {
			wp_send_json_error( __( 'Invalid offer.', 'b2b-sales-kit' ) );
		}

		// Check if user can access this offer
		if ( ! $this->can_user_access_offer( $offer_id, $user_id ) ) {
			wp_send_json_error( __( 'You do not have access to this offer.', 'b2b-sales-kit' ) );
		}

		$items = get_post_meta( $offer_id, '_b2bsk_offer_items', true );
		if ( empty( $items ) ) {
			wp_send_json_error( __( 'This offer has no products.', 'b2b-sales-kit' ) );
		}

		// Add items to cart
		$added_items = 0;
		foreach ( $items as $item ) {
			$product_id = $item['product_id'];
			$quantity = $item['quantity'];
			
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}

			// Add cart item meta to link items as part of offer
			$cart_item_data = array(
				'b2bsk_offer_id'   => $offer_id,
				'b2bsk_offer_name' => get_the_title( $offer_id ),
			);

			// Always set the offer price (either override or product price)
			$offer_price = ! empty( $item['price_override'] ) ? 
				floatval( $item['price_override'] ) : 
				$product->get_price();
			
			$cart_item_data['b2bsk_offer_price'] = $offer_price;

			$cart_item_key = WC()->cart->add_to_cart( $product_id, $quantity, 0, array(), $cart_item_data );
			
			if ( $cart_item_key ) {
				$added_items++;
			}
		}

		if ( $added_items > 0 ) {
			wp_send_json_success( array(
				'message' => sprintf( _n( '%d item added to cart from offer.', '%d items added to cart from offer.', $added_items, 'b2b-sales-kit' ), $added_items ),
				'items_added' => $added_items,
			) );
		} else {
			wp_send_json_error( __( 'Failed to add offer items to cart.', 'b2b-sales-kit' ) );
		}
	}

	/**
	 * Handle emailing offer via AJAX.
	 */
	public function handle_email_offer() {
		// Verify nonce and permissions
		if ( ! check_ajax_referer( 'b2bsk_email_offer', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'b2b-sales-kit' ) );
		}

		$offer_id = absint( $_POST['offer_id'] ?? 0 );
		$recipients = sanitize_textarea_field( $_POST['email_recipients'] ?? '' );
		$subject = sanitize_text_field( $_POST['email_subject'] ?? '' );
		$message = sanitize_textarea_field( $_POST['email_message'] ?? '' );

		if ( ! $offer_id || ! $recipients || ! $subject ) {
			wp_send_json_error( __( 'Missing required fields.', 'b2b-sales-kit' ) );
		}

		$offer = get_post( $offer_id );
		if ( ! $offer ) {
			wp_send_json_error( __( 'Offer not found.', 'b2b-sales-kit' ) );
		}

		// Parse recipients
		$email_list = array_filter( array_map( 'trim', explode( "\n", $recipients ) ) );
		$valid_emails = array();

		foreach ( $email_list as $email ) {
			if ( is_email( $email ) ) {
				$valid_emails[] = $email;
			}
		}

		if ( empty( $valid_emails ) ) {
			wp_send_json_error( __( 'No valid email addresses found.', 'b2b-sales-kit' ) );
		}

		// Send emails
		$sent_count = 0;
		foreach ( $valid_emails as $email ) {
			$full_message = $message . "\n\n" . __( 'Login to your account to view this offer:', 'b2b-sales-kit' ) . "\n" . wc_get_account_endpoint_url( 'offers' );
			
			if ( wp_mail( $email, $subject, $full_message ) ) {
				$sent_count++;
			}
		}

		if ( $sent_count > 0 ) {
			wp_send_json_success( array(
				'message' => sprintf( _n( 'Offer sent to %d recipient.', 'Offer sent to %d recipients.', $sent_count, 'b2b-sales-kit' ), $sent_count ),
			) );
		} else {
			wp_send_json_error( __( 'Failed to send emails.', 'b2b-sales-kit' ) );
		}
	}

	/**
	 * Handle product search AJAX request.
	 */
	public function handle_search_products() {
		// Verify nonce and permissions - using working pattern from Dynamic Rules
		if ( ! check_ajax_referer( 'b2b_sales_kit_search_offer_products', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'b2b-sales-kit' ) );
		}

		$search_term = sanitize_text_field( $_POST['term'] ?? '' );

		// Search for products - simplified query first
		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			's'              => $search_term,
		);
		
		// If no search term, get all products for testing
		if ( empty( $search_term ) ) {
			$args['posts_per_page'] = 10;
			unset( $args['s'] );
		}

		$products = get_posts( $args );
		$results = array();

		foreach ( $products as $product ) {
			$wc_product = wc_get_product( $product->ID );
			if ( ! $wc_product ) {
				continue;
			}

			$results[] = array(
				'id'   => $product->ID,
				'text' => $product->post_title . ' (#' . $product->ID . ')' . ( $wc_product->get_sku() ? ' - SKU: ' . $wc_product->get_sku() : '' ),
				'price' => $wc_product->get_price(),
			);
		}

		wp_send_json_success( $results );
	}

	/**
	 * Handle user search AJAX request for offer visibility.
	 */
	public function handle_search_users() {
		// Verify nonce and permissions
		if ( ! check_ajax_referer( 'b2bsk_search_offer_users', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'b2b-sales-kit' ) ) );
			return;
		}

		$search_term = sanitize_text_field( $_POST['term'] ?? '' );
		$page = absint( $_POST['page'] ?? 1 );
		$per_page = 20; // Select2 recommended page size

		// Search users with pagination
		$user_query = new \WP_User_Query( array(
			'search'         => '*' . $search_term . '*',
			'search_columns' => array( 'display_name', 'user_email', 'user_login' ),
			'number'         => $per_page,
			'offset'         => ( $page - 1 ) * $per_page,
			'orderby'        => 'display_name',
			'order'          => 'ASC',
			'fields'         => array( 'ID', 'display_name', 'user_email', 'user_login' ),
		) );

		$users = $user_query->get_results();
		$total_users = $user_query->get_total();

		// Format results for Select2
		$results = array();
		foreach ( $users as $user ) {
			// Get additional user context for better selection
			$user_meta = array();
			
			if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
				$helper = b2bsk()->get_core()->get_helper();
				$is_b2b = $helper->is_b2b_user( $user->ID );
				$group_name = $helper->get_user_group_name( $user->ID );
				
				if ( $is_b2b ) {
					$user_meta[] = __( 'B2B', 'b2b-sales-kit' );
				} else {
					$user_meta[] = __( 'B2C', 'b2b-sales-kit' );
				}
				
				if ( $group_name ) {
					$user_meta[] = sprintf( __( 'Group: %s', 'b2b-sales-kit' ), $group_name );
				}
			}

			// Get order count for context
			$order_count = 0;
			if ( function_exists( 'wc_get_customer_order_count' ) ) {
				$order_count = wc_get_customer_order_count( $user->ID );
			}
			
			if ( $order_count > 0 ) {
				$user_meta[] = sprintf( _n( '%d order', '%d orders', $order_count, 'b2b-sales-kit' ), $order_count );
			}

			$results[] = array(
				'id'         => $user->ID,
				'text'       => $user->display_name . ' (' . $user->user_email . ')',
				'name'       => $user->display_name,
				'email'      => $user->user_email,
				'login'      => $user->user_login,
				'meta'       => implode( ' • ', $user_meta ),
				'order_count' => $order_count,
			);
		}

		// Select2 pagination format
		wp_send_json_success( array(
			'results'    => $results,
			'pagination' => array(
				'more' => ( $page * $per_page ) < $total_users,
			),
		) );
	}

	/**
	 * Handle marking quote as converted via AJAX.
	 */
	public function handle_mark_quote_converted() {
		// Verify nonce and permissions
		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '', 'b2bsk_quote_convert' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'b2b-sales-kit' ) ) );
		}

		$quote_id = absint( $_POST['quote_id'] ?? 0 );
		if ( ! $quote_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid quote ID.', 'b2b-sales-kit' ) ) );
		}

		// Include the Quote Request CPT class
		require_once dirname( __DIR__ ) . '/quotes/class-b2bsk-quote-request-cpt.php';
		
		// Update quote status to converted
		$updated = \B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::update_quote_request( $quote_id, array(
			'status' => 'converted_to_offer',
		) );

		if ( $updated ) {
			wp_send_json_success( array( 'message' => __( 'Quote marked as converted.', 'b2b-sales-kit' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to update quote status.', 'b2b-sales-kit' ) ) );
		}
	}

	/**
	 * Check if user can access offer.
	 *
	 * @param int $offer_id Offer ID.
	 * @param int $user_id  User ID.
	 * @return bool Whether user can access offer.
	 */
	private function can_user_access_offer( $offer_id, $user_id ) {
		$visibility_type = get_post_meta( $offer_id, '_b2bsk_offer_visibility_type', true );
		
		switch ( $visibility_type ) {
			case 'all_users':
				return true;
				
			case 'b2b_only':
				if ( ! $user_id ) {
					return false;
				}
				if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
					return b2bsk()->get_core()->get_helper()->is_b2b_user( $user_id );
				}
				return false;
				
			case 'new_users':
				if ( ! $user_id ) {
					return false;
				}
				$user = get_userdata( $user_id );
				if ( ! $user ) {
					return false;
				}
				$thirty_days_ago = date( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
				return $user->user_registered > $thirty_days_ago;
				
			case 'specific_groups':
				if ( ! $user_id ) {
					return false;
				}
				
				// Only check group eligibility if groups module is active
				if ( ! $this->is_module_active( 'groups' ) ) {
					return false; // Can't target groups if module is disabled
				}
				
				$visible_groups = get_post_meta( $offer_id, '_b2bsk_offer_visible_groups', true );
				if ( empty( $visible_groups ) ) {
					return false;
				}
				
				if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
					$user_group = b2bsk()->get_core()->get_helper()->get_user_group( $user_id );
					return $user_group && in_array( $user_group, $visible_groups, true );
				}
				return false;
				
			case 'specific_users':
				if ( ! $user_id ) {
					return false;
				}
				
				$visible_users = get_post_meta( $offer_id, '_b2bsk_offer_visible_users', true );
				if ( empty( $visible_users ) ) {
					return false;
				}
				
				$user = get_userdata( $user_id );
				if ( ! $user ) {
					return false;
				}
				
				return in_array( $user_id, $visible_users, true ) || in_array( $user->user_email, $visible_users, true );
				
			default:
				return false;
		}
	}

	/**
	 * Add offers to My Account menu.
	 *
	 * @param array $items Menu items.
	 * @return array Modified menu items.
	 */
	public function add_my_account_menu_item( $items ) {
		$new_items = array();
		
		foreach ( $items as $key => $item ) {
			$new_items[ $key ] = $item;
			
			if ( 'orders' === $key ) {
				$new_items['offers'] = __( 'Special Offers', 'b2b-sales-kit' );
			}
		}
		
		return $new_items;
	}

	/**
	 * Render offers page in My Account.
	 */
	public function render_offers_page() {
		$user_id = get_current_user_id();
		
		$offers = $this->get_offers_for_user( $user_id );
		
		?>
		<div class="b2bsk-offers woocommerce-account-offers">
			<div class="offers-header">
				<h2 class="offers-title"><?php esc_html_e( 'Special Offers', 'b2b-sales-kit' ); ?></h2>
				<p class="offers-subtitle"><?php esc_html_e( 'Exclusive deals and bundles created just for you', 'b2b-sales-kit' ); ?></p>
			</div>

			<?php if ( empty( $offers ) ) : ?>
				<div class="offers-empty-state">
					<div class="empty-state-icon">
						<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
							<path d="M12 2L2 7l10 5 10-5-10-5z"/>
							<path d="M2 17l10 5 10-5"/>
							<path d="M2 12l10 5 10-5"/>
						</svg>
					</div>
					<h3><?php esc_html_e( 'No Special Offers Yet', 'b2b-sales-kit' ); ?></h3>
					<p><?php esc_html_e( 'Check back soon for exclusive deals and special bundles created just for you.', 'b2b-sales-kit' ); ?></p>
				</div>
			<?php else : ?>
				<div class="offers-grid">
					<?php foreach ( $offers as $offer ) : ?>
						<?php $this->render_single_offer( $offer ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render a single offer card.
	 *
	 * @param WP_Post $offer The offer post object.
	 */
	private function render_single_offer( $offer ) {
		$offer_total = $this->get_offer_total_price( $offer->ID );
		$items = get_post_meta( $offer->ID, '_b2bsk_offer_items', true );
		$items_count = is_array( $items ) ? count( $items ) : 0;
		$custom_text = get_post_meta( $offer->ID, '_b2bsk_offer_custom_text', true );
		
		// Calculate savings if applicable
		$regular_total = $this->calculate_regular_total( $offer->ID );
		$savings = $regular_total > $offer_total ? $regular_total - $offer_total : 0;
		$savings_percentage = $regular_total > 0 && $savings > 0 ? round( ( $savings / $regular_total ) * 100 ) : 0;
		
		?>
		<article class="offer-card" data-offer-id="<?php echo esc_attr( $offer->ID ); ?>">
			<?php if ( $savings_percentage > 0 ) : ?>
				<div class="offer-badge">
					<span class="badge-text"><?php echo esc_html( sprintf( __( 'Save %d%%', 'b2b-sales-kit' ), $savings_percentage ) ); ?></span>
				</div>
			<?php endif; ?>
			
			<header class="offer-header">
				<h3 class="offer-title"><?php echo esc_html( $offer->post_title ); ?></h3>
				<div class="offer-meta">
					<span class="items-count"><?php echo esc_html( sprintf( _n( '%d item', '%d items', $items_count, 'b2b-sales-kit' ), $items_count ) ); ?></span>
					<span class="offer-date"><?php echo esc_html( sprintf( __( 'Created %s', 'b2b-sales-kit' ), human_time_diff( strtotime( $offer->post_date ) ) . ' ' . __( 'ago', 'b2b-sales-kit' ) ) ); ?></span>
				</div>
			</header>
			
			<?php if ( $custom_text ) : ?>
				<div class="offer-description">
					<?php echo wp_kses_post( wpautop( $custom_text ) ); ?>
				</div>
			<?php endif; ?>
			
			<div class="offer-content">
				<div class="offer-products">
					<h4 class="products-title"><?php esc_html_e( 'Included Products', 'b2b-sales-kit' ); ?></h4>
					<?php $this->render_offer_products_enhanced( $offer->ID ); ?>
				</div>
				
				<div class="offer-pricing">
					<?php if ( $savings > 0 ) : ?>
						<div class="pricing-comparison">
							<span class="regular-price"><?php echo wc_price( $regular_total ); ?></span>
							<span class="offer-price"><?php echo wc_price( $offer_total ); ?></span>
							<span class="savings-amount"><?php echo sprintf( __( 'You save %s', 'b2b-sales-kit' ), wc_price( $savings ) ); ?></span>
						</div>
					<?php else : ?>
						<div class="single-price">
							<span class="offer-price"><?php echo wc_price( $offer_total ); ?></span>
							<span class="price-label"><?php esc_html_e( 'Bundle Price', 'b2b-sales-kit' ); ?></span>
						</div>
					<?php endif; ?>
				</div>
			</div>
			
			<footer class="offer-footer">
				<button type="button" class="single_add_to_cart_button button alt" data-offer-id="<?php echo esc_attr( $offer->ID ); ?>">
					<?php esc_html_e( 'Add to Cart', 'b2b-sales-kit' ); ?>
				</button>
				<div class="offer-response" style="display: none;"></div>
			</footer>
		</article>
		<?php
	}

	/**
	 * Calculate regular total price (without offer discounts).
	 *
	 * @param int $offer_id Offer ID.
	 * @return float Regular total price.
	 */
	private function calculate_regular_total( $offer_id ) {
		$items = get_post_meta( $offer_id, '_b2bsk_offer_items', true );
		if ( ! is_array( $items ) ) {
			return 0;
		}
		
		$total = 0;
		foreach ( $items as $item ) {
			$product = wc_get_product( $item['product_id'] );
			if ( ! $product ) {
				continue;
			}
			
			$regular_price = $product->get_regular_price();
			$quantity = intval( $item['quantity'] );
			
			$total += floatval( $regular_price ) * $quantity;
		}
		
		return $total;
	}

	/**
	 * Get offers for specific user.
	 *
	 * @param int $user_id User ID.
	 * @return array Offers.
	 */
	private function get_offers_for_user( $user_id ) {
		$offers = get_posts( array(
			'post_type'      => 'b2bsk_offer',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );
		
		$available_offers = array();
		foreach ( $offers as $offer ) {
			if ( $this->can_user_access_offer( $offer->ID, $user_id ) ) {
				$available_offers[] = $offer;
			}
		}
		
		return $available_offers;
	}

	/**
	 * Render offer products list (legacy method for backwards compatibility).
	 *
	 * @param int $offer_id Offer ID.
	 */
	private function render_offer_products( $offer_id ) {
		$items = get_post_meta( $offer_id, '_b2bsk_offer_items', true );
		
		if ( empty( $items ) ) {
			echo '<p><em>' . esc_html__( 'No products in this offer.', 'b2b-sales-kit' ) . '</em></p>';
			return;
		}
		
		echo '<ul class="offer-products-list">';
		foreach ( $items as $item ) {
			$product = wc_get_product( $item['product_id'] );
			if ( ! $product ) {
				continue;
			}
			
			$price = ! empty( $item['price_override'] ) ? $item['price_override'] : $product->get_price();
			
			echo '<li>';
			echo esc_html( $product->get_name() );
			echo ' (Qty: ' . esc_html( $item['quantity'] ) . ')';
			echo ' - ' . wc_price( $price );
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Render enhanced offer products list with better styling.
	 *
	 * @param int $offer_id Offer ID.
	 */
	private function render_offer_products_enhanced( $offer_id ) {
		$items = get_post_meta( $offer_id, '_b2bsk_offer_items', true );
		
		if ( empty( $items ) ) {
			echo '<div class="products-empty">';
			echo '<p>' . esc_html__( 'No products in this offer.', 'b2b-sales-kit' ) . '</p>';
			echo '</div>';
			return;
		}
		
		echo '<div class="products-list">';
		foreach ( $items as $item ) {
			$product = wc_get_product( $item['product_id'] );
			if ( ! $product ) {
				continue;
			}
			
			$price = ! empty( $item['price_override'] ) ? $item['price_override'] : $product->get_price();
			$regular_price = $product->get_regular_price();
			$quantity = intval( $item['quantity'] );
			$item_total = $price * $quantity;
			
			echo '<div class="product-item">';
			
			// Product image
			$image = wp_get_attachment_image_src( get_post_thumbnail_id( $product->get_id() ), 'woocommerce_gallery_thumbnail' );
			if ( $image ) {
				echo '<div class="product-image">';
				echo '<img src="' . esc_attr( $image[0] ) . '" alt="' . esc_attr( $product->get_name() ) . '" loading="lazy" />';
				echo '</div>';
			} else {
				echo '<div class="product-image product-placeholder">';
				echo '<svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">';
				echo '<rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>';
				echo '<circle cx="8.5" cy="8.5" r="1.5"/>';
				echo '<polyline points="21,15 16,10 5,21"/>';
				echo '</svg>';
				echo '</div>';
			}
			
			echo '<div class="product-details">';
			echo '<h5 class="product-name">' . esc_html( $product->get_name() ) . '</h5>';
			
			// SKU if available
			$sku = $product->get_sku();
			if ( $sku ) {
				echo '<span class="product-sku">' . esc_html( sprintf( __( 'SKU: %s', 'b2b-sales-kit' ), $sku ) ) . '</span>';
			}
			
			echo '<div class="product-pricing">';
			
			// Show pricing comparison if there's a discount
			if ( ! empty( $item['price_override'] ) && $regular_price > $price ) {
				echo '<span class="price-comparison">';
				echo '<span class="regular-price">' . wc_price( $regular_price ) . '</span>';
				echo '<span class="offer-price">' . wc_price( $price ) . '</span>';
				echo '</span>';
			} else {
				echo '<span class="single-price">' . wc_price( $price ) . '</span>';
			}
			
			echo '</div>';
			echo '</div>';
			
			echo '<div class="product-quantity">';
			echo '<span class="qty-label">' . esc_html__( 'Qty:', 'b2b-sales-kit' ) . '</span>';
			echo '<span class="qty-value">' . esc_html( $quantity ) . '</span>';
			echo '</div>';
			
			echo '<div class="product-total">';
			echo '<span class="total-label">' . esc_html__( 'Total:', 'b2b-sales-kit' ) . '</span>';
			echo '<span class="total-value">' . wc_price( $item_total ) . '</span>';
			echo '</div>';
			
			echo '</div>'; // .product-item
		}
		echo '</div>'; // .products-list
	}

	/**
	 * Modify cart item name for offer items.
	 *
	 * @param string $name         Item name.
	 * @param array  $cart_item    Cart item data.
	 * @param string $cart_item_key Cart item key.
	 * @return string Modified name.
	 */
	public function modify_cart_item_name( $name, $cart_item, $cart_item_key ) {
		if ( isset( $cart_item['b2bsk_offer_id'] ) ) {
			$offer_name = $cart_item['b2bsk_offer_name'] ?? '';
			if ( $offer_name ) {
				$name .= '<br><small>' . sprintf( __( 'From offer: %s', 'b2b-sales-kit' ), esc_html( $offer_name ) ) . '</small>';
			}
		}
		
		return $name;
	}

	/**
	 * Modify cart item price for offer items.
	 *
	 * @param string $price        Price HTML.
	 * @param array  $cart_item    Cart item data.
	 * @param string $cart_item_key Cart item key.
	 * @return string Modified price.
	 */
	public function modify_cart_item_price( $price, $cart_item, $cart_item_key ) {
		if ( isset( $cart_item['b2bsk_offer_price'] ) ) {
			$offer_price = floatval( $cart_item['b2bsk_offer_price'] );
			$regular_price = floatval( $cart_item['data']->get_regular_price() );
			
			// Show original price with strikethrough if there's a discount
			if ( $regular_price > $offer_price ) {
				return '<del>' . wc_price( $regular_price ) . '</del> <span class="offer-price">' . wc_price( $offer_price ) . '</span>';
			} else {
				return wc_price( $offer_price );
			}
		}
		
		return $price;
	}

	/**
	 * Modify actual product prices for cart calculation.
	 * This is critical for correct subtotal and total calculations.
	 *
	 * @param WC_Cart $cart The cart object.
	 */
	public function modify_cart_item_prices_for_calculation( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( isset( $cart_item['b2bsk_offer_price'] ) ) {
				$offer_price = floatval( $cart_item['b2bsk_offer_price'] );
				
				// Only modify if price hasn't been set to this value already
				if ( $cart_item['data']->get_price() !== $offer_price ) {
					$cart_item['data']->set_price( $offer_price );
				}
			}
		}
	}

	/**
	 * Modify cart item subtotal to show savings.
	 *
	 * @param string $subtotal     Subtotal HTML.
	 * @param array  $cart_item    Cart item data.
	 * @param string $cart_item_key Cart item key.
	 * @return string Modified subtotal.
	 */
	public function modify_cart_item_subtotal( $subtotal, $cart_item, $cart_item_key ) {
		if ( isset( $cart_item['b2bsk_offer_price'] ) ) {
			$offer_price = floatval( $cart_item['b2bsk_offer_price'] );
			$regular_price = floatval( $cart_item['data']->get_regular_price() );
			$quantity = intval( $cart_item['quantity'] );
			
			$offer_subtotal = $offer_price * $quantity;
			$regular_subtotal = $regular_price * $quantity;
			
			// Show savings if there's a discount
			if ( $regular_subtotal > $offer_subtotal ) {
				$savings = $regular_subtotal - $offer_subtotal;
				$subtotal = '<del>' . wc_price( $regular_subtotal ) . '</del> ';
				$subtotal .= '<span class="offer-subtotal">' . wc_price( $offer_subtotal ) . '</span>';
				$subtotal .= '<br><small class="offer-savings">' . sprintf( __( 'You save: %s', 'b2b-sales-kit' ), wc_price( $savings ) ) . '</small>';
			} else {
				$subtotal = wc_price( $offer_subtotal );
			}
		}
		
		return $subtotal;
	}

	/**
	 * Display total offer savings in cart totals.
	 */
	public function display_offer_savings_in_cart() {
		$cart = WC()->cart;
		if ( ! $cart ) {
			return;
		}

		$total_savings = 0;
		$has_offer_items = false;

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( isset( $cart_item['b2bsk_offer_price'] ) ) {
				$has_offer_items = true;
				$offer_price = floatval( $cart_item['b2bsk_offer_price'] );
				$regular_price = floatval( $cart_item['data']->get_regular_price() );
				$quantity = intval( $cart_item['quantity'] );
				
				if ( $regular_price > $offer_price ) {
					$total_savings += ( $regular_price - $offer_price ) * $quantity;
				}
			}
		}

		if ( $has_offer_items && $total_savings > 0 ) {
			?>
			<tr class="offer-savings-total">
				<th><?php esc_html_e( 'Special Offer Savings:', 'b2b-sales-kit' ); ?></th>
				<td data-title="<?php esc_attr_e( 'Special Offer Savings', 'b2b-sales-kit' ); ?>">
					<strong class="savings-amount">-<?php echo wc_price( $total_savings ); ?></strong>
				</td>
			</tr>
			<?php
		}
	}

	/**
	 * Handle quote prefill for offers.
	 */
	public function handle_quote_prefill_action() {
		global $pagenow;
		
		if ( 'post-new.php' !== $pagenow || ! isset( $_GET['post_type'] ) || 'b2bsk_offer' !== $_GET['post_type'] ) {
			return;
		}
		
		// Check for new quote system first
		$source_quote_id = absint( $_GET['source_quote_id'] ?? 0 );
		if ( $source_quote_id ) {
			$this->handle_quote_prefill( $source_quote_id );
			return;
		}
		
		// Check for group targeting from Command Center
		$target_group_id = absint( $_GET['target_group_id'] ?? 0 );
		if ( $target_group_id ) {
			$this->handle_group_prefill( $target_group_id );
			return;
		}
	}

	/**
	 * Handle prefill from new quote request CPT.
	 *
	 * @param int $quote_id Quote request ID.
	 */
	private function handle_quote_prefill( $quote_id ) {
		// Include the Quote Request CPT class
		require_once dirname( __DIR__ ) . '/quotes/class-b2bsk-quote-request-cpt.php';
		
		$quote_data = \B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::get_quote_request( $quote_id );
		if ( ! $quote_data ) {
			return;
		}
		
		// Pre-fill offer based on quote request
		add_action( 'admin_footer', function() use ( $quote_id, $quote_data ) {
			$user_name = $quote_data['user_name'];
			$user_id = $quote_data['user_id'];
			$quote_items = $quote_data['items'];
			
			?>
			<script>
			jQuery(document).ready(function($) {
				// Set title
				$('#title').val('<?php echo esc_js( sprintf( __( 'Quote Response for %s', 'b2b-sales-kit' ), $user_name ) ); ?>');
				
				// Set visibility to specific user
				$('#offer_visibility_type').val('specific_users').trigger('change');
				
				<?php if ( $user_id ) : ?>
				$('textarea[name="offer_visible_users"]').val('<?php echo esc_js( $user_id ); ?>');
				<?php endif; ?>
				
				// Add products from quote if available
				<?php if ( ! empty( $quote_items ) ) : ?>
					<?php foreach ( $quote_items as $index => $item ) : ?>
						// Add product row and populate it
						setTimeout(function() {
							$('#add-offer-item').trigger('click');
							var $lastRow = $('.offer-item-row').last();
							$lastRow.find('.product-select').append('<option value="<?php echo esc_js( $item['product_id'] ); ?>" selected><?php echo esc_js( $item['product_name'] ); ?></option>');
							$lastRow.find('.quantity-input').val(<?php echo esc_js( $item['quantity'] ); ?>);
							
							<?php if ( ! empty( $item['price'] ) ) : ?>
							$lastRow.find('.price-override-input').val(<?php echo esc_js( $item['price'] ); ?>);
							<?php endif; ?>
						}, <?php echo ( $index * 100 ); ?>);
					<?php endforeach; ?>
				<?php endif; ?>
				
				// Mark quote as converted
				$.post(ajaxurl, {
					action: 'b2bsk_mark_quote_converted',
					quote_id: <?php echo esc_js( $quote_id ); ?>,
					nonce: '<?php echo wp_create_nonce( 'b2bsk_quote_convert' ); ?>'
				});
			});
			</script>
			<?php
		} );
	}

	/**
	 * Handle group prefill from Command Center.
	 *
	 * @param int $group_id Group ID.
	 */
	private function handle_group_prefill( $group_id ) {
		$group = get_post( $group_id );
		if ( ! $group || 'b2bsk_group' !== $group->post_type ) {
			return;
		}

		// Store prefill data to be used during script enqueue
		$this->prefill_data = array(
			'type' => 'group',
			'group_id' => $group_id,
			'group_name' => $group->post_title,
			'visibility_type' => 'specific_groups',
			'visible_groups' => array( $group_id ),
			'message' => sprintf(
				/* translators: %s: group name */
				__( 'Creating offer for the %s group. Group targeting has been pre-selected.', 'b2b-sales-kit' ),
				$group->post_title
			),
		);

		// Add admin notice
		add_action( 'admin_notices', function() use ( $group ) {
			?>
			<div class="notice notice-info is-dismissible">
				<p>
					<?php
					printf(
						/* translators: %s: group name */
						esc_html__( 'Creating a new offer for the %s group. The group targeting has been automatically configured.', 'b2b-sales-kit' ),
						'<strong>' . esc_html( $group->post_title ) . '</strong>'
					);
					?>
				</p>
			</div>
			<?php
		} );
	}



	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_admin_scripts( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		
		$screen = get_current_screen();
		if ( ! $screen || 'b2bsk_offer' !== $screen->post_type ) {
			return;
		}
		
		// Enqueue Select2 from WordPress core or CDN fallback
		if ( ! wp_script_is( 'select2', 'registered' ) ) {
			wp_register_script(
				'select2',
				'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js',
				array( 'jquery' ),
				'4.1.0',
				true
			);
			wp_register_style(
				'select2',
				'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css',
				array(),
				'4.1.0'
			);
		}
		
		wp_enqueue_script( 'select2' );
		wp_enqueue_style( 'select2' );
		
		wp_enqueue_script(
			'b2bsk-offers-admin',
			plugin_dir_url( __FILE__ ) . 'assets/offers-admin.js',
			array( 'jquery', 'select2' ),
			'1.1.0', // Added Select2 user search functionality
			true
		);
		
		wp_localize_script( 'b2bsk-offers-admin', 'b2bsk_admin', array(
			'ajax_url'      => admin_url( 'admin-ajax.php' ),
			'nonce'         => wp_create_nonce( 'b2bsk_admin' ),
			'nonces'        => array(
				'search_offer_products' => wp_create_nonce( 'b2b_sales_kit_search_offer_products' ),
				'search_offer_users'    => wp_create_nonce( 'b2bsk_search_offer_users' ),
				'email_offer'           => wp_create_nonce( 'b2bsk_email_offer' ),
			),
		) );
		
		// Add prefill data if available
		if ( ! empty( $this->prefill_data ) ) {
			wp_localize_script( 'b2bsk-offers-admin', 'b2bsk_offer_prefill', $this->prefill_data );
		}
		
		wp_enqueue_style(
			'b2bsk-offers-admin',
			plugin_dir_url( __FILE__ ) . 'assets/offers-admin.css',
			array(),
			'1.1.0' // Added Select2 user search styling
		);
	}

	/**
	 * Enqueue frontend scripts.
	 */
	public function enqueue_frontend_scripts() {
		if ( is_account_page() ) {
			wp_enqueue_script(
				'b2bsk-offers',
				B2B_SALES_KIT_URL . 'assets/offers.js',
				array( 'jquery' ),
				'1.0.0',
				true
			);
			
			wp_localize_script( 'b2bsk-offers', 'b2bsk_offers', array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_add_offer' ),
			) );
			
			wp_enqueue_style(
				'b2bsk-offers',
				plugin_dir_url( __FILE__ ) . 'assets/offers.css',
				array(),
				'2.0.0'
			);
		}
	}

	/**
	 * Setup default settings.
	 */
	private function setup_default_settings() {
		// Set up default offer settings if needed
		$default_settings = array(
			'offers_enabled' => 'yes',
			'offer_notifications_enabled' => 'yes',
		);

		$existing_settings = get_option( 'b2b_sales_kit_offers_settings', array() );
		$settings = wp_parse_args( $existing_settings, $default_settings );
		update_option( 'b2b_sales_kit_offers_settings', $settings );
	}

	/**
	 * Clean up offer-related caches.
	 */
	private function cleanup_offer_caches() {
		// Clear any offer-related transients
		global $wpdb;
		$pattern = 'b2bsk_offer_%';
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			"_transient_$pattern"
		) );
		
		// Clear site transients as well
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			"_site_transient_$pattern"
		) );
	}

	/**
	 * Add group targeting options when groups module is active.
	 *
	 * @param array $options Existing targeting options.
	 * @return array Modified options.
	 */
	public function add_group_targeting_options( $options ) {
		if ( $this->is_module_active( 'groups' ) ) {
			$options['specific_groups'] = __( 'Specific Groups', 'b2b-sales-kit' );
		}
		return $options;
	}

	/**
	 * Send group notifications when offer is activated.
	 *
	 * @param int   $offer_id Offer ID.
	 * @param array $user_ids User IDs to notify.
	 */
	public function send_group_notifications( $offer_id, $user_ids ) {
		// Enhanced notification system that leverages group information
		if ( ! $this->is_module_active( 'groups' ) ) {
			return;
		}

		// Send targeted notifications based on user groups
		foreach ( $user_ids as $user_id ) {
			$user_group = '';
			if ( function_exists('b2bsk') && method_exists( b2bsk(), 'helper' ) ) {
				$user_group = b2bsk()->get_core()->get_helper()->get_user_group_name( $user_id );
			}

			// Trigger email notification with group context
			do_action( 'b2bsk_new_offer', $offer_id, $user_id, $user_group );
		}
	}
}
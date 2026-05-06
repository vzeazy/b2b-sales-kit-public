<?php
/**
 * Visibility Admin Class
 *
 * Handles admin interface for visibility settings and product metaboxes.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Visibility/Admin
 */

namespace B2BSalesKit\Modules\Visibility;

use B2BSalesKit\Core\B2BSK_Helper;
use B2BSalesKit\Modules\Visibility\API\Visibility_Policy;

/**
 * Visibility admin class.
 */
class B2BSK_Visibility_Admin {

	/**
	 * Initialize admin functionality.
	 */
	public function init() {
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks.
	 */
	private function init_hooks() {
		// Admin menu pages.
		add_action( 'admin_menu', array( $this, 'register_admin_menu' ), 25 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_b2bsk_visibility_manager_get_products', array( $this, 'ajax_get_products' ) );
		add_action( 'wp_ajax_b2bsk_visibility_manager_toggle', array( $this, 'ajax_toggle_visibility' ) );
		add_action( 'wp_ajax_b2bsk_visibility_manager_bulk_toggle', array( $this, 'ajax_bulk_toggle_visibility' ) );
		add_action( 'wp_ajax_b2bsk_visibility_inspect', array( $this, 'ajax_inspect_visibility' ) );

		// Product edit page metaboxes
		add_action( 'add_meta_boxes', array( $this, 'add_product_metaboxes' ) );
		add_action( 'save_post_product', array( $this, 'save_product_visibility_meta' ), 10, 2 );
		
		// Category edit page fields
		add_action( 'product_cat_add_form_fields', array( $this, 'add_category_visibility_fields' ) );
		add_action( 'product_cat_edit_form_fields', array( $this, 'edit_category_visibility_fields' ) );
		add_action( 'edited_product_cat', array( $this, 'save_category_visibility_meta' ) );
		add_action( 'create_product_cat', array( $this, 'save_category_visibility_meta' ) );
		
		// Settings page integration
		add_filter( 'b2bsk_settings_tabs', array( $this, 'add_settings_tab' ) );
		add_action( 'b2bsk_settings_visibility', array( $this, 'render_visibility_settings' ) );
		add_action( 'admin_init', array( $this, 'register_visibility_settings' ) );
		
		// Admin notices
		add_action( 'admin_notices', array( $this, 'display_admin_notices' ) );
	}

	/**
	 * Register Visibility Manager admin pages.
	 *
	 * @return void
	 */
	public function register_admin_menu() {
		add_submenu_page(
			'b2b-sales-kit',
			__( 'Visibility Manager', 'b2b-sales-kit' ),
			__( 'Visibility Manager', 'b2b-sales-kit' ),
			'manage_woocommerce',
			'b2bsk-visibility-manager',
			array( $this, 'render_visibility_manager_page' )
		);
	}

	/**
	 * Render Visibility Manager page (group-centric table view).
	 *
	 * @return void
	 */
	public function render_visibility_manager_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Insufficient permissions', 'b2b-sales-kit' ) );
		}

		$group_id   = isset( $_GET['group_id'] ) ? $this->normalize_group_context( wp_unslash( $_GET['group_id'] ) ) : 'b2c';
		$groups     = $this->get_available_groups();
		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		$admin = ( function_exists( 'b2bsk' ) && b2bsk()->get_core() ) ? b2bsk()->get_core()->get_admin() : null;
		if ( $admin && method_exists( $admin, 'render_admin_page_shell' ) ) {
			$admin->render_admin_page_shell( 'visibility-manager', __( 'Visibility Manager', 'b2b-sales-kit' ) );
		} else {
			?>
			<div class="wrap b2bsk-admin b2bsk-visibility-manager">
				<h1 class="wp-heading-inline"><?php esc_html_e( 'Visibility Manager', 'b2b-sales-kit' ); ?></h1>
				<hr class="wp-header-end">
			<?php
		}
		?>
		<div class="b2bsk-content-widget-full visibility-manager-interface" data-context-type="group" data-context-id="<?php echo esc_attr( $group_id ); ?>">
			<div class="content-header">
				<h3><?php esc_html_e( 'Catalog Visibility', 'b2b-sales-kit' ); ?></h3>
				<p><?php esc_html_e( 'Manage which products are visible to each customer group. Select a group to review and control product visibility.', 'b2b-sales-kit' ); ?></p>
			</div>
			<div class="content-body">
				<div class="tablenav top">
					<div class="alignleft actions">
						<select id="visibility-filter-group">
							<option value="b2c" <?php selected( 'b2c', $group_id ); ?>><?php esc_html_e( 'B2C / Retail (and Guests)', 'b2b-sales-kit' ); ?></option>
							<?php foreach ( $groups as $group ) : ?>
								<option value="<?php echo esc_attr( (string) $group->ID ); ?>" <?php selected( (string) $group->ID, $group_id ); ?>><?php echo esc_html( $group->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
						<select id="visibility-filter-category">
							<option value=""><?php esc_html_e( 'All Categories', 'b2b-sales-kit' ); ?></option>
							<?php if ( ! is_wp_error( $categories ) ) : ?>
								<?php foreach ( $categories as $category ) : ?>
									<option value="<?php echo esc_attr( (string) $category->term_id ); ?>"><?php echo esc_html( $category->name ); ?></option>
								<?php endforeach; ?>
							<?php endif; ?>
						</select>
						<select id="visibility-filter-status">
							<option value=""><?php esc_html_e( 'All Statuses', 'b2b-sales-kit' ); ?></option>
							<option value="visible"><?php esc_html_e( 'Visible Only', 'b2b-sales-kit' ); ?></option>
							<option value="hidden"><?php esc_html_e( 'Hidden Only', 'b2b-sales-kit' ); ?></option>
						</select>
						<input type="search" id="visibility-search" placeholder="<?php esc_attr_e( 'Search by product name or SKU...', 'b2b-sales-kit' ); ?>" />
						<button type="button" class="button" id="visibility-filter-btn"><?php esc_html_e( 'Filter', 'b2b-sales-kit' ); ?></button>
					</div>
					<div class="alignright actions">
						<select id="visibility-bulk-action">
							<option value=""><?php esc_html_e( 'Bulk Actions', 'b2b-sales-kit' ); ?></option>
							<option value="show"><?php esc_html_e( 'Show selected', 'b2b-sales-kit' ); ?></option>
							<option value="hide"><?php esc_html_e( 'Hide selected', 'b2b-sales-kit' ); ?></option>
						</select>
						<button type="button" class="button" id="visibility-bulk-apply" disabled><?php esc_html_e( 'Apply', 'b2b-sales-kit' ); ?></button>
						<span class="visibility-selected-count" id="visibility-selected-count"></span>
						<span class="displaying-num" id="visibility-item-count"></span>
					</div>
				</div>

				<table class="wp-list-table widefat fixed striped visibility-manager-table">
					<thead>
						<tr>
							<th class="check-column">
								<input type="checkbox" id="visibility-select-all" />
							</th>
							<th><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'SKU', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Category', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Visibility', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
						</tr>
					</thead>
					<tbody id="visibility-products-list">
						<tr>
							<td colspan="6" class="loading">
								<span class="spinner is-active"></span>
								<?php esc_html_e( 'Loading products...', 'b2b-sales-kit' ); ?>
							</td>
						</tr>
					</tbody>
				</table>

				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<span class="pagination-links" id="visibility-pagination"></span>
					</div>
				</div>
			</div>
		</div>

		<div id="visibility-inspector-modal" style="display:none;" title="<?php esc_attr_e( 'Visibility Inspector', 'b2b-sales-kit' ); ?>">
			<div class="visibility-inspector-content"></div>
		</div>
		<?php
		if ( $admin && method_exists( $admin, 'render_admin_page_footer' ) ) {
			$admin->render_admin_page_footer();
		} else {
			echo '</div>';
		}
	}

	/**
	 * Enqueue assets for Visibility Manager admin page.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'b2b-sales-kit_page_b2bsk-visibility-manager' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script(
			'b2bsk-visibility-manager',
			B2B_SALES_KIT_URL . 'assets/js/admin/visibility-manager.js',
			array( 'jquery', 'jquery-ui-dialog' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_enqueue_style(
			'b2bsk-visibility-manager',
			B2B_SALES_KIT_URL . 'assets/css/admin/visibility-manager.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		wp_enqueue_style( 'wp-jquery-ui-dialog' );

		wp_localize_script(
			'b2bsk-visibility-manager',
			'b2bsk_visibility_manager',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_visibility_manager' ),
 					'strings'  => array(
 						'loading'      => __( 'Loading products...', 'b2b-sales-kit' ),
						'no_products'  => __( 'No products found.', 'b2b-sales-kit' ),
 						'updated'      => __( 'Visibility updated.', 'b2b-sales-kit' ),
 						'bulk_updated' => __( 'Bulk visibility update completed.', 'b2b-sales-kit' ),
 						'error'        => __( 'An error occurred.', 'b2b-sales-kit' ),
 						'confirm_hide' => __( 'Hide this product from the selected group?', 'b2b-sales-kit' ),
 						'confirm_bulk_hide' => __( 'Hide selected products from the selected group?', 'b2b-sales-kit' ),
 						'select_items' => __( 'Select one or more products first.', 'b2b-sales-kit' ),
						'selected'     => __( 'selected', 'b2b-sales-kit' ),
						'item'         => __( 'item', 'b2b-sales-kit' ),
						'items'        => __( 'items', 'b2b-sales-kit' ),
						'pagination_of' => __( 'of', 'b2b-sales-kit' ),
						'product_id'   => __( 'Product ID', 'b2b-sales-kit' ),
						'context'      => __( 'Context', 'b2b-sales-kit' ),
						'evaluation_reasons' => __( 'Evaluation Reasons', 'b2b-sales-kit' ),
						'evaluation_steps'   => __( 'Evaluation Steps', 'b2b-sales-kit' ),
						'raw_meta_snapshot'  => __( 'Raw Meta Snapshot', 'b2b-sales-kit' ),
 					),
 				)
 		);
 	}

	/**
	 * AJAX: Get products for visibility manager.
	 *
	 * @return void
	 */
	public function ajax_get_products() {
		check_ajax_referer( 'b2bsk_visibility_manager', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$policy = $this->get_visibility_policy();
		if ( ! $policy ) {
			wp_send_json_error( array( 'message' => __( 'Visibility policy service unavailable.', 'b2b-sales-kit' ) ) );
		}

		$group_id      = isset( $_POST['group_id'] ) ? $this->normalize_group_context( wp_unslash( $_POST['group_id'] ) ) : 'b2c';
		$category_id   = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
		$status_filter = isset( $_POST['status_filter'] ) ? sanitize_text_field( wp_unslash( $_POST['status_filter'] ) ) : '';
		$search        = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$paged         = isset( $_POST['paged'] ) ? max( 1, absint( $_POST['paged'] ) ) : 1;
		$per_page      = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 20;
		$per_page      = min( max( 1, $per_page ), 100 );

		if ( ! in_array( $status_filter, array( '', 'visible', 'hidden' ), true ) ) {
			$status_filter = '';
		}

		$query_args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'orderby'        => 'title',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'posts_per_page' => '' === $status_filter ? $per_page : -1,
			'paged'          => '' === $status_filter ? $paged : 1,
		);

		if ( '' !== $search ) {
			$query_args['s'] = $search;
		}

		if ( $category_id ) {
			$query_args['tax_query'] = array(
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => $category_id,
				),
			);
		}

		$product_query = new \WP_Query( $query_args );
		$product_ids   = array_map( 'absint', $product_query->posts );
		$total_items   = (int) $product_query->found_posts;
		$total_pages   = (int) $product_query->max_num_pages;

		if ( '' !== $status_filter ) {
			$matching_ids = array();
			foreach ( $product_ids as $candidate_id ) {
				$is_visible = $policy->is_visible_to_group( $candidate_id, $group_id );
				if ( ( 'visible' === $status_filter && $is_visible ) || ( 'hidden' === $status_filter && ! $is_visible ) ) {
					$matching_ids[] = $candidate_id;
				}
			}

			$total_items = count( $matching_ids );
			$total_pages = $total_items > 0 ? (int) ceil( $total_items / $per_page ) : 1;
			$offset      = ( $paged - 1 ) * $per_page;
			$product_ids = array_slice( $matching_ids, $offset, $per_page );
		}

		$html = '';
		if ( empty( $product_ids ) ) {
			$html = '<tr><td colspan="6" class="no-products">' . esc_html__( 'No products found.', 'b2b-sales-kit' ) . '</td></tr>';
		} else {
			ob_start();
			foreach ( $product_ids as $product_id ) {
				$product = wc_get_product( $product_id );
				if ( ! $product ) {
					continue;
				}

				$this->render_product_row( $product, $group_id, $policy );
			}
			$html = ob_get_clean();
		}

		wp_send_json_success(
			array(
				'html'       => $html,
				'pagination' => array(
					'total_items'  => $total_items,
					'total_pages'  => max( 1, $total_pages ),
					'current_page' => max( 1, $paged ),
					'per_page'     => $per_page,
				),
			)
		);
	}

	/**
	 * AJAX: Toggle product visibility for selected group.
	 *
	 * @return void
	 */
	public function ajax_toggle_visibility() {
		check_ajax_referer( 'b2bsk_visibility_manager', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$policy = $this->get_visibility_policy();
		if ( ! $policy ) {
			wp_send_json_error( array( 'message' => __( 'Visibility policy service unavailable.', 'b2b-sales-kit' ) ) );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$group_id   = isset( $_POST['group_id'] ) ? $this->normalize_group_context( wp_unslash( $_POST['group_id'] ) ) : 'b2c';
		$action     = isset( $_POST['visibility_action'] ) ? sanitize_text_field( wp_unslash( $_POST['visibility_action'] ) ) : '';

		if ( ! $product_id || ! in_array( $action, array( 'show', 'hide' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request data.', 'b2b-sales-kit' ) ) );
		}

		$policy->apply_admin_group_visibility_change( $product_id, $group_id, $action );
		$policy->clear_cache_for_product( $product_id );

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			wp_send_json_error( array( 'message' => __( 'Product not found.', 'b2b-sales-kit' ) ) );
		}

		ob_start();
		$this->render_product_row( $product, $group_id, $policy );
		$row_html = ob_get_clean();

		wp_send_json_success(
			array(
				'message'  => __( 'Visibility updated.', 'b2b-sales-kit' ),
				'row_html' => $row_html,
			)
		);
	}

	/**
	 * AJAX: Bulk toggle visibility for selected products.
	 *
	 * @return void
	 */
	public function ajax_bulk_toggle_visibility() {
		check_ajax_referer( 'b2bsk_visibility_manager', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$policy = $this->get_visibility_policy();
		if ( ! $policy ) {
			wp_send_json_error( array( 'message' => __( 'Visibility policy service unavailable.', 'b2b-sales-kit' ) ) );
		}

		$group_id    = isset( $_POST['group_id'] ) ? $this->normalize_group_context( wp_unslash( $_POST['group_id'] ) ) : 'b2c';
		$action      = isset( $_POST['visibility_action'] ) ? sanitize_text_field( wp_unslash( $_POST['visibility_action'] ) ) : '';
		$product_ids = isset( $_POST['product_ids'] ) && is_array( $_POST['product_ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['product_ids'] ) ) ) ) ) : array();

		if ( ! in_array( $action, array( 'show', 'hide' ), true ) || empty( $product_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request data.', 'b2b-sales-kit' ) ) );
		}

		$product_ids = array_slice( $product_ids, 0, 500 );
		$rows        = array();
		$updated     = 0;

		foreach ( $product_ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}

			$policy->apply_admin_group_visibility_change( $product_id, $group_id, $action );
			ob_start();
			$this->render_product_row( $product, $group_id, $policy );
			$rows[ (string) $product_id ] = ob_get_clean();
			$updated++;
		}

		if ( $updated > 0 ) {
			$policy->clear_cache_for_product( $product_ids[0] );
		}

		wp_send_json_success(
			array(
				'message'       => __( 'Bulk visibility update completed.', 'b2b-sales-kit' ),
				'updated_count' => $updated,
				'rows'          => $rows,
			)
		);
	}

	/**
	 * AJAX: Inspect visibility for product + group context.
	 *
	 * @return void
	 */
	public function ajax_inspect_visibility() {
		check_ajax_referer( 'b2bsk_visibility_manager', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'b2b-sales-kit' ) ) );
		}

		$policy = $this->get_visibility_policy();
		if ( ! $policy ) {
			wp_send_json_error( array( 'message' => __( 'Visibility policy service unavailable.', 'b2b-sales-kit' ) ) );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$group_id   = isset( $_POST['group_id'] ) ? $this->normalize_group_context( wp_unslash( $_POST['group_id'] ) ) : 'b2c';

		if ( ! $product_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'b2b-sales-kit' ) ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			wp_send_json_error( array( 'message' => __( 'Product not found.', 'b2b-sales-kit' ) ) );
		}

		$explanation = $policy->explain_visibility( $product_id, $group_id, 'group' );
		$state       = isset( $explanation['state'] ) ? $explanation['state'] : Visibility_Policy::VISIBLE_GLOBAL;
		$reason_keys = isset( $explanation['reasons'] ) && is_array( $explanation['reasons'] ) ? $explanation['reasons'] : array();

		$state_map = array(
			Visibility_Policy::VISIBLE_GLOBAL   => array(
				'key'   => 'visible',
				'label' => __( 'Visible (no restrictions)', 'b2b-sales-kit' ),
				'class' => 'visible',
			),
			Visibility_Policy::VISIBLE_EXPLICIT => array(
				'key'   => 'visible',
				'label' => __( 'Visible (explicitly allowed)', 'b2b-sales-kit' ),
				'class' => 'visible',
			),
			Visibility_Policy::HIDDEN_EXPLICIT  => array(
				'key'   => 'hidden',
				'label' => __( 'Hidden (explicitly denied)', 'b2b-sales-kit' ),
				'class' => 'hidden',
			),
			Visibility_Policy::HIDDEN_IMPLICIT  => array(
				'key'   => 'hidden',
				'label' => __( 'Hidden (not on allowlist)', 'b2b-sales-kit' ),
				'class' => 'hidden',
			),
			Visibility_Policy::HIDDEN_CATEGORY  => array(
				'key'   => 'hidden',
				'label' => __( 'Hidden (category restriction)', 'b2b-sales-kit' ),
				'class' => 'hidden',
			),
		);
		$state_data = isset( $state_map[ $state ] ) ? $state_map[ $state ] : $state_map[ Visibility_Policy::VISIBLE_GLOBAL ];

		$reason_map = array(
			'_b2bsk_b2b_only'     => array(
				'icon'     => 'dashicons-businessperson',
				'label'    => __( 'Product is set to B2B Users Only', 'b2b-sales-kit' ),
				'detail'   => __( 'Retail/B2C contexts are blocked by the product-level B2B-only flag.', 'b2b-sales-kit' ),
				'meta_key' => '_b2bsk_b2b_only',
			),
			'_b2bsk_b2c_only'     => array(
				'icon'     => 'dashicons-groups',
				'label'    => __( 'Product is set to B2C Users Only', 'b2b-sales-kit' ),
				'detail'   => __( 'B2B group contexts are blocked by the product-level B2C-only flag.', 'b2b-sales-kit' ),
				'meta_key' => '_b2bsk_b2c_only',
			),
			'denylist_hit'        => array(
				'icon'     => 'dashicons-hidden',
				'label'    => __( 'Denied by group denylist', 'b2b-sales-kit' ),
				'detail'   => __( 'This group is explicitly hidden for the selected product.', 'b2b-sales-kit' ),
				'meta_key' => '_b2bsk_hidden_groups',
			),
			'allowlist_implicit'  => array(
				'icon'     => 'dashicons-lock',
				'label'    => __( 'Not present on allowlist', 'b2b-sales-kit' ),
				'detail'   => __( 'The product is in allowlist mode and this group is not listed.', 'b2b-sales-kit' ),
				'meta_key' => '_b2bsk_allowed_groups',
			),
			'category_restriction' => array(
				'icon'     => 'dashicons-category',
				'label'    => __( 'Category restriction applies', 'b2b-sales-kit' ),
				'detail'   => __( 'A restricted category on this product blocks visibility for this group.', 'b2b-sales-kit' ),
				'meta_key' => '_b2bsk_restricted_groups',
			),
			'default_visible'     => array(
				'icon'     => 'dashicons-yes-alt',
				'label'    => __( 'No restrictions found', 'b2b-sales-kit' ),
				'detail'   => __( 'No product or category restriction blocks this group context.', 'b2b-sales-kit' ),
				'meta_key' => '',
			),
			'explicit_hide'       => array(
				'icon'     => 'dashicons-hidden',
				'label'    => __( 'Explicitly hidden', 'b2b-sales-kit' ),
				'detail'   => __( 'The selected group is hidden by product visibility configuration.', 'b2b-sales-kit' ),
				'meta_key' => '_b2bsk_hidden_groups',
			),
		);

		$reasons = array();
		foreach ( $reason_keys as $reason_key ) {
			$reason_data = isset( $reason_map[ $reason_key ] ) ? $reason_map[ $reason_key ] : array(
				'icon'     => 'dashicons-info-outline',
				'label'    => $reason_key,
				'detail'   => '',
				'meta_key' => '',
			);

			$reasons[] = array(
				'icon'     => $reason_data['icon'],
				'label'    => $reason_data['label'],
				'detail'   => $reason_data['detail'],
				'meta_key' => $reason_data['meta_key'],
				'code'     => $reason_key,
			);
		}

		$mode             = get_post_meta( $product_id, '_b2bsk_group_visibility_mode', true );
		$allowed_groups   = get_post_meta( $product_id, '_b2bsk_allowed_groups', true );
		$hidden_groups    = get_post_meta( $product_id, '_b2bsk_hidden_groups', true );
		$allowed_groups   = is_array( $allowed_groups ) ? array_values( array_map( 'strval', $allowed_groups ) ) : array();
		$hidden_groups    = is_array( $hidden_groups ) ? array_values( array_map( 'strval', $hidden_groups ) ) : array();
		$category_details = array();
		$category_ids     = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
		if ( ! is_wp_error( $category_ids ) ) {
			foreach ( $category_ids as $category_id ) {
				$restricted_groups = get_term_meta( absint( $category_id ), '_b2bsk_restricted_groups', true );
				$restricted_groups = is_array( $restricted_groups ) ? array_values( array_map( 'strval', $restricted_groups ) ) : array();

				if ( ! empty( $restricted_groups ) ) {
					$term = get_term( absint( $category_id ), 'product_cat' );
					$category_details[] = array(
						'category_id'      => absint( $category_id ),
						'category_name'    => ( $term && ! is_wp_error( $term ) ) ? $term->name : '',
						'restricted_groups' => $restricted_groups,
					);
				}
			}
		}

		wp_send_json_success(
			array(
				'product_name'    => $product->get_name(),
				'product_id'      => $product_id,
				'context_label'   => $this->get_group_context_label( $group_id ),
				'context_id'      => $group_id,
				'state'           => $state_data['key'],
				'state_label'     => $state_data['label'],
				'state_class'     => $state_data['class'],
				'reasons'         => $reasons,
				'evaluation_steps' => array(
					array(
						'status' => 'yes',
						'label'  => __( 'WooCommerce catalog status checked', 'b2b-sales-kit' ),
					),
					array(
						'status' => in_array( $state, array( Visibility_Policy::HIDDEN_EXPLICIT, Visibility_Policy::HIDDEN_IMPLICIT, Visibility_Policy::HIDDEN_CATEGORY ), true ) ? 'no' : 'yes',
						'label'  => $state_data['label'],
					),
				),
				'meta_snapshot'   => array(
					'b2b_only'              => get_post_meta( $product_id, '_b2bsk_b2b_only', true ),
					'b2c_only'              => get_post_meta( $product_id, '_b2bsk_b2c_only', true ),
					'group_visibility_mode' => $mode ? $mode : 'inherit',
					'allowed_groups'        => $allowed_groups,
					'hidden_groups'         => $hidden_groups,
					'category_restrictions' => $category_details,
				),
			)
		);
	}

	/**
	 * Render a product row for visibility manager table.
	 *
	 * @param \WC_Product       $product Product object.
	 * @param string            $group_id Group context token.
	 * @param Visibility_Policy $policy Visibility policy.
	 * @return void
	 */
	private function render_product_row( $product, $group_id, $policy ) {
		$product_id      = $product->get_id();
		$sku             = $product->get_sku() ? $product->get_sku() : '—';
		$is_visible      = $policy->is_visible_to_group( $product_id, $group_id );
		$toggle_action   = $is_visible ? 'hide' : 'show';
		$toggle_label    = $is_visible ? __( 'Hide', 'b2b-sales-kit' ) : __( 'Show', 'b2b-sales-kit' );
		$toggle_title    = $is_visible ? __( 'Hide from this group', 'b2b-sales-kit' ) : __( 'Show to this group', 'b2b-sales-kit' );
		$badge_class     = $is_visible ? 'visible' : 'hidden';
		$badge_icon      = $is_visible ? 'dashicons-visibility' : 'dashicons-hidden';
		$badge_label     = $is_visible ? __( 'Visible', 'b2b-sales-kit' ) : __( 'Hidden', 'b2b-sales-kit' );
		$edit_link       = get_edit_post_link( $product_id );
		$category_summary = $this->get_product_category_summary( $product_id );
		?>
		<tr class="product-row" data-product-id="<?php echo esc_attr( $product_id ); ?>">
			<th scope="row" class="check-column">
				<input type="checkbox" class="visibility-row-check" value="<?php echo esc_attr( $product_id ); ?>" />
			</th>
			<td class="product-column">
				<div class="product-info">
					<strong>
						<a href="<?php echo esc_url( $edit_link ? $edit_link : '#' ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $product->get_name() ); ?></a>
					</strong>
				</div>
			</td>
			<td class="sku-column"><?php echo esc_html( $sku ); ?></td>
			<td class="category-column"><?php echo esc_html( $category_summary ); ?></td>
			<td class="visibility-column">
				<button type="button" class="button-link visibility-state-toggle visibility-toggle-btn" data-product-id="<?php echo esc_attr( $product_id ); ?>" data-action="<?php echo esc_attr( $toggle_action ); ?>" title="<?php echo esc_attr( $toggle_title ); ?>">
					<span class="visibility-badge <?php echo esc_attr( $badge_class ); ?>">
						<span class="dashicons <?php echo esc_attr( $badge_icon ); ?>"></span>
						<?php echo esc_html( $badge_label ); ?>
					</span>
				</button>
			</td>
			<td class="actions-column">
				<div class="row-actions">
					<button type="button" class="button button-secondary visibility-inspect-btn" data-product-id="<?php echo esc_attr( $product_id ); ?>" title="<?php esc_attr_e( 'View visibility details', 'b2b-sales-kit' ); ?>">
						<span class="dashicons dashicons-visibility"></span>
						<?php esc_html_e( 'Details', 'b2b-sales-kit' ); ?>
					</button>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Resolve the visibility policy service.
	 *
	 * @return Visibility_Policy|null
	 */
	private function get_visibility_policy() {
		$visibility_module = function_exists( 'b2bsk' ) ? b2bsk()->get_core()->get_module( 'visibility' ) : null;
		if ( ! $visibility_module || ! method_exists( $visibility_module, 'get_policy' ) ) {
			return null;
		}

		return $visibility_module->get_policy();
	}

	/**
	 * Get available groups.
	 *
	 * @return array<int,\WP_Post>
	 */
	private function get_available_groups() {
		return get_posts(
			array(
				'post_type'      => 'b2bsk_group',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Normalize group context token.
	 *
	 * @param string $group_id Raw group context.
	 * @return string
	 */
	private function normalize_group_context( $group_id ) {
		$group_id = sanitize_text_field( (string) $group_id );
		if ( 'b2c' === $group_id ) {
			return 'b2c';
		}

		$group_id = (string) absint( $group_id );
		return '' === $group_id || '0' === $group_id ? 'b2c' : $group_id;
	}

	/**
	 * Build display label for group context.
	 *
	 * @param string $group_id Group context token.
	 * @return string
	 */
	private function get_group_context_label( $group_id ) {
		if ( 'b2c' === $group_id ) {
			return __( 'B2C / Retail (and Guests)', 'b2b-sales-kit' );
		}

		$group = get_post( absint( $group_id ) );
		if ( $group && 'b2bsk_group' === $group->post_type ) {
			return $group->post_title;
		}

		return __( 'Group', 'b2b-sales-kit' ) . ' #' . absint( $group_id );
	}

	/**
	 * Build readable product category summary.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	private function get_product_category_summary( $product_id ) {
		$terms = get_the_terms( $product_id, 'product_cat' );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return '—';
		}

		$names = wp_list_pluck( $terms, 'name' );
		if ( count( $names ) <= 2 ) {
			return implode( ', ', $names );
		}

		$remaining = count( $names ) - 2;
		return sprintf(
			/* translators: 1: first category, 2: second category, 3: remaining category count */
			__( '%1$s, %2$s +%3$d', 'b2b-sales-kit' ),
			$names[0],
			$names[1],
			$remaining
		);
	}

	/**
	 * Add product visibility metaboxes.
	 */
	public function add_product_metaboxes() {
		add_meta_box(
			'b2bsk_product_visibility',
			__( 'B2B Sales Kit Visibility', 'b2b-sales-kit' ),
			array( $this, 'render_product_visibility_metabox' ),
			'product',
			'side',
			'default'
		);
	}

	/**
	 * Render product visibility metabox.
	 *
	 * @param WP_Post $post Product post object.
	 */
	public function render_product_visibility_metabox( $post ) {
		wp_nonce_field( 'b2bsk_product_visibility', 'b2bsk_product_visibility_nonce' );
		
		$groups_active = $this->is_groups_module_active();
		$b2b_only = get_post_meta( $post->ID, '_b2bsk_b2b_only', true );
		$b2c_only = get_post_meta( $post->ID, '_b2bsk_b2c_only', true );
		$allowed_groups = get_post_meta( $post->ID, '_b2bsk_allowed_groups', true );
		
		if ( ! is_array( $allowed_groups ) ) {
			$allowed_groups = array();
		}

		// Get available groups (only if groups module is active)
		$groups = array();
		if ( $groups_active ) {
			$groups = get_posts( array(
				'post_type'      => 'b2bsk_group',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			) );
		}
		?>
		<div class="b2bsk-visibility-settings">
			<p>
				<label>
					<input type="checkbox" name="_b2bsk_b2b_only" value="yes" <?php checked( $b2b_only, 'yes' ); ?> />
					<?php esc_html_e( 'B2B Users Only', 'b2b-sales-kit' ); ?>
				</label>
			</p>
			
			<p>
				<label>
					<input type="checkbox" name="_b2bsk_b2c_only" value="yes" <?php checked( $b2c_only, 'yes' ); ?> />
					<?php esc_html_e( 'B2C Users Only', 'b2b-sales-kit' ); ?>
				</label>
			</p>
			
			<?php if ( $groups_active ) : ?>
				<?php if ( ! empty( $groups ) ) : ?>
				<p>
					<label><?php esc_html_e( 'Allowed Groups:', 'b2b-sales-kit' ); ?></label><br>
					<label>
						<input type="checkbox" name="_b2bsk_allowed_groups[]" value="b2c" <?php checked( in_array( 'b2c', $allowed_groups ) ); ?> />
						<?php esc_html_e( 'B2C Users', 'b2b-sales-kit' ); ?>
					</label><br>
					<?php foreach ( $groups as $group ) : ?>
					<label>
						<input type="checkbox" name="_b2bsk_allowed_groups[]" value="<?php echo esc_attr( $group->ID ); ?>" <?php checked( in_array( $group->ID, $allowed_groups ) ); ?> />
						<?php echo esc_html( $group->post_title ); ?>
					</label><br>
					<?php endforeach; ?>
				</p>
				<?php else : ?>
				<p class="description">
					<em><?php esc_html_e( 'No customer groups found. Create groups to enable group-based visibility.', 'b2b-sales-kit' ); ?></em>
				</p>
				<?php endif; ?>
			<?php else : ?>
				<p class="description">
					<strong><?php esc_html_e( 'Groups Module Required', 'b2b-sales-kit' ); ?></strong><br>
					<em><?php esc_html_e( 'Activate the Groups module to enable group-based product visibility controls.', 'b2b-sales-kit' ); ?></em>
				</p>
			<?php endif; ?>
			
			<p class="description">
				<?php esc_html_e( 'Leave all unchecked to make visible to all users. Group restrictions override B2B/B2C settings.', 'b2b-sales-kit' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save product visibility meta.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post Post object.
	 */
	public function save_product_visibility_meta( $post_id, $post ) {
		// Verify nonce
		if ( ! isset( $_POST['b2bsk_product_visibility_nonce'] ) || 
			 ! wp_verify_nonce( $_POST['b2bsk_product_visibility_nonce'], 'b2bsk_product_visibility' ) ) {
			return;
		}

		// Check permissions
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Save B2B only setting
		$b2b_only = isset( $_POST['_b2bsk_b2b_only'] ) ? 'yes' : 'no';
		update_post_meta( $post_id, '_b2bsk_b2b_only', $b2b_only );

		// Save B2C only setting
		$b2c_only = isset( $_POST['_b2bsk_b2c_only'] ) ? 'yes' : 'no';
		update_post_meta( $post_id, '_b2bsk_b2c_only', $b2c_only );

		// Save allowed groups
		$allowed_groups = isset( $_POST['_b2bsk_allowed_groups'] ) ? array_map( 'sanitize_text_field', $_POST['_b2bsk_allowed_groups'] ) : array();
		update_post_meta( $post_id, '_b2bsk_allowed_groups', $allowed_groups );

		// Clear caches
		b2bsk()->get_core()->get_module( 'visibility' )->clear_all_visibility_cache();
	}

	/**
	 * Add category visibility fields to add form.
	 */
	public function add_category_visibility_fields() {
		$groups_active = $this->is_groups_module_active();
		?>
		<div class="form-field">
			<label><?php esc_html_e( 'Restricted Groups', 'b2b-sales-kit' ); ?></label>
			<?php if ( $groups_active ) : ?>
				<?php $this->render_category_group_restrictions(); ?>
				<p class="description"><?php esc_html_e( 'Select groups that should NOT see products in this category.', 'b2b-sales-kit' ); ?></p>
			<?php else : ?>
				<p class="description">
					<em><?php esc_html_e( 'Groups module required for group-based category restrictions.', 'b2b-sales-kit' ); ?></em>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Add category visibility fields to edit form.
	 *
	 * @param WP_Term $term Term object.
	 */
	public function edit_category_visibility_fields( $term ) {
		$groups_active = $this->is_groups_module_active();
		$restricted_groups = get_term_meta( $term->term_id, '_b2bsk_restricted_groups', true );
		if ( ! is_array( $restricted_groups ) ) {
			$restricted_groups = array();
		}
		?>
		<tr class="form-field">
			<th scope="row">
				<label><?php esc_html_e( 'Restricted Groups', 'b2b-sales-kit' ); ?></label>
			</th>
			<td>
				<?php if ( $groups_active ) : ?>
					<?php $this->render_category_group_restrictions( $restricted_groups ); ?>
					<p class="description"><?php esc_html_e( 'Select groups that should NOT see products in this category.', 'b2b-sales-kit' ); ?></p>
				<?php else : ?>
					<p class="description">
						<em><?php esc_html_e( 'Groups module required for group-based category restrictions.', 'b2b-sales-kit' ); ?></em>
					</p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render category group restrictions checkboxes.
	 *
	 * @param array $restricted_groups Current restricted groups.
	 */
	private function render_category_group_restrictions( $restricted_groups = array() ) {
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );

		if ( ! empty( $groups ) ) {
			foreach ( $groups as $group ) {
				$checked = in_array( $group->ID, $restricted_groups );
				?>
				<label>
					<input type="checkbox" name="_b2bsk_restricted_groups[]" value="<?php echo esc_attr( $group->ID ); ?>" <?php checked( $checked ); ?> />
					<?php echo esc_html( $group->post_title ); ?>
				</label><br>
				<?php
			}
		} else {
			echo '<p>' . esc_html__( 'No customer groups found.', 'b2b-sales-kit' ) . '</p>';
		}
	}

	/**
	 * Save category visibility meta.
	 *
	 * @param int $term_id Term ID.
	 */
	public function save_category_visibility_meta( $term_id ) {
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}

		$restricted_groups = isset( $_POST['_b2bsk_restricted_groups'] ) ? array_map( 'absint', $_POST['_b2bsk_restricted_groups'] ) : array();
		update_term_meta( $term_id, '_b2bsk_restricted_groups', $restricted_groups );

		// Clear caches
		b2bsk()->get_core()->get_module( 'visibility' )->clear_all_visibility_cache();
	}

	/**
	 * Add visibility settings tab.
	 *
	 * @param array $tabs Settings tabs.
	 * @return array Modified tabs.
	 */
	public function add_settings_tab( $tabs ) {
		$tabs['visibility'] = __( 'Visibility', 'b2b-sales-kit' );
		return $tabs;
	}

	/**
	 * Register visibility settings.
	 */
	public function register_visibility_settings() {
		register_setting( 'b2b_sales_kit_visibility_settings', 'b2b_sales_kit_guest_restrictions' );
		register_setting( 'b2b_sales_kit_visibility_settings', 'b2b_sales_kit_guest_restricted_categories' );
		register_setting( 'b2b_sales_kit_visibility_settings', 'b2b_sales_kit_guest_payment_methods' );
		register_setting( 'b2b_sales_kit_visibility_settings', 'b2b_sales_kit_guest_shipping_methods' );
		register_setting( 'b2b_sales_kit_visibility_settings', 'b2bsk_b2c_payment_methods' );
		register_setting( 'b2b_sales_kit_visibility_settings', 'b2bsk_b2c_shipping_methods' );
	}

	/**
	 * Render visibility settings page.
	 */
	public function render_visibility_settings() {
		$guest_restrictions = get_option( 'b2b_sales_kit_guest_restrictions', array() );
		$guest_categories = get_option( 'b2b_sales_kit_guest_restricted_categories', array() );
		$guest_payment = get_option( 'b2b_sales_kit_guest_payment_methods', array() );
		$guest_shipping = get_option( 'b2b_sales_kit_guest_shipping_methods', array() );
		$b2c_payment = get_option( 'b2bsk_b2c_payment_methods', array() );
		$b2c_shipping = get_option( 'b2bsk_b2c_shipping_methods', array() );
		?>
		<div class="b2bsk-settings-section">
			<h3><?php esc_html_e( 'Guest User Restrictions', 'b2b-sales-kit' ); ?></h3>
			
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Enable Guest Restrictions', 'b2b-sales-kit' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="b2bsk_guest_restrictions[enable]" value="1" <?php checked( isset( $guest_restrictions['enable'] ) ); ?> />
							<?php esc_html_e( 'Restrict product visibility for guest users', 'b2b-sales-kit' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<h3><?php esc_html_e( 'Payment & Shipping Methods', 'b2b-sales-kit' ); ?></h3>
			
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Guest Payment Methods', 'b2b-sales-kit' ); ?></th>
					<td>
						<?php $this->render_payment_method_checkboxes( 'b2b_sales_kit_guest_payment_methods', $guest_payment ); ?>
						<p class="description"><?php esc_html_e( 'Payment methods available to guest users.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
				
				<tr>
					<th scope="row"><?php esc_html_e( 'Guest Shipping Methods', 'b2b-sales-kit' ); ?></th>
					<td>
						<?php $this->render_shipping_method_checkboxes( 'b2b_sales_kit_guest_shipping_methods', $guest_shipping ); ?>
						<p class="description"><?php esc_html_e( 'Shipping methods available to guest users.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
				
				<tr>
					<th scope="row"><?php esc_html_e( 'B2C Payment Methods', 'b2b-sales-kit' ); ?></th>
					<td>
						<?php $this->render_payment_method_checkboxes( 'b2bsk_b2c_payment_methods', $b2c_payment ); ?>
						<p class="description"><?php esc_html_e( 'Payment methods available to B2C users.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
				
				<tr>
					<th scope="row"><?php esc_html_e( 'B2C Shipping Methods', 'b2b-sales-kit' ); ?></th>
					<td>
						<?php $this->render_shipping_method_checkboxes( 'b2bsk_b2c_shipping_methods', $b2c_shipping ); ?>
						<p class="description"><?php esc_html_e( 'Shipping methods available to B2C users.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Render payment method checkboxes.
	 *
	 * @param string $name Field name.
	 * @param array  $selected Selected methods.
	 */
	private function render_payment_method_checkboxes( $name, $selected ) {
		$gateways = WC()->payment_gateways->get_available_payment_gateways();
		
		if ( ! empty( $gateways ) ) {
			foreach ( $gateways as $gateway_id => $gateway ) {
				$checked = in_array( $gateway_id, $selected );
				?>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $gateway_id ); ?>" <?php checked( $checked ); ?> />
					<?php echo esc_html( $gateway->get_title() ); ?>
				</label><br>
				<?php
			}
		} else {
			echo '<p>' . esc_html__( 'No payment gateways available.', 'b2b-sales-kit' ) . '</p>';
		}
	}

	/**
	 * Render shipping method checkboxes.
	 *
	 * @param string $name Field name.
	 * @param array  $selected Selected methods.
	 */
	private function render_shipping_method_checkboxes( $name, $selected ) {
		$shipping_methods = WC()->shipping()->get_shipping_methods();
		
		if ( ! empty( $shipping_methods ) ) {
			foreach ( $shipping_methods as $method_id => $method ) {
				$checked = in_array( $method_id, $selected );
				?>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $method_id ); ?>" <?php checked( $checked ); ?> />
					<?php echo esc_html( $method->get_method_title() ); ?>
				</label><br>
				<?php
			}
		} else {
			echo '<p>' . esc_html__( 'No shipping methods available.', 'b2b-sales-kit' ) . '</p>';
		}
	}

	/**
	 * Display admin notices for visibility issues.
	 */
	public function display_admin_notices() {
		$screen = get_current_screen();
		
		if ( 'product' === $screen->post_type && 'edit' === $screen->base ) {
			// Check for potential visibility conflicts
			$this->check_visibility_conflicts();
		}
	}

	/**
	 * Check for visibility conflicts in products.
	 */
	private function check_visibility_conflicts() {
		$conflicted_products = get_posts( array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'   => '_b2bsk_b2b_only',
					'value' => 'yes',
				),
				array(
					'key'   => '_b2bsk_b2c_only',
					'value' => 'yes',
				),
			),
		) );

		if ( ! empty( $conflicted_products ) ) {
			?>
			<div class="notice notice-warning">
				<p>
					<?php 
					printf(
						esc_html__( 'Warning: %d product(s) have conflicting B2B and B2C visibility settings.', 'b2b-sales-kit' ),
						count( $conflicted_products )
					);
					?>
				</p>
			</div>
			<?php
		}
	}

	/**
	 * Check if groups module is active.
	 *
	 * @return bool True if groups module is active.
	 */
	private function is_groups_module_active() {
		return function_exists('b2bsk') && 
			   b2bsk()->get_core() && 
			   b2bsk()->get_core()->get_module_manager() && 
			   b2bsk()->get_core()->get_module_manager()->is_module_active( 'groups' );
	}
}

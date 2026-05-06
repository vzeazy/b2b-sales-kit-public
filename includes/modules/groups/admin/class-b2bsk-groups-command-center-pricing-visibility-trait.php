<?php
/**
 * Groups Command Center pricing/visibility/offers trait.
 *
 * @package B2BSalesKit
 * @subpackage Groups
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Groups\Admin;

use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pricing, visibility, and offers actions/renderers extracted from command center admin.
 */
	trait B2BSK_Groups_Command_Center_Pricing_Visibility_Trait {
		private function ajax_get_visibility_products() {
		// Verify specific nonce.
		if ( ! check_ajax_referer( 'b2bsk_command_center_get_visibility_products', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$group_id = isset( $_POST['group_id'] ) ? sanitize_text_field( $_POST['group_id'] ) : '';
		$search = isset( $_POST['search'] ) ? sanitize_text_field( $_POST['search'] ) : '';
		$category_id = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;

		// Validate group ID (can be numeric for B2B groups or 'b2c' for B2C virtual group)
		if ( empty( $group_id ) || ( 'b2c' !== $group_id && ! absint( $group_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Build query args
		$args = array(
			'post_type' => 'product',
			'post_status' => 'publish',
			'posts_per_page' => 100, // Reasonable limit for dual listbox
			'orderby' => 'title',
			'order' => 'ASC',
			'fields' => 'ids', // Only need IDs for efficiency
		);

		// Handle search functionality
		if ( $search ) {
			// Search by title first (WordPress default)
			$title_query = new \WP_Query( array(
				'post_type' => 'product',
				'post_status' => 'publish',
				's' => $search,
				'posts_per_page' => -1,
				'fields' => 'ids',
			) );
			
			// Search by SKU
			$sku_query = new \WP_Query( array(
				'post_type' => 'product',
				'post_status' => 'publish',
				'meta_query' => array(
					array(
						'key' => '_sku',
						'value' => $search,
						'compare' => 'LIKE',
					),
				),
				'posts_per_page' => -1,
				'fields' => 'ids',
			) );
			
			// Combine results
			$search_product_ids = array_unique( array_merge( $title_query->posts, $sku_query->posts ) );
			
			if ( ! empty( $search_product_ids ) ) {
				$args['post__in'] = $search_product_ids;
			} else {
				// No products found, return empty result
				$args['post__in'] = array( 0 ); // This will return no results
			}
		}

		if ( $category_id ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'product_cat',
					'field' => 'term_id',
					'terms' => $category_id,
				),
			);
		}

		$query = new \WP_Query( $args );
		$all_products = $query->posts;

			// Get products currently visible to this group
			$visible_products = array();
			$hidden_products = array();

			$visibility_module = b2bsk()->get_core()->get_module( 'visibility' );
			$policy = ( $visibility_module && method_exists( $visibility_module, 'get_policy' ) ) ? $visibility_module->get_policy() : null;

			foreach ( $all_products as $product_id ) {
				$product = wc_get_product( $product_id );
				if ( ! $product ) {
					continue;
			}

			$product_data = array(
				'id' => $product_id,
				'name' => $product->get_name(),
				'sku' => $product->get_sku() ?: '-',
			);

				$is_visible = $policy ? $policy->is_visible_to_group( $product_id, $group_id ) : true;
				if ( $is_visible ) {
					$visible_products[] = $product_data;
				} else {
					$hidden_products[] = $product_data;
				}
			}

		wp_send_json_success( array(
			'visible_products' => $visible_products,
			'hidden_products' => $hidden_products,
		) );
	}

	/**
	 * AJAX handler for updating product visibility.
	 */
	private function ajax_update_product_visibility() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_update_product_visibility', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$group_id = isset( $_POST['group_id'] ) ? sanitize_text_field( $_POST['group_id'] ) : '';
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$action = isset( $_POST['visibility_action'] ) ? sanitize_text_field( $_POST['visibility_action'] ) : '';

		// Validate inputs
		if ( empty( $group_id ) || ( 'b2c' !== $group_id && ! absint( $group_id ) ) || ! $product_id || ! in_array( $action, array( 'add', 'remove' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		$visibility_module = b2bsk()->get_core()->get_module( 'visibility' );
		$policy = ( $visibility_module && method_exists( $visibility_module, 'get_policy' ) ) ? $visibility_module->get_policy() : null;

		// Keep existing B2C semantics for now: "Hidden from B2C" == "B2B-only".
		if ( 'b2c' === $group_id ) {
			if ( 'add' === $action ) {
				delete_post_meta( $product_id, '_b2bsk_b2b_only' );
			} else {
				update_post_meta( $product_id, '_b2bsk_b2b_only', 'yes' );
			}
		} elseif ( $policy ) {
			$policy_action = ( 'add' === $action ) ? 'show' : 'hide';
			$policy->apply_admin_group_visibility_change( $product_id, $group_id, $policy_action );
		}

		// Clear visibility cache
		if ( $visibility_module && method_exists( $visibility_module, 'clear_all_visibility_cache' ) ) {
			if ( 'b2c' === $group_id ) {
				$visibility_module->clear_all_visibility_cache();
			} elseif ( method_exists( $visibility_module, 'clear_group_visibility_cache' ) ) {
				$visibility_module->clear_group_visibility_cache( absint( $group_id ) );
			} else {
				$visibility_module->clear_all_visibility_cache();
			}
		}

		// Generate appropriate success message
		if ( 'b2c' === $group_id ) {
			$success_message = 'add' === $action 
				? __( 'Product is now visible to B2C customers', 'b2b-sales-kit' )
				: __( 'Product is now B2B-only (hidden from B2C)', 'b2b-sales-kit' );
		} else {
			$success_message = 'add' === $action 
				? __( 'Product added to visible list', 'b2b-sales-kit' )
				: __( 'Product removed from visible list', 'b2b-sales-kit' );
		}

		wp_send_json_success( array(
			'message' => $success_message,
		) );
	}

	/**
	 * AJAX handler for getting group offers.
	 */
	private function ajax_get_group_offers() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_get_group_offers', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$group_id = isset( $_POST['group_id'] ) ? sanitize_text_field( $_POST['group_id'] ) : '';
		$filter_type = isset( $_POST['filter_type'] ) ? sanitize_text_field( $_POST['filter_type'] ) : 'all';

		// Support both B2C string ID and numeric B2B group IDs
		if ( 'b2c' !== $group_id ) {
			$group_id = absint( $group_id );
			if ( ! $group_id ) {
				wp_send_json_error( array( 'message' => __( 'Invalid group ID', 'b2b-sales-kit' ) ), 400 );
				return;
			}
		}

		$offers_data = array();
		$debug_info = array();

		// For B2C groups, implement hybrid approach
		if ( 'b2c' === $group_id ) {
			// Get B2BSK offers for B2C users
			if ( 'all' === $filter_type || 'b2bsk_offers' === $filter_type ) {
				$b2bsk_offers = $this->get_b2bsk_offers_for_b2c();
				$offers_data = array_merge( $offers_data, $b2bsk_offers );
			}
			
			// Get WooCommerce coupons for B2C users
			if ( 'all' === $filter_type || 'woocommerce_coupons' === $filter_type ) {
				$wc_coupons = $this->get_woocommerce_coupons_for_b2c();
				$offers_data = array_merge( $offers_data, $wc_coupons );
			}
		} else {
			// For B2B groups, get only B2BSK offers
			$offers_data = $this->get_b2bsk_offers_for_group( $group_id );
		}

		// Sort combined results by date (newest first)
		usort( $offers_data, function( $a, $b ) {
			return strtotime( $b['date'] ) - strtotime( $a['date'] );
		});

		wp_send_json_success( array(
			'offers' => $offers_data,
			'debug' => array(
				'group_id' => $group_id,
				'filter_type' => $filter_type,
				'total_offers_count' => count( $offers_data ),
				'debug_info' => $debug_info,
			),
		) );
	}

	/**
	 * Get B2BSK offers for B2C users.
	 */
	private function get_b2bsk_offers_for_b2c() {
		$args = array(
			'post_type' => 'b2bsk_offer',
			'post_status' => array( 'publish', 'draft' ),
			'posts_per_page' => 50,
			'orderby' => 'date',
			'order' => 'DESC',
		);

		$offers = get_posts( $args );
		$offers_data = array();

		foreach ( $offers as $offer ) {
			$visibility_type = get_post_meta( $offer->ID, '_b2bsk_offer_visibility_type', true );
			$visible_groups = get_post_meta( $offer->ID, '_b2bsk_offer_visible_groups', true );
			
			$include_offer = false;
			
			// Include if set to all users
			if ( 'all_users' === $visibility_type ) {
				$include_offer = true;
			}
			// Include if specifically targets B2C users
			elseif ( 'specific_groups' === $visibility_type && is_array( $visible_groups ) ) {
				if ( in_array( 'b2c', $visible_groups, true ) ) {
					$include_offer = true;
				}
			}
			
			if ( $include_offer ) {
				$offers_data[] = array(
					'id' => $offer->ID,
					'title' => $offer->post_title,
					'status' => $offer->post_status,
					'date' => get_the_date( 'Y-m-d', $offer->ID ),
					'edit_url' => get_edit_post_link( $offer->ID ),
					'visibility_type' => $visibility_type,
					'type' => 'b2bsk_offer',
					'type_label' => __( 'B2BSK Offer', 'b2b-sales-kit' ),
				);
			}
		}

		return $offers_data;
	}

	/**
	 * Get WooCommerce coupons for B2C users.
	 */
	private function get_woocommerce_coupons_for_b2c() {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}

		$args = array(
			'post_type' => 'shop_coupon',
			'post_status' => array( 'publish', 'draft' ),
			'posts_per_page' => 50,
			'orderby' => 'date',
			'order' => 'DESC',
		);

		$coupons = get_posts( $args );
		$coupons_data = array();

		foreach ( $coupons as $coupon ) {
			$coupon_obj = new WC_Coupon( $coupon->ID );
			$discount_type = $coupon_obj->get_discount_type();
			$amount = $coupon_obj->get_amount();
			
			// Format discount display
			$discount_display = '';
			switch ( $discount_type ) {
				case 'percent':
					$discount_display = $amount . '%';
					break;
				case 'fixed_cart':
					$discount_display = wc_price( $amount );
					break;
				case 'fixed_product':
					$discount_display = wc_price( $amount ) . ' ' . __( 'per item', 'b2b-sales-kit' );
					break;
				default:
					$discount_display = ucfirst( str_replace( '_', ' ', $discount_type ) );
			}

			$coupons_data[] = array(
				'id' => $coupon->ID,
				'title' => $coupon->post_title,
				'status' => $coupon->post_status,
				'date' => get_the_date( 'Y-m-d', $coupon->ID ),
				'edit_url' => get_edit_post_link( $coupon->ID ),
				'discount_type' => $discount_type,
				'discount_display' => $discount_display,
				'usage_count' => $coupon_obj->get_usage_count(),
				'usage_limit' => $coupon_obj->get_usage_limit(),
				'type' => 'woocommerce_coupon',
				'type_label' => __( 'WooCommerce Coupon', 'b2b-sales-kit' ),
			);
		}

		return $coupons_data;
	}

	/**
	 * Get B2BSK offers for specific B2B group.
	 */
	private function get_b2bsk_offers_for_group( $group_id ) {
		$args = array(
			'post_type' => 'b2bsk_offer',
			'post_status' => array( 'publish', 'draft' ),
			'posts_per_page' => 50,
			'orderby' => 'date',
			'order' => 'DESC',
		);

		$offers = get_posts( $args );
		$offers_data = array();

		foreach ( $offers as $offer ) {
			$visibility_type = get_post_meta( $offer->ID, '_b2bsk_offer_visibility_type', true );
			$visible_groups = get_post_meta( $offer->ID, '_b2bsk_offer_visible_groups', true );
			
			$include_offer = false;
			
			// Include if set to all users
			if ( 'all_users' === $visibility_type ) {
				$include_offer = true;
			}
			// Include if specifically targets this group
			elseif ( 'specific_groups' === $visibility_type && is_array( $visible_groups ) ) {
				// Convert group_id to both string and int for comparison
				$group_id_int = intval( $group_id );
				$group_id_str = strval( $group_id );
				
				if ( in_array( $group_id_int, $visible_groups, false ) || 
					 in_array( $group_id_str, $visible_groups, false ) ) {
					$include_offer = true;
				}
			}
			
			if ( $include_offer ) {
				$offers_data[] = array(
					'id' => $offer->ID,
					'title' => $offer->post_title,
					'status' => $offer->post_status,
					'date' => get_the_date( 'Y-m-d', $offer->ID ),
					'edit_url' => get_edit_post_link( $offer->ID ),
					'visibility_type' => $visibility_type,
					'type' => 'b2bsk_offer',
					'type_label' => __( 'B2BSK Offer', 'b2b-sales-kit' ),
				);
			}
		}

		return $offers_data;
	}

	/**
	 * AJAX handler for starting impersonation.
	 */
	private function render_b2c_pricing_tab() {
		// B2C now uses the unified pricing interface, just like B2B groups
		// This provides consistent UI, search, filtering, and AJAX functionality
		$this->render_unified_pricing_tab( 'b2c' );
	}
	
	/**
	 * Render unified pricing tab for both B2B and B2C groups.
	 *
	 * @param string|int $group_id Group ID ('b2c' for B2C, numeric for B2B)
	 */
	private function render_unified_pricing_tab( $group_id ) {
		// Get group details
		if ( 'b2c' === $group_id ) {
			$group_name = __( 'Retail Customers', 'b2b-sales-kit' );
			$group_description = __( 'Manage standard WooCommerce pricing for retail customers. Changes will affect your main product catalog pricing.', 'b2b-sales-kit' );
		} else {
			$group = get_post( $group_id );
			$group_name = $group ? $group->post_title : __( 'Unknown Group', 'b2b-sales-kit' );
			$group_description = sprintf(
				/* translators: %s: group name */
				esc_html__( 'Manage custom pricing for the %s group. Set group-specific regular and sale prices for products.', 'b2b-sales-kit' ),
				'<strong>' . esc_html( $group_name ) . '</strong>'
			);
		}
		?>
		<div class="b2bsk-content-widget">
			<div class="content-header">
				<h3><?php echo esc_html( $group_name ); ?></h3>
				<p><?php echo $group_description; ?></p>
			</div>

			<!-- Rules Summary Widget -->
			<?php $this->render_rules_summary_widget( $group_id ); ?>

			<div class="content-body">
				<div class="tablenav top">
				<div class="alignleft actions">
					<select id="pricing-filter-status">
						<option value="all"><?php esc_html_e( 'All Products', 'b2b-sales-kit' ); ?></option>
						<?php if ( 'b2c' === $group_id ) : ?>
							<option value="on_sale"><?php esc_html_e( 'On Sale', 'b2b-sales-kit' ); ?></option>
							<option value="not_on_sale"><?php esc_html_e( 'Not On Sale', 'b2b-sales-kit' ); ?></option>
						<?php else : ?>
							<option value="custom_only"><?php esc_html_e( 'With Custom Pricing', 'b2b-sales-kit' ); ?></option>
							<option value="no_custom"><?php esc_html_e( 'No Custom Pricing', 'b2b-sales-kit' ); ?></option>
						<?php endif; ?>
					</select>
					<select id="pricing-filter-category">
						<option value=""><?php esc_html_e( 'All Categories', 'b2b-sales-kit' ); ?></option>
						<?php
						$categories = get_terms( array(
							'taxonomy' => 'product_cat',
							'orderby' => 'name',
							'order' => 'ASC',
							'hide_empty' => true,
						) );
						if ( ! is_wp_error( $categories ) ) {
							foreach ( $categories as $category ) {
								printf(
									'<option value="%d">%s (%d)</option>',
									esc_attr( $category->term_id ),
									esc_html( $category->name ),
									absint( $category->count )
								);
							}
						}
						?>
					</select>
					<select id="pricing-filter-stock">
						<option value=""><?php esc_html_e( 'All Stock Status', 'b2b-sales-kit' ); ?></option>
						<option value="instock"><?php esc_html_e( 'In Stock', 'b2b-sales-kit' ); ?></option>
						<option value="outofstock"><?php esc_html_e( 'Out of Stock', 'b2b-sales-kit' ); ?></option>
						<option value="onbackorder"><?php esc_html_e( 'On Backorder', 'b2b-sales-kit' ); ?></option>
					</select>
					<input type="search" id="pricing-search" placeholder="<?php esc_attr_e( 'Search products by name or SKU...', 'b2b-sales-kit' ); ?>">
					<button type="button" class="button" id="pricing-filter-btn"><?php esc_html_e( 'Filter', 'b2b-sales-kit' ); ?></button>
				</div>
				<div class="alignright actions">
					<div class="button-group">
						<button type="button" class="button button-secondary" id="export-group-pricing" 
								data-group-id="<?php echo esc_attr( $group_id ); ?>" 
								data-group-name="<?php echo esc_attr( $group_name ); ?>"
								title="<?php esc_attr_e( 'Download CSV with pricing for this group only', 'b2b-sales-kit' ); ?>">
							<span class="dashicons dashicons-download"></span>
							<?php esc_html_e( 'Export', 'b2b-sales-kit' ); ?>
						</button>
						<button type="button" class="button button-secondary dropdown-toggle" id="pricing-tools-dropdown" aria-expanded="false">
							<span class="screen-reader-text"><?php esc_html_e( 'More pricing tools', 'b2b-sales-kit' ); ?></span>
						</button>
						<div class="pricing-tools-dropdown-menu" id="pricing-tools-menu" style="display:none;">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=b2b-sales-kit-tools#price-tools' ) ); ?>" class="dropdown-item">
								<span class="dashicons dashicons-download"></span>
								<?php esc_html_e( 'Export All Groups', 'b2b-sales-kit' ); ?>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=b2b-sales-kit-tools#price-tools' ) ); ?>" class="dropdown-item">
								<span class="dashicons dashicons-upload"></span>
								<?php esc_html_e( 'Import Pricing Data', 'b2b-sales-kit' ); ?>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=b2b-sales-kit-tools#module-tools' ) ); ?>" class="dropdown-item">
								<span class="dashicons dashicons-admin-plugins"></span>
								<?php esc_html_e( 'Module Data Tools', 'b2b-sales-kit' ); ?>
							</a>
						</div>
					</div>
					<button type="button" class="button button-primary" id="save-all-prices" disabled>
						<?php esc_html_e( 'Save All Changes', 'b2b-sales-kit' ); ?>
					</button>
				</div>
			</div>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'SKU', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Stock', 'b2b-sales-kit' ); ?></th>
						<th><?php esc_html_e( 'Base Price', 'b2b-sales-kit' ); ?></th>
						<th><?php 
							if ( 'b2c' === $group_id ) {
								esc_html_e( 'Regular Price', 'b2b-sales-kit' );
							} else {
								esc_html_e( 'Group Regular Price', 'b2b-sales-kit' );
							}
						?></th>
						<th><?php 
							if ( 'b2c' === $group_id ) {
								esc_html_e( 'Sale Price', 'b2b-sales-kit' );
							} else {
								esc_html_e( 'Group Sale Price', 'b2b-sales-kit' );
							}
						?></th>
						<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
					</tr>
				</thead>
				<tbody id="pricing-products-list">
					<tr>
						<td colspan="7" class="loading"><?php esc_html_e( 'Loading products...', 'b2b-sales-kit' ); ?></td>
					</tr>
				</tbody>
			</table>

				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<span class="pagination-links" id="pricing-pagination"></span>
					</div>
				</div>
			</div>
		</div>

		<!-- Price Inspector Modal -->
		<div id="price-inspector-modal" style="display:none;" title="<?php esc_attr_e( 'Price Calculation Inspector', 'b2b-sales-kit' ); ?>">
			<div class="price-inspector-content"></div>
		</div>
		<?php
	}

	/**
	 * Render the rules summary widget for the pricing tab.
	 *
	 * @param string|int $group_id Group ID or 'b2c'
	 */
	private function render_rules_summary_widget( $group_id ) {
		// Check if dynamic rules module is active
		if ( ! B2BSK_Helper::is_module_active( 'dynamic_rules' ) ) {
			?>
			<div class="rules-summary-widget notice notice-info">
				<p><?php esc_html_e( 'Dynamic Rules module is not active. Activate it to see pricing rules for this group.', 'b2b-sales-kit' ); ?></p>
			</div>
			<?php
			return;
		}

		// Get rules that apply to this group
		$rules_data = $this->get_group_rules_summary( $group_id );
		
		?>
		<div class="rules-summary-widget">
			<div class="rules-summary-header" id="rules-summary-toggle" role="button" tabindex="0" aria-expanded="false">
				<div class="rules-summary-title">
					<h4>
						<span class="dashicons dashicons-admin-settings"></span>
						<?php esc_html_e( 'Dynamic Rules affecting this group', 'b2b-sales-kit' ); ?>
					</h4>
				</div>
				<div class="rules-summary-stats">
					<div class="stat-item">
						<span class="stat-number"><?php echo esc_html( $rules_data['total_rules'] ); ?></span>
						<span class="stat-label"><?php esc_html_e( 'Active Rules', 'b2b-sales-kit' ); ?></span>
					</div>
					<?php if ( $rules_data['discount_rules'] > 0 ) : ?>
					<div class="stat-item">
						<span class="stat-number"><?php echo esc_html( $rules_data['discount_rules'] ); ?></span>
						<span class="stat-label"><?php esc_html_e( 'Discount Rules', 'b2b-sales-kit' ); ?></span>
					</div>
					<?php endif; ?>
					<?php if ( $rules_data['requirement_rules'] > 0 ) : ?>
					<div class="stat-item">
						<span class="stat-number"><?php echo esc_html( $rules_data['requirement_rules'] ); ?></span>
						<span class="stat-label"><?php esc_html_e( 'Requirements', 'b2b-sales-kit' ); ?></span>
					</div>
					<?php endif; ?>
					<?php if ( $rules_data['shipping_rules'] > 0 ) : ?>
					<div class="stat-item">
						<span class="stat-number"><?php echo esc_html( $rules_data['shipping_rules'] ); ?></span>
						<span class="stat-label"><?php esc_html_e( 'Shipping Rules', 'b2b-sales-kit' ); ?></span>
					</div>
					<?php endif; ?>
				</div>
				<div class="rules-summary-expand">
					<span class="dashicons dashicons-arrow-down-alt2" id="rules-expand-icon"></span>
					<span class="expand-text"><?php esc_html_e( 'Click to expand rule details', 'b2b-sales-kit' ); ?></span>
				</div>
			</div>
			
			<div class="rules-summary-details" id="rules-summary-details" style="display: none;">
				<?php $this->render_rules_management_section( $group_id, $rules_data ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Get summary data for rules affecting a group.
	 *
	 * @param string|int $group_id Group ID or 'b2c'
	 * @return array Rules summary data
	 */
	private function get_group_rules_summary( $group_id ) {
		$rules_data = array(
			'total_rules' => 0,
			'discount_rules' => 0,
			'requirement_rules' => 0,
			'shipping_rules' => 0,
			'rules' => array()
		);

		// Build query arguments for rules affecting this group
		$meta_query = array( 'relation' => 'OR' );
		
		if ( 'b2c' === $group_id ) {
			// B2C rules: all registered users, B2C users, guest users
			$meta_query[] = array(
				'key' => '_b2bsk_applies_to_who_type',
				'value' => array( 'all_registered', 'b2c_users', 'guest_users' ),
				'compare' => 'IN'
			);
		} else {
			// B2B group rules
			$meta_query[] = array(
				'key' => '_b2bsk_applies_to_who_type',
				'value' => array( 'all_registered', 'b2b_users' ),
				'compare' => 'IN'
			);
			// Specific group targeting
			$meta_query[] = array(
				'relation' => 'AND',
				array(
					'key' => '_b2bsk_applies_to_who_type',
					'value' => 'groups',
					'compare' => '='
				),
				array(
					'key' => '_b2bsk_applies_to_who_ids',
					'value' => serialize( intval( $group_id ) ),
					'compare' => 'LIKE'
				)
			);
		}

		$rules = get_posts( array(
			'post_type' => 'b2bsk_price_rule',
			'posts_per_page' => -1,
			'post_status' => 'publish',
			'meta_query' => $meta_query,
			'orderby' => 'menu_order',
			'order' => 'DESC'
		) );

		foreach ( $rules as $rule ) {
			$rule_type = get_post_meta( $rule->ID, '_b2bsk_rule_type', true );
			$rule_value = get_post_meta( $rule->ID, '_b2bsk_rule_value', true );
			$rule_stackable = get_post_meta( $rule->ID, '_b2bsk_rule_stackable', true );
			
			$rules_data['rules'][] = array(
				'id' => $rule->ID,
				'title' => $rule->post_title,
				'type' => $rule_type,
				'value' => $rule_value,
				'stackable' => $rule_stackable === 'yes',
				'priority' => $rule->menu_order
			);

			$rules_data['total_rules']++;
			
			// Categorize rules
			if ( in_array( $rule_type, array( 'discount_percentage', 'discount_amount', 'fixed_price', 'raise_price' ) ) ) {
				$rules_data['discount_rules']++;
			} elseif ( in_array( $rule_type, array( 'min_order_qty', 'max_order_qty', 'min_order_value', 'max_order_value', 'required_multiple' ) ) ) {
				$rules_data['requirement_rules']++;
			} elseif ( $rule_type === 'free_shipping' ) {
				$rules_data['shipping_rules']++;
			}
		}

		return $rules_data;
	}

	/**
	 * Render the expandable rules management section.
	 *
	 * @param string|int $group_id Group ID or 'b2c'
	 * @param array $rules_data Rules summary data
	 */
	private function render_rules_management_section( $group_id, $rules_data ) {
		if ( empty( $rules_data['rules'] ) ) {
			?>
			<div class="rules-empty-state">
				<p><?php esc_html_e( 'No dynamic rules are currently affecting this group.', 'b2b-sales-kit' ); ?></p>
				<p>
					<a href="<?php echo esc_url( add_query_arg( array(
						'post_type' => 'b2bsk_price_rule',
						'group_id' => $group_id
					), admin_url( 'post-new.php' ) ) ); ?>" class="button button-primary">
						<?php esc_html_e( 'Create First Rule', 'b2b-sales-kit' ); ?>
					</a>
				</p>
			</div>
			<?php
			return;
		}

		// Get rule type formatting - using same icons as the dynamic rules creation interface
		$rule_type_labels = array(
			'discount_percentage' => array( 'label' => __( '% Discount', 'b2b-sales-kit' ), 'icon' => 'dashicons-chart-pie' ),
			'discount_amount' => array( 'label' => __( 'Fixed Discount', 'b2b-sales-kit' ), 'icon' => 'dashicons-money-alt' ),
			'fixed_price' => array( 'label' => __( 'Fixed Price', 'b2b-sales-kit' ), 'icon' => 'dashicons-admin-settings' ),
			'raise_price' => array( 'label' => __( 'Price Increase', 'b2b-sales-kit' ), 'icon' => 'dashicons-arrow-up-alt' ),
			'min_order_qty' => array( 'label' => __( 'Min Quantity', 'b2b-sales-kit' ), 'icon' => 'dashicons-arrow-down' ),
			'max_order_qty' => array( 'label' => __( 'Max Quantity', 'b2b-sales-kit' ), 'icon' => 'dashicons-arrow-up' ),
			'min_order_value' => array( 'label' => __( 'Min Order Value', 'b2b-sales-kit' ), 'icon' => 'dashicons-money' ),
			'max_order_value' => array( 'label' => __( 'Max Order Value', 'b2b-sales-kit' ), 'icon' => 'dashicons-money' ),
			'required_multiple' => array( 'label' => __( 'Required Multiple', 'b2b-sales-kit' ), 'icon' => 'dashicons-admin-multisite' ),
			'free_shipping' => array( 'label' => __( 'Free Shipping', 'b2b-sales-kit' ), 'icon' => 'dashicons-cart' ),
			'cart_discount_percentage' => array( 'label' => __( 'Cart % Discount', 'b2b-sales-kit' ), 'icon' => 'dashicons-cart' ),
			'cart_discount_amount' => array( 'label' => __( 'Cart Fixed Discount', 'b2b-sales-kit' ), 'icon' => 'dashicons-money-alt' ),
		);

		?>
		<div class="rules-management-section">
			<div class="rules-table-header">
				<h5><?php esc_html_e( 'Active Rules for this Group', 'b2b-sales-kit' ); ?></h5>
			</div>
			
			<div class="rules-table-wrapper">
				<table class="rules-table wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th class="column-rule-name"><?php esc_html_e( 'Rule Name', 'b2b-sales-kit' ); ?></th>
							<th class="column-rule-type"><?php esc_html_e( 'Type', 'b2b-sales-kit' ); ?></th>
							<th class="column-rule-value"><?php esc_html_e( 'Value', 'b2b-sales-kit' ); ?></th>
							<th class="column-rule-priority"><?php esc_html_e( 'Priority', 'b2b-sales-kit' ); ?></th>
							<th class="column-rule-status"><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></th>
							<th class="column-rule-actions"><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rules_data['rules'] as $rule ) : 
							$rule_type_info = isset( $rule_type_labels[ $rule['type'] ] ) ? $rule_type_labels[ $rule['type'] ] : array( 'label' => $rule['type'], 'icon' => 'dashicons-admin-generic' );
							?>
							<tr>
								<td class="column-rule-name">
									<strong><?php echo esc_html( $rule['title'] ); ?></strong>
									<?php if ( $rule['stackable'] ) : ?>
										<span class="rule-tag stackable"><?php esc_html_e( 'Stackable', 'b2b-sales-kit' ); ?></span>
									<?php endif; ?>
								</td>
								<td class="column-rule-type">
									<span class="rule-type-icon dashicons <?php echo esc_attr( $rule_type_info['icon'] ); ?>"></span>
									<?php echo esc_html( $rule_type_info['label'] ); ?>
								</td>
								<td class="column-rule-value">
									<?php 
									if ( in_array( $rule['type'], array( 'discount_percentage', 'raise_price' ) ) ) {
										echo esc_html( $rule['value'] . '%' );
									} elseif ( in_array( $rule['type'], array( 'discount_amount', 'fixed_price', 'cart_discount_amount', 'min_order_value', 'max_order_value', 'free_shipping' ) ) ) {
										echo wp_kses_post( wc_price( $rule['value'] ) );
									} else {
										echo esc_html( $rule['value'] );
									}
									?>
								</td>
								<td class="column-rule-priority">
									<span class="rule-priority"><?php echo esc_html( $rule['priority'] ?: '0' ); ?></span>
								</td>
								<td class="column-rule-status">
									<span class="rule-status active">
										<span class="dashicons dashicons-yes-alt"></span>
										<?php esc_html_e( 'Active', 'b2b-sales-kit' ); ?>
									</span>
								</td>
								<td class="column-rule-actions">
									<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $rule['id'] . '&action=edit' ) ); ?>" 
									   class="button button-small" 
									   title="<?php esc_attr_e( 'Edit Rule', 'b2b-sales-kit' ); ?>">
										<span class="dashicons dashicons-edit"></span>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="rules-actions-footer">
				<div class="rules-quick-actions">
					<a href="<?php echo esc_url( add_query_arg( array(
						'post_type' => 'b2bsk_price_rule',
						'group_id' => $group_id
					), admin_url( 'post-new.php' ) ) ); ?>" class="button button-primary">
						<span class="dashicons dashicons-plus-alt"></span>
						<?php esc_html_e( 'Create New Rule', 'b2b-sales-kit' ); ?>
					</a>
					<a href="<?php echo esc_url( add_query_arg( array(
						'post_type' => 'b2bsk_price_rule',
						'target_group_id' => $group_id
					), admin_url( 'edit.php' ) ) ); ?>" class="button button-secondary">
						<span class="dashicons dashicons-admin-settings"></span>
						<?php esc_html_e( 'Manage All Rules', 'b2b-sales-kit' ); ?>
					</a>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Get rule indicators for a specific product.
	 *
	 * @param int $product_id Product ID
	 * @param string|int $group_id Group ID or 'b2c'
	 * @return array Array of indicator HTML strings
	 */
	private function get_product_rule_indicators( $product_id, $group_id ) {
		$indicators = array();
		
		// Check if dynamic rules module is active
		if ( ! B2BSK_Helper::is_module_active( 'dynamic_rules' ) ) {
			return $indicators;
		}

		// Get rules that could affect this product for this group
		$rules_query = array(
			'post_type' => 'b2bsk_price_rule',
			'posts_per_page' => -1,
			'post_status' => 'publish',
			'orderby' => 'menu_order',
			'order' => 'DESC'
		);

		// Build meta query for group targeting
		$meta_query = array( 'relation' => 'OR' );
		
		if ( 'b2c' === $group_id ) {
			// B2C rules: all registered users, B2C users, guest users
			$meta_query[] = array(
				'key' => '_b2bsk_applies_to_who_type',
				'value' => array( 'all_registered', 'b2c_users', 'guest_users' ),
				'compare' => 'IN'
			);
		} else {
			// B2B group rules
			$meta_query[] = array(
				'key' => '_b2bsk_applies_to_who_type',
				'value' => array( 'all_registered', 'b2b_users' ),
				'compare' => 'IN'
			);
			// Specific group targeting
			$meta_query[] = array(
				'relation' => 'AND',
				array(
					'key' => '_b2bsk_applies_to_who_type',
					'value' => 'groups',
					'compare' => '='
				),
				array(
					'key' => '_b2bsk_applies_to_who_ids',
					'value' => serialize( intval( $group_id ) ),
					'compare' => 'LIKE'
				)
			);
		}

		$rules_query['meta_query'] = $meta_query;
		$rules = get_posts( $rules_query );

		$affecting_rules = array(
			'discount' => false,
			'requirement' => false,
			'shipping' => false
		);

		foreach ( $rules as $rule ) {
			$rule_type = get_post_meta( $rule->ID, '_b2bsk_rule_type', true );
			$applies_to_type = get_post_meta( $rule->ID, '_b2bsk_applies_to_type', true );
			$applies_to_ids = get_post_meta( $rule->ID, '_b2bsk_applies_to_ids', true );

			// Check if rule applies to this product
			$rule_applies = false;

			if ( $applies_to_type === 'all_products' ) {
				$rule_applies = true;
			} elseif ( $applies_to_type === 'products' && is_array( $applies_to_ids ) ) {
				$rule_applies = in_array( $product_id, $applies_to_ids );
			} elseif ( $applies_to_type === 'categories' && is_array( $applies_to_ids ) ) {
				$product_categories = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
				$rule_applies = ! empty( array_intersect( $applies_to_ids, $product_categories ) );
			} elseif ( $applies_to_type === 'tags' && is_array( $applies_to_ids ) ) {
				$product_tags = wp_get_post_terms( $product_id, 'product_tag', array( 'fields' => 'ids' ) );
				$rule_applies = ! empty( array_intersect( $applies_to_ids, $product_tags ) );
			}

			if ( $rule_applies ) {
				// Categorize the rule type
				if ( in_array( $rule_type, array( 'discount_percentage', 'discount_amount', 'fixed_price', 'raise_price', 'cart_discount_percentage', 'cart_discount_amount' ) ) ) {
					$affecting_rules['discount'] = true;
				} elseif ( in_array( $rule_type, array( 'min_order_qty', 'max_order_qty', 'min_order_value', 'max_order_value', 'required_multiple' ) ) ) {
					$affecting_rules['requirement'] = true;
				} elseif ( $rule_type === 'free_shipping' ) {
					$affecting_rules['shipping'] = true;
				}
			}
		}

		// Create indicators based on affecting rules
		if ( $affecting_rules['discount'] ) {
			$indicators[] = '<span class="rule-indicator discount dashicons dashicons-tag" title="' . esc_attr__( 'Affected by pricing rules', 'b2b-sales-kit' ) . '"></span>';
		}
		if ( $affecting_rules['requirement'] ) {
			$indicators[] = '<span class="rule-indicator requirement dashicons dashicons-archive" title="' . esc_attr__( 'Has quantity/order requirements', 'b2b-sales-kit' ) . '"></span>';
		}
		if ( $affecting_rules['shipping'] ) {
			$indicators[] = '<span class="rule-indicator shipping dashicons dashicons-car" title="' . esc_attr__( 'Eligible for special shipping', 'b2b-sales-kit' ) . '"></span>';
		}

		return $indicators;
	}

	/**
	 * Calculate final product pricing after applying dynamic rules.
	 *
	 * @param int $product_id Product ID
	 * @param string|int $group_id Group ID or 'b2c'
	 * @param string $base_regular_price Base regular price
	 * @param string $base_sale_price Base sale price
	 * @return array Final pricing data
	 */
	private function calculate_final_product_pricing( $product_id, $group_id, $base_regular_price, $base_sale_price ) {
		$result = array(
			'final_regular_price' => $base_regular_price,
			'final_sale_price' => $base_sale_price,
			'has_rule_modifications' => false,
			'group_regular_price_active' => false,
			'group_sale_price_active' => false
		);

		// For B2B groups, check if group-specific pricing is set
		if ( 'b2c' !== $group_id ) {
			$group_regular_price = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
			$group_sale_price = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );
			
			// If group prices are set, they are FINAL (no dynamic rules applied)
			if ( ! empty( $group_regular_price ) || ! empty( $group_sale_price ) ) {
				$result['group_regular_price_active'] = ! empty( $group_regular_price );
				$result['group_sale_price_active'] = ! empty( $group_sale_price );
				$result['final_regular_price'] = ! empty( $group_regular_price ) ? $group_regular_price : $base_regular_price;
				$result['final_sale_price'] = ! empty( $group_sale_price ) ? $group_sale_price : $base_sale_price;
				return $result;
			}
		}

		// Check if dynamic rules module is active
		if ( ! B2BSK_Helper::is_module_active( 'dynamic_rules' ) ) {
			return $result;
		}

		// Try to use the pricing auditor for accurate rule calculations
		try {
			if ( class_exists( 'B2BSalesKit\Modules\DynamicRules\B2BSK_Pricing_Auditor' ) ) {
				$pricing_auditor = new \B2BSalesKit\Modules\DynamicRules\B2BSK_Pricing_Auditor();
				$audit_data = $pricing_auditor->audit_price( $product_id, $group_id );
				
				if ( isset( $audit_data['final_price_raw'] ) ) {
					$final_price = $audit_data['final_price_raw'];
					
					// Check if rules modified the price
					$original_price = floatval( $base_regular_price ?: get_post_meta( $product_id, '_regular_price', true ) );
					if ( abs( floatval( $final_price ) - $original_price ) > 0.01 ) {
						$result['has_rule_modifications'] = true;
						$result['final_regular_price'] = $final_price;
						
						// Find the last applied rule from audit steps
						if ( isset( $audit_data['steps'] ) && is_array( $audit_data['steps'] ) ) {
							$last_applied_rule = null;
							foreach ( $audit_data['steps'] as $step ) {
								// Look for dynamic rule steps that were applied
								if ( isset( $step['status'] ) && $step['status'] === 'applied' && 
									 isset( $step['name'] ) && strpos( $step['name'], 'Dynamic Rule:' ) !== false ) {
									$last_applied_rule = $step;
								}
							}
							
							if ( $last_applied_rule ) {
								// Extract rule ID from the source information
								if ( isset( $last_applied_rule['source'] ) && preg_match( '/Rule #(\d+)/', $last_applied_rule['source'], $matches ) ) {
									$rule_id = intval( $matches[1] );
									$rule_type = get_post_meta( $rule_id, '_b2bsk_rule_type', true );
									if ( $rule_type ) {
										$result['last_applied_rule_type'] = $rule_type;
										$result['last_applied_rule_id'] = $rule_id;
									}
								}
							}
						}
					}
				}
			} else {
				// Fallback: basic rule checking without full calculation
				$has_applicable_rules = $this->product_has_applicable_pricing_rules( $product_id, $group_id );
				if ( $has_applicable_rules ) {
					$result['has_rule_modifications'] = true;
					// Keep original prices as fallback since we can't calculate precisely
				}
			}
		} catch ( Exception $e ) {
			// Silent fallback - just use base prices
			error_log( 'B2B Sales Kit: Error calculating final pricing: ' . $e->getMessage() );
		}

		return $result;
	}

	/**
	 * Check if a product has applicable pricing rules for a group.
	 *
	 * @param int $product_id Product ID
	 * @param string|int $group_id Group ID or 'b2c'
	 * @return bool True if product has applicable rules
	 */
	private function product_has_applicable_pricing_rules( $product_id, $group_id ) {
		// Get rules that could affect pricing (not just requirements or shipping)
		$rules_query = array(
			'post_type' => 'b2bsk_price_rule',
			'posts_per_page' => 1, // We just need to know if any exist
			'post_status' => 'publish',
			'meta_query' => array(
				array(
					'key' => '_b2bsk_rule_type',
					'value' => array( 'discount_percentage', 'discount_amount', 'fixed_price', 'raise_price' ),
					'compare' => 'IN'
				)
			)
		);

		// Add group targeting query
		$meta_query = array( 'relation' => 'OR' );
		
		if ( 'b2c' === $group_id ) {
			$meta_query[] = array(
				'key' => '_b2bsk_applies_to_who_type',
				'value' => array( 'all_registered', 'b2c_users', 'guest_users' ),
				'compare' => 'IN'
			);
		} else {
			$meta_query[] = array(
				'key' => '_b2bsk_applies_to_who_type',
				'value' => array( 'all_registered', 'b2b_users' ),
				'compare' => 'IN'
			);
			$meta_query[] = array(
				'relation' => 'AND',
				array(
					'key' => '_b2bsk_applies_to_who_type',
					'value' => 'groups',
					'compare' => '='
				),
				array(
					'key' => '_b2bsk_applies_to_who_ids',
					'value' => serialize( intval( $group_id ) ),
					'compare' => 'LIKE'
				)
			);
		}

		$rules_query['meta_query'][] = $meta_query;
		$rules = get_posts( $rules_query );

		// Check if any of these rules apply to this product
		foreach ( $rules as $rule ) {
			$applies_to_type = get_post_meta( $rule->ID, '_b2bsk_applies_to_type', true );
			$applies_to_ids = get_post_meta( $rule->ID, '_b2bsk_applies_to_ids', true );

			if ( $applies_to_type === 'all_products' ) {
				return true;
			} elseif ( $applies_to_type === 'products' && is_array( $applies_to_ids ) && in_array( $product_id, $applies_to_ids ) ) {
				return true;
			} elseif ( $applies_to_type === 'categories' && is_array( $applies_to_ids ) ) {
				$product_categories = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
				if ( ! empty( array_intersect( $applies_to_ids, $product_categories ) ) ) {
					return true;
				}
			} elseif ( $applies_to_type === 'tags' && is_array( $applies_to_ids ) ) {
				$product_tags = wp_get_post_terms( $product_id, 'product_tag', array( 'fields' => 'ids' ) );
				if ( ! empty( array_intersect( $applies_to_ids, $product_tags ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Get recent products for B2C pricing display.
	 *
	 * @return array Array of product data
	 */
	private function get_recent_products_for_b2c() {
		$products = get_posts([
			'post_type' => 'product',
			'posts_per_page' => 10,
			'post_status' => 'publish',
			'orderby' => 'date',
			'order' => 'DESC'
		]);
		
		$product_data = [];
		foreach ( $products as $product_post ) {
			$product = wc_get_product( $product_post->ID );
			if ( ! $product ) continue;
			
			$product_data[] = [
				'id' => $product->get_id(),
				'name' => $product->get_name(),
				'regular_price' => $product->get_regular_price() ? wc_price( $product->get_regular_price() ) : '',
				'sale_price' => $product->get_sale_price() ? wc_price( $product->get_sale_price() ) : '',
				'status' => $product->is_on_sale() ? __( 'On Sale', 'b2b-sales-kit' ) : __( 'Regular', 'b2b-sales-kit' ),
				'edit_url' => get_edit_post_link( $product->get_id() )
			];
		}
		
		return $product_data;
	}

	/**
	 * Render B2C visibility management tab.
	 */
	private function render_b2c_visibility_tab() {
		// B2C now uses the unified visibility interface, just like B2B groups
		// This provides consistent UI, search, filtering, and dual-listbox functionality
		$this->render_unified_visibility_tab( 'b2c' );
	}

	/**
	 * Count B2B-only products that are hidden from B2C customers.
	 *
	 * @return int Number of B2B-only products
	 */
	private function count_b2b_only_products() {
		$args = [
			'post_type' => 'product',
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'fields' => 'ids',
			'meta_query' => [
				'relation' => 'OR',
				[
					'key' => '_b2bsk_hide_from_b2c',
					'value' => 'yes',
					'compare' => '='
				],
				[
					'key' => '_b2bsk_b2b_only',
					'value' => 'yes',
					'compare' => '='
				]
			]
		];
		
		$products = get_posts( $args );
		return count( $products );
	}

	/**
	 * Render list of B2B-only products.
	 */
	private function render_b2b_only_products_list() {
		$args = [
			'post_type' => 'product',
			'post_status' => 'publish',
			'posts_per_page' => 10,
			'meta_query' => [
				'relation' => 'OR',
				[
					'key' => '_b2bsk_hide_from_b2c',
					'value' => 'yes',
					'compare' => '='
				],
				[
					'key' => '_b2bsk_b2b_only',
					'value' => 'yes',
					'compare' => '='
				]
			]
		];
		
		$products = get_posts( $args );
		
		if ( empty( $products ) ) {
			echo '<p>' . esc_html__( 'No B2B-only products found. All products are visible to retail customers.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		
		echo '<table class="widefat">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Product', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Price', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Actions', 'b2b-sales-kit' ) . '</th>';
		echo '</tr></thead><tbody>';
		
		foreach ( $products as $product_post ) {
			$product = wc_get_product( $product_post->ID );
			if ( ! $product ) continue;
			
			echo '<tr>';
			echo '<td><a href="' . esc_url( get_edit_post_link( $product->get_id() ) ) . '" target="_blank">' . esc_html( $product->get_name() ) . '</a></td>';
			echo '<td>' . ( $product->get_price() ? wc_price( $product->get_price() ) : '—' ) . '</td>';
			echo '<td>' . esc_html__( 'B2B Only', 'b2b-sales-kit' ) . '</td>';
			echo '<td><a href="' . esc_url( get_edit_post_link( $product->get_id() ) ) . '" class="button button-small" target="_blank">' . esc_html__( 'Edit', 'b2b-sales-kit' ) . '</a></td>';
			echo '</tr>';
		}
		
		echo '</tbody></table>';
		
		if ( count( $products ) >= 10 ) {
			echo '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=product&meta_key=_b2bsk_b2b_only&meta_value=yes' ) ) . '" target="_blank">' . esc_html__( 'View all B2B-only products', 'b2b-sales-kit' ) . ' →</a></p>';
		}
	}

	/**
	 * Render B2C offers and promotions tab.
	 */
	private function render_b2c_offers_tab() {
		// B2C now uses the unified offers interface, providing both B2BSK offers and WooCommerce coupons
		// This creates a comprehensive "Promotions Command Center" for retail customers
		$this->render_unified_offers_tab( 'b2c' );
	}

	/**
	 * Count products currently on sale.
	 *
	 * @return int Number of products on sale
	 */
	private function count_products_on_sale() {
		$args = [
			'post_type' => 'product',
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'fields' => 'ids',
			'meta_query' => [
				[
					'key' => '_sale_price',
					'value' => '',
					'compare' => '!='
				]
			]
		];
		
		$products = get_posts( $args );
		return count( $products );
	}

	/**
	 * Count active coupons.
	 *
	 * @return int Number of active coupons
	 */
	private function count_active_coupons() {
		$args = [
			'post_type' => 'shop_coupon',
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'fields' => 'ids'
		];
		
		$coupons = get_posts( $args );
		return count( $coupons );
	}

	/**
	 * Get recent B2C customers.
	 *
	 * @param int $limit Number of customers to return.
	 * @return array Array of customer objects.
	 */
	private function get_recent_b2c_customers( $limit = 5 ) {
		$args = [
			'number' => $limit,
			'orderby' => 'user_registered',
			'order' => 'DESC',
			'meta_query' => [
				'relation' => 'OR',
				[
					'key' => '_b2bsk_is_b2b',
					'compare' => 'NOT EXISTS'
				],
				[
					'key' => '_b2bsk_is_b2b',
					'value' => 'yes',
					'compare' => '!='
				]
			]
		];
		
		$user_query = new \WP_User_Query( $args );
		return $user_query->get_results();
	}

	/**
	 * Get recent B2C activity for dashboard.
	 *
	 * @param int $limit Number of activities to return.
	 * @return array Array of activity items.
	 */
	private function get_recent_b2c_activity( $limit = 5 ) {
		$activities = [];
		
		// Get recent orders from B2C customers
		$recent_orders = B2BSK_Helper::get_recent_b2c_orders( $limit );
		foreach ( $recent_orders as $order ) {
			$customer_name = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
			$customer_name = trim( $customer_name ) ?: $order->get_billing_email();
			
			$activities[] = [
				'type' => 'order',
				'text' => sprintf(
					__( '%s placed order #%s for %s', 'b2b-sales-kit' ),
					esc_html( $customer_name ),
					$order->get_order_number(),
					$order->get_formatted_order_total()
				),
				'time' => human_time_diff( $order->get_date_created()->getTimestamp() ) . ' ago',
				'timestamp' => $order->get_date_created()->getTimestamp()
			];
		}
		
		// Get recent customer registrations (B2C only)
		$recent_customers = $this->get_recent_b2c_customers( 3 );
		foreach ( $recent_customers as $customer ) {
			$activities[] = [
				'type' => 'registration',
				'text' => sprintf(
					__( '%s registered as a customer', 'b2b-sales-kit' ),
					esc_html( $customer->display_name )
				),
				'time' => human_time_diff( strtotime( $customer->user_registered ) ) . ' ago',
				'timestamp' => strtotime( $customer->user_registered )
			];
		}
		
		// Sort by timestamp (newest first) and limit
		usort( $activities, function( $a, $b ) {
			return $b['timestamp'] - $a['timestamp'];
		});
		
		return array_slice( $activities, 0, $limit );
	}

	/**
	 * Render list of products currently on sale.
	 */
	private function render_sale_products_list() {
		$args = [
			'post_type' => 'product',
			'post_status' => 'publish',
			'posts_per_page' => 5,
			'meta_query' => [
				[
					'key' => '_sale_price',
					'value' => '',
					'compare' => '!='
				]
			]
		];
		
		$products = get_posts( $args );
		
		if ( empty( $products ) ) {
			echo '<p>' . esc_html__( 'No products are currently on sale.', 'b2b-sales-kit' ) . '</p>';
			return;
		}
		
		echo '<table class="widefat">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Product', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Regular Price', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Sale Price', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Savings', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Actions', 'b2b-sales-kit' ) . '</th>';
		echo '</tr></thead><tbody>';
		
		foreach ( $products as $product_post ) {
			$product = wc_get_product( $product_post->ID );
			if ( ! $product ) continue;
			
			$regular_price = $product->get_regular_price();
			$sale_price = $product->get_sale_price();
			$savings = $regular_price && $sale_price ? $regular_price - $sale_price : 0;
			
			echo '<tr>';
			echo '<td><a href="' . esc_url( get_edit_post_link( $product->get_id() ) ) . '" target="_blank">' . esc_html( $product->get_name() ) . '</a></td>';
			echo '<td>' . ( $regular_price ? wc_price( $regular_price ) : '—' ) . '</td>';
			echo '<td>' . ( $sale_price ? wc_price( $sale_price ) : '—' ) . '</td>';
			echo '<td>' . ( $savings > 0 ? wc_price( $savings ) : '—' ) . '</td>';
			echo '<td><a href="' . esc_url( get_edit_post_link( $product->get_id() ) ) . '" class="button button-small" target="_blank">' . esc_html__( 'Edit', 'b2b-sales-kit' ) . '</a></td>';
			echo '</tr>';
		}
		
		echo '</tbody></table>';
	}

	/**
	 * Render list of recent coupons.
	 */
	private function render_recent_coupons_list() {
		$args = [
			'post_type' => 'shop_coupon',
			'post_status' => 'publish',
			'posts_per_page' => 5,
			'orderby' => 'date',
			'order' => 'DESC'
		];
		
		$coupons = get_posts( $args );
		
		if ( empty( $coupons ) ) {
			echo '<p>' . esc_html__( 'No coupons found.', 'b2b-sales-kit' ) . ' <a href="' . esc_url( admin_url( 'post-new.php?post_type=shop_coupon' ) ) . '">' . esc_html__( 'Create your first coupon', 'b2b-sales-kit' ) . '</a></p>';
			return;
		}
		
		echo '<table class="widefat">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Code', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Type', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Amount', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Usage', 'b2b-sales-kit' ) . '</th>';
		echo '<th>' . esc_html__( 'Actions', 'b2b-sales-kit' ) . '</th>';
		echo '</tr></thead><tbody>';
		
		foreach ( $coupons as $coupon_post ) {
			$coupon = new \WC_Coupon( $coupon_post->ID );
			
			$discount_type = $coupon->get_discount_type();
			$amount = $coupon->get_amount();
			$usage_count = $coupon->get_usage_count();
			$usage_limit = $coupon->get_usage_limit();
			
			echo '<tr>';
			echo '<td><a href="' . esc_url( get_edit_post_link( $coupon->get_id() ) ) . '" target="_blank"><code>' . esc_html( $coupon->get_code() ) . '</code></a></td>';
			echo '<td>' . esc_html( wc_get_coupon_type( $discount_type ) ) . '</td>';
			echo '<td>' . ( $amount ? wc_price( $amount ) : '—' ) . '</td>';
			echo '<td>' . esc_html( $usage_count ) . ( $usage_limit ? ' / ' . esc_html( $usage_limit ) : '' ) . '</td>';
			echo '<td><a href="' . esc_url( get_edit_post_link( $coupon->get_id() ) ) . '" class="button button-small" target="_blank">' . esc_html__( 'Edit', 'b2b-sales-kit' ) . '</a></td>';
			echo '</tr>';
		}
		
		echo '</tbody></table>';
	}
}

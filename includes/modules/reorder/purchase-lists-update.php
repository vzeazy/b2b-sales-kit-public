<?php
/**
 * Updated render_purchase_lists_portal_content method for B2BSK_Module_Reorder class
 * 
 * This file contains the updated method to properly display purchase lists
 * with permissions check and accordion-style interface
 */

	/**
	 * Render Purchase Lists content for the B2B Portal tab.
	 * 
	 * @since 1.0.0
	 */
	public function render_purchase_lists_portal_content() {
		$current_user_id = get_current_user_id();
		
		// Check if user can use purchase lists
		$can_use = true;
		$purchase_lists_module = b2bsk()->get_core()->get_module( 'purchaselists' );
		
		if ( $purchase_lists_module && method_exists( $purchase_lists_module, 'can_user_use_purchase_lists' ) ) {
			// Use reflection to call private method
			$reflection = new \ReflectionMethod( $purchase_lists_module, 'can_user_use_purchase_lists' );
			$reflection->setAccessible( true );
			$can_use = $reflection->invoke( $purchase_lists_module, $current_user_id );
		}
		
		if ( ! $can_use ) {
			?>
			<div class="b2bsk-purchase-lists-portal">
				<div class="b2bsk-notice notice-info">
					<p><?php esc_html_e( 'You do not have permission to use purchase lists. Please contact your administrator.', 'b2b-sales-kit' ); ?></p>
				</div>
			</div>
			<?php
			return;
		}
		
		// Get user's purchase lists - remove the meta_query as it might be filtering out valid lists
		$lists = get_posts( array(
			'post_type' => 'b2bsk_plist',
			'post_status' => 'publish',
			'author' => $current_user_id,
			'orderby' => 'date',
			'order' => 'DESC',
			'posts_per_page' => -1,
		) );
		
		// Enqueue the purchase lists JavaScript
		wp_enqueue_script(
			'b2bsk-purchase-lists-portal',
			B2B_SALES_KIT_URL . 'assets/js/b2bsk-purchase-lists-portal.js',
			array( 'jquery', 'b2bsk-liveorder' ),
			B2B_SALES_KIT_VERSION,
			true
		);
		
		wp_localize_script(
			'b2bsk-purchase-lists-portal',
			'b2bsk_purchase_lists_vars',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'b2bsk_dashboard_nonce' ),
				'i18n' => array(
					'adding' => __( 'Adding...', 'b2b-sales-kit' ),
					'added' => __( 'Added to order', 'b2b-sales-kit' ),
					'error' => __( 'Error adding items', 'b2b-sales-kit' ),
					'confirm_delete' => __( 'Are you sure you want to delete this list?', 'b2b-sales-kit' ),
				),
			)
		);
		
		?>
		<div class="b2bsk-purchase-lists-portal">
			<?php if ( empty( $lists ) ) : ?>
				<div class="b2bsk-empty-state">
					<span class="dashicons dashicons-list-view"></span>
					<h3><?php esc_html_e( 'No Purchase Lists Found', 'b2b-sales-kit' ); ?></h3>
					<p><?php esc_html_e( 'You haven\'t created any purchase lists yet. Create your first list by saving items from the Quick Order Pad or Re-order Pad.', 'b2b-sales-kit' ); ?></p>
				</div>
			<?php else : ?>
				<div class="b2bsk-purchase-lists-table">
					<table class="b2bsk-orders-table">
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
								<?php
								$items = get_post_meta( $list->ID, '_b2bsk_list_items', true );
								$item_count = is_array( $items ) ? count( $items ) : 0;
								?>
								<tr class="b2bsk-purchase-list-row" data-list-id="<?php echo esc_attr( $list->ID ); ?>">
									<td class="list-name">
										<a href="#" class="toggle-list-details" data-list-id="<?php echo esc_attr( $list->ID ); ?>">
											<span class="dashicons dashicons-arrow-right accordion-icon"></span>
											<?php echo esc_html( $list->post_title ); ?>
										</a>
									</td>
									<td class="item-count"><?php echo esc_html( $item_count ); ?></td>
									<td class="list-date"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $list->post_date ) ) ); ?></td>
									<td class="list-actions">
										<button class="button add-list-to-order" data-list-id="<?php echo esc_attr( $list->ID ); ?>">
											<span class="dashicons dashicons-cart"></span>
											<?php esc_html_e( 'Add to Order', 'b2b-sales-kit' ); ?>
										</button>
										<button class="button button-link delete-list" data-list-id="<?php echo esc_attr( $list->ID ); ?>">
											<span class="dashicons dashicons-trash"></span>
										</button>
									</td>
								</tr>
								<tr class="list-details-row" style="display: none;" data-list-id="<?php echo esc_attr( $list->ID ); ?>">
									<td colspan="4">
										<div class="list-details-content">
											<div class="loading-spinner" style="display: none;">
												<span class="spinner is-active"></span>
											</div>
											<div class="list-items-table"></div>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
<?php
/**
 * Add these methods to the B2BSK_Module_Reorder class
 * Also add the action hooks in the init() method:
 * 
 * add_action( 'wp_ajax_b2bsk_get_purchase_list_items', array( $this, 'ajax_get_purchase_list_items' ) );
 * add_action( 'wp_ajax_b2bsk_delete_purchase_list', array( $this, 'ajax_delete_purchase_list' ) );
 */

	/**
	 * AJAX handler to get purchase list items
	 */
	public function ajax_get_purchase_list_items() {
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_dashboard_nonce', 'nonce', false ) ) {
			wp_send_json_error( __( 'Security check failed', 'b2b-sales-kit' ) );
		}

		$list_id = isset( $_POST['list_id'] ) ? absint( $_POST['list_id'] ) : 0;
		
		if ( ! $list_id ) {
			wp_send_json_error( __( 'Invalid list ID', 'b2b-sales-kit' ) );
		}

		// Check ownership
		$list = get_post( $list_id );
		if ( ! $list || $list->post_author != get_current_user_id() ) {
			wp_send_json_error( __( 'Permission denied', 'b2b-sales-kit' ) );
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
	 * AJAX handler to delete purchase list
	 */
	public function ajax_delete_purchase_list() {
		// Verify nonce
		if ( ! check_ajax_referer( 'b2bsk_dashboard_nonce', 'nonce', false ) ) {
			wp_send_json_error( __( 'Security check failed', 'b2b-sales-kit' ) );
		}

		$list_id = isset( $_POST['list_id'] ) ? absint( $_POST['list_id'] ) : 0;
		
		if ( ! $list_id ) {
			wp_send_json_error( __( 'Invalid list ID', 'b2b-sales-kit' ) );
		}

		// Check ownership
		$list = get_post( $list_id );
		if ( ! $list || $list->post_author != get_current_user_id() ) {
			wp_send_json_error( __( 'Permission denied', 'b2b-sales-kit' ) );
		}

		// Delete the list
		$result = wp_delete_post( $list_id, true );
		
		if ( $result ) {
			wp_send_json_success( array(
				'message' => __( 'Purchase list deleted successfully', 'b2b-sales-kit' ),
			) );
		} else {
			wp_send_json_error( __( 'Failed to delete purchase list', 'b2b-sales-kit' ) );
		}
	}
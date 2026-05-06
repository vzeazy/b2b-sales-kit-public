<?php
/**
 * Reorder Pad Template
 *
 * This template displays the Live Order Pad interface for B2B customers
 * to quickly reorder items from their purchase history.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Reorder
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Variables available in this template:
 * @var array $past_orders Array of past orders with items
 */
?>

<div id="reorder-pad-container" class="b2bsk-ordering-suite-container">
	<!-- Purchase History Panel -->
	<div class="purchase-history-panel">
		<?php if ( empty( $past_orders ) ) : ?>
			<?php
			\B2BSalesKit\Core\B2BSK_Template_Helpers::render_empty_state( array(
				'icon'        => 'shopping-cart',
				'title'       => __( 'No Previous Orders', 'b2b-sales-kit' ),
				'description' => __( 'Place your first order to see your purchase history here.', 'b2b-sales-kit' ),
				'debug_info'  => WP_DEBUG ? sprintf( 'User ID: %d', get_current_user_id() ) : null,
			) );
			?>
		<?php else : ?>
				<?php 
				// Flatten all items from all orders into a single list
				$all_items = array();
				$seen_products = array();
				
				foreach ( $past_orders as $order ) {
					foreach ( $order['items'] as $item ) {
						// Only include each product once (most recent occurrence)
						if ( ! isset( $seen_products[ $item['product_id'] ] ) ) {
							$item['last_ordered'] = $order['order_date'];
							$item['order_id'] = $order['order_id'];
							$all_items[] = $item;
							$seen_products[ $item['product_id'] ] = true;
						}
					}
				}
				?>
				
				<?php if ( empty( $all_items ) ) : ?>
					<?php
					\B2BSalesKit\Core\B2BSK_Template_Helpers::render_empty_state( array(
						'icon'        => 'package',
						'title'       => __( 'No Items Found', 'b2b-sales-kit' ),
						'description' => __( 'No items found in your recent orders.', 'b2b-sales-kit' ),
					) );
					?>
				<?php else : ?>
					
					<!-- Product Grid Container -->
					<div class="reorder-product-grid">
						<div class="reorder-product-header">
							<div class="count-text">
								<?php printf( _n( '%d product available for reorder', '%d products available for reorder', count( $all_items ), 'b2b-sales-kit' ), count( $all_items ) ); ?>
							</div>
						</div>
						
						<!-- Unified B2B Table View -->
						<div class="b2bsk-table-container reorder-table-container">
							<table class="b2bsk-table b2bsk-table--striped">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
										<th><?php esc_html_e( 'SKU', 'b2b-sales-kit' ); ?></th>
										<th><?php esc_html_e( 'Last Qty', 'b2b-sales-kit' ); ?></th>
										<th><?php esc_html_e( 'Quantity', 'b2b-sales-kit' ); ?></th>
										<th><?php esc_html_e( 'Price', 'b2b-sales-kit' ); ?></th>
										<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $all_items as $item ) : ?>
										<tr data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>">
											<td>
												<div class="b2bsk-product-info">
													<div class="b2bsk-product-name"><?php echo esc_html( $item['name'] ); ?></div>
													<div class="b2bsk-text-muted b2bsk-text-sm">
														<?php printf( esc_html__( 'Last ordered: %s', 'b2b-sales-kit' ), esc_html( date( 'M j, Y', strtotime( $item['last_ordered'] ) ) ) ); ?>
													</div>
												</div>
											</td>
											<td>
												<?php if ( ! empty( $item['sku'] ) ) : ?>
													<span class="b2bsk-sku"><?php echo esc_html( $item['sku'] ); ?></span>
												<?php else : ?>
													<span class="b2bsk-text-muted">-</span>
												<?php endif; ?>
											</td>
											<td>
												<span class="b2bsk-badge b2bsk-badge--secondary"><?php echo esc_html( $item['quantity'] ); ?></span>
											</td>
											<td>
												<input 
													type="number" 
													class="b2bsk-quantity-input reorder-quantity-input" 
													min="1" 
													step="1" 
													value="1"
													data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>"
													data-product-name="<?php echo esc_attr( $item['name'] ); ?>"
													data-product-price="<?php echo esc_attr( $item['price'] ); ?>"
													data-product-sku="<?php echo esc_attr( $item['sku'] ); ?>"
												/>
											</td>
											<td>
												<div class="b2bsk-price"><?php echo wc_price( $item['price'] ); ?></div>
											</td>
											<td>
												<button type="button" 
														class="b2bsk-btn b2bsk-btn--primary b2bsk-btn--small reorder-add-btn" 
														data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>"
														aria-label="<?php echo esc_attr( sprintf( __( 'Add %s to order', 'b2b-sales-kit' ), $item['name'] ) ); ?>">
													<?php echo \B2BSalesKit\Core\B2BSK_Template_Helpers::get_cart_plus_icon(); ?>
												</button>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						
						<!-- Mobile Card Layout (responsive) -->
						<div class="b2bsk-mobile-cards reorder-mobile-cards">
							<?php foreach ( $all_items as $item ) : ?>
								<div class="b2bsk-card b2bsk-mobile-card" data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>">
									<div class="b2bsk-card-header">
										<div class="b2bsk-card-title">
											<h4><?php echo esc_html( $item['name'] ); ?></h4>
											<?php if ( ! empty( $item['sku'] ) ) : ?>
												<div class="b2bsk-sku"><?php echo esc_html( $item['sku'] ); ?></div>
											<?php endif; ?>
											<div class="b2bsk-text-muted b2bsk-text-sm">
												<?php printf( esc_html__( 'Last ordered: %s', 'b2b-sales-kit' ), esc_html( date( 'M j, Y', strtotime( $item['last_ordered'] ) ) ) ); ?>
											</div>
										</div>
										<div class="b2bsk-price">
											<?php echo wc_price( $item['price'] ); ?>
										</div>
									</div>
									
									<div class="b2bsk-card-content">
										<div class="b2bsk-flex b2bsk-items-center b2bsk-gap-8">
											<label class="b2bsk-label"><?php esc_html_e( 'Qty:', 'b2b-sales-kit' ); ?></label>
											<input 
												type="number" 
												class="b2bsk-quantity-input reorder-quantity-input" 
												min="1" 
												step="1" 
												value="1"
												data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>"
												data-product-name="<?php echo esc_attr( $item['name'] ); ?>"
												data-product-price="<?php echo esc_attr( $item['price'] ); ?>"
												data-product-sku="<?php echo esc_attr( $item['sku'] ); ?>"
											/>
											<span class="b2bsk-text-muted b2bsk-text-sm"><?php printf( esc_html__( '(Last: %d)', 'b2b-sales-kit' ), $item['quantity'] ); ?></span>
											<button type="button" 
												class="b2bsk-btn b2bsk-btn--primary b2bsk-btn--small reorder-add-btn" 
												data-product-id="<?php echo esc_attr( $item['product_id'] ); ?>"
												aria-label="<?php echo esc_attr( sprintf( __( 'Add %s to order', 'b2b-sales-kit' ), $item['name'] ) ); ?>">
												<?php echo \B2BSalesKit\Core\B2BSK_Template_Helpers::get_cart_plus_icon(); ?>
											</button>
										</div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>

	<!-- Loading Overlay -->
	<div id="reorder-loading-overlay" class="loading-overlay" style="display: none;">
		<div class="loading-content">
			<div class="spinner"></div>
			<p><?php esc_html_e( 'Adding items to cart...', 'b2b-sales-kit' ); ?></p>
		</div>
	</div>
</div>
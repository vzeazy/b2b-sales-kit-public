<?php
/**
 * Quote Request Frontend Interface
 *
 * Handles the frontend My Account integration for quote requests,
 * including quote listing and individual quote viewing.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Quotes/Frontend
 */

namespace B2BSalesKit\Modules\Quotes\Frontend;

/**
 * Quote request frontend class.
 */
class B2BSK_Quotes_Frontend {

	/**
	 * Initialize frontend interface.
	 */
	public function init() {
		// My Account integration
		add_action( 'init', array( $this, 'add_my_account_endpoints' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_my_account_menu_item' ) );
		add_action( 'woocommerce_account_quotes_endpoint', array( $this, 'render_quotes_page' ) );
		add_action( 'woocommerce_account_quote_endpoint', array( $this, 'render_single_quote_page' ) );
		
		// Frontend scripts
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
		
		// Query vars
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
	}

	/**
	 * Add My Account endpoints.
	 */
	public function add_my_account_endpoints() {
		add_rewrite_endpoint( 'quotes', EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( 'quote', EP_ROOT | EP_PAGES );
	}

	/**
	 * Add query vars.
	 *
	 * @param array $vars Query vars.
	 * @return array Modified query vars.
	 */
	public function add_query_vars( $vars ) {
		$vars[] = 'quotes';
		$vars[] = 'quote';
		return $vars;
	}

	/**
	 * Add quotes to My Account menu.
	 *
	 * @param array $items Menu items.
	 * @return array Modified menu items.
	 */
	public function add_my_account_menu_item( $items ) {
		// Only show for B2B users
		if ( ! is_user_logged_in() ) {
			return $items;
		}
		
		// Check if user is B2B using the helper class
		if ( function_exists( 'b2bsk' ) && b2bsk()->get_core() ) {
			$helper_class = '\\B2BSalesKit\\Core\\B2BSK_Helper';
			if ( class_exists( $helper_class ) && method_exists( $helper_class, 'is_b2b_user' ) ) {
				if ( ! $helper_class::is_b2b_user() ) {
					return $items;
				}
			}
		}
		
		$new_items = array();
		
		foreach ( $items as $key => $item ) {
			$new_items[ $key ] = $item;
			
			if ( 'orders' === $key ) {
				$pending_count = $this->get_user_pending_quotes_count();
				$badge = $pending_count > 0 ? ' <span class="count">(' . $pending_count . ')</span>' : '';
				$new_items['quotes'] = __( 'Quote Requests', 'b2b-sales-kit' ) . $badge;
			}
		}
		
		return $new_items;
	}

	/**
	 * Get pending quotes count for current user.
	 *
	 * @return int Pending quotes count.
	 */
	private function get_user_pending_quotes_count() {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return 0;
		}

		// Include the Quote Request CPT class
		require_once dirname( __DIR__ ) . '/class-b2bsk-quote-request-cpt.php';
		
		$quotes = \B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::get_user_quote_requests( $user_id, array(
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_quote_status',
					'value'   => array( 'pending_customer_response' ),
					'compare' => 'IN',
				),
			),
		) );

		return count( $quotes );
	}

	/**
	 * Render quotes listing page in My Account.
	 */
	public function render_quotes_page() {
		$user_id = get_current_user_id();
		
		// Include the Quote Request CPT class
		require_once dirname( __DIR__ ) . '/class-b2bsk-quote-request-cpt.php';
		
		$quotes = \B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::get_user_quote_requests( $user_id, array(
			'posts_per_page' => 20,
		) );

		?>
		<div class="b2bsk-quotes">
			<?php if ( empty( $quotes ) ) : ?>
				<div class="woocommerce-info">
					<p><?php esc_html_e( 'You have not submitted any quote requests yet.', 'b2b-sales-kit' ); ?></p>
				</div>
			<?php else : ?>
				<table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive my_account_orders account-orders-table">
					<thead>
						<tr>
							<th class="woocommerce-orders-table__header woocommerce-orders-table__header-quote-number">
								<span class="nobr"><?php esc_html_e( 'Quote #', 'b2b-sales-kit' ); ?></span>
							</th>
							<th class="woocommerce-orders-table__header woocommerce-orders-table__header-quote-date">
								<span class="nobr"><?php esc_html_e( 'Date', 'b2b-sales-kit' ); ?></span>
							</th>
							<th class="woocommerce-orders-table__header woocommerce-orders-table__header-quote-status">
								<span class="nobr"><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></span>
							</th>
							<th class="woocommerce-orders-table__header woocommerce-orders-table__header-quote-items">
								<span class="nobr"><?php esc_html_e( 'Items', 'b2b-sales-kit' ); ?></span>
							</th>
							<th class="woocommerce-orders-table__header woocommerce-orders-table__header-quote-value">
								<span class="nobr"><?php esc_html_e( 'Value', 'b2b-sales-kit' ); ?></span>
							</th>
							<th class="woocommerce-orders-table__header woocommerce-orders-table__header-quote-actions">
								<span class="nobr"><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></span>
							</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $quotes as $quote ) : ?>
							<?php $this->render_quote_row( $quote ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render individual quote row.
	 *
	 * @param array $quote Quote data.
	 */
	private function render_quote_row( $quote ) {
		$quote_id = $quote['id'];
		$status = $quote['status'];
		$submission_date = $quote['submission_date'];
		$items = $quote['items'];
		$admin_response = $quote['admin_response'];
		
		// Calculate total value
		$total_value = 0;
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				$total_value += $item['total'] ?? ( ( $item['price'] ?? 0 ) * ( $item['quantity'] ?? 1 ) );
			}
		}
		
		// Status labels and colors
		$status_labels = array(
			'pending_review'             => __( 'Pending Review', 'b2b-sales-kit' ),
			'pending_customer_response'  => __( 'Response Available', 'b2b-sales-kit' ),
			'converted_to_offer'         => __( 'Converted to Offer', 'b2b-sales-kit' ),
			'converted_to_order'         => __( 'Order Created', 'b2b-sales-kit' ),
			'accepted'                   => __( 'Accepted', 'b2b-sales-kit' ),
			'rejected'                   => __( 'Rejected', 'b2b-sales-kit' ),
			'archived'                   => __( 'Archived', 'b2b-sales-kit' ),
		);
		
		$status_classes = array(
			'pending_review'             => 'status-pending',
			'pending_customer_response'  => 'status-processing',
			'converted_to_offer'         => 'status-on-hold',
			'converted_to_order'         => 'status-completed',
			'accepted'                   => 'status-completed',
			'rejected'                   => 'status-cancelled',
			'archived'                   => 'status-refunded',
		);
		
		$status_label = $status_labels[ $status ] ?? $status;
		$status_class = $status_classes[ $status ] ?? 'status-pending';
		$has_response = ! empty( $admin_response );
		
		?>
		<tr class="woocommerce-orders-table__row woocommerce-orders-table__row--status-<?php echo esc_attr( $status ); ?> quote">
			<td class="woocommerce-orders-table__cell woocommerce-orders-table__cell-quote-number" data-title="<?php esc_attr_e( 'Quote #', 'b2b-sales-kit' ); ?>">
				<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'quote' ) . $quote_id . '/' ); ?>">
					#<?php echo esc_html( $quote_id ); ?>
				</a>
			</td>
			<td class="woocommerce-orders-table__cell woocommerce-orders-table__cell-quote-date" data-title="<?php esc_attr_e( 'Date', 'b2b-sales-kit' ); ?>">
				<time datetime="<?php echo esc_attr( date( 'c', strtotime( $submission_date ) ) ); ?>">
					<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $submission_date ) ) ); ?>
				</time>
			</td>
			<td class="woocommerce-orders-table__cell woocommerce-orders-table__cell-quote-status" data-title="<?php esc_attr_e( 'Status', 'b2b-sales-kit' ); ?>">
				<mark class="order-status <?php echo esc_attr( $status_class ); ?>">
					<?php echo esc_html( $status_label ); ?>
					<?php if ( $has_response && 'pending_customer_response' === $status ) : ?>
						<span class="new-response-indicator"><?php esc_html_e( '(New)', 'b2b-sales-kit' ); ?></span>
					<?php endif; ?>
				</mark>
			</td>
			<td class="woocommerce-orders-table__cell woocommerce-orders-table__cell-quote-items" data-title="<?php esc_attr_e( 'Items', 'b2b-sales-kit' ); ?>">
				<?php echo esc_html( is_array( $items ) ? count( $items ) : 0 ); ?>
			</td>
			<td class="woocommerce-orders-table__cell woocommerce-orders-table__cell-quote-value" data-title="<?php esc_attr_e( 'Value', 'b2b-sales-kit' ); ?>">
				<?php echo $total_value > 0 ? wc_price( $total_value ) : esc_html__( 'TBD', 'b2b-sales-kit' ); ?>
			</td>
			<td class="woocommerce-orders-table__cell woocommerce-orders-table__cell-quote-actions" data-title="<?php esc_attr_e( 'Actions', 'b2b-sales-kit' ); ?>">
				<?php if ( 'converted_to_order' === $status ) : ?>
					<?php $order_info = $this->get_quote_order_info( $quote_id ); ?>
					<?php if ( $order_info ) : ?>
						<a href="<?php echo esc_url( $order_info['order_url'] ); ?>" class="woocommerce-button button">
							<?php esc_html_e( 'View Order', 'b2b-sales-kit' ); ?>
						</a>
						<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'quote' ) . $quote_id . '/' ); ?>" class="woocommerce-button button alt">
							<?php esc_html_e( 'View Quote', 'b2b-sales-kit' ); ?>
						</a>
					<?php else : ?>
						<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'quote' ) . $quote_id . '/' ); ?>" class="woocommerce-button button">
							<?php esc_html_e( 'View', 'b2b-sales-kit' ); ?>
						</a>
					<?php endif; ?>
				<?php else : ?>
					<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'quote' ) . $quote_id . '/' ); ?>" class="woocommerce-button button">
						<?php esc_html_e( 'View', 'b2b-sales-kit' ); ?>
					</a>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render single quote page in My Account.
	 */
	public function render_single_quote_page() {
		$quote_id = get_query_var( 'quote' );
		$user_id = get_current_user_id();
		
		if ( ! $quote_id ) {
			echo '<div class="woocommerce-error">' . esc_html__( 'Quote not found.', 'b2b-sales-kit' ) . '</div>';
			return;
		}
		
		// Include the Quote Request CPT class
		require_once dirname( __DIR__ ) . '/class-b2bsk-quote-request-cpt.php';
		
		$quote = \B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::get_quote_request( $quote_id );
		
		if ( ! $quote ) {
			echo '<div class="woocommerce-error">' . esc_html__( 'Quote not found.', 'b2b-sales-kit' ) . '</div>';
			return;
		}
		
		// Check if user owns this quote
		if ( $quote['user_id'] != $user_id ) {
			echo '<div class="woocommerce-error">' . esc_html__( 'You do not have permission to view this quote.', 'b2b-sales-kit' ) . '</div>';
			return;
		}
		
		$this->render_single_quote_content( $quote );
	}

	/**
	 * Render single quote content.
	 *
	 * @param array $quote Quote data.
	 */
	private function render_single_quote_content( $quote ) {
		$quote_id = $quote['id'];
		$status = $quote['status'];
		$submission_date = $quote['submission_date'];
		$initial_message = $quote['initial_message'];
		$admin_response = $quote['admin_response'];
		$items = $quote['items'];
		$custom_fields = $quote['custom_fields'];
		$offer_id = $quote['offer_id'];
		
		// Status labels
		$status_labels = array(
			'pending_review'             => __( 'Pending Review', 'b2b-sales-kit' ),
			'pending_customer_response'  => __( 'Response Available', 'b2b-sales-kit' ),
			'converted_to_offer'         => __( 'Converted to Offer', 'b2b-sales-kit' ),
			'converted_to_order'         => __( 'Order Created', 'b2b-sales-kit' ),
			'accepted'                   => __( 'Accepted', 'b2b-sales-kit' ),
			'rejected'                   => __( 'Rejected', 'b2b-sales-kit' ),
			'archived'                   => __( 'Archived', 'b2b-sales-kit' ),
		);
		
		?>
		<div class="b2bsk-quote-view">
			<header class="woocommerce-order-details__header">
				<h1><?php printf( esc_html__( 'Quote Request #%d', 'b2b-sales-kit' ), $quote_id ); ?></h1>
				<p>
					<?php esc_html_e( 'Submitted:', 'b2b-sales-kit' ); ?> 
					<strong><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $submission_date ) ) ); ?></strong>
					<mark class="order-status <?php echo esc_attr( str_replace( 'pending', 'status-pending', str_replace( 'completed', 'status-completed', str_replace( 'cancelled', 'status-cancelled', $status ) ) ) ); ?>">
						<?php echo esc_html( $status_labels[ $status ] ?? $status ); ?>
					</mark>
				</p>
			</header>

			<div class="quote-content">
				<section class="woocommerce-order-details">
					<h2><?php esc_html_e( 'Your Original Request', 'b2b-sales-kit' ); ?></h2>
					<div class="quote-message">
						<?php echo wp_kses_post( wpautop( $initial_message ) ); ?>
					</div>
				</section>

				<?php if ( ! empty( $items ) && is_array( $items ) ) : ?>
					<section class="woocommerce-order-details">
						<h2><?php esc_html_e( 'Requested Products', 'b2b-sales-kit' ); ?></h2>
						<table class="woocommerce-table woocommerce-table--order-details shop_table order_details">
							<thead>
								<tr>
									<th class="quote-item-name"><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
									<th class="quote-item-quantity"><?php esc_html_e( 'Quantity', 'b2b-sales-kit' ); ?></th>
									<th class="quote-item-price"><?php esc_html_e( 'Price at Request', 'b2b-sales-kit' ); ?></th>
									<th class="quote-item-total"><?php esc_html_e( 'Line Total', 'b2b-sales-kit' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php 
								$total_value = 0;
								foreach ( $items as $item ) : 
									$product_id = $item['product_id'] ?? 0;
									$product_name = $item['product_name'] ?? __( 'Unknown Product', 'b2b-sales-kit' );
									$quantity = $item['quantity'] ?? 1;
									$price = $item['price'] ?? 0;
									$line_total = $item['total'] ?? ( $price * $quantity );
									
									$total_value += $line_total;
									
									// Try to get current product
									$current_product = wc_get_product( $product_id );
								?>
									<tr class="quote-item">
										<td class="quote-item-name">
											<?php if ( $current_product ) : ?>
												<a href="<?php echo esc_url( $current_product->get_permalink() ); ?>" target="_blank">
													<?php echo esc_html( $product_name ); ?>
												</a>
											<?php else : ?>
												<?php echo esc_html( $product_name ); ?>
											<?php endif; ?>
										</td>
										<td class="quote-item-quantity"><?php echo esc_html( $quantity ); ?></td>
										<td class="quote-item-price"><?php echo wc_price( $price ); ?></td>
										<td class="quote-item-total"><?php echo wc_price( $line_total ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
							<tfoot>
								<tr class="quote-total">
									<th colspan="3"><?php esc_html_e( 'Total Request Value:', 'b2b-sales-kit' ); ?></th>
									<td><?php echo wc_price( $total_value ); ?></td>
								</tr>
							</tfoot>
						</table>
					</section>
				<?php endif; ?>

				<?php if ( ! empty( $custom_fields ) && is_array( $custom_fields ) ) : ?>
					<div class="quote-section quote-custom-fields">
						<h3><?php esc_html_e( 'Additional Information', 'b2b-sales-kit' ); ?></h3>
						<dl class="custom-fields-list">
							<?php foreach ( $custom_fields as $field_id => $value ) : ?>
								<dt><?php echo esc_html( get_the_title( $field_id ) ?: "Field #{$field_id}" ); ?></dt>
								<dd><?php echo esc_html( $value ); ?></dd>
							<?php endforeach; ?>
						</dl>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $admin_response ) ) : ?>
					<div class="quote-section quote-admin-response">
						<h3><?php esc_html_e( 'Our Response', 'b2b-sales-kit' ); ?></h3>
						<div class="admin-response-content">
							<?php echo wp_kses_post( wpautop( $admin_response ) ); ?>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( 'converted_to_order' === $status ) : ?>
					<?php $order_info = $this->get_quote_order_info( $quote_id ); ?>
					<?php if ( $order_info ) : ?>
						<div class="quote-section quote-order-created">
							<h3><?php esc_html_e( 'Order Created', 'b2b-sales-kit' ); ?></h3>
							<div class="order-created-info">
								<p><?php esc_html_e( 'Your quote has been converted to order:', 'b2b-sales-kit' ); ?></p>
								<div class="order-details-summary">
									<strong><?php printf( esc_html__( 'Order #%s', 'b2b-sales-kit' ), $order_info['order_number'] ); ?></strong>
									<span class="order-status"><?php echo esc_html( ucfirst( $order_info['order_status'] ) ); ?></span>
									<span class="order-total"><?php echo $order_info['order_total']; ?></span>
								</div>
								<div class="order-actions">
									<a href="<?php echo esc_url( $order_info['order_url'] ); ?>" class="button primary">
										<?php esc_html_e( 'View Your Order', 'b2b-sales-kit' ); ?>
									</a>
									<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>" class="button secondary">
										<?php esc_html_e( 'All Orders', 'b2b-sales-kit' ); ?>
									</a>
								</div>
							</div>
						</div>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( $offer_id ) : ?>
					<div class="quote-section quote-related-offer">
						<h3><?php esc_html_e( 'Related Offer', 'b2b-sales-kit' ); ?></h3>
						<p>
							<?php esc_html_e( 'We have created a special offer based on your quote request.', 'b2b-sales-kit' ); ?>
							<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'offers' ) ); ?>" class="button">
								<?php esc_html_e( 'View Your Offers', 'b2b-sales-kit' ); ?>
							</a>
						</p>
					</div>
				<?php endif; ?>
			</div>

			<div class="quote-actions">
				<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'quotes' ) ); ?>" class="button">
					<?php esc_html_e( '← Back to Quote Requests', 'b2b-sales-kit' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Enqueue frontend scripts and styles.
	 */
	public function enqueue_frontend_scripts() {
		if ( is_account_page() ) {
			// Enqueue shared styles first
			wp_enqueue_style(
				'b2bsk-my-account-shared',
				B2B_SALES_KIT_URL . 'assets/css/my-account-shared.css',
				array(),
				B2B_SALES_KIT_VERSION
			);
			
			// Enqueue minimal module-specific styles
			wp_enqueue_style(
				'b2bsk-quotes-frontend',
				plugin_dir_url( __FILE__ ) . '../assets/quotes-frontend.css',
				array( 'b2bsk-my-account-shared' ),
				'1.0.0'
			);
		}
	}

	/**
	 * Get order information for a converted quote.
	 *
	 * @param int $quote_id Quote ID to check for order conversion.
	 * @return array|false Order information array or false if no order found or access denied.
	 */
	private function get_quote_order_info( $quote_id ) {
		$order_id = get_post_meta( $quote_id, '_b2bsk_quote_order_id', true );
		
		if ( ! $order_id ) {
			return false;
		}
		
		$order = wc_get_order( $order_id );
		
		// Security: Verify user owns the order
		if ( ! $order || $order->get_customer_id() !== get_current_user_id() ) {
			return false;
		}
		
		return array(
			'order_id' => $order_id,
			'order_number' => $order->get_order_number(),
			'order_url' => $order->get_view_order_url(),
			'order_status' => $order->get_status(),
			'order_total' => $order->get_formatted_order_total()
		);
	}
}
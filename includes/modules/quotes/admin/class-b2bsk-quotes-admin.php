<?php
/**
 * Quote Request Admin Interface
 *
 * Handles the admin interface for quote requests including metaboxes,
 * list table columns, and admin-specific functionality.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Quotes/Admin
 */

namespace B2BSalesKit\Modules\Quotes\Admin;

/**
 * Quote request admin class.
 */
class B2BSK_Quotes_Admin {

	/**
	 * Initialize admin interface.
	 */
	public function init() {
		add_action( 'add_meta_boxes', array( $this, 'add_metaboxes' ) );
		add_action( 'save_post_b2bsk_quote_req', array( $this, 'save_quote_meta' ), 10, 2 );
		
		// Admin columns
		add_filter( 'manage_b2bsk_quote_req_posts_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_b2bsk_quote_req_posts_custom_column', array( $this, 'display_admin_columns' ), 10, 2 );
		add_filter( 'manage_edit-b2bsk_quote_req_sortable_columns', array( $this, 'make_columns_sortable' ) );
		
		// Admin scripts and styles
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		
		// AJAX handlers
		add_action( 'wp_ajax_b2b_sales_kit_send_quote_response', array( $this, 'handle_send_quote_response' ) );
		add_action( 'wp_ajax_b2bsk_convert_quote_to_pricing_rule', array( $this, 'ajax_convert_quote_to_pricing_rule' ) );
		
		// Admin list table enhancements
		add_action( 'pre_get_posts', array( $this, 'default_quote_filter' ) );
		add_filter( 'views_edit-b2bsk_quote_req', array( $this, 'modify_admin_views' ) );
	}

	/**
	 * Add metaboxes for quote requests.
	 */
	public function add_metaboxes() {
		add_meta_box(
			'b2bsk-quote-details',
			__( 'Quote Request Details', 'b2b-sales-kit' ),
			array( $this, 'render_quote_details_metabox' ),
			'b2bsk_quote_req',
			'normal',
			'high'
		);

		add_meta_box(
			'b2bsk-quote-items',
			__( 'Requested Products', 'b2b-sales-kit' ),
			array( $this, 'render_quote_items_metabox' ),
			'b2bsk_quote_req',
			'normal',
			'high'
		);

		add_meta_box(
			'b2bsk-quote-management',
			__( 'Quote Management', 'b2b-sales-kit' ),
			array( $this, 'render_quote_management_metabox' ),
			'b2bsk_quote_req',
			'side',
			'high'
		);

		add_meta_box(
			'b2bsk-quote-actions',
			__( 'Actions', 'b2b-sales-kit' ),
			array( $this, 'render_quote_actions_metabox' ),
			'b2bsk_quote_req',
			'side',
			'default'
		);
	}

	/**
	 * Render quote details metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_quote_details_metabox( $post ) {
		$quote_number = get_post_meta( $post->ID, '_b2bsk_quote_number', true );
		$user_id = get_post_meta( $post->ID, '_b2bsk_quote_user_id', true );
		$user_name = get_post_meta( $post->ID, '_b2bsk_quote_user_name', true );
		$user_email = get_post_meta( $post->ID, '_b2bsk_quote_user_email', true );
		$initial_message = get_post_meta( $post->ID, '_b2bsk_quote_initial_message', true );
		$group_id = get_post_meta( $post->ID, '_b2bsk_quote_group_id', true );
		$submission_date = get_post_meta( $post->ID, '_b2bsk_quote_submission_date', true );
		$custom_fields = get_post_meta( $post->ID, '_b2bsk_quote_custom_fields', true );

		?>
		<table class="form-table">
			<?php if ( $quote_number ) : ?>
				<tr>
					<th><?php esc_html_e( 'Quote Number', 'b2b-sales-kit' ); ?></th>
					<td>
						<strong class="b2bsk-quote-number">#<?php echo esc_html( $quote_number ); ?></strong>
					</td>
				</tr>
			<?php endif; ?>
			
			<tr>
				<th><?php esc_html_e( 'Customer', 'b2b-sales-kit' ); ?></th>
				<td>
					<?php if ( $user_id ) : ?>
						<a href="<?php echo esc_url( get_edit_user_link( $user_id ) ); ?>" target="_blank">
							<strong><?php echo esc_html( $user_name ); ?></strong>
						</a><br>
						<small><?php echo esc_html( $user_email ); ?></small>
					<?php else : ?>
						<strong><?php echo esc_html( $user_name ); ?></strong><br>
						<small><?php echo esc_html( $user_email ); ?></small>
						<br><em><?php esc_html_e( '(Guest user)', 'b2b-sales-kit' ); ?></em>
					<?php endif; ?>
				</td>
			</tr>

			<?php if ( $group_id && function_exists('b2bsk') ) : ?>
				<tr>
					<th><?php esc_html_e( 'Customer Group', 'b2b-sales-kit' ); ?></th>
					<td>
						<?php
						$group_post = get_post( $group_id );
						if ( $group_post ) {
							echo '<a href="' . esc_url( get_edit_post_link( $group_id ) ) . '" target="_blank">';
							echo esc_html( $group_post->post_title );
							echo '</a>';
						} else {
							esc_html_e( 'Group not found', 'b2b-sales-kit' );
						}
						?>
					</td>
				</tr>
			<?php endif; ?>

			<tr>
				<th><?php esc_html_e( 'Submission Date', 'b2b-sales-kit' ); ?></th>
				<td>
					<?php
					if ( $submission_date ) {
						echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $submission_date ) ) );
					} else {
						echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $post->post_date ) ) );
					}
					?>
				</td>
			</tr>

			<tr>
				<th><?php esc_html_e( 'Initial Message', 'b2b-sales-kit' ); ?></th>
				<td>
					<div class="b2bsk-initial-message">
						<?php echo wp_kses_post( wpautop( $initial_message ) ); ?>
					</div>
				</td>
			</tr>

			<?php if ( ! empty( $custom_fields ) && is_array( $custom_fields ) ) : ?>
				<tr>
					<th><?php esc_html_e( 'Custom Fields', 'b2b-sales-kit' ); ?></th>
					<td>
						<table class="widefat">
							<?php foreach ( $custom_fields as $field_id => $value ) : ?>
								<tr>
									<td><strong><?php echo esc_html( get_the_title( $field_id ) ?: "Field #{$field_id}" ); ?></strong></td>
									<td><?php echo esc_html( $value ); ?></td>
								</tr>
							<?php endforeach; ?>
						</table>
					</td>
				</tr>
			<?php endif; ?>
		</table>
		
		<?php $this->display_quote_addresses( $post->ID ); ?>
		<?php
	}

	/**
	 * Render quote items metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_quote_items_metabox( $post ) {
		$items = get_post_meta( $post->ID, '_b2bsk_quote_items', true );

		if ( empty( $items ) || ! is_array( $items ) ) {
			echo '<div class="quote-items-empty">';
			echo '<div class="dashicons dashicons-cart b2bsk-empty-cart-icon"></div>';
			echo '<p><em>' . esc_html__( 'No specific products requested (general inquiry).', 'b2b-sales-kit' ) . '</em></p>';
			echo '</div>';
			return;
		}

		?>
		<div class="woocommerce-order-items-wrapper">
			<table class="widefat woocommerce-order-items">
				<thead>
					<tr>
						<th class="item-name"><?php esc_html_e( 'Item', 'b2b-sales-kit' ); ?></th>
						<th class="item-cost"><?php esc_html_e( 'Cost', 'b2b-sales-kit' ); ?></th>
						<th class="item-quantity"><?php esc_html_e( 'Qty', 'b2b-sales-kit' ); ?></th>
						<th class="item-total"><?php esc_html_e( 'Total', 'b2b-sales-kit' ); ?></th>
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
						
						// Try to get current product for comparison
						$current_product = wc_get_product( $product_id );
						$current_price = $item['current_price'] ?? ($current_product ? $current_product->get_price() : 0);
						$price_changed = $current_price != $price && $current_product;
						$product_status = $item['product_status'] ?? 'unknown';
					?>
						<tr class="item">
							<td class="item-name">
								<?php if ( $current_product ) : ?>
									<div class="item-name-wrapper">
										<a href="<?php echo esc_url( get_edit_post_link( $product_id ) ); ?>" target="_blank" class="item-name-link">
											<?php echo esc_html( $product_name ); ?>
										</a>
										<div class="item-meta">
											<small class="item-sku"><?php esc_html_e( 'SKU:', 'b2b-sales-kit' ); ?> <?php echo esc_html( $current_product->get_sku() ?: __( 'N/A', 'b2b-sales-kit' ) ); ?></small>
											<?php if ( $item['variation_id'] ?? 0 ) : ?>
												<br><small class="item-variation"><?php esc_html_e( 'Variation ID:', 'b2b-sales-kit' ); ?> <?php echo esc_html( $item['variation_id'] ); ?></small>
											<?php endif; ?>
										</div>
									</div>
								<?php else : ?>
									<div class="item-name-wrapper">
										<span class="item-name-text"><?php echo esc_html( $product_name ); ?></span>
										<div class="item-meta">
											<small class="item-status-error"><?php esc_html_e( 'Product no longer exists', 'b2b-sales-kit' ); ?></small>
										</div>
									</div>
								<?php endif; ?>
							</td>
							<td class="item-cost">
								<div class="item-cost-wrapper">
									<span class="item-cost-amount"><?php echo wc_price( $price ); ?></span>
									<?php if ( $price_changed && $current_product ) : ?>
										<div class="item-cost-current">
											<small><?php esc_html_e( 'Current:', 'b2b-sales-kit' ); ?> <?php echo wc_price( $current_price ); ?></small>
											<?php if ( $current_price > $price ) : ?>
												<span class="price-increase-indicator" title="<?php esc_attr_e( 'Price has increased', 'b2b-sales-kit' ); ?>">↑</span>
											<?php elseif ( $current_price < $price ) : ?>
												<span class="price-decrease-indicator" title="<?php esc_attr_e( 'Price has decreased', 'b2b-sales-kit' ); ?>">↓</span>
											<?php endif; ?>
										</div>
									<?php endif; ?>
								</div>
							</td>
							<td class="item-quantity">
								<div class="quantity-wrapper">
									<span class="quantity-amount"><?php echo esc_html( $quantity ); ?></span>
								</div>
							</td>
							<td class="item-total">
								<div class="item-total-wrapper">
									<span class="item-total-amount"><?php echo wc_price( $line_total ); ?></span>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
				<tfoot>
					<tr class="order-total">
						<td colspan="3" class="label">
							<strong><?php esc_html_e( 'Total Request Value', 'b2b-sales-kit' ); ?></strong>
						</td>
						<td class="total">
							<strong><?php echo wc_price( $total_value ); ?></strong>
						</td>
					</tr>
				</tfoot>
			</table>
		</div>
		<?php
	}

	/**
	 * Render quote management metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_quote_management_metabox( $post ) {
		wp_nonce_field( 'b2bsk_quote_meta', 'b2bsk_quote_meta_nonce' );
		
		$current_status = get_post_meta( $post->ID, '_b2bsk_quote_status', true );
		$admin_response = get_post_meta( $post->ID, '_b2bsk_quote_admin_response', true );
		$offer_id = get_post_meta( $post->ID, '_b2bsk_quote_offer_id', true );
		$last_updated = get_post_meta( $post->ID, '_b2bsk_quote_last_updated_date', true );

		?>
		<table class="form-table">
			<tr>
				<th>
					<label for="quote_status"><?php esc_html_e( 'Status', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<select name="quote_status" id="quote_status">
						<?php
						$statuses = \B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::get_quote_statuses();
						foreach ( $statuses as $status_key => $status_label ) {
							echo '<option value="' . esc_attr( $status_key ) . '" ' . selected( $status_key, $current_status, false ) . '>';
							echo esc_html( $status_label );
							echo '</option>';
						}
						?>
					</select>
				</td>
			</tr>

			<?php if ( $offer_id ) : ?>
				<tr>
					<th><?php esc_html_e( 'Related Offer', 'b2b-sales-kit' ); ?></th>
					<td>
						<a href="<?php echo esc_url( get_edit_post_link( $offer_id ) ); ?>" target="_blank">
							<?php esc_html_e( 'View Offer', 'b2b-sales-kit' ); ?> #<?php echo esc_html( $offer_id ); ?>
						</a>
					</td>
				</tr>
			<?php endif; ?>

			<?php if ( $last_updated ) : ?>
				<tr>
					<th><?php esc_html_e( 'Last Updated', 'b2b-sales-kit' ); ?></th>
					<td>
						<?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $last_updated ) ) ); ?>
					</td>
				</tr>
			<?php endif; ?>
		</table>

		<h4><?php esc_html_e( 'Admin Response', 'b2b-sales-kit' ); ?></h4>
		<p class="description"><?php esc_html_e( 'This response will be visible to the customer in their My Account area.', 'b2b-sales-kit' ); ?></p>
		
		<textarea name="quote_admin_response" id="quote_admin_response" rows="6" class="b2bsk-full-width" placeholder="<?php esc_attr_e( 'Enter your response to the customer...', 'b2b-sales-kit' ); ?>"><?php echo esc_textarea( $admin_response ); ?></textarea>
		
		<div class="b2bsk-mt-10">
			<button type="button" id="send-quote-response" class="button button-secondary" data-quote-id="<?php echo esc_attr( $post->ID ); ?>">
				<?php esc_html_e( 'Save & Send Response Email', 'b2b-sales-kit' ); ?>
			</button>
			<div id="quote-response-result" class="b2bsk-mt-10 b2bsk-hidden"></div>
		</div>
		<?php
	}

	/**
	 * Display address information in quote details.
	 *
	 * @param int $quote_id Quote ID.
	 */
	public function display_quote_addresses( $quote_id ) {
		$address_types = array(
			'billing'  => __( 'Billing Address', 'b2b-sales-kit' ),
			'shipping' => __( 'Shipping Address', 'b2b-sales-kit' ),
			'company'  => __( 'Company Address', 'b2b-sales-kit' ),
		);
		
		$has_addresses = false;
		foreach ( $address_types as $type => $label ) {
			$address_data = get_post_meta( $quote_id, '_b2bsk_quote_address_' . $type, true );
			if ( ! empty( $address_data ) ) {
				$has_addresses = true;
				break;
			}
		}
		
		if ( ! $has_addresses ) {
			return;
		}
		
		echo '<div class="b2bsk-quote-addresses">';
		echo '<h3>' . __( 'Address Information', 'b2b-sales-kit' ) . '</h3>';
		echo '<table class="form-table">';
		
		foreach ( $address_types as $type => $label ) {
			$address_data = get_post_meta( $quote_id, '_b2bsk_quote_address_' . $type, true );
			
			if ( ! empty( $address_data ) ) {
				echo '<tr>';
				echo '<th>' . esc_html( $label ) . '</th>';
				echo '<td>';
				echo '<div class="address-display b2bsk-initial-message">';
				echo $this->format_address_for_display( $address_data );
				echo '</div>';
				echo '</td>';
				echo '</tr>';
			}
		}
		
		echo '</table>';
		echo '</div>';
	}

	/**
	 * Format address data for admin display.
	 *
	 * @param array $address_data Address data.
	 * @return string Formatted address HTML.
	 */
	private function format_address_for_display( $address_data ) {
		$formatted = '';
		
		if ( ! empty( $address_data['first_name'] ) || ! empty( $address_data['last_name'] ) ) {
			$formatted .= '<strong>' . esc_html( trim( $address_data['first_name'] . ' ' . $address_data['last_name'] ) ) . '</strong><br>';
		}
		
		if ( ! empty( $address_data['company'] ) ) {
			$formatted .= esc_html( $address_data['company'] ) . '<br>';
		}
		
		if ( ! empty( $address_data['address_1'] ) ) {
			$formatted .= esc_html( $address_data['address_1'] ) . '<br>';
		}
		
		if ( ! empty( $address_data['address_2'] ) ) {
			$formatted .= esc_html( $address_data['address_2'] ) . '<br>';
		}
		
		$city_state_zip = array();
		if ( ! empty( $address_data['city'] ) ) {
			$city_state_zip[] = $address_data['city'];
		}
		if ( ! empty( $address_data['state'] ) ) {
			$city_state_zip[] = $address_data['state'];
		}
		if ( ! empty( $address_data['postcode'] ) ) {
			$city_state_zip[] = $address_data['postcode'];
		}
		
		if ( ! empty( $city_state_zip ) ) {
			$formatted .= esc_html( implode( ', ', $city_state_zip ) ) . '<br>';
		}
		
		if ( ! empty( $address_data['country'] ) ) {
			$countries = function_exists( 'WC' ) ? WC()->countries->get_countries() : array();
			$country_name = isset( $countries[ $address_data['country'] ] ) ? $countries[ $address_data['country'] ] : $address_data['country'];
			$formatted .= esc_html( $country_name ) . '<br>';
		}
		
		if ( ! empty( $address_data['phone'] ) ) {
			$formatted .= '<strong>' . __( 'Phone:', 'b2b-sales-kit' ) . '</strong> ' . esc_html( $address_data['phone'] ) . '<br>';
		}
		
		if ( ! empty( $address_data['email'] ) ) {
			$formatted .= '<strong>' . __( 'Email:', 'b2b-sales-kit' ) . '</strong> ' . esc_html( $address_data['email'] ) . '<br>';
		}
		
		return $formatted;
	}

	/**
	 * Render quote actions metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_quote_actions_metabox( $post ) {
		$offer_id = get_post_meta( $post->ID, '_b2bsk_quote_offer_id', true );
		$order_id = get_post_meta( $post->ID, '_b2bsk_quote_order_id', true );
		$user_id = get_post_meta( $post->ID, '_b2bsk_quote_user_id', true );
		$user_email = get_post_meta( $post->ID, '_b2bsk_quote_user_email', true );
		
		?>
		<div class="b2bsk-quote-actions">
			
			<!-- Primary Actions Section -->
			<div class="primary-actions">
				<h4><?php esc_html_e( 'Primary Actions', 'b2b-sales-kit' ); ?></h4>
				
				<?php if ( ! $offer_id ) : ?>
					<p class="action-item">
						<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=b2bsk_offer&source_quote_id=' . $post->ID ) ); ?>" class="button button-primary">
							<span class="dashicons dashicons-products"></span>
							<?php esc_html_e( 'Create Offer', 'b2b-sales-kit' ); ?>
						</a>
						<span class="action-description"><?php esc_html_e( 'Convert this quote into a formal offer', 'b2b-sales-kit' ); ?></span>
					</p>
				<?php else : ?>
					<p class="action-item">
						<a href="<?php echo esc_url( get_edit_post_link( $offer_id ) ); ?>" class="button button-secondary">
							<span class="dashicons dashicons-visibility"></span>
							<?php esc_html_e( 'View Offer', 'b2b-sales-kit' ); ?>
						</a>
						<span class="action-description"><?php esc_html_e( 'Edit the existing offer', 'b2b-sales-kit' ); ?></span>
					</p>
				<?php endif; ?>

				<?php $this->render_create_order_action( $post->ID ); ?>
				
				<?php $this->render_create_pricing_rule_action( $post->ID, $user_id ); ?>
			</div>

			<!-- Customer Actions Section -->
			<div class="customer-actions">
				<h4><?php esc_html_e( 'Customer Actions', 'b2b-sales-kit' ); ?></h4>
				
				<?php if ( $user_id ) : ?>
					<p class="action-item">
						<a href="<?php echo esc_url( get_edit_user_link( $user_id ) ); ?>" target="_blank" class="button button-secondary">
							<span class="dashicons dashicons-admin-users"></span>
							<?php esc_html_e( 'View Profile', 'b2b-sales-kit' ); ?>
						</a>
						<span class="action-description"><?php esc_html_e( 'View customer details and history', 'b2b-sales-kit' ); ?></span>
					</p>
				<?php endif; ?>

				<?php if ( $user_email ) : ?>
					<p class="action-item">
						<a href="mailto:<?php echo esc_attr( $user_email ); ?>" class="button button-secondary">
							<span class="dashicons dashicons-email-alt"></span>
							<?php esc_html_e( 'Email Customer', 'b2b-sales-kit' ); ?>
						</a>
						<span class="action-description"><?php esc_html_e( 'Send direct email to customer', 'b2b-sales-kit' ); ?></span>
					</p>
				<?php endif; ?>
			</div>

		</div>
		<?php
	}

	/**
	 * Render create order action in the actions metabox.
	 *
	 * @param int $quote_id Quote ID.
	 */
	private function render_create_order_action( $quote_id ) {
		$existing_order_id = get_post_meta( $quote_id, '_b2bsk_quote_order_id', true );
		
		if ( $existing_order_id ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $existing_order_id ) : null;
			if ( $order ) {
				?>
				<p class="action-item">
					<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $existing_order_id . '&action=edit' ) ); ?>" class="button button-secondary">
						<span class="dashicons dashicons-yes-alt"></span>
						<?php printf( esc_html__( 'View Order #%s', 'b2b-sales-kit' ), $order->get_order_number() ); ?>
					</a>
					<span class="action-description"><?php esc_html_e( 'Order already created from this quote', 'b2b-sales-kit' ); ?></span>
				</p>
				<?php
				return;
			}
		}
		
		$nonce = wp_create_nonce( 'b2bsk_create_order_from_quote' );
		?>
		<p class="action-item">
			<button type="button" class="button button-primary" onclick="createOrderFromQuote(<?php echo esc_js( $quote_id ); ?>, '<?php echo esc_js( $nonce ); ?>')">
				<span class="dashicons dashicons-cart"></span>
				<?php esc_html_e( 'Create Order', 'b2b-sales-kit' ); ?>
			</button>
			<span class="action-description"><?php esc_html_e( 'Convert this quote into a WooCommerce order', 'b2b-sales-kit' ); ?></span>
		</p>
		<div id="create-order-result" class="b2bsk-mt-10 b2bsk-hidden"></div>
		<?php
	}


	/**
	 * Save quote meta data.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_quote_meta( $post_id, $post ) {
		// Verify nonce
		if ( ! isset( $_POST['b2bsk_quote_meta_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_quote_meta_nonce'], 'b2bsk_quote_meta' ) ) {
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

		$update_data = array();

		// Save status
		if ( isset( $_POST['quote_status'] ) ) {
			$status = sanitize_text_field( $_POST['quote_status'] );
			$update_data['status'] = $status;
		}

		// Save admin response
		if ( isset( $_POST['quote_admin_response'] ) ) {
			$admin_response = sanitize_textarea_field( $_POST['quote_admin_response'] );
			$update_data['admin_response'] = $admin_response;
		}

		if ( ! empty( $update_data ) ) {
			require_once dirname( __DIR__ ) . '/class-b2bsk-quote-request-cpt.php';
			\B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::update_quote_request( $post_id, $update_data );
		}
	}

	/**
	 * Add admin columns for quote requests.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_admin_columns( $columns ) {
		$new_columns = array();
		
		$new_columns['cb'] = $columns['cb'];
		$new_columns['quote'] = __( 'Quote', 'b2b-sales-kit' );
		$new_columns['status'] = __( 'Status', 'b2b-sales-kit' );
		$new_columns['items_count'] = __( 'Items', 'b2b-sales-kit' );
		$new_columns['request_value'] = __( 'Value', 'b2b-sales-kit' );
		$new_columns['submission_date'] = __( 'Submitted', 'b2b-sales-kit' );
		$new_columns['last_updated'] = __( 'Last Updated', 'b2b-sales-kit' );
		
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
			case 'quote':
				$quote_number = get_post_meta( $post_id, '_b2bsk_quote_number', true );
				$user_name = get_post_meta( $post_id, '_b2bsk_quote_user_name', true );
				$user_email = get_post_meta( $post_id, '_b2bsk_quote_user_email', true );
				$user_id = get_post_meta( $post_id, '_b2bsk_quote_user_id', true );
				$context = get_post_meta( $post_id, '_b2bsk_quote_context', true );
				
				// Build the WooCommerce-style display
				echo '<div class="quote-info">';
				
				// Quote number and link
				if ( $quote_number ) {
					echo '<strong><a href="' . esc_url( get_edit_post_link( $post_id ) ) . '" class="quote-number">#' . esc_html( $quote_number ) . '</a></strong>';
				} else {
					echo '<strong><a href="' . esc_url( get_edit_post_link( $post_id ) ) . '" class="quote-number">#' . esc_html( $post_id ) . '</a></strong>';
				}
				
				// Customer name
				if ( $user_name ) {
					echo ' ' . esc_html( $user_name );
				}
				
				// Context badge (if not general)
				if ( $context && $context !== 'general' ) {
					$context_labels = array(
						'cart'    => __( 'Cart', 'b2b-sales-kit' ),
						'product' => __( 'Product', 'b2b-sales-kit' ),
					);
					if ( isset( $context_labels[ $context ] ) ) {
						echo ' <span class="b2bsk-quote-context-badge">' . esc_html( $context_labels[ $context ] ) . '</span>';
					}
				}
				
				echo '<br>';
				
				// Email on second line
				if ( $user_email ) {
					echo '<small class="b2bsk-text-muted">' . esc_html( $user_email ) . '</small>';
				}
				
				// Guest indicator
				if ( ! $user_id ) {
					echo ' <small class="b2bsk-text-light">(' . esc_html__( 'Guest', 'b2b-sales-kit' ) . ')</small>';
				}
				
				echo '</div>';
				break;
				
			case 'status':
				$status = get_post_meta( $post_id, '_b2bsk_quote_status', true );
				$statuses = \B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::get_quote_statuses();
				
				if ( isset( $statuses[ $status ] ) ) {
					$label = $statuses[ $status ];
				} else {
					$label = ucfirst( str_replace( '_', ' ', $status ) );
				}
				
				// Use WordPress standard status styling with proper CSS classes
				$status_class = 'quote-status-' . str_replace( '_', '-', $status );
				echo '<span class="' . esc_attr( $status_class ) . '">' . esc_html( $label ) . '</span>';
				break;
				
			case 'items_count':
				$items = get_post_meta( $post_id, '_b2bsk_quote_items', true );
				echo is_array( $items ) ? count( $items ) : 0;
				break;
				
			case 'request_value':
				$items = get_post_meta( $post_id, '_b2bsk_quote_items', true );
				$total = 0;
				
				if ( is_array( $items ) ) {
					foreach ( $items as $item ) {
						$total += $item['total'] ?? ( ( $item['price'] ?? 0 ) * ( $item['quantity'] ?? 1 ) );
					}
				}
				
				echo $total > 0 ? wc_price( $total ) : '—';
				break;
				
			case 'submission_date':
				$submission_date = get_post_meta( $post_id, '_b2bsk_quote_submission_date', true );
				if ( $submission_date ) {
					echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $submission_date ) ) );
				} else {
					$post = get_post( $post_id );
					echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $post->post_date ) ) );
				}
				break;
				
			case 'last_updated':
				$last_updated = get_post_meta( $post_id, '_b2bsk_quote_last_updated_date', true );
				if ( $last_updated ) {
					echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $last_updated ) ) );
				} else {
					echo '—';
				}
				break;
		}
	}

	/**
	 * Make admin columns sortable.
	 *
	 * @param array $sortable_columns Sortable columns.
	 * @return array Modified sortable columns.
	 */
	public function make_columns_sortable( $sortable_columns ) {
		$sortable_columns['quote'] = '_b2bsk_quote_number';
		$sortable_columns['status'] = '_b2bsk_quote_status';
		$sortable_columns['submission_date'] = '_b2bsk_quote_submission_date';
		$sortable_columns['last_updated'] = '_b2bsk_quote_last_updated_date';
		
		return $sortable_columns;
	}

	/**
	 * Handle sending quote response via AJAX.
	 */
	public function handle_send_quote_response() {
		// Verify nonce and permissions
		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '', 'b2bsk_quote_response' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'b2b-sales-kit' ) ) );
		}

		$quote_id = absint( $_POST['quote_id'] ?? 0 );
		$response = sanitize_textarea_field( $_POST['response'] ?? '' );

		if ( ! $quote_id || ! $response ) {
			wp_send_json_error( array( 'message' => __( 'Missing required data.', 'b2b-sales-kit' ) ) );
		}

		// Update the quote
		require_once dirname( __DIR__ ) . '/class-b2bsk-quote-request-cpt.php';
		$updated = \B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::update_quote_request( $quote_id, array(
			'admin_response' => $response,
			'status'         => 'pending_customer_response',
		) );

		if ( $updated ) {
			// Fire action for email notification
			do_action( 'b2bsk_quote_admin_responded', $quote_id, $response );
			
			wp_send_json_success( array(
				'message' => __( 'Response saved and customer notified.', 'b2b-sales-kit' ),
			) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to save response.', 'b2b-sales-kit' ) ) );
		}
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_admin_scripts( $hook_suffix ) {
		$screen = get_current_screen();
		if ( ! $screen || 'b2bsk_quote_req' !== $screen->post_type ) {
			return;
		}
		
		// Enqueue CSS for admin list tables as well
		if ( $hook_suffix === 'edit.php' ) {
			wp_enqueue_style(
				'b2bsk-quotes-admin',
				plugin_dir_url( __FILE__ ) . '../assets/quotes-admin.css',
				array(),
				'1.0.0'
			);
		}
		
		// Only enqueue JS/CSS for edit pages
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		
		wp_enqueue_script(
			'b2bsk-quotes-admin',
			plugin_dir_url( __FILE__ ) . '../assets/quotes-admin.js',
			array( 'jquery' ),
			'1.0.0',
			true
		);
		
		wp_localize_script( 'b2bsk-quotes-admin', 'b2bsk_quotes_admin', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'b2bsk_quote_response' ),
		) );
		
		wp_enqueue_style(
			'b2bsk-quotes-admin',
			plugin_dir_url( __FILE__ ) . '../assets/quotes-admin.css',
			array(),
			'1.0.0'
		);
	}

	/**
	 * Set default quote filter to show pending quotes first.
	 *
	 * @param WP_Query $query The WP_Query instance.
	 */
	public function default_quote_filter( $query ) {
		// Check if we are on the correct admin page and this is the main query
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$screen = get_current_screen();
		// Check for the post type and that no status is already set in the URL
		if ( $screen && 'b2bsk_quote_req' === $screen->post_type && ! isset( $_GET['post_status'] ) ) {
			$query->set( 'post_status', 'quote_pending_review' );
		}
	}

	/**
	 * Modify admin views to highlight pending quotes.
	 *
	 * @param array $views Current views.
	 * @return array Modified views.
	 */
	public function modify_admin_views( $views ) {
		global $wpdb;
		
		// Get counts for each status
		$pending_count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s",
			'b2bsk_quote_req',
			'quote_pending_review'
		) );
		
		$all_count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status != %s",
			'b2bsk_quote_req',
			'trash'
		) );
		
		// Modify the views array to emphasize pending quotes
		$new_views = array();
		
		// Add "New Quotes" as the first item
		if ( $pending_count > 0 ) {
			$class = ( isset( $_GET['post_status'] ) && $_GET['post_status'] === 'quote_pending_review' ) ? 'current' : '';
			$new_views['pending_review'] = sprintf(
				'<a href="edit.php?post_type=b2bsk_quote_req&post_status=quote_pending_review" class="%s">%s <span class="count">(%s)</span></a>',
				$class,
				__( 'New Quotes', 'b2b-sales-kit' ),
				$pending_count
			);
		}
		
		// Add "All" view
		$class = ( ! isset( $_GET['post_status'] ) || $_GET['post_status'] === 'all' ) ? 'current' : '';
		$new_views['all'] = sprintf(
			'<a href="edit.php?post_type=b2bsk_quote_req" class="%s">%s <span class="count">(%s)</span></a>',
			$class,
			__( 'All', 'b2b-sales-kit' ),
			$all_count
		);
		
		// Add other standard views
		foreach ( $views as $key => $view ) {
			if ( $key !== 'all' && $key !== 'pending_review' ) {
				$new_views[ $key ] = $view;
			}
		}
		
		return $new_views;
	}

	/**
	 * Render create pricing rule action in the actions metabox.
	 *
	 * @param int $quote_id Quote ID.
	 * @param int $user_id User ID.
	 */
	private function render_create_pricing_rule_action( $quote_id, $user_id ) {
		// Only show for registered customers
		if ( ! $user_id ) {
			return;
		}

		// Check if quote has negotiated pricing
		$quote_items = get_post_meta( $quote_id, '_b2bsk_quote_items', true );
		$has_custom_pricing = false;

		if ( is_array( $quote_items ) ) {
			foreach ( $quote_items as $item ) {
				if ( isset( $item['negotiated_price'] ) && ! empty( $item['negotiated_price'] ) ) {
					$has_custom_pricing = true;
					break;
				}
			}
		}

		if ( ! $has_custom_pricing ) {
			return;
		}

		$nonce = wp_create_nonce( 'b2bsk_quote_pricing_rule' );
		?>
		<p class="action-item">
			<button type="button" id="convert-quote-to-pricing-rule" class="button button-secondary" data-quote-id="<?php echo esc_attr( $quote_id ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>">
				<span class="dashicons dashicons-tag"></span>
				<?php esc_html_e( 'Convert to Pricing Rule', 'b2b-sales-kit' ); ?>
			</button>
			<span class="action-description"><?php esc_html_e( 'Create permanent pricing rules based on negotiated prices', 'b2b-sales-kit' ); ?></span>
		</p>
		<div id="pricing-rule-result" class="b2bsk-mt-10 b2bsk-hidden"></div>

		<script type="text/javascript">
		jQuery(document).ready(function($) {
			$('#convert-quote-to-pricing-rule').on('click', function() {
				var $button = $(this);
				var $result = $('#pricing-rule-result');
				var quoteId = $button.data('quote-id');
				var nonce = $button.data('nonce');
				
				$button.prop('disabled', true).text('<?php esc_html_e( 'Converting...', 'b2b-sales-kit' ); ?>');
				$result.removeClass('b2bsk-hidden').html('<div class="notice notice-info inline"><p><?php esc_html_e( 'Creating pricing rules...', 'b2b-sales-kit' ); ?></p></div>');
				
				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'b2bsk_convert_quote_to_pricing_rule',
						nonce: nonce,
						quote_id: quoteId
					},
					success: function(response) {
						if (response.success) {
							$result.html('<div class="notice notice-success inline"><p>' + response.data.message + '</p></div>');
							if (response.data.rule_urls && response.data.rule_urls.length > 0) {
								var linksHtml = '<p><strong><?php esc_html_e( 'Created Rules:', 'b2b-sales-kit' ); ?></strong><br>';
								response.data.rule_urls.forEach(function(item) {
									linksHtml += '<a href="' + item.url + '" target="_blank" class="button button-small" style="margin: 2px;">' + item.name + '</a> ';
								});
								linksHtml += '</p>';
								$result.append(linksHtml);
							}
							$button.text('<?php esc_html_e( 'Converted', 'b2b-sales-kit' ); ?>').removeClass('button-secondary').addClass('button-primary');
						} else {
							$result.html('<div class="notice notice-error inline"><p>' + response.data + '</p></div>');
							$button.prop('disabled', false).text('<?php esc_html_e( 'Convert to Pricing Rule', 'b2b-sales-kit' ); ?>');
						}
					},
					error: function() {
						$result.html('<div class="notice notice-error inline"><p><?php esc_html_e( 'An error occurred. Please try again.', 'b2b-sales-kit' ); ?></p></div>');
						$button.prop('disabled', false).text('<?php esc_html_e( 'Convert to Pricing Rule', 'b2b-sales-kit' ); ?>');
					}
				});
			});
		});
		</script>
		<?php
	}

	/**
	 * AJAX handler for converting quote to pricing rule.
	 */
	public function ajax_convert_quote_to_pricing_rule() {
		check_ajax_referer( 'b2bsk_quote_pricing_rule', 'nonce' );
		
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Insufficient permissions.', 'b2b-sales-kit' ) );
		}
		
		$quote_id = isset( $_POST['quote_id'] ) ? absint( $_POST['quote_id'] ) : 0;
		
		if ( ! $quote_id ) {
			wp_send_json_error( __( 'Invalid quote ID.', 'b2b-sales-kit' ) );
		}
		
		// Get quote data
		$user_id = get_post_meta( $quote_id, '_b2bsk_quote_user_id', true );
		$quote_items = get_post_meta( $quote_id, '_b2bsk_quote_items', true );
		$quote_title = get_the_title( $quote_id );
		
		if ( ! $user_id ) {
			wp_send_json_error( __( 'Quote must have a registered customer.', 'b2b-sales-kit' ) );
		}
		
		if ( ! is_array( $quote_items ) || empty( $quote_items ) ) {
			wp_send_json_error( __( 'No quote items found.', 'b2b-sales-kit' ) );
		}
		
		// Extract pricing data from quote items
		$pricing_data = array();
		foreach ( $quote_items as $item ) {
			if ( isset( $item['product_id'], $item['negotiated_price'] ) && ! empty( $item['negotiated_price'] ) ) {
				$pricing_data[ $item['product_id'] ] = floatval( $item['negotiated_price'] );
			}
		}
		
		if ( empty( $pricing_data ) ) {
			wp_send_json_error( __( 'No negotiated pricing found in this quote.', 'b2b-sales-kit' ) );
		}
		
		// Generate rule name
		$rule_name = sprintf( 
			__( 'Quote Pricing - %s', 'b2b-sales-kit' ),
			$quote_title
		);
		
		// Use helper function to create the pricing rule
		if ( ! class_exists( '\B2BSalesKit\Core\B2BSK_Helper' ) ) {
			wp_send_json_error( __( 'B2B Sales Kit helper functions not available.', 'b2b-sales-kit' ) );
		}
		
		$rule_id = \B2BSalesKit\Core\B2BSK_Helper::create_user_pricing_rule_from_data(
			$user_id,
			$pricing_data,
			$rule_name,
			array(
				'priority' => 90,
				'created_via' => 'quote_conversion',
				'created_by' => get_current_user_id(),
				'source_quote_id' => $quote_id,
			)
		);
		
		if ( is_wp_error( $rule_id ) ) {
			wp_send_json_error( $rule_id->get_error_message() );
		}
		
		// Prepare success response
		$response_data = array(
			'message' => __( 'Pricing rules created successfully!', 'b2b-sales-kit' ),
		);
		
		// Add rule URLs for easy access
		if ( is_numeric( $rule_id ) ) {
			$response_data['rule_urls'] = array(
				array(
					'name' => get_the_title( $rule_id ),
					'url' => admin_url( 'post.php?post=' . $rule_id . '&action=edit' ),
				),
			);
		} elseif ( is_array( $rule_id ) && ! empty( $rule_id ) ) {
			$response_data['rule_urls'] = array();
			foreach ( $rule_id as $single_rule_id ) {
				$response_data['rule_urls'][] = array(
					'name' => get_the_title( $single_rule_id ),
					'url' => admin_url( 'post.php?post=' . $single_rule_id . '&action=edit' ),
				);
			}
			$response_data['message'] = sprintf( 
				__( '%d pricing rules created successfully!', 'b2b-sales-kit' ),
				count( $rule_id )
			);
		}
		
		wp_send_json_success( $response_data );
	}
}
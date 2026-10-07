<?php
/**
 * Groups Command Center quote/order AJAX trait.
 *
 * @package B2BSalesKit
 * @subpackage Groups
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Groups\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Quote/order actions extracted from the command center admin controller.
 */
trait B2BSK_Groups_Command_Center_Quote_Order_Trait {
	private function ajax_load_customer_context() {
		// Action-specific nonce (dispatcher also checks b2bsk_command_center + capability).
		if ( ! check_ajax_referer( 'b2bsk_command_center_load_customer_context', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;

		if ( ! $customer_id || ! $group_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer or group ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		$user = get_user_by( 'id', $customer_id );
		if ( ! $user ) {
			wp_send_json_error( array( 'message' => __( 'Customer not found', 'b2b-sales-kit' ) ), 404 );
			return;
		}

		// Get customer statistics
		$orders = wc_get_orders( array(
			'customer_id' => $customer_id,
			'status' => array( 'completed', 'processing', 'on-hold' ),
			'limit' => -1,
		) );

		$total_orders = count( $orders );
		$total_spent = 0;
		$last_order_date = '';

		if ( ! empty( $orders ) ) {
			foreach ( $orders as $order ) {
				$total_spent += floatval( $order->get_total() );
			}
			$last_order_date = $orders[0]->get_date_created()->format( 'Y-m-d' );
		}

		// Get group information
		$group = get_post( $group_id );
		$group_name = $group ? $group->post_title : __( 'Unknown Group', 'b2b-sales-kit' );

		// Check account approval status
		$approval_status = get_user_meta( $customer_id, '_b2bsk_account_approved', true );
		$status_display = '';
		switch ( $approval_status ) {
			case 'yes':
				$status_display = '<span class="status-approved">' . __( 'Approved', 'b2b-sales-kit' ) . '</span>';
				break;
			case 'pending':
				$status_display = '<span class="status-pending">' . __( 'Pending Approval', 'b2b-sales-kit' ) . '</span>';
				break;
			default:
				$status_display = '<span class="status-active">' . __( 'Active', 'b2b-sales-kit' ) . '</span>';
		}

		wp_send_json_success( array(
			'customer' => array(
				'id' => $user->ID,
				'name' => $user->display_name,
				'email' => $user->user_email,
				'group_name' => $group_name,
				'status' => $status_display,
				'total_orders' => $total_orders,
				'total_spent' => wc_price( $total_spent ),
				'last_order' => $last_order_date ? human_time_diff( strtotime( $last_order_date ) ) . ' ' . __( 'ago', 'b2b-sales-kit' ) : __( 'Never', 'b2b-sales-kit' ),
			),
		) );
	}

	/**
	 * AJAX handler for creating draft order.
	 */
	private function ajax_create_draft_order() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_create_draft_order', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$cart_items = isset( $_POST['cart_items'] ) ? (array) $_POST['cart_items'] : array();

		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		if ( empty( $cart_items ) ) {
			wp_send_json_error( array( 'message' => __( 'No items to add to order', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		try {
			// Create new order
			$order = wc_create_order( array(
				'customer_id' => $customer_id,
				'status' => 'pending',
			) );

			if ( is_wp_error( $order ) ) {
				wp_send_json_error( array( 'message' => __( 'Failed to create order', 'b2b-sales-kit' ) ), 500 );
				return;
			}

			// Add items to order
			foreach ( $cart_items as $item ) {
				$product_id = absint( isset( $item['product_id'] ) ? $item['product_id'] : 0 );
				$quantity = absint( isset( $item['quantity'] ) ? $item['quantity'] : 1 );

				if ( $product_id && $quantity > 0 ) {
					$product = wc_get_product( $product_id );
					if ( $product ) {
						// Get group-specific pricing
						$group_id = b2bsk()->get_core()->get_helper()->get_user_group( $customer_id );
						$price = $product->get_price();
						
						if ( $group_id ) {
							$group_price = b2bsk()->get_core()->get_helper()->get_product_group_price( $product_id, $group_id );
							if ( $group_price !== false && $group_price > 0 ) {
								$price = $group_price;
							}
						}

						$order->add_product( $product, $quantity, array(
							'subtotal' => $price * $quantity,
							'total' => $price * $quantity,
						) );
					}
				}
			}

			// Calculate totals
			$order->calculate_totals();

			// Add order note
			$order->add_order_note( __( 'Draft order created via Command Center', 'b2b-sales-kit' ) );

			wp_send_json_success( array(
				'message' => __( 'Draft order created successfully', 'b2b-sales-kit' ),
				'order_id' => $order->get_id(),
				'edit_url' => admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' ),
			) );

		} catch ( Exception $e ) {
			wp_send_json_error( array( 'message' => __( 'Something went wrong. Please try again.', 'b2b-sales-kit' ) ) );
		}
	}

	/**
	 * AJAX handler for generating quote.
	 */
	private function ajax_generate_quote() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_generate_quote', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$cart_items = isset( $_POST['cart_items'] ) ? (array) $_POST['cart_items'] : array();

		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		if ( empty( $cart_items ) ) {
			wp_send_json_error( array( 'message' => __( 'No items to quote', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		try {
			// Debug logging
			// Get customer info
			$customer = get_user_by( 'id', $customer_id );
			if ( ! $customer ) {
				wp_send_json_error( array( 'message' => __( 'Customer not found', 'b2b-sales-kit' ) ), 400 );
				return;
			}

			// Transform cart items to include product names and pricing
			$quote_items = array();
			$group_id = b2bsk()->get_core()->get_helper()->get_user_group( $customer_id );
			
			foreach ( $cart_items as $item ) {
				$product_id = absint( isset( $item['product_id'] ) ? $item['product_id'] : 0 );
				$quantity = absint( isset( $item['quantity'] ) ? $item['quantity'] : 1 );
				$variation_id = absint( isset( $item['variation_id'] ) ? $item['variation_id'] : 0 );

				if ( $product_id ) {
					$product = wc_get_product( $product_id );
					if ( $product ) {
						// Get group-specific pricing
						$price = $product->get_price();
						if ( $group_id ) {
							$group_price = b2bsk()->get_core()->get_helper()->get_product_group_price( $product_id, $group_id );
							if ( $group_price !== false && $group_price > 0 ) {
								$price = $group_price;
							}
						}

						// Handle variations
						if ( $variation_id && $product->is_type( 'variable' ) ) {
							$variation = wc_get_product( $variation_id );
							if ( $variation ) {
								$product_name = $variation->get_name();
								$price = $variation->get_price();
								if ( $group_id ) {
									$variation_group_price = b2bsk()->get_core()->get_helper()->get_product_group_price( $variation_id, $group_id );
									if ( $variation_group_price !== false && $variation_group_price > 0 ) {
										$price = $variation_group_price;
									}
								}
							} else {
								$product_name = $product->get_name();
							}
						} else {
							$product_name = $product->get_name();
						}

						$line_total = $price * $quantity;

						$quote_items[] = array(
							'product_id' => $product_id,
							'variation_id' => $variation_id,
							'product_name' => $product_name,
							'quantity' => $quantity,
							'price' => $price,
							'total' => $line_total,
						);
					}
				}
			}

			// Prepare quote data with correct structure
			$quote_data = array(
				'user_id' => $customer_id,
				'user_name' => $customer->display_name,
				'user_email' => $customer->user_email,
				'initial_message' => sprintf( __( 'Quote generated by admin for %s items', 'b2b-sales-kit' ), count( $quote_items ) ),
				'items' => $quote_items,
				'group_id' => $group_id,
				'context' => 'admin_generated',
			);

			// Check if quotes module exists and use it
			$quotes_module = b2bsk()->get_core()->get_module( 'quotes' );
			if ( $quotes_module ) {
				// Use the Quote Request CPT to create the quote
				require_once B2B_SALES_KIT_DIR . 'includes/modules/quotes/class-b2bsk-quote-request-cpt.php';
				$quote_id = \B2BSalesKit\Modules\Quotes\B2BSK_Quote_Request_CPT::create_quote_request( $quote_data );
				
				if ( is_wp_error( $quote_id ) ) {
					wp_send_json_error( array( 'message' => $quote_id->get_error_message() ), 400 );
					return;
				}

				wp_send_json_success( array(
					'message' => __( 'Quote generated successfully', 'b2b-sales-kit' ),
					'quote_id' => $quote_id,
					'redirect_url' => admin_url( 'post.php?post=' . $quote_id . '&action=edit' ),
				) );
			} else {
				// Fallback: create as draft order with quote status
				$order_id = $this->create_draft_order_for_quote( $customer_id, $quote_items );
				
				if ( is_wp_error( $order_id ) ) {
					wp_send_json_error( array( 'message' => $order_id->get_error_message() ), 400 );
					return;
				}

				wp_send_json_success( array(
					'message' => __( 'Quote saved as draft order', 'b2b-sales-kit' ),
					'order_id' => $order_id,
					'redirect_url' => admin_url( 'post.php?post=' . $order_id . '&action=edit' ),
				) );
			}

		} catch ( Exception $e ) {
			wp_send_json_error( array( 'message' => __( 'Something went wrong. Please try again.', 'b2b-sales-kit' ) ) );
		}
	}

	/**
	 * AJAX handler for generating cart link.
	 */
	private function ajax_save_for_later() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_save_for_later', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$cart_items = isset( $_POST['cart_items'] ) ? (array) $_POST['cart_items'] : array();

		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		if ( empty( $cart_items ) ) {
			wp_send_json_error( array( 'message' => __( 'No items to generate link for', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		try {
			// Get customer info
			$customer = get_user_by( 'id', $customer_id );
			if ( ! $customer ) {
				wp_send_json_error( array( 'message' => __( 'Customer not found', 'b2b-sales-kit' ) ), 400 );
				return;
			}

			// Transform cart items to include product names and pricing (reuse from quote generation)
			$processed_items = array();
			$group_id = b2bsk()->get_core()->get_helper()->get_user_group( $customer_id );
			
			foreach ( $cart_items as $item ) {
				$product_id = absint( isset( $item['product_id'] ) ? $item['product_id'] : 0 );
				$quantity = absint( isset( $item['quantity'] ) ? $item['quantity'] : 1 );
				$variation_id = absint( isset( $item['variation_id'] ) ? $item['variation_id'] : 0 );

				if ( $product_id ) {
					$product = wc_get_product( $product_id );
					if ( $product ) {
						// Get group-specific pricing
						$price = $product->get_price();
						if ( $group_id ) {
							$group_price = b2bsk()->get_core()->get_helper()->get_product_group_price( $product_id, $group_id );
							if ( $group_price !== false && $group_price > 0 ) {
								$price = $group_price;
							}
						}

						$processed_items[] = array(
							'product_id' => $product_id,
							'variation_id' => $variation_id,
							'quantity' => $quantity,
							'product_name' => $product->get_name(),
							'price' => $price,
						);
					}
				}
			}

			// Generate unique share token
			$share_token = wp_generate_password( 20, false );
			
			// Create temporary purchase list for cart sharing
			$list_data = array(
				'post_title' => sprintf( __( 'Cart for %s - %s', 'b2b-sales-kit' ), $customer->display_name, date( 'Y-m-d H:i' ) ),
				'post_type' => 'b2bsk_plist',
				'post_status' => 'private', // Private so only accessible via direct link
				'post_author' => $customer_id,
				'meta_input' => array(
					'_b2bsk_admin_generated' => true,
					'_b2bsk_created_by_admin' => get_current_user_id(),
					'_b2bsk_share_token' => $share_token,
					'_b2bsk_expires' => time() + ( 7 * DAY_IN_SECONDS ),
					'_b2bsk_group_id' => $group_id,
					'_b2bsk_cart_link_type' => 'admin_generated',
				)
			);
			
			$list_id = wp_insert_post( $list_data );
			
			if ( is_wp_error( $list_id ) ) {
				wp_send_json_error( array( 'message' => __( 'Failed to create cart link', 'b2b-sales-kit' ) ), 500 );
				return;
			}

			// Save cart items using Purchase Lists format
			update_post_meta( $list_id, '_b2bsk_list_items', $processed_items );
			
			// Generate shareable URL
			$cart_link = home_url( '/cart-link/' . $share_token );
			$expires_date = date( 'Y-m-d H:i', time() + ( 7 * DAY_IN_SECONDS ) );

			wp_send_json_success( array(
				'message' => __( 'Cart link generated successfully!', 'b2b-sales-kit' ),
				'cart_link' => $cart_link,
				'expires' => $expires_date,
				'customer_name' => $customer->display_name,
				'item_count' => count( $processed_items ),
			) );

		} catch ( Exception $e ) {
			wp_send_json_error( array( 'message' => __( 'Something went wrong. Please try again.', 'b2b-sales-kit' ) ) );
		}
	}

	/**
	 * AJAX handler for emailing quote.
	 */
	private function ajax_email_quote() {
		// Add debug logging
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_email_quote', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$cart_items = isset( $_POST['cart_items'] ) ? (array) $_POST['cart_items'] : array();

		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		if ( empty( $cart_items ) ) {
			wp_send_json_error( array( 'message' => __( 'No items to quote', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		try {
			// Get customer info
			$customer = get_user_by( 'id', $customer_id );
			if ( ! $customer ) {
				wp_send_json_error( array( 'message' => __( 'Customer not found', 'b2b-sales-kit' ) ), 400 );
				return;
			}

			// Generate quote content
			$quote_content = $this->generate_quote_email_content( $customer, $cart_items );
			
			// Send email
			$subject = sprintf( __( 'Your Quote from %s', 'b2b-sales-kit' ), get_bloginfo( 'name' ) );
			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
			
			$sent = wp_mail( $customer->user_email, $subject, $quote_content, $headers );
			
			if ( $sent ) {
				// Log the email activity
				$this->log_quote_email_activity( $customer_id, $cart_items );
				
				wp_send_json_success( array(
					'message' => sprintf( __( 'Quote emailed to %s', 'b2b-sales-kit' ), $customer->user_email ),
				) );
			} else {
				wp_send_json_error( array( 'message' => __( 'Failed to send email', 'b2b-sales-kit' ) ), 500 );
			}

		} catch ( Exception $e ) {
			wp_send_json_error( array( 'message' => __( 'Something went wrong. Please try again.', 'b2b-sales-kit' ) ) );
		}
	}

	/**
	 * Generate email content for quote.
	 *
	 * @param WP_User $customer Customer object.
	 * @param array   $cart_items Cart items.
	 * @return string Email content.
	 */
	private function generate_quote_email_content( $customer, $cart_items ) {
		// Generate cart link for the quote items
		$cart_link = $this->generate_quote_cart_link( $customer->ID, $cart_items );
		$content = '<h2>' . sprintf( __( 'Quote for %s', 'b2b-sales-kit' ), esc_html( $customer->display_name ) ) . '</h2>';
		$content .= '<p>' . __( 'Thank you for your interest. Please find your quote details below:', 'b2b-sales-kit' ) . '</p>';
		
		$content .= '<table style="width: 100%; border-collapse: collapse; margin: 20px 0;">';
		$content .= '<thead><tr style="background: #f9f9f9;">';
		$content .= '<th style="padding: 10px; border: 1px solid #ddd; text-align: left;">' . __( 'Product', 'b2b-sales-kit' ) . '</th>';
		$content .= '<th style="padding: 10px; border: 1px solid #ddd; text-align: center;">' . __( 'Quantity', 'b2b-sales-kit' ) . '</th>';
		$content .= '<th style="padding: 10px; border: 1px solid #ddd; text-align: right;">' . __( 'Price', 'b2b-sales-kit' ) . '</th>';
		$content .= '</tr></thead><tbody>';
		
		$total = 0;
		foreach ( $cart_items as $item ) {
			$product_id = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
			$quantity = isset( $item['quantity'] ) ? absint( $item['quantity'] ) : 1;
			
			if ( $product_id ) {
				$product = wc_get_product( $product_id );
				if ( $product ) {
					$price = b2bsk()->get_core()->get_helper()->get_product_group_price( 
						$product_id, 
						b2bsk()->get_core()->get_helper()->get_user_group( $customer->ID ) 
					);
					$line_total = $price * $quantity;
					$total += $line_total;
					
					$content .= '<tr>';
					$content .= '<td style="padding: 10px; border: 1px solid #ddd;">' . esc_html( $product->get_name() ) . '</td>';
					$content .= '<td style="padding: 10px; border: 1px solid #ddd; text-align: center;">' . $quantity . '</td>';
					$content .= '<td style="padding: 10px; border: 1px solid #ddd; text-align: right;">' . wc_price( $line_total ) . '</td>';
					$content .= '</tr>';
				}
			}
		}
		
		$content .= '<tr style="background: #f9f9f9; font-weight: bold;">';
		$content .= '<td colspan="2" style="padding: 10px; border: 1px solid #ddd; text-align: right;">' . __( 'Total:', 'b2b-sales-kit' ) . '</td>';
		$content .= '<td style="padding: 10px; border: 1px solid #ddd; text-align: right;">' . wc_price( $total ) . '</td>';
		$content .= '</tr>';
		$content .= '</tbody></table>';
		
		// Add cart link section if available
		if ( $cart_link ) {
			$content .= '<div style="text-align: center; margin: 30px 0; padding: 20px; background: #f8f9fa; border-radius: 5px;">';
			$content .= '<h3 style="margin-top: 0; color: #0073aa;">' . __( 'Ready to Order?', 'b2b-sales-kit' ) . '</h3>';
			$content .= '<p>' . __( 'Click the button below to add these items to your cart with your special pricing:', 'b2b-sales-kit' ) . '</p>';
			$content .= '<a href="' . esc_url( $cart_link ) . '" style="display: inline-block; background: #0073aa; color: white; padding: 12px 24px; text-decoration: none; border-radius: 3px; font-weight: bold; margin: 10px 0;">' . __( 'Add to Cart', 'b2b-sales-kit' ) . '</a>';
			$content .= '<p style="font-size: 12px; color: #666; margin-bottom: 0;">' . __( 'This link will expire in 7 days for security purposes.', 'b2b-sales-kit' ) . '</p>';
			$content .= '</div>';
		}
		
		$content .= '<p>' . __( 'This quote is valid for 30 days. Please contact us if you have any questions.', 'b2b-sales-kit' ) . '</p>';
		$content .= '<p>' . sprintf( __( 'Best regards,<br>%s', 'b2b-sales-kit' ), get_bloginfo( 'name' ) ) . '</p>';
		
		return $content;
	}

	/**
	 * Generate cart link for quote items.
	 *
	 * @param int   $customer_id Customer ID.
	 * @param array $cart_items Cart items.
	 * @return string|false Cart link URL or false on failure.
	 */
	private function generate_quote_cart_link( $customer_id, $cart_items ) {
		// Check if Purchase Lists module is available
		$purchase_lists_module = b2bsk()->get_core()->get_module( 'purchaselists' );
		if ( ! $purchase_lists_module ) {
			return false;
		}
		
		try {
			// Get customer info
			$customer = get_user_by( 'id', $customer_id );
			if ( ! $customer ) {
				return false;
			}
			
			// Get user's group for context
			$group_id = b2bsk()->get_core()->get_helper()->get_user_group( $customer_id );
			
			// Generate unique share token
			$share_token = wp_generate_password( 20, false );
			
			// Create temporary purchase list for cart sharing
			$list_data = array(
				'post_title' => sprintf( __( 'Quote Cart for %s - %s', 'b2b-sales-kit' ), $customer->display_name, date( 'Y-m-d H:i' ) ),
				'post_type' => 'b2bsk_plist',
				'post_status' => 'private',
				'post_author' => $customer_id,
				'meta_input' => array(
					'_b2bsk_admin_generated' => true,
					'_b2bsk_share_token' => $share_token,
					'_b2bsk_expires' => time() + ( 7 * DAY_IN_SECONDS ),
					'_b2bsk_group_id' => $group_id,
					'_b2bsk_quote_email' => true, // Mark as quote email generated
				)
			);
			
			$list_id = wp_insert_post( $list_data );
			
			if ( is_wp_error( $list_id ) ) {
				return false;
			}
			
			// Add cart items to the purchase list
			foreach ( $cart_items as $item ) {
				$product_id = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
				$quantity = isset( $item['quantity'] ) ? absint( $item['quantity'] ) : 1;
				$variation_id = isset( $item['variation_id'] ) ? absint( $item['variation_id'] ) : 0;
				
				if ( $product_id ) {
					add_post_meta( $list_id, '_b2bsk_plist_item', array(
						'product_id' => $product_id,
						'variation_id' => $variation_id,
						'quantity' => $quantity,
					) );
				}
			}
			
			// Generate cart link URL
			$cart_link = home_url( '/cart-link/' . $share_token );
			
			return $cart_link;
			
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Log quote email activity.
	 *
	 * @param int   $customer_id Customer ID.
	 * @param array $cart_items Cart items.
	 */
	private function log_quote_email_activity( $customer_id, $cart_items ) {
		$activity = get_user_meta( $customer_id, 'b2bsk_quote_email_log', true );
		if ( ! is_array( $activity ) ) {
			$activity = array();
		}
		
		$activity[] = array(
			'sent_at' => current_time( 'mysql' ),
			'sent_by' => get_current_user_id(),
			'item_count' => count( $cart_items ),
			'items' => $cart_items,
		);
		
		// Keep only last 10 entries
		$activity = array_slice( $activity, -10 );
		
		update_user_meta( $customer_id, 'b2bsk_quote_email_log', $activity );
	}

	/**
	 * Create draft order for quote purposes.
	 *
	 * @param int   $customer_id Customer ID.
	 * @param array $cart_items Cart items.
	 * @return int|WP_Error Order ID on success, WP_Error on failure.
	 */
	private function create_draft_order_for_quote( $customer_id, $cart_items ) {
		try {
			// Create new order
			$order = wc_create_order( array(
				'customer_id' => $customer_id,
				'status' => 'draft',
			) );

			if ( is_wp_error( $order ) ) {
				return new WP_Error( 'order_creation_failed', __( 'Failed to create order', 'b2b-sales-kit' ) );
			}

			// Add items to order
			foreach ( $cart_items as $item ) {
				$product_id = absint( isset( $item['product_id'] ) ? $item['product_id'] : 0 );
				$quantity = absint( isset( $item['quantity'] ) ? $item['quantity'] : 1 );
				$variation_id = absint( isset( $item['variation_id'] ) ? $item['variation_id'] : 0 );
				$price = floatval( isset( $item['price'] ) ? $item['price'] : 0 );

				if ( $product_id && $quantity > 0 ) {
					$product = wc_get_product( $variation_id ? $variation_id : $product_id );
					if ( $product ) {
						// Use the price from the quote item (already calculated with group pricing)
						if ( $price <= 0 ) {
							$price = $product->get_price();
						}

						// Add product to order
						$item_id = $order->add_product( $product, $quantity, array(
							'subtotal' => $price * $quantity,
							'total' => $price * $quantity,
						) );

						if ( ! $item_id ) {
							$product_name = isset( $item['product_name'] ) ? $item['product_name'] : $product->get_name();
							return new WP_Error( 'item_add_failed', sprintf( __( 'Failed to add product %s to order', 'b2b-sales-kit' ), $product_name ) );
						}
					}
				}
			}

			// Calculate totals
			$order->calculate_totals();
			
			// Add note
			$order->add_order_note( __( 'Quote request generated from admin Command Center', 'b2b-sales-kit' ) );
			
			// Save the order
			$order->save();

			return $order->get_id();

		} catch ( Exception $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Quote draft order creation exception: ' . $e->getMessage() );
			}
			return new WP_Error( 'order_creation_exception', __( 'Failed to create quote draft order. Please try again.', 'b2b-sales-kit' ) );
		}
	}

	/**
	 * AJAX handler for loading customer history.
	 */
	private function ajax_load_customer_history() {
		// Verify specific nonce
		if ( ! check_ajax_referer( 'b2bsk_command_center_load_customer_history', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;

		if ( ! $customer_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid customer ID', 'b2b-sales-kit' ) ), 400 );
			return;
		}

		// Get recent orders
		$orders = wc_get_orders( array(
			'customer_id' => $customer_id,
			'limit' => 10,
			'orderby' => 'date',
			'order' => 'DESC',
		) );

		$order_history = array();
		foreach ( $orders as $order ) {
			$order_history[] = array(
				'id' => $order->get_id(),
				'date' => $order->get_date_created()->format( 'Y-m-d' ),
				'status' => $order->get_status(),
				'total' => wc_price( $order->get_total() ),
				'item_count' => $order->get_item_count(),
			);
		}

		wp_send_json_success( array(
			'orders' => $order_history,
		) );
	}

	/**
	 * AJAX handler for getting group members.
	 */
}

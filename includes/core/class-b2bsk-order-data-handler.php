<?php
/**
 * B2B Sales Kit Order Data Handler
 *
 * Handles the persistence of B2B-specific data during WooCommerce checkout.
 * This class ensures that all B2B metadata (group info, pricing rules, PO numbers, 
 * custom fields) are properly saved to the order for later retrieval by integrations.
 *
 * @package B2B Sales Kit
 * @subpackage Core
 * @since 1.0.0
 */

namespace B2BSalesKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * B2BSK Order Data Handler Class
 *
 * Responsible for saving B2B data during the checkout process.
 * Uses WooCommerce hooks to capture and persist B2B metadata.
 */
class B2BSK_Order_Data_Handler {

	/**
	 * Initialize the order data handler
	 */
	public function init() {
		// Save order-level metadata during checkout
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_b2b_meta_to_order' ), 10, 2 );

		// Save line item metadata and final B2B price
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_b2b_line_item_meta' ), 10, 4 );

		// Save order meta after order is completed (for additional data)
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'save_additional_order_meta' ), 10, 3 );
	}

	/**
	 * Save B2B metadata to the main order object
	 *
	 * @param WC_Order $order WooCommerce order object
	 * @param array    $data  Checkout data
	 */
	public function save_b2b_meta_to_order( $order, $data ) {
		if ( ! is_user_logged_in() ) {
			return;
		}
		
		$user_id = $order->get_customer_id();
		if ( ! B2BSK_Helper::is_b2b_user( $user_id ) ) {
			return;
		}

		// 1. Save Group Information
		$group_id = B2BSK_Helper::get_user_group( $user_id );
		if ( $group_id ) {
			$order->update_meta_data( '_b2bsk_group_id', $group_id );
			$order->update_meta_data( '_b2bsk_group_name', get_the_title( $group_id ) );
		}
		
		// 2. Save Purchase Order Number (from PO Gateway)
		if ( isset( $data['payment_method'] ) && 'b2bsk_po_gateway' === $data['payment_method'] ) {
			if ( ! empty( $_POST['b2bsk_po_number'] ) ) {
				$po_number = sanitize_text_field( $_POST['b2bsk_po_number'] );
				$order->update_meta_data( '_b2bsk_po_number', $po_number );
			}
		}

		// 3. Save Custom Registration Fields to order (common B2B fields)
		$fields_to_copy = array(
			'vat_id'            => __( 'VAT ID', 'b2b-sales-kit' ),
			'tax_exempt_number' => __( 'Tax Exempt Number', 'b2b-sales-kit' ),
			'company_name'      => __( 'Company Name', 'b2b-sales-kit' ),
			'company_address'   => __( 'Company Address', 'b2b-sales-kit' ),
			'business_license'  => __( 'Business License', 'b2b-sales-kit' ),
		);
		
		foreach ( $fields_to_copy as $field_key => $field_label ) {
			$value = get_user_meta( $user_id, '_b2bsk_field_' . $field_key, true );
			if ( ! empty( $value ) ) {
				$order->update_meta_data( '_b2bsk_field_' . $field_key, $value );
			}
		}

		// 4. Save account type information
		$account_type = get_user_meta( $user_id, '_b2bsk_account_type', true );
		if ( ! empty( $account_type ) ) {
			$order->update_meta_data( '_b2bsk_account_type', $account_type );
			
			// If subaccount, save parent account info
			if ( 'subaccount' === $account_type ) {
				$parent_id = get_user_meta( $user_id, '_b2bsk_parent_account_id', true );
				if ( $parent_id ) {
					$parent_user = get_userdata( $parent_id );
					if ( $parent_user ) {
						$order->update_meta_data( '_b2bsk_parent_account_id', $parent_id );
						$order->update_meta_data( '_b2bsk_parent_account_name', $parent_user->display_name );
					}
				}
			}
		}
	}

	/**
	 * Set the final B2B price and metadata on each order line item
	 *
	 * @param WC_Order_Item_Product $item         Order line item object
	 * @param string                $cart_item_key Cart item key
	 * @param array                 $values       Cart item values
	 * @param WC_Order              $order        Order object
	 */
	public function save_b2b_line_item_meta( $item, $cart_item_key, $values, $order ) {
		// Check if the cart item has B2B-specific pricing data
		if ( isset( $values['b2bsk_final_price'] ) ) {
			$final_price = floatval( $values['b2bsk_final_price'] );
			
			// Set the final price - this is what PDF plugins will read
			$item->set_subtotal( $final_price * $item->get_quantity() );
			$item->set_total( $final_price * $item->get_quantity() );
			
			// Save original price for comparison on documents
			if ( isset( $values['data'] ) && is_a( $values['data'], 'WC_Product' ) ) {
				$original_price = $values['data']->get_regular_price();
				if ( $original_price != $final_price ) {
					$item->add_meta_data( '_b2bsk_original_price', $original_price, true );
					$item->add_meta_data( '_b2bsk_discount_amount', $original_price - $final_price, true );
				}
			}
		}
		
		// Save applied pricing rule information for transparency
		if ( isset( $values['b2bsk_applied_rule_name'] ) ) {
			$item->add_meta_data( '_b2bsk_applied_rule_name', $values['b2bsk_applied_rule_name'], true );
		}
		
		if ( isset( $values['b2bsk_applied_rule_type'] ) ) {
			$item->add_meta_data( '_b2bsk_applied_rule_type', $values['b2bsk_applied_rule_type'], true );
		}
		
		// Save tiered pricing information if applicable
		if ( isset( $values['b2bsk_tier_applied'] ) ) {
			$item->add_meta_data( '_b2bsk_tier_applied', $values['b2bsk_tier_applied'], true );
		}
		
		// Save group-specific pricing information
		if ( isset( $values['b2bsk_group_price'] ) ) {
			$item->add_meta_data( '_b2bsk_group_price', $values['b2bsk_group_price'], true );
		}
	}

	/**
	 * Save additional order metadata after order processing
	 *
	 * @param int   $order_id Order ID
	 * @param array $posted_data Posted form data
	 * @param WC_Order $order Order object
	 */
	public function save_additional_order_meta( $order_id, $posted_data, $order ) {
		if ( ! B2BSK_Helper::is_b2b_user( $order->get_customer_id() ) ) {
			return;
		}

		// Calculate total savings for B2B order
		$total_savings = 0;
		foreach ( $order->get_items() as $item ) {
			$discount_amount = $item->get_meta( '_b2bsk_discount_amount' );
			if ( $discount_amount ) {
				$total_savings += floatval( $discount_amount ) * $item->get_quantity();
			}
		}
		
		if ( $total_savings > 0 ) {
			$order->update_meta_data( '_b2bsk_total_savings', $total_savings );
		}

		// Save order approval status for subaccounts
		$user_id = $order->get_customer_id();
		$account_type = get_user_meta( $user_id, '_b2bsk_account_type', true );
		
		if ( 'subaccount' === $account_type ) {
			// Check if subaccount orders require approval
			$parent_id = get_user_meta( $user_id, '_b2bsk_parent_account_id', true );
			if ( $parent_id ) {
				$requires_approval = get_user_meta( $parent_id, '_b2bsk_subaccount_approval_required', true );
				if ( 'yes' === $requires_approval ) {
					$order->update_meta_data( '_b2bsk_subaccount_approval_status', 'pending' );
				}
			}
		}

		// Save timestamp for B2B order processing
		$order->update_meta_data( '_b2bsk_order_processed_date', current_time( 'mysql' ) );
	}

	/**
	 * Get B2B order metadata for display
	 *
	 * @param WC_Order $order Order object
	 * @return array B2B metadata
	 */
	public static function get_b2b_order_metadata( $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return array();
		}

		return array(
			'group_id'                => $order->get_meta( '_b2bsk_group_id' ),
			'group_name'              => $order->get_meta( '_b2bsk_group_name' ),
			'po_number'               => $order->get_meta( '_b2bsk_po_number' ),
			'account_type'            => $order->get_meta( '_b2bsk_account_type' ),
			'parent_account_id'       => $order->get_meta( '_b2bsk_parent_account_id' ),
			'parent_account_name'     => $order->get_meta( '_b2bsk_parent_account_name' ),
			'total_savings'           => $order->get_meta( '_b2bsk_total_savings' ),
			'vat_id'                  => $order->get_meta( '_b2bsk_field_vat_id' ),
			'tax_exempt_number'       => $order->get_meta( '_b2bsk_field_tax_exempt_number' ),
			'company_name'            => $order->get_meta( '_b2bsk_field_company_name' ),
			'approval_status'         => $order->get_meta( '_b2bsk_subaccount_approval_status' ),
		);
	}

	/**
	 * Check if an order has B2B data
	 *
	 * @param WC_Order $order Order object
	 * @return bool True if order has B2B data
	 */
	public static function is_b2b_order( $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return false;
		}

		return ! empty( $order->get_meta( '_b2bsk_group_id' ) );
	}
}
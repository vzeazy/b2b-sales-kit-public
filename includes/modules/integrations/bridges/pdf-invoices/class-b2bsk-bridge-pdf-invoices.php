<?php
/**
 * B2B Sales Kit PDF Invoices & Packing Slips Bridge
 *
 * Integration bridge for the "PDF Invoices & Packing Slips for WooCommerce" plugin.
 * This bridge displays B2B-specific data on generated PDF documents including 
 * group information, PO numbers, custom fields, and pricing rule transparency.
 *
 * @package B2BSalesKit
 * @subpackage Integrations
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\Integrations\Bridges\PdfInvoices;

use B2BSalesKit\Modules\Integrations\B2BSK_Bridge_Interface;
use B2BSalesKit\Core\B2BSK_Helper;
use B2BSalesKit\Core\B2BSK_Order_Data_Handler;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * B2B Sales Kit PDF Invoices Bridge Class
 *
 * Connects B2B Sales Kit's B2B data with the PDF Invoices plugin's document generation.
 * Uses the plugin's hook system to display B2B metadata on invoices and packing slips.
 */
class B2BSK_Bridge_Pdf_Invoices implements B2BSK_Bridge_Interface {

	/**
	 * Get the bridge identifier
	 *
	 * @return string
	 */
	public function get_id() {
		return 'pdf_invoices';
	}

	/**
	 * Get the bridge name
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'PDF Invoices & Packing Slips', 'b2b-sales-kit' );
	}

	/**
	 * Get the target plugin name
	 *
	 * @return string
	 */
	public function get_target_plugin_name() {
		return 'PDF Invoices & Packing Slips for WooCommerce';
	}

	/**
	 * Check if PDF Invoices plugin is active
	 *
	 * @return bool
	 */
	public function is_target_plugin_active() {
		return function_exists( 'WPO_WCPDF' );
	}

	/**
	 * Initialize the bridge
	 */
	public function init() {
		// Hook to display custom order data
		add_action( 'wpo_wcpdf_after_order_data', array( $this, 'display_b2b_order_data' ), 10, 2 );

		// Hook to display custom line item data
		add_action( 'wpo_wcpdf_after_item_meta', array( $this, 'display_b2b_item_data' ), 10, 3 );
		
		// Hook to customize PDF filenames
		add_filter( 'wpo_wcpdf_filename', array( $this, 'customize_pdf_filename' ), 10, 4 );
		
		// Hook to conditionally show prices on packing slips
		add_filter( 'wpo_wcpdf_show_price_on_packing_slip', array( $this, 'maybe_show_price_on_packing_slip' ), 10, 2 );
		
		// Hook to add custom CSS for B2B data
		add_action( 'wpo_wcpdf_custom_styles', array( $this, 'add_custom_styles' ), 10, 2 );
		
		// Hook to add B2B data to the document footer
		add_action( 'wpo_wcpdf_after_document', array( $this, 'add_b2b_footer_data' ), 10, 2 );
	}

	/**
	 * Display B2B-specific order data on the PDF
	 *
	 * @param string   $document_type Document type (invoice, packing-slip, etc.)
	 * @param WC_Order $order         Order object
	 */
	public function display_b2b_order_data( $document_type, $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		// Only display on B2B orders
		if ( ! B2BSK_Order_Data_Handler::is_b2b_order( $order ) ) {
			return;
		}

		$settings = get_option( 'b2b_sales_kit_integrations_settings', array() );
		$b2b_data = B2BSK_Order_Data_Handler::get_b2b_order_metadata( $order );

		echo '<div class="b2b-order-data">';

		// Display Group Name (on invoices only by default)
		if ( 'invoice' === $document_type && ! empty( $settings['pdf_invoices_show_group'] ) && ! empty( $b2b_data['group_name'] ) ) {
			$label = ! empty( $settings['pdf_invoices_group_label'] ) ? $settings['pdf_invoices_group_label'] : __( 'B2B Group:', 'b2b-sales-kit' );
			?>
			<tr class="b2b-group">
				<th><?php echo esc_html( $label ); ?></th>
				<td><?php echo esc_html( $b2b_data['group_name'] ); ?></td>
			</tr>
			<?php
		}

		// Display PO Number (on all documents if enabled)
		if ( ! empty( $settings['pdf_invoices_show_po'] ) && ! empty( $b2b_data['po_number'] ) ) {
			$label = ! empty( $settings['pdf_invoices_po_label'] ) ? $settings['pdf_invoices_po_label'] : __( 'PO Number:', 'b2b-sales-kit' );
			?>
			<tr class="po-number">
				<th><?php echo esc_html( $label ); ?></th>
				<td><?php echo esc_html( $b2b_data['po_number'] ); ?></td>
			</tr>
			<?php
		}

		// Display VAT ID if available and enabled
		if ( ! empty( $settings['pdf_invoices_show_vat_id'] ) && ! empty( $b2b_data['vat_id'] ) ) {
			$label = ! empty( $settings['pdf_invoices_vat_id_label'] ) ? $settings['pdf_invoices_vat_id_label'] : __( 'VAT ID:', 'b2b-sales-kit' );
			?>
			<tr class="vat-id">
				<th><?php echo esc_html( $label ); ?></th>
				<td><?php echo esc_html( $b2b_data['vat_id'] ); ?></td>
			</tr>
			<?php
		}

		// Display Tax Exempt Number if available and enabled
		if ( ! empty( $settings['pdf_invoices_show_tax_exempt'] ) && ! empty( $b2b_data['tax_exempt_number'] ) ) {
			$label = ! empty( $settings['pdf_invoices_tax_exempt_label'] ) ? $settings['pdf_invoices_tax_exempt_label'] : __( 'Tax Exempt #:', 'b2b-sales-kit' );
			?>
			<tr class="tax-exempt">
				<th><?php echo esc_html( $label ); ?></th>
				<td><?php echo esc_html( $b2b_data['tax_exempt_number'] ); ?></td>
			</tr>
			<?php
		}

		// Display Company Name if different from billing and enabled
		if ( ! empty( $settings['pdf_invoices_show_company'] ) && ! empty( $b2b_data['company_name'] ) ) {
			$billing_company = $order->get_billing_company();
			if ( $billing_company !== $b2b_data['company_name'] ) {
				$label = ! empty( $settings['pdf_invoices_company_label'] ) ? $settings['pdf_invoices_company_label'] : __( 'Company:', 'b2b-sales-kit' );
				?>
				<tr class="company-name">
					<th><?php echo esc_html( $label ); ?></th>
					<td><?php echo esc_html( $b2b_data['company_name'] ); ?></td>
				</tr>
				<?php
			}
		}

		// Display Account Type for subaccounts
		if ( ! empty( $settings['pdf_invoices_show_account_type'] ) && ! empty( $b2b_data['account_type'] ) && 'subaccount' === $b2b_data['account_type'] ) {
			$label = ! empty( $settings['pdf_invoices_account_type_label'] ) ? $settings['pdf_invoices_account_type_label'] : __( 'Account Type:', 'b2b-sales-kit' );
			?>
			<tr class="account-type">
				<th><?php echo esc_html( $label ); ?></th>
				<td><?php echo esc_html__( 'Sub-account', 'b2b-sales-kit' ); ?></td>
			</tr>
			<?php
			
			// Display parent account if available
			if ( ! empty( $b2b_data['parent_account_name'] ) ) {
				$parent_label = ! empty( $settings['pdf_invoices_parent_account_label'] ) ? $settings['pdf_invoices_parent_account_label'] : __( 'Main Account:', 'b2b-sales-kit' );
				?>
				<tr class="parent-account">
					<th><?php echo esc_html( $parent_label ); ?></th>
					<td><?php echo esc_html( $b2b_data['parent_account_name'] ); ?></td>
				</tr>
				<?php
			}
		}

		echo '</div>';
	}

	/**
	 * Display B2B-specific data for each line item
	 *
	 * @param string   $document_type Document type
	 * @param array    $item          Line item data
	 * @param WC_Order $order         Order object
	 */
	public function display_b2b_item_data( $document_type, $item, $order ) {
		if ( 'invoice' !== $document_type || ! isset( $item['item_id'] ) ) {
			return;
		}

		$settings = get_option( 'b2b_sales_kit_integrations_settings', array() );
		
		// Only show on invoices and if enabled
		if ( empty( $settings['pdf_invoices_show_rule_applied'] ) ) {
			return;
		}

		// Display applied pricing rule for transparency
		$applied_rule = wc_get_order_item_meta( $item['item_id'], '_b2bsk_applied_rule_name', true );
		if ( ! empty( $applied_rule ) ) {
			echo '<div class="b2b-item-meta applied-rule">';
			echo '<strong>' . esc_html__( 'Rule Applied:', 'b2b-sales-kit' ) . '</strong> ' . esc_html( $applied_rule );
			echo '</div>';
		}

		// Display tier information if available
		$tier_applied = wc_get_order_item_meta( $item['item_id'], '_b2bsk_tier_applied', true );
		if ( ! empty( $tier_applied ) && ! empty( $settings['pdf_invoices_show_tier_info'] ) ) {
			echo '<div class="b2b-item-meta tier-info">';
			echo '<strong>' . esc_html__( 'Tier:', 'b2b-sales-kit' ) . '</strong> ' . esc_html( $tier_applied );
			echo '</div>';
		}

		// Display savings information if available and enabled
		$discount_amount = wc_get_order_item_meta( $item['item_id'], '_b2bsk_discount_amount', true );
		$quantity = isset( $item['qty'] ) ? $item['qty'] : 1;
		
		if ( ! empty( $discount_amount ) && ! empty( $settings['pdf_invoices_show_savings'] ) ) {
			$total_savings = floatval( $discount_amount ) * $quantity;
			$formatted_savings = wc_price( $total_savings );
			echo '<div class="b2b-item-meta savings-info">';
			echo '<strong>' . esc_html__( 'Savings:', 'b2b-sales-kit' ) . '</strong> ' . $formatted_savings;
			echo '</div>';
		}
	}

	/**
	 * Customize the PDF filename with B2B data
	 *
	 * @param string $filename  Current filename
	 * @param string $document_type Document type
	 * @param array  $order_ids Order IDs
	 * @param string $context   Context (download, email, etc.)
	 * @return string Modified filename
	 */
	public function customize_pdf_filename( $filename, $document_type, $order_ids, $context ) {
		// Only process single orders
		if ( count( $order_ids ) !== 1 ) {
			return $filename;
		}
		
		$order = wc_get_order( $order_ids[0] );
		if ( ! $order || ! B2BSK_Order_Data_Handler::is_b2b_order( $order ) ) {
			return $filename;
		}
		
		$settings = get_option( 'b2b_sales_kit_integrations_settings', array() );
		$b2b_data = B2BSK_Order_Data_Handler::get_b2b_order_metadata( $order );
		
		// Add PO number to filename if enabled and available
		if ( ! empty( $settings['pdf_invoices_po_in_filename'] ) && ! empty( $b2b_data['po_number'] ) ) {
			$clean_po = sanitize_file_name( $b2b_data['po_number'] );
			$filename = str_replace( '.pdf', '-PO-' . $clean_po . '.pdf', $filename );
		}
		
		// Add group name to filename if enabled and available
		if ( ! empty( $settings['pdf_invoices_group_in_filename'] ) && ! empty( $b2b_data['group_name'] ) ) {
			$clean_group = sanitize_file_name( $b2b_data['group_name'] );
			$filename = str_replace( '.pdf', '-' . $clean_group . '.pdf', $filename );
		}
		
		return $filename;
	}

	/**
	 * Conditionally show prices on packing slips based on group settings
	 *
	 * @param bool     $show_price Current show price setting
	 * @param WC_Order $order      Order object
	 * @return bool Modified show price setting
	 */
	public function maybe_show_price_on_packing_slip( $show_price, $order ) {
		if ( ! B2BSK_Order_Data_Handler::is_b2b_order( $order ) ) {
			return $show_price;
		}

		$settings = get_option( 'b2b_sales_kit_integrations_settings', array() );
		$b2b_data = B2BSK_Order_Data_Handler::get_b2b_order_metadata( $order );
		
		// Admin-level setting override for ALL packing slips
		if ( ! empty( $settings['pdf_invoices_packing_slip_prices'] ) ) {
			if ( 'show' === $settings['pdf_invoices_packing_slip_prices'] ) {
				return true;
			}
			if ( 'hide' === $settings['pdf_invoices_packing_slip_prices'] ) {
				return false;
			}
		}

		// Group-specific setting
		if ( ! empty( $b2b_data['group_id'] ) ) {
			$group_setting = get_post_meta( $b2b_data['group_id'], '_b2bsk_show_packing_slip_prices', true );
			if ( 'yes' === $group_setting ) {
				return true;
			}
			if ( 'no' === $group_setting ) {
				return false;
			}
		}

		return $show_price; // Return default WooCommerce behavior
	}

	/**
	 * Add custom CSS styles for B2B data display
	 *
	 * @param string $document_type Document type
	 * @param WC_Order $order       Order object
	 */
	public function add_custom_styles( $document_type, $order ) {
		if ( ! B2BSK_Order_Data_Handler::is_b2b_order( $order ) ) {
			return;
		}

		?>
		<style type="text/css">
		.b2b-order-data tr th {
			font-weight: bold;
			padding: 3px 8px 3px 0;
			vertical-align: top;
		}
		.b2b-order-data tr td {
			padding: 3px 0;
		}
		.b2b-item-meta {
			font-size: 9pt;
			color: #666;
			margin: 2px 0;
			line-height: 1.2;
		}
		.b2b-item-meta.applied-rule {
			color: #0073aa;
		}
		.b2b-item-meta.savings-info {
			color: #008a00;
			font-weight: bold;
		}
		.b2b-footer-data {
			margin-top: 15px;
			padding-top: 10px;
			border-top: 1px solid #ddd;
			font-size: 9pt;
			color: #666;
		}
		.b2b-total-savings {
			font-weight: bold;
			color: #008a00;
		}
		</style>
		<?php
	}

	/**
	 * Add B2B data to document footer
	 *
	 * @param string   $document_type Document type
	 * @param WC_Order $order         Order object
	 */
	public function add_b2b_footer_data( $document_type, $order ) {
		if ( ! B2BSK_Order_Data_Handler::is_b2b_order( $order ) ) {
			return;
		}

		$settings = get_option( 'b2b_sales_kit_integrations_settings', array() );
		$b2b_data = B2BSK_Order_Data_Handler::get_b2b_order_metadata( $order );
		
		// Only show footer on invoices and if enabled
		if ( 'invoice' !== $document_type || empty( $settings['pdf_invoices_show_footer_data'] ) ) {
			return;
		}

		echo '<div class="b2b-footer-data">';
		
		// Display total savings if available
		if ( ! empty( $b2b_data['total_savings'] ) && ! empty( $settings['pdf_invoices_show_total_savings'] ) ) {
			$formatted_savings = wc_price( $b2b_data['total_savings'] );
			echo '<div class="b2b-total-savings">';
			echo esc_html__( 'Total B2B Savings:', 'b2b-sales-kit' ) . ' ' . $formatted_savings;
			echo '</div>';
		}
		
		// Display processing date
		$processed_date = $order->get_meta( '_b2bsk_order_processed_date' );
		if ( ! empty( $processed_date ) ) {
			$formatted_date = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $processed_date ) );
			echo '<div class="b2b-processed-date">';
			echo esc_html__( 'B2B Order Processed:', 'b2b-sales-kit' ) . ' ' . esc_html( $formatted_date );
			echo '</div>';
		}
		
		echo '</div>';
	}
}

// Self-registration with the integrations hub
add_action( 'b2bsk_register_bridges', function( $integrations_hub ) {
	$integrations_hub->register_bridge( 'pdf_invoices', 'B2BSalesKit\Modules\Integrations\Bridges\PdfInvoices\B2BSK_Bridge_Pdf_Invoices' );
} );
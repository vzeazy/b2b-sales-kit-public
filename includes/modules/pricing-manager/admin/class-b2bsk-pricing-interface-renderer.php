<?php
/**
 * B2B Sales Kit Pricing Interface Renderer
 *
 * @package B2BSalesKit
 * @subpackage PricingManager
 * @since 1.0.0
 */

namespace B2BSalesKit\Modules\PricingManager\Admin;

use B2BSalesKit\Modules\PricingManager\API\B2BSK_Pricing_Context;
use B2BSalesKit\Modules\PricingManager\API\B2BSK_Pricing_Calculator;
use B2BSalesKit\Core\B2BSK_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pricing Interface Renderer class.
 *
 * Renders the unified pricing interface for all contexts.
 *
 * @since 1.0.0
 */
class B2BSK_Pricing_Interface_Renderer {

	/**
	 * Render pricing interface.
	 *
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 * @param array                 $options Additional options.
	 */
	public function render( $context, $options = array() ) {
		$context_type = $context->get_type();
		$context_id = $context->get_id();
		$display_name = $context->get_display_name();
		$description = $context->get_description();

		?>
		<div class="b2bsk-content-widget pricing-manager-interface" data-context-type="<?php echo esc_attr( $context_type ); ?>" data-context-id="<?php echo esc_attr( $context_id ); ?>">
			<div class="content-header">
				<h3><?php echo esc_html( $display_name ); ?></h3>
				<p><?php echo wp_kses_post( $description ); ?></p>
			</div>

			<?php if ( $context->supports( 'pricing_audit' ) || 'group' === $context_type ) : ?>
				<!-- Rules Summary Widget -->
				<?php $this->render_rules_summary_widget( $context ); ?>
			<?php endif; ?>

			<div class="content-body">
				<!-- Filters and Controls -->
				<div class="tablenav top">
					<div class="alignleft actions">
						<?php $this->render_filter_controls( $context ); ?>
						<button type="button" class="button" id="pricing-filter-btn"><?php esc_html_e( 'Filter', 'b2b-sales-kit' ); ?></button>
					</div>
					<div class="alignright actions">
						<?php $this->render_action_buttons( $context ); ?>
					</div>
				</div>

				<!-- Products Table -->
				<table class="wp-list-table widefat fixed striped pricing-manager-table">
					<thead>
						<tr>
							<?php $this->render_table_headers( $context ); ?>
						</tr>
					</thead>
					<tbody id="pricing-products-list">
						<tr>
							<td colspan="<?php echo esc_attr( $this->get_table_column_count( $context ) ); ?>" class="loading"><?php esc_html_e( 'Loading products...', 'b2b-sales-kit' ); ?></td>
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

		<?php if ( $context->supports( 'pricing_audit' ) ) : ?>
		<!-- Price Inspector Modal -->
		<div id="price-inspector-modal" style="display:none;" title="<?php esc_attr_e( 'Price Calculation Inspector', 'b2b-sales-kit' ); ?>">
			<div class="price-inspector-content"></div>
		</div>
		<?php endif; ?>
		
		<!-- Product Details Modal -->
		<div id="product-details-modal" style="display:none;" title="<?php esc_attr_e( 'Product Details', 'b2b-sales-kit' ); ?>">
			<div class="product-details-content">
				<div class="loading-spinner">
					<span class="spinner is-active"></span>
					<p><?php esc_html_e( 'Loading product details...', 'b2b-sales-kit' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render filter controls.
	 *
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 */
	private function render_filter_controls( $context ) {
		$filters = $context->get_pricing_filters();

		?>
		<select id="pricing-filter-status">
			<?php foreach ( $filters as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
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

		<input type="search" id="pricing-search" placeholder="<?php esc_attr_e( 'Search by product name or SKU...', 'b2b-sales-kit' ); ?>">
		<?php
	}


	/**
	 * Render action buttons.
	 *
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 */
	private function render_action_buttons( $context ) {
		$context_type = $context->get_type();
		$context_id = $context->get_id();
		$display_name = $context->get_display_name();

		if ( $context->supports( 'inline_editing' ) ) :
		?>
		<button type="button" class="button button-primary" id="save-all-prices" disabled>
			<?php esc_html_e( 'Save All Changes', 'b2b-sales-kit' ); ?>
		</button>
		<?php endif; ?>

		<div class="button-group">
			<button type="button" class="button button-secondary" id="export-pricing" 
					data-context-type="<?php echo esc_attr( $context_type ); ?>"
					data-context-id="<?php echo esc_attr( $context_id ); ?>" 
					data-context-name="<?php echo esc_attr( $display_name ); ?>"
					title="<?php esc_attr_e( 'Download CSV with pricing data', 'b2b-sales-kit' ); ?>">
				<span class="dashicons dashicons-download"></span>
				<?php esc_html_e( 'Export', 'b2b-sales-kit' ); ?>
			</button>

			<?php if ( 'customer' !== $context_type ) : ?>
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
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render table headers.
	 *
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 */
	private function render_table_headers( $context ) {
		$context_type = $context->get_type();

		switch ( $context_type ) {
			case 'customer':
				$this->render_customer_table_headers();
				break;
			case 'group':
				$this->render_group_table_headers();
				break;
			case 'b2c':
				$this->render_b2c_table_headers();
				break;
		}
	}

	/**
	 * Get table column count for the active context.
	 *
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 * @return int
	 */
	public function get_table_column_count( $context ) {
		$context_type = $context->get_type();

		if ( 'customer' === $context_type ) {
			return 6;
		}

		return 7;
	}

	/**
	 * Render customer table headers.
	 */
	private function render_customer_table_headers() {
		?>
		<th><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'SKU', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Stock', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Base Price', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Customer Price', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
		<?php
	}

	/**
	 * Render group table headers.
	 */
	private function render_group_table_headers() {
		?>
		<th><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'SKU', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Stock', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Base Price', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Group Regular Price', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Group Sale Price', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
		<?php
	}

	/**
	 * Render B2C table headers.
	 */
	private function render_b2c_table_headers() {
		?>
		<th><?php esc_html_e( 'Product', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'SKU', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Stock', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Base Price', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Regular Price', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Sale Price', 'b2b-sales-kit' ); ?></th>
		<th><?php esc_html_e( 'Actions', 'b2b-sales-kit' ); ?></th>
		<?php
	}

	/**
	 * Render product row.
	 *
	 * @param WC_Product             $product Product object.
	 * @param array                  $pricing Pricing data.
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 */
	public function render_product_row( $product, $pricing, $context ) {
		$context_type = $context->get_type();

		switch ( $context_type ) {
			case 'customer':
				$this->render_customer_product_row( $product, $pricing, $context );
				break;
			case 'group':
				$this->render_group_product_row( $product, $pricing, $context );
				break;
			case 'b2c':
				$this->render_b2c_product_row( $product, $pricing, $context );
				break;
		}
	}

	/**
	 * Render customer product row.
	 *
	 * @param WC_Product             $product Product object.
	 * @param array                  $pricing Pricing data.
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 */
	private function render_customer_product_row( $product, $pricing, $context ) {
		$product_id = $product->get_id();
		$customer_id = $context->get_id();
		$base_price = $pricing['standard_price'];
		$customer_price = $pricing['final_price'];
		$pricing_source = B2BSK_Pricing_Calculator::get_pricing_source( $pricing );
		$custom_price_value = ! empty( $pricing['custom_price'] ) ? $pricing['custom_price'] : '';
		$source_state = $this->resolve_customer_source_state( $pricing );
		$source_title = sprintf(
			/* translators: 1: source state label, 2: pricing source details */
			__( '%1$s source. %2$s', 'b2b-sales-kit' ),
			$source_state['label'],
			$pricing_source
		);

		?>
		<tr class="product-row" data-product-id="<?php echo esc_attr( $product_id ); ?>">
			<td class="product-column">
				<div class="product-info clickable" data-product-id="<?php echo esc_attr( $product_id ); ?>" title="<?php esc_attr_e( 'Click to view product details', 'b2b-sales-kit' ); ?>">
					<strong><?php echo esc_html( $product->get_name() ); ?></strong>
				</div>
			</td>
			
			<td class="sku-column">
				<?php echo esc_html( $product->get_sku() ); ?>
			</td>
			
			<td class="stock-column">
				<?php echo esc_html( $this->get_stock_status_label( $product ) ); ?>
			</td>
			
			<td class="base-price-column">
				<?php echo wc_price( $base_price ); ?>
			</td>
			
			<td class="customer-price-column">
				<div class="price-input-wrapper <?php echo esc_attr( $source_state['wrapper_class'] ); ?>" data-source-state="<?php echo esc_attr( $source_state['state'] ); ?>">
					<input type="number" 
						   class="customer-price-input" 
						   data-product-id="<?php echo esc_attr( $product_id ); ?>"
						   data-customer-id="<?php echo esc_attr( $customer_id ); ?>"
						   value="<?php echo esc_attr( $custom_price_value ); ?>"
						   step="0.01" 
						   min="0"
						   placeholder="<?php echo esc_attr( number_format( $customer_price, 2 ) ); ?>" />
					<span class="price-source-indicator" title="<?php echo esc_attr( $source_title ); ?>" aria-label="<?php echo esc_attr( $source_title ); ?>"></span>
				</div>
			</td>
			
			<td class="actions-column">
				<div class="row-actions">
					
					<button type="button" class="button button-secondary pricing-inspector-btn" 
							data-product-id="<?php echo esc_attr( $product_id ); ?>"
							title="<?php esc_attr_e( 'View price calculation details', 'b2b-sales-kit' ); ?>">
						<span class="dashicons dashicons-visibility"></span>
						<?php esc_html_e( 'Details', 'b2b-sales-kit' ); ?>
					</button>

					<button type="button" class="button button-small clear-custom-price" 
							data-product-id="<?php echo esc_attr( $product_id ); ?>"
							title="<?php esc_attr_e( 'Clear customer price override', 'b2b-sales-kit' ); ?>">
						<?php esc_html_e( 'Clear', 'b2b-sales-kit' ); ?>
					</button>
					
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Resolve deterministic source-state metadata for customer pricing rows.
	 *
	 * @param array $pricing Pricing data.
	 * @return array
	 */
	private function resolve_customer_source_state( $pricing ) {
		$state = 'standard';

		if ( ! empty( $pricing['from_custom'] ) || ( isset( $pricing['custom_price'] ) && '' !== (string) $pricing['custom_price'] ) ) {
			$state = 'custom';
		} elseif ( ! empty( $pricing['from_rule'] ) || ! empty( $pricing['has_customer_rules'] ) || ! empty( $pricing['customer_rules'] ) ) {
			$state = 'rule';
		} elseif ( ! empty( $pricing['from_group'] ) || ! empty( $pricing['has_group_base_pricing'] ) ) {
			$state = 'group';
		}

		$state_map = array(
			'custom' => array(
				'wrapper_class' => 'custom-price source-state-custom',
				'label' => __( 'Custom', 'b2b-sales-kit' ),
			),
			'rule' => array(
				'wrapper_class' => 'rule-price source-state-rule',
				'label' => __( 'Rule', 'b2b-sales-kit' ),
			),
			'group' => array(
				'wrapper_class' => 'group-price source-state-group',
				'label' => __( 'Group', 'b2b-sales-kit' ),
			),
			'standard' => array(
				'wrapper_class' => 'standard-price source-state-standard',
				'label' => __( 'Standard', 'b2b-sales-kit' ),
			),
		);

		return array_merge(
			array( 'state' => $state ),
			$state_map[ $state ]
		);
	}

	/**
	 * Resolve source-state metadata for editable context price inputs.
	 *
	 * @param mixed  $price_value Input value.
	 * @param string $custom_title Tooltip for custom/override state.
	 * @param string $standard_title Tooltip for inherited/default state.
	 * @return array
	 */
	private function resolve_price_input_source_state( $price_value, $custom_title, $standard_title ) {
		$has_custom_value = '' !== trim( (string) $price_value );

		return array(
			'state' => $has_custom_value ? 'custom' : 'standard',
			'wrapper_class' => $has_custom_value ? 'custom-price source-state-custom' : 'standard-price source-state-standard',
			'title' => $has_custom_value ? $custom_title : $standard_title,
		);
	}

	/**
	 * Render group product row.
	 *
	 * @param WC_Product             $product Product object.
	 * @param array                  $pricing Pricing data.
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 */
	private function render_group_product_row( $product, $pricing, $context ) {
		$product_id = $product->get_id();
		$base_price = $product->get_regular_price();
		$group_regular_price = $pricing['group_regular_price'] ?? '';
		$group_sale_price = $pricing['group_sale_price'] ?? '';
		$regular_source_state = $this->resolve_price_input_source_state(
			$group_regular_price,
			__( 'Custom group regular price', 'b2b-sales-kit' ),
			__( 'Inherits catalog regular price', 'b2b-sales-kit' )
		);
		$sale_source_state = $this->resolve_price_input_source_state(
			$group_sale_price,
			__( 'Custom group sale price', 'b2b-sales-kit' ),
			__( 'No group sale override', 'b2b-sales-kit' )
		);

		?>
		<tr class="product-row" data-product-id="<?php echo esc_attr( $product_id ); ?>">
			<td class="product-column">
				<div class="product-info clickable" data-product-id="<?php echo esc_attr( $product_id ); ?>" title="<?php esc_attr_e( 'Click to view product details', 'b2b-sales-kit' ); ?>">
					<strong><?php echo esc_html( $product->get_name() ); ?></strong>
				</div>
			</td>
			
			<td class="sku-column">
				<?php echo esc_html( $product->get_sku() ); ?>
			</td>
			
			<td class="stock-column">
				<?php echo esc_html( $this->get_stock_status_label( $product ) ); ?>
			</td>
			
			<td class="base-price-column">
				<?php echo wc_price( $base_price ); ?>
			</td>
			
			<td class="group-regular-price-column">
				<div class="price-input-wrapper <?php echo esc_attr( $regular_source_state['wrapper_class'] ); ?>" data-source-state="<?php echo esc_attr( $regular_source_state['state'] ); ?>">
					<input type="number" 
						   class="group-price-input" 
						   data-price-type="regular"
						   data-product-id="<?php echo esc_attr( $product_id ); ?>"
						   value="<?php echo esc_attr( $group_regular_price ); ?>"
						   step="0.01" 
						   min="0"
						   placeholder="<?php echo esc_attr( $base_price ); ?>" />
					<span class="price-source-indicator" title="<?php echo esc_attr( $regular_source_state['title'] ); ?>" aria-label="<?php echo esc_attr( $regular_source_state['title'] ); ?>"></span>
				</div>
			</td>
			
			<td class="group-sale-price-column">
				<div class="price-input-wrapper <?php echo esc_attr( $sale_source_state['wrapper_class'] ); ?>" data-source-state="<?php echo esc_attr( $sale_source_state['state'] ); ?>">
					<input type="number" 
						   class="group-price-input" 
						   data-price-type="sale"
						   data-product-id="<?php echo esc_attr( $product_id ); ?>"
						   value="<?php echo esc_attr( $group_sale_price ); ?>"
						   step="0.01" 
						   min="0"
						   placeholder="<?php esc_attr_e( 'Sale price', 'b2b-sales-kit' ); ?>" />
					<span class="price-source-indicator" title="<?php echo esc_attr( $sale_source_state['title'] ); ?>" aria-label="<?php echo esc_attr( $sale_source_state['title'] ); ?>"></span>
				</div>
			</td>
			
				<td class="actions-column">
					<div class="row-actions">
						<button type="button" class="button button-secondary pricing-inspector-btn" 
								data-product-id="<?php echo esc_attr( $product_id ); ?>"
								title="<?php esc_attr_e( 'View price calculation details', 'b2b-sales-kit' ); ?>">
							<span class="dashicons dashicons-visibility"></span>
							<?php esc_html_e( 'Details', 'b2b-sales-kit' ); ?>
						</button>
						<button type="button" class="button button-small clear-prices" 
								data-product-id="<?php echo esc_attr( $product_id ); ?>">
							<?php esc_html_e( 'Clear', 'b2b-sales-kit' ); ?>
						</button>
					</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render B2C product row.
	 *
	 * @param WC_Product             $product Product object.
	 * @param array                  $pricing Pricing data.
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 */
	private function render_b2c_product_row( $product, $pricing, $context ) {
		$product_id = $product->get_id();
		$regular_price = $product->get_regular_price();
		$sale_price = $product->get_sale_price();

		?>
		<tr class="product-row" data-product-id="<?php echo esc_attr( $product_id ); ?>">
			<td class="product-column">
				<div class="product-info clickable" data-product-id="<?php echo esc_attr( $product_id ); ?>" title="<?php esc_attr_e( 'Click to view product details', 'b2b-sales-kit' ); ?>">
					<strong><?php echo esc_html( $product->get_name() ); ?></strong>
				</div>
			</td>
			
			<td class="sku-column">
				<?php echo esc_html( $product->get_sku() ); ?>
			</td>
			
			<td class="stock-column">
				<?php echo esc_html( $this->get_stock_status_label( $product ) ); ?>
			</td>
			
			<td class="base-price-column">
				<?php echo wc_price( $regular_price ); ?>
			</td>
			
			<td class="regular-price-column">
				<input type="number" 
					   class="b2c-price-input" 
					   data-price-type="regular"
					   data-product-id="<?php echo esc_attr( $product_id ); ?>"
					   value="<?php echo esc_attr( $regular_price ); ?>"
					   step="0.01" 
					   min="0" />
			</td>
			
			<td class="sale-price-column">
				<input type="number" 
					   class="b2c-price-input" 
					   data-price-type="sale"
					   data-product-id="<?php echo esc_attr( $product_id ); ?>"
					   value="<?php echo esc_attr( $sale_price ); ?>"
					   step="0.01" 
					   min="0"
					   placeholder="<?php esc_attr_e( 'Sale price', 'b2b-sales-kit' ); ?>" />
			</td>
			
			<td class="actions-column">
				<div class="row-actions">
					<button type="button" class="button button-small clear-sale-price" 
							data-product-id="<?php echo esc_attr( $product_id ); ?>">
						<?php esc_html_e( 'Clear Sale', 'b2b-sales-kit' ); ?>
					</button>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render pricing audit details.
	 *
	 * @param array $pricing Pricing data with steps.
	 */
	public function render_pricing_audit( $pricing ) {
		if ( empty( $pricing['pricing_steps'] ) ) {
			return;
		}

		?>
		<div class="pricing-audit-details">
			<h4><?php esc_html_e( 'Price Calculation Steps', 'b2b-sales-kit' ); ?></h4>
			<div class="audit-steps-table">
				<table class="wp-list-table widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Step', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Source', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Price Before', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Calculation', 'b2b-sales-kit' ); ?></th>
							<th><?php esc_html_e( 'Price After', 'b2b-sales-kit' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php 
						$current_price = 0;
						foreach ( $pricing['pricing_steps'] as $index => $step ) : 
							$new_price = isset( $step['raw_value'] ) ? $step['raw_value'] : ( isset( $step['value'] ) ? floatval( strip_tags( $step['value'] ) ) : 0 );
							
							// For the first step, current_price should be 0 (no previous price)
							if ( $index === 0 ) {
								$current_price = 0;
								$adjustment_text = ''; // No adjustment for base price
							} else {
								$adjustment_text = $this->generate_adjustment_text( $step, $current_price, $new_price );
							}
						?>
							<tr class="audit-step <?php echo esc_attr( $step['status'] ); ?>">
								<td class="step-name">
									<strong><?php echo esc_html( $step['name'] ); ?></strong>
									<?php if ( isset( $step['note'] ) && ! empty( $step['note'] ) ) : ?>
										<div class="step-note"><?php echo esc_html( $step['note'] ); ?></div>
									<?php endif; ?>
								</td>
								<td class="step-source"><?php echo esc_html( $step['source'] ); ?></td>
								<td class="step-price-before"><?php echo wc_price( $current_price ); ?></td>
								<td class="step-calculation">
									<?php if ( ! empty( $adjustment_text ) ) : ?>
										<span class="adjustment-text"><?php echo $adjustment_text; ?></span>
									<?php else : ?>
										<span class="adjustment-text base-price"><?php esc_html_e( 'Base Price', 'b2b-sales-kit' ); ?></span>
									<?php endif; ?>
								</td>
								<td class="step-price-after">
									<strong><?php echo wc_price( $new_price ); ?></strong>
								</td>
							</tr>
						<?php 
							$current_price = $new_price;
						endforeach; ?>
					</tbody>
				</table>
			</div>
			<div class="audit-final">
				<strong><?php esc_html_e( 'Final Price:', 'b2b-sales-kit' ); ?> <?php echo $pricing['final_price_formatted']; ?></strong>
			</div>
		</div>
		<?php
	}

	/**
	 * Render rules summary widget.
	 *
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 */
	private function render_rules_summary_widget( $context ) {
		$context_type = $context->get_type();

		switch ( $context_type ) {
			case 'customer':
				$this->render_customer_rules_summary( $context );
				break;
			case 'group':
			case 'b2c':
				$this->render_group_rules_summary( $context );
				break;
		}
	}

	/**
	 * Render customer rules summary (refined implementation matching Groups module).
	 *
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 */
	private function render_customer_rules_summary( $context ) {
		// Check if dynamic rules module is active
		if ( ! B2BSK_Helper::is_module_active( 'dynamic_rules' ) ) {
			?>
			<div class="rules-summary-widget notice notice-info">
				<p><?php esc_html_e( 'Dynamic Rules module is not active. Activate it to see pricing rules for this customer.', 'b2b-sales-kit' ); ?></p>
			</div>
			<?php
			return;
		}

		// Get rules that apply to this customer
		$rules_data = $this->get_customer_rules_summary( $context->get_id() );
		
		?>
		<div class="rules-summary-widget">
			<div class="rules-summary-header" id="rules-summary-toggle" role="button" tabindex="0" aria-expanded="false" data-context-type="customer" data-context-id="<?php echo esc_attr( $context->get_id() ); ?>">
				<div class="rules-summary-title">
					<h4>
						<span class="dashicons dashicons-admin-settings"></span>
						<?php esc_html_e( 'Dynamic Rules affecting this customer', 'b2b-sales-kit' ); ?>
					</h4>
				</div>
				<div class="rules-summary-stats">
					<div class="stat-item">
						<span class="stat-number"><?php echo esc_html( $rules_data['total_rules'] ); ?></span>
						<span class="stat-label"><?php esc_html_e( 'Active Rules', 'b2b-sales-kit' ); ?></span>
					</div>
					<div class="stat-item">
						<span class="stat-number"><?php echo esc_html( $rules_data['custom_prices'] ); ?></span>
						<span class="stat-label"><?php esc_html_e( 'Custom Prices', 'b2b-sales-kit' ); ?></span>
					</div>
					<?php if ( $rules_data['discount_rules'] > 0 ) : ?>
					<div class="stat-item">
						<span class="stat-number"><?php echo esc_html( $rules_data['discount_rules'] ); ?></span>
						<span class="stat-label"><?php esc_html_e( 'Discount Rules', 'b2b-sales-kit' ); ?></span>
					</div>
					<?php endif; ?>
				</div>
				<div class="rules-summary-expand">
					<span class="dashicons dashicons-arrow-down-alt2" id="rules-expand-icon"></span>
					<span class="expand-text"><?php esc_html_e( 'Click to expand rule details', 'b2b-sales-kit' ); ?></span>
				</div>
			</div>
			
			<div class="rules-summary-details" id="rules-summary-details" style="display: none;">
				<?php $this->render_customer_rules_management_section( $context->get_id(), $rules_data ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render group rules summary (reused from Groups Command Center).
	 *
	 * @param B2BSK_Pricing_Context $context Pricing context.
	 */
	private function render_group_rules_summary( $context ) {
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
		$context_type = $context->get_type();
		$context_id = $context->get_id();
		$rules_data = $this->get_group_rules_summary( 'b2c' === $context_type ? 'b2c' : $context->get_group_id() );
		
		?>
		<div class="rules-summary-widget">
			<div class="rules-summary-header" id="rules-summary-toggle" role="button" tabindex="0" aria-expanded="false" data-context-type="<?php echo esc_attr( $context_type ); ?>" data-context-id="<?php echo esc_attr( $context_id ); ?>">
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
					<?php $this->render_group_rules_management_section( 'b2c' === $context_type ? 'b2c' : $context->get_group_id(), $rules_data ); ?>
				</div>
			</div>
			<?php
	}

	/**
	 * Get group rules summary (extracted from Groups Command Center).
	 *
	 * @param string|int $group_id Group ID or 'b2c'.
	 * @return array Rules summary data.
	 */
	public function get_group_rules_summary( $group_id ) {
		$rules_data = array(
			'total_rules' => 0,
			'discount_rules' => 0,
			'requirement_rules' => 0,
			'shipping_rules' => 0,
			'rules' => array(),
		);

		$meta_query = array( 'relation' => 'OR' );

		if ( 'b2c' === $group_id ) {
			$meta_query[] = array(
				'key' => '_b2bsk_applies_to_who_type',
				'value' => array( 'all_registered', 'b2c_users', 'guest_users' ),
				'compare' => 'IN',
			);
		} else {
			$group_id = absint( $group_id );
			$meta_query[] = array(
				'key' => '_b2bsk_applies_to_who_type',
				'value' => array( 'all_registered', 'b2b_users' ),
				'compare' => 'IN',
			);
			$meta_query[] = array(
				'relation' => 'AND',
				array(
					'key' => '_b2bsk_applies_to_who_type',
					'value' => 'groups',
					'compare' => '=',
				),
				array(
					'key' => '_b2bsk_applies_to_who_ids',
					'value' => serialize( $group_id ),
					'compare' => 'LIKE',
				),
			);
		}

		$rules = get_posts( array(
			'post_type' => 'b2bsk_price_rule',
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'meta_query' => $meta_query,
			'orderby' => 'menu_order',
			'order' => 'DESC',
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
				'stackable' => ( 'yes' === $rule_stackable ),
				'priority' => $rule->menu_order,
				'status' => get_post_status( $rule->ID ),
				'edit_url' => admin_url( 'post.php?post=' . $rule->ID . '&action=edit' ),
			);

			$rules_data['total_rules']++;

			if ( in_array( $rule_type, array( 'discount_percentage', 'discount_amount', 'fixed_price', 'raise_price' ), true ) ) {
				$rules_data['discount_rules']++;
			} elseif ( in_array( $rule_type, array( 'min_order_qty', 'max_order_qty', 'min_order_value', 'max_order_value', 'required_multiple' ), true ) ) {
				$rules_data['requirement_rules']++;
			} elseif ( 'free_shipping' === $rule_type ) {
				$rules_data['shipping_rules']++;
			}
		}

		return $rules_data;
	}

	/**
	 * Get customer rules summary.
	 *
	 * @param int $customer_id Customer user ID.
	 * @return array Rules summary data.
	 */
	public function get_customer_rules_summary( $customer_id ) {
		$rules_data = array(
			'total_rules' => 0,
			'custom_prices' => 0,
			'discount_rules' => 0,
			'requirement_rules' => 0,
			'rules' => array()
		);

		// Count custom prices for this customer (user meta approach)
		global $wpdb;
		$custom_prices_count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->usermeta} 
			WHERE user_id = %d AND meta_key LIKE '_b2bsk_custom_price_%'",
			$customer_id
		) );
		
		$rules_data['custom_prices'] = (int) $custom_prices_count;

		// Get dynamic rules affecting this customer - focus on customer-specific rules
		$rules_query = new \WP_Query( array(
			'post_type' => 'b2bsk_price_rule',
			'post_status' => 'publish',
			'meta_query' => array(
				'relation' => 'OR',
				// Customer-specific rules (created for this user)
				array(
					'key' => '_b2bsk_rule_created_for_user',
					'value' => $customer_id,
					'compare' => '='
				),
				// Rules targeting this specific user
				array(
					'relation' => 'AND',
					array(
						'key' => '_b2bsk_applies_to_who_type',
						'value' => 'users',
						'compare' => '='
					),
					array(
						'key' => '_b2bsk_applies_to_user_id',
						'value' => $customer_id,
						'compare' => '='
					)
				),
				// Rules applying to all registered users
				array(
					'key' => '_b2bsk_applies_to_who_type',
					'value' => 'all_registered',
					'compare' => '='
				),
				// Rules applying to all B2B users (if this customer is B2B)
				array(
					'key' => '_b2bsk_applies_to_who_type', 
					'value' => 'b2b_users',
					'compare' => '='
				)
			),
			'fields' => 'ids',
			'nopaging' => true
		) );

		$rules_data['total_rules'] = $rules_query->found_posts;
		
		// Categorize rules by type and collect data
		foreach ( $rules_query->posts as $rule_id ) {
			$rule_type = get_post_meta( $rule_id, '_b2bsk_rule_type', true );
			$created_via = get_post_meta( $rule_id, '_b2bsk_rule_created_via', true );
			
			// Count fixed price rules created via quickorder as custom prices
			if ( 'fixed_price' === $rule_type && 'quickorder' === $created_via ) {
				$rules_data['custom_prices']++;
			}
			
			// Categorize by rule type
			if ( strpos( $rule_type, 'discount' ) !== false ) {
				$rules_data['discount_rules']++;
			} elseif ( strpos( $rule_type, 'requirement' ) !== false ) {
				$rules_data['requirement_rules']++;
			}
			
			$rules_data['rules'][] = array(
				'id' => $rule_id,
				'title' => get_the_title( $rule_id ),
				'type' => $rule_type,
				'status' => get_post_status( $rule_id ),
				'created_via' => $created_via,
				'edit_url' => admin_url( 'post.php?post=' . $rule_id . '&action=edit' )
			);
		}

		return $rules_data;
	}

	/**
	 * Render customer rules management section.
	 *
	 * @param int   $customer_id Customer user ID.
	 * @param array $rules_data  Rules summary data.
	 */
	public function render_customer_rules_management_section( $customer_id, $rules_data ) {
		?>
		<div class="rules-management-section">
			<?php if ( $rules_data['total_rules'] > 0 ) : ?>
				<div class="rules-list">
					<h5><?php esc_html_e( 'Active Rules:', 'b2b-sales-kit' ); ?></h5>
					<ul class="rules-items">
						<?php foreach ( $rules_data['rules'] as $rule ) : ?>
							<li class="rule-item">
								<span class="rule-title">
									<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $rule['id'] . '&action=edit' ) ); ?>" target="_blank">
										<?php echo esc_html( $rule['title'] ); ?>
									</a>
								</span>
								<span class="rule-type badge"><?php echo esc_html( ucwords( str_replace( '_', ' ', $rule['type'] ) ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
			
			<?php if ( $rules_data['custom_prices'] > 0 ) : ?>
				<div class="custom-prices-info">
					<h5><?php esc_html_e( 'Custom Pricing:', 'b2b-sales-kit' ); ?></h5>
					<p><?php printf( esc_html__( 'This customer has %d custom prices set.', 'b2b-sales-kit' ), $rules_data['custom_prices'] ); ?></p>
				</div>
			<?php endif; ?>
			
			<div class="rules-actions">
				<?php if ( $rules_data['total_rules'] > 0 ) : ?>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=b2bsk_price_rule&filter_customer_rules=customer_specific&meta_key=_b2bsk_rule_created_for_user&meta_value=' . $customer_id ) ); ?>" 
					   class="button button-secondary" target="_blank">
						<?php esc_html_e( 'View All Rules', 'b2b-sales-kit' ); ?>
					</a>
				<?php endif; ?>
				
				<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=b2bsk_price_rule&customer_id=' . $customer_id ) ); ?>" 
				   class="button button-primary" target="_blank">
					<?php esc_html_e( 'Create New Rule', 'b2b-sales-kit' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Get stock status label.
	 *
	 * @param WC_Product $product Product object.
	 * @return string Stock status label.
	 */
	public function get_stock_status_label( $product ) {
		$stock_status = $product->get_stock_status();
		
		switch ( $stock_status ) {
			case 'instock':
				return __( 'In Stock', 'b2b-sales-kit' );
			case 'outofstock':
				return __( 'Out of Stock', 'b2b-sales-kit' );
			case 'onbackorder':
				return __( 'On Backorder', 'b2b-sales-kit' );
				default:
					return __( 'Unknown', 'b2b-sales-kit' );
			}
		}

		/**
		 * Render group/b2c rules management section.
	 *
	 * @param string|int $group_id    Group ID or 'b2c'.
	 * @param array      $rules_data  Rules summary data.
	 */
	public function render_group_rules_management_section( $group_id, $rules_data ) {
		if ( empty( $rules_data['rules'] ) ) {
			?>
			<div class="rules-empty-state">
				<p><?php esc_html_e( 'No dynamic rules are currently affecting this context.', 'b2b-sales-kit' ); ?></p>
				<p>
					<a href="<?php echo esc_url( add_query_arg( array( 'post_type' => 'b2bsk_price_rule' ), admin_url( 'post-new.php' ) ) ); ?>" class="button button-primary" target="_blank">
						<?php esc_html_e( 'Create First Rule', 'b2b-sales-kit' ); ?>
					</a>
				</p>
			</div>
			<?php
			return;
		}

		$rule_type_labels = array(
			'discount_percentage' => __( '% Discount', 'b2b-sales-kit' ),
			'discount_amount' => __( 'Fixed Discount', 'b2b-sales-kit' ),
			'fixed_price' => __( 'Fixed Price', 'b2b-sales-kit' ),
			'raise_price' => __( 'Price Increase', 'b2b-sales-kit' ),
			'min_order_qty' => __( 'Min Quantity', 'b2b-sales-kit' ),
			'max_order_qty' => __( 'Max Quantity', 'b2b-sales-kit' ),
			'min_order_value' => __( 'Min Order Value', 'b2b-sales-kit' ),
			'max_order_value' => __( 'Max Order Value', 'b2b-sales-kit' ),
			'required_multiple' => __( 'Required Multiple', 'b2b-sales-kit' ),
			'free_shipping' => __( 'Free Shipping', 'b2b-sales-kit' ),
			'cart_discount_percentage' => __( 'Cart % Discount', 'b2b-sales-kit' ),
			'cart_discount_amount' => __( 'Cart Fixed Discount', 'b2b-sales-kit' ),
		);
		?>
		<div class="rules-management-section">
			<div class="rules-list">
				<h5><?php esc_html_e( 'Active Rules:', 'b2b-sales-kit' ); ?></h5>
				<ul class="rules-items">
					<?php foreach ( $rules_data['rules'] as $rule ) : ?>
					<li class="rule-item">
						<span class="rule-title">
							<a href="<?php echo esc_url( $rule['edit_url'] ); ?>" target="_blank">
								<?php echo esc_html( $rule['title'] ); ?>
							</a>
						</span>
						<span class="rule-type badge">
							<?php echo esc_html( $rule_type_labels[ $rule['type'] ] ?? ucwords( str_replace( '_', ' ', $rule['type'] ) ) ); ?>
						</span>
					</li>
					<?php endforeach; ?>
				</ul>
			</div>
			<div class="rules-actions">
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=b2bsk_price_rule' ) ); ?>" class="button button-secondary" target="_blank">
					<?php esc_html_e( 'View All Rules', 'b2b-sales-kit' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=b2bsk_price_rule' ) ); ?>" class="button button-primary" target="_blank">
					<?php esc_html_e( 'Create New Rule', 'b2b-sales-kit' ); ?>
				</a>
			</div>
		</div>
		<?php
		}

	/**
	 * Generate meaningful adjustment text for pricing steps.
	 *
	 * @param array $step The pricing step data.
	 * @param float $old_price The price before this step.
	 * @param float $new_price The price after this step.
	 * @return string The adjustment text.
	 */
	private function generate_adjustment_text( $step, $old_price, $new_price ) {
		$rule_type = isset( $step['rule_type'] ) ? $step['rule_type'] : '';
		$note = isset( $step['note'] ) ? $step['note'] : '';
		
		// Manual group prices
		if ( $rule_type === 'manual_group_price' ) {
			return sprintf( __( 'Set to %s', 'b2b-sales-kit' ), wc_price( $new_price ) );
		}
		
		// Dynamic rules - extract percentage or amount from note
		if ( strpos( $note, '%' ) !== false ) {
			// Extract percentage from note like "-25% applied."
			if ( preg_match( '/(\d+(?:\.\d+)?)%/', $note, $matches ) ) {
				return '-' . $matches[1] . '%';
			}
		}
		
		// Amount-based discounts
		if ( $rule_type === 'discount_amount' || strpos( $note, 'discount applied' ) !== false ) {
			$discount = $old_price - $new_price;
			if ( $discount > 0 ) {
				return '-' . wc_price( $discount );
			}
		}
		
		// Fixed price rules
		if ( $rule_type === 'fixed_price' ) {
			return sprintf( __( 'Fixed at %s', 'b2b-sales-kit' ), wc_price( $new_price ) );
		}
		
		// Price increases
		if ( $new_price > $old_price ) {
			$increase = $new_price - $old_price;
			return '+' . wc_price( $increase );
		}
		
		// General price decreases
		if ( $new_price < $old_price ) {
			$decrease = $old_price - $new_price;
			return '-' . wc_price( $decrease );
		}
		
		// Fallback to price difference
		return wc_price( abs( $new_price - $old_price ) );
	}
}

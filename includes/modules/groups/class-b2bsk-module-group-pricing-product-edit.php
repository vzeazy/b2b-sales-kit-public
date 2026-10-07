<?php
/**
 * Group-Based Pricing on Product Edit Screen
 *
 * Adds group pricing fields to WooCommerce product edit screen.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Groups
 */

namespace B2BSalesKit\Modules\Groups;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Group-Based Pricing Product Edit Class
 */
class B2BSK_Module_Group_Pricing_Product_Edit {

	/**
	 * Initialize the module.
	 */
	public function init() {
		// Only initialize if groups module is active
		if ( ! $this->check_groups_module_active() ) {
			return;
		}

		// Add Group Pricing tab to product data.
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_pricing_tab' ) );
		
		// Add panel content for the pricing tab.
		add_action( 'woocommerce_product_data_panels', array( $this, 'add_pricing_panel' ) );
		
		// Add variation pricing fields.
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'add_variation_pricing_fields' ), 10, 3 );
		
		// Save product meta.
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_pricing_meta' ) );
		
		// Save variation meta.
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation_pricing_meta' ), 10, 2 );

		/*
		 * Frontend price filters removed (1.16+).
		 * Storefront pricing is owned by Dynamic Rules / B2BSK_Price_Resolver,
		 * which already resolves native group meta keys. This class remains the
		 * admin product-edit UI + meta writer only, preventing double application
		 * and duplicate meta reads on every get_price() call.
		 *
		 * Fallback: if dynamic_rules module is inactive, register lightweight filters.
		 */
		if ( ! $this->is_dynamic_rules_active() ) {
			add_filter( 'woocommerce_product_get_price', array( $this, 'apply_group_pricing' ), 5, 2 );
			add_filter( 'woocommerce_product_get_regular_price', array( $this, 'apply_group_regular_pricing' ), 5, 2 );
			add_filter( 'woocommerce_product_get_sale_price', array( $this, 'apply_group_sale_pricing' ), 5, 2 );
			add_filter( 'woocommerce_product_variation_get_price', array( $this, 'apply_group_pricing' ), 5, 2 );
			add_filter( 'woocommerce_product_variation_get_regular_price', array( $this, 'apply_group_regular_pricing' ), 5, 2 );
			add_filter( 'woocommerce_product_variation_get_sale_price', array( $this, 'apply_group_sale_pricing' ), 5, 2 );
		}

		// Bust variable product price hash when group meta changes.
		add_filter( 'woocommerce_get_variation_prices_hash', array( $this, 'filter_variation_prices_hash' ), 10, 3 );

		// Enqueue admin scripts.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
	}

	/**
	 * Add Group Pricing tab to product data.
	 *
	 * @param array $tabs Existing tabs.
	 * @return array Modified tabs.
	 */
	public function add_pricing_tab( $tabs ) {
		$tabs['b2bsk_pricing'] = array(
			'label'    => __( 'Group Pricing', 'b2b-sales-kit' ),
			'target'   => 'b2bsk_product_pricing_panel',
			'class'    => array(),
			'priority' => 25,
		);

		return $tabs;
	}

	/**
	 * Add pricing panel content.
	 */
	public function add_pricing_panel() {
		global $post;

		$product_id = $post->ID;

		// Check if groups module is active
		if ( ! $this->check_groups_module_active() ) {
			echo '<div class="notice notice-error"><p>' . 
				esc_html__( 'Groups module must be active to manage group pricing.', 'b2b-sales-kit' ) . 
				'</p></div>';
			return;
		}

		// Get all groups.
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );

		// Get current meta values.
		$show_pricing_table = get_post_meta( $product_id, '_b2bsk_show_pricing_table', true );
		$show_information_table = get_post_meta( $product_id, '_b2bsk_show_information_table', true );
		$tiered_sum_up_variations = get_post_meta( $product_id, '_b2bsk_tiered_sum_up_variations', true );
		$b2c_tiered = get_post_meta( $product_id, '_b2bsk_b2c_tiered', true );
		if ( ! is_array( $b2c_tiered ) ) {
			$b2c_tiered = array();
		}

		?>
		<div id="b2bsk_product_pricing_panel" class="panel woocommerce_options_panel">
			<?php wp_nonce_field( 'b2bsk_product_pricing', 'b2bsk_product_pricing_nonce' ); ?>
			<div class="options_group">
				<h3><?php esc_html_e( 'Group-Specific Pricing', 'b2b-sales-kit' ); ?></h3>
				
				<?php foreach ( $groups as $group ) : ?>
					<?php
					$group_id = $group->ID;
					$group_name = $group->post_title;
					$regular_price = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
					$sale_price = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );
					$tiered_prices = get_post_meta( $product_id, '_b2bsk_group_tiered_' . $group_id, true );
					if ( ! is_array( $tiered_prices ) ) {
						$tiered_prices = array();
					}
					// Quantity variables moved to Product Quantity Rules module
					?>
					<div class="b2bsk-group-pricing-section" data-group-id="<?php echo esc_attr( $group_id ); ?>">
						<h4><?php echo esc_html( $group_name ); ?></h4>
						
						<div class="b2bsk-group-content">
							<div class="b2bsk-pricing-row">
							<?php
							woocommerce_wp_text_input( array(
								'id'          => '_b2bsk_group_price_regular_' . $group_id,
								'label'       => __( 'Regular Price', 'b2b-sales-kit' ) . ' (' . get_woocommerce_currency_symbol() . ')',
								'placeholder' => __( 'e.g., 19.99', 'b2b-sales-kit' ),
								'value'       => $regular_price,
								'type'        => 'number',
								'desc_tip'    => true,
								'description' => __( 'Set a special regular price for this customer group', 'b2b-sales-kit' ),
								'custom_attributes' => array(
									'step' => '0.01',
									'min'  => '0',
								),
							) );

							woocommerce_wp_text_input( array(
								'id'          => '_b2bsk_group_price_sale_' . $group_id,
								'label'       => __( 'Sale Price', 'b2b-sales-kit' ) . ' (' . get_woocommerce_currency_symbol() . ')',
								'placeholder' => __( 'e.g., 15.99', 'b2b-sales-kit' ),
								'value'       => $sale_price,
								'type'        => 'number',
								'desc_tip'    => true,
								'description' => __( 'Set a special sale price for this customer group', 'b2b-sales-kit' ),
								'custom_attributes' => array(
									'step' => '0.01',
									'min'  => '0',
								),
							) );
							?>
						</div>

						<div class="b2bsk-tiered-pricing-section">
							<label><?php esc_html_e( 'Tiered Prices', 'b2b-sales-kit' ); ?></label>
							<div class="b2bsk-tiered-prices" data-group-id="<?php echo esc_attr( $group_id ); ?>">
								<?php foreach ( $tiered_prices as $index => $tier ) : ?>
									<div class="b2bsk-tier-row">
										<input type="number" name="_b2bsk_group_tiered_<?php echo esc_attr( $group_id ); ?>[<?php echo esc_attr( $index ); ?>][qty]" value="<?php echo esc_attr( $tier['qty'] ); ?>" placeholder="<?php esc_attr_e( 'Min qty (e.g., 10)', 'b2b-sales-kit' ); ?>" min="1" step="1" />
										<input type="number" name="_b2bsk_group_tiered_<?php echo esc_attr( $group_id ); ?>[<?php echo esc_attr( $index ); ?>][price]" value="<?php echo esc_attr( $tier['price'] ); ?>" placeholder="<?php esc_attr_e( 'Price per unit', 'b2b-sales-kit' ); ?>" step="0.01" min="0" />
										<button type="button" class="button remove-tier" title="<?php esc_attr_e( 'Remove this pricing tier', 'b2b-sales-kit' ); ?>"><?php esc_html_e( '×', 'b2b-sales-kit' ); ?></button>
									</div>
								<?php endforeach; ?>
							</div>
							<button type="button" class="button add-tier" data-group-id="<?php echo esc_attr( $group_id ); ?>"><?php esc_html_e( 'Add Tier', 'b2b-sales-kit' ); ?></button>
						</div>

						<!-- Quantity rules moved to dedicated Quantity Rules module -->
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="options_group">
				<h3><?php esc_html_e( 'B2C (Non-B2B) Pricing', 'b2b-sales-kit' ); ?></h3>
				
				<div class="b2bsk-tiered-pricing-section">
					<label><?php esc_html_e( 'B2C Tiered Prices', 'b2b-sales-kit' ); ?></label>
					<!-- Hidden field to ensure B2C section is always processed -->
					<input type="hidden" name="_b2bsk_b2c_tiered_exists" value="1" />
					<div class="b2bsk-tiered-prices" data-group-id="b2c">
						<?php foreach ( $b2c_tiered as $index => $tier ) : ?>
							<div class="b2bsk-tier-row">
								<input type="number" name="_b2bsk_b2c_tiered[<?php echo esc_attr( $index ); ?>][qty]" value="<?php echo esc_attr( $tier['qty'] ); ?>" placeholder="<?php esc_attr_e( 'Min qty (e.g., 10)', 'b2b-sales-kit' ); ?>" min="1" step="1" />
								<input type="number" name="_b2bsk_b2c_tiered[<?php echo esc_attr( $index ); ?>][price]" value="<?php echo esc_attr( $tier['price'] ); ?>" placeholder="<?php esc_attr_e( 'Price per unit', 'b2b-sales-kit' ); ?>" step="0.01" min="0" />
								<button type="button" class="button remove-tier" title="<?php esc_attr_e( 'Remove this pricing tier', 'b2b-sales-kit' ); ?>"><?php esc_html_e( '×', 'b2b-sales-kit' ); ?></button>
							</div>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button add-tier" data-group-id="b2c"><?php esc_html_e( 'Add B2C Tier', 'b2b-sales-kit' ); ?></button>
				</div>
			</div>

			<div class="options_group">
				<h3><?php esc_html_e( 'Display Options', 'b2b-sales-kit' ); ?></h3>
				
				<?php
				woocommerce_wp_checkbox( array(
					'id'          => '_b2bsk_show_pricing_table',
					'label'       => __( 'Show Tiered Pricing Table', 'b2b-sales-kit' ),
					'description' => __( 'Display quantity discount table on product page.', 'b2b-sales-kit' ),
					'value'       => $show_pricing_table,
				) );

				woocommerce_wp_checkbox( array(
					'id'          => '_b2bsk_show_information_table',
					'label'       => __( 'Show Custom Information Table', 'b2b-sales-kit' ),
					'description' => __( 'Display custom information table based on dynamic rules.', 'b2b-sales-kit' ),
					'value'       => $show_information_table,
				) );

				woocommerce_wp_checkbox( array(
					'id'          => '_b2bsk_tiered_sum_up_variations',
					'label'       => __( 'Sum Up Variations for Tiered Pricing', 'b2b-sales-kit' ),
					'description' => __( 'For variable products, sum quantities of all variations for tiered pricing calculation.', 'b2b-sales-kit' ),
					'value'       => $tiered_sum_up_variations,
				) );
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Add variation pricing fields.
	 *
	 * @param int     $loop           Loop index.
	 * @param array   $variation_data Variation data.
	 * @param \WP_Post $variation      Variation post object.
	 */
	public function add_variation_pricing_fields( $loop, $variation_data, $variation ) {
		$variation_id = $variation->ID;

		// Get all groups.
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );

		echo '<div class="b2bsk-variation-pricing">';
		echo '<h4>' . esc_html__( 'Group Pricing', 'b2b-sales-kit' ) . '</h4>';

		foreach ( $groups as $group ) {
			$group_id = $group->ID;
			$group_name = $group->post_title;
			
			// Regular price with fallback
			$regular_price = get_post_meta( $variation_id, '_b2bsk_variation_group_price_regular_' . $group_id, true );
			if ( '' === $regular_price ) {
				$regular_price = get_post_meta( $variation_id, '_b2bsk_group_price_regular_' . $group_id, true );
			}
			
			// Sale price with fallback
			$sale_price = get_post_meta( $variation_id, '_b2bsk_variation_group_price_sale_' . $group_id, true );
			if ( '' === $sale_price ) {
				$sale_price = get_post_meta( $variation_id, '_b2bsk_group_price_sale_' . $group_id, true );
			}

			$tiered_prices = get_post_meta( $variation_id, '_b2bsk_variation_group_tiered_' . $group_id, true );
			if ( ! is_array( $tiered_prices ) ) {
				$tiered_prices = array();
			}

			echo '<div class="b2bsk-variation-group-pricing">';
			echo '<h5>' . esc_html( $group_name ) . '</h5>';

			woocommerce_wp_text_input( array(
				'id'            => '_b2bsk_variation_group_price_regular_' . $group_id . '[' . $loop . ']',
				'name'          => '_b2bsk_variation_group_price_regular_' . $group_id . '[' . $loop . ']',
				'label'         => __( 'Regular Price', 'b2b-sales-kit' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'placeholder'   => __( 'Regular price', 'b2b-sales-kit' ),
				'value'         => $regular_price,
				'type'          => 'number',
				'wrapper_class' => 'form-row form-row-first',
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
			) );

			woocommerce_wp_text_input( array(
				'id'            => '_b2bsk_variation_group_price_sale_' . $group_id . '[' . $loop . ']',
				'name'          => '_b2bsk_variation_group_price_sale_' . $group_id . '[' . $loop . ']',
				'label'         => __( 'Sale Price', 'b2b-sales-kit' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'placeholder'   => __( 'Sale price', 'b2b-sales-kit' ),
				'value'         => $sale_price,
				'type'          => 'number',
				'wrapper_class' => 'form-row form-row-last',
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
			) );

			// Add tiered pricing section.
			echo '<div class="b2bsk-variation-tiered-pricing-section">';
			echo '<label>' . esc_html__( 'Tiered Prices', 'b2b-sales-kit' ) . '</label>';
			echo '<div class="b2bsk-variation-tiered-prices" data-group-id="' . esc_attr( $group_id ) . '" data-loop="' . esc_attr( $loop ) . '">';
			
			foreach ( $tiered_prices as $index => $tier ) {
				echo '<div class="b2bsk-tier-row">';
				echo '<input type="number" name="_b2bsk_variation_group_tiered_' . esc_attr( $group_id ) . '[' . esc_attr( $loop ) . '][' . esc_attr( $index ) . '][qty]" value="' . esc_attr( $tier['qty'] ) . '" placeholder="' . esc_attr__( 'Min qty (e.g., 10)', 'b2b-sales-kit' ) . '" min="1" step="1" />';
				echo '<input type="number" name="_b2bsk_variation_group_tiered_' . esc_attr( $group_id ) . '[' . esc_attr( $loop ) . '][' . esc_attr( $index ) . '][price]" value="' . esc_attr( $tier['price'] ) . '" placeholder="' . esc_attr__( 'Price per unit', 'b2b-sales-kit' ) . '" step="0.01" min="0" />';
				echo '<button type="button" class="button remove-variation-tier" title="' . esc_attr__( 'Remove this pricing tier', 'b2b-sales-kit' ) . '">' . esc_html__( '×', 'b2b-sales-kit' ) . '</button>';
				echo '</div>';
			}
			
			echo '</div>';
			echo '<button type="button" class="button add-variation-tier" data-group-id="' . esc_attr( $group_id ) . '" data-loop="' . esc_attr( $loop ) . '">' . esc_html__( 'Add Tier', 'b2b-sales-kit' ) . '</button>';
			echo '</div>';

			echo '</div>';
		}

		echo '</div>';
	}

	/**
	 * Save product pricing meta.
	 *
	 * @param int $post_id Product ID.
	 */
	public function save_product_pricing_meta( $post_id ) {
		// Debug logging
		// Check nonce for security
		if ( ! isset( $_POST['b2bsk_product_pricing_nonce'] ) || 
		     ! wp_verify_nonce( $_POST['b2bsk_product_pricing_nonce'], 'b2bsk_product_pricing' ) ) {
			return;
		}

		// Check user permissions
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Avoid infinite loops during autosave
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			// Log all B2C related POST data
			$b2c_keys = array_filter( array_keys( $_POST ), function( $key ) {
				return strpos( $key, 'b2c' ) !== false;
			});
			if ( ! empty( $b2c_keys ) ) {
				foreach ( $b2c_keys as $key ) {
				}
			} else {
			}
		}

		// Get all groups.
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		) );

		// Save group pricing.
		foreach ( $groups as $group_id ) {
			// Regular price.
			$regular_price_key = '_b2bsk_group_price_regular_' . $group_id;
			if ( isset( $_POST[ $regular_price_key ] ) ) {
				$regular_price = sanitize_text_field( $_POST[ $regular_price_key ] );
				if ( $regular_price !== '' ) {
					update_post_meta( $post_id, $regular_price_key, $regular_price );
				} else {
					delete_post_meta( $post_id, $regular_price_key );
				}
			}

			// Sale price.
			$sale_price_key = '_b2bsk_group_price_sale_' . $group_id;
			if ( isset( $_POST[ $sale_price_key ] ) ) {
				$sale_price = sanitize_text_field( $_POST[ $sale_price_key ] );
				if ( $sale_price !== '' ) {
					update_post_meta( $post_id, $sale_price_key, $sale_price );
				} else {
					delete_post_meta( $post_id, $sale_price_key );
				}
			}

			// Tiered pricing.
			$tiered_key = '_b2bsk_group_tiered_' . $group_id;
			if ( isset( $_POST[ $tiered_key ] ) && is_array( $_POST[ $tiered_key ] ) ) {
				$tiered_data = array();
				foreach ( $_POST[ $tiered_key ] as $tier ) {
					if ( isset( $tier['qty'], $tier['price'] ) && $tier['qty'] && $tier['price'] !== '' ) {
						$tiered_data[] = array(
							'qty'   => absint( $tier['qty'] ),
							'price' => B2BSK_Helper::tofloat( $tier['price'] ),
						);
					}
				}
				if ( ! empty( $tiered_data ) ) {
					update_post_meta( $post_id, $tiered_key, $tiered_data );
				} else {
					delete_post_meta( $post_id, $tiered_key );
					if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
						error_log( 'B2B Sales Kit: Deleted tiered pricing for group ' . $group_id . ' (no valid data)' );
					}
				}
			} else {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( 'B2B Sales Kit: No tiered pricing data found for group ' . $group_id );
				}
			}

			// Quantity rules save logic moved to Product Quantity Rules module
		}

		// Save B2C tiered pricing.
		// Only process if the hidden field exists (ensures we're on the right form)
		if ( isset( $_POST['_b2bsk_b2c_tiered_exists'] ) ) {
			$b2c_tiered = array();
			if ( isset( $_POST['_b2bsk_b2c_tiered'] ) && is_array( $_POST['_b2bsk_b2c_tiered'] ) ) {
				foreach ( $_POST['_b2bsk_b2c_tiered'] as $tier ) {
					if ( isset( $tier['qty'], $tier['price'] ) && $tier['qty'] && $tier['price'] !== '' ) {
						$b2c_tiered[] = array(
							'qty'   => absint( $tier['qty'] ),
							'price' => B2BSK_Helper::tofloat( $tier['price'] ),
						);
					}
				}
			} else {
			}
			
			// Save or delete B2C tiered pricing based on whether we have valid data
			if ( ! empty( $b2c_tiered ) ) {
				update_post_meta( $post_id, '_b2bsk_b2c_tiered', $b2c_tiered );
			} else {
				delete_post_meta( $post_id, '_b2bsk_b2c_tiered' );
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( 'B2B Sales Kit: Deleted B2C tiered pricing (no valid data or all tiers removed)' );
				}
			}
		} else {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: B2C tiered pricing section not found (hidden field missing)' );
			}
		}

		// Save display options.
		$checkboxes = array(
			'_b2bsk_show_pricing_table',
			'_b2bsk_show_information_table',
			'_b2bsk_tiered_sum_up_variations',
		);

		foreach ( $checkboxes as $checkbox ) {
			$value = isset( $_POST[ $checkbox ] ) ? 'yes' : 'no';
			update_post_meta( $post_id, $checkbox, $value );
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Saved display option ' . $checkbox . ' = ' . $value );
			}
		}

		// Clear pricing cache.
		B2BSK_Helper::clear_plugin_transients();
	}

	/**
	 * Save variation pricing meta.
	 *
	 * @param int $variation_id Variation ID.
	 * @param int $loop         Loop index.
	 */
	public function save_variation_pricing_meta( $variation_id, $loop ) {
		// Get all groups.
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		) );

		foreach ( $groups as $group_id ) {
			// Regular price.
			$regular_price_key = '_b2bsk_variation_group_price_regular_' . $group_id;
			if ( isset( $_POST[ $regular_price_key ][ $loop ] ) ) {
				$regular_price = sanitize_text_field( $_POST[ $regular_price_key ][ $loop ] );
				if ( $regular_price !== '' ) {
					update_post_meta( $variation_id, '_b2bsk_variation_group_price_regular_' . $group_id, $regular_price );
				} else {
					delete_post_meta( $variation_id, '_b2bsk_variation_group_price_regular_' . $group_id );
				}
			}

			// Sale price.
			$sale_price_key = '_b2bsk_variation_group_price_sale_' . $group_id;
			if ( isset( $_POST[ $sale_price_key ][ $loop ] ) ) {
				$sale_price = sanitize_text_field( $_POST[ $sale_price_key ][ $loop ] );
				if ( $sale_price !== '' ) {
					update_post_meta( $variation_id, '_b2bsk_variation_group_price_sale_' . $group_id, $sale_price );
				} else {
					delete_post_meta( $variation_id, '_b2bsk_variation_group_price_sale_' . $group_id );
				}
			}

			// Tiered pricing.
			$tiered_key = '_b2bsk_variation_group_tiered_' . $group_id;
			if ( isset( $_POST[ $tiered_key ][ $loop ] ) && is_array( $_POST[ $tiered_key ][ $loop ] ) ) {
				$tiered_data = array();
				foreach ( $_POST[ $tiered_key ][ $loop ] as $tier ) {
					if ( isset( $tier['qty'], $tier['price'] ) && $tier['qty'] && $tier['price'] !== '' ) {
						$tiered_data[] = array(
							'qty'   => absint( $tier['qty'] ),
							'price' => B2BSK_Helper::tofloat( $tier['price'] ),
						);
					}
				}
				if ( ! empty( $tiered_data ) ) {
					update_post_meta( $variation_id, '_b2bsk_variation_group_tiered_' . $group_id, $tiered_data );
				} else {
					delete_post_meta( $variation_id, '_b2bsk_variation_group_tiered_' . $group_id );
				}
			}
		}
	}

	/**
	 * Apply group pricing to product price.
	 *
	 * @param float       $price   Current price.
	 * @param \WC_Product $product Product object.
	 * @return float Modified price.
	 */
	public function apply_group_pricing( $price, $product ) {
		if ( ! $this->should_apply_group_pricing() ) {
			return $price;
		}

		$user_id = get_current_user_id();
		$group_id = B2BSK_Helper::get_user_group( $user_id );

		if ( ! $group_id ) {
			return $price;
		}

		$product_id = $product->get_id();
		
		// Check if this is a variation.
		if ( $product->is_type( 'variation' ) ) {
			$group_price = get_post_meta( $product_id, '_b2bsk_variation_group_price_regular_' . $group_id, true );
			// Fallback to generic key
			if ( '' === $group_price || ! is_numeric( $group_price ) ) {
				$group_price = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
			}
		} else {
			$group_price = get_post_meta( $product_id, '_b2bsk_group_price_regular_' . $group_id, true );
		}

		if ( $group_price && is_numeric( $group_price ) ) {
			return (float) $group_price;
		}

		return $price;
	}

	/**
	 * Apply group regular pricing.
	 *
	 * @param float       $price   Current price.
	 * @param \WC_Product $product Product object.
	 * @return float Modified price.
	 */
	public function apply_group_regular_pricing( $price, $product ) {
		return $this->apply_group_pricing( $price, $product );
	}

	/**
	 * Apply group sale pricing.
	 *
	 * @param float       $price   Current price.
	 * @param \WC_Product $product Product object.
	 * @return float Modified price.
	 */
	public function apply_group_sale_pricing( $price, $product ) {
		if ( ! $this->should_apply_group_pricing() ) {
			return $price;
		}

		$user_id = get_current_user_id();
		$group_id = B2BSK_Helper::get_user_group( $user_id );

		if ( ! $group_id ) {
			return $price;
		}

		$product_id = $product->get_id();
		
		// Check if this is a variation.
		if ( $product->is_type( 'variation' ) ) {
			$sale_price = get_post_meta( $product_id, '_b2bsk_variation_group_price_sale_' . $group_id, true );
			// Fallback to generic key
			if ( '' === $sale_price || ! is_numeric( $sale_price ) ) {
				$sale_price = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );
			}
		} else {
			$sale_price = get_post_meta( $product_id, '_b2bsk_group_price_sale_' . $group_id, true );
		}

		if ( $sale_price && is_numeric( $sale_price ) ) {
			return (float) $sale_price;
		}

		return $price;
	}

	/**
	 * Check if group pricing should be applied.
	 *
	 * @return bool True if group pricing should be applied.
	 */
	private function should_apply_group_pricing() {
		// Don't apply in admin.
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}

		// Don't apply if user is not logged in.
		if ( ! is_user_logged_in() ) {
			return false;
		}

		return true;
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_scripts( $hook ) {
		global $post_type;

		if ( 'product' !== $post_type ) {
			return;
		}

		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ) ) ) {
			return;
		}

		// Enqueue CSS
		wp_enqueue_style(
			'b2bsk-group-pricing-admin',
			plugin_dir_url( __FILE__ ) . 'assets/group-pricing-admin.css',
			array(),
			'1.0.0'
		);

		// Enqueue JS
		wp_enqueue_script(
			'b2bsk-group-pricing-admin',
			plugin_dir_url( __FILE__ ) . 'assets/group-pricing-admin.js',
			array( 'jquery' ),
			'1.0.0',
			true
		);

		// Localize script for AJAX and translations
		wp_localize_script(
			'b2bsk-group-pricing-admin',
			'b2bsk_group_pricing',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_group_pricing' ),
				'currency_symbol' => get_woocommerce_currency_symbol(),
				'strings'  => array(
					'confirm_remove' => __( 'Are you sure you want to remove this tier?', 'b2b-sales-kit' ),
					'unsaved_changes' => __( 'You have unsaved changes to the group pricing.', 'b2b-sales-kit' ),
				),
			)
		);

		wp_enqueue_style(
			'b2bsk-group-pricing-admin',
			plugin_dir_url( __FILE__ ) . 'assets/group-pricing-admin.css',
			array(),
			'1.0.0'
		);
	}

	/**
	 * Check if groups module is active.
	 *
	 * @return bool True if groups module is active, false otherwise.
	 */
	private function check_groups_module_active() {
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			return false;
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			return false;
		}

		return $module_manager->is_module_active( 'groups' );
	}

	/**
	 * Whether Dynamic Rules module owns storefront pricing.
	 *
	 * @return bool
	 */
	private function is_dynamic_rules_active() {
		if ( ! function_exists( 'b2bsk' ) || ! b2bsk()->get_core() ) {
			return false;
		}
		$module_manager = b2bsk()->get_core()->get_module_manager();
		return $module_manager && $module_manager->is_module_active( 'dynamic_rules' );
	}

	/**
	 * Include group context in variation prices hash so WC recalculates ranges.
	 *
	 * @param array       $price_hash Hash fragments.
	 * @param \WC_Product $product    Variable product.
	 * @param bool        $for_display Display flag.
	 * @return array
	 */
	public function filter_variation_prices_hash( $price_hash, $product, $for_display ) {
		$user_id  = get_current_user_id();
		$group_id = $user_id ? B2BSK_Helper::get_user_group( $user_id ) : 'guest';
		$price_hash[] = 'b2bsk_group_' . (string) $group_id;
		return $price_hash;
	}
}
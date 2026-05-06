<?php
/**
 * Dynamic Rules Admin
 *
 * Handles admin functionality for dynamic pricing rules.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/DynamicRules/Admin
 */

namespace B2BSalesKit\Modules\DynamicRules;

/**
 * Dynamic Rules Admin Class
 */
class B2BSK_Dynamic_Rules_Admin {

	/**
	 * Initialize admin hooks.
	 */
	public function init() {
		// Debug logging to confirm admin class is loading
		// if ( WP_DEBUG && WP_DEBUG_LOG ) {
		//	error_log( 'B2B Sales Kit: Dynamic Rules Admin init() called. is_admin: ' . ( is_admin() ? 'yes' : 'no' ) . ', wp_doing_ajax: ' . ( wp_doing_ajax() ? 'yes' : 'no' ) );
		// }
		// Add metaboxes.
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		
		// Save post data.
		add_action( 'save_post_b2bsk_price_rule', array( $this, 'save_rule_meta' ), 10, 2 );
		
		// Customize admin columns.
		add_filter( 'manage_b2bsk_price_rule_posts_columns', array( $this, 'admin_columns' ) );
		add_action( 'manage_b2bsk_price_rule_posts_custom_column', array( $this, 'admin_column_content' ), 10, 2 );
		
		// Make columns sortable.
		add_filter( 'manage_edit-b2bsk_price_rule_sortable_columns', array( $this, 'sortable_columns' ) );
		
		// Enqueue admin scripts.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

		// Add contextual help tabs
		add_action( 'current_screen', array( $this, 'add_contextual_help' ) );

		// AJAX handlers.
		add_action( 'wp_ajax_b2b_sales_kit_get_group_info', array( $this, 'ajax_get_group_info' ) );
		add_action( 'wp_ajax_b2b_sales_kit_rules_search_products', array( $this, 'ajax_search_products' ) );
		add_action( 'wp_ajax_b2b_sales_kit_search_categories', array( $this, 'ajax_search_categories' ) );
		add_action( 'wp_ajax_b2b_sales_kit_search_tags', array( $this, 'ajax_search_tags' ) );
		add_action( 'wp_ajax_b2b_sales_kit_search_groups', array( $this, 'ajax_search_groups' ) );
		add_action( 'wp_ajax_b2b_sales_kit_search_users', array( $this, 'ajax_search_users' ) );
		
		// Simple test endpoint to verify AJAX is working
		add_action( 'wp_ajax_b2b_sales_kit_test_ajax', array( $this, 'ajax_test' ) );
		
		// Debug logging to confirm AJAX actions are registered
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit: Dynamic Rules Admin AJAX handlers registered' );
			error_log( 'B2B Sales Kit: wp_ajax_b2b_sales_kit_search_groups action added' );
			error_log( 'B2B Sales Kit: wp_ajax_b2b_sales_kit_search_users action added' );
		}
		
		// Add a simple test action to verify AJAX is working
		add_action( 'wp_ajax_test_b2bsk', function() {
			wp_send_json_success( array( 'message' => 'AJAX is working!' ) );
		} );
		
		// Enhanced filtering for customer-specific rules
		add_action( 'restrict_manage_posts', array( $this, 'add_pricing_rules_filters' ) );
		add_filter( 'parse_query', array( $this, 'filter_pricing_rules_query' ) );

		// Bulk actions for enabling/disabling rules
		add_filter( 'bulk_actions-edit-b2bsk_price_rule', array( $this, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-b2bsk_price_rule', array( $this, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'show_bulk_action_notices' ) );
	}

	/**
	 * Add metaboxes for pricing rules.
	 */
	public function add_meta_boxes() {
		add_meta_box(
			'b2bsk-rule-details',
			__( 'Rule Details', 'b2b-sales-kit' ),
			array( $this, 'rule_details_metabox' ),
			'b2bsk_price_rule',
			'normal',
			'high'
		);

		add_meta_box(
			'b2bsk-rule-targeting',
			__( 'Targeting', 'b2b-sales-kit' ),
			array( $this, 'rule_targeting_metabox' ),
			'b2bsk_price_rule',
			'normal',
			'high'
		);

		add_meta_box(
			'b2bsk-rule-conditions',
			__( 'Conditions', 'b2b-sales-kit' ),
			array( $this, 'rule_conditions_metabox' ),
			'b2bsk_price_rule',
			'normal',
			'default'
		);

		add_meta_box(
			'b2bsk-rule-priority',
			__( 'Priority', 'b2b-sales-kit' ),
			array( $this, 'rule_priority_metabox' ),
			'b2bsk_price_rule',
			'side',
			'default'
		);

		add_meta_box(
			'b2bsk-rule-status',
			__( 'Rule Status', 'b2b-sales-kit' ),
			array( $this, 'rule_status_metabox' ),
			'b2bsk_price_rule',
			'side',
			'high'
		);
	}

	/**
	 * Rule details metabox.
	 *
	 * @param \WP_Post $post Post object.
	 */
	public function rule_details_metabox( $post ) {
		wp_nonce_field( 'b2bsk_rule_meta', 'b2bsk_rule_meta_nonce' );

		$rule_type = get_post_meta( $post->ID, '_b2bsk_rule_type', true );
		$rule_value = get_post_meta( $post->ID, '_b2bsk_rule_value', true );
		$discount_name = get_post_meta( $post->ID, '_b2bsk_rule_discount_name', true );
		$discount_as_sale = get_post_meta( $post->ID, '_b2bsk_discount_as_sale_price', true );
		$rule_stackable = get_post_meta( $post->ID, '_b2bsk_rule_stackable', true );
		$meta_source_type = get_post_meta( $post->ID, '_b2bsk_meta_source_type', true );
		$meta_source_profile = get_post_meta( $post->ID, '_b2bsk_meta_source_profile', true );
		$meta_source_key = get_post_meta( $post->ID, '_b2bsk_meta_source_key', true );
		$meta_source_paths = get_post_meta( $post->ID, '_b2bsk_meta_source_paths', true );
		$meta_allow_parent = get_post_meta( $post->ID, '_b2bsk_meta_source_allow_parent', true );

		if ( '' === $meta_source_type ) {
			$meta_source_type = 'native';
		}
		if ( '' === $meta_allow_parent ) {
			$meta_allow_parent = 'yes';
		}

		// Include the enhanced rule type selector view
		include_once B2B_SALES_KIT_DIR . 'includes/modules/dynamic-rules/admin/views/rule-type-selector.php';
		
		// Render the enhanced selector
		b2bsk_render_rule_type_selector( $rule_type, $post->ID );

		?>
		<div class="b2bsk-enhanced-form-table">
			<table class="form-table">
				<tr id="rule-value-row">
					<th scope="row">
						<label for="b2bsk_rule_value"><span id="rule-value-label"><?php esc_html_e( 'Value', 'b2b-sales-kit' ); ?></span></label>
					</th>
					<td>
						<div class="form-field-wrapper">
							<input type="text" name="b2bsk_rule_value" id="b2bsk_rule_value" value="<?php echo esc_attr( $rule_value ); ?>" class="regular-text" />
							<p class="description" id="rule-value-description"><?php esc_html_e( 'Enter the rule value.', 'b2b-sales-kit' ); ?></p>
							<span class="field-validation-message" id="rule-value-validation"></span>
						</div>
					</td>
				</tr>
				<tr id="discount-name-row" style="<?php echo ! in_array( $rule_type, array( 'discount_amount', 'discount_percentage' ) ) ? 'display:none;' : ''; ?>">
					<th scope="row">
						<label for="b2bsk_rule_discount_name"><?php esc_html_e( 'Discount Name', 'b2b-sales-kit' ); ?></label>
					</th>
					<td>
						<div class="form-field-wrapper">
							<input type="text" name="b2bsk_rule_discount_name" id="b2bsk_rule_discount_name" value="<?php echo esc_attr( $discount_name ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Optional name for the discount (displayed to customers).', 'b2b-sales-kit' ); ?></p>
						</div>
					</td>
				</tr>
				<tr id="discount-sale-row" style="<?php echo ! in_array( $rule_type, array( 'discount_amount', 'discount_percentage' ) ) ? 'display:none;' : ''; ?>">
					<th scope="row">
						<label for="b2bsk_discount_as_sale_price"><?php esc_html_e( 'Apply as Sale Price', 'b2b-sales-kit' ); ?></label>
					</th>
					<td>
						<label>
							<input type="checkbox" name="b2bsk_discount_as_sale_price" id="b2bsk_discount_as_sale_price" value="yes" <?php checked( $discount_as_sale, 'yes' ); ?> />
							<?php esc_html_e( 'Apply discount as sale price instead of cart discount', 'b2b-sales-kit' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'When enabled, the discount will modify the product sale price instead of applying at checkout.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
				<tr id="meta-source-type-row" style="<?php echo 'meta_or_discount' !== $rule_type ? 'display:none;' : ''; ?>">
					<th scope="row">
						<label for="b2bsk_meta_source_type"><?php esc_html_e( 'Meta Source Type', 'b2b-sales-kit' ); ?></label>
					</th>
					<td>
						<select name="b2bsk_meta_source_type" id="b2bsk_meta_source_type" class="regular-text">
							<option value="native" <?php selected( $meta_source_type, 'native' ); ?>><?php esc_html_e( 'Native B2B Sales Kit Meta', 'b2b-sales-kit' ); ?></option>
							<option value="template_meta" <?php selected( $meta_source_type, 'template_meta' ); ?>><?php esc_html_e( 'Template Meta Key(s)', 'b2b-sales-kit' ); ?></option>
							<option value="json_meta" <?php selected( $meta_source_type, 'json_meta' ); ?>><?php esc_html_e( 'JSON Meta Field', 'b2b-sales-kit' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Choose how this rule should read product meta pricing.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
				<tr id="meta-source-key-row" style="<?php echo 'meta_or_discount' !== $rule_type ? 'display:none;' : ''; ?>">
					<th scope="row">
						<label for="b2bsk_meta_source_key"><?php esc_html_e( 'Meta Key / Template', 'b2b-sales-kit' ); ?></label>
					</th>
					<td>
						<input type="text" name="b2bsk_meta_source_key" id="b2bsk_meta_source_key" value="<?php echo esc_attr( $meta_source_key ); ?>" class="regular-text" />
						<p class="description"><?php esc_html_e( 'For template/json modes. Supports tokens: {group_id}, {group_slug}, {user_id}, {product_id}.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
				<tr id="meta-source-profile-row" style="<?php echo 'meta_or_discount' !== $rule_type ? 'display:none;' : ''; ?>">
					<th scope="row">
						<label for="b2bsk_meta_source_profile"><?php esc_html_e( 'Profile Key (Optional)', 'b2b-sales-kit' ); ?></label>
					</th>
					<td>
						<input type="text" name="b2bsk_meta_source_profile" id="b2bsk_meta_source_profile" value="<?php echo esc_attr( $meta_source_profile ); ?>" class="regular-text" />
						<p class="description"><?php esc_html_e( 'If set, config can be loaded via the b2bsk_meta_price_profiles filter and merged with this rule.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
				<tr id="meta-source-paths-row" style="<?php echo 'meta_or_discount' !== $rule_type ? 'display:none;' : ''; ?>">
					<th scope="row">
						<label for="b2bsk_meta_source_paths"><?php esc_html_e( 'Path / Key List', 'b2b-sales-kit' ); ?></label>
					</th>
					<td>
						<textarea name="b2bsk_meta_source_paths" id="b2bsk_meta_source_paths" rows="4" class="large-text"><?php echo esc_textarea( $meta_source_paths ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One per line. For template mode this is extra key templates. For JSON mode this is dot-path list.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
				<tr id="meta-allow-parent-row" style="<?php echo 'meta_or_discount' !== $rule_type ? 'display:none;' : ''; ?>">
					<th scope="row">
						<label for="b2bsk_meta_source_allow_parent"><?php esc_html_e( 'Variation Parent Fallback', 'b2b-sales-kit' ); ?></label>
					</th>
					<td>
						<label>
							<input type="checkbox" name="b2bsk_meta_source_allow_parent" id="b2bsk_meta_source_allow_parent" value="yes" <?php checked( $meta_allow_parent, 'yes' ); ?> />
							<?php esc_html_e( 'Allow variation products to fallback to parent product meta.', 'b2b-sales-kit' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="b2bsk_rule_stackable"><?php esc_html_e( 'Stackable Rule', 'b2b-sales-kit' ); ?></label>
					</th>
					<td>
						<label>
							<input type="checkbox" name="b2bsk_rule_stackable" id="b2bsk_rule_stackable" value="yes" <?php checked( $rule_stackable, 'yes' ); ?> />
							<?php esc_html_e( 'Allow this rule to stack with other rules (instead of highest priority only)', 'b2b-sales-kit' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'When checked, this rule can be applied together with other stackable or lower-priority rules.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Rule targeting metabox.
	 *
	 * @param \WP_Post $post Post object.
	 */
	public function rule_targeting_metabox( $post ) {
		$applies_to_type = get_post_meta( $post->ID, '_b2bsk_applies_to_type', true );
		$applies_to_ids = get_post_meta( $post->ID, '_b2bsk_applies_to_ids', true );
		$applies_to_who_type = get_post_meta( $post->ID, '_b2bsk_applies_to_who_type', true );
		$applies_to_who_ids = get_post_meta( $post->ID, '_b2bsk_applies_to_who_ids', true );

		// Check if groups module is active
		$groups_active = $this->is_groups_module_active();

		// Pre-populate group if creating from group edit page (only if groups module is active)
		if ( ! $post->ID && isset( $_GET['group_id'] ) && $groups_active ) {
			$group_id = absint( $_GET['group_id'] );
			if ( $group_id && get_post_type( $group_id ) === 'b2bsk_group' ) {
				$applies_to_who_type = 'groups';
				$applies_to_who_ids = array( $group_id );
				
				// Debug logging to confirm pre-selection is working
				if ( WP_DEBUG && WP_DEBUG_LOG ) {
					error_log( 'B2B Sales Kit: Pre-selecting group ' . $group_id . ' for new dynamic rule' );
				}
			}
		}

		?>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="b2bsk_applies_to_type"><?php esc_html_e( 'Applies To', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<select name="b2bsk_applies_to_type" id="b2bsk_applies_to_type" class="regular-text">
						<option value="all_products" <?php selected( $applies_to_type, 'all_products' ); ?>><?php esc_html_e( 'All Products', 'b2b-sales-kit' ); ?></option>
						<option value="products" <?php selected( $applies_to_type, 'products' ); ?>><?php esc_html_e( 'Specific Products', 'b2b-sales-kit' ); ?></option>
						<option value="categories" <?php selected( $applies_to_type, 'categories' ); ?>><?php esc_html_e( 'Specific Categories', 'b2b-sales-kit' ); ?></option>
						<option value="tags" <?php selected( $applies_to_type, 'tags' ); ?>><?php esc_html_e( 'Specific Product Tags', 'b2b-sales-kit' ); ?></option>
					</select>
				</td>
			</tr>
			<tr id="applies-to-ids-row" style="<?php echo $applies_to_type === 'all_products' ? 'display:none;' : ''; ?>">
				<th scope="row">
					<label for="b2bsk_applies_to_ids"><span id="applies-to-ids-label"><?php esc_html_e( 'Select Items', 'b2b-sales-kit' ); ?></span></label>
				</th>
				<td>
					<select name="b2bsk_applies_to_ids[]" id="b2bsk_applies_to_ids" multiple="multiple" class="regular-text" style="width: 100%; height: 150px;">
						<?php 
						// Pre-populate products when editing existing rule
						if ( $applies_to_type === 'products' ) :
							// Check for single product ID (optimized format)
							$single_product_id = get_post_meta( $post->ID, '_b2bsk_applies_to_product_id', true );
							if ( $single_product_id ) {
								$product = wc_get_product( $single_product_id );
								if ( $product ) :
									?>
									<option value="<?php echo esc_attr( $single_product_id ); ?>" selected><?php echo esc_html( $product->get_name() ); ?></option>
									<?php
								endif;
							}
							
							// Also check for array format (backward compatibility)
							if ( ! empty( $applies_to_ids ) && is_array( $applies_to_ids ) ) :
								foreach ( $applies_to_ids as $product_id ) :
									$product = wc_get_product( $product_id );
									if ( $product ) :
										?>
										<option value="<?php echo esc_attr( $product_id ); ?>" selected><?php echo esc_html( $product->get_name() ); ?></option>
										<?php
									endif;
								endforeach;
							endif;
							
						elseif ( $applies_to_type === 'categories' && ! empty( $applies_to_ids ) && is_array( $applies_to_ids ) ) :
							foreach ( $applies_to_ids as $cat_id ) :
								$category = get_term( $cat_id, 'product_cat' );
								if ( $category && ! is_wp_error( $category ) ) :
									?>
									<option value="<?php echo esc_attr( $cat_id ); ?>" selected><?php echo esc_html( $category->name ); ?></option>
									<?php
								endif;
							endforeach;
							
						elseif ( $applies_to_type === 'tags' && ! empty( $applies_to_ids ) && is_array( $applies_to_ids ) ) :
							foreach ( $applies_to_ids as $tag_id ) :
								$tag = get_term( $tag_id, 'product_tag' );
								if ( $tag && ! is_wp_error( $tag ) ) :
									?>
									<option value="<?php echo esc_attr( $tag_id ); ?>" selected><?php echo esc_html( $tag->name ); ?></option>
									<?php
								endif;
							endforeach;
						endif;
						?>
						<!-- Additional options populated via AJAX -->
					</select>
					<p class="description"><?php esc_html_e( 'Select the specific items this rule applies to.', 'b2b-sales-kit' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="b2bsk_applies_to_who_type"><?php esc_html_e( 'For Whom', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<select name="b2bsk_applies_to_who_type" id="b2bsk_applies_to_who_type" class="regular-text">
						<option value="all_registered" <?php selected( $applies_to_who_type, 'all_registered' ); ?>><?php esc_html_e( 'All Registered Users', 'b2b-sales-kit' ); ?></option>
						<option value="b2b_users" <?php selected( $applies_to_who_type, 'b2b_users' ); ?>><?php esc_html_e( 'All B2B Users', 'b2b-sales-kit' ); ?></option>
						<option value="b2c_users" <?php selected( $applies_to_who_type, 'b2c_users' ); ?>><?php esc_html_e( 'All B2C Users', 'b2b-sales-kit' ); ?></option>
						<option value="guest_users" <?php selected( $applies_to_who_type, 'guest_users' ); ?>><?php esc_html_e( 'Guest Users', 'b2b-sales-kit' ); ?></option>
						<?php if ( $groups_active ) : ?>
							<option value="groups" <?php selected( $applies_to_who_type, 'groups' ); ?>><?php esc_html_e( 'Specific Groups', 'b2b-sales-kit' ); ?></option>
						<?php else : ?>
							<option value="groups" disabled <?php selected( $applies_to_who_type, 'groups' ); ?>><?php esc_html_e( 'Specific Groups (Groups module required)', 'b2b-sales-kit' ); ?></option>
						<?php endif; ?>
						<option value="users" <?php selected( $applies_to_who_type, 'users' ); ?>><?php esc_html_e( 'Specific Users', 'b2b-sales-kit' ); ?></option>
					</select>
					<?php if ( ! $groups_active && $applies_to_who_type === 'groups' ) : ?>
						<p class="description" style="color: #d63638;">
							<?php esc_html_e( 'This rule targets groups, but the Groups module is currently disabled. The rule will not function until the Groups module is activated.', 'b2b-sales-kit' ); ?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr id="applies-to-who-ids-row" style="<?php echo ! in_array( $applies_to_who_type, array( 'groups', 'users' ) ) || ( $applies_to_who_type === 'groups' && ! $groups_active ) ? 'display:none;' : ''; ?>">
				<th scope="row">
					<label for="b2bsk_applies_to_who_ids"><span id="applies-to-who-ids-label"><?php esc_html_e( 'Select Items', 'b2b-sales-kit' ); ?></span></label>
				</th>
				<td>
					<?php if ( $groups_active || $applies_to_who_type !== 'groups' ) : ?>
						<select name="b2bsk_applies_to_who_ids[]" id="b2bsk_applies_to_who_ids" multiple="multiple" class="regular-text" style="width: 100%; height: 100px;">
							<?php 
							// Pre-populate groups when creating from group page or editing existing rule
							if ( $applies_to_who_type === 'groups' ) :
								// Check for single group ID (optimized format)
								$single_group_id = get_post_meta( $post->ID, '_b2bsk_applies_to_group_id', true );
								if ( $single_group_id ) {
									$group = get_post( $single_group_id );
									if ( $group && 'b2bsk_group' === $group->post_type ) :
										?>
										<option value="<?php echo esc_attr( $single_group_id ); ?>" selected><?php echo esc_html( $group->post_title ); ?></option>
										<?php
									endif;
								}
								
								// Also check for array format (backward compatibility)
								if ( ! empty( $applies_to_who_ids ) && is_array( $applies_to_who_ids ) ) :
									foreach ( $applies_to_who_ids as $group_id ) :
										$group = get_post( $group_id );
										if ( $group && 'b2bsk_group' === $group->post_type ) :
											?>
											<option value="<?php echo esc_attr( $group_id ); ?>" selected><?php echo esc_html( $group->post_title ); ?></option>
											<?php
										endif;
									endforeach;
								endif;
								
							elseif ( $applies_to_who_type === 'users' ) :
								// Check for single user ID (optimized format)
								$single_user_id = get_post_meta( $post->ID, '_b2bsk_applies_to_user_id', true );
								if ( $single_user_id ) {
									$user = get_user_by( 'id', $single_user_id );
									if ( $user ) :
										?>
										<option value="<?php echo esc_attr( $single_user_id ); ?>" selected><?php echo esc_html( $user->display_name . ' (' . $user->user_login . ')' ); ?></option>
										<?php
									endif;
								}
								
								// Also check for array format (backward compatibility)
								if ( ! empty( $applies_to_who_ids ) && is_array( $applies_to_who_ids ) ) :
									foreach ( $applies_to_who_ids as $user_id ) :
										$user = get_user_by( 'id', $user_id );
										if ( $user ) :
											?>
											<option value="<?php echo esc_attr( $user_id ); ?>" selected><?php echo esc_html( $user->display_name . ' (' . $user->user_login . ')' ); ?></option>
											<?php
										endif;
									endforeach;
								endif;
							endif;
							?>
							<!-- Additional options populated via AJAX -->
						</select>
						<p class="description"><?php esc_html_e( 'Select the specific groups or users this rule applies to.', 'b2b-sales-kit' ); ?></p>
					<?php else : ?>
						<p class="description" style="color: #d63638;">
							<?php esc_html_e( 'Groups module must be active to select specific groups.', 'b2b-sales-kit' ); ?>
						</p>
						<!-- Hidden field to preserve existing values when groups module is disabled -->
						<?php if ( ! empty( $applies_to_who_ids ) && is_array( $applies_to_who_ids ) ) : ?>
							<?php foreach ( $applies_to_who_ids as $group_id ) : ?>
								<input type="hidden" name="b2bsk_applies_to_who_ids[]" value="<?php echo esc_attr( $group_id ); ?>" />
							<?php endforeach; ?>
						<?php endif; ?>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Rule conditions metabox.
	 *
	 * @param \WP_Post $post Post object.
	 */
	public function rule_conditions_metabox( $post ) {
		$conditions = get_post_meta( $post->ID, '_b2bsk_rule_conditions', true );
		if ( ! is_array( $conditions ) ) {
			$conditions = array();
		}

		?>
		<div id="b2bsk-conditions-container">
			<p><?php esc_html_e( 'Add conditions that must be met for this rule to apply:', 'b2b-sales-kit' ); ?></p>
			<div id="b2bsk-conditions-list">
				<?php foreach ( $conditions as $index => $condition ) : ?>
					<div class="b2bsk-condition" data-index="<?php echo esc_attr( $index ); ?>">
						<select name="b2bsk_rule_conditions[<?php echo esc_attr( $index ); ?>][type]" class="condition-type">
							<option value="cart_total_qty" <?php selected( $condition['type'], 'cart_total_qty' ); ?>><?php esc_html_e( 'Cart Total Quantity', 'b2b-sales-kit' ); ?></option>
							<option value="cart_total_value" <?php selected( $condition['type'], 'cart_total_value' ); ?>><?php esc_html_e( 'Cart Total Value', 'b2b-sales-kit' ); ?></option>
							<option value="product_qty_in_cart" <?php selected( $condition['type'], 'product_qty_in_cart' ); ?>><?php esc_html_e( 'Product Quantity in Cart', 'b2b-sales-kit' ); ?></option>
							<option value="product_value_in_cart" <?php selected( $condition['type'], 'product_value_in_cart' ); ?>><?php esc_html_e( 'Product Value in Cart', 'b2b-sales-kit' ); ?></option>
						</select>
						<select name="b2bsk_rule_conditions[<?php echo esc_attr( $index ); ?>][operator]" class="condition-operator">
							<option value=">" <?php selected( $condition['operator'], '>' ); ?>><?php esc_html_e( 'Greater than', 'b2b-sales-kit' ); ?></option>
							<option value="<" <?php selected( $condition['operator'], '<' ); ?>><?php esc_html_e( 'Less than', 'b2b-sales-kit' ); ?></option>
							<option value=">=" <?php selected( $condition['operator'], '>=' ); ?>><?php esc_html_e( 'Greater than or equal', 'b2b-sales-kit' ); ?></option>
							<option value="<=" <?php selected( $condition['operator'], '<=' ); ?>><?php esc_html_e( 'Less than or equal', 'b2b-sales-kit' ); ?></option>
							<option value="==" <?php selected( $condition['operator'], '==' ); ?>><?php esc_html_e( 'Equal to', 'b2b-sales-kit' ); ?></option>
						</select>
						<input type="text" name="b2bsk_rule_conditions[<?php echo esc_attr( $index ); ?>][value]" value="<?php echo esc_attr( $condition['value'] ); ?>" placeholder="<?php esc_attr_e( 'Value', 'b2b-sales-kit' ); ?>" />
						<button type="button" class="button remove-condition"><?php esc_html_e( 'Remove', 'b2b-sales-kit' ); ?></button>
					</div>
				<?php endforeach; ?>
			</div>
			<button type="button" id="add-condition" class="button"><?php esc_html_e( 'Add Condition', 'b2b-sales-kit' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Rule priority metabox.
	 *
	 * @param \WP_Post $post Post object.
	 */
	public function rule_priority_metabox( $post ) {
		?>
		<div class="misc-pub-section">
			<label for="menu_order"><?php esc_html_e( 'Priority:', 'b2b-sales-kit' ); ?></label>
			<input type="number" name="menu_order" id="menu_order" value="<?php echo esc_attr( $post->menu_order ); ?>" min="0" step="1" />
			<p class="description"><?php esc_html_e( 'Higher numbers = higher priority. Rules with higher priority are applied first.', 'b2b-sales-kit' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Rule status metabox.
	 *
	 * @param \WP_Post $post Post object.
	 */
	public function rule_status_metabox( $post ) {
		$rule_enabled = get_post_meta( $post->ID, '_b2bsk_rule_enabled', true );
		// Default to enabled for new rules
		if ( '' === $rule_enabled ) {
			$rule_enabled = 'yes';
		}
		?>
		<div class="misc-pub-section misc-pub-section-last">
			<div class="b2bsk-rule-status-toggle">
				<label class="b2bsk-toggle">
					<input type="checkbox" name="b2bsk_rule_enabled" id="b2bsk_rule_enabled" value="yes" <?php checked( $rule_enabled, 'yes' ); ?> />
					<span class="b2bsk-toggle-slider"></span>
				</label>
				<span class="b2bsk-toggle-label"><?php esc_html_e( 'Rule Enabled', 'b2b-sales-kit' ); ?></span>
			</div>
			<p class="description"><?php esc_html_e( 'When disabled, this rule will not be applied to any products or orders.', 'b2b-sales-kit' ); ?></p>
		</div>
		
		<style>
		.b2bsk-rule-status-toggle {
			display: flex;
			align-items: center;
			gap: 10px;
			padding: 8px 0;
		}
		
		.b2bsk-toggle-label {
			font-weight: 600;
			color: #1d2327;
		}
		</style>
		<?php
	}

	/**
	 * Save rule meta data.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 */
	public function save_rule_meta( $post_id, $post ) {
		// Check nonce.
		if ( ! isset( $_POST['b2bsk_rule_meta_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_rule_meta_nonce'], 'b2bsk_rule_meta' ) ) {
			return;
		}

		// Check permissions.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Save rule type.
		if ( isset( $_POST['b2bsk_rule_type'] ) ) {
			update_post_meta( $post_id, '_b2bsk_rule_type', sanitize_text_field( $_POST['b2bsk_rule_type'] ) );
		}

		// Save rule value.
		if ( isset( $_POST['b2bsk_rule_value'] ) ) {
			update_post_meta( $post_id, '_b2bsk_rule_value', sanitize_text_field( $_POST['b2bsk_rule_value'] ) );
		}

		// Save discount name.
		if ( isset( $_POST['b2bsk_rule_discount_name'] ) ) {
			update_post_meta( $post_id, '_b2bsk_rule_discount_name', sanitize_text_field( $_POST['b2bsk_rule_discount_name'] ) );
		}

		// Save discount as sale price.
		$discount_as_sale = isset( $_POST['b2bsk_discount_as_sale_price'] ) ? 'yes' : 'no';
		update_post_meta( $post_id, '_b2bsk_discount_as_sale_price', $discount_as_sale );

		// Save rule stackable.
		$rule_stackable = isset( $_POST['b2bsk_rule_stackable'] ) ? 'yes' : 'no';
		update_post_meta( $post_id, '_b2bsk_rule_stackable', $rule_stackable );

		// Save meta-source settings for meta_or_discount rules.
		if ( isset( $_POST['b2bsk_meta_source_type'] ) ) {
			update_post_meta( $post_id, '_b2bsk_meta_source_type', sanitize_key( $_POST['b2bsk_meta_source_type'] ) );
		}

		if ( isset( $_POST['b2bsk_meta_source_key'] ) ) {
			update_post_meta( $post_id, '_b2bsk_meta_source_key', sanitize_text_field( $_POST['b2bsk_meta_source_key'] ) );
		}

		if ( isset( $_POST['b2bsk_meta_source_profile'] ) ) {
			update_post_meta( $post_id, '_b2bsk_meta_source_profile', sanitize_text_field( $_POST['b2bsk_meta_source_profile'] ) );
		}

		if ( isset( $_POST['b2bsk_meta_source_paths'] ) ) {
			update_post_meta( $post_id, '_b2bsk_meta_source_paths', sanitize_textarea_field( $_POST['b2bsk_meta_source_paths'] ) );
		}

		$meta_allow_parent = isset( $_POST['b2bsk_meta_source_allow_parent'] ) ? 'yes' : 'no';
		update_post_meta( $post_id, '_b2bsk_meta_source_allow_parent', $meta_allow_parent );

		// Save rule enabled status.
		$rule_enabled = isset( $_POST['b2bsk_rule_enabled'] ) ? 'yes' : 'no';
		update_post_meta( $post_id, '_b2bsk_rule_enabled', $rule_enabled );

		// Save targeting data.
		if ( isset( $_POST['b2bsk_applies_to_type'] ) ) {
			update_post_meta( $post_id, '_b2bsk_applies_to_type', sanitize_text_field( $_POST['b2bsk_applies_to_type'] ) );
		}

		// Handle 'applies to' targeting with optimized storage
		$applies_type = isset( $_POST['b2bsk_applies_to_type'] ) ? sanitize_text_field( $_POST['b2bsk_applies_to_type'] ) : '';
		$applies_ids = array();
		
		if ( isset( $_POST['b2bsk_applies_to_ids'] ) && is_array( $_POST['b2bsk_applies_to_ids'] ) ) {
			$applies_ids = array_map( 'absint', $_POST['b2bsk_applies_to_ids'] );
			update_post_meta( $post_id, '_b2bsk_applies_to_ids', $applies_ids );
		} else {
			delete_post_meta( $post_id, '_b2bsk_applies_to_ids' );
		}

		// Handle 'applies to who' targeting with optimized storage  
		$who_type = isset( $_POST['b2bsk_applies_to_who_type'] ) ? sanitize_text_field( $_POST['b2bsk_applies_to_who_type'] ) : '';
		$who_ids = array();
		
		if ( isset( $_POST['b2bsk_applies_to_who_type'] ) ) {
			update_post_meta( $post_id, '_b2bsk_applies_to_who_type', $who_type );
		}

		if ( isset( $_POST['b2bsk_applies_to_who_ids'] ) && is_array( $_POST['b2bsk_applies_to_who_ids'] ) ) {
			$who_ids = array_map( 'absint', $_POST['b2bsk_applies_to_who_ids'] );
			update_post_meta( $post_id, '_b2bsk_applies_to_who_ids', $who_ids );
		} else {
			delete_post_meta( $post_id, '_b2bsk_applies_to_who_ids' );
		}

		// Save data in optimized format for better performance
		\B2BSalesKit\Modules\DynamicRules\B2BSK_Dynamic_Pricing::save_optimized_rule_data( 
			$post_id, 
			$who_ids, 
			$who_type, 
			$applies_ids, 
			$applies_type 
		);

		// Save conditions.
		if ( isset( $_POST['b2bsk_rule_conditions'] ) && is_array( $_POST['b2bsk_rule_conditions'] ) ) {
			$conditions = array();
			foreach ( $_POST['b2bsk_rule_conditions'] as $condition ) {
				if ( isset( $condition['type'], $condition['operator'], $condition['value'] ) ) {
					$conditions[] = array(
						'type'     => sanitize_text_field( $condition['type'] ),
						'operator' => sanitize_text_field( $condition['operator'] ),
						'value'    => sanitize_text_field( $condition['value'] ),
					);
				}
			}
			update_post_meta( $post_id, '_b2bsk_rule_conditions', $conditions );
		} else {
			delete_post_meta( $post_id, '_b2bsk_rule_conditions' );
		}

		// Clear pricing cache.
		\B2BSalesKit\Core\B2BSK_Helper::clear_plugin_transients();
	}

	/**
	 * Customize admin columns.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function admin_columns( $columns ) {
		$new_columns = array();
		
		foreach ( $columns as $key => $label ) {
			// Skip the date column
			if ( 'date' === $key ) {
				continue;
			}
			
			$new_columns[ $key ] = $label;
			
			if ( 'title' === $key ) {
				$new_columns['rule_status'] = __( 'Status', 'b2b-sales-kit' );
				$new_columns['rule_type'] = __( 'Type', 'b2b-sales-kit' );
				$new_columns['rule_value'] = __( 'Value', 'b2b-sales-kit' );
				$new_columns['applies_to'] = __( 'Applies To', 'b2b-sales-kit' );
				$new_columns['for_whom'] = __( 'For Whom', 'b2b-sales-kit' );
				$new_columns['priority'] = __( 'Priority', 'b2b-sales-kit' );
			}
		}
		
		return $new_columns;
	}

	/**
	 * Display admin column content.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Post ID.
	 */
	public function admin_column_content( $column, $post_id ) {
		switch ( $column ) {
			case 'rule_status':
				$rule_enabled = get_post_meta( $post_id, '_b2bsk_rule_enabled', true );
				// Default to enabled for rules without this meta (backward compatibility)
				if ( '' === $rule_enabled ) {
					$rule_enabled = 'yes';
				}
				
				if ( 'yes' === $rule_enabled ) {
					echo '<span class="b2bsk-status-enabled"><span class="dashicons dashicons-yes-alt" style="color: #00a32a; font-size: 16px; vertical-align: middle;"></span> ' . esc_html__( 'Enabled', 'b2b-sales-kit' ) . '</span>';
				} else {
					echo '<span class="b2bsk-status-disabled"><span class="dashicons dashicons-dismiss" style="color: #d63638; font-size: 16px; vertical-align: middle;"></span> ' . esc_html__( 'Disabled', 'b2b-sales-kit' ) . '</span>';
				}
				break;

			case 'rule_type':
				$rule_type = get_post_meta( $post_id, '_b2bsk_rule_type', true );
				if ( empty( $rule_type ) ) {
					echo '<span style="color: #999;">—</span>';
					break;
				}
				
				// Icon mapping matching the rule-type-selector.php
				$rule_type_icons = array(
					'discount_percentage'      => 'chart-pie',
					'discount_amount'          => 'money-alt',
					'raise_price'             => 'arrow-up-alt',
					'fixed_price'             => 'admin-settings',
					'meta_or_discount'       => 'database',
					'bogo'                    => 'plus',
					'cart_discount_percentage' => 'cart',
					'cart_discount_amount'     => 'money-alt',
					'free_shipping'           => 'cart',
					'min_order_qty'           => 'arrow-down',
					'max_order_qty'           => 'arrow-up',
					'min_order_value'         => 'money',
					'max_order_value'         => 'money',
					'required_multiple'       => 'admin-multisite',
				);
				
				// Improved rule type formatting
				$formatted_types = array(
					'discount_percentage'   => __( 'Discount %', 'b2b-sales-kit' ),
					'discount_amount'       => __( 'Discount Amount', 'b2b-sales-kit' ),
					'raise_price'          => __( 'Price Increase %', 'b2b-sales-kit' ),
					'fixed_price'          => __( 'Fixed Price', 'b2b-sales-kit' ),
					'meta_or_discount'    => __( 'Meta Price or Discount', 'b2b-sales-kit' ),
					'bogo'                 => __( 'Buy One Get One', 'b2b-sales-kit' ),
					'cart_discount_percentage' => __( 'Cart Discount %', 'b2b-sales-kit' ),
					'cart_discount_amount'     => __( 'Cart Discount Amount', 'b2b-sales-kit' ),
					'free_shipping'        => __( 'Free Shipping', 'b2b-sales-kit' ),
					'min_order_qty'        => __( 'Min Order Qty', 'b2b-sales-kit' ),
					'max_order_qty'        => __( 'Max Order Qty', 'b2b-sales-kit' ),
					'min_order_value'      => __( 'Min Order Value', 'b2b-sales-kit' ),
					'max_order_value'      => __( 'Max Order Value', 'b2b-sales-kit' ),
					'required_multiple'    => __( 'Required Multiple', 'b2b-sales-kit' ),
				);
				
				$display_name = isset( $formatted_types[ $rule_type ] ) ? $formatted_types[ $rule_type ] : ucwords( str_replace( '_', ' ', $rule_type ) );
				$icon_class = isset( $rule_type_icons[ $rule_type ] ) ? $rule_type_icons[ $rule_type ] : 'admin-generic';
				
				echo '<span class="b2bsk-rule-type-display">';
				echo '<span class="dashicons dashicons-' . esc_attr( $icon_class ) . '" style="color: #2271b1; margin-right: 6px; font-size: 16px; vertical-align: middle;"></span>';
				echo '<span style="vertical-align: middle;">' . esc_html( $display_name ) . '</span>';
				echo '</span>';
				break;

			case 'rule_value':
				$rule_value = get_post_meta( $post_id, '_b2bsk_rule_value', true );
				$rule_type = get_post_meta( $post_id, '_b2bsk_rule_type', true );
				
				if ( empty( $rule_value ) && $rule_value !== '0' ) {
					echo '<span style="color: #999;">—</span>';
					break;
				}
				
				if ( in_array( $rule_type, array( 'discount_percentage', 'raise_price', 'meta_or_discount' ), true ) ) {
					echo esc_html( $rule_value . '%' );
				} elseif ( in_array( $rule_type, array( 'discount_amount', 'fixed_price', 'cart_discount_amount', 'min_order_value', 'max_order_value' ) ) ) {
					// Don't escape HTML from wc_price() - it's already safe
					echo wp_kses_post( wc_price( $rule_value ) );
				} elseif ( $rule_type === 'free_shipping' ) {
					echo esc_html( wc_price( $rule_value ) . ' ' . __( 'threshold', 'b2b-sales-kit' ) );
				} else {
					echo esc_html( $rule_value );
				}
				break;

			case 'applies_to':
				$applies_to_type = get_post_meta( $post_id, '_b2bsk_applies_to_type', true );
				if ( empty( $applies_to_type ) ) {
					echo '<span style="color: #999;">—</span>';
					break;
				}
				
				$formatted_applies_to = array(
					'all_products' => __( 'All Products', 'b2b-sales-kit' ),
					'products'     => __( 'Specific Products', 'b2b-sales-kit' ),
					'categories'   => __( 'Categories', 'b2b-sales-kit' ),
					'tags'         => __( 'Product Tags', 'b2b-sales-kit' ),
				);
				
				$display_name = isset( $formatted_applies_to[ $applies_to_type ] ) ? $formatted_applies_to[ $applies_to_type ] : ucwords( str_replace( '_', ' ', $applies_to_type ) );
				echo esc_html( $display_name );
				break;

			case 'for_whom':
				$for_whom_type = get_post_meta( $post_id, '_b2bsk_applies_to_who_type', true );
				if ( empty( $for_whom_type ) ) {
					echo '<span style="color: #999;">—</span>';
					break;
				}
				
				$formatted_for_whom = array(
					'all_registered' => __( 'All Registered Users', 'b2b-sales-kit' ),
					'b2b_users'      => __( 'B2B Users', 'b2b-sales-kit' ),
					'b2c_users'      => __( 'B2C Users', 'b2b-sales-kit' ),
					'guest_users'    => __( 'Guest Users', 'b2b-sales-kit' ),
					'groups'         => __( 'Specific Groups', 'b2b-sales-kit' ),
					'users'          => __( 'Specific Users', 'b2b-sales-kit' ),
				);
				
				$display_name = isset( $formatted_for_whom[ $for_whom_type ] ) ? $formatted_for_whom[ $for_whom_type ] : ucwords( str_replace( '_', ' ', $for_whom_type ) );
				
				// Show specific group names when "groups" is selected
				if ( $for_whom_type === 'groups' ) {
					$group_ids = get_post_meta( $post_id, '_b2bsk_applies_to_who_ids', true );
					if ( ! empty( $group_ids ) && is_array( $group_ids ) ) {
						$group_names = array();
						foreach ( $group_ids as $group_id ) {
							$group = get_post( $group_id );
							if ( $group && 'b2bsk_group' === $group->post_type ) {
								$group_names[] = $group->post_title;
							}
						}
						if ( ! empty( $group_names ) ) {
							$display_name .= '<br><small style="color: #666;">' . esc_html( implode( ', ', $group_names ) ) . '</small>';
						}
					}
				}
				// Show specific user names when "users" is selected (limit to first few for readability)
				elseif ( $for_whom_type === 'users' ) {
					$user_ids = get_post_meta( $post_id, '_b2bsk_applies_to_who_ids', true );
					if ( ! empty( $user_ids ) && is_array( $user_ids ) ) {
						$user_names = array();
						$display_count = min( 3, count( $user_ids ) ); // Show max 3 names
						for ( $i = 0; $i < $display_count; $i++ ) {
							$user = get_user_by( 'id', $user_ids[ $i ] );
							if ( $user ) {
								$user_names[] = $user->display_name;
							}
						}
						if ( ! empty( $user_names ) ) {
							$remaining = count( $user_ids ) - count( $user_names );
							$suffix = $remaining > 0 ? ' (+' . $remaining . ' more)' : '';
							$display_name .= '<br><small style="color: #666;">' . esc_html( implode( ', ', $user_names ) . $suffix ) . '</small>';
						}
					}
				}
				
				echo wp_kses_post( $display_name );
				break;

			case 'priority':
				$priority = get_post_field( 'menu_order', $post_id );
				if ( empty( $priority ) && $priority !== '0' ) {
					echo '<span style="color: #999;">0</span>';
				} else {
					echo esc_html( $priority );
				}
				break;
		}
	}

	/**
	 * Make columns sortable.
	 *
	 * @param array $columns Sortable columns.
	 * @return array Modified columns.
	 */
	public function sortable_columns( $columns ) {
		$columns['rule_status'] = 'rule_status';
		$columns['rule_type'] = 'rule_type';
		$columns['priority'] = 'menu_order';
		return $columns;
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_scripts( $hook ) {
		// Only load on pricing rule pages
		global $post_type;
		if ( 'b2bsk_price_rule' !== $post_type ) {
			return;
		}

		// Enqueue Select2 for better UX.
		wp_enqueue_style( 'select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css', array(), '4.1.0' );
		wp_enqueue_script( 'select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js', array( 'jquery' ), '4.1.0', true );

		// Enqueue enhanced CSS for WordPress-native styling
		wp_enqueue_style(
			'b2bsk-dynamic-rules-enhanced',
			plugin_dir_url( __FILE__ ) . 'assets/admin-rules-enhanced.css',
			array(),
			B2B_SALES_KIT_VERSION
		);

		// Enqueue enhanced JavaScript for card-based interface
		wp_enqueue_script(
			'b2bsk-dynamic-rules-enhanced',
			plugin_dir_url( __FILE__ ) . 'assets/admin-rules-enhanced.js',
			array( 'jquery', 'select2' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		// Localize script with enhanced nonce structure
		wp_localize_script(
			'b2bsk-dynamic-rules-enhanced',
			'b2bsk_admin',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'b2bsk_admin' ),
				'nonces'   => array(
					'rule_meta'           => wp_create_nonce( 'b2bsk_rule_meta' ),
					'search_groups'       => wp_create_nonce( 'b2bsk_search_groups' ),
					'search_users'        => wp_create_nonce( 'b2bsk_search_users' ),
					'rules_search_products' => wp_create_nonce( 'b2bsk_rules_search_products' ),
					'search_categories'   => wp_create_nonce( 'b2bsk_search_categories' ),
					'search_tags'         => wp_create_nonce( 'b2bsk_search_tags' ),
					'validate_field'      => wp_create_nonce( 'b2bsk_validate_field' )
				),
				'groups_active' => $this->is_groups_module_active(),
				'strings' => array(
					'select_rule_type'     => __( 'Please select a rule type first.', 'b2b-sales-kit' ),
					'validation_failed'    => __( 'Please correct the validation errors before saving.', 'b2b-sales-kit' ),
					'preset_applied'       => __( 'Preset configuration applied successfully.', 'b2b-sales-kit' ),
					'rule_type_changed'    => __( 'Rule type changed. Please review your configuration.', 'b2b-sales-kit' ),
					'unsaved_changes'      => __( 'You have unsaved changes. Are you sure you want to leave?', 'b2b-sales-kit' )
				)
			)
		);
	}

	/**
	 * AJAX handler to get group information.
	 */
	public function ajax_get_group_info() {
		// Verify nonce.
		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( $_POST['security'], 'b2bsk_rule_meta' ) ) {
			wp_send_json_error( array(
				'message' => __( 'Security check failed', 'b2b-sales-kit' )
			) );
			return;
		}

		// Check capabilities.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array(
				'message' => __( 'Insufficient permissions', 'b2b-sales-kit' )
			) );
			return;
		}

		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;

		if ( ! $group_id ) {
			wp_send_json_error( 'Invalid group ID' );
		}

		$group = get_post( $group_id );

		if ( ! $group || 'b2bsk_group' !== $group->post_type ) {
			wp_send_json_error( 'Group not found' );
		}

		wp_send_json_success( array(
			'id'   => $group->ID,
			'name' => $group->post_title,
		) );
	}

	/**
	 * AJAX handler for searching products.
	 */
	public function ajax_search_products() {
		// Verify nonce.
		if ( ! check_ajax_referer( 'b2bsk_rules_search_products', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$term = isset( $_POST['term'] ) ? sanitize_text_field( $_POST['term'] ) : '';
		$results = array();

		$products = get_posts( array(
			'post_type'      => array( 'product', 'product_variation' ),
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			's'              => $term,
			'orderby'        => 'relevance',
		) );

		foreach ( $products as $product ) {
			$results[] = array(
				'id'   => $product->ID,
				'text' => $product->post_title . ' (#' . $product->ID . ')',
			);
		}

		wp_send_json_success( $results );
	}

	/**
	 * AJAX handler for searching categories.
	 */
	public function ajax_search_categories() {
		// Verify nonce.
		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( $_POST['security'], 'b2bsk_rule_meta' ) ) {
			wp_send_json_success( array(
				array(
					'id' => '',
					'text' => __( 'Security check failed', 'b2b-sales-kit' ),
					'disabled' => true
				)
			) );
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_success( array(
				array(
					'id' => '',
					'text' => __( 'Insufficient permissions', 'b2b-sales-kit' ),
					'disabled' => true
				)
			) );
			return;
		}

		$term = isset( $_POST['term'] ) ? sanitize_text_field( $_POST['term'] ) : '';
		$results = array();

		$categories = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'search'     => $term,
			'number'     => 20,
		) );

		if ( ! is_wp_error( $categories ) ) {
			foreach ( $categories as $category ) {
				$results[] = array(
					'id'   => $category->term_id,
					'text' => $category->name . ' (' . $category->count . ' products)',
				);
			}
		}

		wp_send_json_success( $results );
	}

	/**
	 * AJAX handler for searching product tags.
	 */
	public function ajax_search_tags() {
		// Verify nonce.
		if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( $_POST['security'], 'b2bsk_rule_meta' ) ) {
			wp_send_json_success( array(
				array(
					'id' => '',
					'text' => __( 'Security check failed', 'b2b-sales-kit' ),
					'disabled' => true
				)
			) );
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_success( array(
				array(
					'id' => '',
					'text' => __( 'Insufficient permissions', 'b2b-sales-kit' ),
					'disabled' => true
				)
			) );
			return;
		}

		$term = isset( $_POST['term'] ) ? sanitize_text_field( $_POST['term'] ) : '';
		$results = array();

		$tags = get_terms( array(
			'taxonomy'   => 'product_tag',
			'hide_empty' => false,
			'search'     => $term,
			'number'     => 20,
		) );

		if ( ! is_wp_error( $tags ) ) {
			foreach ( $tags as $tag ) {
				$results[] = array(
					'id'   => $tag->term_id,
					'text' => $tag->name . ' (' . $tag->count . ' products)',
				);
			}
		}

		wp_send_json_success( $results );
	}

	/**
	 * AJAX handler for searching groups.
	 */
	public function ajax_search_groups() {
		// Use correct nonce verification
		if ( ! check_ajax_referer( 'b2bsk_search_groups', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		// Check if the groups module is active
		if ( ! $this->is_groups_module_active() ) {
			if ( WP_DEBUG && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: ajax_search_groups groups module not active' );
			}
			wp_send_json_error( array(
				'message' => __( 'Groups functionality is not available. Please ensure the Groups module is activated.', 'b2b-sales-kit' )
			) );
			return;
		}

		$term = isset( $_POST['term'] ) ? sanitize_text_field( $_POST['term'] ) : '';
		$results = array();

		$query_args = array(
			'post_type'      => 'b2bsk_group',
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			's'              => $term,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit: ajax_search_groups query args: ' . print_r( $query_args, true ) );
		}

		$groups = get_posts( $query_args );
		
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit: ajax_search_groups found ' . count( $groups ) . ' groups' );
		}

		foreach ( $groups as $group ) {
			$member_count = get_post_meta( $group->ID, '_b2bsk_member_count', true );
			$results[] = array(
				'id'   => $group->ID,
				'text' => $group->post_title . ' (' . intval( $member_count ) . ' members)',
			);
		}
		
		if ( WP_DEBUG && WP_DEBUG_LOG ) {
			error_log( 'B2B Sales Kit: ajax_search_groups returning results: ' . print_r( $results, true ) );
		}

		wp_send_json_success( $results );
	}

	/**
	 * AJAX handler for searching users.
	 */
	public function ajax_search_users() {
		// Use correct nonce verification
		if ( ! check_ajax_referer( 'b2bsk_search_users', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$term = isset( $_POST['term'] ) ? sanitize_text_field( $_POST['term'] ) : '';
		$results = array();

		$users = get_users( array(
			'search'         => '*' . $term . '*',
			'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
			'number'         => 20,
			'orderby'        => 'display_name',
		) );

		foreach ( $users as $user ) {
			$results[] = array(
				'id'   => $user->ID,
				'text' => $user->display_name . ' (' . $user->user_email . ')',
			);
		}

		wp_send_json_success( $results );
	}

	/**
	 * Check if the groups module is active.
	 *
	 * @return bool True if groups module is active, false otherwise.
	 */
	private function is_groups_module_active() {
		static $groups_active = null;
		static $checked_post_init = false;
		
		// If we haven't checked post-initialization yet and modules are now initialized, reset cache
		if ( ! $checked_post_init && did_action( 'b2bsk_modules_initialized' ) ) {
			$groups_active = null;
			$checked_post_init = true;
		}
		
		if ( $groups_active === null ) {
			// Cache the result for performance
			$groups_active = false;
			
			// Add debug logging
			if ( WP_DEBUG && WP_DEBUG_LOG ) {
				error_log( 'B2B Sales Kit: Checking if groups module is active' );
			}
			
			// Timing fix: If we're before modules initialization completion, use module manager check only
			// This prevents checking for CPT existence before the Groups module has registered it
			if ( ! did_action( 'b2bsk_modules_initialized' ) ) {
				if ( function_exists('b2bsk') && 
					 b2bsk()->get_core() && 
					 b2bsk()->get_core()->get_module_manager() ) {
					$groups_active = b2bsk()->get_core()->get_module_manager()->is_module_active( 'groups' );
					if ( WP_DEBUG && WP_DEBUG_LOG ) {
						error_log( 'B2B Sales Kit: Pre-initialization check - Module manager result: ' . ( $groups_active ? 'active' : 'inactive' ) );
					}
				} else {
					if ( WP_DEBUG && WP_DEBUG_LOG ) {
						error_log( 'B2B Sales Kit: Pre-initialization check - Could not access module manager' );
					}
				}
			} else {
				// After modules are initialized, use module manager (avoid post_type_exists to prevent init recursion)
				if ( function_exists('b2bsk') && 
					 b2bsk()->get_core() && 
					 b2bsk()->get_core()->get_module_manager() ) {
					$groups_active = b2bsk()->get_core()->get_module_manager()->is_module_active( 'groups' );
					if ( WP_DEBUG && WP_DEBUG_LOG ) {
						error_log( 'B2B Sales Kit: Post-initialization check - Module manager result: ' . ( $groups_active ? 'active' : 'inactive' ) );
					}
				} else {
					if ( WP_DEBUG && WP_DEBUG_LOG ) {
						error_log( 'B2B Sales Kit: Post-initialization check - Could not access b2bsk core or module manager' );
					}
				}
			}
		}
		
		return $groups_active;
	}
	
	/**
	 * Simple AJAX test endpoint to verify AJAX is working.
	 */
	public function ajax_test() {
		wp_send_json_success( array(
			'message' => 'AJAX is working!',
			'timestamp' => current_time( 'mysql' ),
			'user_can_manage' => current_user_can( 'manage_woocommerce' ),
			'post_data' => $_POST
		) );
	}

	/**
	 * Add contextual help tabs for pricing rules pages.
	 */
	public function add_contextual_help() {
		$screen = get_current_screen();
		
		// Only add help on pricing rule pages
		if ( ! $screen || $screen->post_type !== 'b2bsk_price_rule' ) {
			return;
		}

		// Overview tab
		$screen->add_help_tab( array(
			'id'      => 'b2bsk_pricing_overview',
			'title'   => __( 'Overview', 'b2b-sales-kit' ),
			'content' => $this->get_help_overview_content(),
		) );

		// Rule Types tab
		$screen->add_help_tab( array(
			'id'      => 'b2bsk_rule_types',
			'title'   => __( 'Rule Types', 'b2b-sales-kit' ),
			'content' => $this->get_help_rule_types_content(),
		) );

		// Best Practices tab
		$screen->add_help_tab( array(
			'id'      => 'b2bsk_best_practices',
			'title'   => __( 'Best Practices', 'b2b-sales-kit' ),
			'content' => $this->get_help_best_practices_content(),
		) );

		// Troubleshooting tab
		$screen->add_help_tab( array(
			'id'      => 'b2bsk_troubleshooting',
			'title'   => __( 'Troubleshooting', 'b2b-sales-kit' ),
			'content' => $this->get_help_troubleshooting_content(),
		) );

		// Set help sidebar
		$screen->set_help_sidebar( $this->get_help_sidebar_content() );
	}

	/**
	 * Get overview help content.
	 */
	private function get_help_overview_content() {
		ob_start();
		?>
		<h3><?php esc_html_e( 'Dynamic Pricing Rules', 'b2b-sales-kit' ); ?></h3>
		<p><?php esc_html_e( 'Dynamic pricing rules allow you to create flexible, automated pricing strategies for your B2B customers. Rules can apply discounts, set fixed prices, enforce order minimums, and much more.', 'b2b-sales-kit' ); ?></p>
		
		<h4><?php esc_html_e( 'How Rules Work', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><strong><?php esc_html_e( 'Rule Type:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Determines what action the rule performs (discount, minimum order, etc.)', 'b2b-sales-kit' ); ?></li>
			<li><strong><?php esc_html_e( 'Targeting:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Specifies which products and users the rule applies to', 'b2b-sales-kit' ); ?></li>
			<li><strong><?php esc_html_e( 'Conditions:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Optional additional requirements (cart value, quantity, etc.)', 'b2b-sales-kit' ); ?></li>
			<li><strong><?php esc_html_e( 'Priority:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Determines which rule applies when multiple rules could match', 'b2b-sales-kit' ); ?></li>
		</ul>

		<h4><?php esc_html_e( 'Quick Start', 'b2b-sales-kit' ); ?></h4>
		<p><?php esc_html_e( 'Use the preset templates for common B2B scenarios:', 'b2b-sales-kit' ); ?></p>
		<ul>
			<li><strong><?php esc_html_e( 'B2B Customer Discount:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( '10% off all products for B2B users', 'b2b-sales-kit' ); ?></li>
			<li><strong><?php esc_html_e( 'Volume Discount:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Tiered pricing based on quantity', 'b2b-sales-kit' ); ?></li>
			<li><strong><?php esc_html_e( 'Category Sale:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( '15% off specific categories', 'b2b-sales-kit' ); ?></li>
			<li><strong><?php esc_html_e( 'Minimum Order:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( '$100 minimum for B2B customers', 'b2b-sales-kit' ); ?></li>
		</ul>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get rule types help content.
	 */
	private function get_help_rule_types_content() {
		ob_start();
		?>
		<h3><?php esc_html_e( 'Available Rule Types', 'b2b-sales-kit' ); ?></h3>
		
		<h4><?php esc_html_e( '💰 Product Discounts', 'b2b-sales-kit' ); ?></h4>
			<ul>
				<li><strong><?php esc_html_e( 'Percentage Discount:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Apply a percentage off (e.g., 15% off)', 'b2b-sales-kit' ); ?></li>
				<li><strong><?php esc_html_e( 'Fixed Amount Discount:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Subtract a fixed amount (e.g., $5 off)', 'b2b-sales-kit' ); ?></li>
				<li><strong><?php esc_html_e( 'Fixed Price:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Set exact price (e.g., $19.99 wholesale)', 'b2b-sales-kit' ); ?></li>
				<li><strong><?php esc_html_e( 'Meta Price or Discount:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Read product meta price when present, otherwise apply fallback discount %', 'b2b-sales-kit' ); ?></li>
				<li><strong><?php esc_html_e( 'Price Increase:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Add markup for small orders', 'b2b-sales-kit' ); ?></li>
			</ul>

		<h4><?php esc_html_e( '🛒 Cart-Level Rules', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><strong><?php esc_html_e( 'Cart Percentage Discount:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Discount entire cart by percentage', 'b2b-sales-kit' ); ?></li>
			<li><strong><?php esc_html_e( 'Cart Fixed Discount:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Fixed amount off cart total', 'b2b-sales-kit' ); ?></li>
			<li><strong><?php esc_html_e( 'Free Shipping:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Remove shipping charges', 'b2b-sales-kit' ); ?></li>
		</ul>

		<h4><?php esc_html_e( '📊 Order Requirements', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><strong><?php esc_html_e( 'Minimum/Maximum Quantity:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Enforce quantity limits', 'b2b-sales-kit' ); ?></li>
			<li><strong><?php esc_html_e( 'Minimum/Maximum Value:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Enforce order value limits', 'b2b-sales-kit' ); ?></li>
		</ul>

		<h4><?php esc_html_e( '🎯 Advanced Rules', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><strong><?php esc_html_e( 'Tiered Pricing:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Volume-based pricing tiers', 'b2b-sales-kit' ); ?></li>
			<li><strong><?php esc_html_e( 'BOGO Offers:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Buy X get Y free promotions', 'b2b-sales-kit' ); ?></li>
			<li><strong><?php esc_html_e( 'Required Multiples:', 'b2b-sales-kit' ); ?></strong> <?php esc_html_e( 'Force orders in specific increments', 'b2b-sales-kit' ); ?></li>
		</ul>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get best practices help content.
	 */
	private function get_help_best_practices_content() {
		ob_start();
		?>
		<h3><?php esc_html_e( 'Best Practices', 'b2b-sales-kit' ); ?></h3>
		
		<h4><?php esc_html_e( '📝 Rule Naming', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><?php esc_html_e( 'Use descriptive names: "B2B Volume Discount 15%" instead of "Rule 1"', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Include the target: "VIP Customers - 20% Off Electronics"', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Add date ranges: "Holiday Sale 2024 - 25% Off"', 'b2b-sales-kit' ); ?></li>
		</ul>

		<h4><?php esc_html_e( '🎯 Targeting Strategy', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><?php esc_html_e( 'Start with broad rules, then add specific exceptions', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Use customer groups for better organization', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Test rules with a small group before full deployment', 'b2b-sales-kit' ); ?></li>
		</ul>

		<h4><?php esc_html_e( '⚡ Performance Tips', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><?php esc_html_e( 'Use product categories instead of individual products when possible', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Limit the number of active rules (recommend < 50)', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Disable or delete unused rules', 'b2b-sales-kit' ); ?></li>
		</ul>

		<h4><?php esc_html_e( '🔄 Priority Management', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><?php esc_html_e( 'Higher numbers = higher priority', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Use increments of 10 (10, 20, 30) to leave room for adjustments', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Most specific rules should have highest priority', 'b2b-sales-kit' ); ?></li>
		</ul>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get troubleshooting help content.
	 */
	private function get_help_troubleshooting_content() {
		ob_start();
		?>
		<h3><?php esc_html_e( 'Common Issues & Solutions', 'b2b-sales-kit' ); ?></h3>
		
		<h4><?php esc_html_e( '❌ Rule Not Applying', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><?php esc_html_e( 'Check rule status is "Published"', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Verify user/group targeting is correct', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Ensure product is included in targeting', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Check if higher priority rule is overriding', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Clear any caching (if using cache plugins)', 'b2b-sales-kit' ); ?></li>
		</ul>

		<h4><?php esc_html_e( '⚠️ Wrong Discount Amount', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><?php esc_html_e( 'Verify rule value is entered correctly', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Check if multiple rules are stacking', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Ensure decimal format for currency (5.00 not 5)', 'b2b-sales-kit' ); ?></li>
		</ul>

		<h4><?php esc_html_e( '🔧 Testing Rules', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><?php esc_html_e( 'Use browser incognito mode to test different user types', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Create test customer accounts in different groups', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Check cart totals and product pages for pricing changes', 'b2b-sales-kit' ); ?></li>
		</ul>

		<h4><?php esc_html_e( '📞 Need More Help?', 'b2b-sales-kit' ); ?></h4>
		<p><?php esc_html_e( 'Contact support with:', 'b2b-sales-kit' ); ?></p>
		<ul>
			<li><?php esc_html_e( 'Rule configuration details', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Expected vs actual behavior', 'b2b-sales-kit' ); ?></li>
			<li><?php esc_html_e( 'Screenshots of the issue', 'b2b-sales-kit' ); ?></li>
		</ul>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get help sidebar content.
	 */
	private function get_help_sidebar_content() {
		ob_start();
		?>
		<h4><?php esc_html_e( 'Quick Links', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><a href="<?php echo admin_url( 'edit.php?post_type=b2bsk_price_rule' ); ?>"><?php esc_html_e( 'All Pricing Rules', 'b2b-sales-kit' ); ?></a></li>
			<li><a href="<?php echo admin_url( 'post-new.php?post_type=b2bsk_price_rule' ); ?>"><?php esc_html_e( 'Add New Rule', 'b2b-sales-kit' ); ?></a></li>
			<li><a href="<?php echo admin_url( 'edit.php?post_type=b2bsk_group' ); ?>"><?php esc_html_e( 'Customer Groups', 'b2b-sales-kit' ); ?></a></li>
		</ul>

		<h4><?php esc_html_e( 'Documentation', 'b2b-sales-kit' ); ?></h4>
		<ul>
			<li><a href="#" target="_blank"><?php esc_html_e( 'User Guide', 'b2b-sales-kit' ); ?></a></li>
			<li><a href="#" target="_blank"><?php esc_html_e( 'Video Tutorials', 'b2b-sales-kit' ); ?></a></li>
			<li><a href="#" target="_blank"><?php esc_html_e( 'Support Forum', 'b2b-sales-kit' ); ?></a></li>
		</ul>
		<?php
		return ob_get_clean();
	}

	/**
	 * Add custom filters to pricing rules list.
	 */
	public function add_pricing_rules_filters() {
		global $typenow;
		
		if ( 'b2bsk_price_rule' !== $typenow ) {
			return;
		}
		
		// Customer-specific rules filter
		echo '<select name="filter_customer_rules" id="filter_customer_rules">';
		echo '<option value="">' . esc_html__( 'All Rules', 'b2b-sales-kit' ) . '</option>';
		
		$current_filter = isset( $_GET['filter_customer_rules'] ) ? $_GET['filter_customer_rules'] : '';
		
		echo '<option value="customer_specific"' . selected( $current_filter, 'customer_specific', false ) . '>' . esc_html__( 'Customer-Specific Rules', 'b2b-sales-kit' ) . '</option>';
		echo '<option value="general_rules"' . selected( $current_filter, 'general_rules', false ) . '>' . esc_html__( 'General Rules', 'b2b-sales-kit' ) . '</option>';
		echo '</select>';
		
		// Created via filter
		echo '<select name="filter_created_via" id="filter_created_via">';
		echo '<option value="">' . esc_html__( 'All Sources', 'b2b-sales-kit' ) . '</option>';
		
		$current_source = isset( $_GET['filter_created_via'] ) ? $_GET['filter_created_via'] : '';
		
		echo '<option value="quickorder"' . selected( $current_source, 'quickorder', false ) . '>' . esc_html__( 'Created via QuickOrder', 'b2b-sales-kit' ) . '</option>';
		echo '<option value="quote_conversion"' . selected( $current_source, 'quote_conversion', false ) . '>' . esc_html__( 'Converted from Quote', 'b2b-sales-kit' ) . '</option>';
		echo '<option value="order_conversion"' . selected( $current_source, 'order_conversion', false ) . '>' . esc_html__( 'Converted from Order', 'b2b-sales-kit' ) . '</option>';
		echo '<option value="manual"' . selected( $current_source, 'manual', false ) . '>' . esc_html__( 'Manual Creation', 'b2b-sales-kit' ) . '</option>';
		echo '</select>';
		
		// User filter for customer-specific rules
		if ( $current_filter === 'customer_specific' ) {
			echo '<select name="filter_customer_user" id="filter_customer_user">';
			echo '<option value="">' . esc_html__( 'All Customers', 'b2b-sales-kit' ) . '</option>';
			
			$current_user = isset( $_GET['filter_customer_user'] ) ? absint( $_GET['filter_customer_user'] ) : 0;
			
			// Get users who have pricing rules
			global $wpdb;
			$users_with_rules = $wpdb->get_results( $wpdb->prepare(
				"SELECT DISTINCT pm.meta_value as user_id, u.display_name 
				FROM {$wpdb->postmeta} pm 
				INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID 
				INNER JOIN {$wpdb->users} u ON pm.meta_value = u.ID
				WHERE pm.meta_key = %s 
				AND p.post_type = %s 
				AND p.post_status = %s
				ORDER BY u.display_name ASC",
				'_b2bsk_rule_created_for_user',
				'b2bsk_price_rule',
				'publish'
			) );
			
			foreach ( $users_with_rules as $user ) {
				echo '<option value="' . esc_attr( $user->user_id ) . '"' . selected( $current_user, $user->user_id, false ) . '>' . esc_html( $user->display_name ) . '</option>';
			}
			
			echo '</select>';
		}
	}

	/**
	 * Apply custom filters to pricing rules query.
	 *
	 * @param WP_Query $query The WP_Query instance.
	 */
	public function filter_pricing_rules_query( $query ) {
		global $pagenow, $typenow;
		
		if ( 'edit.php' !== $pagenow || 'b2bsk_price_rule' !== $typenow || ! $query->is_main_query() ) {
			return;
		}
		
		$meta_query = array();
		
		// Customer-specific rules filter
		if ( isset( $_GET['filter_customer_rules'] ) && '' !== $_GET['filter_customer_rules'] ) {
			if ( 'customer_specific' === $_GET['filter_customer_rules'] ) {
				$meta_query[] = array(
					'key'     => '_b2bsk_applies_to_who_type',
					'value'   => 'users',
					'compare' => '=',
				);
			} elseif ( 'general_rules' === $_GET['filter_customer_rules'] ) {
				$meta_query[] = array(
					'relation' => 'OR',
					array(
						'key'     => '_b2bsk_applies_to_who_type',
						'value'   => 'users',
						'compare' => '!=',
					),
					array(
						'key'     => '_b2bsk_applies_to_who_type',
						'compare' => 'NOT EXISTS',
					),
				);
			}
		}
		
		// Created via filter
		if ( isset( $_GET['filter_created_via'] ) && '' !== $_GET['filter_created_via'] ) {
			$meta_query[] = array(
				'key'     => '_b2bsk_rule_created_via',
				'value'   => sanitize_text_field( $_GET['filter_created_via'] ),
				'compare' => '=',
			);
		}
		
		// Customer user filter
		if ( isset( $_GET['filter_customer_user'] ) && '' !== $_GET['filter_customer_user'] ) {
			$meta_query[] = array(
				'key'     => '_b2bsk_rule_created_for_user',
				'value'   => absint( $_GET['filter_customer_user'] ),
				'compare' => '=',
			);
		}
		
		if ( ! empty( $meta_query ) ) {
			$existing_meta_query = $query->get( 'meta_query' );
			if ( ! empty( $existing_meta_query ) ) {
				$meta_query = array_merge( $existing_meta_query, $meta_query );
			}
			$query->set( 'meta_query', $meta_query );
		}
	}

	/**
	 * Add bulk actions for pricing rules.
	 *
	 * @param array $actions Existing bulk actions.
	 * @return array Modified bulk actions.
	 */
	public function add_bulk_actions( $actions ) {
		$actions['enable_rules'] = __( 'Enable Rules', 'b2b-sales-kit' );
		$actions['disable_rules'] = __( 'Disable Rules', 'b2b-sales-kit' );
		return $actions;
	}

	/**
	 * Handle bulk actions for pricing rules.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $doaction    The action being taken.
	 * @param array  $post_ids    Array of post IDs.
	 * @return string Modified redirect URL.
	 */
	public function handle_bulk_actions( $redirect_to, $doaction, $post_ids ) {
		if ( ! in_array( $doaction, array( 'enable_rules', 'disable_rules' ) ) ) {
			return $redirect_to;
		}

		// Security check
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return $redirect_to;
		}

		$processed = 0;
		$new_status = ( 'enable_rules' === $doaction ) ? 'yes' : 'no';

		foreach ( $post_ids as $post_id ) {
			// Verify it's a pricing rule
			if ( 'b2bsk_price_rule' === get_post_type( $post_id ) ) {
				update_post_meta( $post_id, '_b2bsk_rule_enabled', $new_status );
				$processed++;
			}
		}

		// Clear pricing cache
		\B2BSalesKit\Core\B2BSK_Helper::clear_plugin_transients();

		// Add query args for notice
		$redirect_to = add_query_arg( array(
			'bulk_action' => $doaction,
			'processed'   => $processed,
		), $redirect_to );

		return $redirect_to;
	}

	/**
	 * Show admin notices for bulk actions.
	 */
	public function show_bulk_action_notices() {
		if ( ! isset( $_REQUEST['bulk_action'] ) || ! isset( $_REQUEST['processed'] ) ) {
			return;
		}

		$bulk_action = sanitize_text_field( $_REQUEST['bulk_action'] );
		$processed = absint( $_REQUEST['processed'] );

		if ( ! in_array( $bulk_action, array( 'enable_rules', 'disable_rules' ) ) || 0 === $processed ) {
			return;
		}

		$message = '';
		if ( 'enable_rules' === $bulk_action ) {
			/* translators: %d: number of rules enabled */
			$message = _n( '%d pricing rule enabled.', '%d pricing rules enabled.', $processed, 'b2b-sales-kit' );
		} elseif ( 'disable_rules' === $bulk_action ) {
			/* translators: %d: number of rules disabled */
			$message = _n( '%d pricing rule disabled.', '%d pricing rules disabled.', $processed, 'b2b-sales-kit' );
		}

		if ( $message ) {
			echo '<div class="notice notice-success is-dismissible">';
			echo '<p>' . sprintf( esc_html( $message ), esc_html( $processed ) ) . '</p>';
			echo '</div>';
		}
	}
}

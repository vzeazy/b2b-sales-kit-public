<?php
/**
 * User Profile Integration
 *
 * Adds B2B Sales Kit settings section to user profiles with B2B/B2C options,
 * group assignments, payment/shipping overrides, and custom field management.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Groups
 */

namespace B2BSalesKit\Modules\Groups;

/**
 * User profile integration class.
 */
class B2BSK_User_Profile_Integration {

	/**
	 * Initialize the user profile integration.
	 */
	public function init() {
		$this->init_hooks();
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Add B2B Sales Kit section to user profiles
		add_action( 'show_user_profile', array( $this, 'render_user_settings' ) );
		add_action( 'edit_user_profile', array( $this, 'render_user_settings' ) );
		add_action( 'user_new_form', array( $this, 'render_user_settings' ) );

		// Save user settings
		add_action( 'personal_options_update', array( $this, 'save_user_settings' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_user_settings' ) );
		add_action( 'user_register', array( $this, 'save_user_settings' ) );

		// Add admin columns to users list
		add_filter( 'manage_users_columns', array( $this, 'add_user_columns' ) );
		add_filter( 'manage_users_custom_column', array( $this, 'display_user_columns' ), 10, 3 );
		add_filter( 'manage_users_sortable_columns', array( $this, 'make_user_columns_sortable' ) );

		// Handle user list sorting
		add_action( 'pre_get_users', array( $this, 'handle_user_sorting' ) );

		// Enqueue admin scripts
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
	}

	/**
	 * Render B2B Sales Kit user settings section.
	 *
	 * @param WP_User $user User object.
	 */
	public function render_user_settings( $user ) {
		if ( ! current_user_can( 'edit_users' ) ) {
			return;
		}

		$user_id = isset( $user->ID ) ? $user->ID : 0;
		
		// Get user meta
		$is_b2b = get_user_meta( $user_id, '_b2bsk_is_b2b', true );
		$customer_group = get_user_meta( $user_id, '_b2bsk_group_id', true );
		// Backward compatibility
		if ( ! $customer_group ) {
			$customer_group = get_user_meta( $user_id, '_b2bsk_customergroup', true );
		}
		$account_type = get_user_meta( $user_id, '_b2bsk_account_type', true );
		$parent_account_id = get_user_meta( $user_id, '_b2bsk_parent_account_id', true );
		$account_approved = get_user_meta( $user_id, '_b2bsk_account_approved', true );
		$methods_override = get_user_meta( $user_id, '_b2bsk_user_methods_override', true );
		
		// Default values
		if ( '' === $is_b2b ) {
			$is_b2b = 'no';
		}
		if ( '' === $account_type ) {
			$account_type = 'main';
		}
		if ( '' === $account_approved ) {
			$account_approved = 'yes';
		}
		if ( '' === $methods_override ) {
			$methods_override = 'default';
		}

		wp_nonce_field( 'b2bsk_user_settings', 'b2bsk_user_settings_nonce' );
		?>
		<h3><?php esc_html_e( 'B2B Sales Kit User Settings', 'b2b-sales-kit' ); ?></h3>
		<table class="form-table">
			<?php if ( 'subaccount' === $account_type && $parent_account_id ) : ?>
				<!-- Subaccount Information -->
				<tr>
					<th><label><?php esc_html_e( 'Account Type', 'b2b-sales-kit' ); ?></label></th>
					<td>
						<?php
						$parent_user = get_user_by( 'ID', $parent_account_id );
						if ( $parent_user ) {
							printf(
								/* translators: %s: parent account link */
								__( 'This is a subaccount of %s', 'b2b-sales-kit' ),
								'<a href="' . esc_url( get_edit_user_link( $parent_account_id ) ) . '">' . esc_html( $parent_user->display_name ) . '</a>'
							);
						} else {
							esc_html_e( 'This is a subaccount (parent account not found)', 'b2b-sales-kit' );
						}
						?>
						<p class="description"><?php esc_html_e( 'Subaccounts inherit group settings from their parent account.', 'b2b-sales-kit' ); ?></p>
						
						<?php
						// Display subaccount permissions
						$permissions = array(
							'buy' => __( 'Can place orders', 'b2b-sales-kit' ),
							'buy_approval' => __( 'Orders require parent approval', 'b2b-sales-kit' ),
							'view_orders' => __( 'Can view all company orders', 'b2b-sales-kit' ),
							'view_offers' => __( 'Can view offers', 'b2b-sales-kit' ),
							'view_lists' => __( 'Can view lists', 'b2b-sales-kit' ),
						);
						
						echo '<div class="b2bsk-subaccount-permissions">';
						echo '<h4>' . esc_html__( 'Subaccount Permissions', 'b2b-sales-kit' ) . '</h4>';
						foreach ( $permissions as $perm_key => $perm_label ) {
							$perm_value = get_user_meta( $user_id, '_b2bsk_account_permission_' . $perm_key, true );
							$checked = 'yes' === $perm_value ? 'checked' : '';
							echo '<label>';
							echo '<input type="checkbox" name="_b2bsk_account_permission_' . esc_attr( $perm_key ) . '" value="yes" ' . $checked . '> ';
							echo esc_html( $perm_label );
							echo '</label><br>';
						}
						echo '</div>';
						?>
					</td>
				</tr>
				
				<?php
				// Show parent's group
				if ( $parent_user ) {
					$parent_group_id = get_user_meta( $parent_account_id, '_b2bsk_group_id', true );
					// Backward compatibility
					if ( ! $parent_group_id ) {
						$parent_group_id = get_user_meta( $parent_account_id, '_b2bsk_customergroup', true );
					}
					if ( $parent_group_id ) {
						$parent_group = get_post( $parent_group_id );
						if ( $parent_group ) {
							echo '<tr>';
							echo '<th><label>' . esc_html__( 'Parent Account Group', 'b2b-sales-kit' ) . '</label></th>';
							echo '<td>' . esc_html( $parent_group->post_title ) . '</td>';
							echo '</tr>';
						}
					}
				}
				?>
			<?php else : ?>
				<!-- Main Account Settings -->
				<tr>
					<th><label for="b2bsk_is_b2b"><?php esc_html_e( 'B2B/B2C User', 'b2b-sales-kit' ); ?></label></th>
					<td>
						<select name="_b2bsk_is_b2b" id="b2bsk_is_b2b">
							<option value="no"<?php selected( 'no', $is_b2b ); ?>><?php esc_html_e( 'B2C (Regular Customer)', 'b2b-sales-kit' ); ?></option>
							<option value="yes"<?php selected( 'yes', $is_b2b ); ?>><?php esc_html_e( 'B2B (Business Customer)', 'b2b-sales-kit' ); ?></option>
						</select>
					</td>
				</tr>

				<tr id="customer_group_row" style="display: <?php echo 'yes' === $is_b2b ? 'table-row' : 'none'; ?>;">
					<th><label for="b2bsk_customergroup"><?php esc_html_e( 'Customer Group', 'b2b-sales-kit' ); ?></label></th>
					<td>
						<select name="_b2bsk_customergroup" id="b2bsk_customergroup">
							<option value=""><?php esc_html_e( 'No Group', 'b2b-sales-kit' ); ?></option>
							<?php
							$groups = get_posts( array(
								'post_type'      => 'b2bsk_group',
								'post_status'    => 'publish',
								'posts_per_page' => -1,
								'orderby'        => 'title',
								'order'          => 'ASC',
							) );

							foreach ( $groups as $group ) {
								echo '<option value="' . esc_attr( $group->ID ) . '"' . selected( $group->ID, $customer_group, false ) . '>' . esc_html( $group->post_title ) . '</option>';
							}
							?>
						</select>
						<?php
						$pending_group = get_user_meta( $user_id, '_b2bsk_pending_approval_group', true );
						if ( '' !== $pending_group && ! $customer_group ) :
							$pending_label = 'b2c' === $pending_group ? __( 'B2C', 'b2b-sales-kit' ) : get_the_title( absint( $pending_group ) );
							?>
							<p class="description">
								<?php
								/* translators: %s: customer group name */
								printf( esc_html__( 'Requested group: %s. It is assigned when the account is approved (unless you choose a group here).', 'b2b-sales-kit' ), esc_html( $pending_label ) );
								?>
							</p>
						<?php endif; ?>
					</td>
				</tr>

				<!-- User-Specific Payment/Shipping Methods -->
				<tr id="user_methods_row" style="display: <?php echo 'yes' === $is_b2b ? 'table-row' : 'none'; ?>;">
					<th><label><?php esc_html_e( 'Payment/Shipping Methods', 'b2b-sales-kit' ); ?></label></th>
					<td>
						<select name="_b2bsk_user_methods_override" id="user_methods_override">
							<option value="default"<?php selected( 'default', $methods_override ); ?>><?php esc_html_e( 'Use Group Settings', 'b2b-sales-kit' ); ?></option>
							<option value="manual"<?php selected( 'manual', $methods_override ); ?>><?php esc_html_e( 'Manual Override', 'b2b-sales-kit' ); ?></option>
						</select>
						
						<div id="user_methods_manual" style="display: <?php echo 'manual' === $methods_override ? 'block' : 'none'; ?>; margin-top: 10px;">
							<div class="b2bsk-methods-section">
								<h4><?php esc_html_e( 'Shipping Methods', 'b2b-sales-kit' ); ?></h4>
								<?php
								if ( class_exists( 'WC' ) && WC()->shipping ) {
									$shipping_methods = WC()->shipping->get_shipping_methods();
									foreach ( $shipping_methods as $method_id => $method ) {
										$meta_key = '_b2bsk_user_shipping_method_' . $method_id;
										$checked = get_user_meta( $user_id, $meta_key, true );
										if ( '' === $checked ) {
											$checked = 'yes';
										}
										
										echo '<label>';
										echo '<input type="checkbox" name="' . esc_attr( $meta_key ) . '" value="yes"' . checked( 'yes', $checked, false ) . '> ';
										echo esc_html( $method->get_method_title() );
										echo '</label><br>';
									}
								}
								?>
							</div>
							
							<div class="b2bsk-methods-section">
								<h4><?php esc_html_e( 'Payment Methods', 'b2b-sales-kit' ); ?></h4>
								<?php
								if ( class_exists( 'WC' ) && WC()->payment_gateways ) {
									$payment_gateways = WC()->payment_gateways->payment_gateways();
									foreach ( $payment_gateways as $gateway_id => $gateway ) {
										$meta_key = '_b2bsk_user_payment_method_' . $gateway_id;
										$checked = get_user_meta( $user_id, $meta_key, true );
										if ( '' === $checked ) {
											$checked = 'yes';
										}
										
										echo '<label>';
										echo '<input type="checkbox" name="' . esc_attr( $meta_key ) . '" value="yes"' . checked( 'yes', $checked, false ) . '> ';
										echo esc_html( $gateway->get_title() );
										echo '</label><br>';
									}
								}
								?>
							</div>
						</div>
					</td>
				</tr>
			<?php endif; ?>

			<!-- Account Approval Status -->
			<tr>
				<th><label for="b2bsk_account_approved"><?php esc_html_e( 'Account Approval Status', 'b2b-sales-kit' ); ?></label></th>
				<td>
					<select name="_b2bsk_account_approved" id="b2bsk_account_approved">
						<option value="yes"<?php selected( 'yes', $account_approved ); ?>><?php esc_html_e( 'Approved', 'b2b-sales-kit' ); ?></option>
						<option value="no"<?php selected( 'no', $account_approved ); ?>><?php esc_html_e( 'Rejected', 'b2b-sales-kit' ); ?></option>
						<option value="pending"<?php selected( 'pending', $account_approved ); ?>><?php esc_html_e( 'Pending Approval', 'b2b-sales-kit' ); ?></option>
					</select>
					
					<?php if ( 'pending' === $account_approved || 'no' === $account_approved ) : ?>
						<div id="approval_actions" style="margin-top: 10px;">
							<button type="button" id="approve_user" class="button button-primary"><?php esc_html_e( 'Approve User', 'b2b-sales-kit' ); ?></button>
							<button type="button" id="reject_user" class="button"><?php esc_html_e( 'Reject User', 'b2b-sales-kit' ); ?></button>
						</div>
					<?php endif; ?>
				</td>
			</tr>

			<!-- Custom Registration Fields -->
			<?php $this->render_custom_registration_fields( $user_id ); ?>
			
			<!-- Custom Pricing Rules -->
			<?php $this->render_custom_pricing_section( $user_id ); ?>
		</table>

		<script>
			jQuery(document).ready(function($) {
				// Show/hide customer group based on B2B selection
				$('#b2bsk_is_b2b').change(function() {
					if ($(this).val() === 'yes') {
						$('#customer_group_row, #user_methods_row').show();
					} else {
						$('#customer_group_row, #user_methods_row').hide();
					}
				});
				
				// Show/hide manual methods based on override selection
				$('#user_methods_override').change(function() {
					if ($(this).val() === 'manual') {
						$('#user_methods_manual').show();
					} else {
						$('#user_methods_manual').hide();
					}
				});
				
				// Approval actions
				$('#approve_user').click(function() {
					$('#b2bsk_account_approved').val('yes');
					$('#approval_actions').hide();
				});
				
				$('#reject_user').click(function() {
					$('#b2bsk_account_approved').val('no');
					$('#approval_actions').hide();
				});
			});
		</script>
		<?php
	}

	/**
	 * Get a custom field's choices as value => label pairs.
	 *
	 * Reads the legacy comma-separated `_b2bsk_field_user_choices` when set,
	 * otherwise the choices the field editor saves (`_b2bsk_field_options`
	 * or the settings JSON) through the Custom Field model.
	 *
	 * @param \WP_Post $field Custom field post.
	 * @return array
	 */
	private function get_custom_field_choices( $field ) {
		$choices      = array();
		$user_choices = get_post_meta( $field->ID, '_b2bsk_field_user_choices', true );

		if ( is_string( $user_choices ) && '' !== trim( $user_choices ) ) {
			$choices = array_map( 'trim', explode( ',', $user_choices ) );
		} elseif ( class_exists( '\B2BSalesKit\Modules\CustomFields\Core\B2BSK_Custom_Field' ) ) {
			try {
				$choices = ( new \B2BSalesKit\Modules\CustomFields\Core\B2BSK_Custom_Field( $field ) )->get_choices();
			} catch ( \InvalidArgumentException $e ) {
				$choices = array();
			}
		}

		$options = array();
		foreach ( (array) $choices as $value => $label ) {
			$options[ is_int( $value ) ? (string) $label : (string) $value ] = (string) $label;
		}
		return $options;
	}

	/**
	 * Render custom registration fields.
	 *
	 * @param int $user_id User ID.
	 */
	private function render_custom_registration_fields( $user_id ) {
		// Get editable registration fields via unified Custom Fields module
		$fields = array();
		
		// Route through unified Custom Fields module if available
		if ( function_exists( 'b2bsk' ) ) {
			$custom_fields_module = b2bsk()->get_core()->get_module( 'custom_fields' );
			if ( $custom_fields_module && method_exists( $custom_fields_module, 'get_fields_for_context' ) ) {
				$fields = $custom_fields_module->get_fields_for_context( 'registration', $user_id );
			}
		}
		
		// Fallback: Get fields directly from unified CPT
		if ( empty( $fields ) ) {
			$fields = get_posts( array(
				'post_type'      => 'b2bsk_custom_field',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'meta_value_num',
				'meta_key'       => '_b2bsk_field_sort_order',
				'order'          => 'ASC',
				'meta_query'     => array(
					array(
						'key'     => '_b2bsk_field_context',
						'value'   => 'registration',
						'compare' => '=',
					),
				),
			) );
		}

		if ( empty( $fields ) ) {
			return;
		}

		echo '<tr>';
		echo '<th colspan="2"><h3>' . esc_html__( 'Custom Registration Fields', 'b2b-sales-kit' ) . '</h3></th>';
		echo '</tr>';

		foreach ( $fields as $field ) {
			// Use unified meta key structure
			$field_label = get_post_meta( $field->ID, '_b2bsk_field_label', true ) ?: $field->post_title;
			$field_type = get_post_meta( $field->ID, '_b2bsk_field_type', true );
			$editable = get_post_meta( $field->ID, '_b2bsk_field_editable', true );
			$choices = $this->get_custom_field_choices( $field );
			
			$field_value = get_user_meta( $user_id, '_b2bsk_field_' . $field->ID, true );
			
			echo '<tr>';
			echo '<th><label>' . esc_html( $field_label ) . '</label></th>';
			echo '<td>';
			
			if ( 'yes' === $editable ) {
				// Render editable field
				$field_name = '_b2bsk_field_' . $field->ID;
				
				switch ( $field_type ) {
					case 'text':
					case 'email':
					case 'tel':
					case 'number':
					case 'date':
					case 'time':
						echo '<input type="' . esc_attr( $field_type ) . '" name="' . esc_attr( $field_name ) . '" value="' . esc_attr( $field_value ) . '" class="regular-text">';
						break;
						
					case 'textarea':
						echo '<textarea name="' . esc_attr( $field_name ) . '" rows="3" class="regular-text">' . esc_textarea( $field_value ) . '</textarea>';
						break;
						
					case 'select':
						echo '<select name="' . esc_attr( $field_name ) . '">';
						echo '<option value="">' . esc_html__( 'Please select...', 'b2b-sales-kit' ) . '</option>';
						
						foreach ( $choices as $choice => $choice_label ) {
							echo '<option value="' . esc_attr( $choice ) . '"' . selected( (string) $choice, $field_value, false ) . '>' . esc_html( $choice_label ) . '</option>';
						}
						echo '</select>';
						break;
						
					case 'radio':
						foreach ( $choices as $choice => $choice_label ) {
							echo '<label><input type="radio" name="' . esc_attr( $field_name ) . '" value="' . esc_attr( $choice ) . '"' . checked( (string) $choice, $field_value, false ) . '> ' . esc_html( $choice_label ) . '</label><br>';
						}
						break;
						
					case 'checkboxes':
						$selected_values = is_array( $field_value ) ? $field_value : explode( ', ', (string) $field_value );
						foreach ( $choices as $choice => $choice_label ) {
							echo '<label><input type="checkbox" name="' . esc_attr( $field_name ) . '[]" value="' . esc_attr( $choice ) . '"' . ( in_array( (string) $choice, $selected_values, true ) ? ' checked' : '' ) . '> ' . esc_html( $choice_label ) . '</label><br>';
						}
						break;
						
					default:
						echo '<input type="text" name="' . esc_attr( $field_name ) . '" value="' . esc_attr( $field_value ) . '" class="regular-text">';
						break;
				}
			} else {
				// Display read-only field
				if ( 'file' === $field_type && filter_var( $field_value, FILTER_VALIDATE_URL ) ) {
					echo '<a href="' . esc_url( $field_value ) . '" target="_blank">' . esc_html__( 'View File', 'b2b-sales-kit' ) . '</a>';
				} else {
					echo esc_html( $field_value );
				}
				echo '<p class="description">' . esc_html__( 'This field is not editable after registration.', 'b2b-sales-kit' ) . '</p>';
			}
			
			echo '</td>';
			echo '</tr>';
		}
	}

	/**
	 * Save user settings.
	 *
	 * @param int $user_id User ID.
	 */
	public function save_user_settings( $user_id ) {
		// Verify nonce
		if ( ! isset( $_POST['b2bsk_user_settings_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_user_settings_nonce'], 'b2bsk_user_settings' ) ) {
			return;
		}

		// Check permissions
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}

		$previous_group = get_user_meta( $user_id, '_b2bsk_group_id', true );
		// Backward compatibility
		if ( ! $previous_group ) {
			$previous_group = get_user_meta( $user_id, '_b2bsk_customergroup', true );
		}
		$previous_b2b_status = get_user_meta( $user_id, '_b2bsk_is_b2b', true );

		// Save B2B/B2C status
		$is_b2b = isset( $_POST['_b2bsk_is_b2b'] ) ? sanitize_text_field( $_POST['_b2bsk_is_b2b'] ) : 'no';
		update_user_meta( $user_id, '_b2bsk_is_b2b', $is_b2b );

		// Save customer group
		$customer_group = isset( $_POST['_b2bsk_customergroup'] ) ? sanitize_text_field( $_POST['_b2bsk_customergroup'] ) : '';
		if ( 'yes' === $is_b2b ) {
			update_user_meta( $user_id, '_b2bsk_group_id', $customer_group );
			// Also save to old meta key for backward compatibility
			update_user_meta( $user_id, '_b2bsk_customergroup', $customer_group );
		} else {
			delete_user_meta( $user_id, '_b2bsk_group_id' );
			delete_user_meta( $user_id, '_b2bsk_customergroup' );
		}

		// Save account approval status
		$account_approved = isset( $_POST['_b2bsk_account_approved'] ) ? sanitize_text_field( $_POST['_b2bsk_account_approved'] ) : 'yes';
		update_user_meta( $user_id, '_b2bsk_account_approved', $account_approved );

		// Save methods override
		$methods_override = isset( $_POST['_b2bsk_user_methods_override'] ) ? sanitize_text_field( $_POST['_b2bsk_user_methods_override'] ) : 'default';
		update_user_meta( $user_id, '_b2bsk_user_methods_override', $methods_override );

		// Save shipping methods (if manual override)
		if ( 'manual' === $methods_override && class_exists( 'WC' ) && WC()->shipping ) {
			$shipping_methods = WC()->shipping->get_shipping_methods();
			foreach ( $shipping_methods as $method_id => $method ) {
				$meta_key = '_b2bsk_user_shipping_method_' . $method_id;
				$value = isset( $_POST[ $meta_key ] ) ? 'yes' : 'no';
				update_user_meta( $user_id, $meta_key, $value );
			}
		}

		// Save payment methods (if manual override)
		if ( 'manual' === $methods_override && class_exists( 'WC' ) && WC()->payment_gateways ) {
			$payment_gateways = WC()->payment_gateways->payment_gateways();
			foreach ( $payment_gateways as $gateway_id => $gateway ) {
				$meta_key = '_b2bsk_user_payment_method_' . $gateway_id;
				$value = isset( $_POST[ $meta_key ] ) ? 'yes' : 'no';
				update_user_meta( $user_id, $meta_key, $value );
			}
		}

		// Save subaccount permissions
		$permissions = array( 'buy', 'buy_approval', 'view_orders', 'view_offers', 'view_lists' );
		foreach ( $permissions as $permission ) {
			$meta_key = '_b2bsk_account_permission_' . $permission;
			$value = isset( $_POST[ $meta_key ] ) ? 'yes' : 'no';
			update_user_meta( $user_id, $meta_key, $value );
		}

		// Save custom registration fields via unified Custom Fields module
		$fields = array();
		
		// Route through unified Custom Fields module if available
		if ( function_exists( 'b2bsk' ) ) {
			$custom_fields_module = b2bsk()->get_core()->get_module( 'custom_fields' );
			if ( $custom_fields_module && method_exists( $custom_fields_module, 'get_editable_fields_for_context' ) ) {
				$fields = $custom_fields_module->get_editable_fields_for_context( 'registration' );
			}
		}
		
		// Fallback: Get editable fields directly from unified CPT
		if ( empty( $fields ) ) {
			$fields = get_posts( array(
				'post_type'      => 'b2bsk_custom_field',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'     => '_b2bsk_field_context',
						'value'   => 'registration',
						'compare' => '=',
					),
					array(
						'key'     => '_b2bsk_field_editable',
						'value'   => 'yes',
						'compare' => '=',
					),
				),
			) );
		}

		foreach ( $fields as $field ) {
			$field_name = '_b2bsk_field_' . $field->ID;
			$field_type = get_post_meta( $field->ID, '_b2bsk_field_type', true );
			
			if ( isset( $_POST[ $field_name ] ) ) {
				$value = $_POST[ $field_name ];
				
				if ( is_array( $value ) ) {
					$value = array_map( 'sanitize_text_field', $value );
					$value = implode( ', ', $value );
				} else {
					$value = sanitize_text_field( $value );
				}
				
				update_user_meta( $user_id, $field_name, $value );
			}
		}

		// Clear caches if group or B2B status changed
		if ( $customer_group !== $previous_group || $is_b2b !== $previous_b2b_status ) {
			if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
				b2bsk()->get_core()->get_helper()->clear_plugin_transients();
			}
		}

		// Handle WordPress role integration
		$this->handle_wp_role_integration( $user_id, $is_b2b, $customer_group );
	}

	/**
	 * Handle WordPress role integration.
	 *
	 * @param int    $user_id       User ID.
	 * @param string $is_b2b        B2B status.
	 * @param string $customer_group Customer group ID.
	 */
	private function handle_wp_role_integration( $user_id, $is_b2b, $customer_group ) {
		$settings = get_option( 'b2b_sales_kit_settings', array() );
		if ( empty( $settings['use_wp_roles_for_groups'] ) ) {
			return;
		}

		$user = get_user_by( 'ID', $user_id );
		if ( ! $user ) {
			return;
		}

		// Remove existing B2B Sales Kit group roles
		$all_roles = $user->roles;
		foreach ( $all_roles as $role ) {
			if ( strpos( $role, 'b2bsk_group_' ) === 0 ) {
				$user->remove_role( $role );
			}
		}

		// Add new group role if B2B and has group
		if ( 'yes' === $is_b2b && $customer_group ) {
			$group_role = 'b2bsk_group_' . $customer_group;
			if ( get_role( $group_role ) ) {
				$user->add_role( $group_role );
			}
		}
	}

	/**
	 * Add columns to users list.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_user_columns( $columns ) {
		$new_columns = array();
		
		// Add existing columns
		foreach ( $columns as $key => $value ) {
			$new_columns[ $key ] = $value;
			
			// Add our columns after email
			if ( 'email' === $key ) {
				$new_columns['b2bsk_company'] = __( 'Company', 'b2b-sales-kit' );
				$new_columns['b2bsk_group'] = __( 'Customer Group', 'b2b-sales-kit' );
				$new_columns['b2bsk_approval'] = __( 'Pending Approval', 'b2b-sales-kit' );
			}
		}
		
		return $new_columns;
	}

	/**
	 * Display custom user columns.
	 *
	 * @param string $value       Column value.
	 * @param string $column_name Column name.
	 * @param int    $user_id     User ID.
	 * @return string Column content.
	 */
	public function display_user_columns( $value, $column_name, $user_id ) {
		switch ( $column_name ) {
			case 'b2bsk_company':
				$company = get_user_meta( $user_id, 'billing_company', true );
				return esc_html( $company );
				
			case 'b2bsk_group':
				$is_b2b = get_user_meta( $user_id, '_b2bsk_is_b2b', true );
				if ( 'yes' === $is_b2b ) {
					$group_id = get_user_meta( $user_id, '_b2bsk_group_id', true );
					// Backward compatibility
					if ( ! $group_id ) {
						$group_id = get_user_meta( $user_id, '_b2bsk_customergroup', true );
					}
					if ( $group_id ) {
						$group = get_post( $group_id );
						return $group ? esc_html( $group->post_title ) : esc_html__( 'Deleted Group', 'b2b-sales-kit' );
					}
					return esc_html__( 'No Group', 'b2b-sales-kit' );
				}
				return esc_html__( 'B2C', 'b2b-sales-kit' );
				
			case 'b2bsk_approval':
				$approval = get_user_meta( $user_id, '_b2bsk_account_approved', true );
				if ( 'pending' === $approval ) {
					return '<span style="color: orange;">' . esc_html__( 'Pending', 'b2b-sales-kit' ) . '</span>';
				} elseif ( 'no' === $approval ) {
					return '<span style="color: red;">' . esc_html__( 'Rejected', 'b2b-sales-kit' ) . '</span>';
				}
				return '<span style="color: green;">' . esc_html__( 'Approved', 'b2b-sales-kit' ) . '</span>';
		}
		
		return $value;
	}

	/**
	 * Make user columns sortable.
	 *
	 * @param array $columns Sortable columns.
	 * @return array Modified columns.
	 */
	public function make_user_columns_sortable( $columns ) {
		$columns['b2bsk_company'] = 'company';
		$columns['b2bsk_group'] = 'customer_group';
		$columns['b2bsk_approval'] = 'approval_status';
		return $columns;
	}

	/**
	 * Handle user list sorting.
	 *
	 * @param WP_User_Query $query User query object.
	 */
	public function handle_user_sorting( $query ) {
		if ( ! is_admin() ) {
			return;
		}

		$orderby = $query->get( 'orderby' );

		switch ( $orderby ) {
			case 'company':
				$query->set( 'meta_key', 'billing_company' );
				$query->set( 'orderby', 'meta_value' );
				break;
				
			case 'customer_group':
				$query->set( 'meta_key', '_b2bsk_group_id' );
				$query->set( 'orderby', 'meta_value_num' );
				break;
				
			case 'approval_status':
				$query->set( 'meta_key', '_b2bsk_account_approved' );
				$query->set( 'orderby', 'meta_value' );
				break;
		}
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_admin_scripts( $hook_suffix ) {
		if ( 'user-edit.php' === $hook_suffix || 'profile.php' === $hook_suffix || 'user-new.php' === $hook_suffix ) {
			wp_add_inline_style( 'wp-admin', '
				.b2bsk-methods-section {
					margin: 10px 0;
					padding: 10px;
					border: 1px solid #ddd;
					background: #f9f9f9;
				}
				.b2bsk-methods-section h4 {
					margin: 0 0 10px 0;
				}
				.b2bsk-subaccount-permissions {
					margin-top: 10px;
					padding: 10px;
					border: 1px solid #ddd;
					background: #f9f9f9;
				}
				.b2bsk-subaccount-permissions h4 {
					margin: 0 0 10px 0;
				}
			' );
		}
	}

	/**
	 * Render custom pricing section for user profile.
	 *
	 * @param int $user_id User ID.
	 */
	private function render_custom_pricing_section( $user_id ) {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! $user_id ) {
			return;
		}

		// Get pricing summary using our helper function
		if ( ! class_exists( '\B2BSalesKit\Core\B2BSK_Helper' ) ) {
			return;
		}

		$pricing_summary = \B2BSalesKit\Core\B2BSK_Helper::get_user_custom_pricing_summary( $user_id );
		
		echo '<tr>';
		echo '<th colspan="2"><h3>' . esc_html__( 'Custom Pricing Rules', 'b2b-sales-kit' ) . '</h3></th>';
		echo '</tr>';
		
		echo '<tr>';
		echo '<th><label>' . esc_html__( 'Pricing Summary', 'b2b-sales-kit' ) . '</label></th>';
		echo '<td>';
		
		if ( $pricing_summary['total_rules'] > 0 ) {
			echo '<div class="pricing-summary">';
			echo '<p>';
			echo '<strong>' . esc_html( $pricing_summary['total_rules'] ) . '</strong> ';
			esc_html_e( 'active pricing rules covering', 'b2b-sales-kit' );
			echo ' <strong>' . esc_html( $pricing_summary['total_products'] ) . '</strong> ';
			esc_html_e( 'products', 'b2b-sales-kit' );
			echo '</p>';
			
			if ( $pricing_summary['total_savings'] > 0 ) {
				echo '<p>';
				esc_html_e( 'Total potential savings:', 'b2b-sales-kit' );
				echo ' <strong class="savings-amount">' . wc_price( $pricing_summary['total_savings'] ) . '</strong>';
				echo '</p>';
			}
			
			// Quick links
			echo '<p class="actions">';
			
			// Filter URL for customer-specific rules
			$view_rules_url = add_query_arg(
				array(
					'post_type' => 'b2bsk_price_rule',
					'meta_key' => '_b2bsk_rule_created_for_user',
					'meta_value' => $user_id,
				),
				admin_url( 'edit.php' )
			);
			
			echo '<a href="' . esc_url( $view_rules_url ) . '" class="button button-secondary">';
			esc_html_e( 'View All Rules', 'b2b-sales-kit' );
			echo '</a> ';
			
			// Quick order link
			$quickorder_url = add_query_arg(
				array(
					'page' => 'b2b-sales-kit-create-order',
					'customer_id' => $user_id,
				),
				admin_url( 'admin.php' )
			);
			
			echo '<a href="' . esc_url( $quickorder_url ) . '" class="button button-primary">';
			esc_html_e( 'Create Order', 'b2b-sales-kit' );
			echo '</a>';
			echo '</p>';
			
			// Recent rules preview
			if ( ! empty( $pricing_summary['rules'] ) ) {
				$recent_rules = array_slice( $pricing_summary['rules'], 0, 3 );
				echo '<div class="recent-rules" style="margin-top: 15px;">';
				echo '<strong>' . esc_html__( 'Recent Rules:', 'b2b-sales-kit' ) . '</strong>';
				echo '<ul style="margin: 5px 0 0 20px; font-size: 12px;">';
				foreach ( $recent_rules as $rule ) {
					$rule_url = admin_url( 'post.php?post=' . $rule['id'] . '&action=edit' );
					echo '<li>';
					echo '<a href="' . esc_url( $rule_url ) . '" target="_blank">' . esc_html( $rule['name'] ) . '</a>';
					if ( 'fixed_price' === $rule['type'] ) {
						echo ' - ' . wc_price( $rule['value'] );
					}
					echo ' <span style="color: #666;">(' . esc_html( date( 'M j, Y', strtotime( $rule['created_date'] ) ) ) . ')</span>';
					echo '</li>';
				}
				echo '</ul>';
				if ( count( $pricing_summary['rules'] ) > 3 ) {
					echo '<p style="margin: 5px 0 0 0; font-size: 11px; color: #666;">';
					printf( 
						esc_html__( '...and %d more rules', 'b2b-sales-kit' ),
						count( $pricing_summary['rules'] ) - 3
					);
					echo '</p>';
				}
				echo '</div>';
			}
			echo '</div>';
			
		} else {
			echo '<p>' . esc_html__( 'No custom pricing rules found.', 'b2b-sales-kit' ) . '</p>';
			echo '<p>';
			
			// Quick order link for new pricing
			$quickorder_url = add_query_arg(
				array(
					'page' => 'b2b-sales-kit-create-order',
					'customer_id' => $user_id,
				),
				admin_url( 'admin.php' )
			);
			
			echo '<a href="' . esc_url( $quickorder_url ) . '" class="button button-primary">';
			esc_html_e( 'Create Custom Order', 'b2b-sales-kit' );
			echo '</a>';
			echo '</p>';
		}
		
		echo '</td>';
		echo '</tr>';
		
		// Add some CSS for better styling
		echo '<style>';
		echo '.pricing-summary { padding: 10px; background: #f0f8ff; border: 1px solid #b3d9ff; border-radius: 4px; }';
		echo '.pricing-summary .savings-amount { color: #46b450; }';
		echo '.pricing-summary .actions { margin-top: 10px; }';
		echo '.pricing-summary .actions .button { margin-right: 5px; }';
		echo '.recent-rules { background: #f9f9f9; padding: 8px; border-radius: 3px; }';
		echo '</style>';
	}
}
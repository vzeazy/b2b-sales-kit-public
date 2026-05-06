<?php
/**
 * Coupon Enhancements Module
 *
 * Extends WooCommerce coupons with B2B-specific functionality.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Coupons
 */

namespace B2BSalesKit\Modules\Coupons;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Coupon Enhancements Module Class
 */
class B2BSK_Module_Coupons {

	/**
	 * Initialize the module.
	 */
	public function init() {
		// Add metaboxes to coupon edit screen.
		add_action( 'add_meta_boxes', array( $this, 'add_coupon_metaboxes' ) );
		
		// Save coupon meta data.
		add_action( 'save_post_shop_coupon', array( $this, 'save_coupon_meta' ), 10, 2 );
		
		// Coupon validation.
		add_filter( 'woocommerce_coupon_is_valid', array( $this, 'validate_coupon_user_restrictions' ), 10, 2 );
		
		// Coupon amount override.
		add_filter( 'woocommerce_coupon_get_amount', array( $this, 'override_coupon_amount' ), 10, 2 );
		
		// Enqueue admin scripts.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
	}

	/**
	 * Add metaboxes to coupon edit screen.
	 */
	public function add_coupon_metaboxes() {
		add_meta_box(
			'b2bsk-coupon-restrictions',
			__( 'B2B Sales Kit User Restrictions', 'b2b-sales-kit' ),
			array( $this, 'coupon_restrictions_metabox' ),
			'shop_coupon',
			'normal',
			'default'
		);

		add_meta_box(
			'b2bsk-coupon-group-amounts',
			__( 'B2B Sales Kit Group-Specific Amounts', 'b2b-sales-kit' ),
			array( $this, 'coupon_group_amounts_metabox' ),
			'shop_coupon',
			'normal',
			'default'
		);
	}

	/**
	 * Coupon restrictions metabox.
	 *
	 * @param \WP_Post $post Coupon post object.
	 */
	public function coupon_restrictions_metabox( $post ) {
		wp_nonce_field( 'b2bsk_coupon_meta', 'b2bsk_coupon_meta_nonce' );

		$allowed_options = get_post_meta( $post->ID, '_b2bsk_coupon_allowed_options', true );
		if ( ! $allowed_options ) {
			$allowed_options = '';
		}

		?>
		<div class="options_group">
			<p class="form-field">
				<label for="b2bsk_coupon_allowed_options"><?php esc_html_e( 'Allowed User Types/Groups', 'b2b-sales-kit' ); ?></label>
				<textarea name="b2bsk_coupon_allowed_options" id="b2bsk_coupon_allowed_options" class="short" rows="3" placeholder="<?php esc_attr_e( 'Enter allowed options (one per line)', 'b2b-sales-kit' ); ?>"><?php echo esc_textarea( $allowed_options ); ?></textarea>
				<?php echo wc_help_tip( __( 'Specify who can use this coupon. Enter one per line: "b2c" for B2C users, "b2b" for all B2B users, "loggedout" for guests, "b2bsk_group_123" for specific group ID, or leave empty to allow all users.', 'b2b-sales-kit' ) ); ?>
			</p>
			<div class="b2bsk-allowed-options-help">
				<h4><?php esc_html_e( 'Available Options:', 'b2b-sales-kit' ); ?></h4>
				<ul>
					<li><code>b2c</code> - <?php esc_html_e( 'B2C (regular) users only', 'b2b-sales-kit' ); ?></li>
					<li><code>b2b</code> - <?php esc_html_e( 'All B2B users', 'b2b-sales-kit' ); ?></li>
					<li><code>loggedout</code> - <?php esc_html_e( 'Guest users only', 'b2b-sales-kit' ); ?></li>
					<li><code>b2bsk_group_123</code> - <?php esc_html_e( 'Specific group (replace 123 with group ID)', 'b2b-sales-kit' ); ?></li>
				</ul>
				<p class="description"><?php esc_html_e( 'Leave empty to allow all users. Enter multiple options on separate lines.', 'b2b-sales-kit' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Coupon group amounts metabox.
	 *
	 * @param \WP_Post $post Coupon post object.
	 */
	public function coupon_group_amounts_metabox( $post ) {
		$group_amounts = get_post_meta( $post->ID, '_b2bsk_coupon_group_amounts', true );
		if ( ! is_array( $group_amounts ) ) {
			$group_amounts = array();
		}

		// Get available groups.
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );

		?>
		<div class="options_group">
			<div class="b2bsk-group-amounts-container">
				<p><?php esc_html_e( 'Set different coupon amounts for specific B2B groups. This overrides the default coupon amount.', 'b2b-sales-kit' ); ?></p>
				
				<div id="b2bsk-group-amounts-list">
					<?php foreach ( $group_amounts as $index => $amount_data ) : ?>
						<div class="b2bsk-group-amount-row" data-index="<?php echo esc_attr( $index ); ?>">
							<select name="b2bsk_coupon_group_amounts[<?php echo esc_attr( $index ); ?>][group_id]" class="group-select">
								<option value=""><?php esc_html_e( 'Select Group...', 'b2b-sales-kit' ); ?></option>
								<?php foreach ( $groups as $group ) : ?>
									<option value="<?php echo esc_attr( $group->ID ); ?>" <?php selected( $amount_data['group_id'], $group->ID ); ?>>
										<?php echo esc_html( $group->post_title ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<input type="number" name="b2bsk_coupon_group_amounts[<?php echo esc_attr( $index ); ?>][amount]" value="<?php echo esc_attr( $amount_data['amount'] ); ?>" placeholder="<?php esc_attr_e( 'Amount', 'b2b-sales-kit' ); ?>" step="0.01" min="0" />
							<button type="button" class="button remove-group-amount"><?php esc_html_e( 'Remove', 'b2b-sales-kit' ); ?></button>
						</div>
					<?php endforeach; ?>
				</div>
				
				<button type="button" id="add-group-amount" class="button"><?php esc_html_e( 'Add Group Amount', 'b2b-sales-kit' ); ?></button>
			</div>
		</div>
		<?php
	}

	/**
	 * Save coupon meta data.
	 *
	 * @param int      $post_id Coupon post ID.
	 * @param \WP_Post $post    Coupon post object.
	 */
	public function save_coupon_meta( $post_id, $post ) {
		// Check nonce.
		if ( ! isset( $_POST['b2bsk_coupon_meta_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_coupon_meta_nonce'], 'b2bsk_coupon_meta' ) ) {
			return;
		}

		// Check permissions.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Save allowed options.
		if ( isset( $_POST['b2bsk_coupon_allowed_options'] ) ) {
			$allowed_options = sanitize_textarea_field( $_POST['b2bsk_coupon_allowed_options'] );
			update_post_meta( $post_id, '_b2bsk_coupon_allowed_options', $allowed_options );
		}

		// Save group amounts.
		if ( isset( $_POST['b2bsk_coupon_group_amounts'] ) && is_array( $_POST['b2bsk_coupon_group_amounts'] ) ) {
			$group_amounts = array();
			
			foreach ( $_POST['b2bsk_coupon_group_amounts'] as $amount_data ) {
				if ( isset( $amount_data['group_id'], $amount_data['amount'] ) && $amount_data['group_id'] && $amount_data['amount'] !== '' ) {
					$group_amounts[] = array(
						'group_id' => absint( $amount_data['group_id'] ),
						'amount'   => floatval( $amount_data['amount'] ),
					);
				}
			}
			
			update_post_meta( $post_id, '_b2bsk_coupon_group_amounts', $group_amounts );
		} else {
			delete_post_meta( $post_id, '_b2bsk_coupon_group_amounts' );
		}
	}

	/**
	 * Validate coupon user restrictions.
	 *
	 * @param bool       $is_valid Coupon validity.
	 * @param \WC_Coupon $coupon   Coupon object.
	 * @return bool Modified validity.
	 */
	public function validate_coupon_user_restrictions( $is_valid, $coupon ) {
		if ( ! $is_valid ) {
			return $is_valid;
		}

		$coupon_id = $coupon->get_id();
		$allowed_options = get_post_meta( $coupon_id, '_b2bsk_coupon_allowed_options', true );

		// If no restrictions set, allow all users.
		if ( empty( $allowed_options ) ) {
			return $is_valid;
		}

		// Parse allowed options.
		$allowed_list = array_filter( array_map( 'trim', explode( "\n", $allowed_options ) ) );

		if ( empty( $allowed_list ) ) {
			return $is_valid;
		}

		$user_id = get_current_user_id();
		$is_logged_in = $user_id > 0;

		// Check each allowed option.
		foreach ( $allowed_list as $option ) {
			$option = strtolower( $option );

			switch ( $option ) {
				case 'loggedout':
					if ( ! $is_logged_in ) {
						return $is_valid; // Allow guest users.
					}
					break;

				case 'b2c':
					if ( $is_logged_in && ! B2BSK_Helper::is_b2b_user( $user_id ) ) {
						return $is_valid; // Allow B2C users.
					}
					break;

				case 'b2b':
					if ( $is_logged_in && B2BSK_Helper::is_b2b_user( $user_id ) ) {
						return $is_valid; // Allow all B2B users.
					}
					break;

				default:
					// Check for specific group.
					if ( strpos( $option, 'b2bsk_group_' ) === 0 ) {
						$group_id = absint( str_replace( 'b2bsk_group_', '', $option ) );
						$user_group_id = B2BSK_Helper::get_user_group( $user_id );
						
						if ( $user_group_id && $user_group_id === $group_id ) {
							return $is_valid; // Allow users in this specific group.
						}
					}
					break;
			}
		}

		// No matching criteria found, coupon is not valid for this user.
		throw new \Exception( __( 'Sorry, this coupon is not valid for your account type.', 'b2b-sales-kit' ) );
	}

	/**
	 * Override coupon amount based on user's group.
	 *
	 * @param float      $amount Coupon amount.
	 * @param \WC_Coupon $coupon Coupon object.
	 * @return float Modified amount.
	 */
	public function override_coupon_amount( $amount, $coupon ) {
		$user_id = get_current_user_id();
		
		if ( ! $user_id ) {
			return $amount;
		}

		$group_id = B2BSK_Helper::get_user_group( $user_id );
		
		if ( ! $group_id ) {
			return $amount;
		}

		$coupon_id = $coupon->get_id();
		$group_amounts = get_post_meta( $coupon_id, '_b2bsk_coupon_group_amounts', true );

		if ( ! is_array( $group_amounts ) ) {
			return $amount;
		}

		// Find amount for user's group.
		foreach ( $group_amounts as $amount_data ) {
			if ( isset( $amount_data['group_id'], $amount_data['amount'] ) && $amount_data['group_id'] == $group_id ) {
				return floatval( $amount_data['amount'] );
			}
		}

		return $amount;
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_scripts( $hook ) {
		global $post_type;

		if ( 'shop_coupon' !== $post_type ) {
			return;
		}

		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ) ) ) {
			return;
		}

		wp_enqueue_script(
			'b2bsk-coupon-admin',
			plugin_dir_url( __FILE__ ) . 'assets/coupon-admin.js',
			array( 'jquery' ),
			'1.0.0',
			true
		);

		wp_enqueue_style(
			'b2bsk-coupon-admin',
			plugin_dir_url( __FILE__ ) . 'assets/coupon-admin.css',
			array(),
			'1.0.0'
		);
	}
}
<?php
/**
 * Groups Module
 *
 * Handles customer groups functionality including CPT registration,
 * metaboxes, admin columns, and WordPress role integration.
 *
 * @package B2B Sales Kit
 * @subpackage B2B Sales Kit/Modules/Groups
 */

namespace B2BSalesKit\Modules\Groups;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Groups module class.
 */
class B2BSK_Groups_Module implements B2BSK_Module_Interface {

	/**
	 * Initialize the groups module.
	 */
	public function init() {
		$this->register_cpt();
		$this->init_hooks();
		$this->init_group_pricing();
		$this->init_user_profile_integration();
		$this->init_user_approval_system();
		$this->init_command_center();
	}

	/**
	 * Register the groups custom post type.
	 */
	public function register_cpt() {
		$args = array(
			'label'               => __( 'Customer Groups', 'b2b-sales-kit' ),
			'labels'             => array(
				'name'                  => _x( 'Customer Groups', 'Post type general name', 'b2b-sales-kit' ),
				'singular_name'         => _x( 'Customer Group', 'Post type singular name', 'b2b-sales-kit' ),
				'menu_name'             => _x( 'Customer Groups', 'Admin Menu text', 'b2b-sales-kit' ),
				'name_admin_bar'        => _x( 'Customer Group', 'Add New on Toolbar', 'b2b-sales-kit' ),
				'add_new'               => __( 'Add New', 'b2b-sales-kit' ),
				'add_new_item'          => __( 'Add New Customer Group', 'b2b-sales-kit' ),
				'new_item'              => __( 'New Customer Group', 'b2b-sales-kit' ),
				'edit_item'             => __( 'Edit Customer Group', 'b2b-sales-kit' ),
				'view_item'             => __( 'View Customer Group', 'b2b-sales-kit' ),
				'all_items'             => __( 'Customer Groups', 'b2b-sales-kit' ),
				'search_items'          => __( 'Search Customer Groups', 'b2b-sales-kit' ),
				'parent_item_colon'     => __( 'Parent Customer Groups:', 'b2b-sales-kit' ),
				'not_found'             => __( 'No customer groups found.', 'b2b-sales-kit' ),
				'not_found_in_trash'    => __( 'No customer groups found in Trash.', 'b2b-sales-kit' ),
				'featured_image'        => _x( 'Customer Group Image', 'Overrides the "Featured Image" phrase', 'b2b-sales-kit' ),
				'set_featured_image'    => _x( 'Set group image', 'Overrides the "Set featured image" phrase', 'b2b-sales-kit' ),
				'remove_featured_image' => _x( 'Remove group image', 'Overrides the "Remove featured image" phrase', 'b2b-sales-kit' ),
				'use_featured_image'    => _x( 'Use as group image', 'Overrides the "Use as featured image" phrase', 'b2b-sales-kit' ),
				'archives'              => _x( 'Customer Group archives', 'The post type archive label', 'b2b-sales-kit' ),
				'insert_into_item'      => _x( 'Insert into customer group', 'Overrides the "Insert into post" phrase', 'b2b-sales-kit' ),
				'uploaded_to_this_item' => _x( 'Uploaded to this customer group', 'Overrides the "Uploaded to this post" phrase', 'b2b-sales-kit' ),
				'filter_items_list'     => _x( 'Filter customer groups list', 'Screen reader text for the filter links', 'b2b-sales-kit' ),
				'items_list_navigation' => _x( 'Customer groups list navigation', 'Screen reader text for the pagination', 'b2b-sales-kit' ),
				'items_list'            => _x( 'Customer groups list', 'Screen reader text for the items list', 'b2b-sales-kit' ),
			),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => false,
			'query_var'          => true,
			'rewrite'            => array( 'slug' => 'customer-groups' ),
			'capability_type'    => 'product',
			'map_meta_cap'       => true,
			'has_archive'        => false,
			'hierarchical'       => false,
			'menu_position'      => 999,
			'supports'           => array( 'title' ),
		);

		register_post_type( 'b2bsk_group', $args );
		
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Metaboxes
		add_action( 'add_meta_boxes', array( $this, 'add_metaboxes' ) );
		add_action( 'save_post_b2bsk_group', array( $this, 'save_group_meta' ), 10, 2 );

		// Admin columns
		add_filter( 'manage_b2bsk_group_posts_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_b2bsk_group_posts_custom_column', array( $this, 'display_admin_columns' ), 10, 2 );

		// WordPress role integration
		add_action( 'save_post_b2bsk_group', array( $this, 'handle_wp_role_integration' ), 20, 2 );
		add_action( 'before_delete_post', array( $this, 'cleanup_wp_role_on_delete' ) );
		
		// Admin scripts and styles
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

		// Command Center redirects and deprecation
		add_filter( 'post_row_actions', array( $this, 'modify_group_row_actions' ), 10, 2 );
		add_filter( 'get_edit_post_link', array( $this, 'redirect_group_edit_links' ), 10, 3 );
		add_action( 'load-post.php', array( $this, 'redirect_old_group_edit_urls' ) );
		add_action( 'save_post_b2bsk_group', array( $this, 'redirect_new_group_to_command_center' ), 30, 2 );
		
		// Dashboard integration
		add_action( 'b2bsk_dashboard_widgets_sidebar', array( $this, 'render_account_widget' ), 20 );
	}

	/**
	 * Add metaboxes for groups.
	 */
	public function add_metaboxes() {
		global $post;
		
		add_meta_box(
			'b2bsk-group-shipping-payment',
			__( 'Shipping and Payment Methods', 'b2b-sales-kit' ),
			array( $this, 'render_shipping_payment_metabox' ),
			'b2bsk_group',
			'normal',
			'default'
		);

		// Get user count for title
		$user_count = 0;
		if ( $post && $post->ID ) {
			$user_query = new \WP_User_Query( array(
				'meta_key'   => '_b2bsk_customergroup',
				'meta_value' => $post->ID,
				'count_total' => true,
				'fields'     => 'ID',
			) );
			$user_count = $user_query->get_total();
		}
		
		$users_title = sprintf( __( 'Users in this Group (%d)', 'b2b-sales-kit' ), $user_count );
		
		add_meta_box(
			'b2bsk-group-users',
			$users_title,
			array( $this, 'render_users_metabox' ),
			'b2bsk_group',
			'normal',
			'high'
		);

		add_meta_box(
			'b2bsk-group-rules',
			__( 'Dynamic Rules Applied to this Group', 'b2b-sales-kit' ),
			array( $this, 'render_rules_metabox' ),
			'b2bsk_group',
			'side',
			'default'
		);
	}

	/**
	 * Render shipping and payment methods metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_shipping_payment_metabox( $post ) {
		wp_nonce_field( 'b2bsk_group_meta', 'b2bsk_group_meta_nonce' );
		
		echo '<div class="b2bsk-metabox-section">';
		echo '<h4>' . esc_html__( 'Shipping Methods', 'b2b-sales-kit' ) . '</h4>';
		
		if ( class_exists( 'WooCommerce' ) && function_exists( 'WC' ) ) {
			$shipping_methods = $this->get_available_shipping_methods();
			if ( ! empty( $shipping_methods ) ) {
				foreach ( $shipping_methods as $method_id => $method_title ) {
					$meta_key = '_b2bsk_shipping_method_' . $method_id;
					$checked = get_post_meta( $post->ID, $meta_key, true );
					// Default to checked if meta doesn't exist
					if ( '' === $checked ) {
						$checked = 'yes';
					}
					
					echo '<label style="display: block; margin-bottom: 5px;">';
					echo '<input type="checkbox" name="' . esc_attr( $meta_key ) . '" value="yes"' . checked( 'yes', $checked, false ) . '> ';
					echo esc_html( $method_title );
					echo '</label>';
				}
			} else {
				echo '<p>' . esc_html__( 'No shipping methods configured. Please set up shipping methods in WooCommerce > Settings > Shipping.', 'b2b-sales-kit' ) . '</p>';
			}
		} else {
			echo '<p>' . esc_html__( 'WooCommerce is not available.', 'b2b-sales-kit' ) . '</p>';
		}
		
		echo '</div>';
		
		echo '<div class="b2bsk-metabox-section">';
		echo '<h4>' . esc_html__( 'Payment Methods', 'b2b-sales-kit' ) . '</h4>';
		
		if ( class_exists( 'WooCommerce' ) && function_exists( 'WC' ) ) {
			$payment_gateways = $this->get_available_payment_gateways();
			if ( ! empty( $payment_gateways ) ) {
				foreach ( $payment_gateways as $gateway_id => $gateway_title ) {
					$meta_key = '_b2bsk_payment_method_' . $gateway_id;
					$checked = get_post_meta( $post->ID, $meta_key, true );
					// Default to checked if meta doesn't exist
					if ( '' === $checked ) {
						$checked = 'yes';
					}
					
					echo '<label style="display: block; margin-bottom: 5px;">';
					echo '<input type="checkbox" name="' . esc_attr( $meta_key ) . '" value="yes"' . checked( 'yes', $checked, false ) . '> ';
					echo esc_html( $gateway_title );
					echo '</label>';
				}
			} else {
				echo '<p>' . esc_html__( 'No payment gateways configured. Please set up payment methods in WooCommerce > Settings > Payments.', 'b2b-sales-kit' ) . '</p>';
			}
		} else {
			echo '<p>' . esc_html__( 'WooCommerce is not available.', 'b2b-sales-kit' ) . '</p>';
		}
		
		echo '</div>';
	}

	/**
	 * Render users metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_users_metabox( $post ) {
		// Get total user count first for display
		$user_query = new \WP_User_Query( array(
			'meta_key'   => '_b2bsk_customergroup',
			'meta_value' => $post->ID,
			'count_total' => true,
			'fields'     => 'ID',
		) );
		$total_users = $user_query->get_total();
		
		// Get users for display (limit to 20 for performance)
		$users = get_users( array(
			'meta_key'   => '_b2bsk_customergroup',
			'meta_value' => $post->ID,
			'number'     => 20,
		) );

		echo '<div class="b2bsk-users-section">';
		
		if ( ! empty( $users ) ) {
			echo '<div class="b2bsk-users-grid">';
			foreach ( $users as $user ) {
				// Get user approval status
				$approval_status = get_user_meta( $user->ID, '_b2bsk_account_approved', true );
				$status_class = '';
				$status_text = '';
				
				if ( 'pending' === $approval_status ) {
					$status_class = 'pending';
					$status_text = __( 'Pending', 'b2b-sales-kit' );
				} elseif ( 'no' === $approval_status ) {
					$status_class = 'rejected';
					$status_text = __( 'Rejected', 'b2b-sales-kit' );
				} else {
					$status_class = 'approved';
					$status_text = __( 'Approved', 'b2b-sales-kit' );
				}
				
				echo '<div class="b2bsk-user-card ' . esc_attr( $status_class ) . '">';
				echo '<div class="user-avatar">' . get_avatar( $user->ID, 32 ) . '</div>';
				echo '<div class="user-info">';
				echo '<div class="user-name">';
				echo '<a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '" target="_blank">';
				echo esc_html( $user->display_name );
				echo '</a>';
				echo '</div>';
				echo '<div class="user-email">' . esc_html( $user->user_email ) . '</div>';
				echo '<div class="user-status status-' . esc_attr( $status_class ) . '">' . esc_html( $status_text ) . '</div>';
				echo '</div>';
				echo '</div>';
			}
			echo '</div>';
			
			if ( $total_users > 20 ) {
				echo '<div class="b2bsk-users-footer">';
				echo '<p><em>' . sprintf( esc_html__( 'Showing 20 of %d users', 'b2b-sales-kit' ), $total_users ) . '</em></p>';
				echo '<a href="' . esc_url( admin_url( 'users.php?meta_key=_b2bsk_customergroup&meta_value=' . $post->ID ) ) . '" class="button button-secondary">';
				echo esc_html__( 'View All Users', 'b2b-sales-kit' );
				echo '</a>';
				echo '</div>';
			}
		} else {
			echo '<div class="b2bsk-users-empty">';
			echo '<p>' . esc_html__( 'No users assigned to this group yet.', 'b2b-sales-kit' ) . '</p>';
			echo '<a href="' . esc_url( admin_url( 'users.php' ) ) . '" class="button button-primary">';
			echo esc_html__( 'Manage Users', 'b2b-sales-kit' );
			echo '</a>';
			echo '</div>';
		}
		
		echo '</div>';
	}

	/**
	 * Render dynamic rules metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_rules_metabox( $post ) {
		// Query for pricing rules that target this specific group
		$group_specific_rules = get_posts( array(
			'post_type'      => 'b2bsk_price_rule',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => -1,
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'     => '_b2bsk_applies_to_who_type',
					'value'   => 'groups',
					'compare' => '=',
				),
				array(
					'key'     => '_b2bsk_applies_to_who_ids',
					'value'   => '"' . $post->ID . '"',
					'compare' => 'LIKE',
				),
			),
			'orderby'        => 'menu_order',
			'order'          => 'DESC',
		) );

		// Query for rules that apply to all B2B users
		$general_rules = get_posts( array(
			'post_type'      => 'b2bsk_price_rule',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => 5, // Limit general rules to avoid clutter
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_applies_to_who_type',
					'value'   => array( 'all_registered', 'b2b_users' ),
					'compare' => 'IN',
				),
			),
			'orderby'        => 'menu_order',
			'order'          => 'DESC',
		) );

		echo '<div class="b2bsk-rules-metabox">';
		
		// Display group-specific rules
		if ( ! empty( $group_specific_rules ) ) {
			echo '<div class="rules-section">';
			echo '<h4 style="margin-top:0;">' . esc_html__( 'Group-Specific Rules', 'b2b-sales-kit' ) . '</h4>';
			echo '<ul class="b2bsk-rules-list">';
			foreach ( $group_specific_rules as $rule ) {
				$rule_type = get_post_meta( $rule->ID, '_b2bsk_rule_type', true );
				$rule_value = get_post_meta( $rule->ID, '_b2bsk_rule_value', true );
				$status_class = $rule->post_status === 'publish' ? 'active' : 'draft';
				
				echo '<li class="rule-item ' . esc_attr( $status_class ) . '">';
				echo '<a href="' . esc_url( get_edit_post_link( $rule->ID ) ) . '" target="_blank">';
				echo '<strong>' . esc_html( $rule->post_title ) . '</strong>';
				if ( $rule_type ) {
					echo '<br><small>' . esc_html( ucwords( str_replace( '_', ' ', $rule_type ) ) );
					if ( $rule_value ) {
						echo ': ' . esc_html( $rule_value );
						if ( strpos( $rule_type, 'percentage' ) !== false ) {
							echo '%';
						}
					}
					echo '</small>';
				}
				if ( $rule->post_status === 'draft' ) {
					echo ' <span class="draft-status">(' . esc_html__( 'Draft', 'b2b-sales-kit' ) . ')</span>';
				}
				echo '</a>';
				echo '</li>';
			}
			echo '</ul>';
			echo '</div>';
		}

		// Display general rules
		if ( ! empty( $general_rules ) ) {
			echo '<div class="rules-section">';
			echo '<h4>' . esc_html__( 'General B2B Rules (Also Apply)', 'b2b-sales-kit' ) . '</h4>';
			echo '<ul class="b2bsk-rules-list general-rules">';
			foreach ( $general_rules as $rule ) {
				$rule_type = get_post_meta( $rule->ID, '_b2bsk_rule_type', true );
				$who_type = get_post_meta( $rule->ID, '_b2bsk_applies_to_who_type', true );
				$status_class = $rule->post_status === 'publish' ? 'active' : 'draft';
				
				echo '<li class="rule-item ' . esc_attr( $status_class ) . '">';
				echo '<a href="' . esc_url( get_edit_post_link( $rule->ID ) ) . '" target="_blank">';
				echo '<strong>' . esc_html( $rule->post_title ) . '</strong>';
				if ( $rule_type ) {
					echo '<br><small>' . esc_html( ucwords( str_replace( '_', ' ', $rule_type ) ) );
					echo ' (' . esc_html( ucwords( str_replace( '_', ' ', $who_type ) ) ) . ')';
					echo '</small>';
				}
				echo '</a>';
				echo '</li>';
			}
			echo '</ul>';
			echo '</div>';
		}

		// If no rules found
		if ( empty( $group_specific_rules ) && empty( $general_rules ) ) {
			echo '<div class="no-rules-message">';
			echo '<p>' . esc_html__( 'No dynamic pricing rules are currently applied to this group.', 'b2b-sales-kit' ) . '</p>';
			echo '</div>';
		}

		// Add action links
		echo '<div class="rules-actions" style="margin-top: 15px; padding-top: 10px; border-top: 1px solid #ddd;">';
		
		$add_rule_url = add_query_arg( array(
			'post_type' => 'b2bsk_price_rule',
			'group_id'  => $post->ID,
		), admin_url( 'post-new.php' ) );
		
		echo '<a href="' . esc_url( $add_rule_url ) . '" class="button button-secondary" target="_blank">';
		echo esc_html__( 'Create New Rule for This Group', 'b2b-sales-kit' );
		echo '</a> ';
		
		$all_rules_url = add_query_arg( array(
			'post_type' => 'b2bsk_price_rule',
		), admin_url( 'edit.php' ) );
		
		echo '<a href="' . esc_url( $all_rules_url ) . '" class="button button-secondary" target="_blank">';
		echo esc_html__( 'View All Rules', 'b2b-sales-kit' );
		echo '</a>';
		
		echo '</div>';
		echo '</div>';

		// Add inline styles for better presentation
		echo '<style>
		.b2bsk-rules-metabox .rules-section {
			margin-bottom: 15px;
		}
		.b2bsk-rules-metabox .rules-section h4 {
			margin-bottom: 8px;
			color: #23282d;
		}
		.b2bsk-rules-list {
			margin: 0;
			padding: 0;
		}
		.b2bsk-rules-list .rule-item {
			list-style: none;
			margin-bottom: 8px;
			padding: 8px;
			background: #f9f9f9;
			border-radius: 3px;
			border-left: 3px solid #0073aa;
		}
		.b2bsk-rules-list .rule-item.draft {
			border-left-color: #ffb900;
			background: #fff9e6;
		}
		.b2bsk-rules-list .rule-item a {
			text-decoration: none;
			color: #0073aa;
		}
		.b2bsk-rules-list .rule-item a:hover {
			color: #005177;
		}
		.b2bsk-rules-list .rule-item small {
			color: #666;
		}
		.b2bsk-rules-list .draft-status {
			color: #ffb900;
			font-weight: bold;
		}
		.b2bsk-rules-list.general-rules .rule-item {
			border-left-color: #00a32a;
			background: #f0f8f0;
		}
		.no-rules-message p {
			color: #666;
			font-style: italic;
		}
		</style>';
	}

	/**
	 * Save group meta data.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_group_meta( $post_id, $post ) {
		// Verify nonce
		if ( ! isset( $_POST['b2bsk_group_meta_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_group_meta_nonce'], 'b2bsk_group_meta' ) ) {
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

		// Save shipping methods
		$shipping_methods = $this->get_available_shipping_methods();
		foreach ( $shipping_methods as $method_key => $method_title ) {
			$meta_key = '_b2bsk_shipping_method_' . $method_key;
			$value = isset( $_POST[ $meta_key ] ) ? 'yes' : 'no';
			update_post_meta( $post_id, $meta_key, sanitize_text_field( $value ) );
		}

		// Save payment methods
		$payment_gateways = $this->get_available_payment_gateways();
		foreach ( $payment_gateways as $gateway_id => $gateway_title ) {
			$meta_key = '_b2bsk_payment_method_' . $gateway_id;
			$value = isset( $_POST[ $meta_key ] ) ? 'yes' : 'no';
			update_post_meta( $post_id, $meta_key, sanitize_text_field( $value ) );
		}

		// Clear relevant caches
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
			// Also clear shipping caches specifically to ensure visibility settings take effect
			\B2BSalesKit\Core\B2BSK_Helper::clear_shipping_caches();
		}

		/**
		 * Fires after a B2B group's metadata has been updated.
		 *
		 * @since 1.1.0
		 * @param int     $post_id The group's post ID.
		 * @param WP_Post $post    The group's post object.
		 */
		do_action( 'b2bsk_group_updated', $post_id, $post );
	}

	/**
	 * Add admin columns for groups.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_admin_columns( $columns ) {
		$new_columns = array();
		
		// Add checkbox and title
		$new_columns['cb'] = $columns['cb'];
		$new_columns['title'] = $columns['title'];
		
		// Add number of users column
		$new_columns['users_count'] = __( 'Number of Users', 'b2b-sales-kit' );
		
		// Add other default columns
		if ( isset( $columns['date'] ) ) {
			$new_columns['date'] = $columns['date'];
		}
		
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
			case 'users_count':
				$user_query = new \WP_User_Query( array(
					'meta_key'    => '_b2bsk_customergroup',
					'meta_value'  => $post_id,
					'count_total' => true,
					'fields'      => 'ID',
				) );
				$count = $user_query->get_total();
				echo esc_html( $count );
				break;
		}
	}

	/**
	 * Handle WordPress role integration.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function handle_wp_role_integration( $post_id, $post ) {
		// Check if WP role integration is enabled
		$settings = get_option( 'b2b_sales_kit_settings', array() );
		if ( empty( $settings['use_wp_roles_for_groups'] ) ) {
			return;
		}

		// Only process published posts
		if ( 'publish' !== $post->post_status ) {
			return;
		}

		$role_name = 'b2bsk_group_' . $post_id;
		$display_name = $post->post_title;

		// Add or update the role
		if ( ! get_role( $role_name ) ) {
			add_role( $role_name, $display_name, array( 'read' => true ) );
		} else {
			// Update role display name if it changed
			$role = get_role( $role_name );
			if ( $role && $role->display_name !== $display_name ) {
				remove_role( $role_name );
				add_role( $role_name, $display_name, array( 'read' => true ) );
			}
		}
	}

	/**
	 * Clean up WordPress role when group is deleted.
	 *
	 * @param int $post_id Post ID being deleted.
	 */
	public function cleanup_wp_role_on_delete( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'b2bsk_group' !== $post->post_type ) {
			return;
		}

		// Check if WP role integration is enabled
		$settings = get_option( 'b2b_sales_kit_settings', array() );
		if ( empty( $settings['use_wp_roles_for_groups'] ) ) {
			return;
		}

		$role_name = 'b2bsk_group_' . $post_id;
		remove_role( $role_name );
	}

	/**
	 * Get available shipping methods from WooCommerce.
	 *
	 * @return array Array of shipping method ID => title pairs.
	 */
	private function get_available_shipping_methods() {
		$shipping_methods = array();
		
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) ) {
			return $shipping_methods;
		}
		
		try {
			// Get shipping zones and their methods
			$shipping_zones = \WC_Shipping_Zones::get_zones();
			
			// Add the default/rest of world zone
			$rest_of_world_zone = \WC_Shipping_Zones::get_zone_by( 'zone_id', 0 );
			if ( $rest_of_world_zone ) {
				$shipping_zones[0] = $rest_of_world_zone->get_data();
				$shipping_zones[0]['shipping_methods'] = $rest_of_world_zone->get_shipping_methods();
				$shipping_zones[0]['zone_name'] = __( 'Rest of the World', 'woocommerce' );
			}
			
			foreach ( $shipping_zones as $zone_id => $zone_data ) {
				if ( isset( $zone_data['shipping_methods'] ) && ! empty( $zone_data['shipping_methods'] ) ) {
					foreach ( $zone_data['shipping_methods'] as $instance_id => $shipping_method ) {
						try {
							if ( $shipping_method->is_enabled() ) {
								// Use the id property instead of get_method_id() method
								$method_id = $shipping_method->id ?? 'unknown';
								$method_title = $shipping_method->get_title();
								$zone_name = $zone_data['zone_name'] ?? __( 'Zone', 'b2b-sales-kit' );
								
								// Create unique key for this method instance
								$unique_key = $method_id . '_' . $instance_id;
								$display_title = $method_title . ' (' . $zone_name . ')';
								
								$shipping_methods[ $unique_key ] = $display_title;
							}
						} catch ( Exception $e ) {
							// Skip problematic shipping methods
							continue;
						}
					}
				}
			}
		} catch ( Exception $e ) {
			// Log error and continue with fallback
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( 'B2BSK: Error getting shipping zones - ' . $e->getMessage() );
			}
		}
		
		// Fallback: If no shipping methods found in zones, get all available shipping method types
		if ( empty( $shipping_methods ) && WC()->shipping ) {
			try {
				$all_shipping_methods = WC()->shipping->get_shipping_methods();
				foreach ( $all_shipping_methods as $method_id => $method ) {
					$shipping_methods[ $method_id ] = $method->get_method_title();
				}
			} catch ( Exception $e ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( 'B2BSK: Error getting shipping methods fallback - ' . $e->getMessage() );
				}
			}
		}
		
		return $shipping_methods;
	}
	
	/**
	 * Get available payment gateways from WooCommerce.
	 *
	 * @return array Array of gateway ID => title pairs.
	 */
	private function get_available_payment_gateways() {
		$payment_gateways = array();
		
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) || ! WC()->payment_gateways ) {
			return $payment_gateways;
		}
		
		$gateways = WC()->payment_gateways->payment_gateways();
		
		foreach ( $gateways as $gateway_id => $gateway ) {
			// Only include enabled gateways
			if ( 'yes' === $gateway->enabled ) {
				$payment_gateways[ $gateway_id ] = $gateway->get_title();
			}
		}
		
		// Fallback: If no enabled gateways, show all available gateways
		if ( empty( $payment_gateways ) ) {
			foreach ( $gateways as $gateway_id => $gateway ) {
				$payment_gateways[ $gateway_id ] = $gateway->get_title() . ' ' . __( '(Disabled)', 'b2b-sales-kit' );
			}
		}
		
		return $payment_gateways;
	}

	/**
	 * Initialize group-based pricing functionality.
	 */
	private function init_group_pricing() {
		// Load the group pricing module.
		require_once plugin_dir_path( __FILE__ ) . 'class-b2bsk-module-group-pricing-product-edit.php';
		
		$group_pricing = new B2BSK_Module_Group_Pricing_Product_Edit();
		$group_pricing->init();
	}

	/**
	 * Initialize user profile integration functionality.
	 */
	private function init_user_profile_integration() {
		// Load the user profile integration module.
		require_once plugin_dir_path( __FILE__ ) . 'class-b2bsk-user-profile-integration.php';
		
		$user_profile_integration = new B2BSK_User_Profile_Integration();
		$user_profile_integration->init();
	}

	/**
	 * Initialize the user approval workflow (login gate for pending accounts,
	 * users-list Approve/Reject actions, pending-approvals dashboard widget).
	 */
	private function init_user_approval_system() {
		require_once plugin_dir_path( __FILE__ ) . 'class-b2bsk-user-approval-system.php';

		$user_approval_system = new B2BSK_User_Approval_System();
		$user_approval_system->init();
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Customer Groups', 'b2b-sales-kit' );
	}

	/**
	 * Get the version of the module.
	 *
	 * @return string The version number.
	 */
	public function get_version() {
		return '1.0.0';
	}

	/**
	 * Get the dependencies of this module.
	 *
	 * @return array Array of module IDs that this module depends on.
	 */
	public function get_dependencies() {
		return array(); // Groups module has no dependencies - it's foundational
	}

	/**
	 * Module activation hook.
	 *
	 * This method is called when the module is activated.
	 * Use this for one-time setup tasks.
	 */
	public function activate() {
		// Flush rewrite rules for CPT
		flush_rewrite_rules();

		// Create default groups if none exist
		if ( ! get_posts( array( 'post_type' => 'b2bsk_group', 'posts_per_page' => 1 ) ) ) {
			$this->create_default_groups();
		}

		// Update version option
		update_option( 'b2b_sales_kit_groups_version', $this->get_version() );
	}

	/**
	 * Module deactivation hook.
	 *
	 * This method is called when the module is deactivated.
	 * Use this for cleanup tasks.
	 */
	public function deactivate() {
		// Clear related transients
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		// Flush rewrite rules
		flush_rewrite_rules();
	}

	/**
	 * Create default groups.
	 */
	private function create_default_groups() {
		// Create a default B2B group
		$default_group_id = wp_insert_post( array(
			'post_title'  => __( 'Default B2B Group', 'b2b-sales-kit' ),
			'post_type'   => 'b2bsk_group',
			'post_status' => 'publish',
		) );

		if ( ! is_wp_error( $default_group_id ) ) {
			// Set as default group in settings
			$settings = get_option( 'b2b_sales_kit_general_settings', array() );
			$settings['default_group'] = $default_group_id;
			update_option( 'b2b_sales_kit_general_settings', $settings );
		}
	}

	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_scripts( $hook ) {
		global $post_type;

		// Only load on group edit pages
		if ( 'b2bsk_group' !== $post_type ) {
			return;
		}

		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ) ) ) {
			return;
		}

		// Enqueue CSS for enhanced users metabox
		wp_enqueue_style(
			'b2bsk-groups-admin',
			plugin_dir_url( __FILE__ ) . 'assets/group-pricing-admin.css',
			array(),
			'1.0.0'
		);
	}

	/**
	 * Initialize the Command Center.
	 */
	private function init_command_center() {
		// Always load the Command Center Admin - it will handle its own context checking
		require_once __DIR__ . '/admin/class-b2bsk-groups-command-center-admin.php';
		new \B2BSalesKit\Modules\Groups\Admin\B2BSK_Groups_Command_Center_Admin();
	}

	/**
	 * Modify group row actions to redirect Edit links to Command Center.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Post object.
	 * @return array Modified actions.
	 */
	public function modify_group_row_actions( $actions, $post ) {
		if ( 'b2bsk_group' !== $post->post_type ) {
			return $actions;
		}

		// Replace Edit action to point to Command Center
		if ( isset( $actions['edit'] ) ) {
			$command_center_url = add_query_arg( array(
				'page'     => 'b2b-sales-kit-group-command-center',
				'group_id' => $post->ID,
			), admin_url( 'admin.php' ) );
			
			$actions['edit'] = sprintf(
				'<a href="%s" aria-label="%s">%s</a>',
				esc_url( $command_center_url ),
				esc_attr( sprintf( __( 'Edit &#8220;%s&#8221;', 'b2b-sales-kit' ), $post->post_title ) ),
				__( 'Edit', 'b2b-sales-kit' )
			);
		}

		// Remove View action as groups don't have a public view
		if ( isset( $actions['view'] ) ) {
			unset( $actions['view'] );
		}

		return $actions;
	}

	/**
	 * Redirect old group edit URLs to Command Center.
	 */
	public function redirect_old_group_edit_urls() {
		global $pagenow;
		
		if ( 'post.php' !== $pagenow ) {
			return;
		}

		if ( ! isset( $_GET['post'] ) || ! isset( $_GET['action'] ) || 'edit' !== $_GET['action'] ) {
			return;
		}

		$post_id = absint( $_GET['post'] );
		$post = get_post( $post_id );

		if ( ! $post || 'b2bsk_group' !== $post->post_type ) {
			return;
		}

		// Redirect to Command Center
		$command_center_url = add_query_arg( array(
			'page'     => 'b2b-sales-kit-group-command-center',
			'group_id' => $post_id,
		), admin_url( 'admin.php' ) );

		wp_redirect( $command_center_url );
		exit;
	}

	/**
	 * Redirect new groups to Command Center after save.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function redirect_new_group_to_command_center( $post_id, $post ) {
		// Only redirect for new posts being published for the first time
		if ( 'publish' !== $post->post_status ) {
			return;
		}

		// Check if this is a new post by looking for the presence of the redirect flag
		if ( ! isset( $_POST['b2bsk_redirect_to_command_center'] ) ) {
			return;
		}

		// Verify nonce for security
		if ( ! isset( $_POST['b2bsk_group_meta_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_group_meta_nonce'], 'b2bsk_group_meta' ) ) {
			return;
		}

		// Check if we're in admin and not doing AJAX
		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}

		// Avoid infinite redirects
		if ( isset( $_GET['page'] ) && 'b2b-sales-kit-group-command-center' === $_GET['page'] ) {
			return;
		}

		// Schedule redirect for after save is complete
		add_action( 'redirect_post_location', function( $location, $post_id ) {
			$command_center_url = add_query_arg( array(
				'page'     => 'b2b-sales-kit-group-command-center',
				'group_id' => $post_id,
				'message'  => 'group_created',
			), admin_url( 'admin.php' ) );
			
			return $command_center_url;
		}, 10, 2 );
	}

	/**
	 * Redirect group edit links to Command Center.
	 *
	 * @param string $link    The edit link.
	 * @param int    $post_id Post ID.
	 * @param string $context The link context.
	 * @return string Modified edit link.
	 */
	public function redirect_group_edit_links( $link, $post_id, $context ) {
		$post = get_post( $post_id );
		
		if ( ! $post || 'b2bsk_group' !== $post->post_type ) {
			return $link;
		}

		// Generate Command Center URL
		$command_center_url = add_query_arg( array(
			'page'     => 'b2b-sales-kit-group-command-center',
			'group_id' => $post_id,
		), admin_url( 'admin.php' ) );

		return $command_center_url;
	}

	/**
	 * Render My Account widget for dashboard sidebar.
	 * 
	 * @since 1.0.0
	 */
	public function render_account_widget() {
		// Check if we're on the main dashboard tab
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'dashboard';
		if ( $active_tab !== 'dashboard' ) {
			return;
		}

		$current_user_id = get_current_user_id();
		
		echo '<div class="b2bsk-dashboard-widget">';
		echo '<h3>' . esc_html__( 'My Account', 'b2b-sales-kit' ) . '</h3>';
		echo '<div class="b2bsk-dashboard-widget-content">';
		
		// Show B2B group info if user is B2B
		if ( \B2BSalesKit\Core\B2BSK_Helper::is_b2b_user( $current_user_id ) ) {
			$group_name = \B2BSalesKit\Core\B2BSK_Helper::get_user_group_name( $current_user_id );
			if ( $group_name ) {
				echo '<p class="b2bsk-group-info">';
				echo '<strong>' . esc_html__( 'Group:', 'b2b-sales-kit' ) . '</strong> ';
				echo esc_html( $group_name );
				echo '</p>';
			}
		}
		
		// Show subaccount management link for main accounts
		if ( b2bsk()->get_core()->get_module( 'subaccounts' ) ) {
			$is_main_account = get_user_meta( $current_user_id, '_b2bsk_account_type', true ) === 'main';
			if ( $is_main_account ) {
				echo '<p class="b2bsk-manage-team">';
				$subaccounts_url = wc_get_endpoint_url( 'subaccounts' );
				echo '<a href="' . esc_url( $subaccounts_url ) . '" class="button button-secondary">';
				echo '<span class="dashicons dashicons-groups"></span>';
				echo esc_html__( 'Manage Team / Buyers', 'b2b-sales-kit' );
				echo '</a>';
				echo '</p>';
			}
		}
		
		// Standard account links
		echo '<div class="b2bsk-account-links">';
		echo '<p><a href="' . esc_url( wc_get_endpoint_url( 'edit-address' ) ) . '">' . esc_html__( 'Addresses', 'b2b-sales-kit' ) . '</a></p>';
		echo '<p><a href="' . esc_url( wc_get_endpoint_url( 'edit-account' ) ) . '">' . esc_html__( 'Account Details', 'b2b-sales-kit' ) . '</a></p>';
		echo '</div>';
		
		// Add "Back to My Account" button when in full-page portal view
		$my_account_url = isset( $GLOBALS['b2bsk_my_account_url'] ) ? $GLOBALS['b2bsk_my_account_url'] : wc_get_page_permalink( 'myaccount' );
		if ( $my_account_url ) {
			echo '<div class="b2bsk-back-to-account">';
			echo '<a href="' . esc_url( $my_account_url ) . '" class="button button-secondary">';
			echo '<span class="dashicons dashicons-arrow-left-alt"></span>';
			echo esc_html__( 'Back to My Account', 'b2b-sales-kit' ) . '</a>';
			echo '</div>';
		}
		
		echo '</div>';
		echo '</div>';
	}

}
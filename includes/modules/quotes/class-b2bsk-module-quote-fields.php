<?php
/**
 * Custom Quote Fields Module
 *
 * Handles custom form fields for quote requests including CPT registration,
 * metaboxes, admin columns, and frontend rendering.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Quotes
 */

namespace B2BSalesKit\Modules\Quotes;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Custom Quote Fields module class.
 */
class B2BSK_Module_Quote_Fields implements B2BSK_Module_Interface {

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Custom Quote Fields', 'b2b-sales-kit' );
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
		return array(); // Quote fields can work independently
	}

	/**
	 * Module activation hook.
	 */
	public function activate() {
		$this->register_cpt();
		flush_rewrite_rules();
	}

	/**
	 * Module deactivation hook.
	 */
	public function deactivate() {
		// Clean up field-related transients
		$this->cleanup_field_caches();
	}

	/**
	 * Initialize the custom quote fields module.
	 */
	public function init() {
		$this->register_cpt();
		$this->init_hooks();
	}

	/**
	 * Register the custom quote fields CPT.
	 */
	private function register_cpt() {
		$args = array(
			'label'               => __( 'Quote Fields', 'b2b-sales-kit' ),
			'labels'             => array(
				'name'                  => _x( 'Quote Fields', 'Post type general name', 'b2b-sales-kit' ),
				'singular_name'         => _x( 'Quote Field', 'Post type singular name', 'b2b-sales-kit' ),
				'menu_name'             => _x( 'Quote Fields', 'Admin Menu text', 'b2b-sales-kit' ),
				'name_admin_bar'        => _x( 'Quote Field', 'Add New on Toolbar', 'b2b-sales-kit' ),
				'add_new'               => __( 'Add New', 'b2b-sales-kit' ),
				'add_new_item'          => __( 'Add New Quote Field', 'b2b-sales-kit' ),
				'new_item'              => __( 'New Quote Field', 'b2b-sales-kit' ),
				'edit_item'             => __( 'Edit Quote Field', 'b2b-sales-kit' ),
				'view_item'             => __( 'View Quote Field', 'b2b-sales-kit' ),
				'all_items'             => __( 'Quote Form Fields', 'b2b-sales-kit' ),
				'search_items'          => __( 'Search Quote Fields', 'b2b-sales-kit' ),
				'parent_item_colon'     => __( 'Parent Quote Fields:', 'b2b-sales-kit' ),
				'not_found'             => __( 'No quote fields found.', 'b2b-sales-kit' ),
				'not_found_in_trash'    => __( 'No quote fields found in Trash.', 'b2b-sales-kit' ),
			),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => 'b2b-sales-kit',
			'query_var'          => true,
			'capability_type'    => 'product',
			'map_meta_cap'       => true,
			'has_archive'        => false,
			'hierarchical'       => false,
			'menu_position'      => null,
			'supports'           => array( 'title', 'menu_order' ),
		);

		register_post_type( 'b2bsk_qfield', $args );
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Metaboxes
		add_action( 'add_meta_boxes', array( $this, 'add_metaboxes' ) );
		add_action( 'save_post_b2bsk_qfield', array( $this, 'save_field_meta' ), 10, 2 );

		// Admin columns
		add_filter( 'manage_b2bsk_qfield_posts_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_b2bsk_qfield_posts_custom_column', array( $this, 'display_admin_columns' ), 10, 2 );
		add_filter( 'manage_edit-b2bsk_qfield_sortable_columns', array( $this, 'make_columns_sortable' ) );

		// Admin styles and scripts
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		
		// AJAX handlers for drag-and-drop reordering
		add_action( 'wp_ajax_b2b_sales_kit_reorder_quote_fields', array( $this, 'ajax_reorder_fields' ) );
		
		// AJAX handlers for field templates
		add_action( 'wp_ajax_b2b_sales_kit_get_field_templates', array( $this, 'ajax_get_field_templates' ) );
		add_action( 'wp_ajax_b2b_sales_kit_create_from_template', array( $this, 'ajax_create_from_template' ) );
		
		// Bulk actions
		add_filter( 'bulk_actions-edit-b2bsk_qfield', array( $this, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-b2bsk_qfield', array( $this, 'handle_bulk_actions' ), 10, 3 );
	}

	/**
	 * Add metaboxes for quote fields.
	 */
	public function add_metaboxes() {
		add_meta_box(
			'b2bsk-quote-field-settings',
			__( 'Quote Field Settings', 'b2b-sales-kit' ),
			array( $this, 'render_field_settings_metabox' ),
			'b2bsk_qfield',
			'normal',
			'high'
		);
	}

	/**
	 * Render field settings metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_field_settings_metabox( $post ) {
		wp_nonce_field( 'b2bsk_qfield_meta', 'b2bsk_qfield_meta_nonce' );
		
		// Get existing values
		$enabled = get_post_meta( $post->ID, '_b2bsk_field_enabled', true );
		$visibility = get_post_meta( $post->ID, '_b2bsk_field_visibility', true );
		$required = get_post_meta( $post->ID, '_b2bsk_field_required', true );
		$sort_order = get_post_meta( $post->ID, '_b2bsk_field_sort_order', true );
		$field_type = get_post_meta( $post->ID, '_b2bsk_field_type', true );
		$field_label = get_post_meta( $post->ID, '_b2bsk_field_label', true );
		$placeholder = get_post_meta( $post->ID, '_b2bsk_field_placeholder', true );
		$choices = get_post_meta( $post->ID, '_b2bsk_field_choices', true );
		
		// Set defaults for new posts
		if ( 'auto-draft' === $post->post_status ) {
			$enabled = 'yes';
			$visibility = 'all_users';
			$field_type = 'text';
			$sort_order = 10;
		}
		
		?>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="b2bsk_field_enabled"><?php esc_html_e( 'Enabled', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<label>
						<input type="checkbox" name="b2bsk_field_enabled" id="b2bsk_field_enabled" value="yes" <?php checked( 'yes', $enabled ); ?> />
						<?php esc_html_e( 'Enable this field', 'b2b-sales-kit' ); ?>
					</label>
				</td>
			</tr>
			
			<tr>
				<th scope="row">
					<label for="b2bsk_field_visibility"><?php esc_html_e( 'Field Visibility', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<select name="b2bsk_field_visibility" id="b2bsk_field_visibility">
						<option value="all_users" <?php selected( 'all_users', $visibility ); ?>><?php esc_html_e( 'All Users', 'b2b-sales-kit' ); ?></option>
						<option value="logged_out" <?php selected( 'logged_out', $visibility ); ?>><?php esc_html_e( 'Logged Out Users Only', 'b2b-sales-kit' ); ?></option>
						<option value="b2c_users" <?php selected( 'b2c_users', $visibility ); ?>><?php esc_html_e( 'B2C Users Only', 'b2b-sales-kit' ); ?></option>
						<option value="b2b_groups" <?php selected( 'b2b_groups', $visibility ); ?>><?php esc_html_e( 'Specific B2B Groups', 'b2b-sales-kit' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Controls who can see this field in quote forms.', 'b2b-sales-kit' ); ?></p>
				</td>
			</tr>
			
			<tr id="b2bsk-groups-selection" style="<?php echo 'b2b_groups' === $visibility ? '' : 'display: none;'; ?>">
				<th scope="row">
					<label for="b2bsk_field_groups"><?php esc_html_e( 'Select Groups', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<?php $this->render_groups_selection( $post->ID ); ?>
				</td>
			</tr>
			
			<tr>
				<th scope="row">
					<label for="b2bsk_field_required"><?php esc_html_e( 'Required', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<label>
						<input type="checkbox" name="b2bsk_field_required" id="b2bsk_field_required" value="yes" <?php checked( 'yes', $required ); ?> />
						<?php esc_html_e( 'This field is required', 'b2b-sales-kit' ); ?>
					</label>
				</td>
			</tr>
			
			<tr>
				<th scope="row">
					<label for="b2bsk_field_sort_order"><?php esc_html_e( 'Sort Order', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<input type="number" name="b2bsk_field_sort_order" id="b2bsk_field_sort_order" value="<?php echo esc_attr( $sort_order ); ?>" min="0" step="1" />
					<p class="description"><?php esc_html_e( 'Lower numbers appear first.', 'b2b-sales-kit' ); ?></p>
				</td>
			</tr>
			
			<tr>
				<th scope="row">
					<label for="b2bsk_field_type"><?php esc_html_e( 'Field Type', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<select name="b2bsk_field_type" id="b2bsk_field_type">
						<?php foreach ( $this->get_field_types() as $type => $label ) : ?>
							<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $type, $field_type ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			
			<tr>
				<th scope="row">
					<label for="b2bsk_field_label"><?php esc_html_e( 'Field Label', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<input type="text" name="b2bsk_field_label" id="b2bsk_field_label" value="<?php echo esc_attr( $field_label ); ?>" class="regular-text" />
					<p class="description"><?php esc_html_e( 'Label displayed to users for this field.', 'b2b-sales-kit' ); ?></p>
				</td>
			</tr>
			
			<tr>
				<th scope="row">
					<label for="b2bsk_field_placeholder"><?php esc_html_e( 'Placeholder Text', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<input type="text" name="b2bsk_field_placeholder" id="b2bsk_field_placeholder" value="<?php echo esc_attr( $placeholder ); ?>" class="regular-text" />
					<p class="description"><?php esc_html_e( 'Placeholder text shown inside the field (optional).', 'b2b-sales-kit' ); ?></p>
				</td>
			</tr>
			
			<tr id="b2bsk-field-choices" style="<?php echo in_array( $field_type, array( 'select', 'checkboxes' ), true ) ? '' : 'display: none;'; ?>">
				<th scope="row">
					<label for="b2bsk_field_choices"><?php esc_html_e( 'User Choices', 'b2b-sales-kit' ); ?></label>
				</th>
				<td>
					<textarea name="b2bsk_field_choices" id="b2bsk_field_choices" rows="5" class="large-text"><?php echo esc_textarea( $choices ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Enter each option on a new line. For select dropdowns and checkboxes.', 'b2b-sales-kit' ); ?></p>
				</td>
			</tr>
		</table>
		
		<div id="b2bsk-field-preview-section" style="margin-top: 20px; border-top: 1px solid #ddd; padding-top: 20px;">
			<h3><?php esc_html_e( 'Field Preview', 'b2b-sales-kit' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Preview how this field will appear to users on the quote form.', 'b2b-sales-kit' ); ?></p>
			<div id="b2bsk-field-preview" style="border: 1px solid #ddd; padding: 15px; background: #f9f9f9; border-radius: 4px; min-height: 80px;">
				<div class="b2bsk-preview-content">
					<em><?php esc_html_e( 'Field preview will appear here...', 'b2b-sales-kit' ); ?></em>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render groups selection checkboxes.
	 *
	 * @param int $post_id Post ID.
	 */
	private function render_groups_selection( $post_id ) {
		$selected_groups = get_post_meta( $post_id, '_b2bsk_field_groups', true );
		if ( ! is_array( $selected_groups ) ) {
			$selected_groups = array();
		}
		
		$groups = get_posts( array(
			'post_type'      => 'b2bsk_group',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );
		
		if ( empty( $groups ) ) {
			echo '<p><em>' . esc_html__( 'No customer groups available. Create groups first.', 'b2b-sales-kit' ) . '</em></p>';
			return;
		}
		
		echo '<div class="b2bsk-groups-checkboxes">';
		foreach ( $groups as $group ) {
			$checked = in_array( $group->ID, $selected_groups, true );
			echo '<label>';
			echo '<input type="checkbox" name="b2bsk_field_groups[]" value="' . esc_attr( $group->ID ) . '"' . checked( true, $checked, false ) . ' />';
			echo ' ' . esc_html( $group->post_title );
			echo '</label><br>';
		}
		echo '</div>';
	}

	/**
	 * Save quote field meta data.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_field_meta( $post_id, $post ) {
		// Verify nonce
		if ( ! isset( $_POST['b2bsk_qfield_meta_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_qfield_meta_nonce'], 'b2bsk_qfield_meta' ) ) {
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

		// Save field settings
		$enabled = isset( $_POST['b2bsk_field_enabled'] ) ? 'yes' : 'no';
		update_post_meta( $post_id, '_b2bsk_field_enabled', sanitize_text_field( $enabled ) );

		$visibility = sanitize_text_field( $_POST['b2bsk_field_visibility'] ?? 'all_users' );
		update_post_meta( $post_id, '_b2bsk_field_visibility', $visibility );

		$required = isset( $_POST['b2bsk_field_required'] ) ? 'yes' : 'no';
		update_post_meta( $post_id, '_b2bsk_field_required', sanitize_text_field( $required ) );

		$sort_order = absint( $_POST['b2bsk_field_sort_order'] ?? 10 );
		update_post_meta( $post_id, '_b2bsk_field_sort_order', $sort_order );

		$field_type = sanitize_text_field( $_POST['b2bsk_field_type'] ?? 'text' );
		update_post_meta( $post_id, '_b2bsk_field_type', $field_type );

		$field_label = sanitize_text_field( $_POST['b2bsk_field_label'] ?? '' );
		update_post_meta( $post_id, '_b2bsk_field_label', $field_label );

		$placeholder = sanitize_text_field( $_POST['b2bsk_field_placeholder'] ?? '' );
		update_post_meta( $post_id, '_b2bsk_field_placeholder', $placeholder );

		$choices = sanitize_textarea_field( $_POST['b2bsk_field_choices'] ?? '' );
		update_post_meta( $post_id, '_b2bsk_field_choices', $choices );

		// Save selected groups
		$selected_groups = array();
		if ( 'b2b_groups' === $visibility && isset( $_POST['b2bsk_field_groups'] ) ) {
			$selected_groups = array_map( 'absint', $_POST['b2bsk_field_groups'] );
		}
		update_post_meta( $post_id, '_b2bsk_field_groups', $selected_groups );

		// Update menu_order for sorting
		if ( $post->menu_order !== $sort_order ) {
			wp_update_post( array(
				'ID'         => $post_id,
				'menu_order' => $sort_order,
			) );
		}

		// Clear relevant caches
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}
	}

	/**
	 * Add admin columns for quote fields.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_admin_columns( $columns ) {
		$new_columns = array();
		
		// Add checkbox and title
		$new_columns['cb'] = $columns['cb'];
		$new_columns['title'] = $columns['title'];
		
		// Add custom columns
		$new_columns['field_label'] = __( 'Field Label', 'b2b-sales-kit' );
		$new_columns['field_visibility'] = __( 'Field Visibility', 'b2b-sales-kit' );
		$new_columns['field_type'] = __( 'Field Type', 'b2b-sales-kit' );
		$new_columns['required'] = __( 'Required', 'b2b-sales-kit' );
		$new_columns['sort_order'] = __( 'Sort Order', 'b2b-sales-kit' );
		$new_columns['enabled'] = __( 'Enabled', 'b2b-sales-kit' );
		
		// Date column removed - not useful for configuration management
		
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
			case 'title':
				// Add drag handle before the title
				echo '<span class="dashicons dashicons-menu-alt b2bsk-drag-handle" title="' . esc_attr__( 'Drag to reorder', 'b2b-sales-kit' ) . '"></span>';
				break;
				
			case 'field_label':
				$label = get_post_meta( $post_id, '_b2bsk_field_label', true );
				echo esc_html( $label ?: __( 'No label', 'b2b-sales-kit' ) );
				break;
				
			case 'field_visibility':
				$visibility = get_post_meta( $post_id, '_b2bsk_field_visibility', true );
				$visibility_labels = array(
					'all_users'  => __( 'All Users', 'b2b-sales-kit' ),
					'logged_out' => __( 'Logged Out', 'b2b-sales-kit' ),
					'b2c_users'  => __( 'B2C Users', 'b2b-sales-kit' ),
					'b2b_groups' => __( 'Specific Groups', 'b2b-sales-kit' ),
				);
				echo esc_html( $visibility_labels[ $visibility ] ?? $visibility );
				break;
				
			case 'field_type':
				$type = get_post_meta( $post_id, '_b2bsk_field_type', true );
				$type_labels = $this->get_field_types();
				echo esc_html( $type_labels[ $type ] ?? $type );
				break;
				
			case 'required':
				$required = get_post_meta( $post_id, '_b2bsk_field_required', true );
				if ( 'yes' === $required ) {
					echo '<span class="dashicons dashicons-yes-alt" style="color: #46b450;" title="' . esc_attr__( 'Required', 'b2b-sales-kit' ) . '"></span>';
				} else {
					echo '<span class="dashicons dashicons-minus" style="color: #ccc;" title="' . esc_attr__( 'Optional', 'b2b-sales-kit' ) . '"></span>';
				}
				break;
				
			case 'sort_order':
				$sort_order = get_post_meta( $post_id, '_b2bsk_field_sort_order', true );
				echo esc_html( $sort_order ?: '10' );
				break;
				
			case 'enabled':
				$enabled = get_post_meta( $post_id, '_b2bsk_field_enabled', true );
				if ( 'yes' === $enabled ) {
					echo '<span class="dashicons dashicons-yes-alt" style="color: #46b450;" title="' . esc_attr__( 'Enabled', 'b2b-sales-kit' ) . '"></span>';
				} else {
					echo '<span class="dashicons dashicons-dismiss" style="color: #dc3232;" title="' . esc_attr__( 'Disabled', 'b2b-sales-kit' ) . '"></span>';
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
		$sortable_columns['sort_order'] = 'menu_order';
		$sortable_columns['field_type'] = '_b2bsk_field_type';
		$sortable_columns['enabled'] = '_b2bsk_field_enabled';
		
		return $sortable_columns;
	}


	/**
	 * Enqueue admin scripts and styles.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_admin_scripts( $hook_suffix ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		
		// Edit/new post pages
		if ( in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) && 'b2bsk_qfield' === $screen->post_type ) {
			wp_enqueue_script(
				'b2bsk-quote-fields-admin',
				plugin_dir_url( __FILE__ ) . 'assets/quote-fields-admin.js',
				array( 'jquery' ),
				'1.0.0',
				true
			);
			
			wp_enqueue_style(
				'b2bsk-quote-fields-admin',
				plugin_dir_url( __FILE__ ) . 'assets/quote-fields-admin.css',
				array(),
				'1.0.0'
			);
		}
		
		// List table page
		if ( 'edit.php' === $hook_suffix && 'b2bsk_qfield' === $screen->post_type ) {
			wp_enqueue_script( 'jquery-ui-sortable' );
			
			wp_enqueue_script(
				'b2bsk-quote-fields-list',
				plugin_dir_url( __FILE__ ) . 'assets/quote-fields-list.js',
				array( 'jquery', 'jquery-ui-sortable' ),
				'1.0.0',
				true
			);
			
			wp_localize_script(
				'b2bsk-quote-fields-list',
				'b2bsk_quote_fields_admin',
				array(
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'nonces' => array(
						'reorder_fields' => wp_create_nonce( 'b2bsk_reorder_fields' ),
						'field_templates' => wp_create_nonce( 'b2bsk_field_templates' ),
					),
					'strings' => array(
						'reorder_success' => __( 'Fields reordered successfully', 'b2b-sales-kit' ),
						'reorder_error' => __( 'Error reordering fields', 'b2b-sales-kit' ),
						'template_button' => __( 'Create from Template', 'b2b-sales-kit' ),
						'template_modal_title' => __( 'Create Fields from Template', 'b2b-sales-kit' ),
						'template_modal_description' => __( 'Choose a template to quickly create multiple fields with predefined settings.', 'b2b-sales-kit' ),
						'template_create_button' => __( 'Create Fields', 'b2b-sales-kit' ),
						'template_cancel_button' => __( 'Cancel', 'b2b-sales-kit' ),
						'template_loading' => __( 'Loading templates...', 'b2b-sales-kit' ),
						'template_creating' => __( 'Creating fields...', 'b2b-sales-kit' ),
						'template_success' => __( 'Fields created successfully!', 'b2b-sales-kit' ),
						'template_error' => __( 'Error creating fields from template', 'b2b-sales-kit' ),
					),
				)
			);
			
			wp_enqueue_style(
				'b2bsk-quote-fields-list',
				plugin_dir_url( __FILE__ ) . 'assets/quote-fields-list.css',
				array(),
				'1.0.0'
			);
		}
	}

	/**
	 * Get available field types.
	 *
	 * @return array Array of field types with labels.
	 */
	public function get_field_types() {
		$standard_types = array(
			'text'       => __( 'Text', 'b2b-sales-kit' ),
			'textarea'   => __( 'Textarea', 'b2b-sales-kit' ),
			'number'     => __( 'Number', 'b2b-sales-kit' ),
			'tel'        => __( 'Telephone', 'b2b-sales-kit' ),
			'email'      => __( 'Email', 'b2b-sales-kit' ),
			'select'     => __( 'Select Dropdown', 'b2b-sales-kit' ),
			'checkboxes' => __( 'Checkboxes', 'b2b-sales-kit' ),
			'file'       => __( 'File Upload', 'b2b-sales-kit' ),
			'date'       => __( 'Date', 'b2b-sales-kit' ),
			'time'       => __( 'Time', 'b2b-sales-kit' ),
		);
		
		$address_types = $this->get_address_field_types();
		
		return array_merge( $standard_types, $address_types );
	}

	/**
	 * Get available address field types.
	 *
	 * @return array Address field types with labels.
	 */
	private function get_address_field_types() {
		return array(
			'address_billing'  => __( 'Billing Address', 'b2b-sales-kit' ),
			'address_shipping' => __( 'Shipping Address', 'b2b-sales-kit' ),
			'address_company'  => __( 'Company Address', 'b2b-sales-kit' ),
		);
	}

	/**
	 * Get WooCommerce address fields for a specific type.
	 *
	 * @param string $type Address type (billing/shipping/company).
	 * @param string $country Country code for localization.
	 * @return array Address fields array.
	 */
	public function get_wc_address_fields( $type = 'billing', $country = '' ) {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}
		
		$countries = WC()->countries;
		$base_fields = $countries->get_address_fields( $country, $type . '_' );
		
		// Customize for quote context
		foreach ( $base_fields as $key => &$field ) {
			$field['required'] = false; // Make optional for quotes
			$field['class'][] = 'b2bsk-address-field';
			$field['class'][] = 'b2bsk-address-' . $type;
			$field['priority'] = isset( $field['priority'] ) ? $field['priority'] : 50;
		}
		
		return $base_fields;
	}

	/**
	 * Get user's existing address data for pre-population.
	 *
	 * @param int $user_id User ID.
	 * @param string $address_type Address type.
	 * @return array Address data.
	 */
	public function get_user_address_prefill( $user_id, $address_type = 'billing' ) {
		if ( ! $user_id || ! class_exists( '\WC_Customer' ) ) {
			return array();
		}
		
		$customer = new \WC_Customer( $user_id );
		
		switch ( $address_type ) {
			case 'billing':
				return $customer->get_billing();
			case 'shipping':
				return $customer->get_shipping();
			case 'company':
				// Use billing address with company emphasis
				$billing = $customer->get_billing();
				return array_merge( $billing, array(
					'company' => $billing['company'] ?: get_user_meta( $user_id, 'billing_company', true )
				) );
		}
		
		return array();
	}

	/**
	 * Get enabled quote fields for current user.
	 *
	 * @param int $user_id User ID (0 for current user).
	 * @return array Array of field data.
	 */
	public function get_fields_for_user( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		
		// Get cache key
		$cache_key = 'b2b_sales_kit_quote_fields_' . $user_id;
		$fields = get_transient( $cache_key );
		
		if ( false !== $fields ) {
			return $fields;
		}
		
		// Query for enabled fields
		$posts = get_posts( array(
			'post_type'      => 'b2bsk_qfield',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_field_enabled',
					'value'   => 'yes',
					'compare' => '=',
				),
			),
		) );
		
		$fields = array();
		foreach ( $posts as $post ) {
			if ( $this->is_field_visible_to_user( $post->ID, $user_id ) ) {
				$fields[] = array(
					'id'          => $post->ID,
					'title'       => $post->post_title,
					'label'       => get_post_meta( $post->ID, '_b2bsk_field_label', true ),
					'type'        => get_post_meta( $post->ID, '_b2bsk_field_type', true ),
					'required'    => get_post_meta( $post->ID, '_b2bsk_field_required', true ),
					'placeholder' => get_post_meta( $post->ID, '_b2bsk_field_placeholder', true ),
					'choices'     => get_post_meta( $post->ID, '_b2bsk_field_choices', true ),
					'sort_order'  => get_post_meta( $post->ID, '_b2bsk_field_sort_order', true ),
				);
			}
		}
		
		// Cache for 1 hour
		set_transient( $cache_key, $fields, HOUR_IN_SECONDS );
		
		return $fields;
	}

	/**
	 * Check if field is visible to specific user.
	 *
	 * @param int $field_id Field post ID.
	 * @param int $user_id  User ID.
	 * @return bool Whether field is visible.
	 */
	private function is_field_visible_to_user( $field_id, $user_id ) {
		$visibility = get_post_meta( $field_id, '_b2bsk_field_visibility', true );
		
		switch ( $visibility ) {
			case 'all_users':
				return true;
				
			case 'logged_out':
				return ! $user_id;
				
			case 'b2c_users':
				if ( ! $user_id ) {
					return false;
				}
				// Check if user is NOT a B2B user
				if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
					return ! b2bsk()->get_core()->get_helper()->is_b2b_user( $user_id );
				}
				return true;
				
			case 'b2b_groups':
				if ( ! $user_id ) {
					return false;
				}
				
				$selected_groups = get_post_meta( $field_id, '_b2bsk_field_groups', true );
				if ( empty( $selected_groups ) ) {
					return false;
				}
				
				// Check if user is in any of the selected groups
				if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
					$user_group = b2bsk()->get_core()->get_helper()->get_user_group( $user_id );
					return $user_group && in_array( $user_group, $selected_groups, true );
				}
				return false;
				
			default:
				return false;
		}
	}

	/**
	 * AJAX handler for reordering quote fields.
	 */
	public function ajax_reorder_fields() {
		// Security check
		if ( ! check_ajax_referer( 'b2bsk_reorder_fields', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		// Capability check
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		// Get the field order
		$field_order = isset( $_POST['field_order'] ) ? array_map( 'absint', $_POST['field_order'] ) : array();
		
		if ( empty( $field_order ) ) {
			wp_send_json_error( array( 'message' => __( 'No field order provided', 'b2b-sales-kit' ) ) );
			return;
		}

		// Update the menu_order for each field
		$updated_count = 0;
		foreach ( $field_order as $index => $field_id ) {
			$new_order = ( $index + 1 ) * 10; // Start at 10, increment by 10
			
			$result = wp_update_post( array(
				'ID'         => $field_id,
				'menu_order' => $new_order,
			) );
			
			if ( $result && ! is_wp_error( $result ) ) {
				// Also update the meta value for consistency
				update_post_meta( $field_id, '_b2bsk_field_sort_order', $new_order );
				$updated_count++;
			}
		}

		// Clear caches
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		wp_send_json_success( array( 
			'message' => sprintf( __( '%d fields reordered successfully', 'b2b-sales-kit' ), $updated_count ),
			'updated_count' => $updated_count 
		) );
	}

	/**
	 * Add bulk actions to quote fields list table.
	 *
	 * @param array $actions Existing bulk actions.
	 * @return array Modified bulk actions.
	 */
	public function add_bulk_actions( $actions ) {
		$actions['b2bsk_enable_fields'] = __( 'Enable Fields', 'b2b-sales-kit' );
		$actions['b2bsk_disable_fields'] = __( 'Disable Fields', 'b2b-sales-kit' );
		return $actions;
	}

	/**
	 * Handle bulk actions for quote fields.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $doaction    Action name.
	 * @param array  $post_ids    Selected post IDs.
	 * @return string Modified redirect URL.
	 */
	public function handle_bulk_actions( $redirect_to, $doaction, $post_ids ) {
		if ( ! in_array( $doaction, array( 'b2bsk_enable_fields', 'b2bsk_disable_fields' ), true ) ) {
			return $redirect_to;
		}

		// Security check
		if ( ! current_user_can( 'edit_posts' ) ) {
			return $redirect_to;
		}

		$processed_count = 0;
		$new_value = ( 'b2bsk_enable_fields' === $doaction ) ? 'yes' : 'no';

		foreach ( $post_ids as $post_id ) {
			if ( get_post_type( $post_id ) === 'b2bsk_qfield' ) {
				update_post_meta( $post_id, '_b2bsk_field_enabled', $new_value );
				$processed_count++;
			}
		}

		// Clear caches
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		// Add notice parameter to redirect URL
		$redirect_to = add_query_arg( 'b2bsk_bulk_action', $doaction, $redirect_to );
		$redirect_to = add_query_arg( 'b2bsk_processed', $processed_count, $redirect_to );

		return $redirect_to;
	}

	/**
	 * Get predefined field templates.
	 *
	 * @return array Array of field templates.
	 */
	public function get_field_templates() {
		$templates = array(
			'contact_info' => array(
				'name' => __( 'Contact Information', 'b2b-sales-kit' ),
				'description' => __( 'Basic contact fields for quotes', 'b2b-sales-kit' ),
				'fields' => array(
					array(
						'title' => __( 'Full Name', 'b2b-sales-kit' ),
						'type' => 'text',
						'label' => __( 'Full Name', 'b2b-sales-kit' ),
						'required' => 'yes',
						'placeholder' => 'Enter your full name',
						'sort_order' => 10,
					),
					array(
						'title' => __( 'Email Address', 'b2b-sales-kit' ),
						'type' => 'email',
						'label' => __( 'Email Address', 'b2b-sales-kit' ),
						'required' => 'yes',
						'placeholder' => 'Enter your email address',
						'sort_order' => 20,
					),
					array(
						'title' => __( 'Phone Number', 'b2b-sales-kit' ),
						'type' => 'tel',
						'label' => __( 'Phone Number', 'b2b-sales-kit' ),
						'required' => 'no',
						'placeholder' => 'Enter your phone number',
						'sort_order' => 30,
					),
					array(
						'title' => __( 'Company Name', 'b2b-sales-kit' ),
						'type' => 'text',
						'label' => __( 'Company Name', 'b2b-sales-kit' ),
						'required' => 'no',
						'placeholder' => 'Enter your company name',
						'sort_order' => 40,
					),
				),
			),
			'project_details' => array(
				'name' => __( 'Project Details', 'b2b-sales-kit' ),
				'description' => __( 'Fields for project-based quotes', 'b2b-sales-kit' ),
				'fields' => array(
					array(
						'title' => __( 'Project Title', 'b2b-sales-kit' ),
						'type' => 'text',
						'label' => __( 'Project Title', 'b2b-sales-kit' ),
						'required' => 'yes',
						'placeholder' => 'Enter project title',
						'sort_order' => 10,
					),
					array(
						'title' => __( 'Project Description', 'b2b-sales-kit' ),
						'type' => 'textarea',
						'label' => __( 'Project Description', 'b2b-sales-kit' ),
						'required' => 'yes',
						'placeholder' => 'Describe your project requirements',
						'sort_order' => 20,
					),
					array(
						'title' => __( 'Timeline', 'b2b-sales-kit' ),
						'type' => 'select',
						'label' => __( 'Required Timeline', 'b2b-sales-kit' ),
						'required' => 'yes',
						'choices' => "ASAP\n1-2 weeks\n2-4 weeks\n1-2 months\n3+ months",
						'sort_order' => 30,
					),
					array(
						'title' => __( 'Budget Range', 'b2b-sales-kit' ),
						'type' => 'select',
						'label' => __( 'Budget Range', 'b2b-sales-kit' ),
						'required' => 'no',
						'choices' => "Under $1,000\n$1,000 - $5,000\n$5,000 - $10,000\n$10,000 - $25,000\n$25,000+",
						'sort_order' => 40,
					),
				),
			),
			'shipping_address' => array(
				'name' => __( 'Shipping Information', 'b2b-sales-kit' ),
				'description' => __( 'Address fields for shipping quotes', 'b2b-sales-kit' ),
				'fields' => array(
					array(
						'title' => __( 'Shipping Address', 'b2b-sales-kit' ),
						'type' => 'address_shipping',
						'label' => '',
						'required' => 'yes',
						'placeholder' => '',
						'sort_order' => 10,
					),
					array(
						'title' => __( 'Delivery Instructions', 'b2b-sales-kit' ),
						'type' => 'textarea',
						'label' => __( 'Special Delivery Instructions', 'b2b-sales-kit' ),
						'required' => 'no',
						'placeholder' => 'Any special delivery requirements or instructions',
						'sort_order' => 20,
					),
					array(
						'title' => __( 'Preferred Delivery Date', 'b2b-sales-kit' ),
						'type' => 'date',
						'label' => __( 'Preferred Delivery Date', 'b2b-sales-kit' ),
						'required' => 'no',
						'placeholder' => 'YYYY-MM-DD',
						'sort_order' => 30,
					),
				),
			),
			'service_request' => array(
				'name' => __( 'Service Request', 'b2b-sales-kit' ),
				'description' => __( 'Fields for service-based quotes', 'b2b-sales-kit' ),
				'fields' => array(
					array(
						'title' => __( 'Service Type', 'b2b-sales-kit' ),
						'type' => 'select',
						'label' => __( 'Type of Service', 'b2b-sales-kit' ),
						'required' => 'yes',
						'choices' => "Consultation\nImplementation\nMaintenance\nTraining\nSupport",
						'sort_order' => 10,
					),
					array(
						'title' => __( 'Service Description', 'b2b-sales-kit' ),
						'type' => 'textarea',
						'label' => __( 'Service Description', 'b2b-sales-kit' ),
						'required' => 'yes',
						'placeholder' => 'Describe the service you need',
						'sort_order' => 20,
					),
					array(
						'title' => __( 'Service Location', 'b2b-sales-kit' ),
						'type' => 'select',
						'label' => __( 'Service Location', 'b2b-sales-kit' ),
						'required' => 'yes',
						'choices' => "On-site\nRemote\nHybrid",
						'sort_order' => 30,
					),
					array(
						'title' => __( 'Additional Requirements', 'b2b-sales-kit' ),
						'type' => 'checkboxes',
						'label' => __( 'Additional Requirements', 'b2b-sales-kit' ),
						'required' => 'no',
						'choices' => "Emergency service\nAfter hours\nWeekend availability\nMultiple locations\nTraining included",
						'sort_order' => 40,
					),
				),
			),
		);

		return apply_filters( 'b2bsk_quote_field_templates', $templates );
	}

	/**
	 * AJAX handler to get field templates.
	 */
	public function ajax_get_field_templates() {
		// Security check
		if ( ! check_ajax_referer( 'b2bsk_field_templates', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		// Capability check
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$templates = $this->get_field_templates();
		wp_send_json_success( $templates );
	}

	/**
	 * AJAX handler to create fields from template.
	 */
	public function ajax_create_from_template() {
		// Security check
		if ( ! check_ajax_referer( 'b2bsk_field_templates', 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		// Capability check
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'b2b-sales-kit' ) ), 403 );
			return;
		}

		$template_id = sanitize_key( $_POST['template_id'] ?? '' );
		if ( empty( $template_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Template ID is required', 'b2b-sales-kit' ) ) );
			return;
		}

		$templates = $this->get_field_templates();
		if ( ! isset( $templates[ $template_id ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Template not found', 'b2b-sales-kit' ) ) );
			return;
		}

		$template = $templates[ $template_id ];
		$created_fields = array();

		foreach ( $template['fields'] as $field_data ) {
			// Create new post
			$post_data = array(
				'post_title'   => $field_data['title'],
				'post_type'    => 'b2bsk_qfield',
				'post_status'  => 'publish',
				'menu_order'   => $field_data['sort_order'],
			);

			$post_id = wp_insert_post( $post_data );
			if ( is_wp_error( $post_id ) ) {
				continue;
			}

			// Set field meta
			update_post_meta( $post_id, '_b2bsk_field_enabled', 'yes' );
			update_post_meta( $post_id, '_b2bsk_field_visibility', 'all_users' );
			update_post_meta( $post_id, '_b2bsk_field_required', $field_data['required'] );
			update_post_meta( $post_id, '_b2bsk_field_sort_order', $field_data['sort_order'] );
			update_post_meta( $post_id, '_b2bsk_field_type', $field_data['type'] );
			update_post_meta( $post_id, '_b2bsk_field_label', $field_data['label'] );
			update_post_meta( $post_id, '_b2bsk_field_placeholder', $field_data['placeholder'] );
			
			if ( isset( $field_data['choices'] ) ) {
				update_post_meta( $post_id, '_b2bsk_field_choices', $field_data['choices'] );
			}

			$created_fields[] = array(
				'id' => $post_id,
				'title' => $field_data['title'],
				'type' => $field_data['type'],
			);
		}

		// Clear caches
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		wp_send_json_success( array(
			'message' => sprintf( __( '%d fields created from template "%s"', 'b2b-sales-kit' ), count( $created_fields ), $template['name'] ),
			'created_fields' => $created_fields,
			'template_name' => $template['name'],
		) );
	}

	/**
	 * Clean up field-related caches.
	 */
	private function cleanup_field_caches() {
		// Clear any field-related transients
		global $wpdb;
		$pattern = 'b2bsk_field_%';
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			"_transient_$pattern"
		) );
	}
}
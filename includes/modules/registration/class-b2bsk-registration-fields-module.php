<?php
/**
 * Registration Fields Module
 *
 * Handles custom registration fields functionality including CPT registration,
 * metaboxes, frontend form rendering, validation, and billing integration.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Registration
 */

namespace B2BSalesKit\Modules\Registration;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Registration fields module class.
 */
class B2BSK_Registration_Fields_Module implements B2BSK_Module_Interface {

	/**
	 * Initialize the registration fields module.
	 */
	public function init() {
		// Check if required modules are active
		if ( ! $this->check_dependencies() ) {
			add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
			return; // Don't initialize if dependencies missing
		}

		$this->register_cpt();
		$this->init_hooks();

		// Register with module manager
		add_action( 'b2bsk_register_modules', array( $this, 'register_with_manager' ) );
	}

	/**
	 * Register the registration fields custom post type.
	 */
	private function register_cpt() {
		$args = array(
			'label'               => __( 'Registration Fields', 'b2b-sales-kit' ),
			'labels'             => array(
				'name'                  => _x( 'Registration Fields', 'Post type general name', 'b2b-sales-kit' ),
				'singular_name'         => _x( 'Registration Field', 'Post type singular name', 'b2b-sales-kit' ),
				'menu_name'             => _x( 'Registration Fields', 'Admin Menu text', 'b2b-sales-kit' ),
				'name_admin_bar'        => _x( 'Registration Field', 'Add New on Toolbar', 'b2b-sales-kit' ),
				'add_new'               => __( 'Add New', 'b2b-sales-kit' ),
				'add_new_item'          => __( 'Add New Registration Field', 'b2b-sales-kit' ),
				'new_item'              => __( 'New Registration Field', 'b2b-sales-kit' ),
				'edit_item'             => __( 'Edit Registration Field', 'b2b-sales-kit' ),
				'view_item'             => __( 'View Registration Field', 'b2b-sales-kit' ),
				'all_items'             => __( 'Registration Fields', 'b2b-sales-kit' ),
				'search_items'          => __( 'Search Registration Fields', 'b2b-sales-kit' ),
				'parent_item_colon'     => __( 'Parent Registration Fields:', 'b2b-sales-kit' ),
				'not_found'             => __( 'No registration fields found.', 'b2b-sales-kit' ),
				'not_found_in_trash'    => __( 'No registration fields found in Trash.', 'b2b-sales-kit' ),
			),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => 'b2b-sales-kit',
			'query_var'          => true,
			'rewrite'            => array( 'slug' => 'registration-fields' ),
			'capability_type'    => 'product',
			'map_meta_cap'       => true,
			'has_archive'        => false,
			'hierarchical'       => false,
			'menu_position'      => null,
			'supports'           => array( 'title', 'menu_order' ),
		);

		register_post_type( 'b2bsk_reg_field', $args );
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Metaboxes
		add_action( 'add_meta_boxes', array( $this, 'add_metaboxes' ) );
		add_action( 'save_post_b2bsk_reg_field', array( $this, 'save_field_meta' ), 10, 2 );

		// Admin columns
		add_filter( 'manage_b2bsk_reg_field_posts_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_b2bsk_reg_field_posts_custom_column', array( $this, 'display_admin_columns' ), 10, 2 );
		add_filter( 'manage_edit-b2bsk_reg_field_sortable_columns', array( $this, 'make_columns_sortable' ) );

		// Frontend registration form - use early priority to appear before privacy policy
		add_action( 'woocommerce_register_form', array( $this, 'add_custom_fields' ), 5 );

		// Billing fields
		add_filter( 'woocommerce_billing_fields', array( $this, 'add_billing_fields' ) );

		// Data saving
		add_action( 'woocommerce_created_customer', array( $this, 'save_registration_data' ) );
		add_action( 'user_register', array( $this, 'save_registration_data' ) );
		add_action( 'woocommerce_save_account_details', array( $this, 'save_account_details' ) );
		add_action( 'woocommerce_checkout_update_user_meta', array( $this, 'save_checkout_data' ) );
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_order_data' ) );

		// Validation
		add_action( 'woocommerce_process_registration_errors', array( $this, 'validate_registration_fields' ) );
		add_action( 'woocommerce_save_account_details_errors', array( $this, 'validate_account_fields' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_checkout_fields' ) );

		// Admin scripts for sortable
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'wp_ajax_b2bsk_update_reg_field_order', array( $this, 'ajax_update_field_order' ) );

		// Bulk actions
		add_filter( 'bulk_actions-edit-b2bsk_reg_field', array( $this, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-b2bsk_reg_field', array( $this, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'bulk_action_notices' ) );

		// Frontend scripts for dynamic field loading
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
		add_action( 'wp_ajax_b2b_sales_kit_get_registration_fields', array( $this, 'ajax_get_registration_fields' ) );
		add_action( 'wp_ajax_nopriv_b2b_sales_kit_get_registration_fields', array( $this, 'ajax_get_registration_fields' ) );
		
		// Template-related AJAX handlers - DISABLED: Now handled by unified custom fields module
		// add_action( 'wp_ajax_b2bsk_get_field_templates', array( $this, 'ajax_get_field_templates' ) );
		// add_action( 'wp_ajax_b2bsk_create_from_template', array( $this, 'ajax_create_from_template' ) );
	}

	/**
	 * Add metaboxes for registration fields.
	 */
	public function add_metaboxes() {
		add_meta_box(
			'b2bsk-reg-field-settings',
			__( 'Registration Field Settings', 'b2b-sales-kit' ),
			array( $this, 'render_settings_metabox' ),
			'b2bsk_reg_field',
			'normal',
			'default'
		);

		add_meta_box(
			'b2bsk-reg-field-billing',
			__( 'Billing Options', 'b2b-sales-kit' ),
			array( $this, 'render_billing_metabox' ),
			'b2bsk_reg_field',
			'normal',
			'default'
		);
	}

	/**
	 * Render registration field settings metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_settings_metabox( $post ) {
		wp_nonce_field( 'b2bsk_reg_field_meta', 'b2bsk_reg_field_meta_nonce' );
		
		$enabled = get_post_meta( $post->ID, '_b2bsk_reg_field_status', true );
		$role = get_post_meta( $post->ID, '_b2bsk_reg_field_role', true );
		$multiple_roles = get_post_meta( $post->ID, '_b2bsk_reg_field_multiple_roles', true );
		$required = get_post_meta( $post->ID, '_b2bsk_reg_field_required', true );
		$editable = get_post_meta( $post->ID, '_b2bsk_reg_field_editable', true );
		$field_type = get_post_meta( $post->ID, '_b2bsk_reg_field_type', true );
		$field_label = get_post_meta( $post->ID, '_b2bsk_reg_field_label', true );
		$placeholder = get_post_meta( $post->ID, '_b2bsk_reg_field_placeholder', true );
		$user_choices = get_post_meta( $post->ID, '_b2bsk_reg_field_user_choices', true );
		
		// Default values
		if ( '' === $enabled ) {
			$enabled = 'yes';
		}
		if ( '' === $role ) {
			$role = 'all';
		}
		if ( '' === $field_type ) {
			$field_type = 'text';
		}
		
		echo '<table class="form-table">';
		
		// Enabled checkbox
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Enabled', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="_b2bsk_reg_field_status" value="yes"' . checked( 'yes', $enabled, false ) . '> ';
		echo esc_html__( 'Enable this registration field', 'b2b-sales-kit' );
		echo '</label>';
		echo '</td>';
		echo '</tr>';
		
		// Registration role
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Registration Role', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<select name="_b2bsk_reg_field_role" id="reg_field_role">';
		echo '<option value="all"' . selected( 'all', $role, false ) . '>' . esc_html__( 'All Roles', 'b2b-sales-kit' ) . '</option>';
		echo '<option value="multiple"' . selected( 'multiple', $role, false ) . '>' . esc_html__( 'Select Multiple Roles', 'b2b-sales-kit' ) . '</option>';
		
		// Get registration roles - only if modules are active
		if ( $this->check_dependencies() ) {
			$roles = get_posts( array(
				'post_type'      => 'b2bsk_reg_role',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			) );
			
			foreach ( $roles as $reg_role ) {
				echo '<option value="' . esc_attr( $reg_role->ID ) . '"' . selected( $reg_role->ID, $role, false ) . '>' . esc_html( $reg_role->post_title ) . '</option>';
			}
		} else {
			echo '<option disabled>' . esc_html__( 'Registration Roles module not active', 'b2b-sales-kit' ) . '</option>';
		}
		
		echo '</select>';
		echo '</td>';
		echo '</tr>';
		
		// Multiple roles selection
		echo '<tr id="multiple_roles_row" style="display: ' . ( 'multiple' === $role ? 'table-row' : 'none' ) . ';">';
		echo '<th scope="row">' . esc_html__( 'Select Roles', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		if ( $this->check_dependencies() && isset( $roles ) ) {
			$selected_roles = explode( ',', $multiple_roles );
			foreach ( $roles as $reg_role ) {
				$checked = in_array( $reg_role->ID, $selected_roles ) ? 'checked' : '';
				echo '<label><input type="checkbox" name="_b2bsk_reg_field_multiple_roles[]" value="' . esc_attr( $reg_role->ID ) . '" ' . $checked . '> ' . esc_html( $reg_role->post_title ) . '</label><br>';
			}
		} else {
			echo '<p>' . esc_html__( 'Registration Roles module not active', 'b2b-sales-kit' ) . '</p>';
		}
		echo '</td>';
		echo '</tr>';
		
		// Sort Order field
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Sort Order', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<input type="number" name="_b2bsk_reg_field_sort_order" value="' . esc_attr( $post->menu_order ) . '" min="0" step="1" class="small-text" />';
		echo '<p class="description">' . esc_html__( 'Lower numbers appear first. You can also drag and drop rows in the field list to reorder.', 'b2b-sales-kit' ) . '</p>';
		echo '</td>';
		echo '</tr>';
		
		// Required checkbox
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Required', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="_b2bsk_reg_field_required" value="yes"' . checked( 'yes', $required, false ) . '> ';
		echo esc_html__( 'This field is required', 'b2b-sales-kit' );
		echo '</label>';
		echo '</td>';
		echo '</tr>';
		
		// Editable post-registration
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Editable Post-Registration', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="_b2bsk_reg_field_editable" value="yes"' . checked( 'yes', $editable, false ) . '> ';
		echo esc_html__( 'Users can edit this field after registration', 'b2b-sales-kit' );
		echo '</label>';
		echo '</td>';
		echo '</tr>';
		
		// Field type
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Field Type', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<select name="_b2bsk_reg_field_type" id="field_type">';
		$field_types = array(
			'text'       => __( 'Text', 'b2b-sales-kit' ),
			'textarea'   => __( 'Textarea', 'b2b-sales-kit' ),
			'number'     => __( 'Number', 'b2b-sales-kit' ),
			'tel'        => __( 'Phone', 'b2b-sales-kit' ),
			'select'     => __( 'Select', 'b2b-sales-kit' ),
			'checkboxes' => __( 'Checkboxes', 'b2b-sales-kit' ),
			'radio'      => __( 'Radio', 'b2b-sales-kit' ),
			'email'      => __( 'Email', 'b2b-sales-kit' ),
			'file'       => __( 'File Upload', 'b2b-sales-kit' ),
			'date'       => __( 'Date', 'b2b-sales-kit' ),
			'time'       => __( 'Time', 'b2b-sales-kit' ),
		);
		
		foreach ( $field_types as $type => $label ) {
			echo '<option value="' . esc_attr( $type ) . '"' . selected( $type, $field_type, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '</td>';
		echo '</tr>';
		
		// Field label
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Field Label', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<input type="text" name="_b2bsk_reg_field_label" value="' . esc_attr( $field_label ) . '" class="regular-text">';
		echo '</td>';
		echo '</tr>';
		
		// Placeholder text
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Placeholder Text', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<input type="text" name="_b2bsk_reg_field_placeholder" value="' . esc_attr( $placeholder ) . '" class="regular-text">';
		echo '</td>';
		echo '</tr>';
		
		// User choices
		echo '<tr id="user_choices_row" style="display: ' . ( in_array( $field_type, array( 'select', 'checkboxes', 'radio' ) ) ? 'table-row' : 'none' ) . ';">';
		echo '<th scope="row">' . esc_html__( 'User Choices (Options)', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<textarea name="_b2bsk_reg_field_user_choices" rows="4" class="regular-text" placeholder="' . esc_attr__( 'Enter options separated by commas', 'b2b-sales-kit' ) . '">' . esc_textarea( $user_choices ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'For Select, Checkboxes, and Radio fields. Enter options separated by commas.', 'b2b-sales-kit' ) . '</p>';
		echo '</td>';
		echo '</tr>';
		
		echo '</table>';
		
		// Add JavaScript for dynamic form behavior
		echo '<script>
			jQuery(document).ready(function($) {
				$("#reg_field_role").change(function() {
					if ($(this).val() === "multiple") {
						$("#multiple_roles_row").show();
					} else {
						$("#multiple_roles_row").hide();
					}
				});
				
				$("#field_type").change(function() {
					var type = $(this).val();
					if (type === "select" || type === "checkboxes" || type === "radio") {
						$("#user_choices_row").show();
					} else {
						$("#user_choices_row").hide();
					}
				});
			});
		</script>';
	}

	/**
	 * Render billing options metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_billing_metabox( $post ) {
		$billing_connection = get_post_meta( $post->ID, '_b2bsk_reg_field_billing_connection', true );
		$custom_mapping_key = get_post_meta( $post->ID, '_b2bsk_reg_field_custom_mapping_key', true );
		$add_to_billing = get_post_meta( $post->ID, '_b2bsk_reg_field_add_to_billing', true );
		$required_billing = get_post_meta( $post->ID, '_b2bsk_reg_field_required_billing', true );
		$billing_exclusive = get_post_meta( $post->ID, '_b2bsk_reg_field_billing_exclusive', true );
		$billing_visible_groups = get_post_meta( $post->ID, '_b2bsk_reg_field_billing_visible_groups', true );
		$vies_validation = get_post_meta( $post->ID, '_b2bsk_reg_field_vies_validation', true );
		$vies_countries = get_post_meta( $post->ID, '_b2bsk_reg_field_vies_countries', true );
		
		if ( ! is_array( $billing_visible_groups ) ) {
			$billing_visible_groups = array();
		}
		if ( ! is_array( $vies_countries ) ) {
			$vies_countries = array();
		}
		
		echo '<table class="form-table">';
		
		// Billing field connection
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'WooCommerce Billing Field Connection', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<select name="_b2bsk_reg_field_billing_connection" id="billing_connection">';
		echo '<option value="">' . esc_html__( 'None', 'b2b-sales-kit' ) . '</option>';
		
		$billing_fields = array(
			'first_name' => __( 'First Name', 'b2b-sales-kit' ),
			'last_name'  => __( 'Last Name', 'b2b-sales-kit' ),
			'company'    => __( 'Company', 'b2b-sales-kit' ),
			'country'    => __( 'Country', 'b2b-sales-kit' ),
			'state'      => __( 'State', 'b2b-sales-kit' ),
			'address_1'  => __( 'Address 1', 'b2b-sales-kit' ),
			'address_2'  => __( 'Address 2', 'b2b-sales-kit' ),
			'city'       => __( 'City', 'b2b-sales-kit' ),
			'postcode'   => __( 'Postcode', 'b2b-sales-kit' ),
			'phone'      => __( 'Phone', 'b2b-sales-kit' ),
			'vat_id'     => __( 'VAT ID', 'b2b-sales-kit' ),
			'custom'     => __( 'Custom User Meta Key Mapping', 'b2b-sales-kit' ),
		);
		
		foreach ( $billing_fields as $field => $label ) {
			echo '<option value="' . esc_attr( $field ) . '"' . selected( $field, $billing_connection, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '</td>';
		echo '</tr>';
		
		// Custom mapping key
		echo '<tr id="custom_mapping_row" style="display: ' . ( 'custom' === $billing_connection ? 'table-row' : 'none' ) . ';">';
		echo '<th scope="row">' . esc_html__( 'Custom User Meta Key', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<input type="text" name="_b2bsk_reg_field_custom_mapping_key" value="' . esc_attr( $custom_mapping_key ) . '" class="regular-text">';
		echo '</td>';
		echo '</tr>';
		
		// Add to billing section
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Add to Billing Section', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="_b2bsk_reg_field_add_to_billing" value="yes"' . checked( 'yes', $add_to_billing, false ) . '> ';
		echo esc_html__( 'Add custom field to billing section in checkout/my-account', 'b2b-sales-kit' );
		echo '</label>';
		echo '</td>';
		echo '</tr>';
		
		// Required in billing
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Required in Billing Section', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="_b2bsk_reg_field_required_billing" value="yes"' . checked( 'yes', $required_billing, false ) . '> ';
		echo esc_html__( 'Required in billing section', 'b2b-sales-kit' );
		echo '</label>';
		echo '</td>';
		echo '</tr>';
		
		// Billing exclusive
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Billing-exclusive Field', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="_b2bsk_reg_field_billing_exclusive" value="yes"' . checked( 'yes', $billing_exclusive, false ) . '> ';
		echo esc_html__( 'Don\'t show in registration (billing only)', 'b2b-sales-kit' );
		echo '</label>';
		echo '</td>';
		echo '</tr>';
		
		// Billing visible groups
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Groups that See this Field in Billing', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		$group_options = array(
			'b2b'        => __( 'B2B', 'b2b-sales-kit' ),
			'b2c'        => __( 'B2C', 'b2b-sales-kit' ),
			'logged_out' => __( 'Logged Out', 'b2b-sales-kit' ),
		);
		
		foreach ( $group_options as $option => $label ) {
			$checked = in_array( $option, $billing_visible_groups ) ? 'checked' : '';
			echo '<label><input type="checkbox" name="_b2bsk_reg_field_billing_visible_groups[]" value="' . esc_attr( $option ) . '" ' . $checked . '> ' . esc_html( $label ) . '</label><br>';
		}
		
		// Add B2B Sales Kit groups - only if groups module is active
		if ( $this->check_dependencies() ) {
			$groups = get_posts( array(
				'post_type'      => 'b2bsk_group',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			) );
			
			foreach ( $groups as $group ) {
				$checked = in_array( 'group_' . $group->ID, $billing_visible_groups ) ? 'checked' : '';
				echo '<label><input type="checkbox" name="_b2bsk_reg_field_billing_visible_groups[]" value="group_' . esc_attr( $group->ID ) . '" ' . $checked . '> ' . esc_html( $group->post_title ) . '</label><br>';
			}
		}
		echo '</td>';
		echo '</tr>';
		
		// VAT specific settings
		echo '<tr class="vat-specific" style="display: ' . ( 'vat_id' === $billing_connection ? 'table-row' : 'none' ) . ';">';
		echo '<th scope="row">' . esc_html__( 'Enable VIES Validation', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="_b2bsk_reg_field_vies_validation" value="yes"' . checked( 'yes', $vies_validation, false ) . '> ';
		echo esc_html__( 'Enable Automatic VIES Validation', 'b2b-sales-kit' );
		echo '</label>';
		echo '</td>';
		echo '</tr>';
		
		echo '<tr class="vat-specific" style="display: ' . ( 'vat_id' === $billing_connection ? 'table-row' : 'none' ) . ';">';
		echo '<th scope="row">' . esc_html__( 'Countries for VIES Validation', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		$eu_countries = array(
			'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR',
			'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL',
			'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE'
		);
		
		foreach ( $eu_countries as $country ) {
			$checked = in_array( $country, $vies_countries ) ? 'checked' : '';
			echo '<label><input type="checkbox" name="_b2bsk_reg_field_vies_countries[]" value="' . esc_attr( $country ) . '" ' . $checked . '> ' . esc_html( $country ) . '</label> ';
		}
		echo '</td>';
		echo '</tr>';
		
		echo '</table>';
		
		// Add JavaScript for dynamic form behavior
		echo '<script>
			jQuery(document).ready(function($) {
				$("#billing_connection").change(function() {
					var connection = $(this).val();
					if (connection === "custom") {
						$("#custom_mapping_row").show();
					} else {
						$("#custom_mapping_row").hide();
					}
					
					if (connection === "vat_id") {
						$(".vat-specific").show();
					} else {
						$(".vat-specific").hide();
					}
				});
			});
		</script>';
	}

	/**
	 * Save registration field meta data.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_field_meta( $post_id, $post ) {
		// Verify nonce
		if ( ! isset( $_POST['b2bsk_reg_field_meta_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_reg_field_meta_nonce'], 'b2bsk_reg_field_meta' ) ) {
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

		// Save meta fields
		$checkbox_fields = array(
			'_b2bsk_reg_field_status',
			'_b2bsk_reg_field_required',
			'_b2bsk_reg_field_editable',
			'_b2bsk_reg_field_add_to_billing',
			'_b2bsk_reg_field_required_billing',
			'_b2bsk_reg_field_billing_exclusive',
			'_b2bsk_reg_field_vies_validation',
		);

		$text_fields = array(
			'_b2bsk_reg_field_role',
			'_b2bsk_reg_field_type',
			'_b2bsk_reg_field_label',
			'_b2bsk_reg_field_placeholder',
			'_b2bsk_reg_field_user_choices',
			'_b2bsk_reg_field_billing_connection',
			'_b2bsk_reg_field_custom_mapping_key',
		);

		foreach ( $checkbox_fields as $field ) {
			$value = isset( $_POST[ $field ] ) ? 'yes' : 'no';
			update_post_meta( $post_id, $field, $value );
		}

		foreach ( $text_fields as $field ) {
			$value = isset( $_POST[ $field ] ) ? sanitize_text_field( $_POST[ $field ] ) : '';
			update_post_meta( $post_id, $field, $value );
		}
		
		// Handle sort order field (also updates menu_order)
		if ( isset( $_POST['_b2bsk_reg_field_sort_order'] ) ) {
			$sort_order = absint( $_POST['_b2bsk_reg_field_sort_order'] );
			
			// Prevent infinite loop by removing the hook
			remove_action( 'save_post_b2bsk_reg_field', array( $this, 'save_field_meta' ), 10 );
			
			wp_update_post( array(
				'ID'         => $post_id,
				'menu_order' => $sort_order,
			) );
			
			// Re-add the hook
			add_action( 'save_post_b2bsk_reg_field', array( $this, 'save_field_meta' ), 10, 2 );
		}

		// Handle array fields
		if ( isset( $_POST['_b2bsk_reg_field_multiple_roles'] ) && is_array( $_POST['_b2bsk_reg_field_multiple_roles'] ) ) {
			$multiple_roles = array_map( 'intval', $_POST['_b2bsk_reg_field_multiple_roles'] );
			update_post_meta( $post_id, '_b2bsk_reg_field_multiple_roles', implode( ',', $multiple_roles ) );
		} else {
			update_post_meta( $post_id, '_b2bsk_reg_field_multiple_roles', '' );
		}

		if ( isset( $_POST['_b2bsk_reg_field_billing_visible_groups'] ) && is_array( $_POST['_b2bsk_reg_field_billing_visible_groups'] ) ) {
			$visible_groups = array_map( 'sanitize_text_field', $_POST['_b2bsk_reg_field_billing_visible_groups'] );
			update_post_meta( $post_id, '_b2bsk_reg_field_billing_visible_groups', $visible_groups );
		} else {
			update_post_meta( $post_id, '_b2bsk_reg_field_billing_visible_groups', array() );
		}

		if ( isset( $_POST['_b2bsk_reg_field_vies_countries'] ) && is_array( $_POST['_b2bsk_reg_field_vies_countries'] ) ) {
			$vies_countries = array_map( 'sanitize_text_field', $_POST['_b2bsk_reg_field_vies_countries'] );
			update_post_meta( $post_id, '_b2bsk_reg_field_vies_countries', $vies_countries );
		} else {
			update_post_meta( $post_id, '_b2bsk_reg_field_vies_countries', array() );
		}
	}

	/**
	 * Add admin columns for registration fields.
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
		$new_columns['registration_role'] = __( 'Registration Role', 'b2b-sales-kit' );
		$new_columns['placeholder'] = __( 'Placeholder', 'b2b-sales-kit' );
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
				// Add drag handle before the title for sortable functionality
				echo '<span class="dashicons dashicons-menu-alt b2bsk-drag-handle" title="' . esc_attr__( 'Drag to reorder', 'b2b-sales-kit' ) . '"></span>';
				break;
				
			case 'field_label':
				$label = get_post_meta( $post_id, '_b2bsk_reg_field_label', true );
				echo esc_html( $label );
				break;
				
			case 'registration_role':
				$role = get_post_meta( $post_id, '_b2bsk_reg_field_role', true );
				if ( 'all' === $role ) {
					echo esc_html__( 'All Roles', 'b2b-sales-kit' );
				} elseif ( 'multiple' === $role ) {
					echo esc_html__( 'Multiple Roles', 'b2b-sales-kit' );
				} elseif ( is_numeric( $role ) ) {
					$role_post = get_post( $role );
					echo $role_post ? esc_html( $role_post->post_title ) : esc_html__( 'Deleted Role', 'b2b-sales-kit' );
				}
				break;
				
			case 'placeholder':
				$placeholder = get_post_meta( $post_id, '_b2bsk_reg_field_placeholder', true );
				echo esc_html( wp_trim_words( $placeholder, 5 ) );
				break;
				
			case 'required':
				$required = get_post_meta( $post_id, '_b2bsk_reg_field_required', true );
				if ( 'yes' === $required ) {
					echo '<span class="dashicons dashicons-yes-alt" style="color: red;"></span>';
				} else {
					echo '<span class="dashicons dashicons-minus" style="color: #ccc;"></span>';
				}
				break;
				
			case 'sort_order':
				$post = get_post( $post_id );
				echo '<span class="b2bsk-sort-order-number">' . esc_html( $post->menu_order ) . '</span>';
				break;
				
			case 'enabled':
				$enabled = get_post_meta( $post_id, '_b2bsk_reg_field_status', true );
				if ( 'yes' === $enabled ) {
					echo '<span class="dashicons dashicons-yes-alt" style="color: green;"></span>';
				} else {
					echo '<span class="dashicons dashicons-dismiss" style="color: red;"></span>';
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
		$sortable_columns['enabled'] = '_b2bsk_reg_field_status';
		$sortable_columns['required'] = '_b2bsk_reg_field_required';
		
		return $sortable_columns;
	}


	/**
	 * Add custom fields to registration form.
	 */
	public function add_custom_fields() {
		// Always show 'all' role fields - these are persistent and never disappear
		$all_role_fields = $this->get_static_registration_fields();
		
		if ( ! empty( $all_role_fields ) ) {
			echo '<div class="b2bsk-static-fields">';
			foreach ( $all_role_fields as $field ) {
				$this->render_field( $field );
			}
			echo '</div>';
		}
		
		// Check if we have a selected role (from form submission with errors)
		$selected_role = isset( $_POST['b2bsk_user_type'] ) ? intval( $_POST['b2bsk_user_type'] ) : 0;
		
		if ( $selected_role > 0 ) {
			// Show role-specific fields for form submissions with errors
			$role_specific_fields = $this->get_role_specific_fields( $selected_role );
			
			if ( ! empty( $role_specific_fields ) ) {
				echo '<div class="b2bsk-role-specific-fields">';
				foreach ( $role_specific_fields as $field ) {
					$this->render_field( $field );
				}
				echo '</div>';
			}
		}
	}

	/**
	 * Get static registration fields (only 'all' role fields for initial load).
	 *
	 * @return array Array of field posts.
	 */
	private function get_static_registration_fields() {
		$args = array(
			'post_type'      => 'b2bsk_reg_field',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_reg_field_status',
					'value'   => 'yes',
					'compare' => '=',
				),
				array(
					'key'     => '_b2bsk_reg_field_billing_exclusive',
					'value'   => 'yes',
					'compare' => '!=',
				),
				array(
					'key'     => '_b2bsk_reg_field_role',
					'value'   => 'all',
					'compare' => '=',
				),
			),
		);

		$fields = get_posts( $args );
		
		error_log( 'B2B Sales Kit DEBUG: get_static_registration_fields() found ' . count( $fields ) . ' "all" role fields' );
		
		return $fields;
	}

	/**
	 * Get role-specific registration fields (excludes 'all' role fields).
	 *
	 * @param int $role_id Registration role ID.
	 * @return array Array of field posts.
	 */
	private function get_role_specific_fields( $role_id ) {
		if ( ! $role_id ) {
			return array();
		}

		$args = array(
			'post_type'      => 'b2bsk_reg_field',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_reg_field_status',
					'value'   => 'yes',
					'compare' => '=',
				),
				array(
					'key'     => '_b2bsk_reg_field_billing_exclusive',
					'value'   => 'yes',
					'compare' => '!=',
				),
				array(
					'key'     => '_b2bsk_reg_field_role',
					'value'   => $role_id,
					'compare' => '=',
				),
			),
		);

		$fields = get_posts( $args );
		
		error_log( 'B2B Sales Kit DEBUG: get_role_specific_fields() found ' . count( $fields ) . ' fields for role_id: ' . $role_id );
		
		return $fields;
	}

	/**
	 * Get registration fields for a specific role.
	 *
	 * @param int $role_id Registration role ID.
	 * @return array Array of field posts.
	 */
	private function get_registration_fields( $role_id = 0 ) {
		$args = array(
			'post_type'      => 'b2bsk_reg_field',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_reg_field_status',
					'value'   => 'yes',
					'compare' => '=',
				),
				array(
					'key'     => '_b2bsk_reg_field_billing_exclusive',
					'value'   => 'yes',
					'compare' => '!=',
				),
			),
		);

		$fields = get_posts( $args );
		
		// Debug: Log what fields were found
		error_log( 'B2B Sales Kit DEBUG: get_registration_fields() found ' . count( $fields ) . ' fields for role_id: ' . $role_id );
		foreach ( $fields as $field ) {
			$field_label = get_post_meta( $field->ID, '_b2bsk_reg_field_label', true );
			$field_type = get_post_meta( $field->ID, '_b2bsk_reg_field_type', true );
			error_log( 'B2B Sales Kit DEBUG: Found field ID ' . $field->ID . ' - Title: "' . $field->post_title . '" - Label: "' . $field_label . '" - Type: "' . $field_type . '"' );
		}

		// If we have fields but they seem to be missing meta, try to create defaults
		if ( ! empty( $fields ) ) {
			$incomplete_fields = 0;
			foreach ( $fields as $field ) {
				$field_label = get_post_meta( $field->ID, '_b2bsk_reg_field_label', true );
				$field_type = get_post_meta( $field->ID, '_b2bsk_reg_field_type', true );
				if ( empty( $field_label ) || empty( $field_type ) ) {
					$incomplete_fields++;
				}
			}
			
			if ( $incomplete_fields > 0 ) {
				error_log( 'B2B Sales Kit DEBUG: Found ' . $incomplete_fields . ' incomplete fields, attempting to create default fields' );
				$this->create_default_fields();
				
				// Re-query to get updated fields
				$fields = get_posts( $args );
			}
		}
		
		// Filter fields based on role
		if ( $role_id ) {
			$filtered_fields = array();
			foreach ( $fields as $field ) {
				$field_role = get_post_meta( $field->ID, '_b2bsk_reg_field_role', true );
				if ( 'all' === $field_role || $field_role == $role_id ) {
					$filtered_fields[] = $field;
				} elseif ( 'multiple' === $field_role ) {
					$multiple_roles = get_post_meta( $field->ID, '_b2bsk_reg_field_multiple_roles', true );
					$role_ids = explode( ',', $multiple_roles );
					if ( in_array( $role_id, $role_ids ) ) {
						$filtered_fields[] = $field;
					}
				}
			}
			return $filtered_fields;
		}
		
		// If no role selected, show fields for "all roles"
		$filtered_fields = array();
		foreach ( $fields as $field ) {
			$field_role = get_post_meta( $field->ID, '_b2bsk_reg_field_role', true );
			if ( 'all' === $field_role ) {
				$filtered_fields[] = $field;
			}
		}
		
		return $filtered_fields;
	}

	/**
	 * Render a single field.
	 *
	 * @param WP_Post $field Field post object.
	 */
	private function render_field( $field ) {
		$field_type = get_post_meta( $field->ID, '_b2bsk_reg_field_type', true );
		$field_label = get_post_meta( $field->ID, '_b2bsk_reg_field_label', true );
		$placeholder = get_post_meta( $field->ID, '_b2bsk_reg_field_placeholder', true );
		$required = get_post_meta( $field->ID, '_b2bsk_reg_field_required', true );
		$user_choices = get_post_meta( $field->ID, '_b2bsk_reg_field_user_choices', true );
		
		// Debug: Log field information
		error_log( 'B2B Sales Kit DEBUG: Rendering field ID ' . $field->ID . ' - Title: "' . $field->post_title . '" - Label: "' . $field_label . '" - Type: "' . $field_type . '"' );
		
		// Use post title as fallback if label is empty
		if ( empty( $field_label ) ) {
			$field_label = $field->post_title ?: sprintf( __( 'Field %d', 'b2b-sales-kit' ), $field->ID );
			error_log( 'B2B Sales Kit DEBUG: Field ID ' . $field->ID . ' has no label meta, using fallback: "' . $field_label . '"' );
			
			// Auto-fix: Set the label meta to match the post title
			if ( ! empty( $field->post_title ) ) {
				update_post_meta( $field->ID, '_b2bsk_reg_field_label', $field->post_title );
				error_log( 'B2B Sales Kit DEBUG: Auto-fixed label meta for field ID ' . $field->ID );
			}
		}

		// Ensure field has a type set
		if ( empty( $field_type ) ) {
			$field_type = 'text'; // Default to text input
			update_post_meta( $field->ID, '_b2bsk_reg_field_type', $field_type );
			error_log( 'B2B Sales Kit DEBUG: Auto-fixed missing field type for field ID ' . $field->ID );
		}
		
		$field_name = 'b2bsk_field_' . $field->ID;
		$field_value = isset( $_POST[ $field_name ] ) ? $_POST[ $field_name ] : '';
		
		$required_attr = 'yes' === $required ? 'required' : '';
		$required_mark = 'yes' === $required ? ' <span class="required">*</span>' : '';
		
		echo '<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">';
		echo '<label for="' . esc_attr( $field_name ) . '">' . esc_html( $field_label ) . $required_mark . '</label>';
		
		switch ( $field_type ) {
			case 'text':
			case 'email':
			case 'tel':
			case 'number':
			case 'date':
			case 'time':
				echo '<input type="' . esc_attr( $field_type ) . '" name="' . esc_attr( $field_name ) . '" id="' . esc_attr( $field_name ) . '" class="woocommerce-Input woocommerce-Input--text input-text" value="' . esc_attr( $field_value ) . '" placeholder="' . esc_attr( $placeholder ) . '" ' . $required_attr . '>';
				break;
				
			case 'textarea':
				echo '<textarea name="' . esc_attr( $field_name ) . '" id="' . esc_attr( $field_name ) . '" class="woocommerce-Input woocommerce-Input--textarea input-text" placeholder="' . esc_attr( $placeholder ) . '" ' . $required_attr . '>' . esc_textarea( $field_value ) . '</textarea>';
				break;
				
			case 'select':
				echo '<select name="' . esc_attr( $field_name ) . '" id="' . esc_attr( $field_name ) . '" class="woocommerce-Input woocommerce-Input--select input-text" ' . $required_attr . '>';
				echo '<option value="">' . esc_html( $placeholder ?: __( 'Please select...', 'b2b-sales-kit' ) ) . '</option>';
				
				$choices = explode( ',', $user_choices );
				foreach ( $choices as $choice ) {
					$choice = trim( $choice );
					echo '<option value="' . esc_attr( $choice ) . '"' . selected( $choice, $field_value, false ) . '>' . esc_html( $choice ) . '</option>';
				}
				echo '</select>';
				break;
				
			case 'radio':
				$choices = explode( ',', $user_choices );
				foreach ( $choices as $index => $choice ) {
					$choice = trim( $choice );
					echo '<label><input type="radio" name="' . esc_attr( $field_name ) . '" value="' . esc_attr( $choice ) . '"' . checked( $choice, $field_value, false ) . ' ' . $required_attr . '> ' . esc_html( $choice ) . '</label><br>';
				}
				break;
				
			case 'checkboxes':
				$choices = explode( ',', $user_choices );
				$selected_values = is_array( $field_value ) ? $field_value : array( $field_value );
				foreach ( $choices as $index => $choice ) {
					$choice = trim( $choice );
					echo '<label><input type="checkbox" name="' . esc_attr( $field_name ) . '[]" value="' . esc_attr( $choice ) . '"' . ( in_array( $choice, $selected_values ) ? ' checked' : '' ) . '> ' . esc_html( $choice ) . '</label><br>';
				}
				break;
				
			case 'file':
				echo '<input type="file" name="' . esc_attr( $field_name ) . '" id="' . esc_attr( $field_name ) . '" class="woocommerce-Input woocommerce-Input--file input-text" ' . $required_attr . '>';
				break;
		}
		
		echo '</p>';
	}

	/**
	 * Add billing fields.
	 *
	 * @param array $fields Existing billing fields.
	 * @return array Modified billing fields.
	 */
	public function add_billing_fields( $fields ) {
		// Get current user info
		$user_id = get_current_user_id();
		$user_group = '';
		
		if ( $user_id && function_exists('b2bsk') ) {
			$helper = b2bsk()->get_core()->get_helper();
			if ( $helper->is_b2b_user( $user_id ) ) {
				$user_group = 'b2b';
				$group_id = $helper->get_user_group( $user_id );
				if ( $group_id ) {
					$user_group = 'group_' . $group_id;
				}
			} else {
				$user_group = 'b2c';
			}
		} else {
			$user_group = 'logged_out';
		}

		// Get billing fields
		$billing_fields = get_posts( array(
			'post_type'      => 'b2bsk_reg_field',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_reg_field_status',
					'value'   => 'yes',
					'compare' => '=',
				),
				array(
					'key'     => '_b2bsk_reg_field_add_to_billing',
					'value'   => 'yes',
					'compare' => '=',
				),
			),
		) );

		foreach ( $billing_fields as $field ) {
			$visible_groups = get_post_meta( $field->ID, '_b2bsk_reg_field_billing_visible_groups', true );
			
			// Check if field should be visible to current user
			if ( ! empty( $visible_groups ) && ! in_array( $user_group, $visible_groups ) && ! in_array( 'b2b', $visible_groups ) ) {
				continue;
			}

			$field_type = get_post_meta( $field->ID, '_b2bsk_reg_field_type', true );
			$field_label = get_post_meta( $field->ID, '_b2bsk_reg_field_label', true );
			$placeholder = get_post_meta( $field->ID, '_b2bsk_reg_field_placeholder', true );
			$required_billing = get_post_meta( $field->ID, '_b2bsk_reg_field_required_billing', true );
			$user_choices = get_post_meta( $field->ID, '_b2bsk_reg_field_user_choices', true );

			$field_key = 'b2bsk_field_' . $field->ID;
			
			$wc_field = array(
				'label'       => $field_label,
				'placeholder' => $placeholder,
				'required'    => 'yes' === $required_billing,
				'class'       => array( 'form-row-wide' ),
				'priority'    => 100 + $field->menu_order,
			);
			
			// Set field type
			switch ( $field_type ) {
				case 'select':
					$wc_field['type'] = 'select';
					$choices = explode( ',', $user_choices );
					$options = array( '' => $placeholder ?: __( 'Please select...', 'b2b-sales-kit' ) );
					foreach ( $choices as $choice ) {
						$choice = trim( $choice );
						$options[ $choice ] = $choice;
					}
					$wc_field['options'] = $options;
					break;
					
				case 'textarea':
					$wc_field['type'] = 'textarea';
					break;
					
				case 'checkbox':
					$wc_field['type'] = 'checkbox';
					break;
					
				default:
					$wc_field['type'] = $field_type;
					break;
			}
			
			$fields[ $field_key ] = $wc_field;
		}

		return $fields;
	}

	/**
	 * Save registration data.
	 *
	 * @param int $user_id User ID.
	 */
	public function save_registration_data( $user_id ) {
		// Get registration fields
		$fields = get_posts( array(
			'post_type'      => 'b2bsk_reg_field',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_reg_field_status',
					'value'   => 'yes',
					'compare' => '=',
				),
			),
		) );

		foreach ( $fields as $field ) {
			$field_name = 'b2bsk_field_' . $field->ID;
			
			if ( isset( $_POST[ $field_name ] ) ) {
				$value = $_POST[ $field_name ];
				
				// Handle file uploads
				$field_type = get_post_meta( $field->ID, '_b2bsk_reg_field_type', true );
				if ( 'file' === $field_type && isset( $_FILES[ $field_name ] ) ) {
					$file = $_FILES[ $field_name ];
					if ( ! empty( $file['name'] ) ) {
						$upload = wp_handle_upload( $file, array( 'test_form' => false ) );
						if ( ! isset( $upload['error'] ) ) {
							$value = $upload['url'];
						}
					}
				} elseif ( is_array( $value ) ) {
					$value = array_map( 'sanitize_text_field', $value );
					$value = implode( ', ', $value );
				} else {
					$value = sanitize_text_field( $value );
				}
				
				update_user_meta( $user_id, '_b2bsk_field_' . $field->ID, $value );
				
				// Handle billing connections
				$billing_connection = get_post_meta( $field->ID, '_b2bsk_reg_field_billing_connection', true );
				if ( $billing_connection && 'custom' !== $billing_connection ) {
					$billing_key = 'billing_' . $billing_connection;
					update_user_meta( $user_id, $billing_key, $value );
				} elseif ( 'custom' === $billing_connection ) {
					$custom_key = get_post_meta( $field->ID, '_b2bsk_reg_field_custom_mapping_key', true );
					if ( $custom_key ) {
						update_user_meta( $user_id, $custom_key, $value );
					}
				}
			}
		}
	}

	/**
	 * Save account details.
	 *
	 * @param int $user_id User ID.
	 */
	public function save_account_details( $user_id ) {
		$this->save_registration_data( $user_id );
	}

	/**
	 * Save checkout data to user meta.
	 *
	 * @param int $user_id User ID.
	 */
	public function save_checkout_data( $user_id ) {
		// Get billing fields
		$fields = get_posts( array(
			'post_type'      => 'b2bsk_reg_field',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_reg_field_status',
					'value'   => 'yes',
					'compare' => '=',
				),
				array(
					'key'     => '_b2bsk_reg_field_add_to_billing',
					'value'   => 'yes',
					'compare' => '=',
				),
			),
		) );

		foreach ( $fields as $field ) {
			$field_name = 'b2bsk_field_' . $field->ID;
			
			if ( isset( $_POST[ $field_name ] ) ) {
				$value = sanitize_text_field( $_POST[ $field_name ] );
				update_user_meta( $user_id, '_b2bsk_field_' . $field->ID, $value );
			}
		}
	}

	/**
	 * Save checkout data to order meta.
	 *
	 * @param int $order_id Order ID.
	 */
	public function save_order_data( $order_id ) {
		// Get billing fields
		$fields = get_posts( array(
			'post_type'      => 'b2bsk_reg_field',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_reg_field_status',
					'value'   => 'yes',
					'compare' => '=',
				),
				array(
					'key'     => '_b2bsk_reg_field_add_to_billing',
					'value'   => 'yes',
					'compare' => '=',
				),
			),
		) );

		foreach ( $fields as $field ) {
			$field_name = 'b2bsk_field_' . $field->ID;
			
			if ( isset( $_POST[ $field_name ] ) ) {
				$value = sanitize_text_field( $_POST[ $field_name ] );
				update_post_meta( $order_id, '_b2bsk_field_' . $field->ID, $value );
			}
		}
	}

	/**
	 * Validate registration fields.
	 *
	 * @param WP_Error $errors Validation errors.
	 * @return WP_Error
	 */
	public function validate_registration_fields( $errors ) {
		// Get selected registration role
		$selected_role = isset( $_POST['b2bsk_user_type'] ) ? intval( $_POST['b2bsk_user_type'] ) : 0;
		
		// Get registration fields
		$fields = $this->get_registration_fields( $selected_role );
		
		foreach ( $fields as $field ) {
			$field_name = 'b2bsk_field_' . $field->ID;
			$required = get_post_meta( $field->ID, '_b2bsk_reg_field_required', true );
			$field_label = get_post_meta( $field->ID, '_b2bsk_reg_field_label', true );
			$field_type = get_post_meta( $field->ID, '_b2bsk_reg_field_type', true );
			
			// Check required fields
			if ( 'yes' === $required ) {
				if ( 'file' === $field_type ) {
					if ( empty( $_FILES[ $field_name ]['name'] ) ) {
						$errors->add( 'b2bsk_field_required', sprintf( __( '%s is required.', 'b2b-sales-kit' ), $field_label ) );
					}
				} elseif ( empty( $_POST[ $field_name ] ) ) {
					$errors->add( 'b2bsk_field_required', sprintf( __( '%s is required.', 'b2b-sales-kit' ), $field_label ) );
				}
			}
			
			// Validate email fields
			if ( 'email' === $field_type && ! empty( $_POST[ $field_name ] ) ) {
				if ( ! is_email( $_POST[ $field_name ] ) ) {
					$errors->add( 'b2bsk_field_invalid_email', sprintf( __( '%s must be a valid email address.', 'b2b-sales-kit' ), $field_label ) );
				}
			}
			
			// Validate file uploads
			if ( 'file' === $field_type && ! empty( $_FILES[ $field_name ]['name'] ) ) {
				$file = $_FILES[ $field_name ];
				$allowed_types = array( 'jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx' );
				$file_ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
				
				if ( ! in_array( $file_ext, $allowed_types ) ) {
					$errors->add( 'b2bsk_field_invalid_file', sprintf( __( '%s must be a valid file type (jpg, png, pdf, doc).', 'b2b-sales-kit' ), $field_label ) );
				}
				
				if ( $file['size'] > 5 * 1024 * 1024 ) { // 5MB limit
					$errors->add( 'b2bsk_field_file_too_large', sprintf( __( '%s file size must be less than 5MB.', 'b2b-sales-kit' ), $field_label ) );
				}
			}
		}

		return $errors;
	}

	/**
	 * Validate account fields.
	 *
	 * @param WP_Error $errors Validation errors.
	 * @return WP_Error
	 */
	public function validate_account_fields( $errors ) {
		return $this->validate_registration_fields( $errors );
	}

	/**
	 * Validate checkout fields.
	 *
	 * @param array $data Posted data.
	 */
	public function validate_checkout_fields( $data ) {
		// Get billing fields
		$fields = get_posts( array(
			'post_type'      => 'b2bsk_reg_field',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_reg_field_status',
					'value'   => 'yes',
					'compare' => '=',
				),
				array(
					'key'     => '_b2bsk_reg_field_add_to_billing',
					'value'   => 'yes',
					'compare' => '=',
				),
			),
		) );

		foreach ( $fields as $field ) {
			$field_name = 'b2bsk_field_' . $field->ID;
			$required = get_post_meta( $field->ID, '_b2bsk_reg_field_required_billing', true );
			$field_label = get_post_meta( $field->ID, '_b2bsk_reg_field_label', true );
			
			if ( 'yes' === $required && empty( $_POST[ $field_name ] ) ) {
				wc_add_notice( sprintf( __( '%s is required.', 'b2b-sales-kit' ), $field_label ), 'error' );
			}
		}
	}

	/**
	 * Enqueue admin scripts for sortable functionality.
	 *
	 * @param string $hook_suffix The current admin page.
	 */
	public function enqueue_admin_scripts( $hook_suffix ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		
		// List table page for registration fields
		if ( 'edit.php' === $hook_suffix && 'b2bsk_reg_field' === $screen->post_type ) {
			wp_enqueue_script( 'jquery-ui-sortable' );
			
			wp_enqueue_script(
				'b2bsk-registration-fields-list',
				plugin_dir_url( __FILE__ ) . 'assets/registration-fields-list.js',
				array( 'jquery', 'jquery-ui-sortable' ),
				'1.0.0',
				true
			);
			
			wp_localize_script(
				'b2bsk-registration-fields-list',
				'b2bsk_reg_fields_admin',
				array(
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'nonce'    => wp_create_nonce( 'b2bsk_reg_field_order' ),
					'template_nonce' => wp_create_nonce( 'b2bsk_field_templates' ),
					'strings' => array(
						'reorder_success' => __( 'Registration fields reordered successfully', 'b2b-sales-kit' ),
						'reorder_error' => __( 'Error reordering registration fields', 'b2b-sales-kit' ),
						'template_button' => __( 'Create from Template', 'b2b-sales-kit' ),
						'template_modal_title' => __( 'Create Fields from Template', 'b2b-sales-kit' ),
						'template_modal_description' => __( 'Choose a template to quickly create multiple fields with predefined settings.', 'b2b-sales-kit' ),
						'template_loading' => __( 'Loading templates...', 'b2b-sales-kit' ),
						'template_error' => __( 'Error loading templates. Please try again.', 'b2b-sales-kit' ),
						'create_fields' => __( 'Create Fields', 'b2b-sales-kit' ),
						'cancel' => __( 'Cancel', 'b2b-sales-kit' ),
						'creating_fields' => __( 'Creating fields...', 'b2b-sales-kit' ),
						'template_success' => __( 'Fields created successfully!', 'b2b-sales-kit' ),
						'select_template' => __( 'Please select a template first.', 'b2b-sales-kit' ),
						'fields_to_create' => __( 'Fields to be created:', 'b2b-sales-kit' ),
					),
				)
			);
			
			wp_enqueue_style(
				'b2bsk-registration-fields-list',
				plugin_dir_url( __FILE__ ) . 'assets/registration-fields-list.css',
				array(),
				'1.0.0'
			);
		}
	}

	/**
	 * Update registration field order via AJAX.
	 */
	public function ajax_update_field_order() {
		// Verify nonce and permissions
		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '', 'b2bsk_reg_field_order' ) || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'b2b-sales-kit' ) ) );
		}

		$field_order = isset( $_POST['field_order'] ) ? array_map( 'absint', $_POST['field_order'] ) : array();

		if ( empty( $field_order ) ) {
			wp_send_json_error( array( 'message' => __( 'No field order provided', 'b2b-sales-kit' ) ) );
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
				$updated_count++;
			}
		}

		// Clear caches if helper available
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		wp_send_json_success( array( 
			'message' => sprintf( __( '%d registration fields reordered successfully', 'b2b-sales-kit' ), $updated_count ),
			'updated_count' => $updated_count 
		) );
	}

	/**
	 * Add bulk actions to registration fields list table.
	 *
	 * @param array $actions Existing bulk actions.
	 * @return array Modified bulk actions.
	 */
	public function add_bulk_actions( $actions ) {
		$actions['b2bsk_enable_fields'] = __( 'Enable Fields', 'b2b-sales-kit' );
		$actions['b2bsk_disable_fields'] = __( 'Disable Fields', 'b2b-sales-kit' );
		$actions['b2bsk_make_required'] = __( 'Make Required', 'b2b-sales-kit' );
		$actions['b2bsk_make_optional'] = __( 'Make Optional', 'b2b-sales-kit' );
		return $actions;
	}

	/**
	 * Handle bulk actions for registration fields.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $doaction    Action name.
	 * @param array  $post_ids    Selected post IDs.
	 * @return string Modified redirect URL.
	 */
	public function handle_bulk_actions( $redirect_to, $doaction, $post_ids ) {
		$valid_actions = array( 'b2bsk_enable_fields', 'b2bsk_disable_fields', 'b2bsk_make_required', 'b2bsk_make_optional' );
		
		if ( ! in_array( $doaction, $valid_actions, true ) ) {
			return $redirect_to;
		}

		// Security check
		if ( ! current_user_can( 'edit_posts' ) ) {
			return $redirect_to;
		}

		$processed_count = 0;

		foreach ( $post_ids as $post_id ) {
			if ( get_post_type( $post_id ) === 'b2bsk_reg_field' ) {
				switch ( $doaction ) {
					case 'b2bsk_enable_fields':
						update_post_meta( $post_id, '_b2bsk_reg_field_status', 'yes' );
						$processed_count++;
						break;
						
					case 'b2bsk_disable_fields':
						update_post_meta( $post_id, '_b2bsk_reg_field_status', 'no' );
						$processed_count++;
						break;
						
					case 'b2bsk_make_required':
						update_post_meta( $post_id, '_b2bsk_reg_field_required', 'yes' );
						$processed_count++;
						break;
						
					case 'b2bsk_make_optional':
						update_post_meta( $post_id, '_b2bsk_reg_field_required', 'no' );
						$processed_count++;
						break;
				}
			}
		}

		// Clear caches if helper available
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		// Add notice parameter to redirect URL
		$redirect_to = add_query_arg( array(
			'bulk_action' => $doaction,
			'processed_count' => $processed_count,
		), $redirect_to );

		return $redirect_to;
	}

	/**
	 * Display admin notices for bulk actions.
	 */
	public function bulk_action_notices() {
		// Only show on our CPT edit page
		$screen = get_current_screen();
		if ( ! $screen || 'edit-b2bsk_reg_field' !== $screen->id ) {
			return;
		}

		if ( ! isset( $_GET['bulk_action'] ) || ! isset( $_GET['processed_count'] ) ) {
			return;
		}

		$action = sanitize_text_field( $_GET['bulk_action'] );
		$count = absint( $_GET['processed_count'] );

		if ( $count === 0 ) {
			return;
		}

		$messages = array(
			'b2bsk_enable_fields' => sprintf(
				_n( 
					'%d registration field enabled.',
					'%d registration fields enabled.',
					$count,
					'b2b-sales-kit'
				),
				$count
			),
			'b2bsk_disable_fields' => sprintf(
				_n(
					'%d registration field disabled.',
					'%d registration fields disabled.',
					$count,
					'b2b-sales-kit'
				),
				$count
			),
			'b2bsk_make_required' => sprintf(
				_n(
					'%d registration field set to required.',
					'%d registration fields set to required.',
					$count,
					'b2b-sales-kit'
				),
				$count
			),
			'b2bsk_make_optional' => sprintf(
				_n(
					'%d registration field set to optional.',
					'%d registration fields set to optional.',
					$count,
					'b2b-sales-kit'
				),
				$count
			),
		);

		if ( isset( $messages[ $action ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $messages[ $action ] ) . '</p></div>';
		}
	}

	/**
	 * Check dependencies.
	 *
	 * @return bool True if dependencies are met, false otherwise.
	 */
	private function check_dependencies() {
		// For now, assume dependencies are met in legacy system
		// TODO: Implement proper dependency checking for legacy system
		return true;
		
		/* Original module manager dependency check:
		if ( ! function_exists('b2bsk') || ! b2bsk()->get_core() ) {
			return false;
		}

		$module_manager = b2bsk()->get_core()->get_module_manager();
		if ( ! $module_manager ) {
			return false;
		}

		// Registration Fields depends on both groups and registration_roles
		return $module_manager->is_module_active( 'groups' ) && 
			   $module_manager->is_module_active( 'registration_roles' );
		*/
	}

	/**
	 * Display dependency notice.
	 */
	public function dependency_notice() {
		echo '<div class="error"><p>' . 
			esc_html__( 'Registration Fields module requires Groups and Registration Roles modules to be active.', 'b2b-sales-kit' ) . 
			'</p></div>';
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Registration Fields', 'b2b-sales-kit' );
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
		return array( 'groups', 'registration_roles' ); // Registration Fields depends on both
	}

	/**
	 * Module activation hook.
	 *
	 * This method is called when the module is activated.
	 */
	public function activate() {
		// Flush rewrite rules for CPT
		flush_rewrite_rules();

		// Create default registration fields if none exist
		if ( ! get_posts( array( 'post_type' => 'b2bsk_reg_field', 'posts_per_page' => 1 ) ) ) {
			$this->create_default_fields();
		}

		// Update version option
		update_option( 'b2b_sales_kit_registration_fields_version', $this->get_version() );
	}

	/**
	 * Module deactivation hook.
	 *
	 * This method is called when the module is deactivated.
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
	 * Create default registration fields.
	 */
	private function create_default_fields() {
		// Create Company field
		$company_field_id = wp_insert_post( array(
			'post_title'  => __( 'Company Name', 'b2b-sales-kit' ),
			'post_type'   => 'b2bsk_reg_field',
			'post_status' => 'publish',
			'menu_order'  => 1,
		) );

		if ( ! is_wp_error( $company_field_id ) ) {
			update_post_meta( $company_field_id, '_b2bsk_reg_field_status', 'yes' );
			update_post_meta( $company_field_id, '_b2bsk_reg_field_type', 'text' );
			update_post_meta( $company_field_id, '_b2bsk_reg_field_label', __( 'Company Name', 'b2b-sales-kit' ) );
			update_post_meta( $company_field_id, '_b2bsk_reg_field_required', 'yes' );
			update_post_meta( $company_field_id, '_b2bsk_reg_field_billing_connection', 'company' );
			update_post_meta( $company_field_id, '_b2bsk_reg_field_add_to_billing', 'yes' );
		}

		// Create VAT ID field
		$vat_field_id = wp_insert_post( array(
			'post_title'  => __( 'VAT ID', 'b2b-sales-kit' ),
			'post_type'   => 'b2bsk_reg_field',
			'post_status' => 'publish',
			'menu_order'  => 2,
		) );

		if ( ! is_wp_error( $vat_field_id ) ) {
			update_post_meta( $vat_field_id, '_b2bsk_reg_field_status', 'yes' );
			update_post_meta( $vat_field_id, '_b2bsk_reg_field_type', 'text' );
			update_post_meta( $vat_field_id, '_b2bsk_reg_field_label', __( 'VAT ID', 'b2b-sales-kit' ) );
			update_post_meta( $vat_field_id, '_b2bsk_reg_field_billing_connection', 'vat_id' );
			update_post_meta( $vat_field_id, '_b2bsk_reg_field_add_to_billing', 'yes' );
		}
	}

	/**
	 * Enqueue frontend scripts for dynamic field loading.
	 */
	public function enqueue_frontend_scripts() {
		// Only enqueue on pages that might have the registration form
		if ( ! is_account_page() && ! has_shortcode( get_post()->post_content ?? '', 'b2bsk_registration_form' ) ) {
			return;
		}

		wp_enqueue_script(
			'b2bsk-registration-form',
			B2B_SALES_KIT_URL . 'assets/js/registration-form.js',
			array( 'jquery' ),
			B2B_SALES_KIT_VERSION,
			true
		);

		wp_localize_script( 'b2bsk-registration-form', 'b2bsk_registration', array(
			'ajax_url'     => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'b2bsk_registration_nonce' ),
			'loading_text' => __( 'Loading fields...', 'b2b-sales-kit' ),
			'error_text'   => __( 'Error loading fields. Please refresh the page.', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * AJAX handler to get registration fields for a specific role.
	 */
	public function ajax_get_registration_fields() {
		// Verify nonce
		if ( ! wp_verify_nonce( $_POST['nonce'] ?? '', 'b2bsk_registration_nonce' ) ) {
			wp_send_json_error( __( 'Security check failed.', 'b2b-sales-kit' ) );
			return;
		}

		$role_id = intval( $_POST['role_id'] ?? 0 );
		
		if ( ! $role_id ) {
			wp_send_json_success( '' );
			return;
		}

		// Get only role-specific fields (excludes 'all' role fields to prevent duplication)
		$fields = $this->get_role_specific_fields( $role_id );
		
		if ( empty( $fields ) ) {
			wp_send_json_success( '' );
			return;
		}

		// Render fields
		ob_start();
		foreach ( $fields as $field ) {
			$this->render_field( $field );
		}
		$html = ob_get_clean();

		wp_send_json_success( $html );
	}

	/**
	 * Register with module manager.
	 *
	 * @param object $module_manager The module manager instance.
	 */
	public function register_with_manager( $module_manager ) {
		$module_manager->register_module( 'registration_fields', array(
			'name'         => 'Registration Fields',
			'description'  => 'Create and manage custom registration and billing fields.',
			'class'        => get_class( $this ),
			'file'         => __FILE__,
			'version'      => $this->get_version(),
			'core'         => true,
			'dependencies' => $this->get_dependencies(),
		) );
	}

	/**
	 * Get field templates for creating pre-configured sets of registration fields.
	 *
	 * @return array Array of template definitions.
	 */
	private function get_field_templates() {
		$templates = array(
			'standard_b2b' => array(
				'name' => __( 'Standard B2B Application', 'b2b-sales-kit' ),
				'description' => __( 'Creates essential fields for a standard B2B registration form including company details and contact information.', 'b2b-sales-kit' ),
				'fields' => array(
					array(
						'title' => __( 'Company Name', 'b2b-sales-kit' ),
						'type' => 'text',
						'label' => __( 'Company Name', 'b2b-sales-kit' ),
						'required' => 'yes',
						'billing_connection' => 'company',
						'add_to_billing' => 'yes',
						'sort_order' => 10,
					),
					array(
						'title' => __( 'VAT ID', 'b2b-sales-kit' ),
						'type' => 'text',
						'label' => __( 'VAT ID', 'b2b-sales-kit' ),
						'required' => 'no',
						'billing_connection' => 'vat_id',
						'add_to_billing' => 'yes',
						'sort_order' => 20,
						'placeholder' => __( 'e.g., DE123456789', 'b2b-sales-kit' ),
					),
					array(
						'title' => __( 'Phone Number', 'b2b-sales-kit' ),
						'type' => 'tel',
						'label' => __( 'Business Phone', 'b2b-sales-kit' ),
						'required' => 'yes',
						'billing_connection' => 'phone',
						'add_to_billing' => 'yes',
						'sort_order' => 30,
						'placeholder' => __( '+1 (555) 123-4567', 'b2b-sales-kit' ),
					),
				),
			),
			'wholesale_application' => array(
				'name' => __( 'Wholesale Application', 'b2b-sales-kit' ),
				'description' => __( 'Comprehensive wholesale application form with business verification fields and trade references.', 'b2b-sales-kit' ),
				'fields' => array(
					array(
						'title' => __( 'Company Name', 'b2b-sales-kit' ),
						'type' => 'text',
						'label' => __( 'Company Name', 'b2b-sales-kit' ),
						'required' => 'yes',
						'billing_connection' => 'company',
						'add_to_billing' => 'yes',
						'sort_order' => 10,
					),
					array(
						'title' => __( 'Business Type', 'b2b-sales-kit' ),
						'type' => 'select',
						'label' => __( 'Type of Business', 'b2b-sales-kit' ),
						'required' => 'yes',
						'user_choices' => __( 'Retailer, Distributor, Manufacturer, Service Provider, Other', 'b2b-sales-kit' ),
						'sort_order' => 20,
					),
					array(
						'title' => __( 'Tax ID', 'b2b-sales-kit' ),
						'type' => 'text',
						'label' => __( 'Tax ID / EIN', 'b2b-sales-kit' ),
						'required' => 'yes',
						'placeholder' => __( 'Tax identification number', 'b2b-sales-kit' ),
						'sort_order' => 30,
					),
					array(
						'title' => __( 'Years in Business', 'b2b-sales-kit' ),
						'type' => 'number',
						'label' => __( 'Years in Business', 'b2b-sales-kit' ),
						'required' => 'yes',
						'placeholder' => __( 'Number of years', 'b2b-sales-kit' ),
						'sort_order' => 40,
					),
					array(
						'title' => __( 'Trade References', 'b2b-sales-kit' ),
						'type' => 'textarea',
						'label' => __( 'Trade References', 'b2b-sales-kit' ),
						'required' => 'no',
						'placeholder' => __( 'Please provide 2-3 trade references with contact information', 'b2b-sales-kit' ),
						'sort_order' => 50,
					),
					array(
						'title' => __( 'Resale Certificate', 'b2b-sales-kit' ),
						'type' => 'file',
						'label' => __( 'Resale Certificate', 'b2b-sales-kit' ),
						'required' => 'no',
						'sort_order' => 60,
					),
				),
			),
			'basic_b2b' => array(
				'name' => __( 'Basic B2B Setup', 'b2b-sales-kit' ),
				'description' => __( 'Minimal B2B registration form with just the essential business information fields.', 'b2b-sales-kit' ),
				'fields' => array(
					array(
						'title' => __( 'Company Name', 'b2b-sales-kit' ),
						'type' => 'text',
						'label' => __( 'Company Name', 'b2b-sales-kit' ),
						'required' => 'yes',
						'billing_connection' => 'company',
						'add_to_billing' => 'yes',
						'sort_order' => 10,
					),
					array(
						'title' => __( 'Business Email', 'b2b-sales-kit' ),
						'type' => 'email',
						'label' => __( 'Business Email', 'b2b-sales-kit' ),
						'required' => 'yes',
						'placeholder' => __( 'your.name@company.com', 'b2b-sales-kit' ),
						'sort_order' => 20,
					),
				),
			),
			'contractor_application' => array(
				'name' => __( 'Contractor Application', 'b2b-sales-kit' ),
				'description' => __( 'Specialized form for contractors and trade professionals requiring license and insurance information.', 'b2b-sales-kit' ),
				'fields' => array(
					array(
						'title' => __( 'Company Name', 'b2b-sales-kit' ),
						'type' => 'text',
						'label' => __( 'Company Name', 'b2b-sales-kit' ),
						'required' => 'yes',
						'billing_connection' => 'company',
						'add_to_billing' => 'yes',
						'sort_order' => 10,
					),
					array(
						'title' => __( 'License Number', 'b2b-sales-kit' ),
						'type' => 'text',
						'label' => __( 'Contractor License Number', 'b2b-sales-kit' ),
						'required' => 'yes',
						'placeholder' => __( 'State contractor license number', 'b2b-sales-kit' ),
						'sort_order' => 20,
					),
					array(
						'title' => __( 'Trade Specialization', 'b2b-sales-kit' ),
						'type' => 'checkboxes',
						'label' => __( 'Trade Specialization', 'b2b-sales-kit' ),
						'required' => 'yes',
						'user_choices' => __( 'Electrical, Plumbing, HVAC, Carpentry, Roofing, Flooring, Painting, General Contracting', 'b2b-sales-kit' ),
						'sort_order' => 30,
					),
					array(
						'title' => __( 'Insurance Certificate', 'b2b-sales-kit' ),
						'type' => 'file',
						'label' => __( 'Certificate of Insurance', 'b2b-sales-kit' ),
						'required' => 'yes',
						'sort_order' => 40,
					),
					array(
						'title' => __( 'Project Types', 'b2b-sales-kit' ),
						'type' => 'select',
						'label' => __( 'Typical Project Types', 'b2b-sales-kit' ),
						'required' => 'no',
						'user_choices' => __( 'Residential, Commercial, Industrial, Mixed', 'b2b-sales-kit' ),
						'sort_order' => 50,
					),
				),
			),
		);

		return apply_filters( 'b2bsk_registration_field_templates', $templates );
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

		$template_id = isset( $_POST['template_id'] ) ? sanitize_text_field( $_POST['template_id'] ) : '';
		
		if ( empty( $template_id ) ) {
			wp_send_json_error( array( 'message' => __( 'No template selected', 'b2b-sales-kit' ) ) );
			return;
		}

		$templates = $this->get_field_templates();
		
		if ( ! isset( $templates[ $template_id ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid template selected', 'b2b-sales-kit' ) ) );
			return;
		}

		$template = $templates[ $template_id ];
		$created_fields = array();
		$errors = array();

		foreach ( $template['fields'] as $field_data ) {
			// Create the post
			$post_data = array(
				'post_title'  => $field_data['title'],
				'post_type'   => 'b2bsk_reg_field',
				'post_status' => 'publish',
				'menu_order'  => isset( $field_data['sort_order'] ) ? intval( $field_data['sort_order'] ) : 0,
			);

			$field_id = wp_insert_post( $post_data );

			if ( is_wp_error( $field_id ) ) {
				$errors[] = sprintf( __( 'Failed to create field "%s": %s', 'b2b-sales-kit' ), $field_data['title'], $field_id->get_error_message() );
				continue;
			}

			// Save meta data
			update_post_meta( $field_id, '_b2bsk_reg_field_status', 'yes' );
			update_post_meta( $field_id, '_b2bsk_reg_field_role', 'all' );
			update_post_meta( $field_id, '_b2bsk_reg_field_type', $field_data['type'] );
			update_post_meta( $field_id, '_b2bsk_reg_field_label', $field_data['label'] );
			update_post_meta( $field_id, '_b2bsk_reg_field_required', isset( $field_data['required'] ) ? $field_data['required'] : 'no' );
			
			// Optional fields
			if ( isset( $field_data['placeholder'] ) ) {
				update_post_meta( $field_id, '_b2bsk_reg_field_placeholder', $field_data['placeholder'] );
			}
			
			if ( isset( $field_data['user_choices'] ) ) {
				update_post_meta( $field_id, '_b2bsk_reg_field_user_choices', $field_data['user_choices'] );
			}
			
			if ( isset( $field_data['billing_connection'] ) ) {
				update_post_meta( $field_id, '_b2bsk_reg_field_billing_connection', $field_data['billing_connection'] );
			}
			
			if ( isset( $field_data['add_to_billing'] ) ) {
				update_post_meta( $field_id, '_b2bsk_reg_field_add_to_billing', $field_data['add_to_billing'] );
			}

			$created_fields[] = array(
				'id' => $field_id,
				'title' => $field_data['title']
			);
		}

		// Clear plugin transients
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		if ( ! empty( $errors ) ) {
			wp_send_json_error( array( 
				'message' => __( 'Some fields could not be created', 'b2b-sales-kit' ),
				'errors' => $errors,
				'created' => $created_fields
			) );
		} else {
			wp_send_json_success( array( 
				'message' => sprintf( __( 'Successfully created %d fields from the "%s" template', 'b2b-sales-kit' ), count( $created_fields ), $template['name'] ),
				'created' => $created_fields,
				'template_name' => $template['name']
			) );
		}
	}

}

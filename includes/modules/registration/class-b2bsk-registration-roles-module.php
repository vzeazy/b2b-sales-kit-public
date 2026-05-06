<?php
/**
 * Registration Roles Module
 *
 * Handles registration role functionality including CPT registration,
 * metaboxes, admin columns, and frontend dropdown integration.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Registration
 */

namespace B2BSalesKit\Modules\Registration;

use B2BSalesKit\Core\B2BSK_Module_Interface;

/**
 * Registration roles module class.
 */
class B2BSK_Registration_Roles_Module implements B2BSK_Module_Interface {

	/**
	 * Template system instance
	 * @var B2BSK_Registration_Templates
	 */
	private $templates;


	/**
	 * Initialize the registration roles module.
	 */
	public function init() {
		// Check if groups module is active
		if ( ! $this->check_dependencies() ) {
			add_action( 'admin_notices', array( $this, 'dependency_notice' ) );
			return; // Don't initialize if dependency missing
		}

		$this->register_cpt();
		$this->init_hooks();
		$this->init_templates();
		$this->init_admin_interface();
		$this->init_registration_pages();
		$this->init_b2c_handler();

		// Register with module manager
		add_action( 'b2bsk_register_modules', array( $this, 'register_with_manager' ) );
	}

	/**
	 * Initialize the template system
	 */
	private function init_templates() {
		// Load template system class
		require_once plugin_dir_path( __FILE__ ) . 'class-b2bsk-registration-templates.php';
		
		$this->templates = new B2BSK_Registration_Templates();
		$this->templates->init();
	}

	/**
	 * Get the template system instance
	 * 
	 * @return B2BSK_Registration_Templates|null
	 */
	public function get_templates() {
		return $this->templates;
	}

	/**
	 * Initialize the admin interface
	 */
	private function init_admin_interface() {
		if ( ! is_admin() ) {
			return;
		}

		// Initialize the Registration Tabs interface (includes field mapper)
		require_once plugin_dir_path( __FILE__ ) . 'admin/class-b2bsk-registration-tabs.php';
		$tabs = new \B2BSalesKit\Modules\Registration\Admin\B2BSK_Registration_Tabs();
		$tabs->init();
	}

	/**
	 * Initialize the dedicated registration pages system
	 */
	private function init_registration_pages() {
		// Load and initialize the registration pages class
		require_once plugin_dir_path( __FILE__ ) . 'class-b2bsk-registration-pages.php';
		$registration_pages = new B2BSK_Registration_Pages();
		$registration_pages->init();
	}

	/**
	 * Register the registration roles custom post type.
	 */
	private function register_cpt() {
		$args = array(
			'label'               => __( 'Registration Roles', 'b2b-sales-kit' ),
			'labels'             => array(
				'name'                  => _x( 'Registration Roles', 'Post type general name', 'b2b-sales-kit' ),
				'singular_name'         => _x( 'Registration Role', 'Post type singular name', 'b2b-sales-kit' ),
				'menu_name'             => _x( 'Registration Roles', 'Admin Menu text', 'b2b-sales-kit' ),
				'name_admin_bar'        => _x( 'Registration Role', 'Add New on Toolbar', 'b2b-sales-kit' ),
				'add_new'               => __( 'Add New', 'b2b-sales-kit' ),
				'add_new_item'          => __( 'Add New Registration Role', 'b2b-sales-kit' ),
				'new_item'              => __( 'New Registration Role', 'b2b-sales-kit' ),
				'edit_item'             => __( 'Edit Registration Role', 'b2b-sales-kit' ),
				'view_item'             => __( 'View Registration Role', 'b2b-sales-kit' ),
				'all_items'             => __( 'Registration Roles', 'b2b-sales-kit' ),
				'search_items'          => __( 'Search Registration Roles', 'b2b-sales-kit' ),
				'parent_item_colon'     => __( 'Parent Registration Roles:', 'b2b-sales-kit' ),
				'not_found'             => __( 'No registration roles found.', 'b2b-sales-kit' ),
				'not_found_in_trash'    => __( 'No registration roles found in Trash.', 'b2b-sales-kit' ),
			),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => false,
			'query_var'          => true,
			'rewrite'            => array( 'slug' => 'registration-roles' ),
			'capability_type'    => 'product',
			'map_meta_cap'       => true,
			'has_archive'        => false,
			'hierarchical'       => false,
			'menu_position'      => 6,
			'supports'           => array( 'title', 'menu_order' ),
		);

		register_post_type( 'b2bsk_reg_role', $args );
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Metaboxes
		add_action( 'add_meta_boxes', array( $this, 'add_metaboxes' ) );
		add_action( 'save_post_b2bsk_reg_role', array( $this, 'save_role_meta' ), 10, 2 );

		// Admin columns
		add_filter( 'manage_b2bsk_reg_role_posts_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_b2bsk_reg_role_posts_custom_column', array( $this, 'display_admin_columns' ), 10, 2 );

		// Bulk actions
		add_filter( 'bulk_actions-edit-b2bsk_reg_role', array( $this, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-b2bsk_reg_role', array( $this, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'bulk_admin_notices' ) );

		// Frontend registration form - conditionally hook based on settings
		$this->maybe_hook_woocommerce_integration();

		// Frontend scripts and styles
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );

		// Sortable functionality for admin
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'wp_ajax_b2bsk_update_reg_role_order', array( $this, 'update_role_order' ) );
		add_action( 'wp_ajax_b2bsk_toggle_reg_role_status', array( $this, 'toggle_role_status' ) );

		// Initialize AJAX handler
		$this->init_ajax_handler();
	}

	/**
	 * Add metaboxes for registration roles.
	 */
	public function add_metaboxes() {
		add_meta_box(
			'b2bsk-reg-role-templates',
			__( 'Registration Templates', 'b2b-sales-kit' ),
			array( $this, 'render_templates_metabox' ),
			'b2bsk_reg_role',
			'side',
			'high'
		);

		add_meta_box(
			'b2bsk-reg-role-preview',
			__( 'Registration Fields', 'b2b-sales-kit' ),
			array( $this, 'render_preview_metabox' ),
			'b2bsk_reg_role',
			'side',
			'default'
		);

		add_meta_box(
			'b2bsk-reg-role-settings',
			__( 'Registration Role Settings', 'b2b-sales-kit' ),
			array( $this, 'render_settings_metabox' ),
			'b2bsk_reg_role',
			'normal',
			'default'
		);

		add_meta_box(
			'b2bsk-reg-role-appearance',
			__( 'Role Card Appearance', 'b2b-sales-kit' ),
			array( $this, 'render_appearance_metabox' ),
			'b2bsk_reg_role',
			'normal',
			'default'
		);

		add_meta_box(
			'b2bsk-reg-role-email-settings',
			__( 'Email Configuration', 'b2b-sales-kit' ),
			array( $this, 'render_email_settings_metabox' ),
			'b2bsk_reg_role',
			'normal',
			'default'
		);
	}

	/**
	 * Render preview metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_preview_metabox( $post ) {
		// Get mapped fields for this role
		$mapped_fields = $this->get_role_mapped_fields( $post->ID );
		$current_template = get_post_meta( $post->ID, '_b2bsk_reg_role_template_id', true );
		$template_applied = get_post_meta( $post->ID, '_b2bsk_reg_role_template_applied', true );
		
		?>
		<div class="b2bsk-preview-metabox">
			<!-- Core Registration Fields -->
			<div class="field-group-preview core-fields">
				<div class="group-header">
					<span class="dashicons dashicons-admin-users" style="color: #2271b1;"></span>
					<strong><?php _e( 'Core Registration Fields', 'b2b-sales-kit' ); ?></strong>
					<span class="group-count core-fields-note"><?php _e( '(Always included)', 'b2b-sales-kit' ); ?></span>
				</div>
				<ul class="group-fields-list">
					<li class="field-item">
						<span class="field-name"><?php _e( 'Email Address', 'b2b-sales-kit' ); ?></span>
						<span class="field-type">email</span>
						<span class="field-required">*</span>
					</li>
					<li class="field-item">
						<span class="field-name"><?php _e( 'Password', 'b2b-sales-kit' ); ?></span>
						<span class="field-type">password</span>
						<span class="field-required">*</span>
					</li>
					<?php
					// Check if WooCommerce billing fields are enabled
					$wc_enable_myaccount_registration = get_option( 'woocommerce_enable_myaccount_registration' );
					if ( 'yes' === $wc_enable_myaccount_registration ):
					?>
					<li class="field-item">
						<span class="field-name"><?php _e( 'First Name', 'b2b-sales-kit' ); ?></span>
						<span class="field-type">text</span>
					</li>
					<li class="field-item">
						<span class="field-name"><?php _e( 'Last Name', 'b2b-sales-kit' ); ?></span>
						<span class="field-type">text</span>
					</li>
					<?php endif; ?>
				</ul>
			</div>

			<!-- Custom Fields Preview -->
			<div class="preview-fields-section">
				<?php if ( empty( $mapped_fields['all'] ) ): ?>
					<div class="no-fields-message">
						<h4><?php _e( 'Custom Fields', 'b2b-sales-kit' ); ?></h4>
						<p class="description"><?php _e( 'No custom fields configured yet.', 'b2b-sales-kit' ); ?></p>
						<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=b2bsk-registration-roles&tab=field-mapping&role_focus=' . $post->ID ) ); ?>" class="button button-small button-primary">
							<?php _e( 'Configure Fields', 'b2b-sales-kit' ); ?>
						</a></p>
					</div>
				<?php else: ?>
					<h4><?php _e( 'Custom Fields', 'b2b-sales-kit' ); ?></h4>
					<div class="fields-list">
						<div class="fields-count-header">
							<span class="field-count"><?php echo count( $mapped_fields['all'] ); ?></span>
							<span class="field-count-label"><?php echo _n( 'custom field configured', 'custom fields configured', count( $mapped_fields['all'] ), 'b2b-sales-kit' ); ?></span>
						</div>
						
						<?php if ( ! empty( $mapped_fields['grouped'] ) ): ?>
							<?php foreach ( $mapped_fields['grouped'] as $group_id => $group_data ): ?>
								<div class="field-group-preview">
									<div class="group-header">
										<span class="dashicons <?php echo esc_attr( $group_data['icon'] ); ?>" style="color: <?php echo esc_attr( $group_data['color'] ); ?>;"></span>
										<strong><?php echo esc_html( $group_data['name'] ); ?></strong>
										<span class="group-count">(<?php echo count( $group_data['fields'] ); ?>)</span>
									</div>
									<ul class="group-fields-list">
										<?php foreach ( $group_data['fields'] as $field ): ?>
											<li class="field-item">
												<span class="field-name"><?php echo esc_html( $field['label'] ); ?></span>
												<span class="field-type"><?php echo esc_html( $field['type'] ); ?></span>
												<?php if ( $field['required'] ): ?>
													<span class="field-required">*</span>
												<?php endif; ?>
											</li>
										<?php endforeach; ?>
									</ul>
								</div>
							<?php endforeach; ?>
						<?php endif; ?>
						
						<?php if ( ! empty( $mapped_fields['ungrouped'] ) ): ?>
							<div class="field-group-preview ungrouped">
								<div class="group-header">
									<span class="dashicons dashicons-format-aside" style="color: #666;"></span>
									<strong><?php _e( 'Other Fields', 'b2b-sales-kit' ); ?></strong>
									<span class="group-count">(<?php echo count( $mapped_fields['ungrouped'] ); ?>)</span>
								</div>
								<ul class="group-fields-list">
									<?php foreach ( $mapped_fields['ungrouped'] as $field ): ?>
										<li class="field-item">
											<span class="field-name"><?php echo esc_html( $field['label'] ); ?></span>
											<span class="field-type"><?php echo esc_html( $field['type'] ); ?></span>
											<?php if ( $field['required'] ): ?>
												<span class="field-required">*</span>
											<?php endif; ?>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<!-- Template Information -->
			<?php if ( $current_template && $template_applied ): ?>
				<div class="preview-template-section">
					<h4><?php _e( 'Applied Template', 'b2b-sales-kit' ); ?></h4>
					<?php 
					$available_templates = array();
					if ( $this->templates ) {
						$available_templates = $this->templates->get_templates();
					}
					?>
					<?php if ( isset( $available_templates[$current_template] ) ): ?>
						<div class="template-preview-info">
							<strong><?php echo esc_html( $available_templates[$current_template]['title'] ); ?></strong>
							<p class="description"><?php echo esc_html( wp_trim_words( $available_templates[$current_template]['description'], 8 ) ); ?></p>
							<small class="template-applied-date">
								<?php printf( __( 'Applied: %s', 'b2b-sales-kit' ), 
									date_i18n( get_option('date_format'), strtotime( $template_applied ) ) ); ?>
							</small>
						</div>
					<?php else: ?>
						<p class="description"><?php printf( __( 'Template "%s" is no longer available.', 'b2b-sales-kit' ), esc_html( $current_template ) ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<!-- Quick Actions -->
			<div class="preview-actions-section">
				<div class="action-buttons">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=b2bsk-registration-roles&tab=field-mapping&role_focus=' . $post->ID ) ); ?>" 
					   class="button button-primary">
						<span class="dashicons dashicons-admin-settings"></span>
						<?php _e( 'Configure Fields', 'b2b-sales-kit' ); ?>
					</a>
				</div>
			</div>
		</div>

		<style>
		.b2bsk-preview-metabox h4 {
			margin: 0 0 15px 0;
			font-size: 13px;
			font-weight: 600;
			color: #23282d;
		}
		
		.preview-fields-section,
		.preview-template-section,
		.preview-actions-section {
			margin-bottom: 20px;
			padding-bottom: 15px;
			border-bottom: 1px solid #f0f0f1;
		}
		
		/* Core fields group styling */
		.field-group-preview.core-fields {
			border-color: #b3d9ff;
			background: #f8faff;
		}
		
		.core-fields .group-header {
			background: #f0f8ff;
			border-bottom-color: #b3d9ff;
		}
		
		.core-fields-note {
			font-size: 11px;
			color: #646970;
			font-style: italic;
			background: transparent;
			padding: 0;
			border-radius: 0;
		}
		
		.preview-actions-section {
			border-bottom: none;
			margin-bottom: 0;
		}
		
		/* No fields state */
		.no-fields-message {
			text-align: center;
			padding: 20px 10px;
			background: #f6f7f7;
			border: 1px solid #c3c4c7;
			border-radius: 4px;
		}
		
		.no-fields-message .description {
			color: #646970;
			margin-bottom: 15px;
		}
		
		/* Fields list */
		.fields-count-header {
			display: flex;
			align-items: center;
			gap: 8px;
			margin-bottom: 15px;
			padding: 8px 12px;
			background: #f0f8ff;
			border: 1px solid #b3d9ff;
			border-radius: 4px;
		}
		
		.field-count {
			font-size: 18px;
			font-weight: 600;
			color: #2271b1;
		}
		
		.field-count-label {
			color: #646970;
			font-size: 12px;
		}
		
		/* Field groups */
		.field-group-preview {
			margin-bottom: 15px;
			border: 1px solid #ddd;
			border-radius: 4px;
			overflow: hidden;
		}
		
		.field-group-preview.ungrouped {
			border-color: #c3c4c7;
		}
		
		.group-header {
			display: flex;
			align-items: center;
			gap: 8px;
			padding: 8px 12px;
			background: #f9f9f9;
			border-bottom: 1px solid #ddd;
		}
		
		.group-header .dashicons {
			font-size: 16px;
			width: 16px;
			height: 16px;
		}
		
		.group-header strong {
			flex: 1;
			font-size: 12px;
		}
		
		.group-count {
			font-size: 11px;
			color: #646970;
			background: #fff;
			padding: 2px 6px;
			border-radius: 2px;
		}
		
		/* Field items */
		.group-fields-list {
			margin: 0;
			padding: 0;
			list-style: none;
		}
		
		.field-item {
			display: flex;
			align-items: center;
			gap: 8px;
			padding: 6px 12px;
			border-bottom: 1px solid #f0f0f1;
			font-size: 12px;
		}
		
		.field-item:last-child {
			border-bottom: none;
		}
		
		.field-name {
			flex: 1;
			font-weight: 500;
			color: #23282d;
		}
		
		.field-type {
			background: #e1e1e1;
			padding: 1px 5px;
			border-radius: 2px;
			font-size: 10px;
			font-weight: 600;
			text-transform: uppercase;
			color: #646970;
		}
		
		.field-required {
			color: #d63638;
			font-weight: 600;
			font-size: 14px;
		}
		
		/* Template info */
		.template-preview-info {
			background: #f0f8ff;
			border: 1px solid #b3d9ff;
			border-radius: 4px;
			padding: 10px;
		}
		
		.template-preview-info strong {
			display: block;
			margin-bottom: 5px;
			color: #2271b1;
		}
		
		.template-applied-date {
			color: #646970;
			font-style: italic;
		}
		
		/* Action buttons */
		.action-buttons {
			display: flex;
			gap: 8px;
		}
		
		.action-buttons .button {
			text-align: center;
			justify-content: center;
			display: flex;
			align-items: center;
			gap: 6px;
			font-size: 12px;
			padding: 6px 12px;
			height: auto;
			line-height: 1.4;
		}
		
		.action-buttons .dashicons {
			font-size: 14px;
			width: 14px;
			height: 14px;
		}
		</style>
		<?php
	}

	/**
	 * Render email settings metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_email_settings_metabox( $post ) {
		wp_nonce_field( 'b2bsk_email_settings_meta', 'b2bsk_email_settings_nonce' );
		
		// Get current email settings
		$email_settings = get_post_meta( $post->ID, '_b2bsk_reg_role_email_settings', true );
		$email_settings = $email_settings ? maybe_unserialize( $email_settings ) : array();
		
		// Default values
		$welcome_enabled = isset( $email_settings['welcome_enabled'] ) ? $email_settings['welcome_enabled'] : 'yes';
		$custom_subject = isset( $email_settings['subject'] ) ? $email_settings['subject'] : '';
		$custom_heading = isset( $email_settings['heading'] ) ? $email_settings['heading'] : '';
		$welcome_message = isset( $email_settings['welcome_message'] ) ? $email_settings['welcome_message'] : '';
		$next_steps = isset( $email_settings['next_steps'] ) ? $email_settings['next_steps'] : '';
		
		?>
		<div class="b2bsk-email-settings-metabox">
			<table class="form-table">
				<tr>
					<th scope="row">
						<label for="b2bsk_welcome_enabled"><?php _e( 'Welcome Email', 'b2b-sales-kit' ); ?></label>
					</th>
					<td>
						<label>
							<input type="checkbox" 
								   name="_b2bsk_reg_role_welcome_enabled" 
								   id="b2bsk_welcome_enabled" 
								   value="yes" 
								   <?php checked( $welcome_enabled, 'yes' ); ?> />
							<?php _e( 'Send welcome email when users register for this role', 'b2b-sales-kit' ); ?>
						</label>
						<p class="description"><?php _e( 'Enable to send a customized welcome email to users who successfully register for this role.', 'b2b-sales-kit' ); ?></p>
					</td>
				</tr>
			</table>

			<div id="b2bsk-email-customization" style="<?php echo $welcome_enabled === 'yes' ? '' : 'display: none;'; ?>">
				<h4><?php _e( 'Email Customization', 'b2b-sales-kit' ); ?></h4>
				<p class="description"><?php _e( 'Customize the welcome email content for this specific role. Leave fields empty to use default content.', 'b2b-sales-kit' ); ?></p>
				
				<table class="form-table">
					<tr>
						<th scope="row">
							<label for="b2bsk_email_subject"><?php _e( 'Email Subject', 'b2b-sales-kit' ); ?></label>
						</th>
						<td>
							<input type="text" 
								   name="_b2bsk_reg_role_email_subject" 
								   id="b2bsk_email_subject" 
								   value="<?php echo esc_attr( $custom_subject ); ?>" 
								   class="large-text" 
								   placeholder="<?php esc_attr_e( 'Welcome to {role_name} - {site_title}', 'b2b-sales-kit' ); ?>" />
							<p class="description">
								<?php _e( 'Available placeholders:', 'b2b-sales-kit' ); ?> 
								<code>{site_title}</code>, <code>{customer_name}</code>, <code>{role_name}</code>
							</p>
						</td>
					</tr>
					
					<tr>
						<th scope="row">
							<label for="b2bsk_email_heading"><?php _e( 'Email Heading', 'b2b-sales-kit' ); ?></label>
						</th>
						<td>
							<input type="text" 
								   name="_b2bsk_reg_role_email_heading" 
								   id="b2bsk_email_heading" 
								   value="<?php echo esc_attr( $custom_heading ); ?>" 
								   class="large-text" 
								   placeholder="<?php esc_attr_e( 'Welcome to {role_name}!', 'b2b-sales-kit' ); ?>" />
							<p class="description">
								<?php _e( 'The main heading displayed in the email template.', 'b2b-sales-kit' ); ?>
							</p>
						</td>
					</tr>
					
					<tr>
						<th scope="row">
							<label for="b2bsk_welcome_message"><?php _e( 'Welcome Message', 'b2b-sales-kit' ); ?></label>
						</th>
						<td>
							<?php
							wp_editor( 
								$welcome_message, 
								'b2bsk_welcome_message',
								array(
									'textarea_name' => '_b2bsk_reg_role_welcome_message',
									'textarea_rows' => 4,
									'media_buttons' => false,
									'teeny' => true,
									'quicktags' => array( 'buttons' => 'strong,em,link,ul,ol,li' )
								)
							);
							?>
							<p class="description">
								<?php _e( 'Personal welcome message explaining what this role provides. HTML formatting is supported.', 'b2b-sales-kit' ); ?>
							</p>
						</td>
					</tr>
					
					<tr>
						<th scope="row">
							<label for="b2bsk_next_steps"><?php _e( 'Next Steps', 'b2b-sales-kit' ); ?></label>
						</th>
						<td>
							<?php
							wp_editor( 
								$next_steps, 
								'b2bsk_next_steps',
								array(
									'textarea_name' => '_b2bsk_reg_role_next_steps',
									'textarea_rows' => 3,
									'media_buttons' => false,
									'teeny' => true,
									'quicktags' => array( 'buttons' => 'strong,em,link,ul,ol,li' )
								)
							);
							?>
							<p class="description">
								<?php _e( 'Guide users on what to do next after registration. This could include links to catalogs, ordering instructions, or contact information.', 'b2b-sales-kit' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<script type="text/javascript">
		jQuery(document).ready(function($) {
			$('#b2bsk_welcome_enabled').on('change', function() {
				if ($(this).is(':checked')) {
					$('#b2bsk-email-customization').show();
				} else {
					$('#b2bsk-email-customization').hide();
				}
			});
		});
		</script>

		<style>
		.b2bsk-email-settings-metabox h4 {
			margin: 20px 0 10px 0;
			padding: 10px 0;
			border-top: 1px solid #ddd;
			color: #23282d;
		}
		
		.b2bsk-email-settings-metabox .form-table th {
			width: 200px;
			vertical-align: top;
			padding-top: 15px;
		}
		
		.b2bsk-email-settings-metabox .form-table td {
			vertical-align: top;
			padding-top: 10px;
		}
		
		.b2bsk-email-settings-metabox .description {
			margin-top: 5px;
			color: #666;
			font-style: italic;
		}
		
		.b2bsk-email-settings-metabox code {
			background: #f1f1f1;
			padding: 2px 4px;
			border-radius: 2px;
			font-size: 11px;
		}
		</style>
		<?php
	}

	/**
	 * Get mapped fields for a role organized by groups
	 *
	 * @param int $role_id Role post ID
	 * @return array Organized field data
	 */
	private function get_role_mapped_fields( $role_id ) {
		$result = [
			'all' => [],
			'grouped' => [],
			'ungrouped' => []
		];

		// Get all registration fields
		$all_fields = get_posts([
			'post_type' => 'b2bsk_custom_field',
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'orderby' => 'menu_order',
			'order' => 'ASC',
			'meta_query' => [
				[
					'key' => '_b2bsk_field_context',
					'value' => 'registration',
					'compare' => '='
				],
				[
					'key' => '_b2bsk_field_enabled',
					'value' => 'yes',
					'compare' => '='
				]
			]
		]);

		if ( empty( $all_fields ) ) {
			return $result;
		}

		// Check which fields are mapped to this role
		foreach ( $all_fields as $field ) {
			if ( $this->is_field_mapped_to_role( $field->ID, $role_id ) ) {
				$field_data = [
					'id' => $field->ID,
					'label' => $field->post_title,
					'type' => get_post_meta( $field->ID, '_b2bsk_field_type', true ) ?: 'text',
					'required' => $this->is_field_required_for_role( $field->ID, $role_id )
				];

				$result['all'][] = $field_data;

				// Check if field belongs to a group
				$field_groups = wp_get_post_terms( $field->ID, 'b2bsk_field_group', ['fields' => 'all'] );
				
				if ( !empty( $field_groups ) && !is_wp_error( $field_groups ) ) {
					// Use the first group if field belongs to multiple
					$group = $field_groups[0];
					$group_id = $group->term_id;
					
					if ( !isset( $result['grouped'][$group_id] ) ) {
						$result['grouped'][$group_id] = [
							'name' => $group->name,
							'icon' => get_term_meta( $group_id, '_b2bsk_group_icon', true ) ?: 'dashicons-groups',
							'color' => get_term_meta( $group_id, '_b2bsk_group_color', true ) ?: '#3498db',
							'fields' => []
						];
					}
					
					$result['grouped'][$group_id]['fields'][] = $field_data;
				} else {
					$result['ungrouped'][] = $field_data;
				}
			}
		}

		return $result;
	}

	/**
	 * Check if a field is mapped to a specific role
	 *
	 * @param int $field_id Field ID
	 * @param int $role_id Role ID
	 * @return bool
	 */
	private function is_field_mapped_to_role( $field_id, $role_id ) {
		$visibility_mode = get_post_meta( $field_id, '_b2bsk_field_role_visibility_mode', true ) ?: 'all';
		
		if ( $visibility_mode === 'all' ) {
			return true;
		}

		if ( $visibility_mode === 'specific' ) {
			$allowed_roles = get_post_meta( $field_id, '_b2bsk_field_allowed_roles', true );
			$allowed_roles = $allowed_roles ? maybe_unserialize( $allowed_roles ) : [];
			return in_array( intval( $role_id ), array_map( 'intval', $allowed_roles ) );
		}

		return false;
	}

	/**
	 * Check if a field is required for a specific role
	 *
	 * @param int $field_id Field ID
	 * @param int $role_id Role ID
	 * @return bool
	 */
	private function is_field_required_for_role( $field_id, $role_id ) {
		// Check global required setting first
		$global_required = get_post_meta( $field_id, '_b2bsk_field_required', true );
		if ( $global_required === 'yes' ) {
			return true;
		}

		// Check role-specific required setting
		$required_for_roles = get_post_meta( $field_id, '_b2bsk_field_required_for_roles', true );
		$required_for_roles = $required_for_roles ? maybe_unserialize( $required_for_roles ) : [];
		
		return in_array( intval( $role_id ), array_map( 'intval', $required_for_roles ) );
	}

	/**
	 * Render templates metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_templates_metabox( $post ) {
		wp_nonce_field( 'b2bsk_template_actions', 'b2bsk_template_nonce' );
		
		$current_template = get_post_meta( $post->ID, '_b2bsk_reg_role_template_id', true );
		$template_applied = get_post_meta( $post->ID, '_b2bsk_reg_role_template_applied', true );
		
		if ( $this->templates ) {
			$available_templates = $this->templates->get_templates();
		} else {
			$available_templates = [];
		}
		
		?>
		<div class="b2bsk-templates-section">
			<?php if ( $current_template && $template_applied ): ?>
				<div class="b2bsk-current-template">
					<h4><?php _e( 'Current Template', 'b2b-sales-kit' ); ?></h4>
					<?php if ( isset( $available_templates[$current_template] ) ): ?>
						<div class="template-info">
							<strong><?php echo esc_html( $available_templates[$current_template]['title'] ); ?></strong>
							<p class="description"><?php echo esc_html( $available_templates[$current_template]['description'] ); ?></p>
							<small><?php printf( __( 'Applied: %s', 'b2b-sales-kit' ), date_i18n( get_option('date_format') . ' ' . get_option('time_format'), strtotime( $template_applied ) ) ); ?></small>
						</div>
					<?php else: ?>
						<p class="description"><?php printf( __( 'Template "%s" is no longer available.', 'b2b-sales-kit' ), esc_html( $current_template ) ); ?></p>
					<?php endif; ?>
				</div>
				<hr>
			<?php endif; ?>
			
			<h4><?php _e( 'Apply Template', 'b2b-sales-kit' ); ?></h4>
			<p class="description"><?php _e( 'Templates provide pre-configured settings and fields for common B2B scenarios.', 'b2b-sales-kit' ); ?></p>
			
			<?php if ( !empty( $available_templates ) ): ?>
				<select id="b2bsk-template-selector" style="width: 100%; margin-bottom: 10px;">
					<option value=""><?php _e( '— Select Template —', 'b2b-sales-kit' ); ?></option>
					<?php 
					$predefined = [];
					$custom = [];
					
					foreach ( $available_templates as $template_id => $template ) {
						if ( isset( $template['category'] ) && $template['category'] === 'custom' ) {
							$custom[] = $template;
						} else {
							$predefined[] = $template;
						}
					}
					?>
					
					<?php if ( !empty( $predefined ) ): ?>
						<optgroup label="<?php esc_attr_e( 'Predefined Templates', 'b2b-sales-kit' ); ?>">
							<?php foreach ( $predefined as $template ): ?>
								<option value="<?php echo esc_attr( $template['id'] ); ?>">
									<?php echo esc_html( $template['title'] ); ?>
								</option>
							<?php endforeach; ?>
						</optgroup>
					<?php endif; ?>
					
					<?php if ( !empty( $custom ) ): ?>
						<optgroup label="<?php esc_attr_e( 'Custom Templates', 'b2b-sales-kit' ); ?>">
							<?php foreach ( $custom as $template ): ?>
								<option value="<?php echo esc_attr( $template['id'] ); ?>">
									<?php echo esc_html( $template['title'] ); ?>
								</option>
							<?php endforeach; ?>
						</optgroup>
					<?php endif; ?>
				</select>
				
				<div id="b2bsk-template-preview" style="display: none; margin-bottom: 10px; padding: 10px; border: 1px solid #ddd; background: #f9f9f9;">
					<div id="b2bsk-template-preview-content"></div>
				</div>
				
				<div class="template-actions">
					<button type="button" id="b2bsk-apply-template" class="button button-primary" disabled>
						<?php _e( 'Apply Template', 'b2b-sales-kit' ); ?>
					</button>
					<button type="button" id="b2bsk-preview-template" class="button" disabled>
						<?php _e( 'Preview', 'b2b-sales-kit' ); ?>
					</button>
				</div>
				
				<p class="description" style="margin-top: 10px;">
					<strong><?php _e( 'Note:', 'b2b-sales-kit' ); ?></strong> 
					<?php _e( 'Applying a template will update role settings and create/modify fields. Save the role after applying.', 'b2b-sales-kit' ); ?>
				</p>
			<?php else: ?>
				<p class="description"><?php _e( 'No templates available.', 'b2b-sales-kit' ); ?></p>
			<?php endif; ?>
		</div>
		
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			var templates = <?php echo wp_json_encode( $available_templates ); ?>;
			
			$('#b2bsk-template-selector').on('change', function() {
				var templateId = $(this).val();
				var $applyBtn = $('#b2bsk-apply-template');
				var $previewBtn = $('#b2bsk-preview-template');
				var $preview = $('#b2bsk-template-preview');
				
				if (templateId && templates[templateId]) {
					$applyBtn.prop('disabled', false);
					$previewBtn.prop('disabled', false);
				} else {
					$applyBtn.prop('disabled', true);
					$previewBtn.prop('disabled', true);
					$preview.hide();
				}
			});
			
			$('#b2bsk-preview-template').on('click', function() {
				var templateId = $('#b2bsk-template-selector').val();
				var template = templates[templateId];
				var $preview = $('#b2bsk-template-preview');
				var $content = $('#b2bsk-template-preview-content');
				
				if (template) {
					var html = '<h4>' + template.title + '</h4>';
					html += '<p>' + template.description + '</p>';
					
					if (template.features && template.features.length > 0) {
						html += '<h5><?php echo esc_js( __( 'Features:', 'b2b-sales-kit' ) ); ?></h5><ul>';
						for (var i = 0; i < template.features.length; i++) {
							html += '<li>' + template.features[i] + '</li>';
						}
						html += '</ul>';
					}
					
					if (template.fields && template.fields.length > 0) {
						html += '<h5><?php echo esc_js( __( 'Fields:', 'b2b-sales-kit' ) ); ?></h5><ul>';
						for (var i = 0; i < template.fields.length; i++) {
							var field = template.fields[i];
							html += '<li><strong>' + field.label + '</strong>';
							if (field.required) html += ' <em>(<?php echo esc_js( __( 'Required', 'b2b-sales-kit' ) ); ?>)</em>';
							html += '</li>';
						}
						html += '</ul>';
					}
					
					$content.html(html);
					$preview.show();
				}
			});
			
			$('#b2bsk-apply-template').on('click', function() {
				var templateId = $('#b2bsk-template-selector').val();
				var postId = <?php echo intval( $post->ID ); ?>;
				
				if (!templateId) return;
				
				if (!confirm('<?php echo esc_js( __( 'Apply this template? This will update role settings and may create new fields.', 'b2b-sales-kit' ) ); ?>')) {
					return;
				}
				
				$(this).prop('disabled', true).text('<?php echo esc_js( __( 'Applying...', 'b2b-sales-kit' ) ); ?>');
				
				$.post(ajaxurl, {
					action: 'b2bsk_apply_template',
					role_id: postId,
					template_id: templateId,
					nonce: $('#b2bsk_template_nonce').val()
				}, function(response) {
					if (response.success) {
						alert('<?php echo esc_js( __( 'Template applied successfully! Please save the role.', 'b2b-sales-kit' ) ); ?>');
						location.reload();
					} else {
						alert('<?php echo esc_js( __( 'Error:', 'b2b-sales-kit' ) ); ?> ' + (response.data.message || '<?php echo esc_js( __( 'Unknown error occurred.', 'b2b-sales-kit' ) ); ?>'));
					}
				}).fail(function() {
					alert('<?php echo esc_js( __( 'Network error occurred.', 'b2b-sales-kit' ) ); ?>');
				}).always(function() {
					$('#b2bsk-apply-template').prop('disabled', false).text('<?php echo esc_js( __( 'Apply Template', 'b2b-sales-kit' ) ); ?>');
				});
			});
		});
		</script>
		
		<style>
		.b2bsk-templates-section h4 {
			margin: 0 0 10px 0;
		}
		.b2bsk-current-template {
			margin-bottom: 15px;
		}
		.template-info {
			padding: 10px;
			background: #f0f8ff;
			border: 1px solid #b3d9ff;
			border-radius: 4px;
		}
		.template-info strong {
			display: block;
			margin-bottom: 5px;
		}
		.template-actions {
			margin-top: 10px;
		}
		.template-actions .button {
			margin-right: 5px;
		}
		</style>
		<?php
	}

	/**
	 * Render registration role settings metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_settings_metabox( $post ) {
		wp_nonce_field( 'b2bsk_reg_role_meta', 'b2bsk_reg_role_meta_nonce' );
		
		$enabled = get_post_meta( $post->ID, '_b2bsk_reg_role_status', true );
		$approval = get_post_meta( $post->ID, '_b2bsk_reg_role_approval', true );
		$auto_group = get_post_meta( $post->ID, '_b2bsk_reg_role_auto_group', true );
		$non_selectable = get_post_meta( $post->ID, '_b2bsk_reg_role_non_selectable', true );
		
		// Default values
		if ( '' === $enabled ) {
			$enabled = 'yes';
		}
		if ( '' === $approval ) {
			$approval = 'automatic';
		}
		
		echo '<table class="form-table">';
		
		// Enabled checkbox
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Enabled', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="_b2bsk_reg_role_status" value="yes"' . checked( 'yes', $enabled, false ) . '> ';
		echo esc_html__( 'Enable this registration role', 'b2b-sales-kit' );
		echo '</label>';
		echo '</td>';
		echo '</tr>';
		
		// Approval required
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Approval Required', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<select name="_b2bsk_reg_role_approval">';
		echo '<option value="automatic"' . selected( 'automatic', $approval, false ) . '>' . esc_html__( 'Automatic', 'b2b-sales-kit' ) . '</option>';
		echo '<option value="manual"' . selected( 'manual', $approval, false ) . '>' . esc_html__( 'Manual', 'b2b-sales-kit' ) . '</option>';
		echo '</select>';
		echo '</td>';
		echo '</tr>';
		
		// Auto group assignment
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Automatic Approval to Group', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<select name="_b2bsk_reg_role_auto_group">';
		echo '<option value="">' . esc_html__( 'None', 'b2b-sales-kit' ) . '</option>';
		echo '<option value="b2c"' . selected( 'b2c', $auto_group, false ) . '>' . esc_html__( 'B2C', 'b2b-sales-kit' ) . '</option>';
		
		// Get B2B Sales Kit groups - only if groups module is active
		if ( $this->check_dependencies() ) {
			$groups = get_posts( array(
				'post_type'      => 'b2bsk_group',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			) );
			
			foreach ( $groups as $group ) {
				echo '<option value="' . esc_attr( $group->ID ) . '"' . selected( $group->ID, $auto_group, false ) . '>' . esc_html( $group->post_title ) . '</option>';
			}
		} else {
			echo '<option disabled>' . esc_html__( 'Groups module not active', 'b2b-sales-kit' ) . '</option>';
		}
		
		echo '</select>';
		echo '</td>';
		echo '</tr>';
		
		// Non-selectable checkbox
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Non-Selectable (Placeholder)', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<label>';
		echo '<input type="checkbox" name="_b2bsk_reg_role_non_selectable" value="yes"' . checked( 'yes', $non_selectable, false ) . '> ';
		echo esc_html__( 'This is a placeholder option (e.g., "--- Please Select ---")', 'b2b-sales-kit' );
		echo '</label>';
		echo '</td>';
		echo '</tr>';
		
		echo '</table>';
	}

	/**
	 * Render role card appearance metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_appearance_metabox( $post ) {
		// Get existing values
		$icon = get_post_meta( $post->ID, '_b2bsk_reg_role_icon', true );
		$description = get_post_meta( $post->ID, '_b2bsk_reg_role_description', true );
		$features = get_post_meta( $post->ID, '_b2bsk_reg_role_features', true );
		$color = get_post_meta( $post->ID, '_b2bsk_reg_role_color', true );
		
		// Default values
		if ( '' === $icon ) {
			$icon = 'dashicons-businessman';
		}
		if ( '' === $color ) {
			$color = '#3498db';
		}
		if ( $features ) {
			$features = maybe_unserialize( $features );
		} else {
			$features = array();
		}
		
		echo '<table class="form-table">';
		
		// Description field
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Description', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<textarea name="_b2bsk_reg_role_description" rows="3" class="large-text" placeholder="Brief description of this registration type...">' . esc_textarea( $description ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'A brief description explaining this registration type to users', 'b2b-sales-kit' ) . '</p>';
		echo '</td>';
		echo '</tr>';
		
		// Features field
		echo '<tr>';
		echo '<th scope="row">' . esc_html__( 'Key Features', 'b2b-sales-kit' ) . '</th>';
		echo '<td>';
		echo '<div id="b2bsk-features-container">';
		
		if ( ! empty( $features ) ) {
			foreach ( $features as $index => $feature ) {
				echo '<div class="b2bsk-feature-row" style="margin-bottom: 10px;">';
				echo '<input type="text" name="_b2bsk_reg_role_features[]" value="' . esc_attr( $feature ) . '" class="regular-text" placeholder="Feature description...">';
				echo '<button type="button" class="button b2bsk-remove-feature" style="margin-left: 10px;">' . esc_html__( 'Remove', 'b2b-sales-kit' ) . '</button>';
				echo '</div>';
			}
		}
		
		echo '</div>';
		echo '<button type="button" id="b2bsk-add-feature" class="button">' . esc_html__( 'Add Feature', 'b2b-sales-kit' ) . '</button>';
		echo '<p class="description">' . esc_html__( 'List key benefits/features that will be displayed on the role card', 'b2b-sales-kit' ) . '</p>';
		echo '</td>';
		echo '</tr>';
		
		echo '</table>';
		
		// Add JavaScript for dynamic features
		?>
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			// Add feature
			$('#b2bsk-add-feature').on('click', function() {
				var container = $('#b2bsk-features-container');
				var newRow = $('<div class="b2bsk-feature-row" style="margin-bottom: 10px;"></div>');
				newRow.append('<input type="text" name="_b2bsk_reg_role_features[]" value="" class="regular-text" placeholder="Feature description...">');
				newRow.append('<button type="button" class="button b2bsk-remove-feature" style="margin-left: 10px;"><?php echo esc_js( __( 'Remove', 'b2b-sales-kit' ) ); ?></button>');
				container.append(newRow);
			});
			
			// Remove feature
			$(document).on('click', '.b2bsk-remove-feature', function() {
				$(this).closest('.b2bsk-feature-row').remove();
			});
			
		});
		</script>
		<?php
	}


	/**
	 * Save registration role meta data.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_role_meta( $post_id, $post ) {
		// Verify nonce
		if ( ! isset( $_POST['b2bsk_reg_role_meta_nonce'] ) || ! wp_verify_nonce( $_POST['b2bsk_reg_role_meta_nonce'], 'b2bsk_reg_role_meta' ) ) {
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
		$fields = array(
			'_b2bsk_reg_role_status'         => 'checkbox',
			'_b2bsk_reg_role_approval'       => 'text',
			'_b2bsk_reg_role_auto_group'     => 'text',
			'_b2bsk_reg_role_non_selectable' => 'checkbox',
		);

		foreach ( $fields as $field => $type ) {
			if ( 'checkbox' === $type ) {
				$value = isset( $_POST[ $field ] ) ? 'yes' : 'no';
			} else {
				$value = isset( $_POST[ $field ] ) ? sanitize_text_field( $_POST[ $field ] ) : '';
			}
			update_post_meta( $post_id, $field, $value );
		}

		// Save appearance fields
		$appearance_fields = array(
			'_b2bsk_reg_role_description' => 'textarea',
		);

		foreach ( $appearance_fields as $field => $type ) {
			if ( isset( $_POST[ $field ] ) ) {
				if ( 'textarea' === $type ) {
					$value = sanitize_textarea_field( $_POST[ $field ] );
				} else {
					$value = sanitize_text_field( $_POST[ $field ] );
				}
				update_post_meta( $post_id, $field, $value );
			}
		}

		// Save features array
		if ( isset( $_POST['_b2bsk_reg_role_features'] ) && is_array( $_POST['_b2bsk_reg_role_features'] ) ) {
			$features = array_map( 'sanitize_text_field', $_POST['_b2bsk_reg_role_features'] );
			$features = array_filter( $features ); // Remove empty values
			update_post_meta( $post_id, '_b2bsk_reg_role_features', maybe_serialize( $features ) );
		} else {
			update_post_meta( $post_id, '_b2bsk_reg_role_features', '' );
		}

		// Save email settings
		if ( isset( $_POST['b2bsk_email_settings_nonce'] ) && wp_verify_nonce( $_POST['b2bsk_email_settings_nonce'], 'b2bsk_email_settings_meta' ) ) {
			$email_settings = array();
			
			// Welcome email enabled
			$email_settings['welcome_enabled'] = isset( $_POST['_b2bsk_reg_role_welcome_enabled'] ) ? 'yes' : 'no';
			
			// Custom subject
			if ( isset( $_POST['_b2bsk_reg_role_email_subject'] ) ) {
				$email_settings['subject'] = sanitize_text_field( $_POST['_b2bsk_reg_role_email_subject'] );
			}
			
			// Custom heading
			if ( isset( $_POST['_b2bsk_reg_role_email_heading'] ) ) {
				$email_settings['heading'] = sanitize_text_field( $_POST['_b2bsk_reg_role_email_heading'] );
			}
			
			// Welcome message (allow HTML)
			if ( isset( $_POST['_b2bsk_reg_role_welcome_message'] ) ) {
				$email_settings['welcome_message'] = wp_kses_post( $_POST['_b2bsk_reg_role_welcome_message'] );
			}
			
			// Next steps (allow HTML)
			if ( isset( $_POST['_b2bsk_reg_role_next_steps'] ) ) {
				$email_settings['next_steps'] = wp_kses_post( $_POST['_b2bsk_reg_role_next_steps'] );
			}
			
			update_post_meta( $post_id, '_b2bsk_reg_role_email_settings', maybe_serialize( $email_settings ) );
		}

	}

	/**
	 * Add admin columns for registration roles.
	 *
	 * @param array $columns Existing columns.
	 * @return array Modified columns.
	 */
	public function add_admin_columns( $columns ) {
		$new_columns = array();
		
		// Add checkbox and title
		$new_columns['cb'] = $columns['cb'];
		$new_columns['title'] = $columns['title'];
		
		// Add basic admin columns only
		$new_columns['fields_count'] = __( 'Custom Fields', 'b2b-sales-kit' );
		$new_columns['approval'] = __( 'Approval Type', 'b2b-sales-kit' );
		$new_columns['enabled'] = __( 'Status', 'b2b-sales-kit' );
		$new_columns['date'] = $columns['date'];
		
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
			case 'fields_count':
				$fields_count = $this->get_role_custom_fields_count( $post_id );
				echo '<span class="b2bsk-fields-count">' . $fields_count . '</span>';
				break;
				
			case 'approval':
				$approval = get_post_meta( $post_id, '_b2bsk_reg_role_approval', true );
				$approval_type = $approval ? $approval : 'automatic';
				$approval_class = $approval_type === 'automatic' ? 'b2bsk-approval-auto' : 'b2bsk-approval-manual';
				echo '<span class="b2bsk-approval-type ' . $approval_class . '">' . esc_html( ucfirst( $approval_type ) ) . '</span>';
				break;
				
			case 'enabled':
				$enabled = get_post_meta( $post_id, '_b2bsk_reg_role_status', true );
				$enabled = '' === $enabled ? 'yes' : $enabled;
				if ( 'yes' === $enabled ) {
					echo '<span class="b2bsk-status-badge b2bsk-status-enabled">' . __( 'Active', 'b2b-sales-kit' ) . '</span>';
				} else {
					echo '<span class="b2bsk-status-badge b2bsk-status-disabled">' . __( 'Inactive', 'b2b-sales-kit' ) . '</span>';
				}
				break;
		}
	}


	/**
	 * Get custom fields count for a role
	 * 
	 * @param int|string $role_id Role post ID or 'b2c' for virtual role
	 * @return int Custom fields count
	 */
	private function get_role_custom_fields_count( $role_id ) {
		// Handle B2C virtual role
		if ( $role_id === 'b2c' ) {
			return $this->get_b2c_virtual_role_field_count();
		}
		
		$count = get_post_meta( $role_id, '_b2bsk_role_field_count', true );
		return intval( $count );
	}

	/**
	 * Get B2C virtual role field count
	 * 
	 * @return int Number of fields mapped to B2C virtual role
	 */
	private function get_b2c_virtual_role_field_count() {
		// Get all registration custom fields
		$registration_fields = get_posts( array(
			'post_type'      => 'b2bsk_custom_field',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_field_context',
					'value'   => 'registration',
					'compare' => '=',
				),
			),
		) );

		$count = 0;
		foreach ( $registration_fields as $field_id ) {
			if ( $this->is_field_mapped_to_b2c( $field_id ) ) {
				$count++;
			}
		}

		return $count;
	}

	/**
	 * Check if a field is mapped to B2C virtual role
	 * 
	 * @param int $field_id Field ID
	 * @return bool True if mapped to B2C
	 */
	private function is_field_mapped_to_b2c( $field_id ) {
		$visibility_mode = get_post_meta( $field_id, '_b2bsk_field_role_visibility_mode', true ) ?: 'all';
		
		if ( $visibility_mode === 'all' ) {
			return true; // B2C is included in "all"
		}

		if ( $visibility_mode === 'specific' ) {
			$allowed_roles = get_post_meta( $field_id, '_b2bsk_field_allowed_roles', true );
			$allowed_roles = $allowed_roles ? maybe_unserialize( $allowed_roles ) : array();
			return in_array( 'b2c', $allowed_roles );
		}

		return false;
	}

	/**
	 * Validate user type selection.
	 *
	 * @param WP_Error $errors Validation errors.
	 * @return WP_Error
	 */
	public function validate_user_type( $errors ) {
		// Check if registration roles dropdown is enabled
		$settings = get_option( 'b2b_sales_kit_registration_settings', array() );
		if ( empty( $settings['registration_roles_dropdown'] ) ) {
			return $errors;
		}

		$user_type = isset( $_POST['b2bsk_user_type'] ) ? sanitize_text_field( $_POST['b2bsk_user_type'] ) : '';

		if ( empty( $user_type ) ) {
			$errors->add( 'b2bsk_user_type_error', __( 'Please select a user type.', 'b2b-sales-kit' ) );
			return $errors;
		}

		// Validate that the selected role exists and is enabled
		$role = get_post( $user_type );
		if ( ! $role || 'b2bsk_reg_role' !== $role->post_type ) {
			$errors->add( 'b2bsk_user_type_invalid', __( 'Invalid user type selected.', 'b2b-sales-kit' ) );
			return $errors;
		}

		$enabled = get_post_meta( $role->ID, '_b2bsk_reg_role_status', true );
		if ( 'yes' !== $enabled ) {
			$errors->add( 'b2bsk_user_type_disabled', __( 'The selected user type is not available.', 'b2b-sales-kit' ) );
			return $errors;
		}

		return $errors;
	}

	/**
	 * Add bulk actions for registration roles.
	 *
	 * @param array $actions Existing bulk actions.
	 * @return array Modified bulk actions.
	 */
	public function add_bulk_actions( $actions ) {
		$actions['b2bsk_enable_roles'] = __( 'Enable Roles', 'b2b-sales-kit' );
		$actions['b2bsk_disable_roles'] = __( 'Disable Roles', 'b2b-sales-kit' );
		$actions['b2bsk_set_automatic'] = __( 'Set Automatic Approval', 'b2b-sales-kit' );
		$actions['b2bsk_set_manual'] = __( 'Set Manual Approval', 'b2b-sales-kit' );
		return $actions;
	}

	/**
	 * Handle bulk actions for registration roles.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $doaction    The action being taken.
	 * @param array  $post_ids    Post IDs to act upon.
	 * @return string Modified redirect URL.
	 */
	public function handle_bulk_actions( $redirect_to, $doaction, $post_ids ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return $redirect_to;
		}

		$processed = 0;
		$action_type = '';

		switch ( $doaction ) {
			case 'b2bsk_enable_roles':
				foreach ( $post_ids as $post_id ) {
					update_post_meta( $post_id, '_b2bsk_reg_role_status', 'yes' );
					$processed++;
				}
				$action_type = 'enabled';
				break;

			case 'b2bsk_disable_roles':
				foreach ( $post_ids as $post_id ) {
					update_post_meta( $post_id, '_b2bsk_reg_role_status', 'no' );
					$processed++;
				}
				$action_type = 'disabled';
				break;

			case 'b2bsk_set_automatic':
				foreach ( $post_ids as $post_id ) {
					update_post_meta( $post_id, '_b2bsk_reg_role_approval', 'automatic' );
					$processed++;
				}
				$action_type = 'set_automatic';
				break;

			case 'b2bsk_set_manual':
				foreach ( $post_ids as $post_id ) {
					update_post_meta( $post_id, '_b2bsk_reg_role_approval', 'manual' );
					$processed++;
				}
				$action_type = 'set_manual';
				break;

			default:
				return $redirect_to;
		}

		// Clear any related transients
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		$redirect_to = add_query_arg( array(
			'bulk_action' => $action_type,
			'processed' => $processed,
		), $redirect_to );

		return $redirect_to;
	}

	/**
	 * Display admin notices for bulk actions.
	 */
	public function bulk_admin_notices() {
		if ( ! isset( $_REQUEST['bulk_action'] ) || ! isset( $_REQUEST['processed'] ) ) {
			return;
		}

		$processed = intval( $_REQUEST['processed'] );
		if ( $processed <= 0 ) {
			return;
		}

		$action = sanitize_text_field( $_REQUEST['bulk_action'] );
		$message = '';

		switch ( $action ) {
			case 'enabled':
				/* translators: %d: number of registration roles processed */
				$message = _n( '%d registration role enabled.', '%d registration roles enabled.', $processed, 'b2b-sales-kit' );
				break;
			case 'disabled':
				/* translators: %d: number of registration roles processed */
				$message = _n( '%d registration role disabled.', '%d registration roles disabled.', $processed, 'b2b-sales-kit' );
				break;
			case 'set_automatic':
				/* translators: %d: number of registration roles processed */
				$message = _n( '%d registration role set to automatic approval.', '%d registration roles set to automatic approval.', $processed, 'b2b-sales-kit' );
				break;
			case 'set_manual':
				/* translators: %d: number of registration roles processed */
				$message = _n( '%d registration role set to manual approval.', '%d registration roles set to manual approval.', $processed, 'b2b-sales-kit' );
				break;
		}

		if ( $message ) {
			printf( '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>', $processed );
		}
	}

	/**
	 * Enqueue admin scripts and styles for registration roles.
	 *
	 * @param string $hook_suffix The current admin page.
	 */
	public function enqueue_admin_scripts( $hook_suffix ) {
		global $post_type;
		
		if ( 'edit.php' === $hook_suffix && 'b2bsk_reg_role' === $post_type ) {
			// Check if we're on a custom tab (organize or templates)
			$current_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'list';
			
			// Only load list view scripts when on the default list tab
			if ( $current_tab === 'list' ) {
				// Enqueue CSS
				wp_enqueue_style( 
					'b2bsk-reg-roles-list', 
					plugin_dir_url( __FILE__ ) . 'assets/registration-roles-list.css', 
					array(), 
					'1.0.0' 
				);
				
				// Enqueue JavaScript
				wp_enqueue_script( 'jquery-ui-sortable' );
				wp_enqueue_script( 
					'b2bsk-reg-roles-list', 
					plugin_dir_url( __FILE__ ) . 'assets/registration-roles-list.js', 
					array( 'jquery', 'jquery-ui-sortable' ), 
					'1.0.0', 
					true 
				);
				
				// Localize script for AJAX
				wp_localize_script( 'b2bsk-reg-roles-list', 'b2bsk_reg_roles_admin', array(
					'ajax_url' => admin_url( 'admin-ajax.php' ),
					'nonce'    => wp_create_nonce( 'b2bsk_reg_role_order' ),
					'strings'  => array(
						'published' => __( 'Published', 'b2b-sales-kit' ),
						'draft'     => __( 'Draft', 'b2b-sales-kit' ),
					),
				) );
			}
		}
	}

	/**
	 * Update role order via AJAX.
	 */
	public function update_role_order() {
		check_ajax_referer( 'b2bsk_reg_role_order', 'nonce' );

		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'b2b-sales-kit' ) ) );
		}

		$role_order = isset( $_POST['role_order'] ) ? array_map( 'intval', $_POST['role_order'] ) : array();

		if ( empty( $role_order ) ) {
			wp_send_json_error( array( 'message' => __( 'No role order provided.', 'b2b-sales-kit' ) ) );
		}

		// Update role order
		foreach ( $role_order as $position => $post_id ) {
			wp_update_post( array(
				'ID'         => $post_id,
				'menu_order' => $position + 1,
			) );
		}

		// Clear any related transients
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		wp_send_json_success( array( 
			'message' => __( 'Role order updated successfully.', 'b2b-sales-kit' ) 
		) );
	}

	/**
	 * Handle AJAX request to toggle registration role status
	 */
	public function toggle_role_status() {
		// Verify nonce
		$role_id = intval( $_POST['role_id'] ?? 0 );
		$nonce = sanitize_text_field( $_POST['nonce'] ?? '' );
		
		if ( ! wp_verify_nonce( $nonce, 'toggle_role_status_' . $role_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'b2b-sales-kit' ) ) );
		}

		// Check capabilities
		if ( ! current_user_can( 'edit_post', $role_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'b2b-sales-kit' ) ) );
		}

		// Get current post
		$post = get_post( $role_id );
		if ( ! $post || $post->post_type !== 'b2bsk_reg_role' ) {
			wp_send_json_error( array( 'message' => __( 'Invalid registration role.', 'b2b-sales-kit' ) ) );
		}

		// Toggle status
		$new_status = ( $post->post_status === 'publish' ) ? 'draft' : 'publish';
		
		$result = wp_update_post( array(
			'ID' => $role_id,
			'post_status' => $new_status
		) );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => __( 'Failed to update role status.', 'b2b-sales-kit' ) ) );
		}

		// Clear any related transients
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			b2bsk()->get_core()->get_helper()->clear_plugin_transients();
		}

		wp_send_json_success( array(
			'message' => __( 'Role status updated successfully.', 'b2b-sales-kit' ),
			'new_status' => $new_status,
			'new_nonce' => wp_create_nonce( 'toggle_role_status_' . $role_id )
		) );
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

		return $module_manager->is_module_active( 'groups' );
		*/
	}

	/**
	 * Display dependency notice.
	 */
	public function dependency_notice() {
		echo '<div class="error"><p>' . 
			esc_html__( 'Registration Roles module requires Groups module to be active.', 'b2b-sales-kit' ) . 
			'</p></div>';
	}

	/**
	 * Get the human-readable name of the module.
	 *
	 * @return string The display name of the module.
	 */
	public function get_name() {
		return __( 'Registration Roles', 'b2b-sales-kit' );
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
		return array( 'groups' ); // Registration Roles depends on groups
	}

	/**
	 * Module activation hook.
	 *
	 * This method is called when the module is activated.
	 */
	public function activate() {
		// Flush rewrite rules for CPT
		flush_rewrite_rules();

		// Create default registration roles if none exist
		if ( ! get_posts( array( 'post_type' => 'b2bsk_reg_role', 'posts_per_page' => 1 ) ) ) {
			$this->create_default_roles();
		}

		// Update version option
		update_option( 'b2b_sales_kit_registration_roles_version', $this->get_version() );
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
	 * Create default registration roles.
	 */
	private function create_default_roles() {
		error_log( 'B2B Sales Kit DEBUG: Creating default registration roles' );
		
		// Create default B2B registration role
		$b2b_role_id = wp_insert_post( array(
			'post_title'  => __( 'B2B Customer', 'b2b-sales-kit' ),
			'post_type'   => 'b2bsk_reg_role',
			'post_status' => 'publish',
			'menu_order'  => 1,
		) );

		if ( ! is_wp_error( $b2b_role_id ) ) {
			update_post_meta( $b2b_role_id, '_b2bsk_reg_role_status', 'yes' );
			update_post_meta( $b2b_role_id, '_b2bsk_reg_role_approval', 'manual' );
			error_log( 'B2B Sales Kit DEBUG: Created B2B Customer role with ID: ' . $b2b_role_id );
		} else {
			error_log( 'B2B Sales Kit DEBUG: Failed to create B2B Customer role: ' . $b2b_role_id->get_error_message() );
		}

		// Create default B2C registration role
		$b2c_role_id = wp_insert_post( array(
			'post_title'  => __( 'B2C Customer', 'b2b-sales-kit' ),
			'post_type'   => 'b2bsk_reg_role',
			'post_status' => 'publish',
			'menu_order'  => 2,
		) );

		if ( ! is_wp_error( $b2c_role_id ) ) {
			update_post_meta( $b2c_role_id, '_b2bsk_reg_role_status', 'yes' );
			update_post_meta( $b2c_role_id, '_b2bsk_reg_role_approval', 'automatic' );
			update_post_meta( $b2c_role_id, '_b2bsk_reg_role_auto_group', 'b2c' );
			error_log( 'B2B Sales Kit DEBUG: Created B2C Customer role with ID: ' . $b2c_role_id );
		} else {
			error_log( 'B2B Sales Kit DEBUG: Failed to create B2C Customer role: ' . $b2c_role_id->get_error_message() );
		}
	}

	/**
	 * Add registration roles interface (cards or dropdown)
	 */
	public function add_registration_roles_interface() {
		// Check if registration roles are enabled
		$settings = get_option( 'b2b_sales_kit_registration_settings', array() );
		$dropdown_enabled = $settings['registration_roles_dropdown'] ?? 'yes';
		
		if ( 'yes' !== $dropdown_enabled ) {
			return;
		}

		// Check interface type setting
		$interface_type = $settings['registration_roles_interface'] ?? 'cards'; // Default to cards
		
		if ( 'cards' === $interface_type ) {
			$this->render_role_cards();
		} else {
			$this->add_user_type_dropdown();
		}
	}

	/**
	 * Render role cards interface
	 */
	private function render_role_cards() {
		// Include the role cards template
		$template_path = plugin_dir_path( __FILE__ ) . 'templates/role-cards.php';
		
		if ( file_exists( $template_path ) ) {
			include $template_path;
		} else {
			// Fallback to dropdown if template not found
			$this->add_user_type_dropdown();
		}
	}

	/**
	 * Add user type dropdown to registration form (legacy method)
	 */
	public function add_user_type_dropdown() {
		// Check if registration roles dropdown is enabled
		$settings = get_option( 'b2b_sales_kit_registration_settings', array() );
		
		// Get the setting value with default fallback
		$dropdown_enabled = $settings['registration_roles_dropdown'] ?? 'yes';
		
		if ( 'yes' !== $dropdown_enabled ) {
			return;
		}

		// Get enabled registration roles
		$roles = get_posts( array(
			'post_type'      => 'b2bsk_reg_role',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'menu_order',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => '_b2bsk_reg_role_status',
					'value'   => 'yes',
					'compare' => '=',
				),
			),
		) );

		if ( empty( $roles ) ) {
			$this->create_default_roles();
			
			// Try to get roles again
			$roles = get_posts( array(
				'post_type'      => 'b2bsk_reg_role',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'meta_query'     => array(
					array(
						'key'     => '_b2bsk_reg_role_status',
						'value'   => 'yes',
						'compare' => '=',
					),
				),
			) );
			
			if ( empty( $roles ) ) {
				return;
			}
		}

		$selected = isset( $_POST['b2bsk_user_type'] ) ? sanitize_text_field( $_POST['b2bsk_user_type'] ) : '';

		echo '<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">';
		echo '<label for="b2bsk_user_type">' . esc_html__( 'User Type', 'b2b-sales-kit' ) . ' <span class="required">*</span></label>';
		echo '<select name="b2bsk_user_type" id="b2bsk_user_type" class="woocommerce-Input woocommerce-Input--text input-text" required>';
		echo '<option value="">' . esc_html__( 'Please select...', 'b2b-sales-kit' ) . '</option>';

		foreach ( $roles as $role ) {
			$non_selectable = get_post_meta( $role->ID, '_b2bsk_reg_role_non_selectable', true );
			if ( 'yes' === $non_selectable ) {
				echo '<option value="" disabled>' . esc_html( $role->post_title ) . '</option>';
			} else {
				echo '<option value="' . esc_attr( $role->ID ) . '"' . selected( $role->ID, $selected, false ) . '>' . esc_html( $role->post_title ) . '</option>';
			}
		}

		echo '</select>';
		echo '</p>';
	}

	/**
	 * Enqueue frontend scripts and styles
	 */
	public function enqueue_frontend_scripts() {
		// Only enqueue on registration pages
		if ( ! is_account_page() && ! is_checkout() ) {
			return;
		}

		$settings = get_option( 'b2b_sales_kit_registration_settings', array() );
		$interface_type = $settings['registration_roles_interface'] ?? 'cards';
		
		// Only enqueue for cards interface
		if ( 'cards' !== $interface_type ) {
			return;
		}

		// Enqueue CSS
		wp_enqueue_style(
			'b2bsk-registration-roles-cards',
			plugin_dir_url( __FILE__ ) . 'assets/registration-roles-cards.css',
			array(),
			'1.0.0'
		);

		// Enqueue JavaScript
		wp_enqueue_script(
			'b2bsk-registration-roles-cards',
			plugin_dir_url( __FILE__ ) . 'assets/registration-roles-cards.js',
			array( 'jquery' ),
			'1.0.0',
			true
		);

		// Localize script
		wp_localize_script( 'b2bsk-registration-roles-cards', 'b2bsk_registration_vars', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'b2bsk_registration_ajax' ),
			'field_load_error' => __( 'Unable to load role-specific fields. Please refresh and try again.', 'b2b-sales-kit' ),
			'role_selection_required' => __( 'Please select an account type to continue.', 'b2b-sales-kit' ),
			'loading_fields' => __( 'Loading registration form...', 'b2b-sales-kit' ),
		) );
	}

	/**
	 * Conditionally hook WooCommerce integration based on settings
	 */
	private function maybe_hook_woocommerce_integration() {
		$settings = get_option( 'b2b_sales_kit_registration_settings', array() );
		$woocommerce_integration = $settings['enable_woocommerce_integration'] ?? 'no';
		
		if ( 'yes' === $woocommerce_integration ) {
			// Frontend registration form - use very early priority to appear first
			add_action( 'woocommerce_register_form', array( $this, 'add_registration_roles_interface' ), 1 );
			add_action( 'woocommerce_process_registration_errors', array( $this, 'validate_user_type' ) );
		}
	}

	/**
	 * Initialize AJAX handler
	 */
	private function init_ajax_handler() {
		// Include and initialize the AJAX handler
		require_once plugin_dir_path( __FILE__ ) . 'class-b2bsk-registration-ajax.php';
		$ajax_handler = new B2BSK_Registration_Ajax();
		$ajax_handler->init();

		// Initialize role-aware registration context if Custom Fields module exists
		if ( function_exists('b2bsk') && b2bsk()->get_core() ) {
			$custom_fields_module = b2bsk()->get_core()->get_module('custom_fields');
			if ( $custom_fields_module ) {
				// Include and initialize role-aware context
				$context_file = plugin_dir_path( dirname( dirname( __FILE__ ) ) ) . 'custom-fields/contexts/class-role-aware-registration-context.php';
				if ( file_exists( $context_file ) ) {
					require_once $context_file;
					$role_context = new \B2BSalesKit\Modules\CustomFields\Contexts\B2BSK_Role_Aware_Registration_Context();
					$role_context->init();
				}
			}
		}
	}

	/**
	 * Initialize the B2C registration handler
	 */
	private function init_b2c_handler() {
		// Load and initialize the B2C registration handler
		require_once plugin_dir_path( __FILE__ ) . 'class-b2bsk-b2c-registration-handler.php';
		$b2c_handler = new B2BSK_B2C_Registration_Handler();
		$b2c_handler->init();
	}

	/**
	 * Register with module manager.
	 *
	 * @param object $module_manager The module manager instance.
	 */
	public function register_with_manager( $module_manager ) {
		$module_manager->register_module( 'registration_roles', array(
			'name'         => 'Registration Roles',
			'description'  => 'Create and manage custom registration roles and workflows.',
			'class'        => get_class( $this ),
			'file'         => __FILE__,
			'version'      => $this->get_version(),
			'core'         => true,
			'dependencies' => $this->get_dependencies(),
		) );
	}
}

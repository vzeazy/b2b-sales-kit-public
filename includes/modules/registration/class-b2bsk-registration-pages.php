<?php
/**
 * Registration Pages Module
 *
 * Handles dedicated B2B registration pages with shortcodes for role selection
 * and individual role registration forms, separate from WooCommerce integration.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Registration
 */

namespace B2BSalesKit\Modules\Registration;

use B2BSalesKit\Core\B2BSK_Helper;

/**
 * Registration Pages class for dedicated B2B registration functionality.
 */
class B2BSK_Registration_Pages {

	/**
	 * Registration errors raised while processing the current request.
	 *
	 * Errors are rendered in the same request (the form re-renders without a
	 * redirect), so they are kept in memory instead of a per-user transient.
	 * Guests have no user ID or session token, so a transient key cannot be
	 * shared safely between the write and the read.
	 *
	 * @var string[]
	 */
	private $request_errors = array();

	/**
	 * Whether registration messages were already printed in this request.
	 *
	 * @var bool
	 */
	private $messages_printed = false;

	/**
	 * Initialize the registration pages system.
	 */
	public function init() {
		// Register shortcodes
		add_shortcode( 'b2bsk_role_selector', array( $this, 'render_role_selector_shortcode' ) );
		add_shortcode( 'b2bsk_role_registration', array( $this, 'render_role_registration_shortcode' ) );
		add_shortcode( 'b2bsk_registration_form', array( $this, 'render_registration_form_shortcode' ) );

		// Process form submissions
		add_action( 'init', array( $this, 'process_registration_form' ) );

		// Frontend styles and scripts
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );

		// Handle registration success/error messages
		add_action( 'wp_footer', array( $this, 'output_registration_messages' ) );
		add_filter( 'login_message', array( $this, 'filter_login_message' ) );

		// AJAX handlers for loading custom fields
		add_action( 'wp_ajax_b2bsk_load_role_custom_fields', array( $this, 'ajax_load_role_custom_fields' ) );
		add_action( 'wp_ajax_nopriv_b2bsk_load_role_custom_fields', array( $this, 'ajax_load_role_custom_fields' ) );
	}

	/**
	 * Role Selector Shortcode
	 * 
	 * Displays a page where users can select their registration role
	 * 
	 * @param array $atts Shortcode attributes
	 * @return string HTML output
	 */
	public function render_role_selector_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'style' => 'cards', // 'cards' or 'list'
			'columns' => '2',
			'show_description' => 'true',
			'show_features' => 'true',
			'redirect_base' => '', // Base URL for role-specific pages
		), $atts );

		// Get enabled registration roles
		$roles = $this->get_enabled_roles();

		if ( empty( $roles ) ) {
			return '<p class="b2bsk-no-roles">' . 
				   esc_html__( 'No registration roles are currently available.', 'b2b-sales-kit' ) . 
				   '</p>';
		}

		ob_start();
		?>
		<div class="b2bsk-role-selector" data-style="<?php echo esc_attr( $atts['style'] ); ?>" data-columns="<?php echo esc_attr( $atts['columns'] ); ?>">
			<div class="b2bsk-role-selector-container">
				<?php if ( 'cards' === $atts['style'] ): ?>
					<?php $this->render_role_cards( $roles, $atts ); ?>
				<?php else: ?>
					<?php $this->render_role_list( $roles, $atts ); ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Role Registration Shortcode
	 * 
	 * Displays registration form for a specific role
	 * 
	 * @param array $atts Shortcode attributes
	 * @return string HTML output
	 */
	public function render_role_registration_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'role_id' => '',
			'role_slug' => '',
			'show_role_info' => 'true',
			'redirect_after' => '',
		), $atts );

		// Determine role ID
		$role_id = $this->get_role_id_from_atts( $atts );
		
		if ( ! $role_id ) {
			return '<p class="b2bsk-error">' . 
				   esc_html__( 'Invalid or missing role specified.', 'b2b-sales-kit' ) . 
				   '</p>';
		}

		$role = get_post( $role_id );
		if ( ! $role || 'b2bsk_reg_role' !== $role->post_type ) {
			return '<p class="b2bsk-error">' . 
				   esc_html__( 'Registration role not found.', 'b2b-sales-kit' ) . 
				   '</p>';
		}

		// Check if role is enabled
		$enabled = get_post_meta( $role_id, '_b2bsk_reg_role_status', true );
		if ( 'yes' !== $enabled ) {
			return '<p class="b2bsk-error">' . 
				   esc_html__( 'This registration type is not currently available.', 'b2b-sales-kit' ) . 
				   '</p>';
		}

		ob_start();
		?>
		<div class="b2bsk-role-registration" data-role-id="<?php echo esc_attr( $role_id ); ?>">
			<?php if ( 'true' === $atts['show_role_info'] ): ?>
				<?php $this->render_role_info_header( $role ); ?>
			<?php endif; ?>
			
			<div class="b2bsk-registration-form-container">
				<?php $this->render_registration_form( $role_id, $atts ); ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Generic Registration Form Shortcode
	 * 
	 * Displays a registration form with role selection or for specific role
	 * 
	 * @param array $atts Shortcode attributes
	 * @return string HTML output
	 */
	public function render_registration_form_shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'role_id' => '',
			'show_role_selector' => 'true',
			'compact' => 'false',
		), $atts );

		if ( ! empty( $atts['role_id'] ) ) {
			// Show form for specific role
			return $this->render_role_registration_shortcode( $atts );
		} else {
			// Show role selector + dynamic form
			return $this->render_dynamic_registration_form( $atts );
		}
	}

	/**
	 * Render role cards layout
	 */
	private function render_role_cards( $roles, $atts ) {
		$columns = min( max( intval( $atts['columns'] ), 1 ), 4 );
		$redirect_base = $atts['redirect_base'];
		
		echo '<div class="b2bsk-role-cards" data-columns="' . esc_attr( $columns ) . '">';
		
		foreach ( $roles as $role ) {
			$role_id = $role->ID;
			$description = get_post_meta( $role_id, '_b2bsk_reg_role_description', true );
			$features = get_post_meta( $role_id, '_b2bsk_reg_role_features', true );
			$features = $features ? maybe_unserialize( $features ) : array();
			$approval = B2BSK_Helper::registration_requires_approval( $role_id ) ? 'manual' : 'automatic';
			
			// Determine link URL or action
			if ( $redirect_base ) {
				$role_url = trailingslashit( $redirect_base ) . sanitize_title( $role->post_title );
				$button_class = 'b2bsk-role-select-btn';
			} else {
				// For dynamic forms, use URL with role_id parameter or JavaScript action
				$role_url = add_query_arg( 'role_id', $role_id, get_permalink() );
				$button_class = 'b2bsk-role-select-btn b2bsk-role-dynamic-select';
			}
			
			echo '<div class="b2bsk-role-card animate-in" data-role-id="' . esc_attr( $role_id ) . '" tabindex="0" role="button" aria-label="Select ' . esc_attr( $role->post_title ) . ' registration type">';
			
			// Card header with title and optional approval badge
			echo '<div class="b2bsk-role-card-header">';
			echo '<h3 class="b2bsk-role-title">' . esc_html( $role->post_title ) . '</h3>';
			if ( 'manual' === $approval ) {
				echo '<div class="b2bsk-approval-badge">';
				echo '<span class="dashicons dashicons-clock"></span>';
				echo '<span>' . esc_html__( 'Approval Required', 'b2b-sales-kit' ) . '</span>';
				echo '</div>';
			} else {
				echo '<div class="b2bsk-approval-badge b2bsk-approval-badge--instant">';
				echo '<span class="dashicons dashicons-yes"></span>';
				echo '<span>' . esc_html__( 'Instant Access', 'b2b-sales-kit' ) . '</span>';
				echo '</div>';
			}
			echo '</div>';
			
			// Card body with description and full features
			echo '<div class="b2bsk-role-card-body">';
			if ( 'true' === $atts['show_description'] && $description ) {
				echo '<p class="b2bsk-role-description">' . esc_html( $description ) . '</p>';
			}
			
			if ( 'true' === $atts['show_features'] && ! empty( $features ) ) {
				echo '<div class="b2bsk-role-features">';
				echo '<h4 class="b2bsk-features-title">' . esc_html__( 'What\'s Included:', 'b2b-sales-kit' ) . '</h4>';
				echo '<ul class="b2bsk-features-list">';
				foreach ( $features as $feature ) {
					echo '<li class="b2bsk-feature-item">';
					echo '<span class="dashicons dashicons-yes-alt"></span>';
					echo '<span>' . esc_html( $feature ) . '</span>';
					echo '</li>';
				}
				echo '</ul>';
				echo '</div>';
			}
			
			// If no features, show a placeholder
			if ( empty( $features ) && 'true' === $atts['show_features'] ) {
				echo '<div class="b2bsk-role-features">';
				echo '<h4 class="b2bsk-features-title">' . esc_html__( 'Benefits:', 'b2b-sales-kit' ) . '</h4>';
				echo '<p class="b2bsk-features-placeholder">' . esc_html__( 'Contact us to learn about the benefits of this account type.', 'b2b-sales-kit' ) . '</p>';
				echo '</div>';
			}
			echo '</div>';
			
			// Card footer with selection button
			echo '<div class="b2bsk-role-card-footer">';
			echo '<a href="' . esc_url( $role_url ) . '" class="' . esc_attr( $button_class ) . '">';
			echo esc_html__( 'Register as This Type', 'b2b-sales-kit' );
			echo '</a>';
			echo '</div>';
			
			echo '</div>';
		}
		
		echo '</div>';
	}

	/**
	 * Render role list layout
	 */
	private function render_role_list( $roles, $atts ) {
		$redirect_base = $atts['redirect_base'];
		
		echo '<div class="b2bsk-role-list">';
		
		foreach ( $roles as $role ) {
			$role_id = $role->ID;
			$description = get_post_meta( $role_id, '_b2bsk_reg_role_description', true );
			
			// Determine link URL
			if ( $redirect_base ) {
				$role_url = trailingslashit( $redirect_base ) . sanitize_title( $role->post_title );
			} else {
				$role_url = add_query_arg( 'role_id', $role_id, get_permalink() );
			}
			
			echo '<div class="b2bsk-role-list-item" data-role-id="' . esc_attr( $role_id ) . '">';
			echo '<div class="b2bsk-role-list-content">';
			echo '<h4 class="b2bsk-role-title">' . esc_html( $role->post_title ) . '</h4>';
			if ( 'true' === $atts['show_description'] && $description ) {
				echo '<p class="b2bsk-role-description">' . esc_html( $description ) . '</p>';
			}
			echo '</div>';
			echo '<div class="b2bsk-role-list-action">';
			echo '<a href="' . esc_url( $role_url ) . '" class="b2bsk-role-select-btn">';
			echo esc_html__( 'Register', 'b2b-sales-kit' );
			echo '</a>';
			echo '</div>';
			echo '</div>';
		}
		
		echo '</div>';
	}

	/**
	 * Render role info header
	 */
	private function render_role_info_header( $role ) {
		$role_id = $role->ID;
		$description = get_post_meta( $role_id, '_b2bsk_reg_role_description', true );
		$approval = B2BSK_Helper::registration_requires_approval( $role_id ) ? 'manual' : 'automatic';
		
		echo '<div class="b2bsk-role-info-header">';
		echo '<div class="b2bsk-role-info-content">';
		echo '<h2>' . esc_html( $role->post_title ) . ' ' . esc_html__( 'Registration', 'b2b-sales-kit' ) . '</h2>';
		if ( $description ) {
			echo '<p class="b2bsk-role-info-description">' . esc_html( $description ) . '</p>';
		}
		if ( 'manual' === $approval ) {
			echo '<div class="b2bsk-approval-notice">';
			echo '<span class="dashicons dashicons-clock"></span>';
			echo '<span>' . esc_html__( 'This registration type requires manual approval before access is granted.', 'b2b-sales-kit' ) . '</span>';
			echo '</div>';
		}
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render registration form for specific role
	 */
	private function render_registration_form( $role_id, $atts = array() ) {
		// Show submission errors / success directly above the form.
		$this->output_registration_messages();

		// Disabled roles, and B2B roles while Registration Mode is "Disabled",
		// get a notice instead of a form (enrollment links are exempt).
		$form_context = apply_filters( 'b2bsk_registration_form_context', array(), $role_id );
		$unavailable  = $this->get_role_unavailable_message( $role_id, ! empty( $form_context['enrollment'] ) );
		if ( '' !== $unavailable ) {
			echo '<p class="b2bsk-error">' . esc_html( $unavailable ) . '</p>';
			return;
		}

		// Start form
		echo '<form method="post" class="b2bsk-registration-form" data-role-id="' . esc_attr( $role_id ) . '">';
		
		// Security nonce
		wp_nonce_field( 'b2bsk_registration_form', 'b2bsk_registration_nonce' );
		
		// Hidden role ID
		echo '<input type="hidden" name="b2bsk_selected_role" value="' . esc_attr( $role_id ) . '">';

		// Allow controlled enrollment flows to bind this registration to a parent account.
		if ( ! empty( $form_context['enrollment'] ) ) {
			echo '<input type="hidden" name="b2bsk_enrollment" value="1">';
		}
		
		// Redirect after registration
		if ( ! empty( $atts['redirect_after'] ) ) {
			echo '<input type="hidden" name="b2bsk_redirect_after" value="' . esc_attr( $atts['redirect_after'] ) . '">';
		}
		
		// Basic registration fields
		echo '<div class="b2bsk-form-section b2bsk-basic-fields">';
		echo '<h3>' . esc_html__( 'Account Information', 'b2b-sales-kit' ) . '</h3>';
		
		// Username
		echo '<p class="b2bsk-form-row">';
		echo '<label for="b2bsk_username">' . esc_html__( 'Username', 'b2b-sales-kit' ) . ' <span class="required">*</span></label>';
		echo '<input type="text" name="b2bsk_username" id="b2bsk_username" class="b2bsk-input" required>';
		echo '</p>';
		
		// Email
		echo '<p class="b2bsk-form-row">';
		echo '<label for="b2bsk_email">' . esc_html__( 'Email Address', 'b2b-sales-kit' ) . ' <span class="required">*</span></label>';
		echo '<input type="email" name="b2bsk_email" id="b2bsk_email" class="b2bsk-input" required>';
		echo '</p>';
		
		// Password
		echo '<p class="b2bsk-form-row">';
		echo '<label for="b2bsk_password">' . esc_html__( 'Password', 'b2b-sales-kit' ) . ' <span class="required">*</span></label>';
		echo '<input type="password" name="b2bsk_password" id="b2bsk_password" class="b2bsk-input" required>';
		echo '</p>';
		
		// Confirm Password
		echo '<p class="b2bsk-form-row">';
		echo '<label for="b2bsk_password_confirm">' . esc_html__( 'Confirm Password', 'b2b-sales-kit' ) . ' <span class="required">*</span></label>';
		echo '<input type="password" name="b2bsk_password_confirm" id="b2bsk_password_confirm" class="b2bsk-input" required>';
		echo '</p>';
		
		echo '</div>';
		
		// Role-specific custom fields
		$this->render_role_custom_fields( $role_id );
		
		// Submit button
		echo '<div class="b2bsk-form-actions">';
		echo '<button type="submit" name="b2bsk_register" class="b2bsk-submit-btn">';
		echo esc_html__( 'Create Account', 'b2b-sales-kit' );
		echo '</button>';
		echo '</div>';
		
		echo '</form>';
	}

	/**
	 * Render dynamic registration form with role selector
	 */
	private function render_dynamic_registration_form( $atts ) {
		// Check if a specific role is selected via URL parameter
		$selected_role_id = intval( $_GET['role_id'] ?? 0 );
		$show_form = ! empty( $selected_role_id );
		
		ob_start();
		?>
		<div class="b2bsk-dynamic-registration" data-selected-role="<?php echo esc_attr( $selected_role_id ); ?>">
			<?php if ( 'true' === $atts['show_role_selector'] ): ?>
				<div class="b2bsk-step-1" <?php echo $show_form ? 'style="display: none;"' : ''; ?>>
					<h3><?php esc_html_e( 'Choose Your Account Type', 'b2b-sales-kit' ); ?></h3>
					<p class="b2bsk-step-description"><?php esc_html_e( 'Select the registration type that best matches your business needs.', 'b2b-sales-kit' ); ?></p>
					<?php echo $this->render_role_selector_shortcode( array( 'style' => 'cards', 'show_features' => 'true' ) ); ?>
				</div>
			<?php endif; ?>
			
			<div class="b2bsk-step-2" <?php echo $show_form ? '' : 'style="display: none;"'; ?>>
				<?php if ( $show_form && $selected_role_id ): ?>
					<?php 
					$role = get_post( $selected_role_id );
					if ( $role && 'b2bsk_reg_role' === $role->post_type ):
					?>
					<div class="b2bsk-form-header">
						<div class="b2bsk-form-header-content">
							<h3><?php printf( esc_html__( '%s Registration', 'b2b-sales-kit' ), esc_html( $role->post_title ) ); ?></h3>
							<p class="b2bsk-form-subtitle"><?php esc_html_e( 'Complete the form below to create your account.', 'b2b-sales-kit' ); ?></p>
						</div>
						<div class="b2bsk-form-header-actions">
							<a href="<?php echo esc_url( remove_query_arg( 'role_id' ) ); ?>" class="b2bsk-back-to-roles-btn">
								<span class="dashicons dashicons-arrow-left-alt2"></span>
								<?php esc_html_e( 'Back to Account Types', 'b2b-sales-kit' ); ?>
							</a>
						</div>
					</div>
					<?php $this->render_registration_form( $selected_role_id, $atts ); ?>
					<?php endif; ?>
				<?php else: ?>
					<div class="b2bsk-form-header">
						<h3><?php esc_html_e( 'Complete Registration', 'b2b-sales-kit' ); ?></h3>
						<div class="b2bsk-form-header-actions">
							<a href="#" class="b2bsk-back-to-roles-btn" onclick="return B2BSKRegistration.showRoleSelector();">
								<span class="dashicons dashicons-arrow-left-alt2"></span>
								<?php esc_html_e( 'Back to Account Types', 'b2b-sales-kit' ); ?>
							</a>
						</div>
					</div>
					<div id="b2bsk-dynamic-form-container">
						<!-- Form will be loaded here dynamically via JavaScript -->
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render role-specific custom fields
	 */
	private function render_role_custom_fields( $role_id ) {
		// Check if Custom Fields module exists and use role-aware context
		if ( function_exists( 'b2bsk' ) && b2bsk()->get_core() ) {
			$custom_fields_module = b2bsk()->get_core()->get_module( 'custom_fields' );
			if ( $custom_fields_module ) {
				// Try to get role-aware context
				$context_file = plugin_dir_path( dirname( __FILE__ ) ) . 'custom-fields/contexts/class-role-aware-registration-context.php';
				if ( file_exists( $context_file ) ) {
					require_once $context_file;
					$role_context = new \B2BSalesKit\Modules\CustomFields\Contexts\B2BSK_Role_Aware_Registration_Context();
					$role_context->set_current_role( $role_id );

					// Roles with no mapped fields get no empty "Additional Information" section.
					// Check the fields, not the output: the renderer always prints its container.
					if ( $role_context->get_fields_for_role( $role_id ) ) {
						echo '<div class="b2bsk-form-section b2bsk-custom-fields">';
						echo '<h3>' . esc_html__( 'Additional Information', 'b2b-sales-kit' ) . '</h3>';
						$role_context->render_registration_fields();
						echo '</div>';
					}
					return;
				}
			}
		}
		
		// Fallback: Basic custom fields display
		echo '<div class="b2bsk-form-section b2bsk-custom-fields">';
		echo '<h3>' . esc_html__( 'Additional Information', 'b2b-sales-kit' ) . '</h3>';
		echo '<p class="b2bsk-fields-note">' . esc_html__( 'Additional fields will be displayed here based on your account type.', 'b2b-sales-kit' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Get custom fields HTML for a specific role (for JavaScript)
	 */
	public function get_role_fields_html( $role_id ) {
		if ( ! $role_id ) {
			return '';
		}

		// Use the same approach as render_role_custom_fields() but capture output
		if ( function_exists( 'b2bsk' ) && b2bsk()->get_core() ) {
			$custom_fields_module = b2bsk()->get_core()->get_module( 'custom_fields' );
			if ( $custom_fields_module ) {
				// Try to get role-aware context
				$context_file = plugin_dir_path( dirname( __FILE__ ) ) . 'custom-fields/contexts/class-role-aware-registration-context.php';
				if ( file_exists( $context_file ) ) {
					require_once $context_file;
					$role_context = new \B2BSalesKit\Modules\CustomFields\Contexts\B2BSK_Role_Aware_Registration_Context();
					$role_context->set_current_role( $role_id );
					
					// Capture the rendered fields HTML
					ob_start();
					$role_context->render_registration_fields();
					$fields_html = ob_get_clean();
					
					if ( ! empty( trim( $fields_html ) ) ) {
						return $fields_html;
					}
				}
			}
		}

		// If no fields were rendered, return appropriate message
		return '<p class="b2bsk-fields-note">' . esc_html__( 'No additional fields required for this account type.', 'b2b-sales-kit' ) . '</p>';
	}

	/**
	 * AJAX handler for loading role-specific custom fields
	 */
	public function ajax_load_role_custom_fields() {
		try {
			// Verify nonce
			$nonce = $_POST['nonce'] ?? '';
			if ( ! wp_verify_nonce( $nonce, 'b2bsk_pages_ajax' ) ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed', 'b2b-sales-kit' ) ) );
			}

			$role_id = intval( $_POST['role_id'] ?? 0 );
			
			if ( ! $role_id ) {
				wp_send_json_error( array( 'message' => __( 'Invalid role ID', 'b2b-sales-kit' ) ) );
			}

			// Verify role exists and is published
			$role = get_post( $role_id );
			if ( ! $role || $role->post_type !== 'b2bsk_reg_role' || $role->post_status !== 'publish' ) {
				wp_send_json_error( array( 'message' => __( 'Role not found or not active', 'b2b-sales-kit' ) ) );
			}

			// Get the custom fields HTML for this role
			$fields_html = $this->get_role_fields_html( $role_id );

			wp_send_json_success( array( 
				'fields_html' => $fields_html,
				'role_id' => $role_id 
			) );
			
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'B2B Sales Kit registration AJAX error: ' . $e->getMessage() );
			}
			wp_send_json_error( array( 'message' => __( 'Unable to load registration fields. Please try again.', 'b2b-sales-kit' ) ) );
		}
	}

	/**
	 * Process registration form submission
	 */
	public function process_registration_form() {
		if ( ! isset( $_POST['b2bsk_register'] ) || ! isset( $_POST['b2bsk_registration_nonce'] ) ) {
			return;
		}

		// Verify nonce
		if ( ! wp_verify_nonce( $_POST['b2bsk_registration_nonce'], 'b2bsk_registration_form' ) ) {
			$this->add_registration_error( __( 'Security verification failed.', 'b2b-sales-kit' ) );
			return;
		}

		// Get form data
		$username = sanitize_user( $_POST['b2bsk_username'] ?? '' );
		$email = sanitize_email( $_POST['b2bsk_email'] ?? '' );
		$password = $_POST['b2bsk_password'] ?? '';
		$password_confirm = $_POST['b2bsk_password_confirm'] ?? '';
		$role_id = intval( $_POST['b2bsk_selected_role'] ?? 0 );

		// Validate required fields
		$errors = new \WP_Error();

		if ( empty( $username ) ) {
			$errors->add( 'username_required', __( 'Username is required.', 'b2b-sales-kit' ) );
		}

		if ( empty( $email ) ) {
			$errors->add( 'email_required', __( 'Email address is required.', 'b2b-sales-kit' ) );
		}

		if ( empty( $password ) ) {
			$errors->add( 'password_required', __( 'Password is required.', 'b2b-sales-kit' ) );
		}

		if ( $password !== $password_confirm ) {
			$errors->add( 'password_mismatch', __( 'Passwords do not match.', 'b2b-sales-kit' ) );
		}

		if ( ! $role_id ) {
			$errors->add( 'role_required', __( 'Please select a valid registration type.', 'b2b-sales-kit' ) );
		}

		// Check if username exists
		if ( username_exists( $username ) ) {
			$errors->add( 'username_exists', __( 'Username already exists.', 'b2b-sales-kit' ) );
		}

		// Check if email exists
		if ( email_exists( $email ) ) {
			$errors->add( 'email_exists', __( 'Email address already exists.', 'b2b-sales-kit' ) );
		}

		// Validate role: published, enabled, and open for registration.
		if ( $role_id ) {
			$unavailable = $this->get_role_unavailable_message( $role_id, ! empty( $_POST['b2bsk_enrollment'] ) );
			if ( '' !== $unavailable ) {
				$errors->add( 'invalid_role', $unavailable );
			}
		}

		// If there are errors, store them and return
		if ( $errors->has_errors() ) {
			foreach ( $errors->get_error_messages() as $message ) {
				$this->add_registration_error( $message );
			}
			return;
		}

		// Reserve an enrollment slot before creating the user. The enrollment
		// service validates the opaque session, parent ownership, caps, email
		// policy, and role policy without trusting browser-supplied IDs.
		$enrollment_claim = apply_filters(
			'b2bsk_registration_enrollment_claim',
			null,
			array(
				'enrollment' => ! empty( $_POST['b2bsk_enrollment'] ),
				'role_id'    => $role_id,
				'email'      => $email,
				'username'   => $username,
			)
		);
		if ( is_wp_error( $enrollment_claim ) ) {
			$this->add_registration_error( $enrollment_claim->get_error_message() );
			return;
		}

		// Create user. B2B registrants are WooCommerce customers, not the
		// site's default role (usually "subscriber").
		$user_id = wp_insert_user(
			array(
				'user_login' => wp_slash( $username ),
				'user_email' => wp_slash( $email ),
				'user_pass'  => $password,
				'role'       => $this->get_new_user_wp_role(),
			)
		);

		if ( is_wp_error( $user_id ) ) {
			if ( is_array( $enrollment_claim ) && ! empty( $enrollment_claim['claim_id'] ) ) {
				apply_filters( 'b2bsk_registration_enrollment_release', false, $enrollment_claim );
			}
			$this->add_registration_error( $user_id->get_error_message() );
			return;
		}

		$enrollment_result = apply_filters( 'b2bsk_registration_enrollment_complete', true, $enrollment_claim, $user_id, array( 'role_id' => $role_id, 'email' => $email ) );
		if ( is_wp_error( $enrollment_result ) ) {
			wp_delete_user( $user_id );
			$this->add_registration_error( $enrollment_result->get_error_message() );
			return;
		}

		// Save role information
		update_user_meta( $user_id, '_b2bsk_registration_role_id', $role_id );
		update_user_meta( $user_id, '_b2bsk_is_b2b', 'yes' );

		// Handle role-specific processing
		$this->process_role_specific_registration( $user_id, $role_id );

		// Tell the next page which success message to show. The redirect
		// target is a different request, so the status travels in the URL.
		$status       = 'pending' === get_user_meta( $user_id, '_b2bsk_account_approved', true ) ? 'pending' : 'complete';
		$redirect_url = isset( $_POST['b2bsk_redirect_after'] ) ? esc_url_raw( wp_unslash( $_POST['b2bsk_redirect_after'] ) ) : '';
		if ( ! $redirect_url ) {
			$redirect_url = wp_login_url();
		}
		wp_safe_redirect( add_query_arg( 'b2bsk_registration', $status, $redirect_url ) );
		exit;
	}

	/**
	 * Process role-specific registration steps
	 */
	private function process_role_specific_registration( $user_id, $role_id ) {
		// Store the registration role ID for later use (e.g., welcome emails on approval)
		update_user_meta( $user_id, '_b2bsk_registration_role_id', $role_id );

		// Get role settings (store-wide approval settings can make a role manual).
		$requires_approval = B2BSK_Helper::registration_requires_approval( $role_id );
		$auto_group        = get_post_meta( $role_id, '_b2bsk_reg_role_auto_group', true );

		// Enrollment-owned accounts are finalized by the enrollment service after
		// all role handlers run. Do not let a role's approval, welcome-email, or
		// auto-group policy override the parent enrollment policy.
		$is_enrollment_account = absint( get_user_meta( $user_id, '_b2bsk_enrollment_id', true ) ) > 0;
		if ( ! $is_enrollment_account ) {
			// Handle approval
			if ( $requires_approval ) {
				update_user_meta( $user_id, '_b2bsk_account_approved', 'pending' );

				// The group (and its prices, badge and quantity rules) is granted
				// only on approval: the approval system assigns it from here.
				if ( $auto_group ) {
					update_user_meta( $user_id, '_b2bsk_pending_approval_group', sanitize_text_field( $auto_group ) );
				}

				// Send admin notification using proper email system
				$this->send_approval_notification( $user_id, $role_id );
			} else {
				update_user_meta( $user_id, '_b2bsk_account_approved', 'yes' );

				// Send welcome email for automatic approval
				$this->send_registration_welcome_email( $user_id, $role_id );
			}

			// Handle auto group assignment (approved registrations only)
			if ( $auto_group && ! $requires_approval ) {
				if ( 'b2c' === $auto_group ) {
					update_user_meta( $user_id, '_b2bsk_is_b2b', 'no' );
				} else {
					update_user_meta( $user_id, '_b2bsk_group_id', intval( $auto_group ) );
				}
			}
		}

		// Process custom fields
		$this->process_custom_fields( $user_id, $role_id );

		// Fire action for other modules
		do_action( 'b2bsk_role_registration_complete', $user_id, $role_id );
	}

	/**
	 * Process custom fields submission
	 */
	private function process_custom_fields( $user_id, $role_id ) {
		// Let the role-aware context handle custom field processing
		if ( function_exists( 'b2bsk' ) && b2bsk()->get_core() ) {
			$custom_fields_module = b2bsk()->get_core()->get_module( 'custom_fields' );
			if ( $custom_fields_module ) {
				$context_file = plugin_dir_path( dirname( __FILE__ ) ) . 'custom-fields/contexts/class-role-aware-registration-context.php';
				if ( file_exists( $context_file ) ) {
					require_once $context_file;
					$role_context = new \B2BSalesKit\Modules\CustomFields\Contexts\B2BSK_Role_Aware_Registration_Context();
					$role_context->set_current_role( $role_id );
					$role_context->save_registration_data( $user_id );
				}
			}
		}
	}

	/**
	 * Send approval notification to admin using proper email system
	 */
	private function send_approval_notification( $user_id, $role_id ) {
		// Use the new centralized email system via action hooks
		do_action( 'b2bsk_user_needs_approval', $user_id, $role_id );
	}

	/**
	 * Send registration welcome email to customer
	 */
	private function send_registration_welcome_email( $user_id, $role_id ) {
		// Use the new centralized email system via action hooks
		do_action( 'b2bsk_user_registration_complete', $user_id, $role_id );
	}

	/**
	 * Why a registration role cannot be used for a new registration right now.
	 *
	 * @param int  $role_id       Registration role ID.
	 * @param bool $is_enrollment Whether this is a parent-account enrollment signup.
	 * @return string Error message, or empty string when the role is available.
	 */
	private function get_role_unavailable_message( $role_id, $is_enrollment = false ) {
		$role = get_post( absint( $role_id ) );
		if ( ! $role || 'b2bsk_reg_role' !== $role->post_type || 'publish' !== $role->post_status ) {
			return __( 'Invalid registration type.', 'b2b-sales-kit' );
		}

		if ( 'yes' !== get_post_meta( $role->ID, '_b2bsk_reg_role_status', true ) ) {
			return __( 'This registration type is not currently available.', 'b2b-sales-kit' );
		}

		if ( $this->is_role_closed( $role->ID, $is_enrollment ) ) {
			return __( 'Business account registration is currently closed.', 'b2b-sales-kit' );
		}

		return '';
	}

	/**
	 * Whether Registration Mode "Disabled" closes this role.
	 *
	 * Only B2B roles are closed; a role whose auto group is "b2c" is a retail
	 * signup, and parent-account enrollment has its own settings.
	 *
	 * @param int  $role_id       Registration role ID.
	 * @param bool $is_enrollment Whether this is an enrollment signup.
	 * @return bool
	 */
	private function is_role_closed( $role_id, $is_enrollment = false ) {
		return ! $is_enrollment
			&& B2BSK_Helper::is_b2b_registration_disabled()
			&& 'b2c' !== get_post_meta( $role_id, '_b2bsk_reg_role_auto_group', true );
	}

	/**
	 * Get enabled registration roles
	 */
	private function get_enabled_roles() {
		$roles = get_posts( array(
			'post_type' => 'b2bsk_reg_role',
			'post_status' => 'publish',
			'posts_per_page' => -1,
			'orderby' => 'menu_order',
			'order' => 'ASC',
			'meta_query' => array(
				array(
					'key' => '_b2bsk_reg_role_status',
					'value' => 'yes',
					'compare' => '=',
				),
			),
		) );

		// Registration Mode "Disabled" hides B2B roles from the role selector.
		return array_values(
			array_filter(
				$roles,
				function ( $role ) {
					return ! $this->is_role_closed( $role->ID );
				}
			)
		);
	}

	/**
	 * Get role ID from shortcode attributes
	 */
	private function get_role_id_from_atts( $atts ) {
		if ( ! empty( $atts['role_id'] ) ) {
			return intval( $atts['role_id'] );
		}

		if ( ! empty( $atts['role_slug'] ) ) {
			$role = get_page_by_path( $atts['role_slug'], OBJECT, 'b2bsk_reg_role' );
			return $role ? $role->ID : 0;
		}

		// Check URL parameter
		return intval( $_GET['role_id'] ?? 0 );
	}

	/**
	 * Get the WordPress role assigned to users created by the registration form.
	 *
	 * Registration roles do not define a WordPress role, so B2B registrants get
	 * the WooCommerce "customer" role when it exists, else the site default.
	 *
	 * @return string WordPress role slug.
	 */
	private function get_new_user_wp_role() {
		return get_role( 'customer' ) ? 'customer' : (string) get_option( 'default_role', 'subscriber' );
	}

	/**
	 * Add a registration error message for the current request.
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	private function add_registration_error( $message ) {
		$this->request_errors[] = $message;
	}

	/**
	 * Get the success message for the status passed back after a redirect.
	 *
	 * @return string Message, or empty string when there is none.
	 */
	private function get_registration_success_message() {
		$status = isset( $_GET['b2bsk_registration'] ) ? sanitize_key( wp_unslash( $_GET['b2bsk_registration'] ) ) : '';

		if ( 'pending' === $status ) {
			return __( 'Registration received! Your account is pending approval. We will email you once it has been reviewed.', 'b2b-sales-kit' );
		}

		if ( 'complete' === $status ) {
			return __( 'Registration successful! You can now log in to your account.', 'b2b-sales-kit' );
		}

		return '';
	}

	/**
	 * Output registration messages (once per request).
	 *
	 * @return void
	 */
	public function output_registration_messages() {
		if ( $this->messages_printed ) {
			return;
		}

		$message = $this->get_registration_success_message();
		if ( empty( $this->request_errors ) && '' === $message ) {
			return;
		}

		$this->messages_printed = true;

		if ( ! empty( $this->request_errors ) ) {
			echo '<div class="b2bsk-messages b2bsk-errors" role="alert">';
			foreach ( $this->request_errors as $error ) {
				echo '<div class="b2bsk-error">' . esc_html( $error ) . '</div>';
			}
			echo '</div>';
		}

		if ( '' !== $message ) {
			echo '<div class="b2bsk-messages b2bsk-success" role="status">';
			echo '<div class="b2bsk-message">' . esc_html( $message ) . '</div>';
			echo '</div>';
		}
	}

	/**
	 * Show the registration success message on wp-login.php (default redirect).
	 *
	 * @param string $message Existing login message HTML.
	 * @return string
	 */
	public function filter_login_message( $message ) {
		$success = $this->get_registration_success_message();
		if ( '' === $success ) {
			return $message;
		}

		return $message . '<p class="message b2bsk-registration-message">' . esc_html( $success ) . '</p>';
	}

	/**
	 * Enqueue frontend assets
	 */
	public function enqueue_frontend_assets() {
		// Always enqueue if this is a frontend request (not admin)
		if ( is_admin() ) {
			return;
		}
		
		global $post;
		
		// Check if this page has any of our shortcodes
		$has_shortcode = false;
		if ( $post && $post->post_content ) {
			$has_shortcode = has_shortcode( $post->post_content, 'b2bsk_role_selector' ) || 
							has_shortcode( $post->post_content, 'b2bsk_role_registration' ) || 
							has_shortcode( $post->post_content, 'b2bsk_registration_form' );
		}
		
		// Also check if we're processing a registration form or on a registration page
		$is_registration_page = isset( $_POST['b2bsk_register'] ) || isset( $_GET['role_id'] );
		
		// Check if current page is the registration page by URL
		$current_url = $_SERVER['REQUEST_URI'] ?? '';
		$is_registration_url = strpos( $current_url, '/registration' ) !== false;
		
		// Be more permissive - enqueue if any condition is met
		if ( ! $has_shortcode && ! $is_registration_page && ! $is_registration_url ) {
			return;
		}

		// Always enqueue both CSS and JS for registration pages
		wp_enqueue_style(
			'b2bsk-registration-pages',
			plugin_dir_url( __FILE__ ) . 'assets/registration-pages.css',
			array(),
			'1.0.2-' . time()
		);

		wp_enqueue_script(
			'b2bsk-registration-pages',
			plugin_dir_url( __FILE__ ) . 'assets/registration-pages.js',
			array( 'jquery' ),
			'1.0.2-' . time(),
			true
		);

		// Localize script with all necessary variables
		wp_localize_script( 'b2bsk-registration-pages', 'b2bsk_pages_vars', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'b2bsk_pages_ajax' ),
		) );
	}
}

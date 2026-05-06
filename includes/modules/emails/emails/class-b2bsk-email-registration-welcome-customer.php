<?php
/**
 * Registration Welcome Customer Email
 *
 * Email sent to customer when they successfully register for a specific role.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'B2BSK_Email_Registration_Welcome_Customer', false ) ) :

	/**
	 * Registration Welcome Customer Email Class.
	 */
	class B2BSK_Email_Registration_Welcome_Customer extends WC_Email {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id             = 'b2bsk_registration_welcome_customer';
			$this->customer_email = true;
			$this->title          = __( 'B2B: Registration welcome', 'b2b-sales-kit' );
			$this->description    = __( 'Email sent to customer when they successfully register for a B2B role.', 'b2b-sales-kit' );
			$this->template_html  = 'emails/registration-welcome-customer.php';
			$this->template_plain = 'emails/plain/registration-welcome-customer.php';
			$this->template_base  = B2B_SALES_KIT_DIR . 'templates/';

			// Placeholders.
			$this->placeholders = array(
				'{site_title}'    => $this->get_blogname(),
				'{customer_name}' => '',
				'{user_id}'       => '',
				'{role_name}'     => '',
				'{role_description}' => '',
				'{welcome_message}' => '',
				'{next_steps}'    => '',
				'{account_url}'   => '',
			);

			// Call parent constructor.
			parent::__construct();
		}

		/**
		 * Get email subject.
		 *
		 * @return string
		 */
		public function get_default_subject() {
			return __( 'Welcome to {role_name} - {site_title}', 'b2b-sales-kit' );
		}

		/**
		 * Get email heading.
		 *
		 * @return string
		 */
		public function get_default_heading() {
			return __( 'Welcome to {role_name}!', 'b2b-sales-kit' );
		}

		/**
		 * Trigger the sending of this email.
		 *
		 * @param int $user_id User ID.
		 * @param int $role_id Registration role ID.
		 * @param array $role_data Additional role data.
		 */
		public function trigger( $user_id, $role_id, $role_data = array() ) {
			$this->setup_locale();

			if ( $user_id ) {
				$this->object = get_user_by( 'id', $user_id );
				$this->recipient = $this->object->user_email;

				// Get role information
				$role_post = get_post( $role_id );
				$role_name = $role_post ? $role_post->post_title : __( 'B2B Customer', 'b2b-sales-kit' );
				$role_description = $role_post ? get_post_meta( $role_id, '_b2bsk_reg_role_description', true ) : '';

				// Get role-specific email settings
				$custom_subject = $this->get_role_email_setting( $role_id, 'subject' );
				$custom_heading = $this->get_role_email_setting( $role_id, 'heading' );
				$welcome_message = $this->get_role_email_setting( $role_id, 'welcome_message' );
				$next_steps = $this->get_role_email_setting( $role_id, 'next_steps' );

				// Set placeholders
				$this->placeholders['{customer_name}'] = $this->object->display_name;
				$this->placeholders['{user_id}']       = $user_id;
				$this->placeholders['{role_name}']     = $role_name;
				$this->placeholders['{role_description}'] = $role_description;
				$this->placeholders['{welcome_message}'] = $welcome_message ?: $this->get_default_welcome_message();
				$this->placeholders['{next_steps}']    = $next_steps ?: $this->get_default_next_steps();
				$this->placeholders['{account_url}']   = wc_get_page_permalink( 'myaccount' );

				// Use custom subject/heading if set
				if ( $custom_subject ) {
					$this->subject = $custom_subject;
				}
				if ( $custom_heading ) {
					$this->heading = $custom_heading;
				}
			}

			if ( $this->is_enabled() && $this->get_recipient() ) {
				$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}

			$this->restore_locale();
		}

		/**
		 * Get role-specific email setting
		 *
		 * @param int $role_id Role ID
		 * @param string $setting Setting key
		 * @return string
		 */
		private function get_role_email_setting( $role_id, $setting ) {
			$email_settings = get_post_meta( $role_id, '_b2bsk_reg_role_email_settings', true );
			$email_settings = $email_settings ? maybe_unserialize( $email_settings ) : array();
			
			return isset( $email_settings[ $setting ] ) ? $email_settings[ $setting ] : '';
		}

		/**
		 * Get default welcome message
		 *
		 * @return string
		 */
		private function get_default_welcome_message() {
			return __( 'Thank you for registering as a {role_name} with {site_title}. Your account has been successfully created and you can now access our B2B features.', 'b2b-sales-kit' );
		}

		/**
		 * Get default next steps
		 *
		 * @return string
		 */
		private function get_default_next_steps() {
			return __( 'Visit your account page to explore your new features and begin placing orders with your special pricing.', 'b2b-sales-kit' );
		}

		/**
		 * Get content HTML.
		 *
		 * @return string
		 */
		public function get_content_html() {
			return wc_get_template_html(
				$this->template_html,
				array(
					'email_heading'  => $this->get_heading(),
					'user'           => $this->object,
					'role_name'      => $this->placeholders['{role_name}'],
					'role_description' => $this->placeholders['{role_description}'],
					'welcome_message' => $this->placeholders['{welcome_message}'],
					'next_steps'     => $this->placeholders['{next_steps}'],
					'account_url'    => $this->placeholders['{account_url}'],
					'sent_to_admin'  => false,
					'plain_text'     => false,
					'email'          => $this,
				),
				'',
				$this->template_base
			);
		}

		/**
		 * Get content plain.
		 *
		 * @return string
		 */
		public function get_content_plain() {
			return wc_get_template_html(
				$this->template_plain,
				array(
					'email_heading'  => $this->get_heading(),
					'user'           => $this->object,
					'role_name'      => $this->placeholders['{role_name}'],
					'role_description' => $this->placeholders['{role_description}'],
					'welcome_message' => $this->placeholders['{welcome_message}'],
					'next_steps'     => $this->placeholders['{next_steps}'],
					'account_url'    => $this->placeholders['{account_url}'],
					'sent_to_admin'  => false,
					'plain_text'     => true,
					'email'          => $this,
				),
				'',
				$this->template_base
			);
		}

		/**
		 * Initialize settings form fields.
		 */
		public function init_form_fields() {
			$this->form_fields = array(
				'enabled'    => array(
					'title'   => __( 'Enable/Disable', 'b2b-sales-kit' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable this email notification', 'b2b-sales-kit' ),
					'default' => 'yes',
				),
				'subject'    => array(
					'title'       => __( 'Subject', 'b2b-sales-kit' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => sprintf( __( 'Available placeholders: %s', 'b2b-sales-kit' ), '<code>' . implode( '</code>, <code>', array_keys( $this->placeholders ) ) . '</code>' ),
					'placeholder' => $this->get_default_subject(),
					'default'     => '',
				),
				'heading'    => array(
					'title'       => __( 'Email heading', 'b2b-sales-kit' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => sprintf( __( 'Available placeholders: %s', 'b2b-sales-kit' ), '<code>' . implode( '</code>, <code>', array_keys( $this->placeholders ) ) . '</code>' ),
					'placeholder' => $this->get_default_heading(),
					'default'     => '',
				),
				'email_type' => array(
					'title'       => __( 'Email type', 'b2b-sales-kit' ),
					'type'        => 'select',
					'description' => __( 'Choose which format of email to send.', 'b2b-sales-kit' ),
					'default'     => 'html',
					'class'       => 'email_type wc-enhanced-select',
					'options'     => $this->get_email_type_options(),
					'desc_tip'    => true,
				),
			);
		}
	}

endif;
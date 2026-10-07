<?php
/**
 * New Customer Requires Approval Admin Email
 *
 * Email sent to admin when a new B2B customer registers and requires approval.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'B2BSK_Email_New_Customer_Requires_Approval_Admin', false ) ) :

	/**
	 * New Customer Requires Approval Admin Email Class.
	 */
	class B2BSK_Email_New_Customer_Requires_Approval_Admin extends WC_Email {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id             = 'b2bsk_new_customer_requires_approval_admin';
			$this->title          = __( 'B2B: New customer requires approval', 'b2b-sales-kit' );
			$this->description    = __( 'Email sent to admin when a new B2B customer registers and requires approval.', 'b2b-sales-kit' );
			$this->template_html  = 'emails/new-customer-requires-approval-admin.php';
			$this->template_plain = 'emails/plain/new-customer-requires-approval-admin.php';
			$this->template_base  = B2B_SALES_KIT_DIR . 'templates/';

			// Placeholders.
			$this->placeholders = array(
				'{site_title}'    => $this->get_blogname(),
				'{customer_name}' => '',
				'{customer_email}' => '',
				'{user_id}'       => '',
				'{edit_user_url}' => '',
			);

			// Call parent constructor.
			parent::__construct();

			// Other settings.
			$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
		}

		/**
		 * Get email subject.
		 *
		 * @return string
		 */
		public function get_default_subject() {
			return __( '[{site_title}] New B2B Customer Requires Approval: {customer_name}', 'b2b-sales-kit' );
		}

		/**
		 * Get email heading.
		 *
		 * @return string
		 */
		public function get_default_heading() {
			return __( 'New B2B Customer Requires Approval', 'b2b-sales-kit' );
		}

		/**
		 * Trigger the sending of this email.
		 *
		 * @param int   $user_id User ID.
		 * @param array $user_data User data.
		 */
		public function trigger( $user_id, $user_data = array() ) {
			$this->setup_locale();

			if ( $user_id ) {
				$this->object = get_userdata( $user_id );
				
				if ( $this->object ) {
					$this->placeholders['{user_id}']       = $user_id;
					$this->placeholders['{customer_name}'] = $this->object->display_name;
					$this->placeholders['{customer_email}'] = $this->object->user_email;
					$this->placeholders['{edit_user_url}'] = admin_url( 'user-edit.php?user_id=' . $user_id );
				}
			}

			$this->user_data = $user_data;

			if ( $this->is_enabled() && $this->get_recipient() ) {
				$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}

			$this->restore_locale();
		}

		/**
		 * Get content html.
		 *
		 * @return string
		 */
		public function get_content_html() {
			return wc_get_template_html(
				$this->template_html,
				array(
					'user_object'    => $this->object,
					'user_data'      => $this->user_data,
					'email_heading'  => $this->get_heading(),
					'additional_content' => $this->get_additional_content(),
					'sent_to_admin'  => true,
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
					'user_object'    => $this->object,
					'user_data'      => $this->user_data,
					'email_heading'  => $this->get_heading(),
					'additional_content' => $this->get_additional_content(),
					'sent_to_admin'  => true,
					'plain_text'     => true,
					'email'          => $this,
				),
				'',
				$this->template_base
			);
		}

		/**
		 * Initialise settings form fields.
		 */
		public function init_form_fields() {
			$this->form_fields = array(
				'enabled'    => array(
					'title'   => __( 'Enable/Disable', 'b2b-sales-kit' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable this email notification', 'b2b-sales-kit' ),
					'default' => 'yes',
				),
				'recipient'  => array(
					'title'       => __( 'Recipient(s)', 'b2b-sales-kit' ),
					'type'        => 'text',
					'description' => sprintf( __( 'Enter recipients (comma separated) for this email. Defaults to %s.', 'b2b-sales-kit' ), '<code>' . esc_attr( get_option( 'admin_email' ) ) . '</code>' ),
					'placeholder' => '',
					'default'     => '',
					'desc_tip'    => true,
				),
				'subject'    => array(
					'title'       => __( 'Subject', 'b2b-sales-kit' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => sprintf( __( 'Available placeholders: %s', 'b2b-sales-kit' ), '<code>{site_title}, {customer_name}, {customer_email}, {user_id}</code>' ),
					'placeholder' => $this->get_default_subject(),
					'default'     => '',
				),
				'heading'    => array(
					'title'       => __( 'Email heading', 'b2b-sales-kit' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => sprintf( __( 'Available placeholders: %s', 'b2b-sales-kit' ), '<code>{site_title}, {customer_name}, {customer_email}, {user_id}</code>' ),
					'placeholder' => $this->get_default_heading(),
					'default'     => '',
				),
				'additional_content' => array(
					'title'       => __( 'Additional content', 'b2b-sales-kit' ),
					'description' => __( 'Text to appear below the main email content.', 'b2b-sales-kit' ),
					'css'         => 'width:400px; height: 75px;',
					'placeholder' => __( 'N/A', 'b2b-sales-kit' ),
					'type'        => 'textarea',
					'default'     => '',
					'desc_tip'    => true,
				),
			);
		}
	}

endif;
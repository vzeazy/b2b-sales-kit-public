<?php
/**
 * New Quote Request Admin Email
 *
 * Email sent to admin when a new quote request is submitted.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'B2BSK_Email_New_Quote_Request_Admin', false ) ) :

	/**
	 * New Quote Request Admin Email Class.
	 */
	class B2BSK_Email_New_Quote_Request_Admin extends WC_Email {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id             = 'b2bsk_new_quote_request_admin';
			$this->title          = __( 'B2B: New quote request', 'b2b-sales-kit' );
			$this->description    = __( 'Email sent to admin when a new quote request is submitted.', 'b2b-sales-kit' );
			$this->template_html  = 'emails/new-quote-request-admin.php';
			$this->template_plain = 'emails/plain/new-quote-request-admin.php';
			$this->template_base  = B2B_SALES_KIT_DIR . 'templates/';

			// Placeholders.
			$this->placeholders = array(
				'{site_title}'    => $this->get_blogname(),
				'{customer_name}' => '',
				'{customer_email}' => '',
				'{quote_id}' => '',
				'{quote_message}' => '',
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
			return __( '[{site_title}] New Quote Request from {customer_name}', 'b2b-sales-kit' );
		}

		/**
		 * Get email heading.
		 *
		 * @return string
		 */
		public function get_default_heading() {
			return __( 'New Quote Request', 'b2b-sales-kit' );
		}

		/**
		 * Trigger the sending of this email.
		 *
		 * @param int   $quote_id Quote ID.
		 * @param array $quote_data Quote data (optional, for backward compatibility).
		 */
		public function trigger( $quote_id, $quote_data = array() ) {
			$this->setup_locale();

			if ( $quote_id ) {
				$this->object = get_post( $quote_id );
				
				if ( $this->object ) {
					$this->placeholders['{quote_id}'] = $quote_id;
					$this->placeholders['{customer_name}']   = get_post_meta( $quote_id, '_b2bsk_quote_user_name', true );
					$this->placeholders['{customer_email}']  = get_post_meta( $quote_id, '_b2bsk_quote_user_email', true );
					$this->placeholders['{quote_message}']   = get_post_meta( $quote_id, '_b2bsk_quote_initial_message', true );
					$this->placeholders['{admin_url}']       = admin_url( 'post.php?post=' . $quote_id . '&action=edit' );
				}
			}

			$this->quote_data = $quote_data;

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
					'quote_request'  => $this->object,
					'quote_data'     => $this->quote_data,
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
					'quote_request'  => $this->object,
					'quote_data'     => $this->quote_data,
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
					'description' => sprintf( __( 'Available placeholders: %s', 'b2b-sales-kit' ), '<code>{site_title}, {customer_name}, {customer_email}, {quote_id}</code>' ),
					'placeholder' => $this->get_default_subject(),
					'default'     => '',
				),
				'heading'    => array(
					'title'       => __( 'Email heading', 'b2b-sales-kit' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => sprintf( __( 'Available placeholders: %s', 'b2b-sales-kit' ), '<code>{site_title}, {customer_name}, {customer_email}, {quote_id}</code>' ),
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
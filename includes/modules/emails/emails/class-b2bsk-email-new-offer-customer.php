<?php
/**
 * New Offer Customer Email
 *
 * Email sent to customer when a new special offer is available.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'B2BSK_Email_New_Offer_Customer', false ) ) :

	/**
	 * New Offer Customer Email Class.
	 */
	class B2BSK_Email_New_Offer_Customer extends WC_Email {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id             = 'b2bsk_new_offer_customer';
			$this->customer_email = true;
			$this->title          = __( 'B2B: New offer', 'b2b-sales-kit' );
			$this->description    = __( 'Email sent to customer when a new special offer is available.', 'b2b-sales-kit' );
			$this->template_html  = 'emails/new-offer-customer.php';
			$this->template_plain = 'emails/plain/new-offer-customer.php';
			$this->template_base  = B2B_SALES_KIT_DIR . 'templates/';

			// Placeholders.
			$this->placeholders = array(
				'{site_title}'    => $this->get_blogname(),
				'{customer_name}' => '',
				'{offer_id}'      => '',
				'{offer_title}'   => '',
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
			return __( 'Special Offer Available: {offer_title} - {site_title}', 'b2b-sales-kit' );
		}

		/**
		 * Get email heading.
		 *
		 * @return string
		 */
		public function get_default_heading() {
			return __( 'New Special Offer!', 'b2b-sales-kit' );
		}

		/**
		 * Trigger the sending of this email.
		 *
		 * @param int $offer_id Offer ID.
		 * @param int $user_id User ID.
		 */
		public function trigger( $offer_id, $user_id ) {
			$this->setup_locale();

			if ( $offer_id && $user_id ) {
				$this->object = get_post( $offer_id );
				$user = get_userdata( $user_id );
				
				if ( $this->object && $user ) {
					$this->recipient = $user->user_email;
					
					$this->placeholders['{offer_id}']     = $offer_id;
					$this->placeholders['{offer_title}']  = $this->object->post_title;
					$this->placeholders['{customer_name}'] = $user->display_name;
					$this->placeholders['{customer_email}'] = $user->user_email;
					$this->placeholders['{offers_url}']   = wc_get_account_endpoint_url( 'offers' );
					$this->placeholders['{my_account_url}'] = wc_get_page_permalink( 'myaccount' );
				}
			}

			$this->user_object = $user ?? null;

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
					'offer'         => $this->object,
					'user_object'   => $this->user_object,
					'email_heading' => $this->get_heading(),
					'additional_content' => $this->get_additional_content(),
					'sent_to_admin' => false,
					'plain_text'    => false,
					'email'         => $this,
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
					'offer'         => $this->object,
					'user_object'   => $this->user_object,
					'email_heading' => $this->get_heading(),
					'additional_content' => $this->get_additional_content(),
					'sent_to_admin' => false,
					'plain_text'    => true,
					'email'         => $this,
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
					'description' => sprintf( __( 'Available placeholders: %s', 'b2b-sales-kit' ), '<code>{site_title}, {customer_name}, {offer_title}, {offer_id}</code>' ),
					'placeholder' => $this->get_default_subject(),
					'default'     => '',
				),
				'heading'    => array(
					'title'       => __( 'Email heading', 'b2b-sales-kit' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => sprintf( __( 'Available placeholders: %s', 'b2b-sales-kit' ), '<code>{site_title}, {customer_name}, {offer_title}, {offer_id}</code>' ),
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
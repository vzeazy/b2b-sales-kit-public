<?php
/**
 * Subaccount Order Pending Approval Parent Email
 *
 * Email sent to parent account when subaccount places order requiring approval.
 *
 * @package B2BSalesKit
 * @subpackage B2BSalesKit/Modules/Emails
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'B2BSK_Email_Subaccount_Order_Pending_Approval_Parent', false ) ) :

	/**
	 * Subaccount Order Pending Approval Parent Email Class.
	 */
	class B2BSK_Email_Subaccount_Order_Pending_Approval_Parent extends WC_Email {

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id             = 'b2bsk_subaccount_order_pending_approval_parent';
			$this->title          = __( 'B2B: Subaccount order pending', 'b2b-sales-kit' );
			$this->description    = __( 'Email sent to parent account when subaccount places order requiring approval.', 'b2b-sales-kit' );
			$this->template_html  = 'emails/subaccount-order-pending-approval-parent.php';
			$this->template_plain = 'emails/plain/subaccount-order-pending-approval-parent.php';
			$this->template_base  = B2B_SALES_KIT_DIR . 'templates/';

			// Placeholders.
			$this->placeholders = array(
				'{site_title}'     => $this->get_blogname(),
				'{order_number}'   => '',
				'{parent_name}'    => '',
				'{subaccount_name}' => '',
				'{order_total}'    => '',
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
			return __( '[{site_title}] Subaccount Order #{order_number} Requires Your Approval', 'b2b-sales-kit' );
		}

		/**
		 * Get email heading.
		 *
		 * @return string
		 */
		public function get_default_heading() {
			return __( 'Subaccount Order Requires Approval', 'b2b-sales-kit' );
		}

		/**
		 * Trigger the sending of this email.
		 *
		 * @param int $order_id Order ID.
		 * @param int $parent_user_id Parent user ID.
		 * @param int $subaccount_user_id Subaccount user ID.
		 */
		public function trigger( $order_id, $parent_user_id, $subaccount_user_id ) {
			$this->setup_locale();

			if ( $order_id && $parent_user_id && $subaccount_user_id ) {
				$this->object = wc_get_order( $order_id );
				$parent_user = get_userdata( $parent_user_id );
				$subaccount_user = get_userdata( $subaccount_user_id );
				
				if ( $this->object && $parent_user && $subaccount_user ) {
					$this->recipient = $parent_user->user_email;
					
					$this->placeholders['{order_id}']         = $order_id;
					$this->placeholders['{order_number}']     = $this->object->get_order_number();
					$this->placeholders['{parent_name}']      = $parent_user->display_name;
					$this->placeholders['{subaccount_name}']  = $subaccount_user->display_name;
					$this->placeholders['{subaccount_email}'] = $subaccount_user->user_email;
					$this->placeholders['{order_total}']      = $this->object->get_formatted_order_total();
					$this->placeholders['{approval_url}']     = $this->get_approval_url( $order_id );
				}
			}

			$this->parent_user = $parent_user ?? null;
			$this->subaccount_user = $subaccount_user ?? null;

			if ( $this->is_enabled() && $this->get_recipient() ) {
				$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}

			$this->restore_locale();
		}

		/**
		 * Get approval URL.
		 *
		 * @param int $order_id Order ID.
		 * @return string Approval URL.
		 */
		private function get_approval_url( $order_id ) {
			// This would typically link to a custom page in My Account
			// where parent can approve/reject subaccount orders
			return wc_get_account_endpoint_url( 'orders' ) . $order_id . '/';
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
					'order'           => $this->object,
					'parent_user'     => $this->parent_user,
					'subaccount_user' => $this->subaccount_user,
					'email_heading'   => $this->get_heading(),
					'additional_content' => $this->get_additional_content(),
					'sent_to_admin'   => false,
					'plain_text'      => false,
					'email'           => $this,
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
					'order'           => $this->object,
					'parent_user'     => $this->parent_user,
					'subaccount_user' => $this->subaccount_user,
					'email_heading'   => $this->get_heading(),
					'additional_content' => $this->get_additional_content(),
					'sent_to_admin'   => false,
					'plain_text'      => true,
					'email'           => $this,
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
					'description' => sprintf( __( 'Available placeholders: %s', 'b2b-sales-kit' ), '<code>{site_title}, {order_number}, {parent_name}, {subaccount_name}, {order_total}</code>' ),
					'placeholder' => $this->get_default_subject(),
					'default'     => '',
				),
				'heading'    => array(
					'title'       => __( 'Email heading', 'b2b-sales-kit' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => sprintf( __( 'Available placeholders: %s', 'b2b-sales-kit' ), '<code>{site_title}, {order_number}, {parent_name}, {subaccount_name}, {order_total}</code>' ),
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